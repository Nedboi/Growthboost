<?php

namespace Tests\Feature;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AiProviderResponse;
use App\Contracts\AI\AIProviderInterface;
use App\Events\AI\GenericAiEvent;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\AI\AIOrchestrator;
use App\Services\AI\Providers\AiProviderException;
use App\Services\AI\Providers\AiProviderManager;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolRisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 9 — remaining SEO/SMO tools (roadmap group I) + tool-loop
 * SEO and Business Analytics workers.
 *
 * Deterministic tools are verified against real merchant content; the
 * blog-draft LLM path and worker loops run through a scripted provider
 * (no live keys). Tenant isolation and worker schema scopes are enforced.
 */
class AiM9SeoAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'M9 Store A',
            'subdomain' => 'm9-a-'.uniqid(),
            'domain' => 'm9-a-'.uniqid().'.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'M9 Store B',
            'subdomain' => 'm9-b-'.uniqid(),
            'domain' => 'm9-b-'.uniqid().'.example.com',
        ]);
    }

    private function makeProduct(Tenant $tenant, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => 'M9 Ceramic Mug',
            'slug' => 'm9-mug-'.uniqid(),
            'description' => 'A handcrafted ceramic mug perfect for morning coffee. Dishwasher safe and locally made.',
            'category' => 'Kitchen',
            'price' => 150,
            'stock' => 8,
            'in_stock' => true,
            'status' => 'active',
        ], $overrides));
    }

    private function ctx(string $worker = 'seo-optimization-worker', ?Tenant $tenant = null): ToolContext
    {
        return new ToolContext($tenant ?? $this->tenantA, $worker);
    }

    private function reg(): ToolRegistry
    {
        return app(ToolRegistry::class);
    }

    /** Scripted provider (same pattern as M6): queued responses, no network. */
    private function scripted(array $responses): AIProviderInterface
    {
        return new class($responses) implements AIProviderInterface {
            public int $calls = 0;

            public function __construct(private array $responses) {}

            public function name(): string { return 'scripted'; }

            public function supports(string $capability): bool
            {
                return in_array($capability, ['text', 'tool_calling'], true);
            }

            public function complete(AiProviderRequest $request): AiProviderResponse
            {
                return $this->next($request);
            }

            public function completeWithTools(AiProviderRequest $request, array $toolSchemas): AiProviderResponse
            {
                return $this->next($request);
            }

            public function completeStructured(AiProviderRequest $request, array $jsonSchema): AiProviderResponse
            {
                return $this->next($request);
            }

            public function stream(AiProviderRequest $request): iterable
            {
                yield $this->next($request);
            }

            private function next(AiProviderRequest $request): AiProviderResponse
            {
                $spec = $this->responses[min($this->calls, count($this->responses) - 1)];
                $this->calls++;

                return new AiProviderResponse(
                    content: $spec['content'] ?? '',
                    promptTokens: 10,
                    completionTokens: 5,
                    totalTokens: 15,
                    provider: $this->name(),
                    model: $request->model,
                    toolCalls: $spec['tool_calls'] ?? [],
                    finishReason: isset($spec['tool_calls']) ? 'tool_calls' : 'stop',
                );
            }
        };
    }

    private function failing(): AIProviderInterface
    {
        return new class implements AIProviderInterface {
            public function name(): string { return 'failing'; }

            public function supports(string $capability): bool { return true; }

            public function complete(AiProviderRequest $request): AiProviderResponse
            {
                throw new AiProviderException('Simulated provider outage.', 'failing', false);
            }

            public function completeWithTools(AiProviderRequest $request, array $toolSchemas): AiProviderResponse
            {
                return $this->complete($request);
            }

            public function completeStructured(AiProviderRequest $request, array $jsonSchema): AiProviderResponse
            {
                return $this->complete($request);
            }

            public function stream(AiProviderRequest $request): iterable
            {
                throw new AiProviderException('failing', 'Simulated provider outage.', []);
            }
        };
    }

    private function useProvider(AIProviderInterface $provider): void
    {
        config(['ai-providers.default_provider' => 'scripted']);

        $manager = new AiProviderManager((array) config('ai-providers'));
        $manager->register('scripted', fn () => $provider);

        app()->instance(AiProviderManager::class, $manager);
    }

    public function test_registry_exposes_five_new_seo_sm_o_tools(): void
    {
        $names = array_column($this->reg()->all(), 'name');

        foreach (['generate_meta_description', 'generate_product_keywords',
            'generate_product_alt_text', 'optimize_social_content', 'generate_blog_draft'] as $tool) {
            $this->assertContains($tool, $names);
        }

        // All are proposal-only (READ risk) — none may write or publish.
        foreach (['generate_meta_description', 'generate_product_keywords',
            'generate_product_alt_text', 'optimize_social_content', 'generate_blog_draft'] as $tool) {
            $this->assertSame(ToolRisk::READ, $this->reg()->get($tool)->risk, $tool.' must be proposal-only (READ).');
        }

        $this->assertSame(ToolPermission::WRITE_SEO, $this->reg()->get('generate_blog_draft')->permission);
        $this->assertSame(ToolPermission::WRITE_SOCIAL_DRAFT, $this->reg()->get('optimize_social_content')->permission);
    }

    public function test_meta_description_is_derived_from_merchant_content_and_tenant_scoped(): void
    {
        $product = $this->makeProduct($this->tenantA);
        $foreign = $this->makeProduct($this->tenantB);

        $result = $this->reg()->execute($this->ctx(), 'generate_meta_description', ['product_id' => $product->id]);

        $this->assertTrue($result['success']);
        $this->assertNotEmpty($result['data']['meta_description']);
        $this->assertLessThanOrEqual(160, $result['data']['length'] + 40); // service may slightly overshoot; sanity cap
        $this->assertSame($product->id, $result['data']['product_id']);

        $denied = $this->reg()->execute($this->ctx(), 'generate_meta_description', ['product_id' => $foreign->id]);
        $this->assertSame('PRODUCT_NOT_FOUND', $denied['error_code']);
    }

    public function test_product_keywords_extracted_from_own_content(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $result = $this->reg()->execute($this->ctx(), 'generate_product_keywords', ['product_id' => $product->id]);

        $this->assertTrue($result['success']);
        $this->assertNotEmpty($result['data']['keywords']);
        $this->assertContains('note', array_keys($result['data']));
    }

    public function test_alt_text_derived_from_name_and_category_only(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $result = $this->reg()->execute($this->ctx(), 'generate_product_alt_text', [
            'product_id' => $product->id,
            'image_url' => 'https://cdn.example.com/mug.jpg',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('M9 Ceramic Mug — Kitchen', $result['data']['alt_text']);
        $this->assertSame('https://cdn.example.com/mug.jpg', $result['data']['image_url']);
    }

    public function test_optimize_social_content_respects_budget_and_strips_html(): void
    {
        $longText = '<script>alert("xss")</script> '.str_repeat('Fresh brewed content for the caption. ', 300);

        $result = $this->reg()->execute($this->ctx(), 'optimize_social_content', [
            'text' => $longText,
            'platform' => 'instagram',
        ]);

        $this->assertTrue($result['success']);
        $this->assertStringNotContainsString('<script', $result['data']['caption']);
        $this->assertSame(2200, $result['data']['character_budget']);
        $this->assertLessThanOrEqual(2200, $result['data']['caption_length']);
        $this->assertNotEmpty($result['data']['hashtags']);

        // Enum enforcement: unknown platform is rejected by schema validation.
        $bad = $this->reg()->execute($this->ctx(), 'optimize_social_content', [
            'text' => 'hello',
            'platform' => 'myspace',
        ]);
        $this->assertSame('INVALID_INPUT', $bad['error_code']);
    }

    public function test_generate_blog_draft_parses_json_and_never_writes(): void
    {
        $this->useProvider($this->scripted([
            ['content' => json_encode([
                'title' => 'The Perfect Morning Mug',
                'body' => 'Paragraph one. Paragraph two. Paragraph three.',
                'meta_description' => 'Handcrafted ceramic mugs for your morning coffee ritual.',
                'keywords' => ['ceramic mug', 'coffee', 'handmade'],
            ])],
        ]));

        $before = 0; // blogs table is admin-owned; AI must never write to it.

        $result = $this->reg()->execute($this->ctx(), 'generate_blog_draft', [
            'topic' => 'Morning coffee rituals',
            'keywords' => 'ceramic mug',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('The Perfect Morning Mug', $result['data']['draft']['title']);
        $this->assertSame(['ceramic mug', 'coffee', 'handmade'], $result['data']['draft']['keywords']);
        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('blogs')->count());
        $this->assertStringContainsString('DRAFT ONLY', $result['data']['note']);
    }

    public function test_generate_blog_draft_grounded_in_foreign_product_is_denied(): void
    {
        $foreign = $this->makeProduct($this->tenantB);

        $result = $this->reg()->execute($this->ctx(), 'generate_blog_draft', [
            'topic' => 'Best products',
            'product_id' => $foreign->id,
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame('PRODUCT_NOT_FOUND', $result['error_code']);
    }

    public function test_generate_blog_draft_provider_failure_is_normalized(): void
    {
        $this->useProvider($this->failing());

        $result = $this->reg()->execute($this->ctx(), 'generate_blog_draft', ['topic' => 'Any topic']);

        $this->assertFalse($result['success']);
        $this->assertSame('AI_PROVIDER_UNAVAILABLE', $result['error_code']);
    }

    public function test_worker_schema_scopes_are_read_only_and_safe(): void
    {
        $analytics = array_column(
            app(ToolRegistry::class)->schemasForWorker('business-analytics-worker'),
            'name'
        );

        $this->assertContains('get_sales_analytics', $analytics);
        $this->assertContains('get_top_products', $analytics);
        $this->assertContains('get_customer_analytics', $analytics);
        // Read-only: no writes, no publishing, no commerce changes.
        $this->assertNotContains('update_product_seo', $analytics);
        $this->assertNotContains('publish_social_post', $analytics);
        $this->assertNotContains('confirm_checkout', $analytics);
        $this->assertNotContains('send_whatsapp_message', $analytics);

        $seo = array_column(
            app(ToolRegistry::class)->schemasForWorker('seo-optimization-worker'),
            'name'
        );

        $this->assertContains('generate_seo_content', $seo);
        $this->assertContains('generate_blog_draft', $seo);
        $this->assertContains('optimize_social_content', $seo);
        // Drafts yes, publishing/commerce no.
        $this->assertNotContains('publish_social_post', $seo);
        $this->assertNotContains('confirm_checkout', $seo);
        $this->assertNotContains('add_to_cart', $seo);
    }

    public function test_orchestrator_routes_business_analytics_summarize(): void
    {
        $this->makeProduct($this->tenantA);

        $event = new GenericAiEvent($this->tenantA, 'business-analytics-worker', [
            'action' => 'summarize',
            'days' => 30,
        ], 'm9-analytics');

        $result = app(AIOrchestrator::class)->route($event);

        $this->assertSame('success', $result['status']);
        $this->assertTrue($result['result']['success']);
        $this->assertArrayHasKey('revenue', $result['result']['data']);
        $this->assertArrayHasKey('average_order_value', $result['result']['data']);
    }

    public function test_seo_optimization_worker_runs_tool_loop_with_scripted_provider(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->useProvider($this->scripted([
            ['content' => 'The mug page needs a shorter meta description and the keyword "handmade mug".'],
        ]));

        $event = new GenericAiEvent($this->tenantA, 'seo-optimization-worker', [
            'action' => 'optimize_product',
            'product_id' => $product->id,
            'task' => 'Improve search visibility.',
        ], 'm9-seo');

        $result = app(AIOrchestrator::class)->route($event);

        $this->assertSame('success', $result['status']);
        $this->assertStringContainsString('meta description', $result['response']);
        $this->assertStringContainsString('Proposals/drafts only', $result['note']);
    }

    public function test_seo_optimization_worker_requires_product_id(): void
    {
        $event = new GenericAiEvent($this->tenantA, 'seo-optimization-worker', [
            'action' => 'optimize_product',
        ], 'm9-seo-noid');

        $result = app(AIOrchestrator::class)->route($event);

        $this->assertSame('error', $result['status']);
        $this->assertNotEmpty($result['message']);
    }

    public function test_seo_tools_denied_without_write_seo_permission(): void
    {
        $product = $this->makeProduct($this->tenantA);

        // inventory-worker has READ_PRODUCT + READ_ANALYTICS but NOT WRITE_SEO.
        $denied = $this->reg()->execute($this->ctx('inventory-worker'), 'generate_blog_draft', [
            'topic' => 'Anything',
        ]);
        $this->assertSame('PERMISSION_DENIED', $denied['error_code']);

        $deniedSeo = $this->reg()->execute($this->ctx('inventory-worker'), 'generate_meta_description', [
            'product_id' => $product->id,
        ]);
        $this->assertSame('PERMISSION_DENIED', $deniedSeo['error_code']);
    }
}


