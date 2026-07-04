<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\UnsupportedFileTypeException;

/**
 * Selects the right TextExtractor for a file. Tries MIME type first,
 * falls back to extension, throws if neither matches anything registered.
 *
 * Registering a new file type = adding a new extractor class that
 * implements TextExtractorInterface and passing an instance to the
 * constructor. Nothing else changes.
 */
final class ExtractorFactory
{
    /** @var array<string, TextExtractorInterface> mimeType => extractor */
    private array $byMime = [];

    /** @var array<string, TextExtractorInterface> extension => extractor */
    private array $byExtension = [];

    /**
     * @param array<int, TextExtractorInterface> $extractors
     */
    public function __construct(array $extractors = [])
    {
        if ($extractors === []) {
            // Default set matching the SRS-required file types.
            $extractors = [
                new PlainTextExtractor(),
                new CsvExtractor(),
                new DocxExtractor(),
                new XlsxExtractor(),
                new PdfExtractor(),
            ];
        }

        foreach ($extractors as $extractor) {
            $this->register($extractor);
        }
    }

    public function register(TextExtractorInterface $extractor): void
    {
        foreach ($extractor->supportedMimeTypes() as $mime) {
            $this->byMime[strtolower($mime)] = $extractor;
        }
        foreach ($extractor->supportedExtensions() as $ext) {
            $this->byExtension[strtolower(ltrim($ext, '.'))] = $extractor;
        }
    }

    /**
     * @throws UnsupportedFileTypeException
     */
    public function getForFile(string $filePath, ?string $mimeType = null): TextExtractorInterface
    {
        // 1. Try MIME type (most reliable).
        if ($mimeType !== null) {
            $extractor = $this->byMime[strtolower($mimeType)] ?? null;
            if ($extractor !== null) {
                return $extractor;
            }
        }

        // 2. Detect MIME type ourselves if caller didn't supply one.
        if (is_readable($filePath) && function_exists('mime_content_type')) {
            $detected = mime_content_type($filePath);
            if ($detected !== false) {
                $extractor = $this->byMime[strtolower($detected)] ?? null;
                if ($extractor !== null) {
                    return $extractor;
                }
            }
        }

        // 3. Fall back to file extension.
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $extractor = $this->byExtension[$ext] ?? null;
        if ($extractor !== null) {
            return $extractor;
        }

        throw new UnsupportedFileTypeException(
            "No text extractor registered for file: '{$filePath}' "
            . "(MIME: " . ($mimeType ?? 'unknown') . ", extension: {$ext}). "
            . 'Supported types: PDF, DOCX, XLSX, CSV, TXT.',
        );
    }

    /** @return array<int, string> All registered MIME types */
    public function supportedMimeTypes(): array
    {
        return array_keys($this->byMime);
    }

    /** @return array<int, string> All registered extensions */
    public function supportedExtensions(): array
    {
        return array_keys($this->byExtension);
    }
}
