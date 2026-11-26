<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kurikulum_pkpa', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('versi', 80)->unique();
            $table->timestamp('dikunci_pada')->nullable();
            $table->timestamps();
        });
        Schema::create('materi_kurikulum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kurikulum_id')->constrained('kurikulum_pkpa')->cascadeOnDelete();
            $table->string('kelompok', 20);
            $table->string('nama_materi');
            $table->unsignedSmallInteger('jumlah_sesi');
            $table->unsignedSmallInteger('urutan');
            $table->timestamps();
            $table->unique(['kurikulum_id', 'urutan']);
        });
        Schema::table('angkatan_pkpa', function (Blueprint $table) {
            $table->foreignId('kurikulum_id')->nullable()->constrained('kurikulum_pkpa')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('angkatan_pkpa', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kurikulum_id');
        });
        Schema::dropIfExists('materi_kurikulum');
        Schema::dropIfExists('kurikulum_pkpa');
    }
};
