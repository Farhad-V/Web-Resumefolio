<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class AuditExpiryTest extends TestCase
{
    use DatabaseTransactions;

    private function seedAuditEvent(string $stamp, string $outcome = 'accepted', ?string $operation = null, string $eventType = 'account.state_changed'): string
    {
        $id = Uuid::uuid7();
        DB::table('audit_events')->insert([
            'id' => $id->getBytes(), 'actor_id' => null, 'resource_id' => Uuid::uuid7()->getBytes(),
            'operation_id' => $operation, 'event_type' => $eventType, 'outcome' => $outcome,
            'metadata_json' => json_encode(['private' => 'do not copy this sample'], JSON_THROW_ON_ERROR),
            'occurred_at' => $stamp,
        ]);

        return $id->toString();
    }

    private function auditCommandOptions(?string $event = null): array
    {
        return ['event' => $event, '--environment' => 'testing', '--database' => 'resumefolio_core_test', '--review' => 'GH-24-test'];
    }

    public function test_reviewed_expiry_has_exact_180_day_boundary_and_does_not_copy_private_metadata(): void
    {
        $this->freezeTime();
        $boundary = now('UTC')->subDays(180);
        $stamp = $boundary->format('Y-m-d H:i:s.u');
        $recent = $this->seedAuditEvent($boundary->copy()->addMicrosecond()->format('Y-m-d H:i:s.u'));
        $due = $this->seedAuditEvent($stamp, 'denied');
        $id = Uuid::fromString($due)->getBytes();
        $options = $this->auditCommandOptions($due);
        $this->artisan('audit:expire', [...$options, '--database' => 'production'])->assertFailed();
        $this->artisan('audit:expire', [...$options, '--review' => null])->assertFailed();
        $this->artisan('audit:expire', [...$options, '--apply' => true])->assertFailed();
        $this->artisan('audit:expire', [...$this->auditCommandOptions(), '--apply' => true, '--expected-occurred-at' => $stamp])->assertFailed();
        $this->artisan('audit:expire', [...$options, '--limit' => '101'])->assertFailed();
        $this->artisan('audit:expire', $this->auditCommandOptions())->assertSuccessful();
        $this->artisan('audit:expire', $options)->expectsOutput(json_encode(['id' => $due, 'occurredAt' => $stamp, 'outcome' => 'eligible'], JSON_THROW_ON_ERROR))->assertSuccessful();
        $this->assertDatabaseHas('audit_events', ['id' => $id]);
        $this->artisan('audit:expire', [...$options, '--apply' => true, '--expected-occurred-at' => $boundary->copy()->subSecond()->format('Y-m-d H:i:s.u')])->assertFailed();
        $this->artisan('audit:expire', [...$this->auditCommandOptions($recent), '--apply' => true, '--expected-occurred-at' => $boundary->copy()->addMicrosecond()->format('Y-m-d H:i:s.u')])->assertFailed();
        $this->assertDatabaseHas('audit_events', ['id' => Uuid::fromString($recent)->getBytes()]);
        $apply = [...$options, '--apply' => true, '--expected-occurred-at' => $stamp];
        $this->artisan('audit:expire', $apply)->assertSuccessful();
        $this->assertDatabaseMissing('audit_events', ['id' => $id]);
        $receipt = DB::table('audit_events')->where('event_type', 'audit.event_expired')->where('resource_id', $id)->sole();
        $this->assertNull($receipt->actor_id);
        $this->assertSame('accepted', $receipt->outcome);
        $this->assertEquals(['review' => 'GH-24-test', 'occurredAt' => $stamp], json_decode($receipt->metadata_json, true, flags: JSON_THROW_ON_ERROR));
        $this->artisan('audit:expire', $apply)->assertSuccessful();
        $this->artisan('audit:expire', [...$apply, '--review' => 'GH-24-wrong'])->assertFailed();
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'audit.event_expired')->where('resource_id', $id)->count());
    }

    public function test_pending_unknown_operation_linked_and_unclassified_records_are_never_expired(): void
    {
        $stamp = now('UTC')->subDays(181)->format('Y-m-d H:i:s.u');
        $retained = [$this->seedAuditEvent($stamp, 'pending'), $this->seedAuditEvent($stamp, 'unknown'),
            $this->seedAuditEvent($stamp, 'accepted', Uuid::uuid7()->getBytes()),
            $this->seedAuditEvent($stamp, 'accepted', null, 'storage.artifact_retirement_requested')];
        foreach ($retained as $event) {
            $this->artisan('audit:expire', $this->auditCommandOptions($event))->assertSuccessful();
            $this->artisan('audit:expire', [...$this->auditCommandOptions($event), '--apply' => true, '--expected-occurred-at' => $stamp])->assertFailed();
            $this->assertDatabaseHas('audit_events', ['id' => Uuid::fromString($event)->getBytes()]);
        }
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'audit.event_expired']);
    }

    public function test_unclassified_account_administration_rejection_is_held_even_after_180_days(): void
    {
        $stamp = now('UTC')->subDays(181)->format('Y-m-d H:i:s.u');
        $event = $this->seedAuditEvent($stamp, 'denied', null, 'account.administration_rejected');
        $id = Uuid::fromString($event)->getBytes();
        $options = $this->auditCommandOptions($event);

        $this->artisan('audit:expire', $options)->expectsOutput(json_encode(['id' => $event, 'occurredAt' => $stamp, 'outcome' => 'held_reference'], JSON_THROW_ON_ERROR))->assertSuccessful();
        $this->artisan('audit:expire', [...$options, '--apply' => true, '--expected-occurred-at' => $stamp])->assertFailed();
        $this->assertDatabaseHas('audit_events', ['id' => $id, 'outcome' => 'denied']);
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'audit.event_expired', 'resource_id' => $id]);
    }

    public function test_failed_receipt_rolls_back_expiry_then_same_review_retries(): void
    {
        $stamp = now('UTC')->subDays(181)->format('Y-m-d H:i:s.u');
        $event = $this->seedAuditEvent($stamp, 'failed');
        $id = Uuid::fromString($event)->getBytes();
        $options = [...$this->auditCommandOptions($event), '--apply' => true, '--expected-occurred-at' => $stamp];
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('audit.event_expired', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic expiry receipt failure');
            }
        });
        try {
            Artisan::call('audit:expire', $options);
            $this->fail('Expected receipt rollback.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic expiry receipt failure', $error->getMessage());
        }
        $this->assertDatabaseHas('audit_events', ['id' => $id]);
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'audit.event_expired', 'resource_id' => $id]);
        $this->artisan('audit:expire', $options)->assertSuccessful();
        $this->assertDatabaseMissing('audit_events', ['id' => $id]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'audit.event_expired')->where('resource_id', $id)->count());
    }
}
