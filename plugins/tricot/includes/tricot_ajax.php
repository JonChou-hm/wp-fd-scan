<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_AJAX')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_AJAX
    {
        /** @var Tricot father class */
        private $tricot;
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;
            
            $ajax_actions = array(
                'tricot_load_translations',
                'tricot_load_translations_medias',
                'tricot_load_translations_links',
                'tricot_add_translation_link',
                'tricot_new_translation_link',
                'tricot_bulk_action',
                'tricot_update_translation',
                'tricot_delete_translation',
                'tricot_save_validation',
                'tricot_get_source_urls',
                'tricot_export_translations',
                'tricot_import_translations',
                'tricot_preview_validation_request',
                'tricot_create_validation_request',
                'tricot_complete_validation_request',
                'tricot_crawl_site',
                'tricot_reindex_url',
                'tricot_post_lang_save_meta_box',
                'tricot_check_license',
                'tricot_indexation_progression',
                'tricot_indexation_start',
                'tricot_detect_media_meta',
                'tricot_trial_upgrade',
                'tricot_trial_dismiss_banner',
                'tricot_buy_credits',
                'tricot_glossary_force_apply',
            );

            foreach ($ajax_actions as $action) {
                add_action('wp_ajax_' . $action, array($this, 'handle_ajax_request'));
            }

            add_action('tricot_manual_detection_batch', array($this, 'process_scheduled_manual_detection_batch'), 10, 1);
        }

        private function get_unified_html_allowed_tags()
        {
            $allowed = wp_kses_allowed_html('post');
            $common_attributes = array(
                'class' => true,
                'id' => true,
                'style' => true,
                'title' => true,
                'dir' => true,
                'lang' => true,
                'data-tricot-unified' => true,
            );

            $allowed['h1'] = $common_attributes;
            $allowed['h2'] = $common_attributes;
            $allowed['h3'] = $common_attributes;
            $allowed['h4'] = $common_attributes;
            $allowed['h5'] = $common_attributes;
            $allowed['h6'] = $common_attributes;
            $allowed['p'] = $common_attributes;
            $allowed['div'] = $common_attributes;
            $allowed['span'] = $common_attributes;
            $allowed['strong'] = $common_attributes;
            $allowed['em'] = $common_attributes;
            $allowed['b'] = $common_attributes;
            $allowed['i'] = $common_attributes;
            $allowed['u'] = $common_attributes;
            $allowed['sup'] = $common_attributes;
            $allowed['sub'] = $common_attributes;
            $allowed['small'] = $common_attributes;
            $allowed['mark'] = $common_attributes;
            $allowed['section'] = $common_attributes;
            $allowed['article'] = $common_attributes;
            $allowed['aside'] = $common_attributes;
            $allowed['header'] = $common_attributes;
            $allowed['footer'] = $common_attributes;
            $allowed['figure'] = $common_attributes;
            $allowed['figcaption'] = $common_attributes;
            $allowed['blockquote'] = $common_attributes;
            $allowed['code'] = $common_attributes;
            $allowed['pre'] = $common_attributes;
            $allowed['ul'] = $common_attributes;
            $allowed['ol'] = $common_attributes;
            $allowed['li'] = $common_attributes;
            $allowed['dl'] = $common_attributes;
            $allowed['dt'] = $common_attributes;
            $allowed['dd'] = $common_attributes;
            $allowed['table'] = $common_attributes;
            $allowed['thead'] = $common_attributes;
            $allowed['tbody'] = $common_attributes;
            $allowed['tfoot'] = $common_attributes;
            $allowed['tr'] = $common_attributes;
            $allowed['th'] = array_merge($common_attributes, array('colspan' => true, 'rowspan' => true, 'scope' => true));
            $allowed['td'] = array_merge($common_attributes, array('colspan' => true, 'rowspan' => true));
            $allowed['hr'] = $common_attributes;
            $allowed['br'] = array();

            if (!isset($allowed['a'])) {
                $allowed['a'] = array();
            }
            $allowed['a'] = array_merge($allowed['a'], $common_attributes, array(
                'href' => true,
                'target' => true,
                'rel' => true,
            ));

            if (!isset($allowed['img'])) {
                $allowed['img'] = array();
            }
            $allowed['img'] = array_merge($allowed['img'], $common_attributes, array(
                'src' => true,
                'srcset' => true,
                'sizes' => true,
                'alt' => true,
                'width' => true,
                'height' => true,
                'loading' => true,
                'decoding' => true,
            ));

            return $allowed;
        }

        private function sanitize_translation_value($raw_value, $field = '', $type = '')
        {
            if ($field !== 'translated') {
                return sanitize_textarea_field($raw_value);
            }

            if ($type === 'content-html') {
                return wp_kses($raw_value, $this->get_unified_html_allowed_tags());
            }

            return wp_kses_post($raw_value);
        }

        private function build_validation_query_filters($args = array())
        {
            global $wpdb;

            $defaults = array(
                'search' => '',
                'lang' => '',
                'type' => '',
                'validated' => -1,
                'source_url' => '',
                'translation_memory' => '',
            );

            $args = wp_parse_args($args, $defaults);
            $selected_langs = $this->normalize_validation_request_languages(isset($args['lang']) ? $args['lang'] : '');

            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            $tsources = $this->tricot->db->table_sources;

            $join = '';
            $params = array();
            $sources_ids = array();
            $where = "type not in ('link', 'media') AND type NOT LIKE 'media:%'";
            $excluded_source_post_types = array_values(array_filter(array_map('strval', $this->tricot->source_excluded_post_types()), 'strlen'));
            if (!empty($excluded_source_post_types)) {
                $excluded_placeholders = implode(',', array_fill(0, count($excluded_source_post_types), '%s'));
                $where .= " AND (
                    NOT EXISTS (
                        SELECT 1
                        FROM {$tlocations} tricot_bad_location
                        INNER JOIN {$tsources} tricot_bad_source
                            ON tricot_bad_source.source_id = tricot_bad_location.source_id
                        WHERE tricot_bad_location.translation_id = {$table}.id
                            AND tricot_bad_source.element = 'post'
                            AND tricot_bad_source.type IN ({$excluded_placeholders})
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM {$tlocations} tricot_good_location
                        INNER JOIN {$tsources} tricot_good_source
                            ON tricot_good_source.source_id = tricot_good_location.source_id
                        WHERE tricot_good_location.translation_id = {$table}.id
                            AND (
                                tricot_good_source.element != 'post'
                                OR tricot_good_source.type NOT IN ({$excluded_placeholders})
                            )
                    )
                )";
                $params = array_merge($params, $excluded_source_post_types, $excluded_source_post_types);
            }

            if (!empty($args['search'])) {
                $where .= " AND (original LIKE %s OR translated LIKE %s)";
                $params[] = '%' . $wpdb->esc_like($args['search']) . '%';
                $params[] = '%' . $wpdb->esc_like($args['search']) . '%';
            }

            $available_langs = $this->tricot->langues_actives();
            if (!empty($selected_langs)) {
                $where_lang = array();
                foreach ($selected_langs as $selected_lang) {
                    $where_lang[] = 'lang = %s';
                    $params[] = $selected_lang;
                }
                $where .= ' AND (' . implode(' OR ', $where_lang) . ')';
            } elseif ($available_langs) {
                $where_lang = '';
                foreach ($available_langs as $lg => $langue) {
                    if ($lg !== $this->tricot->current_language) {
                        if ($where_lang) {
                            $where_lang .= ' OR ';
                        }
                        $where_lang .= 'lang = %s';
                        $params[] = $lg;
                    }
                }
                if ($where_lang) {
                    $where .= ' AND (' . $where_lang . ')';
                }
            }

            if (!empty($args['type'])) {
                if ($args['type'] === 'meta') {
                    $where .= " AND type LIKE 'meta:%'";
                } elseif ($args['type'] === 'content') {
                    $where .= " AND type IN ('content', 'content-html')";
                } else {
                    $where .= " AND type = %s";
                    $params[] = $args['type'];
                }
            }

            if (!empty($args['source_url'])) {
                if ($args['source_url'] === 'no_source') {
                    $where .= " AND id NOT IN (SELECT translation_id FROM {$tlocations})";
                } else {
                    $sources_lang = explode('|', $args['source_url']);
                    $where_source = '';
                    foreach ($sources_lang as $source_lang) {
                        $parts = explode(':', $source_lang, 2);
                        if (count($parts) !== 2) {
                            continue;
                        }

                        list($slang, $source_id) = $parts;
                        if (empty($selected_langs) || in_array($slang, $selected_langs, true)) {
                            if ($where_source) {
                                $where_source .= ' OR ';
                            }
                            $where_source .= 'source_id = %d';
                            $params[] = intval($source_id);
                            $sources_ids[] = intval($source_id);
                        }
                    }

                    if ($where_source) {
                        $join = "INNER JOIN {$tlocations} ON {$table}.id = {$tlocations}.translation_id";
                        $where .= ' AND (' . $where_source . ')';
                    }
                }
            }

            if (intval($args['validated']) !== -1) {
                if (intval($args['validated']) === 2) {
                    $where .= " AND (translated is null OR translated = '' )";
                } elseif (intval($args['validated']) === 1) {
                    $where .= " AND validated IN (1, 3, 4)";
                } else {
                    $where .= " AND validated = %d";
                    $params[] = intval($args['validated']);
                }
            }

            if (!empty($args['translation_memory'])) {
                if ($args['translation_memory'] === 'has_match') {
                    $where .= " AND fuzzy_match_id IS NOT NULL";
                } elseif ($args['translation_memory'] === 'no_match') {
                    $where .= " AND fuzzy_match_id IS NULL";
                }
            }

            return array(
                'where' => $where,
                'params' => $params,
                'join' => $join,
                'sources_ids' => $sources_ids,
                'available_langs' => $available_langs,
            );
        }

        private function normalize_validation_request_languages($raw_languages)
        {
            if (is_array($raw_languages)) {
                $languages = $raw_languages;
            } else {
                $languages = explode('|', (string) $raw_languages);
            }

            $languages = array_map('sanitize_key', array_map('trim', $languages));
            $languages = array_filter($languages, function ($language) {
                return $language !== '';
            });

            return array_values(array_unique($languages));
        }

        private function get_language_family_code($language_key, $language_data = array())
        {
            $candidates = array(
                $language_key,
                isset($language_data['code']) ? $language_data['code'] : '',
                isset($language_data['code_type']) ? $language_data['code_type'] : '',
                isset($language_data['locale']) ? $language_data['locale'] : '',
            );

            foreach ($candidates as $candidate) {
                $candidate = strtolower(str_replace('-', '_', (string) $candidate));
                if ($candidate === '') {
                    continue;
                }

                $parts = explode('_', $candidate);
                if (!empty($parts[0])) {
                    return $parts[0];
                }
            }

            return '';
        }

        private function get_export_format_config($format)
        {
            $config = array(
                'csv' => array(
                    'delimiter' => ';',
                    'mime' => 'text/csv;charset=utf-8;',
                    'extension' => 'csv',
                ),
                'tsv' => array(
                    'delimiter' => "\t",
                    'mime' => 'text/tab-separated-values;charset=utf-8;',
                    'extension' => 'tsv',
                ),
                'json' => array(
                    'delimiter' => '',
                    'mime' => 'application/json;charset=utf-8;',
                    'extension' => 'json',
                ),
                'xml' => array(
                    'delimiter' => '',
                    'mime' => 'application/xml;charset=utf-8;',
                    'extension' => 'xml',
                ),
                'xlsx' => array(
                    'delimiter' => '',
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'extension' => 'xlsx',
                ),
                'xliff' => array(
                    'delimiter' => '',
                    'mime' => 'application/xliff+xml;charset=utf-8;',
                    'extension' => 'xliff',
                ),
            );

            return isset($config[$format]) ? $config[$format] : $config['csv'];
        }

        private function get_validation_request_rate($plan)
        {
            $rates = array(
                'free' => 0.30,
                'pro' => 0.25,
                'premium' => 0.20,
            );

            return isset($rates[$plan]) ? $rates[$plan] : $rates['free'];
        }

        private function count_validation_words($text)
        {
            $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
            $text = trim(preg_replace('/\s+/u', ' ', $text));

            if ($text === '') {
                return 0;
            }

            preg_match_all("/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", $text, $matches);
            return !empty($matches[0]) ? count($matches[0]) : 0;
        }

        private function get_validation_request_args_from_request()
        {
            $raw_lang = isset($_POST['lang']) ? wp_unslash($_POST['lang']) : '';
            $lang_values = $this->normalize_validation_request_languages($raw_lang);

            return array(
                'search' => isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '',
                'lang' => implode('|', $lang_values),
                'type' => isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '',
                'validated' => isset($_POST['validated']) ? intval($_POST['validated']) : -1,
                'source_url' => isset($_POST['source_url']) ? sanitize_text_field(wp_unslash($_POST['source_url'])) : '',
                'scope' => isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : 'all',
                'page' => isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1,
                'per_page' => isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 20,
                'order_by' => isset($_POST['order_by']) ? sanitize_text_field(wp_unslash($_POST['order_by'])) : 'timestamp',
                'order_dir' => isset($_POST['order_dir']) && wp_unslash($_POST['order_dir']) === 'asc' ? 'ASC' : 'DESC',
            );
        }

        private function get_grouped_source_url_entries($available_langs = array())
        {
            global $wpdb;

            $where = '';
            $params = array();
            $source_langs = array();

            if (!empty($available_langs)) {
                $where_lang = array();
                foreach (array_keys($available_langs) as $lang) {
                    $where_lang[] = 'lang = %s';
                    $params[] = $lang;
                }

                if (!empty($where_lang)) {
                    $where = 'WHERE ' . implode(' OR ', $where_lang);
                }
            }

            // phpcs:ignore
            $sources = $where ? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} {$where}", $params)) : $wpdb->get_results("SELECT * FROM {$this->tricot->db->table_sources}");

            if ($sources === null) {
                return array();
            }

            foreach ($sources as $source) {
                if ($source->element === 'post' && $this->tricot->is_source_post_type_excluded($source->type)) {
                    continue;
                }

                if (isset($source->element) && $source->element === 'attachment') {
                    continue;
                }

                $permalink = $this->tricot->urls->get_source_url_ori($source->source_id);
                if (!$permalink || in_array($permalink, array('404', 'search'), true)) {
                    continue;
                }

                $permalink = wp_make_link_relative($permalink);
                if (!isset($source_langs[$permalink])) {
                    $source_langs[$permalink] = array(
                        'type' => $this->tricot->urls->get_source_type_name($source),
                        'lang' => array(),
                    );
                }

                $source_langs[$permalink]['lang'][$source->lang] = $source->source_id;
            }

            return $source_langs;
        }

        private function get_filtered_validation_translations($request_args)
        {
            global $wpdb;

            $table = $this->tricot->db->table_translations;
            $query_filters = $this->build_validation_query_filters($request_args);
            $where = $query_filters['where'];
            $params = $query_filters['params'];
            $join = $query_filters['join'];
            $allowed_columns = array('original', 'translated', 'lang', 'timestamp', 'validated', 'type');
            $order_by = in_array($request_args['order_by'], $allowed_columns, true) ? $request_args['order_by'] : 'timestamp';
            $sql = "SELECT {$table}.* FROM {$table} {$join} WHERE {$where} ORDER BY {$table}.{$order_by} {$request_args['order_dir']}";

            if ($request_args['scope'] === 'current_page') {
                $offset = ($request_args['page'] - 1) * $request_args['per_page'];
                $sql .= ' LIMIT %d OFFSET %d';
                $params = array_merge($params, array($request_args['per_page'], $offset));
            }

            // phpcs:ignore
            return $wpdb->get_results($wpdb->prepare($sql, $params));
        }

        private function build_validation_request_rows($translations)
        {
            global $wpdb;

            $rows = array();

            foreach ($translations as $translation) {
                $original_text = html_entity_decode($translation->original, ENT_QUOTES, 'UTF-8');
                $translated_text = html_entity_decode($translation->translated, ENT_QUOTES, 'UTF-8');
                $translation_type = !empty($translation->type) ? $translation->type : 'not_defined';
                $source_display = __('Orphan text', 'tricot');
                $source_locations = $wpdb->get_col($wpdb->prepare(
                    "SELECT source_id FROM {$this->tricot->db->table_locations} WHERE translation_id = %d ORDER BY timestamp DESC",
                    array($translation->id)
                ));

                if (!empty($source_locations)) {
                    $source_url_value = $this->tricot->urls->get_source_url_ori(intval($source_locations[0]));
                    if (!empty($source_url_value) && $source_url_value !== '404') {
                        $source_display = $source_url_value;
                    }
                }

                $rows[] = array(
                    'ID' => $translation->id,
                    'Original' => $original_text,
                    'Translation' => $translated_text,
                    'Language' => $translation->lang,
                    'Type' => $translation_type,
                    'Date' => $translation->timestamp,
                    'Validated' => $this->format_validated_export_value($translation->validated),
                    'Source URL' => $source_display,
                );
            }

            return $rows;
        }

        private function get_validation_request_summary($request_args)
        {
            $translations = $this->get_filtered_validation_translations($request_args);
            $rows = $this->build_validation_request_rows($translations);
            $word_count = 0;

            foreach ($rows as $row) {
                $reference_text = !empty($row['Original']) ? $row['Original'] : $row['Translation'];
                $word_count += $this->count_validation_words($reference_text);
            }

            $plan = $this->tricot->license->get_plan();
            $rate = $this->get_validation_request_rate($plan);

            return array(
                'rows' => $rows,
                'row_count' => count($rows),
                'word_count' => $word_count,
                'plan' => $plan,
                'rate' => $rate,
                'subtotal' => round($word_count * $rate, 2),
            );
        }

        private function build_validation_request_csv($rows)
        {
            $headers = array('ID', 'Original', 'Translation', 'Language', 'Type', 'Date', 'Validated', 'Source URL');
            $content = "\xEF\xBB\xBF";
            $content .= implode(';', array_map(array($this, 'escape_csv'), $headers)) . "\n";

            foreach ($rows as $row) {
                $content .= implode(';', array_map(array($this, 'escape_csv'), array_values($row))) . "\n";
            }

            return $content;
        }

        private function get_validation_request_filename()
        {
            $site_name = sanitize_title(get_bloginfo('name'));
            $date_format = date_i18n('Y-m-d');
            return 'Validation-Tricot-' . $site_name . '-' . $date_format . '.csv';
        }

        private function get_validation_site_context()
        {
            $home_url = get_home_url();
            $site_url = get_site_url();
            $domain = wp_parse_url($home_url, PHP_URL_HOST);

            return array(
                'site_name' => get_bloginfo('name'),
                'home_url' => $home_url,
                'site_url' => $site_url,
                'domain' => $domain ? $domain : '',
                'locale' => get_locale(),
                'timezone' => wp_timezone_string(),
                'currency' => 'CAD',
                'wordpress_version' => get_bloginfo('version'),
            );
        }

        private function get_validation_customer_context()
        {
            $current_user = wp_get_current_user();
            $admin_email = get_option('admin_email');
            $site_context = $this->get_validation_site_context();
            $display_name = '';

            if ($current_user instanceof WP_User && !empty($current_user->ID)) {
                $display_name = $current_user->display_name ? $current_user->display_name : $current_user->user_login;
            }

            return array(
                'license' => $this->tricot->license->get_license(),
                'license_status' => $this->tricot->license->get_status(),
                'plan' => $this->tricot->license->get_plan(),
                'api_key' => $this->tricot->license->get_api_key(),
                'domain' => $site_context['domain'],
                'email' => sanitize_email($admin_email),
                'name' => $display_name ? $display_name : $site_context['site_name'],
                'wordpress_user_id' => ($current_user instanceof WP_User && !empty($current_user->ID)) ? (int) $current_user->ID : 0,
                'create_customer_if_missing' => true,
                'source' => 'wordpress_plugin',
            );
        }

        private function build_validation_order_context($order_id, $summary, $request_args)
        {
            return array(
                'order_id' => $order_id,
                'filename' => $this->get_validation_request_filename(),
                'plan' => $summary['plan'],
                'row_count' => $summary['row_count'],
                'word_count' => $summary['word_count'],
                'rate' => $summary['rate'],
                'subtotal' => $summary['subtotal'],
                'currency' => 'CAD',
                'request_args' => $request_args,
                'metadata' => array(
                    'license' => $this->tricot->license->get_license(),
                    'domain' => $this->get_validation_site_context()['domain'],
                    'plan' => $summary['plan'],
                    'source' => 'wordpress_plugin',
                    'order_type' => 'validation_request',
                ),
            );
        }

        private function get_validation_import_option_key($request_id)
        {
            return 'tricot_validation_import_' . md5((string) $request_id);
        }

        public function get_validation_import_url($request_id, $token)
        {
            return add_query_arg(array(
                'page' => 'tricot-validation-import',
                'request_id' => rawurlencode((string) $request_id),
                'token' => rawurlencode((string) $token),
            ), admin_url('admin.php'));
        }

        public function create_validation_import_access($order_id, $order = array())
        {
            $request_id = wp_generate_uuid4();
            $token = wp_generate_password(48, false, false);
            $access = array(
                'request_id' => $request_id,
                'token' => $token,
                'order_id' => $order_id,
                'license' => $this->tricot->license->get_license(),
                'domain' => $this->get_validation_site_context()['domain'],
                'status' => !empty($order['status']) ? $order['status'] : 'pending',
                'created_at' => time(),
                'site_context' => !empty($order['site_context']) ? $order['site_context'] : $this->get_validation_site_context(),
                'customer_context' => !empty($order['customer_context']) ? $order['customer_context'] : $this->get_validation_customer_context(),
                'order_context' => !empty($order['order_context']) ? $order['order_context'] : array('order_id' => $order_id),
            );
            $access['import_url'] = $this->get_validation_import_url($request_id, $token);

            update_option($this->get_validation_import_option_key($request_id), $access, false);

            return $access;
        }

        public function get_validation_import_access($request_id, $token = '')
        {
            if (!$request_id) {
                return false;
            }

            $access = get_option($this->get_validation_import_option_key($request_id), false);
            if (empty($access) || !is_array($access)) {
                return false;
            }

            if ($token !== '' && (empty($access['token']) || !hash_equals((string) $access['token'], (string) $token))) {
                return false;
            }

            return $access;
        }

        private function get_validation_import_access_from_request()
        {
            $request_id = isset($_REQUEST['request_id']) ? sanitize_text_field(wp_unslash($_REQUEST['request_id'])) : '';
            $token = isset($_REQUEST['token']) ? sanitize_text_field(wp_unslash($_REQUEST['token'])) : '';

            if (!$request_id || !$token) {
                return false;
            }

            return $this->get_validation_import_access($request_id, $token);
        }

        private function update_validation_import_access($request_id, $access)
        {
            if (!$request_id || empty($access) || !is_array($access)) {
                return;
            }

            update_option($this->get_validation_import_option_key($request_id), $access, false);
        }

        private function get_validation_request_contact_data_from_request()
        {
            return array(
                'contact_name' => isset($_POST['contact_name']) ? sanitize_text_field(wp_unslash($_POST['contact_name'])) : '',
                'contact_email' => isset($_POST['contact_email']) ? sanitize_email(wp_unslash($_POST['contact_email'])) : '',
                'company_name' => isset($_POST['company_name']) ? sanitize_text_field(wp_unslash($_POST['company_name'])) : '',
                'message' => isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '',
            );
        }

        private function get_validation_resend_api_key()
        {
            $api_key = defined('TRICOT_RESEND_API_KEY') ? TRICOT_RESEND_API_KEY : '';
            return trim((string) apply_filters('tricot_validation_resend_api_key', $api_key, $this));
        }

        private function get_validation_resend_from_email()
        {
            $from_email = defined('TRICOT_RESEND_FROM_EMAIL') ? TRICOT_RESEND_FROM_EMAIL : '';
            return sanitize_email(apply_filters('tricot_validation_resend_from_email', $from_email, $this));
        }

        private function get_validation_resend_from_name()
        {
            $from_name = defined('TRICOT_RESEND_FROM_NAME') ? TRICOT_RESEND_FROM_NAME : 'Tricot';
            return sanitize_text_field(apply_filters('tricot_validation_resend_from_name', $from_name, $this));
        }

        private function send_validation_request_with_resend($order, $csv_content, $filename, $body, $contact)
        {
            $api_key = $this->get_validation_resend_api_key();
            $from_email = $this->get_validation_resend_from_email();
            $from_name = $this->get_validation_resend_from_name();

            if (!$api_key || !$from_email) {
                return false;
            }

            $payload = array(
                'from' => sprintf('%s <%s>', $from_name, $from_email),
                'to' => array(
                    'notification@teamtricot.com',
                    'traduction@teamtricot.com',
                ),
                'subject' => sprintf(
                    __('Validation request for %s', 'tricot'),
                    get_bloginfo('name')
                ),
                'text' => $body,
                'attachments' => array(
                    array(
                        'filename' => $filename,
                        'content' => base64_encode($csv_content),
                    ),
                ),
                'tags' => array(
                    array('name' => 'source', 'value' => 'wordpress_plugin'),
                    array('name' => 'type', 'value' => 'validation_request'),
                    array('name' => 'plan', 'value' => sanitize_key($order['plan'])),
                ),
            );

            if (!empty($contact['contact_email'])) {
                $payload['reply_to'] = $contact['contact_email'];
            }

            $response = wp_remote_post('https://api.resend.com/emails', array(
                'timeout' => 20,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode($payload),
            ));

            if (is_wp_error($response)) {
                return false;
            }

            $status_code = wp_remote_retrieve_response_code($response);
            return $status_code >= 200 && $status_code < 300;
        }

        private function send_validation_request_email($order)
        {
            $filename = $this->get_validation_request_filename();
            $temp_file = wp_tempnam($filename);
            $csv_content = $this->build_validation_request_csv($order['rows']);
            $recipients = array(
                'notification@teamtricot.com',
                'traduction@teamtricot.com',
            );
            $subject = sprintf(
                __('Validation request for %s', 'tricot'),
                get_bloginfo('name')
            );
            $contact = isset($order['contact']) && is_array($order['contact']) ? $order['contact'] : array();
            $import_url = '';
            if (!empty($order['import_access']['import_url'])) {
                $import_url = esc_url_raw($order['import_access']['import_url']);
            }
            $body = sprintf(
                "Site: %s\nPlan: %s\nWords: %d\nRate: %.2f\nSubtotal: %.2f\nDate: %s\nContact name: %s\nContact email: %s\nCompany: %s\nMessage: %s\nImport URL: %s\n",
                get_bloginfo('name'),
                $order['plan'],
                $order['word_count'],
                $order['rate'],
                $order['subtotal'],
                current_time('mysql'),
                isset($contact['contact_name']) ? $contact['contact_name'] : '',
                isset($contact['contact_email']) ? $contact['contact_email'] : '',
                isset($contact['company_name']) ? $contact['company_name'] : '',
                isset($contact['message']) ? $contact['message'] : '',
                $import_url
            );

            $sent = $this->send_validation_request_with_resend($order, $csv_content, $filename, $body, $contact);
            if ($sent) {
                return true;
            }

            $headers = array('Content-Type: text/plain; charset=UTF-8');
            if (!empty($contact['contact_email'])) {
                $reply_to_name = !empty($contact['contact_name']) ? $contact['contact_name'] : get_bloginfo('name');
                $headers[] = sprintf('Reply-To: %s <%s>', $reply_to_name, $contact['contact_email']);
            }

            $attachments = array();
            if ($temp_file) {
                $written = file_put_contents($temp_file, $csv_content);
                if ($written !== false) {
                    $attachments[] = $temp_file;
                }
            }

            $sent = wp_mail($recipients, $subject, $body, $headers, $attachments);

            if (!$sent) {
                $fallback_body = $body . "\n\nCSV export:\n" . $csv_content;
                $sent = wp_mail($recipients, $subject, $fallback_body, $headers);
            }

            if ($temp_file) {
                @unlink($temp_file);
            }

            return (bool) $sent;
        }

        private function parse_xml_import_content($content)
        {
            $rows = array();
            if (!class_exists('DOMDocument')) {
                return $rows;
            }

            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($content);
            libxml_clear_errors();

            if (!$loaded || !$dom->documentElement) {
                return $rows;
            }

            $root = $dom->documentElement;
            $record_nodes = array();
            foreach ($root->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $record_nodes[] = $child;
                }
            }

            if (empty($record_nodes)) {
                return $rows;
            }

            $headers = array();
            $records = array();
            foreach ($record_nodes as $record_node) {
                $record = array();
                foreach ($record_node->childNodes as $field_node) {
                    if (!($field_node instanceof DOMElement)) {
                        continue;
                    }

                    $header = $field_node->nodeName;
                    if (!in_array($header, $headers, true)) {
                        $headers[] = $header;
                    }
                    $record[$header] = $field_node->textContent;
                }
                if (!empty($record)) {
                    $records[] = $record;
                }
            }

            if (empty($headers)) {
                return $rows;
            }

            $rows[] = $headers;
            foreach ($records as $record) {
                $row = array();
                foreach ($headers as $header) {
                    $row[] = isset($record[$header]) ? $record[$header] : '';
                }
                $rows[] = $row;
            }

            return $rows;
        }

        private function get_xlsx_column_letters($index)
        {
            $letters = '';
            $index = intval($index);
            while ($index >= 0) {
                $letters = chr(($index % 26) + 65) . $letters;
                $index = floor($index / 26) - 1;
            }
            return $letters;
        }

        private function create_xlsx_shared_strings($rows)
        {
            $shared_strings = array();
            $lookup = array();

            foreach ($rows as $row) {
                foreach ($row as $value) {
                    $value = (string) ($value ?? '');
                    if (!array_key_exists($value, $lookup)) {
                        $lookup[$value] = count($shared_strings);
                        $shared_strings[] = $value;
                    }
                }
            }

            return array($shared_strings, $lookup);
        }

        private function xml_escape($value)
        {
            return htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        }

        private function build_xlsx_export_content($rows)
        {
            if (!class_exists('ZipArchive')) {
                return new WP_Error('tricot_xlsx_missing_zip', __('XLSX export is not available on this server.', 'tricot'));
            }

            list($shared_strings, $lookup) = $this->create_xlsx_shared_strings($rows);

            $shared_strings_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $shared_strings_xml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($shared_strings) . '" uniqueCount="' . count($shared_strings) . '">';
            foreach ($shared_strings as $string) {
                $shared_strings_xml .= '<si><t xml:space="preserve">' . $this->xml_escape($string) . '</t></si>';
            }
            $shared_strings_xml .= '</sst>';

            $sheet_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach ($rows as $row_index => $row) {
                $sheet_xml .= '<row r="' . ($row_index + 1) . '">';
                foreach ($row as $col_index => $value) {
                    $cell_ref = $this->get_xlsx_column_letters($col_index) . ($row_index + 1);
                    $shared_index = $lookup[(string) ($value ?? '')];
                    $sheet_xml .= '<c r="' . $cell_ref . '" t="s"><v>' . $shared_index . '</v></c>';
                }
                $sheet_xml .= '</row>';
            }
            $sheet_xml .= '</sheetData></worksheet>';

            $content_types_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
                . '</Types>';

            $rels_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>';

            $workbook_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Translations" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>';

            $workbook_rels_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
                . '</Relationships>';

            $styles_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>';

            $temp_file = wp_tempnam('tricot-export.xlsx');
            if (!$temp_file) {
                return new WP_Error('tricot_xlsx_temp_file', __('Unable to generate the XLSX export file.', 'tricot'));
            }

            $zip = new ZipArchive();
            if ($zip->open($temp_file, ZipArchive::OVERWRITE) !== true) {
                @unlink($temp_file);
                return new WP_Error('tricot_xlsx_open_zip', __('Unable to open the XLSX archive for export.', 'tricot'));
            }

            $zip->addFromString('[Content_Types].xml', $content_types_xml);
            $zip->addFromString('_rels/.rels', $rels_xml);
            $zip->addFromString('xl/workbook.xml', $workbook_xml);
            $zip->addFromString('xl/_rels/workbook.xml.rels', $workbook_rels_xml);
            $zip->addFromString('xl/styles.xml', $styles_xml);
            $zip->addFromString('xl/sharedStrings.xml', $shared_strings_xml);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet_xml);
            $zip->close();

            $binary = file_get_contents($temp_file);
            @unlink($temp_file);

            if ($binary === false) {
                return new WP_Error('tricot_xlsx_read_file', __('Unable to finalize the XLSX export file.', 'tricot'));
            }

            return $binary;
        }

        private function get_xlsx_cell_value($cell, $shared_strings)
        {
            $type = $cell->getAttribute('t');
            if ($type === 'inlineStr') {
                $texts = $cell->getElementsByTagName('t');
                return $texts->length ? $texts->item(0)->textContent : '';
            }

            $value_nodes = $cell->getElementsByTagName('v');
            $value = $value_nodes->length ? $value_nodes->item(0)->textContent : '';

            if ($type === 's') {
                $index = intval($value);
                return isset($shared_strings[$index]) ? $shared_strings[$index] : '';
            }

            return $value;
        }

        private function xlsx_column_to_index($letters)
        {
            $letters = preg_replace('/[^A-Z]/', '', strtoupper((string) $letters));
            $index = 0;
            for ($i = 0; $i < strlen($letters); $i++) {
                $index = ($index * 26) + (ord($letters[$i]) - 64);
            }
            return max(0, $index - 1);
        }

        private function parse_xlsx_import_content($file)
        {
            try {
                $rows = array();
                if (!class_exists('ZipArchive')) {
                    return new WP_Error('tricot_xlsx_missing_zip', __('XLSX import requires the PHP ZipArchive extension on this server.', 'tricot'));
                }

                if (!class_exists('DOMDocument')) {
                    return new WP_Error('tricot_xlsx_missing_dom', __('XLSX import requires the PHP DOM extension on this server.', 'tricot'));
                }

                $zip = new ZipArchive();
                if ($zip->open($file) !== true) {
                    return new WP_Error('tricot_xlsx_open_failed', __('Unable to open the XLSX file.', 'tricot'));
                }

                $shared_strings = array();
                $shared_xml = $zip->getFromName('xl/sharedStrings.xml');
                if ($shared_xml !== false) {
                    $shared_dom = new DOMDocument();
                    libxml_use_internal_errors(true);
                    if ($shared_dom->loadXML($shared_xml)) {
                        $text_nodes = $shared_dom->getElementsByTagName('si');
                        foreach ($text_nodes as $si_node) {
                            $text_value = '';
                            foreach ($si_node->getElementsByTagName('t') as $t_node) {
                                $text_value .= $t_node->textContent;
                            }
                            $shared_strings[] = $text_value;
                        }
                    }
                    libxml_clear_errors();
                }

                $sheet_xml = $zip->getFromName('xl/worksheets/sheet1.xml');
                $zip->close();
                if ($sheet_xml === false) {
                    return new WP_Error('tricot_xlsx_sheet_missing', __('Unable to find the first worksheet in the XLSX file.', 'tricot'));
                }

                $sheet_dom = new DOMDocument();
                libxml_use_internal_errors(true);
                $loaded = $sheet_dom->loadXML($sheet_xml);
                libxml_clear_errors();
                if (!$loaded) {
                    return new WP_Error('tricot_xlsx_sheet_invalid', __('Unable to read the worksheet XML inside the XLSX file.', 'tricot'));
                }

                $row_nodes = $sheet_dom->getElementsByTagName('row');
                foreach ($row_nodes as $row_node) {
                    $row = array();
                    $max_index = -1;
                    foreach ($row_node->getElementsByTagName('c') as $cell_node) {
                        $reference = $cell_node->getAttribute('r');
                        $index = $this->xlsx_column_to_index($reference);
                        $row[$index] = $this->get_xlsx_cell_value($cell_node, $shared_strings);
                        if ($index > $max_index) {
                            $max_index = $index;
                        }
                    }

                    if ($max_index >= 0) {
                        $normalized = array();
                        for ($i = 0; $i <= $max_index; $i++) {
                            $normalized[] = isset($row[$i]) ? $row[$i] : '';
                        }
                        $rows[] = $normalized;
                    }
                }

                if (empty($rows)) {
                    return new WP_Error('tricot_xlsx_no_rows', __('No readable rows were found in the XLSX file.', 'tricot'));
                }

                return $rows;
            } catch (Throwable $e) {
                return new WP_Error('tricot_xlsx_throwable', __('Unexpected XLSX parsing error: ', 'tricot') . $e->getMessage());
            }
        }

        private function safe_delete_file($file)
        {
            if (!is_string($file) || $file === '') {
                return;
            }

            if (file_exists($file)) {
                @unlink($file);
            }
        }

        private function normalize_import_key($value)
        {
            $value = remove_accents((string) $value);
            $value = strtolower(trim($value));
            $value = preg_replace('/[^a-z0-9]+/', '_', $value);
            return trim((string) $value, '_');
        }

        private function get_import_header_aliases()
        {
            return array(
                'id' => array(
                    'id',
                    'translation_id',
                    'translationid',
                    'record_id',
                    'row_id',
                    'identifiant',
                    'identifiant_traduction',
                ),
                'translated' => array(
                    'traduction',
                    'translation',
                    'translated',
                    'texte_traduit',
                    'translated_text',
                    'target',
                    'target_text',
                    'contenu_traduit',
                ),
                'validated' => array(
                    'validation',
                    'validated',
                    'valide',
                    'statut',
                    'status',
                    'approved',
                    'is_validated',
                ),
                'type' => array(
                    'type',
                    'content_type',
                    'translation_type',
                    'categorie',
                    'category',
                ),
            );
        }

        private function map_import_headers($headers, $custom_mapping = array())
        {
            $column_indices = array(
                'id' => -1,
                'translated' => -1,
                'validated' => -1,
                'type' => -1,
            );

            $normalized_headers = array();
            foreach ($headers as $index => $header) {
                $normalized_headers[$index] = $this->normalize_import_key($header);
            }

            foreach ($custom_mapping as $internal_name => $header_name) {
                if (!isset($column_indices[$internal_name])) {
                    continue;
                }

                $normalized_target = $this->normalize_import_key($header_name);
                foreach ($normalized_headers as $index => $normalized_header) {
                    if ($normalized_header === $normalized_target) {
                        $column_indices[$internal_name] = $index;
                        break;
                    }
                }
            }

            $aliases = $this->get_import_header_aliases();
            foreach ($aliases as $internal_name => $values) {
                if ($column_indices[$internal_name] !== -1) {
                    continue;
                }

                $normalized_aliases = array_map(array($this, 'normalize_import_key'), $values);
                foreach ($normalized_headers as $index => $normalized_header) {
                    if (in_array($normalized_header, $normalized_aliases, true)) {
                        $column_indices[$internal_name] = $index;
                        break;
                    }
                }
            }

            return $column_indices;
        }

        private function detect_delimiter($content)
        {
            $sample = '';
            $lines = preg_split("/\r\n|\n|\r/", (string) $content);
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $sample = $trimmed;
                    break;
                }
            }

            $delimiters = array(';', ',', "\t", '|');
            $best_delimiter = ';';
            $best_score = -1;

            foreach ($delimiters as $delimiter) {
                $score = substr_count($sample, $delimiter);
                if ($score > $best_score) {
                    $best_score = $score;
                    $best_delimiter = $delimiter;
                }
            }

            return $best_delimiter;
        }

        private function parse_delimited_import_content($content, $delimiter)
        {
            $rows = array();
            $handle = fopen('php://temp', 'r+');
            if (!$handle) {
                return $rows;
            }

            fwrite($handle, (string) $content);
            rewind($handle);

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($row === array(null)) {
                    continue;
                }

                $has_value = false;
                foreach ($row as $value) {
                    if (trim((string) $value) !== '') {
                        $has_value = true;
                        break;
                    }
                }

                if ($has_value) {
                    $rows[] = $row;
                }
            }

            fclose($handle);

            return $rows;
        }

        private function parse_json_import_content($content)
        {
            $decoded = json_decode($content, true);
            if (!is_array($decoded)) {
                return array();
            }

            if (isset($decoded['data']) && is_array($decoded['data'])) {
                $decoded = $decoded['data'];
            } elseif (isset($decoded['items']) && is_array($decoded['items'])) {
                $decoded = $decoded['items'];
            }

            if (!$decoded) {
                return array();
            }

            $first_row = reset($decoded);
            if (!is_array($first_row)) {
                return array();
            }

            $headers = array_keys($first_row);
            $rows = array($headers);
            foreach ($decoded as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $row = array();
                foreach ($headers as $header) {
                    $row[] = isset($item[$header]) ? $item[$header] : '';
                }
                $rows[] = $row;
            }

            return $rows;
        }

        private function parse_import_file_content($content, $format, $delimiter = '')
        {
            if ($format === 'json') {
                return $this->parse_json_import_content($content);
            }

            if ($format === 'xml') {
                return $this->parse_xml_import_content($content);
            }

            if (!$delimiter) {
                $delimiter = $this->detect_delimiter($content);
            }

            return $this->parse_delimited_import_content($content, $delimiter);
        }

        private function parse_import_validated_value($value)
        {
            $normalized = $this->normalize_import_key($value);

            if ($normalized === '' || $normalized === 'keep') {
                return null;
            }

            if (in_array($normalized, array('bytricot', 'by_tricot', 'teamtricot', 'tricot'), true)) {
                return 3;
            }

            if (in_array($normalized, array('migrated', 'migration', 'migre', 'migré'), true)) {
                return 4;
            }

            $truthy = array('1', 'yes', 'oui', 'true', 'valide', 'validated', 'approve', 'approved');
            $falsy = array('0', 'no', 'non', 'false', 'invalide', 'invalidated', 'not_validated');

            if (in_array($normalized, $truthy, true)) {
                return 1;
            }

            if (in_array($normalized, $falsy, true)) {
                return 0;
            }

            if (is_numeric($value)) {
                return intval($value) ? 1 : 0;
            }

            return null;
        }

        private function format_validated_export_value($validated)
        {
            $validated = intval($validated);

            if ($validated === 3) {
                return 'ByTricot';
            }

            if ($validated === 4) {
                return 'Migrated';
            }

            return $validated === 1 ? 'Yes' : 'No';
        }
        
        public function handle_ajax_request()
        {
            $action = current_action();
            $action = str_replace('wp_ajax_', '', $action);
            
            
            $method = 'ajax_' . str_replace('tricot_', '', $action);
            
            if (method_exists($this, $method)) {
                call_user_func(array($this, $method));
                exit;
            }
            
            
            wp_send_json_error('Action non supportée');
        }
        
        /**
         * Période d'essai : déclenche Stripe Checkout directement depuis le
         * bandeau admin, sans passer par le portail. Appelle l'endpoint
         * `/trial_upgrade` de l'app et renvoie l'URL Stripe au front-end
         * qui redirige le navigateur.
         *
         * @since 3.8.2
         */
        /**
         * Masque le bandeau d'essai pour l'utilisateur courant tant que
         * `trial_ends_at` ne change pas. Clé stockée en user_meta.
         *
         * @since 3.10.3
         */
        public function ajax_trial_dismiss_banner()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('Accès refusé.', 'tricot')));
                return;
            }

            $key = isset($_POST['dismiss_key']) ? sanitize_text_field(wp_unslash($_POST['dismiss_key'])) : '';
            if (!$key) {
                wp_send_json_error(array('message' => __('Clé manquante.', 'tricot')));
                return;
            }

            update_user_meta(get_current_user_id(), 'tricot_trial_banner_dismissed_for', $key);
            wp_send_json_success();
        }

        /**
         * Exécute UN lot de « Force apply » du glossaire et renvoie l'état
         * d'avancement. Le JS de la page Glossaire enchaîne les appels tant
         * que `more_pending` est vrai, avec barre de progression — remplace
         * l'ancien parcours full-page-reload où l'admin devait recliquer le
         * bouton manuellement à chaque lot de 500.
         *
         * @since 3.7.0
         */
        public function ajax_glossary_force_apply()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('Accès refusé.', 'tricot')));
                return;
            }
            if (!$this->tricot->license->can('glossary')) {
                wp_send_json_error(array('message' => __('Accès refusé.', 'tricot')));
                return;
            }

            // Chain several chunks per request (time-budgeted) so the whole
            // glossary is applied in a single click on a typical site.
            $result = $this->tricot->glossary->force_apply_run(true);

            wp_send_json_success($result);
        }

        /**
         * Crée une session Stripe Checkout pour acheter un bundle de
         * crédits et renvoie l'URL de redirection au front-end.
         *
         * @since 3.12.0
         */
        public function ajax_buy_credits()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('Accès refusé.', 'tricot')));
                return;
            }

            $credits = isset($_POST['credits']) ? max(0, (int)$_POST['credits']) : 0;
            if (!$credits) {
                wp_send_json_error(array('message' => __('Bundle de crédits invalide.', 'tricot')));
                return;
            }

            $checkout_url = $this->tricot->api->request_credit_checkout($credits);
            if (!$checkout_url) {
                wp_send_json_error(array(
                    'message' => __('La session Stripe n\'a pas pu être créée. Veuillez réessayer.', 'tricot'),
                ));
                return;
            }

            wp_send_json_success(array('checkout_url' => $checkout_url));
        }

        public function ajax_trial_upgrade()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('Accès refusé.', 'tricot')));
                return;
            }

            $plan = isset($_POST['plan']) ? sanitize_key(wp_unslash($_POST['plan'])) : '';
            if (!in_array($plan, array('pro', 'premium'), true)) {
                wp_send_json_error(array('message' => __('Plan cible invalide.', 'tricot')));
                return;
            }

            $checkout_url = $this->tricot->api->request_trial_upgrade_checkout($plan);
            if (!$checkout_url) {
                wp_send_json_error(array(
                    'message' => __('La session Stripe n\'a pas pu être créée. Veuillez réessayer ou contactez-nous.', 'tricot'),
                ));
                return;
            }

            wp_send_json_success(array('checkout_url' => $checkout_url));
        }

        //TODO Revisé le code
        public function ajax_save_validation()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
            $validated = isset($_POST['validated']) ? intval($_POST['validated']) : 0;
            
            if (empty($id)) {
                wp_send_json_error('ID manquant');
                return;
            }
            
            $result = $this->update_validation_status($id, $validated);
            
            if ($result) {
                wp_send_json_success(array('message' => 'Statut de validation mis à jour avec succès'));
            } else {
                wp_send_json_error('Erreur lors de la mise à jour du statut');
            }
        }
        
        private function update_validation_status($id, $validated)
        {
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->update(
                $table,
                array('validated' => $validated),
                array('id' => $id),
                array('%d'),
                array('%s')
            );
            
            $this->tricot->api->send_translations([$id], false);
            
            if ($updated === false) {
                //  Tricot()->log('error', 'Mise à jour du statut de validation échouée',array('id' => $id, 'error' => $wpdb->last_error));
                return false;
            }
            
            return true;
        }
        
        public function ajax_load_translations()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            global $wpdb;
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            $tsources = $this->tricot->db->table_sources;
            
            $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $offset = ($page - 1) * $per_page;
            
            $order_by = isset($_POST['order_by']) ? sanitize_text_field(wp_unslash($_POST['order_by'])) : 'timestamp';
            $order_dir = isset($_POST['order_dir']) && $_POST['order_dir'] === 'asc' ? 'ASC' : 'DESC';
            
            $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
            $lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
            $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
            $validated = isset($_POST['validated']) ? intval($_POST['validated']) : -1;
            $source_url = isset($_POST['source_url']) ? sanitize_text_field(wp_unslash($_POST['source_url'])) : '';
            $translation_memory = isset($_POST['translation_memory']) ? sanitize_text_field(wp_unslash($_POST['translation_memory'])) : '';
            $query_filters = $this->build_validation_query_filters(array(
                'search' => $search,
                'lang' => $lang,
                'type' => $type,
                'validated' => $validated,
                'source_url' => $source_url,
                'translation_memory' => $translation_memory,
            ));
            $join = $query_filters['join'];
            $params = $query_filters['params'];
            $where = $query_filters['where'];
            $sources_ids = $query_filters['sources_ids'];
            $available_langs = $query_filters['available_langs'];
            
            
            // Display-order sort. The "Source" column header sends
            // data-column="postid": order by the page the string belongs to
            // (representative source_id), then by its position on that page —
            // un-located rows last. Any other value is a plain, whitelisted
            // translation column. The direction is folded into each expression
            // because `ORDER BY a, b DESC` would otherwise apply DESC to `b`
            // only. $order_dir is already ASC/DESC and the expression contains
            // only internal table names, never user input.
            if ($order_by === 'postid' || $order_by === 'position') {
                $loc = $this->tricot->db->table_locations;
                $order_sql = "COALESCE((SELECT l2.source_id FROM {$loc} l2 WHERE l2.translation_id = {$table}.id ORDER BY (l2.position IS NULL) ASC, l2.position ASC, l2.timestamp DESC LIMIT 1), 2147483647) {$order_dir}, "
                    . "COALESCE((SELECT MIN(l3.position) FROM {$loc} l3 WHERE l3.translation_id = {$table}.id), 2147483647) {$order_dir}";
            } else {
                $allowed_columns = array('original', 'translated', 'lang', 'timestamp', 'validated', 'type');
                if (!in_array($order_by, $allowed_columns)) {
                    $order_by = "timestamp";
                }
                $order_sql = "{$table}.{$order_by} {$order_dir}";
            }

            // phpcs:ignore
            $ids = $wpdb->get_col($wpdb->prepare("SELECT {$table}.id FROM {$table} {$join} WHERE {$where}  ORDER BY {$order_sql} LIMIT %d OFFSET %d", array_merge($params, array($per_page, $offset))));

            $updated = $this->tricot->api->send_translations($ids, false);

            // phpcs:ignore
            $translations = $wpdb->get_results($wpdb->prepare("SELECT {$table}.* FROM {$table} {$join} WHERE {$where} ORDER BY {$order_sql} LIMIT %d OFFSET %d", array_merge($params, array($per_page, $offset))), ARRAY_A);
            foreach ($translations as &$translation) {
                $translation['translated'] = stripcslashes($translation['translated']);
                $hints = $this->tricot->glossary->build_translation_hints($translation);
                $translation['glossary_matches'] = $hints['glossary_matches'];

                // Load fuzzy match (translation memory) data
                if (!empty($translation['fuzzy_match_id'])) {
                    // phpcs:ignore
                    $tm = $wpdb->get_row($wpdb->prepare(
                        "SELECT original, translated FROM {$table} WHERE id = %d",
                        $translation['fuzzy_match_id']
                    ), ARRAY_A);
                    if ($tm) {
                        $translation['tm_match'] = array(
                            'original' => stripcslashes($tm['original']),
                            'translated' => stripcslashes($tm['translated']),
                        );
                        $translation['tm_score'] = (int) $translation['fuzzy_match_score'];
                    }
                }
                
                // phpcs:ignore
                $locations = $wpdb->get_results($wpdb->prepare("SELECT {$tsources}.* FROM {$tsources}  INNER JOIN {$tlocations} ON {$tsources}.source_id = {$tlocations}.source_id WHERE translation_id = %d ORDER BY {$tlocations}.timestamp DESC", array($translation["id"])), ARRAY_A);
                if ($locations) {
                    $i = 0;
                    $location_count = 0;
                    foreach ($locations as &$location) {
                        if ($location['element'] === 'post' && $this->tricot->is_source_post_type_excluded($location['type'])) {
                            continue;
                        }

                        $i++;
                        $location_count++;
                        $url = $this->tricot->urls->get_source_url_ori($location['source_id']);
                        if ($i == 1 || ($sources_ids && in_array($location['source_id'], $sources_ids))) {
                            if ($url == "404") {
                                $translation['source_url'] = "#";
                                $translation['source_url_display'] = "404";
                            } else {
                                $translation['source_url'] = $url ? $url : "#";
                                $translation['source_url_display'] = wp_make_link_relative($url);
                            }
                        }
                        $translation['sources'][] = array("url" => $url, "display" => wp_make_link_relative($url), "timestamp" => $location["timestamp"]);
                        //TODO retourné le reste de la liste
                    }
                    $translation['locations'] = $location_count;
                }
            }
            
            // phpcs:ignore
            $total_items = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} {$join} WHERE {$where}", $params));
            $stats = array();
            $auto = $this->tricot->license->can("auto");
            if ($auto) {
                $stats_query_filters = $this->build_validation_query_filters();
                $stats_where = $stats_query_filters['where'];
                $stats_params = $stats_query_filters['params'];
                $stats_join = $stats_query_filters['join'];

                // phpcs:ignore
                $stats = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) as total_strings, SUM(IF(validated = 1 OR validated = 3 OR validated = 4, 1, 0)) as validated_count, SUM(IF(validated = 0 OR validated IS NULL, 1, 0)) as to_validate, SUM(LENGTH(translated) - LENGTH(REPLACE(translated, ' ', '')) + 1) as translated_words FROM {$table} {$stats_join} WHERE {$stats_where}", $stats_params), ARRAY_A);
                
                
                // phpcs:ignore
                $stats_original_words = $wpdb->get_var($wpdb->prepare("SELECT SUM(LENGTH(original) - LENGTH(REPLACE(original, ' ', '')) + 1) as original_words  FROM {$table} {$stats_join} WHERE {$stats_where} AND {$table}.id in (select min(id) FROM {$table} GROUP BY hash )", $stats_params));
                if ($stats_original_words) {
                    $stats["original_words"] = $stats_original_words;
                }
                
                $stats["total_pages"] = count($this->get_grouped_source_url_entries($available_langs));
                $stats['validated_percentage'] = 0;
                if ($stats['total_strings'] > 0) {
                    $stats['validated_percentage'] = round(($stats['validated_count'] / $stats['total_strings']) * 100);
                }
            }
            $stats = array_merge(
                array(
                    'total_strings' => 0,
                    'total_pages' => 0,
                    'validated_count' => 0,
                    'to_validate' => 0,
                    'original_words' => 0,
                    'translated_words' => 0,
                    'validated_percentage' => 50,
                ),
                $stats ? $stats : array()
            );
            
            
            $credits = $this->tricot->license->get_credits();
            $available_langs_ui = $available_langs;
            $excluded_language_families = array_filter(array_unique(array(
                $this->get_language_family_code($this->tricot->default_language),
                $this->get_language_family_code($this->tricot->current_language),
            )));

            if (!empty($excluded_language_families)) {
                foreach ($available_langs_ui as $lang_key => $lang_data) {
                    $family_code = $this->get_language_family_code($lang_key, is_array($lang_data) ? $lang_data : array());
                    if ($family_code && in_array($family_code, $excluded_language_families, true)) {
                        unset($available_langs_ui[$lang_key]);
                    }
                }
            }
            
            wp_send_json_success(array(
                'synch' => date_i18n("Y-m-d H:i:s"),
                'translations' => $translations,
                'total_items' => $total_items,
                'total_pages' => ceil($total_items / $per_page),
                'available_langs' => $available_langs_ui,
                'order_by' => $order_by,
                'order_dir' => $order_dir,
                'credits' => $credits,
                'stats' => $stats,
            ));
        }
        
        public function ajax_load_translations_links()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            
            $active_langs = $this->tricot->langues_actives();
            
            unset($active_langs[$this->tricot->default_language]);
            
            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            $tsources = $this->tricot->db->table_sources;
            
            $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $offset = ($page - 1) * $per_page;
            
            //$order_by = isset($_POST['order_by']) ? sanitize_text_field(wp_unslash($_POST['order_by'])) : 'timestamp';
            $order_dir = isset($_POST['order_dir']) && $_POST['order_dir'] === 'asc' ? 'ASC' : 'DESC';
            
            $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
            $lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
            $source_url = isset($_POST['source_url']) ? sanitize_text_field(wp_unslash($_POST['source_url'])) : '';
            $join = '';
            $params = array();
            
            $where = "type = %s";
            $params[] = "link";
            
            
            if (!empty($search)) {
                $where .= " AND (original LIKE %s OR translated LIKE %s)";
                $params[] = '%' . $wpdb->esc_like($search) . '%';
                $params[] = '%' . $wpdb->esc_like($search) . '%';
            }
            
            if (!empty($lang)) {
                $where .= " AND lang = %s";
                $params[] = $lang;
            }
            
            
            $sources_ids = [];
            if (!empty($source_url)) {
                if ($source_url === 'no_source') {
                    $where .= " AND id NOT IN (SELECT translation_id from {$tlocations} )";
                } else {
                    $sources_lang = explode("|", $source_url);
                    if ($sources_lang) {
                        $where_source = "";
                        foreach ($sources_lang as $source_lang) {
                            list($slang, $source_id) = explode(":", $source_lang);
                            if (empty($lang) || $slang == $lang) {
                                if ($where_source) {
                                    $where_source .= " OR ";
                                }
                                $where_source .= "source_id = %d";
                                $params[] = intval($source_id);
                                $sources_ids[] = intval($source_id);
                            }
                            
                        }
                        if ($where_source) {
                            $join = "INNER JOIN {$tlocations} ON {$table}.id = {$tlocations}.translation_id";
                            $where .= " AND (" . $where_source . ")";
                        }
                    }
                    
                }
            }
            
            
            $order_by = "{$table}.timestamp";
            
            $translations = [];
            
            // phpcs:ignore
            $translations_search = $wpdb->get_col($wpdb->prepare("SELECT hash FROM {$table} {$join} WHERE {$where} GROUP BY hash ORDER BY {$order_by} {$order_dir} LIMIT %d OFFSET %d", array_merge($params, array($per_page, $offset))));
            foreach ($translations_search as $hash) {
                
                $sources_added = [];
                
                // phpcs:ignore
                $translation_langs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE hash = %s ", $hash), ARRAY_A);
                foreach ($translation_langs as $translation) {
                    if (!isset($translations[$hash])) {
                        $translations[$hash] = array("hash"=>$hash, "original" => $translation["original"]);
                        foreach ($active_langs as $lang => $langue) {
                            if ($translation) {
                                $translations[$hash][$lang . "-translated"] = "";
                                $translations[$hash][$lang . "-id"] = "";
                            }
                        }
                    }
                    $translations[$hash][$translation["lang"] . "-translated"] = $translation["translated"];
                    $translations[$hash][$translation["lang"] . "-id"] = $translation["id"];
                    $translations[$hash]["sourceid"] = $translation["id"];
                    
                    
                    // phpcs:ignore
                    $locations = $wpdb->get_results($wpdb->prepare("SELECT {$tsources}.* FROM {$tsources} INNER JOIN {$tlocations} ON {$tsources}.source_id = {$tlocations}.source_id WHERE translation_id = %d ORDER BY {$tlocations}.timestamp DESC", array($translation["id"])), ARRAY_A);
                    if ($locations) {
                        $i = 0;
                        foreach ($locations as &$location) {
                            if ($location['element'] === 'post' && $this->tricot->is_source_post_type_excluded($location['type'])) {
                                continue;
                            }
                            
                            $url = $this->tricot->urls->get_source_url_ori($location['source_id']);
                            
                            if (isset($sources_added[wp_make_link_relative($url)])) {
                                if ($sources_added[wp_make_link_relative($url)]["timestamp"] > $location["timestamp"]) {
                                    $sources_added[wp_make_link_relative($url)]["timestamp"] = $location["timestamp"];
                                }
                                $sources_added[wp_make_link_relative($url)]["source_id"][] = $location['source_id'];
                                
                            } else {
                                $sources_added[wp_make_link_relative($url)] = array("source_id" => [$location['source_id']], "url" => $url, "display" => wp_make_link_relative($url), "timestamp" => $location["timestamp"]);
                            }
                        }
                        
                    }
                }
                
                uasort($sources_added, function ($a, $b) {
                    if ($a["timestamp"] == $b["timestamp"]) {
                        return 0;
                    }
                    return ($a["timestamp"] > $b["timestamp"]) ? -1 : 1;
                });
                
                $translations[$hash]['sources'] = [];
                $i = 0;
                foreach ($sources_added as $url => $source) {
                    $translations[$hash]['sources'][] = $source;
                    $i++;
                    if ($i == 1 || ($sources_ids && in_array($source['source_id'], $sources_ids))) {
                        if ($url == "404") {
                            $translations[$hash]['source_url'] = "#";
                            $translations[$hash]['source_url_display'] = "404";
                            $translations[$hash]["timestamp"] = $source["timestamp"];
                        } else {
                            $translations[$hash]['source_url'] = $url ? $url : "#";
                            $translations[$hash]['source_url_display'] = wp_make_link_relative($url);
                            $translations[$hash]["timestamp"] = $source["timestamp"];
                        }
                    }
                }
                $translations[$hash]['locations'] = count($sources_added);
                
                
            }
            
            $translations = array_values($translations);
            
            
            // phpcs:ignore
            $total_items = count($wpdb->get_col($wpdb->prepare("SELECT count(*) FROM {$table}  {$join} WHERE {$where} GROUP BY hash ", $params)));
            
            wp_send_json_success(array(
                'translations' => $translations,
                'total_items' => $total_items,
                'total_pages' => ceil($total_items / $per_page),
                'available_langs' => $active_langs,
                'order_by' => $order_by,
                'order_dir' => $order_dir,
            ));
        }
        
        public function ajax_add_translation_link()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            
            $value = '';
            if (isset($_POST['value'])) {
                $raw_value = wp_unslash($_POST['value']);
                $value = $this->sanitize_translation_value($raw_value, 'translated', 'link');
            }
            
            $updated = true;
            $active_langs = $this->tricot->langues_actives();
            unset($active_langs[$this->tricot->default_language]);
            foreach ($active_langs as $lang => $langue) {
                $this->tricot->current_language = $lang;
                $this->tricot->translate->string_translate($value, "link", false);
            }
            
            if ($updated !== false) {
                wp_send_json_success(array('message' => 'Traduction mise à jour avec succès'));
            } else {
                
                wp_send_json_error('Erreur lors de la mise à jour');
            }
        }
        
        public function ajax_new_translation_link()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            
            $value = '';
            if (isset($_POST['value'])) {
                $raw_value = wp_unslash($_POST['value']);
                $value = $this->sanitize_translation_value($raw_value, 'translated', 'link');
            }
            $original = isset($_POST['original']) ? sanitize_textarea_field(wp_unslash($_POST['original'])) : '';
            $lang = isset($_POST['lang']) ? sanitize_textarea_field(wp_unslash($_POST['lang'])) : '';
            
            $updated = true;
            
            $this->tricot->current_language = $lang;
            $string_translate = $this->tricot->translate->string_translate($original, "link", false);
            
            // phpcs:ignore
            $updated = $wpdb->update(
                $table,
                array("translated" => $value),
                array('hash' => $string_translate["hash"], "lang" => $lang),
                array('%s'),
                array('%s', '%s')
            );
            
            if ($updated !== false) {
                wp_send_json_success(array('message' => 'Traduction mise à jour avec succès'));
            } else {
                
                wp_send_json_error('Erreur lors de la mise à jour');
            }
        }

        public function ajax_load_translations_medias()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            
            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            $tsources = $this->tricot->db->table_sources;
            
            $active_langs = $this->tricot->langues_actives();
            unset($active_langs[$this->tricot->default_language]);
            
            $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $offset = ($page - 1) * $per_page;
            
            $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
            $lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
            $source_url = isset($_POST['source_url']) ? sanitize_text_field(wp_unslash($_POST['source_url'])) : '';
            $media_type = isset($_POST['media_type']) ? sanitize_key(wp_unslash($_POST['media_type'])) : 'image';

            // Filter by media type. 'image' (default, existing behaviour),
            // 'pdf', or 'all' (images + PDF).
            switch ($media_type) {
                case 'pdf':
                    $post_mime_type = array('application/pdf');
                    break;
                case 'all':
                case '':
                    $post_mime_type = array('image', 'application/pdf');
                    break;
                case 'image':
                default:
                    $media_type = 'image';
                    $post_mime_type = array('image');
                    break;
            }

            $query_images_args = array(
                'post_type' => 'attachment',
                'post_mime_type' => $post_mime_type,
                'post_status' => 'inherit',
                'posts_per_page' => $per_page,
                'paged' => $page,
                'orderby' => "date",
                'order' => "DESC",
                // phpcs:ignore
                'meta_query' => array(
                    'relation' => 'OR',
                    array(
                        'key' => '_elementor_is_screenshot',
                        'value' => false
                    ),
                    array(
                        'key' => '_elementor_is_screenshot',
                        'compare' => "NOT EXISTS"
                    )
                )
            );
            
            // Text search that also matches the real file name (many uploads
            // keep their filename but get a different post title, so the
            // default WP_Query `s` — post_title only — misses them). We match
            // the attachment title OR its `_wp_attached_file` path.
            $search_clauses = null;
            if (!empty($search)) {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $search_clauses = function ($clauses) use ($wpdb, $like) {
                    $clauses['join']    .= " LEFT JOIN {$wpdb->postmeta} tricot_af ON tricot_af.post_id = {$wpdb->posts}.ID AND tricot_af.meta_key = '_wp_attached_file' ";
                    $clauses['where']   .= $wpdb->prepare(" AND ( {$wpdb->posts}.post_title LIKE %s OR tricot_af.meta_value LIKE %s ) ", $like, $like);
                    $clauses['groupby']  = "{$wpdb->posts}.ID";
                    return $clauses;
                };
                add_filter('posts_clauses', $search_clauses);
            }

            $translations = [];

            $query_images = new WP_Query($query_images_args);

            if ($search_clauses) {
                remove_filter('posts_clauses', $search_clauses);
            }
            foreach ($query_images->posts as $image_info) {
                $image = wp_get_attachment_url($image_info->ID);
                // wp_get_attachment_image_src() returns false for non-image
                // attachments (e.g. PDFs without a generated preview) — guard
                // the offset access (PHP 8 warning) and let the UI fall back to
                // a type icon.
                $image_thumbnail = wp_get_attachment_image_src($image_info->ID, "thumbnail");
                $mime = (string) get_post_mime_type($image_info->ID);
                $translations[$image_info->ID]["hash"] = $image_info->ID;
                $translations[$image_info->ID]["date"] = $image_info->post_date;
                $translations[$image_info->ID]["original"] = basename($image);
                $translations[$image_info->ID]["original_thumbnail_url"] = is_array($image_thumbnail) ? $image_thumbnail[0] : '';
                $translations[$image_info->ID]["original_image_url"] = $image;
                $translations[$image_info->ID]["src"] = $image;
                $translations[$image_info->ID]["mime_type"] = $mime;
                $translations[$image_info->ID]["is_image"] = (strpos($mime, 'image/') === 0) ? 1 : 0;
                $translations[$image_info->ID]["info"] = $image_info;

                foreach ($active_langs as $lang => $langue) {
                    $translations[$image_info->ID][$lang . "-translated"] = "";
                    $translations[$image_info->ID][$lang . "-id"] = "";
                    $translations[$image_info->ID][$lang . "_translated_url"] = "";
                    $translations[$image_info->ID][$lang . "_translated_thumbnail_url"] = "";

                    // phpcs:ignore
                    $translation_lang = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE original = %s AND lang = %s AND type = 'media'", $image_info->ID, $lang), ARRAY_A);
                    if ($translation_lang !== null) {
                        $translations[$image_info->ID][$lang . "-translated"] = $translation_lang["translated"];
                        $translations[$image_info->ID][$lang . "-id"] = $translation_lang["id"];
                        if ($translation_lang["translated"]) {
                            if ($translation_image = wp_get_attachment_url($translation_lang["translated"])) {
                                $translations[$image_info->ID][$lang . "_translated_url"] = $translation_image;
                            }

                            if ($translation_thumbnail = wp_get_attachment_image_src($translation_lang["translated"], "thumbnail")) {
                                $translations[$image_info->ID][$lang . "_translated_thumbnail_url"] = $translation_thumbnail[0];
                            }
                        }
                    }
                }
            }

            $translations = array_values($translations);
            
            uasort($translations, function ($a, $b) {
                if ($a["date"] == $b["date"]) {
                    return 0;
                }
                return ($a["date"] > $b["date"]) ? -1 : 1;
            });
            
            $total_items = $query_images->found_posts;
            
            wp_send_json_success(array(
                'translations' => $translations,
                'total_items' => $total_items,
                'total_pages' => ceil($total_items / $per_page),
                'available_langs' => $active_langs,
            ));
        }
        
        
        public function ajax_bulk_action()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            $action = isset($_POST['bulk_action']) ? sanitize_text_field(wp_unslash($_POST['bulk_action'])) : '';
            $ids = isset($_POST['ids']) ? array_map('sanitize_text_field', wp_unslash($_POST['ids'])) : array();
            $synch = isset($_POST['synch']) ? date_i18n("Y-m-d H:i:s", sanitize_text_field(wp_unslash($_POST['synch']))) : null;
            
            if (empty($ids) || empty($action)) {
                wp_send_json_error('Paramètres manquants');
            }
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            $success = 0;
            
            // phpcs:ignore
            $wpdb->query('START TRANSACTION');
            
            try {
                switch ($action) {
                    case 'validate':
                        foreach ($ids as $id) {
                            
                            // phpcs:ignore
                            $updated = $wpdb->update(
                                $table,
                                array('validated' => 1),
                                array('id' => $id),
                                array('%d'),
                                array('%s')
                            );
                            
                            if ($updated !== false) {
                                $success++;
                            }
                        }
                        
                        $this->tricot->api->send_translations($ids, false, $synch);
                        break;
                    
                    case 'invalidate':
                        foreach ($ids as $id) {
                            
                            // phpcs:ignore
                            $updated = $wpdb->update(
                                $table,
                                array('validated' => 0),
                                array('id' => $id),
                                array('%d'),
                                array('%s')
                            );
                            
                            if ($updated !== false) {
                                $success++;
                            }
                        }
                        
                        $this->tricot->api->send_translations($ids, false, $synch);
                        break;
                    
                    case 'delete':
                        $this->tricot->api->delete_translations($ids, "id");
                        foreach ($ids as $id) {
                            // phpcs:ignore
                            $deleted = $wpdb->delete($table, array('id' => $id), array('%s'));
                            // phpcs:ignore
                            $wpdb->delete($tlocations, array('translation_id' => $id), array('%d'));
                        }
                        break;
                    case 'delete-hash':
                        
                        $this->tricot->api->delete_translations($ids, "hash");
                        foreach ($ids as $id) {
                            // phpcs:ignore
                            $deleted = $wpdb->delete($table, array('hash' => $id), array('%s'));
                        }
                        break;
                }
                
                // phpcs:ignore
                $wpdb->query('COMMIT');
                
                wp_send_json_success(array(
                    /* translators: %d: number of success */
                    'message' => sprintf(__('%d of translations successfully processed', 'tricot'), $success),
                    'count' => $success
                ));
                
            } catch (Exception $e) {
                // phpcs:ignore
                $wpdb->query('ROLLBACK');
                
                wp_send_json_error('Erreur lors du traitement: ' . $e->getMessage());
            }
        }
        
        public function ajax_update_translation()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            
            $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
            $field = isset($_POST['field']) ? sanitize_text_field(wp_unslash($_POST['field'])) : '';
            $value = '';
            $translation_type = '';
            if (!empty($id)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $translation_type = (string) $wpdb->get_var($wpdb->prepare("SELECT type FROM {$table} WHERE id = %s", array($id)));
            }
            if (isset($_POST['value'])) {
                $raw_value = wp_unslash($_POST['value']);
                $value = $this->sanitize_translation_value($raw_value, $field, $translation_type);
            }
            $synch = isset($_POST['synch']) ? date_i18n("Y-m-d H:i:s", sanitize_text_field(wp_unslash($_POST['synch']))) : null;
            $validated = isset($_POST['validated']) ? ((!$_POST['validated'] || $_POST['validated'] === "false") ? false : true) : null;
            
            if (!empty($id)) {
                if (empty($field)) {
                    wp_send_json_error('Paramètres manquants');
                }
                
                $allowed_fields = array('translated', 'type');
                if (!in_array($field, $allowed_fields)) {
                    wp_send_json_error('Champ non autorisé');
                }
                
                // phpcs:ignore
                $updated = $wpdb->update(
                    $table,
                    array($field => $value),
                    array('id' => $id),
                    array('%s'),
                    array('%s')
                );
                if ($validated !== null) {
                    $wpdb->update(
                        $table,
                        array("validated" => $validated),
                        array('id' => $id),
                        array('%d'),
                        array('%s')
                    );
                }

                // Preview mode: a manual edit of the translated text takes ownership
                // of the row — the user's human work should survive a trial expiration
                // purge. Clear the trial flag so the purge skips this row.
                if ($field === "translated" && !empty($value)) {
                    // phpcs:ignore
                    $wpdb->update(
                        $table,
                        array('trial_flagged' => 0),
                        array('id' => $id),
                        array('%d'),
                        array('%s')
                    );
                }

                if ($translation_type !== 'link') {
                    if ($field == "translated" && empty($value)) {
                        $this->tricot->api->delete_translations([$id], "id");

                    } else {
                        $this->tricot->api->send_translations([$id], false, $synch);
                    }
                }
                
            } else {
                
                $type = isset($_POST['type']) ? sanitize_textarea_field(wp_unslash($_POST['type'])) : '';
                $lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
                if ($type == "medias") {

                    $original = isset($_POST['original']) ? sanitize_text_field(wp_unslash($_POST['original'])) : '';
                    if (empty($original) || empty($lang)) {
                        wp_send_json_error('Paramètres manquants');
                    }
                    $image = wp_get_attachment_url($original);
                    if (empty($image)) {
                        wp_send_json_error('Image non trouvé');
                    }

                    $hash = $this->tricot->translate->hash( $image);
                    // phpcs:ignore
                    $updated = $wpdb->insert($table, array("hash" => $hash, "lang" => $lang, "original" => $original, "translated" => $value, "type" => "media"), array("%s", "%s", "%s", "%s", "%s"));

                    $id = $wpdb->insert_id;

                    // Sync de la nouvelle row vers l'app : sans cet appel,
                    // la valeur saisie par l'admin reste invisible côté
                    // serveur — la prochaine requête de retraduction du
                    // même hash retomberait sur DeepL au lieu de réutiliser
                    // la valeur manuelle. `auto=false` parce que la
                    // traduction est fournie par l'admin, on ne demande
                    // pas une nouvelle passe DeepL.
                    if ($id && !empty($value)) {
                        $this->tricot->api->send_translations([$id], false, $synch);
                    }
                } elseif ($type == "media-meta") {
                    $attachment_id = isset($_POST['attachment_id']) ? absint(wp_unslash($_POST['attachment_id'])) : 0;
                    $media_field = isset($_POST['media_field']) ? sanitize_key(wp_unslash($_POST['media_field'])) : '';
                    $original = isset($_POST['original']) ? sanitize_textarea_field(wp_unslash($_POST['original'])) : '';

                    if (!$attachment_id || empty($lang) || !in_array($media_field, $this->get_media_meta_fields(), true) || trim($original) === '') {
                        wp_send_json_error('Paramètres manquants');
                    }

                    $id = $this->tricot->translate->save_media_meta_translation($attachment_id, $media_field, $lang, $original, $value);
                    $updated = $id ? true : false;
                    if ($updated) {
                        if (empty($value)) {
                            $this->tricot->api->delete_translations([$id], "id");
                        } else {
                            $this->tricot->api->send_translations([$id], false, $synch);
                        }
                    }
                } else {
                    
                    $source_id = isset($_POST['sourceid']) ? sanitize_text_field(wp_unslash($_POST['sourceid'])) : '';
                    if (empty($source_id) || empty($lang)) {
                        wp_send_json_error('Paramètres manquants');
                    }
                    // phpcs:ignore
                    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %s ", [$source_id]));
                    if ($row !== null) {
                        // phpcs:ignore
                        $updated = $wpdb->insert($table, array("hash" => $row->hash, "lang" => $lang, "original" => $row->original, "translated" => $value, "type" => $row->type), array("%s", "%s", "%s", "%s", "%s"));
                        $id = $wpdb->insert_id;

                        // Les liens restent manuels/locaux : aucune demande
                        // auto à l'App. Les autres types gardent le flux de
                        // synchronisation existant.
                        if ($id && $row->type !== 'link') {
                            $this->tricot->api->send_translations(
                                [$id],
                                empty($value),
                                $synch
                            );
                        }
                    } else {
                        wp_send_json_error('Source non trouvé');
                    }
                }
            }
            
            
            if ($updated !== false) {
                /**
                 * Fires after a translation has been successfully saved.
                 *
                 * Used by cache-integration modules (Tricot_Cache) to purge
                 * external page caches (WP Rocket, W3TC, LiteSpeed…) so
                 * visitors see the new translation without waiting for TTL
                 * expiration.
                 *
                 * @since 3.15.0
                 * @param int|string $id        Translation row ID.
                 * @param string     $field     Field that was updated (usually `translated`).
                 * @param string     $value     New value.
                 */
                do_action('tricot_translation_saved', $id, $field, $value);
                wp_send_json_success(array('message' => 'Traduction mise à jour avec succès', "sourceid" => $id));
            } else {

                wp_send_json_error('Erreur lors de la mise à jour');
            }
        }

        public function ajax_delete_translation()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            $tlocations = $this->tricot->db->table_locations;
            
            $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
            $hash = isset($_POST['hash']) ? sanitize_text_field(wp_unslash($_POST['hash'])) : '';
            
            if (empty($id) && empty($hash)) {
                wp_send_json_error('ID manquant');
            }
            if ($id) {
                
                $this->tricot->api->delete_translations([$id], "id");
                // phpcs:ignore
                $deleted = $wpdb->delete($table, array('id' => $id), array('%d'));
                // phpcs:ignore
                $wpdb->delete($tlocations, array('translation_id' => $id), array('%d'));
            } elseif ($hash) {
                $this->tricot->api->delete_translations([$hash], "hash");
                // phpcs:ignore
                $deleted = $wpdb->delete($table, array('hash' => $hash), array('%s'));
            }
            
            if ($deleted) {
                wp_send_json_success(array('message' => 'Traduction supprimée avec succès'));
            } else {
                // Tricot()->log('error', 'Erreur suppression traduction',
                //    array('id' => $id, 'error' => $wpdb->last_error));
                
                wp_send_json_error('Erreur lors de la suppression');
            }
        }
        
        public function ajax_get_source_urls()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }

            $source_urls = array();
            
            $source_urls[] = array(
                'id' => 'no_source',
                'url' => __('Orphan text', 'tricot')
            );
            
            $source_langs = $this->get_grouped_source_url_entries();
            if ($source_langs) {
                foreach ($source_langs as $url => $source) {
                    $ids = [];
                    if ($source['lang']) {
                        foreach ($source['lang'] as $lang => $id) {
                            $ids[] = $lang . ":" . $id;
                        }
                    }
                    
                    $source_urls[] = array(
                        'id' => implode("|", $ids),
                        'url' => $url,
                        'type' => $source["type"],
                    );
                }
            }
            
            wp_send_json_success($source_urls);
            
        }
        
        
        /**
         * Traite la requête AJAX pour l'indexation du site
         */
        public
        function ajax_crawl_site()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            $action = isset($_POST['crawl_action']) ? sanitize_text_field(wp_unslash($_POST['crawl_action'])) : '';
            
            switch ($action) {
                // Dans class-indexation.php, méthode ajax_crawl_site(), cas 'start':
                
                case 'start':
                    // Récupérer les options
                    $crawl_posts = array();
                    //check for sanitize_text_field the array
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    if ((isset($_POST['crawlPostType']) && $_POST['crawlPostType'])) {
                        // LOOP for sanitize_text_field the array
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        foreach ($_POST['crawlPostType'] as $posttype) {
                            $crawl_posts[] = sanitize_text_field(wp_unslash($posttype));
                        }
                    }
                    
                    // phpcs:ignore
                    $crawl_seo = (isset($_POST['crawlSeo']) && $_POST['crawlSeo']);
                    
                    $langues_actives = $this->tricot->langues_actives();
                    // Récupérer les langues sélectionnées
                    $languages = array();
                    //check for sanitize_text_field the array
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    if (isset($_POST['crawlLang']) && $_POST['crawlLang']) {
                        //LOOP for sanitize_text_field the array
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        foreach ($_POST['crawlLang'] as $lang) {
                            if (isset($langues_actives[$lang])) {
                                $languages[] = sanitize_text_field(wp_unslash($lang));
                            }
                        }
                    }
                    
                    if (empty($languages)) {
                        wp_send_json_error('Veuillez sélectionner au moins une langue.');
                    }
                    
                    // Récupérer la liste des URLs à parcourir
                    $urls = $this->tricot->urls->get_site_urls($crawl_posts, $languages);
                    
                    if (empty($urls)) {
                        wp_send_json_error('Aucune URL à parcourir. Veuillez sélectionner au moins un type de contenu.');
                    }
                    
                    // Stocker la liste des URLs dans une option temporaire
                    update_option('tricot_crawler_urls', $urls, false);
                    update_option('tricot_crawler_current', 0, false);
                    update_option('tricot_crawler_total', count($urls), false);
                    update_option('tricot_crawler_running', true, false);
                    update_option('tricot_crawler_seo', $crawl_seo, false);
                    
                    // On ne réinitialise pas, on garde les données existantes
                    // Les nouvelles entrées ou mises à jour seront ajoutées pendant l'analyse
                    
                    wp_send_json_success(array(
                        'total' => count($urls),
                        'message' => 'Analyse démarrée'
                    ));
                    break;
                
                case 'status':
                    $urls = get_option('tricot_crawler_urls', array());
                    $current = get_option('tricot_crawler_current', 0);
                    $total = get_option('tricot_crawler_total', 0);
                    $running = get_option('tricot_crawler_running', false);
                    
                    
                    if (!$running) {
                        wp_send_json_success(array(
                            'running' => false,
                            'current' => $current,
                            'total' => $total,
                            'percent' => $total > 0 ? round(($current / $total) * 100) : 0,
                            'message' => 'Analyse arrêtée'
                        ));
                        break;
                    }
                    
                    if ($current >= $total) {
                        update_option('tricot_crawler_running', false);
                        wp_send_json_success(array(
                            'running' => false,
                            'current' => $current,
                            'total' => $total,
                            'percent' => 100,
                            'message' => 'Analyse terminée'
                        ));
                        break;
                    }
                    
                    // Récupérer l'URL suivante
                    $url_data = $urls[$current];
                    
                    if (empty($url_data)) {
                        wp_send_json_error('URL invalide');
                        break;
                    }
                    
                    // Extraire les informations de l'URL
                    
                    $source_id = is_array($url_data) ? $url_data['source_id'] : $url_data;
                    
                    $result = $this->tricot->urls->indexation_source($source_id);
                    
                    
                    $message = '';
                    $success = false;
                    $url = is_array($url_data) && isset($url_data['url']) ? $url_data['url'] : '';
                    $language = is_array($url_data) && isset($url_data['language']) ? $url_data['language'] : '';
                    $translation_status = [];
                    
                    if (!$result) {
                        // Le JS affiche en erreur les messages commençant par « Erreur ».
                        $message = 'Erreur : ' . ($this->tricot->urls->last_indexation_error ?: sprintf('source %d', (int) $source_id));
                        //$message = 'Erreur: ' . $response->get_error_message();
                        
                        // Enregistrer l'erreur dans le statut
                        /*
                        $translation_status[$result["url"] . '|' . $result[""]] = array(
                            'url' => $url,
                            'language' => $language,
                            'type' => $post_type,
                            'post_id' => $post_id,
                            'status' => 'error',
                            'percentage' => 0,
                            'translated_strings' => 0,
                            'total_strings' => 0,
                            'error_message' => $response->get_error_message(),
                            'last_check' => current_time('mysql')
                        );*/
                    } else {
                        $url = $result["url"];
                        $language = $result["language"];
                        $analysis_result = array(); //$this->tricot->dom->process_html($body, "stats");
                        $analysis_result['url'] = $result["url"];
                        $analysis_result['language'] = $result["language"];
                        $analysis_result['type'] = $result["type"];
                        $analysis_result['post_id'] = $result["post_id"];
                        $success = true;
                        
                        $analysis_result['status'] = isset($result['status']) ? $result['status'] : 'complete';
                        if ($analysis_result['status'] === 'timeout') {
                            $message = __('Page still processing, remaining strings will be translated in the background.', 'tricot');
                        } else {
                            $message = '';
                        }
                        
                        // Enregistrer l'analyse dans le statut
                        $translation_status[$result["url"] . '|' . $result["language"]] = $analysis_result;
                        
                    }
                    
                    
                    // Mettre à jour la progression
                    update_option('tricot_crawler_current', $current + 1);
                    
                    wp_send_json_success(array(
                        'running' => true,
                        'current' => $current + 1,
                        'total' => $total,
                        'percent' => $total > 0 ? round((($current + 1) / $total) * 100) : 0,
                        'url' => $url,
                        'language' => $language,
                        'message' => $message,
                        'success' => $success
                    ));
                    break;
                
                case 'stop':
                    update_option('tricot_crawler_running', false);
                    wp_send_json_success(array(
                        'message' => 'Analyse arrêtée'
                    ));
                    break;
                
                case 'get_status':
                    global $wpdb;

                    $posttypes = array('post', 'page');
                    $custom_post_types = get_post_types(array(
                        'public' => true,
                        '_builtin' => false
                    ), 'names');

                    foreach ($this->tricot->ui_excluded_post_types() as $excluded) {
                        unset($custom_post_types[$excluded]);
                    }

                    $posttypes = array_merge($posttypes, $custom_post_types);
                    if ($this->tricot->media_library && $this->tricot->media_library->is_media_meta_enabled()) {
                        $posttypes[] = 'attachment';
                    }
                    
                    $where_posttypes = implode(",", array_fill(0, count($posttypes), '%s'));
                    $params = $posttypes;
                    $where = "type in({$where_posttypes})";
                    
                    $available_langs = $this->tricot->langues_actives();
                    if ($available_langs) {
                        $where_lang = "";
                        foreach ($available_langs as $lang => $langue) {
                            if ($lang != $this->tricot->current_language) {
                                if ($where_lang) {
                                    $where_lang .= " OR ";
                                }
                                $where_lang .= "lang = %s";
                                $params[] = $lang;
                            }
                        }
                        $where .= " AND (" . $where_lang . ")";
                    }
                    
                    // phpcs:ignore
                    $sources = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_sources} WHERE {$where}", $params), ARRAY_A);
                    
                    
                    // Filtrage
                    $filter_status = isset($_POST['filter_status']) ? sanitize_text_field(wp_unslash($_POST['filter_status'])) : 'all';
                    $filter_language = isset($_POST['filter_language']) ? sanitize_text_field(wp_unslash($_POST['filter_language'])) : 'all';
                    $filter_type = isset($_POST['filter_type']) ? sanitize_text_field(wp_unslash($_POST['filter_type'])) : 'all';
                    $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
                    
                    $filtered_status = array();
                    
                    foreach ($sources as $source) {
                        if ($source['url'] = $this->tricot->urls->get_source_url($source["source_id"])) {
                            //TODO GET status
                            $source['status'] = 'complete';
                            //TODO GET total_strings
                            $source['total_strings'] = 0;
                            //TODO GET validated_strings
                            $source['total_strings'] = 0;
                            //TODO GET percentage
                            $source['percentage'] = 0;
                            
                            // Filtre statut
                            if ($filter_status !== 'all') {
                                if ($filter_status === 'complete' && $source['status'] !== 'complete') continue;
                                if ($filter_status === 'incomplete' && $source['status'] === 'complete') continue;
                            }
                            
                            // Filtre langue
                            if ($filter_language !== 'all' && $source['lang'] !== $filter_language) continue;
                            
                            // Filtre type
                            if ($filter_type !== 'all') {
                                if ($filter_type === 'custom') {
                                    if ($source['type'] === 'post' || $source['type'] === 'page') continue;
                                } else {
                                    if ($source['type'] !== $filter_type) continue;
                                }
                            }
                            
                            // Recherche
                            if (!empty($search) && stripos($source['url'], $search) === false) continue;
                            
                            $filtered_status[] = $source;
                        }
                    }
                    
                    // Calcul des statistiques
                    $total_pages = count($sources);
                    $complete_pages = count(array_filter($sources, function ($source) {
                        return isset($source['status']) && $source['status'] === 'complete';
                    }));
                    $incomplete_pages = $total_pages - $complete_pages;
                    $completion_rate = $total_pages > 0 ? round(($complete_pages / $total_pages) * 100) : 0;
                    
                    // Calculer le nombre total de chaînes et de chaînes validées
                    $total_strings = 0;
                    $total_validated_strings = 0;
                    
                    foreach ($sources as $source) {
                        if (isset($source['total_strings'])) {
                            $total_strings += $source['total_strings'];
                        }
                        if (isset($source['validated_strings'])) {
                            $total_validated_strings += $source['validated_strings'];
                        }
                    }
                    
                    wp_send_json_success(array(
                        'status' => $filtered_status,
                        'stats' => array(
                            'total_pages' => $total_pages,
                            'complete_pages' => $complete_pages,
                            'incomplete_pages' => $incomplete_pages,
                            'completion_rate' => $completion_rate,
                            'total_strings' => $total_strings,
                            'total_validated_strings' => $total_validated_strings
                        )
                    ));
                    break;
                
                default:
                    wp_send_json_error('Action non reconnue');
            }
        }
        
        /**
         * Traiter la réindexation d'une URL spécifique
         */
        public
        function ajax_reindex_url()
        {
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            
            $source_id = isset($_POST['source_id']) ? (int)$_POST["source_id"] : '';
            
            $result = $this->tricot->urls->indexation_source($source_id);
            
            // Envoyer le résultat
            wp_send_json_success($result);
        }
        
        
        function ajax_post_lang_save_meta_box()
        {
            // Save logic goes here. Don't forget to include nonce checks!
            check_ajax_referer('tricot_nonce', 'security');
            
            // Check if user has permissions to save data.
            if (!current_user_can('edit_posts')) {
                return;
            }
            
            
            $retour = array();
            if (isset($_POST["source_id"]) && isset($_POST["slug"])) {
                global $wpdb;
                $source_id = (int)$_POST["source_id"];
                $slug = sanitize_title(wp_unslash($_POST["slug"]));
                if (empty($slug)) {
                    $slug = null;
                }
                // phpcs:ignore
                $success = $wpdb->update($this->tricot->db->table_sources, array("slug" => $slug), array("source_id" => $source_id), array("%s"), array("%d"));
                
                if ($success !== false) {
                    
                    $source_url = $this->tricot->urls->get_source_url($source_id);
                    $retour = array("source_id" => $source_id, "slug" => $slug, "url" => $source_url);
                }
                
                
            }
            
            wp_send_json_success($retour);
        }
        
        public function ajax_check_license()
        {
            
            check_ajax_referer('tricot_nonce', 'security');
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }
            
            $this->tricot->api->check_license();
            
            wp_send_json_success(array("status" => $this->tricot->license->get_status(), "plan" => $this->tricot->license->get_plan(), "credits" => $this->tricot->license->get_credits()));
        }

        public function ajax_preview_validation_request()
        {
            check_ajax_referer('tricot_nonce', 'security');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }

            $summary = $this->get_validation_request_summary($this->get_validation_request_args_from_request());
            wp_send_json_success(array(
                'row_count' => $summary['row_count'],
                'word_count' => $summary['word_count'],
                'plan' => $summary['plan'],
                'rate' => $summary['rate'],
                'subtotal' => $summary['subtotal'],
            ));
        }

        public function ajax_create_validation_request()
        {
            check_ajax_referer('tricot_nonce', 'security');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }

            $request_args = $this->get_validation_request_args_from_request();
            $summary = $this->get_validation_request_summary($request_args);

            if (empty($summary['word_count'])) {
                wp_send_json_error(__('No words were found for this selection.', 'tricot'));
            }

            $order_id = wp_generate_uuid4();
            $site_context = $this->get_validation_site_context();
            $customer_context = $this->get_validation_customer_context();
            $order_context = $this->build_validation_order_context($order_id, $summary, $request_args);
            $import_access = $this->create_validation_import_access($order_id, array(
                'site_context' => $site_context,
                'customer_context' => $customer_context,
                'order_context' => $order_context,
                'status' => 'pending',
            ));

            set_transient('tricot_validation_request_' . $order_id, array(
                'request_args' => $request_args,
                'row_count' => $summary['row_count'],
                'word_count' => $summary['word_count'],
                'plan' => $summary['plan'],
                'rate' => $summary['rate'],
                'subtotal' => $summary['subtotal'],
                'rows' => $summary['rows'],
                'site_context' => $site_context,
                'customer_context' => $customer_context,
                'order_context' => $order_context,
                'import_access' => $import_access,
                'created_at' => time(),
                'status' => 'pending',
            ), DAY_IN_SECONDS);

            wp_send_json_success(array(
                'order_id' => $order_id,
                'checkout_url' => '',
                'checkout_mode' => 'pending_app_integration',
                'row_count' => $summary['row_count'],
                'word_count' => $summary['word_count'],
                'plan' => $summary['plan'],
                'rate' => $summary['rate'],
                'subtotal' => $summary['subtotal'],
                'filename' => $this->get_validation_request_filename(),
                'site_context' => $site_context,
                'customer_context' => $customer_context,
                'order_context' => $order_context,
                'import_access' => $import_access,
                'create_customer_if_missing' => true,
            ));
        }

        public function ajax_complete_validation_request()
        {
            check_ajax_referer('tricot_nonce', 'security');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }

            $order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
            if (!$order_id) {
                wp_send_json_error(__('Missing validation request.', 'tricot'));
            }

            $order = get_transient('tricot_validation_request_' . $order_id);
            if (empty($order) || !is_array($order)) {
                wp_send_json_error(__('Validation request not found or expired.', 'tricot'));
            }

            $contact = $this->get_validation_request_contact_data_from_request();
            if (empty($contact['contact_name']) || empty($contact['contact_email'])) {
                wp_send_json_error(__('Please provide a contact name and email address.', 'tricot'));
            }

            if (!empty($order['status']) && $order['status'] === 'completed') {
                wp_send_json_success(array('message' => __('Validation request already sent.', 'tricot')));
            }

            $order['contact'] = $contact;

            $api_result = $this->tricot->api->send_validation_request($order);
            if (!$api_result['success']) {
                $sent = $this->send_validation_request_email($order);
                if (!$sent) {
                    wp_send_json_error(!empty($api_result['message']) ? $api_result['message'] : __('Unable to send the validation request email.', 'tricot'));
                }
            }

            $order['status'] = 'completed';
            $order['completed_at'] = time();

            if (!empty($order['import_access']['request_id'])) {
                $order['import_access']['status'] = 'completed';
                $order['import_access']['completed_at'] = time();
                $this->update_validation_import_access($order['import_access']['request_id'], $order['import_access']);
            }

            set_transient('tricot_validation_request_' . $order_id, $order, DAY_IN_SECONDS);

            wp_send_json_success(array(
                'message' => __('Validation request sent.', 'tricot'),
                'import_url' => !empty($order['import_access']['import_url']) ? esc_url_raw($order['import_access']['import_url']) : '',
            ));
        }
        
        public function ajax_export_translations()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }
            if (!$this->tricot->license->can("export")) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            
            $lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
            $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
            $validated = isset($_POST['validated']) ? intval($_POST['validated']) : -1;
            $source_url = isset($_POST['source_url']) ? sanitize_text_field(wp_unslash($_POST['source_url'])) : '';
            $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
            $format = isset($_POST['format']) ? sanitize_key(wp_unslash($_POST['format'])) : 'csv';
            $scope = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : 'all';
            $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
            $per_page = isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 20;
            $order_by = isset($_POST['order_by']) ? sanitize_text_field(wp_unslash($_POST['order_by'])) : 'timestamp';
            $order_dir = isset($_POST['order_dir']) && $_POST['order_dir'] === 'asc' ? 'ASC' : 'DESC';
            $offset = ($page - 1) * $per_page;

            $allowed_columns = array('original', 'translated', 'lang', 'timestamp', 'validated', 'type');
            if (!in_array($order_by, $allowed_columns, true)) {
                $order_by = 'timestamp';
            }

            $query_filters = $this->build_validation_query_filters(array(
                'search' => $search,
                'lang' => $lang,
                'type' => $type,
                'validated' => $validated,
                'source_url' => $source_url,
            ));

            $where = $query_filters['where'];
            $params = $query_filters['params'];
            $join = $query_filters['join'];

            $sql = "SELECT {$table}.* FROM {$table} {$join} WHERE {$where} ORDER BY {$table}.{$order_by} {$order_dir}";
            if ($scope === 'current_page') {
                $sql .= ' LIMIT %d OFFSET %d';
                $params = array_merge($params, array($per_page, $offset));
            }

            // phpcs:ignore
            $translations = $wpdb->get_results($wpdb->prepare($sql, $params));

            $export_rows = array();
            foreach ($translations as $translation) {
                $original_text = html_entity_decode($translation->original, ENT_QUOTES, 'UTF-8');
                $translated_text = html_entity_decode($translation->translated, ENT_QUOTES, 'UTF-8');

                $translation_type = !empty($translation->type) ? $translation->type : 'not_defined';
                $source_display = __('Orphan text', 'tricot');
                $position_value = '';
                // Prefer the location that carries a display position (the page
                // where we know where the string sits); non-null positions
                // first, then earliest position, then most recent.
                $source_locations = $wpdb->get_results($wpdb->prepare(
                    "SELECT source_id, position FROM {$this->tricot->db->table_locations} WHERE translation_id = %d ORDER BY (position IS NULL), position ASC, timestamp DESC",
                    array($translation->id)
                ), ARRAY_A);
                if (!empty($source_locations)) {
                    $primary = $source_locations[0];
                    $source_url_value = $this->tricot->urls->get_source_url_ori(intval($primary['source_id']));
                    if (!empty($source_url_value) && $source_url_value !== '404') {
                        $source_display = $source_url_value;
                    }
                    if ($primary['position'] !== null) {
                        $position_value = intval($primary['position']);
                    }
                }

                $export_rows[] = array(
                    'ID' => $translation->id,
                    'Original' => $original_text,
                    'Translation' => $translated_text,
                    'Language' => $translation->lang,
                    'Type' => $translation_type,
                    'Date' => $translation->timestamp,
                    'Validated' => $this->format_validated_export_value($translation->validated),
                    'Source URL' => $source_display,
                    'Position' => $position_value,
                );
            }

            // Order the exported file by display order so translators read the
            // strings in the sequence they appear: grouped by page (Source
            // URL), then by position. Strings with no captured position (meta,
            // orphan text, or pages not re-detected since the upgrade) fall to
            // the end of their group.
            usort($export_rows, function ($a, $b) {
                $cmp = strcmp((string) $a['Source URL'], (string) $b['Source URL']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                $pa = ($a['Position'] === '' ? PHP_INT_MAX : (int) $a['Position']);
                $pb = ($b['Position'] === '' ? PHP_INT_MAX : (int) $b['Position']);
                return $pa <=> $pb;
            });

            $format_config = $this->get_export_format_config($format);
            $headers = array('ID', 'Original', 'Translation', 'Language', 'Type', 'Date', 'Validated', 'Source URL', 'Position');
            $content = '';
            $encoding = 'text';
            if ($format === 'json') {
                $content = wp_json_encode($export_rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif ($format === 'xml') {
                if (!class_exists('DOMDocument')) {
                    wp_send_json_error(__('XML export is not available on this server.', 'tricot'));
                }

                $dom = new DOMDocument('1.0', 'UTF-8');
                $dom->formatOutput = true;
                $root = $dom->createElement('translations');
                foreach ($export_rows as $row) {
                    $translation_node = $dom->createElement('translation');
                    foreach ($row as $key => $value) {
                        $field_node = $dom->createElement(sanitize_key($key));
                        $field_node->appendChild($dom->createTextNode((string) $value));
                        $translation_node->appendChild($field_node);
                    }
                    $root->appendChild($translation_node);
                }
                $dom->appendChild($root);
                $content = $dom->saveXML();
            } elseif ($format === 'xlsx') {
                $xlsx_content = $this->build_xlsx_export_content(array_merge(array($headers), array_map('array_values', $export_rows)));
                if (is_wp_error($xlsx_content)) {
                    wp_send_json_error($xlsx_content->get_error_message());
                }
                $content = base64_encode($xlsx_content);
                $encoding = 'base64';
            } elseif ($format === 'xliff') {
                if (!class_exists('DOMDocument')) {
                    wp_send_json_error(__('XLIFF export requires the PHP DOM extension on this server.', 'tricot'));
                }

                $source_language = $this->tricot->default_language;
                $grouped = array();
                foreach ($export_rows as $row) {
                    $lang = $row['Language'];
                    if (!isset($grouped[$lang])) {
                        $grouped[$lang] = array();
                    }
                    $grouped[$lang][] = $row;
                }

                $dom = new DOMDocument('1.0', 'UTF-8');
                $dom->formatOutput = true;
                $xliff = $dom->createElement('xliff');
                $xliff->setAttribute('version', '1.2');
                $xliff->setAttribute('xmlns', 'urn:oasis:names:tc:xliff:document:1.2');

                foreach ($grouped as $target_lang => $rows) {
                    $file_node = $dom->createElement('file');
                    $file_node->setAttribute('source-language', $source_language);
                    $file_node->setAttribute('target-language', $target_lang);
                    $file_node->setAttribute('datatype', 'plaintext');
                    $file_node->setAttribute('original', sanitize_title(get_bloginfo('name')));

                    $body = $dom->createElement('body');

                    foreach ($rows as $row) {
                        $tu = $dom->createElement('trans-unit');
                        $tu->setAttribute('id', (string) $row['ID']);

                        $source_node = $dom->createElement('source');
                        $source_node->appendChild($dom->createTextNode((string) $row['Original']));
                        $tu->appendChild($source_node);

                        $target_node = $dom->createElement('target');
                        $target_node->appendChild($dom->createTextNode((string) $row['Translation']));
                        $tu->appendChild($target_node);

                        $note_parts = array();
                        if (!empty($row['Type'])) {
                            $note_parts[] = $row['Type'];
                        }
                        if (!empty($row['Validated'])) {
                            $note_parts[] = $row['Validated'];
                        }
                        if (!empty($note_parts)) {
                            $note_node = $dom->createElement('note');
                            $note_node->appendChild($dom->createTextNode(implode(' | ', $note_parts)));
                            $tu->appendChild($note_node);
                        }

                        $body->appendChild($tu);
                    }

                    $file_node->appendChild($body);
                    $xliff->appendChild($file_node);
                }

                $dom->appendChild($xliff);
                $content = $dom->saveXML();
            } else {
                $content = "\xEF\xBB\xBF";
                $content .= implode($format_config['delimiter'], array_map(array($this, 'escape_csv'), $headers)) . "\n";
                foreach ($export_rows as $row) {
                    $escaped_row = array_map(array($this, 'escape_csv'), array_values($row));
                    $content .= implode($format_config['delimiter'], $escaped_row) . "\n";
                }
            }

            $site_name = sanitize_title(get_bloginfo('name'));
            $date_format = date_i18n('Y-m-d');
            $filename = 'Text-Web-' . $site_name . '-' . $date_format . '.' . $format_config['extension'];

            wp_send_json_success(array(
                'content' => $content,
                'filename' => $filename,
                'format' => $format,
                'mime' => $format_config['mime'],
                'encoding' => $encoding,
            ));
        }
        
        public function ajax_import_translations()
        {
            add_filter('wp_fatal_error_handler_enabled', '__return_false', 9999);

            check_ajax_referer('tricot_nonce', 'security');
            $validation_import_access = $this->get_validation_import_access_from_request();
            $has_special_import_access = !empty($validation_import_access);

            if (!$this->tricot->license->can("import") && !$has_special_import_access) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }
            if (!current_user_can('manage_options')) {
                wp_send_json_error(__('Unauthorized access', 'tricot'));
            }

            $import_request_completed = false;
            register_shutdown_function(function () use (&$import_request_completed) {
                if ($import_request_completed) {
                    return;
                }

                $fatal = error_get_last();
                if (!$fatal) {
                    return;
                }

                $fatal_types = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
                if (!in_array($fatal['type'], $fatal_types, true)) {
                    return;
                }

                while (ob_get_level() > 0) {
                    ob_end_clean();
                }

                wp_send_json_error('Erreur fatale pendant l\'importation: ' . $fatal['message'] . ' dans ' . $fatal['file'] . ' ligne ' . $fatal['line']);
            });
            
            if (empty($_FILES['import_file']['tmp_name'])) {
                wp_send_json_error(__('No files uploaded', 'tricot'));
            }
            
            $allowed_mime_types = array(
                'text/csv',
                'text/plain',
                'application/csv',
                'text/tab-separated-values',
                'application/json',
                'application/xml',
                'text/xml',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/octet-stream',
                'application/xliff+xml',
            );
            // phpcs:ignore
            $file_info = wp_check_filetype_and_ext($_FILES['import_file']['tmp_name'], $_FILES['import_file']['name']);

            $allowed_extensions = array('csv', 'tsv', 'txt', 'json', 'xml', 'xlsx', 'xliff', 'xlf');
            if ((!in_array($file_info['type'], $allowed_mime_types, true) &&
                // phpcs:ignore
                !in_array($_FILES['import_file']['type'], $allowed_mime_types, true)) &&
                !in_array(strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION)), $allowed_extensions, true)) {
                wp_send_json_error(__('Invalid file type. Accepted formats: CSV, TSV, TXT and JSON.', 'tricot'));
            }
            
            // Use WordPress built-in file handling
            if (!function_exists('wp_handle_upload')) {
                require_once(ABSPATH . 'wp-admin/includes/file.php');
            }
            
            $tricot_custom_mimes = array(
                'xliff' => 'application/xliff+xml',
                'xlf' => 'application/xliff+xml',
                'tsv' => 'text/tab-separated-values',
                'json' => 'application/json',
                'csv' => 'text/csv',
                'xml' => 'application/xml',
            );
            $tricot_add_upload_mimes = function ($mimes) use ($tricot_custom_mimes) {
                return array_merge($mimes, $tricot_custom_mimes);
            };
            add_filter('upload_mimes', $tricot_add_upload_mimes);
            add_filter('wp_check_filetype_and_ext', function ($data, $file, $filename) use ($tricot_custom_mimes) {
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (isset($tricot_custom_mimes[$ext])) {
                    $data['ext'] = $ext;
                    $data['type'] = $tricot_custom_mimes[$ext];
                    $data['proper_filename'] = $filename;
                }
                return $data;
            }, 10, 3);

            $upload_overrides = array(
                'test_form' => false,
                'mimes' => array(
                    'csv' => 'text/csv',
                    'tsv' => 'text/tab-separated-values',
                    'txt' => 'text/plain',
                    'json' => 'application/json',
                    'xml' => 'application/xml',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'xliff' => 'application/xliff+xml',
                    'xlf' => 'application/xliff+xml',
                ),
            );
            $movefile = wp_handle_upload($_FILES['import_file'], $upload_overrides);
            remove_filter('upload_mimes', $tricot_add_upload_mimes);
            
            if ($movefile && !isset($movefile['error'])) {
                $file = $movefile['file'];
            } else {
                wp_send_json_error(__('Error during import', 'tricot') . ': ' . $movefile['error']);
            }
            
            if (file_exists($file)) {
                $import_format = isset($_POST['import_format']) ? sanitize_key(wp_unslash($_POST['import_format'])) : '';
                $delimiter = isset($_POST['delimiter']) ? wp_unslash($_POST['delimiter']) : '';
                $validated_mode = isset($_POST['validated_mode']) ? sanitize_key(wp_unslash($_POST['validated_mode'])) : 'file';
                $header_mapping = isset($_POST['header_mapping']) ? json_decode(wp_unslash($_POST['header_mapping']), true) : array();
                if (!is_array($header_mapping)) {
                    $header_mapping = array();
                }

                $content = file_get_contents($file);
                if ($content === false) {
                    $this->safe_delete_file($file);
                    wp_send_json_error(__('Error reading uploaded file', 'tricot'));
                }

                if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
                    $content = substr($content, 3);
                }

                if (!$import_format) {
                    $import_format = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                }

                if (in_array($import_format, array('xlf'), true)) {
                    $import_format = 'xliff';
                }
                if (!in_array($import_format, array('csv', 'tsv', 'txt', 'json', 'xml', 'xlsx', 'xliff'), true)) {
                    $import_format = 'csv';
                }

                if ($import_format === 'xml' && !class_exists('DOMDocument')) {
                    $this->safe_delete_file($file);
                    wp_send_json_error(__('XML import requires the PHP DOM extension on this server.', 'tricot'));
                }

                if ($import_format === 'tsv' && !$delimiter) {
                    $delimiter = "\t";
                }

                if ($import_format === 'xlsx') {
                    $datas = $this->parse_xlsx_import_content($file);
                } elseif ($import_format === 'xliff') {
                    $datas = $this->parse_xliff_import_content($content);
                } else {
                    $datas = $this->parse_import_file_content($content, $import_format, $delimiter);
                }
                $this->safe_delete_file($file);

                if (is_wp_error($datas)) {
                    wp_send_json_error($datas->get_error_message());
                }

                if (empty($datas)) {
                    wp_send_json_error(__('Empty or invalid import file', 'tricot'));
                }

                $header = array_shift($datas);
                $column_indices = $this->map_import_headers($header, $header_mapping);

                if ($column_indices['id'] === -1 || $column_indices['translated'] === -1) {
                    wp_send_json_error('Format de fichier invalide. Les colonnes requises sont : ID et Translation. Colonnes trouvées: ' . implode(', ', $header));
                }

                global $wpdb;
                $table = $this->tricot->db->table_translations;
                $results = array(
                    'success' => 0,
                    'errors' => array()
                );

                // phpcs:ignore
                $wpdb->query('START TRANSACTION');

                try {
                    foreach ($datas as $data) {
                        if (count($data) < max(array_values($column_indices)) + 1) {
                            $results['errors'][] = 'Ligne invalide : trop peu de colonnes';
                            continue;
                        }
                        
                        $id = sanitize_text_field($data[$column_indices['id']]);
                        $type = isset($data[$column_indices['type']]) ? sanitize_text_field($data[$column_indices['type']]) : '';
                        $translated = $this->sanitize_translation_value($data[$column_indices['translated']], 'translated', $type);
                        
                        $update_data = array(
                            'translated' => $translated
                        );
                        $update_format = array('%s');

                        $validated = null;
                        $validated_from_file = null;
                        if ($column_indices['validated'] !== -1) {
                            $validated_raw = $data[$column_indices['validated']];
                            $validated_from_file = $this->parse_import_validated_value($validated_raw);
                        }

                        if ($validated_from_file === 3) {
                            $validated = 3;
                        } elseif ($validated_from_file === 4) {
                            $validated = 4;
                        } elseif ($validated_mode === 'yes') {
                            $validated = 1;
                        } elseif ($validated_mode === 'no') {
                            $validated = 0;
                        } else {
                            $validated = $validated_from_file;
                        }

                        if ($validated !== null) {
                            $update_data['validated'] = $validated;
                            $update_format[] = '%d';
                        }

                        if (!empty($type) && $type !== 'non défini') {
                            $update_data['type'] = $type;
                            $update_format[] = '%s';
                        }

                        // phpcs:ignore
                        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id = %s", $id));

                        if (!$exists) {
                            $results['errors'][] = "ID $id non trouvé";
                            continue;
                        }

                        // phpcs:ignore
                        $updated = $wpdb->update(
                            $table,
                            $update_data,
                            array('id' => $id),
                            $update_format,
                            array('%s')
                        );
                        
                        if ($updated !== false) {
                            $results['success']++;
                        } else {
                            $results['errors'][] = "Erreur lors de la mise à jour de $id: " . $wpdb->last_error;
                        }
                    }
                    
                    
                    // phpcs:ignore
                    $wpdb->query('COMMIT');
                    if ($has_special_import_access && !empty($validation_import_access['request_id'])) {
                        $validation_import_access['used_at'] = time();
                        $validation_import_access['status'] = 'imported';
                        $this->update_validation_import_access($validation_import_access['request_id'], $validation_import_access);
                    }
                    if ($results['success'] > 0 || !empty($results['errors'])) {
                        $import_request_completed = true;
                        wp_send_json_success($results);
                    } else {
                        $import_request_completed = true;
                        wp_send_json_error('Aucune donnée valide trouvée dans le fichier');
                    }
                    
                } catch (Exception $e) {
                    
                    // phpcs:ignore
                    $wpdb->query('ROLLBACK');
                    
                    //Tricot()->log('error', 'Erreur importation CSV: ' . $e->getMessage());
                    
                    $import_request_completed = true;
                    wp_send_json_error('Erreur lors de l\'importation: ' . $e->getMessage());
                } catch (Throwable $e) {
                    
                    // phpcs:ignore
                    $wpdb->query('ROLLBACK');
                    
                    $import_request_completed = true;
                    wp_send_json_error('Erreur fatale lors de l\'importation: ' . $e->getMessage());
                }
            }
        }
        
        private function get_manual_detection_option_name()
        {
            return 'tricot_manual_detection_job';
        }

        private function get_manual_detection_lock_name()
        {
            return 'tricot_manual_detection_lock';
        }

        private function get_manual_detection_job()
        {
            $job = get_option($this->get_manual_detection_option_name(), array());
            return is_array($job) ? $job : array();
        }

        private function save_manual_detection_job($job)
        {
            update_option($this->get_manual_detection_option_name(), $job, false);
        }

        private function get_manual_detection_post_types()
        {
            $post_types = array('post', 'page');
            $custom_post_types = get_post_types(array(
                    'public' => true,
                    '_builtin' => false
            ), 'names');

            foreach ($this->tricot->ui_excluded_post_types() as $excluded) {
                unset($custom_post_types[$excluded]);
            }

            return array_merge($post_types, array_values($custom_post_types));
        }

        private function get_manual_detection_languages()
        {
            $languages = array();
            $active_languages = $this->tricot->langues_actives();
            foreach ($active_languages as $lang => $language) {
                if ($lang !== TRICOT_DEFAULT_LANG) {
                    $languages[] = $lang;
                }
            }

            return $languages;
        }

        private function build_manual_detection_items()
        {
            $items = array();
            $urls = $this->tricot->urls->get_site_urls(
                    $this->get_manual_detection_post_types(),
                    $this->get_manual_detection_languages()
            );

            foreach ((array) $urls as $url_data) {
                $source_id = is_array($url_data) && isset($url_data['source_id']) ? intval($url_data['source_id']) : intval($url_data);
                if ($source_id <= 0) {
                    continue;
                }

                $items[] = array(
                        'source_id' => $source_id,
                        'attempts' => 0,
                        'status' => 'pending',
                        'available_at' => time(),
                        'last_error' => '',
                );
            }

            return $items;
        }

        private function is_manual_detection_job_active($job)
        {
            return !empty($job['status']) && in_array($job['status'], array('queued', 'running', 'retry_wait', 'stalled'), true);
        }

        private function create_manual_detection_job()
        {
            $items = $this->build_manual_detection_items();

            $job = array(
                    'id' => wp_generate_uuid4(),
                    'status' => empty($items) ? 'completed' : 'queued',
                    'created_at' => time(),
                    'updated_at' => time(),
                    'heartbeat_at' => 0,
                    'completed_at' => empty($items) ? time() : 0,
                    'total' => count($items),
                    'processed' => 0,
                    'success' => 0,
                    'failed' => 0,
                    'current_source_id' => 0,
                    'last_url' => '',
                    'last_language' => '',
                    'last_message' => empty($items) ? __('No data available. Run an analysis to see the status of translations.', 'tricot') : __('Starting analysis...', 'tricot'),
                    'last_error' => '',
                    'errors' => array(),
                    'items' => $items,
            );

            $this->save_manual_detection_job($job);

            return $job;
        }

        private function acquire_manual_detection_lock($job_id)
        {
            $lock_name = $this->get_manual_detection_lock_name();
            $lock = get_transient($lock_name);
            $now = time();

            if (is_array($lock) && !empty($lock['job_id']) && !empty($lock['expires_at']) && $lock['expires_at'] > $now) {
                return false;
            }

            // Une page peut prendre jusqu'à `tricot_indexation_fetch_timeout`
            // (120 s) : le verrou doit couvrir au moins une page complète,
            // sinon un second passage cron démarre en parallèle.
            $lock_ttl = 10 * MINUTE_IN_SECONDS;
            set_transient($lock_name, array(
                    'job_id' => $job_id,
                    'expires_at' => $now + $lock_ttl,
            ), $lock_ttl);

            return true;
        }

        private function release_manual_detection_lock($job_id)
        {
            $lock = get_transient($this->get_manual_detection_lock_name());
            if (!is_array($lock) || empty($lock['job_id']) || $lock['job_id'] !== $job_id) {
                return;
            }

            delete_transient($this->get_manual_detection_lock_name());
        }

        private function get_next_manual_detection_delay($job)
        {
            $next_delay = null;
            $now = time();

            foreach ((array) $job['items'] as $item) {
                if (!is_array($item) || empty($item['status'])) {
                    continue;
                }

                if ($item['status'] === 'pending') {
                    return 1;
                }

                if ($item['status'] === 'retry_wait') {
                    $item_delay = max(1, intval($item['available_at']) - $now);
                    $next_delay = ($next_delay === null) ? $item_delay : min($next_delay, $item_delay);
                }
            }

            return max(1, $next_delay === null ? 1 : $next_delay);
        }

        private function schedule_manual_detection_batch($job_id, $delay = 1)
        {
            $delay = max(1, intval($delay));
            if (!wp_next_scheduled('tricot_manual_detection_batch', array($job_id))) {
                wp_schedule_single_event(time() + $delay, 'tricot_manual_detection_batch', array($job_id));
            }
        }

        private function trigger_manual_detection_runner()
        {
            wp_remote_get(home_url('/wp-cron.php?doing_wp_cron=' . rawurlencode((string) microtime(true))), array(
                    'timeout' => 0.01,
                    'blocking' => false,
                    'sslverify' => false,
                    'user-agent' => 'Mozilla/5.0 (compatible; TricotCrawler/1.0;)',
            ));
        }

        private function maybe_revive_manual_detection_job($job)
        {
            if (empty($job) || empty($job['id'])) {
                return $job;
            }

            $now = time();
            $heartbeat = !empty($job['heartbeat_at']) ? intval($job['heartbeat_at']) : 0;
            if ($job['status'] === 'running' && $heartbeat && ($now - $heartbeat) > 180) {
                $job['status'] = 'stalled';
                $job['last_message'] = __('The request form is taking longer than expected', 'tricot');
                $job['updated_at'] = $now;
                $this->save_manual_detection_job($job);
                $this->release_manual_detection_lock($job['id']);
            }

            if (in_array($job['status'], array('queued', 'retry_wait', 'stalled'), true)) {
                $this->schedule_manual_detection_batch($job['id'], $this->get_next_manual_detection_delay($job));
                $this->trigger_manual_detection_runner();
            }

            return $this->get_manual_detection_job();
        }

        private function format_manual_detection_status($job)
        {
            if (empty($job)) {
                return array(
                        'status' => 'idle',
                        'progression' => 0,
                        'date' => '',
                        'running' => false,
                        'message' => '',
                        'total' => 0,
                        'processed' => 0,
                        'failed' => 0,
                        'success' => 0,
                );
            }

            $total = isset($job['total']) ? max(0, intval($job['total'])) : 0;
            $processed = isset($job['processed']) ? max(0, intval($job['processed'])) : 0;
            $progression = $total > 0 ? round(($processed / $total) * 100) : 100;

            if (!empty($job['status']) && in_array($job['status'], array('completed', 'completed_with_errors'), true)) {
                $progression = 100;
            }

            return array(
                    'status' => isset($job['status']) ? $job['status'] : 'idle',
                    'progression' => $progression,
                    'date' => !empty($job['updated_at']) ? date_i18n('Y-m-d H:i:s', intval($job['updated_at'])) : '',
                    'running' => $this->is_manual_detection_job_active($job),
                    'message' => !empty($job['last_message']) ? $job['last_message'] : '',
                    'total' => $total,
                    'processed' => $processed,
                    'failed' => isset($job['failed']) ? intval($job['failed']) : 0,
                    'success' => isset($job['success']) ? intval($job['success']) : 0,
            );
        }

        private function process_manual_detection_batch($job_id, $batch_size = 5, $max_seconds = 8)
        {
            $job = $this->get_manual_detection_job();
            if (empty($job['id']) || $job['id'] !== $job_id || !$this->is_manual_detection_job_active($job)) {
                return $job;
            }

            if (!$this->acquire_manual_detection_lock($job_id)) {
                return $job;
            }

            $started_at = microtime(true);
            $now = time();
            $job['status'] = 'running';
            $job['updated_at'] = $now;
            $job['heartbeat_at'] = $now;
            $this->save_manual_detection_job($job);

            try {
                $processed_in_batch = 0;
                $max_attempts = 3;

                while ($processed_in_batch < $batch_size && (microtime(true) - $started_at) < $max_seconds) {
                    $job = $this->get_manual_detection_job();
                    if (empty($job['items']) || !is_array($job['items'])) {
                        break;
                    }

                    $item_index = null;
                    $current_time = time();
                    foreach ($job['items'] as $index => $item) {
                        if (!is_array($item) || empty($item['status'])) {
                            continue;
                        }

                        if ($item['status'] === 'pending') {
                            $item_index = $index;
                            break;
                        }

                        if ($item['status'] === 'retry_wait' && intval($item['available_at']) <= $current_time) {
                            $item_index = $index;
                            break;
                        }
                    }

                    if ($item_index === null) {
                        break;
                    }

                    $item = $job['items'][$item_index];
                    $source_id = intval($item['source_id']);
                    $job['current_source_id'] = $source_id;
                    $job['heartbeat_at'] = $current_time;
                    $job['updated_at'] = $current_time;
                    $this->save_manual_detection_job($job);

                    $result = false;
                    $error_message = '';

                    try {
                        $result = $this->tricot->urls->indexation_source($source_id);
                        if (!$result) {
                            $error_message = $this->tricot->urls->last_indexation_error
                                ? sprintf(__('Error', 'tricot') . ': %s', $this->tricot->urls->last_indexation_error)
                                : sprintf(__('Error', 'tricot') . ': source %d', $source_id);
                        }
                    } catch (Throwable $e) {
                        $error_message = $e->getMessage();
                    }

                    $job = $this->get_manual_detection_job();
                    $item = $job['items'][$item_index];

                    if ($result) {
                        $job['items'][$item_index]['status'] = 'success';
                        $job['processed'] = intval($job['processed']) + 1;
                        $job['success'] = intval($job['success']) + 1;
                        $job['last_url'] = isset($result['url']) ? $result['url'] : '';
                        $job['last_language'] = isset($result['language']) ? $result['language'] : '';
                        $job['last_message'] = isset($result['url']) ? sprintf(__('Latest analysis', 'tricot') . ': %s', $result['url']) : __('Analysis complete', 'tricot');
                    } else {
                        $attempts = intval($item['attempts']) + 1;
                        $job['items'][$item_index]['attempts'] = $attempts;
                        $job['items'][$item_index]['last_error'] = $error_message;

                        if ($attempts >= $max_attempts) {
                            $job['items'][$item_index]['status'] = 'failed';
                            $job['processed'] = intval($job['processed']) + 1;
                            $job['failed'] = intval($job['failed']) + 1;
                            $job['last_error'] = $error_message;
                            $job['last_message'] = sprintf(__('Error', 'tricot') . ': %s', $error_message);
                            $job['errors'][] = array(
                                    'source_id' => $source_id,
                                    'message' => $error_message,
                            );
                        } else {
                            $job['items'][$item_index]['status'] = 'retry_wait';
                            $job['items'][$item_index]['available_at'] = time() + min(30, 5 * $attempts);
                            $job['last_message'] = sprintf(__('Error', 'tricot') . ': %s', $error_message);
                        }
                    }

                    $job['updated_at'] = time();
                    $job['heartbeat_at'] = time();
                    $this->save_manual_detection_job($job);
                    $processed_in_batch++;
                }

                $job = $this->get_manual_detection_job();
                $has_remaining = false;
                foreach ((array) $job['items'] as $item) {
                    if (!is_array($item) || empty($item['status'])) {
                        continue;
                    }
                    if (in_array($item['status'], array('pending', 'retry_wait'), true)) {
                        $has_remaining = true;
                        break;
                    }
                }

                if (!$has_remaining || intval($job['processed']) >= intval($job['total'])) {
                    $job['status'] = !empty($job['failed']) ? 'completed_with_errors' : 'completed';
                    $job['completed_at'] = time();
                    $job['heartbeat_at'] = time();
                    $job['updated_at'] = time();
                    if ($job['status'] === 'completed_with_errors') {
                        $job['last_message'] = sprintf(__('Analysis complete', 'tricot') . ' (%d ' . __('Errors', 'tricot') . ')', intval($job['failed']));
                    } else {
                        $job['last_message'] = __('Analysis complete', 'tricot');
                    }
                    $this->save_manual_detection_job($job);
                } else {
                    $job['status'] = 'retry_wait';
                    $job['updated_at'] = time();
                    $job['heartbeat_at'] = time();
                    $this->save_manual_detection_job($job);
                    $this->schedule_manual_detection_batch($job['id'], $this->get_next_manual_detection_delay($job));
                    $this->trigger_manual_detection_runner();
                }
            } finally {
                $this->release_manual_detection_lock($job_id);
            }

            return $this->get_manual_detection_job();
        }

        public function process_scheduled_manual_detection_batch($job_id)
        {
            if (empty($job_id)) {
                return;
            }

            $this->process_manual_detection_batch((string) $job_id);
        }

        /**
         * Start (or resume) the resilient background detection job.
         *
         * Shared entry point for the admin "Detect now" button
         * (ajax_indexation_start) AND the scheduled `tricot_cron_indexation`
         * event, so both drive the same locking / heartbeat / bounded-batch /
         * retry / auto-resume machinery instead of a fragile blocking loop.
         *
         * Safe to call repeatedly: an already-active job is revived, never
         * duplicated — a scheduled run and a manual click share one job and can
         * never start two competing crawls.
         *
         * @since 3.7.4
         * @return array Normalised job status (see format_manual_detection_status()).
         */
        public function run_background_detection()
        {
            $job = $this->get_manual_detection_job();

            if (!$this->is_manual_detection_job_active($job)) {
                $job = $this->create_manual_detection_job();
                if (empty($job['total'])) {
                    return $this->format_manual_detection_status($job);
                }
            } else {
                $job = $this->maybe_revive_manual_detection_job($job);
            }

            $job = $this->process_manual_detection_batch($job['id'], 2, 3);
            if ($this->is_manual_detection_job_active($job)) {
                $this->schedule_manual_detection_batch($job['id'], $this->get_next_manual_detection_delay($job));
                $this->trigger_manual_detection_runner();
            }

            return $this->format_manual_detection_status($job);
        }

        public function ajax_indexation_start()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }

            wp_send_json_success($this->run_background_detection());
        }

        public function ajax_indexation_progression()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }

            $job = $this->maybe_revive_manual_detection_job($this->get_manual_detection_job());

            // If the job is active but WP-Cron hasn't picked it up, process a small batch directly
            if ($this->is_manual_detection_job_active($job) && !empty($job['id'])) {
                $heartbeat = !empty($job['heartbeat_at']) ? intval($job['heartbeat_at']) : 0;
                $since_heartbeat = time() - $heartbeat;
                // If no progress in the last 5 seconds, try processing directly
                if ($heartbeat === 0 || $since_heartbeat >= 5) {
                    $job = $this->process_manual_detection_batch($job['id'], 2, 3);
                    if ($this->is_manual_detection_job_active($job)) {
                        $this->schedule_manual_detection_batch($job['id'], $this->get_next_manual_detection_delay($job));
                        $this->trigger_manual_detection_runner();
                    }
                }
            }

            wp_send_json_success($this->format_manual_detection_status($job));
        }
        
        private function parse_xliff_import_content($content)
        {
            if (!class_exists('DOMDocument')) {
                return new WP_Error('xliff_error', __('XLIFF import requires the PHP DOM extension on this server.', 'tricot'));
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($content);
            libxml_clear_errors();

            if (!$loaded) {
                return new WP_Error('xliff_error', __('Unable to parse the XLIFF file.', 'tricot'));
            }

            $rows = array();
            $rows[] = array('ID', 'Original', 'Translation', 'Language', 'Type', 'Date', 'Validated', 'Source URL');

            $files = $dom->getElementsByTagName('file');
            foreach ($files as $file_node) {
                $target_lang = $file_node->getAttribute('target-language');

                $trans_units = $file_node->getElementsByTagName('trans-unit');
                foreach ($trans_units as $tu) {
                    $id = $tu->getAttribute('id');

                    $source = '';
                    $source_nodes = $tu->getElementsByTagName('source');
                    if ($source_nodes->length > 0) {
                        $source = $source_nodes->item(0)->textContent;
                    }

                    $target = '';
                    $target_nodes = $tu->getElementsByTagName('target');
                    if ($target_nodes->length > 0) {
                        $target = $target_nodes->item(0)->textContent;
                    }

                    $note = '';
                    $note_nodes = $tu->getElementsByTagName('note');
                    if ($note_nodes->length > 0) {
                        $note = $note_nodes->item(0)->textContent;
                    }

                    $type = '';
                    $validated = '';
                    if ($note) {
                        $parts = array_map('trim', explode('|', $note));
                        if (isset($parts[0])) {
                            $type = $parts[0];
                        }
                        if (isset($parts[1])) {
                            $validated = $parts[1];
                        }
                    }

                    $rows[] = array($id, $source, $target, $target_lang, $type, '', $validated, '');
                }
            }

            if (count($rows) <= 1) {
                return new WP_Error('xliff_error', __('No translation units found in the XLIFF file.', 'tricot'));
            }

            return $rows;
        }

        public function ajax_detect_media_meta()
        {
            check_ajax_referer('tricot_nonce', 'security');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Unauthorized access');
                return;
            }

            if (!$this->tricot->media_library || !$this->tricot->translate->can_auto_translate_media_meta()) {
                wp_send_json_error(__('Enable automatic media metadata translation in Manage Languages settings.', 'tricot'));
                return;
            }

            $offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
            $batch_size = 20;

            $attachments = get_posts(array(
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => $batch_size,
                'offset' => $offset,
                'post_mime_type' => 'image',
                'orderby' => 'ID',
                'order' => 'ASC',
                'fields' => 'ids',
            ));

            $total = wp_count_posts('attachment');
            $total_count = isset($total->inherit) ? intval($total->inherit) : 0;
            $processed = 0;
            $sent = 0;

            foreach ($attachments as $attachment_id) {
                $this->tricot->media_library->sync_attachment_auto_translations($attachment_id);
                $processed++;
            }

            $next_offset = $offset + $batch_size;
            $has_more = !empty($attachments) && $next_offset < $total_count;

            wp_send_json_success(array(
                'processed' => $processed,
                'offset' => $next_offset,
                'total' => $total_count,
                'has_more' => $has_more,
                'percent' => $total_count > 0 ? min(100, round(($next_offset / $total_count) * 100)) : 100,
            ));
        }

        private function escape_csv($value)
        {
            $value = (string)($value ?? '');
            return '"' . str_replace('"', '""', $value) . '"';
        }
    }
    
}
