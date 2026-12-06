/* FOSSCOMM 2026 — the loading screen, run.
 *
 * Printed inline by inc/loader.php straight after the overlay and loader.js, so
 * it starts the moment the overlay exists. The sequence:
 *
 *   1. the logos decode (capped) — the flicker must not start on a blank box;
 *   2. the flicker plays, ending lit;
 *   3. it waits until the page has really loaded — `load`, THEN the fonts (read
 *      after load: before it, `document.fonts.ready` can be an already-settled
 *      promise from before any font was requested), every part's own first
 *      heavy work (window.fcWarming: the strips' pictures, the photos' maps;
 *      the globe drawn whole), two frames, and a short settle for the scripts
 *      that lay out on `load` — and, if he is on, for the mascot's art; all of
 *      it capped, counted from when the page started loading, and buzzing
 *      gently while it waits; then the layers are filled (their copies of the
 *      page, their own graphics made and drawn once), and it waits for the
 *      browser to have caught up with all of it — a run of frames on time —
 *      and until the logo has been steadily lit for the timeline's last hold;
 *   4. the mascot takes the logo's place and plays Opening, and the three layers
 *      sweep away one after another — timed, by default, so that the first
 *      one's edge reaches him the moment Opening ends: the floor goes right
 *      where his animation stops and he drops straight out of its last frame
 *      (or as set in the dashboard; loader.js takeOver());
 *   5. the last layer reveals the site, and finish() takes the overlay away.
 *
 * Anything that throws, anywhere, finishes at once: the worst a broken loading
 * screen may do is get out of the way early. window.fcLoader (from the head
 * script) owns the way out — finish() there is also what its failsafe timer
 * calls — and this file only adds its own cleanup to it.
 */
