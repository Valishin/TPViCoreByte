<template>
    <BottomSheet :open="open" :title="title" @close="$emit('close')">
        <p class="v-config__rule">Elige el producto al que aplicar el descuento o la invitación.</p>
        <div class="c-line-picker">
            <button v-for="line in lines" :key="line.id" type="button" class="c-option c-line-picker__item" @click="$emit('select', line)">
                <span class="c-line-picker__name">
                    {{ line.quantity }}× {{ line.name }}<template v-if="line.variant_name"> ({{ line.variant_name }})</template>
                    <span v-if="line.is_invitation" class="c-order-line__discount">Invitación</span>
                    <span v-else-if="line.discount_amount" class="c-order-line__discount">
                        Descuento {{ discountLabel(line.discount_type, line.discount_value) }} · −{{ money(line.discount_amount) }}
                    </span>
                </span>
                <span class="c-option__extra">{{ money(line.line_total - line.discount_amount) }}</span>
            </button>
        </div>
        <template #footer>
            <TpvButton variant="ghost" @click="$emit('close')">Cancelar</TpvButton>
        </template>
    </BottomSheet>
</template>

<script setup>
import BottomSheet from './BottomSheet.vue';
import TpvButton from './TpvButton.vue';
import { discountLabel, money } from '@/utils/format';

/** Lista de productos del pedido para elegir a cuál aplicar un descuento o invitación. */
defineProps({
    open: { type: Boolean, default: false },
    lines: { type: Array, default: () => [] },
    title: { type: String, default: 'Descuento a un producto' },
});
defineEmits(['select', 'close']);
</script>
