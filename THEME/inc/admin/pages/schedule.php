<?php
/**
 * FOSSCOMM → Schedule.
 *
 * One form, four tabs, one Save:
 *   PROGRAMME the sessions (fc_sessions), drawn exactly as the site draws them
 *             — the site's own schedule stylesheet, day by day, rooms down and
 *             time across — to edit in place: click one to edit it, select many
 *             (Ctrl/⌘-click, or drag a box) to change their colour, language,
 *             day, room or time together. assets/schedule-admin.js; the whole
 *             list is posted as one JSON field and cleaned here with the same
 *             field schema as before.
 *   DAYS      the conference days (fc_schedule_days) — as many as you like.
 *   ROOMS     the rows of the schedule (fc_schedule_rooms), top to bottom in
 *             this order. A session stores its room's hidden key, so renaming a
 *             room renames it everywhere.
 *   LOOK      how strong every session card's colour is, and the scrollbar's
 *             colour (fc_schedule_style). Each session's colour is its own —
 *             the Colour field on the session.
 *
 * Tracks are no longer shown: sessions carry no tags on the site. The old
 * `fc_tracks` option is left untouched in the database.
 */
if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'fc_admin_register_schedule', 20);
function fc_admin_register_schedule() {
    add_submenu_page(FC_ADMIN_SLUG, 'Schedule', '— Schedule', FC_ADMIN_CAP, 'fc_section_schedule', 'fc_admin_page_schedule');
}

add_action('admin_enqueue_scripts', 'fc_admin_schedule_assets');
function fc_admin_schedule_assets($hook) {
    if (strpos((string) $hook, 'fc_section_schedule') === false) return;
    // The site's faces, so the programme reads here as it does on the site.
    wp_enqueue_style('fc-schedule-admin-fonts', 'https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;700&family=Inter:wght@400;500;700&family=JetBrains+Mono:wght@400;500;700&display=swap', [], null);
    wp_enqueue_style('fc-schedule-admin', FC_THEME_URI . '/assets/schedule-admin.css', ['fc-schedule-admin-fonts'], FC_THEME_VERSION);
    wp_enqueue_script('fc-schedule-admin', FC_THEME_URI . '/assets/schedule-admin.js', ['jquery'], FC_THEME_VERSION, true);
}

/** The colours offered first in the editor, before the ones already in use. */
const FC_SCHEDULE_PALETTE = [FC_OUTLINE_HOVER, '#0033FF', '#00A36C', '#E5484D', '#7C3AED', '#0EA5A4', '#F5B400', '#6B6B66'];

