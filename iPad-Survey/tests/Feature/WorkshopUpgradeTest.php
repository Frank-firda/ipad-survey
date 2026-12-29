<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkshopUpgradeTest extends TestCase
{
    public function test_upgrade_backfills_workshop_ids_from_existing_name_linked_rows(): void
    {
        $path = sys_get_temp_dir().'/ipad-upgrade-'.uniqid('', true).'.sqlite';
        touch($path);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        config([
            'database.connections.upgrade' => [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        Artisan::call('migrate:fresh', ['--database' => 'upgrade']);

        $schema = Schema::connection('upgrade');
        $db = DB::connection('upgrade');

        while ($schema->hasColumn('workshop_options', 'workshop_id')) {
            Artisan::call('migrate:rollback', ['--database' => 'upgrade', '--step' => 1]);
        }

        $this->assertFalse($schema->hasColumn('workshop_options', 'workshop_id'));

        $instanceId = $db->table('ipad_instances')->insertGetId([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-UPG1-0001',
            'is_active' => 1,
            'created_at' => now(),
        ]);
        $otherId = $db->table('ipad_instances')->insertGetId([
            'name' => 'iPad Aula',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-UPG1-0002',
            'is_active' => 1,
            'created_at' => now(),
        ]);

        $firstOptionId = $db->table('workshop_options')->insertGetId([
            'ipad_instance_id' => $instanceId,
            'text' => '  Gedeelde workshop  ',
        ]);
        $secondOptionId = $db->table('workshop_options')->insertGetId([
            'ipad_instance_id' => $otherId,
            'text' => 'Gedeelde workshop',
        ]);
        $caseOptionId = $db->table('workshop_options')->insertGetId([
            'ipad_instance_id' => $instanceId,
            'text' => 'gedeelde workshop',
        ]);

        $answerId = $db->table('answer_options')->insertGetId([
            'ipad_instance_id' => $instanceId,
            'value' => 1,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);
        $responseId = $db->table('responses')->insertGetId([
            'ipad_instance_id' => $instanceId,
            'workshop_option_id' => $firstOptionId,
            'answer_option_id' => $answerId,
            'answer_text' => 'Tevreden',
            'created_at' => now(),
        ]);

        Artisan::call('migrate', ['--database' => 'upgrade']);

        $first = $db->table('workshop_options')->where('id', $firstOptionId)->first();
        $second = $db->table('workshop_options')->where('id', $secondOptionId)->first();
        $cased = $db->table('workshop_options')->where('id', $caseOptionId)->first();

        $this->assertNotNull($first->workshop_id);
        $this->assertSame($first->workshop_id, $second->workshop_id);
        $this->assertNull($cased);
        $this->assertSame('Gedeelde workshop', $first->text);
        $this->assertSame('Gedeelde workshop', $db->table('workshops')->where('id', $first->workshop_id)->value('text'));
        $this->assertSame(1, $db->table('workshops')->whereRaw('lower(text) = ?', ['gedeelde workshop'])->count());
        $this->assertSame($firstOptionId, (int) $db->table('responses')->where('id', $responseId)->value('workshop_option_id'));
        $this->assertSame('Tevreden', $db->table('responses')->where('id', $responseId)->value('answer_text'));
        $this->assertSame(1, $db->table('responses')->count());
        $this->assertSame(1, $db->table('workshops')->where('text', 'Gedeelde workshop')->count());
    }
}
