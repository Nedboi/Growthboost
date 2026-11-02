<?php

namespace App\Services\AI\Content;

/**
 * CaptionHumanizer - PHP port of the donor humanize.py utility.
 *
 * Three passes, in order:
 *   1. INVISIBLE   delete or normalise invisible/format characters.
 *   2. TYPOGRAPHIC em dash -> comma, en dash -> hyphen, curly quotes -> straight,
 *                  ellipsis -> three dots, bullet -> hyphen.
 *   3. LEXICAL     replace the slop lexicon with plain words, preserving
 *                  capitalisation and leaving URLs untouched.
 *
 * Structural tells are reported, never auto-rewritten.
 *
 * Output shape matches the donor golden vectors:
 *   ['text' => string, 'report' => ['invisible' => [...], 'typographic' => [...],
 *    'lexical' => [...], 'structures' => [...]]]
 */
class CaptionHumanizer
{
    private const URL_RE = '~https?://\S+|www\.\S+|\S+@\S+\.\S+~';
    private const SENT_RE = '/[^.!?\n]+[.!?]*/';
    private const EM_DASH = "\xE2\x80\x94";      // U+2014
    private const EN_DASH = "\xE2\x80\x93";      // U+2013

    private array $lex;

    public function __construct(array $lex = [])
    {
        $this->lex = $lex;
    }

    public static function withDefaultLexicon(): self
    {
        $path = __DIR__ . '/../../../../resources/ai-content/slop.json';
        $lex = json_decode(@file_get_contents($path), true) ?? [];
        return new self($lex);
    }

    public function humanize(string $text): array
    {
        $rawForCase = $text;
        [$text, $urls] = $this->protectUrls($text);
        [$text, $inv] = $this->passInvisible($text);
        [$text, $typo] = $this->passTypographic($text);
        [$text, $lexi] = $this->passLexical($text);
        $text = $this->restoreCapitals($rawForCase, $text);
        $text = $this->restoreUrls($text, $urls);

        return [
            'text' => trim($text) . "\n",
            'report' => [
                'invisible' => $inv,
                'typographic' => $typo,
                'lexical' => $lexi,
                'structures' => $this->scanStructures($text),
            ],
        ];
    }

    /** @return array{string, list<int>} */
    private function protectUrls(string $text): array
    {
        $found = [];
        $out = preg_replace_callback(self::URL_RE, function (array $m) use (&$found): string {
            $found[] = $m[0];
            return "\x00URL" . (count($found) - 1) . "\x00";
        }, $text);
        if ($out === null) {
            $out = $text;
        }
        return [$out, $found];
    }

    private function restoreUrls(string $text, array $found): string
    {
        foreach ($found as $i => $url) {
            $text = str_replace("\x00URL" . $i . "\x00", $url, $text);
        }
        return $text;
    }

