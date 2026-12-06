<?php
/**
 * Hero — the wordmark panel and the strips.
 *
 *   • LEFT (1/3, desktop only): the solid blue wordmark panel — FOSS / COMM /
 *     outlined "/26", and the 19th-Panhellenic line at its foot. Phones and
 *     tablets have no blue panel at all: the loading screen sweeps away straight
 *     onto the strips.
 *
 *   • RIGHT (2/3 on desktop, all of it below 1024px): the paper panel.
 *       — the strips: one per fact (When / Where / How much), fat, turned in
 *         perspective and cut by the panel's edges, their words running along
 *         them. Drawn by the GPU (assets/hero.js); the markup below is their
 *         layout, their text for screen readers and the fallback drawing.
 *       — below them, on desktop, two halves: the buttons (one to a line) with
 *         the email and the socials under them, and the team standing on the
 *         panel's bottom edge. Pointing at someone writes their name along every
 *         strip; a press opens their link.
 *       — on a phone and a tablet, the buttons two to a line, the email and
 *         socials in the bottom-left corner just above the team, and the team
 *         across the whole screen, standing on the hero's bottom edge.
 *
 * The hero breaks out of front-page.php's lg:pl-[200px] gutter so it spans the
 * full viewport width; the section-nav sidebar is hidden over it and only
 * appears at Manifesto (assets/section-nav.js + assets/site.css).
 */
if (!defined('ABSPATH')) {
    exit;
}

$section = $args['section'] ?? [];
$data    = fc_section_data($section);

$top     = fc_bi($data, 'top_label');
$email   = (string) ($data['email'] ?? '');
$socials = array_values(array_filter((array) ($data['socials'] ?? []), function ($s) {
    return is_array($s) && (string) ($s['label'] ?? '') !== '';
}));

// CTAs — dynamic repeater (Home admin). Each row: label + optional hover label
// + url. Falls back to the legacy fixed primary/secondary/tertiary fields for
// installs that haven't re-saved the Home section yet.
$hero_ctas = [];
foreach ((array) ($data['ctas'] ?? []) as $row) {
    if (!is_array($row)) continue;
    $pair = fc_bi($row, 'label');
    if ($pair['en'] === '' && $pair['el'] === '') continue;
    $hero_ctas[] = ['pair' => $pair, 'hover' => fc_bi($row, 'label_hover'), 'url' => (string) ($row['url'] ?? '#')];
}
if (empty($hero_ctas)) {
    foreach ([
        ['base' => 'cta_primary',   'url' => (string) ($data['cta_primary_url']   ?? '#schedule')],
        ['base' => 'cta_secondary', 'url' => (string) ($data['cta_secondary_url'] ?? '#volunteer')],
        ['base' => 'cta_tertiary',  'url' => (string) ($data['cta_tertiary_url']  ?? '#sponsors')],
    ] as $l) {
        $pair = fc_bi($data, $l['base']);
        if ($pair['en'] === '' && $pair['el'] === '') continue;
        $hero_ctas[] = ['pair' => $pair, 'hover' => fc_bi($data, $l['base'] . '_hover'), 'url' => $l['url'] !== '' ? $l['url'] : '#'];
    }
}

/* ── The strips' facts ──────────────────────────────────────────────────────
 * Each: its words, the words shown while it is pointed at (FOSSCOMM → Home,
 * "… — text on hover"; empty keeps its own words), and an optional link that
 * makes the whole strip one. *Asterisks* draw a run hollow, as the wordmark's
 * year is. No key above the strips any more: the words say what they are. */
$facts = [];
/* …and the words each strip flashes once as the site opens (FOSSCOMM → Home,
   "… — text on entering"): the strips fill one after another, quick, each
   carrying its words, then go back. A strip left empty borrows the first one's,
   so a single "Thank you" runs down all three. */
$enter_first = '';
$enter_texts = fc_hero_enter_texts($data);     // the borrowing and the default, there
$enter_hold  = fc_hero_enter_hold($data);
foreach (['dates', 'venue', 'cost'] as $key) {
    $value = fc_one(fc_bi($data, $key));
    if ($value === '') continue;
    $hover = fc_one(fc_bi($data, $key . '_hover'));
    $enter = fc_one($enter_texts[$key]);
    if ($enter_first === '') $enter_first = $enter;
    if ($enter === '') $enter = $enter_first;
    $facts[] = [
        'html'  => implode(' ', fc_hollow_split($value, '/\R/u')),
        'alt'   => $hover !== '' ? implode(' ', fc_hollow_split($hover, '/\R/u')) : '',
        'enter' => $enter !== '' ? implode(' ', fc_hollow_split($enter, '/\R/u')) : '',
        'plain' => fc_hollow_plain(preg_replace('/\R/u', ' ', $value)),
        'url'   => (string) ($data[$key . '_url'] ?? ''),
    ];
}
// strips before the first one with an entrance text borrow it too
foreach ($facts as $i => $f) {
    if ($f['enter'] === '' && $enter_first !== '') $facts[$i]['enter'] = implode(' ', fc_hollow_split($enter_first, '/\R/u'));
}

/* HOW EACH STRIP IS SHAPED. `taper` is how much taller one end is than the
 * middle: 0.44 makes the right end 1.22 times the middle and the left end 0.78
 * — about 1.5 between the ends, gentle, the same on every screen. Negative
 * flips it. The strips alternate, so the gap between two of them is the same
 * all the way along.
 *
 * The strip is a slab turned about the middle of the panel, seen from
 * $BAND_DEPTH panel widths away; the angle that gives a taper T is
 * atan(T · depth). The slab's reach each side (--fc-rl / --fc-rr, in panels) is
 * only used by the fallback drawing — the GPU works the same numbers out for
 * itself — and is just enough to hang past the panel's edges and be cut. */
