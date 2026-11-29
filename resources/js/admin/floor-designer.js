/**
 * Diseñador de salas en /admin (página Filament DesignRoom). Se monta en un
 * contenedor con wire:ignore y habla con el componente Livewire de la página
 * (save / reload) a través de $wire.
 */
import { createApp } from 'vue';
import FloorDesigner from './FloorDesigner.vue';
import '../../scss/admin-designer.scss';

function wireFor(el) {
    const id = el.closest('[wire\\:id]')?.getAttribute('wire:id');
    const wire = id && window.Livewire?.find(id);
    if (!wire) throw new Error('No se encuentra el componente Livewire de la página.');
    return wire;
}

function boot() {
    const el = document.getElementById('floor-designer');
    if (!el || el.dataset.mounted) return;
    el.dataset.mounted = '1';
    const config = JSON.parse(el.dataset.config);
    const api = {
        save: (roomId, payload) => wireFor(el).call('save', roomId, payload),
        reload: () => wireFor(el).call('reload'),
    };
    el.innerHTML = '';
    createApp(FloorDesigner, { config, api }).mount(el);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
document.addEventListener('livewire:navigated', boot);
