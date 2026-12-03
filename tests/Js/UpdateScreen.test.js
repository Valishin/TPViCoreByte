import { describe, expect, it } from 'vitest';
import { GIVE_UP_MS, PHASES, RESTART_TTL_MS, RESTART_WAIT_MS, elapsed, isRestarting, returnUrl, safeReturn, view } from '../../docker/production/puerta/actualizando/app.js';
import { isUpdateResponse, updateScreenUrl } from '@/utils/updateScreen';

const now = Date.parse('2026-12-02T10:03:05Z');
const start = Date.parse('2026-12-02T10:00:00Z');

describe('Pantalla «Actualizando» (puerta)', () => {
    it('en curso: versión, «no apagues», fase actual y tiempo', () => {
        const v = view({ estado: 'en_curso', version: '1.3.0', fase: 'migraciones', inicio: '2026-12-02T10:00:00Z' }, false, now, now);
        expect(v.title).toBe('Actualizando a la versión 1.3.0');
        expect(v.warn).toBe('No apagues el equipo');
        expect(v.steps.map((s) => s.state)).toEqual(['done', 'done', 'current', 'pending', 'pending']);
        expect(v.msg).toBe('Migraciones…');
        expect(v.time).toBe('Tiempo: 3:05');
        expect(v.percent).toBe(50);
        expect(v.goHome).toBe(false);
    });

    it('terminada: vuelve a la TPV cuando la app responde', () => {
        expect(view({ estado: 'ok', version: '1.3.0' }, false, now, start).goHome).toBe(false);
        const v = view({ estado: 'ok', version: '1.3.0' }, true, now, start);
        expect(v.goHome).toBe(true);
        expect(v.steps.every((s) => s.state === 'done')).toBe(true);
    });

    it('vuelta atrás: sigue la versión anterior', () => {
        const v = view({ estado: 'vuelta_atras', version: '1.3.0', version_anterior: '1.2.0', fase: 'comprobacion' }, true, now, start);
        expect(v.title).toBe('No se ha podido actualizar');
        expect(v.msg).toBe('No se ha podido actualizar; sigue funcionando la versión anterior (1.2.0).');
        expect(v.showBack).toBe(true);
        expect(v.steps[4].state).toBe('failed');
    });

    it('sin actualización: a la TPV si responde; si no, está arrancando', () => {
        expect(view(null, true, now, start).goHome).toBe(true);
        expect(view(null, false, now, start).title).toBe('El TPV está arrancando');
    });

    it('si no arranca en 5 minutos: qué hacer y el teléfono de soporte', () => {
        expect(view(null, false, start + GIVE_UP_MS - 1, start).kind).toBe('down');
        const v = view(null, false, start + GIVE_UP_MS, start, start, '600 000 000');
        expect(v.kind).toBe('stuck');
        expect(v.warn).toBe('Reinicia el equipo');
        expect(v.msg).toContain('llama al soporte: 600\u00a0000\u00a0000');
        // Sigue comprobando: si la app acaba arrancando, entra sola.
        expect(view(null, true, start + GIVE_UP_MS, start).goHome).toBe(true);
    });

    it('el resultado de una actualización de hace rato no tapa que no arranca', () => {
        const ok = { estado: 'ok', version: '1.3.0', actualizado: '2026-12-02T10:00:00Z' };
        expect(view(ok, false, start + 60_000, start).kind).toBe('ok');
        expect(view(ok, false, start + 24 * 3600_000, start).kind).toBe('stuck');
    });

    it('«Reiniciar TPV»: «Reiniciando…» hasta que el equipo termina, aunque la app aún responda', () => {
        const at = '2026-12-02T10:00:00Z';
        const t = Date.parse(at);
        const running = { accion: 'reiniciar', estado: 'en_curso', at };
        // Recién pulsado, antes de que el equipo empiece; pero no para siempre (pudo rechazarse).
        expect(isRestarting(null, t, true, 1000)).toBe(true);
        expect(isRestarting(null, t, true, RESTART_WAIT_MS)).toBe(false);
        // Un móvil que llega sin haberlo pedido.
        expect(isRestarting(running, t + 30_000, false, 0)).toBe(true);
        expect(isRestarting({ ...running, estado: 'ok' }, t + 40_000, false, 60_000)).toBe(false);
        expect(isRestarting({ ...running, accion: 'apagar' }, t, false, 0)).toBe(false);
        // Se quedó a medias (corte de luz): no deja la pantalla atascada.
        expect(isRestarting(running, t + RESTART_TTL_MS, false, 0)).toBe(false);

        const v = view(null, true, now, start, start, '', true);
        expect(v.title).toBe('Reiniciando la TPV…');
        expect(v.goHome).toBe(false);
        expect(view(null, true, now, start).goHome).toBe(true);
    });

    it('conserva ?kiosk=1 al volver', () => {
        expect(returnUrl('?desde=/&kiosk=1')).toBe('/?kiosk=1');
        expect(returnUrl('?desde=%2Fmesas&')).toBe('/mesas');
    });

    it('vuelve solo a rutas de este TPV', () => {
        expect(safeReturn('/mesas/pedido/3')).toBe('/mesas/pedido/3');
        expect(safeReturn('//otra.web')).toBe('/');
        expect(safeReturn('https://otra.web')).toBe('/');
        expect(safeReturn('/actualizando/')).toBe('/');
        expect(elapsed(61000)).toBe('1:01');
        expect(PHASES).toHaveLength(5);
    });
});

describe('La SPA se va a «Actualizando»', () => {
    it('con el 503 de «puerta» (y no con cualquier 503)', () => {
        expect(isUpdateResponse({ status: 503, headers: { 'x-tpv-actualizando': '1' } })).toBe(true);
        expect(isUpdateResponse({ status: 503, headers: {} })).toBe(false);
        expect(updateScreenUrl('/mesas/pedido/3')).toBe('/actualizando/?desde=%2Fmesas%2Fpedido%2F3');
    });
});
