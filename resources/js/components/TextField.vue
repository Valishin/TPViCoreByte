<template>
    <label :class="['c-field', $attrs.class]">
        <span v-if="label" class="c-field__label">{{ label }}</span>
        <component
            :is="multiline ? 'textarea' : 'input'"
            v-keyboard="keyboard"
            v-bind="inputAttrs"
            class="c-field__input"
            :class="{ 'c-field__input--multiline': multiline }"
            :type="multiline ? undefined : type"
            :value="modelValue"
            :maxlength="maxlength"
            :placeholder="placeholder"
            :aria-invalid="shownError ? 'true' : undefined"
            :data-osk-hint="shownError || hint || undefined"
            @input="$emit('update:modelValue', $event.target.value)"
            @change="$emit('change', $event.target.value)"
            @blur="left = true"
        />
        <span v-if="shownError || hint" :class="['c-field__hint', { 'c-field__hint--error': shownError }]" aria-live="polite">{{ shownError || hint }}</span>
    </label>
</template>

<script setup>
/**
 * Campo de texto del TPV: en caja usa el teclado en pantalla (y nunca el del
 * sistema); en móvil, el del teléfono. El teclado sale numérico solo con
 * type="tel" o inputmode="numeric|decimal"; keyboard="numeric"/"text" lo fuerza.
 * error / hint: aviso bajo el campo, que también sale en el teclado en pantalla.
 * El error no sale mientras se rellena por primera vez: al salir del campo o
 * cuando el formulario ha intentado enviarse (validated).
 */
import { computed, ref, useAttrs } from 'vue';

defineOptions({ inheritAttrs: false });
// class va al contenedor (para colocar el campo entero); el resto, al <input>.
const attrs = useAttrs();
const inputAttrs = computed(() => {
    const { class: _class, ...rest } = attrs;
    return rest;
});
const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    label: { type: String, default: '' },
    type: { type: String, default: 'text' },
    keyboard: { type: String, default: null },
    maxlength: { type: [Number, String], default: undefined },
    placeholder: { type: String, default: undefined },
    multiline: { type: Boolean, default: false },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
    // Se ha intentado enviar el formulario: el error se ve aunque no se haya salido del campo.
    validated: { type: Boolean, default: false },
});
defineEmits(['update:modelValue', 'change']);

const left = ref(false);
const shownError = computed(() => (props.error && (left.value || props.validated) ? props.error : ''));
</script>
