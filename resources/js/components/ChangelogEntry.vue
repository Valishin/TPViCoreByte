<template>
    <div class="c-changelog">
        <section v-for="group in entry.groups" :key="group.type" class="c-changelog__group">
            <h3 class="c-changelog__type">
                <span :class="['c-changelog__tag', `c-changelog__tag--${group.type}`]"><span aria-hidden="true">{{ icons[group.type] }}</span> {{ group.label }}</span>
            </h3>
            <ul class="c-changelog__list">
                <li v-for="(text, i) in group.changes" :key="i" class="c-changelog__item">{{ text }}</li>
            </ul>
        </section>
        <p v-if="!entry.groups.length" class="c-changelog__empty">Esta versión no trae cambios a la vista.</p>
    </div>
</template>

<script setup>
/** Cambios de una versión, agrupados por tipo (Nuevo / Mejorado / Corregido). La etiqueta lleva texto e icono, no solo color. */
defineProps({ entry: { type: Object, required: true } });
const icons = { nuevo: '✚', mejorado: '▲', corregido: '✔' };
</script>
