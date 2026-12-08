<?php 

namespace PISOL\AAOT\ADMIN;

defined('ABSPATH') || exit;

class Promotion{

    static $instance = null;

    public static function get_instance(){
        if(self::$instance == null){
            self::$instance = new self();
        }
        return self::$instance;
    }

    function __construct() {
        add_action('add_meta_boxes', [__CLASS__,'add_meta_box']);
    }
   
    static function add_meta_box() {
        add_meta_box(
            'pi_aaot_promotion_meta_box', // ID
            'Custom Coupon Info', // Title
            [__CLASS__, 'meta_box_callback'], // Callback function
            'pisol_aaot_tags', // Post type (WooCommerce coupon)
            'side', // Context (side panel)
            'high' // Priority
        );
    }

    static function meta_box_callback($post){
        ?>
        <div class="pisol-new-promotion-box-promotion-container">
            
            <div class="pisol-new-promotion-box-promotion">
            <div class="pisol-new-promotion-box-icon-container" style="background-color:#f4f7ff; border-radius:10px;">
                <img class="pisol-new-promotion-box-icon" src="<?php echo esc_url( plugin_dir_url( __FILE__ ) ); ?>img/pi.svg" style="max-width:100%; height:auto; width:60px;" />
            </div>
                <h4 class="mt-3">Stop Managing Order Tags Manually?</h4>
                <ul class="pisol-new-promotion-box-features-list text-start mt-3">
                    <li>✅ Unlock all advanced conditions</li>
                    <li>✅ Tag by payment method, shipping method etc..</li>
                    <li>✅ Create multiple condition groups for precise automation</li>
                    <li>✅ Seamlessly organize orders with color-coded custom tags</li>
                </ul>

                <div style="text-align: center;">
                <div class="peq-ticket">
                    <span class="peq-ticket-amount"><?php echo esc_html(PISOL_AAOT_PRICE); ?></span>
                    <span class="peq-ticket-word">only</span>
                </div>
                </div>

                <a href="<?php echo esc_url(PISOL_AAOT_BUY_URL); ?>" target="_blank" class="pisol-new-promotion-box-buy my-4" style="text-decoration:none;"><strong style="font-weight:bold; color:#000; font-size:16px; text-decoration:none;">🔓 Unlock Pro - Limited time offer</strong></a>
                
            </div>
        </div>
        <?php
    }

}