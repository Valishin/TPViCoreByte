<template>
    <div class="c-designer" @keydown.capture="onKeydown">
        <!-- Cabecera: volver, pestañas de salas, deshacer/rehacer, imán, zoom y guardar -->
        <header class="c-designer__top">
            <button type="button" class="c-designer__btn" @click="goBack">← Volver al listado</button>
            <nav class="c-designer__tabs" aria-label="Salas">
                <button
                    v-for="r in rooms"
                    :key="r.id"
                    type="button"
                    :class="['c-designer__tab', { 'c-designer__tab--active': r.id === roomId, 'c-designer__tab--off': !r.is_active }]"
                    :aria-current="r.id === roomId ? 'page' : undefined"
                    @click="switchRoom(r.id)"
                >
                    {{ r.name }}<span v-if="isDirty(r.id)" class="c-designer__dot" title="Cambios sin guardar">●</span>
                    <small v-if="!r.is_active"> (inactiva)</small>
                </button>
            </nav>
            <div class="c-designer__tools">
                <button type="button" class="c-designer__btn" :disabled="!canUndo" title="Deshacer (Ctrl+Z)" @click="undo">↶ Deshacer</button>
                <button type="button" class="c-designer__btn" :disabled="!canRedo" title="Rehacer (Ctrl+Y)" @click="redo">↷ Rehacer</button>
                <button type="button" :class="['c-designer__btn', { 'c-designer__btn--on': snapOn }]" :aria-pressed="snapOn" @click="snapOn = !snapOn">
                    Imán {{ snapOn ? 'sí' : 'no' }}
                </button>
                <button type="button" :class="['c-designer__btn', { 'c-designer__btn--on': multi }]" :aria-pressed="multi" title="Para tocar varios con el dedo (o Mayús)" @click="multi = !multi">
                    Selección múltiple
                </button>
                <span class="c-designer__zoom">
                    <button type="button" class="c-designer__btn" aria-label="Alejar" :disabled="zoom <= 0.5" @click="setZoom(zoom - 0.25)">−</button>
                    <button type="button" class="c-designer__btn" title="Encajar" @click="setZoom(1)">{{ Math.round(zoom * 100) }} %</button>
                    <button type="button" class="c-designer__btn" aria-label="Acercar" :disabled="zoom >= 4" @click="setZoom(zoom + 0.25)">+</button>
                </span>
                <button type="button" class="c-designer__btn c-designer__btn--primary" :disabled="!isDirty(roomId) || saving" @click="save">
                    {{ saving ? 'Guardando…' : 'Guardar' }}
                </button>
            </div>
        </header>

        <p v-if="conflict" class="c-designer__banner c-designer__banner--error" role="alert">
            {{ conflict }}
            <button type="button" class="c-designer__btn" @click="reloadRoom">Recargar esta sala</button>
        </p>
        <p v-else-if="problems.size" class="c-designer__banner c-designer__banner--error" role="alert">
            {{ [...problems.values()][0] }} No se puede guardar hasta corregirlo.
        </p>

        <div class="c-designer__body">
            <!-- Paleta: arrastrar al lienzo (o tocar para añadir en un hueco libre) -->
            <aside class="c-designer__palette" aria-label="Elementos">
                <p class="c-designer__heading">Mesas</p>
                <button
                    v-for="spec in TABLE_ITEMS"
                    :key="spec.shape"
                    type="button"
                    class="c-designer__item"
                    @pointerdown="paletteDown($event, 'table', spec)"
                >
                    <span :class="['c-designer__swatch', `c-designer__swatch--${spec.shape}`]" aria-hidden="true"></span>{{ spec.label }}
                </button>
                <p class="c-designer__heading">Decoración</p>
                <button
                    v-for="spec in FIXTURE_ITEMS"
                    :key="spec.kind"
                    type="button"
                    class="c-designer__item"
                    @pointerdown="paletteDown($event, 'fixture', spec)"
                >
                    <span :class="['c-designer__swatch', 'c-designer__swatch--fx', `c-floor-fixture--${spec.kind}`]" aria-hidden="true"></span>{{ spec.label }}
                </button>
            </aside>

            <!-- Lienzo: el mismo dibujo que la caja -->
            <section ref="canvasWrap" class="c-designer__canvas" @wheel="onWheel">
                <FloorCanvas
                    v-if="draft"
                    ref="canvasRef"
                    editable
                    :canvas="room.canvas"
                    :background="room.background"
                    :fixtures="draft.fixtures"
                    :tables="displayTables"
                    :selected="selected"
                    :zoom="zoom"
                    :marks="marks"
                    @item-pointerdown="itemDown"
                    @stage-pointerdown="stageDown"
                >
                    <template #overlay="{ scale }">
                        <div class="c-designer__canvas-edge" :style="{ width: `${room.canvas.w * scale}px`, height: `${room.canvas.h * scale}px` }"></div>
                        <template v-for="(g, i) in guides" :key="i">
                            <div v-if="g.x !== undefined" class="c-designer__guide c-designer__guide--v" :style="{ left: `${g.x * scale}px` }"></div>
                            <div v-else class="c-designer__guide c-designer__guide--h" :style="{ top: `${g.y * scale}px` }"></div>
                        </template>
                        <div
                            v-if="band"
                            class="c-designer__band"
                            :style="{ left: `${band.x * scale}px`, top: `${band.y * scale}px`, width: `${band.w * scale}px`, height: `${band.h * scale}px` }"
                        ></div>
                        <template v-if="single">
                            <button
                                v-for="c in CORNERS"
                                :key="c"
                                type="button"
                                :class="['c-designer__handle', `c-designer__handle--${c}`]"
                                :style="handleStyle(c, scale)"
                                :aria-label="`Redimensionar (${c})`"
                                @pointerdown.stop="resizeDown($event, c)"
                            ></button>
                        </template>
                    </template>
                </FloorCanvas>
            </section>

            <!-- Propiedades del elemento seleccionado -->
            <aside class="c-designer__props" aria-label="Propiedades">
                <template v-if="singleTable">
                    <p class="c-designer__heading">Mesa</p>
                    <label class="c-designer__field">
                        <span>Número o nombre</span>
                        <input
                            :value="nameDraft"
                            maxlength="50"
                            :aria-invalid="nameError ? 'true' : 'false'"
                            @input="nameDraft = $event.target.value"
                            @change="setName($event.target.value)"
                            @keydown.enter="$event.target.blur()"
                        />
                        <small v-if="nameError" class="c-designer__error">{{ nameError }}</small>
                    </label>
                    <div class="c-designer__field">
                        <span>Plazas</span>
                        <div class="c-designer__stepper">
                            <button type="button" class="c-designer__btn" :disabled="singleTable.seats <= 1" @click="setProp('seats', singleTable.seats - 1)">−</button>
                            <strong>{{ singleTable.seats }}</strong>
                            <button type="button" class="c-designer__btn" :disabled="singleTable.seats >= 99" @click="setProp('seats', singleTable.seats + 1)">+</button>
                        </div>
                    </div>
                    <div class="c-designer__field">
                        <span>Forma</span>
                        <div class="c-designer__choices">
                            <button
                                v-for="spec in TABLE_ITEMS"
                                :key="spec.shape"
                                type="button"
                                :class="['c-designer__btn', { 'c-designer__btn--on': singleTable.shape === spec.shape }]"
                                @click="setProp('shape', spec.shape)"
                            >{{ spec.label }}</button>
                        </div>
                    </div>
                </template>
                <template v-else-if="singleFixture">
                    <p class="c-designer__heading">{{ fixtureLabel(singleFixture.kind) }}</p>
                    <label class="c-designer__field">
                        <span>Texto</span>
                        <input :value="singleFixture.label ?? ''" maxlength="40" :placeholder="singleFixture.kind === 'etiqueta' ? 'Texto' : 'Opcional'" @change="setProp('label', $event.target.value || null)" @keydown.enter="$event.target.blur()" />
                    </label>
                </template>

                <template v-if="single">
                    <div class="c-designer__field c-designer__field--row">
                        <label><span>Ancho</span><input type="number" min="5" :value="single.w" @change="setSize('w', $event.target.value)" /></label>
                        <label><span>Alto</span><input type="number" min="5" :value="single.h" @change="setSize('h', $event.target.value)" /></label>
                    </div>
                    <div class="c-designer__field">
                        <span>Giro</span>
                        <div class="c-designer__choices">
                            <button
                                v-for="r in ROTATIONS"
                                :key="r"
                                type="button"
                                :class="['c-designer__btn', { 'c-designer__btn--on': (single.rotation || 0) === r }]"
                                @click="setProp('rotation', r)"
                            >{{ r }}°</button>
                        </div>
                    </div>
                </template>

                <template v-if="singleTable">
                    <label class="c-designer__check">
                        <input type="checkbox" :checked="singleTable.is_active" :disabled="singleTable.in_use && singleTable.is_active" @change="setProp('is_active', $event.target.checked)" />
                        <span>Activa (si no, fuera de servicio)</span>
                    </label>
                    <small v-if="singleTable.in_use" class="c-designer__hint">
                        Tiene un pedido abierto: se puede mover y cambiar de aspecto, pero no borrar, desactivar ni cambiar de sala.
                    </small>
                    <label class="c-designer__field">
                        <span>Sala</span>
                        <select :value="singleTable.room_id ?? roomId" :disabled="singleTable.in_use || typeof singleTable.id !== 'number'" @change="moveToRoom(Number($event.target.value))">
                            <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                    </label>
                </template>

                <template v-if="selectedItems.length > 1">
                    <p class="c-designer__heading">{{ selectedItems.length }} elementos</p>
                    <div class="c-designer__field">
                        <span>Alinear</span>
                        <div class="c-designer__choices c-designer__choices--grid">
                            <button v-for="a in ALIGN" :key="a.mode" type="button" class="c-designer__btn" @click="doAlign(a.mode)">{{ a.label }}</button>
                        </div>
                    </div>
                    <div class="c-designer__field">
                        <span>Repartir</span>
                        <div class="c-designer__choices">
                            <button type="button" class="c-designer__btn" :disabled="selectedItems.length < 3" @click="doDistribute('horizontal')">Horizontal</button>
                            <button type="button" class="c-designer__btn" :disabled="selectedItems.length < 3" @click="doDistribute('vertical')">Vertical</button>
                        </div>
                    </div>
                </template>

                <template v-if="selectedItems.length">
                    <div class="c-designer__choices c-designer__actions">
                        <button type="button" class="c-designer__btn" title="Ctrl+D" @click="duplicate">Duplicar</button>
                        <button type="button" class="c-designer__btn c-designer__btn--danger" title="Supr" @click="removeSelected">{{ removeLabel }}</button>
                    </div>
                </template>
                <p v-else class="c-designer__hint">
                    Arrastra mesas y elementos desde la izquierda (o tócalos para añadirlos). Toca un elemento para
                    editarlo; arrastra en un hueco vacío para elegir varios. Teclado: flechas (Mayús ×10), Supr,
                    Ctrl+D, Ctrl+Z, Ctrl+Y.
                </p>

                <p class="c-designer__hint c-designer__summary">
                    {{ tablesHere.length }} mesas · {{ seatsHere }} plazas · lienzo {{ room.canvas.w }}×{{ room.canvas.h }}
                    <template v-if="moving.length"><br />Al guardar cambian de sala: {{ moving.map((t) => t.name).join(', ') }}</template>
                </p>
            </aside>
        </div>

        <!-- Lo que se arrastra desde la paleta -->
        <div v-if="ghost" class="c-designer__ghost" :style="{ left: `${ghost.x}px`, top: `${ghost.y}px` }">{{ ghost.label }}</div>
        <p class="c-designer__toast" role="status" aria-live="polite">{{ toast }}</p>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import FloorCanvas from '@/components/FloorCanvas.vue';
