<?php

namespace App\Services\License;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/**
 * Servidor de licencias simulado, en este mismo equipo, para probar mientras icorebyte.com no está
 * listo (TPV_LICENCIA_URL=simulada). Hace lo mismo que el de verdad (docs/licencias-icorebyte.md):
 * activa con un código, renueva y firma con su propia clave Ed25519, que solo se acepta en demo,
 * pruebas y desarrollo (LicenseKeys). Se maneja con «php artisan tpv:licencia:simulada».
 * Estado en storage/app/private/licencia-simulada/ (no es de ningún cliente).
 */
final class SimulatedLicenseServer implements LicenseApi
{
    public const KID = 'simulada';

    public const DEFAULTS = [
        'estado' => 'activa', 'mensaje' => null, 'modo' => 'observar', 'dias_aviso' => 3, 'dias_caducidad' => 14,
        'horas_renovacion' => 4, 'max_dias_codigo' => 30, 'caido' => false, 'serie' => 0, 'equipo' => null,
        'token_hash' => null, 'huella' => null, 'ultima_conexion' => null, 'version' => null, 'modulos' => null,
        'cliente' => ['nombre' => 'Cliente simulado', 'nif' => 'B00000000', 'local' => 'Local simulado'],
    ];

    public static function dir(): string
    {
        return storage_path('app/private/licencia-simulada');
    }

    public static function publicKey(): string
    {
        return self::keys()['public'];
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        $file = self::dir().'/estado.json';
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return array_merge(self::DEFAULTS, is_array($state) ? $state : []);
    }

    /** @param array<string, mixed> $changes */
    public static function update(array $changes): array
    {
        $state = array_merge(self::state(), $changes);
        File::ensureDirectoryExists(self::dir());
        File::put(self::dir().'/estado.json', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");

        return $state;
    }

    public static function reset(): void
    {
        File::deleteDirectory(self::dir());
    }

    public function activate(array $payload): array
    {
        $this->down();
        $code = strtoupper(str_replace(['-', ' '], '', (string) ($payload['codigo'] ?? '')));
        if (! preg_match('/^[0-9A-HJKMNP-TV-Z]{12}$/', $code)) {
            throw new LicenseServerError('codigo_no_valido', 'El código de activación no es válido (12 caracteres).');
        }
        $token = SignedLicense::b64encode(random_bytes(32));
        $secret = random_bytes(32);
        self::update([
            'equipo' => $payload['equipo_id'] ?? null, 'token_hash' => hash('sha256', $token),
            'secreto' => base64_encode($secret), 'huella' => $payload['huella'] ?? null, 'version' => $payload['version'] ?? null,
        ]);

        return ['token' => $token, 'secreto' => base64_encode($secret), 'licencia' => $this->issue(), 'ahora' => self::now()];
    }

    public function renew(string $token, array $payload): array
    {
        $this->down();
        $state = self::state();
        if ($state['token_hash'] === null || ! hash_equals($state['token_hash'], hash('sha256', $token)) || $state['equipo'] !== ($payload['equipo_id'] ?? null)) {
            throw new LicenseServerError('token_no_valido', 'Equipo no reconocido por el servidor de licencias (simulado).');
        }
        self::update(['ultima_conexion' => self::now(), 'version' => $payload['version'] ?? null, 'huella' => $payload['huella'] ?? null,
            'ultima_peticion' => $payload]);

        return ['licencia' => $this->issue(), 'ahora' => self::now()];
    }

    private function down(): void
    {
        if (self::state()['caido']) {
            throw new LicenseServerError('sin_conexion', 'Sin conexión con el servidor de licencias (simulado caído).');
        }
    }

    private function issue(): string
    {
        $state = self::state();
        $serie = (int) $state['serie'] + 1;
        self::update(['serie' => $serie]);
        $now = CarbonImmutable::now('UTC');
        $data = [
            'v' => 1, 'kid' => self::KID, 'equipo' => $state['equipo'], 'serie' => $serie, 'emitida' => self::format($now),
            'estado' => $state['estado'], 'mensaje' => $state['mensaje'], 'modo' => $state['modo'],
            'aviso_desde' => self::format($now->addDays((int) $state['dias_aviso'])),
            'caduca' => self::format($now->addDays((int) $state['dias_caducidad'])),
            'renovar_cada' => (int) $state['horas_renovacion'], 'max_dias_codigo' => (int) $state['max_dias_codigo'],
            'cliente' => $state['cliente'], 'soporte' => null,
        ];
        if (is_array($state['modulos'])) {
            $data['modulos'] = $state['modulos'];
        }

        return LicenseSigner::sign($data, self::keys()['secret']);
    }

    /** @return array{public: string, secret: string} */
    private static function keys(): array
    {
        $file = self::dir().'/clave';
        $stored = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($stored) && isset($stored['public'], $stored['secret'])) {
            return ['public' => $stored['public'], 'secret' => (string) base64_decode($stored['secret'], true)];
        }
        $pair = LicenseSigner::keypair();
        File::ensureDirectoryExists(self::dir());
        File::put($file, json_encode(['public' => $pair['public'], 'secret' => base64_encode($pair['secret'])])."\n");
        chmod($file, 0600);

        return $pair;
    }

    private static function now(): string
    {
        return self::format(CarbonImmutable::now('UTC'));
    }

    private static function format(CarbonImmutable $t): string
    {
        return $t->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Un código de activación bien formado, para la ayuda del comando. */
    public static function sampleCode(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= $alphabet[random_int(0, 31)];
        }

        return implode('-', str_split($code, 4));
    }
}
