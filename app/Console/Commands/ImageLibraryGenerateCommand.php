<?php

namespace App\Console\Commands;

use App\Services\Catalog\ImageLibrary;
use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerator;
use GdImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Genera los originales de la biblioteca de imágenes con una API (OpenAI gpt-image o FLUX en
 * Replicate o fal) a partir de docs/image-library-prompts.csv: storage/image-library-raw/<id>.png.
 * Se salta las que ya existen (se puede relanzar si se corta) y apunta cada una en generate.log
 * (id, resultado y coste). Después: tpv:image-library:build --source=storage/image-library-raw.
 * Solo en el Mac del taller; las claves, solo en el .env.
 */
#[Signature('tpv:image-library:generate
    {--only= : Solo una categoría (tapas, pizzas, cervezas…)}
    {--ids= : Solo estos ids, separados por comas}
    {--limit= : Como mucho N imágenes en esta tanda}
    {--force : Regenerar aunque ya exista}
    {--dry-run : Solo decir cuántas generaría y lo que costaría}
    {--provider= : openai, replicate o fal (por defecto IMAGE_GEN_PROVIDER)}
    {--model= : Modelo (por defecto IMAGE_GEN_MODEL o el del proveedor según la calidad)}
    {--quality= : low, medium o high (por defecto IMAGE_GEN_QUALITY)}
    {--output= : Carpeta de salida (por defecto storage/image-library-raw)}
    {--csv=docs/image-library-prompts.csv : Lista de productos y prompts}')]
#[Description('Genera las fotos originales de la biblioteca de imágenes con la API configurada en el .env')]
class ImageLibraryGenerateCommand extends Command
{
    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Esto se hace en el Mac del taller, no en un equipo.');

            return self::FAILURE;
        }

        try {
            $rows = $this->selectRows(ImageLibrary::readCsv(base_path((string) $this->option('csv'))));
            $generator = ImageGenerator::make(array_merge(config('image_generation'), array_filter([
                'provider' => $this->option('provider'),
                'model' => $this->option('model'),
                'quality' => $this->option('quality'),
            ])));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $output = rtrim((string) ($this->option('output') ?: config('image_generation.output')), '/');
        if (! str_starts_with($output, '/')) {
            $output = base_path($output);
        }
        $done = array_filter($rows, fn (array $r) => is_file("{$output}/{$r['id']}.png"));
        $pending = array_values($this->option('force') ? $rows : array_diff_key($rows, $done));
        if ($this->option('limit') !== null) {
            $pending = array_slice($pending, 0, max(0, (int) $this->option('limit')));
        }

        $cost = $generator->estimatedCost();
        $this->line(sprintf('Proveedor %s · modelo %s · calidad %s · %s', $generator->provider(), $generator->model(), $generator->quality(), $generator->size()));
        $this->line(sprintf('%d por generar%s · %s', count($pending),
            ! $this->option('force') && $done !== [] ? ' ('.count($done).' ya hechas: se saltan)' : '',
            $cost === null ? 'coste desconocido (IMAGE_GEN_COST_PER_IMAGE)' : sprintf('≈ %s USD cada una, ≈ %s USD en total', $this->usd($cost), $this->usd($cost * count($pending)))));
        $this->line("Carpeta: {$output}");

        if ($this->option('dry-run')) {
            $this->line('Simulación: no se ha generado nada. Primeras: '.implode(', ', array_slice(array_column($pending, 'id'), 0, 10)).(count($pending) > 10 ? '…' : ''));
            $this->line('El coste es orientativo: compruébalo en la web del proveedor.');

            return self::SUCCESS;
        }
        if ($pending === []) {
            $this->info('Nada que generar.');

            return self::SUCCESS;
        }
        if (! $generator->hasKey()) {
            $this->error("Falta {$generator->keyEnv()} en el .env.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($output);
        $log = "{$output}/generate.log";
        $generator->onRetry = fn (int $attempt, int $seconds, string $reason) => $this->warn("    {$reason}: reintento {$attempt} en {$seconds} s");

        $ok = 0;
        $failed = 0;
        $total = count($pending);
        foreach ($pending as $i => $row) {
            $n = $i + 1;
            try {
                $png = $this->toPng($generator->generate($row['prompt']));
                $tmp = "{$output}/.{$row['id']}.png.tmp";
                File::put($tmp, $png);
                rename($tmp, "{$output}/{$row['id']}.png");     // nunca un PNG a medias
                $ok++;
                $this->log($log, $generator, $row['id'], 'ok', $cost);
                $this->line("  ✓ {$row['id']} ({$n}/{$total})");
            } catch (ImageGenerationException $e) {
                $failed++;
                $this->log($log, $generator, $row['id'], 'error', null, $e->getMessage());
                $this->warn("  ✗ {$row['id']} ({$n}/{$total}): {$e->getMessage()}");
                if ($e->isAuthError()) {
                    $this->error("La clave no vale o no tiene permiso: se para aquí. Revisa {$generator->keyEnv()}.");

                    return self::FAILURE;
                }
            }
        }

        $this->info(sprintf('Generadas %d, fallidas %d%s. Registro: %s', $ok, $failed,
            $cost === null ? '' : sprintf(', ≈ %s USD', $this->usd($cost * $ok)), $log));
        if ($failed > 0) {
            $this->line('Las fallidas se generan al relanzar el mismo comando (las hechas se saltan).');
        }
        $this->line('Después: php artisan tpv:image-library:build --source='.Str::after($output, base_path().'/'));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, array{id: string, name: string, category: string, keywords: list<string>, prompt: string}> por id */
    private function selectRows(array $rows): array
    {
        $only = $this->option('only');
        if ($only !== null && ! isset(ImageLibrary::CATEGORIES[$only])) {
            throw new InvalidArgumentException("Categoría desconocida: «{$only}» (".implode(', ', array_keys(ImageLibrary::CATEGORIES)).').');
        }
        $rows = array_column($rows, null, 'id');
        if ($this->option('ids') !== null) {
            $ids = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('ids')))));
            $unknown = array_diff($ids, array_keys($rows));
            if ($unknown !== []) {
                throw new InvalidArgumentException('Ids que no están en el CSV: '.implode(', ', $unknown).'.');
            }
            $rows = array_intersect_key($rows, array_flip($ids));
        }

        return array_filter($rows, fn (array $r) => $only === null || $r['category'] === $only);
    }

    /** Los proveedores suelen dar PNG; si llega otro formato, se pasa a PNG. */
    private function toPng(string $bytes): string
    {
        if (str_starts_with($bytes, "\x89PNG")) {
            return $bytes;
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new ImageGenerationException('La respuesta no es una imagen.');
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function log(string $file, ImageGenerator $generator, string $id, string $result, ?float $cost, ?string $error = null): void
    {
        File::append($file, json_encode(array_filter([
            'at' => now()->toIso8601String(),
            'id' => $id,
            'provider' => $generator->provider(),
            'model' => $generator->model(),
            'quality' => $generator->quality(),
            'result' => $result,
            'cost_usd' => $cost,
            'error' => $error,
        ], fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    }

    private function usd(float $amount): string
    {
        return number_format($amount, $amount < 1 ? 3 : 2, ',', '.');
    }
}
