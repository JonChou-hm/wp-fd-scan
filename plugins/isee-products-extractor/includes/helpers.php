<?php defined('ABSPATH') or die('No script kiddies please!');

/**
 * Calculate time ago 
 * @param date $date 
 * @return string  
 */
function wpeiTimeAgo($date)
{
    $timestamp = strtotime($date);
    $strTime = array("ثانیه", "دقیقه", "ساعت", "روز", "ماه", "سال");
    $length = array("60", "60", "24", "30", "12", "10");

    $currentTime = time();
    if ($currentTime >= $timestamp) {
        $diff     = time() - $timestamp;
        for ($i = 0; $diff >= $length[$i] && $i < count($length) - 1; $i++) {
            $diff = $diff / $length[$i];
        }

        $diff = round($diff);
        return $diff . " " . $strTime[$i] . " قبل ";
    }
}

/**
 * Get shop domain  
 * @return string  
 */
function wpeiGetShopDomain()
{
    if (WPEI_IS_DEV) {
        $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);
        return $config['TEST_DOMAIN'];
    }

    $siteUrl = wp_parse_url(get_site_url());
    return str_replace('www.', '', $siteUrl['host']);
}

/**
 * Get woocommerce currency unit
 * @return string
 */
function wpeiGetWoocommerceCurrency()
{
    $currencyUnit = 'تومان';
    if (class_exists('WooCommerce')) {
        switch (get_woocommerce_currency()) {
            case 'IRT':
                $currencyUnit = ' تومان ';
                break;
            case 'IRR':
                $currencyUnit = ' ریال ';
                break;
            default:
                $currencyUnit = ' $ ';
                break;
        }
    }

    return $currencyUnit;
}

/**
 * Check if site is active in isee
 * @return bool
 */
function wpeiIsSiteInactive()
{
    $statusOption = unserialize(get_option('site_status_in_isee'));
    return !boolval($statusOption['has_checked']) || $statusOption['site_id'] === '';
}
