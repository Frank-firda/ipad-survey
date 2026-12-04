<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ipad_instances', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->text('header_text')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->text('question_text');
            $table->string('pairing_code', 128)->unique();
            $table->timestamp('last_seen_at')->nullable();

            $table->foreignId('department_id')
                ->nullable()
                ->constrained('departments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ipad_instances');
    }
};
