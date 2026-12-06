<?php
/**
 * pretalx → the programme, on demand.
 *
 * FOSSCOMM → Load from pretalx holds the event's address and one button. A click
 * downloads the schedule through pretalx's API — the RELEASED one, which needs
 * no token once it is public, or the WORK IN PROGRESS from the schedule editor,
 * which needs an API token pasted on the page — and rebuilds the theme's own
 * lists from it. (A pretalx too old for that API is read through its public
 * "frab" export of the released schedule instead; fc_pretalx_from_api() turns
 * the API's answer into that same shape, so everything after the download is
 * one code path.)
 *
 *   DAYS      one per date that has talks, in date order. A day already here
 *             with the same date keeps its key and names; a new one is named
 *             after its weekday, in both languages.
 *   ROOMS     the rooms that have talks, in pretalx's order. A room already
 *             here with the same name keeps its key and names.
 *   SESSIONS  one per talk, tied to the session it was loaded into before by
 *             the talk's pretalx code (the hidden `pretalx` field on a session).
 *             What pretalx knows it decides, on every load: the day, the times,
 *             the room, the name, the speakers' names, the language and the
 *             description — those are edited in pretalx. What only this site
 *             has stays as it is set here: the colour (a track's colour is used
 *             only for a session that has none), "Before the session", and the
 *             name and description in the OTHER language. A talk pretalx no
 *             longer lists is removed; sessions added here by hand are kept.
 *
 * Speakers are names on their sessions and nothing more: FOSSCOMM → Speakers is
 * never touched.
 *
 * Nothing runs by itself. Every load first sets aside a copy of each list it is
 * about to rewrite, so the page can put the programme back exactly as it was.
 *
 * Admin only: required from inc/bootstrap.php inside is_admin().
 */
if (!defined('ABSPATH')) {
    exit;
}

const FC_PRETALX_OPTION = 'fc_pretalx';           // the settings
const FC_PRETALX_BACKUP = 'fc_pretalx_backup';    // the lists as they were before the last load
const FC_PRETALX_REPORT = 'fc_pretalx_last';      // what the last load did

/** Every option a load may rewrite — and so the only ones Undo may write back. */
const FC_PRETALX_TOUCHES = ['fc_sessions', 'fc_schedule_days', 'fc_schedule_rooms'];

/** Which text a session's description is taken from: pretalx keeps two per talk. */
const FC_PRETALX_ABOUT_SOURCES = [
    'abstract'    => 'the abstract (short)',
    'description' => 'the description (long)',
    'both'        => 'both, abstract first',
    'none'        => 'nothing — no descriptions',
];

/** Which of pretalx's schedules a load reads, as the page words it. */
const FC_PRETALX_SCHEDULES = [
    'released' => 'Released — what pretalx shows the public',
    'wip'      => 'Work in progress — the schedule editor as it is now (needs an API token)',
];

/** The saved settings, cleaned, with every default filled in. */
function fc_pretalx_settings(): array {
    $saved = get_option(FC_PRETALX_OPTION, []);
    return fc_pretalx_clean_settings(is_array($saved) ? $saved : []);
}

/** Settings as posted or saved → settings that can be trusted. */
function fc_pretalx_clean_settings(array $raw): array {
    $pick = static function (string $key, array $allowed, string $default) use ($raw): string {
        $v = (string) ($raw[$key] ?? '');
        return in_array($v, $allowed, true) ? $v : $default;
    };
    $on = static function (string $key) use ($raw): bool {
        return array_key_exists($key, $raw) ? !empty($raw[$key]) : true;
    };
    $url = trim((string) ($raw['url'] ?? ''));
    if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    return [
        'url'          => esc_url_raw($url),
        // Kept to the characters a pretalx token is made of, so whatever else
        // got pasted round it (quotes, "Token ", a space) cannot end up in the
        // Authorization header.
        'token'        => (string) preg_replace('/[^A-Za-z0-9]/', '', (string) preg_replace('/^\s*Token\s+/i', '', (string) ($raw['token'] ?? ''))),
        'schedule'     => $pick('schedule', array_keys(FC_PRETALX_SCHEDULES), 'released'),
        'about_source' => $pick('about_source', array_keys(FC_PRETALX_ABOUT_SOURCES), 'abstract'),
        'breaks'       => $on('breaks'),
        'keep_manual'  => $on('keep_manual'),
    ];
}

/**
 * Set one field from pretalx: always ('replace'), or only while it is empty here
 * ('fill'). An empty value from pretalx never empties a field.
 */
