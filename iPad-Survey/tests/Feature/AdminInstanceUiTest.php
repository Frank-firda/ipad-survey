<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInstanceUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_shows_status_filters_toggle_and_delete_confirmation(): void
    {
        $active = $this->makeInstance('Actieve iPad', true, 'FIR-UI01-0001');
        $inactive = $this->makeInstance('Inactieve iPad', false, 'FIR-UI01-0002');
        $admin = User::factory()->create();

        $activePage = $this->actingAs($admin)
            ->get(route('ipad-instances.index', ['status' => 'active']));

        $activePage->assertOk();
        $activeHtml = $activePage->getContent();
        $this->assertCurrentStatusFilter($activeHtml, 'Actief');
        $this->assertStringContainsString(route('ipad-instances.index', ['status' => 'active']), $activeHtml);
        $this->assertStringContainsString(route('ipad-instances.index', ['status' => 'inactive']), $activeHtml);
        $this->assertStringContainsString(route('ipad-instances.index', ['status' => 'all']), $activeHtml);
        $this->assertStringContainsString('>Actief<', $activeHtml);
        $this->assertMatchesRegularExpression('/>\s*Deactiveren\s*</', $activeHtml);
        $this->assertDoesNotMatchRegularExpression('/>\s*Activeren\s*</', $activeHtml);
        $this->assertSame(1, substr_count($activeHtml, 'aria-current="page"'));
        $this->assertMatchesRegularExpression(
            '/<form[^>]*action="'.preg_quote(route('ipad-instances.toggle', $active), '/').'"[\s\S]*?name="_method" value="PATCH"[\s\S]*?name="is_active" value="0"[\s\S]*?>\s*Deactiveren\s*</',
            $activeHtml,
        );
        $this->assertMatchesRegularExpression(
            '/<form[^>]*id="delete-ipad-instance-'.$active->id.'"[^>]*action="'.preg_quote(route('ipad-instances.destroy', $active), '/').'"[\s\S]*?name="_method" value="DELETE"/',
            $activeHtml,
        );
        $this->assertStringContainsString('name="_token"', $activeHtml);
        $activePage->assertSee('Weet je zeker dat je');
        $activePage->assertSee('permanent wilt verwijderen');
        $activePage->assertSee('Een instantie met antwoorden kan niet worden verwijderd.');
        $activePage->assertSee('xl:ml-[232px]', false);
        $activePage->assertSee('xl:grid-cols-subgrid', false);
        $activePage->assertSee('Dit kan niet ongedaan worden gemaakt.');
        $activePage->assertDontSee('Alle gekoppelde workshops en antwoorden worden ook verwijderd.');
        $activePage->assertSee('role="dialog"', false);
        $activePage->assertDontSee('Inactieve iPad');

        $allPage = $this->get(route('ipad-instances.index', ['status' => 'all']));
        $allHtml = $allPage->getContent();
        $allPage->assertOk();
        $this->assertCurrentStatusFilter($allHtml, 'Alles');
        $this->assertMatchesRegularExpression('/>\s*Deactiveren\s*</', $allHtml);
        $this->assertMatchesRegularExpression('/>\s*Activeren\s*</', $allHtml);
        $this->assertStringContainsString('>Actief<', $allHtml);
        $this->assertStringContainsString('>Inactief<', $allHtml);
        $this->assertMatchesRegularExpression(
            '/<form[^>]*action="'.preg_quote(route('ipad-instances.toggle', $inactive), '/').'"[\s\S]*?name="_method" value="PATCH"[\s\S]*?name="is_active" value="1"[\s\S]*?>\s*Activeren\s*</',
            $allHtml,
        );

        $inactivePage = $this->get(route('ipad-instances.index', ['status' => 'inactive']));
        $inactivePage->assertOk();
        $this->assertCurrentStatusFilter($inactivePage->getContent(), 'Inactief');
    }

    public function test_show_page_has_status_badge_toggle_and_delete_confirmation(): void
    {
        $active = $this->makeInstance('Hal iPad', true, 'FIR-UI02-0001');
        $inactive = $this->makeInstance('Balie iPad', false, 'FIR-UI02-0002');
        $admin = User::factory()->create();

        $activePage = $this->actingAs($admin)->get(route('ipad-instances.show', $active));
        $activeHtml = $activePage->getContent();

        $activePage->assertOk();
        $activePage->assertSee('>Actief<', false);
        $activePage->assertSee('Deactiveren');
        $activePage->assertSee('Exporteer naar Excel');
        $activePage->assertSee(route('responses.export', ['instance' => $active->id]), false);
        $this->assertMatchesRegularExpression(
            '/<a[^>]*href="'.preg_quote(route('responses.export', ['instance' => $active->id]), '/').'"[^>]*aria-label="Exporteer naar Excel"/',
            $activeHtml,
        );
        $activePage->assertSee('Weet je zeker dat je');
        $activePage->assertSee($active->name);
        $activePage->assertSee('permanent wilt verwijderen');
        $activePage->assertSee('Een instantie met antwoorden kan niet worden verwijderd.');
        $activePage->assertSee('Dit kan niet ongedaan worden gemaakt.');
        $activePage->assertDontSee('Alle gekoppelde workshops en antwoorden worden ook verwijderd.');
        $this->assertMatchesRegularExpression(
            '/<form[^>]*action="'.preg_quote(route('ipad-instances.toggle', $active), '/').'"[\s\S]*?name="_method" value="PATCH"[\s\S]*?>\s*Deactiveren\s*</',
            $activeHtml,
        );
        $this->assertMatchesRegularExpression(
            '/<form[^>]*action="'.preg_quote(route('ipad-instances.destroy', $active), '/').'"[\s\S]*?name="_method" value="DELETE"[\s\S]*?Weet je zeker dat je[\s\S]*?type="submit"/',
            $activeHtml,
        );

        $inactivePage = $this->get(route('ipad-instances.show', $inactive));
        $inactivePage->assertOk();
        $inactivePage->assertSee('>Inactief<', false);
        $inactivePage->assertSee('Activeren');
        $this->assertMatchesRegularExpression(
            '/action="'.preg_quote(route('ipad-instances.toggle', $inactive), '/').'"[\s\S]*?name="is_active" value="1"/',
            $inactivePage->getContent(),
        );
    }

    public function test_instance_form_exposes_prompt_fields_and_custom_workshops(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'Hal',
            'description' => 'Bij de ingang',
            'header_text' => 'Welkom bij de open dag',
            'question_text' => 'Welke workshop bezocht je?',
            'pairing_code' => 'FIR-UI03-0001',
            'is_active' => true,
        ]);
        $instance->workshopOptions()->create(['text' => 'Open dag robotica']);
        $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);

        $create = $this->actingAs($admin)->get(route('ipad-instances.create'));
        $createHtml = $create->getContent();

        $create->assertOk();
        $create->assertSee('name="header_text"', false);
        $create->assertSee('name="question_text"', false);
        $create->assertSee('Eigen workshop');
        $create->assertSee('Workshop toevoegen');
        $create->assertSee('+ Optie toevoegen');
        $create->assertSee('Workshoparchief');
        $create->assertSee('Archiveren');
        $create->assertSee('Minimaal twee opties.');
        $create->assertSee('x-data="instanceForm(', false);
        foreach ([
            'Workshop Software Development',
            'Workshop Media & Design',
            'Workshop Techniek',
            'Workshop Zorg & Welzijn',
            'Workshop Ondernemen',
        ] as $preset) {
            $create->assertSee($preset);
            $this->assertStringContainsString('value="'.e($preset).'"', $createHtml);
        }
        $this->assertMatchesRegularExpression('/id="header_text"[^>]*maxlength="1000"/', $createHtml);
        $this->assertMatchesRegularExpression('/id="question_text"[^>]*maxlength="1000"/', $createHtml);
        $this->assertMatchesRegularExpression('/id="question_text"[^>]*>Aan welke workshop heb je meegedaan\?</', $createHtml);
        $this->assertDoesNotMatchRegularExpression('/id="question_text"[^>]*\brequired\b/', $createHtml);

        $edit = $this->get(route('ipad-instances.edit', $instance));
        $editHtml = $edit->getContent();

        $edit->assertOk();
        $edit->assertSee('Welkom bij de open dag');
        $edit->assertSee('Welke workshop bezocht je?');
        $edit->assertSee('Open dag robotica');
        $this->assertMatchesRegularExpression('/id="question_text"[^>]*\brequired\b/', $editHtml);
        $this->assertMatchesRegularExpression('/id="header_text"[^>]*>Welkom bij de open dag</', $editHtml);
        $this->assertMatchesRegularExpression('/id="question_text"[^>]*>Welke workshop bezocht je\?</', $editHtml);
        $this->assertStringContainsString('Open dag robotica', $editHtml);

        foreach ([$createHtml, $editHtml] as $html) {
            $this->assertWorkshopHiddenInputsShareOneXForRoot($html);
        }
    }

    public function test_create_and_edit_forms_submit_workshop_id_and_text_from_one_x_for_root(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'Hal',
            'question_text' => 'Welke workshop bezocht je?',
            'pairing_code' => 'FIR-UI03-0002',
        ]);
        $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);

        $createHtml = $this->actingAs($admin)
            ->get(route('ipad-instances.create'))
            ->assertOk()
            ->getContent();
        $editHtml = $this->get(route('ipad-instances.edit', $instance))
            ->assertOk()
            ->getContent();

        $this->assertWorkshopHiddenInputsShareOneXForRoot($createHtml);
        $this->assertWorkshopHiddenInputsShareOneXForRoot($editHtml);
    }

    public function test_failed_validation_keeps_custom_workshop_input_and_shows_nested_errors(): void
    {
        $admin = User::factory()->create();

        $kept = $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => '',
                'header_text' => 'Welkom bij de open dag',
                'question_text' => 'Welke workshop bezocht je?',
                'workshops' => [
                    ['text' => 'Open dag robotica'],
                ],
                'answer_options' => [
                    ['text' => 'Uitstekend'],
                    ['text' => 'Kan beter'],
                ],
            ]);

        $kept->assertOk();
        $kept->assertSee('Vul een naam in voor de iPad-instantie.');
        $kept->assertSee('Je invoer is bewaard.');
        $kept->assertSee('Welkom bij de open dag');
        $kept->assertSee('Welke workshop bezocht je?');
        $kept->assertSee('Open dag robotica');
        $kept->assertSee('Uitstekend');
        $kept->assertSee('Kan beter');

        $duplicate = $this->followingRedirects()
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Dubbel',
                'question_text' => 'Welke workshop bezocht je?',
                'workshops' => [
                    ['text' => 'Robotica'],
                    ['text' => 'robotica'],
                ],
                'answer_options' => [
                    ['text' => 'Goed'],
                    ['text' => 'Goed'],
                ],
            ]);

        $duplicate->assertOk();
        $duplicate->assertSee('Een workshop kan maar één keer worden geselecteerd.');
        $duplicate->assertSee('Antwoordopties moeten uniek zijn.');
        $duplicate->assertSee('Robotica');
        $duplicate->assertSee('Goed');

        $unique = $this->followingRedirects()
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'iPad Uniek',
                'question_text' => 'Welke workshop bezocht je?',
                'workshops' => [
                    ['text' => 'Robotica'],
                ],
                'answer_options' => [
                    ['text' => 'Goed'],
                    ['text' => 'goed'],
                ],
            ]);

        $unique->assertOk();
        $unique->assertSee('Antwoordopties moeten uniek zijn.');
        $unique->assertSee('Goed');

        $tooLong = $this->followingRedirects()
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => 'Te lange tekst',
                'header_text' => str_repeat('k', 1001),
                'question_text' => str_repeat('v', 1001),
                'workshops' => [
                    ['text' => 'Workshop Techniek'],
                ],
                'answer_options' => [
                    ['text' => 'Goed'],
                    ['text' => 'Matig'],
                ],
            ]);

        $tooLong->assertOk();
        $tooLong->assertSee('De koptekst mag maximaal 1000 tekens bevatten.');
        $tooLong->assertSee('De vraagtekst mag maximaal 1000 tekens bevatten.');
    }

    public function test_edit_form_shows_deletion_guards_for_workshops_and_answer_options(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'iPad Hal',
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => 'FIR-UI04-0001',
        ]);
        $kept = $instance->workshopOptions()->create(['text' => 'Blijft']);
        $used = $instance->workshopOptions()->create(['text' => 'Heeft antwoorden']);
        $answer = $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Goed',
            'sort_order' => 1,
        ]);
        $second = $instance->answerOptions()->create([
            'value' => 2,
            'text' => 'Matig',
            'sort_order' => 2,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $used->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Goed',
        ]);

        $workshopGuard = $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'question_text' => 'Hoe heb je dit ervaren?',
                'workshops' => [
                    ['id' => $kept->id, 'text' => 'Blijft'],
                ],
                'answer_options' => [
                    ['text' => 'Een'],
                    ['text' => 'Twee'],
                ],
            ]);

        $workshopGuard->assertOk();
        $workshopGuard->assertSee('De workshop "Heeft antwoorden" kan niet worden losgekoppeld omdat er al antwoorden aan gekoppeld zijn.');
        $workshopGuard->assertSee('Heeft antwoorden');

        $questionGuard = $this->followingRedirects()
            ->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'header_text' => 'Bewaarde kop',
                'question_text' => '',
                'workshops' => [
                    ['id' => $kept->id, 'text' => 'Blijft'],
                    ['id' => $used->id, 'text' => 'Heeft antwoorden'],
                    ['text' => 'Tijdelijke workshop'],
                ],
                'answer_options' => [
                    ['id' => $answer->id, 'text' => 'Goed'],
                    ['id' => $second->id, 'text' => 'Matig'],
                ],
            ]);

        $questionGuard->assertOk();
        $questionGuard->assertSee('Vul de vraagtekst in.');
        $questionGuard->assertSee('Bewaarde kop');
        $questionGuard->assertSee('Tijdelijke workshop');

        $optionGuard = $this->followingRedirects()
            ->from(route('ipad-instances.edit', $instance))
            ->put(route('ipad-instances.update', $instance), [
                'name' => 'iPad Hal',
                'question_text' => 'Hoe heb je dit ervaren?',
                'workshops' => [
                    ['id' => $kept->id, 'text' => 'Blijft'],
                    ['id' => $used->id, 'text' => 'Heeft antwoorden'],
                ],
                'answer_options' => [
                    ['id' => $second->id, 'text' => 'Matig'],
                    ['text' => 'Prima'],
                ],
            ]);

        $optionGuard->assertOk();
        $optionGuard->assertSee('De antwoordoptie "Goed" kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.');
        $optionGuard->assertSee('Matig');
        $optionGuard->assertSee('Prima');
        $this->assertDatabaseHas('workshop_options', ['id' => $kept->id]);
        $this->assertDatabaseHas('answer_options', ['id' => $answer->id]);
    }

    public function test_edit_form_keeps_a_workshop_id_when_the_name_contains_brackets(): void
    {
        $admin = User::factory()->create();
        $instance = IpadInstance::create([
            'name' => 'Hal',
            'question_text' => 'Welke workshop bezocht je?',
            'pairing_code' => 'FIR-UI05-0001',
        ]);
        $workshop = $instance->workshopOptions()->create(['text' => 'Hal]A "speciaal"']);
        $answer = $instance->answerOptions()->create([
            'value' => 1,
            'text' => 'Uitstekend',
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('ipad-instances.edit', $instance));
        $html = $response->getContent();

        $response->assertOk();
        $response->assertSee('Hal]A', false);
        $response->assertSee('speciaal', false);
        $response->assertSee('workshops[${index}][id]', false);
        $response->assertSee('workshops[${index}][text]', false);
        $response->assertSee('answer_options[${optionIndex}][id]', false);
        $response->assertSee('answer_options[${optionIndex}][text]', false);
        $response->assertDontSee('answer_options[Hal]', false);
        $response->assertDontSee('name="workshops[]"', false);
        $this->assertStringContainsString('\u0022id\u0022:'.$workshop->id, $html);
        $this->assertStringContainsString('\u0022id\u0022:'.$answer->id, $html);

        $second = $instance->answerOptions()->create([
            'value' => 2,
            'text' => 'Kan beter',
            'sort_order' => 2,
        ]);

        $this->put(route('ipad-instances.update', $instance), [
            'name' => 'Hal',
            'question_text' => 'Welke workshop bezocht je?',
            'workshops' => [
                ['id' => $workshop->id, 'text' => 'Nieuwe]naam'],
            ],
            'answer_options' => [
                ['id' => $answer->id, 'text' => 'Uitstekend'],
                ['id' => $second->id, 'text' => 'Kan beter'],
            ],
        ])->assertRedirect(route('ipad-instances.show', $instance));

        $this->assertDatabaseHas('workshop_options', [
            'id' => $workshop->id,
            'text' => 'Nieuwe]naam',
        ]);
    }

    public function test_validation_failure_restores_structured_workshop_input(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('ipad-instances.create'))
            ->post(route('ipad-instances.store'), [
                'name' => '',
                'header_text' => 'Welkom bij de open dag',
                'question_text' => 'Welke workshop bezocht je?',
                'workshops' => [
                    ['id' => '42', 'text' => 'Hal]A "speciaal"'],
                ],
                'answer_options' => [
                    ['id' => '7', 'text' => 'Uitstekend'],
                    ['id' => '', 'text' => 'Kan beter'],
                ],
            ]);

        $response->assertOk();
        $response->assertSee('Vul een naam in voor de iPad-instantie.');
        $response->assertSee('Hal]A', false);
        $response->assertSee('speciaal', false);
        $response->assertSee('Uitstekend');
        $response->assertSee('Kan beter');
        $response->assertSee('Welkom bij de open dag');
        $html = $response->getContent();
        $this->assertStringContainsString('\u0022id\u0022:42', $html);
        $this->assertStringContainsString('\u0022id\u0022:7', $html);
    }

    public function test_delete_with_responses_shows_the_error_on_index_and_show(): void
    {
        $admin = User::factory()->create();
        $blocked = $this->makeInstance('Heeft antwoorden', true, 'FIR-UI07-0001');
        $workshop = $blocked->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $blocked->answerOptions()->create([
            'value' => 1,
            'text' => 'Goed',
            'sort_order' => 1,
        ]);
        $blocked->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Goed',
        ]);
        $message = 'Deze iPad-instantie kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.';

        $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('ipad-instances.index', ['status' => 'all']))
            ->delete(route('ipad-instances.destroy', $blocked))
            ->assertOk()
            ->assertSee($message)
            ->assertSee('role="alert"', false);

        $this->assertDatabaseHas('ipad_instances', ['id' => $blocked->id]);

        $this->followingRedirects()
            ->from(route('ipad-instances.show', $blocked))
            ->delete(route('ipad-instances.destroy', $blocked))
            ->assertOk()
            ->assertSee($message)
            ->assertSee('role="alert"', false);

        $this->assertDatabaseHas('ipad_instances', ['id' => $blocked->id]);
    }

    public function test_default_kiosk_renders_the_prompt_once(): void
    {
        $instance = IpadInstance::create([
            'name' => 'Standaard kiosk',
            'pairing_code' => 'FIR-HDR0-0001',
        ]);
        $prompt = IpadInstance::DEFAULT_PROMPT;

        $this->assertSame($prompt, $instance->header_text);
        $this->assertSame($prompt, $instance->question_text);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $instance->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        $page = $this->get(route('kiosk.survey'));
        $page->assertOk();
        $page->assertDontSee('data-kiosk-header', false);
        $this->assertSame(2, substr_count($page->getContent(), $prompt));
    }

    public function test_kiosk_survey_renders_a_non_empty_header_text_escaped(): void
    {
        $withHeader = IpadInstance::create([
            'name' => 'Kiosk met kop',
            'header_text' => 'Welkom <b>open dag</b>',
            'question_text' => 'Welke workshop bezocht je?',
            'pairing_code' => 'FIR-HDR1-0001',
        ]);
        $withoutHeader = IpadInstance::create([
            'name' => 'Kiosk zonder kop',
            'header_text' => null,
            'question_text' => 'Alleen de vraag',
            'pairing_code' => 'FIR-HDR1-0002',
        ]);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $withHeader->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        $shown = $this->get(route('kiosk.survey'));
        $shown->assertOk();
        $shown->assertSee('Welkom <b>open dag</b>');
        $shown->assertSee('Welke workshop bezocht je?');
        $shown->assertSee('data-kiosk-header', false);
        $shown->assertDontSee('<b>open dag</b>', false);

        $this->post(route('kiosk.pair.store'), ['pairing_code' => $withoutHeader->pairing_code])
            ->assertRedirect(route('kiosk.survey'));

        $hidden = $this->get(route('kiosk.survey'));
        $hidden->assertOk();
        $hidden->assertSee('Alleen de vraag');
        $hidden->assertDontSee('data-kiosk-header', false);
    }

    private function makeInstance(string $name, bool $active, string $code): IpadInstance
    {
        return IpadInstance::create([
            'name' => $name,
            'question_text' => 'Vraag?',
            'pairing_code' => $code,
            'is_active' => $active,
        ]);
    }

    private function assertCurrentStatusFilter(string $html, string $label): void
    {
        preg_match_all('/<a\b[^>]*aria-current="page"[^>]*>(.*?)<\/a>/s', $html, $matches);
        $labels = array_map(fn (string $text) => trim(strip_tags($text)), $matches[1]);

        $this->assertSame([$label], $labels);
    }

    private function assertWorkshopHiddenInputsShareOneXForRoot(string $html): void
    {
        $this->assertMatchesRegularExpression(
            '/<template x-for="\(row, index\) in submitted" :key="row\.key">\s*<div>\s*<input type="hidden" :name="`workshops\[\$\{index\}\]\[id\]`" :value="row\.id \?\? \'\'">\s*<input type="hidden" :name="`workshops\[\$\{index\}\]\[text\]`" :value="row\.text">\s*<\/div>\s*<\/template>/',
            $html,
        );
    }
}
