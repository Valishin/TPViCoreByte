<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\License\InvalidLicense;
use App\Services\License\LicenseRenewer;
use App\Services\License\LicenseServerError;
use App\Services\License\LicenseStatus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * /admin → Licencia (solo administrador): estado, «Comprobar ahora» y alta con el código de
 * iCOREBYTE. Fase L3: modo observar, nunca bloquea (docs/licencias.md).
 */
class License extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Licencia';

    protected static ?string $title = 'Licencia';

    protected static ?string $slug = 'licencia';

    public static function canAccess(): bool
    {
        $setting = Setting::query()->first();

        return config('licencia.mode') !== 'no' && $setting !== null && (bool) auth()->user()?->can('update', $setting);
    }

    public function content(Schema $schema): Schema
    {
        $s = LicenseStatus::summary();
        $license = $s['license'];
        $record = $s['record'];
        $customer = $license?->customer() ?? [];
        $color = match ($s['state']) {
            'activa' => 'success',
            'sin_activar', 'aviso_impago', 'sin_conexion' => 'warning',
            default => 'danger',
        };

        return $schema->components([
            Section::make('Estado')->columns(3)->schema([
                TextEntry::make('state')->label('Licencia')->badge()->color($color)->state(LicenseStatus::label($s['state']))
                    ->helperText('Modo observar: avisa, pero nunca bloquea la caja.'),
                TextEntry::make('equipment')->label('ID del equipo')->state($s['equipment'])->copyable()
                    ->helperText('El que pide iCOREBYTE por teléfono.'),
                TextEntry::make('customer')->label('Cliente y local')
                    ->state(trim(($customer['nombre'] ?? '—').(isset($customer['local']) ? ' · '.$customer['local'] : ''))),
                TextEntry::make('expires')->label('Caduca')->state($license ? LicenseStatus::date($license->expiresAt()) : '—')
                    ->helperText($license ? 'Aviso por falta de conexión desde el '.LicenseStatus::date($license->warnFrom()).'.' : null),
                TextEntry::make('provisional')->label('Provisional hasta')->visible($s['provisional_until'] !== null)
                    ->state($s['provisional_until'] ? LicenseStatus::date($s['provisional_until']) : '—'),
                TextEntry::make('message')->label('Mensaje de iCOREBYTE')->visible($license?->message() !== null)->state($license?->message()),
                TextEntry::make('last')->label('Última conexión correcta')->state($record?->last_success_at ? LicenseStatus::date($record->last_success_at) : 'Nunca'),
                TextEntry::make('next')->label('Próxima comprobación')->state($record?->next_attempt_at ? LicenseStatus::date($record->next_attempt_at) : '—'),
                TextEntry::make('error')->label('Último error')->visible($record?->last_error !== null)->color('danger')
                    ->state($record?->last_error)->helperText($record?->failures ? "{$record->failures} intento(s) seguidos sin conexión" : null),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $activated = LicenseStatus::summary()['record']?->token !== null;

        return [
            Action::make('check')->label('Comprobar ahora')->icon('heroicon-o-arrow-path')->visible($activated)
                ->action(function () {
                    $result = app(LicenseRenewer::class)->tick(force: true);
                    $ok = $result === 'renovada';
                    Notification::make()->title($ok ? 'Licencia comprobada con iCOREBYTE' : 'No se ha podido comprobar')
                        ->body($ok ? null : LicenseStatus::summary()['record']?->last_error)
                        ->{$ok ? 'success' : 'danger'}()->send();
                    $this->redirect(static::getUrl());
                }),
            Action::make('activate')->label($activated ? 'Volver a activar' : 'Activar')->icon('heroicon-o-key')->color($activated ? 'gray' : 'primary')
                ->modalHeading('Activar la licencia de este equipo')
                ->modalDescription('Escribe el código de activación que te ha dado iCOREBYTE (caduca a las 24 h y solo sirve una vez).')
                ->schema([TextInput::make('code')->label('Código de activación')->placeholder('XXXX-XXXX-XXXX')->required()->maxLength(20)])
                ->action(function (array $data) {
                    try {
                        app(LicenseRenewer::class)->activate($data['code'], auth()->user());
                    } catch (LicenseServerError|InvalidLicense $e) {
                        Notification::make()->title('No se ha podido activar')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }
                    Notification::make()->title('Licencia activada')->success()->send();
                    $this->redirect(static::getUrl());
                }),
        ];
    }
}
