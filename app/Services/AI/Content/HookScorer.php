<?php

namespace App\Services\AI\Content;

/**
 * HookScorer - PHP port of the donor hookscore.py utility.
 *
 * Scores the first line of a Reel on the five properties strong hooks share
 * (length, specificity, stakes, frontloading, address) and returns a 0-100
 * overall score plus a verdict. Output shape matches the donor golden vectors
 * so parity tests can compare directly.
 */
class HookScorer
{
    public const CHECKS = ['LENGTH', 'SPECIFICITY', 'STAKES', 'FRONTLOAD', 'ADDRESS'];

    private const WORD_RE = '/[A-Za-z0-9$%\'\x{2019}-]+/u';
    private const NUMBER_RE = '/\$\s?\d[\d,]*(?:\.\d+)?|\b\d[\d,]*(?:\.\d+)?\s?(?:%|k\b|x\b|hrs?\b|hours?\b|mins?\b|minutes?\b|days?\b|weeks?\b|months?\b|years?\b)?/iu';
    private const PROPER_RE = '/(?<!^)\b[A-Z][a-z]{2,}\b/u';
    private const HASHTAG_RE = '/(?:^|\s)#\w+/';
    private const EMOJI_RE = '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u';

    /** @var list<string> */
    private const SPOKEN_NUMBERS = ['zero','two','three','four','five','six','seven','eight','nine','ten','eleven','twelve','fifteen','twenty','thirty','forty','fifty','sixty','seventy','eighty','ninety','hundred','thousand','million','billion','dozen','half','twice','triple'];

    /** @var list<string> */
    private const MONEY_WORDS = ['dollars','dollar','bucks','grand','percent','cents','millionaire','billionaire','revenue','profit','salary','rent'];

    /** @var list<string> */
    private const STAKES = ['stop','never','wrong','mistake','mistakes','lost','lose','losing','cost','costs','broke','broken','failed','failure','fail','nobody','no','not',"don't",'dont',"doesn't","didn't","can't","won't",'quit','quitting','fired','deleted','delete','killed','kills','kill','replaced','replaces','cut','beat','free','paid','charged','hired','saved','first','banned','illegal','worst','hate','hated','wasted','waste','scam','lie','lied','lying','truth','secret','hidden','stole','stolen','before','until','instead','but','except','unless','problem','risk','danger','warning','regret','wish','should',"shouldn't",'still','already','only','without','versus','vs','actually'];



    /** @var list<string> */
    private const WEAK_OPENERS = ['so','ok','okay','hey','hi','hello','guys','yo','alright','welcome','today','basically','honestly','look','listen','um','just','let','lets',"let's",'i wanted','i want','one of','have you','did you','do you','are you','in this','in today','the thing','a lot','there is','there are','this is','it is','as a','when it',"if you've",'you know'];

    /** @var list<string> */
    private const IMPERATIVES = ['stop','steal','copy','delete','try','watch','read','save','use','build','make','write','send','take','start','quit','never','always',"don't",'dont','do','put','run','check'];


    /** @var list<array{0: string, 1: string}> */
    private const DEALBREAKERS = [
        ['/^(?:\s*)(?:stop scrolling|don[\x27’]?t scroll)/i',
            'Opens with "stop scrolling". Asking for attention proves you have not earned it.'],
        ['/\b(?:in (?:this|today[\x27’]?s) (?:video|reel)|i[\x27’]?m going to show you|i[\x27’]?ll show you how)\b/i',
            'Video preamble. Delete it and open on the payoff.'],
        ['/^(?:\s*)(?:hey |hi |what[\x27’]s up |welcome )/i',
            'Greeting. Nobody came to the feed to be greeted.'],
        [self::HASHTAG_RE,
            'Hashtag in the hook. Hashtags belong at the bottom of the caption, if anywhere.'],
        [self::EMOJI_RE,
            'Emoji in the hook. On-screen text at hook size has room for words or for an emoji, not both.'],
    ];


    public function score(string $hook): array
    {
        $results = [
            'LENGTH' => $this->checkLength($hook),
            'SPECIFICITY' => $this->checkSpecificity($hook),
            'STAKES' => $this->checkStakes($hook),
            'FRONTLOAD' => $this->checkFrontload($hook),
            'ADDRESS' => $this->checkAddress($hook),
        ];

        $flags = [];
        foreach (self::DEALBREAKERS as [$pattern, $msg]) {
            if (preg_match($pattern, $hook)) {
                $flags[] = $msg;
            }
        }

        $scores = [];
        foreach (self::CHECKS as $name) {
            $scores[] = $results[$name][0];
        }

        $overall = array_sum($scores) / count($scores) * 0.6 + min($scores) * 0.4 - count($flags) * 15;
        $overall = $this->clamp($overall);
        $minScore = min($scores);
        $verdict = $overall >= 70 && $minScore >= 55 && $flags === []
            ? 'STRONG'
            : ($overall >= 50 ? 'OK' : 'WEAK');

        return [
            'results' => $results,
            'overall' => $overall,
            'verdict' => $verdict,
            'flags' => $flags,
        ];
    }

    public function payload(string $hook): array
    {
        $run = $this->score($hook);
        $results = $run['results'];
        $checks = [];
        foreach ($results as $name => [$score, $detail]) {

        $checks[$name] = ['score' => round($score, 1), 'detail' => $detail];
        }
        $weakest = self::CHECKS[0];
        $weakestScore = $results[$weakest][0];
        foreach (self::CHECKS as $name) {
            if ($results[$name][0] < $weakestScore) {
                $weakest = $name;
                $weakestScore = $results[$name][0];
            }
        }

        return [
            'checks' => $checks,
            'weakest' => $weakest,
            'flags' => $run['flags'],
            'score' => round($run['overall'], 1),
            'verdict' => $run['verdict'],
        ];
    }

