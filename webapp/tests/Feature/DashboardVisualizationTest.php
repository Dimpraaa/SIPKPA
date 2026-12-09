<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilEvaluasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use App\Services\EvaluasiKelulusanService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardVisualizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_separates_actual_status_and_academic_averages_from_latest_evaluations(): void
    {
        $fixture = $this->dashboardFixture();
        $this->actingAs($fixture['user']);

        $response = $this->get(route('dashboard'));

        $response->assertOk()->assertSee('Dashboard')->assertSee('Rata-rata Nilai per Angkatan')
            ->assertSee('Status Kelulusan Aktual')->assertSee('Hasil Evaluasi Forward Chaining')
            ->assertSee('Pengujian aturan')->assertSee('Pilih angkatan untuk cakupan aturan')
            ->assertDontSee('LUA-')->assertDontSee('Random Forest')->assertDontSee('prediksi');
        $response->assertSeeText('Sudah dievaluasi')->assertSeeText('Belum dievaluasi')
            ->assertSeeText('1 peserta (33,3%)')->assertSeeText('2 peserta (66,7%)')
            ->assertSee('Evaluasi terbaru per peserta');
        $this->assertSame([
            'peserta' => 5, 'lulus' => 1, 'perhatian' => 2, 'dievaluasi' => 3, 'belum_evaluasi' => 2,
        ], $response->viewData('ringkasan'));
        $this->assertSame([
            'dinilai' => 4, 'belum_dinilai' => 1, 'status_ditentukan' => 3,
            'lulus' => 1, 'tidak_lulus' => 2, 'belum_ditentukan' => 1,
        ], $response->viewData('akademik'));
        $chartData = $this->chartData($response);
        $this->assertSame(['akademik', 'aktual', 'evaluasi'], array_keys($chartData));
        $this->assertSame(['Angkatan X', 'Angkatan XI', 'Angkatan XII'], $chartData['akademik']['labels']);
        $this->assertSame([42, 0, 75], $chartData['akademik']['values']);
        $this->assertSame([1, 2, 1, 1], $chartData['aktual']['values']);
        $this->assertSame(['Lulus', 'Belum Lulus', 'Data Belum Lengkap', 'Evaluasi Ditunda', 'Masukan Ditolak'], $chartData['evaluasi']['labels']);
        $this->assertSame([1, 2, 0, 0, 0], $chartData['evaluasi']['values']);
        $this->assertSame([2, 1, 1], $chartData['akademik']['counts']);
        $this->assertSame([50.0, 0.0, null], array_column($response->viewData('tren'), 'persentase_kelulusan'));
        $this->assertSame([90.0, 0.0, 75.0], array_column(array_column($response->viewData('tren'), 'rata_rata'), 'persen_kehadiran'));
        $pengujian = $response->viewData('pengujian');
        $this->assertSame([3, 1, 33.33], [$pengujian['dibandingkan'], $pengujian['sesuai'], $pengujian['kesesuaian']]);
        $this->assertNull($pengujian['cakupan']);
        $this->assertCount(3, $response->viewData('riwayat'));
        $this->assertDatabaseCount('hasil_evaluasi', 5);
    }

    public function test_cohort_filter_scopes_both_visualizations_summaries_history_and_navigation(): void
    {
        $fixture = $this->dashboardFixture();
        $this->actingAs($fixture['user']);

        $response = $this->get(route('dashboard', ['angkatan_id' => $fixture['x']->id]));

        $response->assertOk();
        $this->assertSame([
            'peserta' => 3, 'lulus' => 1, 'perhatian' => 1, 'dievaluasi' => 2, 'belum_evaluasi' => 1,
        ], $response->viewData('ringkasan'));
        $chartData = $this->chartData($response);
        $this->assertSame([1, 1, 0, 1], $chartData['aktual']['values']);
        $this->assertSame(['Angkatan X'], $chartData['akademik']['labels']);
        $this->assertSame([42], $chartData['akademik']['values']);
        $this->assertSame(2, $response->viewData('akademik')['dinilai']);
        $response->assertSee(route('peserta.index', ['angkatan_id' => $fixture['x']->id]))
            ->assertSee(route('evaluasi.index', ['angkatan_id' => $fixture['x']->id]))
            ->assertSee(route('laporan.berisiko', ['angkatan_id' => $fixture['x']->id]))
            ->assertSee('Versi 1')->assertDontSee('S01');
        $pengujian = $response->viewData('pengujian');
        $this->assertSame(['R4', 'R6'], $pengujian['aturan_dijalankan']);
        $this->assertSame(17, $pengujian['aturan_aktif']);
        $this->assertSame(11.76, $pengujian['cakupan']);
        $this->assertSame([2, 0], [$pengujian['dibandingkan'], $pengujian['sesuai']]);
        $this->assertCount(2, $response->viewData('riwayat'));
        $response->assertSeeText('1 peserta (50,0%)');
        $response = $this->get(route('dashboard', ['angkatan_id' => $fixture['xii']->id]));
        $response->assertOk()->assertSee('Belum ada hasil evaluasi tersimpan.')->assertSee('Belum ada versi aktif')
            ->assertSee('id="aktual-chart"', false)->assertSee('id="akademik-chart"', false)->assertDontSee('id="evaluasi-chart"', false);
        $this->assertSame([0, 0, 1, 0], $this->chartData($response)['aktual']['values']);
        $this->assertSame(['Angkatan XII'], $this->chartData($response)['akademik']['labels']);
        $this->get(route('dashboard', ['angkatan_id' => $fixture['xi']->id]))->assertOk()
            ->assertSeeText('1 peserta (100,0%)')->assertSeeText('0 peserta (0,0%)');
    }

    public function test_dashboard_handles_empty_database_without_fake_metrics(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));

        $response = $this->get(route('dashboard'));

        $response->assertOk()->assertSee('Belum ada hasil evaluasi tersimpan.')->assertSee('Belum ada penilaian')->assertSee('Belum ada angkatan berjalan')
            ->assertDontSee('id="akademik-chart"', false)->assertDontSee('id="aktual-chart"', false)
            ->assertDontSee('id="evaluasi-chart"', false)->assertSeeText('0 peserta (—)');
        $this->assertNull($response->viewData('pengujian')['kesesuaian']);
        $this->assertSame([0, 0, 0, 0], $this->chartData($response)['aktual']['values']);
        $this->assertSame([], $this->chartData($response)['akademik']['labels']);

        $angkatan = AngkatanPkpa::factory()->create();
        $response = $this->get(route('dashboard', ['angkatan_id' => $angkatan->id]));
        $response->assertOk();
        $this->assertSame([null], $this->chartData($response)['akademik']['values']);
        $this->assertSame([0, 0, 0, 0], $this->chartData($response)['aktual']['values']);
    }

    public function test_dashboard_requires_authentication_validates_filter_and_serializes_chart_labels_safely(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));
        $this->getJson(route('dashboard', ['angkatan_id' => '1 OR 1=1']))->assertUnprocessable()->assertJsonValidationErrors('angkatan_id');
        $this->getJson(route('dashboard', ['angkatan_id' => 99999]))->assertUnprocessable()->assertJsonValidationErrors('angkatan_id');
        $name = '</script><img src=x onerror=alert(1)>';
        $angkatan = AngkatanPkpa::factory()->create(['nama_angkatan' => $name]);

        $response = $this->get(route('dashboard'));

        $response->assertOk()->assertDontSee($name, false);
        $this->assertSame([$name], $this->chartData($response)['akademik']['labels']);
    }

    public function test_unassessed_participant_is_not_represented_as_a_zero_academic_score(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));
        $peserta = PesertaPkpa::factory()->create();

        $response = $this->get(route('dashboard', ['angkatan_id' => $peserta->angkatan_id]));

        $response->assertOk()->assertSee('Belum ada penilaian')->assertDontSee('id="akademik-chart"', false)
            ->assertSee('id="aktual-chart"', false);
        $this->assertSame([null], $this->chartData($response)['akademik']['values']);
        $this->assertSame([0, 0, 0, 1], $this->chartData($response)['aktual']['values']);
        $this->assertSame(1, $response->viewData('akademik')['belum_dinilai']);
        $this->assertSame(0, $response->viewData('akademik')['belum_ditentukan']);
    }

    public function test_academic_average_includes_zero_and_excludes_participants_without_assessment(): void
    {
        $this->actingAs(User::factory()->create());
        $angkatan = AngkatanPkpa::factory()->create();
        $this->assessment($angkatan, [0, 0, 0, 0, 0, 0], 'Belum Ditentukan');
        $this->assessment($angkatan, [100, 100, 100, 100, 100, 100], 'Belum Ditentukan');
        PesertaPkpa::factory()->for($angkatan, 'angkatan')->create();

        $response = $this->get(route('dashboard', ['angkatan_id' => $angkatan->id]));

        $response->assertOk();
        $this->assertSame([50], $this->chartData($response)['akademik']['values']);
        $this->assertSame([0, 0, 2, 1], $this->chartData($response)['aktual']['values']);
        $this->assertSame(2, $response->viewData('akademik')['dinilai']);
        $this->assertSame(0, $response->viewData('akademik')['status_ditentukan']);
    }

    public function test_layout_shows_latest_running_cohort_and_updates_when_it_finishes(): void
    {
        $this->actingAs(User::factory()->create());
        AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan Lama', 'tanggal_mulai' => '2026-01-01']);
        AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan Berjalan', 'tanggal_mulai' => '2026-10-01']);
        $latest = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan Berjalan Terbaru', 'tanggal_mulai' => '2026-10-01']);
        AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan Selesai', 'tanggal_mulai' => '2026-11-01', 'status_angkatan' => 'selesai']);

        $response = $this->get(route('peserta.index'));

        $response->assertOk()->assertSee('title="Angkatan Berjalan Terbaru"', false)
            ->assertDontSee('title="Angkatan Selesai"', false);

        $latest->update(['status_angkatan' => 'selesai']);
        $this->get(route('angkatan.index'))->assertOk()->assertSee('title="Angkatan Berjalan"', false);
    }

    /** @return array<string, mixed> */
    private function dashboardFixture(): array
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->create();
        $xii = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan XII', 'tanggal_mulai' => '2026-10-01']);
        $xi = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan XI', 'tanggal_mulai' => '2025-06-01', 'status_angkatan' => 'selesai']);
        $x = AngkatanPkpa::factory()->create(['nama_angkatan' => 'Angkatan X', 'tanggal_mulai' => '2025-01-01', 'status_angkatan' => 'selesai']);
        $versiX = app(EvaluasiKelulusanService::class)->buatVersiDefault($x);
        $first = $this->assessment($x, [100, 80, 60, 40, 20, 0], 'Lulus');
        $second = $this->assessment($x, [80, 60, 40, 20, 0, 100], 'Tidak Lulus');
        PesertaPkpa::factory()->for($x, 'angkatan')->create();
        $third = $this->assessment($xi, [0, 0, 0, 0, 0, 0], 'Tidak Lulus');
        $this->assessment($xii, [75, 75, 75, 75, 75, 75], 'Belum Ditentukan');
        foreach ([
            [$first, 'Belum Lulus', '2026-11-07 10:00:00'],
            [$first, 'Lulus', '2026-11-06 10:00:00'],
            [$second, 'Belum Lulus', '2026-11-07 10:00:00'],
            [$second, 'Lulus', '2026-11-07 10:00:00'],
            [$third, 'Belum Lulus', '2026-11-07 10:00:00'],
        ] as [$nilai, $status, $date]) {
            HasilEvaluasi::factory()->withJejak($status === 'Lulus' ? 'R6' : 'R4')->create([
                'peserta_id' => $nilai->peserta_id, 'petugas_id' => $user->id, 'status' => $status, 'waktu_evaluasi' => $date,
                'versi_id' => $nilai->id === $third->id ? null : $versiX->id,
            ]);
        }

        return compact('user', 'x', 'xi', 'xii');
    }

    /** @param list<int> $values */
    private function assessment(AngkatanPkpa $angkatan, array $values, string $status): PenilaianPkpa
    {
        $peserta = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create();

        return PenilaianPkpa::factory()->for($peserta, 'peserta')->create([
            ...array_combine(array_keys(PenilaianPkpa::FEATURE_LABELS), $values), 'status_aktual' => $status,
        ]);
    }

    /** @return array<string, mixed> */
    private function chartData(TestResponse $response): array
    {
        $matched = preg_match('/<script id="dashboard-chart-data" type="application\/json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $this->assertSame(1, $matched);

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
