<?php

namespace App\Models;

use App\Enums\RoomKind;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

#[Unguarded]
class Room extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Una sala desactivada no sale en el plano: con mesas en uso, sus pedidos quedarían ocultos.
        static::deleting(function (Room $room): void {
            if (! $room->canBeDeleted()) {
                throw ValidationException::withMessages(['name' => 'Solo se puede borrar una sala sin mesas.']);
            }
        });
        static::saving(function (Room $room): void {
            if ($room->exists && $room->isDirty('is_active') && ! $room->is_active) {
                $busy = $room->tables()->get()->filter(fn (Table $t) => $t->isInUse())->pluck('name');
                if ($busy->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'La sala tiene mesas abiertas ('.$busy->implode(', ').'): cóbralas o libéralas antes de desactivarla.',
                    ]);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'kind' => RoomKind::class,
            'fixtures' => 'array',
            'canvas_width' => 'integer',
            'canvas_height' => 'integer',
            'background_opacity' => 'integer',
            'layout_version' => 'integer',
        ];
    }

    /** Mesas de la sala (sin las retiradas, que solo siguen para el historial). */
    public function tables(): HasMany
    {
        return $this->hasMany(Table::class)->whereNull('retired_at')->orderBy('name');
    }

    /** Todas, también las retiradas. */
    public function allTables(): HasMany
    {
        return $this->hasMany(Table::class);
    }

    public function retiredTables(): HasMany
    {
        return $this->hasMany(Table::class)->whereNotNull('retired_at')->orderBy('name');
    }

    /** Solo se borra una sala sin mesas (ni retiradas: guardan historial). */
    public function canBeDeleted(): bool
    {
        return ! $this->allTables()->exists();
    }

    /** URL pública de la imagen de fondo (plano real del local). */
    public function backgroundUrl(): ?string
    {
        return $this->background_path ? Storage::disk('public')->url($this->background_path) : null;
    }
}
