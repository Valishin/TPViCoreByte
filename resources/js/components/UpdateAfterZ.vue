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
        <p v-if="done" class="c-update__note">{{ done }}</p>

        <template #actions>
            <TpvButton v-if="canPostpone" variant="ghost" :loading="busy === 'postpone'" @click="postpone">Posponer hasta el próximo cierre</TpvButton>
            <TpvButton v-if="emptyCount && !withLines.length" variant="primary" size="lg" :loading="busy === 'empty'" @click="install(true)">
                Cancelar pedidos vacíos y actualizar
            </TpvButton>
            <TpvButton v-else-if="!blocked" variant="primary" size="lg" :loading="busy === 'install'" @click="install(false)">Instalar ahora</TpvButton>
            <TpvButton v-else variant="primary" @click="close">Entendido</TpvButton>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ModalDialog from './ModalDialog.vue';
import TpvButton from './TpvButton.vue';
import pos, { errorMessage } from '@/services/pos';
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
        left.value = s.seconds_left ?? 60;
        timer = setInterval(() => (left.value = Math.max(0, left.value - 1)), 1000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));

function close() {
    clearInterval(timer);
    open.value = false;
    emit('close');
}

async function install(cancelEmpty) {
    busy.value = cancelEmpty ? 'empty' : 'install';
    try {
        const r = await pos.installUpdate(cancelEmpty);
        done.value = r.vacios_cancelados ? `Cancelados ${r.vacios_cancelados} pedidos vacíos. Empieza la actualización…` : 'Empieza la actualización…';
        left.value = 0;
    } catch (e) {
        notices.error(errorMessage(e));
    } finally {
        busy.value = null;
    }
}

async function postpone() {
    busy.value = 'postpone';
    try {
        await authorize.withAuthorization('posponer_actualizacion', (token) => pos.postponeUpdate({ authorization_token: token }));
        notices.success('Actualización pospuesta hasta el próximo cierre de caja');
        close();
    } catch (e) {
        if (!isCancelled(e)) notices.error(errorMessage(e));
    } finally {
        busy.value = null;
    }
}
</script>
