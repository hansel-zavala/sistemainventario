import assert from 'node:assert/strict';
import { test } from 'node:test';
import { reportDownload } from '../../resources/js/report-download.js';

function setup(t) {
    const notices = [];
    const link = { click: t.mock.fn() };
    globalThis.window = new EventTarget();
    window.addEventListener('toast', event => notices.push(event.detail));
    globalThis.document = { createElement: () => link };
    t.after(() => {
        delete globalThis.window;
        delete globalThis.document;
        if (link.href) URL.revokeObjectURL(link.href);
    });
    t.mock.method(globalThis, 'setTimeout', () => {});
    return { notices, link, action: reportDownload() };
}

test('an export waits for the file and replaces its processing notification only once', async t => {
    const { notices, link, action } = setup(t);
    const pending = Promise.withResolvers();
    const request = t.mock.method(globalThis, 'fetch', () => pending.promise);
    const data = { token: 'csrf', filtros: { estado: 'activo' }, opciones: { detalle: true } };
    const download = action.download('/export', 'EXCEL', data);
    await action.download('/export', 'EXCEL', data);
    assert.equal(request.mock.callCount(), 1);
    assert.equal(action.busy, true);
    assert.deepEqual(notices.map(item => item.type), ['processing']);
    const options = request.mock.calls[0].arguments[1];
    assert.equal(options.method, 'POST');
    assert.equal(options.headers['X-CSRF-TOKEN'], data.token);
    assert.deepEqual(JSON.parse(options.body), { filtros: data.filtros, opciones: data.opciones });
    pending.resolve(new Response('file', { headers: { 'Content-Disposition': 'attachment; filename="reporte.xlsx"' } }));
    await download;
    assert.equal(action.busy, false);
    assert.equal(link.download, 'reporte.xlsx');
    assert.equal(link.click.mock.callCount(), 1);
    assert.deepEqual(notices.map(item => item.type), ['processing', 'success']);
    assert.equal(notices[0].id, notices[1].id);
    assert.equal(notices[0].action, null);
    assert.equal(notices[1].action, 'reportHistory');
});

test('originals use the existing download route without generating a new report', async t => {
    const { notices, link, action } = setup(t);
    const request = t.mock.method(globalThis, 'fetch', async () =>
        new Response('file', { headers: { 'Content-Disposition': 'attachment; filename=REP-000001.pdf' } }));
    await action.download('/original');
    assert.equal(request.mock.calls[0].arguments[1].body, undefined);
    assert.equal(notices[1].type, 'success');
    assert.equal(notices[1].action, null);
    assert.equal(link.download, 'REP-000001.pdf');
});

test('failed, empty and unauthenticated downloads never show success or expose server details', async t => {
    const { notices, link, action } = setup(t);
    const responses = [
        new Response('internal details', { status: 403 }),
        new Response('internal details', { status: 419 }),
        new Response('internal details', { status: 422 }),
        new Response('internal details', { status: 500 }),
        new Response('login page'),
        new Response('', { headers: { 'Content-Disposition': 'attachment; filename=empty.pdf' } }),
    ];
    t.mock.method(globalThis, 'fetch', async () => {
        if (!responses.length) throw new Error('internal details');
        return responses.shift();
    });
    for (const expected of [/permiso/, /sesión/, /filtros/, /archivo/, /archivo/, /archivo/, /conexión/]) {
        await action.download('/original');
        const [pending, error] = notices.slice(-2);
        assert.equal(error.action, null);
        assert.equal(pending.id, error.id);
        assert.equal(error.type, 'error');
        assert.match(error.message, expected);
        assert.doesNotMatch(error.message, /internal details/);
        assert.equal(action.busy, false);
    }
    assert.equal(link.click.mock.callCount(), 0);
});
