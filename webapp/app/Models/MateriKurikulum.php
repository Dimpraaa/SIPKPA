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

    protected $table = 'materi_kurikulum';

    protected $fillable = ['kelompok', 'nama_materi', 'jumlah_sesi', 'urutan'];

    protected function casts(): array
    {
        return ['jumlah_sesi' => 'integer', 'urutan' => 'integer'];
    }

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(KurikulumPkpa::class, 'kurikulum_id');
    }
}
