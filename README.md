# SIPKPA Propindo

**Sistem Informasi Penilaian dan Klasifikasi Kelulusan Peserta Pendidikan Khusus Profesi Advokat (PKPA)** adalah aplikasi internal Advokat Propindo. Staf memakainya untuk mengelola angkatan, kurikulum, peserta, dan nilai. Aplikasi juga mengklasifikasi peserta menjadi **Lulus** atau **Tidak Lulus** dengan algoritma **Random Forest**.

## Fitur

- Mengelola angkatan, kurikulum (materi dan KKM per materi), serta data peserta.
- Mencatat nilai dan mengimpornya dari CSV atau Excel. Nilai kosong dibedakan dari nilai nol.
- Melatih, menguji, dan mengaktifkan model di halaman **Opsi Pengembang** (khusus admin akademik; tautannya ada di bagian bawah sidebar, di atas nama akun). Alamat lama `/model` dialihkan ke `/opsi-pengembang`. Halaman hasil uji memuat akurasi, confusion matrix, presisi, recall, F1 untuk kedua kelas, pembanding kelas terbanyak, dan seluruh data uji.
- Mengklasifikasi satu peserta atau satu angkatan berjalan (menu **Klasifikasi Kelulusan**). Rincian hasil menampilkan jalur 100 pohon supaya dapat dihitung ulang dengan tangan.
- Menampilkan peserta dengan hasil Tidak Lulus di **Peringatan Dini**.
- Menyusun rekapitulasi PDF/Excel dan Kartu Hasil Studi (KHS).
- Membedakan hak akses admin akademik (mengelola) dan manajemen (membaca; tidak dapat membuka Opsi Pengembang).

## Cara klasifikasi bekerja

1. Laravel mengirim enam nilai peserta ke layanan Python: kehadiran, Kode Etik, Hukum Acara, Tugas Praktik, Keaktifan, dan Simulasi UPA. Nama, IPK, kampus, dan KKM tidak dikirim.
2. Setiap pohon dari 100 pohon menelusuri jalurnya dan memberi peluang Lulus.
3. Peluang akhir adalah rata-rata 100 pohon. Hasilnya Lulus bila peluang itu lebih dari 50%, selain itu Tidak Lulus.
4. Laravel memeriksa jumlah pohon, jalur, dan rata-ratanya sebelum menyimpan hasil.

| Bagian | Lokasi |
|---|---|
| Pelatihan dan perhitungan pohon | `ml-service/model_service.py` (FastAPI dan scikit-learn) |
| Pemeriksaan jawaban layanan | `webapp/app/Services/RandomForestService.php` |
| Pemilihan data dan penyimpanan hasil | `webapp/app/Services/KlasifikasiService.php` |
| Tabel | `model_klasifikasi`, `data_model`, `hasil_klasifikasi` |

Pengaturan model tetap: 100 pohon, kriteria Gini, kedalaman tidak dibatasi, 2 atribut acak per cabang, bootstrap, pembagian 80:20 bertingkat (stratified), dan `random_state` 42.

Status resmi (`status_aktual`) diisi staf dan tidak pernah diubah oleh hasil klasifikasi. Riwayat evaluasi dari versi aplikasi sebelumnya tetap tersimpan di tabel arsip `versi_aturan`, `aturan_evaluasi`, `hasil_evaluasi`, dan `jejak_aturan`.

## Data latihan

Semua peserta bawaan adalah data simulasi. Label Lulus diberikan bila kehadiran minimal 80 dan kelima nilai lain masing-masing minimal 70. Sesudah itu, 8 dari 100 label setiap angkatan selesai dibalik dengan seed tetap.

**Batas 80 dan 70 adalah asumsi simulasi, bukan ketentuan resmi Propindo.** Sebaran label dan nomor peserta yang dibalik tercatat di [ml-service/DATA-LATIHAN.md](ml-service/DATA-LATIHAN.md).

## Teknologi

- **Aplikasi web:** Laravel 11, PHP 8.5, Blade, Tailwind CSS 4, dan Vite.
- **Layanan klasifikasi:** Python 3.10, FastAPI, dan scikit-learn.
- **Database:** MySQL.

