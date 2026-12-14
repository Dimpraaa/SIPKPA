<?php

namespace Database\Factories;

use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModelKlasifikasi>
 */
class ModelKlasifikasiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dibuat_oleh' => User::factory(),
            'nama_model' => 'Model Uji',
            'parameter' => ModelKlasifikasi::PARAMETER,
            'jumlah_data_latih' => 8, 'jumlah_data_uji' => 2, 'akurasi' => 50,
            'matriks' => ['TP' => 1, 'TN' => 0, 'FP' => 1, 'FN' => 0],
            'metrik_kelas' => ['Tidak Lulus' => ['presisi' => 50, 'recall' => 100, 'f1' => 66.67], 'Lulus' => ['presisi' => 0, 'recall' => 0, 'f1' => 0]],
            'pembanding' => [
                'kelas' => 'Tidak Lulus', 'akurasi' => 50, 'matriks' => ['TP' => 1, 'TN' => 0, 'FP' => 1, 'FN' => 0],
                'metrik_kelas' => ['Tidak Lulus' => ['presisi' => 50, 'recall' => 100, 'f1' => 66.67], 'Lulus' => ['presisi' => 0, 'recall' => 0, 'f1' => 0]],
            ],
            'pengaruh_atribut' => array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 1 / 6),
            'lokasi_berkas' => 'models/rf_model_'.fake()->unique()->numerify('##########').'.pkl',
            'aktif' => false,
        ];
    }
}
