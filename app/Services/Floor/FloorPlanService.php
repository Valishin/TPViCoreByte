<?php

namespace App\Services\Floor;

use App\Enums\FixtureKind;
use App\Enums\TableShape;
use App\Events\Pos\FloorChanged;
use App\Exceptions\FloorPlanConflictException;
use App\Models\AuditLog;
use App\Models\Room;
use App\Models\Table;
use App\Models\User;
use App\Support\FloorGeometry;
use App\Support\PosNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Diseño de una sala (diseñador de /admin): posiciones, tamaños, giro, forma,
 * plazas y elementos decorativos. Todo se guarda de una vez, en una
 * transacción y con control de versión optimista (si otro usuario ha guardado
 * la sala mientras tanto, no se pisa su trabajo).
 *
 * - Una mesa con un pedido abierto se mueve y cambia de aspecto, pero no se
 *   borra ni cambia de sala.
 * - Una mesa con historial no se borra: se retira (deja de salir en caja y en
 *   el diseñador; los tickets e informes la siguen encontrando) y su número
 *   queda libre.
 * - El estado de las mesas (`status`) no se toca: es cosa de OrderService.
 */
class FloorPlanService
{
    /**
     * @param  array{version: int, tables: list<array<string, mixed>>, fixtures?: list<array<string, mixed>>}  $payload
     * @return array{version: int, created: array<string, int>, retired: list<string>, deleted: list<string>}
     */
    public function save(Room $room, array $payload, ?User $by = null): array
    {
        $data = $this->validate($payload);

        return DB::transaction(function () use ($room, $data, $by) {
            $room = Room::query()->lockForUpdate()->findOrFail($room->id);
            if ((int) $room->layout_version !== (int) $data['version']) {
                throw new FloorPlanConflictException($room);
            }

            $existing = Table::query()->where('room_id', $room->id)->whereNull('retired_at')->get()->keyBy('id');
            $incoming = collect($data['tables']);
            $this->checkOwnership($incoming, $existing);
            $this->checkNames($incoming, $existing->keys());

            $result = ['created' => [], 'retired' => [], 'deleted' => []];
            $touchedRooms = [$room->id => true];

            // Primero lo que se quita: libera números para las mesas nuevas.
            $keep = $incoming->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
            foreach ($existing->except($keep) as $table) {
                $result[$this->remove($table, $by)][] = $table->name;
            }

            // Intercambios de número («1»↔«2»): primero un nombre provisional, para que no choquen.
            foreach ($incoming->filter(fn ($i) => ! empty($i['id'])) as $item) {
                $table = $existing[(int) $item['id']];
                if (FloorGeometry::nameKey($table->name) !== FloorGeometry::nameKey($item['name'])) {
                    DB::table('tables')->where('id', $table->id)->update(['name' => "~{$table->id}"]);
                    $table->name = "~{$table->id}";
                    $table->syncOriginalAttribute('name');
                }
            }

            foreach ($incoming as $item) {
                $attrs = [
                    'name' => FloorGeometry::cleanName($item['name']),
                    'seats' => (int) $item['seats'],
                    'shape' => $item['shape'],
                    'pos_x' => (int) round($item['x']),
                    'pos_y' => (int) round($item['y']),
                    'width' => (int) round($item['w']),
                    'height' => (int) round($item['h']),
                    'rotation' => (int) ($item['rotation'] ?? 0),
                    'is_active' => (bool) ($item['is_active'] ?? true),
                ];
                $target = (int) ($item['room_id'] ?? $room->id);
                if (empty($item['id'])) {
                    $table = Table::create($attrs + ['room_id' => $target]);
                    $result['created'][(string) $item['key']] = $table->id;
                } else {
                    $table = $existing[(int) $item['id']];
                    if ($target !== $room->id) {
                        $this->moveToRoom($table, $target, $attrs);
                        $touchedRooms[$target] = true;

                        continue;
                    }
                    $this->update($table, $attrs);
                }
            }

            $room->fixtures = $this->fixtures($data['fixtures'] ?? []);
            $room->layout_version = $room->layout_version + 1;
            $room->save();
            foreach (array_keys($touchedRooms) as $id) {
                if ($id !== $room->id) {
                    Room::query()->whereKey($id)->increment('layout_version');
                }
            }

            // Un solo aviso (tras el commit) con la sala y su versión: las pantallas recargan el plano.
            PosNotifier::now('floor', new FloorChanged($room->id, $room->layout_version));

            return ['version' => $room->layout_version] + $result;
        });
    }

