<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('TABLEON_ATTACHMENTS_PATH', plugin_dir_path(__FILE__));
define('TABLEON_ATTACHMENTS_LINK', plugin_dir_url(__FILE__));
define('TABLEON_ATTACHMENTS_VERSION', '1.0.3');

final class TABLEON_Attachments {

    public $storage_key = 'tableon_attachments';
    public $action = 'tableon_attachments';
    public $action_assoc = 'tableon_attachments_icons_associations';
    public $setting_icon_key = 'tableon_attachments_icon_width';
    private $db = null;
    public $setting_key = 'post_types';
    public $post_types = ['post'];
    private $shortcode_columns = []; //columns of the [tableon_attachments] shortcode which is drawn at the moment

    public function __construct() {
        global $wpdb;
        $this->db = $wpdb;
        
        if (!class_exists('TABLEON')) {
            return;
        }

        add_action('tableon_helper_lang', function($words) {

            $words['attachments_icons_default_associations'] = TABLEON_Vocabulary::get(esc_html__('Global default icons associations', 'posts-table-filterable'));
            $words['attachments_icons_default_assoc_info'] = TABLEON_Vocabulary::get(esc_html__('Selected icons will be attached automatically while files appending.', 'posts-table-filterable'));
            $words['select_att_icon'] = TABLEON_Vocabulary::get(esc_html__('Select attachment icon', 'posts-table-filterable'));
            $words['select_atts'] = TABLEON_Vocabulary::get(esc_html__('Select attachment(s)', 'posts-table-filterable'));
            $words['set_association'] = TABLEON_Vocabulary::get(esc_html__('Set association', 'posts-table-filterable'));

            return $words;
        });

        //add options for field type attachments
        add_action('tableon_ext_column_fields_options', function($option_key, $args) {
            $table_id = intval($args['table_id']);
            $field_id = intval($args['field_id']);
            $res = '';
            $col = tableon()->columns->get($field_id, ['field_key', 'options']);

            if ($col) {

                switch ($option_key) {
                    case 'attachment_group':

                        $selected = tableon()->columns->options->field_options->extract_from($col['options'], $option_key);
                        $res = [
                            'pid' => $table_id,
                            'title' => esc_html__('Group', 'posts-table-filterable'),
                            'value' => TABLEON_HELPER::draw_select([
                                'class' => 'tableon-columns-field-option',
                                'data-table-id' => $table_id,
                                'data-field-id' => $field_id,
                                'data-key' => $option_key
                                    ], $this->get_groups_set(), $selected),
                            'notes' => esc_html__('What group of attachments show. Not selected means all attachments from post metabox TABLEON Attachments will be shown.', 'posts-table-filterable'),
                        ];

                        break;

                    case 'attachment_in_popup':

                        $is_checked = tableon()->columns->options->field_options->extract_from($col['options'], $option_key);
                        $res = [
                            'pid' => $table_id,
                            'title' => esc_html__('In popup', 'posts-table-filterable'),
                            'value' => TABLEON_HELPER::draw_switcher($option_key, $is_checked, $table_id . '_' . $field_id, 'tableon_save_table_column_field_option'),
                            'notes' => esc_html__('Should the attachments be shown in the popup or directly in the table cell.', 'posts-table-filterable'),
                        ];

                        break;

                    case 'attachment_icon_width':

                        $res = [
                            'pid' => $table_id,
                            'title' => esc_html__('Icon width', 'posts-table-filterable'),
                            'value' => TABLEON_HELPER::draw_html_item('input', [
                                'class' => 'tableon-columns-field-option',
                                'type' => 'text',
                                'value' => tableon()->columns->options->field_options->extract_from($col['options'], $option_key),
                                'data-table-id' => $table_id,
                                'data-field-id' => $field_id,
                                'data-key' => $option_key
                            ]),
                            'notes' => esc_html__('Attachment button icon width (px)', 'posts-table-filterable')
                        ];

                        break;
                }
            }


            return $res;
        }, 10, 2);

        add_action('tableon_include_assets', function() {

            wp_enqueue_style('tableon-attachments', TABLEON_ATTACHMENTS_LINK . 'assets/css/attachments.css', [], TABLEON_ATTACHMENTS_VERSION);
            wp_enqueue_script('tableon-attachments', TABLEON_ATTACHMENTS_LINK . 'assets/js/attachments.js', [], TABLEON_ATTACHMENTS_VERSION, true);
        }, 10);

        //***
        //add cell attachments into tableon default action tableon_default_tables
        add_filter('ext_tableon_default_tables', function($profile, $table_id, $shortcode_args) {

            $profile['attachments'] = [
                'title' => esc_html__('Attachments', 'posts-table-filterable'),
                'options' => ['attachment_group', 'attachment_in_popup', 'attachment_icon_width', 'css-background', 'css-media-hide'],
                'action' => function($post_id) use($table_id, $shortcode_args) {
                    return $this->draw_cell($post_id, $table_id, $shortcode_args);
                }
            ];

            return $profile;
        }, 10, 3);

        //***
        //for media in popup
        add_filter('tableon_show_front_attachments_in_popup', function ($what, $post_id) {
            //public popup: only posts the visitor may see
            $post_id = intval($post_id);
            if (!tableon_can_read_post($post_id)) {
                return '';
            }
            $table_html_id = 'tableon_attachments_in_popup';

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
            $res = TABLEON_HELPER::render_html('views/table.php', array(
                'table_html_id' => $table_html_id,
                'hide_text_search' => true,
                'classes' => 'tableon-data-table-self-call'
            ));

            $skin = '';
            if (isset($what['skin'])) {
                $skin = tableon()->skins->sanitize_skin($what['skin']);
            }

            $group = -1;
            if (isset($what['group'])) {
                $group = intval($what['group']);
            }

            return $res . $this->get_front($post_id, isset($what['table_id']) ? intval($what['table_id']) : 0, $table_html_id, $group, [], ['skin' => $skin]);
        }, 10, 2);

        add_filter('tableon_allowed_popup_actions', function ($actions) {
            $actions[] = 'tableon_show_front_attachments_in_popup';
            return $actions;
        });

        //***

        $this->add_shortcode();

        //***

        add_action('tableon_extend_settings', function ($rows) {

            $rows[] = [
                'id' => 0,
                'title' => esc_html__('Attachment icon width', 'posts-table-filterable'),
                'value' => [
                    'value' => TABLEON_Settings::get($this->setting_icon_key),
                    'custom_field_key' => $this->setting_icon_key
                ],
                'notes' => esc_html__('Default attachment button icon width (px)', 'posts-table-filterable')
            ];


            $options = get_post_types();

            if (!empty($options)) {
                foreach ($options as $key => $value) {
                    if (in_array($value, ['revision', 'nav_menu_item', 'custom_css', 'customize_changeset',
                                'oembed_cache', 'user_request', 'wp_block', 'product_variation', 'shop_order',
                                'shop_order_refund', 'shop_coupon'])) {
                        unset($options[$key]);
                    }
                }
            }

            $rows[] = [
                'id' => 0,
                'title' => esc_html__('Attachments post types', 'posts-table-filterable'),
                'value' => [
                    'value' => TABLEON_HELPER::draw_select([
                        'class' => 'tableon-multiple-select',
                        'multiple' => '',
                        'data-action' => 'tableon_save_settings_field',
                        'data-values' => TABLEON_Settings::get($this->setting_key)
                            ], $options, $this->post_types),
                    'custom_field_key' => $this->setting_key
                ],
                'notes' => esc_html__('For what post types use attachments extension. Default: post.', 'posts-table-filterable')
            ];

            return $rows;
        }, 10, 1);

        add_action('tableon_extend_settings_default', function ($defaults) {
            $defaults[$this->setting_icon_key] = 30;
            $defaults[$this->setting_key] = 'post';
            return $defaults;
        }, 10, 1);

        //***

        add_action('init', array($this, 'init'), 999);
    }

