<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AturanEvaluasi extends Model
{
    protected $table = 'aturan_evaluasi';

    protected $fillable = ['versi_id', 'kode', 'kondisi', 'hasil_fakta', 'hasil_nilai', 'keterangan', 'prioritas', 'aktif', 'sumber'];

    protected function casts(): array
    {
        return ['kondisi' => 'array', 'prioritas' => 'integer', 'aktif' => 'boolean'];
    }

    public function versi(): BelongsTo
    {
        return $this->belongsTo(VersiAturan::class, 'versi_id');
    }

    /** @return array{id: int, kode: string, kondisi: array<string, mixed>, hasil_fakta: string, hasil_nilai: string, keterangan: string, prioritas: int, aktif: bool} */
    public function toRule(): array
    {
        return [
            'id' => $this->id, 'kode' => $this->kode, 'kondisi' => $this->kondisi ?? [],
            'hasil_fakta' => $this->hasil_fakta, 'hasil_nilai' => $this->hasil_nilai,
            'keterangan' => $this->keterangan, 'prioritas' => $this->prioritas, 'aktif' => $this->aktif,
        ];
    }
}
