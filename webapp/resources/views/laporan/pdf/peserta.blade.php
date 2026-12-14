@extends('laporan.pdf.layout')

@section('content')
    <p class="meta">Angkatan: {{ $selected?->nama_angkatan ?? 'Semua angkatan' }} · Jumlah peserta: {{ $total }} · Pencarian: {{ $filters['q'] ?? 'Semua' }}</p>
    <p class="meta"><span class="dot"></span>Di bawah batas: kehadiran &lt;{{ $standards['persen_kehadiran'] }}% atau nilai akademik di bawah KKM kurikulum angkatan (default 70 bila materi belum dipetakan). Hasil klasifikasi memakai hasil terakhir setiap peserta.</p>
    <table style="table-layout:auto">
        <thead>
            <tr>
                @foreach ($pdfColumns as $key => $label)
                    <th style="width:{{ match ($key) { 'no' => 2, 'nomor_peserta' => 11, 'nama_lengkap' => 12, 'nilai_rendah' => 15, default => 6 } }}%">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($pdfColumns as $key => $label)
                        <td @class(['number' => isset($standards[$key]) || in_array($key, ['no', 'nilai_akhir_rata', 'peluang_lulus']), 'identifier' => $key === 'nomor_peserta'])>
                            <span @class(['low' => isset($row['standards'][$key]) && $row[$key] !== null && $row[$key] < $row['standards'][$key]])>{{ is_float($row[$key]) ? number_format($row[$key], 2, ',', '.') : ($row[$key] ?? '—') }}</span>
                        </td>
                    @endforeach
                </tr>
                @if ($row['nilai_diperbarui'])
                    <tr><td colspan="{{ count($pdfColumns) }}" class="note">{{ $row['nomor_peserta'] }}: nilai sudah berubah setelah klasifikasi. Jalankan klasifikasi lagi.</td></tr>
                @endif
            @empty
                <tr><td colspan="{{ count($pdfColumns) }}" style="text-align:center;padding:20px">Tidak ada peserta yang sesuai filter laporan.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="meta">Nilai akhir rata-rata dihitung dari lima komponen akademik tanpa kehadiran. Hasil klasifikasi adalah bahan peninjauan staf. Status resmi dicatat terpisah.</p>
    <div class="signature keep">Disusun oleh,<br>Bagian Akademik Advokat Propindo<br><br>{{ $printedBy }}</div>
@endsection
