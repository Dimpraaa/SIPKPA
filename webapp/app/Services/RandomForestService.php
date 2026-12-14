<?php

namespace App\Services;

use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Penghubung ke layanan Python. Setiap jawaban diperiksa sebelum boleh disimpan. */
class RandomForestService
{
    /** Batas selisih antara rata-rata pohon dan peluang akhir (peluang disimpan 6 angka desimal). */
    private const TOLERANSI = 0.000001;

    /**
     * @param  list<array<string, mixed>>  $data  Setiap baris berisi id, enam nilai, dan status.
     * @return array<string, mixed>
     */
    public function latih(array $data): array
    {
        $hasil = $this->kirim('/api/train', ['data' => $data, ...ModelKlasifikasi::PARAMETER]);
        $aturan = [
            'lokasi_berkas' => ['required', 'string', 'max:255', 'regex:~^models/rf_model_[a-zA-Z0-9_]+\.pkl$~'],
            'parameter' => ['required', 'array'],
            'jumlah_data_latih' => ['required', 'integer', 'min:2'],
            'jumlah_data_uji' => ['required', 'integer', 'min:2'],
            'pembanding' => ['required', 'array'],
            'pembanding.kelas' => ['required', 'in:Lulus,Tidak Lulus'],
            'pengaruh_atribut' => ['required', 'array'],
            'data_model' => ['required', 'list', 'size:'.count($data)],
            'data_model.*.id' => ['required', 'integer', 'distinct'],
            'data_model.*.bagian' => ['required', 'in:latih,uji'],
            'data_model.*.hasil_uji' => ['nullable', 'in:Lulus,Tidak Lulus'],
            'data_model.*.peluang_lulus' => ['nullable', 'numeric', 'between:0,1'],
        ];
        foreach (['', 'pembanding.'] as $awalan) {
            $aturan[$awalan.'akurasi'] = ['required', 'numeric', 'between:0,100'];
            foreach (['TP', 'TN', 'FP', 'FN'] as $sel) {
                $aturan[$awalan.'matriks.'.$sel] = ['required', 'integer', 'min:0'];
            }
            foreach (HasilKlasifikasi::STATUS as $kelas) {
                foreach (['presisi', 'recall', 'f1'] as $metrik) {
                    $aturan[$awalan.'metrik_kelas.'.$kelas.'.'.$metrik] = ['required', 'numeric', 'between:0,100'];
                }
            }
        }
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $atribut) {
            $aturan['pengaruh_atribut.'.$atribut] = ['required', 'numeric', 'between:0,1'];
        }
        $this->periksa($hasil, $aturan);

        $label = array_column($data, 'status', 'id');
        $matriks = ['TP' => 0, 'TN' => 0, 'FP' => 0, 'FN' => 0];
        $jumlah = ['latih' => 0, 'uji' => 0];
        foreach ($hasil['data_model'] as $baris) {
            $jumlah[$baris['bagian']]++;
            $diuji = $baris['bagian'] === 'uji';
            if (! isset($label[$baris['id']]) || $diuji !== isset($baris['hasil_uji']) || $diuji !== isset($baris['peluang_lulus'])) {
                $this->tolakJawaban();
            }
            if ($diuji) {
                $matriks[self::selMatriks($label[$baris['id']], $baris['hasil_uji'])]++;
            }
        }
        ksort($matriks);
        $dilaporkan = $hasil['matriks'];
        ksort($dilaporkan);
        if ($jumlah['latih'] !== $hasil['jumlah_data_latih'] || $jumlah['uji'] !== $hasil['jumlah_data_uji'] || $matriks !== $dilaporkan
            || array_sum($hasil['pembanding']['matriks']) !== $jumlah['uji']
            || array_intersect_key($hasil['parameter'], ModelKlasifikasi::PARAMETER) != ModelKlasifikasi::PARAMETER) {
            $this->tolakJawaban();
        }

