<?php

namespace App\Services\License;

use App\Models\LicenseState;
use App\Models\User;
use App\Support\EquipmentId;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Estado de la licencia de este equipo, calculado con la licencia guardada y la HORA EFECTIVA
 * (la más alta entre la del equipo, la última que vio y la última del servidor: atrasar el reloj
 * no da días). Fase L3: se calcula y se avisa, pero nunca se bloquea (docs/licencias.md §4.2).
 */
final class LicenseStatus
{
    /**
     * @return array{enabled: bool, state: string, license: ?SignedLicense, error: ?string, now: CarbonImmutable,
     *   would_block: bool, blocks: bool, provisional_until: ?CarbonImmutable, record: ?LicenseState, equipment: string}
     */
    public static function summary(): array
    {
        $base = ['enabled' => false, 'state' => 'desactivado', 'license' => null, 'error' => null, 'now' => CarbonImmutable::now(),
            'would_block' => false, 'blocks' => false, 'provisional_until' => null, 'record' => null, 'equipment' => EquipmentId::get()];
        if (config('licencia.mode') === 'no') {
            return $base;
        }
        $record = LicenseState::query()->first();
        $now = self::effectiveNow($record);
        $base = array_merge($base, ['enabled' => true, 'record' => $record, 'now' => $now]);

        if ($record?->license === null) {
            $since = CarbonImmutable::parse($record?->provisional_since ?? $now);
            $until = $since->addDays((int) config('licencia.provisional_days'));
            $expired = $now->greaterThanOrEqualTo($until);

            return array_merge($base, ['state' => $expired ? 'provisional_vencida' : 'sin_activar', 'provisional_until' => $until, 'would_block' => $expired]);
        }
        try {
            $license = SignedLicense::verify($record->license, LicenseKeys::all(), $base['equipment']);
        } catch (InvalidLicense $e) {
            return array_merge($base, ['state' => 'no_valida', 'error' => $e->getMessage()]);
        }
        $state = match (true) {
            $license->state() === 'bloqueada' => 'bloqueada',
            $now->greaterThanOrEqualTo($license->expiresAt()) => 'caducada',
            $license->state() === 'aviso_impago' => 'aviso_impago',
            $now->greaterThanOrEqualTo($license->warnFrom()) => 'sin_conexion',
            default => 'activa',
        };

        return array_merge($base, ['state' => $state, 'license' => $license, 'would_block' => in_array($state, ['bloqueada', 'caducada'], true)]);
    }

    public static function effectiveNow(?LicenseState $record): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        foreach ([$record?->last_local_seen, $record?->last_server_time] as $mark) {
            if ($mark !== null && $mark->greaterThan($now)) {
                $now = CarbonImmutable::parse($mark);
            }
        }

        return $now;
    }

    /**
     * Avisos para /admin (audience admin) o para la caja (pos). En modo observar, en la caja solo los
     * ven los encargados y administradores: nada cambia para los camareros mientras no se bloquee.
     *
     * @return list<array{level: string, text: string}>
     */
    public static function notices(string $audience = 'admin', ?User $user = null): array
    {
        $s = self::summary();
        if (! $s['enabled'] || ($audience === 'pos' && ! $user?->role->canAccessBackoffice())) {
            return [];
        }
        $license = $s['license'];
        $notices = [];
        $observe = $s['would_block'] ? ' Ahora no se bloquea nada: este equipo está en modo observar.' : '';
        switch ($s['state']) {
            case 'sin_activar':
                $notices[] = ['level' => 'warning', 'text' => 'Licencia: este equipo aún no está activado. Quedan '
                    .max(1, (int) ceil($s['now']->diffInHours($s['provisional_until']) / 24)).' días provisionales (hasta el '.self::date($s['provisional_until']).').'
                    .($audience === 'admin' ? ' Actívalo en /admin → Licencia con el código de iCOREBYTE.' : '')];
                break;
            case 'provisional_vencida':
                $notices[] = ['level' => 'danger', 'text' => 'Licencia: este equipo no se ha activado y se han acabado los días provisionales.'.$observe];
                break;
            case 'aviso_impago':
                $notices[] = ['level' => 'warning', 'text' => 'Aviso de iCOREBYTE: '.($license->message() ?? 'hay pagos pendientes. Ponte en contacto con iCOREBYTE.')];
                break;
            case 'sin_conexion':
                $notices[] = ['level' => 'warning', 'text' => 'Licencia: sin conexión con iCOREBYTE desde el '.self::date($s['record']->last_success_at ?? $license->issuedAt())
                    .'. Conecta el equipo a internet antes del '.self::date($license->expiresAt()).'.'];
                break;
            case 'caducada':
                $notices[] = ['level' => 'danger', 'text' => 'Licencia caducada el '.self::date($license->expiresAt()).': el equipo lleva demasiado tiempo sin conectar con iCOREBYTE.'.$observe];
                break;
            case 'bloqueada':
                $notices[] = ['level' => 'danger', 'text' => 'Licencia bloqueada por iCOREBYTE'.($license->message() ? ': '.rtrim($license->message(), '.') : '').'.'.$observe];
                break;
            case 'no_valida':
                $notices[] = ['level' => 'danger', 'text' => 'Licencia: la guardada no es válida ('.$s['error'].'). Avisa a iCOREBYTE.'];
                break;
        }
        $record = $s['record'];
        if ($audience === 'admin' && $record !== null) {
            if (in_array($record->last_error_code, ['token_no_valido', 'licencia_de_baja', 'simulada_no_permitida', 'licencia_no_valida'], true)) {
                $notices[] = ['level' => 'danger', 'text' => 'Licencia no reconocida por iCOREBYTE: '.$record->last_error];
            }
            if ($record->clock_back_at !== null && $record->clock_back_at->greaterThan(now()->subDays(7))) {
                $notices[] = ['level' => 'warning', 'text' => 'El reloj del equipo fue hacia atrás el '.self::date($record->clock_back_at).'. Revisa la fecha y la hora.'];
            }
            if ($record->clock_skew_s !== null && abs($record->clock_skew_s) > (int) config('licencia.clock_skew_seconds')) {
                $notices[] = ['level' => 'warning', 'text' => 'La hora del equipo va '.abs($record->clock_skew_s).' s '.($record->clock_skew_s > 0 ? 'adelantada' : 'atrasada')
                    .' respecto a iCOREBYTE: corrígela (VERI*FACTU necesita la hora correcta).'];
            }
        }

        return $notices;
    }

    public static function label(string $state): string
    {
        return match ($state) {
            'desactivado' => 'Sin licencias en este equipo',
            'sin_activar' => 'Sin activar (provisional)',
            'provisional_vencida' => 'Sin activar (provisional vencido)',
            'activa' => 'Activa',
            'aviso_impago' => 'Aviso de impago',
            'sin_conexion' => 'Sin conexión (aviso)',
            'caducada' => 'Caducada',
            'bloqueada' => 'Bloqueada',
            default => 'No válida',
        };
    }

    public static function date(CarbonInterface $t): string
    {
        return $t->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i');
    }
}
