<?php
/**
 * FOSSCOMM → Articles: the News section's articles, and the section's heading.
 *
 * Two views on one page:
 *   the LIST    every article as the card the landing page draws — picture,
 *               title with its ">", the opening lines — dragged into the order
 *               the site shows them in, opened to edit, deleted;
 *   the EDITOR  one article (&article=<id>, or &article=new): its picture and
 *               the picture inside the highlight, its title and the title's
 *               hover text, address, text and source link — with the card it
 *               makes beside it, as you type. Articles carry no date: the order
 *               set in the list is the order on the site.
 *
 * The articles are the rows of the `fc_news` option; inc/news.php reads them.
 * Each gets an `id` for this page and a `slug` for its address, set once and
 * kept, so renaming an article does not move it. Every change is posted, saved
 * and then redirected back (fc_admin_news_handle()), so a reload never posts a
 * change twice.
 */
if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'fc_admin_register_news', 20);
function fc_admin_register_news() {
    $hook = add_submenu_page(FC_ADMIN_SLUG, 'Articles', '— Articles', FC_ADMIN_CAP, 'fc_section_news', 'fc_admin_page_news');
    if ($hook) add_action('load-' . $hook, 'fc_admin_news_handle');
}

/** An article's fields, as fc_sanitize_repeater() cleans them. */
function fc_news_article_fields(): array {
    return [
        'id'        => ['type' => 'hidden'],
        'slug'      => ['type' => 'hidden'],
        'photo'     => ['type' => 'media'],
        'photo_alt' => ['type' => 'media'],
        'title'     => ['type' => 'bilingual'],
        'hover'     => ['type' => 'bilingual'],
        'body'      => ['type' => 'bilingual_textarea'],
        'url'       => ['type' => 'url'],
    ];
}

function fc_news_new_id(): string {
    return strtolower(wp_generate_password(8, false, false));
}

/**
 * The articles, each with an id and an address of its own. A row from before
 * these existed is given both here, once — its address the one it already had,
 * so nothing that links to it breaks.
 */
function fc_news_admin_rows(): array {
    $rows = fc_news_rows();
    $map  = array_flip(fc_news_slug_map());   // index => slug
    $missing = false;
    foreach ($rows as $i => &$r) {
        if ((string) ($r['id'] ?? '') === '') { $r['id'] = fc_news_new_id(); $missing = true; }
        if ((string) ($r['slug'] ?? '') === '') { $r['slug'] = (string) ($map[$i] ?? ''); $missing = true; }
    }
    unset($r);
    if ($missing) update_option('fc_news', $rows, false);
    return $rows;
}

function fc_news_index_of(array $rows, string $id): int {
    foreach ($rows as $i => $r) if ($id !== '' && (string) ($r['id'] ?? '') === $id) return $i;
    return -1;
}

