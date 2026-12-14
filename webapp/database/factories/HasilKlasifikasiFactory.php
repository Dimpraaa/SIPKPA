<?php

namespace Database\Factories;

use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HasilKlasifikasi>
 */
class HasilKlasifikasiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'peserta_id' => PesertaPkpa::factory(),
            'model_id' => ModelKlasifikasi::factory(),
            'petugas_id' => User::factory(),
            'status' => 'Lulus',
            'peluang_lulus' => fn (array $attributes): float => $attributes['status'] === 'Lulus' ? 1 : 0,
            ...array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 80),
            'rincian_pohon' => fn (array $attributes): array => array_map(fn (int $nomor): array => self::pohon($nomor, (float) $attributes['peluang_lulus']), range(1, 100)),
            'waktu_klasifikasi' => now(),
        ];
    }

    /** Satu pohon contoh dengan satu pertanyaan (Kehadiran) dan satu daun.
     * @return array<string, mixed>
     */
    public static function pohon(int $nomor, float $peluang): array
    {
        return [
            'nomor' => $nomor, 'peluang_lulus' => $peluang, 'kelas' => $peluang > 0.5 ? 'Lulus' : 'Tidak Lulus',
            'jalur' => [['atribut' => 'persen_kehadiran', 'batas' => 79.50500106811523, 'nilai' => 80.0, 'arah' => 'kanan', 'gini' => 0.5, 'jumlah_data' => 8, 'jumlah_lulus' => 4, 'jumlah_tidak_lulus' => 4]],
            'daun' => ['gini' => 2 * $peluang * (1 - $peluang), 'jumlah_data' => 4, 'jumlah_lulus' => (int) round(4 * $peluang), 'jumlah_tidak_lulus' => 4 - (int) round(4 * $peluang)],
        ];
    }
}
