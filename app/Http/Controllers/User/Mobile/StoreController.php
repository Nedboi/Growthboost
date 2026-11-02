<?php

namespace App\Http\Controllers\User\Mobile;

use App\Contracts\WebsiteConnectorInterface;
use App\Http\Controllers\Controller;
use App\Models\ConnectedWebsite;
use App\Models\Order;
use App\Models\Product;
use App\Services\Mobile\MobileDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Screen 5 — In-app store management (mobile).
 *
 * Source of truth: BeePost's ConnectedWebsite holds the store record and
 * tenant commerce tables (products / orders) hold catalogue + orders.
 * The connector (e.g. Nazmart) synchronises products on demand — all
 * mutations here are tenant-scoped and validated server-side.
 */
class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $user   = auth_user('web');
        $tenant = $user->tenant;
        $tid    = (int) $user->tenant_id;

        $store = ConnectedWebsite::where('tenant_id', $tid)
            ->orderByRaw("CASE status WHEN 'connected' THEN 1 WHEN 'pending' THEN 2 WHEN 'error' THEN 3 WHEN 'disconnected' THEN 4 ELSE 5 END")
            ->latest()
            ->first();

        $filter = $request->input('filter');
        $search = trim((string) $request->input('q'));

        $query = Product::forTenant($tid)->latest();
        if ($filter === 'low-stock') {
            $query->where('status', 'active')->where('stock', '<=', 10);
        }
        if ($search !== '') {
            $query->search($search);
        }

        $products = $query->paginate(10)->appends($request->query());

        // Real 30-day performance (same honest KPI logic as the dashboard).
        $stats = ['revenue' => null, 'orders' => 0, 'product_count' => Product::forTenant($tid)->count()];
        try {
            if ($tenant) {
                $built = (new MobileDashboardService($tenant, 30))->build();
                $stats['revenue'] = $built['kpis']['revenue']['display'] ?? null;
                $stats['orders']  = (int) ($built['kpis']['orders']['value'] ?? 0);
            }
        } catch (\Throwable $e) {
            // Keep nulls — never fabricate figures.
        }
        $stats['orders_total'] = Order::forTenant($tid)->count();

        return view('user.app.store.index', [
            'meta_data'   => ['title' => translate('Store')],
            'store'       => $store,
            'products'    => $products,
            'topProducts' => Product::forTenant($tid)->active()->orderByDesc('total_sold')->orderByDesc('views')
                ->take(5)->get(),
            'stats'       => $stats,
            'filter'      => $filter,
            'search'      => $search,
            'money'       => static fn ($v) => MobileDashboardService::formatMoney((float) $v),
        ]);
    }

    public function productShow(int $productId): View
    {
        return view('user.app.store.product', [
            'meta_data' => ['title' => translate('Product')],
            'product'   => $this->ownedProduct($productId),
            'money'     => static fn ($v) => MobileDashboardService::formatMoney((float) $v),
        ]);
    }

    public function productCreate(): View
    {
        return view('user.app.store.product_form', [
            'meta_data' => ['title' => translate('Add Product')],
            'product'   => new Product(),
        ]);
    }

    public function productStore(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $tid  = (int) $user->tenant_id;

        $validated = $this->validateProduct($request);

        // Duplicate prevention: same product name in this tenant = reject.
        $duplicate = Product::forTenant($tid)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($validated['name'])])
            ->first();
        if ($duplicate) {
            return back()->with(response_status(
                'A product with this name already exists in your store. Edit it instead of creating a duplicate.',
                'error'
            ))->withInput();
        }

        $data = $validated;
        $data['tenant_id']     = $tid;
        $data['slug']          = $this->uniqueSlug($validated['name']);
        $data['regular_price'] = $validated['price'];
        $data['currency']      = $this->defaultCurrency();
        $data['stock']         = (int) ($validated['stock'] ?? 0);
        $data['in_stock']      = $data['stock'] > 0;

        if (($imageUrl = $this->storeUploadedImage($request))) {
            $data['images'] = [$imageUrl];
        }

        $product = Product::create($data);

        return redirect()->route('user.store.product.show', $product->id)
            ->with(response_status('Product added to your store.'));
    }

    public function productEdit(int $productId): View
    {
        return view('user.app.store.product_form', [
            'meta_data' => ['title' => translate('Edit Product')],
            'product'   => $this->ownedProduct($productId),
        ]);
    }

    public function productUpdate(Request $request, int $productId): RedirectResponse
    {
        $product   = $this->ownedProduct($productId);
        $user      = auth_user('web');
        $validated = $this->validateProduct($request);

        $duplicate = Product::forTenant((int) $user->tenant_id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($validated['name'])])
            ->where('id', '!=', $product->id)
            ->first();
        if ($duplicate) {
            return back()->with(response_status('Another product in your store already uses this name.', 'error'))
                ->withInput();
        }

        $data = $validated;
        if ($product->name !== $validated['name']) {
            $data['slug'] = $this->uniqueSlug($validated['name'], $product->id);
        }
        $data['regular_price'] = $validated['price'];
        $data['stock']         = (int) ($validated['stock'] ?? $product->stock);
        $data['in_stock']      = $data['stock'] > 0;

        if (($imageUrl = $this->storeUploadedImage($request))) {
            $images        = is_array($product->images) ? $product->images : [];
            $data['images'] = array_merge([$imageUrl], $images);
        }

        $product->update($data);

        return redirect()->route('user.store.product.show', $product->id)
            ->with(response_status('Product updated successfully.'));
    }

    /** Persist an inventory adjustment (stock levels + low-stock threshold). */
    public function inventoryUpdate(Request $request, int $productId): RedirectResponse
    {
        $product = $this->ownedProduct($productId);

        $validated = $request->validate([
            'stock'     => 'required|integer|min:0|max:10000000',
            'min_stock' => 'nullable|integer|min:0|max:1000000',
        ]);

        $product->update([
            'stock'     => (int) $validated['stock'],
            'min_stock' => isset($validated['min_stock']) && $validated['min_stock'] !== null
                ? (int) $validated['min_stock']
                : $product->min_stock,
            'in_stock'  => (int) $validated['stock'] > 0,
        ]);

        return back()->with(response_status('Inventory updated.'));
    }

    /**
     * Re-sync catalogue from the connected commerce connector (e.g. Nazmart).
     * Success is only reported after the connector actually returns counts.
     */
    public function sync(Request $request, int $storeId): RedirectResponse
    {
        $user  = auth_user('web');
        $store = ConnectedWebsite::where('tenant_id', (int) $user->tenant_id)->find($storeId);
        abort_unless($store, 404);

        $this->authorize('sync', $store);

        try {
            $connector = app(WebsiteConnectorInterface::class, ['website' => $store]);

            $products = $connector->syncProducts();
            $categories = $connector->syncCategories();
            $media = $connector->syncMedia();

            $store->update([
                'last_sync_at'       => now(),
                'last_error_at'      => null,
                'last_error_message' => null,
            ]);

            return back()->with(response_status(sprintf(
                'Sync complete: %d products, %d categories, %d media items.',
                $products->count(),
                $categories->count(),
                $media->count()
            )));
        } catch (\Throwable $e) {
            Log::warning('Store sync failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            $store->update([
                'last_error_at'      => now(),
                'last_error_message' => Str::limit($e->getMessage(), 255),
            ]);

            return back()->with(response_status(
                'Sync failed: '.$e->getMessage().'. Check the store connection and try again.',
                'error'
            ));
        }
    }

    /* ------------------------------------------------------------------ *
     * Helpers
     * ------------------------------------------------------------------ */

    protected function validateProduct(Request $request): array
    {
        return $request->validate([
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'price'       => 'required|numeric|min:0|max:100000000',
            'stock'       => 'nullable|integer|min:0|max:10000000',
            'category'    => 'nullable|string|max:100',
            'status'      => 'sometimes|in:active,inactive,draft,archived',
            'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:4096',
        ]);
    }

    protected function ownedProduct(int $productId): Product
    {
        $product = Product::find($productId);
        abort_unless($product && (int) $product->tenant_id === (int) auth_user('web')->tenant_id, 403);

        return $product;
    }

    protected function storeUploadedImage(Request $request): ?string
    {
        if (!$request->hasFile('image') || !$request->file('image')->isValid()) {
            return null;
        }

        $path = $request->file('image')->store('products', 'public');

        return '/storage/'.$path;
    }

    protected function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i    = 1;

        while (Product::where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.($i++);
        }

        return $slug;
    }

    protected function defaultCurrency(): string
    {
        try {
            return strtoupper((string) (base_currency()->code ?? 'USD'));
        } catch (\Throwable $e) {
            return 'USD';
        }
    }
}
