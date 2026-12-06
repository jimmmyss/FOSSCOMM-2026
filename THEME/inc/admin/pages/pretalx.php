<?php
/**
 * FOSSCOMM → Load from pretalx.
 *
 * The event's pretalx address, which schedule, a token for the unreleased one,
 * two choices about what comes along — and the button. The work is done in
 * inc/pretalx.php; this page saves the settings, presses the button, and shows
 * what the last load did with a way to undo it.
 */
if (!defined('ABSPATH')) exit;

// After the pages registered at 20, so Schedule is already in the menu and this
// can sit directly under it.
add_action('admin_menu', 'fc_admin_register_pretalx', 21);
function fc_admin_register_pretalx() {
    $position = null;
    foreach (array_values($GLOBALS['submenu'][FC_ADMIN_SLUG] ?? []) as $i => $item) {
        if (($item[2] ?? '') === 'fc_section_schedule') $position = $i + 1;
    }
    add_submenu_page(FC_ADMIN_SLUG, 'Load from pretalx', '— Load from pretalx', FC_ADMIN_CAP, 'fc_pretalx', 'fc_admin_page_pretalx', $position);
}

/**
 * One ticked-or-not setting. The hidden 0 before the box is what makes unticking
 * stick: an unticked box is not posted at all, and a missing setting means its
 * default, which for these is "on".
 */
function fc_pretalx_checkbox(string $key, bool $on, string $label): void {
    ?>
    <label style="display:block;margin:0 0 0.4rem;">
        <input type="hidden" name="fc_pretalx[<?php echo esc_attr($key); ?>]" value="0">
        <input type="checkbox" name="fc_pretalx[<?php echo esc_attr($key); ?>]" value="1"<?php checked($on); ?>>
        <?php echo wp_kses_post($label); ?>
    </label>
    <?php
}

/** "3 sessions" / "1 session". */
function fc_pretalx_count(int $n, string $one, string $many): string {
    return $n . ' ' . ($n === 1 ? $one : $many);
}

/** What a load did — or, from Check, would do — in one line. */
function fc_pretalx_summary(array $r, bool $check): string {
    $changes = [sprintf('%d new', (int) $r['added']), sprintf('%d updated', (int) $r['updated'])];
    if (!empty($r['removed'])) $changes[] = sprintf('%d removed', (int) $r['removed']);
    $line = sprintf(
        '<strong>%s</strong> (%s)%s over %s in %s',
        fc_pretalx_count((int) $r['sessions'], 'session', 'sessions'),
        implode(', ', $changes),
        !empty($r['breaks']) ? ', ' . fc_pretalx_count((int) $r['breaks'], 'break', 'breaks') . ' among them' : '',
        fc_pretalx_count((int) $r['days'], 'day', 'days'),
        fc_pretalx_count((int) $r['rooms'], 'room', 'rooms')
    );
    $warn = !empty($r['warnings']) ? '<br>' . implode('<br>', array_map('esc_html', (array) $r['warnings'])) : '';
    return ($check
        ? 'pretalx answered. Loading now would give ' . $line . '. <strong>Nothing has been changed.</strong>'
        : 'Loaded from pretalx: ' . $line . '. <a href="' . esc_url(admin_url('admin.php?page=fc_section_schedule')) . '">Open the Schedule</a>.') . $warn;
}

