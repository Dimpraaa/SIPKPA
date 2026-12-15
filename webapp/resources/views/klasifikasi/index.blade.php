<x-layout title="Klasifikasi Kelulusan" description="Jalankan klasifikasi dan periksa hasil setiap peserta." page="klasifikasi">
    @php
        $isAdmin = auth()->user()->role === 'admin_akademik';
        $hasFilters = request()->filled('q') || request()->filled('angkatan_id') || request()->filled('status');
    @endphp

    <p class="klasifikasi-research-note">Hasil klasifikasi membantu staf menentukan peserta yang perlu ditinjau. Keputusan kelulusan tetap dicatat staf sebagai status resmi.</p>

    <section class="peserta-workspace klasifikasi-operations" aria-label="Pelaksanaan klasifikasi per angkatan">
        <div class="klasifikasi-intro">
            <div class="min-w-0">
                <p class="klasifikasi-eyebrow">Model yang dipakai</p>
                <h2 class="mt-1 font-semibold">{{ $modelAktif?->nama_model ?? 'Belum ada model aktif' }}</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600">{{ $modelAktif ? 'Model membaca enam nilai peserta, lalu menghitung peluang Lulus dan Tidak Lulus.' : 'Klasifikasi dapat dijalankan setelah admin akademik melatih dan mengaktifkan model.' }}</p>
            </div>
            @if ($isAdmin)
                <a href="{{ route('pengembang.index') }}" class="peserta-import">Opsi pengembang <x-icon name="arrow-right" /></a>
            @endif
        </div>

        @if ($isAdmin)
            <div class="klasifikasi-batch-heading">
                <h2 class="text-sm font-semibold" id="klasifikasi-batch-title">Klasifikasi per angkatan</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600" id="klasifikasi-batch-help">Hanya untuk angkatan yang masih berjalan. Peserta yang nilainya belum lengkap dilewati. Peserta angkatan selesai dapat diproses dari halaman pesertanya.</p>
            </div>
            <ul class="klasifikasi-batch-list" aria-labelledby="klasifikasi-batch-title">
                @forelse ($angkatan->where('status_angkatan', 'berjalan') as $item)
                    <li>
                        <div class="min-w-0">
                            <h3 class="text-sm font-medium">{{ $item->nama_angkatan }} <x-status :value="$item->status_angkatan" :compact="true" /></h3>
                            <p class="mt-1 text-xs leading-5 text-slate-600 tabular-nums" id="klasifikasi-info-{{ $item->id }}">{{ $item->peserta_lengkap_count }} dari {{ $item->peserta_count }} peserta mempunyai enam nilai lengkap</p>
                        </div>
                        <form action="{{ route('klasifikasi.angkatan', $item) }}" method="POST" data-busy>
                            @csrf
                            <button type="submit" class="btn" aria-label="Klasifikasi semua peserta {{ $item->nama_angkatan }}" aria-describedby="klasifikasi-batch-help klasifikasi-info-{{ $item->id }}" @disabled(! $modelAktif || ! $item->peserta_lengkap_count)>Klasifikasi semua peserta</button>
                        </form>
                    </li>
                @empty
                    <li><p class="text-sm text-slate-600">Tidak ada angkatan yang sedang berjalan.</p></li>
                @endforelse
            </ul>
        @endif
    </section>

    <section class="peserta-workspace" aria-labelledby="klasifikasi-list-title">
        <div class="peserta-section-heading">
            <h2 id="klasifikasi-list-title">Riwayat hasil</h2>
            <span class="text-xs leading-5 text-slate-600">Setiap hasil menyimpan nilai, model, dan rincian pohon saat klasifikasi dijalankan.</span>
        </div>
        <form action="{{ route('klasifikasi.index') }}" method="GET" class="peserta-filters klasifikasi-filters" role="search" aria-label="Pencarian dan filter hasil">
            <div class="peserta-search">
                <label class="label" for="q">Cari peserta</label>
                <input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Cari nama atau nomor peserta" maxlength="100">
            </div>
            <div>
                <label class="label" for="angkatan_id">Angkatan</label>
                <select class="input" id="angkatan_id" name="angkatan_id">
                    <option value="">Semua angkatan</option>
                    @foreach ($angkatan as $item)
                        <option value="{{ $item->id }}" @selected(request('angkatan_id') == $item->id)>{{ $item->nama_angkatan }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="status">Hasil</label>
                <select class="input" id="status" name="status">
                    <option value="">Semua hasil</option>
                    @foreach (['Lulus', 'Tidak Lulus'] as $item)
                        <option value="{{ $item }}" @selected(request('status') === $item)>{{ $item }}</option>
                    @endforeach
                </select>
            </div>
            <div class="peserta-filter-actions">
                <button type="submit" class="btn-secondary">Terapkan</button>
                @if ($hasFilters)
                    <a class="peserta-reset" href="{{ route('klasifikasi.index') }}">Reset filter</a>
                @endif
            </div>
        </form>

        <div data-pagination-region="klasifikasi" aria-busy="false">
            <div data-pagination-error data-pagination-error-message="Riwayat hasil belum dapat dimuat. Silakan coba lagi." hidden role="alert" class="peserta-load-error">
                <p class="font-semibold">Riwayat hasil belum dapat dimuat.</p>
                <p class="mt-1">Data sebelumnya tetap ditampilkan. Periksa koneksi Anda, lalu coba lagi.</p>
                <span data-pagination-controls><a data-pagination-retry class="peserta-reset" href="{{ request()->fullUrl() }}">Coba lagi</a></span>
            </div>
            <div class="peserta-table-context">
                <p>{{ number_format($riwayat->total(), 0, ',', '.') }} hasil{{ $hasFilters ? ' sesuai filter' : ' tercatat' }}</p>
                <p>Terbaru dahulu <span aria-hidden="true">·</span> 20 per halaman</p>
            </div>
            <p id="klasifikasi-scroll-help" @class(['peserta-scroll-help', 'sr-only' => $riwayat->isEmpty()])>Geser tabel ke samping untuk melihat seluruh kolom dan tindakan.</p>
            <div class="peserta-table-scroll" role="region" aria-label="Tabel riwayat hasil" aria-describedby="klasifikasi-scroll-help" tabindex="0">
                <table @class(['peserta-table klasifikasi-table', 'peserta-table-is-empty' => $riwayat->isEmpty()])>
                    <caption class="sr-only">Hasil klasifikasi dan peluang setiap peserta, diurutkan dari yang terbaru.</caption>
                    <thead @class(['sr-only' => $riwayat->isEmpty()])>
                        <tr><th scope="col">Peserta</th><th scope="col">Angkatan</th><th scope="col">Hasil</th><th scope="col" class="text-right">Peluang Lulus</th><th scope="col" class="text-right">Peluang Tidak Lulus</th><th scope="col">Model dan waktu</th><th scope="col" class="text-right">Tindakan</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($riwayat as $item)
                            <tr>
                                <th scope="row" class="peserta-identity">
                                    <a href="{{ route('peserta.show', $item->peserta) }}">{{ $item->peserta->nama_lengkap }}</a>
                                    <span class="peserta-number">{{ $item->peserta->nomor_peserta }}</span>
                                </th>
                                <td class="klasifikasi-cohort">{{ $item->peserta->angkatan->nama_angkatan }}</td>
                                <td><x-status :value="$item->status" :compact="true" /></td>
                                <td class="text-right font-medium tabular-nums">{{ $item->persenLulus() }}</td>
                                <td class="text-right tabular-nums">{{ $item->persenTidakLulus() }}</td>
                                <td class="klasifikasi-result">
                                    {{ $item->model->nama_model }}
                                    <time class="klasifikasi-meta block tabular-nums" datetime="{{ $item->waktu_klasifikasi->toIso8601String() }}">{{ $item->waktu_klasifikasi->format('d/m/Y H:i') }}</time>
                                    @if ($dataLatih->contains($item->model_id.'-'.$item->peserta_id))<p class="klasifikasi-meta">Termasuk data latih</p>@endif
                                </td>
                                <td class="text-right"><a class="peserta-detail" href="{{ route('klasifikasi.show', $item) }}" aria-label="Lihat rincian hasil {{ $item->peserta->nama_lengkap }}">Lihat rincian</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="peserta-empty">
                                    @if ($riwayat->total() > 0)
                                        <h3>Halaman ini tidak memiliki hasil</h3>
                                        <a class="btn-secondary" href="{{ $riwayat->url(1) }}">Ke halaman pertama</a>
                                    @elseif ($hasFilters)
                                        <h3>Hasil tidak ditemukan</h3>
                                        <p>Coba nama atau nomor lain, atau sesuaikan filter.</p>
                                        <a class="btn-secondary" href="{{ route('klasifikasi.index') }}">Reset filter</a>
                                    @else
                                        <h3>Belum ada hasil klasifikasi</h3>
                                        <p>{{ $isAdmin ? 'Jalankan klasifikasi per angkatan atau dari halaman peserta.' : 'Hasil akan tampil setelah admin akademik menjalankan klasifikasi.' }}</p>
                                        <a class="btn-secondary" href="{{ route('peserta.index') }}">Lihat peserta</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="peserta-table-footer">{{ $riwayat->onEachSide(1)->links() }}</div>
        </div>
    </section>
</x-layout>