/** Every change on the page: saved, then sent back to a page to look at. */
function fc_admin_news_handle() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['fc_news_action'])) return;
    if (!current_user_can(FC_ADMIN_CAP)) wp_die(__('Insufficient permissions.', 'fosscomm'));
    check_admin_referer('fc_news', 'fc_news_nonce');

    $post   = wp_unslash($_POST);
    $rows   = fc_news_admin_rows();
    $list   = admin_url('admin.php?page=fc_section_news');
    $to     = $list;

    switch ((string) $post['fc_news_action']) {
        case 'save':
            $id    = sanitize_key((string) ($post['fc_article_id'] ?? ''));
            $index = fc_news_index_of($rows, $id);
            $raw   = is_array($post['fc_article'] ?? null) ? $post['fc_article'] : [];
            $clean = fc_sanitize_repeater([$raw], fc_news_article_fields())[0] ?? [];
            $clean['id'] = $index >= 0 ? $id : fc_news_new_id();

            // The address: as typed; else the one it had; else from its title.
            // Never one another article already has.
            $slug = sanitize_title((string) ($raw['slug'] ?? ''));
            if ($slug === '' && $index >= 0) $slug = sanitize_title((string) ($rows[$index]['slug'] ?? ''));
            if ($slug === '') $slug = sanitize_title($clean['title_en'] !== '' ? $clean['title_en'] : $clean['title_el']);
            if ($slug === '') $slug = 'article';
            $taken = [];
            foreach ($rows as $j => $r) if ($j !== $index) $taken[(string) ($r['slug'] ?? '')] = true;
            $base = $slug;
            for ($n = 2; isset($taken[$slug]); $n++) $slug = $base . '-' . $n;
            $clean['slug'] = $slug;

            // A new article goes first: the newest is what a visitor sees first.
            if ($index >= 0) $rows[$index] = $clean; else array_unshift($rows, $clean);
            update_option('fc_news', array_values($rows), false);
            $to = !empty($post['fc_news_back'])
                ? add_query_arg('msg', 'saved', $list)
                : add_query_arg(['article' => $clean['id'], 'msg' => 'saved'], $list);
            break;

        case 'delete':
            $id = sanitize_key((string) ($post['fc_article_id'] ?? ''));
            $rows = array_values(array_filter($rows, static function ($r) use ($id) { return (string) ($r['id'] ?? '') !== $id; }));
            update_option('fc_news', $rows, false);
            $to = add_query_arg('msg', 'deleted', $list);
            break;

        case 'order':
            $order = array_map('sanitize_key', array_map('strval', (array) ($post['order'] ?? [])));
            $pos   = array_flip($order);
            usort($rows, static function ($a, $b) use ($pos) {
                return ($pos[(string) ($a['id'] ?? '')] ?? PHP_INT_MAX) <=> ($pos[(string) ($b['id'] ?? '')] ?? PHP_INT_MAX);
            });
            update_option('fc_news', array_values($rows), false);
            $to = add_query_arg('msg', 'ordered', $list);
            break;

        case 'heading':
            fc_section_meta_save('news', $post);
            $to = add_query_arg('msg', 'heading', $list);
            break;
    }
    wp_safe_redirect($to);
    exit;
}

/** One article as the landing page draws its card — for the list and the editor's preview. */
function fc_admin_news_card(array $row, bool $preview = false): void {
    $title = trim((string) ($row['title_en'] ?? '')) ?: trim((string) ($row['title_el'] ?? ''));
    $text  = trim((string) ($row['body_en'] ?? '')) ?: trim((string) ($row['body_el'] ?? ''));
    $photo = (string) ($row['photo'] ?? '');
    ?>
    <span class="fca-pic"<?php if ($preview) echo ' data-fca-pic'; ?>>
        <?php if ($photo !== '') : ?><img src="<?php echo esc_url($photo); ?>" alt=""><?php endif; ?>
    </span>
    <span class="fca-title"><span<?php if ($preview) echo ' data-fca-title'; ?>><?php echo esc_html($title !== '' ? $title : '(no title)'); ?></span> <span class="fca-arrow" aria-hidden="true">&gt;</span></span>
    <span class="fca-text"<?php if ($preview) echo ' data-fca-text'; ?>><?php echo esc_html((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/\[([^\]]+)\]\([^)\s]*\)/u', '$1', $text))); ?></span>
    <?php
}

