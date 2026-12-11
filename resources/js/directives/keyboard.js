import { applyInputMode } from '@/composables/useOnScreenKeyboard';

/**
 * v-keyboard: modo del teclado en pantalla de un campo.
 *   <input v-keyboard>              según el campo: numérico si es type="tel" o
 *                                   inputmode="numeric|tel|decimal"; si no, texto
 *   <input v-keyboard="'text'">     siempre texto
 *   <input v-keyboard="'numeric'">  teléfono, código postal…
 *   <input v-keyboard="'off'">      sin teclado en pantalla
 * En móvil, el modo numérico pide al teléfono su teclado numérico.
 */
function apply(el, value) {
    // Sin valor: el modo sale del campo (type="tel", inputmode="numeric"…).
    const mode = value ?? null;
    if (mode) el.dataset.keyboard = mode;
    else delete el.dataset.keyboard;
    if (mode === 'numeric' && !el.hasAttribute('inputmode') && el.dataset.oskInputmode === undefined) {
        el.setAttribute('inputmode', 'numeric');
    }
    applyInputMode(el);
}

export default {
    mounted: (el, binding) => apply(el, binding.value),
    updated: (el, binding) => {
        if (binding.value !== binding.oldValue) apply(el, binding.value);
    },
};
