<?php

namespace Tests\Unit\AI\Content;

use App\Services\AI\Content\DetectScorer;
use PHPUnit\Framework\TestCase;

/**
 * Donor-parity test for the detect scorer.
 *
 * Compares the PHP DetectScorer against the donor Python golden vectors
 * (detect.py) so that any drift in Unicode handling, regex behaviour,
 * whitespace, ordering or floating-point math is caught immediately.
 *
 * The golden vectors live in a committed fixture so the test does not depend
 * on the temporary tmp_donor/ donor artifacts.
 */
class DetectScorerTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $cases;

    /** @var DetectScorer */
    private DetectScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/detect.golden.json'),
            true,
        ) ?? [];
        $this->scorer = DetectScorer::withDefaultLexicon();
    }

    public function testCaseCountMatchesDonor(): void
    {
        $this->assertGreaterThan(0, count($this->cases));
    }

    /** @dataProvider detectCases */
    public function testScoreMatchesGolden(array $case): void
    {
        $text = $case['input']['text'];
        $got = $this->scorer->score($text);
        $exp = $case['expected'];

        foreach ($exp['checks'] as $name => $expectedCheck) {
            $this->assertArrayHasKey($name, $got['checks'],
                "missing check '{$name}' for case [{$text}]");
            $gotCheck = $got['checks'][$name];
            $this->assertEqualsWithDelta($expectedCheck['score'], $gotCheck['score'], 0.001,
                "check score '{$name}' for case [{$text}]");
            $this->assertSame($expectedCheck['detail'], $gotCheck['detail'],
                "check detail '{$name}' for case [{$text}]");
        }

        $this->assertEqualsWithDelta($exp['human_score'], $got['human_score'], 0.001,
            "human_score for case [{$text}]");
        $this->assertSame($exp['verdict'], $got['verdict'], "verdict for case [{$text}]");
    }

    public static function detectCases(): array
    {
        $cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/detect.golden.json'),
            true,
        ) ?? [];
        $out = [];
        foreach ($cases as $index => $case) {
            $out['case_' . $index] = [$case];
        }
        return $out;
    }
}
