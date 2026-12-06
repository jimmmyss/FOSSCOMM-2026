<?php
/**
 * The programme at its own address — /schedule/ (routed by inc/schedule.php).
 *
 * The landing page's Schedule section, whole and unchanged — the days, the hour
 * bar, the rooms, the sessions and their details cards, the line at the current
 * minute — under the way back home and a heading, as /speakers/ and
 * /communities/ have. Nothing here to edit of its own: it is the same programme
 * (FOSSCOMM → Schedule), and its heading is the section's name (FOSSCOMM →
 * Sections).
 *
 * White panels, as the section is on the landing page; under them, the rest of
 * the screen is the dot field with the cursor's highlight on it (.fc-page-rest).
 */
if (!defined('ABSPATH')) {
    exit;
}

$section = array_merge(fc_section_def('schedule') ?: [], ['key' => 'schedule']);
$title   = fc_schedule_page_title();
?>
<!-- Outer wrapper carries min-h-screen so a short programme still fills the
     screen. The sections inside are what the sidebar nav and the mascot's
     section reactions read to decide which section you are in. -->
<div class="min-h-screen fc-page">
<section class="bg-paper border-t border-border">
    <div class="max-w-[1440px] mx-auto px-4 md:px-8 pt-24 md:pt-32 pb-2">
        <div class="fc-label text-ink-muted mb-6 flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <?php fc_back_link(home_url('/'), fc_t('back_home')); ?>
        </div>
        <h1 class="fc-section-heading"><?php echo fc_format($title); ?></h1>
    </div>
</section>
<?php get_template_part('template-parts/sections/schedule', null, ['section' => $section]); ?>
<div class="fc-page-rest" data-fc-spotlight="paper" aria-hidden="true"></div>
</div>
