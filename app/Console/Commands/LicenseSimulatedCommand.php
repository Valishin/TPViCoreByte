<?php

namespace App\Console\Commands;

use App\Services\License\LicenseKeys;
use App\Services\License\SignedLicense;
use App\Services\License\SimulatedLicenseServer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Maneja el servidor de licencias simulado (TPV_LICENCIA_URL=simulada), como se haría desde el panel
 * de icorebyte.com. Solo en demo, pruebas y desarrollo.
 */
#[Signature('tpv:licencia:simulada
    {accion=ver : ver · estado · modo · plazos · caido · modulos · reiniciar}
    {valor? : activa|aviso_impago|bloqueada · observar|aplicar · si|no · peso,otro|ninguno}
    {--mensaje= : Mensaje del aviso o del bloqueo}
    {--aviso= : Días sin conexión hasta el aviso}
    {--caducidad= : Días sin conexión hasta caducar}
    {--horas= : Horas entre renovaciones}')]
#[Description('Servidor de licencias simulado: cambia el estado, el modo, los plazos o lo «cae»')]
class LicenseSimulatedCommand extends Command
{
    public function handle(): int
    {
        if (! LicenseKeys::simulatedAllowed()) {
            $this->error('El servidor simulado no se puede usar en una instalación de cliente.');

            return self::FAILURE;
        }
        $value = $this->argument('valor');
        switch ($this->argument('accion')) {
            case 'estado':
                if (! in_array($value, SignedLicense::STATES, true)) {
                    return $this->wrong('estado: activa, aviso_impago o bloqueada');
                }
                SimulatedLicenseServer::update(['estado' => $value, 'mensaje' => $this->option('mensaje')]);
                break;
            case 'modo':
                if (! in_array($value, ['observar', 'aplicar'], true)) {
                    return $this->wrong('modo: observar o aplicar');
                }
                SimulatedLicenseServer::update(['modo' => $value]);
                break;
            case 'plazos':
                SimulatedLicenseServer::update(array_filter([
                    'dias_aviso' => $this->option('aviso') !== null ? max(0, (int) $this->option('aviso')) : null,
                    'dias_caducidad' => $this->option('caducidad') !== null ? max(0, (int) $this->option('caducidad')) : null,
                    'horas_renovacion' => $this->option('horas') !== null ? max(1, (int) $this->option('horas')) : null,
                ], fn ($v) => $v !== null));
                break;
            case 'caido':
                if (! in_array($value, ['si', 'no'], true)) {
                    return $this->wrong('caido: si o no');
                }
                SimulatedLicenseServer::update(['caido' => $value === 'si']);
                break;
            case 'modulos':
                SimulatedLicenseServer::update(['modulos' => $value === null ? null : ($value === 'ninguno' ? [] : array_values(array_filter(explode(',', $value))))]);
                break;
            case 'reiniciar':
                SimulatedLicenseServer::reset();
                $this->info('Servidor simulado reiniciado (clave nueva: activa el equipo otra vez).');

                return self::SUCCESS;
            case 'ver':
                break;
            default:
                return $this->wrong('acción: ver, estado, modo, plazos, caido, modulos o reiniciar');
        }
        $state = SimulatedLicenseServer::state();
        $this->table(['Campo', 'Valor'], collect(['estado', 'mensaje', 'modo', 'dias_aviso', 'dias_caducidad', 'horas_renovacion', 'caido', 'modulos', 'equipo', 'serie', 'ultima_conexion'])
            ->map(fn ($k) => [$k, is_bool($state[$k]) ? ($state[$k] ? 'sí' : 'no') : (is_array($state[$k]) ? implode(',', $state[$k]) : (string) ($state[$k] ?? '—'))])->all());
        if (config('licencia.url') !== 'simulada') {
            $this->warn('Este equipo no usa el simulado: pon TPV_LICENCIA_URL=simulada (y TPV_LICENCIA=observar).');
        }
        if ($state['equipo'] === null) {
            $this->line('Para activar el equipo vale cualquier código bien formado, por ejemplo: php artisan tpv:licencia:activar '.SimulatedLicenseServer::sampleCode());
        }
        $this->line('El equipo lo verá en su próxima renovación, o ya con: php artisan tpv:licencia:renovar --ahora');

        return self::SUCCESS;
    }

    private function wrong(string $help): int
    {
        $this->error("Valor no válido. {$help}.");

        return self::INVALID;
    }
}
