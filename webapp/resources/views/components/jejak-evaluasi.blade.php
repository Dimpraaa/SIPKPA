@props(['hasil', 'fakta' => true])
@php
    $snapshot = $hasil->snapshot_fakta ?? [];
    $faktaAwal = $snapshot['fakta_awal'] ?? [];
    $kkmDefault = $snapshot['kkm_default'] ?? [];
    $engine = \App\Services\ForwardChainingEngine::class;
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
            @php($faktaBaru = \Illuminate\Support\Arr::except($langkah->fakta_baru, ['keterangan']))
            <li @class(['jejak-kesimpulan' => array_key_exists('status', $faktaBaru)])>
                <span class="jejak-siklus">Siklus {{ $langkah->siklus }}</span>
                <p>Dijalankan <strong>{{ $langkah->kode_aturan }}</strong> →
                    @foreach ($faktaBaru as $nama => $nilai)<span class="jejak-fakta-baru">{{ $engine::uraikanHasil($nama, is_bool($nilai) ? ($nilai ? 'benar' : 'salah') : (string) $nilai) }}</span>@endforeach
                </p>
                @if ($langkah->aturan)<div class="jejak-catatan"><x-kondisi-aturan :kondisi="$langkah->aturan->kondisi" label="Kondisi terpenuhi:" /></div>@endif
                @if (($langkah->fakta_baru['keterangan'] ?? null) && ! array_key_exists('status', $faktaBaru))<p class="jejak-catatan">{{ $langkah->fakta_baru['keterangan'] }}</p>@endif
                <p class="jejak-catatan">Aturan terpenuhi: {{ implode(', ', $langkah->aturan_terpenuhi) }}@if (count($langkah->aturan_terpenuhi) > 1) <span class="text-amber-800">(konflik; dipilih prioritas tertinggi)</span>@endif</p>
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
                        <div><dt>{{ $label }}</dt><dd class="tabular-nums">{{ $faktaAwal[$nama] === null ? 'belum diisi' : (is_numeric($faktaAwal[$nama]) ? number_format((float) $faktaAwal[$nama], 2, ',', '.') : $faktaAwal[$nama]) }}@if (in_array($nama, $kkmDefault, true)) <span class="jejak-default">(default)</span>@endif</dd></div>
                    @endif
                @endforeach
            </dl>
            @if ($kkmDefault)<p class="mt-2 text-xs text-slate-600">(default) = KKM default {{ \App\Models\MateriKurikulum::KKM_DEFAULT }} karena komponen belum dipetakan pada kurikulum angkatan.</p>@endif
            <p class="mt-2 text-xs text-slate-600">Kurikulum: {{ $snapshot['kurikulum'] ?? '—' }} · Status aktual saat evaluasi: {{ $snapshot['status_aktual'] ?? 'Belum dinilai' }}</p>
        </details>
    @endif
</div>
