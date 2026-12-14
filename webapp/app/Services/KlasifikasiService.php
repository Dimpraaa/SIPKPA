<?php

namespace App\Services;

use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Melatih model, mengaktifkan model, dan menyimpan hasil klasifikasi peserta. Status resmi tidak pernah diubah di sini. */
class KlasifikasiService
{
    /** Jumlah peserta per permintaan supaya jawaban berisi rincian pohon tidak terlalu besar. */
    private const PESERTA_PER_PERMINTAAN = 50;

    public function __construct(public RandomForestService $layanan) {}

    /** Penilaian yang dapat dipakai melatih: angkatan selesai, enam nilai lengkap, status resmi sudah ditentukan.
     * @return Builder<PenilaianPkpa>
     */
    public static function dataLatihan(): Builder
    {
        return PenilaianPkpa::whereIn('status_aktual', HasilKlasifikasi::STATUS)
            ->whereRelation('peserta.angkatan', 'status_angkatan', 'selesai')
            ->whereNotNull(array_keys(PenilaianPkpa::FEATURE_LABELS));
    }

    public function latih(string $namaModel, int $petugasId): ModelKlasifikasi
    {
        $penilaian = self::dataLatihan()->orderBy('id')->get();
        $jumlah = $penilaian->countBy('status_aktual');
        if ($penilaian->count() < 10 || ($jumlah['Lulus'] ?? 0) < 2 || ($jumlah['Tidak Lulus'] ?? 0) < 2) {
            throw ValidationException::withMessages(['klasifikasi' => 'Pelatihan membutuhkan minimal 10 peserta dari angkatan selesai yang nilainya lengkap, dengan sedikitnya 2 peserta berstatus Lulus dan 2 peserta berstatus Tidak Lulus.']);
        }
        $data = $penilaian->map(fn (PenilaianPkpa $item): array => [
            'id' => $item->peserta_id, ...$this->nilai($item), 'status' => $item->status_aktual,
        ])->values()->all();
        $hasil = $this->layanan->latih($data);

        return DB::transaction(function () use ($hasil, $data, $namaModel, $petugasId): ModelKlasifikasi {
            $model = ModelKlasifikasi::create([
                'dibuat_oleh' => $petugasId, 'nama_model' => $namaModel, 'aktif' => false,
                ...array_intersect_key($hasil, array_flip(['parameter', 'jumlah_data_latih', 'jumlah_data_uji', 'akurasi', 'matriks', 'metrik_kelas', 'pembanding', 'pengaruh_atribut', 'lokasi_berkas'])),
            ]);
            $sumber = array_column($data, null, 'id');
            $model->data()->createMany(array_map(fn (array $baris): array => [
                'peserta_id' => $baris['id'], 'bagian' => $baris['bagian'],
                'nilai' => array_intersect_key($sumber[$baris['id']], PenilaianPkpa::FEATURE_LABELS),
                'label' => $sumber[$baris['id']]['status'],
                'hasil_uji' => $baris['hasil_uji'] ?? null, 'peluang_lulus' => $baris['peluang_lulus'] ?? null,
            ], $hasil['data_model']));

            return $model;
        });
    }

    public function aktifkan(ModelKlasifikasi $model): void
    {
        DB::transaction(function () use ($model): void {
            ModelKlasifikasi::orderBy('id')->lockForUpdate()->get(['id']);
            ModelKlasifikasi::where('aktif', true)->update(['aktif' => false]);
            ModelKlasifikasi::whereKey($model->id)->update(['aktif' => true]);
        });
    }

    /**
     * Mengklasifikasi peserta yang keenam nilainya lengkap. Semua hasil disimpan bersama atau tidak sama sekali.
     *
     * @param  Collection<int, PesertaPkpa>  $peserta
     * @return array{Lulus: int, 'Tidak Lulus': int, dilewati: list<string>}
     */
    public function klasifikasikan(Collection $peserta, int $petugasId): array
    {
        $model = ModelKlasifikasi::yangAktif();
        if ($model === null) {
            throw ValidationException::withMessages(['klasifikasi' => 'Belum ada model aktif. Latih dan aktifkan model di halaman Model Klasifikasi.']);
        }
        [$lengkap, $belum] = $peserta->partition(fn (PesertaPkpa $item): bool => self::nilaiKosong($item->penilaian) === []);
        if ($lengkap->isEmpty()) {
            throw ValidationException::withMessages(['klasifikasi' => 'Tidak ada peserta yang keenam nilainya lengkap. Lengkapi nilai terlebih dahulu.']);
        }

        $baris = [];
        foreach ($lengkap->values()->chunk(self::PESERTA_PER_PERMINTAAN) as $kelompok) {
            $data = $kelompok->map(fn (PesertaPkpa $item): array => ['id' => $item->id, ...$this->nilai($item->penilaian)])->values()->all();
            foreach ($this->layanan->klasifikasikan($model->lokasi_berkas, $data) as $indeks => $hasil) {
                $baris[] = [
                    ...$data[$indeks], 'status' => $hasil['status'], 'peluang_lulus' => $hasil['peluang_lulus'],
                    'rincian_pohon' => json_encode($hasil['rincian_pohon'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                ];
            }
        }

        DB::transaction(function () use ($baris, $model, $petugasId): void {
            $terkini = PenilaianPkpa::whereIn('peserta_id', array_column($baris, 'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('peserta_id');
            $waktu = now();
            foreach ($baris as $item) {
                $penilaian = $terkini->get($item['id']);
                $nilai = array_intersect_key($item, PenilaianPkpa::FEATURE_LABELS);
                if ($penilaian === null || self::nilaiKosong($penilaian) !== [] || $this->nilai($penilaian) !== $nilai) {
                    throw ValidationException::withMessages(['klasifikasi' => 'Nilai peserta berubah saat klasifikasi berjalan. Tidak ada hasil yang disimpan. Jalankan klasifikasi sekali lagi.']);
                }
                DB::table('hasil_klasifikasi')->insert([
                    'peserta_id' => $item['id'], 'model_id' => $model->id, 'petugas_id' => $petugasId,
                    'status' => $item['status'], 'peluang_lulus' => $item['peluang_lulus'], ...$nilai,
                    'rincian_pohon' => $item['rincian_pohon'],
                    'waktu_klasifikasi' => $waktu, 'created_at' => $waktu, 'updated_at' => $waktu,
                ]);
            }
        });
        $jumlah = array_count_values(array_column($baris, 'status'));

        return [
            'Lulus' => $jumlah['Lulus'] ?? 0, 'Tidak Lulus' => $jumlah['Tidak Lulus'] ?? 0,
            'dilewati' => $belum->pluck('nama_lengkap')->values()->all(),
        ];
    }

    /**
     * Nama nilai yang belum diisi. Nilai nol bukan nilai kosong.
     *
     * @return list<string>
     */
    public static function nilaiKosong(?PenilaianPkpa $penilaian): array
    {
        return array_values(array_map(
            fn (string $label): string => str_replace(' (%)', '', $label),
            array_filter(PenilaianPkpa::FEATURE_LABELS, fn (string $atribut): bool => $penilaian?->{$atribut} === null, ARRAY_FILTER_USE_KEY),
        ));
    }

    /** @return array<string, float> */
    private function nilai(PenilaianPkpa $penilaian): array
    {
        return array_map(fn (string $atribut): float => (float) $penilaian->{$atribut}, array_combine($kolom = array_keys(PenilaianPkpa::FEATURE_LABELS), $kolom));
    }
}
