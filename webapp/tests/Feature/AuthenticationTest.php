<?php

namespace Tests\Feature;

use App\Models\AngkatanPkpa;
use App\Models\ModelKlasifikasi;
use App\Models\PesertaPkpa;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_are_redirected_and_login_logout_regenerate_authentication_state(): void
    {
        $user = User::factory()->create();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Masuk ke akun');

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('login'))->assertRedirect(route('dashboard'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_invalid_credentials_are_rate_limited_without_authenticating(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'salah'])
                ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password123'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 60 detik.']);
        $this->assertGuest();
    }

    public function test_management_can_read_but_cannot_execute_any_admin_operation(): void
    {
        $user = User::factory()->create(['role' => 'manajemen']);
        $angkatan = AngkatanPkpa::factory()->create();
        $peserta = PesertaPkpa::factory()->for($angkatan, 'angkatan')->create();
        $model = ModelKlasifikasi::factory()->create();
        $this->actingAs($user);

        foreach (['dashboard', 'angkatan.index', 'peserta.index', 'klasifikasi.index'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Opsi Pengembang')->assertDontSee('Opsi pengembang')->assertDontSee('/opsi-pengembang')->assertDontSee('Latih model baru')->assertDontSee('Tambah peserta')->assertDontSee('Klasifikasi semua peserta');
        }
        $this->get(route('peserta.show', $peserta))->assertOk()->assertDontSee('Jalankan klasifikasi</button>', false);
        foreach (['angkatan.create', 'peserta.create', 'penilaian.import', 'penilaian.template', 'pengembang.index', 'model.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('pengembang.show', $model))->assertForbidden();
        $this->get(route('model.show', ['model' => $model->id]))->assertForbidden();
        foreach ([
            ['POST', route('angkatan.store')], ['PUT', route('angkatan.update', $angkatan)], ['DELETE', route('angkatan.destroy', $angkatan)],
            ['POST', route('peserta.store')], ['PUT', route('peserta.update', $peserta)], ['DELETE', route('peserta.destroy', $peserta)],
            ['POST', route('penilaian.import.store')], ['POST', route('pengembang.store')], ['PATCH', route('pengembang.activate', $model)],
            ['POST', route('klasifikasi.peserta', $peserta)], ['POST', route('klasifikasi.angkatan', $angkatan)],
        ] as [$method, $uri]) {
            $this->call($method, $uri)->assertForbidden();
        }
        $this->assertDatabaseCount('angkatan_pkpa', 1);
        $this->assertDatabaseCount('peserta_pkpa', 1);
        $this->assertDatabaseCount('hasil_klasifikasi', 0);
        $this->assertDatabaseCount('model_klasifikasi', 1);
        $this->assertFalse($model->fresh()->aktif);
    }
}
