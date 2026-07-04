<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;

final class PlainTextExtractor implements TextExtractorInterface
{
    public function extract(string $filePath): string
    {
        if (!is_readable($filePath)) {
            throw new ExtractionException("File not readable: {$filePath}");
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new ExtractionException("Failed to read file: {$filePath}");
        }

        return $this->normalise($content);
    }

    public function supportedMimeTypes(): array
    {
        return ['text/plain', 'text/markdown', 'text/x-markdown'];
    }

    public function supportedExtensions(): array
    {
        return ['txt', 'md', 'text'];
    }

    private function normalise(string $text): string
    {
        // Normalise line endings, collapse excessive blank lines, trim.
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
