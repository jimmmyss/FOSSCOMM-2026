/* FOSSCOMM 2026 — the pixel type-in: the site's one "changing words" effect.
 *
 *     window.fcPixelSwap(el, text [, opts])   — plain text
 *     window.fcPixelHTML(el, html [, opts])   — text with markup (a link, a *marked* run)
 *     opts: { duration, delay, onComplete }
 *
 * Every place the words of something change in place — a button's hover
 * label, a FAQ question opening into its answer and back, the manifesto's
 * numbers — types the new words in from left to right in pixels: the letters
 * arriving at the front are drawn as solid square blocks in the text's own
 * colour, coarse at the very front, finer behind it, and then the clear
 * letter, so each one builds up and comes clear as the front passes it. The
 * blocks are one grid for every letter, sized from the text (a big button and
 * a small footer link look alike).
 *
 * The old glitch (random Greek capitals and block glyphs) is gone; its names,
 * fcScramble and fcScrambleHTML, are kept and draw this, so nothing can call
 * the old look up again.
 *
 * Pacing: about 24ms a letter, never under 160ms nor over 900ms, so a short
 * label snaps and a long answer does not drag. When a long text has to move
 * faster than a letter a frame, the front widens with it: each letter spends
 * the same ~70ms in blocks whatever the length, so the build stays visible.
 *
 * The new words are laid out IN FULL from the first frame — what has not
 * arrived yet is there, unseen (visibility: hidden) — so the box is the
 * finished one at once, a wrapping answer wraps where it will end up, and no
 * letter moves when it comes clear. A link's or a marked run's own extras
 * (the FAQ's ">" after a link) wait for its last letter.
 *
 * The blocks are an SVG filter on each arriving letter: the letter thickened a
 * little (so a thin stroke is not missed), sampled once per block, each sample
 * grown into its square, and the edge made solid — a pixel letter, not a blur
 * of one. Chrome and Firefox both draw it on HTML.
 *
 * Reduced motion: just the words. Calling it again on the same element ends
 * the run in flight first, so a quick hover in and out stays clean.
 */
