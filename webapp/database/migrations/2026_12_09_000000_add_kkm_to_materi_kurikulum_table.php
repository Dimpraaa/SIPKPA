<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materi_kurikulum', function (Blueprint $table) {
            $table->unsignedTinyInteger('kkm')->default(70)->after('jumlah_sesi');
            $table->string('komponen_nilai', 40)->nullable()->after('kkm');
        });
        // Petakan materi lama ke komponen nilai yang sudah jelas padanannya.
        DB::table('materi_kurikulum')->where('nama_materi', 'like', '%Kode Etik%')->update(['komponen_nilai' => 'nilai_kode_etik']);
        DB::table('materi_kurikulum')->whereNull('komponen_nilai')
            ->where(fn ($query) => $query->where('kelompok', 'litigasi')->orWhere('nama_materi', 'like', 'Hukum Acara%'))
            ->update(['komponen_nilai' => 'nilai_hukum_acara']);
    }

    public function down(): void
    {
        Schema::table('materi_kurikulum', function (Blueprint $table) {
            $table->dropColumn(['kkm', 'komponen_nilai']);
        });
    }
};
