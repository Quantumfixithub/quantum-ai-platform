<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Contracts;

/**
 * Every document type extractor (PDF, DOCX, XLSX, CSV, TXT, etc.)
 * implements this interface. The ExtractorFactory selects the right
 * implementation based on MIME type / extension. Business logic only
 * ever calls extract() — it never knows which format it's handling.
 */
interface TextExtractorInterface
{
    /**
     * Extract all readable text from the file at $filePath.
     * Returns a single string; whitespace normalisation (collapsing
     * multiple newlines, trimming) is the extractor's responsibility
     * so the chunker always gets clean input.
     *
     * @throws \QuantumAI\KnowledgeBase\Exceptions\ExtractionException
     */
    public function extract(string $filePath): string;

    /**
     * MIME types this extractor handles, e.g. ['application/pdf'].
     * Used by ExtractorFactory for registration.
     *
     * @return array<int, string>
     */
    public function supportedMimeTypes(): array;

    /**
     * File extensions this extractor handles (without leading dot),
     * used as a fallback when MIME type detection is unreliable.
     *
     * @return array<int, string>
     */
    public function supportedExtensions(): array;
}
