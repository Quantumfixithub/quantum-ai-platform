<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Extractors;

use QuantumAI\KnowledgeBase\Contracts\TextExtractorInterface;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;

/**
 * Extracts data from .xlsx files (Office Open XML SpreadsheetML).
 * Like DOCX, an XLSX is a ZIP. The structure is:
 *   xl/sharedStrings.xml  – string table (cells reference this by index)
 *   xl/worksheets/sheet1.xml ... – cell data
 *
 * Converts each non-empty row into a natural-language line using the
 * first row as column headers (same as CsvExtractor), so the AI reads
 * the data as human-readable facts rather than raw spreadsheet syntax.
 * No external library needed.
 */
final class XlsxExtractor implements TextExtractorInterface
{
    public function extract(string $filePath): string
    {
        if (!is_readable($filePath)) {
            throw new ExtractionException("File not readable: {$filePath}");
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath, \ZipArchive::RDONLY) !== true) {
            throw new ExtractionException("Could not open XLSX (ZIP) file: {$filePath}");
        }

        $sharedStrings = $this->parseSharedStrings($zip);
        $lines = $this->parseSheets($zip, $sharedStrings);
        $zip->close();

        return implode("\n", $lines);
    }

    public function supportedMimeTypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel',
        ];
    }

    public function supportedExtensions(): array
    {
        return ['xlsx', 'xls'];
    }

    /**
     * @return array<int, string>
     */
    private function parseSharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadXML($xml);
        libxml_use_internal_errors(false);

        $strings = [];
        foreach ($dom->getElementsByTagNameNS('*', 'si') as $si) {
            // Concatenate all <t> elements within the <si>
            $text = '';
            foreach ($si->getElementsByTagNameNS('*', 't') as $t) {
                $text .= $t->textContent;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<int, string>
     */
    private function parseSheets(\ZipArchive $zip, array $sharedStrings): array
    {
        $lines = [];
        $sheetIndex = 1;

        while (($sheetXml = $zip->getFromName("xl/worksheets/sheet{$sheetIndex}.xml")) !== false) {
            $sheetLines = $this->parseSheet($sheetXml, $sharedStrings, $sheetIndex);
            array_push($lines, ...$sheetLines);
            $sheetIndex++;
        }

        return $lines;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<int, string>
     */
    private function parseSheet(string $xml, array $sharedStrings, int $sheetNum): array
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadXML($xml);
        libxml_use_internal_errors(false);

        $rows = [];
        foreach ($dom->getElementsByTagNameNS('*', 'row') as $rowEl) {
            $cells = [];
            foreach ($rowEl->getElementsByTagNameNS('*', 'c') as $cell) {
                $type = $cell->getAttribute('t');
                $vNode = $cell->getElementsByTagNameNS('*', 'v')->item(0);
                if ($vNode === null) {
                    $cells[] = '';
                    continue;
                }
                $raw = $vNode->textContent;

                if ($type === 's') {
                    // Shared string reference
                    $cells[] = $sharedStrings[(int) $raw] ?? '';
                } elseif ($type === 'b') {
                    $cells[] = $raw === '1' ? 'TRUE' : 'FALSE';
                } else {
                    $cells[] = $raw;
                }
            }
            $rows[] = $cells;
        }

        if ($rows === []) {
            return [];
        }

        // Use first row as headers
        $headers = array_map('trim', $rows[0]);
        $lines = [];
        $rowCount = 0;

        foreach (array_slice($rows, 1) as $row) {
            if (++$rowCount > 5000) {
                $lines[] = "[Sheet {$sheetNum} truncated at 5,000 rows.]";
                break;
            }
            $pairs = [];
            foreach ($row as $i => $value) {
                $col = $headers[$i] ?? "Col{$i}";
                $val = trim((string) $value);
                if ($val !== '') {
                    $pairs[] = "{$col}: {$val}";
                }
            }
            if ($pairs !== []) {
                $lines[] = implode(', ', $pairs);
            }
        }

        return $lines;
    }
}
