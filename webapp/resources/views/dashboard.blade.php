<x-layout title="Dasbor" description="Pantau kesiapan peserta dan tentukan tindak lanjut akademik." page="dashboard">
    @php($scope = $angkatanTerpilih ? ['angkatan_id' => $angkatanTerpilih->id] : [])
    <x-slot:actions>
        <a class="btn" href="{{ route('peserta.index', $angkatanTerpilih ? ['angkatan_id' => $angkatanTerpilih->id] : []) }}">Peserta &amp; Penilaian <x-icon name="arrow-right" /></a>
    </x-slot:actions>

    <section class="dashboard-overview" aria-labelledby="dashboard-scope-title">
        <div class="dashboard-overview-copy">
            <p class="eyebrow">Cakupan pemantauan</p>
            <h2 id="dashboard-scope-title">{{ $angkatanTerpilih?->nama_angkatan ?? 'Semua angkatan' }}</h2>
            <p class="dashboard-scope">
                @if ($angkatanTerpilih)
                    Periode: {{ $angkatanTerpilih->tanggal_mulai->format('d/m/Y') }} – {{ $angkatanTerpilih->tanggal_selesai->format('d/m/Y') }}
                @else
                    Ringkasan {{ number_format($angkatan->count(), 0, ',', '.') }} angkatan PKPA dalam satu ruang akademik.
                @endif
            </p>
        </div>
        <form action="{{ route('dashboard') }}" method="GET" class="dashboard-filter">
            <div class="dashboard-filter-control">
                <label for="angkatan_id" class="label">Filter angkatan</label>
                <div class="dashboard-filter-fields">
                    <select id="angkatan_id" name="angkatan_id" class="input" data-dashboard-filter>
                        <option value="">Semua angkatan</option>
                        @foreach ($angkatan as $item)
                            <option value="{{ $item->id }}" @selected($angkatanTerpilih?->id === $item->id)>{{ $item->nama_angkatan }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-secondary">Terapkan</button>
                </div>
                @if ($angkatanTerpilih)<a class="peserta-reset" href="{{ route('dashboard') }}">Reset filter</a>@endif
            </div>
        </form>
    </section>

    <dl class="dashboard-summary" aria-label="Ringkasan akademik angkatan yang dipilih">
        <div class="dashboard-stat-total">
            <dt>Total peserta <span class="dashboard-stat-icon"><x-icon name="users" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($ringkasan['peserta'], 0, ',', '.') }}</span>
                <p>Peserta dalam cakupan pemantauan</p>
                <a href="{{ route('peserta.index', $scope) }}">Lihat peserta <x-icon name="arrow-right" /></a>
            </dd>
        </div>
        <div>
            <dt>Belum dinilai <span class="dashboard-stat-icon"><x-icon name="clipboard" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($akademik['belum_dinilai'], 0, ',', '.') }}</span>
                <p>{{ number_format($akademik['dinilai'], 0, ',', '.') }} peserta sudah memiliki penilaian</p>
                <a href="{{ route('peserta.index', [...$scope, 'status_aktual' => 'belum_dinilai']) }}">Periksa penilaian <x-icon name="arrow-right" /></a>
            </dd>
        </div>
        <div>
            <dt>Status aktual ditetapkan <span class="dashboard-stat-icon"><x-icon name="evaluasi" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($akademik['status_ditentukan'], 0, ',', '.') }}<span> / {{ number_format($ringkasan['peserta'], 0, ',', '.') }}</span></span>
                <p>Lulus atau Tidak Lulus</p>
                <a href="{{ route('peserta.index', $scope) }}">Lihat status peserta <x-icon name="arrow-right" /></a>
            </dd>
        </div>
        <div class="dashboard-stat-risk">
            <dt>Perlu tindak lanjut <span class="dashboard-stat-icon"><x-icon name="warning" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($ringkasan['perhatian'], 0, ',', '.') }}</span>
                <p>Berdasarkan evaluasi Forward Chaining terbaru</p>
                <a href="{{ route('laporan.berisiko', $scope) }}">Peringatan Dini <x-icon name="arrow-right" /></a>
            </dd>
        </div>
    </dl>

    <div class="dashboard-analysis-heading"><div><p class="eyebrow">Gambaran menyeluruh</p><h2>Analisis akademik</h2></div><p class="dashboard-research-note">Hasil evaluasi Forward Chaining menjadi bahan pemeriksaan staf; keputusan kelulusan resmi dicatat sebagai status aktual.</p></div>

    <div class="dashboard-visuals">
        <section class="peserta-workspace dashboard-chart-section" data-dashboard-chart="akademik" aria-labelledby="akademik-title">
            <div class="dashboard-section-heading">
                <h2 id="akademik-title">Rata-rata Nilai per Angkatan</h2>
                <p>{{ number_format($akademik['dinilai'], 0, ',', '.') }} penilaian · Skala 0–100</p>
            </div>
            @if ($akademik['dinilai'] > 0)
                <div class="dashboard-chart-scroll" role="region" aria-label="Perbandingan nilai akhir per angkatan" tabindex="0">
                    <div class="dashboard-bar-frame" style="height: {{ max(200, count($tren) * 44) }}px">
                        <p hidden data-chart-loading="akademik" class="chart-loading" role="status">Memuat visualisasi nilai…</p>
                        <canvas id="akademik-chart" role="img" aria-label="Rata-rata nilai akhir per angkatan, skala nol sampai seratus. Angka lengkap tersedia pada rincian akademik."></canvas>
                    </div>
                </div>
                <p hidden data-chart-error="akademik" role="status" class="dashboard-chart-error">Grafik tidak dapat dimuat. Buka rincian akademik untuk melihat angkanya.</p>
            @else
                <div class="dashboard-chart-empty">Belum ada penilaian. <a class="link" href="{{ route('peserta.index', $scope) }}">Peserta &amp; Penilaian</a></div>
            @endif
            <p class="dashboard-chart-caption">Rata-rata lima nilai akademik, tanpa kehadiran.</p>
            <details class="dashboard-data-details" data-chart-fallback="akademik">
                <summary>Rincian akademik</summary>
                <div class="peserta-table-scroll" role="region" aria-label="Rincian nilai dan status aktual per angkatan" tabindex="0">
                    <table class="dashboard-detail-table">
                        <caption class="sr-only">Nilai terkini peserta yang memiliki penilaian. Persentase kelulusan aktual hanya menghitung status yang sudah ditentukan.</caption>
                        <thead><tr><th scope="col">Angkatan</th><th scope="col">Penilaian</th>@foreach ($features as $label)<th scope="col" class="text-right">{{ $label }}</th>@endforeach<th scope="col" class="text-right">Nilai akhir</th><th scope="col" class="text-right">Kelulusan aktual</th></tr></thead>
                        <tbody>
                            @forelse ($tren as $item)
                                <tr>
                                    <th scope="row">{{ $item['angkatan'] }}</th>
                                    <td class="whitespace-nowrap tabular-nums">{{ $item['jumlah_penilaian'] }} / {{ $item['peserta'] }}</td>
                                    @foreach ($item['rata_rata'] as $value)<td class="text-right tabular-nums"><x-score :value="$value" /></td>@endforeach
                                    <td class="text-right font-semibold tabular-nums"><x-score :value="$item['nilai_akhir_rata']" /></td>
                                    <td class="text-right tabular-nums">{{ $item['persentase_kelulusan'] !== null ? number_format($item['persentase_kelulusan'], 2, ',', '.').'%' : 'Belum ditentukan' }}<p class="mt-1 whitespace-nowrap text-xs text-slate-600">{{ $item['lulus_aktual'] }} lulus / {{ $item['status_ditentukan'] }} status ditentukan</p></td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="empty">Belum ada angkatan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <section class="peserta-workspace dashboard-chart-section" data-dashboard-chart="aktual" aria-labelledby="aktual-title">
            <div class="dashboard-section-heading">
                <h2 id="aktual-title">Status Kelulusan Aktual</h2>
                <p>{{ $angkatanTerpilih?->nama_angkatan ?? 'Semua angkatan' }} · {{ number_format($ringkasan['peserta'], 0, ',', '.') }} peserta terdaftar</p>
            </div>
            @if ($ringkasan['peserta'] > 0)
                <div class="dashboard-status-frame"><p hidden data-chart-loading="aktual" class="chart-loading" role="status">Memuat distribusi status…</p><canvas id="aktual-chart" role="img" aria-label="Status aktual: {{ $akademik['lulus'] }} Lulus, {{ $akademik['tidak_lulus'] }} Tidak Lulus, {{ $akademik['belum_ditentukan'] }} Belum Ditentukan, dan {{ $akademik['belum_dinilai'] }} belum dinilai."></canvas></div>
                <p hidden data-chart-error="aktual" role="status" class="dashboard-chart-error">Grafik tidak dapat dimuat. Buka rincian status untuk melihat angkanya.</p>
            @else
                <div class="dashboard-chart-empty">Belum ada peserta.</div>
            @endif
            <details class="dashboard-data-details" data-chart-fallback="aktual">
                <summary>Rincian status aktual</summary>
                <dl class="dashboard-actual-legend">
                    @foreach (['lulus' => 'Lulus', 'tidak_lulus' => 'Tidak Lulus', 'belum_ditentukan' => 'Belum Ditentukan', 'belum_dinilai' => 'Belum dinilai'] as $key => $label)
                        <div><dt><span aria-hidden="true"></span>{{ $label }}</dt><dd>{{ number_format($akademik[$key], 0, ',', '.') }} <span class="font-normal text-slate-600">peserta · {{ $ringkasan['peserta'] > 0 ? number_format($akademik[$key] / $ringkasan['peserta'] * 100, 1, ',', '.') : '—' }}{{ $ringkasan['peserta'] > 0 ? '%' : '' }}</span></dd></div>
                    @endforeach
                </dl>
                <p class="dashboard-chart-caption">Belum dinilai: belum ada penilaian. Belum Ditentukan: nilai tersedia, status belum ditetapkan.</p>
            </details>
        </section>
    </div>
    <noscript><p class="dashboard-chart-error">JavaScript diperlukan untuk grafik. Angka tersedia pada rincian akademik, status aktual, dan legenda evaluasi.</p></noscript>

    <section class="peserta-workspace dashboard-evaluasi-section" aria-labelledby="dashboard-evaluasi-title" data-dashboard-chart="evaluasi">
        <div class="dashboard-section-heading dashboard-evaluasi-section-heading">
            <div>
                <h2 id="dashboard-evaluasi-title">Hasil Evaluasi Forward Chaining</h2>
                <p>{{ $angkatanTerpilih?->nama_angkatan ?? 'Semua angkatan' }} · Evaluasi terbaru per peserta</p>
            </div>
            <a class="peserta-import" href="{{ route('evaluasi.index', $scope) }}">Semua hasil <x-icon name="arrow-right" /></a>
        </div>
        <div @class(['dashboard-evaluasi-layout', 'dashboard-evaluasi-layout-empty' => $ringkasan['dievaluasi'] === 0])>
            @if ($ringkasan['dievaluasi'] > 0)
                <div class="dashboard-donut-frame">
                    <p hidden data-chart-loading="evaluasi" class="chart-loading" role="status">Memuat hasil evaluasi…</p>
                    <canvas id="evaluasi-chart" role="img" aria-label="{{ $ringkasan['dievaluasi'] }} peserta sudah dievaluasi. Jumlah setiap kesimpulan tersedia pada legenda."></canvas>
                </div>
            @endif
            <div class="dashboard-evaluasi-overview">
                <dl class="dashboard-evaluasi-summary">
                    <div><dt>Sudah dievaluasi</dt><dd>{{ number_format($ringkasan['dievaluasi'], 0, ',', '.') }} <span>peserta</span></dd></div>
                    <div><dt>Belum dievaluasi</dt><dd>{{ number_format($ringkasan['belum_evaluasi'], 0, ',', '.') }} <span>peserta</span></dd></div>
                </dl>
                @if ($ringkasan['dievaluasi'] === 0)<p class="dashboard-evaluasi-empty">Belum ada hasil evaluasi tersimpan.</p>@endif
                <dl class="dashboard-evaluasi-legend">
                    @foreach ($statusEvaluasi as $label => $jumlah)
                        <div>
                            <dt><span @class(['chart-swatch', match ($label) { 'Lulus' => 'bg-[#176b56]', 'Belum Lulus' => 'bg-[#a34545]', 'Data Belum Lengkap' => 'bg-[#a67529]', 'Evaluasi Ditunda' => 'bg-[#82948a]', default => 'bg-[#dce3dc]' }]) aria-hidden="true"></span>{{ $label }}</dt>
                            <dd><strong>{{ number_format($jumlah, 0, ',', '.') }}</strong> peserta ({{ $ringkasan['dievaluasi'] > 0 ? number_format($jumlah / $ringkasan['dievaluasi'] * 100, 1, ',', '.').'%' : '—' }})</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
        <p hidden data-chart-error="evaluasi" role="status" class="dashboard-chart-error">Grafik tidak dapat dimuat. Jumlah dan persentase tersedia pada legenda.</p>
        @if ($riwayat->isNotEmpty())
            <details class="dashboard-data-details">
                <summary>Terakhir dievaluasi</summary>
                <div class="dashboard-recent">
                    @foreach ($riwayat as $item)
                        <div>
                            <div class="min-w-0">
                                <a class="link" href="{{ route('peserta.show', $item->peserta) }}">{{ $item->peserta->nama_lengkap }}</a>
                                <p>{{ $item->peserta->angkatan->nama_angkatan }} · {{ $item->versi?->kode_versi ?? 'Versi —' }} · Jejak {{ $item->ringkasanJejak() }} · <time datetime="{{ $item->waktu_evaluasi->toIso8601String() }}">{{ $item->waktu_evaluasi->format('d/m/Y H:i') }}</time></p>
                            </div>
                            <div><span class="sr-only">Hasil evaluasi: </span><x-status :value="$item->status" :compact="true" /></div>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </section>

    <details class="peserta-workspace dashboard-aturan-details">
        <summary>Pengujian aturan <span>{{ $pengujian['versi'] ? $pengujian['versi'] : ($angkatanTerpilih ? 'Belum ada versi aktif' : 'Pilih angkatan untuk cakupan aturan') }}</span></summary>
        <div class="dashboard-aturan-body">
            <p class="chart-note">Kesesuaian = kasus yang kesimpulannya (Lulus/Belum Lulus) sama dengan status aktual staf ÷ kasus yang dibandingkan. Cakupan aturan = aturan unik yang pernah dijalankan pada versi aktif ÷ seluruh aturan aktif versi tersebut.</p>
            <dl class="metric-strip my-5">
                <div><dt>Kesesuaian</dt><dd><x-score :value="$pengujian['kesesuaian']" :percentage="true" /></dd></div>
                <div><dt>Kasus dibandingkan</dt><dd class="tabular-nums">{{ $pengujian['sesuai'] }} / {{ $pengujian['dibandingkan'] }}</dd></div>
                <div><dt>Cakupan aturan</dt><dd><x-score :value="$pengujian['cakupan']" :percentage="true" /></dd></div>
                <div><dt>Aturan dijalankan</dt><dd>{{ $pengujian['aturan_dijalankan'] ? implode(', ', $pengujian['aturan_dijalankan']) : '—' }} <span class="text-xs text-slate-500">dari {{ $pengujian['aturan_aktif'] }} aktif</span></dd></div>
            </dl>
            <a class="peserta-import mt-4" href="{{ route('aturan.index', $scope) }}">Aturan evaluasi <x-icon name="arrow-right" /></a>
        </div>
    </details>
    <script id="dashboard-chart-data" type="application/json">{!! \Illuminate\Support\Js::encode($chartData) !!}</script>
</x-layout>
