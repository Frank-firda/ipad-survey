<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResponseProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_response_foreign_keys_restrict_deletes(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('responses'));

        $instanceFk = $foreignKeys->first(fn (array $foreign) => $foreign['columns'] === ['ipad_instance_id']);
        $answerFk = $foreignKeys->first(fn (array $foreign) => $foreign['columns'] === ['answer_option_id']);
        $workshopFk = $foreignKeys->first(fn (array $foreign) => $foreign['columns'] === ['workshop_option_id']);

        $this->assertNotNull($instanceFk);
        $this->assertNotNull($answerFk);
        $this->assertNotNull($workshopFk);
        $this->assertSame('restrict', strtolower((string) $instanceFk['on_delete']));
        $this->assertSame('restrict', strtolower((string) $answerFk['on_delete']));
        $this->assertSame('restrict', strtolower((string) $workshopFk['on_delete']));
    }

    public function test_database_blocks_deleting_an_ipad_answer_option_or_workshop_link_with_answers(): void
    {
        [$instance, $workshop, $answer, $response] = $this->instanceWithResponse();

        try {
            $instance->delete();
            $this->fail('Deleting an iPad with answers should be blocked.');
        } catch (QueryException) {
            $this->assertDatabaseHas('responses', ['id' => $response->id]);
            $this->assertDatabaseHas('ipad_instances', ['id' => $instance->id]);
        }

        try {
            $answer->delete();
            $this->fail('Deleting an answer option with answers should be blocked.');
        } catch (QueryException) {
            $this->assertDatabaseHas('responses', ['id' => $response->id]);
            $this->assertDatabaseHas('answer_options', ['id' => $answer->id]);
        }

        try {
            $workshop->delete();
            $this->fail('Deleting a workshop link with answers should be blocked.');
        } catch (QueryException) {
            $this->assertDatabaseHas('responses', ['id' => $response->id, 'workshop_option_id' => $workshop->id]);
            $this->assertDatabaseHas('workshop_options', ['id' => $workshop->id]);
        }
    }

    public function test_admin_cannot_delete_an_ipad_that_received_an_answer(): void
    {
        [$instance, , , $response] = $this->instanceWithResponse();

        $this->actingAs(User::factory()->create())
            ->from(route('ipad-instances.show', $instance))
            ->delete(route('ipad-instances.destroy', $instance))
            ->assertRedirect(route('ipad-instances.show', $instance))
            ->assertSessionHas('error', 'Deze iPad-instantie kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.');

        $this->assertDatabaseHas('ipad_instances', ['id' => $instance->id]);
        $this->assertDatabaseHas('responses', ['id' => $response->id]);
    }

    public function test_archiving_an_unknown_workshop_does_not_create_it(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('workshop-archive.index'))
            ->post(route('workshop-archive.archive'), ['name' => 'Bestaat niet'])
            ->assertRedirect(route('workshop-archive.index'))
            ->assertSessionHasErrors(['name' => 'Deze workshop bestaat niet.']);

        $this->assertNull(Workshop::findByName('Bestaat niet'));
        $this->assertDatabaseMissing('workshops', ['text' => 'Bestaat niet']);
    }

    public function test_archiving_the_last_active_workshop_of_an_ipad_is_blocked(): void
    {
        [$instance] = $this->instanceWithWorkshop('iPad Hal', 'FIR-LAST-0001', 'Workshop Techniek');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('ipad-instances.edit', $instance))
            ->post(route('workshop-archive.archive'), ['name' => 'Workshop Techniek'])
            ->assertRedirect(route('ipad-instances.edit', $instance))
            ->assertSessionHas('error', 'De workshop kan niet worden gearchiveerd omdat iPad-instantie "iPad Hal" dan geen actieve workshop meer heeft.');

        $this->assertNull(Workshop::findByName('Workshop Techniek')?->archived_at);

        $this->postJson(route('workshop-archive.archive'), ['name' => 'Workshop Techniek'])
            ->assertStatus(422)
            ->assertJson([
                'archived' => false,
                'message' => 'De workshop kan niet worden gearchiveerd omdat iPad-instantie "iPad Hal" dan geen actieve workshop meer heeft.',
            ]);
    }

    public function test_kiosk_shows_a_dutch_message_when_every_workshop_is_archived(): void
    {
        [$instance] = $this->instanceWithWorkshop('iPad Hal', 'FIR-EMPTY-0001', 'Workshop Techniek');
        Workshop::archiveByName('Workshop Techniek');

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('Er zijn geen actieve workshops voor deze iPad. Vraag een medewerker om hulp.')
            ->assertDontSee('Workshop Techniek')
            ->assertDontSee('aria-label="Beoordeling"', false);
    }

    /**
     * @return array{0: IpadInstance, 1: \App\Models\WorkshopOption, 2: \App\Models\AnswerOption, 3: \App\Models\Response}
     */
    private function instanceWithResponse(): array
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Vraag?',
            'pairing_code' => 'FIR-SAFE-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Goed',
            'sort_order' => 1,
        ]);
        $instance->answerOptions()->create([
            'value' => 2,
            'text' => 'Prima',
            'sort_order' => 2,
        ]);
        $response = $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Goed',
        ]);

        return [$instance, $workshop, $answer, $response];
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
