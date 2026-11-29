/**
 * Plano de una sala en unidades lógicas del lienzo (por defecto 1000×625):
 * la caja, el móvil y el diseñador de /admin lo escalan al espacio que
 * tienen. Nunca píxeles fijos. x/y es la esquina superior izquierda sin
 * girar; el giro (0/45/90) es sobre el centro. Igual en PHP: App\Support\FloorGeometry.
 */
export const CANVAS = { w: 1000, h: 625 };
export const GRID = 25;
export const ROTATIONS = [0, 45, 90];

/** Tamaño mínimo táctil en pantalla (docs/diseno-tactil.md): 64 px en caja, 48 en móvil. */
export const MIN_TOUCH = { pos: 64, mobile: 48 };

/** Tamaño por defecto según forma y plazas (2p más pequeña que 4p). */
export function sizeFor(shape, seats = 4) {
    if (shape === 'taburete') return { w: 50, h: 50 };
    if (shape === 'rectangular') {
        if (seats <= 4) return { w: 140, h: 80 };
        if (seats <= 6) return { w: 180, h: 90 };
        return { w: 230, h: 100 };
    }
    const side = seats <= 1 ? 50 : seats <= 2 ? 70 : seats <= 4 ? 100 : seats <= 6 ? 120 : 140;
    return { w: side, h: side };
}

/** Clave para comparar números de mesa: «t1» y «T1 » son el mismo. */
export const nameKey = (name) => String(name ?? '').trim().replace(/\s+/g, ' ').toUpperCase();

/** Caja que ocupa en el plano (a 90° se intercambian ancho y alto: el contenido sigue horizontal). */
export function footprint(item) {
    const w = item.w || 1;
    const h = item.h || 1;
    if (Number(item.rotation) === 90) {
        const cx = item.x + w / 2;
        const cy = item.y + h / 2;
        return { x: cx - h / 2, y: cy - w / 2, w: h, h: w, rotate: 0 };
    }
    return { x: item.x, y: item.y, w, h, rotate: Number(item.rotation) || 0 };
}

/** Lienzo efectivo: el de la sala, ampliado si algo se sale (que nada quede oculto). */
export function canvasExtent(canvas, items = []) {
    let w = canvas?.w || CANVAS.w;
    let h = canvas?.h || CANVAS.h;
    for (const it of items) {
        const f = footprint(it);
        w = Math.max(w, f.x + f.w + GRID);
        h = Math.max(h, f.y + f.h + GRID);
    }
    return { w, h };
}

/** Escala para que el lienzo quepa en el hueco (ancho y, si se indica, alto). */
export function fitScale(extent, width, height = Infinity) {
    if (!width) return 1;
    return Math.max(0.05, Math.min(width / extent.w, height / extent.h));
}

/**
 * Posición en pantalla (px) de una mesa: escalada y, si queda más pequeña que
 * el mínimo táctil, agrandada desde su centro.
 */
export function screenBox(item, scale, min = 0) {
    const f = footprint(item);
    const width = Math.max(f.w * scale, min);
    const height = Math.max(f.h * scale, min);
    const cx = (f.x + f.w / 2) * scale;
    const cy = (f.y + f.h / 2) * scale;
    return { left: cx - width / 2, top: cy - height / 2, width, height, rotate: f.rotate };
}

/**
 * Cuánto cabe en la mesa según su tamaño en pantalla:
 * full (todo), compact (número, importe y cuentas) o mini (número e importe).
 * El texto nunca se corta: lo que no cabe se ve al tocarla o en la comanda.
 */
export function density(width, height) {
    if (width >= 124 && height >= 96) return 'full';
    if (width >= 76 && height >= 60) return 'compact';
    return 'mini';
}

/** Centro en unidades del lienzo. */
export const center = (item) => ({ x: item.x + (item.w || 1) / 2, y: item.y + (item.h || 1) / 2 });

export const snap = (v, step = GRID) => Math.round(v / step) * step;
