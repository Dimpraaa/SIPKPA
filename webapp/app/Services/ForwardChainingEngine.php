<?php

namespace App\Services;

/**
 * Mesin inferensi Forward Chaining (Bab III 3.5) tanpa akses basis data dan tanpa data latih.
 *
 * Langkah: (1) memeriksa aturan aktif angkatan (ketersediaan, kondisi/hasil, prioritas berbeda);
 * (2) memuat fakta awal dan memeriksa rentang data; (3) setiap siklus mencocokkan semua fakta dengan
 * semua aturan, memilih aturan terpenuhi dengan prioritas tertinggi (angka terkecil), menjalankannya,
 * lalu menambahkan hasilnya sebagai fakta baru; (4) berhenti saat fakta "status" (kesimpulan) diperoleh.
 *
 * Bentuk aturan: kondisi = {logika: semua|salah_satu, syarat: [{fakta, operator, nilai?|fakta_pembanding?}]},
 * hasil = {hasil_fakta, hasil_nilai}. Aturan yang sudah dijalankan tidak dijalankan lagi (refraksi).
 */
class ForwardChainingEngine
{
    public const STATUS_LULUS = 'Lulus';

    public const STATUS_BELUM_LULUS = 'Belum Lulus';

    public const STATUS_DATA_BELUM_LENGKAP = 'Data Belum Lengkap';

    public const STATUS_DITUNDA = 'Evaluasi Ditunda';

    public const STATUS_DITOLAK = 'Masukan Ditolak';

    public const STATUS = [self::STATUS_LULUS, self::STATUS_BELUM_LULUS, self::STATUS_DATA_BELUM_LENGKAP, self::STATUS_DITUNDA, self::STATUS_DITOLAK];

    /** Fakta angka pada basis fakta: kehadiran, nilai setiap komponen, dan KKM dari kurikulum angkatan. */
    public const FAKTA_ANGKA = [
        'persen_kehadiran' => 'Kehadiran (%)',
        'nilai_kode_etik' => 'Nilai Kode Etik',
        'nilai_hukum_acara' => 'Nilai Hukum Acara',
        'nilai_tugas_praktik' => 'Nilai Tugas Praktik',
        'nilai_keaktifan' => 'Nilai Keaktifan',
        'nilai_simulasi_upa' => 'Nilai Simulasi UPA',
        'kkm_kode_etik' => 'KKM Kode Etik',
        'kkm_hukum_acara' => 'KKM Hukum Acara',
        'kkm_tugas_praktik' => 'KKM Tugas Praktik',
        'kkm_keaktifan' => 'KKM Keaktifan',
        'kkm_simulasi_upa' => 'KKM Simulasi UPA',
    ];

    /** Fakta hasil pemeriksaan sistem pada langkah 1 dan 2. */
    public const FAKTA_SISTEM = [
        'aturan_bermasalah' => 'Aturan angkatan bermasalah',
        'masukan_tidak_valid' => 'Masukan bukan angka/di luar 0–100',
    ];

    public const OPERATOR = [
        'kosong' => 'kosong', 'terisi' => 'terisi', '<' => '<', '<=' => '≤', '>' => '>', '>=' => '≥',
        '=' => '=', '!=' => '≠', 'benar' => 'benar', 'salah' => 'salah',
    ];

    public const OPERATOR_TANPA_PEMBANDING = ['kosong', 'terisi', 'benar', 'salah'];

    /** R1 bawaan dipakai bila angkatan belum mempunyai aturan R1 aktif (mis. aturan belum tersedia sama sekali). */
    public const ATURAN_R1_BAWAAN = [
        'id' => null, 'kode' => 'R1', 'prioritas' => 1, 'aktif' => true,
        'kondisi' => ['logika' => 'semua', 'syarat' => [['fakta' => 'aturan_bermasalah', 'operator' => 'benar']]],
        'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_DITUNDA,
        'keterangan' => 'Evaluasi ditunda. Aturan angkatan perlu dilengkapi atau diperbaiki staf.',
    ];

