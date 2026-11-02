<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantOnboardingProgress;
use InvalidArgumentException;

class OnboardingStateMachine
{
    public const STEP_WELCOME = 1;

    public const STEP_BUSINESS_TYPE = 2;

    public const STEP_BUSINESS_INFO = 3;

    public const STEP_TARGET_AUDIENCE = 4;

    public const STEP_LOCATION = 5;

    public const STEP_GOALS = 6;

    public const STEP_BRAND_PERSONALITY = 7;

    public const STEP_CONNECT_ACCOUNTS = 8;

    public const STEP_WHATSAPP_SETUP = 9;

    public const STEP_AI_TEAM = 10;

    public const STEP_AI_LEARNING = 11;

    public const STEP_SUCCESS = 12;

    protected array $stepNames = [
        self::STEP_WELCOME => 'welcome',
        self::STEP_BUSINESS_TYPE => 'business_type',
        self::STEP_BUSINESS_INFO => 'business_info',
        self::STEP_TARGET_AUDIENCE => 'target_audience',
        self::STEP_LOCATION => 'location',
        self::STEP_GOALS => 'goals',
        self::STEP_BRAND_PERSONALITY => 'brand_personality',
        self::STEP_CONNECT_ACCOUNTS => 'connect_accounts',
        self::STEP_WHATSAPP_SETUP => 'whatsapp_setup',
        self::STEP_AI_TEAM => 'ai_team',
        self::STEP_AI_LEARNING => 'ai_learning',
        self::STEP_SUCCESS => 'success',
    ];

    public function __construct(
        protected Tenant $tenant
    ) {}

    public function getProgress(): TenantOnboardingProgress
    {
        return TenantOnboardingProgress::firstOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'started_at' => now(),
                'current_step' => self::STEP_WELCOME,
                'completed_steps' => [],
            ]
        );
    }

    public function getCurrentStep(): int
    {
        return $this->getProgress()->current_step;
    }

    public function getCurrentStepName(): string
    {
        $step = $this->getCurrentStep();

        return $this->stepNames[$step] ?? 'welcome';
    }

    public function canProceedTo(int $step): bool
    {
        $currentStep = $this->getCurrentStep();

        return $step > $currentStep || $step === $currentStep;
    }

    public function canGoBack(): bool
    {
        $currentStep = $this->getCurrentStep();

        return $currentStep > self::STEP_WELCOME;
    }

    public function advance(): self
    {
        $progress = $this->getProgress();
        $currentStep = $progress->current_step;

        if ($currentStep >= self::STEP_SUCCESS) {
            throw new InvalidArgumentException('Onboarding already completed');
        }

        $progress->markStepCompleted($currentStep, [
            'completed_at' => now()->toIso8601String(),
        ]);

        if ($currentStep === self::STEP_AI_LEARNING) {
            $progress->markCompleted();
        }

        return $this;
    }

    public function retreat(): self
    {
        $progress = $this->getProgress();
        $currentStep = $progress->current_step;

        if ($currentStep <= self::STEP_WELCOME) {
            throw new InvalidArgumentException('Cannot go back from welcome screen');
        }

        $progress->update(['current_step' => $currentStep - 1]);

        return $this;
    }

    public function goToStep(int $step): self
    {
        if (! isset($this->stepNames[$step])) {
            throw new InvalidArgumentException("Invalid step: {$step}");
        }

        $this->getProgress()->update(['current_step' => $step]);

        return $this;
    }

    public function isCompleted(): bool
    {
        $progress = $this->getProgress();

        return $progress->isCompleted();
    }

    public function reset(): self
    {
        $progress = $this->getProgress();
        $progress->update([
            'current_step' => self::STEP_WELCOME,
            'completed_steps' => [],
            'started_at' => now(),
            'completed_at' => null,
        ]);

        return $this;
    }

    public function getProgressPercentage(): int
    {
        if ($this->isCompleted()) {
            return 100;
        }

        $progress = $this->getProgress();
        $completedSteps = $progress->completed_steps ?? [];

        return (int) (count($completedSteps) / count($this->stepNames) * 100);
    }

    public function getStepProgress(): array
    {
        $progress = $this->getProgress();
        $completedSteps = $progress->completed_steps ?? [];

        return [
            'current_step' => $currentStep = $progress->current_step,
            'step_name' => $this->stepNames[$currentStep] ?? 'welcome',
            'total_steps' => count($this->stepNames),
            'percentage' => $this->getProgressPercentage(),
            'completed_at' => $progress->completed_at,
            'completed_steps' => array_keys($completedSteps),
        ];
    }

    public function saveScreenData(string $key, mixed $value): self
    {
        $progress = $this->getProgress();
        $data = $progress->screen_data ?? [];
        $data[$key] = $value;
        $progress->update(['screen_data' => $data]);

        return $this;
    }

    public function getScreenData(?string $key = null): mixed
    {
        $progress = $this->getProgress();
        $data = $progress->screen_data ?? [];

        return $key ? $data[$key] ?? null : $data;
    }

    public function completeStep(int $step, array $data = []): self
    {
        $progress = $this->getProgress();
        $completedSteps = $progress->completed_steps ?? [];

        $completedSteps[$step] = [
            'completed_at' => now()->toIso8601String(),
            'data' => $data,
        ];

        $nextStep = min($step + 1, self::STEP_SUCCESS);

        $progress->update([
            'current_step' => $nextStep,
            'completed_steps' => $completedSteps,
            'screen_data' => array_merge($progress->screen_data ?? [], $data),
        ]);

        if ($nextStep >= self::STEP_SUCCESS) {
            $progress->markCompleted();
        }

        return $this;
    }

    public function saveWelcomeData(Tenant $tenant, array $data): self
    {
        $this->saveScreenData('welcome', $data);

        return $this->completeStep(self::STEP_WELCOME, $data);
    }

    public function markCompleted(): self
    {
        $progress = $this->getProgress();
        $progress->markCompleted();

        event(new \App\Events\OnboardingCompleted($this->tenant));

        return $this;
    }

    public function isStepCompleted(int $step): bool
    {
        $progress = $this->getProgress();
        $completedSteps = $progress->completed_steps ?? [];

        return isset($completedSteps[$step]);
    }

    public function getCompletedSteps(): array
    {
        $progress = $this->getProgress();

        return $progress->completed_steps ?? [];
    }
}
