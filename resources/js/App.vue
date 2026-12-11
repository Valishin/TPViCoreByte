<template>
    <template v-if="showShell">
        <TopBar :title="title" @lock="lock" />
        <PrintAlerts v-if="!session.isCourier" />
        <VerifactuAlerts v-if="!session.isCourier" />
        <LicenseAlerts v-if="!session.isCourier" />
        <TimeAlerts v-if="!session.isCourier && session.settings?.time_alerts?.enabled" />
        <UpdateBanner v-if="session.user" />
    </template>
    <RouterView />
    <AuthorizeModal />
    <AmountConfirmModal />
    <ToastHost />
    <OnScreenKeyboard />
    <!-- Sin la dirección de los móviles en el cobro: usa toda la altura y la etiqueta tapaba el TOTAL -->
    <LanAddress v-if="ui.isPos && route.meta.lanAddress !== false" />
    <CashPrompt v-if="ui.isPos" />
    <PowerOffNotice />
    <WhatsNewDialog v-if="showShell" />
</template>

<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AmountConfirmModal from '@/components/AmountConfirmModal.vue';
import AuthorizeModal from '@/components/AuthorizeModal.vue';
import CashPrompt from '@/components/CashPrompt.vue';
import PowerOffNotice from '@/components/PowerOffNotice.vue';
import LanAddress from '@/components/LanAddress.vue';
import LicenseAlerts from '@/components/LicenseAlerts.vue';
import OnScreenKeyboard from '@/components/OnScreenKeyboard.vue';
import PrintAlerts from '@/components/PrintAlerts.vue';
import VerifactuAlerts from '@/components/VerifactuAlerts.vue';
import TimeAlerts from '@/components/TimeAlerts.vue';
import UpdateBanner from '@/components/UpdateBanner.vue';
import WhatsNewDialog from '@/components/WhatsNewDialog.vue';
import ToastHost from '@/components/ToastHost.vue';
import TopBar from '@/components/TopBar.vue';
import { useInactivity } from '@/composables/useInactivity';
import { layerOpen } from '@/composables/useLayer';
import { onUnauthenticated } from '@/services/api';
import { useCatalogStore } from '@/stores/catalog';
import { useNoticesStore } from '@/stores/notices';
import { useRealtimeStore } from '@/stores/realtime';
import { useSessionStore } from '@/stores/session';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const realtime = useRealtimeStore();
const notices = useNoticesStore();
const catalog = useCatalogStore();
const ui = useUiStore();
ui.applyTheme();

const showShell = computed(() => session.isLoggedIn && !route.meta.public);
const title = computed(() => session.settings?.trade_name ?? 'TPV');

// Al entrar: tiempo real, avisos de impresión y carta (desde la caché si no ha cambiado).
watch(
    () => session.user?.id,
    (id) => {
        if (id) {
            realtime.start();
            // El repartidor solo usa "Mis repartos": sin carta ni avisos de impresión.
            if (!session.isCourier) {
                notices.loadPrinting().catch(() => {});
                catalog.load().catch(() => {});
            }
        } else {
            realtime.stop();
        }
    },
    { immediate: true },
);

async function lock() {
    await session.lock(route.fullPath);
    router.replace('/entrar');
}

// Sesión cerrada en el servidor (la TPV ha arrancado de nuevo, ha caducado…): pantalla de PIN.
onUnauthenticated(() => {
    if (session.expire(route.fullPath)) router.replace('/entrar');
});

// Con una ventana abierta, la pantalla de debajo no recibe toques ni teclas.
watch(layerOpen, (open) => document.getElementById('app')?.toggleAttribute('inert', open));

useInactivity(() => session.lockMinutes, lock, () => session.isLoggedIn && !route.meta.public);
</script>
