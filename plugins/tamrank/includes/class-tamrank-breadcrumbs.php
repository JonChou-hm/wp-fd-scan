<?php
/**
 * Tam Rank™ breadcrumbs
 *
 * One trail, two consumers.
 *
 * The trail logic in this file was NOT written for the visible breadcrumb — it
 * was lifted out of TAMRANK_Schema_Render::build_breadcrumb_schema(), which has
 * been building the BreadcrumbList JSON-LD from it all along. That builder now
 * calls tamrank_get_breadcrumb_trail() as well, so the crumbs a visitor reads
 * and the crumbs Google reads are the same list by construction.
 *
 * Do not add a second trail implementation here or anywhere else. The moment
 * the visible trail and the JSON-LD are computed separately they will drift,
 * and a BreadcrumbList that does not match the page is a structured-data
 * violation, not a cosmetic bug.
 *
 * No CSS ships with the plugin: the markup carries semantic classes
 * (tamrank-breadcrumb__*) and themes style it themselves.
 *
 * @package TamRank
 * @since 1.3.7
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Breadcrumbs
{
    /**
     * Site-wide breadcrumb settings (1.3.14). Absent means every default below,
     * which is exactly the trail TamRank always rendered.
     */
    const OPTION = 'tam_rank_breadcrumb_settings';

    public function __construct()
    {
        add_shortcode('tamrank_breadcrumb', array($this, 'shortcode'));
    }

    /**
     * Render the shortcode.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string HTML
     */
    public function shortcode($atts)
    {
        return self::render(is_array($atts) ? $atts : array());
    }

    /**
     * Default shortcode attributes.
     *
     * @return array
     */
    public static function get_defaults()
    {
        $settings = self::get_settings();

        return array(
            // Character(s) between two crumbs. Purely visual: it is hidden from
            // screen readers and never reaches the JSON-LD. The default is the
            // site-wide setting ('/' while there is none), so the block, the
            // widget and the shortcode follow it, and an attribute still wins.
            'separator' => $settings['separator'],
            // Extra class on the <nav>, for theme styling.
            'class'     => '',
        );
    }

    /* ==================================================================
     * Site-wide settings (1.3.14)
     * ================================================================*/

    /**
     * What every setting means while nothing is stored: the trail as it was.
     *
     * The labels are '' rather than the English word, so the translated label
     * keeps following the plugin language.
     *
     * @return array
     */
    public static function settings_defaults()
    {
        return array(
            // Between two crumbs. Empty falls back to '/'.
            'separator'      => '/',
            // First crumb. '' = the translated "Home".
            'home_label'     => '',
            // Text in front of the trail, e.g. "You are here:".
            'prefix'         => '',
            // Show the title of the post, page or product being viewed as the
            // last crumb. Off hides it from the visible trail only; the
            // BreadcrumbList JSON-LD keeps it, as Google asks.
            'show_current'   => true,
            // Before the name on an author or date archive. A %s marks where
            // the name goes; without one the name follows the text.
            'archive_prefix' => '',
            // Same, for the search term on the search results page. '' = the
            // translated "Search results for “…”".
            'search_prefix'  => '',
            // The 404 crumb. '' = the translated "Page not found".
            'label_404'      => '',
        );
    }

    /**
     * The stored settings, cleaned and completed with the defaults.
     *
     * @return array Same keys as settings_defaults().
     */
    public static function get_settings()
    {
        return self::sanitize_settings(get_option(self::OPTION, array()));
    }

    /**
     * Clean a settings array. Used by the settings form, the migration and
     * every read, so all three store and read the same shape.
     *
     * @param mixed $input Raw value.
     * @return array Same keys as settings_defaults().
     */
    public static function sanitize_settings($input)
    {
        $input    = is_array($input) ? $input : array();
        $defaults = self::settings_defaults();
        $clean    = array();

        foreach ($defaults as $key => $default) {
            if ('show_current' === $key) {
                $clean[$key] = array_key_exists($key, $input) ? !empty($input[$key]) : $default;
                continue;
            }
            $value       = (isset($input[$key]) && is_scalar($input[$key])) ? sanitize_text_field((string) $input[$key]) : $default;
            $clean[$key] = $value;
        }

        if ('' === $clean['separator']) {
            $clean['separator'] = $defaults['separator'];
        }

        return $clean;
    }

    /**
     * A label with its archive or search prefix.
     *
     * @param string $prefix Prefix, may hold %s where the value goes.
     * @param string $value  The name or search term.
     * @return string
     */
    private static function with_prefix($prefix, $value)
    {
        if (false !== strpos($prefix, '%s')) {
            return str_replace('%s', $value, $prefix);
        }

        return $prefix . ' ' . $value;
    }

    /**
     * A date archive's title without WordPress' "Month:" style prefix.
     *
     * @return string
     */
    private static function bare_date_title()
    {
        $no_prefix = '__return_empty_string';
        add_filter('get_the_archive_title_prefix', $no_prefix, PHP_INT_MAX);
        $title = wp_strip_all_tags(get_the_archive_title());
        remove_filter('get_the_archive_title_prefix', $no_prefix, PHP_INT_MAX);

        return $title;
    }

    /* ==================================================================
     * The shared trail — the single source both consumers read
     * ================================================================*/

    /**
     * The breadcrumb trail for a post, or for the current request.
     *
     * @param WP_Post|int|null $post Post to build the trail for. Null uses the
     *                               queried object on singular views, and the
     *                               archive/search/404 context otherwise.
     * @return array<int, array{label:string, url:string, type:string}> Empty on
     *         the front page (a trail there would be a lone duplicate "Home",
     *         which Google flags as an invalid breadcrumb). The last entry has
     *         an empty url: it is the current page and must not be a link.
     */
    public static function get_trail($post = null)
    {
        if (is_numeric($post)) {
            $post = get_post((int) $post);
        }

        if ($post === null) {
            $post = self::request_post();
        }

        $trail = ($post instanceof WP_Post)
            ? self::build_post_trail($post)
            : self::build_context_trail();

        /**
         * Filter the breadcrumb trail.
         *
         * Applied in the one place both the visible breadcrumb and the
         * BreadcrumbList JSON-LD read from, so a site that changes the trail
         * changes both at once and the two stay in sync.
         *
         * @since 1.3.7
         * @param array        $trail Entries of { label, url, type }.
         * @param WP_Post|null $post  Post the trail was built for, if any.
         */
        $trail = apply_filters('tamrank_breadcrumb_trail', $trail, $post instanceof WP_Post ? $post : null);

        return self::normalise($trail);
    }

    /**
     * The post the current request's trail is built for, if any.
     *
     * @return WP_Post|null
     */
    private static function request_post()
    {
        $post = null;

        if (is_singular()) {
            $queried = get_queried_object();
            if ($queried instanceof WP_Post) {
                $post = $queried;
            }
        } elseif (defined('REST_REQUEST') && REST_REQUEST) {
            // A REST request has no query context, so is_singular() is false and
            // the trail would fall through to the archive branch and come back
            // empty. That is exactly what the block editor does when it previews
            // the breadcrumb block: it posts to /wp/v2/block-renderer/, and that
            // controller sets $GLOBALS['post'] from its post_id parameter but
            // sets up no query. Reading that global here is what makes the
            // preview show the real trail — and it lives in the shared resolver,
            // not in the block, so the shortcode and the widget behave the same
            // in a REST render too. Frontend page loads never reach this branch.
            $global_post = get_post();
            if ($global_post instanceof WP_Post) {
                $post = $global_post;
            }
        }

        return $post;
    }

    /**
     * Trail for a single post, page, product or custom post type item.
     *
     * This is the logic that used to live inside build_breadcrumb_schema();
     * behaviour is unchanged apart from the WP_Error guard noted below.
     *
     * @param WP_Post $post Post object.
     * @return array
     */
    private static function build_post_trail(WP_Post $post)
    {
        // No breadcrumb on the homepage: it is the root, so a trail has no
        // meaning and would produce a duplicate "Home" entry (Google marks that
        // as an invalid breadcrumb).
        $front_page_id = (int) get_option('page_on_front');
        if ($front_page_id && (int) $post->ID === $front_page_id) {
            return array();
        }

        $trail = array(self::home_entry());

        if ($post->post_type === 'post') {
            // Blog posts: add the category, or a custom taxonomy term.
            $breadcrumb_term = null;

            // Step 1: the primary category (Yoast, Rank Math or AIOSEO, else
            // the first category). Same helper as %category%, so the trail and
            // the title never name two different categories.
            $breadcrumb_term = tamrank_get_primary_category_term($post->ID);

            // Step 2: fall back to custom taxonomies (clusters, etc.).
            if (!$breadcrumb_term) {
                $taxonomies = get_object_taxonomies($post->post_type, 'objects');
                foreach ($taxonomies as $tax_slug => $tax_obj) {
                    if ($tax_slug === 'post_tag' || $tax_slug === 'post_format' || !$tax_obj->public) {
                        continue;
                    }
                    $terms = get_the_terms($post->ID, $tax_slug);
                    if (!empty($terms) && !is_wp_error($terms)) {
                        $breadcrumb_term = $terms[0];
                        break;
                    }
                }
            }

            if ($breadcrumb_term) {
                foreach (self::term_hierarchy($breadcrumb_term) as $term) {
                    if (!self::crumb_term_is_public($term)) {
                        continue;
                    }
                    $term_link = get_term_link($term);
                    if (!is_wp_error($term_link)) {
                        $trail[] = array(
                            'label' => $term->name,
                            'url'   => $term_link,
                            'type'  => 'term',
                        );
                    }
                }
            }
        } elseif ($post->post_type === 'page') {
            // Pages: add the parent pages (hierarchy).
            $ancestors = get_post_ancestors($post->ID);

            if (!empty($ancestors)) {
                // Ancestors come back closest-parent-first.
                $ancestors = array_reverse($ancestors);

                foreach ($ancestors as $ancestor_id) {
                    $ancestor = get_post($ancestor_id);
                    if (self::crumb_post_is_public($ancestor)) {
                        $trail[] = array(
                            'label' => get_the_title($ancestor),
                            'url'   => get_permalink($ancestor),
                            'type'  => 'ancestor',
                        );
                    }
                }
            }
        } elseif ($post->post_type === 'product' && function_exists('wc_get_product')) {
            // WooCommerce products: add the primary product category, read
            // from Yoast, Rank Math or AIOSEO like the post crumb (1.3.14, B2).
            $primary_cat = tamrank_get_primary_category_term($post->ID, 'product_cat');

            if ($primary_cat) {
                foreach (self::term_hierarchy($primary_cat) as $term) {
                    if (!self::crumb_term_is_public($term)) {
                        continue;
                    }
                    // The schema builder used to pass get_term_link() straight
                    // through here without an is_wp_error() check, unlike the
                    // post branch above. A broken product category would have
                    // put a WP_Error object in the JSON-LD; it would now also
                    // land in the visible markup. Guarded, like the post branch.
                    $term_link = get_term_link($term);
                    if (!is_wp_error($term_link)) {
                        $trail[] = array(
                            'label' => $term->name,
                            'url'   => $term_link,
                            'type'  => 'term',
                        );
                    }
                }
            }
        } else {
            // Custom post types: add the archive link when there is one.
            $post_type_obj = get_post_type_object($post->post_type);

            if ($post_type_obj && $post_type_obj->has_archive) {
                $archive_link = get_post_type_archive_link($post->post_type);

                if ($archive_link) {
                    $trail[] = array(
                        'label' => $post_type_obj->labels->name,
                        'url'   => $archive_link,
                        'type'  => 'archive',
                    );
                }
            }
        }

        // The current page is always last and never a link (Google's guideline).
        $trail[] = array(
            'label' => get_the_title($post),
            'url'   => '',
            'type'  => 'current',
        );

        return $trail;
    }

    /**
     * Trail for the non-singular views: archives, search, 404.
     *
     * These have no BreadcrumbList counterpart — the schema renderer only ever
     * runs on singular posts — so nothing here can desync the JSON-LD.
     *
     * @return array
     */
    private static function build_context_trail()
    {
        if (is_front_page()) {
            return array();
        }

        $settings = self::get_settings();
        $trail    = array(self::home_entry());

        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $hierarchy = self::term_hierarchy($term);
                $last      = array_pop($hierarchy);

                foreach ($hierarchy as $ancestor) {
                    if (!self::crumb_term_is_public($ancestor)) {
                        continue;
                    }
                    $link = get_term_link($ancestor);
                    if (!is_wp_error($link)) {
                        $trail[] = array(
                            'label' => $ancestor->name,
                            'url'   => $link,
                            'type'  => 'term',
                        );
                    }
                }

                if ($last) {
                    $trail[] = array(
                        'label' => $last->name,
                        'url'   => '',
                        'type'  => 'current',
                    );
                }
            }
        } elseif (is_post_type_archive()) {
            $post_type_obj = get_queried_object();
            if ($post_type_obj && isset($post_type_obj->labels->name)) {
                $trail[] = array(
                    'label' => $post_type_obj->labels->name,
                    'url'   => '',
                    'type'  => 'current',
                );
            }
        } elseif (is_home()) {
            // The blog index on a site with a static front page.
            $blog_page_id = (int) get_option('page_for_posts');
            $trail[]      = array(
                'label' => $blog_page_id ? get_the_title($blog_page_id) : tamrank__('breadcrumb_blog', 'Blog'),
                'url'   => '',
                'type'  => 'current',
            );
        } elseif (is_author()) {
            $author = get_queried_object();
            if ($author instanceof WP_User) {
                $trail[] = array(
                    'label' => '' !== $settings['archive_prefix']
                        ? self::with_prefix($settings['archive_prefix'], $author->display_name)
                        : $author->display_name,
                    'url'   => '',
                    'type'  => 'current',
                );
            }
        } elseif (is_search()) {
            $trail[] = array(
                'label' => '' !== $settings['search_prefix']
                    ? self::with_prefix($settings['search_prefix'], get_search_query())
                    /* translators: %s: the search term the visitor typed. */
                    : sprintf(tamrank__('breadcrumb_search_results', 'Search results for “%s”'), get_search_query()),
                'url'   => '',
                'type'  => 'current',
            );
        } elseif (is_404()) {
            $trail[] = array(
                'label' => '' !== $settings['label_404'] ? $settings['label_404'] : tamrank__('breadcrumb_not_found', 'Page not found'),
                'url'   => '',
                'type'  => 'current',
            );
        } elseif (is_date()) {
            $trail[] = array(
                'label' => '' !== $settings['archive_prefix']
                    ? self::with_prefix($settings['archive_prefix'], self::bare_date_title())
                    : wp_strip_all_tags(get_the_archive_title()),
                'url'   => '',
                'type'  => 'current',
            );
        }

        // Only the "Home" entry left means we had nothing to say about this
        // view; a lone Home crumb is noise, so render nothing at all.
        return (count($trail) > 1) ? $trail : array();
    }

    /**
     * The "Home" entry every trail starts with.
     *
     * @return array
     */
    private static function home_entry()
    {
        $settings = self::get_settings();

        return array(
            // Same key the HTML sitemap uses for its homepage group — one word,
            // one translation. A label set under Technical SEO (or taken over
            // from Yoast, Rank Math or AIOSEO) wins, here and therefore in the
            // BreadcrumbList JSON-LD as well.
            'label' => '' !== $settings['home_label'] ? $settings['home_label'] : tamrank__('frontend_home', 'Home'),
            'url'   => home_url('/'),
            'type'  => 'home',
        );
    }

    /**
     * May this post appear as a crumb the visitor (and Google) can follow?
     *
     * A breadcrumb is navigation: every link in it is a promise that the
     * destination exists and is public. Without this guard the trail happily
     * linked a concept, een prive pagina, een prullenbakitem, een
     * wachtwoordpagina of een op noindex gezette pagina — met /?page_id=N-URL's
     * erbij, want een niet-gepubliceerde ouder heeft geen mooie permalink. Die
     * kruimels stonden ook in de BreadcrumbList JSON-LD, dus ze lekten
     * rechtstreeks naar Google.
     *
     * De eerste twee uitsluitingen zijn precies wat de sitemap al doet
     * (includes/sitemap.php:531 post_status=publish en :537 noindex); de derde
     * is de wachtwoordpagina, die geen sitemapequivalent heeft maar in een
     * breadcrumb net zo goed een dood pad is.
     *
     * Alleen de uitgesloten kruimel valt weg, niet de keten erboven: een
     * publieke grootouder blijft een geldig, bereikbaar pad en die weggooien
     * kost de bezoeker echte navigatie. Zo doet de sitemap het ook — die slaat
     * per URL over en cascadeert niet.
     *
     * @param WP_Post|null $post Kandidaat-voorouder.
     * @return bool
     */
    private static function crumb_post_is_public($post)
    {
        if (!$post instanceof WP_Post) {
            return false;
        }

        if ($post->post_status !== 'publish') {
            return false;
        }

        if ($post->post_password !== '') {
            return false;
        }

        return get_post_meta($post->ID, '_tam_rank_noindex', true) != '1';
    }

    /**
     * May this term appear as a linked crumb?
     *
     * Same rule as includes/sitemap.php:720. Applies to linked ancestor terms
     * only — the current view's own term is the page you are on and always
     * keeps its (unlinked) crumb, exactly like a noindex post keeps its own.
     *
     * @param WP_Term|mixed $term Kandidaat-term.
     * @return bool
     */
    private static function crumb_term_is_public($term)
    {
        if (!$term instanceof WP_Term) {
            return false;
        }

        return get_term_meta($term->term_id, '_tam_rank_noindex', true) != '1';
    }

    /**
     * A term plus its ancestors, outermost first.
     *
     * @param WP_Term $term Term to walk up from.
     * @return WP_Term[]
     */
    private static function term_hierarchy($term)
    {
        $hierarchy = array();
        $current   = $term;
        $taxonomy  = $term->taxonomy;
        // Cyclic term parents exist in the wild; stop the walk if we revisit one.
        $seen = array();

        while ($current instanceof WP_Term && !isset($seen[$current->term_id])) {
            $seen[$current->term_id] = true;
            array_unshift($hierarchy, $current);

            if (!$current->parent) {
                break;
            }

            $parent = get_term($current->parent, $taxonomy);
            if (!$parent || is_wp_error($parent)) {
                break;
            }
            $current = $parent;
        }

        return $hierarchy;
    }

    /**
     * Drop malformed entries and force the value types.
     *
     * Runs after the tamrank_breadcrumb_trail filter, so a third party cannot
     * push an object or a null into either consumer.
     *
     * @param mixed $trail Raw trail.
     * @return array
     */
    private static function normalise($trail)
    {
        if (!is_array($trail)) {
            return array();
        }

        $clean = array();
        foreach ($trail as $entry) {
            if (!is_array($entry) || !isset($entry['label'])) {
                continue;
            }
            $label = is_scalar($entry['label']) ? trim((string) $entry['label']) : '';
            if ($label === '') {
                continue;
            }
            $url = (isset($entry['url']) && is_scalar($entry['url'])) ? (string) $entry['url'] : '';

            $clean[] = array(
                'label' => $label,
                'url'   => $url,
                'type'  => (isset($entry['type']) && is_scalar($entry['type'])) ? (string) $entry['type'] : '',
            );
        }

        return $clean;
    }

    /* ==================================================================
     * Rendering
     * ================================================================*/

    /**
     * The breadcrumb markup for the current request.
     *
     * @param array $atts Attributes, see get_defaults().
     * @return string HTML, or an empty string when there is no trail.
     */
    public static function render($atts = array())
    {
        $atts     = shortcode_atts(self::get_defaults(), (array) $atts, 'tamrank_breadcrumb');
        $trail    = self::get_trail();
        $settings = self::get_settings();

        if (empty($trail)) {
            return '';
        }

        // "Show the current page" off (1.3.14): drop the title of the post,
        // page or product being viewed from the visible trail, as Rank Math's
        // "Hide Post Title" and AIOSEO's "Show Current Item" do. The crumb
        // before it then stays a link. Archives, search and 404 keep their last
        // crumb: it is the only one that says where the visitor is. get_trail()
        // is untouched, so the BreadcrumbList JSON-LD keeps the current page.
        $current_hidden = false;
        if (empty($settings['show_current']) && count($trail) > 1 && self::request_post() instanceof WP_Post) {
            $last = end($trail);
            if ('current' === $last['type']) {
                array_pop($trail);
                $current_hidden = true;
            }
        }

        $nav_class = 'tamrank-breadcrumb';
        if (!empty($atts['class'])) {
            $nav_class .= ' ' . sanitize_html_class($atts['class']);
        }

        $separator = (string) $atts['separator'];

        // Flat <nav> with inline spans, not <nav><ol><li>. The plugin ships no
        // CSS, and an unstyled <ol> inherits the theme's list rules: on Divi the
        // trail comes out as a vertical numbered list. Yoast and Rank Math both
        // emit a flat chain for the same reason — it reads correctly in any
        // theme without a single line of stylesheet. Themes that want list
        // semantics can rebuild the markup from tamrank_get_breadcrumb_trail().
        $html = '<nav class="' . esc_attr($nav_class) . '" aria-label="' . esc_attr(tamrank__('breadcrumb_aria_label', 'Breadcrumb')) . '">';

        // Text in front of the trail ("You are here:"), the way Yoast and Rank
        // Math print theirs: before the first crumb, without a separator.
        if ('' !== $settings['prefix']) {
            $html .= '<span class="tamrank-breadcrumb__prefix">' . esc_html($settings['prefix']) . '</span> ';
        }

        $last_index = count($trail) - 1;
        foreach ($trail as $index => $entry) {
            $is_current = ($index === $last_index) && !$current_hidden;

            if ($index > 0 && $separator !== '') {
                $html .= ' <span class="tamrank-breadcrumb__separator" aria-hidden="true">' . esc_html($separator) . '</span> ';
            }

            $item_class = 'tamrank-breadcrumb__item';
            if ($is_current) {
                $item_class .= ' tamrank-breadcrumb__item--current';
            }

            $html .= '<span class="' . esc_attr($item_class) . '">';

            if ($entry['url'] !== '' && !$is_current) {
                $html .= '<a class="tamrank-breadcrumb__link" href="' . esc_url($entry['url']) . '">' . esc_html($entry['label']) . '</a>';
            } else {
                $html .= '<span class="tamrank-breadcrumb__current" aria-current="page">' . esc_html($entry['label']) . '</span>';
            }

            $html .= '</span>';
        }

        $html .= '</nav>';

        return $html;
    }
}

