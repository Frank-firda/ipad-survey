<?php

namespace Database\Seeders;

use App\Models\IpadInstance;
use App\Models\Response;
use Illuminate\Database\Seeder;

class ResponseSeeder extends Seeder
{
    public function run(): void
    {
        $ipads = IpadInstance::with([
            'answerOptions',
            'workshopOptions',
        ])->get();

        foreach ($ipads as $ipad) {
            if (
                $ipad->answerOptions->isEmpty() ||
                $ipad->workshopOptions->isEmpty()
            ) {
                continue;
            }

            for ($i = 0; $i < 5; $i++) {
                $answerOption = $ipad->answerOptions->random();
                $workshopOption = $ipad->workshopOptions->random();

                $response = Response::factory()->make([
                    'ipad_instance_id' => $ipad->id,
                    'answer_option_id' => $answerOption->id,
                    'workshop_option_id' => $workshopOption->id,
                    'answer_text' => $answerOption->text,
                ]);

                // Save through the iPad relationship.
                $ipad->responses()->save($response);
            }
        }
    }
}
