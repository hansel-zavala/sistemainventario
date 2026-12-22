import assert from 'node:assert/strict';
import { test } from 'node:test';
import { exportDesign } from '../../resources/js/export-design.js';

test('paper rotation preserves physical margins and a manual adjustment changes only its side', () => {
    const editor = exportDesign({ a4: { nombre: 'A4', ancho: 210, alto: 297 } }, {});
    editor.$wire = { pagina: { papel: 'a4', orientacion: 'vertical' } };
    editor.setMargins(15);
    editor.$wire.pagina.izquierdo = 25;

    assert.equal(editor.sheetStyle.aspectRatio, '210 / 297');
    assert.deepEqual(editor.margins, [15, 15, 15, 25]);
    editor.$wire.pagina.orientacion = 'horizontal';
    assert.equal(editor.sheetStyle.aspectRatio, '297 / 210');
    const mm = editor.sheetStyle.padding.split(' ').map(value => Math.round(parseFloat(value) * 297 / 100));
    assert.deepEqual(mm, [15, 15, 15, 25]);
});

test('the institutional header adapts text contrast without changing fixed templates', () => {
    const editor = exportDesign({}, { institucional: {}, moderno: { fondo: '#16385e', alterno: '#edf3fa' } });
    editor.$wire = { encabezado: { color: '#101010' } };
    const fixed = editor.tableStyle('moderno');
    assert.equal(editor.tableStyle('institucional')['--header-text'], '#ffffff');
    editor.$wire.encabezado.color = '#ffff00';
    assert.equal(editor.tableStyle('institucional')['--header-text'], '#000000');
    assert.deepEqual(editor.tableStyle('moderno'), fixed);
});
