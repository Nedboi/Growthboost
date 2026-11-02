@extends('layouts.master')

@section('content')
    <div class="i-card-md mb-4">
        <div class="card-header">
            <h4 class="card-title">{{ $store->store_name }}</h4>
            <div class="d-flex gap-2">
                <a href="{{ route('user.nazmart.store.index') }}" class="i-btn btn--sm light circle"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
                @if($store->storefront_url)
                    <a href="{{ route('user.nazmart.store.storefront', $store->uid) }}" target="_blank" rel="noopener" class="i-btn btn--sm info circle">{{ translate('Open Storefront') }}</a>
                @endif
                @if($store->isActive())
                    <a href="{{ route('user.nazmart.store.open', $store->uid) }}" class="i-btn btn--sm success circle">{{ translate('Manage in Nazmart') }}</a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <small class="text-muted d-block">{{ translate('Status') }}</small>
                    <span class="badge {{ $store->status === 'active' ? 'bg-success' : ($store->status === 'failed' ? 'bg-danger' : 'bg-warning') }}">{{ ucfirst(str_replace('_', ' ', $store->status)) }}</span>
                </div>
                <div class="col-md-3 mb-3">
                    <small class="text-muted d-block">{{ translate('Storefront URL') }}</small>
                    {{ $store->storefront_url ?? translate('Pending') }}
                </div>
                <div class="col-md-3 mb-3">
                    <small class="text-muted d-block">{{ translate('Theme') }}</small>
                    {{ $store->theme ?? '—' }}
                </div>
                <div class="col-md-3 mb-3">
                    <small class="text-muted d-block">{{ translate('Last synchronization') }}</small>
                    {{ $store->last_sync_at ? $store->last_sync_at->toDateTimeString() : translate('Never') }}
                </div>
            </div>
            @if($store->last_error)
                <div class="alert alert-danger mb-0">{{ translate('Connection/provisioning error') }}: {{ $store->last_error }}</div>
            @endif
        </div>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }} <a href="{{ route('user.nazmart.store.show', $store->uid) }}">{{ translate('Retry') }}</a></div>
    @elseif(!$store->isActive())
        <div class="i-card-md"><div class="card-body text-center text-muted py-5">
            <i class="bi bi-hourglass-split fs-1"></i>
            <p class="mt-2">{{ translate('Live data will appear once the store is active.') }}</p>
        </div></div>
    @else
        <div class="row">
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="i-card"><div class="card-body">
                    <h5 class="card-title">{{ translate('Sales (last 30 days)') }}</h5>
                    @if($analytics)
                        <p class="mb-1"><strong>{{ number_format((float)($analytics['revenue'] ?? 0), 2) }}</strong> {{ translate('revenue') }}</p>
                        <p class="mb-1">{{ $analytics['orders'] ?? 0 }} {{ translate('completed orders') }}</p>
                        <p class="mb-1 text-muted small">{{ translate('Avg. order value') }}: {{ number_format((float)($analytics['average_order_value'] ?? 0), 2) }}</p>
                        <p class="mb-0 text-muted small">{{ translate('Range') }}: {{ $analytics['range']['start'] ?? '?' }} → {{ $analytics['range']['end'] ?? '?' }}</p>
                        <p class="mb-0 text-muted small">{{ translate('Source') }}: {{ $analytics['source'] ?? 'nazmart' }} · {{ $analytics['generated_at'] ?? '' }}</p>
                    @else
                        <p class="text-muted mb-0">{{ translate('No analytics available.') }}</p>
                    @endif
                </div></div>
            </div>
            <div class="col-lg-8 col-md-6 mb-4">
                <div class="i-card"><div class="card-body">
                    <h5 class="card-title">{{ translate('Recent Orders') }}</h5>
                    @php $orderList = $orders['orders'] ?? []; @endphp
                    @if(empty($orderList))
                        <p class="text-muted mb-0">{{ translate('No orders yet.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead><tr>
                                    <th>{{ translate('Order') }}</th><th>{{ translate('Customer') }}</th><th>{{ translate('Total') }}</th><th>{{ translate('Payment') }}</th><th>{{ translate('Status') }}</th><th>{{ translate('Date') }}</th>
                                </tr></thead>
                                <tbody>
                                @foreach($orderList as $order)
                                    <tr>
                                        <td>#{{ $order['uid'] ?? $order['id'] }}</td>
                                        <td>{{ $order['customer']['name'] ?? '—' }}</td>
                                        <td>{{ $order['total'] !== null ? number_format((float)$order['total'], 2) : '—' }}</td>
                                        <td>{{ $order['payment_status'] ?? '—' }}</td>
                                        <td>{{ $order['status'] ?? '—' }}</td>
                                        <td class="text-muted small">{{ \Illuminate\Support\Str::of($order['created_at'] ?? '')->before('T') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div></div>
            </div>

            <div class="col-12">
                <div class="i-card"><div class="card-body">
                    <h5 class="card-title">{{ translate('Products') }}</h5>
                    @php $productList = $products['products'] ?? []; @endphp
                    @if(empty($productList))
                        <p class="text-muted mb-0">{{ translate('No products yet. Create one from a product post or in the Nazmart panel.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead><tr>
                                    <th>{{ translate('Product') }}</th><th>{{ translate('Price') }}</th><th>{{ translate('Status') }}</th><th>{{ translate('URL') }}</th>
                                </tr></thead>
                                <tbody>
                                @foreach($productList as $product)
                                    <tr>
                                        <td>{{ $product['name'] }}</td>
                                        <td>{{ $product['price'] !== null ? number_format((float)$product['price'], 2) : '—' }}</td>
                                        <td><span class="badge {{ ($product['status'] ?? '') === 'published' ? 'bg-success' : 'bg-secondary' }}">{{ $product['status'] ?? '—' }}</span></td>
                                        <td>
                                            @if($product['product_url'])
                                                <a href="{{ $product['product_url'] }}" target="_blank" rel="noopener">{{ translate('View') }}</a>
                                            @else — @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div></div>
            </div>
        </div>
    @endif
@endsection

