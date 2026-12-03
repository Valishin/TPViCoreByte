<template>
    <!-- Todas las pantallas: el equipo se está apagando -->
    <div v-if="ui.powerOff" class="c-power-off" role="alertdialog" aria-live="assertive">
        <p class="c-power-off__title">La TPV se está apagando</p>
        <p class="c-power-off__text">Para volver a usarla hay que encender el equipo con su botón de encendido.</p>
    </div>
</template>

<script setup>
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();
</script>
