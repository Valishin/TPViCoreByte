<?php

namespace App\Services\ImageGeneration;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Proveedor de generación de imágenes para la biblioteca (tpv:image-library:generate).
 * Reintenta con espera los 429 y 5xx (y los cortes de conexión). La clave nunca sale en los
 * mensajes de error.
 */
abstract class ImageGenerator
{
    public const QUALITIES = ['low', 'medium', 'high'];

    /** @var (Closure(int, int, string): void)|null avisa de cada reintento: intento, segundos, motivo */
    public ?Closure $onRetry = null;

    public function __construct(
        protected array $config,
        protected string $model,
        protected string $quality,
        protected int $width,
        protected int $height,
        protected ?string $key,
        protected ?float $costOverride = null,
        protected int $retries = 5,
        protected int $timeout = 180,
    ) {}

    /**
     * @param  array<string, mixed>  $settings  config('image_generation') con lo que llegue por opciones
     */
    public static function make(array $settings): static
    {
        $provider = (string) $settings['provider'];
        $class = match ($provider) {
            'openai' => OpenAiImageGenerator::class,
            'replicate' => ReplicateImageGenerator::class,
            'fal' => FalImageGenerator::class,
            default => throw new InvalidArgumentException("Proveedor desconocido: «{$provider}» (openai, replicate o fal)."),
        };
        $quality = (string) $settings['quality'];
        if (! in_array($quality, self::QUALITIES, true)) {
            throw new InvalidArgumentException("Calidad desconocida: «{$quality}» (low, medium o high).");
        }
        if (! preg_match('/^(\d{3,4})x(\d{3,4})$/', (string) $settings['size'], $m)) {
            throw new InvalidArgumentException("Tamaño no válido: «{$settings['size']}» (por ejemplo 1024x1024).");
        }
        $config = $settings['providers'][$provider];
        $cost = $settings['cost_per_image'] ?? null;

        return new $class(
            $config,
            (string) ($settings['model'] ?: $config['models'][$quality]),
            $quality,
            (int) $m[1],
            (int) $m[2],
            filled($config['key'] ?? null) ? (string) $config['key'] : null,
            filled($cost) ? (float) $cost : null,
            (int) ($settings['retries'] ?? 5),
            (int) ($settings['timeout'] ?? 180),
        );
    }

    abstract public function provider(): string;

    /** Pide la imagen y devuelve sus bytes (PNG, JPG o WebP). */
    abstract protected function request(string $prompt): string;

    public function model(): string
    {
        return $this->model;
    }

    public function quality(): string
    {
        return $this->quality;
    }

    public function size(): string
    {
        return "{$this->width}x{$this->height}";
    }

    public function keyEnv(): string
    {
        return (string) $this->config['key_env'];
    }

    public function hasKey(): bool
    {
        return $this->key !== null;
    }

    /** Coste aproximado por imagen en USD (null si no se conoce). */
    public function estimatedCost(): ?float
    {
        if ($this->costOverride !== null) {
            return $this->costOverride;
        }
        $costs = $this->config['costs'] ?? [];
        $cost = $costs[$this->model] ?? $costs[$this->quality] ?? null;
        if ($cost === null) {
            return null;
        }

        // Las tablas son para 1024×1024: se escala por megapíxeles.
        return round($cost * ($this->width * $this->height) / (1024 * 1024), 4);
    }

    public function generate(string $prompt): string
    {
        if ($this->key === null) {
            throw new ImageGenerationException("Falta {$this->keyEnv()} en el .env.");
        }

        return $this->request($prompt);
    }

    protected function http(): PendingRequest
    {
        return Http::timeout($this->timeout)->acceptJson();
    }

    /**
     * Hace la petición y reintenta 429, 5xx y cortes de conexión con espera (Retry-After o
     * 2, 4, 8… s). Otros errores, o agotados los reintentos: ImageGenerationException.
     *
     * @param  Closure(): Response  $call
     */
    protected function send(Closure $call): Response
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $call();
            } catch (ConnectionException $e) {
                if ($attempt > $this->retries) {
                    throw new ImageGenerationException($this->redact('Sin conexión: '.$e->getMessage()));
                }
                $this->wait($attempt, null, 'sin conexión');

                continue;
            }
            if ($response->status() === 429 || $response->serverError()) {
                if ($attempt > $this->retries) {
                    throw new ImageGenerationException($this->errorMessage($response), $response->status());
                }
                $this->wait($attempt, $response->header('Retry-After'), 'HTTP '.$response->status());

                continue;
            }
            if ($response->failed()) {
                throw new ImageGenerationException($this->errorMessage($response), $response->status());
            }

            return $response;
        }
    }

    /** Descarga la imagen ya generada (URL del proveedor o data: URI). */
    protected function download(string $url): string
    {
        if (str_starts_with($url, 'data:')) {
            $bytes = base64_decode(Str::after($url, ','), true);
            if ($bytes === false) {
                throw new ImageGenerationException('La imagen recibida no se puede leer.');
            }

            return $bytes;
        }

        return $this->send(fn () => Http::timeout($this->timeout)->get($url))->body();
    }

    private function wait(int $attempt, ?string $retryAfter, string $reason): void
    {
        $seconds = is_numeric($retryAfter) ? max(1, min(120, (int) $retryAfter)) : 2 ** $attempt;
        if ($this->onRetry) {
            ($this->onRetry)($attempt, $seconds, $reason);
        }
        Sleep::for($seconds)->seconds();
    }

    private function errorMessage(Response $response): string
    {
        $detail = $response->json('error.message') ?? $response->json('detail') ?? $response->json('error') ?? $response->body();
        if (! is_string($detail)) {
            $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
        }

        return $this->redact('HTTP '.$response->status().': '.Str::limit(trim((string) $detail), 300));
    }

    /** Nunca la clave en un mensaje (ni en el log). */
    protected function redact(string $text): string
    {
        return $this->key ? str_replace($this->key, '[clave]', $text) : $text;
    }
}
