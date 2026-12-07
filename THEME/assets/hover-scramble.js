/* FOSSCOMM 2026 — link/button "hover scramble swap".
 *
 * Drives the optional "hover text" the admin sets per CTA (Home CTAs, Get
 * Involved cards, Sponsor "Become a sponsor", Footer links). When a link has
 * any descendant with a non-empty data-fc-hover-alt, hovering the WHOLE link
 * types each labelled span from its default text into the alt text in pixels,
 * with window.fcPixelSwap (assets/scramble.js — the same effect as the FAQ).
 *
 * Links WITHOUT any hover-alt set keep their existing CSS hover (accent-link
 * underline) untouched — no JS interference.
 *
 * Mobile (viewport < lg breakpoint = 1024px) behaviour:
 *   • CSS :hover stays off (that's gated by the lg media queries in the
 *     per-section stylesheets — not this file).
 *   • The hover-text reveal is a desktop-pointer affordance only. A tap on a
 *     real link navigates immediately (no reveal-first / two-tap); blank links
 *     do nothing (the global dead-href guard swallows the tap).
 *
 * Additionally, this file installs a global click guard: any <a> whose href
 * is missing, empty, or just "#" no longer navigates anywhere (the browser
 * default of "reload / jump to top" was getting users sent home from CTAs
 * that the admin had left blank).
 */
(function () {
    'use strict';

    var mqMobile = window.matchMedia && window.matchMedia('(max-width: 1023.98px)');
    var isMobile = mqMobile ? mqMobile.matches : false;
    if (mqMobile) {
        var onChange = function (e) { isMobile = e.matches; };
        if (mqMobile.addEventListener) mqMobile.addEventListener('change', onChange);
        else if (mqMobile.addListener) mqMobile.addListener(onChange);
    }

    function isDeadAnchor(a) {
        if (!a || a.tagName !== 'A') return false;
        var href = a.getAttribute('href');
        if (href === null) return true;
        var t = href.trim();
        return t === '' || t === '#';
    }

    // Global: a click on any <a> with empty/missing/"#" href is silently
    // cancelled. Runs in capture so it beats anything else that might want
    // to act on the click (analytics, smooth-scroll handlers, etc.) — but
    // it ONLY fires for dead hrefs, so real links are untouched.
    document.addEventListener('click', function (e) {
        var anchor = e.target && e.target.closest && e.target.closest('a');
        if (anchor && isDeadAnchor(anchor)) {
            e.preventDefault();
        }
    }, true);

    function bind(link) {
        var targets = link.querySelectorAll('[data-fc-hover-default][data-fc-hover-alt]');
        // No populated alt anywhere → nothing to scramble. Leave the link's
        // native :hover styling (accent-link, underline-link) alone.
        var hasAlt = false;
        for (var i = 0; i < targets.length; i++) {
            if ((targets[i].getAttribute('data-fc-hover-alt') || '') !== '') { hasAlt = true; break; }
        }
        if (!hasAlt) return;

        // --- Stable hitbox ------------------------------------------------
        // Reserve the LINK's hitbox at its default-content width, so swapping to
        // a SHORTER hover label can't shrink the link out from under the cursor
        // (which would yank the hitbox away → mouseleave → revert/grow →
        // mouseenter → … a rapid flicker loop). We pin the LINK — not the label
        // spans — so the text + trailing arrow still pack tightly together (the
        // arrow stays right next to the actual text); the reserved slack sits
        // PAST the arrow, inside the hitbox. Re-measured after fonts load and on
        // resize, since the labels change size at the md breakpoint.
        function pinLink() {
            var cs = window.getComputedStyle ? window.getComputedStyle(link) : null;
            if (cs && cs.display === 'inline') link.style.display = 'inline-block';  // make min-width apply to plain <a>
            link.style.minWidth = '';                      // release to read natural width
            var w = link.getBoundingClientRect().width;
            if (w > 0) link.style.minWidth = w + 'px';
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(pinLink);
        } else {
            pinLink();
        }
        var repinTimer;
        window.addEventListener('resize', function () {
            clearTimeout(repinTimer);
            repinTimer = setTimeout(pinLink, 200);
        }, { passive: true });

        /* Which words the link shows, or is on its way to. A second "enter"
           while it already shows its hover text changes nothing: Chrome sends
           one again whenever the letters under a resting pointer are rewritten,
           and a click focuses the link — each used to start the words over. */
        var showing = 'data-fc-hover-default';
        function scrambleTo(attr) {
            if (attr === showing) return;
            showing = attr;
            targets.forEach(function (el) {
                var to = el.getAttribute(attr);
                // attr unset = leave the span alone. Empty string is allowed
                // and DOES animate — it scrambles the current text out to
                // nothing, which is how "only English hover set" makes the
                // Greek span disappear (and vice versa).
                if (to === null) return;
                if (typeof window.fcPixelSwap === 'function') {
                    window.fcPixelSwap(el, to);  // the pixel type-in (see scramble.js)
                } else {
                    el.textContent = to;     // graceful fallback if scramble.js failed
                }
            });
        }

        // ----- Desktop pointer hover + keyboard focus -----
        link.addEventListener('mouseenter', function () {
            if (isMobile) return;
            scrambleTo('data-fc-hover-alt');
        });
        link.addEventListener('mouseleave', function () {
            if (isMobile) return;
            scrambleTo('data-fc-hover-default');
        });
        link.addEventListener('focus', function () {
            if (isMobile) return;
            scrambleTo('data-fc-hover-alt');
        }, true);
        link.addEventListener('blur', function () {
            if (isMobile) return;
            scrambleTo('data-fc-hover-default');
        }, true);

        // ----- Mobile -----
        // No tap-to-scramble on a real link: a tap navigates immediately (the
        // browser default) instead of first revealing the hover text and needing
        // a second tap. A button with NO link (the donation button before its
        // page exists, say) has nothing else to do with a tap, so there the tap
        // is the hover: it scrambles to the hover text, a second tap back. The
        // guard above has already stopped the "#" jumping to the top. Checked on
        // the tap — a tablet that gains a trackpad goes back to hovering. The
        // hero's own buttons do this their way (assets/hero.js).
        if (isDeadAnchor(link) && !link.classList.contains('fc-cta-linkless')) {
            var shown = false;
            link.addEventListener('click', function () {
                if (window.matchMedia && window.matchMedia('(hover: hover)').matches) return;
                shown = !shown;
                scrambleTo(shown ? 'data-fc-hover-alt' : 'data-fc-hover-default');
            });
        }
    }

    function init() {
        document.querySelectorAll('[data-fc-hover-link]').forEach(bind);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