    /** @return array{string, list<array<string, mixed>>} */
    private function passInvisible(string $text): array
    {
        $hits = [];
        foreach ($this->lex['invisible'] ?? [] as $entry) {
            $cp = $this->parseCp((string) $entry['cp']);
            if (is_array($cp)) {
                $pattern = '/' . preg_quote(mb_chr($cp[0]), '/') . '-' . preg_quote(mb_chr($cp[1]), '/') . '/u';
            } else {
                $pattern = '/' . preg_quote(mb_chr($cp), '/') . '/u';
            }
            $n = count($this->allMatches($pattern, $text));
            if ($n) {
                $hits[] = [
                    'name' => (string) $entry['cp'] . ' ' . (string) $entry['name'],
                    'count' => $n,
                    'action' => (string) $entry['action'],
                ];
                $replacement = (string) $entry['action'] === 'delete' ? '' : ' ';
                $text = preg_replace($pattern, $replacement, $text) ?? $text;
            }
        }
        $stray = [];
        $len = mb_strlen($text);
        for ($i = 0; $i < $len; $i++) {
            if ($this->isFormat(mb_substr($text, $i, 1))) {
                $stray[] = mb_substr($text, $i, 1);
            }
        }
        if ($stray) {
            $hits[] = [
                'name' => 'other invisible format chars',
                'count' => count($stray),
                'action' => 'delete',
            ];
            $text = implode('', array_filter(str_split($text), fn($c) => !$this->isFormat($c)));
        }
        return [$text, $hits];
    }
    /** @return array{string, list<array<string, mixed>>} */
    private function passTypographic(string $text): array
    {
        $hits = [];
        foreach ($this->lex['typographic'] ?? [] as $entry) {
            $ch = (string) $entry['from'];
            $n = substr_count($text, $ch);
            if (! $n) {
                continue;
            }
            $hits[] = [
                'name' => $ch . ' ' . (string) $entry['name'],
                'count' => $n,
                'to' => (string) ((trim((string) $entry['to']) !== '') ? $entry['to'] : '(space)'),
            ];
            if ($ch === self::EM_DASH) {
                $text = preg_replace('/\s*—\s*/', ', ', $text) ?? $text;
            } elseif ($ch === self::EN_DASH) {
                $text = preg_replace('/\s*–\s*(?=\d)/', '-', $text) ?? $text;      // 5–10 -> 5-10
                $text = preg_replace('/\s+–\s+/', ', ', $text) ?? $text;            // used as em dash
                $text = str_replace('–', '-', $text);
            } else {
                $text = str_replace($ch, (string) $entry['to'], $text);
            }
        }
        $text = preg_replace('/,\s*([,.;:!?])/', '$1', $text) ?? $text;   // comma before punct
        $text = preg_replace("/,\s*\n/", "\n", $text) ?? $text;
        return [$text, $hits];
    }

    private static function matchCase(string $src, string $repl): string
    {
        if (! $repl) {
            return $repl;
        }
        if ($src !== '' && strtoupper($src) === $src && strlen($src) > 1) {
            return strtoupper($repl);
        }
        if ($src !== '' && strtoupper($src[0]) === $src[0]) {
            return strtoupper($repl[0]) . substr($repl, 1);
        }
        return $repl;
    }

