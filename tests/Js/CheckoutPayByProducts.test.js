import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { reactive } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/services/pos', () => {
    const pos = { order: vi.fn(), split: vi.fn(), checkout: vi.fn(), discountLine: vi.fn(), discountOrder: vi.fn() };
    return { default: pos, errorCode: () => null, errorMessage: () => 'error' };
});
const replace = vi.fn();
const route = reactive({ name: 'checkout', params: { orderId: '13' }, query: {} });
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn(), replace }), useRoute: () => route }));

import pos from '@/services/pos';
import CheckoutView from '@/views/CheckoutView.vue';
import { useOrderStore } from '@/stores/order';

const line = (id, name, quantity, lineTotal, extra = {}) => ({
    id, name, quantity, line_total: lineTotal, discount_amount: 0, discount_type: null, discount_value: null,
    discount_reason: null, is_invitation: false, children: [], voided_at: null, ...extra,
});
// Mesa 4: pan invitado, ensalada −10 %, nachos y 3 cervezas, con un 25 % al pedido.
const table = {
    id: 13, status: 'abierto', table: { name: '4' }, guests: 3, total: 1451, lines_gross: 2360, lines_discount: 425,
    discount_type: 'porcentaje', discount_value: 2500, discount_amount: 484, discount_reason: 'Promoción', vat_breakdown: [],
    lines: [
        line(45, 'Pan de ajo', 1, 350, { is_invitation: true, discount_amount: 350, discount_reason: 'Cumpleaños' }),
        line(46, 'Ensalada César', 1, 750, { discount_type: 'porcentaje', discount_value: 1000, discount_amount: 75, discount_reason: 'Cliente habitual' }),
        line(47, 'Nachos con queso', 1, 600),
        line(48, 'Cerveza 33 cl', 3, 660),
    ],
};

const stubs = {
    DiscountSheet: { name: 'DiscountSheet', props: ['target'], template: '<div class="stub-discount" />' },
    LinePickerSheet: { name: 'LinePickerSheet', props: ['open', 'lines'], template: '<div class="stub-picker" />' },
    OpenCashDialog: true, InvoiceRecipientSheet: true, PdfViewer: true, AmountKeypad: true,
};

function mountView() {
    setActivePinia(createPinia());
    useOrderStore().order = structuredClone(table);
    return mount(CheckoutView, { global: { stubs } });
}
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text().includes(text));

