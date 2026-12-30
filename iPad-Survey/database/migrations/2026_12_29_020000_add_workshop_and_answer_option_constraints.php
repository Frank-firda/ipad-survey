<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->mergeCaseInsensitiveWorkshopDuplicates();
        $this->deduplicateWorkshopLinks();
        $this->assertAnswerOptionCounts();

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS workshops_text_lower_unique ON workshops (lower(text))');

        Schema::table('workshop_options', function (Blueprint $table) {
            $table->unique(['ipad_instance_id', 'workshop_id'], 'workshop_options_instance_workshop_unique');
        });

        DB::statement('DROP TRIGGER IF EXISTS answer_options_max_five');
        DB::statement(<<<'SQL'
            CREATE TRIGGER answer_options_max_five
            BEFORE INSERT ON answer_options
            FOR EACH ROW
            WHEN (
                SELECT COUNT(*) FROM answer_options WHERE ipad_instance_id = NEW.ipad_instance_id
            ) >= 5
            BEGIN
                SELECT RAISE(ABORT, 'Een iPad mag maximaal 5 antwoordopties hebben.');
            END
        SQL);

        DB::statement('DROP TRIGGER IF EXISTS answer_options_min_two');
        DB::statement(<<<'SQL'
            CREATE TRIGGER answer_options_min_two
            BEFORE DELETE ON answer_options
            FOR EACH ROW
            WHEN (
                EXISTS (SELECT 1 FROM ipad_instances WHERE id = OLD.ipad_instance_id)
                AND (
                    SELECT COUNT(*) FROM answer_options WHERE ipad_instance_id = OLD.ipad_instance_id
                ) <= 2
            )
            BEGIN
                SELECT RAISE(ABORT, 'Een iPad moet minimaal 2 antwoordopties houden.');
            END
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS answer_options_min_two');
        DB::statement('DROP TRIGGER IF EXISTS answer_options_max_five');

        Schema::table('workshop_options', function (Blueprint $table) {
            $table->dropUnique('workshop_options_instance_workshop_unique');
        });

        DB::statement('DROP INDEX IF EXISTS workshops_text_lower_unique');
    }

    private function mergeCaseInsensitiveWorkshopDuplicates(): void
    {
        $keepers = [];

        foreach (DB::table('workshops')->orderBy('id')->get() as $workshop) {
            $key = mb_strtolower(trim((string) $workshop->text));

            if ($key === '') {
                continue;
            }

            if (! isset($keepers[$key])) {
                $keepers[$key] = $workshop;

                continue;
            }

            $keeper = $keepers[$key];

            DB::table('workshop_options')
                ->where('workshop_id', $workshop->id)
                ->update([
                    'workshop_id' => $keeper->id,
                    'text' => $keeper->text,
                ]);

            if ($workshop->archived_at === null && $keeper->archived_at !== null) {
                DB::table('workshops')->where('id', $keeper->id)->update(['archived_at' => null]);
                $keeper->archived_at = null;
            }

            DB::table('workshops')->where('id', $workshop->id)->delete();
        }
    }

    private function deduplicateWorkshopLinks(): void
    {
        $groups = DB::table('workshop_options')
            ->select('ipad_instance_id', 'workshop_id', DB::raw('MIN(id) as keeper_id'), DB::raw('COUNT(*) as total'))
            ->groupBy('ipad_instance_id', 'workshop_id')
            ->having('total', '>', 1)
            ->get();

        foreach ($groups as $group) {
            $duplicateIds = DB::table('workshop_options')
                ->where('ipad_instance_id', $group->ipad_instance_id)
                ->where('workshop_id', $group->workshop_id)
                ->where('id', '!=', $group->keeper_id)
                ->pluck('id');

            foreach ($duplicateIds as $duplicateId) {
                DB::table('responses')
                    ->where('workshop_option_id', $duplicateId)
                    ->update(['workshop_option_id' => $group->keeper_id]);

                DB::table('workshop_options')->where('id', $duplicateId)->delete();
            }
        }
    }

    private function assertAnswerOptionCounts(): void
    {
        $invalid = DB::table('answer_options')
            ->select('ipad_instance_id', DB::raw('COUNT(*) as total'))
            ->groupBy('ipad_instance_id')
            ->having('total', '>', 5)
            ->pluck('ipad_instance_id');

        if ($invalid->isNotEmpty()) {
            throw new RuntimeException(
                'Kan de antwoordoptieregel niet toevoegen: iPad-instanties met meer dan 5 opties: '.$invalid->implode(', ').'.'
            );
        }
    }
};
