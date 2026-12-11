<?php

namespace Tests\Unit;

use App\Services\PdfTextExtractionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PdfTextExtractionServiceTest extends TestCase
{
    public function test_extracts_text_from_each_pdf_page(): void
    {
        $pdf = UploadedFile::fake()->createWithContent(
            'surat-eksternal.pdf',
            $this->pdfWithText('Full external letter body.')
        );

        $text = app(PdfTextExtractionService::class)->extractFiles([$pdf]);

        $this->assertStringContainsString('Berkas: surat-eksternal.pdf', $text);
        $this->assertStringContainsString('Halaman 1', $text);
        $this->assertStringContainsString('Full external letter body.', $text);
    }

    public function test_image_only_pdf_requires_local_ocr_tools(): void
    {
        config(['services.pdf.pdftoppm_binary' => 'wkmail-pdftoppm-not-installed']);

        $pdf = UploadedFile::fake()->createWithContent(
            'surat-scan.pdf',
            $this->pdfWithText('')
        );

        try {
            app(PdfTextExtractionService::class)->extractFiles([$pdf]);
            $this->fail('Image-only PDFs must not be accepted without OCR.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('OCR belum tersedia', $exception->errors()['lampiran'][0]);
        }
    }

    private function pdfWithText(string $text): string
    {
        $escapedText = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = $text === '' ? '' : "BT /F1 12 Tf 72 720 Td ({$escapedText}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
