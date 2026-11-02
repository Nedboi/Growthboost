<?php

namespace Tests\Unit\AI\Tools;

use App\Services\AI\Tools\Concerns\HandlesContentTools;
use App\Services\AI\Tools\Concerns\RegistersContentTools;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;
use PHPUnit\Framework\TestCase;

/**
 * Validates that the five donor-parity content-analysis tools are registered
 * with a JSON input schema, a permission and a risk class, without booting the
 * full Laravel container.
 *
 * The probe class mixes in both concerns and stubs ToolRegistry::register() so
 * the registration intent (schema / permission / risk / handler) can be
 * asserted directly.
 */
class ContentToolsRegistrationTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $registered = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->registered = [];
    }

    /** @see RegistersContentTools::registerContentTools() */
    public function testAllFiveContentToolsRegistered(): void
    {
        $probe = new class {
            use RegistersContentTools;
            /** @var list<array<string, mixed>> */
            public array $registered = [];
            protected function register(string $name, string $description, string $category, array $schema, string $permission, string $risk, $handler): void
            {
                $this->registered[] = [
                    'name' => $name,
                    'description' => $description,
                    'category' => $category,
                    'schema' => $schema,
                    'permission' => $permission,
                    'risk' => $risk,
                    'handler' => $handler,
                ];
            }
            public function runRegistration(): void
            {
                $this->registerContentTools();
            }
        };
        $probe->runRegistration();

        $this->assertCount(5, $probe->registered);

        $expected = [
            'score_hook' => ['text'],
            'lint_caption' => ['text'],
            'detect_ai_text' => ['text'],
            'humanize_caption' => ['text'],
            'segment_beat_script' => ['text'],
        ];
        foreach ($expected as $name => $required) {
            $tool = $this->find($probe->registered, $name);
            $this->assertNotNull($tool, "tool '{$name}' is registered");
            $this->assertSame('content', $tool['category']);
            $this->assertSame(ToolPermission::READ_SOCIAL, $tool['permission']);
            $this->assertSame(ToolRisk::READ, $tool['risk']);
            $this->assertIsCallable($tool['handler']);
            $this->assertSame(['type' => 'object'], ['type' => $tool['schema']['type']]);
            $this->assertSame($required, $tool['schema']['required']);
            $this->assertArrayHasKey('text', $tool['schema']['properties']);
            $this->assertSame('string', $tool['schema']['properties']['text']['type']);
        }
    }

    public function testLintCaptionSchemaOptionalCutAndKeywords(): void
    {
        $probe = new class {
            use RegistersContentTools;
            /** @var list<array<string, mixed>> */
            public array $registered = [];
            protected function register(string $name, string $description, string $category, array $schema, string $permission, string $risk, $handler): void
            {
                $this->registered[] = compact('name', 'schema');
            }
            public function runRegistration(): void
            {
                $this->registerContentTools();
            }
        };
        $probe->runRegistration();
        $tool = $this->find($probe->registered, 'lint_caption');
        $this->assertNotNull($tool);
        $this->assertSame(['text'], $tool['schema']['required']);
        $this->assertArrayHasKey('cut', $tool['schema']['properties']);
        $this->assertSame('integer', $tool['schema']['properties']['cut']['type']);
        $this->assertArrayHasKey('keywords', $tool['schema']['properties']);
        $this->assertSame('array', $tool['schema']['properties']['keywords']['type']);
    }

    public function testBeatScriptSchemaOptionalWpmAndTarget(): void
    {
        $probe = new class {
            use RegistersContentTools;
            /** @var list<array<string, mixed>> */
            public array $registered = [];
            protected function register(string $name, string $description, string $category, array $schema, string $permission, string $risk, $handler): void
            {
                $this->registered[] = compact('name', 'schema');
            }
            public function runRegistration(): void
            {
                $this->registerContentTools();
            }
        };
        $probe->runRegistration();
        $tool = $this->find($probe->registered, 'segment_beat_script');
        $this->assertNotNull($tool);
        $this->assertSame(['text'], $tool['schema']['required']);
        $this->assertArrayHasKey('wpm', $tool['schema']['properties']);
        $this->assertSame('number', $tool['schema']['properties']['wpm']['type']);
        $this->assertArrayHasKey('target', $tool['schema']['properties']);
        $this->assertSame('number', $tool['schema']['properties']['target']['type']);
    }

    public function testHandlersArePresentOnProbe(): void
    {
        $probe = new class {
            use HandlesContentTools;
        };
        foreach (['scoreHook', 'lintCaption', 'detectAiText', 'humanizeCaption', 'segmentBeatScript'] as $method) {
            $this->assertMethodExists($probe, $method, "handler '{$method}' exists");
        }
    }

    private function find(array $tools, string $name): ?array
    {
        foreach ($tools as $tool) {
            if ($tool['name'] === $name) {
                return $tool;
            }
        }
        return null;
    }

    private function assertMethodExists(object $object, string $method, string $message = ''): void
    {
        $this->assertTrue(method_exists($object, $method), $message);
    }
}
