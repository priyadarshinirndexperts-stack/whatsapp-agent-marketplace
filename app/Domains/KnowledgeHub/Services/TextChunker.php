<?php

namespace App\Domains\KnowledgeHub\Services;

/**
 * Splits long knowledge text into overlapping pieces on line and sentence boundaries.
 */
class TextChunker
{
    private const MAX_CHARS = 800;

    /**
     * @return array<int, string>
     */
    public function split(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?\x{0964}])\s+|\R+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $chunks = [];
        $current = '';
        $previous = '';

        foreach ($sentences as $sentence) {
            // A sentence longer than a whole chunk is cut into fixed-size parts.
            foreach (mb_str_split(trim($sentence), self::MAX_CHARS) as $part) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($part) + 1 > self::MAX_CHARS) {
                    $chunks[] = $current;
                    // Repeat the last sentence so a fact split across pieces is still found.
                    $current = mb_strlen($previous) + mb_strlen($part) + 1 <= self::MAX_CHARS ? $previous : '';
                }

                $current = trim("{$current} {$part}");
                $previous = $part;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
