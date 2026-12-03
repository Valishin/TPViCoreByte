<?php

namespace App\Services\Updates;

use App\Enums\CashSessionStatus;
use App\Enums\OrderStatus;
use App\Events\Pos\EquipmentPowerOff;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\User;
use App\Services\Pos\PosSessions;
use Illuminate\Support\Facades\File;

/**
 * «Apagar TPV» / «Reiniciar TPV» desde la caja del propio equipo. La app deja la orden en
 * la carpeta de órdenes al equipo (la misma de la actualización) y el servicio del equipo
 * (tpv-energia, systemd) la recoge: espera a la cola y la impresión y apaga el equipo, o
 * reinicia solo la aplicación (no el equipo). Nada se pierde: la caja y los pedidos abiertos
 * siguen así. Antes se cierran todas las sesiones de la TPV: se vuelve a entrar con PIN.
 */
class PowerService
{
    public const ACTIONS = ['apagar', 'reiniciar'];

    public function __construct(private UpdateStatus $updates) {}

    /** @return array{cash_open: bool, open_orders: int, update_in_progress: bool, restore_in_progress: bool} */
    public function status(): array
    {
        return [
            'cash_open' => CashSession::query()->where('status', CashSessionStatus::Open)->exists(),
            'open_orders' => Order::query()->where('status', OrderStatus::Open)->count(),
            'update_in_progress' => $this->updates->inProgress(),
            'restore_in_progress' => is_file(rtrim((string) config('tpv.updates.state_dir'), '/').'/restaurando'),
        ];
    }

    /** Por qué no se puede apagar ni reiniciar ahora (null = se puede). */
    public function blockedBy(): ?string
    {
        $status = $this->status();

        return match (true) {
            $status['update_in_progress'] => 'Hay una actualización en marcha; espera a que termine.',
            $status['restore_in_progress'] => 'Hay una restauración de copia en marcha; espera a que termine.',
            default => null,
        };
    }

    public function request(string $action, User $by, User $authorizedBy): void
    {
        if ($reason = $this->blockedBy()) {
            throw new UpdateInProgressException($reason);
        }
        $dir = rtrim((string) config('tpv.updates.requests_dir'), '/');
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/energia.json.tmp", json_encode([
            'accion' => $action, 'por' => $authorizedBy->name, 'at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));

        AuditLog::record($action === 'reiniciar' ? 'tpv.reiniciar' : 'equipo.apagar', $authorizedBy, null, null, [
            'accion' => $action, 'pedido_por' => $by->name, 'caja_abierta' => $this->status()['cash_open'],
        ]);
        PosSessions::invalidateAll();
        // Si el tiempo real no responde, el aviso se pierde, pero se apaga o reinicia igual.
        rescue(fn () => event(new EquipmentPowerOff($action)));
        // Lo último: en cuanto está, el equipo la recoge.
        File::move("{$dir}/energia.json.tmp", "{$dir}/energia.json");
    }
}
