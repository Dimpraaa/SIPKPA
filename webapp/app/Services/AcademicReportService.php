<?php

namespace App\Services;

use App\Models\AngkatanPkpa;
use App\Models\AturanEvaluasi;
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
     * KKM per komponen nilai. Kehadiran memakai ambang terpisah (bawaan 80%, atau batas dari versi aturan
     * aktif angkatan bila diberikan; lihat batasKehadiran()). Komponen akademik memakai
     * KKM materi kurikulum yang dipetakan ke komponen tersebut; bila beberapa materi memetakan ke
     * komponen yang sama, KKM komponen adalah rata-rata KKM materi berbobot jumlah sesi. Komponen
     * tanpa materi terpetakan (atau tanpa kurikulum) memakai KKM default 70.
     *
     * @return array<string, int|float>
     */
    public static function standards(?KurikulumPkpa $kurikulum = null, int|float|null $batasKehadiran = null): array
    {
        $standards = ['persen_kehadiran' => $batasKehadiran ?? self::KEHADIRAN_MINIMUM, ...array_fill_keys(array_keys(MateriKurikulum::KOMPONEN_NILAI), MateriKurikulum::KKM_DEFAULT)];
        foreach (self::kkmKurikulum($kurikulum) as $komponen => $kkm) {
            if ($kkm !== null) {
                $standards[$komponen] = $kkm;
            }
        }

        return $standards;
    }

    /**
     * KKM komponen yang benar-benar tercatat pada kurikulum angkatan (null bila belum ada materi terpetakan).
     * Dipakai sebagai fakta KKM pada evaluasi Forward Chaining, tanpa nilai default.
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
        return self::standards($peserta->angkatan?->kurikulum, self::batasKehadiran($peserta->angkatan));
    }

    /**
     * Batas kehadiran dari aturan aktif pada versi aturan aktif angkatan (aturan yang menurunkan fakta
     * kehadiran_memenuhi, mis. R4 "Kehadiran (%) >= 80"). Bila tidak ada, memakai batas bawaan 80%.
     */
    public static function batasKehadiran(?AngkatanPkpa $angkatan): int|float
    {
        foreach ($angkatan?->versiAturanAktif?->aturan ?? [] as $aturan) {
            /** @var AturanEvaluasi $aturan */
            $batas = $aturan->aktif ? ForwardChainingEngine::batasKehadiranAturan($aturan->toRule()) : null;
            if ($batas !== null) {
                return $batas;
            }
        }

        return self::KEHADIRAN_MINIMUM;
    }

    /** Kesimpulan evaluasi yang perlu ditindaklanjuti staf pada laporan Peringatan Dini. */
    public const STATUS_PERHATIAN = [
        ForwardChainingEngine::STATUS_BELUM_LULUS, ForwardChainingEngine::STATUS_DATA_BELUM_LENGKAP,
        ForwardChainingEngine::STATUS_DITUNDA, ForwardChainingEngine::STATUS_DITOLAK,
    ];

    /** @param array<string, mixed> $filters
     * @return Builder<PesertaPkpa>
     */
    public function participants(array $filters, bool $risiko): Builder
    {
        return PesertaPkpa::with(['angkatan.kurikulum.materi', 'angkatan.versiAturanAktif.aturan', 'penilaian', 'evaluasiTerbaru.jejak', 'evaluasiTerbaru.versi'])
            ->when($filters['angkatan_id'] ?? null, fn (Builder $query, int $id): Builder => $query->where('angkatan_id', $id))
            ->when($filters['q'] ?? null, fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                $query->where('nama_lengkap', 'like', '%'.$search.'%')->orWhere('nomor_peserta', 'like', '%'.$search.'%');
            }))
            ->when($risiko, fn (Builder $query): Builder => $query->whereHas('evaluasiTerbaru', function (Builder $query) use ($filters): void {
                $query->whereIn('status', isset($filters['status']) ? [$filters['status']] : self::STATUS_PERHATIAN);
            }))
            ->orderBy('nama_lengkap')->orderBy('id');
    }

    /** @return array<string, string> */
    public static function columns(bool $risiko): array
    {
        $columns = ['no' => 'No.', 'nomor_peserta' => 'Nomor Peserta', 'nama_lengkap' => 'Nama Lengkap', 'angkatan' => 'Angkatan', ...PenilaianPkpa::FEATURE_LABELS];
        if (! $risiko) {
            $columns += ['nilai_akhir_rata' => 'Rata-rata', 'status_aktual' => 'Status Aktual'];
        }
        $columns += ['status_evaluasi' => 'Hasil Evaluasi', 'jejak' => 'Jejak Aturan'];
        if (! $risiko) {
            $columns += ['kesesuaian' => 'Kesesuaian dgn Status Aktual'];
        }

        return $columns + ['versi_aturan' => 'Versi Aturan', 'waktu_evaluasi' => 'Waktu Evaluasi', 'alasan' => 'Alasan'];
    }

    /** Membandingkan kesimpulan sistem dengan keputusan staf (3.7): Lulus ↔ Lulus, Belum Lulus ↔ Tidak Lulus. */
    public static function kesesuaian(?string $statusEvaluasi, ?string $statusAktual): ?string
    {
        $padanan = [ForwardChainingEngine::STATUS_LULUS => 'Lulus', ForwardChainingEngine::STATUS_BELUM_LULUS => 'Tidak Lulus'];
        if (! isset($padanan[$statusEvaluasi]) || ! in_array($statusAktual, ['Lulus', 'Tidak Lulus'], true)) {
            return null;
        }

        return $padanan[$statusEvaluasi] === $statusAktual ? 'Sesuai' : 'Berbeda';
    }

    /** @param Collection<int, PesertaPkpa> $participants
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $participants, int $offset = 0): array
    {
        EloquentCollection::make($participants->values()->all())->loadMissing(['angkatan.kurikulum.materi', 'angkatan.versiAturanAktif.aturan']);
        $standards = [];

        return $participants->values()->map(function (PesertaPkpa $peserta, int $index) use ($offset, &$standards): array {
            $nilai = $peserta->penilaian;
            $angkatanId = $peserta->angkatan_id ?? 0;
            $standards[$angkatanId] ??= self::standardsFor($peserta);
            $evaluasi = $peserta->evaluasiTerbaru;
            $row = [
                'id' => $peserta->id, 'no' => $offset + $index + 1, 'nomor_peserta' => $peserta->nomor_peserta,
                'nama_lengkap' => $peserta->nama_lengkap, 'angkatan' => $peserta->angkatan->nama_angkatan,
            ];
            foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $feature) {
                $row[$feature] = $nilai?->{$feature} !== null ? (float) $nilai->{$feature} : null;
            }
            $statusAktual = $nilai?->status_aktual ?? 'Belum dinilai';

            return [...$row,
                'nilai_akhir_rata' => $nilai?->nilai_akhir_rata !== null ? (float) $nilai->nilai_akhir_rata : null,
                'status_aktual' => $statusAktual,
                'status_evaluasi' => $evaluasi?->status ?? 'Belum dievaluasi',
                'jejak' => $evaluasi?->ringkasanJejak(),
                'kesesuaian' => self::kesesuaian($evaluasi?->status, $statusAktual),
                'versi_aturan' => $evaluasi?->versi?->kode_versi,
                'waktu_evaluasi' => $evaluasi?->waktu_evaluasi->format('d/m/Y H:i'),
                'alasan' => $evaluasi?->keterangan,
                'nilai_diperbarui' => $nilai && $evaluasi && $nilai->updated_at->greaterThan($evaluasi->waktu_evaluasi),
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
