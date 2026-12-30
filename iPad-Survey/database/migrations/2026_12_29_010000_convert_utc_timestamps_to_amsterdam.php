<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Existing rows were stored while the app timezone was UTC.
     * Convert those naive timestamps to Europe/Amsterdam so displayed
     * times and date filters match Dutch local time.
     *
     * @var array<string, list<string>>
     */
    private const COLUMNS = [
        'users' => ['email_verified_at', 'created_at', 'updated_at'],
        'password_reset_tokens' => ['created_at'],
        'ipad_instances' => ['created_at'],
        'responses' => ['created_at'],
        'workshops' => ['archived_at'],
    ];

    public function up(): void
    {
        $this->shiftTimestamps('UTC', 'Europe/Amsterdam');
    }

    public function down(): void
    {
        $this->shiftTimestamps('Europe/Amsterdam', 'UTC');
    }

    private function shiftTimestamps(string $from, string $to): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $existing = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn($table, $column),
            ));

            if ($existing === []) {
                continue;
            }

            $query = DB::table($table)->orderBy($this->orderColumn($table));

            foreach ($query->get() as $row) {
                $updates = [];

                foreach ($existing as $column) {
                    $value = $row->{$column} ?? null;

                    if (! is_string($value) || $value === '') {
                        continue;
                    }

                    $updates[$column] = Carbon::parse($value, $from)
                        ->timezone($to)
                        ->format('Y-m-d H:i:s');
                }

                if ($updates === []) {
                    continue;
                }

                DB::table($table)
                    ->where($this->orderColumn($table), $row->{$this->orderColumn($table)})
                    ->update($updates);
            }
        }
    }

    private function orderColumn(string $table): string
    {
        return $table === 'password_reset_tokens' ? 'email' : 'id';
    }
};
