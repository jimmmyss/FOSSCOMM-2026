/* FOSSCOMM 2026 — the hero: the strips, the team and the buttons.
 *
 * THE STRIPS are drawn by the GPU, all of them on one canvas laid over the
 * panel: the blue slab, the white that fills it from an edge on hover, and the
 * running words — each strip one draw. Nothing about them is a page layer any
 * more: there is no 3D-turned box for the browser to raster, no row of text to
 * re-project every frame, no copy of them in the cursor's goo. Per frame the
 * page does nothing but this one draw; the words are a picture made once per
 * text and slid by moving where it is read.
 *
 *   The shape. A strip is a flat slab turned about the panel's middle by
 *   θ = atan(taper · depth) and seen from depth · panel width away — the
 *   perspective is done here, in the vertex shader, so the words lie on exactly
 *   the plane of the slab and run parallel to its edges (straight).
 *
 *   The words. One copy of a text is drawn into a texture; the strip repeats
 *   it (REPEAT wrap) and slides it towards its taller end. Solid letters are
 *   kept in the texture's red channel and hollow (*marked*) ones in its green,
 *   so each can take its own colour.
 *
 *   Lit. Pointed at, a strip fills with white from the edge opposite the one
 *   the pointer came in over (150ms, the FAQ's curve), and UNDER the white the
 *   words are the strip's hover text from the dashboard, in ink: the fill
 *   carries the new words in. Pointing at someone in the team fills every
 *   strip, with their name. Inside the cursor's goo (assets/spotlight-dots.js
 *   publishes its core, FC_SPOT_CELLS) a strip is lit the same way, its own
 *   words in ink — what the copies in the goo used to do.
 *
 *   Held. A strip's words can be taken hold of and thrown; they follow the
 *   hand exactly at the point held (the perspective is undone there), and run
 *   on at the speed let go at, slowing back into their own pace.
 *
 * Without WebGL2, or on a machine drawing in software (wave-bg.js, FC_SOFTWARE),
 * the page's own drawing stays: the turned slab with its words still and
 * centred, the hover text swapped in as it fills.
 *
 * THE TEAM: pointed at, a person is lit as a speaker is (their ring and their
 * colour — CSS, .is-hot) and every strip spells their name.
 *
 * ARRIVING: confetti (assets/confetti.js) as the loading screen goes, and the
 * strips flash the dashboard's entrance words one after another.
 *
 * A BUTTON WITH NOWHERE TO GO: on a touch screen a tap shows its hover text.
 */
