<template>
    <!-- En las demás pantallas (otras cajas, móviles): la actualización empieza en breve -->
    <p v-if="visible" class="c-update-banner" role="status">
        Actualización a la versión {{ status.pending.version }} en {{ left }} s. No apagues el equipo.
    </p>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import pos from '@/services/pos';
import { useRealtimeStore } from '@/stores/realtime';
import { useUiStore } from '@/stores/ui';

/** Tras un cierre Z con actualización pendiente (lo avisa cash.changed): franja con la cuenta atrás. */
const realtime = useRealtimeStore();
const ui = useUiStore();
const status = ref(null);
const left = ref(0);
let timer;

async function load() {
    try {
        status.value = await pos.updateStatus();
    } catch {
        status.value = null;
    }
    clearInterval(timer);
    left.value = status.value?.seconds_left ?? 0;
    if (left.value > 0) timer = setInterval(() => (left.value = Math.max(0, left.value - 1)), 1000);
}
const visible = computed(() => Boolean(status.value?.due && status.value.pending?.estado !== 'fallida'
    && !status.value.blockers?.with_lines?.length && left.value > 0 && !ui.updateDialogOpen));

onMounted(load);
watch(() => realtime.cashVersion, load);
onBeforeUnmount(() => clearInterval(timer));
</script>
