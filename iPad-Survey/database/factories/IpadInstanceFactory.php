<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\IpadInstance;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class IpadInstanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'header_text' => IpadInstance::DEFAULT_PROMPT,
            'is_active' => true,
            'question_text' => IpadInstance::DEFAULT_PROMPT,
            'pairing_code' => strtoupper(Str::random(12)),
            'last_seen_at' => null,
            'department_id' => Department::factory(),
        ];
    }
}
