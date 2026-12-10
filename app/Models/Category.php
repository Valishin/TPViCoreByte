<?php

namespace App\Models;

use App\Support\QuickNotes;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Unguarded]
class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'quick_notes' => 'array'];
    }

    protected static function booted(): void
    {
        // Sin devolver nada: un listener «saving» que devuelve un valor corta los siguientes.
        static::saving(function (Category $category): void {
            $category->quick_notes = QuickNotes::normalize($category->quick_notes);
        });
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('sort_order');
    }

    /** Grupos de modificadores que heredan todos los productos de la categoría (salvo los de tipo menú). */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'category_modifier_group')->withPivot('sort_order')
            ->orderByPivot('sort_order')->orderBy('category_modifier_group.id');
    }

    /** Las mismas asignaciones como filas, para ordenarlas en /admin. */
    public function modifierGroupLinks(): HasMany
    {
        return $this->hasMany(CategoryModifierGroup::class)->orderBy('sort_order');
    }
}
