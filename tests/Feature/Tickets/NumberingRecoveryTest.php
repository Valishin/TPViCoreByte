<?php

namespace Tests\Feature\Tickets;

use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketSeries;
use App\Services\Cash\CashSessionService;
use App\Services\Fiscal\FiscalExportService;
use App\Services\Tickets\NumberingRecovery;
use App\Services\Tickets\SeriesStartService;
use App\Services\Verifactu\VerifactuStatus;
use App\Support\NumberingMarks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Pos\InvoiceTestCase;
use ZipArchive;

/** Restaurar una copia antigua no repite números de ticket, factura ni cierre Z. */
class NumberingRecoveryTest extends InvoiceTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow('2026-12-03 20:00:00');
        $this->dir = sys_get_temp_dir().'/numeracion-'.getmypid();
        File::deleteDirectory($this->dir);
        config(['tpv.install_mode' => 'cliente', 'tpv.numbering_marks' => $this->dir]);
        Setting::current()->update(['tax_id' => 'B12345674', 'legal_name' => 'Pizzeria Bella Napoli SL']);
        $this->series()->update(['code' => 'T']);
        $this->openCash();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sell(): string
    {
        $this->checkout($this->orderWith([[$this->pizza, 1]]), [['method' => 'efectivo', 'amount' => 1000]])->assertCreated();

        return Ticket::query()->latest('id')->value('full_number');
    }

    private function series(): TicketSeries
    {
        return Setting::current()->defaultTicketSeries;
    }

    /** Como una copia antigua: los contadores (y, en la realidad, los documentos) vuelven a $last. */
    private function restoreCopy(int $last): void
    {
        DB::table('ticket_series_counters')->where('ticket_series_id', $this->series()->id)->update(['last_number' => $last]);
    }

    public function test_same_machine_continues_after_the_last_issued_number_by_itself(): void
    {
        foreach (range(1, 3) as $n) {
            $this->assertSame($this->docNumber('T', $n), $this->sell());
        }
        $this->assertSame(3, NumberingMarks::get('T', 2026));

        $this->restoreCopy(1);   // sin ejecutar nada más: protege la propia emisión
        $this->assertSame($this->docNumber('T', 4), $this->sell());
        $this->assertSame($this->docNumber('T', 5), $this->sell());

        $log = AuditLog::query()->where('action', NumberingRecovery::AUDIT)->sole();
        $this->assertSame([1, 3, 'equipo'], [$log->old_values['ultimo'], $log->new_values['ultimo'], $log->new_values['origen']]);
    }

    public function test_command_after_restoring_moves_every_counter_and_explains_it(): void
    {
        $this->sell();
        $this->sell();
        app(CashSessionService::class)->close(CashSession::query()->sole(), $this->waiter, 12000, force: true);
        $this->assertSame(1, NumberingMarks::get('Z', 2026));
        $this->restoreCopy(0);
        DB::table('z_counters')->update(['last_number' => 0]);

        $this->artisan('tpv:numeracion', ['--tras-restaurar' => true])
            ->expectsOutputToContain('la copia no tiene los números del 1 al 2')
            ->expectsOutputToContain('próximo: '.$this->docNumber('T', 3))
            ->expectsOutputToContain('próximo: Z-26-0002')->assertSuccessful();
        $this->artisan('tpv:numeracion', ['--tras-restaurar' => true])->expectsOutputToContain('llega hasta el último número')->assertSuccessful();
        $this->assertNull(Setting::current()->numbering_review_at);
    }

    public function test_another_machine_asks_for_the_last_number_and_rejects_lower_or_wrong_ones(): void
    {
        $this->sell();
        File::deleteDirectory($this->dir);   // equipo nuevo: no sabe nada
        $ask = fn (string $code) => "Último número emitido de la serie {$code} (Intro = el de la copia)";

        $codes = TicketSeries::query()->orderBy('code')->pluck('code');
        $cmd = $this->artisan('tpv:numeracion', ['--tras-restaurar' => true]);
        foreach ($codes as $code) {
            if ($code === 'T') {
                $cmd->expectsQuestion($ask('T'), '0')->expectsQuestion($ask('T'), 'F-26-000009')
                    ->expectsQuestion($ask('T'), 'T-26-000154')->expectsConfirmation('Se saltan 153 números que no están en la copia. ¿Es correcto?', 'yes');
            } else {
                $cmd->expectsQuestion($ask($code), $this->docNumber($code, 0));
            }
        }
        $cmd->expectsQuestion($ask('Z'), '0')->assertSuccessful()->run();

        $this->assertSame($this->docNumber('T', 155), $this->sell());
        $this->assertSame('confirmado', AuditLog::query()->where('action', NumberingRecovery::AUDIT)->sole()->new_values['origen']);
    }

    public function test_another_machine_without_anyone_to_ask_keeps_selling_and_warns_until_confirmed(): void
    {
        $this->sell();
        File::deleteDirectory($this->dir);
        $this->artisan('tpv:numeracion', ['--tras-restaurar' => true, '--no-interaction' => true])->assertSuccessful();

        $texts = fn (string $audience) => implode("\n", array_column(VerifactuStatus::notices(audience: $audience), 'text'));
        $this->assertStringContainsString('falta confirmar el último número', $texts('pos'));
        $this->assertStringContainsString('falta confirmar el último número', $texts('admin'));
        NumberingRecovery::markPending(false);
        $this->assertSame('', $texts('pos'));
    }

    public function test_a_failed_sale_leaves_no_gap_and_no_mark(): void
    {
        $this->sell();
        try {
            DB::transaction(function () {
                $this->sell();
                throw new \RuntimeException('falla al final');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(1, NumberingMarks::get('T', 2026));
        $this->assertSame($this->docNumber('T', 2), $this->sell());
        $this->assertSame(0, AuditLog::query()->where('action', NumberingRecovery::AUDIT)->count());
    }

    public function test_marks_belong_to_the_issuer_and_are_off_in_demo(): void
    {
        $this->sell();
        Setting::current()->update(['tax_id' => 'A58818501']);   // la copia de otro cliente, en el taller
        $this->assertSame(0, NumberingMarks::get('T', 2026));
        Setting::current()->update(['tax_id' => 'B12345674']);
        $this->assertSame(1, NumberingMarks::get('T', 2026));
        config(['tpv.install_mode' => 'demo']);
        $this->assertSame(0, NumberingMarks::get('T', 2026));
    }

    public function test_a_first_number_not_used_yet_can_still_be_corrected_but_not_below_what_was_issued(): void
    {
        $service = app(SeriesStartService::class);
        $service->setFirstNumber($this->series(), 1543, $this->waiter);
        $this->artisan('tpv:numeracion', ['--sincronizar' => true]);   // arranque de la app
        $service->setFirstNumber($this->series(), 1500, $this->waiter);
        $this->assertSame($this->docNumber('T', 1500), $this->sell());

        NumberingMarks::put('F', 2026, 20);   // facturas emitidas y perdidas al restaurar
        $this->expectException(ValidationException::class);
        $service->setFirstNumber(TicketSeries::query()->where('code', 'F')->firstOr(fn () => TicketSeries::factory()->create(['code' => 'F'])), 10, $this->waiter);
    }

    public function test_a_disk_failure_does_not_stop_the_sale(): void
    {
        File::put($this->dir, 'no es una carpeta');
        $this->assertSame($this->docNumber('T', 1), $this->sell());
        File::delete($this->dir);
    }

    public function test_the_first_start_learns_what_was_already_issued(): void
    {
        $this->sell();
        $this->sell();
        File::deleteDirectory($this->dir);
        $this->artisan('tpv:numeracion', ['--sincronizar' => true])->assertSuccessful();
        $this->assertSame(2, NumberingMarks::get('T', 2026));
        $this->restoreCopy(1);
        $this->artisan('tpv:numeracion', ['--sincronizar' => true]);   // arrancar con la copia vieja no lo baja
        $this->assertSame(2, NumberingMarks::get('T', 2026));
    }

    public function test_the_fiscal_export_says_which_numbers_are_missing(): void
    {
        $this->sell();
        NumberingMarks::put('T', 2026, 34);
        $this->sell();
        $path = app(FiscalExportService::class)->export(Carbon::parse('2026-10-01'), Carbon::parse('2026-12-31'));
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertStringContainsString('T-26: del 2 al 34 (copia restaurada el 03/12/2026)', $zip->getFromName('LEEME.txt'));
    }
}
