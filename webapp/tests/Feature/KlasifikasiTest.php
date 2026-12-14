<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use Closure;
use Database\Factories\HasilKlasifikasiFactory;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KlasifikasiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staf_mengklasifikasi_satu_peserta_dan_melihat_rincian_yang_dapat_dihitung_ulang(): void
    {
        $model = ModelKlasifikasi::factory()->create(['aktif' => true, 'nama_model' => 'Model Desember']);
        $peserta = $this->peserta(status: 'Lulus');
        $this->layanan(0.37);

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $peserta))
            ->assertSessionHasNoErrors()->assertRedirect(route('peserta.show', $peserta));

        $hasil = HasilKlasifikasi::sole();
        $this->assertSame(['Tidak Lulus', '0.370000', $model->id], [$hasil->status, $hasil->peluang_lulus, $hasil->model_id]);
        $this->assertCount(100, $hasil->rincian_pohon);
        $this->assertEqualsWithDelta(0.37, array_sum(array_column($hasil->rincian_pohon, 'peluang_lulus')) / 100, 0.000001);
        $this->assertSame('Lulus', $peserta->penilaian->fresh()->status_aktual, 'Status resmi tidak berubah.');
        Http::assertSent(fn (Request $request): bool => $request['lokasi_berkas'] === $model->lokasi_berkas
            && array_keys($request['data'][0]) === ['id', ...array_keys(PenilaianPkpa::FEATURE_LABELS)]);

        $this->get(route('klasifikasi.show', $hasil))->assertOk()->assertSee('Enam nilai yang dibaca')->assertSee('Rata-rata 100 pohon')
            ->assertSee('37 ÷ 100 = 0,37')->assertSee('37,00%')->assertSee('63,00%')->assertSee('79,50500106811523')
            ->assertSee('Tidak, ke kanan')->assertSee('37 pohon menjawab Lulus dan 63 pohon menjawab Tidak Lulus');
        $this->get(route('peserta.show', $peserta))->assertOk()->assertSee('Lihat rincian perhitungan')->assertSee('Model Desember');
        $this->get(route('klasifikasi.index'))->assertOk()->assertSee('37,00%')->assertSee('Model Desember');
    }

    public function test_peluang_tepat_lima_puluh_persen_dianggap_tidak_lulus(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $this->layanan(0.5);

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))->assertSessionHasNoErrors();

        $this->assertSame('Tidak Lulus', HasilKlasifikasi::sole()->status);
    }

    public function test_klasifikasi_angkatan_melewati_nilai_kosong_tetapi_memproses_nilai_nol(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $angkatan = AngkatanPkpa::factory()->create(['status_angkatan' => 'berjalan']);
        $nol = $this->peserta($angkatan, ['nilai_keaktifan' => 0]);
        $kosong = $this->peserta($angkatan, ['nilai_keaktifan' => null], nama: 'Nilai Kosong');
        $tanpaNilai = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create(['nama_lengkap' => 'Tanpa Penilaian']);
        $luar = $this->peserta();
        $this->layanan(0.9);

        $response = $this->actingAs(User::factory()->create())->post(route('klasifikasi.angkatan', $angkatan));

        $response->assertSessionHasNoErrors()->assertSessionHas('success', '1 peserta selesai diklasifikasi: 1 Lulus dan 0 Tidak Lulus. 2 peserta dilewati karena nilainya belum lengkap: Nilai Kosong, Tanpa Penilaian.');
        $this->assertSame([$nol->id], HasilKlasifikasi::pluck('peserta_id')->all());
        $this->assertSame('0.00', HasilKlasifikasi::sole()->nilai_keaktifan);
        foreach ([$kosong, $tanpaNilai] as $peserta) {
            $this->post(route('klasifikasi.peserta', $peserta))->assertSessionHasErrors('klasifikasi');
        }
        $this->get(route('peserta.show', $kosong))->assertOk()->assertSee('Nilai yang belum diisi: Keaktifan.');
        $this->assertFalse($luar->hasilKlasifikasi()->exists());
        $this->assertDatabaseCount('hasil_klasifikasi', 1);
    }

    public function test_klasifikasi_satu_angkatan_ditolak_untuk_angkatan_selesai(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $angkatan = AngkatanPkpa::factory()->create(['status_angkatan' => 'selesai']);
        $this->peserta($angkatan);
        Http::fake();

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.angkatan', $angkatan))->assertSessionHasErrors('klasifikasi');

        Http::assertNothingSent();
        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    public function test_tanpa_model_aktif_tidak_ada_permintaan_maupun_hasil(): void
    {
        ModelKlasifikasi::factory()->create();
        Http::fake();

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))->assertSessionHasErrors('klasifikasi');

        Http::assertNothingSent();
        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    public function test_layanan_mati_memberi_pesan_jelas_tanpa_menyimpan_hasil(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        Http::fake(fn () => Http::failedConnection());

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))
            ->assertSessionHasErrors(['klasifikasi' => 'Layanan klasifikasi belum menyala atau tidak dapat dijangkau. Nyalakan layanan Python, lalu coba lagi. Tidak ada data yang disimpan.']);

        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    public function test_permintaan_ke_layanan_memakai_batas_waktu(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $batas = [];
        Http::fake(function (Request $request, array $options) use (&$batas) {
            $batas = [$options['connect_timeout'], $options['timeout']];

            return Http::response([], 500);
        });

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))->assertSessionHasErrors('klasifikasi');

        $this->assertSame([3, 180], $batas);
    }

    /** @return array<string, array{int}> */
    public static function kodeGagal(): array
    {
        return ['berkas tidak ada' => [404], 'berkas rusak' => [503], 'kesalahan layanan' => [500]];
    }

    #[DataProvider('kodeGagal')]
    public function test_jawaban_gagal_dari_layanan_tidak_menyimpan_hasil(int $kode): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        Http::fake(['*' => Http::response(['detail' => 'gagal'], $kode)]);

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))->assertSessionHasErrors('klasifikasi');

        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    /** @return array<string, array{Closure}> */
    public static function jawabanTidakCocok(): array
    {
        return [
            'rata-rata pohon berbeda' => [function (array $hasil): array {
                $hasil['peluang_lulus'] = 0.91;

                return $hasil;
            }],
            'pohon kurang dari 100' => [function (array $hasil): array {
                array_pop($hasil['rincian_pohon']);

                return $hasil;
            }],
            'status tidak sesuai peluang' => [function (array $hasil): array {
                $hasil['status'] = 'Tidak Lulus';

                return $hasil;
            }],
            'nilai pada jalur berbeda' => [function (array $hasil): array {
                $hasil['rincian_pohon'][0]['jalur'][0]['nilai'] = 12.0;

                return $hasil;
            }],
            'peserta tertukar' => [function (array $hasil): array {
                $hasil['id']++;

                return $hasil;
            }],
        ];
    }

    #[DataProvider('jawabanTidakCocok')]
    public function test_rincian_yang_tidak_cocok_ditolak(Closure $ubah): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $this->layanan(0.9, $ubah);

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.peserta', $this->peserta()))->assertSessionHasErrors('klasifikasi');

        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    public function test_nilai_satu_peserta_berubah_saat_proses_membatalkan_seluruh_hasil_angkatan(): void
    {
        ModelKlasifikasi::factory()->create(['aktif' => true]);
        $angkatan = AngkatanPkpa::factory()->create(['status_angkatan' => 'berjalan']);
        $this->peserta($angkatan);
        $berubah = $this->peserta($angkatan);
        $this->layanan(0.9, function (array $hasil) use ($berubah): array {
            $berubah->penilaian()->update(['nilai_kode_etik' => 12]);

            return $hasil;
        });

        $this->actingAs(User::factory()->create())->post(route('klasifikasi.angkatan', $angkatan))->assertSessionHasErrors('klasifikasi');

        $this->assertDatabaseCount('hasil_klasifikasi', 0);
    }

    public function test_hasil_lama_ditandai_setelah_nilai_berubah_dan_data_latih_diberi_keterangan(): void
    {
        $peserta = $this->peserta();
        $hasil = HasilKlasifikasi::factory()->create(['peserta_id' => $peserta->id]);
        $hasil->model->data()->create(['peserta_id' => $peserta->id, 'bagian' => 'latih', 'nilai' => [], 'label' => 'Lulus']);
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));

        $this->get(route('peserta.show', $peserta))->assertOk()->assertDontSee('Nilai sudah berubah')->assertSee('termasuk data latih');
        $this->get(route('klasifikasi.index'))->assertOk()->assertSee('Termasuk data latih');
        $peserta->penilaian->update(['nilai_kode_etik' => 10]);

        $this->get(route('klasifikasi.show', $hasil))->assertOk()->assertSee('Nilai peserta sudah berubah')->assertSee('data latih');
        $this->get(route('peserta.show', $peserta))->assertOk()->assertSee('Nilai sudah berubah setelah hasil ini dibuat');
    }

    public function test_riwayat_dapat_disaring_dan_menolak_status_lain(): void
    {
        $lulus = HasilKlasifikasi::factory()->create();
        $tidak = HasilKlasifikasi::factory()->create(['status' => 'Tidak Lulus']);
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('klasifikasi.index', ['status' => 'Tidak Lulus']))->assertOk();
        $this->assertSame([$tidak->id], $response->viewData('riwayat')->pluck('id')->all());
        $response = $this->get(route('klasifikasi.index', ['q' => $lulus->peserta->nomor_peserta]))->assertOk();
        $this->assertSame([$lulus->id], $response->viewData('riwayat')->pluck('id')->all());
        $this->getJson(route('klasifikasi.index', ['status' => 'Belum Lulus']))->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_riwayat_menampilkan_20_hasil_terbaru_dan_filter_angkatan_tetap_di_halaman_berikutnya(): void
    {
        $peserta = $this->peserta();
        $model = ModelKlasifikasi::factory()->create();
        foreach (range(1, 21) as $menit) {
            HasilKlasifikasi::factory()->create(['peserta_id' => $peserta->id, 'model_id' => $model->id, 'waktu_klasifikasi' => now()->subMinutes($menit)]);
        }
        $lain = HasilKlasifikasi::factory()->create(['waktu_klasifikasi' => now()]);
        $terbaru = HasilKlasifikasi::where('peserta_id', $peserta->id)->orderByDesc('waktu_klasifikasi')->pluck('id')->all();
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));

        $this->assertSame($lain->id, $this->get(route('klasifikasi.index'))->assertOk()->viewData('riwayat')->first()->id);
        $riwayat = $this->get(route('klasifikasi.index', ['angkatan_id' => $peserta->angkatan_id]))->assertOk()->viewData('riwayat');

        $this->assertSame(array_slice($terbaru, 0, 20), $riwayat->pluck('id')->all());
        $this->assertSame(21, $riwayat->total());
        $this->assertStringContainsString('angkatan_id='.$peserta->angkatan_id, $riwayat->url(2));
    }

    /** @param array<string, float|null> $nilai */
    private function peserta(?AngkatanPkpa $angkatan = null, array $nilai = [], string $status = 'Belum Ditentukan', ?string $nama = null): PesertaPkpa
    {
        $peserta = PesertaPkpa::factory()->for($angkatan ?? AngkatanPkpa::factory(), 'angkatan')->create($nama ? ['nama_lengkap' => $nama] : []);
        PenilaianPkpa::factory()->for($peserta, 'peserta')->create([...array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 80), ...$nilai, 'status_aktual' => $status]);

        return $peserta;
    }

    /** Layanan tiruan: sebagian pohon menjawab Lulus penuh sehingga rata-ratanya sama dengan peluang yang diminta. */
    private function layanan(float $peluang, ?Closure $ubah = null): void
    {
        Http::fake(['*/api/predict' => fn (Request $request) => Http::response([
            'lokasi_berkas' => $request['lokasi_berkas'],
            'hasil' => array_map(function (array $item) use ($peluang, $ubah): array {
                $hasil = [
                    'id' => $item['id'], 'status' => $peluang > 0.5 ? 'Lulus' : 'Tidak Lulus', 'peluang_lulus' => $peluang,
                    'rincian_pohon' => array_map(fn (int $nomor): array => HasilKlasifikasiFactory::pohon($nomor, $nomor <= round($peluang * 100) ? 1.0 : 0.0), range(1, 100)),
                ];

                return $ubah ? $ubah($hasil) : $hasil;
            }, $request['data']),
        ])]);
    }
}
