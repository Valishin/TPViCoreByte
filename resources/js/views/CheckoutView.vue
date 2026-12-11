<template>
    <main class="v-checkout">
        <header class="v-order__header">
            <TpvButton variant="secondary" @click="back">← Volver</TpvButton>
            <div class="v-order__where">Cobrar · {{ where }}</div>
            <!-- Descuentos arriba: siempre a la vista (abajo los tapan los avisos) -->
            <template v-if="o && !done">
                <TpvButton variant="secondary" @click="pickerOpen = true">Descuento a un producto</TpvButton>
                <TpvButton variant="secondary" @click="discountTarget = { order: true }">Descuento al pedido</TpvButton>
            </template>
        </header>

        <!-- Cobrado -->
        <section v-if="done" class="v-checkout__done">
            <p class="v-checkout__done-title">Cobrado · {{ done.ticket.type === 'completa' ? 'Factura ' : '' }}{{ done.ticket.number }}</p>
            <p v-if="done.ticket.recipient" class="v-config__rule">{{ done.ticket.recipient.name }} · {{ done.ticket.recipient.tax_id }}</p>
            <p v-if="done.ticket.email" class="v-config__rule">Email a {{ done.ticket.email.to }}: {{ emailStatus(done.ticket.email) }}</p>
            <p v-if="done.change" class="v-checkout__change">Cambio <strong>{{ money(done.change) }}</strong></p>
            <p v-if="otherAccounts.length" class="c-badge c-badge--info v-checkout__other">
                La mesa {{ mainTable }} sigue abierta con {{ otherAccounts.length === 1 ? 'otra cuenta' : `${otherAccounts.length} cuentas` }}
                ({{ money(otherAccounts.reduce((sum, a) => sum + a.total, 0)) }})
            </p>
            <!-- Pago por productos: queda el resto de la mesa para el siguiente cliente -->
            <div v-if="rest" class="v-checkout__next">
                <span>
                    Cliente {{ customerNo }}{{ rest.guests ? ` de ${rest.guests}` : '' }} cobrado. Queda por cobrar en la mesa
                    <strong>{{ money(rest.total) }}</strong> ({{ rest.units }} {{ rest.units === 1 ? 'producto' : 'productos' }})
                    <small v-if="rest.guests && customerNo >= rest.guests" class="v-checkout__next-note">
                        Ya han pagado los {{ rest.guests }} comensales, pero queda algo: puede pagarlo otro cliente.
                    </small>
                </span>
                <TpvButton variant="success" size="lg" @click="nextCustomer">
                    Siguiente cliente ({{ customerLabel(customerNo + 1, rest.guests) }})
                </TpvButton>
            </div>
            <div class="v-checkout__done-actions">
                <TpvButton variant="secondary" size="lg" @click="reprint">Imprimir copia</TpvButton>
                <template v-if="done.ticket.type === 'completa'">
                    <TpvButton variant="secondary" size="lg" @click="openPdf(done.ticket)">PDF</TpvButton>
                    <a class="c-button c-button--secondary c-button--lg c-button--link" :href="pos.invoicePdfDownloadUrl(done.ticket.id)" download>⤓ Descargar PDF</a>
                    <TpvButton variant="secondary" size="lg" :loading="mailing" @click="sendEmail">{{ done.ticket.email ? 'Reenviar email' : 'Enviar por email' }}</TpvButton>
                </template>
                <TpvButton variant="primary" size="lg" @click="router.replace(home)">{{ takeaway ? 'Volver a pedidos' : 'Volver a mesas' }}</TpvButton>
            </div>
        </section>

        <div v-else-if="o" class="v-checkout__body">
            <!-- Resumen -->
            <section class="v-checkout__summary" aria-label="Resumen">
                <p v-if="mode === 'productos'" class="v-checkout__pick-hint">Marca lo que paga este cliente:</p>
                <div class="v-checkout__lines">
                    <div
                        v-for="line in activeLines"
                        :key="line.id"
                        :class="['c-order-line', 'c-order-line--static', { 'c-order-line--picked': mode === 'productos' && picked[line.id] }]"
                    >
                        <span class="c-order-line__qty">{{ line.quantity }}</span>
                        <span>
                            <span class="c-order-line__name">{{ line.name }}<template v-if="line.variant_name"> ({{ line.variant_name }})</template></span>
                            <span v-for="c in line.children" :key="c.id" class="c-order-line__detail">· {{ c.name }}</span>
                            <span v-if="line.is_invitation || line.discount_amount" class="v-checkout__line-discount">
                                <span v-if="line.is_invitation" class="c-order-line__discount">Invitación<template v-if="line.discount_reason && line.discount_reason !== 'Invitación'"> · {{ line.discount_reason }}</template></span>
                                <span v-else class="c-order-line__discount">
                                    Descuento {{ discountLabel(line.discount_type, line.discount_value) }}<template v-if="line.discount_reason"> · {{ line.discount_reason }}</template> · −{{ money(line.discount_amount) }}
                                </span>
                                <TpvButton
                                    v-if="mode === 'todo'"
                                    variant="secondary"
                                    size="sm"
                                    :loading="removing === line.id"
                                    :aria-label="`Quitar ${line.is_invitation ? 'invitación' : 'descuento'} de ${line.name}`"
                                    @click="removeLineDiscount(line)"
                                >✕ Quitar</TpvButton>
                            </span>
                        </span>
                        <span v-if="mode === 'productos'" class="c-stepper v-checkout__pick">
                            <TpvButton variant="secondary" icon size="sm" :aria-label="`Menos ${line.name}`" :disabled="!picked[line.id]" @click="pick(line, -1)">−</TpvButton>
                            <span class="c-stepper__value">{{ picked[line.id] || 0 }}/{{ line.quantity }}</span>
                            <TpvButton variant="secondary" icon size="sm" :aria-label="`Más ${line.name}`" :disabled="(picked[line.id] || 0) >= line.quantity" @click="pick(line, 1)">+</TpvButton>
                        </span>
                        <span v-else class="c-order-line__total">
                            <s v-if="line.discount_amount && !line.is_invitation" class="c-order-line__gross">{{ money(line.line_total) }}</s>
                            {{ line.is_invitation ? 'Invitación' : money(line.line_total - line.discount_amount) }}
                        </span>
                    </div>
                </div>
                <div class="v-checkout__totals">
                    <div v-if="o.lines_discount || o.discount_amount" class="v-checkout__row"><span>Suma</span><span>{{ money(o.lines_gross) }}</span></div>
                    <div v-if="o.lines_discount" class="v-checkout__row"><span>Descuentos e invitaciones</span><span>−{{ money(o.lines_discount) }}</span></div>
                    <div v-if="o.discount_amount" class="v-checkout__row">
                        <span>Descuento del pedido {{ discountLabel(o.discount_type, o.discount_value) }}<template v-if="o.discount_reason"> · {{ o.discount_reason }}</template></span>
                        <span class="v-checkout__row-amount">
                            −{{ money(o.discount_amount) }}
                            <TpvButton variant="secondary" size="sm" :loading="removing === 'order'" aria-label="Quitar el descuento del pedido" @click="removeOrderDiscount">✕ Quitar</TpvButton>
                        </span>
                    </div>
                    <div v-for="v in o.vat_breakdown" :key="v.rate" class="v-checkout__row v-checkout__row--vat">
                        <span>IVA {{ v.rate / 100 }} % · base {{ money(v.base) }}</span><span>{{ money(v.tax) }}</span>
                    </div>
                </div>
                <div class="v-checkout__total">
                    <span>TOTAL</span>
                    <span>{{ money(o.total) }}</span>
                </div>
            </section>

            <!-- Pago -->
            <section class="v-checkout__pay" aria-label="Pago">
                <div v-if="canPayByProducts" class="c-tabs v-checkout__modes" role="tablist" aria-label="Cómo se paga">
                    <button type="button" role="tab" :aria-selected="mode === 'todo'" :class="['c-tabs__tab', { 'c-tabs__tab--active': mode === 'todo' }]" @click="setMode('todo')">Todo junto</button>
                    <button type="button" role="tab" :aria-selected="mode === 'productos'" :class="['c-tabs__tab', { 'c-tabs__tab--active': mode === 'productos' }]" @click="setMode('productos')">Por productos</button>
                </div>

                <!-- Por productos: cada cliente paga lo suyo, con su propio ticket -->
                <template v-if="mode === 'productos'">
                    <p :class="['v-checkout__customer', { 'v-checkout__customer--last': guests && customerNo === guests, 'v-checkout__customer--extra': guests && customerNo > guests }]">
                        Cliente {{ customerLabel(customerNo, guests) }}<span v-if="guests && customerNo === guests"> · el último</span><span
                            v-else-if="guests && customerNo > guests"> · más de los {{ guests }} comensales</span>
                    </p>
                    <div class="v-checkout__due">
                        <span>Paga este cliente<small v-if="pickedUnits"> · {{ pickedUnits }} {{ pickedUnits === 1 ? 'producto' : 'productos' }}</small></span>
                        <strong>{{ money(pickedTotal) }}</strong>
                    </div>
                    <p class="v-checkout__hint">
                        Marca a la izquierda lo que paga (también una parte de un producto: 1 de 3 cañas). Se cobra con su propio
                        ticket y después sigue el siguiente cliente con lo que queda.
                        <template v-if="o.discount_type === 'porcentaje' && o.discount_value"> El descuento del pedido ({{ discountLabel(o.discount_type, o.discount_value) }}) se aplica a cada uno.</template>
                    </p>
                    <div class="v-checkout__actions">
                        <TpvButton variant="success" size="lg" block :disabled="!pickedUnits" :loading="splitting" @click="payPicked">
                            {{ pickedAll ? `Cobrar todo lo que queda · ${money(o.total)}` : `Cobrar a este cliente · ${money(pickedTotal)}` }}
                        </TpvButton>
                    </div>
                </template>

                <template v-else>
                <!-- «Dividir» y lo pendiente en una sola fila en caja (en el móvil, una debajo de otra) -->
                <div class="v-checkout__status">
                    <!-- Con pagos, las partes ya no se cambian («Parte 2 de 3» sale en lo pendiente): en su sitio, los pagos -->
                    <div v-if="!payments.length" class="v-checkout__parts">
                        <span class="v-checkout__parts-label">Dividir a partes iguales</span>
                        <span class="c-stepper">
                            <TpvButton variant="secondary" icon size="sm" aria-label="Menos partes" :disabled="parts <= 1 || payments.length > 0" @click="parts--">−</TpvButton>
                            <span class="c-stepper__value">{{ parts }}</span>
                            <TpvButton variant="secondary" icon size="sm" aria-label="Más partes" :disabled="payments.length > 0 || parts >= 20" @click="parts++">+</TpvButton>
                        </span>
                    </div>
                    <ul v-else class="v-checkout__payments">
                        <li v-for="(p, i) in payments" :key="i" class="v-checkout__payment">
                            <span>{{ parts > 1 ? `Parte ${i + 1} · ` : '' }}{{ methodLabel(p.method) }}<template v-if="p.tip"> (+{{ money(p.tip) }} propina)</template></span>
                            <span>{{ money(p.amount) }}<template v-if="p.tendered > p.amount"> · cambio {{ money(p.tendered - p.amount) }}</template></span>
                            <TpvButton variant="ghost" size="sm" :aria-label="`Quitar pago ${i + 1}`" :disabled="busy" @click="payments.splice(i, 1)">✕</TpvButton>
                        </li>
                    </ul>

                    <div class="v-checkout__due">
                        <span>{{ remaining ? (parts > 1 ? `Parte ${payments.length + 1} de ${parts}` : payments.length ? 'Queda por cobrar' : 'Pendiente') : 'Todo cobrado' }}</span>
                        <strong>{{ money(remaining ? due : 0) }}</strong>
                    </div>
                </div>

                <template v-if="remaining">
                    <div class="v-checkout__methods">
                        <button
                            v-for="m in methods"
                            :key="m.value"
                            type="button"
                            :class="['v-checkout__method', { 'v-checkout__method--active': method === m.value }]"
                            @click="selectMethod(m.value)"
                        >{{ m.label }}</button>
                    </div>

                    <template v-if="method === 'efectivo'">
                        <AmountKeypad v-model="tendered" label="Entregado" />
                        <!-- Oculta pero con su hueco: así las teclas no cambian de tamaño mientras se teclea -->
                        <p v-if="parts <= 1" :class="['v-checkout__hint', { 'v-checkout__hint--idle': tendered }]">Si paga solo una parte en efectivo, escribe lo que entrega: el resto se cobra después.</p>
                        <p class="v-checkout__change" :class="{ 'v-checkout__change--short': tendered && tendered < due }">
                            <template v-if="tendered >= due">Cambio <strong>{{ money(tendered - due) }}</strong></template>
                            <template v-else-if="tendered">Se cobran {{ money(tendered) }}, falta {{ money(due - tendered) }}</template>
                        </p>
                    </template>
                    <template v-else-if="method">
                        <AmountKeypad v-model="amount" :label="`Importe ${methodLabel(method).toLowerCase()}`" />
                        <div v-if="method === 'tarjeta'" class="v-checkout__tip">
                            <span>Propina <small class="v-checkout__tip-note">(no entra en el ticket)</small></span>
                            <span class="c-chips">
                                <button v-for="t in [0, 100, 200, 500]" :key="t" type="button" :class="['c-option', { 'c-option--selected': tip === t }]" @click="tip = t">
                                    {{ t ? money(t) : 'Sin propina' }}
                                </button>
                            </span>
                        </div>
                        <p class="v-checkout__hint">
                            Cobra en el datáfono y confirma.<template v-if="parts <= 1"> Para pagar solo una parte, escribe el importe: el resto se cobra después, con lo que sea.</template>
                        </p>
                    </template>
                </template>

                <!-- Factura e impresión en una fila (se parte si no cabe) -->
                <div class="v-checkout__options">
                    <div v-if="recipient" class="c-recipient__chosen">
                        <span>Factura a <strong>{{ recipient.legal_name }}</strong><small>{{ recipient.tax_id }}<template v-if="recipient.fiscal_city"> · {{ recipient.fiscal_city }}</template></small></span>
                        <TpvButton variant="secondary" size="sm" @click="recipientOpen = true">Cambiar</TpvButton>
                        <TpvButton variant="ghost" size="sm" aria-label="Quitar los datos de factura" @click="recipient = null">✕</TpvButton>
                    </div>
                    <TpvButton v-else variant="secondary" class="v-checkout__invoice" @click="recipientOpen = true">Factura con datos</TpvButton>

                    <label class="v-checkout__toggle">
                        <input v-model="printTicket" type="checkbox" /> {{ recipient ? 'Imprimir factura' : 'Imprimir ticket' }}
                    </label>
                    <!-- Cajón portamonedas: marcado cada vez que se cobra (se puede desmarcar). -->
                    <label class="v-checkout__toggle">
                        <input v-model="openDrawer" type="checkbox" /> Abrir cajón
                    </label>
                    <label v-if="parts > 1" class="v-checkout__toggle">
                        <input v-model="receipts" type="checkbox" /> Justificante de pago para cada parte
                    </label>
                </div>

                <!-- Fijos abajo: «Añadir pago» e «Importe exacto»; cuando ya está todo cubierto, «Cobrar». -->
                <div class="v-checkout__actions">
                    <template v-if="remaining">
                        <template v-if="method">
                            <TpvButton variant="primary" size="lg" class="v-checkout__add" :disabled="!canAdd" @click="addPayment">
                                Añadir pago {{ money(paymentAmount) }}
                            </TpvButton>
                            <TpvButton variant="secondary" size="lg" class="v-checkout__exact" @click="setExact">Importe exacto</TpvButton>
                        </template>
                        <p v-else class="v-checkout__hint">Elige cómo paga: efectivo, tarjeta, Bizum u otro.</p>
                    </template>
                    <TpvButton v-else variant="success" size="lg" block :disabled="busy" :loading="busy" @click="charge">
                        {{ recipient ? 'Cobrar y facturar' : 'Cobrar' }} {{ money(o.total) }}
                    </TpvButton>
                </div>
                </template>
            </section>
        </div>

        <LinePickerSheet :open="pickerOpen" :lines="activeLines" @select="pickerOpen = false; discountTarget = { line: $event }" @close="pickerOpen = false" />
        <DiscountSheet :target="discountTarget" @close="discountTarget = null" />
        <OpenCashDialog :open="openCash" @close="openCash = false" @opened="openCash = false; charge()" />
        <InvoiceRecipientSheet :open="recipientOpen" :hint="recipientHint" @close="recipientOpen = false; recipientHint = ''" @select="onRecipient" />
        <PdfViewer :url="pdf?.url" :title="pdf?.title" @close="pdf = null" />
    </main>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AmountKeypad from '@/components/AmountKeypad.vue';
