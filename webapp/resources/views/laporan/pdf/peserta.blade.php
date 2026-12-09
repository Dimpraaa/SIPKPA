@extends('laporan.pdf.layout')

@section('content')
    <p class="meta">Angkatan: {{ $selected?->nama_angkatan ?? 'Semua angkatan' }} · Jumlah peserta: {{ $total }} · Pencarian: {{ $filters['q'] ?? 'Semua' }}@if ($risiko && ! empty($filters['status'])) · Hasil evaluasi: {{ $filters['status'] }}@endif</p>
    <p class="meta"><span class="dot"></span>Di bawah batas: kehadiran &lt;{{ $standards['persen_kehadiran'] }}% atau nilai akademik di bawah KKM kurikulum angkatan (default 70 bila materi belum dipetakan). Hasil evaluasi Forward Chaining menggunakan evaluasi terakhir setiap peserta.</p>
    <table>
        <thead>
            <tr>
                @foreach ($pdfColumns as $key => $label)
                    <th @if ($key === 'no') style="width:18px" @elseif ($key === 'nama_lengkap') style="width:85px" @elseif ($key === 'nomor_peserta') style="width:83px" @endif>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($pdfColumns as $key => $label)
                        <td @class(['number' => isset($standards[$key]) || in_array($key, ['no', 'nilai_akhir_rata']), 'identifier' => $key === 'nomor_peserta'])>
                            <span @class(['low' => isset($row['standards'][$key]) && $row[$key] !== null && $row[$key] < $row['standards'][$key]])>{{ is_float($row[$key]) ? number_format($row[$key], 2, ',', '.') : ($row[$key] ?? '—') }}</span>
                        </td>
                    @endforeach
                </tr>
                @if ($row['alasan'])
                    <tr>
                        <td colspan="{{ count($pdfColumns) }}" class="note">
                            <strong>{{ $row['nomor_peserta'] }} · Versi aturan: {{ $row['versi_aturan'] ?? '—' }} · {{ $row['waktu_evaluasi'] }}</strong><br>
                            Alasan: {{ $row['alasan'] }}
                            @if ($row['nilai_diperbarui'])<br>Nilai telah diperbarui setelah evaluasi. Jalankan evaluasi ulang.@endif
                        </td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ count($pdfColumns) }}" style="text-align:center;padding:20px">Tidak ada peserta yang sesuai filter laporan.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="meta">Nilai akhir rata-rata dihitung dari lima komponen akademik tanpa kehadiran. Hasil evaluasi Forward Chaining merupakan bahan pemeriksaan staf; status kelulusan aktual dicatat secara terpisah.</p>
    <div class="signature keep">Disusun oleh,<br>Bagian Akademik Advokat Propindo<br><br>{{ $printedBy }}</div>
@endsection
