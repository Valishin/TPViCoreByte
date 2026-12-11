<?php

namespace App\Services\Catalog;

use InvalidArgumentException;
use RuntimeException;

/**
 * Biblioteca de imágenes de hostelería que va dentro del programa
 * (resources/image-library: catalog.json + images/<id>.webp, WebP cuadrado de 400 px).
 * Se instala y se actualiza con la TPV y funciona sin internet. Al elegir una, se copia
 * a las fotos del producto (ProductImage::storeCopyOf): si una actualización cambia o
 * quita una imagen de la biblioteca, la carta del cliente no cambia.
 *
 * El catálogo lo genera `tpv:image-library:build` a partir de docs/image-library-prompts.csv
 * y lo valida `tpv:image-library:check`. Ver docs/biblioteca-imagenes.md.
 *
 * @phpstan-type Entry array{id: string, file: string, name: string, category: string, keywords: list<string>}
 */
class ImageLibrary
{
    /**
     * Categorías de la biblioteca: nombre visible y palabras con las que se reconoce la
     * categoría del producto en la carta del local (suman puntos a la sugerencia).
     */
    public const CATEGORIES = [
        'tapas' => ['Tapas y raciones', ['tapas', 'raciones', 'racion', 'pintxos', 'pinchos', 'tapes', 'aperitivos', 'picar', 'picoteo']],
        'entrantes' => ['Entrantes', ['entrantes', 'entrants', 'primeros', 'primers', 'compartir', 'picar', 'starters']],
        'ensaladas' => ['Ensaladas', ['ensaladas', 'amanides', 'saladas', 'primeros', 'primers']],
        'cuchara' => ['Platos de cuchara', ['cuchara', 'sopas', 'cremas', 'guisos', 'potajes', 'sopes', 'primeros', 'primers']],
        'arroces' => ['Arroces y paellas', ['arroces', 'arrossos', 'paellas', 'arroz', 'arros']],
        'pastas' => ['Pastas', ['pastas', 'pasta', 'pastes', 'italianos']],
        'pizzas' => ['Pizzas', ['pizzas', 'pizza', 'pizzeria']],
        'carnes' => ['Carnes', ['carnes', 'carns', 'segundos', 'segons', 'brasa', 'parrilla', 'grill', 'platos combinados']],
        'pescados' => ['Pescados y mariscos', ['pescados', 'pescado', 'peix', 'peixos', 'mariscos', 'marisco', 'marisc', 'segundos', 'segons']],
        'bocadillos' => ['Bocadillos y sándwiches', ['bocadillos', 'bocatas', 'entrepans', 'sandwiches', 'sandwichs', 'montaditos', 'bocadillo']],
        'hamburguesas' => ['Hamburguesas', ['hamburguesas', 'burgers', 'hamburgueses']],
        'postres' => ['Postres', ['postres', 'dulces', 'helados', 'gelats', 'reposteria']],
        'desayunos' => ['Desayunos y bollería', ['desayunos', 'esmorzars', 'esmorzar', 'bolleria', 'meriendas', 'brunch']],
        'cafes' => ['Cafés e infusiones', ['cafes', 'cafe', 'cafeteria', 'infusiones', 'infusions', 'calientes', 'calentes']],
        'refrescos' => ['Refrescos, aguas y zumos', ['refrescos', 'refrescs', 'bebidas', 'begudes', 'aguas', 'zumos', 'sucs', 'alcohol']],
        'cervezas' => ['Cervezas', ['cervezas', 'cerveses', 'birras', 'bebidas', 'begudes', 'grifo']],
        'vinos' => ['Vinos y cavas', ['vinos', 'vins', 'bodega', 'cavas', 'bebidas', 'begudes', 'vermuts']],
        'cocteles' => ['Cócteles y combinados', ['cocteles', 'combinados', 'copas', 'cocktails', 'coctels', 'combinats', 'gin']],
        'licores' => ['Licores y chupitos', ['licores', 'licors', 'chupitos', 'destilados', 'digestivos', 'copas']],
        'menus' => ['Menús', ['menus', 'menu', 'combos']],
    ];

