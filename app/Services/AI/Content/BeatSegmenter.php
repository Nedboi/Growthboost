<?php

namespace App\Services\AI\Content;

/**
 * BeatSegmenter - PHP port of the donor beats.py utility.
 *
 * Turns a Reel script into a timed beat sheet: one line is one beat (unless a
 * line is too long, then it is split at sentence ends), each beat is timed from
 * word count at a words-per-minute rate, and the four things that kill a Reel
 * are flagged: a hook past 3s, a beat past 4s, a run of abstract beats, and a
 * length that misses the target.
 *
 * Output shape matches the donor golden vectors:
 *   ['wpm' => float, 'target' => float|null, 'total_seconds' => float,
 *    'total_words' => int, 'beats' => [['n','start','dur','words','text',
 *    'concrete','label','flags'], ...], 'notes' => [string, ...]]
 */
class BeatSegmenter
{
    private const WORD_RE = "/[A-Za-z0-9$'\xE2\x80\x99-]+/";
    private const SENT_RE = '/[^.!?]+[.!?]*/';
    private const CONCRETE_RE = '/\$\s?\d|\b\d[\d,.]*\b|(?<!^)\b[A-Z][a-z]{2,}\b/m';

    private const STOPWORDS = [
        'the','a','an','and','or','but','if','of','to','in','on','for',
        'with','that','this','it','is','are','was','were','be','been',
        'you','your','i','my','me','we','our','they','them','he','she',
        'so','just','not','no','do','did','does','have','has','had',
        'will','can','at','as','by','from','out','up','off','one','all',
    ];

    private const HOOK_WINDOW = 3.0;
    private const MAX_BEAT = 4.0;
    private const ABSTRACT_RUN = 3;

    /** @return array{string, list<array<string, mixed>>} */
    private static function splitWords(string $text): array
    {
        $clean = preg_replace('/(?<=\d),(?=\d)/', '', $text);
        $m = [];
        if (preg_match_all(self::WORD_RE, $clean, $m) === 0) {
            return [];
        }
        return $m[0];
    }

