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
                'workshops' => ['Workshop Techniek', 'Workshop Media & Design'],
            ])
            ->assertRedirect(route('ipad-instances.create'));

        $instance = IpadInstance::with(['workshopOptions.answerOptions'])->firstOrFail();
        $this->get(route('ipad-instances.create'))
            ->assertOk()
            ->assertSee($instance->pairing_code);

        $this->assertSame('iPad Hoofdingang', $instance->name);
        $this->assertSame('Open dag', $instance->description);
        $this->assertMatchesRegularExpression('/^FIR-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $instance->pairing_code);
        $this->assertCount(2, $instance->workshopOptions);
        $this->assertCount(8, $instance->answerOptions);

        foreach ($instance->workshopOptions as $workshop) {
            $this->assertSame(
                ['Zeer ontevreden', 'Ontevreden', 'Tevreden', 'Zeer tevreden'],
                $workshop->answerOptions->pluck('text')->all(),
            );
        }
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
        $answer = $workshop->answerOptions()->create([
            'value' => 5,
            'text' => 'Zeer goed',
            'sort_order' => 5,
        ]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => 'fir-82k9-pq4m'])
            ->assertRedirect(route('kiosk.survey'));
        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
        ])->assertRedirect(route('kiosk.survey'));

        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Zeer goed',
        ]);
        $this->assertNotNull($instance->fresh()->last_seen_at);
    }

    public function test_admin_screens_and_kiosk_screens_render(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $workshop->answerOptions()->create([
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
        $this->get(route('home'))->assertOk()->assertSee('Bekijk antwoorden')->assertSee('Beheer iPads');
        $this->get('/kiosk')->assertNotFound();
        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));
        $this->get(route('kiosk.survey'))->assertOk()->assertSee('Hoe heb je dit ervaren?');
    }

    public function test_answers_can_be_exported_as_a_filtered_csv(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $workshop->answerOptions()->create([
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
            ->assertDownload('ipad-survey-antwoorden.csv');
    }
}
