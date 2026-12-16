<?php

namespace Tests\Feature;

use App\Models\AnswerOption;
use App\Models\IpadInstance;
use App\Models\Response;
use App\Models\User;
use App\Models\WorkshopOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class KioskPairingAndAnsweredAtTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_session_lifetime_stays_at_two_hours(): void
    {
        $this->assertSame(120, config('session.lifetime'));
        $this->assertSame(1440, config('kiosk.pairing_lifetime_minutes'));
        $this->assertNotSame(config('session.lifetime'), config('kiosk.pairing_lifetime_minutes'));
    }

    public function test_pairing_cookie_survives_a_fresh_session_until_it_expires(): void
    {
        $now = Carbon::parse('2026-12-14 08:00:00');
        Carbon::setTestNow($now);

        [$instance, $workshop, $answer] = $this->kiosk();
        $cookie = $this->pairCookie($instance);

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertSame(
            $now->copy()->addMinutes(1440)->getTimestamp(),
            $cookie->getExpiresTime(),
        );

        $this->flushSession();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('Hoe heb je dit ervaren?');

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
            ])
            ->assertCreated()
            ->assertJson(['saved' => true]);

        $this->assertDatabaseHas('responses', [
            'ipad_instance_id' => $instance->id,
            'answer_option_id' => $answer->id,
        ]);

        Carbon::setTestNow($now->copy()->addMinutes(1440)->addSecond());
        $this->flushSession();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get(route('kiosk.survey'))
            ->assertRedirect(route('home'));
    }

    public function test_deactivated_instance_invalidates_a_cookie_pairing(): void
    {
        [$instance] = $this->kiosk();
        $cookie = $this->pairCookie($instance);
        $instance->update(['is_active' => false]);
        $this->flushSession();

        $response = $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get(route('kiosk.survey'));

        $response->assertRedirect(route('home'));
        $cleared = collect($response->headers->getCookies())
            ->first(fn (Cookie $queued) => $queued->getName() === 'kiosk_pairing');
        $this->assertNotNull($cleared);
        $this->assertTrue($cleared->isCleared());

        $this->flushSession();
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => 1,
                'answer_option_id' => 1,
            ])
            ->assertStatus(409)
            ->assertJson([
                'saved' => false,
                'message' => 'Deze iPad is niet gekoppeld of niet actief.',
            ]);
    }

    public function test_answered_at_is_stored_clamped_and_shown_in_the_export(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00'));

        [$instance, $workshop, $answer] = $this->kiosk();
        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        $uuid = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
                'client_uuid' => $uuid,
                'answered_at' => '2026-12-14T10:30:00Z',
            ])
            ->assertCreated();

        $stored = Response::query()->where('client_uuid', $uuid)->firstOrFail();
        $this->assertSame('2026-12-14 10:30:00', $stored->created_at->format('Y-m-d H:i:s'));

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'client_uuid' => $uuid,
            'answered_at' => '2026-12-14T11:00:00Z',
        ])->assertCreated();

        $this->assertSame(1, Response::query()->count());
        $this->assertSame('2026-12-14 10:30:00', $stored->fresh()->created_at->format('Y-m-d H:i:s'));

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answered_at' => '2026-12-14T15:00:00Z',
        ])->assertCreated();

        $this->assertSame(
            '2026-12-14 12:00:00',
            Response::query()->whereNull('client_uuid')->latest('id')->first()->created_at->format('Y-m-d H:i:s'),
        );

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answered_at' => '2026-12-13T10:00:00Z',
        ])->assertCreated();

        $this->assertSame(
            '2026-12-13 12:00:00',
            Response::query()->whereNull('client_uuid')->latest('id')->first()->created_at->format('Y-m-d H:i:s'),
        );

        $this->post(route('kiosk.response.store'), [
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answered_at' => 'gisteren',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('answered_at')
            ->assertJsonPath('errors.answered_at.0', 'De tijd van het antwoord is ongeldig.');

        $export = $this->actingAs(User::factory()->create())
            ->get(route('responses.export', ['instance' => $instance->id]));
        $export->assertOk();
        $times = collect($this->workbookRows($export))->skip(1)->pluck(0)->all();
        $this->assertContains('2026-12-14 10:30:00', $times);
        $this->assertContains('2026-12-14 12:00:00', $times);
        $this->assertContains('2026-12-13 12:00:00', $times);
    }

    private function pairCookie(IpadInstance $instance): Cookie
    {
        $response = $this->post(route('kiosk.pair.store'), [
            'pairing_code' => $instance->pairing_code,
        ]);
        $response->assertRedirect(route('kiosk.survey'));

        $cookie = collect($response->headers->getCookies())
            ->first(fn (Cookie $queued) => $queued->getName() === 'kiosk_pairing');
        $this->assertInstanceOf(Cookie::class, $cookie);

        return $cookie;
    }

    /**
     * @return array{0: IpadInstance, 1: WorkshopOption, 2: AnswerOption}
     */
    private function kiosk(): array
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-DAY1-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);

        return [$instance, $workshop, $answer];
    }

    /**
     * @return list<list<mixed>>
     */
    private function workbookRows($response): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            break;
        }

        $reader->close();

        return $rows;
    }
}
