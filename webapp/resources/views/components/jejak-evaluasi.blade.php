@props(['hasil', 'fakta' => true])
@php
    $snapshot = $hasil->snapshot_fakta ?? [];
    $faktaAwal = $snapshot['fakta_awal'] ?? [];
@endphp
<div {{ $attributes->merge(['class' => 'jejak-evaluasi']) }}>
    <dl class="jejak-ringkasan">
        <div><dt>Kesimpulan</dt><dd><x-status :value="$hasil->status" :compact="true" /></dd></div>
        <div><dt>Versi aturan</dt><dd>{{ $hasil->versi?->kode_versi ?? 'Belum tersedia' }}</dd></div>
        <div><dt>Waktu evaluasi</dt><dd class="tabular-nums">{{ $hasil->waktu_evaluasi->format('d/m/Y H:i:s') }}</dd></div>
        <div><dt>Dijalankan oleh</dt><dd>{{ $hasil->petugas?->nama_lengkap ?? '—' }}</dd></div>
    </dl>
    <p class="jejak-alasan">{{ $hasil->keterangan }}</p>
    <ol class="jejak-langkah" aria-label="Jejak aturan yang dijalankan">
        @forelse ($hasil->jejak as $langkah)
            <li>
                <span class="jejak-siklus">Siklus {{ $langkah->siklus }}</span>
                <p>Aturan terpenuhi: <strong>{{ implode(', ', $langkah->aturan_terpenuhi) }}</strong>@if (count($langkah->aturan_terpenuhi) > 1) <span class="text-amber-800">(konflik; dipilih prioritas tertinggi)</span>@endif</p>
                <p>Dijalankan: <strong>{{ $langkah->kode_aturan }}</strong> → fakta baru
                    @foreach (\Illuminate\Support\Arr::except($langkah->fakta_baru, ['keterangan']) as $nama => $nilai)<code>{{ $nama }} = {{ is_bool($nilai) ? ($nilai ? 'benar' : 'salah') : $nilai }}</code>@endforeach
                </p>
            </li>
        @empty
            <li><p>Tidak ada aturan yang terpenuhi.</p></li>
        @endforelse
    </ol>
    @if ($fakta && $faktaAwal)
        <details class="jejak-fakta">
            <summary>Snapshot fakta saat evaluasi</summary>
            <dl>
                @foreach (\App\Services\ForwardChainingEngine::FAKTA_ANGKA as $nama => $label)
                    @if (array_key_exists($nama, $faktaAwal))
                        <div><dt>{{ $label }}</dt><dd class="tabular-nums">{{ $faktaAwal[$nama] === null ? 'kosong' : (is_numeric($faktaAwal[$nama]) ? number_format((float) $faktaAwal[$nama], 2, ',', '.') : $faktaAwal[$nama]) }}</dd></div>
                    @endif
                @endforeach
            </dl>
            <p class="mt-2 text-xs text-slate-600">Kurikulum: {{ $snapshot['kurikulum'] ?? '—' }} · Status aktual saat evaluasi: {{ $snapshot['status_aktual'] ?? 'Belum dinilai' }}</p>
        </details>
    @endif
</div>
