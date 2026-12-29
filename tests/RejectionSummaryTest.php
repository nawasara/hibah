<?php

declare(strict_types=1);

namespace Nawasara\Hibah\Tests;

use Nawasara\Hibah\Imports\ApprovedProposalImport;
use PHPUnit\Framework\TestCase;

/**
 * Ringkasan penolakan di layar hasil impor.
 *
 * 29 Desember 2026: berkas 4.169 baris dengan kolom Jenis Penerima kosong
 * menghasilkan "0 pengajuan dibuat" tanpa keterangan apa pun, karena daftar
 * tolakan importer tidak pernah sampai ke layar. Petugas tidak tahu kolom
 * mana yang salah. Ringkasan dikelompokkan per alasan supaya ribuan baris
 * yang gagal karena satu kolom tidak menjadi ribuan entri kembar.
 */
class RejectionSummaryTest extends TestCase
{
    public function test_groups_by_reason_with_counts_and_sample_rows(): void
    {
        $import = new ApprovedProposalImport(2025, dry: true);

        // Alasan yang lebih sedikit dimasukkan DULUAN, supaya urutan hasil
        // membuktikan pengurutan, bukan sekadar urutan sisip.
        $import->rejected[] = ['row' => 3, 'reason' => 'kolom C'];
        foreach (range(4, 30) as $row) {
            $import->rejected[] = ['row' => $row, 'reason' => 'kolom S'];
        }

        $summary = $import->rejectionSummary(sampleRows: 5);

        $this->assertCount(2, $summary);
        $this->assertSame('kolom S', $summary[0]['reason'], 'alasan terbanyak di atas');
        $this->assertSame(27, $summary[0]['count']);
        $this->assertSame([4, 5, 6, 7, 8], $summary[0]['rows'], 'contoh baris dibatasi');
        $this->assertSame(['reason' => 'kolom C', 'count' => 1, 'rows' => [3]], $summary[1]);
    }

    /**
     * Huruf kolom di pesan tolakan harus sama dengan indeks sel yang benar-
     * benar dibaca importer. Kalau kolom template bergeser, pesan yang
     * menunjuk kolom keliru lebih buruk daripada pesan tanpa huruf.
     */
    public function test_rejection_messages_name_the_column_the_importer_reads(): void
    {
        $source = file_get_contents(__DIR__.'/../src/Imports/ApprovedProposalImport.php');
        $reason = new \ReflectionMethod(ApprovedProposalImport::class, 'rejectionReason');
        $import = new ApprovedProposalImport(2025, dry: true);

        $cases = [
            'mapPurpose' => [null, null, null],
            'mapForm' => ['hibah', null, null],
            'mapRecipientType' => ['hibah', 'uang', null],
        ];

        foreach ($cases as $mapper => $args) {
            $this->assertMatchesRegularExpression(
                '/'.$mapper.'\(\(string\) \(\$cells\[(\d+)\]/', $source, "$mapper dibaca dari sel");
            preg_match('/'.$mapper.'\(\(string\) \(\$cells\[(\d+)\]/', $source, $m);

            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex((int) $m[1] + 1);
            $message = $reason->invoke($import, ...$args);

            $this->assertStringContainsString("(kolom {$letter})", $message, "$mapper membaca kolom $letter");
            $this->assertStringNotContainsString('—', $message);
        }
    }

    public function test_empty_when_nothing_rejected(): void
    {
        $this->assertSame([], (new ApprovedProposalImport(2025))->rejectionSummary());
    }
}