    /** Puntuación a partir de la cual la coincidencia es «muy clara» (propuesta automática). */
    public const CLEAR_SCORE = 80;

    /** Puntuación mínima para proponerla en «Asignar imágenes sugeridas». */
    public const PROPOSE_SCORE = 55;

    /** Puntuación mínima para salir entre las sugeridas del selector. */
    public const MIN_SCORE = 25;

    /** Palabras que no cuentan: artículos, preposiciones y unidades (es, ca, en, it). */
    private const STOPWORDS = ['de', 'del', 'la', 'las', 'el', 'los', 'lo', 'a', 'al', 'con', 'y', 'e', 'en', 'i',
        'amb', 'les', 'els', 'un', 'una', 'o', 'u', 'the', 'of', 'and', 'with', 'per', 'para', 'por', 'x', 'di', 'alla',
        'allo', 'ai', 'cl', 'ml', 'gr', 'kg', 'ud', 'uds', 'cc', 'cm'];

    /** @var list<Entry>|null */
    private ?array $entries = null;

    /** @var array<string, array{name: list<string>, phrases: list<array{0: list<string>, 1: bool}>, all: list<string>}> */
    private array $index = [];

    public function __construct(private ?string $path = null) {}

    public function path(): string
    {
        return rtrim($this->path ?? (string) config('tpv.image_library'), '/');
    }

    public function catalogPath(): string
    {
        return $this->path().'/catalog.json';
    }

    public function imagesPath(): string
    {
        return $this->path().'/images';
    }

