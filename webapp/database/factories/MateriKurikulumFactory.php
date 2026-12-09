<?php

namespace Database\Factories;

use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MateriKurikulum>
 */
class MateriKurikulumFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kurikulum_id' => KurikulumPkpa::factory(),
            'kelompok' => 'dasar',
            'nama_materi' => 'Kode Etik Advokat',
            'jumlah_sesi' => 2,
            'kkm' => 70,
            'komponen_nilai' => 'nilai_kode_etik',
            'urutan' => 1,
        ];
    }
}
