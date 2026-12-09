<?php

namespace Database\Seeders;

use App\Models\AngkatanPkpa;
use App\Services\EvaluasiKelulusanService;
use App\Services\ForwardChainingEngine;
use Illuminate\Database\Seeder;

class AturanEvaluasiSeeder extends Seeder
{
    /**
     * Memastikan setiap angkatan memakai aturan berlapis per komponen (R1–R17) sebagai versi aktif.
     *
     * Angkatan tanpa versi mendapat Versi 1 (kehadiran dan kode etik, diarsipkan untuk riwayat) lalu Versi 2.
     * Angkatan yang versi aktifnya belum memuat aturan berlapis mendapat versi baru; versi lama tetap tersimpan.
     * Seeder aman dijalankan ulang.
     */
    public function run(EvaluasiKelulusanService $service): void
    {
        $kodeDefault = array_column(ForwardChainingEngine::aturanDefault(), 'kode');

        AngkatanPkpa::with('versiAturanAktif.aturan')->withCount('versiAturan')->orderBy('id')->get()
            ->each(function (AngkatanPkpa $angkatan) use ($service, $kodeDefault): void {
                if ($angkatan->versi_aturan_count === 0) {
                    $service->buatVersi($angkatan, ForwardChainingEngine::aturanVersi1(), EvaluasiKelulusanService::KETERANGAN_VERSI_1, status: 'arsip');
                } elseif (array_diff($kodeDefault, $angkatan->versiAturanAktif?->aturan->pluck('kode')->all() ?? []) === []) {
                    return;
                }
                $service->buatVersiDefault($angkatan);
            });
    }
}