    /** @return array{string, list<array<string, mixed>>} */
    private function passLexical(string $text): array
    {
        $hits = [];
        $entries = array_merge($this->lex['phrases'] ?? [], $this->lex['words'] ?? []);
        usort($entries, fn($a, $b) => strlen((string) $b['find']) <=> strlen((string) $a['find']));
        foreach ($entries as $entry) {
            $find = (string) $entry['find'];
            $pattern = '/\b' . preg_quote($find, '/') . '\b/i';
            $pattern = str_replace('\\ ', '\\s+', $pattern);
            $found = $this->allMatches($pattern, $text);
            if (! $found) {
                continue;
            }
            $hits[] = [
                'find' => $find,
                'replace' => (string) (($entry['replace'] ?? '') !== '' ? $entry['replace'] : '(deleted)'),
                'count' => count($found),
                'family' => (string) $entry['family'],
            ];
            $text = preg_replace_callback($pattern, function (array $m) use ($entry): string {
                return self::matchCase($m[0], (string) $entry['replace']);
            }, $text) ?? $text;
        }
        // Clean up after deletions.
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace("/(?m)^[ \t]*(?:[,.;:]+[ \t]*)+/", '', $text) ?? $text;
        $text = preg_replace("/(?m)^[ \t](?=\S)/", '', $text) ?? $text;   // one space left by a deletion
        $text = preg_replace('/\s+([,.;:!?])/', '$1', $text) ?? $text;
        $text = preg_replace('/,\s*([,.;:!?])/', '$1', $text) ?? $text;
        $text = str_replace("...", "\x00ELL\x00", $text);                   // protect real ellipses
        $text = preg_replace('/\.\s*\.+/', '.', $text) ?? $text;
        $text = preg_replace('/([!?])\s*\./', '$1', $text) ?? $text;
        $text = str_replace("\x00ELL\x00", "...", $text);
        $text = preg_replace("/(?m)^[ \t]+$/", '', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        // Promote a comma-splice after a connective to a full stop.
        $text = preg_replace_callback('/,\s*(also|so|still|basically|in the end)\s*,\s*/',
            function (array $m): string {
                return '. ' . strtoupper($m[1][0]) . substr($m[1], 1) . ', ';
            }, $text) ?? $text;
        return [$text, $hits];
    }

    public function restoreCapitals(string $original, string $text): string
    {
        $m = [];
        if (preg_match_all('/(?:^|[.!?]\s+|\n)\s*([A-Za-z])/', $original, $m) === 0) {
            return $text;
        }
        $starts = $m[1];
        $upper = 0;
        foreach ($starts as $c) {
            if (ctype_upper($c)) {
                $upper++;
            }
        }
        if (! $starts || $upper * 2 < count($starts)) {
            return $text;
        }
        return preg_replace_callback(
            '/(?:^|(?<=[.!?] )|(?<=[.!?]\n)|(?<=\n))\s*([a-z])/',
            function (array $m): string {
                return substr($m[0], 0, -1) . strtoupper($m[1]);
            },
            $text,
        ) ?? $text;
    }

    /** @return list<array<string, mixed>> */
    public function scanStructures(string $text): array
    {
        $flags = [];
        foreach ($this->lex['structures'] ?? [] as $s) {
            $regex = (string) ($s['regex'] ?? '');
            if ($regex === '') {
                continue;
            }
            $pm = [];
            $n = @preg_match_all('~' . $regex . '~m', $text, $pm);
            if ($n === false || $n === 0) {
                continue;
            }
            $flags[] = [
                'name' => (string) ($s['name'] ?? ''),
                'count' => $n,
                'fix' => (string) ($s['fix'] ?? ''),
            ];
        }
        // Sentence-length uniformity is structural too.
        $lens = [];
        $sm = [];
        if (preg_match_all(self::SENT_RE, $text, $sm) !== 0 && $sm !== false) {
            foreach ($sm[0] as $s) {
                $s = trim($s);
                $c = count(preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY));
                if ($c > 2) {
                    $lens[] = $c;
                }
            }
        }
        if (count($lens) >= 4) {
            $mean = array_sum($lens) / count($lens);
            $variance = array_sum(array_map(fn($n) => ($n - $mean) ** 2, $lens)) / count($lens);
            $cv = $mean ? sqrt($variance) / $mean : 0.0;
            if ($cv < 0.35) {
                $flags[] = [
                    'name' => sprintf('Uniform sentence length (variation %.2f)', $cv),
                    'count' => count($lens),
                    'fix' => 'Break one sentence in half. Let another run long. Machines write even.',
                ];
            }
        }
        return $flags;
    }

    private function parseCp(string $spec)
    {
        if (str_contains($spec, '-')) {
            [$a, $b] = explode('-', $spec, 2);
            return [(int) substr($a, 2, 16), (int) substr($b, 2, 16)];
        }
        return (int) substr($spec, 2, 16);
    }

    /** @return list<string> */
    private static function allMatches(string $pattern, string $text): array
    {
        $m = [];
        if (@preg_match_all($pattern, $text, $m) === 0 || $m === false) {
            return [];
        }
        return $m[0] ?? [];
    }

    private function isFormat(string $ch): bool
    {
        if (function_exists('\IntlChar::charType')) {
            return \IntlChar::charType($ch) === \IntlChar::CHAR_CATEGORY_FORMAT;
        }
        $cp = ord($ch[0]);
        $cf = [0xAD, 0x200B, 0x200C, 0x200D, 0x200E, 0x200F, 0x202A, 0x202B, 0x202C, 0x202D,
            0x202E, 0x2060, 0x2061, 0x2062, 0x2063, 0x2064, 0x2066, 0x2067, 0x2068, 0x2069,
            0x206A, 0x206B, 0x206C, 0x206D, 0x206E, 0x206F, 0xFEFF];
        return in_array($cp, $cf, true);
    }
}

