<template>
    <BottomSheet :open="!!line" :title="title" @close="close">
        <template v-if="line">
            <!-- Pendiente de enviar: cantidad, notas y anular sin preguntar -->
            <div v-if="pending" class="v-config__summary">
                <div class="v-config__row">
                    <strong>Cantidad</strong>
                    <span class="c-stepper">
                        <TpvButton variant="secondary" icon :disabled="line.quantity <= 1" aria-label="Menos" @click="setQty(line.quantity - 1)">−</TpvButton>
                        <span class="c-stepper__value">{{ line.quantity }}</span>
                        <TpvButton variant="secondary" icon aria-label="Más" @click="setQty(line.quantity + 1)">+</TpvButton>
                    </span>
                </div>
                <QuickNotes :key="line.id" v-model="note" :notes="quickNotes" @commit="saveNote" />
            </div>

            <!-- Ya enviada: solo anular, con motivo (única confirmación de la app) -->
            <div v-else-if="!line.voided_at" class="v-config__summary">
                <p class="v-config__rule">Ya se envió a cocina. Para cambiarla, anúlala (se imprime una ANULACIÓN) y añádela de nuevo.</p>
                <template v-if="line.quantity > 1">
                    <p class="v-config__question">¿Cuántas anulas?</p>
                    <div class="c-options">
                        <button
                            v-for="n in unitOptions"
                            :key="n"
                            type="button"
                            :class="['c-option', { 'c-option--selected': units === n }]"
                            @click="units = n"
                        >{{ n === line.quantity ? `Todas (${n})` : n === 1 ? 'Solo 1' : n }}</button>
                    </div>
                    <div v-if="line.quantity > 10" class="v-config__row">
                        <strong>Unidades</strong>
                        <span class="c-stepper">
                            <TpvButton variant="secondary" icon aria-label="Menos" :disabled="!units || units <= 1" @click="units = (units || 2) - 1">−</TpvButton>
                            <span class="c-stepper__value">{{ units || 0 }}/{{ line.quantity }}</span>
                            <TpvButton variant="secondary" icon aria-label="Más" :disabled="units >= line.quantity" @click="units = (units || 0) + 1">+</TpvButton>
                        </span>
                    </div>
                </template>
                <p class="v-config__question">Motivo de la anulación</p>
                <div class="c-options">
                    <button v-for="r in reasons" :key="r" type="button" :class="['c-option', { 'c-option--selected': reason === r }]" @click="reason = r">{{ r }}</button>
                </div>
                <TextField v-model="reason" label="Otro motivo" :maxlength="120" />
            </div>
            <p v-else class="v-config__rule">Línea anulada: {{ line.void_reason }}</p>
        </template>

        <template #footer>
            <TpvButton variant="ghost" @click="close">Cerrar</TpvButton>
            <TpvButton v-if="line && pending" variant="danger" block :loading="order.busy" @click="voidLine(null)">Quitar</TpvButton>
            <TpvButton
                v-else-if="line && !line.voided_at"
                variant="danger"
                block
                :disabled="!reason || (line.quantity > 1 && !units)"
                :loading="order.busy"
                @click="voidLine(reason)"
            >{{ voidLabel }}</TpvButton>
        </template>
    </BottomSheet>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import BottomSheet from './BottomSheet.vue';
import QuickNotes from './QuickNotes.vue';
import TextField from './TextField.vue';
import TpvButton from './TpvButton.vue';
import { useCatalogStore } from '@/stores/catalog';
import { useOrderStore } from '@/stores/order';
import { useNoticesStore } from '@/stores/notices';
import { errorMessage } from '@/services/pos';

const props = defineProps({ lineId: { type: Number, default: null } });
const emit = defineEmits(['close']);

const order = useOrderStore();
const notices = useNoticesStore();
const note = ref('');
const reason = ref('');

const reasons = ['Error del camarero', 'Cliente cambia de idea', 'Producto agotado', 'Tarda demasiado'];

// Siempre la versión actual del store (cambia tras cada acción).
const line = computed(() => order.lines.find((l) => l.id === props.lineId) ?? null);
const catalog = useCatalogStore();
const quickNotes = computed(() => catalog.quickNotesFor(line.value?.product_id));
const pending = computed(() => line.value && !line.value.sent_at && !line.value.voided_at);
const title = computed(() => (line.value ? `${line.value.quantity}× ${line.value.name}` : ''));
// Con varias unidades enviadas hay que decir cuántas se anulan (no se elige por defecto).
const units = ref(null);
const unitOptions = computed(() => {
    const q = line.value?.quantity ?? 1;
    return q <= 10 ? Array.from({ length: q }, (_, i) => i + 1) : [1, q];
});
const voidLabel = computed(() => {
    if (!line.value || line.value.quantity <= 1 || !units.value) return 'Anular y avisar a cocina';
    return units.value === line.value.quantity ? `Anular las ${units.value} y avisar a cocina` : `Anular ${units.value} y avisar a cocina`;
});

watch(() => props.lineId, () => {
    note.value = line.value?.notes ?? '';
    reason.value = '';
    units.value = line.value?.quantity === 1 ? 1 : null;
});

function close() {
    emit('close');
}
async function act(fn, done) {
    try {
        await fn();
        done?.();
    } catch (e) {
        notices.error(errorMessage(e));
    }
}
function setQty(quantity) {
    act(() => order.updateLine(line.value, { quantity }));
}
function saveNote(value) {
    note.value = value;
    if ((value || null) === (line.value.notes || null)) return;
    act(() => order.updateLine(line.value, { notes: value || null }));
}
function voidLine(why) {
    const total = line.value.quantity;
    const n = why && total > 1 ? units.value : null; // null = la línea entera
    act(() => order.voidLine(line.value, why, n && n < total ? n : null), () => {
        notices.success(why ? `Anulada${n && n < total ? ` ${n} de ${total}` : ''}: se ha avisado a cocina` : 'Quitada');
        close();
    });
}
</script>