import { GRID, ROTATIONS, footprint, nameKey, snap } from '@/utils/floorGeometry';
import {
    FIXTURE_ITEMS, MIN_SIZE, TABLE_ITEMS, align, bounds, createHistory, distribute,
    duplicateNames, freeSpot, newFixture, newTable, nextName, snapToGuides,
} from './designer';

const props = defineProps({
    config: { type: Object, required: true },
    // Puente con Livewire: save(roomId, payload) y reload().
    api: { type: Object, required: true },
});

const CORNERS = ['nw', 'ne', 'sw', 'se'];
const ALIGN = [
    { mode: 'left', label: 'Izquierda' }, { mode: 'hcenter', label: 'Centro' }, { mode: 'right', label: 'Derecha' },
    { mode: 'top', label: 'Arriba' }, { mode: 'vcenter', label: 'Medio' }, { mode: 'bottom', label: 'Abajo' },
];

const clone = (v) => JSON.parse(JSON.stringify(v));
const rooms = ref(clone(props.config.rooms));
const roomId = ref(props.config.roomId);
const room = computed(() => rooms.value.find((r) => r.id === roomId.value) ?? rooms.value[0]);

// Borradores por sala (se cambia de pestaña sin perder nada) y su estado guardado.
const drafts = reactive({});
const baselines = reactive({});
const histories = {};
const historyTick = ref(0);
function resetDraft(r) {
    drafts[r.id] = { tables: clone(r.tables), fixtures: clone(r.fixtures ?? []) };
    baselines[r.id] = JSON.stringify(drafts[r.id]);
    (histories[r.id] ??= createHistory()).clear();
    historyTick.value++;
}
rooms.value.forEach(resetDraft);
const draft = computed(() => drafts[roomId.value]);
const isDirty = (id) => drafts[id] && JSON.stringify(drafts[id]) !== baselines[id];
const anyDirty = () => rooms.value.some((r) => isDirty(r.id));

