<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ipad_instances', 'last_seen_at')) {
            Schema::table('ipad_instances', function (Blueprint $table) {
                $table->dropColumn('last_seen_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ipad_instances', 'last_seen_at')) {
            Schema::table('ipad_instances', function (Blueprint $table) {
                $table->timestamp('last_seen_at')->nullable();
            });
        }
    }
};
