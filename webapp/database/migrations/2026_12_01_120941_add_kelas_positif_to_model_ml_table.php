<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tabel model_ml dihapus oleh migrasi Forward Chaining; pada basis data tanpa tabel ini migrasi tidak melakukan apa pun.
        if (! Schema::hasTable('model_ml')) {
            return;
        }
        if (! Schema::hasColumn('model_ml', 'kelas_positif')) {
            Schema::table('model_ml', function (Blueprint $table) {
                $table->string('kelas_positif')->default('Lulus');
            });
        }

        $this->convertEvaluations('Lulus', 'Tidak Lulus');

        Schema::table('model_ml', function (Blueprint $table) {
            $table->string('kelas_positif')->default('Tidak Lulus')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('model_ml')) {
            return;
        }
        $this->convertEvaluations('Tidak Lulus', 'Lulus');

        Schema::table('model_ml', function (Blueprint $table) {
            $table->dropColumn('kelas_positif');
        });
    }

    private function convertEvaluations(string $from, string $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            DB::table('model_ml')->where('kelas_positif', $from)->orderBy('id')
                ->chunkById(100, function ($models) use ($to): void {
                    foreach ($models as $model) {
                        $matrix = json_decode($model->confusion_matrix_json, true, flags: JSON_THROW_ON_ERROR);
                        foreach (['TP', 'TN', 'FP', 'FN'] as $cell) {
                            if (! isset($matrix[$cell]) || ! is_int($matrix[$cell]) || $matrix[$cell] < 0) {
                                throw new RuntimeException('Confusion matrix model '.$model->id.' tidak valid; evaluasi belum dikonversi.');
                            }
                        }
                        if (array_sum($matrix) !== (int) $model->jumlah_data_uji) {
                            throw new RuntimeException('Jumlah kasus model '.$model->id.' tidak sesuai data uji; evaluasi belum dikonversi.');
                        }
                        $converted = ['TP' => $matrix['TN'], 'TN' => $matrix['TP'], 'FP' => $matrix['FN'], 'FN' => $matrix['FP']];
                        $precisionDenominator = $converted['TP'] + $converted['FP'];
                        $recallDenominator = $converted['TP'] + $converted['FN'];
                        $f1Denominator = 2 * $converted['TP'] + $converted['FP'] + $converted['FN'];
                        DB::table('model_ml')->where('id', $model->id)->update([
                            'kelas_positif' => $to,
                            'confusion_matrix_json' => json_encode($converted, JSON_THROW_ON_ERROR),
                            'presisi' => $precisionDenominator > 0 ? round(100 * $converted['TP'] / $precisionDenominator, 2) : 0,
                            'recall' => $recallDenominator > 0 ? round(100 * $converted['TP'] / $recallDenominator, 2) : 0,
                            'f1_score' => $f1Denominator > 0 ? round(200 * $converted['TP'] / $f1Denominator, 2) : 0,
                        ]);
                    }
                });
        });
    }
};