function fc_pretalx_put(array &$row, string $field, string $value, string $mode = 'replace'): void {
    if ($value === '') return;
    if ($mode === 'fill' && trim((string) ($row[$field] ?? '')) !== '') return;
    $row[$field] = $value;
}

/**
 * pretalx's Markdown as the plain text the details card shows: links become
 * their words, images and emphasis marks go, paragraphs and lists stay.
 */
function fc_pretalx_plain(string $md): string {
    $s = str_replace(["\r\n", "\r"], "\n", $md);
    $s = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $s);              // images
    $s = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $s);            // [words](link) → words
    $s = (string) preg_replace('/^[ \t]{0,3}#{1,6}[ \t]*/m', '', $s);           // # headings
    $s = (string) preg_replace('/(\*\*|__)(.+?)\1/s', '$2', $s);                // **bold**
    $s = (string) preg_replace('/(?<![\w*])\*(?=\S)(.+?)(?<=\S)\*(?![\w*])/s', '$1', $s);   // *italic*
    $s = (string) preg_replace('/`([^`\n]*)`/', '$1', $s);                      // `code`
    $s = sanitize_textarea_field($s);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", $s));
}

/**
 * The event any pasted address belongs to — its public page, its schedule, a
 * talk, the organiser panel (/orga/event/{event}/…), the API, an export — as
 * ['base' => the pretalx install, 'slug' => the event]. Null when there is none.
 */
function fc_pretalx_event_of(string $url): ?array {
    $url = trim($url);
    if ($url === '') return null;
    if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    $p = wp_parse_url($url);
    if (!is_array($p) || empty($p['host'])) return null;
    $origin = strtolower((string) ($p['scheme'] ?? 'https')) . '://' . $p['host'] . (isset($p['port']) ? ':' . (int) $p['port'] : '');
    $path = rtrim((string) ($p['path'] ?? ''), '/');
    // The organiser panel and the API name the event after a fixed prefix…
    if (preg_match('#^(.*?)/(?:orga/event|api/events)/([^/]+)#', $path, $m)) {
        return ['base' => $origin . $m[1], 'slug' => $m[2]];
    }
    // …everything public lives under /{event}/.
    $path = (string) preg_replace('#/(schedule|talk|speaker|cfp|featured|sneak)(/.*)?$#i', '', $path);
    $cut  = strrpos($path, '/');
    if ($path === '' || $cut === false || $cut === strlen($path) - 1) return null;
    return ['base' => $origin . substr($path, 0, $cut), 'slug' => substr($path, $cut + 1)];
}

/** The public export of the released schedule. '' without an event. */
function fc_pretalx_export_url(string $url): string {
    $e = fc_pretalx_event_of($url);
    return $e ? $e['base'] . '/' . $e['slug'] . '/schedule/export/schedule.json' : '';
}

/** One of the event's API addresses. '' without an event. */
function fc_pretalx_api_url(string $url, string $path = ''): string {
    $e = fc_pretalx_event_of($url);
    return $e ? $e['base'] . '/api/events/' . rawurlencode($e['slug']) . '/' . $path : '';
}

/**
 * GET and decode one JSON address. The array, or a WP_Error whose data holds the
 * HTTP status, so the caller can say what it means for that request.
 */