function fc_admin_page_schedule() {
    $days = get_option('fc_schedule_days', []);
    if (!is_array($days)) $days = [];
    $rooms = function_exists('fc_schedule_rooms') ? fc_schedule_rooms() : [];
    $style = function_exists('fc_schedule_style') ? fc_schedule_style() : ['tint' => 30, 'scrollbar' => '#0033FF'];

    $day_fields = [
        'name' => ['type' => 'bilingual', 'label' => 'Day name', 'help' => 'e.g. Saturday / Σάββατο'],
        'date' => ['type' => 'date',      'label' => 'Date'],
        'key'  => ['type' => 'hidden'],
    ];
    $room_fields = [
        'name' => ['type' => 'bilingual', 'label' => 'Room name', 'help' => 'e.g. Room 1 / Αίθουσα 1'],
        'key'  => ['type' => 'hidden'],
    ];

    // A session's fields, as saved: what fc_sanitize_repeater() cleans the
    // editor's JSON with. The editor itself is drawn by assets/schedule-admin.js.
    $fields = [
        'title'   => ['type' => 'bilingual'],
        'speaker' => ['type' => 'text'],
        'day'     => ['type' => 'select'],
        'room'    => ['type' => 'select'],
        'time'    => ['type' => 'time'],
        'end'     => ['type' => 'time'],     // optional: left empty, the session runs until the next one in its room
        'colour'  => ['type' => 'colour'],   // optional: left empty, the house orange
        'lang'    => ['type' => 'select'],
        'about'   => ['type' => 'bilingual_textarea'],
        'prereq'  => ['type' => 'bilingual_textarea'],
        // The talk's pretalx code, for a session loaded from pretalx — what ties
        // it to the same talk on the next load (FOSSCOMM → Load from pretalx).
        'pretalx' => ['type' => 'hidden'],
    ];

    fc_render_collection_admin_page([
        'slug'       => 'fc_section_schedule',
        'title'      => 'Schedule',
        'option_key' => 'fc_sessions',
        'intro'      => 'The programme as the site shows it. <strong>Click</strong> a session to edit it; <strong>Ctrl/⌘-click</strong> or <strong>drag a box</strong> round several to change them all at once. '
                      . 'Days and rooms have their own tabs. Everything is saved with the button at the bottom. '
                      . 'Or let pretalx fill it in: <a href="' . esc_url(admin_url('admin.php?page=fc_pretalx')) . '"><strong>Load from pretalx</strong></a>.',
        'fields'     => $fields,
        'render_rows' => function ($rows) use ($days, $day_fields, $rooms, $room_fields, $style) {
            // What the editor needs, as one JSON block: the sessions as saved,
            // the days and rooms by name, and the look.
            $editor = [
                'sessions' => array_values(array_filter($rows, 'is_array')),
                'days'     => array_values(array_map(static function ($d) {
                    $date = (string) ($d['date'] ?? '');
                    $dated = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
                    return [
                        'key'  => (string) ($d['key'] ?? ''),
                        'name' => trim((string) ($d['name_en'] ?? '')) ?: trim((string) ($d['name_el'] ?? '')) ?: (string) ($d['key'] ?? ''),
                        'date' => $dated ? date('d M', strtotime($date)) : '',
                        'iso'  => $dated ? $date : '',
                    ];
                }, array_filter($days, static function ($d) { return is_array($d) && (string) ($d['key'] ?? '') !== ''; }))),
                'rooms'    => array_map(static function ($r) {
                    return ['key' => $r['key'], 'name' => $r['name_en'] !== '' ? $r['name_en'] : ($r['name_el'] !== '' ? $r['name_el'] : $r['key'])];
                }, $rooms),
                'tz'       => $style['tz'],
                'palette'  => FC_SCHEDULE_PALETTE,
                'fallback' => FC_OUTLINE_HOVER,
                'langs'    => ['' => '—', 'GR' => 'Greek', 'EN' => 'English', 'GR/EN' => 'Greek & English'],
            ];
            ?>
            <nav class="fc-page-tabs" aria-label="Schedule">
                <a href="#" class="active" data-panel="sessions">Programme<span class="fc-tab-count"><?php echo count($rows); ?></span></a>
                <a href="#" data-panel="days">Days<span class="fc-tab-count"><?php echo count($days); ?></span></a>
                <a href="#" data-panel="rooms">Rooms<span class="fc-tab-count"><?php echo count($rooms); ?></span></a>
                <a href="#" data-panel="look">Look</a>
            </nav>

            <div class="fc-page-panel active" data-panel="sessions">
                <?php if (!$days || !$rooms) : ?>
                    <div class="notice notice-warning inline"><p>Add at least one <strong>Day</strong> and one <strong>Room</strong> (tabs above) and save, so sessions have somewhere to go.</p></div>
                <?php endif; ?>
                <?php // The site's own schedule styles: the editor below is drawn with them.
                include FC_THEME_DIR . '/template-parts/partials/schedule-style.php'; ?>
                <div class="fcse" data-fcse>
                    <div class="fcse-tools">
                        <button type="button" class="button button-primary" data-fcse-add>+ Add session</button>
                        <button type="button" class="button" data-fcse-select-day>Select this day</button>
                        <input type="search" class="fcse-filter" data-fcse-filter placeholder="Find: name, speaker, room…" aria-label="Find sessions">
                        <button type="button" class="button" data-fcse-select-matching hidden></button>
                        <span class="fcse-zoom" role="group" aria-label="Zoom">
                            <button type="button" class="button" data-fcse-zoom="fit">Whole day</button>
                            <button type="button" class="button" data-fcse-zoom="normal">As on the site</button>
                            <button type="button" class="button" data-fcse-zoom="large">Larger</button>
                        </span>
                        <span class="fcse-count" data-fcse-count></span>
                    </div>
                    <section class="fc-sx fcse-sx" data-fcse-sx
                             style="--fc-sx-tint: <?php echo (int) $style['tint']; ?>%; --fc-sx-tint-hover: <?php echo (int) min(100, $style['tint'] + 10); ?>%; --fc-sx-scrollbar: <?php echo esc_attr($style['scrollbar']); ?>;"></section>
                    <p class="fcse-hint">Click a session to edit it · Ctrl/⌘- or Shift-click to add to the selection · drag across empty space to select a group · click a room's name for its whole row · double-click empty space to add a session there · Esc clears, Delete removes.</p>
                    <div class="fcse-loose" data-fcse-loose hidden></div>
                    <aside class="fcse-drawer" data-fcse-drawer hidden aria-label="Edit sessions"></aside>
                    <input type="hidden" name="fc_sessions_json" value="" data-fcse-json>
                    <script type="application/json" data-fcse-data><?php echo wp_json_encode($editor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
                </div>
            </div>

            <div class="fc-page-panel" data-panel="days">
                <p class="fc-panel-help">The days of the conference, in order — as many as you need. They appear as the day bar above the schedule. Removing a day leaves its sessions without one until you give them another.</p>
                <?php fc_repeater([
                    'name'      => 'fc_schedule_days',
                    'rows'      => $days,
                    'fields'    => $day_fields,
                    'add_label' => '+ Add day',
                    'summary'   => ['date', 'name'],
                    'item'      => 'day',
                ]); ?>
            </div>

            <div class="fc-page-panel" data-panel="rooms">
                <p class="fc-panel-help">The rows of the schedule, top to bottom in this order — drag ⋮⋮ to reorder. Rename a room here and every session in it follows. A room with no sessions still shows as an empty row. <strong>After adding a room, save once</strong> so it appears in the sessions' Room list.</p>
                <?php fc_repeater([
                    'name'      => 'fc_schedule_rooms',
                    'rows'      => $rooms,
                    'fields'    => $room_fields,
                    'add_label' => '+ Add room',
                    'summary'   => ['name'],
                    'item'      => 'room',
                ]); ?>
            </div>

            <div class="fc-page-panel" data-panel="look">
                <p class="fc-panel-help">Settings for the whole schedule. Each session's own colour is on the session itself (Sessions tab → open a session → Colour). Changes show on the site after you save.</p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="fc-sx-tint">Card strength</label></th>
                        <td>
                            <input type="range" id="fc-sx-tint" name="fc_schedule_style[tint]" min="0" max="100" step="1"
                                   value="<?php echo (int) $style['tint']; ?>"
                                   oninput="this.nextElementSibling.textContent = this.value + '%'"
                                   style="width:280px;vertical-align:middle;">
                            <output style="margin-left:10px;font-family:ui-monospace,Menlo,monospace;"><?php echo (int) $style['tint']; ?>%</output>
                            <p class="description">How much of each session's colour fills its card (and its details card) — 0% is plain paper, 100% the full colour. The card gets 10% more under the pointer. Default: 30%.</p>
                        </td>
                    </tr>
                    <?php fc_admin_colour_field('fc_schedule_style[scrollbar]', (string) $style['scrollbar'], 'Scrollbar colour', 'The bar under the hours that shows where you are in the day. Default: the accent blue #0033FF.'); ?>
                    <?php fc_admin_colour_field('fc_schedule_style[now]', (string) $style['now'], 'Current-time line', 'On a day of the conference, a line down the schedule at the current minute — as thin as the hour lines — so the session it runs through is the one on now. Default: red ' . FC_SCHEDULE_NOW_COLOUR . '.'); ?>
                    <tr>
                        <th scope="row"><label for="fc-sx-fade">Fade before now</label></th>
                        <td>
                            <input type="range" id="fc-sx-fade" name="fc_schedule_style[fade]" min="0" max="90" step="1"
                                   value="<?php echo (int) $style['fade']; ?>"
                                   oninput="this.nextElementSibling.textContent = this.value + '%'"
                                   style="width:280px;vertical-align:middle;">
                            <output style="margin-left:10px;font-family:ui-monospace,Menlo,monospace;"><?php echo (int) $style['fade']; ?>%</output>
                            <p class="description">How much everything to the left of the current-time line fades — what has finished, and the part of what is running that has passed. A day that is over fades whole. 0% is no fade. Default: 55%.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fc-sx-tz">Time zone</label></th>
                        <td>
                            <select id="fc-sx-tz" name="fc_schedule_style[tz]">
                                <option value="">— each visitor's own clock —</option>
                                <?php foreach (timezone_identifiers_list() as $zone) : ?>
                                    <option value="<?php echo esc_attr($zone); ?>"<?php selected($style['tz'], $zone); ?>><?php echo esc_html(str_replace('_', ' ', $zone)); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The time zone the programme's times are in. On a day of the conference that day opens by itself, and the line at the current minute and the live session follow this clock — for every visitor, wherever they are. A load from pretalx sets it from the event when it is empty.</p>
                        </td>
                    </tr>
                </table>
                <?php fc_admin_colour_sync_script(); ?>
            </div>
            <?php
        },
        'post_process' => function ($clean, $raw) use ($fields, $day_fields, $room_fields) {
            // The programme editor posts every session as one JSON list. Without
            // it — the script never ran, or the field came back broken — the
            // sessions are left exactly as they were rather than emptied.
            $json = isset($raw['fc_sessions_json']) ? json_decode((string) $raw['fc_sessions_json'], true) : null;
            $clean = is_array($json)
                ? fc_sanitize_repeater($json, $fields)
                : array_values(array_filter((array) get_option('fc_sessions', []), 'is_array'));

            // Days. The key is kept from the hidden field so sessions stay
            // attached; a new day gets one from its English (or Greek) name.
            $days_dirty = fc_sanitize_repeater(is_array($raw['fc_schedule_days'] ?? null) ? $raw['fc_schedule_days'] : [], $day_fields);
            $days_clean = [];
            $used = [];
            foreach ($days_dirty as $i => $row) {
                $name_en = (string) ($row['name_en'] ?? '');
                $name_el = (string) ($row['name_el'] ?? '');
                if ($name_en === '' && $name_el === '') continue;
                $key = sanitize_title((string) ($row['key'] ?? '')) ?: sanitize_title($name_en !== '' ? $name_en : $name_el) ?: 'day-' . ($i + 1);
                $base = $key; $n = 2;
                while (isset($used[$key])) { $key = $base . '-' . $n; $n++; }
                $used[$key] = true;
                $days_clean[] = ['key' => $key, 'name_el' => $name_el, 'name_en' => $name_en, 'date' => (string) ($row['date'] ?? '')];
            }
            update_option('fc_schedule_days', $days_clean, false);

            // Rooms, the same way.
            $rooms_dirty = fc_sanitize_repeater(is_array($raw['fc_schedule_rooms'] ?? null) ? $raw['fc_schedule_rooms'] : [], $room_fields);
            $rooms_clean = [];
            $used = [];
            foreach ($rooms_dirty as $i => $row) {
                $name_en = (string) ($row['name_en'] ?? '');
                $name_el = (string) ($row['name_el'] ?? '');
                if ($name_en === '' && $name_el === '') continue;
                $key = sanitize_title((string) ($row['key'] ?? '')) ?: sanitize_title($name_en !== '' ? $name_en : $name_el) ?: 'room-' . ($i + 1);
                $base = $key; $n = 2;
                while (isset($used[$key])) { $key = $base . '-' . $n; $n++; }
                $used[$key] = true;
                $rooms_clean[] = ['key' => $key, 'name_el' => $name_el, 'name_en' => $name_en];
            }
            update_option('fc_schedule_rooms', $rooms_clean, false);

            // The look: card strength (0–100), the scrollbar's colour, the time
            // zone the programme's times are in, and the current-time line's
            // colour and how far what lies before it fades.
            $tint_raw  = $raw['fc_schedule_style']['tint'] ?? '';
            $scrollbar = sanitize_hex_color(trim((string) ($raw['fc_schedule_style']['scrollbar'] ?? '')));
            $now_colour = sanitize_hex_color(trim((string) ($raw['fc_schedule_style']['now'] ?? '')));
            $fade_raw   = $raw['fc_schedule_style']['fade'] ?? '';
            update_option('fc_schedule_style', [
                'tint'      => is_numeric($tint_raw) ? max(0, min(100, (int) $tint_raw)) : 30,
                'scrollbar' => $scrollbar ? $scrollbar : '',
                'tz'        => fc_schedule_tz_valid(trim((string) ($raw['fc_schedule_style']['tz'] ?? ''))),
                'now'       => $now_colour ? $now_colour : '',
                'fade'      => is_numeric($fade_raw) ? max(0, min(100, (int) $fade_raw)) : 55,
            ], false);

            // Sessions with neither a name nor a time are empty forms, not sessions.
            return array_values(array_filter($clean, static function ($s) {
                return trim((string) ($s['title_en'] ?? '')) !== '' || trim((string) ($s['title_el'] ?? '')) !== '' || trim((string) ($s['time'] ?? '')) !== '';
            }));
        },
    ]);
}
