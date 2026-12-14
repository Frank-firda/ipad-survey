<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add a nullable unique client id so a kiosk retry can be stored once.
     *
     * The column check makes a second run a no-op.
     */
    public function up(): void
    {
        if (Schema::hasColumn('responses', 'client_uuid')) {
            return;
        }

        Schema::table('responses', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('responses', 'client_uuid')) {
            return;
        }

        Schema::table('responses', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
