<?php

namespace Database\Seeders;

use App\Models\KurikulumPkpa;
use App\Models\MateriKurikulum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KurikulumSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $kurikulum = KurikulumPkpa::firstOrCreate(
                ['versi' => 'PROPINDO-V1'],
                ['nama' => 'Kurikulum PKPA Propindo'],
            );
            if (! $kurikulum->wasRecentlyCreated) {
                return;
            }
            $materi = [
                ['dasar', 'Fungsi, Peran Advokat & Organisasi, Sejarah Lahirnya Propindo', 1],
                ['dasar', 'Sistem Peradilan Indonesia', 1],
                ['dasar', 'Kode Etik Advokat', 2],
                ['litigasi', 'Hukum Acara Pidana', 2],
                ['litigasi', 'Hukum Acara Perdata', 2],
                ['litigasi', 'Hukum Acara Peradilan Tata Usaha Negara', 2],
                ['litigasi', 'Hukum Acara Mahkamah Konstitusi', 2],
                ['litigasi', 'Hukum Acara Kepailitan & PKPU', 1],
                ['litigasi', 'Hukum Acara Monopoli dan Persaingan Usaha', 1],
                ['litigasi', 'Hukum Acara Peradilan Hubungan Perindustrial', 1],
                ['litigasi', 'Hukum Acara Hak Atas Kekayaan Intelektual', 1],
                ['litigasi', 'Hukum Acara Arbitrase dan Alternatif Penyelesaian Sengketa', 1],
                ['litigasi', 'Hukum Acara Peradilan Agama', 1],
                ['nonlitigasi', 'Perancangan dan Analisis Kontrak', 2],
                ['nonlitigasi', 'Legal Opinion dan Legal Due Diligence', 2],
                ['pendukung', 'E-Court dan E-Litigation', 1],
                ['pendukung', 'Legal Research', 1],
            ];
            foreach ($materi as $index => [$kelompok, $nama, $sesi]) {
                $kurikulum->materi()->create([
                    'kelompok' => $kelompok, 'nama_materi' => $nama,
                    'jumlah_sesi' => $sesi,
                    // Skenario S01 (Tabel 3.3) memakai KKM kode etik 75; materi lain memakai KKM default.
                    'kkm' => $nama === 'Kode Etik Advokat' ? 75 : MateriKurikulum::KKM_DEFAULT, 'urutan' => $index + 1,
                    'komponen_nilai' => match (true) {
                        $nama === 'Kode Etik Advokat' => 'nilai_kode_etik',
                        $kelompok === 'litigasi' => 'nilai_hukum_acara',
                        default => null,
                    },
                ]);
            }
        });
    }
}
