@props(['value', 'compact' => false])

<span @class([
    'status-badge',
    'status-success' => in_array($value, ['Lulus', 'berjalan', 'Aktif', 'aktif']),
    'status-danger' => in_array($value, ['Tidak Lulus', 'Masukan Ditolak']),
    'status-warning' => in_array($value, ['Belum Lulus', 'Data Belum Lengkap', 'Evaluasi Ditunda', 'draf']),
    'status-neutral' => ! in_array($value, ['Lulus', 'berjalan', 'Aktif', 'aktif', 'Tidak Lulus', 'Masukan Ditolak', 'Belum Lulus', 'Data Belum Lengkap', 'Evaluasi Ditunda', 'draf']),
])>{{ match ($value) { 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'aktif' => 'Aktif', 'draf' => 'Draf', 'arsip' => 'Arsip', default => $value } }}</span>
