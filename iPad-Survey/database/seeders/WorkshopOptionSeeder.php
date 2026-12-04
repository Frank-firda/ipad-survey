<?php

namespace Database\Seeders;

use App\Models\IpadInstance;
use App\Models\WorkshopOption;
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
                $ipad->workshopOptions()->firstOrCreate([
                    'text' => $option,
                ]);
            }
        }
    }
}
