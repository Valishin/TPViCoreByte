<template>
    <section class="c-about-section">
        <button type="button" class="c-about-section__toggle" :aria-expanded="open" @click="toggle">
            <span>{{ title }}</span>
            <span aria-hidden="true">{{ open ? '▲' : '▼' }}</span>
        </button>
        <div v-if="open" class="c-about-section__body"><slot /></div>
    </section>
</template>

<script setup>
import { ref } from 'vue';

/** Apartado plegable de «Acerca de». Avisa con «open» la primera vez que se abre (para cargar su contenido). */
defineProps({ title: { type: String, required: true } });
const emit = defineEmits(['open']);
const open = ref(false);
let seen = false;
function toggle() {
    open.value = !open.value;
    if (open.value && !seen) {
        seen = true;
        emit('open');
    }
}
</script>
