<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\HasilKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use App\Services\AcademicReportService;
use Database\Seeders\LabelKelulusanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProjectInitializationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_application_time_uses_western_indonesia_time_by_default(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
    }

    public function test_times_stored_in_utc_before_timezone_change_are_shifted_to_wib_once(): void
    {
        $peserta = PesertaPkpa::factory()->create();
        $petugas = User::factory()->create();
        $arsip = fn (string $waktu): int => DB::table('hasil_evaluasi')->insertGetId(['peserta_id' => $peserta->id, 'petugas_id' => $petugas->id, 'status' => 'Lulus', 'keterangan' => 'Arsip', 'snapshot_fakta' => '{}', 'waktu_evaluasi' => $waktu]);
        $lama = $arsip('2026-12-09 17:22:30');
        $baru = $arsip('2026-12-10 01:00:00');
        $waktu = fn (int $id): string => DB::table('hasil_evaluasi')->where('id', $id)->value('waktu_evaluasi');
        $migrasi = require database_path('migrations/2026_12_10_000002_geser_waktu_tersimpan_utc_ke_wib.php');

        $migrasi->up();

        $this->assertSame('2026-12-10 00:22:30', $waktu($lama));
        $this->assertSame('2026-12-10 01:00:00', $waktu($baru));

        $migrasi->down();

        $this->assertSame('2026-12-09 17:22:30', $waktu($lama));
        $this->assertSame('2026-12-10 01:00:00', $waktu($baru));
    }

    public function test_seeder_creates_accounts_cohorts_and_curriculum_with_eight_simulated_staff_differences(): void
    {
        $this->freezeTime();

        $this->seed();

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('angkatan_pkpa', 3);
        $this->assertDatabaseCount('peserta_pkpa', 250);
        $this->assertDatabaseCount('penilaian_pkpa', 250);
        foreach (['versi_aturan', 'aturan_evaluasi', 'hasil_evaluasi', 'model_klasifikasi', 'hasil_klasifikasi'] as $tabel) {
            $this->assertDatabaseCount($tabel, 0);
        }
        $this->assertSame(3, AngkatanPkpa::whereNotNull('kurikulum_id')->count());
        foreach (AngkatanPkpa::with('kurikulum.materi')->get() as $angkatan) {
            $this->assertSame(75, AcademicReportService::standards($angkatan->kurikulum)['nilai_kode_etik']);
            $this->assertSame(70, AcademicReportService::standards($angkatan->kurikulum)['nilai_hukum_acara']);
        }

        $admin = User::where('email', 'admin@propindo.id')->firstOrFail();
        $manajemen = User::where('email', 'manajemen@propindo.id')->firstOrFail();
        $this->assertSame('admin_akademik', $admin->role);
        $this->assertSame('manajemen', $manajemen->role);
        $this->assertTrue(Hash::check('password123', $admin->password));
        $this->assertTrue(Hash::check('password123', $manajemen->password));

        foreach (['PKPA-X', 'PKPA-XI'] as $kode) {
            $angkatan = AngkatanPkpa::with('peserta.penilaian')->where('kode_angkatan', $kode)->firstOrFail();
            $penilaian = $angkatan->peserta->pluck('penilaian');
            $this->assertSame('selesai', $angkatan->status_angkatan);
            $this->assertCount(100, $penilaian);
            $this->assertSame(0, $penilaian->where('status_aktual', 'Belum Ditentukan')->count());

            $dibalik = $angkatan->peserta->filter(fn (PesertaPkpa $peserta): bool => LabelKelulusanSeeder::labelAturan($peserta->penilaian) !== $peserta->penilaian->status_aktual)
                ->map(fn (PesertaPkpa $peserta): int => (int) substr($peserta->nomor_peserta, -3))->sort()->values()->all();
            $this->assertSame(LabelKelulusanSeeder::DIBALIK[$angkatan->kode_angkatan === 'PKPA-X' ? 'X' : 'XI'], $dibalik);
            $this->assertSame($kode === 'PKPA-X' ? 25 : 37, $penilaian->where('status_aktual', 'Lulus')->count());
        }

        $aktif = AngkatanPkpa::with('peserta.penilaian')->where('kode_angkatan', 'PKPA-XII')->firstOrFail();
        $this->assertSame('berjalan', $aktif->status_angkatan);
        $this->assertCount(50, $aktif->peserta);
        $this->assertSame(50, $aktif->peserta->pluck('penilaian')->where('status_aktual', 'Belum Ditentukan')->count());

        foreach ([
            'persen_kehadiran', 'nilai_kode_etik', 'nilai_hukum_acara',
            'nilai_tugas_praktik', 'nilai_keaktifan', 'nilai_simulasi_upa',
        ] as $fitur) {
            $this->assertGreaterThan(10, $aktif->peserta->pluck('penilaian')->pluck($fitur)->unique()->count());
            $this->assertGreaterThanOrEqual(0, PenilaianPkpa::min($fitur));
            $this->assertLessThanOrEqual(100, PenilaianPkpa::max($fitur));
        }
    }

    public function test_label_uses_all_six_scores_with_inclusive_limits(): void
    {
        $nilai = fn (array $ubah = []): PenilaianPkpa => new PenilaianPkpa([
            'persen_kehadiran' => 80, 'nilai_kode_etik' => 70, 'nilai_hukum_acara' => 70,
            'nilai_tugas_praktik' => 70, 'nilai_keaktifan' => 70, 'nilai_simulasi_upa' => 70, ...$ubah,
        ]);

        $this->assertSame('Lulus', LabelKelulusanSeeder::labelAturan($nilai()));
        foreach (array_keys(PenilaianPkpa::FEATURE_LABELS) as $atribut) {
            $batas = $atribut === 'persen_kehadiran' ? 79.99 : 69.99;
            $this->assertSame('Tidak Lulus', LabelKelulusanSeeder::labelAturan($nilai([$atribut => $batas])), $atribut);
        }
    }

    public function test_label_seeder_changes_only_the_simulated_finished_cohorts(): void
    {
        $lain = PenilaianPkpa::factory()->create(['status_aktual' => 'Belum Ditentukan']);
        $peserta = PesertaPkpa::factory()->create(['nomor_peserta' => 'PROPINDO-X-001']);
        $nilai = PenilaianPkpa::factory()->for($peserta, 'peserta')->create(['persen_kehadiran' => 50, 'status_aktual' => 'Lulus']);

        $this->seed(LabelKelulusanSeeder::class);

        $this->assertSame('Tidak Lulus', $nilai->fresh()->status_aktual);
        $this->assertSame('Belum Ditentukan', $lain->fresh()->status_aktual);
    }

    public function test_reseeding_preserves_participant_and_assessment_identities_without_duplicates(): void
    {
        $this->freezeTime();
        $this->seed();
        $sebelum = PenilaianPkpa::orderBy('id')->get()->toArray();

        $this->seed();

        $this->assertSame($sebelum, PenilaianPkpa::orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('angkatan_pkpa', 3);
        $this->assertDatabaseCount('peserta_pkpa', 250);
    }

    public function test_classification_history_resolves_relationships_and_tree_details(): void
    {
        $hasil = HasilKlasifikasi::factory()->create(['status' => 'Tidak Lulus'])->fresh();

        $this->assertTrue($hasil->peserta->hasilKlasifikasi->contains($hasil));
        $this->assertTrue($hasil->peserta->klasifikasiTerbaru->is($hasil));
        $this->assertTrue($hasil->model->hasil->contains($hasil));
        $this->assertCount(100, $hasil->rincian_pohon);
        $this->assertSame(['0,00%', '100,00%'], [$hasil->persenLulus(), $hasil->persenTidakLulus()]);
    }
}