(function () {
    'use strict';

    var hero = document.querySelector('.fc-hero');
    if (!hero) return;
    var paper = hero.querySelector('.fc-hero-paper');
    var wrap = hero.querySelector('.fc-bands');

    function query(q) {
        var m = window.matchMedia ? window.matchMedia(q) : null;
        return m || { matches: false };
    }
    function onChange(m, fn) {
        if (m.addEventListener) m.addEventListener('change', fn);
        else if (m.addListener) m.addListener(fn);
    }
    var still = query('(prefers-reduced-motion: reduce)');
    var fine = query('(hover: hover) and (pointer: fine)');
    var desktop = query('(min-width: 1024px)');

    /* ── The curve: cubic-bezier as a function of progress ─────────────────── */
    function bezier(x1, y1, x2, y2) {
        var cx = 3 * x1, bx = 3 * (x2 - x1) - cx, ax = 1 - cx - bx;
        var cy = 3 * y1, by = 3 * (y2 - y1) - cy, ay = 1 - cy - by;
        function sx(t) { return ((ax * t + bx) * t + cx) * t; }
        function sy(t) { return ((ay * t + by) * t + cy) * t; }
        function dx(t) { return (3 * ax * t + 2 * bx) * t + cx; }
        return function (p) {
            if (p <= 0) return 0;
            if (p >= 1) return 1;
            var t = p;
            for (var i = 0; i < 8; i++) {
                var e = sx(t) - p, d = dx(t);
                if (Math.abs(e) < 1e-5) break;
                if (Math.abs(d) < 1e-6) break;
                t -= e / d;
            }
            return sy(Math.max(0, Math.min(1, t)));
        };
    }
    var FILL_MS = 150;
    var FILL_EASE = bezier(0.2, 0, 0, 1);

    /* ── Text: the runs of a piece of markup, hollow or not ──────────────────── */
    function segmentsOf(node) {
        var out = [];
        (function walk(n, hollow) {
            for (var c = n.firstChild; c; c = c.nextSibling) {
                if (c.nodeType === 3) {
                    var s = c.nodeValue.replace(/\s+/g, ' ');
                    if (s) out.push([s, hollow]);
                } else if (c.nodeType === 1 && !c.classList.contains('fc-band-gap')) {
                    walk(c, hollow || c.classList.contains('is-outline'));
                }
            }
        })(node, false);
        if (out.length) {
            out[0][0] = out[0][0].replace(/^ +/, '');
            out[out.length - 1][0] = out[out.length - 1][0].replace(/ +$/, '');
        }
        return out.filter(function (s) { return s[0] !== ''; });
    }
    /* Capitals as the page draws them (text-transform: uppercase): Greek loses
       its tonos in capitals, so it goes here too. */
    function caps(s) {
        return s.normalize('NFD').toUpperCase().replace(/([Α-Ω])́/g, '$1').normalize('NFC');
    }
    function htmlOf(segs) {
        return segs.map(function (s) {
            var t = s[0].replace(/&/g, '&amp;').replace(/</g, '&lt;');
            return s[1] ? '<span class="is-outline">' + t + '</span>' : t;
        }).join('');
    }

    /* ── The strips ─────────────────────────────────────────────────────────── */
    var bands = [];
    if (wrap) {
        Array.prototype.forEach.call(wrap.querySelectorAll('.fc-band'), function (el) {
            var copy = el.querySelector('.fc-band-copy');
            var alt = el.querySelector('template.fc-band-alt');
            var enter = el.querySelector('template.fc-band-enter');
            var base = segmentsOf(copy);
            bands.push({
                el: el,
                copy: copy,
                taper: parseFloat(el.style.getPropertyValue('--fc-taper')) || 0,
                base: base,
                alt: alt ? segmentsOf(alt.content) : base,
                enter: enter ? segmentsOf(enter.content) : null,   // flashed once, as the site opens
                flashing: false,                 // mid-flash: the pointer cannot interrupt it
                stay: false,                     // flashed while pointed at: keeps its words till the pointer leaves
                link: el.tagName === 'A',
                pos: Math.random() * 5000,       // how far the words have run, px
                vel: 0,                          // a throw, px/s along the strip
                hover: false,
                held: null,
                fill: { from: 0, to: 0, t0: 0, side: 1 },   // side 1: from the bottom edge
                show: base,                      // the words under the white
                geo: null                        // where it is: see layout()
            });
        });
    }
    var teamName = null;     // the name being spelt out, while someone is pointed at

    function fillAt(b, now) {
        var f = b.fill;
        var p = FILL_MS > 0 && !still.matches ? (now - f.t0) / FILL_MS : 1;
        return f.from + (f.to - f.from) * FILL_EASE(Math.max(0, Math.min(1, p)));
    }
    /* Fill a strip (to 1) or empty it (to 0). `side`: the edge it grows from or
       shrinks towards, 1 the bottom, -1 the top. The words under the white are
       chosen as it starts filling and kept while it empties. */
    function lightBand(b, to, side, show) {
        var now = performance.now();
        if (to === 1 && show) b.show = show;
        if (side) b.fill.side = side;
        if (b.fill.to !== to) {
            b.fill.from = fillAt(b, now);
            b.fill.to = to;
            b.fill.t0 = now;
        }
        if (!gl) {
            b.el.style.setProperty('--fc-band-from', b.fill.side > 0 ? '100%' : '0%');
            b.el.classList.toggle('is-lit', to === 1);
            b.copy.innerHTML = htmlOf(to === 1 ? b.show : b.base);
        }
        wake();
    }
    function sideOf(e, el) {
        var r = el.getBoundingClientRect();
        return (e.clientY - r.top) < r.height / 2 ? 1 : -1;   // in over the top: up from the bottom
    }
    /* Where a strip should be now that nothing is flashing on it: pointed at
       (its hover words — or, if it flashed while pointed at, still the flash's),
       else spelling a team member's name, else plain. */
    function settle(b, side) {
        if (b.flashing) return;
        if (b.hover) lightBand(b, 1, side, b.stay && b.enter ? b.enter : b.alt);
        else if (teamName) lightBand(b, 1, 1, teamName);
        else lightBand(b, 0, side);
    }

    /* ── Geometry ───────────────────────────────────────────────────────────── */
    var box = { w: 0, h: 0, left: 0, top: 0, docLeft: 0, docTop: 0, dpr: 1, fs: 0 };
    function layout() {
        if (!wrap || !bands.length) return;
        var pr = paper.getBoundingClientRect();
        var wr = wrap.getBoundingClientRect();
        var W = wr.width;
        if (!W) return;
        var first = bands[0].el.getBoundingClientRect();
        var last = bands[bands.length - 1].el.getBoundingClientRect();
        // room for the near ends, which reach past their boxes
        var reach = Math.ceil(first.height * 0.3) + 4;
        box.left = wr.left - pr.left;
        box.top = Math.max(0, first.top - pr.top - reach);
        box.w = W;
        box.h = Math.ceil(last.bottom - pr.top + reach - box.top);
        box.docLeft = wr.left + window.scrollX;
        box.docTop = pr.top + window.scrollY + box.top;
        box.dpr = Math.min(3, window.devicePixelRatio || 1);
        var v = bands[0].el.querySelector('.fc-band-v');
        box.fs = v ? parseFloat(getComputedStyle(v).fontSize) || 40 : 40;
        var depth = parseFloat(getComputedStyle(wrap).getPropertyValue('--fc-depth')) || 0.8;
        bands.forEach(function (b) {
            var r = b.el.getBoundingClientRect();
            var th = Math.atan(b.taper * depth);
            var cos = Math.cos(th), sin = Math.sin(th), P = depth * W;
            // the slab's reach each side: where its plane meets the panel's edges
            var xl = (-W / 2) / (cos - (W / 2) * sin / P);
            var xr = (W / 2) / (cos + (W / 2) * sin / P);
            b.geo = {
                cx: W / 2,
                cy: r.top - pr.top - box.top + r.height / 2,
                screenX: wr.left + W / 2,
                H: r.height,
                cos: cos, sin: sin, P: P,
                xl: xl - 4, xr: xr + 4,
                dir: b.taper >= 0 ? 1 : -1      // the words run towards the taller end
            };
        });
    }
    // How many of the strip's own px a screen px is, at a screen x — for the hand.
    function localPerScreen(b, clientX) {
        var g = b.geo;
        if (!g) return 1;
        var X = clientX - g.screenX;
        var x = X / (g.cos + X * g.sin / g.P);
        var w = 1 - x * g.sin / g.P;
        return (w * w) / g.cos;
    }

    /* ── The GPU drawing ────────────────────────────────────────────────────── */
    var gl = null;

    function makeGL() {
        if (window.FC_SOFTWARE || !wrap || !bands.length) return null;
        var canvas = document.createElement('canvas');
        canvas.className = 'fc-bands-gl';
        canvas.setAttribute('aria-hidden', 'true');
        var g = null;
        try {
            g = canvas.getContext('webgl2', {
                alpha: true, premultipliedAlpha: true, antialias: false, depth: false, stencil: false,
                preserveDrawingBuffer: false, failIfMajorPerformanceCaveat: true
            });
        } catch (e) { g = null; }
        if (!g) return null;

        function shader(type, src) {
            var s = g.createShader(type);
            g.shaderSource(s, src);
            g.compileShader(s);
            if (!g.getShaderParameter(s, g.COMPILE_STATUS)) {
                if (window.console) console.warn('[hero] shader', g.getShaderInfoLog(s));
                return null;
            }
            return s;
        }
        var vs = shader(g.VERTEX_SHADER, '#version 300 es\n'
            + 'in vec2 aLocal;\n'
            + 'uniform vec2 uCanvas;\n'        // css px
            + 'uniform vec2 uC;\n'             // the strip's middle on the canvas, css px
            + 'uniform vec3 uTurn;\n'          // cos, sin, perspective distance
            + 'out vec2 vLocal;\n'
            + 'void main() {\n'
            + '  float w = 1.0 - aLocal.x * uTurn.y / uTurn.z;\n'
            + '  vec2 s = vec2(uC.x * w + aLocal.x * uTurn.x, uC.y * w + aLocal.y);\n'
            + '  gl_Position = vec4(s.x / uCanvas.x * 2.0 - w, w - s.y / uCanvas.y * 2.0, 0.0, w);\n'
            + '  vLocal = aLocal;\n'
            + '}\n');
        var fs = shader(g.FRAGMENT_SHADER, '#version 300 es\n'
            + 'precision highp float;\n'
            + 'in vec2 vLocal;\n'
            + 'uniform float uH;\n'            // the strip's height at its middle
            + 'uniform vec2 uFill;\n'          // how far filled (0..1), from which edge (1 bottom, -1 top)
            + 'uniform sampler2D uA;\n'        // its own words
            + 'uniform sampler2D uB;\n'        // the words under the white
            + 'uniform vec4 uRowA;\n'          // slide, copy width, top, height (local px)
            + 'uniform vec4 uRowB;\n'
            + 'uniform highp usampler2D uGoo;\n'
            + 'uniform vec4 uGooBox;\n'        // its first cell (document), its size in cells
            + 'uniform vec4 uDoc;\n'           // the canvas: document left, top; its height in device px; dpr
            + 'uniform float uGooOn;\n'
            + 'uniform vec3 uBlue;\n'
            + 'uniform vec3 uInk;\n'
            + 'out vec4 colour;\n'
            + 'float words(sampler2D t, vec4 row, out float hollow) {\n'
            + '  float v = (vLocal.y - row.z) / row.w;\n'
            + '  hollow = 0.0;\n'
            + '  if (v < 0.0 || v > 1.0) return 0.0;\n'
            + '  vec4 c = texture(t, vec2((vLocal.x - row.x) / row.y, v), -0.6);\n'
            + '  hollow = c.g;\n'
            + '  return c.r;\n'
            + '}\n'
            + 'void main() {\n'
            + '  float hy = uH * 0.5;\n'
            + '  float aa = max(fwidth(vLocal.y), 1e-3);\n'
            + '  float d = hy - abs(vLocal.y);\n'                       // to the nearer edge
            + '  float cover = clamp(d / aa + 0.5, 0.0, 1.0);\n'
            + '  if (cover <= 0.0) discard;\n'
            + '  float f = uFill.x;\n'
            + '  float edge = uFill.y > 0.0 ? hy - f * uH : -hy + f * uH;\n'
            + '  float inFill = f <= 0.0 ? 0.0 : clamp((uFill.y > 0.0 ? vLocal.y - edge : edge - vLocal.y) / aa + 0.5, 0.0, 1.0);\n'
            + '  float inGoo = 0.0;\n'
            + '  if (uGooOn > 0.5) {\n'
            + '    vec2 doc = uDoc.xy + vec2(gl_FragCoord.x, uDoc.z - gl_FragCoord.y) / uDoc.w;\n'
            + '    ivec2 cell = ivec2(floor(doc / 6.0)) - ivec2(uGooBox.xy);\n'
            + '    if (cell.x >= 0 && cell.y >= 0 && cell.x < int(uGooBox.z) && cell.y < int(uGooBox.w))\n'
            + '      inGoo = texelFetch(uGoo, cell, 0).r == 1u ? 1.0 : 0.0;\n'
            + '  }\n'
            // inside the goo a strip shows the state it is NOT in: lit at rest, plain while filled
            + '  float lit = mix(inFill, 1.0 - inFill, inGoo);\n'
            // lit, a thin line of the blue stays along both edges, so the white strip still reads as
            // one; filled inside the goo, the blue carries a white line there instead
            + '  float rim = clamp((2.0 - d) / aa + 0.5, 0.0, 1.0);\n'
            + '  vec3 slab = mix(mix(uBlue, vec3(1.0), rim * inGoo * inFill), mix(vec3(1.0), uBlue, rim), lit);\n'
            + '  float ha, hb;\n'
            + '  float sa = words(uA, uRowA, ha);\n'
            + '  float sb = words(uB, uRowB, hb);\n'
            + '  float solid = mix(sa, sb, inFill);\n'
            + '  float hollow = mix(ha, hb, inFill);\n'
            + '  vec3 col = mix(slab, mix(vec3(1.0), uInk, lit), solid);\n'
            + '  col = mix(col, mix(vec3(1.0), uBlue, lit), hollow);\n'
            + '  colour = vec4(col * cover, cover);\n'
            + '}\n');
        if (!vs || !fs) return null;
        var prog = g.createProgram();
        g.attachShader(prog, vs);
        g.attachShader(prog, fs);
        g.linkProgram(prog);
        if (!g.getProgramParameter(prog, g.LINK_STATUS)) return null;
        var U = {};
        ['uCanvas', 'uC', 'uTurn', 'uH', 'uFill', 'uA', 'uB', 'uRowA', 'uRowB', 'uGoo', 'uGooBox', 'uDoc', 'uGooOn', 'uBlue', 'uInk']
            .forEach(function (n) { U[n] = g.getUniformLocation(prog, n); });
        var aLocal = g.getAttribLocation(prog, 'aLocal');
        var quad = g.createBuffer();
        var vao = g.createVertexArray();
        g.bindVertexArray(vao);
        g.bindBuffer(g.ARRAY_BUFFER, quad);
        g.enableVertexAttribArray(aLocal);
        g.vertexAttribPointer(aLocal, 2, g.FLOAT, false, 0, 0);
        g.bindVertexArray(null);
        var gooTex = g.createTexture();
        g.activeTexture(g.TEXTURE2);
        g.bindTexture(g.TEXTURE_2D, gooTex);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MIN_FILTER, g.NEAREST);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MAG_FILTER, g.NEAREST);
        g.texImage2D(g.TEXTURE_2D, 0, g.R8UI, 1, 1, 0, g.RED_INTEGER, g.UNSIGNED_BYTE, new Uint8Array(1));
        var gooSeen = null, gooBox = [0, 0, 1, 1], gooOn = false, gooW = 1, gooH = 1;

        var blue = rgb(getComputedStyle(document.documentElement).getPropertyValue('--color-accent') || '#0033FF', [0, 0.2, 1]);
        var ink = rgb(getComputedStyle(document.documentElement).getPropertyValue('--color-ink') || '#0A0A0A', [0.04, 0.04, 0.04]);

        paper.insertBefore(canvas, wrap.nextSibling);

        /* A text's picture: one copy and the gap after it, capitals, at the
           strips' size × the screen's density × how much the near end magnifies
           it. Cached by its text, rebuilt when the size changes. */
        var aniso = g.getExtension('EXT_texture_filter_anisotropic');
        var MAXW = Math.min(8000, (g.getParameter(g.MAX_TEXTURE_SIZE) || 4096) - 8);
        var pics = {};
        var picKey = '';
        var FAMILY = '';
        var byRef = new Map();      // the same text array → its picture, without re-reading it every frame
        function picture(segs) {
            var known = byRef.get(segs);
            if (known) return known;
            var id = JSON.stringify(segs);
            if (pics[id]) { byRef.set(segs, pics[id]); return pics[id]; }
            var F = box.fs;
            var R = box.dpr * 1.5;
            var c = document.createElement('canvas');
            var x = c.getContext('2d');
            var gap = '   ';
            var parts = segs.concat([[gap, false]]).map(function (s) { return [caps(s[0]), s[1]]; });
            function setFont(r) {
                x.font = '700 ' + (F * r).toFixed(2) + 'px ' + FAMILY;
                if ('letterSpacing' in x) x.letterSpacing = (-0.04 * F * r).toFixed(2) + 'px';
            }
            setFont(R);
            var total = 0;
            parts.forEach(function (p) { total += x.measureText(p[0]).width; });
            if (total > MAXW) { R *= MAXW / total; setFont(R); total = 0; parts.forEach(function (p) { total += x.measureText(p[0]).width; }); }
            var capH = x.measureText('H').actualBoundingBoxAscent || F * R * 0.7;
            var asc = Math.ceil(capH + F * R * 0.3);
            var desc = Math.ceil(F * R * 0.3);
            c.width = Math.max(1, Math.ceil(total));
            c.height = asc + desc;
            setFont(R);
            x.textBaseline = 'alphabetic';
            var at = 0;
            parts.forEach(function (p) {
                var w = x.measureText(p[0]).width;
                if (p[1]) {
                    x.lineWidth = Math.max(0.024 * F * R, 1.2 * R);
                    x.lineJoin = 'round';
                    x.strokeStyle = 'rgb(0,255,0)';
                    x.strokeText(p[0], at, asc);
                } else {
                    x.fillStyle = 'rgb(255,0,0)';
                    x.fillText(p[0], at, asc);
                }
                at += w;
            });
            var tex = g.createTexture();
            // uploads on a unit of their own: never the goo's (an integer
            // texture), which a sampler2D on the same unit would refuse to draw
            g.activeTexture(g.TEXTURE3);
            g.bindTexture(g.TEXTURE_2D, tex);
            g.pixelStorei(g.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
            g.texImage2D(g.TEXTURE_2D, 0, g.RGBA, g.RGBA, g.UNSIGNED_BYTE, c);
            g.pixelStorei(g.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
            g.generateMipmap(g.TEXTURE_2D);
            g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MIN_FILTER, g.LINEAR_MIPMAP_LINEAR);
            g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MAG_FILTER, g.LINEAR);
            g.texParameteri(g.TEXTURE_2D, g.TEXTURE_WRAP_S, g.REPEAT);
            g.texParameteri(g.TEXTURE_2D, g.TEXTURE_WRAP_T, g.CLAMP_TO_EDGE);
            if (aniso) g.texParameterf(g.TEXTURE_2D, aniso.TEXTURE_MAX_ANISOTROPY_EXT, 8);
            // in the strip's own px: the copy's width, and where the picture's top
            // sits so the capitals are centred on the strip's middle
            pics[id] = { tex: tex, cw: c.width / R, top: capH / (2 * R) - asc / R, h: c.height / R };
            byRef.set(segs, pics[id]);
            return pics[id];
        }
        function forget() {
            Object.keys(pics).forEach(function (k) { g.deleteTexture(pics[k].tex); });
            pics = {};
            byRef.clear();
        }

        function resize() {
            canvas.style.left = box.left + 'px';
            canvas.style.top = box.top + 'px';
            canvas.style.width = box.w + 'px';
            canvas.style.height = box.h + 'px';
            var pw = Math.round(box.w * box.dpr), ph = Math.round(box.h * box.dpr);
            if (canvas.width !== pw) canvas.width = pw;
            if (canvas.height !== ph) canvas.height = ph;
            var key = [box.fs.toFixed(2), box.dpr, FAMILY].join('|');
            if (key !== picKey) { forget(); picKey = key; }
            // every strip's quad, in one buffer, written only when the layout changes
            var verts = new Float32Array(bands.length * 8);
            bands.forEach(function (b, i) {
                var q = b.geo;
                if (!q) return;
                var y0 = -q.H / 2 - 2, y1 = q.H / 2 + 2;
                verts.set([q.xl, y0, q.xr, y0, q.xl, y1, q.xr, y1], i * 8);
            });
            g.bindBuffer(g.ARRAY_BUFFER, quad);
            g.bufferData(g.ARRAY_BUFFER, verts, g.STATIC_DRAW);
        }

        /* The goo of THIS frame (assets/spotlight-dots.js works it out for
           whoever asks first, so the strips never show the last frame's), in
           cells — its classes as they are, 1 the core — uploaded only when it is
           a new one and near the strips, into a texture grown, never shrunk. */
        function goo(now) {
            // (outside a frame — a resize — the goo as it was last worked out)
            var cells = now !== null && window.FC_SPOT_ADVANCE ? window.FC_SPOT_ADVANCE(now) : window.FC_SPOT_CELLS;
            if (!cells || !cells.cls) { gooOn = false; gooSeen = null; return; }
            if (cells === gooSeen) return;
            gooSeen = cells;
            var Q = 6;
            var x0 = cells.x0, y0 = cells.y0, w = cells.w, h = cells.h;
            var near = (x0 + w) * Q > box.docLeft && x0 * Q < box.docLeft + box.w
                && (y0 + h) * Q > box.docTop && y0 * Q < box.docTop + box.h;
            gooOn = near;
            if (!near) return;
            g.activeTexture(g.TEXTURE2);
            g.bindTexture(g.TEXTURE_2D, gooTex);
            g.pixelStorei(g.UNPACK_ALIGNMENT, 1);
            if (w > gooW || h > gooH) {
                gooW = Math.max(w, Math.ceil(gooW * 1.25)); gooH = Math.max(h, Math.ceil(gooH * 1.25));
                g.texImage2D(g.TEXTURE_2D, 0, g.R8UI, gooW, gooH, 0, g.RED_INTEGER, g.UNSIGNED_BYTE, null);
            }
            g.texSubImage2D(g.TEXTURE_2D, 0, 0, 0, w, h, g.RED_INTEGER, g.UNSIGNED_BYTE, cells.cls, 0);
            gooBox = [x0, y0, w, h];
        }

        function draw(now, outside) {
            goo(outside ? null : now);
            g.viewport(0, 0, canvas.width, canvas.height);
            g.clearColor(0, 0, 0, 0);
            g.clear(g.COLOR_BUFFER_BIT);
            g.useProgram(prog);
            g.bindVertexArray(vao);
            g.uniform2f(U.uCanvas, box.w, box.h);
            g.uniform4f(U.uDoc, box.docLeft, box.docTop, canvas.height, canvas.width / box.w);
            g.uniform4f(U.uGooBox, gooBox[0], gooBox[1], gooBox[2], gooBox[3]);
            g.uniform1f(U.uGooOn, gooOn ? 1 : 0);
            g.uniform3fv(U.uBlue, blue);
            g.uniform3fv(U.uInk, ink);
            g.uniform1i(U.uA, 0);
            g.uniform1i(U.uB, 1);
            g.uniform1i(U.uGoo, 2);
            g.activeTexture(g.TEXTURE2);
            g.bindTexture(g.TEXTURE_2D, gooTex);
            g.bindBuffer(g.ARRAY_BUFFER, quad);
            for (var i = 0; i < bands.length; i++) {
                var b = bands[i], q = b.geo;
                if (!q) continue;
                var A = picture(b.base), B = picture(b.show);
                var slide = q.dir * b.pos;
                g.uniform2f(U.uC, q.cx, q.cy);
                g.uniform3f(U.uTurn, q.cos, q.sin, q.P);
                g.uniform1f(U.uH, q.H);
                g.uniform2f(U.uFill, fillAt(b, now), b.fill.side);
                g.uniform4f(U.uRowA, slide % A.cw, A.cw, A.top, A.h);
                g.uniform4f(U.uRowB, slide % B.cw, B.cw, B.top, B.h);
                g.activeTexture(g.TEXTURE0);
                g.bindTexture(g.TEXTURE_2D, A.tex);
                g.activeTexture(g.TEXTURE1);
                g.bindTexture(g.TEXTURE_2D, B.tex);
                g.drawArrays(g.TRIANGLE_STRIP, i * 4, 4);
            }
            g.bindVertexArray(null);
        }

        canvas.addEventListener('webglcontextlost', function (e) {
            e.preventDefault();
            canvas.remove();
            wrap.classList.remove('is-gl');
            gl = null;
            bands.forEach(function (b) { lightBand(b, b.fill.to, 0, b.show); });
        });

        return {
            ready: function () {
                FAMILY = getComputedStyle(bands[0].el.querySelector('.fc-band-v')).fontFamily;
            },
            resize: resize,
            draw: draw,
            /* Every text's picture made AHEAD of its first showing, one per
               idle moment: made on the frame that first needs it (a name the
               first time someone in the team is pointed at, a hover text the
               first time a strip is), it was a frame of its own — text drawn
               thousands of pixels wide, uploaded and mipmapped. */
            warm: function () {
                var todo = [];
                bands.forEach(function (b) { todo.push(b.base, b.alt); if (b.enter) todo.push(b.enter); });
                people.forEach(function (p) { if (p.name && p.name.length) todo.push(p.name); });
                var idle = window.requestIdleCallback || function (f) { return setTimeout(function () { f({ timeRemaining: function () { return 8; } }); }, 50); };
                // settles once every picture is made (the loading screen waits for it)
                return new Promise(function (done) {
                    (function next() {
                        if (!todo.length) { done(); return; }
                        idle(function () { var t = todo.shift(); if (t && t.length) picture(t); next(); }, { timeout: 400 });
                    })();
                });
            },
            texts: function () {
                var all = [];
                bands.forEach(function (b) { all.push(b.base, b.alt); if (b.enter) all.push(b.enter); });
                people.forEach(function (p) { if (p.name) all.push(p.name); });
                return all;
            }
        };
    }
    function rgb(css, fallback) {
        css = String(css || '').trim();
        var m = /^#([0-9a-f]{6})$/i.exec(css);
        if (!m) return fallback;
        var n = parseInt(m[1], 16);
        return [(n >> 16 & 255) / 255, (n >> 8 & 255) / 255, (n & 255) / 255];
    }

    /* ── The frame ──────────────────────────────────────────────────────────── */
    var raf = 0, last = 0, showing = true, ready = false;
    function speed() { return Math.max(18, 0.3 * box.fs); }   // px a second, along the strip
    function moving() {
        if (still.matches) return false;
        return bands.some(function (b) { return !b.hover && !b.held; });
    }
    function settling(now) {
        return bands.some(function (b) {
            return b.vel !== 0 || (now - b.fill.t0 < FILL_MS + 20);
        }) || !!window.FC_SPOT_CELLS;
    }
    /* Under the loading screen, nothing of the strips can be seen until its
       layers start to sweep (boot.js: fcLoader.revealing, and the
       fc:loader-reveal event that wakes them): no drawing until then, so the
       graphics card has all the more for what the page is still loading. */
    function covered() {
        var L = window.fcLoader;
        return !!(L && L.state === 'loading' && !L.revealing);
    }
    function frame(now) {
        raf = 0;
        if (!gl || !showing || covered()) { last = 0; return; }
        var dt = last ? Math.min(0.05, Math.max(0, (now - last) / 1000)) : 0;
        last = now;
        var v = speed();
        bands.forEach(function (b) {
            if (b.held) return;
            if (b.vel) {
                b.pos += b.vel * dt;
                b.vel *= Math.exp(-dt / 0.45);
                if (Math.abs(b.vel) < 2) b.vel = 0;
            }
            if (!b.hover && !still.matches) b.pos += v * dt;
        });
        /* Drawn every frame the screen shows: capped at 60 a second, a 90Hz
           screen got every other frame — 45 steps a second, a visible judder
           on words this big. One draw is a fraction of a millisecond. */
        gl.draw(now); lastDraw = now;
        if (moving() || settling(now)) raf = requestAnimationFrame(frame);
        else { last = 0; if (lastDraw !== now) { gl.draw(now); lastDraw = now; } }
    }
    var lastDraw = 0;
    function wake() {
        if (gl && ready && showing && !raf) raf = requestAnimationFrame(frame);
    }

    /* ── Hands on the strips ────────────────────────────────────────────────── */
    var suppressClick = null;
    bands.forEach(function (b) {
        var el = b.el;
        el.addEventListener('pointerenter', function (e) {
            if (e.pointerType === 'touch' || !fine.matches) return;
            b.hover = true;
            if (!b.flashing) lightBand(b, 1, sideOf(e, el), b.alt);
        });
        el.addEventListener('pointerleave', function (e) {
            if (!b.hover) return;
            b.hover = false;
            b.stay = false;
            // empties towards the edge the pointer left by — away from it
            settle(b, sideOf(e, el));
        });
        el.addEventListener('pointerdown', function (e) {
            if (e.button !== 0 || !gl) return;
            b.vel = 0;
            b.held = { id: e.pointerId, x: e.clientX, pos: b.pos, moved: false, trail: [[performance.now(), e.clientX]] };
        });
        el.addEventListener('pointermove', function (e) {
            var h = b.held;
            if (!h || h.id !== e.pointerId) return;
            var dx = e.clientX - h.x;
            if (!h.moved) {
                if (Math.abs(dx) < 6) return;
                h.moved = true;
                try { el.setPointerCapture(e.pointerId); } catch (err) {}
                el.classList.add('is-held');
            }
            b.pos = h.pos + b.geo.dir * dx * localPerScreen(b, e.clientX);
            var now = performance.now();
            h.trail.push([now, e.clientX]);
            while (h.trail.length > 2 && now - h.trail[0][0] > 90) h.trail.shift();
            wake();
        });
        function letGo(e) {
            var h = b.held;
            if (!h || h.id !== e.pointerId) return;
            b.held = null;
            el.classList.remove('is-held');
            if (h.moved) {
                suppressClick = el;
                var t = h.trail, span = t.length > 1 ? t[t.length - 1][0] - t[0][0] : 0;
                if (span > 0 && performance.now() - t[t.length - 1][0] < 60) {
                    var v = Math.max(-6, Math.min(6, (t[t.length - 1][1] - t[0][1]) / span)) * 1000;   // px/s on screen
                    b.vel = b.geo.dir * v * localPerScreen(b, e.clientX);
                }
            } else if (e.pointerType === 'touch' && !b.link && b.alt !== b.base && !b.flashing) {
                // a tap does what pointing at it does elsewhere: the hover text, and back
                lightBand(b, b.fill.to === 1 ? 0 : 1, 1, b.alt);
            }
            wake();
        }
        el.addEventListener('pointerup', letGo);
        el.addEventListener('pointercancel', letGo);
        el.addEventListener('click', function (e) {
            if (suppressClick !== el) return;
            suppressClick = null;
            e.preventDefault();
            e.stopImmediatePropagation();
        }, true);
        el.addEventListener('dragstart', function (e) { e.preventDefault(); });
        if (b.link) {
            el.addEventListener('focus', function () { if (!b.flashing) lightBand(b, 1, 1, b.alt); });
            el.addEventListener('blur', function () { settle(b, 1); });
        }
    });

    /* ── The team ───────────────────────────────────────────────────────────── */
    var people = [];
    function teamOn(p) {
        p.el.classList.add('is-hot');
        teamName = p.name && p.name.length ? p.name : null;
        if (teamName) bands.forEach(function (b) { if (!b.hover) settle(b, 1); });
    }
    function teamOff(p) {
        p.el.classList.remove('is-hot');
        if (teamName && teamName === p.name) {
            teamName = null;
            bands.forEach(function (b) { settle(b, 1); });
        }
    }
    Array.prototype.forEach.call(paper.querySelectorAll('.fc-person'), function (el) {
        var tpl = el.querySelector('template.fc-person-name');
        var p = { el: el, name: tpl ? segmentsOf(tpl.content) : null, shot: el.querySelector('.fc-person-shot') };
        people.push(p);
        el.addEventListener('focus', function () { teamOn(p); });
        el.addEventListener('blur', function () { if (hotPerson !== p) teamOff(p); });
        el.addEventListener('dragstart', function (e) { e.preventDefault(); });
    });

    /* Lit only on the person — as a speaker is (assets/speakers-belt.js): a
       cut-out's box is mostly air, the transparent quarters round the head and
       shoulders, and the portrait comes in, in colour, only while the pointer
       is on an opaque pixel of it. Each picture's alpha is a 64×64 map, made
       ahead and off the page's thread (assets/alpha-map.js); until it is
       ready the whole box counts. The people overlap a little, so the one
       found is the topmost with ink under the pointer, not the topmost box.
       Asked as the move arrives, while the layout is still the one just
       drawn; lit in the frame. */
    var OPAQUE = 40, GRID = 64;
    function onInk(img, x, y) {
        var b = img.getBoundingClientRect();
        // the picture's own box, inside the room left round it for its ring
        // (the padding on .fc-person-shot, template-parts/sections/hero.php)
        var pad = img.fcPad || (img.fcPad = (function (cs) {
            return [parseFloat(cs.paddingTop) || 0, parseFloat(cs.paddingRight) || 0, parseFloat(cs.paddingBottom) || 0, parseFloat(cs.paddingLeft) || 0];
        })(getComputedStyle(img)));
        var r = { left: b.left + pad[3], top: b.top + pad[0], right: b.right - pad[1], bottom: b.bottom - pad[2] };
        r.width = r.right - r.left; r.height = r.bottom - r.top;
        if (!r.width || !r.height || x < r.left || x > r.right || y < r.top || y > r.bottom) return false;
        var map = window.fcAlphaMap ? window.fcAlphaMap(img) : null;
        if (!map) return true;
        // object-fit: contain, standing on the floor in the middle
        var nw = img.naturalWidth || r.width, nh = img.naturalHeight || r.height;
        var scale = Math.min(r.width / nw, r.height / nh), dw = nw * scale, dh = nh * scale;
        var u = (x - (r.left + (r.width - dw) / 2)) / dw;
        var v = (y - (r.bottom - dh)) / dh;
        if (u < 0 || u > 1 || v < 0 || v > 1) return false;
        var col = Math.min(GRID - 1, Math.floor(u * GRID)), row = Math.min(GRID - 1, Math.floor(v * GRID));
        return map[(row * GRID + col) * 4 + 3] > OPAQUE;
    }
    function personAt(x, y) {
        for (var i = people.length - 1; i >= 0; i--) {
            if (people[i].shot && onInk(people[i].shot, x, y)) return people[i];
        }
        return null;
    }
    var hotPerson = null, foundPerson = null, teamFrame = 0;
    function lightPerson() {
        teamFrame = 0;
        if (foundPerson === hotPerson) return;
        if (hotPerson) teamOff(hotPerson);
        hotPerson = foundPerson;
        if (hotPerson) teamOn(hotPerson);
    }
    var teamRow = paper.querySelector('.fc-hero-team');
    if (teamRow && people.length) {
        /* A click counts on a person, not on the air round them, a tap as a
           mouse: the topmost picture with ink under the point opens, which is
           not always the box that was hit — the people overlap, and a press on
           one's transparent corner over the next one's shoulder is the next
           one. On air, nothing. The keyboard's Enter has no point and opens. */
        teamRow.addEventListener('click', function (e) {
            if (!e.detail) return;
            var link = e.target && e.target.closest ? e.target.closest('.fc-person') : null;
            if (!link) return;
            var p = personAt(e.clientX, e.clientY);
            if (p && p.el === link) return;
            e.preventDefault();
            e.stopPropagation();
            if (p && p.el.tagName === 'A') p.el.click();
        }, true);
        teamRow.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'touch') return;
            foundPerson = personAt(e.clientX, e.clientY);
            if (!teamFrame) teamFrame = requestAnimationFrame(lightPerson);
        }, { passive: true });
        teamRow.addEventListener('pointerleave', function () {
            foundPerson = null;
            if (teamFrame) { cancelAnimationFrame(teamFrame); teamFrame = 0; }
            lightPerson();
        });
    }
    // A button with nowhere to go: on a screen that cannot hover, a tap shows
    // its hover text, a second tap puts it back. Checked on the tap, not once.
    Array.prototype.forEach.call(document.querySelectorAll('.fc-cta-linkless'), function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();      // "#" would jump to the top
            if (window.matchMedia && window.matchMedia('(hover: hover)').matches) return;
            link.classList.toggle('is-alt');
        });
    });

    /* ── Arriving ───────────────────────────────────────────────────────────
     * Every time the page is arrived on, the moment the loading screen has gone
     * (the full one, or the short one of a return), confetti, and the strips flash
     * one after another — 1, 2, 3, each starting a beat after the last so they
     * run as one wave — each filling with white and the dashboard's entrance
     * words for a moment, then emptying upwards.
     *
     * Nothing interrupts a flash: the pointer coming on or off a strip mid-flash
     * is noted, not acted on. When the flash is over, a strip the pointer is on
     * stays filled and keeps the entrance words until the pointer leaves it;
     * any other goes back to how it should be. With no loading screen on the
     * site, the same happens once the page has loaded. */
    // each strip holds its entrance words for HOLD ms: FOSSCOMM → Home, "how long
    // each strip holds its words" (data-fc-enter-hold, 1120 when not set)
    var STAGGER = 150, HOLD = (wrap && parseInt(wrap.getAttribute('data-fc-enter-hold'), 10)) || 1120;
    function flash(b) {
        if (!b.enter || !b.enter.length) return;
        b.flashing = true;
        lightBand(b, 1, 1, b.enter);
        setTimeout(function () {
            b.flashing = false;
            if (b.hover) { b.stay = true; lightBand(b, 1, 0, b.enter); }
            else settle(b, -1);
        }, HOLD);
    }
    var whenReady = [];
    function onReady(fn) { if (ready || !gl) fn(); else whenReady.push(fn); }
    var entered = false;
    /* How long the entrance moves for (the confetti's fall is the longest of
       it): window.fcBusyUntil, so that work that can wait — the globe's
       pictures, MapLibre's drawing out of sight (assets/venue-map.js) — waits
       until it is over. */
    var ENTRANCE_MS = Math.max(4000, STAGGER * bands.length + HOLD + 300);
    function enter() {
        if (entered) return;
        entered = true;
        window.fcBusyUntil = Math.max(window.fcBusyUntil || 0, performance.now() + ENTRANCE_MS);
        if (window.fcConfetti) window.fcConfetti();
        onReady(function () {
            bands.forEach(function (b, i) { setTimeout(function () { flash(b); }, i * STAGGER); });
        });
    }
    /* Every arrival on the page: as the loading screen goes (the full one, or
       the short one a return within a visit gets — inc/loader.php), or, with
       no loading screen on the site, once the page has loaded. */
    (function () {
        var L = window.fcLoader;
        if (L && L.state === 'loading') {
            document.addEventListener('fc:loader-done', enter, { once: true });
        } else if (document.readyState === 'complete') {
            enter();
        } else {
            window.addEventListener('load', enter, { once: true });
        }
    })();

    /* ── Start ──────────────────────────────────────────────────────────────── */
    var queued = false;
    function relayout() {
        queued = false;
        layout();
        if (gl && ready) { gl.resize(); gl.draw(performance.now(), true); gl.warm(); wake(); }
    }
    function soon() { if (!queued) { queued = true; requestAnimationFrame(relayout); } }

    function fontsFor(texts) {
        if (!document.fonts || !document.fonts.load) return Promise.resolve();
        var v = bands[0] && bands[0].el.querySelector('.fc-band-v');
        if (!v) return Promise.resolve();
        var font = '700 32px ' + getComputedStyle(v).fontFamily;
        var sample = texts.map(function (segs) { return caps(segs.map(function (s) { return s[0]; }).join('')); }).join(' ');
        return document.fonts.load(font, sample).catch(function () {});
    }

    /* The strips' pictures, every text drawn and handed to the graphics card,
       are part of what the loading screen waits for (window.fcWarming,
       assets/loader/boot.js): made while it is up, not in its swipe. */
    var warmed = function () {};
    (window.fcWarming = window.fcWarming || []).push(new Promise(function (r) {
        warmed = r;
        setTimeout(r, 8000);         // whatever happens
    }));
    function start() {
        gl = makeGL();
        layout();
        if (!gl) { warmed(); return; }
        var texts = gl.texts();
        // the words are drawn once their face is in, never in a stand-in that
        // then swaps; if it never comes, after a few seconds in whatever there is
        Promise.race([
            fontsFor(texts),
            new Promise(function (r) { setTimeout(r, 3000); })
        ]).then(function () {
            if (!gl) return;
            gl.ready();
            layout();
            gl.resize();
            ready = true;
            gl.draw(performance.now(), true);
            wrap.classList.add('is-gl');
            gl.warm().then(warmed);
            wake();
            var q = whenReady; whenReady = [];
            q.forEach(function (fn) { fn(); });
        });
    }

    if ('IntersectionObserver' in window && wrap) {
        new IntersectionObserver(function (entries) {
            showing = entries[entries.length - 1].isIntersecting;
            if (showing) wake();
        }).observe(wrap);
    }
    if ('ResizeObserver' in window) new ResizeObserver(soon).observe(paper);
    window.addEventListener('resize', soon);
    window.addEventListener('load', soon);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(soon);
    onChange(still, wake);
    onChange(desktop, soon);
    document.addEventListener('fc:loader-reveal', wake);
    document.addEventListener('fc:loader-done', wake);

    start();
})();

