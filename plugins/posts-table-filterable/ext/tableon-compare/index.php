<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('TABLEON_COMPARE_PATH', plugin_dir_path(__FILE__));
define('TABLEON_COMPARE_LINK', plugin_dir_url(__FILE__));
define('TABLEON_COMPARE_VERSION', '1.0.3');

final class TABLEON_Compare {

    private $storage = null;
    private $storage_key = 'tableon_compare';
    public $action = 'tableon_compare';
    public $setting_key = 'compare_columns';
    public $default_fields = 'id,post_title,actions';
    public $ids_from_shortcode = []; //buffer
    private $current_post_type = 'post'; //post type of the compare table which is drawn at the moment

    public function __construct() {
        
        if (!class_exists('TABLEON')) {
            return;
        }
        
        $this->storage = new TABLEON_STORAGE();
        add_action('init', array($this, 'init'), 999);
        add_action('wp_ajax_tableon_get_table_compare', array($this, 'get_table'));
        add_action('wp_ajax_nopriv_tableon_get_table_compare', array($this, 'get_table'));

        add_action('wp_ajax_tableon_add_to_compare', array($this, 'add'));
        add_action('wp_ajax_nopriv_tableon_add_to_compare', array($this, 'add'));

        add_action('wp_ajax_tableon_delete_from_compare', array($this, 'delete'));
        add_action('wp_ajax_nopriv_tableon_delete_from_compare', array($this, 'delete'));

        //***

        add_action('tableon_helper_lang', function($words) {

            $words['compare_posts'] = TABLEON_Vocabulary::get(esc_html__('Compare', 'posts-table-filterable'));

            return $words;
        });

        //***

        add_action('tableon_profile_extend', function ($profile, $action_name) {

            $profile['compare'] = [
                'title' => esc_html__('Compare', 'posts-table-filterable'),
                'options' => ['css-background', 'css-media-hide'],
                'order' => FALSE,
                'action' => function($post_id) {

                    $selected_ids = $this->get_user_data();
                    $is = in_array($post_id, $selected_ids);

                    $table_id = 0;
                    if (isset($_REQUEST['table_id'])) {
                        $table_id = intval($_REQUEST['table_id']);
                    }

                    return TABLEON_HELPER::draw_switcher('compare', $is, intval($post_id), 'tableon-compare-post', ['table_id' => $table_id]) .
                            TABLEON_HELPER::draw_html_item('a', [
                                'href' => 'javascript: void(0);',
                                'data-key' => 'compare',
                                'class' => 'tableon-compare-btn'
                                    ], TABLEON_Vocabulary::get(esc_html__('to Compare', 'posts-table-filterable')));
                }
            ];

            return $profile;
        }, 10, 2);

        //***

        add_action('tableon_extend_settings', function ($rows) {
            $selected = explode(',', TABLEON_Settings::get($this->setting_key));
            $options = [];

            foreach ((array) apply_filters(TABLEON_Default::$action, 0, []) as $key => $value) {
                if (isset($value['title']) AND $key !== 'compare') {
                    $options[$key] = $value['title'];
                }
            }

            //+++

            $rows[] = [
                'id' => 0,
                'title' => esc_html__('Compare columns', 'posts-table-filterable'),
                'value' => [
                    'value' => TABLEON_HELPER::draw_select([
                        'class' => 'tableon-multiple-select',
                        'multiple' => '',
                        'data-action' => 'tableon_save_settings_field',
                        'data-values' => TABLEON_Settings::get($this->setting_key)
                        ], $options, $selected),
                    'custom_field_key' => $this->setting_key
                ],
                'notes' => esc_html__('Columns used in extension Compare. Press and wait to reorder.', 'posts-table-filterable')
            ];

            return $rows;
        }, 10, 1);

        add_action('tableon_extend_settings_default', function ($defaults) {
            $defaults[$this->setting_key] = $this->default_fields;
            return $defaults;
        }, 10, 1);

        //***
        //synhronize compare with user data
        add_action('wp_login', function ($user_login, $user) {
            $res1 = (array) get_user_meta($user->ID, $this->storage_key, true);

            $res2 = $this->storage->get_val($this->storage_key);

            if (!empty($res2)) {
                $res2 = json_decode($res2, true);
            }

            if (!$res2 OR !is_array($res2)) {
                $res2 = [];
            }

            //***

            $table_data = array_values(array_unique(array_filter(array_map('intval', array_merge($res1, $res2)))));

            update_user_meta($user->ID, $this->storage_key, $table_data);
        }, 10, 2);

        //***

        add_action('tableon_include_assets', function () {
            wp_enqueue_script('tableon-compare', TABLEON_COMPARE_LINK . 'assets/js/compare.js', [], TABLEON_COMPARE_VERSION);
            wp_enqueue_style('tableon-compare', TABLEON_COMPARE_LINK . 'assets/css/compare.css', [], TABLEON_COMPARE_VERSION);
        }, 10);

        //***

        $this->add_shortcode();
    }

