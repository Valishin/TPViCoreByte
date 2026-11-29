<template>
    <!-- Sala sin mesas: solo la reciben admin y encargado (a los camareros no les llega) -->
    <section v-if="room?.empty && !tables.length" class="c-floor-plan">
        <p class="c-floor-plan__empty">Esta sala no tiene mesas. Diséñala en /admin (Sala → Salas → Diseñar).</p>
    </section>

    <!-- Caja (o «Plano» en el móvil): la sala tal como se diseñó, a escala -->
    <section v-else-if="asPlan" class="c-floor-plan" @pointerdown="pinchStart" @pointermove="pinchMove" @pointerup="pinchEnd" @pointercancel="pinchEnd">
        <FloorCanvas
            :canvas="room?.canvas"
            :fixtures="room?.fixtures ?? []"
            :background="room?.background"
            :tables="tables"
            :all-tables="allTables"
            :now="now"
            :marks="marks"
            :min-size="ui.isPos ? MIN_TOUCH.pos : MIN_TOUCH.mobile"
            :zoom="zoom"
            :fit-width-only="!ui.isPos"
            @select="$emit('select', $event)"
        />
        <div v-if="!ui.isPos" class="c-floor-plan__zoom">
            <TpvButton variant="secondary" aria-label="Alejar" :disabled="zoom <= 1" @click="setZoom(zoom - 0.5)">−</TpvButton>
            <TpvButton variant="secondary" aria-label="Acercar" :disabled="zoom >= MAX_ZOOM" @click="setZoom(zoom + 0.5)">+</TpvButton>
        </div>
    </section>

    <!-- Móvil: rejilla compacta, por número (las mesas de un grupo, seguidas) -->
    <section v-else class="c-floor-plan c-floor-plan--grid">
        <TableCard
            v-for="t in sorted"
            :key="t.id"
            :table="t"
            :now="now"
            :mark="markOf(t)"
            :note="noteOf(t)"
            :main-name="mainName(t)"
            @select="$emit('select', t)"
        />
    </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import FloorCanvas from './FloorCanvas.vue';
import TableCard from './TableCard.vue';
import TpvButton from './TpvButton.vue';
import { useUiStore } from '@/stores/ui';
import { MIN_TOUCH } from '@/utils/floorGeometry';

const props = defineProps({
    tables: { type: Array, required: true },
    // Sala (lienzo, elementos decorativos y fondo).
    room: { type: Object, default: null },
    now: { type: Number, default: () => Date.now() },
    // Modo selección: (mesa) => { mark, note } o null
    marks: { type: Function, default: null },
    // Todas las mesas (de todas las salas) para el nombre de la principal.
    allTables: { type: Array, default: () => [] },
    // Móvil: «plano» (a escala, con zoom) o «lista» (rejilla). La caja siempre a escala.
    mobileView: { type: String, default: 'lista' },
});
defineEmits(['select']);

const ui = useUiStore();
const asPlan = computed(() => ui.isPos || props.mobileView === 'plano');

const byName = (a, b) => a.name.localeCompare(b.name, 'es', { numeric: true });
const sorted = computed(() =>
    [...props.tables].sort((a, b) => {
        // Las mesas de un grupo juntas, detrás de su principal.
        const ka = a.group ? props.tables.find((t) => t.id === a.group.main_table_id) ?? a : a;
        const kb = b.group ? props.tables.find((t) => t.id === b.group.main_table_id) ?? b : b;
        return byName(ka, kb) || (a.group?.is_main ? 0 : 1) - (b.group?.is_main ? 0 : 1) || byName(a, b);
    }),
);
const markOf = (t) => props.marks?.(t)?.mark ?? null;
const noteOf = (t) => props.marks?.(t)?.note ?? '';
function mainName(t) {
    if (!t.group || t.group.is_main) return '';
    const pool = props.allTables.length ? props.allTables : props.tables;
    return pool.find((m) => m.id === t.group.main_table_id)?.name ?? '';
}

// Zoom del plano en el móvil: botones y pellizco con dos dedos; se desplaza arrastrando.
const MAX_ZOOM = 3;
const zoom = ref(1);
const setZoom = (z) => (zoom.value = Math.min(MAX_ZOOM, Math.max(1, Math.round(z * 100) / 100)));
const pointers = new Map();
let pinch = null;
const dist = () => {
    const [a, b] = [...pointers.values()];
    return Math.hypot(a.x - b.x, a.y - b.y);
};
function pinchStart(e) {
    if (ui.isPos || e.pointerType !== 'touch') return;
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.size === 2) pinch = { d: dist(), zoom: zoom.value };
}
function pinchMove(e) {
    if (!pointers.has(e.pointerId)) return;
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pinch && pointers.size === 2) setZoom((pinch.zoom * dist()) / pinch.d);
}
function pinchEnd(e) {
    pointers.delete(e.pointerId);
    if (pointers.size < 2) pinch = null;
}
</script>
