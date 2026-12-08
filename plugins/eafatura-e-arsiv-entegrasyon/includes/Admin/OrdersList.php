<?php

namespace EAEE\Admin;

use EAEE\Repository\Options;
use EAEE\Services\ProductTrends;
use EAEE\Services\ShippingCarriers;

if (!defined('ABSPATH')) exit;

class OrdersList
{
    public static function register()
    {
        add_filter('manage_woocommerce_page_wc-orders_columns', [__CLASS__, 'add_columns'], 9999);
        add_action('manage_woocommerce_page_wc-orders_custom_column', [__CLASS__, 'render_cell'], 10, 2);
        add_filter('manage_edit-shop_order_columns', [__CLASS__, 'add_columns'], 9999);
        add_action('manage_shop_order_posts_custom_column', [__CLASS__, 'render_cell_legacy'], 10, 2);
    }

    public static function add_columns($cols)
    {
        if (!current_user_can('manage_woocommerce') || !get_option('eaee_license_id')) {
            return $cols;
        }

        if (!is_array($cols)) {
            $cols = [];
        }

        $can_show_invoice = true;
        $can_show_trend   = false;
        try {
            $can_show_trend = ProductTrends::isEnabled();
            if ($can_show_trend) {
                ProductTrends::maybeRefresh();
            }
        } catch (\Throwable $e) {
            $can_show_trend = false;
        }
        $can_show_barcode = eaee_has_shipping_settings();
        $shipped_status_enabled = (int) get_option('eaee_enable_shipped_status', 0);

        $new_cols = [];
        $inserted = false;

        foreach ($cols as $key => $value) {
            $new_cols[$key] = $value;

            if ($key === 'order_status' && ! $inserted) {

                if ($can_show_barcode && $shipped_status_enabled) {
                    $new_cols['eaee_pack'] = __('Paket', 'eafatura-e-arsiv-entegrasyon');
                }

                if ($can_show_barcode) {
                    $new_cols['eaee_barcode'] = __('Gönderi Barkodu', 'eafatura-e-arsiv-entegrasyon');
                }

                if ($can_show_invoice) {
                    $new_cols['eaee_invoice'] = __('Fatura', 'eafatura-e-arsiv-entegrasyon');
                }

                if ($can_show_trend) {
                    $new_cols['eaee_trend'] = __('Ürün Trendi', 'eafatura-e-arsiv-entegrasyon');
                }

                $inserted = true;
            }
        }

        if (! $inserted) {
            if ($can_show_barcode && $shipped_status_enabled) {
                $new_cols['eaee_pack'] = __('Paket', 'eafatura-e-arsiv-entegrasyon');
            }
            if ($can_show_barcode) {
                $new_cols['eaee_barcode'] = __('Gönderi Barkodu', 'eafatura-e-arsiv-entegrasyon');
            }
            if ($can_show_invoice) {
                $new_cols['eaee_invoice'] = __('Fatura', 'eafatura-e-arsiv-entegrasyon');
            }
            if ($can_show_trend) {
                $new_cols['eaee_trend'] = __('Ürün Trendi', 'eafatura-e-arsiv-entegrasyon');
            }
        }

        return $new_cols;
    }
    /** Bağlantı Eafatura.com panelinden kaldırılmışken oluşturma düğmelerinin yerine (Options::linkRemoved). Kesilmiş fatura/barkod bağlantıları görünür. */
    private static function unlinked(): string
    {
        return '<a class="button button-small eaee-view is-outline" href="' . esc_url(admin_url('admin.php?page=eafatura')) . '" title="'
            . esc_attr__('Bu sitenin Eafatura bağlantısı kaldırılmış. Ayrıntı için Eafatura ayarlarını açın.', 'eafatura-e-arsiv-entegrasyon') . '">
                    <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                    <span class="eaee-label">' . esc_html__('Bağlantı yok', 'eafatura-e-arsiv-entegrasyon') . '</span>
                </a>';
    }

    /**
     * "Ağırlığı yansıt" ayarı açıksa siparişin desi etiketi ("3 Desi"), değilse boş. Satırdaki Barkod Oluştur butonu ve toplu barkod
     * penceresi (BulkBarcode) bunu kullanır: ikisi aynı değeri gösterir. Değer, o kargo firmasına GİDEN desidir (`desiFor`).
     *
     * @param mixed $order
     */
    public static function desiLabel($order, ?string $carrier = null): string
    {
        if (get_option('eaee_reflect_weight_data', 'no') !== 'yes' || !is_object($order) || !method_exists($order, 'get_meta')) {
            return '';
        }
        $desi = self::desiFor((string) $order->get_meta('_eaee_total_weight_kg'), $carrier);

        return $desi === null ? '' : sprintf(__('%s Desi', 'eafatura-e-arsiv-entegrasyon'), $desi);
    }

