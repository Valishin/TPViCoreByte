<template>
    <button
        type="button"
        :class="[
            'c-table-card',
            `c-table-card--${table.status}`,
            {
                'c-table-card--plan': plan,
                [`c-table-card--${density}`]: plan,
                [`c-table-card--shape-${table.shape}`]: plan && table.shape,
                'c-table-card--round': !plan && table.shape === 'redonda',
                'c-table-card--grouped': group,
                [`c-table-card--${mark}`]: mark,
            },
        ]"
        :style="[style, group ? { '--group-color': groupColor(group) } : null, plan ? fit : null]"
        :aria-label="ariaLabel"
        :aria-pressed="mark === 'selected' ? 'true' : mark === 'selectable' ? 'false' : undefined"
        :aria-disabled="mark === 'disabled' || mark === 'current' ? 'true' : undefined"
        @click="$emit('select', table)"
    >
        <!-- En el plano la forma gira; el contenido queda siempre horizontal y legible -->
        <span v-if="plan" class="c-table-card__shape" :style="rotate ? { transform: `rotate(${rotate}deg)` } : null" aria-hidden="true"></span>
        <span class="c-table-card__body">
            <span class="c-table-card__head">
                <span class="c-table-card__name">{{ table.name }}</span>
                <span v-if="group && density !== 'mini'" class="c-table-card__group">{{ group.label }}</span>
            </span>
            <span v-if="mark === 'selected'" class="c-table-card__check" aria-hidden="true">✓</span>
            <span v-if="mark === 'current' && density !== 'mini'" class="c-table-card__note">Esta mesa</span>
            <span v-else-if="note && density !== 'mini'" class="c-table-card__note">{{ note }}</span>
            <template v-if="table.order">
                <span v-if="group && !group.is_main" class="c-table-card__total">
                    <template v-if="density === 'full'">Con mesa {{ mainName }}</template>
                    <template v-else>{{ group.label }}</template>
                </span>
                <span v-else class="c-table-card__total">{{ money(table.total ?? table.order.total) }}</span>
                <span v-if="accounts > 1 && density !== 'mini'" class="c-table-card__accounts">
                    {{ accounts }}<template v-if="density === 'full'"> cuentas</template><template v-else> ctas.</template>
                </span>
                <span v-if="density === 'full'" class="c-table-card__meta">
                    <span>{{ duration(minutes) }}<template v-if="table.order.guests"> · {{ table.order.guests }}p</template></span>
                    <span
                        v-if="table.order.waiter"
                        class="c-table-card__waiter"
                        :style="{ background: table.order.waiter.color }"
                        :title="table.order.waiter.name"
                    >{{ table.order.waiter.initials }}</span>
                </span>
            </template>
            <span v-else-if="density !== 'mini'" class="c-table-card__meta">
                <span class="c-table-card__seats">{{ table.seats }} {{ density === 'full' ? 'plazas' : 'p' }}</span>
            </span>
        </span>
    </button>
</template>

<script setup>
import { computed } from 'vue';
import { duration, minutesSince, money } from '@/utils/format';
import { groupColor } from '@/utils/tableGroups';

const props = defineProps({
    table: { type: Object, required: true },
    now: { type: Number, default: () => Date.now() },
    style: { type: Object, default: null },
    // Modo selección (unir mesas): selectable | selected | current | disabled
    mark: { type: String, default: null },
    note: { type: String, default: '' },
    mainName: { type: String, default: '' },
    // Plano a escala: forma (que gira) + contenido según lo que cabe (full | compact | mini).
    plan: { type: Boolean, default: false },
    density: { type: String, default: 'full' },
    rotate: { type: Number, default: 0 },
});
defineEmits(['select']);

const labels = { libre: 'libre', ocupada: 'ocupada', cuenta_pedida: 'cuenta pedida', fuera_servicio: 'fuera de servicio' };
const statusLabel = computed(() => labels[props.table.status] ?? props.table.status);
const minutes = computed(() => minutesSince(props.table.order?.opened_at, props.now));
const accounts = computed(() => props.table.orders?.length ?? (props.table.order ? 1 : 0));
const group = computed(() => props.table.group);
// Plano: la letra se ajusta a lo largo del texto para que nunca se corte («Taburete 1», «1.234,50 €»).
const fit = computed(() => ({
    '--name-chars': Math.max(2, String(props.table.name ?? '').length),
    '--total-chars': Math.max(6, money(props.table.total ?? props.table.order?.total ?? 0).length),
}));
// La etiqueta accesible lo cuenta todo, aunque la mesa sea pequeña y no lo enseñe.
const ariaLabel = computed(() => {
    const parts = [`Mesa ${props.table.name}`, statusLabel.value];
    if (group.value) parts.push(`unida: mesas ${group.value.label}`);
    if (props.table.order && !(group.value && !group.value.is_main)) parts.push(money(props.table.total ?? props.table.order.total));
    if (accounts.value > 1) parts.push(`${accounts.value} cuentas`);
    if (props.table.order?.guests) parts.push(`${props.table.order.guests} comensales`);
    if (props.mark === 'current') parts.push('esta mesa');
    if (props.mark === 'selected') parts.push('elegida');
    if (props.note) parts.push(props.note);
    return parts.join(', ');
});
</script>
