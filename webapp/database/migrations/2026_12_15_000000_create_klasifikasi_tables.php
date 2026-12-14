<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penyimpanan klasifikasi Random Forest. Hanya menambah tabel: tabel Forward Chaining
 * (versi_aturan, aturan_evaluasi, hasil_evaluasi, jejak_aturan) tetap tersimpan sebagai arsip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_klasifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->string('nama_model');
            $table->json('parameter');
            $table->unsignedInteger('jumlah_data_latih');
            $table->unsignedInteger('jumlah_data_uji');
            $table->decimal('akurasi', 5, 2);
            $table->json('matriks');
            $table->json('metrik_kelas');
            $table->json('pembanding');
            $table->json('pengaruh_atribut');
            $table->string('lokasi_berkas')->unique();
            $table->boolean('aktif')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('data_model', function (Blueprint $table) {
            $table->id();
            $table->foreignId('model_id')->constrained('model_klasifikasi')->cascadeOnDelete();
            $table->foreignId('peserta_id')->constrained('peserta_pkpa')->restrictOnDelete();
            $table->enum('bagian', ['latih', 'uji']);
            $table->json('nilai');
            $table->enum('label', ['Lulus', 'Tidak Lulus']);
            $table->enum('hasil_uji', ['Lulus', 'Tidak Lulus'])->nullable();
            $table->decimal('peluang_lulus', 8, 6)->nullable();
            $table->timestamps();
            $table->unique(['model_id', 'peserta_id']);
        });

        Schema::create('hasil_klasifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('peserta_id')->constrained('peserta_pkpa')->restrictOnDelete();
            $table->foreignId('model_id')->constrained('model_klasifikasi')->restrictOnDelete();
            $table->foreignId('petugas_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['Lulus', 'Tidak Lulus']);
            $table->decimal('peluang_lulus', 8, 6);
            foreach (['persen_kehadiran', 'nilai_kode_etik', 'nilai_hukum_acara', 'nilai_tugas_praktik', 'nilai_keaktifan', 'nilai_simulasi_upa'] as $kolom) {
                $table->decimal($kolom, 5, 2);
            }
            $table->json('rincian_pohon');
            $table->dateTime('waktu_klasifikasi');
            $table->timestamps();
            $table->index(['peserta_id', 'waktu_klasifikasi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_klasifikasi');
        Schema::dropIfExists('data_model');
        Schema::dropIfExists('model_klasifikasi');
    }
};
