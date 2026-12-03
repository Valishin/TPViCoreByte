<?php

namespace Tests\Feature\Pos;

use App\Enums\UserRole;
use App\Filament\Pages\FiscalExport;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Fiscal\FiscalExportService;
use App\Support\FiscalQuarter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

/** Botones de trimestre de la exportación fiscal. */
class FiscalExportQuarterTest extends PosTestCase
{
    private function at(string $madrid): void
    {
        $this->travelTo(CarbonImmutable::parse($madrid, 'Europe/Madrid'));
    }

    private function page(): Testable
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create(), 'web');
        Filament::setCurrentPanel('admin');

        return Livewire::test(FiscalExport::class);
    }

    private function press(Testable $page, int $quarter): Testable
    {
        return $page->callAction($this->button($quarter));
    }

    private function button(int $quarter): array
    {
        return [['name' => "quarter{$quarter}", 'context' => ['schemaComponent' => 'form']]];
    }

    private function assertRange(Testable $page, string $from, string $to): void
    {
        $this->assertSame($from, Carbon::parse($page->get('data.from'))->toDateString());
        $this->assertSame($to, Carbon::parse($page->get('data.to'))->toDateString());
    }

    /** Vende un ticket en ese momento y devuelve su número completo. */
    private function ticketAt(string $madrid): string
    {
        $this->at($madrid);

        return Ticket::findOrFail($this->checkout(
            $this->orderWith([[$this->product('Caña', 250, $this->drinks), 1]]),
            [['method' => 'efectivo', 'amount' => 250]],
        )->json('data.ticket.id'))->full_number;
    }

    /** @return array<string, string> */
    private function unzip(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);

        return $files;
    }

    /** @return list<string> números de tickets.csv */
    private function numbers(array $files): array
    {
        $rows = array_slice(array_filter(explode("\n", $files['tickets.csv'])), 1);

        return array_map(fn (string $row) => str_getcsv($row, ';', '"', '')[0], $rows);
    }

    public static function quarters(): array
    {
        return [
            '1T' => [1, '2025-01-01', '2025-03-31'],
            '2T' => [2, '2025-04-01', '2025-06-30'],
            '3T' => [3, '2025-07-01', '2025-09-30'],
            '4T' => [4, '2025-10-01', '2025-12-31'],
        ];
    }

    #[DataProvider('quarters')]
    public function test_each_button_fills_the_range(int $number, string $from, string $to): void
    {
        $this->at('2026-01-15 10:00');

        $page = $this->press($this->page(), $number);

        $this->assertRange($page, $from, $to);
        $page->assertDontSee('Trimestre sin terminar')
            ->call('export')->assertHasNoErrors()->assertFileDownloaded("exportacion-fiscal-2025-{$number}T.zip");
    }

    public function test_limits_are_madrid_midnights_also_if_the_app_runs_in_utc(): void
    {
        $this->at('2026-12-03 10:00');
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');

        try {
            $first = new FiscalQuarter(2026, 1); // empieza en horario de invierno y acaba en el de verano
            $this->assertSame('2026-01-01T00:00:00+01:00', $first->start()->toIso8601String());
            $this->assertSame('2026-03-31T23:59:59+02:00', $first->end()->toIso8601String());
            $this->assertSame('2025-12-31T23:59:59+01:00', (new FiscalQuarter(2025, 4))->end()->toIso8601String());
        } finally {
            date_default_timezone_set('Europe/Madrid');
        }
    }

    public function test_default_year(): void
    {
        foreach (['2027-01-01 00:00' => 2026, '2027-01-31 23:59' => 2026, '2027-02-01 00:00' => 2027, '2027-07-10 12:00' => 2027, '2027-12-31 23:59' => 2027] as $now => $year) {
            $this->at($now);
            $this->assertSame($year, FiscalQuarter::defaultYear(), $now);
            $this->assertEquals($year, $this->page()->get('data.year'), $now);
        }
    }

    public function test_future_quarters_are_disabled(): void
    {
        $this->at('2026-05-10 12:00'); // 2T en curso
        $page = $this->page();

        $page->assertActionEnabled($this->button(1))->assertActionEnabled($this->button(2))
            ->assertActionDisabled($this->button(3))->assertActionDisabled($this->button(4));

        // Todos los del año anterior han terminado.
        $page->set('data.year', 2025);
        foreach ([1, 2, 3, 4] as $number) {
            $page->assertActionEnabled($this->button($number));
        }

        // El 3T se abre a las 00:00 del 1 de julio.
        $this->at('2026-06-30 23:59:59');
        $this->assertTrue((new FiscalQuarter(2026, 3))->isFuture());
        $this->at('2026-07-01 00:00:00');
        $this->assertFalse((new FiscalQuarter(2026, 3))->isFuture());
    }

    public function test_current_quarter_exports_until_today_with_a_warning(): void
    {
        $this->at('2026-12-03 12:00');
        $page = $this->page()->assertDontSee('Trimestre sin terminar');

        $this->press($page, 4)->assertSee('Trimestre sin terminar: datos hasta hoy');
        $this->assertRange($page, '2026-10-01', '2026-12-03');
        $page->call('export')->assertFileDownloaded('exportacion-fiscal-2026-10-01_2026-12-03.zip');

        $this->press($page, 3)->assertDontSee('Trimestre sin terminar');
    }

    public function test_manual_range_still_works_and_names_the_file_with_its_dates(): void
    {
        $this->at('2026-12-03 12:00');

        $this->page()->set('data.from', '2026-08-15')->set('data.to', '2026-09-30')
            ->call('export')->assertHasNoErrors()->assertFileDownloaded('exportacion-fiscal-2026-08-15_2026-09-30.zip');
        $this->page()->set('data.from', '2026-09-30')->set('data.to', '2026-08-15')
            ->call('export')->assertHasErrors(['data.to']);
    }

    public function test_the_last_night_is_included_and_matches_the_manual_range(): void
    {
        $this->at('2026-09-30 20:00:00');
        $this->openCash();
        $before = $this->ticketAt('2026-09-30 23:59:59');
        $first = $this->ticketAt('2026-10-01 00:00:00');
        $last = $this->ticketAt('2026-12-31 23:59:59');
        $after = $this->ticketAt('2027-01-01 00:00:00');
        $this->at('2027-01-10 10:00');

        $page = $this->press($this->page(), 4);
        $export = fn (string $from, string $to) => $this->unzip(app(FiscalExportService::class)->export(Carbon::parse($from), Carbon::parse($to)));
        $quarter = $export($page->get('data.from'), $page->get('data.to'));
        $manual = $export('2026-10-01', '2026-12-31');

        $this->assertSame([$first, $last], $this->numbers($quarter));
        // Todo igual salvo los PDF, que llevan dentro la hora a la que se crean.
        $data = fn (array $files) => array_filter($files, fn (string $name) => ! str_ends_with($name, '.pdf'), ARRAY_FILTER_USE_KEY);
        $this->assertSame($data($manual), $data($quarter));
        $this->assertSame(array_keys($manual), array_keys($quarter));

        $this->assertSame([$before], $this->numbers($export('2026-07-01', '2026-09-30')));
        $this->assertSame([$after], $this->numbers($export('2027-01-01', '2027-03-31')));
    }
}
