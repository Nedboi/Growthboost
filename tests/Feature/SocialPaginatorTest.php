<?php

namespace Tests\Feature;

use App\Services\SocialSync\PlatformPaginator;
use App\Workers\AI\SocialContentSyncWorker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// P1
/**
 * Phase 4 — cursor pagination contract (offline, Http::fake).
 *
 * NOTE: Http::fake() stubs stack per-pattern in this Laravel version, so
 * every case uses a distinct host — overlapping substrings (e.g. ttwalk
 * vs walk) would match a prior case's exhausted sequence.
 */
class SocialPaginatorTest extends TestCase
{
    public function test_meta_cursor_walk_to_end(): void
    {
        Http::fake([
            'mwalk.local*' => Http::sequence()
                ->push(['data' => [['id' => 'm1'], ['id' => 'm2']], 'paging' => ['next' => 'https://mwalk.local/next1']])
                ->push(['data' => [['id' => 'm3']], 'paging' => ['next' => 'https://mwalk.local/next2']])
                ->push(['data' => [['id' => 'm4']]]),
        ]);

        $p = new PlatformPaginator();
        $p->setLastFields('id');
        $r = $p->paginateMeta('https://mwalk.local/media', 'tok', 25, 100);

        $this->assertSame(3, $r['pages']);
        $this->assertTrue($r['reached_end']);
        $this->assertSame(['m1', 'm2', 'm3', 'm4'], array_column($r['items'], 'id'));
    }

    public function test_meta_cap_stops_early(): void
    {
        Http::fake([
            'cap.local*' => Http::sequence()
                ->push(['data' => [['id' => 'a'], ['id' => 'b']], 'paging' => ['next' => 'https://cap.local/n']])
                ->push(['data' => [['id' => 'c']]]),
        ]);

        $p = new PlatformPaginator();
        $p->setLastFields('id');
        $r = $p->paginateMeta('https://cap.local/media', 'tok', 25, 2);

        $this->assertCount(2, $r['items']);
    }

    public function test_meta_190_error_taxonomy(): void
    {
        Http::fake(['merr.local*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400)]);

        try {
            (new PlatformPaginator())->paginateMeta('https://merr.local/x', 'tok', 25, 10);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('code=190', $e->getMessage());
        }
    }

    public function test_tiktok_cursor_walk_to_end(): void
    {
        Http::fake([
            'zulutango.local*' => Http::sequence()
                ->push(['data' => ['videos' => [['id' => 'v1'], ['id' => 'v2']], 'has_more' => true, 'cursor' => 2, 'error' => ['code' => 'ok']]])
                ->push(['data' => ['videos' => [['id' => 'v3']], 'has_more' => false, 'cursor' => 3, 'error' => ['code' => 'ok']]]),
        ]);

        $r = (new PlatformPaginator())->paginateTikTok('https://zulutango.local', 'tok', ['id'], 20, 100);

        $this->assertSame(2, $r['pages']);
        $this->assertTrue($r['reached_end']);
        $this->assertSame(3, $r['last_cursor']);
        $this->assertCount(3, $r['items']);
    }

    public function test_tiktok_grant_error_taxonomy(): void
    {
        Http::fake(['terr.local*' => Http::response(['error' => ['code' => 'invalid_grant', 'message' => 'refresh expired']], 401)]);

        try {
            (new PlatformPaginator())->paginateTikTok('https://terr.local', 'tok', ['id'], 20, 10);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('invalid_grant', $e->getMessage());
        }
    }

    public function test_cap_defaults_and_backfill_override(): void
    {
        $m = new \ReflectionMethod(SocialContentSyncWorker::class, 'capFor');
        $m->setAccessible(true);
        $worker = (new \ReflectionClass(SocialContentSyncWorker::class))->newInstanceWithoutConstructor();

        $this->assertSame(25, $m->invoke($worker, 'instagram'));
        $this->assertSame(20, $m->invoke($worker, 'tiktok'));

        SocialContentSyncWorker::setBackfillCap(500);
        $this->assertSame(500, $m->invoke($worker, 'instagram'));

        SocialContentSyncWorker::setBackfillCap(null);
        $this->assertSame(25, $m->invoke($worker, 'instagram'));
    }
}