    /**
     * Quitar una mesa (diseñador o formulario de mesas): se borra si no tiene
     * historial; con historial se retira; con un pedido abierto, no se puede.
     *
     * @return 'deleted'|'retired'
     */
    public function remove(Table $table, ?User $by = null): string
    {
        if ($table->isInUse()) {
            throw ValidationException::withMessages([
                'tables' => "La mesa {$table->name} tiene un pedido abierto: no se puede borrar. Cóbrala o libérala antes.",
            ]);
        }
        if ($table->hasHistory()) {
            $table->forceFill(['retired_at' => now(), 'is_active' => false])->save();
            AuditLog::record('mesa.retirada', $by, $table, ['name' => $table->name], null);

            return 'retired';
        }
        $table->delete();

        return 'deleted';
    }

    /**
     * Devuelve una mesa retirada al diseñador, en un hueco libre de su sala.
     * Si su número ya lo usa otra mesa, hay que darle uno nuevo.
     */
    public function reactivate(Table $table, ?string $newName = null, ?User $by = null): Table
    {
        return DB::transaction(function () use ($table, $newName, $by) {
            $table = Table::query()->lockForUpdate()->findOrFail($table->id);
            $name = FloorGeometry::cleanName($newName ?: $table->name);
            if ($name === '' || FloorGeometry::nameTaken($name, $table->id)) {
                throw ValidationException::withMessages([
                    'name' => $name === '' ? 'Indica el número de la mesa.' : "El número «{$name}» ya lo usa otra mesa: dale uno nuevo.",
                ]);
            }
            $room = $table->room;
            [$x, $y] = FloorGeometry::freeSpot($room, (int) $table->width, (int) $table->height, $table->id);
            $old = $table->name;
            $table->forceFill(['name' => $name, 'retired_at' => null, 'is_active' => true, 'pos_x' => $x, 'pos_y' => $y])->save();
            AuditLog::record('mesa.reactivada', $by, $table, ['name' => $old], ['name' => $name]);
            $room->increment('layout_version');
            PosNotifier::now('floor', new FloorChanged($room->id, $room->layout_version));

            return $table;
        });
    }

    /**
     * Todas las salas para el diseñador (pestañas): lienzo, fondo, elementos,
     * versión y mesas con lo que limita lo que se puede hacer con ellas.
     *
     * @return list<array<string, mixed>>
     */
    public function editorRooms(): array
    {
        $open = Table::query()->whereNull('retired_at')->get()->filter(fn (Table $t) => $t->isInUse())->pluck('id')->flip();
        $history = Table::query()->whereNull('retired_at')
            ->where(fn ($q) => $q->whereHas('orders')->orWhereIn('id', DB::table('order_tables')->select('table_id')))
            ->pluck('id')->flip();

        return Room::query()->orderBy('sort_order')->orderBy('id')->with('tables')->get()
            ->map(fn (Room $room) => [
                'id' => $room->id,
                'name' => $room->name,
                'kind' => $room->kind->value,
                'is_active' => $room->is_active,
                'canvas' => ['w' => $room->canvas_width, 'h' => $room->canvas_height],
                'background' => $room->background_path ? ['url' => $room->backgroundUrl(), 'opacity' => $room->background_opacity] : null,
                'fixtures' => array_values($room->fixtures ?? []),
                'version' => $room->layout_version,
                'tables' => $room->tables->map(fn (Table $t) => [
                    'id' => $t->id, 'name' => $t->name, 'seats' => $t->seats, 'shape' => $t->shape->value,
                    'x' => $t->pos_x, 'y' => $t->pos_y, 'w' => $t->width, 'h' => $t->height, 'rotation' => $t->rotation,
                    'is_active' => $t->is_active,
                    'in_use' => isset($open[$t->id]),
                    'has_history' => isset($history[$t->id]),
                ])->values()->all(),
            ])->all();
    }

    private function update(Table $table, array $attrs): void
    {
        if (! $attrs['is_active'] && $table->is_active && $table->isInUse()) {
            throw ValidationException::withMessages([
                'tables' => str_replace(':name', $table->name, Table::OPEN_ORDER_MESSAGE),
            ]);
        }
        $table->fill($attrs)->save();
    }

