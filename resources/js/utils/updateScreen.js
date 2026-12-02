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

export function isUpdateResponse(response) {
    return response?.status === 503 && Boolean(response.headers?.['x-tpv-actualizando']);
}
