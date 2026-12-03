<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Fiscal\FiscalExportService;
use App\Support\AllowedInReadOnly;
use App\Support\FiscalQuarter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Exportación de datos fiscales (ZIP con CSV y PDF). Solo admin.
 * Debe seguir disponible en el futuro modo solo consulta.
 *
 * @property-read Schema $form
 */
#[AllowedInReadOnly]
class FiscalExport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBoxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Exportación fiscal';

    protected static ?string $title = 'Exportación fiscal';

    protected static ?string $slug = 'exportacion-fiscal';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $setting = Setting::query()->first();

        return $setting !== null && (bool) auth()->user()?->can('update', $setting); // solo admin
    }

    public function mount(): void
    {
        $this->form->fill([
            'year' => FiscalQuarter::defaultYear(),
            'from' => today()->startOfMonth()->toDateString(),
            'to' => today()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()
                ->description('Tickets (con líneas y desglose de IVA), rectificativos y cierres Z del periodo, en CSV (para la gestoría o una hoja de cálculo) y PDF, dentro de un ZIP.')
                ->columns(2)
                ->schema([
                    Select::make('year')->label('Año del trimestre')->options(fn () => $this->years())
                        ->native(false)->selectablePlaceholder(false)->live()->dehydrated(false),
                    Actions::make(array_map($this->quarterAction(...), [1, 2, 3, 4]))->label('Trimestre'),
                    DatePicker::make('from')->label('Desde')->required()->native(false)->displayFormat('d/m/Y')->live(),
                    DatePicker::make('to')->label('Hasta')->required()->native(false)->displayFormat('d/m/Y')->afterOrEqual('from')->live(),
                    Callout::make('Trimestre sin terminar: datos hasta hoy')->warning()->columnSpanFull()
                        ->visible(fn () => (bool) $this->selectedQuarter()?->isCurrent()),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('export')
                ->footer([Actions::make([
                    Action::make('export')->label('Descargar ZIP')->icon('heroicon-o-arrow-down-tray')->submit('export'),
                ])]),
        ]);
    }

    public function export()
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();

        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);

        $path = app(FiscalExportService::class)->export($from, $to);

        return response()->download($path, FiscalExportService::fileName($from, $to))->deleteFileAfterSend();
    }

    /** Botón "1T"…"4T": solo rellena el rango; se exporta con "Descargar ZIP", como siempre. */
    private function quarterAction(int $number): Action
    {
        $quarter = fn (): FiscalQuarter => new FiscalQuarter((int) ($this->data['year'] ?? FiscalQuarter::defaultYear()), $number);

        return Action::make("quarter{$number}")->label("{$number}T")
            ->color(fn () => $quarter()->is($this->selectedQuarter()) ? 'primary' : 'gray')
            ->disabled(fn () => $quarter()->isFuture())
            ->action(function () use ($quarter): void {
                $this->data['from'] = $quarter()->start()->toDateString();
                $this->data['to'] = $quarter()->exportEnd()->toDateString();
                $this->resetErrorBag();
            });
    }

    /** El trimestre al que equivale el rango elegido, se haya puesto con el botón o a mano. */
    private function selectedQuarter(): ?FiscalQuarter
    {
        if (blank($this->data['from'] ?? null) || blank($this->data['to'] ?? null)) {
            return null;
        }

        return FiscalQuarter::fromRange(Carbon::parse($this->data['from']), Carbon::parse($this->data['to']));
    }

    /** @return array<int, int> del año actual al del primer ticket (como mínimo, el anterior) */
    private function years(): array
    {
        $current = FiscalQuarter::current()->year;
        $first = min((int) (Ticket::query()->min('year') ?? $current), $current - 1);

        return array_combine(range($current, $first), range($current, $first));
    }
}
