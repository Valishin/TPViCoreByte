<?php

namespace Tests\Feature\Pos;

use App\Enums\PrintJobStatus;
use App\Jobs\ProcessPrintJob;
use App\Models\PrintJob;
use App\Services\Printing\PrinterManager;
use Illuminate\Support\Facades\DB;

/**
 * Al actualizar, tpv-update para el worker de impresión antes del volcado. Un ticket que
 * queda en la cola (database) se imprime al volver, una sola vez: ni se pierde ni se duplica.
 */
class PrintDuringUpdateTest extends PosTestCase
{
    public function test_job_queued_while_printing_is_stopped_prints_once_when_it_comes_back(): void
    {
        config(['queue.default' => 'database']);
        $printed = 0;
        $manager = $this->mock(PrinterManager::class);
        $manager->shouldReceive('forPrinter')->andReturnSelf();
        $manager->shouldReceive('print')->andReturnUsing(function () use (&$printed) {
            $printed++;

            return [];
        });
        $work = fn () => $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'printing', '--stop-when-empty' => true, '--memory' => 2048])->assertSuccessful();

        // Worker parado: se envía la comanda y el trabajo espera en la cola (y entra en el volcado).
        $order = $this->openTable();
        $this->addLine($order['id'], ['product_id' => $this->product('Bravas', 550)->id]);
        $this->asWaiter()->postJson("/api/orders/{$order['id']}/send")->assertOk();
        $job = PrintJob::query()->where('printer_id', $this->kitchen->id)->sole();
        $this->assertSame(PrintJobStatus::Pending, $job->status);
        $this->assertSame(0, $printed);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'printing')->count());

        // Vuelve la app: el worker lo imprime.
        $work();
        $this->assertSame(1, $printed);
        $this->assertSame(PrintJobStatus::Printed, $job->fresh()->status);
        $this->assertSame(0, DB::table('jobs')->count());

        // Aunque el mismo trabajo vuelva a la cola (worker cortado a medias y reintento), no se reimprime.
        ProcessPrintJob::dispatch($job->id)->onConnection('database')->onQueue('printing');
        $work();
        $this->assertSame(1, $printed);
    }
}
