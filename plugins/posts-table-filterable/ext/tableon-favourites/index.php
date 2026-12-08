<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('TABLEON_FAVOURITES_PATH', plugin_dir_path(__FILE__));
define('TABLEON_FAVOURITES_LINK', plugin_dir_url(__FILE__));
define('TABLEON_FAVOURITES_VERSION', '1.0.3');

final class TABLEON_Favourites {

    private $storage = null;
    private $storage_key = 'tableon_favourites';
    public $action = 'tableon_favourites';
    public $setting_key = 'favourites_columns';
    public $default_fields = 'id,post_title,actions';

    public function __construct() {
        
        if (!class_exists('TABLEON')) {
            return;
        }
        
        //lets plug in columns of the current profile
        global $tableon_extend_ext_profiles;
        if (!isset($tableon_extend_ext_profiles['tableon_default_tables'])) {
            $tableon_extend_ext_profiles['tableon_default_tables'] = [];
        }
        $tableon_extend_ext_profiles['tableon_default_tables'][] = "{$this->action}_profile_extend";

        //***

        $this->storage = new TABLEON_STORAGE();
        add_action('init', array($this, 'init'), 999);
        add_action('wp_ajax_tableon_get_table_favourites', array($this, 'get_table'));
        add_action('wp_ajax_nopriv_tableon_get_table_favourites', array($this, 'get_table'));

        add_action('wp_ajax_tableon_add_to_favourites', array($this, 'add'));
        add_action('wp_ajax_nopriv_tableon_add_to_favourites', array($this, 'add'));

        add_action('wp_ajax_tableon_delete_from_favourites', array($this, 'delete'));
        add_action('wp_ajax_nopriv_tableon_delete_from_favourites', array($this, 'delete'));

        //***

        add_action('tableon_helper_lang', function($words) {

            $words['my_favourites'] = TABLEON_Vocabulary::get(esc_html__('My Favourites', 'posts-table-filterable'));

            return $words;
        });

        //***

        add_action('tableon_profile_extend', function($profile, $action_name) {

            $profile['favourites'] = [
                'title' => esc_html__('Favourites', 'posts-table-filterable'),
                'options' => ['css-background', 'css-media-hide'],
                'order' => FALSE,
                'action' => function($post_id) {

                    $selected_ids = $this->get_user_data();

                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
                    return TABLEON_HELPER::render_html(TABLEON_FAVOURITES_PATH . 'views/heart.php', [
                                'post_id' => intval($post_id),
                                'selected' => in_array(intval($post_id), $selected_ids, true)
                                    ], false);
                }
            ];

            return $profile;
        }, 10, 2);

        //***

        add_action('tableon_extend_settings', function($rows) {

            $selected = explode(',', TABLEON_Settings::get($this->setting_key));
            $options = [];

            foreach ((array) apply_filters(TABLEON_Default::$action, 0, []) as $key => $value) {
                if (isset($value['title'])) {
                    if ($key === 'favourites') {
                        continue;
                    }

                    $options[$key] = $value['title'];
                }
            }

            //+++

            $rows[] = [
                'id' => 0,
                'title' => esc_html__('Favourites columns', 'posts-table-filterable'),
                'value' => [
                    'value' => TABLEON_HELPER::draw_select([
                        'class' => 'tableon-multiple-select',
                        'multiple' => '',
                        'data-action' => 'tableon_save_settings_field',
                        'data-values' => TABLEON_Settings::get($this->setting_key)
                        ], $options, $selected),
                    'custom_field_key' => $this->setting_key
                ],
                'notes' => esc_html__('Columns used in extension Favourites. Press and wait to reorder.', 'posts-table-filterable')
            ];

            return $rows;
        }, 10, 1);

        add_action('tableon_extend_settings_default', function($defaults) {
            $defaults[$this->setting_key] = $this->default_fields;
            return $defaults;
        }, 10, 1);

        //***
        //synhronize favourites with user data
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
            wp_enqueue_script('tableon-favourites', TABLEON_FAVOURITES_LINK . 'assets/js/favourites.js', [], TABLEON_FAVOURITES_VERSION);
            wp_enqueue_style('tableon-favourites', TABLEON_FAVOURITES_LINK . 'assets/css/favourites.css', [], TABLEON_FAVOURITES_VERSION);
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
        add_action($this->action, function ($args) {

            $selected_columns_keys = explode(',', TABLEON_Settings::get($this->setting_key));

            $columns = apply_filters("{$this->action}_profile_extend", [
                0 => [
                    'post_type_fixed' => FALSE
                ],
                'actions' => [
                    'title' => 'X'
                ]
                ], $selected_columns_keys);

            //***

            $selected_columns = [];
            $woo_profile = apply_filters(TABLEON::get_table_action(0), 0);

            if (!empty($columns) AND !empty($selected_columns_keys)) {
                $selected_columns[0] = $columns[0];
                foreach ($selected_columns_keys as $key) {
                    if (isset($columns[$key])) {
                        $selected_columns[$key] = $columns[$key];
                    } else {
                        $selected_columns[$key] = isset($woo_profile[$key]) ? $woo_profile[$key] : null; //key not known by the profile: empty column, as before
                    }
                }
            }

            $selected_columns['actions'] = ['title' => 'X']; //del button

            return $selected_columns;
        });
    }

