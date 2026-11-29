<template>
    <button
        type="button"
        :class="['c-order-line', { 'c-order-line--pending': pending, 'c-order-line--voided': line.voided_at, 'c-order-line--selected': selected }]"
        :aria-pressed="selected"
        @click="$emit('select', line)"
    >
        <span class="c-order-line__qty">{{ line.quantity }}</span>
        <span>
            <span class="c-order-line__name">{{ line.name }}<template v-if="line.variant_name && !isHalf"> ({{ line.variant_name }})</template></span>
            <span v-for="(m, i) in line.modifiers" :key="'m' + i" class="c-order-line__detail">
                + {{ m.quantity > 1 ? m.quantity + '× ' : '' }}{{ m.name }}
            </span>
            <span v-for="child in line.children" :key="child.id" class="c-order-line__detail">
                {{ child.kind === 'mitad' ? '½' : '·' }} {{ child.name }}<template v-if="child.variant_name && child.kind !== 'mitad'"> ({{ child.variant_name }})</template>
                <template v-for="(m, i) in child.modifiers" :key="i">, + {{ m.name }}</template>
                <template v-if="child.unit_price"> ({{ delta(child.unit_price) }})</template>
            </span>
            <span v-if="isHalf && line.half_and_half_surcharge" class="c-order-line__detail">
                + Suplemento mitad y mitad ({{ delta(line.half_and_half_surcharge) }})
            </span>
            <span v-if="line.notes" class="c-order-line__note">{{ line.notes }}</span>
            <!-- Descuento o invitación aplicados: qué, por qué y cuánto resta -->
            <span v-if="line.is_invitation && !line.voided_at" class="c-order-line__discount">
                Invitación<template v-if="line.discount_reason && line.discount_reason !== 'Invitación'"> · {{ line.discount_reason }}</template> · −{{ money(line.discount_amount) }}
            </span>
            <span v-else-if="line.discount_amount && !line.voided_at" class="c-order-line__discount">
                Descuento {{ discountLabel(line.discount_type, line.discount_value) }}<template v-if="line.discount_reason"> · {{ line.discount_reason }}</template> · −{{ money(line.discount_amount) }}
            </span>
            <span v-if="line.voided_at" class="c-order-line__detail">Anulada: {{ line.void_reason }}</span>
        </span>
        <span class="c-order-line__total">
            <template v-if="line.voided_at">{{ money(line.unit_price * line.quantity) }}</template>
            <template v-else-if="line.is_invitation">Invitación</template>
            <template v-else>
                <s v-if="line.discount_amount" class="c-order-line__gross">{{ money(line.line_total) }}</s>
                {{ money(line.line_total - line.discount_amount) }}
            </template>
        </span>
    </button>
</template>

<script setup>
import { computed } from 'vue';
import { delta, discountLabel, money } from '@/utils/format';

const props = defineProps({
    line: { type: Object, required: true },
    selected: { type: Boolean, default: false },
});
defineEmits(['select']);

const pending = computed(() => !props.line.sent_at && !props.line.voided_at);
const isHalf = computed(() => props.line.children?.some((c) => c.kind === 'mitad'));
</script>
