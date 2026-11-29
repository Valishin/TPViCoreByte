/**
 * Lógica del diseñador de salas (sin DOM): elementos de la paleta, numeración,
 * validación de números, alinear/repartir, guías de alineación, hueco libre e
 * historial (deshacer/rehacer). Todo en unidades lógicas del lienzo.
 */
import { GRID, footprint, nameKey, sizeFor } from '@/utils/floorGeometry';

export const TABLE_ITEMS = [
    { shape: 'cuadrada', label: 'Cuadrada', seats: 4 },
    { shape: 'rectangular', label: 'Rectangular', seats: 6 },
    { shape: 'redonda', label: 'Redonda', seats: 4 },
    { shape: 'taburete', label: 'Taburete', seats: 1 },
];

export const FIXTURE_ITEMS = [
    { kind: 'barra', label: 'Barra', w: 400, h: 60 },
    { kind: 'pared', label: 'Pared', w: 300, h: 12 },
    { kind: 'puerta', label: 'Puerta', w: 80, h: 30 },
    { kind: 'columna', label: 'Columna', w: 40, h: 40 },
    { kind: 'planta', label: 'Planta', w: 50, h: 50 },
    { kind: 'sombrilla', label: 'Sombrilla', w: 160, h: 160 },
    { kind: 'cocina', label: 'Cocina', w: 250, h: 150 },
    { kind: 'etiqueta', label: 'Texto', w: 160, h: 40, text: 'Texto' },
];

export const MIN_SIZE = { table: 30, fixture: 5 };

/** Siguiente número libre del local (los taburetes, «B1», «B2»…). */
export function nextName(names, prefix = '') {
    const taken = new Set(names.map(nameKey));
    for (let n = 1; ; n++) {
        if (!taken.has(nameKey(`${prefix}${n}`))) return `${prefix}${n}`;
    }
}

/** Mesa nueva de la paleta, centrada en (cx, cy). */
export function newTable(spec, names, cx, cy, id) {
    const size = sizeFor(spec.shape, spec.seats);
    return {
        id, shape: spec.shape, seats: spec.seats, rotation: 0, is_active: true,
        name: nextName(names, spec.shape === 'taburete' ? 'B' : ''),
        x: Math.round(cx - size.w / 2), y: Math.round(cy - size.h / 2), w: size.w, h: size.h,
    };
}

export function newFixture(spec, cx, cy, id) {
    return {
        id, kind: spec.kind, rotation: 0, label: spec.text ?? null,
        x: Math.round(cx - spec.w / 2), y: Math.round(cy - spec.h / 2), w: spec.w, h: spec.h,
    };
}

/**
 * Números repetidos: entre las mesas de esta sala y con las de las demás.
 * @returns {Map<string, string>} clave → mensaje
 */
export function duplicateNames(tables, otherRooms = []) {
    const problems = new Map();
    const seen = new Map();
    for (const t of tables) {
        const key = nameKey(t.name);
        if (!key) {
            problems.set(key, 'Hay una mesa sin número.');
            continue;
        }
        if (seen.has(key)) problems.set(key, `El número «${t.name}» está repetido.`);
        seen.set(key, t);
    }
    for (const room of otherRooms) {
        for (const t of room.tables) {
            const key = nameKey(t.name);
            if (seen.has(key)) problems.set(key, `El número «${t.name}» ya lo usa una mesa de ${room.name}.`);
        }
    }
    return problems;
}

/** Límites de un grupo de elementos (con el giro de 90° ya aplicado). */
export function bounds(items) {
    const fps = items.map(footprint);
    const x = Math.min(...fps.map((f) => f.x));
    const y = Math.min(...fps.map((f) => f.y));
    const r = Math.max(...fps.map((f) => f.x + f.w));
    const b = Math.max(...fps.map((f) => f.y + f.h));
    return { x, y, w: r - x, h: b - y };
}

