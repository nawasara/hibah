<?php

declare(strict_types=1);

namespace Nawasara\Hibah\Tests;

use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Nawasara\Hibah\Imports\ApprovedProposalImport;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PHPUnit\Framework\TestCase;

/**
 * Impor hanya membaca kolom template, bukan selebar gaya kolom berkas.
 *
 * 29 Desember 2026: berkas 4.169 baris menghabiskan memori 256 MB (dan juga
 * 1 GB) di produksi. Berkasnya memformat kolom AC sampai XFD
 * (`<col min="29" max="16384">`). PhpSpreadsheet mencatatnya sebagai lebar
 * sheet, lalu Maatwebsite membaca 16.384 sel per baris, bukan 28.
 *
 * Tes kedua menjaga sebaliknya: bila template kelak menambah kolom, batas
 * ini harus ikut bergeser, kalau tidak kolom baru terpotong diam-diam.
 */
class ImportColumnLimitTest extends TestCase
{
    public function test_import_limits_the_columns_it_reads(): void
    {
        $import = new ApprovedProposalImport(2025, dry: true);

        $this->assertInstanceOf(WithColumnLimit::class, $import);
        $this->assertSame('AB', $import->endColumn());
    }

    public function test_column_limit_covers_every_column_the_importer_reads(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__).'/src/Imports/ApprovedProposalImport.php');
        // Indeks literal, mis. $cells[27].
        preg_match_all('/\$cells\[(\d+)\]/', $src, $m);
        $indices = array_map('intval', $m[1]);

        // Indeks lewat peta, mis. foreach ([1 => 19, 2 => 20] as $q => $idx)
        // yang lalu dibaca sebagai $cells[$idx]. Tanpa ini kolom realisasi
        // yang kelak ditambahkan lewat peta lolos dari penjagaan.
        preg_match_all('/foreach\s*\(\[([^\]]*)\]\s*as[^)]*\$idx\)/', $src, $maps);
        $this->assertNotEmpty($maps[1], 'peta kolom realisasi tidak ditemukan');
        foreach ($maps[1] as $map) {
            preg_match_all('/\d+/', $map, $n);
            $indices = array_merge($indices, array_map('intval', $n[0]));
        }

        $highestRead = max($indices);

        $limit = Coordinate::columnIndexFromString((new ApprovedProposalImport(2025, dry: true))->endColumn());

        // Indeks importer berbasis 0, indeks kolom Excel berbasis 1.
        $this->assertSame($highestRead + 1, $limit, "importer membaca indeks {$highestRead}, batas kolom harus kolom ke-".($highestRead + 1));
    }
}
