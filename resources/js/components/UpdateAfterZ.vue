<template>
    <!-- Tras el cierre Z con una actualización pendiente: se instala sola a los 60 s -->
    <ModalDialog :open="open" title="Actualización del TPV" @close="close">
        <p class="c-update__lead">
            Hay una actualización (versión <strong>{{ status?.pending?.version }}</strong>).
            <template v-if="!blocked">Se instalará en <strong class="c-update__count">{{ left }} s</strong>; tarda unos minutos.</template>
        </p>
        <p class="c-update__warn">No apagues el equipo</p>

        <div v-if="withLines.length" class="c-update__blocked" role="alert">
            <strong>No se instalará esta vez:</strong> hay pedidos abiertos con productos
            ({{ withLines.join(', ') }}). Se queda para el próximo cierre.
        </div>
        <p v-else-if="emptyCount" class="c-update__note">
            Hay {{ emptyCount }} {{ emptyCount === 1 ? 'pedido vacío abierto' : 'pedidos vacíos abiertos' }} (sin productos): impiden actualizar.
        </p>
        <p v-if="done" class="c-update__note" role="status">{{ done }}</p>
        <p v-if="failed" class="c-update__error" role="alert">{{ failed }}</p>

        <!-- En cuanto se pide la instalación (botón o fin de la cuenta atrás), nada más se puede pulsar -->
        <template #actions>
            <TpvButton v-if="canPostpone" variant="ghost" :disabled="locked" :loading="busy === 'postpone'" @click="postpone">Posponer hasta el próximo cierre</TpvButton>
            <TpvButton v-if="emptyCount && !withLines.length" variant="primary" size="lg" :disabled="locked" :loading="starting || busy === 'empty'" @click="install(true)">
                Cancelar pedidos vacíos y actualizar
            </TpvButton>
            <TpvButton v-else-if="!blocked" variant="primary" size="lg" :disabled="locked" :loading="starting || busy === 'install'" @click="install(false)">Instalar ahora</TpvButton>
            <TpvButton v-else variant="primary" :disabled="locked" @click="close">Entendido</TpvButton>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ModalDialog from './ModalDialog.vue';
import TpvButton from './TpvButton.vue';
import pos, { errorCode, errorMessage } from '@/services/pos';
import { isCancelled, useAuthorizeStore } from '@/stores/authorize';
import { useNoticesStore } from '@/stores/notices';

/**
 * Aviso tras el cierre Z (docs/actualizar-a-mano.md). La instala el equipo
 * (tpv-vigilante) a los 60 s si no hay pedidos abiertos; aquí se puede adelantar,
 * cancelar los pedidos vacíos o posponerla (encargado/admin o con su PIN).
 * Al empezar, todas las pantallas pasan solas a «Actualizando».
 */
const props = defineProps({
    // Estado de /api/actualizacion (o null)
    status: { type: Object, default: null },
});
const emit = defineEmits(['close']);

const authorize = useAuthorizeStore();
const notices = useNoticesStore();
const open = ref(false);
const left = ref(60);
const busy = ref(null);
const done = ref('');
const failed = ref('');
// La instalación ya está pedida (botón, fin de la cuenta atrás o desde otra pantalla).
const starting = ref(false);
const locked = computed(() => starting.value || busy.value !== null);
let timer;

const withLines = computed(() => props.status?.blockers?.with_lines ?? []);
const emptyCount = computed(() => props.status?.blockers?.empty ?? 0);
const blocked = computed(() => withLines.value.length > 0);
const canPostpone = computed(() => !blocked.value);

watch(
    () => props.status,
    (s) => {
        clearInterval(timer);
        open.value = Boolean(s?.due && s?.pending && s.pending.estado !== 'fallida');
        if (!open.value) return;
        done.value = '';
        failed.value = '';
        starting.value = Boolean(s.in_progress);
        if (starting.value) done.value = 'Preparando la actualización…';
        left.value = s.seconds_left ?? 60;
        timer = setInterval(() => (left.value = Math.max(0, left.value - 1)), 1000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));

// Fin de la cuenta atrás: el equipo la instala solo (si no hay pedidos); aquí ya no se toca nada.
watch(left, (value) => {
    if (value === 0 && open.value && !blocked.value && !starting.value) markStarting();
});
function markStarting(message = 'Preparando la actualización…') {
    starting.value = true;
    failed.value = '';
    done.value = message;
}

function close() {
    clearInterval(timer);
    open.value = false;
    emit('close');
}

async function install(cancelEmpty) {
    if (locked.value) return;   // nada se pulsa dos veces
    busy.value = cancelEmpty ? 'empty' : 'install';
    markStarting();
    try {
        const r = await pos.installUpdate(cancelEmpty);
        done.value = r.vacios_cancelados
            ? `Cancelados ${r.vacios_cancelados} pedidos vacíos. Preparando la actualización…`
            : 'Preparando la actualización…';
        left.value = 0;
    } catch (e) {
        if (errorCode(e) === 'update_in_progress') {
            markStarting(errorMessage(e));   // ya pedida desde otra pantalla: sigue bloqueado
        } else {
            // Falló antes de empezar (red…): se puede volver a intentar.
            starting.value = false;
            done.value = '';
            failed.value = `No se ha podido pedir la actualización: ${errorMessage(e)}`;
            notices.error(failed.value);
        }
    } finally {
        busy.value = null;
    }
}

async function postpone() {
    if (locked.value) return;
    busy.value = 'postpone';
    failed.value = '';
    try {
        await authorize.withAuthorization('posponer_actualizacion', (token) => pos.postponeUpdate({ authorization_token: token }));
        notices.success('Actualización pospuesta hasta el próximo cierre de caja');
        close();
    } catch (e) {
        if (errorCode(e) === 'update_in_progress') markStarting(errorMessage(e));
        else if (!isCancelled(e)) {
            failed.value = errorMessage(e);
            notices.error(failed.value);
        }
    } finally {
        busy.value = null;
    }
}
</script>