/** Alinea (cambia x/y de cada elemento): left | hcenter | right | top | vcenter | bottom. */
export function align(items, mode) {
    const box = bounds(items);
    for (const it of items) {
        const f = footprint(it);
        if (mode === 'left') it.x += box.x - f.x;
        if (mode === 'right') it.x += box.x + box.w - (f.x + f.w);
        if (mode === 'hcenter') it.x += Math.round(box.x + box.w / 2 - (f.x + f.w / 2));
        if (mode === 'top') it.y += box.y - f.y;
        if (mode === 'bottom') it.y += box.y + box.h - (f.y + f.h);
        if (mode === 'vcenter') it.y += Math.round(box.y + box.h / 2 - (f.y + f.h / 2));
    }
}

/** Reparte con el mismo hueco entre ellos (horizontal | vertical). Hacen falta 3 o más. */
export function distribute(items, axis) {
    if (items.length < 3) return;
    const pos = axis === 'horizontal' ? 'x' : 'y';
    const len = axis === 'horizontal' ? 'w' : 'h';
    const sorted = [...items].sort((a, b) => footprint(a)[pos] - footprint(b)[pos]);
    const first = footprint(sorted[0]);
    const last = footprint(sorted[sorted.length - 1]);
    const total = sorted.reduce((s, it) => s + footprint(it)[len], 0);
    const gap = (last[pos] + last[len] - first[pos] - total) / (sorted.length - 1);
    let cursor = first[pos];
    for (const it of sorted) {
        const f = footprint(it);
        it[pos] += Math.round(cursor - f[pos]);
        cursor += f[len] + gap;
    }
}

/**
 * Guías de alineación al arrastrar: si un borde o el centro de lo que se
 * mueve queda cerca del de otro elemento, se ajusta a él y se dibuja la guía.
 * @returns {{ dx: number, dy: number, guides: {x?: number, y?: number}[] }}
 */
export function snapToGuides(box, others, threshold) {
    const xs = [box.x, box.x + box.w / 2, box.x + box.w];
    const ys = [box.y, box.y + box.h / 2, box.y + box.h];
    let best = { x: null, y: null };
    for (const o of others) {
        const f = footprint(o);
        const oxs = [f.x, f.x + f.w / 2, f.x + f.w];
        const oys = [f.y, f.y + f.h / 2, f.y + f.h];
        for (const a of xs) for (const b of oxs) {
            const d = b - a;
            if (Math.abs(d) <= threshold && (best.x === null || Math.abs(d) < Math.abs(best.x.d))) best.x = { d, at: b };
        }
        for (const a of ys) for (const b of oys) {
            const d = b - a;
            if (Math.abs(d) <= threshold && (best.y === null || Math.abs(d) < Math.abs(best.y.d))) best.y = { d, at: b };
        }
    }
    const guides = [];
    if (best.x) guides.push({ x: best.x.at });
    if (best.y) guides.push({ y: best.y.at });
    return { dx: best.x?.d ?? 0, dy: best.y?.d ?? 0, guides };
}

/** Primer hueco libre del lienzo para un w×h (como FloorGeometry::freeSpot). */
export function freeSpot(items, canvas, w, h, gap = 15) {
    const taken = items.map(footprint);
    const maxX = Math.max(GRID, canvas.w - w - GRID);
    for (let y = GRID; y < canvas.h + 2000; y += GRID) {
        for (let x = GRID; x <= maxX; x += GRID) {
            const clash = taken.some((t) => x < t.x + t.w + gap && t.x < x + w + gap && y < t.y + t.h + gap && t.y < y + h + gap);
            if (!clash) return { x, y };
        }
    }
    return { x: GRID, y: canvas.h };
}

/** Deshacer/rehacer con instantáneas (solo de esta sesión). */
export function createHistory(limit = 100) {
    const undo = [];
    const redo = [];
    return {
        push(snapshot) {
            undo.push(snapshot);
            if (undo.length > limit) undo.shift();
            redo.length = 0;
        },
        undo(current) {
            if (!undo.length) return null;
            redo.push(current);
            return undo.pop();
        },
        redo(current) {
            if (!redo.length) return null;
            undo.push(current);
            return redo.pop();
        },
        clear() {
            undo.length = 0;
            redo.length = 0;
        },
        get canUndo() {
            return undo.length > 0;
        },
        get canRedo() {
            return redo.length > 0;
        },
    };
}
