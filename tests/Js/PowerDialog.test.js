import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { topLayer } from './layers';

vi.mock('@/services/pos', () => ({
    default: {
        powerStatus: vi.fn(() => Promise.resolve({ cash_open: false, open_orders: 0, update_in_progress: false, local: true })),
        powerOff: vi.fn(() => new Promise(() => {})),
    },
    errorCode: (e) => e?.response?.data?.code ?? null,
    errorMessage: (e) => e?.response?.data?.message ?? e?.message ?? 'error',
}));

vi.mock('@/utils/updateScreen', () => ({ goToRestartScreen: vi.fn() }));

import pos from '@/services/pos';
import { goToRestartScreen } from '@/utils/updateScreen';
import { useUiStore } from '@/stores/ui';
import PowerDialog from '@/components/PowerDialog.vue';
import { resetLayers } from '@/composables/useLayer';
import { useAuthorizeStore } from '@/stores/authorize';

let wrapper;
beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    vi.spyOn(useAuthorizeStore(), 'withAuthorization').mockImplementation((action, fn) => fn(null));
});
afterEach(() => {
    wrapper?.unmount();
    resetLayers();
});
const text = () => topLayer()?.textContent ?? '';
const buttons = () => [...(topLayer()?.querySelectorAll('button.c-button') ?? [])];
const byText = (t) => buttons().find((b) => b.textContent.trim().startsWith(t));
const open = async (action = 'apagar') => {
    wrapper = mount(PowerDialog, { props: { action: null }, attachTo: document.body });
    await wrapper.setProps({ action });
    await flushPromises();
};

describe('Apagar / reiniciar la TPV', () => {
    it('pregunta y explica cómo volver a encenderla; «Cancelar» y «Apagar»', async () => {
        await open();
        expect(text()).toContain('¿Seguro que quieres apagar la TPV? Se apagará el equipo. Para volver a usarla habrá que encenderlo con el botón de encendido.');
        expect(byText('Cancelar')).toBeTruthy();
        expect(byText('Apagar')).toBeTruthy();
        expect(document.activeElement?.textContent.trim()).toBe('Cancelar');   // por defecto
    });

    it('con caja y pedidos abiertos lo avisa, pero deja apagar', async () => {
        pos.powerStatus.mockResolvedValueOnce({ cash_open: true, open_orders: 3, update_in_progress: false, local: true });
        await open();
        expect(text()).toContain('La caja está abierta y hay 3 pedidos abiertos; no se pierde nada, seguirán así al encender.');
        expect(byText('Apagar').disabled).toBe(false);
    });

    it('al pulsar «Apagar»: todo deshabilitado y «Apagando…»', async () => {
        await open();
        byText('Apagar').click();
        await flushPromises();
        expect(pos.powerOff).toHaveBeenCalledWith({ accion: 'apagar', authorization_token: null });
        expect(buttons().every((b) => b.disabled)).toBe(true);
        expect(text()).toContain('Apagando…');
        byText('Apagando').click();
        expect(pos.powerOff).toHaveBeenCalledTimes(1);
    });

    it('«Reiniciar»: solo la aplicación; va a «Reiniciando la TPV…»', async () => {
        pos.powerStatus.mockResolvedValueOnce({ cash_open: true, open_orders: 0, update_in_progress: false, local: true });
        pos.powerOff.mockResolvedValueOnce({ accion: 'reiniciar' });
        await open('reiniciar');
        expect(text()).toContain('Se reiniciará la aplicación TPV (no el equipo). Tardará menos de un minuto.');
        expect(text()).toContain('no se pierde nada, seguirán así al volver.');
        byText('Reiniciar').click();
        await flushPromises();
        expect(goToRestartScreen).toHaveBeenCalledTimes(1);
        expect(useUiStore().powerOff).toBeFalsy();
    });

    it('«Apagar»: aunque no haya tiempo real, la pantalla lo dice', async () => {
        pos.powerOff.mockResolvedValueOnce({ accion: 'apagar' });
        await open();
        byText('Apagar').click();
        await flushPromises();
        expect(useUiStore().powerOff).toBe(true);
        expect(goToRestartScreen).not.toHaveBeenCalled();
    });

    it('con una restauración en marcha tampoco deja', async () => {
        pos.powerStatus.mockResolvedValueOnce({ cash_open: false, open_orders: 0, update_in_progress: false, restore_in_progress: true, local: true });
        await open('reiniciar');
        expect(text()).toContain('Hay una restauración de copia en marcha; espera a que termine.');
        expect(byText('Reiniciar').disabled).toBe(true);
    });

    it('si falla: se vuelven a habilitar y se ve el error', async () => {
        pos.powerOff.mockRejectedValueOnce({ response: { data: { message: 'Solo se puede apagar o reiniciar desde la caja del propio equipo.' } } });
        await open('reiniciar');
        byText('Reiniciar').click();
        await flushPromises();
        expect(buttons().every((b) => !b.disabled)).toBe(true);
        expect(text()).toContain('Solo se puede apagar o reiniciar desde la caja del propio equipo.');
    });

    it('con una actualización en marcha no deja apagar', async () => {
        pos.powerStatus.mockResolvedValueOnce({ cash_open: false, open_orders: 0, update_in_progress: true, local: true });
        await open();
        expect(text()).toContain('Hay una actualización en marcha; espera a que termine.');
        expect(byText('Apagar').disabled).toBe(true);
    });
});
