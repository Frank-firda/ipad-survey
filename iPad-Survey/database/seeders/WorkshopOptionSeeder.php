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
            'Reception iPad' => [
                'Workshop A',
            ],

            'Sales iPad' => [
                'Workshop B',
                'Workshop C',
            ],

            'Support iPad' => [
                'Workshop D',
                'Workshop E',
                'Workshop F',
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
