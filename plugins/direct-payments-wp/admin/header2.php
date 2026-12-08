<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$settingsimg = plugins_url('img/settings.svg', __FILE__);  
$nonce = wp_create_nonce('digages_aplwoo_page_nonce');
?>
<div class="digages-aplwoo-settings-headbg">
    <div class="digages-aplwoo-settings-headbg-item">
        <div class="digages-aplwoo-settings-headbg-item-txt1"><?php echo esc_html($digages_page_title); ?></div> 
    </div>

    <div class="digages-aplwoo-settings-headbg-item2">
        <div>
            <?php
            echo '<a href="' . esc_url(add_query_arg(['page' => 'digages_aplwoo_about', '_wpnonce' => $nonce], admin_url('admin.php'))) . '" >';
            ?>Help Center</a></div>
        <div>|</div>
        <div><a href="https://digages.com/docs/" target="_blank">Documentation</a> <i class="bi bi-arrow-up-right"></i></div>
        <div>|</div>
        <div><a href="https://digages.com/contact/" target="_blank">Support</a> <i class="bi bi-arrow-up-right"></i></div> 
    </div>
</div>

<div class="digages-aplwoo-setting-mbm"></div>
