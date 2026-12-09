<?php

namespace App\Services\License;

/** El servidor de licencias: icorebyte.com (HttpLicenseApi) o el simulado (SimulatedLicenseServer). */
interface LicenseApi
{
    /**
     * @param  array<string, mixed>  $payload  docs/licencias-icorebyte.md §5.1
     * @return array{token: string, secreto: string, licencia: string, ahora: string}
     *
     * @throws LicenseServerError
     */
    public function activate(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload  docs/licencias-icorebyte.md §5.2
     * @return array{licencia: string, ahora: string}
     *
     * @throws LicenseServerError
     */
    public function renew(string $token, array $payload): array;
}
