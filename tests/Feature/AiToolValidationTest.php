<?php

namespace Tests\Feature;

use App\Contracts\AI\AIToolInterface;
use App\Models\Tenant;
use App\Services\AI\Tools\ToolArgumentValidator;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolResult;
use App\Services\AI\Tools\ToolRisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 3 — tool registry hardening (gaps A2/A3/B3).
 *
 * Verifies the extracted ToolArgumentValidator (enum/range/length/format/
 * nested/unknown-key/global caps), the AIToolInterface contract and the
 * ToolResult return-type enforcement — plus registry-level INVALID_INPUT
 * envelopes through the real ToolRegistry.
 */
class AiToolValidationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private ToolArgumentValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Validation Store',
            'subdomain' => 'validation-'.uniqid(),
            'domain' => 'validation-'.uniqid().'.example.com',
        ]);

        $this->validator = new ToolArgumentValidator();
    }

    /** @param array<string, array<string, mixed>> $properties */
    private function tool(array $properties, array $required = []): ToolDefinition
    {
        return new ToolDefinition(
            'test_tool',
            'Test tool.',
            'product',
            ['type' => 'object', 'required' => $required, 'properties' => $properties],
            ToolPermission::READ_PRODUCT,
            ToolRisk::READ,
            fn (ToolContext $c, array $a) => ToolResult::success($a)
        );
    }

    private function check(array $properties, array $arguments, array $required = []): bool|string
    {
        return $this->validator->validate($this->tool($properties, $required), $arguments);
    }

    public function test_enum_rejects_unknown_value_and_accepts_known(): void
    {
        $schema = ['status' => ['type' => 'string', 'enum' => ['active', 'draft', 'archived']]];

        $this->assertIsString($this->check($schema, ['status' => 'publish']), 'Non-enum value must be rejected');
        $this->assertTrue($this->check($schema, ['status' => 'draft']));
    }

    public function test_enum_is_numeric_tolerant(): void
    {
        $schema = ['limit' => ['type' => 'integer', 'enum' => [5, 10, 20]]];

        $this->assertTrue($this->check($schema, ['limit' => '10']), 'Numeric-string enum member should pass');
        $this->assertIsString($this->check($schema, ['limit' => 7]));
    }

    public function test_minimum_and_maximum_bounds(): void
    {
        $schema = ['threshold' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]];

        $this->assertTrue($this->check($schema, ['threshold' => 50]));
        $this->assertIsString($this->check($schema, ['threshold' => 0]));
        $this->assertIsString($this->check($schema, ['threshold' => 101]));
    }

    public function test_string_min_and_max_length(): void
    {
        $schema = ['query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 10]];

        $this->assertTrue($this->check($schema, ['query' => 'tea']));
        $this->assertIsString($this->check($schema, ['query' => 't']));
        $this->assertIsString($this->check($schema, ['query' => str_repeat('a', 11)]));
    }

    public function test_global_string_length_cap_blocks_oversized_payloads(): void
    {
        $schema = ['content' => ['type' => 'string']];

        $result = $this->check($schema, ['content' => str_repeat('a', ToolArgumentValidator::MAX_STRING_LENGTH + 1)]);

        $this->assertIsString($result);
        $this->assertStringContainsString('maximum length', $result);
    }

    public function test_format_email_url_and_uuid(): void
    {
        $email = ['contact' => ['type' => 'string', 'format' => 'email']];
        $url = ['link' => ['type' => 'string', 'format' => 'url']];
        $uuid = ['ref' => ['type' => 'string', 'format' => 'uuid']];

        $this->assertTrue($this->check($email, ['contact' => 'a@b.co']));
        $this->assertIsString($this->check($email, ['contact' => 'not-an-email']));
        $this->assertTrue($this->check($url, ['link' => 'https://example.com/p/x']));
        $this->assertIsString($this->check($url, ['link' => 'javascript:alert(1)']));
        $this->assertTrue($this->check($uuid, ['ref' => '0b24b4d5-1a7d-4f3e-9b8a-1234567890ab']));
        $this->assertIsString($this->check($uuid, ['ref' => 'not-a-uuid']));
    }

    public function test_unknown_properties_are_rejected_when_schema_declares_properties(): void
    {
        $schema = ['query' => ['type' => 'string']];

        $result = $this->check($schema, ['query' => 'tea', 'tenant_id' => 999]);

        $this->assertIsString($result);
        $this->assertStringContainsString('not accepted', $result);
    }

    public function test_nested_object_validates_subproperties_and_required(): void
    {
        $schema = [
            'customer' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string'],
                    'email' => ['type' => 'string', 'format' => 'email'],
                ],
            ],
        ];

        $this->assertTrue($this->check($schema, ['customer' => ['name' => 'Amina']]));
        $this->assertIsString($this->check($schema, ['customer' => ['email' => 'a@b.co']]));
        $this->assertIsString($this->check($schema, ['customer' => ['name' => 'A', 'email' => 'bad']]));
    }

    public function test_array_items_are_type_checked(): void
    {
        $schema = ['images' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string']]];

        $this->assertTrue($this->check($schema, ['images' => ['https://a.co/1.jpg']]));
        // NOTE: legacy string type check is numeric-tolerant (numbers pass for
        // strings), so use a boolean — genuinely invalid for a string item.
        $this->assertIsString($this->check($schema, ['images' => [true]]));
        $this->assertIsString($this->check($schema, ['images' => ['a', 'b', 'c']]));
    }

    public function test_argument_count_is_capped(): void
    {
        $args = [];
        for ($i = 0; $i <= ToolArgumentValidator::MAX_ARGUMENTS; $i++) {
            $args["key_{$i}"] = 'x';
        }

        // No properties declared → unknown keys pass through, but the global
        // argument-count cap must still reject.
        $result = $this->validator->validate($this->tool([]), $args);

        $this->assertIsString($result);
        $this->assertStringContainsString('Too many arguments', $result);
    }

    public function test_aitool_interface_handler_is_supported_and_returns_tool_result(): void
    {
        $handler = new class implements AIToolInterface {
            public function handle(ToolContext $context, array $input): ToolResult
            {
                return ToolResult::success(['handled' => true]);
            }
        };

        $tool = new ToolDefinition(
            'interface_tool', 'Uses AIToolInterface.', 'product',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            $handler
        );

        $ctx = new ToolContext($this->tenant, 'product-intelligence-worker');
        $result = $tool->handle($ctx, []);

        $this->assertTrue($result->success);
        $this->assertSame(['handled' => true], $result->data);
    }

    public function test_handler_returning_non_tool_result_is_rejected(): void
    {
        $tool = new ToolDefinition(
            'bad_tool', 'Bad handler.', 'product',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn () => ['not' => 'a ToolResult']
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('must return');

        $tool->handle(new ToolContext($this->tenant, 'product-intelligence-worker'), []);
    }

    public function test_registry_rejects_unknown_argument_end_to_end(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            new ToolContext($this->tenant, 'product-intelligence-worker'),
            'search_products',
            ['query' => 'tea', 'tenant_id' => 999999] // tenant_id is not a declared argument
        );

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_INPUT', $result['error_code']);
        $this->assertStringContainsString('not accepted', $result['message']);
    }

    public function test_registry_rejects_out_of_range_argument(): void
    {
        $registry = app(ToolRegistry::class);

        // search_products.limit has no explicit maximum in schema, but the
        // type check still applies; use an explicitly invalid type instead.
        $result = $registry->execute(
            new ToolContext($this->tenant, 'product-intelligence-worker'),
            'search_products',
            ['query' => 'tea', 'limit' => 'not-a-number']
        );

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_INPUT', $result['error_code']);
        $this->assertStringContainsString('type integer', $result['message']);
    }

    public function test_registry_still_executes_valid_arguments(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            new ToolContext($this->tenant, 'product-intelligence-worker'),
            'search_products',
            ['query' => 'tea', 'limit' => 5]
        );

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('count', $result['data']);
    }
}