import assert from 'node:assert/strict';
import { test } from 'node:test';
import { exportDesign } from '../../resources/js/export-design.js';

test('signature preview respects scope, individual switches and physical spacing', () => {
    const editor = exportDesign({ a4: { ancho: 210, alto: 297 } }, {}, ['inventario.equipos.exportar']);
    const firmas = { activas: true, todas: false, documentos: [], responsables: [], espacio: 21, alineacion: 'derecha' };
    editor.$wire = { firmas, pagina: { papel: 'a4', orientacion: 'vertical' } };
    editor.addSignature();
    assert.equal(editor.signatureError, 'Completa el nombre del responsable de la firma 1.');
    Object.assign(firmas.responsables[0], { nombre: 'Ana', cargo: 'Dirección', responsabilidad: 'Revisión' });
    assert.equal(editor.signatureError, '');
    assert.deepEqual(editor.visibleSignatures, []);
    firmas.documentos.push('inventario.equipos.exportar');
    assert.deepEqual(editor.visibleSignatures, firmas.responsables);
    assert.deepEqual(editor.signatureStyle, { paddingTop: '10cqw', justifyContent: 'flex-end' });
    editor.addSignature();
    assert.equal(editor.signatureStyle.justifyContent, 'space-around');
    firmas.responsables[0].activa = false;
    assert.deepEqual(editor.visibleSignatures, [firmas.responsables[1]]);
    firmas.activas = false;
    assert.deepEqual(editor.visibleSignatures, []);
    firmas.activas = firmas.todas = true;
    firmas.documentos = [];
    assert.equal(editor.visibleSignatures.length, 1);
    editor.documentId = 'taller:servicio:imprimir';
    assert.deepEqual(editor.visibleSignatures, []);
});

test('saving locates an incomplete signature or hidden margin and confirms once the draft is valid', () => {
    const editor = exportDesign({}, {});
    editor.$wire = { firmas: { responsables: [] }, personalizados: {}, texto: 'Institución', pagina: {}, pie: { texto: '' } };
    editor.setMargins(12);
    editor.initial = editor.snapshot();
    const events = [];
    editor.focusError = tab => events.push(tab);
    editor.$dispatch = (_, action) => events.push(action.type);
    editor.confirm('saveDesign');
    assert.deepEqual(events, []);
    editor.addSignature();
    Object.assign(editor.$wire.firmas.responsables[0], { nombre: 'Ana', cargo: 'Dirección' });
    editor.confirm('saveDesign');
    editor.addSignature();
    const second = editor.$wire.firmas.responsables[1];
    Object.assign(second, { nombre: 'Luis', cargo: '  ', responsabilidad: 'Entrega' });
    assert.equal(editor.saveError.message, 'Completa el cargo de la firma 2.');
    editor.confirm('saveDesign');
    second.cargo = 'Técnico';
    editor.$wire.pagina.derecho = null;
    editor.confirm('saveDesign');
    editor.$wire.pagina.derecho = 12;
    editor.confirm('saveDesign');
    assert.deepEqual(events, ['saveDesign', 'firmas', 'pagina', 'saveDesign']);
});

test('the editor limits signatures to three and removes only the confirmed draft entry', () => {
    const editor = exportDesign({}, {});
    const firmas = { responsables: [] };
    editor.$wire = { firmas, personalizados: {} };
    editor.initial = editor.snapshot();
    for (let i = 0; i < 4; i++) editor.addSignature();
    assert.equal(editor.pending, true);
    const [first, , last] = firmas.responsables;
    let action;
    editor.$dispatch = (_, detail) => { action = detail; };
    editor.confirm('removeSignature', 1);
    assert.equal(firmas.responsables.length, 3);
    action.run();
    assert.deepEqual(firmas.responsables, [first, last]);
});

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
