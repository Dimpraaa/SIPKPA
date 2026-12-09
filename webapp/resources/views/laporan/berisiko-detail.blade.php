<dialog id="peringatan-detail-{{ $row['id'] }}" class="evaluasi-dialog" aria-labelledby="peringatan-detail-title-{{ $row['id'] }}" aria-describedby="peringatan-detail-description-{{ $row['id'] }}">
    <div class="evaluasi-dialog-header">
        <div class="min-w-0">
            <p class="evaluasi-eyebrow">Detail pemantauan · Data simulasi</p>
            <h2 id="peringatan-detail-title-{{ $row['id'] }}" class="mt-1 text-lg font-semibold">{{ $row['nama_lengkap'] }}</h2>
            <p class="mt-1 text-xs text-slate-600">{{ $row['nomor_peserta'] }} · {{ $row['angkatan'] }}</p>
        </div>
        <form method="dialog"><button type="submit" class="btn-secondary" autofocus>Tutup</button></form>
    </div>
    <div class="evaluasi-dialog-body">
        <p id="peringatan-detail-description-{{ $row['id'] }}" class="text-sm leading-6 text-slate-600">Indikator penilaian, hasil evaluasi Forward Chaining, dan status kelulusan aktual merupakan tiga informasi yang berbeda.</p>
        <section aria-labelledby="peringatan-grades-{{ $row['id'] }}">
            <h3 id="peringatan-grades-{{ $row['id'] }}" class="evaluasi-detail-heading">Indikator penilaian terkini</h3>
            <p class="mt-2 text-xs leading-5 text-slate-600">KKM kurikulum angkatan dan minimum kehadiran digunakan untuk meninjau nilai, bukan menetapkan peserta pasti gagal.</p>
            <dl class="evaluasi-detail-features">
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
            <p class="mt-4 text-xs leading-5 text-slate-600">KKM komponen akademik mengikuti kurikulum angkatan (default 70 bila materi belum dipetakan; angka default merupakan asumsi simulasi). Kehadiran {{ $row['standards']['persen_kehadiran'] }}% memiliki rujukan pada ketentuan sertifikat PKPA PERADI; penerapannya sebagai aturan internal Advokat Propindo belum diverifikasi.</p>
        </section>
        <section aria-labelledby="peringatan-evaluasi-{{ $row['id'] }}">
            <h3 id="peringatan-evaluasi-{{ $row['id'] }}" class="evaluasi-detail-heading">Evaluasi Forward Chaining terbaru</h3>
            <dl class="evaluasi-detail-results">
                <div><dt>Kesimpulan</dt><dd><x-status :value="$row['status_evaluasi']" :compact="true" /></dd></div>
                <div><dt>Jejak aturan</dt><dd class="font-semibold">{{ $row['jejak'] ?? '—' }}</dd></div>
                <div><dt>Versi aturan</dt><dd>{{ $row['versi_aturan'] ?? '—' }}</dd></div>
            </dl>
            <p class="evaluasi-recommendation">{{ $row['alasan'] ?? 'Belum ada evaluasi.' }}</p>
            <dl class="evaluasi-detail-metadata">
                <div><dt>Waktu evaluasi</dt><dd class="tabular-nums">{{ $row['waktu_evaluasi'] ?? 'Belum tersedia' }}</dd></div>
            </dl>
            @if ($row['nilai_diperbarui'])<p class="peringatan-stale mt-3">Nilai telah diperbarui setelah evaluasi. Jalankan evaluasi ulang.</p>@endif
        </section>
        <section aria-labelledby="peringatan-actual-{{ $row['id'] }}">
            <h3 id="peringatan-actual-{{ $row['id'] }}" class="evaluasi-detail-heading">Status kelulusan aktual</h3>
            <p class="mt-3"><x-status :value="$row['status_aktual']" :compact="true" /></p>
            <p class="mt-2 text-xs leading-5 text-slate-600">Status aktual adalah keputusan resmi staf dan tidak ditetapkan otomatis oleh hasil evaluasi.</p>
        </section>
    </div>
    <div class="evaluasi-dialog-footer">
        <div class="flex flex-wrap justify-end gap-3">
            <a class="btn-secondary" href="{{ route('evaluasi.index', ['q' => $row['nomor_peserta']]) }}">Riwayat evaluasi</a>
            <a class="btn" href="{{ route('peserta.show', $row['id']) }}">Profil &amp; penilaian</a>
        </div>
    </div>
</dialog>
