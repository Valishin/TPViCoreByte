/**
 * Pantalla «Actualizando» (la sirve «puerta» mientras la app está parada).
 * Lee /actualizando/progreso.json (lo escribe tpv-update) y /api/health, y al
 * terminar vuelve a la TPV. Sin dependencias: funciona aunque la app no responda.
 */
export const PHASES = [
    { id: 'copia', label: 'Copia' },
    { id: 'imagen', label: 'Carga de imagen' },
    { id: 'migraciones', label: 'Migraciones' },
    { id: 'arranque', label: 'Arranque' },
    { id: 'comprobacion', label: 'Comprobación' },
];

/** Sin app más de este tiempo: en vez de «arrancando», qué hacer y a quién llamar. */
export const GIVE_UP_MS = 5 * 60 * 1000;
/** El resultado de una actualización deja de contar pasado este tiempo (progreso.json no se borra). */
export const RESULT_TTL_MS = 10 * 60 * 1000;
export const SUPPORT_PHONE = '678 758 210';

const pad = (n) => String(n).padStart(2, '0');
export function elapsed(ms) {
    const s = Math.max(0, Math.floor(ms / 1000));
    return `${Math.floor(s / 60)}:${pad(s % 60)}`;
}

/** Solo rutas de este mismo TPV (nunca otra web) y nunca la propia pantalla. */
export function safeReturn(desde) {
    if (typeof desde !== 'string' || !desde.startsWith('/') || desde.startsWith('//') || desde.startsWith('/actualizando')) return '/';
    return desde;
}

/** A dónde volver: la pantalla de la que se venía (y ?kiosk=1, con el que entra el kiosko). */
export function returnUrl(search) {
    const params = new URLSearchParams(search);
    return safeReturn(params.get('desde')) + (params.get('kiosk') === '1' ? '?kiosk=1' : '');
}

/**
 * Qué enseñar. progreso: el JSON de tpv-update (o null); appUp: /api/health responde;
 * downSince: desde cuándo no responde la app; phone: teléfono de soporte.
 * @returns {{ kind, title, warn, msg, percent, steps, time, goHome, showBack }}
 */
export function view(progreso, appUp, now, pageStart, downSince = pageStart, phone = SUPPORT_PHONE) {
    let p = progreso && typeof progreso === 'object' ? progreso : null;
    // Una actualización ya terminada hace rato no explica que ahora no responda.
    if (p && p.estado !== 'en_curso' && now - Date.parse(p.actualizado) > RESULT_TTL_MS) p = null;
    const start = p?.inicio ? Date.parse(p.inicio) : pageStart;
    const time = `Tiempo: ${elapsed(now - (Number.isFinite(start) ? start : pageStart))}`;
    const current = PHASES.findIndex((f) => f.id === p?.fase);
    const steps = (state) => PHASES.map((f, i) => ({
        label: f.label,
        state: state === 'all' ? 'done' : i < current ? 'done' : i === current ? state : 'pending',
    }));

    if (p?.estado === 'en_curso') {
        const phase = PHASES[current];
        return {
            kind: 'running',
            title: `Actualizando a la versión ${p.version ?? ''}`.trim(),
            warn: 'No apagues el equipo',
            msg: [phase ? `${phase.label}…` : 'Preparando…', p.mensaje].filter(Boolean).join(' '),
            percent: current < 0 ? 3 : Math.round(((current + 0.5) / PHASES.length) * 100),
            steps: steps('current'),
            time, goHome: false, showBack: false,
        };
    }
    if (p?.estado === 'ok') {
        return {
            kind: 'ok', title: `Actualizado a la versión ${p.version ?? ''}`.trim(), warn: '',
            msg: appUp ? 'Volviendo a la TPV…' : 'Arrancando la TPV…', percent: 100, steps: steps('all'),
            time, goHome: appUp, showBack: false,
        };
    }
    if (p?.estado === 'vuelta_atras' || p?.estado === 'error') {
        const previous = p.version_anterior ? ` (${p.version_anterior})` : '';
        return {
            kind: 'failed', title: 'No se ha podido actualizar', warn: appUp ? '' : 'No apagues el equipo',
            msg: `No se ha podido actualizar; sigue funcionando la versión anterior${previous}.`,
            percent: 100, steps: steps('failed'), time, goHome: false, showBack: appUp,
        };
    }
    // Sin actualización en marcha: si la app responde, a la TPV; si no, está arrancando… o no
    // arranca, y entonces se dice qué hacer (se sigue comprobando por detrás).
    const down = { percent: 0, steps: [], time: `Tiempo: ${elapsed(now - downSince)}`, goHome: appUp, showBack: false };
    if (!appUp && now - downSince >= GIVE_UP_MS) {
        return {
            ...down, kind: 'stuck', title: 'El TPV no arranca', warn: 'Reinicia el equipo',
            msg: `Apaga el equipo de la caja con su botón, espera 10 segundos y vuelve a encenderlo. Si sigue igual, llama al soporte: ${phone.replace(/ /g, '\u00a0')}`,
        };
    }
    return { ...down, kind: 'down', title: 'El TPV está arrancando', warn: '', msg: 'Un momento, por favor. Suele tardar 1 o 2 minutos.' };
}

