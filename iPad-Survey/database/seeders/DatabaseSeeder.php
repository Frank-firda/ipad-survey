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
            'email' => env('ADMIN_MAIL'),
            'password' => Hash::make(env('ADMIN_PASSWORD')),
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
