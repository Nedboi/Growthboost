<?php

namespace Tests\Unit\AI\Content;

use App\Services\AI\Content\CaptionLinter;
use PHPUnit\Framework\TestCase;

/**
 * Donor-parity test for the caption linter.
 *
 * Compares the PHP CaptionLinter against the donor Python golden vectors
 * (caption.py) so that any drift in Unicode handling, regex behaviour,
 * whitespace, ordering or floating-point math is caught immediately.
 *
 * The golden vectors live in a committed fixture so the test does not depend
 * on the temporary tmp_donor/ donor artifacts.
 */
class CaptionLinterTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $cases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/caption.golden.json'),
            true,
        ) ?? [];
    }

    public function testCaseCountMatchesDonor(): void
    {
        $this->assertGreaterThan(0, count($this->cases));
    }

    /** @dataProvider captionCases */
    public function testAnalyseMatchesGolden(array $case): void
    {
        $input = $case['input'];
        $linter = new CaptionLinter();
        $got = $linter->analyse(
            $input['text'],
            $input['cut'] ?? CaptionLinter::TRUNCATE,
            $input['keywords'] ?? [],
        );

        $exp = $case['expected'];

        $scalarFields = [
            'characters', 'limit', 'truncate_at', 'visible', 'truncated',
            'first_line_chars', 'hashtags', 'mentions', 'links', 'emoji',
            'asks', 'verdict',
        ];
        foreach ($scalarFields as $field) {
            $this->assertSame(
                $exp[$field],
                $got[$field],
                "field '{$field}' for case [{$input['text']}]"
            );
        }

        $expChecks = $exp['checks'];
        $gotChecks = $got['checks'];
        $this->assertSame(count($expChecks), count($gotChecks),
            "check count for case [{$input['text']}]");

        foreach ($expChecks as $index => $expectedCheck) {
            $this->assertArrayHasKey($index, $gotChecks,
                "missing check index {$index} for case [{$input['text']}]");
            $gotCheck = $gotChecks[$index];
            $this->assertSame($expectedCheck['check'], $gotCheck['check'],
                "check name index {$index} for case [{$input['text']}]");
            $this->assertSame($expectedCheck['status'], $gotCheck['status'],
                "check status index {$index} for case [{$input['text']}]");
            $this->assertSame($expectedCheck['detail'], $gotCheck['detail'],
                "check detail index {$index} for case [{$input['text']}]");
        }
    }

    public static function captionCases(): array
    {
        $cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/caption.golden.json'),
            true,
        ) ?? [];
        $out = [];
        foreach ($cases as $index => $case) {
            $out['case_' . $index] = [$case];
        }
        return $out;
    }
}
