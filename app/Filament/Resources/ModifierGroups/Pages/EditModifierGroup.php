<?php

namespace App\Filament\Resources\ModifierGroups\Pages;

use App\Filament\Resources\ModifierGroups\ModifierGroupResource;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Services\Catalog\ModifierGroupAssignments;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;

class EditModifierGroup extends EditRecord
{
    protected static string $resource = ModifierGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->applyToCategoriesAction(),
            DeleteAction::make(),
        ];
    }

    /** Asigna el grupo a varias categorías de golpe (solo añade; para quitarlo, se edita la categoría). */
    private function applyToCategoriesAction(): Action
    {
        $service = app(ModifierGroupAssignments::class);
        $covered = fn (Get $get) => $service->coveredDirectAssignments($this->getGroup(), array_map('intval', $get('categories') ?? []))->count();

        return Action::make('applyToCategories')->label('Aplicar a categorías…')->icon('heroicon-o-squares-plus')->color('gray')
            ->modalHeading(fn () => "Aplicar «{$this->getGroup()->name}» a categorías")
            ->modalDescription('Lo heredarán todos sus productos (salvo los de tipo menú y los que lo excluyan). Se añade al final de los grupos de cada categoría.')
            ->modalSubmitActionLabel('Aplicar')
            ->schema([
                CheckboxList::make('categories')->label('Categorías')->required()->live()->columns(2)
                    ->options(fn () => Category::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                    ->descriptions(fn () => $this->getGroup()->categories()->pluck('categories.id')->mapWithKeys(fn ($id) => [$id => 'Ya lo tiene'])->all()),
                Checkbox::make('remove_covered')->label('Quitar las asignaciones directas que ya cubre la categoría')->default(false)->live()
                    ->helperText(function (Get $get) use ($covered) {
                        $n = $covered($get);

                        return match (true) {
                            ! $get('categories') => 'Elige antes las categorías.',
                            $n === 0 => 'No hay ninguna que quitar.',
                            default => ($get('remove_covered') ? 'Se quitarán ' : 'Se quitarían ').$n.($n === 1 ? ' asignación directa' : ' asignaciones directas')
                                .' de productos de esas categorías (las que tienen el grupo excluido de la categoría se mantienen).',
                        };
                    }),
            ])
            ->action(function (array $data) use ($service) {
                $result = $service->applyToCategories($this->getGroup(), array_map('intval', $data['categories']), (bool) ($data['remove_covered'] ?? false));
                Notification::make()->success()
                    ->title($result['added'] === 1 ? 'Aplicado a 1 categoría' : "Aplicado a {$result['added']} categorías")
                    ->body($result['removed'] ? "Quitadas {$result['removed']} asignaciones directas que ya cubre la categoría." : null)
                    ->send();
                $this->refreshFormData([]);
                $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getGroup()]));
            });
    }

    private function getGroup(): ModifierGroup
    {
        /** @var ModifierGroup */
        return $this->getRecord();
    }
}