describe('Cobro: descuentos y pago por productos', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        route.query = {};
    });

    it('las líneas muestran su descuento y no se tocan; los descuentos van por sus botones', async () => {
        const wrapper = mountView();
        expect(wrapper.text()).toContain('Invitación · Cumpleaños');
        expect(wrapper.text()).toContain('Descuento 10 % · Cliente habitual · −0,75 €');
        expect(wrapper.text()).toContain('Descuento del pedido 25 % · Promoción');
        // Las líneas no se tocan; solo las que tienen descuento o invitación llevan su "✕ Quitar".
        expect(wrapper.findAll('.v-checkout__lines .c-order-line').every((l) => l.element.tagName === 'DIV')).toBe(true);
        expect(wrapper.findAll('.v-checkout__lines button').map((b) => b.text())).toEqual(['✕ Quitar', '✕ Quitar']);

        await button(wrapper, 'Descuento a un producto').trigger('click');
        const picker = wrapper.findComponent({ name: 'LinePickerSheet' });
        expect(picker.props('open')).toBe(true);
        expect(picker.props('lines')).toHaveLength(4);

        picker.vm.$emit('select', table.lines[2]);
        await flushPromises();
        expect(wrapper.findComponent({ name: 'DiscountSheet' }).props('target')).toEqual({ line: table.lines[2] });

        await button(wrapper, 'Descuento al pedido').trigger('click');
        expect(wrapper.findComponent({ name: 'DiscountSheet' }).props('target')).toEqual({ order: true });
    });

    it('cada cliente marca lo suyo: se separa y se cobra aparte, y luego el siguiente', async () => {
        pos.split.mockResolvedValue({ ...table, id: 14, total: 671, lines: [] });
        const wrapper = mountView();
        await button(wrapper, 'Por productos').trigger('click');

        await wrapper.find('[aria-label="Más Ensalada César"]').trigger('click');
        await wrapper.find('[aria-label="Más Cerveza 33 cl"]').trigger('click');
        expect(wrapper.find('.v-checkout__due').text()).toContain('6,71 €'); // (6,75 + 2,20) − 25 %

        await button(wrapper, 'Cobrar a este cliente').trigger('click');
        await flushPromises();
        expect(pos.split).toHaveBeenCalledWith(13, { 46: 1, 48: 1 });
        expect(replace).toHaveBeenCalledWith({ path: '/mesas/pedido/14/cobrar', query: { resto: 13, cliente: 1 } });
    });

    it('si marca todo lo que queda, se cobra junto sin separar', async () => {
        const wrapper = mountView();
        await button(wrapper, 'Por productos').trigger('click');
        for (const name of ['Pan de ajo', 'Ensalada César', 'Nachos con queso', 'Cerveza 33 cl', 'Cerveza 33 cl', 'Cerveza 33 cl']) {
            await wrapper.find(`[aria-label="Más ${name}"]`).trigger('click');
        }
        expect(button(wrapper, 'Cobrar todo lo que queda').text()).toContain('14,51 €');

        await button(wrapper, 'Cobrar todo lo que queda').trigger('click');
        expect(pos.split).not.toHaveBeenCalled();
        expect(wrapper.find('.v-checkout__modes .c-tabs__tab--active').text()).toBe('Todo junto');
    });

    it('antes de cobrar se puede quitar un descuento de línea o el del pedido', async () => {
        pos.discountLine.mockResolvedValue({ ...table, total: 1508 });
        pos.discountOrder.mockResolvedValue({ ...table, discount_amount: 0, total: 1935 });
        const wrapper = mountView();

        await wrapper.find('[aria-label="Quitar descuento de Ensalada César"]').trigger('click');
        await flushPromises();
        expect(pos.discountLine).toHaveBeenCalledWith(46, { type: 'porcentaje', value: 0 });

        await wrapper.find('[aria-label="Quitar el descuento del pedido"]').trigger('click');
        await flushPromises();
        expect(pos.discountOrder).toHaveBeenCalledWith(13, { type: 'porcentaje', value: 0 });
    });

    it('muestra «Cliente N de comensales», avisa del último y deja seguir si eran más', async () => {
        let wrapper = mountView();
        await button(wrapper, 'Por productos').trigger('click');
        expect(wrapper.find('.v-checkout__customer').text()).toBe('Cliente 1 de 3');

        route.query = { modo: 'productos', cliente: '3' };
        wrapper = mountView();
        expect(wrapper.find('.v-checkout__customer').text()).toBe('Cliente 3 de 3 · el último');

        route.query = { modo: 'productos', cliente: '4' };
        wrapper = mountView();
        expect(wrapper.find('.v-checkout__customer').text()).toBe('Cliente 4 · más de los 3 comensales');
    });

    it('tras cobrar a un cliente, el siguiente lleva su número (también por encima de los comensales)', async () => {
        route.query = { resto: '13', cliente: '3' };
        pos.checkout.mockResolvedValue({ ticket: { number: 'T-1' }, change: 0 });
        pos.order.mockResolvedValue({ ...table, total: 600, lines: [table.lines[2]] });
        const wrapper = mountView();
        useOrderStore().order = { ...structuredClone(table), id: 13, total: 0 };
        await flushPromises();
        await button(wrapper, 'Cobrar').trigger('click');
        await flushPromises();

        expect(wrapper.find('.v-checkout__next').text()).toContain('Cliente 3 de 3 cobrado');
        expect(wrapper.find('.v-checkout__next').text()).toContain('Ya han pagado los 3 comensales');
        const next = button(wrapper, 'Siguiente cliente');
        expect(next.text()).toBe('Siguiente cliente (4)');

        await next.trigger('click');
        await flushPromises();
        expect(replace).toHaveBeenLastCalledWith({ path: '/mesas/pedido/13/cobrar', query: { modo: 'productos', cliente: 4 } });
    });
});
