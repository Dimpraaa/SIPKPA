<?php

namespace App\Http\Controllers;

use App\Http\Requests\AturanEvaluasiRequest;
use App\Models\AngkatanPkpa;
use App\Models\AturanEvaluasi;
use App\Models\VersiAturan;
use App\Services\EvaluasiKelulusanService;
use App\Services\ForwardChainingEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan basis aturan IF-THEN per angkatan oleh staf: melihat, menambah, mengubah, menonaktifkan,
 * dan membuat versi baru tanpa mengubah kode. Versi yang sudah dipakai evaluasi dikunci.
 */
class AturanEvaluasiController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'angkatan_id' => ['nullable', 'integer', 'exists:angkatan_pkpa,id'],
            'versi_id' => ['nullable', 'integer', 'exists:versi_aturan,id'],
        ]);
        $angkatan = AngkatanPkpa::with('versiAturanAktif')->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $selected = isset($filters['angkatan_id'])
            ? $angkatan->firstWhere('id', (int) $filters['angkatan_id'])
            : ($angkatan->firstWhere('status_angkatan', 'berjalan') ?? $angkatan->first());
        $versiList = $selected ? $selected->versiAturan()->withCount('hasilEvaluasi')->with('pembuat')->get() : collect();
        $versi = isset($filters['versi_id'])
            ? $versiList->firstWhere('id', (int) $filters['versi_id'])
            : ($versiList->firstWhere('status', 'aktif') ?? $versiList->first());
        $versi?->load('aturan');
        $aturan = $versi?->aturan->map(fn (AturanEvaluasi $item): array => $item->toRule())->all();

        return view('aturan.index', [
            'angkatan' => $angkatan, 'selected' => $selected, 'versiList' => $versiList, 'versi' => $versi,
            'masalah' => $versi ? ForwardChainingEngine::periksaAturan($aturan) : [],
            'terkunci' => $versi !== null && $versi->hasil_evaluasi_count > 0,
        ]);
    }

    public function storeVersi(Request $request, AngkatanPkpa $angkatan, EvaluasiKelulusanService $service): RedirectResponse
    {
        $data = $request->validate([
            'kode_versi' => ['required', 'string', 'max:40', Rule::unique('versi_aturan')->where('angkatan_id', $angkatan->id)],
            'sumber_versi' => ['required', 'in:default,salin'],
            'salin_dari' => ['nullable', 'required_if:sumber_versi,salin', 'integer', Rule::exists('versi_aturan', 'id')->where('angkatan_id', $angkatan->id)],
            'sumber_asumsi' => ['nullable', 'string', 'max:1000'],
        ]);
        $versi = DB::transaction(function () use ($data, $angkatan, $request): VersiAturan {
            $versi = $angkatan->versiAturan()->create([
                'kode_versi' => $data['kode_versi'], 'status' => 'draf', 'dibuat_oleh' => $request->user()->id,
                'sumber_asumsi' => $data['sumber_asumsi'] ?? null,
            ]);
            $sumber = $data['sumber_versi'] === 'salin'
                ? VersiAturan::findOrFail($data['salin_dari'])->aturan->map(fn (AturanEvaluasi $item): array => $item->only(['kode', 'kondisi', 'hasil_fakta', 'hasil_nilai', 'keterangan', 'prioritas', 'aktif', 'sumber']))->all()
                : array_map(fn (array $item): array => [...$item, 'aktif' => true], ForwardChainingEngine::aturanDefault());
            foreach ($sumber as $item) {
                $versi->aturan()->create($item);
            }
            if ($versi->sumber_asumsi === null) {
                $versi->update(['sumber_asumsi' => $data['sumber_versi'] === 'default'
                    ? EvaluasiKelulusanService::KETERANGAN_VERSI_DEFAULT
                    : 'Salinan aturan '.VersiAturan::findOrFail($data['salin_dari'])->kode_versi.'.']);
            }

            return $versi;
        });

        return to_route('aturan.index', ['angkatan_id' => $angkatan->id, 'versi_id' => $versi->id])
            ->with('success', $versi->kode_versi.' dibuat sebagai draf. Periksa aturannya, lalu aktifkan.');
    }

    public function activateVersi(VersiAturan $versi): RedirectResponse
    {
        DB::transaction(function () use ($versi): void {
            VersiAturan::where('angkatan_id', $versi->angkatan_id)->whereKeyNot($versi->id)->where('status', 'aktif')->update(['status' => 'arsip']);
            $versi->update(['status' => 'aktif']);
        });

        return to_route('aturan.index', ['angkatan_id' => $versi->angkatan_id, 'versi_id' => $versi->id])
            ->with('success', $versi->kode_versi.' kini dipakai untuk evaluasi angkatan ini. Jalankan evaluasi ulang di menu Evaluasi Kelulusan.');
    }

    public function create(VersiAturan $versi): View
    {
        $this->pastikanDapatDiubah($versi);

        return $this->form($versi, new AturanEvaluasi(['prioritas' => ($versi->aturan()->max('prioritas') ?? 0) + 1, 'aktif' => true, 'hasil_fakta' => 'status', 'kondisi' => ['logika' => 'semua', 'syarat' => []]]));
    }

    public function store(AturanEvaluasiRequest $request, VersiAturan $versi): RedirectResponse
    {
        $this->pastikanDapatDiubah($versi);
        $aturan = $versi->aturan()->create($request->dataAturan());

        return $this->kembali($versi, 'Aturan '.$aturan->kode.' ditambahkan.');
    }

    public function edit(AturanEvaluasi $aturan): View
    {
        $this->pastikanDapatDiubah($aturan->versi);

        return $this->form($aturan->versi, $aturan);
    }

    public function update(AturanEvaluasiRequest $request, AturanEvaluasi $aturan): RedirectResponse
    {
        $this->pastikanDapatDiubah($aturan->versi);
        $aturan->update($request->dataAturan());

        return $this->kembali($aturan->versi, 'Aturan '.$aturan->kode.' diperbarui.');
    }

    public function toggle(AturanEvaluasi $aturan): RedirectResponse
    {
        $this->pastikanDapatDiubah($aturan->versi);
        $aturan->update(['aktif' => ! $aturan->aktif]);

        return $this->kembali($aturan->versi, 'Aturan '.$aturan->kode.($aturan->aktif ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    private function form(VersiAturan $versi, AturanEvaluasi $aturan): View
    {
        $faktaAntara = $versi->aturan->pluck('hasil_fakta')->reject(fn (string $fakta): bool => $fakta === 'status')->unique()
            ->mapWithKeys(fn (string $fakta): array => [$fakta => ForwardChainingEngine::labelFakta($fakta)])->all();

        $fakta = [...ForwardChainingEngine::FAKTA_ANGKA, ...ForwardChainingEngine::FAKTA_SISTEM, ...ForwardChainingEngine::faktaAntara(), ...$faktaAntara];

        return view('aturan.form', [
            'versi' => $versi->load('angkatan'), 'aturan' => $aturan, 'fakta' => $fakta,
            // Kalimat syarat untuk pratinjau kondisi di peramban: [label saat "ya", label saat "tidak"].
            'labelPratinjau' => [
                'fakta' => collect($fakta)->keys()->mapWithKeys(fn (string $key): array => [$key => [ForwardChainingEngine::labelFakta($key), ForwardChainingEngine::labelFakta($key, false)]])->all(),
                'operator' => ForwardChainingEngine::OPERATOR, 'tanpaPembanding' => ForwardChainingEngine::OPERATOR_TANPA_PEMBANDING,
            ],
            'pembanding' => ForwardChainingEngine::FAKTA_ANGKA,
            'operator' => ForwardChainingEngine::OPERATOR, 'status' => ForwardChainingEngine::STATUS,
        ]);
    }

    private function kembali(VersiAturan $versi, string $pesan): RedirectResponse
    {
        return to_route('aturan.index', ['angkatan_id' => $versi->angkatan_id, 'versi_id' => $versi->id])->with('success', $pesan);
    }

    private function pastikanDapatDiubah(VersiAturan $versi): void
    {
        if ($versi->terkunci()) {
            throw ValidationException::withMessages(['versi' => $versi->kode_versi.' sudah dipakai evaluasi sehingga dikunci. Buat versi baru untuk mengubah aturan.']);
        }
    }
}
