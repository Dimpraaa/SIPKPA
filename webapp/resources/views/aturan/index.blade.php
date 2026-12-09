<x-layout title="Aturan Evaluasi" description="Basis aturan IF-THEN Forward Chaining per angkatan: prioritas, status aktif, sumber, dan versi.">
    @php($isAdmin = auth()->user()->role === 'admin_akademik')

    <form method="GET" action="{{ route('aturan.index') }}" class="filter-bar mb-6">
        <div class="min-w-56">
            <label for="angkatan_id" class="label">Angkatan</label>
            <select class="input" name="angkatan_id" id="angkatan_id">
                @foreach ($angkatan as $item)
                    <option value="{{ $item->id }}" @selected($selected?->id === $item->id)>{{ $item->nama_angkatan }}{{ $item->versiAturanAktif ? ' · '.$item->versiAturanAktif->kode_versi : ' · belum ada aturan aktif' }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn-secondary" type="submit">Tampilkan</button>
    </form>

    @if (! $selected)
        <div class="panel empty">Belum ada angkatan. Tambahkan angkatan terlebih dahulu.</div>
    @else
        <section class="panel mb-6 overflow-hidden" aria-labelledby="versi-title">
            <div class="table-heading">
                <div><p class="eyebrow">{{ $selected->nama_angkatan }}</p><h2 id="versi-title" class="section-title mt-1">Versi aturan</h2><p>Hanya satu versi aktif per angkatan. Versi yang sudah dipakai evaluasi dikunci; perubahan aturan dicatat sebagai versi baru.</p></div>
            </div>
            <div class="overflow-x-auto" role="region" aria-label="Daftar versi aturan" tabindex="0">
                <table class="w-full">
                    <thead class="bg-slate-50"><tr><th scope="col">Versi</th><th scope="col">Status</th><th scope="col">Keterangan</th><th scope="col" class="text-right">Dipakai evaluasi</th><th scope="col" class="text-right">Tindakan</th></tr></thead>
                    <tbody>
                        @forelse ($versiList as $item)
                            <tr @class(['model-comparison-active' => $versi?->id === $item->id])>
                                <td class="whitespace-nowrap font-semibold"><a class="link" href="{{ route('aturan.index', ['angkatan_id' => $selected->id, 'versi_id' => $item->id]) }}">{{ $item->kode_versi }}</a><p class="mt-1 text-xs font-normal text-slate-500 tabular-nums">{{ $item->created_at->format('d/m/Y H:i') }}{{ $item->pembuat ? ' · '.$item->pembuat->nama_lengkap : '' }}</p></td>
                                <td><x-status :value="$item->status" :compact="true" /></td>
                                <td class="max-w-md text-xs leading-5 text-slate-600">{{ $item->sumber_asumsi ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $item->hasil_evaluasi_count }}</td>
                                <td class="text-right">
                                    @if ($isAdmin && $item->status !== 'aktif')
                                        <form method="POST" action="{{ route('versi-aturan.activate', $item) }}" data-confirm="Aktifkan {{ $item->kode_versi }}? Versi aktif sebelumnya menjadi arsip.">
                                            @csrf @method('PATCH')
                                            <button class="btn-secondary" type="submit">Aktifkan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="empty">Aturan angkatan belum tersedia. Evaluasi peserta angkatan ini akan ditunda oleh R1 sampai staf membuat dan mengaktifkan versi aturan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($isAdmin)
                <details class="comparison-details" @if ($versiList->isEmpty()) open @endif>
                    <summary>Buat versi baru</summary>
                    <form method="POST" action="{{ route('versi-aturan.store', $selected) }}" class="grid gap-4 p-5 md:grid-cols-2">
                        @csrf
                        <x-field name="kode_versi" label="Nama versi" :value="'Versi '.($versiList->count() + 1)" maxlength="40" />
                        <div>
                            <label class="label" for="sumber_versi">Isi awal</label>
                            <select class="input" id="sumber_versi" name="sumber_versi">
                                @if ($versi)<option value="salin" selected>Salin aturan {{ $versi->kode_versi }}</option>@endif
                                <option value="default">Aturan default (R1–R17)</option>
                            </select>
                            @if ($versi)<input type="hidden" name="salin_dari" value="{{ $versi->id }}">@endif
                        </div>
                        <div class="md:col-span-2">
                            <label class="label" for="sumber_asumsi">Keterangan versi</label>
                            <textarea class="input min-h-20" id="sumber_asumsi" name="sumber_asumsi" maxlength="1000" placeholder="Contoh: Penyesuaian batas kehadiran mulai angkatan ini.">{{ old('sumber_asumsi') }}</textarea>
                        </div>
                        <div><button class="btn" type="submit"><x-icon name="plus" /> Buat versi (draf)</button></div>
                    </form>
                </details>
            @endif
        </section>

        @if ($versi)
            @if ($masalah)
                <div role="alert" class="mb-6 border-l-2 border-amber-600 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                    <p class="font-bold">Konfigurasi bermasalah · evaluasi akan ditunda (R1)</p>
                    <ul class="mt-2 list-inside list-disc space-y-1">@foreach ($masalah as $item)<li>{{ $item }}</li>@endforeach</ul>
                </div>
            @endif
            @php($kkmDefault = \App\Services\EvaluasiKelulusanService::kkmDefault($selected->kurikulum))
            @if ($kkmDefault)
                <p class="context-note mb-6">KKM default {{ \App\Models\MateriKurikulum::KKM_DEFAULT }} dipakai untuk {{ implode(', ', array_map(fn (string $fakta): string => \Illuminate\Support\Str::after(\App\Services\ForwardChainingEngine::labelFakta($fakta), 'KKM '), $kkmDefault)) }} karena komponen tersebut belum dipetakan pada kurikulum {{ $selected->kurikulum?->versi ?? 'angkatan' }}.</p>
            @endif
            @if ($terkunci)
                <p class="context-note mb-6">{{ $versi->kode_versi }} sudah dipakai evaluasi sehingga dikunci agar hasil lama tetap dapat diperiksa. Buat versi baru untuk mengubah aturan.</p>
            @endif

            <section class="panel overflow-hidden" aria-labelledby="aturan-title">
                <div class="table-heading">
                    <div><p class="eyebrow">{{ $versi->kode_versi }} · {{ ucfirst($versi->status) }}</p><h2 id="aturan-title" class="section-title mt-1">Basis aturan IF-THEN</h2><p>Diurutkan dari prioritas tertinggi (angka terkecil). Jika beberapa aturan terpenuhi pada satu siklus, aturan dengan prioritas tertinggi dijalankan.</p></div>
                    @if ($isAdmin && ! $terkunci)<a class="btn" href="{{ route('aturan.create', $versi) }}"><x-icon name="plus" /> Tambah aturan</a>@endif
                </div>
                <div class="overflow-x-auto" role="region" aria-label="Tabel aturan evaluasi" tabindex="0">
                    <table class="w-full" data-aturan-table>
                        <thead class="bg-slate-50"><tr><th scope="col" class="text-right">Prioritas</th><th scope="col">Kode</th><th scope="col">Kondisi (IF)</th><th scope="col">Hasil (THEN)</th><th scope="col">Status</th><th scope="col">Sumber</th>@if ($isAdmin && ! $terkunci)<th scope="col" class="text-right">Tindakan</th>@endif</tr></thead>
                        <tbody>
                            @forelse ($versi->aturan as $item)
                                <tr @class(['opacity-60' => ! $item->aktif])>
                                    <td class="text-right font-semibold tabular-nums">{{ $item->prioritas }}</td>
                                    <td class="whitespace-nowrap font-semibold">{{ $item->kode }}</td>
                                    <td class="min-w-72 text-sm leading-6">{{ \App\Services\ForwardChainingEngine::uraikanKondisi($item->kondisi) }}</td>
                                    <td class="min-w-64 text-sm leading-6">
                                        @if ($item->hasil_fakta === 'status')<x-status :value="$item->hasil_nilai" :compact="true" />@else<span class="font-semibold">{{ \App\Services\ForwardChainingEngine::uraikanHasil($item->hasil_fakta, $item->hasil_nilai) }}</span>@endif
                                        @if ($item->hasil_fakta === 'status' || $item->keterangan !== \App\Services\ForwardChainingEngine::uraikanHasil($item->hasil_fakta, $item->hasil_nilai).'.')<p class="mt-1 text-xs text-slate-600">{{ $item->keterangan }}</p>@endif
                                    </td>
                                    <td><x-status :value="$item->aktif ? 'Aktif' : 'Nonaktif'" :compact="true" /></td>
                                    <td class="max-w-xs text-xs leading-5 text-slate-600">{{ $item->sumber ?? '—' }}</td>
                                    @if ($isAdmin && ! $terkunci)
                                        <td class="whitespace-nowrap text-right">
                                            <div class="flex justify-end gap-2">
                                                <a class="btn-secondary" href="{{ route('aturan.edit', $item) }}">Ubah</a>
                                                <form method="POST" action="{{ route('aturan.toggle', $item) }}">
                                                    @csrf @method('PATCH')
                                                    <button class="btn-secondary" type="submit">{{ $item->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="7" class="empty">Versi ini belum mempunyai aturan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            <p class="chart-note mt-4">Fakta yang tersedia: kehadiran dan nilai setiap komponen dari penilaian peserta, KKM komponen dari kurikulum angkatan, serta hasil pemeriksaan sistem (aturan bermasalah, masukan tidak valid). Aturan dapat menambahkan fakta antara yang dipakai aturan lain pada siklus berikutnya. Perubahan aturan dilakukan melalui versi baru, lalu evaluasi dijalankan ulang.</p>
        @endif
    @endif
</x-layout>
