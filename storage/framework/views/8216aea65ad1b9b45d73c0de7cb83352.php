
<?php if($errors->any()): ?>
    <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $message): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <script nonce="<?php echo e(csp_nonce()); ?>">
            "use strict";      
            toastr("<?php echo e(translate($message)); ?>",'danger')
        </script>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php endif; ?>

<?php if(Session::has('success') ): ?>
    <script nonce="<?php echo e(csp_nonce()); ?>">
        "use strict";
        toastr("<?php echo e(translate(Session::get('success'))); ?>",'success')
    </script>
<?php endif; ?>

<?php if(Session::has('error')): ?>
    <script nonce="<?php echo e(csp_nonce()); ?>">
        "use strict";
        toastr("<?php echo e(translate(Session::get('error'))); ?>",'danger')
    </script>
    <?php
      session()->forget('error');
    ?>
<?php endif; ?>
<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/partials/notify.blade.php ENDPATH**/ ?>