<x-layout :title="$kurikulum->exists ? 'Ubah Kurikulum' : 'Tambah Kurikulum'" description="Susun kelompok, urutan materi, jumlah sesi, dan KKM dalam satu versi kurikulum.">
    <x-slot:actions><a class="btn-secondary" href="{{ route('kurikulum.index') }}"><x-icon name="chevron-left" /> Daftar kurikulum</a></x-slot:actions>
    <form data-kurikulum-form method="POST" action="{{ $kurikulum->exists ? route('kurikulum.update', $kurikulum) : route('kurikulum.store') }}" class="panel form-section p-6 sm:p-8">
        @csrf
        @if ($kurikulum->exists) @method('PUT') @endif
        <div class="form-section-heading"><div><p class="eyebrow">Identitas kurikulum</p><h2 class="mt-1">Nama dan versi</h2><p>Gunakan kode versi berbeda untuk perubahan kurikulum berikutnya.</p></div></div>
        <div class="grid gap-6 sm:grid-cols-2">
            <div><label for="nama" class="label">Nama kurikulum <span aria-hidden="true">*</span></label><input id="nama" name="nama" class="input" required maxlength="255" value="{{ is_scalar(old('nama', $kurikulum->nama)) ? old('nama', $kurikulum->nama) : '' }}"></div>
            <div><label for="versi" class="label">Kode versi <span aria-hidden="true">*</span></label><input id="versi" name="versi" class="input" required maxlength="80" placeholder="Contoh: PROPINDO-V2" value="{{ is_scalar(old('versi', $kurikulum->versi)) ? old('versi', $kurikulum->versi) : '' }}"></div>
        </div>
        <div class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-6">
            <div><h2 class="section-title">Materi pembelajaran</h2><p class="mt-1 text-sm text-slate-500">Gunakan Naik dan Turun untuk mengatur urutan di dalam kelompok.</p></div>
            <p data-materi-summary class="text-sm font-semibold tabular-nums" role="status" aria-live="polite"></p>
        </div>
        <div data-materi-list class="mt-5 grid gap-4">
            @php
                $inputMateri = old('materi', $materi);
                $barisMateri = is_array($inputMateri) ? array_slice(array_values(array_filter($inputMateri, 'is_array')), 0, 100) : [];
            @endphp
            @foreach ($barisMateri ?: [['kelompok' => 'dasar', 'jumlah_sesi' => 1, 'kkm' => \App\Models\MateriKurikulum::KKM_DEFAULT, 'urutan' => 1]] as $index => $baris)
                <x-materi-form-row :index="$index" :materi="$baris" :kelompok="$kelompok" />
            @endforeach
        </div>
        <button type="button" data-materi-add class="btn-secondary mt-5"><x-icon name="plus" /> Tambah materi</button>
        <p data-materi-status class="sr-only" role="status" aria-live="polite"></p>
        <p class="mt-3 text-xs text-slate-500">Maksimal 100 materi. Jumlah sesi menyatakan cakupan pembelajaran, bukan bobot penilaian.</p>
        <p id="materi-komponen-help" class="mt-1 text-xs text-slate-500">KKM (0–100, default 70) berlaku untuk komponen nilai yang dipetakan. Bila beberapa materi memetakan ke komponen yang sama, KKM komponen dihitung dari rata-rata KKM berbobot jumlah sesi. Angka default merupakan asumsi simulasi.</p>
        <div class="form-actions mt-8">
            <button type="submit" class="btn">Simpan kurikulum</button>
            <a class="btn-secondary" href="{{ route('kurikulum.index') }}">Batal</a>
        </div>
        <template data-materi-template><x-materi-form-row index="__INDEX__" :kelompok="$kelompok" /></template>
    </form>
</x-layout>
