<?php
/**
 * Tam Rank™ URL bases
 *
 * Four switches, all off by default, that take a fixed part out of the URL:
 *
 *  - category:            /category/shoes/         -> /shoes/
 *  - product_cat:         /product-category/shoes/ -> /shoes/   (WooCommerce)
 *  - product:             /product/red-shoe/       -> /red-shoe/ (WooCommerce)
 *  - product_cat_parents: /product-category/clothing/coats/ -> /product-category/coats/
 *    (WooCommerce; with product_cat on as well: /coats/). Rank Math's
 *    "Remove parent slugs".
 *
 * The main reason this exists is the move from Rank Math: a site that strips
 * these bases there loses every category and product URL the moment it
 * switches to TamRank. The migration turns the switches on for such a site.
 *
 * How it works:
 *  - Terms get explicit rewrite rules for their full path (so sub-categories,
 *    /page/N/ and feeds work), placed in front of the page and post rules.
 *  - Products are resolved in the `request` filter: a root URL that WordPress
 *    could not match to a page or post, but that is a product slug, becomes
 *    that product. No rule per product, so a large shop costs nothing extra.
 *  - A page or post always wins. A term or product whose stripped address
 *    would be taken by one keeps its base, and the settings screen counts
 *    these collisions. Order for the rest: products lose to stripped terms,
 *    product categories lose to blog categories.
 *  - The old address redirects (301) to the new one, pagination and feeds
 *    included. Switch it off again and the stripped address redirects back.
 *  - Without parent slugs a product category is matched on its own slug,
 *    which is unique in the taxonomy. Its full path keeps a rule too, so the
 *    old address still resolves and redirects.
 *
 * Which terms and products collide is decided once, when the rewrite rules
 * are built, and stored in STATE_OPTION. Links and rules read that same
 * snapshot, so they can never disagree.
 *
 * @package TamRank
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Url_Bases
{
    /** The four switches. */
    const OPTION = 'tam_rank_url_bases';

    /** Snapshot of the built rules: signature, collisions, switches ever used. */
    const STATE_OPTION = 'tamrank_url_bases_state';

    /** Terms per alternation in one rewrite rule; keeps each regex small. */
    const CHUNK = 100;

    /** Marks a browser that just got the redirect of a bare sub-category slug. */
    const LOOP_COOKIE = 'tamrank_url_hop';

    /** First path segments WordPress itself answers; never handed to a term or product. */
    const RESERVED = array('feed', 'page', 'comments', 'search', 'author', 'embed', 'trackback', 'wp-json', 'wp-admin', 'wp-content', 'wp-includes', 'wp-login.php', 'sitemap.xml', 'robots.txt', 'attachment', 'type');

    /** @var TamRank_Url_Bases|null */
    private static $instance = null;

    /** @var int Above zero the link filters hand links back as they came (raw_base()). */
    private static $raw = 0;

    /** @var bool A flush is queued for shutdown. */
    private $flush_queued = false;

    /** @var array|null Snapshot built during this request's rule generation. */
    private $building = null;

    /** @var array|null root_paths() of this request: paths no page or post holds. */
    private $root_paths = null;

    /** @var array<string,int> Page and post paths at the root => post ID. */
    private $post_paths = array();

    /**
     * Per-request answers of signature() and is_active(), valid while inputs()
     * returns the same. The link filters ask both for every term in a list (a
     * category widget with 5,000 terms asked them ~15,000 times).
     *
     * @var array{inputs?:array,signature?:string,active?:array<string,bool>}
     */
    private static $memo = array();

    /** @var array{0?:mixed,1?:array<string,bool>} get_settings() for one stored value. */
    private static $settings_memo = array();

    /** @var array<string,array{0:array,1:array<int,int>}> Collision list => flipped set, per key. */
    private static $collision_memo = array();

    public function __construct()
    {
        self::$instance = $this;

        add_filter('category_rewrite_rules', array($this, 'category_rules'));
        add_filter('product_cat_rewrite_rules', array($this, 'product_cat_rules'));
        add_action('generate_rewrite_rules', array($this, 'store_snapshot'));

        add_filter('term_link', array($this, 'filter_term_link'), 20, 3);
        add_filter('post_type_link', array($this, 'filter_product_link'), 20, 2);
        add_filter('request', array($this, 'filter_request'));
        add_action('template_redirect', array($this, 'maybe_redirect'), 0);

        add_action('add_option_' . self::OPTION, array($this, 'on_option_added'), 10, 2);
        add_action('update_option_' . self::OPTION, array($this, 'on_option_changed'), 10, 2);
        add_action('delete_option_' . self::OPTION, array($this, 'queue_flush'));

        add_action('created_term', array($this, 'on_term_changed'), 10, 3);
        add_action('edited_term', array($this, 'on_term_changed'), 10, 3);
        add_action('delete_term', array($this, 'on_term_changed'), 10, 3);
        add_action('wp_insert_post', array($this, 'on_post_saved'), 10, 2);
        add_action('transition_post_status', array($this, 'on_post_status_changed'), 10, 3);
        add_action('post_updated', array($this, 'on_post_updated'), 10, 3);
        add_action('deleted_post', array($this, 'on_post_removed'), 10, 2);
        add_action('trashed_post', array($this, 'on_post_removed'));

        // Self-heal: rules built without this class (plugin activation runs
        // before init, deactivation flushes without it) are rebuilt once.
        add_action('init', array($this, 'maybe_rebuild'), 99);
        // Another plugin that rewrites the same bases (Rank Math, Yoast)
        // flushes on its way out with its own filters still on. Those rules
        // stay until the next build, so the next request rebuilds them.
        add_action('deactivated_plugin', array($this, 'on_plugin_deactivated'));

        // "Take over from Rank Math" on the settings screen, for a site that
        // ran the wizard before this could be taken over.
        add_action('admin_post_tamrank_adopt_url_bases', array($this, 'handle_adopt'));
    }

    /**
     * Rank Math's URL switches this site has not taken over yet.
     *
     * @return string[] Keys of get_defaults().
     */
    public static function pending_from_rank_math()
    {
        // Cheap gate: no Rank Math settings, nothing to load.
        $general = get_option('rank-math-options-general');
        if (empty($general) || !is_array($general)) {
            return array();
        }
        if (!class_exists('TamRank_Settings_Migrator')) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-migrator.php';
        }
        $migrator = new TamRank_Settings_Migrator('rankmath');
        return $migrator->pending_url_bases();
    }

    /**
     * Rank Math's URL switches TamRank does not take over on this site.
     *
     * @return string[] Keys of get_defaults().
     */
    public static function held_from_rank_math()
    {
        $general = get_option('rank-math-options-general');
        if (empty($general) || !is_array($general)) {
            return array();
        }
        if (!class_exists('TamRank_Settings_Migrator')) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-migrator.php';
        }
        $migrator = new TamRank_Settings_Migrator('rankmath');
        return $migrator->held_url_bases();
    }

    public function handle_adopt()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(tamrank__('error_permission_denied', 'You do not have permission for this action.')), 403);
        }
        check_admin_referer('tamrank_adopt_url_bases');
        if (!class_exists('TamRank_Settings_Migrator')) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-settings-migrator.php';
        }
        $migrator = new TamRank_Settings_Migrator('rankmath');
        // Only after the URL guard measured this exact takeover and found no
        // address that would change (the button runs it first, see
        // tamrank-url-guard.js). Without that measurement nothing is written.
        $verdict = class_exists('TamRank_Url_Guard') ? TamRank_Url_Guard::verdict($migrator->url_bases_target(), 'rankmath') : null;
        if (null === $verdict || $verdict['changed'] > 0) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'tam-rank-settings', 'tamrank_url_bases_adopted' => 'guard'),
                admin_url('admin.php')
            ) . '#technical');
            exit;
        }
        $keys = $migrator->adopt_url_bases();
        wp_safe_redirect(add_query_arg(
            array('page' => 'tam-rank-settings', 'tamrank_url_bases_adopted' => $keys ? '1' : '0'),
            admin_url('admin.php')
        ) . '#technical');
        exit;
    }

    /**
     * @return TamRank_Url_Bases|null
     */
    public static function instance()
    {
        return self::$instance;
    }

    /* ---------------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------------ */

    /**
     * @return array<string,bool>
     */
    public static function get_defaults()
    {
        return array(
            'category'            => false,
            'product_cat'         => false,
            'product'             => false,
            'product_cat_parents' => false,
            // Not a switch: set when the switches were taken over from Rank
            // Math, so collisions are settled the way Rank Math settled them.
            'rank_math_order'     => false,
        );
    }

    /** The keys of get_defaults() that take something out of a URL. */
    const SWITCHES = array('category', 'product_cat', 'product', 'product_cat_parents');

    /**
     * Settle collisions the way Rank Math does: product, then product
     * category, then blog category, then page or post. Only after a takeover
     * from Rank Math, so an address keeps showing what it showed there.
     *
     * @return bool
     */
    public static function follows_rank_math()
    {
        $settings = self::get_settings();
        return !empty($settings['rank_math_order']);
    }

    /**
     * The stored switches, merged over the defaults.
     *
     * @return array<string,bool>
     */
    public static function get_settings()
    {
        $stored = get_option(self::OPTION, array());
        if (isset(self::$settings_memo[1]) && self::$settings_memo[0] === $stored) {
            return self::$settings_memo[1];
        }
        $raw    = $stored;
        $stored = is_array($stored) ? $stored : array();
        $out    = array();
        foreach (self::get_defaults() as $key => $default) {
            $out[$key] = array_key_exists($key, $stored) ? (bool) $stored[$key] : $default;
        }
        self::$settings_memo = array($raw, $out);
        return $out;
    }

    /**
     * Sanitizer for register_setting() and every other writer.
     *
     * An absent key keeps its stored value: the settings form posts a hidden
     * zero for every switch it renders, so absence means "not on this form"
     * (the WooCommerce rows are not rendered without WooCommerce).
     *
     * @param mixed $input
     * @return array<string,bool>
     */
    public static function sanitize($input)
    {
        $input  = is_array($input) ? $input : array();
        $stored = self::get_settings();
        $out    = array();
        foreach (self::get_defaults() as $key => $default) {
            $out[$key] = array_key_exists($key, $input) ? (bool) $input[$key] : $stored[$key];
        }
        return $out;
    }

    /**
     * Can this switch work on this site at all? Needs pretty permalinks, and
     * for the WooCommerce ones WooCommerce plus a plain base (a product base
     * with %product_cat% in it is left alone).
     *
     * @param string $key category|product_cat|product|product_cat_parents
     * @return bool
     */
    public static function is_supported($key)
    {
        if ('' === (string) get_option('permalink_structure')) {
            return false;
        }
        if ('category' === $key) {
            return taxonomy_exists('category');
        }
        if ('rank_math_order' === $key) {
            return true;
        }
        if (!function_exists('wc_get_permalink_structure')) {
            return false;
        }
        if ('product_cat' === $key || 'product_cat_parents' === $key) {
            return taxonomy_exists('product_cat') && '' !== self::base('product_cat');
        }
        if ('product' === $key) {
            return post_type_exists('product') && '' !== self::base('product');
        }
        return false;
    }

    /**
     * Is the switch on and usable?
     *
     * @param string $key
     * @return bool
     */
    public static function is_active($key)
    {
        self::check_memo();
        if (!isset(self::$memo['active'][$key])) {
            $settings = self::get_settings();
            self::$memo['active'][$key] = !empty($settings[$key]) && self::is_supported($key);
        }
        return self::$memo['active'][$key];
    }

    /**
     * What is_active(), base() and signature() read, cheap to fetch. Options are
     * read with get_option(), so a pre_option_ preview (TamRank_Url_Guard) or a
     * language plugin's option filter changes the inputs and the memo with it.
     * The registrations cover a call before WooCommerce registered its types.
     *
     * @return array
     */
    private static function memo_inputs()
    {
        return array(
            get_option(self::OPTION, array()),
            (string) get_option('permalink_structure'),
            get_option('category_base'),
            get_option('woocommerce_permalinks'),
            function_exists('wc_get_permalink_structure'),
            taxonomy_exists('category'),
            taxonomy_exists('product_cat'),
            post_type_exists('product'),
        );
    }

    /** Drop the per-request memo when its inputs changed. */
    private static function check_memo()
    {
        $inputs = self::memo_inputs();
        if (!isset(self::$memo['inputs']) || self::$memo['inputs'] !== $inputs) {
            self::$memo = array('inputs' => $inputs, 'active' => array());
        }
    }

    /**
     * The collision list of one key as a set (term or post ID => index), built
     * once per list instead of an array_map() and in_array() per link.
     *
     * @param array  $state get_state()
     * @param string $key   category|product_cat|product
     * @return array<int,int>
     */
    private static function collision_set(array $state, $key)
    {
        $list = isset($state['collisions'][$key]) ? (array) $state['collisions'][$key] : array();
        if (isset(self::$collision_memo[$key]) && self::$collision_memo[$key][0] === $list) {
            return self::$collision_memo[$key][1];
        }
        $set = array_flip(array_map('intval', $list));
        self::$collision_memo[$key] = array($list, $set);
        return $set;
    }

    /**
     * The base that is taken out, without slashes: 'category',
     * 'product-category', 'product'. Empty when there is no plain base.
     *
     * @param string $key
     * @return string
     */
    public static function base($key)
    {
        if ('category' === $key) {
            $base = (string) get_option('category_base');
            return '' !== trim($base, '/') ? trim($base, '/') : 'category';
        }
        if (!function_exists('wc_get_permalink_structure')) {
            return '';
        }
        $wc   = wc_get_permalink_structure();
        $slug = 'product' === $key ? $wc['product_rewrite_slug'] : $wc['category_rewrite_slug'];
        $slug = trim((string) $slug, '/');
        // A product base may end in %product_cat% ('/shop/%product_cat%/'):
        // the part before it comes out and the category path stays, as Rank
        // Math does. Anything else with a % in it is left alone.
        if ('product' === $key && '%product_cat%' === substr($slug, -13)) {
            $slug = trim(substr($slug, 0, -13), '/');
        }
        if ('' === $slug || false !== strpos($slug, '%')) {
            return '';
        }
        return $slug;
    }

    /** Does the product base end in %product_cat% ('/shop/%product_cat%/')? */
    public static function product_base_has_category()
    {
        if (!function_exists('wc_get_permalink_structure')) {
            return false;
        }
        $wc = wc_get_permalink_structure();
        return false !== strpos((string) $wc['product_rewrite_slug'], '%product_cat%');
    }

    /**
     * Every item that shares its address with something else, for the
     * settings card, the takeover notice and the migration report: terms and
     * products that keep their base, and pages or posts a stripped item
     * hides (only after a Rank Math takeover, as in Rank Math).
     *
     * @param array|null $snapshot A preview(); the stored state when null.
     * @return array<int,array{text:string,edit:string}>
     */
    public static function collision_items($snapshot = null)
    {
        $state = is_array($snapshot) && $snapshot ? $snapshot : self::get_state();
        $kinds = array(
            'category'    => tamrank__('url_bases_kind_category', 'Category'),
            'product_cat' => tamrank__('url_bases_kind_product_cat', 'Product category'),
            'product'     => tamrank__('url_bases_kind_product', 'Product'),
            'page'        => tamrank__('url_bases_kind_page', 'Page'),
            'post'        => tamrank__('url_bases_kind_post', 'Post'),
        );
        /* translators: 1: kind and name, 2: URL */
        $kept   = tamrank__('url_bases_item_kept_base', '%1$s keeps its base because another item has the shorter address: %2$s');
        /* translators: 1: kind and name, 2: URL */
        $hidden = tamrank__('url_bases_item_shadowed', '%1$s is not reachable at %2$s because a product or category has that address, as in Rank Math. Give it another slug to make it reachable.');
        $items  = array();
        foreach (array('product_cat', 'category') as $taxonomy) {
            foreach ((array) ($state['collisions'][$taxonomy] ?? array()) as $term_id) {
                $term = get_term((int) $term_id, $taxonomy);
                if (!$term instanceof WP_Term) {
                    continue;
                }
                $items[] = array(
                    'text' => sprintf($kept, $kinds[$taxonomy] . ' "' . $term->name . '"', self::kept_term_link($term)),
                    // Built here: the report is also written without a logged-in user.
                    'edit' => admin_url('term.php?taxonomy=' . $taxonomy . '&tag_ID=' . (int) $term->term_id),
                );
            }
        }
        foreach ((array) ($state['collisions']['product'] ?? array()) as $post_id) {
            $post = get_post((int) $post_id);
            if ($post) {
                $items[] = array(
                    'text' => sprintf($kept, $kinds['product'] . ' "' . $post->post_title . '"', home_url(user_trailingslashit(self::base('product') . '/' . $post->post_name, 'single'))),
                    'edit' => admin_url('post.php?post=' . (int) $post->ID . '&action=edit'),
                );
            }
        }
        foreach ((array) ($state['shadowed'] ?? array()) as $post_id) {
            $post = get_post((int) $post_id);
            if ($post) {
                $items[] = array(
                    'text' => sprintf($hidden, ('post' === $post->post_type ? $kinds['post'] : $kinds['page']) . ' "' . $post->post_title . '"', get_permalink($post)),
                    'edit' => admin_url('post.php?post=' . (int) $post->ID . '&action=edit'),
                );
            }
        }
        return $items;
    }

    /**
     * The address a term has while it keeps its base. Built here and not read
     * from get_term_link(): the report asks before the rules are stored.
     *
     * @param WP_Term $term
     * @return string
     */
    private static function kept_term_link(WP_Term $term)
    {
        // Built by hand: during a migration the source plugin's own link
        // filters are still on.
        $self = self::$instance;
        $path = 'product_cat' === $term->taxonomy && self::is_active('product_cat_parents') ? $term->slug
            : ($self ? $self->term_paths_for($term) : $term->slug);
        $front = 'category' === $term->taxonomy ? ltrim((string) $GLOBALS['wp_rewrite']->front, '/') : '';
        return home_url(user_trailingslashit($front . self::base($term->taxonomy) . '/' . $path, 'category'));
    }

    /**
     * The settings snapshot stored when the rules were last built.
     *
     * @return array
     */
    public static function get_state()
    {
        $state = get_option(self::STATE_OPTION, array());
        $state = is_array($state) ? $state : array();
        return array_merge(
            array(
                'signature'  => '',
                'built'      => array(),
                'collisions' => array('category' => array(), 'product_cat' => array(), 'product' => array()),
                'shadowed'   => array(),
                'ever'       => array(),
            ),
            $state
        );
    }

    /**
     * How many terms or products keep their base because a page, post or
     * another stripped item already has that address.
     *
     * @param string $key
     * @return int
     */
    public static function collision_count($key)
    {
        $state = self::get_state();
        return isset($state['collisions'][$key]) ? count((array) $state['collisions'][$key]) : 0;
    }

    /**
     * What the rules should look like right now. Changes when a switch or a
     * base changes; a mismatch with the stored snapshot means a rebuild.
     *
     * @return string
     */
    private static function signature()
    {
        self::check_memo();
        if (isset(self::$memo['signature'])) {
            return self::$memo['signature'];
        }
        $parts = array();
        foreach (self::SWITCHES as $key) {
            $parts[] = $key . '=' . (self::is_active($key) ? self::base($key) : '-');
        }
        $parts[] = 'order=' . (self::follows_rank_math() ? 'rankmath' : 'tamrank');
        return self::$memo['signature'] = implode('|', $parts);
    }

    /* ---------------------------------------------------------------------
     * Flushing
     * ------------------------------------------------------------------ */

    public function on_option_added($option, $value)
    {
        $this->on_option_changed(array(), $value);
    }

    public function on_option_changed($old, $new)
    {
        self::$memo          = array();
        self::$settings_memo = array();
        $state = self::get_state();
        foreach ((array) $new as $key => $on) {
            if ($on && in_array($key, self::SWITCHES, true)) {
                $state['ever'][$key] = true;
            }
        }
        update_option(self::STATE_OPTION, $state, true);
        $this->queue_flush();
        // The sitemaps still hold the old addresses for a day otherwise.
        add_action('shutdown', array(__CLASS__, 'clear_link_caches'));
        // This rebuild does all maybe_repair_links() would do, with this
        // version's links: the next request has nothing left to repair.
        update_option('tamrank_url_bases_repaired', '1.3.15', true);
    }

    /**
     * One flush per request, at the end, so a bulk import of fifty
     * categories rebuilds the rules once.
     */
    public function queue_flush()
    {
        if ($this->flush_queued) {
            return;
        }
        $this->flush_queued = true;
        add_action('shutdown', array($this, 'flush'));
    }

    public function flush()
    {
        flush_rewrite_rules(false);
        // The sitemap serves from transients; without this it keeps listing
        // the old addresses until they expire.
        if (function_exists('tam_rank_flush_sitemap_transients')) {
            tam_rank_flush_sitemap_transients();
        }
    }

    /**
     * One time on a site that uses these switches: rules and sitemaps were
     * built with the links of 1.3.14, sub-categories without their parents
     * among them (1.3.15). A site that never used this gets nothing written.
     */
    public static function maybe_repair_links()
    {
        $state = self::get_state();
        if ((empty($state['built']) && empty($state['ever'])) || '1.3.15' === get_option('tamrank_url_bases_repaired')) {
            return;
        }
        update_option('tamrank_url_bases_repaired', '1.3.15', true);
        if (self::$instance) {
            self::$instance->queue_flush();
        }
        add_action('shutdown', array(__CLASS__, 'clear_link_caches'));
    }

    /** Sitemaps hold term links for a day; a page cache holds them longer. */
    public static function clear_link_caches()
    {
        global $tam_rank_sitemap;
        if ($tam_rank_sitemap instanceof TamRank_Sitemap) {
            $tam_rank_sitemap->clear_sitemap_cache();
        }
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented LiteSpeed Cache action.
        do_action('litespeed_purge_all');
    }

    public function maybe_rebuild()
    {
        $state = self::get_state();
        // Never switched on and nothing built: nothing to keep in step, and no
        // reason to write an option on every site that does not use this.
        if (empty($state['built']) && !$this->any_active()) {
            return;
        }
        if ($state['signature'] !== self::signature()) {
            $this->flush();
        }
    }

    public function on_plugin_deactivated()
    {
        $state = self::get_state();
        if (empty($state['built']) && !$this->any_active()) {
            return;
        }
        // Late on shutdown, after any flush the leaving plugin still does in
        // this request has stored its snapshot.
        add_action('shutdown', array($this, 'invalidate_snapshot'), PHP_INT_MAX);
    }

    /** Make the next request's maybe_rebuild() flush. */
    public function invalidate_snapshot()
    {
        $state              = self::get_state();
        $state['signature'] = '';
        update_option(self::STATE_OPTION, $state, true);
    }

    public function on_term_changed($term_id, $tt_id, $taxonomy)
    {
        if (in_array($taxonomy, array('category', 'product_cat'), true) && $this->any_active()) {
            $this->queue_flush();
        }
    }

    public function on_post_saved($post_id, $post)
    {
        if (!$this->any_active() || !$post instanceof WP_Post || wp_is_post_revision($post_id)) {
            return;
        }
        if ('product' === $post->post_type && self::is_active('product') && !self::follows_rank_math()) {
            $this->update_product_collision($post);
        }
    }

    /*
     * A page (or a post at /slug/) takes part in the collisions only while it
     * is published or private: root_paths() reads post_name and post_parent
     * of those. A save changes the rules only when the item enters or leaves
     * that set, or changes its slug or parent while in it; anything else
     * (drafts, auto-drafts, content edits) cost a full flush per save
     * (~0.4 s and up to 60 MB on a 20k-post site) for identical rules.
     */

    /** Entering or leaving publish/private, wp_publish_post() included. */
    public function on_post_status_changed($new_status, $old_status, $post)
    {
        if (!$post instanceof WP_Post || !$this->any_active() || !$this->occupies_root($post->post_type)) {
            return;
        }
        if (self::takes_root_path($new_status) !== self::takes_root_path($old_status)) {
            $this->queue_flush();
        }
    }

    /** A new slug or parent for an item that holds (or held) its path. */
    public function on_post_updated($post_id, $post_after, $post_before)
    {
        if (!$post_after instanceof WP_Post || !$post_before instanceof WP_Post || !$this->any_active() || !$this->occupies_root($post_after->post_type)) {
            return;
        }
        if (!self::takes_root_path($post_after->post_status) && !self::takes_root_path($post_before->post_status)) {
            return;
        }
        if ($post_after->post_name !== $post_before->post_name || (int) $post_after->post_parent !== (int) $post_before->post_parent) {
            $this->queue_flush();
        }
    }

    /** The statuses root_paths() counts. */
    private static function takes_root_path($status)
    {
        return in_array($status, array('publish', 'private'), true);
    }

    public function on_post_removed($post_id, $post = null)
    {
        $post = $post instanceof WP_Post ? $post : get_post($post_id);
        if ($post && $this->any_active() && $this->occupies_root($post->post_type)) {
            $this->queue_flush();
        }
    }

    /**
     * Turn the rule filters off. Called on plugin deactivation, right before
     * the flush there, so the standard URLs come back.
     */
    public static function unhook()
    {
        $self = self::$instance;
        if ($self) {
            remove_filter('category_rewrite_rules', array($self, 'category_rules'));
            remove_filter('product_cat_rewrite_rules', array($self, 'product_cat_rules'));
            remove_action('generate_rewrite_rules', array($self, 'store_snapshot'));
        }
        // Rules without this class are not the rules the snapshot describes.
        $state              = self::get_state();
        $state['signature'] = '';
        update_option(self::STATE_OPTION, $state, true);
    }

    private function any_active()
    {
        foreach (self::SWITCHES as $key) {
            if (self::is_active($key)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Post types whose URLs sit at the site root and can take a term's address.
     *
     * @param string $post_type
     * @return bool
     */
    private function occupies_root($post_type)
    {
        return in_array($post_type, $this->root_post_types(), true)
            || ('post' === $post_type && $this->posts_at_root())
            // After a Rank Math takeover a product's slug claims /slug/ first.
            || ('product' === $post_type && self::is_active('product') && self::follows_rank_math());
    }

    /** Hierarchical public post types without a base: pages, in practice. */
    private function root_post_types()
    {
        $types = array();
        foreach (get_post_types(array('public' => true, 'hierarchical' => true), 'objects') as $type) {
            if ('page' === $type->name || (is_array($type->rewrite) && '' === trim((string) $type->rewrite['slug'], '/'))) {
                $types[] = $type->name;
            }
        }
        return $types ? $types : array('page');
    }

    /** Does a post live at /slug/ (permalink structure /%postname%/)? */
    private function posts_at_root()
    {
        return '/%postname%/' === trailingslashit((string) get_option('permalink_structure'));
    }

    /* ---------------------------------------------------------------------
     * Rewrite rules
     * ------------------------------------------------------------------ */

    public function category_rules($rules)
    {
        return $this->term_rules('category', 'category_name', $rules);
    }

    public function product_cat_rules($rules)
    {
        return $this->term_rules('product_cat', 'product_cat', $rules);
    }

    /**
     * Prepend rules for every stripped term to the taxonomy's own rules. The
     * default rules stay, so /category/x/ still resolves and can redirect.
     *
     * @param string $taxonomy
     * @param string $query_var
     * @param array  $rules
     * @return array
     */
    private function term_rules($taxonomy, $query_var, $rules)
    {
        $snapshot = $this->snapshot();
        if (empty($snapshot['built'][$taxonomy])) {
            return $rules;
        }

        $paths = array();
        foreach ($snapshot['paths'][$taxonomy] as $term_id => $path) {
            if (!in_array($term_id, $snapshot['collisions'][$taxonomy], true)) {
                $paths[] = preg_quote($path, '#');
            }
        }
        // Full paths of product categories that lost their parent slugs: the
        // old address keeps resolving, so maybe_redirect() can send it on.
        foreach ($snapshot['aliases'][$taxonomy] ?? array() as $path) {
            $paths[] = preg_quote($path, '#');
        }
        // Longest first, so 'shoes/men' is tried before 'shoes'.
        usort($paths, function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        $own = array();
        foreach (array_chunk($paths, self::CHUNK) as $chunk) {
            $alt = '(' . implode('|', $chunk) . ')';
            $own[$alt . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$'] = 'index.php?' . $query_var . '=$matches[1]&feed=$matches[2]';
            $own[$alt . '/embed/?$']                              = 'index.php?' . $query_var . '=$matches[1]&embed=true';
            $own[$alt . '/page/?([0-9]{1,})/?$']                  = 'index.php?' . $query_var . '=$matches[1]&paged=$matches[2]';
            $own[$alt . '/?$']                                    = 'index.php?' . $query_var . '=$matches[1]';
        }

        return $own + $rules;
    }

    /**
     * Which terms and products may lose their base, computed once per rule
     * build. Stored by store_snapshot() when the build finishes.
     *
     * @return array
     */
    private function snapshot()
    {
        if (null !== $this->building) {
            return $this->building;
        }

        $state    = self::get_state();
        $snapshot = array(
            'signature'  => self::signature(),
            'built'      => array(),
            'paths'      => array('category' => array(), 'product_cat' => array()),
            'aliases'    => array('category' => array(), 'product_cat' => array()),
            'collisions' => array('category' => array(), 'product_cat' => array(), 'product' => array()),
            'shadowed'   => array(),
            'ever'       => $state['ever'],
        );

        $fixed   = $this->root_paths();
        $rm      = self::follows_rank_math();
        // TamRank: a page or post keeps its address, the rest keeps a base.
        // Rank Math: products, then product categories, then blog categories
        // take the address and the page or post behind them is unreachable
        // (listed in 'shadowed', it cannot move without a new URL).
        $taken   = $rm ? $fixed : $fixed + array_fill_keys(array_keys($this->post_paths), true);
        $parents = self::is_active('product_cat_parents');
        if ($rm && self::is_active('product')) {
            $snapshot['built']['product'] = true;
            foreach ($this->product_slugs() as $slug) {
                if (isset($fixed[$slug])) {
                    continue;
                }
                $taken[$slug] = true;
            }
        }
        if ($parents) {
            // Only changes links; with the base kept the default WooCommerce
            // rule already matches /product-category/coats/ on its slug.
            $snapshot['built']['product_cat_parents'] = true;
        }

        foreach ($rm ? array('product_cat', 'category') : array('category', 'product_cat') as $taxonomy) {
            if (!self::is_active($taxonomy)) {
                continue;
            }
            $snapshot['built'][$taxonomy] = true;
            $leaf_only = 'product_cat' === $taxonomy && $parents;
            $full      = $this->term_paths($taxonomy);
            foreach ($full as $term_id => $path) {
                if ($leaf_only) {
                    $path = substr($path, (int) strrpos('/' . $path, '/'));
                }
                $snapshot['paths'][$taxonomy][$term_id] = $path;
                if (isset($taken[$path])) {
                    $snapshot['collisions'][$taxonomy][] = $term_id;
                } else {
                    $taken[$path] = true;
                }
            }
            if ($leaf_only) {
                foreach ($full as $term_id => $path) {
                    if (false !== strpos($path, '/') && !isset($taken[$path])
                        && !in_array($term_id, $snapshot['collisions'][$taxonomy], true)) {
                        $snapshot['aliases'][$taxonomy][] = $path;
                    }
                }
            }
        }

        if (!$rm && self::is_active('product')) {
            $snapshot['built']['product'] = true;
            $snapshot['collisions']['product'] = $this->colliding_products($taken);
        }

        if ($rm) {
            foreach ($this->post_paths as $path => $post_id) {
                if (isset($taken[$path]) && !isset($fixed[$path])) {
                    $snapshot['shadowed'][] = $post_id;
                }
            }
        }

        $this->building = $snapshot;
        return $snapshot;
    }

    /**
     * Persist the snapshot of this build. Runs on generate_rewrite_rules,
     * after the taxonomy filters above have read it.
     */
    public function store_snapshot()
    {
        $snapshot       = $this->snapshot();
        $state          = self::get_state();
        $this->building = null;
        // Every flush on every site passes here; one that never used this
        // feature gets no option for it.
        if (empty($snapshot['built']) && empty($state['built']) && empty($state['ever'])) {
            return;
        }
        update_option(
            self::STATE_OPTION,
            array(
                'signature'  => $snapshot['signature'],
                'built'      => $snapshot['built'],
                'collisions' => $snapshot['collisions'],
                'shadowed'   => $snapshot['shadowed'],
                'ever'       => $state['ever'],
            ),
            true
        );
    }

    /**
     * Slugs of the products that can lose their base, lowercase and decoded.
     *
     * @return string[]
     */
    private function product_slugs()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one read while rewrite rules are built
        $names = $wpdb->get_col("SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish','private') AND post_name <> ''");
        return array_map(function ($name) {
            return strtolower(urldecode($name));
        }, (array) $names);
    }

    /**
     * What the rules would be with the switches as they are stored now,
     * without storing anything. For the takeover report, which is written
     * before the rules are built at the end of the request.
     *
     * @return array
     */
    public static function preview()
    {
        $self = self::$instance;
        if (!$self) {
            return array();
        }
        $building        = $self->building;
        $self->building   = null;
        $self->root_paths = null;
        $snapshot         = $self->snapshot();
        $self->building   = $building;
        return $snapshot;
    }

    /**
     * Run $callback with the link filters of this class off.
     *
     * @param callable $callback
     * @return mixed
     */
    public static function unfiltered(callable $callback)
    {
        self::$raw++;
        try {
            return $callback();
        } finally {
            self::$raw--;
        }
    }

    /**
     * Paths at the site root that already belong to something: published
     * pages (full path), posts under /%postname%/, post type archives and
     * WordPress' own segments. Keys are paths, lowercase.
     *
     * @return array<string,bool>
     */
    private function root_paths()
    {
        global $wpdb;

        if (null !== $this->root_paths) {
            return $this->root_paths;
        }

        $this->post_paths = array();
        $taken = array_fill_keys(self::RESERVED, true);
        foreach (array('category', 'product_cat', 'product') as $key) {
            $base = self::base($key);
            if ('' !== $base) {
                $taken[strtolower($base)] = true;
            }
        }
        $tag_base = trim((string) get_option('tag_base'), '/');
        $taken['' !== $tag_base ? strtolower($tag_base) : 'tag'] = true;

        foreach (get_post_types(array('public' => true), 'objects') as $type) {
            if ($type->has_archive) {
                $slug = true === $type->has_archive ? ($type->rewrite['slug'] ?? $type->name) : $type->has_archive;
                $taken[strtolower(trim((string) $slug, '/'))] = true;
            }
        }

        $types = $this->root_post_types();
        $in    = implode(',', array_fill(0, count($types), '%s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one read while rewrite rules are built; $in is a list of %s placeholders, one per value
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent, post_name FROM {$wpdb->posts} WHERE post_type IN ($in) AND post_status IN ('publish','private') AND post_name <> ''", $types));
        $by_id = array();
        foreach ((array) $rows as $row) {
            $by_id[(int) $row->ID] = $row;
        }
        foreach ($by_id as $row) {
            $path  = array(urldecode($row->post_name));
            $seen  = array();
            $guard = $row;
            while ($guard->post_parent && isset($by_id[(int) $guard->post_parent]) && !isset($seen[(int) $guard->post_parent])) {
                $seen[(int) $guard->post_parent] = true;
                $guard  = $by_id[(int) $guard->post_parent];
                array_unshift($path, urldecode($guard->post_name));
            }
            $this->post_paths[strtolower(implode('/', $path))] = (int) $row->ID;
        }

        if ($this->posts_at_root()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one read while rewrite rules are built
            $names = $wpdb->get_results("SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ('publish','private') AND post_name <> ''");
            foreach ((array) $names as $row) {
                $path = strtolower(urldecode($row->post_name));
                if (!isset($this->post_paths[$path])) {
                    $this->post_paths[$path] = (int) $row->ID;
                }
            }
        }

        $this->root_paths = $taken;
        return $taken;
    }

    /**
     * Full slug path per term ('shoes/men'), lowercase and decoded.
     *
     * @param string $taxonomy
     * @return array<int,string>
     */
    private function term_paths($taxonomy)
    {
        // WPML filters terms to the current language; switch to all of them.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
        $wpml = apply_filters('wpml_current_language', null);
        if (null !== $wpml) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
            do_action('wpml_switch_language', 'all');
        }
        $terms = get_terms(array(
            'taxonomy'               => $taxonomy,
            'hide_empty'             => false,
            'update_term_meta_cache' => false,
            'lang'                   => '', // Polylang: every language, not the current one.
        ));
        if (null !== $wpml) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
            do_action('wpml_switch_language', $wpml);
        }
        if (is_wp_error($terms)) {
            return array();
        }
        $by_id = array();
        foreach ($terms as $term) {
            $by_id[(int) $term->term_id] = $term;
        }
        $paths = array();
        foreach ($by_id as $term_id => $term) {
            $path = array(urldecode($term->slug));
            $seen = array();
            $node = $term;
            while ($node->parent && isset($by_id[(int) $node->parent]) && !isset($seen[(int) $node->parent])) {
                $seen[(int) $node->parent] = true;
                $node = $by_id[(int) $node->parent];
                array_unshift($path, urldecode($node->slug));
            }
            $paths[$term_id] = strtolower(implode('/', $path));
        }
        return $paths;
    }

    /**
     * Product IDs whose slug is already taken at the root.
     *
     * @param array<string,bool> $taken
     * @return int[]
     */
    private function colliding_products(array $taken)
    {
        global $wpdb;

        // Under a %product_cat% base a product sits below its category path,
        // never on a single segment of its own.
        if (self::product_base_has_category()) {
            return array();
        }

        $names = array();
        foreach (array_keys($taken) as $path) {
            if (false === strpos($path, '/')) {
                $names[] = $path;
            }
        }
        $ids = array();
        foreach (array_chunk($names, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '%s'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one read while rewrite rules are built; $in is a list of %s placeholders, one per value
            $found = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('auto-draft','trash','inherit') AND post_name IN ($in)", $chunk));
            foreach ((array) $found as $id) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    /**
     * A product saved after the last rule build: decide its collision now,
     * without a full rebuild.
     *
     * @param WP_Post $post
     */
    private function update_product_collision(WP_Post $post)
    {
        $state = self::get_state();
        if (empty($state['built']['product'])) {
            return;
        }
        $name     = strtolower(urldecode($post->post_name));
        $collides = isset($this->root_paths()[$name]) || isset($this->post_paths[$name])
            || $this->stripped_term_at($post->post_name);
        $list = array_map('intval', (array) $state['collisions']['product']);
        $has  = in_array((int) $post->ID, $list, true);
        if ($collides === $has) {
            return;
        }
        $state['collisions']['product'] = $collides
            ? array_merge($list, array((int) $post->ID))
            : array_values(array_diff($list, array((int) $post->ID)));
        update_option(self::STATE_OPTION, $state, true);
    }

    /** Is there a stripped term at the root with this slug? */
    private function stripped_term_at($slug)
    {
        $state = self::get_state();
        foreach (array('category', 'product_cat') as $taxonomy) {
            if (empty($state['built'][$taxonomy])) {
                continue;
            }
            $term = get_term_by('slug', $slug, $taxonomy);
            // Without parent slugs a sub-category sits at the root as well.
            $at_root = $term && (!$term->parent || ('product_cat' === $taxonomy && !empty($state['built']['product_cat_parents'])));
            if ($at_root && !isset(self::collision_set($state, $taxonomy)[(int) $term->term_id])) {
                return true;
            }
        }
        return false;
    }

    /* ---------------------------------------------------------------------
     * Links
     * ------------------------------------------------------------------ */

    /**
     * Is this term's base taken out in the current rules?
     *
     * @param WP_Term $term
     * @return bool
     */
    public static function term_is_stripped($term)
    {
        $state = self::get_state();
        $tax   = $term->taxonomy;
        return !empty($state['built'][$tax])
            && self::is_active($tax)
            && $state['signature'] === self::signature()
            && !isset(self::collision_set($state, $tax)[(int) $term->term_id]);
    }

    /**
     * @param WP_Post $post
     * @return bool
     */
    public static function product_is_stripped($post)
    {
        $state = self::get_state();
        return !empty($state['built']['product'])
            && self::is_active('product')
            && $state['signature'] === self::signature()
            && !isset(self::collision_set($state, 'product')[(int) $post->ID]);
    }

    /**
     * Have this product category's parent slugs been taken out in the
     * current rules?
     *
     * @param WP_Term $term
     * @return bool
     */
    public static function parents_are_stripped($term)
    {
        $state = self::get_state();
        return 'product_cat' === $term->taxonomy
            && !empty($state['built']['product_cat_parents'])
            && self::is_active('product_cat_parents')
            && $state['signature'] === self::signature();
    }

    public function filter_term_link($link, $term, $taxonomy)
    {
        if (self::$raw > 0 || !in_array($taxonomy, array('category', 'product_cat'), true) || !$term instanceof WP_Term) {
            return $link;
        }
        if (self::parents_are_stripped($term)) {
            // The term's own slug, with or without the base: what Rank Math
            // builds with "Remove parent slugs" on. Built on the link as it
            // came in, not on home_url(): a language plugin (Polylang, WPML)
            // put the term's language directory there, and home_url() is the
            // current language's (1.3.14, 7a: 27x 404 in the WPML sitemap).
            $split = self::split_link($link);
            $root  = $split ? $split[0] : trailingslashit(home_url());
            $base  = '';
            if (!self::term_is_stripped($term)) {
                $base = ($split ? self::base_in_link($split[1], self::term_link_paths($term), self::base('product_cat')) : '')
                    ?: self::base('product_cat');
                $base .= '/';
            }
            // The query stays: WPML in parameter mode puts the language there
            // (?lang=en), and without it /x/ opened the default language's
            // copy of the term (1.3.15, WPML 5.3.0).
            $query = (string) wp_parse_url((string) $link, PHP_URL_QUERY);
            return $root . user_trailingslashit($base . $term->slug) . ('' !== $query ? '?' . $query : '');
        }
        if (!self::term_is_stripped($term)) {
            return $link;
        }
        $paths = self::term_link_paths($term);
        $split = self::split_link($link);
        if ($split && self::is_bare_path($split[1], $paths)) {
            return $link;
        }
        return self::remove_base($link, self::lang_base($link, $paths, $taxonomy));
    }

    public function filter_product_link($link, $post)
    {
        if (self::$raw > 0 || !$post instanceof WP_Post || 'product' !== $post->post_type || !self::product_is_stripped($post)) {
            return $link;
        }
        // Under /shop/%product_cat%/ the category path follows the base, so
        // only the plain base is known to be one. A link that already is
        // category path + slug has lost its base: another filter took it out
        // (Rank Math) or this one ran before. Taking 'shop/' out again would
        // eat a category with the base's slug (1.3.15: /shop/x/ in category
        // 'shop' became /x/, a 301).
        if (self::product_base_has_category()) {
            // Compared as is: a product link never carries the permalink
            // front, so a category named like the front stays a category.
            $split = self::split_link($link);
            $rest  = $split ? strtolower(trim((string) preg_replace('/[?#].*$/', '', $split[1]), '/')) : '';
            if ('' !== $rest && in_array($rest, self::product_category_paths($post), true)) {
                return $link;
            }
            return self::remove_base($link, self::base('product'));
        }
        return self::remove_base($link, self::lang_base($link, array($post->post_name), 'product'));
    }

    /**
     * Paths a product link under /base/%product_cat%/ ends in once the base
     * is out, lowercase: each category path of the product followed by its
     * slug. WooCommerce picks one category, a filter may pick another or
     * only the top one (woocommerce_product_post_type_link_parent_category_only),
     * so every ancestor path counts as well. Slugs are unique per taxonomy,
     * so base + path can never be one of these. A product without a
     * category gets WooCommerce's 'uncategorized', which no base equals, so
     * it needs no entry here.
     *
     * @param WP_Post $post
     * @return string[]
     */
    private static function product_category_paths(WP_Post $post)
    {
        $paths = array();
        $terms = get_the_terms($post->ID, 'product_cat');
        foreach (is_array($terms) ? $terms : array() as $term) {
            $term_paths = self::term_link_paths($term);
            $prefix     = '';
            foreach (explode('/', $term_paths[0]) as $slug) {
                $prefix .= ('' === $prefix ? '' : '/') . $slug;
                $paths[] = strtolower($prefix . '/' . $post->post_name);
            }
        }
        return array_values(array_unique($paths));
    }

    /**
     * The base this link carries: the one of its language when a language
     * plugin translated it (WCML /de/produkt/, WPML String Translation
     * /de/kategorie/), else the plain base (1.3.14, 7b).
     *
     * @param string   $link
     * @param string[] $paths Item paths the link may end in.
     * @param string   $key   'category', 'product_cat' or 'product'.
     * @return string
     */
    private static function lang_base($link, array $paths, $key)
    {
        $split = self::split_link($link);
        $base  = $split ? self::base_in_link($split[1], $paths, self::base($key)) : '';
        return '' !== $base ? $base : self::base($key);
    }

    /**
     * The base of an item's link as the language plugin builds it, before
     * these filters take it out: what an old address in that language carries.
     *
     * @param WP_Term|WP_Post $item
     * @param string          $key  'category', 'product_cat' or 'product'.
     * @return string
     */
    private static function raw_base($item, $key)
    {
        self::$raw++;
        $link = $item instanceof WP_Term ? get_term_link($item) : get_permalink($item);
        self::$raw--;
        if (!is_string($link) || '' === $link) {
            return self::base($key);
        }
        $paths = $item instanceof WP_Term ? self::term_link_paths($item) : array($item->post_name);
        return self::lang_base($link, $paths, $key);
    }

    /**
     * Paths a term link can end in, as stored (still encoded): with its
     * parents, then the slug alone.
     *
     * @param WP_Term $term
     * @return string[]
     */
    private static function term_link_paths(WP_Term $term)
    {
        $slugs = array($term->slug);
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $ancestor_id) {
            $ancestor = get_term($ancestor_id, $term->taxonomy);
            if ($ancestor instanceof WP_Term) {
                array_unshift($slugs, $ancestor->slug);
            }
        }
        return array_unique(array(implode('/', $slugs), $term->slug));
    }

    /**
     * The home URL with the link's language directory, and the rest of the
     * link. The home URL is the site's own one: under WPML home_url() carries
     * the current language, which is not the link's in a sitemap or a
     * language switcher. Null when the link is not on this site.
     *
     * @param string $link
     * @return array{0:string,1:string}|null
     */
    private static function split_link($link)
    {
        $link  = (string) $link;
        $home  = trailingslashit(home_url());
        $plain = trailingslashit(set_url_scheme((string) get_option('home'), (string) wp_parse_url($home, PHP_URL_SCHEME)));
        foreach (array_unique(array($plain, $home)) as $root) {
            if (0 === strpos($link, $root)) {
                $rest = substr($link, strlen($root));
                $lang = self::language_prefix($rest);
                return array($root . $lang, (string) substr($rest, strlen($lang)));
            }
        }
        return null;
    }

    /**
     * The part of a link's path in front of the item: its base, without the
     * permalink front and slashes. '' when the link carries no base or the
     * part in front does not look like one: it must have as many segments as
     * the plain base, and no placeholder.
     *
     * @param string   $rest         The link after the home URL and language directory.
     * @param string[] $paths        Item paths the link may end in.
     * @param string   $default_base
     * @return string
     */
    private static function base_in_link($rest, array $paths, $default_base)
    {
        $orig  = trim((string) preg_replace('/[?#].*$/', '', (string) $rest), '/');
        $rest  = strtolower($orig);
        $front = strtolower(trim((string) $GLOBALS['wp_rewrite']->front, '/'));
        $want  = substr_count(trim((string) $default_base, '/'), '/');
        if ('' === trim((string) $default_base, '/') || self::is_bare_path($orig, $paths)) {
            return '';
        }
        foreach ($paths as $path) {
            $suffix = '/' . strtolower(trim((string) $path, '/'));
            if ('/' === $suffix || strlen($rest) <= strlen($suffix) || substr($rest, -strlen($suffix)) !== $suffix) {
                continue;
            }
            $base = substr($orig, 0, -strlen($suffix));
            if ('' !== $front && 0 === strpos(strtolower($base), $front . '/')) {
                $base = substr($base, strlen($front) + 1);
            }
            // A placeholder (%category%) is no base; a percent-encoded
            // translated slug (%ce%b1 for Greek letters) is (1.3.14,
            // Greptile 4435347042).
            if ('' !== $base && false === strpos((string) preg_replace('/%[0-9a-f]{2}/i', '', $base), '%') && substr_count($base, '/') === $want) {
                return $base;
            }
        }
        return '';
    }

    /**
     * Is this link's path the item's own path, with nothing in front of it?
     * Then the base is out already: another filter took it out first (Rank
     * Math at priority 0, while both plugins run) or this one has run before.
     * What is left in front of the slug is the parent path, not a base
     * (1.3.15: /matrassen/koudschuim/ lost its parent as if that were the
     * base, and every sub-category of a shop went to a 404).
     *
     * @param string   $rest  The link after the home URL and language directory.
     * @param string[] $paths Item paths the link may end in.
     * @return bool
     */
    private static function is_bare_path($rest, array $paths)
    {
        $rest  = strtolower(trim((string) preg_replace('/[?#].*$/', '', (string) $rest), '/'));
        $front = strtolower(trim((string) $GLOBALS['wp_rewrite']->front, '/'));
        if ('' !== $front && 0 === strpos($rest, $front . '/')) {
            $rest = substr($rest, strlen($front) + 1);
        }
        foreach ($paths as $path) {
            if ($rest === strtolower(trim((string) $path, '/'))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Take '/base/' out right after the home URL (and a permalink front such
     * as /blog/). Links that do not carry the base are returned as they are.
     *
     * @param string $link
     * @param string $base
     * @return string
     */
    private static function remove_base($link, $base)
    {
        if ('' === $base) {
            return $link;
        }
        // A language directory (Polylang, WPML) stays in front: /en/category/x/ -> /en/x/.
        $split = self::split_link($link);
        if (!$split) {
            return $link;
        }
        list($home, $rest) = $split;
        $front = ltrim((string) $GLOBALS['wp_rewrite']->front, '/');
        if ('' !== $front && 0 === strpos($rest, $front . $base . '/')) {
            return $home . substr($rest, strlen($front . $base . '/'));
        }
        if (0 === strpos($rest, $base . '/')) {
            return $home . substr($rest, strlen($base . '/'));
        }
        return $link;
    }

    /**
     * The language directory a path starts with ('en/'), or ''. Only the
     * languages Polylang or WPML report, so a category named 'en' is safe.
     *
     * @param string $path
     * @return string
     */
    private static function language_prefix($path)
    {
        static $langs = null;
        if (null === $langs) {
            $langs = array();
            if (function_exists('pll_languages_list')) {
                $langs = (array) pll_languages_list(array('fields' => 'slug'));
            }
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
            $wpml = apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
            if (is_array($wpml)) {
                $langs = array_merge($langs, array_keys($wpml));
            }
        }
        foreach ($langs as $lang) {
            if ('' !== (string) $lang && 0 === strpos(strtolower($path), strtolower($lang) . '/')) {
                return $lang . '/';
            }
        }
        return '';
    }

    /* ---------------------------------------------------------------------
     * Request: products at the root
     * ------------------------------------------------------------------ */

    /**
     * A root URL WordPress matched as a page or post name that does not
     * exist, but that is a stripped product, becomes that product. A page or
     * post with that slug is left alone: it wins.
     *
     * @param array $vars
     * @return array
     */
    public function filter_request($vars)
    {
        if (is_admin() || !self::is_active('product') || isset($vars['rest_route'])) {
            return $vars;
        }

        // Under /shop/%product_cat%/ WooCommerce's own rule also catches a
        // product in a sub-category of a category named like the base:
        // /shop/sub/x/ reads as base 'shop' + category 'sub', and
        // wc_product_canonical_redirect() sends 'sub' on to the expected
        // 'shop/sub', the same address: a 301 to itself (1.3.15). On the
        // product's own address the category part is right as it is.
        if (!empty($vars['product']) && isset($vars['product_cat']) && is_string($vars['product']) && self::product_base_has_category()) {
            global $wp;
            $product = get_page_by_path($vars['product'], OBJECT, 'product');
            $path    = $wp instanceof WP ? trim(rawurldecode((string) $wp->request), '/') : '';
            if ($product && self::product_is_stripped($product) && '' !== $path && strtolower($path) === $this->link_path(get_permalink($product))) {
                unset($vars['product_cat']);
            }
        }

        // The page or post path WordPress fell back to: nothing else matched.
        $guess = '';
        if (!empty($vars['pagename'])) {
            $guess = $vars['pagename'];
        } elseif (!empty($vars['name']) && empty($vars['post_type']) && empty($vars['category_name'])) {
            $guess = $vars['name'];
        } elseif (isset($vars['error']) && '404' === (string) $vars['error'] && count($vars) === 1) {
            // A deeper path no page has: WordPress drops the page rule there.
            global $wp;
            $guess = $wp instanceof WP ? trim(rawurldecode((string) $wp->request), '/') : '';
        } elseif (!empty($vars['attachment']) && count($vars) === 1 && self::product_base_has_category()) {
            $guess = $this->product_under_top_category($vars['attachment']);
        }

        if (self::follows_rank_math()) {
            return $this->rank_math_product_request($vars, $guess);
        }
        if ('' === $guess) {
            return $vars;
        }

        if (get_page_by_path($guess, OBJECT, $this->root_post_types())) {
            return $vars;
        }
        if (false === strpos($guess, '/') && $this->posts_at_root() && get_page_by_path($guess, OBJECT, 'post')) {
            return $vars;
        }

        $parts   = explode('/', $guess);
        $product = get_page_by_path(end($parts), OBJECT, 'product');
        if (!$product || !self::product_is_stripped($product)) {
            return $vars;
        }
        // Deeper than the root only as the product's own address, which a
        // product base ending in %product_cat% gives it (/clothing/coat/).
        if (count($parts) > 1 && strtolower($guess) !== $this->link_path(get_permalink($product))) {
            return $vars;
        }

        return $this->product_vars($product, $vars);
    }

    /**
     * Under a product base ending in %product_cat% a product in a top-level
     * category has two segments (/clothing/coat/), and WordPress' attachment
     * rule answers those before anything looks at products. Only the product's
     * own address counts; every other two-segment address stays an attachment.
     *
     * @param string $slug Last segment, as the attachment rule caught it.
     * @return string The path, or '' when this is not that product's address.
     */
    private function product_under_top_category($slug)
    {
        global $wp;
        $path    = $wp instanceof WP ? trim(rawurldecode((string) $wp->request), '/') : '';
        $product = get_page_by_path($slug, OBJECT, 'product');
        return ($product && strtolower($path) === $this->link_path(get_permalink($product))) ? $path : '';
    }

    /**
     * Rank Math's rule after a takeover: a root address that is a product
     * slug shows that product, whatever else has that address; a deeper
     * address that nothing else answers shows the product its last segment
     * names (and maybe_redirect() sends it on to the product's own address).
     *
     * @param array  $vars
     * @param string $guess
     * @return array
     */
    private function rank_math_product_request($vars, $guess)
    {
        global $wp;
        $request = $wp instanceof WP ? trim((string) $wp->request, '/') : '';
        list($item, $tail) = $this->split_tail(rawurldecode($request));
        if ('' === $item || 0 === strpos($tail, 'page/')) {
            return $vars;
        }
        $parts = explode('/', $item);
        $slug  = end($parts);
        if (in_array(strtolower($parts[0]), self::RESERVED, true)) {
            return $vars;
        }
        if (count($parts) > 1 && ('' === $guess || get_page_by_path($guess, OBJECT, $this->root_post_types()))) {
            return $vars;
        }
        $product = get_page_by_path($slug, OBJECT, 'product');
        if (!$product || !in_array($product->post_status, array('publish', 'private'), true) || !self::product_is_stripped($product)) {
            return $vars;
        }
        return $this->product_vars($product, $vars);
    }

    /**
     * The same vars WooCommerce's own /product/x/ rule produces.
     *
     * @param WP_Post $product
     * @param array   $vars
     * @return array
     */
    private function product_vars($product, $vars)
    {
        $out = array('product' => $product->post_name, 'post_type' => 'product', 'name' => $product->post_name);
        foreach (array('page', 'feed') as $key) {
            if (isset($vars[$key])) {
                $out[$key] = $vars[$key];
            }
        }
        return $out;
    }

    /**
     * A link's path relative to the home URL, lowercase, no slashes at the ends.
     *
     * @param string $link
     * @return string
     */
    private function link_path($link)
    {
        $path = trim(rawurldecode((string) wp_parse_url((string) $link, PHP_URL_PATH)), '/');
        $home = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ('' !== $home && 0 === strpos($path, $home . '/')) {
            $path = substr($path, strlen($home) + 1);
        }
        return strtolower($path);
    }

    /* ---------------------------------------------------------------------
     * Redirects
     * ------------------------------------------------------------------ */

    /**
     * 301 between the two address forms.
     *
     * On:  /category/x/page/2/ -> /x/page/2/ (only for terms that really lost
     *      their base; a colliding term keeps it and is not redirected).
     * Off: /x/page/2/ (a 404 now) -> /category/x/page/2/, but only for a
     *      switch that was on at some point, so a site that never used this
     *      sees no change at all. A stripped feed (/x/feed/) is not a 404:
     *      WordPress reads it as the feed of a post named x and serves an
     *      empty feed, so that case is caught separately.
     */
    public function maybe_redirect()
    {
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        $path = $this->request_path();
        if (null === $path) {
            return;
        }

        $target = null;

        if (is_category() || is_tax('product_cat')) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && $this->parents_in_play($term)) {
                $target = $this->canonical_target($path, get_term_link($term));
            } elseif ($term instanceof WP_Term && self::term_is_stripped($term)) {
                // The base of this language first (/de/kategorie/x/), then the plain one.
                $link   = get_term_link($term);
                $target = $this->forward_target($path, self::raw_base($term, $term->taxonomy), $link)
                    ?: $this->forward_target($path, self::base($term->taxonomy), $link);
            }
        } elseif (is_singular('product')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && self::product_is_stripped($post) && self::follows_rank_math()) {
                // Every other address of the product goes to its own, as
                // Rank Math redirects them.
                $target = $this->canonical_target($path, get_permalink($post));
            } elseif ($post instanceof WP_Post && self::product_is_stripped($post)) {
                $link   = get_permalink($post);
                $target = self::product_base_has_category() ? null : $this->forward_target($path, self::raw_base($post, 'product'), $link);
                $target = $target ?: $this->forward_target($path, self::base('product'), $link);
            }
        } elseif (is_404() || $this->is_orphan_feed()) {
            $target = $this->backward_target($path) ?: $this->flat_target($path);
        }

        // Never send an address to itself. /kind/page/9/ past the last page
        // is a 404, and with base and parent slugs both out of product
        // category links backward_target() rebuilt that same address from
        // the term link: a 301 to itself, for ever (1.3.15).
        if ($target && !is_wp_error($target) && $this->link_path($target) === strtolower($path)) {
            $target = null;
        }

        if ($target && !is_wp_error($target)) {
            $query = isset($_SERVER['QUERY_STRING']) ? sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING'])) : '';
            if ('' !== $query) {
                $target = $this->with_request_query($target, $query);
            }
            // Without this a browser keeps a 301 for ever, also a wrong one:
            // after 1.3.14 sub-categories stayed broken for whoever had seen
            // the redirect, long after the site itself was right again.
            nocache_headers();
            wp_safe_redirect($target, 301, 'TamRank');
            exit;
        }
    }

    /**
     * A feed for a post or page name that matched nothing: what /x/feed/
     * becomes once x is no longer a stripped term.
     *
     * @return bool
     */
    private function is_orphan_feed()
    {
        global $wp_query;
        return is_feed()
            && ('' !== (string) get_query_var('name') || '' !== (string) get_query_var('pagename'))
            && $wp_query instanceof WP_Query
            && 0 === (int) $wp_query->post_count;
    }

    /**
     * The requested path relative to the home URL, without slashes at the
     * ends and without the query string. Null when it cannot be read.
     *
     * @return string|null
     */
    private function request_path()
    {
        if (empty($_SERVER['REQUEST_URI'])) {
            return null;
        }
        $uri  = (string) wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH);
        $home = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        if ('' !== $home && '/' !== $home && 0 === strpos($uri, $home)) {
            $uri = substr($uri, strlen($home));
        }
        return trim(rawurldecode($uri), '/');
    }

    /**
     * The new address when the request still carries the base, else null.
     *
     * @param string $path   Requested path.
     * @param string $base   Base that was taken out.
     * @param string $link   The item's stripped link.
     * @return string|null
     */
    private function forward_target($path, $base, $link)
    {
        if (is_wp_error($link) || '' === $base) {
            return null;
        }
        $request = $path;
        $lang    = self::language_prefix($path);
        if ('' !== $lang) {
            // Same language in the stripped link: compare without it.
            $path = substr($path, strlen($lang));
            $link_lang = self::language_prefix($this->link_path($link) . '/');
            if ($link_lang !== $lang) {
                return null;
            }
        }
        $front = trim((string) $GLOBALS['wp_rewrite']->front, '/');
        $lower = strtolower($path);
        $prefix = null;
        foreach (array_filter(array('' !== $front ? $front . '/' . $base : '', $base)) as $candidate) {
            if (0 === strpos($lower, strtolower($candidate) . '/')) {
                $prefix = $candidate;
                break;
            }
        }
        if (null === $prefix) {
            return null;
        }
        $item  = trim(rawurldecode((string) wp_parse_url($link, PHP_URL_PATH)), '/');
        $home  = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ('' !== $home && 0 === strpos($item, $home . '/')) {
            $item = substr($item, strlen($home) + 1);
        }
        if ('' !== $lang && 0 === strpos($item, $lang)) {
            $item = substr($item, strlen($lang));
        }
        // Whatever follows the item in the old address: page/2, feed, embed.
        $old_item = substr($path, strlen($prefix) + 1);
        $tail     = '';
        $item_rel = '' !== $front && 0 === strpos($item, $front . '/') ? substr($item, strlen($front) + 1) : $item;
        if (0 === strpos(strtolower($old_item), strtolower($item_rel))) {
            $tail = trim(substr($old_item, strlen($item_rel)), '/');
        }
        // A stripped address can start with the base's slug itself: a
        // product in category 'shop' under /shop/%product_cat%/ is /shop/x/.
        // That is the item's own address, not an old one (1.3.15: 301 to
        // itself, a loop).
        $target = $this->join($link, $tail);
        return strtolower($request) === $this->link_path($target) ? null : $target;
    }

    /**
     * Parent slugs are, or were, taken out of this product category's links.
     * Then every address it answers on, with or without base or parents,
     * goes to the one its link has now.
     *
     * @param WP_Term $term
     * @return bool
     */
    private function parents_in_play(WP_Term $term)
    {
        if ('product_cat' !== $term->taxonomy) {
            return false;
        }
        $state = self::get_state();
        return self::parents_are_stripped($term) || !empty($state['ever']['product_cat_parents']);
    }

    /**
     * The term's link when the request used another address for it, with
     * whatever followed the archive (page/2, feed, embed). Else null.
     *
     * @param string          $path
     * @param string|WP_Error $link
     * @return string|null
     */
    private function canonical_target($path, $link)
    {
        if (is_wp_error($link)) {
            return null;
        }
        list($item, $tail) = $this->split_tail($path);
        $own  = trim(rawurldecode((string) wp_parse_url($link, PHP_URL_PATH)), '/');
        $home = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ('' !== $home && 0 === strpos($own, $home . '/')) {
            $own = substr($own, strlen($home) + 1);
        }
        if (strtolower($item) === strtolower($own)) {
            return null;
        }
        return $this->join($link, $tail);
    }

    /**
     * Split what can follow an archive address off a path.
     *
     * @param string $path
     * @return array{0:string,1:string} Item path and tail.
     */
    private function split_tail($path)
    {
        if (preg_match('#^(.+?)/((?:feed/)?(?:feed|rdf|rss|rss2|atom)|embed|page/[0-9]+)$#', $path, $m)) {
            return array($m[1], $m[2]);
        }
        return array($path, '');
    }

    /**
     * The address with the base back, for a stripped URL that now 404s.
     *
     * @param string $path
     * @return string|null
     */
    private function backward_target($path)
    {
        $state = self::get_state();
        if (empty($state['ever']) || '' === $path) {
            return null;
        }

        list($path, $tail) = $this->split_tail($path);
        $lang = self::language_prefix($path);
        if ('' !== $lang) {
            $path = substr($path, strlen($lang));
        }
        $front = trim((string) $GLOBALS['wp_rewrite']->front, '/');
        if ('' !== $front && 0 === strpos($path, $front . '/')) {
            $path = substr($path, strlen($front) + 1);
        }

        foreach (array('category', 'product_cat') as $taxonomy) {
            if (empty($state['ever'][$taxonomy]) || self::is_active($taxonomy) || !taxonomy_exists($taxonomy)) {
                continue;
            }
            $term = $this->term_by_path($path, $taxonomy);
            if ($term) {
                $link = get_term_link($term);
                return is_wp_error($link) ? null : $this->join($link, $tail);
            }
        }

        // /coats/ was a sub-category on its own slug (parent slugs and base
        // out); one of the two is back now.
        if (!empty($state['ever']['product_cat_parents']) && false === strpos($path, '/') && taxonomy_exists('product_cat')) {
            $term = get_term_by('slug', sanitize_title($path), 'product_cat');
            if ($term instanceof WP_Term && $term->parent) {
                $link = get_term_link($term);
                return is_wp_error($link) ? null : $this->join($link, $tail);
            }
        }

        if (!empty($state['ever']['product']) && !self::is_active('product') && '' === $tail && post_type_exists('product')) {
            $parts   = explode('/', $path);
            $product = get_page_by_path(end($parts), OBJECT, 'product');
            if ($product && 'publish' === $product->post_status) {
                $link = get_permalink($product);
                // Deeper only as the product's old stripped address: its
                // link under a %product_cat% base, without the base.
                $base = self::base('product');
                if (1 === count($parts) || strtolower($path) === preg_replace('#^' . preg_quote(strtolower($base), '#') . '/#', '', $this->link_path($link))) {
                    return $link;
                }
            }
        }

        return null;
    }

    /**
     * The real address of a sub-category asked for on its bare slug.
     *
     * 1.3.14 took the parent slugs out of links that had already lost their
     * base, so sitemaps, menus and breadcrumbs on such a site carried
     * /kind/ for /ouder/kind/, and that address was a 404. Whatever picked
     * those up lands on the real address again (1.3.15).
     *
     * The category must keep its parent slugs and have lost its base. A page,
     * post or product with that slug is left alone, and the address it sends
     * to is always a different one with a rule of its own, so this cannot
     * come back to itself.
     *
     * @param string $path
     * @return string|null
     */
    private function flat_target($path)
    {
        list($item, $tail) = $this->split_tail((string) $path);
        $lang = self::language_prefix($item);
        if ('' !== $lang) {
            $item = substr($item, strlen($lang));
        }
        $front = trim((string) $GLOBALS['wp_rewrite']->front, '/');
        if ('' !== $front && 0 === strpos($item, $front . '/')) {
            $item = substr($item, strlen($front) + 1);
        }
        if ('' === $item || false !== strpos($item, '/') || in_array(strtolower($item), self::RESERVED, true)) {
            return null;
        }

        $slug = sanitize_title($item);
        foreach (array('product_cat', 'category') as $taxonomy) {
            if (!self::is_active($taxonomy) || ('product_cat' === $taxonomy && self::is_active('product_cat_parents'))) {
                continue;
            }
            $term = get_term_by('slug', $slug, $taxonomy);
            if (!$term instanceof WP_Term || !$term->parent || !self::term_is_stripped($term)) {
                continue;
            }
            if (get_page_by_path($slug, OBJECT, array('page', 'post', 'product'))) {
                return null;
            }
            $link = get_term_link($term);
            if (is_wp_error($link) || strtolower($this->link_path($link)) === strtolower(trim($lang . $item, '/'))) {
                return null;
            }
            return $this->past_cached_redirect($slug, $this->join($link, $tail));
        }
        return null;
    }

    /**
     * A browser that saw 1.3.14's 301 from /ouder/kind/ to /kind/ still has
     * it, and that one plus the 301 back here is a loop (the browser gives up
     * with ERR_TOO_MANY_REDIRECTS). Such a browser is back within a second,
     * with this cookie: a query string takes it past its own cache. Crawlers
     * send no cookie and only ever see the 301.
     *
     * @param string $slug
     * @param string $target
     * @return string
     */
    private function past_cached_redirect($slug, $target)
    {
        $mark = substr(md5($slug), 0, 12);
        if (isset($_COOKIE[self::LOOP_COOKIE]) && $mark === $_COOKIE[self::LOOP_COOKIE]) {
            nocache_headers();
            wp_safe_redirect(add_query_arg('tamrank-url', '1', $target), 302, 'TamRank');
            exit;
        }
        setcookie(self::LOOP_COOKIE, $mark, time() + 30, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
        return $target;
    }

    /**
     * A term found by its full slug path, or null.
     *
     * @param string $path
     * @param string $taxonomy
     * @return WP_Term|null
     */
    private function term_by_path($path, $taxonomy)
    {
        $parts = array_values(array_filter(explode('/', $path), 'strlen'));
        if (!$parts) {
            return null;
        }
        $leaf = get_term_by('slug', sanitize_title(end($parts)), $taxonomy);
        if (!$leaf instanceof WP_Term) {
            return null;
        }
        $paths = $this->term_paths_for($leaf);
        return strtolower(implode('/', $parts)) === $paths ? $leaf : null;
    }

    /** Full path of one term. */
    public function term_paths_for(WP_Term $term)
    {
        $path = array(urldecode($term->slug));
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $ancestor_id) {
            $ancestor = get_term($ancestor_id, $term->taxonomy);
            if ($ancestor instanceof WP_Term) {
                array_unshift($path, urldecode($ancestor->slug));
            }
        }
        return strtolower(implode('/', $path));
    }

    /**
     * Carry the request's query over to a redirect target, without repeating
     * a key the target already has: WPML in parameter mode puts ?lang=en on
     * the target itself, and /category/x/?lang=en went to ?lang=en&lang=en
     * (1.3.15). The target's own value wins, it names the language of the
     * address it points to.
     *
     * @param string $target
     * @param string $query
     * @return string
     */
    private function with_request_query($target, $query)
    {
        $own = array();
        $at  = strpos($target, '?');
        if (false !== $at) {
            foreach (explode('&', (string) strtok(substr($target, $at + 1), '#')) as $pair) {
                $own[strtolower(urldecode((string) strtok($pair, '=')))] = true;
            }
        }
        $keep = array();
        foreach (explode('&', $query) as $pair) {
            if ('' === $pair) {
                continue;
            }
            $key = strtolower(urldecode((string) strtok($pair, '=')));
            if (!isset($own[$key])) {
                $keep[] = $pair;
            }
        }
        if (!$keep) {
            return $target;
        }
        return $target . (false === $at ? '?' : '&') . implode('&', $keep);
    }

    /**
     * @param string $link
     * @param string $tail
     * @return string
     */
    private function join($link, $tail)
    {
        if ('' === $tail) {
            return $link;
        }
        // The tail belongs on the path, not after a query: WPML in parameter
        // mode hands over /kind/?lang=en, and /kind/?lang=en/page/2/ opened
        // page 1 (1.3.15).
        $suffix = '';
        $cut    = strcspn($link, '?#');
        if ($cut < strlen($link)) {
            $suffix = substr($link, $cut);
            $link   = substr($link, 0, $cut);
        }
        return user_trailingslashit(trailingslashit($link) . $tail, 'paged') . $suffix;
    }
}