(function () {
    'use strict';

    var reducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var PX_BLOCK_EM = 0.1, PX_EDGE = [1.6, 1.25, 1];   // the front: blocks from coarse to fine (x the base block)
    var PX_PER = 24, PX_MIN = 160, PX_MAX = 900;         // ms a letter, and the bounds of a whole run
    var PX_FRONT_MS = 70;                                // how long a letter is in blocks

    var pxMade = {}, pxSvg = null;
    function pxFilter(size) {
        size = Math.max(2, Math.min(32, Math.round(size)));
        var id = 'fc-pxl-' + size;
        if (pxMade[size]) return 'url(#' + id + ')';
        if (!pxSvg) {
            pxSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            pxSvg.setAttribute('width', '0'); pxSvg.setAttribute('height', '0');
            pxSvg.setAttribute('aria-hidden', 'true');
            pxSvg.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
            document.body.appendChild(pxSvg);
        }
        var h = size / 2, c = Math.floor(size / 2);
        var f = document.createElementNS('http://www.w3.org/2000/svg', 'filter');
        f.setAttribute('id', id);
        /* The region in the letters' own space, not a fraction of their box:
           on an inline letter (no box of its own, so the text keeps its line
           breaks and its kerning) Chrome measures that space from the corner
           of the block holding the text, Firefox from the letter — this covers
           both, for any block up to ~2800 x 1800px. */
        f.setAttribute('filterUnits', 'userSpaceOnUse');
        f.setAttribute('x', '-256'); f.setAttribute('y', '-256'); f.setAttribute('width', '3072'); f.setAttribute('height', '2048');
        f.setAttribute('color-interpolation-filters', 'sRGB');
        f.innerHTML = '<feMorphology in="SourceGraphic" operator="dilate" radius="' + (h / 3) + '" result="fat"/>'
            + '<feFlood x="' + c + '" y="' + c + '" width="1" height="1" flood-color="#000"/>'
            + '<feComposite width="' + size + '" height="' + size + '"/>'
            + '<feTile result="grid"/>'
            + '<feComposite in="fat" in2="grid" operator="in"/>'
            + '<feMorphology operator="dilate" radius="' + h + '"/>'
            + '<feComponentTransfer><feFuncA type="discrete" tableValues="0 1"/></feComponentTransfer>';
        pxSvg.appendChild(f);
        pxMade[size] = true;
        return 'url(#' + id + ')';
    }

    /* A link's or a marked run's ::before waits until the front reaches it,
       its ::after until its last letter is clear. */
    var pxCss = false;
    function pxStyle() {
        if (pxCss) return;
        pxCss = true;
        var s = document.createElement('style');
        s.textContent = '.fc-px-ahead::before,.fc-px-ahead::after,.fc-px-open::after{visibility:hidden!important}';
        (document.head || document.documentElement).appendChild(s);
    }

    var flight = new WeakMap();

    function stop(el) {
        var rec = flight.get(el);
        if (rec) rec.end(true);
    }

    /* el already holds its final content: run the type-in over it. */
    function run(el, opts) {
        var parts = [], boxes = [], total = 0;
        (function walk(node) {
            for (var n = node.firstChild; n; n = n.nextSibling) {
                if (n.nodeType === 3) {
                    if (n.nodeValue !== '') {
                        parts.push({ node: n, text: n.nodeValue, at: total, key: null, w: null });
                        total += n.nodeValue.length;
                    }
                } else if (n.nodeType === 1) {
                    var box = { e: n, a: total, b: 0, cls: '' };
                    walk(n);
                    box.b = total;
                    if (box.b > box.a) boxes.push(box);
                }
            }
        }(el));

        function done() {
            if (typeof opts.onComplete === 'function') opts.onComplete();
        }
        if (reducedMotion || !total) { done(); return; }

        pxStyle();
        var cs = window.getComputedStyle ? getComputedStyle(el) : null;
        var em = (cs && parseFloat(cs.fontSize)) || 16;
        var B = Math.max(2, em * PX_BLOCK_EM);
        var filters = PX_EDGE.map(function (k) { return pxFilter(B * k); });
        var ms = opts.duration || window.fcPxMs || Math.min(Math.max(total * PX_PER, PX_MIN), PX_MAX);
        var F = Math.max(3, Math.round(total / ms * PX_FRONT_MS));   // letters in blocks at once

        // each text node into a holder of its own, rewritten as the front passes
        parts.forEach(function (p) {
            p.w = document.createElement('span');
            p.node.parentNode.replaceChild(p.w, p.node);
        });

        /* The letters in blocks and the words still to come take no pointer:
           the node under a resting pointer then stays the same while they are
           rewritten, so the browser does not send the link a fresh "enter". */
        function hidden(text) {
            var s = document.createElement('span');
            s.style.visibility = 'hidden';
            s.style.pointerEvents = 'none';
            s.textContent = text;
            return s;
        }
        function zone(d) { return Math.min(2, Math.floor(d * 3 / F)); }   // 0 next to the clear letters … 2 the very front

        function draw(shown) {
            var edge = shown + F;
            for (var i = 0; i < parts.length; i++) {
                var p = parts[i], a = p.at, len = p.text.length, b = a + len;
                var key = b <= shown ? 'c' : a >= edge ? 'h' : shown;
                if (key === p.key) continue;
                p.key = key;
                var w = p.w;
                w.textContent = '';
                if (key === 'c') { w.appendChild(document.createTextNode(p.text)); continue; }
                if (key === 'h') { w.appendChild(hidden(p.text)); continue; }
                var k = Math.max(0, shown - a);
                if (k) w.appendChild(document.createTextNode(p.text.slice(0, k)));
                for (; k < len && a + k < edge; k++) {
                    var ch = p.text.charAt(k);
                    if (/\s/.test(ch)) { w.appendChild(document.createTextNode(ch)); continue; }
                    var sp = document.createElement('span');   // a letter each: in Firefox its blocks start at its own corner
                    sp.textContent = ch;
                    sp.style.pointerEvents = 'none';
                    sp.style.filter = filters[2 - zone(a + k - shown)];   // nearest the clear ones: the finest
                    w.appendChild(sp);
                }
                if (k < len) w.appendChild(hidden(p.text.slice(k)));
            }
            for (var m = 0; m < boxes.length; m++) {
                var bx = boxes[m];
                var cls = bx.a >= edge ? 'fc-px-ahead' : bx.b > shown ? 'fc-px-open' : '';
                if (cls === bx.cls) continue;
                if (bx.cls) bx.e.classList.remove(bx.cls);
                if (cls) bx.e.classList.add(cls);
                bx.cls = cls;
            }
        }

        var rec = { raf: 0 };
        rec.end = function (cut) {
            cancelAnimationFrame(rec.raf);
            parts.forEach(function (p) {
                if (p.w.parentNode) p.w.parentNode.replaceChild(p.node, p.w);
            });
            boxes.forEach(function (bx) { if (bx.cls) bx.e.classList.remove(bx.cls); });
            if (flight.get(el) === rec) flight.delete(el);
            if (!cut) done();
        };
        flight.set(el, rec);

        var last = -1, t0 = performance.now();
        (function frame(now) {
            var t = Math.min(1, (now - t0) / ms);
            if (t >= 1) { rec.end(false); return; }
            var shown = Math.floor(t * total);
            if (shown !== last) { last = shown; draw(shown); }
            rec.raf = requestAnimationFrame(frame);
        })(t0);
    }

    function later(el, opts, go) {
        stop(el);
        opts = opts || {};
        if (!opts.delay) { go(); return; }
        var rec = { end: function () { clearTimeout(rec.timer); if (flight.get(el) === rec) flight.delete(el); } };
        rec.timer = setTimeout(function () { flight.delete(el); go(); }, opts.delay);
        flight.set(el, rec);
    }

    function fcPixelSwap(el, text, opts) {
        if (!el) return;
        opts = opts || {};
        later(el, opts, function () {
            el.textContent = (text == null) ? '' : String(text);
            run(el, opts);
        });
    }

    function fcPixelHTML(el, html, opts) {
        if (!el) return;
        opts = opts || {};
        later(el, opts, function () {
            el.innerHTML = (html == null) ? '' : String(html);
            run(el, opts);
        });
    }

    /* The first blocks a browser ever draws make the graphics card build its
       programs for them: one frame of ~120ms, measured, on the first hover or
       the first FAQ opened. So they are drawn once behind the loading screen,
       which waits for it (window.fcWarming, assets/loader/boot.js): a letter
       in each block size the page's changing words use, for a few frames, at
       1% opacity above everything (under the loading screen they might not be
       drawn at all), and then taken away. */
    function warm() {
        var sizes = {};
        document.querySelectorAll('[data-fc-hover-alt], [data-fc-faq-line], [data-fc-island="scramble"]').forEach(function (e) {
            var fs = parseFloat(getComputedStyle(e).fontSize);
            if (fs) sizes[Math.max(2, fs * PX_BLOCK_EM)] = 1;
        });
        var list = Object.keys(sizes);
        if (!list.length) return Promise.resolve();
        var box = document.createElement('div');
        box.setAttribute('aria-hidden', 'true');
        box.style.cssText = 'position:fixed;left:0;top:0;z-index:2147483647;opacity:0.01;pointer-events:none;'
            + 'font:700 32px/1 sans-serif;color:#000;white-space:nowrap';
        list.forEach(function (B) {
            PX_EDGE.forEach(function (k) {
                var s = document.createElement('span');
                s.textContent = 'A';
                s.style.filter = pxFilter(+B * k);
                box.appendChild(s);
            });
        });
        document.body.appendChild(box);
        return new Promise(function (r) {
            var n = 0;
            (function tick() {
                if (++n < 4) { requestAnimationFrame(tick); return; }
                box.remove();
                r();
            })();
        });
    }
    if (!reducedMotion) {
        var warmed;
        (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) { warmed = r; setTimeout(r, 2000); }));
        var go = function () { warm().then(warmed, warmed); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go, { once: true });
        else go();
    }

    window.fcPixelSwap = fcPixelSwap;
    window.fcPixelHTML = fcPixelHTML;
    window.fcScramble = fcPixelSwap;       // the old names: the same pixels
    window.fcScrambleHTML = fcPixelHTML;
})();