const history = () => histories[roomId.value];
const canUndo = computed(() => historyTick.value >= 0 && history()?.canUndo);
const canRedo = computed(() => historyTick.value >= 0 && history()?.canRedo);
const snapshot = () => clone(draft.value);
function record() {
    history().push(snapshot());
    historyTick.value++;
}
function restore(state) {
    drafts[roomId.value] = state;
    selected.value = selected.value.filter((id) => findItem(id));
    historyTick.value++;
}
const undo = () => {
    const s = history().undo(snapshot());
    if (s) restore(s);
};
const redo = () => {
    const s = history().redo(snapshot());
    if (s) restore(s);
};

// Mesas que se ven aquí (las que pasan a otra sala desaparecen al guardar).
const tablesHere = computed(() => draft.value.tables.filter((t) => (t.room_id ?? roomId.value) === roomId.value));
const moving = computed(() => draft.value.tables.filter((t) => (t.room_id ?? roomId.value) !== roomId.value));
const seatsHere = computed(() => tablesHere.value.reduce((s, t) => s + Number(t.seats || 0), 0));
const displayTables = computed(() => tablesHere.value.map((t) => ({ ...t, status: t.is_active ? 'libre' : 'fuera_servicio', order: null, orders: [] })));

// Números: únicos en todo el local, comprobados al momento (y otra vez en el servidor).
const otherRooms = computed(() => rooms.value.filter((r) => r.id !== roomId.value).map((r) => ({
    name: r.name,
    tables: (drafts[r.id]?.tables ?? r.tables).filter((t) => (t.room_id ?? r.id) === r.id),
})));
const problems = computed(() => duplicateNames(draft.value.tables, otherRooms.value));
const marks = (t) => (problems.value.has(nameKey(t.name)) ? { mark: null, note: 'Repetido' } : null);
const allNames = () => [...draft.value.tables, ...otherRooms.value.flatMap((r) => r.tables)].map((t) => t.name);

