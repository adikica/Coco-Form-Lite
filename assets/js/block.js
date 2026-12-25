/**
 * Coco Form Lite: the block «Coco Form» in the page editor. The server prints the form (includes/Block.php); here are
 * only the choices.
 */
(function (blocks, element, editor, components, Preview) {
    'use strict';

    var el = element.createElement, data = window.cflBlock;
    if (!data) return;
    var text = data.text;

    function choice(id, choose) {
        var options = [{ value: 0, label: text.choose }].concat(data.forms);
        if (id && !data.forms.some(function (f) { return f.value === id; })) options.push({ value: id, label: text.gone.replace('%s', id) });
        return el(components.SelectControl, {
            label: text.form, value: id, options: options, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
            onChange: function (value) { choose({ id: parseInt(value, 10) || 0 }); }
        });
    }

    blocks.registerBlockType(data.name, {
        edit: function (props) {
            var now = props.attributes, set = props.setAttributes;
            var link = function (address, label) { return el(components.ExternalLink, { href: address }, label); };

            return el('div', editor.useBlockProps(),
                now.id ? el(editor.InspectorControls, null, el(components.PanelBody, { title: text.form },
                    choice(now.id, set),
                    el('p', null, link(data.edit + now.id, text.change)),
                    el(components.SelectControl, {
                        label: text.display, value: now.display, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
                        options: [{ value: '', label: text.own }, { value: 'page', label: text.page }, { value: 'popup', label: text.popup }],
                        onChange: function (value) { set({ display: value }); }
                    }),
                    now.display === 'page' ? null : el(components.TextControl, {
                        label: text.button, help: text.same, value: now.button, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
                        onChange: function (value) { set({ button: value }); }
                    })
                )) : null,
                now.id
                    ? el(Preview, { block: data.name, attributes: now })
                    : el(components.Placeholder, { icon: 'feedback', label: 'Coco Form', instructions: data.forms.length ? '' : text.none },
                        data.forms.length ? choice(0, set) : link(data.new, text.add))
            );
        },
        save: function () { return null; }
    });
}(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender));
