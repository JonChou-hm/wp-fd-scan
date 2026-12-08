<?php

namespace EAEE\Admin;

use EAEE\Services\ShippingCarriers;

if (!defined('ABSPATH')) exit;

/**
 * Sipariş listesi: "Toplu İşlemler → Gönderi Barkodu Oluştur" (2.1.8.2).
 *
 * Kargo firmalarının toplu barkod ucu yok: N sipariş = firmaya N istek, hangi yoldan gidilirse gidilsin. 2.1.8.0'a kadar bu N istek
 * Eafatura'da TEK uzun isteğin içinde atılıyordu (eklenti 45 sn'de kesiyordu; kesilince barkodu açılmış siparişlere meta yazılamıyordu).
 * Şimdi WordPress'in toplu eylemi yalnızca seçimi alır ve listeye geri döner; liste sayfasındaki pencere (orders-actions-min.js)
 * siparişleri satırdaki "Barkod Oluştur" butonunun yolundan (`eaee_create_barcode`) TEK TEK, aynı anda en fazla bir istekle gönderir.
 * Bu sınıf Eafatura'ya istek atmaz.
 */
class BulkBarcode
{
    public const ACTION = 'eaee_bulk_barcode';
    public const QUERY_IDS = 'eaee_bulk_barcode';
    public const QUERY_NONCE = 'eaee_bulk_nonce';

    /** Bir çalıştırmada barkodu oluşturulacak en fazla sipariş (zaten barkodu olanlar sayılmaz). */
    public const MAX_ORDERS = 50;

    /** Adresten okunacak en fazla sipariş kimliği. */
    private const MAX_IDS = 200;

    private const SCREENS = ['edit-shop_order', 'woocommerce_page_wc-orders'];

    public static function register(): void
    {
        foreach (self::SCREENS as $screen) {
            add_filter('bulk_actions-' . $screen, [__CLASS__, 'addAction'], 20);
            add_filter('handle_bulk_actions-' . $screen, [__CLASS__, 'handleAction'], 10, 3);
        }
    }

    public static function isAvailable(): bool
    {
        return current_user_can('manage_woocommerce')
            && (string) get_option('eaee_license_id', '') !== ''
            && function_exists('eaee_has_shipping_settings')
            && eaee_has_shipping_settings();
    }

    /**
     * @param mixed $actions
     * @return mixed
     */
    public static function addAction($actions)
    {
        if (!is_array($actions) || !self::isAvailable()) {
            return $actions;
        }

        $actions[self::ACTION] = __('Gönderi Barkodu Oluştur', 'eafatura-e-arsiv-entegrasyon');

        return $actions;
    }

    /**
     * WordPress (klasik) ve WooCommerce (HPOS) toplu eylem nonce'unu kendisi doğrular. Burada yalnızca seçim adrese yazılır;
     * pencere sayfa açılınca seçimi buradan okur.
     *
     * @param mixed $redirect_to
     * @param mixed $action
     * @param mixed $ids
     * @return mixed
     */
    public static function handleAction($redirect_to, $action, $ids)
    {
        if ($action !== self::ACTION || !is_string($redirect_to)) {
            return $redirect_to;
        }

        $redirect_to = remove_query_arg([self::QUERY_IDS, self::QUERY_NONCE], $redirect_to);
        $ids = self::cleanIds(is_array($ids) ? $ids : []);
        if ($ids === [] || !self::isAvailable()) {
            return $redirect_to;
        }

        return add_query_arg([
            self::QUERY_IDS   => implode(',', $ids),
            self::QUERY_NONCE => wp_create_nonce(self::ACTION),
        ], $redirect_to);
    }

