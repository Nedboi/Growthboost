<?php

namespace App\Repositories;

use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GrowthExchangeRepository
{
    public function create(array $data): GrowthExchangeRequest
    {
        return GrowthExchangeRequest::create($data);
    }

    public function findById(int $id): ?GrowthExchangeRequest
    {
        return GrowthExchangeRequest::with(['tenantOne', 'tenantTwo', 'requestedBy', 'acceptedBy'])->find($id);
    }

    public function update(GrowthExchangeRequest $request, array $data): bool
    {
        return $request->update($data);
    }

    public function delete(GrowthExchangeRequest $request): bool
    {
        return $request->delete();
    }

    public function getPendingRequestsForTenant(int $tenantId): LengthAwarePaginator
    {
        return GrowthExchangeRequest::byStatus('pending')
            ->where('tenant_one', $tenantId)
            ->orWhere('tenant_two', $tenantId)
            ->with(['tenantOne', 'tenantTwo'])
            ->latest()
            ->paginate(20);
    }

    public function getCompletedExchanges(int $tenantId): LengthAwarePaginator
    {
        return GrowthExchangeRequest::byStatus('completed')
            ->where('tenant_one', $tenantId)
            ->orWhere('tenant_two', $tenantId)
            ->with(['tenantOne', 'tenantTwo'])
            ->latest()
            ->paginate(20);
    }

    public function getActiveRequests(int $tenantId): \Illuminate\Support\Collection
    {
        return GrowthExchangeRequest::where('status', 'pending')
            ->where(function ($q) use ($tenantId) {
                $q->where('tenant_one', $tenantId)
                    ->orWhere('tenant_two', $tenantId);
            })
            ->with(['tenantOne', 'tenantTwo'])
            ->get();
    }

    public function acceptRequest(int $requestId, int $userId): bool
    {
        $request = GrowthExchangeRequest::find($requestId);
        if (!$request) {
            return false;
        }

        $request->accept($userId);
        return true;
    }

    public function completeRequest(int $requestId): bool
    {
        $request = GrowthExchangeRequest::find($requestId);
        if (!$request || !$request->isAccepted()) {
            return false;
        }

        $request->complete();
        return true;
    }

    public function declineRequest(int $requestId): bool
    {
        $request = GrowthExchangeRequest::find($requestId);
        if (!$request) {
            return false;
        }

        $request->decline();
        return true;
    }

    public function cancelRequest(int $requestId): bool
    {
        $request = GrowthExchangeRequest::find($requestId);
        if (!$request || in_array($request->status, ['accepted', 'completed', 'declined', 'cancelled'])) {
            return false;
        }

        $request->cancel();
        return true;
    }

    public function sendExchangeRequest(Tenant $from, Tenant $to, int $requestedById, ?string $message = null): GrowthExchangeRequest
    {
        return GrowthExchangeRequest::create([
            'tenant_one' => $from->id,
            'tenant_two' => $to->id,
            'status' => 'pending',
            'message' => $message,
            'requested_by' => $requestedById,
        ]);
    }

    public function hasExistingRequest(int $tenantOneId, int $tenantTwoId): bool
    {
        return GrowthExchangeRequest::where(function ($q) use ($tenantOneId, $tenantTwoId) {
            $q->where('tenant_one', $tenantOneId)
                ->where('tenant_two', $tenantTwoId)
                ->orWhere(function ($subQ) use ($tenantOneId, $tenantTwoId) {
                    $subQ->where('tenant_one', $tenantTwoId)
                        ->where('tenant_two', $tenantOneId);
                });
        })
            ->whereNotIn('status', ['cancelled', 'declined', 'completed'])
            ->exists();
    }
}