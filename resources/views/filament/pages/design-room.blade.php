<x-filament-panels::page>
    {{-- Diseñador de salas: componente Vue (wire:ignore: Livewire no lo toca al re-renderizar) --}}
    @vite(['resources/js/admin/floor-designer.js'])
    <div
        wire:ignore
        id="floor-designer"
        data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
    >
        <p style="padding: 2rem">Cargando el diseñador…</p>
    </div>
</x-filament-panels::page>