(function (w, d) {
    'use strict';

    var L = w.fcLoader;
    var root = d.getElementById('fc-loader');

    function removeOverlay() {
        if (root && root.parentNode) root.parentNode.removeChild(root);
    }

    if (!L || L.state !== 'loading' || !root || !w.FCLoader) {
        removeOverlay();
        if (L && L.state === 'loading' && L.finish) L.finish();
        return;
    }

    var cfg = w.FCLoader.readConfig(w.FC_LOADER);
    var ctl = w.FCLoader.create(root, w.FC_LOADER, {});
    var reduced = !!(w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches);

    /* ── No scrolling underneath ────────────────────────────────────────────
     * Never by touching overflow on <html>/<body>: on a desktop with real
     * scrollbars that changes the layout width the belts, the schedule, the dot
     * field and the mascot measure while the page loads, and they would all be
     * one scrollbar off when it came back. The overlay swallows the gestures
     * instead (it is touch-action: none, too), and the keys that scroll. */
    var SCROLL_KEYS = { ' ': 1, Spacebar: 1, PageUp: 1, PageDown: 1, Home: 1, End: 1, ArrowUp: 1, ArrowDown: 1, ArrowLeft: 1, ArrowRight: 1 };
    function stop(e) { if (e.cancelable) e.preventDefault(); }
    function stopKeys(e) {
        if (!SCROLL_KEYS[e.key]) return;
        var t = e.target;
        if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
        e.preventDefault();
    }
    w.addEventListener('wheel', stop, { passive: false });
    w.addEventListener('touchmove', stop, { passive: false });
    w.addEventListener('keydown', stopKeys, true);
    function unguard() {
        w.removeEventListener('wheel', stop, { passive: false });
        w.removeEventListener('touchmove', stop, { passive: false });
        w.removeEventListener('keydown', stopKeys, true);
    }

    // The head script's finish() calls this however the end comes — normally,
    // or from its failsafe timer if this file has died somewhere.
    L.cleanup = function () {
        unguard();
        try { ctl.destroy(); } catch (e) {}
        removeOverlay();
    };

    var done = false;
    function finish() {
        if (done) return;
        done = true;
        if (L.finish) L.finish();
        else { L.cleanup(); L.state = 'done'; d.documentElement.removeAttribute('data-fc-loader'); }
    }
    function fail(err) {
        if (w.console && console.error) console.error('[loader]', err);
        finish();
    }
    function over() { return done || L.state !== 'loading'; }

    // Restored from the back/forward cache: whatever it was doing is moot.
    w.addEventListener('pageshow', function (e) { if (e.persisted) finish(); });

    function sleep(ms) { return new Promise(function (r) { setTimeout(r, Math.max(0, ms)); }); }
    function within(p, ms) { return Promise.race([p, sleep(ms)]); }
    function sinceStart() { return w.performance && performance.now ? performance.now() : 0; }
    function untilCap() { return Math.max(0, cfg.maxWaitMs - sinceStart()); }

    /* The logos are drawn as CSS backgrounds or masks; decoding the same file
       through an Image warms the cache they draw from, so the flicker never
       starts on an empty box. */
    function logosDecoded() {
        var all = ctl.logoUrls().map(function (url) {
            var img = new Image();
            img.src = url;
            if (typeof img.decode === 'function') return img.decode().catch(function () {});
            return new Promise(function (r) { img.onload = img.onerror = r; });
        });
        return within(Promise.all(all), 1500);
    }

    /* The second and third layers carry part of the page before the page itself
       (loader.js, scenes()): the white one the site's own dots, the top bar and
       the wordmark in blue; the last blue one the bar and the wordmark in white
       — and then the site, with both already exactly where they are. Built
       now, while the lit logo is still up and nothing moves. The dots are the
       white layer's own setting; the copies are "build". */
    function buildScenes() {
        var parts = {};
        if (cfg.build) {
            parts.bar = d.querySelector('[data-fc-reveal="bar"]') || d.querySelector('header.fc-bar');
            parts.mark = d.querySelector('[data-fc-reveal="wordmark"]') || d.querySelector('.fc-hero-wordmark');
        }
        try {
            ctl.scenes(parts);
        } catch (err) {
            if (w.console && console.warn) console.warn('[loader] copies of the page skipped', err);
        }
    }

    /* The first layer only moves once the logo is finally, steadily on: lit,
       without a break, for at least the timeline's last hold. Straight after the
       flicker that is already true; after a stutter while the page was loading,
       this waits for the light to have settled again. */
    function steadilyLit() {
        var hold = cfg.steps[cfg.steps.length - 1].ms;
        return sleep(hold - ctl.litFor());
    }

    /* Every picture on the page, fetched AND decoded behind the overlay — the
       point of a loading screen. `load` alone does not cover it: a picture the
       browser was told it could leave for later is not part of `load`, and one
       that is downloaded is still compressed until something paints it, which
       on a phone was a portrait decoding (and the page stuttering) as each row
       came into view. Anything still marked lazy is asked for now, and decode()
       does the unpacking here, while nothing moves. Capped with everything
       else (untilCap), so a slow picture can never hold the site back. */
    function imagesReady() {
        var all = Array.prototype.slice.call(d.images || []);
        return Promise.all(all.map(function (img) {
            if (img.loading === 'lazy') img.loading = 'eager';
            if (!img.getAttribute('src') && !img.getAttribute('srcset')) return null;
            var arrived = img.complete ? Promise.resolve()
                : new Promise(function (r) {
                    img.addEventListener('load', r, { once: true });
                    img.addEventListener('error', r, { once: true });
                });
            return arrived.then(function () {
                if (!img.naturalWidth || typeof img.decode !== 'function') return null;
                return img.decode().catch(function () {});
            });
        }));
    }

    /* Every font face the page will need, fetched behind the overlay too. A
       face is otherwise only asked for the first time something is drawn in
       it — a hover text, a FAQ answer, a name on the strips — and when it
       arrives the browser lays the WHOLE page out again for it: a frozen
       moment in the middle of a hover (measured at 70–100ms). So each font the
       page sets text in is asked for with every character the page can show:
       its text, the texts kept for later (templates), and the words that are
       typed in later (hover labels, FAQ answers, kept in attributes). The
       browser loads just the faces that covers — the fallbacks only for what
       the first face lacks. */
    function fontsReady() {
        if (!d.fonts || typeof d.fonts.load !== 'function' || !d.body) return Promise.resolve();
        var chars = {}, text = d.body.textContent || '';
        Array.prototype.forEach.call(d.querySelectorAll('template'), function (t) {
            text += t.content ? t.content.textContent : '';
        });
        Array.prototype.forEach.call(d.querySelectorAll('[data-fc-hover-alt], [data-fc-a]'), function (e) {
            text += (e.getAttribute('data-fc-hover-alt') || '') + (e.getAttribute('data-fc-a') || '');
        });
        text = text.replace(/\s+/g, '');
        for (var c = 0; c < text.length; c++) chars[text.charAt(c)] = 1;
        var sample = Object.keys(chars).join('');
        var fonts = {}, els = d.body.getElementsByTagName('*');
        for (var i = 0; i < els.length; i++) {
            var s = getComputedStyle(els[i]);
            fonts[s.fontStyle + ' ' + s.fontWeight + ' 16px ' + s.fontFamily] = 1;
        }
        return Promise.all(Object.keys(fonts).map(function (f) {
            try { return d.fonts.load(f, sample).catch(function () {}); } catch (e) { return null; }
        }));
    }

    function pageReady(quick) {
        var loaded = d.readyState === 'complete' ? Promise.resolve()
            : new Promise(function (r) { w.addEventListener('load', r, { once: true }); });
        return loaded
            .then(function () { return Promise.all([imagesReady(), fontsReady(), warmups()]); })
            .then(function () { return d.fonts && d.fonts.ready ? d.fonts.ready.catch(function () {}) : null; })
            .then(function () { return new Promise(function (r) { requestAnimationFrame(function () { requestAnimationFrame(r); }); }); })
            // 200ms for the speakers belt's debounced relayout and the Tailwind
            // runtime's late rules; plus, in a dashboard preview, the "slow load".
            .then(function () { return sleep(quick ? 60 : 200 + cfg.slowMs); });
    }

    /* The globe's first heavy work (assets/venue-map.js, fcMapWarm): its
       shaders and its tiles, the view drawn whole, made behind the overlay —
       on every visit, a return too: the programs are built again on every
       page. Left to the swipe, MapLibre building one in Firefox held back
       every frame of the page for up to 1.5s, and the swipe was gone by the
       time the frames came back (measured). Read once the page has loaded —
       the map's script comes at the end of it. (The twelve pictures its GPU
       layer turns go on behind the overlay while it waits, and after it in
       the site's quiet moments — venue-map.js.) */
    function mapWarm() {
        var loaded = d.readyState === 'complete' ? Promise.resolve()
            : new Promise(function (r) { w.addEventListener('load', r, { once: true }); });
        return loaded.then(function () { return w.fcMapWarm || w.fcMapDrawn || null; });
    }

    /* Every part's own first heavy work: a part with some puts a promise of
       it in window.fcWarming (the strips' pictures of their words,
       assets/hero.js; the photos' maps, assets/alpha-map.js) and the loading
       screen waits for them all — any added while it waits included. */
    function warmups() {
        var seen = 0;
        function more() {
            var list = w.fcWarming || [];
            if (list.length <= seen) return null;
            var batch = list.slice(seen);
            seen = list.length;
            return Promise.all(batch.map(function (p) {
                return Promise.resolve(p).catch(function () {});
            })).then(more);
        }
        return Promise.resolve().then(more);
    }

    /* A run of frames on time. Everything above can be done and the browser
       still busy with it out of sight — programs being built for the
       graphics card, pictures being sent to it — and that only shows as
       frames that come late (or, in Firefox, not at all until it is done).
       So before anything moves, the frames themselves are watched: SMOOTH_RUN
       of them in a row, each within half a frame of the screen's own pace
       (the shortest gap seen). Capped. */
    var SMOOTH_RUN = 18, SMOOTH_CAP = 2500;
    function smooth(cap) {
        return new Promise(function (resolve) {
            var prev = 0, gaps = [], best = Infinity, end = sinceStart() + cap;
            function tick(ts) {
                if (over()) { resolve(); return; }
                if (prev) {
                    var gap = ts - prev;
                    if (gap > 3) best = Math.min(best, gap);
                    gaps.push(gap);
                    if (gaps.length > SMOOTH_RUN) gaps.shift();
                }
                prev = ts;
                var ok = gaps.length === SMOOTH_RUN && gaps.every(function (g) { return g <= best * 1.5; });
                if (ok || sinceStart() >= end) { resolve(); return; }
                requestAnimationFrame(tick);
            }
            requestAnimationFrame(tick);
        });
    }
    /* What the swipe may still wait for once the page is ready: the run of
       smooth frames, within whatever is left of the cap — and never less
       than a moment, a page that took the whole cap included. */
    function settleCap() { return Math.max(600, Math.min(SMOOTH_CAP, untilCap())); }

    function mascotNow() {
        var m = w.fcMascot;
        return m && typeof m.openAt === 'function' ? m : null;
    }
    /* He is built after the page has been parsed (assets/mascot/js/boot.js),
       long after this runs at the top of <body>: so the wait is for his
       announcement — that he is ready, or that his art would not load — and,
       once the page has been parsed, for the discovery that there is no mascot
       on it after all. The cap on `ready` bounds it whatever happens. */
    function mascotReady() {
        if (!cfg.mascot) return Promise.resolve(null);
        var m = mascotNow();
        if (m) return Promise.resolve(m);
        return new Promise(function (r) {
            d.addEventListener('fc:mascot-ready', function (e) { r((e && e.detail) || mascotNow()); }, { once: true });
            d.addEventListener('fc:mascot-failed', function () { r(null); }, { once: true });
            function noMount() { if (!d.getElementById('fosscomm-mascot')) r(null); }
            if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', noMount, { once: true });
            else noMount();
        });
    }

    function reveal() {
        if (over()) return null;
        L.revealing = true;          // moving from here on (venue-map.js waits)
        buildScenes();
        // what was held while the overlay only covered starts again
        // (assets/hero.js: the strips; assets/wave-bg.js reads `revealing`)
        try { d.dispatchEvent(new CustomEvent('fc:loader-reveal')); } catch (e) {}
        var m = cfg.mascot ? mascotNow() : null;
        if (!m || m.arrived) return ctl.exit();

        /* He takes the logo's place and plays Opening, and the layers sweep
           away — by default timed so the first edge reaches him the moment
           Opening ends, and he drops straight out of its last frame (see
           loader.js takeOver(), which the dashboard's previews run too). The
           Opening cap there is the same number the PHP failsafe budgets for
           (fc_loader_failsafe_ms). */
        var letGo = function () { if (typeof m.release === 'function') m.release(); };
        return ctl.takeOver(m).then(function (done) {
            letGo();            // whatever happened, he is not left hanging
            return done;
        }, function (err) {
            letGo();
            throw err;
        });
    }

    /* THE PAGE, DRAWN ONCE BEHIND THE COVER. A browser draws only what is on
       screen or near it, and the first time each part of the page comes into
       view it has that part's graphics to set up — programs for its filters
       and blends, its pictures handed to the graphics card: a frame of
       150–250ms as each section first scrolled in (measured, Edge: the
       manifesto, the speakers, the communities, the news, the globe). So,
       with the layers rehearsing their swipe — which has the browser draw
       what is under them too — the page is scrolled through behind the cover
       a screenful at a time, and put back exactly where it was. At each stop
       it waits until the browser has really drawn it: a few frames, and then
       three in a row on time — a frame held back means the graphics card is
       still at it, and moving on then left some of it undone (measured: three
       frames a stop left 30–140ms of it for the first real scroll). None of it
       can be seen; smooth() then waits for the frames to come on time again.
       Capped, per stop and in all, and over the moment the page is. */
    var TOUR_FRAMES = 4, TOUR_STOP_CAP = 600, TOUR_CAP = 5000;
    function tour() {
        var el = d.scrollingElement || d.documentElement;
        var from = w.scrollY || el.scrollTop || 0;
        var height = Math.max(el.scrollHeight, d.body ? d.body.scrollHeight : 0);
        var step = Math.max(200, w.innerHeight);
        var stops = [];
        for (var y = 0; y < height; y += step) stops.push(y);
        var end = sinceStart() + TOUR_CAP;
        var css = d.documentElement.style.scrollBehavior;
        d.documentElement.style.scrollBehavior = 'auto';      // never the smooth scroll
        function go(y) {
            try { w.scrollTo({ top: y, left: 0, behavior: 'instant' }); } catch (e) { w.scrollTo(0, y); }
        }
        return new Promise(function (resolve) {
            var i = 0, n = 0, onTime = 0, prev = 0, best = Infinity, stopAt = 0;
            function done() {
                go(from);
                d.documentElement.style.scrollBehavior = css;
                resolve();
            }
            function next() {
                if (i >= stops.length) { done(); return false; }
                go(stops[i++]);
                n = 0; onTime = 0; stopAt = sinceStart();
                return true;
            }
            function frame(ts) {
                if (over() || sinceStart() > end) { done(); return; }
                if (prev) {
                    var gap = ts - prev;
                    if (gap > 3) best = Math.min(best, gap);
                    onTime = gap <= best * 1.5 ? onTime + 1 : 0;
                }
                prev = ts;
                n++;
                if ((n >= TOUR_FRAMES && onTime >= 3) || sinceStart() - stopAt > TOUR_STOP_CAP) {
                    if (!next()) return;
                }
                requestAnimationFrame(frame);
            }
            if (next()) requestAnimationFrame(frame);
        });
    }

    /* Fill the layers — and rehearse the swipe's first frame on them
       (loader.js rehearse()) — take the page round behind them (tour()),
       then wait for the frames to come on time (smooth()): what all that
       costs the browser the first time, the white layer's dots and goo, the
       clips the swipe is drawn with, every section of the page, is paid
       here, with the logo lit and still, not in the swipe or the scroll. */
    function settle() {
        if (over()) return null;
        ctl.buzz(false);
        buildScenes();
        return tour().then(function () {
            /* The heavy first work is done: from here the frames come on time,
               and the cursor's goo shows on the white layer (it waits for this —
               assets/spotlight-dots.js — rather than stutter through the page's
               first work, which no script on the page can move through). */
            L.calm = true;
            return over() ? null : smooth(settleCap());
        });
    }

    /* THE SHORT VERSION — coming back within a visit (inc/loader.php, L.short):
       the logo lit from the first frame, no flicker, and the moment the page is
       there (the pictures and files come from the browser's own copy; the
       globe's programs are built again on every page) the mascot takes the
       logo's place, waves, and falls as the layers sweep the site in — the end
       of the full one, exactly. Capped short of the full wait, buzzing like it
       if it is a while. */
    var SHORT_CAP = 5000, SHORT_BUZZ = 1200;
    function startShort() {
        if (reduced) { finish(); return; }
        ctl.light(true);
        var ready = Promise.all([pageReady(true), mascotReady(), mapWarm()]);
        var buzzer = setTimeout(function () { if (cfg.buzz && !over()) ctl.buzz(true); }, SHORT_BUZZ);
        within(ready, Math.min(SHORT_CAP, untilCap()))
            .then(function () { clearTimeout(buzzer); return settle(); })
            .then(function () { return over() ? null : steadilyLit(); })
            .then(function () { return over() ? null : reveal(); })
            .then(finish, fail);
    }

    function start() {
        // A tab opened in the background: no frames are drawn there, so there is
        // nothing to watch — the site is simply there when it is looked at.
        if (d.visibilityState === 'hidden') { finish(); return; }
        if (L.short) { startShort(); return; }

        var ready = Promise.all([pageReady(), mascotReady(), mapWarm()]);
        var isReady = false;
        ready.then(function () { isReady = true; });

        logosDecoded().then(function () {
            if (over()) return null;

            if (reduced) {
                // No strobe, no squash, no swipe: lit at once, and a fade once
                // the page is ready (sooner than the full cap — nothing is moving).
                ctl.light(true);
                return within(ready, Math.min(4000, untilCap()))
                    .then(function () { return over() ? null : ctl.fade(); });
            }

            return ctl.flicker().then(function (completed) {
                if (!completed || over()) return null;
                if (!isReady && cfg.buzz) ctl.buzz(true);
                return within(ready, untilCap()).then(settle).then(function () {
                    return over() ? null : steadilyLit();
                }).then(reveal);
            });
        }).then(finish, fail);
    }

    try { start(); } catch (err) { fail(err); }
}(window, document));