import DiscountSheet from '@/components/DiscountSheet.vue';
import InvoiceRecipientSheet from '@/components/InvoiceRecipientSheet.vue';
import OpenCashDialog from '@/components/OpenCashDialog.vue';
import PdfViewer from '@/components/PdfViewer.vue';
import LinePickerSheet from '@/components/LinePickerSheet.vue';
import TpvButton from '@/components/TpvButton.vue';
import { useRememberedToggle } from '@/composables/useRememberedToggle';
import pos, { errorCode, errorMessage } from '@/services/pos';
import { useAmountGuardStore } from '@/stores/amountGuard';
import { isCancelled, useAuthorizeStore } from '@/stores/authorize';
import { useNoticesStore } from '@/stores/notices';
import { useOrderStore } from '@/stores/order';
import { useSessionStore } from '@/stores/session';
import { discountLabel, emailStatus, money, uid } from '@/utils/format';

const route = useRoute();
// Para llevar: se cobra desde "Pedidos" y se vuelve allí.
const takeaway = computed(() => route.name === 'takeaway-checkout');
const home = computed(() => (takeaway.value ? '/pedidos' : '/mesas'));
const router = useRouter();
const order = useOrderStore();
const notices = useNoticesStore();
const session = useSessionStore();
const authorize = useAuthorizeStore();
const guard = useAmountGuardStore();

