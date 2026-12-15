<x-layout :title="$model->nama_model" description="Hasil uji model pada peserta yang tidak dipakai saat melatih." page="model">
    @php
        $m = $model->matriks;
        $gagal = $model->metrik_kelas['Tidak Lulus'];
        $banding = $model->pembanding;
        $penjelasan = [
            'persen_kehadiran' => 'Persentase kehadiran peserta selama PKPA.',
            'nilai_kode_etik' => 'Nilai pemahaman kode etik advokat.',
            'nilai_hukum_acara' => 'Nilai materi hukum acara.',
            'nilai_tugas_praktik' => 'Nilai tugas praktik yang dikerjakan peserta.',
            'nilai_keaktifan' => 'Nilai keaktifan peserta selama kegiatan.',
            'nilai_simulasi_upa' => 'Nilai latihan menghadapi Ujian Profesi Advokat (UPA).',
        ];
    @endphp
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-3">
            <a class="btn-secondary" href="{{ route('pengembang.index') }}"><x-icon name="chevron-left" /> Daftar model</a>
            @if ($model->aktif)
                <x-status value="aktif" />
            @elseif (auth()->user()->role === 'admin_akademik')
                <form method="POST" action="{{ route('pengembang.activate', $model) }}" data-busy>
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn">Aktifkan model ini</button>
                </form>
            @endif
        </div>
    </x-slot:actions>

    <section class="panel mb-6 overflow-hidden" aria-labelledby="ringkas-title">
        <div class="section-heading"><div><h2 id="ringkas-title" class="section-title">Hasil uji</h2><p>{{ $model->jumlah_data_latih }} peserta dipakai untuk melatih dan {{ $model->jumlah_data_uji }} peserta lain dipakai untuk menguji. Hasil model dibandingkan dengan status resmi peserta.</p></div></div>
        <dl class="metric-strip">
            <div><dt>Akurasi</dt><dd><x-score :value="$model->akurasi" :percentage="true" /></dd><p>{{ $m['TP'] + $m['TN'] }} dari {{ $model->jumlah_data_uji }} hasil benar.</p></div>
            <div><dt>Tidak Lulus yang terdeteksi (Recall)</dt><dd><x-score :value="$gagal['recall']" :percentage="true" /></dd><p>{{ $m['TP'] }} dari {{ $m['TP'] + $m['FN'] }} peserta Tidak Lulus ditemukan.</p></div>
            <div><dt>Ketepatan hasil Tidak Lulus (Presisi)</dt><dd><x-score :value="$gagal['presisi']" :percentage="true" /></dd><p>{{ $m['TP'] }} dari {{ $m['TP'] + $m['FP'] }} hasil Tidak Lulus benar.</p></div>
            <div><dt>Gabungan keduanya (F1)</dt><dd><x-score :value="$gagal['f1']" :percentage="true" /></dd><p>Dihitung untuk kelas Tidak Lulus.</p></div>
        </dl>
    </section>

    <div class="analytics-grid mb-6">
        <section class="panel overflow-hidden" aria-labelledby="matriks-title">
            <div class="section-heading"><div><h2 id="matriks-title" class="section-title">Hasil model dan status resmi (Confusion Matrix)</h2><p>Jumlah peserta pada data uji.</p></div></div>
            <div class="overflow-x-auto" role="region" aria-label="Confusion matrix" tabindex="0">
                <table class="w-full">
                    <thead class="bg-slate-50"><tr><th scope="col">Status resmi</th><th scope="col" class="text-right">Hasil model:<br>Tidak Lulus</th><th scope="col" class="text-right">Hasil model:<br>Lulus</th></tr></thead>
                    <tbody>
                        <tr><th scope="row">Tidak Lulus</th><td class="text-right"><strong class="text-lg tabular-nums">{{ $m['TP'] }}</strong><p class="text-xs text-slate-600">Benar terdeteksi (TP)</p></td><td class="text-right"><strong class="text-lg tabular-nums">{{ $m['FN'] }}</strong><p class="text-xs text-slate-600">Terlewat (FN)</p></td></tr>
                        <tr><th scope="row">Lulus</th><td class="text-right"><strong class="text-lg tabular-nums">{{ $m['FP'] }}</strong><p class="text-xs text-slate-600">Salah ditandai (FP)</p></td><td class="text-right"><strong class="text-lg tabular-nums">{{ $m['TN'] }}</strong><p class="text-xs text-slate-600">Benar Lulus (TN)</p></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel overflow-hidden" aria-labelledby="kelas-title">
            <div class="section-heading"><div><h2 id="kelas-title" class="section-title">Ukuran tiap kelas</h2><p>Pembanding selalu menjawab {{ $banding['kelas'] }}, kelas terbanyak pada data latih, tanpa melihat nilai peserta.</p></div></div>
            <div class="overflow-x-auto" role="region" aria-label="Ukuran tiap kelas dan pembanding" tabindex="0">
                <table class="w-full">
                    <thead class="bg-slate-50"><tr><th scope="col">Ukuran</th><th scope="col" class="text-right">Model ini</th><th scope="col" class="text-right">Pembanding</th></tr></thead>
                    <tbody>
                        <tr><th scope="row">Akurasi</th><td class="text-right font-semibold"><x-score :value="$model->akurasi" :percentage="true" /></td><td class="text-right"><x-score :value="$banding['akurasi']" :percentage="true" /></td></tr>
                        @foreach (['Tidak Lulus', 'Lulus'] as $kelas)
                            @foreach (['presisi' => 'Presisi', 'recall' => 'Recall', 'f1' => 'F1'] as $kunci => $label)
                                <tr><th scope="row">{{ $label }} · {{ $kelas }}</th><td class="text-right font-semibold"><x-score :value="$model->metrik_kelas[$kelas][$kunci]" :percentage="true" /></td><td class="text-right"><x-score :value="$banding['metrik_kelas'][$kelas][$kunci]" :percentage="true" /></td></tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="panel mb-6 overflow-hidden" aria-labelledby="atribut-title">
        <div class="section-heading"><div><h2 id="atribut-title" class="section-title">Enam nilai yang dibaca model</h2><p>Pengaruh menunjukkan seberapa besar sebuah nilai membantu pohon memisahkan peserta Lulus dan Tidak Lulus. Jumlah semuanya 100%.</p></div></div>
        <div class="overflow-x-auto" role="region" aria-label="Enam nilai dan pengaruhnya" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Nilai</th><th scope="col">Arti</th><th scope="col">Pengaruh dalam model</th></tr></thead>
                <tbody>
                    @foreach (collect($model->pengaruh_atribut)->sortDesc() as $atribut => $pengaruh)
                        <tr><th scope="row">{{ $features[$atribut] }}</th><td class="min-w-56">{{ $penjelasan[$atribut] }}</td><td class="min-w-40"><x-score :value="$pengaruh * 100" :percentage="true" /><div class="metric-meter" aria-hidden="true"><span style="width: {{ round($pengaruh * 100, 2) }}%"></span></div></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="chart-note px-6 py-4">Nama, jenis kelamin, kampus, IPK, KKM, dan status resmi tidak dibaca model saat mengklasifikasi peserta.</p>
    </section>

    <section class="panel mb-6 overflow-hidden" aria-labelledby="uji-title">
        <div class="table-heading"><div><h2 id="uji-title" class="section-title">Peserta pada data uji</h2><p>Nilai dan status resmi yang tercatat saat model dilatih. {{ $m['FP'] + $m['FN'] }} hasil berbeda dengan status resmi.</p></div><span class="text-xs text-slate-600">{{ $dataUji->count() }} peserta</span></div>
        <div class="recap-table-scroll" role="region" aria-label="Tabel data uji" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Peserta</th>@foreach ($features as $label)<th scope="col" class="text-right">{{ $label }}</th>@endforeach<th scope="col">Status resmi</th><th scope="col">Hasil model</th><th scope="col" class="text-right">Peluang Lulus</th><th scope="col">Keterangan</th></tr></thead>
                <tbody>
                    @foreach ($dataUji as $baris)
                        <tr>
                            <td class="whitespace-nowrap"><a class="link" href="{{ route('peserta.show', $baris->peserta) }}">{{ $baris->peserta->nama_lengkap }}</a><p class="mt-1 text-xs text-slate-500">{{ $baris->peserta->nomor_peserta }}</p></td>
                            @foreach (array_keys($features) as $atribut)<td class="text-right"><x-score :value="$baris->nilai[$atribut]" /></td>@endforeach
                            <td><x-status :value="$baris->label" /></td>
                            <td><x-status :value="$baris->hasil_uji" /></td>
                            <td class="text-right"><x-score :value="$baris->peluang_lulus * 100" :percentage="true" /></td>
                            <td @class(['whitespace-nowrap', 'font-semibold text-red-700' => $baris->label !== $baris->hasil_uji])>{{ $baris->label === $baris->hasil_uji ? 'Sama' : 'Berbeda' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <details class="panel model-diagnostics">
        <summary>Pengaturan pelatihan</summary>
        <dl class="grid gap-4 p-6 text-sm sm:grid-cols-3">
            @foreach ([
                'Jumlah pohon' => $model->parameter['n_estimators'],
                'Kedalaman pohon' => $model->parameter['max_depth'] ?? 'Tidak dibatasi',
                'Cara memilih pemisah' => 'Gini, 2 nilai acak dari 6 pada setiap cabang',
                'Data tiap pohon' => 'Diambil acak dari data latih dan boleh berulang',
                'Pembagian data' => '80% latih dan 20% uji, perbandingan kelas dijaga',
                'Nomor acak tetap' => $model->parameter['random_state'],
                'Dilatih oleh' => $model->pembuat->nama_lengkap,
                'Waktu pelatihan' => $model->created_at->format('d/m/Y H:i'),
            ] as $label => $isi)
                <div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 font-medium">{{ $isi }}</dd></div>
            @endforeach
        </dl>
    </details>
</x-layout>
