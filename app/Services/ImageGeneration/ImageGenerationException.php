<?php

namespace App\Services\ImageGeneration;

use RuntimeException;

class ImageGenerationException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    /** Clave mala o sin permiso: no tiene sentido seguir con las demás. */
    public function isAuthError(): bool
    {
        return in_array($this->status, [401, 403], true);
    }
}
