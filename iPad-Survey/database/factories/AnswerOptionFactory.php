<?php

namespace Database\Factories;

use App\Models\WorkshopOption;
use Illuminate\Database\Eloquent\Factories\Factory;

class AnswerOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workshop_option_id' => WorkshopOption::factory(),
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
