<?php

namespace Tests\Feature;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\AiProviderException;
use App\Services\AI\Providers\AiProviderManager;
use App\Services\AI\Providers\DeepSeekProvider;
use App\Services\AI\Providers\KimiProvider;
use App\Services\AI\Providers\QwenProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Chinese LLM provider adapters (Milestone 2).
 *
 * DeepSeek, Qwen (DashScope compatible-mode), Kimi (Moonshot) — all
 * OpenAI-compatible chat completions. Mocked; no live API calls.
 */
class ChineseAiProvidersTest extends TestCase
{
    /** @return array<string, mixed> */
    protected function managerConfig(array $overrides = []): array
    {
        return array_merge([
            'default_provider' => 'deepseek',
            'default_model' => 'deepseek-chat',
            'models' => ['text' => 'deepseek-chat'],
            'workers' => [],
            'fallback' => [],
            'timeout_seconds' => 5,
            'max_attempts' => 3,
            'retry_backoff_ms' => 0,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    protected function chatPayload(string $content = 'Hello from mock', string $model = 'deepseek-chat'): array
    {
        return [
            'id' => 'chatcmpl-test',
            'model' => $model,
            'choices' => [
                ['message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop'],
            ],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
        ];
    }

    public function test_deepseek_is_registered_and_resolvable(): void
    {
        config(['services.deepseek.key' => 'sk-test-key']);
        $manager = new AiProviderManager($this->managerConfig());

        $this->assertTrue($manager->has('deepseek'));
        $provider = $manager->provider('deepseek');
        $this->assertInstanceOf(DeepSeekProvider::class, $provider);
        $this->assertSame('deepseek', $provider->name());
        $this->assertTrue($provider->supports('text'));
        $this->assertTrue($provider->supports('tool_calling'));
        $this->assertTrue($provider->supports('structured_output'));
        $this->assertTrue($provider->supports('streaming'));
    }

    public function test_qwen_is_registered_and_resolvable(): void
    {
        config(['services.qwen.key' => 'sk-test-key']);
        $manager = new AiProviderManager($this->managerConfig());

        $this->assertTrue($manager->has('qwen'));
        $provider = $manager->provider('qwen');
        $this->assertInstanceOf(QwenProvider::class, $provider);
        $this->assertSame('qwen', $provider->name());
        $this->assertTrue($provider->supports('text'));
    }

    public function test_kimi_is_registered_and_resolvable(): void
    {
        config(['services.kimi.key' => 'sk-test-key']);
        $manager = new AiProviderManager($this->managerConfig());

        $this->assertTrue($manager->has('kimi'));
        $provider = $manager->provider('kimi');
        $this->assertInstanceOf(KimiProvider::class, $provider);
        $this->assertSame('kimi', $provider->name());
        $this->assertTrue($provider->supports('text'));
    }

    public function test_deepseek_missing_key_throws_normalized_error(): void
    {
        config(['services.deepseek.key' => '']);
        $manager = new AiProviderManager($this->managerConfig());

        try {
            $manager->provider('deepseek')->complete(AiProviderRequest::text('hi', 'deepseek-chat'));
            $this->fail('Expected AiProviderException for missing key');
        } catch (AiProviderException $e) {
            $this->assertSame('deepseek', $e->provider);
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('API key not configured', $e->getMessage());
        }
    }

    public function test_qwen_missing_key_throws_normalized_error(): void
    {
        config(['services.qwen.key' => '']);
        $manager = new AiProviderManager($this->managerConfig());

        try {
            $manager->provider('qwen')->complete(AiProviderRequest::text('hi', 'qwen-turbo'));
            $this->fail('Expected AiProviderException for missing key');
        } catch (AiProviderException $e) {
            $this->assertSame('qwen', $e->provider);
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('API key not configured', $e->getMessage());
        }
    }

    public function test_kimi_missing_key_throws_normalized_error(): void
    {
        config(['services.kimi.key' => '']);
        $manager = new AiProviderManager($this->managerConfig());

        try {
            $manager->provider('kimi')->complete(AiProviderRequest::text('hi', 'moonshot-v1-8k'));
            $this->fail('Expected AiProviderException for missing key');
        } catch (AiProviderException $e) {
            $this->assertSame('kimi', $e->provider);
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('API key not configured', $e->getMessage());
        }
    }

    public function test_deepseek_parses_success_content_and_usage(): void
    {
        config(['services.deepseek.key' => 'sk-test-key']);
        Http::fake(['api.deepseek.com/*' => Http::response($this->chatPayload())]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('deepseek')
            ->complete(AiProviderRequest::text('hi', 'deepseek-chat', 100));

        $this->assertSame('Hello from mock', $response->content);
        $this->assertSame('deepseek', $response->provider);
        $this->assertSame('deepseek-chat', $response->model);
        $this->assertSame(20, $response->totalTokens);
        $this->assertSame('stop', $response->finishReason);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.deepseek.com/v1/chat/completions')
                && $request['model'] === 'deepseek-chat'
                && $request['max_tokens'] === 100;
        });
    }

    public function test_qwen_parses_success_content_and_usage(): void
    {
        config(['services.qwen.key' => 'sk-test-key']);
        Http::fake(['dashscope.aliyuncs.com/*' => Http::response($this->chatPayload('Qwen response', 'qwen-turbo'))]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('qwen')
            ->complete(AiProviderRequest::text('hi', 'qwen-turbo', 100));

        $this->assertSame('Qwen response', $response->content);
        $this->assertSame('qwen', $response->provider);
        $this->assertSame('qwen-turbo', $response->model);
        $this->assertSame(20, $response->totalTokens);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'dashscope.aliyuncs.com/compatible-mode/v1/chat/completions');
        });
    }

