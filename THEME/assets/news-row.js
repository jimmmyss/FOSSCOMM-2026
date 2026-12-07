/* FOSSCOMM 2026 — the News row (template-parts/sections/news.php).
 *
 * A row of article cards that never moves on its own and never loops: a strip
 * the hand moves along, which stops at both ends.
 *
 *   • moving it   the row is a sideways scroller, so a finger swipes it and a
 *                 trackpad scrolls it natively. A mouse takes hold of it and
 *                 drags it, and a flick glides to a stop, as the speakers' row
 *                 does under the hand (assets/belt-drag.js). Moving it writes
 *                 nothing into the page — scrollLeft is not markup — so the
 *                 cursor spotlight's copies of the cards ride along without
 *                 being rebuilt (the rail is one of its anchors).
 *   • the dots    one per article, always shown. A dot fills as its article
 *                 comes into view, so the row reads as how much of it has been
 *                 seen: the first screenful lit at rest, all of them at the end.
 *                 Written as --fc-belt-p on the dots — the one value the
 *                 spotlight's copies take from their original rather than
 *                 treat as a change to copy.
 *   • the cursor  the communities' exactly (assets/speakers-belt.js): an open
 *                 hand over the row where there is more of it than the screen,
 *                 the pointer over an article's ink — its title, its text, an
 *                 opaque pixel of its picture — and the closed hand while it is
 *                 held. The article under the pointer is .is-hot.
 *
 * Inert without [data-fc-news].
 */
