<?php

namespace Tests\Unit;

use App\Services\ForwardChainingEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Kasus uji aturan Versi 1 (kehadiran dan kode etik, R1–R6; Tabel 3.5 laporan), KKM kode etik 75.
 * Aturan berlapis Versi 2 diuji di AturanBerlapisTest.
 */
class ForwardChainingEngineTest extends TestCase
{
    private ForwardChainingEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new ForwardChainingEngine;
    }

    /** @return list<array<string, mixed>> */
    private function aturanVersi1(): array
    {
        $default = ForwardChainingEngine::aturanVersi1();

        return array_map(fn (array $rule, int $index): array => [...$rule, 'id' => $index + 1, 'aktif' => true], $default, array_keys($default));
    }

    /** @return array<string, mixed> */
    private function fakta(mixed $kehadiran, mixed $kodeEtik): array
    {
        return ['persen_kehadiran' => $kehadiran, 'nilai_kode_etik' => $kodeEtik, 'kkm_kode_etik' => 75];
    }

    /** @return array<string, array{mixed, mixed, string, list<string>, string}> */
    public static function kasusUjiVersi1(): array
    {
        return [
            'U01 kedua nilai di atas batas' => [81, 76, 'Lulus', ['R6'], 'Kehadiran dan nilai kode etik mencapai batas.'],
            'U02 kedua nilai tepat pada batas' => [80, 75, 'Lulus', ['R6'], 'Kehadiran dan nilai kode etik mencapai batas.'],
            'U03 kehadiran di bawah 80%' => [79, 74, 'Belum Lulus', ['R4'], 'Kehadiran di bawah batas 80%.'],
            'U04 kode etik di bawah KKM' => [80, 74, 'Belum Lulus', ['R5'], 'Nilai kode etik di bawah KKM.'],
            'U05 konflik R2 dan R4, R2 dipilih' => [70, null, 'Data Belum Lengkap', ['R2'], 'Data belum lengkap: Nilai Kode Etik belum diisi.'],
            'U06 kehadiran 0% diproses' => [0, 75, 'Belum Lulus', ['R4'], 'Kehadiran di bawah batas 80%.'],
            'U07 kehadiran melebihi 100%' => [101, 75, 'Masukan Ditolak', ['R3'], 'Masukan ditolak karena bukan angka atau di luar rentang 0–100. Kehadiran (%) = 101.'],
        ];
    }

    #[DataProvider('kasusUjiVersi1')]
    public function test_kasus_uji_versi_1_menghasilkan_status_dan_jejak_sesuai_tabel_3_5(mixed $kehadiran, mixed $kodeEtik, string $status, array $jejak, string $keterangan): void
    {
        $hasil = $this->engine->evaluate($this->fakta($kehadiran, $kodeEtik), $this->aturanVersi1());

        $this->assertSame($status, $hasil['status']);
        $this->assertSame($jejak, array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame($keterangan, $hasil['keterangan']);
        $this->assertSame(['status' => $status], $hasil['jejak'][0]['fakta_baru']);
        $this->assertSame(1, $hasil['jejak'][0]['siklus']);
    }

    public function test_u05_mencatat_konflik_r2_dan_r4_lalu_menjalankan_prioritas_tertinggi(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(70, null), $this->aturanVersi1());

        $this->assertSame(['R2', 'R4'], $hasil['jejak'][0]['aturan_terpenuhi']);
        $this->assertSame('R2', $hasil['jejak'][0]['kode_aturan']);
        $this->assertCount(1, $hasil['jejak']);
    }

    public function test_u07_r3_mengalahkan_r6_yang_juga_terpenuhi(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(101, 75), $this->aturanVersi1());

        $this->assertSame(['R3', 'R6'], $hasil['jejak'][0]['aturan_terpenuhi']);
    }

    public function test_u08_aturan_angkatan_belum_tersedia_menunda_evaluasi_dengan_r1(): void
    {
        $hasil = $this->engine->evaluate($this->fakta(80, 75), null);

        $this->assertSame('Evaluasi Ditunda', $hasil['status']);
        $this->assertSame(['R1'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertNull($hasil['jejak'][0]['aturan_id']);
        $this->assertSame(['Aturan angkatan belum tersedia.'], $hasil['masalah_aturan']);
        $this->assertStringContainsString('Aturan angkatan belum tersedia.', $hasil['keterangan']);
    }

    public function test_u09_dua_aturan_aktif_berprioritas_sama_menunda_evaluasi_dengan_r1(): void
    {
        $aturan = $this->aturanVersi1();
        $aturan[4]['prioritas'] = 4; // R5 diberi prioritas yang sama dengan R4.

        $hasil = $this->engine->evaluate($this->fakta(80, 75), $aturan);

        $this->assertSame('Evaluasi Ditunda', $hasil['status']);
        $this->assertSame(['R1'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame(1, $hasil['jejak'][0]['aturan_id'], 'R1 milik versi angkatan yang dijalankan.');
        $this->assertSame(['Prioritas ganda 4 pada aturan R4, R5.'], $hasil['masalah_aturan']);
    }

    public function test_seluruh_aturan_nonaktif_dianggap_tidak_tersedia(): void
    {
        $aturan = array_map(fn (array $rule): array => [...$rule, 'aktif' => false], $this->aturanVersi1());

        $hasil = $this->engine->evaluate($this->fakta(90, 90), $aturan);

        $this->assertSame('Evaluasi Ditunda', $hasil['status']);
        $this->assertSame(['Tidak ada aturan aktif pada versi angkatan.'], $hasil['masalah_aturan']);
    }

    public function test_aturan_nonaktif_tidak_dicocokkan(): void
    {
        $aturan = $this->aturanVersi1();
        $aturan[3]['aktif'] = false; // R4 nonaktif.

        $hasil = $this->engine->evaluate($this->fakta(70, 90), $aturan);

        $this->assertSame('Evaluasi Ditunda', $hasil['status'], 'Tanpa R4 tidak ada aturan yang terpenuhi untuk kehadiran 70%.');
        $this->assertSame([], $hasil['jejak']);
    }

    public function test_nilai_bukan_angka_ditolak_r3_dan_nilai_nol_tidak_dianggap_kosong(): void
    {
        $ditolak = $this->engine->evaluate($this->fakta('delapan puluh', 75), $this->aturanVersi1());
        $nol = $this->engine->evaluate($this->fakta(85, 0), $this->aturanVersi1());

        $this->assertSame('Masukan Ditolak', $ditolak['status']);
        $this->assertSame(['R3'], array_column($ditolak['jejak'], 'kode_aturan'));
        $this->assertSame('Belum Lulus', $nol['status']);
        $this->assertSame(['R5'], array_column($nol['jejak'], 'kode_aturan'));
    }

    public function test_kkm_kurikulum_kosong_tidak_menghasilkan_kesimpulan(): void
    {
        $hasil = $this->engine->evaluate(['persen_kehadiran' => 90, 'nilai_kode_etik' => 90, 'kkm_kode_etik' => null], $this->aturanVersi1());

        $this->assertSame('Evaluasi Ditunda', $hasil['status']);
        $this->assertStringContainsString('Periksa KKM kurikulum', $hasil['keterangan']);
    }

    public function test_fakta_baru_dari_satu_siklus_dipakai_aturan_pada_siklus_berikutnya(): void
    {
        $aturan = [
            ['id' => 1, 'kode' => 'R1', 'prioritas' => 1, 'aktif' => true, 'kondisi' => ['logika' => 'semua', 'syarat' => [['fakta' => 'aturan_bermasalah', 'operator' => 'benar']]], 'hasil_fakta' => 'status', 'hasil_nilai' => 'Evaluasi Ditunda', 'keterangan' => 'Ditunda.'],
            ['id' => 2, 'kode' => 'A1', 'prioritas' => 2, 'aktif' => true, 'kondisi' => ['logika' => 'semua', 'syarat' => [['fakta' => 'persen_kehadiran', 'operator' => '>=', 'nilai' => 80]]], 'hasil_fakta' => 'kehadiran_memenuhi', 'hasil_nilai' => 'benar', 'keterangan' => 'Kehadiran memenuhi.'],
            ['id' => 3, 'kode' => 'A2', 'prioritas' => 3, 'aktif' => true, 'kondisi' => ['logika' => 'semua', 'syarat' => [['fakta' => 'kehadiran_memenuhi', 'operator' => 'benar'], ['fakta' => 'nilai_kode_etik', 'operator' => '>=', 'fakta_pembanding' => 'kkm_kode_etik']]], 'hasil_fakta' => 'status', 'hasil_nilai' => 'Lulus', 'keterangan' => 'Lulus.'],
        ];

        $hasil = $this->engine->evaluate($this->fakta(85, 78), $aturan);

        $this->assertSame('Lulus', $hasil['status']);
        $this->assertSame(['A1', 'A2'], array_column($hasil['jejak'], 'kode_aturan'));
        $this->assertSame([1, 2], array_column($hasil['jejak'], 'siklus'));
        $this->assertSame(['A1'], $hasil['jejak'][0]['aturan_terpenuhi']);
        $this->assertTrue($hasil['fakta_akhir']['kehadiran_memenuhi']);
    }

    public function test_uraian_kondisi_dapat_dibaca_staf(): void
    {
        $aturan = ForwardChainingEngine::aturanVersi1();

        $this->assertSame('Kehadiran (%) belum diisi ATAU Nilai Kode Etik belum diisi', ForwardChainingEngine::uraikanKondisi($aturan[2]['kondisi']));
        $this->assertSame('Kehadiran (%) ≥ 80 DAN Nilai Kode Etik < KKM Kode Etik', ForwardChainingEngine::uraikanKondisi($aturan[4]['kondisi']));
        $this->assertSame(['R1', 'R3', 'R2', 'R4', 'R5', 'R6'], array_column($aturan, 'kode'));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($aturan, 'prioritas'));
    }
}