/**
 * The breadcrumb trail as plain data.
 *
 * Both the visible breadcrumb and the BreadcrumbList JSON-LD read this
 * function; nothing else may compute a trail of its own.
 *
 * @since 1.3.7
 * @param WP_Post|int|null $post Post to build the trail for, or null for the
 *                               current request.
 * @return array<int, array{label:string, url:string, type:string}> The last
 *         entry is the current page and carries an empty url.
 */
function tamrank_get_breadcrumb_trail($post = null)
{
    if (!class_exists('TamRank_Breadcrumbs')) {
        return array();
    }

    return TamRank_Breadcrumbs::get_trail($post);
}

/**
 * Fill WooCommerce's BreadcrumbList when it has fewer than two items.
 *
 * TamRank prints no list of its own on a page that already has one, so a list
 * cut down to "Home" by a theme or a filter leaves the page without a path once
 * the background scan has seen it. The list stays Woo's: only its items change,
 * and a list of two or more items is left alone.
 *
 * @since 1.3.15
 * @param array $markup The BreadcrumbList WooCommerce is about to print.
 * @return array
 */
function tamrank_fill_woo_breadcrumblist($markup)
{
    // An empty list is a plugin that suppresses Woo's: leave it empty.
    if (!is_array($markup) || array() === $markup || (isset($markup['itemListElement']) && count((array) $markup['itemListElement']) >= 2)) {
        return $markup;
    }

    // Beside another SEO plugin TamRank leaves BreadcrumbList alone (1.3.12).
    if (tamrank_coexist_steps_aside()) {
        return $markup;
    }

    // The shop is a page: as an archive it has no trail beyond Home.
    $shop_id = tamrank_get_shop_page_id_for_context();

    // A post (or the shop page) with TamRank's schema switched off keeps what
    // Woo made of it. Same test as TAMRANK_Schema_Render::is_schema_enabled(),
    // filter included.
    $post_id = is_singular() ? (int) get_queried_object_id() : (int) $shop_id;
    if ($post_id) {
        $enabled = get_post_meta($post_id, 'tamrank_schema_enabled', true);
        $enabled = '' === $enabled ? true : (bool) $enabled;
        if (!apply_filters('tamrank_schema_enabled', $enabled, $post_id) || 'geen' === get_post_meta($post_id, 'tamrank_schema_bron', true)) {
            return $markup;
        }
    }

    $trail = array_values(tamrank_get_breadcrumb_trail($shop_id ? $shop_id : null));
    if (count($trail) < 2) {
        return $markup;
    }

    // Woo's form: the last item has the page's own address, so without a sort
    // order, a variation's attributes or a page number. A view without a post or
    // term of its own (search, author, date) keeps the @id Woo gave its last item.
    $object = $shop_id ? get_post($shop_id) : get_queried_object();
    $here   = '';
    if ($object instanceof WP_Post) {
        $here = (string) get_permalink($object);
    } elseif ($object instanceof WP_Term) {
        $link = get_term_link($object);
        $here = is_wp_error($link) ? '' : $link;
    }
    if ('' === $here && !empty($markup['itemListElement'])) {
        $woo_items = array_values((array) $markup['itemListElement']);
        $woo_last  = end($woo_items);
        if (is_array($woo_last) && isset($woo_last['item']['@id']) && is_string($woo_last['item']['@id'])) {
            $here = $woo_last['item']['@id'];
        }
    }

    $last  = count($trail) - 1;
    $items = array();
    foreach ($trail as $i => $entry) {
        // The trail is HTML text, JSON-LD is not: see build_breadcrumb_schema().
        $item = array('name' => html_entity_decode($entry['label'], ENT_QUOTES, get_bloginfo('charset')));
        // Only the last crumb is the page itself; an unlinked crumb in between
        // gets no @id rather than the page's (two items, one @id).
        $url = '' !== $entry['url'] ? $entry['url'] : ($i === $last ? $here : '');
        if ('' !== $url) {
            $item['@id'] = $url;
        }
        $items[] = array('@type' => 'ListItem', 'position' => $i + 1, 'item' => $item);
    }
    $markup['itemListElement'] = $items;

    return $markup;
}
add_filter('woocommerce_structured_data_breadcrumblist', 'tamrank_fill_woo_breadcrumblist', 99);

/**
 * Return the breadcrumb markup for the current request.
 *
 * @since 1.3.7
 * @param array $atts Same attributes as the [tamrank_breadcrumb] shortcode.
 * @return string HTML, already escaped. Empty on the homepage.
 */
function tamrank_get_the_breadcrumbs($atts = array())
{
    if (!class_exists('TamRank_Breadcrumbs')) {
        return '';
    }

    return TamRank_Breadcrumbs::render($atts);
}

/**
 * Echo the breadcrumbs.
 *
 * Template usage: <?php tamrank_the_breadcrumbs(); ?>
 *
 * @since 1.3.7
 * @param array $atts Same attributes as the [tamrank_breadcrumb] shortcode.
 */
function tamrank_the_breadcrumbs($atts = array())
{
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is assembled in TamRank_Breadcrumbs::render(), where every URL goes through esc_url() and every label through esc_html().
    echo tamrank_get_the_breadcrumbs($atts);
}
