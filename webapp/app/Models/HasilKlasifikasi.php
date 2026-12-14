<?php

namespace App\Models;

use Database\Factories\HasilKlasifikasiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilKlasifikasi extends Model
{
    /** @use HasFactory<HasilKlasifikasiFactory> */
    use HasFactory;

    public const STATUS = ['Lulus', 'Tidak Lulus'];

    /** Semua kolom kecuali rincian_pohon (sekitar 100 KB per baris), untuk daftar dan laporan. */
    public const KOLOM_RINGKAS = [
        'hasil_klasifikasi.id', 'hasil_klasifikasi.peserta_id', 'hasil_klasifikasi.model_id', 'hasil_klasifikasi.petugas_id',
        'hasil_klasifikasi.status', 'hasil_klasifikasi.peluang_lulus', 'hasil_klasifikasi.persen_kehadiran',
        'hasil_klasifikasi.nilai_kode_etik', 'hasil_klasifikasi.nilai_hukum_acara', 'hasil_klasifikasi.nilai_tugas_praktik',
        'hasil_klasifikasi.nilai_keaktifan', 'hasil_klasifikasi.nilai_simulasi_upa', 'hasil_klasifikasi.waktu_klasifikasi',
    ];

    protected $table = 'hasil_klasifikasi';

    protected $fillable = [
        'peserta_id', 'model_id', 'petugas_id', 'status', 'peluang_lulus', 'persen_kehadiran', 'nilai_kode_etik',
        'nilai_hukum_acara', 'nilai_tugas_praktik', 'nilai_keaktifan', 'nilai_simulasi_upa', 'rincian_pohon', 'waktu_klasifikasi',
    ];

    protected function casts(): array
    {
        return [
            'peluang_lulus' => 'decimal:6', 'rincian_pohon' => 'array', 'waktu_klasifikasi' => 'datetime',
            ...array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 'decimal:2'),
        ];
    }

    public function peserta(): BelongsTo
    {
        return $this->belongsTo(PesertaPkpa::class, 'peserta_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(ModelKlasifikasi::class, 'model_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    /** Peluang dalam persen dengan format Indonesia, misalnya "63,00%". */
    public function persenLulus(): string
    {
        return number_format((float) $this->peluang_lulus * 100, 2, ',', '.').'%';
    }

    public function persenTidakLulus(): string
    {
        return number_format((1 - (float) $this->peluang_lulus) * 100, 2, ',', '.').'%';
    }

    /** Nilai peserta sudah diubah sejak hasil ini dibuat. */
    public function nilaiBerubah(?PenilaianPkpa $penilaian): bool
    {
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $atribut) {
            if ($penilaian?->{$atribut} !== $this->{$atribut}) {
                return true;
            }
        }

        return false;
    }
}
