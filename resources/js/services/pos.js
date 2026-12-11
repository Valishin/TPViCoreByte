import api, { csrf } from './api';

/** Llamadas a la API del TPV de sala. Todas devuelven `data` del JSON. */
const pos = {
    staff: () => api.get('/staff').then((r) => r.data.data),
    async login(userId, pin) {
        await csrf();
        return api.post('/login-pin', { user_id: userId, pin }).then((r) => r.data);
    },
    me: () => api.get('/me').then((r) => r.data),
    logout: () => api.post('/logout'),

    /** Carta con ETag: devuelve null si no ha cambiado (304). */
    catalog: (version) =>
        api
            .get('/catalog', {
                headers: version ? { 'If-None-Match': `"${version}"` } : {},
                validateStatus: (s) => s === 200 || s === 304,
            })
            .then((r) => (r.status === 304 ? null : r.data)),

    /** Salas con sus mesas y los pedidos abiertos que el plano no enseña ({ data, unplaced }). */
    rooms: () => api.get('/rooms').then((r) => r.data),
    openTable: (tableId, guests) => api.post(`/tables/${tableId}/open`, { guests }).then((r) => r.data.data),

    order: (id) => api.get(`/orders/${id}`).then((r) => r.data.data),
    setGuests: (id, guests) => api.patch(`/orders/${id}`, { guests }).then((r) => r.data.data),
    addLine: (id, payload) => api.post(`/orders/${id}/lines`, payload).then((r) => r.data),
    /** Producto personalizado: { category_id, name, price (céntimos), quantity? } */
    addCustomLine: (id, payload) => api.post(`/orders/${id}/custom-lines`, payload).then((r) => r.data),
    updateLine: (lineId, payload) => api.patch(`/order-lines/${lineId}`, payload).then((r) => r.data.data),
    /** units: cuántas unidades se anulan (vacío = la línea entera). */
    voidLine: (lineId, reason, units = null) => api.post(`/order-lines/${lineId}/void`, { reason, units }).then((r) => r.data.data),
    send: (id, options = {}) => api.post(`/orders/${id}/send`, options).then((r) => r.data),
    move: (id, tableId) => api.post(`/orders/${id}/move`, { table_id: tableId }).then((r) => r.data.data),
    precheck: (id) => api.post(`/orders/${id}/precheck`).then((r) => r.data.data),
    joinTables: (id, payload) => api.post(`/orders/${id}/join`, payload).then((r) => r.data),
    separateTables: (id, tableIds) => api.post(`/orders/${id}/separate`, { table_ids: tableIds }).then((r) => r.data),
    releaseTable: (id) => api.post(`/orders/${id}/release`).then((r) => r.data),

    // Autorización de encargado
    managers: () => api.get('/managers').then((r) => r.data.data),
    authorize: (managerId, pin, action) => api.post('/authorize', { manager_id: managerId, pin, action }).then((r) => r.data.token),

    // Cobro y descuentos
    quickSale: () => api.post('/quick-sale').then((r) => r.data.data),
    checkout: (id, payload) => api.post(`/orders/${id}/checkout`, payload).then((r) => r.data.data),
    discountOrder: (id, payload) => api.post(`/orders/${id}/discount`, payload).then((r) => r.data.data),
    discountLine: (lineId, payload) => api.post(`/order-lines/${lineId}/discount`, payload).then((r) => r.data.data),
    inviteLine: (lineId, payload) => api.post(`/order-lines/${lineId}/invite`, payload).then((r) => r.data.data),
    split: (id, lines) => api.post(`/orders/${id}/split`, { lines }).then((r) => r.data.data),

    // Caja y tickets
    cashSession: () => api.get('/cash-session').then((r) => r.data.data),
    openCash: (payload) => api.post('/cash-session/open', payload).then((r) => r.data.data),
    closeCash: (payload) => api.post('/cash-session/close', payload).then((r) => r.data.data),
    // Actualización pendiente (aviso tras el cierre Z).
    updateStatus: () => api.get('/actualizacion').then((r) => r.data.data),
    // Apagar o reiniciar el equipo (solo desde la caja del propio equipo).
    powerStatus: () => api.get('/equipo/energia').then((r) => r.data.data),
    powerOff: (payload) => api.post('/equipo/energia', payload).then((r) => r.data.data),
    installUpdate: (cancelEmpty = false) => api.post('/actualizacion/instalar', { cancelar_vacios: cancelEmpty }).then((r) => r.data.data),
    postponeUpdate: (payload = {}) => api.post('/actualizacion/posponer', payload).then((r) => r.data.data),
    printX: () => api.post('/cash-session/print-x'),
    openDrawer: (payload) => api.post('/drawer/open', payload),
    tickets: () => api.get('/tickets').then((r) => r.data.data),
    ticket: (id) => api.get(`/tickets/${id}`).then((r) => r.data.data),
    reprint: (id, payload) => api.post(`/tickets/${id}/reprint`, payload).then((r) => r.data),
    rectify: (id, payload) => api.post(`/tickets/${id}/rectify`, payload).then((r) => r.data.data),
    annul: (id, payload) => api.post(`/tickets/${id}/annul`, payload).then((r) => r.data.data),
    exchange: (id, payload) => api.post(`/tickets/${id}/exchange`, payload).then((r) => r.data.data),
    emailInvoice: (id) => api.post(`/tickets/${id}/email`).then((r) => r.data.data),
    searchTickets: (q) => api.get('/tickets', { params: { q } }).then((r) => r.data.data),
    /** URL del PDF A4 (se abre en otra pestaña; la cookie de sesión vale). */
    invoicePdfUrl: (id) => `/api/tickets/${id}/pdf`,
    /** El mismo PDF como fichero (por si falla el email y hay que enviarlo a mano). */
    invoicePdfDownloadUrl: (id) => `/api/tickets/${id}/pdf?descargar=1`,

    // Destinatarios de factura (datos fiscales)
    billingCustomers: (q) => api.get('/billing-customers', { params: { q } }).then((r) => r.data.data),
    createBillingCustomer: (payload) => api.post('/billing-customers', payload).then((r) => r.data.data),
    updateBillingCustomer: (id, payload) => api.put(`/billing-customers/${id}`, payload).then((r) => r.data.data),

    // Clientes, llevar y domicilio
    lookupCustomer: (phone) => api.get('/customers/lookup', { params: { phone } }).then((r) => r.data),
    createCustomer: (payload) => api.post('/customers', payload).then((r) => r.data.customer),
    updateCustomer: (id, payload) => api.patch(`/customers/${id}`, payload).then((r) => r.data.customer),
    addAddress: (customerId, payload) => api.post(`/customers/${customerId}/addresses`, payload).then((r) => r.data),
    zones: (postalCode) => api.get('/delivery-zones', { params: { postal_code: postalCode || undefined } }).then((r) => r.data),
    takeawayBoard: () => api.get('/takeaway-orders').then((r) => r.data),
    createTakeaway: (payload) => api.post('/takeaway-orders', payload).then((r) => r.data),
    updateTakeaway: (id, payload) => api.patch(`/takeaway-orders/${id}`, payload).then((r) => r.data),
    takeawayStatus: (id, status, invoiceCustomerId = null) =>
        api.post(`/takeaway-orders/${id}/status`, { status, invoice_customer_id: invoiceCustomerId ?? undefined }).then((r) => r.data),
    dispatch: (id, courierId, invoiceCustomerId = null, changeFromTill = false) =>
        api.post(`/takeaway-orders/${id}/dispatch`, { courier_id: courierId, invoice_customer_id: invoiceCustomerId ?? undefined, change_from_till: changeFromTill }).then((r) => r.data),
    cancelTakeaway: (id, payload) => api.post(`/takeaway-orders/${id}/cancel`, payload).then((r) => r.data),
    repeatOrder: (id, sourceId) => api.post(`/takeaway-orders/${id}/repeat/${sourceId}`).then((r) => r.data),
    notDelivered: (id, payload) => api.post(`/takeaway-orders/${id}/not-delivered`, payload).then((r) => r.data),
    couriers: () => api.get('/couriers').then((r) => r.data.data),
    courierSettlement: () => api.get('/couriers/settlement').then((r) => r.data.data),
    giveFloat: (courierId, amount, openDrawer = true) => api.post(`/couriers/${courierId}/float`, { amount, open_drawer: openDrawer }).then((r) => r.data),
    settleCourier: (courierId, payload) => api.post(`/couriers/${courierId}/settle`, payload).then((r) => r.data.settlement),

    // Repartidor
    myDeliveries: () => api.get('/my-deliveries').then((r) => r.data.data),
    myDelivered: (id, payments) => api.post(`/my-deliveries/${id}/delivered`, { payments }).then((r) => r.data.data),
    myNotDelivered: (id, payload) => api.post(`/my-deliveries/${id}/not-delivered`, payload).then((r) => r.data),

    verifactuStatus: () => api.get('/verifactu/status').then((r) => r.data.notices),
    licenseStatus: () => api.get('/licencia').then((r) => r.data.notices),
    about: () => api.get('/about').then((r) => r.data),
    news: () => api.get('/about/novedades').then((r) => r.data),
    licenses: () => api.get('/about/licencias').then((r) => r.data),
    license: (type, name) => api.get('/about/licencia', { params: { type, name } }).then((r) => r.data.text),
    printers: () => api.get('/printers').then((r) => r.data.data),
    failedJobs: () => api.get('/print-jobs/failed').then((r) => r.data.data),
    retryJob: (id) => api.post(`/print-jobs/${id}/retry`).then((r) => r.data.data),
    redirectJob: (id, printerId) => api.post(`/print-jobs/${id}/redirect`, { printer_id: printerId }).then((r) => r.data.data),
};

/** Código de error de negocio de la API (authorization_required, cash_session_required, open_orders). */
export function errorCode(error) {
    return error?.response?.data?.code ?? null;
}

/** Mensaje legible de un error de la API. */
export function errorMessage(error) {
    const data = error?.response?.data;
    if (data?.errors) return Object.values(data.errors).flat()[0];
    if (data?.message) return data.message;
    if (!error?.response) return 'Sin conexión con el servidor.';
    return 'Algo ha fallado. Inténtalo de nuevo.';
}

export default pos;
