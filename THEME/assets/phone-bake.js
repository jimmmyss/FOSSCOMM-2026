/* FOSSCOMM 2026 — on a phone, the people's photos drawn ONCE, ring and grey and all.
 *
 * Every cut-out on the landing page — the hero's team, the speakers' row — is
 * drawn through two filters: grey (and a touch of contrast) on the picture, and
 * the ring round the person on its box, an SVG blur thresholded into an outline.
 * A phone's browser draws the page in tiles, and only near the screen, and
 * throws tiles and decoded pictures away again to save memory: so it ran that
 * blur again for every photo every time a part of the page came (back) into
 * view, at three times the resolution, on the same chip that composes the
 * screen. That is what kept the rows, the programme, the sponsors and even the
 * hero's buttons blank on a phone until it caught up.
 *
 * So on a phone (no hover) each photo is drawn here once, behind the loading
 * screen: the same filters, at the screen's own resolution, into a finished
 * picture — and THAT is what the page shows, laid exactly over the original,
 * which stays in its place unseen (visibility: hidden): the pointer tests and
 * the alpha maps (assets/alpha-map.js, hero.js, speakers-belt.js) still read
 * it, so a tap still counts only on the person. The page then only ever draws
 * a plain picture there. Every copy of a speaker in the moving row shows the
 * same finished picture.
 *
 * Where it cannot be drawn (a picture from another site, a browser without
 * canvas filters), the photo keeps its live filters, as before. The desktop
 * keeps them everywhere: it lights the people under the pointer.
 */
