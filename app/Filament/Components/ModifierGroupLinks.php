<?php

namespace App\Filament\Components;

use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Models\ModifierGroup;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Lista ordenable (arrastrando) de grupos de modificadores: la de una categoría y la de los
 * propios de un producto. Guarda en la relación modifierGroupLinks (filas con sort_order).
 */
class ModifierGroupLinks
{
    /** @param  (Closure(mixed $groupId, Get $get): ?string)|null  $hint  aviso bajo cada grupo */
    public static function make(?Closure $hint = null): Repeater
    {
        $select = Select::make('modifier_group_id')->hiddenLabel()
            ->options(fn () => ModifierGroup::query()->orderBy('name')->pluck('name', 'id')->all())
            ->getOptionLabelFromRecordUsing(fn (ModifierGroup $g) => $g->name)
            ->required()->distinct()->searchable()->live()
            ->helperText(function ($state, $get) use ($hint) {
                $group = $state ? ModifierGroup::query()->withCount('modifiers')->find($state) : null;
                if (! $group) {
                    return null;
                }
                $text = ProductForm::choiceText($group->min_select, $group->max_select).' · '.$group->modifiers_count.' opciones';
                $extra = $hint ? $hint($state, $get) : null;

                return $extra ? "{$text}. {$extra}" : $text;
            });

        return Repeater::make('modifierGroupLinks')->hiddenLabel()
            ->relationship()
            ->orderColumn('sort_order')
            ->reorderableWithDragAndDrop()
            ->defaultItems(0)
            ->addActionLabel('Añadir grupo')
            ->schema([$select]);
    }
}
