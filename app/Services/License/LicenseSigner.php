<?php

namespace App\Services\License;

/**
 * Firma licencias como lo hace icorebyte.com (docs/licencias-icorebyte.md §3). En la TPV solo la
 * usan el servidor simulado y los tests: la clave privada de verdad nunca está en un equipo.
 */
final class LicenseSigner
{
    /** @param array<string, mixed> $data */
    public static function sign(array $data, string $secretKey): string
    {
        $body = 'L1.'.SignedLicense::b64encode((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $body.'.'.SignedLicense::b64encode(sodium_crypto_sign_detached($body, $secretKey));
    }

    /** @return array{public: string, secret: string} public en base64 (como en config/licencia.php), secret en binario */
    public static function keypair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return ['public' => base64_encode(sodium_crypto_sign_publickey($pair)), 'secret' => sodium_crypto_sign_secretkey($pair)];
    }
}