    /**
     * Firmaya giden desi, Eafatura kargo motorunun kuralıyla birebir (`WooShipmentAdapter::weightGrams` + `MngCarrier::desi` /
     * `ArasCarrier::desi`): ağırlık en fazla 3 ondalıklı kg metninden grama çevrilir, desi = yukarı yuvarlanmış kg, en az firmanın alt
     * sınırı; ağırlık yoksa alt sınır. Firmaya desi gitmiyorsa (Yurtiçi) ya da firma bilinmiyorsa yukarı yuvarlanmış kg (bilgi), ağırlık
     * yoksa null.
     */
    public static function desiFor(string $kg, ?string $carrier): ?int
    {
        $grams = null;
        if (preg_match('/^(\d{1,4})(?:[.,](\d+))?$/', trim($kg), $m)) {
            $grams = (int) $m[1] * 1000 + (int) str_pad(substr($m[2] ?? '', 0, 3), 3, '0');
            if ($grams < 1 || $grams > 1000000) {
                $grams = null;
            }
        }
        $min = $carrier !== null && $carrier !== '' ? ShippingCarriers::minDesi($carrier) : null;
        if ($min === null) {
            return $grams === null ? null : intdiv($grams + 999, 1000);
        }

        return $grams === null ? $min : max($min, intdiv($grams + 999, 1000));
    }

    private static function barcode_button(int $order_id, string $desi_part, ?array $carrier): string
    {
        $parts = array_filter([$carrier['short'] ?? '', $desi_part]);
        $label_html = esc_html(__('Barkod Oluştur', 'eafatura-e-arsiv-entegrasyon'))
            . ($parts ? ' <span class="eaee-btn-sub">(' . esc_html(implode(' · ', $parts)) . ')</span>' : '');

        $attrs = ' data-type="barcode" data-order="' . $order_id . '"';
        if ($carrier !== null) {
            $attrs .= ' data-company="' . esc_attr($carrier['code']) . '"'
                . ' title="' . esc_attr(sprintf(__('%s ile gönderi barkodu oluştur', 'eafatura-e-arsiv-entegrasyon'), $carrier['label'])) . '"';
        }

        // İkincil gönderi şubesi tanımlıysa tıklayınca önce "Çıkış Şubenizi Seçiniz" penceresi açılır (orders-actions-min.js).
        $branch_company = $carrier['code'] ?? ShippingCarriers::soleCode();
        $branch         = $branch_company !== null ? ShippingCarriers::secondarySender($branch_company) : null;
        if ($branch !== null) {
            $attrs .= ' data-branch-company="' . esc_attr($branch_company) . '"'
                . ' data-branch-company-label="' . esc_attr(ShippingCarriers::label($branch_company)) . '"'
                . ' data-branch-code="' . esc_attr($branch['code']) . '"'
                . ' data-branch-name="' . esc_attr($branch['name']) . '"';
        }

        return '<button type="button" class="button button-small eaee-action"' . $attrs . '>
                    <span class="dashicons dashicons-admin-page" style="vertical-align:middle"></span>
                    ' . $label_html . '
              </button>';
    }

