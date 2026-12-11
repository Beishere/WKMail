<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Process;

class PdfTextExtractionService
{
    /** @param \Illuminate\Http\UploadedFile[] $files */
    public function extractFiles(array $files): string
    {
        $sources = [];

        foreach ($files as $file) {
            $path = $file->getRealPath();
            if (! $path || ! is_file($path)) {
                throw ValidationException::withMessages([
                    'lampiran' => "Berkas {$file->getClientOriginalName()} tidak dapat dibaca.",
                ]);
            }

            $sources[] = [
                'path' => $path,
                'name' => $file->getClientOriginalName(),
            ];
        }

        return $this->extractSources($sources);
    }

    /**
     * @param array<array{path: string, name: string}> $files
     */
    public function extractStoredFiles(array $files): string
    {
        return $this->extractSources($files);
    }

    /**
     * @param array<array{path: string, name: string}> $files
     */
    private function extractSources(array $files): string
    {
        $documents = [];

        foreach ($files as $file) {
            if (! is_file($file['path'])) {
                throw ValidationException::withMessages([
                    'lampiran' => "Berkas {$file['name']} tidak ditemukan di penyimpanan.",
                ]);
            }

            $document = (new Parser)->parseFile($file['path']);
            $pages = $document->getPages();
            $pageTexts = [];

            foreach ($pages as $index => $page) {
                $text = trim($page->getText());

                if (! preg_match('/[\p{L}\p{N}]/u', $text)) {
                    $text = $this->extractPageWithOcr($file['path'], $index + 1);
                }

                if (! preg_match('/[\p{L}\p{N}]/u', $text)) {
                    throw ValidationException::withMessages([
                        'lampiran' => "Teks pada halaman " . ($index + 1) . " dari {$file['name']} tidak dapat diekstrak. Periksa PDF atau isi ringkasan secara manual.",
                    ]);
                }

                $pageTexts[] = "Halaman " . ($index + 1) . "\n" . $text;
            }

            if ($pageTexts === []) {
                throw ValidationException::withMessages([
                    'lampiran' => "Tidak ada halaman yang dapat dibaca pada {$file['name']}.",
                ]);
            }

            $documents[] = "Berkas: {$file['name']}\n\n" . implode("\n\n", $pageTexts);
        }

        return implode("\n\n", $documents);
    }

    protected function extractPageWithOcr(string $pdfPath, int $pageNumber): string
    {
        $directory = storage_path('framework/cache/pdf-ocr/' . bin2hex(random_bytes(12)));
        if (! File::makeDirectory($directory, 0700, true)) {
            throw new \RuntimeException('Tidak dapat menyiapkan direktori sementara untuk OCR.');
        }

        try {
            $prefix = $directory . DIRECTORY_SEPARATOR . 'page';
            $imagePath = $prefix . '.png';
            $renderer = new Process([
                config('services.pdf.pdftoppm_binary'),
                '-f', (string) $pageNumber,
                '-l', (string) $pageNumber,
                '-singlefile',
                '-png',
                '-r', '200',
                $pdfPath,
                $prefix,
            ]);
            $renderer->setTimeout(120);

            try {
                $renderer->run();
            } catch (ProcessStartFailedException) {
                throw ValidationException::withMessages([
                    'lampiran' => 'OCR belum tersedia. Pasang Poppler dan atur PDFTOPPM_BINARY pada konfigurasi server.',
                ]);
            }

            if (! $renderer->isSuccessful() || ! is_file($imagePath)) {
                throw ValidationException::withMessages([
                    'lampiran' => 'OCR belum tersedia atau halaman PDF gagal dirender. Pastikan Poppler (pdftoppm) terpasang dan PDF dapat dibaca. '
                        . trim($renderer->getErrorOutput()),
                ]);
            }

            $ocr = new Process([
                config('services.pdf.tesseract_binary'),
                $imagePath,
                'stdout',
                '-l',
                config('services.pdf.tesseract_lang'),
            ]);
            $ocr->setTimeout(120);

            try {
                $ocr->run();
            } catch (ProcessStartFailedException) {
                throw ValidationException::withMessages([
                    'lampiran' => 'OCR belum tersedia. Pasang Tesseract beserta data bahasa Indonesia dan atur TESSERACT_BINARY pada konfigurasi server.',
                ]);
            }

            if (! $ocr->isSuccessful()) {
                throw ValidationException::withMessages([
                    'lampiran' => 'Tesseract OCR gagal atau belum tersedia. Pastikan Tesseract dan data bahasa '
                        . config('services.pdf.tesseract_lang') . ' terpasang. ' . trim($ocr->getErrorOutput()),
                ]);
            }

            return trim($ocr->getOutput());
        } finally {
            if (! File::deleteDirectory($directory)) {
                Log::warning('Gagal menghapus direktori sementara OCR.', ['directory' => $directory]);
            }
        }
    }
}
