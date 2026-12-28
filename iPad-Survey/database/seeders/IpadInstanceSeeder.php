<?php

namespace Database\Seeders;

use App\Models\IpadInstance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class IpadInstanceSeeder extends Seeder
{
    public function run(): void
    {
        $instances = [
            [
                'name' => 'iPad Receptie',
                'question_text' => 'Hoe was je ervaring vandaag?',
                'header_text' => 'We horen graag je mening.',
            ],
            [
                'name' => 'iPad Aula',
                'question_text' => 'Hoe tevreden ben je over de workshop?',
                'header_text' => 'Vertel ons wat je ervan vond.',
            ],
            [
                'name' => 'iPad Praktijklokaal',
                'question_text' => 'Hoe duidelijk was de uitleg?',
                'header_text' => 'Help ons te verbeteren.',
            ],
        ];

        foreach ($instances as $instance) {
            IpadInstance::updateOrCreate(
                ['name' => $instance['name']],
                [
                    'question_text' => $instance['question_text'],
                    'header_text' => $instance['header_text'],
                    'is_active' => true,
                    'pairing_code' => strtoupper(Str::random(12)),
                ]
            );
        }
    }
}
