/**
 * Estilo de las tarjetas de producto (/admin → Ajustes del local → Pantalla de pedido).
 * Llega con la carta (display.card_style / display.images_mobile).
 */
const VARIANTS = {
    solo_texto: 'text',
    foto_arriba: 'image-top',
    miniatura_izquierda: 'image-left',
    foto_fondo: 'image-bg',
};

/** Modificador BEM de la tarjeta. En el móvil, solo texto salvo que el local active las fotos. */
export function cardVariant(display, isPos) {
    if (!isPos && !display?.images_mobile) return 'text';
    return VARIANTS[display?.card_style] ?? 'text';
}

/**
 * Cómo se ajusta la foto a su zona (object-fit): las de la biblioteca de imágenes, siempre
 * enteras sobre fondo blanco (son bebidas y platos encajados en un cuadrado blanco); las propias
 * del local, según «Ajuste de la foto» (por defecto, enteras).
 */
export function imageFit(display, product) {
    if (product?.image_from_library) return 'contain';
    return display?.image_fit === 'cover' ? 'cover' : 'contain';
}

// Palabras que no cuentan para las iniciales («Prosciutto e funghi» → PF, «Cerveza 33 cl» → CE).
const SMALL = new Set(['a', 'al', 'con', 'de', 'del', 'e', 'el', 'en', 'la', 'las', 'los', 'o', 'y', 'cl', 'ml', 'l', 'g', 'kg', 'ud', 'uds']);
const skip = (w) => SMALL.has(w.toLocaleLowerCase('es')) || /\d/.test(w);

/** Iniciales del producto para la tarjeta sin foto: dos letras. */
export function initialsOf(name) {
    const words = String(name ?? '')
        .replace(/[()[\]«»"'.,/-]/g, ' ')
        .split(/\s+/)
        .filter(Boolean);
    const main = words.filter((w) => !skip(w));
    const list = main.length ? main : words;
    const letters = list.length >= 2 ? [...list[0]][0] + [...list[1]][0] : [...(list[0] ?? '?')].slice(0, 2).join('');
    return letters.toLocaleUpperCase('es');
}