/* ── The buttons on a phone: as far apart as they stand from the sides ──────
 * Under 1024px they stand two to a line (template-parts/sections/hero.php),
 * their columns the panel's side padding apart. Here their size is worked out
 * so the second column ends exactly that far from the right edge: the same air
 * left, between and right, the first column still on the line of everything
 * else. The stylesheet's own size, from the labels' lengths, is the first
 * frame's; this one is from the labels as drawn, once their face is in, and
 * again whenever the panel's width changes. A button is its text and its ">",
 * which grow with the size, and the fixed gap between them. The stylesheet
 * caps the size at the buttons' usual one. */
(function () {
    'use strict';
    if (!window.matchMedia || !window.getComputedStyle) return;
    var list = [].filter.call(document.querySelectorAll('.fc-hero-ctas-2'), function (ul) {
        return !ul.closest('.fc-goo-world');          // not the cursor's inside copy
    })[0];
    if (!list) return;
    var links = [].slice.call(list.querySelectorAll('.fc-hero-cta'));
    if (links.length < 2) return;
    var narrow = window.matchMedia('(max-width: 1023.98px)');
    var lastW = -1, queued = 0;
    // never from a stand-in face: until the labels' own is in, the stylesheet's size holds
    var faceIn = !(document.fonts && document.fonts.ready);

    function fit() {
        queued = 0;
        if (!faceIn) return;
        var w = list.clientWidth;
        if (!narrow.matches || !w) { list.style.removeProperty('--fc-cta-fs'); lastW = -1; return; }
        if (w === lastW) return;
        lastW = w;
        // measured at the stylesheet's size, each line as wide as its text
        // wants, without the widths the hover pinned (assets/hover-scramble.js)
        list.style.removeProperty('--fc-cta-fs');
        var pinned = links.map(function (a) { var m = a.style.minWidth; a.style.minWidth = ''; return m; });
        var lines = links.map(function (a) { return a.querySelector('.fc-cta-line') || a; });
        lines.forEach(function (l) { l.style.width = 'max-content'; l.style.whiteSpace = 'nowrap'; });
        var f0 = parseFloat(getComputedStyle(links[0]).fontSize) || 0;
        var gap = parseFloat(getComputedStyle(list).columnGap) || 0;
        var grow = [0, 0], still = [0, 0];
        lines.forEach(function (l, i) {
            var g = parseFloat(getComputedStyle(l).columnGap) || 0;
            var c = i % 2, wl = l.getBoundingClientRect().width;
            if (wl > grow[c] + still[c]) { grow[c] = wl - g; still[c] = g; }
        });
        lines.forEach(function (l) { l.style.width = ''; l.style.whiteSpace = ''; });
        var room = w - gap - still[0] - still[1] - 1;   // a pixel spare: never a wrap from rounding
        if (f0 > 0 && grow[0] + grow[1] > 0 && room > 0) {
            list.style.setProperty('--fc-cta-fs', (f0 * room / (grow[0] + grow[1])).toFixed(3) + 'px');
        }
        // the hover's pins again, at the new size
        links.forEach(function (a, i) {
            if (pinned[i]) a.style.minWidth = a.getBoundingClientRect().width + 'px';
        });
    }
    function soon() { if (!queued) queued = requestAnimationFrame(fit); }

    if (!faceIn) document.fonts.ready.then(function () { faceIn = true; lastW = -1; fit(); });
    else fit();
    if ('ResizeObserver' in window) new ResizeObserver(soon).observe(list);
    else window.addEventListener('resize', soon);
    if (narrow.addEventListener) narrow.addEventListener('change', function () { lastW = -1; soon(); });
})();

