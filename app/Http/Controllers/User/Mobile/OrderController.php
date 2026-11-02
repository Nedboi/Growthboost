<?php

namespace App\Http\Controllers\User\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Mobile\MobileDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Screen 6 — Orders (mobile).
 *
 * Tenant-scoped order history with search, status filters, pagination and
 * fulfillment status updates. Payment status is kept separate from
 * fulfillment status; customer PII beyond the customer's name is never
 * exposed in the response.
 */
class OrderController extends Controller
{
    /** Fulfillment statuses this backend supports updating to. */
    protected const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    public function index(Request $request): View
    {
        $user   = auth_user('web');
        $tid    = (int) $user->tenant_id;
        $status = strtolower(trim((string) $request->input('status', 'all')));
        $search = trim((string) $request->input('q'));

        $query = Order::with('items.product')->forTenant($tid);

        // Status tabs are driven by the statuses actually present in data.
        $statusCounts = Order::forTenant($tid)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        if ($status !== 'all' && in_array($status, self::STATUSES, true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->search($search);
        }

        $orders = $query->latest()->paginate(10)->appends($request->query());

        return view('user.app.orders.index', [
            'meta_data'    => ['title' => translate('Orders')],
            'orders'       => $orders,
            'statusCounts' => $statusCounts,
            'status'       => $status,
            'search'       => $search,
            'statuses'     => self::STATUSES,
            'money'        => static fn ($v) => MobileDashboardService::formatMoney((float) $v),
        ]);
    }

    public function show(int $orderId): View
    {
        return view('user.app.orders.show', [
            'meta_data' => ['title' => translate('Order')],
            'order'     => $this->ownedOrder($orderId),
            'statuses'  => self::STATUSES,
            'money'     => static fn ($v) => MobileDashboardService::formatMoney((float) $v),
        ]);
    }

    /** Persist a fulfillment status change (confirmation happens in UI). */
    public function updateStatus(Request $request, int $orderId): RedirectResponse
    {
        $order = $this->ownedOrder($orderId);

        $request->validate([
            'status' => 'required|in:'.implode(',', self::STATUSES),
        ]);

        $new = $request->input('status');
        if ($order->status === $new) {
            return back()->with(response_status('The order is already in this state.', 'error'));
        }

        $order->status = $new;
        $order->save();

        return redirect()->route('user.orders.show', $order->id)
            ->with(response_status('Order marked as '.$new.'.'));
    }

    protected function ownedOrder(int $orderId): Order
    {
        $order = Order::with('items.product')->find($orderId);
        abort_unless($order && (int) $order->tenant_id === (int) auth_user('web')->tenant_id, 403);

        return $order;
    }
}
