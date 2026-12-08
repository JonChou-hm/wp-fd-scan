<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Competitor_Coexistence {
    private static $instance = null;

    /** The output buffer level of buffer_aioseo_head_output, null while none is open. */
    private $aioseo_buffer_level = null;

    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        add_filter('aioseo_disable_title_rewrites', [$this, 'disable_aioseo_title_rewrites'], 20);
        add_filter('wpseo_frontend_presenters', [$this, 'filter_yoast_presenters'], 20, 2);
        add_action('wp', [$this, 'schedule_late_head_suppression'], 999);
    }

    /**
 * Whether Rank Forge should suppress the output of other active SEO plugins
 * (Yoast, Rank Math, AIOSEO, SEOPress).
 *
 * What suppression means is the same for each of the four: the page carries
 * Rank Forge's meta description, robots, Open Graph / Twitter tags and JSON-LD
 * schema, and the neighbour's are taken off. The canonical is the one
 * exception: the neighbour's goes only when Rank Forge prints a canonical on
 * that page (a singular page, not an attachment, with a custom canonical of
 * ours); with none the neighbour's (or core's) stays as the one on the page.
 * The title needs no removal: ours comes last through
 * `pre_get_document_title` (PHP_INT_MAX).
 *
 * The search engine verification codes (Google Search Console, Bing, Yandex,
 * Baidu, Pinterest...) of every neighbour stay: Rank Forge prints none, and
 * taking them off would cost the owner the proof of the site.
 * - AIOSEO: not switched off whole (`aioseo_disable` takes its verification
 * codes too). Its description (`aioseo_description`), robots
 * (`aioseo_robots_meta`), canonical (`aioseo_canonical_url`) and its social
 * and schema views (`aioseo_meta_views`) are filtered while it prints its
 * head (its home page description, which falls back to the tagline past the filter, is cut out of its block),
 * and its title rewrite is off (`aioseo_disable_title_rewrites`).
 * - Yoast: its head presenters (`wpseo_frontend_presenters`) and its robots,
 * which it adds through core `wp_robots` (WP_Robots_Integration).
 * - Rank Math: its callbacks on `rank_math/head`.
 * - SEOPress: its callbacks on `wp_head` and `wp_robots`.
 * Yoast's robots, Rank Math, SEOPress and AIOSEO are taken off at `wp_head` 0,
 * after they hooked in (Rank Math builds its head objects at `wp`).
 *
 * The neighbour's output is found by class and method name (Yoast, Rank Math,
 * SEOPress) or by filter name (AIOSEO). A rename on their side makes the removal
 * stop working without any error: duplicates come back. Checked against Yoast
 * SEO 27.3, Rank Math 1.0.267, AIOSEO 4.9.5.1 and SEOPress 9.7.4 (20.10.2026);
 * recheck on a new major of any of them (e2e RANK-COEX).
 *
 * the Settings → General toggle was removed in favor of "works out
 * of the box". Suppression is now always-on at the code level — running two
 * SEO plugins that both emit meta/OG/canonical is an antipattern that
 * produces duplicate tags. Any previously-stored `false` in
 * `rankforge_suppress_competitors` is intentionally ignored. (If support
 * ever needs an escape hatch for a third-party schema plugin, reintroduce a
 * hidden Advanced toggle per the ticket's note.)
 *
 * @return bool
 */
    public static function is_suppression_enabled() {
        return true;
    }

    /**
 * AIOSEO rewrites the title through its own filters and, on themes without title-tag support, by buffering the page
 * (Main\Head::registerTitleHooks, at `wp` 1000). Ours has to stay the title, so its rewrite is off.
 */
    public function disable_aioseo_title_rewrites($disabled) {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return $disabled;
        if (!self::is_suppression_enabled()) return $disabled;
        return true;
    }

    /**
 * AIOSEO prints its head from one `wp_head` 1 callback (Main\Head::output, views meta / social / schema / clarity).
 * Switching it off whole (`aioseo_disable`) takes its site verification codes with it, so its own filters take off
 * only what Rank Forge prints: the description, robots, the canonical (when ours is on the page), the Open Graph /
 * Twitter view and the schema view. Added at `wp_head` 0, before its output.
 */
    public function suppress_aioseo_head_output() {
        add_filter('aioseo_description', '__return_empty_string', 20);
        add_filter('aioseo_robots_meta', '__return_empty_array', 20);
        add_filter('aioseo_canonical_url', [$this, 'filter_aioseo_canonical'], 20);
        add_filter('aioseo_meta_views', [$this, 'filter_aioseo_views'], 20);
    }

    /**
 * The home page is the one place where AIOSEO's description comes back after its filter blanked it: with no
 * description of its own it falls back to the site tagline (Meta\Description::getHomePageDescription, outside the
 * filter). So what AIOSEO prints between its two comments (`<!-- All in One SEO x - aioseo.com -->` ...
 * `<!-- All in One SEO -->`) is held from `wp_head` 0 to 2 and its description tag is cut out; the page keeps the
 * one of Rank Forge, printed outside those comments.
 */
    public function buffer_aioseo_head_output() {
        if ($this->aioseo_buffer_level !== null) return;
        // wporg-advisory-ok: the buffer opens on wp_head 0 and release_aioseo_head_output closes it on wp_head 2 of the same request, only if it is still the top buffer (ob_get_level is checked first).
        ob_start([$this, 'strip_aioseo_description']);
        $this->aioseo_buffer_level = ob_get_level();
    }

    public function release_aioseo_head_output() {
        if ($this->aioseo_buffer_level === null) return;
        $level = $this->aioseo_buffer_level;
        $this->aioseo_buffer_level = null;
        // Only the buffer this class opened; one a neighbour left open above it is not closed here.
        if (ob_get_level() === $level) {
            ob_end_flush();
        }
    }

    public function strip_aioseo_description($html) {
        $stripped = preg_replace_callback(
            '/(<!-- All in One SEO[^>]*? - aioseo\.com -->)(.*?)(<!-- All in One SEO[^>]*? -->)/s',
            static function ($m) {
                return $m[1] . preg_replace('/[ \t]*<meta\s+name=["\']description["\'][^>]*>[ \t]*\R?/i', '', $m[2]) . $m[3];
            },
            (string) $html
        );
        return $stripped === null ? (string) $html : $stripped;
    }

    public function filter_aioseo_canonical($canonical) {
        return $this->has_rankforge_custom_canonical() ? '' : $canonical;
    }

    public function filter_aioseo_views($views) {
        if (!is_array($views)) return $views;
        foreach ($views as $key => $view) {
            if (in_array($key, ['social', 'schema'], true) || in_array(basename((string) $view), ['social.php', 'schema.php'], true)) {
                unset($views[$key]);
            }
        }
        return $views;
    }

    public function filter_yoast_presenters($presenters, $context) {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !is_array($presenters)) {
            return $presenters;
        }

        if (!self::is_suppression_enabled()) {
            return $presenters;
        }

        return array_values(array_filter($presenters, function($presenter) {
            $class = is_object($presenter) ? get_class($presenter) : '';
            if ($class === '') {
                return true;
            }

            if ($class === 'Yoast\\WP\\SEO\\Presenters\\Canonical_Presenter' && $this->has_rankforge_custom_canonical()) {
                return false;
            }

            $blocked_exact = [
                'Yoast\\WP\\SEO\\Presenters\\Meta_Description_Presenter',
                'Yoast\\WP\\SEO\\Presenters\\Robots_Presenter',
                'Yoast\\WP\\SEO\\Presenters\\Schema_Presenter',
            ];
            if (in_array($class, $blocked_exact, true)) {
                return false;
            }

            foreach ([
                'Yoast\\WP\\SEO\\Presenters\\Open_Graph\\',
                'Yoast\\WP\\SEO\\Presenters\\Twitter\\',
            ] as $blocked_prefix) {
                if (strpos($class, $blocked_prefix) === 0) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function schedule_late_head_suppression() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (!self::is_suppression_enabled()) return;
        add_action('wp_head', [$this, 'suppress_seopress_head_output'], 0);
        add_action('wp_head', [$this, 'suppress_rankmath_head_output'], 0);
        add_action('wp_head', [$this, 'suppress_yoast_head_output'], 0);
        add_action('wp_head', [$this, 'suppress_aioseo_head_output'], 0);
        add_action('wp_head', [$this, 'buffer_aioseo_head_output'], 0);
        add_action('wp_head', [$this, 'release_aioseo_head_output'], 2);
        add_action('wp_head', [$this, 'ensure_wp_robots_output'], 0);
    }

    /**
 * Rank Math prints through its own `rank_math/head` action (run from wp_head 1):
 * description, robots, canonical (Frontend\Head), Open Graph / Twitter
 * (OpenGraph\Facebook, OpenGraph\Twitter, OpenGraph\Slack) and the JSON-LD
 * graph (Schema\JsonLD). Its title and the rest stay.
 */
    public function suppress_rankmath_head_output() {
        global $wp_filter;
        if (empty($wp_filter['rank_math/head'])) return;

        $has_custom_canonical = $this->has_rankforge_custom_canonical();

        $this->remove_callbacks_from_hook('rank_math/head', function($callback) use ($has_custom_canonical) {
            $name = $this->callback_name($callback);
            if (strpos($name, 'RankMath\\OpenGraph\\') === 0) return true;
            if ($has_custom_canonical && $name === 'RankMath\\Frontend\\Head::canonical') return true;
            return in_array($name, [
                'RankMath\\Frontend\\Head::metadesc',
                'RankMath\\Frontend\\Head::robots',
                'RankMath\\Schema\\JsonLD::json_ld',
            ], true);
        });
    }

    /**
 * Yoast hands its robots to core `wp_robots` at PHP_INT_MAX - 10, after ours,
 * and they replace ours in the one robots tag. The presenter filter cannot
 * reach that path (its Robots_Presenter is only the fallback without
 * `wp_robots`), so the integration's filter is taken off here.
 */
    public function suppress_yoast_head_output() {
        $this->remove_callbacks_from_hook('wp_robots', function($callback) {
            return $this->callback_name($callback) === 'Yoast\\WP\\SEO\\Integrations\\Front_End\\WP_Robots_Integration::add_robots';
        });
    }

    /**
 * SEOPress prints its site verification codes (Google, Bing, Pinterest, Yandex, Baidu, Facebook domain, Seznam) from
 * `seopress_advanced_advanced_*_hook` at wp_head 2: those stay. Its social hooks go by name, only the ones whose tag Rank Forge
 * prints too (og:url / site_name / type / title / description / image, twitter:card / title / description / image).
 */
    public function suppress_seopress_head_output() {
        $has_custom_canonical = $this->has_rankforge_custom_canonical();

        $this->remove_wp_head_callbacks(function($callback) {
            $name = $this->callback_name($callback);
            if (strpos($name, 'SEOPress\\Actions\\Front\\Metas\\DescriptionMeta::') === 0) return true;
            return in_array($name, [
                'seopress_titles_the_description',
                'seopress_titles_advanced_robots_hook',
                'seopress_social_website_option',
                // Its social hooks that print a tag Rank Forge prints itself (RANKFORGE_Meta_Generator::output_meta_tags). The
                // others are not duplicates: og:locale, article:*, fb:pages / fb:admins / fb:app_id, twitter:site / creator and
                // fediverse:creator are tags Rank Forge has no counterpart for, so they stay or the page loses them.
                'seopress_social_facebook_og_url_hook',
                'seopress_social_facebook_og_site_name_hook',
                'seopress_social_facebook_og_type_hook',
                'seopress_social_fb_title_hook',
                'seopress_social_fb_desc_hook',
                'seopress_social_fb_img_hook',
                'seopress_social_twitter_card_summary_hook',
                'seopress_social_twitter_title_hook',
                'seopress_social_twitter_desc_hook',
                'seopress_social_twitter_img_hook',
            ], true);
        });

        if ($has_custom_canonical) {
            $this->remove_wp_head_callbacks(function($callback) {
                return in_array($this->callback_name($callback), [
                    'seopress_titles_canonical_post_hook',
                    'seopress_titles_canonical_term_hook',
                    'seopress_titles_canonical_hook',
                ], true);
            });
        }

        remove_filter('wp_robots', 'seopress_robots_wc_pages', 20);
    }

    /**
 * Keeps the one robots tag of the page right when a neighbour has emptied core's `wp_robots`.
 *
 * Rank Math calls `remove_all_filters('wp_robots')` (includes/frontend/class-head.php), which takes off core's own
 * filters too, not only the ones of Rank Math. Core uses them to make a search results page, an embed and a site
 * that discourages search engines «noindex», to add `max-image-preview:large` and to keep a reply-to-comment link
 * out of the index (`wp-includes/default-filters.php`, WordPress 6.9). Without them the search page of the site was
 * served «index, follow». So what core hooks on `wp_robots` is put back, exactly as core hooks it, for each one
 * that is missing, and ours goes after them (they run first, as with no neighbour, so a «noindex» of core is not
 * followed by an «index» of ours).
 */
    public function ensure_wp_robots_output() {
        $restored = false;
        foreach (self::core_wp_robots_filters() as $core_filter) {
            if (function_exists($core_filter) && has_filter('wp_robots', $core_filter) === false) {
                add_filter('wp_robots', $core_filter);
                $restored = true;
            }
        }

        if (class_exists('RANKFORGE_Robots_Meta')) {
            $ours     = [RANKFORGE_Robots_Meta::instance(), 'filter_wp_robots'];
            $priority = has_filter('wp_robots', $ours);
            if ($restored && $priority !== false) {
                remove_filter('wp_robots', $ours, (int) $priority);
                $priority = false;
            }
            if ($priority === false) {
                add_filter('wp_robots', $ours);
            }
        }

        if (function_exists('wp_robots') && !has_action('wp_head', 'wp_robots')) {
            add_action('wp_head', 'wp_robots', 1);
        }
    }

    /**
 * What core hooks on `wp_robots` for a page view, in core's order (default-filters.php). The reply-to-comment one
 * is hooked by core only for those requests.
 *
 * @return string
 */
    private static function core_wp_robots_filters() {
        $filters = [
            'wp_robots_noindex',
            'wp_robots_noindex_embeds',
            'wp_robots_noindex_search',
            'wp_robots_max_image_preview_large',
        ];
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only to mirror core's own condition, nothing is stored.
        if (isset($_GET['replytocom']) || (isset($_GET['unapproved']) && isset($_GET['moderation-hash']))) {
            $filters[] = 'wp_robots_no_robots';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return $filters;
    }

    /**
 * Whether Rank Forge prints a canonical on this page. The answer is the generator's own rule
 * (RANKFORGE_Meta_Generator::printed_canonical_url), the one its output and the other steps that make way for it use: a
 * singular front-end page, not an attachment, that has a custom canonical. Only then the neighbour's canonical goes;
 * otherwise the page would be left without one.
 */
    private function has_rankforge_custom_canonical() {
        return class_exists('RANKFORGE_Meta_Generator')
            && RANKFORGE_Meta_Generator::printed_canonical_url() !== '';
    }

    private function remove_wp_head_callbacks($should_remove) {
        $this->remove_callbacks_from_hook('wp_head', $should_remove);
    }

    private function remove_callbacks_from_hook($hook, $should_remove) {
        global $wp_filter;
        if (empty($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks)) return;

        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $data) {
                $callback = $data['function'] ?? null;
                if (!$callback || !$should_remove($callback)) continue;
                remove_action($hook, $callback, (int) $priority);
            }
        }
    }

    private function callback_name($callback) {
        if (is_string($callback)) return $callback;
        if (is_array($callback) && isset($callback[0], $callback[1])) {
            $owner = is_object($callback[0]) ? get_class($callback[0]) : (string) $callback[0];
            return $owner . '::' . $callback[1];
        }
        return '';
    }
}
