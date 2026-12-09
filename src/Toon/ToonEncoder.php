<?php
declare(strict_types=1);
namespace AudistoMcp\Toon;

/**
 * Encode-only TOON encoder (Token-Oriented Object Notation) – comma delimiter, 2-space indent.
 * Small home-grown port of @toon-format/toon 4.x encoder rules; fuzz-checked in tests/toon_fuzz.php
 * so we don't silently drift from the reference.
 *
 * Expects PHP values like json_decode($json, true): list = array, assoc = object, empty = [].
 */
final class ToonEncoder
{
    private const INDENT = 2;

    public static function encode(mixed $value): string
    {
        $lines = [];
        self::value(self::normalize($value), 0, $lines);
        return implode("\n", $lines);
    }

    // ---- normalization -------------------------------------------------------------------

    private static function normalize(mixed $v): mixed
    {
        if ($v === null || is_bool($v)) return $v;
        if (is_int($v)) return $v;
        if (is_float($v)) return is_finite($v) ? ($v == 0.0 ? 0 : $v) : null;
        if (is_string($v)) return self::utf8($v);
        if ($v instanceof \JsonSerializable) return self::normalize($v->jsonSerialize());
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d\TH:i:s.v\Z');
        if (is_object($v)) $v = get_object_vars($v);
        if (is_array($v)) {
            if (array_is_list($v)) return array_map([self::class, 'normalize'], $v);
            $o = [];
            foreach ($v as $k => $x) $o[self::utf8((string)$k)] = self::normalize($x);
            return $o;
        }
        return null;
    }

    private static function utf8(string $s): string
    {
        if ($s === '' || preg_match('//u', $s)) return $s;
        return mb_convert_encoding($s, 'UTF-8', 'UTF-8');
    }

    // ---- type helpers --------------------------------------------------------------------

    private static function isPrim(mixed $v): bool { return $v === null || is_scalar($v); }
    private static function isArr(mixed $v): bool { return is_array($v) && ($v === [] || array_is_list($v)); }
    private static function isObj(mixed $v): bool { return is_array($v) && $v !== [] && !array_is_list($v); }
    private static function arrOfPrims(array $a): bool { foreach ($a as $x) if (!self::isPrim($x)) return false; return true; }
    private static function arrOfArrs(array $a): bool { foreach ($a as $x) if (!self::isArr($x)) return false; return true; }
    /** In the reference an empty object counts as object; here {} and [] are indistinguishable, see class doc. */
    private static function arrOfObjs(array $a): bool { foreach ($a as $x) if (!self::isObj($x)) return false; return true; }

    // ---- primitives ----------------------------------------------------------------------

    private static function num(int|float $n): string
    {
        if (is_int($n)) return (string)$n;
        $s = json_encode($n, JSON_PRESERVE_ZERO_FRACTION);
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', (string)$s, $m)) return (string)$s;
        $sign = $m[1];
        $int = $m[2];
        $frac = $m[3] ?? '';
        $exp = (int)($m[4] ?? 0);
        $digits = ltrim($int . $frac, '0');
        $lead = strlen($int . $frac) - strlen($digits);      // leading zeros removed
        $n10 = strlen($int) - $lead + $exp;                   // decimal point position
        $digits = rtrim($digits, '0');
        if ($digits === '') return '0';
        $k = strlen($digits);
        if ($k <= $n10 && $n10 <= 21) return $sign . $digits . str_repeat('0', $n10 - $k);
        if (0 < $n10 && $n10 <= 21) return $sign . substr($digits, 0, $n10) . '.' . substr($digits, $n10);
        if (-6 < $n10 && $n10 <= 0) return $sign . '0.' . str_repeat('0', -$n10) . $digits;
        $e = $n10 - 1;
        $mant = $k === 1 ? $digits : $digits[0] . '.' . substr($digits, 1);
        return $sign . $mant . 'e' . ($e < 0 ? '-' : '+') . abs($e);
    }

    private static function escape(string $s): string
    {
        $s = str_replace(['\\', '"', "\n", "\r", "\t"], ['\\\\', '\\"', '\\n', '\\r', '\\t'], $s);
        return preg_replace_callback('/[\x00-\x1F]/', static fn($m) => sprintf('\\u%04x', ord($m[0])), $s);
    }

