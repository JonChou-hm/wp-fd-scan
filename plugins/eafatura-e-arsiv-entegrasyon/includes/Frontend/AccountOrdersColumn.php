<?php

declare(strict_types=1);

namespace EAEE\Frontend;

if (!defined('ABSPATH')) exit;

final class AccountOrdersColumn
{
    private const COL_INVOICE  = 'eaee_invoice';
    private const COL_SHIPPING = 'eaee_shipping';

    public static function register(): void
    {
        add_filter('woocommerce_account_orders_columns', [__CLASS__, 'addColumns'], 20, 1);

        add_action('woocommerce_my_account_my_orders_column_' . self::COL_INVOICE,  [__CLASS__, 'renderInvoiceCell'], 10, 1);
        add_action('woocommerce_my_account_my_orders_column_' . self::COL_SHIPPING, [__CLASS__, 'renderShippingCell'], 10, 1);
    }

    /**
     * Fatura + Kargo Sütunu
     */
    public static function addColumns(array $columns): array
    {
        $new = [];
        $inserted = false;

        foreach ($columns as $key => $label) {
            $new[$key] = $label;

            if (!$inserted && $key === 'order-date') {
                $new[self::COL_INVOICE]  = __('Fatura', 'eafatura-e-arsiv-entegrasyon');
                $new[self::COL_SHIPPING] = __('Kargo', 'eafatura-e-arsiv-entegrasyon');
                $inserted = true;
            }
        }

        if (!$inserted) {
            $new[self::COL_INVOICE]  = __('Fatura', 'eafatura-e-arsiv-entegrasyon');
            $new[self::COL_SHIPPING] = __('Kargo', 'eafatura-e-arsiv-entegrasyon');
        }

        return $new;
    }

    /**
     * Fatura sütunu:
     * eafatura_pdf_url varsa ve invoice_waiting değilse => "Faturayı Göster" butonu
     * yoksa => bekliyor yaz.
     */
    public static function renderInvoiceCell($order): void
    {
        if (!is_object($order) || !method_exists($order, 'get_id')) {
            echo '<span style="opacity:.65;">Bekliyor</span>';
            return;
        }

        $pdf_url         = self::getOrderMeta($order, 'eafatura_pdf_url');
        $invoice_waiting = self::getOrderMeta($order, 'invoice_waiting');

        if (self::isInvoiceReady($pdf_url, $invoice_waiting)) {
            $safe_pdf = esc_url($pdf_url);
            if ($safe_pdf) {
                echo sprintf(
                    '<a class="eaee-link" href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                    $safe_pdf,
                    esc_html__('Fatura (PDF)', 'eafatura-e-arsiv-entegrasyon')
                );
                return;
            }
        }

        // PDF hazır değilse
        if (self::truthy($invoice_waiting) || ($pdf_url !== '' && stripos($pdf_url, 'invoice_waiting') !== false)) {
            echo '<span style="opacity:.75;">' . esc_html__('Bekliyor', 'eafatura-e-arsiv-entegrasyon') . '</span>';
            return;
        }

        echo '<span style="opacity:.65;">Bekliyor</span>';
    }

    /**
     * Kargo sütunu:
     * tracking_url yoksa => bekliyor yazdır.
     * tracking_url varsa =>
     *   1) Kargo firması adı
     *   2) alt satır: tracking_code (link verildi)
     */
    public static function renderShippingCell($order): void
    {
        if (!is_object($order) || !method_exists($order, 'get_id')) {
            echo '<span style="opacity:.65;">Bekliyor</span>';
            return;
        }

        $tracking_url  = self::getOrderMeta($order, 'eafatura_shipping_tracking_url');
        if ($tracking_url === '') {
            echo '<span style="opacity:.65;">Bekliyor</span>';
            return;
        }

        $company_raw   = self::getOrderMeta($order, 'eafatura_shipping_company');
        $tracking_code = self::getOrderMeta($order, 'eafatura_shipping_tracking_code');

        $company_name = self::normalizeShippingCompanyName($company_raw);

        $safe_url = esc_url($tracking_url);
        if (!$safe_url) {
            echo '<span style="opacity:.65;">Bekliyor</span>';
            return;
        }

        // Firma adı
        echo '<div class="eaee-myorders-shipping" style="line-height:1.2;">';
        echo '<div style="font-weight:600;">' . esc_html($company_name) . '</div>';

        // Takip kodu (link)
        $code_text = $tracking_code !== '' ? $tracking_code : __('Takip', 'eafatura-e-arsiv-entegrasyon');

        echo sprintf(
            '<div style="margin-top:4px;"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></div>',
            $safe_url,
            esc_html($code_text)
        );

        echo '</div>';
    }


    private static function normalizeShippingCompanyName(string $companyRaw): string
    {
        $raw = trim($companyRaw);
        if ($raw === '') {
            return __('Kargo', 'eafatura-e-arsiv-entegrasyon');
        }

        $lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);

        if (strpos($lower, 'dhl') !== false) {
            return 'DHL eCommerce';
        }
        if (strpos($lower, 'aras') !== false) {
            return 'Aras Kargo';
        }
        if (strpos($lower, 'yurti') !== false || strpos($lower, 'yurtiçi') !== false) {
            return 'Yurtiçi Kargo';
        }

        return $raw;
    }

    private static function getOrderMeta($order, string $key): string
    {
        $val = '';

        if (is_object($order) && method_exists($order, 'get_meta')) {
            $val = (string) $order->get_meta($key, true);
        }

        if ($val === '' && is_object($order) && method_exists($order, 'get_id')) {
            $val = (string) get_post_meta((int) $order->get_id(), $key, true);
        }

        return $val;
    }

    private static function truthy(string $value): bool
    {
        $v = strtolower(trim($value));
        if ($v === '') return false;

        return in_array($v, ['1', 'true', 'yes', 'on', 'waiting', 'wait', 'pending', 'processing', 'invoice_waiting'], true);
    }

    private static function isHttpUrl(string $url): bool
    {
        $u = trim($url);
        if ($u === '') return false;

        $parsed = wp_parse_url($u);
        if (!is_array($parsed)) return false;

        $scheme = $parsed['scheme'] ?? '';
        return in_array(strtolower((string)$scheme), ['http', 'https'], true);
    }

    private static function isInvoiceReady(string $pdfUrl, string $invoiceWaiting): bool
    {
        if (self::truthy($invoiceWaiting)) return false;

        $u = trim($pdfUrl);
        if ($u === '') return false;

        if (stripos($u, 'invoice_waiting') !== false) return false;

        if (!self::isHttpUrl($u)) return false;

        return true;
    }
}
