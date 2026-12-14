<?php

namespace Tests\Unit;

use App\Services\AcademicReportService;
use App\Services\RandomForestService;
use PHPUnit\Framework\TestCase;

class RingkasanHasilTest extends TestCase
{
    public function test_confusion_matrix_memakai_tidak_lulus_sebagai_kelas_yang_dicari(): void
    {
        $this->assertSame('TP', RandomForestService::selMatriks('Tidak Lulus', 'Tidak Lulus'));
        $this->assertSame('FN', RandomForestService::selMatriks('Tidak Lulus', 'Lulus'));
        $this->assertSame('FP', RandomForestService::selMatriks('Lulus', 'Tidak Lulus'));
        $this->assertSame('TN', RandomForestService::selMatriks('Lulus', 'Lulus'));
    }

    public function test_nilai_nol_ditandai_rendah_tetapi_nilai_kosong_dan_nilai_tepat_batas_tidak(): void
    {
        $this->assertSame(['a'], AcademicReportService::indikator(['a' => 0.0, 'b' => null, 'c' => 70.0], ['a' => 70, 'b' => 70, 'c' => 70]));
    }

    public function test_kesesuaian_kosong_bila_salah_satu_status_belum_ada(): void
    {
        $this->assertSame('Sesuai', AcademicReportService::kesesuaian('Lulus', 'Lulus'));
        $this->assertSame('Berbeda', AcademicReportService::kesesuaian('Lulus', 'Tidak Lulus'));
        $this->assertNull(AcademicReportService::kesesuaian('Lulus', 'Belum Ditentukan'));
        $this->assertNull(AcademicReportService::kesesuaian(null, 'Lulus'));
    }
}
