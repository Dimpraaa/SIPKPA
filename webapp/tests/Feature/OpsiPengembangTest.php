<?php

namespace Tests\Feature;

use App\Models\HasilKlasifikasi;
use App\Models\ModelKlasifikasi;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OpsiPengembangTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_membuka_opsi_pengembang_dari_sidebar_dan_alamat_lama_dialihkan(): void
    {
        $model = ModelKlasifikasi::factory()->create(['aktif' => true, 'nama_model' => 'Model Desember']);
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Opsi Pengembang')->assertSee(route('pengembang.index'), false)
            ->assertDontSee('Model Klasifikasi');
        $this->get(route('pengembang.index'))->assertOk()->assertSee('Opsi Pengembang')->assertSee('Latih model baru')
            ->assertSee('Model Desember')->assertSee('aria-current="page"', false);
        $this->get(route('pengembang.show', $model))->assertOk()->assertSee('Confusion Matrix')->assertSee('Daftar model');

        $this->get('/model')->assertRedirect('/opsi-pengembang');
        $this->get('/model/'.$model->id)->assertRedirect('/opsi-pengembang/model/'.$model->id);
    }

    public function test_manajemen_tidak_melihat_opsi_pengembang_tetapi_tetap_membuka_klasifikasi_kelulusan(): void
    {
        $hasil = HasilKlasifikasi::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'manajemen']));

        $this->get(route('dashboard'))->assertOk()->assertSee('Klasifikasi Kelulusan')
            ->assertDontSee('Opsi Pengembang')->assertDontSee('Model Klasifikasi');
        $this->get(route('klasifikasi.index'))->assertOk()->assertSee($hasil->model->nama_model)->assertDontSee(route('pengembang.index'), false);
        $this->get(route('klasifikasi.show', $hasil))->assertOk()->assertSee('Rata-rata 100 pohon')
            ->assertSee($hasil->model->nama_model)->assertDontSee(route('pengembang.show', $hasil->model), false);

        $this->get(route('pengembang.index'))->assertForbidden();
        $this->get(route('pengembang.show', $hasil->model))->assertForbidden();
        $this->get('/model')->assertForbidden();
        $this->get('/model/'.$hasil->model->id)->assertForbidden();
    }

    public function test_admin_tetap_membuka_klasifikasi_kelulusan_dan_rincian_menautkan_ke_hasil_uji_model(): void
    {
        $hasil = HasilKlasifikasi::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get(route('klasifikasi.index'))->assertOk()->assertSee('Klasifikasi Kelulusan');
        $this->get(route('klasifikasi.show', $hasil))->assertOk()->assertSee(route('pengembang.show', $hasil->model), false);
    }
}
