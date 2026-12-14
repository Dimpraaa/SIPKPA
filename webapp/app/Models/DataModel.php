<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peserta yang dipakai sebagai data latih atau data uji sebuah model, beserta salinan nilai dan labelnya. */
class DataModel extends Model
{
    protected $table = 'data_model';

    protected $fillable = ['model_id', 'peserta_id', 'bagian', 'nilai', 'label', 'hasil_uji', 'peluang_lulus'];

    protected function casts(): array
    {
        return ['nilai' => 'array', 'peluang_lulus' => 'decimal:6'];
    }

    public function peserta(): BelongsTo
    {
        return $this->belongsTo(PesertaPkpa::class, 'peserta_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(ModelKlasifikasi::class, 'model_id');
    }
}
