import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { tap, topLayer } from './layers';

vi.mock('@/services/pos', () => ({
    default: { installUpdate: vi.fn(() => Promise.resolve({ vacios_cancelados: 2 })), postponeUpdate: vi.fn(() => Promise.resolve({})) },
    errorCode: (e) => e?.response?.data?.code ?? null,
    errorMessage: (e) => e?.response?.data?.message ?? e?.message ?? 'error',
}));

import pos from '@/services/pos';
import UpdateAfterZ from '@/components/UpdateAfterZ.vue';
import { resetLayers } from '@/composables/useLayer';
import { useAuthorizeStore } from '@/stores/authorize';

const status = (blockers = {}) => ({
    due: true,
    seconds_left: 45,
    pending: { version: '1.3.0', estado: 'pendiente', motivo: '' },
    blockers: { cash_open: false, with_lines: [], empty: 0, unsettled: 0, ...blockers },
});

let wrapper;
beforeEach(() => {
    setActivePinia(createPinia());
    vi.useFakeTimers();
    vi.clearAllMocks();
});
afterEach(() => {
    wrapper?.unmount();
    resetLayers();
    vi.useRealTimers();
});
const text = () => topLayer()?.textContent ?? '';
const mountIt = async (s) => {
    wrapper = mount(UpdateAfterZ, { props: { status: null }, attachTo: document.body });
    await wrapper.setProps({ status: s });
    await flushPromises();
};

describe('Aviso de actualización tras el cierre Z', () => {
    it('versión, cuenta atrás y «No apagues el equipo»', async () => {
        await mountIt(status());
        expect(text()).toContain('Hay una actualización (versión 1.3.0)');
        expect(text()).toContain('Se instalará en 45 s');
        expect(text()).toContain('No apagues el equipo');
        vi.advanceTimersByTime(5000);
        await flushPromises();
        expect(text()).toContain('Se instalará en 40 s');
    });

    it('«Instalar ahora»', async () => {
        await mountIt(status());
        await tap('Instalar ahora', flushPromises);
        expect(pos.installUpdate).toHaveBeenCalledWith(false);
    });

    it('pedidos vacíos: «Cancelar pedidos vacíos y actualizar»', async () => {
        await mountIt(status({ empty: 2 }));
        expect(text()).toContain('2 pedidos vacíos abiertos');
        await tap('Cancelar pedidos vacíos y actualizar', flushPromises);
        expect(pos.installUpdate).toHaveBeenCalledWith(true);
        expect(text()).toContain('Cancelados 2 pedidos vacíos');
    });

    it('pedidos con productos: no se cancelan; se queda para el próximo cierre', async () => {
        await mountIt(status({ with_lines: ['Mesa 4 · 23,50 €'], empty: 1 }));
        expect(text()).toContain('No se instalará esta vez');
        expect(text()).toContain('Mesa 4 · 23,50 €');
        expect(text()).not.toContain('Instalar ahora');
        expect(text()).not.toContain('Cancelar pedidos vacíos');
    });

    it('«Posponer hasta el próximo cierre» pide la autorización del encargado', async () => {
        const authorize = useAuthorizeStore();
        const spy = vi.spyOn(authorize, 'withAuthorization').mockImplementation((action, fn) => fn('token-1'));
        await mountIt(status());
        await tap('Posponer hasta el próximo cierre', flushPromises);
        expect(spy).toHaveBeenCalledWith('posponer_actualizacion', expect.any(Function));
        expect(pos.postponeUpdate).toHaveBeenCalledWith({ authorization_token: 'token-1' });
    });

    it('fallida: no se ofrece', async () => {
        await mountIt({ ...status(), pending: { version: '1.3.0', estado: 'fallida' } });
        expect(text()).not.toContain('Hay una actualización');
    });

    const buttons = () => [...(topLayer()?.querySelectorAll('button.c-button') ?? [])];
    const byText = (t) => buttons().find((b) => b.textContent.trim().startsWith(t));

    it('al pulsar «Instalar ahora»: todos los botones deshabilitados y carga en «Instalar ahora»', async () => {
        let resolve;
        pos.installUpdate.mockImplementationOnce(() => new Promise((r) => (resolve = r)));
        await mountIt(status());
        byText('Instalar ahora').click();
        await flushPromises();

        expect(buttons().length).toBeGreaterThan(1);
        expect(buttons().every((b) => b.disabled)).toBe(true);
        expect(byText('Instalar ahora').querySelector('.c-button__spinner')).not.toBeNull();
        expect(text()).toContain('Preparando la actualización…');

        byText('Instalar ahora').click();   // no se pulsa dos veces
        byText('Posponer hasta el próximo cierre').click();
        expect(pos.installUpdate).toHaveBeenCalledTimes(1);
        expect(pos.postponeUpdate).not.toHaveBeenCalled();

        resolve({});
        await flushPromises();
        expect(buttons().every((b) => b.disabled)).toBe(true);   // sigue: la actualización está en marcha
    });

    it('si la petición falla antes de empezar: se vuelven a habilitar y se ve el error', async () => {
        pos.installUpdate.mockImplementationOnce(() => Promise.reject(new Error('Network Error')));
        await mountIt(status());
        byText('Instalar ahora').click();
        await flushPromises();

        expect(buttons().every((b) => !b.disabled)).toBe(true);
        expect(text()).toContain('No se ha podido pedir la actualización: Network Error');
        expect(byText('Instalar ahora').querySelector('.c-button__spinner')).toBeNull();
    });

    it('ya pedida desde otra pantalla (409): sigue deshabilitado con el mensaje', async () => {
        pos.installUpdate.mockImplementationOnce(() => Promise.reject({ response: { data: { code: 'update_in_progress', message: 'La actualización ya está en marcha.' } } }));
        await mountIt(status());
        byText('Instalar ahora').click();
        await flushPromises();

        expect(buttons().every((b) => b.disabled)).toBe(true);
        expect(text()).toContain('La actualización ya está en marcha.');
    });

    it('al terminar la cuenta atrás: deshabilitado (la instala el equipo)', async () => {
        await mountIt({ ...status(), seconds_left: 2 });
        vi.advanceTimersByTime(2000);
        await flushPromises();

        expect(buttons().every((b) => b.disabled)).toBe(true);
        expect(text()).toContain('Preparando la actualización…');
        expect(pos.installUpdate).not.toHaveBeenCalled();
    });

    it('abierto con la actualización ya en marcha: deshabilitado desde el principio', async () => {
        await mountIt({ ...status(), in_progress: true });
        expect(buttons().every((b) => b.disabled)).toBe(true);
    });
});
