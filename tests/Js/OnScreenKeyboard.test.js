import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, nextTick, ref } from 'vue';
import OnScreenKeyboard from '@/components/OnScreenKeyboard.vue';
import TextField from '@/components/TextField.vue';
import { layout } from '@/composables/useLayout';
import { closeKeyboard, keyboard } from '@/composables/useOnScreenKeyboard';
import keyboardDirective from '@/directives/keyboard';

// jsdom no maqueta: todo campo "se ve" y no hay ResizeObserver.
beforeAll(() => {
    const box = { top: 100, bottom: 150, left: 0, right: 300, width: 300, height: 50 };
    HTMLElement.prototype.getClientRects = () => [box];
    HTMLElement.prototype.getBoundingClientRect = () => box;
    globalThis.ResizeObserver ??= class {
        observe() {}
        disconnect() {}
    };
});

const Form = defineComponent({
    components: { TextField, OnScreenKeyboard },
    setup: () => ({ name: ref(''), phone: ref(''), cp: ref(''), text: ref('') }),
    template: `
        <form>
            <TextField v-model="name" label="Nombre" name="name" />
            <TextField v-model="phone" label="Teléfono" name="phone" type="tel" />
            <TextField v-model="cp" label="Código postal" name="cp" inputmode="numeric" />
            <TextField v-model="text" label="Forzado a texto" name="text" type="tel" keyboard="text" />
        </form>
        <OnScreenKeyboard />`,
});

let wrapper;
function mountForm() {
    setActivePinia(createPinia());
    wrapper = mount(Form, { attachTo: document.body, global: { directives: { keyboard: keyboardDirective } } });
    return wrapper;
}
const input = (name) => document.querySelector(`input[name="${name}"]`);
const key = (text) => [...document.querySelectorAll('.c-keyboard__key')].find((k) => k.textContent.trim() === text);
async function focus(name) {
    input(name).focus();
    await flushPromises();
}

describe('Teclado en pantalla', () => {
    beforeEach(() => {
        layout.value = 'pos';
    });
    afterEach(() => {
        closeKeyboard();
        wrapper?.unmount();
        layout.value = 'pos';
    });

    it('«Siguiente» pasa al campo siguiente sin cerrar el teclado; en el último no hace nada', async () => {
        mountForm();
        await focus('name');
        expect(document.querySelector('.c-keyboard')).not.toBeNull();
        key('Q').click(); // primera letra en mayúscula
        expect(input('name').value).toBe('Q');

        key('Siguiente →').click();
        await flushPromises();
        expect(document.activeElement).toBe(input('phone'));
        expect(keyboard.target).toBe(input('phone'));
        expect(document.querySelector('.c-keyboard')).not.toBeNull();

        await focus('text');
        expect(keyboard.hasNext).toBe(false);
        expect(key('Siguiente →').disabled).toBe(true);

        key('Hecho').click();
        await flushPromises();
        expect(document.querySelector('.c-keyboard')).toBeNull();
    });

    it('numérico compacto en teléfono y código postal; texto en lo demás o si se fuerza', async () => {
        mountForm();
        await focus('name');
        expect(document.querySelector('.c-keyboard--text')).not.toBeNull();
        await focus('phone');
        expect(document.querySelector('.c-keyboard--numeric')).not.toBeNull();
        expect(key('+')).toBeDefined();
        await focus('cp');
        expect(document.querySelector('.c-keyboard--numeric')).not.toBeNull();
        await focus('text');
        expect(document.querySelector('.c-keyboard--text')).not.toBeNull();
    });

    it('la vista previa de encima del teclado solo sale si el campo no se ve', async () => {
        mountForm();
        await focus('name');
        await new Promise((r) => setTimeout(r, 0));
        expect(keyboard.covered).toBe(false);
        expect(document.querySelector('.c-keyboard__preview')).toBeNull();

        keyboard.covered = true;
        await nextTick();
        expect(document.querySelector('.c-keyboard__preview').textContent).toContain('Nombre');
    });

    it('en el móvil no sale: se usa el teclado del teléfono', async () => {
        layout.value = 'mobile';
        mountForm();
        await focus('name');
        expect(document.querySelector('.c-keyboard')).toBeNull();
        expect(input('name').getAttribute('inputmode')).toBeNull();
        expect(input('cp').getAttribute('inputmode')).toBe('numeric');
    });
});

describe('Aviso de error de un campo', () => {
    const Field = defineComponent({
        components: { TextField },
        props: { validated: Boolean },
        template: '<TextField model-value="B123" label="NIF" error="NIF no válido" :validated="validated" />',
    });
    const mountField = (props = {}) => mount(Field, { props, global: { directives: { keyboard: keyboardDirective } } });

    it('no sale mientras se rellena por primera vez, sí al salir del campo', async () => {
        const field = mountField();
        expect(field.find('.c-field__hint').exists()).toBe(false);
        expect(field.find('input').attributes('aria-invalid')).toBeUndefined();
        await field.find('input').trigger('blur');
        expect(field.find('.c-field__hint--error').text()).toBe('NIF no válido');
    });

    it('sale ya si se ha intentado enviar el formulario', () => {
        const field = mountField({ validated: true });
        expect(field.find('.c-field__hint--error').text()).toBe('NIF no válido');
    });
});
