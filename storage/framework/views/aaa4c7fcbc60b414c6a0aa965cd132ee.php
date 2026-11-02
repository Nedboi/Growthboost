<!DOCTYPE html>
<html lang="<?php echo e(App::getLocale()); ?>">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>" />
    <meta name="theme-color" content="#7f56d9" />

    <title><?php echo e(site_settings('user_site_name', site_settings('site_name'))); ?> <?php echo e(site_settings('title_separator')); ?> <?php echo e(Arr::get($meta_data, 'title', 'Dashboard')); ?></title>
    <?php echo $__env->make('partials.meta_content', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>

    <link nonce="<?php echo e(csp_nonce()); ?>" rel="shortcut icon" href="<?php echo e(imageURL(@site_logo('favicon')->file, 'favicon', true)); ?>">
    <?php echo $__env->make('partials.pwa', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/global/css/bootstrap.min.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/global/css/bootstrap-icons.min.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/frontend/css/root.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/frontend/css/common.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/frontend/css/custom.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/frontend/css/dashboard.css')); ?>" rel="stylesheet" type="text/css" />
    <link nonce="<?php echo e(csp_nonce()); ?>" href="<?php echo e(asset('assets/frontend/css/gbapp.css')); ?>" rel="stylesheet" type="text/css" />
    <?php echo $__env->yieldPushContent('styles'); ?>
    <?php echo $__env->yieldPushContent('style-include'); ?>
</head>
<body class="gb-shell">
<?php
    $gbUser = auth_user('web');
    $gbNotiCount = 0;
    try {
        $gbNotiCount = \App\Models\Notification::where('notificationable_type', 'App\Models\User')
            ->where('notificationable_id', $gbUser?->id)
            ->unread()
            ->count();
    } catch (\Throwable $e) {
        $gbNotiCount = 0;
    }
    $gbFlashes = [
        'success' => session('success'),
        'error' => session('error'),
        'message' => session('message'),
        'info' => session('info'),
        'warning' => session('warning'),
    ];
?>

<div id="gbOffline" class="gb-offline"><i class="bi bi-wifi-off"></i> <?php echo e(translate('You are offline. Some actions may fail until you reconnect.')); ?></div>


<?php $__currentLoopData = $gbFlashes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gbKey => $gbMsg): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php if($gbMsg): ?>
        <div class="gb-hidden" data-gb-flash="<?php echo e($gbMsg); ?>" data-gb-flash-type="<?php echo e($gbKey === 'success' ? 'success' : ($gbKey === 'error' || $gbKey === 'warning' ? 'error' : 'info')); ?>"></div>
    <?php endif; ?>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php if($errors->any()): ?>
    <div class="gb-hidden" data-gb-flash="<?php echo e($errors->first()); ?>" data-gb-flash-type="error"></div>
<?php endif; ?>


<aside class="gb-sidebar" id="gbSidebar">
    <div class="gb-sidebar-head">
        <a href="<?php echo e(route('user.home')); ?>" class="gb-appbar-logo">Growth<span class="gb-logo-boost">Boost</span><span class="gb-logo-ai">AI</span></a>
        <button class="gb-appbar-btn" data-gb-menu-close type="button" aria-label="<?php echo e(translate('Close menu')); ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="gb-sidebar-user">
        <img src="<?php echo e(imageURL(@$gbUser->file, 'profile,user', true)); ?>" alt="<?php echo e($gbUser->name ?? ''); ?>"
             data-fallback="<?php echo e(get_default_img()); ?>" />
        <div>
            <div class="gb-su-name"><?php echo e($gbUser->name ?? translate('Merchant')); ?></div>
            <div class="gb-su-sub"><?php echo e($gbUser->email ?? ''); ?></div>
        </div>
    </div>

    <a class="gb-side-link <?php echo e(request()->routeIs('user.home') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.home')); ?>"><i class="bi bi-house-door"></i> <?php echo e(translate('Home')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.content.*', 'user.social.post.*', 'user.ai.content.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.content.index')); ?>"><i class="bi bi-file-earmark-text"></i> <?php echo e(translate('Content')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.create.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.create.index')); ?>"><i class="bi bi-plus-circle"></i> <?php echo e(translate('Create')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.pod.*', 'user.communities.*', 'user.pods.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.pod.index')); ?>"><i class="bi bi-people"></i> <?php echo e(translate('POD Community')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.store.*', 'user.orders.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.store.index')); ?>"><i class="bi bi-shop"></i> <?php echo e(translate('Store')); ?></a>

    <div class="gb-nav-group-label"><?php echo e(translate('Insights')); ?></div>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.analytics.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.analytics.index')); ?>"><i class="bi bi-graph-up-arrow"></i> <?php echo e(translate('Analytics')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.copilot.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.copilot.index')); ?>"><i class="bi bi-robot"></i> <?php echo e(translate('AI Growth Copilot')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.orders.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.orders.index')); ?>"><i class="bi bi-receipt"></i> <?php echo e(translate('Orders')); ?></a>

    <div class="gb-nav-group-label"><?php echo e(translate('Account')); ?></div>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.notification') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.notification')); ?>">
        <i class="bi bi-bell"></i> <?php echo e(translate('Notifications')); ?>

        <?php if($gbNotiCount > 0): ?><span class="gb-side-count"><?php echo e($gbNotiCount); ?></span><?php endif; ?>
    </a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.social.account.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.social.account.list')); ?>"><i class="bi bi-plug"></i> <?php echo e(translate('Integrations')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.plan') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.plan')); ?>"><i class="bi bi-credit-card"></i> <?php echo e(translate('Subscription')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.ticket.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.ticket.list')); ?>"><i class="bi bi-life-preserver"></i> <?php echo e(translate('Help & Support')); ?></a>
    <a class="gb-side-link <?php echo e(request()->routeIs('user.profile', 'user.settings.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.profile')); ?>"><i class="bi bi-person-gear"></i> <?php echo e(translate('Profile & Settings')); ?></a>
    <a class="gb-side-link" href="<?php echo e(route('user.logout')); ?>" data-confirm="<?php echo e(translate('Are you sure you want to log out?')); ?>"><i class="bi bi-box-arrow-right"></i> <?php echo e(translate('Logout')); ?></a>
