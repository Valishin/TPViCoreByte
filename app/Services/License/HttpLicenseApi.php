<?php

namespace App\Services\License;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** icorebyte.com: POST /activar y /renovar (docs/licencias-icorebyte.md §5). */
final class HttpLicenseApi implements LicenseApi
{
    public function __construct(private readonly string $baseUrl) {}

    public function activate(array $payload): array
    {
        $data = $this->call(fn (PendingRequest $http) => $http->post($this->baseUrl.'/activar', $payload));
        foreach (['token', 'secreto', 'licencia', 'ahora'] as $field) {
            if (! is_string($data[$field] ?? null)) {
                throw new LicenseServerError('sin_conexion', 'Respuesta del servidor de licencias incompleta.');
            }
        }

        return $data;
    }

    public function renew(string $token, array $payload): array
    {
        $data = $this->call(fn (PendingRequest $http) => $http->withToken($token)->post($this->baseUrl.'/renovar', $payload));
        if (! is_string($data['licencia'] ?? null) || ! is_string($data['ahora'] ?? null)) {
            throw new LicenseServerError('sin_conexion', 'Respuesta del servidor de licencias incompleta.');
        }

        return $data;
    }

    /** @param callable(PendingRequest): Response $send */
    private function call(callable $send): array
    {
        try {
            $response = $send(Http::acceptJson()->asJson()->timeout((int) config('licencia.timeout'))->connectTimeout(10));
        } catch (ConnectionException) {
            throw new LicenseServerError('sin_conexion', 'Sin conexión con el servidor de licencias.');
        }
        if ($response->successful()) {
            $json = $response->json();
            if (! is_array($json)) {
                throw new LicenseServerError('sin_conexion', 'Respuesta del servidor de licencias no válida.');
            }

            return $json;
        }
        $code = $response->clientError() ? (string) ($response->json('error') ?: 'http_'.$response->status()) : 'sin_conexion';
        if ($response->status() === 401) {
            $code = 'token_no_valido';
        } elseif ($response->status() === 410) {
            $code = 'licencia_de_baja';
        }
        $message = $response->clientError() && is_string($response->json('mensaje'))
            ? $response->json('mensaje') : 'El servidor de licencias ha respondido '.$response->status().'.';

        throw new LicenseServerError(substr($code, 0, 30), $message);
    }
}
