<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'fc_admin_register_hero', 20);
function fc_admin_register_hero() {
    add_submenu_page(FC_ADMIN_SLUG, 'Home', '— Home', FC_ADMIN_CAP, 'fc_section_hero', 'fc_admin_page_hero');
}

function fc_admin_page_hero() {
    $social_fields = [
        'label' => ['type' => 'text', 'label' => 'Label (short — e.g. YT, FB, TT, IG)'],
        'url'   => ['type' => 'url',  'label' => 'URL'],
    ];
    $cta_fields = [
        'label'       => ['type' => 'bilingual', 'label' => 'CTA label'],
        'label_hover' => ['type' => 'bilingual', 'label' => 'Hover label (optional — scrambles in on hover)'],
        'url'         => ['type' => 'url',       'label' => 'URL (#section or https://…)'],
    ];
    $team_fields = [
        'name'  => ['type' => 'bilingual', 'label' => 'Name — written along every strip while this person is pointed at'],
        'url'   => ['type' => 'url',       'label' => 'Link (opens when the person is clicked)'],
        'photo' => ['type' => 'media',     'label' => 'Cut-out (transparent PNG/WebP)', 'full' => true],
    ];

    fc_render_section_admin_page([
        'slug'       => 'fc_section_hero',
        'title'      => 'Home',
        'option_key' => 'fc_section_hero',
        'schema'     => [
            'top_label'           => 'bilingual',
            'dates'               => 'bilingual',
            'dates_sub'           => 'bilingual',
            'venue'               => 'bilingual',
            'venue_sub'           => 'bilingual',
            'cost'                => 'bilingual',
            'cost_sub'            => 'bilingual',
            'dates_url'           => 'url',
            'venue_url'           => 'url',
            'cost_url'            => 'url',
            'dates_hover'         => 'bilingual',
            'venue_hover'         => 'bilingual',
            'cost_hover'          => 'bilingual',
            'dates_enter'         => 'bilingual',
            'venue_enter'         => 'bilingual',
            'cost_enter'          => 'bilingual',
            'enter_hold'          => 'int',
            'brand'               => 'text',
            'year'                => 'text',
            'email'               => 'text',
        ],
        'render_form' => function ($values) use ($social_fields, $cta_fields, $team_fields) {
            ?>
            <div class="fc-grid-2">
                <div class="fc-field">
                    <label>Brand text</label>
                    <input type="text" name="fc_field[brand]" value="<?php echo esc_attr((string) ($values['brand'] ?? 'FOSSCOMM')); ?>">
                </div>
                <div class="fc-field">
                    <label>Year</label>
                    <input type="text" name="fc_field[year]" value="<?php echo esc_attr((string) ($values['year'] ?? '2026')); ?>">
                </div>
            </div>
            <?php
            // A link for each strip — the whole strip becomes clickable when it is set.
            $strip_link = function ($key, $what) use ($values) {
                ?>
                <div class="fc-field">
                    <label><?php echo esc_html($what); ?> — link (optional)</label>
                    <input type="text" name="fc_field[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr((string) ($values[$key] ?? '')); ?>" placeholder="#venue or https://…">
                    <p class="description">Makes the whole strip a link. A full address (<code>https://…</code>) or an on-page anchor such as <code>#venue</code> or <code>#schedule</code>. Leave empty for no link.</p>
                </div>
                <?php
            };
            $hover_help = 'Optional. Pointed at, the strip fills with white and these words run along it instead (in ink). Leave empty to keep its own words. *Asterisks* draw a run hollow.';
            $enter_help = 'As the site opens (after the loading screen, with the confetti) the strips flash one after another — 1, 2, 3 — each filling with white and these words for a moment. Each strip shows what it says now. Empty: the strip carries the first strip’s words. All three empty: no flash. *Asterisks* draw a run hollow.';
            // what each strip says now — the borrowed words and the default included
            foreach (fc_hero_enter_texts(is_array($values) ? $values : []) as $k => $pair) {
                $values[$k . '_enter_el'] = $pair['el'];
                $values[$k . '_enter_en'] = $pair['en'];
            }
            fc_bilingual_field('top_label', $values, ['label' => 'Bottom-left label (EN line + EL line below it)']);
            fc_bilingual_field('dates',       $values, ['label' => 'When · Πότε — first strip']);
            fc_bilingual_field('dates_hover', $values, ['label' => 'When — text on hover', 'help' => $hover_help]);
            fc_bilingual_field('dates_enter', $values, ['label' => 'When — text on entering the site', 'help' => $enter_help]);
            $strip_link('dates_url', 'When');
            fc_bilingual_field('venue',       $values, ['label' => 'Where · Πού — second strip']);
            fc_bilingual_field('venue_hover', $values, ['label' => 'Where — text on hover', 'help' => $hover_help]);
            fc_bilingual_field('venue_enter', $values, ['label' => 'Where — text on entering the site', 'help' => $enter_help]);
            $strip_link('venue_url', 'Where');
            fc_bilingual_field('cost',        $values, ['label' => 'How much · Πόσο — third strip']);
            fc_bilingual_field('cost_hover',  $values, ['label' => 'How much — text on hover', 'help' => $hover_help]);
            fc_bilingual_field('cost_enter',  $values, ['label' => 'How much — text on entering the site', 'help' => $enter_help]);
            $strip_link('cost_url', 'How much');
            ?>
            <div class="fc-field">
                <label>Entering the site — how long each strip holds its words (ms)</label>
                <input type="number" min="200" max="10000" step="10" name="fc_field[enter_hold]"
                       value="<?php echo esc_attr((string) fc_hero_enter_hold(is_array($values) ? $values : [])); ?>">
                <p class="description">1120 is what it does now. The strips start 150ms apart, so with three the whole flash lasts this plus 300ms.</p>
            </div>
            <div class="fc-field">
                <label>Email (shown under the buttons, ranged right)</label>
                <input type="text" name="fc_field[email]" value="<?php echo esc_attr((string) ($values['email'] ?? '')); ?>" placeholder="hello@fosscomm.gr">
                <p class="description">Plain text. Rendered in the same mono caps as the bottom label.</p>
            </div>
            <h2 style="margin-top:2rem;">Social links (above the email)</h2>
            <p class="description">Short labels — YT, FB, TT, IG — each links somewhere. Add as many or as few as you want; they render as a single mono line above the email. Each item: short label + URL.</p>
            <?php
            fc_repeater([
                'name'      => 'fc_socials',
                'rows'      => (array) ($values['socials'] ?? []),
                'fields'    => $social_fields,
                'add_label' => 'Add social link',
            ]);
            ?>
            <h2 style="margin-top:2rem;">CTAs</h2>
            <p class="description">On desktop each CTA has a line of its own; on a phone or a tablet they stand two to a line, the right-hand ones lined up, and shrink together just enough for each pair to fit. Add as many as you want and drag to reorder. The optional <strong>hover label</strong> scrambles in with the "hack" effect on mouseover (desktop only); leave it empty for the standard accent-color hover.</p>
            <p class="description">URLs accept a full address (<code>https://…</code>) or an on-page anchor: <code>#manifesto</code>, <code>#speakers</code>, <code>#schedule</code>, <code>#news</code>, <code>#venue</code>, <code>#sponsors</code>, <code>#volunteer</code>, <code>#faq</code>.</p>
            <?php
            /* Never saved yet: the site is still showing the three original
               buttons (the legacy fields, template-parts/sections/hero.php) —
               so the list starts with them, and adding a fourth keeps the three
               instead of replacing them. */
            $cta_rows = isset($values['ctas']) && is_array($values['ctas']) ? $values['ctas'] : [];
            if (!$cta_rows) {
                foreach (['cta_primary' => '#schedule', 'cta_secondary' => '#volunteer', 'cta_tertiary' => '#sponsors'] as $base => $anchor) {
                    $en = (string) ($values[$base . '_en'] ?? ''); $el = (string) ($values[$base . '_el'] ?? '');
                    if ($en === '' && $el === '') continue;
                    $cta_rows[] = [
                        'label_en' => $en, 'label_el' => $el,
                        'label_hover_en' => (string) ($values[$base . '_hover_en'] ?? ''),
                        'label_hover_el' => (string) ($values[$base . '_hover_el'] ?? ''),
                        'url' => (string) ($values[$base . '_url'] ?? $anchor),
                    ];
                }
            }
            fc_repeater([
                'name'      => 'fc_ctas',
                'rows'      => $cta_rows,
                'fields'    => $cta_fields,
                'add_label' => 'Add CTA',
            ]);
            ?>
            <h2 style="margin-top:2rem;">Team (desktop, right of the buttons)</h2>
            <p class="description">The people standing on the bottom edge of the home screen, left to right. Pointing at someone draws a ring round them and writes their <strong>name</strong> along all the strips; clicking opens their <strong>link</strong>. Leave the name empty to keep the strips as they are.</p>
            <p class="description">A cut-out is a transparent PNG or WebP of one person, cropped from a little above the tallest head in the group (every hair in, with a few pixels of clear air over it for the outline) to the feet — the same top and bottom for everyone, so they keep their sizes next to each other. A person without a cut-out is not shown; with nobody here, the home screen has no team.</p>
            <?php
            $team_rows = isset($values['team']) && is_array($values['team']) ? $values['team'] : [];
            // cut-outs whose file is gone from the site: left off the home screen
            // (they could only show the person's name in a ring), so say which
            $team_missing = [];
            foreach (array_values($team_rows) as $i => $row) {
                $u = is_array($row) ? trim((string) ($row['photo'] ?? '')) : '';
                if ($u !== '' && function_exists('fc_url_is_missing_file') && fc_url_is_missing_file($u)) $team_missing[] = $i + 1;
            }
            if ($team_missing) : ?>
                <div class="notice notice-warning inline"><p>
                    <?php echo esc_html(sprintf(
                        _n('The cut-out of person %s is missing from the site — its file was deleted, most likely with an old copy of the theme — so they are not shown on the home screen. Upload it to the Media Library and pick it again below.',
                           'The cut-outs of people %s are missing from the site — their files were deleted, most likely with an old copy of the theme — so they are not shown on the home screen. Upload them to the Media Library and pick them again below.',
                           count($team_missing), 'fosscomm'),
                        implode(', ', $team_missing))); ?>
                </p></div>
            <?php endif;
            fc_repeater([
                'name'      => 'fc_team',
                'rows'      => $team_rows,
                'fields'    => $team_fields,
                'add_label' => 'Add person',
            ]);
            ?>
            <?php
        },
        'post_process' => function ($clean, $raw) use ($social_fields, $cta_fields, $team_fields) {
            $team_rows = isset($raw['fc_team']) && is_array($raw['fc_team']) ? $raw['fc_team'] : [];
            $clean['team'] = fc_sanitize_repeater($team_rows, $team_fields);
            $rows = isset($raw['fc_socials']) && is_array($raw['fc_socials']) ? $raw['fc_socials'] : [];
            $clean['socials'] = fc_sanitize_repeater($rows, $social_fields);
            $cta_rows = isset($raw['fc_ctas']) && is_array($raw['fc_ctas']) ? $raw['fc_ctas'] : [];
            $clean['ctas'] = fc_sanitize_repeater($cta_rows, $cta_fields);
            return $clean;
        },
    ]);
}
