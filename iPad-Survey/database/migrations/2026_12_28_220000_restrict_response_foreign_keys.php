<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('responses', function (Blueprint $table) {
            $table->dropForeign(['ipad_instance_id']);
            $table->dropForeign(['answer_option_id']);
            $table->dropForeign(['workshop_option_id']);
        });

        Schema::table('responses', function (Blueprint $table) {
            $table->foreign('ipad_instance_id')
                ->references('id')
                ->on('ipad_instances')
                ->restrictOnDelete();

            $table->foreign('answer_option_id')
                ->references('id')
                ->on('answer_options')
                ->restrictOnDelete();

            $table->foreign('workshop_option_id')
                ->references('id')
                ->on('workshop_options')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('responses', function (Blueprint $table) {
            $table->dropForeign(['ipad_instance_id']);
            $table->dropForeign(['answer_option_id']);
            $table->dropForeign(['workshop_option_id']);
        });

        Schema::table('responses', function (Blueprint $table) {
            $table->foreign('ipad_instance_id')
                ->references('id')
                ->on('ipad_instances')
                ->cascadeOnDelete();

            $table->foreign('answer_option_id')
                ->references('id')
                ->on('answer_options')
                ->cascadeOnDelete();

            $table->foreign('workshop_option_id')
                ->references('id')
                ->on('workshop_options')
                ->nullOnDelete();
        });
    }
};
