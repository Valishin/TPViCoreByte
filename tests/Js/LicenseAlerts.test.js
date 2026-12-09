import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/services/pos', () => ({ default: { licenseStatus: vi.fn() } }));

import pos from '@/services/pos';
import LicenseAlerts from '@/components/LicenseAlerts.vue';

let wrapper;
beforeEach(() => {
    vi.useFakeTimers();
    vi.clearAllMocks();
});
afterEach(() => {
    wrapper?.unmount();
    vi.useRealTimers();
});

describe('Avisos de la licencia en la caja', () => {
    it('enseña los avisos del servidor y los vuelve a pedir cada 5 minutos', async () => {
        pos.licenseStatus.mockResolvedValueOnce([{ level: 'warning', text: 'Aviso de iCOREBYTE: recibo pendiente' }]).mockResolvedValueOnce([]);
        wrapper = mount(LicenseAlerts);
        await flushPromises();
        expect(wrapper.find('.c-alert--warning').text()).toBe('Aviso de iCOREBYTE: recibo pendiente');

        await vi.advanceTimersByTimeAsync(300_000);
        expect(pos.licenseStatus).toHaveBeenCalledTimes(2);
        expect(wrapper.find('.c-alerts').exists()).toBe(false);
    });

    it('sin avisos o sin conexión no ocupa sitio', async () => {
        pos.licenseStatus.mockRejectedValue(new Error('red'));
        wrapper = mount(LicenseAlerts);
        await flushPromises();
        expect(wrapper.html()).toBe('<!--v-if-->');
    });
});
