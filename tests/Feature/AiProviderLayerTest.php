<?php

namespace Tests\Feature;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\AiProviderException;
use App\Services\AI\Providers\AiProviderManager;
use App\Workers\AI\ContentWorker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Milestone 2 — AI provider abstraction (mocked; no live API calls).
 *
 * phpunit.xml forces OPENAI_API_KEY empty so no test can ever reach a real
 * provider; every HTTP expectation is Http::fake()'d. No DB usage — the
 * provider layer is pure config + HTTP.
 */
class AiProviderLayerTest extends TestCase
{
    /** @return array<string, mixed> */
    protected function managerConfig(array $overrides = []): array
    {
        return array_merge([
            'default_provider' => 'openai',
            'default_model' => 'gpt-4o-mini',
            'models' => ['text' => 'gpt-4o-mini'],
            'workers' => [],
            'fallback' => [],
            'timeout_seconds' => 5,
            'max_attempts' => 3,
            'retry_backoff_ms' => 0,
        ], $overrides);
    }

    protected function withKey(string $key = 'sk-test-key'): void
    {
        config(['services.openai.key' => $key]);
    }

    /** @return array<string, mixed> */
    protected function openAiSuccessPayload(string $content = 'Hello from mock'): array
    {
        return [
            'id' => 'chatcmpl-test',
            'model' => 'gpt-4o-mini',
            'choices' => [
                ['message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop'],
            ],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
        ];
    }

    public function test_unknown_provider_is_rejected(): void
    {
        $manager = new AiProviderManager($this->managerConfig());

        $this->assertFalse($manager->has('anthropic'));

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessage('Unknown AI provider [anthropic]');
        $manager->provider('anthropic');
    }

    public function test_openai_missing_key_throws_normalized_error(): void
    {
        config(['services.openai.key' => '']);
        $manager = new AiProviderManager($this->managerConfig());

        try {
            $manager->provider('openai')->complete(AiProviderRequest::text('hi', 'gpt-4o-mini'));
            $this->fail('Expected AiProviderException for missing key');
        } catch (AiProviderException $e) {
            $this->assertSame('openai', $e->provider);
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('API key not configured', $e->getMessage());
        }
    }

    public function test_openai_parses_success_content_and_usage(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response($this->openAiSuccessPayload())]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('openai')
            ->complete(AiProviderRequest::text('hi', 'gpt-4o-mini', 100));

