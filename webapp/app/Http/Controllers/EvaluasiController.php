<?php

namespace App\Http\Controllers;

use App\Models\AngkatanPkpa;
use App\Models\HasilEvaluasi;
use App\Models\PesertaPkpa;
use App\Services\EvaluasiKelulusanService;
use App\Services\ForwardChainingEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EvaluasiController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'angkatan_id' => ['nullable', 'integer', 'exists:angkatan_pkpa,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', ForwardChainingEngine::STATUS)],
        ]);

        $riwayat = HasilEvaluasi::with(['peserta.angkatan', 'versi', 'petugas', 'jejak.aturan'])
            ->when($filters['angkatan_id'] ?? null, fn ($query, $id) => $query->whereHas('peserta', fn ($query) => $query->where('angkatan_id', $id)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->whereHas('peserta', fn ($query) => $query->where(fn ($query) => $query->where('nama_lengkap', 'like', '%'.$q.'%')->orWhere('nomor_peserta', 'like', '%'.$q.'%'))))
            ->latest('waktu_evaluasi')->latest('id')->paginate(20)->withQueryString();

        return view('evaluasi.index', [
            'angkatan' => AngkatanPkpa::with('versiAturanAktif')->withCount('peserta')->orderByDesc('tanggal_mulai')->get(),
            'riwayat' => $riwayat, 'statusList' => ForwardChainingEngine::STATUS,
        ]);
    }

    public function peserta(Request $request, PesertaPkpa $peserta, EvaluasiKelulusanService $service): RedirectResponse
    {
        $hasil = $service->evaluasi(collect([$peserta]), $request->user()->id)->first();

        return to_route('peserta.show', $peserta)->with('success', 'Evaluasi Forward Chaining disimpan: '.$hasil->status.' (jejak '.$hasil->load('jejak')->ringkasanJejak().').');
    }

    public function angkatan(Request $request, AngkatanPkpa $angkatan, EvaluasiKelulusanService $service): RedirectResponse
    {
        $peserta = $angkatan->peserta()->orderBy('id')->get();
        if ($peserta->isEmpty()) {
            throw ValidationException::withMessages(['angkatan' => 'Angkatan belum mempunyai peserta untuk dievaluasi.']);
        }
        $hasil = $service->evaluasi($peserta, $request->user()->id);
        $ringkasan = $hasil->countBy('status')->map(fn (int $jumlah, string $status): string => $status.' '.$jumlah)->implode(', ');

        return to_route('evaluasi.index', ['angkatan_id' => $angkatan->id])->with('success', 'Evaluasi '.$hasil->count().' peserta disimpan ('.$ringkasan.').');
    }
}