    private function checkLength(string $text): array
    {
        $w = $this->words($text);
        $n = count($w);
        $secs = $n / 2.75;
        $chars = strlen(trim($text));
        if ($n >= 5 && $n <= 12) {
            $score = 100.0;
        } elseif ($n < 5) {
            $score = $this->clamp(100 - (5 - $n) * 20);
        } else {
            $score = $this->clamp(100 - ($n - 12) * 11);
        }
        if ($chars > 60) {
            $score -= 12;
        }
        return [$this->clamp($score), sprintf('%d words, %d chars, ~%.1fs spoken (want 5-12 words)', $n, $chars, $secs)];
    }

    private function checkSpecificity(string $text): array
    {
        $nums = [];
        if (preg_match_all(self::NUMBER_RE, $text, $m)) {
            $nums = array_map('trim', $m[0]);
            $nums = array_values(array_filter($nums, fn($n) => $n !== ''));
        }
        $propers = [];
        if (preg_match_all(self::PROPER_RE, $text, $p)) {
            $propers = array_values(array_unique($p[0]));
        }
        $low = array_map(fn($w) => mb_strtolower(trim($w, "\x27’")), $this->words($text));
        $spoken = array_values(array_filter($low, fn($w) => in_array($w, self::SPOKEN_NUMBERS, true) || in_array($w, self::MONEY_WORDS, true)));
        $hits = count($nums) + count($propers) + count($spoken);
        $score = $hits === 0 ? 15.0 : $this->clamp(45 + $hits * 30);
        $found = array_merge(array_slice($nums, 0, 2), array_slice($propers, 0, 2), array_slice($spoken, 0, 2));
        $foundStr = $found === [] ? '' : ': ' . implode(', ', $found);
        return [$score, sprintf('%d concrete marker(s)%s', $hits, $foundStr === '' ? ' - no number, no name, nothing checkable' : $foundStr)];
    }

    private function checkStakes(string $text): array
    {
        $w = array_map(fn($x) => mb_strtolower(trim($x, "\x27’")), $this->words($text));
        $hits = array_values(array_filter($w, fn($x) => in_array($x, self::STAKES, true)));
        $markers = array_values(array_unique($hits));
        sort($markers);
        if (preg_match('/\$\s?\d/', $text)) {
            $markers[] = 'a price';
        }

        $n = count($markers);
        $score = $n === 0 ? 20.0 : ($n === 1 ? 70.0 : 100.0);
        $detail = $markers === []
            ? sprintf('%d tension marker(s) - nothing is at stake in this line', $n)
            : sprintf('%d tension marker(s): %s', $n, implode(', ', array_slice($markers, 0, 4)));
        return [$this->clamp($score), $detail];
    }

    private function checkFrontload(string $text): array
    {
        $w = $this->words($text);
        if ($w === []) {
            return [0.0, 'empty'];
        }
        $low = array_map(fn($x) => mb_strtolower(trim($x, "\x27’")), $w);
        $opener = implode(' ', array_slice($low, 0, 2));
        $penalty = 0;
        $hitOpener = null;
        foreach (self::WEAK_OPENERS as $weak) {
            if (mb_strpos($opener, $weak) === 0 || $low[0] === $weak) {
                $penalty = 30;
                $hitOpener = $weak;
                break;
            }
        }
        $payload = null;
        foreach ($low as $i => $token) {
            if ($token !== '' && (
                in_array($token, self::STAKES, true)
                || in_array($token, self::SPOKEN_NUMBERS, true)
                || in_array($token, self::MONEY_WORDS, true)
                || (preg_match(self::NUMBER_RE, $w[$i]) === 1)
                || ($i !== 0 && preg_match(self::PROPER_RE, $w[$i]) === 1)
            )) {
                $payload = $i;
                break;
            }
        }
        if ($payload === null) {
            $base = 30.0;
            $where = 'no payload word anywhere in the line';
        } elseif ($payload <= 3) {
            $base = 100.0;
            $where = sprintf('payload at word %d', $payload + 1);
        } elseif ($payload <= 6) {
            $base = 70.0;
            $where = sprintf('payload at word %d, could move forward', $payload + 1);
        } else {
            $base = 40.0;
            $where = sprintf('payload at word %d, too late', $payload + 1);
        }
        $detail = $where . ($hitOpener !== null ? sprintf('; weak opener "%s"', $hitOpener) : '');
        return [$this->clamp($base - $penalty), $detail];
    }

    private function checkAddress(string $text): array
    {
        $low = mb_strtolower($text);
        $w = array_map(fn($x) => mb_strtolower(trim($x, "\x27’")), $this->words($text));
        if (preg_match('/\b(you|your|you\'re|youre|yourself)\b/', $low) === 1) {
            return [100.0, 'speaks to the viewer'];
        }
        if ($w !== [] && in_array($w[0], self::IMPERATIVES, true)) {
            return [90.0, sprintf('imperative opener ("%s")', $w[0])];
        }
        if (preg_match('/\b(i|my|me|we|our)\b/', $low) === 1) {
            return [70.0, 'first person, no viewer named'];
        }
        return [35.0, 'third person, nobody in the room'];
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $normalized = preg_replace('/(?<=\d),(?=\d)/', '', $text);
        $matches = [];
        preg_match_all(self::WORD_RE, $normalized, $matches);
        return $matches[0] ?? [];
    }

    private function clamp(float $n): float
    {
        return max(0.0, min(100.0, $n));
    }
}
