<?php
/**
 * Plugin Name: Spron
 * Description: Receives finished articles from Spron and saves them as WordPress posts.
 * Version: 1.2.1
 * Author: Spron
 * Author URI: https://spron.ai/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: spron-publisher
 *
 * Implements the delivery contract in docs/publishing-receiver.md. Spron sends
 * the same signed request it sends to a generic webhook; this file is only a
 * receiver, so there is no Spron-side transport code for WordPress.
 */

if (!defined('ABSPATH')) {
    exit;
}

const SPRON_TOKEN_OPTION  = 'spron_access_token';
const SPRON_STATUS_OPTION = 'spron_post_status';
const SPRON_TIMESTAMP_TOLERANCE = 300; // seconds

/* -------------------------------------------------------------------------
 * Route
 * ---------------------------------------------------------------------- */

add_action('rest_api_init', function () {
    register_rest_route('spron/v1', '/article', [
        'methods'             => 'POST',
        'callback'            => 'spron_receive_article',
        'permission_callback' => 'spron_verify_request',
    ]);
    // ponytail: tool pages (1.1.0) removed in 1.2.0. They printed code Spron sent, which the
    // WordPress.org rules forbid. Bring them back as an iframe of the hosted /t/<id> page.
});

/**
 * The permission callback IS the authentication. It must never return true
 * unconditionally: this route creates published content.
 */
function spron_verify_request(WP_REST_Request $request) {
    $token = trim((string) get_option(SPRON_TOKEN_OPTION, ''));
    if ($token === '') {
        return new WP_Error('spron_not_configured', 'Add your Spron access token in Settings > Spron.', ['status' => 401]);
    }

    $authorization = (string) $request->get_header('authorization');
    if (!hash_equals('Bearer ' . $token, $authorization)) {
        return new WP_Error('spron_bad_token', 'Invalid access token.', ['status' => 401]);
    }

    $id        = (string) $request->get_header('webhook_id');
    $timestamp = (string) $request->get_header('webhook_timestamp');
    $signature = (string) $request->get_header('webhook_signature');
    if ($id === '' || $timestamp === '' || $signature === '') {
        return new WP_Error('spron_unsigned', 'Missing signature headers.', ['status' => 401]);
    }

    if (abs(time() - (int) $timestamp) > SPRON_TIMESTAMP_TOLERANCE) {
        return new WP_Error('spron_stale', 'This request is too old.', ['status' => 401]);
    }

    // Sign the raw bytes. Re-encoding the parsed JSON changes key order and
    // whitespace, which silently breaks every signature.
    if (!spron_signature_matches($token, $id, $timestamp, $request->get_body(), $signature)) {
        return new WP_Error('spron_bad_signature', 'Invalid signature.', ['status' => 401]);
    }

    return true;
}

/**
 * Verifies a `v1,<base64>` Standard Webhooks signature over
 * "<id>.<timestamp>.<raw body>". Kept dependency-free so
 * verify-signature-example.php can run it outside WordPress.
 */
function spron_signature_matches($secret, $id, $timestamp, $body, $header) {
    $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $secret, true));
    foreach (explode(' ', $header) as $candidate) {
        $parts = explode(',', $candidate, 2);
        if (count($parts) === 2 && $parts[0] === 'v1' && hash_equals($expected, $parts[1])) {
            return true;
        }
    }
    return false;
}

/* -------------------------------------------------------------------------
 * Delivery
 * ---------------------------------------------------------------------- */

