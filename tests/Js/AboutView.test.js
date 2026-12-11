import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, expect, it, vi } from 'vitest';
import AboutView from '@/views/AboutView.vue';
import pos from '@/services/pos';
import { collect, packageDir } from '../../resources/vite/licencias';

vi.mock('vue-router', () => ({ useRouter: () => ({ back: vi.fn() }) }));
afterEach(() => vi.restoreAllMocks());

const about = {
    product: { name: 'iCOREBYTE TPV', id: 'IC', version: '1.2.0', version_date: '09/01/2027', equipment: 'tpv-abcdefghijkl', installation: 'X' },
    manufacturer: { name: 'Titular', trade_name: 'iCOREBYTE', nif: '1', address: 'Calle' },
    manufacturer_html: '<p>productor</p>',
    verifactu: { status: { text: 'No activo', active: false }, obliged: { name: 'Bar', nif: 'B1' } },
    declaration: { html: '<p>texto</p>', signed: true, history: [{ version: '1.1.5', installed_at: '2026-12-10', signed: true }] },
    legal_html: '<p>licencia de uso</p>',
    privacy_html: '<p>responsable</p>',
};
const click = (w, text) => w.findAll('button').find((b) => b.text().includes(text)).trigger('click');

it('enseña los datos, despliega los textos y carga las licencias solo al abrirlas', async () => {
    vi.spyOn(pos, 'about').mockResolvedValue(about);
    vi.spyOn(pos, 'news').mockRejectedValue(new Error('sin novedades'));
    vi.spyOn(pos, 'licenses').mockResolvedValue({ html: '', packages: [{ type: 'JavaScript', name: 'vue', version: '3', license: 'MIT' }] });
    vi.spyOn(pos, 'license').mockResolvedValue('The MIT License');
    const w = mount(AboutView, { attachTo: document.body });
    await flushPromises();
    expect(w.text()).toContain('1.2.0 · del 09/01/2027');
    expect(w.text()).not.toContain('licencia de uso');
    await click(w, 'Aviso legal');
    expect(w.text()).toContain('licencia de uso');

    expect(pos.licenses).not.toHaveBeenCalled();
    await click(w, 'Licencias de terceros');
    await flushPromises();
    await click(w, 'vue 3');
    await flushPromises();
    expect(w.text()).toContain('The MIT License');

    await click(w, 'versiones anteriores');
    await click(w, 'Ver PDF');
    expect(document.querySelector('iframe').getAttribute('src')).toBe('/api/about/declaracion/1.1.5');
    w.unmount();
});

it('la lista de licencias sale de los módulos compilados, sin el código propio', () => {
    const root = process.cwd();
    expect(packageDir('/src/resources/js/app.js')).toBeNull();
    expect(packageDir('/src/node_modules/@vue/shared/dist/x.js?v=1')).toBe('/src/node_modules/@vue/shared');
    const list = collect([`${root}/resources/js/app.js`, `${root}/node_modules/vue-router/dist/a.js`, `${root}/node_modules/axios/lib/a.js`, `${root}/node_modules/axios/lib/b.js`]);
    expect(list.map((p) => p.name)).toEqual(['axios', 'vue-router']);
    expect(list[0].text).toContain('Copyright');
});
