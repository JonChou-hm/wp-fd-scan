<?php

namespace EAEE\Woo;


if (!defined('ABSPATH')) {
    exit;
}
class ShippingStatus
{
    const STATUS_KEY = 'wc-ea-shipped';
    const LABEL = 'Kargoya Verildi';

    const BARCODE_STATUS_KEY = 'wc-ea-packed';
    const BARCODE_LABEL = 'Paketlendi';

    public static function init()
    {
        add_action('init', [__CLASS__, 'register_post_status']);
        add_filter('wc_order_statuses', [__CLASS__, 'add_to_order_statuses']);
        add_filter('bulk_actions-edit-shop_order', [__CLASS__, 'add_bulk_action']);
        add_filter('bulk_actions-woocommerce_page_wc-orders', [__CLASS__, 'add_bulk_action']);
    }

    public static function register_post_status()
    {
        register_post_status(self::STATUS_KEY, [
            'label' => _x('Kargoya Verildi', 'Order status', 'eafatura-e-arsiv-entegrasyon'),
            'public' => true,
            'exclude_from_search' => false,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop(
                'Kargoya Verildi <span class="count">(%s)</span>',
                'Kargoya Verildi <span class="count">(%s)</span>',
                'eafatura-e-arsiv-entegrasyon'
            ),
        ]);
        register_post_status(self::BARCODE_STATUS_KEY, [
            'label' => _x('Paketlendi', 'Order status', 'eafatura-e-arsiv-entegrasyon'),
            'public' => true,
            'exclude_from_search' => false,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop(
                'Paketlendi <span class="count">(%s)</span>',
                'Paketlendi <span class="count">(%s)</span>',
                'eafatura-e-arsiv-entegrasyon'
            ),
        ]);
    }

    public static function add_to_order_statuses($order_statuses)
    {
        $new_statuses = [];
        foreach ($order_statuses as $key => $label) {
            $new_statuses[$key] = $label;
            if ($key === 'wc-processing') {
                $new_statuses[self::STATUS_KEY] = self::LABEL;
                $new_statuses[self::BARCODE_STATUS_KEY] = self::BARCODE_LABEL;
            }
        }
        if (!isset($new_statuses[self::BARCODE_STATUS_KEY])) {
            $new_statuses[self::BARCODE_STATUS_KEY] = self::BARCODE_LABEL;
        }
        return $new_statuses;
    }

    public static function add_bulk_action($bulk_actions)
    {
        $bulk_actions['mark_ea-shipped'] = 'Durumu Kargoya Verildi olarak değiştir';
        $bulk_actions['mark_ea-packed'] = 'Durumu Paketlendi olarak değiştir';
        return $bulk_actions;
    }
}
