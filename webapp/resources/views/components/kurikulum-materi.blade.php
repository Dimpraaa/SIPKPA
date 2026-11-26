@props(['kurikulum'])

<section class="panel overflow-hidden" aria-label="Rincian materi kurikulum">
    <div class="table-heading">
        <div><p class="eyebrow">{{ $kurikulum->versi }}</p><h2 class="section-title mt-1">{{ $kurikulum->nama }}</h2><p>Kelompok materi dan jumlah sesi pembelajaran.</p></div>
        <span class="text-sm font-semibold tabular-nums">{{ $kurikulum->materi->count() }} materi · {{ $kurikulum->materi->sum('jumlah_sesi') }} sesi</span>
    </div>
    @foreach (\App\Models\MateriKurikulum::KELOMPOK as $key => $label)
        @php($daftarMateri = $kurikulum->materi->where('kelompok', $key))
        @if ($daftarMateri->isNotEmpty())
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-6 py-4">
                <h3 class="font-semibold">{{ $label }}</h3><span class="text-sm text-slate-600 tabular-nums">{{ $daftarMateri->sum('jumlah_sesi') }} sesi</span>
            </div>
            <div class="overflow-x-auto" role="region" aria-label="Materi {{ $label }}" tabindex="0">
                <table class="w-full">
                    <thead><tr><th scope="col" class="w-20">Urutan</th><th scope="col">Materi</th><th scope="col" class="w-32 text-right">Jumlah sesi</th></tr></thead>
                    <tbody>
                        @foreach ($daftarMateri as $materi)
                            <tr><td class="tabular-nums">{{ $materi->urutan }}</td><td>{{ $materi->nama_materi }}</td><td class="text-right tabular-nums">{{ $materi->jumlah_sesi }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach
    @if ($kurikulum->materi->isEmpty())<p class="empty">Belum ada materi pada kurikulum ini.</p>@endif
</section>
