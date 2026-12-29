<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PairingCodeNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pairing_code_with_spaces_between_characters_is_accepted(): void
    {
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-82K9-PQ4M',
        ]);
        $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);

        $spaced = 'F I R - 8 2 K 9 - P Q 4 M';

        $this->from(route('home'))
            ->followingRedirects()
            ->post(route('kiosk.pair.store'), ['pairing_code' => $spaced])
            ->assertOk()
            ->assertSee('Hoe heb je dit ervaren?')
            ->assertDontSee('validation.max.string');

        $this->post(route('public.answers.clear'));
        $this->from(route('public.answers'))
            ->followingRedirects()
            ->post(route('public.answers.lookup'), ['pairing_code' => $spaced])
            ->assertOk()
            ->assertSee('iPad Hal')
            ->assertDontSee($instance->pairing_code)
            ->assertDontSee('validation.max.string');
    }

    public function test_an_overlong_pairing_code_shows_a_dutch_error(): void
    {
        $tooLong = str_repeat('A', 21);

        $this->from(route('home'))
            ->followingRedirects()
            ->post(route('kiosk.pair.store'), ['pairing_code' => $tooLong])
            ->assertOk()
            ->assertSee('De koppelcode is te lang.')
            ->assertDontSee('validation.max.string');

        $this->from(route('public.answers'))
            ->followingRedirects()
            ->post(route('public.answers.lookup'), ['pairing_code' => $tooLong])
            ->assertOk()
            ->assertSee('De koppelcode is te lang.')
            ->assertDontSee('validation.max.string');
    }
}
