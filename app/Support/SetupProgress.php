<?php

namespace App\Support;

use App\Enums\PrinterType;
use App\Models\BackupRun;
use App\Models\Printer;
use App\Models\Setting;
use App\Services\Backup\BackupDestination;
use App\Services\Verifactu\EmissionGuard;

/**
 * Pasos de la «Puesta en marcha» y si están completos. Se calcula con los
 * datos guardados (no con marcas), salvo los que solo se confirman (tipos de
 * pedido) o se pueden omitir (Tailscale): settings.setup_steps.
 */
final class SetupProgress
{
    public const STEPS = [
        'empresa' => 'Datos de la empresa',
        'fiscal' => 'Fiscal',
        'pedidos' => 'Tipos de pedido',
        'impresoras' => 'Impresoras',
        'copias' => 'Copias de seguridad',
        'remoto' => 'Acceso remoto (opcional)',
        'verifactu' => 'Certificado y VERI*FACTU',
    ];

    /** @return array<string, array{label: string, complete: bool, skipped: bool}> */
    public static function steps(?Setting $s = null): array
    {
        $s ??= Setting::current();
        $marks = $s->setup_steps ?? [];
        $out = [];
        foreach (self::STEPS as $key => $label) {
            $skipped = ($marks[$key] ?? null) === 'skipped';
            $out[$key] = ['label' => $label, 'complete' => $skipped || self::complete($key, $s, $marks), 'skipped' => $skipped];
        }

        return $out;
    }

    public static function completed(?Setting $s = null): int
    {
        return count(array_filter(self::steps($s), fn ($step) => $step['complete']));
    }

    public static function total(): int
    {
        return count(self::STEPS);
    }

    public static function done(?Setting $s = null): bool
    {
        return self::completed($s) === self::total();
    }

    /** Índice (1…7) del primer paso pendiente, para retomar. */
    public static function firstPending(?Setting $s = null): int
    {
        $i = 1;
        foreach (self::steps($s) as $step) {
            if (! $step['complete']) {
                return $i;
            }
            $i++;
        }

        return 1;
    }

    public static function mark(string $key, string $value = 'done'): void
    {
        $s = Setting::current();
        $s->update(['setup_steps' => [...($s->setup_steps ?? []), $key => $value]]);
    }

    private static function complete(string $key, Setting $s, array $marks): bool
    {
        return match ($key) {
            'empresa' => FiscalSetup::missingCompany($s) === [],
            // El régimen tiene un valor por defecto: hay que confirmarlo (en instalaciones anteriores a la 1.1.5, Sociedades contestado).
            'fiscal' => FiscalSetup::missingFiscal($s) === [] && (($marks['fiscal'] ?? null) === 'done' || $s->corporate_tax !== null),
            'pedidos' => ($marks['pedidos'] ?? null) === 'done' && ! empty($s->enabled_order_types),
            'impresoras' => Printer::query()->where('type', PrinterType::Ticket)->where('is_active', true)->exists(),
            // Destino remoto con alguna copia subida, o disco aparte con alguna copia guardada.
            'copias' => (BackupDestination::configured($s) && BackupRun::query()->where('remote_status', 'subida')->exists())
                || (filled($s->backup_disk_uuid) && BackupRun::query()->where('disk_status', 'copiada')->exists()),
            'remoto' => TailscaleBridge::connected(),
            // Solo queda pendiente si hay fecha de activación (o ya está activo) y falta un certificado válido.
            'verifactu' => InstallMode::isDemo() || ! $s->verifactu_enabled || EmissionGuard::certificateValid($s),
        };
    }
}