$BAND_DEPTH  = 0.8;
$band_shapes = [0.44, -0.4, 0.42];
$band_style  = function (float $t) use ($BAND_DEPTH): string {
    $a    = min(abs($t), 1.4);
    $cos  = 1 / sqrt(1 + ($a * $BAND_DEPTH) ** 2);
    $far  = 0.56 / ($cos * (1 - 0.56 * $a));
    $near = 0.6 / ($cos * (1 + 0.6 * $a));
    return sprintf('--fc-taper: %s; --fc-rl: %.3f; --fc-rr: %.3f;', $t, $t >= 0 ? $far : $near, $t >= 0 ? $near : $far);
};

/* ── The team (desktop) ─────────────────────────────────────────────────────
 * FOSSCOMM → Home, "Team": a cut-out, a name and a link per person. No photos
 * ship with the theme: a row without a photo is left out, and with none at all
 * there is no team. Every cut-out is cropped from the top of the tallest head
 * to the feet, the same for all of them, so drawn at one height they keep
 * their sizes relative to each other. */
$team_rows = isset($data['team']) && is_array($data['team']) ? $data['team'] : [];
$team = [];
foreach (array_values($team_rows) as $i => $row) {
    if (!is_array($row)) continue;
    $photo = (string) ($row['photo'] ?? '');
    $w = 0; $h = 0; $file = '';
    // a picture whose file is gone from this site (deleted with an old copy of
    // the theme, say) would only show its name with a ring round it: left out,
    // and FOSSCOMM → Home says which one to pick again
    if ($photo !== '' && function_exists('fc_url_is_missing_file') && fc_url_is_missing_file($photo)) continue;
    if ($photo !== '' && strpos($photo, FC_THEME_URI . '/') === 0) {
        // one of the theme's own files: its size from the file itself
        $file = FC_THEME_DIR . '/' . ltrim(substr((string) parse_url($photo, PHP_URL_PATH), strlen((string) parse_url(FC_THEME_URI, PHP_URL_PATH))), '/');
        $size = is_file($file) ? @getimagesize($file) : false;
        if ($size) { $w = (int) $size[0]; $h = (int) $size[1]; }
        // versioned by the file, so a replaced picture is never an old cached one
        if (is_file($file)) $photo .= (strpos($photo, '?') === false ? '?' : '&') . 'v=' . filemtime($file);
    } elseif ($photo !== '') {
        $id = attachment_url_to_postid($photo);
        if ($id) {
            $meta = wp_get_attachment_metadata($id);
            $w = (int) ($meta['width'] ?? 0);
            $h = (int) ($meta['height'] ?? 0);
            $file = (string) get_attached_file($id);
        }
    }
    if ($photo !== '' && ($file === '' || !is_file($file))) {
        // any other picture on this server (in the uploads but not the media
        // library, or in an older copy of the theme): the file behind it, so
        // its size and outline can be read
        $file = function_exists('fc_local_file_for_url') ? fc_local_file_for_url($photo) : '';
    }
    if ($photo !== '' && ($w <= 0 || $h <= 0) && $file !== '' && is_file($file)) {
        // the size from the file itself — also where the media library's own
        // record of it has none — so the people keep their heights and stand
        // ring to ring rather than in a guessed box
        $size = @getimagesize($file);
        if ($size) { $w = (int) $size[0]; $h = (int) $size[1]; }
    }
    if ($photo === '') continue;
    $name = fc_one(fc_bi($row, 'name'));
    $team[] = [
        'photo' => $photo,
        'w'     => $w,
        'h'     => $h,
        // a picture whose size nothing here can read keeps its own shape, from
        // the browser (.is-free); 0.6, a person's usual, only sizes the row
        'free'  => !($w > 0 && $h > 0),
        'ar'    => ($w > 0 && $h > 0) ? $w / $h : 0.6,
        'shape' => fc_alpha_profile($file),
        'name'  => $name,
        'html'  => $name !== '' ? implode(' ', fc_hollow_split($name, '/\R/u')) : '',
        'url'   => trim((string) ($row['url'] ?? '')),
    ];
}

/* ── Spacing the team ───────────────────────────────────────────────────────
 * Two people stand so their OUTLINES touch — the 4.5px rings round them
 * (template-parts/partials/speaker-filters.php), not their pictures. From
 * where each picture's person actually is, row by row (fc_alpha_profile()):
 * the closest the two come, at whatever height that is, is how far their
 * boxes may overlap. All in fractions of the row's height, the unit the CSS
 * draws them in (--fc-team-h):
 *   --fc-m        on a person: their box pulled onto the one before by this
 *                 much of the height, less two rings;
 *   --fc-team-a   the row's width over its height, the rings apart;
 *   --fc-team-la / -ra   the air left of the first person's left-most ink and
 *                 right of the last's right-most, for the phone's row, which
 *                 runs from screen edge to screen edge (see the CSS);
 *   --fc-team-top the air over the first person's head: on a phone the
 *                 email and socials stand that person's outline away from it
 *                 by the same gap as everything above (see the CSS);
 *   --fc-ring     0 where a picture could not be read: then the boxes
 *                 overlap by the old sliver, as before. */
