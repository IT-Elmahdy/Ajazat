<?php

namespace Database\Factories;

use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class LeaveBalanceFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $entitled = fake()->randomElement([10, 14, 21, 30]);
        $used = fake()->numberBetween(0, $entitled);

        return [
            // Suppress model events so auto-created balances do not collide
            // with the balance this factory is about to insert.
            'user_id' => fn () => User::withoutEvents(fn () => User::factory()->create()->getKey()),
            'leave_type_id' => fn () => LeaveType::withoutEvents(fn () => LeaveType::factory()->create()->getKey()),
            'year' => now()->year,
            'opening_balance_days' => 0,
            'entitled_days' => $entitled,
            'used_days' => $used,
            'adjustment_days' => 0,
        ];
    }
}
