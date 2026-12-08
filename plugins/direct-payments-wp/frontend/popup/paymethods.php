<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action('wp_ajax_digages_dp_fetch_payment_methods', 'digages_dp_fetch_payment_methods');
add_action('wp_ajax_nopriv_digages_dp_fetch_payment_methods', 'digages_dp_fetch_payment_methods'); // For non-logged-in users

if (!function_exists('digages_dp_get_payment_alert_admin_emails')) {
function digages_dp_get_payment_alert_admin_emails() {
    $admin_email_default = get_option('admin_email');
    $admin_email = get_option('digages_direct_email_notifications_id', $admin_email_default);

    if (empty($admin_email)) {
        $admin_email = $admin_email_default;
    }

    $email_list = array_map('trim', explode(',', $admin_email));
    $email_list = array_filter(array_map('sanitize_email', $email_list), 'is_email');

    if (empty($email_list) && is_email($admin_email_default)) {
        $email_list = array($admin_email_default);
    }

    // Return as comma-separated string so wp_mail sends ONE email to ALL recipients
    return implode(',', array_values(array_unique($email_list)));
}
}



// Add this function after your existing digages_dp_filter_by_country function
function digages_dp_prioritize_by_currency($items, $user_country, $currency_field, $country_currency_map, $default_currency = null) {
    // Check if geo_currency is enabled
    $geo_currency_enabled = get_option('digages_dp_geo_currency', 0);
    
    // Determine which currency to use for prioritization
    if ($geo_currency_enabled == 1) {
        // Use country-based currency
        $priority_currency = isset($country_currency_map[$user_country]) ? $country_currency_map[$user_country] : null;
    } else {
        // Use checkout currency (WooCommerce default currency)
        $priority_currency = $default_currency;
    }
    
    if (!$priority_currency) {
        // If no currency to prioritize by, return items as-is
        return $items;
    }
    
    // Separate items that match priority currency from those that don't
    $matching_currency = [];
    $other_items = [];
    
    foreach ($items as $item) {
        $item_currency = isset($item[$currency_field]) ? $item[$currency_field] : null;
        
        if ($item_currency && strtoupper($item_currency) === strtoupper($priority_currency)) {
            $matching_currency[] = $item;
        } else {
            $other_items[] = $item;
        }
    }
    
    // Return matching currency items first, then others
    return array_merge($matching_currency, $other_items);
}

