<?php
/**
 * Admin page: FOSSCOMM → Export / Import.
 *
 * The whole site's FOSSCOMM content in one file, and back: every setting of
 * every FOSSCOMM page in the dashboard — the sections and their texts in both
 * languages, the hero and its team, speakers, communities, the schedule,
 * news, sponsors, FAQ, venue, the footer, the mascot and every one of his
 * animations' timings, the loading screen, the cursors, the styles — and every
 * picture they show (photos, logos, sprite sheets, cursor files), in a zip:
 *
 *   fosscomm-export.json   the settings, as they are stored (`fc_*` options),
 *                          and the list of pictures with the addresses that
 *                          point to each
 *   media/…                the pictures themselves, as uploaded
 *
 * Import on any site with this theme: the pictures go into its Media Library
 * (a picture it already has, byte for byte, is used as it is, never added
 * twice), every address in the settings is pointed at this site — the
 * pictures', the theme's own files' (the theme's folder may be named
 * differently here), and links to the exporting site's own pages — and the
 * settings replace this site's. The settings this site had are kept, and one
 * press puts them back (Undo).
 *
 * Not carried over, on purpose: what a site makes again by itself (the alpha
 * profiles of the pictures, the globe's still, the cursor CSS) and a site's own
 * undo state (pretalx's backup and report, an import's backup).
 */
if (!defined('ABSPATH')) exit;

const FC_TRANSFER_FORMAT  = 'fosscomm-export';
const FC_TRANSFER_VERSION = 1;
const FC_TRANSFER_BACKUP  = 'fc_import_backup';
const FC_TRANSFER_SKIP    = ['fc_alpha_profiles', 'fc_globe_still', 'fc_pretalx_backup', 'fc_pretalx_last', FC_TRANSFER_BACKUP];
const FC_TRANSFER_EXT     = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'svgz', 'ico', 'cur', 'bmp'];
/* An address in a setting: absolute (with or without a scheme), or from the
   site's root. Anything else in a text is not an address. */
const FC_TRANSFER_URL_RE  = '~(?:https?:)?//[^\s"\'<>()\\\\]+|(?<![\w/.:])/(?:[^\s"\'<>()\\\\/]+/)+[^\s"\'<>()\\\\]+~i';

add_action('admin_menu', 'fc_admin_register_transfer', 90);
function fc_admin_register_transfer() {
    add_submenu_page(FC_ADMIN_SLUG, 'Export / Import', '— Export / Import', FC_ADMIN_CAP, 'fc_transfer', 'fc_admin_page_transfer');
}

/* ── What there is ──────────────────────────────────────────────────────── */

/** Every FOSSCOMM setting on this site, by name (what an export carries). */
function fc_transfer_option_names(): array {
    global $wpdb;
    $names = (array) $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name",
        $wpdb->esc_like('fc_') . '%'
    ));
    return array_values(array_filter(array_map('strval', $names), 'fc_transfer_carried'));
}

/** Is this a setting an export carries (and an import may write)? */
function fc_transfer_carried(string $name): bool {
    return (bool) preg_match('/^fc_[a-z0-9_]+$/i', $name)
        && !in_array($name, FC_TRANSFER_SKIP, true)
        && strpos($name, 'fc_import_') !== 0;
}

/** Every string inside a setting's value. */
function fc_transfer_each_string($value, callable $fn): void {
    if (is_array($value)) {
        foreach ($value as $v) fc_transfer_each_string($v, $fn);
    } elseif (is_string($value)) {
        $fn($value);
    }
}

/** The value with every string rewritten through the map (longest match first). */
function fc_transfer_map($value, array $map) {
    if (!$map) return $value;
    if (is_array($value)) {
        foreach ($value as $k => $v) $value[$k] = fc_transfer_map($v, $map);
        return $value;
    }
    return is_string($value) ? strtr($value, $map) : $value;
}

/** The addresses in a string, trailing punctuation off. */
function fc_transfer_urls(string $s): array {
    if (strpos($s, '/') === false || !preg_match_all(FC_TRANSFER_URL_RE, $s, $m)) return [];
    $out = [];
    foreach ($m[0] as $u) {
        $u = rtrim($u, '.,;:!?*');
        if ($u !== '' && $u !== '/' && $u !== '//') $out[$u] = true;
    }
    return array_keys($out);
}

