<?php

namespace Database\Factories;

use App\Models\AnswerOption;
use App\Models\IpadInstance;
use App\Models\Response;
use App\Models\WorkshopOption;
use Illuminate\Database\Eloquent\Factories\Factory;

class ResponseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ipad_instance_id' => IpadInstance::factory(),
            'answer_option_id' => null,
            'workshop_option_id' => null,
            'answer_text' => 'Tevreden',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Response $response): void {
            $instance = $response->ipad_instance_id
                ? IpadInstance::query()->find($response->ipad_instance_id)
                : null;

            if (! $instance) {
                $instance = IpadInstance::factory()->create();
                $response->ipad_instance_id = $instance->id;
            }

            $answer = $response->answer_option_id
                ? AnswerOption::query()->find($response->answer_option_id)
                : null;

            if (! $answer || (int) $answer->ipad_instance_id !== (int) $instance->id) {
                $answer = $instance->answerOptions()->first()
                    ?? AnswerOption::factory()->create([
                        'ipad_instance_id' => $instance->id,
                        'value' => 1,
                        'text' => 'Tevreden',
                        'sort_order' => 1,
                    ]);
                $response->answer_option_id = $answer->id;
            }

            $workshop = $response->workshop_option_id
                ? WorkshopOption::query()->find($response->workshop_option_id)
                : null;

            if (! $workshop || (int) $workshop->ipad_instance_id !== (int) $instance->id) {
                $workshop = $instance->workshopOptions()->first()
                    ?? WorkshopOption::factory()->create([
                        'ipad_instance_id' => $instance->id,
                    ]);
                $response->workshop_option_id = $workshop->id;
            }

            $text = trim((string) ($answer->text ?: $response->answer_text));
            $response->answer_text = $text !== '' ? $text : 'Tevreden';
        });
    }
}
