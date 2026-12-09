<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Toon\ToonEncoder;

/**
 * Keeps results LLM-friendly: truncates very long strings, trims chunked lists to an output budget
 * and annotates the result with warnings and a hint for the next chunk.
 */
final class Shaper
{
    public static function encode(mixed $data, string $format): string
    {
        if ($format === 'json') {
            return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRETTY_PRINT) ?: '{}';
        }
        return ToonEncoder::encode($data);
    }

    /** Recursively cut strings longer than $max chars. Returns number of truncated strings via $count. */
    public static function truncateStrings(mixed $v, int $max, int &$count): mixed
    {
        if (is_string($v)) {
            if (mb_strlen($v, 'UTF-8') > $max) {
                $count++;
                return mb_substr($v, 0, $max, 'UTF-8') . '… [truncated, ' . mb_strlen($v, 'UTF-8') . ' chars total]';
            }
            return $v;
        }
        if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = self::truncateStrings($x, $max, $count); }
        return $v;
    }

    /**
     * @param array $ctx   ['tool'=>..., 'chunk'=>int|null, 'chunk_size'=>int|null, 'warnings'=>string[]]
     * @return array{text:string,data:mixed,warnings:string[],truncated:bool}
     */
    public static function shape(mixed $data, string $format, int $maxChars, int $maxString, array $ctx = []): array
    {
        $warnings = $ctx['warnings'] ?? [];
        $truncated = false;

        $cut = 0;
        $data = self::truncateStrings($data, $maxString, $cut);
        if ($cut) $warnings[] = "$cut long string value(s) were truncated to $maxString characters.";

        $isChunked = is_array($data) && isset($data['items'], $data['chunk']) && is_array($data['items']) && array_is_list($data['items']);
        $text = self::encode($data, $format);

        if (mb_strlen($text, 'UTF-8') > $maxChars) {
            if ($isChunked && count($data['items']) > 1) {
                $items = $data['items'];
                $lo = 1; $hi = count($items) - 1; $best = 1;
                while ($lo <= $hi) {
                    $mid = intdiv($lo + $hi, 2);
                    $probe = $data; $probe['items'] = array_slice($items, 0, $mid);
                    if (mb_strlen(self::encode($probe, $format), 'UTF-8') <= $maxChars) { $best = $mid; $lo = $mid + 1; } else { $hi = $mid - 1; }
                }
                $data['items'] = array_slice($items, 0, $best);
                $truncated = true;
                $warnings[] = 'Output size limit reached: only the first ' . $best . ' of ' . count($items) . ' items of this chunk are shown. Use a smaller chunk_size, the fields parameter, or filters.';
                $ctx['returned_items'] = $best;
            } else {
                $text = mb_substr($text, 0, $maxChars, 'UTF-8');
                $truncated = true;
                $warnings[] = 'Output exceeded the size limit and was cut off. Narrow the request with fields, filters or a smaller chunk_size.';
            }
        }

        // Pagination hint
        if ($isChunked) {
            $c = $data['chunk'];
            $total = (int)($c['total'] ?? 0);
            $size = (int)($c['size'] ?? 0);
            $page = (int)($c['page'] ?? 0);
            if ($size > 0 && $total > ($page + 1) * $size) {
                $data['_next'] = ['chunk' => $page + 1, 'chunk_size' => $size, 'remaining_chunks' => (int)ceil($total / $size) - $page - 1];
            }
        }
        if ($warnings) $data = is_array($data) && !array_is_list($data) ? $data + ['_warnings' => $warnings] : ['result' => $data, '_warnings' => $warnings];

        if (!$truncated || $isChunked) $text = self::encode($data, $format);
        elseif ($warnings) $text .= "\n\n[WARNING] " . implode(' ', $warnings);

        return ['text' => $text, 'data' => $data, 'warnings' => $warnings, 'truncated' => $truncated];
    }
}
