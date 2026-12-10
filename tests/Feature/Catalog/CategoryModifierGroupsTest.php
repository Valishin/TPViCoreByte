<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\OrderLine;
use App\Models\Product;
use App\Services\Catalog\ModifierGroupAssignments;
use App\Services\Catalog\ProductDuplicator;
use Tests\Feature\Pos\PosTestCase;

/** Grupos de modificadores por categoría: los heredan sus productos (Product::effectiveModifierGroups). */
class CategoryModifierGroupsTest extends PosTestCase
{
    private ModifierGroup $extras;

    private ModifierGroup $sauces;

    private ModifierGroup $doneness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extras = ModifierGroup::factory()->create(['name' => 'Extras']);
        $this->sauces = ModifierGroup::factory()->create(['name' => 'Salsas']);
        $this->doneness = ModifierGroup::factory()->create(['name' => 'Punto', 'min_select' => 1, 'max_select' => 1]);
    }

    private function assign(Category $category, ModifierGroup ...$groups): void
    {
        foreach ($groups as $i => $group) {
            $category->modifierGroupLinks()->create(['modifier_group_id' => $group->id, 'sort_order' => $i + 1]);
        }
    }

    /** @return list<string> */
    private function groupsOf(Product $product): array
    {
        return $product->fresh()->load(Product::MODIFIER_RELATIONS)->effectiveModifierGroups()->pluck('name')->all();
    }

    /** @return list<string> lo que manda la carta a la caja */
    private function catalogGroupsOf(Product $product): array
    {
        $data = $this->asWaiter()->getJson('/api/catalog')->assertOk()->json('data');
        $ids = collect($data['products'])->firstWhere('id', $product->id)['modifier_group_ids'];
        $names = collect($data['modifier_groups'])->pluck('name', 'id');

        return array_map(fn ($id) => $names[$id], $ids);
    }

    public function test_products_inherit_the_category_groups_in_order_including_new_and_moved_ones(): void
    {
        $this->assign($this->food, $this->sauces, $this->extras);
        $burger = $this->product('Hamburguesa', 1200);
        $this->assertSame(['Salsas', 'Extras'], $this->groupsOf($burger));
        $this->assertSame(['Salsas', 'Extras'], $this->catalogGroupsOf($burger));

        $later = $this->product('Bocadillo', 600);
        $this->assertSame(['Salsas', 'Extras'], $this->groupsOf($later), 'producto creado después');

        $beer = $this->product('Cerveza', 250, $this->drinks);
        $this->assertSame([], $this->groupsOf($beer));
        $beer->update(['category_id' => $this->food->id]);
        $this->assertSame(['Salsas', 'Extras'], $this->groupsOf($beer), 'movido a la categoría');
        $this->assertSame(['Salsas', 'Extras'], $this->catalogGroupsOf($beer), 'la caja recarga la carta');
    }

    public function test_leaving_the_category_keeps_only_the_direct_groups(): void
    {
        $this->assign($this->food, $this->sauces, $this->extras);
        $burger = $this->product('Hamburguesa', 1200);
        $burger->modifierGroups()->attach($this->extras);

        $burger->update(['category_id' => $this->drinks->id]);
        $this->assertSame(['Extras'], $this->groupsOf($burger));
    }

    public function test_a_group_from_both_places_appears_once_and_own_ones_go_after(): void
    {
        $this->assign($this->food, $this->extras);
        $burger = $this->product('Hamburguesa', 1200);
        $burger->modifierGroupLinks()->create(['modifier_group_id' => $this->sauces->id, 'sort_order' => 1]);
        $burger->modifierGroupLinks()->create(['modifier_group_id' => $this->extras->id, 'sort_order' => 2]);

        $this->assertSame(['Extras', 'Salsas'], $this->groupsOf($burger));
        $this->assertSame(['Extras', 'Salsas'], $this->catalogGroupsOf($burger));
    }

    public function test_excluded_groups_do_not_apply_and_survive_duplication(): void
    {
        $this->assign($this->food, $this->sauces, $this->doneness);
        $salad = $this->product('Ensalada', 800);
        $salad->excludedModifierGroups()->attach($this->doneness);

        $this->assertSame(['Salsas'], $this->groupsOf($salad));
        $order = $this->openTable();
        $this->addLine($order['id'], ['product_id' => $salad->id])->assertCreated();

        $copy = app(ProductDuplicator::class)->duplicate($salad);
        $this->assertSame(['Salsas'], $this->groupsOf($copy));
    }

    public function test_menus_do_not_inherit_but_their_dishes_and_halves_do(): void
    {
        $this->assign($this->food, $this->doneness);
        $rare = Modifier::factory()->for($this->doneness, 'group')->create(['name' => 'Poco hecha']);
        $steak = $this->product('Entrecot', 1950);
        $menu = $this->menu($steak);
        $this->assertSame([], $this->groupsOf($menu));
        $this->assertSame([], $this->catalogGroupsOf($menu));

        $order = $this->openTable();
        $this->addLine($order['id'], ['product_id' => $steak->id])->assertUnprocessable()->assertJsonPath('message', 'Entrecot: elige Punto.');
        $item = $menu->menuGroups[0]->items[0];
        $this->addLine($order['id'], ['product_id' => $menu->id, 'menu_choices' => [['item_id' => $item->id]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Entrecot: elige Punto.');
        $this->addLine($order['id'], ['product_id' => $menu->id, 'menu_choices' => [['item_id' => $item->id, 'modifier_ids' => [$rare->id]]]])->assertCreated();
        $this->addLine($order['id'], ['product_id' => $steak->id, 'modifier_ids' => [$rare->id, $rare->id]])
            ->assertUnprocessable()->assertJsonPath('message', 'Punto: máximo 1.');

        $a = $this->pizza('Barbacoa', 1000, 1500);
        $b = $this->pizza('Carbonara', 1000, 1500);
        $payload = ['product_id' => $a->id, 'variant_id' => $a->variants[0]->id, 'modifier_ids' => [$rare->id], 'half' => ['product_id' => $b->id]];
        $this->addLine($order['id'], $payload)->assertUnprocessable()->assertJsonPath('message', 'Carbonara: elige Punto.');
        $payload['half']['modifier_ids'] = [$rare->id];
        $this->addLine($order['id'], $payload)->assertCreated();
    }

    public function test_sold_lines_keep_their_modifiers_when_the_category_changes(): void
    {
        $this->assign($this->food, $this->extras);
        $cheese = Modifier::factory()->for($this->extras, 'group')->create(['name' => 'Queso', 'price_delta' => 100]);
        $burger = $this->product('Hamburguesa', 1200);
        $order = $this->openTable();
        $this->addLine($order['id'], ['product_id' => $burger->id, 'modifier_ids' => [$cheese->id]])->assertCreated();

        $this->food->modifierGroupLinks()->delete();
        $line = OrderLine::query()->where('order_id', $order['id'])->firstOrFail();
        $this->assertSame(['Queso'], $line->modifiers->pluck('name')->all());
        $this->addLine($order['id'], ['product_id' => $burger->id, 'modifier_ids' => [$cheese->id]])
            ->assertUnprocessable()->assertJsonPath('message', 'El modificador Queso no se puede aplicar a Hamburguesa.');
    }

    public function test_apply_to_categories_adds_at_the_end_and_optionally_removes_covered_direct_ones(): void
    {
        $this->assign($this->food, $this->sauces);
        $burger = $this->product('Hamburguesa', 1200);
        $salad = $this->product('Ensalada', 800);
        $beer = $this->product('Cerveza', 250, $this->drinks);
        $menu = $this->menu($burger);
        foreach ([$burger, $salad, $beer, $menu] as $p) {
            $p->modifierGroups()->attach($this->extras);
        }
        $salad->excludedModifierGroups()->attach($this->extras);
        $service = app(ModifierGroupAssignments::class);

        $this->assertSame(1, $service->coveredDirectAssignments($this->extras, [$this->food->id])->count(), 'ni el excluido ni el menú');
        $this->assertSame(['added' => 1, 'removed' => 1], $service->applyToCategories($this->extras, [$this->food->id], removeCovered: true));
        $this->assertSame(['added' => 0, 'removed' => 0], $service->applyToCategories($this->extras, [$this->food->id]));

        $this->assertSame(['Salsas', 'Extras'], $this->groupsOf($burger));
        $this->assertFalse($burger->modifierGroups()->exists());
        $this->assertSame(['Salsas', 'Extras'], $this->groupsOf($salad), 'excluido de la categoría, pero lo tiene directo');
        $this->assertSame(['Extras'], $this->groupsOf($beer));

        $usage = $service->usage($this->extras);
        $this->assertSame(['Comida'], $usage['categories']);
        $this->assertContains('Cerveza (Bebida)', $usage['direct']);
        $this->assertContains('Hamburguesa (Comida)', $usage['inherited']);
        $this->assertSame(['Ensalada (Comida)'], $usage['excluded']);
    }
}
