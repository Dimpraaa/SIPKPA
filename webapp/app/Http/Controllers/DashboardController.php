<?php

namespace App\Http\Controllers;

use App\Models\AngkatanPkpa;
use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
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

        $klasifikasiTerbaru = $this->klasifikasiTerbaru($angkatanId);
        $proporsi = (clone $klasifikasiTerbaru)->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')->pluck('jumlah', 'status');
        $jumlahPeserta = PesertaPkpa::when($angkatanId !== null, fn (Builder $query): Builder => $query->where('angkatan_id', $angkatanId))->count();
        $statusKlasifikasi = ['Lulus' => (int) ($proporsi['Lulus'] ?? 0), 'Tidak Lulus' => (int) ($proporsi['Tidak Lulus'] ?? 0)];
        $diklasifikasi = array_sum($statusKlasifikasi);
        $ringkasan = [
            'peserta' => $jumlahPeserta,
            'lulus' => $statusKlasifikasi['Lulus'],
            'tidak_lulus' => $statusKlasifikasi['Tidak Lulus'],
            'diklasifikasi' => $diklasifikasi,
            'belum_diklasifikasi' => $jumlahPeserta - $diklasifikasi,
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
                $rataRata[$feature] = $agregat?->{$feature} !== null ? round((float) $agregat->{$feature}, 2) : null;
            }
            $ditentukan = (int) ($agregat?->jumlah_ditentukan ?? 0);
            $lulus = (int) ($agregat?->jumlah_lulus ?? 0);

            return [
                'angkatan' => $item->nama_angkatan,
                'peserta' => $item->peserta_count,
                'jumlah_penilaian' => (int) ($agregat?->jumlah_penilaian ?? 0),
                'rata_rata' => $rataRata,
                'nilai_akhir_rata' => $agregat?->nilai_akhir_rata !== null ? round((float) $agregat->nilai_akhir_rata, 2) : null,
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
            'klasifikasi' => [
                'labels' => array_keys($statusKlasifikasi),
                'values' => array_values($statusKlasifikasi),
            ],
        ];

        return view('dashboard', [
            'angkatan' => $angkatan, 'angkatanTerpilih' => $angkatanTerpilih, 'ringkasan' => $ringkasan, 'akademik' => $akademik,
            'tren' => $tren, 'features' => PenilaianPkpa::FEATURE_LABELS,
            'statusKlasifikasi' => $statusKlasifikasi, 'modelAktif' => ModelKlasifikasi::yangAktif(), 'chartData' => $chartData,
            'riwayat' => (clone $klasifikasiTerbaru)->select(HasilKlasifikasi::KOLOM_RINGKAS)->with(['peserta.angkatan', 'model:id,nama_model'])
                ->orderByDesc('waktu_klasifikasi')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /** @return Builder<HasilKlasifikasi> */
    private function klasifikasiTerbaru(?int $angkatanId): Builder
    {
        return HasilKlasifikasi::where('hasil_klasifikasi.id', function (QueryBuilder $query): void {
            $query->select('terbaru.id')->from('hasil_klasifikasi as terbaru')
                ->whereColumn('terbaru.peserta_id', 'hasil_klasifikasi.peserta_id')
                ->orderByDesc('terbaru.waktu_klasifikasi')->orderByDesc('terbaru.id')->limit(1);
        })->when($angkatanId !== null, fn (Builder $query): Builder => $query->whereRelation('peserta', 'angkatan_id', $angkatanId));
    }
}
