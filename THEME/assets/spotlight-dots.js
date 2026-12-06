/* FOSSCOMM 2026 — the cursor's goo, and the page's second layer under it.
 *
 * TWO LAYERS. The page is the first: the white paper with the dot field
 * (assets/wave-bg.js), the ink type, the hero's blue strips. The second is
 * the same page turned over: the blue ground with the field's dots in blue,
 * the type white, the small print lavender, the photos in colour with a white
 * ring, the strips white. The goo — a blob on the pointer, with a tail and
 * drops — shows the second layer wherever it is, with a three-ring outline in
 * #99D0DE round all of it.
 *
 * ── THE GOO (see INPUT and THE TRAIL) ──────────────────────────────────────
 * The head is ON the pointer: where the pointer will be when this frame is on
 * the screen, worked out from every report the mouse sent, so it does not
 * trail the cursor. What follows it carries the physics: a rope of shrinking
 * blobs on springs that stretches out behind a moving hand and gathers back
 * into one disc of RADIUS under a still one, drops flung off a fast hand that
 * fall, shrink and are swallowed back, a burst and a ripple on a click. All of
 * it lives ON THE PAGE: a scroll under a still pointer is the pointer moving
 * over the page — the head stays on the cursor, and the tail and the drops,
 * which are on the page, stream out behind it and gather back when it stops.
 * It moves on a fixed step of 1/480s, so the same at 60, 90, 144 or 240
 * frames a second. Every edge steps one 6px cell of the page's own lattice
 * (QUANTISED TO THE DOT).
 *
 * ── LAYERS, bottom to top ─────────────────────────────────────────────────
 *   field     the page background's dots (assets/wave-bg.js)       body, z -1
 *   rings     the goo — its core blue with the field's dots in it, the
 *             three-ring outline — on ONE GPU canvas the size of the goo,
 *             under all of the content (gooLayer)                     z -1
 *   content   the page
 *   cut       black over the goo's core (THE SECOND LAYER)             z 10
 *   second    a window the size of the goo: the blue ground and its
 *             dots, the page's TWIN (one copy of every lit section, made
 *             once, the inside's colours on the parts that turn), black
 *             round the core — blended `screen` over the cut, so it adds
 *             exactly the second layer inside the core and nothing else z 11
 *   strips    the hero's strips draw both layers themselves (assets/hero.js,
 *             from FC_SPOT_CELLS)                                      z 12
 * The sections with a paper ground of their own (Manifesto, Schedule, Venue,
 * Get Involved, FAQ) are white panels in front of the goo: the trail runs on
 * behind them, and the cut and the second layer are kept off them.
 *
 * ── LIGHT ─────────────────────────────────────────────────────────────────
 * A frame changes nothing in the page's markup: no style, no layout, no
 * paint. It draws what changed into four small GPU canvases (the rings, the
 * cut, the ground, the keep), and only when the goo leaves its window does it
 * move the window — transforms, which the compositor does alone. (A clip-path
 * or a mask written per frame, as the copies of the type had, made the browser
 * work out the page's layers again every frame: most of what the page's main
 * thread spent while the pointer moved, measured.) Nothing reads the layout
 * inside a frame (MEASURING). The loop sleeps when there is no pointer and
 * nothing left to settle. On a screen with no hover (touch) there is no goo
 * and no second layer at all.
 *
 * ── THE SCHEMES ───────────────────────────────────────────────────────────
 * data-fc-spotlight="paper" — every section the field shows through: the
 *     hero's paper panel, Speakers, Communities, News, Sponsors, the footer.
 * data-fc-spotlight="blue" — kept for a panel marked blue (a blue dot ground
 *     with a WHITE goo drawn in its own section, in 2D); nothing on the
 *     landing page is any more.
 *
 * ── QUANTISED TO THE DOT ──────────────────────────────────────────────────
 * Every edge — core and rings — steps one DOT (6px) at a time, on a lattice
 * in document space. Dots straddling the rim split pixel by pixel.
 */
