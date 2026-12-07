/*
 * FOSSCOMM → Schedule → Programme: the programme drawn exactly as the site
 * draws it (template-parts/partials/schedule-style.php is printed on the page),
 * to edit in place.
 *
 *   click            a session: select it, and edit it in the drawer
 *   Ctrl/⌘/Shift     click: add it to the selection, or take it out
 *   drag             across empty space: select every session the box touches
 *   room name        click: select the whole row (Ctrl/⌘ adds it)
 *   double-click     empty space: a new session there, at that minute
 *   Esc / Delete     clear the selection / delete what is selected
 *
 * With one session selected the drawer edits all of it; with several it edits
 * what they can share — colour, language, day, room, and moving them in time.
 *
 * Nothing is saved until the page's Save button: every change is written into
 * one hidden field (fc_sessions_json) as the whole list, which the page cleans
 * with the same field schema the old list used (inc/admin/pages/schedule.php).
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-fcse]');
    if (!root) return;

    var data;
    try { data = JSON.parse(root.querySelector('[data-fcse-data]').textContent || '{}'); } catch (e) { return; }

    /* The fields a session is saved with, in the page's order. */
    var FIELDS = ['title_el', 'title_en', 'speaker', 'day', 'room', 'time', 'end', 'colour', 'lang',
                  'about_el', 'about_en', 'prereq_el', 'prereq_en', 'pretalx'];
    var days = data.days || [];
    var rooms = data.rooms || [];
    var LANGS = data.langs || {};
    var FALLBACK = data.fallback || '#EE8101';

    var nextId = 1;
    function make(src) {
        var s = { id: nextId++ };
        FIELDS.forEach(function (f) { s[f] = src && src[f] != null ? String(src[f]) : ''; });
        return s;
    }
    var sessions = (data.sessions || []).map(make);

    var el = {
        sx:       root.querySelector('[data-fcse-sx]'),
        loose:    root.querySelector('[data-fcse-loose]'),
        drawer:   root.querySelector('[data-fcse-drawer]'),
        json:     root.querySelector('[data-fcse-json]'),
        count:    root.querySelector('[data-fcse-count]'),
        filter:   root.querySelector('[data-fcse-filter]'),
        matching: root.querySelector('[data-fcse-select-matching]')
    };

    /* Per-viewer conveniences: the day and zoom you left on. */
    function remember(k, v) { try { localStorage.setItem('fcse-' + k, v); } catch (e) {} }
    function recall(k) { try { return localStorage.getItem('fcse-' + k); } catch (e) { return null; } }

    var state = {
        day: '',
        zoom: recall('zoom') || 'normal',
        filter: '',
        sel: {}            // id → true
    };
    // Which day to open: today's, on a day of the conference (in the
    // programme's time zone, as on the site) — else the one you left on.
    var today = '';
    try {
        today = new Intl.DateTimeFormat('en-CA', data.tz ? { timeZone: data.tz } : {}).format(new Date());
    } catch (e) { /* an unknown zone: no "today" */ }
    var savedDay = recall('day');
    var opening = days.filter(function (d) { return d.iso && d.iso === today; })[0];
    state.day = opening ? opening.key
        : days.some(function (d) { return d.key === savedDay; }) ? savedDay
        : (days[0] ? days[0].key : '');

    /* ── Small helpers ──────────────────────────────────────────────────── */
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function mins(t) {
        var m = /^\s*(\d{1,2})[:.](\d{2})/.exec(t || '');
        if (!m) return null;
        var h = +m[1], i = +m[2];
        return h > 23 || i > 59 ? null : h * 60 + i;
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function hhmm(n) {
        n = Math.max(0, Math.min(23 * 60 + 59, Math.round(n)));
        return pad(Math.floor(n / 60)) + ':' + pad(n % 60);
    }
    function isHex(c) { return /^#([0-9a-f]{3}){1,2}$/i.test(c || ''); }
    function colourOf(s) { return isHex(s.colour) ? s.colour : FALLBACK; }
    function titleOf(s) { return s.title_en || s.title_el || ''; }
    function hasDay(k) { return days.some(function (d) { return d.key === k; }); }
    function roomName(k) {
        for (var i = 0; i < rooms.length; i++) if (rooms[i].key === k) return rooms[i].name;
        return k;
    }
    /* On the timeline: a day that exists, a start time and a room. */
    function placed(s) { return hasDay(s.day) && mins(s.time) !== null && s.room !== ''; }
    function byId(id) {
        for (var i = 0; i < sessions.length; i++) if (sessions[i].id === id) return sessions[i];
        return null;
    }
    function selected() { return sessions.filter(function (s) { return state.sel[s.id]; }); }
    function matches(s) {
        if (!state.filter) return true;
        var hay = [s.title_el, s.title_en, s.speaker, roomName(s.room), s.lang].join(' ').toLowerCase();
        return hay.indexOf(state.filter) !== -1;
    }

    /* Where each session of a day runs, the way inc/schedule.php works it out:
       its own end when that is after its start, otherwise until the next
       session in its room — never under 20 minutes, never over two hours —
       or an hour when nothing follows. */
    function spans(list) {
        var out = {};
        list.forEach(function (s) {
            var a = mins(s.time), b = mins(s.end);
            if (b !== null && b > a) { out[s.id] = { start: a, end: b }; return; }
            var next = null;
            list.forEach(function (o) {
                var oa = mins(o.time);
                if (o === s || o.room !== s.room || oa === null || oa <= a) return;
                next = next === null ? oa : Math.min(next, oa);
            });
            var len = next !== null ? next - a : 60;
            out[s.id] = { start: a, end: a + Math.max(20, Math.min(120, len)) };
        });
        return out;
    }

    /* ── Saving ─────────────────────────────────────────────────────────── */
    function writeJson(dirty) {
        el.json.value = JSON.stringify(sessions.map(function (s) {
            var o = {};
            FIELDS.forEach(function (f) { o[f] = s[f]; });
            return o;
        }));
        // The page's "unsaved changes" note and leave-page warning listen for
        // a change on any of the form's fields.
        if (dirty) el.json.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /* ── The timeline ───────────────────────────────────────────────────── */
    var view = { from: 0, span: 60 };

    function renderTimeline() {
        var scroller = el.sx.querySelector('[data-fcse-scroll]');
        var keepLeft = scroller ? scroller.scrollLeft : 0;

        if (!days.length) {
            el.sx.innerHTML = '<div class="fcse-empty">No days yet — add the conference days in the <strong>Days</strong> tab and save.</div>';
            return;
        }

        var list = sessions.filter(function (s) { return placed(s) && s.day === state.day; });
        var sp = spans(list);
        var from = 9 * 60, to = 18 * 60;
        if (list.length) {
            var lo = Infinity, hi = -Infinity;
            list.forEach(function (s) { lo = Math.min(lo, sp[s.id].start); hi = Math.max(hi, sp[s.id].end); });
            // An hour of room after the last session, to add one there.
            from = Math.floor(lo / 60) * 60;
            to = Math.min(24 * 60, Math.ceil(hi / 60) * 60 + 60);
        }
        var span = Math.max(60, to - from);
        view = { from: from, span: span };

        // The rooms, in the Rooms tab's order — then any room a session names
        // that is not in that list (typed in before the list existed).
        var rows = rooms.map(function (r) { return { key: r.key, name: r.name }; });
        list.forEach(function (s) {
            if (!rows.some(function (r) { return r.key === s.room; })) rows.push({ key: s.room, name: s.room });
        });
        if (!rows.length) rows.push({ key: '', name: '' });

        var html = '<div class="fc-sx-days fc-bar fc-label"><span class="fc-sx-days-list">';
        days.forEach(function (d, i) {
            if (i) html += ' <span aria-hidden="true">//</span> ';
            var n = sessions.filter(function (s) { return placed(s) && s.day === d.key; }).length;
            html += '<button type="button" class="fc-sx-day' + (d.key === state.day ? ' is-on' : '') + '" data-fcse-day="' + esc(d.key) + '">' +
                '<span class="fc-sx-day-name">' + esc(d.name) + '</span>' +
                (d.date ? ' <span class="fc-sx-day-sep">/</span> <span class="fc-sx-day-date">' + esc(d.date) + '</span>' : '') +
                ' <span class="fcse-day-n">(' + n + ')</span></button>';
        });
        html += '</span></div>';

        html += '<div class="fc-sx-panel" data-zoom="' + esc(state.zoom) + '" style="--fc-sx-mins:' + span + ';">';
        html += '<div class="fc-sx-hours fc-bar fc-label" aria-hidden="true"><div class="fc-sx-hours-corner"></div>' +
                '<div class="fc-sx-hours-track"><div class="fc-sx-hours-inner" data-fcse-hours>';
        for (var m = from; m < to; m += 30) {
            html += '<span class="fc-sx-tick' + (m % 60 ? ' is-half' : '') + '" style="--at:' + (m - from) + ';">' + hhmm(m) + '</span>';
        }
        html += '</div></div></div>';

        html += '<div class="fc-sx-rail-scroll" data-fcse-scroll><div class="fc-sx-rail">';
        rows.forEach(function (row) {
            html += '<div class="fc-sx-room fc-label" data-fcse-room="' + esc(row.key) + '" title="Select everything in ' + esc(row.name) + '">' + esc(row.name) + '</div>';
            html += '<div class="fc-sx-lane" data-fcse-lane="' + esc(row.key) + '">';
            list.forEach(function (s) {
                if (s.room === row.key) html += block(s, sp[s.id], from);
            });
            html += '</div>';
        });
        // Last, as on the site, so its stylesheet's :nth-last-child rules
        // find the last room where they expect it.
        html += '<div class="fc-sx-nowline" hidden></div></div></div></div>';

        el.sx.innerHTML = html;

        scroller = el.sx.querySelector('[data-fcse-scroll]');
        var hours = el.sx.querySelector('[data-fcse-hours]');
        var sync = function () { hours.style.transform = 'translate3d(' + (-scroller.scrollLeft) + 'px,0,0)'; };
        scroller.addEventListener('scroll', sync, { passive: true });
        scroller.scrollLeft = keepLeft;
        sync();
    }

    function block(s, sp, from) {
        var len = sp.end - sp.start;
        var name = titleOf(s) || '(no name)';
        var langs = s.lang ? s.lang.split(/\s*[\/,&+]\s*/).join(' & ') : '';
        var cls = 'fc-sx-block' + (len <= 35 ? ' is-short' : '') +
                  (state.sel[s.id] ? ' is-selected' : '') +
                  (matches(s) ? '' : ' is-dim');
        return '<button type="button" class="' + cls + '" data-fcse-id="' + s.id + '"' +
            ' style="--at:' + (sp.start - from) + ';--len:' + len + ';--tone:' + colourOf(s) + ';"' +
            ' title="' + esc(hhmm(sp.start) + '–' + hhmm(sp.end) + '  ' + name) + '">' +
            '<span class="fc-sx-title">' + esc(name) + '</span>' +
            (s.speaker ? '<span class="fc-sx-b-speaker fc-label">' + esc(s.speaker) + '</span>' : '') +
            '<span class="fc-sx-b-foot fc-label">' + esc(len + '′' + (langs ? ' / ' + langs : '')) + '</span>' +
            '</button>';
    }

    /* Sessions with nowhere to be drawn: no day, no start, or no room. */
    function renderLoose() {
        var list = sessions.filter(function (s) { return !placed(s); });
        el.loose.hidden = !list.length;
        if (!list.length) { el.loose.innerHTML = ''; return; }
        el.loose.innerHTML = '<h3>Not on the timeline (' + list.length + ')</h3>' +
            '<p class="description">These have no day, start time or room yet — click one to give it some.</p>' +
            '<div class="fcse-loose-list">' + list.map(function (s) {
                var why = !hasDay(s.day) ? 'no day' : mins(s.time) === null ? 'no start time' : 'no room';
                return '<button type="button" class="fcse-chip' + (state.sel[s.id] ? ' is-selected' : '') + '" data-fcse-id="' + s.id + '" style="--tone:' + colourOf(s) + ';">' +
                    esc(titleOf(s) || '(no name)') + ' <span>' + why + '</span></button>';
            }).join('') + '</div>';
    }

    /* The selection, shown without redrawing everything. */
    function paintSelection() {
        Array.prototype.forEach.call(root.querySelectorAll('[data-fcse-id]'), function (n) {
            n.classList.toggle('is-selected', !!state.sel[+n.getAttribute('data-fcse-id')]);
        });
        var n = selected().length;
        el.count.innerHTML = n ? n + ' selected <button type="button" class="button-link" data-fcse-clear>clear</button>' : '';
        renderDrawer();
    }

    function select(ids, add) {
        if (!add) state.sel = {};
        ids.forEach(function (id) { state.sel[id] = true; });
        paintSelection();
    }
    function toggle(id) {
        if (state.sel[id]) delete state.sel[id]; else state.sel[id] = true;
        paintSelection();
    }

    /* After any change to the data: redraw, and mark the page unsaved. */
    function changed() {
        renderTimeline();
        renderLoose();
        writeJson(true);
        var n = selected().length;
        el.count.innerHTML = n ? n + ' selected <button type="button" class="button-link" data-fcse-clear>clear</button>' : '';
    }

    function renderFilter() {
        var n = state.filter ? sessions.filter(matches).length : 0;
        el.matching.hidden = !state.filter;
        el.matching.textContent = n ? 'Select all ' + n + ' found' : 'Nothing found';
        el.matching.disabled = !n;
    }

    /* ── The drawer ─────────────────────────────────────────────────────── */
    function options(list, current, extra) {
        return (extra || '') + list.map(function (o) {
            return '<option value="' + esc(o.value) + '"' + (o.value === current ? ' selected' : '') + '>' + esc(o.label) + '</option>';
        }).join('');
    }
    function dayOptions() { return days.map(function (d) { return { value: d.key, label: d.name + (d.date ? ' · ' + d.date : '') }; }); }
    function roomOptions(extra) {
        var list = rooms.map(function (r) { return { value: r.key, label: r.name }; });
        if (extra && !rooms.some(function (r) { return r.key === extra; })) list.push({ value: extra, label: extra });
        return list;
    }
    function langOptions() { return Object.keys(LANGS).map(function (k) { return { value: k, label: LANGS[k] }; }); }

    /* The colours to offer: the house ones, then every colour already in use. */
    function swatches(current) {
        var seen = {}, list = [];
        (data.palette || []).concat(sessions.map(function (s) { return s.colour; })).forEach(function (c) {
            if (!isHex(c)) return;
            var k = c.toUpperCase();
            if (seen[k]) return;
            seen[k] = true;
            list.push(k);
        });
        var cur = (current || '').toUpperCase();
        return '<div class="fcse-swatches">' + list.map(function (c) {
            return '<button type="button" class="fcse-swatch' + (c === cur ? ' is-on' : '') + '" data-fcse-colour="' + c + '" style="--c:' + c + ';" title="' + c + '"></button>';
        }).join('') + '</div>';
    }
    function colourField(current, mixed) {
        var shown = isHex(current) ? current : FALLBACK;
        return '<div class="fcse-field"><span class="fcse-label">Colour' + (mixed ? ' <em>— mixed</em>' : '') + '</span>' +
            swatches(mixed ? '' : current) +
            '<div class="fcse-colour-row"><input type="color" data-fcse-picker value="' + esc(shown.length === 4 ? '#' + shown[1] + shown[1] + shown[2] + shown[2] + shown[3] + shown[3] : shown) + '">' +
            '<input type="text" class="fcse-hex" data-fcse-hex value="' + esc(mixed ? '' : current) + '" placeholder="' + esc(FALLBACK) + '" maxlength="7">' +
            '<button type="button" class="button-link" data-fcse-colour="">House orange</button></div></div>';
    }

    function renderDrawer() {
        var list = selected();
        root.classList.toggle('has-drawer', list.length > 0);
        el.drawer.hidden = !list.length;
        if (!list.length) { el.drawer.innerHTML = ''; return; }
        el.drawer.innerHTML = list.length === 1 ? singleForm(list[0]) : bulkForm(list);
    }

    function singleForm(s) {
        var field = function (label, f, type) {
            return '<label class="fcse-field"><span class="fcse-label">' + label + '</span>' +
                (type === 'area'
                    ? '<textarea data-fcse-f="' + f + '" rows="4">' + esc(s[f]) + '</textarea>'
                    : '<input type="' + (type || 'text') + '" data-fcse-f="' + f + '" value="' + esc(s[f]) + '">') +
                '</label>';
        };
        var fromPretalx = s.pretalx !== '';
        return '<div class="fcse-head"><strong>Session</strong><button type="button" class="fcse-x" data-fcse-clear aria-label="Close">×</button></div>' +
            (fromPretalx ? '<p class="fcse-note">From pretalx: its time, room, name, speakers, language and description come back from pretalx on every load — change those there. Colour, notes and translations stay as set here.</p>' : '') +
            '<div class="fcse-two">' + field('Name — Greek', 'title_el') + field('Name — English', 'title_en') + '</div>' +
            field('Speakers', 'speaker') +
            '<div class="fcse-two">' +
                '<label class="fcse-field"><span class="fcse-label">Day</span><select data-fcse-f="day">' + options(dayOptions(), s.day, '<option value="">— no day —</option>') + '</select></label>' +
                '<label class="fcse-field"><span class="fcse-label">Room</span><select data-fcse-f="room">' + options(roomOptions(s.room), s.room, '<option value="">— no room —</option>') + '</select></label>' +
            '</div>' +
            '<div class="fcse-two">' + field('Starts', 'time', 'time') + field('Ends', 'end', 'time') + '</div>' +
            colourField(s.colour, false) +
            '<label class="fcse-field"><span class="fcse-label">Language</span><select data-fcse-f="lang">' + options(langOptions(), s.lang) + '</select></label>' +
            field('Description — Greek', 'about_el', 'area') + field('Description — English', 'about_en', 'area') +
            field('Before the session — Greek', 'prereq_el', 'area') + field('Before the session — English', 'prereq_en', 'area') +
            '<div class="fcse-actions"><button type="button" class="button" data-fcse-dup>Duplicate</button>' +
            '<button type="button" class="button fcse-danger" data-fcse-del>Delete</button></div>';
    }

    /* For several: each control shows the value they share, or "mixed". */
    function shared(list, f) {
        var v = list[0][f];
        for (var i = 1; i < list.length; i++) if (list[i][f] !== v) return null;
        return v;
    }
    function bulkForm(list) {
        var pick = function (label, f, opts, none) {
            var v = shared(list, f);
            return '<label class="fcse-field"><span class="fcse-label">' + label + '</span><select data-fcse-bulk="' + f + '">' +
                (v === null ? '<option value="" disabled selected>— mixed —</option>' : '') +
                (none ? '<option value=""' + (v === '' ? ' selected' : '') + '>' + none + '</option>' : '') +
                options(opts, v === null ? '\u0000' : v) + '</select></label>';
        };
        var colour = shared(list, 'colour');
        var names = list.slice(0, 12).map(function (s) { return '<li>' + esc(titleOf(s) || '(no name)') + '</li>'; }).join('') +
            (list.length > 12 ? '<li>… and ' + (list.length - 12) + ' more</li>' : '');
        return '<div class="fcse-head"><strong>' + list.length + ' sessions</strong><button type="button" class="fcse-x" data-fcse-clear aria-label="Close">×</button></div>' +
            '<p class="fcse-note">Whatever you change here changes on all ' + list.length + '.</p>' +
            colourField(colour === null ? '' : colour, colour === null) +
            pick('Language', 'lang', langOptions().filter(function (o) { return o.value !== ''; }), '—') +
            pick('Day', 'day', dayOptions(), '— no day —') +
            pick('Room', 'room', roomOptions(), '— no room —') +
            '<div class="fcse-field"><span class="fcse-label">Move in time</span><div class="fcse-move">' +
                [-60, -30, -15, -5, 5, 15, 30, 60].map(function (d) {
                    return '<button type="button" class="button" data-fcse-move="' + d + '">' + (d > 0 ? '+' : '−') + Math.abs(d) + '′</button>';
                }).join('') + '</div></div>' +
            '<div class="fcse-actions"><button type="button" class="button fcse-danger" data-fcse-del>Delete ' + list.length + ' sessions</button></div>' +
            '<ul class="fcse-names">' + names + '</ul>';
    }

    /* ── Changing sessions ──────────────────────────────────────────────── */
    function set(f, v) {
        selected().forEach(function (s) { s[f] = v; });
        changed();
    }
    function setColour(c) {
        set('colour', c);
        // The swatch ring, the picker and the hex box follow, without
        // rebuilding the drawer under the pointer.
        Array.prototype.forEach.call(el.drawer.querySelectorAll('.fcse-swatch'), function (b) {
            b.classList.toggle('is-on', c !== '' && b.getAttribute('data-fcse-colour') === c.toUpperCase());
        });
        var hex = el.drawer.querySelector('[data-fcse-hex]');
        if (hex && document.activeElement !== hex) hex.value = c;
        var picker = el.drawer.querySelector('[data-fcse-picker]');
        if (picker && document.activeElement !== picker && isHex(c || FALLBACK) && (c || FALLBACK).length === 7) picker.value = c || FALLBACK;
    }
    function move(delta) {
        selected().forEach(function (s) {
            var a = mins(s.time), b = mins(s.end);
            if (a !== null) s.time = hhmm(a + delta);
            if (b !== null) s.end = hhmm(b + delta);
        });
        changed();
    }
    function removeSelected() {
        var list = selected();
        if (!list.length) return;
        var what = list.length === 1 ? '“' + (titleOf(list[0]) || 'this session') + '”' : list.length + ' sessions';
        if (!window.confirm('Delete ' + what + '?\n\nIt is gone from the site when you save.')) return;
        sessions = sessions.filter(function (s) { return !state.sel[s.id]; });
        state.sel = {};
        changed();
        paintSelection();
    }
    function add(room, start) {
        var s = make({
            day: state.day,
            room: room != null ? room : (rooms[0] ? rooms[0].key : ''),
            time: hhmm(start != null ? start : view.from),
            end: hhmm((start != null ? start : view.from) + 30)
        });
        sessions.push(s);
        state.sel = {};
        state.sel[s.id] = true;
        changed();
        paintSelection();
        var first = el.drawer.querySelector('[data-fcse-f="title_el"]');
        if (first) first.focus();
    }
    function duplicate() {
        var src = selected()[0];
        if (!src) return;
        var copy = make(src);
        copy.pretalx = '';     // a copy is not the pretalx talk it was copied from
        sessions.splice(sessions.indexOf(src) + 1, 0, copy);
        state.sel = {};
        state.sel[copy.id] = true;
        changed();
        paintSelection();
    }

    /* ── Wiring ─────────────────────────────────────────────────────────── */
    root.addEventListener('click', function (e) {
        var t = e.target;
        var b;
        if ((b = t.closest('[data-fcse-day]'))) {
            state.day = b.getAttribute('data-fcse-day');
            remember('day', state.day);
            renderTimeline();
            return;
        }
        if ((b = t.closest('[data-fcse-id]'))) {
            var id = +b.getAttribute('data-fcse-id');
            if (e.ctrlKey || e.metaKey || e.shiftKey) toggle(id); else select([id], false);
            return;
        }
        if ((b = t.closest('[data-fcse-room]'))) {
            var key = b.getAttribute('data-fcse-room');
            select(sessions.filter(function (s) { return placed(s) && s.day === state.day && s.room === key; })
                .map(function (s) { return s.id; }), e.ctrlKey || e.metaKey || e.shiftKey);
            return;
        }
        if (t.closest('[data-fcse-clear]')) { select([], false); return; }
        if (t.closest('[data-fcse-add]')) { add(); return; }
        if (t.closest('[data-fcse-select-day]')) {
            select(sessions.filter(function (s) { return placed(s) && s.day === state.day; }).map(function (s) { return s.id; }), false);
            return;
        }
        if (t.closest('[data-fcse-select-matching]')) {
            select(sessions.filter(matches).map(function (s) { return s.id; }), false);
            return;
        }
        if ((b = t.closest('[data-fcse-zoom]'))) {
            state.zoom = b.getAttribute('data-fcse-zoom');
            remember('zoom', state.zoom);
            paintZoom();
            renderTimeline();
            return;
        }
        if ((b = t.closest('[data-fcse-colour]'))) { setColour(b.getAttribute('data-fcse-colour')); return; }
        if ((b = t.closest('[data-fcse-move]'))) { move(+b.getAttribute('data-fcse-move')); return; }
        if (t.closest('[data-fcse-dup]')) { duplicate(); return; }
        if (t.closest('[data-fcse-del]')) { removeSelected(); return; }
    });

    // Typing in the drawer edits the selected session as you go.
    el.drawer.addEventListener('input', function (e) {
        var t = e.target;
        if (t.hasAttribute('data-fcse-f') && t.tagName !== 'SELECT') {
            set(t.getAttribute('data-fcse-f'), t.value);
        } else if (t.hasAttribute('data-fcse-picker')) {
            setColour(t.value.toUpperCase());
        } else if (t.hasAttribute('data-fcse-hex')) {
            var v = t.value.trim();
            if (v === '' || isHex(v)) setColour(v.toUpperCase());
        }
    });
    el.drawer.addEventListener('change', function (e) {
        var t = e.target;
        if (t.tagName === 'SELECT' && t.hasAttribute('data-fcse-f')) set(t.getAttribute('data-fcse-f'), t.value);
        if (t.hasAttribute('data-fcse-bulk')) set(t.getAttribute('data-fcse-bulk'), t.value);
    });

    el.filter.addEventListener('input', function () {
        state.filter = el.filter.value.trim().toLowerCase();
        renderFilter();
        renderTimeline();
    });
    // Enter in the search box must not submit the page.
    el.filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    // Drag a box across empty space to select what it touches.
    var box = document.createElement('div');
    box.className = 'fcse-box';
    box.hidden = true;
    document.body.appendChild(box);
    var drag = null;
    el.sx.addEventListener('pointerdown', function (e) {
        if (e.button !== 0 || !e.target.closest('[data-fcse-lane]') || e.target.closest('[data-fcse-id]')) return;
        drag = { x: e.clientX, y: e.clientY, add: e.ctrlKey || e.metaKey || e.shiftKey, moved: false };
    });
    window.addEventListener('pointermove', function (e) {
        if (!drag) return;
        var w = Math.abs(e.clientX - drag.x), h = Math.abs(e.clientY - drag.y);
        if (!drag.moved && w + h < 6) return;
        drag.moved = true;
        box.hidden = false;
        box.style.left = Math.min(e.clientX, drag.x) + 'px';
        box.style.top = Math.min(e.clientY, drag.y) + 'px';
        box.style.width = w + 'px';
        box.style.height = h + 'px';
    });
    window.addEventListener('pointerup', function (e) {
        if (!drag) return;
        var d = drag;
        drag = null;
        box.hidden = true;
        if (!d.moved) { if (!d.add) select([], false); return; }
        var r = { l: Math.min(e.clientX, d.x), t: Math.min(e.clientY, d.y), r: Math.max(e.clientX, d.x), b: Math.max(e.clientY, d.y) };
        var ids = [];
        Array.prototype.forEach.call(el.sx.querySelectorAll('.fc-sx-block[data-fcse-id]'), function (n) {
            var q = n.getBoundingClientRect();
            if (q.right > r.l && q.left < r.r && q.bottom > r.t && q.top < r.b) ids.push(+n.getAttribute('data-fcse-id'));
        });
        select(ids, d.add);
    });

    // Double-click empty space: a new session there, to the nearest 5 minutes.
    el.sx.addEventListener('dblclick', function (e) {
        var lane = e.target.closest('[data-fcse-lane]');
        if (!lane || e.target.closest('[data-fcse-id]')) return;
        var r = lane.getBoundingClientRect();
        var at = view.from + (e.clientX - r.left) / r.width * view.span;
        add(lane.getAttribute('data-fcse-lane'), Math.round(at / 5) * 5);
    });

    document.addEventListener('keydown', function (e) {
        var t = e.target;
        var typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
        if (e.key === 'Escape') {
            if (typing && el.drawer.contains(t)) { t.blur(); return; }
            if (!typing && selected().length) select([], false);
        } else if ((e.key === 'Delete' || e.key === 'Backspace') && !typing && selected().length) {
            e.preventDefault();
            removeSelected();
        }
    });

    function paintZoom() {
        Array.prototype.forEach.call(root.querySelectorAll('[data-fcse-zoom]'), function (b) {
            b.classList.toggle('is-on', b.getAttribute('data-fcse-zoom') === state.zoom);
        });
    }

    paintZoom();
    renderTimeline();
    renderLoose();
    renderFilter();
    paintSelection();
    writeJson(false);
}());
