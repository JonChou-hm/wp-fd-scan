<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/** Admin-only information link. Direct checkout is never guessed or activated before publication. */
final class ProductLinks
{
    public static function catalog(): string
    {
        $url = defined('AIST_PRODUCT_CATALOG_URL') ? trim((string) AIST_PRODUCT_CATALOG_URL) : 'https://www.reklamni-poradenstvi.cz/';
        if (function_exists('apply_filters')) {
            $url = trim((string) apply_filters('aist_product_catalog_url', $url));
        }
        return $url;
    }

    public static function pro(): string
    {
        $url = defined('AIST_PRO_PRODUCT_URL') ? trim((string) AIST_PRO_PRODUCT_URL) : self::catalog();
        if (function_exists('apply_filters')) {
            $url = trim((string) apply_filters('aist_pro_product_url', $url));
        }
        return $url;
    }

    /** Optional direct WooCommerce product URL. Intentionally empty until checkout exists. */
    public static function purchase(): string
    {
        $url = defined('AIST_PRO_PURCHASE_URL') ? trim((string) AIST_PRO_PURCHASE_URL) : '';
        if (function_exists('apply_filters')) {
            $url = trim((string) apply_filters('aist_pro_purchase_url', $url));
        }
        return $url;
    }
}
