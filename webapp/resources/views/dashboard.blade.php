<x-layout title="Dasbor" description="Pantau nilai, status resmi, dan hasil klasifikasi peserta." page="dashboard">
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
            <dt>Status resmi ditetapkan <span class="dashboard-stat-icon"><x-icon name="klasifikasi" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($akademik['status_ditentukan'], 0, ',', '.') }}<span> / {{ number_format($ringkasan['peserta'], 0, ',', '.') }}</span></span>
                <p>Lulus atau Tidak Lulus</p>
                <a href="{{ route('peserta.index', $scope) }}">Lihat status peserta <x-icon name="arrow-right" /></a>
            </dd>
        </div>
        <div class="dashboard-stat-risk">
            <dt>Hasil Tidak Lulus <span class="dashboard-stat-icon"><x-icon name="warning" /></span></dt>
            <dd><span class="dashboard-stat-number">{{ number_format($ringkasan['tidak_lulus'], 0, ',', '.') }}</span>
                <p>Dari hasil klasifikasi terbaru</p>
                <a href="{{ route('laporan.berisiko', $scope) }}">Peringatan Dini <x-icon name="arrow-right" /></a>
            </dd>
        </div>
    </dl>

    <div class="dashboard-analysis-heading"><div><p class="eyebrow">Gambaran menyeluruh</p><h2>Analisis akademik</h2></div><p class="dashboard-research-note">Hasil klasifikasi menjadi bahan peninjauan staf. Keputusan kelulusan dicatat sebagai status resmi.</p></div>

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
                <div class="peserta-table-scroll" role="region" aria-label="Rincian nilai dan status resmi per angkatan" tabindex="0">
                    <table class="dashboard-detail-table">
                        <caption class="sr-only">Nilai terkini peserta yang memiliki penilaian. Persentase kelulusan resmi hanya menghitung status yang sudah ditentukan.</caption>
                        <thead><tr><th scope="col">Angkatan</th><th scope="col">Penilaian</th>@foreach ($features as $label)<th scope="col" class="text-right">{{ $label }}</th>@endforeach<th scope="col" class="text-right">Nilai akhir</th><th scope="col" class="text-right">Kelulusan resmi</th></tr></thead>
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
                <h2 id="aktual-title">Status Resmi Peserta</h2>
                <p>{{ $angkatanTerpilih?->nama_angkatan ?? 'Semua angkatan' }} · {{ number_format($ringkasan['peserta'], 0, ',', '.') }} peserta terdaftar</p>
            </div>
            @if ($ringkasan['peserta'] > 0)
                <div class="dashboard-status-frame"><p hidden data-chart-loading="aktual" class="chart-loading" role="status">Memuat distribusi status…</p><canvas id="aktual-chart" role="img" aria-label="Status resmi: {{ $akademik['lulus'] }} Lulus, {{ $akademik['tidak_lulus'] }} Tidak Lulus, {{ $akademik['belum_ditentukan'] }} Belum Ditentukan, dan {{ $akademik['belum_dinilai'] }} belum dinilai."></canvas></div>
                <p hidden data-chart-error="aktual" role="status" class="dashboard-chart-error">Grafik tidak dapat dimuat. Buka rincian status untuk melihat angkanya.</p>
            @else
                <div class="dashboard-chart-empty">Belum ada peserta.</div>
            @endif
            <details class="dashboard-data-details" data-chart-fallback="aktual">
                <summary>Rincian status resmi</summary>
                <dl class="dashboard-actual-legend">
                    @foreach (['lulus' => 'Lulus', 'tidak_lulus' => 'Tidak Lulus', 'belum_ditentukan' => 'Belum Ditentukan', 'belum_dinilai' => 'Belum dinilai'] as $key => $label)
                        <div><dt><span aria-hidden="true"></span>{{ $label }}</dt><dd>{{ number_format($akademik[$key], 0, ',', '.') }} <span class="font-normal text-slate-600">peserta · {{ $ringkasan['peserta'] > 0 ? number_format($akademik[$key] / $ringkasan['peserta'] * 100, 1, ',', '.') : '—' }}{{ $ringkasan['peserta'] > 0 ? '%' : '' }}</span></dd></div>
                    @endforeach
                </dl>
                <p class="dashboard-chart-caption">Belum dinilai: belum ada penilaian. Belum Ditentukan: nilai tersedia, status belum ditetapkan.</p>
            </details>
        </section>
    </div>
    <noscript><p class="dashboard-chart-error">JavaScript diperlukan untuk grafik. Angka tersedia pada rincian akademik, status resmi, dan keterangan hasil klasifikasi.</p></noscript>

    <section class="peserta-workspace dashboard-klasifikasi-section" aria-labelledby="dashboard-klasifikasi-title" data-dashboard-chart="klasifikasi">
        <div class="dashboard-section-heading dashboard-klasifikasi-section-heading">
            <div>
                <h2 id="dashboard-klasifikasi-title">Hasil Klasifikasi</h2>
                <p>{{ $angkatanTerpilih?->nama_angkatan ?? 'Semua angkatan' }} · Hasil terbaru setiap peserta</p>
            </div>
            <a class="peserta-import" href="{{ route('klasifikasi.index', $scope) }}">Semua hasil <x-icon name="arrow-right" /></a>
        </div>
        <div @class(['dashboard-klasifikasi-layout', 'dashboard-klasifikasi-layout-empty' => $ringkasan['diklasifikasi'] === 0])>
            @if ($ringkasan['diklasifikasi'] > 0)
                <div class="dashboard-donut-frame">
                    <p hidden data-chart-loading="klasifikasi" class="chart-loading" role="status">Memuat hasil klasifikasi…</p>
                    <canvas id="klasifikasi-chart" role="img" aria-label="{{ $ringkasan['diklasifikasi'] }} peserta sudah diklasifikasi. Jumlah setiap hasil tersedia pada legenda."></canvas>
                </div>
            @endif
            <div class="dashboard-klasifikasi-overview">
                <dl class="dashboard-klasifikasi-summary">
                    <div><dt>Sudah diklasifikasi</dt><dd>{{ number_format($ringkasan['diklasifikasi'], 0, ',', '.') }} <span>peserta</span></dd></div>
                    <div><dt>Belum diklasifikasi</dt><dd>{{ number_format($ringkasan['belum_diklasifikasi'], 0, ',', '.') }} <span>peserta</span></dd></div>
                </dl>
                @if ($ringkasan['diklasifikasi'] === 0)<p class="dashboard-klasifikasi-empty">Belum ada hasil klasifikasi.</p>@endif
                <dl class="dashboard-klasifikasi-legend">
                    @foreach ($statusKlasifikasi as $label => $jumlah)
                        <div>
                            <dt><span @class(['chart-swatch', $label === 'Lulus' ? 'bg-[#176b56]' : 'bg-[#a34545]']) aria-hidden="true"></span>{{ $label }}</dt>
                            <dd><strong>{{ number_format($jumlah, 0, ',', '.') }}</strong> peserta ({{ $ringkasan['diklasifikasi'] > 0 ? number_format($jumlah / $ringkasan['diklasifikasi'] * 100, 1, ',', '.').'%' : '—' }})</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
        <p hidden data-chart-error="klasifikasi" role="status" class="dashboard-chart-error">Grafik tidak dapat dimuat. Jumlah dan persentase tersedia pada legenda.</p>
        @if ($riwayat->isNotEmpty())
            <details class="dashboard-data-details">
                <summary>Terakhir diklasifikasi</summary>
                <div class="dashboard-recent">
                    @foreach ($riwayat as $item)
                        <div>
                            <div class="min-w-0">
                                <a class="link" href="{{ route('peserta.show', $item->peserta) }}">{{ $item->peserta->nama_lengkap }}</a>
                                <p>{{ $item->peserta->angkatan->nama_angkatan }} · {{ $item->model->nama_model }} · Peluang Lulus {{ $item->persenLulus() }} · <time datetime="{{ $item->waktu_klasifikasi->toIso8601String() }}">{{ $item->waktu_klasifikasi->format('d/m/Y H:i') }}</time></p>
                            </div>
                            <div><span class="sr-only">Hasil klasifikasi: </span><x-status :value="$item->status" :compact="true" /></div>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </section>

    <section class="peserta-workspace dashboard-model" aria-labelledby="dashboard-model-title">
        <div class="dashboard-section-heading dashboard-klasifikasi-section-heading">
            <div>
                <h2 id="dashboard-model-title">Model yang dipakai</h2>
                <p>{{ $modelAktif ? $modelAktif->nama_model.' · diuji dengan '.$modelAktif->jumlah_data_uji.' peserta yang tidak dipakai saat melatih' : 'Belum ada model aktif' }}</p>
            </div>
            @if (auth()->user()->role === 'admin_akademik')
                <a class="peserta-import" href="{{ $modelAktif ? route('pengembang.show', $modelAktif) : route('pengembang.index') }}">{{ $modelAktif ? 'Hasil uji model' : 'Opsi pengembang' }} <x-icon name="arrow-right" /></a>
            @endif
        </div>
        @if ($modelAktif)
            <dl class="metric-strip">
                <div><dt>Akurasi</dt><dd><x-score :value="$modelAktif->akurasi" :percentage="true" /></dd></div>
                <div><dt>Tidak Lulus yang terdeteksi</dt><dd><x-score :value="$modelAktif->metrik_kelas['Tidak Lulus']['recall']" :percentage="true" /></dd></div>
                <div><dt>Ketepatan hasil Tidak Lulus</dt><dd><x-score :value="$modelAktif->metrik_kelas['Tidak Lulus']['presisi']" :percentage="true" /></dd></div>
                <div><dt>F1 Tidak Lulus</dt><dd><x-score :value="$modelAktif->metrik_kelas['Tidak Lulus']['f1']" :percentage="true" /></dd></div>
            </dl>
        @endif
    </section>
    <script id="dashboard-chart-data" type="application/json">{!! \Illuminate\Support\Js::encode($chartData) !!}</script>
</x-layout>