$fc_min = static function (array $v): float {
    $v = array_filter($v, static function ($x) { return $x !== null; });
    return $v ? (float) min($v) : 0.0;
};
$team_shaped = (bool) $team;
foreach ($team as $p) if (!$p['shape']) $team_shaped = false;
$team_a = 0.0;
foreach ($team as $k => $p) {
    $m = 0.024;
    if ($k > 0 && $team_shaped) {
        $l = $team[$k - 1]['shape']['right']; $r = $p['shape']['left'];
        $both = [];
        foreach ($l as $y => $v) if ($v !== null && ($r[$y] ?? null) !== null) $both[] = $v + $r[$y];
        $m = $both ? min($both) : $fc_min($l) + $fc_min($r);
    }
    $team[$k]['m'] = $k > 0 ? $m : 0.0;
    $team_a += $p['ar'] - $team[$k]['m'];
}
$team_la = $team_shaped ? $fc_min($team[0]['shape']['left']) : 0.0;
// the air over the first person's head (the one under the email on a phone)
$team_top = 0.0;
if ($team_shaped) {
    foreach ($team[0]['shape']['left'] as $y => $v) { if ($v !== null) { $team_top = $y / count($team[0]['shape']['left']); break; } }
}
$team_ra = $team_shaped ? $fc_min($team[count($team) - 1]['shape']['right']) : 0.0;

/* ── Two buttons to a line, on a phone and a tablet ─────────────────────────
 * Each pair on ONE line, the buttons as big as the widest pair lets them be,
 * up to their usual size. The width is estimated here from the labels' lengths
 * — Space Grotesk's letters average half an em, the arrow and its gap one em
 * more (within 4% of the launch labels as drawn) — so the first frame is
 * already right; a label that still does not fit wraps in its column rather
 * than leave the screen. --fc-cta-fit: the grid's width in ems, its widest
 * left button and its widest right one, with a little to spare. */
$cta_cols = [0.0, 0.0];
$cta_n = 0;
foreach ($hero_ctas as $cta) {
    $cta_label = (string) preg_replace('/[\s→>]+$/u', '', fc_one($cta['pair']));
    if ($cta_label === '') continue;
    $cta_cols[$cta_n % 2] = max($cta_cols[$cta_n % 2], 0.5 * mb_strlen($cta_label) + 1.0);
    $cta_n++;
}
$cta_fit = $cta_n > 1 ? round(($cta_cols[0] + $cta_cols[1]) * 1.04, 3) : 0;