(function () {
    'use strict';
    if (!window.matchMedia || !window.matchMedia('(hover: none)').matches) return;

    var M = 8;                 // CSS px round the picture's box: the ring's reach (~4.5px) with room
    var made = {};             // key → Promise<blob URL | null>

    function boxes() {
        return [].slice.call(document.querySelectorAll(
            '[data-fc-speakers] .fc-spk-photo, .fc-hero-team .fc-person-photo:not(.is-lit)'));
    }

    /* The ring, as the page's filter makes it (template-parts/partials/
       speaker-filters.php): the picture's alpha blurred by 3 CSS px, then
       A' = 60·A − 3.6, flooded with the ring's colour — worked out here by hand,
       at the canvas's own resolution. (A canvas can be handed the page's SVG
       filter itself, but draws its blur about two-thirds wider: measured.) */
    var RIM = null;
    function rimColour() {
        if (RIM) return RIM;
        var f = document.querySelector('#fc-spk-rim-rest feFlood');
        var c = document.createElement('canvas').getContext('2d');
        c.fillStyle = '#0033FF';
        c.fillStyle = (f && f.getAttribute('flood-color')) || '#0033FF';
        var v = c.fillStyle, m;
        if ((m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(v))) RIM = [parseInt(m[1], 16), parseInt(m[2], 16), parseInt(m[3], 16)];
        else if ((m = /rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)/.exec(v))) RIM = [+m[1], +m[2], +m[3]];
        else RIM = [0, 51, 255];
        return RIM;
    }
    var SLOPE = 60, INTERCEPT = -3.6, BLUR = 3;

    /* Where object-fit and object-position put the picture inside the img's
       content box (as spotlight-dots.js pictureBox works it out). */
    function pictureIn(img, cs, w, h) {
        var nw = img.naturalWidth, nh = img.naturalHeight;
        var s = Math.min(w / nw, h / nh);
        if (cs.objectFit === 'cover') s = Math.max(w / nw, h / nh);
        var dw = nw * s, dh = nh * s;
        var pos = (cs.objectPosition || '50% 50%').split(' ');
        function at(v, free) { return /%$/.test(v) ? free * parseFloat(v) / 100 : parseFloat(v) || 0; }
        return { x: at(pos[0] || '50%', w - dw), y: at(pos[1] || '50%', h - dh), w: dw, h: dh };
    }

    function bake(box) {
        var img = box.querySelector(':scope > img');
        if (!img || !img.naturalWidth) return Promise.resolve(false);
        var cs = getComputedStyle(img);
        var pad = { t: parseFloat(cs.paddingTop) || 0, r: parseFloat(cs.paddingRight) || 0,
                    b: parseFloat(cs.paddingBottom) || 0, l: parseFloat(cs.paddingLeft) || 0 };
        var r = img.getBoundingClientRect(), br = box.getBoundingClientRect();
        var w = r.width - pad.l - pad.r, h = r.height - pad.t - pad.b;
        if (w < 2 || h < 2) return Promise.resolve(false);
        var scale = Math.min(3, Math.max(1, window.devicePixelRatio || 1));
        var key = (img.currentSrc || img.src) + '|' + Math.round(w) + 'x' + Math.round(h) + '|' + cs.objectPosition + '|' + scale;
        if (!made[key]) made[key] = draw(img, cs, w, h, scale);
        // the box's place for the finished picture: the content box, M round it
        var left = r.left - br.left + pad.l - M, top = r.top - br.top + pad.t - M;
        return made[key].then(function (url) {
            if (!url || !box.isConnected) return false;
            var out = box.querySelector(':scope > .fc-baked');
            if (!out) {
                out = document.createElement('img');
                out.className = 'fc-baked';
                out.alt = img.alt || '';
                out.draggable = false;
                out.decoding = 'async';
                box.appendChild(out);
            }
            out.style.left = left + 'px';
            out.style.top = top + 'px';
            out.style.width = (w + 2 * M) + 'px';
            out.style.height = (h + 2 * M) + 'px';
            if (out.getAttribute('src') !== url) out.src = url;
            return (out.decode ? out.decode() : Promise.resolve()).catch(function () {}).then(function () {
                box.classList.add('is-baked');
                return true;
            });
        });
    }

    function draw(img, cs, w, h, scale) {
        var W = Math.round((w + 2 * M) * scale), H = Math.round((h + 2 * M) * scale);
        var p = pictureIn(img, cs, w, h);
        var at = [(M + p.x) * scale, (M + p.y) * scale, p.w * scale, p.h * scale];
        try {
            // 1. the picture's alpha, blurred
            var ring = document.createElement('canvas');
            ring.width = W; ring.height = H;
            var rx = ring.getContext('2d', { willReadFrequently: true });
            if (!rx || !('filter' in rx)) return Promise.resolve(null);
            rx.filter = 'blur(' + (BLUR * scale) + 'px)';
            if (rx.filter === 'none') return Promise.resolve(null);
            rx.drawImage(img, at[0], at[1], at[2], at[3]);
            // 2. thresholded into the ring, in its colour
            var data = rx.getImageData(0, 0, W, H), d = data.data, col = rimColour();
            for (var k = 0; k < d.length; k += 4) {
                var a = SLOPE * d[k + 3] / 255 + INTERCEPT;
                a = a <= 0 ? 0 : a >= 1 ? 255 : Math.round(a * 255);
                d[k] = col[0]; d[k + 1] = col[1]; d[k + 2] = col[2]; d[k + 3] = a;
            }
            rx.filter = 'none';
            rx.putImageData(data, 0, 0);
            // 3. the picture over it, through its own grey
            var out = document.createElement('canvas');
            out.width = W; out.height = H;
            var ox = out.getContext('2d');
            ox.drawImage(ring, 0, 0);
            ox.filter = cs.filter && cs.filter !== 'none' ? cs.filter : 'none';
            ox.drawImage(img, at[0], at[1], at[2], at[3]);
            return new Promise(function (resolve) {
                out.toBlob(function (blob) { resolve(blob ? URL.createObjectURL(blob) : null); }, 'image/png');
            });
        } catch (e) {
            return Promise.resolve(null);      // a picture from another site: keep its filters
        }
    }

    function bakeAll() {
        var list = boxes();
        return Promise.all(list.map(function (box) {
            var img = box.querySelector(':scope > img');
            if (!img) return false;
            var ready = img.complete ? Promise.resolve() : new Promise(function (r) {
                img.addEventListener('load', r, { once: true }); img.addEventListener('error', r, { once: true });
            });
            return ready.then(function () { return img.decode ? img.decode().catch(function () {}) : null; })
                .then(function () { return bake(box); })
                .catch(function () { return false; });
        }));
    }

    /* Behind the loading screen, which waits for it (window.fcWarming): made
       before anything is seen, never in front of somebody. */
    var done;
    (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) { done = r; setTimeout(r, 6000); }));
    function start() {
        var fonts = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
        fonts.then(function () { return new Promise(function (r) { requestAnimationFrame(function () { requestAnimationFrame(r); }); }); })
            .then(bakeAll).then(function () { done(); }, function () { done(); });
    }
    if (document.readyState === 'complete') start();
    else window.addEventListener('load', start, { once: true });

    /* A turned phone is a new size for everybody: drawn again for it. The
       browser's bars sliding change only the height, and nothing here. */
    var lastW = window.innerWidth, again = 0;
    window.addEventListener('resize', function () {
        if (window.innerWidth === lastW) return;
        lastW = window.innerWidth;
        clearTimeout(again);
        again = setTimeout(bakeAll, 300);
    }, { passive: true });
})();
