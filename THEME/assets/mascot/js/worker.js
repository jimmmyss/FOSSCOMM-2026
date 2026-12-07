/**
 * The mascot in a worker of his own — on a phone (assets/mascot/js/bridge.js decides).
 *
 * WHY. On a phone the page's drawing falls behind — pictures being decoded and
 * painted as they come into view — and everything drawn as part of the page
 * waits for it: a mascot drawn as an element of the page stopped dead the moment
 * he needed anything new painted (another animation's sheet), and stayed stopped
 * until the page caught up. Here he is not part of the page at all. He lives in
 * this worker, runs on its own clock (the worker's animation frames, not the
 * page's) and draws himself on his own canvas, handed over by the page
 * (transferControlToOffscreen): his frames go to the screen without waiting for
 * the page's thread or its drawing. Every sheet is decoded ONCE, here, into a
 * bitmap that is kept — an animation change needs nothing decoded or painted by
 * anyone else.
 *
 * THE SAME MASCOT. This runs the very same logic as the page's mascot
 * (main.js, physics, the state machine, the particles); only what it touches is
 * different, and given to it through main.js's `env`:
 *   – where he is drawn: canvasView() below, the same arithmetic as view.js;
 *   – how he is held: the page's pointer, forwarded as messages (bridge.js);
 *   – which section he is in: the page's sections.js, forwarded too;
 *   – the window: its size, its scroll, whether it is hidden — the few things
 *     main.js reads of it, kept here from the page's messages.
 *
 * VERSIONED MODULES. The page's import map (assets/mascot/mascot.php) does not
 * reach a worker, and a relative import here would be fetched at a URL with no
 * version in it — a phone keeping last month's physics.js. So the modules are
 * fetched at the versioned URLs the page resolved through its map, their
 * imports pointed at each other, and loaded from those (loadGraph).
 */

let reduced = false;
let post = (msg) => self.postMessage(msg);

/* ── the window, as main.js reads it ─────────────────────────────────────── */
const vv = new EventTarget();
vv.width = 0; vv.height = 0; vv.scale = 1;
const doc = new EventTarget();
doc.hidden = false;
doc.documentElement = { clientWidth: 0, clientHeight: 0 };
self.window = self;
self.document = doc;                 // no createElement: sheet.js draws on an OffscreenCanvas here
self.visualViewport = vv;
self.innerWidth = 0;
self.innerHeight = 0;
self.matchMedia = (q) => ({
    matches: /reduce/.test(String(q)) ? reduced : false,
    addEventListener() {}, removeEventListener() {},
});
if (typeof self.requestAnimationFrame !== 'function') {
    // a worker without its own frames: a steady 60 a second, still not the page's
    self.requestAnimationFrame = (f) => setTimeout(() => f(performance.now()), 1000 / 60);
    self.cancelAnimationFrame = (id) => clearTimeout(id);
}

let view = null;            // the canvas view, once main.js has made it
let input = null;           // the hand, once main.js has made it
let sections = null;        // the section reactions' callbacks
let api = null;
let size = { cssW: 0, cssH: 0, dpr: 1 };

function setViewport(m) {
    doc.documentElement.clientWidth = m.cw;
    doc.documentElement.clientHeight = m.ch;
    self.innerWidth = m.iw;
    self.innerHeight = m.ih;
    vv.width = m.vvw; vv.height = m.vvh; vv.scale = m.vvs || 1;
    size = { cssW: m.cssW, cssH: m.cssH, dpr: m.dpr || 1 };
    if (view) view.resize(size.cssW, size.cssH, size.dpr);
}

