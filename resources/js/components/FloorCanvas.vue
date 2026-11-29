<template>
    <!--
        Plano de una sala tal como se diseñó en /admin, escalado al hueco
        disponible. Lo usan la caja, el móvil («Plano») y el diseñador: lo que se
        diseña y lo que se ve coinciden.
    -->
    <div ref="host" :class="['c-floor-canvas', { 'c-floor-canvas--scroll': scrollable, 'c-floor-canvas--edit': editable }]">
        <div
            ref="stage"
            class="c-floor-canvas__stage"
            :style="{ width: `${extent.w * scale}px`, height: `${extent.h * scale}px` }"
            @pointerdown="onStagePointer"
        >
            <img
                v-if="background?.url"
                class="c-floor-canvas__bg"
                :src="background.url"
                :style="{ opacity: (background.opacity ?? 40) / 100, width: `${(canvas?.w || CANVAS.w) * scale}px`, height: `${(canvas?.h || CANVAS.h) * scale}px` }"
                alt=""
                draggable="false"
            />
            <div
                v-for="f in fixtures"
                :key="`f-${f.id}`"
                :class="['c-floor-canvas__fixture', { 'c-floor-canvas__fixture--selected': selected.includes(f.id) }]"
                :style="fixtureStyle(f)"
                :data-id="f.id"
                data-type="fixture"
            >
                <FloorFixture :fixture="f" />
            </div>
            <svg
                v-if="links.length"
                class="c-floor-canvas__links"
                :viewBox="`0 0 ${extent.w} ${extent.h}`"
                aria-hidden="true"
            >
                <line v-for="l in links" :key="l.key" :x1="l.x1" :y1="l.y1" :x2="l.x2" :y2="l.y2" :style="{ stroke: l.color }" />
            </svg>
            <TableCard
                v-for="t in tables"
                :key="t.id"
                plan
                :table="t"
                :now="now"
                :density="densityOf(t)"
                :rotate="boxOf(t).rotate"
                :style="tableStyle(t)"
                :mark="markOf(t)"
                :note="noteOf(t)"
                :main-name="mainName(t)"
                :class="{ 'c-table-card--edit-selected': selected.includes(t.id) }"
                :data-id="t.id"
                data-type="table"
                :tabindex="editable ? -1 : undefined"
                @select="!editable && $emit('select', t)"
            />
            <slot name="overlay" :scale="scale" :extent="extent" />
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FloorFixture from './FloorFixture.vue';
import TableCard from './TableCard.vue';
import { CANVAS, canvasExtent, density, fitScale, footprint, screenBox } from '@/utils/floorGeometry';
import { groupLinks } from '@/utils/tableGroups';

const props = defineProps({
    canvas: { type: Object, default: () => ({ ...CANVAS }) },
    tables: { type: Array, required: true },
    fixtures: { type: Array, default: () => [] },
    background: { type: Object, default: null },
    now: { type: Number, default: () => Date.now() },
    // Modo selección (unir / mover): (mesa) => { mark, note } o null
    marks: { type: Function, default: null },
    allTables: { type: Array, default: () => [] },
    // Tamaño mínimo de una mesa en pantalla (px): 64 en caja, 48 en móvil, 0 en el diseñador.
    minSize: { type: Number, default: 0 },
    // Aumento sobre el «encajar» (zoom); por encima de 1 el plano se desplaza.
    zoom: { type: Number, default: 1 },
    // Encajar solo a lo ancho (el alto se desplaza).
    fitWidthOnly: { type: Boolean, default: false },
    // Diseñador: sin «select»; emite pointerdown con el elemento tocado.
    editable: { type: Boolean, default: false },
    selected: { type: Array, default: () => [] },
});
const emit = defineEmits(['select', 'item-pointerdown', 'stage-pointerdown']);

const host = ref(null);
const stage = ref(null);
const size = ref({ w: 0, h: 0 });

const extent = computed(() => canvasExtent(props.canvas, [...props.tables, ...props.fixtures]));
const scale = computed(() => {
    const h = props.fitWidthOnly || size.value.h < 120 ? Infinity : size.value.h;
    return fitScale(extent.value, size.value.w, h) * props.zoom;
});
const scrollable = computed(() => props.zoom > 1 || props.fitWidthOnly || props.editable);

let observer;
function measure() {
    const el = host.value;
    if (!el) return;
    size.value = { w: el.clientWidth, h: el.clientHeight };
}
onMounted(() => {
    measure();
    observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
    observer?.observe(host.value);
});
onBeforeUnmount(() => observer?.disconnect());

const boxOf = (t) => screenBox(t, scale.value, props.minSize);
const densityOf = (t) => {
    const b = boxOf(t);
    return density(b.width, b.height);
};
const px = (v) => `${v}px`;
function tableStyle(t) {
    const b = boxOf(t);
    return { position: 'absolute', left: px(b.left), top: px(b.top), width: px(b.width), height: px(b.height) };
}
function fixtureStyle(f) {
    const b = footprint(f);
    const s = scale.value;
    return {
        left: px(b.x * s), top: px(b.y * s), width: px(b.w * s), height: px(b.h * s),
        transform: b.rotate ? `rotate(${b.rotate}deg)` : undefined,
        fontSize: px(Math.max(9, Math.min(18, 16 * s))),
    };
}

const links = computed(() => groupLinks(props.tables));
const markOf = (t) => props.marks?.(t)?.mark ?? null;
const noteOf = (t) => props.marks?.(t)?.note ?? '';
function mainName(t) {
    if (!t.group || t.group.is_main) return '';
    const pool = props.allTables.length ? props.allTables : props.tables;
    return pool.find((m) => m.id === t.group.main_table_id)?.name ?? '';
}

/** Punto de la pantalla → unidades del lienzo. */
function toUnits(clientX, clientY) {
    const r = stage.value.getBoundingClientRect();
    return { x: (clientX - r.left) / scale.value, y: (clientY - r.top) / scale.value };
}

function onStagePointer(e) {
    if (!props.editable) return;
    const item = e.target.closest('[data-type]');
    if (item && stage.value.contains(item)) {
        emit('item-pointerdown', { type: item.dataset.type, id: Number(item.dataset.id) || item.dataset.id, event: e });
    } else {
        emit('stage-pointerdown', { event: e });
    }
}

defineExpose({ toUnits, scale, extent, host });
</script>
