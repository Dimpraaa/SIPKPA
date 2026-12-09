import assert from 'node:assert/strict';
import { test } from 'node:test';
import { strukturKondisi } from '../resources/js/aturan-form.js';

const label = {
    fakta: {
        persen_kehadiran: ['Kehadiran (%)', 'Kehadiran (%)'],
        nilai_kode_etik: ['Nilai Kode Etik', 'Nilai Kode Etik'],
        kkm_kode_etik: ['KKM Kode Etik', 'KKM Kode Etik'],
        kode_etik_memenuhi: ['Kode Etik mencapai KKM', 'Kode Etik di bawah KKM'],
    },
    operator: { kosong: 'belum diisi', '<': '<', '>=': '≥', benar: 'ya', salah: 'tidak' },
    tanpaPembanding: ['kosong', 'terisi', 'benar', 'salah'],
};

test('one condition stays a single line without an introduction', () => {
    assert.deepEqual(strukturKondisi('semua', [{ fakta: 'persen_kehadiran', operator: '<', nilai: '80', pembanding: '' }, { fakta: '' }], label),
        { pengantar: null, syarat: ['Kehadiran (%) < 80'] });
});

test('several conditions get an introduction that matches the chosen logic', () => {
    const rows = [
        { fakta: 'kode_etik_memenuhi', operator: 'salah', nilai: '', pembanding: '' },
        { fakta: 'nilai_kode_etik', operator: '>=', nilai: '', pembanding: 'kkm_kode_etik' },
        { fakta: 'persen_kehadiran', operator: 'kosong', nilai: '', pembanding: '' },
    ];
    assert.deepEqual(strukturKondisi('salah_satu', rows, label), {
        pengantar: 'Salah satu kondisi berikut terjadi:',
        syarat: ['Kode Etik di bawah KKM', 'Nilai Kode Etik ≥ KKM Kode Etik', 'Kehadiran (%) belum diisi'],
    });
    assert.equal(strukturKondisi('semua', rows, label).pengantar, 'Semua syarat berikut terpenuhi:');
});
