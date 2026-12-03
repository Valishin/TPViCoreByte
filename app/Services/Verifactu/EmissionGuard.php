<?php

namespace App\Services\Verifactu;

use App\Exceptions\VerifactuRequiredException;
use App\Models\Setting;
use App\Support\FiscalSetup;
use App\Support\InstallMode;

/**
 * Cuándo se pueden emitir tickets y facturas. Solo lo impide que falten los
 * datos fiscales obligatorios (puesta en marcha, pasos 1 y 2); en «demo», nada.
 *
 * VERI*FACTU NUNCA impide emitir: sin certificado, sin conexión o con errores
 * de envío, los registros se generan, quedan en cola y se avisa (VerifactuStatus).
 */
final class EmissionGuard
{
    public static function enforced(): bool
    {
        return ! InstallMode::isDemo();
    }

    public static function assertCanIssue(?Setting $settings = null): void
    {
        if ($reason = self::blocker($settings)) {
            throw new VerifactuRequiredException($reason['message'], $reason['code']);
        }
    }

    /** @return array{code: string, message: string}|null por qué no se puede emitir */
    public static function blocker(?Setting $settings = null): ?array
    {
        if (! self::enforced() || ! ($missing = FiscalSetup::missing($settings ?? Setting::current()))) {
            return null;
        }

        return ['code' => 'fiscal_data_required', 'message' => 'No se pueden emitir tickets ni facturas: faltan los datos fiscales del local ('
            .implode(', ', $missing).'). Avisa al encargado: /admin → Puesta en marcha.'];
    }

    public static function certificateValid(Setting $settings): bool
    {
        return CertificateStore::installed($settings) && (CertificateStore::daysToExpiry($settings) ?? -1) >= 0;
    }
}
