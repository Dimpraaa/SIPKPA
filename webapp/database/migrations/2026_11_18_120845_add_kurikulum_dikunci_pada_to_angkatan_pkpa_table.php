<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('angkatan_pkpa', function (Blueprint $table) {
            $table->timestamp('kurikulum_dikunci_pada')->nullable();
        });
        DB::table('angkatan_pkpa')->where('status_angkatan', 'selesai')->whereNotNull('kurikulum_id')
            ->update(['kurikulum_dikunci_pada' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('angkatan_pkpa', function (Blueprint $table) {
            $table->dropColumn('kurikulum_dikunci_pada');
        });
    }
};
