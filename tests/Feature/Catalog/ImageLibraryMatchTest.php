<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\ImageLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Sugerencia por nombre contra la lista real de la biblioteca (docs/image-library-prompts.csv). */
class ImageLibraryMatchTest extends TestCase
{
    private function library(): ImageLibrary
    {
        $rows = ImageLibrary::readCsv(base_path('docs/image-library-prompts.csv'));

        return (new ImageLibrary('/no-existe'))->useEntries(array_map(fn ($r) => $r + ['file' => $r['id'].'.webp'], $rows));
    }

    public static function products(): array
    {
        return [
            ['Calamares', 'calamares-romana'],
            ['Calamars a la romana', 'calamares-romana'],
            ['Bravas', 'patatas-bravas'],
            ['Patatas bravas', 'patatas-bravas'],
            ['Caña', 'cana'],
            ['Cerveza', 'cerveza'],
            ['Café con leche', 'cafe-con-leche'],
            ['Tallat', 'cafe-cortado'],
            ['Pizza margarita', 'pizza-margarita'],
            ['Coca-Cola', 'refresco-cola'],
            ['Menú del día', 'menu-del-dia'],
            // Faltas de ortografía, catalán, cifras y unidades.
            ['Calamres', 'calamares-romana'],
            ['Pa amb tomàquet', 'pan-tomate'],
            ['Cerveza Estrella 33 cl', 'cerveza'],
            ['Agua 50cl', 'agua-mineral'],
            ['Macarrons gratinats', 'macarrones'],
            // Ids que se añadieron para fotos subidas a mano: «zumo» a secas sigue siendo el de naranja.
            ['Zumo', 'zumo-naranja'],
            ['Suc', 'zumo-naranja'],
            ['Zumo de piña', 'zumo-pina'],
            ['Suc de poma', 'zumo-manzana'],
            ['Zumo envasado', 'zumo-envasado'],
            ['Latte', 'latte-macchiato'],
            ['Vaso de leche', 'vaso-leche'],
            ['Leche manchada', 'leche-manchada'],
            ['Poleo menta', 'infusion-menta'],
            ['Batido', 'batido'],
            ['Batido de fresa', 'batido-fresa'],
            ['Frappé de chocolate', 'frappe-chocolate'],
            ['Ginger ale', 'ginger-ale'],
            ['Tequila sunrise', 'tequila-sunrise'],
            ['Tequila', 'tequila'],
            // Comida: ids añadidos para las fotos de bocadillos, pizzas y desayunos.
            ['Pollo', 'pollo-asado'],
            ['Lomo', 'lomo-plancha'],
            ['Bocadillo', 'bocadillo-jamon'],
            ['Bocadillo de atún', 'bocadillo-atun'],
            ['Pizza de jamón y queso', 'pizza-jamon-queso'],
            ['Pizza de pollo', 'pizza-pollo'],
            ['Churros', 'churros'],
            ['Churros con chocolate', 'churros-chocolate'],
            ['Porras', 'porras'],
            ['Desayuno inglés', 'desayuno-ingles'],
            ['Huevos con bacon', 'huevos-bacon'],
            ['Hamburguesa con queso', 'hamburguesa-queso'],
        ];
    }

    #[DataProvider('products')]
    public function test_first_suggestion_is_the_right_one(string $product, string $expected): void
    {
        $suggestions = $this->library()->suggest($product);

        $this->assertNotEmpty($suggestions, $product);
        $this->assertSame($expected, $suggestions[0]['entry']['id'], $product);
    }

    public function test_exact_names_are_clear_enough_to_propose_alone_and_vague_ones_are_not(): void
    {
        $library = $this->library();

        $this->assertSame('calamares-romana', $library->best('Calamares')['id']);
        $this->assertNull($library->best('Especial de la casa'));
        $this->assertSame([], $library->suggest('Xyzzy'));
    }

    public function test_product_category_adds_points(): void
    {
        $library = $this->library();
        // «Margarita» a secas es el cóctel; en la categoría «Pizzas», la pizza.
        $this->assertSame('margarita-coctel', $library->suggest('Margarita')[0]['entry']['id']);
        $this->assertSame('pizza-margarita', $library->suggest('Margarita', 'Pizzas')[0]['entry']['id']);
    }

    public function test_normalization(): void
    {
        $this->assertSame(['calamar', 'romana'], ImageLibrary::tokens('Calamares a la Romana'));
        $this->assertSame(['arroz', 'brava'], ImageLibrary::tokens('Arroces y BRAVAS'));
        $this->assertSame(['cafe', 'leche'], ImageLibrary::tokens('Café con leche (33 cl)'));
        $this->assertSame(['coca', 'cola'], ImageLibrary::tokens('Coca-Cola'));
    }

    public function test_prompt_list_has_a_common_style_and_no_brands(): void
    {
        $rows = ImageLibrary::readCsv(base_path('docs/image-library-prompts.csv'));

        $this->assertGreaterThanOrEqual(200, count($rows));
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'id'))));
        foreach ($rows as $row) {
            $this->assertArrayHasKey($row['category'], ImageLibrary::CATEGORIES, $row['id']);
            $this->assertStringStartsWith('Professional ', $row['prompt'], $row['id']);
            $this->assertStringContainsString('no text, no logos', $row['prompt'], $row['id']);
            $this->assertStringContainsString('square format', $row['prompt'], $row['id']);
        }
    }
}
