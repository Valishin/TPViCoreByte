<?php

namespace App\Filament\Resources\Rooms\RelationManagers;

use App\Enums\TableShape;
use App\Enums\TableStatus;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\Table as DiningTable;
use App\Services\Floor\FloorPlanService;
use App\Support\FloorGeometry;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Mesas de la sala. El estado (libre/ocupada) NO se edita aquí: lo gestiona
 * el TPV (OrderService). "Activa" pone la mesa fuera de servicio.
 */
class TablesRelationManager extends RelationManager
{
    protected static string $relationship = 'tables';

    protected static ?string $title = 'Mesas';

    protected static ?string $modelLabel = 'mesa';

    protected static ?string $pluralModelLabel = 'mesas';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            // Único en todo el local («t1» y «T1 » cuentan como el mismo).
            TextInput::make('name')->label('Nombre o número')->required()->maxLength(50)
                ->rule(fn (?DiningTable $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    if (FloorGeometry::nameTaken((string) $value, $record?->id)) {
                        $fail('Ya hay otra mesa con ese número en el local.');
                    }
                }),
            TextInput::make('seats')->label('Plazas')->numeric()->integer()->minValue(1)->default(4)->required(),
            ToggleButtons::make('shape')->label('Forma')->options(TableShape::class)->default(TableShape::Square)->inline()->required(),
            Toggle::make('is_active')->label('Activa')->default(true)->inline(false)
                ->helperText('Desactívala para ponerla fuera de servicio.')
                ->rule(fn (?DiningTable $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    if ($record && ! $value && $record->openOrders()->exists()) {
                        $fail(str_replace(':name', $record->name, DiningTable::OPEN_ORDER_MESSAGE));
                    }
                }),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Mesa')->searchable()->sortable(),
                TextColumn::make('seats')->label('Plazas')->alignEnd(),
                TextColumn::make('shape')->label('Forma'),
                TextColumn::make('status')->label('Ahora')->badge()
                    ->color(fn (TableStatus $state) => match ($state) {
                        TableStatus::Free => 'success',
                        TableStatus::Occupied => 'warning',
                        TableStatus::BillRequested => 'info',
                        TableStatus::OutOfService => 'gray',
                    }),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            // Las mesas nuevas se crean en el diseñador; aquí, cambios rápidos.
            ->description('Cambios rápidos (número, plazas, activa). Para añadir mesas o colocarlas: «Diseñar sala».')
            ->headerActions([
                Action::make('design')->label('Diseñar sala')->icon('heroicon-o-squares-2x2')
                    ->url(fn () => RoomResource::getUrl('design', ['record' => $this->getOwnerRecord()])),
            ])
            ->recordActions([
                EditAction::make(),
                // Sin historial se borra; con historial se retira (sale de la caja, los informes la siguen viendo).
                DeleteAction::make()
                    ->label(fn (DiningTable $record) => $record->hasHistory() ? 'Retirar' : 'Borrar')
                    ->modalDescription(fn (DiningTable $record) => $record->hasHistory()
                        ? 'Tiene historial: no se borra, se retira. Deja de salir en caja y su número queda libre; se puede reactivar.'
                        : null)
                    ->disabled(fn (DiningTable $record) => $record->isInUse())
                    ->tooltip(fn (DiningTable $record) => $record->isInUse() ? 'Tiene un pedido abierto: no se puede quitar' : null)
                    ->using(function (DiningTable $record) {
                        app(FloorPlanService::class)->remove($record, auth()->user());

                        return true;
                    }),
            ]);
    }
}
