<?php

namespace App\Filament\Resources\Rooms\Tables;

use App\Filament\Resources\Rooms\RoomResource;
use App\Models\Room;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RoomsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('Sala')->searchable(),
                TextColumn::make('kind')->label('Tipo'),
                TextColumn::make('tables_count')->label('Mesas')->counts('tables')->alignEnd(),
                TextColumn::make('tables_sum_seats')->label('Plazas')->sum('tables', 'seats')->alignEnd(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->recordActions([
                Action::make('design')->label('Diseñar')->icon('heroicon-o-squares-2x2')
                    ->url(fn (Room $record) => RoomResource::getUrl('design', ['record' => $record])),
                EditAction::make(),
                // Solo salas sin mesas (tampoco retiradas: guardan historial).
                DeleteAction::make()
                    ->disabled(fn (Room $record) => ! $record->canBeDeleted())
                    ->tooltip(fn (Room $record) => $record->canBeDeleted() ? null : 'Tiene mesas: solo se borran salas vacías. Desactívala si no la usas.'),
            ]);
    }
}
