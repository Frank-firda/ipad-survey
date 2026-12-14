<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPO = 'Aan welke workshop heb je mee gedaan?';

    private const FIXED = 'Aan welke workshop heb je meegedaan?';

    /**
     * Correct the workshop prompt typo on existing rows.
     *
     * Matching is exact, so running this migration again changes nothing.
     */
    public function up(): void
    {
        DB::table('ipad_instances')
            ->where('question_text', self::TYPO)
            ->update(['question_text' => self::FIXED]);

        DB::table('ipad_instances')
            ->where('header_text', self::TYPO)
            ->update(['header_text' => self::FIXED]);
    }

    /**
     * Restore the previous prompt on rows that carry the corrected default.
     */
    public function down(): void
    {
        DB::table('ipad_instances')
            ->where('question_text', self::FIXED)
            ->update(['question_text' => self::TYPO]);

        DB::table('ipad_instances')
            ->where('header_text', self::FIXED)
            ->update(['header_text' => self::TYPO]);
    }
};
