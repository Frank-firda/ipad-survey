<?php

namespace Database\Factories;

use App\Models\IpadInstance;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;

class WorkshopOptionFactory extends Factory
{
    public function definition(): array
    {
        $text = 'Workshop '.fake()->unique()->word();

        return [
            'ipad_instance_id' => IpadInstance::factory(),
            'workshop_id' => fn () => Workshop::findOrCreateByName($text)->id,
            'text' => $text,
        ];
    }
}
