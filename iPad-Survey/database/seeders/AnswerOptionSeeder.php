<?php

namespace Database\Seeders;

use App\Models\IpadInstance;
use App\Models\AnswerOption;
use Illuminate\Database\Seeder;

class AnswerOptionSeeder extends Seeder
{
    public function run(): void
    {
        $options = [
            'Reception iPad' => [
                'Very good',
                'Good',
                'Average',
                'Bad',
                'Very bad',
            ],

            'Sales iPad' => [
                'Excellent',
                'Satisfied',
                'Neutral',
                'Unsatisfied',
            ],

            'Support iPad' => [
                'Very helpful',
                'Helpful',
                'Not helpful',
            ],
        ];

        foreach ($options as $ipadName => $answers) {
            $ipad = IpadInstance::where('name', $ipadName)
                ->firstOrFail();

            foreach ($ipad->workshopOptions as $workshop) {
                foreach ($answers as $index => $answer) {
                    AnswerOption::updateOrCreate(
                        [
                            'workshop_option_id' => $workshop->id,
                            'sort_order' => $index + 1,
                        ],
                        [
                            'value' => $index + 1,
                            'text' => $answer,
                        ]
                    );
                }
            }
        }
    }
}
