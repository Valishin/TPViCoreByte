<template>
    <button
        type="button"
        :class="[
            'c-product-card',
            `c-product-card--${variant}`,
            {
                'c-product-card--unavailable': !product.available,
                'c-product-card--flash': flash,
                'c-product-card--contain': withMedia && product.image && fit === 'contain',
                'c-product-card--stacked': stacked,
            },
        ]"
        :style="{ '--category-color': color }"
        :disabled="!product.available"
        @click="$emit('select', product)"
    >
        <!-- Foto (o iniciales sobre el color de la categoría si no tiene): solo en los estilos con foto -->
        <span v-if="withMedia" class="c-product-card__media" aria-hidden="true">
            <img
                v-if="product.image"
                :class="['c-product-card__img', `c-product-card__img--${fit}`]"
                :src="product.image"
                alt=""
                width="400"
                height="400"
                loading="lazy"
                decoding="async"
            />
            <span v-else class="c-product-card__initials">{{ initials }}</span>
            <span v-if="flags && badgeOnMedia" class="c-product-card__badge">{{ flags }}</span>
        </span>
        <span class="c-product-card__body">
            <span class="c-product-card__head">
                <span class="c-product-card__name">{{ product.name }}</span>
                <span v-if="flags && !badgeOnMedia" class="c-product-card__flags">{{ flags }}</span>
            </span>
            <span class="c-product-card__price">{{ product.available ? priceText : 'Agotado' }}</span>
        </span>
    </button>
</template>

<script setup>
import { computed } from 'vue';
import { initialsOf } from '@/utils/productCard';
import { money } from '@/utils/format';

/**
 * Tarjeta de producto de la pantalla de pedido. Un solo componente para los cuatro estilos
 * (/admin → Ajustes del local → Pantalla de pedido), con modificadores BEM:
 *   text        solo texto (como siempre)
 *   image-top   foto arriba a lo ancho; el indicador (½ / ⋯ / Menú) en una etiqueta sobre ella
 *   image-left  miniatura a la izquierda; casi el mismo alto que solo texto
 *   image-bg    foto de fondo y franja sólida abajo con nombre y precio
 * Siempre con la barra del color de la categoría. La foto, entera sobre blanco (--contain) o
 * recortada para llenar su zona, según `fit`.
 */
const props = defineProps({
    product: { type: Object, required: true },
    color: { type: String, default: null },
    flash: { type: Boolean, default: false },
    variant: { type: String, default: 'text' },
    // object-fit de la foto: 'contain' (entera sobre blanco) o 'cover' (recorta). Ver imageFit().
    fit: { type: String, default: 'contain' },
});
defineEmits(['select']);

const withMedia = computed(() => props.variant !== 'text');
// Foto de fondo con la foto entera (o sin foto): la foto o las iniciales van encima de la franja
// del nombre, nunca debajo de ella.
const stacked = computed(() => props.variant === 'image-bg' && (!props.product.image || props.fit === 'contain'));
const badgeOnMedia = computed(() => props.variant === 'image-top' || props.variant === 'image-bg');
const initials = computed(() => initialsOf(props.product.name));

const priceText = computed(() => {
    const v = props.product.variants;
    if (v.length) return `desde ${money(Math.min(...v.map((x) => x.price)))}`;
    return money(props.product.price);
});
const flags = computed(() => {
    const p = props.product;
    if (p.type === 'menu') return 'Menú';
    if (p.allows_half_and_half) return '½';
    if (p.variants.length || p.modifier_group_ids.length) return '⋯';
    return '';
});
</script>
