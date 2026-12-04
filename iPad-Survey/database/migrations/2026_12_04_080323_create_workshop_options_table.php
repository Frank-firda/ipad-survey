<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_options', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ipad_instance_id')
                ->constrained('ipad_instances')
                ->cascadeOnDelete();

            $table->string('text', 255);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_options');
    }
};
