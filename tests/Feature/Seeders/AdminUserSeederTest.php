<?php

namespace Tests\Feature\Seeders;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Los usuarios de desarrollo (email + DEV_ADMIN_PASSWORD) nunca se crean en un equipo. */
class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public static function notDevelopment(): array
    {
        return [['production'], ['staging'], ['demo'], ['pruebas']];
    }

    #[DataProvider('notDevelopment')]
    public function test_it_creates_nobody_outside_development(string $environment): void
    {
        $this->app['env'] = $environment;

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_demo_install_in_production_loads_the_demo_without_email_users(): void
    {
        // Lo que hace install.sh en modo demo: db:seed con APP_ENV=production.
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertGreaterThan(0, Product::count());              // la demo se carga
        $this->assertSame(0, User::whereNotNull('email')->count());  // nadie entra en /admin con email
        $this->assertFalse(User::where('email', 'encargado@tpv.test')->exists());
    }

    public function test_in_development_it_needs_the_password_from_env(): void
    {
        $this->app['env'] = 'local';
        $previous = getenv('DEV_ADMIN_PASSWORD');
        putenv('DEV_ADMIN_PASSWORD=');
        unset($_ENV['DEV_ADMIN_PASSWORD'], $_SERVER['DEV_ADMIN_PASSWORD']);

        try {
            $this->artisan('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true])->assertSuccessful();
            $this->assertSame(0, User::count());
        } finally {
            $previous === false ? putenv('DEV_ADMIN_PASSWORD') : putenv("DEV_ADMIN_PASSWORD={$previous}");
        }
    }

    public function test_in_tests_it_creates_the_admin_and_the_manager(): void
    {
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertTrue(User::where('email', 'encargado@tpv.test')->exists());
        $this->assertSame(2, User::count());
    }
}
