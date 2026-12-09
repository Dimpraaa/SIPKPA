<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mengganti penyimpanan Random Forest (model_ml, hasil_prediksi) dengan basis aturan Forward Chaining
 * sesuai Gambar 3.3 laporan: versi_aturan, aturan_evaluasi, hasil_evaluasi, dan jejak_aturan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('hasil_prediksi');
        Schema::dropIfExists('model_ml');

        // Nilai kosong dibedakan dari nilai nol (Tabel 3.4): komponen penilaian boleh belum diisi.
        Schema::table('penilaian_pkpa', function (Blueprint $table) {
            foreach (['persen_kehadiran', 'nilai_kode_etik', 'nilai_hukum_acara', 'nilai_tugas_praktik', 'nilai_keaktifan', 'nilai_simulasi_upa', 'nilai_akhir_rata'] as $column) {
                $table->decimal($column, 5, 2)->nullable()->change();
            }
        });

        Schema::create('versi_aturan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('angkatan_id')->constrained('angkatan_pkpa')->restrictOnDelete();
            $table->string('kode_versi', 40);
            $table->enum('status', ['draf', 'aktif', 'arsip'])->default('draf');
            $table->text('sumber_asumsi')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['angkatan_id', 'kode_versi']);
        });

        Schema::create('aturan_evaluasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('versi_id')->constrained('versi_aturan')->cascadeOnDelete();
            $table->string('kode', 20);
            $table->json('kondisi');
            $table->string('hasil_fakta', 40)->default('status');
            $table->string('hasil_nilai', 60);
            $table->string('keterangan', 255);
            $table->unsignedSmallInteger('prioritas');
            $table->boolean('aktif')->default(true);
            $table->string('sumber', 255)->nullable();
            $table->timestamps();
            $table->unique(['versi_id', 'kode']);
        });

        Schema::create('hasil_evaluasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('peserta_id')->constrained('peserta_pkpa')->restrictOnDelete();
            $table->foreignId('versi_id')->nullable()->constrained('versi_aturan')->restrictOnDelete();
            $table->foreignId('petugas_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 30);
            $table->text('keterangan');
            $table->json('snapshot_fakta');
            $table->dateTime('waktu_evaluasi');
            $table->timestamps();
            $table->index(['peserta_id', 'waktu_evaluasi']);
        });

        Schema::create('jejak_aturan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hasil_id')->constrained('hasil_evaluasi')->cascadeOnDelete();
            $table->foreignId('aturan_id')->nullable()->constrained('aturan_evaluasi')->restrictOnDelete();
            $table->string('kode_aturan', 20);
            $table->unsignedSmallInteger('siklus');
            $table->unsignedSmallInteger('urutan');
            $table->json('aturan_terpenuhi');
            $table->json('fakta_baru');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jejak_aturan');
        Schema::dropIfExists('hasil_evaluasi');
        Schema::dropIfExists('aturan_evaluasi');
        Schema::dropIfExists('versi_aturan');
    }
};
