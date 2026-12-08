<?php
/**
 * Yedekalma — Site URL bilgilerini topla.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Domain_Detector {

    public static function get_site_info() {
        global $wp_version;
        return [
            'site_url'        => self::normalize_url( site_url() ),
            'site_name'       => get_bloginfo( 'name' ),
            'platform'        => 'wordpress',
            'plugin_version'  => YEDEKALMA_VERSION,
            'cms_version'     => $wp_version,
            'php_version'     => phpversion(),
            'locale'          => get_locale(),
            // ══ WP-007 (denetim 2026-09-09): `admin_email` BURADAN KALDIRILDI ══
            // Bu dizi nabızla (`/api/plugin/heartbeat`) ve iki el sıkışmayla (`/api/plugin/handshake`)
            // OLDUĞU GİBİ gönderiliyor ve sitenin yönetici e-postasını da taşıyordu. Panelde onu
            // okuyan TEK satır yoktu: iki uç da alanları tek tek okur, ham gövdeyi saklamaz ve
            // `plugin_connections`ta karşılık gelen sütun yoktur. readme "Data Transmission" da
            // onu anmıyordu (WP.org Kılavuz 7). Okunmayan kişisel veri gönderilmez — geri eklemeden
            // ÖNCE panelde tüketicisini yazın VE readme'deki veri iletimi listesine ekleyin.
            'timezone'        => wp_timezone_string(),
            'is_multisite'    => is_multisite(),
            // WooCommerce aktif mi? Panelde WooCommerce'e özgü seçenekleri koşullamak için genel
            // yetenek bilgisi. class_exists her bağlamda (REST/handshake/front-end) güvenlidir;
            // is_plugin_active admin-bağlamlıdır.
            'woocommerce_active' => class_exists( 'WooCommerce' ),
            // Eklenti otomatik güncelleniyor mu? Panel bunu iki yerde kullanır: (1) filo
            // görünümünde "bu site kendi kendini güncelliyor" rozeti, (2) sürüm uyarısı —
            // otomatik güncelleme açık siteye hemen "güncelleyin" e-postası atmayız, çünkü
            // WordPress zaten kısa sürede kendisi kuracak. Yalnız option okur (cron/REST
            // bağlamında da güvenli).
            'auto_update'     => class_exists( 'Yedekalma_Auto_Update' ) ? Yedekalma_Auto_Update::is_enabled() : false,
            // Eklenti köprüsü secret'ı — yedekalma.com FTP'siz DB+dosya çekmek için kullanır.
            'pull_secret'     => class_exists( 'Yedekalma_Rest_Bridge' ) ? Yedekalma_Rest_Bridge::get_secret() : '',
            // Agent çalışma adresi — panel scheduler bu REST ucunu (pull_secret ile) INBOUND
            // tetikler; depolama + zamanlama yedekalma.com panelinde yönetilir (panel-tetikleme modeli).
            'agent_run_url'   => rest_url( 'yedekalma/v1/direct-backup' ),
            // ── SUNUCU KİMLİĞİ (server_key) ──
            // Panel, aynı FİZİKSEL sunucudaki siteleri bilmek zorunda: eş zamanlı yedekler o
            // sunucuyu boğup birbirinin sürecini öldürüyor. Bunu şimdiye kadar "site panele
            // hangi IP'den bağlandı" ile tahmin ediyordu; NAT/çıkış-proxy arkasında FARKLI
            // sunucular aynı IP'de görünür. PHP modülü (client_agent v1.18.3) bu özeti zaten
            // bildiriyordu; eklenti bildirmediği için AYNI makinedeki bir WordPress sitesi ile
            // bir modül sitesi panelde AYRI makineler sayılıyordu — kapıdaki delik buydu.
            // HAM DEĞER GÖNDERİLMEZ: panelin tek ihtiyacı "aynı mı" karşılaştırması.
            // Üretim MODÜLLE BİREBİR AYNI olmalı (aynı makine → aynı özet).
            'server_key'      => self::server_key(),
        ];
    }

    public static function normalize_url( $url ) {
        return rtrim( strtolower( trim( $url ) ), '/' );
    }

    /**
     * Bu sitenin çalıştığı MAKİNENİN kimliği (kısa özet).
     *
     * Konak adı + yerel adres, paylaşımlı hostingde fiziksel düğümü (ör. srv12.hosting.com)
     * doğru ayırır. Panel yalnız "iki site aynı makinede mi" sorusunu sorar; ham değeri
     * saklamaya gerek yok, o yüzden özet gönderilir.
     *
     * ⚠ ÜRETİM PHP MODÜLÜYLE BİREBİR AYNI OLMALI (client_agent/run.php, v1.18.3+). Aynı
     * makinedeki bir modül sitesi ile bir WordPress sitesi AYNI özeti üretmezse panel onları
     * ayrı makineler sanır ve eş zamanlılık kapısı o makinede delik kalır.
     *
     * @return string 32 karakterlik özet (üretilemezse boş).
     */
    public static function server_key() {
        $facts = ya_server_hostname() . '|' . ( isset( $_SERVER['SERVER_ADDR'] ) ? (string) $_SERVER['SERVER_ADDR'] : '' );
        if ( $facts === '|' ) { return ''; }
        return substr( hash( 'sha256', $facts ), 0, 32 );
    }
}
