<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\Response;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WorkshopCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_workshop_is_shared_between_two_instances_by_id(): void
    {
        $catalog = Workshop::findOrCreateByName('Workshop Techniek');
        [$first, $firstOption] = $this->instanceWithCatalog('iPad Hal', 'FIR-SHR1-0001', $catalog);
        [$second, $secondOption] = $this->instanceWithCatalog('iPad Aula', 'FIR-SHR1-0002', $catalog);
        $admin = User::factory()->create();

        $this->assertSame($catalog->id, $firstOption->workshop_id);
        $this->assertSame($catalog->id, $secondOption->workshop_id);

        $this->actingAs($admin)
            ->put(route('ipad-instances.update', $first), [
                'name' => 'iPad Hal',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $firstOption->id, 'workshop_id' => $catalog->id, 'text' => 'Techniek hernoemd'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.show', $first))
            ->assertSessionHasNoErrors();

        $this->assertSame('Techniek hernoemd', $catalog->fresh()->text);
        $this->assertSame('Techniek hernoemd', $firstOption->fresh()->text);
        $this->assertSame('Techniek hernoemd', $secondOption->fresh()->text);
        $this->assertSame($catalog->id, $secondOption->fresh()->workshop_id);

        $first->workshopOptions()->create(['text' => 'Blijft']);
        $second->workshopOptions()->create(['text' => 'Blijft']);

        $this->post(route('workshop-archive.archive'), ['name' => 'Techniek hernoemd'])
            ->assertRedirect();

        $this->assertNotNull($catalog->fresh()->archived_at);
        $this->assertTrue($firstOption->fresh()->load('workshop')->isArchived());
        $this->assertTrue($secondOption->fresh()->load('workshop')->isArchived());

        $this->get(route('ipad-instances.edit', $second))
            ->assertOk()
            ->assertDontSee('value="Techniek hernoemd"', false);
    }

    public function test_hard_delete_is_blocked_and_unchecking_only_unlinks_this_instance(): void
    {
        $this->assertFalse(collect(Route::getRoutes())->contains(
            fn ($route) => str_contains($route->uri(), 'workshop') && in_array('DELETE', $route->methods(), true),
        ));

        [$instance, $kept] = $this->instanceWithWorkshop('iPad Hal', 'FIR-DELW-0001', 'Blijft');
        $removed = $instance->workshopOptions()->create(['text' => 'Weg ermee']);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $kept->id, 'text' => 'Blijft'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.show', $instance))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('workshop_options', ['id' => $removed->id]);
        $this->assertDatabaseHas('workshops', ['text' => 'Weg ermee']);
        $this->assertNull(Workshop::findByName('Weg ermee')?->archived_at);
        $this->assertNull(Workshop::findByName('Blijft')?->archived_at);
        $this->assertDatabaseHas('workshop_options', ['id' => $kept->id, 'text' => 'Blijft']);
    }

    public function test_unchecking_a_shared_workshop_leaves_the_other_instance_linked(): void
    {
        $catalog = Workshop::findOrCreateByName('Gedeelde workshop');
        $kept = Workshop::findOrCreateByName('Blijft');
        [$first, $firstOption] = $this->instanceWithCatalog('iPad 1', 'FIR-UNL1-0001', $catalog);
        [$second, $secondOption] = $this->instanceWithCatalog('iPad 2', 'FIR-UNL1-0002', $catalog);
        $secondKept = $second->workshopOptions()->create([
            'workshop_id' => $kept->id,
            'text' => $kept->text,
        ]);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('ipad-instances.update', $second), [
                'name' => 'iPad 2',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $secondKept->id, 'workshop_id' => $kept->id, 'text' => 'Blijft'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.show', $second))
            ->assertSessionHasNoErrors();

        $this->assertNull($catalog->fresh()->archived_at);
        $this->assertDatabaseHas('workshop_options', [
            'id' => $firstOption->id,
            'ipad_instance_id' => $first->id,
            'workshop_id' => $catalog->id,
        ]);
        $this->assertDatabaseMissing('workshop_options', ['id' => $secondOption->id]);
    }

    public function test_unchecking_a_workshop_option_with_responses_is_blocked(): void
    {
        [$instance, $kept] = $this->instanceWithWorkshop('iPad Hal', 'FIR-UNL2-0001', 'Blijft');
        $used = $instance->workshopOptions()->create(['text' => 'Heeft antwoorden']);
        $answer = $instance->answerOptions()->orderBy('sort_order')->first();
        $instance->responses()->create([
            'workshop_option_id' => $used->id,
            'answer_option_id' => $answer->id,
            'answer_text' => $answer->text,
        ]);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $kept->id, 'text' => 'Blijft'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.edit', $instance))
            ->assertSessionHasErrors('workshops');

        $this->assertDatabaseHas('workshop_options', ['id' => $used->id, 'text' => 'Heeft antwoorden']);
        $this->assertDatabaseHas('responses', ['workshop_option_id' => $used->id]);
        $this->assertNull(Workshop::findByName('Heeft antwoorden')?->archived_at);
        $this->assertSame('iPad Hal', $instance->fresh()->name);
    }

    public function test_new_catalog_names_are_unique_ignoring_case(): void
    {
        Workshop::findOrCreateByName('Robotica');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => [
                    ['text' => '  robotica  '],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors(['workshops.0.text' => 'Er bestaat al een workshop met deze naam.']);

        $this->assertSame(1, Workshop::query()->whereRaw('lower(text) = ?', ['robotica'])->count());
        $this->assertDatabaseMissing('ipad_instances', ['name' => 'iPad Hal']);
    }

    public function test_store_and_update_only_handle_constraint_violations(): void
    {
        $admin = User::factory()->create();
        [$instance, $workshop] = $this->instanceWithWorkshop('iPad Hal', 'FIR-SQL1-0001', 'Workshop Techniek');

        DB::statement('CREATE UNIQUE INDEX ipad_instances_name_unique ON ipad_instances(name)');

        $this->actingAs($admin)
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHas('error', 'De iPad-instantie kon niet worden aangemaakt. Probeer het opnieuw.');

        $this->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $workshop->id, 'text' => 'Workshop Techniek'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.show', $instance));

        IpadInstance::create([
            'name' => 'Andere naam',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-SQL1-0002',
        ]);

        $this->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'Andere naam',
                'question_text' => 'Vraag?',
                'workshops' => [
                    ['id' => $workshop->id, 'text' => 'Workshop Techniek'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.edit', $instance))
            ->assertSessionHas('error', 'De iPad-instantie kon niet worden bijgewerkt. Probeer het opnieuw.');

        DB::statement('DROP INDEX ipad_instances_name_unique');
        DB::statement('ALTER TABLE answer_options RENAME TO answer_options_bak');

        $this->post(route('ipad-instances.store'), [
            'name' => 'Nieuwe iPad',
            'workshops' => [
                ['text' => 'Workshop Techniek'],
            ],
            'answer_options' => $this->minAnswerOptionsPayload(),
        ])->assertStatus(500);

        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Database\QueryException::class);

        $this->put(route('ipad-instances.update', $instance), [
            'name' => 'iPad Hal',
            'question_text' => 'Nieuwe vraag?',
            'workshops' => [
                ['id' => $workshop->id, 'text' => 'Workshop Techniek'],
            ],
            'answer_options' => $this->minAnswerOptionsPayload(),
        ]);
    }

    public function test_saving_without_a_workshop_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => [],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors(['workshops' => 'Kies minimaal één workshop.']);

        $this->assertDatabaseMissing('ipad_instances', ['name' => 'iPad Hal']);
    }

    public function test_restoring_an_unknown_workshop_name_fails(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('workshop-archive.index'))
            ->post(route('workshop-archive.restore'), [
                'name' => 'Bestaat niet',
            ])
            ->assertRedirect(route('workshop-archive.index'))
            ->assertSessionHasErrors(['name' => 'Deze workshop bestaat niet.']);

        $this->assertNull(Workshop::findByName('Bestaat niet'));
    }

    public function test_spaces_only_instance_name_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => '   ',
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors(['name' => 'Een naam mag niet alleen uit spaties bestaan.']);
    }

    public function test_archiving_an_already_archived_workshop_keeps_the_original_timestamp(): void
    {
        $workshop = Workshop::findOrCreateByName('Workshop Techniek');
        $workshop->archive();
        $original = $workshop->fresh()->archived_at?->toJSON();

        $this->travel(5)->minutes();

        $this->actingAs(User::factory()->create())
            ->post(route('workshop-archive.archive'), ['name' => 'Workshop Techniek'])
            ->assertRedirect();

        $this->assertSame($original, $workshop->fresh()->archived_at?->toJSON());
    }

    public function test_edit_page_get_does_not_write_to_the_database(): void
    {
        [$instance] = $this->instanceWithWorkshop('iPad Hal', 'FIR-GET1-0001', 'Workshop Techniek');
        $admin = User::factory()->create();
        $before = [
            'workshops' => DB::table('workshops')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'workshop_options' => DB::table('workshop_options')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];

        $this->actingAs($admin)
            ->get(route('ipad-instances.edit', $instance))
            ->assertOk();

        $this->assertSame($before['workshops'], DB::table('workshops')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame($before['workshop_options'], DB::table('workshop_options')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
    }

    public function test_edit_page_query_count_stays_bounded(): void
    {
        [$instance] = $this->instanceWithWorkshop('iPad Hal', 'FIR-QRY2-0001', 'Workshop Techniek');
        $instance->workshopOptions()->create(['text' => 'Open dag robotica']);
        $other = IpadInstance::create([
            'name' => 'iPad Aula',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-QRY2-0002',
        ]);
        $other->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $other->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $other->workshopOptions()->create(['text' => 'Workshop Zorg & Welzijn']);

        $admin = User::factory()->create();
        $this->actingAs($admin);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('ipad-instances.edit', $instance))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(12, $count, 'Edit page ran '.$count.' queries.');
    }

    public function test_response_factory_keeps_answer_text_and_instance_links_consistent(): void
    {
        $response = Response::factory()->create();

        $this->assertNotNull($response->answer_text);
        $this->assertNotSame('', $response->answer_text);
        $this->assertSame(
            (int) $response->ipad_instance_id,
            (int) $response->answerOption()->value('ipad_instance_id'),
        );
        $this->assertSame(
            (int) $response->ipad_instance_id,
            (int) $response->workshopOption()->value('ipad_instance_id'),
        );
    }

    /**
     * @return array{0: IpadInstance, 1: WorkshopOption}
     */
    private function instanceWithWorkshop(string $name, string $code, string $workshopName): array
    {
        return $this->instanceWithCatalog($name, $code, Workshop::findOrCreateByName($workshopName));
    }

    /**
     * @return array{0: IpadInstance, 1: WorkshopOption}
     */
    private function instanceWithCatalog(string $name, string $code, Workshop $catalog): array
    {
        $instance = IpadInstance::create([
            'name' => $name,
            'question_text' => 'Vraag?',
            'pairing_code' => $code,
        ]);
        $workshop = $instance->workshopOptions()->create([
            'workshop_id' => $catalog->id,
            'text' => $catalog->text,
        ]);
        $instance->answerOptions()->create(['value' => 1, 'text' => 'Ontevreden', 'sort_order' => 1]);
        $instance->answerOptions()->create(['value' => 2, 'text' => 'Tevreden', 'sort_order' => 2]);

        return [$instance, $workshop];
    }
}
