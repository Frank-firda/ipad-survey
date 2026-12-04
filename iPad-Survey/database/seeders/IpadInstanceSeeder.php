<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\IpadInstance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class IpadInstanceSeeder extends Seeder
{
    public function run(): void
    {
        $instances = [
            [
                'name' => 'Reception iPad',
                'department' => 'Reception',
                'question_text' => 'How was your experience today?',
                'header_text' => 'We value your feedback!',
            ],
            [
                'name' => 'Sales iPad',
                'department' => 'Sales',
                'question_text' => 'How satisfied are you with our service?',
                'header_text' => 'Tell us what you think!',
            ],
            [
                'name' => 'Support iPad',
                'department' => 'Customer Support',
                'question_text' => 'How helpful was our support team?',
                'header_text' => 'Help us improve!',
            ],
        ];

        foreach ($instances as $instance) {
            $department = Department::where(
                'name',
                $instance['department']
            )->firstOrFail();

            $ipad = IpadInstance::updateOrCreate(
                ['name' => $instance['name']],
                [
                    'department_id' => $department->id,
                    'question_text' => $instance['question_text'],
                    'header_text' => $instance['header_text'],
                    'is_active' => true,
                    'pairing_code' => strtoupper(Str::random(12)),
                ]
            );
        }
    }
}
