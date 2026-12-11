<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductImageFields;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /** Foto elegida de la biblioteca: se copia a las fotos del producto al guardar. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProductImageFields::applyLibraryImage($data);
    }
}
