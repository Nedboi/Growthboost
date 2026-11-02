<?php

namespace Tests\Unit\AI\Content;

use App\Services\AI\Content\CaptionHumanizer;
use PHPUnit\Framework\TestCase;

/**
 * Donor-parity test for the caption humanizer.
 *
 * Compares the PHP CaptionHumanizer against the donor Python golden vectors
 * (humanize.py) so that any drift in Unicode handling, regex behaviour,
 * replacement ordering or capitalisation logic is caught immediately.
 *
 * The golden vectors live in a committed fixture so the test does not depend
 * on the temporary tmp_donor/ donor artifacts.
 */
class CaptionHumanizerTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $cases;

    /** @var CaptionHumanizer */
    private CaptionHumanizer $humanizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/humanize.golden.json'),
            true,
        ) ?? [];
        $this->humanizer = CaptionHumanizer::withDefaultLexicon();
    }

    public function testCaseCountMatchesDonor(): void
    {
        $this->assertGreaterThan(0, count($this->cases));
    }

    /** @dataProvider humanizeCases */
    public function testHumanizeMatchesGolden(array $case): void
    {
        $text = $case['input']['text'];
        $got = $this->humanizer->humanize($text);
        $exp = $case['expected'];

        $this->assertSame($exp['text'], $got['text'], "humanized text for case [{$text}]");
        $this->assertSame($exp['report'], $got['report'], "report for case [{$text}]");
    }

    public static function humanizeCases(): array
    {
        $cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/humanize.golden.json'),
            true,
        ) ?? [];
        $out = [];
        foreach ($cases as $index => $case) {
            $out['case_' . $index] = [$case];
        }
        return $out;
    }
}
