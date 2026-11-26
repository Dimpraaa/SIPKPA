<?php

namespace App\Models;

use Database\Factories\KurikulumPkpaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KurikulumPkpa extends Model
{
    /** @use HasFactory<KurikulumPkpaFactory> */
    use HasFactory;

    protected $table = 'kurikulum_pkpa';

    protected $fillable = ['nama', 'versi'];

    protected function casts(): array
    {
        return ['dikunci_pada' => 'datetime'];
    }

    public function materi(): HasMany
    {
        return $this->hasMany(MateriKurikulum::class, 'kurikulum_id')->orderBy('urutan');
    }

    public function angkatan(): HasMany
    {
        return $this->hasMany(AngkatanPkpa::class, 'kurikulum_id');
    }
}
