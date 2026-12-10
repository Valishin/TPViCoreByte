<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\ModifierGroups\Pages\EditModifierGroup;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/** Grupos de modificadores por categoría en /admin: categoría, ficha del producto y ficha del grupo. */
class CategoryModifierGroupsAdminTest extends FilamentTestCase
{
    public function test_category_groups_are_chosen_in_order(): void
    {
        $undo = Repeater::fake();
        $category = Category::factory()->create(['name' => 'Hamburguesas']);
        [$extras, $sauces] = [ModifierGroup::factory()->create(['name' => 'Extras']), ModifierGroup::factory()->create(['name' => 'Salsas'])];

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['modifierGroupLinks' => [['modifier_group_id' => $sauces->id], ['modifier_group_id' => $extras->id]]])
            ->call('save')->assertHasNoFormErrors();
        $undo();

        $this->assertSame(['Salsas', 'Extras'], $category->modifierGroups()->pluck('name')->all());
    }

    public function test_product_page_shows_inherited_groups_and_excludes_one(): void
    {
        $category = Category::factory()->create(['name' => 'Carnes']);
        $doneness = ModifierGroup::factory()->create(['name' => 'Punto', 'min_select' => 1, 'max_select' => 1]);
        $sauces = ModifierGroup::factory()->create(['name' => 'Salsas']);
        $category->modifierGroupLinks()->create(['modifier_group_id' => $doneness->id, 'sort_order' => 1]);
        $category->modifierGroupLinks()->create(['modifier_group_id' => $sauces->id, 'sort_order' => 2]);
        $product = Product::factory()->create(['name' => 'Hamburguesa vegana', 'category_id' => $category->id]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('De la categoría')->assertSee('Punto')->assertSee('No aplicar en este producto')
            ->fillForm(['excludedModifierGroups' => [$doneness->id]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['Salsas'], $product->fresh()->load(Product::MODIFIER_RELATIONS)->effectiveModifierGroups()->pluck('name')->all());

        $other = Product::factory()->create(['category_id' => Category::factory()->create()->id]);
        Livewire::test(EditProduct::class, ['record' => $other->getRouteKey()])->assertSee('La categoría no tiene grupos de modificadores.');
    }

    public function test_group_page_shows_where_it_applies_and_applies_to_categories(): void
    {
        $extras = ModifierGroup::factory()->create(['name' => 'Extras']);
        $burgers = Category::factory()->create(['name' => 'Hamburguesas']);
        $pizzas = Category::factory()->create(['name' => 'Pizzas']);
        $burger = Product::factory()->create(['name' => 'Clásica', 'category_id' => $burgers->id]);
        $burger->modifierGroups()->attach($extras);
        Product::factory()->create(['name' => 'Margarita', 'category_id' => $pizzas->id]);

        Livewire::test(EditModifierGroup::class, ['record' => $extras->getRouteKey()])
            ->assertSee('Dónde se aplica')->assertSee('Clásica (Hamburguesas)')
            ->mountAction('applyToCategories')
            ->fillForm(['categories' => [$burgers->id, $pizzas->id], 'remove_covered' => true])
            ->callMountedAction()->assertHasNoFormErrors();

        $this->assertSame(['Extras'], $pizzas->modifierGroups()->pluck('name')->all());
        $this->assertFalse($burger->modifierGroups()->exists());
        Livewire::test(EditModifierGroup::class, ['record' => $extras->getRouteKey()])->assertSee('Margarita (Pizzas)');
    }
}
