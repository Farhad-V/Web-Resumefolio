<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use App\Support\AccountPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;

class BootstrapAdministrator
{
    public function create(string $email, #[\SensitiveParameter] string $password, string $review): void
    {
        Validator::make(['email' => $email, 'password' => $password, 'password_confirmation' => $password, 'review' => $review], [
            'email' => ['required', 'email:rfc', 'max:254'], 'password' => AccountPassword::rules(), 'review' => ['required', 'regex:~\A[A-Za-z0-9._/#-]{1,128}\z~'],
        ])->validate();
        $hash = Hash::make($password);
        DB::transaction(function () use ($email, $hash, $review) {
            $control = DB::table('identity_control')->where('id', 1)->lockForUpdate()->first();
            if (! $control || $control->bootstrap_completed_at !== null || User::query()->where('is_admin', true)->exists() || User::query()->where('email_normalized', mb_strtolower(trim($email)))->exists()) {
                throw new \RuntimeException('Bootstrap is unavailable. Existing accounts and administrator authority are preserved.');
            }
            $user = new User;
            $user->forceFill([
                'id' => Uuid::uuid7()->getBytes(), 'email_normalized' => mb_strtolower(trim($email)),
                'password_hash' => $hash, 'state' => 'active', 'is_admin' => true,
                'projectforge_entitlement' => false, 'version' => 1, 'session_generation' => 1,
            ])->save();
            Profile::createFor($user);
            DB::table('identity_control')->where('id', 1)->update(['bootstrap_completed_at' => now()->format('Y-m-d H:i:s.u')]);
            DB::table('audit_events')->insert([
                'id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $user->getKey(),
                'event_type' => 'account.administrator_bootstrapped', 'outcome' => 'accepted',
                'metadata_json' => json_encode(['review_reference' => $review, 'old_is_admin' => false, 'new_is_admin' => true], JSON_THROW_ON_ERROR),
                'occurred_at' => now()->format('Y-m-d H:i:s.u'),
            ]);
        });
    }
}