    public function test_kimi_parses_success_content_and_usage(): void
    {
        config(['services.kimi.key' => 'sk-test-key']);
        Http::fake(['api.moonshot.ai/*' => Http::response($this->chatPayload('Kimi response', 'moonshot-v1-8k'))]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('kimi')
            ->complete(AiProviderRequest::text('hi', 'moonshot-v1-8k', 100));

        $this->assertSame('Kimi response', $response->content);
        $this->assertSame('kimi', $response->provider);
        $this->assertSame('moonshot-v1-8k', $response->model);
        $this->assertSame(20, $response->totalTokens);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.moonshot.ai/v1/chat/completions');
        });
    }

    public function test_deepseek_transient_429_is_retried_then_succeeds(): void
    {
        config(['services.deepseek.key' => 'sk-test-key']);
        Http::fake([
            'api.deepseek.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limited']], 429)
                ->push($this->chatPayload('recovered'), 200),
        ]);

        $manager = new AiProviderManager($this->managerConfig(['max_attempts' => 2]));

        $response = $manager->attempt(
            fn (AIProviderInterface $p) => $p->complete(AiProviderRequest::text('hi', 'deepseek-chat')),
            'deepseek'
        );

        $this->assertSame('recovered', $response->content);
        Http::assertSentCount(2);
    }

    public function test_deepseek_structured_output_is_decoded(): void
    {
        config(['services.deepseek.key' => 'sk-test-key']);
        Http::fake(['api.deepseek.com/*' => Http::response($this->chatPayload('{"title":"Shoes","price":49.99}'))]);

        $response = (new AiProviderManager($this->managerConfig()))
            ->provider('deepseek')
            ->completeStructured(
                AiProviderRequest::text('extract', 'deepseek-chat'),
                ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'price' => ['type' => 'number']]]
            );

        $this->assertSame(['title' => 'Shoes', 'price' => 49.99], $response->structured);
    }

    public function test_deepseek_tool_calls_are_normalized(): void
    {
        config(['services.deepseek.key' => 'sk-test-key']);
        Http::fake(['api.deepseek.com/*' => Http::response([
            'id' => 'chatcmpl-tools',
            'model' => 'deepseek-chat',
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
            ->provider('deepseek')
            ->completeWithTools(
                AiProviderRequest::text('find tea', 'deepseek-chat'),
                [['type' => 'function', 'function' => ['name' => 'search_products', 'parameters' => ['type' => 'object']]]]
            );

        $this->assertCount(1, $response->toolCalls);
        $this->assertSame('search_products', $response->toolCalls[0]['name']);
        $this->assertSame(['query' => 'tea', 'limit' => 5], $response->toolCalls[0]['arguments']);
    }
}
