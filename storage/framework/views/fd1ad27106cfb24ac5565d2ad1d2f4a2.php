<meta name="description" content='<?php echo e(Arr::get($meta_data,"meta_description","")); ?>' />
<?php
    $metaKeywords = Arr::get($meta_data, 'meta_keywords', '');
    if (is_string($metaKeywords)) {
        $metaKeywords = $metaKeywords !== '' ? array_map('trim', explode(',', $metaKeywords)) : [];
    }
?>
<meta name='keywords' content='<?php echo e(implode(",", $metaKeywords)); ?>'>
<link  nonce="<?php echo e(csp_nonce()); ?>" rel="shortcut icon" href="<?php echo e(Arr::get($meta_data,'og_image','')); ?>" type="image/x-icon">

<meta name='copyright' content='<?php echo e(@site_settings("copy_right_text")); ?>'>

<link  nonce="<?php echo e(csp_nonce()); ?>" rel="apple-touch-icon" href="<?php echo e(Arr::get($meta_data,'og_image','')); ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<meta name="apple-mobile-web-app-title" content="<?php echo e(@site_settings('user_site_name')); ?> <?php echo e(site_settings('title_separator')); ?> <?php echo e(Arr::get($meta_data,'title','')); ?>">

<meta property="og:type" content='<?php echo e(Arr::get($meta_data,"og_type","")); ?>' />
<meta property="og:title" content='<?php echo e(@site_settings("user_site_name")); ?> <?php echo e(site_settings("title_separator")); ?> <?php echo e(Arr::get($meta_data,"title","")); ?>' />

<meta property="og:description" content='<?php echo e(Arr::get($meta_data,"meta_description","")); ?>' />
<meta property="og:image" content='<?php echo e(Arr::get($meta_data,"og_image","")); ?>' />
<meta property="og:image:type" content='<?php echo e(Arr::get($meta_data,"og_image_type","")); ?>'>
<meta property="og:image:width" content='<?php echo e(Arr::get($meta_data,"og_image_width","")); ?>'>
<meta property="og:image:height" content='<?php echo e(Arr::get($meta_data,"og_image_height","")); ?>'>
<meta property="og:url" content="<?php echo e(url()->current()); ?>" />
<meta property="og:locale" content="<?php echo e((app()->getLocale()).'_'.ucwords(app()->getLocale())); ?>" />
<meta property="og:site_name" content='<?php echo e(@site_settings("user_site_name")); ?>' />

<meta name='og:email' content='<?php echo e(@site_settings("email")); ?>'>
<meta name='og:phone_number' content='<?php echo e(@site_settings("phone")); ?>'>

<meta itemprop="name" content="<?php echo e(@site_settings('user_site_name')); ?> <?php echo e(site_settings('title_separator')); ?> <?php echo e(Arr::get($meta_data,'title','')); ?>">
<meta itemprop="description" content="<?php echo e(Arr::get($meta_data,'meta_description','')); ?>">
<meta itemprop="image" content="<?php echo e(Arr::get($meta_data,'og_image','')); ?>">

<meta name="twitter:title" content='<?php echo e(Arr::get($meta_data,"title","")); ?>' />
<meta name="twitter:description" content='<?php echo e(Arr::get($meta_data,"meta_description","")); ?>' />
<meta name="twitter:card" content='<?php echo e(Arr::get($meta_data,"twitter_card","summary")); ?>' />
<meta name="twitter:image" content='<?php echo e(Arr::get($meta_data,"og_image","")); ?>' />
<link  nonce="<?php echo e(csp_nonce()); ?>" rel="canonical" href="<?php echo e(url()->current()); ?>" />
<meta name="robots" content='<?php echo e(Arr::get($meta_data,"robots","follow")); ?>' />
<meta property="base_url" content="<?php echo e(url('/')); ?>">
<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/partials/meta_content.blade.php ENDPATH**/ ?>