function fc_pretalx_get(string $url, string $token = '') {
    $headers = ['Accept' => 'application/json', 'Pretalx-Version' => 'v1'];
    if ($token !== '') $headers['Authorization'] = 'Token ' . $token;
    $res = wp_safe_remote_get($url, [
        'timeout'             => 45,
        // Never follow a redirect with the token on: it would go wherever the
        // redirect points.
        'redirection'         => $token !== '' ? 0 : 3,
        'limit_response_size' => 20 * MB_IN_BYTES,
        'headers'             => $headers,
    ]);
    if (is_wp_error($res)) {
        return new WP_Error('fc_pretalx_http', sprintf('Could not reach pretalx (%s).', $res->get_error_message()), ['status' => 0]);
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    $data = json_decode((string) wp_remote_retrieve_body($res), true);
    if ($code !== 200) {
        $detail = is_array($data) ? (string) ($data['detail'] ?? '') : '';
        return new WP_Error('fc_pretalx_status', $detail, ['status' => $code]);
    }
    if (!is_array($data)) {
        return new WP_Error('fc_pretalx_shape', 'pretalx answered, but not with data this page can read.', ['status' => 200]);
    }
    return $data;
}

/**
 * Download the schedule the settings ask for, in the export's shape. The data,
 * or a WP_Error whose message is written to be shown on the page as it is.
 */
function fc_pretalx_download(array $settings) {
    $event = fc_pretalx_event_of($settings['url']);
    if (!$event) {
        return new WP_Error('fc_pretalx_url', 'Fill in the event\'s pretalx address first.');
    }
    $wip   = $settings['schedule'] === 'wip';
    $token = $settings['token'];
    if ($wip && $token === '') {
        return new WP_Error('fc_pretalx_token', 'The work in progress is not public: paste an API token from pretalx first (see "API token" below), or load the released schedule.');
    }
    $me = $event['base'] . '/orga/me';

    $sched = fc_pretalx_get(fc_pretalx_api_url($settings['url'], 'schedules/' . ($wip ? 'wip' : 'latest') . '/?expand=slots,slots.room,slots.submission,slots.submission.speakers,slots.submission.track'), $token);
    if (!is_wp_error($sched)) {
        $info = fc_pretalx_get(fc_pretalx_api_url($settings['url']), $token);
        return fc_pretalx_from_api($sched, is_wp_error($info) ? [] : $info, $event);
    }

    $status = (int) ($sched->get_error_data()['status'] ?? 0);
    // No released schedule through the API, and no token to ask with: the
    // public export is the other place a released schedule can be — it is the
    // only one on a pretalx older than its API.
    if (!$wip && $token === '' && in_array($status, [401, 404], true)) {
        $frab = fc_pretalx_get(fc_pretalx_export_url($settings['url']));
        if (!is_wp_error($frab) && is_array($frab['schedule']['conference']['days'] ?? null)) return $frab;
    }

    switch ($status) {
        case 0:
            return $sched;
        case 401:
            return new WP_Error('fc_pretalx_401', $token !== ''
                ? sprintf('pretalx did not accept the API token ("%s"). It may be mistyped, expired or disabled — create a new one at %s and paste it below.', $sched->get_error_message() ?: 'invalid token', $me)
                : 'pretalx has no public schedule for this event yet. Release one in pretalx — or paste an API token below and load the work in progress.');
        case 403:
            return new WP_Error('fc_pretalx_403', sprintf('The API token works, but may not read this event\'s schedule. At %s, give it read access to this event (schedules, submissions, speakers, rooms and tracks).', $me));
        case 404:
            return new WP_Error('fc_pretalx_404', $wip
                ? 'pretalx has no such event, or the token\'s account is not one of its organisers. Check the event address.'
                : 'pretalx has no released schedule for this event yet. Release one in pretalx, or load the work in progress (needs an API token).');
        case 301:
        case 302:
        case 307:
        case 308:
            return new WP_Error('fc_pretalx_moved', 'pretalx sent this address somewhere else. Open the event in a browser and paste the address it ends up at.');
        default:
            return new WP_Error('fc_pretalx_status', sprintf('pretalx answered with HTTP %d instead of the schedule.', $status));
    }
}

/**
 * The API's schedule (with slots, rooms, talks, speakers and tracks expanded) in
 * the shape of pretalx's public export, which is what fc_pretalx_talks() reads.
 * Breaks come along — the export leaves them out — marked 'break'.
 *
 * @param array $sched  /schedules/{latest|wip}/?expand=…
 * @param array $info   /api/events/{event}/ — its name and time zone
 * @param array $event  fc_pretalx_event_of()
 */
function fc_pretalx_from_api(array $sched, array $info, array $event): array {
    // A multilingual field ({"en": …, "el": …}) as one string: English, then
    // Greek, then whatever there is.
    $text = static function ($v): string {
        if (!is_array($v)) return trim((string) $v);
        foreach (['en', 'el'] as $lang) if (trim((string) ($v[$lang] ?? '')) !== '') return trim((string) $v[$lang]);
        foreach ($v as $s) if (is_scalar($s) && trim((string) $s) !== '') return trim((string) $s);
        return '';
    };
    try {
        $tz = new DateTimeZone((string) ($info['timezone'] ?? ''));
    } catch (Exception $e) {
        $tz = null;   // then each time stays in the offset pretalx wrote it with
    }

    $slots = array_values(array_filter((array) ($sched['slots'] ?? []), 'is_array'));
    usort($slots, static function ($a, $b) {
        return strcmp((string) ($a['start'] ?? ''), (string) ($b['start'] ?? ''));
    });

    $rooms  = [];   // [name, position, first seen]
    $tracks = [];
    $days   = [];   // date => room name => events
    $times  = [];   // a talk code => how many of its slots so far
    foreach ($slots as $slot) {
        $room = $slot['room'] ?? null;
        if (!is_array($room) || empty($slot['start'])) continue;   // not placed yet
        try {
            $start = new DateTimeImmutable((string) $slot['start']);
        } catch (Exception $e) {
            continue;
        }
        if ($tz) $start = $start->setTimezone($tz);
        $room_name = $text($room['name'] ?? '');
        if ($room_name === '') continue;
        if (!isset($rooms[$room_name])) $rooms[$room_name] = [$room_name, (int) ($room['position'] ?? 0), count($rooms)];

        $minutes = (int) ($slot['duration'] ?? 0);
        if ($minutes <= 0 && !empty($slot['end'])) {
            try {
                $minutes = (int) round(((new DateTimeImmutable((string) $slot['end']))->getTimestamp() - $start->getTimestamp()) / 60);
            } catch (Exception $e) {
                $minutes = 0;
            }
        }
        $row = [
            'start'       => $start->format('H:i'),
            'duration'    => $minutes > 0 ? sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60) : '',
            'room'        => $room_name,
            'track'       => '',
            'language'    => '',
            'abstract'    => '',
            'description' => '',
            'persons'     => [],
        ];

        $sub = $slot['submission'] ?? null;
        if (is_array($sub)) {
            if (in_array((string) ($sub['state'] ?? ''), ['rejected', 'canceled', 'withdrawn', 'deleted'], true)) continue;
            // A talk given more than once gets a code per showing, so each one
            // keeps its own session from load to load.
            $code = (string) ($sub['code'] ?? '');
            $times[$code] = ($times[$code] ?? 0) + 1;
            $track = is_array($sub['track'] ?? null) ? $sub['track'] : [];
            $track_name = $text($track['name'] ?? '');
            if ($track_name !== '' && !empty($track['color'])) $tracks[$track_name] = (string) $track['color'];
            foreach ((array) ($sub['speakers'] ?? []) as $sp) {
                if (is_array($sp)) $row['persons'][] = ['public_name' => (string) ($sp['name'] ?? '')];
            }
            $row = array_merge($row, [
                'code'        => $times[$code] > 1 ? $code . '#' . $times[$code] : $code,
                'title'       => $text($sub['title'] ?? ''),
                'track'       => $track_name,
                'language'    => (string) ($sub['content_locale'] ?? ''),
                'abstract'    => (string) ($sub['abstract'] ?? ''),
                'description' => (string) ($sub['description'] ?? ''),
            ]);
        } else {
            // A break. Its slot's id changes with every release, so it is known
            // by where it is instead: moved, it is a new break.
            $row['code']  = 'break:' . $start->format('Y-m-d\TH:i') . '@' . $room_name;
            $row['title'] = $text($slot['description'] ?? '');
            $row['break'] = true;
        }
        $days[$start->format('Y-m-d')][$room_name][] = $row;
    }

    usort($rooms, static function ($a, $b) {
        return [$a[1], $a[2]] <=> [$b[1], $b[2]];
    });
    // Each day room by room in pretalx's order, as the export lists it — which
    // is also the order new speakers are added in.
    ksort($days);
    $conf_days = [];
    foreach ($days as $date => $by_room) {
        $ordered = [];
        foreach ($rooms as $r) {
            foreach ($by_room as $name => $events) if ((string) $name === $r[0]) $ordered[$r[0]] = $events;
        }
        $conf_days[] = ['date' => (string) $date, 'rooms' => $ordered];
    }
    $conf_tracks = [];
    foreach ($tracks as $name => $color) $conf_tracks[] = ['name' => (string) $name, 'color' => $color];

    return ['schedule' => [
        'version'    => (string) ($sched['version'] ?? '') !== '' ? (string) $sched['version'] : 'work in progress',
        'base_url'   => $event['base'],
        'conference' => [
            'title'  => $text($info['name'] ?? ''),
            // The export's name for it; fc_pretalx_load() reads it from there.
            'time_zone_name' => (string) ($info['timezone'] ?? ''),
            'rooms'  => array_map(static function ($r) { return ['name' => $r[0]]; }, $rooms),
            'tracks' => $conf_tracks,
            'days'   => $conf_days,
        ],
    ]];
}

