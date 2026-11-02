<?php
    $fbApiKey      = site_settings('firebase_api_key');
    $fbAuthDomain  = site_settings('firebase_auth_domain');
    $fbProjectId   = site_settings('firebase_project_id');
    $firebaseReady = $fbApiKey && $fbAuthDomain && $fbProjectId;
?>

<div class="google-auth-wrapper mb-3">
    <?php if($firebaseReady): ?>
        
        <button type="button" id="firebase-google-btn" class="i-btn btn--auth btn--lg capsuled w-100 google-btn">
            <i class="bi bi-google me-2"></i> <?php echo e(translate('Continue with Google')); ?>

        </button>
    <?php else: ?>
        
        <a href="<?php echo e(route('auth.google.signup')); ?>" class="i-btn btn--auth btn--lg capsuled w-100 google-btn">
            <i class="bi bi-google me-2"></i> <?php echo e(translate('Continue with Google')); ?>

        </a>
    <?php endif; ?>
</div>

<?php if($firebaseReady): ?>
    <?php $__env->startPush('script-include'); ?>
        <script nonce="<?php echo e(csp_nonce()); ?>" src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
        <script nonce="<?php echo e(csp_nonce()); ?>" src="https://www.gstatic.com/firebasejs/10.12.2/firebase-auth-compat.js"></script>
    <?php $__env->stopPush(); ?>

    <?php $__env->startPush('script-push'); ?>
        <script nonce="<?php echo e(csp_nonce()); ?>">
            'use strict';

            (function () {
                var firebaseConfig = {
                    apiKey:            <?php echo json_encode($fbApiKey, 15, 512) ?>,
                    authDomain:        <?php echo json_encode($fbAuthDomain, 15, 512) ?>,
                    projectId:         <?php echo json_encode($fbProjectId, 15, 512) ?>,
                    storageBucket:     <?php echo json_encode(site_settings('firebase_storage_bucket') ?: '', 15, 512) ?>,
                    messagingSenderId: <?php echo json_encode(site_settings('firebase_messaging_sender_id') ?: '', 15, 512) ?>,
                    appId:             <?php echo json_encode(site_settings('firebase_app_id') ?: '', 15, 512) ?>
                };

                firebase.initializeApp(firebaseConfig);

                var btn = document.getElementById('firebase-google-btn');
                if (!btn) return;

                btn.addEventListener('click', function () {
                    var provider = new firebase.auth.GoogleAuthProvider();
                    provider.setCustomParameters({ prompt: 'select_account' });

                    firebase.auth().signInWithPopup(provider).then(function (result) {
                        return result.user.getIdToken(true);
                    }).then(function (idToken) {
                        return fetch("<?php echo e(route('auth.firebase.google')); ?>", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '<?php echo e(csrf_token()); ?>',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ id_token: idToken })
                        });
                    }).then(function (response) {
                        return response.json();
                    }).then(function (data) {
                        if (data.status && data.redirect) {
                            window.location.href = data.redirect;
                        } else {
                            alert(data.message || 'Google sign-in failed. Please try again.');
                        }
                    }).catch(function (error) {
                        console.error(error);
                        alert(error.message || 'Google sign-in failed. Please try again.');
                    });
                });
            })();
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?><?php /**PATH C:\xampp\htdocs\GrowthBoost\resources\views/user/auth/partials/google_button.blade.php ENDPATH**/ ?>