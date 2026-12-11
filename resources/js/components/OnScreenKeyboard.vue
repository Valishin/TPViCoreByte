<template>
    <Teleport to="body">
        <div
            v-if="visible"
            ref="root"
            :class="['c-keyboard', `c-keyboard--${keyboard.mode}`]"
            role="group"
            aria-label="Teclado en pantalla"
            @pointerdown.prevent
            @mousedown.prevent
        >
            <!-- Lo que se escribe, encima del teclado: solo si el campo no se ve (lo tapa algo) -->
            <div v-if="keyboard.covered" class="c-keyboard__preview" aria-hidden="true">
                <span v-if="keyboard.label" class="c-keyboard__label">{{ keyboard.label }}</span>
                <span class="c-keyboard__value">{{ keyboard.value }}<span class="c-keyboard__caret"></span></span>
                <!-- Aviso del campo (NIF no válido, zona por CP…): se ve mientras se teclea -->
                <span v-if="keyboard.hint" :class="['c-keyboard__hint', { 'c-keyboard__hint--error': keyboard.hintError }]">{{ keyboard.hint }}</span>
            </div>

            <div v-if="keyboard.mode === 'numeric'" class="c-keyboard__grid">
                <button
                    v-for="k in numericKeys"
                    :key="k.id"
                    type="button"
                    tabindex="-1"
                    :class="keyClass(k)"
                    :aria-label="k.aria"
                    :disabled="k.disabled?.() || null"
                    @click="press(k)"
                >{{ k.text }}</button>
            </div>

            <div v-else class="c-keyboard__rows">
                <div v-for="(row, i) in textRows" :key="i" class="c-keyboard__row">
                    <button
                        v-for="k in row"
                        :key="k.id"
                        type="button"
                        tabindex="-1"
                        :class="keyClass(k)"
                        :style="k.grow ? { flexGrow: k.grow } : null"
                        :aria-label="k.aria"
                        :aria-pressed="k.pressed?.() ?? null"
                        :disabled="k.disabled?.() || null"
                        @click="press(k)"
                    >{{ k.label ? k.label() : k.text }}</button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    applyInputMode, backspace, closeKeyboard, done, fieldsAround, focusNext, hideKeyboard, insertText, isTextField, keyboard,
    keyboardEnabled, letterFor, openKeyboard, pressAccent, suppressSystemKeyboard, syncHint, toggleShift, typeLetter,
} from '@/composables/useOnScreenKeyboard';
import { useSessionStore } from '@/stores/session';

const session = useSessionStore();
const root = ref(null);
const visible = computed(() => keyboardEnabled.value && !!keyboard.target && !keyboard.hidden);

// --- Disposición de teclas --------------------------------------------------
const letter = (c) => ({ id: c, type: 'letter', base: c, label: () => letterFor(c) });
const char = (c, extra = {}) => ({ id: c, type: 'char', text: c, ...extra });
const BACK = { id: 'back', type: 'back', text: '⌫', aria: 'Borrar', grow: 1.5, mod: 'action' };
const DONE = { id: 'done', type: 'done', text: 'Hecho', aria: 'Hecho: cerrar el teclado', grow: 1.5, mod: 'primary' };
const NEXT = {
    id: 'next', type: 'next', text: 'Siguiente →', aria: 'Siguiente campo', grow: 1.75, mod: 'next',
    disabled: () => !keyboard.hasNext,
};
const HIDE = { id: 'hide', type: 'hide', text: 'Ocultar ⌄', aria: 'Ocultar el teclado', grow: 1.5, mod: 'action' };

const textRows = [
    [...'1234567890'].map((c) => char(c)).concat(BACK),
    [...'qwertyuiop'].map(letter).concat({ id: '´', type: 'accent', text: '´', aria: 'Tilde', mod: 'accent', pressed: () => keyboard.accent === '´' }),
    [...'asdfghjklñ'].map(letter).concat(NEXT),
    [{
        id: 'shift', type: 'shift', aria: 'Mayúsculas', grow: 1.5, mod: 'action',
        label: () => (keyboard.shift === 'lock' ? '⇪' : '⇧'), pressed: () => keyboard.shift !== 'off',
    }, ...[...'zxcvbnm'].map(letter), char(','), char('.'), char('-')],
    [
        { id: '¨', type: 'accent', text: '¨', aria: 'Diéresis', mod: 'accent', pressed: () => keyboard.accent === '¨' },
        char('@'), char('/'),
        { id: 'space', type: 'char', text: 'espacio', value: ' ', aria: 'Espacio', grow: 4, mod: 'space' },
        char('º'), char('ª'), char('#'),
        HIDE, DONE,
    ],
];

