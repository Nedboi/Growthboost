<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Workforce\AiGovernanceService;
use App\Services\AI\Workforce\GrowthOpportunityService;
use App\Services\AI\Workforce\WhatsAppSender;
use Throwable;

/**
 * AI Tool Registry (Phases 3, 4, 10, 11, 12, 15).
 *
 * The ONLY gateway between AI workers and the platform. Workers NEVER touch
 * the database or external APIs except through tools defined here:
 *
 *   AI model -> ToolRegistry -> permission check -> schema validation
 *            -> approval policy -> tenant-scoped handler -> result envelope
 *
 * Every execution (granted, denied or failed) is persisted to
 * ai_tool_executions with an arguments hash - never with secrets.
 * Tool definitions + handlers live in Concerns/* traits, one per category.
 */
class ToolRegistry
{
    use Concerns\HandlesProductTools,
        Concerns\HandlesCommerceTools,
        Concerns\HandlesCartTools,
        Concerns\HandlesCustomerTools,
        Concerns\HandlesBusinessTools,
        Concerns\HandlesSocialTools,
        Concerns\HandlesWhatsAppTools,
        Concerns\HandlesAnalyticsTools,
        Concerns\HandlesContentTools,
        Concerns\HandlesContentGenerationTools,
        Concerns\RegistersProductTools,
        Concerns\RegistersCommerceTools,
        Concerns\RegistersCartTools,
        Concerns\RegistersCustomerTools,
        Concerns\RegistersBusinessTools,
        Concerns\RegistersSocialTools,
        Concerns\RegistersAnalyticsTools,
        Concerns\RegistersContentTools,
        Concerns\RegistersContentGenerationTools;

    protected array $tools = [];

    protected bool $booted = false;

    public function __construct(
        protected ToolExecutionLogger $logger,
        protected WhatsAppSender $whatsApp,
        protected AiGovernanceService $governance,
        protected GrowthOpportunityService $opportunities
    ) {}

    public function execute(ToolContext $context, string $toolName, array $arguments): array
    {
        $this->boot();

        $tool = $this->tools[$toolName] ?? null;

        if (! $tool) {
            return $this->logger->record($context, $toolName, $arguments, ToolResult::error(
                'UNKNOWN_TOOL',
                "The tool '{$toolName}' is not registered."
            ), 0, 'denied');
        }

        if (! in_array($tool->permission, ToolPermission::forWorker($context->workerType), true)) {
            return $this->logger->record($context, $toolName, $arguments, ToolResult::error(
                'PERMISSION_DENIED',
                "Worker '{$context->workerType}' is not authorized to use '{$toolName}'."
            ), 0, 'denied');
        }

        $validation = $this->validate($tool, $arguments);
        if ($validation !== true) {
            return $this->logger->record($context, $toolName, $arguments, ToolResult::error(
                'INVALID_INPUT',
                $validation
            ), 0, 'failed');
        }

        if ($this->requiresApproval($tool, $context)) {
            $approvalId = $this->logger->recordApprovalPending($context, $toolName, $arguments);
            $result = ToolResult::approvalRequired(
                'This action requires merchant approval before it can run.',
                $approvalId
            );

            return $result->toArray();
        }

        $startedAt = microtime(true);
        try {
            $result = $tool->handle($context, $arguments);
        } catch (Throwable $e) {
            report($e);
            $result = ToolResult::error('TOOL_EXECUTION_FAILED',
                "The tool '{$toolName}' could not be completed. The incident has been logged.");
        }
        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);

        return $this->logger->record(
            $context,
            $toolName,
            $arguments,
            $result,
            $durationMs,
            $result->success ? 'success' : 'failed'
        );
    }

    public function schemasForWorker(string $workerType): array
    {
        $this->boot();

        $granted = ToolPermission::forWorker($workerType);
        $schemas = [];

        foreach ($this->tools as $tool) {
            if (in_array($tool->permission, $granted, true)) {
                $schemas[] = $tool->toSchema();
            }
        }

        return $schemas;
    }

    public function has(string $toolName): bool
    {
        $this->boot();

        return isset($this->tools[$toolName]);
    }

    public function get(string $toolName): ?ToolDefinition
    {
        $this->boot();

        return $this->tools[$toolName] ?? null;
    }

    public function all(): array
    {
        $this->boot();

        return array_values($this->tools);
    }

    protected function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->registerProductTools();
        $this->registerCommerceTools();
        $this->registerCartTools();
        $this->registerCustomerTools();
        $this->registerBusinessTools();
        $this->registerRecommendationTools();
        $this->registerSocialTools();
        $this->registerWhatsAppTools();
        $this->registerAnalyticsTools();
        $this->registerContentTools();
        $this->registerContentGenerationTools();
        $this->registerSeoSmOTools();

        $this->booted = true;
    }

    protected function register(string $name, string $description, string $category, array $schema, string $permission, string $risk, callable $handler): void
    {
        $this->tools[$name] = new ToolDefinition($name, $description, $category, $schema, $permission, $risk, $handler);
    }

    protected function requiresApproval(ToolDefinition $tool, ToolContext $context): bool
    {
        return match ($tool->risk) {
            ToolRisk::READ, ToolRisk::LOW_RISK_WRITE => false,
            ToolRisk::HIGH_RISK_WRITE, ToolRisk::PUBLISH => ! $this->workerModeAllows($context->tenant, $context->workerType),
            ToolRisk::EXTERNAL_COMMUNICATION => false,
            default => false,
        };
    }

    protected function workerModeAllows(\App\Models\Tenant $tenant, string $workerType): bool
    {
        try {
            $mode = app(\App\Services\AI\Workforce\WorkerSettingsService::class)->modeFor($tenant, $workerType);

            return $mode === \App\Services\AI\Workforce\WorkerSettingsService::MODE_AUTO;
        } catch (Throwable) {
            return false;
        }
    }

    protected function validate(ToolDefinition $tool, array $arguments): bool|string
    {
        return app(ToolArgumentValidator::class)->validate($tool, $arguments);
    }
}
