<?php
/**
 * Footer — three bilingual columns. Each: title, an optional paragraph
 * (rendered only when non-empty), and a list of links.
 */
if (!defined('ABSPATH')) {
    exit;
}

$section = $args['section'] ?? [];
$data    = fc_section_data($section);

$strip_arrow = static function (string $s): string {
    return (string) preg_replace('/[\s→>]+$/u', '', $s);
};

$columns = [];
foreach ([1, 2, 3] as $col) {
    $columns[] = [
        'title' => fc_bi($data, "col{$col}_title"),
        'body'  => fc_bi($data, "col{$col}_body"),
        'links' => (array) ($data["col{$col}_links"] ?? []),
    ];
}
?>
<!-- fc-section-dots marks the footer as transparent so the global wave
     canvas (assets/wave-bg.js) shows through it. The footer doesn't go
     through fc_section_open(), so no default bg-paper class is added — the
     marker is purely a label for grep / consistency with the other dots
     sections (speakers, news, sponsors). -->
<footer class="fc-section-dots border-t border-border">
    <?php /* Full width, after the sidebar's column (front-page.php), and centred:
             the columns that have something in them stand side by side as one
             group in the middle of the page, each centred on itself — on a phone
             one under another — over the licence line, centred too. */ ?>
    <div class="fc-foot-cols px-4 md:px-8 py-16">
        <?php foreach ($columns as $c) :
            $ctitle = $c['title'];
            $cbody  = $c['body'];
            $clinks = $c['links'];
            $has_body = ($cbody['en'] !== '' || $cbody['el'] !== '');
            if ($ctitle['el'] === '' && $ctitle['en'] === '' && !$has_body && empty($clinks)) continue;
            ?>
            <div class="fc-foot-col">
                <?php if ($ctitle['el'] !== '' || $ctitle['en'] !== '') : ?>
                    <div class="fc-label text-ink-muted mb-3">
                        <?php echo fc_bi_inline($ctitle['el'], $ctitle['en']); ?>
                    </div>
                <?php endif; ?>

                <?php if ($has_body) : $cbody_text = fc_one($cbody); ?>
                    <div class="fc-copy text-sm leading-relaxed space-y-2 mb-4">
                        <div><?php echo wp_kses_post(fc_format_block($cbody_text)); ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($clinks)) : ?>
                    <ul class="fc-foot-links text-sm leading-relaxed">
                        <?php foreach ($clinks as $link) :
                            if (!is_array($link)) continue;
                            // Footer links carry no arrow at all. Drop one typed
                            // into the dashboard too, or it would still show.
                            $label = array_map($strip_arrow, fc_bi($link, 'label'));
                            $hover = array_map($strip_arrow, fc_bi($link, 'hover_label'));
                            $url   = (string) ($link['url'] ?? '');
                            if ($label['el'] === '' && $label['en'] === '') continue;

                            // Active language only. Hover label (if any) scrambles
                            // in over the default on mouseenter (assets/hover-scramble.js).
                            $default = fc_one($label);
                            $alt = fc_one($hover);
                            $has_hover = ($hover['en'] !== '' || $hover['el'] !== '');
                            ?>
                            <li>
                                <?php if ($url !== '') : ?>
                                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noreferrer"
                                       class="no-underline hover:text-accent"
                                       <?php if ($has_hover) echo 'data-fc-hover-link'; ?>>
                                        <?php if ($has_hover) : ?>
                                            <span data-fc-hover-default="<?php echo esc_attr($default); ?>" data-fc-hover-alt="<?php echo esc_attr($alt); ?>"><?php echo esc_html($default); ?></span>
                                        <?php else : ?>
                                            <?php echo fc_bi_inline($label['el'], $label['en']); ?>
                                        <?php endif; ?>
                                    </a>
                                <?php else : ?>
                                    <span><?php echo fc_bi_inline($label['el'], $label['en']); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    /* THE LICENCE LINE (FOSSCOMM → Footer → Licence line): who owns the work
       and what it may be used under, centred along the foot of the page — the
       top bar's mirror: the same height, the same 1px line (on its top edge
       here), the same mono capitals, the parts one run separated by `//`.
       Each part may be a link. On a phone the parts stand one under another,
       centred, with no separators. */
    $licence = [];
    foreach (fc_footer_licence_items($data) as $item) {
        if (!is_array($item)) continue;
        $text = fc_one(fc_bi($item, 'label'));
        if ($text === '') continue;
        $licence[] = ['text' => $text, 'url' => (string) ($item['url'] ?? '')];
    }
    if ($licence) : ?>
        <div class="fc-licence border-t border-border">
            <p class="fc-licence-line fc-label text-ink-muted">
                <?php foreach ($licence as $i => $part) :
                    if ($i > 0) : ?><span class="fc-licence-sep" aria-hidden="true"> // </span><?php endif;
                    ?><span class="fc-licence-part"><?php if ($part['url'] !== '') : ?><a href="<?php echo esc_url($part['url']); ?>" target="_blank" rel="noreferrer license" class="no-underline hover:text-accent"><?php echo esc_html($part['text']); ?></a><?php else : echo esc_html($part['text']); endif; ?></span><?php
                endforeach; ?>
            </p>
        </div>
    <?php endif; ?>
</footer>
