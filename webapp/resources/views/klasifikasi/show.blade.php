<x-layout title="Rincian Hasil" :description="$hasil->peserta->nama_lengkap.' · '.$hasil->peserta->nomor_peserta.' · '.$hasil->peserta->angkatan->nama_angkatan" page="klasifikasi">
    @php
        $angka = fn (float $nilai, int $desimal = 2): string => number_format($nilai, $desimal, ',', '.');
        $utuh = fn (float $nilai): string => str_replace('.', ',', json_encode($nilai));
        $jumlahPohon = count($hasil->rincian_pohon);
        $nama = array_map(fn (string $label): string => str_replace(' (%)', '', $label), $features);
    @endphp
    <x-slot:actions>
        <div class="flex flex-wrap gap-3">
            <a class="btn-secondary" href="{{ route('klasifikasi.index') }}"><x-icon name="chevron-left" /> Riwayat hasil</a>
            <a class="btn-secondary" href="{{ route('peserta.show', $hasil->peserta) }}">Profil peserta</a>
        </div>
    </x-slot:actions>

    <section class="panel mb-6 overflow-hidden" aria-labelledby="hasil-title">
        <div class="section-heading">
            <div><h2 id="hasil-title" class="section-title">Hasil klasifikasi</h2><p>Hasil ini bahan peninjauan. Keputusan kelulusan tetap dicatat staf sebagai status resmi.</p></div>
            <x-status :value="$hasil->status" />
        </div>
        <dl class="metric-strip">
            <div><dt>Peluang Lulus</dt><dd>{{ $hasil->persenLulus() }}</dd></div>
            <div><dt>Peluang Tidak Lulus</dt><dd>{{ $hasil->persenTidakLulus() }}</dd></div>
            <div><dt>Model</dt><dd class="text-base! tracking-normal!">@if (auth()->user()->role === 'admin_akademik')<a class="link" href="{{ route('pengembang.show', $hasil->model) }}">{{ $hasil->model->nama_model }}</a>@else{{ $hasil->model->nama_model }}@endif</dd></div>
            <div><dt>Waktu dan petugas</dt><dd class="text-base! tracking-normal!">{{ $hasil->waktu_klasifikasi->format('d/m/Y H:i') }}</dd><p>{{ $hasil->petugas->nama_lengkap }}</p></div>
        </dl>
        <div class="grid gap-3 p-6 text-sm">
            <p>Status resmi saat ini: <x-status :value="$hasil->peserta->penilaian?->status_aktual ?? 'Belum dinilai'" :compact="true" /></p>
            @if ($bagianData === 'latih')
                <p class="context-note">Peserta ini termasuk <strong>data latih</strong> model tersebut. Hasilnya tidak dapat dipakai untuk menilai ketepatan model.</p>
            @elseif ($bagianData === 'uji')
                <p class="context-note">Peserta ini termasuk <strong>data uji</strong> model tersebut.</p>
            @endif
            @if ($hasil->nilaiBerubah($hasil->peserta->penilaian))
                <p class="text-xs font-medium text-amber-700">Nilai peserta sudah berubah setelah hasil ini dibuat. Rincian di bawah memakai nilai yang lama.</p>
            @endif
        </div>
    </section>

    <section class="panel mb-6 p-6" aria-labelledby="nilai-title">
        <h2 id="nilai-title" class="section-title">1. Enam nilai yang dibaca</h2>
        <p class="chart-note mt-1 mb-4">Nilai yang tersimpan saat klasifikasi dijalankan. Warna merah berarti di bawah KKM atau batas kehadiran. Batas itu hanya penanda dan tidak dibaca model.</p>
        <div class="detail-score-grid">
            @foreach ($features as $atribut => $label)
                <div><p class="text-xs text-slate-500">{{ $label }}</p><p class="mt-2 text-2xl font-semibold"><x-score :value="$hasil->{$atribut}" :minimum="$standards[$atribut]" :percentage="$atribut === 'persen_kehadiran'" /></p></div>
            @endforeach
        </div>
    </section>

    <section class="panel mb-6 p-6" aria-labelledby="hitung-title">
        <h2 id="hitung-title" class="section-title">2. Rata-rata {{ $jumlahPohon }} pohon</h2>
        <p class="chart-note mt-1 mb-4">Setiap pohon memeriksa nilai peserta lewat beberapa pertanyaan, lalu memberi peluang Lulus. Hasil akhir memakai rata-ratanya.</p>
        <ol class="klasifikasi-hitungan">
            <li>Jumlah peluang Lulus dari semua pohon = <strong>{{ $utuh(round($jumlahPeluang, 6)) }}</strong></li>
            <li>Peluang Lulus = {{ $utuh(round($jumlahPeluang, 6)) }} ÷ {{ $jumlahPohon }} = {{ $utuh(round($jumlahPeluang / $jumlahPohon, 6)) }} = <strong>{{ $hasil->persenLulus() }}</strong></li>
            <li>Peluang Tidak Lulus = 100% − {{ $hasil->persenLulus() }} = <strong>{{ $hasil->persenTidakLulus() }}</strong></li>
            <li>{{ $hasil->status === 'Lulus' ? 'Peluang Lulus lebih dari 50%' : 'Peluang Lulus tidak lebih dari 50%' }}, sehingga hasilnya <strong>{{ $hasil->status }}</strong>.</li>
        </ol>
        <p class="chart-note mt-4">{{ $pohonLulus }} pohon menjawab Lulus dan {{ $jumlahPohon - $pohonLulus }} pohon menjawab Tidak Lulus. Peluang tepat 50% dianggap Tidak Lulus.</p>
    </section>

    <section class="panel overflow-hidden" aria-labelledby="pohon-title">
        <div class="table-heading"><div><h2 id="pohon-title" class="section-title">3. Rincian tiap pohon</h2><p>Buka jalur untuk melihat pertanyaan yang dilalui. Jawaban "ya" menuju cabang kiri dan "tidak" menuju cabang kanan. Jumlah data dihitung dari data latih yang dipakai pohon itu.</p></div></div>
        <div class="overflow-x-auto" role="region" aria-label="Rincian tiap pohon" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Pohon</th><th scope="col" class="text-right">Peluang Lulus</th><th scope="col" class="text-right">Peluang Tidak Lulus</th><th scope="col">Jawaban</th><th scope="col" class="w-full">Jalur keputusan</th></tr></thead>
                <tbody>
                    @foreach ($hasil->rincian_pohon as $pohon)
                        <tr class="*:align-top">
                            <th scope="row" class="tabular-nums">{{ $pohon['nomor'] }}</th>
                            <td class="text-right tabular-nums">{{ $utuh(round($pohon['peluang_lulus'], 6)) }}</td>
                            <td class="text-right tabular-nums">{{ $utuh(round(1 - $pohon['peluang_lulus'], 6)) }}</td>
                            <td><x-status :value="$pohon['kelas']" :compact="true" /></td>
                            <td>
                                <details class="klasifikasi-jalur">
                                    <summary>Lihat {{ count($pohon['jalur']) }} pertanyaan</summary>
                                    <ol>
                                        @foreach ($pohon['jalur'] as $langkah)
                                            <li>{{ $nama[$langkah['atribut']] }} {{ $angka($langkah['nilai']) }} ≤ {{ $utuh($langkah['batas']) }}? <strong>{{ $langkah['arah'] === 'kiri' ? 'Ya, ke kiri' : 'Tidak, ke kanan' }}</strong><small>{{ $langkah['jumlah_data'] }} data: {{ $langkah['jumlah_lulus'] }} Lulus, {{ $langkah['jumlah_tidak_lulus'] }} Tidak Lulus · gini {{ $angka($langkah['gini'], 6) }}</small></li>
                                        @endforeach
                                        <li>Akhir jalur: {{ $pohon['daun']['jumlah_lulus'] }} Lulus dari {{ $pohon['daun']['jumlah_data'] }} data = <strong>{{ $utuh(round($pohon['peluang_lulus'], 6)) }}</strong><small>{{ $pohon['daun']['jumlah_tidak_lulus'] }} Tidak Lulus · gini {{ $angka($pohon['daun']['gini'], 6) }}</small></li>
                                    </ol>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50 font-semibold"><tr><th scope="row">Jumlah</th><td class="text-right tabular-nums">{{ $utuh(round($jumlahPeluang, 6)) }}</td><td class="text-right tabular-nums">{{ $utuh(round($jumlahPohon - $jumlahPeluang, 6)) }}</td><td colspan="2">Dibagi {{ $jumlahPohon }}: peluang Lulus {{ $hasil->persenLulus() }} dan Tidak Lulus {{ $hasil->persenTidakLulus() }}</td></tr></tfoot>
            </table>
        </div>
    </section>
</x-layout>
