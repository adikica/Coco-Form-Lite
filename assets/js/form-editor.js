/**
 * Coco Form Lite: the form editor.
 *
 * The form's HTML in #form_html is the only copy of the form. It is read into an inert document; the field list shows
 * that document, changes it in place, and writes it back only after a change. So a form written by hand keeps its
 * classes and wrappers, and a form nobody touches here is saved exactly as it was.
 */
(function () {
    'use strict';

    var root = document.getElementById('cfl-editor');
    var source = document.getElementById('form_html');
    if (!root || !source || !window.cflEditor) return;

    var cfg = window.cflEditor;
    var $ = function (id) { return document.getElementById(id); };
    var form = null;          // the inert document
    var fresh = new WeakSet(); // controls added in this visit: their name still follows the label
    var open = null;          // the unit whose settings are open
    var past = [], future = [];

    /* ---------------------------------------------------------------
     *  Small helpers
     * --------------------------------------------------------------- */
    function el(tag, props, children) {
        var node = document.createElement(tag);
        Object.keys(props || {}).forEach(function (key) {
            if (key === 'text') node.textContent = props[key];
            else if (key === 'on') Object.keys(props.on).forEach(function (evt) { node.addEventListener(evt, props.on[evt]); });
            else if (props[key] === true) node.setAttribute(key, '');
            else if (props[key] !== false && props[key] !== null && props[key] !== undefined) node.setAttribute(key, props[key]);
        });
        (children || []).forEach(function (child) { if (child) node.append(child); });
        return node;
    }

    function plain(text) {
        return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    }

    function slug(text) {
        return plain(text).replace(/ı/g, 'i').replace(/ß/g, 'ss').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40) || 'field';
    }

    function controlsIn(node) {
        return Array.prototype.filter.call(node.querySelectorAll('input,select,textarea,button'), function (c) { return c.type !== 'hidden'; });
    }

    function isSend(control) {
        return (control.localName === 'button' && (control.getAttribute('type') || 'submit') === 'submit') ||
            (control.localName === 'input' && /^(submit|image)$/.test(control.type));
    }

    function baseName(control) {
        return (control.getAttribute('name') || '').replace(/\[\]$/, '');
    }

    function freeName(wanted, except) {
        var used = controlsIn(form.body).filter(function (c) { return except.indexOf(c) === -1; }).map(baseName);
        var name = wanted, n = 2;
        while (used.indexOf(name) !== -1) name = wanted + '_' + n++;
        return name;
    }

    /* ---------------------------------------------------------------
     *  Reading: from HTML to units (one unit = one card)
     * --------------------------------------------------------------- */
    function read() {
        form = new DOMParser().parseFromString('<body>' + source.value + '</body>', 'text/html');
    }

    function units() {
        var list = [], used = [];
        controlsIn(form.body).forEach(function (control) {
            if (used.indexOf(control) !== -1) return;
            var members = [control];
            if (/^(radio|checkbox)$/.test(control.type) && control.name) {
                members = controlsIn(form.body).filter(function (c) { return c.type === control.type && c.getAttribute('name') === control.getAttribute('name'); });
            }
            used = used.concat(members);

            // The largest element that holds these controls and no others.
            var node = control;
            while (node.parentElement !== form.body && (
                members.some(function (m) { return !node.contains(m); }) ||
                controlsIn(node.parentElement).every(function (c) { return members.indexOf(c) !== -1; })
            )) node = node.parentElement;

            list.push({ node: node, control: control, members: members, kind: kindOf(control, members) });
        });

        // Headings and paragraphs between the fields.
        Array.prototype.forEach.call(form.body.children, function (child) {
            if (controlsIn(child).length || !child.textContent.trim()) return;
            list.push({ node: child, control: null, members: [], kind: 'words' });
        });

        return list.sort(function (a, b) {
            return a.node.compareDocumentPosition(b.node) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
        });
    }

    function kindOf(control, members) {
        if (isSend(control)) return 'send';
        if (control.localName === 'textarea') return 'textarea';
        if (control.localName === 'select') return 'select';
        if (control.type === 'radio') return 'radio';
        if (control.type === 'checkbox') return members.length > 1 || /\[\]$/.test(control.name) ? 'checks' : 'agree';
        return KINDS[control.type] ? control.type : 'text';
    }

    // The element whose words name the unit.
    function labelNode(unit) {
        if (unit.kind === 'send') return unit.control;
        if (unit.kind === 'words') return unit.node;
        if (unit.kind === 'radio' || unit.kind === 'checks') {
            return unit.node.querySelector('legend') || unit.node.querySelector('.cfl-label');
        }
        var id = unit.control.id;
        var byFor = id ? Array.prototype.find.call(form.body.querySelectorAll('label[for]'), function (l) { return l.htmlFor === id; }) : null;
        return byFor || unit.control.closest('label');
    }

    // The one text node that can be edited, or null when the label holds more than plain words (a link, bold text).
    function words(node) {
        if (!node) return null;
        var texts = Array.prototype.filter.call(node.childNodes, function (n) { return n.nodeType === 3 && n.data.trim(); });
        var rich = Array.prototype.some.call(node.children, function (c) { return !c.matches('input,select,textarea') && c.textContent.trim(); });
        return texts.length === 1 && !rich ? texts[0] : null;
    }

    function labelText(unit) {
        if (unit.kind === 'send' && unit.control.localName === 'input') return unit.control.value;
        var node = labelNode(unit);
        if (!node) return '';
        var copy = node.cloneNode(true);
        Array.prototype.forEach.call(copy.querySelectorAll('select,textarea'), function (c) { c.remove(); });
        return copy.textContent.replace(/\s+/g, ' ').trim().replace(/\s*\*$/, '');
    }

    // The star visitors know stands in the text, so it is there with every theme's styles.
    function starred(unit, text) {
        return text + (unit.control && unit.control.required && !/^(send|words)$/.test(unit.kind) ? ' *' : '');
    }

    function setLabel(unit, text) {
        if (unit.kind === 'send' && unit.control.localName === 'input') { unit.control.setAttribute('value', text); return; }
        text = starred(unit, text);
        var node = labelNode(unit), target = words(node);
        if (target) {
            target.data = target.data.replace(/^(\s*)[\s\S]*?(\s*)$/, function (all, a, b) { return a + text + b; });
        } else if (node && !node.textContent.trim()) {
            node.append(form.createTextNode(text));
        } else if (!node && unit.control) {
            var id = unit.control.id || (unit.control.id = 'cfl_' + slug(baseName(unit.control) || text));
            var label = form.createElement('label');
            label.htmlFor = id;
            label.textContent = text;
            unit.control.before(label, '\n  ');
        }
    }

    function rename(unit, name) {
        var old = baseName(unit.control);
        unit.members.forEach(function (m) { m.setAttribute('name', name + (/\[\]$/.test(m.getAttribute('name') || '') ? '[]' : '')); });
        if (unit.members.length === 1 && unit.control.id && unit.control.id === old) {
            var node = labelNode(unit);
            if (node && node.htmlFor === old) node.htmlFor = name;
            unit.control.id = name;
        }
    }

    function optionTexts(unit) {
        if (unit.kind === 'select') {
            return Array.prototype.filter.call(unit.control.options, function (o) { return o.getAttribute('value') !== ''; }).map(function (o) { return o.text; });
        }
        return unit.members.map(function (m) { var l = m.closest('label') || (m.id && form.body.querySelector('label[for="' + CSS.escape(m.id) + '"]')); return l ? l.textContent.replace(/\s+/g, ' ').trim() : m.value; });
    }

    // Values stay with their text: a stored entry and a theme may count on «support» for «Technical support».
    function setOptions(unit, texts) {
        var before = optionTexts(unit);
        if (unit.kind === 'select') {
            var old = Array.prototype.filter.call(unit.control.options, function (o) { return o.getAttribute('value') !== ''; });
            old.forEach(function (o) { o.remove(); });
            texts.forEach(function (text) {
                var i = before.indexOf(text), option = i !== -1 ? old[i] : form.createElement('option');
                if (i === -1) option.textContent = text;
                unit.control.append('  ', option, '\n  ');
            });
            return;
        }
        var labels = unit.members.map(function (m) { return m.closest('label'); });
        if (labels.some(function (l) { return !l; })) return;
        var last = labels[labels.length - 1], pattern = labels[0].cloneNode(true), after = last.nextSibling, holder = last.parentNode;
        labels.forEach(function (l) { l.remove(); });
        unit.members = texts.map(function (text) {
            var i = before.indexOf(text), label = i !== -1 ? labels[i] : pattern.cloneNode(true), input = label.querySelector('input');
            if (i === -1) {
                input.value = text;
                input.setAttribute('value', text);
                input.removeAttribute('id');
                input.removeAttribute('checked');
                var t = words(label);
                if (t) t.data = ' ' + text; else label.append(' ' + text);
            }
            holder.insertBefore(label, after);
            return input;
        });
        unit.control = unit.members[0] || unit.control;
    }

    /* ---------------------------------------------------------------
     *  Making new fields
     * --------------------------------------------------------------- */
    var KINDS = {
        text: { name: 'Short answer', icon: 'editor-textcolor' }, textarea: { name: 'Long answer', icon: 'text' },
        email: { name: 'Email', icon: 'email' }, tel: { name: 'Phone', icon: 'phone' },
        select: { name: 'Choose one, from a list', icon: 'arrow-down-alt2' }, radio: { name: 'Choose one, all visible', icon: 'marker' },
        checks: { name: 'Choose several', icon: 'yes' }, agree: { name: 'Tick to agree', icon: 'yes-alt' },
        date: { name: 'Date', icon: 'calendar-alt' }, number: { name: 'Number', icon: 'calculator' },
        file: { name: 'File', icon: 'paperclip' }, url: { name: 'Web address', icon: 'admin-links' },
        time: { name: 'Time', icon: 'clock' },
        words: { name: 'Text', icon: 'editor-paragraph' }, send: { name: 'Send button', icon: 'migrate' }
    };
    var ADDABLE = ['text', 'textarea', 'email', 'tel', 'select', 'radio', 'checks', 'agree', 'date', 'number', 'file', 'words'];

    // What a question asks for, from its words. English, Italian, Albanian, French, German, Spanish.
    var GUESS = [
        ['email', /\be-?mail\b|posta elettronica|\bcorreo\b/],
        ['tel', /\bphone\b|\btel\b|telefon|\bmobile\b|cellulare|\bcelular|whatsapp|telephone|handy/],
        ['agree', /^(i (agree|accept|consent)|accetto|acconsento|ho letto|autorizzo|pranoj|jam dakord|j'accepte|ich (stimme|akzeptiere)|acepto)/],
        ['file', /\b(file|upload|attach|allega|cv|curriculum|resume|photo|foto|fotografi|dokument|bashkengjit|fichier|datei|archivo)/],
        ['url', /\b(website|web site|sito( web)?|url|faqja e internetit|site web|webseite|sitio web)\b/],
        ['date', /\b(date|data|giorno|dita|datum|fecha|jour)\b/],
        ['time', /\b(time|ora|orario|uhrzeit|heure|hora)\b/],
        ['number', /\b(how many|number of|quanti|quante|numero di|sa persona|numri i (personave|dhomave)|combien|wie viele|cuantos|cuantas)\b/],
        ['textarea', /\b(message|messaggio|mesazh|comment|note|notes|shenime|details|dettagli|detaje|describe|descri|pershkr|kerkes|richiesta|request|nachricht|mensaje|pyetj|tell us)/]
    ];
    var AUTOCOMPLETE = [
        ['given-name', /^(first name|given name|nome|emri|prenom|vorname|nombre)$/], ['family-name', /^(last name|surname|family name|cognome|mbiemri|nom de famille|nachname|apellidos?)$/],
        ['name', /^(full |your )?name$|nome e cognome|emri dhe mbiemri|nom complet/], ['organization', /company|azienda|societa|kompani|firma|entreprise|empresa/],
        ['street-address', /^(address|indirizzo|adresa|adresse|direccion)$/], ['address-level2', /^(city|town|citta|qyteti|ville|stadt|ciudad)$/], ['postal-code', /post(al)? ?code|\bzip\b|\bcap\b|kodi postar|plz/]
    ];

    function guess(label) {
        var text = plain(label), hit = GUESS.find(function (g) { return g[1].test(text); });
        return hit ? hit[0] : 'text';
    }

    function autocompleteFor(kind, label) {
        if (kind === 'email' || kind === 'tel' || kind === 'url') return kind;
        if (kind !== 'text') return '';
        var text = plain(label), hit = AUTOCOMPLETE.find(function (a) { return a[1].test(text); });
        return hit ? hit[0] : '';
    }

    function make(kind, label, required, options) {
        var name = freeName(slug(label), []), box = form.createElement(/^(radio|checks)$/.test(kind) ? 'fieldset' : 'div'), control;
        box.className = 'cfl-field';
        var add = function (parent, tag, props, text) {
            var node = form.createElement(tag);
            Object.keys(props).forEach(function (k) { if (props[k] !== '' && props[k] !== false) node.setAttribute(k, props[k] === true ? '' : props[k]); });
            if (text) node.textContent = text;
            parent.append('\n  ', node);
            return node;
        };

        if (kind === 'words') {
            var p = form.createElement('p');
            p.textContent = label;
            return p;
        }
        if (kind === 'send') {
            box.className = 'cfl-actions';
            add(box, 'button', { type: 'submit' }, label);
        } else if (kind === 'radio' || kind === 'checks') {
            add(box, 'legend', {}, label + (kind === 'radio' && required ? ' *' : ''));
            (options.length ? options : ['Option 1', 'Option 2']).forEach(function (text) {
                var row = add(box, 'label', {}), input = form.createElement('input');
                input.type = kind === 'radio' ? 'radio' : 'checkbox';
                input.setAttribute('name', name + (kind === 'checks' ? '[]' : ''));
                input.setAttribute('value', text);
                if (kind === 'radio' && required) input.required = true;
                row.append(input, ' ' + text);
                fresh.add(input);
            });
        } else if (kind === 'agree') {
            var row = add(box, 'label', {});
            control = form.createElement('input');
            control.type = 'checkbox';
            control.setAttribute('name', name);
            control.setAttribute('value', 'yes');
            row.append(control, ' ' + label + (required ? ' *' : ''));
        } else {
            add(box, 'label', { 'for': name }, label + (required ? ' *' : ''));
            var tag = kind === 'textarea' || kind === 'select' ? kind : 'input';
            control = add(box, tag, { type: tag === 'input' ? kind : '', id: name, name: name, rows: kind === 'textarea' ? '5' : '', autocomplete: autocompleteFor(kind, label) });
            if (kind === 'select') {
                control.append('\n    ');
                [''].concat(options.length ? options : ['Option 1', 'Option 2']).forEach(function (text) {
                    var option = form.createElement('option');
                    if (text === '') option.setAttribute('value', '');
                    option.textContent = text === '' ? '…' : text;
                    control.append(option, '\n  ');
                });
            }
        }
        if (control) {
            if (required) control.required = true;
            fresh.add(control);
        }
        box.append('\n');
        return box;
    }

    function insert(node) {
        var send = units().find(function (u) { return u.kind === 'send'; });
        if (send && send.node.parentElement === form.body) send.node.before(node, '\n\n');
        else form.body.append('\n', node, '\n');
    }

    // One question per line. «Name *» = must be filled in; «Service: windows, doors» = answers to choose from.
    function fromLines(text, sendLabel) {
        text.split(/\r?\n/).forEach(function (line) {
            line = line.replace(/^\s*(?:[-•–]|\d+[.)])\s*/, '').trim();
            if (!line) return;
            var required = /\*\s*$/.test(line) || /\*\s*:/.test(line);
            line = line.replace(/\s*\*\s*(?=$|:)/, '');
            var parts = /^([^:]+):\s*(.+)$/.exec(line);
            var options = parts ? parts[2].split(/\s*[,;/|]\s*/).filter(Boolean) : [];
            var label = parts && options.length > 1 ? parts[1].trim() : line.replace(/:\s*$/, '');
            if (options.length < 2) options = [];
            insert(make(options.length > 4 ? 'select' : options.length ? 'radio' : guess(label), label, required, options));
        });
        if (!units().some(function (u) { return u.kind === 'send'; })) form.body.append('\n', make('send', sendLabel || 'Send', false, []), '\n');
    }

    // The send button speaks the language of the questions: the ready list that shares the most words with them.
    function languageOf(text) {
        var wordsOf = function (t) { return plain(t).split(/[^a-z]+/).filter(function (w) { return w.length > 3; }); };
        var asked = wordsOf(text), best = language, most = 0;
        [language].concat(Object.keys(RECIPES)).forEach(function (key) {
            var known = wordsOf(Object.values(RECIPES[key].forms).join(' '));
            var hits = asked.filter(function (w) { return known.indexOf(w) !== -1; }).length;
            if (hits > most) { most = hits; best = key; }
        });
        return best;
    }

    var RECIPES = cfg.ready; // languages/visitors/*.php, and the theme's own

    /* ---------------------------------------------------------------
     *  Writing back, undo
     * --------------------------------------------------------------- */
    function write(redraw) {
        var html = form.body.innerHTML.replace(/^\s+|\s+$/g, '') + '\n';
        if (html === source.value) return;
        past.push(source.value);
        if (past.length > 100) past.shift();
        future = [];
        source.value = html;
        source.dispatchEvent(new Event('change', { bubbles: true }));
        if (redraw !== false) draw();
        after();
    }

    function step(from, to) {
        if (!from.length) return;
        to.push(source.value);
        source.value = from.pop();
        open = null;
        read(); draw(); after();
    }

    // Moving swaps two units: a field inside a row of the theme's grid changes places, the grid stays.
    function move(unit, by) {
        var list = units(), at = list.findIndex(function (u) { return u.node === unit.node; }), other = list[at + by];
        if (!other || other.node.contains(unit.node) || unit.node.contains(other.node)) return;
        var a = form.createComment(''), b = form.createComment('');
        unit.node.replaceWith(a); other.node.replaceWith(b);
        a.replaceWith(other.node); b.replaceWith(unit.node);
        write();
        focusCard(at + by, by < 0 ? '.cfl-up' : '.cfl-down');
        say(labelText(unit) + ': place ' + (at + by + 1) + ' of ' + list.length);
    }

    function focusCard(index, selector) {
        var card = $('cfl-units').children[index], target = card && (card.querySelector(selector + ':not([disabled])') || card.querySelector('.cfl-card-open'));
        if (target) target.focus();
    }

    function say(text) {
        live.textContent = '';
        window.setTimeout(function () { live.textContent = text; }, 50);
    }
    var live = el('p', { 'class': 'screen-reader-text', role: 'status', 'aria-live': 'polite' });
    root.append(live);

    /* ---------------------------------------------------------------
     *  Drawing the list
     * --------------------------------------------------------------- */
    function draw() {
        var list = units(), holder = $('cfl-units');
        holder.replaceChildren.apply(holder, list.map(function (unit, i) { return card(unit, i, list.length); }));
        start(list.length === 0);
        adder(list.length > 0);
    }

    function card(unit, index, count) {
        var kind = KINDS[unit.kind], opened = open === unit.node, id = 'cfl-card-' + index;
        var title = el('span', { 'class': 'cfl-card-title', text: labelText(unit) || '(no label)' });
        var star = el('span', { 'class': 'cfl-card-star', text: unit.control && unit.control.required ? '*' : '', title: 'Must be filled in' });
        var head = el('div', { 'class': 'cfl-card-head' }, [
            el('span', { 'class': 'cfl-grip dashicons dashicons-move', 'aria-hidden': 'true', draggable: 'true', on: { dragstart: function (e) { e.dataTransfer.setData('text/plain', String(index)); e.dataTransfer.effectAllowed = 'move'; li.classList.add('is-dragged'); }, dragend: function () { li.classList.remove('is-dragged'); } } }),
            el('button', { type: 'button', 'class': 'cfl-card-open', 'aria-expanded': String(opened), 'aria-controls': id, on: { click: function () { open = opened ? null : unit.node; draw(); focusCard(index, '.cfl-card-open'); } } }, [
                el('span', { 'class': 'dashicons dashicons-' + kind.icon, 'aria-hidden': 'true' }),
                el('span', { 'class': 'cfl-card-text' }, [el('span', { 'class': 'cfl-card-name' }, [title, star]), el('span', { 'class': 'cfl-card-kind', text: kind.name })])
            ]),
            tool('cfl-up', 'arrow-up-alt2', 'Move up', function () { move(unit, -1); }, index === 0),
            tool('cfl-down', 'arrow-down-alt2', 'Move down', function () { move(unit, 1); }, index === count - 1),
            unit.kind !== 'send' ? tool('cfl-copy', 'admin-page', 'Duplicate', function () { duplicate(unit); }) : null,
            tool('cfl-drop', 'trash', 'Remove', function () { unit.node.remove(); open = null; write(); focusCard(Math.max(0, index - 1), '.cfl-card-open'); say('Removed. Undo brings it back.'); })
        ]);
        var li = el('li', { 'class': 'cfl-card' + (opened ? ' is-open' : '') + (unit.kind === 'send' ? ' is-send' : ''), on: {
            keydown: function (e) { if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(unit, e.key === 'ArrowUp' ? -1 : 1); } },
            dragover: function (e) { e.preventDefault(); li.classList.add('is-over'); }, dragleave: function () { li.classList.remove('is-over'); },
            drop: function (e) {
                e.preventDefault();
                var from = parseInt(e.dataTransfer.getData('text/plain'), 10), list = units();
                li.classList.remove('is-over');
                if (!list[from] || from === index) return;
                var a = list[from].node, b = list[index].node;
                if (a.contains(b) || b.contains(a)) return;
                if (a.parentNode === b.parentNode) { if (from < index) b.after('\n', a); else b.before(a, '\n'); write(); } else move(list[from], index - from);
            }
        } }, [head, opened ? settings(unit, id, title, star) : null]);
        return li;
    }

    function tool(cls, icon, name, act, off) {
        return el('button', { type: 'button', 'class': 'cfl-tool ' + cls, title: name, 'aria-label': name, disabled: !!off, on: { click: act } }, [el('span', { 'class': 'dashicons dashicons-' + icon, 'aria-hidden': 'true' })]);
    }

    function duplicate(unit) {
        var copy = unit.node.cloneNode(true), name = freeName(baseName(unit.control || copy) || 'field', []);
        controlsIn(copy).forEach(function (c) {
            if (unit.control) { var many = /\[\]$/.test(c.getAttribute('name') || ''); c.setAttribute('name', name + (many ? '[]' : '')); fresh.add(c); }
            if (c.id) { var l = copy.querySelector('label[for="' + CSS.escape(c.id) + '"]'); c.id = name; if (l) l.htmlFor = name; }
        });
        unit.node.after('\n\n', copy);
        open = copy;
        write();
    }

    var row = 0;
    function line(label, control, help) {
        var id = 'cfl-set-' + (++row);
        control.id = id;
        if (help) control.setAttribute('aria-describedby', id + '-help');
        return el('div', { 'class': 'cfl-set' }, [el('label', { 'for': id, text: label }), control, help ? el('p', { 'class': 'description', id: id + '-help', text: help }) : null]);
    }
    function input(value, act, props) {
        var node = el('input', Object.assign({ type: 'text' }, props || {}, { on: { input: function () { act(node.value); write(false); } } }));
        node.value = value;
        return node;
    }
    function tick(label, on, act) {
        var box = el('input', { type: 'checkbox', checked: on, on: { change: function () { act(box.checked); write(); } } });
        return el('label', { 'class': 'cfl-tick' }, [box, ' ' + label]);
    }

    function settings(unit, id, title, star) {
        var c = unit.control, parts = [], node = labelNode(unit), editable = unit.kind === 'send' && c.localName === 'input' || !node || !!words(node) || !node.textContent.trim();
        var nameField = null;

        if (editable) {
            parts.push(line(unit.kind === 'words' ? 'Text' : unit.kind === 'send' ? 'Text on the button' : 'Question', input(labelText(unit), function (value) {
                setLabel(unit, value);
                title.textContent = value || '(no label)';
                if (c && fresh.has(c) && unit.kind !== 'send') { rename(unit, freeName(slug(value), unit.members)); if (nameField) nameField.value = baseName(c); }
                if (unit.kind === 'send') $('button_label').value = value;
            })));
        } else {
            parts.push(el('p', { 'class': 'description', text: 'This text holds a link or other markup. Change it in the HTML tab.' }));
        }

        if (c && unit.kind !== 'send') {
            if (unit.kind !== 'checks') parts.push(tick('Must be filled in', c.required, function (on) { var text = labelText(unit); (unit.kind === 'radio' ? unit.members : [c]).forEach(function (m) { m.toggleAttribute('required', on); }); if (editable) setLabel(unit, text); star.textContent = on ? '*' : ''; }));

            if (/^(select|radio|checks)$/.test(unit.kind)) {
                var area = el('textarea', { rows: '4', on: { change: function () {
                    var texts = area.value.split(/\r?\n/).map(function (t) { return t.trim(); }).filter(function (t, i, all) { return t && all.indexOf(t) === i; });
                    if (texts.length) { setOptions(unit, texts); write(); }
                } } });
                area.value = optionTexts(unit).join('\n');
                parts.push(line('Answers to choose from, one per line', area));
            }
            if (/^(text|email|tel|url|number|textarea)$/.test(unit.kind)) {
                parts.push(line('Example shown in the empty field', input(c.getAttribute('placeholder') || '', function (value) { value ? c.setAttribute('placeholder', value) : c.removeAttribute('placeholder'); }), 'Optional. It disappears while typing, so do not put the question here.'));
            }
            if (/^(text|textarea)$/.test(unit.kind)) {
                var length = function (attr) { return input(c.getAttribute(attr) || '', function (value) { parseInt(value, 10) > 0 ? c.setAttribute(attr, String(parseInt(value, 10))) : c.removeAttribute(attr); }, { type: 'number', min: '1', max: '10000' }); };
                parts.push(el('div', { 'class': 'cfl-pair' }, [line('At least (characters)', length('minlength')), line('At most (characters)', length('maxlength'))]));
                parts.push(el('p', { 'class': 'description', text: 'Empty: no limit. A minimum of 10 to 20 stops empty words like «hi», but also «Call me please».' }));
            }
            if (c.localName === 'input' && !/^(radio|checks|agree|file)$/.test(unit.kind)) {
                var kinds = el('select', { on: { change: function () { c.setAttribute('type', kinds.value); var a = autocompleteFor(kinds.value, labelText(unit)); a ? c.setAttribute('autocomplete', a) : c.removeAttribute('autocomplete'); write(); } } }, ['text', 'email', 'tel', 'number', 'date', 'time', 'url'].map(function (k) { return el('option', { value: k, selected: k === unit.kind, text: KINDS[k].name }); }));
                parts.push(line('Kind of answer', kinds));
            }
            parts.push(tick('Half width, beside the next one', unit.node.classList.contains('cfl-half'), function (on) { unit.node.classList.toggle('cfl-half', on); if (!unit.node.classList.length) unit.node.removeAttribute('class'); }));
            nameField = input(baseName(c), function (value) { var clean = slug(value); unit.members.forEach(function (m) { fresh.delete(m); }); rename(unit, freeName(clean, unit.members)); });
            parts.push(el('details', {}, [el('summary', { text: 'Name in emails and exports' }), line('Name', nameField, 'Small letters, numbers and _. If you change it later, old entries keep the old name.')]));
        }
        return el('div', { 'class': 'cfl-card-body', id: id }, parts);
    }

    /* ---------------------------------------------------------------
     *  Start: write the questions, or take a ready list
     * --------------------------------------------------------------- */
    var language = cfg.language;
    if (!RECIPES[language]) language = 'en';

    function start(empty) {
        var holder = $('cfl-start');
        if (!empty) { holder.replaceChildren(); return; }
        var area = el('textarea', { id: 'cfl-lines', rows: '7', 'aria-describedby': 'cfl-lines-help' });
        var chips = el('div', { 'class': 'cfl-chips' });
        var fill = function () {
            chips.replaceChildren.apply(chips, Object.keys(RECIPES[language].forms).map(function (name) {
                return el('button', { type: 'button', 'class': 'button', text: name, on: { click: function () { area.value = RECIPES[language].forms[name]; area.focus(); } } });
            }));
        };
        var lang = el('select', { 'aria-label': 'Language of the ready lists', on: { change: function () { language = lang.value; fill(); } } }, Object.keys(RECIPES).map(function (key) { return el('option', { value: key, selected: key === language, text: RECIPES[key].label }); }));
        fill();
        holder.replaceChildren(el('div', { 'class': 'cfl-start' }, [
            el('h3', { text: 'What do you want to ask?' }),
            el('p', { text: 'Start from a list, or write your own questions, one per line.' }),
            el('div', { 'class': 'cfl-chips-row' }, [lang, chips]),
            el('label', { 'for': 'cfl-lines', text: 'Questions' }), area,
            el('p', { 'class': 'description', id: 'cfl-lines-help', text: 'A star * means it must be filled in. Answers to choose from come after a colon: «Service: Windows, Doors, Other».' }),
            el('button', { type: 'button', 'class': 'button button-primary', text: 'Make the form', on: { click: function () { if (!area.value.trim()) { area.focus(); return; } language = languageOf(area.value); fromLines(area.value, RECIPES[language].send); write(); focusCard(0, '.cfl-card-open'); } } })
        ]));
    }

    function adder(show) {
        var holder = $('cfl-add');
        if (!show) { holder.replaceChildren(); return; }
        holder.replaceChildren(el('div', { 'class': 'cfl-add' }, [
            el('strong', { text: 'Add' }),
            el('div', { 'class': 'cfl-chips' }, ADDABLE.map(function (kind) {
                return el('button', { type: 'button', 'class': 'button', on: { click: function () {
                    var node = make(kind, kind === 'words' ? 'Write something here' : kind === 'agree' ? 'I agree to the privacy policy' : KINDS[kind].name, kind === 'agree', []);
                    insert(node); open = node; write();
                    var field = document.querySelector('.cfl-card.is-open .cfl-card-body input');
                    if (field) { field.focus(); field.select(); }
                } } }, [el('span', { 'class': 'dashicons dashicons-' + KINDS[kind].icon, 'aria-hidden': 'true' }), ' ' + KINDS[kind].name]);
            }).concat(units().some(function (u) { return u.kind === 'send'; }) ? [] : [el('button', { type: 'button', 'class': 'button button-primary', text: 'Send button', on: { click: function () { form.body.append('\n', make('send', $('button_label').value || RECIPES[language].send, false, []), '\n'); write(); } } })])),
            el('div', { 'class': 'cfl-undo' }, [
                el('button', { type: 'button', 'class': 'button', text: '↶ Undo', disabled: !past.length, on: { click: function () { step(past, future); } } }),
                el('button', { type: 'button', 'class': 'button', text: '↷ Redo', disabled: !future.length, on: { click: function () { step(future, past); } } })
            ])
        ]));
    }

    /* ---------------------------------------------------------------
     *  Checks: what would lose a message
     * --------------------------------------------------------------- */
    function checks() {
        var list = units(), out = [], names = {}, value = function (id) { var f = $(id); return f ? f.value.trim() : ''; };
        var add = function (text, tab) { out.push([text, tab]); };
        if (list.length) {
            if (!list.some(function (u) { return u.kind === 'send'; })) add('The form has no Send button of its own: visitors get one below the last field.', 'fields');
            if (!list.some(function (u) { return u.kind === 'email' || u.kind === 'tel'; })) add('No email or phone field: you could not answer anybody.', 'fields');
            list.forEach(function (u) {
                if (!u.control || u.kind === 'send') return;
                var name = baseName(u.control);
                if (!name) add('«' + (labelText(u) || KINDS[u.kind].name) + '» has no name: its answer is not sent.', 'fields');
                else if (names[name]) add('Two fields are called «' + name + '»: only one answer arrives.', 'fields');
                names[name] = true;
                if (!labelText(u)) add('The field «' + (name || KINDS[u.kind].name) + '» has no question next to it.', 'fields');
                if (u.kind === 'file' && !cfg.uploads) add('This form asks for a file, but no file type is allowed in Settings.', 'fields');
            });
        }
        if (!$('is_active').checked) add('The form is switched off: visitors do not see it.', 'email');
        var from = value('email_from').split('@')[1];
        if (from && cfg.siteHost && !(from.toLowerCase() === cfg.siteHost || from.toLowerCase().endsWith('.' + cfg.siteHost) || cfg.siteHost.endsWith('.' + from.toLowerCase()))) add('The sender address is not from this site (' + cfg.siteHost + '): many mail services refuse such emails.', 'email');

        var holder = $('cfl-checks');
        holder.hidden = !out.length;
        holder.replaceChildren.apply(holder, out.map(function (c) { return el('li', {}, [el('button', { type: 'button', text: c[0], on: { click: function () { tab(c[1], true); } } })]); }));
    }

    /* ---------------------------------------------------------------
     *  Preview
     * --------------------------------------------------------------- */
    var frame = $('cfl-preview'), timer = 0;
    function preview() {
        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
            var doc = null;
            try { doc = frame.contentDocument; } catch (e) { /* another address: explained below */ }
            var target = doc && doc.querySelector('.cfl-form');
            if (!target) {
                if (frame.dataset.loaded) { frame.classList.remove('is-loading'); $('cfl-preview-note').textContent = 'The preview cannot be shown here. Save the form and look at the page it is on.'; }
                return;
            }
            target.innerHTML = source.value; // the frame runs no scripts (sandbox)
            window.cflLook.apply(doc, root.querySelector('[name="display"][value="popup"]').checked);
            [['.cfl-title', 'html_title'], ['.cfl-sub', 'html_subtitle'], ['.cfl-upper-title', 'upper_title']].forEach(function (pair) {
                var node = doc.querySelector(pair[0]), text = $(pair[1]).value.trim();
                if (!node) return;
                (node.querySelector('span') || node).textContent = text;
                node.hidden = !text;
                node.style.display = text ? '' : 'none'; // a theme's display beats [hidden]
            });
            frame.classList.remove('is-loading');
            frame.style.height = Math.min(1400, Math.max(320, doc.documentElement.scrollHeight)) + 'px';
        }, 120);
    }
    frame.addEventListener('load', function () { frame.dataset.loaded = '1'; preview(); });
    Array.prototype.forEach.call(root.querySelectorAll('[data-width]'), function (button) {
        button.addEventListener('click', function () {
            Array.prototype.forEach.call(root.querySelectorAll('[data-width]'), function (b) { b.setAttribute('aria-pressed', String(b === button)); });
            frame.style.width = button.dataset.width ? button.dataset.width + 'px' : '100%';
            preview();
        });
    });

    /* ---------------------------------------------------------------
     *  Tabs, test email, icon, copy
     * --------------------------------------------------------------- */
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-tab]'));
    function tab(key, focus) {
        tabs.forEach(function (t) {
            var on = t.dataset.tab === key;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
            if (on && focus) t.focus();
        });
        // «Fields» and «Look» share one panel, with the preview next to them.
        Array.prototype.forEach.call(root.querySelectorAll('[data-panel]'), function (p) { p.hidden = p.dataset.panel !== (key === 'look' ? 'fields' : key); });
        Array.prototype.forEach.call(root.querySelectorAll('[data-part]'), function (p) { p.hidden = p.dataset.part !== key; });
        try { window.sessionStorage.setItem('cfl-tab-' + cfg.formId, key); } catch (e) { /* storage is off */ }
        if (key === 'fields' || key === 'look') preview();
    }
    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () { tab(t.dataset.tab); });
        t.addEventListener('keydown', function (e) {
            var to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
            if (to === undefined) return;
            e.preventDefault();
            tab(tabs[(to + tabs.length) % tabs.length].dataset.tab, true);
        });
    });
    // A wrong address in a closed tab would stop the browser from saving without a word.
    root.addEventListener('invalid', function (e) { var panel = e.target.closest('[data-panel]'); if (panel && panel.hidden) tab(panel.dataset.panel); }, true);

    function popup() {
        var on = root.querySelector('[name="display"][value="popup"]').checked;
        root.querySelector('.cfl-popup-only').hidden = !on;
    }

    // The emails, as they would be with what is on the screen now.
    Array.prototype.forEach.call(root.querySelectorAll('.cfl-mail-show'), function (button) {
        var kind = button.dataset.kind, box = button.nextElementSibling, frame = box.querySelector('iframe'), part = button.closest('.cfl-panel'), wait = 0, asked = 0;
        var value = function (name) { var f = part.querySelector('[name="' + kind + '_' + name + '"]:checked') || part.querySelector('[name="' + kind + '_' + name + '"]:not([type=radio])'); return f ? f.value : ''; };
        var show = function () {
            var data = new FormData(), mine = ++asked;
            data.set('action', 'cfl_mail_preview');
            data.set('_ajax_nonce', cfg.mailNonce);
            data.set('form_id', cfg.formId);
            data.set('kind', kind);
            ['look', 'html', 'subject', 'text'].forEach(function (name) { data.set(name, value(name)); });
            fetch(window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (mine !== asked) return;
                    if (!r.success) throw 0;
                    box.querySelector('.cfl-mail-subject').textContent = r.data.subject;
                    frame.srcdoc = r.data.html;
                })
                .catch(function () { if (mine === asked) box.querySelector('.cfl-mail-subject').textContent = '⚠️ No answer from the server. Reload the page and try again.'; });
        };
        button.addEventListener('click', function () {
            box.hidden = !box.hidden;
            button.setAttribute('aria-expanded', String(!box.hidden));
            if (!box.hidden) show();
        });
        part.addEventListener('input', function (e) {
            if (box.hidden || (e.target.name || '').indexOf(kind + '_') !== 0) return;
            window.clearTimeout(wait);
            wait = window.setTimeout(show, 400);
        });
    });

    if ($('cfl-test-send')) $('cfl-test-send').addEventListener('click', function (e) {
        var button = e.currentTarget, out = $('cfl-test-result'), data = new FormData();
        data.set('action', 'cfl_send_test');
        data.set('_ajax_nonce', cfg.testNonce);
        data.set('form_id', cfg.formId);
        data.set('to', $('cfl-test-to').value);
        button.disabled = true;
        out.textContent = 'Sending…';
        fetch(window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (r) { out.textContent = (r.success ? '✅ ' : '⚠️ ') + ((r.data && r.data.text) || 'No answer from the server.'); })
            .catch(function () { out.textContent = '⚠️ No answer from the server. Reload the page and try again.'; })
            .finally(function () { button.disabled = false; });
    });

    $('cfl-pick-icon').addEventListener('click', function () {
        if (!window.wp || !window.wp.media) return;
        var media = window.wp.media({ library: { type: 'image' }, multiple: false });
        media.on('select', function () { $('upper_title_icon').value = media.state().get('selection').first().toJSON().url; });
        media.open();
    });

    function after() { checks(); preview(); }

    source.addEventListener('input', function () { open = null; read(); draw(); after(); });
    root.addEventListener('input', function (e) { if (e.target !== source && !e.target.closest('#cfl-units')) { popup(); after(); } });
    root.addEventListener('change', function (e) { if (e.target.name === 'display' || e.target.name === 'is_active') { popup(); checks(); } });

    window.cflLook.onchange(preview);
    root.classList.add('is-ready');
    root.querySelector('.cfl-tabs').hidden = false;
    root.querySelector('.cfl-build').hidden = false;
    read(); draw(); popup(); checks();
    var last = null;
    try { last = window.sessionStorage.getItem('cfl-tab-' + cfg.formId); } catch (e) { /* storage is off */ }
    tab(tabs.some(function (t) { return t.dataset.tab === last; }) ? last : 'fields');
    frame.src = cfg.previewUrl;
})();
