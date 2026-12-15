<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModelKlasifikasiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staf_melatih_model_dari_data_layak_lalu_mengaktifkannya(): void
    {
        $this->dataLatihan();
        $this->penilaian('berjalan', 'Lulus');
        $this->penilaian('selesai', 'Belum Ditentukan');
        $this->penilaian('selesai', 'Lulus', ['nilai_kode_etik' => null]);
        $lama = ModelKlasifikasi::factory()->create(['aktif' => true]);
        $this->layanan();
        $this->actingAs(User::factory()->create());
        $this->get(route('pengembang.index'))->assertOk()->assertSee('10 peserta')->assertSee('5 Lulus, 5 Tidak Lulus');

        $this->post(route('pengembang.store'), ['nama_model' => 'Model Baru'])->assertSessionHasNoErrors();

        $model = ModelKlasifikasi::firstWhere('nama_model', 'Model Baru');
        Http::assertSent(fn (Request $request): bool => count($request['data']) === 10
            && array_keys($request['data'][0]) === ['id', ...array_keys(PenilaianPkpa::FEATURE_LABELS), 'status']
            && $request['n_estimators'] === 100 && $request['random_state'] === 42 && $request['max_depth'] === null);
        $this->assertFalse($model->aktif, 'Model baru tidak langsung dipakai.');
        $this->assertTrue($lama->fresh()->aktif);
        $this->assertSame([8, 2], [$model->data()->where('bagian', 'latih')->count(), $model->data()->where('bagian', 'uji')->count()]);
        $this->get(route('pengembang.show', $model))->assertOk()->assertSee('Confusion Matrix')->assertSee('Recall')->assertSee('Presisi')
            ->assertSee('Pembanding')->assertSee('1 dari 2 hasil benar.')->assertSee('Berbeda')->assertSee('tidak dibaca model');

        $this->patch(route('pengembang.activate', $model))->assertRedirect(route('pengembang.show', $model));

        $this->assertSame([$model->id], ModelKlasifikasi::where('aktif', true)->pluck('id')->all());
    }

    /** @return array<string, array{int, int}> */
    public static function jumlahBelumCukup(): array
    {
        return ['kurang dari 10 peserta' => [5, 4], 'satu peserta Lulus' => [1, 9], 'satu peserta Tidak Lulus' => [9, 1]];
    }

    #[DataProvider('jumlahBelumCukup')]
    public function test_pelatihan_ditolak_bila_data_belum_cukup(int $lulus, int $tidakLulus): void
    {
        foreach ([...array_fill(0, $lulus, 'Lulus'), ...array_fill(0, $tidakLulus, 'Tidak Lulus')] as $status) {
            $this->penilaian('selesai', $status);
        }
        Http::fake();

        $this->actingAs(User::factory()->create())->post(route('pengembang.store'), ['nama_model' => 'Model'])->assertSessionHasErrors('klasifikasi');

        Http::assertNothingSent();
        $this->assertDatabaseCount('model_klasifikasi', 0);
    }

    /** @return array<string, array{Closure}> */
    public static function jawabanTidakCocok(): array
    {
        return [
            'confusion matrix tidak sesuai data uji' => [fn (array $hasil): array => [...$hasil, 'matriks' => ['TP' => 2, 'TN' => 0, 'FP' => 0, 'FN' => 0]]],
            'jumlah data uji salah' => [fn (array $hasil): array => [...$hasil, 'jumlah_data_uji' => 3]],
            'parameter berbeda' => [fn (array $hasil): array => [...$hasil, 'parameter' => [...$hasil['parameter'], 'random_state' => 7]]],
            'lokasi berkas di luar folder model' => [fn (array $hasil): array => [...$hasil, 'lokasi_berkas' => '../rahasia.pkl']],
            'bagian data tidak dikenal' => [function (array $hasil): array {
                $hasil['data_model'][0]['bagian'] = 'lain';

                return $hasil;
            }],
            'metrik hilang' => [function (array $hasil): array {
                unset($hasil['metrik_kelas']['Lulus']);

                return $hasil;
            }],
        ];
    }

    #[DataProvider('jawabanTidakCocok')]
    public function test_jawaban_pelatihan_yang_tidak_cocok_ditolak(Closure $ubah): void
    {
        $this->dataLatihan();
        $this->layanan($ubah);

        $this->actingAs(User::factory()->create())->post(route('pengembang.store'), ['nama_model' => 'Model'])->assertSessionHasErrors('klasifikasi');

        $this->assertDatabaseCount('model_klasifikasi', 0);
        $this->assertDatabaseCount('data_model', 0);
    }

    public function test_layanan_mati_tidak_meninggalkan_model(): void
    {
        $this->dataLatihan();
        Http::fake(fn () => Http::failedConnection());

        $this->actingAs(User::factory()->create())->post(route('pengembang.store'), ['nama_model' => 'Model'])->assertSessionHasErrors('klasifikasi');

        $this->assertDatabaseCount('model_klasifikasi', 0);
    }

    private function dataLatihan(): void
    {
        foreach (range(1, 10) as $nomor) {
            $this->penilaian('selesai', $nomor % 2 ? 'Lulus' : 'Tidak Lulus');
        }
    }

    /** @param array<string, float|null> $nilai */
    private function penilaian(string $statusAngkatan, string $status, array $nilai = []): PenilaianPkpa
    {
        $peserta = PesertaPkpa::factory()->for(AngkatanPkpa::factory()->state(['status_angkatan' => $statusAngkatan]), 'angkatan')->create();

        return PenilaianPkpa::factory()->for($peserta, 'peserta')->create([...$nilai, 'status_aktual' => $status]);
    }

    /** Layanan tiruan: dua peserta terakhir menjadi data uji dan semuanya dijawab Tidak Lulus. */
    private function layanan(?Closure $ubah = null): void
    {
        Http::fake(['*/api/train' => function (Request $request) use ($ubah) {
            $dasar = ModelKlasifikasi::factory()->make(['dibuat_oleh' => 1])->toArray();
            $hasil = [
                ...array_intersect_key($dasar, array_flip(['parameter', 'jumlah_data_latih', 'jumlah_data_uji', 'akurasi', 'matriks', 'metrik_kelas', 'pembanding', 'pengaruh_atribut', 'lokasi_berkas'])),
                'data_model' => array_map(fn (array $item, int $indeks): array => [
                    'id' => $item['id'], 'bagian' => $indeks < 8 ? 'latih' : 'uji',
                    'hasil_uji' => $indeks < 8 ? null : 'Tidak Lulus', 'peluang_lulus' => $indeks < 8 ? null : 0.25,
                ], $request['data'], array_keys($request['data'])),
            ];

            return Http::response($ubah ? $ubah($hasil) : $hasil);
        }]);
    }
}