function fc_admin_page_news() {
    if (!current_user_can(FC_ADMIN_CAP)) {
        wp_die(__('Insufficient permissions.', 'fosscomm'));
    }
    $rows = fc_news_admin_rows();
    $edit = isset($_GET['article']) ? sanitize_key(wp_unslash((string) $_GET['article'])) : '';
    $msg  = isset($_GET['msg']) ? sanitize_key(wp_unslash((string) $_GET['msg'])) : '';
    $messages = [
        'saved'   => 'Article saved.',
        'deleted' => 'Article deleted.',
        'ordered' => 'Order saved — the site shows the articles in this order.',
        'heading' => 'Section heading saved.',
    ];
    ?>
    <div class="wrap fc-wrap fca">
        <?php if (isset($messages[$msg])) : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html($messages[$msg]); ?></p></div>
        <?php endif; ?>
        <?php
        if ($edit !== '') fc_admin_news_editor($rows, $edit);
        else fc_admin_news_list($rows);
        ?>
        <form method="post" id="fca-delete-form" hidden>
            <?php wp_nonce_field('fc_news', 'fc_news_nonce'); ?>
            <input type="hidden" name="fc_news_action" value="delete">
            <input type="hidden" name="fc_article_id" value="">
        </form>
    </div>
    <?php
    fc_admin_news_assets();
}

function fc_admin_news_list(array $rows): void {
    $new = admin_url('admin.php?page=fc_section_news&article=new');
    ?>
    <h1 class="wp-heading-inline">FOSSCOMM — Articles</h1>
    <a href="<?php echo esc_url($new); ?>" class="page-title-action">+ New article</a>
    <hr class="wp-header-end">
    <div class="fc-callout">
        The News section's articles, each drawn as its card on the landing page. Click one to edit it;
        drag <strong>⋮⋮</strong> to change the order — the first here is the first on the site. Each article
        has its own page at <code>/news/…/</code>.
    </div>

    <?php if (!$rows) : ?>
        <p class="fca-empty">No articles yet. <a href="<?php echo esc_url($new); ?>">Write the first one</a>.
            Until there is one, the section shows its line from FOSSCOMM → TBA Text.</p>
    <?php else : ?>
        <form method="post" id="fca-order">
            <?php wp_nonce_field('fc_news', 'fc_news_nonce'); ?>
            <input type="hidden" name="fc_news_action" value="order">
            <ul class="fca-list" data-fca-sortable>
                <?php foreach ($rows as $i => $r) :
                    $id    = (string) $r['id'];
                    $edit  = admin_url('admin.php?page=fc_section_news&article=' . rawurlencode($id));
                    $title = trim((string) ($r['title_en'] ?? '')) ?: trim((string) ($r['title_el'] ?? ''));
                    ?>
                    <li class="fca-item">
                        <input type="hidden" name="order[]" value="<?php echo esc_attr($id); ?>">
                        <span class="fca-handle" title="Drag to reorder">⋮⋮</span>
                        <a class="fca-card" href="<?php echo esc_url($edit); ?>"><?php fc_admin_news_card($r); ?></a>
                        <span class="fca-meta"><?php echo esc_html(sprintf('%02d', $i + 1)); ?> · /news/<?php echo esc_html((string) $r['slug']); ?>/</span>
                        <span class="fca-actions">
                            <a href="<?php echo esc_url($edit); ?>">Edit</a>
                            <?php if ($title !== '') : ?>
                                <a href="<?php echo esc_url(fc_news_permalink($i)); ?>" target="_blank" rel="noopener">View</a>
                            <?php endif; ?>
                            <button type="button" class="button-link fca-delete" data-fca-delete="<?php echo esc_attr($id); ?>" data-fca-name="<?php echo esc_attr($title); ?>">Delete</button>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="fca-orderbar" data-fca-orderbar hidden>
                <button type="submit" class="button button-primary">Save the new order</button>
                <span>The site shows the articles in this order.</span>
            </p>
        </form>
    <?php endif; ?>

    <details class="fca-heading">
        <summary>Section heading on the landing page</summary>
        <form method="post">
            <?php wp_nonce_field('fc_news', 'fc_news_nonce'); ?>
            <input type="hidden" name="fc_news_action" value="heading">
            <?php fc_section_meta_render('news', ['title_el' => 'Νέα και ανακοινώσεις.', 'title_en' => 'News & announcements.']); ?>
            <p><button type="submit" class="button button-primary">Save heading</button></p>
        </form>
    </details>
    <?php
}

