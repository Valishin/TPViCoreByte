<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Trimestre natural (1T enero–marzo … 4T octubre–diciembre) en hora fiscal (Europe/Madrid),
 * sea cual sea la zona horaria de la aplicación.
 */
final readonly class FiscalQuarter
{
    public function __construct(public int $year, public int $quarter)
    {
        if ($quarter < 1 || $quarter > 4) {
            throw new InvalidArgumentException("Trimestre no válido: {$quarter}");
        }
    }

    public static function current(): self
    {
        $today = self::today();

        return new self($today->year, $today->quarter);
    }

    /** En enero, el año anterior (se prepara el 4T); el resto del año, el actual. */
    public static function defaultYear(): int
    {
        $today = self::today();

        return $today->month === 1 ? $today->year - 1 : $today->year;
    }

    /**
     * El trimestre que corresponde a un rango de días, o null si es otro rango.
     * El trimestre en curso también vale hasta hoy (o hasta cualquier día posterior suyo).
     */
    public static function fromRange(CarbonInterface $from, CarbonInterface $to): ?self
    {
        $quarter = new self($from->year, $from->quarter);
        $to = $to->toDateString();

        return $from->toDateString() === $quarter->start()->toDateString()
            && $to >= $quarter->exportEnd()->toDateString()
            && $to <= $quarter->end()->toDateString() ? $quarter : null;
    }

    /** Día 1 a las 00:00:00. */
    public function start(): Carbon
    {
        return Carbon::create($this->year, $this->quarter * 3 - 2, 1, 0, 0, 0, DocumentNumber::timezone());
    }

    /** Último día a las 23:59:59. */
    public function end(): Carbon
    {
        return $this->start()->addMonths(2)->endOfMonth();
    }

    /** Último día que se exporta: el final del trimestre o, si está en curso, hoy. */
    public function exportEnd(): Carbon
    {
        return $this->isCurrent() ? self::today()->endOfDay() : $this->end();
    }

    public function isFuture(): bool
    {
        return $this->start()->isAfter(self::today());
    }

    public function isCurrent(): bool
    {
        return self::today()->betweenIncluded($this->start(), $this->end());
    }

    public function is(?self $other): bool
    {
        return $other !== null && $this->year === $other->year && $this->quarter === $other->quarter;
    }

    /** "2026-4T" (para nombres de archivo). */
    public function slug(): string
    {
        return "{$this->year}-{$this->quarter}T";
    }

    private static function today(): Carbon
    {
        return Carbon::today(DocumentNumber::timezone());
    }
}
