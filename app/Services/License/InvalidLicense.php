<?php

namespace App\Services\License;

use RuntimeException;

/** Licencia que no se acepta: formato, clave, firma, equipo o serie. */
class InvalidLicense extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
