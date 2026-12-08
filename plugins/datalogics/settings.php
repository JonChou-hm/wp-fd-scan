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
    
    //var_dump(get_option('datalogics_myaccount_tracking', ''));     
   
    ?>
    <div class="datalogics-dsp-box">
        <div class="datalogics-dsp-box-content">  
                
            
            <form id="datalogics_settings_form" 
                    name="datalogics_settings_form" 
                    action="<?php echo  esc_html(admin_url('admin-post.php')) ?>"
                    method="post">

                <div class="datalogics-dsp-license">

                    <div class="datalogics-dsp-panel">
                        <iframe src="<?php echo esc_html(datalogics_IFRAME)?>" class="datalogics-iframe datalogics-iframe-settings"></iframe>
                    </div>

                </div>
            </form>
        </div>
    </div>
</div>