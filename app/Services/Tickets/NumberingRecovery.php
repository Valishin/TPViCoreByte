<?php

namespace App\Services\Tickets;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\TicketSeries;
use App\Models\VerifactuChain;
use App\Support\DocumentNumber;
use App\Support\NumberingMarks;
use App\Support\VerifactuAlarm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Numeración después de restaurar una copia: los contadores de la base de datos
 * vuelven atrás, pero los documentos emitidos después de la copia existen (en
 * papel, en manos del cliente). Los contadores saltan al último emitido; los
 * números que faltan no se reutilizan y quedan en auditoría y en la exportación
 * fiscal.
 *
 *  - Mismo equipo: el último número está en NumberingMarks y se salta solo.
 *  - Otro equipo: lo tiene que decir quien restaura (tpv:numeracion --tras-restaurar);
 *    sin una respuesta válida, tpv-restore no termina y la app no arranca.
 */
final class NumberingRecovery
{
    public const AUDIT = 'numeracion.tras_restaurar';

    /**
     * Series con su contador de este año (y el de los cierres Z).
     *
     * @return list<array{series: string, year: int, table: string, key: array<string, int>, last: int, digits: int}>
     */
    public static function counters(?int $year = null): array
    {
        $year ??= DocumentNumber::yearOf(now());
        $out = TicketSeries::query()->orderBy('code')->get()->map(fn (TicketSeries $s) => [
            'series' => $s->code, 'year' => $year, 'table' => 'ticket_series_counters', 'key' => ['ticket_series_id' => $s->id, 'year' => $year],
            'last' => $s->lastNumber($year), 'digits' => $s->digits ?? DocumentNumber::DEFAULT_DIGITS,
        ])->all();
        $out[] = ['series' => 'Z', 'year' => $year, 'table' => 'z_counters', 'key' => ['year' => $year],
            'last' => (int) DB::table('z_counters')->where('year', $year)->value('last_number'), 'digits' => 4];

        return $out;
    }

    /** Anota lo emitido hasta ahora (al arrancar la app: primera vez, o un corte justo tras emitir). */
    public static function sync(): void
    {
        self::claim();
        // De los documentos, no de los contadores: un «primer número» puesto y aún sin usar se puede corregir.
        foreach (DB::table('tickets')->join('ticket_series', 'ticket_series.id', '=', 'tickets.ticket_series_id')
            ->groupBy('code', 'year')->get(['code', 'year', DB::raw('max(number) as last')]) as $row) {
            NumberingMarks::put($row->code, (int) $row->year, (int) $row->last);
        }
        foreach (DB::table('cash_sessions')->whereNotNull('z_number')->groupBy('z_year')->get(['z_year', DB::raw('max(z_number) as last')]) as $row) {
            NumberingMarks::put('Z', (int) $row->z_year, (int) $row->last);
        }
    }

    /**
     * Pone al día los contadores que han quedado por detrás de lo emitido en este equipo.
     *
     * @return list<array{series: string, year: int, from: int, to: int}> los que han saltado
     */
    public static function fromMarks(): array
    {
        $jumps = [];
        foreach (NumberingMarks::all() as $mark) {
            foreach (self::counters($mark['year']) as $counter) {
                if ($counter['series'] === $mark['series'] && self::advance($counter, $mark['number'], 'equipo')) {
                    $jumps[] = ['series' => $mark['series'], 'year' => $mark['year'], 'from' => $counter['last'] + 1, 'to' => $mark['number']];
                }
            }
        }

        return $jumps;
    }

    /** Sube un contador hasta $last (nunca lo baja). $source: «equipo» o «confirmado» por quien restaura. */
    public static function advance(array $counter, int $last, string $source): bool
    {
        return DB::transaction(function () use ($counter, $last, $source) {
            $now = now();
            DB::table($counter['table'])->insertOrIgnore($counter['key'] + ['last_number' => 0, 'created_at' => $now, 'updated_at' => $now]);
            $current = (int) DB::table($counter['table'])->where($counter['key'])->lockForUpdate()->value('last_number');
            if ($last <= $current) {
                return false;
            }
            DB::table($counter['table'])->where($counter['key'])->update(['last_number' => $last, 'updated_at' => $now]);
            self::record($counter['series'], $counter['year'], $current, $last, $source);
            DB::afterCommit(fn () => NumberingMarks::put($counter['series'], $counter['year'], $last));

            return true;
        });
    }

    /** Deja constancia de los números que no están en la base de datos. */
    public static function record(string $series, int $year, int $current, int $last, string $source): void
    {
        AuditLog::record(self::AUDIT, null, null,
            ['serie' => $series, 'anio' => $year, 'ultimo' => $current],
            ['serie' => $series, 'anio' => $year, 'ultimo' => $last, 'origen' => $source]);
        Log::warning("Numeración tras restaurar una copia: {$series} {$year} continúa en ".($last + 1).' (faltan del '.($current + 1)." al {$last}).");
        if ($series !== 'Z' && VerifactuChain::query()->whereNotNull('last_record_id')->exists()) {
            VerifactuAlarm::raise('Se ha restaurado una copia antigua y faltan registros que pueden constar en la AEAT: avisa a soporte.', VerifactuAlarm::CHAIN);
        }
    }

    /** ¿La base de datos es de este equipo? Una copia de antes de guardarlo cuenta como de otro. */
    public static function sameMachine(): bool
    {
        $machine = NumberingMarks::machine();

        return $machine === null || Setting::current()->numbering_machine === $machine;   // null: demo, no se comprueba
    }

    /** Anota qué equipo emite con esta base de datos, si aún no consta (al arrancar y antes de cada copia). */
    public static function claim(): void
    {
        if ($machine = NumberingMarks::machine()) {
            DB::table('settings')->whereNull('numbering_machine')->update(['numbering_machine' => $machine]);
        }
    }

    /**
     * Quien restaura en otro equipo ha dicho el último número de cada serie: desde ahora emite este.
     *
     * @param  array<string, int>  $answers  serie => último número
     */
    public static function confirm(array $counters, array $answers): void
    {
        DB::transaction(function () use ($counters, $answers) {
            foreach ($counters as $counter) {
                self::advance($counter, $answers[$counter['series']], 'confirmado');
            }
            AuditLog::record('numeracion.otro_equipo', null, null, array_column($counters, 'last', 'series'), $answers);
            DB::table('settings')->update(['numbering_machine' => NumberingMarks::machine()]);
        });
        self::sync();
    }
}
