@extends('laporan.pdf.layout')

@section('content')
    <p class="meta" style="text-align:center">Ringkasan penilaian dan hasil klasifikasi kelulusan peserta PKPA</p>
    <table class="no-border">
        <tr>
            <td style="width:18%">Nomor peserta</td><td class="identifier" style="width:32%">: {{ $peserta->nomor_peserta }}</td>
            <td style="width:17%">Angkatan</td><td>: {{ $peserta->angkatan->nama_angkatan }}</td>
        </tr>
        <tr>
            <td>Nama lengkap</td><td>: {{ $peserta->nama_lengkap }}</td>
            <td>Periode</td><td>: {{ $peserta->angkatan->tanggal_mulai->format('d/m/Y') }}–{{ $peserta->angkatan->tanggal_selesai->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td>Asal kampus S1</td><td>: {{ $peserta->asal_kampus_s1 }}</td>
            <td>IPK S1</td><td>: {{ number_format((float) $peserta->ipk_s1, 2, ',', '.') }}</td>
        </tr>
    </table>

    <h3>Penilaian akademik</h3>
    <table class="no-border">
        <tr>
            <td style="width:52%;padding:0"><img src="{{ $radarImage }}" alt="Radar penilaian peserta" style="width:290px;height:215px"></td>
            <td style="padding:0">
                <table>
                    <thead><tr><th>Komponen</th><th class="number">Nilai</th><th class="number">KKM</th></tr></thead>
                    <tbody>
                        @foreach ($features as $key => $label)
                            <tr>
                                <td>{{ $label }}</td>
                                <td class="number"><span @class(['low' => $row[$key] !== null && $row[$key] < $standards[$key]])>{{ $row[$key] === null ? 'kosong' : number_format($row[$key], 2, ',', '.') }}</span></td>
                                <td class="number">{{ $standards[$key] }}{{ $key === 'persen_kehadiran' ? '%' : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p><strong>Nilai akhir rata-rata: {{ $peserta->penilaian->nilai_akhir_rata === null ? '—' : number_format((float) $peserta->penilaian->nilai_akhir_rata, 2, ',', '.') }}</strong></p>
                <p class="muted">Rata-rata lima nilai akademik, tanpa kehadiran.</p>
            </td>
        </tr>
    </table>
    <p><span class="dot"></span>Nilai berwarna merah berada di bawah KKM kurikulum angkatan (kehadiran: minimum {{ $standards['persen_kehadiran'] }}%).</p>
    @if (in_array(null, array_intersect_key($row, $features), true))
        <p class="muted">Nilai yang kosong digambar di titik tengah grafik. Nilai itu belum diisi dan bukan nol.</p>
    @endif
    <p><strong>Status resmi: {{ $peserta->penilaian->status_aktual }}</strong></p>

    <h3>Hasil klasifikasi kelulusan</h3>
    @if ($peserta->klasifikasiTerbaru)
        <table>
            <thead><tr><th>Hasil</th><th>Peluang Lulus</th><th>Peluang Tidak Lulus</th><th>Model</th><th>Waktu</th></tr></thead>
            <tbody>
                <tr>
                    <td>{{ $row['hasil_klasifikasi'] }}</td>
                    <td>{{ $peserta->klasifikasiTerbaru->persenLulus() }}</td>
                    <td>{{ $peserta->klasifikasiTerbaru->persenTidakLulus() }}</td>
                    <td>{{ $row['model'] }}</td>
                    <td>{{ $row['waktu_klasifikasi'] }}</td>
                </tr>
            </tbody>
        </table>
        @if ($row['nilai_diperbarui'])
            <p class="low">Nilai sudah berubah setelah hasil ini dibuat. Jalankan klasifikasi lagi.</p>
        @endif
    @else
        <p>Belum ada hasil klasifikasi.</p>
    @endif
    <p class="meta">Kartu ini menggunakan penilaian yang tercatat saat dicetak. Hasil klasifikasi adalah bahan peninjauan dan tidak mengubah status resmi.</p>
    <div class="signature keep">Bagian Akademik Advokat Propindo<br>Dicetak {{ $printedAt->translatedFormat('d F Y') }}<br><br><br>{{ $printedBy }}</div>
@endsection
