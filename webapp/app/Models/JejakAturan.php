<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JejakAturan extends Model
{
    protected $table = 'jejak_aturan';

    protected $fillable = ['hasil_id', 'aturan_id', 'kode_aturan', 'siklus', 'urutan', 'aturan_terpenuhi', 'fakta_baru'];

    protected function casts(): array
    {
        return ['aturan_terpenuhi' => 'array', 'fakta_baru' => 'array', 'siklus' => 'integer', 'urutan' => 'integer'];
    }

    public function hasil(): BelongsTo
    {
        return $this->belongsTo(HasilEvaluasi::class, 'hasil_id');
    }

    public function aturan(): BelongsTo
    {
        return $this->belongsTo(AturanEvaluasi::class, 'aturan_id');
    }
}
