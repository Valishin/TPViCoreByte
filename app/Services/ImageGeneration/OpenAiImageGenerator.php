<?php

namespace App\Services\ImageGeneration;

/** OpenAI (gpt-image): POST /v1/images/generations, la imagen llega en base64. */
class OpenAiImageGenerator extends ImageGenerator
{
    public function provider(): string
    {
        return 'openai';
    }

    protected function request(string $prompt): string
    {
        $response = $this->send(fn () => $this->http()->withToken((string) $this->key)->post($this->config['url'], [
            'model' => $this->model,
            'prompt' => $prompt,
            'size' => $this->size(),
            'quality' => $this->quality,
            'n' => 1,
            'output_format' => 'png',
        ]));
        $bytes = base64_decode((string) $response->json('data.0.b64_json'), true);
        if (! $bytes) {
            throw new ImageGenerationException('OpenAI no ha devuelto ninguna imagen.');
        }

        return $bytes;
    }
}
