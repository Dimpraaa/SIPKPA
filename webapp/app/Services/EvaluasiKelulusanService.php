<?php

namespace App\Services;

use App\Models\AngkatanPkpa;
use App\Models\AturanEvaluasi;
use App\Models\HasilEvaluasi;
use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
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

    /**
     * Fakta awal peserta: kehadiran, nilai setiap komponen, dan KKM kurikulum angkatan.
     * KKM komponen yang belum dipetakan di kurikulum memakai KKM default (lihat kkmDefault()).
     *
     * @return array<string, mixed>
     */
    public function faktaAwal(PesertaPkpa $peserta): array
    {
        $penilaian = $peserta->penilaian;
        $fakta = [];
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $kolom) {
            $nilai = $penilaian?->{$kolom};
            $fakta[$kolom] = $nilai === null ? null : (float) $nilai;
        }
        foreach (AcademicReportService::kkmKurikulum($peserta->angkatan?->kurikulum) as $komponen => $kkm) {
            $fakta['kkm_'.substr($komponen, strlen('nilai_'))] = $kkm ?? MateriKurikulum::KKM_DEFAULT;
        }

        return $fakta;
    }

    /**
     * Fakta KKM yang memakai nilai default karena komponennya belum dipetakan pada kurikulum angkatan.
     *
     * @return list<string>
     */
    public static function kkmDefault(?KurikulumPkpa $kurikulum): array
    {
        $kosong = array_filter(AcademicReportService::kkmKurikulum($kurikulum), fn (int|float|null $kkm): bool => $kkm === null);

        return array_map(fn (string $komponen): string => 'kkm_'.substr($komponen, strlen('nilai_')), array_keys($kosong));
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
                    'kurikulum' => $item->angkatan->kurikulum?->versi, 'kkm_default' => self::kkmDefault($item->angkatan->kurikulum), 'versi_aturan' => $versi?->kode_versi, 'aturan' => $aturan,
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

    public const KETERANGAN_VERSI_DEFAULT = 'Ketentuan kelulusan PKPA: kehadiran minimal 80% dan nilai setiap komponen penilaian (Kode Etik, Hukum Acara, Tugas Praktik, Keaktifan, Simulasi UPA) mencapai KKM kurikulum angkatan; KKM yang belum dipetakan memakai default 70.';

    public const KETERANGAN_VERSI_1 = 'Ketentuan kelulusan PKPA: kehadiran minimal 80% dan nilai kode etik mencapai KKM kurikulum angkatan.';

    /** Membuat versi aktif berisi aturan default berlapis (R1–R17) untuk angkatan; versi aktif sebelumnya menjadi arsip. */
    public function buatVersiDefault(AngkatanPkpa $angkatan, ?int $userId = null, ?string $kodeVersi = null): VersiAturan
    {
        return $this->buatVersi($angkatan, ForwardChainingEngine::aturanDefault(), self::KETERANGAN_VERSI_DEFAULT, $userId, $kodeVersi);
    }

    /**
     * Membuat versi aturan baru bernama "Versi N" (N = urutan berikutnya) dari daftar aturan.
     *
     * @param  list<array<string, mixed>>  $aturan
     */
    public function buatVersi(AngkatanPkpa $angkatan, array $aturan, string $keterangan, ?int $userId = null, ?string $kodeVersi = null, string $status = 'aktif'): VersiAturan
    {
        return DB::transaction(function () use ($angkatan, $aturan, $keterangan, $userId, $kodeVersi, $status): VersiAturan {
            if ($status === 'aktif') {
                $angkatan->versiAturan()->where('status', 'aktif')->update(['status' => 'arsip']);
            }
            $versi = $angkatan->versiAturan()->create([
                'kode_versi' => $kodeVersi ?? 'Versi '.($angkatan->versiAturan()->count() + 1),
                'status' => $status, 'dibuat_oleh' => $userId, 'sumber_asumsi' => $keterangan,
            ]);
            foreach ($aturan as $item) {
                $versi->aturan()->create([...$item, 'aktif' => true]);
            }

            return $versi;
        });
    }
}
