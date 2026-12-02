<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageContentReceiver;
use App\Services\StorageReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

// Deliberately no transaction trait: the independent observer proves stage commit.
class ImageAdmissionDurabilityTest extends TestCase
{
    use AuthenticatesAccounts;

    public function test_staging_commits_capacity_and_source_protection_before_processing_and_expiry_cannot_replay_it(): void
    {
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $owner = User::factory()->create();
        $keys = [];
        try {
            $context = $this->contextFor($owner);
            $image = imagecreatetruecolor(8, 5);
            ob_start();
            imagepng($image);
            $body = ob_get_clean();
            imagedestroy($image);
            $ledger = app(StorageReservations::class);
            $source = $ledger->reserve($owner, $context, (string) Uuid::uuid7(), 'image', strlen($body));
            $keys[] = (string) Uuid::fromBytes($source->id);
            $stream = fopen('php://memory', 'w+b');
            fwrite($stream, $body);
            rewind($stream);
            $source = app(StorageContentReceiver::class)->receive($owner, $context, $keys[0], $stream, strlen($body));
            fclose($stream);
            $version = $source->version;
            $receipt = $ledger->beginImage($owner, $context, $keys[0], $version, 'abandoned.png', null);
            $keys[] = $receipt['outputId'];
            config(['database.connections.image_observer' => config('database.connections.mysql')]);
            $observer = DB::connection('image_observer');
            $this->assertSame('preparing', $observer->table('image_admissions')->where('owner_id', $owner->id)->sole()->state);
            $account = $observer->table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $this->assertSame(strlen($body), (int) $account->used_bytes);
            $this->assertSame(10485760, (int) $account->reserved_bytes);
            $this->assertFalse(Storage::disk('local')->exists('reservations/'.$receipt['outputId'].'/payload'));
            $this->travel(2)->hours();
            try {
                $ledger->beginImage($owner, $this->contextFor($owner), $keys[0], $version, 'abandoned.png', null);
                $this->fail('An abandoned or uncertain admission must not be reprocessed by age.');
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
            try {
                $ledger->release($owner, $this->contextFor($owner), $keys[0]);
                $this->fail('The staged source must remain protected.');
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
            $this->assertSame(1, $observer->table('image_admissions')->where('owner_id', $owner->id)->count());
            $this->assertSame(2, $observer->table('storage_reservations')->where('owner_id', $owner->id)->count());
        } finally {
            $this->travelBack();
            DB::purge('image_observer');
            // Only this test's attributed rows/counters; never a shared reset.
            DB::transaction(function () use ($owner) {
                $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->sole();
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->lockForUpdate()->first();
                if ($account) {
                    DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update(['used_bytes' => (int) $global->used_bytes - (int) $account->used_bytes, 'reserved_bytes' => (int) $global->reserved_bytes - (int) $account->reserved_bytes, 'version' => (int) $global->version + 1]);
                }
                DB::table('storage_references')->where('owner_id', $owner->id)->delete();
                DB::table('image_admissions')->where('owner_id', $owner->id)->delete();
                DB::table('artifacts')->where('owner_id', $owner->id)->delete();
                DB::table('storage_reservations')->where('owner_id', $owner->id)->delete();
                DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->delete();
                DB::table('audit_events')->where('actor_id', $owner->id)->delete();
                DB::table('profiles')->where('owner_id', $owner->id)->delete();
                DB::table('users')->where('id', $owner->id)->delete();
            });
            foreach ($keys as $key) {
                Storage::disk('local')->deleteDirectory('reservations/'.$key);
            }
        }
    }
}
