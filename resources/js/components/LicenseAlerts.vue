<template>
    <div v-if="notices.length" class="c-alerts" role="alert">
        <div v-for="(n, i) in notices" :key="i" :class="['c-alert', { 'c-alert--warning': n.level === 'warning' }]">
            <span class="c-alert__text">{{ n.text }}</span>
        </div>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import pos from '@/services/pos';

/**
 * Avisos de la licencia del equipo (sin activar, sin conexión, aviso de impago, caducada…).
 * El servidor decide quién los ve: en modo observar, solo encargados y administradores.
 * Se consultan cada 5 minutos.
 */
const notices = ref([]);
let timer = null;

async function load() {
    try {
        notices.value = await pos.licenseStatus();
    } catch {
        // sin conexión con el servidor: ya lo indica la barra superior
    }
}
onMounted(() => {
    load();
    timer = setInterval(load, 300_000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>
