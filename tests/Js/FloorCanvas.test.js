import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import FloorPlan from '@/components/FloorPlan.vue';
import { canvasExtent, density, footprint, nameKey, screenBox, sizeFor } from '@/utils/floorGeometry';

beforeEach(() => setActivePinia(createPinia()));

describe('Geometría del plano (unidades lógicas)', () => {
    it('2 plazas más pequeña que 4; taburete y rectangular', () => {
        expect(sizeFor('cuadrada', 2).w).toBeLessThan(sizeFor('cuadrada', 4).w);
        expect(sizeFor('taburete', 1)).toEqual({ w: 50, h: 50 });
        expect(sizeFor('rectangular', 6).w).toBeGreaterThan(sizeFor('rectangular', 6).h);
    });

    it('a 90° se intercambian ancho y alto sobre el mismo centro (el contenido no gira)', () => {
        expect(footprint({ x: 100, y: 100, w: 140, h: 80, rotation: 90 })).toEqual({ x: 130, y: 70, w: 80, h: 140, rotate: 0 });
        expect(footprint({ x: 0, y: 0, w: 100, h: 100, rotation: 45 }).rotate).toBe(45);
    });

    it('tamaño mínimo táctil en pantalla aunque en el diseño sea pequeña', () => {
        const box = screenBox({ x: 100, y: 100, w: 50, h: 50 }, 0.5, 64);
        expect(box.width).toBe(64);
        expect(box.left + box.width / 2).toBe(62.5);   // mismo centro
    });

    it('el lienzo crece si algo se sale', () => {
        expect(canvasExtent({ w: 1000, h: 625 }, [{ x: 950, y: 10, w: 100, h: 100 }])).toEqual({ w: 1075, h: 625 });
    });

    it('lo que cabe según el tamaño en pantalla', () => {
        expect(density(150, 120)).toBe('full');
        expect(density(90, 70)).toBe('compact');
        expect(density(64, 64)).toBe('mini');
    });

    it('números de mesa sin espacios ni mayúsculas', () => {
        expect(nameKey(' t1 ')).toBe(nameKey('T1'));
    });
});

const occupied = (over = {}) => ({
    id: 1, name: '12', seats: 2, shape: 'cuadrada', status: 'ocupada', x: 100, y: 100, w: 50, h: 50, rotation: 45,
    total: 3250,
    order: { id: 9, total: 3250, guests: 2, opened_at: new Date().toISOString(), waiter: { name: 'Ana', initials: 'AN', color: '#f00' } },
    orders: [{ id: 9 }, { id: 10 }],
    ...over,
});

describe('Plano de la caja', () => {
    it('mesa pequeña: número e importe; el resto en la etiqueta accesible', () => {
        const w = mount(FloorPlan, { props: { tables: [occupied()], room: { canvas: { w: 1000, h: 625 }, fixtures: [] } } });
        const card = w.find('.c-table-card');
        expect(card.classes()).toContain('c-table-card--mini');
        expect(card.text()).toContain('12');
        expect(card.text()).toContain('32,50');
        expect(card.text()).not.toContain('cuentas');
        expect(card.attributes('aria-label')).toContain('2 cuentas');
        expect(card.attributes('aria-label')).toContain('2 comensales');
    });

    it('gira la forma, no el contenido', () => {
        const w = mount(FloorPlan, { props: { tables: [occupied()], room: { canvas: { w: 1000, h: 625 }, fixtures: [] } } });
        expect(w.find('.c-table-card__shape').attributes('style')).toContain('rotate(45deg)');
        expect(w.find('.c-table-card__body').attributes('style')).toBeUndefined();
        expect(w.find('.c-table-card').attributes('style')).not.toContain('rotate');
    });

    it('dibuja los elementos decorativos sin hacerlos seleccionables', () => {
        const w = mount(FloorPlan, {
            props: { tables: [occupied()], room: { canvas: { w: 1000, h: 625 }, fixtures: [{ id: 'f1', kind: 'barra', x: 0, y: 0, w: 500, h: 60, rotation: 0 }] } },
        });
        expect(w.find('.c-floor-fixture--barra').text()).toBe('Barra');
        expect(w.find('.c-floor-canvas__fixture').element.tagName).toBe('DIV');
    });

    it('sala sin mesas: aviso para diseñarla en /admin', () => {
        const w = mount(FloorPlan, { props: { tables: [], room: { empty: true, canvas: { w: 1000, h: 625 }, fixtures: [] } } });
        expect(w.text()).toContain('Esta sala no tiene mesas. Diséñala en /admin');
    });
});
