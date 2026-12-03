<?php

namespace App\Services\Verifactu;

use App\Models\AuditLog;
use App\Models\FiscalRecordState;
use App\Models\Setting;
use App\Models\User;
use App\Support\FiscalSetup;
use App\Support\InstallMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Fecha de activación de VERI*FACTU: la única que cuenta es la que configura el
 * productor (tpv:verifactu:fecha). Por defecto, ninguna. Se puede cambiar o
 * quitar hasta que llega; una vez activo, no. Cada cambio queda en auditoría.
 */
final class ActivationDate
{
    public const AUDIT = 'verifactu.fecha';

    /** @param  string|null  $date  AAAA-MM-DD (hoy = se activa ahora); null = quitarla */
    public static function set(?string $date, ?User $by = null): Setting
    {
        return DB::transaction(function () use ($date, $by) {
            $settings = Setting::query()->lockForUpdate()->firstOrFail();
            if (InstallMode::isDemo()) {
                throw new LogicException('Instalación de demostración: VERI*FACTU no se puede activar.');
            }
            if (Verifactu::active($settings)) {
                throw new LogicException('VERI*FACTU ya está activo desde el '.self::format($settings->verifactu_started_at).': la fecha no se puede cambiar ni quitar.');
            }
            $start = $date === null ? null : self::parse($date);
            if ($start) {
                if ($missing = FiscalSetup::missing($settings)) {
                    throw new LogicException('Faltan datos fiscales del local ('.implode(', ', $missing).'): complétalos en /admin → Puesta en marcha.');
                }
                // Registros del otro entorno (p. ej. de pruebas en un equipo que pasa a real): no se mezclan en la cadena.
                if (FiscalRecordState::query()->where('environment', '!=', Verifactu::environment())->exists()) {
                    throw new LogicException('Este equipo tiene registros de otro entorno de la AEAT: no se puede activar sin revisarlo antes.');
                }
            }
            $old = $settings->verifactu_enabled ? $settings->verifactu_started_at : null;
            $settings->update([
                'verifactu_enabled' => $start !== null,
                'verifactu_started_at' => $start,
                'verifactu_environment' => Verifactu::environment(),
                'verifactu_end_date' => null,
            ]);
            AuditLog::record(self::AUDIT, $by, $settings, ['fecha' => self::format($old)], ['fecha' => self::format($start)]);

            return $settings;
        });
    }

    private static function parse(string $date): Carbon
    {
        $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if (! $valid) {
            throw new LogicException("Fecha no válida: «{$date}». Usa AAAA-MM-DD.");
        }
        $start = Carbon::parse($date, 'Europe/Madrid')->startOfDay();
        $today = now('Europe/Madrid')->startOfDay();
        if ($start->lessThan($today)) {
            throw new LogicException("La fecha {$date} ya ha pasado.");
        }

        return $start->equalTo($today) ? now() : $start;
    }

    private static function format(?\DateTimeInterface $at): ?string
    {
        return $at ? Carbon::instance($at)->timezone('Europe/Madrid')->format('d/m/Y H:i') : null;
    }
}