const methods = [
    { value: 'efectivo', label: 'Efectivo' },
    { value: 'tarjeta', label: 'Tarjeta' },
    { value: 'bizum', label: 'Bizum' },
    { value: 'otro', label: 'Otro' },
];
const methodLabel = (v) => methods.find((m) => m.value === v)?.label ?? v;

const payments = ref([]);
const parts = ref(1);
const method = ref(null);
const tendered = ref(0);
const amount = ref(0);
const tip = ref(0);
// Se recuerdan en esta caja: desmarcadas, siguen desmarcadas al volver.
const printTicket = useRememberedToggle('checkout.print_ticket', session.settings?.print_ticket_on_checkout ?? true);
const receipts = useRememberedToggle('checkout.receipts', false);
const openDrawer = ref(true);
const busy = ref(false);
const done = ref(null);
const openCash = ref(false);
const discountTarget = ref(null);
const pickerOpen = ref(false);
// Cómo se paga: "todo" (junto o a partes iguales) o "productos" (cada cliente lo suyo).
const mode = ref(route.query.modo === 'productos' ? 'productos' : 'todo');
const picked = reactive({}); // order_line_id => unidades que paga este cliente
const splitting = ref(false);
// Pago por productos: lo que queda de la mesa tras cobrar a un cliente.
const rest = ref(null);
// Factura completa con los datos del cliente (serie F) en vez del ticket.
const recipient = ref(null);
const recipientOpen = ref(false);
const recipientHint = ref('');
const mailing = ref(false);
// Un identificador por intento de cobro: si la petición llega dos veces, un solo ticket.
let idempotencyKey = uid();

