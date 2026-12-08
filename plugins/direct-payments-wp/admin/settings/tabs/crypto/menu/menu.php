<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$adminmenuimg = plugins_url('../../../../../assets/img/adminmenu.svg', __FILE__);  
$editpenimg = plugins_url('../../../../../assets/img/editpen.svg', __FILE__);   
$editpenqrimg = plugins_url('../../../../../assets/img/editpenqr.svg', __FILE__);   
$editpendeleteimg = plugins_url('../../../../../assets/img/editpendelete.svg', __FILE__);   
$editpendisableimg = plugins_url('../../../../../assets/img/editpendisable.svg', __FILE__);   
?>

<div style="position: relative;">
                        <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
    <img src="<?php echo wp_kses_post($adminmenuimg); ?>" class="dropdown-toggle" onclick="toggleDropdown(<?php echo esc_attr($index); ?>)" /> 
                    <?php
                    // phpcs:enable
                    ?> 

    <div id="dropdown-<?php echo esc_attr($index); ?>" class="action-dropdown digages-woodp-table-menubg">
        
        <div class="digages-woodp-table-menubg-item edit-account-crypto digages-onboard-addacnt-popup-trigger" data-index="<?php echo esc_attr($index); ?>" data-target="editcrypto" >
                                <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                    <img src="<?php echo wp_kses_post($editpenimg); ?>" />
                                        <?php
                    // phpcs:enable
                    ?>  Edit details
        </div>
        
        <div class="digages-woodp-table-menubg-item edit-account-crypto digages-onboard-addacnt-popup-trigger" data-index="<?php echo esc_attr($index); ?>" data-target="editcrypto" data-tab="qrcode">
                               <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                     <img src="<?php echo wp_kses_post($editpenqrimg); ?>" />
                                         <?php
                    // phpcs:enable
                    ?> 
            <?php if (!empty($account['crypto_qr_code_url'] ))
            {
                echo ' Edit QR code';
            }
            else
            {
                echo ' Add QR code';
            }
            ?>
        </div>
         
        <div class="digages-woodp-table-menubg-item delete-account-crypto digages-qr-red" data-index="<?php echo esc_attr($index); ?>">
                                <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
            <img src="<?php echo wp_kses_post($editpendeleteimg); ?>" />
                                <?php
                    // phpcs:enable
                    ?>  Delete
        </div>
    
    </div>
 
</div>

