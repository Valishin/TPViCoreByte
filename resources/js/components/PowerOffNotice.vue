<template>
    <!-- Todas las pantallas: el equipo se está apagando o reiniciando -->
    <div v-if="ui.powerOff" class="c-power-off" role="alertdialog" aria-live="assertive">
        <p class="c-power-off__title">{{ ui.powerOff === 'reiniciar' ? 'La TPV se está reiniciando' : 'La TPV se está apagando' }}</p>
        <p class="c-power-off__text">
            {{ ui.powerOff === 'reiniciar' ? 'Vuelve a estar lista en unos minutos.' : 'Para volver a usarla hay que encender el equipo con su botón de encendido.' }}
        </p>
    </div>
</template>

<script setup>
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();
</script>
