<?php

namespace App\Services\AI\Content;

/**
 * DetectScorer - PHP port of the donor detect.py utility.
 *
 * A five-check panel that scores how machine-written a draft looks:
 * burstiness, specificity, slop density, typographic fingerprint and voice.
 * Every score is a HUMAN score from 0 to 100 (higher = more human) and is
 * computed locally from the text alone. Nothing is uploaded.
 *
 * Output shape matches the donor golden vectors for parity testing:
 *   ['checks' => [NAME => ['score' => float, 'detail' => string], ...],
 *    'human_score' => float, 'verdict' => string]
 */
class DetectScorer
{
    public const CHECKS = ['BURSTINESS', 'SPECIFICITY', 'SLOP DENSITY', 'FINGERPRINT', 'VOICE'];

    private const SENT_RE = '/[^.!?\n]+[.!?]*/';
    private const WORD_RE = "/[A-Za-z\\']+/";
    private const CONTRACTIONS = '/\b\w+\'(?:s|t|re|ve|ll|d|m)\b/i';
    private const PRONOUNS = '/\b(i|me|my|mine|we|us|our|you|your)\b/i';
    private const NUMBERS = '/\b\d[\d,.]*%?\b|\$\d/';
    private const PROPER = '/(?<![.!?]\s)(?<!^)\b[A-Z][a-z]{2,}\b/m';
    private const BULLET_RE = '/^\s*[-*\xE2\x80\xA2]\s+(.+)$/um';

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

    public function score(string $text): array
    {
        $results = [];
        $results['BURSTINESS'] = $this->checkBurstiness($text);
        $results['SPECIFICITY'] = $this->checkSpecificity($text);
        $results['SLOP DENSITY'] = $this->checkSlop($text);
        $results['FINGERPRINT'] = $this->checkFingerprint($text);
        $results['VOICE'] = $this->checkVoice($text);

        $rawScores = [];
        foreach (self::CHECKS as $name) {
            $rawScores[] = (float) $results[$name][0];
        }
        $mean = array_sum($rawScores) / count($rawScores);
        $overall = $mean * 0.6 + min($rawScores) * 0.4;
        $verdict = $overall >= 70.0 && min($rawScores) >= 55.0
            ? 'PASS'
            : ($overall >= 50.0 ? 'REVIEW' : 'FLAGGED');

        $checks = [];
        foreach (self::CHECKS as $name) {
            $checks[$name] = [
                'score' => round((float) $results[$name][0], 1),
                'detail' => $results[$name][1],
            ];
        }

        return [
            'checks' => $checks,
            'human_score' => round((float) $overall, 1),
            'verdict' => $verdict,
        ];
    }

    /** @return list<string> */
    private static function sentences(string $text): array
    {
        $m = [];
        if (preg_match_all(self::SENT_RE, $text, $m) === 0) {
            return [];
        }
        $out = [];
        foreach ($m[0] as $s) {
            $s = trim($s);
            if (count(preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY)) > 2) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        $m = [];
        if (preg_match_all(self::WORD_RE, $text, $m) === 0) {
            return [];
        }
        return $m[0];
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
    public function checkBurstiness(string $text): array
    {
        $lens = array_map(
            fn($s) => count(preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY)),
            $this->sentences($text),
        );
        if (count($lens) < 4) {
            return [50.0, 'too short to judge'];
        }
        $mean = array_sum($lens) / count($lens);
        $variance = array_sum(array_map(fn($l) => ($l - $mean) ** 2, $lens)) / count($lens);
        $cv = $mean ? sqrt($variance) / $mean : 0.0;
        $score = $this->scale($cv, 0.70, 0.22);
        return [(float) $score, sprintf('variation %.2f across %d sentences (want 0.55+)', $cv, count($lens))];
    }

    public function checkSpecificity(string $text): array
    {
        $w = $this->words($text);
        if (count($w) < 25) {
            return [50.0, 'too short to judge'];
        }
        $per100 = 100.0 / count($w);
        $hits = count($this->allMatches(self::NUMBERS, $text))
            + count(array_unique($this->allMatches(self::PROPER, $text)));
        $density = $hits * $per100;
        $score = $this->scale($density, 6.0, 0.5);
        return [(float) $score, sprintf('%d concrete markers, %.1f per 100 words (want 4+)', $hits, $density)];
    }

