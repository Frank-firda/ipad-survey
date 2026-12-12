<?php

namespace Tests\Feature;

use App\Models\IpadInstance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ExcelExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_downloads_a_readable_xlsx_workbook(): void
    {
        $instance = $this->makeInstance('iPad Hoofdingang', 'FIR-1111-AAAA');
        $workshop = $instance->workshopOptions()->create(['text' => 'Workshop Techniek']);
        $answer = $workshop->answerOptions()->create([
            'value' => 4,
            'text' => 'Tevreden',
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Tevreden',
            'created_at' => '2026-04-02 09:30:00',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('responses.export'));

        $response->assertOk();
        $response->assertDownload('ipad-survey-antwoorden.xlsx');
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );

        $rows = $this->workbookRows($response);
        $this->assertSame(
            ['Datum en tijd', 'iPad-instantie', 'Workshop', 'Antwoord', 'Score'],
            $rows[0],
        );
        $this->assertSame('2026-04-02 09:30:00', $rows[1][0]);
        $this->assertSame('iPad Hoofdingang', $rows[1][1]);
        $this->assertSame('Workshop Techniek', $rows[1][2]);
        $this->assertSame('Tevreden', $rows[1][3]);
        $this->assertEquals(4, $rows[1][4]);
    }

    public function test_export_keeps_instance_date_and_time_filters(): void
    {
        $included = $this->makeInstance('iPad Hoofdingang', 'FIR-2222-BBBB');
        $workshop = $included->workshopOptions()->create(['text' => 'Workshop Media']);
        $answer = $workshop->answerOptions()->create([
            'value' => 2,
            'text' => 'Neutraal',
            'sort_order' => 1,
        ]);
        $included->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'In de filter',
            'created_at' => '2026-05-10 14:05:00',
        ]);
        $included->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => 'Buiten de filter',
            'created_at' => '2026-05-11 14:05:00',
        ]);

        $other = $this->makeInstance('iPad Aula', 'FIR-3333-CCCC');
        $otherWorkshop = $other->workshopOptions()->create(['text' => 'Workshop Zorg']);
        $otherAnswer = $otherWorkshop->answerOptions()->create([
            'value' => 1,
            'text' => 'Andere iPad',
            'sort_order' => 1,
        ]);
        $other->responses()->create([
            'workshop_option_id' => $otherWorkshop->id,
            'answer_option_id' => $otherAnswer->id,
            'answer_text' => 'Andere iPad',
            'created_at' => '2026-05-10 14:05:00',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('responses.export', [
                'instance' => $included->id,
                'from' => '2026-05-10T14:00',
                'to' => '2026-05-10T15:00',
            ]));

        $response->assertOk();
        $rows = $this->workbookRows($response);
        $this->assertCount(2, $rows);
        $this->assertSame('In de filter', $rows[1][3]);
        $this->assertSame('iPad Hoofdingang', $rows[1][1]);
    }

    public function test_export_sanitizes_formula_injection(): void
    {
        $instance = $this->makeInstance('=iPad Hoofdingang', 'FIR-4444-DDDD');
        $workshop = $instance->workshopOptions()->create(['text' => '@Workshop']);
        $answer = $workshop->answerOptions()->create([
            'value' => 3,
            'text' => 'Ok',
            'sort_order' => 1,
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => ' +1+1',
            'created_at' => '2026-06-01 08:00:00',
        ]);
        $instance->responses()->create([
            'workshop_option_id' => $workshop->id,
            'answer_option_id' => $answer->id,
            'answer_text' => '=CMD()',
            'created_at' => '2026-06-01 08:01:00',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('responses.export', ['instance' => $instance->id]));

        $rows = $this->workbookRows($response);
        $this->assertSame("'=iPad Hoofdingang", $rows[1][1]);
        $this->assertSame("'@Workshop", $rows[1][2]);
        $this->assertSame("'=CMD()", $rows[1][3]);
        $this->assertSame("' +1+1", $rows[2][3]);
    }

    public function test_guests_cannot_export(): void
    {
        $this->get(route('responses.export'))->assertRedirect(route('login'));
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

    private function makeInstance(string $name, string $code): IpadInstance
    {
        return IpadInstance::create([
            'name' => $name,
            'question_text' => 'Hoe heb je dit ervaren?',
            'pairing_code' => $code,
        ]);
    }
}
