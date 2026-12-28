<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use App\Models\WorkshopOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IpadSurveyFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_instance_with_workshops_and_pairing_code(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Hoofdingang',
                'description' => 'Open dag',
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                    ['text' => 'Workshop Media & Design'],
                ],
                'answer_options' => [
                    ['text' => 'Zeer ontevreden'],
                    ['text' => 'Ontevreden'],
                    ['text' => 'Tevreden'],
                    ['text' => 'Zeer tevreden'],
                ],
            ])
            ->assertRedirect(route('ipad-instances.create'));

        $instance = IpadInstance::with(['workshopOptions', 'answerOptions'])->firstOrFail();
        $this->get(route('ipad-instances.create'))
            ->assertOk()
            ->assertSee($instance->pairing_code);

        $this->assertSame('iPad Hoofdingang', $instance->name);
        $this->assertSame('Open dag', $instance->description);
        $this->assertMatchesRegularExpression('/^FIR-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $instance->pairing_code);
        $this->assertCount(2, $instance->workshopOptions);
        $this->assertCount(4, $instance->answerOptions);
        $this->assertSame(
            ['Zeer ontevreden', 'Ontevreden', 'Tevreden', 'Zeer tevreden'],
            $instance->answerOptions->pluck('text')->all(),
        );
    }

    public function test_instance_creation_requires_a_name_and_at_least_one_workshop(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => '',
                'workshops' => [],
            ])
            ->assertRedirect(route('ipad-instances.create'))
            ->assertSessionHasErrors(['name', 'workshops']);
    }

    public function test_kiosk_pairing_and_response_submission_save_feedback(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $workshop = WorkshopOption::create([
            'ipad_instance_id' => $instance->id,
            'text' => 'Workshop Techniek',
        ]);
        $answer = $instance->answerOptions()->create([
            'value' => 5,
            'text' => 'Zeer goed',
            'sort_order' => 5,
        ]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => 'fir-82k9-pq4m'])
            ->assertRedirect(route('kiosk.survey'));
        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
        ])->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_saved', true);

        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Zeer goed',
        ]);
        $confirmation = $this->get(route('kiosk.survey'));
        $confirmation->assertOk()->assertSee('Je antwoord is opgeslagen.');
        $this->assertStringContainsString('\u0022sent\u0022:true', $confirmation->getContent());
        $this->assertDoesNotMatchRegularExpression('/\schecked(?=[\s=>])/', $confirmation->getContent());

        $start = $this->get(route('kiosk.survey'));
        $start->assertOk();
        $this->assertStringContainsString('\u0022sent\u0022:false', $start->getContent());
        $this->assertStringNotContainsString('\u0022sent\u0022:true', $start->getContent());
        $this->assertDoesNotMatchRegularExpression('/\schecked(?=[\s=>])/', $start->getContent());
    }

    public function test_kiosk_survey_lets_visitors_choose_a_rating_and_workshop_in_either_order(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $techniek = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $media = $instance->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $tevreden = $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);
        $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Slecht',
            'sort_order' => 2,
        ]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);

        $page = $this->get(route('kiosk.survey'));
        $page->assertOk()
            ->assertSee('Workshop Techniek')
            ->assertSee('Workshop Media & Design')
            ->assertSee('break-words', false)
            ->assertSee('Tevreden')
            ->assertSee('Slecht')
            ->assertSee('chooseWorkshop')
            ->assertSee('chooseRating')
            ->assertSee('kioskSurvey')
            ->assertSee('Bezig met versturen…')
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertDontSee('Selecteer nu de workshop.')
            ->assertSee('aria-label="Beoordeling"', false)
            ->assertDontSee('Selecteer eerst een workshop.');

        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/<button\b[^>]*type="button"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<button\b[^>]*type="submit"/s', $html);
        $this->assertStringContainsString('\u0022id\u0022:'.$tevreden->id, $html);
        $this->assertStringContainsString('\u0022sent\u0022:false', $html);

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $techniek->id,
            'answer_option_id' => $tevreden->id,
        ])->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_saved', true);

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $media->id,
            'answer_option_id' => $tevreden->id,
        ])->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_saved', true);

        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'workshop_option_id' => $techniek->id,
            'answer_option_id' => $tevreden->id,
            'answer_text' => 'Tevreden',
        ]);
        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'workshop_option_id' => $media->id,
            'answer_option_id' => $tevreden->id,
            'answer_text' => 'Tevreden',
        ]);
    }

    public function test_admin_screens_and_kiosk_screens_render(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $instance->answerOptions()->create([
            'value' => 5,
            'text' => 'Zeer goed',
            'sort_order' => 5,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('ipad-instances.index'))
            ->assertOk()
            ->assertSee('iPad Hoofdingang');
        $this->get(route('ipad-instances.create'))->assertOk();
        $this->get(route('ipad-instances.show', $instance))->assertOk();
        $this->get(route('ipad-instances.edit', $instance))->assertOk();
        $this->get(route('responses.index'))->assertOk();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Koppelcode')
            ->assertSee('Verbinden')
            ->assertSee('Bekijk antwoorden')
            ->assertSee('Beheer iPads');
        $this->get('/kiosk')->assertNotFound();
        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));
        $this->get(route('kiosk.survey'))->assertOk()->assertSee('Hoe heb je dit ervaren?');
    }

    public function test_kiosk_wraps_workshop_tiles_when_there_are_more_than_four(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-TILE-0001',
        ]);

        foreach (['Een', 'Twee', 'Drie', 'Vier', 'Vijf', 'Zes'] as $name) {
            $instance->workshopOptions()->create(['text' => 'Workshop '.$name]);
        }

        $instance->answerOptions()->create(['value' => 1, 'text' => 'Ontevreden', 'sort_order' => 1]);
        $instance->answerOptions()->create(['value' => 2, 'text' => 'Tevreden', 'sort_order' => 2]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('grid-template-columns: repeat(3, minmax(0, 1fr));', false)
            ->assertSee('break-words', false)
            ->assertSee('Workshop Zes');
    }

    public function test_answers_can_be_exported_as_a_filtered_spreadsheet(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 5,
            'text' => 'Zeer goed',
            'sort_order' => 5,
        ]);
        $instance->responses()->create([
            'answer_option_id' => $answer->id,
            'answer_text' => 'Zeer goed',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('responses.export', ['instance' => $instance->id]))
            ->assertOk()
            ->assertDownload('ipad-survey-antwoorden.xlsx');
    }
}
