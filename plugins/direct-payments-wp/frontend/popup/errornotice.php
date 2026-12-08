    <?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly     
$oopsimage_urlz = plugins_url('../../assets/img/oops.svg', __FILE__); 
      $nocurrenyinstructions = get_option('digages_dp_popup_messages_method', 'Oops! This payment method doesn’t support the selected currency. Please change payment method or currency');
    
    $exchange_rate = digages_dp_get_currency_exchange_rate($selected_currency, $currency_rates);
    $decimals = digages_dp_get_currency_decimals($selected_currency, $currency_rates);

    $nocurrenyinstructionshtml = '
    <div class="digages-woodp-no-currency-textw">
    <div><span class="">'.
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    '
                    <img src="'. wp_kses_post($oopsimage_urlz) .'" />'. 
                    // phpcs:enable
                    '</span></div>
    <div>' . wp_kses_post($nocurrenyinstructions) . '</div>
    </div>'    
    ;
     
    ?>