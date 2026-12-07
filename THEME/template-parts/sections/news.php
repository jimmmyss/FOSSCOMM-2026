<?php
/**
 * News — the articles, as a row of cards. Edited in FOSSCOMM → Articles, in
 * the order set there.
 *
 * THE ROW never moves on its own and never loops — no carousel. Where every card
 * fits, they stand centred, as the communities' row does when it is still.
 * Where they do not, the row starts at the section's left edge and runs off the
 * right, a strip the hand moves along that stops at both ends: dragged with a
 * mouse (a flick glides), swiped, scrolled on a trackpad (assets/news-row.js).
 * It bleeds to the section's edges, as the communities' row does.
 *
 * THE DOTS above it, one per article, are always there. A dot fills as its
 * article comes into view, so they read as how much of the row has been seen.
 *
 * A CARD, top to bottom:
 *   the PICTURE  an SVG or an image, in the square a community's logo has
 *                (45% of a column the communities' width), fitted inside it.
 *                A second picture shows inside the cursor's highlight, as a
 *                community's second logo does (data-fc-in-src,
 *                assets/spotlight-dots.js);
 *   the TITLE    the Home buttons' face with their ">" in Qaroxe; the ">" goes
 *                to the house orange under the pointer, and a title given a
 *                hover text scrambles into it (assets/hover-scramble.js);
 *   the TEXT     the article's opening, cut at a few lines with "…".
 * The whole card is the link to the article's page (template-parts/news-single.php).
 *
 * The cursor is the communities': an open hand over the row where there is more
 * of it than the screen, the pointer over an article's title, text or picture,
 * the closed hand while it is held.
 */
if (!defined('ABSPATH')) {
    exit;
}

$section = $args['section'] ?? [];

$cards = [];
foreach (fc_news_rows() as $i => $row) {
    $title = fc_one(fc_bi($row, 'title'));
    if ($title !== '') $cards[$i] = $row + ['_title' => $title];
}

