<?php

namespace App\Services\License;

use RuntimeException;

/**
 * El servidor no ha dado una licencia. code: sin_conexion (red, DNS, TLS, 5xx, respuesta rara),
 * token_no_valido (401), licencia_de_baja (410), codigo_no_valido, equipo_en_otra_licencia,
 * demasiados_intentos… (los «error» del contrato).
 */
class LicenseServerError extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function isConnection(): bool
    {
        return $this->errorCode === 'sin_conexion';
    }
}