/** For matching names and titles: no *outline* marks, accents, case or extra spaces. */
function fc_pretalx_norm(string $s): string {
    $s = remove_accents(str_replace('*', '', $s));
    $s = trim((string) preg_replace('/\s+/u', ' ', $s));
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** $base, or $base-2, -3 … — whichever is not in $used yet, which it then joins. */
function fc_pretalx_unique_key(string $base, array &$used, string $fallback): string {
    $base = $base !== '' ? $base : $fallback;
    $key  = $base;
    $n    = 2;
    while (isset($used[$key])) {
        $key = $base . '-' . $n;
        $n++;
    }
    $used[$key] = true;
    return $key;
}

/** A date's weekday as [English, Greek] — a new day's two names. */
function fc_pretalx_weekday(string $date): array {
    $ts = strtotime($date . ' 12:00:00 UTC');
    $el = [1 => 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'];
    return [gmdate('l', $ts), $el[(int) gmdate('N', $ts)]];
}

/**
 * The talks in an export, flattened and cleaned: one row per talk in day → room
 * → time order, with only what the programme uses. Also returns pretalx's room
 * order and each track's colour.
 */
function fc_pretalx_talks(array $conf): array {
    $tracks = [];
    foreach ((array) ($conf['tracks'] ?? []) as $t) {
        if (!is_array($t)) continue;
        $name = trim((string) ($t['name'] ?? ''));
        $hex  = sanitize_hex_color(trim((string) ($t['color'] ?? '')));
        if ($name !== '' && $hex) $tracks[$name] = strtoupper($hex);
    }

    $rooms = [];
    foreach ((array) ($conf['rooms'] ?? []) as $r) {
        $name = is_array($r) ? sanitize_text_field((string) ($r['name'] ?? '')) : '';
        if ($name !== '') $rooms[] = $name;
    }

    $talks    = [];
    $warnings = [];
    foreach ((array) ($conf['days'] ?? []) as $day) {
        if (!is_array($day)) continue;
        $date = (string) ($day['date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
        // Keyed by room name. (string): PHP turns a key like "101" into an int.
        foreach ((array) ($day['rooms'] ?? []) as $room_name => $events) {
            foreach ((array) $events as $e) {
                if (!is_array($e)) continue;
                $start = fc_schedule_minutes((string) ($e['start'] ?? ''));
                $title = sanitize_text_field((string) ($e['title'] ?? ''));
                $break = !empty($e['break']);
                // A break nobody named: pretalx's editor calls a new one "New break".
                if ($break && strcasecmp($title, 'New break') === 0) $title = '';
                if ($start === null || ($title === '' && !$break)) continue;
                $length = fc_schedule_minutes((string) ($e['duration'] ?? ''));
                $end    = $length ? min($start + $length, 23 * 60 + 59) : null;

                $names = [];
                foreach ((array) ($e['persons'] ?? []) as $p) {
                    if (!is_array($p)) continue;
                    $name = sanitize_text_field((string) (($p['public_name'] ?? '') ?: ($p['name'] ?? '')));
                    if ($name === '') continue;
                    // Someone who never set a public name in pretalx can show up
                    // as their email address. That is not for publishing.
                    if (preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $name)) {
                        $warnings[$name] = sprintf('A speaker\'s name in pretalx is an email address (%s), so they were left out — set their public name in pretalx.', $name);
                        continue;
                    }
                    $names[] = $name;
                }

                $lang = strtolower(substr((string) ($e['language'] ?? ''), 0, 2));
                $talks[] = [
                    'code'    => sanitize_text_field((string) (($e['code'] ?? '') ?: ($e['guid'] ?? ''))),
                    'date'    => $date,
                    'room'    => sanitize_text_field((string) (($e['room'] ?? '') ?: $room_name)),
                    'time'    => fc_schedule_hhmm($start),
                    'end'     => $end !== null ? fc_schedule_hhmm($end) : '',
                    'title'   => $title,
                    'speaker' => implode(', ', $names),
                    'lang'    =>$lang === 'el' ? 'GR' : ($lang === 'en' ? 'EN' : ''),
                    'track'   => trim((string) ($e['track'] ?? '')),
                    'abstract'    => fc_pretalx_plain((string) ($e['abstract'] ?? '')),
                    'description' => fc_pretalx_plain((string) ($e['description'] ?? '')),
                    'break'       => $break,
                ];
            }
        }
    }

    return ['talks' => $talks, 'rooms' => $rooms, 'tracks' => $tracks, 'warnings' => array_values($warnings)];
}

/**
 * Whether a talk is written in Greek: more Greek letters than Latin ones across
 * its title and abstract. Both, because a Greek talk can carry an English title
 * ("Human In The Loop για τα glossAPI datasets" reads Latin) and an English one
 * can quote a Greek name.
 */
function fc_pretalx_is_greek(string $text): bool {
    $greek = preg_match_all('/\p{Greek}/u', $text);
    $latin = preg_match_all('/\p{Latin}/u', $text);
    return $greek > 0 && $greek > $latin;
}

/**
 * Work out the new programme without writing anything.
 *
 * @param array $data     the decoded export
 * @param array $current  the FC_PRETALX_TOUCHES options as they are now
 * @param array $settings fc_pretalx_settings()
 * @return array{options: array, report: array, talks: int}
 *         `options` holds the lists this load rewrites.
 */
function fc_pretalx_plan(array $data, array $current, array $settings): array {
    $conf   = (array) ($data['schedule']['conference'] ?? []);
    $parsed = fc_pretalx_talks($conf);
    $talks  = $parsed['talks'];
    if (!$settings['breaks']) {
        $talks = array_values(array_filter($talks, static function ($t) { return !$t['break']; }));
    }

    $rows = static function (string $opt) use ($current): array {
        return array_values(array_filter((array) ($current[$opt] ?? []), 'is_array'));
    };
    $old_sessions = $rows('fc_sessions');
    $old_days     = $rows('fc_schedule_days');
    $old_rooms    = $rows('fc_schedule_rooms');

    $report = [
        'event'    => sanitize_text_field((string) ($conf['title'] ?? '')),
        'version'  => sanitize_text_field((string) ($data['schedule']['version'] ?? '')),
        'added'    => 0,
        'updated'  => 0,
        'removed'  => 0,
        'breaks'   => count(array_filter($talks, static function ($t) { return $t['break']; })),
        'kept'     => 0,
        'dropped'  => 0,
        'warnings' => $parsed['warnings'],
    ];

    // pretalx records the language picked when a talk was submitted, and an
    // event that offers only English records every talk as English. So a talk
    // written mostly in Greek letters counts as Greek, whatever pretalx says.
    foreach ($talks as &$t) {
        if (!$t['break'] && $t['lang'] !== 'GR' && fc_pretalx_is_greek($t['title'] . ' ' . $t['abstract'])) $t['lang'] = 'GR';
    }
    unset($t);

    // ── Each talk's session from before: by pretalx code, or — the first time,
    //    when sessions typed in by hand have no code yet — by title.
    $by_code  = [];
    $by_title = [];
    foreach ($old_sessions as $i => $s) {
        $code = (string) ($s['pretalx'] ?? '');
        if ($code !== '') {
            $by_code[$code] = $i;
            continue;
        }
        foreach (['title_en', 'title_el'] as $f) {
            $t = fc_pretalx_norm((string) ($s[$f] ?? ''));
            if ($t !== '' && !isset($by_title[$t])) $by_title[$t] = $i;
        }
    }
    $match   = [];   // talk index => old session index
    $claimed = [];   // old session index => true
    foreach ($talks as $n => $t) {
        $i = $by_code[$t['code']] ?? null;
        if ($i === null || isset($claimed[$i])) $i = $by_title[fc_pretalx_norm($t['title'])] ?? null;
        if ($i === null || isset($claimed[$i])) continue;
        $match[$n]   = $i;
        $claimed[$i] = true;
    }

    // ── What stays besides: sessions added here by hand, if the setting says so.
    //    A session loaded from pretalx that pretalx no longer lists goes.
    $kept = [];
    foreach ($old_sessions as $i => $s) {
        if (isset($claimed[$i])) continue;
        if ((string) ($s['pretalx'] ?? '') !== '') {
            $report['removed']++;
        } elseif ($settings['keep_manual']) {
            $kept[] = $s;
            $report['kept']++;
        } else {
            $report['dropped']++;
        }
    }
    $kept_days  = [];
    $kept_rooms = [];
    foreach ($kept as $s) {
        $kept_days[(string) ($s['day'] ?? '')]   = true;
        $kept_rooms[(string) ($s['room'] ?? '')] = true;
    }

    // ── Days. Existing keys that survive are reserved before any new day is
    //    given one, so a new day can never take a key already in use.
    $dates = array_values(array_unique(array_column($talks, 'date')));
    sort($dates);
    $old_by_date = [];
    foreach ($old_days as $d) {
        $date = (string) ($d['date'] ?? '');
        if ((string) ($d['key'] ?? '') !== '' && $date !== '' && !isset($old_by_date[$date])) $old_by_date[$date] = $d;
    }
    $used = [];
    $carried = [];   // old days kept only because hand-typed sessions use them
    foreach ($dates as $date) {
        if (isset($old_by_date[$date])) $used[(string) $old_by_date[$date]['key']] = true;
    }
    foreach ($old_days as $d) {
        $key = (string) ($d['key'] ?? '');
        if ($key === '' || isset($used[$key]) || !isset($kept_days[$key])) continue;
        $used[$key] = true;
        $carried[]  = $d;
    }
    $days         = [];
    $day_for_date = [];
    foreach ($dates as $date) {
        if (isset($old_by_date[$date])) {
            $d = $old_by_date[$date];
        } else {
            [$en, $el] = fc_pretalx_weekday($date);
            $d = ['key' => fc_pretalx_unique_key(sanitize_title($en), $used, 'day'), 'name_el' => $el, 'name_en' => $en];
        }
        $days[] = ['key' => (string) $d['key'], 'name_el' => (string) ($d['name_el'] ?? ''), 'name_en' => (string) ($d['name_en'] ?? ''), 'date' => $date];
        $day_for_date[$date] = (string) $d['key'];
    }
    foreach ($carried as $d) {
        $days[] = ['key' => (string) $d['key'], 'name_el' => (string) ($d['name_el'] ?? ''), 'name_en' => (string) ($d['name_en'] ?? ''), 'date' => (string) ($d['date'] ?? '')];
    }
    // Date order, any day without a date last (usort is stable on PHP 8).
    usort($days, static function ($a, $b) {
        return [$a['date'] === '', $a['date']] <=> [$b['date'] === '', $b['date']];
    });

    // ── Rooms: pretalx's order, then any room a talk names that pretalx's room
    //    list left out. Only rooms with talks — an empty room would be an empty
    //    row across the whole schedule.
    $in_use = array_values(array_unique(array_column($talks, 'room')));
    $order  = array_values(array_merge(array_intersect($parsed['rooms'], $in_use), array_diff($in_use, $parsed['rooms'])));
    $old_by_name = [];
    foreach ($old_rooms as $i => $r) {
        if ((string) ($r['key'] ?? '') === '') continue;
        foreach (['name_en', 'name_el'] as $f) {
            $nm = fc_pretalx_norm((string) ($r[$f] ?? ''));
            if ($nm !== '' && !isset($old_by_name[$nm])) $old_by_name[$nm] = $i;
        }
    }
    $used       = [];
    $room_match = [];   // pretalx room name => old room index
    foreach ($order as $name) {
        $i = $old_by_name[fc_pretalx_norm($name)] ?? null;
        if ($i === null || isset($used[(string) $old_rooms[$i]['key']])) continue;
        $room_match[$name] = $i;
        $used[(string) $old_rooms[$i]['key']] = true;
    }
    $carried = [];
    foreach ($old_rooms as $r) {
        $key = (string) ($r['key'] ?? '');
        if ($key === '' || isset($used[$key]) || !isset($kept_rooms[$key])) continue;
        $used[$key] = true;
        $carried[]  = $r;
    }
    $rooms         = [];
    $room_for_name = [];
    foreach ($order as $name) {
        $r = isset($room_match[$name])
            ? $old_rooms[$room_match[$name]]
            : ['key' => fc_pretalx_unique_key(sanitize_title($name), $used, 'room'), 'name_el' => $name, 'name_en' => $name];
        $rooms[] = ['key' => (string) $r['key'], 'name_el' => (string) ($r['name_el'] ?? ''), 'name_en' => (string) ($r['name_en'] ?? '')];
        $room_for_name[$name] = (string) $r['key'];
    }
    foreach ($carried as $r) {
        $rooms[] = ['key' => (string) $r['key'], 'name_el' => (string) ($r['name_el'] ?? ''), 'name_en' => (string) ($r['name_en'] ?? '')];
    }

    // ── Sessions: what pretalx knows, over what the session held before. Field
    //    order is the Schedule page's, so a row looks the same whether it was
    //    saved there or loaded here.
    $sessions = [];
    foreach ($talks as $n => $t) {
        $old = isset($match[$n]) ? $old_sessions[$match[$n]] : [];
        $report[isset($match[$n]) ? 'updated' : 'added']++;

        $row = [];
        foreach (['title_el', 'title_en', 'speaker', 'day', 'room', 'time', 'end', 'colour', 'lang', 'about_el', 'about_en', 'prereq_el', 'prereq_en'] as $f) {
            $row[$f] = (string) ($old[$f] ?? '');
        }
        $row['day']     = $day_for_date[$t['date']];
        $row['room']    = $room_for_name[$t['room']] ?? '';
        $row['time']    = $t['time'];
        $row['pretalx'] = $t['code'];

        // Text goes in the box of the talk's language; the other box keeps any
        // translation typed in here (and shows this one while it is empty).
        $box = $t['lang'] === 'GR' ? '_el' : '_en';
        $about = [
            'abstract'    => $t['abstract'],
            'description' => $t['description'],
            'both'        => trim($t['abstract'] . "\n\n" . $t['description']),
            'none'        => '',
        ][$settings['about_source']];

        if ($t['title'] !== '') {
            fc_pretalx_put($row, 'title' . $box, $t['title']);
        } else {
            // A break pretalx has no name for.
            fc_pretalx_put($row, 'title_en', 'Break');
            fc_pretalx_put($row, 'title_el', 'Διάλειμμα');
        }
        fc_pretalx_put($row, 'end', $t['end']);
        fc_pretalx_put($row, 'speaker', $t['speaker']);
        // Greek & English set here stays: pretalx has one language per talk,
        // and both of those include it.
        if ($row['lang'] !== 'GR/EN') fc_pretalx_put($row, 'lang', $t['lang']);
        // The colour is the dashboard's: a track's colour only starts it off.
        fc_pretalx_put($row, 'colour', $parsed['tracks'][$t['track']] ?? '', 'fill');
        fc_pretalx_put($row, 'about' . $box, $about);
        $sessions[] = $row;
    }
    $day_pos  = array_flip(array_column($days, 'key'));
    $room_pos = array_flip(array_column($rooms, 'key'));
    $sessions = array_merge($sessions, $kept);
    usort($sessions, static function ($a, $b) use ($day_pos, $room_pos) {
        return [$day_pos[(string) ($a['day'] ?? '')] ?? PHP_INT_MAX, (string) ($a['time'] ?? ''), $room_pos[(string) ($a['room'] ?? '')] ?? PHP_INT_MAX]
           <=> [$day_pos[(string) ($b['day'] ?? '')] ?? PHP_INT_MAX, (string) ($b['time'] ?? ''), $room_pos[(string) ($b['room'] ?? '')] ?? PHP_INT_MAX];
    });

    return [
        'options' => [
            'fc_schedule_days'  => $days,
            'fc_schedule_rooms' => $rooms,
            'fc_sessions'       => $sessions,
        ],
        'report'  => $report,
        'talks'   => count($talks),
    ];
}

/**
 * The button: download, work out, set the old lists aside, write the new ones.
 * The report that was saved, or a WP_Error — in which case nothing changed.
 *
 * With $write false it is the "Check" button: the same download and the same
 * report, and nothing written.
 */
function fc_pretalx_load(bool $write = true) {
    $settings = fc_pretalx_settings();
    $data = fc_pretalx_download($settings);
    if (is_wp_error($data)) return $data;

    $current = [];
    foreach (FC_PRETALX_TOUCHES as $opt) {
        $v = get_option($opt, []);
        $current[$opt] = is_array($v) ? $v : [];
    }
    $plan = fc_pretalx_plan($data, $current, $settings);
    // An empty schedule would empty the programme. Far likelier to be a schedule
    // not filled in yet than a conference with no talks, so it changes nothing.
    if ($plan['talks'] === 0) {
        return new WP_Error('fc_pretalx_empty', 'pretalx answered, but the schedule has nothing in it yet, so nothing was changed.');
    }

    $summary = [
        'time'     => time(),
        'source'   => $settings['schedule'],
        'address'  => $settings['url'],
        'days'     => count($plan['options']['fc_schedule_days']),
        'rooms'    => count($plan['options']['fc_schedule_rooms']),
        'sessions' => count($plan['options']['fc_sessions']),
    ];
    $report = $summary + $plan['report'];
    if (!$write) return $report;

    // The way back, written before anything else is.
    $backup = [];
    foreach (array_keys($plan['options']) as $opt) $backup[$opt] = $current[$opt];
    update_option(FC_PRETALX_BACKUP, ['time' => time(), 'options' => $backup], false);

    foreach ($plan['options'] as $opt => $rows) update_option($opt, $rows, false);
    update_option(FC_PRETALX_REPORT, $report, false);

    // The programme's time zone (Schedule → Look), from the event, if nobody
    // has set one: it decides which day opens by itself and where "now" is.
    $style = get_option('fc_schedule_style', []);
    if (!is_array($style)) $style = [];
    $tz = fc_schedule_tz_valid((string) ($data['schedule']['conference']['time_zone_name'] ?? ''));
    if ($tz !== '' && fc_schedule_tz_valid((string) ($style['tz'] ?? '')) === '') {
        $style['tz'] = $tz;
        update_option('fc_schedule_style', $style, false);
    }
    return $report;
}

/** Put back the lists the last load replaced. False when there is nothing to undo. */
function fc_pretalx_undo(): bool {
    $backup = get_option(FC_PRETALX_BACKUP, null);
    if (!is_array($backup) || !is_array($backup['options'] ?? null)) return false;
    foreach ($backup['options'] as $opt => $rows) {
        if (in_array($opt, FC_PRETALX_TOUCHES, true)) update_option($opt, is_array($rows) ? $rows : [], false);
    }
    delete_option(FC_PRETALX_BACKUP);
    $report = get_option(FC_PRETALX_REPORT, []);
    if (is_array($report) && $report) {
        $report['undone'] = time();
        update_option(FC_PRETALX_REPORT, $report, false);
    }
    return true;
}
