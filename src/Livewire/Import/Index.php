<?php

namespace Nawasara\Hibah\Livewire\Import;

use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Nawasara\Hibah\Exports\TemplateExport;
use Nawasara\Hibah\Imports\ApprovedProposalImport;
use Nawasara\Hibah\Models\ApprovedProposal;

/**
 * Admin-only bulk import of historical hibah data from an Excel file.
 * Gated behind hibah.import — importing writes across all OPD, so it's an
 * admin-tier action.
 */
class Index extends Component
{
    use WithFileUploads;

    public int $tahun;

    public $file = null;

    // Last-run result summary (null until an import completes).
    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('hibah.import');
        $this->tahun = (int) date('Y');
    }

    public function downloadTemplate()
    {
        $this->authorize('hibah.import');

        return Excel::download(new TemplateExport, 'template-import-hibah.xlsx');
    }

    public function import(): void
    {
        $this->authorize('hibah.import');

        $this->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:51200'], // 50 MB
        ], [], [
            'file' => 'File Excel',
        ]);

        $path = $this->file->getRealPath();

        $import = new ApprovedProposalImport($this->tahun, dry: false);
        // Impor massal memang menulis ke banyak OPD sekaligus, dan sudah
        // digerbang `hibah.import` di atas. Penjaga tulis ScopedToOpd (audit
        // keamanan 15 Oktober 2026, S3) dilepas HANYA untuk operasi ini;
        // tanpa itu, pemegang izin impor yang kebetulan anggota satu OPD
        // akan gagal di baris pertama milik OPD lain.
        ApprovedProposal::withoutOpdWriteGuard(fn () => Excel::import($import, $path));

        // `skipped` di importer mencakup baris yang ditolak. Di layar
        // keduanya dipisah: baris kosong/header wajar dilewati, baris
        // ditolak perlu dibetulkan petugas.
        $rejectedCount = count($import->rejected);

        $this->result = [
            'read' => $import->read,
            'skipped' => $import->skipped - $rejectedCount,
            'rejected' => $rejectedCount,
            'created' => $import->created,
            'realisasi' => $import->disbursementsWritten,
            'opdCreated' => $import->opdCreated,
            'rejections' => $import->rejectionSummary(),
        ];

        $this->reset('file');

        if ($import->created === 0 && $rejectedCount > 0) {
            $this->dispatch('toast', [
                'type' => 'error',
                'message' => "Tidak ada pengajuan dibuat. {$rejectedCount} baris ditolak, lihat alasannya di bawah.",
            ]);

            return;
        }

        $message = "Import selesai: {$import->created} pengajuan dibuat.";

        if ($rejectedCount > 0) {
            $message .= " {$rejectedCount} baris ditolak.";
        }

        $this->dispatch('toast', ['type' => 'success', 'message' => $message]);
    }

    public function render()
    {
        return view('nawasara-hibah::livewire.pages.import.index')
            ->layout('nawasara-ui::components.layouts.app');
    }
}
