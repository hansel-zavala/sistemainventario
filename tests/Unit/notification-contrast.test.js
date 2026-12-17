import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const css = name => readFileSync(new URL('../../resources/css/' + name, import.meta.url), 'utf8');
const themes = css('appearance.css');
const notifications = css('notifications.css');

function color(block, variable) {
    const match = block.match(new RegExp('--' + variable + ':\\s*#([0-9a-f]{6});', 'i'));
    assert.ok(match, 'Missing color ' + variable);
    return match[1];
}

function luminance(hex) {
    const [r, g, b] = hex.match(/../g).map(channel => {
        const value = parseInt(channel, 16) / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function checkContrast(a, b, minimum, label) {
    const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    const ratio = (light + 0.05) / (dark + 0.05);
    assert.ok(ratio >= minimum, label + ' contrast: ' + ratio.toFixed(2));
}

test('notification text, confirmation labels and icons have sufficient contrast in every palette', () => {
    const variants = new Set();
    const rules = [...themes.matchAll(/^(.+?)\[data-palette='([^']+)'\]\s*\{([^}]+)\}/gm)];
    for (const [, selector, palette, block] of rules) {
        const dark = selector.includes("data-theme='dark'");
        const mode = dark ? 'dark' : 'light';
        const tokens = notifications.split("html[data-theme='dark']")[dark ? 1 : 0];
        variants.add(palette + '/' + mode);
        const surface = color(block, 'theme-surface');
        checkContrast(surface, color(block, 'theme-text'), 4.5, palette + ' ' + mode);
        for (const tone of ['success', 'warning', 'error', 'info', 'processing']) {
            const label = [palette, mode, tone].join(' ');
            const foreground = color(tokens, 'notice-' + tone);
            checkContrast(foreground, surface, 4.5, label);
            checkContrast(foreground, color(tokens, 'notice-' + tone + '-soft'), 3, label + ' icon');
        }
    }
    assert.equal(variants.size, 18);
});
