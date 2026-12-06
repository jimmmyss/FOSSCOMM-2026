<?php
/**
 * News articles — each row of the `fc_news` option, opened at its own address
 * (/news/<slug>/) by a rewrite rule and a virtual page.
 *
 * A row, as FOSSCOMM → Articles writes it (inc/admin/pages/news.php):
 *   id         stable, for the dashboard to find the row by
 *   slug       its address. Set once, from the title, and kept: renaming an
 *              article does not move it. A row without one (written before the
 *              field existed) takes its address from its title, as it always did
 *   photo      the picture on its card — an SVG or an image
 *   photo_alt  optional: the picture inside the cursor's highlight
 *   title_*    its title; hover_* the title's hover text, as the Home buttons
 *              have (optional)
 *   body_*, url — the article itself, a source link
 * No date: the order of the list is the order on the site.
 *
 * No custom post type, no DB tables — just an option, a rewrite rule and a
 * template-part. Falls back to a 404 cleanly when the slug is unknown.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** The articles, in their order, as a plain list. */
function fc_news_rows(): array {
    $rows = get_option('fc_news', []);
    return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
}

/** A row's address before it is made unique: its own slug, else its title's. */
function fc_news_base_slug(array $row, int $index): string {
    $slug = sanitize_title((string) ($row['slug'] ?? ''));
    if ($slug === '') {
        $title = (string) ($row['title_en'] ?? '');
        if ($title === '') $title = (string) ($row['title_el'] ?? '');
        $slug = sanitize_title($title);
    }
    return $slug !== '' ? $slug : 'article-' . ($index + 1);
}

/**
 * Every row's address, made unique by appending -2, -3, … when two collide.
 * Returns [ slug => row_index ].
 */
function fc_news_slug_map(): array {
    $out = [];
    foreach (fc_news_rows() as $i => $row) {
        $base = fc_news_base_slug($row, $i);
        $slug = $base;
        $n    = 2;
        while (isset($out[$slug])) {
            $slug = $base . '-' . $n;
            $n++;
        }
        $out[$slug] = $i;
    }
    return $out;
}

/** Look up a single news row by slug, or null if not found. */
function fc_news_find_by_slug(string $slug): ?array {
    $map = fc_news_slug_map();
    if (!isset($map[$slug])) return null;
    return fc_news_rows()[$map[$slug]] ?? null;
}

/** The address of the article at $index in the list. */
function fc_news_permalink(int $index): string {
    $slug = array_search($index, fc_news_slug_map(), true);
    return $slug === false ? home_url('/news/') : home_url('/news/' . $slug . '/');
}

/** The address of a row, found by the row itself. */
function fc_news_permalink_for_row(array $row): string {
    $index = array_search($row, fc_news_rows(), true);
    return $index === false ? home_url('/news/') : fc_news_permalink((int) $index);
}

/**
 * A card's lines of an article: the text in one run, its links reduced to their
 * words — the card is itself a link, and a link cannot hold another. *Accent*
 * and %fine% still work. The card's stylesheet cuts it to a few lines with an
 * ellipsis.
 */
function fc_news_excerpt(string $text): string {
    $text = (string) preg_replace('/\[([^\]]+)\]\([^)\s]*\)/u', '$1', $text);
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return fc_format_styles($text);
}

add_action('init', 'fc_news_register_rewrite');
function fc_news_register_rewrite() {
    add_rewrite_tag('%fc_news_slug%', '([^&/]+)');
    add_rewrite_rule('^news/([^/]+)/?$', 'index.php?fc_news_slug=$matches[1]', 'top');
}

add_filter('query_vars', 'fc_news_query_vars');
function fc_news_query_vars($vars) {
    $vars[] = 'fc_news_slug';
    return $vars;
}

// Flush rewrite rules whenever the news option changes so newly added articles
// get reachable URLs without the editor having to visit Settings → Permalinks.
add_action('update_option_fc_news', 'fc_news_flush_rewrites_soft', 10, 0);
add_action('add_option_fc_news',    'fc_news_flush_rewrites_soft', 10, 0);
function fc_news_flush_rewrites_soft() {
    flush_rewrite_rules(false);
}

// Theme activation: register the rewrite + flush.
add_action('after_switch_theme', 'fc_news_flush_on_activate');
function fc_news_flush_on_activate() {
    fc_news_register_rewrite();
    flush_rewrite_rules(false);
}

// One-shot flush so installs that received this update via file copy (not a
// fresh theme activation) still pick up the /news/<slug>/ route. Idempotent —
// the marker option is set after the first flush and is never re-flushed by
// this hook again. Real edits still trigger fc_news_flush_rewrites_soft().
add_action('init', 'fc_news_initial_flush_once', 99);
function fc_news_initial_flush_once() {
    if (get_option('fc_news_rewrite_v1') === '1') return;
    flush_rewrite_rules(false);
    update_option('fc_news_rewrite_v1', '1', true);
}

// Render the virtual single-article page when /news/<slug>/ is hit.
add_action('template_redirect', 'fc_news_maybe_render_single');
function fc_news_maybe_render_single() {
    $slug = get_query_var('fc_news_slug');
    if (!$slug) return;
    $row = fc_news_find_by_slug((string) $slug);
    if (!$row) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        return;
    }
    status_header(200);
    get_header();
    echo '<main class="lg:pl-[200px]">';
    get_template_part('template-parts/news-single', null, ['row' => $row, 'slug' => (string) $slug]);
    echo '</main>';
    get_footer();
    exit;
}