        return $hasil;
    }

    /**
     * @param  list<array<string, mixed>>  $data  Setiap baris berisi id dan enam nilai.
     * @return list<array{id: int, status: string, peluang_lulus: float, rincian_pohon: list<array<string, mixed>>}>
     */
    public function klasifikasikan(string $lokasiBerkas, array $data): array
    {
        $jawaban = $this->kirim('/api/predict', ['lokasi_berkas' => $lokasiBerkas, 'data' => $data]);
        $hasil = $jawaban['hasil'] ?? null;
        if (($jawaban['lokasi_berkas'] ?? null) !== $lokasiBerkas || ! is_array($hasil) || ! array_is_list($hasil)
            || array_column($hasil, 'id') !== array_column($data, 'id')) {
            $this->tolakJawaban();
        }
        foreach ($hasil as $indeks => $baris) {
            $this->periksaRincian($baris, $data[$indeks]);
        }

        return $hasil;
    }

    /** Sel confusion matrix dengan Tidak Lulus sebagai kelas yang dicari. */
    public static function selMatriks(string $label, string $hasil): string
    {
        return match (true) {
            $label === 'Tidak Lulus' => $hasil === 'Tidak Lulus' ? 'TP' : 'FN',
            default => $hasil === 'Tidak Lulus' ? 'FP' : 'TN',
        };
    }

    /**
     * Memastikan ada 100 pohon, jalurnya memakai nilai peserta, dan rata-ratanya sama dengan peluang akhir.
     *
     * @param  array<string, mixed>  $baris
     * @param  array<string, mixed>  $nilai
     */
    private function periksaRincian(array $baris, array $nilai): void
    {
        $peluang = $baris['peluang_lulus'] ?? null;
        $pohon = $baris['rincian_pohon'] ?? null;
        if (! is_numeric($peluang) || ! is_array($pohon) || ! array_is_list($pohon) || count($pohon) !== ModelKlasifikasi::PARAMETER['n_estimators']
            || ($baris['status'] ?? null) !== ($peluang > 0.5 ? 'Lulus' : 'Tidak Lulus')) {
            $this->tolakJawaban();
        }
        $jumlah = 0.0;
        foreach ($pohon as $indeks => $item) {
            $peluangPohon = $item['peluang_lulus'] ?? null;
            if (($item['nomor'] ?? null) !== $indeks + 1 || ! is_numeric($peluangPohon) || $peluangPohon < 0 || $peluangPohon > 1
                || ($item['kelas'] ?? null) !== ($peluangPohon > 0.5 ? 'Lulus' : 'Tidak Lulus')
                || ! is_array($item['jalur'] ?? null) || ! $this->simpulLengkap($item['daun'] ?? null)) {
                $this->tolakJawaban();
            }
            foreach ($item['jalur'] as $langkah) {
                $atribut = $langkah['atribut'] ?? null;
                if (! is_string($atribut) || ! isset(PenilaianPkpa::FEATURE_LABELS[$atribut]) || ! is_numeric($langkah['batas'] ?? null)
                    || abs(($langkah['nilai'] ?? INF) - $nilai[$atribut]) > self::TOLERANSI
                    || ! in_array($langkah['arah'] ?? null, ['kiri', 'kanan'], true) || ! $this->simpulLengkap($langkah)) {
                    $this->tolakJawaban();
                }
            }
            $jumlah += $peluangPohon;
        }
        if (abs($jumlah / count($pohon) - $peluang) > self::TOLERANSI) {
            $this->tolakJawaban();
        }
    }

    private function simpulLengkap(mixed $simpul): bool
    {
        return is_array($simpul) && is_numeric($simpul['gini'] ?? null) && is_int($simpul['jumlah_data'] ?? null)
            && is_int($simpul['jumlah_lulus'] ?? null) && is_int($simpul['jumlah_tidak_lulus'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $isi
     * @return array<string, mixed>
     */
    private function kirim(string $alamat, array $isi): array
    {
        try {
            $jawaban = Http::baseUrl(rtrim(config('services.ml.url'), '/'))->acceptJson()
                ->connectTimeout(3)->timeout((int) config('services.ml.timeout'))->post($alamat, $isi);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['klasifikasi' => 'Layanan klasifikasi belum menyala atau tidak dapat dijangkau. Nyalakan layanan Python, lalu coba lagi. Tidak ada data yang disimpan.']);
        }
        if (! $jawaban->successful()) {
            $rincian = $jawaban->json('detail');
            throw ValidationException::withMessages(['klasifikasi' => match ($jawaban->status()) {
                404 => 'Berkas model tidak ditemukan. Latih model baru atau aktifkan model lain. Tidak ada hasil yang disimpan.',
                503 => 'Berkas model rusak. Latih model baru. Tidak ada hasil yang disimpan.',
                default => 'Layanan klasifikasi menolak permintaan. '.(is_string($rincian) ? $rincian : 'Periksa kelengkapan nilai peserta.'),
            }]);
        }
        $hasil = $jawaban->json();
        if (! is_array($hasil)) {
            $this->tolakJawaban();
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $hasil
     * @param  array<string, list<string>>  $aturan
     */
    private function periksa(array $hasil, array $aturan): void
    {
        if (Validator::make($hasil, $aturan)->fails()) {
            $this->tolakJawaban();
        }
    }

    private function tolakJawaban(): never
    {
        throw ValidationException::withMessages(['klasifikasi' => 'Jawaban layanan klasifikasi tidak lengkap atau tidak cocok. Tidak ada data yang disimpan. Coba lagi.']);
    }
}
