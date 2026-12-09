<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilEvaluasi;
use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use App\Services\EvaluasiKelulusanService;
use App\Services\ForwardChainingEngine;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PeringatanDiniTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function evaluasi(PenilaianPkpa $nilai, string $status, mixed $waktu = null, string $kode = 'R4', ?string $keterangan = null): HasilEvaluasi
    {
        return HasilEvaluasi::factory()->withJejak($kode)->create([
            'peserta_id' => $nilai->peserta_id, 'status' => $status, 'waktu_evaluasi' => $waktu ?? now(),
            'keterangan' => $keterangan ?? 'Kehadiran di bawah batas 80%.',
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
        $alasan = 'Kehadiran di bawah batas 80%. <script>alert(1)</script>';
        $this->evaluasi($nilai, 'Belum Lulus', now()->subDay(), 'R4', $alasan);

        $response = $this->get(route('laporan.berisiko'));

        $response->assertOk()->assertSee('Peringatan Dini')->assertSee('79,99%')->assertSee('0,00')
            ->assertSee('+1 indikator lainnya di detail')->assertSee('Status kelulusan aktual')
            ->assertSee('Evaluasi Forward Chaining terbaru')->assertSee('Indikator penilaian terkini')
            ->assertSee('Jejak: <span class="font-semibold">R4</span>', false)
            ->assertSee('Nilai telah diperbarui setelah evaluasi. Jalankan evaluasi ulang.')
            ->assertSee($alasan)->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Random Forest')->assertDontSee('prediksi')
            ->assertSee('Batas minimal kehadiran 80%')
            ->assertDontSee('PERADI')->assertDontSee('simulasi penelitian')->assertDontSee('Tabel 3.3');
        foreach (['Kehadiran', 'Kode Etik', 'Hukum Acara', 'Tugas Praktik', 'Keaktifan', 'Simulasi UPA'] as $label) {
            $response->assertSee($label);
        }
        $row = $response->viewData('rows')[0];
        $this->assertSame(['persen_kehadiran', 'nilai_hukum_acara', 'nilai_tugas_praktik'], $row['indikator']);
        $this->assertSame('Lulus', $row['status_aktual']);
        $this->assertSame('Belum Lulus', $row['status_evaluasi']);
        $this->assertSame('R4', $row['jejak']);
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
            $this->evaluasi($nilai, 'Belum Lulus');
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

    public function test_membership_follows_latest_evaluation_not_current_indicators(): void
    {
        $this->actingAs(User::factory()->create());
        $high = PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 95));
        $this->evaluasi($high, 'Data Belum Lengkap', now(), 'R2');
        $low = PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 0));
        $this->evaluasi($low, 'Belum Lulus', now()->subDay());
        $this->evaluasi($low, 'Lulus', now(), 'R6');
        PenilaianPkpa::factory()->create(array_fill_keys(array_keys(PenilaianPkpa::FEATURE_LABELS), 0));

        $response = $this->get(route('laporan.berisiko'));

        $response->assertOk()->assertSee('Tidak ada nilai di bawah KKM');
        $this->assertSame([$high->peserta_id], array_column($response->viewData('rows'), 'id'));
        $this->assertSame([], $response->viewData('rows')[0]['indikator']);
    }

    public function test_status_filter_limits_rows_to_one_conclusion(): void
    {
        $this->actingAs(User::factory()->create());
        $belumLulus = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'Andi']), 'peserta')->create();
        $belumLengkap = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'Budi']), 'peserta')->create();
        $ditunda = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'Citra']), 'peserta')->create();
        $this->evaluasi($belumLulus, 'Belum Lulus');
        $this->evaluasi($belumLengkap, 'Data Belum Lengkap', now(), 'R2');
        $this->evaluasi($ditunda, 'Evaluasi Ditunda', now(), 'R1');

        $this->assertSame([$belumLulus->peserta_id, $belumLengkap->peserta_id, $ditunda->peserta_id], array_column($this->get(route('laporan.berisiko'))->viewData('rows'), 'id'));
        $response = $this->get(route('laporan.berisiko', ['status' => 'Data Belum Lengkap']));

        $response->assertOk();
        $this->assertSame([$belumLengkap->peserta_id], array_column($response->viewData('rows'), 'id'));
        $this->assertSame(['R2'], array_column($response->viewData('rows'), 'jejak'));
    }

    public function test_combined_filters_survive_pagination_and_excel_exports_all_matches(): void
    {
        $user = User::factory()->create(['role' => 'manajemen']);
        $this->actingAs($user);
        $angkatan = AngkatanPkpa::factory()->create();
        for ($i = 1; $i <= 21; $i++) {
            $peserta = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create(['nama_lengkap' => sprintf('Peserta Uji %02d', $i)]);
            $this->evaluasi(PenilaianPkpa::factory()->for($peserta, 'peserta')->create(), 'Belum Lulus');
        }
        $outside = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->state(['nama_lengkap' => 'Peserta Uji di Luar Angkatan']), 'peserta')->create();
        $this->evaluasi($outside, 'Belum Lulus');
        $other = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->for($angkatan, 'angkatan')->state(['nama_lengkap' => 'Peserta Uji Data Kosong']), 'peserta')->create();
        $this->evaluasi($other, 'Data Belum Lengkap', now(), 'R2');
        $filters = ['q' => 'Peserta Uji', 'angkatan_id' => $angkatan->id, 'status' => 'Belum Lulus'];

        $response = $this->get(route('laporan.berisiko', [...$filters, 'page' => 2]));

        $response->assertOk()->assertSee('21')->assertSee('Peserta Uji 21')->assertDontSee('Peserta Uji di Luar Angkatan')->assertDontSee('Peserta Uji Data Kosong')
            ->assertSee(route('laporan.berisiko.export', ['format' => 'excel']));
        $this->assertSame(21, $response->viewData('total'));
        $this->assertSame(['Peserta Uji 21'], array_column($response->viewData('rows'), 'nama_lengkap'));
        parse_str(parse_url($response->viewData('pagination')->url(1), PHP_URL_QUERY), $query);
        $this->assertSame('Belum Lulus', $query['status']);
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
            ->assertSee('Daftar ini hanya memuat peserta yang evaluasi terbarunya belum Lulus.')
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
        $result = HasilEvaluasi::factory()->withJejak('R4')->create(['status' => 'Belum Lulus']);

        $response = $this->get(route('laporan.berisiko', ['q' => $result->peserta->nomor_peserta, 'status' => 'Belum Lulus', 'page' => 99]));

        $response->assertOk()->assertSee('Halaman ini tidak memiliki peserta')->assertSee($response->viewData('pagination')->url(1));
    }

    public function test_attendance_indicator_reads_threshold_from_active_rule_version(): void
    {
        $this->actingAs(User::factory()->create());
        $angkatan = AngkatanPkpa::factory()->create();
        $aturan = array_map(function (array $rule): array {
            if (in_array($rule['kode'], ['R4', 'R5'], true)) {
                $rule['kondisi']['syarat'][0]['nilai'] = 75;
            }

            return $rule;
        }, ForwardChainingEngine::aturanDefault());
        app(EvaluasiKelulusanService::class)->buatVersi($angkatan, $aturan, 'Batas kehadiran 75%.');
        $nilai = PenilaianPkpa::factory()->for(PesertaPkpa::factory()->for($angkatan, 'angkatan'), 'peserta')->create([
            'persen_kehadiran' => 77, 'nilai_kode_etik' => 80, 'nilai_hukum_acara' => 80,
            'nilai_tugas_praktik' => 80, 'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 60,
        ]);
        $lain = PenilaianPkpa::factory()->create(['persen_kehadiran' => 77, 'nilai_simulasi_upa' => 60]);
        $this->evaluasi($nilai, 'Belum Lulus');
        $this->evaluasi($lain, 'Belum Lulus');

        $rows = collect($this->get(route('laporan.berisiko'))->assertOk()->viewData('rows'))->keyBy('id');

        $this->assertSame(75, $rows[$nilai->peserta_id]['standards']['persen_kehadiran']);
        $this->assertNotContains('persen_kehadiran', $rows[$nilai->peserta_id]['indikator']);
        $this->assertSame(80, $rows[$lain->peserta_id]['standards']['persen_kehadiran']);
        $this->assertContains('persen_kehadiran', $rows[$lain->peserta_id]['indikator']);
        $this->get(route('laporan.berisiko', ['angkatan_id' => $angkatan->id]))->assertOk()
            ->assertSee('Batas minimal kehadiran 75% mengikuti versi aturan aktif angkatan.');
        $this->get(route('laporan.rekap', ['angkatan_id' => $angkatan->id]))->assertOk()->assertSee('kehadiran &lt;75%', false);
        $detail = $this->get(route('peserta.show', $nilai->peserta_id))->assertOk();
        $this->assertSame(75, $detail->viewData('standards')['persen_kehadiran']);
        $this->assertSame(75, $detail->viewData('radarData')['standards'][0]);
        $this->get(route('peserta.index'))->assertOk()->assertSee('Di bawah 80%')->assertDontSee('Di bawah 75%');
        $this->get(route('peserta.khs', $nilai->peserta_id))->assertOk();
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function statusEndpoints(): array
    {
        return [
            'halaman' => ['laporan.berisiko', []],
            'pdf' => ['laporan.berisiko.export', ['format' => 'pdf']],
            'excel' => ['laporan.berisiko.export', ['format' => 'excel']],
        ];
    }

    #[DataProvider('statusEndpoints')]
    public function test_invalid_status_is_rejected_by_page_and_exports(string $route, array $parameters): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->getJson(route($route, [...$parameters, 'status' => 'Lulus']));

        $response->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}
