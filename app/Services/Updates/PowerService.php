<?php

namespace App\Services\Updates;

use App\Enums\CashSessionStatus;
use App\Enums\OrderStatus;
use App\Events\Pos\EquipmentPowerOff;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\File;

/**
 * «Apagar TPV» / «Reiniciar TPV» desde la caja del propio equipo. La app deja la orden en
 * la carpeta de órdenes al equipo (la misma de la actualización) y el servicio del equipo
 * (tpv-energia, systemd) la recoge: espera a la cola y la impresión y apaga o
 * reinicia (los contenedores los para y los vuelve a arrancar Docker). Nada se pierde: la caja y los pedidos abiertos siguen así al encender.
 */
class PowerService
{
    public const ACTIONS = ['apagar', 'reiniciar'];

    public function __construct(private UpdateStatus $updates) {}

    /** @return array{cash_open: bool, open_orders: int, update_in_progress: bool} */
    public function status(): array
    {
        return [
            'cash_open' => CashSession::query()->where('status', CashSessionStatus::Open)->exists(),
            'open_orders' => Order::query()->where('status', OrderStatus::Open)->count(),
            'update_in_progress' => $this->updates->inProgress(),
        ];
    }

    public function request(string $action, User $by, User $authorizedBy): void
    {
        if ($this->updates->inProgress()) {
            throw new UpdateInProgressException('Hay una actualización en marcha; espera a que termine.');
        }
        $dir = rtrim((string) config('tpv.updates.requests_dir'), '/');
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/energia.json.tmp", json_encode([
            'accion' => $action, 'por' => $authorizedBy->name, 'at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));
        File::move("{$dir}/energia.json.tmp", "{$dir}/energia.json");

        AuditLog::record($action === 'reiniciar' ? 'equipo.reiniciar' : 'equipo.apagar', $authorizedBy, null, null, [
            'accion' => $action, 'pedido_por' => $by->name, 'caja_abierta' => $this->status()['cash_open'],
        ]);
        event(new EquipmentPowerOff($action));
    }
}
