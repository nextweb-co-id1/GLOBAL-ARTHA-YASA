<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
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
            'name'           => fake()->name(),
            // Sesuai aturan username: 4–30 karakter, huruf kecil, angka, titik, underscore.
            'username'       => fake()->unique()->regexify('[a-z]{4}[a-z0-9._]{2,10}'),
            'password'       => static::$password ??= Hash::make('password'),
            'role'           => 'sales',
            'is_active'      => true,
            'approval_status' => 'approved',
            'remember_token' => Str::random(10),
            'joined_at'      => now()->subDays(fake()->numberBetween(1, 365))->toDateString(),
        ];
    }

    /** Sales (sama dengan default definition; untuk keterbacaan test). */
    public function sales(): static
    {
        return $this->state(fn () => ['role' => 'sales']);
    }

    public function asm(): static
    {
        return $this->state(fn () => ['role' => 'asm', 'asm_id' => null]);
    }

    public function master(): static
    {
        return $this->state(fn () => ['role' => 'master', 'asm_id' => null]);
    }

    public function logistik(): static
    {
        return $this->state(fn () => ['role' => 'logistik', 'asm_id' => null]);
    }

    /**
     * Akun Sales yang diajukan ASM dan masih menunggu persetujuan Master.
     */
    public function pending(): static
    {
        return $this->state(fn () => ['approval_status' => 'pending', 'approved_by' => null, 'approved_at' => null]);
    }

    public function rejected(?string $note = null): static
    {
        return $this->state(fn () => [
            'approval_status' => 'rejected',
            'approved_by' => null,
            'approved_at' => null,
            'rejection_note' => $note,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withArea(\App\Models\Area $area): static
    {
        return $this->state(fn () => ['area_id' => $area->id]);
    }
}
