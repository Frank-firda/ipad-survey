<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workshops')) {
            Schema::create('workshops', function (Blueprint $table) {
                $table->id();
                $table->string('text', 255);
                $table->timestamp('archived_at')->nullable();
            });
        }

        $this->mergeCatalogDuplicates();
        $this->seedDefaults();
        $this->ensureUniqueName();

        if (! Schema::hasColumn('workshop_options', 'workshop_id')) {
            Schema::table('workshop_options', function (Blueprint $table) {
                $table->unsignedBigInteger('workshop_id')->nullable();
            });
        }

        $this->backfillWorkshopIds();
        $this->requireWorkshopId();
    }

    public function down(): void
    {
        if (Schema::hasColumn('workshop_options', 'workshop_id')) {
            Schema::table('workshop_options', function (Blueprint $table) {
                $table->dropForeign(['workshop_id']);
            });
            Schema::table('workshop_options', function (Blueprint $table) {
                $table->dropColumn('workshop_id');
            });
        }

        if (Schema::hasTable('workshops') && $this->hasUniqueName()) {
            Schema::table('workshops', function (Blueprint $table) {
                $table->dropUnique(['text']);
            });
        }
    }

    private function mergeCatalogDuplicates(): void
    {
        $keepers = [];

        foreach (DB::table('workshops')->orderBy('id')->get() as $workshop) {
            $trimmed = trim((string) $workshop->text);

            if ($trimmed === '') {
                DB::table('workshops')->where('id', $workshop->id)->delete();

                continue;
            }

            if ($trimmed !== $workshop->text) {
                DB::table('workshops')->where('id', $workshop->id)->update(['text' => $trimmed]);
            }

            if (! isset($keepers[$trimmed])) {
                $keepers[$trimmed] = $workshop->id;

                continue;
            }

            $keeperId = $keepers[$trimmed];

            if (Schema::hasColumn('workshop_options', 'workshop_id')) {
                DB::table('workshop_options')
                    ->where('workshop_id', $workshop->id)
                    ->update(['workshop_id' => $keeperId]);
            }

            if ($workshop->archived_at !== null) {
                $keeperArchived = DB::table('workshops')->where('id', $keeperId)->value('archived_at');

                if ($keeperArchived === null) {
                    DB::table('workshops')->where('id', $keeperId)->update([
                        'archived_at' => $workshop->archived_at,
                    ]);
                }
            }

            DB::table('workshops')->where('id', $workshop->id)->delete();
        }
    }

    private function seedDefaults(): void
    {
        foreach ($this->defaultNames() as $name) {
            $exists = DB::table('workshops')->where('text', $name)->exists();

            if (! $exists) {
                DB::table('workshops')->insert([
                    'text' => $name,
                    'archived_at' => null,
                ]);
            }
        }
    }

    private function ensureUniqueName(): void
    {
        if ($this->hasUniqueName()) {
            return;
        }

        Schema::table('workshops', function (Blueprint $table) {
            $table->unique('text');
        });
    }

    private function backfillWorkshopIds(): void
    {
        $catalog = DB::table('workshops')->pluck('id', 'text');

        foreach (DB::table('workshop_options')->orderBy('id')->get() as $option) {
            if ($option->workshop_id) {
                continue;
            }

            $trimmed = trim((string) $option->text);

            if ($trimmed === '') {
                $trimmed = 'Workshop '.$option->id;
            }

            if (! isset($catalog[$trimmed])) {
                $id = DB::table('workshops')->insertGetId([
                    'text' => $trimmed,
                    'archived_at' => $option->archived_at ?? null,
                ]);
                $catalog[$trimmed] = $id;
            }

            DB::table('workshop_options')->where('id', $option->id)->update([
                'workshop_id' => $catalog[$trimmed],
                'text' => $trimmed,
            ]);
        }
    }

    private function requireWorkshopId(): void
    {
        if (! Schema::hasColumn('workshop_options', 'workshop_id')) {
            return;
        }

        $foreignKeys = collect(Schema::getForeignKeys('workshop_options'))
            ->contains(fn (array $foreign) => in_array('workshop_id', $foreign['columns'], true));

        Schema::table('workshop_options', function (Blueprint $table) use ($foreignKeys) {
            $table->unsignedBigInteger('workshop_id')->nullable(false)->change();

            if (! $foreignKeys) {
                $table->foreign('workshop_id')
                    ->references('id')
                    ->on('workshops')
                    ->restrictOnDelete();
            }
        });
    }

    /**
     * @return list<string>
     */
    private function defaultNames(): array
    {
        $defaults = config('workshops.defaults', []);

        if (! is_array($defaults)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($name) => is_string($name) ? trim($name) : '', $defaults),
            fn (string $name) => $name !== '',
        ));
    }

    private function hasUniqueName(): bool
    {
        foreach (Schema::getIndexes('workshops') as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === ['text']) {
                return true;
            }
        }

        return false;
    }
};
