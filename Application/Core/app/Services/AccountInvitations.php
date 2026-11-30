<?php

namespace App\Services;

use App\Auth\SessionAuthentication;
use App\Jobs\SendAccountInvitation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class AccountInvitations
{
    public function invite(User $actor, string $email, string $factorProof, int $passwordConfirmedAt, string $passwordFingerprint): void
    {
        try {
            DB::transaction(function () use ($actor, $email, $factorProof, $passwordConfirmedAt, $passwordFingerprint) {
                $currentActor = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
                Gate::forUser($currentActor)->authorize('invite', User::class);
                abort_unless($currentActor->hasEnabledTwoFactorAuthentication()
                    && hash_equals(SessionAuthentication::factorFingerprint($currentActor), $factorProof)
                    && hash_equals(hash('sha256', $currentActor->password_hash), $passwordFingerprint)
                    && $passwordConfirmedAt <= now()->timestamp && now()->timestamp - $passwordConfirmedAt < 900, 403);
                $email = mb_strtolower(trim($email));
                if (User::query()->where('email_normalized', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'An account already exists for this email.']);
                }
                $userId = Uuid::uuid7()->getBytes();
                $invitationId = Uuid::uuid7();
                $token = bin2hex(random_bytes(32));
                DB::table('users')->insert([
                    'id' => $userId, 'email_normalized' => $email,
                    'created_at' => now()->format('Y-m-d H:i:s.u'), 'updated_at' => now()->format('Y-m-d H:i:s.u'),
                ]);
                DB::table('invitations')->insert([
                    'id' => $invitationId->getBytes(), 'user_id' => $userId,
                    'token_hash' => hash('sha256', $token, true),
                    'expires_at' => now()->addHours(72)->format('Y-m-d H:i:s.u'), 'created_at' => now()->format('Y-m-d H:i:s.u'),
                ]);
                // Database queue shares the owning transaction. Token-bearing job
                // payloads are encrypted; no delivery is possible before commit.
                Queue::connection('database')->push(new SendAccountInvitation((string) $invitationId, $token));
                $this->audit('account.invited', $currentActor->getKey(), $userId);
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['email' => 'An account already exists for this email.']);
        }
    }

    public function activate(string $token, string $password): void
    {
        $passwordHash = Hash::make($password);
        DB::transaction(function () use ($token, $passwordHash) {
            $invitation = DB::table('invitations')->where('token_hash', hash('sha256', $token, true))
                ->lockForUpdate()->first();
            if (! $invitation || $invitation->consumed_at !== null || now()->greaterThanOrEqualTo($invitation->expires_at)) {
                $this->denyActivation();
            }
            $user = DB::table('users')->where('id', $invitation->user_id)->lockForUpdate()->first();
            if (! $user || $user->state !== 'invited') {
                $this->denyActivation();
            }
            DB::table('users')->where('id', $user->id)->update([
                'password_hash' => $passwordHash, 'state' => 'active',
                'version' => $user->version + 1, 'updated_at' => now()->format('Y-m-d H:i:s.u'),
                'is_admin' => false, 'projectforge_entitlement' => false,
            ]);
            DB::table('invitations')->where('id', $invitation->id)->update(['consumed_at' => now()->format('Y-m-d H:i:s.u')]);
            $this->audit('account.activated', $user->id, $user->id);
        });
    }

    private function audit(string $event, string $actorId, string $userId): void
    {
        DB::table('audit_events')->insert([
            'id' => Uuid::uuid7()->getBytes(), 'actor_id' => $actorId,
            'event_type' => $event, 'resource_id' => $userId,
            'outcome' => 'accepted', 'metadata_json' => '{}',
            'occurred_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }

    private function denyActivation(): never
    {
        throw ValidationException::withMessages(['token' => 'This invitation is unavailable. Ask your administrator for help.']);
    }
}
