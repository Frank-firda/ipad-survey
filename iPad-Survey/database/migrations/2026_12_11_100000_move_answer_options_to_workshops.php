<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer_options', function (Blueprint $table) {
            $table->foreignId('workshop_option_id')
                ->nullable()
                ->constrained('workshop_options')
                ->cascadeOnDelete();
        });

        $options = DB::table('answer_options')->orderBy('id')->get();

        foreach ($options as $option) {
            if ($option->workshop_option_id !== null) {
                continue;
            }

            $workshops = DB::table('workshop_options')
                ->where('ipad_instance_id', $option->ipad_instance_id)
                ->orderBy('id')
                ->get();

            if ($workshops->isEmpty()) {
                continue;
            }

            $copies = [];

            foreach ($workshops as $index => $workshop) {
                if ($index === 0) {
                    DB::table('answer_options')->where('id', $option->id)->update([
                        'workshop_option_id' => $workshop->id,
                    ]);
                    $copies[$workshop->id] = $option->id;

                    continue;
                }

                $copies[$workshop->id] = DB::table('answer_options')->insertGetId([
                    'ipad_instance_id' => $option->ipad_instance_id,
                    'workshop_option_id' => $workshop->id,
                    'value' => $option->value,
                    'text' => $option->text,
                    'sort_order' => $option->sort_order,
                ]);
            }

            $fallbackWorkshopId = $workshops->first()->id;

            DB::table('responses')
                ->where('answer_option_id', $option->id)
                ->orderBy('id')
                ->get()
                ->each(function (object $response) use ($copies, $fallbackWorkshopId): void {
                    $workshopId = $response->workshop_option_id && isset($copies[$response->workshop_option_id])
                        ? $response->workshop_option_id
                        : $fallbackWorkshopId;

                    DB::table('responses')->where('id', $response->id)->update([
                        'answer_option_id' => $copies[$workshopId],
                        'workshop_option_id' => $workshopId,
                    ]);
                });
        }

        $orphanIds = DB::table('answer_options')->whereNull('workshop_option_id')->pluck('id');

        foreach ($orphanIds as $orphanId) {
            $inUse = DB::table('responses')->where('answer_option_id', $orphanId)->exists();

            if ($inUse) {
                throw new RuntimeException("Answer option {$orphanId} has responses but no workshop to attach to.");
            }

            DB::table('answer_options')->where('id', $orphanId)->delete();
        }

        Schema::table('answer_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ipad_instance_id');
        });

        Schema::table('answer_options', function (Blueprint $table) {
            $table->unsignedBigInteger('workshop_option_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('answer_options', function (Blueprint $table) {
            $table->foreignId('ipad_instance_id')
                ->nullable()
                ->constrained('ipad_instances')
                ->cascadeOnDelete();
        });

        DB::table('answer_options')->orderBy('id')->get()->each(function (object $option): void {
            $instanceId = DB::table('workshop_options')
                ->where('id', $option->workshop_option_id)
                ->value('ipad_instance_id');

            DB::table('answer_options')->where('id', $option->id)->update([
                'ipad_instance_id' => $instanceId,
            ]);
        });

        Schema::table('answer_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workshop_option_id');
        });
    }
};