/* ── A team picture that does not load ─────────────────────────────────────
 * A broken picture shows its alt text, the person's name, and the ring is
 * drawn round the words. The person is left out instead (.is-gone), and the
 * team's room too once nobody is left. (The server already leaves out a
 * picture whose file it knows is gone; this is for the rest: another host, a
 * file removed since the page was made.) */
(function () {
    'use strict';
    var team = [].filter.call(document.querySelectorAll('.fc-hero-team'), function (t) {
        return !t.closest('.fc-goo-world');
    })[0];
    if (!team) return;
    var room = team.closest('.fc-hero-team-room');
    [].forEach.call(team.querySelectorAll('.fc-person'), function (p) {
        var img = p.querySelector('.fc-person-photo:not(.is-lit) img');
        if (!img) return;
        function gone() {
            p.classList.add('is-gone');
            if (room && !team.querySelector('.fc-person:not(.is-gone)')) room.classList.add('is-gone');
        }
        if (img.complete && !img.naturalWidth && img.getAttribute('src')) gone();
        else img.addEventListener('error', gone, { once: true });
    });
})();

/* ── The team, spaced from the pictures themselves ─────────────────────────
 * The server spaces the people so that their rings touch and never overlap,
 * from each cut-out's outline (fc_alpha_profile() in inc/helpers.php, "Spacing
 * the team" in template-parts/sections/hero.php). Where it could not read the
 * pictures (data-fc-team-shaped="0": a file it cannot open, or no GD for the
 * format) the boxes only overlap by a guessed sliver and the rings run into
 * each other. Then the outlines are read here instead, from the pictures as
 * loaded, in exactly the server's way — scanned 256px tall, 128 rows, ink from
 * half covered on — and the same numbers are set. A picture the page may not
 * read (another host without CORS) leaves the row as it was. */
