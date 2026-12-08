<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$settingsimg = plugins_url('../img/settingsblack.svg', __FILE__);  
$arrowupimg = plugins_url('../../assets/img/arrowup.svg', __FILE__); 
$nonce = wp_create_nonce('digages_aplwoo_page_nonce');
?>
<div class="digages-aplwoo-settings-headbg">
    <div class="digages-aplwoo-settings-headbg-item">
        <div class="digages-aplwoo-settings-headbg-item-txt1"><?php echo wp_kses_post($digages_page_title); ?></div>
        
    </div>

    <div class="digages-aplwoo-settings-headbg-item2">
        <div><a href="admin.php?page=direct-payment-settings&tab=general"><?php
              // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?> <img src="<?php echo esc_url($settingsimg) ?>" />
            <?php
             // phpcs:enable
            ?> Settings</a></div>
        <div>|</div>

        <div>
            <?php
            echo '<a href="' . esc_url(add_query_arg(['page' => 'direct-payment-about', '_wpnonce' => $nonce], admin_url('admin.php'))) . '" >';
            ?>Help Center</a></div>
        <div>|</div>
        <div><a href="https://digages.com/docs/" target="_blank">Documentation</a> &nbsp;
            <?php
              // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?> <img src="<?php echo esc_url($arrowupimg) ?>" />
            <?php
             // phpcs:enable
            ?></div>
        <div>|</div>
        <div><a href="https://digages.com/contact/" target="_blank">Support</a> &nbsp;
            <?php
              // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            ?> <img src="<?php echo esc_url($arrowupimg) ?>" />
            <?php
             // phpcs:enable
            ?></div> 
    </div>
</div>

<div class="digages-aplwoo-setting-mbm"></div>
