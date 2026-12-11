<?php

namespace App\Filament\Pages;

use App\Support\AboutInfo;
use App\Support\Changelog;
use App\Support\LegalText;
use App\Support\SystemDeclaration;
use App\Support\ThirdPartyLicenses;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** «Acerca de»: lo mismo que en la caja (AboutInfo). Visible para todo el backoffice; solo lectura. */
class About extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 99;

    protected static ?string $navigationLabel = 'Acerca de';

    protected static ?string $title = 'Acerca de';

    protected static ?string $slug = 'acerca-de';

    protected string $view = 'filament.pages.about';

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('declaration')->label('Declaración responsable (PDF)')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->downloadDeclaration()),
        ];
    }

    public function downloadDeclaration(?string $version = null): StreamedResponse
    {
        $pdf = SystemDeclaration::pdf($version);
        abort_if($pdf === null, 404);

        return response()->streamDownload(fn () => print ($pdf), SystemDeclaration::filename($version), ['Content-Type' => 'application/pdf']);
    }

    public function downloadLicenses(): StreamedResponse
    {
        return response()->streamDownload(fn () => print (ThirdPartyLicenses::document()), 'licencias-de-terceros.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    public function getViewData(): array
    {
        try {
            $news = Changelog::forInstalled();
        } catch (InvalidArgumentException) {
            $news = null;   // un registro de cambios roto no impide ver el resto (tpv-publicar no lo deja pasar)
        }

        return AboutInfo::data() + ['news' => $news, 'licenses' => ThirdPartyLicenses::all(), 'licenses_html' => LegalText::html('licencias-terceros')];
    }
}