        $this->assertSame('Hello from mock', $response->content);
        $this->assertSame('openai', $response->provider);
        $this->assertSame('gpt-4o-mini', $response->model);
        $this->assertSame(20, $response->totalTokens);
        $this->assertSame(12, $response->promptTokens);
        $this->assertSame(8, $response->completionTokens);
        $this->assertSame('stop', $response->finishReason);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.openai.com/v1/chat/completions')
                && $request['model'] === 'gpt-4o-mini'
                && $request['max_tokens'] === 100;
        });
    }

    public function test_transient_429_is_retried_then_succeeds(): void
    {
        $this->withKey();
        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limited']], 429)
                ->push($this->openAiSuccessPayload('recovered'), 200),
        ]);

        $manager = new AiProviderManager($this->managerConfig(['max_attempts' => 2]));

        $response = $manager->attempt(
            fn (AIProviderInterface $p) => $p->complete(AiProviderRequest::text('hi', 'gpt-4o-mini')),
            'openai'
        );

        $this->assertSame('recovered', $response->content);
        Http::assertSentCount(2);
    }

    public function test_non_retryable_400_fails_fast_without_retry(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Invalid request']], 400)]);

        $manager = new AiProviderManager($this->managerConfig(['max_attempts' => 3]));

        try {
            $manager->attempt(
                fn (AIProviderInterface $p) => $p->complete(AiProviderRequest::text('hi', 'gpt-4o-mini')),
                'openai'
            );
            $this->fail('Expected AiProviderException');
        } catch (AiProviderException $e) {
            $this->assertFalse($e->retryable);
            $this->assertSame(400, $e->status);
            $this->assertStringContainsString('Invalid request', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_fallback_is_used_only_when_explicitly_configured(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response('boom', 500)]);

        $operation = fn (AIProviderInterface $p) => $p->complete(AiProviderRequest::text('hi', 'gpt-4o-mini'));

        // No fallback configured → original error surfaces.
        try {
            (new AiProviderManager($this->managerConfig(['max_attempts' => 1])))->attempt($operation, 'openai');
            $this->fail('Expected AiProviderException when no fallback configured');
        } catch (AiProviderException $e) {
            $this->assertSame('openai', $e->provider);
        }

        // Fallback configured → fake provider answers, flagged as fallback.
        $manager = new AiProviderManager($this->managerConfig([
            'max_attempts' => 1,
            'fallback' => ['*' => 'fake'],
        ]));
        $response = $manager->attempt($operation, 'openai');

        $this->assertSame('fake', $response->provider);
        $this->assertTrue($response->isFallback);
    }

    public function test_structured_output_is_decoded(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response($this->openAiSuccessPayload('{"title":"Shoes","price":49.99}'))]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('openai')
            ->completeStructured(
                AiProviderRequest::text('extract', 'gpt-4o-mini'),
                ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'price' => ['type' => 'number']]]
            );

        $this->assertSame(['title' => 'Shoes', 'price' => 49.99], $response->structured);
    }

    public function test_tool_calls_are_normalized_from_vendor_payload(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response([
            'id' => 'chatcmpl-tools',
            'model' => 'gpt-4o-mini',
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'function' => ['name' => 'search_products', 'arguments' => '{"query":"tea","limit":5}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ])]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('openai')
            ->completeWithTools(
                AiProviderRequest::text('find tea', 'gpt-4o-mini'),
                [['type' => 'function', 'function' => ['name' => 'search_products', 'parameters' => ['type' => 'object']]]]
            );

        $this->assertCount(1, $response->toolCalls);
        $this->assertSame('search_products', $response->toolCalls[0]['name']);
        $this->assertSame('call_1', $response->toolCalls[0]['id']);
        $this->assertSame(['query' => 'tea', 'limit' => 5], $response->toolCalls[0]['arguments']);

        Http::assertSent(fn ($request) => isset($request['tools'][0]['function']['name']));
    }

    public function test_per_worker_model_override_is_applied(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response($this->openAiSuccessPayload())]);

        $manager = new AiProviderManager($this->managerConfig([
            'workers' => ['content-worker' => ['model' => 'gpt-4o-mini-override']],
        ]));

        $manager->completeForWorker('content-worker', AiProviderRequest::text('hi', 'gpt-4o-mini'));

        Http::assertSent(fn ($request) => $request['model'] === 'gpt-4o-mini-override');
    }

    public function test_migrated_worker_returns_legacy_envelope(): void
    {
        $this->withKey();
        Http::fake(['api.openai.com/*' => Http::response($this->openAiSuccessPayload('worker content'))]);

        $this->app->instance(
            AiProviderManager::class,
            new AiProviderManager($this->managerConfig(['max_attempts' => 1]))
        );

        $worker = (new \ReflectionClass(ContentWorker::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(ContentWorker::class, 'callAiProvider');
        $method->setAccessible(true);

        $result = $method->invoke($worker, ['provider' => 'openai', 'model' => 'gpt-4o-mini'], 'write a post', 300);

        $this->assertSame('success', $result['status']);
        $this->assertSame('worker content', $result['content']);
        $this->assertSame(20, $result['tokens_used']);
        $this->assertSame('openai', $result['provider']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.openai.com')
            && $request['max_tokens'] === 300);
    }

    public function test_migrated_worker_returns_error_envelope_without_key(): void
    {
        config(['services.openai.key' => '']);
        Http::fake();

        $this->app->instance(
            AiProviderManager::class,
            new AiProviderManager($this->managerConfig(['max_attempts' => 1]))
        );

        $worker = (new \ReflectionClass(ContentWorker::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(ContentWorker::class, 'callAiProvider');
        $method->setAccessible(true);

        $result = $method->invoke($worker, ['provider' => 'openai', 'model' => 'gpt-4o-mini'], 'hi', 100);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('API key not configured', $result['message']);
        Http::assertNothingSent();
    }

    public function test_unregistered_provider_returns_clean_error_to_worker(): void
    {
        // Orchestrator may select anthropic/google; no adapter is registered
        // yet (later milestone) — worker must get a clean error, not a crash.
        config(['services.openai.key' => '']);
        Http::fake();

        $this->app->instance(
            AiProviderManager::class,
            new AiProviderManager($this->managerConfig(['max_attempts' => 1]))
        );

        $worker = (new \ReflectionClass(ContentWorker::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(ContentWorker::class, 'callAiProvider');
        $method->setAccessible(true);

        $result = $method->invoke($worker, ['provider' => 'anthropic', 'model' => 'claude-3-opus'], 'hi', 100);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('Unknown AI provider', $result['message']);
        Http::assertNothingSent();
    }
}