<?php

namespace App\Filament\Resources\Rooms\RelationManagers;

use App\Models\Table as DiningTable;
use App\Services\Floor\FloorPlanService;
use App\Support\FloorGeometry;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Mesas retiradas: tenían historial y se quitaron del diseño. No salen en caja
 * ni en el diseñador, pero los tickets e informes las siguen encontrando.
 * «Reactivar» la devuelve al diseñador en un hueco libre.
 */
class RetiredTablesRelationManager extends RelationManager
{
    protected static string $relationship = 'retiredTables';

    protected static ?string $title = 'Mesas retiradas';

    protected static ?string $modelLabel = 'mesa retirada';

    protected static ?string $pluralModelLabel = 'mesas retiradas';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->retiredTables()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Mesa'),
                TextColumn::make('seats')->label('Plazas')->alignEnd(),
                TextColumn::make('shape')->label('Forma'),
                TextColumn::make('retired_at')->label('Retirada')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('reactivate')->label('Reactivar')->icon('heroicon-o-arrow-uturn-left')
                    ->modalHeading(fn (DiningTable $record) => "Reactivar la mesa {$record->name}")
                    ->modalDescription('Vuelve al diseñador en un hueco libre de la sala.')
                    ->modalSubmitActionLabel('Reactivar')
                    ->schema(fn (DiningTable $record) => FloorGeometry::nameTaken($record->name, $record->id) ? [
                        TextInput::make('name')->label("El número «{$record->name}» ya lo usa otra mesa: nuevo número")
                            ->required()->maxLength(50)->default(FloorGeometry::nextName()),
                    ] : [])
                    ->action(function (DiningTable $record, array $data, Action $action) {
                        try {
                            app(FloorPlanService::class)->reactivate($record, $data['name'] ?? null, auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title("Mesa {$record->fresh()->name} reactivada")->send();
                    }),
            ]);
    }
}