$meta = fc_section_meta('news', [
    'title_el' => 'Νέα και ανακοινώσεις.',
    'title_en' => 'News & announcements.',
]);
fc_section_open($section, array_merge($meta, [
    // The row runs to the section's edges: fc-section-bleed lifts the column's
    // cap, and assets/site.css hands it back to everything that is not the row.
    'class'       => 'fc-section-dots' . ($cards ? ' fc-section-bleed' : ''),
    // The Manifesto's title exactly — the shared section-heading face and size
    // (assets/site.css). *Marked* runs still go through fc_format().
    'title_class' => 'fc-section-heading',
]));
?>
    <?php if (!$cards) : ?>
        <?php fc_render_tba('news'); ?>
    <?php else : ?>
        <div class="fc-news-row" data-fc-news>
            <div class="fc-news-dots" aria-hidden="true">
                <?php for ($d = 0; $d < count($cards); $d++) : ?>
                    <span class="fc-news-dot" style="--fc-dot-i: <?php echo (int) $d; ?>;"><span class="fc-news-dot-fill"></span></span>
                <?php endfor; ?>
            </div>
            <div class="fc-news-viewport" data-fc-news-viewport>
                <ul class="fc-news-rail" data-fc-news-rail>
                    <?php $n = 0; foreach ($cards as $i => $row) :
                        $title = $row['_title'];
                        $hover = fc_one(fc_bi($row, 'hover'));
                        $text  = fc_one(fc_bi($row, 'body'));
                        $photo = (string) ($row['photo'] ?? '');
                        $in    = (string) ($row['photo_alt'] ?? '');
                        $arrow = '<span class="fc-arrow" aria-hidden="true">&gt;</span>';
                        ?>
                        <li class="fc-news">
                            <a class="fc-news-card" href="<?php echo esc_url(fc_news_permalink($i)); ?>" draggable="false"<?php if ($hover !== '') echo ' data-fc-hover-link'; ?>>
                                <?php if ($photo !== '') :
                                    $img    = fc_media_img_attrs($photo);
                                    $in_img = $in !== '' ? fc_media_img_attrs($in) : null;
                                    // The picture is 45% of a column of at most 290px.
                                    $sizes  = '(max-width: 1147px) 88px, (max-width: 1705px) 7.65vw, 131px';
                                    ?>
                                    <span class="fc-news-media<?php if ($in_img) echo ' fc-logo-in'; ?>">
                                        <img class="fc-news-img"
                                             src="<?php echo esc_url($img['src']); ?>"
                                             <?php if ($img['srcset'] !== '') : ?>srcset="<?php echo esc_attr($img['srcset']); ?>"<?php endif; ?>
                                             <?php if ($img['srcset'] !== '' || ($in_img && $in_img['srcset'] !== '')) : ?>sizes="<?php echo esc_attr($sizes); ?>"<?php endif; ?>
                                             <?php if ($in_img) : ?>
                                             data-fc-in-src="<?php echo esc_url($in_img['src']); ?>"
                                             <?php if ($in_img['srcset'] !== '') : ?>data-fc-in-srcset="<?php echo esc_attr($in_img['srcset']); ?>"<?php endif; ?>
                                             <?php endif; ?>
                                             alt="" draggable="false" decoding="async"
                                             loading="eager">
                                    </span>
                                <?php endif; ?>

                                <h3 class="fc-news-title fc-btn">
                                    <?php if ($hover !== '') :
                                        /* The Home buttons' way of hovering into
                                           another text without moving anything:
                                           both texts laid in one cell, hidden, so
                                           the title takes the room of the longer,
                                           and the live one drawn over them. The
                                           ">" rides with the live words, beside
                                           the scrambled span — never in it, since
                                           the scramble rewrites its text. */ ?>
                                        <span class="fc-news-stack">
                                            <span class="fc-news-live"><span data-fc-hover-default="<?php echo esc_attr($title); ?>" data-fc-hover-alt="<?php echo esc_attr($hover); ?>"><?php echo fc_format($title); ?></span> <?php echo $arrow; ?></span>
                                            <span class="fc-news-ghost" aria-hidden="true"><?php echo fc_format($title); ?> <?php echo $arrow; ?></span>
                                            <span class="fc-news-ghost" aria-hidden="true"><?php echo fc_format($hover); ?> <?php echo $arrow; ?></span>
                                        </span>
                                    <?php else : ?>
                                        <span><?php echo fc_format($title); ?></span> <?php echo $arrow; ?>
                                    <?php endif; ?>
                                </h3>

                                <?php if ($text !== '') : ?>
                                    <div class="fc-news-text fc-copy"><p><?php echo fc_news_excerpt($text); ?></p></div>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php $n++; endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
<?php
fc_section_close();
?>
<style>
/* ── The row ────────────────────────────────────────────────────────────────
   The communities' measures: their column, so a picture is a logo's size; their
   bleed — the wrapper's padding cancelled, the row as wide as the section — and
   their card's air, 5px a side on a phone and 12px from 1024, which is all that
   stands between the first card and the section's left edge once the row is
   wider than the screen. */
.fc-news-row {
    --fc-news-col: max(160px, clamp(195px, 17vw, 290px));
    --fc-news-pad: 5px;
    position: relative;
    margin-inline: -1rem;
    margin-top: 32px;
}
@media (min-width: 768px) {
    .fc-news-row { margin-inline: -2rem; margin-top: 64px; }
}
@media (min-width: 1024px) { .fc-news-row { --fc-news-pad: 12px; } }

/* ── The dots — the communities' exactly, and always shown ──────────────── */
.fc-news-dots {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    align-items: center;
    gap: 7px;
    margin: 0 0 clamp(1rem, 2vw, 1.5rem);
    padding-inline: var(--fc-news-pad);
}
.fc-news-dot {
    position: relative;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    overflow: hidden;
    background: #DDDDDA;
}
/* How much of the row has been seen: --fc-belt-p is how many articles are in
   view counting from the first, written by assets/news-row.js as the row moves. */
