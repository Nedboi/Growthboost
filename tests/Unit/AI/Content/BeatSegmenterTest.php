<?php

namespace Tests\Unit\AI\Content;

use App\Services\AI\Content\BeatSegmenter;
use PHPUnit\Framework\TestCase;

/**
 * Donor-parity test for the beat segmenter.
 *
 * Compares the PHP BeatSegmenter against the donor Python golden vectors
 * (beats.py) so that any drift in timing math, word counting, regex behaviour,
 * labelling or note wording is caught immediately.
 *
 * The golden vectors live in a committed fixture so the test does not depend
 * on the temporary tmp_donor/ donor artifacts.
 */
class BeatSegmenterTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $cases;

    /** @var BeatSegmenter */
    private BeatSegmenter $segmenter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/beats.golden.json'),
            true,
        ) ?? [];
        $this->segmenter = new BeatSegmenter();
    }

    public function testCaseCountMatchesDonor(): void
    {
        $this->assertGreaterThan(0, count($this->cases));
    }

    /** @dataProvider beatCases */
    public function testAnalyseMatchesGolden(array $case): void
    {
        $input = $case['input'];
        $got = $this->segmenter->analyse(
            $input['text'],
            (float) $input['wpm'],
            $input['target'] !== null ? (float) $input['target'] : null,
        );
        $exp = $case['expected'];

        $scalarFields = ['wpm', 'target', 'total_seconds', 'total_words'];
        foreach ($scalarFields as $field) {
            $this->assertEqualsWithDelta($exp[$field], $got[$field], 0.001,
                "field '{$field}' for case [{$input['text']}]");
        }

        $this->assertSame($exp['notes'], $got['notes'], "notes for case [{$input['text']}]");

        $expBeats = $exp['beats'];
        $gotBeats = $got['beats'];
        $this->assertSame(count($expBeats), count($gotBeats),
            "beat count for case [{$input['text']}]");

        foreach ($expBeats as $index => $expectedBeat) {
            $this->assertArrayHasKey($index, $gotBeats,
                "missing beat index {$index} for case [{$input['text']}]");
            $gotBeat = $gotBeats[$index];
            foreach (['n', 'start', 'dur', 'words', 'concrete', 'text', 'label', 'flags'] as $field) {
                $this->assertArrayHasKey($field, $gotBeat,
                    "missing beat field '{$field}' at index {$index} for case [{$input['text']}]");
                if (is_string($expectedBeat[$field])) {
                    $this->assertSame($expectedBeat[$field], $gotBeat[$field],
                        "beat field '{$field}' at index {$index} for case [{$input['text']}]");
                } elseif (is_array($expectedBeat[$field])) {
                    $this->assertSame($expectedBeat[$field], $gotBeat[$field],
                        "beat field '{$field}' at index {$index} for case [{$input['text']}]");
                } else {
                    $this->assertEqualsWithDelta($expectedBeat[$field], $gotBeat[$field], 0.001,
                        "beat field '{$field}' at index {$index} for case [{$input['text']}]");
                }
            }
        }
    }

    public static function beatCases(): array
    {
        $cases = json_decode(
            file_get_contents(__DIR__ . '/fixtures/beats.golden.json'),
            true,
        ) ?? [];
        $out = [];
        foreach ($cases as $index => $case) {
            $out['case_' . $index] = [$case];
        }
        return $out;
    }
}
