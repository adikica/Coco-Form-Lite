// The preview (assets/js/look.js) must show what the server prints (includes/Look.php): same classes, values, marks.
// In a browser page of the test site: paste this file, then `await looksSame('/?probe=looks-same&as=1', '<address of assets/js/look.js>')`.
// tests/README.md shows how to run it from Playwright.
async function looksSame(address, script) {
    const { html, data, cases } = await (await fetch(address)).json();
    const source = await (await fetch(script, { cache: 'no-store' })).text();
    const wrong = [];
    for (const one of cases) {
        // The controls, as Look::controls() prints their names; only what the script reads.
        const own = (v) => v !== '' && v !== 'none', font = one.look.font.startsWith('own:');
        const fields = {
            look_style: one.look.style, look_labels: one.look.labels, look_fields: one.look.fields, look_accent: one.look.accent, look_radius: one.look.radius, look_space: one.look.space, look_size: one.look.size,
            look_box: own(one.look.box) ? 'own' : one.look.box, look_box_colour: own(one.look.box) ? one.look.box : '#ffffff', look_ink: own(one.look.ink) ? 'own' : one.look.ink, look_ink_colour: own(one.look.ink) ? one.look.ink : '#1d2430',
            look_font: font ? 'own' : one.look.font, look_font_name: font ? one.look.font.slice(4) : ''
        };
        const page = document.createElement('iframe');
        document.body.append(page);
        const doc = page.contentDocument;
        doc.body.innerHTML = '<div id="cfl-look-set"><ul id="cfl-look-notes"></ul></div><div class="cfl-wrap cfl-none cfl-labels-border cfl-fields-soft cfl-nobox">' + html + '</div>';
        for (const [id, value] of Object.entries(fields)) { const input = doc.createElement('input'); input.type = 'hidden'; input.id = id; input.value = value; doc.getElementById('cfl-look-set').append(input); }
        page.contentWindow.cflLookData = { ...data, text: { button: '', ink: '', border: '' } };
        page.contentWindow.eval(source);
        const look = page.contentWindow.cflLook, box = doc.querySelector('.cfl-wrap');
        look.apply(doc, one.popup);
        const got = {
            look: look.values(),
            class: [...box.classList].filter((c) => c !== 'cfl-wrap').sort(),
            vars: Object.fromEntries(Object.keys(one.vars).map((name) => [name, box.style.getPropertyValue(name).replace(/^initial$/, '')])),
            placeholders: [...box.querySelectorAll('input, textarea')].map((f) => f.name + '=' + (f.getAttribute('placeholder') ?? '')),
            long: [...box.querySelectorAll('label')].map((l) => l.classList.contains('cfl-long') ? 1 : 0)
        };
        const plain = (v) => JSON.stringify(Array.isArray(v) ? v : Object.entries(v).sort());
        for (const part of Object.keys(got)) if (plain(got[part]) !== plain(one[part])) wrong.push({ look: one.look, popup: one.popup, part, server: one[part], preview: got[part] });
        page.remove();
    }
    return { cases: cases.length, wrong };
}
