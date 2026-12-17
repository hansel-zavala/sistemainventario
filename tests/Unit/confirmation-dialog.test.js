import assert from 'node:assert/strict';
import { test } from 'node:test';
import { confirmationDialog, formWithDiscard, movementForm, userForm } from '../../resources/js/confirmation-dialog.js';

test('password changes explain which sessions end and require explicit confirmation', async t => {
    for (const [type, consequence] of [
        ['changePassword', /Esta sesión seguirá abierta/],
        ['recoverPassword', /todos tus dispositivos/],
    ]) {
        const { dialog, source } = setup(t);
        const run = t.mock.fn();
        const form = { tagName: 'FORM', querySelector: () => source };
        dialog.show({ type, run }, form);
        assert.match(dialog.variant.description, consequence);
        assert.equal(dialog.$refs.cancel.focus.mock.callCount(), 1);
        await dialog.finish(false);
        assert.equal(run.mock.callCount(), 0);
        assert.equal(source.focus.mock.callCount(), 1);
        dialog.show({ type, run }, form);
        await dialog.finish(true);
        assert.equal(run.mock.callCount(), 1);
    }
});

test('appearance reset waits for confirmation and leaves the current theme on cancel', async t => {
    const { dialog, source } = setup(t);
    const run = t.mock.fn();
    dialog.show({ type: 'resetAppearance', run }, source);
    assert.equal(dialog.variant.label, 'Sí, restablecer');
    await dialog.finish(false);
    assert.equal(run.mock.callCount(), 0);
    dialog.show({ type: 'resetAppearance', run }, source);
    await dialog.finish(true);
    assert.equal(run.mock.callCount(), 1);
});

test('account review explains access changes without exposing password values or saving on cancel', async t => {
    const { dialog, source } = setup(t);
    const wire = {
        usuarioId: 4, email: 'original@example.test', activoUsuario: true, rolUsuario: 'Técnico',
        guardarUsuario: t.mock.fn(), cerrarModal: t.mock.fn(),
    };
    const form = Object.assign(userForm(wire, { super_admin: 'Superadministrador' }), {
        $wire: wire,
        $dispatch(name, detail) {
            assert.equal(name, 'confirm-action');
            assert.ok(!JSON.stringify(detail).includes(wire.password));
            dialog.show(detail, source);
        },
    });
    Object.assign(wire, {
        activoUsuario: false, rolUsuario: 'super_admin', email: 'nuevo@example.test',
        password: 'private-value', password_confirmation: 'private-value',
    });
    form.reviewUser();
    assert.equal(dialog.variant.label, 'Sí, desactivar');
    assert.equal(dialog.record, 'original@example.test');
    assert.match(dialog.variant.description, /Superadministrador/);
    assert.match(dialog.variant.description, /nuevo@example.test/);
    assert.match(dialog.variant.description, /contraseña/);
    await dialog.finish(false);
    assert.equal(wire.guardarUsuario.mock.callCount(), 0);
    form.closeForm();
    assert.equal(dialog.variant.label, 'Sí, descartar');
    await dialog.finish(false);
    assert.equal(wire.cerrarModal.mock.callCount(), 0);
    form.reviewUser();
    await dialog.finish(true);
    assert.equal(wire.guardarUsuario.mock.callCount(), 1);
});

test('account creation, activation and ordinary updates use distinct confirmation labels', async t => {
    for (const [usuarioId, active, label] of [
        [null, true, 'Sí, crear usuario'], [2, false, 'Sí, activar'], [3, true, 'Sí, guardar'],
    ]) {
        const { dialog, source } = setup(t);
        const wire = { usuarioId, activoUsuario: active, email: 'demo@example.test', rolUsuario: 'Técnico', guardarUsuario: t.mock.fn() };
        const form = Object.assign(userForm(wire, { Técnico: 'Técnico' }), {
            $dispatch: (name, detail) => dialog.show(detail, source),
        });
        wire.activoUsuario = true;
        form.reviewUser();
        assert.equal(dialog.variant.label, label);
        assert.equal(wire.guardarUsuario.mock.callCount(), 0);
        await dialog.finish(true);
        assert.equal(wire.guardarUsuario.mock.callCount(), 1);
    }
});

test('workshop dialogs keep the draft on cancel and call the correct close action on discard', async t => {
    const { dialog, source } = setup(t);
    const close = t.mock.fn();
    const draft = { description: '' };
    const form = Object.assign(formWithDiscard(() => draft), {
        $dispatch: (name, detail) => dialog.show(detail, source),
    });
    draft.description = 'Falla eléctrica';
    form.closeForm(close);
    await dialog.finish(false);
    assert.equal(close.mock.callCount(), 0);
    form.closeForm(close);
    await dialog.finish(true);
    assert.equal(close.mock.callCount(), 1);
});

test('workshop actions only run after confirmation', async t => {
    for (const type of ['issueIntake', 'reviseIntake', 'linkEquipment', 'registerEquipment', 'issuePass']) {
        const { dialog, source } = setup(t);
        const run = t.mock.fn();
        dialog.show({ type, run }, source);
        assert.ok(dialog.variant.description);
        await dialog.finish(false);
        assert.equal(run.mock.callCount(), 0);
        dialog.show({ type, run }, source);
        await dialog.finish(true);
        assert.equal(run.mock.callCount(), 1);
    }
});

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

test('a discard confirmation raised by a modal returns focus to its active control', async t => {
    const { dialog, source } = setup(t);
    globalThis.document = { activeElement: source };
    t.after(() => { delete globalThis.document; });
    const modal = { tagName: 'DIALOG', contains: element => element === source };
    dialog.show({ type: 'discard', run: t.mock.fn() }, modal);
    await dialog.finish(false);
    assert.equal(source.focus.mock.callCount(), 1);
});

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

test('a failed Livewire request returns to the original form without retrying or duplicating the notice', async t => {
    const { dialog, source } = setup(t);
    const run = t.mock.fn(() => Promise.reject({ status: 409, body: 'private', errors: null }));
    dialog.show({ type: 'stockOut', run }, source);
    await dialog.finish(true);
    assert.equal(dialog.error, '');
    assert.equal(dialog.busy, false);
    assert.equal(dialog.$root.open, false);
    assert.equal(source.focus.mock.callCount(), 1);
    await dialog.finish(true);
    assert.equal(run.mock.callCount(), 1);
});

test('a server-managed confirmation can still be dismissed if connectivity is lost', async t => {
    const { dialog, source } = setup(t);
    const offline = t.mock.fn(() => Promise.reject({ status: null, body: null, errors: null }));
    dialog.show({ type: 'savePermissions', run: offline, cancel: offline }, source);
    await dialog.finish(true);
    assert.equal(dialog.variant.label, undefined);
    await dialog.finish(true);
    assert.equal(offline.mock.callCount(), 1);
    await dialog.finish(false);
    assert.equal(dialog.$root.open, false);
    assert.equal(dialog.busy, false);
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
