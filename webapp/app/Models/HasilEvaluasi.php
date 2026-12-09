<?php

namespace App\Models;

use Database\Factories\HasilEvaluasiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HasilEvaluasi extends Model
{
    /** @use HasFactory<HasilEvaluasiFactory> */
    use HasFactory;

    protected $table = 'hasil_evaluasi';

    protected $fillable = ['peserta_id', 'versi_id', 'petugas_id', 'status', 'keterangan', 'snapshot_fakta', 'waktu_evaluasi'];

    protected function casts(): array
    {
        return ['snapshot_fakta' => 'array', 'waktu_evaluasi' => 'datetime'];
    }

    public function peserta(): BelongsTo
    {
        return $this->belongsTo(PesertaPkpa::class, 'peserta_id');
    }

    public function versi(): BelongsTo
    {
        return $this->belongsTo(VersiAturan::class, 'versi_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function jejak(): HasMany
    {
        return $this->hasMany(JejakAturan::class, 'hasil_id')->orderBy('siklus')->orderBy('urutan');
    }

    /** Kode aturan yang dijalankan, mis. "R2" atau "R7 → R6". */
    public function ringkasanJejak(): string
    {
        return $this->jejak->pluck('kode_aturan')->implode(' → ') ?: '—';
    }
}
