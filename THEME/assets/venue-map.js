/* FOSSCOMM 2026 — Venue map island (replaces the old ASCII globe).
 *
 * MapLibre GL JS v5 + OpenFreeMap (positron) vector tiles, recoloured to the
 * paper/ink/blue palette and shown on a rotating globe. Editions become map
 * pins via a hard zoom switch (no pixel clustering): ALL editions are ONE
 * date-less sprite pin (the whole-Greece dot) below CLUSTER_UNTIL_ZOOM, then at
 * or above that threshold the dot gives way and every VENUE shows as its own
 * pin — no in-between regional clusters. Editions sharing a venue (identical
 * coords — Athens hosted 7, Thessaloniki/Heraklion 3…) collapse into ONE marker
 * (groupColocated) rather than stacking or fanning out: a venue is a single pin
 * no matter how many years it hosted, and hovering it lights up ALL of that
 * venue's editions in the sidebar at once. The custom +/−/⌂
 * controls match the old globe's buttons. The editions sidebar (desktop panel +
 * mobile bar in template-parts/sections/venue.php) drives the map: hover moves
 * + highlights, click opens the archive in a new tab (or a sass message when an
 * edition has no link). On mobile (no hover) the leftmost item under the bar's
 * scroll is auto-highlighted.
 *
 * Self-mounts on every [data-fc-island="venue-map"]; safe to load anywhere.
 */
