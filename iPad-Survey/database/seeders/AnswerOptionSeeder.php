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
            'iPad Receptie' => [
                'Zeer tevreden',
                'Tevreden',
                'Neutraal',
                'Ontevreden',
                'Zeer ontevreden',
            ],

            'iPad Aula' => [
                'Uitstekend',
                'Tevreden',
                'Neutraal',
                'Ontevreden',
            ],

            'iPad Praktijklokaal' => [
                'Heel duidelijk',
                'Duidelijk',
                'Onduidelijk',
            ],
        ];

        foreach ($options as $ipadName => $answers) {
            $ipad = IpadInstance::where('name', $ipadName)
                ->firstOrFail();

            foreach ($answers as $index => $answer) {
                AnswerOption::updateOrCreate(
                    [
                        'ipad_instance_id' => $ipad->id,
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
