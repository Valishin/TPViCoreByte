<?php

namespace Tests\Feature\License;

use App\Models\LicenseState;
use App\Services\License\LicenseSigner;
use App\Support\EquipmentId;
use Carbon\CarbonImmutable;
use Tests\Feature\Pos\PosTestCase;

/** Licencias con una clave de prueba («test») y servidor por HTTP simulado con Http::fake. */
abstract class LicenseTestCase extends PosTestCase
{
    protected string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();
        $pair = LicenseSigner::keypair();
        $this->secretKey = $pair['secret'];
        config(['licencia.mode' => 'observar', 'licencia.url' => 'https://licencias.test/api/tpv/v1', 'licencia.keys' => ['test' => $pair['public']],
            'tpv.install_mode' => 'cliente']);
    }

    /** @param array<string, mixed> $over */
    protected function license(array $over = []): string
    {
        $now = CarbonImmutable::now('UTC');
        $key = $over['_key'] ?? $this->secretKey;
        unset($over['_key']);

        return LicenseSigner::sign(array_merge([
            'v' => 1, 'kid' => 'test', 'equipo' => EquipmentId::get(), 'serie' => 5, 'emitida' => $now->format('Y-m-d\TH:i:s\Z'),
            'estado' => 'activa', 'mensaje' => null, 'modo' => 'observar',
            'aviso_desde' => $now->addDays(3)->format('Y-m-d\TH:i:s\Z'), 'caduca' => $now->addDays(14)->format('Y-m-d\TH:i:s\Z'),
            'renovar_cada' => 4, 'max_dias_codigo' => 30, 'cliente' => ['nombre' => 'Carnicería Pepe S.L.', 'nif' => 'B12345678', 'local' => 'Carnicería Pepe'],
            'soporte' => null,
        ], $over), $key);
    }

    /** Equipo ya activado con esa licencia. */
    protected function activated(string $license, array $over = []): LicenseState
    {
        $state = LicenseState::current();
        $state->fill(array_merge(['license' => $license, 'serie' => 5, 'token' => 'token-del-equipo', 'secret' => base64_encode(str_repeat('s', 32)),
            'activated_at' => now(), 'last_success_at' => now(), 'next_attempt_at' => now()->addHours(4)], $over))->save();

        return $state;
    }
}