/* ── the modules, at the page's versioned URLs ───────────────────────────── */
async function loadGraph(urls) {
    const text = {};
    const built = {};
    const source = (name) => {
        if (!text[name]) {
            if (!urls[name]) throw new Error('no URL for ' + name);
            text[name] = fetch(urls[name], { credentials: 'same-origin' }).then((r) => {
                if (!r.ok) throw new Error(name + ' ' + r.status);
                return r.text();
            });
        }
        return text[name];
    };
    async function build(name, chain) {
        if (built[name]) return built[name];
        if (chain.indexOf(name) >= 0) throw new Error('import cycle at ' + name);
        let code = await source(name);
        const deps = new Set();
        code.replace(/(?:\bfrom|\bimport)\s*['"]\.\/([\w-]+\.js)['"]/g, (m, dep) => { deps.add(dep); return m; });
        for (const dep of deps) {
            const url = await build(dep, chain.concat(name));
            code = code.split("'./" + dep + "'").join("'" + url + "'").split('"./' + dep + '"').join('"' + url + '"');
        }
        built[name] = URL.createObjectURL(new Blob([code], { type: 'text/javascript' }));
        return built[name];
    }
    const mainUrl = await build('main.js', []);
    const viewUrl = await build('view.js', []);
    return { main: await import(mainUrl), view: await import(viewUrl) };
}

/* ── where he is drawn: his canvas, with view.js's arithmetic ─────────────── */
function canvasView(canvas, scale, artFlip, squashDepth, SQUASH_MAX) {
    const ctx = canvas.getContext('2d', { alpha: true });
    let current = null;
    let cell = 0;
    let particles = null;
    let visible = true;
    let lastKey = '';
    let dpr = 1;
    const root = { dataset: {}, offsetParent: null };

    function snap(v) { return Math.round(v * dpr) / dpr; }

    return {
        root,
        el: {},
        scale,
        boxW: 0,
        boxH: 0,
        bounce: 1,
        spriteW: 0,
        spriteH: 0,
        setScale(next) {
            this.scale = next;
            if (current) {
                this.spriteW = Math.round(current.frameW * next);
                this.spriteH = Math.round(current.frameH * next);
            }
            lastKey = '';
        },
        setBox(width, height) { this.boxW = width; this.boxH = height; },
        setBounce(n) { this.bounce = Number.isFinite(n) ? n : 1; },
        preload() {},          // every sheet is a decoded bitmap already, and kept
        spriteSize(clip) {
            const c = clip || current;
            if (!c) return { width: 0, height: 0 };
            return { width: c.frameW * this.scale, height: c.frameH * this.scale };
        },
        paint(clip, nextCell) {
            if (!clip) return;
            current = clip;
            cell = nextCell;
            this.spriteW = Math.round(clip.frameW * this.scale);
            this.spriteH = Math.round(clip.frameH * this.scale);
        },
        attachParticles(p) { particles = p; },
        setState(key) { root.dataset.state = key; post({ t: 'state', key }); },
        setVisible(on) { visible = !!on; lastKey = ''; },
        destroy() { ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height); },
        resize(cssW, cssH, ratio) {
            dpr = ratio || 1;
            const w = Math.max(1, Math.round(cssW * dpr));
            const h = Math.max(1, Math.round(cssH * dpr));
            if (canvas.width !== w) canvas.width = w;
            if (canvas.height !== h) canvas.height = h;
            lastKey = '';
        },
        /* view.js's place(), drawn: the body translated to his box and turned
           round the point he is held by, the sprite squashed from its foot and
           flipped to face his way, then the particles round his middle. Drawn
           only when something in it changed, so a still mascot sends the screen
           nothing. */
        place(b) {
            const sw = this.spriteW || Math.round(b.width);
            const sh = this.spriteH || Math.round(b.height);
            const left = Math.round(b.x - sw / 2);
            const top = Math.round(b.y + b.height / 2 - sh);
            const ox = Math.round(sw / 2);
            const oy = Math.round(sh - b.height / 2);
            const angle = Math.abs(b.angle) < 0.01 ? 0 : +b.angle.toFixed(2);
            const raw = b.squash * squashDepth(this.bounce);
            const px = 1 / Math.max(1, sh);
            const amount = Math.round(Math.max(-SQUASH_MAX, Math.min(SQUASH_MAX, raw)) / px) * px;
            const face = b.facing * artFlip;
            let fx, fy;
            if (Math.abs(amount) < 0.002) { fx = face < 0 ? -1 : 1; fy = 1; }
            else { fy = +(1 - amount).toFixed(3); fx = +(face * (1 + amount * 0.8)).toFixed(3); }
            const cx = Math.round(b.x);
            const cy = Math.round(b.y);
            let pk = '';
            if (particles && particles.clip) {
                for (const it of particles.items) pk += it.cell + ',' + it.x + ',' + it.y + ',' + it.opacity + ';';
            }
            const grabbable = input ? input.grabbable() : false;
            const key = [visible, current && current.url, cell, sw, sh, left, top, ox, oy, angle, fx, fy, cx, cy, pk,
                canvas.width, canvas.height, grabbable].join('|');
            if (key === lastKey) return;
            lastKey = key;

            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.globalAlpha = 1;
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            if (visible && current && current.img) {
                ctx.imageSmoothingEnabled = false;
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                ctx.translate(snap(left + ox), snap(top + oy));
                if (angle) ctx.rotate((angle * Math.PI) / 180);
                ctx.translate(-ox, -oy);
                ctx.translate(sw / 2, sh);
                ctx.scale(fx, fy);
                ctx.translate(-sw / 2, -sh);
                const col = cell % current.cols;
                const row = Math.floor(cell / current.cols);
                ctx.drawImage(current.img, col * current.frameW, row * current.frameH, current.frameW, current.frameH, 0, 0, sw, sh);
                if (particles && particles.clip && particles.clip.img) {
                    const pc = particles.clip;
                    const pw = Math.round(pc.frameW * particles.scale);
                    const ph = Math.round(pc.frameH * particles.scale);
                    for (const it of particles.items) {
                        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                        ctx.globalAlpha = Math.max(0, Math.min(1, it.opacity));
                        ctx.translate(snap(cx + it.x), snap(cy + it.y));
                        ctx.drawImage(pc.img, (it.cell % pc.cols) * pc.frameW, Math.floor(it.cell / pc.cols) * pc.frameH,
                            pc.frameW, pc.frameH, 0, 0, pw, ph);
                    }
                    ctx.globalAlpha = 1;
                }
            }
            // what the page needs of him: where to take hold of him, and where he stands
            post({
                t: 'f', x: b.x, y: b.y, w: b.width, h: b.height, angle: b.angle, facing: b.facing,
                scale: this.scale, url: current ? current.url : null, cell, sw, sh, left, top,
                vis: visible, grabbable, arrived: api ? api.arrived : false,
            });
        },
    };
}

/* ── how he is held: input.js's arithmetic, fed by the page's pointer ─────── */
function workerInput(_view, opts) {
    const VELOCITY_SMOOTHING = 0.35;
    const STALE_VELOCITY_MS = 120;
    const intent = { walkDir: 0, jump: false, anchor: null };
    const keys = { left: false, right: false };
    const drag = { active: false, lastX: 0, lastY: 0, lastTs: 0 };
    const anchor = { x: 0, y: 0, vx: 0, vy: 0 };
    function end(throwIt) {
        const was = drag.active;
        drag.active = false;
        intent.anchor = null;
        if (was) opts.onRelease(throwIt ? anchor : { vx: 0, vy: 0 });
    }
    input = {
        intent,
        get dragging() { return drag.active; },
        read(wanderDir) {
            const keyDir = (keys.right ? 1 : 0) - (keys.left ? 1 : 0);
            intent.walkDir = keyDir !== 0 ? keyDir : wanderDir;
            return intent;
        },
        consumeJump() { intent.jump = false; },
        destroy() {},
        grabbable() { return !!opts.canGrab(); },
        down(x, y) {
            if (drag.active || !opts.canGrab()) return;
            drag.active = true;
            drag.lastX = x; drag.lastY = y; drag.lastTs = 0;
            anchor.x = x; anchor.y = y; anchor.vx = 0; anchor.vy = 0;
            intent.anchor = anchor;
            opts.onGrab(anchor);
        },
        move(x, y, t) {
            if (!drag.active) return;
            anchor.x = x; anchor.y = y;
            if (drag.lastTs) {
                const dt = (t - drag.lastTs) / 1000;
                if (dt > 0.001) {
                    anchor.vx += (((x - drag.lastX) / dt) - anchor.vx) * VELOCITY_SMOOTHING;
                    anchor.vy += (((y - drag.lastY) / dt) - anchor.vy) * VELOCITY_SMOOTHING;
                }
            }
            drag.lastX = x; drag.lastY = y; drag.lastTs = t;
        },
        up(t) {
            if (!drag.active) return;
            if (!drag.lastTs || t - drag.lastTs > STALE_VELOCITY_MS) { anchor.vx = 0; anchor.vy = 0; }
            end(true);
        },
        cancel() { end(false); },
        key(name, down) {
            if (name === 'left') keys.left = down;
            else if (name === 'right') keys.right = down;
            else if (name === 'jump' && down) intent.jump = true;
        },
    };
    return input;
}

/* ── which section he is in: the page's sections.js, forwarded ───────────── */
function workerSections(rows, onEnter, onLeave) {
    let current = null;
    sections = {
        enter(i) { current = rows[i] || null; if (current) onEnter(current); },
        leave() { current = null; if (onLeave) onLeave(); },
    };
    return { get current() { return current; }, destroy() {} };
}

/* ── the page's messages ─────────────────────────────────────────────────── */
async function init(m) {
    reduced = !!m.reduced;
    setViewport(m.viewport);
    const mods = await loadGraph(m.urls);
    const { createMascot } = mods.main;
    const { squashDepth, SQUASH_MAX } = mods.view;
    const env = {
        createView(_root, scale, artFlip) {
            view = canvasView(m.canvas, scale, artFlip, squashDepth, SQUASH_MAX);
            view.resize(size.cssW, size.cssH, size.dpr);
            return view;
        },
        createInput: workerInput,
        createSections: workerSections,
    };
    api = await createMascot(view ? view.root : { dataset: {}, offsetParent: null }, m.config, { arrival: m.arrival, env });
    post({ t: 'ready', scale: view ? view.scale : 1 });
}

function handle(m) {
    switch (m.t) {
        case 'viewport':
            self.dispatchEvent(new Event('resize'));
            vv.dispatchEvent(new Event('resize'));
            break;
        case 'scroll': self.dispatchEvent(new Event('scroll')); break;
        case 'visibility':
            doc.hidden = !!m.hidden;
            doc.dispatchEvent(new Event('visibilitychange'));
            break;
        case 'down': if (input) input.down(m.x, m.y); break;
        case 'move': if (input) input.move(m.x, m.y, m.time); break;
        case 'up': if (input) input.up(m.time); break;
        case 'cancel': if (input) input.cancel(); break;
        case 'key': if (input) input.key(m.name, m.down); break;
        case 'enter': if (sections) sections.enter(m.i); break;
        case 'leave': if (sections) sections.leave(); break;
        case 'openAt':
            api.openingPlan(m.x, m.y, m.pick);
            Promise.resolve(api.openAt(m.x, m.y, { hold: !!m.hold })).then(() => post({ t: 'opened', id: m.id }));
            break;
        case 'release': api.release(); break;
        case 'arrive': api.arrive(); break;
        case 'respawn': api.respawn(); break;
        case 'start': api.start(); break;
        case 'stop': api.stop(); break;
        default: break;
    }
}

let ready = null;
self.onmessage = (e) => {
    const m = e.data || {};
    if (m.t === 'init') {
        ready = init(m).catch((err) => {
            post({ t: 'fail', message: String((err && err.message) || err) });
            throw err;
        });
        return;
    }
    // the window's size is taken at once, whatever else is still loading
    if (m.t === 'viewport') setViewport(m);
    if (m.t === 'visibility') doc.hidden = !!m.hidden;
    if (ready) ready.then(() => handle(m), () => {});
};
