import assert from 'node:assert/strict';
import { test } from 'node:test';
import { confirmationDialog, movementForm } from '../../resources/js/confirmation-dialog.js';

test('movement forms only request discard when the current draft differs from the initial values', async t => {
    const items = [{ quantity: 1 }];
    const close = t.mock.fn();
    const { dialog, source } = setup(t);
    const form = Object.assign(movementForm(() => items), {
        $wire: { cerrarModal: close },
        $dispatch: (name, detail) => dialog.show(detail, source),
    });
    items[0].quantity = 2;
    form.closeForm();
    assert.equal(dialog.variant.label, 'Sí, descartar');
    await dialog.finish(false);
    assert.equal(close.mock.callCount(), 0);
    form.closeForm();
    await dialog.finish(true);
    assert.equal(close.mock.callCount(), 1);
    items[0].quantity = 1;
    form.closeForm();
    assert.equal(close.mock.callCount(), 2);
});

test('movement confirmations wait for consent and restore focus to the submit button', async t => {
    for (const type of ['stockIn', 'stockOut', 'reserve', 'returnItems']) {
        const { dialog, source } = setup(t);
        const run = t.mock.fn();
        const form = { tagName: 'FORM', querySelector: () => source };
        dialog.show({ type, run }, form);
        assert.equal(dialog.variant.tone, 'info');
        await dialog.finish(false);
        assert.equal(run.mock.callCount(), 0);
        assert.equal(source.focus.mock.callCount(), 1);
        dialog.show({ type, run }, form);
        await dialog.finish(true);
        assert.equal(run.mock.callCount(), 1);
    }
});

function setup(t) {
    const source = { isConnected: true, focus: t.mock.fn() };
    const dialog = Object.assign(confirmationDialog(), {
        $root: {
            open: false,
            showModal() { this.open = true; },
            close() { this.open = false; },
        },
        $refs: { cancel: { focus: t.mock.fn() } },
        $nextTick: callback => callback(),
    });
    return { dialog, source };
}

test('cancellation keeps the draft and restores focus without executing the action', async t => {
    const { dialog, source } = setup(t);
    const run = t.mock.fn();
    const cancel = t.mock.fn();
    dialog.show({ type: 'discard', run, cancel }, source);
    assert.equal(dialog.$refs.cancel.focus.mock.callCount(), 1);
    await dialog.finish(false);
    assert.equal(run.mock.callCount(), 0);
    assert.equal(cancel.mock.callCount(), 1);
    assert.equal(source.focus.mock.callCount(), 1);
    assert.equal(dialog.$root.open, false);
});

test('pending operation blocks dismissal, duplicate clicks and replacement', async t => {
    const { dialog, source } = setup(t);
    const pending = Promise.withResolvers();
    const run = t.mock.fn(() => pending.promise);
    dialog.show({ type: 'cancelReservation', run }, source);
    const result = dialog.finish(true);
    await dialog.finish(true);
    await dialog.finish(false);
    dialog.show({ type: 'activate', run }, source);
    assert.equal(dialog.variant.label, 'Sí, cancelar reserva');
    assert.equal(dialog.$root.open, true);
    assert.equal(run.mock.callCount(), 1);
    pending.resolve();
    await result;
    assert.equal(dialog.$root.open, false);
    assert.equal(dialog.busy, false);
});

test('business restrictions only allow acknowledgement', async t => {
    const { dialog, source } = setup(t);
    const run = t.mock.fn(async () => 'Hay un préstamo pendiente.');
    dialog.show({ type: 'deactivate', run }, source);
    await dialog.finish(true);
    assert.equal(dialog.variant.description, 'Hay un préstamo pendiente.');
    assert.equal(dialog.variant.label, undefined);
    await dialog.finish(true);
    assert.equal(run.mock.callCount(), 1);
    await dialog.finish(false);
    assert.equal(dialog.$root.open, false);
});

test('rejects method names and prevents uncertain retries after a failed request', async t => {
    const { dialog, source } = setup(t);
    dialog.show({ type: 'activate', run: 'guardar' }, source);
    assert.equal(dialog.$root.open, false);
    const run = t.mock.fn(async () => { throw new Error('private'); });
    dialog.show({ type: 'reset', run }, source);
    await dialog.finish(true);
    assert.match(dialog.error, /Actualiza la página/);
    assert.doesNotMatch(dialog.error, /private/);
    await dialog.finish(true);
    assert.equal(run.mock.callCount(), 1);
    await dialog.finish(false);
    assert.equal(dialog.$root.open, false);
});
