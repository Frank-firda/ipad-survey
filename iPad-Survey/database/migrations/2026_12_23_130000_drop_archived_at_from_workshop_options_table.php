<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('workshop_options', 'archived_at')) {
            Schema::table('workshop_options', function (Blueprint $table) {
                $table->dropColumn('archived_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('workshop_options', 'archived_at')) {
            Schema::table('workshop_options', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable();
            });
        }
    }
};
