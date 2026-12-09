<?php

namespace Tests\Unit;

use App\Services\ForwardChainingEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Aturan default Versi 2: lapis pemeriksaan (R1–R3), lapis komponen (R4–R15) yang menambah fakta antara,
 * dan lapis kesimpulan (R16–R17). KKM: kode etik 75, komponen lain 70 (default).
 */
class AturanBerlapisTest extends TestCase
{
    private ForwardChainingEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new ForwardChainingEngine;
    }

    /** @return list<array<string, mixed>> */
    private function aturan(): array
    {
        $default = ForwardChainingEngine::aturanDefault();

        return array_map(fn (array $rule, int $index): array => [...$rule, 'id' => $index + 1, 'aktif' => true], $default, array_keys($default));
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function fakta(array $ubah = []): array
    {
        return [
            'persen_kehadiran' => 90, 'nilai_kode_etik' => 80, 'nilai_hukum_acara' => 80, 'nilai_tugas_praktik' => 80,
            'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 80,
            'kkm_kode_etik' => 75, 'kkm_hukum_acara' => 70, 'kkm_tugas_praktik' => 70, 'kkm_keaktifan' => 70, 'kkm_simulasi_upa' => 70,
            ...$ubah,
        ];
    }

    public function test_daftar_aturan_berlapis_berurutan_dan_mudah_dibaca(): void
    {
        $aturan = ForwardChainingEngine::aturanDefault();

        $this->assertSame(array_map(fn (int $i): string => 'R'.$i, range(1, 17)), array_column($aturan, 'kode'));
        $this->assertSame(range(1, 17), array_column($aturan, 'prioritas'));
        $this->assertSame([], ForwardChainingEngine::periksaAturan($this->aturan()));
        $uraian = array_map(fn (array $rule): string => ForwardChainingEngine::uraikanKondisi($rule['kondisi']), $aturan);
        $this->assertSame('Aturan angkatan belum lengkap atau bermasalah', $uraian[0]);
        $this->assertSame('Nilai bukan angka atau di luar rentang 0–100', $uraian[1]);
        $this->assertSame('Nilai Hukum Acara < KKM Hukum Acara', $uraian[8]);
        $this->assertStringStartsWith('Kehadiran mencapai batas minimal DAN Kode Etik mencapai KKM DAN', $uraian[15]);
        $this->assertStringStartsWith('Kehadiran di bawah batas minimal ATAU Kode Etik di bawah KKM ATAU', $uraian[16]);
        $this->assertSame(['pengantar' => null, 'syarat' => ['Nilai Hukum Acara < KKM Hukum Acara']], ForwardChainingEngine::strukturKondisi($aturan[8]['kondisi']));
        $komponen = ['Kehadiran', 'Kode Etik', 'Hukum Acara', 'Tugas Praktik', 'Keaktifan', 'Simulasi UPA'];
        $this->assertSame([
            'pengantar' => 'Semua syarat berikut terpenuhi:',
            'syarat' => array_map(fn (string $nama): string => $nama.' mencapai '.($nama === 'Kehadiran' ? 'batas minimal' : 'KKM'), $komponen),
        ], ForwardChainingEngine::strukturKondisi($aturan[15]['kondisi']));
        $this->assertSame([
            'pengantar' => 'Salah satu kondisi berikut terjadi:',
            'syarat' => array_map(fn (string $nama): string => $nama.' di bawah '.($nama === 'Kehadiran' ? 'batas minimal' : 'KKM'), $komponen),
        ], ForwardChainingEngine::strukturKondisi($aturan[16]['kondisi']));
        $this->assertSame('Hukum Acara di bawah KKM', ForwardChainingEngine::uraikanHasil($aturan[8]['hasil_fakta'], $aturan[8]['hasil_nilai']));
        foreach ($uraian as $teks) {
            $this->assertStringNotContainsString(' benar', $teks);
            $this->assertStringNotContainsString(' salah', $teks);
        }
    }

    public function test_semua_komponen_memenuhi_menghasilkan_lulus_melalui_tujuh_siklus(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(), $this->aturan());

        $this->assertSame('Lulus', $hasil['status']);
        $this->assertSame(['R4', 'R6', 'R8', 'R10', 'R12', 'R14', 'R16'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame(range(1, 7), array_column($hasil['jejak'], 'siklus'));
        $this->assertSame(['R4', 'R6', 'R8', 'R10', 'R12', 'R14'], $hasil['jejak'][0]['aturan_terpenuhi'], 'Siklus 1: semua aturan komponen terpenuhi, R4 dipilih.');
        $this->assertSame(['R16'], $hasil['jejak'][6]['aturan_terpenuhi'], 'Kesimpulan baru terpenuhi setelah semua fakta antara ada.');
        $this->assertSame(['kode_etik_memenuhi' => true], $hasil['jejak'][1]['fakta_baru']);
        $this->assertSame('Kehadiran dan seluruh komponen penilaian mencapai batas.', $hasil['keterangan']);
    }

    public function test_satu_materi_gagal_menghasilkan_belum_lulus_dengan_nama_materi(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(['nilai_hukum_acara' => 65]), $this->aturan());

        $this->assertSame('Belum Lulus', $hasil['status']);
        $this->assertSame(['R4', 'R6', 'R9', 'R10', 'R12', 'R14', 'R17'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertFalse($hasil['fakta_akhir']['hukum_acara_memenuhi']);
        $this->assertSame('Belum memenuhi syarat kelulusan: Hukum Acara 65 di bawah KKM 70.', $hasil['keterangan']);
        $this->assertSame('Hukum Acara di bawah KKM. Nilai 65; KKM 70.', $hasil['jejak'][2]['keterangan']);
    }

    public function test_beberapa_materi_gagal_disebutkan_semuanya(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(['persen_kehadiran' => 75.5, 'nilai_kode_etik' => 74.99, 'nilai_keaktifan' => 40]), $this->aturan());

        $this->assertSame('Belum Lulus', $hasil['status']);
        $this->assertCount(7, $hasil['jejak']);
        $this->assertSame('Belum memenuhi syarat kelulusan: Kehadiran 75,5% di bawah batas 80%; Kode Etik 74,99 di bawah KKM 75; Keaktifan 40 di bawah KKM 70.', $hasil['keterangan']);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function nilaiBatas(): array
    {
        return [
            'semua tepat pada batas' => [['persen_kehadiran' => 80, 'nilai_kode_etik' => 75, 'nilai_hukum_acara' => 70, 'nilai_tugas_praktik' => 70, 'nilai_keaktifan' => 70, 'nilai_simulasi_upa' => 70], 'Lulus'],
            'kehadiran 79,99' => [['persen_kehadiran' => 79.99], 'Belum Lulus'],
            'simulasi UPA 69,99' => [['nilai_simulasi_upa' => 69.99], 'Belum Lulus'],
            'nilai 0 tetap dinilai' => [['nilai_tugas_praktik' => 0], 'Belum Lulus'],
        ];
    }

    /** @param array<string, mixed> $ubah */
    #[DataProvider('nilaiBatas')]
    public function test_nilai_batas_tepat_sama_dengan_kkm_memenuhi(array $ubah, string $status): void
    {
        $this->assertSame($status, $this->engine->evaluate($this->fakta($ubah), $this->aturan())['status']);
    }

    public function test_kkm_default_70_dipakai_seperti_kkm_kurikulum(): void
    {
        $lulus = $this->engine->evaluate($this->fakta(['nilai_keaktifan' => 70]), $this->aturan());
        $gagal = $this->engine->evaluate($this->fakta(['nilai_keaktifan' => 69]), $this->aturan());

        $this->assertSame('Lulus', $lulus['status']);
        $this->assertSame('Belum memenuhi syarat kelulusan: Keaktifan 69 di bawah KKM 70.', $gagal['keterangan']);
    }

    public function test_data_satu_materi_kosong_menang_atas_aturan_komponen(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(['nilai_tugas_praktik' => null]), $this->aturan());

        $this->assertSame('Data Belum Lengkap', $hasil['status']);
        $this->assertSame(['R3'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame(['R3', 'R4', 'R6', 'R8', 'R12', 'R14'], $hasil['jejak'][0]['aturan_terpenuhi'], 'Konflik: R3 berprioritas lebih tinggi.');
        $this->assertSame('Data belum lengkap: Nilai Tugas Praktik belum diisi.', $hasil['keterangan']);
    }

    public function test_konflik_prioritas_masukan_tidak_valid_mengalahkan_data_kosong(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(['persen_kehadiran' => 120, 'nilai_keaktifan' => null]), $this->aturan());

        $this->assertSame('Masukan Ditolak', $hasil['status']);
        $this->assertSame(['R2', 'R3'], array_slice($hasil['jejak'][0]['aturan_terpenuhi'], 0, 2));
        $this->assertSame('R2', $hasil['jejak'][0]['kode_aturan']);
    }

    public function test_aturan_bermasalah_tetap_menunda_dengan_r1(): void
    {
        $aturan = $this->aturan();
        $aturan[16]['prioritas'] = 16; // R17 sama dengan R16.

        $hasil = $this->engine->evaluate($this->fakta(), $aturan);

        $this->assertSame('Evaluasi Ditunda', $hasil['status']);
        $this->assertSame(['R1'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame(['Prioritas ganda 16 pada aturan R16, R17.'], $hasil['masalah_aturan']);
    }

    public function test_fakta_antara_yang_belum_diturunkan_tidak_dianggap_belum_memenuhi(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(['kkm_hukum_acara' => null]), $this->aturan());

        $this->assertSame('Evaluasi Ditunda', $hasil['status'], 'Tanpa KKM, R8/R9 tidak terpenuhi sehingga R16/R17 tidak dapat menyimpulkan.');
        $this->assertArrayNotHasKey('hukum_acara_memenuhi', $hasil['fakta_akhir']);
        $this->assertNotContains('R17', array_column($hasil['jejak'], 'kode_aturan'));
    }

    public function test_alasan_belum_lulus_menyebut_batas_kehadiran_dari_aturan_versi(): void
    {
        $aturan = array_map(function (array $rule): array {
            if (in_array($rule['kode'], ['R4', 'R5'], true)) {
                $rule['kondisi']['syarat'][0]['nilai'] = 75;
            }

            return $rule;
        }, $this->aturan());

        $hasil = $this->engine->evaluate($this->fakta(['persen_kehadiran' => 72.5]), $aturan);
        $this->assertSame(ForwardChainingEngine::STATUS_BELUM_LULUS, $hasil['status']);
        $this->assertStringContainsString('Kehadiran 72,5% di bawah batas 75%', $hasil['keterangan']);

        $lulus = $this->engine->evaluate($this->fakta(['persen_kehadiran' => 77]), $aturan);
        $this->assertSame(ForwardChainingEngine::STATUS_LULUS, $lulus['status']);

        $bawaan = $this->engine->evaluate($this->fakta(['persen_kehadiran' => 72.5]), $this->aturan());
        $this->assertStringContainsString('Kehadiran 72,5% di bawah batas 80%', $bawaan['keterangan']);
    }

    /**
     * Kasus uji U01–U14 pada laporan (Tabel 3.5): data yang diubah dari data dasar, jejak aturan, dan status.
     *
     * @return array<string, array{array<string, mixed>, list<string>, string, bool}>
     */
    public static function kasusUjiLaporan(): array
    {
        $r = fn (string $kode): array => explode(',', $kode);

        return [
            'U01' => [[], $r('R4,R6,R8,R10,R12,R14,R16'), 'Lulus', false],
            'U02' => [['nilai_hukum_acara' => 65], $r('R4,R6,R9,R10,R12,R14,R17'), 'Belum Lulus', false],
            'U03' => [['persen_kehadiran' => 75.5, 'nilai_kode_etik' => 74.99, 'nilai_keaktifan' => 40], $r('R5,R7,R8,R10,R13,R14,R17'), 'Belum Lulus', false],
            'U04' => [['persen_kehadiran' => 80, 'nilai_kode_etik' => 75, 'nilai_hukum_acara' => 70, 'nilai_tugas_praktik' => 70, 'nilai_keaktifan' => 70, 'nilai_simulasi_upa' => 70], $r('R4,R6,R8,R10,R12,R14,R16'), 'Lulus', false],
            'U05' => [['persen_kehadiran' => 79.99], $r('R5,R6,R8,R10,R12,R14,R17'), 'Belum Lulus', false],
            'U06' => [['nilai_simulasi_upa' => 69.99], $r('R4,R6,R8,R10,R12,R15,R17'), 'Belum Lulus', false],
            'U07' => [['nilai_tugas_praktik' => 0], $r('R4,R6,R8,R11,R12,R14,R17'), 'Belum Lulus', false],
            'U08' => [['nilai_keaktifan' => 70], $r('R4,R6,R8,R10,R12,R14,R16'), 'Lulus', false],
            'U09' => [['nilai_keaktifan' => 69], $r('R4,R6,R8,R10,R13,R14,R17'), 'Belum Lulus', false],
            'U10' => [['nilai_tugas_praktik' => null], ['R3'], 'Data Belum Lengkap', false],
            'U11' => [['persen_kehadiran' => 120, 'nilai_keaktifan' => null], ['R2'], 'Masukan Ditolak', false],
            'U12' => [['prioritas_r17' => 16], ['R1'], 'Evaluasi Ditunda', false],
            'U13' => [[], ['R1'], 'Evaluasi Ditunda', true],
            'U14' => [['kkm_hukum_acara' => null], $r('R4,R6,R10,R12,R14'), 'Evaluasi Ditunda', false],
        ];
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @param  list<string>  $jejak
     */
    #[DataProvider('kasusUjiLaporan')]
    public function test_kasus_uji_laporan_menghasilkan_jejak_dan_status_yang_diharapkan(array $ubah, array $jejak, string $status, bool $tanpaAturan): void
    {
        $aturan = $this->aturan();
        if (isset($ubah['prioritas_r17'])) {
            $aturan[16]['prioritas'] = $ubah['prioritas_r17'];
            unset($ubah['prioritas_r17']);
        }

        $hasil = $this->engine->evaluate($this->fakta($ubah), $tanpaAturan ? null : $aturan);

        $this->assertSame($jejak, array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame($status, $hasil['status']);
    }
}
