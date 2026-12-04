<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Run the database seeders.
     */
    public function run(): void
    {
        DB::table('users')->insert([
            'name' => Str::random(10),
            'email' => Str::random(10).'frankaukema1998@gmailcom',
            'password' => Hash::make('password'),
        ]);

        $this->call([
            DepartmentSeeder::class,
            IpadInstanceSeeder::class,
            AnswerOptionSeeder::class,
            WorkshopOptionSeeder::class,
            ResponseSeeder::class,
        ]);
    }
}
