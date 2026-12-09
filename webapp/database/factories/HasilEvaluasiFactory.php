<?php

namespace Database\Factories;

use App\Models\HasilEvaluasi;
use App\Models\PesertaPkpa;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HasilEvaluasi>
 */
class HasilEvaluasiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'peserta_id' => PesertaPkpa::factory(),
            'versi_id' => null,
            'petugas_id' => User::factory(),
            'status' => 'Lulus',
            'keterangan' => 'Kehadiran dan nilai kode etik mencapai batas.',
            'snapshot_fakta' => ['fakta_awal' => []],
            'waktu_evaluasi' => now(),
        ];
    }

    /** Menambahkan satu langkah jejak aturan (siklus 1) untuk hasil yang dibuat. */
    public function withJejak(string $kodeAturan, array $terpenuhi = []): static
    {
        return $this->afterCreating(function (HasilEvaluasi $hasil) use ($kodeAturan, $terpenuhi): void {
            $hasil->jejak()->create([
                'kode_aturan' => $kodeAturan, 'siklus' => 1, 'urutan' => 1,
                'aturan_terpenuhi' => $terpenuhi ?: [$kodeAturan], 'fakta_baru' => ['status' => $hasil->status],
            ]);
        });
    }
}
