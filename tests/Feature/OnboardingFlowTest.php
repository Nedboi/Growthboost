<?php

namespace Tests\Feature;

use App\Events\OnboardingCompleted;
use App\Events\BusinessProfileGenerated;
use App\Models\Tenant;
use App\Models\TenantOnboardingProgress;
use App\Services\OnboardingStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OnboardingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
    }

    public function test_welcome_step_can_be_started(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);

        $this->assertEquals(1, $stateMachine->getCurrentStep());
        $this->assertEquals('welcome', $stateMachine->getCurrentStepName());
    }

    public function test_progress_is_saved_after_welcome(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);
        $stateMachine->saveWelcomeData($this->tenant, ['accepted' => true]);

        $this->assertEquals(1, $stateMachine->isStepCompleted(1));
    }

    public function test_business_type_can_be_saved(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);
        $stateMachine->completeStep(2, ['type' => 'restaurant']);

        $this->assertEquals(3, $stateMachine->getCurrentStep());
        $this->assertTrue($stateMachine->isStepCompleted(2));
    }

    public function test_onboarding_can_be_advanced(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);

        $stateMachine->advance();

        $this->assertEquals(2, $stateMachine->getCurrentStep());
    }

    public function test_onboarding_can_be_reset(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);
        $stateMachine->completeStep(2, ['type' => 'restaurant']);
        $stateMachine->completeStep(3, ['name' => 'Test Business']);

        $this->assertEquals(4, $stateMachine->getCurrentStep());

        $stateMachine->reset();

        $this->assertEquals(1, $stateMachine->getCurrentStep());
        $this->assertFalse($stateMachine->isStepCompleted(2));
    }

    public function test_onboarding_completion_dispatches_events(): void
    {
        Event::fake([
            OnboardingCompleted::class,
            BusinessProfileGenerated::class,
        ]);

        $stateMachine = new OnboardingStateMachine($this->tenant);
        $stateMachine->markCompleted();

        Event::assertDispatched(OnboardingCompleted::class);
    }

    public function test_screen_data_can_be_persisted(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);

        $stateMachine->saveScreenData('business_name', 'Test Business');
        $stateMachine->saveScreenData('business_type', 'restaurant');

        $this->assertEquals('Test Business', $stateMachine->getScreenData('business_name'));
        $this->assertEquals('restaurant', $stateMachine->getScreenData('business_type'));
    }

    public function test_progress_percentage_calculation(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);

        $this->assertEquals(0, $stateMachine->getProgressPercentage());

        $stateMachine->completeStep(1, []);
        $stateMachine->completeStep(2, []);
        $stateMachine->completeStep(3, []);

        $this->assertEquals(25, $stateMachine->getProgressPercentage());
    }

    public function test_completed_onboarding_returns_100_percent(): void
    {
        $stateMachine = new OnboardingStateMachine($this->tenant);
        $stateMachine->markCompleted();

        $this->assertEquals(100, $stateMachine->getProgressPercentage());
    }
}