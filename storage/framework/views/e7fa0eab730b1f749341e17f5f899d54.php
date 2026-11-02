<?php $__env->startSection('content'); ?>

<div class="col-lg-5">
    <div class="error-content">
        <h1>404</h1>
        <p><?php echo e(@translate('Whoops... Page Not Found')); ?></p>

        <div class="mt-lg-5 mt-4 d-flex align-items-center justify-content-center">
            <a href="<?php echo e(route('home')); ?>" class="i-btn btn--primary btn--lg capsuled">
               <?php echo e(@translate('Back To Home')); ?>

              
            </a>
        </div>
    </div>
</div>

<div class="col-lg-7">
    <div class="error-image">
        <img src="<?php echo e(asset('assets/images/default/404.png')); ?>" alt="404.png" class="img-fluid">
    </div>
</div>


<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.error', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?><?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/errors/404.blade.php ENDPATH**/ ?>