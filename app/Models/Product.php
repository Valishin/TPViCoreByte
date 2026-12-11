<?php

namespace App\Models;

use App\Enums\Allergen;
use App\Enums\OrderType;
use App\Enums\ProductType;
use App\Services\Catalog\ProductImage;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Producto de la carta. Precios en céntimos con IVA incluido; IVA en puntos
 * básicos (1000 = 10 %).
 */
#[Unguarded]
class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'allergens' => AsEnumCollection::of(Allergen::class),
            'price' => 'integer',
            'vat_rate' => 'integer',
            'vat_rate_takeaway' => 'integer',
            'allows_half_and_half' => 'boolean',
            'half_and_half_surcharge' => 'integer',
            'is_active' => 'boolean',
            'is_available' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Foto cambiada o quitada: fuera el archivo anterior. Borrado definitivo: fuera la foto.
        // Al enviarlo a la papelera se conserva (se puede restaurar).
        static::updated(function (Product $product) {
            if ($product->wasChanged('image_path')) {
                app(ProductImage::class)->delete($product->getRawOriginal('image_path'));
            }
        });
        static::forceDeleted(fn (Product $product) => app(ProductImage::class)->delete($product->image_path));
    }

    /** URL de la foto (relativa: vale en la caja y en los móviles por IP). */
    public function imageUrl(): ?string
    {
        return ProductImage::url($this->image_path);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /** Grupos asignados directamente al producto (los «propios»). */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')->withPivot('sort_order')
            ->orderByPivot('sort_order')->orderBy('product_modifier_group.id');
    }

    /** Las mismas asignaciones como filas, para ordenarlas en /admin. */
    public function modifierGroupLinks(): HasMany
    {
        return $this->hasMany(ProductModifierGroup::class)->orderBy('sort_order');
    }

    /** Grupos de la categoría que este producto no quiere («No aplicar en este producto»). */
    public function excludedModifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group_exclusions');
    }

    /** Relaciones que necesita effectiveModifierGroups() (para cargarlas de una vez). */
    public const MODIFIER_RELATIONS = ['modifierGroups', 'excludedModifierGroups', 'category.modifierGroups'];

    /**
     * Grupos de modificadores que tiene el producto en caja: primero los heredados de su categoría
     * (en el orden de la categoría y sin los excluidos) y después los propios que no estén ya.
     * Un grupo que viene de los dos sitios sale una sola vez, en el lugar de la categoría.
     * Los productos de tipo menú no heredan (sus platos heredan de su propia categoría).
     *
     * @return Collection<int, ModifierGroup>
     */
    public function effectiveModifierGroups(): Collection
    {
        $own = $this->modifierGroups;
        $inherited = $this->inheritedModifierGroups();

        return $inherited->concat($own->reject(fn (ModifierGroup $g) => $inherited->contains('id', $g->id)))->values();
    }

    /** @return Collection<int, ModifierGroup> los de la categoría que se aplican (sin los excluidos) */
    public function inheritedModifierGroups(): Collection
    {
        if ($this->type === ProductType::Menu || $this->category === null) {
            return new Collection;
        }
        $excluded = $this->excludedModifierGroups->modelKeys();

        return $this->category->modifierGroups->reject(fn (ModifierGroup $g) => in_array($g->id, $excluded, true))->values();
    }

    /** Grupos de elección (solo productos tipo menú). */
    public function menuGroups(): HasMany
    {
        return $this->hasMany(MenuGroup::class)->orderBy('sort_order');
    }

    /** Tipo de IVA a aplicar según el tipo de pedido. */
    public function vatRateFor(OrderType $orderType): int
    {
        return $orderType->isTakeaway() && $this->vat_rate_takeaway !== null
            ? $this->vat_rate_takeaway
            : $this->vat_rate;
    }

    /** Impresora de destino: la del producto o, si no tiene, la de su categoría. */
    public function resolvePrinterId(): ?int
    {
        return $this->printer_id ?? $this->category?->printer_id;
    }

    /** Precio suelto en una variante (o el del producto si no hay variante). */
    public function priceFor(?ProductVariant $variant): int
    {
        return $variant?->price ?? $this->price;
    }
}