(function () {
    'use strict';
    var team = [].filter.call(document.querySelectorAll('.fc-hero-team[data-fc-team-shaped="0"]'), function (t) {
        return !t.closest('.fc-goo-world');           // not the cursor's inside copy
    })[0];
    if (!team || !window.Promise) return;
    var people = [].slice.call(team.querySelectorAll('.fc-person'));
    var imgs = people.map(function (p) { return p.querySelector('.fc-person-photo:not(.is-lit) img'); });
    if (!people.length || imgs.some(function (i) { return !i; })) return;
    var ROWS = 128;

    function loaded(img) {
        if (img.complete && img.naturalWidth) return Promise.resolve();
        return new Promise(function (res, rej) {
            img.addEventListener('load', res, { once: true });
            img.addEventListener('error', rej, { once: true });
        });
    }
    function profile(img) {
        var w = img.naturalWidth, h = img.naturalHeight;
        var sh = Math.min(256, h), sw = Math.max(1, Math.round(w * sh / h));
        var cv = document.createElement('canvas');
        cv.width = sw; cv.height = sh;
        var cx = cv.getContext('2d');
        cx.drawImage(img, 0, 0, sw, sh);
        var a = cx.getImageData(0, 0, sw, sh).data;    // throws for a picture the page may not read
        var left = [], right = [];
        for (var r = 0; r < ROWS; r++) {
            var y = Math.min(sh - 1, Math.floor((r + 0.5) * sh / ROWS)), first = -1, last = -1, x;
            for (x = 0; x < sw; x++) if (a[(y * sw + x) * 4 + 3] > 127) { first = x; break; }
            if (first >= 0) for (x = sw - 1; x >= first; x--) if (a[(y * sw + x) * 4 + 3] > 127) { last = x; break; }
            left.push(first < 0 ? null : first / sh);
            right.push(first < 0 ? null : (sw - 1 - last) / sh);
        }
        return { left: left, right: right, ar: w / h };
    }
    function least(v) {
        var m = Infinity;
        for (var i = 0; i < v.length; i++) if (v[i] !== null && v[i] < m) m = v[i];
        return m === Infinity ? 0 : m;
    }

    Promise.all(imgs.map(loaded)).then(function () {
        var shapes;
        try { shapes = imgs.map(profile); } catch (e) { return; }
        var a = 0;
        people.forEach(function (p, k) {
            var m = 0;
            if (k > 0) {
                var l = shapes[k - 1].right, r = shapes[k].left, best = Infinity;
                for (var y = 0; y < ROWS; y++) if (l[y] !== null && r[y] !== null && l[y] + r[y] < best) best = l[y] + r[y];
                m = best === Infinity ? least(l) + least(r) : best;
            }
            a += shapes[k].ar - m;
            p.style.setProperty('--fc-ar', shapes[k].ar.toFixed(4));
            p.style.setProperty('--fc-m', m.toFixed(5));
            p.classList.remove('is-free');
        });
        var first = shapes[0].left, top = 0;
        for (var y = 0; y < ROWS; y++) if (first[y] !== null) { top = y / ROWS; break; }
        team.style.setProperty('--fc-team-a', Math.max(0.2, a).toFixed(5));
        team.style.setProperty('--fc-team-la', least(first).toFixed(5));
        team.style.setProperty('--fc-team-ra', least(shapes[shapes.length - 1].right).toFixed(5));
        team.style.setProperty('--fc-team-top', top.toFixed(5));
        team.style.removeProperty('--fc-ring');            // the rings counted again (4.5px, the stylesheet's)
        team.setAttribute('data-fc-team-shaped', '1');
    }, function () { /* a picture that did not load: the row as it was */ });
})();
