<?php

namespace App\Models;

use Database\Factories\ModelKlasifikasiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelKlasifikasi extends Model
{
    /** @use HasFactory<ModelKlasifikasiFactory> */
    use HasFactory;

    /** Parameter pelatihan tetap dan tidak dapat diubah dari halaman aplikasi. */
    public const PARAMETER = ['n_estimators' => 100, 'max_depth' => null, 'criterion' => 'gini', 'test_size' => 0.2, 'random_state' => 42];

    protected $table = 'model_klasifikasi';

    protected $fillable = [
        'dibuat_oleh', 'nama_model', 'parameter', 'jumlah_data_latih', 'jumlah_data_uji', 'akurasi',
        'matriks', 'metrik_kelas', 'pembanding', 'pengaruh_atribut', 'lokasi_berkas', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'parameter' => 'array', 'matriks' => 'array', 'metrik_kelas' => 'array',
            'pembanding' => 'array', 'pengaruh_atribut' => 'array', 'akurasi' => 'decimal:2', 'aktif' => 'boolean',
        ];
    }

    public static function yangAktif(): ?self
    {
        return self::where('aktif', true)->first();
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function data(): HasMany
    {
        return $this->hasMany(DataModel::class, 'model_id');
    }

    public function hasil(): HasMany
    {
        return $this->hasMany(HasilKlasifikasi::class, 'model_id');
    }
}
