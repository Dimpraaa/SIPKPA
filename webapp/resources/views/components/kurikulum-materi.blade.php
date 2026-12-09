@props(['kurikulum'])

<section class="panel overflow-hidden" aria-label="Rincian materi kurikulum">
    <div class="table-heading">
        <div><p class="eyebrow">{{ $kurikulum->versi }}</p><h2 class="section-title mt-1">{{ $kurikulum->nama }}</h2><p>Kelompok materi, jumlah sesi pembelajaran, dan KKM tiap materi.</p></div>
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
                    <thead><tr><th scope="col" class="w-20">Urutan</th><th scope="col">Materi</th><th scope="col" class="w-40">Komponen nilai</th><th scope="col" class="w-32 text-right">Jumlah sesi</th><th scope="col" class="w-24 text-right">KKM</th></tr></thead>
                    <tbody>
                        @foreach ($daftarMateri as $materi)
                            <tr><td class="tabular-nums">{{ $materi->urutan }}</td><td>{{ $materi->nama_materi }}</td><td class="whitespace-nowrap text-slate-600">{{ \App\Models\MateriKurikulum::KOMPONEN_NILAI[$materi->komponen_nilai] ?? '—' }}</td><td class="text-right tabular-nums">{{ $materi->jumlah_sesi }}</td><td class="text-right font-semibold tabular-nums">{{ $materi->kkm }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach
    @if ($kurikulum->materi->isEmpty())<p class="empty">Belum ada materi pada kurikulum ini.</p>@endif
    @php($kkmKomponen = \App\Services\AcademicReportService::standards($kurikulum))
    <div class="border-t border-slate-200 bg-slate-50 px-6 py-4">
        <h3 class="font-semibold">KKM per komponen nilai</h3>
        <p class="mt-1 text-xs leading-5 text-slate-600">Dipakai di Peringatan Dini, laporan, detail peserta, dan KHS untuk angkatan yang memakai kurikulum ini. Beberapa materi pada satu komponen digabung sebagai rata-rata KKM berbobot jumlah sesi; komponen tanpa materi terpetakan memakai KKM default {{ \App\Models\MateriKurikulum::KKM_DEFAULT }} (asumsi simulasi). Minimum kehadiran {{ $kkmKomponen['persen_kehadiran'] }}% merupakan ambang terpisah.</p>
        <dl class="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach (\App\Models\MateriKurikulum::KOMPONEN_NILAI as $key => $label)
                @php($jumlahMateri = $kurikulum->materi->where('komponen_nilai', $key)->count())
                <div class="rounded-lg border border-slate-200 bg-white px-4 py-3">
                    <dt class="text-xs text-slate-600">{{ $label }}</dt>
                    <dd class="mt-1"><span class="text-lg font-semibold tabular-nums">{{ is_float($kkmKomponen[$key]) ? number_format($kkmKomponen[$key], 2, ',', '.') : $kkmKomponen[$key] }}</span>
                        <span class="block text-xs text-slate-500">{{ $jumlahMateri > 0 ? $jumlahMateri.' materi' : 'Default' }}</span></dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
