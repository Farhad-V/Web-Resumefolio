<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => Uuid::uuid7()->getBytes(),
            'email_normalized' => fake()->unique()->safeEmail(),
            'password_hash' => Hash::make('A synthetic passphrase for tests'),
            'state' => 'active', 'is_admin' => false, 'projectforge_entitlement' => false,
        ];
    }
}