/** This site's own host names (an address on another site is a link, not a file here). */
function fc_transfer_hosts(): array {
    $hosts = [];
    foreach ([home_url('/'), site_url('/')] as $u) {
        $h = strtolower((string) wp_parse_url($u, PHP_URL_HOST));
        if ($h !== '') $hosts[$h] = true;
    }
    return $hosts;
}

/** The uploads folder, as a real path with a trailing separator. */
function fc_transfer_uploads(): array {
    $up = wp_get_upload_dir();
    $dir = realpath((string) $up['basedir']);
    return [$dir ? rtrim($dir, '/\\') . DIRECTORY_SEPARATOR : '', rtrim((string) $up['baseurl'], '/')];
}

/**
 * What an export of this site holds: the settings, and every picture in the
 * uploads they point to (one entry per file, with every address that names it).
 */
function fc_transfer_plan(bool $full = true): array {
    $options = [];
    foreach (fc_transfer_option_names() as $name) $options[$name] = get_option($name);

    $hosts = fc_transfer_hosts();
    list($base) = fc_transfer_uploads();
    $media = [];
    $by_path = [];
    $missing = [];
    foreach ($options as $value) {
        fc_transfer_each_string($value, function ($s) use (&$media, &$by_path, &$missing, $hosts, $base, $full) {
            foreach (fc_transfer_urls($s) as $url) {
                $host = strtolower((string) wp_parse_url((strpos($url, '//') === 0 ? 'http:' : '') . $url, PHP_URL_HOST));
                if ($host !== '' && !isset($hosts[$host])) continue;          // another site's
                $under = false;
                $path = function_exists('fc_local_file_for_url') ? fc_local_file_for_url($url, $under) : '';
                if (!$under) continue;                                         // not a file address
                $real = $path !== '' ? realpath($path) : false;
                if (!$real) {
                    if (strpos((string) wp_parse_url($url, PHP_URL_PATH), '/uploads/') !== false) $missing[$url] = true;
                    continue;
                }
                if ($base === '' || strpos($real, $base) !== 0) continue;      // the theme's own files: re-pointed on import, not carried
                $ext = strtolower((string) pathinfo($real, PATHINFO_EXTENSION));
                if (!in_array($ext, FC_TRANSFER_EXT, true)) continue;
                if (!isset($by_path[$real])) {
                    $i = count($media);
                    $by_path[$real] = $i;
                    $id = $full && function_exists('fc_attachment_id_from_url') ? (int) fc_attachment_id_from_url($url) : 0;
                    $media[] = [
                        'path'  => $real,
                        'file'  => sprintf('media/%03d-%s', $i + 1, sanitize_file_name(basename($real))),
                        'name'  => basename($real),
                        'urls'  => [],
                        'size'  => (int) filesize($real),
                        'md5'   => $full ? (string) md5_file($real) : '',
                        'title' => $id ? (string) get_the_title($id) : '',
                        'alt'   => $id ? (string) get_post_meta($id, '_wp_attachment_image_alt', true) : '',
                    ];
                }
                $media[$by_path[$real]]['urls'][$url] = true;
            }
        });
    }
    foreach ($media as &$m) $m['urls'] = array_keys($m['urls']);
    unset($m);
    return ['options' => $options, 'media' => $media, 'missing' => array_keys($missing)];
}

/* ── Export ─────────────────────────────────────────────────────────────── */

