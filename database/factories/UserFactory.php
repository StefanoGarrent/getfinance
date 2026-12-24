<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'username' => fake()->unique()->bothify('user####??'), 'is_active' => true, 'password' => 'password'];
    }

    public function role(string ...$roles): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncRoles($roles));
    }
}
