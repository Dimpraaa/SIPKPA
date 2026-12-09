<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KETERANGAN_VERSI = 'Ketentuan kelulusan PKPA: kehadiran minimal 80% dan nilai kode etik mencapai KKM kurikulum angkatan.';

    private const SUMBER_ATURAN = 'Ketentuan PKPA Advokat Propindo';

    /**
     * Mengganti nama versi "S01-vN" menjadi "Versi N" dan keterangan lama dengan kalimat untuk staf.
     */
    public function up(): void
    {
        $namaBaru = fn (string $kode): string => preg_match('/^S01-v(\d+)$/', $kode, $m) === 1 ? 'Versi '.$m[1] : $kode;

        foreach (DB::table('versi_aturan')->where('kode_versi', 'like', 'S01-v%')->get(['id', 'kode_versi']) as $versi) {
            DB::table('versi_aturan')->where('id', $versi->id)->update(['kode_versi' => $namaBaru($versi->kode_versi)]);
        }

        DB::table('versi_aturan')->where('sumber_asumsi', 'like', '%S01%')
            ->update(['sumber_asumsi' => self::KETERANGAN_VERSI]);

        DB::table('aturan_evaluasi')->where('sumber', 'like', 'Tabel 3.3%')
            ->update(['sumber' => self::SUMBER_ATURAN]);

        DB::table('hasil_evaluasi')->where('snapshot_fakta', 'like', '%S01%')->orderBy('id')
            ->chunkById(200, function ($rows) use ($namaBaru): void {
                foreach ($rows as $row) {
                    $snapshot = json_decode($row->snapshot_fakta, true);
                    if (! is_array($snapshot)) {
                        continue;
                    }
                    if (is_string($snapshot['versi_aturan'] ?? null)) {
                        $snapshot['versi_aturan'] = $namaBaru($snapshot['versi_aturan']);
                    }
                    foreach ($snapshot['aturan'] ?? [] as $i => $aturan) {
                        if (is_array($aturan) && str_starts_with((string) ($aturan['sumber'] ?? ''), 'Tabel 3.3')) {
                            $snapshot['aturan'][$i]['sumber'] = self::SUMBER_ATURAN;
                        }
                    }
                    DB::table('hasil_evaluasi')->where('id', $row->id)
                        ->update(['snapshot_fakta' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    /**
     * Perubahan teks tidak dikembalikan.
     */
    public function down(): void {}
};
