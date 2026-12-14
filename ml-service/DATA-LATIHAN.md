# Data latihan model klasifikasi

Semua peserta di aplikasi adalah data simulasi. Model dilatih dan diuji dengan 200 peserta Angkatan X dan XI. Angkatan XII (50 peserta) belum mempunyai status kelulusan.

## Aturan label

Label **Lulus** diberikan bila kehadiran minimal 80 dan Kode Etik, Hukum Acara, Tugas Praktik, Keaktifan, serta Simulasi UPA masing-masing minimal 70. Selain itu labelnya **Tidak Lulus**.

Batas 80 dan 70 adalah asumsi simulasi. Batas itu bukan ketentuan resmi Propindo.

Sesudah itu, 8 dari 100 label pada setiap angkatan selesai dibalik supaya data tidak sepenuhnya mengikuti aturan. Nomor pesertanya tetap (hasil undian dengan seed 20261107) dan tertulis di `webapp/database/seeders/LabelKelulusanSeeder.php`.

## Sebaran label

| Angkatan | Sebelum dibalik: Lulus | Sebelum dibalik: Tidak Lulus | Sesudah dibalik: Lulus | Sesudah dibalik: Tidak Lulus |
|---|---:|---:|---:|---:|
| X | 21 | 79 | 25 | 75 |
| XI | 33 | 67 | 37 | 63 |
| **Jumlah** | **54** | **146** | **62** | **138** |

## Label yang dibalik

| Nomor peserta | Label menurut aturan | Label yang disimpan |
|---|---|---|
| PROPINDO-X-013 | Tidak Lulus | Lulus |
| PROPINDO-X-014 | Tidak Lulus | Lulus |
| PROPINDO-X-029 | Tidak Lulus | Lulus |
| PROPINDO-X-049 | Tidak Lulus | Lulus |
| PROPINDO-X-055 | Lulus | Tidak Lulus |
| PROPINDO-X-061 | Tidak Lulus | Lulus |
| PROPINDO-X-081 | Tidak Lulus | Lulus |
| PROPINDO-X-090 | Lulus | Tidak Lulus |
| PROPINDO-XI-021 | Tidak Lulus | Lulus |
| PROPINDO-XI-033 | Lulus | Tidak Lulus |
| PROPINDO-XI-056 | Tidak Lulus | Lulus |
| PROPINDO-XI-065 | Tidak Lulus | Lulus |
| PROPINDO-XI-067 | Tidak Lulus | Lulus |
| PROPINDO-XI-081 | Tidak Lulus | Lulus |
| PROPINDO-XI-088 | Lulus | Tidak Lulus |
| PROPINDO-XI-093 | Tidak Lulus | Lulus |
