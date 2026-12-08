<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_URL')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_URL
    {
        /** @var Tricot father class */
        private $tricot;

        public $source_id;
        public $element;
        public $type;
        public $item_id;
        public $homepath;

        public $cache_url = [];

        public $force_default_lang_prefix;

        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_action('rewrite_rules_array', array($this, 'tricot_rewrit_rules'), 99, 1);

            if (!is_admin()) {

                add_action('init', array($this, 'tricot_rewrit_endpoint'), 1);


                add_action('parse_request', array($this, 'define_current_language'), 1, 1);
                add_filter('query_vars', array($this, 'tricot_query_vars'), 10, 1);

                // add_filter('locale', array($this, 'tricot_set_locale'), 1, 1);

                add_action('template_redirect', array($this, 'tricot_template_redirect'), 1);

                add_filter('home_url', array($this, 'tricot_home_url'), 1, 4);

                add_action('wp_head', array($this, 'add_meta_alternative'));

                add_action('wp_head', array($this, 'override_canonical_link'), 1);

                add_action('wp_head', array($this, 'set_default_locale'), 9999);

                //Sitemaps WordPress
                add_action('init', array($this, 'tricot_register_sitemap'));
            }

            add_action('save_post', array($this, 'crawl_pages_after_save'), 10, 3);
            add_action('tricot_cron_indexation', array($this, 'cron_indexation'));

            // Schedule personnalisée pour le cron de détection. Enregistrée
            // INCONDITIONNELLEMENT (même quand le cron est désactivé) — sinon
            // WP ne retrouverait pas l'interval si l'option est réactivée plus
            // tard avec un tick programmé en DB orphelin.
            add_filter('cron_schedules', array($this, 'register_cron_intervals'));

            // Vérifie à chaque requête WP que le schedule actif correspond à
            // l'option sauvée. Idempotent via wp_next_scheduled.
            add_action('init', array($this, 'ensure_detection_cron_scheduled'));

            // Régénère les règles de réécriture une fois par version. Nos
            // règles par langue sont injectées via rewrite_rules_array, mais
            // WordPress ne persiste les règles qu'au flush — sans ça, les URL
            // de pages imbriquées traduites tombent en 404 tant que l'admin
            // n'a pas re-sauvé ses permaliens. Idempotent : flush une seule
            // fois quand le tampon de version ne correspond pas.
            add_action('init', array($this, 'ensure_language_rewrite_rules'), 100);

            $this->force_default_lang_prefix = get_option('tricot_force_default_lang_prefix', false);
        }

        /**
         * One-shot rewrite-rule flush, version-stamped.
         *
         * tricot_rewrit_rules() injects a per-language catch-all into the rules
         * array, but WordPress only persists rewrite rules on flush. On a site
         * that hasn't re-saved its permalinks since this version shipped, the
         * catch-all is missing from the stored rules and translated nested URLs
         * 404. Flush once per version so the fix applies without a manual
         * "Settings > Permalinks > Save".
         *
         * @since 3.6.11
         */
        public function ensure_language_rewrite_rules()
        {
            if (wp_doing_ajax() || wp_is_json_request() || (defined('DOING_CRON') && DOING_CRON)) {
                return;
            }
            if (get_option('tricot_rewrite_rules_version') === TRICOT_VERSION) {
                return; // Already flushed for this version.
            }
            // Soft flush (no .htaccess rewrite); regenerates the stored rules,
            // re-running tricot_rewrit_rules() so the catch-all is persisted.
            flush_rewrite_rules(false);
            update_option('tricot_rewrite_rules_version', TRICOT_VERSION);
        }

        function override_canonical_link()
        {
            if ($this->tricot->current_language != $this->tricot->default_language) {
                $href = $this->get_source_url($this->source_id);
                if (!$href) {
                    return '';
                }

                add_filter('seopress_titles_canonical', '__return_false');
                remove_action('wp_head', 'rel_canonical');
                echo '<link rel="canonical" href="', esc_attr(htmlspecialchars(urldecode($href))), '" />' . "\n";
            }
        }

        function tricot_home_url($url, $path, $orig_scheme, $blog_id)
        {
            if ($this->tricot->current_language && ($this->tricot->current_language != $this->tricot->default_language || $this->force_default_lang_prefix)) {
                //  $permalink = "/" . $this->tricot->current_language . $permalink;
                $original_url = $url;
                $scheme = $orig_scheme;

                if (empty($blog_id) || !is_multisite()) {
                    $url = get_option('home');
                } else {
                    switch_to_blog($blog_id);
                    $url = get_option('home');
                    restore_current_blog();
                }

                if (!in_array($scheme, array('http', 'https', 'relative'), true)) {
                    if (is_ssl()) {
                        $scheme = 'https';
                    } else {
                        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
                    }
                }

                $url = set_url_scheme($url, $scheme);

                $this->homepath = wp_parse_url($url, PHP_URL_PATH);
                if ($path && is_string($path)) {

                    $path = preg_replace('/^' . preg_quote($this->homepath, '/') . '/', '', $path);
                    $path = preg_replace('/^\/?' . preg_quote($this->tricot->current_language, '/') . '(?=\/|$)/', '', $path);
                    $url .= '/' . $this->tricot->current_language . '/' . ltrim($path, '/');
                }
            }


            return $url;
        }

        function tricot_template_redirect()
        {
            // Redirect to prefixed URL when force_default_lang_prefix is enabled
            // and the URL has no language prefix
            if ($this->force_default_lang_prefix
                && $this->tricot->current_language === $this->tricot->default_language
                && !is_admin()
                && !wp_doing_ajax()
                && !wp_is_json_request()
            ) {
                global $wp;
                $request = trim($wp->request, '/');
                $lang = $this->tricot->default_language;

                // Check if request already starts with the language prefix
                if (!preg_match('/^' . preg_quote($lang, '/') . '(\/|$)/', $request)) {
                    // Build URL manually to bypass the home_url filter
                    $raw_home = rtrim(get_option('home'), '/');
                    $redirect_url = $raw_home . '/' . $lang . '/' . $request;
                    // Preserve query string
                    if (!empty($_SERVER['QUERY_STRING'])) {
                        $redirect_url .= '?' . sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING']));
                    }
                    wp_safe_redirect($redirect_url, 301);
                    exit;
                }
            }

            $element = "nosource";
            $type = "";
            $item_id = 0;

            if (is_front_page()) {
                remove_action('template_redirect', 'redirect_canonical');
                //TODO get source si page last blog
                $element = "post";
                $item_id = get_the_ID();
                $type = "page";
            } elseif (is_singular() || is_page()) {
                $element = "post";
                $item_id = get_the_ID();
                $type = get_post_type();

            } elseif (is_post_type_archive() || is_home()) {
                $element = "archive";
                $type = get_post_type();
            } elseif (is_tag() || is_tax() || is_category()) {
                $object = get_queried_object();
                $element = "taxonomy";
                $type = $object->taxonomy;
                $item_id = $object->term_id;
            } elseif (is_author()) {
                $object = get_queried_object();
                $element = "author";
                // Fixed "author" type (not get_post_type(), which varies with
                // the loop) so the front-end source matches the one the crawler
                // creates for author archives.
                $type = "author";
                $item_id = $object->ID;
            } elseif (is_year()) {
                $object = get_queried_object();
                $element = "archive";
                $type = get_post_type();
                //$item_id =  get_the_date("Y");
            } elseif (is_month()) {
                $element = "archive";
                $type = get_post_type();
                // $item_id =  get_the_date("Ym");
            } elseif (is_day()) {
                $element = "archive";
                $type = get_post_type();
                //    $item_id =  get_the_date("Ymd");
            } elseif (is_search()) {
                $element = "search";
            } elseif (is_404()) {
                $element = "404";
            } else {
                $object = get_queried_object();
            }
            $this->item_id = $item_id;
            $this->type = $type;
            $this->element = $element;

            if ($element === 'post' && $this->tricot->is_source_post_type_excluded($type)) {
                return;
            }

            if ($this->tricot->current_language != $this->tricot->default_language) {

                // Redirect to default language if this page is excluded from the current language
                if ($element === 'post' && $item_id
                    && $this->tricot->is_language_excluded_for_post($item_id, $this->tricot->current_language)) {
                    $default_url = $this->get_link_by_source($item_id, $element, $type);
                    if ($default_url) {
                        wp_safe_redirect($default_url, 301);
                        exit;
                    }
                }

                $this->source_id = $this->get_source_id($item_id, $element, $type, $this->tricot->current_language);

                $active_languages = $this->tricot->langues_actives();
                if (!$active_languages[$this->tricot->current_language]["public"] && !(isset($_SERVER['HTTP_USER_AGENT']) && $_SERVER['HTTP_USER_AGENT'] == 'Mozilla/5.0 (compatible; TricotCrawler/1.0;)')) {
                    //TODO Permission peut voir traduction
                    if (!current_user_can('edit_posts')) {
                        wp_safe_redirect($this->get_source_url_ori($this->source_id));
                        exit;
                    }
                }
                $this->tricot->translate->get_translations();
                $this->tricot->translate->get_medias();
            }

        }

        function get_source_id($item_id, $element, $type, $lang)
        {
            if ($element === 'post' && $this->tricot->is_source_post_type_excluded($type)) {
                return null;
            }

            $source = null;

            global $wpdb;

            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT source_id FROM {$this->tricot->db->table_sources} WHERE item_id = %d AND element = %s AND type = %s  AND lang = %s", [$item_id, $element, $type, $lang]));
            if ($row !== null) {
                $source = $row->source_id;
            } else {
                // phpcs:ignore
                $result = $wpdb->insert($this->tricot->db->table_sources, array("item_id" => $item_id, "type" => $type, "element" => $element, "lang" => $lang), array("%d", "%s", "%s", "%s"));
                if ($result !== null) {
                    $source = $wpdb->insert_id;
                }
            }

            return $source;
        }


        private
        function get_link_by_source($item_id, $element, $type)
        {
            remove_filter('home_url', array($this, 'tricot_home_url'), 1, 4);
            switch ($element) {
                case "post":
                    $url = get_permalink((int)$item_id);
                    break;
                case "taxonomy":
                    $url = get_term_link((int)$item_id, $type);
                    break;
                case "archive":
                    $url = get_post_type_archive_link($type);
                    // The blog posts index has no dedicated archive link when
                    // the front page shows posts — it is the site root.
                    if ((empty($url) || is_wp_error($url)) && $type === 'post') {
                        $url = home_url('/');
                    }
                    break;
                case "author":
                    $url = get_author_posts_url((int)$item_id);
                    break;
                case "attachment":
                    $url = wp_get_attachment_url((int)$item_id);
                    break;
                case "404":
                    global $wp;
                    $url = "404";//home_url(add_query_arg(array(), $wp->request));
                    break;
                case "search":
                    global $wp;
                    $url = "search";// home_url(add_query_arg(array(), $wp->request));
                    break;

            }
            add_filter('home_url', array($this, 'tricot_home_url'), 1, 4);
            if (isset($url) && $url && !is_wp_error($url)) {
                return $url;
            }

            return "";
        }

        public
        function get_lang_url_current_page($lang)
        {
            // Return null for languages excluded from this page
            if ($this->element === 'post' && $this->item_id
                && $this->tricot->is_language_excluded_for_post($this->item_id, $lang)) {
                return null;
            }

            $url = null;

            if ($this->tricot->default_language != $lang) {
                $source_id = $this->get_source_id($this->item_id, $this->element, $this->type, $lang);
                if ($source_id) {
                    $url = $this->get_source_url($source_id);
                }
            } else {
                $url = $this->get_link_by_source($this->item_id, $this->element, $this->type);
            }

            //TODO si aucun URL Get $request URL et replace
            if (empty($url) || $url == "404") {
                global $wp;
                $url = home_url(add_query_arg(array(), $wp->request));
            }

            if (empty($url) || $url == "search") {
                global $wp;
                $url = home_url(add_query_arg(array(), $wp->request));
            }

            return $url;
        }

        public
        function get_source_url($source_id)
        {
            global $wpdb;

            if (isset($this->cache_url[$source_id])) {
                return $this->cache_url[$source_id];
            }

            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE source_id = %d ", $source_id));

            if ($row !== null) {
                $url = $this->get_link_by_source($row->item_id, $row->element, $row->type);

                if ($url) {
                    $parse_url = wp_parse_url($url);
                    $home_host_url = wp_parse_url(get_home_url(), PHP_URL_HOST);

                    if (isset($parse_url["host"]) && $parse_url["host"] == $home_host_url) {
                        //  $url = str_replace($parse_url["host"] . "/", $parse_url["host"] . "/" . $row->lang . "/", $url);
                        if (!preg_match('/^(\/wp-admin\/|\/wp-content\/|\/wp-includes\/|\/' . $row->lang . '\/)/', $parse_url["path"])) {
                            $lang_tmp = $this->tricot->current_language;
                            $this->tricot->current_language = $row->lang;
                            $url = get_home_url($url, $parse_url["path"]);
                            $this->tricot->current_language = $lang_tmp;
                        }
                    }

                    // Translate ancestor slugs in the path too. For hierarchical
                    // pages each ancestor's post_name shows up as a path segment
                    // (e.g. /en/tourisme-daffaires/why-choose-saguenay/) and must
                    // be swapped for its translated slug, otherwise child URLs keep
                    // their parents' slugs in the source language. The leaf slug is
                    // handled by the block below.
                    if ($row->element === 'post') {
                        foreach (get_post_ancestors($row->item_id) as $ancestor_id) {
                            $ancestor_name = get_post_field('post_name', $ancestor_id);
                            if (!$ancestor_name) {
                                continue;
                            }
                            $ancestor_slug = $this->get_translated_slug($ancestor_id, $row->lang);
                            if (!$ancestor_slug || $ancestor_slug === $ancestor_name) {
                                continue;
                            }
                            // Replace the whole "/ancestor_name/" path segment. The
                            // surrounding slashes keep it from matching a partial
                            // substring or the language prefix.
                            $url = preg_replace('#/' . preg_quote($ancestor_name, '#') . '(?=/)#', '/' . $ancestor_slug, $url, 1);
                        }
                    }

                    // Leaf slug. Use the stored translated slug, or backfill it
                    // from the already-translated page title when missing (pages
                    // translated before the auto-slug path ran keep an empty slug).
                    $leaf_slug = ($row->slug !== null && trim($row->slug) !== '') ? $row->slug : '';
                    if ($leaf_slug === '' && $row->element === 'post') {
                        $leaf_slug = $this->backfill_translated_slug($row->source_id, $row->item_id, $row->lang);
                    }
                    if ($leaf_slug !== '') {
                        // phpcs:ignore
                        $post = $wpdb->get_row($wpdb->prepare("SELECT {$wpdb->prefix}posts.post_name FROM {$wpdb->prefix}posts WHERE {$wpdb->prefix}posts.ID = %d", [$row->item_id]));
                        if (isset($post) && $post->post_name !== null) {
                            $pos = strrpos($url, $post->post_name);
                            if ($pos !== false) {
                                $url = substr_replace($url, $leaf_slug, $pos, strlen($post->post_name));
                            }
                        }
                    }
                    $this->cache_url[$source_id] = $url;
                    return $url;
                }
            }


            return "";
        }

        public
        function get_source_url_ori($source_id)
        {
            global $wpdb;
            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE source_id = %d ", $source_id));

            if ($row !== null) {
                $url = $this->get_link_by_source($row->item_id, $row->element, $row->type);

                if ($url) {
                    return $url;
                }
            }

            return "";
        }

        public
        function get_source_slug($source_id)
        {
            global $wpdb;

            $slug = "";
            $post_name = "";
            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE source_id = %d ", $source_id));
            if ($row !== null) {
                if ($row->slug !== null && trim($row->slug)) {
                    $slug = $row->slug;
                }
            }
            // phpcs:ignore
            $post = $wpdb->get_row($wpdb->prepare("SELECT {$wpdb->prefix}posts.post_name FROM {$wpdb->prefix}posts WHERE {$wpdb->prefix}posts.ID = %d", [$row->item_id]));
            if ($post->post_name !== null) {
                $post_name = $post->post_name;
            }

            return array("post_name" => $post_name, "slug" => $slug);
        }

        /**
         * Translated slug stored for a post item in a given language.
         *
         * Reads the `slug` saved on the source row (filled by
         * Tricot_Translate::update_slug_translation when the page title is
         * translated). Used by get_source_url() to localize ancestor path
         * segments. Returns an empty string when no translated slug exists.
         *
         * @since 3.6.11
         */
        private
        function get_translated_slug($item_id, $lang)
        {
            global $wpdb;
            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT source_id, slug FROM {$this->tricot->db->table_sources} WHERE item_id = %d AND element = %s AND lang = %s ORDER BY (slug IS NULL OR TRIM(slug) = '') ASC, source_id ASC LIMIT 1", [$item_id, 'post', $lang]));
            if (!$row) {
                return '';
            }
            if ($row->slug !== null && trim($row->slug) !== '') {
                return $row->slug;
            }

            return $this->backfill_translated_slug($row->source_id, $item_id, $lang);
        }

        /**
         * Backfill a missing translated slug from the page's translated title.
         *
         * Tricot only auto-generates a slug at the moment a title is first
         * translated (Tricot_Translate::check_translations). Pages whose title
         * was translated before that path ran keep an empty slug, so their URLs
         * stay in the source language. This lazily fills the gap: when a source
         * has no slug, derive one from its translated title (sanitize_title, the
         * same rule update_slug_translation uses), persist it, and return it.
         * Returns '' when no translated title is available.
         *
         * @since 3.6.11
         */
        private
        function backfill_translated_slug($source_id, $item_id, $lang)
        {
            global $wpdb;

            if (!$source_id || !$item_id) {
                return '';
            }

            // The page's OWN title — the exact string Tricot stored when it
            // translated the title (string_translate(get_the_title(), "title")).
            // We must match this specific original, NOT just any string captured
            // as type 'title' linked to the page: the locations table links every
            // string found on the page, so a card/heading for another entity
            // (e.g. a person's name) would otherwise leak in and become the slug.
            $page_title = get_the_title($item_id);
            if (!$page_title) {
                return '';
            }

            // phpcs:ignore
            $title = $wpdb->get_var($wpdb->prepare("SELECT t.translated FROM {$this->tricot->db->table_translations} t WHERE t.lang = %s AND t.type = %s AND t.original = %s AND t.translated IS NOT NULL AND TRIM(t.translated) <> '' ORDER BY t.validated DESC, t.id DESC LIMIT 1", [$lang, 'title', $page_title]));

            if (!$title) {
                return '';
            }

            $slug = sanitize_title($title);
            if (empty($slug)) {
                return '';
            }

            // phpcs:ignore
            $wpdb->update($this->tricot->db->table_sources, array("slug" => $slug), array("source_id" => $source_id), array("%s"), array("%d"));
            unset($this->cache_url[$source_id]);

            return $slug;
        }

        /**
         * Resolve a (possibly hierarchical) page path for an inbound request.
         *
         * Each path segment may be a translated slug or a real post_name. Maps
         * every segment back to its real post_name so WordPress can locate the
         * page, and also rebuilds the canonical translated path (for canonical
         * redirects). Slug matches win over post_name matches since an incoming
         * translated URL carries translated slugs.
         *
         * @since 3.6.11
         * @param string $path Slash-separated path (no leading language prefix).
         * @param string $lang Current language.
         * @return array|null { post_name_path, translated_path, leaf } or null
         *                     when no segment maps to a known source.
         */
        private
        function resolve_translated_path($path, $lang)
        {
            global $wpdb;

            $segments = explode('/', trim($path, '/'));
            $real = array();
            $translated = array();
            $leaf = null;
            $matched_any = false;
            $last = count($segments) - 1;

            foreach ($segments as $i => $segment) {
                // Prefer a translated-slug match; fall back to a real post_name.
                // phpcs:ignore
                $row = $wpdb->get_row($wpdb->prepare("SELECT s.source_id, s.slug, p.post_name, p.post_type FROM {$this->tricot->db->table_sources} s INNER JOIN {$wpdb->prefix}posts p ON s.item_id = p.ID WHERE s.element = %s AND s.lang = %s AND s.slug = %s LIMIT 1", ['post', $lang, $segment]));
                if ($row === null) {
                    // phpcs:ignore
                    $row = $wpdb->get_row($wpdb->prepare("SELECT s.source_id, s.slug, p.post_name, p.post_type FROM {$this->tricot->db->table_sources} s INNER JOIN {$wpdb->prefix}posts p ON s.item_id = p.ID WHERE s.element = %s AND s.lang = %s AND p.post_name = %s LIMIT 1", ['post', $lang, $segment]));
                }

                if ($row !== null && $row->post_name !== null) {
                    $matched_any = true;
                    $real[] = $row->post_name;
                    $translated[] = ($row->slug !== null && trim($row->slug) !== '') ? $row->slug : $row->post_name;
                    if ($i === $last) {
                        $leaf = $row;
                    }
                } else {
                    // Unknown segment: keep it verbatim in both representations.
                    $real[] = $segment;
                    $translated[] = $segment;
                }
            }

            if (!$matched_any) {
                return null;
            }

            return array(
                "post_name_path" => implode('/', $real),
                "translated_path" => implode('/', $translated),
                "leaf" => $leaf,
            );
        }

        public
        function get_source_type_name($source)
        {
            global $wpdb;

            $type = "other";

            if (is_int($source)) {

                // phpcs:ignore
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE source_id = %d ", $source));
            } else {
                $row = $source;
            }

            if ($row !== null) {
                switch ($row->element) {
                    case "post":
                    case "archive":
                        $postType = get_post_type_object($row->type);
                        if ($postType) {
                            $type = esc_html($postType->labels->singular_name);
                        }
                        break;
                    case "attachment":
                        $type = esc_html__('Media', 'tricot');
                        break;
                    case "taxonomy":
                        $taxonomy = get_taxonomy($row->type);
                        if ($taxonomy) {
                            $type = esc_html($taxonomy->label);
                        }
                        break;
                    case "author":
                        $type = esc_html("author");
                        break;
                    case "search":
                    case "404":
                        break;

                }
            }

            return $type;
        }

        function set_default_locale()
        {
            if ($this->tricot->can_translate()) {
                switch_to_locale($this->tricot->current_locale()); //$this->tricot->default_locale()
            }
        }

        function tricot_rewrit_endpoint()
        {
            add_rewrite_endpoint('tricotlang', EP_ALL);
            $this->tricot->default_locale = get_locale();
        }


        function define_current_language($request)
        {
            // Skip Tricot language detection for POST JSON requests that are not registered
            // REST routes (e.g. payment gateway webhooks like Stripe, PayPal IPN, etc.).
            // These requests must not be redirected, have their query vars altered, or have
            // cookies set — doing so silently breaks webhook signature verification.
            if (
                isset($_SERVER['REQUEST_METHOD']) &&
                $_SERVER['REQUEST_METHOD'] === 'POST' &&
                wp_is_json_request() &&
                !(isset($request->query_vars['rest_route']) && $request->query_vars['rest_route'])
            ) {
                if (!$this->tricot->current_language) {
                    $this->tricot->current_language = $this->tricot->default_language;
                    if (!defined('TRICOT_CURRENT_LANG'))
                        define("TRICOT_CURRENT_LANG", $this->tricot->current_language);
                }
                return;
            }

            if (isset($_COOKIE) && isset($_COOKIE["tricot_current_langue"]) && $_COOKIE["tricot_current_langue"]) {
                if ((wp_is_json_request() && isset($request->query_vars["rest_route"]) && in_array($request->query_vars["rest_route"], apply_filters("tricot_allow_json_request", array(), $request)))) {
                    //  || (wp_doing_ajax()  && in_array($_POST["action"], apply_filters("tricot_allow_ajax_request",array())))

                    $langues_actives = $this->tricot->langues_actives();
                    if (isset($langues_actives[$_COOKIE["tricot_current_langue"]])) {
                        $this->tricot->current_language = $_COOKIE["tricot_current_langue"];
                        if (!defined('TRICOT_CURRENT_LANG'))
                            define("TRICOT_CURRENT_LANG", $this->tricot->current_language);

                        if ($this->tricot->can_translate()) {
                            switch_to_locale($this->tricot->current_locale());
                        }
                    }
                    return;
                }
            }

            if (!$this->tricot->current_language) {
                $lang = $this->tricot->default_language;
                if (isset($request->query_vars) && isset($request->query_vars["tricotlang"])) {
                    $lang = $request->query_vars["tricotlang"];
                }

                $this->tricot->current_language = $lang;

                if (!defined('TRICOT_CURRENT_LANG'))
                    define("TRICOT_CURRENT_LANG", $this->tricot->current_language);

                if ($this->tricot->can_translate()) {
                    switch_to_locale($this->tricot->current_locale());

                    if (isset($_COOKIE) && isset($_COOKIE["tricot_current_langue"]) && $_COOKIE["tricot_current_langue"] !== $lang) {
                        do_action("tricot_switching_language", $request);
                    }
                    $cookie_lang   = $this->tricot->current_language;
                    $cookie_locale = $this->tricot->current_locale();
                    add_action('send_headers', static function () use ($cookie_lang, $cookie_locale) {
                        setcookie("tricot_current_langue", $cookie_lang, 0, "/");
                        setcookie("wp_lang", $cookie_locale, 0, "/");
                    }, 1);
                }
            }

            if (!wp_is_json_request() && !wp_doing_ajax() && !isset($request->query_vars["favicon"]) && $this->tricot->current_language && $this->tricot->current_language === $this->tricot->default_language) {

                if (isset($_COOKIE) && isset($_COOKIE["tricot_current_langue"]) && $_COOKIE["tricot_current_langue"] !== $this->tricot->current_language) {
                    do_action("tricot_switching_language", $request);
                }
                $cookie_lang   = $this->tricot->default_language;
                $cookie_locale = $this->tricot->default_locale();
                add_action('send_headers', static function () use ($cookie_lang, $cookie_locale) {
                    setcookie("tricot_current_langue", $cookie_lang, 0, "/");
                    setcookie("wp_lang", $cookie_locale, 0, "/");
                }, 1);

            }

            // Resolve translated hierarchical page URLs straight from the raw
            // request path. With /%postname%/ verbose page rules a translated
            // child-page URL matches no per-page rule and falls through to a
            // broad core rule — the attachment rule (^lang/[^/]+/([^/]+)/?$) —
            // BEFORE our catch-all, which sets `attachment=` instead of
            // `pagename`, so the query-var handling below never sees the page.
            // Work from $request->request instead: map the translated slugs back
            // to the real post_name path and, only when it is a real page, force
            // the page query (clearing the bogus attachment/name vars).
            // get_page_by_path() confirms a genuine page exists, so real
            // attachment URLs are left untouched.
            if ($this->tricot->current_language !== $this->tricot->default_language
                && isset($request->request)) {

                $req_path = trim($request->request, '/');
                $lang_prefix = $this->tricot->current_language . '/';

                if ($req_path !== '' && strpos($req_path, $lang_prefix) === 0) {
                    $raw_path = substr($req_path, strlen($lang_prefix));

                    if ($raw_path !== '' && strpos($raw_path, '/') !== false) {
                        $resolved = $this->resolve_translated_path($raw_path, $this->tricot->current_language);

                        if ($resolved !== null && $resolved["leaf"]
                            && $resolved["leaf"]->post_type !== 'post') {

                            $real_path = $resolved["post_name_path"];
                            $page = get_page_by_path($real_path, OBJECT, $resolved["leaf"]->post_type);

                            if ($page) {
                                // Canonical redirect when the path isn't already
                                // the fully translated one (idempotent: the
                                // canonical path equals its own translated_path).
                                if ($resolved["leaf"]->slug !== null && trim($resolved["leaf"]->slug) !== ''
                                    && $resolved["translated_path"] !== $raw_path) {
                                    wp_safe_redirect($this->append_request_query_string($this->get_source_url($resolved["leaf"]->source_id)));
                                    exit;
                                }

                                $request->query_vars["pagename"] = $real_path;
                                unset($request->query_vars["attachment"]);
                                unset($request->query_vars["name"]);
                                unset($request->query_vars["error"]);
                                return;
                            }
                        }
                    }
                }
            }

            //Géré custom slug
            $pagename = null;
            $has_category = isset($request->query_vars["category_name"]);

            if (isset($request->query_vars["post_type"]) && isset($request->query_vars[$request->query_vars["post_type"]])) {
                //CPT
                $pagename = $request->query_vars[$request->query_vars["post_type"]];
            } elseif (isset($request->query_vars["pagename"])) {
                $pagename = $request->query_vars["pagename"];
            } elseif (isset($request->query_vars["name"])) {
                //POST (including /%category%/%postname%/ structure)
                $pagename = $request->query_vars["name"];
            }
            if (isset($pagename)) {
                global $wpdb;
                $element = "post";

                // Hierarchical pages (and hierarchical CPTs) arrive as a full
                // path such as "business-tourism/why-choose-saguenay" where each
                // segment may be a translated slug. Map the whole path back to
                // the real post_names so WordPress can locate the page; without
                // this, a translated child URL 404s because its ancestor slugs
                // don't exist as post_names. The leaf-only branch below keeps
                // handling flat slugs, posts and CPTs unchanged.
                if (strpos($pagename, '/') !== false
                    && $this->tricot->current_language != $this->tricot->default_language) {

                    $resolved = $this->resolve_translated_path($pagename, $this->tricot->current_language);

                    if ($resolved !== null) {
                        $leaf = $resolved["leaf"];

                        // Canonical redirect: a non-canonical path (real
                        // post_names, or only partially translated) is 301'd to
                        // the fully translated URL. Idempotent — the canonical
                        // path equals its own translated_path, so no loop.
                        // Skipped when the request carries anything after the
                        // page itself (WooCommerce endpoint, feed, pagination):
                        // the rebuilt permalink would drop that suffix.
                        if ($leaf && $leaf->slug !== null && trim($leaf->slug) !== ''
                            && $resolved["translated_path"] !== $pagename
                            && $this->request_ends_on_page_path($request, $pagename)) {
                            wp_safe_redirect($this->append_request_query_string($this->get_source_url($leaf->source_id)));
                            exit;
                        }

                        if ($resolved["post_name_path"] !== $pagename) {
                            $real_parts = explode('/', $resolved["post_name_path"]);
                            $leaf_name = end($real_parts);
                            if (isset($request->query_vars["post_type"])
                                && isset($request->query_vars[$request->query_vars["post_type"]])) {
                                // Hierarchical custom post type
                                $request->query_vars[$request->query_vars["post_type"]] = $resolved["post_name_path"];
                                $request->query_vars["name"] = $leaf_name;
                                unset($request->query_vars["pagename"]);
                            } else {
                                // Page
                                $request->query_vars["pagename"] = $resolved["post_name_path"];
                                unset($request->query_vars["name"]);
                            }
                        }
                    }

                } else {
                    // phpcs:ignore
                    $row = $wpdb->get_row($wpdb->prepare("SELECT {$this->tricot->db->table_sources}.source_id, {$this->tricot->db->table_sources}.slug , {$wpdb->prefix}posts.post_name, {$wpdb->prefix}posts.post_type FROM {$this->tricot->db->table_sources} INNER JOIN {$wpdb->prefix}posts ON {$this->tricot->db->table_sources}.item_id = {$wpdb->prefix}posts.ID  WHERE ({$this->tricot->db->table_sources}.slug = %s OR {$wpdb->prefix}posts.post_name = %s) AND {$this->tricot->db->table_sources}.element = %s AND {$this->tricot->db->table_sources}.lang = %s", [$pagename, $pagename, $element, $this->tricot->current_language]));

                    if ($row !== null) {
                        if ($row->slug !== null && $row->slug == $pagename) {
                            switch ($row->post_type) {
                                case "post":
                                    $request->query_vars["name"] = $row->post_name;
                                    // For /%category%/%postname%/ structure, keep category_name and only update name
                                    if (!$has_category) {
                                        $request->query_vars["pagename"] = $row->post_name;
                                    }
                                    break;
                                case "page":
                                    $request->query_vars["pagename"] = $row->post_name;
                                    unset($request->query_vars["name"]);
                                    break;

                                default:
                                    if (isset($request->query_vars[$row->post_type])) {
                                        $request->query_vars[$row->post_type] = $row->post_name;
                                        $request->query_vars["name"] = $row->post_name;
                                        unset($request->query_vars["pagename"]);
                                    }
                                    break;
                            }
                        } elseif ($row->slug !== null && $row->slug != $pagename
                            && $this->request_ends_on_page_path($request, $pagename)) {
                            wp_safe_redirect($this->append_request_query_string($this->get_source_url($row->source_id)));
                            exit;
                        }
                    }
                }

            }


        }

        /**
         * Whether the inbound request path ends on the matched page path —
         * i.e. the URL carries nothing after the page itself.
         *
         * The canonical slug redirects rebuild their target from the page
         * permalink alone (get_source_url), so any trailing path segment —
         * a WooCommerce endpoint such as order-received/{id} or
         * order-pay/{id}, /feed/, pagination, comment pages — would be
         * silently dropped. On the order-received URL that loss sent the
         * customer back to the (still full) checkout page with no error
         * while the order did exist — duplicate orders on retry. A permalink
         * BASE in front of the page path (CPT rewrite base, /%category%/…)
         * is fine: the request still ends on the page, so canonicalizing it
         * loses nothing.
         *
         * @since 3.13.3
         * @param WP     $request   The parse_request WP object.
         * @param string $page_path Matched page path, without language prefix.
         * @return bool True when redirecting to the bare permalink is lossless.
         */
        private
        function request_ends_on_page_path($request, $page_path)
        {
            if (!isset($request->request)) {
                return true; // No raw path to compare against: historical behavior.
            }

            $req_path = trim((string)$request->request, '/');
            $lang_prefix = $this->tricot->current_language . '/';
            if (strpos($req_path, $lang_prefix) === 0) {
                $req_path = trim(substr($req_path, strlen($lang_prefix)), '/');
            }

            $page_path = trim((string)$page_path, '/');
            if ($req_path === $page_path) {
                return true;
            }

            // Segment-aligned suffix match: "…/<page_path>" and nothing after.
            return $page_path !== '' && substr($req_path, -strlen('/' . $page_path)) === '/' . $page_path;
        }

        /**
         * Re-append the inbound query string to a canonical redirect target.
         *
         * get_source_url() rebuilds the URL from the permalink alone; without
         * this, query args (?key=wc_order_… on WooCommerce endpoints, tracking
         * parameters…) are lost across canonical slug redirects.
         *
         * @since 3.13.3
         * @param string $url Redirect target URL.
         * @return string The URL with the original query string appended.
         */
        private
        function append_request_query_string($url)
        {
            if ($url && !empty($_SERVER['QUERY_STRING'])) {
                $query = sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING']));
                if ($query !== '') {
                    $url .= ((strpos($url, '?') === false) ? '?' : '&') . $query;
                }
            }

            return $url;
        }

        function tricot_set_locale($locale)
        {
            if ($this->tricot->can_translate()) {
                $locale = $this->tricot->current_locale();
            }
            return $locale;
        }


        function tricot_query_vars($vars)
        {
            $vars[] = 'tricotlang';
            return $vars;
        }

        function tricot_rewrit_rules($rules)
        {
            // echo "<pre>";
            $newrules = array();
            //
            $options = get_option('tricot_advanced_settings', array());


            $langues_actives = $this->tricot->langues_actives();

            //TODO géré si Derniere actualité
            $default_rules = $rules;
            $frontpage_id = get_option('page_on_front');
            foreach ($langues_actives as $lang => $langue) {
                if ($this->tricot->default_language == $lang) {
                    if (!$this->force_default_lang_prefix) {
                        continue;
                    }
                }

                //Définir la page d'accueil pour chaque langue si static
                if ($frontpage_id) {
                    $newrules['^' . $lang . '/?$'] = 'index.php?page_id=' . $frontpage_id . '&tricotlang=' . $lang;
                }

                //Définir les permaliens pour chaque langue
                foreach ($rules as $key => $val) {
                    //TODO Géré les règles personalisé ( débute par ^ )
                    if (substr($key, 0, 1) == '^') {
                        $key = '^' . $lang . '/' . substr($key, 1);
                    } else {
                        $key = '^' . $lang . '/' . $key;
                    }
                    $newrules[$key] = $val . '&tricotlang=' . $lang;
                }

                // Generic page fallback for this language. With verbose page
                // rules (e.g. /%postname%/ permalinks) WordPress emits no
                // catch-all pagename rule — only explicit per-page rules for the
                // real (source-language) paths. A translated multi-segment page
                // path such as /en/business-tourism/why-choose-saguenay/ then
                // matches no rule and 404s. This fallback routes any otherwise
                // unmatched path under the language prefix to pagename so
                // define_current_language() can map the translated slugs back to
                // the real post_name path. Appended last, so the specific rules
                // above keep priority (posts, attachments, feeds, real pages).
                $newrules['^' . $lang . '/(.?.+?)(?:/([0-9]+))?/?$'] = 'index.php?pagename=$matches[1]&page=$matches[2]&tricotlang=' . $lang;

            }

            if (isset($options["force_default_lang_prefix"]) && $options["force_default_lang_prefix"]) {
                $rules = $default_rules;
            }
            $rules = array_merge($newrules, $rules);

            //exit;
            return $rules;
        }


        /**
         * Récupère les URLs du site en fonction des options
         *
         * @param bool $include_posts Inclure les articles
         * @param bool $include_pages Inclure les pages
         * @param bool $include_cpt Inclure les types de contenu personnalisés
         * @param array $languages Langues à analyser
         * @return array Liste des URLs
         */

        function get_site_urls($crawl_posts = array(), $languages = array('en'))
        {
            $urls = array();
            $crawl_posts = array_values(array_diff((array) $crawl_posts, $this->tricot->source_excluded_post_types()));

            global $wpdb;
            // Ajouter la page d'accueil pour chaque langue
            foreach ($languages as $lang) {
                // Page d'accueil
                /*
                $urls[] = array(
                    'url' => $this->add_language_to_url(home_url('/'), $lang),
                    'post_id' => 0,
                    'post_type' => 'home',
                    'language' => $lang
                );
                */
            }

            // Récupérer les articles
            if (in_array("post", $crawl_posts)) {
                $posts = get_posts(array(
                        'post_type' => 'post',
                        'posts_per_page' => -1,
                        'post_status' => 'publish'
                ));

                foreach ($posts as $post) {
                    foreach ($languages as $lang) {
                        $source_id = $this->get_source_id($post->ID, "post", "post", $lang);
                        if ($source_id) {

                            $urls[] = array(
                                    'source_id' => $source_id,
                                    'url' => $this->get_source_url($source_id),
                                    'post_id' => $post->ID,
                                    'post_type' => 'post',
                                    'language' => $lang
                            );
                        }
                    }
                }
            }

            // Récupérer les pages
            if (in_array("page", $crawl_posts)) {
                $pages = get_posts(array(
                        'post_type' => 'page',
                        'posts_per_page' => -1,
                        'post_status' => 'publish'
                ));

                foreach ($pages as $page) {

                    foreach ($languages as $lang) {
                        $source_id = $this->get_source_id($page->ID, "post", "page", $lang);
                        if ($source_id) {


                            $urls[] = array(
                                    'source_id' => $source_id,
                                    'url' => $this->get_source_url($source_id),
                                    'post_id' => $page->ID,
                                    'post_type' => 'page',
                                    'language' => $lang
                            );
                        }
                    }
                }
            }

            // Récupérer les types de contenu personnalisés

            $custom_post_types = get_post_types(array(
                    'public' => true,
                    '_builtin' => false
            ), 'names');
            foreach ($this->tricot->source_excluded_post_types() as $excluded) {
                unset($custom_post_types[$excluded]);
            }

            foreach ($custom_post_types as $post_type) {
                if (in_array($post_type, $crawl_posts)) {
                    $custom_posts = get_posts(array(
                            'post_type' => $post_type,
                            'posts_per_page' => -1,
                            'post_status' => 'publish'
                    ));

                    foreach ($custom_posts as $custom_post) {
                        foreach ($languages as $lang) {
                            $this->tricot->current_language = $lang;
                            $source_id = $this->get_source_id($custom_post->ID, "post", $post_type, $lang);

                            if ($source_id) {

                                $urls[] = array(
                                        'source_id' => $source_id,
                                        'url' => $this->get_source_url($source_id),
                                        'post_id' => $custom_post->ID,
                                        'post_type' => $post_type,
                                        'language' => $lang
                                );
                            }
                        }
                    }
                }
            }

            if ($this->tricot->media_library && $this->tricot->media_library->is_media_meta_enabled()) {
                $attachments = get_posts(array(
                    'post_type' => 'attachment',
                    'post_mime_type' => array('image'),
                    'posts_per_page' => -1,
                    'post_status' => 'inherit',
                    'orderby' => 'date',
                    'order' => 'DESC',
                ));

                foreach ($attachments as $attachment) {
                    foreach ($languages as $lang) {
                        $source_id = $this->get_source_id($attachment->ID, "attachment", "attachment", $lang);
                        if ($source_id) {
                            $urls[] = array(
                                'source_id' => $source_id,
                                'url' => $this->get_source_url($source_id),
                                'post_id' => $attachment->ID,
                                'post_type' => 'attachment',
                                'language' => $lang,
                            );
                        }
                    }
                }
            }

            // ---- Taxonomy term pages (categories, tags, product categories,
            // custom taxonomies). Only terms carrying content by default, to
            // avoid exploding the queue on large tag sets. URL resolution and
            // DOM scanning already support the "taxonomy" element type.
            $taxonomies = get_taxonomies(array('public' => true), 'names');
            foreach ($this->tricot->source_excluded_post_types() as $excluded) {
                unset($taxonomies[$excluded]);
            }
            /**
             * Taxonomies crawled by detection. Defaults to every public one.
             *
             * @since 3.10.0
             * @param array $taxonomies List of taxonomy slugs.
             */
            $taxonomies = apply_filters('tricot_crawl_taxonomies', array_values($taxonomies));
            /**
             * Whether to also crawl terms with no content. Off by default.
             *
             * @since 3.10.0
             * @param bool $include_empty
             */
            $include_empty_terms = (bool) apply_filters('tricot_crawl_empty_terms', false);
            foreach ((array) $taxonomies as $taxonomy) {
                $terms = get_terms(array(
                    'taxonomy'   => $taxonomy,
                    'hide_empty' => !$include_empty_terms,
                ));
                if (is_wp_error($terms)) {
                    continue;
                }
                foreach ($terms as $term) {
                    foreach ($languages as $lang) {
                        $source_id = $this->get_source_id($term->term_id, "taxonomy", $taxonomy, $lang);
                        if ($source_id) {
                            $urls[] = array(
                                'source_id' => $source_id,
                                'url'       => $this->get_source_url($source_id),
                                'post_id'   => $term->term_id,
                                'post_type' => $taxonomy,
                                'language'  => $lang,
                            );
                        }
                    }
                }
            }

            // ---- Post-type archives: every public type declaring has_archive.
            // The is_home()/is_front_page() blog index is intentionally left
            // out: its front-end source resolution is inconsistent (is_front_page
            // is treated as a page), so a crawl entry would not align and would
            // create an orphan source.
            $archive_types = array();
            foreach (get_post_types(array('public' => true, 'has_archive' => true), 'names') as $archive_type) {
                if (!$this->tricot->is_source_post_type_excluded($archive_type)) {
                    $archive_types[] = $archive_type;
                }
            }
            /**
             * Post-type archives crawled by detection.
             *
             * @since 3.10.0
             * @param array $archive_types List of post type slugs.
             */
            $archive_types = array_values(array_unique((array) apply_filters('tricot_crawl_archives', $archive_types)));
            foreach ($archive_types as $archive_type) {
                foreach ($languages as $lang) {
                    $source_id = $this->get_source_id(0, "archive", $archive_type, $lang);
                    if ($source_id) {
                        $archive_url = $this->get_source_url($source_id);
                        if (!empty($archive_url) && $archive_url !== '404') {
                            $urls[] = array(
                                'source_id' => $source_id,
                                'url'       => $archive_url,
                                'post_id'   => 0,
                                'post_type' => $archive_type,
                                'language'  => $lang,
                            );
                        }
                    }
                }
            }

            // ---- Author archive pages (authors with at least one published
            // post). Filterable so sites without author pages can skip them.
            /**
             * Whether to crawl author archive pages.
             *
             * @since 3.10.0
             * @param bool $crawl_authors
             */
            if ((bool) apply_filters('tricot_crawl_authors', true)) {
                $author_ids = get_users(array(
                    'has_published_posts' => true,
                    'fields'              => 'ID',
                ));
                foreach ($author_ids as $author_id) {
                    foreach ($languages as $lang) {
                        $source_id = $this->get_source_id((int) $author_id, "author", "author", $lang);
                        if ($source_id) {
                            $urls[] = array(
                                'source_id' => $source_id,
                                'url'       => $this->get_source_url($source_id),
                                'post_id'   => (int) $author_id,
                                'post_type' => 'author',
                                'language'  => $lang,
                            );
                        }
                    }
                }
            }


            return $urls;
        }


        function add_meta_alternative()
        {
            $active_languages = $this->tricot->langues_actives();
            if ($active_languages) {
                foreach ($active_languages as $lang => $langue) {

                    if (isset($langue["public"]) && $langue["public"]) {
                        // Skip languages excluded for this page
                        if ($this->element === 'post' && $this->item_id
                            && $this->tricot->is_language_excluded_for_post($this->item_id, $lang)) {
                            continue;
                        }
                        ?>
                        <link rel="alternate" hreflang="<?php echo esc_attr($lang); ?>"
                              href="<?php echo esc_url($this->tricot->urls->get_lang_url_current_page($lang)); ?>"><?php
                    }
                }
                ?>
                <link rel="alternate" hreflang="x-default"
                      href="<?php echo esc_url($this->tricot->urls->get_lang_url_current_page($this->tricot->default_language)); ?>"><?php
            }
        }


        function tricot_register_sitemap()
        {

            wp_register_sitemap_provider(
                    'tricot',
                    new class extends \WP_Sitemaps_Provider {
                        public function __construct()
                        {
                            $this->name = 'tricot'; // public-facing name in URLs says parent class.
                        }

                        public function get_url_list($page_num, $post_type = '')
                        {
                            global $tricot;
                            $url_xml = [];
                            $langues_actives = $tricot->langues_actives();
                            unset($langues_actives[$tricot->default_language]);
                            $tmp = $tricot->current_language;
                            foreach ($langues_actives as $lang => $langue) {
                                $tricot->current_language = $lang;
                                if (isset($langue["public"]) && $langue["public"]) {
                                    $url_xml[] = array('loc' => get_sitemap_url("index"));
                                }
                            }
                            $tricot->current_language = $tmp;
                            return $url_xml;
                        }

                        public function get_max_num_pages($subtype = '')
                        {
                            return 1;
                        }
                    }
            );
        }


        /**
         * Ajoute nos intervalles custom aux schedules WP core.
         * Interval name → (interval_seconds, display_label).
         *
         * @since 3.6.3
         */
        public function register_cron_intervals($schedules)
        {
            $custom = array(
                'tricot_every_30_min' => array(
                    'interval' => 30 * MINUTE_IN_SECONDS,
                    'display'  => __('Every 30 minutes (Tricot)', 'tricot'),
                ),
                'tricot_every_6_hours' => array(
                    'interval' => 6 * HOUR_IN_SECONDS,
                    'display'  => __('Every 6 hours (Tricot)', 'tricot'),
                ),
            );
            return array_merge($schedules, $custom);
        }

        /**
         * Synchronise l'état du wp-cron avec l'option admin
         * `tricot_detection_cron_interval`. Appelé sur chaque requête
         * admin/frontend (hook `init`), idempotent :
         *
         *   - Option = 'disabled'           → unschedule
         *   - Option = 'hourly'/custom      → schedule si pas déjà posé,
         *                                     reschedule si l'interval
         *                                     stocké a changé
         *
         * @since 3.6.3
         */
        public function ensure_detection_cron_scheduled()
        {
            // Défaut : 'daily' — un passage par jour. Couvre la majorité
            // des sites (publication occasionnelle, contenu stable entre
            // deux sauvegardes) sans charger inutilement le serveur.
            // L'admin peut monter la cadence ou désactiver selon son besoin.
            $interval = get_option('tricot_detection_cron_interval', 'daily');
            // Heure d'ancrage (0-23, fuseau horaire du site). Défaut 2 h
            // du matin — hors heures de pointe, avant que le serveur se
            // remplisse des sauvegardes / mises à jour matinales.
            $anchor_hour = (int) get_option('tricot_detection_cron_hour', 2);
            if ($anchor_hour < 0 || $anchor_hour > 23) $anchor_hour = 2;

            $hook = 'tricot_cron_indexation';
            $next = wp_next_scheduled($hook);

            if ($interval === 'disabled') {
                // Désactivé : on s'assure qu'aucun tick n'est encore posé.
                if ($next) {
                    wp_unschedule_hook($hook);
                }
                return;
            }

            // Valide l'interval contre la liste des schedules connus.
            $schedules = wp_get_schedules();
            if (!isset($schedules[$interval])) {
                // Option corrompue : on remet à disabled plutôt que de
                // planifier un cron qui ne tournera jamais.
                update_option('tricot_detection_cron_interval', 'disabled');
                if ($next) {
                    wp_unschedule_hook($hook);
                }
                return;
            }

            // Calcule le premier tick aligné sur l'heure d'ancrage dans
            // le fuseau WordPress du site. Pour un interval journalier,
            // le cron tournera pile à cette heure chaque jour. Pour un
            // interval plus court (ex. 6 h), les ticks se suivront à
            // partir de cette heure : 02:00, 08:00, 14:00, 20:00 pour
            // `tricot_every_6_hours` avec ancre = 2.
            $first_tick = $this->compute_first_cron_tick($anchor_hour);

            // Vérifie si le schedule existant correspond à l'interval
            // ET si le prochain tick est à l'heure d'ancrage souhaitée.
            // Tolérance ±5 min pour éviter de reprogrammer à chaque init.
            if ($next) {
                $current_schedule = wp_get_schedule($hook);
                $drift = abs($next - $first_tick);
                if ($current_schedule === $interval && $drift <= 5 * MINUTE_IN_SECONDS) {
                    return; // Tout est bon, rien à faire.
                }
                // Interval ou heure d'ancrage changé → on reprogramme.
                wp_unschedule_hook($hook);
            }

            wp_schedule_event($first_tick, $interval, $hook);
        }

        /**
         * Calcule le prochain timestamp UTC qui correspond à l'heure
         * d'ancrage demandée dans le fuseau horaire du site.
         *
         * Exemple : site en America/Toronto, heure d'ancrage = 2 h,
         * on est le 21 avril 11 h 30 → retourne le timestamp UTC
         * correspondant au 22 avril 02:00:00 America/Toronto.
         *
         * @since 3.6.3
         * @param int $anchor_hour Heure 0-23 dans le fuseau du site.
         * @return int Timestamp UTC du prochain tick.
         */
        private function compute_first_cron_tick($anchor_hour)
        {
            $tz = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
            try {
                $now = new \DateTimeImmutable('now', $tz);
                $target = $now->setTime($anchor_hour, 0, 0);
                if ($target <= $now) {
                    $target = $target->modify('+1 day');
                }
                return $target->getTimestamp();
            } catch (\Throwable $e) {
                // Fallback : dans 1 h pile. Sécuritaire si le fuseau est
                // mal configuré ou si DateTimeImmutable échoue.
                return time() + HOUR_IN_SECONDS;
            }
        }

        function cron_indexation()
        {
            // La détection planifiée passe désormais par le MÊME job
            // d'arrière-plan résilient que la détection manuelle : verrou,
            // heartbeat, lots bornés (quelques sources par tick), retry avec
            // backoff et reprise automatique des jobs bloqués. Le job draine la
            // file sur plusieurs ticks de cron et se relance seul.
            //
            // L'ancienne implémentation était une boucle bloquante unique sur
            // toutes les URLs du site avec `sleep()` entre chaque : sur un site
            // de quelques centaines de pages elle dépassait `max_execution_time`,
            // se faisait tuer en cours de route et laissait `tricot_crawler_running`
            // coincé à `true` sans jamais reprendre — d'où les détections
            // « bloquées à X % ». Le périmètre est identique (même
            // `get_site_urls()` que le job manuel).
            //
            // On conserve l'activation de la capture SEO que faisait l'ancien
            // crawl planifié : `can_translate_seo()` lit ce drapeau lorsque la
            // requête d'indexation porte l'User-Agent TricotCrawler.
            update_option('tricot_crawler_seo', true);

            if (isset($this->tricot->ajax) && method_exists($this->tricot->ajax, 'run_background_detection')) {
                $this->tricot->ajax->run_background_detection();
            }
        }


        /**
         * Last error returned by indexation_source(), for display.
         *
         * @since 3.13.0
         * @var string
         */
        public $last_indexation_error = '';

        function indexation_source($source_id)
        {
            $this->last_indexation_error = '';

            global $wpdb;

            // phpcs:ignore
            $source = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE source_id = %d", $source_id));

            if ($source) {
                if ($source->element === 'post' && $this->tricot->is_source_post_type_excluded($source->type)) {
                    return false;
                }

                $url = $this->tricot->urls->get_source_url($source_id);
                if (empty($source_id) || empty($url)) {
                    return false;
                }
                // phpcs:ignore
                $wpdb->delete(
                        $this->tricot->db->table_locations,
                        array(
                                'source_id' => $source_id,
                        ),
                        array(
                                '%d',
                        )
                );


                $tmp = $this->tricot->current_language;
                $this->tricot->current_language = $source->lang;

                if ($source->element === 'attachment' && $this->tricot->media_library) {
                    $this->tricot->media_library->index_attachment_meta($source->item_id, $source->lang, true);
                    $this->tricot->current_language = $tmp;

                    return array(
                        'url' => $url,
                        'language' => $source->lang,
                        'type' => 'attachment',
                        'post_id' => $source->item_id,
                        'analysis' => array(),
                        'status' => 'complete',
                    );
                }

                // Only posts have a meaningful title to translate outside the
                // page HTML. For taxonomy terms / archives / author sources the
                // item_id is a term/user id — get_the_title() would collide
                // with a post of the same id. Their visible titles are captured
                // by the DOM scan of the fetched page below.
                if ($source->element === "post" && ($title = get_the_title($source->item_id))) {
                    $this->tricot->translate->string_translate($title, "title", false, $source_id);
                }

                if ($source->element == "post" && $source->type != "page") {
                    if ($excerpt = get_the_excerpt($source->item_id)) {
                        $this->tricot->translate->string_translate($excerpt, "excerpt", false, $source_id);
                    }
                }

                $useragent = 'Mozilla/5.0 (compatible; TricotCrawler/1.0;)';

                /**
                 * Délai (secondes) du rendu de la page par le crawler. Le rendu
                 * inclut l'envoi des chaînes à l'App (lots de 60 s max).
                 *
                 * @since 3.13.0
                 * @param int $timeout Délai.
                 */
                $fetch_timeout = (int) apply_filters('tricot_indexation_fetch_timeout', 120);

                // Effectuer la requête pour récupérer le contenu de la page
                $response = wp_remote_get($url, array(
                        'timeout' => $fetch_timeout,
                        'sslverify' => false,
                        'user-agent' => $useragent,
                        'headers' => array(
                                'Accept-Language' => $source->lang,
                                'Cookie' => 'tricot_language=' . $source->lang,
                        )
                ));

                $this->tricot->current_language = $tmp;
                $status = 'complete';

                if (is_wp_error($response)) {
                    // Délai dépassé : le rendu continue côté serveur (PHP ne
                    // s'arrête qu'en écrivant la sortie), les chaînes seront
                    // envoyées par ce rendu ou par le cron de rattrapage.
                    // On ne relance pas la page pour ne pas doubler la charge.
                    if (strpos($response->get_error_message(), 'cURL error 28') !== false
                        || stripos($response->get_error_message(), 'timed out') !== false) {
                        $status = 'timeout';
                        $this->tricot->debug->log('warning', sprintf('Indexation : page render timed out (%s), strings will be caught up by the retry cron.', $url));
                    } else {
                        $this->last_indexation_error = sprintf('%s (%s)', $response->get_error_message(), $url);
                        $this->tricot->debug->log('error', 'Indexation : ' . $this->last_indexation_error);
                        return false;
                    }
                } else {
                    $code = (int) wp_remote_retrieve_response_code($response);
                    if ($code !== 200) {
                        $this->last_indexation_error = sprintf('HTTP %d (%s)', $code, $url);
                        $this->tricot->debug->log('error', 'Indexation : ' . $this->last_indexation_error);
                        return false;
                    }
                }

                // Rattrapage immédiat : les chaînes de cette page que le rendu
                // n'a pas réussi à faire traduire (lot en échec, crédits…)
                // sont renvoyées ici, en contexte admin/cron (délai de 60 s).
                if ($status === 'complete' && $this->tricot->license->can('auto')) {
                    $pending = $this->tricot->translate->get_untranslated_ids_by_source(500, $source_id);
                    if (!empty($pending[$source_id])) {
                        $this->tricot->api->send_translations($pending[$source_id], true, null, array(), $source_id);
                    }
                }

                $analysis_result = [];
                return array(
                        'url' => $url,
                        'language' => $source->lang,
                        'type' => $source->type,
                        'post_id' => $source->item_id,
                        'analysis' => $analysis_result,
                        'status' => $status,
                );
            }

            return false;
        }

        function crawl_pages_after_save($post_id, $post, $update)
        {
            if (!$this->tricot->license->can("auto")) {
                return;
            }
            if (wp_is_post_revision($post_id)) {
                return;
            }
            if ($this->tricot->is_source_post_type_excluded($post->post_type)) {
                return;
            }
            if ($post->post_status == "publish") {
                $langues_actives = $this->tricot->langues_actives();
                unset($langues_actives[$this->tricot->default_language]);
                foreach ($langues_actives as $lang => $langue) {
                    $source = $this->get_source_id($post_id, "post", $post->post_type, $lang);
                    if ($source) {
                        $this->indexation_source($source);
                    }

                }
            }
        }

    }

}
