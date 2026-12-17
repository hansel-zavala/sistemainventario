import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerLivewireErrors } from '../../resources/js/livewire-errors.js';
import { toastStack } from '../../resources/js/toast-stack.js';

function setup(t) {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const stack = toastStack();
    const hooks = {};
    const notices = [];
    globalThis.window = new EventTarget();
    t.after(() => { delete globalThis.window; });
    window.Livewire = {
        interceptRequest(register) {
            register({
                onError: fn => { hooks.error = fn; },
                onFailure: fn => { hooks.failure = fn; },
                onDump: fn => { hooks.dump = fn; },
            });
        },
    };
    window.addEventListener('toast', event => {
        notices.push(event.detail);
        stack.notify(event.detail);
    });
    registerLivewireErrors();
    return { hooks, stack, notices };
}

test('HTTP failures suppress the default page and only expose safe Spanish messages', t => {
    const { hooks, notices } = setup(t);
    const preventDefault = t.mock.fn();
    for (const [status, expected] of [
        [403, /permiso/], [404, /disponibles/], [409, /datos actuales/], [412, /datos actuales/],
        [413, /tamaño/], [422, /solicitud/], [429, /Espera/], [500, /resultado/],
        [503, /resultado/], [200, /resultado/],
    ]) {
        hooks.error({ response: { status }, body: 'private server details', preventDefault });
        const notice = notices.at(-1);
        assert.match(notice.message, expected);
        assert.ok(['warning', 'error'].includes(notice.type));
        assert.doesNotMatch(JSON.stringify(notice), /private/);
    }
    assert.equal(notices.length, 10);
    assert.equal(preventDefault.mock.callCount(), 10);
});

test('expired sessions share a single persistent warning until manual dismissal', t => {
    const { hooks, stack } = setup(t);
    for (const status of [419, 401, 419]) {
        hooks.error({ response: { status }, preventDefault() {} });
    }
    t.mock.timers.tick(60000);
    assert.equal(stack.items.length, 1);
    assert.equal(stack.visible[0].title, 'Sesión vencida');
    stack.dismiss(stack.visible[0]);
    t.mock.timers.tick(150);
    assert.equal(stack.items.length, 0);
});

test('cancellations and debug output stay silent while network and upload errors are reported', t => {
    const { hooks, notices } = setup(t);
    const preventDefault = t.mock.fn();
    hooks.failure({ error: new DOMException('cancelled', 'AbortError') });
    hooks.error({ response: { aborted: true }, preventDefault });
    hooks.dump({ html: 'private', preventDefault });
    assert.equal(preventDefault.mock.callCount(), 2);
    assert.equal(notices.length, 0);
    hooks.failure({ error: new TypeError('private') });
    window.dispatchEvent(new CustomEvent('livewire-upload-error', { detail: { property: 'private' } }));
    assert.deepEqual(notices.map(item => item.title), ['Error de conexión', 'No se pudo subir el archivo']);
    assert.doesNotMatch(JSON.stringify(notices), /private/);
});
