<?php
/**
 * DominoPost SEO Suite - importers for Yoast SEO, Rank Math, AIOSEO and SEOPress.
 *
 * Imports are read-only on the source side (nothing is deleted from the other
 * plugin) and, unless "overwrite" is requested, never replace values that
 * already exist in DominoPost.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Import
{
    const BATCH = 100;

    public static function sources()
    {
        return array(
            'yoast'    => 'Yoast SEO',
            'rankmath' => 'Rank Math',
            'aioseo'   => 'All in One SEO',
            'seopress' => 'SEOPress',
        );
    }

    private static function meta_keys($source)
    {
        switch ($source) {
            case 'yoast':
                return array('_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw');
            case 'rankmath':
                return array('rank_math_title', 'rank_math_description', 'rank_math_focus_keyword');
            case 'seopress':
                return array('_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw');
            case 'aioseo':
                return array('_aioseop_title', '_aioseop_description'); // legacy v3 meta
        }
        return array();
    }

    private static function aioseo_table_exists()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'aioseo_posts';
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * How many posts hold importable data for each source.
     */
    public static function detect()
    {
        global $wpdb;
        $out = array();
        foreach (self::sources() as $slug => $label) {
            $count = 0;
            $keys  = self::meta_keys($slug);
            if ($keys) {
                $in    = implode(',', array_fill(0, count($keys), '%s'));
                $count = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $keys
                ));
            }
            if ($slug === 'aioseo' && self::aioseo_table_exists()) {
                $count += (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts WHERE (title IS NOT NULL AND title <> '') OR (description IS NOT NULL AND description <> '')");
            }
            $out[] = array('slug' => $slug, 'label' => $label, 'count' => $count, 'active' => array_key_exists($slug, DominoPost_SEO::detect_conflicts()));
        }
        return $out;
    }

    /**
     * Convert another plugin's template variables to DominoPost's.
     */
    public static function convert_vars($s)
    {
        $s = (string) $s;
        if ($s === '') {
            return '';
        }
        $map = array(
            'title' => 'title', 'post_title' => 'title', 'sitename' => 'sitename', 'sitetitle' => 'sitename',
            'site_title' => 'sitename', 'sitedesc' => 'tagline', 'tagline' => 'tagline', 'sep' => 'sep',
            'page' => 'page', 'category' => 'category', 'primary_category' => 'category', 'excerpt' => 'excerpt',
            'post_excerpt' => 'excerpt', 'currentyear' => 'currentyear', 'current_year' => 'currentyear',
            'name' => 'author', 'author' => 'author', 'author_name' => 'author', 'tag' => 'tag',
            'date' => 'date', 'term_title' => 'term', 'term' => 'term', 'focuskw' => 'focuskw',
            'searchphrase' => 'search', 'search_query' => 'search',
        );
        // AIOSEO style tokens (#post_title, #site_title ...) - explicit list so hashtags are left alone.
        $aioseo = array(
            'post_title' => '%title%', 'site_title' => '%sitename%', 'separator_sa' => '%sep%', 'tagline' => '%tagline%',
            'page_number' => '%page%', 'current_year' => '%currentyear%', 'post_excerpt' => '%excerpt%',
            'author_name' => '%author%', 'taxonomy_title' => '%term%', 'archive_title' => '%archive_title%',
            'search_term' => '%search%',
        );
        $s = preg_replace_callback('/#([a-z_]+)/i', function ($m) use ($aioseo) {
            $k = strtolower($m[1]);
            return isset($aioseo[$k]) ? $aioseo[$k] : $m[0];
        }, $s);
        // %%var%% (Yoast, SEOPress) and %var% (Rank Math)
        $s = preg_replace_callback('/%{1,2}([a-z_0-9]+)%{1,2}/i', function ($m) use ($map) {
            $k = strtolower($m[1]);
            return isset($map[$k]) ? '%' . $map[$k] . '%' : '';
        }, $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /**
     * Run one batch.
     *
     * @return array { processed, imported, last_id, done }
     */
    public static function run($source, $after_id = 0, $overwrite = false)
    {
        global $wpdb;
        if (!array_key_exists($source, self::sources())) {
            return new WP_Error('dp_bad_source', __('Unknown import source.', 'dominopost-advanced-post-editor'));
        }

        // Site-wide settings and term data are handled once, in the very first batch.
        $terms_imported    = 0;
        $settings_imported = 0;
        if ((int) $after_id === 0) {
            $terms_imported    = self::import_terms($source, $overwrite);
            $settings_imported = self::import_settings($source, $overwrite);
        }

        $ids = array();
        $keys = self::meta_keys($source);
        if ($keys) {
            $in  = implode(',', array_fill(0, count($keys), '%s'));
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                array_merge($keys, array((int) $after_id, self::BATCH))
            ));
        }
        if ($source === 'aioseo' && self::aioseo_table_exists()) {
            $more = $wpdb->get_col($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->prefix}aioseo_posts WHERE post_id > %d ORDER BY post_id ASC LIMIT %d",
                (int) $after_id,
                self::BATCH
            ));
            $ids = array_values(array_unique(array_merge($ids, $more)));
            sort($ids, SORT_NUMERIC);
            $ids = array_slice($ids, 0, self::BATCH);
        }

        $imported = 0;
        $last     = (int) $after_id;
        foreach ($ids as $pid) {
            $pid  = (int) $pid;
            $last = max($last, $pid);
            if (!get_post($pid)) {
                continue;
            }
            $data = self::read_post($source, $pid);
            if (!$data) {
                continue;
            }

            $write = array('_partial' => 1);
            foreach ($data as $k => $v) {
                if ($v === '' || $v === null || $v === false) {
                    continue;
                }
                $existing = get_post_meta($pid, '_dominopost_seo_' . $k, true);
                if ($existing !== '' && $existing !== false && !$overwrite) {
                    continue;
                }
                $write[$k] = $v;
            }
            if (count($write) > 1) {
                DominoPost_SEO_Metabox::save_meta_array($pid, $write);
                $imported++;
            }
        }

        return array(
            'processed' => count($ids),
            'imported'  => $imported + $terms_imported,
            'settings'  => $settings_imported,
            'last_id'   => $last,
            'done'      => count($ids) < self::BATCH,
        );
    }

    /**
     * Which other SEO plugin holds data for this post? Returns slug or ''.
     * Only reports data when DominoPost has no title / description / keyword yet.
     */
    public static function post_source($pid)
    {
        foreach (array('title', 'desc', 'focus_kw') as $k) {
            if (get_post_meta($pid, '_dominopost_seo_' . $k, true) !== '') {
                return '';
            }
        }
        foreach (array_keys(self::sources()) as $slug) {
            $data = self::read_post($slug, $pid);
            if ($data && (!empty($data['title']) || !empty($data['desc']) || !empty($data['focus_kw']))) {
                return $slug;
            }
        }
        return '';
    }

    /**
     * Import a single post from one source (or the first source that has data).
     *
     * @return array|WP_Error The DominoPost values after import.
     */
    public static function import_post($pid, $source = '', $overwrite = false)
    {
        $source = $source ? $source : self::post_source($pid);
        if (!$source || !array_key_exists($source, self::sources())) {
            return new WP_Error('dp_no_data', __('No SEO data from another plugin was found for this item.', 'dominopost-advanced-post-editor'));
        }
        $data  = self::read_post($source, $pid);
        $write = array('_partial' => 1);
        foreach ((array) $data as $k => $v) {
            if ($v === '' || $v === null || $v === false) {
                continue;
            }
            $existing = get_post_meta($pid, '_dominopost_seo_' . $k, true);
            if ($existing !== '' && $existing !== false && !$overwrite) {
                continue;
            }
            $write[$k] = $v;
        }
        DominoPost_SEO_Metabox::save_meta_array($pid, $write);

        $out = array();
        foreach (array('title', 'desc', 'focus_kw', 'canonical', 'og_title', 'og_desc', 'og_image', 'noindex', 'nofollow') as $k) {
            $out[$k] = (string) get_post_meta($pid, '_dominopost_seo_' . $k, true);
        }
        $out['source_label'] = self::sources()[$source];
        return $out;
    }
    public static function read_post($source, $pid)
    {
        $g = function ($key) use ($pid) {
            $v = get_post_meta($pid, $key, true);
            return is_scalar($v) ? (string) $v : '';
        };

        switch ($source) {
            case 'yoast':
                return array(
                    'title'     => self::convert_vars($g('_yoast_wpseo_title')),
                    'desc'      => self::convert_vars($g('_yoast_wpseo_metadesc')),
                    'focus_kw'  => $g('_yoast_wpseo_focuskw'),
                    'canonical' => $g('_yoast_wpseo_canonical'),
                    'noindex'   => $g('_yoast_wpseo_meta-robots-noindex') === '1' ? '1' : '',
                    'nofollow'  => $g('_yoast_wpseo_meta-robots-nofollow') === '1' ? '1' : '',
                    'og_title'  => self::convert_vars($g('_yoast_wpseo_opengraph-title')),
                    'og_desc'   => self::convert_vars($g('_yoast_wpseo_opengraph-description')),
                    'og_image'  => $g('_yoast_wpseo_opengraph-image'),
                    'breadcrumb_title' => $g('_yoast_wpseo_bctitle'),
                );

            case 'rankmath':
                $robots = get_post_meta($pid, 'rank_math_robots', true);
                $robots = is_array($robots) ? $robots : array();
                $kw     = $g('rank_math_focus_keyword');
                $kw     = trim(current(explode(',', $kw)));
                return array(
                    'title'     => self::convert_vars($g('rank_math_title')),
                    'desc'      => self::convert_vars($g('rank_math_description')),
                    'focus_kw'  => $kw,
                    'canonical' => $g('rank_math_canonical_url'),
                    'noindex'   => in_array('noindex', $robots, true) ? '1' : '',
                    'nofollow'  => in_array('nofollow', $robots, true) ? '1' : '',
                    'og_title'  => self::convert_vars($g('rank_math_facebook_title')),
                    'og_desc'   => self::convert_vars($g('rank_math_facebook_description')),
                    'og_image'  => $g('rank_math_facebook_image'),
                    'breadcrumb_title' => $g('rank_math_breadcrumb_title'),
                );

            case 'seopress':
                return array(
                    'title'     => self::convert_vars($g('_seopress_titles_title')),
                    'desc'      => self::convert_vars($g('_seopress_titles_desc')),
                    'focus_kw'  => trim(current(explode(',', $g('_seopress_analysis_target_kw')))),
                    'canonical' => $g('_seopress_robots_canonical'),
                    'noindex'   => $g('_seopress_robots_index') === 'yes' ? '1' : '',
                    'nofollow'  => $g('_seopress_robots_follow') === 'yes' ? '1' : '',
                    'og_title'  => self::convert_vars($g('_seopress_social_fb_title')),
                    'og_desc'   => self::convert_vars($g('_seopress_social_fb_desc')),
                    'og_image'  => $g('_seopress_social_fb_img'),
                );

            case 'aioseo':
                $data = array(
                    'title'    => self::convert_vars($g('_aioseop_title')),
                    'desc'     => self::convert_vars($g('_aioseop_description')),
                );
                if (self::aioseo_table_exists()) {
                    global $wpdb;
                    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $pid), ARRAY_A);
                    if ($row) {
                        $kw = '';
                        if (!empty($row['keyphrases'])) {
                            $decoded = json_decode($row['keyphrases'], true);
                            if (is_array($decoded) && !empty($decoded['focus']['keyphrase'])) {
                                $kw = (string) $decoded['focus']['keyphrase'];
                            }
                        }
                        $custom_robots = isset($row['robots_default']) && (int) $row['robots_default'] === 0;
                        $data['title']    = $data['title'] !== '' ? $data['title'] : self::convert_vars(isset($row['title']) ? $row['title'] : '');
                        $data['desc']     = $data['desc'] !== '' ? $data['desc'] : self::convert_vars(isset($row['description']) ? $row['description'] : '');
                        $data['focus_kw'] = $kw;
                        $data['canonical'] = isset($row['canonical_url']) ? (string) $row['canonical_url'] : '';
                        $data['noindex']  = ($custom_robots && !empty($row['robots_noindex'])) ? '1' : '';
                        $data['nofollow'] = ($custom_robots && !empty($row['robots_nofollow'])) ? '1' : '';
                        $data['og_title'] = self::convert_vars(isset($row['og_title']) ? $row['og_title'] : '');
                        $data['og_desc']  = self::convert_vars(isset($row['og_description']) ? $row['og_description'] : '');
                        $data['og_image'] = isset($row['og_image_custom_url']) ? (string) $row['og_image_custom_url'] : '';
                    }
                }
                return $data;
        }
        return array();
    }

    /**
     * Site-wide settings (Yoast SEO and Rank Math): separator, homepage title/description,
     * post & page title templates, site name / logo, social profiles and default share image.
     * Existing DominoPost values are only replaced when $overwrite is true or they are still at
     * their factory default.
     *
     * @return int number of settings applied
     */
    public static function import_settings($source, $overwrite = false)
    {
        $found = array(); // dominopost key => value

        if ($source === 'yoast') {
            $t  = get_option('wpseo_titles', array());
            $so = get_option('wpseo_social', array());
            $t  = is_array($t) ? $t : array();
            $so = is_array($so) ? $so : array();

            $seps = array('sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-middot' => '·', 'sc-bull' => '•', 'sc-pipe' => '|', 'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»', 'sc-comma' => ',', 'sc-colon' => ':');
            if (!empty($t['separator']) && isset($seps[$t['separator']])) {
                $found['separator'] = $seps[$t['separator']];
            }
            $tpl = array(
                'home' => array('title-home-wpseo', 'metadesc-home-wpseo'),
                'post' => array('title-post', 'metadesc-post'),
                'page' => array('title-page', 'metadesc-page'),
            );
            foreach ($tpl as $key => $names) {
                $found['tpl_' . $key] = array(
                    'title' => isset($t[$names[0]]) ? self::convert_vars($t[$names[0]]) : '',
                    'desc'  => isset($t[$names[1]]) ? self::convert_vars($t[$names[1]]) : '',
                );
            }
            if (!empty($t['company_or_person'])) {
                $found['org_type'] = $t['company_or_person'] === 'person' ? 'Person' : 'Organization';
            }
            $name = ($t['company_or_person'] ?? '') === 'person' ? ($t['person_name'] ?? '') : ($t['company_name'] ?? '');
            if (is_string($name) && $name !== '') {
                $found['org_name'] = $name;
            }
            if (!empty($t['company_logo']) && is_string($t['company_logo'])) {
                $found['org_logo'] = $t['company_logo'];
            }
            $profiles = array();
            foreach (array('facebook_site', 'instagram_url', 'linkedin_url', 'youtube_url', 'pinterest_url', 'myspace_url', 'wikipedia_url', 'mastodon_url') as $k) {
                if (!empty($so[$k]) && is_string($so[$k])) {
                    $profiles[] = $so[$k];
                }
            }
            if (!empty($so['twitter_site'])) {
                $handle = ltrim((string) $so['twitter_site'], '@');
                $found['twitter_site'] = '@' . $handle;
                $profiles[] = 'https://x.com/' . $handle;
            }
            if ($profiles) {
                $found['social_profiles'] = $profiles;
            }
            if (!empty($so['og_default_image']) && is_string($so['og_default_image'])) {
                $found['default_image'] = $so['og_default_image'];
            }
            if (!empty($so['fbadminapp']) && is_string($so['fbadminapp'])) {
                $found['facebook_app_id'] = $so['fbadminapp'];
            }
        } elseif ($source === 'rankmath') {
            $t = get_option('rank-math-options-titles', array());
            $t = is_array($t) ? $t : array();

            if (!empty($t['title_separator']) && is_string($t['title_separator'])) {
                $found['separator'] = trim(html_entity_decode($t['title_separator'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $tpl = array(
                'home' => array('homepage_title', 'homepage_description'),
                'post' => array('pt_post_title', 'pt_post_description'),
                'page' => array('pt_page_title', 'pt_page_description'),
            );
            foreach ($tpl as $key => $names) {
                $found['tpl_' . $key] = array(
                    'title' => isset($t[$names[0]]) ? self::convert_vars($t[$names[0]]) : '',
                    'desc'  => isset($t[$names[1]]) ? self::convert_vars($t[$names[1]]) : '',
                );
            }
            if (!empty($t['knowledgegraph_type'])) {
                $found['org_type'] = $t['knowledgegraph_type'] === 'person' ? 'Person' : 'Organization';
            }
            if (!empty($t['knowledgegraph_name']) && is_string($t['knowledgegraph_name'])) {
                $found['org_name'] = $t['knowledgegraph_name'];
            }
            if (!empty($t['knowledgegraph_logo']) && is_string($t['knowledgegraph_logo'])) {
                $found['org_logo'] = $t['knowledgegraph_logo'];
            }
            $profiles = array();
            if (!empty($t['social_url_facebook']) && is_string($t['social_url_facebook'])) {
                $profiles[] = $t['social_url_facebook'];
            }
            if (!empty($t['twitter_author_names'])) {
                $handle = ltrim((string) $t['twitter_author_names'], '@');
                $found['twitter_site'] = '@' . $handle;
                $profiles[] = 'https://x.com/' . $handle;
            }
            if ($profiles) {
                $found['social_profiles'] = $profiles;
            }
            if (!empty($t['open_graph_image']) && is_string($t['open_graph_image'])) {
                $found['default_image'] = $t['open_graph_image'];
            }
        } else {
            return 0;
        }

        // Decide what to apply.
        $cur      = DominoPost_SEO::get_options(true);
        $defaults = DominoPost_SEO::defaults();
        $input    = array();
        $count    = 0;

        $can_replace = function ($key) use ($overwrite, $cur, $defaults) {
            return $overwrite || !isset($cur[$key]) || $cur[$key] === $defaults[$key];
        };

        foreach ($found as $key => $value) {
            if (strpos($key, 'tpl_') === 0) {
                $tk   = substr($key, 4);
                $curT = isset($cur['templates'][$tk]) ? $cur['templates'][$tk] : array('title' => '', 'desc' => '');
                $defT = isset($defaults['templates'][$tk]) ? $defaults['templates'][$tk] : array('title' => '', 'desc' => '');
                $new  = $curT;
                $did  = false;
                foreach (array('title', 'desc') as $field) {
                    if ($value[$field] !== '' && ($overwrite || $curT[$field] === $defT[$field])) {
                        $new[$field] = $value[$field];
                        $did         = true;
                        $count++;
                    }
                }
                if ($did) {
                    $input['templates'][$tk] = $new;
                }
                continue;
            }
            if ($key === 'social_profiles') {
                $existing = array_filter(array_map('trim', explode("\n", (string) $cur['social_profiles'])));
                $merged   = array_values(array_unique(array_merge($existing, $value)));
                if ($merged !== array_values($existing)) {
                    $input['social_profiles'] = implode("\n", $merged);
                    $count++;
                }
                continue;
            }
            if ($can_replace($key) && $value !== '' && $value !== $cur[$key]) {
                $input[$key] = $value;
                $count++;
            }
        }

        if ($input) {
            DominoPost_SEO::save_options(wp_slash($input));
        }
        return $count;
    }

    /**
     * Category / tag / custom taxonomy SEO data.
     */
    private static function import_terms($source, $overwrite)
    {
        global $wpdb;
        $count = 0;

        $apply = function ($term_id, $title, $desc, $noindex) use ($overwrite, &$count) {
            $touched = false;
            $pairs   = array('title' => $title, 'desc' => $desc, 'noindex' => $noindex ? '1' : '');
            foreach ($pairs as $k => $v) {
                if ($v === '') {
                    continue;
                }
                $cur = get_term_meta($term_id, '_dominopost_seo_' . $k, true);
                if ($cur !== '' && !$overwrite) {
                    continue;
                }
                update_term_meta($term_id, '_dominopost_seo_' . $k, $k === 'desc' ? DominoPost_SEO::clean_line($v) : DominoPost_SEO::clean_line($v));
                $touched = true;
            }
            if ($touched) {
                $count++;
            }
        };

        if ($source === 'yoast') {
            $all = get_option('wpseo_taxonomy_meta', array());
            if (is_array($all)) {
                foreach ($all as $tax => $terms) {
                    if (!is_array($terms)) {
                        continue;
                    }
                    foreach ($terms as $term_id => $meta) {
                        if (!is_array($meta) || !term_exists((int) $term_id, $tax)) {
                            continue;
                        }
                        $apply(
                            (int) $term_id,
                            self::convert_vars(isset($meta['wpseo_title']) ? $meta['wpseo_title'] : ''),
                            self::convert_vars(isset($meta['wpseo_desc']) ? $meta['wpseo_desc'] : ''),
                            isset($meta['wpseo_noindex']) && $meta['wpseo_noindex'] === 'noindex'
                        );
                    }
                }
            }
        } elseif ($source === 'rankmath') {
            $rows = $wpdb->get_results("SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_robots')");
            $by   = array();
            foreach ((array) $rows as $r) {
                $by[(int) $r->term_id][$r->meta_key] = maybe_unserialize($r->meta_value);
            }
            foreach ($by as $term_id => $m) {
                $robots = isset($m['rank_math_robots']) && is_array($m['rank_math_robots']) ? $m['rank_math_robots'] : array();
                $apply(
                    $term_id,
                    self::convert_vars(isset($m['rank_math_title']) ? (string) $m['rank_math_title'] : ''),
                    self::convert_vars(isset($m['rank_math_description']) ? (string) $m['rank_math_description'] : ''),
                    in_array('noindex', $robots, true)
                );
            }
        }
        return $count;
    }
}