    /**
     * Aturan default skenario simulasi S01 (Tabel 3.3). Urutan prioritas R1, R3, R2, R4, R5, R6.
     *
     * @return list<array{kode: string, prioritas: int, kondisi: array<string, mixed>, hasil_fakta: string, hasil_nilai: string, keterangan: string, sumber: string}>
     */
    public static function aturanDefault(): array
    {
        $sumber = 'Tabel 3.3 (S01), asumsi perlu dikonfirmasi Propindo.';
        $syarat = fn (string $fakta, string $operator, int|float|null $nilai = null, ?string $pembanding = null): array => array_filter(
            ['fakta' => $fakta, 'operator' => $operator, 'nilai' => $nilai, 'fakta_pembanding' => $pembanding], fn (mixed $value): bool => $value !== null,
        );

        return [
            ['kode' => 'R1', 'prioritas' => 1, 'kondisi' => ['logika' => 'semua', 'syarat' => [$syarat('aturan_bermasalah', 'benar')]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_DITUNDA, 'keterangan' => 'Evaluasi ditunda. Aturan angkatan perlu dilengkapi atau diperbaiki staf.', 'sumber' => $sumber],
            ['kode' => 'R3', 'prioritas' => 2, 'kondisi' => ['logika' => 'semua', 'syarat' => [$syarat('masukan_tidak_valid', 'benar')]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_DITOLAK, 'keterangan' => 'Masukan ditolak karena bukan angka atau di luar rentang 0–100.', 'sumber' => $sumber],
            ['kode' => 'R2', 'prioritas' => 3, 'kondisi' => ['logika' => 'salah_satu', 'syarat' => [$syarat('persen_kehadiran', 'kosong'), $syarat('nilai_kode_etik', 'kosong')]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_DATA_BELUM_LENGKAP, 'keterangan' => 'Data belum lengkap.', 'sumber' => $sumber],
            ['kode' => 'R4', 'prioritas' => 4, 'kondisi' => ['logika' => 'semua', 'syarat' => [$syarat('persen_kehadiran', '<', 80)]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_BELUM_LULUS, 'keterangan' => 'Kehadiran di bawah batas 80%.', 'sumber' => $sumber],
            ['kode' => 'R5', 'prioritas' => 5, 'kondisi' => ['logika' => 'semua', 'syarat' => [$syarat('persen_kehadiran', '>=', 80), $syarat('nilai_kode_etik', '<', null, 'kkm_kode_etik')]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_BELUM_LULUS, 'keterangan' => 'Nilai kode etik di bawah KKM.', 'sumber' => $sumber],
            ['kode' => 'R6', 'prioritas' => 6, 'kondisi' => ['logika' => 'semua', 'syarat' => [$syarat('persen_kehadiran', '>=', 80), $syarat('nilai_kode_etik', '>=', null, 'kkm_kode_etik')]],
                'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_LULUS, 'keterangan' => 'Kehadiran dan nilai kode etik mencapai batas.', 'sumber' => $sumber],
        ];
    }

    /**
     * @param  array<string, mixed>  $faktaAwal  Fakta angka (null = kosong).
     * @param  list<array<string, mixed>>|null  $aturan  Seluruh aturan versi aktif angkatan; null bila belum tersedia.
     * @return array{status: string, keterangan: string, fakta_awal: array<string, mixed>, fakta_akhir: array<string, mixed>, masalah_aturan: list<string>, masukan_tidak_valid: list<string>, jejak: list<array<string, mixed>>}
     */
    public function evaluate(array $faktaAwal, ?array $aturan): array
    {
        $masalah = self::periksaAturan($aturan);
        $tidakValid = [];
        foreach (self::FAKTA_ANGKA as $fakta => $label) {
            $nilai = $faktaAwal[$fakta] ?? null;
            if ($nilai === '') {
                $faktaAwal[$fakta] = $nilai = null;
            }
            if ($nilai !== null && (! is_numeric($nilai) || (float) $nilai < 0 || (float) $nilai > 100)) {
                $tidakValid[] = $label.' = '.(is_scalar($nilai) ? $nilai : gettype($nilai));
            }
        }
        $fakta = [...$faktaAwal, 'aturan_bermasalah' => $masalah !== [], 'masukan_tidak_valid' => $tidakValid !== []];
        $awal = $fakta;

        $aturanAktif = array_values(array_filter($aturan ?? [], fn (array $rule): bool => (bool) $rule['aktif']));
        if ($masalah !== []) {
            // Prioritas tidak dapat dipercaya: hanya R1 yang dicocokkan agar evaluasi ditunda.
            $r1 = array_values(array_filter($aturanAktif, fn (array $rule): bool => $rule['kode'] === 'R1'));
            $aturanAktif = [$r1[0] ?? self::ATURAN_R1_BAWAAN];
        }
        usort($aturanAktif, fn (array $a, array $b): int => [$a['prioritas'], $a['kode']] <=> [$b['prioritas'], $b['kode']]);

        $jejak = [];
        $dijalankan = [];
        $keterangan = null;
        for ($siklus = 1; $siklus <= count($aturanAktif); $siklus++) {
            $terpenuhi = array_values(array_filter($aturanAktif, fn (array $rule): bool => ! isset($dijalankan[$rule['kode']]) && $this->cocok($rule['kondisi'], $fakta)));
            if ($terpenuhi === []) {
                break;
            }
            $rule = $terpenuhi[0];
            $dijalankan[$rule['kode']] = true;
            $faktaBaru = [$rule['hasil_fakta'] => self::nilaiFakta($rule['hasil_nilai'])];
            $fakta = [...$fakta, ...$faktaBaru];
            $keteranganAturan = $this->keterangan($rule, $fakta, $masalah, $tidakValid);
            $jejak[] = [
                'aturan_id' => $rule['id'] ?? null, 'kode_aturan' => $rule['kode'], 'siklus' => $siklus, 'urutan' => count($jejak) + 1,
                'aturan_terpenuhi' => array_column($terpenuhi, 'kode'), 'fakta_baru' => $faktaBaru, 'keterangan' => $keteranganAturan,
            ];
            if (array_key_exists('status', $faktaBaru)) {
                $keterangan = $keteranganAturan;
                break;
            }
        }

        if (! isset($fakta['status']) || ! in_array($fakta['status'], self::STATUS, true)) {
            $fakta['status'] = self::STATUS_DITUNDA;
            $keterangan = 'Tidak ada aturan yang menghasilkan kesimpulan. Periksa KKM kurikulum dan aturan angkatan.';
        }

        return [
            'status' => $fakta['status'], 'keterangan' => $keterangan, 'fakta_awal' => $awal, 'fakta_akhir' => $fakta,
            'masalah_aturan' => $masalah, 'masukan_tidak_valid' => $tidakValid, 'jejak' => $jejak,
        ];
    }

    /**
     * Langkah 1: aturan tersedia dan aktif, setiap aturan aktif mempunyai kondisi serta hasil, dan prioritas berbeda.
     *
     * @param  list<array<string, mixed>>|null  $aturan
     * @return list<string>
     */
    public static function periksaAturan(?array $aturan): array
    {
        $aktif = array_values(array_filter($aturan ?? [], fn (array $rule): bool => (bool) $rule['aktif']));
        if ($aktif === []) {
            return [$aturan === null ? 'Aturan angkatan belum tersedia.' : 'Tidak ada aturan aktif pada versi angkatan.'];
        }
        $masalah = [];
        foreach ($aktif as $rule) {
            if (empty($rule['kondisi']['syarat']) || ($rule['hasil_nilai'] ?? '') === '' || ($rule['hasil_fakta'] ?? '') === '') {
                $masalah[] = 'Aturan '.$rule['kode'].' belum mempunyai kondisi atau hasil.';
            }
        }
        foreach (array_count_values(array_map(fn (array $rule): int => (int) $rule['prioritas'], $aktif)) as $prioritas => $jumlah) {
            if ($jumlah > 1) {
                $kode = array_column(array_filter($aktif, fn (array $rule): bool => (int) $rule['prioritas'] === $prioritas), 'kode');
                $masalah[] = 'Prioritas ganda '.$prioritas.' pada aturan '.implode(', ', $kode).'.';
            }
        }

        return $masalah;
    }

    /** @param array<string, mixed> $kondisi
     * @param  array<string, mixed>  $fakta
     */
    public function cocok(array $kondisi, array $fakta): bool
    {
        $syarat = $kondisi['syarat'] ?? [];
        if ($syarat === []) {
            return false;
        }
        $hasil = array_map(fn (array $item): bool => $this->syaratTerpenuhi($item, $fakta), $syarat);

        return ($kondisi['logika'] ?? 'semua') === 'salah_satu' ? in_array(true, $hasil, true) : ! in_array(false, $hasil, true);
    }

    /** @param array<string, mixed> $syarat
     * @param  array<string, mixed>  $fakta
     */
    private function syaratTerpenuhi(array $syarat, array $fakta): bool
    {
        $nilai = $fakta[$syarat['fakta']] ?? null;
        $operator = $syarat['operator'];
        if (in_array($operator, ['kosong', 'terisi'], true)) {
            return ($nilai === null) === ($operator === 'kosong');
        }
        if (in_array($operator, ['benar', 'salah'], true)) {
            return ($nilai === true) === ($operator === 'benar');
        }
        $pembanding = isset($syarat['fakta_pembanding']) ? ($fakta[$syarat['fakta_pembanding']] ?? null) : ($syarat['nilai'] ?? null);
        if ($nilai === null || $pembanding === null) {
            return false;
        }
        if (! is_numeric($nilai) || ! is_numeric($pembanding)) {
            return match ($operator) {
                '=' => (string) $nilai === (string) $pembanding,
                '!=' => (string) $nilai !== (string) $pembanding,
                default => false,
            };
        }
        $nilai = round((float) $nilai, 2);
        $pembanding = round((float) $pembanding, 2);

        return match ($operator) {
            '<' => $nilai < $pembanding, '<=' => $nilai <= $pembanding,
            '>' => $nilai > $pembanding, '>=' => $nilai >= $pembanding,
            '=' => $nilai === $pembanding, '!=' => $nilai !== $pembanding,
            default => false,
        };
    }

    /** Menambahkan rincian: isian yang kosong (R2), masalah aturan (R1), atau masukan tidak valid (R3).
     *
     * @param  array<string, mixed>  $rule
     * @param  array<string, mixed>  $fakta
     * @param  list<string>  $masalah
     * @param  list<string>  $tidakValid
     */
    private function keterangan(array $rule, array $fakta, array $masalah, array $tidakValid): string
    {
        $rincian = [];
        foreach ($rule['kondisi']['syarat'] ?? [] as $syarat) {
            $namaFakta = $syarat['fakta'];
            if ($syarat['operator'] === 'kosong' && ($fakta[$namaFakta] ?? null) === null) {
                $rincian[] = (self::FAKTA_ANGKA[$namaFakta] ?? $namaFakta).' kosong';
            }
            if ($namaFakta === 'aturan_bermasalah' && $fakta['aturan_bermasalah'] === true) {
                array_push($rincian, ...$masalah);
            }
            if ($namaFakta === 'masukan_tidak_valid' && $fakta['masukan_tidak_valid'] === true) {
                array_push($rincian, ...$tidakValid);
            }
        }

        return trim($rule['keterangan'].($rincian ? ' '.implode('; ', $rincian).'.' : ''));
    }

    private static function nilaiFakta(string $nilai): string|bool|float
    {
        return match (true) {
            $nilai === 'benar' => true,
            $nilai === 'salah' => false,
            is_numeric($nilai) => (float) $nilai,
            default => $nilai,
        };
    }

    /** Kalimat kondisi IF yang dapat dibaca staf. */
    public static function uraikanKondisi(array $kondisi): string
    {
        $bagian = array_map(function (array $syarat): string {
            $label = self::labelFakta($syarat['fakta']);
            $operator = self::OPERATOR[$syarat['operator']] ?? $syarat['operator'];
            if (in_array($syarat['operator'], self::OPERATOR_TANPA_PEMBANDING, true)) {
                return $label.' '.$operator;
            }
            $pembanding = isset($syarat['fakta_pembanding']) ? self::labelFakta($syarat['fakta_pembanding']) : (string) ($syarat['nilai'] ?? '—');

            return $label.' '.$operator.' '.$pembanding;
        }, $kondisi['syarat'] ?? []);

        return implode(($kondisi['logika'] ?? 'semua') === 'salah_satu' ? ' ATAU ' : ' DAN ', $bagian) ?: '—';
    }

    public static function labelFakta(string $fakta): string
    {
        return self::FAKTA_ANGKA[$fakta] ?? self::FAKTA_SISTEM[$fakta] ?? $fakta;
    }
}
