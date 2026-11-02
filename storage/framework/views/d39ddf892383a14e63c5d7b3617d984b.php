<?php
   $authElements   = get_content("element_authentication_section");
?>

<div class="col-xl-5 col-lg-5">
    <div class="auth-left">
        <div class="auth-left-content">
            <div class="auth-slider-wrapper">
                <div class="swiper auth-slider">
                    <div class="swiper-wrapper">
                        <?php $__currentLoopData = $authElements; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $element): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="swiper-slide">
                                <div class="auth-slider-item">
                                    <div class="mb-5">
                                        <?php $__currentLoopData = @get_appearance()->authentication_section->element->images; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $val): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php
                                                    $file =  $element->file->where("type",$key)->first();
                                                ?>
                                                <div class="platform-content-img">
                                                <img
                                                    src="<?php echo e(imageURL(@$file,'frontend',true,$val->size)); ?>"
                                                    alt="<?php echo e(@$file->name); ?>"
                                                    loading="lazy"/>
                                                </div>
                                         <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>

                                    <h4>
                                        <?php echo e(@$element->value->title); ?>

                                    </h4>
                                    <p>
                                        <?php echo @$element->value->description; ?>

                                    </p>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                    <div class="swiper-pagination"></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/user/partials/auth_slider.blade.php ENDPATH**/ ?>