    public function get_allowed_post_types() {
        //the setting is a comma separated list of post types, a value which is not a post type is ignored
        $selected = array_filter(array_map('sanitize_key', explode(',', strval(TABLEON_Settings::get($this->setting_key)))), 'post_type_exists');

        if (empty($selected)) {
            $selected = ['post'];
        }

        return array_values($selected);
    }

    /**
     * Hook init
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function init() {

        if (!class_exists('TABLEON_HELPER')) {
            return;
        }

        //post types are registered and the settings defaults are known by now
        $this->post_types = $this->get_allowed_post_types();


        if (TABLEON_HELPER::can_manage_data()) {
            $this->add_table_profile();
        }

        $this->add_table_in_popup_profile();
        add_action('wp_ajax_tableon_get_table_attachments', array($this, 'get_table'));
        add_action('wp_ajax_tableon_add_table_attachments', array($this, 'add'));
        add_action('wp_ajax_tableon_delete_table_attachments', array($this, 'delete'));
        add_action('wp_ajax_tableon_update_attachment', array($this, 'update'));
        add_action('wp_ajax_tableon_get_attachments_icons_associations', array($this, 'get_attachments_icons_associations'));
        add_action('wp_ajax_tableon_update_association', array($this, 'update_association'));

        global $pagenow;

        if ($pagenow == 'post.php' AND isset($_GET['post']) AND in_array(get_post_type(intval($_GET['post'])), $this->post_types, true)) {

            add_action('add_meta_boxes', array($this, 'add_meta_box'), 999);

            wp_enqueue_style('tableon-growls', TABLEON_ASSETS_LINK . 'css/growls.css', [], TABLEON_ATTACHMENTS_VERSION);
            wp_enqueue_style('data-table-23', TABLEON_ASSETS_LINK . 'js/data-table-23/data-table-23.css', [], TABLEON_ATTACHMENTS_VERSION);

            wp_enqueue_script('data-table-23', TABLEON_ASSETS_LINK . 'js/data-table-23/data-table-23.js', [], TABLEON_ATTACHMENTS_VERSION, true);
            wp_enqueue_script('tableon-helper', TABLEON_ASSETS_LINK . 'js/helper.js', [], TABLEON_ATTACHMENTS_VERSION, true);
            wp_enqueue_script('tableon-generated-tables', TABLEON_ASSETS_LINK . 'js/admin/generated-tables.js', ['data-table-23'], TABLEON_ATTACHMENTS_VERSION, true);

            wp_enqueue_script('tableon-alasql', TABLEON_ASSETS_LINK . 'js/alasql.min.js', [], '0.5.5', true);

            wp_enqueue_style('tableon-popup-23', TABLEON_ASSETS_LINK . 'css/popup-23.css', [], TABLEON_ATTACHMENTS_VERSION);
            wp_enqueue_script('popup-23', TABLEON_ASSETS_LINK . 'js/popup-23.js', [], TABLEON_ATTACHMENTS_VERSION);

            add_action('admin_print_footer_scripts', function () {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
                echo TABLEON_HELPER::render_html('views/popup.php');
            });

            wp_enqueue_style('tableon-attachments-admin', TABLEON_ATTACHMENTS_LINK . 'assets/css/attachments-admin.css', [], TABLEON_ATTACHMENTS_VERSION);
            wp_enqueue_script('tableon-attachments-admin', TABLEON_ATTACHMENTS_LINK . 'assets/js/attachments-admin.js', [], TABLEON_ATTACHMENTS_VERSION, true);

            // Must match the script handle enqueued just above, or the localized data is dropped.
            tableon()->wp_localize_script('tableon-attachments-admin');
        }
    }

    /**
     * Hook add_meta_box
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function add_meta_box() {
        global $post;
        if (is_object($post) AND in_array($post->post_type, $this->post_types, true) AND TABLEON_HELPER::can_manage_data()) {
            add_meta_box('tableon-attachments', esc_html__('TABLEON Attachments', 'posts-table-filterable'), function () {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
                echo TABLEON_HELPER::render_html(TABLEON_ATTACHMENTS_PATH . 'views/meta-box.php', [
                    'post_id' => isset($_GET['post']) ? intval($_GET['post']) : 0
                        ], false);
            }, $post->post_type);
        }
    }

    /**
     * Admin part table profile
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function add_table_profile() {
        add_action($this->action, function () {
            return apply_filters("{$this->action}_profile_extend", [
                0 => [
                    'post_type_fixed' => FALSE
                ],
                'move' => [
                    'title' => esc_html__('Move', 'posts-table-filterable'),
                    'action' => function($att, $post_id) {
                        return TABLEON_HELPER::draw_html_item('img', [
                                    'src' => TABLEON_ASSETS_LINK . 'img/move.png',
                                    'width' => 20,
                                    'alt' => esc_html__('drag and drope', 'posts-table-filterable'),
                                    'class' => 'tableon-tr-drag-and-drope'
                        ]);
                    }
                ],
                'title' => [
                    'title' => esc_html__('Title', 'posts-table-filterable'),
                    'editable' => 'textinput',
                    //'order' => 'asc',
                    'action' => function ($att, $post_id) {
                        return esc_html(TABLEON_Vocabulary::get(get_post_field('post_title', intval($att['id']))));
                    }
                ],
                'type' => [
                    'title' => esc_html__('Type', 'posts-table-filterable'),
                    'action' => function ($att, $post_id) {
                        return esc_html(get_post_field('post_mime_type', intval($att['id'])));
                    }
                ],
                'group' => [
                    'title' => esc_html__('Group', 'posts-table-filterable'),
                    //'order' => 'asc',
                    'editable' => 'select',
                    'action' => function($att, $post_id) {
                        return TABLEON_HELPER::draw_select([
                                    'data-action' => 'tableon_update_attachment',
                                    'data-additional' => json_encode(['post_id' => intval($post_id)])
                                        ], $this->get_groups_set(), isset($att['group']) ? intval($att['group']) : 0);
                    }
                ],
                'icon' => [
                    'title' => esc_html__('Icon', 'posts-table-filterable'),
                    'action' => function($att, $post_id) {
                        return TABLEON_HELPER::draw_html_item('a', [
                                    'href' => 'javascript: void(0);',
                                    'onclick' => 'javascript: tableon_attachments.change_icon(' . intval($att['id']) . ', this)',
                                    'title' => esc_html__('click to change icon', 'posts-table-filterable')
                                        ], TABLEON_HELPER::draw_html_item('img', [
                                            'src' => apply_filters('tableon_attachment_download_btn_img', $this->__get_att_icon_url($post_id, intval($att['id'])), intval($att['id'])),
                                            'width' => intval(TABLEON_Settings::get($this->setting_icon_key)),
                                            'alt' => ''
                        ]));
                    }
                ],
                'actions' => [
                    'title' => esc_html__('Actions', 'posts-table-filterable'),
                    'action' => function($att, $post_id) {
                        return TABLEON_HELPER::draw_html_item('a', [
                                    'href' => admin_url('post.php?post=' . intval($att['id']) . '&action=edit'),
                                    'target' => '_blank',
                                    'class' => 'button',
                                        ], '<span class="dashicons-before dashicons-welcome-view-site"></span>') . '&nbsp;' . TABLEON_HELPER::draw_html_item('a', [
                                    'href' => 'javascript: tableon_attachments.delete(' . intval($att['id']) . ');void(0);',
                                    'class' => 'button tableon-dash-btn-single',
                                    'title' => esc_html__('delete', 'posts-table-filterable')
                                        ], '<span class="dashicons-before dashicons-no"></span>');
                    }
                ]
                    ]
            );
        });
    }

    /**
     * Front part table profile
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function add_table_in_popup_profile() {
        add_action("{$this->action}_in_popup", function () {

            return apply_filters("{$this->action}_in_popup_profile_extend", [
                0 => [
                    'post_type_fixed' => FALSE
                ],
                'title' => [
                    'title' => esc_html__('Title', 'posts-table-filterable'),
                    'order' => 'asc',
                    'action' => function ($att, $post_id) {
                        return esc_html(TABLEON_Vocabulary::get(get_post_field('post_title', intval($att['id']))));
                    }
                ],
                'type' => [
                    'title' => esc_html__('Type', 'posts-table-filterable'),
                    'action' => function ($att, $post_id) {
                        return esc_html(get_post_field('post_mime_type', intval($att['id'])));
                    }
                ],
                'file' => [
                    'title' => esc_html__('File', 'posts-table-filterable'),
                    'action' => function ($att, $post_id) {
                        $a = get_post(intval($att['id']));
                        if (!is_object($a)) {
                            return '';
                        }

                        $type = explode('/', $a->post_mime_type);
                        $res = '';
                        switch ($type[0]) {
                            case 'audio':
                                $res = $this->get_audio_representation($post_id, $a);
                                break;

                            default:
                                $res = $this->get_file_representation($post_id, $a);
                                break;
                        }

                        return $res;
                    }
                ],
                'description' => [
                    'title' => esc_html__('Description', 'posts-table-filterable'),
                    'action' => function ($att, $post_id) {
                        return wp_kses_post(TABLEON_Vocabulary::get(get_post_field('post_content', intval($att['id']))));
                    }
                ]
                    ]
            );
        });
    }

    /**
     * Get groups
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function get_groups_set() {
        $arr = [
            -1 => esc_html__('not selected', 'posts-table-filterable')
        ];

        for ($i = 1; $i <= 10; $i++) {
            $arr[$i] = $i;
        }

        return $arr;
    }

    /**
     * Preparing data for tables
     *
     * @since 1.0.0
     * @param int $post_id
     * @param string $profile_hook
     * @param int $table_id table ID
     * @param int $allow_group
     * @param array $columns
     * @return array
     */
    private function prepare_table_data($post_id, $profile_hook, $table_id = 0, $allow_group = -1, $columns = []) {

        if (!tableon_can_read_post($post_id)) {
            return [];
        }

        $table_data = [];
        $attachments = $this->get_data($post_id);
        $allow_group = intval($allow_group);

        //ordering by position
        if (!empty($attachments)) {
            usort($attachments, function ($a, $b) {
                return intval($a['pos'] > $b['pos']);
            });
        }

        //***

        $profile = apply_filters($profile_hook, NULL);
        $options = [];

        if ($table_id > 0) {
            $options = TABLEON_HELPER::array_value(tableon()->columns->get_by_field_key($table_id, 'attachments'), 'options');
            if (!empty($options)) {
                $options = json_decode($options, true);
            }
        }

        if (!empty($attachments)) {
            if ($allow_group === -1) {
                if (isset($options['attachment_group'])) {
                    $allow_group = intval($options['attachment_group']);
                }
            }

            //***

            foreach ($attachments as $att) {

                if (!isset($att['group'])) {
                    $att['group'] = -1;
                }

                if ($allow_group !== -1) {
                    if (intval($att['group']) !== $allow_group) {
                        continue;
                    }
                }

                //***

                if (intval($att['id']) > 0 AND is_array($profile)) {
                    $att['id'] = intval($att['id']);
                    $tmp = [];
                    $tmp['pid'] = $att['id'];
                    $tmp['pos'] = intval($att['pos']);
                    foreach (array_keys($profile) as $key) {
                        if ($key === 0) {
                            continue;
                        }

                        if ($columns) {
                            if (!in_array($key, $columns)) {
                                continue;
                            }
                        }

                        if (isset($profile[$key]['action'])) {
                            $tmp[$key] = $profile[$key]['action']($att, $post_id);
                        }
                    }

                    $table_data[] = $tmp;
                }
            }
        }

        return $table_data;
    }

