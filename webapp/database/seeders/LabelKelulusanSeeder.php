<?php

namespace Database\Seeders;

use App\Models\PenilaianPkpa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi status Lulus/Tidak Lulus pada 200 data simulasi Angkatan X dan XI dari keenam atribut, lalu membalik
 * 16 label. Batas 80 dan 70 adalah asumsi simulasi, bukan ketentuan Propindo. Daftar label yang dibalik
 * ada di ml-service/DATA-LATIHAN.md. Peserta lain tidak disentuh dan seeder aman dijalankan ulang.
 */
class LabelKelulusanSeeder extends Seeder
{
    public const BATAS_KEHADIRAN = 80;

    public const BATAS_NILAI = 70;

    /** Nomor urut peserta yang labelnya dibalik; sama dengan undian faker seed 20261107 pada DatabaseSeeder. */
    public const DIBALIK = [
        'X' => [13, 14, 29, 49, 55, 61, 81, 90],
        'XI' => [21, 33, 56, 65, 67, 81, 88, 93],
    ];

    public static function labelAturan(PenilaianPkpa $nilai): string
    {
        $lulus = $nilai->persen_kehadiran >= self::BATAS_KEHADIRAN;
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $atribut) {
            if ($atribut !== 'persen_kehadiran') {
                $lulus = $lulus && $nilai->{$atribut} >= self::BATAS_NILAI;
            }
        }

        return $lulus ? 'Lulus' : 'Tidak Lulus';
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::DIBALIK as $kode => $dibalik) {
                for ($nomor = 1; $nomor <= 100; $nomor++) {
                    $nilai = PenilaianPkpa::whereRelation('peserta', 'nomor_peserta', sprintf('PROPINDO-%s-%03d', $kode, $nomor))->first();
                    if ($nilai === null) {
                        continue;
                    }
                    if (collect(array_keys(PenilaianPkpa::FEATURE_LABELS))->contains(fn (string $atribut): bool => $nilai->{$atribut} === null)) {
                        $this->command?->warn('Dilewati karena nilainya belum lengkap: '.sprintf('PROPINDO-%s-%03d', $kode, $nomor));

                        continue;
                    }
                    $label = self::labelAturan($nilai);
                    if (in_array($nomor, $dibalik, true)) {
                        $label = $label === 'Lulus' ? 'Tidak Lulus' : 'Lulus';
                    }
                    $nilai->update(['status_aktual' => $label]);
                }
            }
        });
    }
}
