<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sebelum commit "Gunakan zona waktu WIB" (10/12/2026 00.45.34 WIB = 09/12/2026 17.45.34 UTC) aplikasi
 * memakai UTC, sehingga waktu yang tersimpan sebelum saat itu tampil 7 jam lebih awal. Migrasi ini
 * menggeser waktu tersebut +7 jam. Waktu yang ditulis setelah perubahan sudah WIB dan selalu lebih besar
 * dari batas UTC, jadi tidak ikut tergeser. Pada instalasi bersih tabel masih kosong, sehingga tidak ada efek.
 * down() mengembalikan pergeseran untuk waktu sebelum batas yang sama dalam WIB.
 */
return new class extends Migration
{
    private const BATAS_UTC = '2026-12-09 17:45:34';

    private const BATAS_WIB = '2026-12-10 00:45:34';

    /** @var array<string, list<string>> */
    private const KOLOM = [
        'users' => ['email_verified_at', 'created_at', 'updated_at'],
        'kurikulum_pkpa' => ['dikunci_pada', 'created_at', 'updated_at'],
        'materi_kurikulum' => ['created_at', 'updated_at'],
        'angkatan_pkpa' => ['kurikulum_dikunci_pada', 'created_at', 'updated_at'],
        'peserta_pkpa' => ['created_at', 'updated_at'],
        'penilaian_pkpa' => ['created_at', 'updated_at'],
        'versi_aturan' => ['created_at', 'updated_at'],
        'aturan_evaluasi' => ['created_at', 'updated_at'],
        'hasil_evaluasi' => ['waktu_evaluasi', 'created_at', 'updated_at'],
        'jejak_aturan' => ['created_at', 'updated_at'],
    ];

    public function up(): void
    {
        $this->geser(self::BATAS_UTC, 7);
    }

    public function down(): void
    {
        $this->geser(self::BATAS_WIB, -7);
    }

    private function geser(string $batas, int $jam): void
    {
        $ekspresi = fn (string $kolom): string => DB::getDriverName() === 'sqlite'
            ? "datetime(\"{$kolom}\", '{$jam} hours')"
            : "DATE_ADD(`{$kolom}`, INTERVAL {$jam} HOUR)";
        DB::transaction(function () use ($batas, $ekspresi): void {
            foreach (self::KOLOM as $tabel => $kolom) {
                foreach ($kolom as $nama) {
                    DB::table($tabel)->where($nama, '<', $batas)
                        ->update([$nama => DB::raw($ekspresi($nama))]);
                }
            }
        });
    }
};
