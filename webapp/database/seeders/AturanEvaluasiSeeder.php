<?php

namespace Database\Seeders;

use App\Models\AngkatanPkpa;
use App\Services\EvaluasiKelulusanService;
use Illuminate\Database\Seeder;

class AturanEvaluasiSeeder extends Seeder
{
    /**
     * Membuat versi aturan default R1–R6 (Tabel 3.3) bagi angkatan yang belum mempunyai versi aturan.
     */
    public function run(EvaluasiKelulusanService $service): void
    {
        AngkatanPkpa::whereDoesntHave('versiAturan')->orderBy('id')->get()
            ->each(fn (AngkatanPkpa $angkatan) => $service->buatVersiDefault($angkatan));
    }
}
