@props(['value', 'compact' => false])

<span @class([
    'status-badge',
    match ($value) {
        'Lulus', 'berjalan', 'Aktif', 'aktif' => 'status-success',
        'Tidak Lulus' => 'status-danger',
        default => 'status-neutral',
    },
])>{{ match ($value) { 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'aktif' => 'Aktif', default => $value } }}</span>