// Selección.
const selected = ref([]);
const multi = ref(false);
function findItem(id) {
    const t = draft.value.tables.find((x) => x.id === id);
    if (t) return { type: 'table', item: t };
    const f = draft.value.fixtures.find((x) => x.id === id);
    return f ? { type: 'fixture', item: f } : null;
}
const selectedItems = computed(() => selected.value.map(findItem).filter(Boolean).map((r) => r.item));
const single = computed(() => (selectedItems.value.length === 1 ? selectedItems.value[0] : null));
const singleTable = computed(() => (single.value && findItem(single.value.id)?.type === 'table' ? single.value : null));
const singleFixture = computed(() => (single.value && findItem(single.value.id)?.type === 'fixture' ? single.value : null));
const fixtureLabel = (kind) => FIXTURE_ITEMS.find((f) => f.kind === kind)?.label ?? kind;

// Número de la mesa: se valida mientras se escribe.
const nameDraft = ref('');
watch(singleTable, (t) => (nameDraft.value = t?.name ?? ''), { immediate: true });
const nameError = computed(() => {
    if (!singleTable.value) return '';
    const key = nameKey(nameDraft.value);
    if (!key) return 'Indica el número de la mesa.';
    const clash = draft.value.tables.find((t) => t !== singleTable.value && nameKey(t.name) === key);
    if (clash) return `«${nameDraft.value.trim()}» ya lo usa otra mesa de esta sala.`;
    const other = otherRooms.value.find((r) => r.tables.some((t) => nameKey(t.name) === key));
    return other ? `«${nameDraft.value.trim()}» ya lo usa una mesa de ${other.name}.` : '';
});

