<x-layout :title="$angkatan->nama_angkatan" :description="$angkatan->kode_angkatan.' · '.$angkatan->peserta_count.' peserta'">
    <x-slot:actions>
        <a class="btn-secondary" href="{{ route('angkatan.index') }}"><x-icon name="chevron-left" /> Daftar angkatan</a>
        <a class="btn-secondary" href="{{ route('peserta.index', ['angkatan_id' => $angkatan->id]) }}">Lihat peserta</a>
        <a class="btn-secondary" href="{{ route('aturan.index', ['angkatan_id' => $angkatan->id]) }}">Aturan evaluasi</a>
        @if (auth()->user()->role === 'admin_akademik')<a class="btn" href="{{ route('angkatan.edit', $angkatan) }}"><x-icon name="edit" /> Ubah angkatan</a>@endif
    </x-slot:actions>
    <section class="panel mb-6 p-6" aria-label="Informasi angkatan">
        <dl class="grid gap-6 sm:grid-cols-3">
            <div><dt class="text-sm text-slate-500">Periode pelaksanaan</dt><dd class="mt-2 font-semibold tabular-nums">{{ $angkatan->tanggal_mulai->translatedFormat('d M Y') }} – {{ $angkatan->tanggal_selesai->translatedFormat('d M Y') }}</dd></div>
            <div><dt class="text-sm text-slate-500">Status angkatan</dt><dd class="mt-2"><x-status :value="$angkatan->status_angkatan" /></dd></div>
            <div><dt class="text-sm text-slate-500">Versi kurikulum</dt><dd class="mt-2 font-semibold">@if ($angkatan->kurikulum)<a class="link" href="{{ route('kurikulum.show', $angkatan->kurikulum) }}">{{ $angkatan->kurikulum->versi }}</a>@else Belum ditetapkan @endif</dd></div>
        </dl>
    </section>
    @if ($angkatan->kurikulum)
        <x-kurikulum-materi :kurikulum="$angkatan->kurikulum" />
    @else
        <div class="panel empty"><h2 class="section-title">Kurikulum belum ditetapkan</h2><p class="mt-2">Admin akademik dapat memilih kurikulum melalui formulir ubah angkatan.</p></div>
    @endif
</x-layout>
