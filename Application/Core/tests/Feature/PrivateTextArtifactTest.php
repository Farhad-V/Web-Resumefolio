<?php

namespace Tests\Feature;

use App\Models\StorageReservation;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class PrivateTextArtifactTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
    }

    private function upload(string $body): array
    {
        $reservation = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $response = $this->call('PUT', '/account/storage-reservations/'.$reservation['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk();

        return $response->json('reservation');
    }

    public function test_received_text_stays_quarantined_until_validated_then_is_private_and_accounted_once(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->get('/workspace/media')->assertInertia(fn (Assert $p) => $p->component('MediaLibrary')->has('artifacts', 0));
        $body = "# Berufserfahrung\nManuell verfasster Text.\n";
        $ticket = $this->upload($body);
        $this->assertDatabaseCount('artifacts', 0);
        $result = $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'Berufserfahrung.md', 'locale' => 'de'])->assertCreated()->assertJsonPath('artifact.state', 'usable')->assertJsonPath('artifact.detectedMime', 'text/plain')->assertJsonMissingPath('artifact.storage_key')->assertJsonMissingPath('artifact.owner_id');
        $id = $result->json('artifact.id');
        $this->get('/workspace/media')->assertInertia(fn (Assert $p) => $p->has('artifacts', 1)->where('artifacts.0.name', 'Berufserfahrung.md')->where('artifacts.0.locale', 'de'));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($body), 'reserved_bytes' => 0]);
        $this->deleteJson('/account/storage-reservations/'.$ticket['id'])->assertConflict();
        $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'Berufserfahrung.md', 'locale' => 'de'])->assertOk()->assertJsonPath('artifact.id', $id);
        $this->assertDatabaseCount('artifacts', 1);
        $this->assertDatabaseCount('storage_references', 1);
        $this->assertSame(hash('sha256', $body, true), DB::table('artifacts')->sole()->sha256);
        $this->get('/storage/'.$id)->assertNotFound();
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent($body);
    }

    public function test_invalid_binary_html_extension_and_locale_never_become_usable(): void
    {
        $this->signedIn(User::factory()->create());
        foreach ([["\xff\xfeBinary", 'notes.txt'], ['<html><script>alert(1)</script></html>', 'notes.md'], ['%PDF-1.7 fake', 'notes.txt'], ["plain\0binary", 'notes.txt'], ['plain text', '../notes.txt'], ['plain text', 'notes.html']] as [$body, $name]) {
            $ticket = $this->upload($body);
            $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $name, 'locale' => null])->assertUnprocessable();
        }
        $this->assertDatabaseCount('artifacts', 0);
        $this->assertDatabaseCount('storage_references', 0);
    }

    public function test_foreign_administrator_stale_and_incomplete_tickets_are_denied(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload('Owner private wording');
        $input = ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'notes.txt', 'locale' => 'en'];
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson('/media/text', $input)->assertNotFound();
            $this->get('/workspace/media')->assertInertia(fn (Assert $p) => $p->has('artifacts', 0));
        }
        $this->signedIn($owner)->postJson('/media/text', [...$input, 'expectedVersion' => 1])->assertConflict();
        $incomplete = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => 20])->json('reservation');
        $this->postJson('/media/text', [...$input, 'reservationId' => $incomplete['id'], 'expectedVersion' => $incomplete['version']])->assertConflict();
        $this->postJson('/media/text', [...$input, 'locale' => 'fr'])->assertUnprocessable();
        $this->postJson('/media/text', [...$input, 'owner_id' => $owner->getAuthIdentifier()])->assertUnprocessable();
        $this->assertDatabaseCount('artifacts', 0);
    }

    public function test_changed_payload_identity_and_revoked_writers_cannot_admit(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        $ticket = $this->upload('Original private text');
        $input = ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'notes.txt', 'locale' => null];
        $row = StorageReservation::query()->sole();
        DB::table('storage_reservations')->where('id', $row->id)->update(['payload_identity' => random_bytes(32)]);
        $this->postJson('/media/text', $input)->assertConflict();
        $context = $this->contextFor($user);
        DB::table('users')->where('id', $user->id)->update(['session_generation' => 2]);
        try {
            app(StorageReservations::class)->admitText($user, $context, $ticket['id'], $ticket['version'], 'notes.txt', null);
            $this->fail('Revoked authority must be rechecked under the ledger lock.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('artifacts', 0);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen('Original private text')]);
    }

    public function test_admission_replay_cannot_change_metadata_or_duplicate_bytes(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload('A');
        $input = ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'short.txt', 'locale' => null];
        $this->postJson('/media/text', $input)->assertCreated();
        foreach ([['name' => 'different.md'], ['locale' => 'de'], ['expectedVersion' => 99]] as $change) {
            $this->postJson('/media/text', [...$input, ...$change])->assertConflict();
        }
        $this->assertDatabaseCount('artifacts', 1);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 1, 'reserved_bytes' => 0]);
    }

    public function test_library_and_admission_require_login_and_completed_administrator_factor(): void
    {
        $this->get('/workspace/media')->assertRedirect('/login');
        $this->postJson('/media/text', [])->assertUnauthorized();
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin)->get('/workspace/media')->assertRedirect('/login');
        $this->assertDatabaseCount('artifacts', 0);
    }
}
