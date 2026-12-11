import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ProductCard from '@/components/ProductCard.vue';
import { cardVariant, initialsOf } from '@/utils/productCard';

const pizza = {
    id: 1, name: 'Prosciutto e funghi', type: 'variants', price: 950, available: true, allows_half_and_half: true,
    variants: [{ id: 1, price: 950 }, { id: 2, price: 1450 }], modifier_group_ids: [], image: '/storage/productos/a.webp',
};
const plain = { ...pizza, id: 2, name: 'Cuatro quesos', image: null };
const card = (props) => mount(ProductCard, { props: { color: '#e8590c', ...props } });

describe('Tarjeta de producto', () => {
    it('solo texto: como siempre, sin foto', () => {
        const w = card({ product: pizza });
        expect(w.classes()).toContain('c-product-card--text');
        expect(w.find('img').exists()).toBe(false);
        expect(w.find('.c-product-card__flags').text()).toBe('½');
        expect(w.text()).toContain('desde 9,50');
    });

    it('foto arriba: foto con tamaño fijo y carga diferida, indicador sobre la foto', () => {
        const w = card({ product: pizza, variant: 'image-top' });
        const img = w.find('img');
        expect(img.attributes()).toMatchObject({ src: '/storage/productos/a.webp', width: '400', height: '400', loading: 'lazy', decoding: 'async' });
        expect(w.find('.c-product-card__media .c-product-card__badge').text()).toBe('½');
        expect(w.find('.c-product-card__flags').exists()).toBe(false);
    });

    it('sin foto: iniciales sobre el color de la categoría, en todos los estilos con foto', () => {
        for (const variant of ['image-top', 'image-left', 'image-bg']) {
            const w = card({ product: plain, variant });
            expect(w.classes()).toContain(`c-product-card--${variant}`);
            expect(w.find('img').exists()).toBe(false);
            expect(w.find('.c-product-card__initials').text()).toBe('CQ');
            expect(w.attributes('style')).toContain('--category-color: #e8590c');
        }
    });

    it('miniatura: el indicador sigue junto al nombre', () => {
        const w = card({ product: pizza, variant: 'image-left' });
        expect(w.find('.c-product-card__flags').text()).toBe('½');
        expect(w.find('.c-product-card__badge').exists()).toBe(false);
    });
});

describe('Estilo e iniciales', () => {
    it('en caja, el estilo elegido; en el móvil, solo texto salvo que se activen las fotos', () => {
        expect(cardVariant({ card_style: 'foto_fondo', images_mobile: false }, true)).toBe('image-bg');
        expect(cardVariant({ card_style: 'foto_fondo', images_mobile: false }, false)).toBe('text');
        expect(cardVariant({ card_style: 'miniatura_izquierda', images_mobile: true }, false)).toBe('image-left');
        expect(cardVariant(undefined, true)).toBe('text'); // carta antigua en caché, sin "display"
    });

    it('iniciales: dos letras sin contar palabras cortas', () => {
        expect(initialsOf('Prosciutto e funghi')).toBe('PF');
        expect(initialsOf('Cuatro quesos')).toBe('CQ');
        expect(initialsOf('Margarita')).toBe('MA');
        expect(initialsOf('Cerveza 33 cl')).toBe('CE'); // sin cifras ni unidades
        expect(initialsOf('Coca-Cola Zero 33 cl')).toBe('CC');
        expect(initialsOf('7 Up')).toBe('UP');
    });
});