function fc_admin_news_editor(array $rows, string $edit): void {
    $list   = admin_url('admin.php?page=fc_section_news');
    $is_new = $edit === 'new';
    $index  = $is_new ? -1 : fc_news_index_of($rows, $edit);
    if (!$is_new && $index < 0) {
        echo '<h1>Article not found</h1><p><a href="' . esc_url($list) . '">← All articles</a></p>';
        return;
    }
    $row = $is_new ? [] : $rows[$index];
    $has_title = trim((string) ($row['title_en'] ?? '')) !== '' || trim((string) ($row['title_el'] ?? '')) !== '';
    ?>
    <p class="fca-back"><a href="<?php echo esc_url($list); ?>">← All articles</a></p>
    <h1><?php echo $is_new ? 'New article' : 'Edit article'; ?></h1>

    <form method="post" class="fca-editor">
        <?php wp_nonce_field('fc_news', 'fc_news_nonce'); ?>
        <input type="hidden" name="fc_news_action" value="save">
        <input type="hidden" name="fc_article_id" value="<?php echo esc_attr($is_new ? '' : (string) $row['id']); ?>">

        <div class="fca-cols">
            <div class="fca-main">
                <div class="fca-two">
                    <?php
                    fc_media_field('photo', $row, [
                        'label'       => 'Picture',
                        'help'        => 'An SVG or an image, on top of the card — in the square a community\'s logo has. Transparent backgrounds work best.',
                        'full'        => true,
                        'name_prefix' => 'fc_article',
                    ]);
                    fc_media_field('photo_alt', $row, [
                        'label'       => 'Picture inside the highlight (optional)',
                        'help'        => 'Shown in place of the picture wherever the cursor\'s blue highlight passes over it — e.g. a white version. Same canvas as the picture, since it is laid exactly over it.',
                        'full'        => true,
                        'name_prefix' => 'fc_article',
                    ]);
                    ?>
                </div>

                <?php
                fc_bilingual_field('title', $row, [
                    'label'       => 'Title',
                    'type'        => 'text',
                    'name_prefix' => 'fc_article',
                ]);
                fc_bilingual_field('hover', $row, [
                    'label'       => 'Title on hover (optional)',
                    'type'        => 'text',
                    'name_prefix' => 'fc_article',
                    'help'        => 'As the Home buttons do: under the pointer the title scrambles into this, and back. Left empty, only the ">" changes colour.',
                ]);
                ?>

                <div class="fc-field">
                    <label for="fca-slug">Address</label>
                    <span class="fca-slug">/news/<input type="text" id="fca-slug" name="fc_article[slug]" value="<?php echo esc_attr((string) ($row['slug'] ?? '')); ?>" placeholder="from the title">/</span>
                </div>

                <?php
                fc_bilingual_field('body', $row, [
                    'label'       => 'Article',
                    'type'        => 'textarea',
                    'rows'        => 18,
                    'name_prefix' => 'fc_article',
                    'help'        => 'An empty line starts a new paragraph. *word* is set in the accent colour, [words](https://…) is a link. The card shows the opening lines and cuts the rest with "…"; the article\'s page shows it all.',
                ]);
                ?>

                <div class="fc-field">
                    <label for="fca-url">Source link (optional)</label>
                    <input type="url" id="fca-url" name="fc_article[url]" value="<?php echo esc_attr((string) ($row['url'] ?? '')); ?>" placeholder="https://…">
                    <p class="description">Shown at the end of the article as a button to the original.</p>
                </div>
            </div>

            <aside class="fca-side">
                <p class="fca-side-label">On the landing page</p>
                <div class="fca-card is-preview"><?php fc_admin_news_card($row, true); ?></div>
                <p class="fca-buttons">
                    <button type="submit" class="button button-primary">Save</button>
                    <button type="submit" class="button" name="fc_news_back" value="1">Save and back to all</button>
                </p>
                <?php if (!$is_new) : ?>
                    <p class="fca-buttons">
                        <?php if ($has_title) : ?>
                            <a class="button" href="<?php echo esc_url(fc_news_permalink($index)); ?>" target="_blank" rel="noopener">View on the site</a>
                        <?php endif; ?>
                        <button type="button" class="button fca-danger" data-fca-delete="<?php echo esc_attr((string) $row['id']); ?>" data-fca-name="<?php echo esc_attr(trim((string) ($row['title_en'] ?? '')) ?: (string) ($row['title_el'] ?? '')); ?>">Delete</button>
                    </p>
                <?php endif; ?>
            </aside>
        </div>
    </form>
    <?php
}

