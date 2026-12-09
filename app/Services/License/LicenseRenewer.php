<?php

namespace App\Services\License;

use App\Models\AuditLog;
use App\Models\LicenseState;
use App\Models\User;
use App\Support\EquipmentId;
use App\Support\InstallationFingerprint;
use Carbon\CarbonImmutable;

/**
 * Activa y renueva la licencia de este equipo (docs/licencias-icorebyte.md §5). Lo llama el
 * scheduler cada minuto (tpv:licencia:renovar): guarda la marca de hora y, solo cuando toca,
 * pregunta al servidor. Si el servidor no responde, sigue valiendo la última licencia guardada.
 */
final class LicenseRenewer
{
    public const AUDIT_ACTIVATED = 'licencia.activada';

    public const AUDIT_CLOCK = 'licencia.reloj_atras';

    /** @return string qué ha pasado: desactivado, sin_activar, espera, renovada o el código del error */
    public function tick(bool $force = false): string
    {
        if (config('licencia.mode') === 'no') {
            return 'desactivado';
        }
        $record = LicenseState::current();
        $this->touchClock($record);
        if ($record->token === null) {
            $record->provisional_since ??= now();
            $record->save();

            return 'sin_activar';
        }
        if (! $force && $record->next_attempt_at !== null && now()->lessThan($record->next_attempt_at)) {
            return 'espera';
        }

        return $this->renew($record);
    }

    /**
     * Da de alta este equipo con un código del panel de iCOREBYTE.
     *
     * @throws LicenseServerError|InvalidLicense
     */
    public function activate(string $code, ?User $by = null): SignedLicense
    {
        $record = LicenseState::current();
        $response = LicenseKeys::api()->activate([
            'codigo' => strtoupper(trim($code)), 'equipo_id' => EquipmentId::get(),
            'huella' => InstallationFingerprint::get(), 'version' => (string) config('app.version'),
        ]);
        $license = SignedLicense::verify($response['licencia'], LicenseKeys::all(), EquipmentId::get());
        $record->fill([
            'token' => $response['token'], 'secret' => $response['secreto'], 'serie' => 0, 'activated_at' => now(),
            'provisional_since' => null, 'pending_warnings' => null,
        ]);
        $this->store($record, $license, $response['ahora']);
        AuditLog::record(self::AUDIT_ACTIVATED, $by, null, null, ['equipo' => EquipmentId::get(), 'estado' => $license->state(), 'modo' => $license->mode()]);

        return $license;
    }

    private function renew(LicenseState $record): string
    {
        $record->last_attempt_at = now();
        try {
            $response = LicenseKeys::api()->renew($record->token, [
                'equipo_id' => EquipmentId::get(), 'huella' => InstallationFingerprint::get(), 'version' => (string) config('app.version'),
                'hora_equipo' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'serie' => (int) $record->serie, 'codigos_usados' => [],
                'avisos' => array_values($record->pending_warnings ?? []), 'estado_local' => LicenseStatus::summary()['state'],
            ]);
            $license = SignedLicense::verify($response['licencia'], LicenseKeys::all(), EquipmentId::get());
            if ($license->serie() < (int) $record->serie) {
                throw new InvalidLicense('serie', 'El servidor ha devuelto una licencia más antigua que la guardada.');
            }
            $record->pending_warnings = null;
            $this->store($record, $license, $response['ahora']);

            return 'renovada';
        } catch (LicenseServerError|InvalidLicense $e) {
            $code = $e instanceof LicenseServerError ? $e->errorCode : 'licencia_no_valida';
            $record->failures = (int) $record->failures + 1;
            $record->last_error_code = $code;
            $record->last_error = mb_substr($e->getMessage(), 0, 250);
            $record->next_attempt_at = now()->addMinutes((int) config($record->failures === 1 ? 'licencia.retry_first_minutes' : 'licencia.retry_minutes'));
            $record->save();

            return $code;
        }
    }

    /** Guarda una licencia aceptada; la hora del servidor manda sobre las marcas locales. */
    private function store(LicenseState $record, SignedLicense $license, string $serverNow): void
    {
        $server = CarbonImmutable::parse($serverNow);
        $hours = $license->renewHours();
        $record->fill([
            'license' => $license->text, 'serie' => $license->serie(), 'last_success_at' => now(), 'last_attempt_at' => now(),
            'failures' => 0, 'last_error_code' => null, 'last_error' => null,
            // ±20 % para que no llamen todos los equipos a la vez.
            'next_attempt_at' => now()->addMinutes((int) round($hours * 60 * random_int(80, 120) / 100)),
            'last_server_time' => $server, 'last_local_seen' => $server, 'clock_skew_s' => (int) round(now()->getTimestamp() - $server->getTimestamp()),
        ]);
        $record->save();
    }

    /** Marca de la última hora vista; si el reloj va hacia atrás, se avisa (y se informa al servidor). */
    private function touchClock(LicenseState $record): void
    {
        $now = now();
        $seen = $record->last_local_seen;
        if ($seen !== null && $now->lessThan($seen->copy()->subMinutes((int) config('licencia.clock_back_minutes')))) {
            $record->clock_back_at = $now;
            $record->pending_warnings = array_values(array_unique([...($record->pending_warnings ?? []), 'reloj_atras']));
            AuditLog::record(self::AUDIT_CLOCK, null, null, ['ultima_hora_vista' => $seen->toIso8601String()], ['hora_equipo' => $now->toIso8601String()]);
        }
        if ($seen === null || $now->greaterThan($seen)) {
            $record->last_local_seen = $now;
        }
        $record->save();
    }
}
