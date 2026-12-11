<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\LibraryImageAssigner;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->assignLibraryImagesAction(),
            CreateAction::make(),
        ];
    }

    /**
     * «Asignar imágenes sugeridas»: a cada producto sin foto, la imagen de la biblioteca que
     * mejor le va. Se revisa la lista antes de aplicar (se desmarcan las que no convencen).
     */
    private function assignLibraryImagesAction(): Action
    {
        return Action::make('assignLibraryImages')
            ->label('Asignar imágenes sugeridas')
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->visible(fn () => app(ImageLibrary::class)->entries() !== [])
            ->modalHeading('Asignar imágenes sugeridas a productos sin imagen')
            ->modalDescription('Revisa la lista y desmarca las que no te convenzan. Cada imagen se copia a la foto del producto; '
                .'luego la puedes cambiar en su ficha.')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Asignar las marcadas')
            ->schema(function () {
                ['proposals' => $proposals, 'without' => $without] = app(LibraryImageAssigner::class)->proposals();
                if ($proposals === []) {
                    return [Text::make($without > 0
                        ? "Ninguno de los {$without} productos sin foto tiene una imagen claramente parecida en la biblioteca. Elígela en su ficha → Foto → «Seleccionar imagen»."
                        : 'Todos los productos tienen ya foto.')];
                }
                $options = [];
                foreach ($proposals as ['product' => $product, 'entry' => $entry]) {
                    $options[$product->id] = sprintf(
                        '<span style="display:inline-flex;align-items:center;gap:.75rem"><img src="%s" width="48" height="48" alt="" loading="lazy" style="width:48px;height:48px;border-radius:.4rem;object-fit:cover"><span><strong>%s</strong> → %s</span></span>',
                        e(ImageLibrary::url($entry)), e($product->name), e($entry['name']),
                    );
                }

                return array_filter([
                    CheckboxList::make('products')->label(count($proposals).' productos con propuesta')
                        ->options($options)->allowHtml()->bulkToggleable()
                        ->default(array_keys($options)),
                    $without > 0 ? Text::make("Otros {$without} productos sin foto no tienen una imagen claramente parecida: elígela en su ficha.") : null,
                ]);
            })
            ->action(function (array $data) {
                $done = app(LibraryImageAssigner::class)->assign($data['products'] ?? []);
                Notification::make()->success()
                    ->title($done === 1 ? 'Foto asignada a 1 producto.' : "Fotos asignadas a {$done} productos.")
                    ->send();
            });
    }
}
