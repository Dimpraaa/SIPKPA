<x-layout title="Kurikulum PKPA" description="Kelola versi kurikulum, kelompok materi, jumlah sesi, dan KKM tiap materi.">
    @if (auth()->user()->role === 'admin_akademik')
        <x-slot:actions><a class="btn" href="{{ route('kurikulum.create') }}"><x-icon name="plus" /> Tambah kurikulum</a></x-slot:actions>
    @endif
    <p class="context-note mb-6">Setiap angkatan menggunakan satu versi kurikulum. Versi yang sudah digunakan tetap tersimpan; perubahan materi dilakukan melalui versi baru.</p>
    <section data-pagination-region="kurikulum" class="panel overflow-hidden">
        <div class="table-heading"><div><p class="eyebrow">Administrasi pendidikan</p><h2 class="section-title mt-1">Daftar kurikulum</h2></div><span class="text-sm text-slate-500">{{ $kurikulum->total() }} versi</span></div>
        <div class="overflow-x-auto" role="region" aria-label="Daftar versi kurikulum" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Kurikulum</th><th scope="col">Versi</th><th scope="col">Cakupan</th><th scope="col" class="text-right">Angkatan</th><th scope="col">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($kurikulum as $item)
                        <tr class="hover:bg-slate-50">
                            <td class="font-semibold"><a class="link" href="{{ route('kurikulum.show', $item) }}">{{ $item->nama }}</a></td>
                            <td class="whitespace-nowrap">{{ $item->versi }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $item->materi_count }} materi · {{ $item->materi_sum_jumlah_sesi ?? 0 }} sesi</td>
                            <td class="text-right tabular-nums">{{ $item->angkatan_count }}</td>
                            <td><a class="link" href="{{ route('kurikulum.show', $item) }}">Lihat rincian</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Belum ada kurikulum yang tercatat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer">{{ $kurikulum->onEachSide(1)->links() }}</div>
    </section>
</x-layout>
