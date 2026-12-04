<?php

namespace Database\Factories;

use App\Models\IpadInstance;
use Illuminate\Database\Eloquent\Factories\Factory;

class WorkshopOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ipad_instance_id' => IpadInstance::factory(),
            'text' => 'Workshop ' . fake()->unique()->word(),
        ];
    }
}