async function getJson(url) {
    try {
        const r = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
        return r.ok ? { ok: true, data: await r.json().catch(() => null) } : { ok: false, data: null };
    } catch {
        return { ok: false, data: null };
    }
}

function start() {
    const root = document.getElementById('tpv-actualizando');
    if (!root) return;
    const $ = (sel) => root.querySelector(sel);
    const pageStart = Date.now();
    const back = returnUrl(location.search);
    let failedSince = null;
    const goBack = () => location.replace(back);
    $('[data-back]').addEventListener('click', goBack);

    let progreso = null;
    let appUp = false;
    let downSince = pageStart;
    let phone = SUPPORT_PHONE;
    fetch('/actualizando/soporte', { cache: 'no-store' })
        .then((r) => (r.ok ? r.text() : ''))
        .then((t) => { phone = t.trim() || phone; })
        .catch(() => {});
    const render = () => {
        const v = view(progreso, appUp, Date.now(), pageStart, downSince, phone);
        root.className = `u u--${v.kind}`;
        $('[data-title]').textContent = v.title;
        $('[data-warn]').textContent = v.warn;
        $('[data-warn]').hidden = !v.warn;
        $('[data-msg]').textContent = v.msg;
        $('[data-time]').textContent = v.time;
        $('[data-fill]').style.width = `${v.percent}%`;
        $('[data-bar]').hidden = v.kind === 'down' || v.kind === 'stuck';
        $('[data-bar]').setAttribute('aria-valuenow', String(v.percent));
        $('[data-steps]').replaceChildren(...v.steps.map((s) => {
            const li = document.createElement('li');
            li.textContent = s.label;
            li.dataset.state = s.state;
            return li;
        }));
        $('[data-back]').hidden = !v.showBack;
        if (v.goHome) goBack();
        // Vuelta atrás con la app ya en marcha: a la TPV a los 15 s (o antes con el botón).
        if (v.kind === 'failed' && v.showBack) {
            failedSince ??= Date.now();
            if (Date.now() - failedSince > 15000) goBack();
        }
    };
    const poll = async () => {
        const [p, h] = await Promise.all([getJson('/actualizando/progreso.json'), getJson('/api/health')]);
        progreso = p.data;
        appUp = h.ok;
        // Mientras se actualiza no cuenta como «no arranca».
        if (appUp || progreso?.estado === 'en_curso') downSince = Date.now();
        render();
    };
    poll();
    setInterval(poll, 2000);
    setInterval(render, 1000);
}

if (typeof document !== 'undefined') start();
