<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const PRESETS = [
        'Workshop Software Development',
        'Workshop Media & Design',
        'Workshop Techniek',
        'Workshop Zorg & Welzijn',
        'Workshop Ondernemen',
    ];

    public function up(): void
    {
        Schema::create('workshops', function (Blueprint $table) {
            $table->id();
            $table->string('text', 255);
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('workshop_options', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });

        $names = [];

        foreach (self::PRESETS as $preset) {
            $names[mb_strtolower($preset)] = $preset;
        }

        foreach (DB::table('workshop_options')->orderBy('id')->pluck('text') as $text) {
            $trimmed = trim((string) $text);

            if ($trimmed === '') {
                continue;
            }

            $key = mb_strtolower($trimmed);

            if (! isset($names[$key])) {
                $names[$key] = $trimmed;
            }
        }

        foreach ($names as $name) {
            DB::table('workshops')->insert([
                'text' => $name,
                'archived_at' => null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('workshop_options', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });

        Schema::dropIfExists('workshops');
    }
};
