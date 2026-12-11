<template>
    <div class="c-address-form">
        <div class="c-address-form__row">
            <TextField v-model="a.street" name="street" class="c-address-form__wide" label="Calle" :maxlength="255" placeholder="Calle de Atocha" />
            <TextField v-model="a.number" name="number" label="Número" :maxlength="20" />
        </div>
        <div class="c-address-form__row">
            <TextField v-model="a.floor_door" name="floor_door" label="Piso y puerta" :maxlength="50" placeholder="3º B" />
            <TextField
                v-model="a.postal_code"
                name="postal_code"
                label="Código postal"
                keyboard="numeric"
                inputmode="numeric"
                :maxlength="5"
                :hint="zoneHint"
                :error="zoneError"
                @update:model-value="suggestZone"
            />
            <TextField v-model="a.city" name="city" label="Municipio" :maxlength="255" :hint="province ? `Provincia: ${province}` : ''" @update:model-value="cityTouched = true" />
        </div>
        <TextField v-model="a.instructions" name="instructions" label="Indicaciones" :maxlength="500" placeholder="Portal verde, timbre roto…" />

        <p class="v-config__question">Zona de reparto</p>
        <div class="c-options">
            <button
                v-for="z in zones"
                :key="z.id"
                type="button"
                :class="['c-option', { 'c-option--selected': a.delivery_zone_id === z.id }]"
                @click="a.delivery_zone_id = z.id"
            >
                {{ z.name }}{{ z.id === suggestedId ? ' (por CP)' : '' }}
                <span class="c-option__extra">Envío {{ money(z.delivery_fee) }} · mín. {{ money(z.minimum_order) }}</span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import TextField from './TextField.vue';
import pos from '@/services/pos';
import { money } from '@/utils/format';

/** Dirección de entrega con la zona sugerida por el código postal. v-model: objeto dirección. */
const props = defineProps({ modelValue: { type: Object, default: () => ({}) } });
const emit = defineEmits(['update:modelValue']);

const a = reactive({ street: '', number: '', floor_door: '', postal_code: '', city: '', instructions: '', delivery_zone_id: null, ...props.modelValue });
const zones = ref([]);
const suggestedId = ref(null);
const checkedCp = ref('');
const province = ref('');
// El municipio se rellena solo con el CP mientras no se haya escrito a mano.
const cityTouched = ref(!!a.city);

// Zona por el CP, junto al campo (y en el teclado en pantalla mientras se escribe).
const zoneHint = computed(() => {
    const z = zones.value.find((zone) => zone.id === suggestedId.value);
    return z && a.postal_code === checkedCp.value ? `✓ ${z.name} · envío ${money(z.delivery_fee)}` : '';
});
const zoneError = computed(() => (a.postal_code?.length === 5 && a.postal_code === checkedCp.value && !suggestedId.value
    ? 'Ese CP no está en ninguna zona: elige una a mano.'
    : ''));

watch(a, () => emit('update:modelValue', { ...a }), { deep: true });

onMounted(async () => {
    const result = await pos.zones(a.postal_code).catch(() => ({ data: [] }));
    zones.value = result.data;
    suggestedId.value = result.suggested_id;
    checkedCp.value = a.postal_code;
    province.value = result.province ?? '';
});

let last = '';
async function suggestZone(cp) {
    if (!cp || cp.length !== 5) province.value = '';
    if (!cp || cp.length !== 5 || cp === last) return;
    last = cp;
    const result = await pos.zones(cp).catch(() => null);
    if (!result) return;
    zones.value = result.data;
    suggestedId.value = result.suggested_id;
    checkedCp.value = cp;
    province.value = result.province ?? '';
    if (result.city && (!cityTouched.value || !a.city)) a.city = result.city;
    if (result.suggested_id) a.delivery_zone_id = result.suggested_id;
}
</script>
