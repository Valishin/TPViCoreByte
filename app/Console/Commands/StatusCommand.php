<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\Updates\UpdateStatus;
use App\Support\BackupStatus;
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
}
