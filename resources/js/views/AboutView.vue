<template>
    <main class="v-about">
        <header class="v-order__header">
            <TpvButton variant="secondary" @click="router.back()">← Volver</TpvButton>
            <div class="v-order__where">Acerca de</div>
        </header>
        <section v-if="data" class="v-about__body">
            <h2 class="v-about__title">Producto</h2>
            <dl class="v-about__facts">
                <dt>Programa</dt><dd>{{ data.product.name }} ({{ data.product.id }})</dd>
                <dt>Versión</dt><dd>{{ data.product.version }}<template v-if="data.product.version_date"> · del {{ data.product.version_date }}</template></dd>
                <dt>ID del equipo</dt><dd>{{ data.product.equipment }}</dd>
                <dt>Instalación</dt><dd>{{ data.product.installation }}</dd>
            </dl>

            <h2 class="v-about__title">Fabricante y comercializador</h2>
            <dl class="v-about__facts">
                <dt>Titular</dt><dd>{{ data.manufacturer.name }} ({{ data.manufacturer.trade_name }})</dd>
                <dt>NIF</dt><dd>{{ data.manufacturer.nif }}</dd>
                <dt>Domicilio fiscal</dt><dd>{{ data.manufacturer.address }}</dd>
                <dt>Soporte</dt><dd><SupportContact /></dd>
            </dl>
            <!-- Textos propios del producto (docs/legal y la declaración), no del usuario. -->
            <article class="v-about__text" v-html="data.manufacturer_html"></article>

            <h2 class="v-about__title">VERI*FACTU y declaración responsable</h2>
            <dl class="v-about__facts">
                <dt>VERI*FACTU</dt><dd>{{ data.verifactu.status.text }}</dd>
                <dt>Obligado tributario</dt><dd>{{ data.verifactu.obliged.name }} · NIF {{ data.verifactu.obliged.nif }}</dd>
                <dt>Declaración</dt><dd>{{ data.declaration.signed ? 'Firmada' : 'Pendiente de firma' }}</dd>
            </dl>
            <TpvButton variant="primary" size="lg" @click="pdf = { url: '/api/about/declaracion', title: `Declaración responsable · versión ${data.product.version}` }">
                Ver declaración responsable (PDF)
            </TpvButton>

            <div class="v-about__sections">
                <AboutSection title="Texto de la declaración responsable"><article class="v-about__text" v-html="data.declaration.html"></article></AboutSection>
                <AboutSection v-if="data.declaration.history.length" title="Declaraciones de versiones anteriores">
                    <ul class="v-about__list">
                        <li v-for="old in data.declaration.history" :key="old.version" class="v-about__row">
                            <span>Versión {{ old.version }} · instalada el {{ day(old.installed_at) }}</span>
                            <TpvButton v-if="old.signed" variant="secondary" @click="pdf = { url: `/api/about/declaracion/${old.version}`, title: `Declaración responsable · versión ${old.version}` }">Ver PDF</TpvButton>
                            <span v-else>Sin declaración firmada</span>
                        </li>
                    </ul>
                </AboutSection>
                <AboutSection title="Aviso legal del software"><article class="v-about__text" v-html="data.legal_html"></article></AboutSection>
                <AboutSection title="Protección de datos"><article class="v-about__text" v-html="data.privacy_html"></article></AboutSection>
                <AboutSection title="Licencias de terceros" @open="loadLicenses">
                    <p v-if="!licenses">Cargando…</p>
                    <template v-else>
                        <article class="v-about__text" v-html="licenses.html"></article>
                        <ul class="v-about__list">
                            <li v-for="p in licenses.packages" :key="p.type + p.name">
                                <button type="button" class="v-about__package" :aria-expanded="shown === p" @click="showLicense(p)">
                                    <span>{{ p.name }} {{ p.version }}</span><span>{{ p.license }}</span>
                                </button>
                                <pre v-if="shown === p" class="v-about__license">{{ licenseText }}</pre>
                            </li>
                        </ul>
                    </template>
                </AboutSection>
            </div>
        </section>
        <PdfViewer :url="pdf?.url ?? null" :title="pdf?.title" @close="pdf = null" />
    </main>
</template>

<script setup>
import { onMounted, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import AboutSection from '@/components/AboutSection.vue';
import PdfViewer from '@/components/PdfViewer.vue';
import SupportContact from '@/components/SupportContact.vue';
import TpvButton from '@/components/TpvButton.vue';
import pos from '@/services/pos';

const router = useRouter();
const data = ref(null);
const pdf = ref(null);
const licenses = shallowRef(null);
const shown = shallowRef(null);
const licenseText = ref('');

const day = (iso) => iso.split('-').reverse().join('/');

async function loadLicenses() {
    licenses.value = await pos.licenses();
}
async function showLicense(p) {
    if (shown.value === p) {
        shown.value = null;
        return;
    }
    shown.value = p;
    licenseText.value = 'Cargando…';
    const text = await pos.license(p.type, p.name).catch(() => 'No se ha podido cargar.');
    if (shown.value === p) licenseText.value = text;
}

onMounted(async () => {
    data.value = await pos.about();
});
</script>
