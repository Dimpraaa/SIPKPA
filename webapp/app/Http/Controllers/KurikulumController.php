<?php

namespace App\Http\Controllers;

use App\Http\Requests\KurikulumRequest;
use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KurikulumController extends Controller
{
    public function index(): View
    {
        return view('kurikulum.index', ['kurikulum' => KurikulumPkpa::withCount(['materi', 'angkatan'])
            ->withSum('materi', 'jumlah_sesi')->latest('id')->paginate(15)]);
    }

    public function create(Request $request): View
    {
        $request->validate(['salin' => ['nullable', 'integer', 'min:1']]);
        $sumber = $request->filled('salin') ? KurikulumPkpa::with('materi')->findOrFail($request->integer('salin')) : null;

        return view('kurikulum.form', [
            'kurikulum' => new KurikulumPkpa(['nama' => $sumber?->nama ?? 'Kurikulum PKPA Propindo']),
            'materi' => $sumber?->materi->toArray() ?? [], 'kelompok' => MateriKurikulum::KELOMPOK,
        ]);
    }

    public function store(KurikulumRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $kurikulum = DB::transaction(function () use ($data): KurikulumPkpa {
            $kurikulum = KurikulumPkpa::create(['nama' => $data['nama'], 'versi' => $data['versi']]);
            $kurikulum->materi()->createMany($data['materi']);

            return $kurikulum;
        });

        return to_route('kurikulum.show', $kurikulum)->with('success', 'Kurikulum berhasil ditambahkan.');
    }

    public function show(KurikulumPkpa $kurikulum): View
    {
        return view('kurikulum.show', ['kurikulum' => $kurikulum->load('materi')->loadCount('angkatan')]);
    }

    public function edit(KurikulumPkpa $kurikulum): View|RedirectResponse
    {
        if ($kurikulum->dikunci_pada !== null || $kurikulum->angkatan()->exists()) {
            return to_route('kurikulum.show', $kurikulum)->with('success', 'Kurikulum sudah digunakan. Buat versi baru untuk mengubah materi.');
        }

        return view('kurikulum.form', ['kurikulum' => $kurikulum, 'materi' => $kurikulum->materi->toArray(), 'kelompok' => MateriKurikulum::KELOMPOK]);
    }

    public function update(KurikulumRequest $request, KurikulumPkpa $kurikulum): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($kurikulum, $data): void {
            $locked = KurikulumPkpa::whereKey($kurikulum->id)->lockForUpdate()->firstOrFail();
            $this->ensureUnused($locked);
            $locked->update(['nama' => $data['nama'], 'versi' => $data['versi']]);
            $locked->materi()->delete();
            $locked->materi()->createMany($data['materi']);
        });

        return to_route('kurikulum.show', $kurikulum)->with('success', 'Kurikulum berhasil diperbarui.');
    }

    public function destroy(KurikulumPkpa $kurikulum): RedirectResponse
    {
        DB::transaction(function () use ($kurikulum): void {
            $locked = KurikulumPkpa::whereKey($kurikulum->id)->lockForUpdate()->firstOrFail();
            $this->ensureUnused($locked);
            $locked->delete();
        });

        return to_route('kurikulum.index')->with('success', 'Kurikulum berhasil dihapus.');
    }

    private function ensureUnused(KurikulumPkpa $kurikulum): void
    {
        if ($kurikulum->dikunci_pada !== null || $kurikulum->angkatan()->exists()) {
            throw ValidationException::withMessages(['kurikulum' => 'Kurikulum sudah digunakan angkatan. Buat versi baru agar riwayat tetap terjaga.']);
        }
    }
}
