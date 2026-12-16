import assert from 'node:assert/strict';
import { test } from 'node:test';
import { toastStack } from '../../resources/js/toast-stack.js';

function setup(t) {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    return toastStack();
}

const notice = { type: 'success', title: 'Guardado', message: 'Cambios guardados.' };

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
