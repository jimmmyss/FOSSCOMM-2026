/* FOSSCOMM 2026 — confetti, for arriving (assets/hero.js calls
 * window.fcConfetti() the moment the loading screen has gone).
 *
 * The PDP guide's confetti, in the site's colours: it bursts in from both side
 * edges of the screen, up and inwards, and rains down over the whole of it and
 * off the bottom — thick along the edges, thinning out towards the middle, a few
 * pieces reaching it. Each piece turns and flutters as it falls.
 *
 * One canvas over the page, fixed to the screen, drawn only while any piece is
 * on it and then removed. It takes no pointer: the site is usable underneath
 * from the first frame. Not for a reader who has asked for less movement.
 */
(function () {
    'use strict';

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    var PER_SIDE = 320;   // twice the first 160
    var GRAVITY = 0.15;   // px per frame², at 60 frames a second
    var DRAG = 0.985;     // per frame: a piece thrown at v travels about 67 v
    // the accent, the lit-ring orange, the small print's light blue, ink, the outline's sky
    var COLOURS = ['#0033FF', '#EE8101', '#8CA3FF', '#0A0A0A', '#99D0DE'];
    var canvas = null, ctx = null, W = 0, H = 0, dpr = 1, pieces = [], raf = 0, last = 0;

    function setUp() {
        canvas = document.createElement('canvas');
        canvas.className = 'fc-confetti';
        canvas.setAttribute('aria-hidden', 'true');
        var s = canvas.style;
        s.position = 'fixed'; s.left = '0'; s.top = '0'; s.width = '100%'; s.height = '100%';
        s.pointerEvents = 'none'; s.zIndex = '70';
        document.body.appendChild(canvas);
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = window.innerWidth;
        H = window.innerHeight;
        canvas.width = Math.round(W * dpr);
        canvas.height = Math.round(H * dpr);
        ctx = canvas.getContext('2d');
    }

    function burst(dir) {
        var x = dir > 0 ? -8 : W + 8;
        var k = Math.max(1, Math.min(1.6, W / 1400));   // a little bigger on a big screen
        /* As thick on a phone as on the desktop it was made on, not thicker:
           as many pieces for the width as a 1400px window has. All 640 on a
           phone's 390px were four times as dense, each one drawn on the page's
           thread every frame — at the moment the mascot arrives. */
        var n = Math.round(PER_SIDE * Math.max(0.25, Math.min(1, W / 1400)));
        for (var i = 0; i < n; i++) {
            // how far in it is thrown: most only a little way, fewer and fewer
            // further in, a few as far as the middle and just past it
            var reach = W * 0.56 * Math.pow(Math.random(), 1.8);
            pieces.push({
                x: x, y: H * (0.04 + Math.random() * 0.72),
                vx: dir * reach * (1 - DRAG),
                vy: -(2 + Math.random() * 8),     // thrown up first, so the burst hangs before it falls
                w: (5 + Math.random() * 5) * k, h: (3 + Math.random() * 3) * k,
                spin: Math.random() * Math.PI, vs: (Math.random() - 0.5) * 0.4,
                tilt: Math.random() * Math.PI, vt: 0.08 + Math.random() * 0.12,
                colour: COLOURS[Math.floor(Math.random() * COLOURS.length)]
            });
        }
        /* By colour, so that a frame sets each colour once rather than once a
           piece: 640 pieces in flight. The order they are drawn in is never
           seen — they are all the same size, scattered. */
        pieces.sort(function (a, b) { return a.colour < b.colour ? -1 : a.colour > b.colour ? 1 : 0; });
    }

    function frame(now) {
        var dt = Math.min(2.5, (now - last) / 16.7);
        last = now;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        var drag = Math.pow(DRAG, dt);
        var kept = [], colour = null;
        for (var i = 0; i < pieces.length; i++) {
            var p = pieces[i];
            p.vx *= drag;
            p.vy = p.vy * drag + GRAVITY * dt;
            p.x += p.vx * dt;
            p.y += p.vy * dt;
            p.spin += p.vs * dt;
            p.tilt += p.vt * dt;
            if (p.y > H + 20) continue;            // fallen off the screen
            kept.push(p);
            // turned by its spin and squashed by its flutter, in one step
            var c = Math.cos(p.spin), s = Math.sin(p.spin), f = Math.cos(p.tilt);
            ctx.setTransform(dpr * c, dpr * s, -dpr * s * f, dpr * c * f, dpr * p.x, dpr * p.y);
            if (p.colour !== colour) { colour = p.colour; ctx.fillStyle = colour; }
            ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
        }
        pieces = kept;
        if (pieces.length) {
            raf = requestAnimationFrame(frame);
        } else {
            raf = 0;
            canvas.remove();
            canvas = null;
        }
    }

    window.fcConfetti = function () {
        if (reduce && reduce.matches) return;
        if (!canvas) setUp();
        burst(1);
        burst(-1);
        if (!raf) {
            last = performance.now();
            raf = requestAnimationFrame(frame);
        }
    };
})();