// Compacto, como el de un teléfono: cifras a la izquierda y las acciones en la última columna.
// Importes (inputmode="decimal") con coma y punto; teléfonos y códigos con + y -.
const numericKeys = computed(() => [
    ...'123'.split('').map((c) => char(c)), BACK,
    ...'456'.split('').map((c) => char(c)), HIDE,
    ...'789'.split('').map((c) => char(c)), NEXT,
    ...(keyboard.kind === 'decimal' ? [char(','), char('0'), char('.')] : [char('+'), char('0'), char('-')]), DONE,
]);

function keyClass(k) {
    return [
        'c-keyboard__key',
        k.mod && `c-keyboard__key--${k.mod}`,
        k.pressed?.() && 'c-keyboard__key--on',
        k.type === 'shift' && keyboard.shift === 'lock' && 'c-keyboard__key--locked',
    ];
}

function press(k) {
    const el = keyboard.target;
    if (!el) return;
    if (document.activeElement !== el) el.focus({ preventScroll: true });
    switch (k.type) {
        case 'letter': typeLetter(k.base); break;
        case 'char': insertText(k.value ?? k.text); break;
        case 'accent': pressAccent(k.text); break;
        case 'shift': toggleShift(); break;
        case 'back': backspace(); break;
        case 'done': done(); break;
        case 'next': focusNext(); break;
        case 'hide': hideKeyboard(); break;
    }
}

// --- Campo que se edita: siempre a la vista ----------------------------------------
// Con el teclado abierto, la app y las ventanas acaban encima de él (--keyboard-height en
// _keyboard.scss): nada queda debajo. Al enfocar un campo se desplaza su contenedor (no la
// página) para que se vea con su etiqueta y, si caben, el campo de antes y el de después.
const MARGIN = 12;

function keyboardHeight() {
    return root.value?.offsetHeight ?? 0;
}

// setTimeout y no requestAnimationFrame: rAF no corre si la ventana no está en primer plano.
let revealTimer = null;
function scheduleReveal() {
    clearTimeout(revealTimer);
    nextTick(() => {
        revealTimer = setTimeout(reveal, 0);
    });
}

function scrollParent(el) {
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
        const { overflowY } = getComputedStyle(p);
        if ((overflowY === 'auto' || overflowY === 'scroll') && p.scrollHeight > p.clientHeight) return p;
    }
    return null;
}

/** El campo con su etiqueta y su aviso (TextField es un <label class="c-field">). */
function boxOf(el) {
    return (el.closest('.c-field') ?? el.closest('label') ?? el).getBoundingClientRect();
}

/**
 * Parte del contenedor que se ve: por encima del teclado y de las barras de botones
 * pegadas abajo dentro de él (.c-action-bar, .c-modal__actions).
 */
function visibleArea(scroller) {
    const keyboardTop = window.innerHeight - keyboardHeight();
    if (!scroller) return { top: 0, bottom: keyboardTop };
    const r = scroller.getBoundingClientRect();
    const top = r.top + scroller.clientTop;
    let bottom = Math.min(top + scroller.clientHeight, keyboardTop);
    scroller.querySelectorAll('.c-action-bar, .c-modal__actions').forEach((bar) => {
        if (!bar.getClientRects().length || getComputedStyle(bar).position !== 'sticky') return;
        const b = bar.getBoundingClientRect();
        if (b.top < bottom && b.bottom > top) bottom = Math.min(bottom, b.top);
    });
    return { top, bottom };
}

function reveal() {
    const el = keyboard.target;
    if (!el || !visible.value || !el.isConnected) return;
    const scroller = scrollParent(el);
    if (scroller) {
        const area = visibleArea(scroller);
        const room = area.bottom - area.top - 2 * MARGIN;
        const own = boxOf(el);
        // Con el de antes y el de después si caben; si no, con el siguiente; si no, solo él.
        const list = fieldsAround(el).filter((f) => scrollParent(f) === scroller);
        const i = list.indexOf(el);
        const prev = list[i - 1] ? boxOf(list[i - 1]) : null;
        const next = list[i + 1] ? boxOf(list[i + 1]) : null;
        const span = (...boxes) => {
            const b = boxes.filter(Boolean);
            return { top: Math.min(...b.map((x) => x.top)), bottom: Math.max(...b.map((x) => x.bottom)) };
        };
        const want = [span(own, prev, next), span(own, next), span(own, prev), span(own)]
            .find((s) => s.bottom - s.top <= room) ?? { top: own.top, bottom: own.top + room };
        let delta = 0;
        if (want.top < area.top + MARGIN) delta = want.top - (area.top + MARGIN);
        else if (want.bottom > area.bottom - MARGIN) delta = Math.min(want.bottom - (area.bottom - MARGIN), own.top - (area.top + MARGIN));
        if (delta) scroller.scrollTop += delta;
    }
    // ¿Se ve el campo? Si no (fuera del contenedor, debajo de otra cosa…), el teclado enseña lo que se escribe.
    const area = visibleArea(scroller);
    const r = el.getBoundingClientRect();
    const hidden = r.width < 4 || r.height < 4 || getComputedStyle(el).opacity === '0';
    keyboard.covered = hidden || r.top < area.top - 1 || r.bottom > area.bottom + 1;
}

