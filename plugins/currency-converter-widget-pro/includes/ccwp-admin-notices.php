<?php
/**
 * @version 1.0.10
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('CCWP_Admin_Notices')) {

    class CCWP_Admin_Notices
    {

        private static $_instance;
        private $admin_notices;
        const TYPES = 'error,warning,info,success';

        private function __construct()
        {
            $this->admin_notices = new stdClass();
            foreach (explode(',', self::TYPES) as $type) {
                $this->admin_notices->{$type} = array();
            }
            add_action('admin_notices', [ &$this, 'CCWP_admin_notice']);
            add_action('wp_ajax_CCWP_admin_hide_notice', [ &$this, 'CCWP_admin_hide_notice' ]);
        }

        public static function get_instance()
        {
            if (!(self::$_instance instanceof self)) {
                self::$_instance = new self();
            }
            return self::$_instance;
        }
        
        function CCWP_admin_hide_notice() {
            check_ajax_referer('currency-converter-widget-pro-nonce', 'security');
            $user_id = get_current_user_id();
            
            update_user_meta($user_id, 'CCWP_admin_hide_notice', time());
            
            wp_send_json_success();
        }

        function CCWP_admin_notice() {
            $user_id = get_current_user_id();
            $hide_notice = get_user_meta($user_id, 'CCWP_admin_hide_notice', true);
            
            if ($hide_notice && (time() - $hide_notice < WEEK_IN_SECONDS)) {
                return;
            } 

            echo '<div class="notice notice-info is-dismissible" id="currency-converter-widget-pro-notice">
                <div style="display:flex;padding:10px 0;">
                    <div style="margin-right:15px;">
                        <img alt="'.esc_html(CCWP_NAME).'" src="'.esc_url(CCWP_URL.'assets/admin/img/icon.svg').'" style="width:96px" loading="lazy" />
                    </div>
                    <div>
                        <h2>🥰 '.esc_html__('Please rate our free', 'currency-converter-widget-pro').' &laquo;'.esc_html(CCWP_NAME).'&raquo;</h2>
                        <hr>
                        <p>'.esc_html__('Your valuable feedback will help us improve.', 'currency-converter-widget-pro').'<br>'.esc_html__('It will only take a few minutes', 'currency-converter-widget-pro').': <a href="https://wordpress.org/support/plugin/currency-converter-widget-pro/reviews/#new-post" rel="noopener" target="_blank">'.esc_html__('Rate it now', 'currency-converter-widget-pro').'</a> 👍</p>
                        <p><a href="https://wordpress.org/support/plugin/currency-converter-widget-pro/reviews/#new-post" rel="noopener" target="_blank"><img src="'.esc_attr(CCWP_URL.'assets/admin/img/stars.png').'" alt="'.esc_attr('Rating', 'currency-converter-widget-pro').'"></a></p>
                    </div>
                </div>
            </div>';
        }

        public function info($message, $dismiss_option = false)
        {
            $this->notice('info', $message, $dismiss_option);
        }

        private function notice($type, $message, $dismiss_option)
        {
            $notice = new stdClass();
            $notice->message = $message;
            $notice->dismiss_option = $dismiss_option;

            $this->admin_notices->{$type}[] = $notice;
        }
    }
}
