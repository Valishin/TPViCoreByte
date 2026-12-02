<?php

namespace App\Services\Updates;

use App\Enums\CashSessionStatus;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Actualización pendiente «al cerrar caja» (docs/actualizar-a-mano.md).
 *
 * tpv-desplegar deja en el equipo /opt/tpv/estado/pendiente.json (la app lo ve en
 * solo lectura). Tras un cierre Z posterior a la pendiente, la caja enseña el aviso
 * («Instalar ahora», «Posponer», «Cancelar pedidos vacíos y actualizar») y, a los
 * 60 s sin pedidos abiertos, el vigilante del equipo (tpv-vigilante, systemd) la
 * instala. Aquí está toda la decisión (decide()), para que el script del equipo
 * solo obedezca. Solo el cierre Z la dispara (no hay otros cierres de caja).
 */
class UpdateStatus
{
    public const INSTALL = 'instalar';

    public const POSTPONE = 'pospuesta';

    public const NOTHING = 'nada';

    public const IN_PROGRESS_MESSAGE = 'La actualización ya está en marcha.';

    public function __construct(private OrderService $orders) {}

    private function stateDir(): string
    {
        return rtrim((string) config('tpv.updates.state_dir'), '/');
    }

    private function requestsDir(): string
    {
        return rtrim((string) config('tpv.updates.requests_dir'), '/');
    }

    private function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /** @return array{version: string, estado: string, desde: ?Carbon, depositada: ?Carbon, motivo: string}|null */
    public function pending(): ?array
    {
        $p = $this->readJson($this->stateDir().'/pendiente.json');
        if (! $p || ! preg_match('/^\d+\.\d+\.\d+$/', (string) ($p['version'] ?? ''))) {
            return null;
        }

        return [
            'version' => $p['version'],
            'estado' => (string) ($p['estado'] ?? 'pendiente'),
            'desde' => $this->date($p['desde'] ?? $p['depositada'] ?? null),
            'depositada' => $this->date($p['depositada'] ?? null),
            'motivo' => (string) ($p['motivo'] ?? ''),
        ];
    }

