/* FOSSCOMM 2026 — where a picture is ink: its alpha as a 64×64 map.
 *
 * The rows (speakers, communities, news, sponsors) and the hero's team light a
 * card only while the pointer is on an opaque pixel of its picture, not on the air round a cut-out.
 * Each used to read that alpha by drawing the picture into a small canvas the
 * first time the pointer came onto it: a full-size portrait decoded on the
 * spot, in the middle of the frame — 17–20ms, once for every copy of every
 * card a looping row carries (measured), felt as the row catching as the
 * pointer crossed the photos.
 *
 * Here the map is made AHEAD, off the page's thread: the file is fetched (from
 * the browser's cache — the loading screen has already brought it in) and
 * decoded straight to 64×64 by createImageBitmap, then read. One map per
 * picture, shared by every copy of it. Asked for a picture whose map is not
 * ready yet, it says so (undefined) and has it made; the caller counts the
 * whole box for that moment.
 *
 *   window.fcAlphaMap(img)  → Uint8ClampedArray (RGBA, 64×64) | null (cannot
 *                             be read: the whole box counts) | undefined (soon)
 *   window.fcAlphaMap.warm(imgs)  — make these now, one after another; a
 *                             promise, settled once they are all made
 */
(function () {
    'use strict';
    if (window.fcAlphaMap) return;

    var GRID = 64;
    var maps = new Map();         // url → map | null
    var making = new Map();       // url → promise

    function urlOf(img) { return img && (img.currentSrc || img.src) || ''; }

    function read(source) {
        var c = document.createElement('canvas');
        c.width = c.height = GRID;
        var ctx = c.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(source, 0, 0, GRID, GRID);
        return ctx.getImageData(0, 0, GRID, GRID).data;
    }

    function make(url) {
        if (making.has(url)) return making.get(url);
        var p;
        if (window.createImageBitmap && window.fetch && /^(https?:|\/)/.test(url) && url.indexOf(location.origin) === 0) {
            p = fetch(url, { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.blob(); })
                .then(function (blob) {
                    return createImageBitmap(blob, { resizeWidth: GRID, resizeHeight: GRID, resizeQuality: 'medium' });
                })
                .then(function (bmp) {
                    var map = read(bmp);
                    if (bmp.close) bmp.close();
                    return map;
                })
                .catch(function () { return null; });
        } else {
            // another origin: it would taint the canvas anyway
            p = Promise.resolve(null);
        }
        p = p.then(function (map) { maps.set(url, map); making.delete(url); return map; });
        making.set(url, p);
        return p;
    }

    function fcAlphaMap(img) {
        var url = urlOf(img);
        if (!url) return null;
        if (maps.has(url)) return maps.get(url);
        make(url);
        return undefined;
    }

    // one at a time, in idle moments, so the page's own work comes first
    fcAlphaMap.warm = function (imgs) {
        var urls = [];
        Array.prototype.forEach.call(imgs || [], function (img) {
            var u = urlOf(img);
            if (u && !maps.has(u) && urls.indexOf(u) < 0) urls.push(u);
        });
        var idle = window.requestIdleCallback || function (f) { return setTimeout(f, 30); };
        // settles once every map is made
        return new Promise(function (done) {
            (function next() {
                var u = urls.shift();
                if (!u) { done(); return; }
                idle(function () { make(u).then(next, next); }, { timeout: 1000 });
            })();
        });
    };

    window.fcAlphaMap = fcAlphaMap;

    /* Every picture a row tests, as soon as the page has loaded — and the
       loading screen waits for them (window.fcWarming, assets/loader/boot.js):
       made while it is up, not as its layers sweep away. */
    var warmed = function () {};
    (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) {
        warmed = r;
        setTimeout(r, 8000);         // whatever happens
    }));
    function warmAll() {
        fcAlphaMap.warm(document.querySelectorAll('.fc-spk-shot, .fc-com-logo, .fc-news-media img, .fc-belt-box img, .fc-person-photo:not(.is-lit) .fc-person-shot')).then(warmed);
    }
    if (document.readyState === 'complete') warmAll();
    else window.addEventListener('load', warmAll, { once: true });
})();