</aside>
<div class="gb-sidebar-overlay" id="gbSidebarOverlay"></div>

<div class="gb-main">
    <header class="gb-appbar">
        <button class="gb-appbar-btn gb-menu-btn" data-gb-menu type="button" aria-label="<?php echo e(translate('Open menu')); ?>"><i class="bi bi-list"></i></button>
        <a href="<?php echo e(route('user.home')); ?>" class="gb-appbar-logo">Growth<span class="gb-logo-boost">Boost</span><span class="gb-logo-ai">AI</span></a>
        <span class="gb-appbar-spacer"></span>
        <a class="gb-appbar-btn" href="<?php echo e(route('user.notification')); ?>" aria-label="<?php echo e(translate('Notifications')); ?>">
            <i class="bi bi-bell"></i>
            <?php if($gbNotiCount > 0): ?><span class="gb-dot-badge"><?php echo e($gbNotiCount > 99 ? '99+' : $gbNotiCount); ?></span><?php endif; ?>
        </a>
        <a href="<?php echo e(route('user.profile')); ?>" aria-label="<?php echo e(translate('Profile')); ?>">
            <img class="gb-appbar-avatar" src="<?php echo e(imageURL(@$gbUser->file, 'profile,user', true)); ?>" alt="<?php echo e($gbUser->name ?? ''); ?>" data-fallback="<?php echo e(get_default_img()); ?>" />
        </a>
    </header>

    <main class="gb-content">
        <?php echo $__env->yieldContent('content'); ?>
    </main>
</div>


