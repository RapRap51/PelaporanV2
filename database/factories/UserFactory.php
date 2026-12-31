<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(fn (User $u) => $u->beriFungsi('pelaksana'));
    }

    public function denganFungsi(string ...$fungsi): static
    {
        return $this->afterCreating(fn (User $u) => $u->beriFungsi(...$fungsi));
    }

    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'nama' => fake()->name(),
            'password' => 'rahasia-panjang',
            'harus_ganti' => false,
            'aktif' => true,
        ];
    }
}