// Avisos breves.
const toast = ref('');
let toastTimer;
function say(text) {
    toast.value = text;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (toast.value = ''), 4000);
}

// Cambios desde el panel de propiedades.
function setProp(key, value) {
    if (!single.value || single.value[key] === value) return;
    record();
    single.value[key] = value;
}
function setName(value) {
    const name = value.trim().replace(/\s+/g, ' ');
    if (name === singleTable.value.name) return;
    setProp('name', name);
}
function setSize(key, value) {
    const min = singleTable.value ? MIN_SIZE.table : MIN_SIZE.fixture;
    const v = Math.max(min, Math.min(4000, Math.round(Number(value) || min)));
    setProp(key, v);
}
function moveToRoom(target) {
    const t = singleTable.value;
    if (!t || t.in_use) return;
    record();
    t.room_id = target === roomId.value ? undefined : target;
    if (t.room_id) {
        selected.value = [];
        say(`La mesa ${t.name} pasará a ${rooms.value.find((r) => r.id === target)?.name} al guardar.`);
    }
}
function doAlign(mode) {
    record();
    align(selectedItems.value, mode);
}
function doDistribute(axis) {
    record();
    distribute(selectedItems.value, axis);
}

let seq = 0;
const tempId = (p) => `${p}${Date.now().toString(36)}${++seq}`;

function duplicate() {
    if (!selectedItems.value.length) return;
    record();
    const ids = [];
    for (const it of selectedItems.value) {
        const { type } = findItem(it.id);
        const copy = { ...clone(it), x: it.x + 2 * GRID, y: it.y + 2 * GRID };
        delete copy.in_use;
        delete copy.has_history;
        delete copy.room_id;
        if (type === 'table') {
            copy.id = tempId('n');
            copy.name = nextName(allNames(), it.shape === 'taburete' ? 'B' : '');
            draft.value.tables.push(copy);
        } else {
            copy.id = tempId('f');
            draft.value.fixtures.push(copy);
        }
        ids.push(copy.id);
    }
    selected.value = ids;
}

const removeLabel = computed(() => {
    const tables = selectedItems.value.filter((i) => findItem(i.id)?.type === 'table');
    return tables.length && tables.every((t) => t.has_history) ? 'Retirar' : 'Borrar';
});
function removeSelected() {
    const items = selectedItems.value;
    if (!items.length) return;
    const busy = items.filter((i) => i.in_use);
    if (busy.length) {
        say(`La mesa ${busy.map((t) => t.name).join(', ')} tiene un pedido abierto: no se puede borrar.`);
        return;
    }
    record();
    const ids = new Set(items.map((i) => i.id));
    const retired = items.filter((i) => i.has_history).map((t) => t.name);
    draft.value.tables = draft.value.tables.filter((t) => !ids.has(t.id));
    draft.value.fixtures = draft.value.fixtures.filter((f) => !ids.has(f.id));
    selected.value = [];
    if (retired.length) say(`Con historial: al guardar se retiran (${retired.join(', ')}). Se pueden reactivar desde la sala.`);
}

// Arrastrar sobre el lienzo: mover, rectángulo de selección y redimensionar.
const canvasRef = ref(null);
const canvasWrap = ref(null);
const snapOn = ref(true);
const guides = ref([]);
const band = ref(null);
let drag = null;

const units = (e) => canvasRef.value.toUnits(e.clientX, e.clientY);
const scaleNow = () => canvasRef.value?.scale ?? 1;

