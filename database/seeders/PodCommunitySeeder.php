<?php namespace Database\Seeders;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PodCommunitySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->warn('PodCommunitySeeder skipped in production.');
            return;
        }
        $tenant = Tenant::first();
        if (!$tenant) { $this->command->warn('No tenant found; skipping.'); return; }
        $pod = Community::firstOrCreate(['slug' => 'lagosvendor-pod'], [
            'tenant_id' => $tenant->id, 'name' => 'LagosVendor POD',
            'description' => 'Discovery community for Lagos vendors. New Instagram/Facebook/TikTok posts appear here with notifications.',
            'is_public' => true, 'requires_approval' => false, 'status' => 'active',
            'visibility' => 'public', 'join_policy' => 'open', 'uid' => (string) Str::uuid(),
        ]);
        foreach (['Matthew', 'Clark', 'Henry'] as $name) {
            $user = User::where('tenant_id', $tenant->id)->where('name', 'like', '%'.$name.'%')->first();
            if (!$user) {
                $user = User::where('tenant_id', $tenant->id)->orderBy('id')->skip(array_search($name, ['Matthew','Clark','Henry']))->first();
            }
            if (!$user) continue;
            CommunityMember::firstOrCreate(['community_id' => $pod->id, 'user_id' => $user->id], [
                'role' => 'member', 'status' => 'approved', 'joined_at' => now(), 'approved_at' => now(),
            ]);
        }
        $this->command->info('LagosVendor POD ready: '.$pod->name);
    }
}