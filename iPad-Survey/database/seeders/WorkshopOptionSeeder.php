<?php

namespace Database\Seeders;

use App\Models\IpadInstance;
use App\Models\Workshop;
use Illuminate\Database\Seeder;

class WorkshopOptionSeeder extends Seeder
{
    public function run(): void
    {
        $workshops = [
            'iPad Receptie' => [
                'Workshop Techniek',
            ],

            'iPad Aula' => [
                'Workshop Media & Design',
                'Workshop Software Development',
            ],

            'iPad Praktijklokaal' => [
                'Workshop Zorg & Welzijn',
                'Workshop Ondernemen',
                'Workshop Techniek',
            ],
        ];

        foreach ($workshops as $ipadName => $options) {
            $ipad = IpadInstance::where('name', $ipadName)
                ->firstOrFail();

            foreach ($options as $option) {
                $catalog = Workshop::findOrCreateByName($option);

                $ipad->workshopOptions()->firstOrCreate(
                    ['workshop_id' => $catalog->id],
                    ['text' => $catalog->text],
                );
            }
        }
    }
}
