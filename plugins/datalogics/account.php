<?php
if ( ! defined( 'ABSPATH' ) ) exit; 
$nonce = wp_create_nonce('datalogics_nonce');

wp_enqueue_style('datalogics-style', plugins_url('/css/style_admin.css', __FILE__) , [],datalogics_version);
wp_enqueue_script('datalogics-settings-script', plugins_url('/js/settings.js', __FILE__) , [],datalogics_version,true);
wp_localize_script('datalogics-settings-script', 'datalogics_data_settings', 
    array(
        'ajax_url' => admin_url('admin-ajax.php'),
        "settings_error" => esc_html(__('Error: All fields must be filled!', 'datalogics')),
        'nonce'   => $nonce,
    )
);

?>

<div id="datalogics_loader_con" class="hide">
    <div class="datalogics-dsb-spinner"><div></div><div></div><div></div><div></div></div>
    <div id="datalogics_loader_text"><?php echo esc_html(__('Loading settings','datalogics'))?></div>
</div>

<div id="pluginwrap" class="settings-page">
    
    <?php  


    $token = get_option('datalogics_token', '');  
    
   

    ?>
    <div class="dsp-box">
        <div class="dsp-box-content">        


                <div class="dsp-license<?php if ($datalogics_url_section!=''){ ?> dsp-hide<?php } ?>">

                    <h1>
                        <?php if (DATALOGICS_COMPANY=='POSTIL') { ?>
                            <?php echo esc_html__('Welcome to Israel Post Domestic Shipping', 'datalogics'); ?>
                        <?php } else { ?>
                            <?php echo esc_html__('Welcome to Datalogics Shipping', 'datalogics'); ?>
                        <?php }?>
                    </h1>

                    <?php if (DATALOGICS_COMPANY!='POSTIL') { ?>
                    <p>
                        <?php echo esc_html__('For support and information please contact us via:', 'datalogics'); ?>
                        <a href="https://docs.datalogics.co.il/">https://docs.datalogics.co.il</a>
                    </p>
                    <?php } ?>

                    <!-- <p>
                        <a target="_blank" href="https://docs.datalogics.co.il/%D7%94%D7%AA%D7%A7%D7%A0%D7%AA-%D7%AA%D7%95%D7%A1%D7%A3-%D7%A9%D7%9C%D7%99%D7%97%D7%95%D7%99%D7%95%D7%AA-%D7%9C-wordpress-woocommerce">
                            <?php echo esc_html__('Installation Tutorial', 'datalogics'); ?>
                        </a>
                    </p> -->

                    <div class="dsp-key">
                        <h2>                        
                        <?php if (DATALOGICS_COMPANY!='POSTIL') { ?>
                            <?php echo esc_html__('Setup your Datalogics Account', 'datalogics'); ?>
                        <?php } else { ?>
                            <?php echo esc_html__('Setup your Israel Post Domestic Account', 'datalogics'); ?>
                        <?php } ?>
                        </h2>
                        <p>
                            <?php echo esc_html__('Dont have account? click register to create one', 'datalogics'); ?>
                        </p>
                        <a href="?page=datalogics-settings" type="button" id="datalogics_register" class="dsp-button"><?php echo esc_html__('Register', 'datalogics') ?></a>
                        <br><br>
                        <label for="datalogics_token">
                            <div><?php echo esc_html__('Your Token', 'datalogics') ?></div>
                        </label>
                        <?php 
                        $token = get_option('datalogics_token', '');
                        ?>                   
                        <input type="text" id="datalogics_token" name="datalogics_token" value="<?php echo esc_attr($token); ?>">
                        <button type="button" id="datalogics_check_key" class="dsp-button"><?php echo esc_html__('Check Key', 'datalogics') ?></button>
                        <span class="dsp-validation">
                            <span class="valid dsp-hide"><?php echo esc_html__('They Account Key is Valid', 'datalogics') ?></span>
                            <span class="invalid dsp-hide"><?php echo esc_html__('They Account Key is invalid', 'datalogics') ?></span>
                        </span>                           
 
                    </div>
                    </div>

                    <div class="dsp-products dsp-hide">
                            <div class="dsp-products-title"><?php echo esc_html__('More of our Products', 'datalogics') ?></div>
                            <div class="dsp-products-subtitle"><?php echo esc_html__('All our products are compatible with WordPress,Shopify,Wix and many more platforms. for more info contact us:', 'datalogics') ?><a href="mailto:tal@datalogics.co.il">tal@datalogics.co.il</a></div>
                            <div class="dsp-products-list">      
                            </div>
                    </div>
                </div>


        </div>
    </div>
</div>