function itemDown({ id, event }) {
    if (event.button > 0) return;
    event.preventDefault();
    const additive = event.shiftKey || multi.value;
    if (additive) {
        selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
        if (!selected.value.includes(id)) return;
    } else if (!selected.value.includes(id)) {
        selected.value = [id];
    }
    const start = units(event);
    drag = {
        type: 'move', start, moved: false, primary: id,
        origin: selectedItems.value.map((it) => ({ it, x: it.x, y: it.y })),
        before: snapshot(),
    };
    startTracking(event);
}

function stageDown({ event }) {
    if (event.button > 0) return;
    // Con el dedo, el lienzo vacío se desplaza (scroll); con ratón o lápiz, rectángulo de selección.
    if (event.pointerType === 'touch' && !multi.value) {
        selected.value = [];
        return;
    }
    event.preventDefault();
    const start = units(event);
    drag = { type: 'band', start, keep: event.shiftKey || multi.value ? [...selected.value] : [] };
    if (!drag.keep.length) selected.value = [];
    startTracking(event);
}

function resizeDown(event, corner) {
    event.preventDefault();
    const it = single.value;
    drag = { type: 'resize', corner, it, fp: footprint(it), before: snapshot(), moved: false };
    startTracking(event);
}

function startTracking(event) {
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', onUp);
    event.target.setPointerCapture?.(event.pointerId);
}

function onMove(e) {
    if (!drag) return;
    const p = units(e);
    if (drag.type === 'move') {
        let dx = p.x - drag.start.x;
        let dy = p.y - drag.start.y;
        if (!drag.moved && Math.hypot(dx, dy) * scaleNow() < 4) return;
        drag.moved = true;
        const primary = drag.origin.find((o) => o.it.id === drag.primary) ?? drag.origin[0];
        // Imán: la rejilla sobre el elemento tocado; las guías de otros elementos mandan.
        if (snapOn.value) {
            dx = snap(primary.x + dx) - primary.x;
            dy = snap(primary.y + dy) - primary.y;
        }
        const moved = drag.origin.map((o) => ({ ...o.it, x: o.x + dx, y: o.y + dy }));
        const ids = new Set(drag.origin.map((o) => o.it.id));
        const others = [...tablesHere.value, ...draft.value.fixtures].filter((i) => !ids.has(i.id));
        const g = snapToGuides(bounds(moved), others, 8 / scaleNow());
        guides.value = g.guides;
        for (const o of drag.origin) {
            o.it.x = Math.round(o.x + dx + g.dx);
            o.it.y = Math.round(o.y + dy + g.dy);
        }
    } else if (drag.type === 'band') {
        const x = Math.min(p.x, drag.start.x);
        const y = Math.min(p.y, drag.start.y);
        band.value = { x, y, w: Math.abs(p.x - drag.start.x), h: Math.abs(p.y - drag.start.y) };
        const inside = [...tablesHere.value, ...draft.value.fixtures].filter((i) => {
            const f = footprint(i);
            return f.x < x + band.value.w && x < f.x + f.w && f.y < y + band.value.h && y < f.y + f.h;
        });
        selected.value = [...new Set([...drag.keep, ...inside.map((i) => i.id)])];
    } else if (drag.type === 'resize') {
        drag.moved = true;
        const { fp, corner, it } = drag;
        const min = findItem(it.id)?.type === 'table' ? MIN_SIZE.table : MIN_SIZE.fixture;
        const r = (v) => (snapOn.value ? snap(v) : Math.round(v));
        let left = fp.x;
        let top = fp.y;
        let right = fp.x + fp.w;
        let bottom = fp.y + fp.h;
        if (corner.includes('w')) left = Math.min(r(p.x), right - min);
        if (corner.includes('e')) right = Math.max(r(p.x), left + min);
        if (corner.includes('n')) top = Math.min(r(p.y), bottom - min);
        if (corner.includes('s')) bottom = Math.max(r(p.y), top + min);
        const w = right - left;
        const h = bottom - top;
        // A 90° lo que se ve es el alto: se guarda sin girar, sobre el mismo centro.
        const turned = Number(it.rotation) === 90;
        it.w = turned ? h : w;
        it.h = turned ? w : h;
        it.x = Math.round(left + w / 2 - it.w / 2);
        it.y = Math.round(top + h / 2 - it.h / 2);
    }
}

