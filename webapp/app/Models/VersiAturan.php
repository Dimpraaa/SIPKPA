<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VersiAturan extends Model
{
    protected $table = 'versi_aturan';

    protected $fillable = ['angkatan_id', 'kode_versi', 'status', 'sumber_asumsi', 'dibuat_oleh'];

    public function angkatan(): BelongsTo
    {
        return $this->belongsTo(AngkatanPkpa::class, 'angkatan_id');
    }

    public function aturan(): HasMany
    {
        return $this->hasMany(AturanEvaluasi::class, 'versi_id')->orderBy('prioritas')->orderBy('kode');
    }

    public function hasilEvaluasi(): HasMany
    {
        return $this->hasMany(HasilEvaluasi::class, 'versi_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /** Versi yang sudah dipakai evaluasi tidak boleh diubah; perubahan dicatat sebagai versi baru. */
    public function terkunci(): bool
    {
        return $this->hasilEvaluasi()->exists();
    }
}
