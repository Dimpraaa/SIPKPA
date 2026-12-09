<x-layout :title="$aturan->exists ? 'Ubah Aturan '.$aturan->kode : 'Tambah Aturan'" :description="$versi->angkatan->nama_angkatan.' · '.$versi->kode_versi">
    <x-slot:actions><a class="btn-secondary" href="{{ route('aturan.index', ['angkatan_id' => $versi->angkatan_id, 'versi_id' => $versi->id]) }}"><x-icon name="chevron-left" /> Daftar aturan</a></x-slot:actions>
    @php
        $syaratTersimpan = old('syarat', $aturan->kondisi['syarat'] ?? []);
        $jumlahBaris = min(6, max(4, count($syaratTersimpan) + 1));
        $kondisiPratinjau = [
            'logika' => old('logika', $aturan->kondisi['logika'] ?? 'semua'),
            'syarat' => collect($syaratTersimpan)->filter(fn ($baris): bool => filled($baris['fakta'] ?? null))
                ->map(fn (array $baris): array => array_filter($baris, fn ($nilai): bool => filled($nilai)))->values()->all(),
        ];
    @endphp
    <form data-aturan-form method="POST" action="{{ $aturan->exists ? route('aturan.update', $aturan) : route('aturan.store', $versi) }}" class="grid gap-6">
        @csrf
        @if ($aturan->exists) @method('PUT') @endif

        <section class="panel form-section p-6 sm:p-8">
            <div class="form-section-heading"><div><p class="eyebrow">01 / Identitas aturan</p><h2 class="mt-1">Kode dan prioritas</h2><p>Prioritas 1 adalah yang tertinggi. Setiap aturan aktif harus mempunyai prioritas berbeda; prioritas ganda membuat evaluasi ditunda (R1).</p></div></div>
            <div class="grid gap-6 md:grid-cols-3">
                <x-field name="kode" label="Kode aturan" :value="$aturan->kode" maxlength="20" placeholder="R7" />
                <x-field name="prioritas" label="Prioritas" type="number" :value="$aturan->prioritas" min="1" max="999" step="1" />
                <div>
                    <span class="label">Status</span>
                    <input type="hidden" name="aktif" value="0">
                    <label class="mt-3 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="aktif" value="1" @checked(old('aktif', $aturan->aktif))> Aturan aktif</label>
                </div>
            </div>
        </section>

        <section class="panel p-6 sm:p-8">
            <div class="form-section-heading"><div><p class="eyebrow">02 / Kondisi (IF)</p><h2 class="mt-1">Syarat yang dicocokkan dengan fakta</h2><p>Baris tanpa fakta diabaikan. Pembanding dapat berupa angka atau fakta lain (mis. KKM Kode Etik dari kurikulum angkatan).</p></div></div>
            <div class="mb-5 max-w-sm">
                <label class="label" for="logika">Gabungan syarat</label>
                <select class="input" id="logika" name="logika">
                    <option value="semua" @selected(old('logika', $aturan->kondisi['logika'] ?? 'semua') === 'semua')>Semua syarat terpenuhi (DAN)</option>
                    <option value="salah_satu" @selected(old('logika', $aturan->kondisi['logika'] ?? '') === 'salah_satu')>Salah satu syarat terpenuhi (ATAU)</option>
                </select>
            </div>
            <div class="overflow-x-auto" role="region" aria-label="Syarat kondisi aturan" tabindex="0">
                <table class="w-full">
                    <thead><tr><th scope="col">#</th><th scope="col">Fakta</th><th scope="col">Operator</th><th scope="col">Angka</th><th scope="col">atau fakta pembanding</th></tr></thead>
                    <tbody>
                        @for ($i = 0; $i < $jumlahBaris; $i++)
                            @php($baris = $syaratTersimpan[$i] ?? [])
                            <tr>
                                <td class="tabular-nums">{{ $i + 1 }}</td>
                                <td><select class="input" name="syarat[{{ $i }}][fakta]" aria-label="Fakta syarat {{ $i + 1 }}"><option value="">—</option>@foreach ($fakta as $key => $label)<option value="{{ $key }}" @selected(($baris['fakta'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></td>
                                <td><select class="input" name="syarat[{{ $i }}][operator]" aria-label="Operator syarat {{ $i + 1 }}">@foreach ($operator as $key => $label)<option value="{{ $key }}" @selected(($baris['operator'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></td>
                                <td><input class="input w-28 text-right tabular-nums" type="number" step="0.01" min="0" max="100" name="syarat[{{ $i }}][nilai]" value="{{ $baris['nilai'] ?? '' }}" aria-label="Angka pembanding syarat {{ $i + 1 }}"></td>
                                <td><select class="input" name="syarat[{{ $i }}][fakta_pembanding]" aria-label="Fakta pembanding syarat {{ $i + 1 }}"><option value="">—</option>@foreach ($pembanding as $key => $label)<option value="{{ $key }}" @selected(($baris['fakta_pembanding'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            <div class="kondisi-pratinjau" aria-live="polite">
                <p class="label">Pratinjau kondisi</p>
                <div data-kondisi-pratinjau data-label='@json($labelPratinjau)'>
                    @if ($kondisiPratinjau['syarat'])<x-kondisi-aturan :kondisi="$kondisiPratinjau" />@else<span class="text-slate-600">Belum ada syarat.</span>@endif
                </div>
            </div>
        </section>

        <section class="panel p-6 sm:p-8">
            <div class="form-section-heading"><div><p class="eyebrow">03 / Hasil (THEN)</p><h2 class="mt-1">Fakta baru yang ditambahkan</h2><p>Fakta <code>status</code> adalah kesimpulan dan menghentikan inferensi. Nama fakta lain (huruf kecil, mis. <code>kehadiran_memenuhi</code>) menjadi fakta antara untuk siklus berikutnya.</p></div></div>
            <div class="grid gap-6 md:grid-cols-2">
                <x-field name="hasil_fakta" label="Nama fakta hasil" :value="$aturan->hasil_fakta" maxlength="40" />
                <div>
                    <x-field name="hasil_nilai" label="Nilai hasil" :value="$aturan->hasil_nilai" maxlength="60" list="status-kesimpulan" />
                    <datalist id="status-kesimpulan">@foreach ($status as $item)<option value="{{ $item }}">@endforeach<option value="benar"></datalist>
                    <p class="mt-1 text-xs text-slate-600">Untuk status: {{ implode(', ', $status) }}.</p>
                </div>
                <div class="md:col-span-2"><x-field name="keterangan" label="Alasan yang ditampilkan" :value="$aturan->keterangan" maxlength="255" /></div>
                <div class="md:col-span-2"><x-field name="sumber" label="Sumber aturan" :value="$aturan->sumber" maxlength="255" :required="false" /></div>
            </div>
        </section>
        <div class="form-actions">
            <button class="btn" type="submit">Simpan aturan</button>
            <a class="btn-secondary" href="{{ route('aturan.index', ['angkatan_id' => $versi->angkatan_id, 'versi_id' => $versi->id]) }}">Batal</a>
        </div>
    </form>
</x-layout>