    /**
     * Hook init
     *
     * @since 1.0.0
     * 
     * @return void
     */
    public function init() {
        add_action($this->action, function () {

            $is_predefined = false;
            if (!empty($this->ids_from_shortcode)) {
                $posts_ids = $this->ids_from_shortcode;
                $this->ids_from_shortcode = []; //clean buffer
                $is_predefined = true;
            } else {
                $posts_ids = $this->get_user_data();
            }

            // Never build columns for posts the visitor is not allowed to see
            $posts_ids = array_values(array_filter(array_map('intval', (array) $posts_ids), function ($post_id) {
                        return tableon_can_read_post($post_id, false);
                    }));

            $columns = [
                'compare_fields' => [
                    'title' => esc_html__('Fields', 'posts-table-filterable')
                ]
            ];

            if (!empty($posts_ids)) {

                $post_type = $this->current_post_type;
                if (isset($_REQUEST['post_type']) AND is_string($_REQUEST['post_type']) AND !empty(trim($_REQUEST['post_type']))) {
                    $post_type = sanitize_key($_REQUEST['post_type']);
                }

                foreach ($posts_ids as $post_id) {
                    if ($post_id > 0 AND $post_type === get_post_type($post_id)) {
                        $del_btn = '';
                        if (!$is_predefined) {
                            $del_btn = TABLEON_HELPER::draw_html_item('a', [
                                'href' => "javascript: tableon_compare.remove({$post_id}); void(0);",
                                'class' => 'tableon_compare_remove_btn tableon-do-not-print'
                                ], '<i class="tableon-icon">&#xe803;</i>');
                        }

                        $columns['post_compare_' . $post_id] = [
                            'title' => esc_html(get_post_field('post_title', $post_id)) . $del_btn
                        ];
                    }
                }
            }

            return $columns;
        });
    }

    /**
     * Get table HTML
     *
     * @since 1.0.0
     * @param string $table_html_id table HTML id
     * @param string $post_type
     * @param boolean $is_shortcode
     * @param array $args
     * @return string table HTML
     */
    public function get($table_html_id, $post_type = '', $is_shortcode = false, $args = [], $skin = '') {

        $table_html_id = TABLEON_HELPER::sanitize_html_id(strval($table_html_id));
        $skin = tableon()->skins->sanitize_skin($skin);

        if (isset($args['ids']) AND !empty($args['ids'])) {
            $this->ids_from_shortcode = $posts_ids = explode(',', strval($args['ids']));
        } else {
            $posts_ids = $this->get_user_data();
        }

        if (isset($args['post_type'])) {
            $post_type = $args['post_type'];
        }

        $post_type = sanitize_key(strval($post_type));
        if (empty($post_type)) {
            $post_type = 'post';
        }

        //the columns of the table are built by the profile action, which has to know the post type too
        $this->current_post_type = $post_type;


        $selected_columns_keys = explode(',', TABLEON_Settings::get($this->setting_key));
        $profile = apply_filters(TABLEON_Default::$action, NULL);

        $table_data = [];

        if (!empty($posts_ids)) {
            // Only posts of the table post type which the visitor is allowed to see
            $posts_ids = array_values(array_filter(array_unique(array_map('intval', (array) $posts_ids)), function ($post_id) use ($post_type) {
                        return $post_id > 0 AND get_post_type($post_id) === $post_type AND tableon_can_read_post($post_id, false);
                    }));

            if (isset($args['ids']) AND !empty($args['ids'])) {
                $this->ids_from_shortcode = $posts_ids;
            }
        }

        if (!empty($selected_columns_keys) AND !empty($posts_ids)) {

            foreach ($selected_columns_keys as $field_key) {

                if (!isset($profile[$field_key]) OR $field_key === 'compare') {
                    continue;
                }

                $tmp = [];
                $tmp['pid'] = $field_key;
                $tmp['compare_fields'] = $profile[$field_key]['title'];

                if ($field_key === 'favourites') {
                    $tmp['compare_fields'] = '<span data-key="favourites">' . $profile[$field_key]['title'] . '</span>';
                }

                foreach ($posts_ids as $post_id) {
                    $tmp['post_compare_' . $post_id] = isset($profile[$field_key]['action']) ? $profile[$field_key]['action']($post_id) : '';
                }

                $table_data[] = $tmp;
            }
        }

        //***
        $stop_notice = '';
        if (!is_array($table_data) OR count($table_data) <= 1) {
            $stop_notice = '<div class="tableon-notice">' . TABLEON_Vocabulary::get(esc_html__('No posts added to compare!', 'posts-table-filterable')) . '</div>';
        }

        $table_data = [
            'mode' => 'json',
            'action' => $this->action,
            'orderby' => 'none',
            'order' => 'none',
            'per_page_position' => 'none',
            'per_page_sel_position' => 'none',
            'per_page' => -1,
            'stop_notice' => $stop_notice,
            'use_flow_header' => 0,
            'skin' => $skin,
            'style' => !empty($skin) ? tableon()->skins->get_theme_css($skin, $table_html_id) : '',
            'table_data' => $table_data
        ];

        //+++

        if ($is_shortcode) {
            foreach (['cells_width', 'compact_view_width', 'css_classes', 'no_found_text'] as $key) {
                if (isset($args[$key]) AND is_scalar($args[$key])) {
                    $table_data[$key] = $args[$key];
                }
            }

            return tableon()->draw_table_data($table_data, $table_html_id);
        }

        //+++

        return tableon()->draw_table_data($table_data, $table_html_id, FALSE);
    }