    private function moveToRoom(Table $table, int $roomId, array $attrs): void
    {
        if ($table->isInUse()) {
            throw ValidationException::withMessages([
                'tables' => "La mesa {$table->name} tiene un pedido abierto: no se puede cambiar de sala hasta cobrarla o liberarla.",
            ]);
        }
        $target = Room::query()->findOrFail($roomId);
        [$x, $y] = FloorGeometry::freeSpot($target, $attrs['width'], $attrs['height'], $table->id);
        $table->fill(['room_id' => $target->id, 'pos_x' => $x, 'pos_y' => $y] + array_diff_key($attrs, ['pos_x' => 1, 'pos_y' => 1]))->save();
    }

    /** Las mesas con id tienen que ser de esta sala (y no estar retiradas). */
    private function checkOwnership(Collection $incoming, Collection $existing): void
    {
        foreach ($incoming->pluck('id')->filter() as $id) {
            if (! $existing->has((int) $id)) {
                throw ValidationException::withMessages(['tables' => 'Alguna mesa ya no está en esta sala: recarga el diseñador.']);
            }
        }
    }

    /** Números únicos en el local: dentro del diseño y frente a las mesas de las demás salas. */
    private function checkNames(Collection $incoming, Collection $ownIds): void
    {
        $seen = [];
        foreach ($incoming as $item) {
            $key = FloorGeometry::nameKey($item['name']);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['tables' => "El número «{$item['name']}» está repetido."]);
            }
            $seen[$key] = true;
        }
        $others = Table::query()->whereNull('retired_at')->whereNotIn('id', $ownIds->all() ?: [0])->with('room')->get();
        foreach ($others as $other) {
            if (isset($seen[FloorGeometry::nameKey($other->name)])) {
                throw ValidationException::withMessages([
                    'tables' => "El número «{$other->name}» ya lo usa una mesa de {$other->room?->name}.",
                ]);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function fixtures(array $fixtures): array
    {
        return array_values(array_map(fn (array $f) => [
            'id' => (string) ($f['id'] ?? Str::random(8)),
            'kind' => $f['kind'],
            'x' => (int) round($f['x']), 'y' => (int) round($f['y']),
            'w' => (int) round($f['w']), 'h' => (int) round($f['h']),
            'rotation' => (int) ($f['rotation'] ?? 0),
            'label' => isset($f['label']) && trim((string) $f['label']) !== '' ? mb_substr(trim((string) $f['label']), 0, 40) : null,
        ], $fixtures));
    }

    private function validate(array $payload): array
    {
        $shapes = array_column(TableShape::cases(), 'value');
        $kinds = array_column(FixtureKind::cases(), 'value');
        $rotations = FloorGeometry::ROTATIONS;

        return Validator::make($payload, [
            'version' => ['required', 'integer'],
            'tables' => ['present', 'array', 'max:300'],
            'tables.*.id' => ['nullable', 'integer'],
            'tables.*.key' => ['required_without:tables.*.id', 'nullable', 'string', 'max:40'],
            'tables.*.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'tables.*.name' => ['required', 'string', 'max:50'],
            'tables.*.seats' => ['required', 'integer', 'min:1', 'max:99'],
            'tables.*.shape' => ['required', 'in:'.implode(',', $shapes)],
            'tables.*.x' => ['required', 'numeric', 'between:-500,8000'],
            'tables.*.y' => ['required', 'numeric', 'between:-500,8000'],
            'tables.*.w' => ['required', 'numeric', 'between:20,2000'],
            'tables.*.h' => ['required', 'numeric', 'between:20,2000'],
            'tables.*.rotation' => ['nullable', 'integer', 'in:'.implode(',', $rotations)],
            'tables.*.is_active' => ['nullable', 'boolean'],
            'fixtures' => ['nullable', 'array', 'max:300'],
            'fixtures.*.id' => ['nullable', 'string', 'max:40'],
            'fixtures.*.kind' => ['required', 'in:'.implode(',', $kinds)],
            'fixtures.*.x' => ['required', 'numeric', 'between:-500,8000'],
            'fixtures.*.y' => ['required', 'numeric', 'between:-500,8000'],
            'fixtures.*.w' => ['required', 'numeric', 'between:5,8000'],
            'fixtures.*.h' => ['required', 'numeric', 'between:5,8000'],
            'fixtures.*.rotation' => ['nullable', 'integer', 'in:'.implode(',', $rotations)],
            'fixtures.*.label' => ['nullable', 'string', 'max:40'],
        ], [
            'tables.*.name.required' => 'Todas las mesas necesitan un número.',
        ])->validate();
    }
}
