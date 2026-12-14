<dialog id="peringatan-detail-{{ $row['id'] }}" class="klasifikasi-dialog" aria-labelledby="peringatan-detail-title-{{ $row['id'] }}" aria-describedby="peringatan-detail-description-{{ $row['id'] }}">
    <div class="klasifikasi-dialog-header">
        <div class="min-w-0">
            <p class="klasifikasi-eyebrow">Detail pemantauan</p>
            <h2 id="peringatan-detail-title-{{ $row['id'] }}" class="mt-1 text-lg font-semibold">{{ $row['nama_lengkap'] }}</h2>
            <p class="mt-1 text-xs text-slate-600">{{ $row['nomor_peserta'] }} · {{ $row['angkatan'] }}</p>
        </div>
        <form method="dialog"><button type="submit" class="btn-secondary" autofocus>Tutup</button></form>
    </div>
    <div class="klasifikasi-dialog-body">
        <p id="peringatan-detail-description-{{ $row['id'] }}" class="text-sm leading-6 text-slate-600">Nilai di bawah batas, hasil klasifikasi, dan status resmi adalah tiga informasi yang berbeda.</p>
        <section aria-labelledby="peringatan-grades-{{ $row['id'] }}">
            <h3 id="peringatan-grades-{{ $row['id'] }}" class="klasifikasi-detail-heading">Nilai terkini</h3>
            <p class="mt-2 text-xs leading-5 text-slate-600">KKM dan batas kehadiran membantu staf menemukan nilai yang rendah. Keduanya tidak dibaca model.</p>
            <dl class="klasifikasi-detail-features">
                @foreach ($features as $key => $label)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>
                            <span class="font-semibold tabular-nums"><x-score :value="$row[$key]" :percentage="$key === 'persen_kehadiran'" /></span>
                            <span class="peringatan-threshold">{{ $key === 'persen_kehadiran' ? 'Minimum' : 'KKM' }}: <x-score :value="$row['standards'][$key]" :percentage="$key === 'persen_kehadiran'" /></span>
                            @if ($row[$key] === null)
                                <span class="peringatan-condition">Nilai belum tersedia</span>
                            @elseif (in_array($key, $row['indikator'], true))
                                <span class="peringatan-condition peringatan-below">{{ $key === 'persen_kehadiran' ? 'Di bawah minimum' : 'Di bawah KKM' }}</span>
                            @else
                                <span class="peringatan-condition">{{ $key === 'persen_kehadiran' ? 'Memenuhi minimum' : 'Memenuhi KKM' }}</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-4 text-xs leading-5 text-slate-600">KKM komponen akademik mengikuti kurikulum angkatan (default 70 bila materi belum dipetakan). Batas minimal kehadiran {{ $row['standards']['persen_kehadiran'] }}%.</p>
        </section>
        <section aria-labelledby="peringatan-klasifikasi-{{ $row['id'] }}">
            <h3 id="peringatan-klasifikasi-{{ $row['id'] }}" class="klasifikasi-detail-heading">Hasil klasifikasi terbaru</h3>
            <dl class="klasifikasi-detail-results">
                <div><dt>Hasil</dt><dd><x-status :value="$row['hasil_klasifikasi']" :compact="true" /></dd></div>
                <div><dt>Peluang Lulus</dt><dd class="font-semibold"><x-score :value="$row['peluang_lulus']" :percentage="true" /></dd></div>
                <div><dt>Model</dt><dd>{{ $row['model'] }}</dd></div>
            </dl>
            <p class="mt-4 text-xs leading-5 text-slate-600">Dijalankan {{ $row['waktu_klasifikasi'] }}. <a class="link" href="{{ route('klasifikasi.show', $row['hasil_id']) }}">Lihat rincian perhitungan</a></p>
            @if ($row['nilai_diperbarui'])<p class="peringatan-stale mt-3">Nilai sudah berubah setelah hasil ini dibuat. Jalankan klasifikasi lagi.</p>@endif
        </section>
        <section aria-labelledby="peringatan-actual-{{ $row['id'] }}">
            <h3 id="peringatan-actual-{{ $row['id'] }}" class="klasifikasi-detail-heading">Status resmi</h3>
            <p class="mt-3"><x-status :value="$row['status_aktual']" :compact="true" /></p>
            <p class="mt-2 text-xs leading-5 text-slate-600">Status resmi dicatat staf dan tidak berubah karena hasil klasifikasi.</p>
        </section>
    </div>
    <div class="klasifikasi-dialog-footer">
        <div class="flex flex-wrap justify-end gap-3">
            <a class="btn-secondary" href="{{ route('klasifikasi.index', ['q' => $row['nomor_peserta']]) }}">Riwayat klasifikasi</a>
            <a class="btn" href="{{ route('peserta.show', $row['id']) }}">Profil &amp; penilaian</a>
        </div>
    </div>
</dialog>
