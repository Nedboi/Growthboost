/**
 * GrowthBoost mobile app shell (gbapp.js)
 * Progressive-enhancement behaviours: toasts, drawer, bottom sheet,
 * confirms, image fallback, lightbox, native share, offline banner,
 * generic AJAX actions, community engagement, comment posting,
 * copilot chat, unsaved-change guards, auto-growing textareas.
 */
(function () {
    'use strict';

    var CSRF = document.querySelector('meta[name="csrf-token"]');
    var CSRF_TOKEN = CSRF ? CSRF.getAttribute('content') : '';

    /* ---------------- Toasts ---------------- */
    function gbToast(message, type) {
        var wrap = document.querySelector('.gb-toasts');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.className = 'gb-toasts';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.className = 'gb-toast' + (type === 'success' ? ' is-success' : type === 'error' ? ' is-error' : '');
        var icon = type === 'success' ? 'bi-check-circle-fill' : type === 'error' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill';
        el.innerHTML = '<i class="bi ' + icon + '"></i><span></span>';
        el.querySelector('span').textContent = message;
        wrap.appendChild(el);
        setTimeout(function () {
            el.style.transition = 'opacity .3s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 320);
        }, 3600);
    }
    window.gbToast = gbToast;

    document.querySelectorAll('[data-gb-flash]').forEach(function (el) {
        gbToast(el.getAttribute('data-gb-flash'), el.getAttribute('data-gb-flash-type') || 'info');
    });

    /* ---------------- Drawer / sidebar ---------------- */
    var sidebar = document.getElementById('gbSidebar');
    var overlay = document.getElementById('gbSidebarOverlay');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('is-open');
        if (overlay) overlay.classList.remove('is-visible');
    }
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-gb-menu]');
        if (trigger) {
            e.preventDefault();
            if (!sidebar) return;
            var open = sidebar.classList.toggle('is-open');
            if (overlay) overlay.classList.toggle('is-visible', open);
            return;
        }
        if (e.target.closest('[data-gb-menu-close]') || e.target === overlay) {
            closeSidebar();
        }
    });

    /* ---------------- Bottom sheet ---------------- */
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-gb-sheet-open]');
        if (opener) {
            e.preventDefault();
            var sheet = document.getElementById(opener.getAttribute('data-gb-sheet-open'));
            if (sheet) sheet.classList.add('is-open');
            return;
        }
        var closer = e.target.closest('[data-gb-sheet-close]');
        if (closer) {
            e.preventDefault();
            var target = closer.getAttribute('data-gb-sheet-close');
            var el = target ? document.getElementById(target) : closer.closest('.gb-sheet-overlay');
            if (el) el.classList.remove('is-open');
        }
        if (e.target.classList && e.target.classList.contains('gb-sheet-overlay')) {
            e.target.classList.remove('is-open');
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.gb-sheet-overlay.is-open').forEach(function (s) { s.classList.remove('is-open'); });
            closeSidebar();
            var lb = document.getElementById('gbLightbox');
            if (lb) lb.classList.remove('is-open');
        }
    });

    /* ---------------- Confirm + loading states ---------------- */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            e.preventDefault();
            return;
        }
        if (form.hasAttribute('data-gb-loading') || form.classList.contains('gb-js-loading-form')) {
            if (form.dataset.gbBusy === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.gbBusy = '1';
            var btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.dataset.gbText = btn.innerHTML;
                btn.classList.add('is-loading');
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> ' + (btn.getAttribute('data-loading-text') || 'Please wait…');
                btn.disabled = true;
            }
        }
    });
    document.addEventListener('click', function (e) {
        var link = e.target.closest('a[data-confirm]');
        if (link && !window.confirm(link.getAttribute('data-confirm'))) {
            e.preventDefault();
        }
    });

    /* ---------------- Image fallbacks ---------------- */
    document.addEventListener('error', function (e) {
        var img = e.target;
        if (img && img.tagName === 'IMG' && img.dataset.fallback && img.src !== img.dataset.fallback) {
            img.src = img.dataset.fallback;
        }
    }, true);

    /* ---------------- Lightbox ---------------- */
    document.addEventListener('click', function (e) {
        var img = e.target.closest('[data-gb-lightbox]');
        if (img) {
            e.preventDefault();
            var lb = document.getElementById('gbLightbox');
            if (!lb) return;
            lb.querySelector('img').src = img.getAttribute('data-gb-lightbox') || img.src;
            lb.classList.add('is-open');
            return;
        }
        if (e.target.id === 'gbLightbox' || e.target.closest('.gb-lightbox-close')) {
            var box = document.getElementById('gbLightbox');
            if (box) box.classList.remove('is-open');
        }
    });

    /* ---------------- Native share / copy link ---------------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-share-url]');
        if (!btn) return;
        e.preventDefault();
        var url = btn.getAttribute('data-share-url');
        var title = btn.getAttribute('data-share-title') || document.title;
        if (navigator.share) {
            navigator.share({ title: title, url: url }).catch(function () { /* cancelled */ });
        } else if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function () {
                gbToast('Link copied to clipboard', 'success');
            }).catch(function () {
                gbToast('Could not copy the link: ' + url, 'error');
            });
        } else {
            gbToast('Copy this link: ' + url, 'info');
        }
    });

    /* ---------------- Offline banner ---------------- */
    var offline = document.getElementById('gbOffline');
    function syncOnline() {
        if (!offline) return;
        offline.classList.toggle('is-visible', !navigator.onLine);
    }
    window.addEventListener('online', syncOnline);
    window.addEventListener('offline', syncOnline);
    syncOnline();

    /* ---------------- Auto-growing textareas ---------------- */
    document.addEventListener('input', function (e) {
        var ta = e.target;
        if (ta.tagName === 'TEXTAREA' && ta.hasAttribute('data-autogrow')) {
            ta.style.height = 'auto';
            ta.style.height = Math.min(ta.scrollHeight, 160) + 'px';
        }
    });

    /* ---------------- Generic AJAX actions ---------------- */
    function request(url, options) {
        options = options || {};
        options.headers = Object.assign({
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }, options.headers || {});
        return fetch(url, options);
    }
    window.gbRequest = request;

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-gb-ajax]');
        if (!el) return;
        e.preventDefault();
        if (el.classList.contains('is-busy')) return;
        el.classList.add('is-busy');

        var url = el.getAttribute('data-gb-ajax');
        var method = (el.getAttribute('data-gb-method') || 'POST').toUpperCase();
        var body = null;
        if (method !== 'GET') {
            body = new URLSearchParams();
            body.append('_token', CSRF_TOKEN);
            var extra = el.getAttribute('data-gb-data');
            if (extra) {
                try {
                    var parsed = JSON.parse(extra);
                    Object.keys(parsed).forEach(function (k) { body.append(k, parsed[k]); });
                } catch (ignored) { /* attribute not JSON */ }
            }
        }

        request(url, { method: method, body: body })
            .then(function (res) {
                return res.json().catch(function () { return { status: res.ok }; }).then(function (data) {
                    return { ok: res.ok, data: data };
                });
            })
            .then(function (result) {
                el.classList.remove('is-busy');
                var data = result.data || {};
                if (!result.ok || data.status === false || data.success === false) {
                    gbToast(data.message || 'Something went wrong. Please try again.', 'error');
                    return;
                }
                if (data.message) gbToast(data.message, 'success');

                if (typeof data.active !== 'undefined') {
                    el.classList.toggle('is-on', !!data.active);
                    if (el.hasAttribute('data-toggle-like')) {
                        el.classList.toggle('is-liked', !!data.active);
                        var icon = el.querySelector('i');
                        if (icon) icon.className = data.active ? 'bi bi-heart-fill' : 'bi bi-heart';
                    }
                }
                if (typeof data.count !== 'undefined' && el.hasAttribute('data-count-key')) {
                    document.querySelectorAll('[data-count-for="' + el.getAttribute('data-count-key') + '"]').forEach(function (c) {
                        c.textContent = data.count;
                    });
                    var own = el.querySelector('[data-count]');
                    if (own) own.textContent = data.count;
                }
                if (data.reload) window.location.reload();
            })
            .catch(function () {
                el.classList.remove('is-busy');
                gbToast('Network error. Check your connection and try again.', 'error');
            });
    });

    /* ---------------- Comment posting (AJAX forms) ---------------- */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute('data-gb-comment-form')) return;
        e.preventDefault();

        var textarea = form.querySelector('textarea');
        var list = document.querySelector(form.getAttribute('data-gb-target') || '#gbComments');
        var submit = form.querySelector('button[type="submit"]');
        var text = textarea ? textarea.value.trim() : '';
        if (!text) {
            gbToast('Write a comment first.', 'error');
            return;
        }
        if (form.dataset.busy === '1') return;
        form.dataset.busy = '1';
        if (submit) submit.disabled = true;

        var body = new URLSearchParams(new FormData(form));
        body.append('_token', CSRF_TOKEN);

        fetch(form.action, {
            method: 'POST',
            body: body,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF_TOKEN }
        })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                form.dataset.busy = '0';
                if (submit) submit.disabled = false;
                if (!result.ok || result.data.status === false) {
                    gbToast(result.data.message || 'Could not post the comment.', 'error');
                    return;
                }
                if (list && result.data.html) {
                    list.insertAdjacentHTML('beforeend', result.data.html);
                }
                if (textarea) {
                    textarea.value = '';
                    textarea.style.height = 'auto';
                }
                var counter = document.querySelector('[data-comment-count]');
                if (counter && typeof result.data.count !== 'undefined') counter.textContent = result.data.count;
            })
            .catch(function () {
                form.dataset.busy = '0';
                if (submit) submit.disabled = false;
                gbToast('Network error. Your comment was not posted.', 'error');
            });
    });

    /* ---------------- Copilot chat ---------------- */
    var copilotForm = document.getElementById('gbCopilotForm');
    if (copilotForm) {
        copilotForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var input = copilotForm.querySelector('textarea, input[type="text"]');
            var send = copilotForm.querySelector('button[type="submit"]');
            var thread = document.getElementById('gbCopilotThread');
            var draft = input ? input.value.trim() : '';
            if (!draft || copilotForm.dataset.busy === '1') return;
            copilotForm.dataset.busy = '1';
            if (send) { send.disabled = true; send.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }

            if (thread) {
                var userBubble = document.createElement('div');
                userBubble.className = 'gb-copilot-bubble is-user';
                userBubble.textContent = draft;
                thread.appendChild(userBubble);
            }

            var body = new URLSearchParams();
            body.append('_token', CSRF_TOKEN);
            body.append('question', draft);

            fetch(copilotForm.action, {
                method: 'POST',
                body: body,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF_TOKEN }
            })
                .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
                .then(function (result) {
                    copilotForm.dataset.busy = '0';
                    if (send) { send.disabled = false; send.innerHTML = '<i class="bi bi-send"></i>'; }
                    var d = result.data || {};
                    var answer = d.answer || (d.data && d.data.answer) || null;
                    if (!result.ok || d.status === 'error' || !answer) {
                        if (input) input.value = draft; /* preserve the draft */
                        gbToast(d.message || 'The AI assistant is unavailable right now. Your message was kept.', 'error');
                        return;
                    }
                    if (input) input.value = '';
                    if (thread) {
                        var bot = document.createElement('div');
                        bot.className = 'gb-copilot-bubble';
                        bot.textContent = answer;
                        thread.appendChild(bot);
                        thread.scrollIntoView({ behavior: 'smooth', block: 'end' });
                    }
                })
                .catch(function () {
                    copilotForm.dataset.busy = '0';
                    if (send) { send.disabled = false; send.innerHTML = '<i class="bi bi-send"></i>'; }
                    if (input) input.value = draft;
                    gbToast('Network error. Your message was kept — please retry.', 'error');
                });
        });
    }

    /* ---------------- Unsaved changes guard ---------------- */
    document.querySelectorAll('form[data-unsaved-guard]').forEach(function (form) {
        var dirty = false;
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        form.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
    });
})();



