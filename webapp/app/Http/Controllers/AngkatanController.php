<?php

namespace App\Http\Controllers;

use App\Http\Requests\AngkatanRequest;
use App\Models\AngkatanPkpa;
use App\Models\KurikulumPkpa;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AngkatanController extends Controller
{
    public function index(): View
    {
        return view('angkatan.index', ['angkatan' => AngkatanPkpa::with('kurikulum')->withCount('peserta')->latest('tanggal_mulai')->paginate(15)]);
    }

    public function create(): View
    {
        return view('angkatan.form', ['angkatan' => new AngkatanPkpa, 'kurikulum' => KurikulumPkpa::latest('id')->get()]);
    }

    public function store(AngkatanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($data): void {
            if (! empty($data['kurikulum_id'])) {
                $kurikulum = KurikulumPkpa::whereKey($data['kurikulum_id'])->lockForUpdate()->firstOrFail();
                $kurikulum->dikunci_pada ??= now();
                $kurikulum->save();
            }
            $angkatan = new AngkatanPkpa($data);
            if ($angkatan->status_angkatan === 'selesai' && $angkatan->kurikulum_id !== null) {
                $angkatan->kurikulum_dikunci_pada = now();
            }
            $angkatan->save();
        });

        return to_route('angkatan.index')->with('success', 'Angkatan berhasil ditambahkan.');
    }

    public function edit(AngkatanPkpa $angkatan): View
    {
        return view('angkatan.form', ['angkatan' => $angkatan, 'kurikulum' => KurikulumPkpa::latest('id')->get()]);
    }

    public function show(AngkatanPkpa $angkatan): View
    {
        return view('angkatan.show', ['angkatan' => $angkatan->load('kurikulum.materi')->loadCount('peserta')]);
    }

    public function update(AngkatanRequest $request, AngkatanPkpa $angkatan): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($angkatan, $data): void {
            if (! empty($data['kurikulum_id'])) {
                $kurikulum = KurikulumPkpa::whereKey($data['kurikulum_id'])->lockForUpdate()->firstOrFail();
                $kurikulum->dikunci_pada ??= now();
                $kurikulum->save();
            }
            $locked = AngkatanPkpa::whereKey($angkatan->id)->lockForUpdate()->firstOrFail();
            if (($locked->status_angkatan === 'selesai' || $locked->kurikulum_dikunci_pada !== null) && $locked->kurikulum_id !== null
                && array_key_exists('kurikulum_id', $data) && (int) $data['kurikulum_id'] !== (int) $locked->kurikulum_id) {
                throw ValidationException::withMessages(['kurikulum_id' => 'Kurikulum angkatan yang sudah selesai tidak dapat diganti.']);
            }
            $sudahSelesai = $locked->status_angkatan === 'selesai';
            $locked->fill($data);
            if (($sudahSelesai || $locked->status_angkatan === 'selesai') && $locked->kurikulum_id !== null) {
                $locked->kurikulum_dikunci_pada ??= now();
            }
            $locked->save();
        });

        return to_route('angkatan.index')->with('success', 'Angkatan berhasil diperbarui.');
    }

    public function destroy(AngkatanPkpa $angkatan): RedirectResponse
    {
        if ($angkatan->peserta()->exists()) {
            throw ValidationException::withMessages(['angkatan' => 'Angkatan yang masih memiliki peserta tidak dapat dihapus.']);
        }
        $angkatan->delete();

        return to_route('angkatan.index')->with('success', 'Angkatan berhasil dihapus.');
    }
}