<nav class="gb-bnav" aria-label="<?php echo e(translate('Primary')); ?>">
    <a class="gb-bnav-item <?php echo e(request()->routeIs('user.home') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.home')); ?>">
        <i class="bi bi-house-door-fill"></i><span><?php echo e(translate('Home')); ?></span>
    </a>
    <a class="gb-bnav-item <?php echo e(request()->routeIs('user.content.*', 'user.social.post.*', 'user.ai.content.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.content.index')); ?>">
        <i class="bi bi-file-earmark-text-fill"></i><span><?php echo e(translate('Content')); ?></span>
    </a>
    <div class="gb-bnav-create">
        <button class="gb-create-fab" type="button" data-gb-sheet-open="gbCreateSheet" aria-label="<?php echo e(translate('Create')); ?>">
            <i class="bi bi-plus-lg"></i>
        </button>
        <a class="gb-bnav-item <?php echo e(request()->routeIs('user.create.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.create.index')); ?>">
            <span><?php echo e(translate('Create')); ?></span>
        </a>
    </div>
    <a class="gb-bnav-item <?php echo e(request()->routeIs('user.pod.*', 'user.communities.*', 'user.pods.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.pod.index')); ?>">
        <i class="bi bi-people-fill"></i><span><?php echo e(translate('Community')); ?></span>
    </a>
    <a class="gb-bnav-item <?php echo e(request()->routeIs('user.store.*', 'user.orders.*') ? 'is-active' : ''); ?>" href="<?php echo e(route('user.store.index')); ?>">
        <i class="bi bi-shop-window"></i><span><?php echo e(translate('Store')); ?></span>
    </a>
</nav>


<div class="gb-sheet-overlay" id="gbCreateSheet">
    <div class="gb-sheet" role="dialog" aria-label="<?php echo e(translate('Create')); ?>">
        <div class="gb-sheet-handle"></div>
        <h5 class="gb-sheet-title"><?php echo e(translate('What do you want to create?')); ?></h5>
        <div class="gb-sheet-grid">
            <a class="gb-quick-tile" href="<?php echo e(route('user.create.post')); ?>">
                <i class="bi bi-send-fill" style="background:var(--gb-tint-purple);color:var(--gb-purple)"></i><?php echo e(translate('Social Post')); ?>

            </a>
            <a class="gb-quick-tile" href="<?php echo e(route('user.create.campaign')); ?>">
                <i class="bi bi-megaphone-fill" style="background:var(--gb-tint-amber);color:#b54708"></i><?php echo e(translate('Campaign')); ?>

            </a>
            <a class="gb-quick-tile" href="<?php echo e(route('user.create.product')); ?>">
                <i class="bi bi-box-seam-fill" style="background:var(--gb-tint-green);color:#039874"></i><?php echo e(translate('Product')); ?>

            </a>
            <a class="gb-quick-tile" href="<?php echo e(route('user.create.plan')); ?>">
                <i class="bi bi-calendar2-week-fill" style="background:var(--gb-tint-blue);color:#1570ef"></i><?php echo e(translate('Content Plan')); ?>

            </a>
            <a class="gb-quick-tile" href="<?php echo e(route('user.create.ai')); ?>">
                <i class="bi bi-stars" style="background:var(--gb-tint-pink);color:#dd2f6e"></i><?php echo e(translate('AI Content')); ?>

            </a>
            <a class="gb-quick-tile" href="<?php echo e(route('user.store.index')); ?>">
                <i class="bi bi-shop" style="background:var(--gb-tint-red);color:#b42318"></i><?php echo e(translate('Store')); ?>

            </a>
        </div>
        <button class="gb-btn btn-block gb-btn-outline" style="margin-top:16px" type="button" data-gb-sheet-close>
            <?php echo e(translate('Cancel')); ?>

        </button>
    </div>
</div>


<div class="gb-lightbox" id="gbLightbox" role="dialog" aria-label="<?php echo e(translate('Image preview')); ?>">
    <button class="gb-lightbox-close" type="button" aria-label="<?php echo e(translate('Close')); ?>"><i class="bi bi-x-lg"></i></button>
    <img src="" alt="<?php echo e(translate('Preview')); ?>" />
</div>

<div class="gb-toasts" aria-live="polite"></div>

<script nonce="<?php echo e(csp_nonce()); ?>" src="<?php echo e(asset('assets/frontend/js/gbapp.js')); ?>"></script>
<script nonce="<?php echo e(csp_nonce()); ?>" src="<?php echo e(asset('assets/frontend/js/pwa.js')); ?>"></script>
<?php echo $__env->yieldPushContent('scripts'); ?>
<?php echo $__env->yieldPushContent('script-include'); ?>
</body>
</html>



<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/layouts/gbapp.blade.php ENDPATH**/ ?>