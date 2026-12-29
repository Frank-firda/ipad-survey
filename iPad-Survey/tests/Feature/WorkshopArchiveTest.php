<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use App\Models\Workshop;
use App\Support\ResponseDistribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkshopArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_migration_adds_nullable_archived_at(): void
    {
        $this->assertTrue(Schema::hasTable('workshops'));
        $this->assertTrue(Schema::hasColumn('workshops', 'archived_at'));
        $this->assertTrue(Schema::hasColumn('workshop_options', 'workshop_id'));
        $this->assertFalse(Schema::hasColumn('workshop_options', 'archived_at'));
        $this->assertFalse(Schema::hasColumn('ipad_instances', 'last_seen_at'));
        $this->assertFalse(Schema::hasTable('departments'));
    }

    public function test_archive_hides_a_workshop_for_every_instance_and_keeps_rows(): void
    {
        [$first, $firstWorkshop] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC1-0001', 'Workshop Techniek');
        [$second, $secondWorkshop] = $this->instanceWithWorkshop('iPad Aula', 'FIR-ARC1-0002', 'Workshop Techniek');
        $first->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $second->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('workshop-archive.archive'), ['name' => 'Workshop Techniek'])
            ->assertRedirect();

        $this->assertTrue($firstWorkshop->fresh()->load('workshop')->isArchived());
        $this->assertTrue($secondWorkshop->fresh()->load('workshop')->isArchived());
        $this->assertNotNull(Workshop::findByName('Workshop Techniek')?->archived_at);
        $this->assertDatabaseHas('workshop_options', ['id' => $firstWorkshop->id, 'text' => 'Workshop Techniek']);
        $this->assertDatabaseHas('workshop_options', ['id' => $secondWorkshop->id, 'text' => 'Workshop Techniek']);
        $this->assertNotNull(\App\Models\Workshop::findByName('Workshop Techniek')?->archived_at);

        $this->get(route('ipad-instances.create'))
            ->assertOk()
            ->assertDontSee('value="Workshop Techniek"', false);

        $this->get(route('ipad-instances.edit', $first))
            ->assertOk()
            ->assertDontSee('value="Workshop Techniek"', false);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $first->pairing_code]);
        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertDontSee('Workshop Techniek');

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $second->pairing_code]);
        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertDontSee('Workshop Techniek');
    }

    public function test_restore_makes_the_workshop_available_everywhere_again(): void
    {
        [$instance, $workshop] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC2-0001', 'Workshop Techniek');
        Workshop::archiveByName('Workshop Techniek');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('workshop-archive.restore'), [
                'name' => 'Workshop Techniek',
                'from' => 'create',
            ])
            ->assertRedirect(route('workshop-archive.index', ['from' => 'create']));

        $this->assertFalse($workshop->fresh()->load('workshop')->isArchived());
        $this->assertNull(Workshop::findByName('Workshop Techniek')?->archived_at);

        $this->get(route('ipad-instances.create'))
            ->assertOk()
            ->assertSee('value="Workshop Techniek"', false);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('Workshop Techniek');
    }

    public function test_archive_page_lists_archived_workshops_and_requires_login(): void
    {
        $this->get(route('workshop-archive.index'))->assertRedirect(route('login'));
        $this->post(route('workshop-archive.archive'), ['name' => 'Workshop Techniek'])
            ->assertRedirect(route('login'));

        Workshop::archiveByName('Workshop Robotica');
        $archived = Workshop::findByName('Workshop Robotica');
        $admin = User::factory()->create();

        $page = $this->actingAs($admin)
            ->get(route('workshop-archive.index', ['from' => 'create']));

        $page->assertOk();
        $page->assertSee('Workshoparchief');
        $page->assertSee('Workshop');
        $page->assertSee('Gearchiveerd op');
        $page->assertSee('Status');
        $page->assertSee('Actie');
        $page->assertSee('Workshop Robotica');
        $page->assertSee($archived->archived_at->format('d-m-Y'));
        $page->assertSee('Gearchiveerd');
        $page->assertSee('Terugzetten');
        $page->assertSee('Terug naar formulier');
        $page->assertSee(route('ipad-instances.create'), false);
        $page->assertDontSee('Workshopgegevens');
    }

    public function test_archive_page_returns_to_the_edit_form_or_the_overview(): void
    {
        [$instance] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC3-0001', 'Workshop Techniek');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('workshop-archive.index', ['from' => $instance->id]))
            ->assertOk()
            ->assertSee(route('ipad-instances.edit', $instance), false);

        $this->get(route('workshop-archive.index'))
            ->assertOk()
            ->assertSee(route('ipad-instances.index'), false)
            ->assertSee('Er zijn geen gearchiveerde workshops.');
    }

    public function test_editing_an_instance_with_an_archived_workshop_still_saves(): void
    {
        [$instance, $archived] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC4-0001', 'Workshop Techniek');
        $kept = $instance->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $answers = $instance->answerOptions()->orderBy('sort_order')->get();
        Workshop::archiveByName('Workshop Techniek');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('ipad-instances.edit', $instance))
            ->assertOk()
            ->assertSee('Workshop Media & Design')
            ->assertDontSee('value="Workshop Techniek"', false);

        $this->put(route('ipad-instances.update', $instance), [
            'name' => 'iPad Hal bijgewerkt',
            'question_text' => 'Vraag?',
            'workshops' => [
                ['id' => $kept->id, 'text' => 'Workshop Media & Design'],
            ],
            'answer_options' => $answers->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
            ])->all(),
        ])->assertRedirect(route('ipad-instances.show', $instance))
            ->assertSessionHasNoErrors();

        $this->assertSame('iPad Hal bijgewerkt', $instance->fresh()->name);
        $this->assertDatabaseHas('workshop_options', [
            'id' => $archived->id,
            'text' => 'Workshop Techniek',
        ]);
        $this->assertTrue($archived->fresh()->load('workshop')->isArchived());
    }

    public function test_old_responses_stay_visible_after_archiving(): void
    {
        [$instance, $workshop] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC5-0001', 'Workshop Techniek');
        $answer = $instance->answerOptions()->orderBy('sort_order')->first();
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => $answer->text,
        ]);
        Workshop::archiveByName('Workshop Techniek');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('responses.index', ['instance' => $instance->id]))
            ->assertOk()
            ->assertSee('Workshop Techniek');

        $this->get(route('responses.export', ['instance' => $instance->id]))
            ->assertOk()
            ->assertDownload('ipad-survey-antwoorden.xlsx');

        $distribution = app(ResponseDistribution::class)->forInstance($instance->id);
        $this->assertSame('Workshop Techniek', $distribution[0]['workshop']);
        $this->assertSame(1, $distribution[0]['total']);

        $this->post(route('public.answers.lookup'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('public.answers.show'));
        $this->get(route('public.answers.show'))
            ->assertOk()
            ->assertSee('Workshop Techniek');

        $this->assertDatabaseHas('responses', ['workshop_option_id' => $workshop->id]);
    }

    public function test_kiosk_rejects_an_archived_workshop_submission(): void
    {
        [$instance, $workshop] = $this->instanceWithWorkshop('iPad Hal', 'FIR-ARC6-0001', 'Workshop Techniek');
        $answer = $instance->answerOptions()->orderBy('sort_order')->first();
        Workshop::archiveByName('Workshop Techniek');

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $this->from(route('kiosk.survey'))
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
            ])
            ->assertSessionHasErrors();

        $this->assertDatabaseMissing('responses', ['workshop_option_id' => $workshop->id]);
    }

    public function test_whitespace_only_instance_name_is_rejected(): void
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

        $this->assertDatabaseMissing('ipad_instances', ['name' => '']);
    }

    public function test_instance_name_is_trimmed_before_saving(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('ipad-instances.store'), [
                'name' => '  iPad Hal  ',
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                ],
                'answer_options' => $this->minAnswerOptionsPayload(),
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ipad_instances', ['name' => 'iPad Hal']);
    }

    public function test_more_than_five_answer_options_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hal',
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                ],
                'answer_options' => [
                    ['text' => 'Een'],
                    ['text' => 'Twee'],
                    ['text' => 'Drie'],
                    ['text' => 'Vier'],
                    ['text' => 'Vijf'],
                    ['text' => 'Zes'],
                ],
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors('answer_options');

        $this->assertDatabaseMissing('ipad_instances', ['name' => 'iPad Hal']);
    }

    public function test_create_form_shows_archive_controls_and_prompt_fields(): void
    {
        $page = $this->actingAs(User::factory()->create())
            ->get(route('ipad-instances.create'));

        $page->assertOk();
        $page->assertSee('Workshoparchief');
        $page->assertSee('Archiveren');
        $page->assertSee('name="header_text"', false);
        $page->assertSee('name="question_text"', false);
        $page->assertSee('+ Optie toevoegen');
        $page->assertDontSee('Workshopgegevens');
    }

    /**
     * @return array{0: IpadInstance, 1: \App\Models\WorkshopOption}
     */
    private function instanceWithWorkshop(string $name, string $code, string $workshopName): array
    {
        $instance = IpadInstance::create([
            'name' => $name,
            'question_text' => 'Vraag?',
            'pairing_code' => $code,
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => $workshopName]);
        $instance->answerOptions()->create(['value' => 1, 'text' => 'Ontevreden', 'sort_order' => 1]);
        $instance->answerOptions()->create(['value' => 2, 'text' => 'Tevreden', 'sort_order' => 2]);

        return [$instance, $workshop];
    }
}
