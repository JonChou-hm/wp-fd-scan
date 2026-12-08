<?php
/**
 * DominoPost SEO Suite - front-end output.
 *
 * Document title, meta description, canonical, robots, Open Graph & Twitter cards.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Frontend
{
    /** @var array|null */
    private static $ctx = null;

    public function __construct()
    {
        // DominoPost loads before most SEO plugins (alphabetical order), so whether another SEO
        // plugin is active can only be decided once ALL plugins are loaded: do it on 'init'.
        add_action('init', array($this, 'boot'), 0);
    }

    public function boot()
    {
        if (is_admin() || !DominoPost_SEO::should_output()) {
            return;
        }
        remove_action('wp_head', 'rel_canonical');
        add_filter('pre_get_document_title', array($this, 'filter_title'), 20);
        add_action('wp_head', array($this, 'output_head'), 2);
        add_filter('wp_robots', array($this, 'filter_robots'), 20);
        add_action('template_redirect', array($this, 'maybe_redirect_post'), 4);
        add_action('template_redirect', array($this, 'maybe_redirect_attachment'), 5);

        if (class_exists('DominoPost_SEO') && DominoPost_SEO::get('wc_remove_category_base') === '1') {
            add_filter('term_link', array($this, 'filter_product_category_link'), 10, 3);
            add_action('template_redirect', array($this, 'redirect_product_category_base'), 1);
        }
    }

    public function remove_core_canonical()
    {
        remove_action('wp_head', 'rel_canonical');
    }

    /* ---------------------------------------------------------------------
     * Context
     * ------------------------------------------------------------------ */

    /**
     * Describe what is being viewed. Cached per request.
     *
     * @return array { type, post, term, author, post_type }
     */
    public static function context()
    {
        if (null !== self::$ctx) {
            return self::$ctx;
        }

        $ctx = array('type' => 'other', 'post' => null, 'term' => null, 'author' => null, 'post_type' => null);

        if (is_404()) {
            $ctx['type'] = 'notfound';
        } elseif (is_search()) {
            $ctx['type'] = 'search';
        } elseif (is_front_page() && is_home()) {
            $ctx['type'] = 'home';
        } elseif (is_singular() || (is_home() && get_queried_object() instanceof WP_Post) || (is_front_page() && get_queried_object() instanceof WP_Post)) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $ctx['type'] = 'singular';
                $ctx['post'] = $post;
                $ctx['post_type'] = $post->post_type;
                if (is_front_page()) {
                    $ctx['is_front'] = true;
                }
            }
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $ctx['type'] = 'term';
                $ctx['term'] = $term;
            }
        } elseif (is_author()) {
            $ctx['type']   = 'author';
            $ctx['author'] = get_queried_object();
        } elseif (is_date()) {
            $ctx['type'] = 'date';
        } elseif (is_post_type_archive()) {
            $ctx['type']      = 'archive';
            $ctx['post_type'] = get_query_var('post_type');
            if (is_array($ctx['post_type'])) {
                $ctx['post_type'] = reset($ctx['post_type']);
            }
        }

        self::$ctx = apply_filters('dominopost_seo_context', $ctx);
        return self::$ctx;
    }

    /* ---------------------------------------------------------------------
     * Title & description resolvers (also used by schema + admin previews)
     * ------------------------------------------------------------------ */

    private static function template($key, $fallback = '')
    {
        $templates = DominoPost_SEO::get('templates', array());
        if (!empty($templates[$key])) {
            return $templates[$key];
        }
        if ($fallback && !empty($templates[$fallback])) {
            return $templates[$fallback];
        }
        return array('title' => '', 'desc' => '');
    }

    public static function post_vars($post)
    {
        $vars = array(
            'title'   => get_the_title($post),
            'excerpt' => '',
            'date'    => get_the_date('', $post),
            'author'  => get_the_author_meta('display_name', $post->post_author),
            'focuskw' => (string) get_post_meta($post->ID, '_dominopost_seo_focus_kw', true),
            'category' => '',
            'tag'     => '',
        );
        $vars['excerpt'] = $post->post_excerpt !== ''
            ? DominoPost_SEO::plain_text($post->post_excerpt)
            : DominoPost_SEO::truncate(DominoPost_SEO::plain_text($post->post_content), 155);

        $cats = get_the_category($post->ID);
        if (!empty($cats) && !is_wp_error($cats)) {
            $vars['category'] = $cats[0]->name;
        }
        $tags = get_the_tags($post->ID);
        if (!empty($tags) && !is_wp_error($tags)) {
            $vars['tag'] = $tags[0]->name;
        }
        return $vars;
    }

    public static function get_title($ctx = null)
    {
        $ctx = $ctx ? $ctx : self::context();

        switch ($ctx['type']) {
            case 'home':
                $tpl = self::template('home');
                return DominoPost_SEO::replace_vars($tpl['title']);

            case 'singular':
                $post = $ctx['post'];
                $custom = (string) DominoPost_SEO::pm($post->ID, 'title');
                $vars = self::post_vars($post);
                if ($custom !== '') {
                    return DominoPost_SEO::replace_vars($custom, $vars);
                }
                if (!empty($ctx['is_front'])) {
                    $tpl = self::template('home');
                } else {
                    $tpl = self::template($post->post_type, '_singular');
                }
                return DominoPost_SEO::replace_vars($tpl['title'], $vars);

            case 'term':
                $term   = $ctx['term'];
                $custom = (string) DominoPost_SEO::tm($term, 'title');
                $vars   = array('term' => $term->name, 'term_description' => DominoPost_SEO::plain_text($term->description));
                $tpl    = self::template('tax_' . $term->taxonomy, '_tax');
                return DominoPost_SEO::replace_vars($custom !== '' ? $custom : $tpl['title'], $vars);

            case 'author':
                $tpl = self::template('author');
                $name = $ctx['author'] instanceof WP_User ? $ctx['author']->display_name : '';
                return DominoPost_SEO::replace_vars($tpl['title'], array('author' => $name));

            case 'date':
                $tpl = self::template('date');
                return DominoPost_SEO::replace_vars($tpl['title'], array('date' => self::archive_date_label()));

            case 'search':
                $tpl = self::template('search');
                return DominoPost_SEO::replace_vars($tpl['title'], array('search' => get_search_query()));

            case 'notfound':
                $tpl = self::template('notfound');
                return DominoPost_SEO::replace_vars($tpl['title']);

            case 'archive':
                $tpl = self::template('archive');
                return DominoPost_SEO::replace_vars($tpl['title'], array('archive_title' => post_type_archive_title('', false)));
        }
        return '';
    }

    public static function get_description($ctx = null)
    {
        $ctx = $ctx ? $ctx : self::context();
        $desc = '';

        switch ($ctx['type']) {
            case 'home':
                $tpl  = self::template('home');
                $desc = DominoPost_SEO::replace_vars($tpl['desc']);
                if ($desc === '') {
                    $desc = get_bloginfo('description');
                }
                break;

            case 'singular':
                $post   = $ctx['post'];
                $custom = (string) DominoPost_SEO::pm($post->ID, 'desc');
                $vars   = self::post_vars($post);
                if ($custom !== '') {
                    $desc = DominoPost_SEO::replace_vars($custom, $vars);
                } else {
                    $tpl = !empty($ctx['is_front']) ? self::template('home') : self::template($post->post_type, '_singular');
                    $desc = DominoPost_SEO::replace_vars($tpl['desc'], $vars);
                    if ($desc === '') {
                        $desc = $vars['excerpt']; // auto-generated fallback
                    }
                }
                break;

            case 'term':
                $term   = $ctx['term'];
                $custom = (string) DominoPost_SEO::tm($term, 'desc');
                $vars   = array('term' => $term->name, 'term_description' => DominoPost_SEO::plain_text($term->description));
                $tpl    = self::template('tax_' . $term->taxonomy, '_tax');
                $desc   = DominoPost_SEO::replace_vars($custom !== '' ? $custom : $tpl['desc'], $vars);
                if ($desc === '') {
                    $desc = $vars['term_description'];
                }
                break;

            case 'author':
                $tpl  = self::template('author');
                $desc = DominoPost_SEO::replace_vars($tpl['desc'], array('author' => $ctx['author'] instanceof WP_User ? $ctx['author']->display_name : ''));
                if ($desc === '' && $ctx['author'] instanceof WP_User) {
                    $desc = DominoPost_SEO::plain_text(get_the_author_meta('description', $ctx['author']->ID));
                }
                break;

            case 'date':
                $tpl  = self::template('date');
                $desc = DominoPost_SEO::replace_vars($tpl['desc'], array('date' => self::archive_date_label()));
                break;

            case 'archive':
                $tpl  = self::template('archive');
                $desc = DominoPost_SEO::replace_vars($tpl['desc'], array('archive_title' => post_type_archive_title('', false)));
                break;
        }

        return DominoPost_SEO::truncate(trim((string) $desc), 300);
    }

    private static function archive_date_label()
    {
        if (is_day()) {
            return get_the_date();
        }
        if (is_month()) {
            return get_the_date('F Y');
        }
        if (is_year()) {
            return get_the_date('Y');
        }
        return '';
    }

    public static function resolve_canonical($custom_canonical, $default_permalink)
    {
        $custom = trim((string) $custom_canonical);
        if ($custom !== '') {
            return esc_url_raw($custom);
        }
        return esc_url_raw($default_permalink);
    }

    public static function compute_robots_directives($meta, $robots = array())
    {
        $noindex           = !empty($meta['noindex']) && $meta['noindex'] === '1';
        $nofollow          = !empty($meta['nofollow']) && $meta['nofollow'] === '1';
        $noarchive         = !empty($meta['noarchive']) && $meta['noarchive'] === '1';
        $nosnippet         = !empty($meta['nosnippet']) && $meta['nosnippet'] === '1';
        $max_image_preview = !empty($meta['max_image_preview']) ? $meta['max_image_preview'] : '';

        if ($noarchive) {
            $robots['noarchive'] = true;
        }
        if ($nosnippet) {
            $robots['nosnippet'] = true;
        }
        if ($max_image_preview && in_array($max_image_preview, array('large', 'standard', 'none'), true)) {
            $robots['max-image-preview'] = $max_image_preview;
        }

        if ($noindex) {
            $robots['noindex'] = true;
            unset($robots['max-image-preview']);
            $robots['follow'] = !$nofollow;
        }
        if ($nofollow) {
            $robots['nofollow'] = true;
            unset($robots['follow']);
        }

        return $robots;
    }

    public static function get_canonical($ctx = null)
    {
        $ctx = $ctx ? $ctx : self::context();

        if ($ctx['type'] === 'singular') {
            $custom = (string) DominoPost_SEO::pm($ctx['post']->ID, 'canonical');
            $url    = wp_get_canonical_url($ctx['post']);
            $url    = $url ? $url : get_permalink($ctx['post']);
            return self::resolve_canonical($custom, $url);
        }

        $paged = max(1, (int) get_query_var('paged'));
        switch ($ctx['type']) {
            case 'home':
                $url = home_url('/');
                return $paged > 1 ? get_pagenum_link($paged) : $url;
            case 'term':
                $custom = (string) DominoPost_SEO::tm($ctx['term'], 'canonical');
                if ($custom !== '') {
                    return esc_url_raw($custom);
                }
                $url = get_term_link($ctx['term']);
                if (is_wp_error($url)) {
                    return '';
                }
                return $paged > 1 ? get_pagenum_link($paged) : $url;
            case 'author':
                return $ctx['author'] instanceof WP_User ? get_author_posts_url($ctx['author']->ID) : '';
            case 'archive':
                $url = get_post_type_archive_link($ctx['post_type']);
                return $url ? ($paged > 1 ? get_pagenum_link($paged) : $url) : '';
        }
        return '';
    }

    /* ---------------------------------------------------------------------
     * Hooks
     * ------------------------------------------------------------------ */

    public function filter_title($title)
    {
        $custom = self::get_title();
        return $custom !== '' ? $custom : $title;
    }

    public function filter_robots($robots)
    {
        $ctx = self::context();
        $o   = DominoPost_SEO::get_options();

        $noindex  = false;
        $nofollow = false;

        switch ($ctx['type']) {
            case 'singular':
                $pid = $ctx['post']->ID;
                $meta = array(
                    'noindex'           => DominoPost_SEO::pm($pid, 'noindex'),
                    'nofollow'          => DominoPost_SEO::pm($pid, 'nofollow'),
                    'noarchive'         => DominoPost_SEO::pm($pid, 'noarchive'),
                    'nosnippet'         => DominoPost_SEO::pm($pid, 'nosnippet'),
                    'max_image_preview' => DominoPost_SEO::pm($pid, 'max_image_preview'),
                );
                if (empty($meta['noindex']) && in_array($ctx['post']->post_type, (array) $o['noindex_post_types'], true)) {
                    $meta['noindex'] = '1';
                }
                return self::compute_robots_directives($meta, $robots);
            case 'term':
                $term     = $ctx['term'];
                $noindex  = DominoPost_SEO::tm($term, 'noindex') === '1'
                    || in_array($term->taxonomy, (array) $o['noindex_tax'], true);
                break;
            case 'author':
                $noindex = $o['noindex_author'] === '1';
                break;
            case 'date':
                $noindex = $o['noindex_date'] === '1';
                break;
            case 'search':
            case 'notfound':
                $noindex = true;
                break;
        }

        if ($noindex) {
            $robots['noindex'] = true;
            unset($robots['max-image-preview']);
            // Keep following links unless the editor opted out.
            $robots['follow'] = !$nofollow;
        }
        if ($nofollow) {
            $robots['nofollow'] = true;
            unset($robots['follow']);
        }
        return $robots;
    }

    public function maybe_redirect_attachment()
    {
        if (DominoPost_SEO::get('redirect_attachments') !== '1' || !is_attachment()) {
            return;
        }
        $att = get_queried_object();
        if (!$att instanceof WP_Post) {
            return;
        }
        $target = $att->post_parent ? get_permalink($att->post_parent) : wp_get_attachment_url($att->ID);
        if ($target) {
            wp_safe_redirect($target, 301);
            exit;
        }
    }

    public static function resolve_post_redirect($redirect_url, $redirect_type = 301, $home_url = '')
    {
        $url = trim((string) $redirect_url);
        if ($url === '') {
            return null;
        }

        $status = (int) $redirect_type;
        if (!in_array($status, array(301, 302, 307, 410, 451), true)) {
            $status = 301;
        }

        if ($status === 410 || $status === 451) {
            return array('status' => $status, 'url' => '');
        }

        if (!preg_match('#^https?://#i', $url)) {
            $base = $home_url ?: (function_exists('home_url') ? home_url() : 'https://example.com');
            $url  = rtrim($base, '/') . '/' . ltrim($url, '/');
        }

        return array(
            'status' => $status,
            'url'    => $url,
        );
    }

    public function maybe_redirect_post()
    {
        if (is_admin()) {
            return;
        }
        $ctx = self::context();
        if ($ctx['type'] === 'singular' && $ctx['post'] instanceof WP_Post) {
            $raw_url  = DominoPost_SEO::pm($ctx['post']->ID, 'redirect_url');
            $raw_type = DominoPost_SEO::pm($ctx['post']->ID, 'redirect_type');
            $redirect = self::resolve_post_redirect($raw_url, $raw_type);
            if ($redirect) {
                if ($redirect['status'] === 410 || $redirect['status'] === 451) {
                    status_header($redirect['status']);
                    nocache_headers();
                    exit;
                }
                if (!empty($redirect['url']) && function_exists('wp_safe_redirect')) {
                    wp_safe_redirect($redirect['url'], $redirect['status']);
                    exit;
                }
            }
        }
    }

    /* ---------------------------------------------------------------------
     * <head> output
     * ------------------------------------------------------------------ */

    public static function get_social_image($ctx = null)
    {
        $ctx = $ctx ? $ctx : self::context();
        $img = array('url' => '', 'width' => 0, 'height' => 0, 'alt' => '');

        if ($ctx['type'] === 'singular') {
            $pid = $ctx['post']->ID;
            $url = (string) DominoPost_SEO::pm($pid, 'og_image');
            $aid = (int) get_post_meta($pid, '_dominopost_seo_og_image_id', true);

            if ($url === '' && has_post_thumbnail($pid)) {
                $aid = (int) get_post_thumbnail_id($pid);
                $url = '';
            }
            if ($aid) {
                $src = wp_get_attachment_image_src($aid, 'full');
                if ($src) {
                    $img['url']    = $src[0];
                    $img['width']  = (int) $src[1];
                    $img['height'] = (int) $src[2];
                    $img['alt']    = (string) get_post_meta($aid, '_wp_attachment_image_alt', true);
                }
            } elseif ($url !== '') {
                $img['url'] = $url;
            }
        }

        if ($img['url'] === '') {
            $default = DominoPost_SEO::get('default_image');
            if ($default) {
                $img['url'] = $default;
            }
        }
        return $img;
    }

    public function output_head()
    {
        $ctx = self::context();
        $o   = DominoPost_SEO::get_options();

        $title = self::get_title($ctx);
        if ($title === '') {
            $title = wp_get_document_title();
        }
        $desc      = self::get_description($ctx);
        $canonical = self::get_canonical($ctx);

        echo "\n<!-- DominoPost SEO -->\n";

        if ($desc !== '' && $ctx['type'] !== 'notfound' && $ctx['type'] !== 'search') {
            echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if ($canonical !== '') {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '" />' . "\n";
        }

        if ($o['og_enabled'] === '1') {
            $this->output_open_graph($ctx, $title, $desc, $canonical);
        }
        if ($o['twitter_enabled'] === '1') {
            $this->output_twitter($ctx, $title, $desc);
        }

        echo "<!-- / DominoPost SEO -->\n\n";
    }

    private function og_text($ctx, $title, $desc)
    {
        $og_title = $title;
        $og_desc  = $desc;
        if ($ctx['type'] === 'singular') {
            $pid  = $ctx['post']->ID;
            $vars = self::post_vars($ctx['post']);
            $t    = (string) DominoPost_SEO::pm($pid, 'og_title');
            $d    = (string) DominoPost_SEO::pm($pid, 'og_desc');
            if ($t !== '') {
                $og_title = DominoPost_SEO::replace_vars($t, $vars);
            }
            if ($d !== '') {
                $og_desc = DominoPost_SEO::replace_vars($d, $vars);
            }
        }
        return array($og_title, $og_desc);
    }

    private function output_open_graph($ctx, $title, $desc, $canonical)
    {
        list($og_title, $og_desc) = $this->og_text($ctx, $title, $desc);
        $o = DominoPost_SEO::get_options();

        $type = 'website';
        if ($ctx['type'] === 'singular' && $ctx['post']->post_type === 'post') {
            $type = 'article';
        } elseif ($ctx['type'] === 'author') {
            $type = 'profile';
        }

        echo '<meta property="og:locale" content="' . esc_attr(get_locale()) . '" />' . "\n";
        echo '<meta property="og:type" content="' . esc_attr($type) . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($og_title) . '" />' . "\n";
        if ($og_desc !== '') {
            echo '<meta property="og:description" content="' . esc_attr($og_desc) . '" />' . "\n";
        }
        if ($canonical !== '') {
            echo '<meta property="og:url" content="' . esc_url($canonical) . '" />' . "\n";
        }
        echo '<meta property="og:site_name" content="' . esc_attr(get_bloginfo('name')) . '" />' . "\n";

        $img = self::get_social_image($ctx);
        if ($img['url'] !== '') {
            echo '<meta property="og:image" content="' . esc_url($img['url']) . '" />' . "\n";
            if ($img['width'] && $img['height']) {
                echo '<meta property="og:image:width" content="' . (int) $img['width'] . '" />' . "\n";
                echo '<meta property="og:image:height" content="' . (int) $img['height'] . '" />' . "\n";
            }
            if ($img['alt'] !== '') {
                echo '<meta property="og:image:alt" content="' . esc_attr($img['alt']) . '" />' . "\n";
            }
        }

        if ($type === 'article') {
            $post = $ctx['post'];
            echo '<meta property="article:published_time" content="' . esc_attr(get_post_time('c', true, $post)) . '" />' . "\n";
            echo '<meta property="article:modified_time" content="' . esc_attr(get_post_modified_time('c', true, $post)) . '" />' . "\n";
            $cats = get_the_category($post->ID);
            if (!empty($cats) && !is_wp_error($cats)) {
                echo '<meta property="article:section" content="' . esc_attr($cats[0]->name) . '" />' . "\n";
            }
        }
        if (!empty($o['facebook_app_id'])) {
            echo '<meta property="fb:app_id" content="' . esc_attr($o['facebook_app_id']) . '" />' . "\n";
        }
    }

    private function output_twitter($ctx, $title, $desc)
    {
        list($og_title, $og_desc) = $this->og_text($ctx, $title, $desc);
        $o   = DominoPost_SEO::get_options();
        $img = self::get_social_image($ctx);

        $card = $img['url'] !== '' ? $o['twitter_card'] : 'summary';
        echo '<meta name="twitter:card" content="' . esc_attr($card) . '" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($og_title) . '" />' . "\n";
        if ($og_desc !== '') {
            echo '<meta name="twitter:description" content="' . esc_attr($og_desc) . '" />' . "\n";
        }
        if ($img['url'] !== '') {
            echo '<meta name="twitter:image" content="' . esc_url($img['url']) . '" />' . "\n";
        }
        if (!empty($o['twitter_site'])) {
            $handle = '@' . ltrim($o['twitter_site'], '@');
            echo '<meta name="twitter:site" content="' . esc_attr($handle) . '" />' . "\n";
        }
    }

    /* ---------------------------------------------------------------------
     * Query-independent resolvers (used by the "what will change" preview)
     * ------------------------------------------------------------------ */

    public static function title_for_post($post)
    {
        $vars   = self::post_vars($post);
        $custom = (string) DominoPost_SEO::pm($post->ID, 'title');
        if ($custom !== '') {
            return DominoPost_SEO::replace_vars($custom, $vars);
        }
        $is_front = get_option('show_on_front') === 'page' && (int) get_option('page_on_front') === (int) $post->ID;
        $tpl      = $is_front ? self::template('home') : self::template($post->post_type, '_singular');
        return DominoPost_SEO::replace_vars($tpl['title'], $vars);
    }

    public static function description_for_post($post)
    {
        $vars   = self::post_vars($post);
        $custom = (string) DominoPost_SEO::pm($post->ID, 'desc');
        if ($custom !== '') {
            return DominoPost_SEO::truncate(DominoPost_SEO::replace_vars($custom, $vars), 300);
        }
        $is_front = get_option('show_on_front') === 'page' && (int) get_option('page_on_front') === (int) $post->ID;
        $tpl      = $is_front ? self::template('home') : self::template($post->post_type, '_singular');
        $desc     = DominoPost_SEO::replace_vars($tpl['desc'], $vars);
        return DominoPost_SEO::truncate($desc !== '' ? $desc : $vars['excerpt'], 300);
    }

    public static function home_title()
    {
        $tpl = self::template('home');
        return DominoPost_SEO::replace_vars($tpl['title']);
    }

    public static function home_description()
    {
        $tpl  = self::template('home');
        $desc = DominoPost_SEO::replace_vars($tpl['desc']);
        return DominoPost_SEO::truncate($desc !== '' ? $desc : get_bloginfo('description'), 300);
    }

    public static function strip_product_category_base($link, $taxonomy = 'product_cat')
    {
        if ($taxonomy !== 'product_cat') {
            return $link;
        }
        return preg_replace('#/product-category/#', '/', $link, 1);
    }

    public function filter_product_category_link($link, $term, $taxonomy)
    {
        return self::strip_product_category_base($link, $taxonomy);
    }

    public function redirect_product_category_base()
    {
        if (is_admin()) {
            return;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if (strpos($uri, '/product-category/') !== false) {
            $new_uri = preg_replace('#/product-category/#', '/', $uri, 1);
            if ($new_uri !== $uri && function_exists('wp_safe_redirect')) {
                wp_safe_redirect($new_uri, 301);
                exit;
            }
        }
    }
}
