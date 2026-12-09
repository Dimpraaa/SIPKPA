<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\AturanEvaluasi;
use App\Models\HasilEvaluasi;
use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use App\Models\PenilaianPkpa;
use App\Models\PesertaPkpa;
use App\Models\User;
use App\Services\EvaluasiKelulusanService;
use Database\Seeders\AturanEvaluasiSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AturanEvaluasiTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin_akademik']);
    }

    /** Angkatan dengan kurikulum ber-KKM kode etik 75. */
    private function angkatanBerKkm75(bool $denganAturan = true): AngkatanPkpa
    {
        $kurikulum = KurikulumPkpa::factory()->create();
        MateriKurikulum::factory()->for($kurikulum, 'kurikulum')->create(['nama_materi' => 'Kode Etik Advokat', 'kkm' => 75, 'komponen_nilai' => 'nilai_kode_etik', 'urutan' => 1]);
        $angkatan = AngkatanPkpa::factory()->create(['kurikulum_id' => $kurikulum->id, 'status_angkatan' => 'berjalan']);
        if ($denganAturan) {
            app(EvaluasiKelulusanService::class)->buatVersiDefault($angkatan);
        }

        return $angkatan;
    }

    private function peserta(AngkatanPkpa $angkatan, ?float $kehadiran, ?float $kodeEtik): PesertaPkpa
    {
        $peserta = PesertaPkpa::factory()->create(['angkatan_id' => $angkatan->id]);
        PenilaianPkpa::factory()->for($peserta, 'peserta')->create(['persen_kehadiran' => $kehadiran, 'nilai_kode_etik' => $kodeEtik]);

        return $peserta;
    }

    public function test_seeder_membuat_versi_aktif_r1_sampai_r6_sesuai_tabel_3_3(): void
    {
        $angkatan = AngkatanPkpa::factory()->create();

        $this->seed(AturanEvaluasiSeeder::class);
        $this->seed(AturanEvaluasiSeeder::class);

        $versi = $angkatan->versiAturan()->sole();
        $this->assertSame('aktif', $versi->status);
        $this->assertSame(['R1', 'R3', 'R2', 'R4', 'R5', 'R6'], $versi->aturan->pluck('kode')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6], $versi->aturan->pluck('prioritas')->all());
        $this->assertTrue($versi->aturan->every->aktif);
    }

    public function test_staf_melihat_aturan_angkatan_dan_manajemen_hanya_membaca(): void
    {
        $angkatan = $this->angkatanBerKkm75();

        $this->actingAs($this->admin())->get(route('aturan.index', ['angkatan_id' => $angkatan->id]))
            ->assertOk()->assertSee('Basis aturan IF-THEN')->assertSee('Versi 1')
            ->assertSee('Kehadiran (%) kosong ATAU Nilai Kode Etik kosong')
            ->assertSee('Kehadiran (%) ≥ 80 DAN Nilai Kode Etik &lt; KKM Kode Etik', false)
            ->assertSee('Ketentuan PKPA Advokat Propindo')->assertSee('Ketentuan kelulusan PKPA: kehadiran minimal 80%')
            ->assertDontSee('S01')->assertDontSee('Tabel 3.3')->assertDontSee('dikonfirmasi')->assertDontSee('simulasi penelitian')
            ->assertSee('Tambah aturan')->assertSee('Nonaktifkan');

        $this->actingAs(User::factory()->create(['role' => 'manajemen']))->get(route('aturan.index', ['angkatan_id' => $angkatan->id]))
            ->assertOk()->assertSee('Basis aturan IF-THEN')->assertDontSee('Tambah aturan')->assertDontSee('Nonaktifkan');
        $this->post(route('versi-aturan.store', $angkatan), ['kode_versi' => 'X', 'sumber_versi' => 'default'])->assertForbidden();
        $this->get(route('aturan.create', $angkatan->versiAturanAktif))->assertForbidden();
    }

    public function test_staf_menambah_mengubah_dan_menonaktifkan_aturan_tanpa_mengubah_kode(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $versi = $angkatan->versiAturanAktif;

        $this->actingAs($admin)->get(route('aturan.create', $versi))->assertOk()->assertSee('Kondisi (IF)');
        $this->post(route('aturan.store', $versi), [
            'kode' => 'R7', 'prioritas' => 7, 'aktif' => '1', 'logika' => 'semua',
            'syarat' => [
                ['fakta' => 'nilai_hukum_acara', 'operator' => '<', 'nilai' => '', 'fakta_pembanding' => 'kkm_hukum_acara'],
                ['fakta' => '', 'operator' => '<', 'nilai' => ''],
            ],
            'hasil_fakta' => 'status', 'hasil_nilai' => 'Belum Lulus', 'keterangan' => 'Nilai hukum acara di bawah KKM.', 'sumber' => 'Uji staf',
        ])->assertRedirect(route('aturan.index', ['angkatan_id' => $angkatan->id, 'versi_id' => $versi->id]));

        $r7 = $versi->aturan()->where('kode', 'R7')->sole();
        $this->assertSame(['logika' => 'semua', 'syarat' => [['fakta' => 'nilai_hukum_acara', 'operator' => '<', 'fakta_pembanding' => 'kkm_hukum_acara']]], $r7->kondisi);

        $this->put(route('aturan.update', $r7), [
            'kode' => 'R7', 'prioritas' => 8, 'aktif' => '1', 'logika' => 'semua',
            'syarat' => [['fakta' => 'persen_kehadiran', 'operator' => '<', 'nilai' => '60']],
            'hasil_fakta' => 'status', 'hasil_nilai' => 'Belum Lulus', 'keterangan' => 'Kehadiran sangat rendah.',
        ])->assertRedirect();
        $this->assertSame(8, $r7->fresh()->prioritas);
        $this->assertSame([['fakta' => 'persen_kehadiran', 'operator' => '<', 'nilai' => 60]], $r7->fresh()->kondisi['syarat']);

        $this->patch(route('aturan.toggle', $r7))->assertRedirect();
        $this->assertFalse($r7->fresh()->aktif);
    }

    public function test_validasi_aturan_menolak_status_tidak_dikenal_dan_syarat_tanpa_pembanding(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $versi = $angkatan->versiAturanAktif;

        $this->actingAs($this->admin())->from(route('aturan.create', $versi))->post(route('aturan.store', $versi), [
            'kode' => 'R2', 'prioritas' => 9, 'logika' => 'semua',
            'syarat' => [['fakta' => 'persen_kehadiran', 'operator' => '<', 'nilai' => '']],
            'hasil_fakta' => 'status', 'hasil_nilai' => 'Berhasil', 'keterangan' => 'x',
        ])->assertSessionHasErrors(['kode', 'syarat.0.nilai', 'hasil_nilai']);
        $this->assertSame(6, $versi->aturan()->count());
    }

    public function test_versi_yang_sudah_dipakai_dikunci_dan_perubahan_dibuat_sebagai_versi_baru(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $versiLama = $angkatan->versiAturanAktif;
        $peserta = $this->peserta($angkatan, 85, 78);
        $this->actingAs($admin)->post(route('evaluasi.peserta', $peserta))->assertRedirect(route('peserta.show', $peserta));
        $r5 = $versiLama->aturan()->where('kode', 'R5')->sole();

        $this->patch(route('aturan.toggle', $r5))->assertSessionHasErrors('versi');
        $this->assertTrue($r5->fresh()->aktif);

        $this->post(route('versi-aturan.store', $angkatan), ['kode_versi' => 'Versi 2', 'sumber_versi' => 'salin', 'salin_dari' => $versiLama->id, 'sumber_asumsi' => 'Revisi uji'])->assertRedirect();
        $versiBaru = $angkatan->versiAturan()->where('kode_versi', 'Versi 2')->sole();
        $this->assertSame('draf', $versiBaru->status);
        $this->assertSame($versiLama->aturan->pluck('kode')->all(), $versiBaru->aturan->pluck('kode')->all());

        $this->patch(route('versi-aturan.activate', $versiBaru))->assertRedirect();
        $this->assertSame('arsip', $versiLama->fresh()->status);
        $this->assertSame($versiBaru->id, $angkatan->fresh()->versiAturanAktif->id);
        $this->assertSame($versiLama->id, HasilEvaluasi::sole()->versi_id, 'Hasil lama tetap menunjuk versi saat evaluasi.');
    }

    public function test_evaluasi_peserta_menyimpan_hasil_snapshot_versi_dan_jejak_lalu_menampilkannya(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $peserta = $this->peserta($angkatan, 70, null);

        $this->actingAs($admin)->post(route('evaluasi.peserta', $peserta))
            ->assertRedirect(route('peserta.show', $peserta))->assertSessionHas('success', 'Evaluasi Forward Chaining disimpan: Data Belum Lengkap (jejak R2).');

        $hasil = HasilEvaluasi::with('jejak')->sole();
        $this->assertSame('Data Belum Lengkap', $hasil->status);
        $this->assertSame('Data belum lengkap. Nilai Kode Etik kosong.', $hasil->keterangan);
        $this->assertSame($angkatan->versiAturanAktif->id, $hasil->versi_id);
        $this->assertSame($admin->id, $hasil->petugas_id);
        $this->assertSame(70.0, (float) $hasil->snapshot_fakta['fakta_awal']['persen_kehadiran']);
        $this->assertNull($hasil->snapshot_fakta['fakta_awal']['nilai_kode_etik']);
        $this->assertSame(75, $hasil->snapshot_fakta['fakta_awal']['kkm_kode_etik']);
        $this->assertSame('Versi 1', $hasil->snapshot_fakta['versi_aturan']);
        $this->assertSame(['R2'], $hasil->jejak->pluck('kode_aturan')->all());
        $this->assertSame(['R2', 'R4'], $hasil->jejak[0]->aturan_terpenuhi);
        $this->assertSame(AturanEvaluasi::where('kode', 'R2')->value('id'), $hasil->jejak[0]->aturan_id);

        $this->get(route('peserta.show', $peserta))->assertOk()
            ->assertSee('Hasil evaluasi terbaru dan jejak aturan')->assertSee('Data Belum Lengkap')
            ->assertSee('Aturan terpenuhi: <strong>R2, R4</strong>', false)->assertSee('konflik; dipilih prioritas tertinggi')
            ->assertSee('Dijalankan: <strong>R2</strong>', false)->assertSee('Snapshot fakta saat evaluasi');
        $this->get(route('evaluasi.index'))->assertOk()->assertSee('Riwayat evaluasi')->assertSee($peserta->nama_lengkap)
            ->assertSee('Data belum lengkap. Nilai Kode Etik kosong.')->assertSee('Lihat jejak');
    }

    public function test_evaluasi_angkatan_menghasilkan_kesimpulan_tabel_3_5_dan_aturan_belum_tersedia_ditunda(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $kasus = ['U01' => [81, 76], 'U02' => [80, 75], 'U03' => [79, 74], 'U04' => [80, 74], 'U05' => [70, null], 'U06' => [0, 75]];
        $peserta = collect($kasus)->map(fn (array $nilai): PesertaPkpa => $this->peserta($angkatan, ...$nilai));
        $tanpaAturan = $this->angkatanBerKkm75(false);
        $pesertaU08 = $this->peserta($tanpaAturan, 80, 75);

        $this->actingAs($admin)->post(route('evaluasi.angkatan', $angkatan))->assertRedirect(route('evaluasi.index', ['angkatan_id' => $angkatan->id]));
        $this->post(route('evaluasi.angkatan', $tanpaAturan))->assertRedirect();

        $hasil = HasilEvaluasi::with('jejak')->get()->keyBy('peserta_id');
        $harapan = ['U01' => ['Lulus', 'R6'], 'U02' => ['Lulus', 'R6'], 'U03' => ['Belum Lulus', 'R4'], 'U04' => ['Belum Lulus', 'R5'], 'U05' => ['Data Belum Lengkap', 'R2'], 'U06' => ['Belum Lulus', 'R4']];
        foreach ($harapan as $kode => [$status, $aturan]) {
            $this->assertSame($status, $hasil[$peserta[$kode]->id]->status, $kode);
            $this->assertSame($aturan, $hasil[$peserta[$kode]->id]->ringkasanJejak(), $kode);
        }
        $this->assertSame('Evaluasi Ditunda', $hasil[$pesertaU08->id]->status);
        $this->assertSame('R1', $hasil[$pesertaU08->id]->ringkasanJejak());
        $this->assertNull($hasil[$pesertaU08->id]->versi_id);
        $this->assertNull($hasil[$pesertaU08->id]->jejak[0]->aturan_id);
    }

    public function test_prioritas_ganda_ditampilkan_dan_evaluasi_ditunda_r1(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $versi = $angkatan->versiAturanAktif;
        $versi->aturan()->where('kode', 'R5')->update(['prioritas' => 4]);
        $peserta = $this->peserta($angkatan, 80, 75);

        $this->actingAs($this->admin())->get(route('aturan.index', ['angkatan_id' => $angkatan->id]))
            ->assertSee('Konfigurasi bermasalah')->assertSee('Prioritas ganda 4 pada aturan R4, R5.');
        $this->post(route('evaluasi.peserta', $peserta));

        $hasil = HasilEvaluasi::sole();
        $this->assertSame('Evaluasi Ditunda', $hasil->status);
        $this->assertSame('R1', $hasil->load('jejak')->ringkasanJejak());
        $this->assertStringContainsString('Prioritas ganda 4 pada aturan R4, R5.', $hasil->keterangan);
    }

    public function test_isian_nilai_kosong_disimpan_null_dan_dibedakan_dari_nol(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $this->actingAs($this->admin())->post(route('peserta.store'), [
            'angkatan_id' => $angkatan->id, 'nomor_peserta' => 'PKPA-UJI-1', 'nama_lengkap' => 'Peserta Uji', 'jenis_kelamin' => 'L',
            'email' => 'uji@example.com', 'no_hp' => '081234567890', 'asal_kampus_s1' => 'Universitas Uji', 'ipk_s1' => 3.2,
            'persen_kehadiran' => '0', 'nilai_kode_etik' => '', 'nilai_hukum_acara' => 80, 'nilai_tugas_praktik' => 80,
            'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 80, 'status_aktual' => 'Belum Ditentukan',
        ])->assertRedirect();

        $penilaian = PenilaianPkpa::sole();
        $this->assertSame('0.00', $penilaian->persen_kehadiran);
        $this->assertNull($penilaian->nilai_kode_etik);
        $this->assertNull($penilaian->nilai_akhir_rata);
    }

    public function test_migrasi_mengganti_nama_versi_dan_keterangan_lama_tanpa_mengubah_aturan(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $versi = $angkatan->versiAturanAktif;
        $versi->update(['kode_versi' => 'S01-v1', 'sumber_asumsi' => 'Skenario simulasi S01 (Tabel 3.3). Ketentuan PKPA perlu dikonfirmasi kepada Propindo.']);
        $versi->aturan()->update(['sumber' => 'Tabel 3.3 (S01), asumsi perlu dikonfirmasi Propindo.']);
        $kondisi = $versi->aturan()->pluck('kondisi', 'kode')->all();
        $hasil = HasilEvaluasi::factory()->create(['versi_id' => $versi->id, 'snapshot_fakta' => ['versi_aturan' => 'S01-v1', 'aturan' => [['kode' => 'R4', 'sumber' => 'Tabel 3.3 (S01)']]]]);

        (require database_path('migrations/2026_12_10_000001_rapikan_nama_versi_dan_keterangan_aturan.php'))->up();

        $versi->refresh();
        $this->assertSame('Versi 1', $versi->kode_versi);
        $this->assertStringStartsWith('Ketentuan kelulusan PKPA', $versi->sumber_asumsi);
        $this->assertSame(['Ketentuan PKPA Advokat Propindo'], $versi->aturan()->distinct()->pluck('sumber')->all());
        $this->assertSame($kondisi, $versi->aturan()->pluck('kondisi', 'kode')->all());
        $snapshot = $hasil->fresh()->snapshot_fakta;
        $this->assertSame('Versi 1', $snapshot['versi_aturan']);
        $this->assertSame('Ketentuan PKPA Advokat Propindo', $snapshot['aturan'][0]['sumber']);
    }
}