function spron_receive_article(WP_REST_Request $request) {
    $payload = $request->get_json_params();
    $article = isset($payload['article']) && is_array($payload['article']) ? $payload['article'] : null;
    if (!$article || empty($article['id'])) {
        return new WP_Error('spron_bad_payload', 'The request did not contain an article.', ['status' => 400]);
    }

    $article_id  = (string) $article['id'];
    $delivery_id = isset($payload['delivery_id']) ? (string) $payload['delivery_id'] : '';
    $post_id     = spron_find_post($article_id);
    $is_new      = !$post_id;

    // Idempotency: the same logical delivery may arrive twice after a network
    // retry. Never create a second post; replay the first result.
    if ($post_id && $delivery_id !== '' && get_post_meta($post_id, '_spron_delivery_id', true) === $delivery_id) {
        return rest_ensure_response(spron_result($post_id));
    }

    $content = isset($article['content_html']) ? (string) $article['content_html'] : '';

    // WordPress strips <script> from post content, so structured data cannot
    // live there. Pull it out now and print it from wp_head instead.
    $structured = spron_take_structured_data($content, $article);

    $post = [
        'post_title'   => isset($article['title']) ? (string) $article['title'] : '',
        'post_content' => $content,
        'post_excerpt' => isset($article['meta_description']) ? (string) $article['meta_description'] : '',
        'post_type'    => 'post',
    ];

    if (!empty($article['slug'])) {
        $post['post_name'] = sanitize_title((string) $article['slug']);
    }

    if ($post_id) {
        $post['ID'] = $post_id;
        // Keep the live copy intact until all requested media is available.
        $result = $post_id;
    } else {
        // Only a brand new post follows the draft/publish choice. Updating an
        // article that is already live must not unpublish it. The choice is
        // Spron's Publish mode; the old WordPress setting only covers a payload
        // sent before Spron carried it.
        $requested = isset($article['publish_status']) ? (string) $article['publish_status'] : get_option(SPRON_STATUS_OPTION, 'draft');
        $post['post_status'] = $requested === 'publish' ? 'publish' : 'draft';
        $result = wp_insert_post(array_merge($post, ['post_status' => 'draft']), true);
    }

    if (is_wp_error($result)) {
        return new WP_Error('spron_save_failed', $result->get_error_message(), ['status' => 500]);
    }
    $post_id = (int) $result;

    // Checkpoint the identity before the slow image step. If image downloads
    // exceed Spron's 10 second timeout, its retry finds this post and reuses
    // every image already saved instead of starting over.
    update_post_meta($post_id, '_spron_article_id', $article_id);
    if ($is_new) {
        update_post_meta($post_id, '_spron_pending_status', $post['post_status']);
    } else {
        $pending_status = get_post_meta($post_id, '_spron_pending_status', true);
        if (in_array($pending_status, ['draft', 'publish'], true)) {
            $post['post_status'] = $pending_status;
        }
    }

    $content = spron_import_images($post_id, $article, $content);
    if (is_wp_error($content)) {
        return $content;
    }
    $post['ID'] = $post_id;
    $post['post_content'] = spron_to_blocks($content);
    $saved = wp_update_post($post, true);
    if (is_wp_error($saved)) {
        return new WP_Error('spron_save_failed', 'The article could not be saved.', ['status' => 500]);
    }
    delete_post_meta($post_id, '_spron_pending_status');

    if ($structured) {
        update_post_meta($post_id, '_spron_structured_data', wp_slash(wp_json_encode($structured)));
    }
    if ($delivery_id !== '') {
        update_post_meta($post_id, '_spron_delivery_id', $delivery_id);
    }

    return rest_ensure_response(spron_result($post_id));
}

function spron_find_post($article_id) {
    $posts = get_posts([
        'post_type'        => 'post',
        'post_status'      => 'any',
        'numberposts'      => 1,
        'fields'           => 'ids',
        'meta_key'         => '_spron_article_id',
        'meta_value'       => $article_id,
        'suppress_filters' => false,
    ]);
    return $posts ? (int) $posts[0] : 0;
}

/**
 * A draft has no public address yet, so it reports no published_url and the
 * delivery stays "accepted" on Spron's side until the post is published.
 */
function spron_result($post_id) {
    $result = ['external_id' => (string) $post_id];
    if (get_post_status($post_id) === 'publish') {
        $result['published_url'] = get_permalink($post_id);
    }
    return $result;
}

/* -------------------------------------------------------------------------
 * Images
 * ---------------------------------------------------------------------- */

/**
 * Spron's image links expire in one hour, so every image is copied into the
 * media library and its temporary address is replaced in the content. An image
 * already imported for this post is reused, never downloaded twice.
 */