    /** @return list<Entry> */
    public function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }
        $file = $this->catalogPath();
        if (! is_file($file)) {
            return $this->entries = [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data) || ! is_array($data['entries'] ?? null)) {
            throw new InvalidArgumentException('resources/image-library/catalog.json no es válido.');
        }

        return $this->entries = array_values(array_map(fn (array $e) => [
            'id' => (string) $e['id'],
            'file' => (string) $e['file'],
            'name' => (string) $e['name'],
            'category' => (string) $e['category'],
            'keywords' => array_values(array_map('strval', $e['keywords'] ?? [])),
            'source_px' => isset($e['source_px']) ? (int) $e['source_px'] : null,
        ], $data['entries']));
    }

    /** Usa estas entradas en vez de catalog.json (pruebas y el comando de construcción). */
    public function useEntries(array $entries): static
    {
        $this->entries = array_values($entries);
        $this->index = [];

        return $this;
    }

    /** @return Entry|null */
    public function find(?string $id): ?array
    {
        foreach ($id ? $this->entries() : [] as $entry) {
            if ($entry['id'] === $id) {
                return $entry;
            }
        }

        return null;
    }

    public function imageFile(array $entry): string
    {
        return $this->imagesPath().'/'.basename($entry['file']);
    }

    /** URL de la miniatura en /admin (la sirve LibraryImageController, con sesión de /admin). */
    public static function url(array $entry): string
    {
        return '/admin/biblioteca-imagenes/'.rawurlencode(basename($entry['file']));
    }

    /** Texto en el que busca el buscador del selector (palabras tal cual y en singular). */
    public static function searchText(array $entry): string
    {
        $text = implode(' ', [$entry['name'], self::categoryLabel($entry['category']), ...$entry['keywords']]);
        $raw = preg_split('/[^a-z0-9]+/', strtolower(transliterator_transliterate('Any-Latin; Latin-ASCII', $text) ?: $text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_unique([...$raw, ...self::tokens($text)]));
    }

    public static function categoryLabel(string $category): string
    {
        return self::CATEGORIES[$category][0] ?? ucfirst($category);
    }

    /** Copia la imagen elegida a las fotos del producto y devuelve su ruta en el disco public. */
    public function copyToProduct(string $id): string
    {
        $entry = $this->find($id);
        if ($entry === null || ! is_file($this->imageFile($entry))) {
            throw new RuntimeException('Esa imagen ya no está en la biblioteca.');
        }

        return app(ProductImage::class)->storeCopyOf($this->imageFile($entry));
    }

    /**
     * Las mejores imágenes para el nombre de un producto, de más a menos parecida.
     *
     * Puntuación: nombre o palabra clave exacta (100 / 96) > todas las palabras del producto
     * en una palabra clave (60-90) > todas en la imagen (50-60) > coincidencia parcial y
     * aproximada (faltas de ortografía, 15-45). La categoría del producto suma 6.
     *
     * @return list<array{entry: Entry, score: float}>
     */
    public function suggest(string $productName, ?string $categoryName = null, int $limit = 6): array
    {
        $query = self::tokens($productName);
        if ($query === []) {
            return [];
        }
        $categories = $this->categoriesFor($categoryName);

        $results = [];
        foreach ($this->entries() as $entry) {
            $score = $this->score($query, $entry);
            if ($score <= 0) {
                continue;
            }
            if (in_array($entry['category'], $categories, true)) {
                $score += 6;
            }
            if ($score >= self::MIN_SCORE) {
                $results[] = ['entry' => $entry, 'score' => round($score, 2)];
            }
        }
        usort($results, fn ($a, $b) => [$b['score'], $a['entry']['name']] <=> [$a['score'], $b['entry']['name']]);

        return array_slice($results, 0, $limit);
    }

    /** La sugerencia, solo si es muy clara (para proponerla sola) o por encima de $min. */
    public function best(string $productName, ?string $categoryName = null, int $min = self::CLEAR_SCORE): ?array
    {
        $top = $this->suggest($productName, $categoryName, 1)[0] ?? null;

        return $top !== null && $top['score'] >= $min ? $top['entry'] : null;
    }

    /**
     * Texto normalizado en palabras: minúsculas, sin acentos ni signos, sin palabras vacías
     * ni cifras, y en singular simple (calamares → calamar, bravas → brava, arroces → arroz).
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        $text = strtolower(transliterator_transliterate('Any-Latin; Latin-ASCII', $text) ?: $text);
        $words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $word) {
            if (strlen($word) < 2 || in_array($word, self::STOPWORDS, true) || preg_match('/\d/', $word)) {
                continue;
            }
            $out[self::singular($word)] = true;
        }

        return array_keys($out);
    }

    private static function singular(string $word): string
    {
        $len = strlen($word);
        if ($len > 4 && str_ends_with($word, 'ces')) {
            return substr($word, 0, -3).'z';
        }
        if ($len > 4 && str_ends_with($word, 'es') && in_array($word[$len - 3], ['r', 'l', 'n', 'd', 'j'], true)) {
            return substr($word, 0, -2);
        }
        if ($len > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss')) {
            return substr($word, 0, -1);
        }

        return $word;
    }

    /** @return list<string> */
    private function categoriesFor(?string $categoryName): array
    {
        $words = self::tokens((string) $categoryName);
        if ($words === []) {
            return [];
        }
        $found = [];
        foreach (self::CATEGORIES as $key => [, $aliases]) {
            foreach ($aliases as $alias) {
                if (array_intersect(self::tokens($alias), $words) !== []) {
                    $found[] = $key;
                    break;
                }
            }
        }

        return $found;
    }

    /** @param list<string> $query */
    private function score(array $query, array $entry): float
    {
        $index = $this->index[$entry['id']] ??= $this->indexEntry($entry);
        $q = count($query);
        $best = 0.0;

        foreach ($index['phrases'] as [$phrase, $isName]) {
            $p = count($phrase);
            $common = count(array_intersect($query, $phrase));
            if ($common === $q && $common === $p) {
                $best = max($best, $isName ? 100.0 : 96.0);
            } elseif ($common === $q) {
                $best = max($best, 60 + 30 * $q / $p);          // todas las del producto, en una frase
            } elseif ($common === $p) {
                $best = max($best, 55 + 30 * $p / $q);          // la frase entera, dentro del nombre del producto
            } elseif ($p === $q && $this->allFuzzy($query, $phrase)) {
                $best = max($best, 45 + ($isName ? 2 : 0));     // la misma frase con alguna falta («calamres»)
            }
        }

        if ($best < 50) {
            $exact = 0;
            $fuzzy = 0;
            foreach ($query as $word) {
                if (in_array($word, $index['all'], true) || $this->prefixMatch($word, $index['all'])) {
                    $exact++;
                } elseif ($this->fuzzyMatch($word, $index['all'])) {
                    $fuzzy++;
                }
            }
            $best = max($best, match (true) {
                $exact === $q => 50 + 10 * count(array_intersect($query, $index['name'])) / max(1, count($index['name'])),
                $exact + $fuzzy > 0 => 15 + 30 * ($exact + 0.6 * $fuzzy) / $q,
                default => 0.0,
            });
            // Parecida a una palabra del nombre de la imagen («calamres» → Calamares a la romana).
            foreach ($best > 0 ? $query : [] as $word) {
                if (! in_array($word, $index['name'], true) && ($this->prefixMatch($word, $index['name']) || $this->fuzzyMatch($word, $index['name']))) {
                    $best += 4 / $q;
                }
            }
        }

        // Desempate: mejor si las palabras están en el nombre de la imagen.
        return $best > 0 ? $best + 3 * count(array_intersect($query, $index['name'])) / max(1, count($index['name'])) : 0.0;
    }

    private function indexEntry(array $entry): array
    {
        $name = self::tokens($entry['name']);
        $phrases = [[$name, true]];
        foreach ($entry['keywords'] as $keyword) {
            $tokens = self::tokens($keyword);
            if ($tokens !== []) {
                $phrases[] = [$tokens, false];
            }
        }

        return [
            'name' => $name,
            'phrases' => $phrases,
            'all' => array_values(array_unique(array_merge(...array_column($phrases, 0)))),
        ];
    }

    /** «hambur» → «hamburguesa»: el principio de una palabra (de 4 letras o más). */
    private function prefixMatch(string $word, array $words): bool
    {
        if (strlen($word) < 4) {
            return false;
        }
        foreach ($words as $other) {
            if (strlen($other) >= 4 && (str_starts_with($other, $word) || str_starts_with($word, $other))) {
                return true;
            }
        }

        return false;
    }

    /** Cada palabra del producto está, o casi (una falta), en la frase. */
    private function allFuzzy(array $query, array $phrase): bool
    {
        foreach ($query as $word) {
            if (! in_array($word, $phrase, true) && ! $this->fuzzyMatch($word, $phrase)) {
                return false;
            }
        }

        return true;
    }

    /** Faltas de ortografía: «calamres» ≈ «calamar». */
    private function fuzzyMatch(string $word, array $words): bool
    {
        $len = strlen($word);
        if ($len < 4) {
            return false;
        }
        $max = $len >= 7 ? 2 : 1;
        foreach ($words as $other) {
            if (abs(strlen($other) - $len) <= $max && levenshtein($word, $other) <= $max) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lee docs/image-library-prompts.csv (id, nombre, categoria, keywords separadas por «|»,
     * prompt_generacion).
     *
     * @return list<array{id: string, name: string, category: string, keywords: list<string>, prompt: string}>
     */
    public static function readCsv(string $file): array
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException("No se puede leer {$file}.");
        }
        $header = fgetcsv($handle, escape: '');
        if ($header !== ['id', 'nombre', 'categoria', 'keywords', 'prompt_generacion']) {
            fclose($handle);
            throw new InvalidArgumentException('El CSV debe tener las columnas id, nombre, categoria, keywords, prompt_generacion.');
        }
        $rows = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if ($row === [null] || count($row) < 5) {
                continue;
            }
            $rows[] = [
                'id' => trim($row[0]),
                'name' => trim($row[1]),
                'category' => trim($row[2]),
                'keywords' => array_values(array_unique(array_filter(array_map('trim', explode('|', $row[3]))))),
                'prompt' => trim($row[4]),
            ];
        }
        fclose($handle);

        return $rows;
    }
}
