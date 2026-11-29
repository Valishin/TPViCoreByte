<template>
    <!-- Elemento decorativo del plano (barra, pared, puerta…): no se selecciona en caja -->
    <span :class="['c-floor-fixture', `c-floor-fixture--${fixture.kind}`]" aria-hidden="true">
        <svg v-if="icon" class="c-floor-fixture__icon" viewBox="0 0 24 24" preserveAspectRatio="xMidYMid meet">
            <path v-for="(d, i) in icon" :key="i" :d="d" />
        </svg>
        <span v-if="text" class="c-floor-fixture__text">{{ text }}</span>
    </span>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    fixture: { type: Object, required: true },
});

// Iconos de trazo simple (sin emojis: el kiosco solo tiene fuentes DejaVu).
const ICONS = {
    puerta: ['M4 21V3h9v18', 'M13 21a9 9 0 0 0-9-9'],
    planta: ['M12 21v-8', 'M12 13c-4 0-6-3-6-7 4 0 6 3 6 7z', 'M12 13c4 0 6-3 6-7-4 0-6 3-6 7z', 'M8 21h8'],
    sombrilla: ['M3 12a9 9 0 0 1 18 0z', 'M12 3v18', 'M7.5 12 12 3l4.5 9'],
    cocina: ['M6 10h12v10H6z', 'M8 10V7a4 4 0 0 1 8 0v3', 'M9 14h6'],
    columna: [],
};
const LABELS = { barra: 'Barra', cocina: 'Cocina' };

const icon = computed(() => (ICONS[props.fixture.kind]?.length ? ICONS[props.fixture.kind] : null));
const text = computed(() => props.fixture.label || LABELS[props.fixture.kind] || '');
</script>
