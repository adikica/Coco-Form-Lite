/**
 * Coco Form Lite → Settings. The page works without this file: every section is open and one button saves it all.
 * Here: section tabs, search, live states along the way of a message, the preview, and what is not saved yet.
 */
(function () {
    'use strict';

    var form = document.getElementById('cfl-settings');
    if (!form || !window.cflSettings) return;

    var cfg = window.cflSettings, t = cfg.text;
    var $ = function (id) { return document.getElementById(id); };
    var all = function (selector, root) { return Array.prototype.slice.call((root || form).querySelectorAll(selector)); };
    var field = function (name) { return form.elements[name]; };
    var put = function (text) {
        var values = Array.prototype.slice.call(arguments, 1);
        return text.replace(/%(?:(\d)\$)?s/g, function (m, n) { return values[n ? n - 1 : 0]; });
    };

    /* ---------------------------------------------------------------
     *  Sections and search
     * --------------------------------------------------------------- */
    var tabs = all('[data-tab]'), panels = all('[data-panel]'), current = tabs[0].dataset.tab;
    var find = $('cfl-find'), nothing = $('cfl-nothing');

    function show(key, focus) {
        current = key;
        find.value = '';
        form.classList.remove('is-searching');
        nothing.hidden = true;
        all('[data-row], .cfl-s-card').forEach(function (row) { row.classList.remove('is-out'); });
        tabs.forEach(function (tab) {
            var on = tab.dataset.tab === key;
            tab.setAttribute('aria-selected', String(on));
            tab.tabIndex = on ? 0 : -1;
            if (on && focus) tab.focus();
        });
        panels.forEach(function (panel) { panel.hidden = panel.dataset.panel !== key; });
        try { window.sessionStorage.setItem('cfl-settings-tab', key); } catch (e) { /* storage is off */ }
        if (key === 'look') look();
    }

    function search() {
        var words = find.value.toLowerCase().split(/\s+/).filter(Boolean), hits = 0;
        if (!words.length) { show(current); return; }
        form.classList.add('is-searching');
        panels.forEach(function (panel) {
            var found = 0;
            all('details.cfl-texts', panel).forEach(function (d) { d.open = true; }); // a closed one hides what was found
            all('[data-row]', panel).forEach(function (row) {
                var card = row.closest('.cfl-s-card'), title = card ? card.querySelector('h3').textContent : '';
                var text = (row.textContent + ' ' + title).toLowerCase();
                var hit = words.every(function (w) { return text.indexOf(w) !== -1; });
                row.classList.toggle('is-out', !hit);
                if (hit) found++;
            });
            all('.cfl-s-card', panel).forEach(function (card) { card.classList.toggle('is-out', !card.querySelector('[data-row]:not(.is-out)')); });
            panel.hidden = !found;
            hits += found;
        });
        nothing.hidden = hits > 0;
        nothing.textContent = hits ? '' : t.nothing;
    }

    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { show(tab.dataset.tab); });
        tab.addEventListener('keydown', function (e) {
            var to = { ArrowDown: i + 1, ArrowRight: i + 1, ArrowUp: i - 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
            if (to === undefined) return;
            e.preventDefault();
            show(tabs[(to + tabs.length) % tabs.length].dataset.tab, true);
        });
    });
    find.addEventListener('input', search);
    find.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
        if (e.key === 'Escape' && find.value) { e.preventDefault(); show(current); }
    });
    // A wrong number in a closed section would stop the browser from saving without a word.
    form.addEventListener('invalid', function (e) { var panel = e.target.closest('[data-panel]'); if (panel && panel.hidden) show(panel.dataset.panel); }, true);

    /* ---------------------------------------------------------------
     *  States: what the settings on the screen mean
     * --------------------------------------------------------------- */
    function lines() {
        return field('forbidden_words').value.split(/\r?\n/).filter(function (l) { return l.trim(); }).length;
    }

    // A saved key belongs to the service it was saved for.
    var aiSaved = field('ai_provider').value;
    function aiReady() {
        var key = field('ai_key'), service = field('ai_provider').value;
        return key.value.trim() !== '' || (key.dataset.saved === '1' && service === aiSaved) || cfg.aiKeys.indexOf(service) !== -1;
    }

    function states() {
        var on = function (name) { return field(name).checked; };
        var number = function (name) { return parseInt(field(name).value, 10) || 0; };
        var phrases = lines(), links = field('max_links').value.trim(), secret = field('recaptcha_secret');
        var minute = number('rate_limit_per_minute'), hour = number('rate_limit_per_hour');
        var site = field('recaptcha_site_key').value.trim() !== '', hasSecret = secret.dataset.saved === '1' || secret.value.trim() !== '';
        var ai = field('ai_provider').value, paused = cfg.aiPaused && ai === aiSaved && !field('ai_key').value.trim();
        all('[data-ai-note]').forEach(function (note) { note.hidden = note.dataset.aiNote !== ai; });
        field('ai_model').placeholder = ai ? field('ai_provider').selectedOptions[0].dataset.model : '';
        var rules = {
            pace: [on('rate_limit_enabled') && (minute || hour) > 0, minute ? put(t.perMinute, minute) : put(t.perHour, hour)],
            emails: [on('block_disposable_emails'), t.on],
            words: [phrases > 0, put(t.phrases, phrases)],
            names: [on('block_bot_names'), t.on],
            links: [links !== '', links === '0' ? t.noLinks : put(t.upTo, links), t.noLimit],
            captcha: [site && hasSecret, put(t.from, field('recaptcha_threshold').value), site ? t.noSecret : t.off],
            ai: [!cfg.aiOff && ai !== '' && aiReady() && !paused, field('ai_mode').value === 'hold' ? t.holds : t.notes, cfg.aiOff || !ai ? t.off : paused ? t.paused : t.noKey]
        };
        var count = 0, keys = Object.keys(rules);
        keys.forEach(function (key) {
            var rule = rules[key], stop = form.querySelector('[data-rule="' + key + '"]');
            if (rule[0]) count++;
            stop.classList.toggle('is-on', rule[0]);
            stop.querySelector('[data-station]').textContent = rule[0] ? rule[1] : rule[2] || t.off;
        });

        var special = ['plain_post_only', 'trust_proxy', 'strict_fields'].filter(on).length, days = number('retention_days');
        var style = all('[name="look_style"]').find(function (r) { return r.checked; });
        var texts = {
            spam: put(t.rules, count, keys.length),
            captcha: rules.captcha[0] ? t.on : rules.captcha[2],
            ai: rules.ai[0] ? rules.ai[1] : rules.ai[2],
            look: style ? style.closest('label').querySelector('b').textContent : '',
            texts: t.languages,
            files: field('max_file_size').value + ' MB',
            privacy: days ? put(t.days, days) : t.forever,
            tech: special ? put(t.special, special) : t.standard
        };
        Object.keys(texts).forEach(function (key) { form.querySelector('[data-state="' + key + '"]').textContent = texts[key]; });

        all('.cfl-slider output').forEach(function (out) { out.textContent = $(out.htmlFor.value).value + (out.dataset.unit || ''); });
    }

    // A station leads to its setting.
    all('button.cfl-path-stop').forEach(function (stop) {
        stop.addEventListener('click', function () {
            var row = form.querySelector('.cfl-s-row[data-row="' + stop.parentNode.dataset.rule + '"]');
            show(row.closest('[data-panel]').dataset.panel);
            row.querySelector('.cfl-s-control input, .cfl-s-control textarea, .cfl-s-control select').focus({ preventScroll: true });
            row.scrollIntoView({ block: 'center', behavior: calm() ? 'auto' : 'smooth' });
        });
    });

    function calm() { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; }

    /* ---------------------------------------------------------------
     *  Try a message: it walks the line and stops where a rule holds it
     * --------------------------------------------------------------- */
    var walk = 0;
    function clear() {
        walk++;
        all('[data-rule]').forEach(function (stop) { stop.classList.remove('is-lit', 'is-held'); });
        $('cfl_try_result').textContent = '';
        $('cfl_try_result').className = '';
    }

    function travel(rule, text) {
        var stops = all('[data-rule]'), mine = ++walk, end = rule ? stops.findIndex(function (s) { return s.dataset.rule === rule; }) : stops.length - 1;
        var step = function (i) {
            if (mine !== walk) return;
            stops[i].classList.add(rule && i === end ? 'is-held' : 'is-lit');
            if (i < end) { if (calm()) step(i + 1); else window.setTimeout(step, 110, i + 1); return; }
            $('cfl_try_result').className = rule ? 'is-held' : 'is-lit';
            $('cfl_try_result').textContent = text;
        };
        step(0);
    }

    $('cfl_try_text').addEventListener('input', clear);
    $('cfl_try_button').addEventListener('click', function (e) {
        var button = e.currentTarget, data = new FormData();
        clear();
        data.set('action', 'cfl_try_message');
        data.set('_ajax_nonce', cfg.tryNonce);
        data.set('text', $('cfl_try_text').value);
        data.set('forbidden_words', field('forbidden_words').value);
        data.set('forbidden_whole_words', field('forbidden_whole_words').checked ? '1' : '0');
        data.set('max_links', field('max_links').value);
        button.disabled = true;
        fetch(window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r || !r.success) throw 0;
                if (r.data.empty) { $('cfl_try_result').textContent = r.data.text; $('cfl_try_text').focus(); return; }
                if (r.data.rule || cfg.aiOff || !field('ai_provider').value || !aiReady()) { travel(r.data.rule, r.data.text); return; }
                return askAi($('cfl_try_text').value).then(function (ai) { travel(ai.held ? 'ai' : '', ai.text); }); // like the real way: last, and only what got through
            })
            .catch(function () { $('cfl_try_result').className = 'is-held'; $('cfl_try_result').textContent = t.tryError; })
            .finally(function () { button.disabled = false; });
    });

    function askAi(text) {
        var data = new FormData();
        data.set('action', 'cfl_test_ai');
        data.set('_ajax_nonce', cfg.aiNonce);
        data.set('provider', field('ai_provider').value);
        data.set('key', field('ai_key').value);
        data.set('model', field('ai_model').value.trim());
        data.set('mode', field('ai_mode').value);
        data.set('text', text);
        return fetch(window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r || !r.success) throw 0;
                if (r.data.ok && r.data.saved && cfg.aiPaused) { // it works again: the server has ended the pause
                    cfg.aiPaused = false;
                    $('cfl-ai-paused').hidden = true;
                    states();
                }
                return r.data;
            });
    }

    $('cfl-ai-test').addEventListener('click', function (e) {
        var button = e.currentTarget, out = $('cfl-ai-result');
        button.disabled = true;
        out.className = '';
        out.textContent = t.testing;
        askAi('')
            .then(function (r) { out.className = r.ok ? 'is-good' : 'is-bad'; out.textContent = r.text; })
            .catch(function () { out.className = 'is-bad'; out.textContent = t.tryError; })
            .finally(function () { button.disabled = false; });
    });

    // A result belongs to what was tested.
    ['ai_provider', 'ai_key', 'ai_model'].forEach(function (name) {
        field(name).addEventListener('input', function () { $('cfl-ai-result').textContent = ''; });
    });

    var recommended = $('cfl-recommended');
    if (recommended && cfg.missing.length) {
        recommended.hidden = false;
        recommended.addEventListener('click', function () {
            recommended.hidden = true;
            $('cfl-recommended-done').textContent = put(t.added, addPhrases(cfg.missing));
            field('forbidden_words').focus();
        });
    }

    // New lines from the spam the AI found. Asked after the page is there: the server counts through old messages.
    function addPhrases(phrases) {
        var area = field('forbidden_words'), have = area.value.split(/\r?\n/).map(function (l) { return l.trim().toLowerCase(); });
        var add = phrases.filter(function (w) { return have.indexOf(w.toLowerCase()) === -1; });
        area.value = (area.value.trim() ? area.value.replace(/\s+$/, '') + '\n' : '') + add.join('\n');
        update();
        return add.length;
    }

    var suggest = $('cfl-suggest');
    if (cfg.suggest) {
        var ask = new FormData();
        ask.set('action', 'cfl_suggestions');
        ask.set('_ajax_nonce', cfg.suggest);
        fetch(window.ajaxurl, { method: 'POST', body: ask, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r || !r.success || !r.data.length) return;
                r.data.forEach(function (item) {
                    var line = document.createElement('li'), text = document.createElement('div'), button = document.createElement('button');
                    [['b', item.phrase], ['span', item.words], ['q', item.example]].forEach(function (part) {
                        var node = document.createElement(part[0]);
                        node.textContent = part[1];
                        text.appendChild(node);
                    });
                    button.type = 'button';
                    button.className = 'button';
                    button.textContent = t.add;
                    button.setAttribute('aria-label', put(t.addPhrase, item.phrase));
                    button.addEventListener('click', function () {
                        addPhrases([item.phrase]);
                        line.hidden = true; // «Discard» brings it back
                        var next = suggest.querySelector('li:not([hidden]) button');
                        suggest.hidden = !next;
                        (next || field('forbidden_words')).focus();
                    });
                    line.append(text, button);
                    suggest.querySelector('ul').appendChild(line);
                });
                suggest.hidden = false;
            })
            .catch(function () { /* an offer, nothing more */ });
    }

    /* ---------------------------------------------------------------
     *  Look: a sample form in the theme (the controls are look.js)
     * --------------------------------------------------------------- */
    var frame = $('cfl-look').querySelector('iframe');
    function look() {
        if (!frame.src) frame.src = cfg.lookUrl;
        var doc = null;
        try { doc = frame.contentDocument; } catch (e) { return; }
        if (!doc || !doc.querySelector('.cfl-form')) return;
        window.cflLook.apply(doc);
        frame.classList.remove('is-loading');
        window.requestAnimationFrame(function () { frame.style.height = Math.min(900, Math.max(360, doc.querySelector('main').offsetHeight + 8)) + 'px'; });
    }
    frame.addEventListener('load', look);

    /* ---------------------------------------------------------------
     *  Not saved yet
     * --------------------------------------------------------------- */
    function snapshot() {
        var out = {};
        all('input[name], textarea[name], select[name]').forEach(function (f) {
            if (f.type === 'hidden' || (f.type === 'radio' && !f.checked)) return;
            out[f.name] = f.type === 'checkbox' ? String(f.checked) : f.value;
        });
        return out;
    }
    var before = snapshot(), sending = false;

    function changed() {
        var now = snapshot();
        return Object.keys(now).filter(function (name) { return now[name] !== before[name]; });
    }

    function update() {
        states();
        if (current === 'look' || form.classList.contains('is-searching')) look();
        var names = changed();
        $('cfl-changes').textContent = names.length === 0 ? t.saved : names.length === 1 ? t.change : put(t.changes, names.length);
        $('cfl-discard').hidden = names.length === 0;
        form.classList.toggle('has-changes', names.length > 0);
        all('.cfl-s-row').forEach(function (row) {
            row.classList.toggle('is-changed', all('[name]', row).some(function (f) { return names.indexOf(f.name) !== -1; }));
        });
    }

    form.addEventListener('input', function (e) { if (e.target.name) update(); });
    form.addEventListener('change', function (e) { if (e.target.name) update(); });
    form.addEventListener('submit', function () { sending = true; });
    $('cfl-discard').addEventListener('click', function () {
        form.reset();
        window.cflLook.refresh();
        if (recommended && cfg.missing.length) { recommended.hidden = false; $('cfl-recommended-done').textContent = ''; }
        all('li', suggest).forEach(function (line) { line.hidden = false; suggest.hidden = false; });
        clear();
        update();
    });
    window.addEventListener('beforeunload', function (e) { if (!sending && changed().length) e.preventDefault(); });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 's') { e.preventDefault(); form.requestSubmit(); }
    });

    /* ---------------------------------------------------------------
     *  Start
     * --------------------------------------------------------------- */
    form.classList.add('is-ready');
    ['.cfl-s-nav', '.cfl-path', '.cfl-look-preview'].forEach(function (selector) { all(selector).forEach(function (n) { n.hidden = false; }); });
    find.parentNode.hidden = false;
    var last = null;
    try { last = window.sessionStorage.getItem('cfl-settings-tab'); } catch (e) { /* storage is off */ }
    var asked = window.location.hash.slice(1); // …#look, from a form's «Look» tab
    if (tabs.some(function (tab) { return tab.dataset.tab === asked; })) last = asked;
    show(tabs.some(function (tab) { return tab.dataset.tab === last; }) ? last : current);
    update();
})();
