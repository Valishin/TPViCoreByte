<?php

namespace App\Filament\Resources\Rooms\Schemas;

use App\Enums\RoomKind;
use App\Models\Room;
use App\Support\FloorGeometry;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RoomForm
{
    /** Salas habituales que se marcan al crear (las que ya existen salen desactivadas). */
    public const PRESETS = ['Salón', 'Barra', 'Terraza'];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                // Crear: marcar las habituales y/o escribir una personalizada (se crean todas a la vez).
                CheckboxList::make('presets')->label('Salas')->visibleOn('create')->columnSpanFull()
                    ->options(array_combine(self::PRESETS, self::PRESETS))->columns(3)
                    ->disableOptionWhen(fn (string $value) => self::exists($value))
                    ->requiredWithout('custom')
                    ->validationMessages(['required_without' => 'Marca alguna sala o escribe una personalizada.']),
                TextInput::make('custom')->label('Otra sala (personalizada)')->visibleOn('create')->maxLength(255)
                    ->placeholder('Comedor, Reservado…'),
                // Editar: el nombre de la sala.
                TextInput::make('name')->label('Nombre de la sala')->hiddenOn('create')->required()->maxLength(255)->placeholder('Salón, Terraza…'),
                Select::make('kind')->label('Tipo')->hiddenOn('create')->options(RoomKind::class)->required()->native(false),
                Toggle::make('is_active')->label('Activa')->default(true)->inline(false)
                    ->helperText('Desactívala fuera de temporada: no sale en caja, pero conserva su diseño.'),
            ]),
            // Plano: unidades lógicas que la caja escala al espacio disponible (nunca píxeles).
            Section::make('Plano')->hiddenOn('create')->columns(2)->columnSpanFull()
                ->description('Tamaño del lienzo en unidades lógicas (la caja lo escala a la pantalla). El diseño se hace con «Diseñar sala».')
                ->schema([
                    TextInput::make('canvas_width')->label('Ancho del lienzo')->numeric()->integer()
                        ->minValue(400)->maxValue(4000)->default(FloorGeometry::CANVAS_WIDTH)->required()->suffix('unidades'),
                    TextInput::make('canvas_height')->label('Alto del lienzo')->numeric()->integer()
                        ->minValue(250)->maxValue(4000)->default(FloorGeometry::CANVAS_HEIGHT)->required()->suffix('unidades'),
                    FileUpload::make('background_path')->label('Imagen de fondo (plano real del local)')
                        ->image()->disk('public')->directory('salas')->visibility('public')->maxSize(4096)
                        ->helperText('Opcional. Solo es una guía para el diseñador; en caja se muestra si está activado en Ajustes. Máx. 4 MB.'),
                    TextInput::make('background_opacity')->label('Opacidad del fondo')->numeric()->integer()
                        ->minValue(5)->maxValue(100)->default(40)->required()->suffix('%'),
                ]),
        ]);
    }

    public static function exists(string $name): bool
    {
        return Room::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->exists();
    }
}
