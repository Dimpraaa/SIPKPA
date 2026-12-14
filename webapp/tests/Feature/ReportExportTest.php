<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use App\Services\AcademicReportService;
use App\Services\RadarChartService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_risk_report_filters_latest_classifications_and_exports_safe_styled_xlsx_and_real_pdf(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['role' => 'manajemen']);
        $angkatan = AngkatanPkpa::factory()->create();
        $other = AngkatanPkpa::factory()->create();
        $risk = $this->participant($angkatan, '=1+1', '00123', [79.99, 69.99, 70, 80, 90, 0]);
        $passed = $this->participant($angkatan, 'Sudah Lulus', '00124');
        $outside = $this->participant($other, 'Angkatan Lain', '00125');
        $this->classification($risk, $user, 'Tidak Lulus', '2026-11-07 10:00:00');
        $this->classification($passed, $user, 'Lulus', '2026-11-07 10:00:00');
        $this->classification($passed, $user, 'Tidak Lulus', '2026-11-06 10:00:00');
        $this->classification($outside, $user, 'Tidak Lulus', '2026-11-07 10:00:00');
        $filters = ['angkatan_id' => $angkatan->id, 'q' => '00123'];
        $this->actingAs($user);

        $response = $this->get(route('laporan.berisiko', $filters));

        $response->assertOk()->assertSee('=1+1')->assertDontSee('Sudah Lulus')->assertDontSee('Angkatan Lain')
            ->assertSee('Peringatan Dini')->assertSee('Hasil klasifikasi');
        $this->assertSame(1, $response->viewData('total'));
        $row = $response->viewData('rows')[0];
        $this->assertSame(79.99, $row['persen_kehadiran']);
        $this->assertSame('Tidak Lulus', $row['hasil_klasifikasi']);
        $this->assertSame(0.0, $row['peluang_lulus']);
        $book = $this->excel(route('laporan.berisiko.export', ['format' => 'excel', ...$filters]));
        try {
            $sheet = $book->getActiveSheet();
            $this->assertSame(2, $sheet->getHighestDataRow());
            $this->assertSame('00123', $sheet->getCell('B2')->getValue());
            $this->assertSame('=1+1', $sheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame(79.99, $sheet->getCell('E2')->getValue());
            $this->assertSame('B91C1C', $sheet->getStyle('E2')->getFont()->getColor()->getRGB());
            $this->assertTrue($sheet->getStyle('E2')->getFont()->getBold());
            $this->assertSame('B91C1C', $sheet->getStyle('F2')->getFont()->getColor()->getRGB());
            $this->assertNotSame('B91C1C', $sheet->getStyle('G2')->getFont()->getColor()->getRGB());
            $this->assertSame(Fill::FILL_NONE, $sheet->getStyle('E2')->getFill()->getFillType());
            $this->assertSame(Alignment::HORIZONTAL_RIGHT, $sheet->getStyle('E2')->getAlignment()->getHorizontal());
            $this->assertSame('Tidak Lulus', $sheet->getCell('K2')->getValue());
            $this->assertSame(['Hasil Klasifikasi', 'Peluang Lulus (%)', 'Nilai di Bawah Batas', 'Model', 'Waktu Klasifikasi'], $sheet->rangeToArray('K1:O1')[0]);
            $this->assertEquals(0, $sheet->getCell('L2')->getValue());
            $this->assertSame('Kehadiran, Kode Etik, Simulasi UPA', $sheet->getCell('M2')->getValue());
        } finally {
            $book->disconnectWorksheets();
        }
        $pdf = $this->get(route('laporan.berisiko.export', ['format' => 'pdf', ...$filters]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_recap_includes_unclassified_and_unassessed_participants_only_in_selected_cohort(): void
    {
        $this->actingAs(User::factory()->create());
        $angkatan = AngkatanPkpa::factory()->create();
        $this->participant($angkatan, 'Ada Nilai', 'A1');
        PesertaPkpa::factory()->for($angkatan, 'angkatan')->create(['nama_lengkap' => 'Belum Dinilai']);
        PesertaPkpa::factory()->create(['nama_lengkap' => 'Di Luar Angkatan']);

        $response = $this->get(route('laporan.rekap', ['angkatan_id' => $angkatan->id]));

        $response->assertOk()->assertSee('Belum Dinilai')->assertSee('Belum diklasifikasi')->assertSee('Kesesuaian dengan Status Resmi')->assertDontSee('Di Luar Angkatan');
        $this->assertSame(2, $response->viewData('total'));
        $rows = collect($response->viewData('rows'))->keyBy('nama_lengkap');
        $this->assertNull($rows['Belum Dinilai']['persen_kehadiran']);
        $this->assertNull($rows['Ada Nilai']['peluang_lulus']);
        $this->assertNull($rows['Ada Nilai']['kesesuaian']);
        $book = $this->excel(route('laporan.rekap.export', ['format' => 'excel', 'angkatan_id' => $angkatan->id]));
        $this->assertSame(3, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
        $pdf = $this->get(route('laporan.rekap.export', ['format' => 'pdf', 'angkatan_id' => $angkatan->id]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_recap_comparison_uses_all_assessments_independently_of_table_filters_and_keeps_zero_distinct_from_missing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));
        $first = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan A', 'tanggal_mulai' => '2025-01-01']);
        $second = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan B', 'tanggal_mulai' => '2025-06-01']);
        AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan C', 'tanggal_mulai' => '2026-01-01']);
        $zero = $this->participant($first, 'Nilai Nol', 'A0', [0, 0, 0, 0, 0, 0]);
        $zero->penilaian->update(['status_aktual' => 'Tidak Lulus']);
        $perfect = $this->participant($first, 'Nilai Penuh', 'A100', [100, 100, 100, 100, 100, 100]);
        $perfect->penilaian->update(['status_aktual' => 'Lulus']);
        PesertaPkpa::factory()->for($first, 'angkatan')->create();
        $this->participant($second, 'Nol Belum Ditentukan', 'B0', [0, 0, 0, 0, 0, 0]);

        $response = $this->get(route('laporan.rekap', ['angkatan_id' => $first->id, 'q' => 'Tidak ditemukan']));

        $response->assertOk()->assertSee('terlepas dari filter tabel peserta')->assertSee('id="cohort-comparison-chart"', false);
        $this->assertSame(0, $response->viewData('total'));
        $comparison = $response->viewData('comparison');
        $this->assertSame([50.0, 0.0, null], array_column($comparison, 'rata_rata'));
        $this->assertSame([2, 1, 0], array_column($comparison, 'dinilai'));
        $this->assertSame([3, 1, 0], array_column($comparison, 'peserta'));
        $this->assertSame([1, 0, 0], array_column($comparison, 'lulus'));
        $this->assertSame([2, 0, 0], array_column($comparison, 'ditentukan'));
        $this->assertSame($first->id, $response->viewData('comparisonChart')['selected']);
    }

    public function test_export_contains_all_matching_rows_instead_of_only_current_page(): void
    {
        $this->actingAs(User::factory()->create());
        $angkatan = AngkatanPkpa::factory()->create();
        PesertaPkpa::factory()->count(23)->for($angkatan, 'angkatan')->create();

        $response = $this->get(route('laporan.rekap', ['angkatan_id' => $angkatan->id, 'page' => 2]));

        $response->assertOk();
        $this->assertCount(3, $response->viewData('rows'));
        $this->assertSame(21, $response->viewData('rows')[0]['no']);
        $book = $this->excel(route('laporan.rekap.export', ['format' => 'excel', 'angkatan_id' => $angkatan->id, 'page' => 2]));
        $this->assertSame(24, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
    }

    public function test_khs_contains_real_radar_png_and_latest_classification_and_detail_has_chart_payload(): void
    {
        $user = User::factory()->create();
        $peserta = $this->participant(AngkatanPkpa::factory()->create(), 'Peserta KHS', 'KHS1', [0, 70, 80, 90, 100, 50]);
        $this->actingAs($user);
        $this->get(route('peserta.khs', $peserta))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->classification($peserta, $user, 'Tidak Lulus', '2026-11-07 10:00:00');

        $detail = $this->get(route('peserta.show', $peserta));

        $detail->assertOk()->assertSee('Cetak KHS (PDF)')->assertSee('id="participant-radar"', false)
            ->assertSee('Hasil klasifikasi terbaru');
        $this->assertSame([0.0, 70.0, 80.0, 90.0, 100.0, 50.0], $detail->viewData('radarData')['values']);
        $this->assertSame([80, 70, 70, 70, 70, 70], $detail->viewData('radarData')['standards']);
        $image = app(RadarChartService::class)->pngDataUri($detail->viewData('radarData')['values'], array_values(AcademicReportService::standards()));
        $dimensions = getimagesizefromstring(base64_decode(substr($image, strlen('data:image/png;base64,'))));
        $this->assertSame([620, 460], [$dimensions[0], $dimensions[1]]);
        $pdf = $this->get(route('peserta.khs', $peserta));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertMatchesRegularExpression('~/Subtype\s*/Image~', $pdf->getContent());
    }

    public function test_khs_draws_minimum_line_and_explains_empty_grades(): void
    {
        $image = imagecreatefromstring(base64_decode(substr(app(RadarChartService::class)->pngDataUri([90, 90, 90, 90, 90, 90], [80, 70, 70, 70, 70, 70]), strlen('data:image/png;base64,'))));
        $jingga = 0;
        for ($x = 150; $x < 470; $x++) {
            for ($y = 60; $y < 380; $y++) {
                $jingga += (imagecolorat($image, $x, $y) & 0xFFFFFF) === 0xD97706 ? 1 : 0;
            }
        }
        $this->assertGreaterThan(200, $jingga, 'Garis standar minimum terlihat di grafik.');

        $data = [];
        View::composer('laporan.pdf.khs', function ($view) use (&$data): void {
            $data = $view->getData();
        });
        $peserta = $this->participant(AngkatanPkpa::factory()->create(), 'Peserta Kosong', 'KHS2', [0, 70, 80, 90, 100, 50]);
        $this->actingAs(User::factory()->create())->get(route('peserta.khs', $peserta))->assertOk();
        $this->assertStringNotContainsString('digambar di titik tengah', view('laporan.pdf.khs', $data)->render());
        $peserta->penilaian->update(['nilai_keaktifan' => null]);
        $this->get(route('peserta.khs', $peserta))->assertOk();
        $this->assertStringContainsString('digambar di titik tengah', view('laporan.pdf.khs', $data)->render());
    }

    public function test_recap_compares_classification_with_official_staff_decision(): void
    {
        $user = User::factory()->create();
        $angkatan = AngkatanPkpa::factory()->create();
        $sesuai = $this->participant($angkatan, 'A Sesuai', 'S1');
        $sesuai->penilaian->update(['status_aktual' => 'Lulus']);
        $berbeda = $this->participant($angkatan, 'B Berbeda', 'S2');
        $berbeda->penilaian->update(['status_aktual' => 'Lulus']);
        $this->classification($sesuai, $user, 'Lulus', '2026-11-07 10:00:00');
        $this->classification($berbeda, $user, 'Tidak Lulus', '2026-11-07 10:00:00');
        $this->actingAs($user);

        $rows = $this->get(route('laporan.rekap', ['angkatan_id' => $angkatan->id]))->assertOk()->viewData('rows');

        $this->assertSame(['Sesuai', 'Berbeda'], array_column($rows, 'kesesuaian'));
    }

    public function test_empty_reports_render_and_exports_are_valid_without_missing_grades_or_classification_errors(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['laporan.berisiko', 'laporan.rekap'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $book = $this->excel(route('laporan.berisiko.export', ['format' => 'excel']));
        $this->assertSame(1, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
        $peserta = PesertaPkpa::factory()->create();
        $this->get(route('peserta.show', $peserta))->assertOk()->assertDontSee('id="participant-radar"', false);
        $this->get(route('peserta.khs', $peserta))->assertUnprocessable();
    }

    public function test_report_routes_require_login_and_reject_invalid_filters_and_formats(): void
    {
        foreach (['laporan.berisiko', 'laporan.rekap'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        foreach (['laporan.berisiko.export', 'laporan.rekap.export'] as $route) {
            $this->get(route($route, ['format' => 'pdf']))->assertRedirect(route('login'));
            $this->get(route($route, ['format' => 'excel']))->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create());
        $this->getJson(route('laporan.rekap.export', ['format' => 'pdf', 'angkatan_id' => '1 OR 1=1']))->assertUnprocessable()->assertJsonValidationErrors('angkatan_id');
        $this->get(route('laporan.berisiko.export', ['format' => 'html']))->assertNotFound();
    }

    /** @param list<int|float> $scores */
    private function participant(AngkatanPkpa $angkatan, string $name, string $number, array $scores = [85, 80, 75, 70, 90, 65]): PesertaPkpa
    {
        $peserta = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create(['nama_lengkap' => $name, 'nomor_peserta' => $number]);
        PenilaianPkpa::factory()->for($peserta, 'peserta')->create(array_combine(array_keys(PenilaianPkpa::FEATURE_LABELS), $scores));

        return $peserta;
    }

    private function classification(PesertaPkpa $peserta, User $user, string $status, string $date): void
    {
        HasilKlasifikasi::factory()->create(['peserta_id' => $peserta->id, 'petugas_id' => $user->id, 'status' => $status, 'waktu_klasifikasi' => $date]);
    }

    private function excel(string $url): Spreadsheet
    {
        $response = $this->get($url);
        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file = UploadedFile::fake()->createWithContent('report.xlsx', $response->streamedContent());

        return IOFactory::load($file->getRealPath());
    }
}
