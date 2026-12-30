<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\Workshop;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_waits_when_the_database_is_busy(): void
    {
        $this->assertSame(5000, config('database.connections.sqlite.busy_timeout'));
        $this->assertSame(5000, (int) DB::selectOne('pragma busy_timeout')->timeout);
    }

    public function test_workshop_names_are_unique_regardless_of_case(): void
    {
        Workshop::query()->create([
            'text' => 'Robotica',
            'archived_at' => null,
        ]);

        $this->expectException(QueryException::class);

        Workshop::query()->create([
            'text' => 'robotica',
            'archived_at' => null,
        ]);
    }

    public function test_an_ipad_cannot_link_the_same_workshop_twice(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DB01-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);

        $this->expectException(QueryException::class);

        DB::table('workshop_options')->insert([
            'ipad_instance_id' => $instance->id,
            'workshop_id' => $workshop->workshop_id,
            'text' => 'Workshop Techniek',
        ]);
    }

    public function test_an_ipad_cannot_store_more_than_five_answer_options(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DB01-0002',
        ]);

        foreach (['Een', 'Twee', 'Drie', 'Vier', 'Vijf'] as $index => $text) {
            $instance->answerOptions()->create([
                'value' => $index + 1,
                'text' => $text,
                'sort_order' => $index + 1,
            ]);
        }

        $this->expectException(QueryException::class);

        $instance->answerOptions()->create([
            'value' => 6,
            'text' => 'Zes',
            'sort_order' => 6,
        ]);
    }

    public function test_an_ipad_cannot_drop_below_two_answer_options(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DB01-0003',
        ]);
        $first = $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Ontevreden',
            'sort_order' => 1,
        ]);
        $instance->answerOptions()->create([
            'value' => 2,
            'text' => 'Tevreden',
            'sort_order' => 2,
        ]);

        $this->expectException(QueryException::class);

        $first->delete();
    }

    public function test_deleting_an_ipad_without_answers_still_removes_its_options(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DB01-0004',
        ]);
        $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Ontevreden',
            'sort_order' => 1,
        ]);
        $instance->answerOptions()->create([
            'value' => 2,
            'text' => 'Tevreden',
            'sort_order' => 2,
        ]);

        $instance->delete();

        $this->assertDatabaseMissing('ipad_instances', ['id' => $instance->id]);
        $this->assertDatabaseCount('answer_options', 0);
    }

    public function test_constraint_migration_merges_case_duplicates_and_repeated_links(): void
    {
        $migration = include database_path('migrations/2026_12_29_020000_add_workshop_and_answer_option_constraints.php');
        $migration->down();

        $keeper = Workshop::query()->create([
            'text' => 'Robotica',
            'archived_at' => null,
        ]);
        DB::table('workshops')->insert([
            'text' => 'robotica',
            'archived_at' => null,
        ]);
        $duplicateId = (int) DB::table('workshops')->where('text', 'robotica')->value('id');

        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DB01-0005',
        ]);
        $firstLink = $instance->workshopOptions()->create(['text' => 'Robotica']);
        DB::table('workshop_options')->insert([
            'ipad_instance_id' => $instance->id,
            'workshop_id' => $duplicateId,
            'text' => 'robotica',
        ]);
        $answer = $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $firstLink->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Tevreden',
        ]);

        $migration->up();

        $this->assertSame(1, Workshop::query()->whereRaw('lower(text) = ?', ['robotica'])->count());
        $this->assertSame(1, $instance->workshopOptions()->count());
        $this->assertSame($keeper->id, $instance->workshopOptions()->first()->workshop_id);
        $this->assertSame(1, $instance->responses()->count());
        $this->assertSame($firstLink->id, $instance->responses()->first()->workshop_option_id);
    }
}
