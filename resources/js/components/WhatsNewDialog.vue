<template>
    <ModalDialog :open="!!entry" :title="`Novedades de la versión ${entry?.version ?? ''}`" @close="seen">
        <ChangelogEntry v-if="entry" :entry="entry" />
        <template #actions>
            <TpvButton variant="secondary" size="lg" @click="more">Ver todas</TpvButton>
            <TpvButton variant="primary" size="lg" @click="seen">Entendido</TpvButton>
        </template>
    </ModalDialog>
</template>

<script setup>
import { onMounted, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import ChangelogEntry from '@/components/ChangelogEntry.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import TpvButton from '@/components/TpvButton.vue';
import pos from '@/services/pos';

/**
 * «Novedades de la versión X» la primera vez que se entra en este equipo (o móvil) después de una
 * actualización. La última versión vista se guarda en el propio dispositivo. Se cierra con un toque
 * (también tocando fuera) para no estorbar en pleno servicio, y no vuelve a salir.
 */
const SEEN_KEY = 'tpv.novedades.vista';

const router = useRouter();
const entry = shallowRef(null);

function seen() {
    if (entry.value) localStorage.setItem(SEEN_KEY, entry.value.version);
    entry.value = null;
}
function more() {
    seen();
    router.push('/acerca');
}

onMounted(async () => {
    const news = await pos.news().catch(() => null);
    const current = news?.current;
    if (!current?.groups?.length || localStorage.getItem(SEEN_KEY) === current.version) return;
    entry.value = current;
});
</script>
