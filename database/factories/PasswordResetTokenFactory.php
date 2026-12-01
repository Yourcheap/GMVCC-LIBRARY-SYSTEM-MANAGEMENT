<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Factory for password reset tokens.
 *
 * Note: Laravel normally stores password reset tokens directly in the
 * password_reset_tokens table and does not require a model or factory.
 * This factory is provided only if the project contains a corresponding
 * PasswordResetToken model for testing.
 */
class PasswordResetTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'token' => Hash::make(Str::random(64)),
            'created_at' => now(),
        ];
    }
}
