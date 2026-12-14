<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicAnswersAndOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_redirects_to_the_instance_overview(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('ipad-instances.index'));
    }

    public function test_login_page_does_not_link_to_registration(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Account aanmaken')
            ->assertDontSee(route('register'), false);
    }

    public function test_public_answers_are_limited_to_the_pairing_code(): void
    {
        $first = $this->instanceWithResponse('iPad Hoofdingang', 'FIR-1111-AAAA', 'Alleen hoofdingang');
        $second = $this->instanceWithResponse('iPad Aula', 'FIR-2222-BBBB', 'Alleen aula');

        $this->post(route('public.answers.lookup'), ['pairing_code' => 'fir-1111-aaaa'])
            ->assertRedirect(route('public.answers.show'));

        $this->get(route('public.answers.show'))
            ->assertOk()
            ->assertSee('Alleen hoofdingang')
            ->assertSee('Geselecteerde workshops')
            ->assertSee('1 · 100%')
            ->assertDontSee('Alleen aula')
            ->assertDontSee($second->name);

        $this->post(route('public.answers.lookup'), ['pairing_code' => 'ONGELDIG'])
            ->assertSessionHasErrors('pairing_code');

        $this->assertGuest();
        $this->get(route('responses.index'))->assertRedirect(route('login'));

        $first->update(['is_active' => false]);
        $this->post(route('public.answers.clear'));
        $this->post(route('public.answers.lookup'), ['pairing_code' => $first->pairing_code])
            ->assertSessionHasErrors('pairing_code');
    }

    public function test_admin_charts_appear_only_for_one_selected_instance_and_follow_filters(): void
    {
        $instance = $this->instanceWithResponse('iPad Hoofdingang', 'FIR-3333-CCCC', 'Gefilterd antwoord');
        $other = $this->instanceWithResponse('iPad Aula', 'FIR-4444-DDDD', 'Andere iPad');

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('responses.index'))
            ->assertOk()
            ->assertDontSee('Antwoorden per workshop');

        $this->get(route('responses.index', ['instance' => $instance->id]))
            ->assertOk()
            ->assertSee('Antwoorden per workshop')
            ->assertSee('Gefilterd antwoord')
            ->assertSee('1 · 100%')
            ->assertDontSee('Andere iPad');

        $this->get(route('responses.index', [
            'instance' => $other->id,
            'from' => now()->addDay()->format('Y-m-d\TH:i'),
        ]))
            ->assertOk()
            ->assertSee('0 antwoorden')
            ->assertSee('0 · 0%');
    }

    public function test_answer_options_are_saved_per_workshop_and_cannot_be_deleted_when_used(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(route('ipad-instances.store'), [
            'name' => 'iPad Hoofdingang',
            'workshops' => [
                [
                    'text' => 'Workshop Techniek',
                    'answer_options' => [
                        ['text' => 'Neutraal'],
                        ['text' => 'Goed'],
                    ],
                ],
                [
                    'text' => 'Workshop Media & Design',
                    'answer_options' => [
                        ['text' => 'Slecht'],
                        ['text' => 'Uitstekend'],
                    ],
                ],
            ],
        ])->assertRedirect(route('ipad-instances.create'));

        $instance = IpadInstance::with('workshopOptions.answerOptions')->firstOrFail();
        $techniek = $instance->workshopOptions->firstWhere('text', 'Workshop Techniek');
        $media = $instance->workshopOptions->firstWhere('text', 'Workshop Media & Design');

        $this->assertSame(['Neutraal', 'Goed'], $techniek->answerOptions->pluck('text')->all());
        $this->assertSame(['Slecht', 'Uitstekend'], $media->answerOptions->pluck('text')->all());

        $used = $techniek->answerOptions->first();
        $instance->responses()->create([
            'workshop_option_id' => $techniek->id,
            'answer_option_id' => $used->id,
            'answer_text' => $used->text,
        ]);

        $this->put(route('ipad-instances.update', $instance), [
            'name' => 'iPad Hoofdingang',
            'workshops' => [
                [
                    'id' => $techniek->id,
                    'text' => 'Workshop Techniek',
                    'answer_options' => [
                        ['id' => $techniek->answerOptions->last()->id, 'text' => 'Goed'],
                        ['text' => 'Prima'],
                    ],
                ],
                [
                    'id' => $media->id,
                    'text' => 'Workshop Media & Design',
                    'answer_options' => [
                        ['id' => $media->answerOptions[0]->id, 'text' => 'Slecht'],
                        ['id' => $media->answerOptions[1]->id, 'text' => 'Uitstekend'],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('workshops.0.answer_options');

        $this->assertDatabaseHas('answer_options', ['id' => $used->id, 'text' => 'Neutraal']);
    }

    public function test_kiosk_rejects_an_answer_from_another_workshop(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hoofdingang',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-5555-EEEE',
        ]);
        $techniek = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $media = $instance->workshopOptions()->create(['text' => 'Workshop Media & Design']);
        $techniek->answerOptions()->create(['value' => 1, 'text' => 'Goed', 'sort_order' => 1]);
        $mediaAnswer = $media->answerOptions()->create(['value' => 1, 'text' => 'Slecht', 'sort_order' => 1]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code]);
        $page = $this->from(route('kiosk.survey'))
            ->followingRedirects()
            ->post(route('kiosk.response.store'), [
                'workshop_option_id' => $techniek->id,
                'answer_option_id' => $mediaAnswer->id,
            ]);

        $page->assertOk()
            ->assertSee('De gekozen optie is niet geldig. Probeer het opnieuw.');
        $this->assertDatabaseCount('responses', 0);

        $html = $page->getContent();
        $this->assertStringContainsString('\u0022workshopId\u0022:\u0022'.$techniek->id.'\u0022', $html);
        $this->assertStringContainsString('\u0022ratingText\u0022:\u0022Slecht\u0022', $html);
        $this->assertMatchesRegularExpression('/value="'.$techniek->id.'"[^>]*\schecked(?=[\s>])/s', $html);
    }

    public function test_pairing_code_lookup_is_rate_limited(): void
    {
        try {
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $this->post(route('kiosk.pair.store'), ['pairing_code' => 'FIR-0000-ZZZZ'])
                    ->assertSessionHasErrors('pairing_code');
            }

            $this->post(route('kiosk.pair.store'), ['pairing_code' => 'FIR-0000-ZZZZ'])
                ->assertStatus(429);

            $this->post(route('public.answers.lookup'), ['pairing_code' => 'ONGELDIG'])
                ->assertSessionHasErrors('pairing_code');
        } finally {
            Cache::flush();
        }
    }

    public function test_public_results_throttle_does_not_block_pairing(): void
    {
        try {
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $this->post(route('public.answers.lookup'), ['pairing_code' => 'ONGELDIG'])
                    ->assertSessionHasErrors('pairing_code');
            }

            $this->post(route('public.answers.lookup'), ['pairing_code' => 'ONGELDIG'])
                ->assertStatus(429);

            $this->post(route('kiosk.pair.store'), ['pairing_code' => 'FIR-0000-ZZZZ'])
                ->assertSessionHasErrors('pairing_code');
        } finally {
            Cache::flush();
        }
    }

    private function instanceWithResponse(string $name, string $code, string $answerText): IpadInstance
    {
        $instance = IpadInstance::create([
            'name' => $name,
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => $code,
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $workshop->answerOptions()->create([
            'value' => 1,
            'text' => $answerText,
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => $answerText,
        ]);

        return $instance;
    }
}
