<x-layout title="Evaluasi Kelulusan" description="Hasil inferensi Forward Chaining beserta jejak aturan yang dijalankan untuk setiap peserta." page="evaluasi">
    @php
        $isAdmin = auth()->user()->role === 'admin_akademik';
        $hasFilters = request()->filled('q') || request()->filled('angkatan_id') || request()->filled('status');
    @endphp

    <p class="evaluasi-research-note">Data simulasi penelitian. Hasil evaluasi menjadi bahan pemeriksaan staf; keputusan kelulusan resmi tetap dicatat sebagai status aktual oleh pihak berwenang.</p>

    <section class="peserta-workspace evaluasi-operations" aria-label="Pelaksanaan evaluasi per angkatan">
        <div class="evaluasi-intro">
            <div class="min-w-0">
                <p class="evaluasi-eyebrow">Forward Chaining · tanpa data latih</p>
                <h2 class="mt-1 font-semibold">Basis fakta + basis aturan angkatan → kesimpulan dan jejak</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600">Setiap siklus mencocokkan semua fakta dengan semua aturan aktif, menjalankan aturan terpenuhi dengan prioritas tertinggi, lalu menambahkan hasilnya sebagai fakta baru sampai kesimpulan diperoleh.</p>
            </div>
            <a href="{{ route('aturan.index') }}" class="peserta-import">Aturan evaluasi <x-icon name="arrow-right" /></a>
        </div>

        @if ($isAdmin)
            <div class="evaluasi-batch-heading">
                <h2 class="text-sm font-semibold" id="evaluasi-batch-title">Evaluasi per angkatan</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600" id="evaluasi-batch-help">Memakai versi aturan aktif angkatan dan penilaian terkini. Angkatan tanpa aturan aktif tetap diproses dan hasilnya ditunda oleh R1.</p>
            </div>
            <ul class="evaluasi-batch-list" aria-labelledby="evaluasi-batch-title">
                @forelse ($angkatan as $item)
                    <li>
                        <div class="min-w-0">
                            <h3 class="text-sm font-medium">{{ $item->nama_angkatan }} <x-status :value="$item->status_angkatan" :compact="true" /></h3>
                            <p class="mt-1 text-xs leading-5 text-slate-600 tabular-nums" id="evaluasi-info-{{ $item->id }}">{{ number_format($item->peserta_count, 0, ',', '.') }} peserta · Versi aturan aktif: {{ $item->versiAturanAktif?->kode_versi ?? 'belum tersedia' }}</p>
                        </div>
                        <form action="{{ route('evaluasi.angkatan', $item) }}" method="POST" data-busy>
                            @csrf
                            <button type="submit" class="btn" aria-label="Evaluasi seluruh peserta {{ $item->nama_angkatan }}" aria-describedby="evaluasi-batch-help evaluasi-info-{{ $item->id }}" @disabled(! $item->peserta_count)>Evaluasi seluruh peserta</button>
                        </form>
                    </li>
                @empty
                    <li><p class="text-sm text-slate-600">Belum ada angkatan.</p></li>
                @endforelse
            </ul>
        @endif
    </section>

    <section class="peserta-workspace" aria-labelledby="evaluasi-list-title">
        <div class="peserta-section-heading">
            <h2 id="evaluasi-list-title">Riwayat evaluasi</h2>
            <span class="text-xs leading-5 text-slate-600">Setiap baris menyimpan snapshot fakta, versi aturan, dan jejak aturan saat evaluasi.</span>
        </div>
        <form action="{{ route('evaluasi.index') }}" method="GET" class="peserta-filters evaluasi-filters" role="search" aria-label="Pencarian dan filter evaluasi">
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
                <label class="label" for="status">Kesimpulan</label>
                <select class="input" id="status" name="status">
                    <option value="">Semua kesimpulan</option>
                    @foreach ($statusList as $item)
                        <option value="{{ $item }}" @selected(request('status') === $item)>{{ $item }}</option>
                    @endforeach
                </select>
            </div>
            <div class="peserta-filter-actions">
                <button type="submit" class="btn-secondary">Terapkan</button>
                @if ($hasFilters)
                    <a class="peserta-reset" href="{{ route('evaluasi.index') }}">Reset filter</a>
                @endif
            </div>
        </form>

        <div data-pagination-region="evaluasi" aria-busy="false">
            <div data-pagination-error data-pagination-error-message="Riwayat evaluasi belum dapat dimuat. Silakan coba lagi." hidden role="alert" class="peserta-load-error">
                <p class="font-semibold">Riwayat evaluasi belum dapat dimuat.</p>
                <p class="mt-1">Data sebelumnya tetap ditampilkan. Periksa koneksi Anda, lalu coba lagi.</p>
                <span data-pagination-controls><a data-pagination-retry class="peserta-reset" href="{{ request()->fullUrl() }}">Coba lagi</a></span>
            </div>
            <div class="peserta-table-context">
                <p>{{ number_format($riwayat->total(), 0, ',', '.') }} hasil{{ $hasFilters ? ' sesuai filter' : ' tercatat' }}</p>
                <p>Terbaru dahulu <span aria-hidden="true">·</span> 20 per halaman</p>
            </div>
            <p id="evaluasi-scroll-help" @class(['peserta-scroll-help', 'sr-only' => $riwayat->isEmpty()])>Geser tabel ke samping untuk melihat seluruh kolom dan tindakan.</p>
            <div class="peserta-table-scroll" role="region" aria-label="Tabel riwayat evaluasi" aria-describedby="evaluasi-scroll-help" tabindex="0">
                <table @class(['peserta-table evaluasi-table', 'peserta-table-is-empty' => $riwayat->isEmpty()])>
                    <caption class="sr-only">Kesimpulan Forward Chaining, aturan yang dijalankan, dan alasan untuk setiap evaluasi tersimpan.</caption>
                    <thead @class(['sr-only' => $riwayat->isEmpty()])>
                        <tr><th scope="col">Peserta</th><th scope="col">Angkatan</th><th scope="col">Kesimpulan</th><th scope="col">Jejak aturan</th><th scope="col">Alasan</th><th scope="col" class="text-right">Tindakan</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($riwayat as $item)
                            <tr>
                                <th scope="row" class="peserta-identity">
                                    <a href="{{ route('peserta.show', $item->peserta) }}">{{ $item->peserta->nama_lengkap }}</a>
                                    <span class="peserta-number">{{ $item->peserta->nomor_peserta }}</span>
                                </th>
                                <td class="evaluasi-cohort">{{ $item->peserta->angkatan->nama_angkatan }}</td>
                                <td class="evaluasi-result">
                                    <x-status :value="$item->status" :compact="true" />
                                    <p class="evaluasi-meta">Versi {{ $item->versi?->kode_versi ?? '—' }}</p>
                                    <time class="evaluasi-meta block tabular-nums" datetime="{{ $item->waktu_evaluasi->toIso8601String() }}">{{ $item->waktu_evaluasi->format('d/m/Y H:i:s') }}</time>
                                </td>
                                <td class="whitespace-nowrap font-semibold" data-jejak>{{ $item->ringkasanJejak() }}</td>
                                <td class="evaluasi-summary">{{ $item->keterangan }}</td>
                                <td>
                                    <a class="peserta-detail" href="{{ route('peserta.show', $item->peserta) }}" data-detail-dialog="evaluasi-detail-{{ $item->id }}" aria-haspopup="dialog" aria-label="Lihat jejak evaluasi {{ $item->peserta->nama_lengkap }}">Lihat jejak</a>
                                    <dialog id="evaluasi-detail-{{ $item->id }}" class="evaluasi-dialog" aria-labelledby="evaluasi-title-{{ $item->id }}">
                                        <div class="evaluasi-dialog-header">
                                            <div class="min-w-0">
                                                <p class="evaluasi-eyebrow">Jejak Forward Chaining</p>
                                                <h2 id="evaluasi-title-{{ $item->id }}" class="mt-1 text-lg font-semibold">{{ $item->peserta->nama_lengkap }}</h2>
                                                <p class="mt-1 text-xs text-slate-600">{{ $item->peserta->nomor_peserta }} · {{ $item->peserta->angkatan->nama_angkatan }}</p>
                                            </div>
                                            <form method="dialog"><button type="submit" class="btn-secondary" autofocus>Tutup</button></form>
                                        </div>
                                        <div class="evaluasi-dialog-body"><section><x-jejak-evaluasi :hasil="$item" /></section></div>
                                        <div class="evaluasi-dialog-footer">
                                            <div class="flex flex-wrap justify-end gap-3">
                                                <a class="btn-secondary" href="{{ route('peserta.show', $item->peserta) }}">Profil &amp; penilaian</a>
                                                @if ($isAdmin)
                                                    <form action="{{ route('evaluasi.peserta', $item->peserta) }}" method="POST" data-busy>
                                                        @csrf
                                                        <button type="submit" class="btn">Evaluasi ulang</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    </dialog>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="peserta-empty">
                                    @if ($riwayat->total() > 0)
                                        <h3>Halaman ini tidak memiliki hasil</h3>
                                        <a class="btn-secondary" href="{{ $riwayat->url(1) }}">Ke halaman pertama</a>
                                    @elseif ($hasFilters)
                                        <h3>Hasil evaluasi tidak ditemukan</h3>
                                        <p>Coba nama atau nomor lain, atau sesuaikan filter.</p>
                                        <a class="btn-secondary" href="{{ route('evaluasi.index') }}">Reset filter</a>
                                    @else
                                        <h3>Belum ada riwayat evaluasi</h3>
                                        <p>{{ $isAdmin ? 'Jalankan evaluasi per angkatan atau melalui detail peserta.' : 'Hasil akan tampil setelah admin akademik menjalankan evaluasi.' }}</p>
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
