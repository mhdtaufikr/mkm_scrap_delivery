<?php

namespace App\Services;

class DisposalItems
{
    public static function fromRequest(array $source): array
    {
        if (! empty($source['items'])) {
            return $source['items'];
        }

        $text = $source['goods_name'] ?? '';
        // Only recognize explicit numbered lists. Commas and wrapped lines can belong to one name.
        preg_match_all('/(?:^|\s)(\d{1,2})[.)]\s*(?=[\p{L}]|[0-9][A-Za-z0-9.\/-]*[\p{L}])/u', $text, $matches, PREG_OFFSET_CAPTURE);
        if (count($matches[0]) < 2 || (int) $matches[1][0][0] !== 1) {
            return [['name' => $text]];
        }

        $items = [];
        foreach ($matches[0] as $index => [$marker, $offset]) {
            $start = $offset + strlen($marker);
            $end = $matches[0][$index + 1][1] ?? strlen($text);
            $items[] = ['name' => trim(substr($text, $start, $end - $start))];
        }

        return $items;
    }
}
