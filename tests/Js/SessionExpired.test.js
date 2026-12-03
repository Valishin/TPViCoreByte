import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';

vi.mock('@/services/echo', () => ({ default: { private: () => ({ listen() { return this; } }), leave: vi.fn(), connector: { pusher: { connection: { state: 'connected', bind: vi.fn() } } } } }));

import api from '@/services/api';
import App from '@/App.vue';
import { useSessionStore } from '@/stores/session';

/** El servidor contesta lo que diga `reply` (sin red). */
let reply;
let wrapper;
beforeEach(() => {
    setActivePinia(createPinia());
    api.defaults.adapter = (config) => {
        const { status, data } = reply(config);
        const response = { status, data, headers: {}, config };
        return status < 400 ? Promise.resolve(response) : Promise.reject(Object.assign(new Error(String(status)), { response, config }));
    };
});
afterEach(() => wrapper?.unmount());

async function start(user) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/entrar', component: { render: () => null }, meta: { public: true } },
            { path: '/mesas', component: { render: () => null } },
        ],
    });
    const session = useSessionStore();
    session.user = user;
    router.push('/mesas');
    await router.isReady();
    wrapper = mount(App, { shallow: true, global: { plugins: [pinia, router] } });
    await flushPromises();
    return { router, session };
}

describe('Sesión cerrada en el servidor', () => {
    it('tras reiniciar la app, la siguiente petición lleva al PIN', async () => {
        reply = () => ({ status: 200, data: { data: [] } });
        const { router, session } = await start({ id: 7, role: 'camarero' });
        expect(router.currentRoute.value.path).toBe('/mesas');

        reply = () => ({ status: 401, data: { message: 'Unauthenticated.' } });
        await api.get('/rooms').catch(() => {});
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/entrar');
        expect(session.isLoggedIn).toBe(false);
    });

    it('al abrir la TPV con una sesión de antes: no hay usuario', async () => {
        reply = () => ({ status: 401, data: { message: 'Unauthenticated.' } });
        const session = useSessionStore();
        await session.check();
        expect(session.checked).toBe(true);
        expect(session.isLoggedIn).toBe(false);
    });

    it('otros errores no cierran nada', async () => {
        reply = () => ({ status: 403, data: {} });
        const { router, session } = await start({ id: 7, role: 'camarero' });
        await api.get('/rooms').catch(() => {});
        await flushPromises();
        expect(session.isLoggedIn).toBe(true);
        expect(router.currentRoute.value.path).toBe('/mesas');
    });
});