function spron_import_images($post_id, array $article, $content) {
    $images = isset($article['images']) && is_array($article['images']) ? $article['images'] : [];
    $featured = !empty($article['featured_image']) ? (string) $article['featured_image'] : '';
    if ($featured !== '' && !in_array($featured, array_column($images, 'url'), true)) {
        $images[] = ['id' => 'featured_' . md5($featured), 'url' => $featured, 'alt' => isset($article['title']) ? (string) $article['title'] : '', 'role' => 'hero'];
    }
    if (!$images) {
        delete_post_thumbnail($post_id);
        return $content;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    foreach ($images as $image) {
        if (empty($image['url'])) {
            continue;
        }
        $key           = '_spron_image_' . (isset($image['id']) ? $image['id'] : md5((string) $image['url']));
        $attachment_id = (int) get_post_meta($post_id, $key, true);

        if (!$attachment_id || !wp_get_attachment_url($attachment_id)) {
            $description   = isset($image['alt']) ? (string) $image['alt'] : '';
            $attachment_id = media_sideload_image((string) $image['url'], $post_id, $description, 'id');
            if (is_wp_error($attachment_id)) {
                return new WP_Error('spron_image_failed', 'An article image could not be imported. Try delivery again.', ['status' => 503]);
            }
            update_post_meta($post_id, $key, $attachment_id);
            if ($description !== '') {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', wp_slash($description));
            }
        }

        $is_hero = $featured !== '' ? (string) $image['url'] === $featured : (isset($image['role']) && $image['role'] === 'hero');
        if ($is_hero && ($featured !== '' || !has_post_thumbnail($post_id))) {
            set_post_thumbnail($post_id, $attachment_id);
        }

        // Themes print the featured image above the post, so leaving the hero
        // in the body shows it twice. Every other image becomes WordPress's own
        // image block: themes size images through `.wp-block-image`, so a bare
        // <img> is left at its full 1536px and overflows the content column.
        // Exactly what the core image block saves (src, alt, class), nothing more:
        // the block editor rebuilds that markup and calls any extra attribute
        // (width, srcset, decoding…) "invalid content". WordPress adds srcset,
        // sizes and lazy loading itself when the post is shown, keyed on the
        // `wp-image-<id>` class. That class is also load-bearing for layout:
        // `html :where(img[class*=wp-image-]) {height:auto; max-width:100%}`.
        $content = spron_replace_image_tag(
            $content,
            (string) $image['url'],
            $is_hero ? '' : '<figure class="wp-block-image size-full"><img src="'
                . esc_url((string) wp_get_attachment_url($attachment_id)) . '" alt="'
                . esc_attr((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true))
                . "\" class=\"wp-image-{$attachment_id}\"/></figure>",
            (string) wp_get_attachment_url($attachment_id)
        );
    }

    return $content;
}

/**
 * Swaps the whole <img> tag pointing at $url for $replacement. Falls back to
 * swapping just the address, because a temporary link must never survive in
 * the post no matter how the tag was written.
 */
function spron_replace_image_tag($content, $url, $replacement, $permanent) {
    foreach ([$url, esc_attr($url), str_replace('&', '&#038;', $url)] as $needle) {
        if ($needle === '' || strpos($content, $needle) === false) {
            continue;
        }
        // A surrounding paragraph goes too: <p><figure></figure></p> is invalid
        // and browsers would break it apart anyway. So does Spron's own
        // <figure>: its <figcaption> (e.g. an AI-image label) moves into the
        // image block instead of nesting one figure inside another.
        $pattern = '#(?:<p>\s*)?(?:<figure>\s*)?<img\b[^>]*src=["\']' . preg_quote($needle, '#')
            . '["\'][^>]*/?>(?:\s*<figcaption>(.*?)</figcaption>)?(?:\s*</figure>)?(?:\s*</p>)?#is';
        $swapped = preg_replace_callback($pattern, static function ($m) use ($replacement) {
            $caption = $m[1] ?? '';
            // String splice, not preg_replace: a "$1" in the caption must stay text.
            if ($caption === '' || substr($replacement, -9) !== '</figure>') {
                return $replacement;
            }
            return substr($replacement, 0, -9) . '<figcaption class="wp-element-caption">' . $caption . '</figcaption></figure>';
        }, $content);
        if ($swapped !== null) {
            $content = $swapped;
        }
        if ($permanent !== '') {
            $content = str_replace($needle, $permanent, $content);
        }
    }
    return $content;
}

/* -------------------------------------------------------------------------
 * Structured data
 * ---------------------------------------------------------------------- */

/**
 * Removes the inline JSON-LD blocks from the content (by reference) and returns
 * the structured data Spron sent alongside it.
 */
function spron_take_structured_data(&$content, array $article) {
    $content = preg_replace('#<script[^>]*application/ld\+json[^>]*>.*?</script>#is', '', $content);
    $structured = isset($article['structured_data']) ? $article['structured_data'] : [];
    return is_array($structured) && $structured ? $structured : null;
}

add_action('wp_head', function () {
    if (!is_singular('post')) {
        return;
    }
    $stored = get_post_meta(get_the_ID(), '_spron_structured_data', true);
    if (!$stored) {
        return;
    }
    $structured = json_decode($stored, true);
    if (!is_array($structured)) {
        return;
    }
    foreach ($structured as $schema) {
        echo '<script type="application/ld+json">' . wp_json_encode($schema) . '</script>' . "\n";
    }
});

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    add_options_page('Spron', 'Spron', 'manage_options', 'spron', 'spron_settings_page');
});

