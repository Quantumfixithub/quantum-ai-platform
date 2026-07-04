<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;

/**
 * PDF text extraction. PDFs have no standard pure-PHP parsing path
 * that handles all real-world files correctly (compressed streams,
 * ligatures, encoding tables, etc.) — the reliable cross-platform
 * solution is poppler-utils' `pdftotext`, which is available on all
 * major Linux distributions (apt install poppler-utils, 0 cost).
 *
 * The install wizard (Phase 8) checks for pdftotext and warns the
 * admin if it's absent; uploads still succeed but PDFs are marked
 * 'extraction_unavailable' rather than silently producing garbage text.
 *
 * Render/Railway/Docker: add `RUN apt-get install -y poppler-utils`
 * to the Dockerfile (provided in the deployment guide).
 */
final class PdfExtractor implements TextExtractorInterface
{
    public function extract(string $filePath): string
    {
        if (!is_readable($filePath)) {
            throw new ExtractionException("File not readable: {$filePath}");
        }

        if (!$this->pdfToTextAvailable()) {
            throw new ExtractionException(
                'pdftotext (poppler-utils) is not installed on this server. '
                . 'Run: apt-get install -y poppler-utils  '
                . 'Or for Docker: add it to your Dockerfile. '
                . 'PDF indexing is unavailable until this tool is present.',
            );
        }

        // -layout preserves column structure better than the default.
        // -enc UTF-8 ensures consistent encoding regardless of PDF origin.
        // Output to stdout ('-') avoids creating temporary files.
        $escaped = escapeshellarg($filePath);
        $command = "pdftotext -layout -enc UTF-8 {$escaped} -";

        $output = [];
        $exitCode = 0;
        exec($command . ' 2>/dev/null', $output, $exitCode);

        if ($exitCode !== 0) {
            throw new ExtractionException(
                "pdftotext exited with code {$exitCode} for file: {$filePath}. "
                . 'The PDF may be encrypted, corrupted, or image-only (scanned). '
                . 'OCR support for scanned PDFs is on the roadmap (SRS Phase 8).',
            );
        }

        $text = implode("\n", $output);
        $text = $this->normalise($text);

        if (trim($text) === '') {
            throw new ExtractionException(
                "pdftotext extracted no text from: {$filePath}. "
                . 'The PDF may be image-only (scanned). OCR support is planned for Phase 8.',
            );
        }

        return $text;
    }

    public function supportedMimeTypes(): array
    {
        return ['application/pdf'];
    }

    public function supportedExtensions(): array
    {
        return ['pdf'];
    }

    public static function pdfToTextAvailable(): bool
    {
        exec('which pdftotext 2>/dev/null', $out, $code);

        return $code === 0 && $out !== [];
    }

    private function normalise(string $text): string
    {
        // Collapse page-break form-feed characters (ASCII 12) to newlines.
        $text = str_replace("\f", "\n\n", $text);
        // Normalise excessive whitespace.
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);
        $text = (string) preg_replace('/[ \t]{2,}/', ' ', $text);

        return trim($text);
    }
}
