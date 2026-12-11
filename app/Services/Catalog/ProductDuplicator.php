<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Duplica un producto (con una copia de su foto) con sus variantes, grupos de modificadores (y los de la
 * categoría que excluye) y grupos del menú. La copia se llama "… (copia)" y se crea NO activa, para revisarla
 * antes de que aparezca en el TPV.
 */
class ProductDuplicator
{
    public function duplicate(Product $product): Product
    {
        $product->loadMissing(['variants', 'modifierGroups', 'excludedModifierGroups', 'menuGroups.items']);

        return DB::transaction(function () use ($product) {
            $copy = $product->replicate(['deleted_at']);
            $copy->name = $product->name.' (copia)';
            $copy->is_active = false;
            $copy->sort_order = $product->sort_order + 1;
            $copy->image_path = app(ProductImage::class)->copy($product->image_path); // su propio archivo
            $copy->save();

            foreach ($product->variants as $variant) {
                $copy->variants()->create($variant->replicate(['product_id'])->toArray());
            }

            $copy->modifierGroups()->sync(
                $product->modifierGroups->mapWithKeys(fn ($group) => [$group->id => ['sort_order' => $group->pivot->sort_order]])->all()
            );

            $copy->excludedModifierGroups()->sync($product->excludedModifierGroups->modelKeys());

            foreach ($product->menuGroups as $group) {
                $newGroup = $copy->menuGroups()->create($group->replicate(['product_id'])->toArray());
                foreach ($group->items as $item) {
                    $newGroup->items()->create($item->replicate(['menu_group_id'])->toArray());
                }
            }

            return $copy;
        });
    }
}
