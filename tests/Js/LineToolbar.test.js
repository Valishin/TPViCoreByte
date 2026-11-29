import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/services/pos', () => {
    const pos = { voidLine: vi.fn(), discountLine: vi.fn(), discountOrder: vi.fn() };
    return { default: pos, errorCode: () => null, errorMessage: () => 'error' };
});

import pos from '@/services/pos';
import OrderPanel from '@/components/OrderPanel.vue';
import { useOrderStore } from '@/stores/order';

const line = (id, name, extra = {}) => ({
    id, name, quantity: 1, line_total: 600, discount_amount: 0, is_invitation: false, modifiers: [], children: [],
    sent_at: '2026-11-29T15:56:00+01:00', send_number: 1, voided_at: null, ...extra,
});
const order = {
    id: 17, total: 877, lines_gross: 1700, lines_discount: 725, discount_type: 'porcentaje', discount_value: 1000, discount_amount: 98,
    sends: [{ number: 1, sent_at: '2026-11-29T15:56:00+01:00' }], print_jobs: [],
    lines: [
        line(1, 'Pan de ajo', { is_invitation: true, discount_amount: 350, discount_reason: 'Cumpleaños' }),
        line(2, 'Ensalada César', { discount_type: 'porcentaje', discount_value: 5000, discount_amount: 375 }),
        line(3, 'Nachos con queso', { sent_at: null, send_number: null }),
        line(4, 'Cerveza', { sent_at: null, send_number: null, quantity: 3 }),
        line(5, 'Brownie', { quantity: 2, voided_at: '2026-11-29T16:05:00+01:00', void_reason: 'Tarda demasiado' }),
    ],
};

function mountPanel() {
    setActivePinia(createPinia());
    useOrderStore().order = structuredClone(order);
    return mount(OrderPanel);
}
const lineButton = (w, name) => w.findAll('.c-order-line').find((l) => l.text().includes(name));
const button = (w, text) => w.findAll('.c-line-toolbar button').find((b) => b.text().includes(text));

describe('Comanda: acciones del producto tocado', () => {
    beforeEach(() => vi.clearAllMocks());

    it('al tocar un producto salen sus acciones debajo, con la papelera; otro toque las cierra', async () => {
        const w = mountPanel();
        expect(w.find('.c-line-toolbar').exists()).toBe(false);

        await lineButton(w, 'Nachos').trigger('click');
        expect(w.find('.c-line-toolbar').text()).toContain('Quitar');
        expect(w.find('.c-line-toolbar svg').exists()).toBe(true);
        expect(w.find('.c-line-toolbar').text()).toContain('Cantidad y notas');

        await lineButton(w, 'Nachos').trigger('click');
        expect(w.find('.c-line-toolbar').exists()).toBe(false);
    });

    it('sin enviar: la papelera lo quita al momento', async () => {
        pos.voidLine.mockResolvedValue({ ...order, lines: order.lines.slice(0, 2) });
        const w = mountPanel();
        await lineButton(w, 'Nachos').trigger('click');
        await button(w, 'Quitar').trigger('click');
        await flushPromises();
        expect(pos.voidLine).toHaveBeenCalledWith(3, null, null);
    });

    it('enviado: la papelera pide el motivo (hoja de anulación)', async () => {
        const w = mountPanel();
        await lineButton(w, 'Ensalada').trigger('click');
        await button(w, 'Anular').trigger('click');
        expect(pos.voidLine).not.toHaveBeenCalled();
        expect(w.emitted('select-line')[0][0].id).toBe(2);
    });

    it('se puede quitar el descuento, la invitación y el descuento al pedido antes de cobrar', async () => {
        pos.discountLine.mockResolvedValue(order);
        pos.discountOrder.mockResolvedValue(order);
        const w = mountPanel();

        await lineButton(w, 'Ensalada').trigger('click');
        await button(w, 'Quitar descuento').trigger('click');
        await flushPromises();
        expect(pos.discountLine).toHaveBeenCalledWith(2, { type: 'porcentaje', value: 0 });

        await lineButton(w, 'Pan de ajo').trigger('click');
        await button(w, 'Quitar invitación').trigger('click');
        await flushPromises();
        expect(pos.discountLine).toHaveBeenCalledWith(1, { type: 'porcentaje', value: 0 });

        await w.find('[aria-label="Quitar el descuento al pedido"]').trigger('click');
        await flushPromises();
        expect(pos.discountOrder).toHaveBeenCalledWith(17, { type: 'porcentaje', value: 0 });
    });

    it('varias unidades sin enviar: quitar 1 o todas', async () => {
        pos.voidLine.mockResolvedValue(order);
        const w = mountPanel();
        await lineButton(w, 'Cerveza').trigger('click');
        expect(w.findAll('.c-line-toolbar button').map((b) => b.text())).toEqual(expect.arrayContaining(['Quitar 1', 'Quitar las 3']));

        await button(w, 'Quitar 1').trigger('click');
        await flushPromises();
        expect(pos.voidLine).toHaveBeenLastCalledWith(4, null, 1);

        await button(w, 'Quitar las 3').trigger('click');
        await flushPromises();
        expect(pos.voidLine).toHaveBeenLastCalledWith(4, null, null);
    });

    it('una línea anulada no muestra acciones', async () => {
        const w = mountPanel();
        await lineButton(w, 'Brownie').trigger('click');
        expect(w.find('.c-line-toolbar').exists()).toBe(false);
    });
});
