<x-layout :title="$kurikulum->nama" :description="'Versi '.$kurikulum->versi.' · Digunakan oleh '.$kurikulum->angkatan_count.' angkatan.'">
    <x-slot:actions>
        <a class="btn-secondary" href="{{ route('kurikulum.index') }}"><x-icon name="chevron-left" /> Daftar kurikulum</a>
        @if (auth()->user()->role === 'admin_akademik')
            <a class="btn" href="{{ route('kurikulum.create', ['salin' => $kurikulum->id]) }}"><x-icon name="plus" /> Buat versi baru</a>
            @if ($kurikulum->angkatan_count === 0 && $kurikulum->dikunci_pada === null)
                <a class="btn-secondary" href="{{ route('kurikulum.edit', $kurikulum) }}"><x-icon name="edit" /> Ubah kurikulum</a>
            @endif
        @endif
    </x-slot:actions>
    @if ($kurikulum->angkatan_count > 0 || $kurikulum->dikunci_pada !== null)
        <p class="context-note mb-6">Versi ini sudah digunakan angkatan. Materinya dikunci agar riwayat kurikulum tetap terjaga.</p>
    @endif
    <x-kurikulum-materi :kurikulum="$kurikulum" />
    @if (auth()->user()->role === 'admin_akademik' && $kurikulum->angkatan_count === 0 && $kurikulum->dikunci_pada === null)
        <form action="{{ route('kurikulum.destroy', $kurikulum) }}" method="POST" data-confirm="Hapus kurikulum yang belum digunakan ini?" class="mt-6">
            @csrf @method('DELETE')
            <button type="submit" class="btn-danger">Hapus kurikulum</button>
        </form>
    @endif
</x-layout>
