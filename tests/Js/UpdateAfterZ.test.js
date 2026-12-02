import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { tap, topLayer } from './layers';

vi.mock('@/services/pos', () => ({
    default: { installUpdate: vi.fn(() => Promise.resolve({ vacios_cancelados: 2 })), postponeUpdate: vi.fn(() => Promise.resolve({})) },
    errorCode: () => null,
    errorMessage: () => 'error',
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
});
