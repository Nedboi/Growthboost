<?php $__env->startSection('content'); ?>

<?php
    $authContent     =  get_content("content_authentication_section")->first();
    $loginAttributes =  json_decode(site_settings('login_with'),true);
    $socialProviders =  json_decode(site_settings('social_login_with'),true);
    $mediums = [];
    foreach($socialProviders as $key=>$login_medium){
        if($login_medium['status'] == App\Enums\StatusEnum::true->status()){
            array_push($mediums, str_replace('_oauth',"",$key));
        }
    }

    $otpFlag =  App\Enums\StatusEnum::false->status();
    if( is_array($loginAttributes) &&
        count($loginAttributes) == 1 &&
        in_array('phone',$loginAttributes) &&
        site_settings('sms_otp_verification') == App\Enums\StatusEnum::true->status() ){

        $otpFlag = App\Enums\StatusEnum::true->status();
    }
    $socialAuth           =  (site_settings('social_login'));
    $googleCaptcha        =  (object) json_decode(site_settings("google_recaptcha"));
    $captcha              =  (site_settings('captcha_with_login'));
    $defaultcaptcha       =  (site_settings('default_recaptcha'));


?>


<section class="auth">
    <div class="container-fluid px-0">
      <div class="auth-wrapper">
        <div class="row g-0">
          <div class="col-xl-7 col-lg-7">
            <div class="auth-right">
              <div class="auth-content">
                    <a href="<?php echo e(route('home')); ?>" class="site-log text-center mb-5 d-inline-block">
                      <img src="<?php echo e(imageURL(@site_logo('user_site_logo')->file,'user_site_logo',true)); ?>" alt="<?php echo e(@site_logo('user_site_logo')->file->name); ?>">
                    </a>
                    <h2>
                       <?php echo e(trans("default.login_page_title")); ?>

                    </h2>
                    <p>
                        <?php echo e(@$authContent->value->description); ?>

                    </p>
                    <form class="auth-form" action="<?php echo e(route('auth.authenticate')); ?>" method="POST" id="login-form">
                         <?php echo csrf_field(); ?>

                        <div class="auth-input">
                          <label for="login_key">
                              <?php echo e(ucfirst(str_replace("_"," ",implode(" / ",$loginAttributes)))); ?> <span class="text--danger">*</span>
                          </label>
                          <input required type="text" name="login_data" id="login_key" <?php if(is_demo()): ?> value="demo@beepost.com" <?php endif; ?>  placeholder='<?php echo e(@ucWords(str_replace("_"," ",implode(" / ",$loginAttributes)))); ?>' />
                          <span class="auth-input-icon">
                              <i class="bi bi-envelope"></i>
                          </span>
                        </div>

                          <?php if($otpFlag == App\Enums\StatusEnum::false->status()): ?>
                              <div class="auth-input">
                                <label for="password">
                                    <?php echo e(translate('Password')); ?> <span class="text--danger">*</span>
                                </label>
                                  <input name="password" id="password" required type="password" <?php if(is_demo()): ?> value="123123" <?php endif; ?>  placeholder="<?php echo e(translate('Password')); ?>" class="toggle-input" />
                                  <span class="auth-input-icon toggle-password">
                                      <i class="bi bi-eye toggle-icon "></i>
                                  </span>
                              </div>
                          <?php endif; ?>

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                          <div class="auth-checkbox">
                                <input type="checkbox" id="remember" value="1" name="remember_me" />
                                <label for="remember"><?php echo e(translate("Remember me")); ?></label>
                          </div>

                          <a href="<?php echo e(route('auth.password.request')); ?>" class="forget-pass"> <?php echo e(translate("Forgot password")); ?> ? </a>
                        </div>

                          <?php if( $captcha  == App\Enums\StatusEnum::true->status() && $defaultcaptcha == App\Enums\StatusEnum::true->status()  ): ?>

                            <div class="row align-items-center g-3">
                                  <div class="col-sm-6">
                                        <div class="captcha-wrapper">
                                            <a id='genarate-captcha' class="align-middle justify-content-center">
                                                <div class="captcha-img">
                                                    <img class="captcha-default d-inline me-2  " src="<?php echo e(route('captcha.genarate',1)); ?>" alt="" id="default-captcha">
                                                </div>

                                                <span class="captcha-change">
                                                    <i class="bi bi-arrow-repeat"></i>
                                                </span>
                                            </a>
                                        </div>
                                  </div>

                                  <div class="col-sm-6">
                                    <div class="captcha-input">
                                        <input type="text"  required name="default_captcha_code" placeholder="<?php echo e(translate('Enter captcha code')); ?>" autocomplete="off">
                                    </div>
                                  </div>
                            </div>

                          <?php endif; ?>

                        <div>
                              <button <?php if($captcha  == App\Enums\StatusEnum::true->status() && $defaultcaptcha != App\Enums\StatusEnum::true->status() && $googleCaptcha->status == App\Enums\StatusEnum::true->status()): ?>       class="g-recaptcha i-btn btn--auth btn--lg capsuled w-100"
                                data-sitekey="<?php echo e($googleCaptcha->key); ?>"
                                data-callback='onSubmit'
                                data-action='register'
                                <?php else: ?>
                                class="i-btn btn--auth btn--lg capsuled w-100"
                                <?php endif; ?>
                                type="submit">
                                  <?php echo e(trans("default.login_btn_text")); ?>

                              </button>
                        </div>
                    </form>

                    <?php if($socialAuth == App\Enums\StatusEnum::true->status()): ?>

                        <span class="or">
                           <?php echo e(translate('OR Continue With')); ?>

                        </span>

                        <div class="sign-option">

                            <?php $__currentLoopData = $mediums; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medium): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <a href="<?php echo e(route('auth.social.login', $medium)); ?>" class="<?php echo e($medium); ?>"><i class="bi bi-<?php echo e($medium); ?>"></i><?php echo e(translate("Sign in with")); ?> <?php echo e($medium); ?></a>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                        </div>
                    <?php endif; ?>

                    
                    <?php echo $__env->make('user.auth.partials.google_button', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>

                  <div class="have-account">
                        <p>
                              <?php echo e(translate("Create New")); ?> ?
                              <a href="<?php echo e(route('auth.register')); ?>">
                                  <?php echo e(translate("Sign Up")); ?>

                              </a>
                        </p>
                  </div>
              </div>


              <div class="glass-bg"></div>
            </div>
          </div>
               <?php echo $__env->make("user.partials.auth_slider", \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>
        </div>
      </div>
    </div>
  </section>


<?php $__env->stopSection(); ?>




<?php if($captcha  == App\Enums\StatusEnum::true->status() && $defaultcaptcha != App\Enums\StatusEnum::true->status() && $googleCaptcha->status == App\Enums\StatusEnum::true->status()): ?>

    <?php $__env->startPush('script-include'); ?>
        <script nonce="<?php echo e(csp_nonce()); ?>" src="https://www.google.com/recaptcha/api.js"></script>
    <?php $__env->stopPush(); ?>

<?php endif; ?>


<?php $__env->startPush('script-push'); ?>

  <?php if($captcha  == App\Enums\StatusEnum::true->status() &&    $defaultcaptcha != App\Enums\StatusEnum::true->status() && $googleCaptcha->status == App\Enums\StatusEnum::true->status()): ?>

      <script nonce="<?php echo e(csp_nonce()); ?>">
          'use strict'
          function onSubmit(token) {
            document.getElementById("login-form").submit();
          }
      </script>

    <?php endif; ?>



<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.master', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?><?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/user/auth/login.blade.php ENDPATH**/ ?>