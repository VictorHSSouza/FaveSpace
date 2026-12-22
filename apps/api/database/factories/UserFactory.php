<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Começa com letra e cabe nos 20 caracteres da regra de App\Services\Usernames.
            'username' => 'u_'.Str::lower(Str::random(12)),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= 'password',
            'remember_token' => Str::random(10),
            // Os testes de migration montam o banco de antes destas colunas.
            ...(Schema::hasColumn('users', 'terms_version')
                ? ['terms_version' => config('legal.version'), 'terms_accepted_at' => now()]
                : []),
            // Senha conhecida: conta com senha própria (a criada pelo Google fica nula).
            ...(Schema::hasColumn('users', 'password_changed_at') ? ['password_changed_at' => now()] : []),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
