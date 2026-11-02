<?php

namespace App\Services\AI\Content;

/**
 * CaptionLinter - PHP port of the donor caption.py utility.
 *
 * Lints an Instagram caption: renders the visible "feed window" (the ~125
 * characters shown before "... more"), then checks length, first line, hook
 * concreteness, hashtags, tag placement, links, one-ask and emoji density.
 * Output shape matches the donor golden vectors for parity testing.
 */
class CaptionLinter
{
    public const LIMIT = 2200;
    public const TRUNCATE = 125;
    public const HASHTAG_LIMIT = 5;

    private const HASHTAG_RE = '/(?:^|\s)(#[A-Za-z0-9_]+)/';
    private const MENTION_RE = '/(?:^|\s)(@[A-Za-z0-9_.]+)/';
    private const LINK_RE = '/https?:\/\/\\S+|\bwww\.\S+|\b[a-z0-9-]+\.(?:com|co|io|net|org|ai|app)\/\S*/i';
    private const EMOJI_RE = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}\x{FE0F}]/u';
    private const CONCRETE_RE = '/\$\s?\d|\b\d[\d,.]*\b|(?<!^)\b[A-Z][a-z]{2,}\b/um';
    /** @var list<array{0: string, 1: string}> */
    private const ASKS = [
        ['/(?i)\bcomment (?:the word |")?[A-Z0-9]{2,}\b/', 'comment a keyword'],
        ['/(?i)\b(?:dm|message) me\b/', 'DM me'],
        ['/(?i)\bsave (?:this|it)\b/', 'save this'],
        ['/(?i)\bshare (?:this|it)\b/', 'share this'],
        ['/(?i)\bfollow (?:me|for)\b/', 'follow'],
        ['/(?i)\blink in (?:my )?bio\b/', 'link in bio'],
        ['/(?i)\b(?:swipe|tap) (?:through|left|right|for|to)\b/', 'swipe or tap'],
        ['/(?i)\btell me\b|\bwhat would you\b|\bwhich one\b/', 'answer a question'],
    ];

    /** @var list<string> */
    private const FILLER_TAGS = ['#viral', '#fyp', '#explore', '#explorepage', '#foryou', '#foryoupage',
        '#trending', '#instagood', '#love', '#follow', '#like4like', '#reels',
        '#reelsinstagram', '#viralreels', '#instadaily'];



    public function analyse(string $text, int $cut = self::TRUNCATE, array $keywords = []): array
    {
        $text = rtrim($text);
        $stripped = trim($text);
        $chars = mb_strlen($stripped);
        $lines = explode("\n", $stripped);
        $firstLine = $lines[0] !== '' ? trim($lines[0]) : '';

        $tags = $this->findAll(self::HASHTAG_RE, $stripped);
        $mentions = $this->findAll(self::MENTION_RE, $stripped);
        $links = $this->findAll(self::LINK_RE, $stripped);
        $emoji = $this->findAll(self::EMOJI_RE, $stripped);

        $window = $this->visibleWindow($stripped, $cut);
        $truncated = $chars > $cut;

        $asks = [];
        foreach (self::ASKS as [$pattern, $name]) {
            if (preg_match($pattern, $stripped)) {
                $asks[] = $name;
            }
        }
        $filler = array_values(array_filter($tags, fn($t) => in_array(mb_strtolower($t), self::FILLER_TAGS, true)));
        $keywords = array_values(array_filter(array_map('trim', $keywords), fn($k) => $k !== ''));

        $checks = [];

        $this->add($checks, 'LENGTH', $chars > self::LIMIT ? 'FAIL' : 'PASS',
            "$chars / " . self::LIMIT . " characters" . ($chars > self::LIMIT ? ", " . ($chars - self::LIMIT) . " over the limit" : ''));

        if ($firstLine === '') {
            $this->add($checks, 'FIRST LINE', 'FAIL', 'the caption opens on a blank line');
        } elseif (mb_strpos($firstLine, '#') === 0 || mb_strpos($firstLine, '@') === 0) {
            $this->add($checks, 'FIRST LINE', 'FAIL',
                'opens on a hashtag or a mention, which is the one position worth a sentence');
        } elseif (mb_strlen($firstLine) > $cut) {
            $this->add($checks, 'FIRST LINE', 'WARN',
                mb_strlen($firstLine) . " characters, so it gets cut at $cut mid-thought. "
                . 'Fine if the cut is a cliffhanger, bad if it is a subordinate clause');
        } else {
            $this->add($checks, 'FIRST LINE', 'PASS', mb_strlen($firstLine) . ' characters, lands whole');
        }

        $concreteHits = $this->findAll(self::CONCRETE_RE, $window);
        $hasConcrete = count($concreteHits) > 0;
        $this->add($checks, 'HOOK IS CONCRETE', $hasConcrete ? 'PASS' : 'WARN',
            count($concreteHits) . ' number(s) or name(s) in the visible window'
            . ($hasConcrete ? '' : ' - nothing checkable before the tap'));

        if (count($tags) > self::HASHTAG_LIMIT) {
            $this->add($checks, 'HASHTAGS', 'FAIL',
                count($tags) . ' tags, over Instagram\'s cap of ' . self::HASHTAG_LIMIT . '. '
                . 'Tags past the fifth do not count and the block reads as old');
        } elseif (count($tags) === self::HASHTAG_LIMIT && $filler !== []) {
            $this->add($checks, 'HASHTAGS', 'WARN',
                count($tags) . ' tags, at the cap, and ' . count($filler) . ' of them generic. Spend the five on topics');
        } elseif ($filler !== []) {
            $this->add($checks, 'HASHTAGS', 'WARN',
                count($tags) . ' tags, ' . count($filler) . ' of them generic ('
                . implode(', ', array_slice($filler, 0, 3)) . '). Those describe nothing');
        } else {
            $this->add($checks, 'HASHTAGS', 'PASS',
                count($tags) . ' tag(s)' . ($tags !== [] ? ': ' . implode(' ', $tags) : ''));
        }

        if ($tags === []) {
            $this->add($checks, 'TAG PLACEMENT', 'PASS', 'no tags to place');
        } elseif ($this->anyTagInWindow($tags, $window)) {
            $this->add($checks, 'TAG PLACEMENT', 'WARN',
                'a hashtag is inside the visible window, spending feed space on a label');
        } else {
            $this->add($checks, 'TAG PLACEMENT', 'PASS', 'tags are below the fold');
        }

        $this->add($checks, 'LINKS', $links !== [] ? 'WARN' : 'PASS',
            $links !== []
                ? count($links) . ' link(s) in the caption, and captions are not clickable. Move it to the bio or the DM'
                : 'no dead links in the body');

        if (count($asks) === 1) {
            $this->add($checks, 'ONE ASK', 'PASS', 'one call to action: ' . $asks[0]);
        } elseif ($asks === []) {
            $this->add($checks, 'ONE ASK', 'WARN', 'no call to action. Decide what this post is for');
        } else {
            $this->add($checks, 'ONE ASK', 'WARN',
                count($asks) . ' asks (' . implode(', ', $asks) . '). Two asks is the same as none');
        }

        $density = $chars > 0 ? count($emoji) * 100.0 / $chars : 0.0;
        $this->add($checks, 'EMOJI', $density > 4 ? 'WARN' : 'PASS',
            count($emoji) . ' emoji, ' . sprintf('%.1f', $density) . ' per 100 characters'
            . ($density > 4 ? ' - reads as decoration' : ''));

        if ($keywords !== []) {
            $low = mb_strtolower($stripped);
            $windowLow = mb_strtolower($window);
            $found = array_values(array_filter($keywords, fn($k) => mb_strpos($low, mb_strtolower($k)) !== false));
            $missing = array_values(array_filter($keywords, fn($k) => mb_strpos($low, mb_strtolower($k)) === false));
            $inWindow = array_values(array_filter($found, fn($k) => mb_strpos($windowLow, mb_strtolower($k)) !== false));
            $status = $missing === [] ? 'PASS' : ($found !== [] ? 'WARN' : 'FAIL');
            $detail = count($found) . '/' . count($keywords) . ' present';
            if ($found !== []) {
                $detail .= ', ' . count($inWindow) . ' in the visible window';
            }
            if ($missing !== []) {
                $detail .= '. Missing: ' . implode(', ', $missing);
            }
            $this->add($checks, 'SEARCH TERMS', $status, $detail);
        }

        $fails = count(array_filter($checks, fn($c) => $c['status'] === 'FAIL'));
        $warns = count(array_filter($checks, fn($c) => $c['status'] === 'WARN'));
        $verdict = $fails > 0 ? 'FIX' : ($warns > 0 ? 'REVIEW' : 'READY');

        return [
            'characters' => $chars,
            'limit' => self::LIMIT,
            'truncate_at' => $cut,
            'visible' => $window,
            'truncated' => $truncated,
            'first_line_chars' => mb_strlen($firstLine),
            'hashtags' => $tags,
            'mentions' => $mentions,
            'links' => $links,
            'emoji' => count($emoji),
            'asks' => $asks,
            'checks' => $checks,
            'verdict' => $verdict,
        ];
    }

    private function add(array &$checks, string $name, string $status, string $detail): void
    {
        $checks[] = ['check' => $name, 'status' => $status, 'detail' => $detail];
    }

    /** @return list<string> */
    private function findAll(string $pattern, string $text): array
    {
        $m = [];
        if (preg_match_all($pattern, $text, $m) === 0) {
            return [];
        }
        // Donor findall with one capturing group returns the group text.
        if (isset($m[1])) {
            return array_values($m[1]);
        }
        return array_values($m[0]);
    }

    private function anyTagInWindow(array $tags, string $window): bool
    {
        foreach ($tags as $tag) {
            if (preg_match('/(?:^|\s)' . preg_quote($tag, '/') . '\b/', $window) === 1) {
                return true;
            }
        }
        return false;
    }

    public function visibleWindow(string $text, int $cut): string
    {
        $flat = trim($text);
        return mb_strlen($flat) <= $cut ? $flat : mb_substr($flat, 0, $cut);
    }
}