    private static function cell_output($order_id, $col)
    {
        $order = wc_get_order($order_id);
        if (!$order) return '<span style="opacity:.5">—</span>';

        if ($col === 'eaee_trend') {
            return ProductTrends::renderBadge($order);
        }

        if ($col === 'eaee_pack') {
            $status    = $order->get_status();
            $is_packed = ($status === 'ea-packed');
            $shipped_status_enabled = (int) get_option('eaee_enable_shipped_status', 0);

            if (! $shipped_status_enabled) {
                return '';
            }

            $icon = $is_packed ? '↩️' : '📦';

            $btn_html  = '<button type="button" class="button button-small eaee-action eaee-pack-toggle ' . ($is_packed ? 'is-on' : 'is-off') . '"';
            $btn_html .= ' data-type="pack" data-order="' . (int) $order->get_id() . '"';
            $btn_html .= ' title="' . esc_attr($is_packed ? __('Geri Al', 'eafatura-e-arsiv-entegrasyon') : __('Paketle', 'eafatura-e-arsiv-entegrasyon')) . '">';
            $btn_html .=    '<span class="eaee-pack-emoji" aria-hidden="true">' . $icon . '</span>';
            $btn_html .=    '<span class="eaee-pack-toggle-text">' . esc_html($is_packed ? __('Geri Al', 'eafatura-e-arsiv-entegrasyon') : __('Paketle', 'eafatura-e-arsiv-entegrasyon')) . '</span>';
            $btn_html .= '</button>';

            return $btn_html;
        }

        if ($col === 'eaee_barcode') {

            $barcode       = $order->get_meta('eafatura_shipping_barcode');
            $company       = $order->get_meta('eafatura_shipping_company');
            $tracking_url  = $order->get_meta('eafatura_shipping_tracking_url');
            $barcode_date  = $order->get_meta('eafatura_barcode_date');

            // Mevcut barkod + buton mantığını koruyoruz
            if ($barcode && $company) {
                $nonce     = wp_create_nonce('kargo_barkodu_nonce');
                $label_url = admin_url('admin.php?page=eaee_shipping_label&order_id=' . $order->get_id() . '&_wpnonce=' . $nonce);

                $html = '';

                $html .= '<a class="button button-small eaee-view eaee-view-with-date" href="' . esc_url($label_url) . '" target="_blank">';
                $html .= '<span class="eaee-top-row">';
                $html .= '<span class="dashicons dashicons-visibility"></span>';
                $html .= '<span class="eaee-label">Görüntüle</span>';
                $html .= '</span>';

                if (!empty($barcode_date)) {
                    $html .= '<span class="eaee-date-badge">' . esc_html($barcode_date) . '</span>';
                }
                $html .= '</a>';

                if (!empty($tracking_url)) {
                    $html .= ' <a class="button button-small eaee-view is-outline" href="' . esc_url($tracking_url) . '" target="_blank">';
                    $html .= '<span class="dashicons dashicons-location-alt"></span>';
                    $html .= '<span class="eaee-label">Kargo Takip</span>';
                    $html .= '</a>';
                }

                return $html;
            }

            if (Options::linkRemoved()) {
                return self::unlinked();
            }

            $html = '';


            if (ShippingCarriers::needsChoice()) {
                $carriers = ShippingCarriers::available();
                $detected = ShippingCarriers::detect($order);
                $buttons  = '';

                foreach ($detected !== null ? [$carriers[$detected]] : array_values($carriers) as $carrier) {
                    $buttons .= self::barcode_button((int) $order->get_id(), self::desiLabel($order, $carrier['code']), $carrier);
                }

                return $detected !== null
                    ? $buttons
                    : '<span class="eaee-carrier-buttons">' . $buttons . '</span>';
            }

            return $html . self::barcode_button((int) $order->get_id(), self::desiLabel($order, ShippingCarriers::soleCode()), null);
        }

        $invoice_meta = (string) $order->get_meta('eafatura_pdf_url');

        if ($invoice_meta === 'invoice_waiting') {
            return '<button type="button" class="button button-small eaee-view is-waiting" disabled>
                        <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                        <span class="eaee-label">' . esc_html__('Bekleniyor', 'eafatura-e-arsiv-entegrasyon') . '</span>
                    </button>';
        }

        if (!empty($invoice_meta)) {
            return '<a class="button button-small eaee-view" href="' . esc_url($invoice_meta) . '" target="_blank">
                        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                        <span class="eaee-label">' . esc_html__('Faturayı Göster', 'eafatura-e-arsiv-entegrasyon') . '</span>
                    </a>';
        }

        if (Options::linkRemoved()) {
            return self::unlinked();
        }

        return '<button type="button" class="button button-small eaee-action" data-type="invoice" data-order="' . (int)$order->get_id() . '">
                    <span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>
                    <span class="eaee-label">' . esc_html__('Fatura Oluştur', 'eafatura-e-arsiv-entegrasyon') . '</span>
                </button>';
    }


    private static function maybe_combine_mobile_columns($col, $order_id)
    {
        if (! wp_is_mobile()) {
            return false;
        }

        // Mobilde Barkod + Fatura aynı hücrede alt alta dursun
        if ($col === 'eaee_barcode') {
            echo '<div class="eaee-mobile-actions-wrapper">';
            echo self::cell_output($order_id, 'eaee_barcode');
            echo self::cell_output($order_id, 'eaee_invoice');
            echo '</div>';
            return true;
        }

        // Fatura hücresini gizle (zaten barkod içinde gösterdik)
        if ($col === 'eaee_invoice') {
            return true;
        }

        return false;
    }
    public static function render_cell($col, $item)
    {
        if (! in_array($col, ['eaee_pack', 'eaee_barcode', 'eaee_invoice', 'eaee_trend'], true)) {
            return;
        }

        $order_id = is_numeric($item) ? (int)$item : ((is_object($item) && method_exists($item, 'get_id')) ? (int)$item->get_id() : 0);

        if (self::maybe_combine_mobile_columns($col, $order_id)) {
            return;
        }

        echo self::cell_output($order_id, $col); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public static function render_cell_legacy($col, $post_id)
    {
        if (! in_array($col, ['eaee_pack', 'eaee_barcode', 'eaee_invoice', 'eaee_trend'], true)) {
            return;
        }

        if (self::maybe_combine_mobile_columns($col, (int)$post_id)) {
            return;
        }

        echo self::cell_output((int)$post_id, $col);
    }
}
