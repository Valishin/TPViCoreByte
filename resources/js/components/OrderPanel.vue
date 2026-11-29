<template>
    <div class="v-order__panel">
        <div class="v-order__lines">
            <p v-if="!order.lines.length" class="v-order__empty">Toca un producto para añadirlo.</p>

            <!-- Pendientes de enviar: arriba y destacadas -->
            <template v-if="order.pending.length">
                <div class="c-order-group c-order-group--pending">
                    <span>Pendiente de enviar ({{ order.pendingCount }})</span>
                </div>
                <template v-for="line in order.pending" :key="line.id">
                    <OrderLine :line="line" :selected="activeId === line.id" @select="toggle(line)" />
                    <LineToolbar v-if="activeId === line.id && !line.voided_at" :data-toolbar="line.id" :line="line" :busy="busy" @void="voidLine(line, $event)" @edit="edit(line)" @remove-discount="removeDiscount(line)" />
                </template>
            </template>

            <!-- Envíos, del más reciente al más antiguo -->
            <template v-for="send in order.sends" :key="send.number">
                <div class="c-order-group">
                    <span>{{ ordinal(send.number) }} envío · {{ time(send.sent_at) }}</span>
                    <span class="c-order-group__jobs">
                        <button
                            v-for="job in send.jobs"
                            :key="job.id"
                            type="button"
                            :class="['c-badge', badgeClass(job)]"
                            :title="job.error || ''"
                            @click="job.status === 'fallido' && $emit('failed-job', job)"
                        >
                            {{ job.printer?.name }} {{ statusIcon(job) }}
                        </button>
                    </span>
                </div>
                <template v-for="line in send.lines" :key="line.id">
                    <OrderLine :line="line" :selected="activeId === line.id" @select="toggle(line)" />
                    <LineToolbar v-if="activeId === line.id && !line.voided_at" :data-toolbar="line.id" :line="line" :busy="busy" @void="voidLine(line, $event)" @edit="edit(line)" @remove-discount="removeDiscount(line)" />
                </template>
            </template>
        </div>

        <!-- Descuentos aplicados: se ven antes de ir a cobrar -->
        <div v-if="o && (o.lines_discount || o.discount_amount)" class="v-order__subtotals">
            <div class="v-order__subtotal"><span>Suma</span><span>{{ money(o.lines_gross) }}</span></div>
            <div v-if="o.lines_discount" class="v-order__subtotal v-order__subtotal--discount">
                <span>Descuentos e invitaciones</span><span>−{{ money(o.lines_discount) }}</span>
            </div>
            <div v-if="o.discount_amount" class="v-order__subtotal v-order__subtotal--discount">
                <span>Descuento al pedido {{ discountLabel(o.discount_type, o.discount_value) }}<template v-if="o.discount_reason"> · {{ o.discount_reason }}</template></span>
                <span class="v-order__subtotal-amount">
                    −{{ money(o.discount_amount) }}
                    <TpvButton variant="secondary" size="sm" :loading="busy === 'order'" aria-label="Quitar el descuento al pedido" @click="removeOrderDiscount">✕ Quitar</TpvButton>
                </span>
            </div>
        </div>
        <div class="v-order__totals">
            <span>Total</span>
            <span>{{ money(order.order?.total ?? 0) }}</span>
        </div>
        <div class="v-order__send">
            <TpvButton
                variant="primary"
                size="lg"
                block
                :disabled="!order.pendingCount"
                :loading="sending"
                :count="order.pendingCount || null"
                @click="$emit('send')"
            >
                Enviar
            </TpvButton>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue';
import LineToolbar from './LineToolbar.vue';
import OrderLine from './OrderLine.vue';
import TpvButton from './TpvButton.vue';
import pos, { errorMessage } from '@/services/pos';
import { useNoticesStore } from '@/stores/notices';
import { useOrderStore } from '@/stores/order';
import { discountLabel, money, ordinal, time } from '@/utils/format';

defineProps({ sending: { type: Boolean, default: false } });
const emit = defineEmits(['select-line', 'send', 'failed-job']);

const order = useOrderStore();
const notices = useNoticesStore();
const o = computed(() => order.order);

// Producto tocado: debajo salen sus acciones (papelera, editar, quitar descuento).
const activeId = ref(null);
const busy = ref(null);
function toggle(line) {
    if (line.voided_at) return;
    activeId.value = activeId.value === line.id ? null : line.id;
    // Que sus botones se vean enteros (la lista tiene su propio scroll).
    if (activeId.value) nextTick(() => document.querySelector(`[data-toolbar="${line.id}"]`)?.scrollIntoView({ block: 'nearest' }));
}
async function act(kind, fn, ok) {
    busy.value = kind;
    try {
        const result = await fn();
        if (result?.id && result?.lines) order.order = result;
        ok?.();
    } catch (e) {
        notices.error(errorMessage(e));
    } finally {
        busy.value = null;
    }
}
/**
 * Sin enviar: se quita al momento (units: 1 o todas). Enviado: hoja con el
 * motivo y, si hay varias, cuántas (imprime la ANULACIÓN).
 */
function voidLine(line, units = null) {
    if (line.sent_at) {
        emit('select-line', line);
        return;
    }
    const whole = !units || units >= line.quantity;
    act(units ? `void-${units}` : 'void', () => order.voidLine(line, null, whole ? null : units), () => {
        if (whole) activeId.value = null;
        notices.success(whole ? 'Quitado' : `Quitado 1 · quedan ${line.quantity - units}`);
    });
}
function edit(line) {
    emit('select-line', line);
}
function removeDiscount(line) {
    act('discount', () => pos.discountLine(line.id, { type: 'porcentaje', value: 0 }), () => notices.success(line.is_invitation ? 'Invitación quitada' : 'Descuento quitado'));
}
function removeOrderDiscount() {
    act('order', () => pos.discountOrder(o.value.id, { type: 'porcentaje', value: 0 }), () => notices.success('Descuento al pedido quitado'));
}

function badgeClass(job) {
    return { impreso: 'c-badge--ok', fallido: 'c-badge--error', pendiente: 'c-badge--pending' }[job.status];
}
function statusIcon(job) {
    return { impreso: '✓', fallido: '✗ reintentar', pendiente: '…' }[job.status];
}
</script>