// Modified version of your digages_dp_fetch_payment_methods function
function digages_dp_fetch_payment_methods() { 
    
    // Verify nonce
    if ( ! check_ajax_referer( 'digages_dp_fetch_payment_methods_nonce', 'nonce', false ) ) {
        wp_send_json_error(
            array(
                'message' => 'Invalid payment methods nonce.',
            ),
            403
        );
    }

    // Get currency and amount — POST body is checked first (sent directly by payment-methods.js)
    // so this works even when PHP sessions are unavailable (e.g. macOS file-lock race condition).
    $currency   = !empty($_POST['currency'])
        ? sanitize_text_field(wp_unslash($_POST['currency']))
        : digages_wp_payment_session('currency');

    $cart_total = !empty($_POST['amount'])
        ? floatval($_POST['amount'])
        : digages_wp_payment_session('amount');

    // Transient fallback: if session is still empty, try the stored transient directly
    if ((!$currency || !$cart_total) && !empty($_POST['transaction_id'])) {
        $tid  = sanitize_text_field(wp_unslash($_POST['transaction_id']));
        $tdata = get_transient('digages_payment_' . $tid);
        if ($tdata) {
            if (!$currency)    $currency   = $tdata['currency'];
            if (!$cart_total)  $cart_total = $tdata['amount'];
        }
    }

    // Fetch the WooCommerce cart total and currency 
    
    $image_url = plugins_url('../../assets/img/copy.svg', __FILE__);
    $cart_total_float = $cart_total;

    $user_country = 'Unknown';
   $country_code = digages_iplocation_get_country_code();
    $user_country = $country_code;

    // Add your currency-country mapping
    $country_currency_map = array(
        'AD' => 'EUR', 'AE' => 'AED', 'AF' => 'AFN', 'AG' => 'XCD', 'AI' => 'XCD',
        'AL' => 'ALL', 'AM' => 'AMD', 'AO' => 'AOA', 'AQ' => 'USD', 'AR' => 'ARS',
        'AS' => 'USD', 'AT' => 'EUR', 'AU' => 'AUD', 'AW' => 'AWG', 'AX' => 'EUR',
        'AZ' => 'AZN', 'BA' => 'BAM', 'BB' => 'BBD', 'BD' => 'BDT', 'BE' => 'EUR',
        'BF' => 'XOF', 'BG' => 'BGN', 'BH' => 'BHD', 'BI' => 'BIF', 'BJ' => 'XOF',
        'BL' => 'EUR', 'BM' => 'BMD', 'BN' => 'BND', 'BO' => 'BOB', 'BQ' => 'USD',
        'BR' => 'BRL', 'BS' => 'BSD', 'BT' => 'BTN', 'BV' => 'NOK', 'BW' => 'BWP',
        'BY' => 'BYN', 'BZ' => 'BZD', 'CA' => 'CAD', 'CC' => 'AUD', 'CD' => 'CDF',
        'CF' => 'XAF', 'CG' => 'XAF', 'CH' => 'CHF', 'CI' => 'XOF', 'CK' => 'NZD',
        'CL' => 'CLP', 'CM' => 'XAF', 'CN' => 'CNY', 'CO' => 'COP', 'CR' => 'CRC',
        'CU' => 'CUP', 'CV' => 'CVE', 'CW' => 'ANG', 'CX' => 'AUD', 'CY' => 'EUR',
        'CZ' => 'CZK', 'DE' => 'EUR', 'DJ' => 'DJF', 'DK' => 'DKK', 'DM' => 'XCD',
        'DO' => 'DOP', 'DZ' => 'DZD', 'EC' => 'USD', 'EE' => 'EUR', 'EG' => 'EGP',
        'EH' => 'MAD', 'ER' => 'ERN', 'ES' => 'EUR', 'ET' => 'ETB', 'FI' => 'EUR',
        'FJ' => 'FJD', 'FK' => 'FKP', 'FM' => 'USD', 'FO' => 'DKK', 'FR' => 'EUR',
        'GA' => 'XAF', 'GB' => 'GBP', 'GD' => 'XCD', 'GE' => 'GEL', 'GF' => 'EUR',
        'GG' => 'GBP', 'GH' => 'GHS', 'GI' => 'GIP', 'GL' => 'DKK', 'GM' => 'GMD',
        'GN' => 'GNF', 'GP' => 'EUR', 'GQ' => 'XAF', 'GR' => 'EUR', 'GS' => 'GBP',
        'GT' => 'GTQ', 'GU' => 'USD', 'GW' => 'XOF', 'GY' => 'GYD', 'HK' => 'HKD',
        'HM' => 'AUD', 'HN' => 'HNL', 'HR' => 'HRK', 'HT' => 'HTG', 'HU' => 'HUF',
        'ID' => 'IDR', 'IE' => 'EUR', 'IL' => 'ILS', 'IM' => 'GBP', 'IN' => 'INR',
        'IO' => 'USD', 'IQ' => 'IQD', 'IR' => 'IRR', 'IS' => 'ISK', 'IT' => 'EUR',
        'JE' => 'GBP', 'JM' => 'JMD', 'JO' => 'JOD', 'JP' => 'JPY', 'KE' => 'KES',
        'KG' => 'KGS', 'KH' => 'KHR', 'KI' => 'AUD', 'KM' => 'KMF', 'KN' => 'XCD',
        'KP' => 'KPW', 'KR' => 'KRW', 'KW' => 'KWD', 'KY' => 'KYD', 'KZ' => 'KZT',
        'LA' => 'LAK', 'LB' => 'LBP', 'LC' => 'XCD', 'LI' => 'CHF', 'LK' => 'LKR',
        'LR' => 'LRD', 'LS' => 'LSL', 'LT' => 'EUR', 'LU' => 'EUR', 'LV' => 'EUR',
        'LY' => 'LYD', 'MA' => 'MAD', 'MC' => 'EUR', 'MD' => 'MDL', 'ME' => 'EUR',
        'MF' => 'EUR', 'MG' => 'MGA', 'MH' => 'USD', 'MK' => 'MKD', 'ML' => 'XOF',
        'MM' => 'MMK', 'MN' => 'MNT', 'MO' => 'MOP', 'MP' => 'USD', 'MQ' => 'EUR',
        'MR' => 'MRU', 'MS' => 'XCD', 'MT' => 'EUR', 'MU' => 'MUR', 'MV' => 'MVR',
        'MW' => 'MWK', 'MX' => 'MXN', 'MY' => 'MYR', 'MZ' => 'MZN', 'NA' => 'NAD',
        'NC' => 'XPF', 'NE' => 'XOF', 'NF' => 'AUD', 'NG' => 'NGN', 'NI' => 'NIO',
        'NL' => 'EUR', 'NO' => 'NOK', 'NP' => 'NPR', 'NR' => 'AUD', 'NU' => 'NZD',
        'NZ' => 'NZD', 'OM' => 'OMR', 'PA' => 'PAB', 'PE' => 'PEN', 'PF' => 'XPF',
        'PG' => 'PGK', 'PH' => 'PHP', 'PK' => 'PKR', 'PL' => 'PLN', 'PM' => 'EUR',
        'PN' => 'NZD', 'PR' => 'USD', 'PS' => 'ILS', 'PT' => 'EUR', 'PW' => 'USD',
        'PY' => 'PYG', 'QA' => 'QAR', 'RE' => 'EUR', 'RO' => 'RON', 'RS' => 'RSD',
        'RU' => 'RUB', 'RW' => 'RWF', 'SA' => 'SAR', 'SB' => 'SBD', 'SC' => 'SCR',
        'SD' => 'SDG', 'SE' => 'SEK', 'SG' => 'SGD', 'SH' => 'SHP', 'SI' => 'EUR',
        'SJ' => 'NOK', 'SK' => 'EUR', 'SL' => 'SLL', 'SM' => 'EUR', 'SN' => 'XOF',
        'SO' => 'SOS', 'SR' => 'SRD', 'SS' => 'SSP', 'ST' => 'STN', 'SV' => 'USD',
        'SX' => 'ANG', 'SY' => 'SYP', 'SZ' => 'SZL', 'TC' => 'USD', 'TD' => 'XAF',
        'TF' => 'EUR', 'TG' => 'XOF', 'TH' => 'THB', 'TJ' => 'TJS', 'TK' => 'NZD',
        'TL' => 'USD', 'TM' => 'TMT', 'TN' => 'TND', 'TO' => 'TOP', 'TR' => 'TRY',
        'TT' => 'TTD', 'TV' => 'AUD', 'TW' => 'TWD', 'TZ' => 'TZS', 'UA' => 'UAH',
        'UG' => 'UGX', 'UM' => 'USD', 'US' => 'USD', 'UY' => 'UYU', 'UZ' => 'UZS',
        'VA' => 'EUR', 'VC' => 'XCD', 'VE' => 'VES', 'VG' => 'USD', 'VI' => 'USD',
        'VN' => 'VND', 'VU' => 'VUV', 'WF' => 'XPF', 'WS' => 'WST', 'YE' => 'YER',
        'YT' => 'EUR', 'ZA' => 'ZAR', 'ZM' => 'ZMW', 'ZW' => 'ZWL'
    );

    // Helper function to filter enabled accounts
    function filterEnabledAccounts($accounts) {
        $filtered = array_filter($accounts, function($account) {
            $isEnabled = isset($account['enabled']) && $account['enabled'] == 1;
            return $isEnabled;
        });
        return $filtered;
    }
 
    // Fetch all payment options from the database
    $allBankTransfers = get_option('digages_dp_direct_bank_accounts', []);
    $allMobileMoney = get_option('digages_dp_direct_mobile_accounts', []);
    $allCryptoMoney = get_option('digages_dp_direct_crypto_accounts', []); 
    $allP2pPayments = get_option('digages_dp_direct_p2p_accounts', []);
     
    // Filter for enabled ones
    $bankTransfers = filterEnabledAccounts($allBankTransfers);
    $mobileMoney = filterEnabledAccounts($allMobileMoney);
    $cryptoMoney = filterEnabledAccounts($allCryptoMoney);
    $p2pPayments = filterEnabledAccounts($allP2pPayments);
 
 
    // Helper function to filter records by country
    function digages_dp_filter_by_country($items, $user_country, $country_field) {
        $geo_currency_enabled = get_option('digages_dp_geo_currency', 0);
        if ($geo_currency_enabled != 1) {
            return $items;
        }

        $filtered = array_filter($items, function($item) use ($user_country, $country_field) {
            if (!isset($item[$country_field]) || !is_array($item[$country_field])) {
                return true;
            }

            $countries = array_map('strtolower', array_map('trim', $item[$country_field]));

            if (in_array('all', $countries, true) || in_array(strtolower($user_country), $countries, true)) {
                return true;
            }

            return false;
        });

        return $filtered;
    }

    // Filter all payment methods by user country
    $filteredBankTransfers = digages_dp_filter_by_country($bankTransfers, $user_country, 'bank_country');
    $filteredMobileMoney = digages_dp_filter_by_country($mobileMoney, $user_country, 'mobile_country');
    $filteredCryptoMoney = digages_dp_filter_by_country($cryptoMoney, $user_country, 'crypto_country');
    $filteredP2PPayments = digages_dp_filter_by_country($p2pPayments, $user_country, 'p2p_country'); 

    // NEW: Apply currency-based prioritization to filtered results
    // Pass the checkout currency as the default currency parameter
    $filteredBankTransfers = digages_dp_prioritize_by_currency($filteredBankTransfers, $user_country, 'bank_currency', $country_currency_map, $currency);
    $filteredMobileMoney = digages_dp_prioritize_by_currency($filteredMobileMoney, $user_country, 'mobile_currency', $country_currency_map, $currency);
    $filteredP2PPayments = digages_dp_prioritize_by_currency($filteredP2PPayments, $user_country, 'p2p_currency', $country_currency_map, $currency);

    // Re-index arrays to fix potential issues with array_map
    $filteredBankTransfers = array_values($filteredBankTransfers);
    $filteredMobileMoney = array_values($filteredMobileMoney);
    $filteredCryptoMoney = array_values($filteredCryptoMoney);
    $filteredP2PPayments = array_values($filteredP2PPayments);
 

$popconvertoptiondb = get_option( 'digages_dp_crypto_transfer_convert' );
$digagespopcyp = 'no'; 
    
$qrcodedown = plugins_url('../../assets/img/qrdown.svg', __FILE__); 
$paydshowimg = plugins_url('../../assets/img/showpay.svg', __FILE__); 
$qrpayshowimg = plugins_url('../../assets/img/showqr.svg', __FILE__); 


$cart_total = digages_wp_payment_session('amount');
$cart_total_float = $cart_total; 

// Transform bank transfers data
// if (empty($filteredBankTransfers)) {
//     $formattedBankTransfers = [];
// } else {
    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
    $formattedBankTransfers = array_map(function ($item) use ($currency, $cart_total_float, $cart_total, $image_url, $user_country, $filteredBankTransfers, $qrcodedown, $paydshowimg, $qrpayshowimg) {
    // Determine which wrapper to use based on availability of sort code, iban, or swift
    $wrapperClass = (empty($item['sort_code']) && empty($item['iban']) && empty($item['bic_swift']) && empty($item['routing_number']) ) ? 'btssr3' : 'btssr4';
    $outerwrapperClass = (empty($item['sort_code']) && empty($item['iban']) && empty($item['bic_swift']) && empty($item['routing_number']) ) ? 'outer-wrapperp3' : 'tumaz-sccrrit';
    
    $tdisplayrec = $item['display'];
    $sisplaystyle="";
    $sisplaystyle2 = '';
    $styleblc1 = 'style="display:none;"';
    $styleblc2 = '';
    if($tdisplayrec =="qrcodefirst")
    {
    $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="onlyqrcode")
    {
        $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="hideqrcode")
    {
    $sisplaystyle = $styleblc2;  
    $sisplaystyle2 = $styleblc1;      
    }
    else
    {
    $sisplaystyle = $styleblc2;
    $sisplaystyle2 = $styleblc1;
    } 

    $details = '<div class="' . $outerwrapperClass . ' digages-detailspopshow " '. $sisplaystyle .'><div class="' . $wrapperClass . '">
    <div class="rowt">
    <div class="colt-7">
    <div class="rowt rowt-colts-1">
    <div class="colt bdttcxt">'. esc_html__('BANK NAME', 'direct-payments-wp').'</div>
    <div class="colt bdttcxtw">' . ($item['bank_name'] ?? '') . '</div> 
    </div>
    </div>';
    // Only add the "Change" button if more than one record exists in filtered bank transfers
    if (count($filteredBankTransfers) > 1) {
    $details .= '<div class="text-end colt-5 kjfk"><span class="chaabtnd changeSelection tumaz_hand_pointer">'. esc_html__('Change', 'direct-payments-wp'). '</span></div>';
    }
    $details .= '</div>
     <div class="colt tlks">
     <div class="rowt rowt-colts-1">
     <div class="colt bdttcxt">'. esc_html__('ACCOUNT NUMBER', 'direct-payments-wp'). '</div>
     <div class="colt bdttcxtw">
     <div class="rowt digagescopybank-container account-container">
     <div class="colt-10 numb digages_breakword digagestext-to-copybank accounnumber" style="overflow-wrap: break-word !important;">' . ($item['account_number'] ?? '') . '</div> 
     <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_url) . '"></span></div>
     </div>
     </div>
     </div>
     </div>
     <div class="colt tlks">
     <div class="rowt rowt-colts-1">
     <div class="colt bdttcxt">'. esc_html__('AMOUNT', 'direct-payments-wp'). '</div>
     <div class="colt bdttcxtw">
     <div class="rowt digagescopybank-container account-container">
     <div class="colt-10 "><b>
     <span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span><span class="digagestext-to-copybank accounnumber" style="display: none;"><span class="digages-woodp-order-amount-simplified"></span></span></b></div> 
     <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_url) . '" /></span></div>
     </div>
     </div>
     </div>
     </div>
     <div class="colt tlks">
     <div class="rowt rowt-colts-1">
     <div class="colt bdttcxt">'. esc_html__('ACCOUNT NAME', 'direct-payments-wp'). '</div>
     <div class="colt bdttcxtw accntnamv">'. ($item['account_name'] ?? '') . '</div> 
     </div>
     </div>';
    // Append conditional details for sort code, iban, swift
    $conditionalDetails = '';
    if (!empty($item['sort_code'])) {
    $conditionalDetails .= '
    <div class="colt tlks">
    <div class="rowt rowt-colts-1">
    <div class="colt bdttcxt">'. esc_html__('SORT CODE', 'direct-payments-wp'). '</div>
    <div class="colt bdttcxtw">
    <div class="rowt digagescopybank-container">
    <div class="colt-10 digagestext-to-copybank accounnumber">' . ($item['sort_code'] ?? '') . '</div> 
    <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class=""><img src="' . esc_url($image_url) . '" /></span></div>
    </div>
    </div>
    </div>
    </div>';
    }

    if (!empty($item['iban'])) {
    $conditionalDetails .= '
    <div class="colt tlks">
    <div class="rowt rowt-colts-1">
    <div class="colt bdttcxt">'. esc_html__('IBAN', 'direct-payments-wp'). '</div>
    <div class="colt bdttcxtw">
    <div class="rowt digagescopybank-container account-container">
    <div class="colt-10 digagestext-to-copybank accounnumber">' . ($item['iban'] ?? '') . '</div> 
    <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_url) . '" /></span></div>
    </div>
    </div>
    </div>
    </div>';
    }
    if (!empty($item['bic_swift'])) {
    $conditionalDetails .= '
    <div class="colt tlks">
    <div class="rowt rowt-colts-1">
    <div class="colt bdttcxt">'. esc_html__('BIC/SWIFT', 'direct-payments-wp'). '</div>
    <div class="colt bdttcxtw">
    <div class="rowt digagescopybank-container account-container">
    <div class="colt-10 digagestext-to-copybank accounnumber">' . ($item['bic_swift'] ?? '') . '</div> 
    <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_url) . '" /></span></div>
    </div>
    </div>
    </div>
    </div>';
    }
    if (!empty($item['routing_number'])) {
    $conditionalDetails .= '
    <div class="colt tlks">
    <div class="rowt rowt-colts-1">
    <div class="colt bdttcxt">'. esc_html__('Routing Number', 'direct-payments-wp'). '</div>
    <div class="colt bdttcxtw">
    <div class="rowt digagescopybank-container account-container">
    <div class="colt-10 digagestext-to-copybank accounnumber">' . ($item['routing_number'] ?? '') . '</div> 
    <div class="colt-2t digagescopybank-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_url) . '" /></span></div>
    </div>
    </div>
    </div>
    </div>';
    }
    
    
