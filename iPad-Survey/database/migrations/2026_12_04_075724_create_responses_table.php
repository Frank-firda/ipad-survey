<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ipad_instance_id')
                ->constrained('ipad_instances')
                ->cascadeOnDelete();

            $table->foreignId('answer_option_id')
                ->constrained('answer_options')
                ->cascadeOnDelete();

            $table->foreignId('workshop_option_id')
                ->nullable()
                ->constrained('workshop_options')
                ->nullOnDelete();

            $table->string('answer_text', 255);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responses');
    }
};
