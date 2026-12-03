<?php

namespace App\Filament\Pages;

use App\Services\Verifactu\Verifactu;
use App\Support\SystemDeclaration;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** «Acerca de»: datos del sistema y declaración responsable (RRSIF 13.2; OM 15.3). Visible para todo el backoffice. */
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
            Action::make('declaration')->label('Declaración firmada (PDF)')->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn () => SystemDeclaration::signedFile('pdf') !== null)
                ->action(fn () => response()->download(SystemDeclaration::signedFile('pdf'), 'declaracion-responsable-'.Verifactu::system()['version'].'.pdf')),
        ];
    }

    /** @return array<string, mixed> */
    public function getViewData(): array
    {
        return SystemDeclaration::data();
    }
}