const o = computed(() => (order.order?.id === Number(route.params.orderId) ? order.order : null));
const activeLines = computed(() => (o.value?.lines ?? []).filter((l) => !l.voided_at));
// Cuentas que siguen abiertas en la mesa principal (al cobrar un grupo con cuentas separadas).
const otherAccounts = computed(() => o.value?.other_accounts ?? []);
const mainTable = computed(() => o.value?.table?.name ?? '');
// Tras cobrar el pedido ya no está en memoria: se recuerda dónde era.
const doneWhere = ref('');
const where = computed(() => {
    if (!o.value && doneWhere.value) return doneWhere.value;
    if (o.value?.table) return o.value.table_label ?? `Mesa ${o.value.table.name}`;
    if (o.value?.takeaway) return `Para llevar${o.value.takeaway.customer_name ? ` · ${o.value.takeaway.customer_name}` : ''}`;
    return 'Venta rápida';
});
const paid = computed(() => payments.value.reduce((t, p) => t + p.amount, 0));

// --- Quitar descuentos e invitaciones (mientras no se haya cobrado) ---------------
const removing = ref(null);
async function removeDiscount(key, fn, message) {
    removing.value = key;
    try {
        order.order = await fn();
        notices.success(message);
    } catch (e) {
        notices.error(errorMessage(e));
    } finally {
        removing.value = null;
    }
}
function removeLineDiscount(line) {
    removeDiscount(line.id, () => pos.discountLine(line.id, { type: 'porcentaje', value: 0 }), line.is_invitation ? 'Invitación quitada' : 'Descuento quitado');
}
function removeOrderDiscount() {
    removeDiscount('order', () => pos.discountOrder(o.value.id, { type: 'porcentaje', value: 0 }), 'Descuento del pedido quitado');
}

