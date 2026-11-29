<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Filament\Resources\Rooms\RoomResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRoom extends EditRecord
{
    protected static string $resource = RoomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn () => ! $this->getRecord()->canBeDeleted())
                ->tooltip(fn () => $this->getRecord()->canBeDeleted() ? null : 'Tiene mesas: solo se borran salas vacías.'),
        ];
    }
}
