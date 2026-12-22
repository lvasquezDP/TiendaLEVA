<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'price' => fake()->randomFloat(2, 0, 100),
            'currency' => 'MXN',
            'interval' => 'monthly',
            'description' => fake()->sentence(),
            'is_active' => true,
            'features' => null,
        ];
    }
}
