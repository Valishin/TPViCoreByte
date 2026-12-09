<?php

namespace App\Services\License;

use Carbon\CarbonImmutable;

/**
 * Una licencia firmada: «L1.<datos>.<firma>» (contrato: docs/licencias-icorebyte.md §3).
 * Solo se construye verificada: firma Ed25519 con una clave conocida y para este equipo.
 */
final class SignedLicense
{
    public const STATES = ['activa', 'aviso_impago', 'bloqueada'];

    /** @param array<string, mixed> $data */
    private function __construct(public readonly string $text, public readonly array $data) {}

    /**
     * @param  array<string, string>  $keys  kid => clave pública en base64
     *
     * @throws InvalidLicense
     */
    public static function verify(string $text, array $keys, string $equipment): self
    {
        $parts = explode('.', trim($text));
        if (count($parts) !== 3 || $parts[0] !== 'L1') {
            throw new InvalidLicense('formato', 'La licencia no tiene el formato L1.');
        }
        $json = self::b64decode($parts[1]);
        $signature = self::b64decode($parts[2]);
        $data = $json === null ? null : json_decode($json, true);
        if (! is_array($data) || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new InvalidLicense('formato', 'La licencia está dañada.');
        }
        $kid = (string) ($data['kid'] ?? '');
        $key = isset($keys[$kid]) ? base64_decode($keys[$kid], true) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidLicense('clave', "La licencia está firmada con una clave que este equipo no conoce ({$kid}).");
        }
        if (! sodium_crypto_sign_verify_detached($signature, 'L1.'.$parts[1], $key)) {
            throw new InvalidLicense('firma', 'La firma de la licencia no es válida.');
        }
        if (($data['v'] ?? null) !== 1) {
            throw new InvalidLicense('formato', 'Versión de licencia desconocida.');
        }
        if (($data['equipo'] ?? null) !== $equipment) {
            throw new InvalidLicense('equipo', 'La licencia es de otro equipo ('.($data['equipo'] ?? '?').').');
        }
        foreach (['serie', 'emitida', 'estado', 'modo', 'aviso_desde', 'caduca', 'renovar_cada'] as $field) {
            if (! array_key_exists($field, $data)) {
                throw new InvalidLicense('formato', "A la licencia le falta «{$field}».");
            }
        }
        if (! in_array($data['estado'], self::STATES, true) || ! in_array($data['modo'], ['observar', 'aplicar'], true)
            || ! is_int($data['serie']) || ! is_int($data['renovar_cada']) || $data['renovar_cada'] < 1) {
            throw new InvalidLicense('formato', 'La licencia trae valores no válidos.');
        }
        foreach (['emitida', 'aviso_desde', 'caduca'] as $field) {
            if (! is_string($data[$field]) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $data[$field])) {
                throw new InvalidLicense('formato', "Fecha no válida en «{$field}».");
            }
        }

        return new self(trim($text), $data);
    }

    public function serie(): int
    {
        return $this->data['serie'];
    }

    public function state(): string
    {
        return $this->data['estado'];
    }

    public function mode(): string
    {
        return $this->data['modo'];
    }

    public function message(): ?string
    {
        $m = $this->data['mensaje'] ?? null;

        return is_string($m) && trim($m) !== '' ? trim($m) : null;
    }

    public function issuedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->data['emitida']);
    }

    public function warnFrom(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->data['aviso_desde']);
    }

    public function expiresAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->data['caduca']);
    }

    public function renewHours(): int
    {
        return $this->data['renovar_cada'];
    }

    /** @return array{nombre?: string, nif?: string, local?: string} */
    public function customer(): array
    {
        return is_array($this->data['cliente'] ?? null) ? $this->data['cliente'] : [];
    }

    /** @return array<string, string>|null */
    public function support(): ?array
    {
        return is_array($this->data['soporte'] ?? null) ? array_filter($this->data['soporte'], 'is_string') : null;
    }

    /** @return list<string>|null null: la licencia no dice nada de módulos */
    public function modules(): ?array
    {
        return is_array($this->data['modulos'] ?? null) ? array_values(array_filter($this->data['modulos'], 'is_string')) : null;
    }

    public static function b64encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function b64decode(string $text): ?string
    {
        if ($text === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $text)) {
            return null;
        }
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }
}
