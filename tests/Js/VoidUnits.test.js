import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/services/pos', () => {
    const pos = { voidLine: vi.fn() };
    return { default: pos, errorCode: () => null, errorMessage: () => 'error' };
});

import pos from '@/services/pos';
import LineActions from '@/components/LineActions.vue';
import { useOrderStore } from '@/stores/order';

const brownie = { id: 9, name: 'Brownie', quantity: 2, sent_at: '2026-11-29T16:01:00+01:00', voided_at: null, notes: null, product_id: 1 };

function mountSheet() {
    setActivePinia(createPinia());
    useOrderStore().order = { id: 1, lines: [brownie], sends: [], print_jobs: [] };
    return mount(LineActions, {
        props: { lineId: null },
        global: { stubs: { BottomSheet: { template: '<div><slot /><slot name="footer" /></div>' }, QuickNotes: true, TextField: true } },
    });
}
const button = (w, text) => w.findAll('button').find((b) => b.text().includes(text));

describe('Anular un producto enviado con varias unidades', () => {
    beforeEach(() => vi.clearAllMocks());

    it('pregunta cuántas se anulan y solo anula esas', async () => {
        pos.voidLine.mockResolvedValue({ id: 1, lines: [brownie] });
        const w = mountSheet();
        await w.setProps({ lineId: 9 });

        expect(w.text()).toContain('¿Cuántas anulas?');
        await button(w, 'Tarda demasiado').trigger('click');
        expect(button(w, 'avisar a cocina').attributes('disabled')).toBeDefined(); // falta elegir cuántas

        await button(w, 'Solo 1').trigger('click');
        expect(button(w, 'avisar a cocina').text()).toBe('Anular 1 y avisar a cocina');
        await button(w, 'avisar a cocina').trigger('click');
        await flushPromises();
        expect(pos.voidLine).toHaveBeenCalledWith(9, 'Tarda demasiado', 1);
    });

    it('«Todas» anula la línea entera', async () => {
        pos.voidLine.mockResolvedValue({ id: 1, lines: [brownie] });
        const w = mountSheet();
        await w.setProps({ lineId: 9 });
        await button(w, 'Tarda demasiado').trigger('click');
        await button(w, 'Todas (2)').trigger('click');
        await button(w, 'avisar a cocina').trigger('click');
        await flushPromises();
        expect(pos.voidLine).toHaveBeenCalledWith(9, 'Tarda demasiado', null);
    });
});