// --- Por productos ---------------------------------------------------------------
const totalUnits = computed(() => activeLines.value.reduce((t, l) => t + l.quantity, 0));
const canPayByProducts = computed(() => !takeaway.value && totalUnits.value > 1);
const pickedUnits = computed(() => Object.values(picked).reduce((t, n) => t + n, 0));
const pickedAll = computed(() => pickedUnits.value > 0 && pickedUnits.value === totalUnits.value);
/** Lo que paga este cliente (el servidor da el importe exacto al separarlo). */
const pickedTotal = computed(() => {
    let sum = 0;
    for (const line of activeLines.value) {
        const units = picked[line.id] || 0;
        if (units) sum += Math.round(((line.line_total - line.discount_amount) * units) / line.quantity);
    }
    if (o.value?.discount_type === 'porcentaje' && o.value.discount_value) sum -= Math.round((sum * o.value.discount_value) / 10000);
    return pickedAll.value ? o.value.total : sum;
});
function pick(line, step) {
    picked[line.id] = Math.min(line.quantity, Math.max(0, (picked[line.id] || 0) + step));
}
function setMode(value) {
    mode.value = value;
    Object.keys(picked).forEach((k) => delete picked[k]);
}
/** Separa lo marcado en una cuenta propia y la cobra; luego, el siguiente cliente. */
async function payPicked() {
    if (pickedAll.value) {
        // Es todo lo que queda: se cobra esta misma cuenta.
        setMode('todo');
        return;
    }
    splitting.value = true;
    try {
        const selection = Object.fromEntries(Object.entries(picked).filter(([, n]) => n > 0));
        const part = await pos.split(o.value.id, selection);
        const parentId = o.value.id;
        order.order = part;
        setMode('todo');
        router.replace({ path: `/mesas/pedido/${part.id}/cobrar`, query: { resto: parentId, cliente: customerNo.value } });
    } catch (e) {
        notices.error(errorMessage(e));
    } finally {
        splitting.value = false;
    }
}
// Número de cliente al pagar por productos (viaja en la ruta: ?cliente=N) y
// comensales de la mesa para saber si es el último. Nunca bloquea: si eran
// más de los apuntados, se sigue con el siguiente.
const customerNo = computed(() => Math.max(1, Number(route.query.cliente) || 1));
const guests = computed(() => o.value?.guests ?? rest.value?.guests ?? null);
function customerLabel(n, total) {
    return total ? (n <= total ? `${n} de ${total}` : `${n}`) : `${n}`;
}