add_action('admin_init', function () {
    register_setting('spron', SPRON_TOKEN_OPTION, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '']);
});

function spron_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $endpoint = rest_url('spron/v1/article');
    ?>
    <div class="wrap">
        <h1>Spron</h1>
        <p>Spron sends each finished article to this site. Paste the access token Spron showed you when you connected.</p>
        <form method="post" action="options.php">
            <?php settings_fields('spron'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="spron_token">Access token</label></th>
                    <td>
                        <input name="<?php echo esc_attr(SPRON_TOKEN_OPTION); ?>" id="spron_token" type="password"
                               class="regular-text" autocomplete="off"
                               value="<?php echo esc_attr(get_option(SPRON_TOKEN_OPTION, '')); ?>" />
                        <p class="description">Find it in Spron under Publish &rarr; WordPress.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">New articles arrive as</th>
                    <td>
                        <p>Choose this in Spron, under Publish mode on your calendar.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Your address in Spron</th>
                    <td><code><?php echo esc_html($endpoint); ?></code></td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

/**
 * Turns the plain HTML Spron sends into Gutenberg block markup.
 *
 * Block markup is ordinary HTML plus `<!-- wp:* -->` delimiters and the
 * `wp-block-*` classes themes actually style. Without them a table arrives as
 * a bare <table> nobody styles, and the editor shows the whole article as one
 * Classic block. The delivery payload does not change: the conversion happens
 * here, on the receiving side.
 *
 * ponytail: top-level elements only. Nested tables/lists inside a list item
 * stay plain HTML inside their parent block — they render, they just are not
 * separately editable. Split them out if that ever matters.
 */
function spron_to_blocks($content) {
    if (trim($content) === '' || strpos($content, '<!-- wp:') !== false) {
        return $content; // already blocks
    }
    if (!class_exists('DOMDocument')) {
        return $content;
    }

    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML(
        '<?xml encoding="utf-8" ?><body>' . $content . '</body>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$ok) {
        return $content;
    }

    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return $content;
    }

    $out = '';
    foreach (iterator_to_array($body->childNodes) as $node) {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = trim($node->textContent);
            if ($text !== '') {
                $out .= "<!-- wp:paragraph -->\n<p>" . esc_html($text) . "</p>\n<!-- /wp:paragraph -->\n\n";
            }
            continue;
        }
        if ($node->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }
        $block = spron_block_for($doc, $node);
        if ($block !== '') {
            $out .= $block . "\n\n";
        }
    }

    return trim($out) === '' ? $content : trim($out) . "\n";
}