    /**
     * Get user data
     *
     * Always the list of the current visitor: a list of another user is never returned
     *
     * @since 1.0.0
     * @return array posts IDs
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
     * Get table HTML
     *
     * @since 1.0.0
     * @param string $table_html_id table HTML id
     * @param string $post_type
     * @param boolean $is_shortcode
     * @param array $args
     * @return string table HTML
     */
    public function get($table_html_id, $post_type = 'post', $skin = '', $is_shortcode = false, $args = []) {
        $table_data = [];
        $table_html_id = TABLEON_HELPER::sanitize_html_id(strval($table_html_id));
        $skin = tableon()->skins->sanitize_skin($skin);
        $post_type = sanitize_key(strval($post_type));

        if (empty($post_type)) {
            $post_type = 'post';
        }

        // Always the caller's own list, never another user's
        $posts_ids = $this->get_user_data();

        //***
        //tableon_favourites_profile_extend
        $profile = apply_filters($this->action, $args);
        //at the end insert del btn
        $profile['actions'] = [
            'title' => 'X',
            'action' => function ($post_id) {
                return TABLEON_HELPER::draw_html_item('a', [
                            'href' => 'javascript: tableon_favourites.remove(' . intval($post_id) . ');void(0);',
                            'title' => esc_html__('delete', 'posts-table-filterable'),
                            'class' => 'tableon-dash-btn-single'
                                ], '<i class="tableon-icon">&#xe803;</i>');
            }
        ];

        if (!empty($posts_ids)) {
            foreach ($posts_ids as $post_id) {
                if ($post_type === get_post_type($post_id) AND tableon_can_read_post($post_id, false)) {
                    $tmp = [];
                    $tmp['pid'] = $post_id;
                    foreach ($profile as $field_key => $field) {
                        if ($field_key === 0) {
                            continue;
                        }

                        if (isset($field['action'])) {
                            $tmp[$field_key] = $field['action']($post_id);
                        }
                    }

                    $table_data[] = $tmp;
                }
            }
        }

        //***

        $table_data = [
            'mode' => 'json',
            'action' => $this->action,
            'orderby' => 'title',
            'order' => 'asc',
            'cells_width' => isset($args['cells_width']) ? $args['cells_width'] : '',
            'per_page_position' => isset($args['per_page_position']) ? $args['per_page_position'] : 't',
            'per_page_sel_position' => 'none',
            'per_page' => isset($args['per_page']) ? intval($args['per_page']) : 10,
            'compact_view_width' => isset($args['compact_view_width']) ? intval($args['compact_view_width']) : 600,
            'skin' => $skin,
            'style' => !empty($skin) ? tableon()->skins->get_theme_css($skin, $table_html_id) : '',
            'table_data' => $table_data
        ];

        if ($is_shortcode) {
            return tableon()->draw_table_data($table_data, $table_html_id);
        }

        return tableon()->draw_table_data($table_data, $table_html_id, FALSE);
    }