function fc_admin_page_pretalx() {
    if (!current_user_can(FC_ADMIN_CAP)) {
        wp_die(__('Insufficient permissions.', 'fosscomm'));
    }

    $notice = null;   // [notice class, message HTML]
    if (isset($_POST['fc_pretalx_action']) && check_admin_referer('fc_pretalx', 'fc_pretalx_nonce')) {
        $post   = wp_unslash($_POST);
        $action = (string) $post['fc_pretalx_action'];
        if ($action === 'undo') {
            $notice = fc_pretalx_undo()
                ? ['success', 'Undone — the programme is back to how it was before the last load.']
                : ['warning', 'There was nothing to undo.'];
        } else {
            $raw = is_array($post['fc_pretalx'] ?? null) ? $post['fc_pretalx'] : [];
            // The token box is never filled in with the saved token, so an empty
            // box means "keep it" — unless "Remove" is ticked.
            if (trim((string) ($raw['token'] ?? '')) === '') {
                $raw['token'] = empty($raw['token_clear']) ? fc_pretalx_settings()['token'] : '';
            }
            update_option(FC_PRETALX_OPTION, fc_pretalx_clean_settings($raw), false);
            $notice = ['success', 'Settings saved.'];
            if ($action === 'load' || $action === 'check') {
                $result = fc_pretalx_load($action === 'load');
                $notice = is_wp_error($result)
                    ? ['error', esc_html($result->get_error_message())]
                    : [$action === 'load' ? 'success' : 'info', fc_pretalx_summary($result, $action === 'check')];
            }
        }
    }

    $s      = fc_pretalx_settings();
    $event  = fc_pretalx_event_of($s['url']);
    $me     = $event ? $event['base'] . '/orga/me' : '';
    $report = get_option(FC_PRETALX_REPORT, []);
    if (!is_array($report)) $report = [];
    $backup   = get_option(FC_PRETALX_BACKUP, null);
    $can_undo = is_array($backup) && is_array($backup['options'] ?? null);
    ?>
    <div class="wrap fc-wrap">
        <h1>FOSSCOMM — Load from pretalx</h1>
        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice[0]); ?> is-dismissible"><p><?php echo wp_kses_post($notice[1]); ?></p></div>
        <?php endif; ?>
        <div class="fc-callout">
            One click puts pretalx's schedule on the site: the days, the rooms and every session in its slot.
            Load again whenever it changes in pretalx — sessions already here are updated, not added twice.<br>
            <strong>pretalx decides</strong> each session's time, room, name, speakers, language and description —
            change those in pretalx. <strong>The site keeps</strong> what pretalx does not have: colours,
            "Before the session" notes and translations, set on the <a href="<?php echo esc_url(admin_url('admin.php?page=fc_section_schedule')); ?>">Schedule</a> page.
        </div>

        <form method="post" id="fc-pretalx-form">
            <?php wp_nonce_field('fc_pretalx', 'fc_pretalx_nonce'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="fc-pretalx-url">Event address</label></th>
                    <td>
                        <input type="url" id="fc-pretalx-url" name="fc_pretalx[url]" class="large-text"
                               value="<?php echo esc_attr($s['url']); ?>" placeholder="https://pretalx.fosscomm.gr/your-event/">
                        <p class="description">Any page of the event on pretalx — its public page, its schedule, or the organiser panel.
                            <?php if ($event) : ?>Event <code><?php echo esc_html($event['slug']); ?></code>.<?php endif; ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Schedule</th>
                    <td>
                        <fieldset>
                            <?php foreach (FC_PRETALX_SCHEDULES as $value => $label) : ?>
                                <label style="display:block;margin:0 0 0.3rem;">
                                    <input type="radio" name="fc_pretalx[schedule]" value="<?php echo esc_attr($value); ?>"<?php checked($s['schedule'], $value); ?>>
                                    <?php echo esc_html($label); ?>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="fc-pretalx-token">API token</label></th>
                    <td>
                        <input type="password" id="fc-pretalx-token" name="fc_pretalx[token]" class="regular-text" value="" autocomplete="off" spellcheck="false"
                               placeholder="<?php echo esc_attr($s['token'] !== '' ? 'Saved — paste a new one to replace it' : 'Only for the work in progress'); ?>">
                        <?php if ($s['token'] !== '') : ?>
                            <label style="margin-left:0.5rem;"><input type="checkbox" name="fc_pretalx[token_clear]" value="1"> Remove the saved token (…<?php echo esc_html(substr($s['token'], -4)); ?>)</label>
                        <?php endif; ?>
                        <p class="description">Create one in pretalx<?php if ($me !== '') : ?> at <a href="<?php echo esc_url($me); ?>" target="_blank" rel="noopener"><?php echo esc_html($me); ?></a><?php endif; ?> → API tokens, with "Read all endpoints".
                            pretalx shows it once, at the top of the page, right after you create it.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Bring in</th>
                    <td>
                        <label style="display:block;margin:0 0 0.6rem;">Descriptions from
                            <select name="fc_pretalx[about_source]">
                                <?php foreach (FC_PRETALX_ABOUT_SOURCES as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"<?php selected($s['about_source'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php
                        fc_pretalx_checkbox('breaks', $s['breaks'], 'Breaks — an unnamed one ("New break") is called Break / Διάλειμμα');
                        fc_pretalx_checkbox('keep_manual', $s['keep_manual'], 'Keep sessions added here by hand');
                        ?>
                    </td>
                </tr>
            </table>
            <p class="fc-savebar">
                <button type="submit" name="fc_pretalx_action" value="load" class="button button-primary">Load from pretalx</button>
                <button type="submit" name="fc_pretalx_action" value="check" class="button">Check first</button>
                <button type="submit" name="fc_pretalx_action" value="save" class="button">Save settings</button>
                <span class="fc-dirty-note">You have unsaved changes — loading saves them too.</span>
            </p>
        </form>

        <?php if ($report) : ?>
            <?php
            $which = ($report['source'] ?? '') === 'wip'
                ? 'work in progress'
                : (!empty($report['version']) ? 'version ' . $report['version'] : '');
            ?>
            <h2 style="margin-top:2rem;">Last load</h2>
            <p>
                <?php echo esc_html(wp_date(get_option('date_format') . ', H:i', (int) ($report['time'] ?? 0))); ?> —
                <?php echo esc_html(implode(', ', array_filter([(string) ($report['event'] ?? ''), $which]))); ?>:
                <?php printf('%s, %s, %s', fc_pretalx_count((int) ($report['days'] ?? 0), 'day', 'days'), fc_pretalx_count((int) ($report['rooms'] ?? 0), 'room', 'rooms'), fc_pretalx_count((int) ($report['sessions'] ?? 0), 'session', 'sessions')); ?>
                <?php if (!empty($report['undone'])) : ?> — <strong>undone</strong><?php endif; ?>
            </p>
            <?php if (!empty($report['warnings'])) : ?>
                <p class="description"><?php echo implode('<br>', array_map('esc_html', (array) $report['warnings'])); ?></p>
            <?php endif; ?>
            <?php if ($can_undo) : ?>
                <form method="post" onsubmit="return confirm('Put the schedule back to how it was before this load?\n\nChanges made since the load are undone as well.');">
                    <?php wp_nonce_field('fc_pretalx', 'fc_pretalx_nonce'); ?>
                    <button type="submit" name="fc_pretalx_action" value="undo" class="button">Undo last load</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <script>
    (function () {
        var form = document.getElementById('fc-pretalx-form');
        if (!form) return;
        // Asking pretalx takes a moment: say so on the button.
        form.addEventListener('submit', function (e) {
            var b = e.submitter;
            if (!b || (b.value !== 'load' && b.value !== 'check')) return;
            b.textContent = b.value === 'load' ? 'Loading from pretalx…' : 'Asking pretalx…';
            // After the submit, so the button's value is still sent.
            setTimeout(function () { b.disabled = true; }, 0);
        });
    }());
    </script>
    <?php
}
