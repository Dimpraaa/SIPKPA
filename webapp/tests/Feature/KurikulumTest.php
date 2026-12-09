<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\KurikulumPkpa;
use App\Models\User;
use App\Services\AcademicReportService;
use Database\Seeders\KurikulumSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class KurikulumTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_propindo_curriculum_has_17_materials_and_24_sessions_and_seed_is_idempotent(): void
    {
        $this->seed(KurikulumSeeder::class);
        $this->seed(KurikulumSeeder::class);
        $kurikulum = KurikulumPkpa::with('materi')->sole();
        $this->assertSame('PROPINDO-V1', $kurikulum->versi);
        $this->assertCount(17, $kurikulum->materi);
        $this->assertEquals(24, $kurikulum->materi->sum('jumlah_sesi'));
        $this->assertEquals(['dasar' => 4, 'litigasi' => 14, 'nonlitigasi' => 4, 'pendukung' => 2],
            $kurikulum->materi->groupBy('kelompok')->map->sum('jumlah_sesi')->all());
        $this->assertSame('Kode Etik Advokat', $kurikulum->materi->firstWhere('urutan', 3)->nama_materi);
        $this->assertSame('Legal Research', $kurikulum->materi->last()->nama_materi);
        $this->assertDatabaseCount('angkatan_pkpa', 0);
    }

    public function test_admin_can_create_edit_and_delete_unused_curriculum(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/kurikulum/create')->assertOk()->assertSee('Tambah materi');
        $this->post('/kurikulum', $this->payload())->assertSessionHasNoErrors()->assertRedirect();
        $kurikulum = KurikulumPkpa::sole();
        $this->assertDatabaseHas('materi_kurikulum', ['kurikulum_id' => $kurikulum->id, 'nama_materi' => 'Kode Etik Advokat', 'jumlah_sesi' => 2]);
        $this->get('/kurikulum/'.$kurikulum->id)->assertOk()->assertSee('2 sesi');
        $this->get('/kurikulum/'.$kurikulum->id.'/edit')->assertOk()->assertSee('Kode Etik Advokat');
        $payload = $this->payload();
        $payload['materi'][0]['nama_materi'] = 'Legal Research';
        $payload['materi'][0]['kelompok'] = 'pendukung';
        $this->put('/kurikulum/'.$kurikulum->id, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseMissing('materi_kurikulum', ['nama_materi' => 'Kode Etik Advokat']);
        $this->assertDatabaseHas('materi_kurikulum', ['nama_materi' => 'Legal Research']);
        $this->delete('/kurikulum/'.$kurikulum->id)->assertRedirect('/kurikulum');
        $this->assertDatabaseCount('kurikulum_pkpa', 0);
        $this->assertDatabaseCount('materi_kurikulum', 0);
    }

    public function test_invalid_materials_are_rejected_without_partial_writes(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = $this->payload();
        $payload['materi'] = [
            ['kelompok' => 'invalid', 'nama_materi' => '', 'jumlah_sesi' => 0, 'kkm' => 101, 'komponen_nilai' => 'persen_kehadiran', 'urutan' => 1],
            ['kelompok' => 'dasar', 'nama_materi' => 'Materi lain', 'jumlah_sesi' => 1.5, 'kkm' => -1, 'urutan' => 1],
            ['kelompok' => 'dasar', 'nama_materi' => 'Tanpa KKM', 'jumlah_sesi' => 1, 'kkm' => 70.5, 'urutan' => 2],
            ['kelompok' => 'dasar', 'nama_materi' => 'KKM kosong', 'jumlah_sesi' => 1, 'urutan' => 3],
        ];
        $this->post('/kurikulum', $payload)->assertSessionHasErrors([
            'materi.0.kelompok', 'materi.0.nama_materi', 'materi.0.jumlah_sesi', 'materi.0.kkm', 'materi.0.komponen_nilai',
            'materi.1.jumlah_sesi', 'materi.1.urutan', 'materi.1.kkm', 'materi.2.kkm', 'materi.3.kkm',
        ]);
        $this->assertDatabaseCount('kurikulum_pkpa', 0);
        $this->post('/kurikulum', ['nama' => '', 'versi' => '', 'materi' => []])->assertSessionHasErrors(['nama', 'versi', 'materi']);
    }

    public function test_duplicate_version_and_unexpected_nested_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/kurikulum', $this->payload())->assertSessionHasNoErrors();
        $this->post('/kurikulum', $this->payload())->assertSessionHasErrors('versi');
        $payload = $this->payload('V2');
        $payload['materi'][0]['kurikulum_id'] = 999;
        $this->post('/kurikulum', $payload)->assertSessionHasErrors('materi.0');
        $this->assertDatabaseCount('kurikulum_pkpa', 1);
    }

    public function test_used_version_is_immutable_and_can_be_copied_without_affecting_old_cohorts(): void
    {
        $this->seed(KurikulumSeeder::class);
        $original = KurikulumPkpa::sole();
        $angkatan = AngkatanPkpa::factory()->create(['kurikulum_id' => $original->id]);
        $this->actingAs(User::factory()->create());
        $this->put('/kurikulum/'.$original->id, $this->payload())->assertSessionHasErrors('kurikulum');
        $this->delete('/kurikulum/'.$original->id)->assertSessionHasErrors('kurikulum');
        $this->get('/kurikulum/'.$original->id.'/edit')->assertRedirect('/kurikulum/'.$original->id);
        $this->get('/kurikulum/create?salin='.$original->id)->assertOk()->assertSee('Kode Etik Advokat')->assertSee('Legal Research');
        $this->get('/kurikulum/create?salin=999999')->assertNotFound();
        $this->post('/kurikulum', $this->payload('PROPINDO-V2'))->assertSessionHasNoErrors();
        $this->seed(KurikulumSeeder::class);
        $this->assertEquals($original->id, $angkatan->fresh()->kurikulum_id);
        $this->assertSame('PROPINDO-V1', $original->fresh()->versi);
        $this->assertCount(17, $original->fresh()->materi);
        $this->assertDatabaseCount('kurikulum_pkpa', 2);
    }

    public function test_assignment_preserves_period_and_does_not_automatically_assign_existing_cohorts(): void
    {
        $old = AngkatanPkpa::factory()->create();
        $this->seed(KurikulumSeeder::class);
        $kurikulum = KurikulumPkpa::sole();
        $this->actingAs(User::factory()->create());
        $this->get('/angkatan/create')->assertOk()->assertSee('PROPINDO-V1');
        $this->post('/angkatan', $this->cohortPayload($kurikulum->id))->assertSessionHasNoErrors();
        $new = AngkatanPkpa::where('kode_angkatan', 'PKPA-BARU')->sole();
        $this->assertEquals($kurikulum->id, $new->kurikulum_id);
        $this->assertSame('2026-12-20', $new->tanggal_selesai->format('Y-m-d'));
        $this->assertNull($old->fresh()->kurikulum_id);
        $this->get('/angkatan/'.$new->id)->assertOk()->assertSee('24 sesi')->assertSee('Legal Research');
        $this->get('/angkatan/'.$old->id)->assertOk()->assertSee('Belum ditetapkan');
        $this->get('/angkatan')->assertOk()->assertSee('PROPINDO-V1');
        $this->put('/angkatan/'.$old->id, [...$this->cohortPayload($kurikulum->id), 'kode_angkatan' => $old->kode_angkatan])->assertSessionHasNoErrors();
        $this->assertEquals($kurikulum->id, $old->fresh()->kurikulum_id);
        $this->post('/angkatan', [...$this->cohortPayload(999999), 'kode_angkatan' => 'INVALID'])->assertSessionHasErrors('kurikulum_id');
    }

    public function test_completed_cohort_keeps_its_assigned_curriculum(): void
    {
        $first = KurikulumPkpa::factory()->create();
        $second = KurikulumPkpa::factory()->create();
        $angkatan = AngkatanPkpa::factory()->create(['kurikulum_id' => $first->id, 'status_angkatan' => 'selesai']);
        $this->actingAs(User::factory()->create());
        $payload = [...$this->cohortPayload($second->id), 'kode_angkatan' => $angkatan->kode_angkatan];
        $this->put('/angkatan/'.$angkatan->id, $payload)->assertSessionHasErrors('kurikulum_id');
        $this->put('/angkatan/'.$angkatan->id, [...$payload, 'kurikulum_id' => null])->assertSessionHasErrors('kurikulum_id');
        $this->assertEquals($first->id, $angkatan->fresh()->kurikulum_id);
        $this->put('/angkatan/'.$angkatan->id, [...$payload, 'kurikulum_id' => $first->id, 'status_angkatan' => 'selesai'])->assertSessionHasNoErrors();
    }

    public function test_management_can_read_but_cannot_modify_curriculum(): void
    {
        $this->seed(KurikulumSeeder::class);
        $kurikulum = KurikulumPkpa::sole();
        $angkatan = AngkatanPkpa::factory()->create(['kurikulum_id' => $kurikulum->id]);
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));
        $this->get('/kurikulum')->assertOk()->assertSee('24 sesi')->assertDontSee('Tambah kurikulum');
        $this->get('/kurikulum/'.$kurikulum->id)->assertOk()->assertSee('Kode Etik Advokat')->assertDontSee('Buat versi baru');
        $this->get('/angkatan/'.$angkatan->id)->assertOk()->assertSee('PROPINDO-V1')->assertDontSee('Ubah angkatan');
        $this->get('/kurikulum/create')->assertForbidden();
        $this->get('/kurikulum/'.$kurikulum->id.'/edit')->assertForbidden();
        $this->post('/kurikulum', $this->payload())->assertForbidden();
        $this->put('/kurikulum/'.$kurikulum->id, $this->payload())->assertForbidden();
        $this->delete('/kurikulum/'.$kurikulum->id)->assertForbidden();
        $this->assertDatabaseCount('kurikulum_pkpa', 1);
    }

    public function test_guests_cannot_access_curriculum_or_cohort_details(): void
    {
        foreach (['/kurikulum', '/kurikulum/1', '/kurikulum/create', '/kurikulum/1/edit', '/angkatan/1'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/kurikulum', $this->payload())->assertRedirect('/login');
        $this->put('/kurikulum/1', $this->payload())->assertRedirect('/login');
        $this->delete('/kurikulum/1')->assertRedirect('/login');
    }

    public function test_used_version_stays_locked_after_the_last_cohort_is_deleted(): void
    {
        $this->seed(KurikulumSeeder::class);
        $kurikulum = KurikulumPkpa::sole();
        $this->actingAs(User::factory()->create());
        $this->post('/angkatan', $this->cohortPayload($kurikulum->id))->assertSessionHasNoErrors();
        $angkatan = AngkatanPkpa::sole();
        $this->delete('/angkatan/'.$angkatan->id)->assertSessionHasNoErrors();
        $this->put('/kurikulum/'.$kurikulum->id, $this->payload())->assertSessionHasErrors('kurikulum');
        $this->delete('/kurikulum/'.$kurikulum->id)->assertSessionHasErrors('kurikulum');
        $this->get('/kurikulum/'.$kurikulum->id)->assertOk()->assertDontSee('Ubah kurikulum');
    }

    public function test_reopening_a_completed_cohort_does_not_allow_its_curriculum_to_be_replaced(): void
    {
        $first = KurikulumPkpa::factory()->create();
        $second = KurikulumPkpa::factory()->create();
        $angkatan = AngkatanPkpa::factory()->create(['kurikulum_id' => $first->id, 'status_angkatan' => 'selesai']);
        $this->actingAs(User::factory()->create());
        $payload = [...$this->cohortPayload($first->id), 'kode_angkatan' => $angkatan->kode_angkatan];
        $this->put('/angkatan/'.$angkatan->id, $payload)->assertSessionHasNoErrors();
        $this->put('/angkatan/'.$angkatan->id, [...$payload, 'kurikulum_id' => $second->id])->assertSessionHasErrors('kurikulum_id');
        $this->assertEquals($first->id, $angkatan->fresh()->kurikulum_id);
    }

    public function test_invalid_input_returns_to_a_usable_form_without_server_errors(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = [...$this->payload(), 'nama' => ['invalid'], 'versi' => ['invalid'], 'materi' => 'invalid'];
        $this->from('/kurikulum/create')->post('/kurikulum', $payload)->assertSessionHasErrors(['nama', 'versi', 'materi']);
        $this->get('/kurikulum/create')->assertOk()->assertSee('Simpan kurikulum');
        $payload = $this->payload();
        $payload['materi'][0]['nama_materi'] = ['invalid'];
        $payload['materi'][0]['jumlah_sesi'] = ['invalid'];
        $this->from('/kurikulum/create')->post('/kurikulum', $payload)->assertSessionHasErrors(['materi.0.nama_materi', 'materi.0.jumlah_sesi']);
        $this->get('/kurikulum/create')->assertOk();
        $this->assertDatabaseCount('kurikulum_pkpa', 0);
    }

    public function test_admin_sets_kkm_per_material_and_curriculum_page_shows_component_kkm(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/kurikulum/create')->assertOk()->assertSee('KKM')->assertSee('Komponen nilai')->assertSee('value="70"', false);
        $payload = $this->payload();
        $payload['materi'] = [
            ['kelompok' => 'dasar', 'nama_materi' => 'Kode Etik Advokat', 'jumlah_sesi' => 2, 'kkm' => 75, 'komponen_nilai' => 'nilai_kode_etik', 'urutan' => 1],
            ['kelompok' => 'litigasi', 'nama_materi' => 'Hukum Acara Pidana', 'jumlah_sesi' => 2, 'kkm' => 80, 'komponen_nilai' => 'nilai_hukum_acara', 'urutan' => 2],
            ['kelompok' => 'litigasi', 'nama_materi' => 'Hukum Acara Perdata', 'jumlah_sesi' => 1, 'kkm' => 65, 'komponen_nilai' => 'nilai_hukum_acara', 'urutan' => 3],
            ['kelompok' => 'pendukung', 'nama_materi' => 'Legal Research', 'jumlah_sesi' => 1, 'kkm' => 0, 'komponen_nilai' => null, 'urutan' => 4],
        ];
        $this->post('/kurikulum', $payload)->assertSessionHasNoErrors();
        $kurikulum = KurikulumPkpa::with('materi')->sole();
        $this->assertDatabaseHas('materi_kurikulum', ['nama_materi' => 'Kode Etik Advokat', 'kkm' => 75, 'komponen_nilai' => 'nilai_kode_etik']);
        $this->assertDatabaseHas('materi_kurikulum', ['nama_materi' => 'Legal Research', 'kkm' => 0, 'komponen_nilai' => null]);
        $this->assertSame([
            'persen_kehadiran' => 80, 'nilai_kode_etik' => 75, 'nilai_hukum_acara' => 75,
            'nilai_tugas_praktik' => 70, 'nilai_keaktifan' => 70, 'nilai_simulasi_upa' => 70,
        ], AcademicReportService::standards($kurikulum));
        $this->get('/kurikulum/'.$kurikulum->id)->assertOk()->assertSee('KKM per komponen nilai')
            ->assertSeeInOrder(['Kode Etik Advokat', 'Kode Etik', '2', '75'])->assertDontSee('asumsi simulasi');
        $this->get('/kurikulum/'.$kurikulum->id.'/edit')->assertOk()->assertSee('value="80"', false);
        $payload['materi'][2]['kkm'] = 66;
        $this->put('/kurikulum/'.$kurikulum->id, $payload)->assertSessionHasNoErrors();
        $this->assertEquals(75.33, AcademicReportService::standards($kurikulum->fresh('materi'))['nilai_hukum_acara']);
    }

    public function test_seeded_curriculum_maps_code_of_ethics_and_procedural_law_materials(): void
    {
        $this->seed(KurikulumSeeder::class);
        $materi = KurikulumPkpa::with('materi')->sole()->materi;
        $this->assertSame(['Kode Etik Advokat'], $materi->where('komponen_nilai', 'nilai_kode_etik')->pluck('nama_materi')->all());
        $this->assertCount(10, $materi->where('komponen_nilai', 'nilai_hukum_acara'));
        $this->assertSame(75, $materi->firstWhere('nama_materi', 'Kode Etik Advokat')->kkm, 'KKM kode etik default kurikulum 75.');
        $this->assertTrue($materi->where('nama_materi', '!=', 'Kode Etik Advokat')->every(fn ($item): bool => $item->kkm === 70));
    }

    private function payload(string $versi = 'V1'): array
    {
        return ['nama' => 'Kurikulum PKPA Propindo', 'versi' => $versi, 'materi' => [
            ['kelompok' => 'dasar', 'nama_materi' => 'Kode Etik Advokat', 'jumlah_sesi' => 2, 'kkm' => 70, 'komponen_nilai' => 'nilai_kode_etik', 'urutan' => 1],
        ]];
    }

    private function cohortPayload(?int $kurikulumId): array
    {
        return ['kode_angkatan' => 'PKPA-BARU', 'nama_angkatan' => 'Angkatan Baru', 'tanggal_mulai' => '2026-10-03',
            'tanggal_selesai' => '2026-12-20', 'status_angkatan' => 'berjalan', 'kurikulum_id' => $kurikulumId];
    }
}
