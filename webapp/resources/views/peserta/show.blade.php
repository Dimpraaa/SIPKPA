<x-layout :title="$peserta->nama_lengkap" :description="$peserta->nomor_peserta.' · '.$peserta->angkatan->nama_angkatan">
    @if (auth()->user()->role === 'admin_akademik')
        <x-slot:actions>
            <div class="flex flex-wrap gap-3">
                <a class="btn-secondary" href="{{ route('peserta.edit', $peserta) }}">Ubah data</a>
                <form method="POST" action="{{ route('klasifikasi.peserta', $peserta) }}" data-busy>
                    @csrf
                    <button type="submit" class="btn" @disabled(! $adaModelAktif || $nilaiKosong)>Jalankan klasifikasi</button>
                </form>
                <form method="POST" action="{{ route('peserta.destroy', $peserta) }}" data-confirm="Hapus peserta beserta penilaiannya?">
                    @csrf
                    @method('DELETE')
                    <button class="btn-danger" type="submit">Hapus peserta</button>
                </form>
            </div>
        </x-slot:actions>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <a class="link inline-flex min-h-11 items-center gap-1 text-xs" href="{{ route('peserta.index', ['angkatan_id' => $peserta->angkatan_id]) }}"><x-icon name="chevron-left" class="size-4" /> Peserta {{ $peserta->angkatan->nama_angkatan }}</a>
        @if ($peserta->penilaian)
            <a class="btn-secondary" href="{{ route('peserta.khs', $peserta) }}"><x-icon name="download" /> Cetak KHS (PDF)</a>
        @endif
    </div>

    <div class="mb-8 grid gap-6 lg:grid-cols-3">
        <section class="panel profile-panel p-6">
            <p class="eyebrow">Identitas akademik</p>
            <h2 class="section-title mt-2 mb-5">Profil peserta</h2>
            <dl class="grid gap-4 text-sm">
                @foreach ([
                    'Email' => $peserta->email,
                    'Nomor telepon' => $peserta->no_hp,
                    'Jenis kelamin' => $peserta->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan',
                    'Asal kampus S1' => $peserta->asal_kampus_s1,
                    'IPK S1' => number_format((float) $peserta->ipk_s1, 2, ',', '.'),
                ] as $label => $value)
                    <div class="border-b border-slate-200 pb-3 last:border-0"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 break-words font-medium">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section class="panel p-6 lg:col-span-2">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div><p class="eyebrow">Nilai terkini</p><h2 class="section-title mt-2">Komponen penilaian</h2></div>
                <div><p class="mb-1 text-[10px] text-slate-500">Status resmi</p><x-status :value="$peserta->penilaian?->status_aktual ?? 'Belum dinilai'" /></div>
            </div>
            <div class="detail-score-grid">
                @foreach ($features as $name => $label)
                    <div>
                        <p class="text-xs text-slate-500">{{ $label }}</p>
                        <p class="mt-2 text-2xl font-semibold tabular-nums"><x-score :value="$peserta->penilaian?->{$name}" :minimum="$standards[$name]" :percentage="$name === 'persen_kehadiran'" /><span class="ml-1 text-xs font-normal text-slate-500">{{ $name === 'persen_kehadiran' ? '' : '/ 100' }}</span></p>
                    </div>
                @endforeach
            </div>
            <div class="mt-5 border-l-2 border-teal-700 bg-teal-50 p-4 text-sm text-teal-900">
                Nilai akhir rata-rata: <strong class="tabular-nums"><x-score :value="$peserta->penilaian?->nilai_akhir_rata" /></strong>
                <p class="mt-1 text-xs text-teal-700">Dihitung dari lima nilai akademik, tanpa kehadiran.</p>
            </div>
        </section>
    </div>

    @php($terbaru = $peserta->klasifikasiTerbaru)
    <section class="panel mb-6 overflow-hidden" aria-labelledby="klasifikasi-terbaru-title">
        <div class="section-heading">
            <div><h2 id="klasifikasi-terbaru-title" class="section-title">Hasil klasifikasi terbaru</h2><p>Hasil ini bahan peninjauan staf dan tidak mengubah status resmi di atas.</p></div>
            @if ($terbaru)<a class="btn-secondary" href="{{ route('klasifikasi.show', $terbaru) }}">Lihat rincian perhitungan</a>@endif
        </div>
        @if ($terbaru)
            <dl class="metric-strip">
                <div><dt>Hasil</dt><dd class="tracking-normal!"><x-status :value="$terbaru->status" /></dd></div>
                <div><dt>Peluang Lulus</dt><dd>{{ $terbaru->persenLulus() }}</dd></div>
                <div><dt>Peluang Tidak Lulus</dt><dd>{{ $terbaru->persenTidakLulus() }}</dd></div>
                <div><dt>Model</dt><dd class="text-base! tracking-normal!">{{ $terbaru->model->nama_model }}</dd><p>{{ $terbaru->waktu_klasifikasi->format('d/m/Y H:i') }} · {{ $terbaru->petugas->nama_lengkap }}</p></div>
            </dl>
        @else
            <p class="empty">Belum ada hasil klasifikasi untuk peserta ini.</p>
        @endif
        @if ($nilaiKosong || ! $adaModelAktif || ($terbaru && ($terbaru->nilaiBerubah($peserta->penilaian) || ($bagianData[$terbaru->model_id] ?? null) === 'latih')))
            <div class="grid gap-2 px-6 py-4 text-xs leading-5 text-slate-600">
                @if ($nilaiKosong)<p>Klasifikasi belum dapat dijalankan. Nilai yang belum diisi: {{ implode(', ', $nilaiKosong) }}.</p>@endif
                @if (! $adaModelAktif)<p>Klasifikasi belum dapat dijalankan karena belum ada model aktif.</p>@endif
                @if ($terbaru && $terbaru->nilaiBerubah($peserta->penilaian))<p class="font-medium text-amber-700">Nilai sudah berubah setelah hasil ini dibuat. Jalankan klasifikasi lagi.</p>@endif
                @if ($terbaru && ($bagianData[$terbaru->model_id] ?? null) === 'latih')<p>Peserta ini termasuk data latih model tersebut, jadi hasilnya tidak dapat dipakai untuk menilai ketepatan model.</p>@endif
            </div>
        @endif
    </section>

    <section data-pagination-region="riwayat-peserta" class="panel overflow-hidden" aria-labelledby="riwayat-title">
        <div class="p-6">
            <h2 id="riwayat-title" class="font-bold">Riwayat klasifikasi</h2>
            <p class="mt-2 text-xs leading-6 text-slate-600">Hasil lama tetap tersimpan beserta nilai dan model yang dipakai saat itu.</p>
        </div>
        <div class="overflow-x-auto" role="region" aria-label="Riwayat klasifikasi peserta" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Waktu</th><th scope="col">Hasil</th><th scope="col" class="text-right">Peluang Lulus</th><th scope="col">Model</th><th scope="col" class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($riwayat as $item)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums">{{ $item->waktu_klasifikasi->format('d/m/Y H:i') }}<p class="mt-1 text-xs text-slate-500">{{ $item->petugas->nama_lengkap }}</p></td>
                            <td class="whitespace-nowrap"><x-status :value="$item->status" /></td>
                            <td class="text-right tabular-nums">{{ $item->persenLulus() }}</td>
                            <td>{{ $item->model->nama_model }}@if (($bagianData[$item->model_id] ?? null) === 'latih')<p class="mt-1 text-xs text-slate-500">Termasuk data latih</p>@endif</td>
                            <td class="text-right"><a class="peserta-detail whitespace-nowrap" href="{{ route('klasifikasi.show', $item) }}">Lihat rincian</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Belum ada hasil klasifikasi untuk peserta ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-5">{{ $riwayat->onEachSide(1)->links() }}</div>
    </section>

    <section class="panel mt-6 p-6" aria-labelledby="radar-title">
        <h2 id="radar-title" class="text-lg font-bold">Penguasaan komponen PKPA</h2>
        <p class="mt-2 text-xs leading-6 text-slate-600">Perbandingan enam komponen pada rentang 0–100. Kehadiran menggunakan persen; komponen akademik menggunakan nilai. Garis putus-putus menunjukkan KKM kurikulum angkatan dan minimum kehadiran.</p>
        <p class="chart-note mt-2">KKM komponen akademik mengikuti kurikulum angkatan (default 70 bila materi belum dipetakan). Batas minimal kehadiran {{ $standards['persen_kehadiran'] }}%.</p>
        @if ($radarData)
            <div class="chart-frame mx-auto mt-5 h-80 max-w-2xl sm:h-96"><p hidden data-chart-loading="radar" class="chart-loading" role="status">Memuat visualisasi komponen…</p><canvas id="participant-radar" role="img" aria-label="Radar enam komponen penilaian. Nilai lengkap tersedia pada komponen penilaian peserta di atas."></canvas></div>
            <p data-radar-error hidden role="status" class="chart-error mt-4">Grafik belum dapat ditampilkan. Nilai lengkap tetap tersedia pada komponen penilaian di atas.</p>
            <script id="participant-radar-data" type="application/json">{!! \Illuminate\Support\Js::encode($radarData) !!}</script>
        @else
            <p class="empty">Penilaian belum tersedia. Lengkapi nilai peserta untuk menampilkan grafik.</p>
        @endif
    </section>
</x-layout>
