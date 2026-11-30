(function () {
    'use strict';

    var notifyCheckbox = document.querySelector('[data-fb-notify-checkbox]');
    var notifyFlag = document.querySelector('[data-fb-notify-flag]');
    if (notifyCheckbox && notifyFlag) {
        notifyCheckbox.addEventListener('change', function () {
            notifyFlag.value = notifyCheckbox.checked ? '1' : '0';
        });
    }

    var idInput = document.querySelector('[data-fb-shortcode-id]');
    if (idInput) {
        var taken = [];
        try { taken = JSON.parse(idInput.getAttribute('data-taken') || '[]'); } catch (e) {}
        idInput.addEventListener('input', function () {
            idInput.value = idInput.value.toLowerCase().replace(/[^a-z0-9-]+/g, '-');
            idInput.setCustomValidity(taken.indexOf(idInput.value) !== -1 ? idInput.getAttribute('data-taken-message') : '');
        });
    }

    var host = document.getElementById('fb-builder');
    var dataEl = document.getElementById('fb-schema-data');
    var i18nEl = document.getElementById('fb-schema-i18n');
    var schemaInput = document.getElementById('fb-schema-input');
    var addSectionBtn = document.getElementById('fb-add-section');
    var form = document.getElementById('fb-editor-form');
    if (!host || !dataEl || !i18nEl || !schemaInput || !addSectionBtn || !form) return;

    var state = JSON.parse(dataEl.textContent);
    var L = JSON.parse(i18nEl.textContent);
    var MAX_FIELDS = 200;
    var WIDTH_LABELS = { quarter: '1/4', third: '1/3', half: '1/2', twothirds: '2/3', threequarters: '3/4', full: '1/1' };
    var WIDTH_CLASS = { quarter: 'w3', third: 'w4', half: 'w6', twothirds: 'w8', threequarters: 'w9', full: 'wide' };
    var LAYOUT = L.layout || [];
    var selected = null;
    var drag = null;

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'text') node.textContent = v;
            else if (k.indexOf('on') === 0) node.addEventListener(k.slice(2), v);
            else if (k === 'selected' || k === 'disabled' || k === 'hidden' || k === 'checked') { if (v) node[k] = true; }
            else if (k === 'value') node.value = v;
            else node.setAttribute(k, v === true ? '' : v);
        });
        (children || []).forEach(function (c) { if (c) node.appendChild(c); });
        return node;
    }

    function slug(text) {
        var s = String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        return s.replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40);
    }

    function isLayout(f) { return LAYOUT.indexOf(f.type) !== -1; }

    function allFields() {
        var out = [];
        state.sections.forEach(function (s) { s.fields.forEach(function (f) { out.push(f); }); });
        return out;
    }

    function uniqueKey(base, field) {
        var taken = {};
        allFields().forEach(function (f) { if (f !== field && f.key) taken[f.key] = true; });
        var key = base || 'field';
        var n = 2;
        while (taken[key]) { key = (base || 'field') + '_' + n; n++; }
        return key;
    }

    function widthOf(f) {
        if (isLayout(f)) return 'full';
        return L.widths.indexOf(f.width) !== -1 ? f.width : 'full';
    }

    function labelOf(f) {
        var text = f.label || (isLayout(f) ? L['type_' + f.type] : L.field_label);
        return f.required ? text + ' *' : text;
    }

    function locate(f) {
        for (var si = 0; si < state.sections.length; si++) {
            var idx = state.sections[si].fields.indexOf(f);
            if (idx > -1) return { section: state.sections[si], index: idx };
        }
        return null;
    }

    function move(arr, i, dir) {
        var j = i + dir;
        if (j < 0 || j >= arr.length) return;
        var tmp = arr[i]; arr[i] = arr[j]; arr[j] = tmp;
        render();
    }

    function iconBtn(text, title, fn, danger) {
        return el('button', { type: 'button', class: 'fb-btn fbb-btn' + (danger ? ' fb-btn--delete' : ''), title: title, 'aria-label': title, text: text, onclick: fn });
    }

    function labelled(text, input, hint) {
        return el('div', { class: 'fbb-labelled' }, [el('label', { text: text }), input, hint ? el('div', { class: 'fb-field-help', text: hint }) : null]);
    }

    function clearMarks() {
        host.querySelectorAll('.drop-before, .drop-after, .drop-end, .dragging').forEach(function (n) {
            n.classList.remove('drop-before', 'drop-after', 'drop-end', 'dragging');
        });
    }

    function isAfter(node, e) {
        var r = node.getBoundingClientRect();
        if (node.classList.contains('fbb-tile') && !node.classList.contains('wide')) return e.clientX > r.left + r.width / 2;
        return e.clientY > r.top + r.height / 2;
    }

    function dropAt(arr, idx, after) {
        var item = drag.arr.splice(drag.idx, 1)[0];
        if (drag.arr === arr && drag.idx < idx) idx--;
        arr.splice(idx + (after ? 1 : 0), 0, item);
        drag = null;
        render();
    }

    function sortable(node, grip, kind, arr, idx) {
        var handle = el('span', { class: 'fbb-handle', title: L.drag, 'aria-label': L.drag, text: '⠿' });
        handle.addEventListener('mousedown', function () { node.draggable = true; });
        handle.addEventListener('mouseup', function () { node.draggable = false; });
        node.addEventListener('dragstart', function (e) {
            if (e.target !== node) return;
            drag = { kind: kind, arr: arr, idx: idx };
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', '');
            node.classList.add('dragging');
            e.stopPropagation();
        });
        node.addEventListener('dragend', function () {
            node.draggable = false;
            drag = null;
            clearMarks();
        });
        node.addEventListener('dragover', function (e) {
            if (!drag || drag.kind !== kind || (drag.arr === arr && drag.idx === idx)) return;
            e.preventDefault();
            e.stopPropagation();
            clearMarks();
            node.classList.add(isAfter(node, e) ? 'drop-after' : 'drop-before');
        });
        node.addEventListener('drop', function (e) {
            if (!drag || drag.kind !== kind) return;
            e.preventDefault();
            e.stopPropagation();
            dropAt(arr, idx, isAfter(node, e));
        });
        grip.insertBefore(handle, grip.firstChild);
        return node;
    }

    function control(f) {
        if (f.type === 'divider') return el('hr');
        if (f.type === 'spacer') return el('div', { class: 'fbb-mock-spacer' });
        if (f.type === 'note') return el('div', { class: 'fbb-mock-note fbb-tone-' + (f.tone || 'info'), text: f.label || L.type_note });
        var mock;
        if (f.type === 'textarea') mock = el('textarea', { rows: 2, disabled: true, tabindex: -1, placeholder: f.placeholder || '' });
        else if (f.type === 'dropdown') mock = el('select', { disabled: true, tabindex: -1 }, [el('option', { text: '' })]);
        else mock = el('input', { type: 'text', disabled: true, tabindex: -1, placeholder: f.placeholder || (f.type === 'url' ? 'https://' : '') });
        return mock;
    }

    function tileNode(section, f, i) {
        var label = el('span', { class: 'fbb-label-text', text: isLayout(f) ? L['type_' + f.type] : labelOf(f) });
        f._label = label;
        var head = el('div', { class: 'fbb-bar' }, [label]);
        var body = f.type === 'checkbox'
            ? el('div', { class: 'fbb-check' }, [el('input', { type: 'checkbox', disabled: true, tabindex: -1 })])
            : control(f);
        var cls = 'fbb-tile ' + WIDTH_CLASS[widthOf(f)] + (selected === f ? ' fbb-sel' : '');
        var tile = el('div', { class: cls }, [head, body]);
        tile.addEventListener('click', function (e) {
            if (e.target.closest('.fbb-handle')) return;
            select(f);
        });
        f._tile = tile;
        return sortable(tile, head, 'field', section.fields, i);
    }

    function select(f) {
        selected = f;
        host.querySelectorAll('.fbb-sel').forEach(function (n) { n.classList.remove('fbb-sel'); });
        if (f && f._tile) f._tile.classList.add('fbb-sel');
        renderPanel();
    }

    function newField(label) {
        return { key: uniqueKey(slug(label), null), label: label, type: 'text', required: false, options: [], width: 'full', help: '', placeholder: '', tone: 'info', _auto: true };
    }

    function fieldTotal() {
        return allFields().length;
    }

    function addFields(section, labels) {
        var room = Math.max(0, MAX_FIELDS - fieldTotal());
        var added = labels.slice(0, room);
        added.forEach(function (label) {
            var f = newField(label);
            section.fields.push(f);
        });
        if (added.length < labels.length) window.alert(L.paste_limit);
        return added.length ? section.fields[section.fields.length - 1] : null;
    }

    function duplicate(f) {
        var where = locate(f);
        if (!where || fieldTotal() >= MAX_FIELDS) return;
        var copy = JSON.parse(JSON.stringify(f, function (k, v) { return k.charAt(0) === '_' ? undefined : v; }));
        copy.label = (f.label || '') + ' ' + L.copy_suffix;
        if (!isLayout(copy)) {
            copy.key = uniqueKey(slug(copy.label), null);
            copy._auto = true;
        }
        where.section.fields.splice(where.index + 1, 0, copy);
        selected = copy;
        render();
    }

    function panelBody(f) {
        var where = locate(f);
        var layout = isLayout(f);
        var keyInput = layout ? null : el('input', { type: 'text', class: 'fbb-key', value: f.key || '', maxlength: 60, pattern: '[a-z0-9_]*', title: L.key_warning, oninput: function () {
            f.key = this.value.toLowerCase().replace(/[^a-z0-9_]+/g, '_');
            f._auto = false;
        } });
        var onLabel = function () {
            f.label = this.value;
            if (f._label) f._label.textContent = f.type === 'note' ? L.type_note : labelOf(f);
            if (f.type === 'note' && f._tile) {
                var mock = f._tile.querySelector('.fbb-mock-note');
                if (mock) mock.textContent = f.label || L.type_note;
            }
            if (f._auto && keyInput) {
                f.key = uniqueKey(slug(f.label), f);
                keyInput.value = f.key;
            }
        };
        var labelInput = f.type === 'note'
            ? el('textarea', { rows: 3, maxlength: 600, text: f.label || '', 'aria-label': L.note_text, oninput: onLabel })
            : el('input', { type: 'text', value: f.label || '', maxlength: 200, placeholder: L.field_label, 'aria-label': L.field_label, oninput: onLabel });

        var typeOptions = L.types.concat(LAYOUT).map(function (t) {
            return el('option', { value: t, text: L['type_' + t], selected: t === f.type });
        });
        var typeSelect = el('select', { onchange: function () {
            f.type = this.value;
            if (isLayout(f)) {
                f.required = false;
                f.width = 'full';
            } else if (!f.key) {
                f.key = uniqueKey(slug(f.label), f);
                f._auto = true;
            }
            render();
        } }, typeOptions);

        var extra = [];

        if (['text', 'textarea', 'email', 'tel', 'number', 'url'].indexOf(f.type) !== -1) {
            extra.push(labelled(L.field_placeholder, el('input', { type: 'text', value: f.placeholder || '', maxlength: 200, oninput: function () {
                f.placeholder = this.value;
                if (f._tile) {
                    var m = f._tile.querySelector('input, textarea');
                    if (m) m.placeholder = f.placeholder || (f.type === 'url' ? 'https://' : '');
                }
            } })));
        }
        if (f.type === 'dropdown') {
            extra.push(labelled(L.field_options, el('textarea', { rows: 4, placeholder: L.add_option_hint, text: (f.options || []).join('\n'), oninput: function () {
                f.options = this.value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean);
            } })));
        }
        if (f.type === 'checkbox') {
            extra.push(labelled(L.field_link_label, el('input', { type: 'text', value: f.link_label || '', maxlength: 150, placeholder: L.field_link_label_hint, oninput: function () { f.link_label = this.value; } })));
            extra.push(labelled(L.field_link_url, el('input', { type: 'url', value: f.link_url || '', maxlength: 300, placeholder: 'https://', oninput: function () { f.link_url = this.value; } })));
        }
        if (!layout) {
            extra.push(labelled(L.field_help, el('input', { type: 'text', value: f.help || '', maxlength: 300, oninput: function () { f.help = this.value; } })));
            extra.push(labelled(L.field_required, el('select', { onchange: function () {
                f.required = this.value === '1';
                if (f._label) f._label.textContent = labelOf(f);
            } }, [el('option', { value: '0', text: L.optional, selected: !f.required }), el('option', { value: '1', text: L.required, selected: !!f.required })])));
        }
        if (f.type === 'note') {
            extra.push(labelled(L.note_tone, el('select', { onchange: function () {
                f.tone = this.value;
                if (f._tile) {
                    var mock = f._tile.querySelector('.fbb-mock-note');
                    if (mock) mock.className = 'fbb-mock-note fbb-tone-' + f.tone;
                }
            } }, L.tones.map(function (tone) {
                return el('option', { value: tone, text: L['tone_' + tone], selected: (f.tone || 'info') === tone });
            }))));
        }

        var effective = widthOf(f);
        var widthBar = layout ? null : labelled(L.field_width, el('span', { class: 'fbb-widths', role: 'group', 'aria-label': L.field_width }, ['quarter', 'third', 'half', 'twothirds', 'threequarters', 'full'].map(function (w) {
            return el('button', { type: 'button', class: 'fb-btn fbb-btn' + (effective === w ? ' fbb-on' : ''), title: L.field_width + ' ' + WIDTH_LABELS[w], 'aria-pressed': effective === w ? 'true' : 'false', text: WIDTH_LABELS[w], onclick: function () { f.width = w; render(); } });
        })));

        var actions = el('div', { class: 'fbb-panel-actions' }, [
            iconBtn('⧉', L.duplicate, function () { duplicate(f); }),
            iconBtn('↑', L.move_up, function () { if (where) move(where.section.fields, where.index, -1); }),
            iconBtn('↓', L.move_down, function () { if (where) move(where.section.fields, where.index, 1); }),
            iconBtn('✕', L.remove, function () {
                if (!where || !window.confirm(L.confirm_remove)) return;
                where.section.fields.splice(where.index, 1);
                selected = null;
                render();
            }, true)
        ]);

        return el('div', { class: 'fbb-panel-body' }, [
            el('div', { class: 'fbb-panel-head' }, [el('strong', { text: where ? where.section.title || L.section_untitled : '' }), actions]),
            f.type === 'divider' || f.type === 'spacer' ? null : labelled(f.type === 'note' ? L.note_text : L.field_label, labelInput),
            el('div', { class: 'fbb-row' }, [labelled(L.field_type, typeSelect), layout ? null : labelled(L.field_key, keyInput)]),
            widthBar,
            extra.length ? el('div', { class: 'fbb-extra' }, extra) : null
        ]);
    }

    function renderPanel() {
        panel.textContent = '';
        if (selected === null || locate(selected) === null) {
            selected = null;
            panel.appendChild(el('p', { class: 'fb-field-help', text: L.panel_hint }));
            return;
        }
        panel.appendChild(panelBody(selected));
    }

    function quickAdd(section, sectionIndex) {
        var input = el('input', { type: 'text', class: 'fbb-quick-input', maxlength: 200, placeholder: L.quick_add_ph, 'aria-label': L.quick_add_ph });
        var paste = el('textarea', { rows: 6, placeholder: L.paste_ph, 'aria-label': L.paste_list });
        var pasteBox = el('div', { class: 'fbb-paste', hidden: true }, [paste, el('div', { class: 'fbb-actions' }, [
            el('button', { type: 'button', class: 'fb-btn fb-btn--primary fbb-btn', text: L.paste_add, onclick: function () {
                var labels = paste.value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean);
                if (!labels.length) return;
                var last = addFields(section, labels);
                if (last) selected = last;
                render();
            } }),
            el('button', { type: 'button', class: 'fb-btn fbb-btn', text: L.paste_cancel, onclick: function () { pasteBox.hidden = true; } })
        ])]);
        input.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var label = input.value.trim();
            if (!label) return;
            var f = addFields(section, [label]);
            if (!f) return;
            selected = f;
            render();
            var again = host.querySelectorAll('.fbb-quick-input')[sectionIndex];
            if (again) again.focus();
        });
        return el('div', { class: 'fbb-quick' }, [
            el('div', { class: 'fbb-quick-row' }, [input, el('button', { type: 'button', class: 'fb-btn fbb-btn', text: L.paste_list, onclick: function () { pasteBox.hidden = !pasteBox.hidden; if (!pasteBox.hidden) paste.focus(); } })]),
            pasteBox
        ]);
    }

    function sectionNode(s, si) {
        var tiles = s.fields.map(function (f, i) { return tileNode(s, f, i); });
        var body = el('div', { class: 'fbb-sec-body' }, [el('div', { class: 'fbb-grid' }, tiles), quickAdd(s, si)]);
        body.hidden = !s._open;
        body.addEventListener('dragover', function (e) {
            if (!drag || drag.kind !== 'field' || e.target.closest('.fbb-tile')) return;
            e.preventDefault();
            clearMarks();
            body.classList.add('drop-end');
        });
        body.addEventListener('drop', function (e) {
            if (!drag || drag.kind !== 'field' || e.target.closest('.fbb-tile')) return;
            e.preventDefault();
            e.stopPropagation();
            var item = drag.arr.splice(drag.idx, 1)[0];
            s.fields.push(item);
            drag = null;
            render();
        });
        var sec = el('div', { class: 'fbb-sec' }, [
            el('div', { class: 'fbb-sec-head' }, [
                iconBtn(s._open ? '▾' : '▸', L.section_title, function () { s._open = !s._open; render(); }),
                el('input', { type: 'text', value: s.title || '', maxlength: 200, placeholder: L.section_title, 'aria-label': L.section_title, oninput: function () { s.title = this.value; } }),
                el('span', { class: 'fbb-count', text: s.fields.length + ' ' + L.fields_count }),
                el('div', { class: 'fbb-actions' }, [
                    iconBtn('↑', L.move_up, function () { move(state.sections, si, -1); }),
                    iconBtn('↓', L.move_down, function () { move(state.sections, si, 1); }),
                    iconBtn('✕', L.remove, function () {
                        if (!window.confirm(L.confirm_remove)) return;
                        state.sections.splice(si, 1);
                        if (!state.sections.length) state.sections.push({ title: '', fields: [], _open: true });
                        render();
                    }, true)
                ])
            ]),
            body
        ]);
        return sortable(sec, sec.firstChild, 'section', state.sections, si);
    }

    var list = el('div', { class: 'fbb-list' });
    var panel = el('aside', { class: 'fbb-panel', 'aria-label': L.panel_title });
    host.appendChild(list);
    host.appendChild(panel);

    function render() {
        list.textContent = '';
        state.sections.forEach(function (s, si) { list.appendChild(sectionNode(s, si)); });
        renderPanel();
    }

    host.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && selected !== null && !e.target.closest('.fbb-quick')) select(null);
    });

    addSectionBtn.addEventListener('click', function () {
        state.sections.push({ title: '', fields: [], _open: true });
        render();
        var inputs = host.querySelectorAll('.fbb-sec-head input');
        if (inputs.length) inputs[inputs.length - 1].focus();
    });

    form.addEventListener('submit', function () {
        schemaInput.value = JSON.stringify({ sections: state.sections }, function (k, v) { return k.charAt(0) === '_' ? undefined : v; });
    });

    state.sections.forEach(function (s) { s._open = true; });
    render();
})();
