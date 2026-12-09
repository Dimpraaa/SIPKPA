<?php

namespace App\Services;

use App\Models\AngkatanPkpa;
use App\Models\AturanEvaluasi;
use App\Models\HasilEvaluasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\VersiAturan;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghubungkan mesin Forward Chaining dengan MySQL: memuat fakta peserta dan aturan aktif angkatan,
 * lalu menyimpan hasil evaluasi, snapshot fakta, versi aturan, dan jejak aturan yang dijalankan.
 */
class EvaluasiKelulusanService
{
    public function __construct(public ForwardChainingEngine $engine) {}

    /** @return array<string, mixed> */
    public function faktaAwal(PesertaPkpa $peserta): array
    {
        $penilaian = $peserta->penilaian;
        $fakta = [];
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $kolom) {
            $nilai = $penilaian?->{$kolom};
            $fakta[$kolom] = $nilai === null ? null : (float) $nilai;
        }
        foreach (AcademicReportService::kkmKurikulum($peserta->angkatan?->kurikulum) as $komponen => $kkm) {
            $fakta['kkm_'.substr($komponen, strlen('nilai_'))] = $kkm;
        }

        return $fakta;
    }

    /** @return list<array<string, mixed>>|null */
    public function aturanAngkatan(?VersiAturan $versi): ?array
    {
        return $versi?->aturan->map(fn (AturanEvaluasi $aturan): array => $aturan->toRule())->values()->all();
    }

    /** @param Collection<int, PesertaPkpa> $peserta
     * @return Collection<int, HasilEvaluasi>
     */
    public function evaluasi(Collection $peserta, int $petugasId): Collection
    {
        EloquentCollection::make($peserta->all())->loadMissing(['penilaian', 'angkatan.kurikulum.materi', 'angkatan.versiAturanAktif.aturan']);

        return DB::transaction(fn (): Collection => $peserta->map(function (PesertaPkpa $item) use ($petugasId): HasilEvaluasi {
            $versi = $item->angkatan->versiAturanAktif;
            $faktaAwal = $this->faktaAwal($item);
            $aturan = $this->aturanAngkatan($versi);
            $hasil = $this->engine->evaluate($faktaAwal, $aturan);
            $evaluasi = HasilEvaluasi::create([
                'peserta_id' => $item->id, 'versi_id' => $versi?->id, 'petugas_id' => $petugasId,
                'status' => $hasil['status'], 'keterangan' => $hasil['keterangan'], 'waktu_evaluasi' => now(),
                'snapshot_fakta' => [
                    'fakta_awal' => $hasil['fakta_awal'], 'fakta_akhir' => $hasil['fakta_akhir'],
                    'masalah_aturan' => $hasil['masalah_aturan'], 'masukan_tidak_valid' => $hasil['masukan_tidak_valid'],
                    'kurikulum' => $item->angkatan->kurikulum?->versi, 'versi_aturan' => $versi?->kode_versi, 'aturan' => $aturan,
                    'status_aktual' => $item->penilaian?->status_aktual,
                ],
            ]);
            foreach ($hasil['jejak'] as $langkah) {
                $evaluasi->jejak()->create([
                    'aturan_id' => $langkah['aturan_id'], 'kode_aturan' => $langkah['kode_aturan'], 'siklus' => $langkah['siklus'],
                    'urutan' => $langkah['urutan'], 'aturan_terpenuhi' => $langkah['aturan_terpenuhi'],
                    'fakta_baru' => [...$langkah['fakta_baru'], 'keterangan' => $langkah['keterangan']],
                ]);
            }

            return $evaluasi;
        }));
    }

    /** Membuat versi aktif berisi aturan default R1–R6 (Tabel 3.3) untuk angkatan. */
    public function buatVersiDefault(AngkatanPkpa $angkatan, ?int $userId = null, string $kodeVersi = 'S01-v1'): VersiAturan
    {
        return DB::transaction(function () use ($angkatan, $userId, $kodeVersi): VersiAturan {
            $angkatan->versiAturan()->where('status', 'aktif')->update(['status' => 'arsip']);
            $versi = $angkatan->versiAturan()->create([
                'kode_versi' => $kodeVersi, 'status' => 'aktif', 'dibuat_oleh' => $userId,
                'sumber_asumsi' => 'Skenario simulasi S01 (Tabel 3.3): kehadiran minimal 80% dan KKM kode etik dari kurikulum angkatan. Ketentuan PKPA perlu dikonfirmasi kepada Propindo.',
            ]);
            foreach (ForwardChainingEngine::aturanDefault() as $aturan) {
                $versi->aturan()->create([...$aturan, 'aktif' => true]);
            }

            return $versi;
        });
    }
}