    private static function safeUnquoted(string $v): bool
    {
        if ($v === '') return false;
        if (preg_match('/^[ \t]|[ \t]$/', $v)) return false;
        if ($v === 'true' || $v === 'false' || $v === 'null') return false;
        if (preg_match('/^[+-]?\d+(?:\.\d+)?(?:e[+-]?\d+)?$/i', $v)) return false;
        if (str_contains($v, ':') || str_contains($v, '"') || str_contains($v, '\\')) return false;
        if (preg_match('/[\[\]{}]/', $v)) return false;
        if (preg_match('/[\x00-\x1F]/', $v)) return false;
        if (str_contains($v, ',')) return false;
        if ($v[0] === '-' || $v[0] === '#') return false;
        return true;
    }

    private static function prim(mixed $v): string
    {
        if ($v === null) return 'null';
        if (is_bool($v)) return $v ? 'true' : 'false';
        if (is_int($v) || is_float($v)) return self::num($v);
        $v = (string)$v;
        return self::safeUnquoted($v) ? $v : '"' . self::escape($v) . '"';
    }

    private static function key(string $k): string
    {
        return preg_match('/^[A-Z_][\w.]*$/i', $k) ? $k : '"' . self::escape($k) . '"';
    }

    private static function joinPrims(array $vals): string { return implode(',', array_map([self::class, 'prim'], $vals)); }

    // ---- headers / tabular ---------------------------------------------------------------

    private static function fieldSeg(array $fields): string
    {
        return implode(',', array_map(fn($f) => self::key((string)$f['name']) . (isset($f['children']) ? '{' . self::fieldSeg($f['children']) . '}' : ''), $fields));
    }

    private static function header(int $len, ?string $key = null, ?array $fields = null, bool $keyed = false): string
    {
        $h = $key !== null ? self::key($key) : '';
        $h .= '[' . $len . ($keyed ? ':' : '') . ']';
        if ($fields !== null) $h .= '{' . self::fieldSeg($fields) . '}';
        return $h . ':';
    }

    /** @return array<int,array{name:string,children?:array}>|null */
    private static function tabularFields(array $rows): ?array
    {
        if (!$rows) return null;
        $firstKeys = array_keys($rows[array_key_first($rows)]);
        if (!$firstKeys) return null;
        foreach ($rows as $row) {
            if (count($row) !== count($firstKeys)) return null;
            foreach ($firstKeys as $k) if (!array_key_exists($k, $row)) return null;
        }
        $nodes = [];
        foreach ($firstKeys as $k) {
            $col = array_map(fn($r) => $r[$k], array_values($rows));
            $n = self::classify((string)$k, $col);
            if ($n === null) return null;
            $nodes[] = $n;
        }
        return $nodes;
    }

    private static function classify(string $name, array $values): ?array
    {
        $allPrim = true;
        foreach ($values as $v) if (!self::isPrim($v)) { $allPrim = false; break; }
        if ($allPrim) return ['name' => $name];
        foreach ($values as $v) if (!self::isObj($v)) return null;
        $children = self::tabularFields($values);
        return $children ? ['name' => $name, 'children' => $children] : null;
    }

    private static function keyedFields(array $obj): ?array
    {
        if (count($obj) < 2) return null;
        foreach ($obj as $v) if (!self::isObj($v)) return null;
        return self::tabularFields(array_values($obj));
    }

    private static function leaves(array $row, array $fields, array &$out): void
    {
        foreach ($fields as $f) {
            $v = $row[$f['name']] ?? ($row[(int)$f['name']] ?? null);
            if (isset($f['children'])) self::leaves($v, $f['children'], $out); else $out[] = $v;
        }
    }

    private static function rowLeaves(array $row, array $fields): array { $o = []; self::leaves($row, $fields, $o); return $o; }

    // ---- encoders ------------------------------------------------------------------------

    private static function ind(int $depth, string $c): string { return str_repeat(' ', self::INDENT * $depth) . $c; }
    private static function item(int $depth, string $c): string { return self::ind($depth, '- ' . $c); }

    private static function value(mixed $v, int $depth, array &$out): void
    {
        if (self::isPrim($v)) {
            $p = self::prim($v);
            if ($p !== '') $out[] = $p;
            return;
        }
        if (self::isArr($v)) { self::arrayLines(null, $v, $depth, $out); return; }
        $kf = self::keyedFields($v);
        if ($kf) { self::keyedObject(null, $v, $kf, $depth, $out); return; }
        self::objectLines($v, $depth, $out);
    }

    private static function objectLines(array $o, int $depth, array &$out): void
    {
        foreach ($o as $k => $v) self::pair((string)$k, $v, $depth, $out);
    }

