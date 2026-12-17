<?php

namespace App\Libraries;

class KnowledgeSelector
{
    /** Rank short excerpts by shared character n-grams, including unspaced Thai text. */
    public function select(array $items, string $query, int $limit = 3000): string
    {
        $normalize = static fn(string $s): string => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $normalizedQuery = $normalize($query);
        $grams = [];
        for ($i = 0; $i <= mb_strlen($normalizedQuery) - 3; $i++) $grams[mb_substr($normalizedQuery, $i, 3)] = true;
        if (!$grams) return '';
        $candidates = [];
        foreach ($items as $item) {
            $title = trim((string) ($item->title ?? ''));
            $content = trim((string) ($item->content ?? ''));
            for ($offset = 0, $length = mb_strlen($content); $offset < $length; $offset += 500) {
                $excerpt = mb_substr($content, $offset, 650);
                $haystack = $normalize($title . ' ' . $excerpt);
                $score = 0;
                foreach ($grams as $gram => $_) if (mb_strpos($haystack, $gram) !== false) $score++;
                if ($score > 0) $candidates[] = ['score' => $score, 'text' => "--- ข้อมูล: {$title} ---\n{$excerpt}\n\n"];
            }
        }
        usort($candidates, static fn($a, $b) => $b['score'] <=> $a['score']);
        $result = '';
        foreach ($candidates as $candidate) {
            $remaining = $limit - mb_strlen($result);
            if ($remaining <= 0) break;
            $result .= mb_substr($candidate['text'], 0, $remaining);
        }
        return $result;
    }
}
