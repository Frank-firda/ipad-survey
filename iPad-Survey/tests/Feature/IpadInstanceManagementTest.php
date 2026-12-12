<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IpadInstanceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_store_custom_workshop_names(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => ['  Open dag robotica  ', 'Workshop Techniek', 'Eigen keuze'],
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasNoErrors();

        $instance = IpadInstance::with('workshopOptions')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['Open dag robotica', 'Workshop Techniek', 'Eigen keuze'],
            $instance->workshopOptions->pluck('text')->all(),
        );
    }

    public function test_more_than_five_custom_workshops_are_allowed_and_duplicates_are_rejected(): void
    {
        $admin = User::factory()->create();
        $names = array_map(fn (int $index) => 'Workshop '.$index, range(1, 6));

        $this->actingAs($admin)
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => $names,
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasNoErrors();

        $this->assertSame(6, IpadInstance::firstOrFail()->workshopOptions()->count());

        $this->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Dubbel',
                'workshops' => ['Robotica', 'robotica'],
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors('workshops.1');

        $this->assertDatabaseMissing('ipad_instances', ['name' => 'iPad Dubbel']);

        $tooMany = array_map(fn (int $index) => 'Naam '.$index, range(1, 51));
        $this->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'Te veel',
                'workshops' => $tooMany,
            ])
            ->assertSessionHasErrors('workshops');
    }

    public function test_workshops_with_responses_cannot_be_removed(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-7777-GGGG',
        ]);
        $kept = $instance->workshopOptions()->create(['text' => 'Blijft']);
        $used = $instance->workshopOptions()->create(['text' => 'Heeft antwoorden']);
        $answer = $used->answerOptions()->create([
            'value' => 1,
            'text' => 'Goed',
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $used->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Goed',
        ]);

        $this->actingAs($admin)
            ->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'workshops' => ['Blijft'],
            ])
            ->assertRedirect(route('ipad-instances.edit', $instance))
            ->assertSessionHasErrors('workshops');

        $this->assertDatabaseHas('workshop_options', ['id' => $used->id, 'text' => 'Heeft antwoorden']);
        $this->assertDatabaseHas('responses', ['workshop_option_id' => $used->id]);

        $this->put(route('ipad-instances.update', $instance), [
            'name' => 'iPad Hal',
            'workshops' => ['Blijft', 'Heeft antwoorden', 'Nieuw'],
            'answer_options' => [
                'Heeft antwoorden' => [
                    ['id' => $answer->id, 'text' => 'Goed'],
                    ['text' => 'Prima'],
                ],
            ],
        ])->assertRedirect(route('ipad-instances.show', $instance));

        $this->assertDatabaseHas('workshop_options', ['id' => $kept->id]);
        $this->assertDatabaseHas('workshop_options', [
            'ipad_instance_id' => $instance->id,
            'text' => 'Nieuw',
        ]);
    }

    public function test_header_and_question_text_can_be_stored_and_default_to_the_corrected_prompt(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('ipad-instances.store'), [
                'name' => 'Standaard',
                'workshops' => ['Workshop Techniek'],
            ])
            ->assertRedirect(route('ipad-instances.create'));

        $created = IpadInstance::where('name', 'Standaard')->firstOrFail();
        $this->assertSame(IpadInstance::DEFAULT_PROMPT, $created->header_text);
        $this->assertSame('Aan welke workshop heb je meegedaan?', $created->question_text);
        $this->assertSame(IpadInstance::DEFAULT_PROMPT, IpadInstance::factory()->make()->question_text);

        $this->post(route('ipad-instances.store'), [
            'name' => 'Aangepast',
            'header_text' => 'Welkom bij de open dag',
            'question_text' => 'Welke workshop bezocht je?',
            'workshops' => ['Workshop Media & Design'],
        ])->assertSessionHasNoErrors();

        $custom = IpadInstance::where('name', 'Aangepast')->firstOrFail();
        $this->assertSame('Welkom bij de open dag', $custom->header_text);
        $this->assertSame('Welke workshop bezocht je?', $custom->question_text);

        $this->from(route('ipad-instances.edit', $custom))
            ->put(route('ipad-instances.update', $custom), [
                'name' => 'Aangepast',
                'header_text' => 'Nieuwe kop',
                'question_text' => 'Nieuwe vraag?',
                'workshops' => ['Workshop Media & Design'],
            ])
            ->assertRedirect(route('ipad-instances.show', $custom))
            ->assertSessionHasNoErrors();

        $custom->refresh();
        $this->assertSame('Nieuwe kop', $custom->header_text);
        $this->assertSame('Nieuwe vraag?', $custom->question_text);

        $this->put(route('ipad-instances.update', $custom), [
            'name' => 'Aangepast hernoemd',
            'workshops' => ['Workshop Media & Design'],
        ])->assertSessionHasNoErrors();

        $custom->refresh();
        $this->assertSame('Aangepast hernoemd', $custom->name);
        $this->assertSame('Nieuwe kop', $custom->header_text);
        $this->assertSame('Nieuwe vraag?', $custom->question_text);

        $this->from(route('ipad-instances.edit', $custom))
            ->put(route('ipad-instances.update', $custom), [
                'name' => 'Aangepast hernoemd',
                'question_text' => '',
                'workshops' => ['Workshop Media & Design'],
            ])
            ->assertSessionHasErrors('question_text');
    }

    public function test_prompt_typo_migration_is_idempotent(): void
    {
        $typo = 'Aan welke workshop heb je mee gedaan?';
        $fixed = 'Aan welke workshop heb je meegedaan?';

        $typoId = DB::table('ipad_instances')->insertGetId([
            'name' => 'Oude tekst',
            'header_text' => $typo,
            'question_text' => $typo,
            'is_active' => 1,
            'pairing_code' => 'FIR-TYPO-0001',
            'created_at' => now(),
        ]);
        $customId = DB::table('ipad_instances')->insertGetId([
            'name' => 'Eigen tekst',
            'header_text' => null,
            'question_text' => 'Hoe was de workshop?',
            'is_active' => 1,
            'pairing_code' => 'FIR-TYPO-0002',
            'created_at' => now(),
        ]);
        $alreadyFixedId = DB::table('ipad_instances')->insertGetId([
            'name' => 'Al goed',
            'header_text' => $fixed,
            'question_text' => $fixed,
            'is_active' => 1,
            'pairing_code' => 'FIR-TYPO-0003',
            'created_at' => now(),
        ]);

        $migration = include database_path('migrations/2026_12_12_160000_fix_meegedaan_prompt_typo.php');
        $migration->up();
        $migration->up();

        $this->assertSame($fixed, DB::table('ipad_instances')->where('id', $typoId)->value('question_text'));
        $this->assertSame($fixed, DB::table('ipad_instances')->where('id', $typoId)->value('header_text'));
        $this->assertNull(DB::table('ipad_instances')->where('id', $customId)->value('header_text'));
        $this->assertSame('Hoe was de workshop?', DB::table('ipad_instances')->where('id', $customId)->value('question_text'));
        $this->assertSame($fixed, DB::table('ipad_instances')->where('id', $alreadyFixedId)->value('question_text'));
    }

    public function test_index_lists_active_instances_unless_another_status_is_requested(): void
    {
        $active = IpadInstance::create([
            'name' => 'Actieve iPad',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-ACT1-0001',
            'is_active' => true,
        ]);
        $inactive = IpadInstance::create([
            'name' => 'Inactieve iPad',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-ACT1-0002',
            'is_active' => false,
        ]);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('ipad-instances.index'))
            ->assertOk()
            ->assertViewHas('status', 'active')
            ->assertViewHas('instances', fn ($instances) => $instances->pluck('id')->all() === [$active->id])
            ->assertSee('Actieve iPad')
            ->assertDontSee('Inactieve iPad');

        $this->get(route('ipad-instances.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('status', 'inactive')
            ->assertSee('Inactieve iPad')
            ->assertDontSee('Actieve iPad');

        $this->get(route('ipad-instances.index', ['status' => 'all']))
            ->assertOk()
            ->assertViewHas('status', 'all')
            ->assertSee('Actieve iPad')
            ->assertSee('Inactieve iPad');

        $this->from(route('ipad-instances.index'))
            ->get(route('ipad-instances.index', ['status' => 'archived']))
            ->assertRedirect(route('ipad-instances.index'))
            ->assertSessionHasErrors('status');
    }

    public function test_active_state_can_be_toggled_or_set_explicitly(): void
    {
        $instance = IpadInstance::create([
            'name' => 'Schakel iPad',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-TOG1-0001',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('ipad-instances.index'))
            ->patch(route('ipad-instances.toggle', $instance))
            ->assertRedirect(route('ipad-instances.index'))
            ->assertSessionHas('status', 'De iPad-instantie is gedeactiveerd.');
        $this->assertFalse($instance->fresh()->is_active);

        $this->post(route('ipad-instances.toggle', $instance))
            ->assertRedirect(route('ipad-instances.index'))
            ->assertSessionHas('status', 'De iPad-instantie is geactiveerd.');
        $this->assertTrue($instance->fresh()->is_active);

        $this->patch(route('ipad-instances.toggle', $instance), ['is_active' => false])
            ->assertSessionHas('status', 'De iPad-instantie is gedeactiveerd.');
        $this->patch(route('ipad-instances.toggle', $instance), ['is_active' => false])
            ->assertSessionHas('status', 'De iPad-instantie is gedeactiveerd.');
        $this->assertFalse($instance->fresh()->is_active);

        $this->patch(route('ipad-instances.toggle', $instance), ['is_active' => 'nope'])
            ->assertSessionHasErrors('is_active');
        $this->assertFalse($instance->fresh()->is_active);

        $this->post('/logout');
        $this->patch(route('ipad-instances.toggle', $instance))
            ->assertRedirect(route('login'));
    }

    public function test_admins_can_delete_an_instance_and_its_responses(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'Weg ermee',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DEL1-0001',
        ]);
        $other = IpadInstance::create([
            'name' => 'Blijft staan',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-DEL1-0002',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $workshop->answerOptions()->create([
            'value' => 1,
            'text' => 'Goed',
            'sort_order' => 1,
        ]);
        $response = $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Goed',
        ]);

        $this->actingAs($admin)
            ->delete(route('ipad-instances.destroy', $instance))
            ->assertRedirect(route('ipad-instances.index'))
            ->assertSessionHas('status', 'De iPad-instantie is verwijderd.');

        $this->assertDatabaseMissing('ipad_instances', ['id' => $instance->id]);
        $this->assertDatabaseMissing('workshop_options', ['id' => $workshop->id]);
        $this->assertDatabaseMissing('answer_options', ['id' => $answer->id]);
        $this->assertDatabaseMissing('responses', ['id' => $response->id]);
        $this->assertDatabaseHas('ipad_instances', ['id' => $other->id]);

        $this->delete(route('ipad-instances.destroy', $instance))->assertNotFound();

        $this->post('/logout');
        $this->delete(route('ipad-instances.destroy', $other))
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('ipad_instances', ['id' => $other->id]);
    }
}