// El aviso del campo cambia al teclear (lo pone Vue en data-osk-hint / aria-invalid).
let hintObserver = null;
watch(() => keyboard.target, (el) => {
    hintObserver?.disconnect();
    if (!el) return;
    hintObserver = new MutationObserver(() => syncHint(el));
    hintObserver.observe(el, { attributes: true, attributeFilter: ['data-osk-hint', 'aria-invalid'] });
    syncHint(el);
});

let resizeObserver = null;
watch(visible, async (open) => {
    const html = document.documentElement;
    resizeObserver?.disconnect();
    if (!open) {
        html.style.setProperty('--keyboard-height', '0px');
        delete html.dataset.keyboard;
        keyboard.covered = false;
        return;
    }
    await nextTick();
    html.dataset.keyboard = 'open';
    const update = () => {
        html.style.setProperty('--keyboard-height', `${keyboardHeight()}px`);
        scheduleReveal();
    };
    resizeObserver = new ResizeObserver(update);
    resizeObserver.observe(root.value);
    update();
});

// --- Escucha global: cualquier campo de texto de la app -------------------------
function onFocusIn(e) {
    const el = e.target;
    if (!isTextField(el)) return;
    applyInputMode(el);
    if (keyboardEnabled.value) {
        openKeyboard(el);
        scheduleReveal();
    }
}

/** Tocar el campo con el teclado oculto lo vuelve a mostrar (el foco no cambia: no hay focusin). */
function onPointerDown(e) {
    if (keyboard.hidden && e.target === keyboard.target) {
        keyboard.hidden = false;
        scheduleReveal();
    }
}

function onFocusOut() {
    // Espera a saber a dónde va el foco: a otro campo → se queda; a otra cosa → se cierra.
    setTimeout(() => {
        if (keyboard.target && !isTextField(document.activeElement)) closeKeyboard();
    }, 0);
}

function onInput(e) {
    if (e.target === keyboard.target) keyboard.value = e.target.value; // también con el teclado físico
}

function applyAll(scope = document) {
    scope.querySelectorAll?.('input, textarea').forEach(applyInputMode);
}

const mutations = new MutationObserver((records) => {
    for (const r of records) {
        r.addedNodes.forEach((n) => {
            if (n.nodeType !== 1) return;
            applyInputMode(n);
            applyAll(n);
        });
    }
    if (keyboard.target && !keyboard.target.isConnected) closeKeyboard();
});

watch(suppressSystemKeyboard, () => applyAll());
watch(keyboardEnabled, (on) => {
    if (!on) closeKeyboard();
    else if (isTextField(document.activeElement)) openKeyboard(document.activeElement);
});
watch(
    () => session.settings?.show_onscreen_keyboard_pos,
    (value) => { keyboard.enabledSetting = value !== false; },
    { immediate: true },
);

function onResize() {
    if (visible.value) scheduleReveal();
}

onMounted(() => {
    window.addEventListener('resize', onResize);
    document.addEventListener('focusin', onFocusIn);
    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('focusout', onFocusOut);
    document.addEventListener('input', onInput, true);
    mutations.observe(document.body, { childList: true, subtree: true });
    applyAll();
});
onBeforeUnmount(() => {
    window.removeEventListener('resize', onResize);
    clearTimeout(revealTimer);
    document.removeEventListener('focusin', onFocusIn);
    hintObserver?.disconnect();
    document.removeEventListener('pointerdown', onPointerDown, true);
    document.removeEventListener('focusout', onFocusOut);
    document.removeEventListener('input', onInput, true);
    mutations.disconnect();
    resizeObserver?.disconnect();
});
</script>