    /**
     * Common security gate for all AJAX handlers of this extension
     *
     * @since 1.0.9
     * @param int $post_id object which is going to be affected, 0 - skip object check
     * @return void dies on failure
     */
    private function check_access($post_id = 0) {

        if (!is_user_logged_in()) {
            wp_die('0', '', array('response' => 403));
        }

        if (!isset($_REQUEST['wp_nonce']) OR !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['wp_nonce'])), 'tableon')) {
            wp_die('0', '', array('response' => 403));
        }

        if (!TABLEON_HELPER::can_manage_data()) {
            wp_die('0', '', array('response' => 403));
        }

        // object level authorization
        if ($post_id > 0 AND !current_user_can('edit_post', $post_id)) {
            wp_die('0', '', array('response' => 403));
        }
    }

    /**
     * Attachments can be kept only for the post types selected in the plugin settings
     *
     * @since 1.0.9
     * @param int $post_id
     * @return boolean
     */
    private function is_post_allowed($post_id) {
        return $post_id > 0 AND in_array(get_post_type($post_id), $this->post_types, true);
    }

    /**
     * Generate HTML table on admin side in meta box
     *
     * @since 1.0.0
     *
     * @return output string
     */
    public function get_table() {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        $this->check_access($post_id);
        $table_id = isset($_REQUEST['table_id']) ? TABLEON_HELPER::sanitize_html_id(wp_unslash($_REQUEST['table_id'])) : '';

        $table_data = $this->prepare_table_data($post_id, $this->action);

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside draw_table_data()
        die(tableon()->draw_table_data([
                'mode' => 'json',
                'action' => $this->action,
                'per_page_position' => 't',
                'per_page_sel_position' => 't',
                'per_page' => 10,
                'table_data' => $table_data,
                'use_flow_header' => 0
                ], $table_id, FALSE));
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Generate HTML table on front side by shortcode
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_front($post_id, $table_id = 0, $table_html_id = 0, $group = -1, $columns = [], $args = []) {

        if (!tableon_can_read_post($post_id)) {
            return '';
        }

        $skin = '';

        if (isset($args['skin'])) {
            $skin = tableon()->skins->sanitize_skin($args['skin']);
        }

        return tableon()->draw_table_data([
                'mode' => 'json',
                'action' => "{$this->action}_in_popup",
                'flow_header' => 0,
                'per_page_position' => isset($args['per_page_position']) ? $args['per_page_position'] : 'tb',
                'per_page_sel_position' => isset($args['per_page_sel_position']) ? $args['per_page_sel_position'] : 'none',
                'per_page' => isset($args['per_page']) ? intval($args['per_page']) : 10,
                'table_data' => $this->prepare_table_data($post_id, "{$this->action}_in_popup", $table_id, $group, $columns),
                'use_flow_header' => 0,
                'skin' => $skin,
                'style' => boolval($skin) ? tableon()->skins->get_theme_css($skin, $table_html_id) : '',
                ], $table_html_id);
    }

    /**
     * Get one post attachments data
     *
     * @since 1.0.0
     * @param int $post_id post ID
     * @return string
     */
    public function get_data($post_id) {
        $res = get_post_meta($post_id, $this->storage_key, true);

        if (!$res OR !is_array($res)) {
            $res = [];
        }

        return $res;
    }

    /**
     * Update attachment data
     *
     * @since 1.0.0
     * @param int $post_id post ID
     * @param array $new_data
     * @return void
     */
    private function update_data($post_id, $new_data) {
        update_post_meta($post_id, $this->storage_key, $new_data);
    }

    /**
     * Create new row in table for attachments on admin side
     *
     * @since 1.0.0
     *
     * @return output string
     */
    public function add() {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        $this->check_access($post_id);

        if (!$this->is_post_allowed($post_id)) {
            wp_die('0', '', array('response' => 403));
        }

        $new_raw_data = isset($_REQUEST['value']) ? json_decode(wp_unslash($_REQUEST['value']), true) : [];

        if (!empty($new_raw_data) AND is_array($new_raw_data)) {
            $data = $this->get_data($post_id);

            foreach ($new_raw_data as $v) {

                // only the numeric ID of a real media item is stored, the mime type is read from the media item itself
                $att_id = (is_array($v) AND isset($v['id'])) ? intval($v['id']) : 0;
                if ($att_id < 1 OR get_post_type($att_id) !== 'attachment') {
                    continue;
                }

                if (!isset($data[$att_id])) {
                    $data[$att_id] = [
                        'id' => $att_id,
                        'pos' => 1 - count($data),
                        'group' => -1,
                        'icon' => intval($this->get_association(strval(get_post_mime_type($att_id))))
                    ];
                }
            }

            $this->update_data($post_id, $data);
        }

        die(json_encode($this->prepare_table_data($post_id, $this->action)));
    }

    /**
     * Delete row in table for attachments on admin side
     *
     * @since 1.0.0
     *
     * @return output string
     */
    public function delete() {
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;
        $this->check_access($post_id);

        $attachment_id = isset($_REQUEST['attachment_id']) ? intval($_REQUEST['attachment_id']) : 0;
        if ($post_id > 0 AND $attachment_id > 0) {
            $data = $this->get_data($post_id);
            if (!empty($data)) {
                foreach ($data as $key => $value) {
                    if (intval($value['id']) === $attachment_id) {
                        unset($data[$key]);
                        $this->update_data($post_id, $data);
                        break;
                    }
                }
            }
        }

        die(json_encode($this->prepare_table_data($post_id, $this->action)));
    }

    /**
     * Update row in table for attachments on admin side
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function update() {

        $this->check_access();
        $field = isset($_REQUEST['field']) ? sanitize_key($_REQUEST['field']) : '';
        $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;

        switch ($field) {
            case 'title':
                // here post_id holds the attachment ID because of the general tables functionality
                $attachment_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;

                // only real media items may be renamed here, never pages or posts
                if ($attachment_id < 1 OR get_post_type($attachment_id) !== 'attachment') {
                    wp_die('0', '', array('response' => 403));
                }

                // object level capability check
                if (!current_user_can('edit_post', $attachment_id)) {
                    wp_die('0', '', array('response' => 403));
                }

                wp_update_post([
                    'ID' => $attachment_id,
                    'post_title' => isset($_REQUEST['value']) ? sanitize_text_field(wp_unslash($_REQUEST['value'])) : ''
                ]);
                break;
            case 'group':
                // here the top level post_id holds the attachment ID because of the standard general tables functionality
                $attachmen_id = $post_id;

                $additional = isset($_REQUEST['additional']) ? json_decode(wp_unslash($_REQUEST['additional']), true) : array();
                $post_id = (is_array($additional) AND isset($additional['post_id'])) ? intval($additional['post_id']) : 0;

                if (!$this->is_post_allowed($post_id) OR !current_user_can('edit_post', $post_id)) {
                    wp_die('0', '', array('response' => 403));
                }

                if ($attachmen_id < 1) {
                    wp_die('0', '', array('response' => 403));
                }

                $data = $this->get_data($post_id);
                if (!empty($data)) {
                    foreach ($data as $key => $value) {
                        if (intval($value['id']) === $attachmen_id) {
                            $data[$key]['group'] = isset($_REQUEST['value']) ? intval($_REQUEST['value']) : -1;
                            break;
                        }
                    }
                }

                $this->update_data($post_id, $data);
                break;

            case 'pos':
                $post_id = isset($_REQUEST['post_id']) ? intval($_REQUEST['post_id']) : 0;

                if (!$this->is_post_allowed($post_id) OR !current_user_can('edit_post', $post_id)) {
                    wp_die('0', '', array('response' => 403));
                }

                $data = $this->get_data($post_id);

                $ids = isset($_REQUEST['value']) ? explode(',', sanitize_text_field(wp_unslash($_REQUEST['value']))) : array();
                if (!empty($ids)) {
                    foreach ($ids as $pos => $att_id) {
                        $att_id = intval($att_id);

                        // update position only for items which really belong to this post
                        if ($att_id > 0 AND isset($data[$att_id])) {
                            $data[$att_id]['pos'] = $pos;
                        }
                    }
                }

                $this->update_data($post_id, $data);
                break;

            case 'icon':
                $attachment_id = isset($_REQUEST['attachment_id']) ? intval($_REQUEST['attachment_id']) : 0;

                if (!$this->is_post_allowed($post_id) OR !current_user_can('edit_post', $post_id)) {
                    wp_die('0', '', array('response' => 403));
                }

                if ($post_id AND $attachment_id) {
                    $data = $this->get_data($post_id);
                    if (!empty($data)) {
                        foreach ($data as $key => $value) {
                            if (intval($value['id']) === $attachment_id) {
                                $data[$key]['icon'] = isset($_REQUEST['value']) ? intval($_REQUEST['value']) : 0;
                                break;
                            }
                        }
                    }

                    $this->update_data($post_id, $data);
                }
                break;
        }

        die(json_encode([
            'value' => isset($_REQUEST['value']) ? intval($_REQUEST['value']) : 0
        ]));
    }

    /**
     * Draw attachment cell of the table
     *
     * @since 1.0.0
     * @param int $post_id post ID
     * @param int $table_id table ID
     * @return array
     */
    public function draw_cell($post_id, $table_id, $shortcode_args = []) {
        $post_id = intval($post_id);
        $table_id = intval($table_id);

        if (!tableon_can_read_post($post_id)) {
            return '';
        }

        $attachments = $this->get_data($post_id);
        $res = '';
        $options = [];

        if ($table_id > 0) {
            $options = tableon()->get_field_options($table_id, 'attachments');
        }

        if (!empty($attachments)) {

            $show_in_cell = true;
            if (isset($options['attachment_in_popup'])) {
                $show_in_cell = !boolval($options['attachment_in_popup']);
            }

            if (isset($shortcode_args['view']) AND $shortcode_args['view'] === 'button') {
                $show_in_cell = false;
            }

            //+++

            if ($show_in_cell) {
                $res = $this->draw_cell_content($attachments, $options, $post_id);
            } else {
                $post_title = wp_strip_all_tags(get_post_field('post_title', $post_id));
                /* translators: %s: post title */
                $popup_title = sprintf(esc_html__('Attachments of post: %s', 'posts-table-filterable'), $post_title);
                $button_title = '<i class="tableon-icon">&#xe809;</i>';

                if (isset($shortcode_args['button_title'])) {
                    $button_title = esc_html(str_replace('%s', $post_title, strval($shortcode_args['button_title'])));
                }

                if (isset($shortcode_args['popup_title'])) {
                    $popup_title = wp_strip_all_tags(str_replace('%s', $post_title, strval($shortcode_args['popup_title'])));
                }

                $help_title = '';
                if (isset($shortcode_args['help_title'])) {
                    $help_title = TABLEON_Vocabulary::get($shortcode_args['help_title']);
                    $help_title = trim($help_title, '"');
                    $help_title = trim($help_title, "'");
                }

                $help_link = '';
                if (isset($shortcode_args['help_link'])) {
                    $help_link = esc_url_raw(strval($shortcode_args['help_link']));
                }

                $group = -1;
                if (isset($shortcode_args['group'])) {
                    $group = intval($shortcode_args['group']);
                }

                if (!empty($this->draw_cell_content($attachments, $options, $post_id))) {

                    $skin = '';
                    if (isset($shortcode_args['skin'])) {
                        $skin = tableon()->skins->sanitize_skin($shortcode_args['skin']);
                    } else {
                        if ($table_id > 0) {
                            $skin = strval(tableon()->skins->get($table_id));
                        }
                    }

                    // every argument is JSON with hex flags, so nothing can leave the JS call after the attribute is HTML-decoded
                    $popup_args = [
                        'tableon_show_front_attachments_in_popup',
                        ['table_id' => $table_id, 'skin' => $skin, 'group' => $group, 'not_paste' => 1],
                        strval($post_id),
                        $popup_title,
                        ['help_title' => wp_strip_all_tags($help_title), 'help_link' => $help_link]
                    ];

                    $res = TABLEON_HELPER::draw_html_item('a', [
                                'href' => 'javascript: tableon_helper.call_popup(' . implode(', ', array_map(['TABLEON_HELPER', 'js_value'], $popup_args)) . '); void(0);',
                                'class' => 'tableon-btn',
                                'title' => TABLEON_Vocabulary::get($popup_title)
                                    ], $button_title);
                } else {
                    $res = '-';
                }
            }
        }

        return $res;
    }

    /**
     * Draw attachment cell content
     *
     * @since 1.0.0
     * @param array $attachments
     * @param array $options
     * @param int $post_id post ID
     * @return array
     */
    public function draw_cell_content($attachments, $options, $post_id) {
        $res = '';

        foreach ($attachments as $att) {

            if (isset($options['attachment_group'])) {
                $allow_group = intval($options['attachment_group']);

                if (!isset($att['group'])) {
                    $att['group'] = -1;
                }

                if ($allow_group !== -1) {
                    if (intval($att['group']) !== $allow_group) {
                        continue;
                    }
                }
            }


            //***

            $a = get_post(intval($att['id']));
            if (!is_object($a)) {
                continue; //the media item was deleted
            }

            $type = explode('/', $a->post_mime_type);

            switch ($type[0]) {
                case 'audio':
                    $res .= $this->get_audio_representation($post_id, $a);
                    break;

                default:
                    $res .= $this->get_file_representation($post_id, $a);
                    break;
            }
        }

        return $res;
    }

    /**
     * How to represent document file on the front
     *
     * @since 1.0.0
     * @param int $post_id
     * @param array $attachment
     * @return string
     */
    private function get_file_representation($post_id, $attachment) {

        $attachment_url = wp_get_attachment_url($attachment->ID);

        if (!$attachment_url) {
            $attachment_url = TABLEON_ASSETS_LINK . 'img/download.png';
        }

        //+++

        if (isset($_REQUEST['table_id']) AND intval($_REQUEST['table_id']) > 0) {
            $width = tableon()->columns->options->field_options->get_option(intval($_REQUEST['table_id']), 'attachments', 'attachment_icon_width');
        } else {
            $width = TABLEON_Settings::get($this->setting_icon_key);
        }

        if (!$width) {
            $width = TABLEON_Settings::get($this->setting_icon_key);
        }

        //+++

        return TABLEON_HELPER::draw_html_item('a', [
                    'download' => '',
                    'href' => $attachment_url,
                    'title' => TABLEON_Vocabulary::get($attachment->post_title) . ' ' . TABLEON_Vocabulary::get(wp_strip_all_tags($attachment->post_content)),
                    //'target' => '_blank',
                    'class' => 'tableon-download-file'
                        ], TABLEON_HELPER::draw_html_item('img', [
                            'src' => apply_filters('tableon_attachment_download_btn_img', $this->__get_att_icon_url($post_id, $attachment->ID), $attachment->ID),
                            'width' => intval($width),
                            'alt' => wp_strip_all_tags($attachment->post_excerpt)
                ])) . ' ';
    }

    /**
     * How to represent audio file on the front
     *
     * @since 1.0.0
     * @param int $post_id
     * @param array $attachment
     * @return string
     */
    private function get_audio_representation($post_id, $attachment) {
        $attachment_url = wp_get_attachment_url($attachment->ID);

        if ($attachment_url) {
            return '<div>' . TABLEON_HELPER::draw_html_item('audio', [
                        'controls' => '',
                        'preload' => 'none',
                        'onended' => 'tableon_audio_end(this)',
                        'onplay' => 'tableon_audio_play(this)'
                            ], TABLEON_HELPER::draw_html_item('source', [
                                'src' => $attachment_url,
                                'type' => $attachment->post_mime_type
                    ])) . $this->get_file_representation($post_id, $attachment) . '</div>';
        }

        return '';
    }

    /**
     * Add to system shortcode
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function add_shortcode() {
        add_shortcode('tableon_attachments', function($args) {
            if (!function_exists('tableon')) {
                return;
            }

            tableon()->include_assets();

            $args = (array) $args;
            $post_id = 0;
            $group = -1;

            if (isset($args['group'])) {
                $group = intval($args['group']);
            }


            if (isset($args['id'])) {
                $post_id = intval($args['id']);
                unset($args['id']);
            } else {
                global $post;
                if (is_object($post)) {
                    $post_id = $post->ID;
                }
            }

            //***

            $display_as = 'table';
            if (isset($args['display_as']) AND !empty($args['display_as'])) {
                $display_as = $args['display_as'];
            }

            if (!in_array($display_as, ['table', 'icons'])) {
                $display_as = 'table';
            }

            //***

            if ($post_id > 0) {

                $res = '';

                if ($display_as === 'icons') {
                    $files = $this->prepare_table_data($post_id, "{$this->action}_in_popup", 0, $group);
                    if (!empty($files)) {
                        foreach ($files as $f) {
                            $file = get_post(intval($f['pid']));
                            if (is_object($file)) {
                                $res .= $this->get_file_representation($post_id, $file);
                            }
                        }
                    }
                }

                //+++

                if ($display_as === 'table') {

                    $table_html_id = uniqid('t');
                    $columns = [];

                    if (isset($args['columns']) AND !empty($args['columns'])) {
                        $this->shortcode_columns = $columns = array_filter(array_map('sanitize_key', explode(',', strval($args['columns']))));
                        add_filter("{$this->action}_in_popup", [$this, '__front_columns_managing']);
                    }

                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html()
                    $res = TABLEON_HELPER::render_html('views/table.php', array(
                                'table_html_id' => $table_html_id,
                                'table_id' => 0,
                                'hide_text_search' => true,
                                'action' => "{$this->action}_in_popup",
                                'style' => isset($args['skin']) ? tableon()->skins->get_theme_css($args['skin'], $table_html_id) : '',
                            )) . $this->get_front($post_id, 0, $table_html_id, $group, $columns, $args);

                    if (!empty($this->shortcode_columns)) {
                        $this->shortcode_columns = [];
                        remove_filter("{$this->action}_in_popup", [$this, '__front_columns_managing']);
                    }
                }

                return $res;
            }
        });

        //+++

        add_shortcode('tableon_attachments_btn', function($args) {
            if (!function_exists('tableon')) {
                return;
            }

            $args = (array) $args;
            tableon()->include_assets();

            $post_id = 0;
            $group = -1;

            if (isset($args['group'])) {
                $group = intval($args['group']);
            }


            if (isset($args['id'])) {
                $post_id = intval($args['id']);
                unset($args['id']);
            } else {
                global $post;
                if (is_object($post)) {
                    $post_id = $post->ID;
                }
            }


            if ($post_id > 0) {
                $args['view'] = 'button';
                return $this->draw_cell($post_id, 0, $args);
            }
        });
    }

    /**
     * Columns on fron for filter {$this->action}_in_popup
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function __front_columns_managing($profile) {
        $sorted_profile = [];

        if (is_array($profile)) {
            foreach (array_keys($profile) as $key) {
                if (!in_array($key, $this->shortcode_columns, true)) {
                    unset($profile[$key]);
                }
            }


            foreach ($this->shortcode_columns as $c) {
                if (isset($profile[$c])) {
                    $sorted_profile[$c] = $profile[$c];
                }
            }
        }

        return $sorted_profile;
    }

    /**
     * Get icon associated with doc file type
     *
     * @since 1.0.0
     * @param int $post_id post ID
     * @param int $attachment_id attachment ID
     * @return string
     */
    private function __get_att_icon_url($post_id, $attachment_id) {
        $data = $this->get_data($post_id);
        $icon_url = TABLEON_ASSETS_LINK . 'img/download.png';

        if (!empty($data)) {
            foreach ($data as $att) {
                if (intval($att['id']) === $attachment_id) {
                    if (isset($att['icon']) AND intval($att['icon']) > 0) {
                        $icon_url = wp_get_attachment_url($att['icon']);
                        if (!$icon_url) {
                            $icon_url = TABLEON_ASSETS_LINK . 'img/download.png';
                        }
                    }
                    break;
                }
            }
        }

        return $icon_url;
    }

    /**
     * Get table of icons from meta box (column Icons) by ajax
     *
     * @since 1.0.0
     *
     * @return output string
     */
    public function get_attachments_icons_associations() {

        $this->check_access();

        add_action($this->action_assoc, function () {
            return [
                0 => [
                    'post_type_fixed' => FALSE
                ],
                'title' => [
                    'title' => esc_html__('Mime type', 'posts-table-filterable'),
                    'order' => 'asc'
                ],
                'icon' => [
                    'title' => esc_html__('Default icon', 'posts-table-filterable')
            ]];
        });

        //***

        $table_html_id = isset($_REQUEST['table_html_id']) ? TABLEON_HELPER::sanitize_html_id(wp_unslash($_REQUEST['table_html_id'])) : '';
        $table_data = [];
        $association = $this->get_association();

        foreach (get_allowed_mime_types() as $mime_type) {
            $icon_url = TABLEON_ASSETS_LINK . 'img/download.png';

            if (isset($association[$mime_type]) AND $association[$mime_type] > 0) {
                $icon_url = wp_get_attachment_url($association[$mime_type]);
                if (!$icon_url) {
                    $icon_url = TABLEON_ASSETS_LINK . 'img/download.png';
                }
            }

            $table_data[] = [
                'title' => $mime_type,
                'icon' => TABLEON_HELPER::draw_html_item('a', [
                    'href' => 'javascript: void(0);',
                    'onclick' => 'javascript: tableon_attachments.change_association(' . TABLEON_HELPER::js_value(strval($mime_type)) . ',this)',
                    'title' => esc_html__('click to change', 'posts-table-filterable')
                        ], TABLEON_HELPER::draw_html_item('img', [
                            'src' => $icon_url,
                            'width' => 25
                ]))
            ];
        }

        //***
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is generated and escaped inside render_html() and draw_table_data()
        die(
            TABLEON_HELPER::render_html('views/table.php', array(
                'table_html_id' => $table_html_id,
                'hide_text_search' => false,
                'text_search_min_symbols' => 1,
                'placeholder' => '',
                'search_data_key' => 'title',
                'action' => $this->action_assoc
            )) . tableon()->draw_table_data([
                'mode' => 'json',
                'action' => $this->action_assoc,
                'orderby' => 'title',
                'order' => 'asc',
                'per_page_position' => 'b',
                'per_page_sel_position' => 'none',
                'per_page' => 5,
                'table_data' => $table_data,
                'cells_width' => '80%,20%'
                ], $table_html_id));
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Get file type association
     *
     * @since 1.0.0
     * @param string $mime_type_attachment
     * @return array|int all associations, or the icon ID of the given mime type
     */
    public function get_association($mime_type_attachment = '') {
        $res = get_option('tableon_mime_types_association', []);

        if (!is_array($res)) {
            $res = json_decode(strval($res), true);
        }

        if (!is_array($res)) {
            $res = [];
        }

        //icon of one mime type
        if (!empty($mime_type_attachment)) {
            return (isset($res[$mime_type_attachment]) AND intval($res[$mime_type_attachment]) > 0) ? intval($res[$mime_type_attachment]) : 0;
        }

        return $res;
    }

    /**
     * Update file type association
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function update_association() {

        $this->check_access();

        // this handler writes a site wide option, so it is for administrators only
        if (!current_user_can('manage_options')) {
            wp_die('0', '', array('response' => 403));
        }

        $mime_type = isset($_REQUEST['mime_type']) ? sanitize_mime_type($_REQUEST['mime_type']) : '';
        $value = isset($_REQUEST['value']) ? intval($_REQUEST['value']) : 0;

        // accept only mime types allowed by WordPress itself
        if (!$mime_type OR !in_array($mime_type, get_allowed_mime_types(), true)) {
            wp_die('0', '', array('response' => 403));
        }

        if ($value > 0 AND get_post_type($value) !== 'attachment') {
            wp_die('0', '', array('response' => 403));
        }

        $association = $this->get_association();
        $association[$mime_type] = $value;
        update_option('tableon_mime_types_association', $association);

        die(json_encode(array('value' => $value)));
    }
}

new TABLEON_Attachments();

function tableon_get_post_attachments($post_id) {
    $res = get_post_meta($post_id, 'tableon_attachments', true);

    if (!$res) {
        $res = [];
    }

    return $res;
}
