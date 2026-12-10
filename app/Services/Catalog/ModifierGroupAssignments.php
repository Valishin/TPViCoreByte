<?php

namespace App\Services\Catalog;

use App\Enums\ProductType;
use App\Models\Category;
use App\Models\CategoryModifierGroup;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductModifierGroup;
use App\Services\Pos\CatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dónde se aplica un grupo de modificadores y «Aplicar a categorías…» (ficha del grupo en /admin).
 * La regla de qué grupos tiene un producto está en Product::effectiveModifierGroups().
 */
class ModifierGroupAssignments
{
    /**
     * Asignaciones directas que ya cubre la categoría: producto (no menú) de una de esas categorías,
     * con el grupo asignado directamente y sin excluirlo de la categoría.
     *
     * @param  list<int>  $categoryIds
     */
    public function coveredDirectAssignments(ModifierGroup $group, array $categoryIds): Builder
    {
        return ProductModifierGroup::query()
            ->where('modifier_group_id', $group->id)
            ->whereHas('product', fn (Builder $q) => $q->whereIn('category_id', $categoryIds ?: [0])
                ->where('type', '!=', ProductType::Menu->value)
                ->whereDoesntHave('excludedModifierGroups', fn (Builder $e) => $e->whereKey($group->id)));
    }

    /**
     * Añade el grupo al final de cada categoría que no lo tenga; si se pide, quita las asignaciones
     * directas que esas categorías ya cubren.
     *
     * @param  list<int>  $categoryIds
     * @return array{added: int, removed: int}
     */
    public function applyToCategories(ModifierGroup $group, array $categoryIds, bool $removeCovered = false): array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));

        $result = DB::transaction(function () use ($group, $categoryIds, $removeCovered) {
            $added = 0;
            foreach (Category::query()->whereKey($categoryIds)->get() as $category) {
                if ($category->modifierGroupLinks()->where('modifier_group_id', $group->id)->exists()) {
                    continue;
                }
                $category->modifierGroupLinks()->create([
                    'modifier_group_id' => $group->id,
                    'sort_order' => (int) $category->modifierGroupLinks()->max('sort_order') + 1,
                ]);
                $added++;
            }
            $removed = $removeCovered ? $this->coveredDirectAssignments($group, $categoryIds)->delete() : 0;

            return ['added' => $added, 'removed' => $removed];
        });
        CatalogService::touched();

        return $result;
    }

    /**
     * Para la ficha del grupo: categorías y productos donde se aplica.
     *
     * @return array{categories: list<string>, direct: list<string>, inherited: list<string>, excluded: list<string>}
     */
    public function usage(ModifierGroup $group): array
    {
        $categoryIds = CategoryModifierGroup::query()->where('modifier_group_id', $group->id)->pluck('category_id');
        $name = fn (Product $p) => $p->name.($p->category ? ' ('.$p->category->name.')' : '');
        $excludedIds = $group->excludedFromProducts()->pluck('products.id');

        return [
            'categories' => Category::query()->whereKey($categoryIds)->orderBy('sort_order')->orderBy('name')->pluck('name')->all(),
            'direct' => $group->products()->with('category')->orderBy('name')->get()->map($name)->all(),
            'inherited' => Product::query()->with('category')->whereIn('category_id', $categoryIds)->where('type', '!=', ProductType::Menu->value)
                ->whereNotIn('id', $excludedIds)->whereNotIn('id', $group->products()->pluck('products.id'))
                ->orderBy('name')->get()->map($name)->all(),
            'excluded' => Product::query()->with('category')->whereKey($excludedIds)->whereIn('category_id', $categoryIds)
                ->orderBy('name')->get()->map($name)->all(),
        ];
    }
}
