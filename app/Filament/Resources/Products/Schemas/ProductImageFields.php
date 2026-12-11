<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Category;
use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\ProductImage;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Foto del producto: subir la propia o elegirla de la biblioteca de imágenes (con sugerencias
 * por el nombre). La de la biblioteca se copia a las fotos del producto al guardar
 * (applyLibraryImage), nunca se enlaza.
 */
class ProductImageFields
{
    public static function section(): Section
    {
        return Section::make('Foto')->columns(2)->schema([
            // Se recorta cuadrada y se guarda en WebP de 400 px (ProductImage). Cambiarla o
            // quitarla borra el archivo anterior al guardar.
            FileUpload::make('image_path')->label('Subir mi propia foto')
                ->image()->disk('public')->directory(ProductImage::DIRECTORY)->visibility('public')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                ->imagePreviewHeight('160')
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => app(ProductImage::class)->store($file))
                ->live()
                ->afterStateUpdated(function (Set $set) {
                    // Foto propia (o quitada): ya no viene de la biblioteca.
                    $set('image_library_id', null);
                    $set('image_library_auto', false);
                })
                ->helperText('Opcional. JPG, PNG o WebP de hasta 10 MB: se recorta cuadrada por el centro y se reduce a 400 px. '
                    .'Se ve en la pantalla de pedido si en Ajustes del local → Pantalla de pedido hay un estilo con foto.'),
            Group::make([
                View::make('filament.forms.image-library-proposal')
                    ->viewData(fn (Get $get, string $operation) => self::proposalData($get, $operation))
                    ->visible(fn (Get $get) => self::pending($get)),
                Actions::make([self::pickAction(), self::dropAction()])->key('image-library'),
            ])->visible(fn () => app(ImageLibrary::class)->entries() !== []),
            Hidden::make('image_library_id'),
            Hidden::make('image_library_auto')->default(false)->dehydrated(false),
        ]);
    }

    /** Al escribir el nombre (o cambiar la categoría) de un producto nuevo: propone la foto si está muy clara. */
    public static function autoPropose(Get $get, Set $set, string $operation): void
    {
        if ($operation !== 'create' || filled($get('image_path'))) {
            return;
        }
        if (filled($get('image_library_id')) && ! $get('image_library_auto')) {
            return; // la eligió el usuario: no se toca
        }
        $entry = app(ImageLibrary::class)->best((string) $get('name'), self::categoryName($get('category_id')));
        $set('image_library_id', $entry['id'] ?? null);
        $set('image_library_auto', $entry !== null);
    }

    /** Antes de guardar: si la foto viene de la biblioteca y aún no está copiada, se copia. */
    public static function applyLibraryImage(array $data): array
    {
        if (blank($data['image_path'] ?? null) && filled($data['image_library_id'] ?? null)) {
            try {
                $data['image_path'] = app(ImageLibrary::class)->copyToProduct($data['image_library_id']);
            } catch (RuntimeException $e) {
                $data['image_library_id'] = null;
                Notification::make()->warning()->title($e->getMessage())->send();
            }
        } elseif (blank($data['image_path'] ?? null)) {
            $data['image_library_id'] = null;
        }

        return $data;
    }

    private static function pickAction(): Action
    {
        return Action::make('pickLibraryImage')
            ->label('Seleccionar imagen')
            ->icon('heroicon-o-photo')
            ->color('gray')
            ->modalHeading('Biblioteca de imágenes')
            ->modalDescription('Fotos de platos y bebidas que vienen con la TPV. La que elijas se copia a la foto del producto.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Usar esta imagen')
            ->fillForm(fn (Get $get) => ['library_id' => $get('image_library_id')])
            ->schema(fn ($livewire) => [
                ViewField::make('library_id')->hiddenLabel()
                    ->required()->validationMessages(['required' => 'Elige una imagen.'])
                    ->view('filament.forms.image-library-picker')
                    ->viewData(self::pickerData(
                        (string) data_get($livewire, 'data.name', ''),
                        self::categoryName(data_get($livewire, 'data.category_id')),
                    )),
            ])
            ->action(function (array $data, Set $set) {
                $set('image_path', null);
                $set('image_library_id', $data['library_id']);
                $set('image_library_auto', false);
            });
    }

    private static function dropAction(): Action
    {
        return Action::make('dropLibraryImage')
            ->label('Quitar')
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->link()
            ->visible(fn (Get $get) => self::pending($get))
            ->action(function (Set $set) {
                $set('image_library_id', null);
                $set('image_library_auto', false);
            });
    }

    /** Hay una imagen de la biblioteca elegida o propuesta que aún no es la foto del producto. */
    private static function pending(Get $get): bool
    {
        return blank($get('image_path')) && filled($get('image_library_id'));
    }

    private static function proposalData(Get $get, string $operation): array
    {
        $entry = app(ImageLibrary::class)->find($get('image_library_id'));

        return [
            'entry' => $entry,
            'url' => $entry ? ImageLibrary::url($entry) : null,
            'auto' => (bool) $get('image_library_auto'),
            'saveLabel' => $operation === 'create' ? 'Crear' : 'Guardar cambios',
        ];
    }

    public static function pickerData(string $name, ?string $categoryName): array
    {
        $library = app(ImageLibrary::class);
        $entries = $library->entries();

        return [
            'query' => trim($name),
            'suggested' => array_map(fn (array $s) => [
                'id' => $s['entry']['id'],
                'name' => $s['entry']['name'],
                'url' => ImageLibrary::url($s['entry']),
            ], $library->suggest($name, $categoryName, 6)),
            'items' => array_map(fn (array $e) => [
                'id' => $e['id'],
                'name' => $e['name'],
                'category' => $e['category'],
                'url' => ImageLibrary::url($e),
                'haystack' => ImageLibrary::searchText($e),
            ], $entries),
            'categories' => collect(ImageLibrary::CATEGORIES)
                ->filter(fn ($c, string $key) => in_array($key, array_column($entries, 'category'), true))
                ->map(fn (array $c) => $c[0])->all(),
        ];
    }

    private static function categoryName(mixed $categoryId): ?string
    {
        return filled($categoryId) ? Category::query()->whereKey($categoryId)->value('name') : null;
    }
}