function onUp() {
    window.removeEventListener('pointermove', onMove);
    window.removeEventListener('pointerup', onUp);
    window.removeEventListener('pointercancel', onUp);
    if (drag?.moved && drag.before) {
        history().push(drag.before);
        historyTick.value++;
    }
    drag = null;
    guides.value = [];
    band.value = null;
}

function handleStyle(corner, scale) {
    const f = footprint(single.value);
    const x = (corner.includes('w') ? f.x : f.x + f.w) * scale;
    const y = (corner.includes('n') ? f.y : f.y + f.h) * scale;
    return { left: `${x}px`, top: `${y}px` };
}

// Paleta: arrastrar al lienzo (o tocar sin mover: en el primer hueco libre).
const ghost = ref(null);
let paletteDrag = null;
function paletteDown(event, type, spec) {
    event.preventDefault();
    paletteDrag = { type, spec, x: event.clientX, y: event.clientY, moved: false };
    window.addEventListener('pointermove', paletteMove);
    window.addEventListener('pointerup', paletteUp);
    window.addEventListener('pointercancel', paletteCancel);
}
function paletteMove(e) {
    if (!paletteDrag) return;
    if (!paletteDrag.moved && Math.hypot(e.clientX - paletteDrag.x, e.clientY - paletteDrag.y) < 6) return;
    paletteDrag.moved = true;
    ghost.value = { x: e.clientX, y: e.clientY, label: paletteDrag.spec.label };
}
function paletteCancel() {
    window.removeEventListener('pointermove', paletteMove);
    window.removeEventListener('pointerup', paletteUp);
    window.removeEventListener('pointercancel', paletteCancel);
    paletteDrag = null;
    ghost.value = null;
}
function paletteUp(e) {
    const d = paletteDrag;
    paletteCancel();
    if (!d) return;
    let at;
    if (d.moved) {
        const r = canvasWrap.value.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) return;
        at = units(e);
        if (snapOn.value) at = { x: snap(at.x), y: snap(at.y) };
    }
    addItem(d.type, d.spec, at);
}

function addItem(type, spec, at) {
    record();
    const items = [...tablesHere.value, ...draft.value.fixtures];
    let item;
    if (type === 'table') {
        item = newTable(spec, allNames(), 0, 0, tempId('n'));
    } else {
        item = newFixture(spec, 0, 0, tempId('f'));
    }
    if (at) {
        item.x = Math.round(at.x - item.w / 2);
        item.y = Math.round(at.y - item.h / 2);
    } else {
        Object.assign(item, freeSpot(items, room.value.canvas, item.w, item.h));
    }
    (type === 'table' ? draft.value.tables : draft.value.fixtures).push(item);
    selected.value = [item.id];
    if (type === 'table') say(`Mesa ${item.name} añadida (número siguiente libre del local).`);
}

// Zoom.
const zoom = ref(1);
const setZoom = (z) => (zoom.value = Math.min(4, Math.max(0.5, Math.round(z * 100) / 100)));
function onWheel(e) {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    setZoom(zoom.value * (e.deltaY < 0 ? 1.1 : 0.9));
}

// Teclado: flechas (Mayús ×10), Supr, Ctrl+D, Ctrl+Z, Ctrl+Y, Esc.
function onKeydown(e) {
    const tag = e.target.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || e.target.isContentEditable) return;
    const ctrl = e.ctrlKey || e.metaKey;
    const key = e.key.toLowerCase();
    if (ctrl && key === 'z' && !e.shiftKey) return prevent(e, undo);
    if (ctrl && (key === 'y' || (key === 'z' && e.shiftKey))) return prevent(e, redo);
    if (ctrl && key === 'd') return prevent(e, duplicate);
    if (ctrl && key === 's') return prevent(e, save);
    if (key === 'delete' || key === 'backspace') return prevent(e, removeSelected);
    if (key === 'escape') return prevent(e, () => (selected.value = []));
    const arrows = { arrowleft: [-1, 0], arrowright: [1, 0], arrowup: [0, -1], arrowdown: [0, 1] };
    if (arrows[key] && selectedItems.value.length) {
        const step = (snapOn.value ? GRID : 5) * (e.shiftKey ? 10 : 1);
        prevent(e, () => {
            record();
            for (const it of selectedItems.value) {
                it.x += arrows[key][0] * step;
                it.y += arrows[key][1] * step;
            }
        });
    }
}
function prevent(e, fn) {
    e.preventDefault();
    fn();
}
const keyHandler = (e) => {
    if (!e.defaultPrevented && document.activeElement?.closest?.('.c-designer') == null) onKeydown(e);
};