.fc-news-dot-fill {
    position: absolute;
    inset: 0 auto 0 0;
    width: clamp(0%, calc((var(--fc-belt-p, 0) - var(--fc-dot-i, 0)) * 100%), 100%);
    background: var(--color-accent, #0033FF);
}

/* ── The strip ──────────────────────────────────────────────────────────────
   A sideways scroller with no scrollbar: a finger and a trackpad move it
   natively, a mouse drags it (assets/news-row.js).

   CENTRED UNTIL IT DOES NOT FIT, with no script deciding it: the rail is at
   least the width of the screen and otherwise as wide as its cards. While they
   fit, it is the screen's width and centres them; once they do not, it is wider
   than the screen, there is nothing left to centre, and it simply starts at the
   left — the padding after the last card part of what scrolls. */
.fc-news-viewport {
    overflow-x: auto;
    overflow-y: hidden;
    overscroll-behavior-x: contain;
    scrollbar-width: none;
    user-select: none;
    -webkit-user-select: none;
}
.fc-news-viewport::-webkit-scrollbar { display: none; }
.fc-news-rail {
    display: flex;
    justify-content: center;
    align-items: flex-start;
    gap: clamp(1.5rem, 3vw, 3rem);
    width: max-content;
    min-width: 100%;
    box-sizing: border-box;
    margin: 0;
    padding: 0 var(--fc-news-pad) 4px;
    list-style: none;
}
.fc-news { flex: 0 0 var(--fc-news-col); width: var(--fc-news-col); margin: 0; }
.fc-news-card {
    display: flex;
    flex-direction: column;
    color: var(--color-ink, #0A0A0A);
    text-decoration: none;
    -webkit-user-drag: none;
}

/* The picture: the square a community's logo has, 45% of the column, fitted
   inside it whatever its shape, in its own colours — centred in the card, as a
   community's logo is in its box. */
.fc-news-media {
    display: block;
    width: 45%;
    margin: 0 auto 22px;
}
.fc-news-img {
    display: block;
    width: 100%;
    aspect-ratio: 1 / 1;
    height: auto;
    object-fit: contain;
    -webkit-user-drag: none;
}

/* The title: the Home buttons' face (.fc-btn in assets/site.css) at their size
   on a phone, with their ">". As wide as its words, so pointing "at the title"
   means pointing at the words. */
.fc-news-title.fc-news-title {
    width: fit-content;
    max-width: 100%;
    margin: 0;
    font-size: var(--fc-title-size-sm, 24px);
    line-height: 1;
    overflow-wrap: anywhere;
}
.fc-news-stack { position: relative; display: inline-grid; }
.fc-news-stack > .fc-news-ghost { grid-area: 1 / 1; visibility: hidden; }
.fc-news-stack > .fc-news-live { position: absolute; inset: 0; }

/* The text: the article's opening, as many lines as fit four, then "…". */
.fc-news-text { margin-top: 14px; }
.fc-news-text p {
    margin: 0;
    font-size: 15px;
    line-height: 1.5;
    display: -webkit-box;
    -webkit-line-clamp: 4;
    line-clamp: 4;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* ── Lit, and the cursors — the communities' behaviour exactly ──────────────
   assets/news-row.js decides what the pointer is ON: a title, a text, or an
   opaque pixel of a picture. Only then is the card .is-hot (its ">" goes
   orange), the row .is-holding, and the cursor the pointer. Over the air
   between, the row is a thing to take hold of — and a click anywhere on a card
   still opens it, the whole card being the link. */
.fc-news-row .fc-news-card:hover .fc-arrow.fc-arrow { color: var(--color-accent, #0033FF); }
.fc-news-row .fc-news-card.is-hot .fc-arrow.fc-arrow { color: var(--fc-accent-hot, #EE8101); }
@media (hover: hover) {
    .fc-news-row.is-draggable  { cursor: var(--fc-cur-grab, grab); }
    .fc-news-row.is-dragging   { cursor: var(--fc-cur-grabbing, grabbing); }
    .fc-news-row .fc-news,
    .fc-news-row .fc-news *    { cursor: inherit; }
    /* on the lit card, not the row: a row-wide change restyled all of it */
    .fc-news-row:not(.is-dragging) .fc-news-card.is-hot,
    .fc-news-row:not(.is-dragging) .fc-news-card.is-hot * { cursor: var(--fc-cur-pointer, pointer); }
}
</style>
