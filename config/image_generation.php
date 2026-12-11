<?php

/*
| Generación de las fotos de la biblioteca de imágenes (tpv:image-library:generate). Es una
| herramienta del taller (el Mac), no de los equipos. Las claves van SOLO en el .env.
| Ver docs/biblioteca-imagenes.md.
*/
return [
    // openai | replicate | fal
    'provider' => env('IMAGE_GEN_PROVIDER', 'openai'),

    // Vacío: el de cada proveedor según la calidad (ver «models»).
    'model' => env('IMAGE_GEN_MODEL'),

    // low | medium | high
    'quality' => env('IMAGE_GEN_QUALITY', 'medium'),

    'size' => env('IMAGE_GEN_SIZE', '1024x1024'),

    // Carpeta de los originales (fuera del repositorio y de la imagen del equipo).
    'output' => storage_path('image-library-raw'),

    // Coste por imagen en USD para la estimación; vacío = la tabla de abajo (orientativa).
    'cost_per_image' => env('IMAGE_GEN_COST_PER_IMAGE'),

    'providers' => [
        'openai' => [
            'key' => env('IMAGE_GEN_OPENAI_KEY'),
            'key_env' => 'IMAGE_GEN_OPENAI_KEY',
            'url' => 'https://api.openai.com/v1/images/generations',
            'models' => ['low' => 'gpt-image-1', 'medium' => 'gpt-image-1', 'high' => 'gpt-image-1'],
            // USD por imagen cuadrada de 1024 px (precios públicos aproximados; revísalos).
            'costs' => ['low' => 0.011, 'medium' => 0.042, 'high' => 0.167],
        ],
        'replicate' => [
            'key' => env('IMAGE_GEN_REPLICATE_TOKEN'),
            'key_env' => 'IMAGE_GEN_REPLICATE_TOKEN',
            'url' => 'https://api.replicate.com/v1',
            'models' => ['low' => 'black-forest-labs/flux-schnell', 'medium' => 'black-forest-labs/flux-dev', 'high' => 'black-forest-labs/flux-1.1-pro'],
            'costs' => ['black-forest-labs/flux-schnell' => 0.003, 'black-forest-labs/flux-dev' => 0.025, 'black-forest-labs/flux-1.1-pro' => 0.04],
        ],
        'fal' => [
            'key' => env('IMAGE_GEN_FAL_KEY'),
            'key_env' => 'IMAGE_GEN_FAL_KEY',
            'url' => 'https://fal.run',
            'models' => ['low' => 'fal-ai/flux/schnell', 'medium' => 'fal-ai/flux/dev', 'high' => 'fal-ai/flux-pro/v1.1'],
            'costs' => ['fal-ai/flux/schnell' => 0.003, 'fal-ai/flux/dev' => 0.025, 'fal-ai/flux-pro/v1.1' => 0.04],
        ],
    ],

    // Reintentos ante 429 y 5xx: espera Retry-After o 2, 4, 8, 16, 32 s.
    'retries' => 5,
    'timeout' => 180,
];