## Prasyarat

- PHP **8.5** dengan ekstensi yang diperlukan Laravel dan PhpSpreadsheet.
- Composer.
- Node.js dan npm.
- Python 3.10.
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

Instalasi baru berisi 2 akun, 3 angkatan, 250 peserta beserta nilainya, dan kurikulum PROPINDO-V1. Belum ada model atau hasil klasifikasi.

Seeder menyediakan akun berikut untuk pengembangan lokal:

| Peran | Email | Kata sandi |
|---|---|---|
| Admin akademik | `admin@propindo.id` | `password123` |
| Manajemen | `manajemen@propindo.id` | `password123` |

Kredensial ini hanya untuk lingkungan pengembangan lokal. Ganti atau hapus sebelum menggunakan lingkungan bersama maupun produksi.

### 2. Siapkan layanan klasifikasi

```powershell
cd ml-service
python -m venv venv
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

### 3. Jalankan aplikasi

Dari root repository:

```powershell
.\start-dev.bat
```

Perintah itu menyalakan Laravel di <http://127.0.0.1:8000> dan layanan klasifikasi di <http://127.0.0.1:8001>. Port dapat diatur dengan `SIPKPA_LARAVEL_PORT` dan `SIPKPA_ML_PORT`.

Untuk pemakaian sehari-hari, jalankan `jalankan-sipkpa.ps1`. Skrip ini menyalakan MySQL bila belum menyala, Laravel, dan layanan klasifikasi, lalu membuka halaman login. Tekan `S` di jendelanya untuk menghentikan aplikasi dan layanan klasifikasi; MySQL dibiarkan menyala. Bila SIPKPA sudah berjalan, skrip hanya membuka browser.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\jalankan-sipkpa.ps1
```

Agar bisa diklik dari Start, jalankan sekali `powershell -NoProfile -ExecutionPolicy Bypass -File .\buat-shortcut-start.ps1`. Skrip itu membuat shortcut **SIPKPA** di Start Menu dan **Jalankan SIPKPA** di Desktop. Cari "SIPKPA" di Start, klik kanan, lalu pilih **Pin to Start**.

Untuk menyalakannya sendiri, pakai dua terminal. Alamat layanan dibaca dari `ML_SERVICE_URL` di `webapp/.env`.

```powershell
cd ml-service
.\venv\Scripts\python.exe -m uvicorn main:app --host 127.0.0.1 --port 8001
```

```powershell
cd webapp
php artisan serve --host=127.0.0.1 --port=8000
```

### 4. Latih model pertama

1. Masuk sebagai admin akademik dan buka **Opsi Pengembang** di bagian bawah sidebar.
2. Isi nama model, lalu pilih **Latih dan uji model**.
3. Periksa hasil ujinya, lalu pilih **Aktifkan model ini**.
4. Buka **Klasifikasi Kelulusan** dan pilih **Klasifikasi semua peserta** pada angkatan berjalan.

Berkas model tersimpan di `ml-service/models` dan tidak ikut Git. Di komputer lain, latih model lagi.

## Memperbarui database yang sudah ada

Cadangkan database terlebih dahulu. Jangan memakai `migrate:fresh` dan jangan membatalkan migrasi lama, karena keduanya menghapus data.

```powershell
cd webapp
php artisan migrate
php artisan db:seed --class=LabelKelulusanSeeder
```

Perintah pertama hanya menambah tabel. Perintah kedua mengganti status resmi 200 peserta simulasi Angkatan X dan XI sesuai aturan data latihan. **Jangan jalankan perintah kedua pada database berisi data peserta asli.** Setelah itu, latih dan aktifkan model seperti langkah 4 di atas.

## Menjalankan pengujian

Pengujian aplikasi Laravel (memakai SQLite di memori dan layanan tiruan):

```powershell
cd webapp
vendor\bin\phpunit
```

Pengujian layanan klasifikasi:

```powershell
cd ml-service
.\venv\Scripts\python.exe -m unittest test_api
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
- Layanan klasifikasi tidak memakai login. Jalankan hanya di `127.0.0.1`.
