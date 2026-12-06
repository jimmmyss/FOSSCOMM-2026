<?php
/**
 * Single news article — rendered when /news/<slug>/ resolves to a row in
 * the fc_news option (see inc/news.php).
 *
 * The Code of Conduct's page, word for word in form: the way back, the title in
 * the sections' heading face, the article, and its source link if it has one.
 * No picture — that is the card's, on the landing page — and no date. The text
 * sits on a white panel; under it, the rest of the screen is the dot field with
 * the cursor's highlight on it (.fc-page-rest, data-fc-spotlight).
 *
 * The row arrives via $args['row']: { title_*, body_*, url, … }.
 */
if (!defined('ABSPATH')) {
    exit;
}

$row   = is_array($args['row'] ?? null) ? $args['row'] : [];
$title = fc_bi($row, 'title');
$body  = fc_bi($row, 'body');
$url   = (string) ($row['url']   ?? '');
?>
<!-- Outer wrapper carries min-h-screen so the page still has full viewport
     height on short articles. The <section> inside is what the sidebar nav and
     the mascot's section reactions both read to decide which section you are
     in (assets/section-nav.js and assets/mascot/js/sections.js, same 0.35
     viewport trigger), so keep it wrapping the real content. -->
<div class="min-h-screen fc-page">
<section class="bg-paper border-t border-b border-border">
    <div class="max-w-[1200px] mx-auto px-4 md:px-8 py-24 md:py-32">
        <div class="fc-label text-ink-muted mb-6 flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <?php // fc_back_link() drops the "←" the string carries and draws its own mark. ?>
            <?php fc_back_link(home_url('/#news'), fc_t('news_back')); ?>
        </div>

        <?php $title_text = fc_one($title); $body_text = fc_one($body); ?>
        <?php if ($title_text !== '') : ?>
            <?php /* The sections' heading — .fc-section-heading in
                     assets/site.css, as the Manifesto's title is. Its own bottom
                     margin is the gap to the article. */ ?>
            <h1 class="fc-section-heading">
                <?php echo fc_format($title_text); ?>
            </h1>
        <?php endif; ?>

        <?php if ($body_text !== '') : ?>
            <div class="fc-copy text-lg leading-relaxed max-w-3xl">
                <div class="space-y-3">
                    <?php echo wp_kses_post(fc_format_block($body_text)); ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($url !== '') : ?>
            <p class="mt-12">
                <a href="<?php echo esc_url($url); ?>"
                   target="_blank" rel="noreferrer"
                   class="fc-btn fc-btn-size accent-link text-ink inline-flex items-baseline gap-2">
                    <span><?php echo esc_html(fc_t('external_source')); ?></span>
                    <span class="fc-arrow" aria-hidden="true">&gt;</span>
                </a>
            </p>
        <?php endif; ?>
    </div>
</section>
<div class="fc-page-rest" data-fc-spotlight="paper" aria-hidden="true"></div>
</div>
