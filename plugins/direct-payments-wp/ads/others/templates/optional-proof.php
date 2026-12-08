<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('digages_dp_direct_payments_nonce');
$logo = plugins_url('../../../notice/img/logo.svg', __FILE__);
$dismiss = plugins_url('../../../notice/img/dismiss.svg', __FILE__);
$crown = plugins_url('../../../notice/img/crown.svg', __FILE__);

// Common action URL
$action_param = ['digages_dp_optional_proof_action' => 'yes']; 
$dismiss_url = remove_query_arg(['digages_dp_optional_proof_action', '_wpnonce']);

?>

<div class="digages-plugin-notice notice is-dismissible" style="border-left-color: #7B90FF !important; padding: 0 !important;">
    <div class="digages-notice-container">

        <div class="digages-notice-container-item1">

            <div class="digages-notice-container-item1-txt2">
              <b>🔥 Direct Payments v1.4.1 is live with AI Auto-confirmation!</b>
            </div> 
            
            <div>
                Automatic payment confirmation with <b>WadSow AI</b> is now available to help reduce manual checks Read the <a href="https://digages.com/article/activate-auto-confirmation-in-wordpress-with-direct-payments-wp/" target="_blank">full blog announcement.</a> 
            </div>

            <div class="digages-notice-container-item1-btn">

                <div class="">
                    
                    <a href="<?php echo esc_url(
                        add_query_arg(
                            $action_param,
                            add_query_arg([
                                'page' => 'direct-payment-settings&tab=general',
                                '_wpnonce' => $nonce,
                            ], admin_url('admin.php'))
                        )
                    ); ?>">
                        <button type="button" class="btn1">Enable AI Confirmation</button>
                    </a>
                </div> 

                <div class="">
                    
                    <a href="<?php echo esc_url(
                        add_query_arg(
                            $action_param,
                            add_query_arg([
                                'page' => 'direct-payments-bank-transfer',
                                '_wpnonce' => $nonce,
                            ], admin_url('admin.php'))
                        )
                    ); ?>">
                        <button type="button" class="btn2">Dashboard</button>
                    </a>
                </div> 

                <div class="digages-notice-container-item1-btn-dismiss">
                    <a href="<?php echo esc_url(
                        add_query_arg(
                            [
                                'digages_dp_optional_proof_action' => 'yes',
                                '_wpnonce' => $nonce,
                            ],
                            $dismiss_url
                        )
                    ); ?>">
                        <div><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?><img src="<?php echo esc_url($dismiss); ?>" /><?php
                    // phpcs:enable
                    ?></div>
                        <div>Dismiss</div>
                    </a>
                </div>

            </div>
        </div>

        <div class="digages-notice-container-item2">
            <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?><img src="<?php echo esc_url($logo); ?>" /><?php
                    // phpcs:enable
                    ?>
        </div>

    </div>
</div>
