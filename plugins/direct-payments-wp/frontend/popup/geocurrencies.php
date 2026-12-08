<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
$currencies = get_option('digages_dp_fiat_currencies', []);

if (is_array($currencies) && !empty($currencies)):
    // Get all payment method options
    $bank_accounts = get_option('digages_dp_direct_bank_accounts', []);
    $mobile_accounts = get_option('digages_dp_direct_mobile_accounts', []);
    $p2p_accounts = get_option('digages_dp_direct_p2p_accounts', []);
    
    // Function to extract enabled currencies from payment methods
    if (!function_exists('digages_dp_geo_get_enabled_currencies_from_accounts')) {
        function digages_dp_geo_get_enabled_currencies_from_accounts($accounts, $currency_key) {
            $enabled_currencies = [];
            if (is_array($accounts)) {
                foreach ($accounts as $account) {
                    if (isset($account['enabled']) && $account['enabled'] == 1 && isset($account[$currency_key])) {
                        $enabled_currencies[] = $account[$currency_key];
                    }
                }
            }
            return $enabled_currencies;
        }
    }
    
    // Get enabled currencies from each payment method
    $enabled_bank_currencies = digages_dp_geo_get_enabled_currencies_from_accounts($bank_accounts, 'bank_currency');
    $enabled_mobile_currencies = digages_dp_geo_get_enabled_currencies_from_accounts($mobile_accounts, 'mobile_currency');
    $enabled_p2p_currencies = digages_dp_geo_get_enabled_currencies_from_accounts($p2p_accounts, 'p2p_currency');
    
    // Combine all enabled currencies and remove duplicates
    $all_enabled_currencies = array_unique(array_merge(
        $enabled_bank_currencies,
        $enabled_mobile_currencies,
        $enabled_p2p_currencies
    ));
    
    // Filter the original currencies array to only include enabled ones
    $filtered_currencies = array_intersect($currencies, $all_enabled_currencies);
    
    // If no enabled currencies found, use empty array
    if (empty($filtered_currencies)) {
        $filtered_currencies = [];
    }
    
    // Get user's country for currency ordering
    $user_country = 'Unknown';
   $country_code = digages_iplocation_get_country_code();
    $user_country = $country_code;

    
    // Get the currency for user's country
    $user_currency = null;
    if ($user_country !== 'Unknown') {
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
        
        $country_currency_map = apply_filters('woocommerce_country_currency_map', $country_currency_map);
        
        if (isset($country_currency_map[$user_country])) {
            $user_currency = $country_currency_map[$user_country];
        }
    }
    
    // Reorder filtered currencies array to put user's currency first
    $ordered_currencies = $filtered_currencies;
    if ($user_currency && in_array($user_currency, $filtered_currencies)) {
        $ordered_currencies = array_diff($filtered_currencies, array($user_currency));
        array_unshift($ordered_currencies, $user_currency);
    }
    
    
    // Only show select if there are available currencies
    if (!empty($ordered_currencies)): ?>
        <select id="bank_currency" name="bank_currency" class="digages-woodp-payment-popup-currency-item-right">
            <?php foreach ($ordered_currencies as $currency): ?>
                <option value="<?php echo esc_attr($currency); ?>">
                    <?php echo esc_html($currency); ?>
                </option>
            <?php endforeach; ?>
        </select>
    <?php else: ?>
        <p><?php esc_html_e('No payment methods are currently available.', 'direct-payments-wp'); ?></p>
    <?php endif;
    
endif;
?>