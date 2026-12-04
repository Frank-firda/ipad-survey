<?php

namespace Database\Factories;

use App\Models\IpadInstance;
use Illuminate\Database\Eloquent\Factories\Factory;

class AnswerOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ipad_instance_id' => IpadInstance::factory(),
            'value' => fake()->numberBetween(1, 5),
            'text' => fake()->randomElement([
                'Very good',
                'Good',
                'Average',
                'Bad',
                'Very bad',
            ]),
            'sort_order' => fake()->numberBetween(1, 5),
        ];
    }
}
