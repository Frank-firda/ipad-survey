<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\Response;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DutchTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_application_timezone_is_europe_amsterdam(): void
    {
        $this->assertSame('Europe/Amsterdam', config('app.timezone'));
        $this->assertSame('Europe/Amsterdam', now()->timezoneName);
    }

    public function test_displayed_answer_times_use_dutch_local_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $instance = $this->instanceWithAnswer('2026-01-15 13:30:00');

        $this->actingAs(User::factory()->create())
            ->get(route('responses.index'))
            ->assertOk()
            ->assertSee('15-01-2026 13:30')
            ->assertDontSee('15-01-2026 12:30');

        $this->get(route('ipad-instances.show', $instance))
            ->assertOk()
            ->assertSee('15-01-2026 13:30');
    }

    public function test_date_filters_use_dutch_local_time(): void
    {
        $instance = $this->instanceWithAnswer('2026-01-15 13:30:00');
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('responses.index', [
                'instance' => $instance->id,
                'from' => '2026-01-15T13:00',
                'to' => '2026-01-15T14:00',
            ]))
            ->assertOk()
            ->assertSee('Tevreden')
            ->assertSee('15-01-2026 13:30');

        $this->get(route('responses.index', [
            'instance' => $instance->id,
            'from' => '2026-01-15T12:00',
            'to' => '2026-01-15T12:45',
        ]))
            ->assertOk()
            ->assertDontSee('15-01-2026 13:30')
            ->assertSee('Geen antwoorden gevonden voor deze filters.');
    }

    public function test_utc_kiosk_timestamps_are_stored_in_dutch_local_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'Europe/Amsterdam'));

        [$instance, $workshop, $answer] = $this->kiosk();
        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
                'answered_at' => '2026-12-14T10:30:00Z',
            ])
            ->assertCreated();

        $stored = Response::query()->firstOrFail();
        $this->assertSame('2026-12-14 11:30:00', $stored->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('Europe/Amsterdam', $stored->created_at->timezoneName);
    }

    public function test_existing_utc_timestamps_are_converted_to_amsterdam(): void
    {
        $instance = $this->instanceWithAnswer('2026-01-15 12:30:00');
        $response = $instance->responses()->firstOrFail();

        DB::table('responses')->where('id', $response->id)->update([
            'created_at' => '2026-01-15 12:30:00',
        ]);

        $migration = include database_path('migrations/2026_12_29_010000_convert_utc_timestamps_to_amsterdam.php');
        $migration->up();

        $this->assertSame(
            '2026-01-15 13:30:00',
            DB::table('responses')->where('id', $response->id)->value('created_at'),
        );

        $migration->down();

        $this->assertSame(
            '2026-01-15 12:30:00',
            DB::table('responses')->where('id', $response->id)->value('created_at'),
        );
    }

    private function instanceWithAnswer(string $createdAt): IpadInstance
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-TIME-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Tevreden',
            'created_at' => $createdAt,
        ]);

        return $instance->fresh();
    }

    /**
     * @return array{0: IpadInstance, 1: \App\Models\WorkshopOption, 2: \App\Models\AnswerOption}
     */
    private function kiosk(): array
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Kiosk',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-TIME-0002',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);

        return [$instance, $workshop, $answer];
    }
}
