<?php

namespace App\Services;

use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class AcademicReportService
{
    public const KEHADIRAN_MINIMUM = 80;

    /**
     * KKM per komponen nilai. Kehadiran memakai ambang terpisah (80%). Komponen akademik memakai
     * KKM materi kurikulum yang dipetakan ke komponen tersebut; bila beberapa materi memetakan ke
     * komponen yang sama, KKM komponen adalah rata-rata KKM materi berbobot jumlah sesi. Komponen
     * tanpa materi terpetakan (atau tanpa kurikulum) memakai KKM default 70 (asumsi simulasi).
     *
     * @return array<string, int|float>
     */
    public static function standards(?KurikulumPkpa $kurikulum = null): array
    {
        $standards = ['persen_kehadiran' => self::KEHADIRAN_MINIMUM, ...array_fill_keys(array_keys(MateriKurikulum::KOMPONEN_NILAI), MateriKurikulum::KKM_DEFAULT)];
        if ($kurikulum === null) {
            return $standards;
        }
        foreach ($kurikulum->materi->whereNotNull('komponen_nilai')->groupBy('komponen_nilai') as $komponen => $materi) {
            if (! array_key_exists($komponen, $standards)) {
                continue;
            }
            $sesi = $materi->sum('jumlah_sesi');
            $kkm = $sesi > 0 ? $materi->sum(fn (MateriKurikulum $item): int => $item->kkm * $item->jumlah_sesi) / $sesi : $materi->avg('kkm');
            $standards[$komponen] = fmod($kkm, 1.0) === 0.0 ? (int) $kkm : round($kkm, 2);
        }

        return $standards;
    }

    /** @return array<string, int|float> */
    public static function standardsFor(PesertaPkpa $peserta): array
    {
        return self::standards($peserta->angkatan?->kurikulum);
    }

    /** @param array<string, mixed> $filters
     * @return Builder<PesertaPkpa>
     */
    public function participants(array $filters, bool $risiko): Builder
    {
        return PesertaPkpa::with(['angkatan.kurikulum.materi', 'penilaian', 'prediksiTerbaru.modelMl'])
            ->when($filters['angkatan_id'] ?? null, fn (Builder $query, int $id): Builder => $query->where('angkatan_id', $id))
            ->when($filters['q'] ?? null, fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                $query->where('nama_lengkap', 'like', '%'.$search.'%')->orWhere('nomor_peserta', 'like', '%'.$search.'%');
            }))
            ->when($risiko, fn (Builder $query): Builder => $query->whereHas('prediksiTerbaru', function (Builder $query) use ($filters): void {
                $query->where('status_prediksi', 'Berisiko Tidak Lulus')
                    ->where('probabilitas_gagal', '>=', $filters['min_gagal'] ?? 0);
            }))
            ->orderBy('nama_lengkap')->orderBy('id');
    }

    /** @return array<string, string> */
    public static function columns(bool $risiko): array
    {
        $columns = ['no' => 'No.', 'nomor_peserta' => 'Nomor Peserta', 'nama_lengkap' => 'Nama Lengkap', 'angkatan' => 'Angkatan', ...PenilaianPkpa::FEATURE_LABELS];
        if (! $risiko) {
            $columns += ['nilai_akhir_rata' => 'Rata-rata', 'status_aktual' => 'Status Aktual', 'status_prediksi' => 'Prediksi Terbaru', 'probabilitas_lulus' => 'Peluang Lulus (%)'];
        }

        return $columns + ['probabilitas_gagal' => 'Peluang Gagal (%)', 'model' => 'Model', 'tanggal_prediksi' => 'Waktu Prediksi', 'rekomendasi' => 'Rekomendasi Tindak Lanjut'];
    }

    /** @param Collection<int, PesertaPkpa> $participants
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $participants, int $offset = 0): array
    {
        EloquentCollection::make($participants->values()->all())->loadMissing('angkatan.kurikulum.materi');
        $standards = [];

        return $participants->values()->map(function (PesertaPkpa $peserta, int $index) use ($offset, &$standards): array {
            $nilai = $peserta->penilaian;
            $kurikulumId = $peserta->angkatan->kurikulum_id ?? 0;
            $standards[$kurikulumId] ??= self::standardsFor($peserta);
            $prediksi = $peserta->prediksiTerbaru;
            $row = [
                'id' => $peserta->id, 'no' => $offset + $index + 1, 'nomor_peserta' => $peserta->nomor_peserta,
                'nama_lengkap' => $peserta->nama_lengkap, 'angkatan' => $peserta->angkatan->nama_angkatan,
            ];
            foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $feature) {
                $row[$feature] = $nilai !== null ? (float) $nilai->{$feature} : null;
            }

            return [...$row,
                'nilai_akhir_rata' => $nilai !== null ? (float) $nilai->nilai_akhir_rata : null,
                'status_aktual' => $nilai?->status_aktual ?? 'Belum dinilai',
                'status_prediksi' => $prediksi?->status_prediksi ?? 'Belum diprediksi',
                'probabilitas_lulus' => $prediksi !== null ? (float) $prediksi->probabilitas_lulus : null,
                'probabilitas_gagal' => $prediksi !== null ? (float) $prediksi->probabilitas_gagal : null,
                'model' => $prediksi?->modelMl->nama_versi,
                'tanggal_prediksi' => $prediksi?->tanggal_prediksi->format('d/m/Y H:i'),
                'rekomendasi' => $prediksi?->rekomendasi_tindak_lanjut,
                'nilai_diperbarui' => $nilai && $prediksi && $nilai->updated_at->greaterThan($prediksi->tanggal_prediksi),
                'standards' => $standards[$kurikulumId],
            ];
        })->all();
    }

    /** @return array{labels: list<string>, values: list<float>, standards: list<int|float>}|null */
    public function radarData(PesertaPkpa $peserta): ?array
    {
        if (! $peserta->penilaian) {
            return null;
        }

        return [
            'labels' => array_values(PenilaianPkpa::FEATURE_LABELS),
            'values' => array_map(fn (string $feature): float => (float) $peserta->penilaian->{$feature}, array_keys(PenilaianPkpa::FEATURE_LABELS)),
            'standards' => array_values(self::standardsFor($peserta)),
        ];
    }
}
