<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Chunking;

/**
 * Splits extracted text into overlapping fixed-size chunks.
 *
 * Why overlapping? Relevant information often spans a sentence boundary
 * that falls exactly at a chunk edge. A 10-20% overlap means the AI
 * sees the surrounding context regardless of where the cut happened,
 * improving retrieval recall without doubling storage.
 *
 * Chunk size (tokens) and overlap are configurable per-tenant from the
 * Knowledge Base settings panel (stored in company_settings JSON).
 * Reasonable defaults: 500 tokens / 50 token overlap.
 *
 * Token estimation: we use a 4-chars-per-token heuristic rather than
 * running a tokenizer, because the exact token count only matters for
 * cost estimation (embeddings), not correctness. The embeddings API
 * will truncate silently if a chunk is slightly over the model's limit,
 * which the 500-token default gives plenty of headroom to avoid.
 */
final class FixedSizeChunker
{
    public function __construct(
        private readonly int $chunkSizeChars = 2000,  // ~500 tokens at 4 chars/token
        private readonly int $overlapChars = 200,      // ~10% overlap
        private readonly int $minChunkChars = 100,     // discard smaller trailing chunks
    ) {
    }

    /**
     * @return array<int, string> Ordered chunk texts.
     */
    public function chunk(string $text): array
    {
        $text = $this->normalise($text);

        if (strlen($text) <= $this->chunkSizeChars) {
            return $text === '' ? [] : [$text];
        }

        // Split on paragraph boundaries first to avoid cutting mid-sentence
        // where possible, then fall back to character-level sliding window.
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [];
        $chunks = [];
        $current = '';

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                continue;
            }

            $candidate = $current === '' ? $para : $current . "\n\n" . $para;

            if (strlen($candidate) <= $this->chunkSizeChars) {
                $current = $candidate;
                continue;
            }

            // Adding this paragraph would overflow — flush current and start new.
            if ($current !== '') {
                $chunks[] = $current;
                // Carry overlap from the tail of current into the next chunk.
                $current = $this->tailOverlap($current) . "\n\n" . $para;
            } else {
                // Single paragraph is itself larger than chunkSize — hard split it.
                foreach ($this->hardSplit($para) as $subChunk) {
                    $chunks[] = $subChunk;
                }
                $current = '';
            }
        }

        if ($current !== '' && strlen($current) >= $this->minChunkChars) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    public function estimateTokens(string $text): int
    {
        return (int) ceil(strlen($text) / 4);
    }

    /** @return array<int, string> */
    private function hardSplit(string $text): array
    {
        $chunks = [];
        $offset = 0;
        $length = strlen($text);

        while ($offset < $length) {
            $slice = substr($text, $offset, $this->chunkSizeChars);
            if (strlen($slice) >= $this->minChunkChars) {
                $chunks[] = $slice;
            }
            $offset += $this->chunkSizeChars - $this->overlapChars;
        }

        return $chunks;
    }

    private function tailOverlap(string $text): string
    {
        if (strlen($text) <= $this->overlapChars) {
            return $text;
        }

        $tail = substr($text, -$this->overlapChars);
        // Find the first sentence boundary in the overlap so we don't
        // start mid-sentence.
        $boundary = strpos($tail, '. ');
        if ($boundary !== false && $boundary < strlen($tail) - 10) {
            return substr($tail, $boundary + 2);
        }

        return $tail;
    }

    private function normalise(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
