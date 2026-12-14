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
     * KKM per komponen nilai. Kehadiran memakai batas tetap 80%. Komponen akademik memakai
     * KKM materi kurikulum yang dipetakan ke komponen tersebut; bila beberapa materi memetakan ke
     * komponen yang sama, KKM komponen adalah rata-rata KKM materi berbobot jumlah sesi. Komponen
     * tanpa materi terpetakan (atau tanpa kurikulum) memakai KKM default 70.
     *
     * @return array<string, int|float>
     */
    public static function standards(?KurikulumPkpa $kurikulum = null): array
    {
        $standards = ['persen_kehadiran' => self::KEHADIRAN_MINIMUM, ...array_fill_keys(array_keys(MateriKurikulum::KOMPONEN_NILAI), MateriKurikulum::KKM_DEFAULT)];
        foreach (self::kkmKurikulum($kurikulum) as $komponen => $kkm) {
            if ($kkm !== null) {
                $standards[$komponen] = $kkm;
            }
        }

        return $standards;
    }

    /**
     * KKM komponen yang benar-benar tercatat pada kurikulum angkatan (null bila belum ada materi terpetakan).
     *
     * @return array<string, int|float|null>
     */
    public static function kkmKurikulum(?KurikulumPkpa $kurikulum): array
    {
        $kkmKomponen = array_fill_keys(array_keys(MateriKurikulum::KOMPONEN_NILAI), null);
        if ($kurikulum === null) {
            return $kkmKomponen;
        }
        foreach ($kurikulum->materi->whereNotNull('komponen_nilai')->groupBy('komponen_nilai') as $komponen => $materi) {
            if (! array_key_exists($komponen, $kkmKomponen)) {
                continue;
            }
            $sesi = $materi->sum('jumlah_sesi');
            $kkm = $sesi > 0 ? $materi->sum(fn (MateriKurikulum $item): int => $item->kkm * $item->jumlah_sesi) / $sesi : $materi->avg('kkm');
            $kkmKomponen[$komponen] = fmod($kkm, 1.0) === 0.0 ? (int) $kkm : round($kkm, 2);
        }

        return $kkmKomponen;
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
        return PesertaPkpa::with(['angkatan.kurikulum.materi', 'penilaian', 'klasifikasiTerbaru.model:id,nama_model'])
            ->when($filters['angkatan_id'] ?? null, fn (Builder $query, int $id): Builder => $query->where('angkatan_id', $id))
            ->when($filters['q'] ?? null, fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                $query->where('nama_lengkap', 'like', '%'.$search.'%')->orWhere('nomor_peserta', 'like', '%'.$search.'%');
            }))
            ->when($risiko, fn (Builder $query): Builder => $query->whereRelation('klasifikasiTerbaru', 'status', 'Tidak Lulus'))
            ->orderBy('nama_lengkap')->orderBy('id');
    }

    /** @return array<string, string> */
    public static function columns(bool $risiko): array
    {
        $columns = ['no' => 'No.', 'nomor_peserta' => 'Nomor Peserta', 'nama_lengkap' => 'Nama Lengkap', 'angkatan' => 'Angkatan', ...PenilaianPkpa::FEATURE_LABELS];
        if (! $risiko) {
            $columns += ['nilai_akhir_rata' => 'Rata-rata', 'status_aktual' => 'Status Resmi'];
        }
        $columns += ['hasil_klasifikasi' => 'Hasil Klasifikasi', 'peluang_lulus' => 'Peluang Lulus (%)'];
        $columns += $risiko ? ['nilai_rendah' => 'Nilai di Bawah Batas'] : ['kesesuaian' => 'Kesesuaian dengan Status Resmi'];

        return $columns + ['model' => 'Model', 'waktu_klasifikasi' => 'Waktu Klasifikasi'];
    }

    /** Membandingkan hasil klasifikasi dengan keputusan resmi yang dicatat staf. */
    public static function kesesuaian(?string $hasil, ?string $statusResmi): ?string
    {
        if ($hasil === null || ! in_array($statusResmi, ['Lulus', 'Tidak Lulus'], true)) {
            return null;
        }

        return $hasil === $statusResmi ? 'Sesuai' : 'Berbeda';
    }

    /**
     * Komponen yang nilainya di bawah KKM atau batas kehadiran.
     *
     * @param  array<string, mixed>  $nilai
     * @param  array<string, int|float>  $standards
     * @return list<string>
     */
    public static function indikator(array $nilai, array $standards): array
    {
        return array_keys(array_filter($standards, fn (int|float $minimum, string $key): bool => $nilai[$key] !== null && $nilai[$key] < $minimum, ARRAY_FILTER_USE_BOTH));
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
            $angkatanId = $peserta->angkatan_id ?? 0;
            $standards[$angkatanId] ??= self::standardsFor($peserta);
            $hasil = $peserta->klasifikasiTerbaru;
            $row = [
                'id' => $peserta->id, 'no' => $offset + $index + 1, 'nomor_peserta' => $peserta->nomor_peserta,
                'nama_lengkap' => $peserta->nama_lengkap, 'angkatan' => $peserta->angkatan->nama_angkatan,
            ];
            foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $feature) {
                $row[$feature] = $nilai?->{$feature} !== null ? (float) $nilai->{$feature} : null;
            }
            $statusAktual = $nilai?->status_aktual ?? 'Belum dinilai';

            $indikator = self::indikator($row, $standards[$angkatanId]);

            return [...$row,
                'nilai_akhir_rata' => $nilai?->nilai_akhir_rata !== null ? (float) $nilai->nilai_akhir_rata : null,
                'status_aktual' => $statusAktual,
                'hasil_id' => $hasil?->id,
                'hasil_klasifikasi' => $hasil?->status ?? 'Belum diklasifikasi',
                'peluang_lulus' => $hasil !== null ? round((float) $hasil->peluang_lulus * 100, 2) : null,
                'indikator' => $indikator,
                'nilai_rendah' => implode(', ', array_map(fn (string $key): string => str_replace(' (%)', '', PenilaianPkpa::FEATURE_LABELS[$key]), $indikator)) ?: null,
                'kesesuaian' => self::kesesuaian($hasil?->status, $statusAktual),
                'model' => $hasil?->model->nama_model,
                'waktu_klasifikasi' => $hasil?->waktu_klasifikasi->format('d/m/Y H:i'),
                'nilai_diperbarui' => $hasil !== null && $hasil->nilaiBerubah($nilai),
                'standards' => $standards[$angkatanId],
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
            'values' => array_map(fn (string $feature): ?float => $peserta->penilaian->{$feature} !== null ? (float) $peserta->penilaian->{$feature} : null, array_keys(PenilaianPkpa::FEATURE_LABELS)),
            'standards' => array_values(self::standardsFor($peserta)),
        ];
    }
}
