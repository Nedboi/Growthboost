

<?php $__env->startSection('content'); ?>
<?php
    $kpis = $data['kpis'] ?? [];
    $kpiCards = [
        ['key' => 'revenue', 'icon' => 'bi-wallet2', 'tint' => 'gb-kpi-purple', 'label' => translate('Total Revenue'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
        ['key' => 'orders', 'icon' => 'bi-bag-check', 'tint' => 'gb-kpi-blue', 'label' => translate('Total Orders'), 'url' => route('user.orders.index')],
        ['key' => 'customers', 'icon' => 'bi-people', 'tint' => 'gb-kpi-green', 'label' => translate('New Customers'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
        ['key' => 'engagement', 'icon' => 'bi-heart', 'tint' => 'gb-kpi-pink', 'label' => translate('Engagement Rate'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
    ];
    $ranges = ['today' => translate('Today'), '7d' => translate('7 days'), '30d' => translate('30 days'), '90d' => translate('90 days')];
?>


<div class="gb-greet-row">
    <div>
        <?php
            $hour = (int) date('G');
            $greeting = $hour < 12 ? translate('Good morning') : ($hour < 17 ? translate('Good afternoon') : translate('Good evening'));
        ?>
        <p><?php echo e($greeting); ?>, <?php echo e(auth_user('web')->name ?? ''); ?> 👋</p>
        <h2><?php echo e(translate('Your business at a glance')); ?></h2>
    </div>
    <a href="<?php echo e(route('user.profile')); ?>" aria-label="<?php echo e(translate('Profile')); ?>">
        <img class="gb-greet-avatar" src="<?php echo e(imageURL(@auth_user('web')->file, 'profile,user', true)); ?>"
             alt="<?php echo e(auth_user('web')->name ?? ''); ?>" data-fallback="<?php echo e(get_default_img()); ?>" />
    </a>
</div>


<div class="gb-range-row">
    <?php $__currentLoopData = $ranges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <a class="gb-tab <?php echo e(($data['range'] ?? '7d') === $key ? 'is-active' : ''); ?>"
           href="<?php echo e(route('user.home', ['range' => $key])); ?>"><?php echo e($label); ?></a>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>

<?php if(!empty($data['dashboard_error'])): ?>
    <div class="gb-alert gb-alert-warning">
        <i class="bi bi-exclamation-triangle"></i>
        <?php echo e(translate('Some dashboard data could not be loaded. Please refresh.')); ?>

    </div>
<?php endif; ?>


<div class="gb-mini-kpis">
    <?php $__currentLoopData = $kpiCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php $kpi = $kpis[$card['key']] ?? ['available' => false, 'display' => '—']; ?>
        <a class="gb-mini-kpi" href="<?php echo e($card['url']); ?>">
            <span class="gb-mk-icon <?php echo e($card['tint']); ?>"><i class="bi <?php echo e($card['icon']); ?>"></i></span>
            <span class="gb-mk-label"><?php echo e($card['label']); ?></span>
            <span class="gb-mk-value"><?php echo e($kpi['display'] ?? '—'); ?></span>
            <?php if(!empty($kpi['available']) && isset($kpi['delta']) && $kpi['delta'] !== null): ?>
                <span class="gb-mk-trend is-<?php echo e($kpi['trend'] ?? 'flat'); ?>">
                    <i class="bi bi-arrow-<?php echo e(($kpi['trend'] ?? 'flat') === 'down' ? 'down' : (($kpi['trend'] ?? '') === 'up' ? 'up-right' : 'right')); ?>-short"></i>
                    <?php echo e(abs($kpi['delta'])); ?>%
                </span>
                <span class="gb-hint-text"><?php echo e($kpi['compare_label'] ?? ''); ?></span>
            <?php elseif(empty($kpi['available'])): ?>
                <span class="gb-hint-text"><?php echo e(translate('Not enough data yet')); ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <?php if(!empty($kpis['store_visits'])): ?>
        <a class="gb-mini-kpi" href="<?php echo e(route('user.analytics.index')); ?>">
            <span class="gb-mk-icon gb-kpi-amber"><i class="bi bi-eye"></i></span>
            <span class="gb-mk-label"><?php echo e(translate('Store Visits')); ?></span>
            <span class="gb-mk-value"><?php echo e($kpis['store_visits']['display']); ?></span>
            <span class="gb-hint-text"><?php echo e(translate('Tracked events')); ?></span>
        </a>
    <?php endif; ?>
</div>


<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title"><?php echo e(translate('Revenue Overview')); ?></div>
        <a class="gb-section-link" href="<?php echo e(route('user.analytics.index', ['range' => $data['range']])); ?>"><?php echo e(translate('View all')); ?></a>
    </div>
    <?php $chart = $data['chart'] ?? []; $maxChart = max(array_column($chart, 'value'), 1); ?>
    <?php if(count($chart) > 1): ?>
        <div class="gb-chart-scroll">
            <div class="gb-chart">
                <?php $__currentLoopData = $chart; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $point): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="gb-chart-col">
                        <div class="gb-chart-bar <?php echo e($point['value'] <= 0 ? 'is-zero' : ''); ?>"
                             style="height: <?php echo e(max(3, (int) round(($point['value'] / $maxChart) * 100))); ?>%"
                             title="<?php echo e($point['display']); ?>"></div>
                        <span class="gb-chart-label"><?php echo e($point['label']); ?></span>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
    <?php else: ?>
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bar-chart-line"></i></span>
            <h5><?php echo e(translate('Not enough data for this range')); ?></h5>
            <p><?php echo e(translate('Orders placed in this period will show up here.')); ?></p>
        </div>
    <?php endif; ?>
</div>


<?php
    $aiDashboard = $data['ai_dashboard'] ?? null;
    $opportunity = $aiDashboard['top_opportunity'] ?? null;
    $recommendation = $opportunity ?: (($aiDashboard['recommendations'] ?? [])[0] ?? null);
?>
<a class="gb-rec-card <?php echo e($opportunity ? 'is-warning' : ''); ?>" href="<?php echo e(route('user.copilot.index')); ?>">
    <div class="gb-rec-title">
        <i class="bi bi-robot"></i>
        <?php echo e(translate('AI Growth Copilot')); ?>

        <i class="bi bi-chevron-right" style="margin-left:auto"></i>
    </div>
    <?php if($recommendation): ?>
        <div class="gb-rec-text"><strong><?php echo e($recommendation['title'] ?? ''); ?></strong></div>
        <div class="gb-rec-evidence"><?php echo e(\Illuminate\Support\Str::limit($recommendation['description'] ?? '', 140)); ?></div>
    <?php else: ?>
        <div class="gb-rec-text"><?php echo e(translate('Ask for recommendations on products, content and growth.')); ?></div>
    <?php endif; ?>
</a>


<?php $__currentLoopData = ($data['alerts'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $alert): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <a class="gb-row" href="<?php echo e($alert['url']); ?>">
        <span class="gb-row-icon" style="background:<?php echo e($alert['tint']); ?>;color:<?php echo e($alert['color']); ?>"><i class="bi <?php echo e($alert['icon']); ?>"></i></span>
        <span class="gb-row-body">
            <span class="gb-row-title"><?php echo e($alert['title']); ?></span>
            <span class="gb-row-sub"><?php echo e($alert['subtitle']); ?></span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>


<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title"><?php echo e(translate('Recent Orders')); ?></div>
        <a class="gb-section-link" href="<?php echo e(route('user.orders.index')); ?>"><?php echo e(translate('View all')); ?></a>
    </div>
    <?php if(($data['recent_orders'] ?? collect())->isEmpty()): ?>
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bag"></i></span>
            <h5><?php echo e(translate('No orders in this period')); ?></h5>
            <p><?php echo e(translate('Share your store to start getting orders.')); ?></p>
            <a class="gb-btn gb-btn-sm" href="<?php echo e(route('user.store.index')); ?>"><?php echo e(translate('Open Store')); ?></a>
        </div>
    <?php else: ?>
        <div class="gb-list">
            <?php $__currentLoopData = $data['recent_orders']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a class="gb-order-card" href="<?php echo e(route('user.orders.show', $order->id)); ?>">
                    <span class="gb-order-top">
                        <span class="gb-order-no">#<?php echo e($order->order_number); ?></span>
                        <span class="gb-order-amount"><?php echo e(\App\Services\Mobile\MobileDashboardService::formatMoney((float) $order->total_amount)); ?></span>
                    </span>
                    <span class="gb-order-items">
                        <?php $__currentLoopData = $order->items->take(2); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <span class="gb-badge gb-badge-gray"><?php echo e(\Illuminate\Support\Str::limit($item->product?->name ?? translate('Item'), 22)); ?></span>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php if($order->items->count() > 2): ?>
                            <span class="gb-badge gb-badge-gray">+<?php echo e($order->items->count() - 2); ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="gb-order-foot">
                        <span class="gb-badge <?php echo e($order->status === 'delivered' ? 'gb-badge-green' : ($order->status === 'cancelled' ? 'gb-badge-red' : 'gb-badge-blue')); ?>"><?php echo e(ucfirst($order->status)); ?></span>
                        <span class="gb-hint-text"><?php echo e($order->created_at->diffForHumans()); ?></span>
                    </span>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
</div>



<?php $store = $data['store'] ?? null; ?>
<?php if($store): ?>
    <a class="gb-card gb-store-summary" href="<?php echo e(route('user.store.index')); ?>">
        <span class="gb-ss-icon"><i class="bi bi-shop"></i></span>
        <span class="gb-row-body">
            <span class="gb-ss-name"><?php echo e($store['name']); ?></span>
            <span class="gb-ss-sub"><?php echo e($store['url']); ?></span>
            <span class="gb-ss-stats">
                <span class="gb-badge <?php echo e($store['status'] === 'connected' ? 'gb-badge-green' : ($store['status'] === 'error' ? 'gb-badge-red' : 'gb-badge-amber')); ?>"><?php echo e(ucfirst($store['status'])); ?></span>
                <span class="gb-hint-text"><?php echo e($store['product_count']); ?> <?php echo e(translate('products')); ?> · <?php echo e($store['order_count']); ?> <?php echo e(translate('orders')); ?></span>
            </span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
<?php else: ?>
    <a class="gb-card gb-store-summary" href="<?php echo e(route('user.store.index')); ?>">
        <span class="gb-ss-icon"><i class="bi bi-shop-window"></i></span>
        <span class="gb-row-body">
            <span class="gb-ss-name"><?php echo e(translate('Connect your store')); ?></span>
            <span class="gb-ss-sub"><?php echo e(translate('Sync products and orders from your commerce platform.')); ?></span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
<?php endif; ?>


<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title"><?php echo e(translate('Top Products')); ?></div>
        <a class="gb-section-link" href="<?php echo e(route('user.store.index')); ?>"><?php echo e(translate('View all')); ?></a>
    </div>
    <?php if(($data['top_products'] ?? collect())->isEmpty()): ?>
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-box-seam"></i></span>
            <h5><?php echo e(translate('No products yet')); ?></h5>
            <p><?php echo e(translate('Add your first product to start selling.')); ?></p>
            <a class="gb-btn gb-btn-sm" href="<?php echo e(route('user.store.product.create')); ?>"><?php echo e(translate('Add Product')); ?></a>
        </div>
    <?php else: ?>
        <div class="gb-product-grid">
            <?php $__currentLoopData = $data['top_products']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $product): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a class="gb-product-card" href="<?php echo e(route('user.store.product.show', $product->id)); ?>">
                    <img src="<?php echo e($product->image_url ?? get_default_img()); ?>" alt="<?php echo e($product->name); ?>"
                         data-fallback="<?php echo e(get_default_img()); ?>" />
                    <div class="gb-pc-body">
                        <div class="gb-product-name"><?php echo e($product->name); ?></div>
                        <div class="gb-product-price"><?php echo e(\App\Services\Mobile\MobileDashboardService::formatMoney((float) $product->price)); ?></div>
                        <div class="gb-product-stock"><?php echo e($product->total_sold); ?> <?php echo e(translate('sold')); ?> · <?php echo e($product->stock); ?> <?php echo e(translate('in stock')); ?></div>
                    </div>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
</div>



<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title"><?php echo e(translate('Top Content')); ?></div>
        <a class="gb-section-link" href="<?php echo e(route('user.analytics.index')); ?>"><?php echo e(translate('Analytics')); ?></a>
    </div>
    <?php if(($data['top_content'] ?? collect())->isEmpty()): ?>
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-megaphone"></i></span>
            <h5><?php echo e(translate('No published posts yet')); ?></h5>
            <p><?php echo e(translate('Create and publish content to see performance here.')); ?></p>
            <a class="gb-btn gb-btn-sm" href="<?php echo e(route('user.create.post')); ?>"><?php echo e(translate('Create Post')); ?></a>
        </div>
    <?php else: ?>
        <div class="gb-list">
            <?php $__currentLoopData = $data['top_content']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $post): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a class="gb-row" href="<?php echo e(route('user.social.post.show', $post->uid)); ?>">
                    <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-send"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title"><?php echo e(\Illuminate\Support\Str::limit($post->content ?: translate('Media post'), 60)); ?></span>
                        <span class="gb-row-sub">
                            <?php echo e(ucfirst($post->account?->platform?->name ?? translate('Social'))); ?>

                            · <?php echo e($post->created_at->diffForHumans()); ?>

                        </span>
                    </span>
                    <?php if($post->postAnalytic): ?>
                        <span class="gb-row-end">
                            <span class="gb-badge gb-badge-green"><?php echo e((int) ($post->postAnalytic->likes + $post->postAnalytic->shares)); ?> <?php echo e(translate('eng.')); ?></span>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
</div>


<div class="gb-quick-actions-row">
    <a class="gb-btn gb-btn-outline" href="<?php echo e(route('user.create.post')); ?>"><i class="bi bi-send"></i> <?php echo e(translate('Post')); ?></a>
    <a class="gb-btn gb-btn-outline" href="<?php echo e(route('user.store.product.create')); ?>"><i class="bi bi-plus-box"></i> <?php echo e(translate('Product')); ?></a>
    <a class="gb-btn gb-btn-outline" href="<?php echo e(route('user.copilot.index')); ?>"><i class="bi bi-robot"></i> <?php echo e(translate('Ask AI')); ?></a>
</div>

<?php $__env->stopSection(); ?>


<?php echo $__env->make('layouts.gbapp', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?><?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/user/app/home.blade.php ENDPATH**/ ?>