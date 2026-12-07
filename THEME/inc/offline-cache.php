<?php
/**
 * Pictures and files kept between pages — a service worker.
 *
 * Going from the landing page to a news article and back used to fetch every
 * portrait, logo and font again, as far as the server's own cache headers let
 * it. This keeps them in the browser instead: the second page, and every page
 * after, draws them from the visitor's own copy at once.
 *
 *   • Pictures, fonts, stylesheets and scripts — the theme's, the uploads', the
 *     web fonts and the map's — come from the copy first, and the copy is
 *     refreshed quietly behind it, so a replaced picture shows on the next visit.
 *   • Pages themselves are never kept: they always come fresh from the server,
 *     so nothing anyone edits in the dashboard is ever shown out of date.
 *   • The dashboard, logins and the REST API are left alone entirely.
 *   • The copy is named after the theme's version and the old one is cleared
 *     when it changes; a few hundred files at most.
 *
 * Served from the site's root (/?fc-sw=1), not from the theme's folder: a
 * worker only looks after the pages under the folder it is served from. The
 * filter 'fc_offline_cache_enabled' returning false switches it off — and the
 * worker then removes itself and its copies from every browser that had it.
 */
if (!defined('ABSPATH')) {
    exit;
}

function fc_offline_cache_enabled(): bool {
    return (bool) apply_filters('fc_offline_cache_enabled', true);
}

/** The worker's own address, and the part of the site it looks after. */
function fc_offline_cache_scope(): string {
    $path = (string) parse_url(home_url('/'), PHP_URL_PATH);
    return $path === '' ? '/' : trailingslashit($path);
}

add_action('init', 'fc_offline_cache_serve', 0);
function fc_offline_cache_serve() {
    if (!isset($_GET['fc-sw'])) return;
    nocache_headers();
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: ' . fc_offline_cache_scope());
    header('X-Robots-Tag: noindex');

    if (!fc_offline_cache_enabled()) {
        // switched off: take itself and everything it kept away
        echo "self.addEventListener('install',function(){self.skipWaiting();});"
           . "self.addEventListener('activate',function(e){e.waitUntil(caches.keys().then(function(k){return Promise.all(k.filter(function(n){return n.indexOf('fc-')===0;}).map(function(n){return caches.delete(n);}));}).then(function(){return self.registration.unregister();}));});";
        exit;
    }

    $version = defined('FC_THEME_VERSION') ? FC_THEME_VERSION : '1';
    $origin  = (string) wp_parse_url(home_url('/'), PHP_URL_SCHEME) . '://' . (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    $port    = wp_parse_url(home_url('/'), PHP_URL_PORT);
    if ($port) $origin .= ':' . $port;
    $config = [
        'cache'  => 'fc-files-' . $version,
        'scope'  => fc_offline_cache_scope(),
        'origin' => $origin,
        // other hosts whose files are worth keeping: the web fonts, the map
        'hosts'  => ['fonts.googleapis.com', 'fonts.gstatic.com', 'unpkg.com', 'cdn.jsdelivr.net', 'tiles.openfreemap.org'],
        'max'    => 400,
    ];
    echo 'var FC=' . wp_json_encode($config) . ";\n";
    ?>
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (names) {
        return Promise.all(names.filter(function (n) { return n.indexOf('fc-') === 0 && n !== FC.cache; })
            .map(function (n) { return caches.delete(n); }));
    }).then(function () { return self.clients.claim(); }));
});

var KEEP = /\.(?:png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|otf|css|js|json|pbf|mvt)(?:$|\?)/i;
function worthKeeping(req) {
    if (req.method !== 'GET' || req.headers.has('range')) return false;
    var u = new URL(req.url);
    if (u.origin === FC.origin) {
        if (u.pathname.indexOf('/wp-admin/') !== -1 || u.pathname.indexOf('/wp-json/') !== -1
            || u.pathname.indexOf('wp-login') !== -1 || u.searchParams.has('fc-sw')
            || u.searchParams.has('preview') || u.searchParams.has('fc_loader_preview')) return false;
        var d = req.destination;
        return d === 'image' || d === 'font' || d === 'style' || d === 'script' || KEEP.test(u.pathname);
    }
    return FC.hosts.indexOf(u.hostname) !== -1;
}

var trimming = false;
function trim(cache) {
    if (trimming) return;
    trimming = true;
    cache.keys().then(function (keys) {
        var extra = keys.length - FC.max;
        return Promise.all(keys.slice(0, Math.max(0, extra)).map(function (k) { return cache.delete(k); }));
    }).then(function () { trimming = false; }, function () { trimming = false; });
}

self.addEventListener('fetch', function (e) {
    var req = e.request;
    if (req.mode === 'navigate' || !worthKeeping(req)) return;      // pages: always fresh
    e.respondWith(caches.open(FC.cache).then(function (cache) {
        return cache.match(req).then(function (kept) {
            var fresh = fetch(req).then(function (res) {
                // a good answer is kept (an opaque one too, for a picture from
                // another host the page could not read anyway)
                if (res && (res.ok || res.type === 'opaque')) {
                    cache.put(req, res.clone()).then(function () { trim(cache); });
                }
                return res;
            });
            if (kept) {
                e.waitUntil(fresh.catch(function () {}));   // refreshed quietly behind the copy
                return kept;
            }
            return fresh;
        });
    }));
});
<?php
    exit;
}

/* The page asks for the worker once it has finished loading — never in the way
   of the page itself, nor of the loading screen. */
add_action('wp_footer', 'fc_offline_cache_register', 99);
function fc_offline_cache_register() {
    if (is_admin() || is_customize_preview()) return;
    $url   = add_query_arg('fc-sw', '1', home_url('/'));
    $scope = fc_offline_cache_scope();
    $js = 'if("serviceWorker" in navigator){window.addEventListener("load",function(){setTimeout(function(){'
        . 'navigator.serviceWorker.register(' . wp_json_encode($url) . ',{scope:' . wp_json_encode($scope) . '}).catch(function(){});'
        . '},1500);});}';
    wp_print_inline_script_tag($js, ['id' => 'fc-offline-cache']);
}
