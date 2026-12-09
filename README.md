# SIPKPA Propindo

**Sistem Informasi Penilaian dan Evaluasi Kelulusan Peserta Pendidikan Khusus Profesi Advokat (PKPA)** adalah aplikasi internal Advokat Propindo untuk mengelola angkatan, kurikulum, peserta, dan penilaian, mengevaluasi kelulusan dengan algoritma **Forward Chaining** berbasis aturan per angkatan, serta menyusun laporan akademik.

## Fitur

- Pengelolaan angkatan, kurikulum (materi dan KKM per materi), dan data peserta PKPA.
- Pencatatan dan impor penilaian peserta dari CSV atau Excel. Isian kosong dibedakan dari nilai nol.
- Basis aturan IF-THEN per angkatan dengan versi, prioritas, sumber, dan status aktif yang dikelola staf tanpa mengubah kode (menu **Aturan Evaluasi**).
- Mesin inferensi Forward Chaining (PHP) berbasis aturan: cocokkan fakta dengan aturan, pilih aturan terpenuhi berprioritas tertinggi, jalankan, tambahkan fakta baru, sampai kesimpulan (Lulus, Belum Lulus, Data Belum Lengkap, Evaluasi Ditunda, atau Masukan Ditolak).
- Hasil evaluasi menyimpan snapshot fakta, versi aturan, dan jejak aturan yang dijalankan (menu **Evaluasi Kelulusan**, detail peserta, Peringatan Dini, Rekapitulasi, dan KHS).
- Laporan rekapitulasi, ekspor PDF/Excel, serta Kartu Hasil Studi (KHS) PDF.
- Hak akses admin akademik (mengelola) dan manajemen (membaca).

## Evaluasi Forward Chaining

| Komponen | Isi |
|---|---|
| Basis fakta | Kehadiran dan nilai setiap komponen dari penilaian peserta, KKM komponen dari kurikulum angkatan, serta hasil pemeriksaan sistem (aturan bermasalah, masukan tidak valid). |
| Basis aturan | Tabel `versi_aturan` dan `aturan_evaluasi` di MySQL. Satu versi aktif per angkatan; versi yang sudah dipakai evaluasi dikunci sehingga perubahan dibuat sebagai versi baru. |
| Mesin inferensi | `webapp/app/Services/ForwardChainingEngine.php` (tanpa akses database) dan `EvaluasiKelulusanService.php` (memuat fakta/aturan dan menyimpan hasil). |
| Hasil | Tabel `hasil_evaluasi` (status, alasan, snapshot fakta, versi, petugas, waktu) dan `jejak_aturan` (siklus, urutan, aturan terpenuhi, aturan dijalankan, fakta baru). |

Seeder memastikan setiap angkatan memakai aturan berlapis **Versi 2** (versi aktif); aturan Versi 1 (kehadiran dan kode etik saja, R1–R6) tetap tersimpan sebagai arsip. Prioritas 1 adalah yang tertinggi dan satu aturan dijalankan per siklus:

| Kode | Prioritas | Kondisi (IF) | Hasil (THEN) |
|---|---|---|---|
| R1 | 1 | Aturan angkatan belum lengkap atau bermasalah | Status = Evaluasi Ditunda |
| R2 | 2 | Nilai bukan angka atau di luar rentang 0–100 | Status = Masukan Ditolak |
| R3 | 3 | Kehadiran atau salah satu nilai komponen belum diisi | Status = Data Belum Lengkap |
| R4 / R5 | 4 / 5 | Kehadiran ≥ 80 / < 80 | Kehadiran mencapai / di bawah batas minimal |
| R6 / R7 | 6 / 7 | Nilai Kode Etik ≥ / < KKM Kode Etik | Kode Etik mencapai / di bawah KKM |
| R8 / R9 | 8 / 9 | Nilai Hukum Acara ≥ / < KKM Hukum Acara | Hukum Acara mencapai / di bawah KKM |
| R10 / R11 | 10 / 11 | Nilai Tugas Praktik ≥ / < KKM Tugas Praktik | Tugas Praktik mencapai / di bawah KKM |
| R12 / R13 | 12 / 13 | Nilai Keaktifan ≥ / < KKM Keaktifan | Keaktifan mencapai / di bawah KKM |
| R14 / R15 | 14 / 15 | Nilai Simulasi UPA ≥ / < KKM Simulasi UPA | Simulasi UPA mencapai / di bawah KKM |
| R16 | 16 | Kehadiran dan kelima komponen mencapai batas | Status = Lulus |
| R17 | 17 | Kehadiran atau salah satu komponen di bawah batas | Status = Belum Lulus (alasan menyebut komponennya) |

