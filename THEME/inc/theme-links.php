<?php
/**
 * Saved links into another copy of this theme, read as this copy's own files.
 *
 * Pictures picked or pasted in the dashboard are saved as full addresses, and
 * one picked from the theme's own files points into its folder
 * (…/themes/FOSSCOMM 2026 4.0/assets/…; older versions also saved their
 * placeholder team photos that way). Each version
 * of the theme installs in a folder of its own, beside the one before, so those
 * addresses would keep loading the older copy's files, and break once it is
 * deleted.
 *
 * So every link in the theme's own settings (options named fc_…) that points
 * into ANOTHER theme folder's assets/ is read as this copy's same file, when
 * this copy has it. Nothing is written back: the database keeps what it had,
 * and switching back to the older theme finds everything where it was. Links to
 * uploads, to other sites, or to files this copy does not have are left alone.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** One address: this copy's own when it points at another theme folder's assets/ file that this copy has too. */
function fc_own_theme_url(string $url): string {
    static $root = null, $self = null, $host = null;
    if ($root === null) {
        $root = rtrim((string) wp_parse_url(get_theme_root_uri(), PHP_URL_PATH), '/') . '/';
        $self = get_template();
        $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }
    $p = wp_parse_url($url);
    if (!is_array($p) || empty($p['path']) || strpos($p['path'], $root) !== 0) return $url;
    if (!empty($p['host']) && strtolower($p['host']) !== $host) return $url;
    $rest = substr($p['path'], strlen($root));                 // "<folder>/assets/…"
    $cut = strpos($rest, '/');
    if ($cut === false) return $url;
    $file = substr($rest, $cut + 1);
    if (rawurldecode(substr($rest, 0, $cut)) === $self || strpos($file, 'assets/') !== 0) return $url;
    $rel = rawurldecode($file);
    if (strpos($rel, '..') !== false || !is_file(FC_THEME_DIR . '/' . $rel)) return $url;
    return FC_THEME_URI . '/' . $file
        . (isset($p['query']) ? '?' . $p['query'] : '')
        . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

/**
 * The file on this server that an address shows: one under the uploads, under
 * any theme's folder, or under wp-content, matched by its path, whatever the
 * host it was saved with (http or https, with www or without, an older
 * address of the site). '' when there is no such file here. For pictures whose
 * size or outline must be read from the file itself, wherever they were put —
 * the media library knows its own, this finds the rest. It only ever reads a
 * picture's size and shape from what it finds.
 */
function fc_local_file_for_url(string $url, &$under = null): string {
    $under = false;                                   // set: the address is in a folder this site serves files from
    $p = wp_parse_url($url);
    if (!is_array($p) || empty($p['path'])) return '';
    $up = wp_get_upload_dir();
    $roots = [
        [(string) wp_parse_url((string) $up['baseurl'], PHP_URL_PATH), (string) $up['basedir']],
        [(string) wp_parse_url(get_theme_root_uri(), PHP_URL_PATH), get_theme_root()],
        [(string) wp_parse_url(content_url(), PHP_URL_PATH), WP_CONTENT_DIR],
    ];
    foreach ($roots as $root) {
        $base = rtrim($root[0], '/') . '/';
        if ($base === '/' || strpos($p['path'], $base) !== 0) continue;
        $rel = rawurldecode(substr($p['path'], strlen($base)));
        if ($rel === '' || strpos($rel, '..') !== false) return '';
        $under = true;
        $file = rtrim($root[1], '/\\') . '/' . $rel;
        return is_file($file) ? $file : '';
    }
    return '';
}

/**
 * True for an address on THIS site, in a folder it serves files from (the
 * uploads, a theme's folder, wp-content), whose file is not there: a picture
 * deleted with an old copy of the theme, say. Such a picture can only ever
 * show as a broken image — its name where the picture should be. An address
 * on another host is never judged (it may be a CDN copy).
 */
function fc_url_is_missing_file(string $url): bool {
    $p = wp_parse_url($url);
    if (!is_array($p) || empty($p['path'])) return false;
    if (!empty($p['host'])) {
        $ours = [strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST)), strtolower((string) wp_parse_url(site_url('/'), PHP_URL_HOST))];
        if (!in_array(strtolower($p['host']), $ours, true)) return false;
    }
    $file = fc_local_file_for_url($url, $under);
    return $under && $file === '';
}

/** A saved setting, any shape: every link in it that fc_own_theme_url() would move, moved. */
function fc_own_theme_urls($value) {
    if (is_array($value)) {
        foreach ($value as $k => $v) $value[$k] = fc_own_theme_urls($v);
        return $value;
    }
    if (!is_string($value) || strpos($value, '/themes/') === false) return $value;
    return (string) preg_replace_callback('~(?:https?:)?(?://[^/\s"\'<>()]+)?/[^\s"\'<>()]*/themes/[^\s"\'<>()]+~i',
        function ($m) { return fc_own_theme_url($m[0]); }, $value);
}

/* Every fc_ setting, as it is first asked for: no list to keep up to date, and no
   query of its own. (The 'pre_option' hook, WordPress 6.1 and later, runs before
   each read; it only adds the reading filter here and changes nothing.) */
add_filter('pre_option', 'fc_own_theme_urls_watch', 10, 2);
function fc_own_theme_urls_watch($pre, $option) {
    static $seen = ['fc_alpha_profiles' => true];               // numbers only, never links
    if (is_string($option) && strncmp($option, 'fc_', 3) === 0 && !isset($seen[$option])) {
        $seen[$option] = true;
        add_filter('option_' . $option, 'fc_own_theme_urls');
    }
    return $pre;
}
