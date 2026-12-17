import assert from 'node:assert/strict';
import { test } from 'node:test';
import { toastStack } from '../../resources/js/toast-stack.js';

function setup(t) {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    return toastStack();
}

const notice = { type: 'success', title: 'Guardado', message: 'Cambios guardados.' };

test('only accepts the known history action on success', t => {
    const stack = setup(t);
    stack.notify({ ...notice, action: 'https://example.org' });
    assert.equal(stack.visible[0].action, null);
    stack.notify({ ...notice, action: 'reportHistory' });
    assert.equal(stack.visible[0].action, 'reportHistory');
    stack.notify({ ...notice, type: 'error', action: 'reportHistory' });
    assert.equal(stack.visible[1].action, null);
});

test('a critical upgrade bypasses processing without losing focus or queued notices', t => {
    const stack = setup(t);
    for (const id of ['A', 'B', 'C']) stack.notify({ ...notice, id, type: 'processing' });
    stack.pause(stack.visible[2], 'focused', true);
    stack.notify(notice);
    const error = { ...notice, type: 'error', id: 'session' };
    stack.notify(error);
    stack.notify({ ...error, critical: true });
    t.mock.timers.tick(60000);
    assert.deepEqual(stack.visible.map(item => item.key), ['A', 'session', 'C']);
    assert.equal(stack.visible[1].closing, false);
    assert.equal(stack.visible[2].focused, true);
    stack.dismiss(stack.visible[1]);
    t.mock.timers.tick(150);
    assert.deepEqual(stack.visible.map(item => item.key), ['A', 'C', 'B']);
    assert.equal(stack.items[3].timer, undefined);
});

test('keeps the same stack accessible inside a dialog and returns it to the layout on close', t => {
    const stack = setup(t);
    const hooks = new Map();
    const layout = { append: element => { element.parentElement = layout; } };
    const dialog = { append: element => { element.parentElement = dialog; } };
    const root = { parentElement: layout, contains: () => false };
    const events = new EventTarget();
    let open = true;
    let position;
    globalThis.document = Object.assign(events, { querySelectorAll: () => open ? [dialog] : [] });
    globalThis.window = {
        Alpine: { mutateDom: callback => callback() },
        Livewire: { hook(name, callback) {
            hooks.set(name, callback);
            return () => hooks.delete(name);
        } },
    };
    t.after(() => {
        delete globalThis.document;
        delete globalThis.window;
    });
    stack.$root = root;
    stack.$watch = (_, callback) => { position = callback; };
    stack.init();
    stack.notify(notice);
    position();
    assert.equal(root.parentElement, dialog);
    hooks.get('morph')();
    assert.equal(root.parentElement, layout);
    hooks.get('morphed')();
    assert.equal(root.parentElement, dialog);
    open = false;
    events.dispatchEvent(new Event('close'));
    assert.equal(root.parentElement, layout);
    assert.equal(stack.visible.length, 1);
    open = true;
    events.dispatchEvent(new Event('focusin'));
    assert.equal(root.parentElement, dialog);
    t.mock.timers.tick(1000);
    events.hidden = true;
    events.dispatchEvent(new Event('visibilitychange'));
    stack.notify({ ...notice, title: 'Nuevo aviso' });
    t.mock.timers.tick(60000);
    assert.equal(stack.visible.length, 2);
    events.hidden = false;
    events.dispatchEvent(new Event('visibilitychange'));
    t.mock.timers.tick(3000);
    assert.equal(stack.visible[0].closing, true);
    assert.equal(stack.visible[1].closing, false);
    stack.destroy();
    assert.equal(hooks.size, 0);
    events.hidden = true;
    events.dispatchEvent(new Event('visibilitychange'));
    assert.equal(stack.pageHidden, false);
});

test('closing a focused notice restores the original control without scrolling the form', t => {
    const stack = setup(t);
    const source = { isConnected: true, focus: t.mock.fn() };
    stack.$root = { contains: () => false, closest: () => null };
    stack.notify(notice);
    const [item] = stack.visible;
    stack.pause(item, 'focused', true, source);
    stack.dismiss(item);
    assert.equal(source.focus.mock.callCount(), 1);
    assert.deepEqual(source.focus.mock.calls[0].arguments, [{ preventScroll: true }]);
});

test('focus never escapes the current modal when a notice is dismissed', t => {
    const stack = setup(t);
    const outside = { isConnected: true, focus: t.mock.fn() };
    const cancel = { focus: t.mock.fn() };
    const dialog = { contains: () => false, querySelector: () => cancel };
    stack.$root = { contains: () => false, closest: () => dialog };
    stack.notify(notice);
    const [item] = stack.visible;
    stack.pause(item, 'focused', true, outside);
    stack.dismiss(item);
    assert.equal(outside.focus.mock.callCount(), 0);
    assert.equal(cancel.focus.mock.callCount(), 1);
});

test('limits visible notices, ignores duplicates and starts queued timers on display', t => {
    const stack = setup(t);
    for (const message of ['A', 'A', 'B', 'C', 'D', 'D']) stack.notify({ ...notice, message });
    assert.deepEqual(stack.visible.map(item => item.message), ['A', 'B', 'C']);
    t.mock.timers.tick(4000);
    t.mock.timers.tick(150);
    assert.deepEqual(stack.visible.map(item => item.message), ['D']);
    t.mock.timers.tick(3999);
    assert.equal(stack.visible[0].closing, false);
    t.mock.timers.tick(1);
    assert.equal(stack.visible[0].closing, true);
});

test('resumes the remaining duration only after both hover and focus end', t => {
    const stack = setup(t);
    stack.notify({ ...notice, duration: 1000 });
    const [item] = stack.visible;
    t.mock.timers.tick(600);
    stack.pause(item, 'hovered', true);
    stack.pause(item, 'focused', true);
    stack.pause(item, 'hovered', false);
    t.mock.timers.tick(9000);
    stack.pause(item, 'focused', false);
    t.mock.timers.tick(399);
    assert.equal(item.closing, false);
    t.mock.timers.tick(1);
    assert.equal(item.closing, true);
});

test('replaces processing in place and keeps critical errors until dismissed', t => {
    const stack = setup(t);
    stack.notify({ ...notice, id: 'save', type: 'processing' });
    t.mock.timers.tick(60000);
    assert.equal(stack.visible[0].closing, false);
    stack.notify({ ...notice, id: 'save', type: 'error', critical: true });
    t.mock.timers.tick(60000);
    assert.deepEqual(stack.visible.map(item => item.type), ['error']);
    stack.dismiss(stack.visible[0]);
    t.mock.timers.tick(150);
    assert.equal(stack.visible.length, 0);
});

test('applies the info, warning and error durations independently', t => {
    const stack = setup(t);
    for (const type of ['info', 'warning', 'error']) stack.notify({ ...notice, type });
    for (const delay of [4000, 2000, 2000]) {
        t.mock.timers.tick(delay - 1);
        assert.equal(stack.visible.some(item => item.closing), false);
        t.mock.timers.tick(1);
        assert.equal(stack.visible.filter(item => item.closing).length, 1);
    }
});
