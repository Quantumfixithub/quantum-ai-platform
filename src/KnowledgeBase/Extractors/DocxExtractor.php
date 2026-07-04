<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;

/**
 * Extracts text from .docx files (Office Open XML format).
 * A .docx is a ZIP archive containing word/document.xml — we open
 * the ZIP, read that XML, and strip all tags to get plain text.
 * No external library required; PHP's ZipArchive + DOMDocument handles
 * everything. LibreOffice-generated and Google-Docs-exported DOCX files
 * both produce compatible XML that this extractor handles correctly.
 */
final class DocxExtractor implements TextExtractorInterface
{
    public function extract(string $filePath): string
    {
        if (!is_readable($filePath)) {
            throw new ExtractionException("File not readable: {$filePath}");
        }

        $zip = new \ZipArchive();
        $result = $zip->open($filePath, \ZipArchive::RDONLY);

        if ($result !== true) {
            throw new ExtractionException("Could not open DOCX (ZIP) file: {$filePath} (ZipArchive error {$result})");
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new ExtractionException("word/document.xml not found inside DOCX: {$filePath}");
        }

        return $this->extractFromXml($xml);
    }

    public function supportedMimeTypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/msword',
        ];
    }

    public function supportedExtensions(): array
    {
        return ['docx', 'doc'];
    }

    private function extractFromXml(string $xml): string
    {
        $dom = new \DOMDocument();

        // Suppress warnings from malformed XML in some DOCX variants.
        $previous = libxml_use_internal_errors(true);
        $dom->loadXML($xml);
        libxml_use_internal_errors($previous);

        $paragraphs = [];

        // Each w:p element is a paragraph; w:t elements inside are text runs.
        // We join runs within a paragraph without spaces (Word stores spaces
        // as separate w:t runs with xml:space="preserve") then separate
        // paragraphs with a newline.
        foreach ($dom->getElementsByTagNameNS('*', 'p') as $para) {
            $paraText = '';
            foreach ($para->getElementsByTagNameNS('*', 't') as $textNode) {
                $paraText .= $textNode->textContent;
            }
            $trimmed = trim($paraText);
            if ($trimmed !== '') {
                $paragraphs[] = $trimmed;
            }
        }

        $text = implode("\n", $paragraphs);

        return $this->normalise($text);
    }

    private function normalise(string $text): string
    {
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
