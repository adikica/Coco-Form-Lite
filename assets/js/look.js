/**
 * Coco Form Lite: the look controls (Settings → Look, and a form's «Look» tab) and what they mean for a preview.
 *
 * apply() does in the browser what Look::attributes() and Look::prepare() do on the server, so a choice shows at once.
 * Change one, change the other: tests/looks-same.js compares the two.
 */
window.cflLook = (function () {
    'use strict';

    var root = document.getElementById('cfl-look-set'), cfg = window.cflLookData;
    if (!root || !cfg) return null;

    var $ = function (id) { return document.getElementById(id); };
    var all = function (selector, node) { return Array.prototype.slice.call((node || root).querySelectorAll(selector)); };
    var site = root.dataset.site ? JSON.parse(root.dataset.site) : null;
    var heard = [];

    function raw(name) {
        var radio = root.querySelector('input[type="radio"][name="' + name + '"]');
        if (radio) return (root.querySelector('input[name="' + name + '"]:checked') || radio).value;
        return $(name).value;
    }

    /** The look as the server stores it. */
    function values() {
        var colour = function (name) { var how = raw('look_' + name); return how === 'own' ? $('look_' + name + '_colour').value : how; };
        var font = raw('look_font'), name = $('look_font_name').value.replace(/[^\p{L}\p{N} \-]/gu, '').trim().slice(0, 60);
        return {
            style: raw('look_style'), labels: raw('look_labels'), fields: raw('look_fields'), accent: raw('look_accent'), box: colour('box'), ink: colour('ink'),
            radius: raw('look_radius'), space: raw('look_space'), size: raw('look_size'), font: font === 'own' ? (name ? 'own:' + name : '') : font
        };
    }

    function light(hex) {
        var part = [1, 3, 5].map(function (i) { var v = parseInt(hex.substr(i, 2), 16) / 255; return v <= .04045 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); });
        return .2126 * part[0] + .7152 * part[1] + .0722 * part[2];
    }
    function contrast(a, b) { a = light(a); b = light(b); return (Math.max(a, b) + .05) / (Math.min(a, b) + .05); }

    function vars(look, popup) {
        var box = look.box, ink = look.ink;
        if (popup && box === 'none') box = ink = '';
        var dark = box && box !== 'none' ? light(box) < .3 : ink ? light(ink) > .4 : null;
        var font = look.font;
        return {
            '--cfl-accent': look.accent,
            '--cfl-radius': look.radius + 'px',
            '--cfl-space': look.space === 'normal' ? '' : cfg.spaces[look.space],
            '--cfl-box': box === 'none' ? 'transparent' : box,
            '--cfl-ink': ink || (box === 'none' ? 'currentColor' : ''),
            '--cfl-scheme': dark === null ? '' : dark ? 'dark' : 'light',
            '--cfl-font': !font ? '' : font.indexOf('theme:') === 0 ? 'var(--wp--preset--font-family--' + font.slice(6) + ')' : font.indexOf('own:') === 0 ? '"' + font.slice(4) + '", sans-serif' : cfg.fonts[font],
            '--cfl-size': cfg.sizes[look.size]
        };
    }

    function labelsOf(look, popup) {
        if (look.fields === 'box' && (look.box !== 'none' || popup)) return look.labels;
        return { notch: 'inside', border: 'top' }[look.labels] || look.labels;
    }

    /** Shows the look on a form's box in a preview page. */
    function apply(doc, popup) {
        var box = doc.querySelector('.cfl-wrap'), look = values();
        if (!box) return;
        var nobox = look.box === 'none' && !popup, labels = labelsOf(look, popup);
        Array.prototype.slice.call(box.classList).forEach(function (c) { if (/^cfl-(none|minimal|modern|labels-\w+|fields-\w+|nobox)$/.test(c)) box.classList.remove(c); });
        box.classList.add('cfl-' + look.style, 'cfl-labels-' + labels, 'cfl-fields-' + look.fields);
        box.classList.toggle('cfl-nobox', nobox);
        var set = vars(look, popup);
        Object.keys(set).forEach(function (name) { box.style.setProperty(name, set[name] || 'initial'); });

        if (labels === 'top' || look.style !== 'modern') return;
        all('label', box).forEach(function (label) { label.classList.toggle('cfl-long', label.textContent.replace(/\s+/g, ' ').trim().length > cfg.long); });
        all('input:not([type=checkbox], [type=radio], [type=file], [type=hidden], [type=submit], [type=range], [type=color]), textarea', box).forEach(function (field) { if (!(field.getAttribute('placeholder') || '').trim()) field.setAttribute('placeholder', ' '); });
        all('.cfl-field', box).forEach(function (f) { var c = f.querySelector('input, select, textarea'); f.classList.toggle('is-empty', !!c && c.value === ''); }); // the page's own script does this for visitors
    }

    function refresh() {
        var look = values(), notes = [];
        all('[data-for]').forEach(function (row) { row.hidden = row.dataset.for.split(' ').indexOf(look.style) === -1; });
        all('[data-when]').forEach(function (node) { var when = node.dataset.when.split('='); node.hidden = raw(when[0]) !== when[1]; });
        all('[data-palette]').forEach(function (palette) {
            all('button', palette).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.colour === $(palette.dataset.palette).value)); });
        });
        all('output').forEach(function (out) { out.textContent = $(out.htmlFor.value).value + ' px'; });
        if (site) all('[data-look-row]').forEach(function (row) {
            var own = look[row.dataset.lookRow] !== site[row.dataset.lookRow];
            row.classList.toggle('is-own', own);
            row.querySelector('.cfl-look-reset').hidden = !own;
        });

        if (look.style === 'modern') {
            var button = contrast(look.accent, '#ffffff'), letters = look.ink && look.box && look.box !== 'none' ? contrast(look.ink, look.box) : 21;
            if (button < 4.5) notes.push(cfg.text.button.replace('%s', button.toFixed(1)));
            if (letters < 4.5) notes.push(cfg.text.ink.replace('%s', letters.toFixed(1)));
            if (labelsOf(look) !== look.labels) notes.push(cfg.text.border);
        }
        var list = $('cfl-look-notes');
        list.hidden = !notes.length;
        list.replaceChildren.apply(list, notes.map(function (text) { var li = document.createElement('li'); li.textContent = text; return li; }));
    }

    var telling = false;
    function changed(node) {
        refresh();
        heard.forEach(function (act) { act(); });
        // The page around counts changes: tell it when a click, not the visitor's typing, made one.
        if (node) { telling = true; node.dispatchEvent(new Event('input', { bubbles: true })); telling = false; }
    }

    /** Puts a stored value back into its controls. */
    function put(name, value) {
        var set = function (field, to) {
            var radio = all('input[type="radio"][name="' + field + '"]');
            if (radio.length) radio.forEach(function (r) { r.checked = r.value === to; }); else $(field).value = to;
        };
        if (name === 'box' || name === 'ink') {
            var own = value !== '' && value !== 'none';
            set('look_' + name, own ? 'own' : value);
            if (own) set('look_' + name + '_colour', value);
        } else if (name === 'font') {
            set('look_font', value.indexOf('own:') === 0 ? 'own' : value);
            if (value.indexOf('own:') === 0) set('look_font_name', value.slice(4));
        } else set('look_' + name, value);
    }

    ['input', 'change'].forEach(function (name) { root.addEventListener(name, function () { if (!telling) changed(); }); });
    root.addEventListener('click', function (e) {
        var colour = e.target.closest('[data-colour]'), reset = e.target.closest('.cfl-look-reset');
        if (colour) { var field = $(colour.closest('[data-palette]').dataset.palette); field.value = colour.dataset.colour; changed(field); }
        if (reset) {
            var row = reset.closest('[data-look-row]'), name = row.dataset.lookRow;
            put(name, site[name]);
            var first = row.querySelector('input:checked, .cfl-look-control input, .cfl-look-control select');
            changed(first);
            first.focus();
        }
    });
    refresh();

    return { values: values, apply: apply, refresh: refresh, onchange: function (act) { heard.push(act); } };
})();
