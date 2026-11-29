<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OutletChangeRequest>
 */
class OutletChangeRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'submitted_by' => User::factory()->asm(),
            'status' => 'pending',
            'changes' => [],
            'reason' => fake()->sentence(),
            'decided_by' => null,
            'decided_at' => null,
            'rejection_note' => null,
            'applied_at' => null,
        ];
    }
}
