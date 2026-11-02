<?php
    $primaryRgba =  hexa_to_rgba(site_settings('primary_color'));
    $secondaryRgba =  hexa_to_rgba(site_settings('secondary_color'));
    $primary_light = "rgba(".$primaryRgba.",0.09)";
    $primary_light2 = "rgba(".$primaryRgba.",0.2)";
    $primary_light3 = "rgba(".$primaryRgba.",0.03)";
    $secondary_light = "rgba(".$secondaryRgba.",0.09)";
?>
<style nonce="<?php echo e(csp_nonce()); ?>">

:root{
    --color-primary:  <?php echo e(site_settings('primary_color')); ?> !important;
    --color-primary-light: <?php echo e($primary_light); ?> !important;
    --color-primary-light-2: <?php echo e($primary_light2); ?> !important;
    --color-primary-light-3: <?php echo e($primary_light3); ?> !important;
    --color-secondary: <?php echo e(site_settings('secondary_color')); ?> !important;
    --color-secondary-light:<?php echo e($secondary_light); ?> !important;
    --text-primary:<?php echo e(site_settings('text_primary')); ?> !important;
    --text-secondary:<?php echo e(site_settings('text_secondary')); ?> !important;
    --color-primary-text: <?php echo e(site_settings('btn_text_primary')); ?> !important;
    --color-secondary-text: <?php echo e(site_settings('btn_text_secondary')); ?> !important;
}
</style>
<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/partials/theme.blade.php ENDPATH**/ ?>