add_action('admin_post_fc_export', 'fc_transfer_export');
function fc_transfer_export() {
    if (!current_user_can(FC_ADMIN_CAP)) wp_die(esc_html__('Insufficient permissions.', 'fosscomm'));
    check_admin_referer('fc_export');
    if (!class_exists('ZipArchive')) {
        wp_die('This server cannot make zip files (the PHP "zip" extension is not installed). Ask the host to enable it.');
    }
    @set_time_limit(0);
    wp_raise_memory_limit('admin');

    $plan = fc_transfer_plan();
    /* The pretalx API token is a password: out of the zip unless asked for.
       An import without it keeps the token the importing site has. */
    if (empty($_POST['fc_with_token']) && isset($plan['options']['fc_pretalx']) && is_array($plan['options']['fc_pretalx'])) {
        $plan['options']['fc_pretalx']['token'] = '';
    }
    $manifest = [
        'format'        => FC_TRANSFER_FORMAT,
        'version'       => FC_TRANSFER_VERSION,
        'theme_version' => defined('FC_THEME_VERSION') ? (string) FC_THEME_VERSION : '',
        'exported_at'   => gmdate('c'),
        'source'        => [
            'home'      => home_url('/'),
            'theme_uri' => FC_THEME_URI,
            'uploads'   => fc_transfer_uploads()[1],
        ],
        'options'       => $plan['options'],
        'media'         => array_map(function ($m) { unset($m['path']); return $m; }, $plan['media']),
        'missing'       => $plan['missing'],
    ];
    $json = wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) wp_die('The settings could not be written out.');

    $tmp = wp_tempnam('fosscomm-export.zip');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) wp_die('The zip could not be made.');
    $zip->addFromString('fosscomm-export.json', $json);
    foreach ($plan['media'] as $m) {
        $zip->addFile($m['path'], $m['file']);
        // pictures are compressed already: stored as they are, made fast
        if (method_exists($zip, 'setCompressionName')) $zip->setCompressionName($m['file'], ZipArchive::CM_STORE);
    }
    $zip->close();

    while (ob_get_level()) ob_end_clean();
    nocache_headers();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="fosscomm-export-' . gmdate('Y-m-d-Hi') . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/* ── Import ─────────────────────────────────────────────────────────────── */

/** A picture this site already has, byte for byte: its address here. */
function fc_transfer_existing(array $m, string $md5): string {
    list($base, $baseurl) = fc_transfer_uploads();
    foreach ((array) ($m['urls'] ?? []) as $old) {
        $under = false;
        $path = function_exists('fc_local_file_for_url') ? fc_local_file_for_url((string) $old, $under) : '';
        $real = $path !== '' ? realpath($path) : false;
        if ($real && $base !== '' && strpos($real, $base) === 0 && md5_file($real) === $md5) {
            // the same file at the same place here: its address on THIS site
            return $baseurl . '/' . str_replace('\\', '/', substr($real, strlen($base)));
        }
    }
    $ids = get_posts([
        'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids',
        'meta_key' => '_fc_import_md5', 'meta_value' => $md5, 'no_found_rows' => true,
    ]);
    if ($ids) {
        $u = wp_get_attachment_url((int) $ids[0]);
        if ($u) return $u;
    }
    return '';
}

/** A picture added to the Media Library: its address. */
function fc_transfer_add(array $m, string $bytes, string $md5): string {
    $name = sanitize_file_name((string) ($m['name'] ?? '')) ?: sanitize_file_name(preg_replace('~^\d+-~', '', basename((string) $m['file'])));
    $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    if ($name === '' || !in_array($ext, FC_TRANSFER_EXT, true)) return '';
    $tmp = wp_tempnam($name);
    if (!$tmp || file_put_contents($tmp, $bytes) === false) return '';
    $title = (string) ($m['title'] ?? '');
    $id = media_handle_sideload(['name' => $name, 'tmp_name' => $tmp], 0, $title !== '' ? $title : null);
    if (is_wp_error($id)) {
        @unlink($tmp);
        return '';
    }
    update_post_meta($id, '_fc_import_md5', $md5);
    if (!empty($m['alt'])) update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field((string) $m['alt']));
    return (string) wp_get_attachment_url($id);
}

