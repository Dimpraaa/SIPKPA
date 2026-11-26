import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initKurikulumForm } from '../resources/js/kurikulum-form.js';

test('moving materials changes their order and submitted indices without losing names or session counts', () => {
    const h = harness();
    try {
        h.action(1, 'up');
        assert.deepEqual(h.names(), ['Perdata', 'Kode Etik']);
        assert.equal(h.rows[0].fields.nama_materi.name, 'materi[0][nama_materi]');
        assert.equal(h.rows[0].fields.urutan.value, 1);
        assert.equal(h.rows[0].fields.jumlah_sesi.value, 3);
        assert.equal(h.rows[0].labels[0].htmlFor, 'materi-0-nama_materi');
        assert.equal(h.rows[0].fields.nama_materi.focused, true);
        h.action(0, 'down');
        assert.deepEqual(h.names(), ['Kode Etik', 'Perdata']);
        assert.equal(h.summary.textContent, '2 materi · 5 sesi');
    } finally { h.stop(); }
});

test('ordering stays within each group and does not offer moves that detail pages would ignore', () => {
    const h = harness();
    try {
        h.rows[0].fields.kelompok.value = 'dasar';
        h.rows[1].fields.kelompok.value = 'pendukung';
        h.input();
        assert.equal(h.rows[0].buttons.down.disabled, true);
        assert.equal(h.rows[1].buttons.up.disabled, true);
        h.action(1, 'up');
        assert.deepEqual(h.names(), ['Kode Etik', 'Perdata']);
    } finally { h.stop(); }
});

test('adding and removing rows updates totals and prevents deleting the final material', () => {
    const h = harness();
    try {
        h.add();
        assert.equal(h.rows.length, 3);
        assert.equal(h.summary.textContent, '3 materi · 6 sesi');
        h.action(1, 'remove');
        h.action(1, 'remove');
        assert.deepEqual(h.names(), ['Kode Etik']);
        assert.equal(h.rows[0].buttons.remove.disabled, true);
        assert.equal(h.summary.textContent, '1 materi · 2 sesi');
        h.action(0, 'remove');
        assert.equal(h.rows.length, 1);
        for (let index = 1; index < 105; index++) h.add();
        assert.equal(h.rows.length, 100);
        assert.equal(h.addButton.disabled, true);
    } finally { h.stop(); }
});

function harness() {
    const previousDocument = globalThis.document;
    const rows = [];
    const handlers = {};
    const summary = {};
    const addButton = { addEventListener: (_, fn) => { handlers.add = fn; } };
    const list = {
        get children() { return rows; },
        get lastElementChild() { return rows.at(-1); },
        querySelectorAll: () => rows,
        addEventListener: (name, fn) => { handlers[name] = fn; },
        append: (row) => rows.push(row),
    };
    function move(target, other, after) {
        rows.splice(rows.indexOf(other), 1);
        rows.splice(rows.indexOf(target) + (after ? 1 : 0), 0, other);
    }
    function row(name, sessions) {
        const fields = Object.fromEntries(['urutan', 'kelompok', 'nama_materi', 'jumlah_sesi'].map((key) => [key, {
            dataset: { field: key }, value: key === 'nama_materi' ? name : key === 'jumlah_sesi' ? sessions : '', focus() { this.focused = true; },
        }]));
        const labels = [{ dataset: { label: 'nama_materi' } }];
        const number = {};
        const item = {
            fields, labels, buttons: {},
            get previousElementSibling() { return rows[rows.indexOf(item) - 1]; },
            get nextElementSibling() { return rows[rows.indexOf(item) + 1]; },
            before: (other) => move(item, other, false),
            after: (other) => move(item, other, true),
            remove: () => rows.splice(rows.indexOf(item), 1),
            querySelectorAll: (selector) => selector === '[data-field]' ? Object.values(fields) : labels,
            querySelector(selector) {
                if (selector === '[data-materi-number]') return number;
                const field = selector.match(/data-field="([^"]+)"/);
                return field ? fields[field[1]] : item.buttons[selector.match(/data-materi-action="([^"]+)"/)[1]];
            },
        };
        for (const action of ['up', 'down', 'remove']) item.buttons[action] = {
            dataset: { materiAction: action }, closest: () => item,
        };
        return item;
    }
    rows.push(row('Kode Etik', 2), row('Perdata', 3));
    const template = { content: { cloneNode: () => row('', 1) } };
    const elements = { '[data-materi-list]': list, '[data-materi-add]': addButton, '[data-materi-template]': template, '[data-materi-summary]': summary, '[data-materi-status]': {} };
    globalThis.document = { querySelector: () => ({ querySelector: (selector) => elements[selector] }) };
    initKurikulumForm();
    return {
        rows, summary, addButton, add: () => handlers.add(),
        input: () => handlers.input(),
        action: (index, action) => handlers.click({ target: { closest: () => rows[index].buttons[action] } }),
        names: () => rows.map((item) => item.fields.nama_materi.value),
        stop: () => { globalThis.document = previousDocument; },
    };
}