$has_contact = (!empty($socials) || $email !== '');
?>
<section id="<?php echo esc_attr((string) $section['key']); ?>" class="fc-hero relative">

    <!-- LEFT · the blue wordmark panel (desktop only). -->
    <div class="fc-hero-blue relative flex flex-col justify-between px-8 sm:px-12 lg:px-12 pt-16 pb-10 lg:pt-14 lg:pb-12">
        <?php /* my-auto centres the mark: auto margins take the free space and
                 split it equally above and below, with the foot on the bottom. */ ?>
        <div class="fc-hero-wordmark-wrap py-8 my-auto">
            <?php /* data-fc-reveal: the loading screen's white layer carries a blue
                     copy of the wordmark laid exactly over this one, and its last
                     blue layer is cut open over it — or carries the dashboard's
                     own logo here (assets/loader/loader.js). */ ?>
            <h1 class="fc-hero-wordmark font-display leading-[0.84] m-0" lang="en" data-fc-reveal="wordmark">
                <span class="block">FOSS</span>
                <span class="block">COMM</span>
                <span class="block fc-hero-outline">/26</span>
            </h1>
        </div>
        <?php $top_text = fc_one($top); if ($top_text !== '') : ?>
            <div class="fc-hero-foot fc-label">
                <div><?php echo esc_html($top_text); ?></div>
            </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT · the paper panel: the strips, then the buttons and the team. -->
    <div class="fc-hero-paper fc-section-dots relative" style="--fc-count: <?php echo max(1, count($facts)); ?>;">
        <?php if ($facts) : ?>
            <div class="fc-bands" style="--fc-depth: <?php echo esc_attr($BAND_DEPTH); ?>;" data-fc-enter-hold="<?php echo (int) $enter_hold; ?>">
                <?php foreach ($facts as $i => $f) :
                    $t    = $band_shapes[$i % count($band_shapes)];
                    $href = $f['url'] !== '' ? esc_url($f['url']) : '';
                    $tag  = $href !== '' ? 'a' : 'div';
                    ?>
                    <<?php echo $tag; ?> class="fc-band"<?php if ($href !== '') echo ' href="' . $href . '"'; ?> style="<?php echo esc_attr($band_style($t)); ?>">
                        <div class="fc-band-slab" aria-hidden="true"><span class="fc-band-fill"></span></div>
                        <div class="fc-band-line">
                            <span class="fc-band-v"><span class="fc-band-copy"><?php echo $f['html']; ?></span></span>
                        </div>
                        <?php if ($f['alt'] !== '') : ?><template class="fc-band-alt"><?php echo $f['alt']; ?></template><?php endif; ?>
                        <?php if ($f['enter'] !== '') : ?><template class="fc-band-enter"><?php echo $f['enter']; ?></template><?php endif; ?>
                    </<?php echo $tag; ?>>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="fc-hero-low">
            <div class="fc-hero-actions">
                <?php if (!empty($hero_ctas)) : ?>
                    <ul class="fc-hero-ctas<?php if ($cta_fit) echo ' fc-hero-ctas-2'; ?> list-none p-0 m-0"<?php if ($cta_fit) echo ' style="--fc-cta-fit: ' . esc_attr((string) $cta_fit) . ';"'; ?>>
                        <?php foreach ($hero_ctas as $cta) :
                            // Drops a typed trailing arrow — the template draws its own.
                            $strip = function (string $s): string { return (string) preg_replace('/[\s→>]+$/u', '', $s); };
                            $label     = $strip(fc_one($cta['pair']));
                            $alt       = $strip(fc_one($cta['hover']));
                            $has_hover = ((string) $cta['hover']['en'] !== '' || (string) $cta['hover']['el'] !== '');
                            if ($label === '') continue;
                            /* A button with nowhere to go — no URL, or the "#"
                               placeholder — shows its hover text on a TAP where
                               nothing can hover (assets/hero.js), a second tap
                               back: that text is usually why there is no link
                               yet ("almost ready"). */
                            $url     = trim((string) $cta['url']);
                            $no_link = ($url === '' || $url === '#');
                            $swap    = ($no_link && $has_hover && $alt !== '');
                            ?>
                            <li>
                                <a href="<?php echo esc_url($no_link ? '#' : $cta['url']); ?>"
                                   class="fc-hero-cta fc-btn-size text-ink hover:text-accent<?php if ($swap) echo ' fc-cta-linkless'; ?><?php if ($has_hover) echo ' fc-cta-held'; ?>"
                                   <?php if ($has_hover) echo 'data-fc-hover-link'; ?>>
                                    <span class="fc-cta-line inline-flex items-baseline gap-2">
                                        <span class="fc-cta-text fc-btn">
                                            <span <?php if ($has_hover) : ?>data-fc-hover-default="<?php echo esc_attr($label); ?>" data-fc-hover-alt="<?php echo esc_attr($alt); ?>"<?php endif; ?>><?php echo fc_format($label); ?></span>
                                            <?php if ($swap) : ?><span class="fc-cta-touch"><?php echo fc_format($alt); ?></span><?php endif; ?>
                                        </span>
                                        <span aria-hidden="true" class="fc-arrow">&gt;</span>
                                    </span>
                                    <?php /* The resting label, unseen, under the line: on desktop it
                                             alone gives the button its width, so the text the hover
                                             writes never widens the buttons' column, and the team
                                             beside it keeps its size and place. */ ?>
                                    <?php if ($has_hover) : ?><span class="fc-cta-line fc-cta-room inline-flex items-baseline gap-2" aria-hidden="true"><span class="fc-btn"><?php echo fc_format($label); ?></span><span class="fc-arrow">&gt;</span></span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($has_contact) : ?>
                    <?php /* The email over the socials, ranged left under the
                             buttons. Muted ink, the sidebar's colour. */ ?>
                    <div class="fc-hero-contact fc-label text-ink-muted">
                        <?php if ($email !== '') : ?>
                            <a href="<?php echo esc_url('mailto:' . $email); ?>" class="no-underline break-all"><?php echo esc_html($email); ?></a>
                        <?php endif; ?>
                        <?php if (!empty($socials)) : ?>
                            <div class="fc-hero-socials">
                                <?php foreach ($socials as $s) :
                                    $label = (string) ($s['label'] ?? '');
                                    $url   = (string) ($s['url']   ?? '');
                                    ?>
                                    <a href="<?php echo esc_url($url !== '' ? $url : '#'); ?>"
                                       target="_blank" rel="noreferrer noopener"
                                       class="fc-hero-social no-underline"><?php echo esc_html($label); ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($team) : ?>
                <?php /* The team, cut at the torso and standing on the panel's
                         bottom edge — on desktop the right half, on a phone under
                         everything else. Each person is their own cut-out and their
                         own link, drawn exactly as a speaker's portrait is: grey,
                         with the speakers' ring round them (the same two filters,
                         printed once a page), in colour and with the lit ring
                         while pointed at. The name in the <template> is what the
                         strips spell out meanwhile (assets/hero.js). */ ?>
                <?php get_template_part('template-parts/partials/speaker-filters'); ?>
                <?php
                // The row's numbers (see "Spacing the team" at the top).
                $team_vars = sprintf('--fc-team-a: %.5f; --fc-team-la: %.5f; --fc-team-ra: %.5f; --fc-team-top: %.5f; --fc-team-gaps: %d;%s',
                    max(0.2, $team_a), $team_la, $team_ra, $team_top, max(0, count($team) - 1), $team_shaped ? '' : ' --fc-ring: 0px;');
                ?>
                <div class="fc-hero-team-room">
                <?php /* data-fc-team-shaped="0": the server could not read the people's
                         outlines, so assets/hero.js reads them from the pictures as
                         loaded and spaces them ring to ring the same way. */ ?>
                <div class="fc-hero-team" data-fc-team-shaped="<?php echo $team_shaped ? '1' : '0'; ?>" style="<?php echo esc_attr($team_vars); ?>" aria-label="<?php echo esc_attr(fc_pick('Η ομάδα', 'The team')); ?>">
                    <?php
                    /* The picture at the size it is shown, not the upload's: a person is
                       their share of the row's width (the row's width over their shapes),
                       at most half the window beside the blue panel and the whole of it
                       on a phone — a little more than they take, so the pick is never
                       soft. The upload itself was decoded whole for a box a fraction of
                       it: on a phone, four portraits 1500px tall for a row 120px a head. */
                    $team_ar_sum = 0.0;
                    foreach ($team as $p) $team_ar_sum += max(0.05, (float) $p['ar']);
                    foreach ($team as $p) :
                        $share = max(0.05, (float) $p['ar']) / max(0.05, $team_ar_sum);
                        $shot  = fc_media_img_attrs($p['photo'], sprintf('(min-width: 1024px) calc(50vw * %1$.4f), calc(100vw * %1$.4f)', $share));
                        $shot_attrs = 'src="' . esc_url($shot['src']) . '"'
                            . ($shot['srcset'] !== '' ? ' srcset="' . esc_attr($shot['srcset']) . '" sizes="' . esc_attr($shot['sizes']) . '"' : '');
                        $tag   = $p['url'] !== '' ? 'a' : 'span';
                        $ext   = $p['url'] !== '' && preg_match('#^https?://#i', $p['url']) && strpos($p['url'], home_url()) !== 0;
                        $ratio = round($p['ar'], 4);
                        ?>
                        <<?php echo $tag; ?> class="fc-person<?php if ($p['free']) echo ' is-free'; ?>"<?php
                            if ($tag === 'a') echo ' href="' . esc_url($p['url']) . '"';
                            if ($ext) echo ' target="_blank" rel="noreferrer noopener"';
                            ?> style="--fc-ar: <?php echo esc_attr($ratio); ?>; --fc-m: <?php echo esc_attr(sprintf('%.5f', $p['m'])); ?>;">
                            <span class="fc-person-photo"><img class="fc-person-shot" <?php echo $shot_attrs; ?> alt="<?php echo esc_attr($p['name']); ?>"
                                 <?php if ($p['w'] && $p['h']) : ?>width="<?php echo (int) $p['w']; ?>" height="<?php echo (int) $p['h']; ?>"<?php endif; ?>
                                 loading="eager" decoding="async" draggable="false"></span>
                            <?php /* The lit portrait, already drawn: in colour, with the lit ring,
                                     over the grey one and shown by its opacity alone. */ ?>
                            <span class="fc-person-photo is-lit" aria-hidden="true"><img class="fc-person-shot" <?php echo $shot_attrs; ?> alt=""
                                 <?php if ($p['w'] && $p['h']) : ?>width="<?php echo (int) $p['w']; ?>" height="<?php echo (int) $p['h']; ?>"<?php endif; ?>
                                 loading="eager" decoding="async" draggable="false"></span>
                            <?php if ($p['html'] !== '') : ?><template class="fc-person-name"><?php echo $p['html']; ?></template><?php endif; ?>
                        </<?php echo $tag; ?>>
                    <?php endforeach; ?>
                </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<style>