(function () {
    'use strict';
    if (typeof maplibregl === 'undefined') return;

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var mqMobile = window.matchMedia && window.matchMedia('(max-width: 1023.98px)');
    function isMobile() { return !!(mqMobile && mqMobile.matches); }

    // Palette (literals — setPaintProperty can't resolve CSS vars).
    // Line-art look: paper-white continents (they blend into the page). Their
    // coastline and the country borders inside them are drawn with the SAME grey
    // line (CONT) so they look identical, on an outline-grey sea.
    var PAPER  = '#FAFAF7';   // site paper — the area around the globe
    var LAND   = '#FAFAF7';   // continents — paper white (same as the page; CONT lines define their shape)
    var CONT   = '#B6B3A9';   // coastline + landuse + country borders — one consistent grey line
    var WATER  = '#C9C7BF';   // sea — the theme's outline grey
    var INK    = '#0A0A0A';
    var INK_MUTED = '#6B6B66';
    var ACCENT = '#0033FF';

    var STYLE_URL = 'https://tiles.openfreemap.org/styles/positron';

    /**
     * The site's custom pointer cursor, as a ready-to-assign CSS value.
     *
     * The grab/grabbing pair over the globe is plain CSS (fc_build_cursor_css()
     * in inc/bootstrap.php targets MapLibre's own canvas-container classes), but
     * pin hover has to be written as an inline style on the canvas — and an
     * inline style outranks every stylesheet rule, so hard-coding 'pointer' here
     * is what would pin the system arrow-hand over the pins while the rest of
     * the site used the custom one. Reading the variable the same CSS publishes
     * keeps them in step; unset, it resolves to '' and we fall back to 'pointer'.
     */
    var pointerCursor = null;
    function hoverCursor() {
        if (pointerCursor === null) {
            var v = '';
            try {
                v = getComputedStyle(document.documentElement)
                        .getPropertyValue('--fc-cur-pointer').trim();
            } catch (e) { v = ''; }
            pointerCursor = v ? v + ', pointer' : 'pointer';
        }
        return pointerCursor;
    }

    var mounts = document.querySelectorAll('[data-fc-island="venue-map"]');

    /* The globe's first heavy work — MapLibre building its shaders and drawing
       its tiles — done behind the loading screen: assets/loader/boot.js waits
       on this (within its cap). Left to happen once the site is showing, it
       was a 300ms frame and a run of 25ms ones in the first second, just as
       the pointer starts to move; in Firefox, left to the loading screen's
       swipe, no frame at all for 1.5s (measured). Settles when MapLibre is
       idle — its view drawn whole, every tile in it, every program it needed
       built — or after a while whatever happens. (The GPU layer's twelve
       pictures go on after it, in quiet moments.) */
    var warmDone = null, drawnDone = null;
    window.fcMapWarm = new Promise(function (r) { warmDone = r; });
    // …and just its first drawing as a globe, the heaviest single moment of it
    // (what the short loading screen of a return waits for)
    window.fcMapDrawn = new Promise(function (r) { drawnDone = r; });
    function drawn() { if (drawnDone) { drawnDone(); drawnDone = null; } }
    function warmed() { drawn(); if (warmDone) { warmDone(); warmDone = null; } }
    if (!mounts.length) warmed();
    setTimeout(warmed, 15000);

    /* …and the twelve pictures its GPU layer turns (liteGlobe, prepare):
       each one a whole MapLibre drawing, 90–145ms in Edge. Left to the
       site's first quiet moment they were hitches in the strips and the
       falling confetti just after the entrance (measured), so the loading
       screen waits for these too (window.fcWarming, within its cap); what
       it cannot wait for is taken in quiet moments after, as before. */
    var picturesDone = null;
    (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) {
        picturesDone = r;
        if (!mounts.length) r();
        setTimeout(r, 15000);        // whatever happens
    }));
    function pictured() { if (picturesDone) { picturesDone(); picturesDone = null; } }

    /* The globe's pictures after that (liteGlobe, prepare) are taken behind the
       loading screen while it is up, and once it has gone only in a QUIET
       moment — nothing moved by hand for a while — so that even the short
       ones (10–25ms, a frame dropped) never land under a moving pointer or
       a scroll. */
    var lastHand = 0;
    ['pointermove', 'pointerdown', 'wheel', 'scroll', 'keydown', 'touchstart'].forEach(function (t) {
        window.addEventListener(t, function () { lastHand = performance.now(); }, { passive: true, capture: true });
    });
    /* A picture is one whole MapLibre drawing — 10 to 160ms, and it cannot be
       cut short. Once the site is showing, the rest are taken only while
       nothing has moved by hand for a moment: never under a moving pointer or
       a scroll. (Kept to the globe's neighbourhood they were never taken in
       time, and a scroll past the globe had MapLibre draw them then —
       measured on the real screen.) */
    function quiet() {
        // behind the loading screen while it only waits — not once the mascot
        // takes over and the layers sweep (boot.js, revealing): that is motion
        var L = window.fcLoader;
        if (L && L.state === 'loading') return !L.revealing;
        // nor while the site makes its entrance (assets/hero.js, fcBusyUntil)
        if (performance.now() < (window.fcBusyUntil || 0)) return false;
        return performance.now() - lastHand > 900;
    }
    /* The site making its entrance: the loading screen's layers sweeping
       away, then the strips' flash and the confetti. */
    function entering() {
        var L = window.fcLoader;
        if (L && L.state === 'loading') return !!L.revealing;
        return performance.now() < (window.fcBusyUntil || 0);
    }

    /* THE STILL. The live map is the heaviest thing on the page to start —
       MapLibre's context, its programs, the style, the tiles, its first
       drawings: a second and more of the page's main thread, in pieces of up
       to half a second (measured), which the loading screen used to sit
       through, stuttering. So the globe is first a PICTURE of itself at rest —
       the same picture the live map draws first, to the pixel, scaled with the
       box (the resting view is the same composition at every width, see
       REST_REF_WIDTH) — and the live map is made only when a visitor nears the
       venue, in a quiet moment, behind it; the picture goes the moment the
       live map has drawn the same view.

       The picture is of these settings (the pins, the venue, the sprites):
       stillKey() names them. Where the theme has no picture of the settings
       the page shows (an admin changed them since), the live map is made at
       once, as before — and an admin's own visit then takes the new picture
       off the live map and saves it (inc/globe-still.php), so from the next
       visit on it is the picture again. STILL_VERSION: the resting view's own
       code — change it when the zoom, the latitude or the colours change. */
    var STILL_VERSION = 'globe-1';
    function stillKey(parts) {
        var str = STILL_VERSION + '|' + parts.join('|'), h = 2166136261;
        for (var i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619) >>> 0; }   // FNV-1a
        return 'g' + (h >>> 0).toString(16);
    }

    Array.prototype.forEach.call(mounts, initMap);

    function initMap(mount) {
        var editions = [];
        try { editions = JSON.parse(mount.getAttribute('data-fc-editions') || '[]') || []; } catch (e) { editions = []; }

        var spriteUrl      = mount.getAttribute('data-fc-pin-sprite') || '';
        var spotlightUrl   = mount.getAttribute('data-fc-spotlight-sprite') || '';
        var venueLat    = parseFloat(mount.getAttribute('data-fc-venue-lat'));
        var venueLon    = parseFloat(mount.getAttribute('data-fc-venue-lon'));

        // Per-sprite size multipliers from the admin (× PIN_BASE). Fall back to
        // 1.0 for a blank/invalid value so a pin is never scaled away to nothing.
        var pinScale       = parseFloat(mount.getAttribute('data-fc-pin-scale'));
        var spotlightScale = parseFloat(mount.getAttribute('data-fc-spotlight-scale'));
        if (!isFinite(pinScale)       || pinScale       <= 0) pinScale = 1;
        if (!isFinite(spotlightScale) || spotlightScale <= 0) spotlightScale = 1;
        var PIN_BASE = 1.25;   // base icon-size that both scales multiply

        // All editions with usable coordinates. A spotlighted edition also
        // centres the map on the venue (see computeCenter).
        var allPins = editions.filter(function (ed) {
            var la = parseFloat(ed.lat), lo = parseFloat(ed.lon);
            return !isNaN(la) && !isNaN(lo);
        }).map(function (ed) {
            return {
                year:      parseInt(ed.year, 10) || 0,
                city:      String(ed.city || ''),
                lat:       parseFloat(ed.lat),
                lon:       parseFloat(ed.lon),
                url:       String(ed.url || ''),
                spotlight: !!ed.spotlight
            };
        });

        var defaultCenter = computeCenter(allPins, venueLat, venueLon);

        // Every edition gets a pin now. A spotlighted edition renders with the
        // spotlight sprite (and centres the globe, via computeCenter); the rest
        // use the regular pin sprite. The editions sidebars list them all too.
        var pins = allPins;

        // Spotlight resolution, shared by BOTH the zoomed-out single dot and the
        // zoomed-in per-venue pins. spotImg/spotSize are the image id + size a
        // spotlighted pin uses; when NO spotlight sprite is uploaded they point at
        // the regular pin ('fc-pin') at the regular size, so the spotlight simply
        // falls back to the normal sprite ("no spotlight sprite ⇒ normal sprite")
        // and no layer references a non-existent 'fc-pin-spotlight'. Where they
        // apply differs by zoom:
        //   • zoomed OUT — the single dot ALWAYS wears the spotlight sprite (it's
        //                  the event's one hero pin), regardless of which editions
        //                  are ticked. With none uploaded that's just the normal pin.
        //   • zoomed IN  — only editions ticked "Spotlight" wear it; every other
        //                  venue pin stays the normal pin.
        var spotImg  = spotlightUrl ? 'fc-pin-spotlight' : 'fc-pin';
        var spotSize = spotlightUrl ? (PIN_BASE * spotlightScale) : (PIN_BASE * pinScale);
        // ── Resting-view tweakables (the home / ⌂ button returns here) ─────────
        //   DEFAULT_ZOOM       — resting zoom AT REST_REF_WIDTH. Lower = globe smaller.
        //   REST_REF_WIDTH     — FIXED reference box width (px). At this width the globe
        //                        frames at DEFAULT_ZOOM; narrower/wider boxes scale the
        //                        resting zoom by log2(width / this), so the globe shows
        //                        the SAME composition no matter whether the page LOADS
        //                        at desktop or mobile width. Set it to the desktop map
        //                        width where DEFAULT_ZOOM looks right.
        //   BOTTOM_HIDDEN      — fraction of the box the globe's BOTTOM is clipped by.
        //   MIN_ZOOM           — zoom-OUT threshold (can't zoom out past this).
        //   MAX_ZOOM           — zoom-IN threshold (can't zoom in past this).
        //   CLUSTER_UNTIL_ZOOM — single-pin threshold. BELOW it all editions are one
        //                        dot (the whole-Greece pin); at/above it that dot is
        //                        replaced by every individual edition pin. Raise to
        //                        keep the one dot longer, lower to reveal the pins
        //                        sooner.
        //   REST_LAT           — the LATITUDE the globe is centred on at rest (⌂ /
        //                        home view). This is the "rotate the globe" knob:
        //                        LOWER it to roll the globe down so Greece rides up
        //                        toward the top with Africa/Arabia filling the view;
        //                        set it to the venue's own latitude (~38) to put
        //                        Greece back in the middle. The pins always use the
        //                        venue coords, so they stay on Greece regardless.
        var DEFAULT_ZOOM       = 2.4;
        var BOTTOM_HIDDEN      = 0.50;
        var MIN_ZOOM           = 2.1;
        var MAX_ZOOM           = 14;
        var CLUSTER_UNTIL_ZOOM = 3;
        var REST_LAT           = 25;             // ~North-Africa latitude → Greece sits high (photo 2). Use ~38 to centre Greece (photo 1).
        var restZoom           = DEFAULT_ZOOM;   // ACTUAL settled resting zoom (set on load); used as the zoom-out floor
        var REST_REF_WIDTH     = 660;            // FIXED reference box width (px): the globe frames at DEFAULT_ZOOM here; every other width scales the zoom by log2(width/this) → SAME composition whether the page loads at desktop or mobile width
        var loaded             = false;          // true once the load handler has framed; gates the resize re-frame (was keyed off REST_REF_WIDTH, now a constant)

        // Resting camera target: the venue's longitude (keeps Greece horizontally
        // centred) but aimed at REST_LAT, so the globe shows the orientation above
        // without moving the editions pins (those stay on defaultCenter).
        var restCenter = [defaultCenter[0], REST_LAT];

        // Editions that shared a venue have IDENTICAL coords (Athens hosted 7,
        // Thessaloniki/Heraklion 3, Lamia 2). Rather than stack overlapping pins
        // (or fan them into a ring), collapse each same-place group into ONE
        // marker that remembers every edition it holds, so the map shows a single
        // pin per venue and hovering it lights up ALL of that venue's editions in
        // the sidebar. `pins` keeps the full per-edition list — the sidebar,
        // fly-to and the zoomed-out "all editions" dot still need it.
        var markers = groupColocated(pins);

        var key = stillKey([JSON.stringify(allPins.map(function (p) { return [p.year, p.lat, p.lon, p.spotlight ? 1 : 0]; })),
                            spriteUrl, spotlightUrl, pinScale, spotlightScale, venueLat, venueLon]);
        var stillSrc = mount.getAttribute('data-fc-still') || '';
        var still = !!stillSrc && mount.getAttribute('data-fc-still-key') === key;
        var saveUrl = mount.getAttribute('data-fc-still-save') || '', saveNonce = mount.getAttribute('data-fc-still-nonce') || '';

        // ---- DOM: aspect-boxed map + custom controls ----
        mount.innerHTML = '';
        mount.style.position = 'relative';

        var box = document.createElement('div');
        box.style.position = 'relative';
        box.style.width = '100%';
        box.style.aspectRatio = '10 / 7';
        box.style.overflow = 'hidden';
        box.style.background = PAPER;
        mount.appendChild(box);

        var mapEl = document.createElement('div');
        mapEl.style.position = 'absolute';
        mapEl.style.inset = '0';
        mapEl.style.background = PAPER;
        box.appendChild(mapEl);
        quietClassList(mapEl);
        var stillImg = null, stillCredit = null;
        if (still) {
            stillImg = document.createElement('img');
            stillImg.alt = '';
            stillImg.setAttribute('aria-hidden', 'true');
            stillImg.decoding = 'async';
            stillImg.src = stillSrc;
            stillImg.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;max-width:none;margin:0;display:block;'
                + 'object-fit:fill;pointer-events:none;z-index:1';
            box.appendChild(stillImg);
            /* …with the map's credits, as the live map shows them (a picture of
               the map is the map's data all the same): MapLibre's own markup and
               classes, so it is the same line, in the same place, to the pixel. */
            stillCredit = document.createElement('div');
            stillCredit.className = 'maplibregl-map';
            stillCredit.style.cssText = 'position:absolute;inset:0;pointer-events:none;z-index:1;background:transparent';
            stillCredit.innerHTML = '<div class="maplibregl-control-container"><div class="maplibregl-ctrl-bottom-right">'
                + '<details class="maplibregl-ctrl maplibregl-ctrl-attrib maplibregl-compact maplibregl-compact-show" open>'
                + '<summary class="maplibregl-ctrl-attrib-button" title="Toggle attribution" aria-label="Toggle attribution"></summary>'
                + '<div class="maplibregl-ctrl-attrib-inner"><a href="https://openfreemap.org" target="_blank">OpenFreeMap</a> '
                + '<a href="https://www.openmaptiles.org/" target="_blank">&copy; OpenMapTiles</a> Data from '
                + '<a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a></div></details></div></div>';
            box.appendChild(stillCredit);
        }
        // the still handed over to the live map: the globe's turn counts its quiet from here (see startSpin)
        function dropStill() {
            if (!stillImg) return;
            stillImg.remove(); stillImg = null;
            if (stillCredit) { stillCredit.remove(); stillCredit = null; }
            lastInteraction = performance.now();
        }

        /* The style WITHOUT its names. recolor() hides every label layer
           anyway, but only once the map has loaded — and until then MapLibre
           laid out the labels of every tile in its workers and fetched the
           letters for them, a whole world's scripts of them: the map's 'load'
           waited on some 30 of those files, arriving 8–11s in (measured), and
           with it everything the loading screen waits for. Taken out of the
           style as it arrives, the map ends up exactly as before, without any
           of that work. (The pins are added afterwards, in setupLayers().) */
        function withoutNames(prev, next) {
            try {
                if (next && next.layers) next.layers = next.layers.filter(function (ly) { return ly.type !== 'symbol'; });
            } catch (e) {}
            return next;
        }
        var map = null;
        // THE LIVE MAP: made at once, or — where the still stands in — when a visitor nears it (see the end)
        function live() {
        map = new maplibregl.Map({
            container: mapEl,
            center: restCenter,
            zoom: DEFAULT_ZOOM,
            minZoom: MIN_ZOOM,
            maxZoom: MAX_ZOOM,
            dragRotate: false,
            pitchWithRotate: false,
            touchPitch: false,
            attributionControl: { compact: true }
        });
        try { map.setStyle(STYLE_URL, { transformStyle: withoutNames }); }
        catch (e) { map.setStyle(STYLE_URL); }
        quietWindowMoves(map);
        hooks();
        map.on('load', onLoad);
        if ('ResizeObserver' in window) new ResizeObserver(refit).observe(box);
        }
        // a press on the +, the − or the ⌂ reaches the live map — made first if it is not yet
        var waiting = [];
        function withMap(fn) {
            if (map && loaded) { fn(map); return; }
            waiting.push(fn);
            start();
        }

        // Custom controls — same look as the old globe's buttons (now bottom-left).
        buildControls(box, {
            zoomIn: function () { withMap(function (m) { m.zoomIn(); }); },
            zoomOut: function () { withMap(function (m) { m.zoomOut(); }); }
        }, defaultCenter, DEFAULT_ZOOM, function () { withMap(function () { resetView(); }); });

        var lite = null;               // the GPU layer that turns the globe at rest (liteGlobe); false where there is none
        var highlightedYears = [];     // edition years currently lit up in the sidebar
        var highlightKey = '';         // dedup key so repeated hovers don't re-apply

        function onLoad() {
            try { map.setProjection({ type: 'globe' }); } catch (e) {}
            recolor();
            // Width-responsive resting zoom (restingZoom()) — framed IDENTICALLY at
            // any load width. Lower the zoom-out floor to it FIRST, so a narrow
            // (mobile) box can actually settle at its lower resting zoom instead of
            // being clamped to MIN_ZOOM and staying oversized / cropped.
            restZoom = restingZoom();
            map.setMinZoom(Math.min(restZoom, MIN_ZOOM));
            frameView();
            restZoom = map.getZoom();   // actual settled zoom = the zoom-out floor
            map.setMinZoom(restZoom);
            loaded = true;

            addDefaultImages();
            setupLayers();
            wireMapInteractions();
            wireSidebar();
            startSpin();
            watchSectionLeave();
            /* The GPU globe and its pictures, made now — while the globe is out
               of sight or the loading screen is up — so scrolling to it later
               costs nothing (liteGlobe, prepare). (After the still's picture is
               taken, where one is to be: prepare turns the globe to take its own.) */
            function makeLite() {
                if (!reducedMotion && !window.FC_SOFTWARE && lite === null) {
                    lite = liteGlobe(map, mapEl, restingPin) || false;
                    if (lite) setTimeout(function () {
                        lite.prepare(function () {
                            if (document.documentElement.getAttribute('data-fc-loader') === 'on') return false;
                            var r = box.getBoundingClientRect();
                            return r.bottom > 0 && r.top < window.innerHeight;
                        }, pictured);
                    }, 0);
                    else pictured();
                } else pictured();
            }
            if (!still && saveUrl && saveNonce && mount.getAttribute('data-fc-still-key') !== key) takeStill(makeLite);
            else makeLite();
            // the still goes once the live map has drawn the same view, its tiles and its pins all in
            if (stillImg) whenWhole(function () { requestAnimationFrame(dropStill); });
            // presses that came while it was being made
            var w = waiting; waiting = [];
            for (var wi = 0; wi < w.length; wi++) { try { w[wi](map); } catch (e) {} }
            // the first drawing as a globe (shaders built for it): a frame after
            // the next render; then, drawn whole with the pictures taken, idle
            map.once('render', function () { requestAnimationFrame(drawn); });
            map.once('idle', warmed);

            // Swap in the admin pixel sprites once they load (keeps the default
            // pins visible meanwhile). Same ids → layers refresh automatically.
            swapSprite(spriteUrl,    'fc-pin');
            swapSprite(spotlightUrl, 'fc-pin-spotlight');
        }
        // at the first drawing with every tile and every pin in it, fn() — once
        function whenWhole(fn) {
            var off = false;
            function check() {
                if (off || !map.loaded() || !map.areTilesLoaded() || spritesPending > 0) return;
                off = true; map.off('render', check);
                fn();
            }
            map.on('render', check);
            try { map.triggerRepaint(); } catch (e) {}
        }
        /* The still taken off the live map, at rest, and saved (an admin's visit,
           the settings changed since the last one — see THE STILL): the first
           drawing with everything in it, read in the same task it was drawn in.
           Not if the globe was touched or turned first; then the next visit. */
        function takeStill(then) {
            var at = performance.now();
            whenWhole(function () {
                if (lastInteraction <= at) {
                    var url = '';
                    try { url = map.getCanvas().toDataURL('image/webp', 0.9); } catch (e) { url = ''; }
                    if (url && url.indexOf('data:image/webp') !== 0) { try { url = map.getCanvas().toDataURL('image/png'); } catch (e) { url = ''; } }
                    if (url) {
                        var fd = new FormData();
                        fd.append('action', 'fc_globe_still'); fd.append('nonce', saveNonce);
                        fd.append('key', key); fd.append('image', url);
                        try { fetch(saveUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {}); } catch (e) {}
                    }
                }
                then();
            });
        }

        // Re-fit on container resize. The globe's size is zoom-driven, so we also
        // recompute the resting zoom for the new width and re-frame WHEN the map is
        // at rest — that scales the whole globe with the box instead of letting
        // MapLibre crop a fixed-size globe. A zoomed-in user is left where they are
        // (we just resize + re-pad), but the zoom-out floor still tracks the new
        // resting zoom. setMinZoom is lowered BEFORE the jump so a narrower box can
        // actually settle at the lower resting zoom (not get clamped to the old floor).
        function refit() {
            if (!map) return;
            if (lite && lite.active) lite.leave();   // measured again at the new size once it rests
            map.resize();
            // Until the load handler has framed, keep the original safe behaviour
            // (resize + re-pad only) — the map isn't ready for a re-frame yet.
            if (!loaded) { try { map.setPadding(camPad()); } catch (e) {} return; }
            var wasResting = Math.abs(map.getZoom() - restZoom) < 0.5;
            restZoom = restingZoom();
            try { map.setMinZoom(Math.min(restZoom, MAX_ZOOM)); } catch (e) {}
            if (wasResting) {
                map.jumpTo({ center: restCenter, zoom: restZoom, padding: camPad() });
            } else {
                try { map.setPadding(camPad()); } catch (e) {}
            }
        }

        // ---- map recolour ----
        function recolor() {
            var layers;
            try { layers = (map.getStyle() && map.getStyle().layers) || []; } catch (e) { return; }
            var waterSource = null, waterSourceLayer = null;   // for the coastline line
            var borderWidth = null, borderOpacity = null;      // copied off the country-border lines
            layers.forEach(function (ly) {
                try {
                    if (ly.type === 'symbol') {
                        // No place / road / water names anywhere — keep it label-free.
                        map.setLayoutProperty(ly.id, 'visibility', 'none');
                    } else if (ly.type === 'background') {
                        map.setPaintProperty(ly.id, 'background-color', LAND);          // land = paper white
                    } else if (/water|ocean|sea|river|lake|bay/i.test(ly.id)) {
                        if (ly.type === 'fill') {
                            map.setPaintProperty(ly.id, 'fill-color', WATER);            // sea = outline grey
                            if (ly['source-layer'] && !waterSourceLayer) {
                                waterSource      = ly.source;
                                waterSourceLayer = ly['source-layer'];
                            }
                        } else if (ly.type === 'line') {
                            map.setPaintProperty(ly.id, 'line-color', WATER);
                        }
                    } else if (ly.type === 'fill' && /(landcover|landuse|park|wood|forest|grass|green|residential|built|sand|rock)/i.test(ly.id)) {
                        map.setPaintProperty(ly.id, 'fill-color', CONT);               // continent cut-outs = darker grey
                    } else if (ly.type === 'line' && /(boundary|admin|border)/i.test(ly.id)) {
                        map.setPaintProperty(ly.id, 'line-color', CONT);               // country borders = the "inside" outline
                        if (borderWidth === null) {
                            try { borderWidth   = map.getPaintProperty(ly.id, 'line-width'); }   catch (e) {}
                            try { borderOpacity = map.getPaintProperty(ly.id, 'line-opacity'); } catch (e) {}
                        }
                    }
                } catch (e) {}
            });

            // Continent outline (coastline): a LINE drawn on the water polygons,
            // styled IDENTICALLY to the country-border lines above — same colour
            // (CONT), same width/opacity copied off them, normal line antialiasing
            // — so the outline of the continents looks the same as the outlines
            // inside them.
            if (waterSourceLayer && !map.getLayer('fc-coastline')) {
                var paint = { 'line-color': CONT };
                paint['line-width'] = (borderWidth != null) ? borderWidth : 0.8;
                if (borderOpacity != null) paint['line-opacity'] = borderOpacity;
                try {
                    map.addLayer({
                        id: 'fc-coastline',
                        type: 'line',
                        source: waterSource,
                        'source-layer': waterSourceLayer,
                        layout: { 'line-join': 'round', 'line-cap': 'round' },
                        paint: paint
                    });
                } catch (e) {}
            }
        }

        // ---- pin images ----
        function makeDot(fill) {
            var s = 40, c = document.createElement('canvas');
            c.width = s; c.height = s;
            var ctx = c.getContext('2d');
            var cx = s / 2, cy = s / 2, r = s / 2 - 7;
            ctx.beginPath(); ctx.arc(cx, cy, r + 3, 0, Math.PI * 2); ctx.fillStyle = PAPER; ctx.fill();
            ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fillStyle = fill; ctx.fill();
            return ctx.getImageData(0, 0, s, s);
        }
        function addDefaultImages() {
            try {
                if (!map.hasImage('fc-pin')) map.addImage('fc-pin', makeDot(INK), { pixelRatio: 2 });
                // A distinct spotlight image is only needed when a spotlight sprite
                // is actually set — this accent dot is just its loading placeholder
                // until swapSprite() replaces it. With no sprite, the layers point
                // at 'fc-pin' (see spotImg), so nothing references a missing image.
                if (spotlightUrl && !map.hasImage('fc-pin-spotlight')) map.addImage('fc-pin-spotlight', makeDot(ACCENT), { pixelRatio: 2 });
            } catch (e) {}
        }
        // Load an admin sprite URL into a map image id, replacing the built-in
        // default. No-op for an empty URL (the default dot stays visible).
        var spriteImages = {};    // the admin sprites, once loaded (the GPU globe draws the resting pin from them)
        var spritesPending = 0;
        function swapSprite(url, id) {
            if (!url) return;
            var img = new Image();
            spritesPending++;
            img.onload = function () {
                try {
                    if (map.hasImage(id)) map.removeImage(id);
                    map.addImage(id, img, { pixelRatio: 2 });
                    spriteImages[id] = img;
                } catch (e) {}
                spritesPending--;
                try { map.triggerRepaint(); } catch (e) {}
            };
            img.onerror = function () { spritesPending--; };
            img.src = url;
        }
        /* The resting pin as the GPU globe draws it: the same picture MapLibre
           draws for 'fc-all-pin', at the same screen size (an image at pixel
           ratio 2, times its icon-size), standing on the venue. */
        var dots = {};
        function restingPin() {
            var id = spotImg;
            var src = spriteImages[id] || dots[id] || (dots[id] = makeDot(id === 'fc-pin-spotlight' ? ACCENT : INK));
            return {
                key: id + (spriteImages[id] ? ':img' : ':dot'),
                src: src,
                w: src.width / 2 * spotSize,
                h: src.height / 2 * spotSize,
                lngLat: defaultCenter,
                layer: 'fc-all-pin'
            };
        }

        // ---- source + layers ----
        function setupLayers() {
            var features = markers.map(function (m) {
                return {
                    type: 'Feature',
                    id: m.id,
                    geometry: { type: 'Point', coordinates: [m.lon, m.lat] },
                    // `years` is the comma-joined list of every edition at this
                    // venue. MapLibre flattens array/object feature properties, so
                    // we keep a string and split it back in the hover/click handlers.
                    // `spotlight` (a plain boolean) drives the pin sprite + size.
                    properties: { years: m.years.join(','), city: m.city, url: m.url, spotlight: !!m.spotlight }
                };
            });

            // No pixel clustering (supercluster's grouping is unpredictable here —
            // a huge radius still split Greece into 2-3 blobs mid-zoom, and the
            // cluster centroid sat on empty map so zooming in lost the pins). A hard
            // zoom switch is exact instead:
            //   • zoom <  CLUSTER_UNTIL_ZOOM → ONE dot for everything (fc-all-pin).
            //   • zoom >= CLUSTER_UNTIL_ZOOM → that dot is gone and EVERY edition is
            //     its own pin (fc-points) — no in-between regional clusters.
            // The handoff is each layer's native maxzoom/minzoom, so exactly one
            // layer is ever on screen and a pin can never vanish into a gap.
            map.addSource('editions', {
                type: 'geojson',
                data: { type: 'FeatureCollection', features: features }
            });

            // The single "all editions" dot, shown only when zoomed out. Pinned to
            // the map's resting centre (the venue) so zooming into it lands right on
            // the editions rather than an empty patch of map.
            map.addSource('editions-all', {
                type: 'geojson',
                data: { type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: defaultCenter } }
            });
            map.addLayer({
                id: 'fc-all-pin',
                type: 'symbol',
                source: 'editions-all',
                maxzoom: CLUSTER_UNTIL_ZOOM,   // hidden the moment you pass the threshold
                layout: {
                    // The single dot is the event's one hero pin at rest, so it
                    // ALWAYS wears the spotlight sprite (or the normal pin when none
                    // is uploaded) — independent of which editions are ticked.
                    'icon-image': spotImg,
                    'icon-size': spotSize,
                    'icon-anchor': 'bottom',   // base of the pin/flag sits on the point
                    'icon-allow-overlap': true,
                    'icon-ignore-placement': true
                }
            });

            // Individual pins — one per venue. A spotlighted edition swaps to the
            // 'fc-pin-spotlight' sprite at the spotlight scale; every other pin
            // uses 'fc-pin' at the regular scale. Shown only from CLUSTER_UNTIL_ZOOM
            // up — below that the single fc-all-pin stands in, so these vanish the
            // moment you zoom back out.
            //
            // NB: both icon-image and icon-size are DATA-DRIVEN off the feature's
            // `spotlight` PROPERTY (['get','spotlight']) — that IS allowed in layout
            // properties. What is NOT supported is `feature-state` in layout: a
            // `['feature-state', …]` size evaluates to null ("Expected value to be of
            // type number, but found null") and the whole layer silently stops
            // rendering. So keep these expressions property-based only; pin
            // hover/selection feedback stays on the sidebar (CSS), never on the icon.
            map.addLayer({
                id: 'fc-points',
                type: 'symbol',
                source: 'editions',
                minzoom: CLUSTER_UNTIL_ZOOM,
                layout: {
                    'icon-image': ['case', ['get', 'spotlight'], spotImg, 'fc-pin'],
                    'icon-anchor': 'bottom',   // base of the pin/flag sits on the exact coordinate
                    'icon-allow-overlap': true,
                    'icon-ignore-placement': true,
                    'icon-size': ['case', ['get', 'spotlight'], spotSize, PIN_BASE * pinScale]
                }
            });
        }

        // ---- map ↔ sidebar interactions ----
        function wireMapInteractions() {
            map.on('mouseenter', 'fc-points', function (e) {
                map.getCanvas().style.cursor = hoverCursor();
                if (isMobile()) return;
                var f = e.features && e.features[0];
                if (f) highlightYears(yearsOf(f), false);   // one venue pin lights up ALL its editions
            });
            map.on('mouseleave', 'fc-points', function () {
                map.getCanvas().style.cursor = '';
                if (isMobile()) return;
                clearHighlight();
            });
            map.on('click', 'fc-points', function (e) {
                var f = e.features && e.features[0];
                if (!f) return;
                var url = f.properties && f.properties.url;
                if (url) { window.open(url, '_blank', 'noopener'); return; }
                yearsOf(f).forEach(sassAtYear);   // no archive for this venue — sass every edition
            });

            // The single zoomed-out dot stands in for every edition: hovering it
            // lights them ALL up in the sidebar; clicking zooms past the threshold
            // so the individual pins take over.
            map.on('mouseenter', 'fc-all-pin', function () {
                map.getCanvas().style.cursor = hoverCursor();
                if (isMobile()) return;
                highlightYears(pins.map(function (p) { return p.year; }), false);
            });
            map.on('mouseleave', 'fc-all-pin', function () {
                map.getCanvas().style.cursor = '';
                if (isMobile()) return;
                clearHighlight();
            });
            map.on('click', 'fc-all-pin', function () {
                map.easeTo({ center: defaultCenter, zoom: CLUSTER_UNTIL_ZOOM + 1, padding: camPad() });
            });
        }

        function setState(year, state, on) {
            if (year == null) return;
            try { map.setFeatureState({ source: 'editions', id: year }, fcState(state, on)); } catch (e) {}
        }
        function fcState(state, on) { var o = {}; o[state] = on; return o; }

        // Light up one OR many editions in the sidebar (a cluster pin lights up all
        // of its co-located editions). Only flies the map when exactly one year is
        // highlighted (hovering/scrolling a single edition).
        function highlightYears(years, fly) {
            var arr = (years || []).map(Number).filter(function (y) { return !isNaN(y); });
            var key = arr.slice().sort(function (a, b) { return a - b; }).join(',');
            if (key === highlightKey) { if (fly && arr.length === 1) flyToYear(arr[0]); return; }
            clearHighlight();
            highlightKey = key;
            highlightedYears = arr;
            arr.forEach(function (year) {
                setState(year, 'hover', true);
                document.querySelectorAll('[data-fc-edition-year="' + year + '"]').forEach(function (b) {
                    b.classList.add('is-hovered');
                });
            });
            if (fly && arr.length === 1) flyToYear(arr[0]);
        }
        function highlightYear(year, fly) { highlightYears([year], fly); }
        function clearHighlight() {
            if (!highlightedYears.length) return;
            highlightedYears.forEach(function (year) {
                setState(year, 'hover', false);
                document.querySelectorAll('[data-fc-edition-year="' + year + '"]').forEach(function (b) {
                    b.classList.remove('is-hovered');
                });
            });
            highlightedYears = [];
            highlightKey = '';
        }
        function flyToYear(year) {
            var p = pinByYear(year);
            if (!p) return;
            map.flyTo({ center: [p.lon, p.lat], zoom: 8, speed: 4, padding: camPad() });
        }
        function pinByYear(year) {
            for (var i = 0; i < pins.length; i++) if (pins[i].year === year) return pins[i];
            return null;
        }
        // Parse a venue pin's comma-joined `years` property back into numbers.
        function yearsOf(f) {
            var raw = f && f.properties && f.properties.years;
            if (raw == null) return [];
            return String(raw).split(',').map(Number).filter(function (y) { return !isNaN(y); });
        }

        // Camera padding. Reserving space at the TOP pushes the globe DOWN so its
        // BOTTOM (~BOTTOM_HIDDEN of the box) is the part that's clipped. It
        // persists across camera ops, so the idle spin keeps the same frame. To
        // hide the TOP of the globe instead, move BOTTOM_HIDDEN onto `bottom:`.
        function camPad() {
            var h = box.clientHeight || Math.round(box.clientWidth * 0.7) || 0;
            return { top: Math.round(h * BOTTOM_HIDDEN), right: 0, bottom: 0, left: 0 };
        }
        // Resting zoom scaled to the box width. A MapLibre globe's on-screen size
        // is set by ZOOM (≈ proportional to 2^zoom), NOT by the container — so at a
        // FIXED zoom a narrower box just CROPS the globe instead of shrinking it
        // (the reported bug). We anchor DEFAULT_ZOOM to the width measured on load
        // (REST_REF_WIDTH) and shift the zoom by log2(width ratio): a half-width box
        // drops the zoom by 1, halving the globe so the WHOLE thing scales down and
        // the resting framing stays identical at any size.
        function restingZoom() {
            var w = box.clientWidth;
            if (!REST_REF_WIDTH || !w) return DEFAULT_ZOOM;
            var z = DEFAULT_ZOOM + Math.log2(w / REST_REF_WIDTH);
            return Math.max(0.5, Math.min(MAX_ZOOM, z));
        }
        function frameView() {
            map.jumpTo({ center: restCenter, zoom: restingZoom(), padding: camPad() });
        }
        function resetView() {
            clearHighlight();
            map.flyTo({ center: restCenter, zoom: restingZoom(), bearing: 0, pitch: 0, padding: camPad(), speed: 1.2 });
        }

        // ---- editions sidebar (desktop panel + mobile bar) ----
        var SASS = ['(Nope)', '(Boop)', '(So?)', '(Again)', '(Crickets)', '(Missed)'];
        function nextSass(cur) {
            var pool = cur ? SASS.filter(function (m) { return m !== cur; }) : SASS;
            return pool[Math.floor(Math.random() * pool.length)];
        }
        function sassAtYear(year) {
            document.querySelectorAll('[data-fc-edition-year="' + year + '"]').forEach(function (b) {
                var txt = b.querySelector('.fc-edition-text');
                if (!txt) return;
                /* Keep the label's MARKUP, not just its text. The year is wrapped
                 * in <span class="fc-num"> so it can be painted in the accent;
                 * stashing textContent and putting it back dropped that span, and
                 * the year stayed grey for the rest of the visit — every row that
                 * had ever been clicked went dull.
                 *
                 * The stash lives on the element rather than in a data-attribute:
                 * it is markup, and markup does not belong in an attribute. */
                if (b._sassHTML == null) b._sassHTML = txt.innerHTML;
                var msg = nextSass(txt.getAttribute('data-fc-sass') || '');
                txt.setAttribute('data-fc-sass', msg);
                txt.textContent = msg;              // the message itself is plain text
                clearTimeout(b._sassT);
                b._sassT = setTimeout(function () { txt.innerHTML = b._sassHTML; }, 1400);
            });
        }

        function wireSidebar() {
            document.querySelectorAll('[data-fc-edition-year]').forEach(function (btn) {
                var year = parseInt(btn.getAttribute('data-fc-edition-year'), 10);
                var url  = btn.getAttribute('data-fc-edition-url') || '';

                btn.addEventListener('mouseenter', function () {
                    if (isMobile()) return;
                    highlightYear(year, true);
                });
                btn.addEventListener('mouseleave', function () {
                    if (isMobile()) return;
                    clearHighlight();
                });
                // <a> rows (with a URL) navigate natively in a new tab. Only the
                // link-less <button> rows need the sass reply on click/tap.
                if (btn.tagName !== 'A') {
                    btn.addEventListener('click', function () {
                        if (url) { window.open(url, '_blank', 'noopener'); return; }
                        sassAtYear(year);
                    });
                }
            });

            // Mobile bar: no hover — the leftmost item under the scroll is the
            // "hovered" one. Updates as you scroll; a trailing spacer (added in
            // the template) lets the last item reach the highlight edge.
            var bar = document.querySelector('[data-fc-editions-mobile]');
            if (bar) {
                var raf = null;
                bar.addEventListener('scroll', function () {
                    if (!isMobile()) return;
                    if (raf) return;
                    raf = requestAnimationFrame(function () {
                        raf = null;
                        selectLeftmost(bar);
                    });
                }, { passive: true });
            }
        }
        function selectLeftmost(bar) {
            var label = bar.querySelector('.fc-editions-label');
            var refX = bar.getBoundingClientRect().left + (label ? label.getBoundingClientRect().width : 0) + 8;
            var best = null, bestDx = Infinity;
            bar.querySelectorAll('[data-fc-edition-year]').forEach(function (b) {
                var r = b.getBoundingClientRect();
                var dx = Math.abs(r.left - refX);
                if (r.right > refX - 4 && dx < bestDx) { bestDx = dx; best = b; }
            });
            if (best) {
                var year = parseInt(best.getAttribute('data-fc-edition-year'), 10);
                highlightYear(year, true);
            }
        }

        // ---- idle auto-rotation (globe spin) ----
        var lastInteraction = performance.now();
        var pointerOver = false;
        var visible = true;
        var askRepaint = null, owed = false, owedTimer = 0;
        // what hangs on the live map itself, made with it (see live)
        function hooks() {
        ['mousedown', 'wheel', 'touchstart', 'dragstart'].forEach(function (ev) {
            map.on(ev, function () { lastInteraction = performance.now(); });
        });
        /* A hand reaching for the globe — the pointer over it, a press, the
           wheel — gives it back to MapLibre BEFORE MapLibre hears of it
           (capture phase), so its drag or zoom starts from exactly what is on
           screen. The pointer resting on the globe holds the turn, as a row of
           speakers holds under the pointer. */
        ['pointerdown', 'wheel', 'touchstart', 'keydown'].forEach(function (ev) {
            mapEl.addEventListener(ev, reach, { capture: true, passive: true });
        });
        mapEl.addEventListener('pointerenter', function (e) {
            if (e.pointerType !== 'mouse') return;
            pointerOver = true;
            reach();
        });
        mapEl.addEventListener('pointerleave', function () {
            pointerOver = false;
            lastInteraction = performance.now();
        });
        // …and every move made by the page itself (the editions, the +/−/⌂)
        ['flyTo', 'easeTo', 'zoomIn', 'zoomOut', 'zoomTo'].forEach(function (name) {
            var orig = map[name];
            if (typeof orig !== 'function') return;
            map[name] = function () {
                if (lite && lite.active) lite.leave();
                return orig.apply(map, arguments);
            };
        });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                visible = entries[0].isIntersecting;
                if (visible) settleOwed();
            }, { rootMargin: '80px' }).observe(box);
        }
        /* OUT OF SIGHT, MapLibre draws nothing while the site makes its
           entrance (entering()): whatever it still has to do — a tile come in
           late, a sprite swapped, a graphics program to build for it — waits
           until the entrance is over, or until the globe comes into view. In
           Firefox a program being built held back every frame of the page
           for up to 1.5s: the loading screen froze, and its swipe was gone
           when the frames came back (measured). Every redraw MapLibre asks
           for goes through triggerRepaint(), its own included. */
        askRepaint = map.triggerRepaint;
        if (typeof askRepaint === 'function') {
            map.triggerRepaint = function () {
                if (entering() && !visible) { owe(); return; }
                return askRepaint.apply(map, arguments);
            };
        }
        }
        function reach() {
            lastInteraction = performance.now();
            dropStill();
            if (lite && lite.active) lite.leave();
        }
        function settleOwed() {
            if (!owed || (entering() && !visible)) return;
            owed = false;
            askRepaint.call(map);
        }
        function owe() {
            owed = true;
            if (owedTimer) return;
            (function check() {
                owedTimer = setTimeout(function () {
                    owedTimer = 0;
                    if (!owed) return;
                    if (entering() && !visible) { check(); return; }
                    settleOwed();
                }, 250);
            })();
        }
        /* The spin is STEP degrees a frame — the pace it has always had. It is
         * stepped by the clock rather than by counting frames: the screen's own
         * frame time is measured, so the globe turns exactly as fast as it did
         * on it, and the globe is then free to be drawn less often than every
         * frame without turning any slower. It is drawn every frame the screen
         * shows (no cap), and less often only where drawing it is slow — a machine with no GPU
         * draws the globe on the CPU, at the cost of most of a frame each time,
         * and drawing it every frame there was what made the whole page
         * stutter near it. The angle always follows the clock, so a slow
         * machine sees the same turn in coarser steps. */
        function startSpin() {
            if (reducedMotion) return;
            var IDLE_MS = 2500, STEP = 0.06;
            var gaps = [], prev = 0, lastStep = 0, slot = -1;
            /* Drawn on the CPU? A machine with no GPU (or one the browser will
             * not use) runs WebGL in software, and says so in the renderer's
             * name. There the globe is drawn 15 times a second. */
            var software = (function () {
                try {
                    var cv = map.getCanvas(), gl = cv.getContext('webgl2') || cv.getContext('webgl');
                    if (!gl) return true;
                    var ext = gl.getExtension('WEBGL_debug_renderer_info');
                    var name = String(gl.getParameter(ext ? ext.UNMASKED_RENDERER_WEBGL : gl.RENDERER));
                    return /swiftshader|basic render|llvmpipe|softpipe|software|warp/i.test(name);
                } catch (e) { return false; }
            })();
            function median(a) { var s = a.slice().sort(function (x, y) { return x - y; }); return s[s.length >> 1]; }
            /* While it turns by itself, the map's symbol fade is off. Every
             * move re-places the symbols and fades them for 300ms, so a globe
             * that never stops moving never stops redrawing either — every
             * frame, however seldom it is actually turned. Nothing on the
             * resting globe fades (its only symbols are the pins, always
             * shown); the fade is back the moment anyone touches the map, for
             * the zooms and drags it is there for. (A private setting: where a
             * MapLibre no longer has it, this does nothing.) */
            var fade = 0;
            function idleFade(off) {
                if (off && map._fadeDuration) { fade = map._fadeDuration; map._fadeDuration = 0; }
                else if (!off && fade && map._fadeDuration === 0) map._fadeDuration = fade;
            }
            function step(now) {
                if (prev) {
                    var gap = now - prev;
                    if (gap > 4 && gap < 100) { gaps.push(gap); if (gaps.length > 30) gaps.shift(); }
                }
                prev = now;
                if (lite && lite.capturing) { lastStep = 0; return; }   // a picture being taken: hold
                if (stillImg) { lastStep = 0; return; }                  // the still still standing in: hold, so it hands over the same view
                if (!visible || pointerOver || performance.now() - lastInteraction < IDLE_MS
                    || Math.abs(map.getZoom() - restZoom) > 0.35
                    || map.isMoving() || map.isZooming()) {
                    lastStep = 0; idleFade(false);
                    if (lite && lite.active && visible) lite.leave();
                    return;
                }
                idleFade(true);
                // at rest and alone: the GPU layer turns it from here (liteGlobe)
                if (lite === null && !software) lite = liteGlobe(map, mapEl, restingPin) || false;
                if (lite && lite.dead) lite = false;     // its GPU gone: MapLibre turns it again
                if (lite && !lite.active) { lastStep = 0; lite.enter(); return; }
                if (!lastStep) { lastStep = now; return; }
                // the screen's frame time, as frames actually come
                var frameMs = gaps.length ? Math.max(6, Math.min(50, median(gaps))) : 1000 / 60;
                // every frame; 15 draws a second on a page already running below
                // ~45 frames a second; and with no GPU, every other beat of the
                // page's 30-a-second beat (FC_SLOT, assets/wave-bg.js), so the
                // globe changes only on frames where everything else does
                var SLOT = window.FC_SLOT;
                if (software && SLOT) {
                    var s = Math.floor(now / (2 * SLOT));
                    if (s === slot) return;
                    slot = s;
                } else {
                    // every frame the screen shows (no cap) while they come on time
                    var every = software || frameMs > 22 ? 1000 / 15 : 0;
                    if (now - lastStep < every * 0.8) return;
                }
                var deg = STEP * (now - lastStep) / frameMs;
                lastStep = now;
                // Normal Earth-axis spin: pan the centre longitude so the globe
                // turns on the equator/meridian like a real planet. The editions
                // (all in Greece) rotate to the back for part of each turn and
                // return — the intended true-globe behaviour.
                if (lite && lite.active) { lite.turn(deg); return; }
                var c = map.getCenter();
                map.setCenter([c.lng + deg, c.lat]);
            }
            (function spin(now) {
                requestAnimationFrame(spin);
                step(now);
            })(performance.now());
        }

        // ---- auto-reset when the venue section leaves the active threshold ----
        function watchSectionLeave() {
            var sectionEl = box.closest('section');
            if (!sectionEl) return;
            var THRESH = 0.35, wasActive = null;
            function venueActive() {
                var secs = document.querySelectorAll('section');
                if (!secs.length) return false;
                var trigger = window.scrollY + window.innerHeight * THRESH;
                var activeId = null;
                secs.forEach(function (s) {
                    var top = s.getBoundingClientRect().top + window.scrollY;
                    if (top <= trigger) activeId = s.id;
                });
                return activeId === sectionEl.id;
            }
            function check() {
                // not while the loading screen is up: the page is scrolled
                // through behind it once (assets/loader/boot.js, tour()), and
                // nobody has moved the globe to put back
                var L = window.fcLoader;
                if (L && L.state === 'loading') { wasActive = null; return; }
                var a = venueActive();
                if (wasActive === null) { wasActive = a; return; }
                if (wasActive && !a) resetView();
                wasActive = a;
            }
            // rAF-throttled: check() walks every <section> and measures it, and
            // iOS fires scroll far more often than it paints — so unthrottled
            // this measured the whole page many times per frame, on the same
            // page as the mascot's own loop and the top bar's. Once per frame is
            // all a "have we left the venue section" test can ever need.
            var raf = 0;
            function onScroll() {
                if (raf) return;
                raf = requestAnimationFrame(function () { raf = 0; check(); });
            }
            window.addEventListener('scroll', onScroll, { passive: true });
            window.addEventListener('resize', onScroll);
            check();
        }

        var started = false;
        function start() { if (started) return; started = true; live(); }
        if (!still) { start(); return; }
        /* The still stands in: nothing for the loading screen to wait for, and
           the live map made when the venue is near (a screen away or closer)
           and nothing has moved for a moment (quiet) — or at once, at a press
           or a focus in the venue — never while the loading screen is up. */
        warmed(); pictured();
        var near = false, timer = 0;
        function maybe() {
            timer = 0;
            if (started || !near) return;
            var L = window.fcLoader;
            if ((L && L.state === 'loading') || !quiet()) { timer = setTimeout(maybe, 400); return; }
            if (window.requestIdleCallback) window.requestIdleCallback(start, { timeout: 1000 }); else setTimeout(start, 50);
        }
        /* Not on a touch screen. Making the map is seconds of work a phone does
           in one go (measured, slowed to a mid phone: 3.5s of stalls, up to
           0.7s at a time), and it fell exactly where the venue scrolls into
           view — the page and the mascot frozen through it. There the still
           stays the globe, and the live map is made when the venue is touched. */
        var touchOnly = window.matchMedia && window.matchMedia('(hover: none)').matches;
        if (touchOnly) { /* a press or a focus below */ }
        else if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                near = entries[0].isIntersecting;
                if (near && !timer) maybe();
            }, { rootMargin: '100% 0px' }).observe(box);
        } else { near = true; maybe(); }
        var sec = box.closest('section') || box;
        // On a touch screen a press is also how a page is scrolled — a thumb
        // flicking past the venue would make the map mid-scroll — so there it
        // is a TAP on the globe (a click, which a scroll never makes).
        if (touchOnly) box.addEventListener('click', start);
        else sec.addEventListener('pointerdown', start, { passive: true });
        sec.addEventListener('focusin', start);
    }

    /* ── THE GLOBE AT REST, ON THE GPU ─────────────────────────────────────────
     *
     * Turning by itself, the globe used to be drawn by MapLibre every frame: the
     * whole vector map — tiles covered, layers laid out, a draw for each layer of
     * each tile — on the page's main thread, for as long as it was on screen.
     * Measured: a fifth of the main thread on a fast desktop, nine tenths on a
     * phone (CPU slowed 4×), with frames of 25–400ms; the mascot, the trail and
     * every other moving thing stuttered for it.
     *
     * At rest the globe only ever turns about its axis — the same zoom, the same
     * latitude, the same framing. So MapLibre draws it a dozen times, once, at
     * longitudes 30° apart, behind this layer; each picture is laid back onto the
     * sphere's own longitude and latitude (an equirectangular "skin" on the GPU,
     * each point kept from the picture that saw it most squarely), and from then
     * on this layer draws the turning globe from that skin: one draw a frame, no
     * work on the main thread at all, while MapLibre sits still. It is MapLibre's
     * own picture — the colours, the lines, the pin — so nothing changes in look.
     *
     * The projection is not assumed, it is MEASURED off the map: the screen
     * distance MapLibre gives points at a set of angles from the centre is fitted
     * to a sphere seen in perspective, r(α) = A sin α / (B − cos α) — exact for a
     * perspective camera, two numbers — and the same two numbers lay the pictures
     * onto the skin and the skin back onto the screen.
     *
     * The moment anyone reaches for the globe — the pointer on it, a press, the
     * wheel, the +/−/⌂, an edition flown to — MapLibre is put back exactly where
     * the spin had got to and takes over, and this layer steps aside once it has
     * drawn. Back at rest and left alone, this layer takes over again. */
    function liteGlobe(map, mapEl, restingPin) {
        if (window.FC_SOFTWARE) return null;
        var cv = document.createElement('canvas');
        cv.setAttribute('aria-hidden', 'true');
        var cs = cv.style;
        cs.position = 'absolute'; cs.left = '0'; cs.top = '0'; cs.width = '100%'; cs.height = '100%';
        cs.pointerEvents = 'none'; cs.zIndex = '1'; cs.display = 'none';
        var gl = null;
        try {
            gl = cv.getContext('webgl2', { alpha: true, premultipliedAlpha: true, antialias: false, depth: false,
                stencil: false, preserveDrawingBuffer: false, failIfMajorPerformanceCaveat: true });
        } catch (e) { gl = null; }
        if (!gl) return null;
        // under MapLibre's own controls (the attribution), over its canvas
        var controls = mapEl.querySelector('.maplibregl-control-container');
        mapEl.insertBefore(cv, controls || null);

        function program(fsBody) {
            var vs = gl.createShader(gl.VERTEX_SHADER);
            gl.shaderSource(vs, '#version 300 es\nvoid main(){vec2 c=vec2(float((gl_VertexID<<1)&2),float(gl_VertexID&2));gl_Position=vec4(c*2.0-1.0,0.0,1.0);}');
            gl.compileShader(vs);
            var fs = gl.createShader(gl.FRAGMENT_SHADER);
            gl.shaderSource(fs, '#version 300 es\nprecision highp float;\n'
                + 'uniform vec4 uFit;\n'     // A, B, rmax, dpr  (A and rmax in css px)
                + 'uniform vec2 uC;\n'       // the sphere's centre on screen, css px
                + 'const float PI = 3.14159265358979;\n'
                + fsBody);
            gl.compileShader(fs);
            var p = gl.createProgram();
            gl.attachShader(p, vs); gl.attachShader(p, fs); gl.linkProgram(p);
            if (!gl.getProgramParameter(p, gl.LINK_STATUS)) {
                if (window.console) console.warn('[globe]', gl.getShaderInfoLog(fs));
                return null;
            }
            return p;
        }
        // The skin, from a picture: for each of its texels, where that point was
        // in the picture (if it was on the near side and not too close to the
        // rim), and how squarely it was seen — the depth, so the squarest wins.
        var bake = program(''
            + 'uniform sampler2D uShot;\n'
            + 'uniform vec2 uView;\n'     // the picture's size, css px
            + 'uniform vec2 uAt;\n'       // its centre: lat, lon (radians)
            + 'uniform vec2 uSkin;\n'     // the skin's size, texels
            + 'out vec4 o;\n'
            + 'void main(){\n'
            + '  float lon = (gl_FragCoord.x / uSkin.x) * 2.0 * PI - PI;\n'
            + '  float lat = PI * 0.5 - (gl_FragCoord.y / uSkin.y) * PI;\n'
            + '  float dl = lon - uAt.y;\n'
            + '  float ca = sin(uAt.x) * sin(lat) + cos(uAt.x) * cos(lat) * cos(dl);\n'
            + '  float a = acos(clamp(ca, -1.0, 1.0));\n'
            + '  if (a > 1.35) discard;\n'
            + '  float th = atan(sin(dl) * cos(lat), cos(uAt.x) * sin(lat) - sin(uAt.x) * cos(lat) * cos(dl));\n'
            + '  float r = uFit.x * sin(a) / (uFit.y - cos(a));\n'
            + '  if (r > uFit.z * 0.985) discard;\n'
            + '  vec2 p = uC + vec2(r * sin(th), -r * cos(th));\n'
            + '  if (p.x < 0.0 || p.y < 0.0 || p.x > uView.x || p.y > uView.y) discard;\n'
            + '  vec4 c = texture(uShot, p / uView);\n'
            + '  o = vec4(c.rgb * c.a, c.a);\n'
            + '  gl_FragDepth = a / PI;\n'
            + '}\n');
        // The turning globe, from the skin.
        var show = program(''
            + 'uniform sampler2D uSkinTex;\n'
            + 'uniform vec2 uAt;\n'       // the view's centre now: lat, lon (radians)
            + 'uniform vec2 uSize;\n'     // this canvas, css px
            + 'uniform vec3 uSea;\n'
            + 'uniform sampler2D uPin;\n'  // the resting pin's picture
            + 'uniform vec4 uPinBox;\n'    // where it stands now: left, top, width, height (css px)
            + 'uniform float uPinOn;\n'
            + 'out vec4 o;\n'
            + 'void main(){\n'
            + '  vec2 s = vec2(gl_FragCoord.x, uSize.y * uFit.w - gl_FragCoord.y) / uFit.w;\n'
            + '  vec4 pin = vec4(0.0);\n'
            + '  if (uPinOn > 0.5) {\n'
            + '    vec2 u = (s - uPinBox.xy) / uPinBox.zw;\n'
            + '    if (u.x >= 0.0 && u.y >= 0.0 && u.x <= 1.0 && u.y <= 1.0) pin = texture(uPin, u);\n'
            + '  }\n'
            + '  vec2 q = s - uC;\n'
            + '  float r = length(q);\n'
            + '  float aa = 1.0;\n'
            // a pixel past the rim, so nothing of MapLibre's own rim shows round it
            + '  float edge = clamp((uFit.z + 1.0 - r) / aa + 0.5, 0.0, 1.0);\n'
            + '  if (edge <= 0.0) { if (pin.a <= 0.0) discard; o = pin; return; }\n'
            + '  float rr = min(r, uFit.z);\n'
            + '  float h = sqrt(uFit.x * uFit.x + rr * rr);\n'
            + '  float a = asin(clamp(rr * uFit.y / h, -1.0, 1.0)) - atan(rr, uFit.x);\n'
            + '  float th = atan(q.x, -q.y);\n'
            + '  float lat = asin(clamp(sin(uAt.x) * cos(a) + cos(uAt.x) * sin(a) * cos(th), -1.0, 1.0));\n'
            + '  float lon = uAt.y + atan(sin(th) * sin(a) * cos(uAt.x), cos(a) - sin(uAt.x) * sin(lat));\n'
            + '  vec2 uv = vec2(fract((lon + PI) / (2.0 * PI)), 0.5 - lat / PI);\n'
            + '  vec4 c = texture(uSkinTex, uv);\n'
            + '  vec3 col = c.a > 0.5 ? c.rgb / max(c.a, 1e-3) : uSea;\n'
            + '  o = pin + vec4(col * edge, edge) * (1.0 - pin.a);\n'
            + '}\n');
        if (!bake || !show) { cv.remove(); return null; }
        // uniform locations, looked up once each (not every frame)
        var locs = [{}, {}];
        var U = function (p, n) {
            var c = locs[p === bake ? 0 : 1];
            return n in c ? c[n] : (c[n] = gl.getUniformLocation(p, n));
        };

        var maxTex = gl.getParameter(gl.MAX_TEXTURE_SIZE) || 4096;
        var skin = null, depth = null, fbo = null, skinW = 0, skinH = 0;
        var shot = gl.createTexture();
        var fit = null;          // { A, B, rmax, cx, cy, lat0 }
        var taken = {};          // longitudes (rounded) already laid onto the skin
        var queue = [];
        var active = false;      // this layer is what is seen
        var lon = 0;             // the view's centre longitude now, degrees
        var internal = false;    // our own jumps, never a hand
        var capturing = false;
        var sea = [0.788, 0.78, 0.749];   // the sea's grey, for anything not yet seen

        function makeSkin(w) {
            if (skin && w === skinW) return;
            if (skin) { gl.deleteTexture(skin); gl.deleteRenderbuffer(depth); gl.deleteFramebuffer(fbo); }
            skinW = w; skinH = w / 2;
            skin = gl.createTexture();
            gl.bindTexture(gl.TEXTURE_2D, skin);
            gl.texStorage2D(gl.TEXTURE_2D, 1 + Math.floor(Math.log2(skinW)), gl.RGBA8, skinW, skinH);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.REPEAT);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
            depth = gl.createRenderbuffer();
            gl.bindRenderbuffer(gl.RENDERBUFFER, depth);
            gl.renderbufferStorage(gl.RENDERBUFFER, gl.DEPTH_COMPONENT16, skinW, skinH);
            fbo = gl.createFramebuffer();
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbo);
            gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, skin, 0);
            gl.framebufferRenderbuffer(gl.FRAMEBUFFER, gl.DEPTH_ATTACHMENT, gl.RENDERBUFFER, depth);
            gl.viewport(0, 0, skinW, skinH);
            gl.clearColor(0, 0, 0, 0);
            gl.clearDepth(1);
            gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            taken = {};
        }

        /* The projection, measured: where MapLibre puts points 10°…70° from the
           view's centre, due south of it, fitted to r(α) = A sin α / (B − cos α). */
        function measure() {
            var c = map.getCenter();
            var p0 = map.project(c);
            var rad = Math.PI / 180;
            var s11 = 0, s12 = 0, s22 = 0, t1 = 0, t2 = 0;
            for (var d = 10; d <= 70; d += 10) {
                var lat = c.lat - d;
                if (lat < -89) break;
                var p = map.project([c.lng, lat]);
                var r = Math.hypot(p.x - p0.x, p.y - p0.y);
                var a = d * rad;
                // r B − A sin a = r cos a: least squares for (B, A)
                var u = r, v = -Math.sin(a), y = r * Math.cos(a);
                s11 += u * u; s12 += u * v; s22 += v * v; t1 += u * y; t2 += v * y;
            }
            var det = s11 * s22 - s12 * s12;
            if (!det) return null;
            var B = (t1 * s22 - t2 * s12) / det;
            var A = (s11 * t2 - s12 * t1) / det;
            if (!(A > 0 && B > 1)) return null;
            return { A: A, B: B, rmax: A / Math.sqrt(B * B - 1), cx: p0.x, cy: p0.y, lat0: c.lat };
        }

        function size() {
            var dpr = Math.min(3, window.devicePixelRatio || 1);
            var w = Math.round(mapEl.clientWidth * dpr), h = Math.round(mapEl.clientHeight * dpr);
            if (cv.width !== w) cv.width = w;
            if (cv.height !== h) cv.height = h;
            return dpr;
        }

        /* One picture onto the skin: MapLibre's canvas, read in the very task it
           was drawn in (its drawing buffer is not kept past it). */
        function lay(atLon) {
            var src = map.getCanvas();
            gl.bindTexture(gl.TEXTURE_2D, shot);
            gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, src);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
            gl.bindFramebuffer(gl.FRAMEBUFFER, fbo);
            gl.viewport(0, 0, skinW, skinH);
            gl.enable(gl.DEPTH_TEST);
            gl.depthFunc(gl.LESS);
            gl.useProgram(bake);
            gl.uniform4f(U(bake, 'uFit'), fit.A, fit.B, fit.rmax, 1);
            gl.uniform2f(U(bake, 'uC'), fit.cx, fit.cy);
            gl.uniform2f(U(bake, 'uView'), mapEl.clientWidth, mapEl.clientHeight);
            gl.uniform2f(U(bake, 'uAt'), fit.lat0 * Math.PI / 180, atLon * Math.PI / 180);
            gl.uniform2f(U(bake, 'uSkin'), skinW, skinH);
            gl.uniform1i(U(bake, 'uShot'), 0);
            gl.activeTexture(gl.TEXTURE0);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
            gl.disable(gl.DEPTH_TEST);
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            gl.bindTexture(gl.TEXTURE_2D, skin);
            gl.generateMipmap(gl.TEXTURE_2D);
            taken[Math.round(((atLon % 360) + 360) % 360)] = true;
        }

        /* MapLibre to a longitude, behind this layer, and the picture laid on
           once every tile of it is in and drawn. The resting pin is left out of
           the pictures — on the skin it would be squashed as the globe turned —
           and drawn by this layer itself, upright and its own size, as
           MapLibre draws it. */
        var pending = null;
        function pinLayer(show) {
            var pin = restingPin && restingPin();
            if (!pin) return;
            try { map.setLayoutProperty(pin.layer, 'visibility', show ? 'visible' : 'none'); } catch (e) {}
        }
        function cancel() {
            if (!pending) return;
            map.off('render', pending);
            pending = null;
            capturing = false;
            pinLayer(true);
        }
        function take(atLon, done) {
            capturing = true;
            pinLayer(false);
            internal = true;
            map.jumpTo({ center: [atLon, fit.lat0] });
            internal = false;
            /* Read in the 'render' event — fired in the same task as the draw, so
               the canvas still holds THIS frame. ('idle' can come in a later task,
               after the frame has been handed to the screen, and the canvas read
               there was an older picture at another longitude.) Only a frame with
               every tile of the view in it counts; until then, the next draw. */
            var tries = 0;
            function onRender() {
                /* A hand on the page again (a scroll, the pointer): the picture
                   is put off — no more frames asked for — and taken again, the
                   same one, in the next quiet moment. Left to finish, a view
                   waiting for its tiles had MapLibre draw on every frame of
                   the scroll. */
                if (tries > 0 && !quiet()) {
                    map.off('render', onRender); pending = null; capturing = false;
                    pinLayer(true);
                    (function again() {
                        if (dead) return;
                        if (!done && !active) { queue.unshift(atLon); return; }
                        if (capturing || !quiet()) { setTimeout(again, 300); return; }
                        take(atLon, done);
                    })();
                    return;
                }
                var c = map.getCenter();
                var there = Math.abs(wrap180(c.lng - atLon)) < 1e-6 && Math.abs(c.lat - fit.lat0) < 1e-6;
                // never left asking for frames: a view that cannot be had (moved
                // under it) or whose tiles will not come is given up after 4s
                if (++tries > 240) {
                    map.off('render', onRender); pending = null; capturing = false;
                    if (done) done(); else next();
                    return;
                }
                if (!there || !map.areTilesLoaded()) { map.triggerRepaint(); return; }
                map.off('render', onRender);
                pending = null;
                try { lay(atLon); } catch (e) {}
                capturing = false;
                if (done) done();     // the first picture's start() asks for the next one itself
                else next();
            }
            pending = onRender;
            map.on('render', onRender);
            map.triggerRepaint();
        }
        function wrap180(d) { return ((((d + 180) % 360) + 360) % 360) - 180; }
        function lonKey(l) { return Math.round(((l % 360) + 360) % 360); }
        /* One picture at a time, in the page's quiet moments — never two asked
           for at once (they would fight over where MapLibre is). */
        var scheduled = false;
        function next() {
            if (capturing || scheduled || !queue.length) return;
            var at = queue.shift();
            if (taken[lonKey(at)]) { next(); return; }
            scheduled = true;
            var idle = window.requestIdleCallback || function (fn) { return setTimeout(fn, 120); };
            idle(function () {
                scheduled = false;
                /* not while a hand is on the page (a scroll going past the
                   globe, the pointer moving): one picture is one whole MapLibre
                   drawing, 10–160ms, and a deadline let them through in the
                   middle of a scroll — 200ms of every second of it, measured */
                if (!quiet()) { queue.unshift(at); setTimeout(next, 300); return; }
                if (active && !capturing) take(at); else queue.unshift(at);
            }, { timeout: 600 });
        }

        function draw() {
            var dpr = size();
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            gl.viewport(0, 0, cv.width, cv.height);
            gl.clearColor(0, 0, 0, 0);
            gl.clear(gl.COLOR_BUFFER_BIT);
            gl.useProgram(show);
            gl.uniform4f(U(show, 'uFit'), fit.A, fit.B, fit.rmax, dpr);
            gl.uniform2f(U(show, 'uC'), fit.cx, fit.cy);
            gl.uniform2f(U(show, 'uAt'), fit.lat0 * Math.PI / 180, lon * Math.PI / 180);
            gl.uniform2f(U(show, 'uSize'), mapEl.clientWidth, mapEl.clientHeight);
            gl.uniform3f(U(show, 'uSea'), sea[0], sea[1], sea[2]);
            gl.uniform1i(U(show, 'uSkinTex'), 0);
            gl.activeTexture(gl.TEXTURE0);
            gl.bindTexture(gl.TEXTURE_2D, skin);
            placePin();
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        /* The pin: where its venue is now, by the same measured projection, and
           only while it is on the near side — past the rim MapLibre hides it. */
        var pinTex = gl.createTexture(), pinKey = '';
        function placePin() {
            var pin = restingPin && restingPin();
            var on = 0;
            if (pin) {
                if (pin.key !== pinKey) {
                    pinKey = pin.key;
                    gl.activeTexture(gl.TEXTURE1);
                    gl.bindTexture(gl.TEXTURE_2D, pinTex);
                    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
                    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, pin.src);
                    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
                    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
                    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
                    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
                    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
                }
                var R = Math.PI / 180, la0 = fit.lat0 * R, la = pin.lngLat[1] * R, dl = (pin.lngLat[0] - lon) * R;
                var a = Math.acos(Math.max(-1, Math.min(1, Math.sin(la0) * Math.sin(la) + Math.cos(la0) * Math.cos(la) * Math.cos(dl))));
                if (a < Math.acos(1 / fit.B)) {
                    var th = Math.atan2(Math.sin(dl) * Math.cos(la), Math.cos(la0) * Math.sin(la) - Math.sin(la0) * Math.cos(la) * Math.cos(dl));
                    var r = fit.A * Math.sin(a) / (fit.B - Math.cos(a));
                    var x = fit.cx + r * Math.sin(th), y = fit.cy - r * Math.cos(th);
                    // anchored at its foot, as 'icon-anchor': 'bottom'
                    gl.uniform4f(U(show, 'uPinBox'), x - pin.w / 2, y - pin.h, pin.w, pin.h);
                    on = 1;
                }
            }
            gl.uniform1f(U(show, 'uPinOn'), on);
            gl.uniform1i(U(show, 'uPin'), 1);
            gl.activeTexture(gl.TEXTURE1);
            gl.bindTexture(gl.TEXTURE_2D, pinTex);
            gl.activeTexture(gl.TEXTURE0);
        }

        var key = '';
        var dead = false;
        var api = {
            /* Take over from MapLibre: it is at rest and nobody is touching it.
               The first picture is the view as it stands, so the switch cannot
               be seen; the rest are taken 30° apart behind it, ahead of the turn
               first. `cb` once this layer is what is seen. */
            enter: function (cb) {
                if (dead || active || capturing) return;
                var f = measure();
                if (!f) return;
                var c = map.getCenter();
                var k = [Math.round(mapEl.clientWidth), Math.round(mapEl.clientHeight), map.getZoom().toFixed(3), f.lat0.toFixed(3)].join('|');
                var dpr = Math.min(3, window.devicePixelRatio || 1);
                var want = Math.min(4096, maxTex, Math.pow(2, Math.ceil(Math.log2(Math.max(1024, 7.6 * f.A / (f.B - 1) * dpr)))));
                if (k !== key) { key = k; makeSkin(want); taken = {}; gl.bindFramebuffer(gl.FRAMEBUFFER, fbo); gl.clearColor(0, 0, 0, 0); gl.clearDepth(1); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); gl.bindFramebuffer(gl.FRAMEBUFFER, null); }
                fit = f;
                lon = c.lng;
                var start = function () {
                    active = true;
                    pinLayer(false);     // this layer draws the pin while it is seen
                    draw();
                    cv.style.display = 'block';
                    queue = [];
                    for (var s = 1; s < 12; s++) queue.push(lon + 30 * s);
                    next();
                    if (cb) cb();
                };
                // the whole skin already taken at this size: straight in, no picture
                if (Object.keys(taken).length >= 12) { start(); return; }
                take(lon, start);
            },
            /* Hand back: MapLibre to exactly where the turn has got to, and this
               layer away once MapLibre has drawn it. */
            leave: function () {
                cancel();
                pinLayer(true);
                if (!active) return;
                active = false;
                queue = [];
                internal = true;
                map.jumpTo({ center: [lon, fit.lat0] });
                internal = false;
                map.once('render', function () {
                    requestAnimationFrame(function () { if (!active) cv.style.display = 'none'; });
                });
                map.triggerRepaint();
            },
            /* The pictures taken AHEAD — straight after the map has loaded, while
               the globe is out of sight (or under the loading screen) — so the
               moment it is scrolled to, this layer takes over with nothing left
               to do: no pictures, no shaders to build, no tiles to fetch, in the
               middle of a scroll. MapLibre is put back to rest after. */
            prepare: function (canSee, finished) {
                finished = finished || function () {};
                if (dead || active || capturing) { finished(); return; }
                var f = measure();
                if (!f) { finished(); return; }
                var c = map.getCenter();
                var k = [Math.round(mapEl.clientWidth), Math.round(mapEl.clientHeight), map.getZoom().toFixed(3), f.lat0.toFixed(3)].join('|');
                if (k === key && Object.keys(taken).length >= 12) { finished(); return; }
                var dpr = Math.min(3, window.devicePixelRatio || 1);
                key = k;
                makeSkin(Math.min(4096, maxTex, Math.pow(2, Math.ceil(Math.log2(Math.max(1024, 7.6 * f.A / (f.B - 1) * dpr))))));
                gl.bindFramebuffer(gl.FRAMEBUFFER, fbo); gl.clearColor(0, 0, 0, 0); gl.clearDepth(1);
                gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); gl.bindFramebuffer(gl.FRAMEBUFFER, null);
                fit = f;
                var home = [c.lng, c.lat], s = 0;
                (function one() {
                    // stop the moment the globe could be seen moving: the rest is
                    // taken behind this layer once it is showing (enter)
                    if (s >= 12 || dead || active || (canSee && canSee())) {
                        pinLayer(true);
                        if (!active) { internal = true; map.jumpTo({ center: home }); internal = false; }
                        finished();
                        return;
                    }
                    if (!quiet()) { setTimeout(one, 300); return; }
                    take(home[0] + 30 * s++, one);
                })();
            },
            turn: function (deg) { lon += deg; if (!dead) draw(); },
            get active() { return active; },
            get internal() { return internal; },
            get capturing() { return capturing; },
            get dead() { return dead; }
        };
        /* The graphics card can take the canvas back (a driver reset, too little
           memory): MapLibre is put straight back where the turn had got to, and
           turns the globe itself again from then on. */
        cv.addEventListener('webglcontextlost', function (e) {
            e.preventDefault();
            api.leave();
            dead = true;
            cv.remove();
        });
        return api;
    }

    /* MapLibre writes its container's classes on every frame it draws — the
     * same classes each time, but each write is a DOM mutation, and the page's
     * Tailwind build watches every class on the page and rescans on each one:
     * 60 to 144 rescans a second for as long as the globe turned. Here only a
     * real change gets through; one that changes nothing is dropped. */
    function quietClassList(el) {
        var cl = el.classList, add = cl.add, remove = cl.remove;
        cl.add = function () {
            for (var i = 0; i < arguments.length; i++) {
                if (!cl.contains(arguments[i])) return add.apply(cl, arguments);
            }
        };
        cl.remove = function () {
            for (var i = 0; i < arguments.length; i++) {
                if (cl.contains(arguments[i])) return remove.apply(cl, arguments);
            }
        };
    }

    /* MapLibre follows every mouse move on the WHOLE page, to carry on a drag
       that leaves the map — and measures the map's box for each one: a forced
       style and layout pass per move, wherever the pointer is, the map on
       screen or not (with the hover changes of the hero, 8–40ms a move,
       measured). That is only ever needed while a drag that began on the map is
       under way, so it listens only then: from a press on the map to the next
       release anywhere. */
    function quietWindowMoves(map) {
        var hm = map.handlers, el = map.getCanvasContainer();
        if (!hm || typeof hm.handleWindowEvent !== 'function' || !el) return;
        var doc = el.ownerDocument || document, f = hm.handleWindowEvent, on = true;
        function stop() { if (on) { doc.removeEventListener('mousemove', f, { capture: true }); on = false; } }
        function go() { if (!on) { doc.addEventListener('mousemove', f, { capture: true }); on = true; } }
        stop();
        el.addEventListener('mousedown', go, true);
        doc.addEventListener('mouseup', function () { if (on) setTimeout(stop, 0); }, true);
        window.addEventListener('blur', stop);
    }

    function computeCenter(pins, venueLat, venueLon) {
        if (!isNaN(venueLat) && !isNaN(venueLon)) return [venueLon, venueLat];
        var cur = null, i;
        for (i = 0; i < pins.length; i++) if (pins[i].spotlight) { cur = pins[i]; break; }
        if (cur) return [cur.lon, cur.lat];
        if (pins.length) {
            var la = 0, lo = 0;
            for (i = 0; i < pins.length; i++) { la += pins[i].lat; lo += pins[i].lon; }
            return [lo / pins.length, la / pins.length];
        }
        return [23.73, 37.98]; // Athens fallback
    }

    // Collapse editions that share a venue into ONE marker per venue, so the map
    // shows a single pin no matter how many years a city hosted. Grouping is by
    // EXACT coordinate equality: only editions whose lat AND lon match to the last
    // digit merge (the admin stores them as the same decimal string, so identical
    // venues parse to identical numbers). Two distinct spots in the same city —
    // even a few metres apart — stay separate pins. Each marker keeps:
    //   • years   — every edition year at this venue, so a hover can light them
    //               ALL up in the sidebar at once (see yearsOf / highlightYears);
    //   • lat/lon — the shared coordinate (identical → exactly that point);
    //   • url     — a representative archive link (the most recent edition that
    //               has one) for a click on the merged pin;
    //   • id      — the venue's latest year: unique per venue and stable across
    //               reloads, used as the GeoJSON feature id.
    // Groups of one (Patras, Syros, Larissa, Piraeus…) become a one-year marker.
    // Does NOT mutate pins (it returns a fresh markers array), so fly-to and the
    // sidebar keep working off the original per-edition coordinates.
    function groupColocated(pins) {
        var groups = [];
        pins.forEach(function (p) {
            for (var i = 0; i < groups.length; i++) {
                var a = groups[i][0];
                if (p.lat === a.lat && p.lon === a.lon) { groups[i].push(p); return; }
            }
            groups.push([p]);
        });
        return groups.map(function (g) {
            g.sort(function (x, y) { return x.year - y.year; });
            var n = g.length, spotlight = false, url = '', k;
            for (k = 0; k < n; k++) {
                if (g[k].spotlight) spotlight = true;
            }
            // Click target for the merged pin: the most recent edition that
            // actually has an archive link.
            for (k = n - 1; k >= 0; k--) { if (g[k].url) { url = g[k].url; break; } }
            return {
                lat:       g[0].lat,        // identical across the group by definition
                lon:       g[0].lon,
                years:     g.map(function (p) { return p.year; }),
                city:      g[n - 1].city,
                url:       url,
                spotlight: spotlight,       // any spotlighted edition marks the whole venue pin
                id:        g[n - 1].year     // unique, stable marker id (the venue's latest year)
            };
        });
    }

    function buildControls(box, map, defaultCenter, defaultZoom, resetView) {
        var ctrlGap = 'clamp(8px, 1.5vw, 16px)';
        var controls = document.createElement('div');
        controls.style.position = 'absolute';
        controls.style.left = ctrlGap;
        controls.style.bottom = ctrlGap;
        controls.style.display = 'flex';
        controls.style.flexDirection = 'row';
        controls.style.gap = '4px';
        controls.style.alignItems = 'center';
        controls.style.zIndex = '2';
        controls.style.fontFamily = 'JetBrains Mono, ui-monospace, monospace';
        controls.style.fontSize = '14px';
        // cursor uses the custom-pointer variable rather than a literal
        // `pointer`: this is an INLINE style, which outranks every stylesheet,
        // so a literal here would pin the system hand onto the map controls no
        // matter what FOSSCOMM → Cursor is set to.
        var btnStyle = 'border:1px solid var(--ink-faint);background:#FAFAF7;color:var(--ink);width:28px;height:28px;line-height:1;cursor:var(--fc-cur-pointer, pointer);padding:0;font-family:inherit;font-size:inherit;';
        function mk(label, aria, fn) {
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('style', btnStyle);
            b.setAttribute('aria-label', aria);
            b.textContent = label;
            b.addEventListener('click', fn);
            controls.appendChild(b);
            return b;
        }
        mk('+', 'Zoom in', function () { map.zoomIn(); });
        mk('−', 'Zoom out', function () { map.zoomOut(); });
        mk('⌂', 'Reset view', function () { resetView(); });
        box.appendChild(controls);
    }
})();