    public function checkSlop(string $text): array
    {
        $w = $this->words($text);
        if (! $w) {
            return [50.0, 'empty'];
        }
        $hits = 0;
        $found = [];
        $entries = array_merge($this->lex['words'] ?? [], $this->lex['phrases'] ?? []);
        foreach ($entries as $entry) {
            $find = preg_quote((string) $entry['find'], '/');
            $find = str_replace('\ ', '\s+', $find);
            $pattern = '/\b' . $find . '\b/i';
            $n = count($this->allMatches($pattern, $text));
            if ($n) {
                $hits += $n;
                $found[] = (string) $entry['find'];
            }
        }
        $density = $hits * 100.0 / count($w);
        $score = $this->scale($density, 0.0, 4.0);
        $detail = sprintf('%d stock terms, %.1f per 100 words', $hits, $density);
        if ($found) {
            sort($found);
            $detail .= ' (' . implode(', ', array_slice($found, 0, 4));
            if (count($found) > 4) {
                $detail .= ', ...';
            }
            $detail .= ')';
        }
        return [(float) $score, $detail];
    }

    public function checkFingerprint(string $text): array
    {
        $invisible = 0;
        $len = mb_strlen($text);
        for ($i = 0; $i < $len; $i++) {
            if ($this->isFormat(mb_substr($text, $i, 1))) {
                $invisible++;
            }
        }
        $em = substr_count($text, "\xE2\x80\x94");          // U+2014 em dash
        $curly = substr_count($text, "\xE2\x80\x98")        // U+2018
            + substr_count($text, "\xE2\x80\x99")           // U+2019
            + substr_count($text, "\xE2\x80\x9C")           // U+201C
            + substr_count($text, "\xE2\x80\x9D");          // U+201D
        $ellip = substr_count($text, "\xE2\x80\xA6");       // U+2026 ellipsis
        $nbsp = substr_count($text, "\xC2\xA0")             // U+00A0
            + substr_count($text, "\xE2\x80\xAF")           // U+202F
            + substr_count($text, "\xE2\x81\x87");          // U+2007
        $total = $invisible * 4 + $em * 2 + $curly + $ellip + $nbsp;
        $per1k = $total * 1000.0 / max($len, 1);
        $score = $this->scale($per1k, 0.0, 12.0);
        $detail = sprintf(
            '%d invisible, %d em dash, %d curly quote, %d ellipsis, %d hard space',
            $invisible, $em, $curly, $ellip, $nbsp,
        );
        return [(float) $score, $detail];
    }

    public function checkVoice(string $text): array
    {
        $w = $this->words($text);
        if (count($w) < 25) {
            return [50.0, 'too short to judge'];
        }
        $per100 = 100.0 / count($w);
        $contractions = count($this->allMatches(self::CONTRACTIONS, $text)) * $per100;
        $person = count($this->allMatches(self::PRONOUNS, $text)) * $per100;
        $tells = 0;
        $names = [];
        foreach ($this->lex['structures'] ?? [] as $s) {
            $regex = (string) ($s['regex'] ?? '');
            if ($regex === '') {
                continue;
            }
            $n = (int) @preg_match_all('~' . $regex . '~m', $text);
            if (@preg_last_error() !== PREG_NO_ERROR) {
                $n = 0;
            }
            if ($n) {
                $tells += $n;
                $names[] = (string) ($s['id'] ?? '');
            }
        }
        $bullets = [];
        if (preg_match_all(self::BULLET_RE, $text, $bm) !== 0 && $bm !== false) {
            foreach ($bm[1] as $b) {
                $bullets[] = count(preg_split('/\s+/', trim($b), -1, PREG_SPLIT_NO_EMPTY));
            }
        }
        $uniform = count($bullets) >= 3 && $this->pstdev($bullets) < 1.6;
        $score = ($this->scale($contractions, 3.0, 0.0) * 0.35
            + $this->scale($person, 8.0, 1.0) * 0.35
            + $this->clamp(100.0 - $tells * 22) * 0.30);
        if ($uniform) {
            $score -= 12;
            $names[] = 'uniform-bullets';
        }
        $score = $this->clamp($score);
        $detail = sprintf(
            '%.1f contractions, %.1f personal pronouns per 100 words, %d structural tell(s)',
            $contractions, $person, $tells,
        );
        if ($names) {
            $detail .= ' [' . implode(', ', array_slice($names, 0, 4)) . ']';
        }
        return [(float) $score, $detail];
    }

    private function scale(float $value, float $human, float $machine): float
    {
        if ($human == $machine) {
            return 50.0;
        }
        return $this->clamp(($value - $machine) / ($human - $machine) * 100.0);
    }

    private function clamp(float $n): float
    {
        return max(0.0, min(100.0, $n));
    }

    /** @param list<int|float> $values */
    private function pstdev(array $values): float
    {
        if (! $values) {
            return 0.0;
        }
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(fn($v) => ($v - $mean) ** 2, $values)) / count($values);
        return sqrt($variance);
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

