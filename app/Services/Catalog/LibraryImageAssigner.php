<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * «Asignar imágenes sugeridas a productos sin imagen» (/admin → Productos): propone una
 * imagen de la biblioteca a cada producto sin foto y copia las que se acepten.
 */
class LibraryImageAssigner
{
    public function __construct(private ImageLibrary $library) {}

    /**
     * Productos sin foto con su propuesta (si hay una coincidencia suficientemente clara).
     *
     * @return array{proposals: list<array{product: Product, entry: array, score: float}>, without: int}
     */
    public function proposals(): array
    {
        $proposals = [];
        $without = 0;
        $products = Product::query()->whereNull('image_path')->with('category')->orderBy('name')->get();
        foreach ($products as $product) {
            $top = $this->library->suggest($product->name, $product->category?->name, 1)[0] ?? null;
            if ($top === null || $top['score'] < ImageLibrary::PROPOSE_SCORE) {
                $without++;

                continue;
            }
            $proposals[] = ['product' => $product, 'entry' => $top['entry'], 'score' => $top['score']];
        }

        return ['proposals' => $proposals, 'without' => $without];
    }

    /**
     * Copia la imagen propuesta a los productos elegidos que sigan sin foto.
     *
     * @param  list<int|string>  $productIds
     * @return int productos actualizados
     */
    public function assign(array $productIds): int
    {
        $wanted = array_map('intval', $productIds);
        $done = 0;
        foreach ($this->proposals()['proposals'] as ['product' => $product, 'entry' => $entry]) {
            if (! in_array($product->id, $wanted, true)) {
                continue;
            }
            $path = $this->library->copyToProduct($entry['id']);
            DB::transaction(fn () => $product->update(['image_path' => $path, 'image_library_id' => $entry['id']]));
            $done++;
        }

        return $done;
    }
}