    /**
     * Get user data
     *
     * @since 1.0.0
     * @param int $user_id user ID
     * @return array
     */
    public function get_user_data() {
        if (is_user_logged_in()) {
            $res = get_user_meta(get_current_user_id(), $this->storage_key, true);
        } else {
            $res = $this->storage->get_val($this->storage_key);
            if (!empty($res)) {
                $res = json_decode($res, true);
            }
        }

        if (!$res OR !is_array($res)) {
            $res = [];
        }

        //post IDs only
        return array_values(array_unique(array_filter(array_map('intval', $res))));
    }

    /**
     * Save the list of the current visitor
     *
     * @since 1.0.9
     * @param array $table_data posts IDs
     * @return void
     */
    private function set_user_data($table_data) {
        $table_data = array_values(array_unique(array_filter(array_map('intval', (array) $table_data))));

        //a logged in user keeps the list in the profile, a visitor in own storage
        if (is_user_logged_in()) {
            update_user_meta(get_current_user_id(), $this->storage_key, $table_data);
        } else {
            $this->storage->set_val($this->storage_key, json_encode($table_data));
        }
    }

    /**
     * Get table HTML by ajax
     *
     * @since 1.0.0  
     * 
     * @return string table HTML
     */
    public function get_table() {

        // ids arrive as a comma separated list of post IDs
        $ids = '';
        if (isset($_REQUEST['ids']) AND !empty($_REQUEST['ids'])) {
            $ids = implode(',', array_filter(array_map('intval', explode(',', sanitize_text_field(wp_unslash($_REQUEST['ids']))))));
        }

        // created by tableon_helper.create_id() in compare.js
        $table_html_id = isset($_REQUEST['table_html_id']) ? TABLEON_HELPER::sanitize_html_id(wp_unslash($_REQUEST['table_html_id'])) : '';
        $post_type = (isset($_REQUEST['post_type']) AND is_string($_REQUEST['post_type'])) ? sanitize_key($_REQUEST['post_type']) : '';

        // skin is used to build a file path: only the names of existing skins pass
        $skin = '';
        if (isset($_REQUEST['skin']) AND is_string($_REQUEST['skin'])) {
            $skin = tableon()->skins->sanitize_skin(sanitize_text_field(wp_unslash($_REQUEST['skin'])));
        }

        // the payload is JSON, compare.js reads it with response.json()
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get() returns the JSON payload assembled by draw_table_data()
        die($this->get($table_html_id, $post_type, false, ['ids' => $ids], $skin));
    }

    /**
     * Add one post for compare by ajax
     *
     * @since 1.0.0  
     * 
     * @return output string
     */
    public function add() {
        $table_data = $this->get_user_data();
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        // Only posts the visitor may see in a table can be stored, and only a changed list is written
        if (tableon_can_read_post($post_id, false) AND !in_array($post_id, $table_data, true)) {
            $table_data[] = $post_id;
            $this->set_user_data($table_data);
        }

        wp_send_json($this->get_user_data());
    }

