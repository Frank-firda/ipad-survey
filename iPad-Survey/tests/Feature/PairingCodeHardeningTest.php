<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use App\Support\SafeQueryExceptionLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PDOException;
use Tests\TestCase;

class PairingCodeHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_many_different_valid_pairing_codes_from_one_ip_are_not_blocked_below_sixty_per_minute(): void
    {
        try {
            for ($index = 1; $index <= 20; $index++) {
                $instance = $this->kiosk('FIR-NAT1-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT));

                $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
                    ->assertRedirect(route('kiosk.survey'));
            }
        } finally {
            Cache::flush();
        }
    }

    public function test_the_same_pairing_code_from_one_ip_is_throttled_after_ten_attempts(): void
    {
        try {
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $this->post(route('kiosk.pair.store'), ['pairing_code' => 'fir-0000-zzzz'])
                    ->assertSessionHasErrors('pairing_code');
            }

            $this->post(route('kiosk.pair.store'), ['pairing_code' => ' FIR-0000-ZZZZ '])
                ->assertStatus(429);

            $this->post(route('public.answers.lookup'), ['pairing_code' => 'FIR-0000-ZZZZ'])
                ->assertSessionHasErrors('pairing_code');
        } finally {
            Cache::flush();
        }
    }

    public function test_pairing_is_throttled_when_one_ip_reaches_the_sixty_attempt_ceiling(): void
    {
        try {
            for ($attempt = 1; $attempt <= 60; $attempt++) {
                $this->post(route('kiosk.pair.store'), [
                    'pairing_code' => 'FIR-CEIL-'.str_pad((string) $attempt, 4, '0', STR_PAD_LEFT),
                ])->assertSessionHasErrors('pairing_code');
            }

            $this->post(route('kiosk.pair.store'), ['pairing_code' => 'FIR-CEIL-9999'])
                ->assertStatus(429);
        } finally {
            Cache::flush();
        }
    }

    public function test_public_results_ceiling_and_pairing_counters_stay_independent(): void
    {
        try {
            for ($attempt = 1; $attempt <= 60; $attempt++) {
                $this->post(route('public.answers.lookup'), [
                    'pairing_code' => 'FIR-PUBL-'.str_pad((string) $attempt, 4, '0', STR_PAD_LEFT),
                ])->assertSessionHasErrors('pairing_code');
            }

            $this->post(route('public.answers.lookup'), ['pairing_code' => 'FIR-PUBL-9999'])
                ->assertStatus(429);

            $instance = $this->kiosk('FIR-PAIR-0001');
            $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
                ->assertRedirect(route('kiosk.survey'));
        } finally {
            Cache::flush();
        }
    }

    public function test_public_answers_page_does_not_show_the_pairing_code(): void
    {
        $instance = $this->kiosk('FIR-HIDE-0001');

        $this->post(route('public.answers.lookup'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('public.answers.show'));

        $this->get(route('public.answers.show'))
            ->assertOk()
            ->assertSee($instance->name)
            ->assertDontSee($instance->pairing_code)
            ->assertDontSee('KOPPELCODE')
            ->assertDontSee('Kopieer code');
    }

    public function test_successful_pair_regenerates_the_session_and_keeps_the_kiosk_usable(): void
    {
        $instance = $this->kiosk('FIR-SESS-0001');
        $workshop = $instance->workshopOptions()->firstOrFail();
        $answer = $instance->answerOptions()->firstOrFail();

        $this->get(route('home'))->assertOk();
        $before = session()->getId();

        $response = $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $response->assertRedirect(route('kiosk.survey'));

        $this->assertNotSame($before, session()->getId());
        $this->assertSame($instance->id, session('kiosk_instance_id'));
        $this->assertNull(session('public_answers_instance_id'));

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($queued) => $queued->getName() === 'kiosk_pairing');
        $this->assertNotNull($cookie);

        $this->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('Hoe heb je dit ervaren?');

        $this->withHeader('Accept', 'application/json')
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $workshop->id,
                'answer_option_id' => $answer->id,
            ])
            ->assertCreated()
            ->assertJson(['saved' => true]);

        $this->flushSession();
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get(route('kiosk.survey'))
            ->assertOk()
            ->assertSee('Hoe heb je dit ervaren?');
    }

    public function test_successful_lookup_regenerates_the_session_and_keeps_the_answers_page_available(): void
    {
        $instance = $this->kiosk('FIR-SESS-0002');

        $this->get(route('public.answers'))->assertOk();
        $before = session()->getId();

        $this->post(route('public.answers.lookup'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('public.answers.show'));

        $this->assertNotSame($before, session()->getId());
        $this->assertSame($instance->id, session('public_answers_instance_id'));
        $this->assertNull(session('kiosk_instance_id'));

        $this->get(route('public.answers.show'))
            ->assertOk()
            ->assertSee($instance->name)
            ->assertDontSee($instance->pairing_code);
    }

    public function test_pair_and_lookup_keep_their_session_keys_separate(): void
    {
        $kiosk = $this->kiosk('FIR-SESS-0003');
        $answers = $this->kiosk('FIR-SESS-0004');

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $kiosk->pairing_code])
            ->assertRedirect(route('kiosk.survey'));
        $this->post(route('public.answers.lookup'), ['pairing_code' => $answers->pairing_code])
            ->assertRedirect(route('public.answers.show'));

        $this->assertSame($kiosk->id, session('kiosk_instance_id'));
        $this->assertSame($answers->id, session('public_answers_instance_id'));

        $this->get(route('kiosk.survey'))->assertOk()->assertSee($kiosk->question_text);
        $this->get(route('public.answers.show'))->assertOk()->assertSee($answers->name);
    }

    public function test_instance_create_query_exception_logs_omit_pairing_codes_and_bindings(): void
    {
        $duplicate = 'FIR-DUPE-0001';
        $this->kiosk($duplicate);

        IpadInstance::creating(function (IpadInstance $instance) use ($duplicate): void {
            $instance->pairing_code = $duplicate;
        });

        try {
            Log::spy();

            $this->actingAs(User::factory()->create())
                ->from(route('ipad-instances.create'))
                ->post(route('ipad-instances.store'), $this->instancePayload('iPad Dubbel'))
                ->assertRedirect(route('ipad-instances.create'))
                ->assertSessionHas('error', 'De iPad-instantie kon niet worden aangemaakt. Probeer het opnieuw.');

            Log::shouldHaveReceived('error')
                ->once()
                ->withArgs(function (string $message, array $context) use ($duplicate): bool {
                    $this->assertSame('Failed to create an iPad instance.', $message);
                    $this->assertSafeQueryLogContext($context, $duplicate, 'create_ipad_instance');
                    $this->assertArrayNotHasKey('ipad_instance_id', $context);

                    return true;
                });
        } finally {
            IpadInstance::flushEventListeners();
        }
    }

    public function test_instance_update_query_exception_logs_omit_pairing_codes_and_bindings(): void
    {
        $instance = $this->kiosk('FIR-DUPE-0002');
        $other = $this->kiosk('FIR-DUPE-0003');
        $workshop = $instance->workshopOptions()->firstOrFail();
        $answers = $instance->answerOptions()->orderBy('sort_order')->get();

        IpadInstance::updating(function (IpadInstance $updating) use ($other): void {
            $updating->pairing_code = $other->pairing_code;
        });

        try {
            Log::spy();

            $this->actingAs(User::factory()->create())
                ->from(route('ipad-instances.edit', $instance))
                ->put(route('ipad-instances.update', $instance), $this->instancePayload(
                    'iPad Hal',
                    $workshop->id,
                    $answers->map(fn ($option) => ['id' => $option->id, 'text' => $option->text])->all(),
                ))
                ->assertRedirect(route('ipad-instances.edit', $instance))
                ->assertSessionHas('error', 'De iPad-instantie kon niet worden bijgewerkt. Probeer het opnieuw.');

            Log::shouldHaveReceived('error')
                ->once()
                ->withArgs(function (string $message, array $context) use ($instance, $other): bool {
                    $this->assertSame('Failed to update an iPad instance.', $message);
                    $this->assertSafeQueryLogContext($context, $other->pairing_code, 'update_ipad_instance');
                    $this->assertSame($instance->id, $context['ipad_instance_id']);

                    return true;
                });
        } finally {
            IpadInstance::flushEventListeners();
        }
    }

    public function test_safe_query_exception_log_context_excludes_sql_bindings_and_pairing_codes(): void
    {
        $code = 'FIR-LEAK-0001';
        $previous = new PDOException('UNIQUE constraint failed: ipad_instances.pairing_code');
        $previous->errorInfo = ['23000', 19, 'UNIQUE constraint failed: ipad_instances.pairing_code'];

        $exception = new QueryException(
            'sqlite',
            'insert into "ipad_instances" ("pairing_code") values (?)',
            [$code],
            $previous,
        );

        Log::spy();

        SafeQueryExceptionLog::error(
            'Failed to create an iPad instance.',
            $exception,
            'create_ipad_instance',
        );

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($code, $exception): bool {
                $this->assertSame('Failed to create an iPad instance.', $message);
                $this->assertSafeQueryLogContext($context, $code, 'create_ipad_instance');
                $this->assertStringNotContainsString($exception->getSql(), json_encode($context));
                $this->assertStringNotContainsString($exception->getMessage(), json_encode($context));

                return true;
            });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function assertSafeQueryLogContext(array $context, string $pairingCode, string $action): void
    {
        $encoded = json_encode($context);

        $this->assertSame($action, $context['action']);
        $this->assertArrayHasKey('exception_class', $context);
        $this->assertArrayHasKey('sqlstate', $context);
        $this->assertArrayHasKey('error_code', $context);
        $this->assertArrayNotHasKey('exception', $context);
        $this->assertArrayNotHasKey('sql', $context);
        $this->assertArrayNotHasKey('bindings', $context);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString($pairingCode, $encoded);
        $this->assertStringNotContainsString('pairing_code', $encoded);
        $this->assertStringNotContainsString('insert into', strtolower($encoded));
        $this->assertStringNotContainsString('update ', strtolower($encoded));
    }

    private function kiosk(string $code): IpadInstance
    {
        static $instanceSuffix = 0;
        $instanceSuffix++;

        $instance = IpadInstance::create([
            'name' => 'iPad Hal '.$instanceSuffix,
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => $code,
        ]);
        $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Ontevreden',
            'sort_order' => 1,
        ]);
        $instance->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 2,
        ]);

        return $instance->fresh(['workshopOptions', 'answerOptions']);
    }

    /**
     * @param  list<array{id?: int, text: string}>|null  $answerOptions
     * @return array{name: string, workshops: list<array{id?: int, text: string}>, answer_options: list<array{id?: int, text: string}>}
     */
    private function instancePayload(string $name, ?int $workshopId = null, ?array $answerOptions = null): array
    {
        $workshop = ['text' => 'Workshop Techniek'];

        if ($workshopId !== null) {
            $workshop['id'] = $workshopId;
        }

        return [
            'name' => $name,
            'workshops' => [$workshop],
            'answer_options' => $answerOptions ?? $this->minAnswerOptionsPayload(),
        ];
    }
}
