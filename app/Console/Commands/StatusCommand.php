<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Models\Setting;
use App\Services\Updates\UpdateStatus;
use App\Services\Verifactu\Verifactu;
use App\Support\BackupStatus;
use App\Support\InstallMode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Estado del equipo para tpv-estado (desde el taller): versión, caja, pedidos
 * abiertos, última copia y actualización pendiente o última.
 */
#[Signature('tpv:estado {--json : En JSON (para tpv-estado)}')]
#[Description('Versión, caja, pedidos abiertos, última copia y actualizaciones del equipo')]
class StatusCommand extends Command
{
    public function handle(UpdateStatus $status): int
    {
        $blockers = $status->blockers();
        $backup = BackupRun::query()->where('status', 'ok')->latest('id')->first();
        $close = $status->lastClose();
        $pending = $status->pending();
        $data = [
            'version' => config('app.version'),
            'commit' => config('app.commit'),
            'caja_abierta' => $blockers['cash_open'],
            'pedidos_con_lineas' => count($blockers['with_lines']),
            'pedidos_vacios' => $blockers['empty'],
            'domicilios_sin_liquidar' => $blockers['unsettled'],
            'ultimo_cierre' => $close?->closed_at?->toIso8601String(),
            'ultima_copia' => $backup?->created_at?->toIso8601String(),
            'copia_remota' => $backup?->remote_status,
            // Aviso de copias (fallo, carpeta de otro equipo, poco espacio…) y % libre del disco.
            'aviso_copias' => BackupStatus::warning(),
            'disco_libre_pct' => BackupStatus::freePercent(),
            'verifactu' => self::verifactu(),
            'pendiente' => $pending ? [
                'version' => $pending['version'], 'estado' => $pending['estado'], 'motivo' => $pending['motivo'],
                'depositada' => $pending['depositada']?->toIso8601String(),
            ] : null,
            'ultima_actualizacion' => $status->last(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        foreach ($data as $key => $value) {
            $this->line(str_pad($key, 24).(is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : var_export($value, true)));
        }

        return self::SUCCESS;
    }

    /**
     * Estado de VERI*FACTU (el mismo que en /admin → VERI*FACTU). tpv-estado lee
     * lo mismo de la base de datos en los equipos anteriores a la 1.1.5.
     *
     * @return array<string, mixed>
     */
    private static function verifactu(): array
    {
        $s = Setting::current();

        return [
            'estado' => match (true) {
                InstallMode::isDemo() => 'demo',
                Verifactu::active($s) => 'activo',
                Verifactu::scheduledAt($s) !== null => 'programado',
                default => 'no_activo',
            },
            'fecha' => $s->verifactu_enabled ? $s->verifactu_started_at?->timezone('Europe/Madrid')->toDateString() : null,
            'sociedades' => $s->corporate_tax,
            'entorno' => Verifactu::environment(),
            'certificado_hasta' => $s->verifactu_certificate_valid_to?->timezone('Europe/Madrid')->toDateString(),
        ];
    }
}
