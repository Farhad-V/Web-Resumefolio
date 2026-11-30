<?php

namespace Tests\Feature;

use App\Models\StorageReservation;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageContentReceiver;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class StorageReceivingTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->capacity(80 * 1024 ** 3);
    }

    private function capacity(int $free): void
    {
        app()->instance(StorageCapacity::class, new class($free) extends StorageCapacity
        {
            public function __construct(private int $free) {}

            public function snapshot(): array
            {
                return ['free' => $this->free, 'total' => 100 * 1024 ** 3];
            }
        });
    }

    private function ticket(User $user, int $bytes = 10, string $category = 'text'): StorageReservation
    {
        return app(StorageReservations::class)->reserve($user, $this->contextFor($user), (string) Uuid::uuid7(), $category, $bytes);
    }

    private function putPayload(StorageReservation $row, string $body, array $headers = [])
    {
        return $this->call('PUT', '/account/storage-reservations/'.Uuid::fromBytes($row->id).'/content', [], [], [],
            [...['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], ...$headers], $body);
    }

    public function test_received_bytes_are_private_quarantine_accounted_once_and_cannot_be_overwritten(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $this->signedIn($user);
        $this->putPayload($row, '1234567890')->assertOk()->assertJsonPath('contentState', 'quarantined')->assertJsonPath('reservation.materializedBytes', 10)->assertJsonMissingPath('reservation.receive_token_hash');
        $this->assertSame('1234567890', Storage::disk('local')->get($row->temporaryKey()));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 10, 'reserved_bytes' => 0]);
        $this->putPayload($row, 'overwritten')->assertConflict();
        $this->assertSame('1234567890', Storage::disk('local')->get($row->temporaryKey()));
        $this->assertNull($row->fresh()->receive_token_hash);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'storage.received', 'actor_id' => $user->id]);
    }

    public function test_ticket_actual_size_and_false_or_missing_length_are_enforced(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        $known = $this->ticket($user);
        $this->putPayload($known, '12345678901')->assertStatus(413);
        $this->assertSame('reserved', $known->fresh()->state);
        $false = $this->ticket($user);
        $this->putPayload($false, '123456', ['CONTENT_LENGTH' => '5'])->assertStatus(413);
        $this->assertSame('released', $false->fresh()->state);
        $short = $this->ticket($user);
        $this->putPayload($short, '12345', ['CONTENT_LENGTH' => '6'])->assertUnprocessable();
        $unknown = $this->ticket($user);
        $source = fopen('php://temp', 'w+b');
        fwrite($source, '12345678901');
        rewind($source);
        try {
            app(StorageContentReceiver::class)->receive($user, $this->contextFor($user), (string) Uuid::fromBytes($unknown->id), $source, null);
            $this->fail('Actual size must be bounded without Content-Length.');
        } catch (HttpException $exception) {
            $this->assertSame(413, $exception->getStatusCode());
        } finally {
            fclose($source);
        }
        $this->assertSame('released', $unknown->fresh()->state);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 10]);
    }

    public function test_outer_type_encoding_and_length_guards_precede_body_parsing(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $this->signedIn($user);
        $this->putPayload($row, '{}', ['CONTENT_TYPE' => 'application/json'])->assertStatus(415);
        $this->putPayload($row, 'x', ['HTTP_CONTENT_ENCODING' => 'gzip'])->assertStatus(415);
        $this->putPayload($row, '', ['CONTENT_LENGTH' => '262144001'])->assertStatus(413);
        $this->assertSame('reserved', $row->fresh()->state);
        Storage::disk('local')->assertMissing($row->temporaryKey());
    }

    public function test_raw_put_can_exceed_the_unrelated_default_post_size_within_its_ticket(): void
    {
        $user = User::factory()->create();
        $bytes = 9 * 1024 ** 2;
        $row = $this->ticket($user, $bytes, 'pdf');
        $this->signedIn($user);
        $this->putPayload($row, str_repeat('x', $bytes))->assertOk()->assertJsonPath('reservation.materializedBytes', $bytes);
        $this->assertSame($bytes, Storage::disk('local')->size($row->temporaryKey()));
    }

    public function test_receiving_ownership_blocks_cancel_protection_second_writer_and_forged_receipt(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $service = app(StorageReservations::class);
        $id = (string) Uuid::fromBytes($row->id);
        $receipt = $service->beginReceive($user, $this->contextFor($user), $id, 10);
        $this->signedIn($user)->deleteJson('/account/storage-reservations/'.$id)->assertConflict();
        $this->putPayload($row, '1234567890')->assertConflict();
        foreach (['protect', 'materialize'] as $action) {
            try {
                $service->$action($user, $this->contextFor($user), $id);
                $this->fail('An active receiving worker must retain its ownership.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
        }
        try {
            $service->abortReceive($user, $id, 'forged', true);
            $this->fail('A forged receipt cannot free capacity.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame('receiving', $row->fresh()->state);
        // Even after revocation the exact worker may fail its own work, without granting access.
        DB::table('users')->where('id', $user->id)->update(['state' => 'suspended']);
        try {
            $service->finishReceive($user, $this->contextFor($user), $id, $receipt['token']);
            $this->fail('Revoked authority cannot finalize received content.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $service->abortReceive($user, $id, $receipt['token'], true);
        $this->assertSame('released', $row->fresh()->state);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0]);
    }

    public function test_disk_exhaustion_during_receive_fails_safely_and_preserves_other_payloads(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put('retained', 'committed content');
        $this->capacity(25 * 1024 ** 3);
        $this->signedIn($user);
        $this->putPayload($row, '12345')->assertConflict();
        $this->assertSame('released', $row->fresh()->state);
        $this->assertSame('committed content', Storage::disk('local')->get('retained'));
        Storage::disk('local')->assertMissing($row->temporaryKey());
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
    }

    public function test_existing_payload_is_never_overwritten_or_removed_by_a_failed_second_receiver(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put($row->temporaryKey(), 'retained');
        $this->signedIn($user);
        $this->putPayload($row, '123')->assertConflict();
        $this->assertSame('uncertain', $row->fresh()->state);
        $this->assertSame('retained', Storage::disk('local')->get($row->temporaryKey()));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 10]);
    }

    public function test_cross_owner_admin_and_guest_cannot_receive_another_ticket(): void
    {
        $owner = User::factory()->create();
        $row = $this->ticket($owner);
        $this->putPayload($row, '123')->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin);
            $this->putPayload($row, '123')->assertNotFound();
        }
        Storage::disk('local')->assertMissing($row->temporaryKey());
        $this->assertSame('reserved', $row->fresh()->state);
    }

    public function test_exhausted_copy_slots_deny_without_consuming_the_ticket_then_reopen_on_release(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $capacity = app(StorageCapacity::class);
        $first = $capacity->acquireReceiver();
        $second = $capacity->acquireReceiver();
        try {
            $this->signedIn($user);
            $this->putPayload($row, '123')->assertStatus(429);
            $this->assertSame('reserved', $row->fresh()->state);
            Storage::disk('local')->assertMissing($row->temporaryKey());
            fclose($first);
            $first = null;
            $this->putPayload($row, '123')->assertOk();
        } finally {
            if (is_resource($first)) {
                fclose($first);
            }
            fclose($second);
        }
    }
}
