<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;

/**
 * Converts CSV/TSV rows into human-readable text lines of the form
 * "Column: value, Column: value" so the AI can reason about the data
 * as natural language rather than needing to parse raw CSV syntax.
 */
final class CsvExtractor implements TextExtractorInterface
{
    public function extract(string $filePath): string
    {
        if (!is_readable($filePath)) {
            throw new ExtractionException("File not readable: {$filePath}");
        }

        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new ExtractionException("Could not open file: {$filePath}");
        }

        $delimiter = $this->detectDelimiter($filePath);
        $lines = [];
        $headers = null;
        $rowNumber = 0;

        try {
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($headers === null) {
                    $headers = array_map('trim', $row);
                    continue;
                }

                $rowNumber++;
                if ($rowNumber > 5000) {
                    // Safety cap: very large CSVs are chunked at the
                    // file level by the KnowledgeBaseService, not here.
                    $lines[] = '[Truncated: document exceeds 5,000 rows. Upload multiple files for full coverage.]';
                    break;
                }

                $pairs = [];
                foreach ($row as $i => $value) {
                    $col = $headers[$i] ?? "Column{$i}";
                    $val = trim((string) $value);
                    if ($val !== '') {
                        $pairs[] = "{$col}: {$val}";
                    }
                }

                if ($pairs !== []) {
                    $lines[] = implode(', ', $pairs);
                }
            }
        } finally {
            fclose($handle);
        }

        return implode("\n", $lines);
    }

    public function supportedMimeTypes(): array
    {
        return ['text/csv', 'text/tab-separated-values', 'application/csv'];
    }

    public function supportedExtensions(): array
    {
        return ['csv', 'tsv'];
    }

    private function detectDelimiter(string $filePath): string
    {
        $sample = file_get_contents($filePath, length: 4096);
        if ($sample === false) {
            return ',';
        }
        $tabs = substr_count($sample, "\t");
        $commas = substr_count($sample, ',');

        return $tabs > $commas ? "\t" : ',';
    }
}