    /** @return list<string> */
    private static function splitBeats(string $raw, float $wps): array
    {
        $beats = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if (! $line) {
                continue;
            }
            if (count(self::splitWords($line)) / $wps <= self::MAX_BEAT * 1.5) {
                $beats[] = $line;
                continue;
            }
            $parts = [];
            $pm = [];
            if (preg_match_all(self::SENT_RE, $line, $pm) !== 0 && $pm !== false) {
                foreach ($pm[0] as $p) {
                    $p = trim($p);
                    if ($p) {
                        $parts[] = $p;
                    }
                }
            }
            $buf = '';
            foreach ($parts as $part) {
                $candidate = trim(($buf === '' ? '' : $buf . ' ') . $part);
                if ($buf !== '' && count(self::splitWords($candidate)) / $wps > self::MAX_BEAT) {
                    $beats[] = $buf;
                    $buf = $part;
                } else {
                    $buf = $candidate;
                }
            }
            if ($buf !== '') {
                $beats[] = $buf;
            }
        }
        return $beats;
    }

    /** @return list<array<string, mixed>> */
    private static function concreteCounts(array $beats): array
    {
        $out = [];
        foreach ($beats as $text) {
            $m = [];
            $n = @preg_match_all(self::CONCRETE_RE, $text, $m);
            $out[] = $n === false ? 0 : (int) $n;
        }
        return $out;
    }
    public function analyse(string $raw, float $wpm = 165.0, ?float $target = null): ?array
    {
        $wps = $wpm / 60.0;
        $beats = self::splitBeats($raw, $wps);
        if (! $beats) {
            return null;
        }

        $concrete = self::concreteCounts($beats);
        $rows = [];
        $clock = 0.0;
        foreach ($beats as $i => $text) {
            $n = count(self::splitWords($text));
            $dur = $n / $wps;
            $rows[] = [
                'n' => $i + 1,
                'start' => round($clock, 2),
                'dur' => round($dur, 2),
                'words' => $n,
                'text' => $text,
                'concrete' => $concrete[$i],
                'label' => '',
                'flags' => [],
            ];
            $clock += $dur;
        }
        $total = $clock;

        // Label the structural positions a Reel is actually built around.
        foreach ($rows as &$r) {
            if ($r['n'] === 1 || $r['start'] + $r['dur'] <= self::HOOK_WINDOW) {
                $r['label'] = 'HOOK';
            }
        }
        unset($r);
        $last = &$rows[count($rows) - 1];
        $last['label'] = $last['label'] !== 'HOOK' ? 'CTA' : 'HOOK/CTA';
        unset($last);
        $half = $total / 2.0;
        foreach ($rows as &$r) {
            if ($r['label'] === '' && $r['start'] <= $half && $half < $r['start'] + $r['dur']) {
                $r['label'] = 'MID';
            }
        }
        unset($r);

        $notes = [];
        if ($rows[0]['dur'] > self::HOOK_WINDOW) {
            $rows[0]['flags'][] = sprintf('hook runs %.1fs, past the %ds mark', $rows[0]['dur'], (int) self::HOOK_WINDOW);
            $notes[] = sprintf('Beat 1 takes %.1fs to say. Cut it to %d words or fewer, or the hook lands after the decision has been made.',
                $rows[0]['dur'], (int) (self::HOOK_WINDOW * $wps));
        }
        if ($rows[0]['concrete'] === 0) {
            $notes[] = 'Beat 1 has no number and no name in it. Hooks without something checkable are the ones that get scrolled.';
        }
        $longBeats = [];
        foreach ($rows as $i => &$r) {
            if ($r['dur'] > self::MAX_BEAT) {
                $r['flags'][] = sprintf('%.1fs on one beat', $r['dur']);
                $longBeats[] = $r['n'];
            }
        }
        unset($r);
        if ($longBeats) {
            $notes[] = sprintf('Beat(s) %s run past %ds. Either split the line or change what is on screen inside it. A static frame is where people leave.',
                implode(', ', array_map('strval', $longBeats)), (int) self::MAX_BEAT);
        }

        $run = 0;
        $start = null;
        foreach ($rows as $r) {
            if ($r['concrete'] === 0) {
                $run++;
                $start = $start !== null ? $start : $r['n'];
                if ($run === self::ABSTRACT_RUN) {
                    $notes[] = sprintf('Beats %d-%d have nothing concrete in them. Put a number, a name or a price in one of them.', $start, $r['n']);
                }
            } else {
                $run = 0;
                $start = null;
            }
        }

        // Does the last line hand you back to the first one?
        $first = array_filter(self::splitWords($rows[0]['text']), fn($w) => ! in_array(strtolower($w), self::STOPWORDS, true));
        $first = array_flip(array_map('strtolower', $first));
        $lastSet = array_filter(self::splitWords($rows[count($rows) - 1]['text']), fn($w) => ! in_array(strtolower($w), self::STOPWORDS, true));
        $lastSet = array_flip(array_map('strtolower', $lastSet));
        $common = array_keys(array_intersect_key($first, $lastSet));
        sort($common);
        $loop = array_map(fn($w) => $this->pretty($w), array_slice($common, 0, 3));
        if ($loop) {
            $notes[] = sprintf('Loops: the last beat repeats "%s" from the hook. Second watches are free reach.', implode(', ', $loop));
        } else {
            $notes[] = 'No loop. The last beat shares no word with the hook, so the video ends flat. Echoing one word from beat 1 is the cheapest replay you get.';
        }

        if ($target !== null) {
            $delta = $total - $target;
            if (abs($delta) <= $target * 0.1) {
                $notes[] = sprintf('Length is on target (%.1fs against %ds).', $total, (int) $target);
            } elseif ($delta > 0) {
                $notes[] = sprintf('%.1fs over target. Cut about %d words.', $delta, (int) ($delta * $wps));
            } else {
                $notes[] = sprintf('%.1fs under target. Either add %d words or shoot it short. Short is usually right.', -$delta, (int) (-$delta * $wps));
            }
        }

        return [
            'wpm' => $wpm,
            'target' => $target,
            'total_seconds' => round($total, 2),
            'total_words' => array_sum(array_column($rows, 'words')),
            'beats' => $rows,
            'notes' => $notes,
        ];
    }

    private function pretty(string $token): string
    {
        return preg_replace('/(\d)(?=(\d{3})+$)/', '$1,', $token);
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

}