    /** Resultado de la última actualización (ultima.json del equipo). */
    public function last(): ?array
    {
        return $this->readJson($this->stateDir().'/ultima.json');
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse((string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function lastClose(): ?CashSession
    {
        return CashSession::query()->where('status', CashSessionStatus::Closed)->whereNotNull('closed_at')->latest('closed_at')->latest('id')->first();
    }

    /** Pedidos abiertos de sala (mesa y barra) sin ninguna línea viva: se pueden cancelar para actualizar. */
    public function emptyOrders(): Collection
    {
        return Order::query()->where('status', OrderStatus::Open)->whereIn('type', [OrderType::Table, OrderType::Bar])
            ->whereDoesntHave('lines', fn ($q) => $q->whereNull('voided_at'))->with('table')->get();
    }

    /**
     * Qué impide instalar ahora.
     *
     * @return array{cash_open: bool, with_lines: list<string>, empty: int, unsettled: int}
     */
    public function blockers(): array
    {
        $empty = $this->emptyOrders()->pluck('id');
        $withLines = Order::query()->where('status', OrderStatus::Open)->whereNotIn('id', $empty->all() ?: [0])
            ->with('table')->oldest('id')->get()
            ->map(fn (Order $o) => trim(($o->table ? "Mesa {$o->table->name}" : match ($o->type) {
                OrderType::Bar => 'Venta rápida',
                OrderType::Takeaway => 'Para llevar',
                OrderType::Delivery => 'Domicilio',
                default => 'Pedido',
            }).' · '.number_format($o->total / 100, 2, ',', '.').' €'))->values()->all();

        return [
            'cash_open' => CashSession::query()->where('status', CashSessionStatus::Open)->exists(),
            'with_lines' => $withLines,
            'empty' => $empty->count(),
            'unsettled' => Order::query()->where('type', OrderType::Delivery)
                ->whereIn('delivery_status', [DeliveryStatus::OutForDelivery, DeliveryStatus::Delivered])
                ->whereNull('courier_settlement_id')->count(),
        ];
    }

    /** ¿Hay una pendiente que ya toca (cierre Z después de dejarla)? */
    public function due(?array $pending = null, ?CashSession $close = null): bool
    {
        $pending ??= $this->pending();
        $close ??= $this->lastClose();

        return $pending !== null && in_array($pending['estado'], ['pendiente', 'pospuesta'], true)
            && $close !== null && ($pending['desde'] === null || $close->closed_at->greaterThan($pending['desde']));
    }

    /** Lo que ve la caja (aviso tras el cierre Z y franja en las demás pantallas). */
    public function forScreen(?User $user = null): array
    {
        $pending = $this->pending();
        $close = $this->lastClose();
        $due = $this->due($pending, $close);
        $left = $due ? max(0, (int) config('tpv.updates.countdown') - (int) $close->closed_at->diffInSeconds(now())) : null;

        return [
            'pending' => $pending ? [
                'version' => $pending['version'], 'estado' => $pending['estado'], 'motivo' => $pending['motivo'],
                'desde' => $pending['desde']?->toIso8601String(),
            ] : null,
            'due' => $due,
            'seconds_left' => $left,
            'close' => $close ? ['id' => $close->id, 'closed_at' => $close->closed_at->toIso8601String()] : null,
            'blockers' => $pending ? $this->blockers() : null,
            'in_progress' => $pending ? $this->inProgress() : false,
        ];
    }

    /**
     * ¿La actualización ya está pedida («Instalar ahora» sin recoger aún) o en curso
     * (tpv-update trabajando: en-curso.json, o progreso «en_curso» reciente)?
     * Entonces no se acepta nada más del aviso (posponer, cancelar vacíos, otra copia…),
     * venga de la pantalla que venga.
     */
    public function inProgress(): bool
    {
        $dir = $this->stateDir();
        if (is_file("{$dir}/en-curso.json")) {
            return true;
        }
        $progress = $this->readJson("{$dir}/progreso.json");
        if (($progress['estado'] ?? null) === 'en_curso') {
            $at = $this->date($progress['actualizado'] ?? $progress['inicio'] ?? null);
            if ($at && $at->greaterThan(now()->subMinutes(30))) {
                return true;
            }
        }
        $pending = $this->pending();
        $request = $this->readRequest('instalar.json');

        return $pending && $request && ($request['version'] ?? null) === $pending['version'];
    }

    /** Lanza si la actualización ya está pedida o en curso (409 en la API). */
    public function assertNotInProgress(): void
    {
        if ($this->inProgress()) {
            throw new UpdateInProgressException(self::IN_PROGRESS_MESSAGE);
        }
    }

    // --- peticiones de la caja al equipo -------------------------------------------------

    private function writeRequest(string $name, array $data): void
    {
        File::ensureDirectoryExists($this->requestsDir());
        $path = $this->requestsDir().'/'.$name;
        File::put($path.'.tmp', json_encode($data, JSON_UNESCAPED_UNICODE));
        File::move($path.'.tmp', $path);
    }

    private function readRequest(string $name): ?array
    {
        return $this->readJson($this->requestsDir().'/'.$name);
    }

    private function dropRequest(string $name): void
    {
        File::delete($this->requestsDir().'/'.$name);
    }

    /** «Instalar ahora» (y, si se pide, cancela antes los pedidos vacíos). @return int pedidos vacíos cancelados */
    public function requestInstall(User $by, bool $cancelEmpty = false): int
    {
        $pending = $this->pending() ?? throw new \LogicException('No hay ninguna actualización pendiente.');
        $this->assertNotInProgress();   // pulsado dos veces, o ya pedida desde otra pantalla
        $cancelled = $cancelEmpty ? $this->cancelEmptyOrders($by) : 0;
        $this->writeRequest('instalar.json', ['version' => $pending['version'], 'por' => $by->name, 'at' => now()->toIso8601String()]);
        AuditLog::record('actualizacion.instalar_ahora', $by, null, null, ['version' => $pending['version'], 'pedidos_vacios_cancelados' => $cancelled]);

        return $cancelled;
    }

    /** «Posponer hasta el próximo cierre» (encargado o admin, o con su autorización). */
    public function requestPostpone(User $by, User $authorizedBy): void
    {
        $pending = $this->pending() ?? throw new \LogicException('No hay ninguna actualización pendiente.');
        $this->assertNotInProgress();
        $close = $this->lastClose();
        $this->writeRequest('posponer.json', [
            'version' => $pending['version'], 'cierre_id' => $close?->id, 'por' => $authorizedBy->name, 'at' => now()->toIso8601String(),
        ]);
        AuditLog::record('actualizacion.posponer', $authorizedBy, $close, null, ['version' => $pending['version'], 'pedido_por' => $by->name]);
    }

    /** Pedidos sin líneas (también la venta rápida vacía): se cancelan y queda registrado. */
    public function cancelEmptyOrders(User $by): int
    {
        $count = 0;
        foreach ($this->emptyOrders() as $order) {
            $this->orders->releaseOpenedByMistake($order, $by, 'Vacío: cancelado para actualizar');
            AuditLog::record('actualizacion.pedido_vacio_cancelado', $by, $order, null, ['pedido' => $order->id]);
            $count++;
        }

        return $count;
    }

    /**
     * Lo que tiene que hacer el vigilante del equipo ahora (cada minuto).
     *
     * @return array{0: string, 1: string} [instalar|pospuesta|nada, motivo]
     */
    public function decide(): array
    {
        $pending = $this->pending();
        if (! $pending || ! in_array($pending['estado'], ['pendiente', 'pospuesta'], true)) {
            return [self::NOTHING, ''];
        }
        $close = $this->lastClose();
        $zDone = $this->due($pending, $close);

        $install = $this->readRequest('instalar.json');
        $install = $install && ($install['version'] ?? null) === $pending['version']
            && (! $pending['desde'] || $this->date($install['at'] ?? null)?->greaterThan($pending['desde'])) ? $install : null;
        $postpone = $this->readRequest('posponer.json');
        if ($postpone && ($postpone['version'] ?? null) === $pending['version'] && $zDone && ($postpone['cierre_id'] ?? null) === $close?->id) {
            $this->dropRequest('posponer.json');
            $this->dropRequest('instalar.json');

            return [self::POSTPONE, 'pospuesta por '.($postpone['por'] ?? 'el encargado').' hasta el próximo cierre'];
        }

        if (! $zDone && ! $install) {
            return [self::NOTHING, ''];
        }
        $blockers = $this->blockers();
        if ($blockers['cash_open']) {
            return [self::NOTHING, ''];      // se volvió a abrir: al próximo cierre
        }
        if (! $install && $close->closed_at->diffInSeconds(now()) < (int) config('tpv.updates.countdown')) {
            return [self::NOTHING, ''];      // cuenta atrás del aviso
        }
        $reasons = [];
        if ($blockers['with_lines']) {
            $reasons[] = count($blockers['with_lines']).' pedido(s) abierto(s) con productos ('.implode(', ', array_slice($blockers['with_lines'], 0, 3)).')';
        }
        if ($blockers['empty']) {
            $reasons[] = $blockers['empty'].' pedido(s) vacío(s)';
        }
        if ($blockers['unsettled']) {
            $reasons[] = $blockers['unsettled'].' domicilio(s) sin liquidar';
        }
        $this->dropRequest('instalar.json');
        if ($reasons) {
            return [self::POSTPONE, 'hay '.implode(' y ', $reasons).': al próximo cierre'];
        }

        return [self::INSTALL, $install ? 'instalar ahora ('.($install['por'] ?? '').')' : 'cierre Z'];
    }
}
