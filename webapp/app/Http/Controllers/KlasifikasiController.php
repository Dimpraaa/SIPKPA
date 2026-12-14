<?php

namespace App\Http\Controllers;

use App\Models\AngkatanPkpa;
use App\Models\DataModel;
use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Services\AcademicReportService;
use App\Services\KlasifikasiService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class KlasifikasiController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'angkatan_id' => ['nullable', 'integer', 'exists:angkatan_pkpa,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', HasilKlasifikasi::STATUS)],
        ]);

        $riwayat = HasilKlasifikasi::select(HasilKlasifikasi::KOLOM_RINGKAS)->with(['peserta.angkatan', 'model:id,nama_model', 'petugas'])
            ->when($filters['angkatan_id'] ?? null, fn ($query, $id) => $query->whereHas('peserta', fn ($query) => $query->where('angkatan_id', $id)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->whereHas('peserta', fn ($query) => $query->where(fn ($query) => $query->where('nama_lengkap', 'like', '%'.$q.'%')->orWhere('nomor_peserta', 'like', '%'.$q.'%'))))
            ->latest('waktu_klasifikasi')->latest('id')->paginate(20)->withQueryString();

        return view('klasifikasi.index', [
            'angkatan' => AngkatanPkpa::withCount(['peserta', 'peserta as peserta_lengkap_count' => fn ($query) => $query->whereHas('penilaian', fn ($query) => $query->whereNotNull(array_keys(PenilaianPkpa::FEATURE_LABELS)))])->orderByDesc('tanggal_mulai')->get(),
            'riwayat' => $riwayat, 'modelAktif' => ModelKlasifikasi::yangAktif(),
            'dataLatih' => DataModel::where('bagian', 'latih')->whereIn('model_id', $riwayat->pluck('model_id')->unique())->whereIn('peserta_id', $riwayat->pluck('peserta_id')->unique())
                ->get(['model_id', 'peserta_id'])->map(fn (DataModel $data): string => $data->model_id.'-'.$data->peserta_id),
        ]);
    }

    public function show(HasilKlasifikasi $hasil): View
    {
        $hasil->load(['peserta.angkatan.kurikulum.materi', 'peserta.penilaian', 'model', 'petugas']);

        return view('klasifikasi.show', [
            'hasil' => $hasil, 'features' => PenilaianPkpa::FEATURE_LABELS,
            'standards' => AcademicReportService::standardsFor($hasil->peserta),
            'jumlahPeluang' => array_sum(array_column($hasil->rincian_pohon, 'peluang_lulus')),
            'pohonLulus' => count(array_filter($hasil->rincian_pohon, fn (array $pohon): bool => $pohon['kelas'] === 'Lulus')),
            'bagianData' => DataModel::where('model_id', $hasil->model_id)->where('peserta_id', $hasil->peserta_id)->value('bagian'),
        ]);
    }

    public function peserta(Request $request, PesertaPkpa $peserta, KlasifikasiService $service): RedirectResponse
    {
        $kosong = KlasifikasiService::nilaiKosong($peserta->penilaian);
        if ($kosong !== []) {
            throw ValidationException::withMessages(['klasifikasi' => 'Nilai belum lengkap: '.implode(', ', $kosong).'. Lengkapi nilainya sebelum menjalankan klasifikasi.']);
        }
        $service->klasifikasikan(collect([$peserta]), $request->user()->id);

        return to_route('peserta.show', $peserta)->with('success', 'Hasil klasifikasi disimpan: '.$peserta->klasifikasiTerbaru()->first()->status.'.');
    }

    public function angkatan(Request $request, AngkatanPkpa $angkatan, KlasifikasiService $service): RedirectResponse
    {
        if ($angkatan->status_angkatan !== 'berjalan') {
            throw ValidationException::withMessages(['klasifikasi' => 'Klasifikasi satu angkatan hanya tersedia untuk angkatan yang masih berjalan. Untuk angkatan selesai, jalankan dari halaman peserta.']);
        }
        $hasil = $service->klasifikasikan($angkatan->peserta()->with('penilaian')->orderBy('id')->get(), $request->user()->id);
        $pesan = ($hasil['Lulus'] + $hasil['Tidak Lulus']).' peserta selesai diklasifikasi: '.$hasil['Lulus'].' Lulus dan '.$hasil['Tidak Lulus'].' Tidak Lulus.';
        if ($hasil['dilewati'] !== []) {
            $pesan .= ' '.count($hasil['dilewati']).' peserta dilewati karena nilainya belum lengkap: '.implode(', ', $hasil['dilewati']).'.';
        }

        return to_route('klasifikasi.index', ['angkatan_id' => $angkatan->id])->with('success', $pesan);
    }
}