    private static function pair(string $key, mixed $v, int $depth, array &$out): void
    {
        $ek = self::key($key);
        if (self::isPrim($v)) { $out[] = self::ind($depth, $ek . ': ' . self::prim($v)); return; }
        if (self::isArr($v)) { self::arrayLines($key, $v, $depth, $out); return; }
        $kf = self::keyedFields($v);
        if ($kf) { self::keyedObject($key, $v, $kf, $depth, $out); return; }
        $out[] = self::ind($depth, $ek . ':');
        self::objectLines($v, $depth + 1, $out);
    }

    private static function keyedObject(?string $key, array $o, array $fields, int $depth, array &$out): void
    {
        $out[] = self::ind($depth, self::header(count($o), $key, $fields, true));
        self::keyedRows($o, $fields, $depth + 1, $out);
    }

    private static function keyedRows(array $o, array $fields, int $depth, array &$out): void
    {
        foreach ($o as $k => $v) $out[] = self::ind($depth, self::key((string)$k) . ': ' . self::joinPrims(self::rowLeaves($v, $fields)));
    }

    private static function inline(array $vals, ?string $key): string
    {
        $h = self::header(count($vals), $key);
        return $vals ? $h . ' ' . self::joinPrims($vals) : $h;
    }

    private static function arrayLines(?string $key, array $a, int $depth, array &$out): void
    {
        if (!$a) { $out[] = self::ind($depth, $key !== null ? self::key($key) . ': []' : '[]'); return; }
        if (self::arrOfPrims($a)) { $out[] = self::ind($depth, self::inline($a, $key)); return; }
        if (self::arrOfArrs($a)) {
            $all = true;
            foreach ($a as $x) if (!self::arrOfPrims($x)) { $all = false; break; }
            if ($all) {
                $out[] = self::ind($depth, self::header(count($a), $key));
                foreach ($a as $x) $out[] = self::item($depth + 1, self::inline($x, null));
                return;
            }
        }
        if (self::arrOfObjs($a)) {
            $f = self::tabularFields($a);
            if ($f) {
                $out[] = self::ind($depth, self::header(count($a), $key, $f));
                foreach ($a as $row) $out[] = self::ind($depth + 1, self::joinPrims(self::rowLeaves($row, $f)));
                return;
            }
        }
        $out[] = self::ind($depth, self::header(count($a), $key));
        foreach ($a as $it) self::listItem($it, $depth + 1, $out);
    }

    private static function listItem(mixed $v, int $depth, array &$out): void
    {
        if (self::isPrim($v)) { $out[] = self::item($depth, self::prim($v)); return; }
        if (self::isArr($v)) {
            if (self::arrOfPrims($v)) { $out[] = self::item($depth, self::inline($v, null)); return; }
            $out[] = self::item($depth, self::header(count($v)));
            foreach ($v as $x) self::listItem($x, $depth + 1, $out);
            return;
        }
        self::objectAsItem($v, $depth, $out);
    }

    private static function objectAsItem(array $o, int $depth, array &$out): void
    {
        $firstKey = (string)array_key_first($o);
        $first = $o[array_key_first($o)];
        $rest = array_slice($o, 1, null, true);

        if (self::isArr($first) && $first !== [] && self::arrOfObjs($first)) {
            $f = self::tabularFields($first);
            if ($f) {
                $out[] = self::item($depth, self::header(count($first), $firstKey, $f));
                foreach ($first as $row) $out[] = self::ind($depth + 2, self::joinPrims(self::rowLeaves($row, $f)));
                if ($rest) self::objectLines($rest, $depth + 1, $out);
                return;
            }
        }
        if (self::isObj($first)) {
            $kf = self::keyedFields($first);
            if ($kf) {
                $out[] = self::item($depth, self::header(count($first), $firstKey, $kf, true));
                self::keyedRows($first, $kf, $depth + 2, $out);
                if ($rest) self::objectLines($rest, $depth + 1, $out);
                return;
            }
        }
        $ek = self::key($firstKey);
        if (self::isPrim($first)) {
            $out[] = self::item($depth, $ek . ': ' . self::prim($first));
        } elseif (self::isArr($first)) {
            if (!$first) $out[] = self::item($depth, $ek . ': []');
            elseif (self::arrOfPrims($first)) $out[] = self::item($depth, $ek . self::inline($first, null));
            else {
                $out[] = self::item($depth, $ek . self::header(count($first)));
                foreach ($first as $x) self::listItem($x, $depth + 2, $out);
            }
        } else {
            $out[] = self::item($depth, $ek . ':');
            self::objectLines($first, $depth + 2, $out);
        }
        if ($rest) self::objectLines($rest, $depth + 1, $out);
    }
}
