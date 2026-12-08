<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}


// Enqueue jQuery UI for drag and drop functionality
wp_enqueue_script('jquery-ui-sortable');
wp_enqueue_style('wp-jquery-ui-dialog');


 
// Get default currency
$default_currency = digages_dp_payments_currencies();
$all_currencies = digages_dpwp_currencies(); 
 

// Fetch saved options
$selected_currencies = get_option('digages_dp_fiat_currencies', array($default_currency));
$exchange_rate_mode = get_option('digages_dp_exchange_rate_mode', 'auto-update');
$geo_currency = get_option('digages_dp_geo_currency', false);
$digages_dp_currency_conversion = get_option('digages_dp_currency_conversion', false);
$currency_rates = get_option('digages_dp_currency_rates', array());
$currency_order = get_option('digages_dp_currency_order', array());

// Ensure default currency is always first and included
if (!in_array($default_currency, $selected_currencies)) {
    array_unshift($selected_currencies, $default_currency);
}



// Handle form submission
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST' && 
    isset($_POST['currency_settings_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['currency_settings_nonce'])), 'save_currency_settings')) {
    
    if (isset($_POST['action'])) {

        $action = sanitize_text_field( wp_unslash( $_POST['action'] ) );

        if ($action === 'save_options' || $action === 'save_and_update') {
            // Save fiat currencies
            if (isset($_POST['digages_dp_fiat_currencies'])) {
                $currencies = array_map('sanitize_text_field', wp_unslash($_POST['digages_dp_fiat_currencies']));
                // Ensure default currency is always included
                if (!in_array($default_currency, $currencies)) {
                    array_unshift($currencies, $default_currency);
                }
                update_option('digages_dp_fiat_currencies', $currencies);
            }
            
            // Save exchange rate mode
            if (isset($_POST['digages_dp_exchange_rate_mode'])) {
                update_option('digages_dp_exchange_rate_mode', sanitize_text_field(wp_unslash($_POST['digages_dp_exchange_rate_mode'])));
            }
            
            // Save geo currency
            $geo_currency_value = isset($_POST['digages_dp_geo_currency']) ? true : false;
            update_option('digages_dp_geo_currency', $geo_currency_value);
            
            $digages_dp_currency_conversion_value = isset($_POST['digages_dp_currency_conversion']) ? true : false;
            update_option('digages_dp_currency_conversion', $digages_dp_currency_conversion_value);

            
            if ($action === 'save_and_update') {
                // Save input values from the form (not fetch from API)
                $selected_currencies = get_option('digages_dp_fiat_currencies', array($default_currency));
                $currency_rates = get_option('digages_dp_currency_rates', array());
                
                foreach ($selected_currencies as $currency) {
                    //if ($currency === $default_currency) continue;
                    
                    // Get values from form inputs
                    $rate = isset($_POST['rate_' . $currency]) ? floatval($_POST['rate_' . $currency]) : 1.00;
                    $decimals = isset($_POST['decimals_' . $currency]) ? intval($_POST['decimals_' . $currency]) : 2;
                    
                    $currency_rates[$currency] = array(
                        'rate' => $rate,
                        'decimals' => $decimals,
                        'updated' => current_time('mysql')
                    );
                }
                
                update_option('digages_dp_currency_rates', $currency_rates);
            }
            
            echo '<div class="digages_dp_messages_updated digages_dp_messages_notice"><p>Settings saved successfully!</p></div>';
        }
    }
    
    // Refresh data
    $selected_currencies = get_option('digages_dp_fiat_currencies', array($default_currency));
    $exchange_rate_mode = get_option('digages_dp_exchange_rate_mode', 'auto-update');
    $geo_currency = get_option('digages_dp_geo_currency', true);
    $digages_dp_currency_conversion = get_option('digages_dp_geo_currency', true); 
    $currency_rates = get_option('digages_dp_currency_rates', array());
}

// Order currencies based on saved order  
$currency_order = get_option('digages_dp_currency_order', array());
$ordered_currencies = array();

// First, ensure default currency is always first
if (!in_array($default_currency, $ordered_currencies)) {
    $ordered_currencies[] = $default_currency;
}

// Then add currencies based on saved order
if (!empty($currency_order)) {
    foreach ($currency_order as $currency) {
        if (in_array($currency, $selected_currencies) && $currency !== $default_currency) {
            $ordered_currencies[] = $currency;
        }
    }
}

// Add any remaining currencies that weren't in the saved order
foreach ($selected_currencies as $currency) {
    if (!in_array($currency, $ordered_currencies)) {
        $ordered_currencies[] = $currency;
    }
}

$fetch = plugins_url('../../../../assets/img/fetch.svg', __FILE__);
$fetch2 = plugins_url('../../../../assets/img/fetch2.svg', __FILE__);
$dragicon = plugins_url('../../../../assets/img/drag.svg', __FILE__);    

// Use the ordered currencies for display
$selected_currencies = $ordered_currencies;
?>

<div class="wrap">
    <div class="digages_dp-woodp-messages-bg-title">Currencies</div>
    
    <form method="post" action="" id="currency-settings-form">
        <?php wp_nonce_field('save_currency_settings', 'currency_settings_nonce'); ?>
        <!-- Inside your form, before the submit buttons -->

        <div class="digages_dp-woodp-messages-bg">

                <!-- Yay Addon -->
                 
            <?php do_action('digages_dp_currency_settings_extra'); ?>

            <!-- Fiat Currencies Selection -->
             <div class="digages_dp-woodp-yay-hide">
            <div class="digages_dp-woodp-messages-bg-item">
                <div class="digages_dp-woodp-messages-bg-item-left"><b>Fiat Currencies</b></div>
                <div class="digages_dp-woodp-messages-bg-item-right">
                    <div style="width:328px !important;">
                    <select class="digages_general_form_select" name="digages_dp_fiat_currencies[]" id="fiat-currencies-select">
                         <?php foreach ($all_currencies as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>" 
                                    <?php echo in_array($code, $selected_currencies) ? 'selected' : ''; ?>
                                    <?php echo $code === $default_currency ? '' : 'disabled'; ?>>
                                <?php echo esc_html($name . ' (' . $code . ')'); ?>
                                <?php echo $code === $default_currency ? ' - Default' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select> 


                        </div>
                        <div> 
                        <?php 
                                 echo '<a href="https://digages.com/direct-payments-wp/" target="_blank" style="text-decoration: underline !important;">Upgrade to PRO</a> to add multiple currencies';
                             
                        ?>  
                        </div>
                </div>
            </div></div>
            
            <!-- Exchange Rates Mode -->
             <div class="digages_dp-woodp-yay-hide">
            <div class="digages_dp-woodp-messages-bg-item">
                <div class="digages_dp-woodp-messages-bg-item-left"><b>Exchange Rates</b></div>
                <div class="digages_dp-woodp-messages-bg-item-right" >
                    <select name="digages_dp_exchange_rate_mode" style="width:348px !important; height:40px !important;">
                        <option value="auto-update" <?php selected($exchange_rate_mode, 'auto-update'); ?>>Auto-update</option>
                        <option value="manual" <?php selected($exchange_rate_mode, 'manual'); ?>>Manual</option>
                    </select>
                </div>
            </div></div>
            
            <!-- Geo-currency Checkbox -->
             <div class="digages_dp-woodp-yay-hide2">
            <div class="digages_dp-woodp-messages-bg-item">
                <div class="digages_dp-woodp-messages-bg-item-left"><b>Geo-currency</b></div>
                <div class="digages_dp-woodp-messages-bg-item-right">
                    <div class="digages_dp-onboard-agree1">
                        <label class="digages_dp-onboard-checkbox-container digages_dp-onboard-checkbox-containerdataus">
                            <input type="checkbox" name="digages_dp_geo_currency" value="1" <?php checked($geo_currency, true); ?>  /> 
                            <span class="digages_dp-onboard-checkmark"></span>
                            <span class="digages_dp-onboard-text">
                                Enable Geo-Currency
                            </span>
                        </label>
                    </div>
                    <div class="digages_dp-onboard-text-main"> 
                        This automatically selects the payment currency using the customer’s billing location when multiple currencies are available.
                    </div>
                </div>
            </div></div>

            
            <!-- Geo-currency Checkbox -->
             <div class="digages_dp-woodp-yay-hide2">
            <div class="digages_dp-woodp-messages-bg-item">
                <div class="digages_dp-woodp-messages-bg-item-left"><b>Currency Switcher</b></div>
                <div class="digages_dp-woodp-messages-bg-item-right">
                    <div class="digages_dp-onboard-agree1">
                        <label class="digages_dp-onboard-checkbox-container digages_dp-onboard-checkbox-containerdataus">
                            <input type="checkbox" name="digages_dp_currency_conversion" value="1" <?php checked($digages_dp_currency_conversion, true); ?>  /> 
                            <span class="digages_dp-onboard-checkmark"></span>
                            <span class="digages_dp-onboard-text">
                                Show Currency Switcher
                            </span>
                        </label>
                    </div>
                    <div class="digages_dp-onboard-text-main"> 
                        This allows customers to switch to different currencies on the payment popup.
                    </div>
                </div>
            </div>
        
            <!-- Geo-currency Checkbox -->
             <div class="digages_dp-woodp-yay-hide">
            <div class="digages_dp-woodp-messages-bg-item">
                <div class="digages_dp-woodp-messages-bg-item-left">
                    <div><b>Currency details</b></div>
                    <div> To add a currency to this list, select it from the <a href="#" style="text-decoration: underline !important;" class="digageslinka">Fiat Currencies</a> section above </div>
                        <div>
                            <button type="button" id="fetch-all-rates" class="trddbtnot22 digages_dp_currency_all_fetch"><div>
                                <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo esc_url($fetch2) ?>" /><?php
                    // phpcs:enable
                    ?> </div><div>Fetch Rate</div></button> 
                        </div>

                </div>


                <div class="digages_dp-woodp-messages-bg-item-right">  

        <!-- Currency Rates Table --> 
            <table class="wp-list-table widefat fixed striped" id="currency-rates-table" style="border-collapse: collapse; table-layout: auto;">
                <thead>
                    <tr>
                        <th ><i class="bi bi-arrow-down-up" disabled></i></th>
                        <th>Currency</th>
                        <th>Exchange Rate</th>
                        <th>Decimals</th>
                        <th th>
                    </tr>
                </thead>
                <tbody id="sortable-currencies">
                    <?php foreach ($selected_currencies as $currency): ?>
                        <tr data-currency="<?php echo esc_attr($currency); ?>">
                            <td class="drag-handle" style="cursor: move;"><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo esc_url($dragicon) ?>" /><?php
                    // phpcs:enable
                    ?> </td>
                            <td>
                                <?php 
                                echo wp_kses_post($all_currencies[$currency] . ' | <b>' . $currency . '</b> | ' . digages_dp_woodp_get_currency_symbol($currency)); 
                                ?>
                            </td>
                            <td>
                                <?php if ($currency === $default_currency): ?>
                                    <input type="text" value="1.00" disabled style="width: 100px;" />
                                <?php else: ?>
                                    <input type="text" 
                                        name="rate_<?php echo esc_attr($currency); ?>"
                                        id="rate-<?php echo esc_attr($currency); ?>" 
                                        value="<?php echo isset($currency_rates[$currency]['rate']) ? esc_attr($currency_rates[$currency]['rate']) : '1.00'; ?>" 
                                        style="width: 108px;" />
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="number" 
                                       name="decimals_<?php echo esc_attr($currency); ?>"
                                       id="decimals-<?php echo esc_attr($currency); ?>" 
                                       value="<?php echo isset($currency_rates[$currency]['decimals']) ? esc_attr($currency_rates[$currency]['decimals']) : '2'; ?>" 
                                       min="0" max="8" style="width: 80px;" />
                            </td>
                            <td>
                                <?php if ($currency === $default_currency): ?> 
                                    <div class="digages_dp_currency_single_bg">
                                    <div><button type="button" class="fetch-rate-btn digages_dp_currency_single_fetch2" data-currency="<?php echo esc_attr($currency); ?>"> 
                                    <div><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo esc_url($fetch) ?>" /><?php
                    // phpcs:enable
                    ?> </div><div>Fetch Rate</div></button></div>
                                    <div>|</div>
                                    <div><button type="button" class="save-rate-btn digages_dp_currency_single_save" data-currency="<?php echo esc_attr($currency); ?>"><div><i class="bi bi-check-circle-fill"></i></div><div>Save</div></button></div>
                                    </div> 
                                <?php else: ?>
                                    <div class="digages_dp_currency_single_bg">
                                    <div><button type="button" class="fetch-rate-btn digages_dp_currency_single_fetch" data-currency="<?php echo esc_attr($currency); ?>"> 
                                    <div><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo esc_url($fetch) ?>" /><?php
                    // phpcs:enable
                    ?> </div><div>Fetch Rate</div></button></div>
                                    <div>|</div>
                                    <div><button type="button" class="save-rate-btn digages_dp_currency_single_save" data-currency="<?php echo esc_attr($currency); ?>"><div><i class="bi bi-check-circle-fill"></i></div><div>Save</div></button></div>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table> 
            </div>
        </div> 
        
        </div></div>


        <div class="digages_dp_currency_submit_bg">
            <div><button type="submit" name="action" value="save_options" class="trddbtn">Save Changes</button></div>
             <div class="digages_dp-woodp-yay-hide"><button type="submit" name="action" value="save_and_update" class="trddbtnot22">Save & Update Rates</button></div>
        </div>
 
    </form>
</div>

