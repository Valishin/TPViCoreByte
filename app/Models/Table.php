<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\TableShape;
use App\Enums\TableStatus;
use App\Support\FloorGeometry;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/**
 * Mesa de una sala.
 *
 * IMPORTANTE: `status` solo lo cambian los servicios de pedidos
 * (App\Services\Orders\OrderService). No lo modifiques desde controladores,
 * Filament ni la SPA: así el estado de la mesa siempre es coherente con sus
 * pedidos abiertos.
 *
 * `is_active` (interruptor "Activa" del backoffice) es lo que pone una mesa
 * fuera de servicio: no se pueden abrir pedidos en ella. No se puede
 * desactivar una mesa con un pedido abierto.
 */
#[Unguarded]
class Table extends Model
{
    use HasFactory;

    public const OPEN_ORDER_MESSAGE = 'La mesa :name tiene un pedido abierto. Ciérralo o cóbralo antes de desactivarla.';

    protected static function booted(): void
    {
        // Mesa nueva sin sitio en el plano (p. ej. creada en el formulario de /admin):
        // tamaño según forma y plazas, y al primer hueco libre del lienzo de su sala.
        static::creating(function (Table $table): void {
            $shape = $table->shape instanceof TableShape ? $table->shape : (TableShape::tryFrom((string) $table->shape) ?? TableShape::Square);
            if (! $table->width || ! $table->height) {
                [$table->width, $table->height] = FloorGeometry::sizeFor($shape, (int) ($table->seats ?: 4));
            }
            if ($table->room_id && ($table->pos_x === null || $table->pos_y === null)) {
                [$table->pos_x, $table->pos_y] = FloorGeometry::freeSpot(Room::findOrFail($table->room_id), (int) $table->width, (int) $table->height);
            }
        });
        static::saving(function (Table $table) {
            // Número único en todo el local («t1» y «T1 » son el mismo); las retiradas no cuentan.
            $table->name = FloorGeometry::cleanName((string) $table->name);
            if ($table->retired_at === null && ($table->isDirty('name') || $table->isDirty('retired_at'))
                && FloorGeometry::nameTaken($table->name, $table->id)) {
                throw ValidationException::withMessages(['name' => "Ya hay otra mesa con el número «{$table->name}»."]);
            }
            if ($table->exists && $table->isDirty('is_active') && ! $table->is_active && $table->isInUse()) {
                throw ValidationException::withMessages([
                    'is_active' => str_replace(':name', $table->name, self::OPEN_ORDER_MESSAGE),
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => TableStatus::class,
            'shape' => TableShape::class,
            'is_active' => 'boolean',
            'rotation' => 'integer',
            'retired_at' => 'datetime',
            'legacy_grid' => 'array',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function openOrders(): HasMany
    {
        return $this->orders()->where('status', OrderStatus::Open);
    }

    /** Fila activa de esta mesa unida al pedido de otra (no principal). */
    public function groupLink(): HasOne
    {
        return $this->hasOne(OrderTable::class)->whereNull('left_at')->where('is_main', false);
    }

    /** ¿Tiene historial (pedidos o tickets)? Entonces no se borra: se retira. */
    public function hasHistory(): bool
    {
        return $this->orders()->exists() || OrderTable::query()->where('table_id', $this->id)->exists();
    }

    /** ¿Tiene algún pedido abierto, propio o de un grupo al que está unida? */
    public function isInUse(): bool
    {
        return $this->openOrders()->exists() || $this->groupLink()->exists();
    }
}
