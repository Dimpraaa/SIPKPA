<?php

namespace App\Models;

use Database\Factories\MateriKurikulumFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MateriKurikulum extends Model
{
    /** @use HasFactory<MateriKurikulumFactory> */
    use HasFactory;

    public const KELOMPOK = [
        'dasar' => 'Dasar',
        'litigasi' => 'Hukum Acara (Litigasi)',
        'nonlitigasi' => 'Materi Nonlitigasi',
        'pendukung' => 'Materi Pendukung',
    ];

    public const KKM_DEFAULT = 70;

    /** Komponen nilai peserta yang dapat dipetakan dari materi (kehadiran tetap ambang terpisah). */
    public const KOMPONEN_NILAI = [
        'nilai_kode_etik' => 'Kode Etik',
        'nilai_hukum_acara' => 'Hukum Acara',
        'nilai_tugas_praktik' => 'Tugas Praktik',
        'nilai_keaktifan' => 'Keaktifan',
        'nilai_simulasi_upa' => 'Simulasi UPA',
    ];

    protected $table = 'materi_kurikulum';

    protected $attributes = ['kkm' => self::KKM_DEFAULT];

    protected $fillable = ['kelompok', 'nama_materi', 'jumlah_sesi', 'kkm', 'komponen_nilai', 'urutan'];

    protected function casts(): array
    {
        return ['jumlah_sesi' => 'integer', 'kkm' => 'integer', 'urutan' => 'integer'];
    }

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(KurikulumPkpa::class, 'kurikulum_id');
    }
}
