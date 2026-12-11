<?php

namespace App\Services\ImageGeneration;

use Illuminate\Support\Sleep;

/**
 * FLUX en Replicate: POST /v1/models/{modelo}/predictions con «Prefer: wait»; si aún no ha
 * terminado, se consulta cada 2 s hasta el plazo.
 */
class ReplicateImageGenerator extends ImageGenerator
{
    public function provider(): string
    {
        return 'replicate';
    }

    protected function request(string $prompt): string
    {
        $prediction = $this->send(fn () => $this->http()->withToken((string) $this->key)
            ->withHeaders(['Prefer' => 'wait=60'])
            ->post("{$this->config['url']}/models/{$this->model}/predictions", ['input' => [
                'prompt' => $prompt,
                'aspect_ratio' => $this->aspectRatio(),
                'output_format' => 'png',
            ]]))->json();

        $deadline = time() + $this->timeout;
        while (in_array($prediction['status'] ?? null, ['starting', 'processing'], true)) {
            if (time() > $deadline || empty($prediction['urls']['get'])) {
                throw new ImageGenerationException('Replicate no ha terminado a tiempo.');
            }
            Sleep::for(2)->seconds();
            $prediction = $this->send(fn () => $this->http()->withToken((string) $this->key)->get($prediction['urls']['get']))->json();
        }
        if (($prediction['status'] ?? null) !== 'succeeded') {
            $error = is_string($prediction['error'] ?? null) ? $prediction['error'] : ($prediction['status'] ?? 'sin respuesta');
            throw new ImageGenerationException($this->redact("Replicate: {$error}"));
        }
        $output = $prediction['output'] ?? null;
        $url = is_array($output) ? ($output[0] ?? null) : $output;
        if (! is_string($url) || $url === '') {
            throw new ImageGenerationException('Replicate no ha devuelto ninguna imagen.');
        }

        return $this->download($url);
    }

    private function aspectRatio(): string
    {
        [$a, $b] = [$this->width, $this->height];
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        $gcd = $a;

        return ($this->width / $gcd).':'.($this->height / $gcd);
    }
}
