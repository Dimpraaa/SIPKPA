<?php

namespace App\Models;

use Database\Factories\AngkatanPkpaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AngkatanPkpa extends Model
{
    /** @use HasFactory<AngkatanPkpaFactory> */
    use HasFactory;

    protected $table = 'angkatan_pkpa';

    protected $fillable = [
        'kode_angkatan', 'nama_angkatan', 'tanggal_mulai', 'tanggal_selesai', 'status_angkatan', 'kurikulum_id',
    ];

    protected function casts(): array
    {
        return ['tanggal_mulai' => 'date', 'tanggal_selesai' => 'date', 'kurikulum_dikunci_pada' => 'datetime'];
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(PesertaPkpa::class, 'angkatan_id');
    }

    public function versiAturan(): HasMany
    {
        return $this->hasMany(VersiAturan::class, 'angkatan_id')->orderByDesc('id');
    }

    public function versiAturanAktif(): HasOne
    {
        return $this->hasOne(VersiAturan::class, 'angkatan_id')->ofMany(['id' => 'max'], fn ($query) => $query->where('status', 'aktif'));
    }

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(KurikulumPkpa::class, 'kurikulum_id');
    }
}
