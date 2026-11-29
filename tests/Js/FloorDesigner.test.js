import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import FloorDesigner from '@/admin/FloorDesigner.vue';
import { align, createHistory, distribute, duplicateNames, nextName, snapToGuides } from '@/admin/designer';

describe('Lógica del diseñador', () => {
    it('siguiente número libre del local; taburetes «B»', () => {
        expect(nextName(['1', '2', '4'])).toBe('3');
        expect(nextName(['B1', 'b2 '], 'B')).toBe('B3');
    });

    it('números repetidos en la sala o en otra', () => {
        const p = duplicateNames([{ name: '1' }, { name: ' 1' }, { name: 't1' }], [{ name: 'Terraza', tables: [{ name: 'T1' }] }]);
        expect([...p.values()]).toEqual(['El número « 1» está repetido.', 'El número «T1» ya lo usa una mesa de Terraza.']);
    });

    it('alinear y repartir', () => {
        const items = [{ x: 0, y: 10, w: 50, h: 50 }, { x: 100, y: 40, w: 50, h: 50 }, { x: 400, y: 0, w: 50, h: 50 }];
        align(items, 'top');
        expect(items.map((i) => i.y)).toEqual([0, 0, 0]);
        distribute(items, 'horizontal');
        expect(items.map((i) => i.x)).toEqual([0, 200, 400]);
    });

    it('guías: se ajusta al borde de otro elemento cercano', () => {
        const g = snapToGuides({ x: 103, y: 300, w: 50, h: 50 }, [{ x: 100, y: 0, w: 80, h: 80 }], 8);
        expect(g.dx).toBe(-3);
        expect(g.guides).toEqual([{ x: 100 }]);
    });

    it('deshacer y rehacer', () => {
        const h = createHistory();
        h.push('a');
        expect(h.undo('b')).toBe('a');
        expect(h.redo('a')).toBe('b');
        expect(h.canRedo).toBe(false);
    });
});

const config = () => ({
    roomId: 1,
    backUrl: '/admin/salas',
    designUrl: '/admin/salas/__ID__/disenar',
    rooms: [
        { id: 1, name: 'Barra', is_active: true, canvas: { w: 1000, h: 625 }, fixtures: [], background: null, version: 3, tables: [
            { id: 7, name: 'B1', seats: 1, shape: 'taburete', x: 25, y: 25, w: 50, h: 50, rotation: 0, is_active: true, in_use: true, has_history: true },
        ] },
        { id: 2, name: 'Terraza', is_active: false, canvas: { w: 1000, h: 625 }, fixtures: [], background: null, version: 1, tables: [
            { id: 8, name: 'T1', seats: 4, shape: 'redonda', x: 25, y: 25, w: 100, h: 100, rotation: 0, is_active: true },
        ] },
    ],
});

describe('Diseñador de salas', () => {
    it('añade un taburete con el siguiente número y guarda todo de una vez', async () => {
        const api = { save: vi.fn(() => Promise.resolve({ ok: true, result: { version: 4 }, rooms: config().rooms })), reload: vi.fn() };
        const w = mount(FloorDesigner, { props: { config: config(), api } });
        w.vm.addItem('table', { shape: 'taburete', seats: 1, label: 'Taburete' });
        w.vm.addItem('fixture', { kind: 'barra', label: 'Barra', w: 400, h: 60 });
        await flushPromises();

        expect(w.vm.isDirty(1)).toBe(true);
        expect(w.findAll('.c-table-card').map((c) => c.find('.c-table-card__name').text())).toEqual(['B1', 'B2']);
        expect(w.find('.c-designer__tab .c-designer__dot').exists()).toBe(true);

        await w.vm.save();
        const [roomId, payload] = api.save.mock.calls[0];
        expect(roomId).toBe(1);
        expect(payload.version).toBe(3);
        expect(payload.tables[1]).toMatchObject({ id: null, name: 'B2', shape: 'taburete', room_id: 1 });
        expect(payload.tables[1].key).toMatch(/^n/);
        expect(payload.fixtures[0]).toMatchObject({ kind: 'barra', w: 400, h: 60 });
        expect(w.vm.isDirty(1)).toBe(false);
    });

    it('no deja borrar una mesa con pedido abierto', async () => {
        const w = mount(FloorDesigner, { props: { config: config(), api: { save: vi.fn(), reload: vi.fn() } } });
        w.vm.selected.push(7);
        await flushPromises();
        await w.find('.c-designer__btn--danger').trigger('click');
        expect(w.vm.drafts[1].tables).toHaveLength(1);
        expect(w.find('.c-designer__toast').text()).toContain('tiene un pedido abierto');
    });

    it('número repetido con otra sala: aviso al momento y no se guarda', async () => {
        const api = { save: vi.fn(), reload: vi.fn() };
        const w = mount(FloorDesigner, { props: { config: config(), api } });
        w.vm.addItem('table', { shape: 'cuadrada', seats: 4, label: 'Cuadrada' });
        await flushPromises();
        const input = w.find('.c-designer__field input');
        await input.setValue('t1 ');
        expect(w.find('.c-designer__error').text()).toContain('ya lo usa una mesa de Terraza');
        await input.trigger('change');
        expect(w.find('.c-designer__banner').text()).toContain('ya lo usa una mesa de Terraza');

        await w.vm.save();
        expect(api.save).not.toHaveBeenCalled();
    });

    it('deshacer y rehacer lo añadido', async () => {
        const w = mount(FloorDesigner, { props: { config: config(), api: { save: vi.fn(), reload: vi.fn() } } });
        w.vm.addItem('table', { shape: 'redonda', seats: 4, label: 'Redonda' });
        await flushPromises();
        expect(w.vm.drafts[1].tables).toHaveLength(2);
        w.vm.undo();
        expect(w.vm.drafts[1].tables).toHaveLength(1);
        w.vm.redo();
        expect(w.vm.drafts[1].tables).toHaveLength(2);
    });

    it('conflicto de versión: aviso y no se pierde lo hecho', async () => {
        const api = { save: vi.fn(() => Promise.resolve({ ok: false, conflict: true, error: 'Otro usuario ha guardado la sala Barra mientras la editabas.' })), reload: vi.fn() };
        const w = mount(FloorDesigner, { props: { config: config(), api } });
        w.vm.addItem('table', { shape: 'cuadrada', seats: 4, label: 'Cuadrada' });
        await w.vm.save();
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('Otro usuario ha guardado');
        expect(w.vm.isDirty(1)).toBe(true);
    });
});
