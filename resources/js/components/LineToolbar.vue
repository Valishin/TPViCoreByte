<template>
    <div class="c-line-toolbar" role="group" :aria-label="`Acciones de ${line.name}`">
        <!-- Sin enviar y con varias unidades: quitar una o todas, sin más preguntas. -->
        <template v-if="pending && line.quantity > 1">
            <TpvButton v-for="opt in [1, line.quantity]" :key="opt" variant="danger" size="sm" :loading="busy === `void-${opt}`" @click="$emit('void', opt)">
                <svg class="c-line-toolbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path :d="trash" fill="currentColor" /></svg>
                {{ opt === 1 ? 'Quitar 1' : `Quitar las ${opt}` }}
            </TpvButton>
        </template>
        <TpvButton v-else variant="danger" size="sm" :loading="busy === 'void'" @click="$emit('void', null)">
            <!-- Papelera en SVG: el kiosko (Debian, fuente DejaVu) no tiene el emoji 🗑. -->
            <svg class="c-line-toolbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path :d="trash" fill="currentColor" /></svg>
            {{ pending ? 'Quitar' : 'Anular' }}
        </TpvButton>
        <TpvButton v-if="pending" variant="secondary" size="sm" @click="$emit('edit')">✎ Cantidad y notas</TpvButton>
        <TpvButton v-if="line.is_invitation || line.discount_amount" variant="secondary" size="sm" :loading="busy === 'discount'" @click="$emit('remove-discount')">
            ✕ Quitar {{ line.is_invitation ? 'invitación' : 'descuento' }}
        </TpvButton>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import TpvButton from './TpvButton.vue';

/**
 * Acciones del producto tocado en la comanda: la papelera deja claro que es
 * para quitarlo (sin enviar) o anularlo (enviado: pide motivo e imprime la
 * ANULACIÓN). También editar y quitar un descuento o invitación.
 */
const props = defineProps({
    line: { type: Object, required: true },
    busy: { type: String, default: null },
});
defineEmits(['void', 'edit', 'remove-discount']);

const pending = computed(() => !props.line.sent_at && !props.line.voided_at);
const trash = 'M9 3h6l1 2h4v2H4V5h4l1-2zM6 9h12l-1 12H7L6 9zm4 2v8h2v-8h-2zm4 0v8h2v-8h-2z';
</script>
