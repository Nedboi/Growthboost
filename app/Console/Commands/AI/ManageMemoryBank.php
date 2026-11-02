<?php

namespace App\Console\Commands\AI;

use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use Illuminate\Console\Command;

class ManageMemoryBank extends Command
{
    protected $signature = 'ai:memory {--tenant= : Tenant ID} {--action=view|clear|export} {--key= : Specific memory key}';
    protected $description = 'Manage AI Memory Bank for tenants';

    public function handle(): int
    {
        $tenantId = $this->option('tenant');
        $action = $this->option('action') ?? 'view';

        if (!$tenantId) {
            $tenantId = $this->ask('Enter Tenant ID');
        }

        $tenant = Tenant::find($tenantId);

        if (!$tenant) {
            $this->error('Tenant not found.');
            return Command::FAILURE;
        }

        return match ($action) {
            'view' => $this->viewMemory($tenant),
            'clear' => $this->clearMemory($tenant),
            'export' => $this->exportMemory($tenant),
            default => $this->viewMemory($tenant),
        };
    }

    protected function viewMemory(Tenant $tenant): int
    {
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        if (!$memory->exists) {
            $this->info('No memory bank found for this tenant.');
            return Command::SUCCESS;
        }

        $this->info('AI Memory Bank for: ' . $tenant->company_name);

        if ($key = $this->option('key')) {
            $value = $memory->get($key);
            $this->line("{$key}: " . json_encode($value, JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }

        $tabs = [
            'Profile' => $memory->profile ?? [],
            'Preferences' => $memory->preferences ?? [],
            'Campaign History' => $memory->campaign_history ?? [],
            'Performance Insights' => $memory->performance_insights ?? [],
            'Content History' => $memory->get('content_history') ?? [],
        ];

        foreach ($tabs as $tabName => $data) {
            if ($this->confirm("View {$tabName}?", true)) {
                $this->table(['Key', 'Value'], collect($data)->map(fn($v, $k) => [$k, is_array($v) ? json_encode($v) : $v]));
            }
        }

        return Command::SUCCESS;
    }

    protected function clearMemory(Tenant $tenant): int
    {
        if (!$this->confirm('Are you sure you want to clear the AI Memory Bank?')) {
            return Command::SUCCESS;
        }

        $memory = AiMemoryBank::where('tenant_id', $tenant->id)->first();

        if ($memory) {
            $memory->delete();
            $this->info('AI Memory Bank cleared.');
        } else {
            $this->info('No memory bank to clear.');
        }

        return Command::SUCCESS;
    }

    protected function exportMemory(Tenant $tenant): int
    {
        $memory = AiMemoryBank::where('tenant_id', $tenant->id)->first();

        if (!$memory) {
            $this->error('No memory bank found for this tenant.');
            return Command::FAILURE;
        }

        $filename = "ai_memory_bank_{$tenant->id}_" . now()->format('Y-m-d_H-i-s') . '.json';
        $path = storage_path("app/exports/{$filename}");

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode($memory->toArray(), JSON_PRETTY_PRINT));

        $this->info("Memory bank exported to: {$path}");
        return Command::SUCCESS;
    }
}