<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$logo = plugins_url('/logo.svg', __FILE__);
?>

<!-- Add Popup -->
<div class="digages-crypto-custom-popup" id="add-popup-pay-import">
    <div class="digages-crypto-popup-content digages-popup-content-import">
        <!-- top -->
        <div class="digages-aplwoo-shipping-add-top">
            <div class="digages-aplwoo-shipping-add-top-left">
                 <div><span class="digages-aplwoo-shipping-add-top-left-txt">Crypto Disclaimer</div>
                <div></div>
            </div>
            <div class="digages-aplwoo-shipping-add-top-right"> 
                <div class="close-popup" aria-label="Close Popup"><i class="bi bi-x-lg"></i></div>
            </div> 
        </div>

        <!-- middle -->
        <div class="digages-aplwoo-shipping-add-middle-import">
            
                <!--  -->
                <div class="digages-aplwoo-shipping-add-middle-import-item">

                    <div> 
                        <?php
                        // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                        ?> <img src="<?php echo esc_url($logo) ?>" />
                        <?php
                        // phpcs:enable
                        ?>
                    </div>
                    <div class="digages-aplwoo-shipping-add-middle-import-txt">Crypto Auto-Conversion Disclaimer!</div>
                    <div>If you choose Auto-Convert, make sure to update each of your store’s wallet addresses and select the correct cryptocurrency from the dropdown.<br/><br/>
                    Check the full name, e.g. Bitcoin (BTC), Tether (USDT) to ensure accurate conversion rates.
                    </div> 
                </div>
                
                <!--  -->
                <div>
                    <button type="button" class="digages-aplwoo-shipping-records-btn2 close-popup">Got it, thanks</button>
                </div> 
                
                <!--  -->
                
                
        </div>

 


    </div>
</div>

