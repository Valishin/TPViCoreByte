/**
 * Pantalla «Actualizando» (la sirve «puerta», fuera de la SPA): se va a ella al
 * avisar el equipo (evento update.starting) o si la API contesta 503 con la
 * cabecera X-TPV-Actualizando (la app está parada). Al terminar, vuelve aquí.
 */
export function updateScreenUrl(path = window.location.pathname) {
    return `/actualizando/?desde=${encodeURIComponent(path || '/')}`;
}

export function goToUpdateScreen() {
    if (window.location.pathname.startsWith('/actualizando')) return;
    window.location.assign(updateScreenUrl());
}

/** «Reiniciar TPV»: a la pantalla de «puerta», que vuelve sola al PIN cuando la TPV está lista. */
export const RESTART_URL = '/actualizando/?desde=/&motivo=reiniciar';

export function goToRestartScreen() {
    if (window.location.pathname.startsWith('/actualizando')) return;
    window.location.assign(RESTART_URL);
}

export function isUpdateResponse(response) {
    return response?.status === 503 && Boolean(response.headers?.['x-tpv-actualizando']);
}
