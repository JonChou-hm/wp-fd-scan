<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$logoimg = plugins_url('img/logo.svg', __FILE__);  
$wpimg = plugins_url('img/wp.svg', __FILE__);  
$wooimg = plugins_url('img/woo.svg', __FILE__);  
?>

<div class="digages-aplwoo-about1-bg"> 

    <div class="digages-aplwoo-about1-bg-item1">
        <div><?php
                // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                ?> <img src="<?php echo esc_url($logoimg) ?>" />
                <?php
                // phpcs:enable
                ?>
        </div>
        
        <div class="digages-aplwoo-about1-bg-item1-bg">
            <div class="digages-aplwoo-about1-bg-txt1">About Digages</div>
            <div class="digages-aplwoo-about1-bg-txt2">We’re committed to creating tools that make WordPress more powerful and easier to use.</div>
            <div>Digages builds thoughtful, easy-to-use WordPress and WooCommerce tools that empower creators, simplify workflows, and support growing businesses.</div>
            <div class="digages-aplwoo-about1-bg-item1-bg-button">
                <div class="digages-aplwoo-about1-bg-button2q"><a href="https://digages.com/"><button class="digages-aplwoo-about1-bg-button2">Visit website</button></a></div>
                <div class="digages-aplwoo-about1-bg-button1q"><a href="https://digages.com/docs/"><button class="digages-aplwoo-about1-bg-button1">Docs</button></a></div>
                <div class="digages-aplwoo-about1-bg-button1q"><a href="https://digages.com/contact/"><button class="digages-aplwoo-about1-bg-button1">Contact us</button></a></div>
            </div> 
        </div>
    </div>


    
    <div class="digages-aplwoo-about1-bg-item2">
        <div class="digages-aplwoo-about1-bg-item2-img">
            <div><?php
                // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                ?> <img src="<?php echo esc_url($wpimg) ?>" />
                <?php
                // phpcs:enable
                ?>
            </div>
            <div><?php
                // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                ?> <img src="<?php echo esc_url($wooimg) ?>" />
                <?php
                // phpcs:enable
                ?>
            </div>
        </div>
        <div class="digages-aplwoo-about1-bg-txt2">We are WordPress & Woo Specialists.</div>
        <div>For custom WordPress websites, themes, plugins, and WooCommerce solutions.</div>
        <div class="digages-aplwoo-about1-bg-item1-bg-button"> 
                <div class="digages-aplwoo-about1-bg-button1q"><a href="https://digages.com/work-with-us/"><button class="digages-aplwoo-about1-bg-button1">Book Consultation</button></a></div>
        </div>  
    </div>

</div>
