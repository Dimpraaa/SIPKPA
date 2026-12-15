<x-layout title="Opsi Pengembang" description="Latih model klasifikasi, periksa hasil ujinya, lalu pilih model yang dipakai untuk klasifikasi." page="model">
    @php
        $isAdmin = auth()->user()->role === 'admin_akademik';
        $lulus = (int) ($jumlahData['Lulus'] ?? 0);
        $tidakLulus = (int) ($jumlahData['Tidak Lulus'] ?? 0);
    @endphp

    @if ($modelAktif)
        <section class="model-active-banner mb-6" aria-labelledby="model-aktif-title">
            <div class="min-w-0">
                <p class="eyebrow">Model yang sedang dipakai</p>
                <h2 id="model-aktif-title">{{ $modelAktif->nama_model }}</h2>
                <p>Dilatih {{ $modelAktif->created_at->format('d/m/Y H:i') }} dengan {{ $modelAktif->jumlah_data_latih }} data latih dan diuji dengan {{ $modelAktif->jumlah_data_uji }} data uji.</p>
            </div>
            <div class="model-active-score">
                <span>Akurasi pada data uji</span>
                <strong><x-score :value="$modelAktif->akurasi" :percentage="true" /></strong>
                <a class="text-xs font-semibold underline underline-offset-4" href="{{ route('pengembang.show', $modelAktif) }}">Lihat hasil uji</a>
            </div>
        </section>
    @else
        <p class="context-note mb-6">Belum ada model yang dipakai. {{ $isAdmin ? ($models->total() ? 'Buka salah satu model, periksa hasil ujinya, lalu aktifkan.' : 'Latih model pertama melalui formulir di bawah.') : 'Admin akademik perlu melatih dan mengaktifkan model terlebih dahulu.' }}</p>
    @endif

    @if ($isAdmin)
        <section class="panel form-section mb-6 p-6" aria-labelledby="latih-title">
            <div class="form-section-heading">
                <div>
                    <h2 id="latih-title">Latih model baru</h2>
                    <p>Data yang dipakai: peserta angkatan selesai dengan enam nilai lengkap dan status resmi Lulus atau Tidak Lulus. Saat ini ada <strong>{{ $lulus + $tidakLulus }} peserta</strong> ({{ $lulus }} Lulus, {{ $tidakLulus }} Tidak Lulus).</p>
                </div>
            </div>
            <form method="POST" action="{{ route('pengembang.store') }}" data-busy class="grid gap-5">
                @csrf
                <div class="max-w-xl"><x-field name="nama_model" label="Nama model" placeholder="Contoh: Model Desember 2026" maxlength="255" /></div>
                <p class="chart-note">Pengaturan model tetap: 100 pohon keputusan, 80% data untuk melatih, dan 20% data untuk menguji. Model baru belum dipakai sebelum diaktifkan.</p>
                <div class="form-actions"><button type="submit" class="btn">Latih dan uji model</button></div>
            </form>
        </section>
    @endif

    <section class="panel overflow-hidden" aria-labelledby="daftar-model-title">
        <div class="table-heading"><div><h2 id="daftar-model-title" class="section-title">Daftar model</h2><p>Angka di bawah berasal dari data uji, yaitu data yang tidak dipakai saat melatih.</p></div></div>
        <div class="overflow-x-auto" role="region" aria-label="Tabel daftar model" tabindex="0">
            <table class="w-full">
                <thead class="bg-slate-50"><tr><th scope="col">Model</th><th scope="col">Dilatih</th><th scope="col" class="text-right">Data latih / uji</th><th scope="col" class="text-right">Akurasi</th><th scope="col" class="text-right">Tidak Lulus terdeteksi</th><th scope="col">Keadaan</th><th scope="col" class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($models as $model)
                        <tr @class(['model-comparison-active' => $model->aktif])>
                            <td class="font-semibold">{{ $model->nama_model }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $model->created_at->format('d/m/Y H:i') }}<p class="mt-1 text-xs text-slate-500">{{ $model->pembuat->nama_lengkap }}</p></td>
                            <td class="text-right tabular-nums">{{ $model->jumlah_data_latih }} / {{ $model->jumlah_data_uji }}</td>
                            <td class="text-right"><x-score :value="$model->akurasi" :percentage="true" /></td>
                            <td class="text-right tabular-nums">{{ $model->matriks['TP'] }} dari {{ $model->matriks['TP'] + $model->matriks['FN'] }}</td>
                            <td>@if ($model->aktif)<x-status value="aktif" />@else<span class="text-xs text-slate-500">Tidak dipakai</span>@endif</td>
                            <td class="text-right"><a class="peserta-detail whitespace-nowrap" href="{{ route('pengembang.show', $model) }}" aria-label="Lihat hasil uji {{ $model->nama_model }}">Hasil uji</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">Belum ada model. {{ $isAdmin ? 'Isi nama model, lalu pilih Latih dan uji model.' : 'Hasil uji tampil setelah admin akademik melatih model.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer">{{ $models->onEachSide(1)->links() }}</div>
    </section>
</x-layout>