async function loadRest() {
    const parentId = Number(route.query.resto);
    if (!parentId) return;
    try {
        const parent = await pos.order(parentId);
        const lines = (parent.lines ?? []).filter((l) => !l.voided_at);
        rest.value = parent.status === 'abierto' && lines.length
            ? { id: parent.id, total: parent.total, guests: parent.guests ?? null, units: lines.reduce((t, l) => t + l.quantity, 0) }
            : null;
    } catch {
        rest.value = null;
    }
}
async function nextCustomer() {
    const id = rest.value.id;
    const next = customerNo.value + 1;
    done.value = null;
    rest.value = null;
    await order.load(id);
    setMode('productos'); // misma pantalla reutilizada: el modo no se reinicia solo
    router.replace({ path: `/mesas/pedido/${id}/cobrar`, query: { modo: 'productos', cliente: next } });
}
const remaining = computed(() => (o.value?.total ?? 0) - paid.value);

/** Importe de la parte actual: total / N, el resto de céntimos a la última. */
const due = computed(() => {
    if (parts.value <= 1) return remaining.value;
    const base = Math.floor(o.value.total / parts.value);
    const isLast = payments.value.length >= parts.value - 1;
    return Math.min(remaining.value, isLast ? remaining.value : base);
});
const paymentAmount = computed(() => (method.value === 'efectivo' ? Math.min(tendered.value, due.value) : Math.min(amount.value, remaining.value)));
const canAdd = computed(() => paymentAmount.value > 0);

