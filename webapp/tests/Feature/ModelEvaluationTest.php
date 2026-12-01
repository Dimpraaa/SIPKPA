<?php

namespace Tests\Feature;

use App\Models\ModelMl;
use App\Models\PenilaianPkpa;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ModelEvaluationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_experiments_and_reports_describe_failure_as_the_positive_class(): void
    {
        $user = User::factory()->create();
        $model = ModelMl::factory()->for($user, 'pembuat')->create(['is_active' => true]);
        $this->actingAs($user);

        foreach (['dashboard', 'model.index'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSeeText('Kelas positif: Tidak Lulus')
                ->assertSeeText('Tidak Lulus (+)')->assertSeeText('Lulus (−)')
                ->assertSeeText('TP · Tidak lulus dikenali benar')
                ->assertSeeText('FN · Tidak lulus diprediksi lulus')
                ->assertSeeText('FP · Lulus diprediksi tidak lulus')
                ->assertSeeText('TN · Lulus dikenali benar')
                ->assertDontSeeText('Kelas positif: Lulus');
        }
        $this->get(route('model.index'))->assertSeeText('Ketepatan prediksi kelas Tidak Lulus')
            ->assertSeeText('Kelas Tidak Lulus yang berhasil dikenali');
        $this->get(route('laporan.model'))->assertOk()->assertSeeText('Kelas positif evaluasi: Tidak Lulus.');
        $html = view('laporan.pdf.model', [
            'models' => collect([$model]), 'filters' => [], 'title' => 'Riwayat Evaluasi Model',
            'printedAt' => now(), 'printedBy' => $user->nama_lengkap,
        ])->render();
        $this->assertStringContainsString('Tidak Lulus sebagai kelas positif', $html);
        $this->get(route('laporan.model.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_training_rejects_responses_with_an_old_or_missing_positive_class(): void
    {
        $this->actingAs(User::factory()->create());
        PenilaianPkpa::factory()->count(10)->sequence(['status_aktual' => 'Lulus'], ['status_aktual' => 'Tidak Lulus'])->create();
        Http::preventStrayRequests();
        $response = [
            'jumlah_data_latih' => 8, 'jumlah_data_uji' => 2,
            'akurasi' => 100, 'presisi' => 100, 'recall' => 100, 'f1_score' => 100,
            'confusion_matrix' => ['TP' => 1, 'TN' => 1, 'FP' => 0, 'FN' => 0],
            'feature_importance' => array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 1 / 6),
            'file_path_model' => 'models/rf_model_20261201_120000_000001.pkl',
        ];
        foreach ([$response, [...$response, 'kelas_positif' => 'Lulus']] as $payload) {
            Http::fake([config('services.ml.url').'/api/train' => Http::response($payload)]);
            $this->post(route('model.store'), ['nama_versi' => 'RF-Kelas-Lama', 'n_estimators' => 100])
                ->assertSessionHasErrors('ml');
            $this->assertDatabaseCount('model_ml', 0);
        }
    }

    public function test_migration_recalculates_legacy_metrics_once_and_preserves_model_identity(): void
    {
        $user = User::factory()->create();
        $migration = require database_path('migrations/2026_12_01_120941_add_kelas_positif_to_model_ml_table.php');
        if (Schema::hasColumn('model_ml', 'kelas_positif')) {
            $migration->down();
        }
        $attributes = ModelMl::factory()->for($user, 'pembuat')->make([
            'nama_versi' => 'RF-Legacy', 'is_active' => true,
            'jumlah_data_uji' => 47, 'akurasi' => 85.11,
            'presisi' => 85.71, 'recall' => 93.75, 'f1_score' => 89.55,
            'confusion_matrix_json' => ['TP' => 30, 'TN' => 10, 'FP' => 5, 'FN' => 2],
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ])->getAttributes();
        unset($attributes['kelas_positif']);
        $id = DB::table('model_ml')->insertGetId($attributes);

        $migration->up();
        $model = ModelMl::findOrFail($id);
        $this->assertSame('Tidak Lulus', $model->kelas_positif);
        $this->assertSame(['TP' => 10, 'TN' => 30, 'FP' => 2, 'FN' => 5], $model->confusion_matrix_json);
        $this->assertSame('83.33', $model->presisi);
        $this->assertSame('66.67', $model->recall);
        $this->assertSame('74.07', $model->f1_score);
        $this->assertSame('85.11', $model->akurasi);
        $this->assertSame($attributes['file_path_model'], $model->file_path_model);
        $this->assertTrue($model->is_active);
        $this->assertSame('2026-11-01 10:00:00', $model->updated_at->format('Y-m-d H:i:s'));

        $migration->up();
        $this->assertSame($model->getAttributes(), $model->fresh()->getAttributes());
        $newAttributes = $model->getAttributes();
        unset($newAttributes['id'], $newAttributes['kelas_positif']);
        $newId = DB::table('model_ml')->insertGetId($newAttributes);
        $this->assertSame('Tidak Lulus', ModelMl::findOrFail($newId)->kelas_positif);
        $migration->down();
        $reverted = ModelMl::findOrFail($id);
        $this->assertSame(['TP' => 30, 'TN' => 10, 'FP' => 5, 'FN' => 2], $reverted->confusion_matrix_json);
        $this->assertSame('85.71', $reverted->presisi);
        $this->assertSame('93.75', $reverted->recall);
        $this->assertSame('89.55', $reverted->f1_score);
        $migration->up();
    }

    public function test_migration_keeps_zero_denominator_metrics_defined(): void
    {
        $model = ModelMl::factory()->create([
            'kelas_positif' => 'Lulus', 'jumlah_data_uji' => 20, 'akurasi' => 80,
            'confusion_matrix_json' => ['TP' => 16, 'TN' => 0, 'FP' => 4, 'FN' => 0],
        ]);
        $migration = require database_path('migrations/2026_12_01_120941_add_kelas_positif_to_model_ml_table.php');

        $migration->up();

        $model->refresh();
        $this->assertSame('Tidak Lulus', $model->kelas_positif);
        $this->assertSame(['TP' => 0, 'TN' => 16, 'FP' => 0, 'FN' => 4], $model->confusion_matrix_json);
        $this->assertSame('0.00', $model->presisi);
        $this->assertSame('0.00', $model->recall);
        $this->assertSame('0.00', $model->f1_score);
        $this->assertSame('80.00', $model->akurasi);
    }

    public function test_invalid_legacy_matrix_rolls_back_conversions_and_allows_a_safe_retry(): void
    {
        $first = ModelMl::factory()->create([
            'kelas_positif' => 'Lulus', 'jumlah_data_uji' => 47,
            'confusion_matrix_json' => ['TP' => 30, 'TN' => 10, 'FP' => 5, 'FN' => 2],
        ]);
        $invalid = ModelMl::factory()->create([
            'kelas_positif' => 'Lulus',
            'confusion_matrix_json' => ['TP' => 18, 'TN' => 18, 'FP' => 2, 'FN' => -1],
        ]);
        $before = $first->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_12_01_120941_add_kelas_positif_to_model_ml_table.php');

        try {
            $migration->up();
            $this->fail('A malformed legacy matrix must stop conversion.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('model '.$invalid->id.' tidak valid', $exception->getMessage());
        }
        $this->assertSame($before, $first->fresh()->getAttributes());
        $invalid->update(['confusion_matrix_json' => ['TP' => 18, 'TN' => 18, 'FP' => 2, 'FN' => 2]]);
        $migration->up();
        $this->assertSame(['TP' => 10, 'TN' => 30, 'FP' => 2, 'FN' => 5], $first->fresh()->confusion_matrix_json);
        $this->assertSame('Tidak Lulus', $invalid->fresh()->kelas_positif);
    }
}
