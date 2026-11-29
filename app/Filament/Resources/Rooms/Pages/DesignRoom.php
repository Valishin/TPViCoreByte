<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Exceptions\FloorPlanConflictException;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\Room;
use App\Services\Floor\FloorPlanService;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;

/**
 * Diseñador de salas (pantalla completa): el componente Vue
 * resources/js/admin/FloorDesigner.vue dibuja con el mismo FloorCanvas que la
 * caja y guarda con $wire.save(). Nada se guarda a cada movimiento.
 * Solo admin y encargado (los únicos que entran en /admin).
 */
class DesignRoom extends Page
{
    use InteractsWithRecord;

    protected static string $resource = RoomResource::class;

    protected string $view = 'filament.pages.design-room';

    protected Width|string|null $maxContentWidth = Width::Full;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->role?->canAccessBackoffice() && parent::canAccess($parameters);
    }

    public function getTitle(): string
    {
        return "Diseñar sala: {$this->getRecord()->name}";
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'config' => [
                'roomId' => $this->getRecord()->id,
                'rooms' => app(FloorPlanService::class)->editorRooms(),
                'backUrl' => RoomResource::getUrl('index'),
                'designUrl' => RoomResource::getUrl('design', ['record' => '__ID__']),
            ],
        ];
    }

    /**
     * Guarda el diseño de una sala. Devuelve las salas actualizadas o el error
     * (números repetidos, mesa con pedido abierto, conflicto de versión…).
     *
     * @return array{ok: bool, error?: string, conflict?: bool, rooms?: list<array<string, mixed>>, result?: array<string, mixed>}
     */
    #[Renderless]
    public function save(int $roomId, array $payload): array
    {
        abort_unless(static::canAccess(), 403);
        $service = app(FloorPlanService::class);
        try {
            $result = $service->save(Room::query()->findOrFail($roomId), $payload, auth()->user());
        } catch (FloorPlanConflictException $e) {
            return ['ok' => false, 'conflict' => true, 'error' => $e->getMessage()];
        } catch (ValidationException $e) {
            return ['ok' => false, 'error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()];
        }

        return ['ok' => true, 'result' => $result, 'rooms' => $service->editorRooms()];
    }

    /** Datos frescos de todas las salas (tras un conflicto, «Recargar»). */
    #[Renderless]
    public function reload(): array
    {
        return app(FloorPlanService::class)->editorRooms();
    }
}
