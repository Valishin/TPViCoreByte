import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { tap, topLayer } from './layers';

const push = vi.fn();
vi.mock('vue-router', () => ({ useRouter: () => ({ back: vi.fn(), push }) }));
vi.mock('@/services/pos', () => ({ default: { about: vi.fn(), news: vi.fn() } }));

import pos from '@/services/pos';
import { resetLayers } from '@/composables/useLayer';
import AboutView from '@/views/AboutView.vue';
import WhatsNewDialog from '@/components/WhatsNewDialog.vue';

const entry = (version, date, groups) => ({ version, date, channel: 'estable', count: groups.length, groups });
const news = {
    installed: { version: '1.2.0', date: '09/01/2027', channel: 'beta', development: false },
    current: entry('1.2.0', '09/01/2027', [
        { type: 'nuevo', label: 'Nuevo', changes: ['Novedades en «Acerca de»'] },
        { type: 'corregido', label: 'Corregido', changes: ['El ticket de cocina ya no sale duplicado'] },
    ]),
    previous: [entry('1.1.6', '10/12/2026', [{ type: 'mejorado', label: 'Mejorado', changes: ['Algo de antes'] }])],
};
const about = {
    product: { name: 'iCOREBYTE TPV', id: 'IC', version: '1.2.0', version_date: '09/01/2027', equipment: 'tpv-x', installation: 'X' },
    manufacturer: { name: 'T', trade_name: 'I', nif: '1', address: 'C' },
    manufacturer_html: '',
    verifactu: { status: { text: 'No activo', active: false }, obliged: { name: 'Bar', nif: 'B1' } },
    declaration: { html: '', signed: false, history: [] },
    legal_html: '',
    privacy_html: '',
};

let wrapper;
beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
    pos.about.mockResolvedValue(about);
    pos.news.mockResolvedValue(news);
});
afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    resetLayers();
});

it('«Acerca de»: versión instalada, fecha y canal; la actual desplegada por tipos y las anteriores plegadas', async () => {
    wrapper = mount(AboutView, { attachTo: document.body });
    await flushPromises();
    const news = wrapper.find('.v-about__news');
    expect(news.find('.v-about__installed').text()).toContain('Versión instalada1.2.0');
    expect(news.text()).toContain('09/01/2027');
    expect(news.find('.v-about__channel--beta').text()).toBe('Beta');
    expect(news.text()).toContain('Qué trae la versión 1.2.0');
    expect(news.findAll('.c-changelog__tag').map((t) => t.text())).toEqual(['✚ Nuevo', '✔ Corregido']);
    expect(news.text()).toContain('El ticket de cocina ya no sale duplicado');

    // Anteriores: plegadas hasta tocarlas.
    expect(news.text()).not.toContain('Algo de antes');
    await news.findAll('button').find((b) => b.text().includes('Versión 1.1.6 · 10/12/2026')).trigger('click');
    expect(news.text()).toContain('Algo de antes');
    expect(news.text()).toContain('Mejorado');
});

it('«Acerca de» se ve igual si no se pueden leer las novedades', async () => {
    pos.news.mockRejectedValue(new Error('roto'));
    wrapper = mount(AboutView, { attachTo: document.body });
    await flushPromises();
    expect(wrapper.find('.v-about__news').exists()).toBe(false);
    expect(wrapper.text()).toContain('Fabricante y comercializador');
});

it('aviso de novedades: sale una vez por versión y «Entendido» lo guarda en el dispositivo', async () => {
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    expect(topLayer().textContent).toContain('Novedades de la versión 1.2.0');
    expect(topLayer().textContent).toContain('Novedades en «Acerca de»');
    await tap('Entendido', flushPromises);
    expect(document.querySelector('.c-modal')).toBeNull();
    expect(localStorage.getItem('tpv.novedades.vista')).toBe('1.2.0');

    wrapper.unmount();
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    expect(document.querySelector('.c-modal')).toBeNull();
});

it('aviso de novedades: se cierra con un toque fuera, y «Ver todas» lleva a «Acerca de»', async () => {
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    document.querySelector('.c-modal__backdrop').click();
    await flushPromises();
    expect(document.querySelector('.c-modal')).toBeNull();
    expect(localStorage.getItem('tpv.novedades.vista')).toBe('1.2.0');

    localStorage.setItem('tpv.novedades.vista', '1.1.6');
    wrapper.unmount();
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    await tap('Ver todas', flushPromises);
    expect(push).toHaveBeenCalledWith('/acerca');
    expect(localStorage.getItem('tpv.novedades.vista')).toBe('1.2.0');
});

it('aviso de novedades: nada si la versión no tiene notas o no se pueden leer', async () => {
    pos.news.mockResolvedValue({ ...news, current: null });
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    expect(document.querySelector('.c-modal')).toBeNull();

    wrapper.unmount();
    pos.news.mockRejectedValue(new Error('sin red'));
    wrapper = mount(WhatsNewDialog, { attachTo: document.body });
    await flushPromises();
    expect(document.querySelector('.c-modal')).toBeNull();
    expect(localStorage.getItem('tpv.novedades.vista')).toBeNull();
});
