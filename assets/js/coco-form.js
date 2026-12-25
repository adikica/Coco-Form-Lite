/**
 * Coco Form Lite — front-end controller.
 *
 * Moved out of an inline <script> echoed in wp_footer so it can be cached by the
 * browser, deferred by the loader, and allowed by a strict Content-Security-Policy.
 * Config still arrives inline (it is per-request: nonces, labels) via
 * window.cocoFormsConfig.
 */
(function () {
    'use strict';

    var bound = new WeakSet();
    var recaptchaRequested = false;

    function config() {
        return window.cocoFormsConfig || {};
    }

    function strings() {
        return (window.cocoFormsL10n) || {};
    }

    /* ---------------------------------------------------------------
     *  reCAPTCHA — loaded when a visitor comes near a form or touches it, so
     *  somebody who only reads the page never loads Google's script.
     * --------------------------------------------------------------- */
    var RECAPTCHA_WAIT = 8000; // ms a click on Send waits for a script that is still loading

    function loadRecaptcha() {
        if (recaptchaRequested) return;

        var siteKey = null;
        var forms = config();
        for (var id in forms) {
            if (Object.prototype.hasOwnProperty.call(forms, id) && forms[id].siteKey) {
                siteKey = forms[id].siteKey;
                break;
            }
        }
        if (!siteKey) return;

        recaptchaRequested = true;

        if (document.querySelector('script[src*="google.com/recaptcha"]')) return;

        var script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
    }

    // A form in a closed pop-up has no box yet: it counts as near when it opens.
    function watchForRecaptcha(form) {
        ['pointerdown', 'focusin'].forEach(function (evt) {
            form.addEventListener(evt, loadRecaptcha, { passive: true, once: true });
        });
        if (typeof window.IntersectionObserver !== 'function') return;
        var observer = new IntersectionObserver(function (entries) {
            if (!entries.some(function (entry) { return entry.isIntersecting; })) return;
            observer.disconnect();
            loadRecaptcha();
        }, { rootMargin: '400px 0px' });
        observer.observe(form);
    }

    function recaptchaReady() {
        return !!(window.grecaptcha && window.grecaptcha.execute);
    }

    // '' when there is none: the server then says what to do. A script that is still on its way gets RECAPTCHA_WAIT.
    function recaptchaToken(siteKey, action) {
        if (!siteKey) return Promise.resolve('');
        loadRecaptcha();

        return new Promise(function (resolve) {
            var until = Date.now() + RECAPTCHA_WAIT;
            (function ask() {
                if (!recaptchaReady()) {
                    if (Date.now() > until) { resolve(''); return; }
                    window.setTimeout(ask, 100);
                    return;
                }
                try {
                    window.grecaptcha.ready(function () {
                        window.grecaptcha
                            .execute(siteKey, { action: action || 'coco_form_submit' })
                            .then(resolve)
                            .catch(function () { resolve(''); });
                    });
                } catch (e) {
                    resolve('');
                }
            })();
        });
    }

    /* ---------------------------------------------------------------
     *  Messages
     *
     *  The status elements live in .cfl-wrap, OUTSIDE <form>. The previous
     *  build looked them up with form.querySelector(), which always returned
     *  null — so no visitor ever saw an error or a success message. Scope from
     *  the wrapper instead.
     * --------------------------------------------------------------- */
    function scopeOf(form) {
        return form.closest('.cfl-wrap') || form.parentNode || form;
    }

    function show(el, message, form) {
        if (!el) return;
        el.textContent = message;
        el.style.display = 'block';
        el.hidden = false;
        if (form) form.setAttribute('aria-describedby', el.id || '');
        // Bring it into view without stealing focus from the field being fixed.
        if (typeof el.scrollIntoView === 'function') {
            el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    }

    function hide(el) {
        if (!el) return;
        el.textContent = '';
        el.style.display = 'none';
        el.hidden = true;
    }

    /* ---------------------------------------------------------------
     *  Plain-POST fallback
     *
     *  Some sites block admin-ajax.php for visitors (a Cloudflare or host
     *  rule on /wp-admin/*, a bot challenge). When the AJAX answer is not
     *  ours, the same form is submitted natively to the page itself, which
     *  those rules leave alone; the server answers with the page again.
     * --------------------------------------------------------------- */

    // One id per click of Send, on the AJAX call and on its plain-POST retry: the server answers a retry of a
    // submission that did get through with the same result, so nothing is stored or mailed twice.
    function newSubmitId() {
        var c = window.crypto;
        if (c && typeof c.randomUUID === 'function') return c.randomUUID();
        var bytes = new Uint8Array(16);
        if (c && typeof c.getRandomValues === 'function') {
            c.getRandomValues(bytes);
        } else {
            for (var i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
        }
        return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    // A WordPress AJAX answer is always {success: true|false, data}; a block page, a challenge or a bare "0" is not.
    function isEnvelope(result) {
        return !!result && typeof result === 'object' && typeof result.success === 'boolean';
    }

    function setHidden(form, name, value) {
        var input = form.querySelector('input[type="hidden"][name="' + name + '"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.setAttribute('data-cfl-injected', '');
            form.appendChild(input);
        }
        input.value = value;
    }

    // The inputs the plain-POST retry added (submit id, captcha token): a page restored from the back/forward cache
    // must not send them again with the next attempt.
    function removeInjected(form) {
        Array.prototype.forEach.call(form.querySelectorAll('input[data-cfl-injected]'), function (input) {
            input.parentNode.removeChild(input);
        });
    }

    // After a refused plain POST the server hands the visitor's text back in data-cfl-prefill.
    function prefill(form) {
        var raw = form.getAttribute('data-cfl-prefill');
        if (!raw) return;
        form.removeAttribute('data-cfl-prefill');

        var values;
        try { values = JSON.parse(raw); } catch (e) { return; }
        if (!values || typeof values !== 'object') return;

        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name) return;
            var key = el.name.replace(/\[\]$/, '');
            if (!Object.prototype.hasOwnProperty.call(values, key)) return;

            var type = (el.type || '').toLowerCase();
            if (/^(hidden|file|password|submit|button|reset|image)$/.test(type)) return;

            var list = Array.isArray(values[key]) ? values[key].map(String) : [String(values[key])];

            if (type === 'checkbox' || type === 'radio') {
                el.checked = list.indexOf(el.value) !== -1;
            } else if (el.tagName === 'SELECT' && el.multiple) {
                Array.prototype.forEach.call(el.options, function (option) {
                    option.selected = list.indexOf(option.value) !== -1;
                });
            } else {
                el.value = list.length ? list[0] : '';
            }
        });
    }

    // Focus the status, unless the visitor is already somewhere else. A URL with a #fragment (the page after a plain
    // POST opens at the form) gets the browser's own scroll to it AFTER this script ran, and that puts focus back on
    // the body (measured in Chrome): so once more after load, again only if nothing else has focus by then.
    function focusStatus(el) {
        el.setAttribute('tabindex', '-1');
        var put = function () {
            var active = document.activeElement;
            if (!active || active === document.body || active === document.documentElement) {
                el.focus({ preventScroll: true });
            }
        };
        put();
        if (document.readyState !== 'complete') {
            window.addEventListener('load', function () { window.requestAnimationFrame(put); }, { once: true });
        }
    }

    // A notice fixed at the top of the page, for a status whose form copy is hidden (see showPlainPostState). Styled
    // inline, like the plugin's own boxes, so it shows with the optional stylesheet off; closed by its button.
    function floatingNotice(text, isError) {
        var box = document.createElement('div');
        box.className = 'cfl-floating-notice ' + (isError ? 'cfl-floating-notice--error' : 'cfl-floating-notice--success');
        box.setAttribute('role', isError ? 'alert' : 'status');
        box.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:2147483000;'
            + 'box-sizing:border-box;width:max-content;max-width:min(560px,calc(100% - 32px));padding:14px 48px 14px 16px;'
            + 'border-radius:6px;box-shadow:0 6px 24px rgba(0,0,0,.18);font:inherit;line-height:1.5;'
            + (isError ? 'background:#fcf0f1;color:#8a1f24;border:1px solid #f0b8bb;'
                       : 'background:#edfaef;color:#12551d;border:1px solid #b6e3bf;');

        var message = document.createElement('span');
        message.textContent = text;
        box.appendChild(message);

        var close = document.createElement('button');
        close.type = 'button';
        close.setAttribute('aria-label', strings().close || 'Close');
        close.textContent = '×';
        close.style.cssText = 'position:absolute;top:6px;right:8px;width:32px;height:32px;padding:0;border:0;'
            + 'background:transparent;color:inherit;font-size:22px;line-height:1;cursor:pointer;';
        close.addEventListener('click', function () { box.parentNode && box.parentNode.removeChild(box); });
        box.appendChild(close);

        document.body.appendChild(box);
        focusStatus(box);
        return box;
    }

    // The status the server printed after a plain POST, or the «sent» query when a page cache served the page
    // without it, on the copy of the form the visitor used (cfl_slot: a page can show the same form twice). The
    // query is then taken out of the address, so a reload or a shared link does not say «sent».
    function showPlainPostState(form, id, cfg, errorEl, successEl) {
        var slotInput = form.querySelector('input[type="hidden"][name="cfl_slot"]');
        var slot = slotInput ? slotInput.value : '1';
        var params = window.URLSearchParams ? new URLSearchParams(window.location.search) : null;
        var sentHere = !!params && params.get('cfl_sent') === String(id) && (params.get('cfl_slot') || '1') === slot;

        if (sentHere && successEl && successEl.hidden && errorEl && errorEl.hidden) {
            show(successEl, params.get('cfl_w') ? (strings().mailWarning || cfg.successMessage) : cfg.successMessage, form);
        }

        var visible = [errorEl, successEl].filter(function (el) { return el && !el.hidden && el.textContent !== ''; })[0];
        if (visible) {
            // A form in a closed <dialog> (a pop-up) comes back closed after the page reload: open it, or the visitor
            // sees neither the success nor the reason. Other pop-ups can listen for cfl:status and open themselves.
            var dialog = visible.closest('dialog');
            if (dialog && !dialog.open && typeof dialog.showModal === 'function') {
                try { dialog.showModal(); } catch (e) { /* already open elsewhere or not connected */ }
            }
            form.dispatchEvent(new CustomEvent('cfl:status', {
                bubbles: true,
                detail: { formId: id, slot: slot, state: visible === errorEl ? 'error' : 'sent' }
            }));

            // After a full page load the status is announced only if focus moves to it (keyboard and screen readers).
            form.setAttribute('aria-describedby', visible.id || '');
            focusStatus(visible);
            if (typeof visible.scrollIntoView === 'function') visible.scrollIntoView({ block: 'center' });

            // Still not on screen after that (a theme's own pop-up, closed again by the reload, that does not listen
            // for cfl:status): show the same text as a notice at the top of the page, or the visitor sees nothing.
            var status = visible;
            window.requestAnimationFrame(function () {
                if (!status.getClientRects().length) {
                    floatingNotice(status.textContent, status === errorEl);
                }
            });
        }

        if (sentHere && window.history && typeof window.history.replaceState === 'function') {
            params.delete('cfl_sent');
            params.delete('cfl_slot');
            params.delete('cfl_w');
            var query = params.toString();
            window.history.replaceState(window.history.state, '', window.location.pathname + (query ? '?' + query : '') + window.location.hash);
        }
    }

    /* ---------------------------------------------------------------
     *  Messages next to the field (Settings → Appearance)
     *
     *  The words are the browser's own, so they are in the visitor's language.
     *  Shown when a field is left with something wrong in it, or on Send; gone
     *  as soon as it is right. Never while somebody is still typing.
     * --------------------------------------------------------------- */
    var messageCount = 0;

    // Radio buttons and ticks of one question share one message.
    function groupOf(form, control) {
        if (!/^(radio|checkbox)$/.test(control.type) || !control.name) return [control];
        return Array.prototype.filter.call(form.elements, function (c) { return c.type === control.type && c.name === control.name; });
    }

    function mark(form, control, message) {
        var group = groupOf(form, control);
        var id = control.dataset.cflMessage, box = id && document.getElementById(id);

        if (!message) {
            if (!box) return;
            box.parentNode.removeChild(box);
            group.forEach(function (c) {
                c.removeAttribute('aria-invalid');
                delete c.dataset.cflMessage;
                var rest = (c.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (x) { return x && x !== id; }).join(' ');
                if (rest) c.setAttribute('aria-describedby', rest); else c.removeAttribute('aria-describedby');
            });
            return;
        }

        if (!box) {
            box = document.createElement('span');
            box.className = 'cfl-field-error';
            box.id = 'cfl-message-' + (++messageCount);
            var set = group.length > 1 && control.closest('fieldset');
            if (set && form.contains(set)) set.appendChild(box);
            else (control.closest('label') || control).insertAdjacentElement('afterend', box);
            group.forEach(function (c) {
                c.dataset.cflMessage = box.id;
                c.setAttribute('aria-invalid', 'true');
                c.setAttribute('aria-describedby', ((c.getAttribute('aria-describedby') || '') + ' ' + box.id).trim());
            });
        }
        if (box.textContent !== message) box.textContent = message;
    }

    function wrong(control) {
        return !!control.willValidate && !control.validity.valid;
    }

    function checkFields(form) {
        var first = null;
        Array.prototype.forEach.call(form.elements, function (control) {
            if (!control.willValidate) return;
            if (!wrong(control)) {
                if (!groupOf(form, control).some(wrong)) mark(form, control, '');
                return;
            }
            mark(form, control, control.validationMessage);
            first = first || control;
        });
        if (first) first.focus();
        return !first;
    }

    // .cfl-field.is-empty: for a theme's own moving labels, and for our stylesheet where CSS cannot see it (a date).
    function watchEmpty(form) {
        var look = function () {
            Array.prototype.forEach.call(form.querySelectorAll('.cfl-field'), function (field) {
                var control = field.querySelector('input:not([type=radio]):not([type=checkbox]), select, textarea');
                field.classList.toggle('is-empty', !!control && control.value === '');
            });
        };
        ['input', 'change'].forEach(function (name) { form.addEventListener(name, look); });
        form.addEventListener('reset', function () { window.setTimeout(look); }); // the fields are emptied after this event
        look();
    }

    function watchFields(form) {
        form.noValidate = true; // our messages instead of the bubble; without this script the browser still checks
        // Leaving a field is often the start of a tap on the next one. A message shown at that moment moves the page, and
        // the tap misses the box or the Send button: so it waits until the finger or the mouse button is up again.
        var down = false;
        form.addEventListener('pointerdown', function () { down = true; });
        ['pointerup', 'pointercancel'].forEach(function (name) { window.addEventListener(name, function () { down = false; }); });
        form.addEventListener('focusout', function (event) {
            var control = event.target;
            if (!control.willValidate || control.value === '' || /^(radio|checkbox)$/.test(control.type)) return;
            var look = function () {
                if (down) { window.setTimeout(look, 100); return; }
                if (document.activeElement !== control && control.value !== '' && wrong(control)) mark(form, control, control.validationMessage);
            };
            window.setTimeout(look, 250);
        });
        ['input', 'change'].forEach(function (name) {
            form.addEventListener(name, function (event) {
                var control = event.target;
                if (control.dataset && control.dataset.cflMessage && !wrong(control)) mark(form, control, '');
            });
        });
        form.addEventListener('reset', function () {
            Array.prototype.forEach.call(form.elements, function (control) { mark(form, control, ''); });
        });
    }

    /* ---------------------------------------------------------------
     *  Pop-ups
     *
     *  A <dialog>: the browser keeps the focus inside, closes on Escape and
     *  goes back to the button. The markup also carries the command attributes,
     *  so the button works before this script is there.
     * --------------------------------------------------------------- */
    function openPopup(dialog) {
        if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
        dialog.showModal();
        // To the first field, but not by touch: the keyboard would cover half of a form nobody has read yet.
        if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) return;
        var field = Array.prototype.find.call(dialog.querySelectorAll('.cfl-form input, .cfl-form select, .cfl-form textarea'), function (c) {
            return c.type !== 'hidden' && c.tabIndex >= 0 && !c.disabled;
        });
        if (field) field.focus();
    }

    // The pop-up a #cfl-form-12 address means, or null (then the link goes to the form in the page, as any link does).
    function popupFor(hash) {
        var target = /^#cfl-form-\d+(-\d+)?$/.test(hash || '') ? document.getElementById(hash.slice(1)) : null;
        return target ? target.closest('dialog.cfl-popup') : null;
    }

    document.addEventListener('click', function (event) {
        var from = event.target.closest ? event.target.closest('.cfl-open, .cfl-close, a[href*="#cfl-form-"]') : null;
        if (!from) {
            // A click beside the window, for browsers without closedby="any".
            var dialog = event.target;
            if (dialog.matches && dialog.matches('dialog.cfl-popup') && !('closedBy' in dialog)) {
                var box = dialog.getBoundingClientRect();
                if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
            }
            return;
        }
        if (from.matches('.cfl-close')) {
            event.preventDefault();
            from.closest('dialog').close();
            return;
        }
        var popup = from.matches('.cfl-open')
            ? document.getElementById(from.getAttribute('commandfor'))
            : (from.pathname === window.location.pathname && from.host === window.location.host ? popupFor(from.hash) : null);
        if (popup) {
            event.preventDefault();
            openPopup(popup);
        }
    });

    /* ---------------------------------------------------------------
     *  Submission
     * --------------------------------------------------------------- */
    function init(root) {
        var scope = root || document;
        var forms = scope.querySelectorAll('.cfl-form[data-cfl-id]');

        Array.prototype.forEach.call(forms, function (form) {
            if (bound.has(form)) return; // Popups re-run init on open.

            var id = parseInt(form.dataset.cflId, 10);
            var cfg = config()[id];
            if (!cfg) return;

            bound.add(form);
            setup(form, id, cfg);
        });
    }

    function setup(form, id, cfg) {
        var wrap = scopeOf(form);
        var errorEl = wrap.querySelector('.cfl-error');
        var successEl = wrap.querySelector('.cfl-success');
        var submitting = false;

        var button = form.querySelector('button[type="submit"], input[type="submit"]');
        if (!button) {
            button = document.createElement('button');
            button.type = 'submit';
            button.textContent = cfg.buttonLabel;
            var actions = form.querySelector('.cfl-actions');
            if (!actions) {
                actions = document.createElement('div');
                actions.className = 'cfl-actions';
                form.appendChild(actions);
            }
            actions.appendChild(button);
        }
        var idleLabel = button.textContent;

        function busy(state) {
            submitting = state;
            button.disabled = state;
            form.setAttribute('aria-busy', state ? 'true' : 'false');
            if (button.tagName === 'BUTTON') {
                button.textContent = state ? (cfg.sendingLabel || strings().sending || 'Sending…') : idleLabel;
            }
        }

        if (cfg.siteKey) watchForRecaptcha(form);
        prefill(form);
        watchEmpty(form);
        showPlainPostState(form, id, cfg, errorEl, successEl);

        form.addEventListener('input', function () {
            hide(errorEl);
            hide(successEl);
            // The status it pointed at is gone: no reference to an empty node.
            var described = form.getAttribute('aria-describedby');
            if (described && ((errorEl && described === errorEl.id) || (successEl && described === successEl.id))) {
                form.removeAttribute('aria-describedby');
            }
        }, { passive: true });

        // Back to this page from the back/forward cache after a plain POST or an AJAX redirect: the page is restored as
        // it was left, «Sending…» and all. Make the form usable again, without the previous attempt's hidden inputs.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) return;
            removeInjected(form);
            busy(false);
        });

        if (strings().inlineErrors) {
            watchFields(form);
        }

        // Live email feedback, but only once the field has been left.
        if (!strings().inlineErrors) Array.prototype.forEach.call(form.querySelectorAll('input[type="email"]'), function (input) {
            input.addEventListener('blur', function () {
                var bad = input.value !== '' && !input.validity.valid;
                input.setAttribute('aria-invalid', bad ? 'true' : 'false');
                input.classList.toggle('cfl-invalid', bad);
            });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (submitting) return;

            if (strings().inlineErrors) {
                if (!checkFields(form)) {
                    show(errorEl, strings().fixFields || 'Please check the marked fields.');
                    return;
                }
            } else if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
                return;
            }

            hide(errorEl);
            hide(successEl);
            busy(true);

            var sid = newSubmitId();
            var action = cfg.captchaAction || 'coco_form_submit';
            var fellBack = false;

            // Settings → Sending → Send without AJAX: this site's admin-ajax.php is out of visitors' reach, so go
            // straight to the plain POST instead of waiting for a request that can only fail.
            if (cfg.plainOnly && cfg.fallback !== false) {
                if (navigator.onLine === false) {
                    show(errorEl, strings().network || 'Network error. Please check your connection and try again.', form);
                    busy(false);
                    return;
                }
                plainPost().catch(function () {
                    show(errorEl, strings().generic || 'Submission failed. Please try again.', form);
                    busy(false);
                });
                return;
            }

            recaptchaToken(cfg.siteKey, action)
                .then(function (token) { return send(token, true); })
                .catch(function () { return send('', true); });

            function canFallBack() {
                return cfg.fallback !== false && !fellBack && navigator.onLine !== false;
            }

            // The AJAX answer never came back as ours: send the same form as a normal POST to this page. A fresh
            // reCAPTCHA token, because the first one may have been spent by a request that did reach the server.
            function plainPost() {
                fellBack = true;
                return recaptchaToken(cfg.siteKey, action).then(function (token) {
                    setHidden(form, 'cfl_post', '1');
                    setHidden(form, 'cfl_form', String(id));
                    setHidden(form, 'cfl_return', window.location.href.split('#')[0]);
                    setHidden(form, '_cfl_sid', sid);
                    setHidden(form, '_cfl_user_agent', navigator.userAgent || '');
                    setHidden(form, 'recaptcha_token', token);
                    // A theme may have stripped the form's method or action (a pop-up script on one site removed both
                    // «to prevent traditional submission»): without method="post" the browser sends a GET, nothing is
                    // stored and every field lands in the address. Set what this submission needs, every time
                    // (setAttribute: a control named "method" or "action" shadows the properties).
                    form.setAttribute('method', 'post');
                    form.setAttribute('enctype', 'multipart/form-data');
                    form.setAttribute('action', window.location.href.split('#')[0]);
                    form.removeAttribute('target');
                    // form.submit() is shadowed by a control named or id'd "submit"; the prototype method is not.
                    HTMLFormElement.prototype.submit.call(form);
                });
            }

            function send(token, allowNonceRetry) {
                // set(), not append(): one value per key, whatever hidden inputs the form already carries.
                var data = new FormData(form);
                data.set('action', 'cfl_submit');
                data.set('form_id', String(id));
                data.set('_wpnonce', cfg.nonce);
                data.set('_cfl_user_agent', navigator.userAgent || '');
                data.set('_cfl_sid', sid);
                if (token) {
                    data.set('recaptcha_token', token);
                } else {
                    data.delete('recaptcha_token');
                }

                return fetch(cfg.ajax, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                })
                    .then(function (response) {
                        return response.json()
                            .catch(function () { return null; })
                            .then(function (result) { return { ok: response.ok, result: result }; });
                    })
                    .then(function (reply) {
                        var result = reply.result;

                        // A block page, a challenge, a "0" from a stripped handler, any non-2xx: not our answer.
                        if (!reply.ok || !isEnvelope(result)) {
                            if (canFallBack()) return plainPost();
                            show(errorEl, strings().generic || 'Submission failed. Please try again.', form);
                            busy(false);
                            return;
                        }

                        if (result.success) {
                            var payload = result.data || {};
                            show(successEl, payload.warning || payload.message || cfg.successMessage, form);
                            form.reset();
                            if (payload.redirect) {
                                setTimeout(function () { window.location.href = payload.redirect; }, 1500);
                                return;
                            }
                            busy(false);
                            return;
                        }

                        var err = (result && result.data) || {};

                        // A full-page cache can serve a nonce older than its 24h
                        // lifetime. Fetch a fresh one and retry once, instead of
                        // telling the visitor to reload.
                        if (allowNonceRetry && err.code === 'bad_nonce' && cfg.refreshAction) {
                            return refreshNonce(cfg).then(function (ok) {
                                if (ok) return send(token, false);
                                show(errorEl, err.message || strings().generic, form);
                                busy(false);
                            });
                        }

                        show(errorEl, err.message || strings().generic || 'Submission failed. Please try again.', form);
                        busy(false);
                    })
                    .catch(function () {
                        // A blocked request can also surface as a failed fetch (a redirect to a challenge on
                        // another host). Offline, the plain POST would fail too: say so instead.
                        if (canFallBack()) {
                            return plainPost().catch(function () {
                                show(errorEl, strings().generic || 'Submission failed. Please try again.', form);
                                busy(false);
                            });
                        }
                        show(errorEl, strings().network || 'Network error. Please check your connection and try again.', form);
                        busy(false);
                    });
            }
        });
    }

    function refreshNonce(cfg) {
        var body = new FormData();
        body.append('action', cfg.refreshAction);
        body.append('form_id', String(cfg.formId));

        return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result && result.success && result.data && result.data.nonce) {
                    cfg.nonce = result.data.nonce;
                    return true;
                }
                return false;
            })
            .catch(function () { return false; });
    }

    // A link from another page (…/contact/#cfl-form-12) opens the pop-up on arrival.
    function start() {
        init();
        openPopup(popupFor(window.location.hash));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    // Themes that inject a form into a modal call CocoForms.init(modalEl).
    window.CocoForms = { init: init };
    document.addEventListener('cfl:refresh', function (e) {
        init(e && e.detail && e.detail.root ? e.detail.root : document);
    });
})();