function spron_block_for(DOMDocument $doc, DOMElement $el) {
    $tag  = strtolower($el->tagName);
    $html = $doc->saveHTML($el);

    if (preg_match('/^h([1-6])$/', $tag, $m)) {
        $attrs = $m[1] === '2' ? '' : ' {"level":' . $m[1] . '}';
        return "<!-- wp:heading{$attrs} -->\n{$html}\n<!-- /wp:heading -->";
    }

    switch ($tag) {
        case 'p':
            // Spron's editor leaves an empty <p></p> before every image. As a
            // block it is an empty paragraph the editor shows as "Type / to
            // choose a block", so it is dropped.
            if (trim($el->textContent) === '' && !$el->getElementsByTagName('img')->length && !$el->getElementsByTagName('iframe')->length) {
                return '';
            }
            return "<!-- wp:paragraph -->\n{$html}\n<!-- /wp:paragraph -->";
        case 'hr':
            return "<!-- wp:separator -->\n<hr class=\"wp-block-separator\"/>\n<!-- /wp:separator -->";
        case 'ul':
        case 'ol':
            spron_add_class($el, 'wp-block-list');
            foreach ($el->getElementsByTagName('li') as $li) {
                if ($li->parentNode === $el) {
                    $li->setAttribute('data-spron-item', '1');
                }
            }
            $html  = $doc->saveHTML($el);
            $html  = str_replace(' data-spron-item="1">', '>', $html);
            $inner = preg_replace(
                '/<li( data-spron-item="1")?>/',
                "<!-- wp:list-item -->\n<li>",
                $html
            );
            $inner = str_replace('</li>', "</li>\n<!-- /wp:list-item -->", $inner);
            $attrs = $tag === 'ol' ? ' {"ordered":true}' : '';
            return "<!-- wp:list{$attrs} -->\n{$inner}\n<!-- /wp:list -->";
        case 'table':
            // The core table block rebuilds <table><thead|tbody>…</table> from its
            // cells and compares: a class on <table>, a row outside thead/tbody or
            // any cell attribute makes the editor show "invalid content". The
            // style class belongs on the <figure> only. hasFixedLayout is spelled
            // out because its default changed between WordPress versions.
            spron_clean_table($doc, $el);
            return "<!-- wp:table {\"hasFixedLayout\":false} -->\n<figure class=\"wp-block-table\">"
                . $doc->saveHTML($el) . "</figure>\n<!-- /wp:table -->";
        case 'blockquote':
            spron_add_class($el, 'wp-block-quote');
            return "<!-- wp:quote -->\n" . $doc->saveHTML($el) . "\n<!-- /wp:quote -->";
        case 'pre':
            spron_add_class($el, 'wp-block-code');
            return "<!-- wp:code -->\n" . $doc->saveHTML($el) . "\n<!-- /wp:code -->";
        case 'figure':
            if (preg_match('/wp-image-(\d+)/', $html, $m)) {
                return "<!-- wp:image {\"id\":{$m[1]},\"sizeSlug\":\"full\"} -->\n{$html}\n<!-- /wp:image -->";
            }
            return "<!-- wp:image -->\n{$html}\n<!-- /wp:image -->";
    }

    return "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->";
}

function spron_clean_table(DOMDocument $doc, DOMElement $table) {
    // Spron's editor writes <colgroup> widths and wraps every cell in <p>. The
    // core block keeps neither (a cell holds inline text only), so both would
    // show "invalid content". Paragraphs in one cell are joined with <br>.
    foreach (iterator_to_array($table->getElementsByTagName('colgroup')) as $colgroup) {
        $colgroup->parentNode->removeChild($colgroup);
    }
    foreach (iterator_to_array($table->getElementsByTagName('p')) as $p) {
        $cell = $p->parentNode;
        $before = $p->previousSibling;
        if ($before && ($before->nodeType === XML_ELEMENT_NODE || trim($before->textContent) !== '')) {
            $cell->insertBefore($doc->createElement('br'), $p);
        }
        while ($p->firstChild) {
            $cell->insertBefore($p->firstChild, $p);
        }
        $cell->removeChild($p);
    }
    $tbody = null;
    foreach (iterator_to_array($table->childNodes) as $child) {
        if ($child instanceof DOMElement && strtolower($child->tagName) === 'tr') {
            if (!$tbody) {
                $tbody = $doc->createElement('tbody');
                $table->insertBefore($tbody, $child);
            }
            $tbody->appendChild($child);
        }
    }
    foreach (array_merge([$table], iterator_to_array($table->getElementsByTagName('*'))) as $node) {
        $tag = strtolower($node->tagName);
        if (!in_array($tag, ['table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'], true)) {
            continue; // links and bold text inside a cell keep their attributes
        }
        if ($tag !== 'th' && $tag !== 'td') {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '') {
                    $node->removeChild($child); // newlines between rows and cells
                }
            }
        }
        foreach (iterator_to_array($node->attributes) as $attr) {
            if (!in_array($attr->name, ['colspan', 'rowspan'], true)) {
                $node->removeAttribute($attr->name);
            }
        }
    }
}

function spron_add_class(DOMElement $el, $class) {
    $existing = trim($el->getAttribute('class'));
    if (strpos(' ' . $existing . ' ', ' ' . $class . ' ') === false) {
        $el->setAttribute('class', trim($existing . ' ' . $class));
    }
}
