/**
 * The page's half of the mascot who lives in a worker (assets/mascot/js/worker.js).
 *
 * On a phone — a screen with no hover — the mascot runs and draws himself in a
 * worker, so nothing the page is busy with (its pictures being decoded and
 * painted as they come into view, a long script) can stop him. This side does
 * only what needs the page:
 *   – hands the worker his canvas, and the window's size, scroll and visibility;
 *   – takes the hand: a touch on him, on a see-through box that follows him
 *     (`touch-action: none`, so a finger that starts on him does not scroll the
 *     page), tested against his drawn pixels exactly as main.js tests them, and
 *     forwarded; the keys too;
 *   – knows which section is on screen (sections.js, as before) and says so;
 *   – gives the loading screen the same mascot it always had: openingPlan()
 *     (answered here, at once, from the same sheets), openAt(), release(),
 *     arrive(), `arrived` and `body` — kept up to date from every frame he draws.
 *
 * Anything that fails before he is ready, and the page falls back to the mascot
 * drawn as part of the page (boot.js): never no mascot.
 */
import { readConfig } from './config.js';
import { Machine } from './machine.js';
import { buildClip, isSolidPixel } from './sheet.js';
import { createSections } from './sections.js';

const MODULES = ['main.js', 'config.js', 'view.js', 'machine.js', 'particles.js', 'input.js',
    'sections.js', 'sheet.js', 'physics.js', 'animator.js'];
const READY_WITHIN_MS = 8000;

/** A phone (no hover), and a browser that can hand a canvas to a worker. */
export function canUseWorker() {
    try {
        return typeof Worker === 'function'
            && typeof OffscreenCanvas === 'function'
            && typeof createImageBitmap === 'function'
            && typeof HTMLCanvasElement.prototype.transferControlToOffscreen === 'function'
            && !!(window.matchMedia && window.matchMedia('(hover: none)').matches);
    } catch {
        return false;
    }
}

/* The page resolves the modules through its import map (mascot.php): the
   worker gets them at the versioned URLs. */
function resolveModule(name) {
    try {
        if (import.meta.resolve) return import.meta.resolve('./' + name);
    } catch { /* fall through */ }
    return new URL('./' + name, import.meta.url).href;
}

