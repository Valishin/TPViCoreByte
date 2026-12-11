<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Usuarios de DESARROLLO para entrar en /admin (email + contraseña) y en la caja (PIN 0000 / 9999).
 *
 * Solo en APP_ENV=local o testing (lista cerrada: ni production ni ningún otro entorno) y, fuera de
 * las pruebas, solo con DEV_ADMIN_PASSWORD en el .env (sin contraseña por defecto). En los equipos
 * APP_ENV=production lo fijan la imagen (Dockerfile) y el .env de install.sh, y ni install.sh
 * (db:seed en modo demo) ni tpv-update (solo migrate) pueden crearlos.
 */
class AdminUserSeeder extends Seeder
{
    /** Entornos donde se crean. */
    public const ENVIRONMENTS = ['local', 'testing'];

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            $this->command?->warn('AdminUserSeeder omitido: solo en desarrollo (APP_ENV=local).');

            return;
        }
        $password = env('DEV_ADMIN_PASSWORD') ?: (app()->environment('testing') ? 'admin1234' : null);
        if (! $password) {
            $this->command?->warn('AdminUserSeeder omitido: falta DEV_ADMIN_PASSWORD en el .env.');

            return;
        }

        User::updateOrCreate(
            ['email' => env('DEV_ADMIN_EMAIL', 'admin@tpv.test')],
            [
                'name' => 'Admin (desarrollo)',
                'role' => UserRole::Admin,
                'password' => $password,
                'pin' => '0000',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        User::updateOrCreate(
            ['email' => 'encargado@tpv.test'],
            [
                'name' => 'Encargado (desarrollo)',
                'role' => UserRole::Manager,
                'password' => $password,
                'pin' => '9999',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}
