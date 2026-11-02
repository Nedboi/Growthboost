/**
 * GrowthBoost PWA bootstrap (pwa.js)
 *
 * - Registers the service worker.
 * - Captures beforeinstallprompt and shows a branded install sheet.
 * - Detects iOS (no beforeinstallprompt) and shows Add-to-Home-Screen steps.
 * - Hides install UI when running standalone or when the user dismissed it.
 *
 * Exposed as window.GBPwa so pages can trigger the prompt on demand
 * (e.g. the landing page "Get the App" button).
 */
(function () {
    'use strict';

    var DISMISS_KEY = 'gb_pwa_dismissed_at';
    var DISMISS_COOLDOWN_MS = 7 * 24 * 60 * 60 * 1000; // 7 days

    var deferredPrompt = null;
    var sheetEl = null;

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;
    }

    function isIos() {
        return /iphone|ipad|ipod/i.test(window.navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS
    }

    function recentlyDismissed() {
        var at = parseInt(window.localStorage.getItem(DISMISS_KEY) || '0', 10);
        return at > 0 && (Date.now() - at) < DISMISS_COOLDOWN_MS;
    }

    function markDismissed() {
        try { window.localStorage.setItem(DISMISS_KEY, String(Date.now())); } catch (e) { /* private mode */ }
    }

    function markInstalled() {
        try { window.localStorage.removeItem(DISMISS_KEY); } catch (e) { /* noop */ }
    }

    /* ---------------- Sheet DOM ---------------- */

    function ensureSheet() {
        if (sheetEl) { return sheetEl; }

        var overlay = document.createElement('div');
        overlay.className = 'gb-pwa-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Install GrowthBoost');
        overlay.innerHTML =
            '<div class="gb-pwa-sheet">' +
                '<div class="gb-pwa-handle"></div>' +
                '<div class="gb-pwa-badge">' +
                    '<img src="' + (window.gbPwaIcon || 'public/pwa/icons/icon-192.png') + '" alt="" width="56" height="56" />' +
                '</div>' +
                '<h3 class="gb-pwa-title">Install GrowthBoost</h3>' +
                '<p class="gb-pwa-text">Add GrowthBoost to your home screen for faster access, full-screen mode and offline support &mdash; just like a native app.</p>' +
                '<div class="gb-pwa-steps gb-pwa-steps-ios" hidden>' +
                    '<ol>' +
                        '<li>Tap the <strong>Share</strong> button in Safari</li>' +
                        '<li>Choose <strong>Add to Home Screen</strong></li>' +
                        '<li>Tap <strong>Add</strong> in the top corner</li>' +
                    '</ol>' +
                '</div>' +
                '<button type="button" class="gb-pwa-install gb-pwa-btn-primary">Install app</button>' +
                '<button type="button" class="gb-pwa-later gb-pwa-btn-ghost">Not now</button>' +
            '</div>';

        document.body.appendChild(overlay);
        sheetEl = overlay;

        overlay.querySelector('.gb-pwa-later').addEventListener('click', function () {
            markDismissed();
            hideSheet();
        });

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                markDismissed();
                hideSheet();
            }
        });

        overlay.querySelector('.gb-pwa-install').addEventListener('click', function () {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function (choice) {
                    if (choice && choice.outcome === 'accepted') {
                        markInstalled();
                    } else {
                        markDismissed();
                    }
                    deferredPrompt = null;
                    hideSheet();
                });
            } else {
                // iOS: instructions are already visible in the sheet.
                markDismissed();
                hideSheet();
            }
        });

        return overlay;
    }

    function showSheet(mode) {
        var overlay = ensureSheet();
        var iosSteps = overlay.querySelector('.gb-pwa-steps-ios');
        var installBtn = overlay.querySelector('.gb-pwa-install');

        if (mode === 'ios') {
            iosSteps.hidden = false;
            installBtn.textContent = 'Got it';
        } else {
            iosSteps.hidden = true;
            installBtn.textContent = 'Install app';
        }

        overlay.classList.add('is-open');
        document.documentElement.classList.add('gb-pwa-lock');
    }

    function hideSheet() {
        if (sheetEl) {
            sheetEl.classList.remove('is-open');
        }
        document.documentElement.classList.remove('gb-pwa-lock');
    }

    /* ---------------- Public API ---------------- */

    window.GBPwa = {
        /** Manually trigger the install flow (landing page CTA). */
        prompt: function () {
            if (isStandalone()) { return false; }
            if (deferredPrompt) {
                showSheet('android');
                return true;
            }
            if (isIos()) {
                showSheet('ios');
                return true;
            }
            return false;
        },
        isStandalone: isStandalone,
        canPrompt: function () { return !!deferredPrompt || isIos(); }
    };

    /* ---------------- Events ---------------- */

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        if (!isStandalone() && !recentlyDismissed()) {
            showSheet('android');
        }
        document.querySelectorAll('[data-gb-pwa-cta]').forEach(function (el) {
            el.classList.add('is-available');
        });
    });

    window.addEventListener('appinstalled', function () {
        markInstalled();
        hideSheet();
        deferredPrompt = null;
        document.querySelectorAll('[data-gb-pwa-cta]').forEach(function (el) {
            el.classList.add('is-installed');
        });
    });

    // iOS has no beforeinstallprompt; offer instructions once per cooldown.
    if (!isStandalone() && isIos() && !recentlyDismissed()) {
        setTimeout(function () { showSheet('ios'); }, 4000);
    }

    // Any element can open the flow explicitly.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-gb-pwa-install]');
        if (trigger) {
            e.preventDefault();
            if (!window.GBPwa.prompt() && trigger.dataset.gbPwaHref) {
                window.location.href = trigger.dataset.gbPwaHref;
            }
        }
    });

    /* ---------------- Service worker ---------------- */

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            var swUrl = window.gbPwaWorkerUrl || 'sw.js';
            navigator.serviceWorker.register(swUrl, { scope: window.gbPwaScope || undefined })
                .catch(function (err) {
                    if (window.console && console.debug) {
                        console.debug('SW registration failed', err);
                    }
                });

            // Reload once when a new version takes over, but only while the
            // tab is hidden so active form input is never interrupted.
            navigator.serviceWorker.addEventListener('controllerchange', function () {
                if (document.visibilityState === 'hidden') {
                    window.location.reload();
                }
            });
        });
    }
})();
