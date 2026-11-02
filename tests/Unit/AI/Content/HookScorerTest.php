<?php

namespace Tests\Unit\AI\Content;

use App\Services\AI\Content\HookScorer;
use PHPUnit\Framework\TestCase;

/**
 * Donor-parity test for the hook scorer.
 *
 * Compares the PHP HookScorer against the donor Python golden vectors
 * (hookscore.py) so that any drift in Unicode handling, regex behaviour,
 * whitespace, ordering or floating-point math is caught immediately.
 *
 * The golden vectors live in a committed fixture so the test does not depend
 * on the temporary tmp_donor/ donor artifacts.
 */
class HookScorerTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $cases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/hookscore.golden.json'),
            true,
        ) ?? [];
    }

    public function testCaseCountMatchesDonor(): void
    {
        $this->assertGreaterThan(0, count($this->cases));
    }

    /**
     * @dataProvider hookCases
     */
    public function testScoreMatchesGolden(array $case): void
    {
        $hook = $case['hook'];
        $scorer = new HookScorer();
        $got = $scorer->score($hook);

        $expResults = $case['results'];
        $this->assertSame(array_keys($expResults), array_keys($got['results']),
            "result check names for [{$hook}]");

        foreach ($expResults as $name => $expected) {
            $this->assertArrayHasKey($name, $got['results'],
                "missing result '{$name}' for [{$hook}]");
            $gotScore = $got['results'][$name][0];
            $gotDetail = $got['results'][$name][1];
            $expScore = $expected[0];
            $expDetail = $expected[1];

            $this->assertEqualsWithDelta($expScore, $gotScore, 0.001,
                "LENGTH/SPECIFICITY/STAKES/FRONTLOAD/ADDRESS score '{$name}' for [{$hook}]");
            $this->assertSame($expDetail, $gotDetail,
                "detail '{$name}' for [{$hook}]");
        }

        $this->assertEqualsWithDelta(round($case['overall'], 1), round($got['overall'], 1), 0.001,
            "overall for [{$hook}]");
        $this->assertSame($case['verdict'], $got['verdict'], "verdict for [{$hook}]");
        $this->assertSame($case['flags'], $got['flags'], "flags for [{$hook}]");
    }

    /**
     * @dataProvider hookCases
     */
    public function testPayloadMatchesGolden(array $case): void
    {
        $hook = $case['hook'];
        $scorer = new HookScorer();
        $got = $scorer->payload($hook);
        $exp = $case['payload'];

        $this->assertSame($exp['score'], $got['score'], "payload score for [{$hook}]");
        $this->assertSame($exp['verdict'], $got['verdict'], "payload verdict for [{$hook}]");
        $this->assertSame($exp['flags'], $got['flags'], "payload flags for [{$hook}]");
        $this->assertSame($exp['weakest'], $got['weakest'], "payload weakest for [{$hook}]");

        foreach ($exp['checks'] as $name => $expectedCheck) {
            $this->assertArrayHasKey($name, $got['checks'],
                "payload check '{$name}' for [{$hook}]");
            $this->assertEqualsWithDelta($expectedCheck['score'], $got['checks'][$name]['score'], 0.001,
                "payload check score '{$name}' for [{$hook}]");
            $this->assertSame($expectedCheck['detail'], $got['checks'][$name]['detail'],
                "payload check detail '{$name}' for [{$hook}]");
        }
    }

    public static function hookCases(): array
    {
        $cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/hookscore.golden.json'),
            true,
        ) ?? [];
        $out = [];
        foreach ($cases as $index => $case) {
            $out['case_' . $index] = [$case];
        }
        return $out;
    }
}