(function () {
    'use strict';

    var PITCH = 40, DOT = 6, Q = DOT;
    var BLUE_GROUND = '#0033FF', BLUE_DOT = '#3860FF';
    var WHITE_GROUND = '#FAFAF7', WHITE_DOT = '#E2E2DF';
    var RADIUS = 80;                           // the core at rest, CSS px — the same everywhere (was 104)
    var RING_STEPS = 2;                        // each halo ring = 2 lattice steps
    var HALO = {
        blue:  ['rgba(255,238,135,0.50)',      // #FFEE87, round the white disc on the blue
                'rgba(255,238,135,0.25)',
                'rgba(255,238,135,0.10)'],
        paper: ['rgba(153,208,222,0.50)',      // #99D0DE, round the blue disc on the white
                'rgba(153,208,222,0.25)',
                'rgba(153,208,222,0.10)']
    };
    var HALO_R = RADIUS + 3 * RING_STEPS * Q;

    /* What turns inside the disc (marked .fc-spot-dup in the twin, see THE
     * SECOND LAYER). A target inside another target turns with the outer one. */
    var TARGETS = [
        '.fc-spk-name', '.fc-section-heading', '.fc-spk-roles', '.fc-label', '.fc-copy',
        '.fc-foot-links', '.fc-spk-online', '.fc-spk-shot', '.fc-tier-title',
        // the hero's team, as a speaker's portrait — the grey one only: the lit
        // one over it is the same picture, shown by its opacity
        '.fc-person-photo:not(.is-lit) > .fc-person-shot',
        // (not the hero's strips: assets/hero.js draws them, lit inside the goo
        // from FC_SPOT_CELLS below)
        '.fc-hero-wordmark', '.fc-hero-cta', '.fc-btn', '.fc-tier-rule',
        // the belts' progress dots: ink on the paper, the small print in the goo
        '.fc-spk-dots', '.fc-com-dots', '.fc-news-dots',
        // the sponsors' progress dots, as the speakers'
        '.fc-belt-dots',
        /* a community's, a sponsor's or an article's picture box, where it has a
           second picture for inside the highlight (see Second.copy) — one without
           stays as it is. (An article card's title and text are .fc-btn and
           .fc-copy, above.) */
        '.fc-com-logo-box.fc-logo-in', '.fc-belt-box.fc-logo-in', '.fc-news-media.fc-logo-in'
    ].join(', ');
    // never turned: modal sheets, inline drawings, and this script's own layers
    var EXCLUDE = 'dialog, template, noscript, svg, canvas, .fc-bands, .fc-spot-dup, .fc-spot-ground, .fc-spot-core';
    // things that slide their contents (the News row scrolls, which slides
    // its rail just the same)
    var RAILS = '[data-fc-spk-rail], [data-fc-belt-rail], [data-fc-news-rail]';

    // the wave — same constants as assets/wave-bg.js
    var AMP_1 = 18, KX_1 = 0.014, SPEED_1 = 0.45;
    var AMP_2 = 11, KX_2 = 0.027, SPEED_2 = -0.65;
    var AMP_3 = 5,  KX_3 = 0.060, KY_3 = 0.30 / 16, SPEED_3 = 0.85;

    var reducedQuery = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    var reduced = !!reducedQuery && reducedQuery.matches;
    // …and followed when it is changed while the page is open
    if (reducedQuery) {
        var onReduced = function (e) { reduced = e.matches; };
        if (reducedQuery.addEventListener) reducedQuery.addEventListener('change', onReduced);
        else if (reducedQuery.addListener) reducedQuery.addListener(onReduced);
    }

    /* ── INPUT ─────────────────────────────────────────────────────────────
     * The pointer in CLIENT px. Every report the mouse sent is kept, not one a
     * frame — the browser coalesces several into each event (getCoalescedEvents)
     * — with its time, so the hand's velocity is known from all of them.
     *
     * WHERE THE HEAD GOES. A frame worked out now reaches the screen about a
     * frame later, and the newest report is already a few ms old; the system's
     * cursor is drawn at once. So the head is put where the pointer will be by
     * then: the newest report carried on at the hand's velocity for its age and
     * one frame more, never further than PREDICT_MAX. Once reports stop coming —
     * the hand has stopped — that carrying on fades out over FADE_MS, so a still
     * pointer is met exactly, with no drift. (A spring on the pointer, as the
     * head had, lagged it by ~60ms — 70px at a brisk 1200px/s, measured.) */
    var ptr = { cx: 0, cy: 0, t: 0, on: false, seq: 0, el: null, elSx: 0, elSy: 0 };
    var SAMPLES = 24, sT = new Float64Array(SAMPLES), sX = new Float64Array(SAMPLES), sY = new Float64Array(SAMPLES);
    var sN = 0, sAt = 0;
    function sample(t, x, y) {
        // reports out of order (two events' coalesced lists) are dropped
        if (sN && t < sT[(sAt - 1 + SAMPLES) % SAMPLES]) return;
        sT[sAt] = t; sX[sAt] = x; sY[sAt] = y;
        sAt = (sAt + 1) % SAMPLES;
        if (sN < SAMPLES) sN++;
    }
    /* The hand's velocity, px per ms: the least-squares slope of the reports of
       the last VEL_MS before the newest. Two reports at least, a millisecond or
       more apart, or none. */
    var VEL_MS = 40, vel = { x: 0, y: 0 };
    function velocity() {
        vel.x = 0; vel.y = 0;
        if (sN < 2) return vel;
        var last = (sAt - 1 + SAMPLES) % SAMPLES, t1 = sT[last];
        var n = 0, mt = 0, mx = 0, my = 0, k, i;
        for (k = 0; k < sN; k++) {
            i = (last - k + SAMPLES) % SAMPLES;
            if (t1 - sT[i] > VEL_MS) break;
            n++; mt += sT[i]; mx += sX[i]; my += sY[i];
        }
        if (n < 2) return vel;
        mt /= n; mx /= n; my /= n;
        var stt = 0, stx = 0, sty = 0;
        for (k = 0; k < n; k++) {
            i = (last - k + SAMPLES) % SAMPLES;
            var d = sT[i] - mt;
            stt += d * d; stx += d * (sX[i] - mx); sty += d * (sY[i] - my);
        }
        if (stt < 1) return vel;
        vel.x = stx / stt; vel.y = sty / stt;
        return vel;
    }
    var PREDICT_MAX = 48, FADE_MS = 24;
    // the screen's frame, from the loop's own steps (see frame)
    var frameMs = 1000 / 60;
    function aim(now, out) {
        out.x = ptr.cx; out.y = ptr.cy;
        if (reduced || !ptr.on || !sN) return out;
        var age = Math.max(0, now - ptr.t);
        var keep = 1 - Math.max(0, age - frameMs) / FADE_MS;
        if (keep <= 0) return out;
        var v = velocity(), h = (Math.min(age, 2 * frameMs) + frameMs) * Math.min(1, keep);
        var dx = v.x * h, dy = v.y * h, d = Math.sqrt(dx * dx + dy * dy);
        if (d > PREDICT_MAX) { dx *= PREDICT_MAX / d; dy *= PREDICT_MAX / d; }
        out.x += dx; out.y += dy;
        return out;
    }
    // what is under the pointer is asked again when this is set (see measure)
    var probeDue = true;

    /* ── the page background's dot field ────────────────────────────────────
     * A replica of assets/wave-bg.js's grid, in VIEWPORT device pixels: the
     * columns and rows it lays across the window, and each dot's wave offset on
     * its clock. Worked out once per frame and shared by every panel, so a blue
     * panel, a paper disc and the background itself all put a dot in exactly the
     * same place. */
    function bgAxis(len, p) {
        var n = Math.floor(len / p);
        if (n < 1) n = 1;
        var m = Math.round((len - (n - 1) * p) / 2), out = [];
        for (var k = 0; k < n; k++) out.push(Math.round(m + p * k));
        return out;
    }
    /* Rows past the window's edges, on the same lattice. The background stops at
     * one extra row, because it is fixed and never shows more; a blue panel is
     * not fixed, and on a fast scroll it can show a strip the next frame has not
     * painted yet — this way that strip carries dots rather than bare blue. */
    var SPARE_ROWS = 8;
    var field = { now: NaN, dpr: 0, w: 0, h: 0 };
    // the window's inner size, as the background's canvas takes it — kept from
    // the last resize, so a frame never has to ask (see MEASURING)
    var inner = { w: window.innerWidth, h: window.innerHeight };
    function fieldAt(now, dpr) {
        var W = Math.round(inner.w * dpr), H = Math.round(inner.h * dpr);
        if (field.now === now && field.dpr === dpr && field.w === W && field.h === H) return field;
        var gp = PITCH * dpr, i;
        if (field.dpr !== dpr || field.w !== W || field.h !== H) {
            field.cols = bgAxis(W, gp);
            var ys = bgAxis(H, gp), rows = [];
            for (i = SPARE_ROWS; i >= 1; i--) rows.push(ys[0] - gp * i);
            rows = rows.concat(ys);
            for (i = 1; i <= SPARE_ROWS; i++) rows.push(ys[ys.length - 1] + gp * i);
            field.rows = rows;
            field.rowSin = rows.map(function (y) { return Math.sin((y / dpr) * KY_3); });
            field.rowCos = rows.map(function (y) { return Math.cos((y / dpr) * KY_3); });
            field.flat = new Float64Array(field.cols.length);
            field.cS = new Float64Array(field.cols.length);
            field.cC = new Float64Array(field.cols.length);
            field.dpr = dpr; field.w = W; field.h = H;
        }
        // the background's clock: wave-bg.js publishes its start time, and both
        // scripts are handed the same rAF timestamp in a frame. With reduced
        // motion the background holds one still instant, which it publishes
        // as FC_WAVE_NOW like any other (see waveNow); without it, the first.
        var t0 = window.FC_WAVE_T0 != null ? window.FC_WAVE_T0 : START;
        var tg = reduced && window.FC_WAVE_NOW == null ? 0 : (now - t0) / 1000;
        var p1 = tg * SPEED_1, p2 = tg * SPEED_2, p3 = tg * SPEED_3;
        for (i = 0; i < field.cols.length; i++) {
            var xCss = field.cols[i] / dpr, a = xCss * KX_3 + p3;
            field.flat[i] = AMP_1 * Math.sin(xCss * KX_1 + p1) + AMP_2 * Math.sin(xCss * KX_2 + p2);
            field.cS[i] = Math.sin(a);
            field.cC[i] = Math.cos(a);
        }
        field.now = now;
        return field;
    }
    /* Every dot of the field at its instant — top-left, units, x then y — for
     * the grounds drawn on the GPU; worked out once an instant, for all of
     * them. `stamp` moves on only when some dot moved to a new pixel. */
    var dotsAt = { now: NaN, f: null, pos: null, ys: null, n: 0, stamp: 0 };
    function fieldDots(f) {
        var D = dotsAt;
        if (D.f === f && D.now === f.now && D.dpr === f.dpr && D.w === f.w && D.h === f.h) return D;
        var nc = f.cols.length, nr = f.rows.length, n = nc * nr, dpr = f.dpr;
        var half = Math.round(DOT * dpr / 2), moved = false, k = 0;
        if (!D.pos || D.n !== n || D.dpr !== dpr || D.w !== f.w || D.h !== f.h) {
            D.pos = new Float32Array(n * 2); D.ys = new Float64Array(n).fill(NaN); D.n = n; moved = true;
        }
        for (var j = 0; j < nr; j++) {
            var sb = f.rowSin[j], cb = f.rowCos[j], yb = f.rows[j];
            for (var i = 0; i < nc; i++, k++) {
                var y = yb + Math.round((f.flat[i] + AMP_3 * (f.cS[i] * cb + f.cC[i] * sb)) * dpr) - half;
                if (y !== D.ys[k]) { D.ys[k] = y; moved = true; }
                D.pos[2 * k] = f.cols[i] - half; D.pos[2 * k + 1] = y;
            }
        }
        if (moved) D.stamp++;
        D.f = f; D.now = f.now; D.dpr = dpr; D.w = f.w; D.h = f.h;
        return D;
    }
    var START = performance.now();
    /* The instant the page background's field on screen was drawn for
     * (assets/wave-bg.js draws it at most 30 times a second):
     * every dot this script draws is drawn for that same instant, so the two
     * fields agree pixel for pixel whatever frames each is drawn on. */
    function waveNow(now) { return window.FC_WAVE_NOW != null ? window.FC_WAVE_NOW : now; }

    /* The field's dots inside the core, cut to it — each of a dot's three bars
     * cut to the core's runs on the cell rows it crosses, so a dot on the rim
     * splits pixel by pixel. That is what a canvas clip to the core did, and a
     * clip that shape was most of what the GPU spent on a frame; this is a few
     * dozen rects.
     *
     * In a canvas's device px: (vx, vy) is the canvas's top-left in WINDOW
     * device px (the field is fixed to the window), (ox, oy) in document CSS
     * px (the goo is fixed to the page). `key` lists the dots' positions, so a
     * frame where neither the goo nor a dot inside it moved can be told from
     * one where something did. Null when no core reaches the canvas. */
    function coreDots(f, g, ox, oy, dpr, vx, vy, H, Wd) {
        var cb = g.core, i, j;
        /* The core's box, cut to THIS canvas (Wd x H): a goo flung across
           several sections is drawn by each of them, and each only needs the
           dots over its own canvas — the rest would land off it. */
        var bx0 = Math.max(0, (cb[0] * Q - ox) * dpr), bx1 = Math.min(Wd, (cb[2] * Q - ox) * dpr);
        var by0 = Math.max(0, (cb[1] * Q - oy) * dpr), by1 = Math.min(H, (cb[3] * Q - oy) * dpr);
        if (by1 <= by0 || bx1 <= bx0) return null;
        var u = dpr, half = Math.round(DOT * dpr / 2), s = DOT * dpr;
        var reach = (AMP_1 + AMP_2 + AMP_3) * dpr + s;
        var path = new Path2D(), key = '';
        // the columns that can reach the box (f.cols is in ascending order)
        var i0 = 0, i1 = f.cols.length;
        while (i0 < i1 && f.cols[i0] - vx + s <= bx0) i0++;
        while (i1 > i0 && f.cols[i1 - 1] - vx - s >= bx1) i1--;
        for (j = 0; j < f.rows.length; j++) {
            var yr = f.rows[j] - vy;
            if (yr < by0 - reach || yr > by1 + reach) continue;
            var sb = f.rowSin[j], cbr = f.rowCos[j];
            for (i = i0; i < i1; i++) {
                var xr = f.cols[i] - vx;
                if (xr + s <= bx0 || xr - s >= bx1) continue;
                var dy = f.flat[i] + AMP_3 * (f.cS[i] * cbr + f.cC[i] * sb);
                var x = xr - half, y = yr + Math.round(dy * dpr) - half;     // whole device pixels
                if (x + s <= bx0 || x >= bx1 || y + s <= by0 || y >= by1) continue;
                // a dot the core does not touch adds nothing: passed over (with
                // drops all over the window, that is nearly every dot in the box)
                if (!touches(g, ox, oy, dpr, x, y, x + s, y + s)) continue;
                key += x + ',' + y + ';';
                cut(path, g, ox, oy, dpr, x + u, y, x + u * 5, y + u);
                cut(path, g, ox, oy, dpr, x, y + u, x + u * 6, y + u * 5);
                cut(path, g, ox, oy, dpr, x + u, y + u * 5, x + u * 5, y + u * 6);
            }
        }
        return { path: path, key: key };
    }
    // one bar of a dot, cut to the core's runs on the (one or two) cell rows
    // it crosses
    function cut(path, g, ox, oy, dpr, x0, y0, x1, y1) {
        var rows = g.spans[1], cs = Q * dpr;
        var r0 = Math.max(0, Math.floor((oy + y0 / dpr) / Q) - g.y0);
        var r1 = Math.min(g.h - 1, Math.floor((oy + (y1 - 1) / dpr) / Q) - g.y0);
        for (var r = r0; r <= r1; r++) {
            var runs = rows[r];
            if (!runs) continue;
            var ry0 = ((g.y0 + r) * Q - oy) * dpr;
            var c = Math.max(y0, ry0), d = Math.min(y1, ry0 + cs);
            if (c >= d) continue;
            // the runs that can overlap [x0, x1): from the first that ends past
            // x0, while they start before x1 (a row of a core full of drops
            // holds dozens of runs)
            for (var k = firstRun(runs, ox, dpr, x0); k < runs.length; k += 2) {
                var ra = (runs[k] * Q - ox) * dpr;
                if (ra >= x1) break;
                var a = Math.max(x0, ra), b = Math.min(x1, (runs[k + 1] * Q - ox) * dpr);
                if (a < b) path.rect(a, c, b - a, d - c);
            }
        }
    }
    // in a row's runs [a, b, a, b, …], the index of the first that ends past x
    // (in device px from the canvas's left, the canvas at ox)
    function firstRun(runs, ox, dpr, x) {
        var lo = 0, hi = runs.length >> 1;
        while (lo < hi) {
            var mid = (lo + hi) >> 1;
            if ((runs[2 * mid + 1] * Q - ox) * dpr <= x) lo = mid + 1; else hi = mid;
        }
        return 2 * lo;
    }
    // does the core cover any of the box [x0, x1) × [y0, y1)? (as cut sees it)
    function touches(g, ox, oy, dpr, x0, y0, x1, y1) {
        var rows = g.spans[1], cs = Q * dpr;
        var r0 = Math.max(0, Math.floor((oy + y0 / dpr) / Q) - g.y0);
        var r1 = Math.min(g.h - 1, Math.floor((oy + (y1 - 1) / dpr) / Q) - g.y0);
        for (var r = r0; r <= r1; r++) {
            var runs = rows[r];
            if (!runs) continue;
            var ry0 = ((g.y0 + r) * Q - oy) * dpr;
            if (Math.max(y0, ry0) >= Math.min(y1, ry0 + cs)) continue;
            var k = firstRun(runs, ox, dpr, x0);
            if (k < runs.length && (runs[k] * Q - ox) * dpr < x1) return true;
        }
        return false;
    }

    /* ── THE TRAIL ─────────────────────────────────────────────────────────────
     *
     * The highlight is goo: one field summed from everything below, thresholded
     * on the 6px cell lattice — metaballs, so whatever comes close melts
     * together and whatever pulls away necks and snaps, and every edge is a
     * step of one cell:
     *
     *   HEAD    on the pointer (see INPUT). Still, with its tail gathered under
     *           it, it is a disc of exactly RADIUS.
     *   TAIL    a rope of shrinking blobs, each chasing the one ahead on a
     *           spring of its own and never further than a link away: the
     *           stretch behind a moving hand, the snake behind a fast one.
     *   DROPS   flung off a fast hand; they fall, shrinking as they go, and are
     *           gone at the end of their short life or out of sight below the
     *           window; the ones still close are drawn back into the head and
     *           swallowed. No more than MAX_DROPS at once.
     *   CLICK   a burst of drops and a ripple running out from the head.
     *
     * The outline is three rings of two cells each, measured as true distance
     * from the goo, so it follows the shape everywhere.
     *
     * ON THE PAGE: positions are document px. The head is put where the pointer
     * is on the page — its place in the window plus the scroll — so it stays on
     * the cursor whatever moves; a scroll under a still pointer is the pointer
     * moving over the page, and the tail and the drops, which are on the page,
     * stream out behind it (a fast scroll flings drops) and gather back when the
     * page stops. A jump — a link to a section, Home or End, more than JUMP px
     * in one frame — moves all of it along as it is, rather than flinging it
     * across the page. On a FIXED STEP: the springs and the drops move by STEP
     * at a time however long the frames are, the head led from where it was to
     * where it is across the steps of a frame, so the same hand gives the same
     * goo on every screen. A frame that comes late (a stall, a tab away) is not
     * made up: at most MAX_STEPS are run. */
    var T_ISO = 0.25;                                       // the goo's surface
    /* The tail: eleven blobs, the first nearly the head's size and each a
     * tenth smaller, a link apart — a long, full rope when the pointer moves. */
    var TAIL = 11, LINK = 48, TAIL_R = 104, TAIL_SHRINK = 0.9;
    function kernel(d, R) { var t = 1 - d * d / (R * R); return t > 0 ? t * t * t : 0; }
    /* The head is sized so the goo AT REST — head and tail all stacked on the
     * pointer, the tail's field adding to the head's — is a disc of exactly
     * RADIUS: the head's own share at RADIUS is what is left of the surface
     * value once the tail's is taken off, and its size follows from that. */
    var R_HEAD = (function () {
        var tails = 0;
        for (var i = 0; i < TAIL; i++) tails += kernel(RADIUS, TAIL_R * Math.pow(TAIL_SHRINK, i));
        var own = Math.max(0.02, T_ISO - tails);             // (1 − r²/R²)³ = own
        return RADIUS / Math.sqrt(1 - Math.cbrt(own));
    })();
    var GRAVITY = 1700, DRAG = 1.1, MAX_DROPS = 48, FLING_SPEED = 650;
    /* What flings drops is the HAND's speed — the pointer moving in the window.
       A scroll moves the page under it, and its speed counts for only a fifth:
       a scroll streams the whole tail out behind the head, and only a very
       fast one throws a few drops (a rain of them at every fast scroll was
       work all over the screen, every frame, while the page itself moved). */
    var SCROLL_FLING = 0.2;
    var hand = { x: 0, y: 0, sx: 0, sy: 0, sp: 0, scr: 0 }, flingSp = 0;
    var STEP = 1 / 480, MAX_STEPS = 24;                     // s; at most 50ms of motion a frame
    var JUMP = 600;                                         // px in one frame: not motion, a jump
    var RINGS = 3, RING_CELLS = 2;                          // the 6px outline: 3 × 2 cells
    var MARGIN_CELLS = RINGS * RING_CELLS + 1;

    var trail = {
        head: { x: 0, y: 0, vx: 0, vy: 0, sp: 0 },          // sp: its speed, smoothed (for the drops)
        tail: [],
        parts: [],          // the drops
        shocks: [],
        alive: 0,           // 0..1 — grows in when the pointer arrives, out when it leaves
        pulse: 0,           // a click's squash, decaying
        placed: false,
        emit: 0,
        acc: 0,             // time not yet stepped, s
        at: 0,              // the frame it was last moved to, ms
        t: 0
    };
    for (var ti = 0; ti < TAIL; ti++) {
        trail.tail.push({ x: 0, y: 0, vx: 0, vy: 0, R: TAIL_R * Math.pow(TAIL_SHRINK, ti) });
    }

    function rnd(a, b) { return a + Math.random() * (b - a); }

    function spawn(x, y, vx, vy, R, life, g, kind) {
        if (trail.parts.length >= MAX_DROPS) return;
        trail.parts.push({ x: x, y: y, vx: vx, vy: vy, R: R, age: 0, life: life, g: g, kind: kind });
    }

    // a drop flung off the back of a moving head
    function fling() {
        var h = trail.head, n = trail.tail[Math.floor(Math.random() * 4)];
        var a = Math.atan2(h.vy, h.vx) + Math.PI + rnd(-1.15, 1.15), s = rnd(160, 470);
        spawn(n.x, n.y, n.vx * 0.4 + Math.cos(a) * s, n.vy * 0.4 + Math.sin(a) * s - 120,
              rnd(46, 78), rnd(0.7, 1.5), 1, 'drop');
    }

    // a click: drops all round and a ring running out — and the head squashes
    function burst() {
        if (reduced || trail.alive < 0.5) return;
        var h = trail.head;
        for (var i = 0; i < 16; i++) {
            var a = i / 16 * Math.PI * 2 + rnd(-0.2, 0.2), s = rnd(480, 980);
            spawn(h.x + Math.cos(a) * 40, h.y + Math.sin(a) * 40, Math.cos(a) * s + h.vx * 0.3, Math.sin(a) * s + h.vy * 0.3 - 160,
                  rnd(44, 74), rnd(0.9, 1.5), 0.75, 'drop');
        }
        trail.shocks.push({ x: h.x, y: h.y, age: 0, life: 0.55 });
        trail.pulse = 1;
    }

    /* One step of dt: the head put at (hx, hy), everything else moved on. */
    function step(dt, hx, hy, on, view) {
        var tr = trail, h = tr.head, i, n;
        tr.t += dt;
        h.vx = (hx - h.x) / dt; h.vy = (hy - h.y) / dt;
        h.x = hx; h.y = hy;
        // its speed over the last ~30ms: one uneven report is not a fling
        var sp = Math.sqrt(h.vx * h.vx + h.vy * h.vy);
        h.sp += (sp - h.sp) * Math.min(1, dt / 0.03);
        tr.alive += ((on ? 1 : 0) - tr.alive) * Math.min(1, dt * (on ? 10 : 6));
        tr.pulse *= Math.exp(-dt * 6);

        // the tail: each blob chases the one ahead, on a rope
        var prev = h;
        for (i = 0; i < TAIL; i++) {
            n = tr.tail[i];
            var k = 560 * Math.pow(0.84, i), c = 2 * 0.62 * Math.sqrt(k);
            n.vx += ((prev.x - n.x) * k - n.vx * c) * dt;
            n.vy += ((prev.y - n.y) * k - n.vy * c) * dt;
            n.x += n.vx * dt; n.y += n.vy * dt;
            var dx = n.x - prev.x, dy = n.y - prev.y, d = Math.sqrt(dx * dx + dy * dy);
            if (d > LINK) { n.x = prev.x + dx / d * LINK; n.y = prev.y + dy / d * LINK; }
            prev = n;
        }

        // drops fling off a fast hand (see SCROLL_FLING)
        if (on && flingSp > FLING_SPEED) {
            tr.emit += dt * (flingSp - FLING_SPEED) / 42;
            while (tr.emit >= 1) { tr.emit -= 1; fling(); }
        } else tr.emit = 0;

        /* The drops, in order, the ones that stay packed down as they go (a
         * whole rain leaving the screen at once was a splice per drop). */
        var kept = 0, f = Math.exp(-DRAG * dt);
        for (i = 0; i < tr.parts.length; i++) {
            var p = tr.parts[i];
            p.age += dt;
            if (p.age >= p.life) continue;                          // shrunk away (see fieldCells)
            p.vy += GRAVITY * p.g * dt;
            p.vx *= f; p.vy *= f;
            /* A drop still near the head, after a moment in the air, is pulled
             * back in and swallowed (within 36px: a drop held under a resting
             * head settles where the pull meets what is left of its weight,
             * about 30px below it, and must not hang there). */
            if (p.age > 0.2 && tr.alive > 0.5) {
                var hx2 = h.x - p.x, hy2 = h.y - p.y, hd = Math.sqrt(hx2 * hx2 + hy2 * hy2);
                if (hd < 160) {
                    p.vx += hx2 * 11 * dt; p.vy += hy2 * 11 * dt - GRAVITY * p.g * dt * 0.8;
                    if (hd < 36) continue;
                }
            }
            p.x += p.vx * dt; p.y += p.vy * dt;
            // gone once out of sight below the window, or out at a side (or far above it)
            if (p.y - p.R > view.y1 || p.x + p.R < view.x0 || p.x - p.R > view.x1 || p.y + p.R < view.y0 - 2000) continue;
            tr.parts[kept++] = p;
        }
        tr.parts.length = kept;
        for (i = tr.shocks.length - 1; i >= 0; i--) {
            tr.shocks[i].age += dt;
            if (tr.shocks[i].age >= tr.shocks[i].life) tr.shocks.splice(i, 1);
        }
    }

    /* The trail moved on to the frame at `now` (ms), the head to (tx, ty). */
    function simulate(now, tx, ty, on, view, sx, sy) {
        var tr = trail, h = tr.head, i, n;
        var dt = tr.at ? Math.max(0, (now - tr.at) / 1000) : 0;
        // the hand's speed in the window and the page's under it, over ~30ms (see SCROLL_FLING)
        var cx = tx - sx, cy = ty - sy;
        // (a jump — see JUMP — is no speed at all)
        if (tr.placed && dt > 0 && Math.abs(tx - h.x) + Math.abs(ty - h.y) <= JUMP) {
            var k = Math.min(1, dt / 0.03);
            hand.sp += (Math.sqrt((cx - hand.x) * (cx - hand.x) + (cy - hand.y) * (cy - hand.y)) / dt - hand.sp) * k;
            hand.scr += (Math.sqrt((sx - hand.sx) * (sx - hand.sx) + (sy - hand.sy) * (sy - hand.sy)) / dt - hand.scr) * k;
        } else { hand.sp = 0; hand.scr = 0; }
        hand.x = cx; hand.y = cy; hand.sx = sx; hand.sy = sy;
        flingSp = hand.sp + SCROLL_FLING * hand.scr;
        tr.at = now;
        if (on && !tr.placed) {
            // arriving: the goo is born at the pointer, not dragged across the page
            h.x = tx; h.y = ty; h.vx = h.vy = 0; h.sp = 0;
            for (i = 0; i < TAIL; i++) { n = tr.tail[i]; n.x = tx; n.y = ty; n.vx = n.vy = 0; }
            tr.placed = true; tr.acc = 0;
        } else if (tr.placed && Math.abs(tx - h.x) + Math.abs(ty - h.y) > JUMP) {
            // a jump: everything moved along as it is
            var jx = tx - h.x, jy = ty - h.y;
            h.x = tx; h.y = ty;
            for (i = 0; i < TAIL; i++) { n = tr.tail[i]; n.x += jx; n.y += jy; }
            for (i = 0; i < tr.parts.length; i++) { tr.parts[i].x += jx; tr.parts[i].y += jy; }
            for (i = 0; i < tr.shocks.length; i++) { tr.shocks[i].x += jx; tr.shocks[i].y += jy; }
        }
        if (reduced) {
            // no motion asked for: the head sits on the pointer, nothing flies
            tr.alive += ((on ? 1 : 0) - tr.alive) * Math.min(1, dt * (on ? 10 : 6));
            h.x = tx; h.y = ty; h.vx = h.vy = 0;
            for (i = 0; i < TAIL; i++) { n = tr.tail[i]; n.x = tx; n.y = ty; n.vx = n.vy = 0; }
            tr.parts.length = 0; tr.shocks.length = 0; tr.pulse = 0;
        } else {
            tr.acc += dt;
            var steps = Math.floor(tr.acc / STEP);
            if (steps > MAX_STEPS) { steps = MAX_STEPS; tr.acc = 0; } else tr.acc -= steps * STEP;
            var x0 = h.x, y0 = h.y;
            for (var k = 1; k <= steps; k++) step(STEP, x0 + (tx - x0) * k / steps, y0 + (ty - y0) * k / steps, on, view);
            // on the hand exactly, whatever is left over for the next frame's steps
            h.x = tx; h.y = ty;
        }
        if (!on && tr.alive < 0.02) { tr.alive = 0; tr.placed = false; }
    }

    /* ── the field, on the cells ─────────────────────────────────────────── */

    var cells = null;           // this frame's goo, or null when there is none
    var GOO = null;             // the GPU layer that draws it for the whole page (see gooLayer)
    /* …and whether it is drawing THIS frame. Not while its context is lost
     * (a GPU reset, a driver update): then every section draws its own share
     * in 2D, rings and all, until it is back. */
    var GPU = false;
    /* The disc of cell offsets within the outline's reach of a cell, with each
     * one's squared distance — and, for a box W cells wide, each as a step
     * through the flat array. In sixteen parts, one for each set of open
     * sides a core cell can have (1 left, 2 right, 4 up, 8 down): only the
     * offsets that lie towards its open sides (see fieldCells). */
    var disc = null;
    function discOffsets(W) {
        var m, i, s;
        if (!disc) {
            var R = RINGS * RING_CELLS, dx = [], dy = [], d2 = [];
            for (var y = -R; y <= R; y++) for (var x = -R; x <= R; x++) {
                if (x * x + y * y <= R * R) { dx.push(x); dy.push(y); d2.push(x * x + y * y); }
            }
            disc = { sets: [], w: -1 };
            for (m = 0; m < 16; m++) {
                s = { n: 0, dx: [], dy: [], d2: [], at: null };
                for (i = 0; i < dx.length; i++) {
                    if ((dx[i] < 0 && !(m & 1)) || (dx[i] > 0 && !(m & 2)) || (dy[i] < 0 && !(m & 4)) || (dy[i] > 0 && !(m & 8))) continue;
                    s.dx.push(dx[i]); s.dy.push(dy[i]); s.d2.push(d2[i]);
                }
                s.n = s.dx.length; s.d2 = new Uint8Array(s.d2); s.at = new Int32Array(s.n);
                disc.sets.push(s);
            }
        }
        if (disc.w !== W) {
            for (m = 0; m < 16; m++) { s = disc.sets[m]; for (i = 0; i < s.n; i++) s.at[i] = s.dy[i] * W + s.dx[i]; }
            disc.w = W;
        }
        return disc;
    }

    var bufs = { n: 0 };
    // last frame's goo, and the core it was made from
    var memo = { g: null, mask: null, x0: 0, y0: 0, w: 0, h: 0 };
    function buffers(n) {
        if (bufs.n < n) {
            bufs.n = n;
            bufs.f = new Float32Array(n);
            bufs.d2 = new Uint8Array(n);
            bufs.cls = new Uint8Array(n);
            bufs.mask = new Uint8Array(n);
            bufs.core = new Int32Array(n);
            bufs.xs = new Int32Array(n);
            memo.g = null; memo.mask = new Uint8Array(n);
        }
        return bufs;
    }
    /* The goo of this frame as classes per cell — 1 the core, 2..4 the rings —
     * and as runs per row, which is what everything downstream draws with.
     * `view` limits the work to what can be seen; (ox, oy) is added to every
     * position (0, 0: the trail is on the page already, see THE TRAIL). */
    function fieldCells(view, ox, oy) {
        var tr = trail, a = tr.alive, ents = [], i, n;
        if (a > 0.01) {
            var sa = Math.sqrt(a);
            var Rh = R_HEAD * sa * (1 + 0.025 * Math.sin(tr.t * 2.4) + 0.22 * tr.pulse);
            ents.push([tr.head.x + ox, tr.head.y + oy, Rh, 1]);
            for (i = 0; i < TAIL; i++) { n = tr.tail[i]; ents.push([n.x + ox, n.y + oy, n.R * sa, 1]); }
        }
        // the drops, shrinking to nothing over their life (see step)
        for (i = 0; i < tr.parts.length; i++) {
            var p = tr.parts[i], left = 1 - p.age / p.life;
            ents.push([p.x + ox, p.y + oy, p.R * Math.sqrt(left), 1]);
        }
        /* Shockwaves are a RIPPLE in the outline's colours, not goo: a ring of
         * cells the width of the outline, running out from the click. As goo it
         * re-cut every copy it crossed on every frame of its run, which is what a
         * click used to cost. [x, y, radius, fade] */
        var rings = [];
        for (i = 0; i < tr.shocks.length; i++) {
            var s = tr.shocks[i], u = s.age / s.life;
            rings.push([s.x + ox, s.y + oy, 40 + 520 * Math.sqrt(u), u]);
        }
        if (!ents.length && !rings.length) return null;

        // the cells that can matter: everything's reach, plus the outline, clipped
        // to the window
        var bx0 = Infinity, by0 = Infinity, bx1 = -Infinity, by1 = -Infinity;
        for (i = 0; i < ents.length; i++) {
            var e = ents[i];
            if (e[2] < 1) continue;
            bx0 = Math.min(bx0, e[0] - e[2]); bx1 = Math.max(bx1, e[0] + e[2]);
            by0 = Math.min(by0, e[1] - e[2]); by1 = Math.max(by1, e[1] + e[2]);
        }
        var RIPPLE = RINGS * RING_CELLS * Q;
        for (i = 0; i < rings.length; i++) {
            var rr = rings[i][2] + RIPPLE;
            bx0 = Math.min(bx0, rings[i][0] - rr); bx1 = Math.max(bx1, rings[i][0] + rr);
            by0 = Math.min(by0, rings[i][1] - rr); by1 = Math.max(by1, rings[i][1] + rr);
        }
        var M = MARGIN_CELLS;
        var cx0 = Math.max(Math.floor(bx0 / Q) - M, Math.floor(view.x0 / Q) - M);
        var cy0 = Math.max(Math.floor(by0 / Q) - M, Math.floor(view.y0 / Q) - M);
        var cx1 = Math.min(Math.ceil(bx1 / Q) + M, Math.ceil(view.x1 / Q) + M);
        var cy1 = Math.min(Math.ceil(by1 / Q) + M, Math.ceil(view.y1 / Q) + M);
        var W = cx1 - cx0, H = cy1 - cy0;
        if (W <= 0 || H <= 0) return null;
        var N = W * H, B = buffers(N), F = B.f, j, x, y, L, iq;
        /* Only the TILES something can reach are worked on: 8×8 cells, marked
         * for each blob's box with the outline's reach round it, and for each
         * ripple's. The box above spans everything at once — the head at one
         * side of the window and a drop at the other made every pass below
         * walk the whole window's cells, and a zoomed-out window holds several
         * times as many. Outside the marked tiles every cell is class 0, which
         * is all the passes ever found there: the goo is the same to the cell.
         * iv[tile row] = the marked runs of tiles on it, as [x0, x1) in cells. */
        var reach = RINGS * RING_CELLS, TW = (W + 7) >> 3, TH = (H + 7) >> 3;
        var tiles = new Uint8Array(TW * TH), ti, tj;
        function mark(i0, j0, i1, j1) {                 // cells, inclusive
            i0 = Math.max(0, i0) >> 3; j0 = Math.max(0, j0) >> 3;
            i1 = Math.min(W - 1, i1) >> 3; j1 = Math.min(H - 1, j1) >> 3;
            for (var mb = j0; mb <= j1; mb++) for (var mc = i0; mc <= i1; mc++) tiles[mb * TW + mc] = 1;
        }
        /* Round each blob, its own box and — when the rings are worked out here —
           the outline's reach (with the GPU layer they are worked out there, from
           the core alone: a cell's margin is all the core needs). */
        var mm = GPU ? 1 : reach + 1;
        for (i = 0; i < ents.length; i++) {
            var me = ents[i];
            if (me[2] < 1) continue;
            mark(Math.floor((me[0] - me[2]) / Q - 0.5) - cx0 - mm, Math.floor((me[1] - me[2]) / Q - 0.5) - cy0 - mm,
                 Math.ceil((me[0] + me[2]) / Q) - cx0 + mm, Math.ceil((me[1] + me[2]) / Q) - cy0 + mm);
        }
        for (i = 0; i < rings.length; i++) {
            var mo = rings[i][2] + RIPPLE;
            mark(Math.floor((rings[i][0] - mo) / Q) - cx0, Math.floor((rings[i][1] - mo) / Q) - cy0,
                 Math.ceil((rings[i][0] + mo) / Q) - cx0, Math.ceil((rings[i][1] + mo) / Q) - cy0);
        }
        var iv = new Array(TH);
        for (tj = 0; tj < TH; tj++) {
            var runs = null;
            for (ti = 0; ti < TW; ti++) {
                if (!tiles[tj * TW + ti]) continue;
                var t0 = ti << 3;
                while (ti + 1 < TW && tiles[tj * TW + ti + 1]) ti++;
                (runs || (runs = [])).push(t0, Math.min(W, (ti + 1) << 3));
            }
            iv[tj] = runs;
        }
        // the core, and the box round it; its cells listed, and (on the CPU
        // path) the tiles that hold any
        var cls = B.cls, mask = B.mask, any = false;
        var kx0 = W, ky0 = H, kx1 = -1, ky1 = -1;
        var core = B.core, nCore = 0, coreTiles = GPU ? null : new Uint8Array(TW * TH);
        for (y = 0; y < H; y++) {
            L = iv[y >> 3];
            if (!L) continue;
            for (iq = 0; iq < L.length; iq += 2) {
                F.fill(0, y * W + L[iq], y * W + L[iq + 1]);
                if (GPU) mask.fill(0, y * W + L[iq], y * W + L[iq + 1]);
            }
        }

        /* blobs: the Wyvill kernel, (1 − d²/R²)³ inside R, nothing outside.
           Every blob only ever ADDS to a cell, so a cell is core from the moment
           its sum reaches the surface — with the GPU layer that moment is
           caught here, as it happens, and there is no pass over the box after
           (the sum is the same float32 the pass would have read). */
        for (i = 0; i < ents.length; i++) {
            var ex = ents[i][0], ey = ents[i][1], R = ents[i][2], wgt = ents[i][3];
            if (R < 1) continue;
            var R2 = R * R;
            var j0 = Math.max(0, Math.floor((ey - R) / Q - 0.5) - cy0), j1 = Math.min(H - 1, Math.ceil((ey + R) / Q) - cy0);
            for (j = j0; j <= j1; j++) {
                var dy = (cy0 + j + 0.5) * Q - ey, dy2 = dy * dy;
                if (dy2 >= R2) continue;
                var hw = Math.sqrt(R2 - dy2);
                var i0 = Math.max(0, Math.floor((ex - hw) / Q - 0.5) - cx0), i1 = Math.min(W - 1, Math.ceil((ex + hw) / Q) - cx0);
                var row = j * W;
                for (x = i0; x <= i1; x++) {
                    var dx = (cx0 + x + 0.5) * Q - ex, t = 1 - (dx * dx + dy2) / R2;
                    if (t <= 0) continue;
                    if (!GPU) { F[row + x] += wgt * t * t * t; continue; }
                    var at1 = row + x, f0 = F[at1], f1 = Math.fround(f0 + wgt * t * t * t);
                    F[at1] = f1;
                    if (f0 < T_ISO && f1 >= T_ISO) {
                        mask[at1] = 1; core[nCore++] = at1;
                        if (x < kx0) kx0 = x;
                        if (x > kx1) kx1 = x;
                        if (j < ky0) ky0 = j;
                        if (j > ky1) ky1 = j;
                    }
                }
            }
        }
        if (GPU) any = nCore > 0;
        else for (y = 0; y < H; y++) {
            L = iv[y >> 3];
            if (!L) continue;
            var mrow = y * W, trow = (y >> 3) * TW;
            for (iq = 0; iq < L.length; iq += 2) {
                for (x = L[iq]; x < L[iq + 1]; x++) {
                    if (F[mrow + x] >= T_ISO) {
                        mask[mrow + x] = 1; any = true;
                        core[nCore++] = mrow + x; coreTiles[trow + (x >> 3)] = 1;
                        if (x < kx0) kx0 = x;
                        if (x > kx1) kx1 = x;
                        if (y < ky0) ky0 = y;
                        ky1 = y;
                    } else mask[mrow + x] = 0;
                }
            }
        }
        if (!any && !rings.length) { memo.g = null; return null; }
        /* The same core as last frame — the pointer resting, the head only
         * breathing inside one cell — is the same goo, outline and all: hand
         * back last frame's, and everything downstream sees nothing new. */
        // (not across a change of who draws it: the GPU's goo carries no rings)
        if (!rings.length && memo.g && memo.gpu === GPU && memo.x0 === cx0 && memo.y0 === cy0 && memo.w === W && memo.h === H) {
            // tile by tile, over the tiles either frame marked: an unmarked
            // tile's cells are all outside the core
            var same = true, pm = memo.mask, pt = memo.tiles;
            for (tj = 0; tj < TH && same; tj++) for (ti = 0; ti < TW && same; ti++) {
                var tc = tiles[tj * TW + ti], tp = pt[tj * TW + ti];
                if (!tc && !tp) continue;
                for (y = tj << 3, j = Math.min(H, y + 8); y < j && same; y++) {
                    for (x = y * W + (ti << 3), i = y * W + Math.min(W, (ti + 1) << 3); x < i; x++) {
                        if ((tc ? mask[x] : 0) !== (tp ? pm[x] : 0)) { same = false; break; }
                    }
                }
            }
            if (same) return memo.g;
        }
        // every cell of the box to 0 (one memset): the classes go up whole to
        // the GPU goo layer (see gooLayer), not just the marked tiles' cells
        cls.fill(0, 0, N);
        if (any && GPU) {
            /* THE RINGS ON THE GPU (see gooLayer): only the core goes up, and the
               GPU measures every cell's distance to it there — the same exact
               distances as below, for none of the work here. */
            for (var cc = 0; cc < nCore; cc++) cls[core[cc]] = 1;
        } else if (any) {
            /* Every other cell's distance to the core, out to the outline's
             * reach. The nearest core cell to anything outside is always on the
             * core's EDGE, so each edge cell stamps the disc of offsets round
             * it, keeping the smallest squared distance per cell. Exact for
             * every distance the rings use — what a full distance transform of
             * the box gave — for a few hundred edge cells' work instead of the
             * whole box's.
             *
             * And only TOWARDS ITS OPEN SIDES. Whatever outside cell a core
             * cell is nearest to, the core cell's neighbour on that side —
             * right, if the outside cell lies to its right — is not core,
             * or that neighbour would be nearer still. So a cell stamps only
             * the offsets that lie towards its open sides: on a smooth edge
             * a line of seven cells, not a disc of 113. The same distances,
             * exactly — and a frame full of drops costs a fraction of what it
             * did. */
            var R2max = reach * reach;
            var wx0 = Math.max(0, kx0 - reach), wx1 = Math.min(W - 1, kx1 + reach);
            var wy0 = Math.max(0, ky0 - reach), wy1 = Math.min(H - 1, ky1 + reach);
            var D2 = B.d2, fa, fb, ci;
            discOffsets(W);
            /* Only the tiles NEXT TO the core — a tile holding core cells, and
             * the eight round it (a tile is wider than the outline's reach) —
             * can be within reach of it; of those, the marked ones. With drops
             * all over the window, the rest of it is left alone.
             * ivN[tile row]: those tiles' runs, as iv. */
            var near = new Uint8Array(TW * TH), ivN = new Array(TH);
            for (tj = 0; tj < TH; tj++) for (ti = 0; ti < TW; ti++) {
                if (!coreTiles[tj * TW + ti]) continue;
                for (var nj = Math.max(0, tj - 1); nj <= Math.min(TH - 1, tj + 1); nj++)
                    for (var ni = Math.max(0, ti - 1); ni <= Math.min(TW - 1, ti + 1); ni++)
                        if (tiles[nj * TW + ni]) near[nj * TW + ni] = 1;
            }
            for (tj = 0; tj < TH; tj++) {
                var nruns = null;
                for (ti = 0; ti < TW; ti++) {
                    if (!near[tj * TW + ti]) continue;
                    var n0 = ti << 3;
                    while (ti + 1 < TW && near[tj * TW + ti + 1]) ti++;
                    (nruns || (nruns = [])).push(n0, Math.min(W, (ti + 1) << 3));
                }
                ivN[tj] = nruns;
            }
            for (y = wy0; y <= wy1; y++) {
                L = ivN[y >> 3];
                if (!L) continue;
                for (iq = 0; iq < L.length; iq += 2) {
                    fa = Math.max(wx0, L[iq]); fb = Math.min(wx1 + 1, L[iq + 1]);
                    if (fa < fb) D2.fill(255, y * W + fa, y * W + fb);
                }
            }
            for (ci = 0; ci < nCore; ci++) {
                {
                    var at = core[ci];
                    y = (at / W) | 0; x = at - y * W;
                    // its open sides (the box's edge counts as open)
                    var open = (x === 0 || !mask[at - 1] ? 1 : 0) | (x === W - 1 || !mask[at + 1] ? 2 : 0)
                             | (y === 0 || !mask[at - W] ? 4 : 0) | (y === H - 1 || !mask[at + W] ? 8 : 0);
                    if (!open) continue;                            // inside the core
                    var off = disc.sets[open], o, t;
                    if (x >= reach && x < W - reach && y >= reach && y < H - reach) {
                        for (o = 0; o < off.n; o++) {
                            t = at + off.at[o];
                            if (D2[t] > off.d2[o]) D2[t] = off.d2[o];
                        }
                    } else {
                        for (o = 0; o < off.n; o++) {
                            var tx = x + off.dx[o], ty = y + off.dy[o];
                            if (tx < 0 || tx >= W || ty < 0 || ty >= H) continue;
                            t = ty * W + tx;
                            if (D2[t] > off.d2[o]) D2[t] = off.d2[o];
                        }
                    }
                }
            }
            var lim1 = RING_CELLS * RING_CELLS, lim2 = 4 * lim1;
            for (y = wy0; y <= wy1; y++) {
                L = ivN[y >> 3];
                if (!L) continue;
                for (iq = 0; iq < L.length; iq += 2) for (x = Math.max(wx0, L[iq]), fb = Math.min(wx1 + 1, L[iq + 1]); x < fb; x++) {
                    var at0 = y * W + x;
                    if (mask[at0]) { cls[at0] = 1; continue; }
                    var d2 = D2[at0];
                    cls[at0] = d2 <= lim1 ? 2 : d2 <= lim2 ? 3 : d2 <= R2max ? 4 : 0;
                }
            }
        }        /* The ripples, laid over that: the outline's three bands, strongest at
         * the leading edge, fading out as the ring runs. A cell keeps whichever
         * band is stronger, so a ripple crossing the goo leaves it alone.
         * (rbx0..rby1: the box of the cells they set.) */
        var rbx0 = W, rby0 = H, rbx1 = -1, rby1 = -1;
        for (i = 0; i < rings.length; i++) {
            var rx = rings[i][0], ry = rings[i][1], rho = rings[i][2], fade = rings[i][3];
            var first = 2 + Math.min(2, Math.floor(fade * 3));       // 50% → 25% → 10% as it runs
            var out = rho + RIPPLE;
            var sj0 = Math.max(0, Math.floor((ry - out) / Q) - cy0), sj1 = Math.min(H - 1, Math.ceil((ry + out) / Q) - cy0);
            var si0 = Math.max(0, Math.floor((rx - out) / Q) - cx0), si1 = Math.min(W - 1, Math.ceil((rx + out) / Q) - cx0);
            for (j = sj0; j <= sj1; j++) {
                var qy = (cy0 + j + 0.5) * Q - ry;
                /* Only the cells by the ring itself — the two arcs where this
                 * row crosses it, a cell wider each way — are tried, each with
                 * the same test: the rest of the ring's square never passes it,
                 * and with clicks in quick succession that was most of a frame. */
                var o2 = rho * rho - qy * qy;
                if (o2 < 0) continue;                                      // the row misses the ring
                var ho = Math.sqrt(o2), rin = rho - RIPPLE;
                var hi = rin > Math.abs(qy) ? Math.sqrt(rin * rin - qy * qy) : -1;
                // [-ho, -hi] and [hi, ho] in qx — or [-ho, ho] with no hole — as cells
                var spansX = hi < 0 ? [-ho, ho] : [-ho, -hi, hi, ho];
                for (var sx = 0; sx < spansX.length; sx += 2) {
                    var xa = Math.max(si0, Math.floor((spansX[sx] + rx) / Q - cx0 - 0.5) - 1);
                    var xb = Math.min(si1, Math.ceil((spansX[sx + 1] + rx) / Q - cx0 - 0.5) + 1);
                    if (sx && spansX.length === 4) xa = Math.max(xa, prevXb + 1);    // the arcs never overlap
                    for (x = xa; x <= xb; x++) {
                        var qx = (cx0 + x + 0.5) * Q - rx;
                        var band = Math.floor((rho - Math.sqrt(qx * qx + qy * qy)) / (RING_CELLS * Q));
                        if (band < 0 || band >= RINGS) continue;           // inside the ring only, behind its edge
                        var cl = first + band;
                        if (cl > 4) continue;
                        var at = j * W + x;
                        if (!cls[at] || cls[at] > cl) {
                            cls[at] = cl;
                            if (x < rbx0) rbx0 = x;
                            if (x > rbx1) rbx1 = x;
                            if (j < rby0) rby0 = j;
                            if (j > rby1) rby1 = j;
                        }
                    }
                    var prevXb = xb;
                }
            }
        }

        // runs per row and class: spans[k][row] = [x0, x1, x0, x1, …] in cells
        var spans = [null, [], [], [], []], kb = [null, [Infinity, Infinity, -Infinity, -Infinity], null, null, null];
        var ext = [Infinity, Infinity, -Infinity, -Infinity];
        for (var k = 1; k <= 4; k++) spans[k] = new Array(H);
        if (GPU) {
            /* With the GPU layer only the core's runs are read (the loading
               screen's clips), and they come straight from the core's cells — sorted
               into rows, a counting sort, each row in order — with no pass over
               the box. The box: the core's grown by the outline's reach (the
               rings are the GPU's; the furthest ring cell on each side is the
               reach straight out from the core's furthest cell), and the
               ripples'. */
            if (nCore) {
                var rowN = new Int32Array(H + 1), xsB = B.xs, cc2, a2, yy;
                for (cc2 = 0; cc2 < nCore; cc2++) rowN[((core[cc2] / W) | 0) + 1]++;
                for (y = 0; y < H; y++) rowN[y + 1] += rowN[y];
                var put = rowN.slice(0, H);
                for (cc2 = 0; cc2 < nCore; cc2++) { a2 = core[cc2]; yy = (a2 / W) | 0; xsB[put[yy]++] = a2 - yy * W; }
                for (y = ky0; y <= ky1; y++) {
                    var s0 = rowN[y], s1 = rowN[y + 1];
                    if (s0 === s1) continue;
                    var seg = xsB.subarray(s0, s1);
                    seg.sort();
                    var runsY = [], ra = seg[0], rb = ra + 1;
                    for (var q3 = 1; q3 < seg.length; q3++) {
                        if (seg[q3] === rb) rb++;
                        else { runsY.push(cx0 + ra, cx0 + rb); ra = seg[q3]; rb = ra + 1; }
                    }
                    runsY.push(cx0 + ra, cx0 + rb);
                    spans[1][y] = runsY;
                }
                kb[1] = [cx0 + kx0, cy0 + ky0, cx0 + kx1 + 1, cy0 + ky1 + 1];
                ext = [cx0 + Math.max(0, kx0 - reach), cy0 + Math.max(0, ky0 - reach),
                       cx0 + Math.min(W, kx1 + 1 + reach), cy0 + Math.min(H, ky1 + 1 + reach)];
            }
            if (rbx1 >= 0) {
                ext[0] = Math.min(ext[0], cx0 + rbx0); ext[2] = Math.max(ext[2], cx0 + rbx1 + 1);
                ext[1] = Math.min(ext[1], cy0 + rby0); ext[3] = Math.max(ext[3], cy0 + rby1 + 1);
            }
        } else for (y = 0; y < H; y++) {
            for (k = 1; k <= 4; k++) spans[k][y] = null;
            L = iv[y >> 3];
            // each marked stretch of the row, a run closing at its end (beyond
            // it the row is class 0)
            for (iq = 0; L && iq < L.length; iq += 2) for (var rbase = y * W, run = 0, start = L[iq], xb = L[iq + 1], x = start; x <= xb; x++) {
                var c = x < xb ? cls[rbase + x] : 0;
                if (c !== run) {
                    if (run) {
                        // the rings' runs only feed a section's own 2D picture: with
                        // the GPU layer drawing the goo, the core's are all that is
                        // read (the loading screen's clips) — the box still counts every class
                        if (run === 1 || !GPU) (spans[run][y] || (spans[run][y] = [])).push(cx0 + start, cx0 + x);
                        if (run === 1) {
                            kb[1][0] = Math.min(kb[1][0], cx0 + start); kb[1][2] = Math.max(kb[1][2], cx0 + x);
                            kb[1][1] = Math.min(kb[1][1], cy0 + y); kb[1][3] = Math.max(kb[1][3], cy0 + y + 1);
                        }
                        ext[0] = Math.min(ext[0], cx0 + start); ext[2] = Math.max(ext[2], cx0 + x);
                        ext[1] = Math.min(ext[1], cy0 + y); ext[3] = Math.max(ext[3], cy0 + y + 1);
                    }
                    run = c; start = x;
                }
            }
        }
        var g = {
            x0: cx0, y0: cy0, w: W, h: H, spans: spans,
            core: kb[1],                                    // the core's bbox, in cells
            ext: ext,                                       // the outline's bbox, in cells
            rects: [],                                      // see rectsOf()
            cls: cls                                        // the classes, W x H (good while this is the goo)
        };
        // keep this core for the next frame to compare against (the two mask
        // buffers swap, so neither is copied)
        var keep = memo.mask;
        memo.mask = mask; B.mask = keep; memo.tiles = tiles;
        memo.g = rings.length ? null : g;
        memo.x0 = cx0; memo.y0 = cy0; memo.w = W; memo.h = H; memo.gpu = GPU;
        return g;
    }

    /* A class's runs as rectangles: each row's runs, merged down the rows
     * wherever a run repeats exactly. [x0, y0, x1, y1] in cells, document
     * space. Worked out once a frame and shared by every panel and every copy:
     * a round head is a few dozen of these rather than a hundred runs. */
    function rectsOf(g, k) {
        if (g.rects[k]) return g.rects[k];
        var rows = g.spans[k], out = [], prev = [], prevAt = [];
        for (var y = 0; y < g.h; y++) {
            var cur = rows[y] || [], curAt = [], p = 0;
            for (var i = 0; i < cur.length; i += 2) {
                var a = cur[i], b = cur[i + 1];
                while (p < prev.length && prev[p] < a) p += 2;
                if (p < prev.length && prev[p] === a && prev[p + 1] === b) {
                    out[prevAt[p >> 1]][3] = g.y0 + y + 1;
                    curAt.push(prevAt[p >> 1]);
                } else {
                    curAt.push(out.length);
                    out.push([a, g.y0 + y, b, g.y0 + y + 1]);
                }
            }
            prev = cur; prevAt = curAt;
        }
        return (g.rects[k] = out);
    }

    /* ── the goo as a picture, one pixel a cell ──────────────────────────────
     * Every edge of the goo and of its outline is a cell edge, so the whole of
     * it is a small picture: one pixel per 6px cell, shown at six times its
     * size with the scaling kept hard (image-rendering: pixelated). For the GPU
     * that is one small upload and one textured square a frame — drawn as
     * shapes, the same goo was a thousand anti-aliased rectangles, and a
     * millisecond or two of the GPU's frame.
     *
     * One picture per scheme, shared by every panel of it; the buffer is the
     * size of the largest goo the window can hold, and only its top-left g.w ×
     * g.h is in use — everything past that is kept clear. */
    var picture = { w: 0, h: 0, bufs: {} };
    function rgbaOf(css) {
        if (css.charAt(0) === '#') { var c = rgbOf(css); return [c[0], c[1], c[2], 255]; }
        var m = css.match(/[\d.]+/g).map(Number);
        return [m[0], m[1], m[2], m.length > 3 ? Math.round(m[3] * 255) : 255];
    }
    function packed(c) { return ((c[3] << 24) | (c[2] << 16) | (c[1] << 8) | c[0]) >>> 0; }   // RGBA, little-endian
    function cellPicture(g, scheme, core, halo) {
        var b = picture.bufs[scheme];
        if (!b || b.img.width !== picture.w || b.img.height !== picture.h) {
            var img = new ImageData(picture.w, picture.h);
            b = picture.bufs[scheme] = {
                img: img, u32: new Uint32Array(img.data.buffer), g: null, w: 0, h: 0,
                cols: [0, packed(rgbaOf(core)), packed(rgbaOf(halo[0])), packed(rgbaOf(halo[1])), packed(rgbaOf(halo[2]))]
            };
        }
        if (b.g === g) return b;
        var BW = picture.w, u = b.u32, y, i, k;
        /* The last picture, gone: its runs painted out — not the whole box it
           sat in, which with drops all over the window is all of it. */
        var pg = b.g;
        if (pg) {
            for (k = 1; k <= 4; k++) {
                var prow = pg.spans[k];
                for (y = 0; y < b.h; y++) {
                    var pr = prow[y];
                    if (!pr) continue;
                    for (i = 0; i < pr.length; i += 2) {
                        var pa = pr[i] - pg.x0, pe = Math.min(pr[i + 1] - pg.x0, b.w);
                        if (pa < pe) u.fill(0, y * BW + pa, y * BW + pe);
                    }
                }
            }
        } else for (y = 0; y < b.h; y++) u.fill(0, y * BW, y * BW + b.w);
        var W = Math.min(g.w, BW), H = Math.min(g.h, picture.h);
        for (var k = 1; k <= 4; k++) {
            var rows = g.spans[k], col = b.cols[k];
            for (y = 0; y < H; y++) {
                var r = rows[y];
                if (!r) continue;
                for (i = 0; i < r.length; i += 2) {
                    var a = r[i] - g.x0, e = Math.min(r[i + 1] - g.x0, W);
                    if (a < e) u.fill(col, y * BW + a, y * BW + e);
                }
            }
        }
        // into the scheme's own canvas, which each panel copies from — the part
        // in use now, and whatever the last picture used beyond it
        if (!b.canvas || b.canvas.width !== BW || b.canvas.height !== picture.h) {
            b.canvas = document.createElement('canvas');
            b.canvas.width = BW; b.canvas.height = picture.h;
            b.ctx = b.canvas.getContext('2d');
            b.pw = b.ph = 0;
        }
        b.ctx.putImageData(b.img, 0, 0, 0, 0, Math.max(W, b.pw || 0, b.w), Math.max(H, b.ph || 0, b.h));
        b.g = g; b.w = W; b.h = H; b.pw = W; b.ph = H;
        return b;
    }

    /* The core as a clip-path for one copy, in the copy's own px: the core's
     * rectangles that come within `pad` of it. Null when none does — then the
     * copy is hidden outright. */
    /* Each rectangle is CUT to the copy's own reach (its box and the margin its
     * ink can stand out by): the clip carries only the part of the goo that can
     * show on it. Shorter to read — a clip is parsed every time it is written,
     * and its cost grows with its length — and the same string frame after
     * frame while the goo changes only beyond the copy, so it is not written
     * at all then. A copy the core covers whole takes one fixed clip, its
     * reach, which never changes while the goo moves over it. */
    function clipFor(g, x0, y0, w, h, pad) {
        var xlo = (x0 - pad) / Q, xhi = (x0 + w + pad) / Q, ylo = (y0 - pad) / Q, yhi = (y0 + h + pad) / Q;
        var cb = g.core;
        if (cb[2] < xlo || cb[0] > xhi || cb[3] < ylo || cb[1] > yhi) return null;
        // the reach in whole cells: the cuts land on the cells' own edges
        var cx0 = Math.floor(xlo), cx1 = Math.ceil(xhi), cy0 = Math.floor(ylo), cy1 = Math.ceil(yhi);
        var rs = rectsOf(g, 1), out = '', area = 0;
        for (var i = 0; i < rs.length; i++) {
            var R = rs[i];
            if (R[2] <= cx0 || R[0] >= cx1 || R[3] <= cy0 || R[1] >= cy1) continue;
            var a0 = Math.max(R[0], cx0), a1 = Math.min(R[2], cx1);
            var b0 = Math.max(R[1], cy0), b1 = Math.min(R[3], cy1);
            area += (a1 - a0) * (b1 - b0);
            var l = a0 * Q - x0, r = a1 * Q - x0;
            out += 'M' + l + ' ' + (b0 * Q - y0) + 'H' + r + 'V' + (b1 * Q - y0) + 'H' + l + 'Z';
        }
        if (!out) return null;
        // covered whole (the core's rectangles never overlap): its whole reach
        if (area >= (cx1 - cx0) * (cy1 - cy0)) return 'inset(' + (-Math.ceil(pad)) + 'px)';
        return 'path("' + out + '")';
    }

    /* ── THE GOO ON THE GPU ───────────────────────────────────────────────────
     * The page is one ground now — every lit section transparent, the dot
     * field under all of it — so the goo needs no canvas in each section: ONE
     * canvas, just above the page background's and under all of the content,
     * from the top of the first lit section to the foot of the last, never
     * more than about a window and a half tall. It is IN the page, not fixed,
     * so it scrolls with the type it lights, exactly.
     *
     * Each frame the cells' classes (the core, the three rings, the ripples)
     * go up as a picture one byte a cell, and the GPU paints every pixel from
     * it: a ring's colour, or the core's blue with the field's dots in it —
     * the same dots, placed the same way as the page background's on the GPU
     * (assets/wave-bg.js), cut at the core's edge cell by cell. The page itself
     * draws nothing per cell or per dot. Null where there is no GPU (each
     * section then draws its share in 2D, see Panel.paint).
     *
     * `host`: for the loading screen's white layer (see THE LOADING SCREEN) —
     * an element that covers the window and stands still in it. The canvas
     * then goes in there and IS the window: the view's corner on the page is
     * its top-left, and it is drawn over all of the window, lit or not. */
    /* One triangle over the whole canvas, from a buffer of its three corners —
       not made up from gl_VertexID with nothing bound, which some WebKit builds
       draw nothing for at all (found on the page: the goo and the second layer
       blank, everything else drawn). */
    var TRI_VS = '#version 300 es\n'
        + 'layout(location = 0) in vec2 corner;\n'
        + 'void main() { gl_Position = vec4(corner, 0.0, 1.0); }\n';
    function triangle(gl) {
        var vao = gl.createVertexArray(), buf = gl.createBuffer();
        gl.bindVertexArray(vao);
        gl.bindBuffer(gl.ARRAY_BUFFER, buf);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
        gl.enableVertexAttribArray(0);
        gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
        gl.bindVertexArray(null);
        return vao;
    }

    /* GPU PROGRAMS BUILT IN THE BACKGROUND. Asking whether a program has
       linked makes the page wait, there and then, for the graphics driver to
       compile it — on Windows a second and more for these four canvases'
       programs, all of it a stall of the page's main thread (measured, the
       loading screen's goo frozen through it). Where the browser can build
       them on its own time (KHR_parallel_shader_compile) they are only started
       here, and asked about once a frame until they are done; a layer draws
       nothing until then. link(gl, list of [vertex, fragment] sources) →
       { ready(): null while building, else true (all linked) or false (one
       failed); progs }. */
    function link(gl, srcs) {
        var par = gl.getExtension('KHR_parallel_shader_compile'), progs = [], state = null;
        srcs.forEach(function (pair) {
            var pr = gl.createProgram();
            [[gl.VERTEX_SHADER, pair[0]], [gl.FRAGMENT_SHADER, pair[1]]].forEach(function (t) {
                var x = gl.createShader(t[0]); gl.shaderSource(x, t[1]); gl.compileShader(x); gl.attachShader(pr, x);
            });
            gl.linkProgram(pr);
            progs.push(pr);
        });
        return {
            progs: progs,
            ready: function () {
                if (state !== null) return state;
                for (var i = 0; i < progs.length; i++) {
                    if (par && !gl.getProgramParameter(progs[i], par.COMPLETION_STATUS_KHR)) return null;
                }
                state = true;
                for (i = 0; i < progs.length; i++) {
                    if (!gl.getProgramParameter(progs[i], gl.LINK_STATUS)) {
                        state = false;
                        if (window.console) console.warn('spotlight-dots: GPU program', gl.getProgramInfoLog(progs[i]));
                    }
                }
                return state;
            }
        };
    }

    /* A goo layer's programs used once, hidden, then the layer cleared: a GPU
       program is only really built on its first draw, and that first draw left
       to the goo's first frame held that frame back. o: the view, as draw's. */
    function warmLayer(layer, o) {
        if (!layer || !layer.ok()) return;
        var g = { x0: Math.floor(o.sx / Q), y0: Math.floor(o.sy / Q), w: 1, h: 1, cls: new Uint8Array([1]), spans: null, rects: [] };
        g.core = [g.x0, g.y0, g.x0 + 1, g.y0 + 1]; g.ext = g.core;
        layer.draw(g, fieldAt(waveNow(performance.now()), o.dpr), o);
        layer.draw(null, null, o);
    }

    function gooLayer(host) {
        if (window.FC_SOFTWARE) return null;
        var cv = document.createElement('canvas');
        cv.className = 'fc-spot-goo';
        cv.setAttribute('aria-hidden', 'true');
        var cs = cv.style;
        cs.position = 'absolute'; cs.left = '0'; cs.top = '0';
        // in the page: over the background's dots and under all of the content;
        // in a host, in the host's own order (over its dots, under its type)
        cs.zIndex = host ? '0' : '-1';
        cs.pointerEvents = 'none'; cs.display = 'block'; cs.margin = '0';
        if (!host) { cs.visibility = 'hidden'; cs.willChange = 'transform'; }
        cs.maxWidth = 'none'; cs.maxHeight = 'none'; cs.width = '0'; cs.height = '0';
        var gl = null;
        try {
            gl = cv.getContext('webgl2', {
                alpha: true, premultipliedAlpha: true, antialias: false, depth: false, stencil: false,
                preserveDrawingBuffer: false, failIfMajorPerformanceCaveat: true
            });
        } catch (e) { gl = null; }
        if (!gl) return null;
        var VS = TRI_VS;                                          // one triangle over the whole canvas
        var FS = '#version 300 es\n'
            + 'precision highp float; precision highp int;\n'
            + 'uniform highp sampler2D cells;\n'                  // R8: the goo's class a cell (0 none, 1 core, 2..4 rings)
            + 'uniform highp sampler2D field;\n'                  // RGBA32F: row 0 per column (x, flat, sin, cos), row 1 per row (y, sin, cos)
            + 'uniform vec2 size, anchor, win;\n'                 // canvas px; its top-left in page CSS px; and in window units
            + 'uniform vec4 gbox;\n'                              // the class picture's first cell (x, y) and its cells across, down
            + 'uniform float sk, dpr, q, pitch, colM, rowM, amp3, hd;\n'
            + 'uniform int nc, nr, dots;\n'
            + 'uniform vec4 cCore, cH2, cH3, cH4, cDot;\n'        // premultiplied
            + 'out vec4 o;\n'
            + 'int classAt(vec2 d) {\n'                           // d: page CSS px
            + '  vec2 t = floor(d / q) - gbox.xy;\n'
            + '  if (t.x < 0.0 || t.y < 0.0 || t.x >= gbox.z || t.y >= gbox.w) return 0;\n'
            + '  return int(texelFetch(cells, ivec2(t), 0).r * 255.0 + 0.5);\n'
            + '}\n'
            + 'float ov(float a0, float a1, float b0, float b1) { return max(0.0, min(a1, b1) - max(a0, b0)); }\n'
            + 'float bar(vec4 r, vec2 a, vec2 b) {\n'             // r: canvas px; a, b: window units
            + '  vec2 A = (a - win) * sk, B = (b - win) * sk;\n'
            + '  return ov(r.x, r.z, A.x, B.x) * ov(r.y, r.w, A.y, B.y);\n'
            + '}\n'
            + 'float dotsIn(vec4 r) {\n'                          // how much of r the field's dots cover
            + '  vec2 c = (r.xy + r.zw) * 0.5 / sk + win;\n'      // its middle, window units
            + '  int ci = int(clamp(floor((c.x - colM) / pitch + 0.5), 0.0, float(nc - 1)));\n'
            + '  vec4 cl = texelFetch(field, ivec2(ci, 0), 0);\n'
            + '  float reach = 40.0 * dpr;\n'                      // the waves' 34 CSS px and a dot
            + '  int j0 = int(max(0.0, floor((c.y - rowM - reach) / pitch)));\n'
            + '  int j1 = int(min(float(nr - 1), ceil((c.y - rowM + reach) / pitch)));\n'
            + '  float cov = 0.0, u = dpr;\n'
            + '  for (int j = j0; j <= j1; j++) {\n'
            + '    vec4 rw = texelFetch(field, ivec2(j, 1), 0);\n'
            + '    float dy = cl.y + amp3 * (cl.z * rw.z + cl.w * rw.y);\n'
            + '    vec2 tl = vec2(cl.x - hd, rw.x + floor(dy * u + 0.5) - hd);\n'
            + '    cov += bar(r, tl + vec2(u, 0.0), tl + vec2(5.0 * u, u))\n'
            + '         + bar(r, tl + vec2(0.0, u), tl + vec2(6.0 * u, 5.0 * u))\n'
            + '         + bar(r, tl + vec2(u, 5.0 * u), tl + vec2(5.0 * u, 6.0 * u));\n'
            + '  }\n'
            + '  return cov;\n'
            + '}\n'
            + 'void main() {\n'
            + '  vec2 p = vec2(floor(gl_FragCoord.x), size.y - 1.0 - floor(gl_FragCoord.y));\n'
            + '  float k = 1.0 / (sk * dpr);\n'                    // canvas px to CSS px
            + '  vec2 d0 = anchor + p * k, d1 = anchor + (p + 1.0) * k;\n'
            + '  int base = classAt((d0 + d1) * 0.5);\n'          // the cell under the pixel\'s middle
            + '  float cov = 0.0;\n'
            + '  if (dots == 1) {\n'
            + '    // the dots, over the CORE only: the pixel split where a cell edge\n'
            + '    // crosses it (a cell is wider than a pixel: one edge each way at most)\n'
            + '    vec2 e = ceil(d0 / q) * q;\n'
            + '    float xs = (e.x > d0.x && e.x < d1.x) ? e.x : d1.x;\n'
            + '    float ys = (e.y > d0.y && e.y < d1.y) ? e.y : d1.y;\n'
            + '    for (int a = 0; a < 2; a++) for (int b = 0; b < 2; b++) {\n'
            + '      float x0 = a == 0 ? d0.x : xs, x1 = a == 0 ? xs : d1.x;\n'
            + '      float y0 = b == 0 ? d0.y : ys, y1 = b == 0 ? ys : d1.y;\n'
            + '      if (x1 <= x0 || y1 <= y0) continue;\n'
            + '      if (classAt(vec2(x0 + x1, y0 + y1) * 0.5) != 1) continue;\n'
            + '      cov += dotsIn(vec4((vec2(x0, y0) - anchor) / k, (vec2(x1, y1) - anchor) / k));\n'
            + '    }\n'
            + '  }\n'
            + '  if (base == 0 && cov <= 0.0) discard;\n'
            + '  vec4 bg = base == 1 ? cCore : base == 2 ? cH2 : base == 3 ? cH3 : base == 4 ? cH4 : vec4(0.0);\n'
            + '  float c1 = min(cov, 1.0);\n'
            + '  o = bg * (1.0 - c1) + cDot * c1;\n'                // the dot over the cell's colour
            + '}\n';
        /* THE RINGS, at the cells' own resolution, in two passes over the
         * picture of the core (1) and the ripples (2..4): first each cell's
         * distance up or down its column to the nearest core cell (up to the
         * outline's reach), then across its row the least dx² + dy² — the exact
         * squared distance to the core wherever it is within reach, which is
         * what decides the three rings. A ripple's band is kept where it is the
         * stronger, as on the CPU (see fieldCells). */
        var RR = RINGS * RING_CELLS, L1 = RING_CELLS * RING_CELLS;
        var FS_V = '#version 300 es\n'
            + 'precision highp float; precision highp int;\n'
            + 'uniform highp sampler2D src; uniform ivec2 dim; out vec4 o;\n'
            + 'void main() {\n'
            + '  ivec2 c = ivec2(gl_FragCoord.xy); int best = ' + (RR + 1) + ';\n'
            + '  for (int d = -' + RR + '; d <= ' + RR + '; d++) {\n'
            + '    int y = c.y + d;\n'
            + '    if (y < 0 || y >= dim.y) continue;\n'
            + '    if (int(texelFetch(src, ivec2(c.x, y), 0).r * 255.0 + 0.5) == 1) best = min(best, abs(d));\n'
            + '  }\n'
            + '  o = vec4(float(best) / 255.0, 0.0, 0.0, 1.0);\n'
            + '}\n';
        var FS_H = '#version 300 es\n'
            + 'precision highp float; precision highp int;\n'
            + 'uniform highp sampler2D src, vdist; uniform ivec2 dim; out vec4 o;\n'
            + 'void main() {\n'
            + '  ivec2 c = ivec2(gl_FragCoord.xy);\n'
            + '  int m = int(texelFetch(src, c, 0).r * 255.0 + 0.5), k = 0;\n'
            + '  if (m == 1) k = 1;\n'
            + '  else {\n'
            + '    int d2 = 100000;\n'
            + '    for (int d = -' + RR + '; d <= ' + RR + '; d++) {\n'
            + '      int x = c.x + d;\n'
            + '      if (x < 0 || x >= dim.x) continue;\n'
            + '      int v = int(texelFetch(vdist, ivec2(x, c.y), 0).r * 255.0 + 0.5);\n'
            + '      if (v <= ' + RR + ') d2 = min(d2, d * d + v * v);\n'
            + '    }\n'
            + '    k = d2 <= ' + L1 + ' ? 2 : d2 <= ' + (4 * L1) + ' ? 3 : d2 <= ' + (RR * RR) + ' ? 4 : 0;\n'
            + '    if (m >= 2) k = k == 0 ? m : min(k, m);\n'
            + '  }\n'
            + '  o = vec4(float(k) / 255.0, 0.0, 0.0, 1.0);\n'
            + '}\n';
        var P = null, PV = null, PH = null, U = {}, UV = {}, UH = {}, texCells = null, texField = null, texV = null, texK = null;
        var fbV = null, fbK = null, vao = null;
        var linking = null;
        // the programs started (see link); the rest once they are built (setup)
        function build() {
            linking = link(gl, [[VS, FS], [VS, FS_V], [VS, FS_H]]);
            st.ready = false; st.failed = false;
        }
        // ready to draw? (null: still building; false: it never will be)
        function ready() {
            if (st.ready) return true;
            if (st.failed || !linking) return false;
            var r = linking.ready();
            if (r === null) return null;
            if (!r) { st.failed = true; return false; }
            P = linking.progs[0]; PV = linking.progs[1]; PH = linking.progs[2];
            setup();
            st.ready = true;
            return true;
        }
        function setup() {
            ['cells', 'field', 'size', 'anchor', 'win', 'gbox', 'sk', 'dpr', 'q', 'pitch', 'colM', 'rowM', 'amp3', 'hd',
             'nc', 'nr', 'dots', 'cCore', 'cH2', 'cH3', 'cH4', 'cDot'].forEach(function (n) { U[n] = gl.getUniformLocation(P, n); });
            ['src', 'dim'].forEach(function (n) { UV[n] = gl.getUniformLocation(PV, n); });
            ['src', 'vdist', 'dim'].forEach(function (n) { UH[n] = gl.getUniformLocation(PH, n); });
            vao = triangle(gl);
            function tex() {
                var t = gl.createTexture();
                gl.bindTexture(gl.TEXTURE_2D, t);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
                return t;
            }
            texCells = tex(); texField = tex(); texV = tex(); texK = tex();
            fbV = gl.createFramebuffer(); fbK = gl.createFramebuffer();
            st.cw = st.ch = st.fw = 0; st.g = null; st.fkey = '';
            gl.disable(gl.BLEND);
        }
        // the three cell-sized pictures, grown together; the two the passes write into
        function cellTextures(w, h) {
            [texCells, texV, texK].forEach(function (t) {
                gl.bindTexture(gl.TEXTURE_2D, t);
                gl.texImage2D(gl.TEXTURE_2D, 0, gl.R8, w, h, 0, gl.RED, gl.UNSIGNED_BYTE, null);
            });
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbV);
            gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, texV, 0);
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbK);
            gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, texK, 0);
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
        }
        // the rings, into texK (see FS_V, FS_H)
        function rings(g) {
            gl.disable(gl.SCISSOR_TEST);
            gl.viewport(0, 0, g.w, g.h);
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbV);
            gl.useProgram(PV);
            gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, texCells);
            gl.uniform1i(UV.src, 0); gl.uniform2i(UV.dim, g.w, g.h);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbK);
            gl.useProgram(PH);
            gl.activeTexture(gl.TEXTURE2); gl.bindTexture(gl.TEXTURE_2D, texV);
            gl.uniform1i(UH.src, 0); gl.uniform1i(UH.vdist, 2); gl.uniform2i(UH.dim, g.w, g.h);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
        }
        // left, top: the canvas's top-left on the page, CSS px
        var st = { lost: false, drawn: false, g: null, fkey: '', cw: 0, ch: 0, fw: 0, key: '', left: 0, top: NaN, H: 0, W: 0, bw: 0, bh: 0, ready: false, failed: false };
        // a context this could not build in is let go of, not left holding a GPU slot
        function release() {
            var x = gl.getExtension('WEBGL_lose_context');
            if (x) x.loseContext();
        }
        build();
        if (ready() === false) { release(); return null; }
        /* A lost context (a GPU reset, a driver update) has nothing on it: the
           goo is drawn by the sections in 2D meanwhile (see GPU), and back here
           once it is restored and built again. */
        cv.addEventListener('webglcontextlost', function (e) {
            e.preventDefault();
            st.lost = true; st.drawn = false; st.g = null; st.key = '';
        });
        cv.addEventListener('webglcontextrestored', function () {
            build(); st.lost = false; st.key = ''; st.g = null; st.drawn = false;
        });
        var fieldData = null;
        function premul(css) { var c = rgbaOf(css), a = c[3] / 255; return [c[0] / 255 * a, c[1] / 255 * a, c[2] / 255 * a, a]; }
        var CORE = premul(BLUE_GROUND), H2 = premul(HALO.paper[0]), H3 = premul(HALO.paper[1]), H4 = premul(HALO.paper[2]), DOTC = premul(BLUE_DOT);

        function place(o, g) {
            if (host) {
                /* The window, exactly, wherever the page is scrolled: sized
                   afresh only when the window is, moved (drawn afresh) when the
                   view moves on the page. */
                if (cv.parentNode !== host) host.appendChild(cv);
                var shifted = st.left !== o.sx || st.top !== o.sy;
                st.left = o.sx; st.top = o.sy;
                if (st.W === o.vw && st.H === o.vh && st.dpr === o.dpr && st.sk === o.sk) return shifted;
                st.W = o.vw; st.H = o.vh; st.dpr = o.dpr; st.sk = o.sk;
                cs.width = o.vw + 'px'; cs.height = o.vh + 'px';
                st.bw = Math.max(1, Math.round(o.vw * o.dpr * o.sk)); st.bh = Math.max(1, Math.round(o.vh * o.dpr * o.sk));
                cv.width = st.bw; cv.height = st.bh;
                return true;
            }
            // over the page background's canvas (tree order decides between the two)
            var wc = document.getElementById('fc-waves-canvas');
            if (wc && wc.parentNode && cv.previousElementSibling !== wc) wc.parentNode.insertBefore(cv, wc.nextSibling);
            else if (!cv.parentNode) document.body.appendChild(cv);
            /* THE GOO'S OWN BOX, NOT THE SCREEN. A WebGL canvas is handed to the
             * screen whole every time it is drawn, so the browser counts all of
             * it as changed: this canvas used to be the window's width and a
             * window and a half tall, and every frame the goo moved, the whole
             * screen was composed again and handed over — on the real screen
             * (2880×1800, 90Hz) the graphics card's busiest work while the
             * pointer moved (measured). Now it covers only what the goo's
             * outline can reach (g.ext, with its rings and drops), with room
             * round it to move, and follows it by a transform — the
             * compositor's alone. Its picture is made afresh only when the goo
             * outgrows it (sizes in steps of 128px, so seldom). Kept on the lit
             * sections' stretch of the page and across the window. */
            var e = g.ext, M = 48, SLACK = 96, STEP = 128;
            var nx0 = e[0] * Q - M, ny0 = e[1] * Q - M, nx1 = e[2] * Q + M, ny1 = e[3] * Q + M;
            var lo = o.top0, hi = o.bottom;
            nx0 = Math.max(0, nx0); nx1 = Math.min(o.vw, nx1);
            ny0 = Math.max(lo, ny0); ny1 = Math.min(hi, ny1);
            var inside = st.H > 0 && st.dpr === o.dpr && st.sk === o.sk && st.vw === o.vw
                && nx0 >= st.left && nx1 <= st.left + st.W && ny0 >= st.top && ny1 <= st.top + st.H;
            if (inside) return false;
            var W = Math.min(o.vw, Math.ceil((nx1 - nx0 + 2 * SLACK) / STEP) * STEP);
            var H = Math.min(Math.max(1, hi - lo), Math.ceil((ny1 - ny0 + 2 * SLACK) / STEP) * STEP);
            // the same size as before if it still fits: no new picture
            if (st.W >= W && st.H >= H && st.W <= W + 2 * STEP && st.H <= H + 2 * STEP && st.dpr === o.dpr && st.sk === o.sk) { W = st.W; H = st.H; }
            var left = Math.round(Math.max(0, Math.min(o.vw - W, (nx0 + nx1) / 2 - W / 2)));
            var top = Math.round(Math.max(lo, Math.min(hi - H, (ny0 + ny1) / 2 - H / 2)));
            st.left = left; st.top = top; st.W = W; st.H = H; st.dpr = o.dpr; st.sk = o.sk; st.vw = o.vw;
            cs.top = '0';
            cs.transform = 'translate(' + left + 'px,' + top + 'px)';
            var bw = Math.max(1, Math.round(W * o.dpr * o.sk)), bh = Math.max(1, Math.round(H * o.dpr * o.sk));
            if (cs.width !== W + 'px') cs.width = W + 'px';
            if (cs.height !== H + 'px') cs.height = H + 'px';
            if (bw !== st.bw || bh !== st.bh) { st.bw = bw; st.bh = bh; cv.width = bw; cv.height = bh; }
            return true;
        }

        return {
            canvas: cv,
            drawn: function () { return st.drawn; },
            // can it draw this frame? (not with its context lost)
            // can it draw this frame? (not with its context lost, nor while its programs build)
            ok: function () { return !st.lost && !gl.isContextLost() && ready() === true; },
            // will it never draw again? (its context lost, or a program that failed)
            dead: function () { return st.lost || st.failed || gl.isContextLost(); },
            /* draw the goo g (null: none) for the field f, the view o:
               { sx, sy, vw, vh, dpr, sk, top0, bottom } */
            draw: function (g, f, o) {
                if (st.lost || gl.isContextLost()) { st.drawn = false; st.g = null; st.key = ''; return; }
                if (ready() !== true) return;                 // its programs still building: nothing yet
                if (!g) {
                    if (st.drawn) {
                        gl.viewport(0, 0, cv.width, cv.height);
                        gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT);
                        st.drawn = false; st.key = '';
                        /* nothing on it: out of the picture altogether — an
                           empty canvas still has the graphics card blend a
                           layer the width of the screen every frame */
                        if (!host) cs.visibility = 'hidden';
                    }
                    st.g = null;
                    return;
                }
                if (!host && cs.visibility === 'hidden') cs.visibility = '';
                var moved = place(o, g);
                var hasCore = g.core[2] > g.core[0];
                var wx = Math.round((st.left - o.sx) * o.dpr), wy = Math.round((st.top - o.sy) * o.dpr);
                /* the field's instant AND its grid: the background draws at
                   most 30 times a second, so two or three frames share
                   an instant — and with reduced motion every frame does — and a
                   resize between them is a new grid all the same */
                var fkey = f.now + ',' + f.dpr + ',' + f.w + ',' + f.h;
                var key = st.left + ',' + st.top + ',' + st.H + ',' + wx + ',' + wy + (hasCore ? ',' + fkey : '');
                if (!moved && g === st.g && key === st.key) return;
                gl.bindVertexArray(vao);
                /* the core and the ripples, a byte a cell, the goo's box at the
                   texture's corner — and from them the rings, on the GPU */
                if (g !== st.g) {
                    if (g.w > st.cw || g.h > st.ch) {
                        st.cw = Math.max(g.w, Math.ceil(st.cw * 1.25)); st.ch = Math.max(g.h, Math.ceil(st.ch * 1.25));
                        cellTextures(st.cw, st.ch);
                    }
                    gl.activeTexture(gl.TEXTURE0);
                    gl.bindTexture(gl.TEXTURE_2D, texCells);
                    gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);
                    gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, g.w, g.h, gl.RED, gl.UNSIGNED_BYTE, g.cls, 0);
                    rings(g);
                    st.g = g;
                }
                gl.useProgram(P);
                gl.activeTexture(gl.TEXTURE0);
                gl.bindTexture(gl.TEXTURE_2D, texK);
                // the field's terms (the dots in the core), when the field moved
                gl.activeTexture(gl.TEXTURE1);
                gl.bindTexture(gl.TEXTURE_2D, texField);
                var nc = f.cols.length, nr = f.rows.length;
                if (hasCore && fkey !== st.fkey) {
                    var w = Math.max(nc, nr), i, k2;
                    if (!fieldData || fieldData.length < w * 8) fieldData = new Float32Array(w * 8);
                    for (i = 0; i < nc; i++) { k2 = 4 * i; fieldData[k2] = f.cols[i]; fieldData[k2 + 1] = f.flat[i]; fieldData[k2 + 2] = f.cS[i]; fieldData[k2 + 3] = f.cC[i]; }
                    for (i = 0; i < nr; i++) { k2 = 4 * (w + i); fieldData[k2] = f.rows[i]; fieldData[k2 + 1] = f.rowSin[i]; fieldData[k2 + 2] = f.rowCos[i]; fieldData[k2 + 3] = 0; }
                    if (w !== st.fw) { gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA32F, w, 2, 0, gl.RGBA, gl.FLOAT, fieldData, 0); st.fw = w; }
                    else gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, w, 2, gl.RGBA, gl.FLOAT, fieldData, 0);
                    st.fkey = fkey;
                }
                gl.uniform1i(U.cells, 0); gl.uniform1i(U.field, 1);
                gl.uniform2f(U.size, cv.width, cv.height);
                gl.uniform2f(U.anchor, st.left, st.top);
                gl.uniform2f(U.win, wx, wy);
                gl.uniform4f(U.gbox, g.x0, g.y0, g.w, g.h);
                gl.uniform1f(U.sk, o.sk); gl.uniform1f(U.dpr, o.dpr); gl.uniform1f(U.q, Q);
                gl.uniform1f(U.pitch, PITCH * o.dpr);
                gl.uniform1f(U.colM, nc ? f.cols[0] : 0); gl.uniform1f(U.rowM, nr ? f.rows[0] : 0);
                gl.uniform1f(U.amp3, AMP_3); gl.uniform1f(U.hd, Math.round(DOT * o.dpr / 2));
                gl.uniform1i(U.nc, nc); gl.uniform1i(U.nr, nr); gl.uniform1i(U.dots, hasCore && nc && nr ? 1 : 0);
                gl.uniform4fv(U.cCore, CORE); gl.uniform4fv(U.cH2, H2); gl.uniform4fv(U.cH3, H3); gl.uniform4fv(U.cH4, H4);
                gl.uniform4fv(U.cDot, DOTC);
                gl.viewport(0, 0, cv.width, cv.height);
                gl.disable(gl.SCISSOR_TEST);
                gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT);
                // only the pixels the goo's outline box can touch are worked out
                var e = g.ext, kx = o.dpr * o.sk;
                var x0 = Math.floor((e[0] * Q - st.left) * kx) - 1, x1 = Math.ceil((e[2] * Q - st.left) * kx) + 1;
                var y0 = Math.floor((e[1] * Q - st.top) * kx) - 1, y1 = Math.ceil((e[3] * Q - st.top) * kx) + 1;
                x0 = Math.max(0, x0); y0 = Math.max(0, y0); x1 = Math.min(cv.width, x1); y1 = Math.min(cv.height, y1);
                if (x1 > x0 && y1 > y0) {
                    gl.enable(gl.SCISSOR_TEST);
                    gl.scissor(x0, cv.height - y1, x1 - x0, y1 - y0);   // GL counts rows from the bottom
                    gl.drawArrays(gl.TRIANGLES, 0, 3);
                    gl.disable(gl.SCISSOR_TEST);
                }
                st.key = key; st.drawn = true;
            },
            /* done with (a host's, when the loading screen's layer has gone): the
               GPU slot given back and the canvas emptied — left where it is, so
               nothing is taken out of the page in the middle of a swipe */
            destroy: function () {
                st.lost = true; st.drawn = false; st.g = null; st.key = '';
                release();
                cv.width = 0; cv.height = 0;
            }
        };
    }

    /* ── the blue panels' ground ─────────────────────────────────────────────
     * A blue panel's dots are the page background's own field (wave-bg.js) in
     * blue: the same columns and rows, on the same clock. They are drawn on a
     * canvas the WINDOW's size, position: fixed, inside a wrapper clipped to
     * the section — fixed to the window exactly as the background is, so under
     * a scroll they stand still with the background's, dot for dot across every
     * seam, with nothing redrawn. And drawn the way the background is: only the
     * dots that moved to a new pixel this frame, a few dozen, each painted out
     * where it was and in where it is. A filter over the backdrop (as before)
     * cost the GPU a pass a frame, and a machine with no GPU a frame's worth of
     * work; this costs either almost nothing. Only a panel on screen is kept
     * up to date; one coming back on screen is drawn whole. */
    function rgbOf(hex) { return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); }); }

    function Ground(section) {
        this.wrap = document.createElement('div');
        this.wrap.className = 'fc-spot-ground';
        this.wrap.setAttribute('aria-hidden', 'true');
        this.canvas = document.createElement('canvas');
        var s = this.canvas.style;
        s.position = 'fixed'; s.left = '0'; s.top = '0'; s.display = 'block';
        s.maxWidth = 'none'; s.maxHeight = 'none'; s.margin = '0';
        this.wrap.appendChild(this.canvas);
        section.insertBefore(this.wrap, section.firstChild);
        // drawn by the GPU where there is one (assets/wave-bg.js), else in 2D
        this.layer = window.FC_DOT_LAYER ? window.FC_DOT_LAYER(this.canvas, BLUE_GROUND) : null;
        if (!this.layer && this.canvas.fcTainted) {
            // the GPU path failed after taking the canvas: a fresh one for the 2D
            var fresh = this.canvas.cloneNode(false);
            this.wrap.replaceChild(fresh, this.canvas);
            this.canvas = fresh;
        }
        this.ctx = this.layer ? null : this.canvas.getContext('2d', { alpha: false });
        this.w = 0; this.h = 0; this.dpr = 0;
        this.shownY = null;         // where each dot is drawn now, device px
        this.full = true;           // the canvas has to be drawn whole
    }
    /* `top` and `bottom`: the section's edges in the window, CSS px. */
    Ground.prototype.update = function (f, on, top, bottom) {
        if (!on) { this.full = true; return; }          // drawn whole when it comes back
        /* Zoomed out (a ratio below 1) the canvas is drawn at the screen's own
         * resolution, through a scale, as the background's is (wave-bg.js): the
         * same dots in the same units, without drawing the window at several
         * times the pixels the screen shows for the browser to shrink. */
        var sk = Math.min(1, window.devicePixelRatio || 1);
        var dpr = f.dpr, W = f.w, H = f.h, cv = this.canvas, ctx = this.ctx;
        if (W !== this.w || H !== this.h || dpr !== this.dpr || sk !== this.sk) {
            cv.width = Math.max(1, Math.round(W * sk)); cv.height = Math.max(1, Math.round(H * sk));
            cv.style.width = W / dpr + 'px'; cv.style.height = H / dpr + 'px';
            if (ctx) ctx.setTransform(sk, 0, 0, sk, 0, 0);
            this.w = W; this.h = H; this.dpr = dpr; this.sk = sk;
            this.full = true;
        }
        /* ON THE GPU: the whole window's dots, every time any of them moved, in
         * one draw — the same as the background's (see dotLayer in
         * assets/wave-bg.js) — and nothing at all when none did. */
        if (this.layer) {
            if (!this.full && f.now === this.at && !this.layer.blank()) return;
            this.at = f.now;
            var fd = fieldDots(f);
            if (!this.full && fd.stamp === this.stamp && !this.layer.blank()) return;
            this.full = !this.layer.draw(fd.pos, fd.n, BLUE_DOT, sk, dpr);
            this.stamp = fd.stamp;
            return;
        }
        /* ONLY THE BAND THE SECTION SHOWS. The canvas is the window's size, and
         * the section's clip shows only the part of it the section covers: at
         * the foot of the page a strip a few rows tall, and zoomed out a part
         * of a window that holds tens of thousands of dots, a third of them
         * moving every frame. Kept up to date across the whole window, every
         * blue section on screen redrew all of them each frame, and zoomed out
         * that was more than a GPU could keep up with. The canvas is kept
         * exact over the rows the section shows, with a margin above and below
         * for a scroll to run into before the next frame, in steps so a scroll
         * does not move it every frame; when it moves, it is drawn whole, as
         * one shape, exactly as the whole canvas used to be. The rest of the
         * canvas is never seen and is left as it is.
         * [b0, b1): the band, in the canvas's own pixel rows. */
        var CH = cv.height, STEP = 96;
        var b0 = Math.max(0, Math.floor((top * dpr * sk - STEP) / STEP) * STEP);
        var b1 = Math.min(CH, Math.ceil((bottom * dpr * sk + STEP) / STEP) * STEP);
        if (b1 <= b0) return;
        if (!this.full && f.now === this.at && b0 === this.b0 && b1 === this.b1) return;
        this.at = f.now;
        // shrunk, a dot's soft edge reaches into the next screen pixel: painted
        // out that much wider (the nearest other dot is 30 units off)
        var e = sk < 1 ? Math.ceil(1 / sk) : 0;
        var nc = f.cols.length, nr = f.rows.length, n = nc * nr;
        if (!this.shownY || this.shownY.length !== n) { this.shownY = new Float64Array(n); this.full = true; }
        var shown = this.shownY;
        var u = dpr, half = Math.round(DOT * dpr / 2), s = DOT * dpr;
        // how far from its row's line a dot, painted out and all, can reach (units)
        var stray = (AMP_1 + AMP_2 + AMP_3 + 1) * dpr + s + e + 1;
        function rowsOf(a, c) {         // the rows whose dots can touch pixel rows [a, c)
            var lo = a / sk - stray, hi = c / sk + stray, j0 = 0, j1;
            while (j0 < nr && f.rows[j0] < lo) j0++;
            for (j1 = j0; j1 < nr && f.rows[j1] <= hi; j1++);
            return [j0, j1];
        }
        // every dot of the rows that touch [a, c), where it is this frame
        function whole(a, c) {
            var rr = rowsOf(a, c), path = null;
            for (var j = rr[0]; j < rr[1]; j++) {
                var sb = f.rowSin[j], cb = f.rowCos[j], yb = f.rows[j];
                for (var i = 0, k = j * nc; i < nc; i++, k++) {
                    var y = yb + Math.round((f.flat[i] + AMP_3 * (f.cS[i] * cb + f.cC[i] * sb)) * dpr) - half;
                    shown[k] = y;
                    if (y + s < 0 || y > H) continue;
                    var x = f.cols[i] - half;
                    if (!path) path = new Path2D();
                    path.rect(x + u, y, u * 4, u);
                    path.rect(x, y + u, u * 6, u * 4);
                    path.rect(x + u, y + u * 5, u * 4, u);
                }
            }
            return path;
        }
        if (this.full || b0 !== this.b0 || b1 !== this.b1) {
            // the whole canvas plain ground, to its last pixel, and the band drawn whole
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.fillStyle = BLUE_GROUND; ctx.fillRect(0, 0, cv.width, CH);
            ctx.setTransform(sk, 0, 0, sk, 0, 0);
            var all = whole(b0, b1);
            if (all) { ctx.fillStyle = BLUE_DOT; ctx.fill(all); }
        } else {
            // the dots that moved to a new pixel, in the rows the band had
            var rr = rowsOf(this.b0, this.b1), out = null, dots = null;
            for (var j = rr[0]; j < rr[1]; j++) {
                var sb = f.rowSin[j], cb = f.rowCos[j], yb = f.rows[j];
                for (var i = 0, k = j * nc; i < nc; i++, k++) {
                    var dy = f.flat[i] + AMP_3 * (f.cS[i] * cb + f.cC[i] * sb);
                    var y = yb + Math.round(dy * dpr) - half;
                    if (y === shown[k]) continue;
                    var x = f.cols[i] - half;
                    (out || (out = new Path2D())).rect(x - e, shown[k] - e, s + 2 * e, s + 2 * e);   // where it was
                    shown[k] = y;
                    if (y + s < 0 || y > H) continue;
                    if (!dots) dots = new Path2D();
                    dots.rect(x + u, y, u * 4, u);
                    dots.rect(x, y + u, u * 6, u * 4);
                    dots.rect(x + u, y + u * 5, u * 4, u);
                }
            }
            if (out) { ctx.fillStyle = BLUE_GROUND; ctx.fill(out); }
            if (dots) { ctx.fillStyle = BLUE_DOT; ctx.fill(dots); }
        }
        this.b0 = b0; this.b1 = b1;
        this.full = false;
    };

    /* The portrait rings for the blue panels — the theme's own filter
     * (template-parts/partials/speaker-filters.php), flooded with this scheme's
     * colours instead of the dashboard's. On the blue: white, and the highlight
     * (--fc-blue-hi, see assets/site.css) while the pointer is on the portrait.
     * Inside the disc: blue, and orange. The colours are CSS, not attributes, so
     * the highlight follows the variable. */
    function ringDefs() {
        if (document.getElementById('fc-spot-rings')) return;
        var rings = { 'rest': '#FAFAF7', 'hot': 'var(--fc-blue-hi, #55FFFF)', 'in-rest': '#0033FF', 'in-hot': '#EE8101' };
        var html = '';
        for (var k in rings) {
            html += '<filter id="fc-spot-ring-' + k + '" x="-10%" y="-10%" width="120%" height="120%"'
                  + ' color-interpolation-filters="sRGB">'
                  + '<feGaussianBlur in="SourceAlpha" stdDeviation="3" result="spread"/>'
                  + '<feComponentTransfer in="spread" result="ring"><feFuncA type="linear" slope="60" intercept="-3.6"/></feComponentTransfer>'
                  + '<feFlood result="paint" style="flood-color:' + rings[k] + '"/>'
                  + '<feComposite in="paint" in2="ring" operator="in" result="outline"/>'
                  + '<feMerge><feMergeNode in="outline"/><feMergeNode in="SourceGraphic"/></feMerge>'
                  + '</filter>';
        }
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.id = 'fc-spot-rings';
        svg.setAttribute('width', '0');
        svg.setAttribute('height', '0');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
        svg.innerHTML = html;
        document.body.appendChild(svg);
    }

    /* ── :hover, re-issued as [data-fc-hov] ────────────────────────────────────────
     * Every rule with :hover in it, written again with [data-fc-hov] in its place, so
     * the twin can be put in its original's hover state by an attribute. @media,
     * @supports, @layer and nesting are kept, so each rule lands where its
     * original sits in the cascade.
     *
     * `var(--color-accent` is wrapped in `var(--fc-hover-accent, …)` on the way:
     * on the blue scheme the accent is the HIGHLIGHT colour and the hover colour
     * is set on its own (both #99D0DE now, but they are two decisions). Where
     * --fc-hover-accent is not set — inside a blue panel's white disc — the
     * site's own accent is used.
     *
     * This script's own rules are left alone: they are written for the twin
     * already. Sheets from another origin cannot be read and are skipped. */
    function wrapAccent(text) {
        var out = '', i = 0, key = 'var(--color-accent';
        for (;;) {
            var at = text.indexOf(key, i);
            if (at < 0) return out + text.slice(i);
            var depth = 0, j = at;
            for (; j < text.length; j++) {
                var ch = text.charAt(j);
                if (ch === '(') depth++;
                else if (ch === ')') { depth--; if (depth === 0) break; }
            }
            out += text.slice(i, at) + 'var(--fc-hover-accent, ' + text.slice(at, j + 1) + ')';
            i = j + 1;
        }
    }
    function hoverRule(rule, inHover) {
        if (rule.selectorText !== undefined) {
            var sel = rule.selectorText;
            if (/data-fc-spotlight|fc-spot-/.test(sel)) return '';
            var has = inHover || sel.indexOf(':hover') >= 0;
            var inner = '';
            if (rule.cssRules) for (var i = 0; i < rule.cssRules.length; i++) inner += hoverRule(rule.cssRules[i], has);
            var decls = has && rule.style ? rule.style.cssText : '';
            if (!decls && !inner) return '';
            return sel.replace(/:hover/g, '[data-fc-hov]') + '{' + decls + inner + '}';
        }
        if (rule.cssRules) {
            var head = rule.media ? '@media ' + rule.media.mediaText
                     : rule.conditionText !== undefined
                        ? (rule.containerName !== undefined || /Container/.test(rule.constructor && rule.constructor.name)
                            ? '@container ' : '@supports ') + rule.conditionText
                     : rule.name !== undefined ? '@layer ' + rule.name
                     : null;
            if (!head) return '';
            var body = '';
            for (var k = 0; k < rule.cssRules.length; k++) body += hoverRule(rule.cssRules[k], inHover);
            return body ? head + '{' + body + '}' : '';
        }
        // nested bare declarations (CSSNestedDeclarations)
        if (inHover && rule.style && rule.style.cssText) return rule.style.cssText;
        return '';
    }
    var hoverCount = -1;
    function buildHoverSheet() {
        var text = '', sheets = document.styleSheets;
        for (var s = 0; s < sheets.length; s++) {
            var sh = sheets[s], rules;
            if (sh.ownerNode && sh.ownerNode.id === 'fc-spot-hover') continue;
            try { rules = sh.cssRules; } catch (err) { continue; }
            if (!rules) continue;
            for (var r = 0; r < rules.length; r++) text += hoverRule(rules[r], false);
        }
        text = wrapAccent(text);
        if (text.length === hoverCount) return;
        hoverCount = text.length;
        var el = document.getElementById('fc-spot-hover');
        if (!el) {
            el = document.createElement('style');
            el.id = 'fc-spot-hover';
            document.head.appendChild(el);
        }
        el.textContent = text;
    }

    /* ── what turns inside the goo ───────────────────────────────────────── */

    function px(v) { return parseFloat(v) || 0; }
    function alphaOf(c) {
        if (!c || c === 'transparent') return 0;
        var m = c.match(/rgba?\(([^)]+)\)/);
        if (!m) return 1;
        var p = m[1].split(/[\s,\/]+/).filter(Boolean);
        return p.length > 3 ? parseFloat(p[3]) : 1;
    }
    function isPaperish(c) {
        var m = c && c.match(/rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/);
        return !!m && alphaOf(c) > 0.5 && +m[1] > 235 && +m[2] > 235 && +m[3] > 230;
    }

    function eligible(el, section) {
        if (el.closest(EXCLUDE)) return false;
        if (el.closest('[data-fc-spotlight]') !== section) return false;
        var anc = el.parentElement && el.parentElement.closest(TARGETS);
        return !(anc && section.contains(anc) && !anc.closest(EXCLUDE));
    }

    /* Under a fill of its own — a card, a panel with a solid ground that is not
     * itself turned — the goo cannot be seen, so the twin leaves what is on it
     * as it is on the page. Each element is asked once. */
    var filled = new WeakMap();
    function underFill(el, section) {
        for (var n = el.parentElement; n && n !== section; n = n.parentElement) {
            var f = filled.get(n);
            if (f === undefined) { f = alphaOf(getComputedStyle(n).backgroundColor) > 0.5; filled.set(n, f); }
            if (f) return true;
        }
        return false;
    }

    /* ── a panel ─────────────────────────────────────────────────────────── */

    /* One lit section: its box on the page (see MEASURING), and what it draws
     * itself — a blue panel's dot ground (see Ground), and its own share of the
     * goo, in 2D, whenever the goo's rings are not on the GPU (no GPU to be
     * had, or its context lost for a moment). */
    function Panel(section) {
        this.section = section;
        this.scheme = section.getAttribute('data-fc-spotlight');
        this.paper = this.scheme === 'paper';
        this.halo = HALO[this.scheme] || HALO.blue;
        // the hero's blue panel: plain blue, no dots at all
        this.plain = section.classList.contains('fc-hero-blue');
        // a blue panel's dots (see Ground)
        this.ground = this.paper || this.plain ? null : new Ground(section);
        // the goo in 2D: made only when it is needed (see write)
        this.coreWrap = null;
        if (!GOO) this.core();
        this.shown = false;
        this.w = 0; this.h = 0; this.dpr = 0;
        this.rect = null;
        this.near = false;
    }

    Panel.prototype.core = function () {
        if (!this.coreWrap) {
            var w = this.coreWrap = document.createElement('div'), s = this.section;
            w.className = 'fc-spot-core';
            w.setAttribute('aria-hidden', 'true');
            w.style.visibility = 'hidden';
            s.insertBefore(w, this.ground ? this.ground.wrap.nextSibling : s.firstChild);
        }
        return this.coreWrap;
    };

    /* Where an image's PICTURE is inside its box, as object-fit / -position
     * place it (the box is often bigger: a portrait stands in a square frame). */
    var fits = new WeakMap();
    function pictureBox(img, r) {
        var nw = img.naturalWidth, nh = img.naturalHeight;
        if (!nw || !nh) return null;
        var f = fits.get(img);
        if (!f) {
            var cs = getComputedStyle(img), pos = cs.objectPosition.split(' ');
            var pc = function (v, len, free) {          // '100%' / '12px' -> px
                return /%$/.test(v) ? free * parseFloat(v) / 100 : parseFloat(v) || 0;
            };
            f = { fit: cs.objectFit, px: pos[0] || '50%', py: pos[1] || '50%', pc: pc,
                  // a picture given room round it (the hero team's, for its ring)
                  pad: [cs.paddingTop, cs.paddingRight, cs.paddingBottom, cs.paddingLeft].map(function (v) { return parseFloat(v) || 0; }) };
            fits.set(img, f);
        }
        if (f.pad[0] || f.pad[1] || f.pad[2] || f.pad[3]) {
            r = { left: r.left + f.pad[3], top: r.top + f.pad[0],
                  width: r.width - f.pad[1] - f.pad[3], height: r.height - f.pad[0] - f.pad[2] };
        }
        if (f.fit === 'fill' || f.fit === '') return { x: r.left, y: r.top, w: r.width, h: r.height };
        var s = f.fit === 'cover' ? Math.max(r.width / nw, r.height / nh)
              : f.fit === 'none' ? 1 : Math.min(r.width / nw, r.height / nh);
        if (f.fit === 'scale-down') s = Math.min(1, s);
        var w = nw * s, h = nh * s;
        return { x: r.left + f.pc(f.px, w, r.width - w), y: r.top + f.pc(f.py, h, r.height - h), w: w, h: h };
    }

    /* Is (x, y), in client px, on an OPAQUE pixel of this image's picture? The
     * alpha is read once into a 64×64 map, as assets/speakers-belt.js does for
     * the row — so a portrait lights only under the person, not over the air
     * round them, on /speakers/ too, where there is no belt to decide it. A
     * picture that cannot be read (another origin) counts all over. */
    var alphaMaps = new WeakMap();
    function onPicture(img, x, y) {
        if (!img.complete || !img.naturalWidth) return false;
        var pb = pictureBox(img, img.getBoundingClientRect());
        if (!pb) return false;
        var u = (x - pb.x) / pb.w, v = (y - pb.y) / pb.h;
        if (u < 0 || u > 1 || v < 0 || v > 1) return false;
        var map = alphaMaps.get(img);
        if (map === undefined) {
            try {
                var c = document.createElement('canvas');
                c.width = c.height = 64;
                var g = c.getContext('2d', { willReadFrequently: true });
                g.drawImage(img, 0, 0, 64, 64);
                map = g.getImageData(0, 0, 64, 64).data;
            } catch (err) { map = null; }
            alphaMaps.set(img, map);
        }
        if (!map) return true;
        var col = Math.min(63, Math.floor(u * 64)), row = Math.min(63, Math.floor(v * 64));
        return map[(row * 64 + col) * 4 + 3] > 40;
    }

    /* The goo is ONE canvas per panel, in .fc-spot-core (over a blue panel's
     * ground, see Ground), no bigger than the goo itself: its outline's box,
     * cut to the section, in whole cells. A canvas is composited whole every
     * frame it changes — on a machine with no GPU, by the CPU, pixel by pixel —
     * so a window-sized one cost that every frame wherever the goo was; this
     * costs the goo's own few hundred pixels square.
     *
     * Sized INLINE, to the pixel, against everything round it: the base styles
     * cap a canvas at 100%, and the bleeding sections (.fc-section-bleed in
     * assets/site.css) hand every grandchild the column's measure and auto
     * margins. */
    Panel.prototype.size = function (w, h, dpr, vh) {
        this.w = w; this.h = h; this.dpr = dpr; this.vh = vh;
        if (!this.goo) {
            var cv = document.createElement('canvas'), s = cv.style;
            s.maxWidth = 'none'; s.maxHeight = 'none'; s.margin = '0';
            cv.className = 'fc-spot-core-img';
            this.coreWrap.appendChild(cv);
            // bw, bh: its size in cells; x, y: where it sits in the section;
            // g, key: what it shows; drawn: whether there is anything on it
            this.goo = { canvas: cv, ctx: cv.getContext('2d'), bw: 0, bh: 0, x: NaN, y: NaN, g: null, key: null, drawn: false };
        }
        this.goo.bw = 0;            // a new dpr or window: sized afresh on the next paint
    };

    /* ── MEASURING ───────────────────────────────────────────────────────────
     * Nothing is read from the layout inside a frame. Reading it there — even
     * the scroll position — makes the browser bring style and layout up to
     * date on the spot, after the page's own animations have marked them out
     * of date, and then again at the end of the frame: a second style and
     * layout pass every frame, which on this page cost more than everything
     * the spotlight itself does. Everything is measured instead just AFTER a
     * frame is drawn (see measure in init), when layout is already clean and a
     * read costs nothing, and the next frame uses that. */

    // the section's padding box in DOCUMENT px — moves only when the layout does
    Panel.prototype.measureBox = function (sx, sy) {
        var s = this.section, bb = s.getBoundingClientRect();
        this.doc = {
            left: bb.left + s.clientLeft + sx, top: bb.top + s.clientTop + sy,
            width: s.clientWidth, height: s.clientHeight
        };
    };

    /* In the frame, from what was measured: the section's box on screen. */
    Panel.prototype.place = function (sx, sy, dpr) {
        var d = this.doc;
        var r = { left: d.left - sx, top: d.top - sy, width: d.width, height: d.height };
        r.right = r.left + r.width; r.bottom = r.top + r.height;
        this.rect = r;
        this.sx = sx; this.sy = sy;
        // the canvases' origin in DOCUMENT px, as the browser places them: on
        // whole device pixels
        this.docX = Math.round(d.left * dpr) / dpr;
        this.docY = Math.round(d.top * dpr) / dpr;
    };

    /* …and, once the goo of this frame is known (g: what the page shows of it,
     * null while the loading screen covers it): is any of it in here, and —
     * when the rings are not on the GPU — this section's share of it, in 2D. */
    Panel.prototype.write = function (vh, now, dpr, g) {
        var r = this.rect, sx = this.sx, sy = this.sy;
        var near = this.near = !!g && g.ext[2] * Q > r.left + sx && g.ext[0] * Q < r.right + sx
                                   && g.ext[3] * Q > r.top + sy && g.ext[1] * Q < r.bottom + sy;
        if (!GPU) {
            // this section's share of the goo, drawn here (no GPU layer this frame)
            this.core();
            var w = Math.max(1, Math.round(r.width)), h = Math.max(1, Math.round(r.height));
            if (!this.goo || w !== this.w || h !== this.h || dpr !== this.dpr || vh !== this.vh) this.size(w, h, dpr, vh);
            if (near || this.goo.drawn) this.paint(near ? g : null, r, now);
            if (near !== this.shown) { this.coreWrap.style.visibility = near ? 'visible' : 'hidden'; this.shown = near; }
        } else if (this.goo && (this.shown || this.goo.drawn)) {
            // the GPU layer drawing again: this section's own share put away
            this.paint(null, r, now);
            this.coreWrap.style.visibility = 'hidden'; this.shown = false;
        }
    };

    /* Paint the goo (see size): its rings and core from the scheme's picture,
     * one pixel a cell scaled up with the scaling kept hard, and the field's
     * dots inside the core over that. Only when something changed — the goo,
     * a dot inside it, or where the canvas sits — and not at all otherwise. */
    Panel.prototype.paint = function (g, r, now) {
        var o = this.goo, ctx = o.ctx, dpr = this.dpr, d = this.doc;
        // the goo's outline box, cut to the section, in cells
        var e = g ? g.ext : null, cx0, cy0, cx1, cy1;
        if (e) {
            cx0 = Math.max(e[0], Math.floor(d.left / Q)); cy0 = Math.max(e[1], Math.floor(d.top / Q));
            cx1 = Math.min(e[2], Math.ceil((d.left + d.width) / Q)); cy1 = Math.min(e[3], Math.ceil((d.top + d.height) / Q));
        }
        if (!e || cx1 <= cx0 || cy1 <= cy0) {
            if (o.drawn) { ctx.clearRect(0, 0, o.canvas.width, o.canvas.height); o.drawn = false; }
            o.g = null; o.key = null;
            return;
        }
        var wc = cx1 - cx0, hc = cy1 - cy0;
        /* Zoomed out (a ratio below 1), at the screen's own resolution, as the
         * dots' canvases are: drawn at a pixel per CSS px, a goo flung across a
         * zoomed-out window was a canvas many times the screen's size, redrawn
         * every frame for the browser to shrink. The cells are the same
         * picture scaled with the scaling kept hard; the dots go through a
         * scale. */
        var sk = Math.min(1, window.devicePixelRatio || 1);
        // the canvas in steps of 16 cells, so it is not resized every frame
        var bw = Math.ceil(wc / 16) * 16, bh = Math.ceil(hc / 16) * 16, resized = false;
        if (bw > o.bw || bh > o.bh || bw * 2 < o.bw || bh * 2 < o.bh || sk !== o.sk) {
            o.bw = bw; o.bh = bh; o.sk = sk;
            o.canvas.width = Math.max(1, Math.round(bw * Q * dpr * sk)); o.canvas.height = Math.max(1, Math.round(bh * Q * dpr * sk));
            o.canvas.style.width = bw * Q + 'px'; o.canvas.style.height = bh * Q + 'px';
            resized = true;
        }
        // its top-left: cell (cx0, cy0), in the section's px
        var tx = cx0 * Q - this.docX, ty = cy0 * Q - this.docY;
        if (tx !== o.x || ty !== o.y) { o.canvas.style.transform = 'translate(' + tx + 'px,' + ty + 'px)'; o.x = tx; o.y = ty; }
        // …in document px, and in window device px (the dots are the window's)
        var ox = cx0 * Q, oy = cy0 * Q;
        var vx = Math.round((ox - this.sx) * dpr), vy = Math.round((oy - this.sy) * dpr);
        var H = o.bh * Q * dpr;                         // its height in drawing units
        var dots = this.plain ? null : coreDots(fieldAt(waveNow(now), dpr), g, ox, oy, dpr, vx, vy, H, o.bw * Q * dpr);
        var key = cx0 + ',' + cy0 + ',' + vx + ',' + vy + (dots ? '|' + dots.key : '');
        if (!resized && g === o.g && key === o.key) return;
        o.g = g; o.key = key;
        ctx.clearRect(0, 0, o.canvas.width, o.canvas.height);
        var pic = cellPicture(g, this.scheme, this.paper ? BLUE_GROUND : WHITE_GROUND, this.halo);
        var sw = Math.min(wc, pic.w - (cx0 - g.x0)), sh = Math.min(hc, pic.h - (cy0 - g.y0));
        if (sw > 0 && sh > 0) {
            ctx.imageSmoothingEnabled = false;
            ctx.drawImage(pic.canvas, cx0 - g.x0, cy0 - g.y0, sw, sh, 0, 0, sw * Q * dpr * sk, sh * Q * dpr * sk);
        }
        if (dots) {
            ctx.fillStyle = this.paper ? BLUE_DOT : WHITE_DOT;
            if (sk !== 1) ctx.setTransform(sk, 0, 0, sk, 0, 0);
            ctx.fill(dots.path);
            if (sk !== 1) ctx.setTransform(1, 0, 0, 1, 0, 0);
        }
        o.drawn = true;
    };

    /* ── THE LOADING SCREEN ──────────────────────────────────────────────────
     * While the site comes in, the loading screen (assets/loader/) covers it
     * with layers, one of them the site's own white ground: its paper and its
     * dot field. The goo belongs on that layer too, exactly as on the page
     * under it — the SAME goo, from the same trail, drawn a second time: over
     * the whole window, into an element of the loading screen's that covers
     * the window and stands still in it. The trail runs on under the cover all
     * the while, so the goo the site shows when the cover has gone is the one
     * that was on the layer: one animation, carried on.
     *
     * window.FC_SPOT_MIRROR(host, copies) starts it and hands back { stop }.
     * `copies`: the loading screen's own type that turns inside the goo as the
     * page's copies do (its white copy of the wordmark) — each clipped to the
     * goo's core every frame, and to nothing out of its reach. Drawn by a GPU
     * goo layer of its own while the page's goo is on the GPU, else in 2D the
     * way a section draws its share (Panel.paint). */
    var mirrors = [];
    function Mirror(host, copies) {
        this.host = host;
        this.layer = undefined;     // its GPU goo layer: made on first use (null: none to be had)
        this.flat = null;           // its 2D share: a stand-in panel, the window for its box
        this.copies = [];
        for (var i = 0; copies && i < copies.length; i++) {
            if (copies[i]) this.copies.push({ el: copies[i], x: 0, y: 0, w: 0, h: 0, pad: 16, clip: null });
        }
        this.vw = -1; this.vh = -1;
    }
    /* Where the copies are in the window (they stand still in it), and how far
       their ink reaches past their boxes — read outside the frame (see
       MEASURING): when it starts, and when the window changes size. */
    Mirror.prototype.measure = function (vw, vh) {
        this.vw = vw; this.vh = vh;
        for (var i = 0; i < this.copies.length; i++) {
            var c = this.copies[i], r = c.el.getBoundingClientRect();
            c.x = r.left; c.y = r.top; c.w = r.width; c.h = r.height;
            c.pad = 16 + 0.1 * (parseFloat(getComputedStyle(c.el).fontSize) || 16);
        }
    };
    Mirror.prototype.frame = function (g, now, sx, sy, vw, vh, dpr) {
        var sk = Math.min(1, window.devicePixelRatio || 1);
        var o = { sx: sx, sy: sy, vw: vw, vh: vh, dpr: dpr, sk: sk };
        if (this.layer === undefined && GPU) this.layer = gooLayer(this.host);
        if (GPU && this.layer && !this.layer.dead()) {
            if (this.flat && this.flat.goo && this.flat.goo.drawn) this.paint2d(null, now, sx, sy, vw, vh, dpr);
            this.layer.draw(g, g ? fieldAt(waveNow(now), dpr) : null, o);
        } else {
            if (this.layer && this.layer.drawn()) this.layer.draw(null, null, o);
            this.paint2d(g, now, sx, sy, vw, vh, dpr);
        }
        // the copies: in the core's shape where it reaches them, else nothing
        for (var k = 0; k < this.copies.length; k++) {
            var c = this.copies[k];
            var clip = g ? clipFor(g, c.x + sx, c.y + sy, c.w, c.h, c.pad) : null;
            var v = clip || 'inset(50%)';
            if (v !== c.clip) { c.el.style.clipPath = v; c.clip = v; }
        }
    };
    /* The 2D share: a stand-in panel whose box is the window (in document
       px), painted as a section paints its own (see Panel.paint). With the GPU
       drawing the page's goo, the rings are worked out there and not here, so
       only the core and its dots come out this way — that only when this
       mirror could not have a GPU layer of its own. */
    // the stand-in panel, made (and put in the host) once
    Mirror.prototype.flatPanel = function () {
        var p = this.flat;
        if (p) return p;
        p = this.flat = Object.create(Panel.prototype);
        p.scheme = 'paper'; p.paper = true; p.plain = false; p.halo = HALO.paper;
        p.goo = null; p.w = 0; p.h = 0; p.dpr = 0;
        var wrap = p.coreWrap = document.createElement('div');
        wrap.className = 'fc-spot-core';
        wrap.setAttribute('aria-hidden', 'true');
        wrap.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;overflow:hidden;pointer-events:none';
        this.host.appendChild(wrap);
        return p;
    };
    Mirror.prototype.paint2d = function (g, now, sx, sy, vw, vh, dpr) {
        var p = this.flat;
        if (!p) {
            if (!g) return;
            p = this.flatPanel();
        }
        p.doc = { left: sx, top: sy, width: vw, height: vh };
        p.sx = sx; p.sy = sy;
        p.docX = Math.round(sx * dpr) / dpr; p.docY = Math.round(sy * dpr) / dpr;
        if (!p.goo || vw !== p.w || vh !== p.h || dpr !== p.dpr) p.size(vw, vh, dpr, vh);
        if (g || p.goo.drawn) p.paint(g, null, now);
    };
    // anything on it still to be cleared away (the loop runs on until it is)
    Mirror.prototype.busy = function () {
        return !!((this.layer && this.layer.drawn()) || (this.flat && this.flat.goo && this.flat.goo.drawn));
    };
    /* Done: the GPU slot given back, the 2D picture emptied, the copies cut to
       nothing — all left where they are (nothing is taken out of the page in
       the middle of the loading screen's swipe). */
    Mirror.prototype.stop = function () {
        if (this.layer) this.layer.destroy();
        this.layer = null;
        if (this.flat && this.flat.goo) {
            this.flat.goo.canvas.width = 0; this.flat.goo.canvas.height = 0;
            this.flat.goo.drawn = false;
        }
        for (var i = 0; i < this.copies.length; i++) this.copies[i].el.style.clipPath = 'inset(50%)';
    };

    /* ── what is the pointer on? ─────────────────────────────────────────── */

    // is (x, y) on the LETTERS of this element — not the empty end of its line?
    var range = document.createRange();
    function onText(host, x, y) {
        for (var c = host.firstElementChild; c; c = c.nextElementSibling) {
            range.selectNodeContents(c);
            var rs = range.getClientRects();
            for (var i = 0; i < rs.length; i++) {
                var r = rs[i];
                if (x >= r.left && x <= r.right && y >= r.top && y <= r.bottom) return true;
            }
        }
        return false;
    }

    /* What is under the pointer: the element the browser found (`under`, from
       the pointer's own event, when nothing has moved since — asking again with
       elementFromPoint is a second hit test of the whole page), and what that
       lights. */
    function probe(under) {
        return hitOf(under || document.elementFromPoint(ptr.cx, ptr.cy));
    }
    function hitOf(el) {
        var section = el && el.closest ? el.closest('[data-fc-spotlight]') : null;
        if (!section) return null;
        var hit = { name: null, photo: null, online: null, hov: second ? second.hoverChain(el, section) : [] };
        if (section.getAttribute('data-fc-spotlight') === 'blue') {
            var nm = el.closest('.fc-spk-name');
            if (nm && onText(nm, ptr.cx, ptr.cy)) hit.name = nm;
            // the [ONLINE] badge hugs its own words (width: fit-content)
            var ol = el.closest('.fc-spk-online');
            if (ol) hit.online = ol;
            // a portrait: only on an OPAQUE pixel of it, not the air round it
            var ph = el.closest('.fc-spk-photo');
            if (ph) {
                for (var c = ph.firstElementChild; c; c = c.nextElementSibling) {
                    if (c.classList.contains('fc-spk-shot')) {
                        if (onPicture(c, ptr.cx, ptr.cy)) hit.photo = ph;
                        break;
                    }
                }
            }
        }
        return hit;
    }

    /* State is written as data-* ATTRIBUTES, never classes. Tailwind's browser
     * build watches every class on the page and recompiles its whole stylesheet
     * the first time it sees a new one — a full-page restyle, felt as a stall on
     * the first hover and the first click. */
    var lit = { name: null, photo: null, online: null }, hovMarked = [];
    function apply(hit) {
        ['name', 'photo', 'online'].forEach(function (k) {
            var now = hit ? hit[k] : null;
            if (lit[k] === now) return;
            if (lit[k]) lit[k].removeAttribute('data-fc-on');
            if (now) now.setAttribute('data-fc-on', '');
            lit[k] = now;
        });
        var list = hit ? hit.hov : [];
        var same = list.length === hovMarked.length;
        for (var i = 0; same && i < list.length; i++) same = list[i] === hovMarked[i];
        if (same) return;
        /* Only what changed: the pointer moving from a photo to the card round
           it keeps the card, the row and the section lit — and every rule
           written for a lit row restyles all of the row when the row's mark is
           taken off and put back (in the twin, its whole row). */
        for (i = 0; i < hovMarked.length; i++) if (list.indexOf(hovMarked[i]) < 0) hovMarked[i].removeAttribute('data-fc-hov');
        for (i = 0; i < list.length; i++) if (hovMarked.indexOf(list[i]) < 0) list[i].setAttribute('data-fc-hov', '');
        hovMarked = list;
    }

    /* ── THE SECOND LAYER ───────────────────────────────────────────────────
     *
     * What the goo shows inside its core — the type white, the small print
     * lavender, the photos in colour with their white ring, the second logos —
     * is ONE TWIN of every lit section, made once and kept in step with it (see
     * mirror), styled the inside way: the parts that turn are marked
     * .fc-spot-dup, and assets/site.css gives them the inside's colours.
     *
     * It is shown through the core the way a game lays a second render of its
     * scene over the first through a mask — by layers that are only ever drawn
     * into or moved, never restyled (see LIGHT):
     *
     *   cut      over the page: opaque black on the core, clear elsewhere
     *   window   over that, blended `screen`, holding
     *     ground   the blue, with the field's dots in blue, fixed to the window
     *              as the page background's are
     *     twin     the lit sections' twin, moved so it lies exactly on them
     *     keep     opaque black everywhere but the core
     *
     * screen(page · 0, inside) = inside on the core; screen(page, 0) = page
     * elsewhere. The masks are 0 or 1 a pixel, drawn at the screen's own
     * resolution with the scaling kept hard, so it is exact. The window and its
     * canvases are the size of the goo's core, not the page's — a blend the size
     * of the page was a pass over the whole screen every frame — and they stand
     * on the page, so they scroll with the type exactly. Each frame the GPU draws
     * the masks from the core's cells (a byte a cell) and the ground from the
     * field; only when the core leaves the window — 96px of room each way, sizes
     * in steps of 128px — is the window moved, by three transforms.
     *
     * The masks are drawn only over the lit sections (`lit`), so the panels in
     * front of the field and the hero's blue side are never touched; the hero's
     * strips draw their own inside (assets/hero.js) and stay over all of it.
     * With no core the layers are out of the picture (opacity 0).
     *
     * Without a GPU (a machine drawing in software) the three canvases are drawn
     * in 2D instead: the same layers, the same blend. */
    var CUT_Z = 10, LIT_MAX = 8;
    var LAYER_CSS = 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0;max-width:none;max-height:none;'
        + 'display:block;pointer-events:none;opacity:0;will-change:transform,opacity;';
    var FILL_CSS = 'position:absolute;left:0;top:0;width:100%;height:100%;margin:0;padding:0;border:0;max-width:none;max-height:none;'
        + 'display:block;pointer-events:none;';
    function div(cls, css) {
        var el = document.createElement('div');
        if (cls) el.className = cls;
        el.setAttribute('aria-hidden', 'true');
        el.style.cssText = css;
        return el;
    }

    // the cut (keep = 0) and the keep (keep = 1), over one triangle (TRI_VS)
    var MASK_FS = '#version 300 es\n'
        + 'precision highp float; precision highp int;\n'
        + 'uniform highp sampler2D cells;\n'                      // R8: the goo's class a cell (1 the core)
        + 'uniform vec2 size, origin, k;\n'                       // the canvas in its px; its top-left on the page; CSS px a canvas px
        + 'uniform vec4 gbox;\n'                                  // the cells' first cell (x, y), and how many across, down
        + 'uniform float q;\n'
        + 'uniform vec4 lit[' + LIT_MAX + '];\n'                  // the lit sections, page CSS px: x0, y0, x1, y1
        + 'uniform int nLit, keep;\n'
        + 'out vec4 o;\n'
        + 'void main() {\n'
        + '  vec2 p = vec2(floor(gl_FragCoord.x), size.y - 1.0 - floor(gl_FragCoord.y));\n'
        + '  vec2 d = origin + (p + 0.5) * k;\n'                   // the pixel\'s middle on the page
        + '  bool on = false;\n'
        + '  for (int i = 0; i < ' + LIT_MAX + '; i++) {\n'
        + '    if (i >= nLit) break;\n'
        + '    vec4 r = lit[i];\n'
        + '    if (d.x >= r.x && d.x < r.z && d.y >= r.y && d.y < r.w) { on = true; break; }\n'
        + '  }\n'
        + '  if (on) {\n'
        + '    vec2 t = floor(d / q) - gbox.xy;\n'
        + '    on = t.x >= 0.0 && t.y >= 0.0 && t.x < gbox.z && t.y < gbox.w\n'
        + '      && int(texelFetch(cells, ivec2(t), 0).r * 255.0 + 0.5) == 1;\n'
        + '  }\n'
        + '  if (on == (keep == 1)) discard;\n'
        + '  o = vec4(0.0, 0.0, 0.0, 1.0);\n'
        + '}\n';
    var MASK_U = ['cells', 'size', 'origin', 'k', 'gbox', 'q', 'lit', 'nLit', 'keep'];
    // the ground: the blue, and the field's dots in blue, all over the canvas (as gooLayer draws them in the core)
    var GROUND_FS = '#version 300 es\n'
        + 'precision highp float; precision highp int;\n'
        + 'uniform highp sampler2D field;\n'                      // RGBA32F: row 0 per column (x, flat, sin, cos), row 1 per row (y, sin, cos)
        + 'uniform highp sampler2D cells;\n'                      // R8: the goo's class a cell (1 the core)
        + 'uniform vec2 size, win, origin, k;\n'                  // canvas px; its top-left in window units, and on the page; CSS px a canvas px
        + 'uniform vec4 gbox;\n'                                  // the cells' first cell (x, y), and how many across, down
        + 'uniform float sk, dpr, pitch, colM, rowM, amp3, hd, q;\n'
        + 'uniform int nc, nr;\n'
        + 'uniform vec4 cGround, cDot;\n'                         // premultiplied
        + 'out vec4 o;\n'
        + 'float ov(float a0, float a1, float b0, float b1) { return max(0.0, min(a1, b1) - max(a0, b0)); }\n'
        + 'float bar(vec4 r, vec2 a, vec2 b) {\n'                 // r: canvas px; a, b: window units
        + '  vec2 A = (a - win) * sk, B = (b - win) * sk;\n'
        + '  return ov(r.x, r.z, A.x, B.x) * ov(r.y, r.w, A.y, B.y);\n'
        + '}\n'
        + 'void main() {\n'
        + '  vec2 p = vec2(floor(gl_FragCoord.x), size.y - 1.0 - floor(gl_FragCoord.y));\n'
        // only on the core: the rest of the window is under the keep
        + '  vec2 t = floor((origin + (p + 0.5) * k) / q) - gbox.xy;\n'
        + '  if (t.x < 0.0 || t.y < 0.0 || t.x >= gbox.z || t.y >= gbox.w\n'
        + '      || int(texelFetch(cells, ivec2(t), 0).r * 255.0 + 0.5) != 1) discard;\n'
        + '  vec4 r = vec4(p, p + 1.0);\n'
        + '  float cov = 0.0;\n'
        + '  if (nc > 0 && nr > 0) {\n'
        + '    vec2 c = (r.xy + r.zw) * 0.5 / sk + win;\n'
        + '    int ci = int(clamp(floor((c.x - colM) / pitch + 0.5), 0.0, float(nc - 1)));\n'
        + '    vec4 cl = texelFetch(field, ivec2(ci, 0), 0);\n'
        + '    float reach = 40.0 * dpr, u = dpr;\n'
        + '    int j0 = int(max(0.0, floor((c.y - rowM - reach) / pitch)));\n'
        + '    int j1 = int(min(float(nr - 1), ceil((c.y - rowM + reach) / pitch)));\n'
        + '    for (int j = j0; j <= j1; j++) {\n'
        + '      vec4 rw = texelFetch(field, ivec2(j, 1), 0);\n'
        + '      float dy = cl.y + amp3 * (cl.z * rw.z + cl.w * rw.y);\n'
        + '      vec2 tl = vec2(cl.x - hd, rw.x + floor(dy * u + 0.5) - hd);\n'
        + '      cov += bar(r, tl + vec2(u, 0.0), tl + vec2(5.0 * u, u))\n'
        + '           + bar(r, tl + vec2(0.0, u), tl + vec2(6.0 * u, 5.0 * u))\n'
        + '           + bar(r, tl + vec2(u, 5.0 * u), tl + vec2(5.0 * u, 6.0 * u));\n'
        + '    }\n'
        + '  }\n'
        + '  float c1 = min(cov, 1.0);\n'
        + '  o = cGround * (1.0 - c1) + cDot * c1;\n'
        + '}\n';
    var GROUND_U = ['field', 'cells', 'size', 'win', 'origin', 'k', 'gbox', 'sk', 'dpr', 'pitch', 'colM', 'rowM', 'amp3', 'hd', 'q', 'nc', 'nr', 'cGround', 'cDot'];

    /* One canvas of the second layer, drawn by the GPU with the fragment shader
       `fs` over one triangle — or null where there is no GPU to be had. */
    function glLayer(fs, names) {
        if (window.FC_SOFTWARE) return null;
        var cv = document.createElement('canvas'), gl = null;
        try {
            gl = cv.getContext('webgl2', {
                alpha: true, premultipliedAlpha: true, antialias: false, depth: false, stencil: false,
                preserveDrawingBuffer: false, failIfMajorPerformanceCaveat: true
            });
        } catch (e) { gl = null; }
        if (!gl) return null;
        var L = { canvas: cv, gl: gl, U: {}, prog: null, vao: null, tex: null, tw: 0, th: 0, g: null, fkey: '', fw: 0, lost: false, failed: false };
        var linking = null;
        // its program started (see link); the rest once it is built (setup)
        function build() { linking = link(gl, [[TRI_VS, fs]]); L.prog = null; L.failed = false; }
        function ready() {
            if (L.prog) return true;
            if (L.failed || !linking) return false;
            var r = linking.ready();
            if (r === null) return null;
            if (!r) { L.failed = true; return false; }
            setup(linking.progs[0]);
            return true;
        }
        function setup(p) {
            L.prog = p;
            names.forEach(function (n) { L.U[n] = gl.getUniformLocation(p, n); });
            L.vao = triangle(gl);
            L.tex = gl.createTexture();
            gl.bindTexture(gl.TEXTURE_2D, L.tex);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
            L.tw = L.th = 0; L.g = null; L.fkey = ''; L.fw = 0; L.ctex = null;
            gl.disable(gl.BLEND);
        }
        build();
        if (ready() === false) { var x = gl.getExtension('WEBGL_lose_context'); if (x) x.loseContext(); return null; }
        // a lost context (a GPU reset) draws nothing until it is back and built again
        cv.addEventListener('webglcontextlost', function (e) { e.preventDefault(); L.lost = true; });
        cv.addEventListener('webglcontextrestored', function () { build(); L.lost = false; });
        // can it draw now? (not with its context lost, nor while its program builds)
        L.ok = function () { return !L.lost && !gl.isContextLost() && ready() === true; };
        L.begin = function () {
            gl.bindVertexArray(L.vao);
            gl.useProgram(L.prog);
            gl.viewport(0, 0, cv.width, cv.height);
            gl.disable(gl.SCISSOR_TEST);
            gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT);
            gl.activeTexture(gl.TEXTURE0);
            gl.bindTexture(gl.TEXTURE_2D, L.tex);
        };
        /* the mask from the goo g over the window w, black on the core (keep 0)
           or off it (keep 1), on the lit sections `lit` (n of them) */
        L.mask = function (g, keep, w, lit, n) {
            L.begin();
            if (g !== L.g) {
                // the core's cells, a byte a cell, at the texture's corner (grown, never shrunk)
                if (g.w > L.tw || g.h > L.th) {
                    L.tw = Math.max(g.w, Math.ceil(L.tw * 1.25)); L.th = Math.max(g.h, Math.ceil(L.th * 1.25));
                    gl.texImage2D(gl.TEXTURE_2D, 0, gl.R8, L.tw, L.th, 0, gl.RED, gl.UNSIGNED_BYTE, null);
                }
                gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);
                gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, g.w, g.h, gl.RED, gl.UNSIGNED_BYTE, g.cls, 0);
                L.g = g;
            }
            gl.uniform1i(L.U.cells, 0);
            gl.uniform2f(L.U.size, cv.width, cv.height);
            gl.uniform2f(L.U.origin, w.x, w.y);
            gl.uniform2f(L.U.k, w.w / cv.width, w.h / cv.height);
            gl.uniform4f(L.U.gbox, g.x0, g.y0, g.w, g.h);
            gl.uniform1f(L.U.q, Q);
            gl.uniform4fv(L.U.lit, lit);
            gl.uniform1i(L.U.nLit, n);
            gl.uniform1i(L.U.keep, keep);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        };
        // the whole canvas black at alpha a (see Second.prime)
        L.fill = function (a) {
            gl.viewport(0, 0, cv.width, cv.height);
            gl.disable(gl.SCISSOR_TEST);
            gl.clearColor(0, 0, 0, a); gl.clear(gl.COLOR_BUFFER_BIT);
        };
        // the ground over the window w for the field f, the view o
        var fieldData = null;
        L.ground = function (f, w, o, g) {
            L.begin();
            var nc = f.cols.length, nr = f.rows.length;
            // the core's cells, on a unit of their own (the field is on 0)
            gl.activeTexture(gl.TEXTURE1);
            if (!L.ctex) {
                L.ctex = gl.createTexture(); L.ctw = L.cth = 0; L.cg = null;
                gl.bindTexture(gl.TEXTURE_2D, L.ctex);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
                gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
            } else gl.bindTexture(gl.TEXTURE_2D, L.ctex);
            if (g !== L.cg) {
                if (g.w > L.ctw || g.h > L.cth) {
                    L.ctw = Math.max(g.w, Math.ceil(L.ctw * 1.25)); L.cth = Math.max(g.h, Math.ceil(L.cth * 1.25));
                    gl.texImage2D(gl.TEXTURE_2D, 0, gl.R8, L.ctw, L.cth, 0, gl.RED, gl.UNSIGNED_BYTE, null);
                }
                gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);
                gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, g.w, g.h, gl.RED, gl.UNSIGNED_BYTE, g.cls, 0);
                L.cg = g;
            }
            gl.uniform1i(L.U.cells, 1);
            gl.uniform2f(L.U.origin, w.x, w.y);
            gl.uniform2f(L.U.k, w.w / cv.width, w.h / cv.height);
            gl.uniform4f(L.U.gbox, g.x0, g.y0, g.w, g.h);
            gl.uniform1f(L.U.q, Q);
            gl.activeTexture(gl.TEXTURE0);
            var fkey = f.now + ',' + f.dpr + ',' + f.w + ',' + f.h;
            if (fkey !== L.fkey) {
                var n = Math.max(nc, nr, 1), i, k2;
                if (!fieldData || fieldData.length < n * 8) fieldData = new Float32Array(n * 8);
                for (i = 0; i < nc; i++) { k2 = 4 * i; fieldData[k2] = f.cols[i]; fieldData[k2 + 1] = f.flat[i]; fieldData[k2 + 2] = f.cS[i]; fieldData[k2 + 3] = f.cC[i]; }
                for (i = 0; i < nr; i++) { k2 = 4 * (n + i); fieldData[k2] = f.rows[i]; fieldData[k2 + 1] = f.rowSin[i]; fieldData[k2 + 2] = f.rowCos[i]; fieldData[k2 + 3] = 0; }
                if (n !== L.fw) { gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA32F, n, 2, 0, gl.RGBA, gl.FLOAT, fieldData, 0); L.fw = n; }
                else gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, n, 2, gl.RGBA, gl.FLOAT, fieldData, 0);
                L.fkey = fkey;
            }
            gl.uniform1i(L.U.field, 0);
            gl.uniform2f(L.U.size, cv.width, cv.height);
            gl.uniform2f(L.U.win, Math.round((w.x - o.sx) * o.dpr), Math.round((w.y - o.sy) * o.dpr));
            // canvas px a window unit (the canvas is at the screen's own resolution, the field's units are dpr a CSS px)
            gl.uniform1f(L.U.sk, cv.width / (w.w * o.dpr)); gl.uniform1f(L.U.dpr, o.dpr);
            gl.uniform1f(L.U.pitch, PITCH * o.dpr);
            gl.uniform1f(L.U.colM, nc ? f.cols[0] : 0); gl.uniform1f(L.U.rowM, nr ? f.rows[0] : 0);
            gl.uniform1f(L.U.amp3, AMP_3); gl.uniform1f(L.U.hd, Math.round(DOT * o.dpr / 2));
            gl.uniform1i(L.U.nc, nc); gl.uniform1i(L.U.nr, nr);
            gl.uniform4fv(L.U.cGround, GROUND_PM); gl.uniform4fv(L.U.cDot, DOT_PM);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        };
        return L;
    }
    function premul(css) { var c = rgbaOf(css), a = c[3] / 255; return [c[0] / 255 * a, c[1] / 255 * a, c[2] / 255 * a, a]; }
    var GROUND_PM = premul(BLUE_GROUND), DOT_PM = premul(BLUE_DOT);

    /* The same canvas drawn in 2D, for a machine drawing in software. */
    function flatLayer() {
        var cv = document.createElement('canvas'), ctx = cv.getContext('2d');
        if (!ctx) return null;
        var L = { canvas: cv, ok: function () { return true; } };
        L.fill = function (a) {
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.clearRect(0, 0, cv.width, cv.height);
            ctx.fillStyle = 'rgba(0,0,0,' + a + ')'; ctx.fillRect(0, 0, cv.width, cv.height);
        };
        L.mask = function (g, keep, w, lit, n) {
            var kx = cv.width / w.w, ky = cv.height / w.h, rs = rectsOf(g, 1), i, j;
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.clearRect(0, 0, cv.width, cv.height);
            ctx.fillStyle = '#000';
            if (keep) ctx.fillRect(0, 0, cv.width, cv.height);
            for (i = 0; i < rs.length; i++) for (j = 0; j < n; j++) {
                var x0 = Math.max(rs[i][0] * Q, lit[4 * j]), y0 = Math.max(rs[i][1] * Q, lit[4 * j + 1]);
                var x1 = Math.min(rs[i][2] * Q, lit[4 * j + 2]), y1 = Math.min(rs[i][3] * Q, lit[4 * j + 3]);
                if (x1 <= x0 || y1 <= y0) continue;
                var a = Math.round((x0 - w.x) * kx), b = Math.round((y0 - w.y) * ky);
                var c = Math.round((x1 - w.x) * kx) - a, d = Math.round((y1 - w.y) * ky) - b;
                if (keep) ctx.clearRect(a, b, c, d); else ctx.fillRect(a, b, c, d);
            }
        };
        L.ground = function (f, w, o) {
            var u = o.dpr, half = Math.round(DOT * u / 2), s = DOT * u, sk = cv.width / (w.w * u);
            var vx = Math.round((w.x - o.sx) * u), vy = Math.round((w.y - o.sy) * u);
            var W = cv.width / sk, H = cv.height / sk, reach = (AMP_1 + AMP_2 + AMP_3) * u + s, path = new Path2D();
            for (var j = 0; j < f.rows.length; j++) {
                var yr = f.rows[j] - vy;
                if (yr < -reach || yr > H + reach) continue;
                var sb = f.rowSin[j], cb = f.rowCos[j];
                for (var i = 0; i < f.cols.length; i++) {
                    var xr = f.cols[i] - vx;
                    if (xr + s < 0 || xr - s > W) continue;
                    var x = xr - half, y = yr + Math.round((f.flat[i] + AMP_3 * (f.cS[i] * cb + f.cC[i] * sb)) * u) - half;
                    path.rect(x + u, y, u * 4, u); path.rect(x, y + u, u * 6, u * 4); path.rect(x + u, y + u * 5, u * 4, u);
                }
            }
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.fillStyle = BLUE_GROUND; ctx.fillRect(0, 0, cv.width, cv.height);
            ctx.setTransform(sk, 0, 0, sk, 0, 0);
            ctx.fillStyle = BLUE_DOT; ctx.fill(path);
        };
        return L;
    }

    /* A picture of the twin is fetched only once the page's own has been: the
       twin asks for nothing the page has not asked for yet (the photos further
       down are fetched as the page comes to them), and then gets it from the
       browser's cache — a logo's second version just after its first. */
    function lateSrc(o, t, src, set) {
        function show() {
            if (set) t.setAttribute('srcset', set); else t.removeAttribute('srcset');
            t.setAttribute('src', src);
        }
        if (o.complete && o.naturalWidth) { show(); return; }
        t.removeAttribute('srcset'); t.removeAttribute('src');
        o.addEventListener('load', show, { once: true });
    }

    function Second(sections) {
        // the lit sections, outermost only
        this.sections = [].filter.call(sections, function (s) {
            return s.getAttribute('data-fc-spotlight') === 'paper'
                && !(s.parentElement && s.parentElement.closest('[data-fc-spotlight]'));
        });
        this.map = new WeakMap();       // a node of the page → its node in the twin
        this.twins = [];                // { sec, twin, place, edge }
        this.boxes = [];                // the lit sections on the page, CSS px: [x0, y0, x1, y1] each (see layout)
        this.lit = new Float32Array(4 * LIT_MAX);
        this.nLit = 0;
        this.ox = 0; this.oy = 0;       // the layers' corner on the page
        this.win = null;                // where the window is: { x, y, w, h } on the page, and what it was sized for
        this.shown = false;
        this.maskG = null; this.groundKey = '';
        this.resync = [];
        /* HOW IT IS SHOWN depends on the browser's compositor (see THE SECOND
           LAYER): in Firefox through ONE clip-path a frame — its compositor
           draws a clip cheaply, and the canvases and the blend cost it a frame
           in three on this page (measured, Firefox 145, 90Hz) — everywhere else
           through the canvases and the blend, which leave the page's layers
           untouched (a clip-path written a frame had Chromium lay out all of the
           page's layers again, every frame — measured). ?fc-goo=clip / blend
           on the address picks one to try. */
        var pick = /[?&]fc-goo=(clip|blend)(?:&|$)/.exec(location.search);
        this.clip = pick ? pick[1] === 'clip' : /\bFirefox\//.test(navigator.userAgent);
        this.clipKey = '';
        this.pending = this.sections.slice();   // sections whose twin is still to be made (see grow)
        this.check = [];                        // turned parts still to be asked about their style (see classify)
        this.build();
    }

    Second.prototype.build = function () {
        var self = this, d = document;
        // its three canvases are made one an idle moment (see make, grow)
        this.flat = !!window.FC_SOFTWARE;
        if (this.clip) {
            /* The clip: the twin over the page with only its turned parts to be
               seen (assets/site.css, .is-clip), on the goo's own blue and dots
               (the rings' canvas under the page), cut to the core. */
            this.toMake = [];
            this.cutL = this.keepL = this.groundL = null;
            this.origin = div('fc-goo-origin', 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0;pointer-events:none;visibility:hidden');
            this.root = div('fc-goo-world is-clip', 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0;'
                + 'pointer-events:none;z-index:' + (CUT_Z + 1) + ';clip-path:path("M0 0h0v0z")');
            this.root.setAttribute('inert', '');
            this.hold = div('', 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0');
            this.root.appendChild(this.hold);
            d.body.appendChild(this.origin);
            d.body.appendChild(this.root);
            d.documentElement.setAttribute('data-fc-goo-world', '');
            d.addEventListener('scroll', function (e) {
                var t = e.target;
                if (!t || t.nodeType !== 1) return;
                var tw = self.map.get(t);
                if (!tw) return;
                if (tw.scrollLeft !== t.scrollLeft) tw.scrollLeft = t.scrollLeft;
                if (tw.scrollTop !== t.scrollTop) tw.scrollTop = t.scrollTop;
            }, { capture: true, passive: true });
            window.FC_TWIN_SYNC = function (el) { if (el) self.sync(el); };
            return;
        }
        this.toMake = ['cut', 'keep', 'ground'];
        this.cutL = this.keepL = this.groundL = null;
        // the corner everything is placed from (see layout)
        this.origin = div('fc-goo-origin', 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0;pointer-events:none;visibility:hidden');
        var root = this.root = div('fc-goo-world', LAYER_CSS + 'z-index:' + (CUT_Z + 1) + ';overflow:hidden;isolation:isolate;mix-blend-mode:screen');
        root.setAttribute('inert', '');
        this.hold = div('', 'position:absolute;left:0;top:0;width:0;height:0;margin:0;padding:0;border:0;will-change:transform');
        root.appendChild(this.hold);
        d.body.appendChild(this.origin);
        d.body.appendChild(root);
        // the strips over all of it (they draw their own inside): see site.css
        d.documentElement.setAttribute('data-fc-goo-world', '');

        // a row that scrolls (News) takes its twin with it
        d.addEventListener('scroll', function (e) {
            var t = e.target;
            if (!t || t.nodeType !== 1) return;
            var tw = self.map.get(t);
            if (!tw) return;
            if (tw.scrollLeft !== t.scrollLeft) tw.scrollLeft = t.scrollLeft;
            if (tw.scrollTop !== t.scrollTop) tw.scrollTop = t.scrollTop;
        }, { capture: true, passive: true });

        // the belts' scripts tell the twin when they move a clock by hand
        window.FC_TWIN_SYNC = function (el) { if (el) self.sync(el); };
    };

    /* THE TWIN IS MADE A SECTION AT A TIME, in the page's idle moments while it
       loads (see init) — not all at once, which was a stall of its own while the
       loading screen watched for smooth frames, and it waited on it. Returns how
       many are left; when none are, every animation in it is set on the page's
       clocks once it has its style (see settle). */
    /* One of its canvases made — on the GPU, else in 2D, all three the same
       kind — and put in its place: the cut over the page, the ground under the
       twin, the keep over it. A WebGL context is slow to make (a tenth of a
       second and more, measured), so one an idle moment. */
    Second.prototype.make = function (kind) {
        var ground = kind === 'ground';
        var L = this.flat ? flatLayer() : glLayer(ground ? GROUND_FS : MASK_FS, ground ? GROUND_U : MASK_U);
        if (!L && !this.flat) {
            // no GPU after all: all three in 2D, from the start
            this.flat = true;
            ['cutL', 'keepL', 'groundL'].forEach(function (k) {
                var o = this[k];
                if (!o) return;
                if (o.gl) { var x = o.gl.getExtension('WEBGL_lose_context'); if (x) x.loseContext(); }
                if (o.canvas.parentNode) o.canvas.parentNode.removeChild(o.canvas);
                this[k] = null;
            }, this);
            this.cut = null;
            this.toMake = ['cut', 'keep', 'ground'];
            return;
        }
        if (!L) throw new Error('no canvas for the second layer');
        var cv = L.canvas;
        if (kind === 'cut') {
            cv.className = 'fc-goo-cut';
            cv.setAttribute('aria-hidden', 'true');
            cv.style.cssText = LAYER_CSS + 'z-index:' + CUT_Z + ';image-rendering:crisp-edges;image-rendering:pixelated';
            document.body.insertBefore(cv, this.root);
            this.cutL = L; this.cut = cv;
        } else if (kind === 'keep') {
            cv.style.cssText = FILL_CSS + 'image-rendering:crisp-edges;image-rendering:pixelated';
            this.root.appendChild(cv);
            this.keepL = L;
        } else {
            cv.style.cssText = FILL_CSS;
            this.root.insertBefore(cv, this.hold);
            this.groundL = L;
        }
    };

    Second.prototype.grow = function () {
        if (this.toMake.length) { this.make(this.toMake.shift()); return this.toMake.length + this.pending.length; }
        var sec = this.pending.shift();
        if (sec) this.twin(sec);
        if (!this.pending.length) this.resync = this.sections.slice();
        return this.pending.length;
    };

    /* Everything the layers draw with, used once now, hidden (and under the
       loading screen where there is one): a GPU program is only really built
       on its first draw, and left to the goo's first frame on the page that
       was a frame held back as the site was shown. o: the view, as frame's. */
    // are its three canvases' programs built? (see link)
    Second.prototype.ready = function () {
        if (this.clip) return true;
        return !this.toMake.length && !!this.cutL && this.cutL.ok() && this.keepL.ok() && this.groundL.ok();
    };
    Second.prototype.warm = function (o) {
        if (this.clip) return;
        if (!this.ready()) return;
        var g = { x0: 0, y0: 0, w: 1, h: 1, cls: new Uint8Array([1]), core: [0, 0, 1, 1] };
        this.place(o.sx, o.sy, o.sx + 1, o.sy + 1, o);
        this.cutL.mask(g, 0, this.win, this.lit, 0);
        this.keepL.mask(g, 1, this.win, this.lit, 0);
        this.groundL.ground(fieldAt(waveNow(performance.now()), o.dpr), this.win, o, g);
        this.maskG = null; this.groundKey = '';
    };

    /* One section's twin: a deep copy, inside a chain of its ancestors that
       take no room (display: contents) — so every rule that names an ancestor
       still matches, and every inherited value is inherited — placed where
       the section is (see layout). */
    Second.prototype.twin = function (sec) {
        var d = document, chain = [], n = sec.parentElement, outer = null, inner = null;
        while (n && n !== d.body && n !== d.documentElement) { chain.unshift(n); n = n.parentElement; }
        for (var i = 0; i < chain.length; i++) {
            var g = chain[i].cloneNode(false);
            g.removeAttribute('id');
            g.style.setProperty('display', 'contents', 'important');
            if (inner) inner.appendChild(g); else outer = g;
            inner = g;
        }
        var tw = this.copy(sec, sec);
        (inner || this.hold).appendChild(tw);
        if (outer) this.hold.appendChild(outer);
        var rec = { sec: sec, twin: tw, place: null, edge: null };
        this.twins.push(rec);
        this.pin(rec);
        var self = this;
        new MutationObserver(function (recs) { self.mirror(recs, sec, rec); })
            .observe(sec, { subtree: true, childList: true, attributes: true, characterData: true });
    };

    /* A deep copy of a node of the page, every node of it paired with its
       original, and dressed: what cannot be copied (a canvas, a frame, a
       video) left as an empty box of the same size; no ids; its pictures
       fetched once the page's own are (see lateSrc); and the parts that turn
       inside the goo marked .fc-spot-dup — the inside's rules — with a logo's
       second version put in. Nothing here reads the page's style: what needs
       it is asked after the next frame, all at once (see classify) — copying
       the cards a row adds while the page loads, a read for each forced the
       browser to work out the whole page's style again, card after card. */
    Second.prototype.copy = function (orig, sec) {
        var tw = orig.cloneNode(true), map = this.map;
        var a = document.createTreeWalker(orig, 5), b = document.createTreeWalker(tw, 5);     // elements and text
        var pairs = [];
        for (var x = a.currentNode, y = b.currentNode; x && y; x = a.nextNode(), y = b.nextNode()) pairs.push(x, y);
        var top = tw;
        for (var i = 0; i < pairs.length; i += 2) {
            var o = pairs[i], t = pairs[i + 1];
            map.set(o, t);
            if (o.nodeType !== 1) continue;
            var tag = o.tagName;
            if (tag === 'CANVAS' || tag === 'IFRAME' || tag === 'VIDEO' || tag === 'OBJECT' || tag === 'EMBED') {
                var stub = document.createElement('div');
                if (o.getAttribute('class')) stub.setAttribute('class', o.getAttribute('class'));
                if (o.getAttribute('style')) stub.setAttribute('style', o.getAttribute('style'));
                if (t.parentNode) t.parentNode.replaceChild(stub, t);
                if (t === top) top = stub;
                map.set(o, stub);
                continue;
            }
            if (t.hasAttribute('id')) t.removeAttribute('id');
            if (o.matches(TARGETS) && eligible(o, sec)) {
                t.__fcExtra = ' fc-spot-dup';
                t.setAttribute('class', (o.getAttribute('class') || '') + ' fc-spot-dup');
                this.check.push(o, t, sec);
            }
            if (tag === 'IMG') {
                t.removeAttribute('loading');
                if (o.hasAttribute('data-fc-in-src') && o.closest(TARGETS)) {
                    t.setAttribute('alt', '');
                    t.__fcIn = true;
                    if (this.clip) t.style.backgroundColor = BLUE_GROUND;
                    lateSrc(o, t, o.getAttribute('data-fc-in-src'), o.getAttribute('data-fc-in-srcset'));
                } else if (o.getAttribute('src')) lateSrc(o, t, o.getAttribute('src'), o.getAttribute('srcset'));
            }
        }
        return top;
    };

    /* A twin section's place over its original, on top of its own styles —
       and the original's padding and borders, so its contents land where the
       original's do whatever rules match it differently there (a rule for the
       section as a :last-child matches its twin, the only child of its chain). */
    Second.prototype.pin = function (rec) {
        var s = rec.twin.style, p = rec.place, e = rec.edge;
        s.setProperty('position', 'absolute', 'important');
        s.setProperty('margin', '0', 'important');
        s.setProperty('min-height', '0', 'important');
        s.setProperty('max-height', 'none', 'important');
        s.setProperty('max-width', 'none', 'important');
        s.setProperty('box-sizing', 'border-box', 'important');
        s.setProperty('transform', 'none', 'important');
        if (!p) return;
        s.setProperty('left', p.x + 'px', 'important');
        s.setProperty('top', p.y + 'px', 'important');
        s.setProperty('width', p.w + 'px', 'important');
        s.setProperty('height', p.h + 'px', 'important');
        if (e) {
            var sides = ['top', 'right', 'bottom', 'left'];
            for (var i = 0; i < 4; i++) {
                s.setProperty('padding-' + sides[i], e[i] + 'px', 'important');
                s.setProperty('border-' + sides[i] + '-width', e[4 + i] + 'px', 'important');
            }
        }
    };

    /* What changed on the page, done to the twin. */
    Second.prototype.mirror = function (recs, sec, rec) {
        var map = this.map;
        for (var i = 0; i < recs.length; i++) {
            var r = recs[i], t = map.get(r.target);
            if (!t) continue;
            if (r.type === 'characterData') {
                if (t.data !== r.target.data) t.data = r.target.data;
            } else if (r.type === 'attributes') {
                this.attr(r.target, t, r.attributeName, sec, rec);
            } else {
                for (var k = 0; k < r.removedNodes.length; k++) {
                    var gone = map.get(r.removedNodes[k]);
                    if (gone && gone.parentNode) gone.parentNode.removeChild(gone);
                }
                for (k = 0; k < r.addedNodes.length; k++) {
                    var add = r.addedNodes[k];
                    if (add.parentNode !== r.target) continue;           // moved on since
                    var have = map.get(add);
                    if (have && have.parentNode === t) continue;
                    var c = this.copy(add, sec);
                    // before the twin of the first sibling after it that has one
                    var next = add.nextSibling, nt = null;
                    while (next) { nt = map.get(next); if (nt && nt.parentNode === t) break; nt = null; next = next.nextSibling; }
                    if (nt) t.insertBefore(c, nt); else t.appendChild(c);
                }
                if (this.resync.indexOf(sec) < 0) this.resync.push(sec);
            }
        }
    };
    Second.prototype.attr = function (o, t, name, sec, rec) {
        if (name === 'id' || name === 'loading' || name === 'data-fc-hov') return;
        if (t.__fcIn && (name === 'src' || name === 'srcset' || name === 'sizes' || name === 'alt')) return;
        var v = o.getAttribute(name);
        if (name === 'class' && v !== null) v += t.__fcExtra || '';
        if (v === null) { if (t.hasAttribute(name)) t.removeAttribute(name); }
        else if (t.getAttribute(name) !== v) t.setAttribute(name, v);
        if (o === sec && name === 'style') this.pin(rec);
        // a state that may start, stop or hold an animation: its clocks again
        if ((name === 'class' || name === 'data-fc-away') && o.querySelector && (o.matches(RAILS) || o.querySelector(RAILS))
            && this.resync.indexOf(sec) < 0) this.resync.push(sec);
    };

    /* The twin's animations on the page's clocks: every CSS animation under
       `el`, its pseudo-elements' too, paired with its twin's by element,
       pseudo-element and name — the same time, the same play state, the same
       rate. Asked when something sets a clock by hand (FC_TWIN_SYNC from the
       belts' scripts) and after a change that can start or hold one; never per
       frame on its own. */
    function pseudoOf(a) { return (a.effect && a.effect.pseudoElement) || ''; }
    Second.prototype.sync = function (el) {
        if (!el.getAnimations) return;
        var tel = this.map.get(el);
        if (!tel || !tel.getAnimations) return;
        var mine = tel.getAnimations({ subtree: true }), byKey = new Map(), i, a, b, key;
        for (i = 0; i < mine.length; i++) {
            b = mine[i];
            if (typeof b.animationName !== 'string') continue;
            key = b.animationName + '|' + pseudoOf(b);
            var tt = b.effect && b.effect.target;
            if (!tt) continue;
            var list = byKey.get(tt);
            if (!list) { list = {}; byKey.set(tt, list); }
            (list[key] || (list[key] = [])).push(b);
        }
        var theirs = el.getAnimations({ subtree: true });
        for (i = 0; i < theirs.length; i++) {
            a = theirs[i];
            if (typeof a.animationName !== 'string') continue;
            var tgt = a.effect && a.effect.target, twinT = tgt && this.map.get(tgt);
            var found = twinT && byKey.get(twinT);
            var cand = found && found[a.animationName + '|' + pseudoOf(a)];
            if (!cand || !cand.length) continue;
            b = cand.shift();
            if (b.playbackRate !== a.playbackRate) b.playbackRate = a.playbackRate;
            if (a.playState === 'paused') {
                if (b.playState !== 'paused') b.pause();
                if (b.currentTime !== a.currentTime) b.currentTime = a.currentTime;
            } else if (a.playState === 'running') {
                if (b.playState !== 'running') b.play();
                if (a.startTime != null) { if (b.startTime !== a.startTime) b.startTime = a.startTime; }
                else if (b.currentTime !== a.currentTime) b.currentTime = a.currentTime;
            }
        }
    };

    /* Where the twin goes and where the lit sections are — read just after a
       frame (see MEASURING), written only when something moved. */
    Second.prototype.layout = function (sx, sy) {
        var ob = this.origin.getBoundingClientRect();
        var ox = ob.left + sx, oy = ob.top + sy, i;               // the layers' corner on the page
        if (ox !== this.ox || oy !== this.oy) { this.ox = ox; this.oy = oy; this.win = null; }
        this.boxes.length = 0;
        for (i = 0; i < this.twins.length; i++) {
            var rec = this.twins[i], sec = rec.sec, r = sec.getBoundingClientRect();
            var p = { x: r.left + sx - ox, y: r.top + sy - oy, w: r.width, h: r.height };
            var cs = getComputedStyle(sec);
            var e = [cs.paddingTop, cs.paddingRight, cs.paddingBottom, cs.paddingLeft,
                     cs.borderTopWidth, cs.borderRightWidth, cs.borderBottomWidth, cs.borderLeftWidth].map(px);
            var q = rec.place, ee = rec.edge, same = !!ee;
            for (var k = 0; same && k < 8; k++) same = ee[k] === e[k];
            if (!q || q.x !== p.x || q.y !== p.y || q.w !== p.w || q.h !== p.h || !same) { rec.place = p; rec.edge = e; this.pin(rec); }
            if (r.width > 0 && r.height > 0) this.boxes.push([r.left + sx, r.top + sy, r.right + sx, r.bottom + sy]);
        }
        this.maskG = null;                  // drawn afresh on the next frame
    };
    // the animations to set on the page's clocks again — just after a frame,
    // when style is settled and asking for them costs nothing
    Second.prototype.settle = function () {
        if (!this.resync.length) return;
        var list = this.resync;
        this.resync = [];
        for (var i = 0; i < list.length; i++) this.sync(list[i]);
    };

    /* What could not be told without the page's style, asked just after a
       frame (see MEASURING) for the parts marked since — all the reading first,
       then the changes: a part on a fill of its own (a card) stays as it is on
       the page, and one with a paper fill of its own turns blue. */
    Second.prototype.classify = function () {
        var q = this.check;
        if (!q.length) return;
        this.check = [];
        var out = [], i;
        for (i = 0; i < q.length; i += 3) {
            var o = q[i], t = q[i + 1], sec = q[i + 2];
            if (!o.isConnected) continue;
            var extra = underFill(o, sec) ? ''
                : ' fc-spot-dup' + (o.tagName !== 'IMG' && isPaperish(getComputedStyle(o).backgroundColor) ? ' fc-spot-solid' : '');
            if (extra !== t.__fcExtra) out.push(o, t, extra);
        }
        for (i = 0; i < out.length; i += 3) {
            out[i + 1].__fcExtra = out[i + 2];
            out[i + 1].setAttribute('class', (out[i].getAttribute('class') || '') + out[i + 2]);
        }
    };

    // the element under the pointer and its ancestors in the section, in the
    // twin: what :hover lights there, lit in the twin as [data-fc-hov]
    Second.prototype.hoverChain = function (el, section) {
        var out = [];
        for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
            var t = this.map.get(n);
            if (t) out.push(t);
            if (n === section) break;
        }
        return out;
    };

    /* The frame: the goo g (null: none to show) in the view o
       { sx, sy, vw, vh, dpr, sk } for the field f. */
    /* THE GOO'S BODY — its head and its tail, and a head's width round them —
       in page px: where the second layer is shown. Not every drop flung across
       the window: a rain of them (a fast hand, a fast scroll) made the window
       the whole screen, three canvases and a blend redrawn all over it every
       frame (and in Firefox the clip's box). The drops keep their blue and
       their dots, from the rings' canvas. */
    function bodyBox() {
        var tr = trail, h = tr.head, x0 = h.x, y0 = h.y, x1 = h.x, y1 = h.y, m = R_HEAD + 2 * Q;
        for (var t = 0; t < TAIL; t++) {
            var n = tr.tail[t];
            if (n.x < x0) x0 = n.x; if (n.y < y0) y0 = n.y; if (n.x > x1) x1 = n.x; if (n.y > y1) y1 = n.y;
        }
        return [x0 - m, y0 - m, x1 + m, y1 + m];
    }
    Second.prototype.frame = function (g, f, o) {
        if (this.clip) { this.clipFrame(g); return; }
        if (!this.ready()) { this.show(false); return; }
        var c = g && g.core[2] > g.core[0] ? g.core : null;
        // the core's box on the page, cut to the view (and a little round it)
        // and to the lit sections it crosses
        var lx0 = Infinity, ly0 = Infinity, lx1 = -Infinity, ly1 = -Infinity, n = 0, i;
        if (c) {
            var M = 24, body = bodyBox();
            var x0 = Math.max(c[0] * Q, o.sx - M, body[0]), x1 = Math.min(c[2] * Q, o.sx + o.vw + M, body[2]);
            var y0 = Math.max(c[1] * Q, o.sy - M, body[1]), y1 = Math.min(c[3] * Q, o.sy + o.vh + M, body[3]);
            for (i = 0; i < this.boxes.length; i++) {
                var b = this.boxes[i];
                var a0 = Math.max(x0, b[0]), a1 = Math.min(x1, b[2]), b0 = Math.max(y0, b[1]), b1 = Math.min(y1, b[3]);
                if (a1 <= a0 || b1 <= b0) continue;
                lx0 = Math.min(lx0, a0); lx1 = Math.max(lx1, a1); ly0 = Math.min(ly0, b0); ly1 = Math.max(ly1, b1);
            }
        }
        if (!(lx1 > lx0 && ly1 > ly0)) { this.show(false); return; }
        var moved = this.place(lx0, ly0, lx1, ly1, o);
        var w = this.win;
        // the lit sections over the window, for the masks
        if (moved || this.maskG === null) {
            n = 0;
            for (i = 0; i < this.boxes.length && n < LIT_MAX; i++) {
                var bb = this.boxes[i];
                if (bb[2] <= w.x || bb[0] >= w.x + w.w || bb[3] <= w.y || bb[1] >= w.y + w.h) continue;
                this.lit[4 * n] = bb[0]; this.lit[4 * n + 1] = bb[1]; this.lit[4 * n + 2] = bb[2]; this.lit[4 * n + 3] = bb[3];
                n++;
            }
            this.nLit = n;
        }
        if (!this.cutL.ok() || !this.keepL.ok() || !this.groundL.ok()) { this.show(false); this.maskG = null; this.groundKey = ''; return; }
        if (moved || g !== this.maskG) {
            this.cutL.mask(g, 0, w, this.lit, this.nLit);
            this.keepL.mask(g, 1, w, this.lit, this.nLit);
            this.maskG = g;
        }
        // the ground: when the window moved, the page did under it, or the field
        var key = f.now + ',' + f.dpr + ',' + f.w + ',' + f.h + ',' + Math.round((w.x - o.sx) * o.dpr) + ',' + Math.round((w.y - o.sy) * o.dpr);
        if (moved || key !== this.groundKey || g !== this.groundG) { this.groundL.ground(f, w, o, g); this.groundKey = key; this.groundG = g; }
        this.show(true);
    };
    /* The clip's frame: the core's rectangles as one path, in the layers' own
       px — written only when the goo changed; with no core, an empty path
       (nothing of the twin is then drawn at all). */
    Second.prototype.clipFrame = function (g) {
        var p = '';
        if (g && g.core[2] > g.core[0]) {
            var rs = rectsOf(g, 1), ox = this.ox, oy = this.oy;
            // only round the goo's body (see bodyBox), in cells
            var body = bodyBox(), b0 = Math.floor(body[0] / Q), b1 = Math.floor(body[1] / Q), b2 = Math.ceil(body[2] / Q), b3 = Math.ceil(body[3] / Q);
            for (var i = 0; i < rs.length; i++) {
                var R = rs[i];
                if (R[2] <= b0 || R[0] >= b2 || R[3] <= b1 || R[1] >= b3) continue;
                p += 'M' + (R[0] * Q - ox) + ' ' + (R[1] * Q - oy) + 'h' + (R[2] - R[0]) * Q + 'v' + (R[3] - R[1]) * Q + 'h' + (R[0] - R[2]) * Q + 'z';
            }
        }
        var v = 'path("' + (p || 'M0 0h0v0z') + '")';
        if (v !== this.clipKey) { this.clipKey = v; this.root.style.clipPath = v; }
        this.shown = !!p;
    };

    /* The window over the core's box [x0, x1) × [y0, y1), page CSS px: left
       where it is while the box is inside it, else moved — and sized afresh,
       in steps, only when the box has outgrown it or shrunk far inside it. Its
       corner on whole device pixels, so the masks fall on the screen's own. */
    Second.prototype.place = function (x0, y0, x1, y1, o) {
        var SLACK = 96, STEP_PX = 128, w = this.win, R = window.devicePixelRatio || 1;
        var same = !!w && w.dpr === o.dpr && w.sk === o.sk && w.R === R;
        if (same && x0 >= w.x && x1 <= w.x + w.w && y0 >= w.y && y1 <= w.y + w.h) return false;
        var W = Math.ceil((x1 - x0 + 2 * SLACK) / STEP_PX) * STEP_PX;
        var H = Math.ceil((y1 - y0 + 2 * SLACK) / STEP_PX) * STEP_PX;
        if (same && w.w >= W && w.h >= H && w.w <= W + 2 * STEP_PX && w.h <= H + 2 * STEP_PX) { W = w.w; H = w.h; }
        var tx = Math.round(((x0 + x1) / 2 - W / 2 - this.ox) * R) / R;
        var ty = Math.round(((y0 + y1) / 2 - H / 2 - this.oy) * R) / R;
        var resized = !same || W !== w.w || H !== w.h;
        this.win = { x: this.ox + tx, y: this.oy + ty, w: W, h: H, dpr: o.dpr, sk: o.sk, R: R };
        var t = 'translate(' + tx + 'px,' + ty + 'px)';
        this.cut.style.transform = t;
        this.root.style.transform = t;
        this.hold.style.transform = 'translate(' + (-tx) + 'px,' + (-ty) + 'px)';
        if (resized) {
            // all three at the screen's own pixels
            var mw = Math.max(1, Math.round(W * R)), mh = Math.max(1, Math.round(H * R));
            this.cutL.canvas.width = mw; this.cutL.canvas.height = mh;
            this.keepL.canvas.width = mw; this.keepL.canvas.height = mh;
            this.groundL.canvas.width = mw; this.groundL.canvas.height = mh;
            this.cut.style.width = W + 'px'; this.cut.style.height = H + 'px';
            this.root.style.width = W + 'px'; this.root.style.height = H + 'px';
        }
        return true;
    };
    /* DRAWN ONCE BEHIND THE COVER. While the loading screen takes the page
       round behind its cover (assets/loader/boot.js, tour — drawing every part
       of the page once, so none of it is drawn for the first time in front of
       anyone), the second layer is drawn too: the window over the whole view,
       following the page, the twin in it under a keep that is all but black —
       screen(page, 1/255 of the twin) is the page — so its pictures, its type
       and the blend itself are set up there. Left to the reveal, the twin under
       the goo was drawn for the first time as the swipe and the confetti
       began: frames of 100ms and more (measured). o: the view, as frame's. */
    Second.prototype.prime = function (o) {
        if (this.clip) return;
        var R = window.devicePixelRatio || 1;
        if (!this.priming) {
            this.priming = true;
            // the keep one pixel, stretched over the window (see FILL_CSS), all but black: never opaque, so
            // the browser does not take the twin under it for hidden and skip drawing it
            this.keepL.canvas.width = 1; this.keepL.canvas.height = 1;
            this.keepL.fill(254 / 255);
            this.cut.style.opacity = '0';
            this.root.style.opacity = '1';
            this.primeKey = '';
        }
        var tx = Math.round((o.sx - this.ox) * R) / R, ty = Math.round((o.sy - this.oy) * R) / R;
        var key = tx + ',' + ty + ',' + o.vw + ',' + o.vh;
        if (key === this.primeKey) return;
        this.primeKey = key;
        this.root.style.width = o.vw + 'px'; this.root.style.height = o.vh + 'px';
        this.root.style.transform = 'translate(' + tx + 'px,' + ty + 'px)';
        this.hold.style.transform = 'translate(' + (-tx) + 'px,' + (-ty) + 'px)';
    };
    // …and back to the goo: everything placed and drawn afresh on the next frame
    Second.prototype.unprime = function () {
        if (!this.priming) return;
        this.priming = false;
        this.root.style.opacity = '0';
        this.shown = false; this.win = null; this.maskG = null; this.groundKey = '';
    };
    Second.prototype.show = function (on) {
        if (on === this.shown || !(this.cut || this.clip)) return;
        this.shown = on;
        if (this.cut) this.cut.style.opacity = on ? '1' : '0';
        this.root.style.opacity = on ? '1' : '0';
    };
    // taken out again (it could not be made)
    Second.prototype.remove = function () {
        [this.origin, this.cut, this.root].forEach(function (el) { if (el && el.parentNode) el.parentNode.removeChild(el); });
        document.documentElement.removeAttribute('data-fc-goo-world');
        if (window.FC_TWIN_SYNC) window.FC_TWIN_SYNC = null;
    };
    /* ── wiring ──────────────────────────────────────────────────────────── */

    var second = null;          // the second layer, once it is made (see THE SECOND LAYER)

    /* Under the loading screen nothing of the page can be seen until its layers
       start to sweep (assets/loader/boot.js: fcLoader.revealing): the page's goo
       and second layer are left out until then — the loading screen draws the
       goo on its own white layer meanwhile (THE LOADING SCREEN). */
    function covered() {
        var L = window.fcLoader;
        return !!(L && L.state === 'loading' && !L.revealing);
    }
    /* …and while it does the page's heavy first work behind its cover, the goo
       is not shown on it at all: the browser's main thread is busy with that
       work for up to a second at a time (the globe, the scripts starting —
       measured), and no script on the page can move a goo through it. It
       comes in, grown from the pointer, once that work is done (boot.js:
       fcLoader.calm, as it waits for the frames to come on time). */
    function calm() {
        var L = window.fcLoader;
        return !L || L.state !== 'loading' || !!L.calm || !!L.revealing;
    }

    function init() {
        ringDefs();
        var w;
        /* ONE GROUND, WHITE. The landing page's paper, the one dot field
         * (assets/wave-bg.js) and the trail under all of it: every section
         * the field shows through is lit the paper way — the hero's paper
         * panel, Speakers, Communities, News, Sponsors, the footer. Not a
         * section with a paper ground of its own (bg-paper: Manifesto,
         * Schedule, Venue, Get Involved, FAQ): a white panel in FRONT of the
         * field and the trail, which run on behind it. Nor the hero's blue
         * panel, the title's side. That is the landing page; a standalone page
         * says so in its markup, on whatever the field shows through there
         * (data-fc-spotlight="paper": /speakers/ and /communities/, and the
         * strip of field under every standalone page's content, .fc-page-rest). */
        if (document.body.classList.contains('fc-landing') || document.querySelector('.fc-hero')) {
            var paper = document.querySelectorAll('main section[id], footer.fc-section-dots, .fc-hero-paper');
            for (w = 0; w < paper.length; w++) {
                var sec = paper[w];
                if (sec.hasAttribute('data-fc-spotlight') || sec.classList.contains('fc-hero')
                    || sec.classList.contains('bg-paper')) continue;
                sec.setAttribute('data-fc-spotlight', 'paper');
            }
        }
        var sections = document.querySelectorAll('[data-fc-spotlight]');
        if (!sections.length) return;

        /* A screen with no hover — a phone, a tablet — gets the blue panels'
         * dots and nothing else: no trail, no second layer, nothing listening
         * to a pointer it does not have. */
        var canHover = !window.matchMedia || window.matchMedia('(any-hover: hover)').matches;

        var idle = window.requestIdleCallback
            ? function (f) { window.requestIdleCallback(f, { timeout: 150 }); }
            : function (f) { setTimeout(f, 30); };
        if (canHover) {
            idle(buildHoverSheet);
            window.addEventListener('load', function () {
                buildHoverSheet();
                // the Tailwind browser build writes its rules after it has seen
                // the page, which can be after load — one more look a moment later
                setTimeout(buildHoverSheet, 1500);
            });
        }

        /* Trying a highlight colour without editing the stylesheet: add
         * ?fc-hi=55FFFF (any six-digit hex) to the page's address. */
        var hi = /[?&]fc-hi=#?([0-9a-f]{6})(?:&|$)/i.exec(location.search);
        if (hi) document.documentElement.style.setProperty('--fc-blue-hi', '#' + hi[1]);
        // the funding figure's wave is an SVG with its colour baked in: redraw
        // it in whatever the highlight is
        var hiNow = getComputedStyle(document.documentElement).getPropertyValue('--fc-blue-hi').trim();
        if (canHover && /^#[0-9a-f]{6}$/i.test(hiNow)) {
            var wave = document.createElement('style');
            wave.id = 'fc-spot-wave';
            wave.textContent = '[data-fc-spotlight="paper"] .fc-spot-dup .fc-fund-digits{background-image:'
                + 'url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'120\' height=\'24\' viewBox=\'0 0 120 24\' preserveAspectRatio=\'none\'%3E%3Cpath d=\'M0 12 Q15 2 30 12 T60 12 T90 12 T120 12 V24 H0 Z\' fill=\'%23'
                + hiNow.slice(1) + '\'/%3E%3C/svg%3E"),linear-gradient(' + hiNow + ',' + hiNow + '),linear-gradient(#8CA3FF,#8CA3FF)}';
            document.head.appendChild(wave);
        }

        /* ONE GPU layer for the whole page's rings, where there is a GPU and
           every lit section is the paper scheme (on the landing page they all
           are); else each section draws its own share in 2D. */
        var allPaper = [].every.call(sections, function (s) { return s.getAttribute('data-fc-spotlight') === 'paper'; });
        GOO = canHover && allPaper ? gooLayer() : null;
        GPU = !!GOO;
        var panels = [];
        for (var i = 0; i < sections.length; i++) panels.push(new Panel(sections[i]));

        /* THE SECOND LAYER, made from the start, under the loading screen where
           there is one — and the loading screen waits for it (window.fcWarming,
           assets/loader/boot.js), so none of its first work is left for the
           moment the site is shown: its layers now, its twin a section at a time
           in the page's idle moments, then every program it draws with used
           once, hidden. Where it cannot be made, the goo is still drawn, with
           the page's own type on it. */
        if (canHover && allPaper) {
            var secondDone;
            (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) { secondDone = r; }));
            var dropSecond = function (err) {
                if (window.console) console.warn('spotlight-dots: second layer', err);
                try { if (second) second.remove(); } catch (e) {}
                second = null;
                secondDone();
            };
            var grow = function () {
                idle(function () {
                    if (!second) {
                        // its layers first (three GPU canvases), in an idle moment of their own
                        try { second = new Second(sections); } catch (err) { dropSecond(err); return; }
                        grow(); return;
                    }
                    try {
                        if (second.grow()) { grow(); return; }
                        boxesDirty = true; afterFrame();
                        /* laid out by the next frame; then, once its programs are built
                           (asked once a frame, see link — two seconds at most), each
                           used once, hidden */
                        var asked = 0;
                        requestAnimationFrame(function wait() {
                            if (second && !second.ready() && ++asked < 180) { requestAnimationFrame(wait); return; }
                            try {
                                var o = { sx: scroll.x, sy: scroll.y, vw: win.w, vh: win.h,
                                    dpr: Math.max(1, Math.min(2, Math.round(window.devicePixelRatio || 1))),
                                    sk: Math.min(1, window.devicePixelRatio || 1) };
                                if (second) second.warm(o);
                                // the page's own goo layer too (under the loading screen)
                                if (GOO && !GOO.drawn()) { var lo = 0, hi = 0;
                                    for (var k = 0; k < panels.length; k++) if (panels[k].doc) { lo = Math.min(lo, panels[k].doc.top); hi = Math.max(hi, panels[k].doc.top + panels[k].doc.height); }
                                    o.top0 = lo; o.bottom = Math.max(hi, scroll.y + win.h); warmLayer(GOO, o); }
                            } catch (e) {}
                            secondDone();
                        });
                    } catch (err) { dropSecond(err); }
                });
            };
            grow();
        }

        /* What the frame works from — all of it read where reading is cheap
         * (see MEASURING): the scroll position as the scroll event reports it
         * (that runs before the page's animations have touched anything), the
         * window's size on a resize, and the rest just after a frame is drawn. */
        var scroll = { x: window.scrollX || 0, y: window.scrollY || 0 };
        var win = { w: 0, h: 0 };
        function readWindow() {
            win.w = document.documentElement.clientWidth || window.innerWidth;
            win.h = window.innerHeight;
            inner.w = window.innerWidth; inner.h = window.innerHeight;
        }
        readWindow();
        var boxesDirty = true, hit = null;
        var probeAt = 0, probeSeq = -1, probeSy = null, probeSx = null, boxesAt = 0;

        function measure() {
            measureQueued = false;
            var sx = window.scrollX || 0, sy = window.scrollY || 0, now = performance.now(), k;
            scroll.x = sx; scroll.y = sy;
            // the sections' boxes: when something may have moved them, and once
            // a second whatever happens
            if (boxesDirty || now - boxesAt > 1000) {
                for (k = 0; k < panels.length; k++) panels[k].measureBox(sx, sy);
                if (second) second.layout(sx, sy);
                boxesDirty = false; boxesAt = now;
            }
            if (second) { second.classify(); second.settle(); }
            // the loading screen's copies, when the window changed size
            for (k = 0; k < mirrors.length; k++) {
                if (mirrors[k].vw !== win.w || mirrors[k].vh !== win.h) mirrors[k].measure(win.w, win.h);
            }
            if (!canHover) return;
            if (!ptr.on) {
                if (hit !== null) { hit = null; apply(null); }
                probeDue = true;
                return;
            }
            /* What is under the pointer — the pointer's own moves light it as
             * they come (see the pointer's events); here, the page moving under
             * a still pointer: a scroll, or a belt sliding (a few times a second). */
            if (probeDue || sy !== probeSy || sx !== probeSx || (ptr.seq === probeSeq && now - probeAt > 200)) {
                var under = ptr.seq !== probeSeq && ptr.el && ptr.el.isConnected && ptr.elSy === sy && ptr.elSx === sx ? ptr.el : null;
                hit = probe(under); apply(hit);
                probeDue = false; probeSeq = ptr.seq; probeSy = sy; probeSx = sx; probeAt = now;
            }
        }
        // a task right after the frame is drawn
        var measureQueued = false, channel = window.MessageChannel ? new MessageChannel() : null;
        if (channel) channel.port1.onmessage = measure;
        function afterFrame() {
            if (measureQueued) return;
            measureQueued = true;
            if (channel) channel.port2.postMessage(0); else setTimeout(measure, 0);
        }

        /* THE LOOP SLEEPS when there is nothing to do — no pointer, the goo all
         * gone, no blue ground on screen — and anything that could give it
         * something to do wakes it. */
        var running = false;
        function wake() {
            if (running) return;
            running = true;
            requestAnimationFrame(frame);
        }

        // the loading screen's white layer (see THE LOADING SCREEN)
        window.FC_SPOT_MIRROR = function (host, copies) {
            if (!host || !canHover) return null;
            var m = new Mirror(host, copies);
            /* Everything it draws on, made and put in the host NOW, while the
               loading screen is still (it calls this as it builds its layers):
               not in the middle of a frame — the GPU layer builds shaders — and
               not in the middle of the swipe, where a node added to the page
               has the Tailwind runtime scan the whole of it. The canvases are
               0 × 0 until they are first drawn on. */
            if (GOO) m.layer = gooLayer(host);
            if (m.layer) {
                host.appendChild(m.layer.canvas);
                warmLayer(m.layer, { sx: scroll.x, sy: scroll.y, vw: win.w, vh: win.h,
                    dpr: Math.max(1, Math.min(2, Math.round(window.devicePixelRatio || 1))), sk: Math.min(1, window.devicePixelRatio || 1) });
            }
            else m.flatPanel().size(win.w, win.h, Math.max(1, Math.min(2, Math.round(window.devicePixelRatio || 1))), win.h);
            m.measure(win.w, win.h);
            mirrors.push(m);
            wake();
            return {
                stop: function () {
                    var at = mirrors.indexOf(m);
                    if (at < 0) return;
                    mirrors.splice(at, 1);
                    m.stop();
                }
            };
        };

        /* The pointer is tracked on the WHOLE document, not just the panels: the
         * goo follows it everywhere and each lit section shows what reaches it.
         * Capture phase, because the belts stop pointer events propagating. Touch
         * is ignored — this is a hover effect. */
        if (canHover) {
            var took = function (e) {
                var list = e.getCoalescedEvents ? e.getCoalescedEvents() : null;
                if (list && list.length) for (var k = 0; k < list.length; k++) sample(list[k].timeStamp, list[k].clientX, list[k].clientY);
                else sample(e.timeStamp, e.clientX, e.clientY);
                ptr.cx = e.clientX; ptr.cy = e.clientY; ptr.t = e.timeStamp; ptr.on = true; ptr.seq++;
            };
            document.addEventListener('pointermove', function (e) {
                if (e.pointerType === 'touch') { ptr.on = false; return; }
                took(e);
                // what it is over (not while something holds the pointer: then
                // the event goes to the holder, wherever the pointer is)
                var t = e.target;
                ptr.el = t && t.nodeType === 1 && !(t.hasPointerCapture && t.hasPointerCapture(e.pointerId)) ? t : null;
                ptr.elSx = scroll.x; ptr.elSy = scroll.y;
                /* …lit in the twin NOW, in the same frame as the page's own
                   :hover: the browser has found the element already. */
                if (ptr.el && second) {
                    hit = hitOf(ptr.el); apply(hit);
                    probeDue = false; probeSeq = ptr.seq; probeSy = scroll.y; probeSx = scroll.x; probeAt = performance.now();
                }
                wake();
            }, { passive: true, capture: true });
            document.addEventListener('pointerdown', function (e) {
                if (e.pointerType === 'touch' || e.button !== 0) return;
                took(e);
                burst();
                wake();
            }, { passive: true, capture: true });
            document.addEventListener('mouseout', function (e) {
                if (!e.relatedTarget) { ptr.on = false; afterFrame(); }         // left the window
            }, { passive: true });
            window.addEventListener('blur', function () { ptr.on = false; afterFrame(); });
        }
        window.addEventListener('scroll', function () {
            scroll.x = window.scrollX || 0; scroll.y = window.scrollY || 0;
            wake();
        }, { passive: true });

        function moved() {
            boxesDirty = true;
            afterFrame();
            wake();
        }
        window.addEventListener('resize', function () { readWindow(); moved(); });
        window.addEventListener('load', moved);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(moved);
        // a section changing size, or anything above it changing the page's
        if (window.ResizeObserver) {
            var ro = new ResizeObserver(function () { boxesDirty = true; afterFrame(); });
            ro.observe(document.body);
            for (var ri = 0; ri < panels.length; ri++) ro.observe(panels[ri].section);
        }
        measure();

        // the blue panels' grounds: kept up to date on every frame one is on
        // screen, whatever else the frame does or skips
        function grounds(now, dpr) {
            var f = null, any = false, sy = scroll.y;
            for (var k = 0; k < panels.length; k++) {
                var gr = panels[k].ground, d = panels[k].doc;
                if (!gr) continue;
                var on = !!d && d.top - sy < win.h && d.top + d.height - sy > 0;
                if (on && !f) f = fieldAt(waveNow(now), dpr);
                gr.update(f, on, d ? d.top - sy : 0, d ? d.top + d.height - sy : 0);
                any = any || on;
            }
            return any;
        }

        /* THE GOO OF A FRAME, worked out once a frame by whoever asks first —
           this loop, or the hero's strips (FC_SPOT_ADVANCE), whose callback can
           run before this one: both then draw the same goo in the same frame. */
        var stamp = NaN, lastNow = 0;
        var aimAt = { x: 0, y: 0 }, cview = { x0: 0, y0: 0, x1: 0, y1: 0 }, dview = { x0: 0, y0: 0, x1: 0, y1: 0 };
        function alive() {
            return canHover && (ptr.on || trail.alive > 0 || trail.parts.length > 0 || trail.shocks.length > 0);
        }
        function advance(now) {
            if (now === stamp) return cells;
            stamp = now;
            if (lastNow) { var d = now - lastNow; if (d > 2 && d < 100) frameMs += (d - frameMs) * 0.1; }
            lastNow = now;
            if (alive()) {
                // all of it on the page (see THE TRAIL): the window's view of it, and the pointer on it
                var sx = scroll.x, sy = scroll.y;
                cview.x0 = sx; cview.x1 = sx + win.w; cview.y0 = sy; cview.y1 = sy + win.h;
                aim(now, aimAt);
                simulate(now, aimAt.x + sx, aimAt.y + sy, ptr.on, cview, sx, sy);
                dview.x0 = sx - 60; dview.x1 = sx + win.w + 60; dview.y0 = sy - 60; dview.y1 = sy + win.h + 60;
                cells = fieldCells(dview, 0, 0);
                window.FC_SPOT_HEAD = [trail.head.x - sx, trail.head.y - sy];
            } else {
                cells = null; trail.at = 0;
            }
            // the core, for whatever draws itself lit inside it (the hero's
            // strips, assets/hero.js): cells of Q px, class 1 the core
            window.FC_SPOT_CELLS = cells;
            return cells;
        }
        window.FC_SPOT_ADVANCE = function (now) { return advance(now); };

        var slot = -1, wasCalm = calm();
        function frame(now) {
            // the page background's step for this frame first, whichever of
            // the two scripts' callbacks runs first (see wave-bg.js tick)
            if (window.FC_WAVE_TICK) window.FC_WAVE_TICK(now);
            var dpr = Math.max(1, Math.min(2, Math.round(window.devicePixelRatio || 1)));
            var grounded = grounds(now, dpr);
            /* With no GPU the page keeps one beat, 30 a second, for everything
             * that moves (FC_SLOT, see assets/wave-bg.js): the goo steps on it
             * too, so the frames between have nothing new to composite. */
            var SLOT = window.FC_SLOT;
            if (SLOT) {
                var s = Math.floor(now / SLOT);
                if (s === slot) { requestAnimationFrame(frame); return; }
                slot = s;
            }
            advance(now);
            var sx = scroll.x, sy = scroll.y, vh = win.h, vw = win.w, k;
            var sk = Math.min(1, window.devicePixelRatio || 1);
            // who draws the rings this frame (see GPU)
            GPU = !!GOO && !GOO.dead();
            // the goo's picture (2D) can be as big as the window plus the margins round it
            picture.w = Math.ceil((vw + 120) / Q) + 2 * MARGIN_CELLS + 2;
            picture.h = Math.ceil((vh + 120) / Q) + 2 * MARGIN_CELLS + 2;
            // what the page shows of it: nothing while the loading screen covers it
            var shown = covered() ? null : cells;
            for (k = 0; k < panels.length; k++) panels[k].place(sx, sy, dpr);
            for (k = 0; k < panels.length; k++) panels[k].write(vh, now, dpr, shown);
            var f = shown ? fieldAt(waveNow(now), dpr) : null;
            if (GPU) {
                // the rings for the whole page, over the lit sections' extent
                var lo = Infinity, hi2 = -Infinity;
                for (k = 0; k < panels.length; k++) {
                    var pd = panels[k].doc;
                    if (pd) { lo = Math.min(lo, pd.top); hi2 = Math.max(hi2, pd.top + pd.height); }
                }
                if (lo < hi2) GOO.draw(shown, f, { sx: sx, sy: sy, vw: vw, vh: vh, dpr: dpr, sk: sk, top0: lo, bottom: hi2 });
            }
            // …and again on the loading screen's white layer, while it is up
            var calmNow = calm();
            if (calmNow && !wasCalm && mirrors.length) { trail.alive = 0; trail.placed = false; }
            wasCalm = calmNow;
            for (k = 0; k < mirrors.length; k++) mirrors[k].frame(calmNow ? cells : null, now, sx, sy, vw, vh, dpr);
            // the second layer through the core — or, behind the loading screen while it
            // takes the page round, drawn once all over the view (see Second.prime)
            if (second) {
                var so = { sx: sx, sy: sy, vw: vw, vh: vh, dpr: dpr, sk: sk };
                if (covered() && !calmNow && second.ready()) second.prime(so);
                else { second.unprime(); second.frame(shown, f, so); }
            }

            var busy = alive() || grounded || !!(GOO && GOO.drawn()) || !!(second && (second.shown || second.priming));
            for (k = 0; k < panels.length && !busy; k++) busy = panels[k].shown || !!(panels[k].goo && panels[k].goo.drawn);
            for (k = 0; k < mirrors.length && !busy; k++) busy = mirrors[k].busy();
            if (busy) requestAnimationFrame(frame);
            else { running = false; lastNow = 0; }
            afterFrame();
        }
        wake();
    }


    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
