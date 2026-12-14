<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilKlasifikasi;
use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PeringatanDiniTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function klasifikasi(PenilaianPkpa $nilai, string $status, mixed $waktu = null): HasilKlasifikasi
    {
        return HasilKlasifikasi::factory()->create([
            'peserta_id' => $nilai->peserta_id, 'status' => $status, 'waktu_klasifikasi' => $waktu ?? now(),
            ...$nilai->fresh()->only(array_keys(PenilaianPkpa::FEATURE_LABELS)),
        ]);
    }

    public function test_indicators_use_existing_strict_thresholds_and_zero_is_a_real_value(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['role' => 'manajemen']);
        $this->actingAs($user);
        $nilai = PenilaianPkpa::factory()->create([
            'persen_kehadiran' => 79.99, 'nilai_kode_etik' => 70, 'nilai_hukum_acara' => 69.99,
            'nilai_tugas_praktik' => 0, 'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 90,
            'status_aktual' => 'Lulus',
        ]);
        $hasil = $this->klasifikasi($nilai, 'Tidak Lulus', now()->subDay());
        $hasil->update(['nilai_kode_etik' => 60]);
        $hasil->model->update(['nama_model' => '<script>alert(1)</script>']);

        $response = $this->get(route('laporan.berisiko'));

        $response->assertOk()->assertSee('Peringatan Dini')->assertSee('79,99%')->assertSee('0,00')
            ->assertSee('+1 nilai lainnya di detail')->assertSee('Status resmi')->assertSee('Hasil klasifikasi terbaru')
            ->assertSee('Nilai sudah berubah setelah hasil ini dibuat')->assertSee(route('klasifikasi.show', $hasil))
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Batas kehadiran 80%')->assertDontSee('Forward Chaining')->assertDontSee('penelitian')->assertDontSee('Tabel 3.3');
        foreach (['Kehadiran', 'Kode Etik', 'Hukum Acara', 'Tugas Praktik', 'Keaktifan', 'Simulasi UPA'] as $label) {
            $response->assertSee($label);
        }
        $row = $response->viewData('rows')[0];
        $this->assertSame(['persen_kehadiran', 'nilai_hukum_acara', 'nilai_tugas_praktik'], $row['indikator']);
        $this->assertSame('Lulus', $row['status_aktual']);
        $this->assertSame(['Tidak Lulus', 0.0], [$row['hasil_klasifikasi'], $row['peluang_lulus']]);
    }

    public function test_indicators_detail_and_excel_use_kkm_from_each_cohort_curriculum(): void
    {
        $user = User::factory()->create(['role' => 'manajemen']);
        $this->actingAs($user);
        $kurikulum = KurikulumPkpa::factory()->create();
        MateriKurikulum::factory()->for($kurikulum, 'kurikulum')->create(['kkm' => 75, 'komponen_nilai' => 'nilai_kode_etik']);
        MateriKurikulum::factory()->for($kurikulum, 'kurikulum')->create([
            'kelompok' => 'litigasi', 'nama_materi' => 'Hukum Acara Pidana', 'urutan' => 2, 'kkm' => 60, 'komponen_nilai' => 'nilai_hukum_acara',
        ]);
        $strict = AngkatanPkpa::factory()->create(['kurikulum_id' => $kurikulum->id]);
        $nilaiKurikulum = ['persen_kehadiran' => 90, 'nilai_kode_etik' => 72, 'nilai_hukum_acara' => 65,
            'nilai_tugas_praktik' => 80, 'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 80];
        $withCurriculum = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->for($strict, 'angkatan')->state(['nama_lengkap' => 'A Dengan Kurikulum']), 'peserta')->create($nilaiKurikulum);
        $withoutCurriculum = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'B Tanpa Kurikulum']), 'peserta')->create($nilaiKurikulum);
        foreach ([$withCurriculum, $withoutCurriculum] as $nilai) {
            $this->klasifikasi($nilai, 'Tidak Lulus');
        }

        $rows = $this->get(route('laporan.berisiko'))->assertOk()->assertSee('KKM: ')->assertSee('Di bawah KKM')->viewData('rows');

        $this->assertSame(['nilai_kode_etik'], $rows[0]['indikator']);
        $this->assertSame(['nilai_hukum_acara'], $rows[1]['indikator']);
        $this->assertSame(75, $rows[0]['standards']['nilai_kode_etik']);
        $this->assertSame(70, $rows[1]['standards']['nilai_kode_etik']);
        $detail = $this->get(route('peserta.show', $withCurriculum->peserta_id))->assertOk();
        $this->assertSame([80, 75, 60, 70, 70, 70], $detail->viewData('radarData')['standards']);
        $export = $this->get(route('laporan.berisiko.export', ['format' => 'excel']));
        $file = UploadedFile::fake()->createWithContent('kkm.xlsx', $export->streamedContent());
        $book = IOFactory::load($file->getRealPath());
        try {
            $sheet = $book->getActiveSheet();
            $this->assertTrue($sheet->getStyle('F2')->getFont()->getBold());
            $this->assertFalse($sheet->getStyle('G2')->getFont()->getBold());
            $this->assertFalse($sheet->getStyle('F3')->getFont()->getBold());
            $this->assertTrue($sheet->getStyle('G3')->getFont()->getBold());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_membership_follows_latest_classification_not_current_indicators(): void
    {
        $this->actingAs(User::factory()->create());
        $high = PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 95));
        $this->klasifikasi($high, 'Tidak Lulus');
        $low = PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 0));
        $this->klasifikasi($low, 'Tidak Lulus', now()->subDay());
        $this->klasifikasi($low, 'Lulus');
        PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 0));

        $response = $this->get(route('laporan.berisiko'));

        $response->assertOk()->assertSee('Tidak ada nilai di bawah KKM');
        $this->assertSame([$high->peserta_id], array_column($response->viewData('rows'), 'id'));
        $this->assertSame([], $response->viewData('rows')[0]['indikator']);
        $high->update(['nilai_keaktifan' => null]);
        $this->get(route('laporan.berisiko'))->assertOk()->assertSee('Ada nilai yang belum diisi')->assertDontSee('Tidak ada nilai di bawah KKM');
    }

    public function test_combined_filters_survive_pagination_and_excel_exports_all_matches(): void
    {
        $user = User::factory()->create(['role' => 'manajemen']);
        $this->actingAs($user);
        $angkatan = AngkatanPkpa::factory()->create();
        for ($i = 1; $i <= 21; $i++) {
            $peserta = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create(['nama_lengkap' => sprintf('Peserta Uji %02d', $i)]);
            $this->klasifikasi(PenilaianPkpa::factory()->for($peserta, 'peserta')->create(), 'Tidak Lulus');
        }
        $outside = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'Peserta Uji di Luar Angkatan']), 'peserta')->create();
        $this->klasifikasi($outside, 'Tidak Lulus');
        $other = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->for($angkatan, 'angkatan')->state(['nama_lengkap' => 'Peserta Uji Hasil Lulus']), 'peserta')->create();
        $this->klasifikasi($other, 'Lulus');
        $filters = ['q' => 'Peserta Uji', 'angkatan_id' => $angkatan->id];

        $response = $this->get(route('laporan.berisiko', [...$filters, 'page' => 2]));

        $response->assertOk()->assertSee('21')->assertSee('Peserta Uji 21')->assertDontSee('Peserta Uji di Luar Angkatan')->assertDontSee('Peserta Uji Hasil Lulus')
            ->assertSee(route('laporan.berisiko.export', ['format' => 'excel']));
        $this->assertSame(21, $response->viewData('total'));
        $this->assertSame(['Peserta Uji 21'], array_column($response->viewData('rows'), 'nama_lengkap'));
        parse_str(parse_url($response->viewData('pagination')->url(1), PHP_URL_QUERY), $query);
        $this->assertSame('Peserta Uji', $query['q']);
        $this->assertSame((string) $angkatan->id, $query['angkatan_id']);
        $export = $this->get(route('laporan.berisiko.export', ['format' => 'excel', ...$filters, 'page' => 2]));
        $export->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file = UploadedFile::fake()->createWithContent('peringatan.xlsx', $export->streamedContent());
        $book = IOFactory::load($file->getRealPath());
        try {
            $this->assertSame(22, $book->getActiveSheet()->getHighestDataRow());
            $this->assertSame('Peserta Uji 01', $book->getActiveSheet()->getCell('C2')->getValue());
            $this->assertSame('Peserta Uji 21', $book->getActiveSheet()->getCell('C22')->getValue());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_empty_monitoring_explains_coverage_without_claiming_everyone_is_safe(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('laporan.berisiko'));

        $response->assertOk()->assertSee('Belum ada peserta dalam daftar pemantauan')
            ->assertSee('Daftar ini memuat peserta dengan hasil klasifikasi terbaru Tidak Lulus.')
            ->assertSee(route('peserta.index'))->assertDontSee('Semua peserta aman');
    }

    public function test_no_search_results_has_reset_action(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('laporan.berisiko', ['q' => 'Tanpa hasil']));

        $response->assertOk()->assertSee('Tidak ada peserta yang sesuai filter')->assertSee('Reset filter');
    }

    public function test_out_of_range_page_offers_first_page_with_filter(): void
    {
        $this->actingAs(User::factory()->create());
        $result = HasilKlasifikasi::factory()->create(['status' => 'Tidak Lulus']);

        $response = $this->get(route('laporan.berisiko', ['q' => $result->peserta->nomor_peserta, 'page' => 99]));

        $response->assertOk()->assertSee('Halaman ini tidak memiliki peserta')->assertSee($response->viewData('pagination')->url(1));
    }
}