/** The source site's addresses of the theme's own files, and of its pages: here. */
function fc_transfer_site_map(array $options, array $source): array {
    $map = [];
    $src_host = strtolower((string) wp_parse_url((string) ($source['home'] ?? ''), PHP_URL_HOST));
    $ours = fc_transfer_hosts();
    foreach ($options as $value) {
        fc_transfer_each_string($value, function ($s) use (&$map, $src_host, $ours) {
            foreach (fc_transfer_urls($s) as $url) {
                if (isset($map[$url]) || strpos($url, '/themes/') === false) continue;
                $p = wp_parse_url((strpos($url, '//') === 0 ? 'http:' : '') . $url);
                if (!is_array($p) || empty($p['path'])) continue;
                $host = strtolower((string) ($p['host'] ?? ''));
                if ($host !== '' && $host !== $src_host && !isset($ours[$host])) continue;
                // "/…/themes/<folder>/<file>": the same file in this site's copy of the theme
                if (!preg_match('~/themes/[^/]+/(.+)$~', $p['path'], $mm)) continue;
                $rel = rawurldecode($mm[1]);
                if (strpos($rel, '..') !== false || !is_file(FC_THEME_DIR . '/' . $rel)) continue;
                $map[$url] = FC_THEME_URI . '/' . $mm[1]
                    . (isset($p['query']) ? '?' . $p['query'] : '')
                    . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
            }
        });
    }
    // links to the exporting site's own pages: to this one's
    $home = untrailingslashit((string) ($source['home'] ?? ''));
    $here = untrailingslashit(home_url('/'));
    if ($home !== '' && $home !== $here) {
        $bare = preg_replace('~^https?:~', '', $home);
        foreach (['http:' . $bare, 'https:' . $bare] as $variant) {
            if (!isset($map[$variant])) $map[$variant] = $here;
        }
    }
    return $map;
}

