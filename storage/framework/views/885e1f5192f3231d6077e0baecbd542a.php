
<?php
    // Service worker lives at the app root (project docroot) so its default
    // scope covers the whole app, including sub-path deploys like /GrowthBoost.
    $gbSwUrl = url('sw.js');
    $gbPwaScope = url('/') . '/';
    $gbPwaIconUrl = asset('public/pwa/icons/icon-192.png');
?>
<link nonce="<?php echo e(csp_nonce()); ?>" rel="manifest" href="<?php echo e(route('pwa.manifest')); ?>">
<link nonce="<?php echo e(csp_nonce()); ?>" rel="apple-touch-icon" sizes="180x180" href="<?php echo e(asset('public/pwa/icons/apple-touch-icon.png')); ?>">
<link nonce="<?php echo e(csp_nonce()); ?>" rel="icon" type="image/png" sizes="192x192" href="<?php echo e(asset('public/pwa/icons/icon-192.png')); ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?php echo e(site_settings('user_site_name', site_settings('site_name'))); ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="format-detection" content="telephone=no">
<link nonce="<?php echo e(csp_nonce()); ?>" rel="stylesheet" href="<?php echo e(asset('assets/frontend/css/pwa.css')); ?>">
<script nonce="<?php echo e(csp_nonce()); ?>">
    window.gbPwaWorkerUrl = <?php echo json_encode($gbSwUrl, 15, 512) ?>;
    window.gbPwaScope = <?php echo json_encode($gbPwaScope, 15, 512) ?>;
    window.gbPwaIcon = <?php echo json_encode($gbPwaIconUrl, 15, 512) ?>;
</script>
<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/partials/pwa.blade.php ENDPATH**/ ?>