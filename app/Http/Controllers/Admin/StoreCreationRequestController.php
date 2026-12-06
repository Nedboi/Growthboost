<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreCreationRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StoreCreationRequestController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(StoreCreationRequest::class, 'request');
    }

    public function index(Request $request)
    {
        $query = StoreCreationRequest::with(['user', 'tenant', 'reviewer'])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('store_name', 'like', "%{$search}%")
                  ->orWhere('requested_subdomain', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        $requests = $query->paginate(25);

        $stats = [
            'total'      => StoreCreationRequest::count(),
            'pending'    => StoreCreationRequest::where('status', StoreCreationRequest::STATUS_PENDING)->count(),
            'approved'   => StoreCreationRequest::where('status', StoreCreationRequest::STATUS_APPROVED)->count(),
            'rejected'   => StoreCreationRequest::where('status', StoreCreationRequest::STATUS_REJECTED)->count(),
            'completed'  => StoreCreationRequest::where('status', StoreCreationRequest::STATUS_COMPLETED)->count(),
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'requests' => $requests->items(),
                'stats'    => $stats,
                'pagination' => $requests->only(['current_page', 'last_page', 'per_page', 'total']),
            ]);
        }

        return view('admin.store-creation.list', [
            'requests' => $requests,
            'stats'    => $stats,
            'meta_data' => ['title' => translate('Store Creation Requests')],
        ]);
    }

    public function show(Request $request, StoreCreationRequest $storeRequest)
    {
        $storeRequest->load(['user', 'tenant', 'reviewer', 'storeLink']);

        if ($request->expectsJson()) {
            return response()->json([
                'request' => $storeRequest,
                'store_link' => $storeRequest->storeLink,
            ]);
        }

        return view('admin.store-creation.show', [
            'request' => $storeRequest,
            'meta_data' => ['title' => translate('Store Creation Request') . ' - ' . $storeRequest->store_name],
        ]);
    }

    public function approve(Request $request, StoreCreationRequest $storeRequest)
    {
        $request->validate([
            'admin_notes' => 'nullable|string|max:500',
        ]);

        $storeRequest->update([
            'status'      => StoreCreationRequest::STATUS_APPROVED,
            'reviewed_by' => auth('admin')->id(),
            'reviewed_at' => now(),
            'admin_notes' => $request->input('admin_notes'),
        ]);

        Log::info('Admin approved store creation request', [
            'admin_id' => auth('admin')->id(),
            'request_id' => $storeRequest->id,
            'user_id' => $storeRequest->user_id,
        ]);

        return $request->expectsJson()
            ? response()->json(['status' => 'approved'])
            : back()->with('success', translate('Store creation request approved.'));
    }

    public function reject(Request $request, StoreCreationRequest $storeRequest)
    {
        $request->validate([
            'admin_notes' => 'required|string|max:500',
        ]);

        $storeRequest->update([
            'status'      => StoreCreationRequest::STATUS_REJECTED,
            'reviewed_by' => auth('admin')->id(),
            'reviewed_at' => now(),
            'admin_notes' => $request->input('admin_notes'),
        ]);

        Log::info('Admin rejected store creation request', [
            'admin_id' => auth('admin')->id(),
            'request_id' => $storeRequest->id,
            'user_id' => $storeRequest->user_id,
        ]);

        return $request->expectsJson()
            ? response()->json(['status' => 'rejected'])
            : back()->with('success', translate('Store creation request rejected.'));
    }
}
