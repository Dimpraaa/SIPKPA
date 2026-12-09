<?php

namespace App\Services;

/**
 * Mesin inferensi Forward Chaining tanpa akses basis data dan tanpa data latih.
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
        'aturan_bermasalah' => 'Aturan angkatan belum lengkap atau bermasalah',
        'masukan_tidak_valid' => 'Nilai bukan angka atau di luar rentang 0–100',
    ];

    /** Kalimat untuk fakta ya/tidak saat bernilai salah (kalimat saat benar memakai label fakta). */
    public const FAKTA_SISTEM_NEGATIF = [
        'aturan_bermasalah' => 'Aturan angkatan lengkap',
        'masukan_tidak_valid' => 'Semua nilai berupa angka 0–100',
    ];

    /**
     * Komponen penilaian yang dievaluasi per materi: [fakta nilai, fakta KKM atau null untuk kehadiran].
     * Setiap komponen menghasilkan fakta antara "<komponen>_memenuhi" (benar/salah).
     */
    public const KOMPONEN = [
        'kehadiran' => ['label' => 'Kehadiran', 'nilai' => 'persen_kehadiran', 'kkm' => null],
        'kode_etik' => ['label' => 'Kode Etik', 'nilai' => 'nilai_kode_etik', 'kkm' => 'kkm_kode_etik'],
        'hukum_acara' => ['label' => 'Hukum Acara', 'nilai' => 'nilai_hukum_acara', 'kkm' => 'kkm_hukum_acara'],
        'tugas_praktik' => ['label' => 'Tugas Praktik', 'nilai' => 'nilai_tugas_praktik', 'kkm' => 'kkm_tugas_praktik'],
        'keaktifan' => ['label' => 'Keaktifan', 'nilai' => 'nilai_keaktifan', 'kkm' => 'kkm_keaktifan'],
        'simulasi_upa' => ['label' => 'Simulasi UPA', 'nilai' => 'nilai_simulasi_upa', 'kkm' => 'kkm_simulasi_upa'],
    ];

    public const BATAS_KEHADIRAN = 80;

    public const OPERATOR = [
        'kosong' => 'belum diisi', 'terisi' => 'sudah diisi', '<' => '<', '<=' => '≤', '>' => '>', '>=' => '≥',
        '=' => '=', '!=' => '≠', 'benar' => 'ya', 'salah' => 'tidak',
    ];

    public const OPERATOR_TANPA_PEMBANDING = ['kosong', 'terisi', 'benar', 'salah'];

    /** R1 bawaan dipakai bila angkatan belum mempunyai aturan R1 aktif (mis. aturan belum tersedia sama sekali). */
    public const ATURAN_R1_BAWAAN = [
        'id' => null, 'kode' => 'R1', 'prioritas' => 1, 'aktif' => true,
        'kondisi' => ['logika' => 'semua', 'syarat' => [['fakta' => 'aturan_bermasalah', 'operator' => 'benar']]],
        'hasil_fakta' => 'status', 'hasil_nilai' => self::STATUS_DITUNDA,
        'keterangan' => 'Evaluasi ditunda. Aturan angkatan perlu dilengkapi atau diperbaiki staf.',
    ];

    /** @return array<string, string|int|float> */
    private static function syarat(string $fakta, string $operator, int|float|null $nilai = null, ?string $pembanding = null): array
    {
        return array_filter(['fakta' => $fakta, 'operator' => $operator, 'nilai' => $nilai, 'fakta_pembanding' => $pembanding], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Aturan default kelulusan PKPA (Versi 2): berlapis per komponen penilaian.
     *
     * Lapis 1 (R1–R3) memeriksa aturan, masukan, dan kelengkapan data; lapis 2 (R4–R15) menilai setiap
     * komponen terhadap batas kehadiran atau KKM kurikulum angkatan dan menambahkan fakta antara
     * "<komponen>_memenuhi"; lapis 3 (R16–R17) menarik kesimpulan dari fakta antara tersebut.
     *
     * @return list<array{kode: string, prioritas: int, kondisi: array<string, mixed>, hasil_fakta: string, hasil_nilai: string, keterangan: string, sumber: string}>
     */
    public static function aturanDefault(): array
    {
        $sumber = 'Ketentuan PKPA Advokat Propindo';
        $rule = fn (int $nomor, array $syarat, string $hasilFakta, string $hasilNilai, string $keterangan, string $logika = 'semua'): array => [
            'kode' => 'R'.$nomor, 'prioritas' => $nomor, 'kondisi' => ['logika' => $logika, 'syarat' => $syarat],
            'hasil_fakta' => $hasilFakta, 'hasil_nilai' => $hasilNilai, 'keterangan' => $keterangan, 'sumber' => $sumber,
        ];

        $aturan = [
            $rule(1, [self::syarat('aturan_bermasalah', 'benar')], 'status', self::STATUS_DITUNDA, 'Evaluasi ditunda. Aturan angkatan perlu dilengkapi atau diperbaiki staf.'),
            $rule(2, [self::syarat('masukan_tidak_valid', 'benar')], 'status', self::STATUS_DITOLAK, 'Masukan ditolak karena bukan angka atau di luar rentang 0–100.'),
            $rule(3, array_map(fn (array $komponen): array => self::syarat($komponen['nilai'], 'kosong'), array_values(self::KOMPONEN)),
                'status', self::STATUS_DATA_BELUM_LENGKAP, 'Data belum lengkap.', 'salah_satu'),
        ];
        $nomor = 4;
        foreach (self::KOMPONEN as $kode => $komponen) {
            $memenuhi = $komponen['kkm'] === null
                ? [self::syarat($komponen['nilai'], '>=', self::BATAS_KEHADIRAN), self::syarat($komponen['nilai'], '<', self::BATAS_KEHADIRAN)]
                : [self::syarat($komponen['nilai'], '>=', null, $komponen['kkm']), self::syarat($komponen['nilai'], '<', null, $komponen['kkm'])];
            $batas = $komponen['kkm'] === null ? 'batas '.self::BATAS_KEHADIRAN.'%' : 'KKM';
            $aturan[] = $rule($nomor++, [$memenuhi[0]], $kode.'_memenuhi', 'benar', $komponen['label'].' mencapai '.$batas.'.');
            $aturan[] = $rule($nomor++, [$memenuhi[1]], $kode.'_memenuhi', 'salah', $komponen['label'].' di bawah '.$batas.'.');
        }
        $aturan[] = $rule($nomor++, array_map(fn (string $kode): array => self::syarat($kode.'_memenuhi', 'benar'), array_keys(self::KOMPONEN)),
            'status', self::STATUS_LULUS, 'Kehadiran dan seluruh komponen penilaian mencapai batas.');
        $aturan[] = $rule($nomor, array_map(fn (string $kode): array => self::syarat($kode.'_memenuhi', 'salah'), array_keys(self::KOMPONEN)),
            'status', self::STATUS_BELUM_LULUS, 'Belum memenuhi syarat kelulusan.', 'salah_satu');

        return $aturan;
    }

    /**
     * Aturan Versi 1 (kehadiran dan kode etik saja), disimpan untuk riwayat dan pengujian. Urutan prioritas R1, R3, R2, R4, R5, R6.
     *
     * @return list<array{kode: string, prioritas: int, kondisi: array<string, mixed>, hasil_fakta: string, hasil_nilai: string, keterangan: string, sumber: string}>
     */
    public static function aturanVersi1(): array
    {
        $sumber = 'Ketentuan PKPA Advokat Propindo';
        $syarat = fn (string $fakta, string $operator, int|float|null $nilai = null, ?string $pembanding = null): array => self::syarat($fakta, $operator, $nilai, $pembanding);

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
        $batasKehadiran = self::BATAS_KEHADIRAN;
        for ($siklus = 1; $siklus <= count($aturanAktif); $siklus++) {
            $terpenuhi = array_values(array_filter($aturanAktif, fn (array $rule): bool => ! isset($dijalankan[$rule['kode']]) && $this->cocok($rule['kondisi'], $fakta)));
            if ($terpenuhi === []) {
                break;
            }
            $rule = $terpenuhi[0];
            $dijalankan[$rule['kode']] = true;
            $faktaBaru = [$rule['hasil_fakta'] => self::nilaiFakta($rule['hasil_nilai'])];
            $fakta = [...$fakta, ...$faktaBaru];
            $batasKehadiran = self::batasKehadiranAturan($rule) ?? $batasKehadiran;
            $keteranganAturan = $this->keterangan($rule, $fakta, $masalah, $tidakValid, $batasKehadiran);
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
            // Fakta yang belum diturunkan tidak dianggap salah.
            return $nilai === ($operator === 'benar');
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

    /** Menambahkan rincian: isian kosong, masalah aturan, masukan tidak valid, atau komponen yang belum memenuhi batas.
     *
     * @param  array<string, mixed>  $rule
     * @param  array<string, mixed>  $fakta
     * @param  list<string>  $masalah
     * @param  list<string>  $tidakValid
     * @param  int|float  $batasKehadiran  Batas dari aturan kehadiran yang dijalankan, untuk teks alasan.
     */
    private function keterangan(array $rule, array $fakta, array $masalah, array $tidakValid, int|float $batasKehadiran = self::BATAS_KEHADIRAN): string
    {
        $rincian = [];
        $rincianSyarat = false;
        foreach ($rule['kondisi']['syarat'] ?? [] as $syarat) {
            $namaFakta = $syarat['fakta'];
            $nilai = $fakta[$namaFakta] ?? null;
            if ($syarat['operator'] === 'kosong' && $nilai === null) {
                $rincian[] = self::labelFakta($namaFakta).' belum diisi';
                $rincianSyarat = true;
            }
            if ($namaFakta === 'aturan_bermasalah' && $nilai === true) {
                array_push($rincian, ...$masalah);
            }
            if ($namaFakta === 'masukan_tidak_valid' && $nilai === true) {
                array_push($rincian, ...$tidakValid);
            }
            $komponen = self::komponenDariFakta($namaFakta);
            if ($komponen !== null && $syarat['operator'] === 'salah' && $nilai === false) {
                $rincian[] = self::uraianKomponen($komponen, $fakta, $batasKehadiran);
                $rincianSyarat = true;
            }
        }
        $komponenHasil = self::komponenDariFakta((string) ($rule['hasil_fakta'] ?? ''));
        if ($komponenHasil !== null) {
            $data = self::KOMPONEN[$komponenHasil];
            $rincian[] = 'Nilai '.self::angka($fakta[$data['nilai']] ?? null).($data['kkm'] === null ? '%' : '; KKM '.self::angka($fakta[$data['kkm']] ?? null));
        }
        if ($rincian === []) {
            return $rule['keterangan'];
        }
        $isi = implode('; ', array_map(fn (string $item): string => rtrim($item, '.'), $rincian)).'.';

        // Rincian dari syarat (isian kosong, komponen di bawah batas) melanjutkan kalimat: "Data belum lengkap: ...".
        return $rincianSyarat ? rtrim($rule['keterangan'], '.:').': '.$isi : trim($rule['keterangan'].' '.$isi);
    }

    /** Nama komponen dari fakta antara "<komponen>_memenuhi". */
    public static function komponenDariFakta(string $fakta): ?string
    {
        $komponen = str_ends_with($fakta, '_memenuhi') ? substr($fakta, 0, -strlen('_memenuhi')) : null;

        return $komponen !== null && isset(self::KOMPONEN[$komponen]) ? $komponen : null;
    }

    /** Angka gaya Indonesia tanpa nol di belakang koma, mis. 66,85 atau 70. */
    private static function angka(mixed $nilai): string
    {
        return is_numeric($nilai) ? rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',') : '—';
    }

    /**
     * Angka batas kehadiran pada aturan yang menurunkan fakta kehadiran_memenuhi, mis. 75 dari "Kehadiran (%) < 75".
     * Dipakai untuk teks alasan dan indikator tampilan; tidak memengaruhi pencocokan aturan.
     *
     * @param  array<string, mixed>  $rule
     */
    public static function batasKehadiranAturan(array $rule): int|float|null
    {
        if (($rule['hasil_fakta'] ?? null) !== 'kehadiran_memenuhi') {
            return null;
        }
        foreach ($rule['kondisi']['syarat'] ?? [] as $syarat) {
            if ($syarat['fakta'] === 'persen_kehadiran' && is_numeric($syarat['nilai'] ?? null)) {
                return $syarat['nilai'] + 0;
            }
        }

        return null;
    }

    /** Contoh: "Hukum Acara 66,85 di bawah KKM 70". */
    private static function uraianKomponen(string $komponen, array $fakta, int|float $batasKehadiran = self::BATAS_KEHADIRAN): string
    {
        $data = self::KOMPONEN[$komponen];
        $angka = fn (mixed $nilai): string => self::angka($nilai);
        $nilai = $angka($fakta[$data['nilai']] ?? null);

        return $data['kkm'] === null
            ? $data['label'].' '.$nilai.'% di bawah batas '.self::angka($batasKehadiran).'%'
            : $data['label'].' '.$nilai.' di bawah KKM '.$angka($fakta[$data['kkm']] ?? null);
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

    /** Kalimat kondisi IF yang dapat dibaca staf, dalam satu baris (mis. untuk ekspor atau tes). */
    public static function uraikanKondisi(array $kondisi): string
    {
        return implode(($kondisi['logika'] ?? 'semua') === 'salah_satu' ? ' ATAU ' : ' DAN ', self::daftarSyarat($kondisi)) ?: '—';
    }

    /**
     * Kondisi IF untuk tampilan bertumpuk: kalimat pengantar (null untuk satu syarat) dan daftar syarat.
     * Satu aturan hanya memakai satu logika (semua/salah satu), sehingga DAN dan ATAU tidak pernah bercampur.
     *
     * @param  array<string, mixed>  $kondisi
     * @return array{pengantar: ?string, syarat: list<string>}
     */
    public static function strukturKondisi(array $kondisi): array
    {
        $syarat = self::daftarSyarat($kondisi);
        $pengantar = count($syarat) < 2 ? null
            : (($kondisi['logika'] ?? 'semua') === 'salah_satu' ? 'Salah satu kondisi berikut terjadi:' : 'Semua syarat berikut terpenuhi:');

        return ['pengantar' => $pengantar, 'syarat' => $syarat];
    }

    /** @return list<string> Kalimat tiap syarat, mis. "Kode Etik mencapai KKM". */
    public static function daftarSyarat(array $kondisi): array
    {
        return array_values(array_map(function (array $syarat): string {
            $label = self::labelFakta($syarat['fakta']);
            if (in_array($syarat['operator'], ['benar', 'salah'], true)) {
                return self::labelFakta($syarat['fakta'], $syarat['operator'] === 'benar');
            }
            $operator = self::OPERATOR[$syarat['operator']] ?? $syarat['operator'];
            if (in_array($syarat['operator'], self::OPERATOR_TANPA_PEMBANDING, true)) {
                return $label.' '.$operator;
            }
            $pembanding = isset($syarat['fakta_pembanding']) ? self::labelFakta($syarat['fakta_pembanding']) : (string) ($syarat['nilai'] ?? '—');

            return $label.' '.$operator.' '.$pembanding;
        }, $kondisi['syarat'] ?? []));
    }

    /** Label fakta untuk staf; fakta ya/tidak memakai kalimat positif ($benar) atau negatif. */
    public static function labelFakta(string $fakta, bool $benar = true): string
    {
        if (isset(self::FAKTA_SISTEM[$fakta])) {
            return $benar ? self::FAKTA_SISTEM[$fakta] : self::FAKTA_SISTEM_NEGATIF[$fakta];
        }
        $komponen = self::komponenDariFakta($fakta);
        if ($komponen !== null) {
            $data = self::KOMPONEN[$komponen];
            $batas = $data['kkm'] === null ? 'batas minimal' : 'KKM';

            return $data['label'].($benar ? ' mencapai ' : ' di bawah ').$batas;
        }

        return self::FAKTA_ANGKA[$fakta] ?? $fakta;
    }

    /** Fakta antara yang dapat dipakai sebagai syarat aturan, mis. "Kode Etik mencapai KKM". */
    public static function faktaAntara(): array
    {
        $fakta = [];
        foreach (array_keys(self::KOMPONEN) as $komponen) {
            $fakta[$komponen.'_memenuhi'] = self::labelFakta($komponen.'_memenuhi');
        }

        return $fakta;
    }

    /** Kalimat hasil THEN untuk fakta antara, mis. "Hukum Acara di bawah KKM". */
    public static function uraikanHasil(string $hasilFakta, string $hasilNilai): string
    {
        if ($hasilFakta === 'status') {
            return $hasilNilai;
        }
        if (in_array($hasilNilai, ['benar', 'salah'], true)) {
            return self::labelFakta($hasilFakta, $hasilNilai === 'benar');
        }

        return $hasilFakta.' = '.$hasilNilai;
    }
}