/* ── The frame ──────────────────────────────────────────────────────────────
   Phones and tablets: the paper panel alone. Desktop: blue 1/3, paper 2/3. An
   `fr` track refuses to go below its item's min-content width, so min-width: 0
   is what makes the ratio mean the ratio. */
.fc-hero {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    --fc-mark-size: clamp(3rem, 8.5vw, 11rem);
}
.fc-hero-blue,
.fc-hero-paper { min-width: 0; }
.fc-hero-blue {
    display: none;
    background: var(--color-accent, #0033FF);
    color: #fff;
    overflow: hidden;
}
@media (min-width: 1024px) {
    .fc-hero { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); min-height: 100vh; }
    .fc-hero-blue { display: flex; min-height: 100vh; }
}

/* The 19th-Panhellenic line: the wordmark's white. */
.fc-hero-foot { color: #fff; }

/* Wordmark — Space Grotesk 700, tight leading and negative tracking, sized to
   fill the 1/3 column. */
.fc-hero-wordmark {
    font-weight: 700;
    letter-spacing: -0.05em;
    color: #fff;
    font-size: var(--fc-mark-size);
}
/* The hollow year: the stroke in em, so it is the same proportion of the
   letters at every size (0.018em ≈ the 3px that looked right at 1920px). Solid
   where stroking does not work — a transparent fill with nothing drawn would be
   an invisible "/26". */
.fc-hero-outline {
    -webkit-text-stroke: 0.018em #fff;
    color: transparent;
}
@supports not (-webkit-text-stroke: 1px white) {
    .fc-hero-outline { color: #fff; }
}

/* ── The paper panel ────────────────────────────────────────────────────────
   A column: the strips, then everything else. The first strip sits one gap
   under the bar — the same gap as between the strips, measured at their near
   ends (the alternating tapers keep that gap the same all the way along). */
.fc-hero-paper {
    --fc-paper-pad: 2rem;           /* its sides; the phone's buttons stand this far apart too */
    display: flex;
    flex-direction: column;
    padding: var(--fc-bar-h, 40px) var(--fc-paper-pad) 0;
}
@media (min-width: 640px) { .fc-hero-paper { --fc-paper-pad: 3rem; } }
@media (min-width: 1024px) { .fc-hero-paper { min-height: 100vh; } }

/* The strips' sizes live on the panel, so what sits under them can be sized
   from the same numbers (the team, below) — no script, right from the first
   frame. */
.fc-hero-paper {
    --fc-gap: 0.26;
    --fc-air: 0.14;
    --fc-over: 0.11;      /* taper/4 of the strongest taper, rounded up */
    --fc-h: calc(55vh / (var(--fc-count, 3) + (var(--fc-count, 3) + 0.4) * var(--fc-gap)));
    /* how tall the strips and the gaps round them are, from the bar down */
    --fc-stack: calc(var(--fc-h) * (var(--fc-gap) + var(--fc-over) + var(--fc-count, 3) + (var(--fc-count, 3) - 1) * var(--fc-gap)));
}
@media (max-width: 1023.98px) {
    .fc-hero-paper { --fc-h: min(24vw, 13vh); }
}

/* ── The strips ─────────────────────────────────────────────────────────────
 * One number decides their size: --fc-h, a strip's height at the panel's
 * middle. Everything else is a share of it — the gap between strips (--fc-gap),
 * the air above and below the capitals (--fc-air), and so the type.
 *
 *   desktop  the strips take about 55% of the window's height, whatever their
 *            number; the rest is the buttons and the team.
 *   phone    a quarter of the screen's width each, capped by its height.
 *
 * The near end of a strip is (1 + taper/2) times --fc-h, so it reaches past its
 * box by taper/4 of it: the first box starts that much lower so the near end
 * keeps the gap under the bar, and the last ends that much higher than the
 * space it was given. */
.fc-bands {
    container-type: inline-size;
    display: flex;
    flex-direction: column;
    flex: none;
    position: relative;
    margin: calc(var(--fc-h) * (var(--fc-gap) + var(--fc-over))) -2rem 0;
}
@media (min-width: 640px) { .fc-bands { margin-inline: -3rem; } }

.fc-band {
    --fc-fs: calc(var(--fc-h) * (1 - 2 * var(--fc-air)) / 0.7);   /* Space Grotesk's capitals are 0.70em */
    position: relative;
    display: block;
    height: var(--fc-h);
    overflow-x: clip;
    overflow-y: visible;
    color: inherit;
    text-decoration: none;
    outline: none;
    /* A sideways gesture on a strip is ours (its words can be held and thrown);
       up and down still scrolls the page. */
    touch-action: pan-y;
    user-select: none;
    -webkit-user-select: none;
    -webkit-user-drag: none;
}
.fc-band + .fc-band { margin-top: calc(var(--fc-h) * var(--fc-gap)); }
@media (hover: hover) {
    .fc-band:not([href]) { cursor: var(--fc-cur-grab, grab); }
    .fc-band.is-held, .fc-band.is-held * { cursor: var(--fc-cur-grabbing, grabbing); }
}

/* THE FALLBACK DRAWING — what shows with no WebGL, before the GPU has drawn,
 * or on a machine drawing in software: the blue slab turned in perspective and
 * cut by the panel's edges, the words on it turned exactly alike (so they run
 * parallel to its edges, straight), still and centred. assets/hero.js takes
 * both away (.is-gl) once it is drawing them itself. */
.fc-band-slab,
.fc-band-line {
    position: absolute;
    top: 0;
    bottom: 0;
    transform:
        perspective(calc(var(--fc-depth, 0.8) * 100cqw))
        rotateY(calc(-1 * atan(var(--fc-taper, 0) * var(--fc-depth, 0.8))));
}
.fc-band-slab {
    left: calc(50% - var(--fc-rl, 1) * 100%);
    right: calc(50% - var(--fc-rr, 1) * 100%);
    transform-origin: calc(100% * var(--fc-rl, 1) / (var(--fc-rl, 1) + var(--fc-rr, 1))) 50%;
    background: var(--color-accent, #0033FF);
    overflow: hidden;
}
.fc-band-fill {
    position: absolute;
    inset: 0;
    background: #fff;
    box-shadow: inset 0 2px 0 var(--color-accent, #0033FF), inset 0 -2px 0 var(--color-accent, #0033FF);
    transform: scaleY(0);
    transform-origin: 50% var(--fc-band-from, 100%);
    transition: transform 150ms cubic-bezier(0.2, 0, 0, 1);
}
.fc-band-line {
    left: -50%;
    right: -50%;
    display: flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
    color: #fff;
}
.fc-band-v {
    font-family: var(--font-display, "Space Grotesk"), ui-sans-serif, system-ui, sans-serif;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: -0.04em;
    line-height: 0.7;
    font-size: var(--fc-fs);
}
.fc-band-v .is-outline { color: inherit; }
@supports (-webkit-text-stroke: 1px black) {
    .fc-band-v .is-outline { color: transparent; -webkit-text-stroke: max(0.024em, 1.2px) currentColor; }
}
.fc-band.is-lit .fc-band-fill { transform: scaleY(1); }
.fc-band.is-lit .fc-band-line { color: var(--color-ink, #0A0A0A); }
@media (prefers-reduced-motion: reduce) { .fc-band-fill { transition: none; } }
/* Drawn by the GPU: the page's own drawing steps aside, but keeps its place. */
.fc-bands.is-gl .fc-band-slab,
.fc-bands.is-gl .fc-band-line { visibility: hidden; }
.fc-bands-gl {
    position: absolute;
    left: 0;
    pointer-events: none;
    display: block;
}

/* ── Under the strips ───────────────────────────────────────────────────────
   The buttons one to a line, ranged left, and the email and socials under them,
   on the left too — on a phone and on desktop alike. Then the team, standing on
   the hero's bottom edge: on desktop in the right half, on a phone under
   everything else, the width of the panel. */
.fc-hero-low {
    display: flex;
    flex-direction: column;
    container-type: inline-size;
}
.fc-hero-actions {
    display: flex;
    flex-direction: column;
    gap: 6vh;
    padding: 7vh 0 5vh;
}
.fc-hero-ctas {
    display: grid;
    justify-items: start;
    gap: 1rem;
}
.fc-hero-ctas > li { margin: 0; }
/* A button with a hover text, on desktop: two lines in one grid cell, the seen
   one (its text, then the ">") over its resting label, unseen. Only the resting
   label gives the button its width: the seen line does not count its own text
   (inline-size containment) and never wraps, so whatever the hover writes in it
   leaves the buttons' column, and the team sized by the room beside it, exactly
   as they were. At rest the two lines are the same, so nothing differs from a
   plain button; a hover text longer than its label runs on past the ">"'s
   place rather than push anything. On a phone the buttons sit above the team,
   so there is nothing to hold. Hidden with !important so that the cursor's
   inside world, which shows its copy of a button, keeps it unseen too
   (assets/spotlight-dots.js). */
.fc-hero-cta { display: inline-grid; }
.fc-hero-cta > .fc-cta-line { grid-area: 1 / 1; justify-self: start; }
.fc-cta-room { display: none; }
@media (min-width: 1024px) {
    .fc-cta-room { display: inline-flex; }
    .fc-cta-held > .fc-cta-line { justify-self: stretch; white-space: nowrap; }
    .fc-cta-held > .fc-cta-line:not(.fc-cta-room) { contain: inline-size; }
}
.fc-cta-room, .fc-cta-room * { visibility: hidden !important; pointer-events: none; }
.fc-hero-contact {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.25rem;
}
.fc-hero-socials { display: flex; flex-wrap: wrap; gap: 0.25rem 1rem; }
/* Phones and tablets: the email and the socials in the bottom-left corner,
   standing just above the team as the caption of the row — the desktop's
   arrangement (the contact on the bottom line) in one column. The buttons
   stand as far below the strips as the email stands below the buttons, as
   the eye measures it, ink to ink: the strip's edge to the buttons' letters,
   their letters to the email's. The `gap` is the strips' gap (the 7vh above)
   less what the type adds of its own — the buttons' descenders and the
   email's line above its capitals (measured: 12px, within a pixel or two
   from a 360px phone to a tablet). And the socials stand as far above the
   outline of the person under them (the first: --fc-team-top, the air over
   their head) — the team's own margin, below. */
@media (max-width: 1023.98px) {
    .fc-hero-actions { gap: calc(7vh - 12px); padding-bottom: 0; }
    /* Two to a line, each pair on one, the columns as far apart as the panel's
       sides (--fc-paper-pad) and sized so the second ends that far from the
       right edge too: the same air left, between and right, the first column
       still on the line of everything else below. The size comes from the
       labels' lengths here (--fc-cta-fit, from the PHP above: right from the
       first frame, a few per cent small), then exactly from the labels as
       drawn once their face is in (--fc-cta-fs, assets/hero.js). Up to the
       buttons' usual size: on a tablet, where they reach it, the air on the
       right is what is left over. */
    .fc-hero-ctas-2 { grid-template-columns: repeat(2, minmax(0, max-content)); column-gap: var(--fc-paper-pad, 1.25rem); }
    .fc-hero-ctas-2 .fc-hero-cta.fc-btn-size {
        font-size: min(var(--fc-title-size-sm), var(--fc-cta-fs, calc((100cqw - var(--fc-paper-pad, 1.25rem)) / var(--fc-cta-fit, 16))));
    }
}
@media (min-width: 768px) and (max-width: 1023.98px) {
    .fc-hero-ctas-2 .fc-hero-cta.fc-btn-size {
        font-size: min(var(--fc-title-size), var(--fc-cta-fs, calc((100cqw - var(--fc-paper-pad, 1.25rem)) / var(--fc-cta-fit, 16))));
    }
}

/* The team. Each person is as tall as the row (--fc-team-h) and as wide as
   their cut-out's shape (--fc-ar), pulled onto the one before until their
   OUTLINES touch — the rings, never the pictures (--fc-m, worked out from
   where each picture's person is: "Spacing the team" in the PHP above). The
   row is as big as its room allows (.fc-hero-team-room, whose width 100cqw
   is): on desktop the height the strips leave or all the width the buttons
   leave, whichever runs out first; on a phone and a tablet the screen's whole
   width, the outer outlines as far from its edges as two people's are from
   each other (below). --fc-team-a is the row's width over its height, the
   rings apart; --fc-ring the ring's width (0 where the PHP could not read a
   picture: the old sliver of overlap then). */
.fc-hero-team-room { container-type: inline-size; min-width: 0; }
.fc-hero-team {
    --fc-ring: 4.5px;
    --fc-team-h: calc((100cqw - var(--fc-team-gaps, 0) * 2 * var(--fc-ring)) / var(--fc-team-a, 2.2));
    display: flex;
    align-items: flex-end;
    justify-content: center;
    height: var(--fc-team-h);
    /* The ring is drawn round the whole cut-out, the torso's straight bottom
       too; that one side is cut off by the edge the team stands on. */
    clip-path: inset(-40px -40px 0 -40px);
}
.fc-person {
    position: relative;
    display: block;
    flex: none;
    height: 100%;
    aspect-ratio: var(--fc-ar, 0.6);
    margin: 0;
    outline: none;
    -webkit-user-drag: none;
    -webkit-tap-highlight-color: transparent;
}
.fc-person + .fc-person { margin-left: calc(2 * var(--fc-ring) - var(--fc-team-h) * var(--fc-m, 0.024)); }
/* A picture whose size the server could not read (one on another host, say):
   its box takes the picture's own shape, at the row's height, rather than a
   guessed one the picture would shrink inside. */
.fc-person.is-free { aspect-ratio: auto; }
/* A picture that did not load (assets/hero.js): the person is left out rather
   than show their name in a ring, and a team with none left is not shown. */
.fc-person.is-gone, .fc-hero-team-room.is-gone { display: none; }
.fc-person.is-free .fc-person-photo:not(.is-lit),
.fc-person.is-free .fc-person-shot { width: auto; }
/* Phones and tablets: the row from screen edge to screen edge (out over the
   panel's side padding), the first person's left-most ink and the last's
   right-most two rings in from the edges — the same distance as between two
   people's. The height is what makes that come out exactly. */
@media (max-width: 1023.98px) {
    .fc-hero-team-room { margin-inline: -2rem; }
    .fc-hero-team {
        --fc-team-edge: calc(2 * var(--fc-ring));
        margin-top: calc(7vh - var(--fc-team-lift, 12px) - var(--fc-team-h) * var(--fc-team-top, 0) + var(--fc-ring));
        --fc-team-h: calc((100cqw - 2 * var(--fc-team-edge) - var(--fc-team-gaps, 0) * 2 * var(--fc-ring))
                          / (var(--fc-team-a, 2.2) - var(--fc-team-la, 0) - var(--fc-team-ra, 0)));
        justify-content: flex-start;
    }
    .fc-hero-team > .fc-person:first-child { margin-left: calc(var(--fc-team-edge) - var(--fc-team-h) * var(--fc-team-la, 0)); }
}
@media (min-width: 640px) and (max-width: 1023.98px) {
    .fc-hero-team-room { margin-inline: -3rem; }
}
/* The speakers' portrait, exactly (template-parts/partials/speakers-style.php):
   the ring is a filter on the photo's box, the grey a filter on the picture
   inside it — in that order, so the grey never drains the ring.
   Lit, the lit ring and the colour come in over 50ms — as a second portrait
   drawn ONCE with them (.is-lit), laid over the grey one and shown by its
   opacity. Swapping the filters instead made the browser draw the whole
   picture again through the ring's blur on every hover (22–33ms, measured);
   an opacity is the compositor's alone. */
.fc-person-photo {
    display: block;
    width: 100%;
    height: 100%;
    filter: url(#fc-spk-rim-rest);
}
.fc-person-photo.is-lit {
    position: absolute;
    inset: 0;
    filter: url(#fc-spk-rim-hot);
    /* not 0: a layer at nothing is not drawn until it is shown, and then the
       first hover waits on the picture going through the ring's blur (a
       100ms frame, measured). At a thousandth it is drawn ahead, and no
       screen can show it. */
    opacity: 0.001;
    transition: opacity 50ms ease;
    will-change: opacity;
    pointer-events: none;
}
/* The picture keeps its place and size (its content box is the person's box),
   with 8px of clear room round it on the sides and the top (padding, pulled
   back by the margins): Firefox draws the ring only within the picture's own
   box, so where a person comes within a ring's width of their picture's edge
   (the left one's hoodie) it was cut off straight there. Not at the bottom,
   where the ring is meant to be cut by the edge they stand on.
   Pointer tests read the picture inside the padding (assets/hero.js onInk,
   assets/spotlight-dots.js pictureBox). */
.fc-person-shot {
    display: block;
    box-sizing: content-box;
    padding: 8px 8px 0;
    margin: -8px -8px 0;
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: 50% 100%;
    filter: grayscale(1) contrast(1.06) brightness(1.02);
    user-select: none;
    -webkit-user-drag: none;
}
.fc-person-photo.is-lit .fc-person-shot { filter: contrast(1.06) brightness(1.02); }
.fc-person.is-hot .fc-person-photo.is-lit,
.fc-person:focus-visible .fc-person-photo.is-lit { opacity: 1; }
/* The hand only over the person, as over a speaker: a person lights only
   where the picture is (assets/hero.js), and the site-wide
   `html a[href] { cursor: pointer }` would otherwise show the hand over the
   air round them too. */
@media (hover: hover) {
    .fc-person, .fc-person * { cursor: inherit; }
    .fc-person.is-hot, .fc-person.is-hot * { cursor: var(--fc-cur-pointer, pointer); }
}
@media (prefers-reduced-motion: reduce) { .fc-person-photo.is-lit { transition: none; } }

@media (min-width: 1024px) {
    /* The buttons take the width they need and no more; the team all the
       rest (it was held to the right half, half its room left empty). */
    .fc-hero-low {
        flex: 1;
        display: grid;
        grid-template-columns: max-content minmax(0, 1fr);
        column-gap: 3rem;
        min-height: 0;
    }
    /* The buttons in the middle of the room the strips leave, as the eye
       measures it: as far below the last strip's edge as above the email —
       ink to ink. Their auto margins split the room evenly; the `gap` is only
       what the type and the strip's tilt leave over (measured: 3–12px from
       1280 to 2560 wide, ~0.4vw; it was 2rem, the buttons 20–29px nearer the
       strip than the email). The contact on the bottom line, level with the
       blue panel's 19th line. */
    .fc-hero-actions {
        gap: 0.4vw;
        padding: 0 0 3rem;
        justify-content: space-between;
    }
    .fc-hero-ctas { margin-block: auto; gap: 1.1rem; }
    .fc-hero-team-room { align-self: end; }
    .fc-hero-team {
        --fc-team-h: min(
            calc(100vh - var(--fc-bar-h, 40px) - var(--fc-stack) - 2.5rem),
            calc((100cqw - var(--fc-team-gaps, 0) * 2 * var(--fc-ring)) / var(--fc-team-a, 2.2))
        );
    }
}

/* ── A button with nowhere to go, on a screen with no pointer ────────────────
   Both labels are in the markup. On anything that can hover, the default shows
   and hover-scramble.js glitches it into the hover text. On a touch screen a
   TAP does that, and a second tap puts it back (assets/hero.js). */
.fc-cta-touch { display: none; }
@media (hover: none) {
    .fc-cta-linkless.is-alt .fc-cta-text > span:first-child { display: none; }
    .fc-cta-linkless.is-alt .fc-cta-touch { display: inline; }
}

/* The email and the socials: accent on hover. Written out rather than left to
   a `hover:text-accent` utility: fc.css has an unlayered `a { color: inherit }`
   that beats a layered Tailwind utility. */
.fc-hero-contact a:hover,
.fc-hero-contact a:focus-visible {
    color: var(--color-accent, #0033FF);
}
</style>
