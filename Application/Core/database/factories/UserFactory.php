<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(fn (User $user) => Profile::createFor($user));
    }

    public function administrator(): static
    {
        return $this->state(fn () => [
            'is_admin' => true,
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => encrypt(json_encode(['synthetic-one-use-recovery-code'])),
        ]);
    }

    public function definition(): array
    {
        return [
            'id' => Uuid::uuid7()->getBytes(),
            'session_generation' => 1,
            'email_normalized' => fake()->unique()->safeEmail(),
            'password_hash' => Hash::make('A synthetic passphrase for tests'),
            'state' => 'active', 'is_admin' => false, 'projectforge_entitlement' => false,
        ];
    }
}
