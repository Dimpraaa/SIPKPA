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
use App\Services\ForwardChainingEngine;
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

    /** Peserta dengan nilai komponen lain 80 kecuali diubah. */
    private function peserta(AngkatanPkpa $angkatan, ?float $kehadiran, ?float $kodeEtik, array $lain = []): PesertaPkpa
    {
        $peserta = PesertaPkpa::factory()->create(['angkatan_id' => $angkatan->id]);
        PenilaianPkpa::factory()->for($peserta, 'peserta')->create([
            'persen_kehadiran' => $kehadiran, 'nilai_kode_etik' => $kodeEtik, 'nilai_hukum_acara' => 80,
            'nilai_tugas_praktik' => 80, 'nilai_keaktifan' => 80, 'nilai_simulasi_upa' => 80, ...$lain,
        ]);

        return $peserta;
    }

    public function test_seeder_menyimpan_versi_1_sebagai_arsip_dan_mengaktifkan_aturan_berlapis_versi_2(): void
    {
        $baru = AngkatanPkpa::factory()->create();
        $lama = AngkatanPkpa::factory()->create();
        app(EvaluasiKelulusanService::class)->buatVersi($lama, ForwardChainingEngine::aturanVersi1(), EvaluasiKelulusanService::KETERANGAN_VERSI_1);

        $this->seed(AturanEvaluasiSeeder::class);
        $this->seed(AturanEvaluasiSeeder::class);

        foreach ([$baru, $lama] as $angkatan) {
            $versi = $angkatan->versiAturan()->reorder('id')->get();
            $this->assertSame(['Versi 1', 'Versi 2'], $versi->pluck('kode_versi')->all());
            $this->assertSame(['arsip', 'aktif'], $versi->pluck('status')->all());
            $this->assertSame(['R1', 'R3', 'R2', 'R4', 'R5', 'R6'], $versi[0]->aturan->pluck('kode')->all());
            $this->assertSame(array_map(fn (int $i): string => 'R'.$i, range(1, 17)), $versi[1]->aturan->pluck('kode')->all());
            $this->assertSame(range(1, 17), $versi[1]->aturan->pluck('prioritas')->all());
            $this->assertTrue($versi[1]->aturan->every->aktif);
        }
    }

    public function test_staf_melihat_aturan_angkatan_dan_manajemen_hanya_membaca(): void
    {
        $angkatan = $this->angkatanBerKkm75();

        $this->actingAs($this->admin())->get(route('aturan.index', ['angkatan_id' => $angkatan->id]))
            ->assertOk()->assertSee('Basis aturan IF-THEN')->assertSee('Versi 1')
            ->assertSeeInOrder(['Salah satu kondisi berikut terjadi:', '<li>Kehadiran (%) belum diisi</li>', '<li>Nilai Kode Etik belum diisi</li>', '<li>Nilai Hukum Acara belum diisi</li>'], false)
            ->assertSee('Nilai Hukum Acara &lt; KKM Hukum Acara', false)->assertSee('Hukum Acara di bawah KKM')
            ->assertSeeInOrder(['Semua syarat berikut terpenuhi:', '<li>Kehadiran mencapai batas minimal</li>', '<li>Kode Etik mencapai KKM</li>', '<li>Simulasi UPA mencapai KKM</li>'], false)
            ->assertSeeInOrder(['Salah satu kondisi berikut terjadi:', '<li>Kehadiran di bawah batas minimal</li>', '<li>Simulasi UPA di bawah KKM</li>'], false)
            ->assertDontSee(' DAN ')->assertDontSee(' ATAU ')
            ->assertSee('Aturan angkatan belum lengkap atau bermasalah')->assertDontSee('bermasalah benar')
            ->assertSee('KKM default 70 dipakai untuk Hukum Acara, Tugas Praktik, Keaktifan, Simulasi UPA')
            ->assertSee('Ketentuan PKPA Advokat Propindo')->assertSee('Ketentuan kelulusan PKPA: kehadiran minimal 80%')
            ->assertDontSee('S01')->assertDontSee('Tabel 3.3')->assertDontSee('dikonfirmasi')->assertDontSee('simulasi penelitian')
            ->assertSee('Tambah aturan')->assertSee('Nonaktifkan')
            ->assertSee('Aturan default (R1–R17)')->assertDontSee('R1–R6');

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
            'kode' => 'R18', 'prioritas' => 18, 'aktif' => '1', 'logika' => 'semua',
            'syarat' => [
                ['fakta' => 'nilai_hukum_acara', 'operator' => '<', 'nilai' => '', 'fakta_pembanding' => 'kkm_hukum_acara'],
                ['fakta' => '', 'operator' => '<', 'nilai' => ''],
            ],
            'hasil_fakta' => 'status', 'hasil_nilai' => 'Belum Lulus', 'keterangan' => 'Nilai hukum acara di bawah KKM.', 'sumber' => 'Uji staf',
        ])->assertRedirect(route('aturan.index', ['angkatan_id' => $angkatan->id, 'versi_id' => $versi->id]));

        $r7 = $versi->aturan()->where('kode', 'R18')->sole();
        $this->assertSame(['logika' => 'semua', 'syarat' => [['fakta' => 'nilai_hukum_acara', 'operator' => '<', 'fakta_pembanding' => 'kkm_hukum_acara']]], $r7->kondisi);

        $this->put(route('aturan.update', $r7), [
            'kode' => 'R18', 'prioritas' => 19, 'aktif' => '1', 'logika' => 'semua',
            'syarat' => [['fakta' => 'persen_kehadiran', 'operator' => '<', 'nilai' => '60']],
            'hasil_fakta' => 'status', 'hasil_nilai' => 'Belum Lulus', 'keterangan' => 'Kehadiran sangat rendah.',
        ])->assertRedirect();
        $this->assertSame(19, $r7->fresh()->prioritas);
        $this->assertSame([['fakta' => 'persen_kehadiran', 'operator' => '<', 'nilai' => 60]], $r7->fresh()->kondisi['syarat']);

        $this->patch(route('aturan.toggle', $r7))->assertRedirect();
        $this->assertFalse($r7->fresh()->aktif);

        $this->get(route('aturan.edit', $versi->aturan()->where('kode', 'R16')->sole()))->assertOk()
            ->assertSee('Pratinjau kondisi')->assertSeeInOrder(['Semua syarat berikut terpenuhi:', '<li>Kehadiran mencapai batas minimal</li>', '<li>Simulasi UPA mencapai KKM</li>'], false);
        $this->get(route('aturan.edit', $r7))->assertOk()->assertSee('Kehadiran (%) &lt; 60', false)->assertDontSee('Semua syarat berikut terpenuhi:');
        $this->from(route('aturan.edit', $r7))->put(route('aturan.update', $r7), [
            'kode' => 'R18', 'prioritas' => 19, 'logika' => 'salah_satu', 'hasil_fakta' => 'status', 'hasil_nilai' => 'Berhasil', 'keterangan' => 'x',
            'syarat' => [['fakta' => 'persen_kehadiran', 'operator' => 'kosong', 'nilai' => '', 'fakta_pembanding' => ''], ['fakta' => 'nilai_kode_etik', 'operator' => '<', 'nilai' => '', 'fakta_pembanding' => 'kkm_kode_etik']],
        ]);
        $this->get(route('aturan.edit', $r7))->assertOk()
            ->assertSeeInOrder(['Salah satu kondisi berikut terjadi:', '<li>Kehadiran (%) belum diisi</li>', '<li>Nilai Kode Etik &lt; KKM Kode Etik</li>'], false);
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
        $this->assertSame(17, $versi->aturan()->count());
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

    public function test_versi_salinan_tanpa_keterangan_mencatat_asal_salinan_dan_default_memakai_r1_sampai_r17(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $versiLama = $angkatan->versiAturanAktif;
        $this->actingAs($this->admin());

        $this->post(route('versi-aturan.store', $angkatan), ['kode_versi' => 'Versi Salin', 'sumber_versi' => 'salin', 'salin_dari' => $versiLama->id])
            ->assertRedirect();
        $this->assertSame('Salinan aturan '.$versiLama->kode_versi.'.', $angkatan->versiAturan()->where('kode_versi', 'Versi Salin')->sole()->sumber_asumsi);

        $this->post(route('versi-aturan.store', $angkatan), ['kode_versi' => 'Versi Default', 'sumber_versi' => 'default'])->assertRedirect();
        $default = $angkatan->versiAturan()->where('kode_versi', 'Versi Default')->sole();
        $this->assertSame(array_map(fn (int $i): string => 'R'.$i, range(1, 17)), $default->aturan->pluck('kode')->all());
        $this->assertSame(EvaluasiKelulusanService::KETERANGAN_VERSI_DEFAULT, $default->sumber_asumsi);
    }

    public function test_aktivasi_versi_mengarahkan_staf_menjalankan_evaluasi_ulang(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $this->actingAs($this->admin())->post(route('versi-aturan.store', $angkatan), ['kode_versi' => 'Versi Baru', 'sumber_versi' => 'default']);
        $versi = $angkatan->versiAturan()->where('kode_versi', 'Versi Baru')->sole();

        $this->patch(route('versi-aturan.activate', $versi))
            ->assertSessionHas('success', 'Versi Baru kini dipakai untuk evaluasi angkatan ini. Jalankan evaluasi ulang di menu Evaluasi Kelulusan.');
    }

    public function test_evaluasi_peserta_menyimpan_hasil_snapshot_versi_dan_jejak_lalu_menampilkannya(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $peserta = $this->peserta($angkatan, 70, null);

        $this->actingAs($admin)->post(route('evaluasi.peserta', $peserta))
            ->assertRedirect(route('peserta.show', $peserta))->assertSessionHas('success', 'Evaluasi Forward Chaining disimpan: Data Belum Lengkap (jejak R3).');

        $hasil = HasilEvaluasi::with('jejak')->sole();
        $this->assertSame('Data Belum Lengkap', $hasil->status);
        $this->assertSame('Data belum lengkap: Nilai Kode Etik belum diisi.', $hasil->keterangan);
        $this->assertSame($angkatan->versiAturanAktif->id, $hasil->versi_id);
        $this->assertSame($admin->id, $hasil->petugas_id);
        $this->assertSame(70.0, (float) $hasil->snapshot_fakta['fakta_awal']['persen_kehadiran']);
        $this->assertNull($hasil->snapshot_fakta['fakta_awal']['nilai_kode_etik']);
        $this->assertSame(75, $hasil->snapshot_fakta['fakta_awal']['kkm_kode_etik']);
        $this->assertSame(70, $hasil->snapshot_fakta['fakta_awal']['kkm_hukum_acara'], 'KKM yang belum dipetakan memakai default 70.');
        $this->assertSame(['kkm_hukum_acara', 'kkm_tugas_praktik', 'kkm_keaktifan', 'kkm_simulasi_upa'], $hasil->snapshot_fakta['kkm_default']);
        $this->assertSame('Versi 1', $hasil->snapshot_fakta['versi_aturan']);
        $this->assertSame(['R3'], $hasil->jejak->pluck('kode_aturan')->all());
        $this->assertSame(['R3', 'R5', 'R8', 'R10', 'R12', 'R14'], $hasil->jejak[0]->aturan_terpenuhi);
        $this->assertSame(AturanEvaluasi::where('kode', 'R3')->value('id'), $hasil->jejak[0]->aturan_id);

        $this->get(route('peserta.show', $peserta))->assertOk()
            ->assertSee('Hasil evaluasi terbaru dan jejak aturan')->assertSee('Data Belum Lengkap')
            ->assertSee('Aturan terpenuhi: R3, R5, R8, R10, R12, R14')->assertSee('konflik; dipilih prioritas tertinggi')
            ->assertSee('Dijalankan <strong>R3</strong>', false)->assertSee('Snapshot fakta saat evaluasi')
            ->assertSee('70,00 <span class="jejak-default">(default)</span>', false);
        $this->get(route('evaluasi.index'))->assertOk()->assertSee('Riwayat evaluasi')->assertSee($peserta->nama_lengkap)
            ->assertSee('Data belum lengkap: Nilai Kode Etik belum diisi.')->assertSee('Lihat jejak');
    }

    public function test_profil_peserta_menampilkan_rantai_inferensi_beberapa_siklus(): void
    {
        $angkatan = $this->angkatanBerKkm75();
        $peserta = $this->peserta($angkatan, 90, 80, ['nilai_hukum_acara' => 65, 'nilai_keaktifan' => 69.5]);

        $this->actingAs($this->admin())->post(route('evaluasi.peserta', $peserta))->assertRedirect();

        $hasil = HasilEvaluasi::with('jejak')->sole();
        $this->assertSame('R4 → R6 → R9 → R10 → R13 → R14 → R17', $hasil->ringkasanJejak());
        $this->assertSame(range(1, 7), $hasil->jejak->pluck('siklus')->all());
        $this->assertSame('Belum memenuhi syarat kelulusan: Hukum Acara 65 di bawah KKM 70; Keaktifan 69,5 di bawah KKM 70.', $hasil->keterangan);
        $this->get(route('peserta.show', $peserta))->assertOk()
            ->assertSeeInOrder(['Siklus 1', 'Kehadiran mencapai batas minimal', 'Siklus 3', 'Hukum Acara di bawah KKM', 'Nilai 65; KKM 70', 'Siklus 7', 'Belum Lulus'])
            ->assertSee('Belum memenuhi syarat kelulusan: Hukum Acara 65 di bawah KKM 70; Keaktifan 69,5 di bawah KKM 70.')
            ->assertSeeInOrder(['Dijalankan <strong>R17</strong>', 'Salah satu kondisi berikut terjadi:', '<li>Kehadiran di bawah batas minimal</li>', '<li>Simulasi UPA di bawah KKM</li>'], false)
            ->assertDontSee(' ATAU ');
        $this->get(route('evaluasi.index'))->assertOk()->assertSee('Salah satu kondisi berikut terjadi:');
    }

    public function test_evaluasi_angkatan_menghasilkan_kesimpulan_berlapis_dan_aturan_belum_tersedia_ditunda(): void
    {
        $admin = $this->admin();
        $angkatan = $this->angkatanBerKkm75();
        $kasus = [
            'U01' => [81, 76], 'U02' => [80, 75], 'U03' => [79, 74], 'U04' => [80, 74], 'U05' => [70, null], 'U06' => [0, 75],
            'M01' => [90, 90, ['nilai_simulasi_upa' => 70]], 'M02' => [90, 90, ['nilai_tugas_praktik' => 50, 'nilai_simulasi_upa' => 60]],
        ];
        $peserta = collect($kasus)->map(fn (array $nilai): PesertaPkpa => $this->peserta($angkatan, ...$nilai));
        $tanpaAturan = $this->angkatanBerKkm75(false);
        $pesertaU08 = $this->peserta($tanpaAturan, 80, 75);

        $this->actingAs($admin)->post(route('evaluasi.angkatan', $angkatan))->assertRedirect(route('evaluasi.index', ['angkatan_id' => $angkatan->id]));
        $this->post(route('evaluasi.angkatan', $tanpaAturan))->assertRedirect();

        $hasil = HasilEvaluasi::with('jejak')->get()->keyBy('peserta_id');
        $harapan = [
            'U01' => ['Lulus', 'R4 → R6 → R8 → R10 → R12 → R14 → R16'], 'U02' => ['Lulus', 'R4 → R6 → R8 → R10 → R12 → R14 → R16'],
            'U03' => ['Belum Lulus', 'R5 → R7 → R8 → R10 → R12 → R14 → R17'], 'U04' => ['Belum Lulus', 'R4 → R7 → R8 → R10 → R12 → R14 → R17'],
            'U05' => ['Data Belum Lengkap', 'R3'], 'U06' => ['Belum Lulus', 'R5 → R6 → R8 → R10 → R12 → R14 → R17'],
            'M01' => ['Lulus', 'R4 → R6 → R8 → R10 → R12 → R14 → R16'], 'M02' => ['Belum Lulus', 'R4 → R6 → R8 → R11 → R12 → R15 → R17'],
        ];
        foreach ($harapan as $kode => [$status, $aturan]) {
            $this->assertSame($status, $hasil[$peserta[$kode]->id]->status, $kode);
            $this->assertSame($aturan, $hasil[$peserta[$kode]->id]->ringkasanJejak(), $kode);
        }
        $this->assertSame('Belum memenuhi syarat kelulusan: Tugas Praktik 50 di bawah KKM 70; Simulasi UPA 60 di bawah KKM 70.', $hasil[$peserta['M02']->id]->keterangan);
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
