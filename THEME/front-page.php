<?php
/**
 * The one and only public page.
 * Renders the status bar, the auto-built section navigation, then every active section in saved order.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<main>
<?php
// The hero renders full-bleed. Everything from the first non-hero section
// (Manifesto) down lives in a relative column (.fc-rest) that the sticky
// section-nav rail is anchored to — so the sidebar locks at the Manifesto
// section line and rides down to the footer's, the same position:sticky
// mechanism the venue editions panel uses (no scroll thresholds). The footer
// is full-bleed too, after the column: the sidebar ends at its line exactly
// as it starts at the hero's.
$fc_rest_open = false;
$fc_footer    = null;
foreach (fc_active_sections() as $section) {
    if (($section['key'] ?? '') === 'footer') { $fc_footer = $section; continue; }
    if (!$fc_rest_open && ($section['key'] ?? '') !== 'hero') {
        echo '<div class="fc-rest relative lg:pl-[200px]">';
        get_template_part('template-parts/partials/section-nav', null, ['sticky' => true]);
        $fc_rest_open = true;
    }
    fc_render_section($section);
}
if ($fc_rest_open) {
    echo '</div>';
}
if ($fc_footer) {
    fc_render_section($fc_footer);
}
?>
</main>
<?php
get_footer();