(function () {
    'use strict';

    var rows = [].slice.call(document.querySelectorAll('[data-fc-news]'));
    if (!rows.length) return;

    var SLOP = 6;          // px a press may travel and still be a click
    var DECAY = 0.0025;    // velocity remaining after one second of glide
    var MIN_FLICK = 40;    // px/s under which a release adds nothing

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var mouse = window.matchMedia && window.matchMedia('(hover: hover)').matches;

    /* ── Which article is the pointer on? (the speakers' test) ──────────────
       A picture counts only where its pixels are opaque: its alpha is read once
       into a 64×64 map. */
    var GRID = 64, OPAQUE = 40;
    function alphaMap(img) {
        /* Made ahead and off the page's thread (assets/alpha-map.js): drawn
           here on first touch, a full-size picture was decoded mid-frame.
           Not ready yet: the whole box counts for that moment. */
        if (window.fcAlphaMap) { var ready = window.fcAlphaMap(img); return ready === undefined ? null : ready; }
        if (img.__fcAlpha !== undefined) return img.__fcAlpha;
        var map = null;
        try {
            var c = document.createElement('canvas');
            c.width = c.height = GRID;
            var ctx = c.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(img, 0, 0, GRID, GRID);
            map = ctx.getImageData(0, 0, GRID, GRID).data;
        } catch (err) {
            map = null;    // a tainted canvas: the whole picture counts
        }
        img.__fcAlpha = map;
        return map;
    }
    /* Is (x, y) on an opaque pixel of a picture fitted, centred, in its box? */
    function onInk(img, x, y) {
        var r = img.getBoundingClientRect();
        if (!r.width || !r.height || !img.complete) return false;
        var map = alphaMap(img);
        if (!map) return true;
        var nw = img.naturalWidth || r.width, nh = img.naturalHeight || r.height;
        var scale = Math.min(r.width / nw, r.height / nh);
        var dw = nw * scale, dh = nh * scale;
        var u = (x - (r.left + (r.width - dw) / 2)) / dw;
        var v = (y - (r.top + (r.height - dh) / 2)) / dh;
        if (u < 0 || u > 1 || v < 0 || v > 1) return false;
        var col = Math.min(GRID - 1, Math.max(0, Math.floor(u * GRID)));
        var row = Math.min(GRID - 1, Math.max(0, Math.floor(v * GRID)));
        return map[(row * GRID + col) * 4 + 3] > OPAQUE;
    }

    rows.forEach(function (row) {
        var viewport = row.querySelector('[data-fc-news-viewport]');
        var rail = row.querySelector('[data-fc-news-rail]');
        var dots = row.querySelector('.fc-news-dots');
        if (!viewport || !rail) return;

        /* ── The dots ─────────────────────────────────────────────────────── */
        var geo = { start: 0, pitch: 1, gap: 0 };
        function measure() {
            var cards = rail.children;
            if (!cards.length) return;
            var a = cards[0].getBoundingClientRect();
            var b = cards[1] ? cards[1].getBoundingClientRect() : null;
            geo.start = a.left - viewport.getBoundingClientRect().left + viewport.scrollLeft;
            geo.pitch = b ? b.left - a.left : a.width;
            geo.gap = geo.pitch - a.width;
            row.classList.toggle('is-draggable', viewport.scrollWidth - viewport.clientWidth > 1);
            progress();
        }
        /* p = how many articles are in view, counting from the first: article i
           is whole once the view's right edge has passed its own, and partly
           filled while it comes in. A dot's fill is clamp(p − i, 0, 1). */
        function progress() {
            if (!dots) return;
            var right = viewport.scrollLeft + viewport.clientWidth - geo.start;
            var p = Math.max(0, (right + geo.gap) / geo.pitch);
            dots.style.setProperty('--fc-belt-p', p.toFixed(3));
        }
        var queued = false;
        viewport.addEventListener('scroll', function () {
            if (queued) return;
            queued = true;
            requestAnimationFrame(function () { queued = false; progress(); });
        }, { passive: true });

        measure();
        var timer = 0;
        function later() { clearTimeout(timer); timer = setTimeout(measure, 150); }
        window.addEventListener('resize', later, { passive: true });
        window.addEventListener('load', later);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(later);

        /* ── A mouse takes hold of it ─────────────────────────────────────── */
        var drag = null, velocity = 0, raf = 0, lastT = 0;
        function glide(ts) {
            raf = 0;
            var dt = lastT ? Math.min(0.05, (ts - lastT) / 1000) : 0.016;
            lastT = ts;
            var before = viewport.scrollLeft;
            viewport.scrollLeft = before + velocity * dt;
            velocity *= Math.pow(DECAY, dt);
            // on until it slows to nothing — or meets an end
            if (Math.abs(velocity) > 1 && viewport.scrollLeft !== before) raf = requestAnimationFrame(glide);
        }
        viewport.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'mouse' || e.button !== 0 || drag) return;
            if (!row.classList.contains('is-draggable')) return;
            if (raf) { cancelAnimationFrame(raf); raf = 0; }
            drag = { id: e.pointerId, x: e.clientX, left: viewport.scrollLeft, moved: 0, lastX: e.clientX, lastT: e.timeStamp, captured: false };
            velocity = 0;
            // the hand closes the moment it holds (assets/belt-drag.js says why)
            row.classList.add('is-dragging');
        });
        window.addEventListener('pointermove', function (e) {
            if (!drag || e.pointerId !== drag.id) return;
            var dx = e.clientX - drag.x;
            drag.moved = Math.max(drag.moved, Math.abs(dx));
            // past SLOP this is a drag, not a click: take the pointer — only
            // now, so a press that never travels still clicks the card's link
            if (!drag.captured && drag.moved > SLOP) {
                drag.captured = true;
                try { viewport.setPointerCapture(e.pointerId); } catch (err) {}
            }
            viewport.scrollLeft = drag.left - dx;
            var secs = (e.timeStamp - drag.lastT) / 1000;
            if (secs > 0) velocity = -(e.clientX - drag.lastX) / secs;
            drag.lastX = e.clientX;
            drag.lastT = e.timeStamp;
        });
        function release(e) {
            if (!drag || e.pointerId !== drag.id) return;
            var d = drag;
            drag = null;
            row.classList.remove('is-dragging');
            try { if (viewport.hasPointerCapture(e.pointerId)) viewport.releasePointerCapture(e.pointerId); } catch (err) {}
            // a hand that stopped before letting go throws nothing
            if (e.timeStamp - d.lastT > 80) velocity = 0;
            if (!reduced && Math.abs(velocity) > MIN_FLICK) {
                lastT = 0;
                raf = requestAnimationFrame(glide);
            }
            // a drag that ends on a card must not also open it
            if (d.moved > SLOP) {
                var swallow = function (ev) { ev.preventDefault(); ev.stopPropagation(); };
                viewport.addEventListener('click', swallow, { capture: true, once: true });
                setTimeout(function () { viewport.removeEventListener('click', swallow, true); }, 0);
            }
        }
        window.addEventListener('pointerup', release);
        window.addEventListener('pointercancel', release);
        // a picture or a link is not a thing to drag off the page; the gesture is ours
        viewport.addEventListener('dragstart', function (e) { e.preventDefault(); });

        /* ── The pointer on an article ────────────────────────────────────── */
        if (!mouse) return;
        var hot = null, pending = null, frame = 0;
        function articleAt(target, x, y) {
            if (!target || !target.closest) return null;
            var card = target.closest('.fc-news-card');
            if (!card || !rail.contains(card)) return null;
            if (target.closest('.fc-news-title, .fc-news-text')) return card;
            var box = target.closest('.fc-news-media');
            if (box) {
                // the picture itself — not the spotlight's copy beside it
                var img = box.querySelector(':scope > .fc-news-img');
                if (img && onInk(img, x, y)) return card;
            }
            return null;
        }
        function setHot(card) {
            if (card === hot) return;
            if (hot) hot.classList.remove('is-hot');
            hot = card;
            if (hot) hot.classList.add('is-hot');
            row.classList.toggle('is-holding', !!hot);
        }
        function paint() {
            frame = 0;
            var e = pending;
            pending = null;
            // while held, the hand stays the hand
            if (e && !drag) setHot(pendingArticle);
        }
        // asked as the move arrives, while layout is clean (see speakers-belt.js)
        var pendingArticle = null;
        row.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'touch') return;
            pending = e;
            pendingArticle = articleAt(e.target, e.clientX, e.clientY);
            if (!frame) frame = requestAnimationFrame(paint);
        }, { passive: true });
        row.addEventListener('pointerleave', function () {
            pending = null;
            setHot(null);
        });
    });
}());