    /**
     * Delete one compared post by ajax
     *
     * @since 1.0.0  
     * 
     * @return output string
     */
    public function delete() {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        $table_data = $this->get_user_data();

        if (in_array($post_id, $table_data, true)) {
            $this->set_user_data(array_diff($table_data, [$post_id]));
        }

        wp_send_json($this->get_user_data());
    }

    /**
     * Add to system compared posts shortcode
     * 
     * @since 1.0.0  
     * 
     * @return void
     */
    private function add_shortcode() {

        add_shortcode('tableon_compare', function($args) {

            if (!function_exists('tableon')) {
                return;
            }

            tableon()->include_assets();

            $args = (array) $args;

            if (!isset($args['columns'])) {
                $args['columns'] = TABLEON_Settings::get($this->setting_key);
            }

            if (isset($args['table_id'])) {
                $args['id'] = intval($args['table_id']);
            }

            //***

            $table_html_id = uniqid('t');

            $skin = '';
            if (isset($args['skin'])) {
                $skin = tableon()->skins->sanitize_skin($args['skin']);
            }

            $post_type = 'post';
            if (isset($args['post_type'])) {
                $post_type = sanitize_key(strval($args['post_type']));
            }

            $args['post_type'] = $post_type;

            add_action('wp_print_footer_scripts', function () use ($table_html_id, $args, $post_type, $skin) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->get() returns prepared table markup built by render_html()/draw_table_data()
                echo $this->get($table_html_id, $post_type, true, $args, $skin);
            });

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
            return TABLEON_HELPER::render_html('views/table.php', array(
                        'table_html_id' => $table_html_id,
                        'table_id' => 0,
                        'post_type' => $post_type,
                        'style' => boolval($skin) ? tableon()->skins->get_theme_css($skin, $table_html_id) : '',
                        'hide_text_search' => true,
                        'action' => $this->action
            ));
        });

        //+++

        add_shortcode('tableon_compare_btn', function($args) {

            wp_enqueue_script('tableon-compare', TABLEON_COMPARE_LINK . 'assets/js/compare.js', [], TABLEON_COMPARE_VERSION);
            wp_enqueue_style('tableon-compare', TABLEON_COMPARE_LINK . 'assets/css/compare.css', [], TABLEON_COMPARE_VERSION);

            $args = (array) $args;
            $unique_id = uniqid('gp');

            // comma separated list of post IDs
            $ids = '';
            if (isset($args['ids']) AND !empty($args['ids'])) {
                $ids = implode(',', array_filter(array_map('intval', explode(',', strval($args['ids'])))));
            }

            $title = esc_html__('to Compare', 'posts-table-filterable');
            if (isset($args['title']) AND !empty($args['title'])) {
                $title = esc_html(strval($args['title']));
            }

            $popup_title = esc_html__('Compare Posts', 'posts-table-filterable');
            if (isset($args['popup_title']) AND !empty($args['popup_title'])) {
                $popup_title = wp_strip_all_tags(strval($args['popup_title']));
            }

            $help_title = '';
            if (isset($args['help_title'])) {
                $help_title = TABLEON_Vocabulary::get($args['help_title']);
                $help_title = trim($help_title, '"');
                $help_title = wp_strip_all_tags(trim($help_title, "'"));
                unset($args['help_title']);
            }

            $help_link = '';
            if (isset($args['help_link'])) {
                $help_link = esc_url_raw(strval($args['help_link']));
                unset($args['help_link']);
            }

            $skin = '';
            if (isset($args['skin'])) {
                $skin = tableon()->skins->sanitize_skin($args['skin']);
            }

            $post_type = 'post';
            if (isset($args['post_type'])) {
                $post_type = sanitize_key(strval($args['post_type']));
            }

            // every argument is JSON with hex flags, so nothing can leave the JS call after the attribute is HTML-decoded
            $popup_args = [$ids, $popup_title, $help_title, $help_link, $skin, $post_type];

            return TABLEON_HELPER::draw_html_item('a', [
                        'href' => 'javascript: tableon_compare.call_popup(' . implode(',', array_map(['TABLEON_HELPER', 'js_value'], $popup_args)) . '); void(0);',
                        'class' => isset($args['css_class']) ? TABLEON_HELPER::sanitize_html_classes(strval($args['css_class'])) : ''
                            ], $title);
        });
    }
}

new TABLEON_Compare();




