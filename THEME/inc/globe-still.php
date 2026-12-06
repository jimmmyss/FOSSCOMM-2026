<?php
/**
 * The venue globe's STILL — a picture of the globe at rest that stands in for
 * the live map until a visitor nears the venue (assets/venue-map.js, THE
 * STILL), so the loading screen no longer sits through MapLibre starting up.
 *
 * The picture belongs to the map's settings (the pins, the venue, the
 * sprites); the page names them with a key, and venue-map.js shows the
 * picture only when its key is the page's. The theme ships one
 * (assets/venue/globe-still.webp, its key in globe-still.json). When an admin
 * changes the settings, the page has no picture of them: the live map is made
 * at once, as before, and the admin's own visit takes a new picture off it and
 * sends it here (fc_globe_still), to be kept in the uploads folder.
 */

if (!defined('ABSPATH')) exit;

/** The picture to show, and the key of the settings it shows: ['url' => …, 'key' => …], or null. */
function fc_globe_still() {
    $saved = get_option('fc_globe_still');
    if (is_array($saved) && !empty($saved['file']) && !empty($saved['key'])) {
        $up = wp_upload_dir(null, false);
        if (empty($up['error']) && is_file(trailingslashit($up['basedir']) . $saved['file'])) {
            return [
                'url' => trailingslashit($up['baseurl']) . $saved['file'] . '?v=' . (int) ($saved['v'] ?? 0),
                'key' => (string) $saved['key'],
            ];
        }
    }
    $file = FC_THEME_DIR . '/assets/venue/globe-still.webp';
    $meta = FC_THEME_DIR . '/assets/venue/globe-still.json';
    if (is_file($file) && is_file($meta)) {
        $m = json_decode((string) file_get_contents($meta), true);
        if (is_array($m) && !empty($m['key'])) {
            return [
                'url' => FC_THEME_URI . '/assets/venue/globe-still.webp?v=' . filemtime($file),
                'key' => (string) $m['key'],
            ];
        }
    }
    return null;
}

/** The venue map's attributes for it: the picture and its key, and — for an admin — where to send a new one. */
function fc_globe_still_attrs() {
    $out = '';
    $still = fc_globe_still();
    if ($still) {
        $out .= ' data-fc-still="' . esc_url($still['url']) . '" data-fc-still-key="' . esc_attr($still['key']) . '"';
    }
    if (is_user_logged_in() && current_user_can('edit_theme_options')) {
        $out .= ' data-fc-still-save="' . esc_url(admin_url('admin-ajax.php')) . '"'
              . ' data-fc-still-nonce="' . esc_attr(wp_create_nonce('fc_globe_still')) . '"';
    }
    return $out;
}

/* A new picture from an admin's visit: a WebP (or PNG) data URL and its key —
   checked to be a picture of a sane size, then kept as uploads/fosscomm/globe-still.* */
add_action('wp_ajax_fc_globe_still', function () {
    if (!current_user_can('edit_theme_options')) wp_send_json_error('forbidden', 403);
    check_ajax_referer('fc_globe_still', 'nonce');
    $key = isset($_POST['key']) ? sanitize_text_field(wp_unslash($_POST['key'])) : '';
    $img = isset($_POST['image']) ? (string) wp_unslash($_POST['image']) : '';
    if (!preg_match('/^g[0-9a-f]{1,16}$/', $key)) wp_send_json_error('key', 400);
    if (!preg_match('#^data:image/(webp|png);base64,([A-Za-z0-9+/=]+)$#', $img, $m)) wp_send_json_error('image', 400);
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) > 4 * 1024 * 1024) wp_send_json_error('size', 400);
    $info = @getimagesizefromstring($bin);
    if (!$info || !in_array($info['mime'], ['image/webp', 'image/png'], true) || $info[0] < 16 || $info[1] < 16 || $info[0] > 6000 || $info[1] > 6000) {
        wp_send_json_error('picture', 400);
    }
    $up = wp_upload_dir();
    if (!empty($up['error'])) wp_send_json_error('uploads', 500);
    $dir = trailingslashit($up['basedir']) . 'fosscomm';
    if (!wp_mkdir_p($dir)) wp_send_json_error('folder', 500);
    $ext = $info['mime'] === 'image/png' ? 'png' : 'webp';
    // the other kind, if an earlier picture was one
    foreach (['webp', 'png'] as $e) if ($e !== $ext && is_file($dir . '/globe-still.' . $e)) @unlink($dir . '/globe-still.' . $e);
    if (file_put_contents($dir . '/globe-still.' . $ext, $bin) === false) wp_send_json_error('write', 500);
    update_option('fc_globe_still', ['key' => $key, 'file' => 'fosscomm/globe-still.' . $ext, 'v' => time()], false);
    wp_send_json_success(['key' => $key]);
});
