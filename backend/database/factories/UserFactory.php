<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'account_kind' => 'standard',
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            UserProfile::query()->firstOrCreate(['user_id' => $user->id]);
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function demo(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_kind' => 'demo',
        ]);
    }

    public function withRole(string $roleName): static
    {
        return $this->afterCreating(function (User $user) use ($roleName): void {
            $role = Role::query()->where('name', $roleName)->first();
            if ($role !== null) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }
        });
    }
}