    /**
     * Liste sayfası toplu eylemden dönünce pencerenin çalıştıracağı plan; toplu eylemden dönülmediyse null.
     *
     * @return array<string,mixed>|null
     */
    public static function pendingPlan(): ?array
    {
        if (!isset($_GET[self::QUERY_IDS], $_GET[self::QUERY_NONCE]) || !is_string($_GET[self::QUERY_IDS]) || !is_string($_GET[self::QUERY_NONCE])) {
            return null;
        }

        $nonce = sanitize_text_field(wp_unslash($_GET[self::QUERY_NONCE]));
        if (!wp_verify_nonce($nonce, self::ACTION) || !self::isAvailable()) {
            return null;
        }

        $ids = self::cleanIds(explode(',', sanitize_text_field(wp_unslash($_GET[self::QUERY_IDS]))));

        return $ids === [] ? null : self::plan($ids);
    }

    /**
     * Sipariş başına durum: `ready` (oluşturulacak), `has_barcode` (zaten var), `missing` (bulunamadı), `limit` (bu çalıştırmaya sığmadı).
     * Birden çok kargo firmalı hesapta `carrier`: siparişte müşterinin seçtiği firma (tanınamadıysa null: pencere bir kez sorar).
     * `branches`: Eafatura'da ikincil çıkış şubesi tanımlı firmalar (pencere bir kez sorar). Önbellekte yoksa sunucu `branch_required`
     * döner ve pencere o an sorar (tekli butondaki gibi).
     *
     * @param list<int> $ids
     * @return array<string,mixed>
     */
    public static function plan(array $ids): array
    {
        $needs_choice = ShippingCarriers::needsChoice();
        $orders = [];
        $ready  = 0;

        foreach ($ids as $id) {
            $order = wc_get_order($id);
            if (!$order) {
                $orders[] = ['id' => $id, 'number' => (string) $id, 'state' => 'missing', 'carrier' => null];
                continue;
            }

            // Desi firma başına: satırdaki Barkod Oluştur butonundaki etiketin aynısı, o firmaya giden desi ("ağırlığı yansıt" kapalıysa boş).
            $desi = [];
            foreach (array_keys(ShippingCarriers::available()) as $code) {
                $label = OrdersList::desiLabel($order, (string) $code);
                if ($label !== '') {
                    $desi[(string) $code] = $label;
                }
            }
            $row = ['id' => $id, 'number' => (string) $order->get_order_number(), 'state' => 'ready', 'carrier' => null, 'desi' => (object) $desi];

            if (trim((string) $order->get_meta('eafatura_shipping_barcode')) !== '' && trim((string) $order->get_meta('eafatura_shipping_company')) !== '') {
                $row['state'] = 'has_barcode';
            } elseif ($ready >= self::MAX_ORDERS) {
                $row['state'] = 'limit';
            } else {
                $ready++;
                $row['carrier'] = $needs_choice ? ShippingCarriers::detect($order) : null;
            }

            $orders[] = $row;
        }

        $carriers = [];
        $branches = [];
        foreach (ShippingCarriers::available() as $code => $carrier) {
            $carriers[] = ['code' => (string) $code, 'label' => (string) $carrier['label']];
            $branch = ShippingCarriers::secondarySender((string) $code);
            if ($branch !== null) {
                $branches[(string) $code] = $branch;
            }
        }

        return [
            'orders'         => $orders,
            'max'            => self::MAX_ORDERS,
            'needsChoice'    => $needs_choice,
            'soleCarrier'    => ShippingCarriers::soleCode(),
            'defaultCarrier' => ShippingCarriers::defaultCode(),
            'carriers'       => $carriers,
            // Boş dizi JSON'da [] olur; pencere firma koduyla okur, ikisi de çalışır.
            'branches'       => (object) $branches,
        ];
    }

    /**
     * @param array<mixed> $raw
     * @return list<int>
     */
    private static function cleanIds(array $raw): array
    {
        $ids = [];
        foreach ($raw as $value) {
            $id = is_scalar($value) ? absint($value) : 0;
            if ($id > 0) {
                $ids[$id] = $id;
            }
            if (count($ids) >= self::MAX_IDS) {
                break;
            }
        }

        // En eski sipariş önce (WooCommerce HPOS seçimi ters sırayla verir; sıra her ekranda aynı olsun).
        sort($ids);

        return array_values($ids);
    }
}
