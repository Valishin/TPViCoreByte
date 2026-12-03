<template>
    <!-- «Apagar TPV» / «Reiniciar TPV» (solo en la caja del propio equipo) -->
    <ModalDialog :open="!!action" :title="action === 'reiniciar' ? 'Reiniciar la TPV' : 'Apagar la TPV'" @close="cancel">
        <p class="c-power__lead">{{ question }}</p>
        <p v-if="warning" class="c-power__warning" role="status">{{ warning }}</p>
        <p v-if="error" class="c-power__error" role="alert">{{ error }}</p>

        <template #actions>
            <TpvButton data-layer-focus variant="secondary" size="lg" :disabled="busy" @click="cancel">Cancelar</TpvButton>
            <TpvButton variant="danger" size="lg" :disabled="busy || blocked" :loading="busy" @click="confirm">
                {{ busy ? (action === 'reiniciar' ? 'Reiniciando…' : 'Apagando…') : action === 'reiniciar' ? 'Reiniciar' : 'Apagar' }}
            </TpvButton>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import ModalDialog from './ModalDialog.vue';
import TpvButton from './TpvButton.vue';
import { goToRestartScreen } from '@/utils/updateScreen';
import { useUiStore } from '@/stores/ui';
import pos, { errorMessage } from '@/services/pos';
import { isCancelled, useAuthorizeStore } from '@/stores/authorize';

/**
 * Confirmación de apagar el equipo o reiniciar la aplicación. «Cancelar» es el botón por defecto. Con
 * caja o pedidos abiertos se avisa, pero se deja apagar: no se pierde nada. Encargado o
 * admin (un camarero, con el PIN del encargado). Al confirmar, nada más se puede pulsar.
 */
const props = defineProps({
    // 'apagar' | 'reiniciar' | null
    action: { type: String, default: null },
});
const emit = defineEmits(['close']);

const authorize = useAuthorizeStore();
const status = ref(null);
const busy = ref(false);
const error = ref('');

const question = computed(() =>
    props.action === 'reiniciar'
        ? 'Se reiniciará la aplicación TPV (no el equipo). Tardará menos de un minuto.'
        : '¿Seguro que quieres apagar la TPV? Se apagará el equipo. Para volver a usarla habrá que encenderlo con el botón de encendido.',
);
const blocked = computed(() => !!(status.value?.update_in_progress || status.value?.restore_in_progress));
const warning = computed(() => {
    const s = status.value;
    if (!s) return '';
    if (s.update_in_progress) return 'Hay una actualización en marcha; espera a que termine.';
    if (s.restore_in_progress) return 'Hay una restauración de copia en marcha; espera a que termine.';
    const parts = [];
    if (s.cash_open) parts.push('la caja está abierta');
    if (s.open_orders) parts.push(`hay ${s.open_orders} ${s.open_orders === 1 ? 'pedido abierto' : 'pedidos abiertos'}`);
    if (!parts.length) return '';
    const text = parts.join(' y ');
    return `${text.charAt(0).toUpperCase()}${text.slice(1)}; no se pierde nada, seguirán así al ${props.action === 'reiniciar' ? 'volver' : 'encender'}.`;
});

watch(
    () => props.action,
    async (action) => {
        error.value = '';
        busy.value = false;
        status.value = null;
        if (!action) return;
        try {
            status.value = await pos.powerStatus();
        } catch {
            // Sin el estado se puede apagar igual (el servidor vuelve a comprobarlo todo).
        }
    },
    { immediate: true },
);

function cancel() {
    if (!busy.value) emit('close');
}

async function confirm() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await authorize.withAuthorization('apagar_equipo', (token) => pos.powerOff({ accion: props.action, authorization_token: token }));
        // Sin esperar al aviso en tiempo real (puede no haber conexión): la sesión ya está cerrada.
        if (props.action === 'reiniciar') goToRestartScreen();
        else useUiStore().powerOff = true;
    } catch (e) {
        busy.value = false;
        if (!isCancelled(e)) error.value = errorMessage(e);
    }
}
</script>
