<?php
/*
Plugin Name: Fotki Media Bot
Plugin URI: https://agency.fotki.com/wordpress-plugins/fotki-media-bot/
Description: Fotki Media Bot allows saves your media from your chats (currently we only support Telegram messenger) to WordPress. It also creates daily posts in your Posts and puts your media there. This plugin is in beta, please report to us any issues, we will try to take care of them.
Version: 0.6
Author: FotkiAgency
Author URI: https://agency.fotki.com/
License: GPLv2 or later
*/

if (!defined('ABSPATH')) exit; // Exit if accessed directly

require_once 'class.telegram.php';
require_once 'class.list-table.php';

if (!class_exists('FotkiMediaBot')) {
    register_activation_hook(__FILE__, ['FotkiMediaBot', 'fmb_install']);
    //register_deactivation_hook(__FILE__, ['FotkiMediaBot', 'on_deactivation']);
    register_uninstall_hook(__FILE__, ['FotkiMediaBot', 'fmb_uninstall']);

    class FotkiMediaBot
    {
        private static $_instance = NULL;

        const FOTKI_MEDIA_BOT_NAME = 'Fotki Media Bot';
        const FOTKI_MEDIA_BOT_PREFIX = 'fotki_media_bot_';
        const FOTKI_MEDIA_BOT_SLUG = 'fotki-media-bot';
        const FOTKI_MEDIA_BOT_DB_VERSION = '1.0';
        const FOTKI_MEDIA_BOT_BOTS_TABLE_NAME = 'fotki_media_bots';
        const FOTKI_MEDIA_BOT_STORE_BOTS_IN_OPTIONS = true;

        public static function get_instance()
        {
            if (NULL === self::$_instance) {
                self::$_instance = new self();
            }
            return (self::$_instance);
        }

        public function __construct()
        {
            add_filter('query_vars', [$this, 'fmb_query_vars']);
            add_action('parse_request', [$this, 'fmb_parse_request']);

            add_shortcode('fotki_media_bot', [$this, 'fmb_shortcode']);

            if (is_admin()) {
                add_action('admin_menu', [$this, 'fmb_page_links']);

                add_filter('attachment_fields_to_edit', [$this, 'add_image_attachment_fields_to_edit'], 10, 2);

                add_action('admin_enqueue_scripts', [$this, 'register_plugin_js_and_styles']);
            }

            add_action('wp_ajax_fmb_store_media_type_options', [$this, 'store_media_type_options_ajax']);
        }

        public static function fmb_install()
        {
            global $wpdb;

            if (is_ssl() === false) {
                echo "For security reasons, Fotki Media Bot requires site working on HTTPS protocol. Please contact your hosting provider to switch on HTTPS on your site.";
                exit;
            }

            if (self::FOTKI_MEDIA_BOT_STORE_BOTS_IN_OPTIONS === false) {
                $charset_collate = $wpdb->get_charset_collate();

                $bots_table_name_with_prefix = $wpdb->prefix . self::FOTKI_MEDIA_BOT_BOTS_TABLE_NAME;

                if ($wpdb->get_var('show tables like \'' . $bots_table_name_with_prefix . '\'') !== $bots_table_name_with_prefix) {

                    $sql = 'CREATE TABLE ' . $bots_table_name_with_prefix . ' 
                                (
                                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                                    service tinytext NOT NULL,
                                    token text NOT NULL,
                                    text text NOT NULL,
                                    callback_id varchar(100) DEFAULT \'\' NOT NULL,
                                    PRIMARY KEY  (id)
                                ) ' . $charset_collate;

                    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
                    dbDelta($sql);

                    add_option(self::FOTKI_MEDIA_BOT_PREFIX . 'db_version', self::FOTKI_MEDIA_BOT_DB_VERSION);
                }
            }

            # for best security we need do random url for callback
            $callback_id = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'callback_id');

            if (empty($callback_id)) {
                $new_callback_id = strtolower(wp_generate_password(8, false, false));
                add_option(self::FOTKI_MEDIA_BOT_PREFIX . 'callback_id', $new_callback_id);
            }
        }

        public static function fmb_uninstall()
        {
            global $wpdb;

            // if we have some bots then need disable this bots that they not send to site anything
            $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

            if (!empty($bots)) {
                foreach ($bots as &$bot) {
                    foreach ($bot as $key => $value) {
                        if ($key === 'fmb_bot_token') {
                            FotkiMediaBot_Telegram::delete_webhook($value);
                        }
                    }
                }
            }

            // drop table if exists
            $sql = 'DROP TABLE IF EXISTS ' . $wpdb->prefix . self::FOTKI_MEDIA_BOT_BOTS_TABLE_NAME;
            $wpdb->query($sql);

            // find all options created by plugin and remove them all
            $all_options = wp_load_alloptions();

            foreach ($all_options as $name => $value) {
                if (stristr($name,self::FOTKI_MEDIA_BOT_PREFIX)) {
                    delete_option($name);
                }
            }
        }

        public function fmb_page_links()
        {
            $menu_slug_prefix = plugin_dir_path(__FILE__);

            add_menu_page(
                __('Fotki Media Bot', self::FOTKI_MEDIA_BOT_SLUG), // page title
                __('Fotki Media Bot', self::FOTKI_MEDIA_BOT_SLUG), // menu title
                'manage_options', // capability
                $menu_slug_prefix, // menu slug
                [$this, 'fmb_main_page'], // function
                'dashicons-smiley' // icon url
            );

            add_submenu_page(
                $menu_slug_prefix, // parent slug
                __('Bots', self::FOTKI_MEDIA_BOT_SLUG), // page title
                __('Bots', self::FOTKI_MEDIA_BOT_SLUG), // menu title
                'manage_options', // capability
                $menu_slug_prefix, // menu slug
                [$this, 'fmb_main_page'] // function
            );

            add_submenu_page(
                $menu_slug_prefix,
                __('Log', self::FOTKI_MEDIA_BOT_SLUG),
                __('Log', self::FOTKI_MEDIA_BOT_SLUG),
                'manage_options',
                $menu_slug_prefix.'/bot_logs',
                [$this, 'fmb_bot_logs']
            );
        }

        public function fmb_query_vars($query_vars)
        {
            $query_vars[] = 'fotki_media_bot';
            $query_vars[] = 'callback_id';
            $query_vars[] = 'token';
            return $query_vars;
        }

        public function fmb_parse_request($query)
        {
            if (!empty($query->query_vars['fotki_media_bot']) && !empty($query->query_vars['callback_id']) && !empty($query->query_vars['token'])) {
                $this->accept_incoming_request();
                exit;
            }

            return;
        }

        public function accept_incoming_request() {
            require_once 'class.incoming-data.php';
            FotkiMediaBot_IncomingData::init_data();
        }

        public function register_plugin_js_and_styles() {
            wp_register_style(self::FOTKI_MEDIA_BOT_SLUG.'-main-css',plugin_dir_url(__FILE__) . 'admin/css/fotki_media_bot.css');
            wp_enqueue_style(self::FOTKI_MEDIA_BOT_SLUG.'-main-css');

            wp_register_script(self::FOTKI_MEDIA_BOT_SLUG.'-main-js', plugin_dir_url(__FILE__) . 'admin/js/fotki_media_bot.js', ['jquery'], '', TRUE);
            wp_localize_script(self::FOTKI_MEDIA_BOT_SLUG.'-main-js', 'fotki_media_bot_data', ['ajax_url' => admin_url('admin-ajax.php')]);
            wp_enqueue_script(self::FOTKI_MEDIA_BOT_SLUG.'-main-js');
        }

        function store_media_type_options_ajax() {
            $debug = [];
            $success = 0;

            $bot_token = !empty($_POST['bot_token']) ? sanitize_text_field($_POST['bot_token']) : '';
            $media_type = !empty($_POST['media_type']) ? sanitize_text_field($_POST['media_type']) : '';
            $status = !empty($_POST['status']) ? sanitize_text_field($_POST['status']) : '';

            if (!empty($bot_token) && !empty($media_type)) {

                if ($media_type === 'photos' || $media_type === 'videos') {

                    $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

                    if (!empty($bots)) {

                        $i = 0;

                        foreach ($bots as &$bot) {
                            foreach ($bot as $key => $value) {
                                if ($key === 'fmb_bot_token' && $value === $bot_token) {
                                    $bots[$i]['fmb_bot_not_save_media_types'][$media_type] = $status;
                                }
                            }
                            $i++;
                        }

                        if (update_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots', $bots)) {
                            $success = 1;
                        } else {
                            $success = 0;
                        }
                    } else {
                        $success = 0;
                    }
                }
            } else {
                $success = 0;
            }

            die(json_encode(['success' => $success, 'messages' => $debug]));
        }

        public function fmb_main_page()
        {
            // check user capabilities
            if (!current_user_can('manage_options')) {
                return;
            }

            global $wpdb;

            if (!empty(get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'callback_id'))) {
                ?>
                <div class="wrap">
                    <h1><?php echo get_admin_page_title(); ?></h1>
                    <?php


                    if (isset($_POST['bot_submited'])) {
                        $bot_name = sanitize_text_field($_POST['bot_name']);
                        $bot_service = sanitize_text_field($_POST['bot_service']);
                        $bot_token = sanitize_text_field($_POST['bot_token']);

                        if ($bot_name && $bot_service && $bot_token) {
                            $bot_options = [
                                'fmb_bot_name' => $bot_name,
                                'fmb_bot_service' => $bot_service,
                                'fmb_bot_token' => $bot_token,
                            ];
                        }

                        $set_webhook = FotkiMediaBot_Telegram::set_webhook($bot_token, $this->get_callback_url());

                        if ($set_webhook['ok']) {
                            if (update_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots', [$bot_options])) {
                                ?>
                                <div class="updated"><p><strong><?php _e("Bot added."); ?></strong></p>
                                </div>
                                <?php
                            } else {
                                ?>
                                <div class="error"><p><strong><?php _e("Bot not saved."); ?></strong></p></div>
                                <?php
                            }
                        } else {
                            ?>
                            <div class="error"><p>
                                    <strong><?php _e("Bot not saved. Message from API: \"" . $set_webhook["description"] . "\""); ?></strong>
                                </p></div>
                            <?php
                        }

                        $this->show_bots();
                    } elseif (isset($_GET['action']) && $_GET['action'] === 'delete') {

                        if (isset($_GET['token'])) {
                            $token = sanitize_text_field($_GET['token']);
                        }

                        if (!empty($token)) {
                            $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

                            if (!empty($bots)) {

                                $i = 0;

                                foreach ($bots as &$bot) {
                                    foreach ($bot as $key => $value) {
                                        if ($key === 'fmb_bot_token' && $value === $token) {
                                            unset($bots[$i]);
                                        }
                                    }
                                    $i++;
                                }

                                if (update_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots', $bots)) {
                                    ?>
                                    <div class="updated"><p><strong><?php _e("Bot removed."); ?></strong></p>
                                    </div>
                                    <?php
                                } else {
                                    ?>
                                    <div class="error"><p><strong><?php _e("Bot not removed."); ?></strong></p></div>
                                    <?php
                                }
                            }
                        }

                        $this->show_default_main_page();
                    } elseif (isset($_GET['action']) && $_GET['action'] === 'disable_webhook') {

                        if (isset($_GET['token'])) {
                            $token = sanitize_text_field($_GET['token']);
                        }

                        if (!empty($token)) {
                            $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

                            if (!empty($bots)) {

                                $i = 0;
                                $hook_disabled = false;

                                foreach ($bots as &$bot) {
                                    foreach ($bot as $key => $value) {
                                        if ($key === 'fmb_bot_token' && $value === $token) {
                                            if (FotkiMediaBot_Telegram::delete_webhook($token)) {
                                                $hook_disabled = true;
                                            }
                                        }
                                    }
                                    $i++;
                                }

                                if ($hook_disabled) {
                                    ?>
                                    <div class="updated"><p><strong><?php _e("Weebhook disabled."); ?></strong></p>
                                    </div>
                                    <?php
                                } else {
                                    ?>
                                    <div class="error"><p><strong><?php _e("Weebhook not disabled."); ?></strong></p>
                                    </div>
                                    <?php
                                }
                            }
                        }

                        $this->show_default_main_page();
                    } elseif (isset($_GET['action']) && $_GET['action'] === 'enable_webhook') {

                        if (isset($_GET['token'])) {
                            $token = sanitize_text_field($_GET['token']);
                        }

                        if (!empty($token)) {
                            $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

                            if (!empty($bots)) {

                                $i = 0;
                                $hook_enabled = false;

                                foreach ($bots as &$bot) {
                                    foreach ($bot as $key => $value) {
                                        if ($key === 'fmb_bot_token' && $value === $token) {
                                            $set_webhook = FotkiMediaBot_Telegram::set_webhook($token, $this->get_callback_url());

                                            if ($set_webhook['ok']) {
                                                $hook_enabled = true;
                                            }
                                        }
                                    }
                                    $i++;
                                }

                                if ($hook_enabled) {
                                    ?>
                                    <div class="updated"><p><strong><?php _e("Weebhook enabled."); ?></strong></p>
                                    </div>
                                    <?php
                                } else {
                                    ?>
                                    <div class="error"><p><strong><?php _e("Weebhook not enabled."); ?></strong></p>
                                    </div>
                                    <?php
                                }
                            }
                        }

                        $this->show_default_main_page();

                    } else {
                        $this->show_default_main_page();
                    }
                    ?>


                </div>
                <?php
            } else {
                echo '<div class="wrap">There is no callback ID. Please try re-activate plugin and if problem still exist please contact us.</div>';
            }
        }

        public function fmb_feedback()
        {
            echo '<div class="wrap">';
            echo '<h1>' . get_admin_page_title() . '</h1>';

            echo '</div>';
        }

        public function fmb_bot_logs()
        {
            echo '<div class="wrap">';
            echo '<h1>' . get_admin_page_title() . '</h1>';

            $wp_debug_log_file_path = get_home_path() . 'wp-content/fotki-media-bot-' . get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'callback_id') . '.log';

            if (file_exists($wp_debug_log_file_path)) {
                $wp_debug_log_file = fopen($wp_debug_log_file_path, 'r');

                echo '<div class="card" style="max-width: none">';

                while (!feof($wp_debug_log_file)) {
                    echo esc_attr(fgets($wp_debug_log_file)) . "<br />";
                }

                fclose($wp_debug_log_file);

                echo '</div>';
            } else {
                echo "There is no $wp_debug_log_file_path file.";
            }

            echo '</div>';
        }

        public function bots_exists()
        {
            if (self::FOTKI_MEDIA_BOT_STORE_BOTS_IN_OPTIONS === true) {
                //delete_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');
                $bots = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'bots');

                if (!empty($bots[0])) {
                    return true;
                } else {
                    return false;
                }
            } else {
                global $wpdb;

                $result = $wpdb->get_row('SELECT * FROM `' . $wpdb->prefix . self::FOTKI_MEDIA_BOT_BOTS_TABLE_NAME . '`');

                if (is_null($result)) {
                    return false;
                } else {
                    return true;
                }
            }
        }

        public function show_bots()
        {
            ?>

            <p>
                Now you can chat with your Bot in Telegram Messenger and send media to it, and Bot will save these media to your WordPress Media Library. Also, you can add your Bot to any of your group chats and Bot will save to WordPress Media Library all media you send to each other on Telegram.
            </p>

            <?php
            $bots_list = new FotkiMediaBot_Bots_WP_Table();
            $bots_list->prepare_items();
            $bots_list->display();
        }

        public function show_default_main_page()
        {
            if ($this->bots_exists()) {
                $this->show_bots();
            } else {
                echo '<form action="' . esc_url($_SERVER['REQUEST_URI']) . '" method="post">';
                //echo '<p>';
                //echo 'Name<br />';
                echo '<input type="hidden" name="bot_name" pattern="[a-zA-Z0-9 ]+" value="Bot #1" size="40" />';
                //echo '</p>';
                echo '<p>';
                //echo 'Service<br />';
                echo '<input type="hidden" name="bot_service" value="Telegram" size="40" readonly="readonly" />';
                echo '<div style="color: dimgray">
                    - chat with <a href="https://telegram.me/botfather">BotFather</a> on device where you have Telegram installed, and follow a few simple steps to create a new Bot. Copy to your clipboard a "token to access the HTTP API" (will be given to you in red color).<br>
                    - send "/setprivacy" command to BotFather using a Telegram and disable privacy (without this step, Fotki Media Bot will not be able to get media from your chats).</div>
                ';
                echo '</p>';
                echo '<p>';
                echo 'Paste Token here (given to you by BotFather)<br />';
                echo '<input type="text" name="bot_token" value="' . (isset($_POST['bot_token']) ? esc_attr($_POST['bot_token']) : '') . '" size="40" />';
                echo '</p>';
                echo '<p>';
                echo '<p><input type="submit" class="button button-primary" name="bot_submited" value="Add bot"/></p>';
                echo '</form>';
            }
        }

        public function get_callback_url()
        {
            $callback_id = get_option(self::FOTKI_MEDIA_BOT_PREFIX . 'callback_id');
            $callback_url = get_site_url() . '/?fotki_media_bot=1&callback_id='.$callback_id;

            return $callback_url;
        }

        public static function fmb_check_create_post_exists()
        {
            $wp_date_format = get_option('date_format');

            if ($wp_date_format) {
                $current_date = date(get_option('date_format'), current_time('timestamp', 0));
            } else {
                $current_date = date('d.m.Y', current_time('timestamp', 0));
            }

            $post = get_page_by_title($current_date, null, 'post');

            if ($post === null) {
                $post_id = wp_insert_post(
                    [
                        'post_author' => 1,
                        'post_content' => '[fotki_media_bot]',
                        'post_content_filtered' => '',
                        'post_title' => $current_date,
                        'post_excerpt' => '',
                        'post_status' => 'publish',
                        'post_type' => 'post',
                        'comment_status' => '',
                        'ping_status' => '',
                        'post_password' => '',
                        'to_ping' => '',
                        'pinged' => '',
                        'post_parent' => 0,
                        'menu_order' => 0,
                        'guid' => '',
                        'import_id' => 0,
                        'context' => '',
                    ]
                );
            }
        }

        public function fmb_shortcode()
        {
            return $this->display_images_from_media_library();
        }


        public function get_images_from_media_library()
        {
            global $post;

            $wp_date_format = get_option('date_format');

            if ($wp_date_format) {
                $date_format = $wp_date_format;
            } else {
                $date_format = 'd.m.Y';
            }

            # if title eq date forma, took date from title, if not - take date from post_date
            # if user will create post with own date and with our shortocode, then he wanna show media for this date
            # but post date is today and will show only media for post creation date
            if ($post->post_title === $this->fmb_validate_date($post->post_title, $date_format)) {
                $parsed_date = date_parse($post->post_title);
            } else {
                $parsed_date = date_parse($post->post_date);
            }

            $args = [
                'post_type' => 'attachment',
                'post_mime_type' => 'image',
                'post_status' => 'inherit',
                'posts_per_page' => is_single() ? 0 : 5,
                'date_query' => [
                    [
                        'year' => $parsed_date['year'],
                        'month' => $parsed_date['month'],
                        'day' => $parsed_date['day'],
                    ],
                ],
                'meta_query' => [
                    [
                        'key' => '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'uploaded_by_fmb',
                        'value' => 1
                    ]
                ]
            ];

            $query_images = new WP_Query($args);

            $images = [];

            foreach ($query_images->posts as $image) {
                $images[] = $image->guid;
            }

            return $images;
        }

        public function display_images_from_media_library()
        {
            $imgs = $this->get_images_from_media_library();

            $html = '<div id="media-gallery">';

            foreach ($imgs as $img) {
                $html .= '<img src="' . esc_url($img) . '" alt="" />';
            }

            $html .= '</div>';

            return $html;
        }

        public function fmb_validate_date($date, $format = 'Y-m-d H:i:s')
        {
            $d = DateTime::createFromFormat($format, $date);
            return $d && $d->format($format) === $date;
        }

        public function add_image_attachment_fields_to_edit($form_fields, $post)
        {

            $is_media_by_fmb = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'uploaded_by_fmb', true);
            if (!empty($is_media_by_fmb)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'uploaded_by_fmb'] = [
                    'label' => __("By"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . self::FOTKI_MEDIA_BOT_NAME . '" />'
                ];
            }

            $sender_id = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'sender_id', true);
            if (!empty($sender_id)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'sender_id'] = [
                    'label' => __("Sender ID"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . esc_attr($sender_id) . '" />'
                ];
            }

            $sender_username = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'sender_username', true);
            if (!empty($sender_username)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'sender_username'] = [
                    'label' => __("Sender Username"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . esc_attr($sender_username) . '" />'
                ];
            }

            $chat_id = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'chat_id', true);
            if (!empty($chat_id)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'chat_id'] = [
                    'label' => __("Chat ID"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . esc_attr($chat_id) . '" />'
                ];
            }

            $chat_title = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'chat_title', true);
            if (!empty($chat_title)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'chat_title'] = [
                    'label' => __("Chat Title"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . esc_attr($chat_title) . '" />'
                ];
            }

            $media_type = get_post_meta($post->ID, '_' . self::FOTKI_MEDIA_BOT_PREFIX . 'media_type', true);
            if (!empty($media_type)) {
                $form_fields[self::FOTKI_MEDIA_BOT_PREFIX . 'media_type'] = [
                    'label' => __("Media type"),
                    'input' => 'html',
                    'html' => '<input type="text" readonly="readonly" value="' . esc_attr($media_type) . '" />'
                ];
            }

            return $form_fields;
        }
    }
}

FotkiMediaBot::get_instance();
