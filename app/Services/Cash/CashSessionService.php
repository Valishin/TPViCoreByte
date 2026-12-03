<?php

namespace App\Services\Cash;

use App\Enums\CashSessionStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Exceptions\OpenOrdersException;
use App\Jobs\RunBackup;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\TicketNumberService;
use App\Support\DocumentNumber;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Apertura y cierre de caja (una por local). El número de Z es correlativo
 * (contador en settings con bloqueo) y el informe Z se congela al cerrar.
 */
class CashSessionService
{
    /** Cifras del número de cierre Z (Z-26-0001). */
    public const Z_DIGITS = 4;

    public function __construct(private CashReportService $reports) {}

    /** @param  array<string, int>|null  $breakdown  céntimos de la moneda/billete => unidades */
    public function open(User $by, int $openingFloat, ?array $breakdown = null): CashSession
    {
        if ($openingFloat < 0) {
            throw new InvalidArgumentException('El fondo inicial no puede ser negativo.');
        }
        if ($breakdown !== null && self::breakdownTotal($breakdown) !== $openingFloat) {
            throw new InvalidArgumentException('El desglose no suma el fondo inicial.');
        }

        return DB::transaction(function () use ($by, $openingFloat, $breakdown) {
            if (CashSession::query()->where('status', CashSessionStatus::Open)->lockForUpdate()->exists()) {
                throw new LogicException('Ya hay una caja abierta.');
            }

            return CashSession::create([
                'status' => CashSessionStatus::Open,
                'opened_by' => $by->id,
                'opened_at' => now(),
                'opening_float' => $openingFloat,
                'opening_breakdown' => $breakdown,
            ]);
        });
    }

    /**
     * Cierre Z. Con pedidos abiertos exige $force (confirmación explícita).
     *
     * @throws OpenOrdersException
     */
    public function close(CashSession $session, User $by, int $countedCash, ?string $notes = null, ?array $breakdown = null, bool $force = false): CashSession
    {
        if ($breakdown !== null && self::breakdownTotal($breakdown) !== $countedCash) {
            throw new InvalidArgumentException('El desglose no suma el efectivo contado.');
        }

        $this->assertNoOpenOrders($force);

        return DB::transaction(function () use ($session, $by, $countedCash, $notes, $breakdown) {
            $session = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->status !== CashSessionStatus::Open) {
                throw new LogicException('La caja ya está cerrada.');
            }

            // Z-26-0001: correlativo por año natural del cierre (hora de Madrid), contador bloqueado.
            $closedAt = now();
            $year = DocumentNumber::yearOf($closedAt);
            $z = DocumentNumber::make('Z', $year, TicketNumberService::increment('z_counters', ['year' => $year], 'Z'), self::Z_DIGITS);
            $session->forceFill(['z_number' => $z->number, 'z_year' => $z->year, 'z_full_number' => $z->full]);

            $report = $this->reports->build($session, $countedCash, $notes);

            $session->update([
                'status' => CashSessionStatus::Closed,
                'z_number' => $z->number,
                'z_year' => $z->year,
                'z_full_number' => $z->full,
                'closed_by' => $by->id,
                'closed_at' => $closedAt,
                'expected_cash' => $report['cash']['expected'],
                'counted_cash' => $countedCash,
                'difference' => $report['cash']['difference'],
                'counted_breakdown' => $breakdown,
                'notes' => $notes,
                'z_report' => $report + ['closed_by' => $by->name],
            ]);

            // Copia de seguridad justo después del Z (muchos locales apagan el equipo por la noche).
            RunBackup::dispatch('cierre_z')->onQueue('default')->afterCommit();

            return $session;
        });
    }

    /**
     * Con pedidos abiertos, el cierre necesita confirmación ($force). Se llama
     * también ANTES de pedir la autorización, para no gastar el PIN del
     * encargado en un intento que va a pedir confirmación.
     *
     * @throws OpenOrdersException
     */
    public function assertNoOpenOrders(bool $force): void
    {
        // Cada pedido con la pantalla de la caja donde se resuelve (cobrar, liberar o cancelar).
        $open = Order::query()->where('status', OrderStatus::Open)->with('table')->oldest('id')->get()
            ->map(fn (Order $o) => [
                'label' => ($o->table ? $o->tableLabel() : ($o->type === OrderType::Bar ? 'Venta rápida' : $o->type->label())).' · '.Format::money($o->total),
                'path' => $o->isTakeawayOrDelivery() ? "/pedidos/{$o->id}" : "/mesas/pedido/{$o->id}",
            ]);
        // Domicilios con ticket aún sin cobrar (en manos del repartidor).
        $pending = Ticket::query()->where('order_type', OrderType::Delivery)->whereIn('type', TicketType::orderDocuments())
            ->where('status', TicketStatus::Issued)->where('payment_status', PaymentStatus::Pending)->with('order.courier')->get()
            ->map(fn (Ticket $t) => [
                'label' => "Domicilio {$t->fullNumber()} sin cobrar".($t->order?->courier ? " ({$t->order->courier->name})" : '').' · '.Format::money($t->total - $t->paidAmount()),
                'path' => '/repartidores',
            ]);

        $all = $open->concat($pending)->values();
        if ($all->isNotEmpty() && ! $force) {
            throw new OpenOrdersException($all->pluck('label')->all(), $all->all());
        }
    }

    /** @param  array<string|int, int>  $breakdown  valor en céntimos => unidades */
    public static function breakdownTotal(array $breakdown): int
    {
        $total = 0;
        foreach ($breakdown as $value => $units) {
            $total += (int) $value * (int) $units;
        }

        return $total;
    }
}