onMounted(async () => {
    if (!o.value) {
        try {
            await order.load(Number(route.params.orderId));
        } catch (e) {
            notices.error(errorMessage(e));
            router.replace(home.value);
        }
    }
});
// Si la pantalla se reutiliza con otro pedido (cuenta separada, siguiente
// cliente) y el que hay en memoria no es el de la ruta, se carga.
watch(() => route.params.orderId, (id) => {
    if (id && !done.value && order.order?.id !== Number(id)) order.load(Number(id)).catch(() => {});
});
// Si cambia el pedido (descuentos) se reinician los pagos pendientes.
watch(() => o.value?.total, () => {
    payments.value = [];
    resetEntry();
});

function selectMethod(value) {
    method.value = value;
    tendered.value = 0;
    amount.value = value === 'efectivo' ? 0 : due.value; // tarjeta/Bizum: se propone lo pendiente
    tip.value = 0;
}
/** «Importe exacto»: lo que falta (o la parte que toca). */
function setExact() {
    if (method.value === 'efectivo') tendered.value = due.value;
    else amount.value = due.value;
}
function resetEntry() {
    method.value = null;
    tendered.value = 0;
    amount.value = 0;
    tip.value = 0;
}
async function addPayment() {
    const p = { method: method.value, amount: paymentAmount.value };
    if (method.value === 'efectivo') p.tendered = Math.max(tendered.value, paymentAmount.value);
    if (method.value === 'tarjeta' && tip.value) p.tip = tip.value;
    if (p.tendered && !(await guard.check('cash_tendered', p.tendered, 'el efectivo entregado'))) return;
    if (p.tip && !(await guard.check('tip', p.tip, 'la propina'))) return;
    payments.value.push(p);
    // Pago por separado: si queda algo, la misma forma de pago con el resto propuesto.
    if (remaining.value > 0) selectMethod(p.method);
    else resetEntry();
}

async function charge() {
    busy.value = true;
    try {
        done.value = await pos.checkout(o.value.id, {
            idempotency_key: idempotencyKey,
            payments: payments.value,
            print: printTicket.value,
            payment_receipts: receipts.value,
            open_drawer: openDrawer.value,
            invoice_customer_id: recipient.value?.id,
        });
        idempotencyKey = uid();
        doneWhere.value = where.value;
        order.clear();
        await loadRest();
    } catch (e) {
        if (errorCode(e) === 'cash_session_required') openCash.value = true;
        else if (errorCode(e) === 'invoice_required') {
            // Más de 3.000 €: no se puede emitir ticket (art. 4.2.e RD 1619/2012).
            recipientHint.value = errorMessage(e);
            recipientOpen.value = true;
        } else notices.error(errorMessage(e));
    } finally {
        busy.value = false;
    }
}

async function reprint() {
    try {
        await authorize.withAuthorization('reimprimir', (token) => pos.reprint(done.value.ticket.id, { authorization_token: token }));
        notices.success('Copia enviada a la impresora');
    } catch (e) {
        if (!isCancelled(e)) notices.error(errorMessage(e));
    }
}
function onRecipient(c) {
    recipient.value = c;
    recipientOpen.value = false;
    // Si venía del aviso de los 3.000 €, se cobra ya (un toque menos).
    if (recipientHint.value && remaining.value === 0) charge();
    recipientHint.value = '';
}
// En la propia TPV, con «Cerrar y volver»: en el kiosko una pestaña nueva no tiene salida.
const pdf = ref(null);
function openPdf(t) {
    pdf.value = { url: pos.invoicePdfUrl(t.id), title: `Factura ${t.number ?? ''}`.trim() };
}
async function sendEmail() {
    mailing.value = true;
    try {
        const e = await pos.emailInvoice(done.value.ticket.id);
        done.value.ticket.email = { to: e.to, status: e.status };
        notices.success(`Factura en cola para ${e.to}`);
    } catch (e) {
        notices.error(errorMessage(e));
    } finally {
        mailing.value = false;
    }
}
function back() {
    if (!o.value) return router.push(home.value);
    router.push(takeaway.value ? `/pedidos/${o.value.id}` : `/mesas/pedido/${o.value.id}`);
}
</script>