$qrcode = ' 
<div class="digages_woodp_qrcimgBox digages-qrcodepopshow " '. $sisplaystyle2 .'>
<div class="digages_woodp_qrcimgBox3"> 

  <div class="digages_woodp_qrcimgInner">
    <img src="' . ($item['qr_code_url'] ?? '') . '" class="digages_woodp_qrcmyImg" />
  </div>
  <div class="digages_woodp_qrcscroll_down"><img src="' . ($qrcodedown) . '" /></div>
  
</div>
</div>';

    // Append conditional details for sort code, iban, swift
$chaypay = '';
$displayrec = $item['display'];

if ($displayrec =='default') {
$chaypay = '
<div class="digages-qrcodepop"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop" style="display:none;"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
}
elseif ($displayrec =='qrcodefirst') {
$chaypay = '
<div class="digages-qrcodepop" style="display:none;"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
} 
else
{
$chaypay = '';
} 

    // Combine all details
    return [
    'id' => uniqid(),
    'name' => $item['bank_name'] ?? '',
    'details' => $details . $conditionalDetails . '</div></div>' . $qrcode . $chaypay // closing wrapper div
     ];
    }, $filteredBankTransfers); 
//}

// Transform mobile money data (only filtered records)
$formattedMobileMoney = array_map(function ($item) use ($currency, $cart_total_float , $cart_total, $filteredMobileMoney, $qrcodedown, $paydshowimg, $qrpayshowimg) {
$image_urlw = plugins_url('../../assets/img/copy.svg', __FILE__); 
// Set up the mobile money details

    $tdisplayrec = $item['mobile_display'];
    $sisplaystyle="";
    $sisplaystyle2 = '';
    $styleblc1 = 'style="display:none;"';
    $styleblc2 = '';
    if($tdisplayrec =="qrcodefirst")
    {
    $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="onlyqrcode")
    {
        $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="hideqrcode")
    {
    $sisplaystyle = $styleblc2;  
    $sisplaystyle2 = $styleblc1;      
    }
    else
    {
    $sisplaystyle = $styleblc2;
    $sisplaystyle2 = $styleblc1;
    }

$details = '
<div class="btssr3 digages-detailspopshow " '. $sisplaystyle .'>
<div class="rowt">
<div class="colt-7">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">' .esc_html__('MOBILE MONEY PROVIDER', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">' . ($item['mobile_name'] ?? '') . '</div>
</div>
</div>';
// Only add the "Change" button if more than one record exists in filtered mobile money options
if (count($filteredMobileMoney) > 1) {
$details .= '<div class="text-end colt-5 kjf"><span class="chaabtnd mobmonchangeSelection tumaz_hand_pointer">Change</span></div>';
}
$details .= '</div>
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('PHONE NUMBER', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">
<div class="rowt digagesmobcopy-container account-container">
<div class="colt-10 ssns digages_breakword digagesmobtext-to-copy accounnumber" style="overflow-wrap: break-word !important;">' . ($item['phone_number'] ?? '') . '</div> 
<div class="colt-2t digagesmobcopy-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_urlw) . '" /></span></div>
</div>
</div>
</div>
</div>
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('AMOUNT', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">
<div class="rowt digagesmobcopy-container account-container">
<div class="colt-10"><b>
<span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span><span class="digagesmobtext-to-copy accounnumber" style="display: none;"><span class="digages-woodp-order-amount-simplified"></span></span></b></div> 
<div class="colt-2t digagesmobcopy-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_urlw) . '" /></span></div>
</div>
</div>
</div>
</div>
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('ACCOUNT NAME', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw accntnam">' . ($item['account_name'] ?? '') . '</div> 
</div>
</div>
</div>';


    
$qrcode = '
<div class="digages_woodp_qrcimgBox digages-qrcodepopshow" '. $sisplaystyle2 .'>
<div class="digages_woodp_qrcimgBox3"> 

  <div class="digages_woodp_qrcimgInner">
    <img src="' . ($item['mobile_qr_code_url'] ?? '') . '" class="digages_woodp_qrcmyImg" />
  </div>
  <div class="digages_woodp_qrcscroll_down"><img src="' . ($qrcodedown) . '" /></div>
  
</div>
</div>'; 


    // Append conditional details for sort code, iban, swift
$chaypay = '';
$displayrec = $item['mobile_display'];

if ($displayrec =='default') {
$chaypay = '
<div class="digages-qrcodepop"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop" style="display:none;"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
}
elseif ($displayrec =='qrcodefirst') {
$chaypay = '
<div class="digages-qrcodepop" style="display:none;"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
} 
else
{
$chaypay = '';
} 

// Combine all details
return [
'id' => uniqid(),
'name' => $item['mobile_name'] ?? '',
'details' => $details . $qrcode . $chaypay // closing wrapper div
];
}, $filteredMobileMoney);

// Transform crypto money data (only filtered records)
$formattedcryptoMoney = array_map(function ($item) use ($currency, $cart_total_float , $cart_total, $filteredCryptoMoney, $popconvertoptiondb, $qrcodedown, $paydshowimg, $qrpayshowimg) {
$image_urlw = plugins_url('../../assets/img/copy.svg', __FILE__); 

    
    $tdisplayrec = $item['crypto_display'];
    $sisplaystyle="";
    $sisplaystyle2 = '';
    $styleblc1 = 'style="display:none;"';
    $styleblc2 = '';
    if($tdisplayrec =="qrcodefirst")
    {
    $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="onlyqrcode")
    {
        $sisplaystyle = $styleblc1;
    $sisplaystyle2 = $styleblc2;
    }
    elseif($tdisplayrec =="hideqrcode")
    {
    $sisplaystyle = $styleblc2;  
    $sisplaystyle2 = $styleblc1;      
    }
    else
    {
    $sisplaystyle = $styleblc2;
    $sisplaystyle2 = $styleblc1;
    } 

// Set up the crypto money details
$details = '
<div class="btssr3 digages-detailspopshow " '. $sisplaystyle .'>
<div class="rowt">
<div class="colt-7">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('CRYPTOCURRENCY', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">' . (!empty($item['crypto_symbol']) ? $item['crypto_symbol'] : $item['crypto_name']) . '</div>
</div>
</div>';
// Only add the "Change" button if more than one record exists in filtered crypto money options
if (count($filteredCryptoMoney) > 1) {
$details .= '<div class="text-end colt-5 kjf"><span class="chaabtnd crymonchangeSelection tumaz_hand_pointer">'. esc_html__('Change', 'direct-payments-wp').'</span></div>';
}
$details .= '</div> 
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('NETWORK', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw cryptoaccntnam">' . ($item['account_name'] ?? '') . '</div> 
</div>
</div> 
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('WALLET ADDRESS', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">
<div class="rowt digagescrypcopy-container account-container">
<div class="colt-10 cryptossns digagescryptext-to-copy digages_breakword accounnumber" style="overflow-wrap: break-word !important;">' . ($item['phone_number'] ?? '') . '</div> 
<div class="colt-2t digagescrypcopy-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_urlw) . '" /></span></div>
</div>
</div>
</div>
</div>
<div class="colt tlks">
<div class="rowt rowt-colts-1">
<div class="colt bdttcxt">'. esc_html__('AMOUNT', 'direct-payments-wp'). '</div>
<div class="colt bdttcxtw">
<div class="rowt digagescrypcopy-container account-container">';
if ($popconvertoptiondb =='yes' ) 
    {
$details .= '<div class="colt-10"><b>
<span class="digagescryptext-to-copy accounnumber">
<span class="digages-woodp-crypto-amount">'. ($cart_total_float).' </span></span>
<span class="digages-woodp-crypto-currencyr">' . ($item['crypto_symbol'] ?? '') . '</span>
<span class="digages-woodp-crypto-currency">' . ($item['crypto_name'] ?? '') . '</span>
<span style="display: none;">
<span class="digages-woodp-order-amount-simplifiedqq">'. ($cart_total_float).'</span>
<span class="digages-woodp-order-currency"></span>
<span class="digages-woodp-order-amount-simplified"></span></span></b></div>';
    } 
    else 
        {
$details .= '<div class="colt-10"><b>
<span class="digages-woodp-order-currency"></span><span class="digages-woodp-order-amount"></span><span class="digagescryptext-to-copy accounnumber" style="display: none;"><span class="digages-woodp-order-amount-simplified"></span></span></b></div>';
        }        
$details .= '
<div class="colt-2t digagescrypcopy-button tumaz_hand_pointer"><span class="copybank"><img src="' . esc_url($image_urlw) . '" /></span></div>
</div>
</div>
</div>
</div>
</div>';


    
$qrcode = ' 
<div class="digages_woodp_qrcimgBox digages-qrcodepopshow" '. $sisplaystyle2 .'>
<div class="digages_woodp_qrcimgBox3"> 

  <div class="digages_woodp_qrcimgInner">
    <img src="' . ($item['crypto_qr_code_url'] ?? '') . '" class="digages_woodp_qrcmyImg" />
  </div>
  <div class="digages_woodp_qrcscroll_down"><img src="' . ($qrcodedown) . '" /></div>
  
</div>
</div>';


    // Append conditional details for sort code, iban, swift
$chaypay = '';
$displayrec = $item['crypto_display'];

if ($displayrec =='default') {
$chaypay = '
<div class="digages-qrcodepop"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop" style="display:none;"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
}
elseif ($displayrec =='qrcodefirst') {
$chaypay = '
<div class="digages-qrcodepop" style="display:none;"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
<div class="digages-actdetailpop"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
';
} 
else
{
$chaypay = '';
} 
 
// Combine all details

return [
'id' => uniqid(),
'name' => !empty($item['crypto_symbol']) ? $item['crypto_symbol'] : $item['crypto_name'],
'details' => $details . $qrcode . $chaypay // closing wrapper div
];
}, $filteredCryptoMoney);

// Transform P2P payments data (only filtered records)
$formattedP2PPayments = array_map(function ($item) use ($currency, $cart_total) {
return [
'id' => uniqid(),
'name' => $item['p2p_name'] ?? '',
'details' => ''
];
}, $filteredP2PPayments);

// Prepare the data structure
$data = [
'bankTransfers' => $formattedBankTransfers,
'mobileMoney' => $formattedMobileMoney,
'cryptoMoney' => $formattedcryptoMoney,
'p2pPayments' => $formattedP2PPayments,
        'currency' => $currency,
        'cart_total' => $cart_total,
];

// Return the data as a successful AJAX response
wp_send_json_success($data);
}
 

// Helper: remove duplicate consecutive words or values
function digages_dp_direct_clean_duplicate($value) {
    // Trim first
    $value = trim($value);

    // If it’s email or looks like text duplicated, cut it in half
    $len = strlen($value);
    if ($len % 2 === 0) {
        $half = substr($value, 0, $len / 2);
        if ($half . $half === $value) {
            return $half;
        }
    }

    return $value;
}
 

function digages_dp_amount_clean_duplicates($input) {
    // Keep digits and decimal point, then format properly
    $input = trim(preg_replace('/[^0-9.]/', '', $input));
    if (empty($input)) return '';

    // Deduplicate logic (if still needed)
    $prev = '';
    while ($prev !== $input) {
        $prev = $input;
        $len = strlen($input);
        for ($i = 1; $i <= $len / 2; $i++) {
            $chunk = substr($input, 0, $i);
            if ($len % $i === 0) {
                $repeated = str_repeat($chunk, $len / $i);
                if ($repeated === $input) {
                    $input = $chunk;
                    break;
                }
            }
        }
    }
    return $input;
}

add_action('wp_ajax_digages_dp_send_p2p_confirmation', 'digages_dp_send_p2p_confirmation');
add_action('wp_ajax_nopriv_digages_dp_send_p2p_confirmation', 'digages_dp_send_p2p_confirmation');  // For non-logged-in users

function digages_dp_send_p2p_confirmation() {
    // Ensure the necessary parameters are received
    if (isset($_POST['order_id']) && isset($_POST['user_email']) && isset($_POST['p2p_details'])) {
        
    // Verify nonce
    check_ajax_referer('digages_dp_send_p2p_confirmation', 'nonce');

    // Deduplication guard: prevent duplicate emails for the same order
    $order_id_raw = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
    $lock_key = 'digages_email_lock_' . md5($order_id_raw);
    if (get_transient($lock_key)) {
        wp_send_json_success(['message' => 'Duplicate request skipped.']);
        wp_die();
    }
    set_transient($lock_key, 1, 60);
 
global $wpdb;

// Check if the required POST variables are set before processing
// Sanitize and unslash input in the same line, checking for existence
$order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
$user_email = isset($_POST['user_email']) ? sanitize_email(wp_unslash($_POST['user_email'])) : '';
$p2p_details = isset($_POST['p2p_details']) ? wp_kses_post(wp_unslash($_POST['p2p_details'])) : '';
$p2p_teldetails = isset($_POST['p2p_teldetails']) ? wp_kses_post(wp_unslash($_POST['p2p_teldetails'])) : '';
$p2p_cusdetails = isset($_POST['p2p_cusdetails']) ? wp_kses_post(wp_unslash($_POST['p2p_cusdetails'])) : '';
$dtum_amount = isset($_POST['dtum_amount']) ? sanitize_text_field(wp_unslash($_POST['dtum_amount'])) : '';
$bankName = isset($_POST['bankName']) ? wp_kses_post(wp_unslash($_POST['bankName'])) : '';
$phoneNumber = isset($_POST['phoneNumber']) ? wp_kses_post(wp_unslash($_POST['phoneNumber'])) : '';
$accountName = isset($_POST['accountName']) ? wp_kses_post(wp_unslash($_POST['accountName'])) : ''; 
$woodpcurrency = isset($_POST['woodpcurrency']) ? wp_kses_post(wp_unslash($_POST['woodpcurrency'])) : '';
$woodpcurrencyamountraw = isset($_POST['woodpcurrencyamount']) ? wp_kses_post(wp_unslash($_POST['woodpcurrencyamount'])) : '';

$woodpcurrencyamount = digages_dp_amount_clean_duplicates($woodpcurrencyamountraw);


// Decode HTML entities for proper display of any currency symbol 
$ordercurrency = html_entity_decode(wp_strip_all_tags(get_option('digages_direct_payments_currencies')));
 

// Clean duplicates inside HTML
$p2p_details = preg_replace_callback(
    '/<span class="(tumazp2pname|tumazp2ptype|tumazp2pid|tumazp2paccount)">(.*?)<\/span>/is',
    function ($matches) {
        $clean = digages_dp_direct_clean_duplicate($matches[2]);
        return '<span class="' . esc_attr($matches[1]) . '">' . esc_html($clean) . '</span>';
    },
    $p2p_details
);

$p2p_teldetails = preg_replace_callback(
    '/<span class="(tumazp2pname|tumazp2ptype|tumazp2pid|tumazp2paccount)">(.*?)<\/span>/is',
    function ($matches) {
        $clean = digages_dp_direct_clean_duplicate($matches[2]);
        return '<span class="' . esc_attr($matches[1]) . '">' . esc_html($clean) . '</span>';
    },
    $p2p_teldetails
);
 

// Insert the payment confirmation into the database
$table_name = $wpdb->prefix . 'digages_screenshots';

$screenshot_url = $wpdb->get_var($wpdb->prepare(
    "SELECT screenshot_url FROM $table_name WHERE order_id = %s LIMIT 1",
    $order_id
));
  

$scrimg = $screenshot_url;
$scrimglink = $scrimg;
 

// Initialize default image extension
$image_extension = '';

if (!empty($scrimg)) {
    // Determine the image extension only if $scrimg is not empty
    $image_extension = pathinfo($scrimg, PATHINFO_EXTENSION);
}
 


// Send the email to the configured admin alert recipients
$admin_email = digages_dp_get_payment_alert_admin_emails();
$admin_subject = 'Payment of ' . $ordercurrency.' '.$woodpcurrencyamount . ' from ' . $user_email; 

$admin_message = '<p>' . html_entity_decode( $p2p_details, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) . '</p>';

$telegram_message = '<p>' . html_entity_decode( $p2p_teldetails, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) . '</p>';
 

// Set the email headers to send HTML
$headers = array('Content-Type: text/html; charset=UTF-8');   

$attachments = array();
if (!empty($scrimglink)) {
    $image_data = wp_remote_get($scrimglink);
    if (is_wp_error($image_data)) {
        // Log the error if the image couldn't be fetched
        error_log('Error fetching image data: ' . $image_data->get_error_message());
    } else {
         
    global $wp_filesystem;

    // Initialize the WP_Filesystem
    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    WP_Filesystem();

    // Set the path for the temporary file with the correct extension
    $temp_file = wp_tempnam() . '.' . $image_extension;

    // Save the image to the temporary file
    $wp_filesystem->put_contents($temp_file, wp_remote_retrieve_body($image_data));

    // Add the attachment to the email
    $attachments = array($temp_file);

    // Attempt to send the email to admin
    $admin_mail_sent = wp_mail($admin_email, $admin_subject, $admin_message, $headers, $attachments);

    // Clean up the temporary file
    wp_delete_file($temp_file);
  
// Send Telegram message via API 
// Get the option from the database
$settings = get_option('digages_direct_payments_settings');
 
$enable_telegram = '';
$enable_telegram_proof = '';

// Make sure it's an array 
if (is_array($settings)) {
    $enable_telegram       = in_array('enable_telegram', $settings, true);
    $enable_telegram_proof = in_array('enable_telegram_proof', $settings, true);
}
 
    $telegram_chatid  =  get_option('digages_direct_payments_telegram_id'); 

if ($enable_telegram) {
      
$teleimg = 'https://digages.com/img.png';
 
if (!empty($scrimglink) ) {
$teleimg = $scrimglink;
}
  
 
                $telegram_data = [ 
                    'chat_id' => $telegram_chatid,
                    'message' => $telegram_message,
                    'image_url' => $teleimg
                ];
 

                    $time = gmdate("His");  

                                // Prepare the Telegram API URL with a timestamp to prevent caching
                $telegram_url = 'https://digages.com/app/api/telegram/telegram.php?v=' . time();

                // Make the POST request using WordPress HTTP API
                $response = wp_remote_post($telegram_url, array(
                    'method'      => 'POST',
                    'body'        => $telegram_data, // Assuming $telegram_data is already defined
                    'timeout'     => 10,
                    'sslverify'   => false, // Equivalent to CURLOPT_SSL_VERIFYPEER, false
                    'redirection' => 5,    // Default redirection limit
                ));

                // Check for WP_Error
                if (is_wp_error($response)) {
                    $error_message = $response->get_error_message();
                   // error_log('Telegram API WP_Error: ' . $error_message);
                } else {
                    // Get the HTTP status code
                    $http_code = wp_remote_retrieve_response_code($response);
                    
                    // Get the response body
                    $telegram_response = wp_remote_retrieve_body($response);
                    
                    // Decode the JSON response
                    $telegram_result = json_decode($telegram_response, true);
                    
                    if ($telegram_result && isset($telegram_result['success']) && $telegram_result['success']) {
                      //  error_log('Telegram message and photo sent successfully: ' . $telegram_result['message']);
                    } else {
                        $error_message = isset($telegram_result['message']) ? $telegram_result['message'] : 'Unknown error';
                       // error_log('Telegram API Error: ' . $error_message . ' (HTTP ' . $http_code . ')');
                    }
                } 

            }


    if ($admin_mail_sent) {
        // Email was sent successfully
        // error_log('Email sent');
    } else {
        // Email failed to send
        // error_log('Email not sent');
    }
}
}


    
    } else {
        wp_send_json_error('Invalid data provided.');
    }

    wp_die();  // Terminate the script
}



// email skip




add_action('wp_ajax_digages_dp_send_p2p_confirmation_skip', 'digages_dp_send_p2p_confirmation_skip');
add_action('wp_ajax_nopriv_digages_dp_send_p2p_confirmation_skip', 'digages_dp_send_p2p_confirmation_skip');  // For non-logged-in users

function digages_dp_send_p2p_confirmation_skip() {
    // Ensure the necessary parameters are received
    if (isset($_POST['order_id']) && isset($_POST['user_email']) && isset($_POST['p2p_details'])) {
        
    // Verify nonce
    check_ajax_referer('digages_dp_send_p2p_confirmation', 'nonce');

    // Deduplication guard: prevent duplicate emails for the same order
    $order_id_raw = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
    $lock_key = 'digages_email_lock_' . md5($order_id_raw);
    if (get_transient($lock_key)) {
        wp_send_json_success(['message' => 'Duplicate request skipped.']);
        wp_die();
    }
    set_transient($lock_key, 1, 60);
 
global $wpdb;

// Check if the required POST variables are set before processing
// Sanitize and unslash input in the same line, checking for existence
$order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
$user_email = isset($_POST['user_email']) ? sanitize_email(wp_unslash($_POST['user_email'])) : '';
$p2p_details = isset($_POST['p2p_details']) ? wp_kses_post(wp_unslash($_POST['p2p_details'])) : '';
$p2p_teldetails = isset($_POST['p2p_teldetails']) ? wp_kses_post(wp_unslash($_POST['p2p_teldetails'])) : '';
$p2p_cusdetails = isset($_POST['p2p_cusdetails']) ? wp_kses_post(wp_unslash($_POST['p2p_cusdetails'])) : '';
$dtum_amount = isset($_POST['dtum_amount']) ? sanitize_text_field(wp_unslash($_POST['dtum_amount'])) : '';
$bankName = isset($_POST['bankName']) ? wp_kses_post(wp_unslash($_POST['bankName'])) : '';
$phoneNumber = isset($_POST['phoneNumber']) ? wp_kses_post(wp_unslash($_POST['phoneNumber'])) : '';
$accountName = isset($_POST['accountName']) ? wp_kses_post(wp_unslash($_POST['accountName'])) : ''; 
$woodpcurrency = isset($_POST['woodpcurrency']) ? wp_kses_post(wp_unslash($_POST['woodpcurrency'])) : '';

$woodpcurrencyamountraw = isset($_POST['woodpcurrencyamount']) ? wp_kses_post(wp_unslash($_POST['woodpcurrencyamount'])) : '';

$woodpcurrencyamount = digages_dp_amount_clean_duplicates($woodpcurrencyamountraw);


// Decode HTML entities for proper display of any currency symbol 
$ordercurrency = html_entity_decode(wp_strip_all_tags(get_option('digages_direct_payments_currencies')));
 

// Clean duplicates inside HTML
$p2p_details = preg_replace_callback(
    '/<span class="(tumazp2pname|tumazp2ptype|tumazp2pid|tumazp2paccount)">(.*?)<\/span>/is',
    function ($matches) {
        $clean = digages_dp_direct_clean_duplicate($matches[2]);
        return '<span class="' . esc_attr($matches[1]) . '">' . esc_html($clean) . '</span>';
    },
    $p2p_details
);

$p2p_teldetails = preg_replace_callback(
    '/<span class="(tumazp2pname|tumazp2ptype|tumazp2pid|tumazp2paccount)">(.*?)<\/span>/is',
    function ($matches) {
        $clean = digages_dp_direct_clean_duplicate($matches[2]);
        return '<span class="' . esc_attr($matches[1]) . '">' . esc_html($clean) . '</span>';
    },
    $p2p_teldetails
);
 
  
  
// Send the email to the configured admin alert recipients
$admin_email = digages_dp_get_payment_alert_admin_emails();
$admin_subject = 'Payment of ' . $ordercurrency.' '.$woodpcurrencyamount . ' from ' . $user_email; 

$admin_message = '<p>' . html_entity_decode( $p2p_details, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) . '</p>';

$telegram_message = '<p>' . html_entity_decode( $p2p_teldetails, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) . '</p>';
 

// Set the email headers to send HTML
$headers = array('Content-Type: text/html; charset=UTF-8');   

 
    // Attempt to send the email to admin
    $admin_mail_sent = wp_mail($admin_email, $admin_subject, $admin_message, $headers);
 
// Send Telegram message via API 
// Get the option from the database
$settings = get_option('digages_direct_payments_settings');
 
$enable_telegram = '';
$enable_telegram_proof = '';

// Make sure it's an array 
if (is_array($settings)) {
    $enable_telegram       = in_array('enable_telegram', $settings, true);
    $enable_telegram_proof = in_array('enable_telegram_proof', $settings, true);
}
 
    $telegram_chatid  =  get_option('digages_direct_payments_telegram_id'); 

if ($enable_telegram) {
      
$teleimg = 'https://digages.com/img.png';
  
  
 
                $telegram_data = [ 
                    'chat_id' => $telegram_chatid,
                    'message' => $telegram_message,
                    'image_url' => $teleimg
                ];
 

                    $time = gmdate("His");  

                                // Prepare the Telegram API URL with a timestamp to prevent caching
                $telegram_url = 'https://digages.com/app/api/telegram/telegram.php?v=' . time();

                // Make the POST request using WordPress HTTP API
                $response = wp_remote_post($telegram_url, array(
                    'method'      => 'POST',
                    'body'        => $telegram_data, // Assuming $telegram_data is already defined
                    'timeout'     => 10,
                    'sslverify'   => false, // Equivalent to CURLOPT_SSL_VERIFYPEER, false
                    'redirection' => 5,    // Default redirection limit
                ));

                // Check for WP_Error
                if (is_wp_error($response)) {
                    $error_message = $response->get_error_message();
                   // error_log('Telegram API WP_Error: ' . $error_message);
                } else {
                    // Get the HTTP status code
                    $http_code = wp_remote_retrieve_response_code($response);
                    
                    // Get the response body
                    $telegram_response = wp_remote_retrieve_body($response);
                    
                    // Decode the JSON response
                    $telegram_result = json_decode($telegram_response, true);
                    
                    if ($telegram_result && isset($telegram_result['success']) && $telegram_result['success']) {
                      //  error_log('Telegram message and photo sent successfully: ' . $telegram_result['message']);
                    } else {
                        $error_message = isset($telegram_result['message']) ? $telegram_result['message'] : 'Unknown error';
                       // error_log('Telegram API Error: ' . $error_message . ' (HTTP ' . $http_code . ')');
                    }
                } 

            }


    if ($admin_mail_sent) {
        // Email was sent successfully
        // error_log('Email sent');
    } else {
        // Email failed to send
        // error_log('Email not sent');
    }  
    
    } else {
        wp_send_json_error('Invalid data provided.');
    }

    wp_die();  // Terminate the script
}



?>   