/** The page's look and behaviour — printed after it, as the other admin pages do. */
function fc_admin_news_assets(): void {
    ?>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@700&family=JetBrains+Mono:wght@500&display=swap">
    <style>
    @font-face {
        font-family: "Qaroxe";
        src: url("<?php echo esc_url(FC_THEME_URI . '/assets/fonts/Qaroxe.ttf'); ?>") format("truetype");
        font-display: swap;
    }
    .fca .fca-empty { font-size: 14px; }

    /* A card, as the landing page draws it (template-parts/sections/news.php):
       the picture in a community logo's square, the title in the buttons' face
       with its ">", the opening lines cut with "…". */
    .fca-card { display: flex; flex-direction: column; color: #0A0A0A; text-decoration: none; }
    .fca-card:focus { box-shadow: none; outline: 2px solid #0033FF; outline-offset: 4px; }
    .fca-pic { display: block; width: 45%; aspect-ratio: 1 / 1; margin: 0 auto 16px; }
    .fca-pic:empty { background: repeating-linear-gradient(45deg, #f0f0f1 0 6px, #fff 6px 12px); border: 1px dashed #c3c4c7; }
    .fca-pic img { display: block; width: 100%; height: 100%; object-fit: contain; }
    .fca-title {
        font-family: "Space Grotesk", ui-sans-serif, system-ui, sans-serif;
        font-weight: 700;
        font-size: 22px;
        line-height: 1;
        letter-spacing: -0.04em;
        /* As the site sets it: FOSSCOMM → Text Style, "Show in capitals". */
        text-transform: <?php echo fc_buttons_uppercase() ? 'uppercase' : 'none'; ?>;
        overflow-wrap: anywhere;
    }
    .fca-arrow { font-family: "Qaroxe", monospace; font-weight: 400; letter-spacing: 0; color: #0033FF; }
    .fca-card:hover .fca-arrow { color: #EE8101; }
    .fca-text {
        margin-top: 10px;
        color: #6B6B66;
        font-size: 14px;
        line-height: 1.5;
        display: -webkit-box;
        -webkit-line-clamp: 4;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /* The list: the cards in a grid, in the site's order. */
    .fca-list { display: grid; grid-template-columns: repeat(auto-fill, 260px); gap: 28px; margin: 1.5rem 0; padding: 0; list-style: none; }
    .fca-item { position: relative; margin: 0; padding: 18px 18px 14px; background: #FAFAF7; border: 1px solid #dcdcde; display: flex; flex-direction: column; }
    .fca-item.ui-sortable-helper { box-shadow: 0 12px 28px rgba(0,0,0,.15); }
    .fca-placeholder { border: 2px dashed #0033FF; background: #f0f6fc; visibility: visible !important; }
    .fca-handle { position: absolute; top: 8px; right: 10px; cursor: grab; color: #a7aaad; user-select: none; }
    .fca-meta { margin-top: 14px; color: #8c8f94; font: 500 11px/1.4 "JetBrains Mono", ui-monospace, monospace; letter-spacing: .04em; overflow-wrap: anywhere; }
    .fca-actions { display: flex; gap: 14px; margin-top: 8px; font-size: 13px; }
    .fca-actions .fca-delete { color: #b32d2e; }
    .fca-orderbar { position: sticky; bottom: 0; display: flex; align-items: center; gap: 12px; margin: 0; padding: 12px 0; background: #f0f0f1; border-top: 1px solid #dcdcde; }
    .fca-orderbar[hidden] { display: none; }
    .fca-heading { margin-top: 2.5rem; max-width: 760px; }
    .fca-heading summary { cursor: pointer; font-size: 14px; font-weight: 600; }

    /* The editor: the fields, and the card beside them. */
    .fca-back { margin: 1rem 0 0; }
    .fca-cols { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 40px; align-items: start; max-width: 1240px; }
    @media (max-width: 1100px) { .fca-cols { grid-template-columns: 1fr; } }
    .fca-two { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    @media (max-width: 720px) { .fca-two { grid-template-columns: 1fr; } }
    .fca-editor textarea { width: 100%; font-size: 14px; line-height: 1.6; }
    .fca-editor input[type="url"] { width: 100%; }
    .fca-slug { display: flex; align-items: center; gap: 2px; font-family: ui-monospace, Menlo, monospace; }
    .fca-slug input { flex: 1; min-width: 0; }
    .fca-side { position: sticky; top: 52px; }
    .fca-side-label { margin: 0 0 10px; color: #646970; font: 500 11px/1 "JetBrains Mono", ui-monospace, monospace; letter-spacing: .06em; text-transform: uppercase; }
    .fca-card.is-preview { padding: 22px; background: #FAFAF7; border: 1px solid #dcdcde; }
    .fca-buttons { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0 0; }
    .fca .fca-danger { color: #b32d2e; border-color: #b32d2e; }
    </style>
    <script>
    // After the page: jQuery UI's sortable is one of the footer scripts.
    document.addEventListener('DOMContentLoaded', function () {
        var $ = window.jQuery;
        var $doc = $(document);

        // Delete — from the list or the editor — through the one hidden form.
        $doc.on('click', '[data-fca-delete]', function () {
            var name = $(this).attr('data-fca-name') || 'this article';
            if (!window.confirm('Delete “' + name + '”?\n\nIt disappears from the site at once.')) return;
            var $f = $('#fca-delete-form');
            $f.find('[name="fc_article_id"]').val($(this).attr('data-fca-delete'));
            $f.trigger('submit');
        });

        // The list: drag to reorder, then save the order.
        var $list = $('[data-fca-sortable]');
        if ($list.length && $.fn.sortable) {
            $list.sortable({
                handle: '.fca-handle',
                items: '> .fca-item',
                placeholder: 'fca-item fca-placeholder',
                forcePlaceholderSize: true,
                tolerance: 'pointer',
                update: function () { $('[data-fca-orderbar]').prop('hidden', false); }
            });
        }

        // The editor: the card beside the fields follows them as you type.
        var $pic = $('[data-fca-pic]');
        if (!$pic.length) return;
        function val(name) {
            var $f = $('[name="fc_article[' + name + ']"]');
            return $.trim(String($f.val() || ''));
        }
        function text(s) {
            return s.replace(/\[([^\]]+)\]\([^)\s]*\)/g, '$1').replace(/\s+/g, ' ');
        }
        function paint() {
            $('[data-fca-title]').text(val('title_en') || val('title_el') || '(no title)');
            $('[data-fca-text]').text(text(val('body_en') || val('body_el')));
            var src = val('photo');
            var $img = $pic.find('img');
            if (!src) { $pic.empty(); return; }
            if (!$img.length) $img = $('<img alt="">').appendTo($pic);
            if ($img.attr('src') !== src) $img.attr('src', src);
        }
        $doc.on('input change', '.fca-editor :input', paint);
        // The media picker writes its field without an event of its own.
        setInterval(paint, 600);
    });
    </script>
    <?php
}