    /**
     * Get table HTML by ajax
     *
     * @since 1.0.0  
     * 
     * @return string table HTML
     */
    public function get_table() {

        // created by tableon_helper.create_id() in favourites.js
        $table_html_id = isset($_REQUEST['table_html_id']) ? TABLEON_HELPER::sanitize_html_id(wp_unslash($_REQUEST['table_html_id'])) : '';
        $post_type = (isset($_REQUEST['post_type']) AND is_string($_REQUEST['post_type'])) ? sanitize_key($_REQUEST['post_type']) : 'post';

        // skin is used to build a file path: only the names of existing skins pass
        $skin = '';
        if (isset($_REQUEST['skin']) AND is_string($_REQUEST['skin'])) {
            $skin = tableon()->skins->sanitize_skin(sanitize_text_field(wp_unslash($_REQUEST['skin'])));
        }

        // Argument order here is get($table_html_id, $post_type, $skin) -- this
        // extension's signature differs from the one in tableon-compare. Passing a
        // value into the 4th parameter would set $is_shortcode and make get()
        // return the table wrapped in a <div>, while favourites.js reads this
        // response with response.json() and expects the bare JSON payload.
        // the payload is JSON, favourites.js reads it with response.json()
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get() returns the JSON payload assembled by draw_table_data()
        die($this->get($table_html_id, $post_type, $skin));
    }

    /**
     * Add one favorite post by ajax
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
     * Delete one favorite post by ajax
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
     * Add to system favourites posts shortcode
     * 
     * @since 1.0.0  
     * 
     * @return void
     */
    private function add_shortcode() {
        add_shortcode('tableon_favourites', function($args) {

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

            $post_type = 'post';
            if (isset($args['post_type'])) {
                $post_type = sanitize_key(strval($args['post_type']));
            }

            $skin = isset($args['skin']) ? tableon()->skins->sanitize_skin($args['skin']) : '';

            add_action('wp_print_footer_scripts', function () use ($table_html_id, $args, $post_type, $skin) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $this->get() returns prepared table markup built by render_html()/draw_table_data()
                echo $this->get($table_html_id, $post_type, $skin, true, $args);
            });

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
            return TABLEON_HELPER::render_html('views/table.php', array(
                        'table_html_id' => $table_html_id,
                        'table_id' => 0,
                        'post_type' => $post_type,
                        'hide_text_search' => true,
                        'action' => $this->action,
                        
                        'skin' => $skin,
                        'style' => !empty($skin) ? tableon()->skins->get_theme_css($skin, $table_html_id) : '',
            ));
        });


//+++

        add_shortcode('tableon_favourites_single_btn', function($args) {

            if (!function_exists('tableon')) {
                return;
            }

            tableon()->include_assets();
            $args = (array) $args;
            $post_id = 0;

            if (isset($args['id'])) {
                $post_id = intval($args['id']);
            }

            if (!$post_id) {
                global $post;
                if (is_object($post)) {
                    $post_id = $post->ID;
                }
            }

            $popup_title = '';
            if (isset($args['popup_title'])) {
                $popup_title = TABLEON_Vocabulary::get($args['popup_title']);
                $popup_title = trim($popup_title, '"');
                $popup_title = wp_strip_all_tags(trim($popup_title, "'"));
                unset($args['popup_title']);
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

            if ($post_id > 0 AND tableon_can_read_post($post_id, false)) {
                $selected = in_array($post_id, $this->get_user_data(), true);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
                return TABLEON_HELPER::render_html(TABLEON_FAVOURITES_PATH . 'views/single.php', [
                        'post_id' => $post_id,
                        'selected' => $selected,
                        'help_link' => $help_link,
                        'help_title' => $help_title,
                        'popup_title' => $popup_title,
                        'skin' => $skin,
                        ], false);
            }
        });
    }
}

new TABLEON_Favourites();
