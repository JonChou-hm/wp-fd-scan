<?php
/*
  Plugin Name: WooCommerce Discount for Next Orders
  Plugin URI: https://www.moreaddons.com/
  Description: Pull your customers back for the next order by the help of coupon code.
  Version: 1.3.4
  Author: MoreAddons
  Author URI: https://www.moreaddons.com/
  domain : ma-dis-order-coupons
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
if(!defined('MA_DIS_NEXT_VERSION'))
{
	define ('MA_DIS_NEXT_VERSION','1.3.4');
}
if (!defined('MA_DIS_NEXT_MAIN_URL')) {
    define('MA_DIS_NEXT_MAIN_URL', plugin_dir_url(__FILE__));
}

require_once(ABSPATH . "wp-admin/includes/plugin.php");
function ma_dis_order_coupons_activation_hook() {
    //check if basic version is there
    if (is_plugin_active('ma-discount-for-next-orders/ma-discount-for-next-orders.php')) {
        add_action('admin_notices','ma_offer_pro_admin_notices', 99);
        deactivate_plugins(plugin_basename(__FILE__));
        function ma_offer_pro_admin_notices()
        {
            is_admin() && add_filter('gettext', function($translated_text, $untranslated_text, $domain)
            {
                $old = array(
                    "Plugin <strong>activated</strong>.",
                    "Selected plugins <strong>activated</strong>."
                );
                $new = "<span style='color:red'>Discount for Next Orders - Pro Version Installed</span>";
                if (in_array($untranslated_text, $old, true)) {
                    $translated_text = $new;
                }
                return $translated_text;
            }, 99, 3);
        }
        return;
    }
	add_option('ma_plugin_do_activation_redirect', true);
}
add_action('admin_init', 'ma_plugin_redirect');
register_activation_hook(__FILE__, 'ma_dis_order_coupons_activation_hook');

function ma_plugin_redirect() {
if (get_option('ma_plugin_do_activation_redirect', false)) {
    delete_option('ma_plugin_do_activation_redirect');
    exit( wp_redirect( admin_url( 'admin.php?page=ma_discount_order_settings&tab=premium' ) ) );
    
 }
}

// =========== Define Section Start =====================//

define('MA_DISCOUNTS_ORDERS_COUPONS_MAIN_DIR', plugin_dir_url(__FILE__));
define('MA_DISCOUNT_SETTINGS_KEY', 'ma_discount_settings_key');

// =========== Define Section End =====================//
//check woocommerce is active or !

if (in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    if (!class_exists('MA_Discounts_Coupons')) {

        class MA_Discounts_Coupons {

            public function __construct() {
                add_action('init', array($this, 'ma_load_plugin_textdomain'));
                add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'ma_discount_order_action_links'));
                add_action('woocommerce_order_status_completed', array($this, 'ma_discount_order_completed_callback'), 10, 1);
                add_action('admin_menu', array($this, 'ma_discount_order_menu_page'));
                add_action('woocommerce_email_after_order_table', array($this, 'ma_attach_coupon_code_with_email'));
            }
            public function ma_attach_coupon_code_with_email($order)
            {
                $output_array = (get_option('woocommerce_' . MA_DISCOUNT_SETTINGS_KEY) != false) ? get_option('woocommerce_' . MA_DISCOUNT_SETTINGS_KEY) : array();
                if(isset($output_array['ma_email_with_complition_email']) && $output_array['ma_email_with_complition_email'] === 'yes')
                {
                    $order_id = WC()->version < '2.7.0' ? $order->id : $order->get_id();
                    $this->ma_discount_order_completed_callback($order_id);
                }
            }
            public function ma_load_plugin_textdomain() {

                load_plugin_textdomain('ma-dis-order-coupons', false, dirname(plugin_basename(__FILE__)) . '/lang');
            }

            public function ma_discount_order_completed_callback($order_id) {
                $output_array = (get_option('woocommerce_' . MA_DISCOUNT_SETTINGS_KEY) != false) ? get_option('woocommerce_' . MA_DISCOUNT_SETTINGS_KEY) : array();
                if (!empty($output_array)) 
                {
                    if( (isset($output_array['enable_disable']))  && $output_array['enable_disable'] === 'yes')
                    {
                        if ($output_array['code_follow'] === 'yes') {
                            $order = new WC_Order($order_id);
                            $order_num = $order->get_order_number();
                            $coupon_code = (isset($output_array['coupoun_data']) ? $output_array['coupoun_data'] : 'DIS') . $order_num . (isset($output_array['ma_coupoun_data_suffix']) ? $output_array['ma_coupoun_data_suffix'] : 'OFFER') ;
                        } else {
                            $order = new WC_Order($order_id);
                            $order_num = $order->get_order_number();
                            $coupon_code = (isset($output_array['coupoun_data']) ? $output_array['coupoun_data'] : 'DIS') . rtrim(strtr(base64_encode($order_num), '+/', '-_'), '=') . (isset($output_array['ma_coupoun_data_suffix']) ? $output_array['ma_coupoun_data_suffix'] : 'OFFER') ;
                        }

                        include_once('includes/ma-discount-email-class.php');
                        $email_class_obj = new MA_Discount_Email_Class();
                        //!$email_class_obj->ma_is_coupon_exists($coupon_code)
                        if (!get_post_meta($order_id,'ma_coupon_status') || get_post_meta($order_id,'ma_coupon_status') !=  'generated') {
                            $expiry_date = $email_class_obj->ma_expiry_date_calculator($output_array['coupon_expiry']);
                            if ($output_array['discount_type'] === 'per_dis') {
                                $dis_type = 'percent';
                            } else {
                                $dis_type = 'fixed_cart';
                            }
                            $use_limit = $output_array['coupon_limit'];
                            if ($output_array['coupon_res'] === 'yes') {
                                $email = (WC()->version < '2.7.0') ? $order->billing_email : $order->get_billing_email();
                            } else {
                                $email = 'none';
                            }
                            $dis_per = $output_array['coupon_amount'];
                            $store_link = !empty($output_array['store_link']) ? $output_array['store_link'] : '';
                            $new_coupon = $email_class_obj->ma_generate_coupon($coupon_code, $expiry_date, $email, $dis_type, $dis_per, $use_limit,$order_id);
                            $email_id = (WC()->version < '2.7.0') ? $order->billing_email : $order->get_billing_email();
                            if(isset($output_array['ma_email_with_complition_email']) && $output_array['ma_email_with_complition_email'] === 'yes')
                            {
                                $email = ($email != 'none') ? $email : 'All Users';
                                echo '<br><center><div style="width:70%;border:1px dashed lightgray;padding: 10px;">Coupon Code for ('.$dis_per.'%) :<b> '.$coupon_code.' </b><br>Expiry Date: '.$expiry_date.'<br>Applicable for: '.$email.'</div></center>';
                            }
                            else{
                            $email_contents = $email_class_obj->ma_get_email_contents($coupon_code, $expiry_date, $email, $dis_per, $store_link);
                            if(isset($output_array['ma_email_sender_name']))
                            {
                                $sender_name = $output_array['ma_email_sender_name'];
                            }else{
                                $sender_name = 'WordPress';
                            }
                            $headers = array(
                                'From: '.$sender_name.'  <' . $output_array['email_from'] . '>',
                                'Reply-To: '.$sender_name.' <' . $output_array['email_from'] . '>',
                                'Content-Type: text/html; charset=UTF-8',
                                );
                            // have to handle sending failed case.(if fails remove coupon also).
                            
                            wp_mail($email_id, $output_array['email_sub'], $email_contents, $headers);
                            }
                             if(get_option('ma_discount_for_next_ord_err_log') !='')
                            {
                                $data = get_option('ma_discount_for_next_ord_err_log');
                                $new_data = '#'.$order_id.' -> '.$coupon_code.' Generated.&#13;&#10;'.'#'.$order_id.' -> Coupon Sent to '.$email_id.'  &#13;&#10;';
                                $new_data .= $data;
                            update_option('ma_discount_for_next_ord_err_log', $new_data );
                            }else{
                                $data ='#'.$order_id.' -> '.$coupon_code.' Generated.&#13;&#10;'.'#'.$order_id.' -> Coupon Sent to '.$email_id.'  &#13;&#10;';
                                update_option('ma_discount_for_next_ord_err_log', $data);
                            }
                        }
                    }else{

                        if(get_option('ma_discount_for_next_ord_err_log') !='')
                        {
                            $data = get_option('ma_discount_for_next_ord_err_log');
                            $new_data = 'Discount for Next Orders Plugin Not Enabled &#13;&#10;'; 
                            $new_data .= $data;
                            update_option('ma_discount_for_next_ord_err_log', $new_data );
                        }else{
                            $data = 'Discount for Next Orders Plugin Not Enabled &#13;&#10;';
                            update_option('ma_discount_for_next_ord_err_log', $data);   
                        }
                        
                    }
                }
                else{
                    if(get_option('ma_discount_for_next_ord_err_log') !='')
                        {
                            $data = get_option('ma_discount_for_next_ord_err_log');
                            $new_data = 'Discount for Next Orders Plugin Not Configured &#13;&#10;'; 
                            $new_data .= $data;
                            update_option('ma_discount_for_next_ord_err_log', $new_data );
                        }else{
                            $data = 'Discount for Next Orders Plugin Not Configured &#13;&#10;';
                            update_option('ma_discount_for_next_ord_err_log', $data);   
                        }
                }
            }

            public function ma_discount_order_init() {
				
                $tab = (!empty($_GET['tab']))? esc_attr($_GET['tab']) : 'settings';

                echo '
                <div class="wrap">
                    <h1 class="wp-heading-inline">'. __('WooCommerce Discount for Next Orders - Basic','ma-dis-order-coupons') .'</h1>
                    
                    <hr class="wp-header-end">';
                    $this->ma_discount_product_page_tabs($tab);
                    switch($tab)
                    {
                        case "settings":
                        echo '<div class="table-box table-box-main" id="available_offers_section" style="margin-top: 10px;">';
                        require_once('includes/ma-discount-for-next-day-main-class.php');
                        echo '</div>';
                        break;
                        case "premium":
                        echo '<div class="table-box table-box-main" id="available_offers_section" style="margin-top: 10px;">';
                        require_once('includes/ma-upgrade-premium.php');
                        echo '</div>';
                        break;
                    }
                    echo '
                </div>';
            }
			public function ma_discount_product_page_tabs($current = 'general')
            {
                $tabs = array(
                    'settings'   =>'<span class="dashicons dashicons-menu"></span> '. __(" Main Settings ", 'ma-dis-order-coupons'), 
                    'premium'  => '<font style="color:red"><b><span class="dashicons dashicons-awards"></span> '. __(" Have a Look at Premium! ", 'ma-dis-order-coupons') .'</b></font>'
                    );
                $html =  '<h2 class="nav-tab-wrapper">';
                foreach( $tabs as $tab => $name ){
                    $class = ($tab == $current) ? 'nav-tab-active' : '';
                    $style = ($tab == $current) ? 'border-bottom: 1px solid transparent !important;' : '';
                    $html .=  '<a style="text-decoration:none !important;'.$style.'" class="nav-tab ' . $class . '" href="?page=ma_discount_order_settings&tab=' . $tab . '">' . $name . '</a>';
                }
                $html .= '</h2>';
                echo $html;

            }


            public function ma_discount_order_action_links($links) {
                $plugin_links = array(
                    '<a href="' . admin_url('admin.php?page=ma_discount_order_settings') . '">' . __('Settings', 'ma-dis-order-coupons') . '</a>',
                    '<a href="https://moreaddons.com/downloads/woocommerce-discount-for-next-orders/">' . __('Go Premium', 'ma-dis-order-coupons') . '</a>',
                    '<a href="https://wordpress.org/support/plugin/discount-for-next-orders">' . __('Support', 'ma-dis-order-coupons') . '</a>',
                );
				if ( array_key_exists( 'deactivate', $links ) ) {
					$links['deactivate'] = str_replace( '<a', '<a class="discount-for-next-orders-deactivate-link"', $links['deactivate'] );
				}
                return array_merge($plugin_links, $links);
            }

            public function ma_discount_order_menu_page() {
                add_submenu_page('woocommerce', __('Discount for Next Orders (Basic)', 'ma-dis-order-coupons'), __('Discount for Next Orders (Basic)', 'ma-dis-order-coupons'), 'manage_woocommerce', 'ma_discount_order_settings', array($this, 'ma_discount_order_init'));
            }

        }

    }
    new MA_Discounts_Coupons();
	if (!class_exists('MoreAddons_Uninstall_feedback_Listener')) {
        require_once ("includes/class-moreaddons-uninstall.php");
    }
				
	$qvar = array(
			'name' => 'WooCommerce Discount for Next Orders',
			'version' => MA_DIS_NEXT_VERSION,
			'slug' => 'discount-for-next-orders',
			'lang' => 'ma-dis-order-coupons'
		);
		new MoreAddons_Uninstall_feedback_Listener($qvar);
		
} else {
    add_action('admin_notices','ma_offer_wc_admin_notices', 99);
    deactivate_plugins(plugin_basename(__FILE__));
    function ma_offer_wc_admin_notices()
    {
        is_admin() && add_filter('gettext', function($translated_text, $untranslated_text, $domain)
        {
            $old = array(
                "Plugin <strong>activated</strong>.",
                "Selected plugins <strong>activated</strong>."
            );
            $new = "<span style='color:red'>Discount for Next Orders - WooCommerce is not Installed</span>";
            if (in_array($untranslated_text, $old, true)) {
                $translated_text = $new;
            }
            return $translated_text;
        }, 99, 3);
    }
    return;
}