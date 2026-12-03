import axios from 'axios';
import { goToUpdateScreen, isUpdateResponse } from '@/utils/updateScreen';

/**
 * Cliente HTTP de la SPA.
 *
 * Sanctum en modo SPA: autenticación por cookie de sesión + XSRF-TOKEN.
 * La SPA se sirve desde el mismo origen que la API, así que las rutas son
 * relativas y funcionan igual en localhost, por IP de la LAN o en el mini PC.
 */
const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

// La app está parada por una actualización («puerta» contesta 503 + X-TPV-Actualizando).
api.interceptors.response.use(undefined, (error) => {
    if (isUpdateResponse(error?.response)) goToUpdateScreen();
    return Promise.reject(error);
});

// La sesión ya no vale (arranque de la TPV, «Reiniciar TPV», caducada…): lo decide App.vue.
let unauthenticated = null;
export function onUnauthenticated(handler) {
    unauthenticated = handler;
}
api.interceptors.response.use(undefined, (error) => {
    if (error?.response?.status === 401) unauthenticated?.();
    return Promise.reject(error);
});

/** Pide la cookie CSRF antes de un login u otra petición con estado. */
export function csrf() {
    return axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

export default api;
