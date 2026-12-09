<?php

namespace App\Http\Controllers;

use App\Models\AngkatanPkpa;
use App\Models\HasilEvaluasi;
use App\Models\JejakAturan;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Services\AcademicReportService;
use App\Services\ForwardChainingEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate(['angkatan_id' => ['nullable', 'integer', 'exists:angkatan_pkpa,id']]);
        $angkatanId = isset($filters['angkatan_id']) ? (int) $filters['angkatan_id'] : null;
        $angkatan = AngkatanPkpa::withCount('peserta')->orderBy('tanggal_mulai')->orderBy('id')->get();
        $angkatanTerpilih = $angkatanId !== null ? $angkatan->firstWhere('id', $angkatanId) : null;

        $evaluasiTerbaru = $this->latestEvaluations($angkatanId);
        $proporsi = (clone $evaluasiTerbaru)->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')->pluck('jumlah', 'status');
        $jumlahPeserta = PesertaPkpa::when($angkatanId !== null, fn (Builder $query): Builder => $query->where('angkatan_id', $angkatanId))->count();
        $statusEvaluasi = [];
        foreach (ForwardChainingEngine::STATUS as $status) {
            $statusEvaluasi[$status] = (int) ($proporsi[$status] ?? 0);
        }
        $dievaluasi = array_sum($statusEvaluasi);
        $ringkasan = [
            'peserta' => $jumlahPeserta,
            'lulus' => $statusEvaluasi[ForwardChainingEngine::STATUS_LULUS],
            'perhatian' => $dievaluasi - $statusEvaluasi[ForwardChainingEngine::STATUS_LULUS],
            'dievaluasi' => $dievaluasi,
            'belum_evaluasi' => $jumlahPeserta - $dievaluasi,
        ];

        $agregatNilai = PenilaianPkpa::join('peserta_pkpa', 'peserta_pkpa.id', '=', 'penilaian_pkpa.peserta_id')
            ->when($angkatanId !== null, fn (Builder $query): Builder => $query->where('peserta_pkpa.angkatan_id', $angkatanId))
            ->select('peserta_pkpa.angkatan_id')
            ->selectRaw('COUNT(*) as jumlah_penilaian')
            ->selectRaw('AVG(penilaian_pkpa.nilai_akhir_rata) as nilai_akhir_rata')
            ->selectRaw('SUM(CASE WHEN status_aktual = ? THEN 1 ELSE 0 END) as jumlah_lulus', ['Lulus'])
            ->selectRaw('SUM(CASE WHEN status_aktual IN (?, ?) THEN 1 ELSE 0 END) as jumlah_ditentukan', ['Lulus', 'Tidak Lulus']);
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $feature) {
            $agregatNilai->selectRaw('AVG(penilaian_pkpa.'.$feature.') as '.$feature);
        }
        $agregatNilai = $agregatNilai->groupBy('peserta_pkpa.angkatan_id')->get()->keyBy('angkatan_id');

        $angkatanDitampilkan = $angkatanId !== null ? $angkatan->where('id', $angkatanId) : $angkatan;
        $tren = $angkatanDitampilkan->map(function (AngkatanPkpa $item) use ($agregatNilai): array {
            $agregat = $agregatNilai->get($item->id);
            $rataRata = [];
            foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $feature) {
                $rataRata[$feature] = $agregat !== null ? round((float) $agregat->{$feature}, 2) : null;
            }
            $ditentukan = (int) ($agregat?->jumlah_ditentukan ?? 0);
            $lulus = (int) ($agregat?->jumlah_lulus ?? 0);

            return [
                'angkatan' => $item->nama_angkatan,
                'peserta' => $item->peserta_count,
                'jumlah_penilaian' => (int) ($agregat?->jumlah_penilaian ?? 0),
                'rata_rata' => $rataRata,
                'nilai_akhir_rata' => $agregat !== null ? round((float) $agregat->nilai_akhir_rata, 2) : null,
                'lulus_aktual' => $lulus,
                'status_ditentukan' => $ditentukan,
                'persentase_kelulusan' => $ditentukan > 0 ? round($lulus / $ditentukan * 100, 2) : null,
            ];
        })->values()->all();

        $jumlahPenilaian = array_sum(array_column($tren, 'jumlah_penilaian'));
        $jumlahLulusAktual = array_sum(array_column($tren, 'lulus_aktual'));
        $jumlahStatusDitentukan = array_sum(array_column($tren, 'status_ditentukan'));
        $akademik = [
            'dinilai' => $jumlahPenilaian,
            'belum_dinilai' => $jumlahPeserta - $jumlahPenilaian,
            'status_ditentukan' => $jumlahStatusDitentukan,
            'lulus' => $jumlahLulusAktual,
            'tidak_lulus' => $jumlahStatusDitentukan - $jumlahLulusAktual,
            'belum_ditentukan' => $jumlahPenilaian - $jumlahStatusDitentukan,
        ];

        $pengujian = $this->rulesTesting($angkatanId, $angkatanTerpilih);
        $chartData = [
            'akademik' => [
                'labels' => array_column($tren, 'angkatan'),
                'values' => array_column($tren, 'nilai_akhir_rata'),
                'counts' => array_column($tren, 'jumlah_penilaian'),
            ],
            'aktual' => [
                'labels' => ['Lulus', 'Tidak Lulus', 'Belum Ditentukan', 'Belum dinilai'],
                'values' => [$akademik['lulus'], $akademik['tidak_lulus'], $akademik['belum_ditentukan'], $akademik['belum_dinilai']],
            ],
            'evaluasi' => [
                'labels' => array_keys($statusEvaluasi),
                'values' => array_values($statusEvaluasi),
            ],
        ];

        return view('dashboard', [
            'angkatan' => $angkatan, 'angkatanTerpilih' => $angkatanTerpilih, 'ringkasan' => $ringkasan, 'akademik' => $akademik,
            'tren' => $tren, 'features' => PenilaianPkpa::FEATURE_LABELS,
            'statusEvaluasi' => $statusEvaluasi, 'pengujian' => $pengujian, 'chartData' => $chartData,
            'riwayat' => (clone $evaluasiTerbaru)->with(['peserta.angkatan', 'versi', 'jejak'])
                ->orderByDesc('waktu_evaluasi')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /** @return Builder<HasilEvaluasi> */
    private function latestEvaluations(?int $angkatanId): Builder
    {
        return HasilEvaluasi::where('id', function (QueryBuilder $query): void {
            $query->select('terbaru.id')->from('hasil_evaluasi as terbaru')
                ->whereColumn('terbaru.peserta_id', 'hasil_evaluasi.peserta_id')
                ->orderByDesc('terbaru.waktu_evaluasi')->orderByDesc('terbaru.id')->limit(1);
        })->when($angkatanId !== null, fn (Builder $query): Builder => $query->whereHas('peserta', fn (Builder $query): Builder => $query->where('angkatan_id', $angkatanId)));
    }

    /**
     * Ukuran pengujian pada 3.7: kesesuaian = kasus sesuai / kasus dibandingkan dengan keputusan staf;
     * cakupan aturan = aturan unik yang dijalankan / seluruh aturan aktif versi aktif angkatan.
     *
     * @return array{dibandingkan: int, sesuai: int, kesesuaian: ?float, versi: ?string, aturan_aktif: int, aturan_dijalankan: list<string>, cakupan: ?float}
     */
    private function rulesTesting(?int $angkatanId, ?AngkatanPkpa $angkatan): array
    {
        $pasangan = $this->latestEvaluations($angkatanId)->with('peserta.penilaian')->get(['id', 'peserta_id', 'status', 'versi_id'])
            ->map(fn (HasilEvaluasi $hasil): ?string => AcademicReportService::kesesuaian($hasil->status, $hasil->peserta->penilaian?->status_aktual))
            ->filter();
        $sesuai = $pasangan->filter(fn (string $hasil): bool => $hasil === 'Sesuai')->count();
        $versi = $angkatan?->versiAturan()->where('status', 'aktif')->with('aturan')->first();
        $aktif = $versi?->aturan->where('aktif', true)->pluck('kode')->all() ?? [];
        $dijalankan = $versi ? JejakAturan::whereHas('hasil', fn (Builder $query): Builder => $query->where('versi_id', $versi->id))
            ->distinct()->orderBy('kode_aturan')->pluck('kode_aturan')->intersect($aktif)->values()->all() : [];

        return [
            'dibandingkan' => $pasangan->count(), 'sesuai' => $sesuai,
            'kesesuaian' => $pasangan->count() > 0 ? round($sesuai / $pasangan->count() * 100, 2) : null,
            'versi' => $versi?->kode_versi, 'aturan_aktif' => count($aktif), 'aturan_dijalankan' => $dijalankan,
            'cakupan' => count($aktif) > 0 ? round(count($dijalankan) / count($aktif) * 100, 2) : null,
        ];
    }
}
