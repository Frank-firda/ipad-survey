<?php

namespace Tests\Feature;

use App\Models\AnswerOption;
use App\Models\IpadInstance;
use App\Models\Response;
use App\Models\WorkshopOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KioskJsonResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_submission_returns_created_and_form_submission_still_redirects(): void
    {
        [$instance, $workshop, $answer] = $this->pairedKiosk();

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
            ])
            ->assertCreated()
            ->assertExactJson([
                'saved' => true,
                'message' => 'Je antwoord is opgeslagen.',
            ]);

        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Tevreden',
        ]);

        $this->flushHeaders()->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
        ])->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_saved', true);
    }

    public function test_json_submission_reports_validation_and_domain_errors(): void
    {
        [$instance, $workshop, $answer] = $this->pairedKiosk();
        $otherInstance = IpadInstance::create([
            'name' => 'Andere instantie',
            'question_text' => 'Vraag',
            'pairing_code' => 'FIR-OTHR-0001',
        ]);
        $foreign = $otherInstance->answerOptions()->create([
            'value' => 1,
            'text' => 'Slecht',
            'sort_order' => 1,
        ]);

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['answer_option_id', 'workshop_option_id']);

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $foreign->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['answer_option_id'])
            ->assertJsonPath('errors.answer_option_id.0', 'De gekozen optie is niet geldig. Probeer het opnieuw.');

        $this->assertDatabaseCount('responses', 0);

        $this->flushHeaders()
            ->from(route('kiosk.survey'))
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $foreign->id,
            ])
            ->assertRedirect(route('kiosk.survey'))
            ->assertSessionHasErrors('answer_option_id');

        $instance->update(['is_active' => false]);

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
            ])
            ->assertStatus(409)
            ->assertExactJson([
                'saved' => false,
                'message' => 'Deze iPad is niet gekoppeld of niet actief.',
            ]);

        $this->get(route('kiosk.survey'))->assertRedirect(route('home'));
    }

    public function test_json_submission_without_a_paired_kiosk_is_a_conflict(): void
    {
        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => 1,
                'answer_option_id' => 1,
            ])
            ->assertStatus(409)
            ->assertJson([
                'saved' => false,
                'message' => 'Deze iPad is niet gekoppeld of niet actief.',
            ]);

        $this->flushHeaders()->post(route('kiosk.response.store'), [
            'workshop_option_id' => 1,
            'answer_option_id' => 1,
        ])->assertRedirect(route('home'));
    }

    public function test_replaying_a_client_uuid_stores_one_response(): void
    {
        [$instance, $workshop, $answer] = $this->pairedKiosk();
        $uuid = '6ba7b810-9dad-11d1-80b4-00c04fd430c8';
        $payload = [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'client_uuid' => $uuid,
        ];

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), $payload)
            ->assertCreated()
            ->assertExactJson([
                'saved' => true,
                'message' => 'Je antwoord is opgeslagen.',
            ]);

        $this->post(route('kiosk.response.store'), $payload)
            ->assertCreated()
            ->assertJson(['saved' => true]);

        $this->assertSame(1, Response::query()->where('client_uuid', $uuid)->count());
        $this->assertSame('Tevreden', Response::query()->where('client_uuid', $uuid)->value('answer_text'));

        $this->flushHeaders()
            ->post(route('kiosk.response.store'), $payload)
            ->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_saved', true);

        $this->assertSame(1, Response::query()->count());

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
                'client_uuid' => 'not-a-uuid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        $this->assertSame(1, Response::query()->count());
    }

    public function test_a_client_uuid_from_another_ipad_is_rejected(): void
    {
        [$instance, $workshop, $answer] = $this->pairedKiosk();
        $uuid = '6ba7b812-9dad-11d1-80b4-00c04fd430c8';

        $other = IpadInstance::create([
            'name' => 'Andere iPad',
            'question_text' => 'Vraag',
            'pairing_code' => 'FIR-UUID-0002',
        ]);
        $otherWorkshop = $other->workshopOptions()->create(['text' => 'Workshop Zorg']);
        $otherAnswer = $other->answerOptions()->create([
            'value' => 2,
            'text' => 'Neutraal',
            'sort_order' => 1,
        ]);
        $other->responses()->create([
            'workshop_option_id' => $otherWorkshop->id,
            'answer_option_id' => $otherAnswer->id,
            'answer_text' => 'Neutraal',
            'client_uuid' => $uuid,
        ]);

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
                'client_uuid' => $uuid,
            ])
            ->assertUnprocessable()
            ->assertExactJson([
                'saved' => false,
                'message' => 'Dit antwoord-id hoort bij een andere iPad. Probeer het opnieuw.',
            ]);

        $this->assertSame(1, Response::query()->count());
        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $other->id,
            'client_uuid' => $uuid,
            'answer_text' => 'Neutraal',
        ]);
        $this->assertDatabaseMissing('responses', [
            'ipad_instance_id' => $instance->id,
            'client_uuid' => $uuid,
        ]);

        $this->flushHeaders()
            ->from(route('kiosk.survey'))
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
                'client_uuid' => $uuid,
            ])
            ->assertRedirect(route('kiosk.survey'))
            ->assertSessionHas('response_error', 'Dit antwoord-id hoort bij een andere iPad. Probeer het opnieuw.');

        $this->assertSame(1, Response::query()->count());
    }

    public function test_client_uuid_migration_is_idempotent(): void
    {
        $this->assertTrue(Schema::hasColumn('responses', 'client_uuid'));

        $migration = include database_path('migrations/2026_12_14_120000_add_client_uuid_to_responses_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('responses', 'client_uuid'));
    }

    /**
     * @return array{0: IpadInstance, 1: WorkshopOption, 2: AnswerOption}
     */
    private function pairedKiosk(): array
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-JSON-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        return [$instance, $workshop, $answer];
    }
}
