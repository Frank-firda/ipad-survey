<?php

namespace Database\Factories;

use App\Models\AnswerOption;
use App\Models\IpadInstance;
use App\Models\WorkshopOption;
use Illuminate\Database\Eloquent\Factories\Factory;

class ResponseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ipad_instance_id' => IpadInstance::factory(),
            'answer_option_id' => AnswerOption::factory(),
            'workshop_option_id' => null,
            'answer_text' => fake()->optional()->sentence(),
        ];
    }
}
