<?php

namespace App\Services\AI\Tools;

/**
 * Immutable tool definition (Phase 3 — AI Tool Registry).
 *
 * Describes one tool: its identity, human/AI-readable description, JSON
 * input schema (validated before execution), the permission a worker needs
 * to call it, its risk class, and the handler that implements it.
 */
class ToolDefinition
{
    /**
     * @param string $name          unique snake_case tool name, e.g. get_product
     * @param string $description   one-paragraph description exposed to the AI model
     * @param string $category      product|social|commerce|customer|recommendation|whatsapp|analytics|seo
     * @param array  $inputSchema   JSON-schema-style definition: ['type'=>'object','required'=>[...],'properties'=>[...]]
     * @param string $permission    required ToolPermission constant
     * @param string $risk          ToolRisk constant
     * @param \App\Contracts\AI\AIToolInterface|callable $handler
     *                              class implementing AIToolInterface, or a legacy
     *                              closure fn(ToolContext $ctx, array $input): ToolResult.
     *                              Either way the ToolResult return type is enforced.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly string $category,
        public readonly array $inputSchema,
        public readonly string $permission,
        public readonly string $risk,
        private $handler
    ) {}

    /**
     * @throws \RuntimeException when the handler returns anything other than ToolResult.
     */
    public function handle(ToolContext $context, array $input): ToolResult
    {
        $result = $this->handler instanceof \App\Contracts\AI\AIToolInterface
            ? $this->handler->handle($context, $input)
            : ($this->handler)($context, $input);

        if (! $result instanceof ToolResult) {
            throw new \RuntimeException(
                "Tool handler '{$this->name}' must return " . ToolResult::class . '; got ' . get_debug_type($result) . '.'
            );
        }

        return $result;
    }

    /**
     * Schema for AI model consumption (OpenAI function-calling style shape).
     */
    public function toSchema(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'parameters' => [
                'type' => 'object',
                'properties' => $this->inputSchema['properties'] ?? [],
                'required' => $this->inputSchema['required'] ?? [],
            ],
        ];
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'input_schema' => $this->inputSchema,
            'permission' => $this->permission,
            'risk' => $this->risk,
        ];
    }
}