add_action('admin_post_fc_import', 'fc_transfer_import');
function fc_transfer_import() {
    if (!current_user_can(FC_ADMIN_CAP)) wp_die(esc_html__('Insufficient permissions.', 'fosscomm'));
    check_admin_referer('fc_import');
    $report = ['ok' => false, 'error' => '', 'options' => 0, 'removed' => 0, 'added' => 0, 'reused' => 0, 'failed' => [], 'missing' => 0];
    $done = function () use (&$report) {
        set_transient('fc_transfer_report_' . get_current_user_id(), $report, 10 * MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=fc_transfer&fc_done=import'));
        exit;
    };

    $f = $_FILES['fc_import_file'] ?? null;
    if (!$f || !empty($f['error']) || empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
        $code = is_array($f) ? (int) ($f['error'] ?? 0) : 0;
        $report['error'] = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The file is larger than this server accepts (' . size_format(wp_max_upload_size()) . '). Ask the host to raise "upload_max_filesize" and "post_max_size".'
            : 'No file arrived. Choose the export zip and try again.';
        $done();
    }
    if (!class_exists('ZipArchive')) { $report['error'] = 'This server cannot open zip files (the PHP "zip" extension is not installed).'; $done(); }
    $zip = new ZipArchive();
    if ($zip->open($f['tmp_name']) !== true) { $report['error'] = 'That file is not a zip.'; $done(); }
    $manifest = json_decode((string) $zip->getFromName('fosscomm-export.json'), true);
    if (!is_array($manifest) || ($manifest['format'] ?? '') !== FC_TRANSFER_FORMAT || !is_array($manifest['options'] ?? null)) {
        $zip->close();
        $report['error'] = 'That zip is not a FOSSCOMM export (it has no fosscomm-export.json).';
        $done();
    }
    if ((int) ($manifest['version'] ?? 0) > FC_TRANSFER_VERSION) {
        $zip->close();
        $report['error'] = 'That export was made by a newer version of the theme. Update the theme here first.';
        $done();
    }

    @set_time_limit(0);
    wp_raise_memory_limit('admin');
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $incoming = [];
    foreach ($manifest['options'] as $name => $value) {
        if (is_string($name) && fc_transfer_carried($name)) $incoming[$name] = $value;
    }

    // the pictures: into this site's Media Library, or found already here
    $map = [];
    foreach ((array) ($manifest['media'] ?? []) as $m) {
        if (!is_array($m)) continue;
        $file = (string) ($m['file'] ?? '');
        if (strpos($file, 'media/') !== 0 || strpos($file, '..') !== false) continue;
        $bytes = $zip->getFromName($file);
        if ($bytes === false) { $report['failed'][] = basename($file) . ' (not in the zip)'; continue; }
        $md5 = md5($bytes);
        $url = fc_transfer_existing($m, $md5);
        if ($url !== '') $report['reused']++;
        else {
            $url = fc_transfer_add($m, $bytes, $md5);
            if ($url !== '') $report['added']++;
            else { $report['failed'][] = (string) ($m['name'] ?? basename($file)); continue; }
        }
        foreach ((array) ($m['urls'] ?? []) as $old) {
            if (is_string($old) && $old !== '' && $old !== $url) $map[$old] = $url;
        }
    }
    $zip->close();
    $map += fc_transfer_site_map($incoming, (array) ($manifest['source'] ?? []));
    $report['missing'] = count((array) ($manifest['missing'] ?? []));

    // what this site had, kept for Undo
    $before = [];
    foreach (fc_transfer_option_names() as $name) $before[$name] = get_option($name);
    $new = array_values(array_diff(array_keys($incoming), array_keys($before)));
    update_option(FC_TRANSFER_BACKUP, ['at' => time(), 'options' => $before, 'new' => $new], false);

    // an export without the pretalx token keeps this site's
    if (isset($incoming['fc_pretalx']) && is_array($incoming['fc_pretalx']) && empty($incoming['fc_pretalx']['token'])
        && is_array($before['fc_pretalx'] ?? null) && !empty($before['fc_pretalx']['token'])) {
        $incoming['fc_pretalx']['token'] = $before['fc_pretalx']['token'];
    }

    // the settings: written, and this site's own ones the export does not have, gone
    foreach ($incoming as $name => $value) {
        update_option($name, fc_transfer_map($value, $map));
        $report['options']++;
    }
    foreach (array_keys($before) as $name) {
        if (!array_key_exists($name, $incoming)) { delete_option($name); $report['removed']++; }
    }
    fc_transfer_clear_made();
    $report['ok'] = true;
    $done();
}

/** What the site makes again by itself, from the settings now in place. */
function fc_transfer_clear_made(): void {
    delete_option('fc_alpha_profiles');
    delete_option('fc_globe_still');
    delete_transient('fc_cursor_css_v6');
}

add_action('admin_post_fc_import_undo', 'fc_transfer_undo');
function fc_transfer_undo() {
    if (!current_user_can(FC_ADMIN_CAP)) wp_die(esc_html__('Insufficient permissions.', 'fosscomm'));
    check_admin_referer('fc_import_undo');
    $backup = get_option(FC_TRANSFER_BACKUP);
    $report = ['ok' => false, 'error' => 'There is no import to undo.', 'undone' => true];
    if (is_array($backup) && is_array($backup['options'] ?? null)) {
        foreach ($backup['options'] as $name => $value) {
            if (is_string($name) && fc_transfer_carried($name)) update_option($name, $value);
        }
        foreach ((array) ($backup['new'] ?? []) as $name) {
            if (is_string($name) && fc_transfer_carried($name)) delete_option($name);
        }
        delete_option(FC_TRANSFER_BACKUP);
        fc_transfer_clear_made();
        $report = ['ok' => true, 'error' => '', 'undone' => true];
    }
    set_transient('fc_transfer_report_' . get_current_user_id(), $report, 10 * MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('admin.php?page=fc_transfer&fc_done=undo'));
    exit;
}

/* ── The page ───────────────────────────────────────────────────────────── */

function fc_admin_page_transfer() {
    if (!current_user_can(FC_ADMIN_CAP)) wp_die(esc_html__('Insufficient permissions.', 'fosscomm'));

    $report = null;
    if (!empty($_GET['fc_done'])) {
        $key = 'fc_transfer_report_' . get_current_user_id();
        $report = get_transient($key);
        delete_transient($key);
    }
    $plan = fc_transfer_plan(false);
    $bytes = array_sum(array_column($plan['media'], 'size'));
    $backup = get_option(FC_TRANSFER_BACKUP);
    $zip_ok = class_exists('ZipArchive');
    ?>
    <div class="wrap fc-wrap">
        <h1>FOSSCOMM — Export / Import</h1>
        <div class="fc-callout">
            Everything set on the FOSSCOMM pages — every section and its texts in both languages, the hero and the team, speakers, communities, schedule, news, sponsors, FAQ, venue, footer, the mascot and all his animations' timings, the loading screen, the cursors, the styles — and every picture they show, in one zip. Import it on any site with this theme and that site becomes this one: no settings to copy by hand.
        </div>

        <?php if (is_array($report)) : ?>
            <?php if (!empty($report['ok']) && !empty($report['undone'])) : ?>
                <div class="notice notice-success is-dismissible"><p>The last import is undone: the settings this site had before it are back.</p></div>
            <?php elseif (!empty($report['ok'])) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    Imported: <?php echo (int) $report['options']; ?> settings<?php
                    if (!empty($report['removed'])) echo ' (and ' . (int) $report['removed'] . ' this site had that the export did not, removed)'; ?>.
                    Pictures: <?php echo (int) $report['added']; ?> added to the Media Library, <?php echo (int) $report['reused']; ?> already here and used as they are.
                    <?php if (!empty($report['failed'])) : ?><br><strong>Not imported:</strong> <?php echo esc_html(implode(', ', array_slice($report['failed'], 0, 20))); ?><?php endif; ?>
                    <?php if (!empty($report['missing'])) : ?><br><?php echo (int) $report['missing']; ?> picture address(es) pointed to files the exporting site no longer had, and are kept as they were.<?php endif; ?>
                </p></div>
            <?php else : ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html((string) ($report['error'] ?? 'Something went wrong.')); ?></p></div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!$zip_ok) : ?>
            <div class="notice notice-error"><p>This server has no zip support (the PHP "zip" extension). Export and import need it: ask the host to enable it.</p></div>
        <?php endif; ?>

        <h2 style="margin-top:2rem;">Export</h2>
        <p class="description">
            This site now: <strong><?php echo count($plan['options']); ?> settings</strong> and
            <strong><?php echo count($plan['media']); ?> pictures</strong> (<?php echo esc_html(size_format($bytes, 1)); ?>).
            <?php if ($plan['missing']) : ?><br><?php echo count($plan['missing']); ?> picture address(es) point to files that are not on this server any more; they go in the export as addresses only.<?php endif; ?>
        </p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="fc_export">
            <?php wp_nonce_field('fc_export'); ?>
            <?php $pt = get_option('fc_pretalx'); if (is_array($pt) && !empty($pt['token'])) : ?>
                <p><label><input type="checkbox" name="fc_with_token" value="1"> Include the pretalx API token (it is a password: leave it out of a file you pass around — a site that imports without it keeps its own)</label></p>
            <?php endif; ?>
            <p><button type="submit" class="button button-primary"<?php disabled(!$zip_ok); ?>>Download the export (.zip)</button></p>
        </form>

        <h2 style="margin-top:2rem;">Import</h2>
        <p class="description">
            Choose an export zip. Its pictures go into this site's Media Library (any it already has are used as they are), and its settings <strong>replace every FOSSCOMM setting on this site</strong> — what is here now is kept, and can be put back below.
            This server accepts files up to <strong><?php echo esc_html(size_format(wp_max_upload_size())); ?></strong>.
            Adding many pictures takes a while (WordPress makes every size of each): leave the page until it reports back.
        </p>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
              onsubmit="if (!confirm('Replace every FOSSCOMM setting on this site with the ones in this export? What is here now is kept, and Undo puts it back.')) return false; var b = this.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Importing — this can take a minute…'; return true;">
            <input type="hidden" name="action" value="fc_import">
            <?php wp_nonce_field('fc_import'); ?>
            <p><input type="file" name="fc_import_file" accept=".zip,application/zip" required></p>
            <p><button type="submit" class="button button-primary"<?php disabled(!$zip_ok); ?>>Import</button></p>
        </form>

        <?php if (is_array($backup) && !empty($backup['at'])) : ?>
            <h2 style="margin-top:2rem;">Undo</h2>
            <p class="description">The settings this site had before the import of <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $backup['at'])); ?>. Pictures that import added stay in the Media Library.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  onsubmit="return confirm('Put back the settings this site had before the last import?');">
                <input type="hidden" name="action" value="fc_import_undo">
                <?php wp_nonce_field('fc_import_undo'); ?>
                <p><button type="submit" class="button">Undo the last import</button></p>
            </form>
        <?php endif; ?>
    </div>
    <?php
}