// Guardar (solo la sala abierta; nada se guarda a cada movimiento).
const saving = ref(false);
const conflict = ref('');
async function save() {
    if (!isDirty(roomId.value) || saving.value) return;
    if (problems.value.size) {
        say([...problems.value.values()][0]);
        return;
    }
    saving.value = true;
    const id = roomId.value;
    const payload = {
        version: room.value.version,
        tables: draft.value.tables.map((t) => ({
            id: typeof t.id === 'number' ? t.id : null,
            key: typeof t.id === 'number' ? null : t.id,
            room_id: t.room_id ?? id,
            name: t.name, seats: t.seats, shape: t.shape,
            x: t.x, y: t.y, w: t.w, h: t.h, rotation: t.rotation || 0, is_active: t.is_active,
        })),
        fixtures: draft.value.fixtures.map((f) => ({ id: String(f.id), kind: f.kind, x: f.x, y: f.y, w: f.w, h: f.h, rotation: f.rotation || 0, label: f.label })),
    };
    try {
        const res = await props.api.save(id, payload);
        if (!res?.ok) {
            if (res?.conflict) conflict.value = res.error;
            else say(res?.error || 'No se ha podido guardar.');
            return;
        }
        applyRooms(res.rooms, [id, ...payload.tables.map((t) => t.room_id)]);
        selected.value = [];
        const r = res.result ?? {};
        const extra = [r.retired?.length ? `retiradas: ${r.retired.join(', ')}` : '', r.deleted?.length ? `borradas: ${r.deleted.join(', ')}` : ''].filter(Boolean);
        say(`Sala guardada${extra.length ? ` (${extra.join('; ')})` : ''}. Las cajas y los móviles ya la ven.`);
    } catch {
        say('No se ha podido guardar (¿sin conexión?). Tus cambios siguen aquí.');
    } finally {
        saving.value = false;
    }
}

/** Datos nuevos del servidor: se rehacen los borradores de las salas guardadas y de las que no tienen cambios. */
function applyRooms(fresh, refreshIds = []) {
    const force = new Set(refreshIds);
    rooms.value = fresh;
    for (const r of fresh) {
        if (force.has(r.id) || !isDirty(r.id)) resetDraft(r);
    }
}

async function reloadRoom() {
    if (isDirty(roomId.value) && !window.confirm('Se perderán tus cambios de esta sala. ¿Recargar?')) return;
    const fresh = await props.api.reload();
    applyRooms(fresh, [roomId.value]);
    conflict.value = '';
    say('Sala recargada con lo último guardado.');
}

function switchRoom(id) {
    if (id === roomId.value) return;
    roomId.value = id;
    selected.value = [];
    conflict.value = '';
    zoom.value = 1;
    const url = props.config.designUrl?.replace('__ID__', id);
    if (url) window.history.replaceState(window.history.state, '', url);
    document.title = document.title.replace(/^Diseñar sala: [^-]+/, `Diseñar sala: ${room.value.name} `);
}

function goBack() {
    if (anyDirty() && !window.confirm('Hay cambios sin guardar. ¿Salir sin guardarlos?')) return;
    window.removeEventListener('beforeunload', beforeUnload);
    window.location.href = props.config.backUrl;
}

// Aviso al salir con cambios sin guardar.
function beforeUnload(e) {
    if (!anyDirty()) return;
    e.preventDefault();
    e.returnValue = '';
}
onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('keydown', keyHandler);
    nextTick(() => canvasWrap.value?.focus?.());
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    window.removeEventListener('keydown', keyHandler);
});

defineExpose({ drafts, selected, addItem, save, undo, redo, isDirty });
</script>