R4–R15 menambah fakta antara `<komponen>_memenuhi`, sehingga kesimpulan R16/R17 baru terpenuhi pada siklus ketujuh. KKM komponen yang belum dipetakan pada kurikulum angkatan memakai default 70 dan ditandai "(default)" pada snapshot fakta.

Status aktual pada penilaian tetap menjadi keputusan resmi staf. Hasil Forward Chaining adalah bahan pemeriksaan; Rekapitulasi dan Dasbor menampilkan kesesuaian keduanya serta cakupan aturan.

## Teknologi

- **Aplikasi web:** Laravel 11, PHP 8.5, Blade, Tailwind CSS 4, dan Vite.
- **Database:** MySQL.

## Prasyarat

- PHP **8.5** dengan ekstensi yang diperlukan Laravel dan PhpSpreadsheet.
- Composer.
- Node.js dan npm.
- MySQL.

## Menjalankan di Windows

### 1. Siapkan database dan Laravel

Buat database MySQL bernama `db_sipkpa_propindo`, lalu jalankan:

```powershell
cd webapp
composer install
Copy-Item .env.example .env
```

Atur `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` pada `webapp/.env` sesuai konfigurasi MySQL Anda. Waktu aplikasi memakai WIB (`APP_TIMEZONE=Asia/Jakarta`); migrasi `2026_12_10_000002` menggeser waktu yang tersimpan dalam UTC sebelum perubahan ini.

Kemudian buat kunci aplikasi, jalankan migrasi dan seeder, serta siapkan frontend:

```powershell
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

Instalasi bersih (`php artisan migrate:fresh --seed`) membuat 2 akun, 3 angkatan, 250 peserta beserta penilaian, kurikulum PROPINDO-V1 (KKM Kode Etik 75, Hukum Acara dan komponen lain 70) yang dipasang ke setiap angkatan, serta aturan Versi 2 (R1–R17) sebagai versi aktif. Belum ada hasil evaluasi; jalankan dari menu **Evaluasi Kelulusan** → **Evaluasi seluruh peserta**.

Pada database yang sudah ada, `php artisan migrate` menghapus tabel model lama dan membuat tabel aturan, lalu `php artisan db:seed --class=AturanEvaluasiSeeder` membuat aturan default bagi angkatan yang belum mempunyai versi aturan.

Seeder menyediakan akun berikut untuk pengembangan lokal:

| Peran | Email | Kata sandi |
|---|---|---|
| Admin akademik | `admin@propindo.id` | `password123` |
| Manajemen | `manajemen@propindo.id` | `password123` |

Kredensial ini hanya untuk lingkungan pengembangan lokal. Ganti atau hapus sebelum menggunakan lingkungan bersama maupun produksi.

### 2. Jalankan aplikasi

Dari root repository:

```powershell
.\start-dev.bat
```

Atau jalankan langsung:

```powershell
cd webapp
php artisan serve --host=127.0.0.1 --port=8000
```

Aplikasi tersedia pada <http://127.0.0.1:8000>. Port dapat diatur dengan `SIPKPA_LARAVEL_PORT`.

## Menjalankan pengujian

Pengujian aplikasi Laravel (termasuk unit test mesin inferensi Versi 1 dan aturan berlapis Versi 2):

```powershell
cd webapp
php artisan test
```

Pengujian frontend dan pagination:

```powershell
cd webapp
node --test tests/*.test.js
```

Untuk membangun aset frontend setelah perubahan:

```powershell
cd webapp
npm run build
```

## Catatan konfigurasi

- Jangan commit `webapp/.env`, kredensial database, atau rahasia aplikasi.
- Pastikan MySQL berjalan sebelum migrasi dan sebelum menggunakan aplikasi.
- Aturan default merupakan asumsi simulasi; ketentuan PKPA perlu dikonfirmasi kepada Propindo sebelum dipakai.
