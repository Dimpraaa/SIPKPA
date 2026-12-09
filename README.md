# SIPKPA Propindo

**Sistem Informasi Penilaian dan Evaluasi Kelulusan Peserta Pendidikan Khusus Profesi Advokat (PKPA)** adalah aplikasi internal Advokat Propindo untuk mengelola angkatan, kurikulum, peserta, dan penilaian, mengevaluasi kelulusan dengan algoritma **Forward Chaining** berbasis aturan per angkatan, serta menyusun laporan akademik.

## Fitur

- Pengelolaan angkatan, kurikulum (materi dan KKM per materi), dan data peserta PKPA.
- Pencatatan dan impor penilaian peserta dari CSV atau Excel. Isian kosong dibedakan dari nilai nol.
- Basis aturan IF-THEN per angkatan dengan versi, prioritas, sumber, dan status aktif yang dikelola staf tanpa mengubah kode (menu **Aturan Evaluasi**).
- Mesin inferensi Forward Chaining (PHP) tanpa data latih: cocokkan fakta dengan aturan, pilih aturan terpenuhi berprioritas tertinggi, jalankan, tambahkan fakta baru, sampai kesimpulan (Lulus, Belum Lulus, Data Belum Lengkap, Evaluasi Ditunda, atau Masukan Ditolak).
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

Seeder membuat aturan default (versi "Versi 1", rancangan Tabel 3.3 laporan) untuk setiap angkatan dengan urutan prioritas R1, R3, R2, R4, R5, R6:

| Kode | Kondisi | Hasil |
|---|---|---|
| R1 | Aturan angkatan belum tersedia, tidak aktif, atau mempunyai prioritas ganda. | Evaluasi Ditunda |
| R2 | Kehadiran atau nilai kode etik kosong. | Data Belum Lengkap |
| R3 | Masukan bukan angka atau di luar rentang 0–100. | Masukan Ditolak |
| R4 | Kehadiran di bawah 80%. | Belum Lulus |
| R5 | Kehadiran minimal 80% dan nilai kode etik di bawah KKM. | Belum Lulus |
| R6 | Kehadiran minimal 80% dan nilai kode etik mencapai KKM. | Lulus |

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

Atur `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` pada `webapp/.env` sesuai konfigurasi MySQL Anda.

Kemudian buat kunci aplikasi, jalankan migrasi dan seeder, serta siapkan frontend:

```powershell
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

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

Pengujian aplikasi Laravel (termasuk unit test mesin inferensi untuk kasus uji U01–U09):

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