export function createWorkerMascot(root, rawConfig, options = {}) {
    const config = readConfig(rawConfig);
    const reduced = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const arrival = options && options.arrival === 'wait' ? 'wait' : 'drop';
    const artFlip = config.artFacing === 'right' ? 1 : -1;

    const canvas = document.createElement('canvas');
    canvas.className = 'fcm-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    const hit = document.createElement('div');
    hit.className = 'fcm-hit';
    root.appendChild(canvas);
    root.appendChild(hit);

    let worker = null;
    let snap = null;                      // his last drawn frame
    let scale = 1;
    let arrived = false;
    let pick = null;                      // the Opening openingPlan() chose
    const opened = new Map();             // openAt id → resolve
    let openId = 0;
    const body = { x: 0, y: 0, width: 0, height: 0, angle: 0, facing: 1 };
    const listeners = [];
    let sections = null;

    function on(target, type, fn, opts) {
        target.addEventListener(type, fn, opts);
        listeners.push(() => target.removeEventListener(type, fn, opts));
    }
    function send(msg, transfer) { if (worker) worker.postMessage(msg, transfer || []); }

    function viewport() {
        const doc = document.documentElement;
        const vv = window.visualViewport;
        return {
            t: 'viewport',
            cw: doc.clientWidth, ch: doc.clientHeight,
            iw: window.innerWidth, ih: window.innerHeight,
            vvw: vv ? vv.width : window.innerWidth, vvh: vv ? vv.height : window.innerHeight, vvs: vv ? vv.scale : 1,
            // the canvas is as tall as the window ever gets (100lvh): the bars sliding never resize it
            cssW: canvas.clientWidth || doc.clientWidth, cssH: canvas.clientHeight || window.innerHeight,
            dpr: window.devicePixelRatio || 1,
        };
    }

    /* ── his sheets here too: for the hand's test, and openingPlan ───────── */
    const machine = new Machine(config, null);
    const byUrl = new Map();
    const sheets = Promise.all([
        machine.load(),
        Promise.all(config.sections.map((row) => buildClip(row))),
    ]).then(([, reactions]) => {
        for (const list of Object.values(machine.clips)) for (const c of list || []) byUrl.set(c.url, c);
        for (const c of reactions) if (c) byUrl.set(c.url, c);
    });

    /** main.js's hitTest, from his last drawn frame. */
    function onHim(clientX, clientY) {
        const s = snap;
        if (!s || !s.url || !s.vis) return false;
        const clip = byUrl.get(s.url);
        if (!clip) return true;
        const dx = clientX - s.x;
        const dy = clientY - s.y;
        const rad = (-s.angle * Math.PI) / 180;
        const cos = Math.cos(rad);
        const sin = Math.sin(rad);
        let lx = dx * cos - dy * sin;
        const ly = dx * sin + dy * cos;
        if (s.facing * artFlip < 0) lx = -lx;
        const sh = clip.frameH * s.scale;
        const centreOffsetY = (s.h - sh) / 2;
        const u = lx / s.scale + clip.frameW / 2;
        const v = (ly - centreOffsetY) / s.scale + clip.frameH / 2;
        return isSolidPixel(clip, s.cell, u, v);
    }

    /* ── the hand ──────────────────────────────────────────────────────── */
    let held = null;
    function down(e) {
        if (held !== null || !snap || !snap.grabbable) return;
        if (e.button !== undefined && e.button !== 0) return;
        if (!onHim(e.clientX, e.clientY)) return;
        held = e.pointerId;
        try { hit.setPointerCapture(e.pointerId); } catch { /* not fatal */ }
        if (e.cancelable) e.preventDefault();
        send({ t: 'down', x: e.clientX, y: e.clientY });
    }
    function move(e) {
        if (held !== e.pointerId) return;
        if (e.cancelable) e.preventDefault();
        send({ t: 'move', x: e.clientX, y: e.clientY, time: e.timeStamp || performance.now() });
    }
    function up(e) {
        if (held !== e.pointerId) return;
        held = null;
        try { hit.releasePointerCapture(e.pointerId); } catch { /* fine */ }
        send({ t: 'up', time: e.timeStamp || performance.now() });
    }
    function cancel(e) {
        if (held !== e.pointerId) return;
        held = null;
        send({ t: 'cancel' });
    }
    const KEY = { arrowleft: 'left', a: 'left', arrowright: 'right', d: 'right', arrowup: 'jump', w: 'jump', ' ': 'jump', spacebar: 'jump' };
    function typing(t) {
        const tag = t && t.tagName;
        return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || !!(t && t.isContentEditable);
    }
    function key(e, isDown) {
        if (isDown && (typing(e.target) || e.metaKey || e.ctrlKey || e.altKey)) return;
        const name = KEY[String(e.key).toLowerCase()];
        if (!name) return;
        if (isDown) e.preventDefault();
        send({ t: 'key', name, down: isDown });
    }

    /* ── every frame he draws: where he is ──────────────────────────────── */
    let hitBox = '';
    function onFrame(s) {
        snap = s;
        scale = s.scale || scale;
        body.x = s.x; body.y = s.y; body.width = s.w; body.height = s.h; body.angle = s.angle; body.facing = s.facing;
        if (s.arrived) arrived = true;
        // the see-through box he can be taken hold of by, over his sprite
        const box = s.vis && s.url ? `${s.sw}|${s.sh}|${s.left}|${s.top}` : '';
        if (box === hitBox) return;
        hitBox = box;
        if (!box) { hit.style.display = 'none'; return; }
        hit.style.display = '';
        hit.style.width = `${s.sw}px`;
        hit.style.height = `${s.sh}px`;
        hit.style.transform = `translate3d(${s.left}px, ${s.top}px, 0)`;
    }

    const api = {
        config,
        body,
        get arrived() { return arrived; },
        /** main.js's openingPlan, answered here and now; the pick goes with openAt. */
        openingPlan(clientX, clientY) {
            const options = (machine.clips && machine.clips.opening) || [];
            let ms = 0;
            let drawn = null;
            pick = null;
            if (options.length && !reduced) {
                const clip = options[Math.floor(Math.random() * options.length)];
                const entry = (config.states.opening && config.states.opening.entries || []).find((e) => e.png === clip.url) || null;
                pick = clip.url;
                ms = (clip.totalMs || 0) * Math.max(1, (entry && entry.loops) || 1);
                drawn = clip;
            } else {
                drawn = ((machine.clips && machine.clips.idle) || [])[0] || null;
            }
            const spriteH = drawn ? drawn.frameH * scale : body.height;
            return { ms, x: clientX, feet: clientY + spriteH / 2 };
        },
        openAt(clientX, clientY, opts) {
            const id = ++openId;
            arrived = true;
            const chosen = pick;
            pick = null;
            send({ t: 'openAt', id, x: clientX, y: clientY, hold: !!(opts && opts.hold), pick: chosen });
            return new Promise((resolve) => opened.set(id, resolve));
        },
        release() { send({ t: 'release' }); },
        arrive() { send({ t: 'arrive' }); },
        respawn() { send({ t: 'respawn' }); },
        start() { arrived = true; send({ t: 'start' }); },
        stop() { send({ t: 'stop' }); },
        destroy() {
            listeners.splice(0).forEach((off) => off());
            if (sections) sections.destroy();
            if (worker) worker.terminate();
            worker = null;
            canvas.remove();
            hit.remove();
        },
    };

    return new Promise((resolve, reject) => {
        let settled = false;
        const fail = (why) => {
            if (settled) return;
            settled = true;
            api.destroy();
            reject(why instanceof Error ? why : new Error(String(why)));
        };
        const timer = setTimeout(() => fail('the worker was not ready in time'), READY_WITHIN_MS);
        let offscreen;
        try {
            offscreen = canvas.transferControlToOffscreen();
            worker = new Worker(resolveModule('worker.js'), { type: 'module' });
        } catch (err) {
            clearTimeout(timer);
            fail(err);
            return;
        }
        worker.onerror = (e) => { clearTimeout(timer); fail(e && e.message ? e.message : 'worker error'); };
        worker.onmessage = (e) => {
            const m = e.data || {};
            if (m.t === 'f') onFrame(m);
            else if (m.t === 'state') root.dataset.state = m.key;
            else if (m.t === 'opened') { const r = opened.get(m.id); opened.delete(m.id); if (r) r(); }
            else if (m.t === 'fail') { clearTimeout(timer); fail(m.message); }
            else if (m.t === 'ready') {
                scale = m.scale || scale;
                sheets.then(() => {
                    if (settled) return;
                    settled = true;
                    clearTimeout(timer);
                    resolve(api);
                }, (err) => { clearTimeout(timer); fail(err); });
            }
        };
        const urls = {};
        for (const name of MODULES) urls[name] = resolveModule(name);
        send({
            t: 'init', canvas: offscreen, urls, config: rawConfig, reduced, arrival,
            viewport: viewport(),
        }, [offscreen]);

        // the window, as it changes
        const resized = () => send(viewport());
        on(window, 'resize', resized, { passive: true });
        if (window.visualViewport) on(window.visualViewport, 'resize', resized, { passive: true });
        on(window, 'scroll', () => send({ t: 'scroll' }), { passive: true });
        on(document, 'visibilitychange', () => send({ t: 'visibility', hidden: document.hidden }));
        // the hand
        on(hit, 'pointerdown', down);
        on(hit, 'pointermove', move);
        on(hit, 'pointerup', up);
        on(hit, 'pointercancel', cancel);
        on(hit, 'touchmove', (e) => { if (held !== null) e.preventDefault(); }, { passive: false });
        on(window, 'keydown', (e) => key(e, true));
        on(window, 'keyup', (e) => key(e, false));
        on(window, 'blur', () => { if (held !== null) { held = null; send({ t: 'cancel' }); } });
        // the sections he reacts to
        sections = createSections(
            config.sections,
            (row) => send({ t: 'enter', i: config.sections.indexOf(row) }),
            () => send({ t: 'leave' }),
        );
    });
}
