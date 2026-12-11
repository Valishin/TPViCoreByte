<?php

namespace App\Services\ImageGeneration;

/** FLUX en fal: POST https://fal.run/{modelo} (síncrono), devuelve la URL de la imagen. */
class FalImageGenerator extends ImageGenerator
{
    public function provider(): string
    {
        return 'fal';
    }

    protected function request(string $prompt): string
    {
        $response = $this->send(fn () => $this->http()
            ->withHeaders(['Authorization' => 'Key '.$this->key])
            ->post("{$this->config['url']}/{$this->model}", [
                'prompt' => $prompt,
                'image_size' => ['width' => $this->width, 'height' => $this->height],
                'num_images' => 1,
                'output_format' => 'png',
            ]));
        $url = $response->json('images.0.url');
        if (! is_string($url) || $url === '') {
            throw new ImageGenerationException('fal no ha devuelto ninguna imagen.');
        }

        return $this->download($url);
    }
}
