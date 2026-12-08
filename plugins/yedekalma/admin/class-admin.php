<?php
/**
 * Yedekalma — WordPress Admin UI.
 *
 * Bu sınıf admin menüsünü, sayfaları ve AJAX handler'larını yönetir.
 * Üyelik kontrolü (no_account ekranı) ve tüm yedek tetikleme akışı burada.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Admin {

    const MENU_SLUG = 'yedekalma';

    public function __construct() {
        add_action( 'admin_init', [ $this, 'handle_admin_actions' ] );
        // Destek formu ÇIKTIDAN ÖNCE işlenir (admin_init): gönderim sonrası yönlendirme
        // (POST-Redirect-GET) ancak burada mümkün. Sayfa render'ında işlenseydi header
        // gönderilmiş olurdu → yönlendirme yapılamaz, F5 talebi TEKRAR gönderirdi.
        add_action( 'admin_init', [ $this, 'handle_support_submit' ] );
        add_action( 'admin_init', [ $this, 'maybe_increase_upload_limits' ] );
        add_filter( 'upload_size_limit', [ $this, 'filter_upload_size_limit' ] );
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_notices', [ $this, 'show_notices' ] );
        // Yabancı eklenti/tema uyarılarını YALNIZ kendi ekranlarımızda sustur (aşağıya bak).
        add_action( 'in_admin_header', [ $this, 'ya_sustur_yabanci_uyarilar' ], 1000 );

        // AJAX handlers
        add_action( 'wp_ajax_yedekalma_save_token',     [ $this, 'ajax_save_token' ] );
        add_action( 'wp_ajax_yedekalma_save_notify_email', [ $this, 'ajax_save_notify_email' ] );
        add_action( 'wp_ajax_yedekalma_register_install', [ $this, 'ajax_register_install' ] );
        add_action( 'wp_ajax_yedekalma_store_connect_token', [ $this, 'ajax_store_connect_token' ] );
        add_action( 'wp_ajax_yedekalma_pro_save', [ $this, 'ajax_pro_save' ] );
        add_action( 'wp_ajax_yedekalma_pro_browse', [ $this, 'ajax_pro_browse' ] );
        add_action( 'wp_ajax_yedekalma_pro_impact', [ $this, 'ajax_pro_impact' ] );
        add_action( 'wp_ajax_yedekalma_temp_scan', [ $this, 'ajax_temp_scan' ] );
        add_action( 'wp_ajax_yedekalma_temp_clean', [ $this, 'ajax_temp_clean' ] );
        add_action( 'wp_ajax_yedekalma_pro_email_add', [ $this, 'ajax_pro_email_add' ] );
        add_action( 'wp_ajax_yedekalma_pro_email_remove', [ $this, 'ajax_pro_email_remove' ] );
        add_action( 'wp_ajax_yedekalma_pro_db_add', [ $this, 'ajax_pro_db_add' ] );
        add_action( 'wp_ajax_yedekalma_pro_db_remove', [ $this, 'ajax_pro_db_remove' ] );
        add_action( 'wp_ajax_yedekalma_pro_db_test', [ $this, 'ajax_pro_db_test' ] );
        add_action( 'wp_ajax_yedekalma_pro_email_test', [ $this, 'ajax_pro_email_test' ] );
        add_action( 'wp_ajax_yedekalma_pro_db_discover', [ $this, 'ajax_pro_db_discover' ] );
        add_action( 'wp_ajax_yedekalma_pro_email_discover', [ $this, 'ajax_pro_email_discover' ] );
        add_action( 'wp_ajax_yedekalma_save_passphrase', [ $this, 'ajax_save_passphrase' ] );
        add_action( 'wp_ajax_yedekalma_test_connection',[ $this, 'ajax_test_connection' ] );
        add_action( 'wp_ajax_yedekalma_handshake',      [ $this, 'ajax_handshake' ] );
        add_action( 'wp_ajax_yedekalma_pro_status',     [ $this, 'ajax_pro_status' ] );
        add_action( 'wp_ajax_yedekalma_trigger_backup', [ $this, 'ajax_trigger_backup' ] );
        add_action( 'wp_ajax_yedekalma_backup_status',  [ $this, 'ajax_backup_status' ] );
        add_action( 'wp_ajax_yedekalma_cancel_backup',  [ $this, 'ajax_cancel_backup' ] );
        // Arka plan yedek runner — loopback (giriş çerezi YOK) → nopriv + per-job secret ile korunur.
        add_action( 'wp_ajax_yedekalma_backup_bg',        [ $this, 'ajax_backup_bg' ] );
        add_action( 'wp_ajax_nopriv_yedekalma_backup_bg', [ $this, 'ajax_backup_bg' ] );
        add_action( 'wp_ajax_yedekalma_disconnect',     [ $this, 'ajax_disconnect' ] );
        // ══ DEAD-622 (denetim 2026-08-29): ÖKSÜZ 'features' AJAX KAYITLARI KALDIRILDI ═════
        // `wp_ajax_yedekalma_features_get` + `wp_ajax_yedekalma_features_save` buradaydı.
        // ÖLÇÜM (2026-08-29, temiz ağaç, HEAD ff6b74de):
        //   grep -rn "features_get\|features_save" plugin/ backend/ client_agent/
        //     -> yalnız bu iki kayıt + iki gövde; JS / görünüm / panel tarafında SIFIR çağıran.
        //   grep -rn "admin-ajax" backend/src backend/cron client_agent/  -> 0 satır
        //     (panel eklentiye admin-ajax ile HİÇ gitmez; bağ `/api/plugin/*` üzerinden).
        // NE YANLIŞTI: WP.org'dan dağıtılan HER kuruluma erişilebilir ama kullanılmayan, yetkili
        // (nonce + `manage_options`, `check_perm()`) bir AJAX yüzeyi gidiyordu.
        // MEZAR TAŞI GEREKMEDİ (maddenin sorduğu ölçüm): betik `wp_enqueue_script(...,
        // YEDEKALMA_VERSION, true)` ile sürümlenir (`enqueue_assets()`) → güncellemede URL değişir,
        // tarayıcı ESKİ JS'i yeni sürüme TAŞIYAMAZ. Kalan tek pencere güncellemeden ÖNCE açılmış
        // bir sekmedir; onun formu da (`#ya-features-form`) DEAD-607'den beri yok. O sekmede yine
        // de tıklansa WordPress kayıtsız `action` için gövde `0` döner → görünür "Kaydedilemedi."
        // hatası; sessiz veri kaybı ya da site hasarı YOK.
        // GERİ ALINIRSA: kayıtları geri koymak tek başına YETMEZ — bkz. `ajax_disconnect()` üstündeki
        // DEAD-622 bloğu ve `sil/dead-607-.../` (ekran + görünümler + JS göndericileri).
        add_action( 'wp_ajax_yedekalma_reactivate_domain', [ $this, 'ajax_reactivate_domain' ] );
        add_action( 'wp_ajax_yedekalma_delete_backups', [ $this, 'ajax_delete_backups' ] );
        add_action( 'wp_ajax_yedekalma_restore_backup', [ $this, 'ajax_restore_backup' ] );
        add_action( 'wp_ajax_yedekalma_upload_backup',  [ $this, 'ajax_upload_backup' ] );
        add_action( 'wp_ajax_yedekalma_upload_backup_from_path', [ $this, 'ajax_upload_backup_from_path' ] );
        add_action( 'wp_ajax_yedekalma_scanner_start',  [ $this, 'ajax_scanner_start' ] );
        add_action( 'wp_ajax_yedekalma_scanner_batch',  [ $this, 'ajax_scanner_batch' ] );
        add_action( 'wp_ajax_yedekalma_scanner_delete_file', [ $this, 'ajax_scanner_delete_file' ] );
        add_action( 'wp_ajax_yedekalma_scanner_delete_files', [ $this, 'ajax_scanner_delete_files' ] );
        add_action( 'wp_ajax_yedekalma_scanner_restore_quarantine', [ $this, 'ajax_scanner_restore_quarantine' ] );
        add_action( 'wp_ajax_yedekalma_scanner_restore_all_quarantine', [ $this, 'ajax_scanner_restore_all_quarantine' ] );
        add_action( 'wp_ajax_yedekalma_scanner_purge_quarantine', [ $this, 'ajax_scanner_purge_quarantine' ] );
        add_action( 'wp_ajax_yedekalma_scanner_purge_all_quarantine', [ $this, 'ajax_scanner_purge_all_quarantine' ] );
    }

    public function handle_admin_actions() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // "Google ile bağlan" DÖNÜŞÜ — YALNIZCA FRAGMENT (#ya_ct=...) YOLU.
        //
        // GÜVENLİK (2026-07-27 denetim): Token'ı QUERY param (?ya_ct=) ile kabul eden eski
        // SUNUCU-TARAFLI dal KALDIRILDI. Query'deki token, ilk 302-iniş isteğinde web-sunucu/
        // proxy/CDN ACCESS-LOG'una aynen yazılıyordu (wp_safe_redirect yalnızca tarayıcı
        // çubuğunu temizler, log satırını değil) → log okuyabilen biri (paylaşımlı hosting
        // komşusu, hosting personeli, log yedeği) canlı token'ı ele geçirebiliyordu.
        //
        // Panel artık token'ı FRAGMENT ile yollar (PluginConnectorController → '#ya_ct=...');
        // fragment sunucuya HİÇ gönderilmez → log sızıntısı yok. Fragment'i JS okur
        // (yedekalma-admin.js) ve nonce+cap korumalı 'yedekalma_store_connect_token' AJAX'ı
        // ile saklar. Bu dal artık token almıyor.

        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        if ( $action === 'download_local_backup' ) {
            check_admin_referer( 'yedekalma_download' );
            $id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
            
            $local_backups = get_option( 'yedekalma_local_backups', [] );
            $found = null;
            foreach ( $local_backups as $b ) {
                if ( (int)$b['id'] === $id ) {
                    $found = $b;
                    break;
                }
            }
            if ( $found ) {
                $filepath = $this->ya_resolve_backup_path( $found );
                if ( '' !== $filepath && file_exists( $filepath ) ) {
                    while ( ob_get_level() ) { ob_end_clean(); }
                    nocache_headers();
                    header( 'Content-Type: application/zip' );
                    header( 'Content-Length: ' . filesize( $filepath ) );
                    header( 'Content-Disposition: attachment; filename="' . basename( $filepath ) . '"' );
                    readfile( $filepath );
                    exit;
                }
            }
            wp_die( esc_html__( 'Yedek dosyası bulunamadı.', 'yedekalma' ) );
        }
        if ( $action === 'enable_local_mode' ) {
            check_admin_referer( 'yedekalma_local_mode' );
            $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
            $opt['local_mode'] = 1;
            update_option( YEDEKALMA_OPTION_KEY, $opt, false );
            wp_safe_redirect( admin_url( 'admin.php?page=yedekalma' ) );
            exit;
        }
    }

    public function register_menu() {
        add_menu_page(
            esc_html__( 'Yedekalma', 'yedekalma' ),
            esc_html__( 'Yedekalma', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'render_dashboard' ],
            'dashicons-shield-alt',
            80
        );
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Kontrol Paneli', 'yedekalma' ),
            esc_html__( 'Kontrol Paneli', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'render_dashboard' ]
        );
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Yedekler', 'yedekalma' ),
            esc_html__( 'Yedekler', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG . '-backups',
            [ $this, 'render_backups' ]
        );
        // NOT: 'Yedekleme Ayarları' (features) menüsü KALDIRILDI — hedef+zamanlama artık
        // yedekalma.com panelinde yönetilir (panel-tetikleme modeli); içerik ayarları
        // 'Yedekalma Pro' menüsündedir. DEAD-607 (2026-08-29): öksüz `render_features()` +
        // iki görünüm `sil/dead-607-wp-oksuz-yedekleme-ayarlari-2026-08-29/`'a TAŞINDI.
        // NOT: menüdeki sıra = `add_submenu_page` ÇAĞRI SIRASIDIR. Günlük kullanılan
        // sayfalar (Yedekler, Tarama, Pro) üstte, sonra Destek, EN SONDA Ayarlar.
        // Sırayı değiştirmek isteyen bu çağrıların yerini değiştirmelidir.
        // Virüs Taraması Sayfası
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Virüs Taraması', 'yedekalma' ),
            esc_html__( 'Virüs Taraması', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG . '-scanner',
            [ $this, 'render_scanner' ]
        );
        // Yedekalma Pro — bulut/otomatik yedekleme yönetim merkezi (bağlantı + içerik + zamanlama).
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Yedekalma Pro', 'yedekalma' ),
            esc_html__( 'Yedekalma Pro ⭐', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG . '-pro',
            [ $this, 'render_pro' ]
        );
        // Destek — Ayarlar'ın ÜSTÜNDE (operatör kararı, 2026-08-22). Derdi olan müşteri
        // yardımı ararken menünün DİBİNE bakmak zorunda kalmasın; "Ayarlar" en sonda kalsın.
        //
        // Bu ekran BİLEREK hesap istemez: yerel yedek, geri yükleme ve tarama yedekalma.com
        // hesabı olmadan çalışıyor, dolayısıyla derdi olan müşterinin token'ı olmayabilir.
        // Talep, kimliksiz public uca gider ve yanıt e-posta ile döner.
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Destek', 'yedekalma' ),
            esc_html__( 'Destek', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG . '-support',
            [ $this, 'render_support' ]
        );
        // Ayarlar Sayfası (Eklenti Dili vb.) — menünün EN SONU.
        add_submenu_page(
            self::MENU_SLUG,
            esc_html__( 'Ayarlar', 'yedekalma' ),
            esc_html__( 'Ayarlar', 'yedekalma' ),
            'manage_options',
            self::MENU_SLUG . '-settings',
            [ $this, 'render_settings' ]
        );
    }

    /**
     * Yedek klasörünün TABANI — DOĞRULANMIŞ tek kaynak.
     *
     * ⚠ CANLI OLAY (2026-08-17/18): eklenti arşivi DOĞRU klasöre yazıyor ama BAŞKA bir
     * kaynaktan hesapladığı klasörde arıyordu. Site başka sunucuya taşındığında
     * `wp_upload_dir()` veritabanındaki `upload_path` ayarı yüzünden ESKİ hostun MUTLAK
     * yolunu döndürüyor; o yol yeni sunucuda YOK. Yazma yolu (REST köprüsü) 1.57.3 ile
     * `Yedekalma_Rest_Bridge::ya_uploads_basedir()` (var mı + yazılabilir mi doğrulanır,
     * sırayla wp_upload_dir → WP_CONTENT_DIR/uploads → ABSPATH/wp-content/uploads denenir)
     * üzerine alındı; wp-admin tarafı ham `wp_upload_dir()['basedir']` ile kalmıştı →
     * taşınmış sitede yedek listesi BOŞ görünüyor, temizlik/silme YANLIŞ klasörü hedefliyordu.
     *
     * KURAL: bu dosyada yedek klasörünün tabanı DAİMA buradan alınır. Ham `basedir`
     * yalnızca "WordPress şu yolu diyor ama orada değil" gibi HATA/TANI metninde kalabilir.
     *
     * @return string Doğrulanmış taban ya da '' (hiçbir aday kullanılamıyorsa).
     */
    private function ya_uploads_base() {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        list( $taban ) = Yedekalma_Rest_Bridge::ya_uploads_basedir();
        return is_string( $taban ) ? rtrim( $taban, '/' . chr( 92 ) ) : '';
    }

    /**
     * Yerel yedek arşivlerinin TAM yolu (doğrulanmış taban + site-özel klasör adı).
     *
     * ⚠ WP-904 (denetim 2026-08-25) — YAZMA TEK KÖK, OKUMA/ÖLÇME TÜM KÖKLER:
     * Bu fonksiyon YALNIZ güncel (site-özel rastgele adlı) klasörü döner ve YAZMA için
     * doğrudur — yeni arşivler tek bir klasöre gider. Ama bir yolu OKUYAN ya da ÖLÇEN kod
     * `Yedekalma_Rest_Bridge::ya_local_backup_roots()` kullanmalıdır: 1.x'ten kalan sabit
     * adlı `yedekalma-backups` klasörü diskte durabilir ve arşiv onu ZATEN dışlar. Üç ölçüm
     * noktası (Pro etki tahmini · hariç-tut gezgini · klasör boyutu) burayı kullandığı için
     * o eski klasör gezginde normal bir klasör gibi listeleniyor ve "hariç tut" düğmesi
     * çıkıyordu — kullanıcı yedeğinin içeriğini YANLIŞ biliyordu.
     *
     * @param bool $olustur true ise klasör yoksa oluşturulur ve sertleştirilir (yazma yolları).
     * @return string Boş dize = taban kullanılamıyor (çağıran kendi hatasını üretmeli).
     */
    private function ya_backups_dir( $olustur = false ) {
        $base = $this->ya_uploads_base();
        if ( '' === $base || ! function_exists( 'yedekalma_local_backup_dirname' ) ) { return ''; }
        $dir = $base . '/' . yedekalma_local_backup_dirname();
        if ( $olustur ) {
            if ( ! file_exists( $dir ) ) { wp_mkdir_p( $dir ); }
            if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $dir ); }
        }
        return $dir;
    }

    /** Pro yapılandırmasının varsayılanları + kayıtlı değerle birleşimi. */
    private function ya_pro_config() {
        $defaults = [
            'components'    => [ 'files' => 1, 'db' => 1, 'email' => 0 ],   // WP-008: 'incremental' YOK — okuyan/UI'ı yoktu; artımlı yalnız panel isteğiyle (Rest_Bridge)
            'exclude_paths' => '',
            'has_byok'     => 0,
            'schedules'    => [
                'files' => [ 'frequency' => 'disabled', 'hour' => 2, 'weekday' => 1, 'day' => 1 ],
                'db'    => [ 'frequency' => 'disabled', 'hour' => 3, 'weekday' => 1, 'day' => 1 ],
                'email' => [ 'frequency' => 'disabled', 'hour' => 4, 'weekday' => 1, 'day' => 1 ],
            ],
            'storage'      => [
                'type' => 'local',
                'byos' => [ 'protocol' => 'ftp', 'host' => '', 'port' => 21, 'username' => '', 'directory' => '/', 'password_enc' => '' ],
                's3'   => [ 'endpoint' => '', 'region' => 'us-east-1', 'bucket' => '', 'access_key' => '', 'secret_key_enc' => '', 'path_style' => 1 ],
            ],
            'email_accounts' => [],
            'db_accounts'    => [],
        ];
        $saved = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $saved ) ) { $saved = []; }
        $cfg = array_replace_recursive( $defaults, $saved );
        // Liste alanları: array_replace_recursive index bazlı birleştirir → saved'i olduğu gibi al.
        if ( isset( $saved['email_accounts'] ) && is_array( $saved['email_accounts'] ) ) {
            $cfg['email_accounts'] = $saved['email_accounts'];
        }
        if ( isset( $saved['db_accounts'] ) && is_array( $saved['db_accounts'] ) ) {
            $cfg['db_accounts'] = $saved['db_accounts'];
        }
        // BYOK durumu her zaman canlı auth'tan (parola ayrı, şifreli saklanıyor).
        $cfg['has_byok'] = ( new Yedekalma_Auth() )->has_passphrase() ? 1 : 0;
        // FTP/SFTP parolası tanımlı mı? (formda "•••• (tanımlı)" göstermek için — parola SIZDIRILMAZ)
        $cfg['storage_has_pw'] = ! empty( $cfg['storage']['byos']['password_enc'] ) ? 1 : 0;
        unset( $cfg['storage']['byos']['password_enc'] ); // şifreli parolayı view'e verme
        $cfg['storage_has_s3key'] = ! empty( $cfg['storage']['s3']['secret_key_enc'] ) ? 1 : 0;
        unset( $cfg['storage']['s3']['secret_key_enc'] ); // şifreli S3 secret'ı view'e verme
        // E-posta hesapları — view'e YALNIZCA maskeli (parola/pass_enc verilmez).
        $cfg['email_accounts_view'] = [];
        foreach ( (array) $cfg['email_accounts'] as $i => $a ) {
            if ( ! is_array( $a ) ) { continue; }
            $cfg['email_accounts_view'][] = [
                'index' => $i,
                'label' => ( isset( $a['user'] ) ? $a['user'] : '' ) . '@' . ( isset( $a['host'] ) ? $a['host'] : '' ),
                'port'  => isset( $a['port'] ) ? (int) $a['port'] : 993,
                'ssl'   => ! empty( $a['ssl'] ),
            ];
        }
        unset( $cfg['email_accounts'] ); // ham (pass_enc) veriyi view'e verme
        // WordPress'in kendi veritabanı — wp-config.php'den otomatik (parola GÖSTERİLMEZ).
        $cfg['wp_db'] = [
            'host' => defined( 'DB_HOST' ) ? DB_HOST : '',
            'name' => defined( 'DB_NAME' ) ? DB_NAME : '',
            'user' => defined( 'DB_USER' ) ? DB_USER : '',
        ];
        // Ek veritabanları — view'e YALNIZCA maskeli (pass_enc verilmez).
        $cfg['db_accounts_view'] = [];
        foreach ( (array) $cfg['db_accounts'] as $i => $a ) {
            if ( ! is_array( $a ) ) { continue; }
            $cfg['db_accounts_view'][] = [
                'index' => $i,
                'name'  => isset( $a['name'] ) ? $a['name'] : '',
                'host'  => isset( $a['host'] ) ? $a['host'] : '',
                'user'  => isset( $a['user'] ) ? $a['user'] : '',
                'port'  => isset( $a['port'] ) ? (int) $a['port'] : 3306,
            ];
        }
        unset( $cfg['db_accounts'] ); // ham (pass_enc) veriyi view'e verme
        return $cfg;
    }

    /**
     * "Google ile bağlan" DÖNÜŞ PERDESİ (admin_head — gövde basılmadan ÖNCE).
     *
     * Token access-log'a düşmesin diye URL FRAGMENT'inde döner (`#ya_ct=…`) — fragment
     * sunucuya GİTMEZ, dolayısıyla PHP sayfayı render ederken bağlantıyı bilemez ve
     * `has_token()` false olur. Sonuç: bağlanmayı yeni bitiren kullanıcıya önce
     * "Pro özelliklerini açmak için bağlanın / Google ile bağlan" ekranı gösteriliyor,
     * saniyeler sonra JS token'ı kaydedip sayfayı yeniliyordu. Kullanıcı bunu hata
     * sanıyor (haklı olarak — ekran yalan söylüyor).
     *
     * Çözüm: fragment'te token varsa ilk boyamadan ÖNCE içeriği gizle. Fragment'i yalnızca
     * tarayıcı gördüğü için bu kontrol JS olmak ZORUNDA; head'e satır içi konması da
     * bunun için (footer'daki ana JS'i beklersek yanlış ekran zaten boyanmış olur).
     * 10 sn'lik emniyet zamanlayıcısı: AJAX hiç dönmezse sayfa kilitli kalmasın.
     */
    public function print_connect_veil() {
        ?>
<style id="ya-connect-veil-css">
html.ya-connecting #wpbody-content { visibility: hidden; }
#ya-connect-veil { position: fixed; inset: 0; z-index: 100000; display: flex; align-items: center;
    justify-content: center; gap: 10px; background: #f0f0f1; color: #1e293b; font-size: 15px; }
</style>
<script id="ya-connect-veil-js">
(function () {
    try {
        if (window.location.hash.indexOf('ya_ct=') === -1) { return; }
        var h = document.documentElement;
        h.className += ' ya-connecting';
        window.setTimeout(function () {
            h.className = h.className.replace(/\bya-connecting\b/, '');
        }, 10000);
    } catch (e) {}
})();
</script>
        <?php
    }

    public function render_pro() {
        $auth         = new Yedekalma_Auth();
        $is_connected = $auth->has_token();
        $opt          = get_option( YEDEKALMA_OPTION_KEY, [] );
        $connect_email = '';
        // Bağlıysa hesap e-postasını göstermeye çalış (cache'ten; yoksa boş).
        $sc = $auth->get_status_cache();
        if ( is_array( $sc ) && ! empty( $sc['user']['email'] ) ) { $connect_email = (string) $sc['user']['email']; }
        $pro = $this->ya_pro_config();
        // ── SAYFA BLOKLANMASIN (spinner UX) ──
        // "Yedekleme durumu" verisi yedekalma.com'dan gelir (get_status, ~8 sn timeout).
        // Bunu BURADA (senkron) çağırmak, egress-yavaş
        // hostta sayfayı 3-4 sn BLOKLUYOR → kullanıcı "Google ile bağlan" (eski) ekranını görüp
        // sonra bağlı ekrana geçiyordu. Artık sayfa ANINDA render edilir; durum kartı sayfa
        // yüklendikten SONRA AJAX (yedekalma_pro_status) ile çekilir ve o sırada spinner gösterilir.
        $pro_status = null;
        $pro_panel_url = self::panel_login_url( $opt );
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/pro.php';
    }

    /**
     * "Yedekalma panelini aç" butonlarının hedefi.
     *
     * Kök adres (https://yedekalma.com) PAZARLAMA sayfasını açıyordu; kullanıcı oradan
     * ayrıca "Giriş"i bulmak zorunda kalıyordu. Doğrudan /login'e götürüyoruz — panelde
     * zaten açık oturum varsa /login rotası kullanıcıyı panele geçirir, yani giriş
     * yapmış kullanıcı için de doğru hedef.
     *
     * @param array $opt YEDEKALMA_OPTION_KEY seçenekleri (server_url okunur).
     * @return string
     */
    private static function panel_login_url( $opt ) {
        $base = ya_api_base( is_array( $opt ) ? $opt : null );   // WP-606: sema kapisi TEK yerde
        return $base . '/login';
    }

    /**
     * AJAX: Pro sayfası "Yedekleme durumu" + "Son Yedekler" bölümünün HTML'ini döndürür.
     * render_pro artık bunları senkron çekmiyor (sayfa bloklanmasın); JS bu ucu çağırıp
     * dönen HTML'i spinner placeholder'ının yerine koyar. Egress-engelli hostta kısa timeout
     * + boş HTML → sayfa yine sağlam.
     */
    public function ajax_pro_status() {
        $this->check_perm();
        $auth = new Yedekalma_Auth();
        if ( ! $auth->has_token() ) { wp_send_json_success( [ 'html' => '' ] ); }
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        $pro_panel_url = self::panel_login_url( $opt );
        $pro_status = null;
        try {
            $client  = new Yedekalma_Api_Client( $auth );
            $trigger = new Yedekalma_Backup_Trigger( $client, Yedekalma_Domain_Detector::normalize_url( site_url() ) );
            // list_recent ÇAĞRILMIYOR: Pro sayfası artık son yedek listesi göstermiyor
            // (yalnız "Yedekler" sayfasına götüren buton) → gereksiz panel isteği yok,
            // sayfa bir tur daha hızlı açılır.
            $st = $trigger->get_status( [ 'timeout' => 8 ] );
            if ( is_array( $st ) ) { $pro_status = $st; }
        } catch ( \Throwable $e ) { /* egress engeli → boş; sayfa sağlam */ }
        ob_start();
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/_pro-status.php';
        $html = ob_get_clean();
        wp_send_json_success( [ 'html' => $html ] );
    }

    /**
     * Pro yapılandırmasını kaydeder (yedekalma_pro_config) + BYOK parolasını (varsa) yerel
     * şifreli saklar + dosya/DB zamanlamasını WP-Cron'a bağlar. Zero-data: hiçbir şey
     * Yedekalma sunucusuna gönderilmez.
     */
    public function ajax_pro_save() {
        $this->check_perm();

        $freq_ok  = [ 'disabled', 'daily', 'weekly', 'monthly' ];
        $existing  = get_option( 'yedekalma_pro_config', [] );
        $sched_posted = false;   // alan POST'ta YOKSA (güncel arayüz) mevcut zamanlama KORUNUR — eskiden her Kaydet 'disabled' yazıp Pro cron'larını siliyordu
        $read_sched = function ( $key ) use ( $freq_ok, $existing, &$sched_posted ) {
            if ( ! isset( $_POST[ "pro_{$key}_frequency" ] ) ) { return ( is_array( $existing ) && is_array( $existing['schedules'][ $key ] ?? null ) ) ? $existing['schedules'][ $key ] : [ 'frequency' => 'disabled', 'hour' => 2, 'weekday' => 1, 'day' => 1 ]; }
            $sched_posted = true;
            $f = isset( $_POST[ "pro_{$key}_frequency" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "pro_{$key}_frequency" ] ) ) : 'disabled';
            if ( ! in_array( $f, $freq_ok, true ) ) { $f = 'disabled'; }
            return [
                'frequency' => $f,
                'hour'      => isset( $_POST[ "pro_{$key}_hour" ] ) ? max( 0, min( 23, (int) $_POST[ "pro_{$key}_hour" ] ) ) : 2,
                'weekday'   => isset( $_POST[ "pro_{$key}_weekday" ] ) ? max( 0, min( 6, (int) $_POST[ "pro_{$key}_weekday" ] ) ) : 1,
                'day'       => isset( $_POST[ "pro_{$key}_day" ] ) ? max( 1, min( 28, (int) $_POST[ "pro_{$key}_day" ] ) ) : 1,
            ];
        };

        // E-posta / veritabanı hesapları ayrı uçlarla (add/remove) yönetilir → pro_save sırasında KORU.
        $email_accounts = ( is_array( $existing ) && isset( $existing['email_accounts'] ) && is_array( $existing['email_accounts'] ) ) ? $existing['email_accounts'] : [];
        $db_accounts    = ( is_array( $existing ) && isset( $existing['db_accounts'] ) && is_array( $existing['db_accounts'] ) ) ? $existing['db_accounts'] : [];

        $cfg = [
            // Bileşenler otomatik: dosya + DB her zaman alınır; e-posta hesabı tanımlıysa açık.
            'components'    => [
                'files' => 1,
                'db'    => 1,
                'email' => ! empty( $email_accounts ) ? 1 : 0,
            ],   // WP-008: 'incremental' ölü yazımdı (hiçbir UI göndermiyor, hiçbir kod okumuyordu) — kaldırıldı
            'exclude_paths' => isset( $_POST['exclude_paths'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude_paths'] ) ) : '',
            'schedules'    => [
                'files' => $read_sched( 'files' ),
                'db'    => $read_sched( 'db' ),
                'email' => $read_sched( 'email' ),
            ],
        ];
        $cfg['email_accounts'] = $email_accounts;
        $cfg['db_accounts']    = $db_accounts;
        // Depolama hedefi (Faz 2a: yerel disk veya FTP/SFTP). Creds YALNIZCA bu sitede şifreli saklanır.
        $prev_byos = ( is_array( $existing ) && isset( $existing['storage']['byos'] ) && is_array( $existing['storage']['byos'] ) ) ? $existing['storage']['byos'] : [];
        $prev_s3   = ( is_array( $existing ) && isset( $existing['storage']['s3'] ) && is_array( $existing['storage']['s3'] ) ) ? $existing['storage']['s3'] : [];
        $storage_posted = isset( $_POST['storage_type'] );   // YOKSA (güncel arayüz) mevcut hedef + creds KORUNUR — eskiden 'local' varsayılıp FTP/SFTP/S3 her Kaydet'te siliniyordu
        $stype = $storage_posted ? sanitize_text_field( wp_unslash( $_POST['storage_type'] ) ) : '';   // '' → aşağıdaki byos/s3 dalları çalışmaz
        if ( $storage_posted && ! in_array( $stype, [ 'local', 'byos', 's3' ], true ) ) { $stype = 'local'; }
        $cfg['storage'] = $storage_posted ? [ 'type' => $stype ] : ( ( is_array( $existing ) && is_array( $existing['storage'] ?? null ) ) ? $existing['storage'] : [ 'type' => 'local' ] );
        if ( $stype === 'byos' ) {
            $proto = isset( $_POST['byos_protocol'] ) ? sanitize_text_field( wp_unslash( $_POST['byos_protocol'] ) ) : 'ftp';
            if ( ! in_array( $proto, [ 'ftp', 'sftp' ], true ) ) { $proto = 'ftp'; }
            $auth  = new Yedekalma_Auth();
            $pw_in = isset( $_POST['byos_password'] ) ? (string) wp_unslash( $_POST['byos_password'] ) : '';
            // Boş parola = mevcut şifreli parolayı KORU (değiştirme).
            $pw_enc = ( $pw_in !== '' ) ? $auth->sifrele_zorunlu( $pw_in ) : ( isset( $prev_byos['password_enc'] ) ? $prev_byos['password_enc'] : '' );   // WP-010: şifrelenemezse JSON hata, '' YAZILMAZ
            $cfg['storage']['byos'] = [
                'protocol'     => $proto,
                'host'         => isset( $_POST['byos_host'] ) ? sanitize_text_field( wp_unslash( $_POST['byos_host'] ) ) : '',
                'port'         => isset( $_POST['byos_port'] ) ? (int) $_POST['byos_port'] : ( $proto === 'sftp' ? 22 : 21 ),
                'username'     => isset( $_POST['byos_username'] ) ? sanitize_text_field( wp_unslash( $_POST['byos_username'] ) ) : '',
                'directory'    => isset( $_POST['byos_directory'] ) ? sanitize_text_field( wp_unslash( $_POST['byos_directory'] ) ) : '/',
                'password_enc' => $pw_enc,
            ];
        }
        if ( $stype === 's3' ) {
            $auth   = new Yedekalma_Auth();
            $sk_in  = isset( $_POST['s3_secret_key'] ) ? (string) wp_unslash( $_POST['s3_secret_key'] ) : '';
            // Boş secret = mevcut şifreli anahtarı KORU.
            $sk_enc = ( $sk_in !== '' ) ? $auth->sifrele_zorunlu( $sk_in ) : ( isset( $prev_s3['secret_key_enc'] ) ? $prev_s3['secret_key_enc'] : '' );
            $cfg['storage']['s3'] = [
                'endpoint'       => isset( $_POST['s3_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['s3_endpoint'] ) ) : '',
                'region'         => isset( $_POST['s3_region'] ) ? sanitize_text_field( wp_unslash( $_POST['s3_region'] ) ) : 'us-east-1',
                'bucket'         => isset( $_POST['s3_bucket'] ) ? sanitize_text_field( wp_unslash( $_POST['s3_bucket'] ) ) : '',
                'access_key'     => isset( $_POST['s3_access_key'] ) ? sanitize_text_field( wp_unslash( $_POST['s3_access_key'] ) ) : '',
                'secret_key_enc' => $sk_enc,
                'path_style'     => ! empty( $_POST['s3_path_style'] ) ? 1 : 0,
            ];
        }

        update_option( 'yedekalma_pro_config', $cfg, false );

        // BYOK parolası (opsiyonel) — YALNIZCA bu sitede şifreli saklanır. Boş = değişiklik yok.
        if ( isset( $_POST['byok'] ) ) {
            $byok = trim( (string) wp_unslash( $_POST['byok'] ) );
            if ( $byok !== '' ) {
                if ( strlen( $byok ) < 8 ) {
                    wp_send_json_error( [ 'message' => __( 'Şifreleme parolası en az 8 karakter olmalı.', 'yedekalma' ) ], 400 );
                }
                ( new Yedekalma_Auth() )->set_passphrase( $byok );
            }
        }

        // Dosya + DB zamanlamasını mevcut (kanıtlı) yerel WP-Cron motoruna bağla.
        if ( $sched_posted ) { $this->ya_pro_sync_cron( $cfg ); }   // zamanlama gönderilmediyse cron'a DOKUNMA (silme / kaydırma yok)

        wp_send_json_success( [ 'message' => __( 'Pro ayarları kaydedildi.', 'yedekalma' ) ] );
    }

    /**
     * Pro dosya/DB zamanlamasını mevcut yerel-cron olaylarına yansıtır (Faz 1: yerel disk).
     * ⚠ DEAD-622 (denetim 2026-08-29) — BU SATIR ESKİDEN ŞUNU DİYORDU:
     *   "Mevcut ajax_features_save yerel dalıyla AYNI kanıtlı mekanizmayı kullanır."
     * NE YANLIŞTI: `ajax_features_save()` DEAD-622 ile KALDIRILDI (kod:
     * `sil/dead-622-wp-oksuz-features-ajax-uclari-2026-08-29/`), yani docblock artık VAR OLMAYAN
     * bir metoda atıf yapıyordu. NEDEN ÖYLE OLMUŞ: atıf, uç daha canlıyken yazılmıştı.
     * GÜNCEL GERÇEK: aynı "kanıtlı mekanizma" (`ya_get_next_cron_timestamp()` +
     * `wp_schedule_event()`) artık YALNIZCA `ya_pro_sync_cron()` içinde yaşıyor
     * (üç çağrı: dosya / DB / e-posta) — karşılaştırılacak ikinci bir dal kalmadı.
     * GERİ ALINIRSA: silinen metoda geri atıf yapmak okuyucuyu olmayan koda yollar.
     * ⚠ AYRICA (bu maddenin BULGUSU, DÜZELTİLMEDİ — kapsam dışı): bu docblock SARKIK.
     *   Tarif ettiği metot `ya_pro_sync_cron()` çok aşağıda; hemen altında ise başka bir
     *   docblock + `ajax_pro_email_add()` var. Ayrışma DEAD-622'den ÖNCE de vardı.
     */
    /** Pro e-posta (IMAP) hesabı ekle — parola AES ile ŞİFRELİ saklanır (Yedekalma'ya gitmez). */
    public function ajax_pro_email_add() {
        $this->check_perm();
        $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
        $user = isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
        $pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '';
        $port = isset( $_POST['port'] ) ? (int) $_POST['port'] : 993;
        $ssl  = ! empty( $_POST['ssl'] ) ? 1 : 0;
        if ( $host === '' || $user === '' || $pass === '' ) {
            wp_send_json_error( [ 'message' => __( 'Sunucu, kullanıcı ve parola gerekli.', 'yedekalma' ) ], 400 );
        }
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $cfg ) ) { $cfg = []; }
        if ( ! isset( $cfg['email_accounts'] ) || ! is_array( $cfg['email_accounts'] ) ) { $cfg['email_accounts'] = []; }
        $cfg['email_accounts'][] = [
            'host'     => $host,
            'port'     => ( $port > 0 && $port <= 65535 ) ? $port : 993,
            'ssl'      => $ssl,
            'user'     => $user,
            'pass_enc' => ( new Yedekalma_Auth() )->sifrele_zorunlu( $pass ),   // WP-010: '' YAZILMAZ
        ];
        update_option( 'yedekalma_pro_config', $cfg, false );
        wp_send_json_success( [ 'message' => __( 'E-posta hesabı eklendi.', 'yedekalma' ) ] );
    }

    /** Pro e-posta hesabını kaldır (index ile). */
    public function ajax_pro_email_remove() {
        $this->check_perm();
        $idx = isset( $_POST['index'] ) ? (int) $_POST['index'] : -1;
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( is_array( $cfg ) && isset( $cfg['email_accounts'] ) && is_array( $cfg['email_accounts'] ) && isset( $cfg['email_accounts'][ $idx ] ) ) {
            array_splice( $cfg['email_accounts'], $idx, 1 );
            update_option( 'yedekalma_pro_config', $cfg, false );
        }
        wp_send_json_success( [ 'message' => __( 'Hesap kaldırıldı.', 'yedekalma' ) ] );
    }

    /**
     * Pro e-posta (IMAP) bilgilerini TEST et — girilen değerlerle gerçek bağlantı denenir.
     * Bağlantı müşteri sunucusundan çıkar (zero-data); bilgiler Yedekalma'ya gitmez.
     */
    public function ajax_pro_email_test() {
        $this->check_perm();
        $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
        $user = isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
        $pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '';
        $port = isset( $_POST['port'] ) ? (int) $_POST['port'] : 993;
        $ssl  = ! empty( $_POST['ssl'] ) ? 1 : 0;
        if ( $host === '' || $user === '' || $pass === '' ) {
            wp_send_json_error( [ 'message' => __( 'Sunucu, kullanıcı ve parola gerekli.', 'yedekalma' ) ], 400 );
        }
        if ( ! function_exists( 'imap_open' ) ) {
            wp_send_json_error( [ 'message' => __( 'Bu sunucuda IMAP eklentisi (php-imap) yüklü değil — test yapılamıyor.', 'yedekalma' ) ], 400 );
        }
        if ( function_exists( 'imap_timeout' ) ) { @imap_timeout( IMAP_OPENTIMEOUT, 12 ); }
        $flags    = ya_imap_flags_host( $ssl, $host );   // SEC-903: TEK KAYNAK · SEC-6102: Gmail'de doğrulama (yedekalma.php)
        $mailbox = '{' . $host . ':' . ( $port > 0 ? $port : 993 ) . $flags . '}INBOX';
        $imap    = @imap_open( $mailbox, $user, $pass, 0, 1 );
        if ( ! $imap ) {
            $err = imap_last_error();
            imap_errors(); // hata kuyruğunu temizle
            // SEC-6102/AGT-7205: sertifika hatası parola hatasından AYRI ve açık bildirilir.
            wp_send_json_error( [ 'message' => sprintf( __( 'Bağlanılamadı: %s', 'yedekalma' ), ya_imap_hata_aciklamasi( (string) $err ) ), 'code' => ya_imap_sertifika_hatasi_mi( (string) $err ) ? 'imap_cert_failed' : 'connect_failed' ], 400 );
        }
        $n = @imap_num_msg( $imap );
        @imap_close( $imap );
        imap_errors();
        // WP-8402: doğrulamalı (Gmail) bağlantı kuruldu → sertifika uyarısı artık geçersiz.
        ya_imap_sertifika_hatasi_temizle( $flags );
        wp_send_json_success( [ 'message' => sprintf( __( 'Bağlantı başarılı ✓ (INBOX: %d ileti).', 'yedekalma' ), (int) $n ) ] );
    }

    /**
     * WP-916 (denetim 2026-08-28): `use_wp_pass` YALNIZ WordPress'in kendi DB sunucusunda.
     *
     * Kolaylığın amacı, WP'nin DB parolasını TARAYICIYA vermeden sunucuda kullanmaktı. Ama
     * `host` tamamen çağıranın denetimindeydi → `DB_PASSWORD` KEYFÎ bir MySQL sunucusuna
     * gönderilebiliyordu (kimlikli SSRF ile sır sızdırma). `manage_options` bunu meşru
     * kılmaz: parolayı gizlemek için var olan özellik, parolayı dışarı taşıyan kanala
     * dönüşüyordu. Meşru akış zaten aynı hosttur — keşif ekranı host'u `DB_HOST`tan doldurur.
     *
     * "Özel IP aralığını engelle" önerisi burada UYGULANMADI, çünkü bu üründe hedef ZATEN
     * özel ağdır (localhost / 10.x MySQL): engel, özelliğin kendisini kapatırdı.
     */
    private function ya_is_wp_db_host( $host ) {
        $sade = static function ( $h ) {
            $h = strtolower( trim( (string) $h ) );
            // 'host:3306' / 'host:/var/run/mysqld.sock' → host. IPv6 (birden çok ':') korunur.
            if ( 1 === substr_count( $h, ':' ) ) { $h = substr( $h, 0, strpos( $h, ':' ) ); }
            return $h;
        };
        $wp   = $sade( defined( 'DB_HOST' ) ? DB_HOST : 'localhost' );
        $in   = $sade( $host );
        $loop = [ '', 'localhost', '127.0.0.1', '::1', '[::1]' ];
        if ( in_array( $wp, $loop, true ) && in_array( $in, $loop, true ) ) { return true; }
        return ( '' !== $in && $in === $wp );
    }

    /** Pro ek veritabanı bilgisi ekle — parola AES ile ŞİFRELİ saklanır (Yedekalma'ya gitmez). */
    public function ajax_pro_db_add() {
        $this->check_perm();
        $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
        $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $user = isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
        $pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '';
        $port = isset( $_POST['port'] ) ? (int) $_POST['port'] : 3306;
        // "WordPress DB parolasını kullan" — parola boşsa wp-config'deki parolayı kullan (tarayıcıya sızmaz).
        // WP-916: parola yalnız WordPress'in KENDİ DB sunucusuna verilir (bkz. ya_is_wp_db_host).
        if ( $pass === '' && ! empty( $_POST['use_wp_pass'] ) && defined( 'DB_PASSWORD' )
            && $this->ya_is_wp_db_host( $host ) ) { $pass = (string) DB_PASSWORD; }
        if ( $host === '' || $name === '' || $user === '' ) {
            wp_send_json_error( [ 'message' => __( 'Sunucu, veritabanı adı ve kullanıcı gerekli.', 'yedekalma' ) ], 400 );
        }
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $cfg ) ) { $cfg = []; }
        if ( ! isset( $cfg['db_accounts'] ) || ! is_array( $cfg['db_accounts'] ) ) { $cfg['db_accounts'] = []; }
        $cfg['db_accounts'][] = [
            'host'     => $host,
            'port'     => ( $port > 0 && $port <= 65535 ) ? $port : 3306,
            'name'     => $name,
            'user'     => $user,
            'pass_enc' => ( new Yedekalma_Auth() )->sifrele_zorunlu( $pass ),   // WP-010: '' YAZILMAZ
        ];
        update_option( 'yedekalma_pro_config', $cfg, false );
        wp_send_json_success( [ 'message' => __( 'Veritabanı eklendi.', 'yedekalma' ) ] );
    }

    /** Pro ek veritabanını kaldır (index ile). */
    public function ajax_pro_db_remove() {
        $this->check_perm();
        $idx = isset( $_POST['index'] ) ? (int) $_POST['index'] : -1;
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( is_array( $cfg ) && isset( $cfg['db_accounts'] ) && is_array( $cfg['db_accounts'] ) && isset( $cfg['db_accounts'][ $idx ] ) ) {
            array_splice( $cfg['db_accounts'], $idx, 1 );
            update_option( 'yedekalma_pro_config', $cfg, false );
        }
        wp_send_json_success( [ 'message' => __( 'Veritabanı kaldırıldı.', 'yedekalma' ) ] );
    }

    /**
     * Pro veritabanı bilgilerini TEST et — girilen değerlerle gerçek MySQL bağlantısı denenir.
     * Bağlantı müşteri sunucusundan çıkar (zero-data); bilgiler Yedekalma'ya gitmez.
     */
    public function ajax_pro_db_test() {
        $this->check_perm();
        $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
        $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $user = isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
        $pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '';
        $port = isset( $_POST['port'] ) ? (int) $_POST['port'] : 3306;
        // WP-916: parola yalnız WordPress'in KENDİ DB sunucusuna verilir (bkz. ya_is_wp_db_host).
        if ( $pass === '' && ! empty( $_POST['use_wp_pass'] ) && defined( 'DB_PASSWORD' )
            && $this->ya_is_wp_db_host( $host ) ) { $pass = (string) DB_PASSWORD; }
        if ( $host === '' || $name === '' || $user === '' ) {
            wp_send_json_error( [ 'message' => __( 'Sunucu, veritabanı adı ve kullanıcı gerekli.', 'yedekalma' ) ], 400 );
        }
        if ( ! function_exists( 'mysqli_init' ) ) {
            wp_send_json_error( [ 'message' => __( 'Bu sunucuda MySQLi eklentisi yüklü değil — test yapılamıyor.', 'yedekalma' ) ], 400 );
        }
        if ( function_exists( 'mysqli_report' ) ) { mysqli_report( MYSQLI_REPORT_OFF ); }
        $conn = mysqli_init();
        if ( ! $conn ) {
            wp_send_json_error( [ 'message' => __( 'MySQLi başlatılamadı.', 'yedekalma' ) ], 400 );
        }
        @mysqli_options( $conn, MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
        $ok = @mysqli_real_connect( $conn, $host, $user, $pass, $name, ( $port > 0 ? $port : 3306 ) );
        if ( ! $ok ) {
            $err = mysqli_connect_error();
            wp_send_json_error( [ 'message' => sprintf( __( 'Bağlanılamadı: %s', 'yedekalma' ), $err ? $err : __( 'bilinmeyen hata', 'yedekalma' ) ) ], 400 );
        }
        $res    = @mysqli_query( $conn, 'SHOW TABLES' );
        $tables = $res ? mysqli_num_rows( $res ) : 0;
        @mysqli_close( $conn );
        wp_send_json_success( [ 'message' => sprintf( __( 'Bağlantı başarılı ✓ (%d tablo).', 'yedekalma' ), (int) $tables ) ] );
    }

    /**
     * WordPress DB kullanıcısının erişebildiği veritabanlarını keşfet (SHOW DATABASES).
     * Sistem DB'leri elenir. Parola tarayıcıya GÖNDERİLMEZ (use_wp_pass ile sunucuda kullanılır).
     */
    public function ajax_pro_db_discover() {
        $this->check_perm();
        if ( ! function_exists( 'mysqli_init' ) ) {
            wp_send_json_error( [ 'message' => __( 'Bu sunucuda MySQLi yüklü değil.', 'yedekalma' ) ], 400 );
        }
        $raw_host = defined( 'DB_HOST' ) ? DB_HOST : 'localhost';
        $user     = defined( 'DB_USER' ) ? DB_USER : '';
        $pass     = defined( 'DB_PASSWORD' ) ? DB_PASSWORD : '';
        // DB_HOST → host/port/socket (wpdb tarzı basit ayrıştırma).
        $host = $raw_host; $port = 3306; $socket = null;
        if ( strpos( $raw_host, ':' ) !== false ) {
            list( $h, $p ) = explode( ':', $raw_host, 2 );
            $host = ( $h !== '' ) ? $h : 'localhost';
            if ( is_numeric( $p ) ) { $port = (int) $p; } else { $socket = $p; }
        }
        if ( function_exists( 'mysqli_report' ) ) { mysqli_report( MYSQLI_REPORT_OFF ); }
        $conn = mysqli_init();
        @mysqli_options( $conn, MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
        $ok = @mysqli_real_connect( $conn, $host, $user, $pass, '', $port, $socket );
        if ( ! $ok ) {
            wp_send_json_error( [ 'message' => sprintf( __( 'Bağlanılamadı: %s', 'yedekalma' ), mysqli_connect_error() ) ], 400 );
        }
        // Zaten bilinen DB'ler (otomatik WP DB + elle eklenmiş ek DB'ler) keşifte GÖSTERİLMEZ.
        $known = [];
        if ( defined( 'DB_NAME' ) ) { $known[] = (string) DB_NAME; }   // RST-3910: ham ad (Yedekalma_Db_Extra::ayni_db_mi)
        $existing = get_option( 'yedekalma_pro_config', [] );
        if ( is_array( $existing ) && ! empty( $existing['db_accounts'] ) && is_array( $existing['db_accounts'] ) ) {
            foreach ( $existing['db_accounts'] as $a ) {
                if ( is_array( $a ) && ! empty( $a['name'] ) ) { $known[] = (string) $a['name']; }
            }
        }
        $res  = @mysqli_query( $conn, 'SHOW DATABASES' );
        $skip = [ 'information_schema', 'performance_schema', 'mysql', 'sys' ];
        $list = [];
        if ( $res ) {
            while ( $row = mysqli_fetch_row( $res ) ) {
                $db = isset( $row[0] ) ? $row[0] : '';
                if ( $db === '' || in_array( strtolower( $db ), $skip, true ) ) { continue; }
                if ( array_filter( $known, function ( $k ) use ( $db ) { return Yedekalma_Db_Extra::ayni_db_mi( $k, $db ); } ) ) { continue; } // WP DB / zaten ekli
                $list[] = [ 'name' => $db, 'is_wp' => 0 ];
            }
        }
        @mysqli_close( $conn );
        wp_send_json_success( [
            'databases' => $list,
            'host'      => $host,
            'port'      => $port,
            'user'      => $user, // öneri: aynı MySQL kullanıcısı (parola use_wp_pass ile)
            'message'   => $list ? '' : __( 'Ek veritabanı bulunamadı — yalnızca WordPress veritabanı var.', 'yedekalma' ),
        ] );
    }

    /**
     * Sunucudaki e-posta hesaplarını keşfet — cPanel mailbox listeleri (~/etc/<domain>/passwd,
     * ~/mail/<domain>/<local>) + WordPress kayıtlı e-postaları (fallback öneri).
     * Parola BULUNMAZ (mail parolaları WP'de yok) → kullanıcıdan istenir. Best-effort.
     */
    public function ajax_pro_email_discover() {
        $this->check_perm();
        $site_host = parse_url( get_site_url(), PHP_URL_HOST );
        $domain    = preg_replace( '#^www\.#i', '', (string) $site_host );
        // Home dizinini bul (cPanel mailbox dosyaları için).
        $home = '';
        if ( ! empty( $_SERVER['HOME'] ) ) { $home = $_SERVER['HOME']; }
        if ( $home === '' && function_exists( 'posix_getpwuid' ) && function_exists( 'posix_geteuid' ) ) {
            $pw = @posix_getpwuid( posix_geteuid() );
            if ( is_array( $pw ) && ! empty( $pw['dir'] ) ) { $home = $pw['dir']; }
        }
        if ( $home === '' && preg_match( '#^(/home\d*/[^/]+)#', ABSPATH, $m ) ) { $home = $m[1]; }

        $found = [];
        $add   = function ( $email, $src ) use ( &$found ) {
            $email = strtolower( trim( (string) $email ) );
            if ( $email === '' || strpos( $email, '@' ) === false ) { return; }
            if ( ! isset( $found[ $email ] ) ) {
                $dom = substr( $email, strpos( $email, '@' ) + 1 );
                $found[ $email ] = [ 'email' => $email, 'host' => 'mail.' . $dom, 'port' => 993, 'ssl' => 1, 'source' => $src ];
            }
        };

        if ( $home !== '' && @is_dir( $home ) ) {
            // cPanel: ~/etc/<domain>/passwd → her satır "local:...".
            foreach ( (array) @glob( $home . '/etc/*/passwd' ) as $pwf ) {
                $dom = basename( dirname( $pwf ) );
                if ( strpos( $dom, '.' ) === false ) { continue; }
                foreach ( (array) @file( $pwf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
                    $local = strtok( $line, ':' );
                    if ( $local !== false && $local !== '' ) { $add( $local . '@' . $dom, 'sunucu' ); }
                }
            }
            // cPanel: ~/mail/<domain>/<local>/.
            foreach ( (array) @glob( $home . '/mail/*', GLOB_ONLYDIR ) as $dom_dir ) {
                $dom = basename( $dom_dir );
                if ( strpos( $dom, '.' ) === false ) { continue; } // cur/new/tmp değil, domain klasörü
                foreach ( (array) @glob( $dom_dir . '/*', GLOB_ONLYDIR ) as $box_dir ) {
                    $local = basename( $box_dir );
                    if ( in_array( $local, [ 'cur', 'new', 'tmp' ], true ) ) { continue; }
                    $add( $local . '@' . $dom, 'sunucu' );
                }
            }
        }

        // WordPress kayıtlı e-postaları (fallback öneri) — mailbox olmayabilir ama başlangıç noktası.
        $admin = get_option( 'admin_email' );
        if ( $admin ) { $add( $admin, 'WordPress' ); }
        foreach ( (array) get_users( [ 'fields' => [ 'user_email' ], 'number' => 50 ] ) as $u ) {
            if ( ! empty( $u->user_email ) ) { $add( $u->user_email, 'WordPress' ); }
        }

        wp_send_json_success( [ 'emails' => array_values( $found ), 'domain' => $domain ] );
    }

    /**
     * Pro "Hariç Tut" klasör gezgini — ABSPATH altındaki alt dizinleri listeler (salt-okunur).
     * Jail: realpath + kök öneki + '..'/null-byte reddi + sembolik bağ atlanır (modüldeki gibi).
     */
    /**
     * HARİÇ TUTMA ETKİSİ: "bu ayarlarla yedeğim ne kadar küçülür?"
     *
     * NEDEN: Kullanıcı kalıpları yazıyor ama sonucu ancak bir sonraki yedekte (saatler sonra,
     * boyuta bakarak) görebiliyordu. Karar anında geri bildirim olmayınca ya hiç hariç tutmuyor
     * ya da fazla tutup lazım olan bir klasörü yedekten düşürüyordu.
     *
     * ⚠ EŞLEŞTİRME YEDEĞİ ÜRETEN KODLA AYNI OLMAK ZORUNDA (Yedekalma_Rest_Bridge::
     * is_user_excluded + skip_prefixes + yedek klasörü). Ayrı bir "yaklaşık" mantık yazsaydık
     * rakam yalan olurdu; bu ekranın tek değeri DOĞRU olması.
     *
     * Kalıplar POST'tan gelir (kaydetmeden önce de denenebilsin). Tarama süre bütçelidir;
     * bütçe biterse kısmi sonuç 'capped' ile bildirilir ve arayüz "≥" der.
     */
    public function ajax_pro_impact() {
        $this->check_perm();
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        $raw  = isset( $_POST['patterns'] ) ? (string) wp_unslash( $_POST['patterns'] ) : '';
        // ── ÖNBELLEK ──
        // Bu ölçüm sayfa AÇILIŞINDA kendiliğinden çalışıyor; her açılışta tüm siteyi taramak
        // (büyük sitede 12 sn + disk I/O) kabul edilemez. Sonuç, kalıpların özetine göre
        // 10 dakika saklanır — kalıp değişirse anahtar da değişir, yani bayat sonuç dönmez.
        $ckey  = 'ya_impact_' . md5( trim( $raw ) );
        $force = ! empty( $_POST['force'] );
        if ( ! $force ) {
            $hit = get_transient( $ckey );
            if ( is_array( $hit ) ) { $hit['cached'] = 1; wp_send_json_success( $hit ); }
        }
        $pats = array_values( array_filter(
            array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ),
            function ( $x ) { return $x !== ''; }
        ) );

        $root        = rtrim( ABSPATH, '/' . chr( 92 ) );
        $skip        = Yedekalma_Rest_Bridge::skip_prefixes_public();
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18) — ham wp_upload_dir()
        // taşınmış sitede eski hostun yolunu verir, arşiv klasörümüz "bulunamaz" ve
        // kendi yedeklerimiz "yedeğe girecek bayt" olarak SAYILIRDI.
        // WP-904: OKUMA/OLCME TUM KOKLERI tanimali. `ya_backups_dir()` yalniz GUNCEL
        // (rastgele adli) klasoru verir; ureten taraf ise ya_local_backup_roots() ile
        // 1.x'ten kalan `yedekalma-backups` klasorunu de dislar. Tek kok sayilinca eski
        // arsiv klasoru "yedege girecek bayt" olarak SAYILIYORDU.
        $backupsReal = Yedekalma_Rest_Bridge::ya_local_backup_roots();
        $deadline    = microtime( true ) + 12;

        $keepB = 0; $keepF = 0; $exB = 0; $exF = 0; $capped = false;
        try {
            // ── BUDAMA DİZİN DÜZEYİNDE (2026-08-12) ──
            // Eskiden düz RecursiveIteratorIterator vardı: kendi arşiv klasörümüzün ve
            // varsayılan atlama listesinin (cache, node_modules, .git, diğer yedek eklentileri)
            // İÇİNE de iniliyor, "zaten hariç" kararı yaprakta veriliyordu. 12 saniyelik bütçe
            // hiç sayılmayacak dosyaları gezerek tükeniyor → `capped` ve ekranda "≥ X MB"
            // gerçeğin çok altında. Artık o alt ağaçlara hiç inilmiyor.
            //
            // ⚠ KULLANICI KALIPLARI ($pats) BİLEREK BUDANMIYOR (4. parametre boş dizi):
            // bu ekranın işi tam da hariç tutulan baytı SAYMAK ($exB/$exF). Onları budarsak
            // "yedeğiniz şu kadar küçülür" rakamı sıfırlanırdı. Kazanç yine de gerçek:
            // varsayılan hariç ağaçlar ve arşiv klasörümüz tamamen atlanıyor.
            $it = Yedekalma_Rest_Bridge::pruned_iterator( $root, $skip, $backupsReal, [] );
            foreach ( $it as $f ) {
                if ( microtime( true ) > $deadline ) { $capped = true; break; }
                if ( ! $f->isFile() ) { continue; }
                $path = $f->getPathname();
                $rel  = ltrim( substr( $path, strlen( $root ) ), '/' );
                $sz   = (int) @$f->getSize();

                // ═══ ÖLÇEN İLE ÜRETEN AYNI KURALLARI UYGULAMAK ZORUNDA ═══
                // Burada eleme kuralları ELDE yeniden yazılmıştı ve yedeği ÜRETEN koddaki
                // İKİ kuralı kaçırıyordu: kendi geçici artıklarımız (`yedekalma_full_*`,
                // eski `YedekAlmaBackup-*`) ve OKUNAMAYAN dosyalar. Sonuç canlıda görüldü:
                // ilerleme ekranı "5717 dosya", bu panel "5724 dosya" dedi. Yani panel,
                // yedeğe GİRMEYECEK dosyaları "girecek" diye sayıyordu — kullanıcı yedeğinin
                // içeriğini yanlış biliyordu.
                // Karar artık tek yerde: Yedekalma_Rest_Bridge::ya_leaf_reason().
                $sebep = Yedekalma_Rest_Bridge::ya_leaf_reason( $path, $rel, $skip, $pats, $backupsReal );

                // 'user' = KULLANICININ kalıbı elemiş → "şu kadar küçülür" rakamı BUDUR.
                if ( 'user' === $sebep ) { $exB += $sz; $exF++; continue; }
                // Öteki eleme sebepleri (varsayılan atlama, kendi artığımız, okunamayan,
                // yedek klasörü) kullanıcının kararı DEĞİL → "kazanç" sayılmaz, "girecek"
                // sayılmaz; sessizce kapsam dışıdır.
                if ( '' !== $sebep ) { continue; }
                $keepB += $sz; $keepF++;
            }
        } catch ( \Throwable $e ) { $capped = true; }

        $payload = [
            'capped'      => $capped,
            'excluded'    => [ 'bytes' => $exB,   'files' => $exF,   'human' => $this->ya_human_size( $exB ) ],
            'kept'        => [ 'bytes' => $keepB, 'files' => $keepF, 'human' => $this->ya_human_size( $keepB ) ],
            'cached'      => 0,
        ];
        // Kısmi (bütçe dolmuş) sonucu KISA süre sakla; tam sonucu 10 dakika.
        set_transient( $ckey, $payload, $capped ? 120 : 600 );
        wp_send_json_success( $payload );
    }

    /**
     * GEÇİCİ ÇALIŞMA DOSYALARI: listele (scan) ve temizle (clean).
     *
     * NEDEN GÖRÜNÜR BİR İŞLEM: Kullanıcı dosya gezgininde "yedekalma_db_XXXX.sql.gz" gibi
     * onlarca dosya görüp "bunlar lazım mı, silsem bir şey bozulur mu?" diye soruyordu.
     * Cevabı tahmine bırakmak yerine ekranda gösteriyoruz: bunlar yarıda kalmış yedeklerden
     * kalan ARTIKLARDIR, yedeğin bir parçası DEĞİLDİR ve silinmeleri güvenlidir.
     *
     * GÜVENLİK ÇEMBERİ (yanlış dosya silinmesin):
     *   · Yalnız BİZİM ürettiğimiz önekler (ya_temp_prefixes) taranır.
     *   · Yalnız geçici dizinlerde (yedek klasörü/.tmp ve sistem tmp) aranır.
     *   · Yalnız DOSYA silinir (dizin asla), realpath ile dizin içine hapsedilir.
     *   · ÇALIŞAN yedeği vurmamak için varsayılan 6 saatlik yaş şartı — taze dosyalara
     *     dokunulmaz.
     *
     * "YİNE DE TEMİZLE" (force): 6 saatlik yaş şartı bir VARSAYIMDIR — dosya taze diye iş
     * sürüyor demek değildir (hosting isteği kesmiş, PHP ölmüş olabilir; canlıda 38 dosya
     * "korunacak" diye kalmıştı, hiçbiri bir işe ait değildi). Kullanıcı taze dosyaları da
     * silebilsin diye açık bir düğme var; AMA körlemesine değil: gerçekten çalışan bir yedek
     * varsa (yerel iş kilidi / parçalı yedek durumu / tek-çalışma kilidi) silme REDDEDİLİR.
     * Yaş şartını kaldırıyoruz, çalışan işi koruyan asıl kontrolü GÜÇLENDİRİYORUZ.
     */
    /** Yaşı okunur metne çevirir ("42 dakika önce" / "6 saat önce" / "3 gün önce"). */
    private function ya_age_text( $age ) {
        $age = max( 0, (int) $age );
        if ( $age < 3600 ) {
            /* translators: %d: minutes */
            return sprintf( _n( '%d dakika önce', '%d dakika önce', (int) floor( $age / 60 ), 'yedekalma' ), (int) floor( $age / 60 ) );
        }
        if ( $age < 86400 ) {
            /* translators: %d: hours */
            return sprintf( _n( '%d saat önce', '%d saat önce', (int) floor( $age / 3600 ), 'yedekalma' ), (int) floor( $age / 3600 ) );
        }
        /* translators: %d: days */
        return sprintf( _n( '%d gün önce', '%d gün önce', (int) floor( $age / 86400 ), 'yedekalma' ), (int) floor( $age / 86400 ) );
    }

    private function ya_temp_collect( $ttl ) {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        // ── ARANACAK KLASÖRLER ──
        // Geçici dosyalar 1.49.9'dan itibaren <yedek klasörü>/.tmp altına yazılıyor. AMA daha
        // ESKİ sürümlerin bıraktıkları get_temp_dir()'in o günkü değerine göre başka yerlerde
        // duruyor: sistem tmp yazılamıyorsa WordPress bunu WP_CONTENT_DIR'e düşürür; bazı
        // kurulumlarda WP_TEMP_DIR sonradan tanımlanır ve eski dosyalar geride kalır.
        // Hepsini tarıyoruz — yoksa kullanıcı "temizle" diyor, dosyalar duruyor ve temizleyici
        // çalışmıyor sanılıyor. Yalnız BİZİM öneklerimiz aranır; başka hiçbir dosyaya bakılmaz.
        $dirs = [ Yedekalma_Rest_Bridge::ya_temp_dir() ];
        $sys  = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
        if ( $sys ) { $dirs[] = $sys; }
        if ( defined( 'WP_CONTENT_DIR' ) ) { $dirs[] = WP_CONTENT_DIR; }
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): taşınmış sitede ham
        // wp_upload_dir() eski hostun yolunu verdiği için temizleyici HİÇ VAR OLMAYAN bir
        // klasörü tarıyor, kullanıcı "temizle" deyip artıkların durduğunu görüyordu.
        $ubase = $this->ya_uploads_base();
        if ( '' !== $ubase ) {
            $dirs[] = $ubase;
            $dirs[] = $ubase . '/' . yedekalma_local_backup_dirname();
        }
        if ( defined( 'ABSPATH' ) ) { $dirs[] = rtrim( ABSPATH, '/' . chr( 92 ) ); }
        $dirs = array_values( array_unique( array_filter( $dirs ) ) );

        // Taze dosyalar ARTIK SAYILMIYOR, LİSTELENİYOR: "38 dosya korunacak" deyip hangileri
        // olduğunu göstermemek, kullanıcıyı dosya yöneticisine bakmaya zorluyordu.
        $out  = [ 'files' => [], 'bytes' => 0, 'fresh' => 0, 'fresh_files' => [], 'fresh_bytes' => 0 ];
        $seen = [];   // AYNI dosya iki taranan klasörden de görülebiliyordu (ör. uploads ve
                      // uploads/<yedek klasörü>) → listede İKİ KEZ çıkıyordu. realpath ile tekille.
        $abs  = defined( 'ABSPATH' ) ? rtrim( str_replace( chr( 92 ), '/', ABSPATH ), '/' ) : '';
        foreach ( array_unique( $dirs ) as $d ) {
            $dReal = @realpath( $d );
            if ( ! $dReal ) { continue; }
            foreach ( Yedekalma_Rest_Bridge::ya_temp_prefixes() as $pre ) {
                foreach ( (array) glob( rtrim( $dReal, '/' ) . '/' . $pre . '*' ) as $f ) {
                    if ( ! is_file( $f ) ) { continue; }
                    $fr = @realpath( $f );
                    if ( ! $fr || strpos( $fr, rtrim( $dReal, '/' ) . DIRECTORY_SEPARATOR ) !== 0 ) { continue; }
                    if ( isset( $seen[ $fr ] ) ) { continue; }
                    $seen[ $fr ] = 1;
                    $age = time() - (int) @filemtime( $fr );
                    $sz  = (int) @filesize( $fr );
                    // Konum: site kökünün içindeyse göreli yol, dışındaysa (sistem tmp) klasör adı.
                    $slash = str_replace( chr( 92 ), '/', $fr );
                    $where = ( $abs && strpos( $slash, $abs . '/' ) === 0 )
                        ? dirname( substr( $slash, strlen( $abs ) + 1 ) )
                        : dirname( $slash );
                    // TARİH + SAAT: "6 saat önce" tek başına yetmiyordu — kullanıcı dosyanın
                    // hangi yedek denemesinden kaldığını ancak saatine bakarak eşleştirebiliyor.
                    // wp_date() sitenin saat dilimini uygular (UTC ham damgası yanıltıcıydı).
                    $mt   = (int) @filemtime( $fr );
                    $when = function_exists( 'wp_date' )
                        ? wp_date( 'j M Y H:i', $mt )
                        : date_i18n( 'j M Y H:i', $mt );
                    $row = [ 'path' => $fr, 'name' => basename( $fr ), 'bytes' => $sz,
                             'size' => $this->ya_human_size( $sz ), 'age_h' => (int) floor( $age / 3600 ),
                             'when' => $when, 'age_txt' => $this->ya_age_text( $age ),
                             'where' => ( '.' === $where ? '' : $where ) ];
                    if ( $age < $ttl ) {   // devam eden iş OLABİLİR → varsayılan temizlikte dokunma
                        $out['fresh']++;
                        $out['fresh_bytes'] += $sz;
                        $out['fresh_files'][] = $row;
                        continue;
                    }
                    $out['files'][] = $row;
                    $out['bytes']  += $sz;
                }
            }
        }
        $bySize = function ( $x, $y ) { return ( $x['bytes'] === $y['bytes'] ) ? 0 : ( ( $x['bytes'] < $y['bytes'] ) ? 1 : -1 ); };
        usort( $out['files'], $bySize );
        usort( $out['fresh_files'], $bySize );
        return $out;
    }

    /**
     * Şu anda çalışan bir yedek var mı? Varsa SEBEBİ (kullanıcıya gösterilecek metin), yoksa ''.
     *
     * "Yine de temizle" yaş şartını kaldırdığı için asıl koruma buraya taşındı. Üç kaynağa
     * birden bakıyoruz — biri bile atlanırsa çalışan bir yedeğin ara dosyası silinir ve yedek
     * yarıda kalır:
     *   1) Yerel (eklenti içi) yedek işi: 'inprogress' + kilit TAZE ise sürüyor demektir.
     *   2) Panel güdümlü PARÇALI yedek: parçalar arasında kilit TUTULMAZ (istek biter),
     *      tek kanıt durum transient'inin 'last_activity' damgasıdır.
     *   3) Tek-çalışma kilidi (direct-backup): flock alınamıyorsa o an bir süreç koşuyordur.
     */
    private function ya_backup_in_progress() {
        // 1) Yerel iş
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( is_array( $jobs ) ) {
            foreach ( $jobs as $job ) {
                if ( ! is_array( $job ) || ! isset( $job['state'] ) || 'inprogress' !== $job['state'] ) { continue; }
                $lock = isset( $job['lock'] ) ? (int) $job['lock'] : 0;
                $ttl  = isset( $job['lock_ttl'] ) ? (int) $job['lock_ttl'] : 90;
                if ( $lock && ( time() - $lock ) < ( $ttl + 60 ) ) {
                    return __( 'Şu anda bir yedekleme çalışıyor (bu ekrandan başlatılan yedek). Bittikten sonra tekrar deneyin.', 'yedekalma' );
                }
            }
        }
        // 2) Parçalı (panel güdümlü) yedek — WP-4001: kural tek yerde (REST geri yükleme de sorar)
        if ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) && Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu() ) {
            return __( 'Panelden başlatılmış bir yedekleme parça parça devam ediyor. Bittikten sonra tekrar deneyin.', 'yedekalma' );
        }
        // 3) Tek-çalışma kilidi — WP-902: SORAN taraf da ortak kapıdan geçer (ya_try_run_lock).
        // Burası kilidi TUTMAZ: aldıysa hemen bırakır, çünkü işi yalnızca "meşgul mü?" demek.
        // (Eski kod kilit yolunu elde kuruyordu; altı üreticiden ikisi o kopyayı hiç almamıştı.)
        if ( function_exists( 'ya_try_run_lock' ) ) {
            $__probe = ya_try_run_lock();
            if ( false === $__probe ) {
                return __( 'Şu anda bir yedekleme çalışıyor. Bittikten sonra tekrar deneyin.', 'yedekalma' );
            }
            if ( is_resource( $__probe ) ) { @flock( $__probe, LOCK_UN ); @fclose( $__probe ); }
        }
        return '';
    }

    public function ajax_temp_scan() {
        $this->check_perm();
        $ttl = 6 * HOUR_IN_SECONDS;
        $r   = $this->ya_temp_collect( $ttl );
        // TAM LİSTE: önceden ilk 50 dosya gösteriliyordu ve taze olanlar HİÇ görünmüyordu
        // ("38 dosya korunacak" deyip hangileri olduğunu söylememek işe yaramıyor).
        $pub = function ( $f ) {
            return [ 'name' => $f['name'], 'size' => $f['size'], 'age_h' => $f['age_h'],
                     'when' => $f['when'], 'age_txt' => $f['age_txt'], 'where' => $f['where'] ];
        };
        wp_send_json_success( [
            'count'       => count( $r['files'] ),
            'bytes'       => $r['bytes'],
            'human'       => $this->ya_human_size( $r['bytes'] ),
            'fresh'       => $r['fresh'],
            'fresh_human' => $this->ya_human_size( $r['fresh_bytes'] ),
            'list'        => array_map( $pub, $r['files'] ),
            'fresh_list'  => array_map( $pub, $r['fresh_files'] ),
            'running'     => $this->ya_backup_in_progress(),
        ] );
    }

    public function ajax_temp_clean() {
        $this->check_perm();
        // force=1 → yaş şartı YOK (taze dosyalar da silinir). Kullanıcının açık isteği;
        // ama çalışan bir yedek varsa reddedilir (ya_backup_in_progress).
        $force = ! empty( $_POST['force'] );   // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_perm() nonce'u doğrular
        if ( $force ) {
            $busy = $this->ya_backup_in_progress();
            if ( '' !== $busy ) {
                wp_send_json_error( [ 'message' => $busy ], 409 );
            }
        }
        $ttl = $force ? 0 : 6 * HOUR_IN_SECONDS;
        $r   = $this->ya_temp_collect( $ttl );
        $del = 0; $freed = 0; $failed = [];
        foreach ( $r['files'] as $f ) {
            if ( @unlink( $f['path'] ) ) {
                $del++;
                $freed += (int) $f['bytes'];
            } else {
                // Sessiz başarısızlık YOK: dosya izinleri yüzünden silinemeyeni söyle,
                // yoksa kullanıcı "temizledim" deyip aynı dosyaları tekrar görüyor.
                $failed[] = $f['name'];
            }
        }
        wp_send_json_success( [
            'deleted' => $del,
            'freed'   => $this->ya_human_size( $freed ),
            'kept'    => $r['fresh'],
            'failed'  => count( $failed ),
            'failed_list' => array_slice( $failed, 0, 10 ),
            'forced'  => $force ? 1 : 0,
        ] );
    }

    public function ajax_pro_browse() {
        $this->check_perm();
        // ── WP-513 SINIF KARDEŞİ (denetim 2026-08-18): KÖK ÇÖZÜLMÜŞ OLMALI ─────────────
        // Aşağıdaki hapis testi `realpath( $dir )` sonucunu HAM `ABSPATH` önekiyle
        // karşılaştırıyordu. Sembolik bağlı docroot'ta (`public_html → /var/www/...`)
        // `realpath` daima HEDEF yolu döner → önek hiçbir zaman tutmaz → Pro dosya gezgini
        // KÖK DAHİL her klasör için "Klasör bulunamadı" der. Yani "hariç tutulacak klasörü
        // seç" ekranı o hostlarda tamamen ölüdür ve kullanıcı sebebini göremez.
        // Aynı kök neden `class-rest-bridge.php::ep_direct_restore` içinde geri yüklemeyi
        // sessizce boşa çıkarıyordu (WP-513).
        $rootReal = @realpath( ABSPATH );
        $root = ( $rootReal !== false && $rootReal !== '' ) ? rtrim( str_replace( '\\', '/', $rootReal ), '/' ) : rtrim( ABSPATH, '/\\' );
        $rel  = isset( $_POST['path'] ) ? ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $_POST['path'] ) ) ), '/' ) : '';
        if ( strpos( $rel, '..' ) !== false || strpos( $rel, "\0" ) !== false ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz yol.', 'yedekalma' ) ], 400 );
        }
        $dir  = $rel === '' ? $root : $root . '/' . $rel;
        $real = realpath( $dir );
        if ( $real === false || strpos( $real, $root ) !== 0 || ! is_dir( $real ) ) {
            wp_send_json_error( [ 'message' => __( 'Klasör bulunamadı.', 'yedekalma' ) ], 404 );
        }
        $dirs = [];
        $files = [];
        // Yedek arşivlerimizin durduğu klasör: yedeğe ZATEN hiç girmiyor (collect_files_public
        // ve ya_build_full_zip realpath ile atlıyor). Gezginde ona da "hariç tut" düğmesi
        // göstermek, hariç tutulmadığı izlenimi veriyordu → işaretleyip düğmeyi kaldırıyoruz.
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): taşınmış sitede ham
        // wp_upload_dir() eski hostun yolunu verir → arşiv klasörü rozetsiz kalır ve
        // kullanıcıya "hariç tut" düğmesi gösterilirdi (zaten hariç olan klasör için).
        // Varsayılan atlama listesi (yedeğe zaten girmeyen yollar) — rozetle gösterilir.
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        // WP-904: TUM yedek kokleri (guncel rastgele klasor + 1.x'ten kalan sabit adli).
        // Tek kok sayilinca eski arsiv klasoru rozetsiz kaliyor ve ona "haric tut" dugmesi
        // gosteriliyordu — zaten haric olan bir klasor icin. Yalanci rozet sinifi.
        $backupsReal = Yedekalma_Rest_Bridge::ya_local_backup_roots();
        // Klasör boyutları için istek başına PAYLAŞILAN süre bütçesi: sayfa hızlı açılsın,
        // ölçülemeyen klasörler "≥" ile kısmi gösterilsin ve bir sonraki açılışta tamamlansın.
        $deadline = microtime( true ) + 8;
        $entries = @scandir( $real );
        if ( is_array( $entries ) ) {
            foreach ( $entries as $e ) {
                if ( $e === '.' || $e === '..' ) { continue; }
                $full = $real . '/' . $e;
                if ( is_link( $full ) ) { continue; } // sembolik bağ atlanır (jail)
                if ( is_dir( $full ) ) {
                    $dr = @realpath( $full );
                    // WP-904: artik BIRDEN COK kok olabilir — ayrac sinirli test tek yerde
                    // (ya_under_dir), elde `strpos` tekrarlanmaz (WP-506 kardes klasor tuzagi).
                    $always = 0;
                    if ( false !== $dr ) {
                        foreach ( (array) $backupsReal as $__br ) {
                            if ( is_string( $__br ) && '' !== $__br
                                 && Yedekalma_Rest_Bridge::ya_under_dir( $dr, $__br ) ) { $always = 1; break; }
                        }
                    }
                    $childRel = ltrim( $rel . '/' . $e, '/' );
                    // Varsayılan atlama listesi (cache, diğer yedek eklentileri, VCS...) zaten
                    // yedeğe girmiyor; kullanıcı bunları TEKRAR hariç tutmaya çalışıyordu.
                    // Karar YEDEĞİ ÜRETEN kodla AYNI yerden gelir (is_default_skipped) — burada
                    // yeniden yazılmış hâli `.github`'ı yanlışlıkla hariç gösteriyordu.
                    $defEx = Yedekalma_Rest_Bridge::is_default_skipped( $childRel, true ) ? 1 : 0;
                    // Boyut YALNIZ gerçekten yedeğe giren klasörler için hesaplanır — zaten
                    // hariç olanı ölçmek hem anlamsız hem de bütçeyi yerdi.
                    $st = ( $always || $defEx ) ? [ 'bytes' => 0, 'files' => 0, 'capped' => false ]
                                                : $this->ya_dir_stats( $full, $deadline );
                    $dirs[] = [
                        'name'    => $e,
                        'path'    => $childRel,
                        'always'  => $always,
                        'def_ex'  => $defEx,
                        'bytes'   => (int) $st['bytes'],
                        'files'   => (int) $st['files'],
                        'capped'  => ! empty( $st['capped'] ) ? 1 : 0,
                        'size_h'  => $this->ya_human_size( (int) $st['bytes'] ),
                    ];
                } elseif ( is_file( $full ) ) {
                    // 'bytes' ŞART: liste klasör/dosya ayırmadan BOYUTA göre sıralanıyor;
                    // insan-okunur metinle ("12.5 MB") sıralama yapılamaz.
                    $fsz      = (int) @filesize( $full );
                    $childRel = ltrim( $rel . '/' . $e, '/' );
                    // DOSYALAR da rozetlenir: hariç bir klasörün İÇİNE girilebiliyor ve orada
                    // her dosya "➖ hariç tut" düğmesiyle çıkıyordu — yedeğe girdikleri
                    // izlenimi veriyordu. Aynı iki kaynak: kendi arşiv klasörümüz + varsayılan liste.
                    $fr = @realpath( $full );
                    // WP-911 (denetim 2026-08-28): `$backupsReal` WP-904'te DİZİ oldu, bu satır
                    // string gibi kullanmayı sürdürdü (`$backupsReal . DIRECTORY_SEPARATOR` →
                    // "Array/"). `[] !== false` doğru olduğu için guard hiç durdurmuyordu:
                    // rozet KALICI 0 ve PHP 8'de dosya başına "Array to string conversion".
                    // Ölçüt dizin dalıyla aynı tek kaynaktan gelir (ayraç sınırlı).
                    $files[] = [
                        'name'   => $e,
                        'path'   => $childRel,
                        'always' => ( false !== $fr
                            && Yedekalma_Rest_Bridge::ya_under_any_dir( $fr, $backupsReal ) ) ? 1 : 0,
                        'def_ex' => Yedekalma_Rest_Bridge::is_default_skipped( $childRel, false ) ? 1 : 0,
                        'bytes'  => $fsz,
                        'size'   => $this->ya_human_size( $fsz ),
                    ];
                }
            }
        }
        // EN BÜYÜK ÜSTTE: kullanıcı "neyi hariç tutsam" sorusunun cevabını ilk satırda görsün.
        // Zaten hariç olanlar (boyutu ölçülmeyen) en sona düşer; adla sıralanır.
        usort( $dirs, function ( $a, $b ) {
            $ax = ( $a['always'] || $a['def_ex'] ) ? 1 : 0;
            $bx = ( $b['always'] || $b['def_ex'] ) ? 1 : 0;
            if ( $ax !== $bx ) { return $ax - $bx; }
            if ( $ax === 1 ) { return strcasecmp( $a['name'], $b['name'] ); }
            if ( $a['bytes'] === $b['bytes'] ) { return strcasecmp( $a['name'], $b['name'] ); }
            return ( $a['bytes'] < $b['bytes'] ) ? 1 : -1;
        } );
        // Dosyalar da EN BÜYÜKTEN küçüğe (arayüz ikisini tek listede birleştirip sıralıyor);
        // zaten hariç olanlar klasörlerde olduğu gibi en sona düşer — karar verilecek şey yok.
        usort( $files, function ( $a, $b ) {
            $ax = ( $a['always'] || $a['def_ex'] ) ? 1 : 0;
            $bx = ( $b['always'] || $b['def_ex'] ) ? 1 : 0;
            if ( $ax !== $bx ) { return $ax - $bx; }
            if ( $a['bytes'] === $b['bytes'] ) { return strcasecmp( $a['name'], $b['name'] ); }
            return ( $a['bytes'] < $b['bytes'] ) ? 1 : -1;
        } );
        $parent = ( $rel !== '' ) ? ltrim( substr( $rel, 0, (int) strrpos( $rel, '/' ) ), '/' ) : null;
        wp_send_json_success( [
            'path'   => $rel,
            'parent' => $parent,
            'dirs'   => array_slice( $dirs, 0, 1000 ),
            'files'  => array_slice( $files, 0, 1000 ),
        ] );
    }

    /** İnsan-okur boyut (B/KB/MB/GB). */
    /**
     * Bir klasörün TOPLAM boyutu ve dosya sayısı — bütçeli ve önbellekli.
     *
     * NEDEN: Hariç-tutma ekranı boyut göstermiyordu; kullanıcı "neyi hariç tutayım"
     * sorusuna körlemesine cevap vermek zorunda kalıyordu. Asıl karar verdiren şey
     * klasörün KAÇ GB ve KAÇ DOSYA olduğudur.
     *
     * Büyük ağaçlarda tam tarama pahalı → istek başına ortak bir SÜRE BÜTÇESİ paylaşılır
     * (bütçe biterse kısmi sonuç 'capped' ile döner, "≥" işaretiyle gösterilir) ve sonuç
     * 10 dakika transient'te tutulur (aynı klasöre tekrar bakmak bedava).
     *
     * @param string $abs      Mutlak klasör yolu.
     * @param float  $deadline microtime(true) cinsinden son an (paylaşılan bütçe).
     * @return array{bytes:int,files:int,capped:bool}
     */
    private function ya_dir_stats( $abs, $deadline ) {
        // ── ÖNBELLEK ANAHTARI 'ya_dsz2_' OLDU ──
        // Aşağıdaki budama, aynı klasör için ESKİSİNDEN KÜÇÜK (ve doğru) bir sayı üretiyor.
        // Anahtar aynı kalsaydı, güncellemeden sonra 10 dakika boyunca eski ŞİŞİK değerler
        // servis edilirdi. Ölçüm mantığı değişince anahtar da değişmeli.
        $key = 'ya_dsz2_' . md5( (string) $abs );
        $hit = get_transient( $key );
        if ( is_array( $hit ) && isset( $hit['bytes'] ) ) { return $hit; }

        // ── ALT AĞAÇ BUDAMA (2026-08-12) ──
        // SORUN: bu sayaç alt ağacı FİLTRESİZ geziyordu → "wp-content" satırının boyutu
        // `wp-content/cache/`yi, diğer yedek eklentilerinin klasörlerini ve KENDİ yerel yedek
        // arşivlerimizi de içeriyordu. Kullanıcı "neyi hariç tutayım" kararını tam da bu
        // listeye bakarak veriyor; en üstteki klasörün boyutu gerçekte ZATEN hariç tutulmuş
        // baytlardan geliyorsa öneri yanlış olur (ep_size'da 2026-08-11'de düzeltilen hatanın
        // yönetim ekranındaki kopyası: düzeltme tek çağrı noktasına uygulanıp bırakılmıştı —
        // canlıda 6,5 GB arşiv barındıran sitede "15,4 GB site boyutu"). Ayrıca 8 saniyelik
        // PAYLAŞILAN bütçe bu gereksiz gezinmede tükeniyor, sonraki klasörler "≥" ile kısmi
        // kalıyordu.
        //
        // Önekler SİTE KÖKÜNE görelidir; bu tarama bir ALT klasörden başladığı için göreli yol
        // kökü olarak ABSPATH veriliyor (pruned_iterator'ın 5. parametresi).
        //
        // ⚠ KULLANICININ hariç tutma kalıpları BİLEREK UYGULANMIYOR (4. parametre boş dizi):
        // gezgin (ajax_pro_browse) yalnızca iki rozet biliyor — `always` (kendi arşiv
        // klasörümüz) ve `def_ex` (varsayılan liste); kullanıcının kendi kalıpları için rozet
        // YOK (admin/js/yedekalma-admin.js:1964-1987). Kullanıcı kalıplarıyla da budasaydık
        // bir klasör hiçbir açıklama olmadan küçülmüş/0 görünür, "hariç tuttuğum klasör
        // kayboldu mu?" sorusunu doğururdu. Rozet eklenirse burası da açılmalı — o zaman
        // gösterilen boyut "yedeğe GİRECEK bayt" anlamına gelir.
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        $root        = rtrim( str_replace( chr( 92 ), '/', ABSPATH ), '/' );
        $skip        = Yedekalma_Rest_Bridge::skip_prefixes_public();
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
        // taşınmış sitede eski hostun yolunu verir → klasör boyutu ölçümü kendi arşiv
        // klasörümüzü budayamaz, gezginde uploads devasa görünürdü.
        // WP-904: TUM yedek kokleri — tek kok sayilinca eski arsiv klasoru budanamiyor ve
        // gezginde uploads devasa gorunuyordu (arsiv onu zaten disliyor).
        $backupsReal = Yedekalma_Rest_Bridge::ya_local_backup_roots();

        $bytes = 0; $files = 0; $capped = false;
        try {
            $it = Yedekalma_Rest_Bridge::pruned_iterator( $abs, $skip, $backupsReal, [], $root );
            foreach ( $it as $f ) {
                if ( microtime( true ) > $deadline ) { $capped = true; break; }
                if ( ! $f->isFile() ) { continue; }
                $bytes += (int) @$f->getSize();
                $files++;
            }
        } catch ( \Throwable $e ) { $capped = true; }

        $out = [ 'bytes' => $bytes, 'files' => $files, 'capped' => $capped ];
        // Kısmi sonucu KISA süre sakla (bir sonraki açılışta tamamlanma şansı olsun).
        set_transient( $key, $out, $capped ? 120 : 600 );
        return $out;
    }

    private function ya_human_size( $bytes ) {
        $bytes = (int) $bytes;
        if ( $bytes < 1024 ) { return $bytes . ' B'; }
        $units = [ 'KB', 'MB', 'GB', 'TB' ];
        $i = -1;
        do { $bytes /= 1024; $i++; } while ( $bytes >= 1024 && $i < count( $units ) - 1 );
        return round( $bytes, 1 ) . ' ' . $units[ $i ];
    }

    private function ya_pro_sync_cron( $cfg ) {
        $map = function ( $s ) {
            $f = isset( $s['frequency'] ) ? $s['frequency'] : 'disabled';
            return [ $f, isset( $s['hour'] ) ? (int) $s['hour'] : 2, isset( $s['weekday'] ) ? (int) $s['weekday'] : 1, isset( $s['day'] ) ? (int) $s['day'] : 1 ];
        };
        list( $ff, $fh, $fw, $fd ) = $map( $cfg['schedules']['files'] );
        list( $df, $dh, $dw, $dd ) = $map( $cfg['schedules']['db'] );
        list( $ef, $eh, $ew, $ed ) = $map( $cfg['schedules']['email'] );
        // Bileşen kapalıysa o zamanlayıcıyı da kapat.
        if ( empty( $cfg['components']['files'] ) ) { $ff = 'disabled'; }
        if ( empty( $cfg['components']['db'] ) ) { $df = 'disabled'; }
        if ( empty( $cfg['components']['email'] ) ) { $ef = 'disabled'; }

        $sched_of = function ( $f ) {
            if ( $f === 'weekly' ) { return 'yedekalma_weekly'; }
            if ( $f === 'monthly' ) { return 'yedekalma_monthly'; }
            return 'daily';
        };
        // Pro dedike cron olayları (run_pro_backup → BYOK + kendi depona/FTP-SFTP push, zero-data).
        wp_clear_scheduled_hook( 'yedekalma_pro_files_event' );
        if ( $ff !== 'disabled' ) {
            wp_schedule_event( ya_get_next_cron_timestamp( $ff, $fh, $fw, $fd ), $sched_of( $ff ), 'yedekalma_pro_files_event' );
        }
        wp_clear_scheduled_hook( 'yedekalma_pro_db_event' );
        if ( $df !== 'disabled' ) {
            wp_schedule_event( ya_get_next_cron_timestamp( $df, $dh, $dw, $dd ), $sched_of( $df ), 'yedekalma_pro_db_event' );
        }
        wp_clear_scheduled_hook( 'yedekalma_pro_email_event' );
        if ( $ef !== 'disabled' ) {
            wp_schedule_event( ya_get_next_cron_timestamp( $ef, $eh, $ew, $ed ), $sched_of( $ef ), 'yedekalma_pro_email_event' );
        }
    }

    public function enqueue_assets( $hook ) {
        if ( false === strpos( $hook, self::MENU_SLUG ) ) {
            return;
        }
        // "Google ile bağlan" dönüşünde YANLIŞ EKRAN görünmesin (aşağıdaki perde).
        add_action( 'admin_head', [ $this, 'print_connect_veil' ] );
        // ── `dashicons` BAĞIMLILIK OLARAK BEYAN EDİLDİ ────────────────────────────────
        // Arayüzümüz baştan sona `<span class="dashicons dashicons-…">` kullanıyor (kalkan,
        // grafik, klasör, bilgi simgeleri). Bugüne dek `dashicons` HİÇ enqueue edilmiyordu;
        // yönetim panelinde çekirdeğin onu zaten yüklemiş olmasına VARSAYIMLA güveniliyordu.
        // Varsayım çoğu kurulumda tutar ama garanti değildir: bir tema/eklenti `dashicons`u
        // dequeue edebilir, admin-bar kapalı olabilir ya da özel bir yönetim şeması onu
        // yüklemeyebilir. O durumda simgelerin yerinde BOŞ KUTULAR kalır — kullanıcı arayüzü
        // "bozuk" görür. Beyan etmek maliyetsiz ve varsayımı ortadan kaldırır.
        wp_enqueue_style(
            'yedekalma-admin',
            YEDEKALMA_PLUGIN_URL . 'admin/css/yedekalma-admin.css',
            [ 'dashicons' ],
            YEDEKALMA_VERSION
        );
        wp_enqueue_script(
            'yedekalma-admin',
            YEDEKALMA_PLUGIN_URL . 'admin/js/yedekalma-admin.js',
            [ 'jquery' ],
            YEDEKALMA_VERSION,
            true
        );
        $ya_admin_opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        $ya_no_account = empty( ( new Yedekalma_Auth() )->get_token() );
        $ya_reg_email = ! empty( $ya_admin_opt['notify_email'] ) ? $ya_admin_opt['notify_email'] : get_option( 'admin_email' );
        // "Google ile bağlan" için tek-kullanımlık state — dönüşte fragment'teki 'st' ile eşleşmeli.
        // Var olanı yeniden kullan (Google roundtrip'inde değişmesin); store'da tüketilince silinir.
        $ya_connect_state = get_transient( 'yedekalma_connect_state_' . get_current_user_id() );
        if ( ! $ya_connect_state ) {
            $ya_connect_state = wp_generate_password( 32, false, false );
            set_transient( 'yedekalma_connect_state_' . get_current_user_id(), $ya_connect_state, 30 * MINUTE_IN_SECONDS );
        }
        $ya_connect_base = ya_api_base( $ya_admin_opt );   // WP-606: sema kapisi TEK yerde
        // OTOMATİK SÜRDÜRME: devam eden bir manuel yedek varsa job_id'sini JS'e ver → sayfa
        // değiştirip geri dönünce (herhangi bir plugin sayfası) izleme kendiliğinden sürer.
        $ya_active_job = 0;
        $ya_aj = (int) get_option( 'yedekalma_active_job', 0 );
        if ( $ya_aj > 0 ) {
            $ya_ajobs = get_option( 'yedekalma_local_jobs', [] );
            if ( isset( $ya_ajobs[ $ya_aj ]['state'] ) && $ya_ajobs[ $ya_aj ]['state'] === 'inprogress' ) {
                $ya_active_job = $ya_aj;
            }
        }
        wp_localize_script( 'yedekalma-admin', 'YedekalmaAdmin', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'yedekalma_admin' ),
            'activeJob' => $ya_active_job, // devam eden manuel yedek (0 = yok)
            // Üyeliksiz (hesap token'ı yok) kullanıcıya, işlem BAŞARILI olunca bağlamsal
            // (rahatsız etmeyen) bir "ücretsiz hesapla zamanlama/bulut" teşviki gösterilir.
            'noAccount'   => $ya_no_account ? 1 : 0,
            'registerUrl' => 'https://yedekalma.com/login?view=register&email=' . rawurlencode( (string) $ya_reg_email ),
            // "Google ile bağlan" akışı — tarayıcı yedekalma.com'a gider (egress-engelli host'ta bile çalışır).
            'connect' => [
                'startUrl'  => $ya_connect_base . '/api/plugin/google-connect/start',
                'siteUrl'   => site_url(),
                'returnUrl' => admin_url( 'admin.php?page=yedekalma-pro' ),
                'state'     => $ya_connect_state,
                // D1 (2026-08-22): rıza metni SÜRÜMÜ ve adresleri buradan ÇEKİLİR, eklentiye
                // GÖMÜLMEZ. Sürüm `audit_log`'daki KVKK ispatının çekirdeğidir; eklentiye
                // gömseydik koşullar her değiştiğinde WP.org'a yeni sürüm çıkarmak
                // gerekirdi ve o sürüm yayılana kadar sahadaki kurulumlar YANLIŞ sürüm
                // raporlardı. Ayrıntı: backend `LegalController` docblock'u.
                'legalUrl'  => $ya_connect_base . '/api/public/legal',
            ],
            'i18n'    => [
                // D1: rıza metni alınamazsa gösterilir (fail-closed mesajı).
                'legalFail' => __( 'Sözleşme bilgileri şu an alınamadı, bu yüzden bağlantı başlatılamıyor.', 'yedekalma' ),
                'retry'     => __( 'Tekrar dene', 'yedekalma' ),
                /* translators: %s: adet */
                'lastN'     => __( 'son %s', 'yedekalma' ),
                'starting'  => __( 'Yedek başlatılıyor…', 'yedekalma' ),
                'inprogress'=> __( 'Yedek devam ediyor…', 'yedekalma' ),
                'completed' => __( 'Yedek tamamlandı!', 'yedekalma' ),
                'failed'    => __( 'Yedek başarısız.', 'yedekalma' ),
                'connecting'=> __( 'Bağlanıyor…', 'yedekalma' ),
                'connected' => __( 'Bağlantı kuruldu! Sayfa yenileniyor…', 'yedekalma' ),
                'connectNow'=> __( 'Site\'yi Şimdi Bağla', 'yedekalma' ),
                'cloudCtaBackup'  => __( 'Yedeğiniz alındı. Bulutunuza (Google Drive, S3, FTP…) otomatik & zamanlanmış yedekleme için yedekalma.com\'da ücretsiz hesap açabilirsiniz.', 'yedekalma' ),
                'cloudCtaRestore' => __( 'Geri yükleme tamamlandı. Düzenli, zamanlanmış bulut yedekleri için yedekalma.com\'da ücretsiz hesap açabilirsiniz.', 'yedekalma' ),
                'cloudCtaLink'    => __( 'Ücretsiz hesap oluştur →', 'yedekalma' ),

                // ═══ WP-956 (denetim 2026-08-26): YÖNETİM JS'İNİN GÖMÜLÜ TÜRKÇESİ ═══════
                // PHP tarafı beş dilde %100 çevriliyken yönetim JS'i çeviriye HİÇ bağlı
                // değildi: yedek ilerleme adımları, "Yedek başarısız.", "İptal ediliyor…"
                // ve geri yükleme sonuç kartı Türkçe GÖMÜLÜYDÜ. readme.txt WP.org'da beş
                // dil vaat ediyor; yabancı kullanıcı en kritik akışı okuyamıyordu.
                //
                // Dizeler BURAYA taşındı (JS'te değil) çünkü `make-plugin-pot.mjs` YALNIZ
                // PHP tarar — buraya yazılan her `__()` mevcut .pot/.po/.mo zincirine
                // KENDİLİĞİNDEN girer. `wp_set_script_translations()` yolu ayrıca
                // `wp i18n make-json` ile üretilen JSON katalogları isterdi ve o zincir
                // bu depoda YOK; dizeler katalogsuz kalıp yine Türkçe dönerdi.
                //
                // JS tarafı `yaT('anahtar','Türkçe')` ile okur: anahtar gelmezse Türkçe
                // metne düşer → gerileme riski YOK.
                'error'            => __( 'Hata', 'yedekalma' ),
                'errorShort'       => __( 'Hata.', 'yedekalma' ),
                'errorOccurred'    => __( 'Hata oluştu.', 'yedekalma' ),
                'genericError'     => __( 'Bir hata oluştu.', 'yedekalma' ),
                'requestError'     => __( 'İstek hatası.', 'yedekalma' ),
                'unknownError'     => __( 'Bilinmeyen Hata', 'yedekalma' ),
                /* translators: %1$s: HTTP durum kodu, %2$s: hata metni */
                'errorCode'        => __( 'Hata Kodu %1$s (%2$s)', 'yedekalma' ),
                'opFailed'         => __( 'İşlem başarısız oldu.', 'yedekalma' ),

                // Yedek ilerleme akışı (kullanıcının "dondu mu?" diye baktığı satırlar).
                /* translators: %1$s: saniye */
                'logStillRunning'  => __( 'sürüyor… %1$s sn', 'yedekalma' ),
                'stagePreparing'   => __( 'Hazırlanıyor — veritabanı ve dosya listesi çıkarılıyor…', 'yedekalma' ),
                'stageWriting'     => __( 'Arşiv diske yazılıyor… (dosya sayacı bu sırada durur)', 'yedekalma' ),
                'stageDb'          => __( 'Veritabanı arşive ekleniyor…', 'yedekalma' ),
                'stageChecksum'    => __( 'Bütünlük imzası (SHA-256) hesaplanıyor…', 'yedekalma' ),
                /* translators: %1$s: işlenen dosya sayısı, %2$s: toplam dosya sayısı */
                'packing'          => __( 'Paketleniyor: %1$s / %2$s dosya', 'yedekalma' ),
                /* translators: %1$s: kalan veri boyutu (ör. 1,2 GB) */
                'remaining'        => __( 'kalan %1$s', 'yedekalma' ),
                /* translators: %1$s: o an işlenen dosyanın boyutu */
                'nowFile'          => __( 'şu an: %1$s', 'yedekalma' ),
                'longRunning'      => __( 'Yedek uzun sürüyor — arka planda devam ediyor.', 'yedekalma' ),
                'cancelling'       => __( 'İptal ediliyor…', 'yedekalma' ),
                'cancelled'        => __( 'Yedekleme iptal edildi.', 'yedekalma' ),
                'hideDetails'      => __( 'Detayları gizle', 'yedekalma' ),
                'showDetails'      => __( 'Detayları göster', 'yedekalma' ),
                /* translators: %1$s: kullanılan GB, %2$s: sınır GB */
                'quota'            => __( 'Yedekleme Kotası: %1$s / %2$s GB', 'yedekalma' ),
                'uploadFailed'     => __( 'Yedek yükleme başarısız.', 'yedekalma' ),
                'redirecting'      => __( 'Yönlendiriliyor…', 'yedekalma' ),
                'saving'           => __( 'Kaydediliyor…', 'yedekalma' ),
                'saved'            => __( 'Başarıyla kaydedildi.', 'yedekalma' ),

                // Geri yükleme sonuç kartı.
                'restoreTitle'     => __( 'Yedeği Geri Yükle', 'yedekalma' ),
                'openingLocal'     => __( 'Yerel yedek dosyası açılıyor...', 'yedekalma' ),
                'restoreOk'        => __( 'Geri Yükleme Başarılı!', 'yedekalma' ),
                // RST-851: is TAMAMLANDI ama bir bolumu eksik kaldi. Ne yesil ne kirmizi.
                'restorePartial'   => __( 'Geri Yükleme Kısmen Tamamlandı', 'yedekalma' ),
                'restoreFail'      => __( 'Geri Yükleme Başarısız', 'yedekalma' ),
                'restoreFailedShort' => __( 'Geri yükleme başarısız.', 'yedekalma' ),

                // Toplu seçim / silme / özellik ekranı.
                /* translators: %1$s: seçilen yedek sayısı */
                'selectedBackups'  => __( '%1$s adet yedek seçildi', 'yedekalma' ),
                /* translators: %1$s: seçilen tehdit sayısı */
                'selectedThreats'  => __( '%1$s adet tehdit seçildi', 'yedekalma' ),
                'deleteError'      => __( 'Silme hatası.', 'yedekalma' ),
                'deleteFailed'     => __( 'Silme başarısız.', 'yedekalma' ),
                'saveSettings'     => __( 'Ayarları Kaydet', 'yedekalma' ),
                /* translators: %1$s: aktif özellik sayısı */
                'settingsUpdated'  => __( 'Ayarlar başarıyla güncellendi. (%1$s aktif özellik)', 'yedekalma' ),
                'activated'        => __( 'Aktifleştirildi!', 'yedekalma' ),
                /* translators: %1$s: HTTP durum kodu */
                'activateFailed'   => __( 'Aktifleştirme başarısız (HTTP %1$s).', 'yedekalma' ),

                // Tarama konsolu + hariç tutma gezgini.
                /* translators: %1$s: tespit edilen dosya sayısı */
                'scanDetected'     => __( '[Sistem] Toplam %1$s dosya tespit edildi. Tarama işlemi başlatılıyor...', 'yedekalma' ),
                'up'               => __( 'üst', 'yedekalma' ),
                'unsavedChanges'   => __( 'Kaydedilmemiş değişiklik var.', 'yedekalma' ),
                'allSaved'         => __( 'Tüm değişiklikler kayıtlı.', 'yedekalma' ),
                'excludedDone'     => __( 'hariç tutuldu', 'yedekalma' ),
                /* translators: %1$s: hariç tutulan yol */
                'excludedNotice'   => __( 'Hariç tutuldu: %1$s', 'yedekalma' ),
                'searchFailed'     => __( 'Arama başarısız.', 'yedekalma' ),

                // ── WP-956 (denetim 2026-08-26): JS'e GÖMÜLÜ KALAN DİZGELER ─────────────
                // Aşağıdakiler `admin/js/yedekalma-admin.js` içinde TÜRKÇE gömülüydü ve
                // hiçbir çeviri katalogunda görünmüyordu: yedek/geri yükleme akışı, bağlantı
                // kurma, içe aktarma, karantina onayları, IMAP/DB arama. `.pot` üreticisi
                // YALNIZ PHP tarar — dizge buraya taşınmadan çeviriye HİÇ girmiyordu.
                'allFilesRestored' => __( 'Tüm dosyalar geri yüklendi.', 'yedekalma' ),
                'allPermanentlyDeleted' => __( 'Tümü kalıcı silindi.', 'yedekalma' ),
                'allowedExtensions' => __( 'Lütfen sadece .zip, .sql veya .gz uzantılı yedek dosyası seçin.', 'yedekalma' ),
                'bulkDeleteTitle' => __( 'Toplu Dosya Silme Uyarısı', 'yedekalma' ),
                'calcFailed' => __( 'Hesaplanamadı.', 'yedekalma' ),
                'calculating' => __( 'Hesaplanıyor…', 'yedekalma' ),
                'checking' => __( 'Kontrol ediliyor…', 'yedekalma' ),
                'checksumMissingAlert' => __( 'Bu yedeğin sağlama (SHA-256) kaydı yok. Devam etmek için "Sağlama kaydı olmayan bu yedeği yine de geri yükle" kutusunu işaretleyin.', 'yedekalma' ),
                'chooseFileFirst' => __( 'Lütfen önce yüklenecek bir yedek dosyası seçin.', 'yedekalma' ),
                'connError' => __( 'Bağlantı hatası', 'yedekalma' ),
                'connErrorDot' => __( 'Bağlantı hatası.', 'yedekalma' ),
                'connErrorTitle' => __( 'Bağlantı Hatası', 'yedekalma' ),
                'connFailed' => __( 'Bağlantı başarısız.', 'yedekalma' ),
                'connOk' => __( 'Bağlantı başarılı ✓', 'yedekalma' ),
                'connectFailed' => __( 'Bağlantı kurulamadı.', 'yedekalma' ),
                'connectHandshake' => __( 'Site\'yi Bağla (Handshake)', 'yedekalma' ),
                'connectSaveFailed' => __( 'Bağlantı kaydedilemedi.', 'yedekalma' ),
                'connectSaveRetry' => __( 'Bağlantı kaydedilemedi, lütfen tekrar deneyin.', 'yedekalma' ),
                'coreFileProtected' => __( 'Bu dosya WordPress için kritiktir ve silinemez.', 'yedekalma' ),
                'dbFieldsRequired' => __( 'Sunucu, veritabanı adı ve kullanıcı gerekli.', 'yedekalma' ),
                'deleteAllConfirm' => __( 'Karantinadaki TÜM dosyalar KALICI olarak silinecek ve geri alınamayacak. Emin misiniz?', 'yedekalma' ),
                'deleteFailedServer' => __( 'Silme işlemi başarısız oldu (sunucu hatası).', 'yedekalma' ),
                'deleteFileConfirm' => __( 'Bu dosya kalıcı olarak silinecek ve geri alınamayacak. Emin misiniz?', 'yedekalma' ),
                'deleteServerError' => __( 'Sunucu hatası — silme başarısız.', 'yedekalma' ),
                'disableEncryptionConfirm' => __( 'Şifrelemeyi kapatmak istediğinize emin misiniz? Mevcut şifreli yedekleriniz yalnızca eski parola ile açılabilir.', 'yedekalma' ),
                'domainTrashedConfirm' => __( 'Bu domain daha önce çöp kutusuna atılmıştı. Geri getirip yeniden bağlayalım mı?', 'yedekalma' ),
                'enterPathFirst' => __( 'Lütfen önce sunucudaki yedek dosyasının yolunu veya bağlantısını girin.', 'yedekalma' ),
                'fetchingDownloadInfo' => __( 'Yedek indirme bilgileri alınıyor...', 'yedekalma' ),
                'fileDeleted' => __( 'Dosya başarıyla silindi.', 'yedekalma' ),
                'fileRestored' => __( 'Dosya geri yüklendi.', 'yedekalma' ),
                'filesDeleted' => __( 'Dosyalar başarıyla silindi.', 'yedekalma' ),
                'imapFieldsRequired' => __( 'Sunucu, kullanıcı ve parola gerekli.', 'yedekalma' ),
                'importOk' => __( 'Yedek başarıyla eklendi.', 'yedekalma' ),
                'importServerError' => __( 'Sunucu hatası — dosya içe aktarılamadı.', 'yedekalma' ),
                'noDbFound' => __( 'Veritabanı bulunamadı — bilgileri elle girin.', 'yedekalma' ),
                'noFileSelected' => __( 'Dosya seçilmedi', 'yedekalma' ),
                'noLeftovers' => __( 'Temizlenecek artık dosya yok.', 'yedekalma' ),
                'noMailboxFound' => __( 'Otomatik e-posta bulunamadı — bilgileri elle girin.', 'yedekalma' ),
                'opCancelled' => __( 'İşlem iptal edildi.', 'yedekalma' ),
                'opFailedShort' => __( 'İşlem başarısız.', 'yedekalma' ),
                'passwordMin8' => __( 'Parola en az 8 karakter olmalı.', 'yedekalma' ),
                'permanentlyDeleted' => __( 'Kalıcı olarak silindi.', 'yedekalma' ),
                'previousPeriodTitle' => __( 'Bu yedek önceki döneme ait', 'yedekalma' ),
                'removeDbConfirm' => __( 'Bu veritabanı kaldırılsın mı?', 'yedekalma' ),
                'removeMailboxConfirm' => __( 'Bu e-posta hesabı kaldırılsın mı?', 'yedekalma' ),
                'requestFailedServer' => __( 'İstek başarısız oldu (sunucu hatası).', 'yedekalma' ),
                'restart' => __( 'Yeniden Başlat', 'yedekalma' ),
                'restoreAllConfirm' => __( 'Karantinadaki TÜM dosyalar eski konumlarına geri yüklenecek. Devam edilsin mi?', 'yedekalma' ),
                'restoreAnyway' => __( 'Yine de geri yükle', 'yedekalma' ),
                'restoreApplying' => __( 'Geri yükleme uygulanıyor (tablolar ve dosyalar yazılıyor)...', 'yedekalma' ),
                'restoreDone' => __( 'Geri yükleme başarıyla tamamlandı!', 'yedekalma' ),
                'restoreDownloading' => __( 'Buluttan yedek dosyaları indiriliyor...', 'yedekalma' ),
                'restoreOkBody' => __( 'Siteniz başarıyla önceki haline geri yüklendi.', 'yedekalma' ),
                'restorePreparingLocal' => __( 'Yerel yedek içeriği hazırlanıyor...', 'yedekalma' ),
                'restoreServerError' => __( 'Sunucu hatası — geri yükleme başarısız.', 'yedekalma' ),
                'restoreUnknownError' => __( 'Geri yükleme sırasında bilinmeyen bir hata oluştu.', 'yedekalma' ),
                'scanDone' => __( 'Tarama tamamlandı.', 'yedekalma' ),
                'scanning' => __( 'Dosyalar taranıyor...', 'yedekalma' ),
                'searching' => __( 'Aranıyor…', 'yedekalma' ),
                'securityWarningTitle' => __( 'Önemli Güvenlik Uyarısı', 'yedekalma' ),
                'sent' => __( 'Gönderildi.', 'yedekalma' ),
                'testConnection' => __( 'Bağlantıyı Test Et', 'yedekalma' ),
                'testing' => __( 'Test ediliyor…', 'yedekalma' ),
                'timeoutError' => __( 'Zaman Aşımı (Timeout) - İstek sunucudan yanıt alamadan süresi doldu.', 'yedekalma' ),
                'uploadFailedServer' => __( 'Yükleme başarısız oldu (sunucu hatası veya dosya boyutu sınırı aşıldı).', 'yedekalma' ),
                'uploadOk' => __( 'Yedek başarıyla yüklendi.', 'yedekalma' ),
                'uploadingFile' => __( 'Dosya sunucuya yükleniyor, lütfen bekleyin...', 'yedekalma' ),
            ],
            'modal'   => [
                'title'     => __( 'Bağlantıyı Kes', 'yedekalma' ),
                'body'      => __( 'Bağlantıyı kesmek istediğinize emin misiniz? Bu işlem sonucunda:', 'yedekalma' ),
                'step1'     => __( 'Bu site ile Yedekalma.com arasındaki bağlantı sonlandırılacaktır.', 'yedekalma' ),
                'step2'     => __( 'Bu site için tanımlanmış olan otomatik yedekleme görevleri durdurulacaktır.', 'yedekalma' ),
                'step3'     => __( 'WordPress üzerindeki API Token silinecektir.', 'yedekalma' ),
                'note'      => __( '* Not: Yedekalma.com üzerinde daha önce almış olduğunuz yedekleriniz güvende kalır, silinmez.', 'yedekalma' ),
                'cancel'    => __( 'İptal', 'yedekalma' ),
                'confirm'   => __( 'Bağlantıyı Kes ve Sıfırla', 'yedekalma' ),
            ],
            'deleteModal' => [
                'title'          => __( 'Yedekleri Sil', 'yedekalma' ),
                'body'           => __( 'Seçilen yedekleri silmek istediğinize emin misiniz? Bu işlem sonucunda:', 'yedekalma' ),
                'localWarning'   => __( 'Seçilen yerel yedekler fiziksel olarak diskten silinecektir ve geri getirilemeyecektir.', 'yedekalma' ),
                'cloudWarning'   => __( 'Seçilen bulut/BYOS yedekleri için sadece panel kayıtları silinecektir; Google Drive, S3, FTP/SFTP vb. hesabınızdaki fiziksel dosyaya dokunulmayacaktır.', 'yedekalma' ),
                'cancel'         => __( 'İptal', 'yedekalma' ),
                'confirm'        => __( 'Seçilenleri Sil', 'yedekalma' ),
            ]
        ] );
    }

    /**
     * ═══ BAŞKA EKLENTİLERİN UYARILARI BİZİM AYAR EKRANIMIZDA GÖRÜNÜYORDU ═══
     *
     * WordPress `admin_notices` kancasını TÜM yönetim sayfalarında çalıştırır. Bu yüzden
     * temanın "şu eklenti pasif / güncelleme var" uyarısı (TGM) ya da başka bir eklentinin
     * "veri toplamamıza izin verir misiniz?" kutusu, Yedekalma ayar sayfasının EN ÜSTÜNDE
     * çıkıyordu. Kullanıcı bunları bizim mesajımız sanıp "bu ayarlar benimle ilgili değil,
     * neden geliyor?" diye soruyordu — haklı olarak: bir yedekleme ekranında okuduğu her
     * uyarının yedeğiyle ilgili olduğunu varsayar.
     *
     * ⚠ KAPSAM DAR TUTULDU — İKİ SINIR BİRDEN:
     *   1) YALNIZCA kendi ekranlarımızda çalışır (ekran kimliğinde MENU_SLUG aranır).
     *      Genel bir susturma, sitenin başka sayfalarındaki uyarıları da yutardı; başkasının
     *      arayüzünü bozmak bizim işimiz değil.
     *   2) WordPress ÇEKİRDEĞİNİN uyarıları KORUNUR. Çekirdek buradan güvenlik/güncelleme
     *      bilgisi de verebiliyor; onu susturmak kullanıcıyı gerçekten önemli bir şeyden
     *      mahrum bırakırdı. Yalnız ÜÇÜNCÜ TARAF kancaları düşürülür.
     *
     * `remove_all_actions()` bilinçli olarak KULLANILMADI: kendi uyarımızı da silerdi ve
     * `yedekalma.php`deki PHP sürüm uyarısı ANONİM bir closure olduğu için geri eklenemezdi.
     * Bunun yerine her kancanın hangi DOSYADAN geldiği yansımayla bulunup karar veriliyor —
     * yani ileride eklenen kendi uyarılarımız da kendiliğinden korunur, listeye eklemek
     * gerekmez.
     *
     * Hata olursa (yansıma bir callback'i çözemezse) HİÇBİR ŞEY yapılmaz: uyarıyı yanlışlıkla
     * silmektense göstermek yeğdir.
     */
    public function ya_sustur_yabanci_uyarilar() {
        if ( ! function_exists( 'get_current_screen' ) ) { return; }
        $screen = get_current_screen();
        if ( ! $screen || false === strpos( (string) $screen->id, self::MENU_SLUG ) ) { return; }

        $bizim  = defined( 'YEDEKALMA_PLUGIN_DIR' ) ? wp_normalize_path( YEDEKALMA_PLUGIN_DIR ) : '';
        $cekirdek = [ wp_normalize_path( ABSPATH . 'wp-admin' ), wp_normalize_path( ABSPATH . WPINC ) ];

        foreach ( [ 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ] as $kanca ) {
            if ( empty( $GLOBALS['wp_filter'][ $kanca ] ) ) { continue; }
            $hook = $GLOBALS['wp_filter'][ $kanca ];
            if ( ! isset( $hook->callbacks ) || ! is_array( $hook->callbacks ) ) { continue; }
            foreach ( $hook->callbacks as $oncelik => $kayitlar ) {
                foreach ( $kayitlar as $kimlik => $kayit ) {
                    $dosya = self::ya_callback_dosyasi( isset( $kayit['function'] ) ? $kayit['function'] : null );
                    if ( '' === $dosya ) { continue; }              // çözülemedi → DOKUNMA
                    if ( '' !== $bizim && 0 === strpos( $dosya, $bizim ) ) { continue; }   // bizim
                    $core = false;
                    foreach ( $cekirdek as $c ) { if ( 0 === strpos( $dosya, $c ) ) { $core = true; break; } }
                    if ( $core ) { continue; }                      // çekirdek → KORU
                    remove_action( $kanca, $kayit['function'], $oncelik );
                }
            }
        }
    }

    /** Bir kancanın tanımlandığı dosya (çözülemezse boş dize → dokunulmaz). */
    private static function ya_callback_dosyasi( $cb ) {
        if ( null === $cb ) { return ''; }
        try {
            if ( is_string( $cb ) && function_exists( $cb ) ) {
                $r = new \ReflectionFunction( $cb );
            } elseif ( $cb instanceof \Closure ) {
                $r = new \ReflectionFunction( $cb );
            } elseif ( is_array( $cb ) && count( $cb ) === 2 ) {
                $r = new \ReflectionMethod( is_object( $cb[0] ) ? get_class( $cb[0] ) : (string) $cb[0], (string) $cb[1] );
            } elseif ( is_object( $cb ) && method_exists( $cb, '__invoke' ) ) {
                $r = new \ReflectionMethod( get_class( $cb ), '__invoke' );
            } else {
                return '';
            }
            $f = $r->getFileName();
            return $f ? wp_normalize_path( $f ) : '';
        } catch ( \Throwable $e ) {
            return '';
        }
    }

    public function show_notices() {
        // "Google ile bağlan" başarı/başarısızlık bildirimi (sunucu-taraflı dönüşten sonra).
        if ( isset( $_GET['ya_connected'] ) && current_user_can( 'manage_options' ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>'
                . esc_html__( 'Yedekalma hesabınıza başarıyla bağlandı! 🎉', 'yedekalma' )
                . '</p></div>';
        }
        if ( isset( $_GET['ya_connect_failed'] ) && current_user_can( 'manage_options' ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>'
                . esc_html__( 'Bağlantı doğrulanamadı (oturum eskimiş olabilir). Lütfen "Google ile bağlan" ile tekrar deneyin.', 'yedekalma' )
                . '</p></div>';
        }
        // === WP-8402 (denetim 2026-11-14 ikinci): GMAIL SERTIFIKA HATASI KALICI UYARI ======
        // 1.68.13 Gmail'e validate-cert ile bağlanıyor (SEC-6102); CA deposu eksik hostta yedek
        // `imap_cert_failed` ile durur. Hata yalnız yedek kaydında kalırsa site sahibi görmez.
        // Damga 7 gün geçerli; bağlantı testi Gmail'de başarılı olunca silinir.
        $ya_cert_at = (int) get_option( 'yedekalma_imap_cert_failed_at', 0 );
        if ( $ya_cert_at > 0 && current_user_can( 'manage_options' ) ) {
            if ( time() - $ya_cert_at > 7 * DAY_IN_SECONDS ) {
                delete_option( 'yedekalma_imap_cert_failed_at' );
            } else {
                echo '<div class="notice notice-warning"><p>';
                echo wp_kses_post( sprintf(
                    /* translators: %s: date/time of the last failure */
                    __( '<strong>Yedekalma: Gmail e-posta yedeği sertifika doğrulamasında düşüyor</strong> (son: %s). Parolanız hatalı değil; bu sunucuda güncel kök sertifika (CA) deposu eksik. Barındırma sağlayıcınızdan sistem CA paketini (ca-certificates) güncellemesini isteyin. Sorun giderilene kadar bu hesapların e-postası yedeklenmez.', 'yedekalma' ),
                    esc_html( wp_date( 'Y-m-d H:i', $ya_cert_at ) )
                ) );
                echo '</p></div>';
            }
        }
        // === WP-820: SIFRELEME ANAHTARI KAYIP - SESSIZ KALMA ==========================
        // get_secret() cozemedigi sirri artik ezmiyor (fail-closed). O durumda panelin
        // siteye attigi her cagri 403 doner ve ESKIDEN site tarafinda hicbir sey
        // gorunmezdi: domain sessizce yedeklenmez hale geliyordu. Uyari o sessizligi
        // kapatir; dugme ise fail-closed'in cikissiz olmamasini saglar.
        if ( current_user_can( 'manage_options' ) && get_option( 'yedekalma_secret_undecryptable_at' ) ) {
            if ( isset( $_GET['ya_reset_secret'] )
                 && check_admin_referer( 'ya_reset_secret' )
                 && class_exists( 'Yedekalma_Rest_Bridge' ) ) {
                Yedekalma_Rest_Bridge::reset_secret();
                echo '<div class="notice notice-success is-dismissible"><p>'
                    . esc_html__( 'Baglanti anahtari sifirlandi. Simdi eklentiyi Yedekalma panelinize YENIDEN BAGLAYIN; aksi halde yedekleme calismaz.', 'yedekalma' )
                    . '</p></div>';
            } else {
                $ya_reset_url = wp_nonce_url(
                    add_query_arg( 'ya_reset_secret', '1', admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
                    'ya_reset_secret'
                );
                echo '<div class="notice notice-error"><p>';
                echo wp_kses_post( sprintf(
                    /* translators: %s: reset url */
                    __( '<strong>Yedekalma: baglanti anahtari cozulemiyor.</strong> Site tasinmis ya da WordPress guvenlik anahtarlari (AUTH_KEY) degismis olabilir. Bu durumda panelin siteye attigi her istek reddedilir ve <strong>yedekleme calismaz</strong>. Sirri kendiliginden degistirmiyoruz — bu, panelle baglantiyi sessizce koparirdi. <a href="%s">Baglanti anahtarini sifirla</a> ve ardindan eklentiyi panele yeniden baglayin.', 'yedekalma' ),
                    esc_url( $ya_reset_url )
                ) );
                echo '</p></div>';
            }
        }
        // ═══ QA-960 (denetim 2026-08-26): FALLBACK ŞİFRELEME ANAHTARI OKUNAMADI ═══════
        // `AUTH_KEY` tanımsız kurulumlarda sırları çözen anahtar `uploads/.yedekalma/fbk.php`
        // dosyasındadır ve gövdesi `wp-config.php` sabitlerinden türeyen bir maskeyle
        // XOR'lanır. O sabitlerden biri değişirse (DB parolası rotasyonu, site taşıma,
        // tuz yenileme) dosya çözülemez. ESKİDEN bu durum SESSİZDİ ve eklenti dosyanın
        // üzerine yeni bir anahtar yazıp eskisini geri dönüşsüz yok ediyordu.
        // Artık dosya `fbk-onceki.php` olarak saklanıyor ve durum burada GÖRÜNÜR oluyor —
        // operatör `wp-config.php`taki eski değeri geri koyarsa anahtar kurtarılabilir.
        $ya_fbk = get_option( 'yedekalma_fbk_okunamadi' );
        if ( current_user_can( 'manage_options' ) && is_array( $ya_fbk ) && ! empty( $ya_fbk['at'] ) ) {
            echo '<div class="notice notice-warning"><p>';
            echo wp_kses_post( sprintf(
                /* translators: %1$s: tarih (UTC), %2$s: teknik sebep */
                __( '<strong>Yedekalma: yerel şifreleme anahtarı okunamadı (%1$s UTC).</strong> Bu genellikle <code>wp-config.php</code> içindeki güvenlik anahtarlarının değişmesinden ya da sitenin taşınmasından olur. Anahtar dosyası <strong>silinmedi</strong>; kopyası <code>uploads/.yedekalma/fbk-onceki.php</code> olarak duruyor. Eski <code>wp-config.php</code> değerlerini geri koyabilirseniz anahtar kurtarılabilir. Aksi hâlde depolama hedefi parolalarını ve panel bağlantısını yeniden girmeniz gerekir. Teknik ayrıntı: %2$s', 'yedekalma' ),
                esc_html( (string) $ya_fbk['at'] ),
                esc_html( isset( $ya_fbk['sebep'] ) ? (string) $ya_fbk['sebep'] : '' )
            ) );
            echo '</p></div>';
        }
        Yedekalma_Auth::openssl_uyarisi_bas();   // WP-010: ext-openssl yok → sırlar yazılmıyor; SESSİZ kalma
        if ( get_transient( 'yedekalma_just_activated' ) ) {
            delete_transient( 'yedekalma_just_activated' );
            $url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo wp_kses_post( sprintf(
                /* translators: %s: settings url */
                __( '<strong>Yedekalma etkinleştirildi! 🎉</strong> Başlamak için <a href="%s">kontrol paneline gidin</a> ve Yedekalma hesabınızla bağlanın.', 'yedekalma' ),
                esc_url( $url )
            ) );
            echo '</p></div>';
        }
    }

    /**
     * Yerel mod aktif mi? WP.org uyumu (Kılavuz 5): hesap ZORUNLU değildir.
     * Token yoksa DAİMA yerel mod (tüm yedekleme özellikleri — DB dump, dosya arşivi,
     * yerel/FTP/SFTP hedef — hesapsız TAM çalışır). Token varsa bulut modu (kullanıcı
     * açıkça local_mode seçmediyse). Yedekalma hesabı yalnızca opsiyonel bulut/merkezi
     * yönetim içindir; hiçbir yerleşik özellik hesaba/lisansa kilitlenmez.
     */
    private function ya_is_local() {
        $opt   = get_option( YEDEKALMA_OPTION_KEY, [] );
        $token = ( new Yedekalma_Auth() )->get_token();
        return empty( $token ) || ! empty( $opt['local_mode'] );
    }

    // ─────────────────────────────────────────────────────────────
    // SAYFA RENDER
    // ─────────────────────────────────────────────────────────────

    /**
     * YEREL + DİSKTE BULUNAN YEDEK SATIRLARI (1.59.4, 2026-08-22).
     *
     * `render_backups` (Yedekler sayfası) bunu HER ZAMAN yapar — yerel mod, bulut modu
     * fark etmez. `render_dashboard` ise yapmıyordu, ve iki sayfa aynı anda BİRBİRİNE
     * ZIT şey söylüyordu: Yedekler'de üç başarılı yedek, Kontrol Paneli'nde
     * "Henüz yedek alınmamış".
     *
     * Ortak yer olmadığı için ayrıştılar. Artık tek yer.
     *
     * ⚠ KALICI YAZMA YOK (`update_option` çağrılmaz). Kayda geçirme işi Yedekler
     * sayfasının ve onun silme/etiket düzeltme akışının; açılış sayfasından sessizce
     * seçenek yazmak o akışların beklemediği bir yan etki olurdu. Buradaki amaç yalnız
     * DOĞRUYU GÖSTERMEK.
     *
     * @return array Yedek satırları (sıralanmamış).
     */
    private function ya_yerel_ve_disk_yedekleri() {
        $satirlar = get_option( 'yedekalma_local_backups', [] );
        if ( ! is_array( $satirlar ) ) { $satirlar = []; }

        $disk = $this->ya_discover_disk_backups( $satirlar );
        if ( ! empty( $disk ) && is_array( $disk ) ) {
            $satirlar = array_merge( $satirlar, $disk );
        }
        return $satirlar;
    }

    /**
     * Satırları tarihe göre (yeniden eskiye) sıralar, TEKRARLARI ATAR ve ilk N'i döner.
     *
     * ⚠ TEKRAR AYIKLAMA ŞART: bulut modunda liste iki kaynaktan gelir — panelin API'si ve
     * yerel disk. Panel üzerinden alınmış bir yedek İKİSİNDE DE bulunur; ayıklamazsak
     * müşteri aynı yedeği iki kez görür ve "iki kez mi yedek alınmış?" diye haklı olarak
     * şüphelenir.
     *
     * Anahtar `filename` — iki kaynağın PAYLAŞTIĞI tek güvenilir alan. `id` işe yaramaz:
     * disk taraması sanal id olarak `filemtime` kullanır, panelin id'si ise veritabanı
     * anahtarıdır; aynı dosya için ikisi ASLA eşleşmez.
     */
    private function ya_yedekleri_sirala( $satirlar, $adet = 10 ) {
        $gorulen = [];
        $temiz   = [];
        foreach ( (array) $satirlar as $s ) {
            if ( ! is_array( $s ) ) { continue; }
            $ad = self::ya_yedek_anahtari( $s );
            if ( '' !== $ad ) {
                if ( isset( $gorulen[ $ad ] ) ) { continue; }
                $gorulen[ $ad ] = true;
            }
            $temiz[] = $s;
        }

        usort( $temiz, [ __CLASS__, 'ya_yedek_karsilastir' ] );

        // WP-823: `$adet <= 0` → TAMAMI. Yedekler sayfası tüm listeyi gösterir; ona ayrı
        // bir sıralama/tekilleştirme kopyası yazmak, iki ekranın yeniden ayrışması demekti.
        return ( (int) $adet > 0 ) ? array_slice( $temiz, 0, (int) $adet ) : $temiz;
    }

    /**
     * BİR YEDEK SATIRININ TEKİLLEŞTİRME ANAHTARI — İKİ EKRAN İÇİN TEK KURAL (WP-823).
     *
     * ══ NEDEN VAR (denetim 2026-08-22) ═══════════════════════════════════════════════
     * `bf64c157` iki ekranı "tek kaynakta" birleştirdi ama KAYNAK birleşti, KURAL
     * birleşmedi: Yedekler sayfası `checksum → filename` sırasını kullanıyordu, Kontrol
     * Paneli ise YALNIZ `filename`. Commit gövdesindeki gerekçe —
     *     "filename iki kaynağın PAYLAŞTIĞI tek güvenilir alan"
     * — YANLIŞTI: `PluginBackupAccess:127-131` bulut satırlarında dosya adını UYDURUYOR
     * (gerçek `file_path` `gdrive://<id>` ya da imzalı bir URL'dir) ve o kodun kendi yorumu
     * "eklenti checksum ile eler" diyor. Yani iki taraf birbirine atıfta bulunuyor, ikisi
     * de ötekinin yaptığını varsayıyordu.
     *
     * BUGÜN ZARARSIZ: backend `agent_link`/`local` sağlayıcılarını Kontrol Paneli'nin
     * çektiği listeden çıkarıyor, yani uydurma adlı satır oraya hiç gelmiyor. Ama bu bir
     * TESADÜFTÜR — backend'in filtresi değişirse Kontrol Paneli aynı yedeği İKİ KEZ
     * gösterir ve müşteri "iki kez mi yedek alınmış?" diye haklı olarak şüphelenir.
     *
     * SIRA BİLİNÇLİ — ÖNCE CHECKSUM: içerik kimliği dosya adından güçlüdür. Aynı arşiv
     * iki kaynakta farklı adlarla durabilir; farklı arşivler ise aynı adı taşıyabilir
     * (klasör tarama + panel kaydı). Checksum yoksa ada düşülür; o da yoksa satır
     * TEKİLLEŞTİRİLMEZ (anahtarsız satırı elemek, bilgiyi kaybetmek olurdu).
     *
     * @param array $s Yedek satırı.
     * @return string Boş dize = anahtar yok (elenmez).
     */
    /**
     * BENZERSİZ (ve INT KALAN) yedek satırı kimliği — WP-826.
     *
     * Kimlik `(int)$b['id'] === $id` ile aranıyor, yani DİZE olamaz: `uniqid()` ya da
     * `time()."-".rand()` biçimi ilk `-` işaretinde kırpılır ve "benzersiz görünen ama
     * aramada yine çakışan" bir kimlik üretirdi. Milisaniye de olmaz: 32-bit PHP'de
     * `(int)` taşar.
     *
     * Bu yüzden çakışma ARAYARAK çözülüyor: kullanımdaki bir kimlik varsa bir sonrakine
     * geçilir. Sıralanabilirlik korunur (kimlik hâlâ bir zaman damgasıdır).
     *
     * @param array $mevcut Mevcut yedek satırları.
     * @return int
     */
    private static function ya_benzersiz_yedek_kimligi( $mevcut ) {
        $kullanilan = [];
        foreach ( (array) $mevcut as $b ) {
            if ( is_array( $b ) && isset( $b['id'] ) ) { $kullanilan[ (int) $b['id'] ] = true; }
        }
        $id = time();
        while ( isset( $kullanilan[ $id ] ) ) { $id++; }
        return $id;
    }

    private static function ya_yedek_anahtari( $s ) {
        $k = isset( $s['checksum_sha256'] ) ? trim( (string) $s['checksum_sha256'] ) : '';
        if ( '' !== $k ) { return $k; }
        return isset( $s['filename'] ) ? (string) $s['filename'] : '';
    }

    /**
     * İKİ YEDEK SATIRINI TARİHE GÖRE KARŞILAŞTIR (yeniden eskiye) — TEK KURAL (WP-823).
     *
     * İki ekran farklı karşılaştırıcı kullanıyordu: Kontrol Paneli yalnız `completed_at`
     * okuyordu, Yedekler sayfası `completed_at` yoksa (ya da `'-'` ise) `started_at`e
     * düşüyordu. Sonuç: HENÜZ TAMAMLANMAMIŞ bir yedek Kontrol Paneli'nde `0` zaman damgası
     * alıp listenin SONUNA düşüyordu — oysa o, en yeni koşudur ve kullanıcının ilk görmek
     * istediği satırdır.
     *
     * `'-'` kontrolü şart: bu depoda tamamlanmamış satırlar `completed_at` alanına tire
     * yazıyor ve `strtotime('-')` `false` döner → `0`.
     */
    private static function ya_yedek_karsilastir( $a, $b ) {
        $tarihA = ( ! empty( $a['completed_at'] ) && '-' !== $a['completed_at'] ) ? $a['completed_at'] : ( isset( $a['started_at'] ) ? $a['started_at'] : '' );
        $tarihB = ( ! empty( $b['completed_at'] ) && '-' !== $b['completed_at'] ) ? $b['completed_at'] : ( isset( $b['started_at'] ) ? $b['started_at'] : '' );
        $zamanA = ! empty( $tarihA ) ? (int) strtotime( (string) $tarihA ) : 0;
        $zamanB = ! empty( $tarihB ) ? (int) strtotime( (string) $tarihB ) : 0;
        return $zamanB - $zamanA;
    }

    /**
     * Bu yedek, GEÇERLİ bağlantı döneminden ÖNCE mi alındı? (1.59.6, 2026-08-22)
     *
     * "Önceki dönem" = site başka bir Yedekalma hesabına bağlıyken. O arşivler önceki
     * sahibin veritabanını taşır (müşteri kayıtları, e-posta adresleri, parola özetleri).
     * Yeni sahip bunların KENDİSİNE ait olmadığını bilmeli; biz de ona aitmiş gibi
     * sunmamalıyız.
     *
     * ⚠ FAIL-SAFE: dönem damgası yoksa (0) ya da yedeğin tarihi okunamıyorsa DAİMA `false`.
     * Bilmediğimiz bir sınırı varmış gibi göstermek, kişinin KENDİ yedeğini "başkasının"
     * diye etiketlemek olurdu — bu, hiç etiketlememekten daha zararlıdır: müşteri kendi
     * yedeğini silmeye ya da geri yüklememeye ikna edilir.
     *
     * @param array $b Yedek satırı.
     * @return bool
     */
    private function ya_onceki_donem_mi( $b ) {
        static $era = null;
        if ( null === $era ) { $era = (int) ( new Yedekalma_Auth() )->era_started_at(); }
        if ( $era <= 0 ) { return false; }

        $ts = 0;
        if ( ! empty( $b['completed_at'] ) ) { $ts = (int) strtotime( (string) $b['completed_at'] ); }
        if ( $ts <= 0 && ! empty( $b['started_at'] ) ) { $ts = (int) strtotime( (string) $b['started_at'] ); }
        if ( $ts <= 0 ) { return false; }

        // Sınırda 5 dakikalık pay: bağlantı kurulurken tetiklenen bir yedeğin saat farkı
        // yüzünden "önceki döneme ait" damgalanmasını engeller.
        return $ts < ( $era - 300 );
    }

    public function render_dashboard() {
        $auth = new Yedekalma_Auth();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $is_local = $this->ya_is_local();

        // Üyelik yok ekranı
        if ( ! $auth->has_token() && ! $is_local ) {
            include YEDEKALMA_PLUGIN_DIR . 'admin/views/no-account.php';
            return;
        }

        if ( $is_local && ! $auth->has_token() ) {
            $status = [
                'ok' => true,
                'user' => [
                    'name' => __( 'Yerel Kullanıcı', 'yedekalma' ),
                    'email' => '',
                ],
                'quota' => [ 'used_bytes' => 0, 'total_bytes' => 0, 'used_pct' => 0 ],
                'subscription' => [ 'active_domains' => 0, 'trial_domains' => 0 ],
                'bandwidth' => null,
                'is_local_only' => true
            ];
            $error_message = '';
            
            // Yerel + diskte bulunan yedekler — Yedekler sayfasıyla AYNI kaynak.
            $recent = $this->ya_yedekleri_sirala( $this->ya_yerel_ve_disk_yedekleri(), 10 );
        } else {
            // Token var ama henüz handshake yapılmamış
            if ( ! $auth->has_connection() ) {
                include YEDEKALMA_PLUGIN_DIR . 'admin/views/onboarding-step-2.php';
                return;
            }

            // Hesap durumunu çek — 15 dk cache kullan (her açılışta CANLI çağrı YAPMA).
            // ÖNCEDEN: clear_status_cache() her açılışta cache'i siliyordu → her sayfa yüklemesinde
            // 30 sn'lik senkron API çağrısı; egress-engelli/yavaş hostta sayfa 30 sn donuyordu.
            $status = $auth->get_status_cache();
            if ( false === $status ) {
                // Yakın zamanda ulaşılamadıysa TEKRAR DENEME (her açılışta bekletme) — kozmetik.
                if ( get_transient( 'yedekalma_status_probe_cooldown' ) ) {
                    $status = null;
                } else {
                    $client = new Yedekalma_Api_Client( $auth );
                    $info   = Yedekalma_Domain_Detector::get_site_info();
                    // Kısa timeout (8 sn) — bloklanan çıkışta sayfayı 30 sn bekletme.
                    $r = $client->post( '/api/plugin/verify', [
                        'site_url'       => $info['site_url'],
                        'plugin_version' => $info['plugin_version'],
                        'cms_version'    => $info['cms_version'],
                        'php_version'    => $info['php_version'],
                        'locale'         => $info['locale'],
                    ], [ 'timeout' => 8 ] );
                    $status = isset( $r['body']['data'] ) ? $r['body']['data'] : null;
                    if ( is_array( $status ) ) {
                        $auth->set_status_cache( $status );
                    } else {
                        // Ulaşılamadı → 3 dk boyunca yeniden deneme; sayfa kozmetik "canlı durum
                        // çekilemedi" ile hızlı gelsin.
                        set_transient( 'yedekalma_status_probe_cooldown', 1, 3 * MINUTE_IN_SECONDS );
                    }
                }
            }

            $error_message = '';
            $conn_status_unreachable = false; // bağlantı KAYITLI ama canlı durum çekilemedi (kozmetik)
            if ( ! is_array( $status ) || empty( $status['ok'] ) ) {
                if ( is_array( $status ) ) {
                    // Sunucuya ulaşıldı ama hesap/durum sorunu (askı, kota vb.) → gerçek uyarı.
                    $error_message = $status['message'] ?? __( 'Hesap doğrulanamadı.', 'yedekalma' );
                } else {
                    // Sunucuya HİÇ ulaşılamadı (genelde hosting outbound engeli). Bağlantı kayıtlı,
                    // yalnız canlı durum göstergesi tazelenemedi → SAKİN "Bağlı ✓" bilgisi göster.
                    $conn_status_unreachable = true;
                    $reason = '';
                    if ( isset( $r['error'] ) && $r['error'] !== '' ) { $reason = (string) $r['error']; }
                    elseif ( isset( $r['code'] ) && (int) $r['code'] > 0 ) { $reason = 'HTTP ' . (int) $r['code']; }
                    $error_message = __( 'Bağlı ✓ — Yedekalma hesabınıza bağlısınız; yalnızca canlı durum (kota/abonelik) göstergesi şu an tazelenemedi. Bu genellikle sitenizin sunucusunun yedekalma.com\'a giden (outbound) bağlantısını kısıtlamasından olur ve yedekleme/bağlantıyı etkilemez.', 'yedekalma' );
                    if ( $reason !== '' ) { $error_message .= ' [' . $reason . ']'; }
                }
            }

            // Son yedekler — YALNIZCA canlı durum çekilebildiyse dene. Aksi halde (egress/
            // ulaşılamıyor) İKİNCİ bir 30 sn'lik hang olur; sayfayı bekletmemek için atla.
            $recent = [];
            if ( is_array( $status ) ) {
                $client = new Yedekalma_Api_Client( $auth );
                $trigger = new Yedekalma_Backup_Trigger( $client, Yedekalma_Domain_Detector::normalize_url( site_url() ) );
                $recent = $trigger->list_recent( 10, [ 'timeout' => 8 ] );
            }

            // ── ASIL ARIZA BURADAYDI (1.59.4, 2026-08-22) ────────────────────────────────
            // Bulut modunda Kontrol Paneli SADECE panelin API'sine soruyordu; sitenin KENDİ
            // diskindeki yedekleri hiç görmüyordu. Yedekler sayfası ise (`render_backups`)
            // moda BAKMADAN daima diski de tarar.
            //
            // Sonuç, operatörün ekran görüntülerinde göründüğü gibi: Yedekler sayfası üç
            // başarılı yedek listelerken Kontrol Paneli aynı anda "Henüz yedek alınmamış"
            // diyordu. Bir yedekleme ürününde bu, söylenebilecek en kötü yanlış cümlelerden
            // biridir — kullanıcı korumasız olduğunu sanır.
            //
            // Panelin bilmediği yedekler NORMALDİR: kayıt yazılamadan tamamlanmış koşular,
            // panel bağlanmadan ÖNCE alınmış yedekler, ya da bağlantı kesikken alınanlar.
            // Dosya diskte durur ve GERÇEKTEN geri yüklenebilir; göstermemek onu yok saymaktır.
            $recent = array_merge( (array) $recent, $this->ya_yerel_ve_disk_yedekleri() );
            $recent = $this->ya_yedekleri_sirala( $recent, 10 );
        }
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public function render_settings() {
        $auth = new Yedekalma_Auth();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $server_url = ya_api_base( $opt );   // WP-606: gorunumde de sema kapisindan gecmis taban
        $has_token  = $auth->has_token();
        $info       = Yedekalma_Domain_Detector::get_site_info();
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/settings.php';
    }

    // ══ DEAD-607 (denetim 2026-08-29): ÖKSÜZ "Yedekleme Ayarları" EKRANI KALDIRILDI ══════
    // `render_features()` (50 satır) + `admin/views/features.php` (302) +
    // `admin/views/local-features.php` (234) `sil/dead-607-wp-oksuz-yedekleme-ayarlari-2026-08-29/`
    // altına TAŞINDI. Kod kendini zaten beyan ediyordu (yukarıda `:160`): *"'Yedekleme
    // Ayarları' menüsü KALDIRILDI… render_features/features.php orphan bırakıldı (silinmedi)"*.
    // `render_features()` DIŞINDA o iki görünümü include eden başka yer yoktu → ekran
    // ERİŞİLEMEZDİ, ama WP.org üzerinden dağıtılan HER kuruluma ~590 satır PHP ve ölü jQuery
    // handler'ı gidiyordu. Geri getirmek isteyen: menü kaydı da (`add_submenu_page`) gerekir.
    // ⚠ GÜNCELLEME — DEAD-622 (aynı denetim): DEAD-607'nin bilerek bıraktığı
    // `wp_ajax_yedekalma_features_save` ucu ve hiç çağıranı olmayan ikizi
    // `wp_ajax_yedekalma_features_get` de KALDIRILDI. Gerekçe/ölçüm: `add_action` listesindeki
    // DEAD-622 mezar taşı + `sil/dead-622-wp-oksuz-features-ajax-uclari-2026-08-29/README.md`.

    public function render_backups() {
        $auth = new Yedekalma_Auth();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $is_local = $this->ya_is_local();

        if ( ! $auth->has_token() && ! $is_local ) {
            include YEDEKALMA_PLUGIN_DIR . 'admin/views/no-account.php';
            return;
        }

        $local_backups = get_option( 'yedekalma_local_backups', [] );
        if ( ! is_array( $local_backups ) ) {
            $local_backups = [];
        }

        // DİSK TARAMASI: yedek dosyası diskte var ama WP kaydında yoksa (kayıt yazılamadı,
        // seçenek sıfırlandı, eklenti yeniden kuruldu, ya da yedek PANEL üzerinden alındı)
        // yine de listelenir + kalıcı kaydedilir → görülebilir/indirilebilir/geri yüklenebilir.
        $ya_found = $this->ya_discover_disk_backups( $local_backups );
        if ( ! empty( $ya_found ) ) {
            $local_backups = array_merge( $local_backups, $ya_found );
            update_option( 'yedekalma_local_backups', $local_backups, false );
        }

        // GERİYE DÖNÜK ETİKET DÜZELTMESİ: 1.40.2 kaynağı bulunduğu KÖKE göre işaretliyordu.
        // Panelin domain-içi depolaması eklentinin uploads klasörünü hedef gösterebildiğinden
        // panel yedekleri "WP eklentisi" damgası almıştı. Yerleşim panel şemasındaysa düzelt.
        $ya_fixed = false;
        foreach ( $local_backups as $li => $lb ) {
            if ( empty( $lb['abs_path'] ) || 'plugin' !== ( $lb['ya_source'] ?? '' ) ) { continue; }
            $p = strtolower( str_replace( '\\', '/', (string) $lb['abs_path'] ) );
            if ( preg_match( '#/(tam|dosya|veritabani|eposta)/#', $p ) ) {
                $local_backups[ $li ]['ya_source'] = 'panel';
                $ya_fixed = true;
            }
        }
        if ( $ya_fixed ) { update_option( 'yedekalma_local_backups', $local_backups, false ); }

        if ( $is_local && ! $auth->has_token() ) {
            $backups = $local_backups;
        } else {
            $client = new Yedekalma_Api_Client( $auth );
            $trigger = new Yedekalma_Backup_Trigger( $client, Yedekalma_Domain_Detector::normalize_url( site_url() ) );
            // Kısa timeout (8sn) + global "ulaşılamaz" cooldown → egress-engelli hostta sayfa donmaz.
            // Bulut listesi çekilemese bile YEREL yedekler her zaman gösterilir.
            $cloud_backups = $trigger->list_recent( 50, [ 'timeout' => 8 ] );
            if ( ! is_array( $cloud_backups ) ) {
                $cloud_backups = [];
            }
            // Panelden gelen kayıtlar DAİMA "yedekalma.com üzerinden alınmış" + panelde kayıtlı.
            foreach ( $cloud_backups as $ci => $cb ) {
                $cloud_backups[ $ci ]['ya_source']     = 'panel';
                $cloud_backups[ $ci ]['ya_registered'] = 1;
            }
            // TEKİLLEŞTİRME: aynı yedek hem panel listesinde hem diskte bulunabilir
            // (domain-içi 'agent_link' hedefi). Anahtar ÖNCE checksum'dır: bulut kayıtlarında
            // gerçek dosya adı yoktur (file_path 'gdrive://<id>' veya imzalı URL) → ada göre
            // eşleştirme çalışmaz. Checksum yoksa dosya adına düşülür.
            //
            // ÖNCELİK: YEREL kayıt önce gelir — diskte duran satır indirilebilir de
            // (bulut satırında yalnız geri yükleme vardır), yani daha zengindir.
            // WP-823: tekilleştirme ve sıralama artık ORTAK `ya_yedekleri_sirala()`da.
            // Buradaki kopya `checksum → filename` sırasını kullanıyordu, Kontrol Paneli
            // ise yalnız `filename` — aynı işi iki farklı kuralla yapan iki ekran.
            $backups = array_merge( $local_backups, $cloud_backups );
        }

        // `$adet = 0` → TAMAMI (Yedekler sayfası listeyi kırpmaz).
        $backups = $this->ya_yedekleri_sirala( $backups, 0 );

        // Görünümde "hangi klasörler tarandı" bilgisi gösterilir (kullanıcı klasör adını bilir;
        // beklediği yedek listede yoksa yanlış yere mi baktığımızı hemen görebilsin).
        $scan_roots = $this->ya_backup_scan_roots();

        include YEDEKALMA_PLUGIN_DIR . 'admin/views/backups.php';
    }

    /**
     * Bir yedek kaydının diskteki gerçek yolunu çözer.
     *
     * Eskiden yol DAİMA "uploads/<yedek-klasörü>/<filename>" varsayılıyordu. Disk taraması
     * artık PANEL modülünün klasöründeki arşivleri de listelediği için kayıtta mutlak yol
     * (abs_path) olabilir. GÜVENLİK: abs_path serbestçe okunmaz — yalnızca tarama KÖKLERİNİN
     * altındaysa kabul edilir (path traversal ile rastgele dosya indirilemesin).
     *
     * @param array $rec Yedek kaydı.
     * @return string Mutlak yol veya '' (çözülemedi/izinsiz).
     */
    private function ya_resolve_backup_path( $rec ) {
        if ( ! empty( $rec['abs_path'] ) ) {
            $rp = @realpath( (string) $rec['abs_path'] );
            if ( $rp ) {
                foreach ( $this->ya_backup_scan_roots() as $root ) {
                    if ( 0 === strpos( $rp, $root['path'] . DIRECTORY_SEPARATOR ) ) { return $rp; }
                }
                return ''; // yol VAR ama izinli köklerin DIŞINDA → gerçek güvenlik reddi
            }
            // SEC-013 GERİLEMESİ (2026-08-20): kayıtlı yol artık çözülemiyor. Bu bir güvenlik
            // ihlali DEĞİL, çoğu kez KLASÖR YENİDEN ADLANDIRMASIDIR: yedek klasörü
            // 'yedekalma-backups' → 'YedekAlmaBackup-wp-<rastgele>' taşındığında, diskte
            // TARANARAK bulunmuş ve option'a KALICI yazılmış satırların abs_path'i bayatlar.
            // Burada '' dönmek o satırların indirme / geri yükleme / silme yollarını kalıcı
            // olarak kapatıyordu (yeniden keşif de kurtarmaz: $haveName bayat filename'i
            // zaten "biliniyor" sayar) → müşteri yedeğine erişemez hâle geliyordu.
            // Bu yüzden aşağıdaki filename dalına DÜŞÜLÜR; o dal basename() + ya_backups_dir()
            // ile sınırlı olduğundan traversal koruması aynen korunur ve tüm çağıranlar
            // sonucu file_exists() ile denetler (var olmayan yol zararsızdır).
        }
        if ( empty( $rec['filename'] ) ) { return ''; }
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): arşiv doğru klasöre
        // yazılıp BAŞKA klasörde arandığı için indirme/geri yükleme "dosya yok" diyordu.
        $dir = $this->ya_backups_dir();
        // WP-512: `basename()` — `filename` alanı option'dan gelir; '..' içerirse tabanın
        // dışına çıkardı. Üç satır yukarıdaki dal realpath + kapsama kontrolü yapıyor, bu dal
        // yapmıyordu. Bugün sömürülemez (yönetici gerekir), kalıcı tuzak.
        return '' === $dir ? '' : $dir . '/' . basename( (string) $rec['filename'] );
    }

    /**
     * Diskteki yedek arşivlerinin arandığı KÖK dizinler.
     *
     * İki ayrı kaynak var ve kullanıcının hangisinin hangisi olduğunu görmesi gerekiyor:
     *   'plugin' → WP eklentisinin kendi aldığı yedekler (wp-content/uploads/<gizli-ad>/)
     *   'panel'  → yedekalma.com panelinden PHP modülü ile alınan yedekler
     *              (<modül-klasörü>/backups/YedekAlmaBackup-<X>/<domain>/<tür>/<yıl-ay>/<gün>/)
     *
     * @return array<int,array{path:string,source:string}>
     */
    private function ya_backup_scan_roots() {
        // İstek-içi cache: toplu silmede id başına yeniden glob'lamak site kökünü
        // gereksiz yere defalarca tarardı.
        static $cached = null;
        if ( null !== $cached ) { return $cached; }

        $roots = [];
        $seen  = [];
        $add = function( $path, $source ) use ( &$roots, &$seen ) {
            $rp = @realpath( $path );
            if ( ! $rp || ! @is_dir( $rp ) || isset( $seen[ $rp ] ) ) { return; }
            $seen[ $rp ] = 1;
            $roots[] = [ 'path' => $rp, 'source' => $source ];
        };

        // 1) Eklentinin kendi yedek klasörü: güncel (tahmin-edilemez) ad + eski ad + kardeşleri.
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
        // taşınmış sitede eski hostun MUTLAK yolunu verir → hiçbir kök bulunamaz,
        // wp-admin yedek listesi BOŞ görünür ve toplu silme yanlış klasörü hedeflerdi.
        $base = $this->ya_uploads_base();
        if ( '' !== $base ) {
            $add( $base . '/' . yedekalma_local_backup_dirname(), 'plugin' );
            $add( $base . '/yedekalma-backups', 'plugin' ); // 1.x eski sabit ad
            foreach ( (array) @glob( $base . '/YedekAlmaBackup-wp-*', GLOB_ONLYDIR ) as $d ) {
                $add( $d, 'plugin' );
            }
        }

        // 2) Panel modülü: klasör adı domaine özel/rastgele olduğundan SABİT yol yok.
        //    İmza: aynı dizinde run.php + backups/ birlikte bulunur. Site kökünden en fazla
        //    2 seviye taranır (derin recursive tarama büyük sitelerde sayfayı bloklar).
        $abs = defined( 'ABSPATH' ) ? ABSPATH : '';
        if ( '' !== $abs ) {
            foreach ( [ $abs . '*/backups', $abs . '*/*/backups' ] as $pattern ) {
                foreach ( (array) @glob( $pattern, GLOB_ONLYDIR ) as $d ) {
                    if ( @is_file( dirname( $d ) . '/run.php' ) ) { $add( $d, 'panel' ); }
                }
            }
        }
        $cached = $roots;
        return $roots;
    }

    /**
     * Kök altındaki .zip dosyalarını sınırlı derinlikte toplar (yol patlamasına karşı tavanlı).
     *
     * @return array<int,string> mutlak dosya yolları
     */
    private function ya_glob_zips( $dir, $depth = 0, &$budget = null ) {
        if ( null === $budget ) { $budget = 800; }
        $out = [];
        if ( $depth > 6 || $budget <= 0 ) { return $out; }
        foreach ( (array) @glob( rtrim( $dir, '/' ) . '/*' ) as $p ) {
            if ( $budget <= 0 ) { break; }
            if ( @is_dir( $p ) ) {
                $out = array_merge( $out, $this->ya_glob_zips( $p, $depth + 1, $budget ) );
            } elseif ( substr( $p, -4 ) === '.zip' ) {
                $budget--;
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * Diskte olup WP kaydında OLMAYAN yedekleri bulur ve kayıt satırlarına dönüştürür.
     *
     * Kullanıcı "önceden alınmış yedekleri de göreyim; hangisi panelden hangisi eklentiden,
     * kayıtlı mı kayıtsız mı bileyim" dediği için her satıra iki bilgi eklenir:
     *   ya_source     = 'plugin' | 'panel'
     *   ya_registered = 1 (kayıtlıydı) | 0 (yalnızca diskte bulundu)
     *
     * @param array $known Mevcut yedekalma_local_backups kayıtları.
     * @return array Yeni bulunan satırlar.
     */
    private function ya_discover_disk_backups( $known ) {
        $haveName = [];
        $havePath = [];
        foreach ( (array) $known as $lb ) {
            if ( ! empty( $lb['filename'] ) ) { $haveName[ $lb['filename'] ] = 1; }
            if ( ! empty( $lb['abs_path'] ) ) { $havePath[ $lb['abs_path'] ] = 1; }
        }

        $host = wp_parse_url( site_url(), PHP_URL_HOST );
        $new  = [];

        foreach ( $this->ya_backup_scan_roots() as $root ) {
            $source = $root['source'];

            // Modül kökünde <hmac>.json meta dosyaları bulunur: bir arşivin meta'sı varsa modül
            // (dolayısıyla panel) onu TANIYOR demektir; yoksa yetim/kayıtsız dosyadır. Her kökte
            // aranır — panel deposu eklentinin uploads klasörünü de hedef gösterebiliyor.
            $metaRel = [];
            foreach ( (array) @glob( $root['path'] . '/*.json' ) as $mf ) {
                $m = json_decode( (string) @file_get_contents( $mf ), true );
                if ( is_array( $m ) && ! empty( $m['rel'] ) ) {
                    $metaRel[ ltrim( (string) $m['rel'], '/' ) ] = $m;
                } elseif ( is_array( $m ) ) {
                    $metaRel[ basename( $mf, '.json' ) . '.zip' ] = $m; // düz yerleşim
                }
            }

            foreach ( $this->ya_glob_zips( $root['path'] ) as $f ) {
                $bn  = basename( $f );
                $rp  = @realpath( $f );
                if ( ! $rp || isset( $havePath[ $rp ] ) || isset( $haveName[ $bn ] ) ) { continue; }
                $rel = ltrim( str_replace( '\\', '/', substr( $rp, strlen( $root['path'] ) ) ), '/' );

                $type = '';
                $when = '';

                // Eklenti deseni: yedekalma-backup-{full|files|db}-{Ymd}-{His}-{rand}.zip
                if ( preg_match( '/^yedekalma-backup-(full|files|db)-(\d{8})-(\d{6})-/', $bn, $mm ) ) {
                    $type = ( 'full' === $mm[1] ) ? 'all' : $mm[1];
                    $when = substr( $mm[2], 0, 4 ) . '-' . substr( $mm[2], 4, 2 ) . '-' . substr( $mm[2], 6, 2 ) . ' '
                          . substr( $mm[3], 0, 2 ) . ':' . substr( $mm[3], 2, 2 ) . ':' . substr( $mm[3], 4, 2 );
                }
                // Panel deseni: .../<tür>/<yıl-ay>/<gün>/yedek-<His>.zip  (tür klasör adından)
                $lower  = strtolower( $rel );
                $isPanelLayout = false;
                if ( '' === $type ) {
                    if ( strpos( $lower, '/tam/' ) !== false )              { $type = 'all';   $isPanelLayout = true; }
                    elseif ( strpos( $lower, '/dosya/' ) !== false )        { $type = 'files'; $isPanelLayout = true; }
                    elseif ( strpos( $lower, '/veritabani/' ) !== false )   { $type = 'db';    $isPanelLayout = true; }
                    elseif ( strpos( $lower, '/eposta/' ) !== false )       { $type = 'email'; $isPanelLayout = true; }
                }
                if ( '' === $type ) { $type = 'all'; } // bilinmiyor → en kapsayıcı etiket

                // KAYNAK KLASÖRE DEĞİL, YERLEŞİME BAK: panelin domain-içi depolaması eklentinin
                // uploads klasörünü hedef gösterebiliyor. O durumda dosya eklenti kökünün ALTINDA
                // durur ama YedekAlmaBackup-<X>/<domain>/<tür>/... panel şemasındadır — kök'e
                // bakarak "WP eklentisi" demek YANLIŞ etiket üretiyordu.
                $rowSource = $source;
                if ( 'plugin' === $rowSource && $isPanelLayout ) { $rowSource = 'panel'; }

                $meta = isset( $metaRel[ $rel ] ) ? $metaRel[ $rel ] : ( isset( $metaRel[ $bn ] ) ? $metaRel[ $bn ] : null );
                if ( '' === $when && is_array( $meta ) && ! empty( $meta['created'] ) ) {
                    $when = gmdate( 'Y-m-d H:i:s', (int) $meta['created'] + 3 * 3600 ); // TR (UTC+3)
                }
                if ( '' === $when ) {
                    $mt   = (int) @filemtime( $rp );
                    $when = $mt ? gmdate( 'Y-m-d H:i:s', $mt + 3 * 3600 ) : '';
                }

                $new[] = [
                    'id'               => (int) ( @filemtime( $rp ) ?: time() ),
                    'domain'           => $host,
                    'target_component' => $type,
                    'started_at'       => $when,
                    'completed_at'     => $when,
                    'file_size'        => (int) @filesize( $rp ),
                    'status'           => 'success',
                    // kurtarılan dosya — checksum bilinmiyor (restore boş checksum'ı tolere eder)
                    'checksum_sha256'  => '',
                    'storage_provider' => 'local',
                    'filename'         => $bn,
                    'abs_path'         => $rp,   // eklenti klasörü DIŞINDA olabilir → indirme buradan çözer
                    'recovered'        => 1,
                    'ya_source'        => $rowSource,
                    'ya_registered'    => ( 'panel' === $rowSource && is_array( $meta ) ) ? 1 : 0,
                ];
                $havePath[ $rp ] = 1;
                $haveName[ $bn ] = 1;
            }
        }
        return $new;
    }

    // ─────────────────────────────────────────────────────────────
    // AJAX HANDLER'LAR
    // ─────────────────────────────────────────────────────────────

    private function check_perm() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Yetersiz yetki.', 'yedekalma' ) ], 403 );
        }
        check_ajax_referer( 'yedekalma_admin', 'nonce' );
    }

    public function ajax_save_token() {
        $this->check_perm();
        $token  = isset( $_POST['token'] )  ? sanitize_text_field( wp_unslash( $_POST['token'] ) )  : '';
        $server = isset( $_POST['server'] ) ? esc_url_raw( wp_unslash( $_POST['server'] ) ) : YEDEKALMA_API_BASE_DEFAULT;

        if ( '' === $token ) {
            wp_send_json_error( [ 'message' => __( 'Token boş olamaz.', 'yedekalma' ) ], 400 );
        }
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        // WP-915 (denetim 2026-08-28): ŞEMA KAPISI. `esc_url_raw()` `http://` adresi kabul eder
        // ve bu değer `Yedekalma_Api_Client`ın TABANIDIR → Bearer token düz metin gidebilirdi
        // (deponun kayıtlı `agent_url_scheme_cleartext` sınıfı). Yalnız `https` kabul edilir;
        // loopback (yerel geliştirme) muaftır. Uymayan/boş değer YAZILMAZ — token yine
        // kaydedilir, yalnız cleartext bir taban oluşmaz (bu alanın yönetimde girdisi yoktur;
        // istek `server=` BOŞ gelir ve eskiden tabanı boşaltıyordu).
        $ya_sema = strtolower( (string) wp_parse_url( $server, PHP_URL_SCHEME ) );
        $ya_host = strtolower( (string) wp_parse_url( $server, PHP_URL_HOST ) );
        if ( 'https' === $ya_sema
            || ( 'http' === $ya_sema && in_array( $ya_host, [ 'localhost', '127.0.0.1', '::1' ], true ) ) ) {
            $opt['server_url'] = rtrim( $server, '/' );
        } elseif ( empty( $opt['server_url'] ) ) {
            $opt['server_url'] = YEDEKALMA_API_BASE_DEFAULT;
        }
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );

        $auth = new Yedekalma_Auth();
        $auth->set_token( $token );

        wp_send_json_success( [ 'message' => __( 'Token kaydedildi.', 'yedekalma' ) ] );
    }

    /**
     * Bildirim e-postasını kaydet + Yedekalma'ya gönder (çift-onay başlatır).
     * Üyelik olmadan kullanan siteler için: e-posta verince lead'e dönüşür.
     */
    public function ajax_save_notify_email() {
        $this->check_perm();
        $email     = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $marketing = ! empty( $_POST['marketing'] ) ? 1 : 0;
        if ( ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => __( 'Geçerli bir e-posta girin.', 'yedekalma' ) ], 400 );
        }

        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        // Henüz anonim kayıt yoksa şimdi yap (site_secret almak için).
        if ( empty( $opt['anon_site_secret'] ) ) {
            // E-posta girmek bilinçli bir opt-in eylemidir → consent=true ile kaydet.
            Yedekalma_Plugin::instance()->ensure_anon_registration( true );
            $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        }
        if ( empty( $opt['anon_site_secret'] ) || empty( $opt['install_id'] ) ) {
            wp_send_json_error( [ 'message' => __( 'Yedekalma\'ya bağlanılamadı, lütfen tekrar deneyin.', 'yedekalma' ) ], 502 );
        }

        $opt['notify_email']      = $email;
        $opt['marketing_consent'] = $marketing;
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );

        $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde
        $resp = wp_remote_post( $base . '/api/plugin/anon/email', [
            'timeout' => 20,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'install_id'        => $opt['install_id'],
                'site_secret'       => $opt['anon_site_secret'],
                'email'             => $email,
                'marketing_consent' => $marketing,
            ] ),
        ] );
        if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) !== 200 ) {
            wp_send_json_error( [ 'message' => __( 'Doğrulama e-postası gönderilemedi, lütfen tekrar deneyin.', 'yedekalma' ) ], 502 );
        }
        wp_send_json_success( [ 'message' => __( 'Doğrulama e-postası gönderildi. Lütfen gelen kutunuzu kontrol edip bağlantıya tıklayın.', 'yedekalma' ) ] );
    }

    /**
     * ONAYLI (opt-in) KAYIT: Kullanıcı dashboard'daki "bu siteyi tanıt" butonuna basınca
     * çağrılır. Siteyi Yedekalma paneline (admin görünürlüğünde) bir "plugin lead" olarak
     * tanıtır — MÜŞTERİ HESABI GEREKTİRMEZ. Yalnızca teknik bilgi gönderilir (ensure_anon_registration).
     * dismiss=1 gelirse: kullanıcı "şimdi değil" dedi → tekrar sorma bayrağı yaz, bağlantı YAPMA.
     */
    public function ajax_register_install() {
        $this->check_perm();
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );

        if ( ! empty( $_POST['dismiss'] ) ) {
            $opt['install_prompt_dismissed'] = 1;
            update_option( YEDEKALMA_OPTION_KEY, $opt, false );
            wp_send_json_success( [ 'dismissed' => true ] );
        }

        // Açık rıza ile anonim kayıt (yalnız bu kullanıcı eylemiyle harici bağlantı yapılır).
        Yedekalma_Plugin::instance()->ensure_anon_registration( true );

        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( ! empty( $opt['anon_site_secret'] ) ) {
            $opt['install_registered'] = 1;
            $opt['install_consent_at'] = current_time( 'mysql' );
            update_option( YEDEKALMA_OPTION_KEY, $opt, false );
            wp_send_json_success( [
                'registered' => true,
                'message'    => __( 'Teşekkürler! Siteniz Yedekalma\'ya tanıtıldı.', 'yedekalma' ),
            ] );
        }
        // TEŞHİS: ensure_anon_registration'ın kaydettiği gerçek sebebi göster (jenerik mesaj yerine).
        $why = ! empty( $opt['anon_last_error'] ) ? (string) $opt['anon_last_error'] : '';
        $msg = __( 'Yedekalma\'ya bağlanılamadı, lütfen tekrar deneyin.', 'yedekalma' );
        if ( $why !== '' ) { $msg .= ' — ' . $why; }
        wp_send_json_error( [ 'message' => $msg, 'reason' => $why ], 502 );
    }

    /**
     * "Google ile bağlan" DÖNÜŞÜ: yedekalma.com, tarayıcıyı bu panele token'ı URL fragment'inde
     * (#ya_ct=...) taşıyarak döndürür. JS fragment'i okuyup bu aynı-origin uca POST'lar (dış
     * bağlantı GEREKMEZ → egress-engelli host'ta da çalışır). Burada state doğrulanır ve token
     * bu sitede şifreli saklanır → eklenti gerçek hesaba bağlanmış olur.
     */
    public function ajax_store_connect_token() {
        $this->check_perm();
        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
        $conn  = isset( $_POST['conn'] ) ? (int) $_POST['conn'] : 0;

        $key    = 'yedekalma_connect_state_' . get_current_user_id();
        $stored = get_transient( $key );
        if ( $token === '' || $state === '' || ! $stored || ! hash_equals( (string) $stored, $state ) ) {
            wp_send_json_error( [ 'message' => __( 'Bağlantı doğrulanamadı (geçersiz/eskimiş oturum). Lütfen tekrar deneyin.', 'yedekalma' ) ], 400 );
        }
        delete_transient( $key ); // tek kullanımlık

        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( empty( $opt['server_url'] ) ) { $opt['server_url'] = YEDEKALMA_API_BASE_DEFAULT; }
        unset( $opt['anon_last_error'], $opt['install_prompt_dismissed'] );
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );

        $auth = new Yedekalma_Auth();
        $auth->set_token( $token );
        if ( $conn > 0 ) { $auth->set_connection_id( $conn ); }
        $auth->clear_status_cache();

        // Panel-tetikleme modeli: eklentiyi agent olarak kaydet (agent_run_url + pull_secret)
        // → panel scheduler INBOUND tetikleyebilsin. (Eski sunucu-taraflı ?ya_ct= dalı bunu
        // yapıyordu; o dal log-sızıntısı nedeniyle kaldırıldı → handshake artık burada.)
        // Best-effort: egress-engelli host'ta başarısız olabilir; bağlantı yine kayıtlıdır.
        try {
            ( new Yedekalma_Api_Client( $auth ) )->post( '/api/plugin/handshake', Yedekalma_Domain_Detector::get_site_info() );
        } catch ( \Throwable $e ) {}

        wp_send_json_success( [ 'message' => __( 'Yedekalma hesabınıza bağlandı! 🎉', 'yedekalma' ) ] );
    }

    /**
     * BYOK yedek şifreleme parolasını YALNIZCA bu sitede (wp_options, AUTH_KEY ile şifreli)
     * saklar. Yedekalma sunucusuna GÖNDERİLMEZ — gerçek client-side BYOK. Boş gönderim = kapatır.
     */
    public function ajax_save_passphrase() {
        $this->check_perm();
        // Parola serbest metin olabilir → sanitize_text_field bozabilir; yalnızca unslash + trim.
        $raw = isset( $_POST['passphrase'] ) ? trim( (string) wp_unslash( $_POST['passphrase'] ) ) : '';
        $auth = new Yedekalma_Auth();
        if ( $raw === '' ) {
            $auth->set_passphrase( '' );
            wp_send_json_success( [ 'enabled' => false, 'message' => __( 'Şifreleme kapatıldı (parola silindi).', 'yedekalma' ) ] );
        }
        if ( strlen( $raw ) < 8 ) {
            wp_send_json_error( [ 'message' => __( 'Parola en az 8 karakter olmalı.', 'yedekalma' ) ], 400 );
        }
        $auth->set_passphrase( $raw );
        wp_send_json_success( [ 'enabled' => true, 'message' => __( 'Şifreleme parolası bu sitede güvenle saklandı. Yedekalma sunucusuna gönderilmedi.', 'yedekalma' ) ] );
    }

    public function ajax_test_connection() {
        $this->check_perm();
        $auth = new Yedekalma_Auth();
        if ( ! $auth->has_token() ) {
            wp_send_json_error( [ 'message' => __( 'Önce token girin.', 'yedekalma' ) ], 400 );
        }
        $client = new Yedekalma_Api_Client( $auth );
        $info   = Yedekalma_Domain_Detector::get_site_info();
        $r = $client->post( '/api/plugin/verify', [
            'site_url'       => $info['site_url'],
            'plugin_version' => $info['plugin_version'],
            'cms_version'    => $info['cms_version'],
            'php_version'    => $info['php_version'],
            'locale'         => $info['locale'],
        ] );
        if ( ! $r['ok'] ) {
            wp_send_json_error( [
                'message' => isset( $r['body']['message'] ) ? $r['body']['message'] : __( 'Bağlantı başarısız.', 'yedekalma' ),
                'code'    => $r['code'],
            ], $r['code'] ?: 500 );
        }
        wp_send_json_success( $r['body']['data'] ?? [] );
    }

    public function ajax_handshake() {
        $this->check_perm();
        $auth = new Yedekalma_Auth();
        if ( ! $auth->has_token() ) {
            wp_send_json_error( [ 'message' => __( 'Önce token girin.', 'yedekalma' ) ], 400 );
        }
        $client = new Yedekalma_Api_Client( $auth );
        $info   = Yedekalma_Domain_Detector::get_site_info();
        // Çöp kutusundan geri yükleme onayı (kullanıcı confirm dedikten sonra 1 gelir).
        $info['confirm_restore'] = ! empty( $_POST['confirm_restore'] ) ? 1 : 0;
        $r = $client->post( '/api/plugin/handshake', $info );
        if ( ! $r['ok'] ) {
            wp_send_json_error( [
                'message' => isset( $r['body']['message'] ) ? $r['body']['message'] : __( 'Bağlantı kurulamadı.', 'yedekalma' ),
                'code'    => $r['code'],
            ], $r['code'] ?: 500 );
        }
        if ( ! empty( $r['body']['data']['connection_id'] ) ) {
            $auth->set_connection_id( $r['body']['data']['connection_id'] );
            $auth->clear_status_cache();
        }
        wp_send_json_success( $r['body']['data'] ?? [] );
    }

    public function ajax_trigger_backup() {
        $this->check_perm();
        // === WP-819 (denetim 2026-08-22): UCUNCU YOL KILIDI NE ALIYORDU NE SORUYORDU ====
        // REST tarafindaki iki yol (ep_direct_backup + ya_chunk_run_plugin) 2026-08-17
        // olayindan sonra TEK kilitte birlestirildi: `ya-wp-run-<md5(site_url)>.lock`.
        // wp-admin manuel yedegi o birlestirmenin DISINDA kaldi: ne kilidi aliyor ne de
        // mesguliyet soruyordu. Sonuc iki yonlu:
        //   · Panel tetigi / zamanlanmis kosu, 40 dakikadir suren bir wp-admin yedeginin
        //     ortasinda kilidi BOS bulup ikinci bir tam yedek baslatabiliyordu.
        //   · Kullanici, panel yedegi kosarken "Simdi Yedekle"ye basabiliyordu.
        // Kayitli canli olay (drtugrulturker.com, 6 Agustos: 6,5 GB arsiv IKI KEZ uretildi)
        // bu senaryonun REST<->REST haliydi; wp-admin<->REST hali acik kalmisti.
        //
        // `ya_backup_in_progress()` UC kaynaga birden bakiyor (yerel is · parcali panel
        // kosusu · flock) ve bu fonksiyon depoda ZATEN vardi — yalnizca hicbir yedek
        // baslatma yolu onu cagirmiyordu (denetim olcumu: yalniz ajax_temp_scan /
        // ajax_temp_clean cagiriyordu). Yani koruma yazilmis, baglanmamisti.
        $mesgul = $this->ya_backup_in_progress();
        if ( $mesgul !== '' ) {
            wp_send_json_error( [ 'message' => $mesgul, 'code' => 'backup_in_progress' ], 409 );
        }
        $type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'full';
        if ( ! in_array( $type, [ 'full', 'files', 'db' ], true ) ) {
            $type = 'full';
        }
        // Manuel "Şimdi Yedekle" DAİMA yerel motorla çalışır (hem yerel hem bağlı modda) — yedeği
        // BU sunucuda oluşturur. Böylece müşteri sitesi yedekalma.com'a çıkamasa (egress-engelli)
        // bile manuel yedek çalışır ve canlı log akar. Eskiden bağlı modda panele dışarı çağrı
        // (POST /api/plugin/backup/trigger) yapılıyordu; egress-engelli hostta anında "başarısız"
        // veriyordu. Zamanlı yedekler + bulut hedefi panelden (INBOUND) yönetilir.
        // ══ WP-826 (denetim 2026-08-22): AYNI SANİYEDE İKİ TETİK → BİRİNCİSİ 403 İLE ÖLÜR ══
        // `$job_id = time()` saniye çözünürlüklüydü. Aynı saniyede iki tetik gelirse ikincisi
        // `$jobs[$job_id]`i YENİ BİR `secret` ile eziyor; o sırada koşan birinci
        // `ya_spawn_backup_bg()` `hash_equals` kontrolünü geçemiyor ve `403 unauthorized`
        // ile ölüyordu. Zarar düşük (tek yedek yine koşuyor) ama tanısı çok zor bir
        // "hiçbir şey olmadı" üretiyor: log yok, hata yok, kullanıcıya sebep yok.
        //
        // NEDEN `uniqid()` DEĞİL: bu kimlik tarayıcıya gidip `(int) $_POST['job_id']`
        // olarak GERİ geliyor (:2471, :2574). Dizeye çevirmek onu ilk `-` işaretinde
        // kırpardı — yani "benzersiz görünen ama aramada yine çakışan" bir kimlik. Aynı
        // sebeple milisaniye de kullanılmadı: 32-bit PHP'de `(int)` taşar.
        //
        // Çözüm tam ve int kalıyor: KULLANIMDA OLAN bir kimlik varsa bir sonrakine geç.
        // Sıralanabilirlik korunur (kimlik hâlâ zaman damgasıdır), çakışma İMKÂNSIZ olur.
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( ! is_array( $jobs ) ) { $jobs = []; }
        $job_id = time();
        while ( isset( $jobs[ $job_id ] ) ) { $job_id++; }
        $secret = function_exists( 'wp_generate_password' ) ? wp_generate_password( 32, false, false ) : substr( hash( 'sha256', uniqid( '', true ) ), 0, 32 );
        $jobs[$job_id] = [
            'id'           => $job_id,
            'state'        => 'inprogress',
            'progress_pct' => 5,
            'type'         => $type,
            'started_at'   => current_time( 'mysql' ),
            'secret'       => $secret, // arka plan runner (loopback) doğrulaması
            'run_hb'       => 0,
        ];
        update_option( 'yedekalma_local_jobs', $jobs, false );
        // Aktif iş — sayfa değiştirip geri dönünce OTOMATİK SÜRDÜRME için (JS ready'de okur).
        update_option( 'yedekalma_active_job', $job_id, false );
        // ARKA PLAN başlat: yedek loopback runner ile bu sunucuda ilerler → kullanıcı sayfayı
        // değiştirse/kapatsa bile devam eder (ignore_user_abort). Tarayıcı yalnızca izler.
        $this->ya_spawn_backup_bg( $job_id, $secret );
        wp_send_json_success( [ 'ok' => true, 'job_id' => $job_id ] );
    }

    public function ajax_backup_status() {
        $this->check_perm();
        $job_id = isset( $_POST['job_id'] ) ? (int) $_POST['job_id'] : 0;
        if ( $job_id <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz job id.', 'yedekalma' ) ], 400 );
        }
        $auth = new Yedekalma_Auth();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $is_local = $this->ya_is_local();

        // Manuel "Şimdi Yedekle" işleri (yerel VEYA bağlı mod) yerel motorla yürütülür — job'ı
        // yedekalma_local_jobs'ta bul. (Panel-tetikli iş id'leri burada olmaz → aşağıdaki panel
        // durum sorgusuna düşer.)
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( isset( $jobs[$job_id] ) ) {
            $job   = $jobs[$job_id];
            $state = isset( $job['state'] ) ? $job['state'] : 'inprogress';
            if ( $state === 'inprogress' ) {
                // (a) ARKA PLAN runner'ı canlı değilse (loopback çalışan hostta) tetikle → sayfayı
                //     değiştirsen bile yedek sürer.
                $hb      = isset( $job['run_hb'] ) ? (int) $job['run_hb'] : 0;
                $ya_yield = false;
                if ( ( time() - $hb ) > 20 && ! empty( $job['secret'] ) ) {
                    $this->ya_spawn_backup_bg( $job_id, (string) $job['secret'] );
                    // WP-902: yeni doğan runner'a kilidi KAPMA şansı ver — ama yalnız bu turda.
                    // Poll saniyede bir koşuyor; (b) dalı artık kilit aldığı için her turda
                    // kilidi poll kaparsa runner sürekli 'lock_busy' ile döner ve "sekmeyi
                    // kapatsan da sürer" güvencesi kaybolurdu. Loopback hiç çalışmıyorsa
                    // (bu fallback'in var oluş sebebi) bir sonraki turda adımı poll atar →
                    // yedek DURMAZ, yalnız ~1 sn geç başlar.
                    $ya_bek   = 'yedekalma_bgyield_' . (int) $job_id;
                    $ya_yield = ! get_transient( $ya_bek );
                    set_transient( $ya_bek, 1, 300 );
                }
                // (b) FALLBACK: bu poll'de de bir adım İŞLE. Loopback çalışmayan hostta runner hiç
                //     başlamaz; o zaman yedek burada (tarayıcı açıkken) ilerler. Böylece yedek
                //     "400. dosyada takılıp başarısız" olmaz.
                // WP-902 (denetim 2026-08-28): bu dal ORTAK kilidi ALMIYORDU, üstelik yorumu
                // "KİLİT sayesinde runner ile ÇAKIŞMAZ" diyordu. Kastedilen `$job['lock']`
                // option'ıdır ve yalnız AYNI job_id'nin iki sürücüsünü sıraya sokar;
                // `ep_direct_backup` / `ya_chunk_run_plugin` onu GÖREMEZ — onlar flock ile
                // konuşur. Yani loopback'in çalışmadığı hostta (bu fallback'in var oluş
                // sebebi) flock hiç tutulmuyordu ve panel tetikli yol kilidi BOŞ bulup ikinci
                // bir TAM arşiv başlatabiliyordu (WP-819'un kapattığı olayın altıncı kapıdan
                // tekrarı). Arşiv üreten altı girişin beşi kilidi alıyordu; altıncısı buydu.
                $ya_lock_fh = ( ! $ya_yield && function_exists( 'ya_try_run_lock' ) ) ? ya_try_run_lock() : false;
                if ( false !== $ya_lock_fh ) {
                    // Kilit bizde (ya da fail-open null): adımı işle. Kaynak bilerek AÇIK
                    // bırakılır — istek bitince PHP kapatır ve kilit serbest kalır.
                    ya_set_time_limit( 0 );
                    ya_ignore_user_abort( true );
                    wp_send_json_success( $this->ya_backup_step( $job_id ) );
                    return;
                }
                // MEŞGUL (ya da runner'a yol verildi) → adım ATMA. İşin TAZE durumunu okuyup
                // aşağıdaki salt-okunur yanıta düş; tarayıcı ilerlemeyi görmeye devam eder.
                $jobs = get_option( 'yedekalma_local_jobs', [] );
                if ( isset( $jobs[$job_id] ) ) {
                    $job   = $jobs[$job_id];
                    $state = isset( $job['state'] ) ? $job['state'] : $state;
                }
            }
            wp_send_json_success( [
                'state'        => $state,
                'progress_pct' => isset( $job['progress_pct'] ) ? (int) $job['progress_pct'] : ( $state === 'completed' ? 100 : 5 ),
                'files_total'  => isset( $job['total'] ) ? (int) $job['total'] : 0,
                'files_done'   => isset( $job['fi'] ) ? (int) $job['fi'] : 0,
                'current_file' => isset( $job['current_file'] ) ? $job['current_file'] : '',
                'current_file_size' => isset( $job['current_file_size'] ) ? (int) $job['current_file_size'] : 0,
                'bytes_total'  => isset( $job['bytes_total'] ) ? (int) $job['bytes_total'] : 0,
                'bytes_done'   => isset( $job['bytes_done'] ) ? (int) $job['bytes_done'] : 0,
                'log'          => isset( $job['last_log'] ) ? $job['last_log'] : '',
                'logs'         => isset( $job['log_lines'] ) ? (array) $job['log_lines'] : [],
                'stage'        => isset( $job['stage'] ) ? (string) $job['stage'] : '',
                'message'      => isset( $job['error'] ) ? $job['error'] : '',
            ] );
            return;
        }

        // Job yerel listede YOK. Manuel yedekler artık DAİMA yerel motorla çalıştığından buraya
        // düşmek = iş süresi dolmuş/temizlenmiş demektir. ESKİDEN panele outbound status sorgusu
        // yapılıyordu ve egress-engelli hostta "Unknown error" veriyordu — o yol KALDIRILDI.
        // Tamamlanmış say (poll durur; yedek zaten Yedekler sayfasında görünür).
        wp_send_json_success( [ 'state' => 'completed', 'progress_pct' => 100 ] );
    }

    /**
     * Kendi sitemize giden tetikte TLS doğrulaması açılabilir mi? (12 saat önbellekli)
     *
     * WP-923 (denetim 2026-08-28): `ya_spawn_backup_bg` koşulsuz `sslverify => false`
     * kullanıyordu. Hedef gerçek bir loopback adresi DEĞİL, `admin_url()` yani sitenin
     * PUBLIC adresidir → istek vekil/CDN üzerinden geçebilir ve gövdede işin sırrı gider.
     * Eklentideki diğer sekiz `wp_remote_*` doğrulama yapıyor; sapan tek yer burasıydı.
     *
     * Doğrulamayı KOŞULSUZ açmak da doğru olmazdı: sertifikası doğrulanamayan (kendi imzalı,
     * eksik zincir) hostta istek `blocking=false` olduğu için SESSİZCE düşer, arka plan
     * runner hiç başlamaz ve yedek yalnız tarayıcı açıkken ilerler. Bu üründe "yedek durdu"
     * en pahalı sonuçtur. Bu yüzden VARSAYIM değil ÖLÇÜM: doğrulama bir kez denenir, geçerse
     * AÇIK kalır; yalnız gerçekten başarısız olan sitede kapanır.
     */
    private function ya_loopback_sslverify() {
        $url = admin_url( 'admin-ajax.php' );
        if ( 0 !== strpos( strtolower( (string) $url ), 'https://' ) ) { return true; }
        $c = get_transient( 'yedekalma_loopback_tls' );
        if ( '1' === $c ) { return true; }
        if ( '0' === $c ) { return false; }
        $r  = wp_remote_get( $url, [ 'timeout' => 6, 'sslverify' => true, 'redirection' => 0, 'cookies' => [] ] );
        $ok = ! is_wp_error( $r );   // 400/"0" yanıtı da BAŞARIDIR: TLS doğrulandı demektir.
        set_transient( 'yedekalma_loopback_tls', $ok ? '1' : '0', 12 * HOUR_IN_SECONDS );
        return $ok;
    }

    /** Loopback ile arka plan yedek runner'ını başlat (ateşle-unut; bağlantı beklemez). */
    private function ya_spawn_backup_bg( $job_id, $secret, $chain = false ) {
        wp_remote_post( admin_url( 'admin-ajax.php' ), [
            'timeout'   => 0.5,
            'blocking'  => false,   // ateşle-unut → çağıran beklemez
            // WP-923: doğrulama AÇIK; yalnız sitenin kendi sertifikası doğrulanamıyorsa kapanır.
            'sslverify' => $this->ya_loopback_sslverify(),
            'cookies'   => [],
            'body'      => [
                'action' => 'yedekalma_backup_bg',
                'job_id' => (int) $job_id,
                'secret' => (string) $secret,
                'chain'  => $chain ? 1 : 0,
            ],
        ] );
    }

    /**
     * ARKA PLAN YEDEK RUNNER (loopback, giriş çerezi YOK → per-job secret ile doğrulanır).
     * Yedeği bu sunucuda, TARAYICIDAN BAĞIMSIZ çalıştırır: ignore_user_abort ile bağlantı düşse
     * (kullanıcı sayfa değiştirse) bile sürer. Adımları döngüyle işler; host'un SERT zaman
     * limitine yaklaşınca kendini yeniden çağırır (chain) → büyük siteler de tamamlanır.
     * TEK sürücü: heartbeat (run_hb) ile ikinci runner girmez → arşiv bozulmaz.
     */
    /**
     * Arsive giremeyen / okunamayan dosyayi ISIN kendi kaydina yaz (WP-818).
     *
     * Neden ise yaziliyor da global bir statige degil: bu motor dilim dilim calisir ve her
     * dilim AYRI bir HTTP istegidir (loopback runner). Statik sayac istekler arasinda
     * yasamaz — sayilar sifirlanir ve sonuc yine sessiz kalirdi. `yedekalma_local_jobs`
     * zaten dilimler arasi tasinan tek durumdur.
     *
     * Liste 50 girdiyle sinirli: amac ADLI kanit sunmak, tam envanter cikarmak degil;
     * 200 bin dosyalik bir sitede tam liste option'i sisirir ve yazma maliyeti isi yavaslatir.
     * Sayac ise SINIRSIZ artar — "kac tane" sorusu daima dogru yanitlanir.
     */
    private function ya_kayip_dosya_not( $job_id, $tur, $rel ) {
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( ! isset( $jobs[ $job_id ] ) ) { return; }
        $anahtar = ( 'okunamadi' === $tur ) ? 'unreadable' : 'add_failed';
        $jobs[ $job_id ][ $anahtar ] = ( isset( $jobs[ $job_id ][ $anahtar ] ) ? (int) $jobs[ $job_id ][ $anahtar ] : 0 ) + 1;
        $liste = isset( $jobs[ $job_id ][ $anahtar . '_list' ] ) && is_array( $jobs[ $job_id ][ $anahtar . '_list' ] )
               ? $jobs[ $job_id ][ $anahtar . '_list' ] : [];
        if ( count( $liste ) < 50 ) { $liste[] = $rel; }
        $jobs[ $job_id ][ $anahtar . '_list' ] = $liste;
        update_option( 'yedekalma_local_jobs', $jobs, false );
    }

    public function ajax_backup_bg() {
        $job_id = isset( $_REQUEST['job_id'] ) ? (int) $_REQUEST['job_id'] : 0;
        // WP-511: sır YALNIZ POST gövdesinden. `$_REQUEST` `?secret=` ile de dolar ve o
        // durumda anahtar sunucunun erişim kütüğüne düşer. REST köprüsü (`:550-557`) query
        // fallback'ini tam bu gerekçeyle kaldırmıştı; çağıran (`:2306`) zaten POST gönderiyor.
        $secret = isset( $_POST['secret'] ) ? (string) $_POST['secret'] : '';
        $chain  = ! empty( $_REQUEST['chain'] );
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( $job_id <= 0 || ! isset( $jobs[ $job_id ] ) || empty( $jobs[ $job_id ]['secret'] )
            || ! hash_equals( (string) $jobs[ $job_id ]['secret'], $secret ) ) {
            wp_send_json_error( [ 'message' => 'unauthorized' ], 403 );
        }
        $job = $jobs[ $job_id ];
        if ( in_array( ( $job['state'] ?? '' ), [ 'completed', 'failed' ], true ) ) {
            wp_send_json_success( [ 'ok' => true, 'done' => true ] );
        }
        // Çift-runner önleme: heartbeat tazeyse (başka runner aktif) çık. Chain re-spawn muaf.
        $hb = isset( $job['run_hb'] ) ? (int) $job['run_hb'] : 0;
        if ( ! $chain && $hb && ( time() - $hb ) < 25 ) {
            wp_send_json_success( [ 'ok' => true, 'note' => 'already_running' ] );
        }

        // === WP-819: ORTAK KILIDI GERCEKTEN TUT ========================================
        // `ajax_trigger_backup()` artik mesguliyet SORUYOR, ama bu yeterli degildi: is
        // baslamis olsa bile kilit dosyasi BOS duruyordu ve REST yollari (ep_direct_backup /
        // ya_chunk_run_plugin) onu bos bulup ikinci bir yedek baslatabiliyordu. Koruma iki
        // yonlu olmali: soran taraf kadar TUTAN taraf da.
        //
        // flock tercih edildi (TTL'li bir option degil): surec olurse (OOM, timeout, host
        // kill) kilit KENDILIGINDEN serbest kalir. Bayat kilit riski yok — bu urunde
        // "kilit kaldi, yedek hic baslamiyor" en az cift yedek kadar pahali olurdu.
        //
        // Tutamazsak calismayiz: baska bir yedek yolu kosuyor demektir. `$chain` (kendini
        // yeniden cagirma) muaf DEGIL — onceki surec cikmis oldugu icin kilit serbesttir;
        // serbest degilse gercekten baska bir kosu var ve durmak dogrudur.
        // WP-902: kilidi alma kurali ortak kapiya tasindi (yedekalma.php: ya_try_run_lock).
        $ya_lock_fh = function_exists( 'ya_try_run_lock' ) ? ya_try_run_lock() : null;
        if ( false === $ya_lock_fh ) {
            wp_send_json_success( [ 'ok' => true, 'note' => 'lock_busy' ] );
        }
        // $ya_lock_fh bilerek acik birakilir: PHP surec bitince fd'yi kapatir ve kilit
        // serbest kalir. Elle fclose ETMEYIN — dongunun ortasinda kilidi birakmis olursunuz.

        ya_ignore_user_abort( true );
        ya_set_time_limit( 0 );
        @ini_set( 'memory_limit', '2048M' );
        // Yanıtı hemen kapat, işlemi arka planda sürdür (destekleyen sunucularda).
        if ( function_exists( 'fastcgi_finish_request' ) ) {
            @ob_end_clean();
            echo wp_json_encode( [ 'success' => true, 'data' => [ 'ok' => true ] ] );
            @fastcgi_finish_request();
        }

        $start = time();
        while ( true ) {
            // Heartbeat tazele (poll'ün "runner yaşıyor" görmesi için).
            $j = get_option( 'yedekalma_local_jobs', [] );
            if ( ! isset( $j[ $job_id ] ) ) { break; }
            $j[ $job_id ]['run_hb'] = time();
            update_option( 'yedekalma_local_jobs', $j, false );

            $res   = $this->ya_backup_step( $job_id );
            $state = isset( $res['state'] ) ? $res['state'] : '';
            if ( $state === 'completed' || $state === 'failed' || $state === 'cancelled' ) { break; }

            // Host'un sert zaman limitine yaklaşınca kendini yeniden çağır ve çık (chain).
            if ( ( time() - $start ) >= 20 ) {
                $this->ya_spawn_backup_bg( $job_id, $secret, true );
                break;
            }
            usleep( 150000 ); // 0.15 sn nefes (CPU)
        }
        if ( ! function_exists( 'fastcgi_finish_request' ) ) {
            wp_send_json_success( [ 'ok' => true ] );
        }
        exit;
    }

    /**
     * Bir dilimde eklenen dosyaları loglanabilir hale getirir.
     *
     * Dilim çok kalabalıksa (adaptif bütçe binlerce dosya ekleyebilir) hepsini yazmak hem
     * wp_options'ı şişirir hem konsolu kullanılmaz kılar. Baş ve son örneklenir, ARADA KAÇ
     * DOSYA OLDUĞU AÇIKÇA yazılır — sessiz kırpma yapılmaz (yoksa "atlandı mı?" şüphesi doğar).
     *
     * @param array $slice [ [index, path, size], ... ]
     * @param int   $cap   Yazılacak azami satır sayısı.
     * @return array Karışık: [index,path,size] üçlüleri ve hazır string satırlar.
     */
    private function ya_sample_slice_log( $slice, $cap = 150 ) {
        $n = count( $slice );
        if ( $n <= $cap ) { return $slice; }
        $head = (int) floor( $cap / 2 );
        $tail = $cap - $head - 1;
        $out  = array_slice( $slice, 0, $head );
        /* translators: %s: number of files not listed individually */
        $out[] = sprintf( __( '   … %s dosya daha eklendi (liste kısaltıldı) …', 'yedekalma' ), number_format_i18n( $n - $head - $tail ) );
        return array_merge( $out, array_slice( $slice, -$tail ) );
    }

    /**
     * Yayımlanmamış dosya girdilerini gösterilecek log satırlarına çevirir.
     *
     * @param array $slice [ [index, path, size], ... ]
     * @param int   $total Toplam dosya sayısı (satırdaki "x/y" için).
     * @return array string[]
     */
    private function ya_build_slice_lines( $slice, $total ) {
        $lines = [];
        foreach ( $this->ya_sample_slice_log( $slice, 150 ) as $entry ) {
            if ( is_string( $entry ) ) { $lines[] = $entry; continue; }
            /* translators: 1: index, 2: total, 3: file path, 4: file size */
            $lines[] = sprintf(
                __( 'Ekleniyor (%1$d/%2$d): %3$s [%4$s]', 'yedekalma' ),
                $entry[0], $total, $entry[1], size_format( $entry[2] )
            );
        }
        return $lines;
    }

    /**
     * Log satırlarını işin halka tamponuna ekler; her satıra artan bir sıra no verir.
     *
     * Tarayıcı en son gördüğü sıra numarasından SONRAKİLERİ ister → aynı satır tekrar
     * basılmaz, arada üretilen satırlar da kaybolmaz.
     *
     * @param array $job    Mevcut iş kaydı.
     * @param array $lines  Yeni satırlar (string[]).
     * @return array [ ['n'=>int,'t'=>string], ... ] (son 400 satır)
     */
    private function ya_push_log_lines( $job, $lines ) {
        $buffer = isset( $job['log_lines'] ) && is_array( $job['log_lines'] ) ? $job['log_lines'] : [];
        $seq    = isset( $job['log_seq'] ) ? (int) $job['log_seq'] : 0;
        foreach ( $lines as $t ) {
            $t = (string) $t;
            if ( '' === $t ) { continue; }
            $seq++;
            $buffer[] = [ 'n' => $seq, 't' => $t ];
        }
        if ( count( $buffer ) > 400 ) { $buffer = array_slice( $buffer, -400 ); }
        return $buffer;
    }

    /**
     * Manuel yerel yedeğin BİR adımını işler (init→files→finalize) ve durum dizisi döner
     * (wp_send_json YERİNE) → hem arka plan runner hem gerekirse poll aynı motoru sürebilir.
     * İKİ çağıranı vardır (arka plan runner + poll fallback) ve WP-902'den beri İKİSİ DE
     * `ya_try_run_lock()` tutar. Eskiden burada "yalnızca runner çağırır" yazıyordu; ölçüm
     * bunu doğrulamıyordu ve yanlış docblock, eksik kilidi görünmez kılan şeydi.
     */
    private function ya_backup_step( $job_id ) {
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( ! isset( $jobs[ $job_id ] ) ) { return [ 'state' => 'failed', 'progress_pct' => 0, 'message' => __( 'İş bulunamadı.', 'yedekalma' ) ]; }
        $job = $jobs[ $job_id ];
        if ( $job['state'] === 'completed' ) { return [ 'state' => 'completed', 'progress_pct' => 100 ]; }
        if ( $job['state'] === 'failed' )    { return [ 'state' => 'failed', 'progress_pct' => 0 ]; }
        if ( $job['state'] === 'cancelled' ) { return [ 'state' => 'cancelled', 'progress_pct' => 0 ]; }

        // İPTAL: kullanıcı "İptal Et" dediyse ayrı bir transient işaretlenir (jobs option'ının
        // runner/poll tarafından yazılmasıyla EZİLMEZ → yarış-koşuluna dayanıklı). Adımı İŞLEME;
        // yarım arşiv/temp'i temizle, işi 'cancelled' işaretle.
        if ( get_transient( 'yedekalma_cancel_' . $job_id ) ) {
            return $this->ya_backup_cancel_finish( $job_id );
        }

        // KİLİT: aynı anda TEK sürücü (arka plan runner VEYA tarayıcı poll'ü) adım işlesin →
        // arşiv bozulmaz. Kilit tazeyse (90sn) yalnızca mevcut durumu OKU. Bu sayede hem
        // navigate-away'de runner sürdürür hem loopback çalışmayan hostta poll sürdürür.
        $now  = time();
        $lock = isset( $job['lock'] ) ? (int) $job['lock'] : 0;
        // Kilit ömrü DİNAMİK: dilim süresi arşiv büyüdükçe uzayabildiğinden (bkz. close()
        // maliyeti), sabit 90sn'de kilit "bayat" sayılıp ikinci bir sürücü devreye girer ve
        // AYNI arşive yazmaya kalkardı → bozuk zip. TTL, işin ölçülen hızına göre büyür.
        // Dilim ~6 sn sürer ve döngü içi ara yayın her 2 sn'de kilidi tazeler → 90 sn
        // bayatlama eşiği fazlasıyla güvenli (dinamik TTL'e artık gerek yok).
        $lockTtl = isset( $job['lock_ttl'] ) ? (int) $job['lock_ttl'] : 90;
        if ( $lock && ( $now - $lock ) < $lockTtl ) {
            return [
                'state'        => 'inprogress',
                'progress_pct' => isset( $job['progress_pct'] ) ? (int) $job['progress_pct'] : 5,
                'files_total'  => isset( $job['total'] ) ? (int) $job['total'] : 0,
                'files_done'   => isset( $job['fi'] ) ? (int) $job['fi'] : 0,
                'current_file' => isset( $job['current_file'] ) ? $job['current_file'] : '',
                'current_file_size' => isset( $job['current_file_size'] ) ? (int) $job['current_file_size'] : 0,
                'bytes_total'  => isset( $job['bytes_total'] ) ? (int) $job['bytes_total'] : 0,
                'bytes_done'   => isset( $job['bytes_done'] ) ? (int) $job['bytes_done'] : 0,
                'log'          => isset( $job['last_log'] ) ? $job['last_log'] : '',
                'logs'         => isset( $job['log_lines'] ) ? (array) $job['log_lines'] : [],
                'stage'        => isset( $job['stage'] ) ? (string) $job['stage'] : '',
            ];
        }

        // NOT: 1.42.0 öncesinde burada ADAPTİF bir dilim bütçesi vardı. Gerekçesi
        // ZipArchive::close()'un her dilimde TÜM arşivi yeniden yazmasıydı: yeniden-yazma
        // sayısını azaltmak için dilimi büyütmek zorundaydık ve tek istek dakikalarca sürüp
        // paylaşımlı hostingde PHP işçi yuvasını tutuyordu (wp-admin kilitleniyordu).
        // Akış yazıcıda (Ya_Zip_Stream) dilim sonu MALİYETSİZ olduğu için bütçe artık küçük
        // ve SABİT — adaptif mantığa gerek kalmadı.
        $jobs[ $job_id ]['lock'] = $now;
        update_option( 'yedekalma_local_jobs', $jobs, false );

        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }

        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
        // taşınmış sitede eski hostun MUTLAK yolunu döndürüyordu; yedek VAR OLMAYAN bir
        // yola yazılmaya çalışılıp her seferinde sessizce ölüyordu. Taban hiç bulunamazsa
        // SEBEBİ SÖYLEYEREK duruyoruz — çıplak "başarısız" teşhis edilemiyordu.
        $backups_dir = $this->ya_backups_dir( true );
        if ( '' === $backups_dir ) {
            $jobs[ $job_id ]['state']   = 'failed';
            $jobs[ $job_id ]['message'] = __( 'Yükleme klasörü kullanılamıyor: WordPress\'in bildirdiği yol yok ya da yazılamıyor. Site başka bir sunucuya taşındıysa "Ayarlar > Medya" altındaki yükleme klasörü yolunu boşaltın.', 'yedekalma' );
            unset( $jobs[ $job_id ]['lock'] );
            update_option( 'yedekalma_local_jobs', $jobs, false );
            return [ 'state' => 'failed', 'progress_pct' => 0, 'message' => $jobs[ $job_id ]['message'] ];
        }

        $component = ( $job['type'] === 'full' ) ? 'all' : ( $job['type'] === 'files' ? 'files' : 'db' );
        $phase     = isset( $job['phase'] ) ? $job['phase'] : 'init';

        // SEC-003 (2026-08-19): geçici HAM VERİTABANI DÖKÜMÜ ve TAM SİTE ARŞİVİ artık
        // sertleştirilmiş <yedek klasörü>/.tmp altına yazılıyor. Eskiden get_temp_dir()
        // kullanılıyordu: sistem tmp yazılamayan hostlarda WordPress bunu WP_CONTENT_DIR'e
        // düşürür → dökümler WEB'DEN ERİŞİLEBİLİR bir klasöre, üstelik tahmin edilebilir
        // adla ($job_id = time()) düşüyordu. REST köprüsündeki ikizi bunu zaten çözmüştü
        // (ya_temp_dir(): .htaccess + index.php + yedeğe HİÇ girmeyen klasör); düzeltme bu
        // motora taşınmamıştı — üstelik burası manuel yedeklerin TEK yolu (bkz. :2231).
        // WP-007 (2026-10-12): ad tahmin edilemez (`$job_id` = time()); belirteç işe BİR KEZ yazılır,
        // eski sürümde başlamış iş belirteçsiz adla biter. Korumasız web kökü kademesi: fail-closed.
        if ( 'init' === $phase && empty( $jobs[ $job_id ]['tmp_tok'] ) ) { $jobs[ $job_id ]['tmp_tok'] = Yedekalma_Arsiv_Yardimci::tmp_belirtec(); }
        $tmpAd = ( empty( $jobs[ $job_id ]['tmp_tok'] ) ? '' : $jobs[ $job_id ]['tmp_tok'] . '-' ) . $job_id;
        try {
            $temp_dir = Yedekalma_Arsiv_Yardimci::ham_dokum_dizini();
        } catch ( \Exception $e ) {
            $jobs[ $job_id ]['state']   = 'failed';
            $jobs[ $job_id ]['message'] = $e->getMessage();
            unset( $jobs[ $job_id ]['lock'] );
            update_option( 'yedekalma_local_jobs', $jobs, false );
            return [ 'state' => 'failed', 'progress_pct' => 0, 'message' => $jobs[ $job_id ]['message'] ];
        }
        $legacyTmp = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
        // Güncelleme anında YARIM KALAN iş: artefaktları hâlâ eski klasörde. Yeni klasörde iz
        // yoksa ve eskisinde varsa O İŞİ eski yolla bitir — yoksa devam eden yedek kırılır.
        $normal = function ( $d ) { return rtrim( str_replace( chr( 92 ), '/', (string) $d ), '/' ); };
        if ( 'init' !== $phase && $normal( $legacyTmp ) !== $normal( $temp_dir ) ) {
            $izVar = function ( $d ) use ( $tmpAd ) {
                return file_exists( $d . '/.tmp-full-' . $tmpAd . '.zip' )
                    || file_exists( $d . '/.tmp-db-' . $tmpAd . '.sql' )
                    || file_exists( $d . '/.tmp-list-' . $tmpAd . '.json' );
            };
            if ( ! $izVar( $temp_dir ) && $izVar( $legacyTmp ) ) { $temp_dir = $legacyTmp; }
        }
        $sqlTmp    = $temp_dir . '/.tmp-db-' . $tmpAd . '.sql';
        $zipTmp    = $temp_dir . '/.tmp-full-' . $tmpAd . '.zip';
        $listFile  = $temp_dir . '/.tmp-list-' . $tmpAd . '.json';
        $budget_start = time();

        try {
            if ( $phase === 'init' ) {
                // HAZIRLIK da sessizdi: veritabanı dökümü + dosya listesi çıkarma dakikalar
                // sürebiliyor ve ekranda yalnızca "Hazırlanıyor…" yazıyordu.
                $jobs[ $job_id ]['stage'] = 'preparing';
                if ( $component === 'all' || $component === 'db' ) {
                    $jobs[ $job_id ]['last_log'] = __( '⏳ Veritabanı dökümü alınıyor… Tablo sayısına göre birkaç dakika sürebilir.', 'yedekalma' );
                    $jobs[ $job_id ]['lock'] = time();
                    update_option( 'yedekalma_local_jobs', $jobs, false );
                    Yedekalma_Rest_Bridge::ya_dump_db_file_public( $sqlTmp );
                }
                $jobs[ $job_id ]['last_log'] = __( '⏳ Yedeklenecek dosyalar taranıyor ve boyutları ölçülüyor…', 'yedekalma' );
                $jobs[ $job_id ]['lock'] = time();
                update_option( 'yedekalma_local_jobs', $jobs, false );
                $__ts0 = Yedekalma_Rest_Bridge::tarama_sayaclari_public();
                $files = ( $component === 'all' || $component === 'files' ) ? Yedekalma_Rest_Bridge::collect_files_public() : [];
                $__bos = Yedekalma_Geri_Yukleme_Yardimci::tarama_ise_yaz( $jobs[ $job_id ], $__ts0, Yedekalma_Rest_Bridge::tarama_sayaclari_public(), $component, count( $files ) );   // WP-3903
                if ( $__bos !== '' ) { throw new \Exception( $__bos ); }
                if ( false === @file_put_contents( $listFile, wp_json_encode( Yedekalma_Fs_Guard::liste_kodla( $files ) ) ) ) { throw new \Exception( __( 'Yedeklenecek dosya listesi yazılamadı ya da okunamadı (geçici dizin temizlenmiş ya da disk/kota dolmuş olabilir). Eksik yedeği "tamamlandı" saymamak için işlem durduruldu — yedeği yeniden başlatın.', 'yedekalma' ) ); }   // LOGIC-2241 · WP-2805 bayt güvenli satır
                // AKIŞ YAZICI: arşiv dosyaya EKLENEREK yazılır (boş zip gerekmez); eski denemelerin artıklarını temizle.
                foreach ( [ $zipTmp, $zipTmp . '.cd', $zipTmp . '.cd.n' ] as $stale ) {
                    if ( file_exists( $stale ) ) { @unlink( $stale ); }
                }
                // BAŞKA işlerden kalan terk edilmiş artıkları da süpür: yeni bir yedek
                // başlıyorsa önceki denemelerin yarım arşivleri artık kullanılmayacaktır.
                // (WP-Cron durmuş sitelerde 6 saatlik nabız hiç çalışmayabilir — tek temizlik
                // fırsatı burasıdır. Kendi iş kimliğimize DOKUNULMAZ.)
                if ( function_exists( 'yedekalma_sweep_stale_temp' ) ) { yedekalma_sweep_stale_temp( $job_id ); }
                $total = count( $files );
                // TOPLAM BAYT: ilerleme "2400/9699 dosya" derken tek bir 900 MB'lik dosyada
                // dakikalarca aynı satırda kalıyordu ("dondu mu?"). Bayt bazlı ilerlemeyi de
                // gösterebilmek için listeyi bir kez stat'leyip toplamı saklıyoruz.
                $bytes_total = 0;
                foreach ( $files as $pair ) {
                    if ( is_array( $pair ) ) { $bytes_total += (int) @filesize( $pair[0] ); }
                }
                $jobs[ $job_id ]['phase'] = ( $component === 'db' || $total === 0 ) ? 'finalize' : 'files';
                $jobs[ $job_id ]['fi'] = 0;
                $jobs[ $job_id ]['total'] = $total;
                $jobs[ $job_id ]['bytes_total'] = $bytes_total;
                $jobs[ $job_id ]['bytes_done'] = 0;
                $jobs[ $job_id ]['current_file_size'] = 0;
                $jobs[ $job_id ]['progress_pct'] = 8;
                $jobs[ $job_id ]['current_file'] = '';
                /* translators: 1: file count, 2: human readable total size */
                $jobs[ $job_id ]['last_log'] = sprintf( __( 'Hazırlık tamam — %1$d dosya (%2$s) + veritabanı paketlenecek.', 'yedekalma' ), $total, size_format( $bytes_total ) );
                // ÖN DENETİM: yer yoksa binlerce dosyayı boşuna paketleyip sonlandırmada
                // "arşiv boş" demek yerine DAHA BAŞLAMADAN net söyle. Akış yazıcıda geçici
                // KOPYA tutulmadığı için artık ~2 kat değil, arşiv boyutu kadar yer yeterli
                // (%10 pay bırakıyoruz).
                // function_exists ŞART: disk_free_space bazı paylaşımlı hosting'lerde
                // disable_functions ile kaldırılmıştır ve "@" bunu bastırmaz (Error, warning
                // değil) → yedek TAM ORTASINDA fatal ile ölürdü. Yoksa ön denetimi atla.
                $freeTmp = function_exists( 'disk_free_space' ) ? @disk_free_space( $temp_dir ) : false;
                if ( false !== $freeTmp && $bytes_total > 0 && $freeTmp < $bytes_total * 1.1 ) {
                    throw new \Exception( sprintf(
                        /* translators: 1: needed space, 2: free space, 3: temp dir */
                        __( 'Yetersiz disk alanı: yedek için ~%1$s boş alan gerekiyor, kullanılabilir %2$s (%3$s). Hosting disk kotanızı artırın veya gereksiz dosyaları silin.', 'yedekalma' ),
                        size_format( (int) ( $bytes_total * 1.1 ) ),
                        size_format( (int) $freeTmp ),
                        $temp_dir
                    ) );
                }
                $jobs[ $job_id ]['stage'] = 'packing'; // 'preparing' takılı kalmasın
                $jobs[ $job_id ]['lock'] = 0; // kilidi bırak → sonraki adım (runner/poll) devam etsin
                update_option( 'yedekalma_local_jobs', $jobs, false );
                return [ 'state' => 'inprogress', 'progress_pct' => 8, 'files_total' => $total, 'files_done' => 0, 'bytes_total' => $bytes_total, 'bytes_done' => 0 ];
            }

            if ( $phase === 'files' ) {
                $files = Yedekalma_Arsiv_Yardimci::yedek_listesi_oku( $listFile, isset( $job['total'] ) ? $job['total'] : null, $sqlTmp );   // LOGIC-2241
                if ( null === $files ) { throw new \Exception( __( 'Yedeklenecek dosya listesi yazılamadı ya da okunamadı (geçici dizin temizlenmiş ya da disk/kota dolmuş olabilir). Eksik yedeği "tamamlandı" saymamak için işlem durduruldu — yedeği yeniden başlatın.', 'yedekalma' ) ); }
                $total = count( $files );
                $fi = (int) ( isset( $job['fi'] ) ? $job['fi'] : 0 );

                // KAYIP ARSIV DENETIMI: arsiv bir sekilde silinmisse (sunucu /tmp supurmesi,
                // disk/kota) sessizce SIFIRDAN baslayip eksik yedek uretmek yerine acik hata ver.
                if ( $fi > 0 && ! file_exists( $zipTmp ) ) {
                    throw new \Exception( sprintf(
                        /* translators: %d: files packed before the archive disappeared */
                        __( 'Yarım yedek arşivi kayboldu (%d dosya paketlenmişti). Geçici dizin sunucu tarafından temizlenmiş ya da disk/kota dolmuş olabilir. Yedeği yeniden başlatın.', 'yedekalma' ),
                        $fi
                    ) );
                }

                $zip = new Ya_Zip_Stream();
                if ( ! $zip->open( $zipTmp, false ) ) { throw new \Exception( $zip->lastError ); }

                $added      = 0;
                $batchBytes = 0;
                $last       = isset( $job['current_file'] ) ? $job['current_file'] : '';
                $lastSize   = isset( $job['current_file_size'] ) ? (int) $job['current_file_size'] : 0;
                $bytesTotal = isset( $job['bytes_total'] ) ? (int) $job['bytes_total'] : 0;
                $bytesDone  = isset( $job['bytes_done'] ) ? (int) $job['bytes_done'] : 0;
                // KENDINI ONARAN toplam: is bayt sayaci eklenmeden ONCE baslamissa toplam 0
                // kalir ve "1 MB / 0 B" gibi anlamsiz bir ilerleme cikardi.
                if ( $bytesTotal <= 0 ) {
                    foreach ( $files as $pair0 ) {
                        if ( is_array( $pair0 ) ) { $bytesTotal += (int) @filesize( $pair0[0] ); }
                    }
                    $jobs[ $job_id ]['bytes_total'] = $bytesTotal;
                }

                $sliceLog = [];
                $flushAt  = time() + 2;
                $breakOut = false;
                $failed   = '';
                while ( $fi < $total ) {
                    // DILIM BUTCESI ARTIK KUCUK VE SABIT. Eskiden dilim sonunda TUM arsiv
                    // yeniden yaziliyordu; yeniden-yazma sayisini dusurmek icin dilimi
                    // buyutmek zorundaydik ve tek istek dakikalarca surup wp-admin'i
                    // bekletiyordu. Akis yazicida dilim sonu MALIYETSIZ → kisa dilim =
                    // canli arayuz + dusuk PHP isci-yuvasi baskisi, HIZ KAYBI YOK.
                    if ( ( time() - $budget_start ) >= 6 || $added >= 800 || $batchBytes >= 64 * 1024 * 1024 ) { break; }
                    $pair = Yedekalma_Fs_Guard::liste_cifti( $files[ $fi ] );   // WP-2805: v2 + eski biçim
                    // === WP-818 (denetim 2026-08-22): IKI SESSIZ KAYIP YOLU SAYILIYOR =====
                    // (1) @is_readable() false -> dosya yedege HIC girmiyordu; sayac yok,
                    //     log yok. (2) addFile() false donup lastError'da "disk dolu"
                    //     GECMEZSE sessizce atlaniyordu — bu tam olarak Ya_Zip_Stream'in
                    //     $readError dalidir ve girdi arsivde NUL DOLGULU BOZUK KOPYA olarak
                    //     DURUR. Her iki durumda da is `status => 'success'` + SHA-256
                    //     damgasi aliyordu: arsiv "gecerli" aciliyor, eksikligi ancak GERI
                    //     YUKLEME GUNU anlasiliyor. Manuel yedeklerin TEK yolu burasi.
                    //
                    // REST ikizi bu iki durumu ZATEN kapatmisti (ya_note_unreadable,
                    // $ya_add_failed, faz logunda "N dosya arsive eklenemedi"). Duzeltme bu
                    // motora TASINMAMISTI — deponun "tekil duzeltme, sinifsal hata" ailesi.
                    if ( is_array( $pair ) && @is_readable( $pair[0] ) ) {
                        $fsz = (int) @filesize( $pair[0] );
                        if ( $zip->addFile( $pair[0], $pair[1] ) ) {
                            $last        = $pair[1];
                            $lastSize    = $fsz;
                            $batchBytes += $fsz;
                            $bytesDone  += $fsz;
                            $sliceLog[]  = [ $fi + 1, $pair[1], $fsz ];
                        } elseif ( ! empty( $zip->poisoned ) ) {
                            // ── WP-824 (denetim 2026-08-22): ALT DİZE ARAMA YERİNE DURUM BAYRAĞI ──
                            // Burada `strpos( $zip->lastError, 'disk dolu' )` vardı: zip
                            // zehirlenmesi HATA METNİ aranarak yakalanıyordu. REST köprüsü ise
                            // AYNI durumu `! empty( $zip->poisoned )` ile, yani bir DURUM
                            // BAYRAĞIYLA yakalıyor.
                            //
                            // Eski hâl bugün TESADÜFEN çalışıyordu: `poisoned = true` atayan
                            // beş yerin beşi de mesajında "disk dolu" geçiriyordu. Bir mesaj
                            // yeniden yazılsaydı yerel motor SESSİZCE devam edecek ve
                            // sonlandırma TAZE bir `new Ya_Zip_Stream()` ile yapıldığı için
                            // `finish()` BAŞARILI dönecekti → BKP-101'in tarif ettiği
                            // "geçerli görünen bozuk zip".
                            //
                            // Metin bir arayüz DEĞİLDİR; bayrak öyledir. İki motor artık aynı
                            // şeyi soruyor.
                            $failed = $zip->lastError !== '' ? $zip->lastError : 'arşiv zehirlendi (yazma hatası)';
                            break;
                        } else {
                            // Okuma/ekleme basarisiz ama disk dolu DEGIL: arsivde bozuk kopya.
                            $this->ya_kayip_dosya_not( $job_id, 'eklenemedi', (string) $pair[1] );
                        }
                    } else {   // WP-2805: çözülemeyen liste girdisi de sayılır
                        $this->ya_kayip_dosya_not( $job_id, 'okunamadi', is_array( $pair ) ? (string) $pair[1] : '(liste satırı çözülemedi)' );
                    }
                    $fi++; $added++;

                    if ( time() >= $flushAt ) {
                        $flushAt = time() + 2;
                        if ( get_transient( 'yedekalma_cancel_' . $job_id ) ) { $breakOut = true; break; }
                        $jobs[ $job_id ]['fi']                = $fi;
                        $jobs[ $job_id ]['bytes_done']        = $bytesDone;
                        $jobs[ $job_id ]['bytes_total']       = $bytesTotal;
                        $jobs[ $job_id ]['current_file']      = $last;
                        $jobs[ $job_id ]['current_file_size'] = $lastSize;
                        $jobs[ $job_id ]['progress_pct']      = $bytesTotal > 0
                            ? min( 92, 8 + (int) round( 84 * $bytesDone / $bytesTotal ) )
                            : ( $total > 0 ? min( 92, 8 + (int) round( 84 * $fi / $total ) ) : 92 );
                        $buf = $this->ya_push_log_lines( $jobs[ $job_id ], $this->ya_build_slice_lines( $sliceLog, $total ) );
                        if ( $buf ) {
                            $jobs[ $job_id ]['log_lines'] = $buf;
                            $jobs[ $job_id ]['log_seq']   = (int) $buf[ count( $buf ) - 1 ]['n'];
                            $jobs[ $job_id ]['last_log']  = (string) $buf[ count( $buf ) - 1 ]['t'];
                        }
                        $sliceLog = [];
                        $jobs[ $job_id ]['stage'] = 'packing';
                        $jobs[ $job_id ]['lock']  = time();   // kilidi TAZELE (birakma!)
                        update_option( 'yedekalma_local_jobs', $jobs, false );
                    }
                }
                // Dilim sonu: arsivi yalnizca BIRAK (yeniden yazma YOK, maliyet ~0).
                // WP-002 (denetim 2026-10-12): `suspend()` false = son tampon DISKE INMEDI, arsiv
                // ZEHIRLI. Donus okunmazsa asagida `fi` kalicilasir ve sonraki dilim kesik dosyaya
                // `offset = filesize` ile ekler (merkez dizin kuyrugu kaybolur → dosyalar sessizce
                // duser). Ilerleme YAZILMADAN dusulur.
                if ( ! $zip->suspend() ) {
                    throw new \Exception( '' !== (string) $zip->lastError ? (string) $zip->lastError : __( 'Arşiv dilimi diske yazılamadı (disk/kota dolu olabilir) — yedek TAMAMLANMADI.', 'yedekalma' ) );
                }

                if ( $breakOut ) { return $this->ya_backup_cancel_finish( $job_id ); }
                if ( '' !== $failed ) { throw new \Exception( $failed ); }

                $jobs[ $job_id ]['fi']                = $fi;
                $jobs[ $job_id ]['current_file']      = $last;
                $jobs[ $job_id ]['current_file_size'] = $lastSize;
                $jobs[ $job_id ]['bytes_done']        = $bytesDone;
                // Ilerleme yuzdesi BAYT bazli: 1 dev dosya ile 1 kucuk dosya ayni "adim" degil.
                $pct = $bytesTotal > 0
                    ? min( 92, 8 + (int) round( 84 * $bytesDone / $bytesTotal ) )
                    : ( $total > 0 ? min( 92, 8 + (int) round( 84 * $fi / $total ) ) : 92 );
                if ( $fi >= $total ) { $jobs[ $job_id ]['phase'] = 'finalize'; }
                $jobs[ $job_id ]['progress_pct'] = $pct;
                $buffer   = $this->ya_push_log_lines( $jobs[ $job_id ], $this->ya_build_slice_lines( $sliceLog, $total ) );
                $lastLine = $buffer ? $buffer[ count( $buffer ) - 1 ] : array( 'n' => 0, 't' => '' );
                $jobs[ $job_id ]['log_lines'] = $buffer;
                $jobs[ $job_id ]['log_seq']   = (int) $lastLine['n'];
                $jobs[ $job_id ]['last_log']  = (string) $lastLine['t'];
                $jobs[ $job_id ]['stage']     = 'packing';
                $jobs[ $job_id ]['lock']      = 0; // kilidi birak → sonraki dilim devam etsin
                update_option( 'yedekalma_local_jobs', $jobs, false );
                return [
                    'state'             => 'inprogress',
                    'progress_pct'      => $pct,
                    'files_total'       => $total,
                    'files_done'        => $fi,
                    'current_file'      => $last,
                    'current_file_size' => $lastSize,
                    'bytes_total'       => $bytesTotal,
                    'bytes_done'        => $bytesDone,
                    'log'               => (string) $lastLine['t'],
                    'logs'              => $buffer,
                    'stage'             => 'packing',
                ];
            }

            // finalize
            // SONLANDIRMA da sessizdi: veritabanını arşive ekleme + SHA-256 hesaplama büyük
            // yedekte dakikalar sürüyor ve ekranda hiçbir açıklama yoktu. Her adım ÖNCE duyurulur.
            $fzPublish = function ( $text, $stage ) use ( &$jobs, $job_id ) {
                $b = $this->ya_push_log_lines( $jobs[ $job_id ], [ $text ] );
                if ( $b ) {
                    $jobs[ $job_id ]['log_lines'] = $b;
                    $jobs[ $job_id ]['log_seq']   = (int) $b[ count( $b ) - 1 ]['n'];
                    $jobs[ $job_id ]['last_log']  = (string) $b[ count( $b ) - 1 ]['t'];
                }
                $jobs[ $job_id ]['stage'] = $stage;
                $jobs[ $job_id ]['lock']  = time();   // uzun adım boyunca kilit taze kalsın
                update_option( 'yedekalma_local_jobs', $jobs, false );
            };

            // SONLANDIRMA: veritabanı dökümünü ekle ve arşivi KAPAT (merkezi dizini yaz).
            // Akış yazıcıda bu adım artık tüm arşivi yeniden yazmaz — yalnızca dosyanın
            // sonuna dizin eklenir, maliyeti dosya sayısıyla orantılıdır (saniyeler).
            $zf = new Ya_Zip_Stream();
            if ( ! $zf->open( $zipTmp, false ) ) { throw new \Exception( $zf->lastError ); }
            if ( ( $component === 'all' || $component === 'db' ) && file_exists( $sqlTmp ) ) {
                $fzPublish( sprintf(
                    /* translators: %s: database dump size */
                    __( '⏳ Veritabanı dökümü arşive ekleniyor (%s)…', 'yedekalma' ),
                    size_format( (int) @filesize( $sqlTmp ) )
                ), 'db' );
                if ( ! $zf->addFile( $sqlTmp, 'database_backup.sql' ) ) {
                    $zf->suspend();
                    throw new \Exception( $zf->lastError );
                }
            }
            // 🔴 WP-001 (2026-09-09): DB'SİZ "TAM YEDEK" ARTIK ÜRETİLMEZ.
            // Döküm yoksa blok sessizce atlanıyor, arşiv `success` damgalanıyordu — müşteri
            // yeşil görür, arşiv açılır, İÇİNDE VERİTABANI YOKTUR (ürünün 1 no'lu hasar sınıfı).
            // WP-702 aynı kapıyı parçalı REST yolunda kurmuştu ve yorumu "doğrudan yol ZATEN
            // fail-closed" diyerek buraya kefil oluyordu; ölçüldü, kefalet yanlıştı.
            // Kaybolma yolu: `.tmp-db-*.sql` bir kez yazılır, mtime tazelenmez; 6 saati aşan koşuda süpürücü YALNIZ onu siler.
            // İki katman: (1) ucuz — döküm dosyası duruyor mu; (2) kesin — arşivde `has_db`.
            if ( ( $component === 'all' || $component === 'db' ) && ! file_exists( $sqlTmp ) ) {
                $zf->suspend();
                throw new \Exception( __( 'Veritabanı dökümü kayboldu (geçici dosya bulunamadı) — veritabanı olmadan "tam yedek" üretilmez. Hosting /tmp temizliği ya da 6 saatlik süpürücü silmiş olabilir; oturum sıfırlandı, yedek TAMAMLANMADI.', 'yedekalma' ) );
            }
            $fzPublish( __( '⏳ Arşiv sonlandırılıyor (içindekiler dizini yazılıyor)…', 'yedekalma' ), 'writing' );
            $zf->addFromString( '.yedekalma-backup.json', Yedekalma_Geri_Yukleme_Yardimci::arsiv_beyani( $component ) );   // WP-3804: önek beyanı (içerik sayacına GİRMEZ)
            if ( ! $zf->finish() ) { throw new \Exception( $zf->lastError ); }
            // WP-002 (denetim 2026-10-12): sonlandırılan arşiv HER bileşende doğrulanır — yalnız-dosya
            // yedeğinde bu kapı hiç yoktu. `ok` OKUNUR: `has_db` tek başına "arşiv açılıyor" demek değil.
            $__val = Yedekalma_Rest_Bridge::ya_validate_backup_file( $zipTmp );
            if ( empty( $__val['ok'] ) ) {
                throw new \Exception( sprintf(
                    /* translators: %s: validation error */
                    __( 'Üretilen arşiv doğrulanamadı: %s — yedek TAMAMLANMADI.', 'yedekalma' ),
                    isset( $__val['error'] ) ? (string) $__val['error'] : '?'
                ) );
            }
            if ( '' !== ( $__bos = Yedekalma_Geri_Yukleme_Yardimci::bos_dosya_yedegi_hatasi( $component, ! empty( $__val['has_files'] ), (int) ( $jobs[ $job_id ]['unreadable'] ?? 0 ) ) ) ) { throw new \Exception( $__bos ); }   // WP-3903: yalnız beyan
            if ( in_array( $component, [ 'all', 'db' ], true ) ) {
                if ( empty( $__val['has_db'] ) ) {
                    throw new \Exception( __( 'Arşivde veritabanı yok — veritabanı olmadan "tam yedek" üretilmez. Yedek TAMAMLANMADI.', 'yedekalma' ) );
                }
            }
            @unlink( $sqlTmp );
            @unlink( $listFile );
            clearstatcache();
            $size = (int) @filesize( $zipTmp );
            if ( $size < 100 ) {
                // TEŞHİS: "boş üretildi" tek başına hiçbir şey anlatmıyordu. En sık neden
                // geçici dizinde/hesapta DİSK-KOTA bitmesi. Kullanıcıya hangisi olduğunu
                // gösterecek veriyi ver.
                $freeTmp = function_exists( 'disk_free_space' ) ? @disk_free_space( $temp_dir ) : false;   // function_exists: yukarıdaki ön denetimle aynı gerekçe
                throw new \Exception( sprintf(
                    /* translators: 1: temp dir, 2: free space, 3: expected size */
                    __( 'Yedek arşivi boş üretildi. En olası neden: geçici dizinde yer/kota kalmamış olması. Geçici dizin: %1$s · boş alan: %2$s · beklenen arşiv: ~%3$s. Hosting disk kotanızı kontrol edin.', 'yedekalma' ),
                    $temp_dir,
                    ( false === $freeTmp ) ? __( 'okunamadı', 'yedekalma' ) : size_format( (int) $freeTmp ),
                    size_format( (int) ( isset( $jobs[ $job_id ]['bytes_done'] ) ? $jobs[ $job_id ]['bytes_done'] : 0 ) )
                ) );
            }
            $fzPublish( sprintf(
                /* translators: %s: archive size */
                __( '⏳ Bütünlük imzası hesaplanıyor (SHA-256, %s)… Yedeğin bozulmadığını bu imza kanıtlar.', 'yedekalma' ),
                size_format( $size )
            ), 'checksum' );
            $checksum = hash_file( 'sha256', $zipTmp );
            $rand = function_exists( 'wp_generate_password' ) ? wp_generate_password( 20, false, false ) : substr( md5( uniqid( '', true ) ), 0, 20 );
            $filename = 'yedekalma-backup-' . $job['type'] . '-' . date( 'Ymd-His', $job_id ) . '-' . $rand . '.zip';
            $finalPath = $backups_dir . '/' . $filename;
            @rename( $zipTmp, $finalPath );
            // === WP-818: EKSIK DOSYALAR SONUCA YAZILIR VE DAMGA AYRISIR =================
            // Yedek "basarili" damgasini eksik dosyalardan HABERSIZ aliyordu. Iki degisiklik:
            //  1) Sayaclar kayda gecer -> eksiklik GERI YUKLEME GUNU degil, BUGUN gorulur.
            //  2) Eksik varsa damga `success` degil `success_with_warnings`. Ayri bir damga
            //     sart: `success` gormek "her sey yedeklendi" demektir ve o cumle YANLIS
            //     olurdu. `failed` de yanlis olurdu — arsiv gercekten uretildi ve icindeki
            //     dosyalar geri yuklenebilir; tumden reddetmek elde olan kurtarmayi da atmak
            //     olurdu. Ucuncu bir durum, ucuncu bir ada ihtiyac duyar.
            $ya_okunamadi = isset( $jobs[ $job_id ]['unreadable'] ) ? (int) $jobs[ $job_id ]['unreadable'] : 0;
            $ya_eklenemedi = isset( $jobs[ $job_id ]['add_failed'] ) ? (int) $jobs[ $job_id ]['add_failed'] : 0;
            $ya_eksik = $ya_okunamadi + $ya_eklenemedi;

            $local_backups = get_option( 'yedekalma_local_backups', [] );
            $local_backups[] = [
                'id' => $job_id,
                'domain' => wp_parse_url( site_url(), PHP_URL_HOST ),
                'target_component' => $component,
                'started_at' => $job['started_at'],
                'completed_at' => current_time( 'mysql' ),
                'file_size' => $size,
                'status' => $ya_eksik > 0 ? 'success_with_warnings' : 'success',
                'unreadable' => $ya_okunamadi,
                'add_failed' => $ya_eklenemedi,
                'unreadable_list' => isset( $jobs[ $job_id ]['unreadable_list'] ) ? $jobs[ $job_id ]['unreadable_list'] : [],
                'add_failed_list' => isset( $jobs[ $job_id ]['add_failed_list'] ) ? $jobs[ $job_id ]['add_failed_list'] : [],
                'checksum_sha256' => $checksum,
                'storage_provider' => 'local',
                'filename' => $filename,
            ];
            update_option( 'yedekalma_local_backups', $local_backups, false );
            $jobs[ $job_id ]['progress_pct'] = 100;
            $jobs[ $job_id ]['state'] = 'completed';
            if ( $ya_eksik > 0 ) {
                // Uyari CANLI LOGA da yazilir: kullanici ekrani kapatmadan gorsun.
                $fzPublish( sprintf(
                    /* translators: 1: unreadable count, 2: add-failed count */
                    __( '⚠ UYARI: %1$d dosya OKUNAMADI, %2$d dosya arsive EKLENEMEDI — yedek EKSIK olabilir. Ayrintili liste yedek kaydinda.', 'yedekalma' ),
                    $ya_okunamadi, $ya_eklenemedi
                ), 'warning' );
            }
            /* translators: %s: backup size */
            $jobs[ $job_id ]['last_log'] = $ya_eksik > 0
                ? sprintf(
                    /* translators: 1: size, 2: unreadable count, 3: add-failed count */
                    __( 'Tamamlandi (UYARILI) — arsiv boyutu: %1$s · okunamayan: %2$d · eklenemeyen: %3$d', 'yedekalma' ),
                    size_format( $size ), $ya_okunamadi, $ya_eklenemedi
                )
                : sprintf( __( 'Tamamlandı — arşiv boyutu: %s', 'yedekalma' ), size_format( $size ) );
            $jobs[ $job_id ]['lock'] = 0;
            update_option( 'yedekalma_local_jobs', $jobs, false );
            delete_option( 'yedekalma_active_job' ); // bitti → otomatik sürdürme hedefi kalmasın
            return [ 'state' => 'completed', 'progress_pct' => 100 ];
        } catch ( \Throwable $e ) {
            // TEMİZLİK YALNIZ GÜVENLİYSE: eskiden her hatada $zipTmp siliniyordu. Paketleme
            // (files) sürerken hata alan İKİNCİ bir sürücü, BİRİNCİ sürücünün hâlâ yazdığı
            // sağlam arşivi siliyordu → birinci sürücü sonlandırmada "arşiv boş" diyordu.
            // Yarım arşiv zaten iş 'failed' olduğunda bir daha kullanılmaz; geçici dizin
            // temizliğini işletim sistemine/sonraki denemeye bırakmak veri kaybından iyidir.
            $safeToPurge = ( $phase !== 'files' );
            if ( file_exists( $sqlTmp ) ) { @unlink( $sqlTmp ); }
            if ( $safeToPurge && file_exists( $zipTmp ) ) { @unlink( $zipTmp ); }
            if ( $safeToPurge && file_exists( $zipTmp . '.cd' ) ) { @unlink( $zipTmp . '.cd' ); }
            if ( $safeToPurge && file_exists( $zipTmp . '.cd.n' ) ) { @unlink( $zipTmp . '.cd.n' ); }
            if ( $safeToPurge && file_exists( $listFile ) ) { @unlink( $listFile ); }
            $jobs[ $job_id ]['state'] = 'failed';
            $jobs[ $job_id ]['error'] = $e->getMessage();
            $jobs[ $job_id ]['last_log'] = $e->getMessage();
            $jobs[ $job_id ]['lock'] = 0;
            update_option( 'yedekalma_local_jobs', $jobs, false );
            delete_option( 'yedekalma_active_job' );
            return [ 'state' => 'failed', 'progress_pct' => 0, 'message' => $e->getMessage() ];
        }
    }

    /**
     * Kullanıcı "İptal Et" → devam eden yerel yedeği durdur. Yarış-koşuluna dayanıklı olması için
     * AYRI bir transient işaretlenir (ya_backup_step her adımda taze okur; jobs option'ının runner
     * tarafından yazılmasıyla ezilmez). Ayrıca hemen bir temizleme DENENİR — runner o an bir adımın
     * ortasında değilse yarım arşiv/temp anında silinir; ortasındaysa bir sonraki adım transient'i
     * görüp temizler (runner döngüsü 'cancelled'da kırılır).
     */
    public function ajax_cancel_backup() {
        $this->check_perm();
        $job_id = isset( $_POST['job_id'] ) ? (int) $_POST['job_id'] : 0;
        if ( $job_id <= 0 ) {
            $job_id = (int) get_option( 'yedekalma_active_job', 0 );
        }
        if ( $job_id <= 0 ) {
            wp_send_json_success( [ 'ok' => true, 'note' => 'no_active_job' ] );
        }
        // İptal bayrağı (1 saat TTL — iş bitince/expire olunca kendiliğinden düşer). SİLİNMEZ ki
        // hâlâ bir adımın ortasındaki runner sonraki turda görüp dursun.
        set_transient( 'yedekalma_cancel_' . $job_id, 1, HOUR_IN_SECONDS );
        // En iyi çaba hızlı temizlik (runner kilitte değilse anında etki eder). transient'i SİLMEZ.
        $this->ya_backup_cancel_finish( $job_id );
        wp_send_json_success( [ 'ok' => true, 'state' => 'cancelled' ] );
    }

    /**
     * İptal edilen yerel yedeğin yarım artefaktlarını temizler ve işi 'cancelled' işaretler.
     * İdempotenttir (birden çok kez çağrılabilir). İptal transient'ini SİLMEZ — bilerek TTL ile
     * düşmesine bırakılır (mid-step runner'ın ezmesine karşı koruma).
     */
    private function ya_backup_cancel_finish( $job_id ) {
        $job_id   = (int) $job_id;
        // SEC-003 (2026-08-19): artefaktlar artık ya_temp_dir() altında üretiliyor; temizlik
        // HER İKİ tabanı da okumak zorunda, yoksa eski sürümde başlamış (ya da tmp'ye düşmüş)
        // bir işin yarım DB dökümü diskte kalır — iptal edildiği hâlde temizlenmemiş olur.
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        $bases = [ Yedekalma_Rest_Bridge::ya_temp_dir() ];
        $sys   = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
        if ( $sys ) { $bases[] = $sys; }
        $bases = array_values( array_unique( array_filter( $bases ) ) );
        $__j   = get_option( 'yedekalma_local_jobs', [] );   // WP-007: belirteçli adlar
        $tmpAd = ( empty( $__j[ $job_id ]['tmp_tok'] ) ? '' : $__j[ $job_id ]['tmp_tok'] . '-' ) . $job_id;
        foreach ( $bases as $temp_dir ) {
            // Akış yazıcının (Ya_Zip_Stream) YAN DOSYALARI da silinir: '<zip>.cd' merkezi
            // dizini, '<zip>.cd.n' ise kayıt sayısını tutar. Süpürücü (yedekalma.php:218)
            // bu ikisini zaten tanıyor ama 6 saat TTL bekler; artefaktlar artık
            // uploads/<yedek klasörü>/.tmp altında, yani MÜŞTERİNİN KOTASINDA duruyor.
            // İptalde .zip silinip yan dosyaları bırakmak ayrıca tutarsız bir durum bırakır.
            foreach ( [ '.tmp-db-' . $tmpAd . '.sql', '.tmp-full-' . $tmpAd . '.zip',
                        '.tmp-full-' . $tmpAd . '.zip.cd', '.tmp-full-' . $tmpAd . '.zip.cd.n',
                        '.tmp-list-' . $tmpAd . '.json' ] as $f ) {
                $p = rtrim( str_replace( chr( 92 ), '/', $temp_dir ), '/' ) . '/' . $f;
                if ( file_exists( $p ) ) { @unlink( $p ); }
            }
        }
        $jobs = get_option( 'yedekalma_local_jobs', [] );
        if ( isset( $jobs[ $job_id ] ) ) {
            $jobs[ $job_id ]['state']    = 'cancelled';
            $jobs[ $job_id ]['lock']     = 0;
            $jobs[ $job_id ]['last_log'] = __( 'Yedekleme iptal edildi.', 'yedekalma' );
            update_option( 'yedekalma_local_jobs', $jobs, false );
        }
        delete_option( 'yedekalma_active_job' );
        return [ 'state' => 'cancelled', 'progress_pct' => 0, 'message' => __( 'Yedekleme iptal edildi.', 'yedekalma' ) ];
    }

    // ══ DEAD-622 (denetim 2026-08-29): `ajax_features_get()` + `ajax_features_save()` KALDIRILDI ══
    // NE YANLIŞTI: iki AJAX gövdesi de (162 satır) ÇAĞIRANSIZDI. DEAD-607 "Yedekleme Ayarları"
    // ekranını ve onun iki jQuery göndericisini kaldırınca `features_save`in TEK çağıranı gitti;
    // `features_get`in ise DEAD-607'den ÖNCE de çağıranı yoktu (silinen JS bloklarında bile
    // geçmiyor). NEDEN ÖYLE OLMUŞ: DEAD-607 uçları BİLEREK bıraktı (nonce + `manage_options`
    // korumalı oldukları için acil değildi) ve ayrı madde açılmasını istedi — bu o madde.
    // Kod: `sil/dead-622-wp-oksuz-features-ajax-uclari-2026-08-29/ajax_features-uclari.php.txt`.
    // GERİ ALINIRSA: bu iki gövdeyi geri koymak TEK BAŞINA hiçbir şey çalıştırmaz — kayıtları
    // (`register_ajax`/`add_action` listesi), `render_features()`i, `admin/views/features.php` + `local-features.php`yi
    // ve iki JS göndericisini de `sil/dead-607-.../` altından geri getirmek gerekir.
    // BU BLOKLA BİRLİKTE ÖLMEYENLER (ölçüldü, yanlış temizlik yapılmasın):
    //   · `ya_get_next_cron_timestamp()` — Pro cron hâlâ çağırıyor (`ya_pro_sync_cron()` içindeki
    //     üç `wp_schedule_event()` çağrısı);
    //     tanımı `yedekalma.php:1206`. Bu blokta iki kullanımı vardı, ikisi de burada ölüyor.
    //   · `GET /api/plugin/config` — `includes/class-backup-trigger.php:81` ve
    //     `client_agent/run.php:2686` çekiyor.
    //   · `POST /api/plugin/config` — eklenti tarafındaki TEK istemcisi buydu, ama backend
    //     rotası (`backend/src/routes.php:694`) `backend/public/openapi.yaml:6054`te YAYINLI
    //     dış yüzeydir ve `PluginAgentTokenScopeCoverageTest:499` kapsam beyanıdır
    //     → BU MADDEDE DOKUNULMADI.
    // BU BLOKLA BIRLIKTE OKSUZ KALANLAR (DEAD-622 uygulama-sonrasi dogrulamasi, 2026-08-29):
    //   Yukaridaki "olmeyenler" listesi NE YASIYOR sorusunu cevapliyordu; NE OLDU sorusunu
    //   cevaplamiyordu. Silinen `ajax_features_save()` yerel dali, eklentideki TEK yerdi ki
    //   `yedekalma_local_cron_file_backup_event` ve `yedekalma_local_cron_db_backup_event`
    //   olaylarini `wp_schedule_event()` ile KURUYORDU. OLCUM (temiz agac):
    //     grep -rn 'wp_schedule_event' plugin/wordpress/yedekalma/
    //       -> geriye YALNIZ heartbeat (`yedekalma.php` `yedekalma_heartbeat_event` kaydi) + uc Pro olayi (`:1405/1409/1413`) kaldi.
    //   Yani TEMIZ bir kurulumda su zincir artik HIC tetiklenemez:
    //     `yedekalma.php` iki `add_action` (`yedekalma_local_cron_{file,db}_backup_event`) -> `run_local_cron_file_backup()` /
    //     `run_local_cron_db_backup()` (`:785-791`) -> `run_local_cron_backup_by_type()` (`:793`).
    //   Ustelik o metot `local_{files|db}_backup_frequency` ANAHTARLARINI OKUR; bu anahtarlari
    //   yazan kod artik YOKTUR (grep 'local_db_backup_frequency' plugin/ -> yalniz BU yorum; 0 kod satiri) — yani
    //   "yazilmadan okunan deger" sinifina girdi.
    //   ⚠ AYRICA (DEAD-622'den ONCE de vardi, BU MADDEDE DUZELTILMEDI): anahtar adlari zaten
    //     AYRISIKTI. Silinen yazici `local_file_backup_frequency` (TEKIL) yaziyordu; okuyucu
    //     `$type='files'` ile `local_files_backup_frequency` (COGUL) ariyor. Yani dosya dalinin
    //     yerel cron'u ESKIDEN DE her kosuda erken donuyordu. Bunu duzeltmek zincire yeniden
    //     HAYAT VERIRDI — kapsam disi, ayri madde ister.
    //   NEDEN SILINMEDI: eski surumlerden guncellenen kurulumlarda bu iki olay WP-Cron
    //   tablosunda ZATEN kayitli olabilir; handler'i simdi kaldirmak, kayitli olayi tetiklenip
    //   hicbir sey yapmayan bir kancaya cevirir. Suren yedeklerin sessizce durmamasi icin
    //   handler'lar BILEREK birakildi. `Yedekalma_Plugin::on_deactivate()` ve
    //   `uninstall.php`'nin `wp_clear_scheduled_hook(...)` blogu ikisini de zaten supuruyor.
    //   (QA-205 dersi, denetim 2026-09-09: buraya SATIR NUMARASI yazmayin — capa dosya
    //    buyudukce sessizce bayatlar; sembol adi bayatlamaz.)
    //   ⚠ SUPURULMEYEN TEK ARTIK: silinen dal `wp_clear_scheduled_hook(
    //     'yedekalma_local_cron_backup_event' )` (ESKI, tekil olay) cagirisini da tasiyordu ve
    //     o cagiri BASKA HICBIR YERE TASINMADI — bugun bu ad depoda hicbir dosyada gecmiyor.
    //     Etkisi dusuk (handler'i da yok; tetiklenirse bos kancadir), ama `on_deactivate()`
    //     diger eski olaylari (`yedekalma_instant_backup_event`, `yedekalma_config_sync_event`)
    //     acikca supurdugu icin bunun listede OLMAMASI bir tutarsizliktir.
    //   GERI ALINIRSA: bu notu silmek, okuyucuya "olmeyenler" listesini TAM sanip yukaridaki
    //   zinciri guvenle temizleyebilecegini dusundurur — oysa legacy kurulumlarda calisiyor.



    public function ajax_disconnect() {
        $this->check_perm();
        $auth = new Yedekalma_Auth();
        if ( $auth->has_token() ) {
            $client = new Yedekalma_Api_Client( $auth );
            $client->post( '/api/plugin/disconnect', [
                'site_url' => Yedekalma_Domain_Detector::normalize_url( site_url() ),
                'reason'   => 'user_disconnected_from_admin',
            ] );
        }
        $auth->reset();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        unset( $opt['local_mode'] );
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );
        delete_option( 'yedekalma_local_backups' );
        delete_option( 'yedekalma_local_jobs' );
        wp_send_json_success( [ 'message' => __( 'Bağlantı kesildi.', 'yedekalma' ) ] );
    }

    public function ajax_reactivate_domain() {
        $this->check_perm();
        $auth = new Yedekalma_Auth();
        if ( ! $auth->has_token() ) {
            wp_send_json_error( [ 'message' => __( 'Önce token girin.', 'yedekalma' ) ], 400 );
        }
        $client = new Yedekalma_Api_Client( $auth );
        $r = $client->post( '/api/plugin/reactivate', [
            'site_url' => Yedekalma_Domain_Detector::normalize_url( site_url() ),
        ] );
        if ( ! $r['ok'] ) {
            wp_send_json_error( [
                'message' => isset( $r['body']['message'] ) ? $r['body']['message'] : __( 'Aktifleştirme başarısız.', 'yedekalma' ),
                'code'    => $r['code'],
            ], $r['code'] ?: 500 );
        }
        $auth->clear_status_cache();
        wp_send_json_success( [ 'message' => __( 'Site başarıyla aktifleştirildi.', 'yedekalma' ) ] );
    }

    public function ajax_delete_backups() {
        $this->check_perm();
        $ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) $_POST['ids'] ) : [];
        if ( empty( $ids ) ) {
            wp_send_json_error( [ 'message' => __( 'Silinecek yedek seçilmedi.', 'yedekalma' ) ], 400 );
        }

        $local_backups = get_option( 'yedekalma_local_backups', [] );
        if ( ! is_array( $local_backups ) ) {
            $local_backups = [];
        }

        // NOT: burada eskiden ham wp_upload_dir() ile bir $backups_dir hesaplanıyordu ama
        // HİÇ KULLANILMIYORDU — silme, kayıt başına ya_resolve_backup_path() ile çözülen
        // mutlak yolu kullanır. Ölü satır kaldırıldı (canlı olay 2026-08-17/18: yedek
        // klasörünün tabanı DAİMA doğrulanmış kaynaktan gelmeli, ham basedir kalmamalı).
        $local_deleted_count = 0;
        $cloud_deleted_count = 0;
        
        $auth = new Yedekalma_Auth();
        $client = null;
        if ( $auth->has_token() ) {
            $client = new Yedekalma_Api_Client( $auth );
        }

        $errors = [];
        $local_changed = false;

        // ═══ "DİSKTE BULUNDU" SATIRLARI HİÇ SİLİNEMİYORDU (2026-08-17) ═══
        //
        // Liste iki kaynağı birleştirir: `yedekalma_local_backups` seçeneği (kayıtlı) ve `ya_discover_disk_backups()`
        // disk taraması ("Diskte bulundu" rozeti). Tarama satırlarına DOSYANIN mtime'ından türetilen SANAL bir id
        // verilir (`'id' => (int) @filemtime($rp)`) ve bu satırlar seçeneğe YAZILMAZ.
        //
        // Silme döngüsü yalnız seçeneğe bakıyordu; bulamayınca satırı BULUT yedeği sanıp panele `DELETE
        // /api/backups/<mtime>` gönderiyordu. Panel böyle bir id tanımadığı için istek hata dönüyor, satır listede
        // kalıyor ve kullanıcı "siliniyor..." ekranında kalıyordu. Yani disk taramasıyla bulunan HİÇBİR yedek bu
        // ekrandan silinemiyordu — dosya var olsa da olmasa da.
        //
        // Tarama yalnız GEREKİRSE ve YALNIZ BİR KEZ yapılıyor (disk glob'u pahalıdır).
        $disk_rows = null;

        foreach ( $ids as $id ) {
            $is_local_backup = false;
            foreach ( $local_backups as $index => $b ) {
                if ( (int)$b['id'] === $id ) {
                    $is_local_backup = true;
                    // Delete local file on disk (panel modülü klasöründeki arşivler de olabilir)
                    $filepath = $this->ya_resolve_backup_path( $b );
                    // İDEMPOTENS: dosya YOKSA bu bir hata DEĞİLDİR — hedef zaten gerçekleşmiş.
                    // Kullanıcı arşivi FTP ile elle silmiş olabilir (canlıda tam bu oldu). O
                    // durumda kaydı da kaldırmak SİLME işleminin amacıdır; "bulunamadı" deyip
                    // kaydı bırakmak kullanıcıyı listeyi hiç temizleyemez hâle sokuyordu.
                    if ( '' !== $filepath && file_exists( $filepath ) ) {
                        if ( ! @unlink( $filepath ) ) {
                            // Gerçek hata: dosya VAR ama silinemedi (izin/kilit). Bunu sessizce
                            // başarı saymak yanlış olur — kayıt kalkar, dosya diskte kalır.
                            $errors[] = sprintf( '#%d: %s', $id, __( 'Dosya diskte var ama silinemedi (izin veya kilit).', 'yedekalma' ) );
                            break;
                        }
                    }
                    unset( $local_backups[$index] );
                    $local_deleted_count++;
                    $local_changed = true;
                    break;
                }
            }

            if ( ! $is_local_backup ) {
                // Seçenekte yok -> "Diskte bulundu" satırı olabilir. Taramada ara.
                if ( null === $disk_rows ) {
                    $disk_rows = [];
                    foreach ( (array) $this->ya_discover_disk_backups( $local_backups ) as $dr ) {
                        if ( isset( $dr['id'] ) ) { $disk_rows[ (int) $dr['id'] ] = $dr; }
                    }
                }
                if ( isset( $disk_rows[ $id ] ) ) {
                    // Yol ÇÖZÜMÜ ya_resolve_backup_path ile: kayıtlı yolun izinli bir kökün
                    // ALTINDA olduğunu doğrular (path traversal koruması) — sanal id ile
                    // gelen bir satırda bu doğrulama vazgeçilmezdir.
                    $filepath = $this->ya_resolve_backup_path( $disk_rows[ $id ] );
                    if ( '' === $filepath ) {
                        $errors[] = sprintf( '#%d: %s', $id, __( 'Dosya yolu izinli yedek klasörlerinin altında değil - güvenlik gereği silinmedi.', 'yedekalma' ) );
                        continue;
                    }
                    if ( file_exists( $filepath ) && ! @unlink( $filepath ) ) {
                        $errors[] = sprintf( '#%d: %s', $id, __( 'Dosya diskte var ama silinemedi (izin veya kilit).', 'yedekalma' ) );
                        continue;
                    }
                    // Dosya yoktu ya da silindi -> her iki hâlde hedef gerçekleşti.
                    // Seçeneğe hiç yazılmadıkları için kaldırılacak KAYIT yok; satır bir
                    // sonraki listede taramada bulunamayacağı için kendiliğinden düşer.
                    $local_deleted_count++;
                    continue;
                }

                // If cloud backup, send API request
                if ( $client ) {
                    $r = $client->delete( '/api/backups/' . $id );
                    $body_status = isset( $r['body']['status'] ) ? (string) $r['body']['status'] : '';
                    $http = isset( $r['code'] ) ? (int) $r['code'] : 0;
                    if ( ! empty( $r['ok'] ) && 'success' === $body_status ) {
                        $cloud_deleted_count++;
                    } elseif ( 404 === $http ) {
                        // İDEMPOTENS (bulut tarafı): panelde böyle bir kayıt yok -> zaten
                        // silinmiş. Bunu hata saymak kullanıcının listeyi temizlemesini
                        // engelliyordu; oysa istenen son durum SAĞLANMIŞ durumda.
                        $cloud_deleted_count++;
                    } else {
                        $err = isset( $r['body']['message'] ) ? $r['body']['message'] : ( $r['error'] ?? __( 'Bilinmeyen hata.', 'yedekalma' ) );
                        $errors[] = sprintf( '#%d: %s', $id, $err );
                    }
                } else {
                    $errors[] = sprintf( '#%d: %s', $id, __( 'Bulut bağlantısı yok.', 'yedekalma' ) );
                }
            }
        }

        if ( $local_changed ) {
            update_option( 'yedekalma_local_backups', array_values( $local_backups ), false );
        }

        $success_total = $local_deleted_count + $cloud_deleted_count;
        if ( $success_total > 0 || empty( $errors ) ) {
            $msg = sprintf( __( '%d adet yedek başarıyla silindi.', 'yedekalma' ), $success_total );
            // ── PANELDEKİ KAYIT AYRI BİR ŞEYDİR ──
            // Burada silinen, BU SUNUCUDAKİ dosyadır. yedekalma.com panelinde o yedeğin
            // kaydı ayrıca durur; panel hedefteki dosyaları KENDİSİ silmez (yedeğin
            // yanlışlıkla yok edilmemesi için bilinçli kural), kaydı ancak dosya gerçekten
            // gittikten sonra kaldırır. Kullanıcı bu iki adımı bilmezse panelde duran kaydı
            // "silinmedi mi?" diye yorumluyordu — sırayı açıkça söylüyoruz.
            if ( $local_deleted_count > 0 ) {
                $msg .= ' ' . __( 'Bu sunucudaki dosya silindi. yedekalma.com panelinizde bu yedeğin kaydı hâlâ görünüyorsa, artık oradan da kaldırabilirsiniz (panel hedefinizdeki dosyaları kendisi silmez).', 'yedekalma' );
            }
            if ( ! empty( $errors ) ) {
                $msg .= ' ' . sprintf( __( 'Silinemeyenler: %s', 'yedekalma' ), implode( ', ', $errors ) );
            }
            wp_send_json_success( [ 'message' => $msg ] );
        } else {
            wp_send_json_error( [ 'message' => sprintf( __( 'Silme başarısız: %s', 'yedekalma' ), implode( ', ', $errors ) ) ] );
        }
    }

    public function ajax_restore_backup() {
        $this->check_perm();
        $id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
        $mode = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : 'all';
        $provider = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';

        if ( $id <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz yedek ID.', 'yedekalma' ) ], 400 );
        }
        // ── WP-505 (denetim 2026-08-18): BİLİNMEYEN MOD REDDEDİLİR ──────────────────────
        // Eskiden bilinmeyen mod sessizce 'all'a düşüyordu — yani EN YIKICI seçeneğe.
        // REST ikizi (`class-rest-bridge.php` ep_direct_restore) aynı durumda isteği
        // REDDEDİYOR ve gerekçesini yorumda yazıyor: "sessizce 'all'a düşmek = en yıkıcı
        // seçenek". İki dal aynı akışı besliyordu; biri fail-closed, diğeri fail-open'dı.
        if ( ! in_array( $mode, [ 'all', 'files', 'db', 'email' ], true ) ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz geri yükleme modu.', 'yedekalma' ) ], 400 );
        }
        // WP-4001: yedek başlatan uçtaki koruma geri yükleyen uçta da — parçalı yedeğin iki
        // dilimi arasında flock BOŞTUR; yalnız kilide bakmak tutarsız bir arşiv üretirdi.
        $mesgul = $this->ya_backup_in_progress();
        if ( $mesgul !== '' ) {
            wp_send_json_error( [ 'message' => $mesgul, 'code' => 'backup_in_progress' ], 409 );
        }

        $auth = new Yedekalma_Auth();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $is_local = $this->ya_is_local();

        if ( $provider === 'local' || $is_local ) {
            $local_backups = get_option( 'yedekalma_local_backups', [] );
            $found = null;
            foreach ( $local_backups as $b ) {
                if ( (int)$b['id'] === $id ) {
                    $found = $b;
                    break;
                }
            }
            if ( ! $found ) {
                wp_send_json_error( [ 'message' => __( 'Yerel yedek bulunamadı.', 'yedekalma' ) ], 404 );
            }

            // ── ÖNCEKİ DÖNEM ARŞİVİ → AYRI ONAY (1.59.6, 2026-08-22) ────────────────────
            // Bu arşiv, site BAŞKA bir Yedekalma hesabına bağlıyken alınmış. Geri yüklemek siteyi ÖNCEKİ SAHİBİN verisiyle
            // ezer — kullanıcı hesapları, müşteri kayıtları, siparişler dahil. Yani mevcut sahibin kendi içeriği gider ve
            // yerine ona ait OLMAYAN kişisel veri gelir.
            //
            // Bugüne dek bu, sıradan bir geri yükleme gibi tek tıkla yapılabiliyordu; hiçbir yerde "bu senin yedeğin değil"
            // denmiyordu. Rozet (liste ekranı) uyarır ama rozet OKUNMAYABİLİR — yıkıcı ve geri alınamaz bir işlem, okunması
            // ZORUNLU bir kapı hak eder.
            //
            // FAIL-CLOSED: onay gelmediyse iş YAPILMAZ. `confirm_prev_era` alanı yalnız kullanıcı uyarıyı görüp kabul
            // ettiğinde gönderilir. Damga yoksa `ya_onceki_donem_mi` daima false döner ve bu kapı hiç devreye girmez — yani
            // normal kullanıcı bu ekranı hiç görmez.
            if ( $this->ya_onceki_donem_mi( $found ) && empty( $_POST['confirm_prev_era'] ) ) {
                wp_send_json_error( [
                    'code'    => 'prev_era',
                    'message' => __( 'Bu arşiv, siteniz başka bir Yedekalma hesabına bağlıyken alınmış. Geri yüklerseniz sitenizin şu anki içeriği ÖNCEKİ SAHİBİN verisiyle değiştirilir — kullanıcı hesapları ve müşteri kayıtları dahil. Devam etmek istediğinizden emin misiniz?', 'yedekalma' ),
                ], 409 );
            }

            // Disk taramasıyla bulunan yedekler eklenti klasörü DIŞINDA (panel modülünün
            // backups/ ağacında) olabilir → yol kayıttan çözülür, kök doğrulaması yapılır.
            $filepath = $this->ya_resolve_backup_path( $found );

            if ( '' === $filepath || ! file_exists( $filepath ) ) {
                wp_send_json_error( [ 'message' => __( 'Yerel yedek dosyası diskte bulunamadı.', 'yedekalma' ) ], 404 );
            }

            if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
                require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
            }

            // ── Geri yükleme ÖN DENETİMİ: arşiv bozuk/eksik mi? (üzerine yazmadan önce) ──
            $expected = isset( $found['checksum_sha256'] ) ? (string) $found['checksum_sha256'] : '';
            $val = Yedekalma_Rest_Bridge::ya_validate_backup_file( $filepath, $expected );
            if ( empty( $val['ok'] ) ) {
                wp_send_json_error( [ 'message' => __( 'Geri yükleme durduruldu — yedek dosyası doğrulanamadı: ', 'yedekalma' )
                    . ( isset( $val['error'] ) ? $val['error'] : __( 'bilinmeyen hata.', 'yedekalma' ) ) ], 400 );
            }
            // Seçilen bölüm ile arşif içeriği uyumlu mu? (yanlış yedekle boş restore önlenir)
            if ( $mode === 'db' && isset( $val['has_db'] ) && ! $val['has_db'] ) {
                wp_send_json_error( [ 'message' => __( 'Seçtiğiniz yedek veritabanı içermiyor; "Sadece Veritabanı" geri yüklenemez.', 'yedekalma' ) ], 400 );
            }
            if ( $mode === 'files' && isset( $val['has_files'] ) && ! $val['has_files'] ) {
                wp_send_json_error( [ 'message' => __( 'Seçtiğiniz yedek site dosyası içermiyor; "Sadece Dosyalar" geri yüklenemez.', 'yedekalma' ) ], 400 );
            }

            $lck = isset( $found['checksum_sha256'] ) ? (string) $found['checksum_sha256'] : '';
            $wpTicket = [
                'mode' => $mode,
                'checksum' => $lck,
                'layers' => [
                    [
                        'local_file' => $filepath,
                        'checksum' => $lck,
                    ],
                ],
            ];

            $this->ya_finish_restore( $this->ya_call_direct_restore( $wpTicket ) );
            return;
        }

        $client = new Yedekalma_Api_Client( $auth );

        // 1) Merkezi SaaS'tan restore-ticket isteyelim
        $r = $client->get( '/api/plugin/backup/' . $id . '/restore-ticket' );
        if ( empty( $r['ok'] ) || empty( $r['body']['status'] ) || $r['body']['status'] !== 'success' || empty( $r['body']['data'] ) ) {
            $msg = isset( $r['body']['message'] ) ? $r['body']['message'] : ( $r['error'] ?? __( 'Yedek indirme bilgileri alınamadı.', 'yedekalma' ) );
            wp_send_json_error( [ 'message' => $msg ], 400 );
        }

        $wpTicket = $r['body']['data'];
        $checksum = isset( $wpTicket['checksum'] ) ? $wpTicket['checksum'] : '';

        // 2) Kendi REST bridge endpoint'imizi çağırarak restore işlemini tetikleyelim.
        // BKP-509: sınıf yüklemesi + kimlik başlığı artık sarmalayıcının işi (ya_call_direct_restore).
        $this->ya_finish_restore( Yedekalma_Geri_Yukleme_Yardimci::panel_uyarilarini_ekle( $this->ya_call_direct_restore( array_merge( $wpTicket, [
            'mode' => $mode,
            'checksum' => $checksum,
        ] ) ), $r['body'] ) );   // RST-3811: panelin bilet uyarısı (silme listesi reddi) sonuçta görünür
    }

    /**
     * ═══ BKP-509 (denetim 2026-08-18): DAHİLİ /direct-restore ÇAĞRISININ TEK KAPISI ═══
     *
     * `authed()` sırrı YALNIZCA `X-Yedekalma-Secret` HEADER'ından okur (2026-07-27'de
     * query/param fallback'i bilerek kaldırıldı: `pull_secret` RCE-eşdeğeri yetki taşır ve
     * erişim loglarına düşmesi kabul edilemez). `4624cfba` bu düzeltmeyi yaparken başlığı
     * `ajax_restore_backup()` içindeki İKİ çağrıdan yalnız BİRİNE (yerel dal) ekledi.
     *
     * SONUÇ: wp-admin'den BULUT yedeğini geri yükleme HER ZAMAN `403 forbidden` döndü —
     * yani felaket anında müşterinin ilk basacağı düğme ölüydü. Yerel yedekle test eden
     * kimse bunu göremezdi (yerel dal çalışıyordu).
     *
     * Bu deponun baskın hata sınıfı: TEKİL DÜZELTME / SINIFSAL HATA. Kalıcı çözüm, iki
     * çağrıyı tek kapıya indirmektir — ikinci bir çağrı yeri eklenirse başlığı unutmak
     * ARTIK MÜMKÜN DEĞİL. Yeni bir dahili çağrı gerekirse bu metodu kullanın, `WP_REST_Request`
     * elle KURMAYIN.
     *
     * @param array $ticket direct-restore gövdesi (mode/checksum/layers/…)
     * @return array uç yanıtı (dizi)
     */
    private function ya_call_direct_restore( array $ticket ) {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        // ── WP-501'İN İKİNCİ YARISI (denetim 2026-08-19) ────────────────────────
        // "wp-config.php / .htaccess / .user.ini dosyalarını da geri yükle" onay kutusu
        // BURADA okunur — iki bilet kurma dalının (yerel / bulut) içinde DEĞİL. Gerekçe
        // BKP-509 ile aynı: `X-Yedekalma-Secret` başlığı iki çağrı yerinden yalnız birine
        // eklendiği için BULUT geri yüklemesi aylarca 403 döndü. Aynı hatayı tekrarlamamak
        // için istek-kapsamlı her alan tek kapıda toplanır; yeni bir dal eklendiğinde
        // unutulması MÜMKÜN DEĞİL.
        // Yetki/nonce doğrulaması çağıran tarafın `check_perm()`'iyle zaten yapıldı.
        // AJAX dışı bir çağrıda $_POST boştur → bayrak 0 → koruma AÇIK kalır (fail-safe).
        if ( ! isset( $ticket['restore_config'] ) ) {
            $ticket['restore_config'] = ! empty( $_POST['restore_config'] ) ? 1 : 0;
        }
        // ── WP-504 (denetim 2026-08-19, kapanış 2026-08-20) ─────────────────────────
        // Sağlama (SHA-256) kaydı OLMAYAN yedek artık varsayılan olarak REDDEDİLİR
        // (class-rest-bridge.php: 'checksum_missing'). Diskten kurtarılan yerel arşivlerde
        // sağlama bilinmediği için (class-admin.php:2005) kullanıcıya modalde AÇIK onay
        // kutusu gösterilir; bayrak — restore_config ile AYNI tek kapıda — buradan geçer.
        // AJAX dışı çağrıda $_POST boş → 0 → ret (fail-safe).
        if ( ! isset( $ticket['allow_unverified'] ) ) {
            $ticket['allow_unverified'] = ! empty( $_POST['allow_unverified'] ) ? 1 : 0;
        }
        $secret  = Yedekalma_Rest_Bridge::get_secret();
        $request = new WP_REST_Request( 'POST', '/yedekalma/v1/direct-restore' );
        $request->set_header( 'X-Yedekalma-Secret', $secret );
        $request->set_param( 'secret', $secret ); // eski uyumluluk; authed() header'ı okur
        // ── WP-201 (denetim 2026-08-31): UÇ YENİ ZORUNLULUK KAZANDI, BU KAPI GÖREMEDİ ──
        // SEC-902 `ep_direct_restore()`e zorunlu HMAC (`X-Yedekalma-Auth`) ekledi. Bu ağ geçidi
        // isteği HTTP üzerinden DEĞİL süreç içinde kurup ucu doğrudan çağırıyor — yani AYNI
        // kapıdan geçiyor. Başlık üretilmediği için wp-admin'den başlatılan HER geri yükleme
        // (yerel arşiv ve bulut bileti dallarının İKİSİ de) `403 stale_or_missing_auth` alıyordu:
        // müşterinin sitesi bozukken bastığı düğme ve panel erişilemezken TEK geri yükleme yolu.
        // ⚠ "Güvenilir iç çağrı" bypass bayrağı EKLENMEZ — `/direct-restore` RCE-eşdeğeri bir
        //   uçtur, atlanabilir yol SEC-902'yi geri alır. Sözleşme: `class-rest-guard.php`.
        $ya_salt = bin2hex( random_bytes( 16 ) );          // 32 hex — guard `^[a-f0-9]{32}$` arar
        $ya_ts   = time();                                  // ±600 sn penceresi
        $request->set_header( 'X-Yedekalma-Auth', $ya_salt . '.' . $ya_ts . '.' . hash_hmac(
            'sha256', 'wp-direct-restore|' . $ya_salt . '|' . $ya_ts, $secret ) );
        $request->set_body( wp_json_encode( $ticket ) );

        $response = Yedekalma_Rest_Bridge::ep_direct_restore( $request );
        $data = $response->get_data();
        return is_array( $data ) ? $data : [];
    }

    /** BKP-509: iki dalın AYNI sonuç yorumlamasını kullanması için tek çıkış noktası. */
    /**
     * KISMİ SONUÇ "BAŞARILI" DEĞİLDİR (RST-851, denetim 2026-09-04).
     *
     * ══ NE YANLIŞTI ═══════════════════════════════════════════════════════════════════
     * Bu metot `ok` bayrağı doğruysa KOŞULSUZ *"Geri yükleme başarıyla tamamlandı"* diyor
     * ve arayüz YEŞİL tik + "Siteniz başarıyla önceki haline geri yüklendi" basıyordu.
     * Oysa `$res` kısmi sonucu ANLATAN alanlar taşıyor ve `ok` bunların hiçbirine
     * bakmıyor:
     *   · `files.skipped`            — arşivdeki dosyaların bir kısmı YAZILAMADI
     *   · `email.errors[]`           — posta kutularının bir kısmı eklenemedi
     *   · `deleted_skipped_reason`   — silinmesi gereken yollar silinmedi
     * (WP-2082: `db_skipped`/`db_err` YEDEK alanlarıdır, geri yüklemede üretilmez — ölü kontrol kaldırıldı.)
     * Yani kullanıcı yeşil tik görüp sayfayı yeniliyor, eksik kalan bölümü ancak
     * ihtiyaç duyduğu gün fark ediyordu — bu deponun kayıtlı *"sessiz kısmi başarı"*
     * sınıfı ve tam olarak felaket kurtarma senaryosu.
     *
     * ⚠ `wp_send_json_error` KULLANILMIYOR — bilinçli. İş GERÇEKTEN yapıldı ve büyük
     *   kısmı başarılı; "başarısız" demek ikinci bir yalan olurdu ve kullanıcıyı
     *   tehlikeli biçimde İKİNCİ KEZ geri yüklemeye iterdi. Doğru ayrım: TAMAMLANDI
     *   ama EKSİK — ve eksiğin ne olduğu YAZILI.
     *
     * @param array<string,mixed> $resData
     * @return array<int,string> kullanıcıya gösterilecek eksiklik satırları
     */
    private function ya_restore_eksikleri( $resData ) {
        $eksik = [];
        $atlanan = (int) ( isset( $resData['files']['skipped'] ) ? $resData['files']['skipped'] : 0 );
        if ( $atlanan > 0 ) {
            $eksik[] = sprintf(
                /* translators: %d: yazılamayan dosya sayısı */
                __( '%d dosya arşivde vardı ama sunucunuza YAZILAMADI (izin/kota).', 'yedekalma' ),
                $atlanan
            );
        }
        // ── WP-852 (denetim 2026-09-04): KISMI E-POSTA GERI YUKLEMESI SESSIZDI ─────────
        // WP-703 + WP-002 dort "sifir ileti" yolunu fail-closed yapti; ama KISMI durum
        // acik kaldi: bazi iletiler yazildi (`appended > 0`), bazilari ATLANDI
        // (`skipped_append` = IMAP reddetti · `skipped_read` = zip girdisi okunamadi).
        // `ok` dogru sekilde `true` kalir — iletiler GERCEKTEN yazildi — ama atlananlar
        // HICBIR YERDE gorunmuyordu. Musteri "posta kutum geri geldi" der, eksik iletileri
        // aylar sonra fark eder. `ok`u false yapmak YANLIS olurdu: is buyuk olcude basarili
        // ve kullaniciyi ikinci kez geri yuklemeye itmek yeni bir zarar uretir.
        $mailAtlanan = (int) ( isset( $resData['email']['skipped_append'] ) ? $resData['email']['skipped_append'] : 0 )
                     + (int) ( isset( $resData['email']['skipped_read'] ) ? $resData['email']['skipped_read'] : 0 );
        if ( $mailAtlanan > 0 ) {
            $eksik[] = sprintf(
                /* translators: 1: atlanan ileti sayısı, 2: yazılan ileti sayısı */
                __( '%1$d e-posta iletisi ATLANDI (yazılan: %2$d) — IMAP reddetmiş ya da arşiv girdisi okunamamış olabilir.', 'yedekalma' ),
                $mailAtlanan,
                (int) ( isset( $resData['email']['appended'] ) ? $resData['email']['appended'] : 0 )
            );
        }
        $mailHata = isset( $resData['email']['errors'] ) && is_array( $resData['email']['errors'] )
            ? count( $resData['email']['errors'] ) : 0;
        if ( $mailHata > 0 ) {
            $ilk = (string) $resData['email']['errors'][0];
            $eksik[] = sprintf(
                /* translators: 1: hata sayısı, 2: ilk hata metni */
                __( 'E-posta geri yüklemesinde %1$d hata: %2$s', 'yedekalma' ),
                $mailHata,
                $ilk
            );
        }
        if ( ! empty( $resData['deleted_skipped_reason'] ) ) {
            $eksik[] = sprintf(
                /* translators: %s: atlama sebebi */
                __( 'Silinmesi gereken yollar silinmedi (%s) — eski dosyalar yerinde kalmış olabilir.', 'yedekalma' ),
                (string) $resData['deleted_skipped_reason']
            );
        }
        return $eksik;
    }

    private function ya_finish_restore( $resData ) {
        if ( ! empty( $resData['ok'] ) ) {
            $eksik = $this->ya_restore_eksikleri( is_array( $resData ) ? $resData : [] );
            if ( $eksik ) {
                wp_send_json_success( [
                    'message'  => __( 'Geri yükleme tamamlandı — ANCAK bazı bölümler eksik kaldı:', 'yedekalma' )
                                  . ' ' . implode( ' · ', $eksik ),
                    'partial'  => true,          // arayüz: yeşil tik DEĞİL, sarı uyarı
                    'warnings' => $eksik,
                    'details'  => $resData,
                ] );
            }
            wp_send_json_success( [
                'message' => __( 'Geri yükleme başarıyla tamamlandı.', 'yedekalma' ),
                'details' => $resData,
            ] );
        }
        $err = isset( $resData['error'] ) ? (string) $resData['error'] : __( 'Geri yükleme başarısız oldu.', 'yedekalma' );
        // WP-2082 kardeşi: `db_map_unsupported…` gerekçeyi `message`te taşır (eskiden yalnız KOD giderdi).
        $ayrinti = isset( $resData['detail'] ) && $resData['detail'] !== '' ? (string) $resData['detail']
                 : ( isset( $resData['message'] ) && is_string( $resData['message'] ) ? $resData['message'] : '' );
        if ( $ayrinti !== '' ) {
            $err .= ' (' . $ayrinti . ')';
        }
        // WP-2082: RST-511 katman > 0 hatasında ÖNCEKİ katmanlar YAZILMIŞTIR (`partial`); bu dal onu
        // düşürüyordu. `db_import_failed` bunu `detail`de zaten söyler — iki kez yazılmaz.
        if ( ! empty( $resData['partial'] ) && ! empty( $resData['partial_reason'] )
             && ( isset( $resData['error'] ) ? (string) $resData['error'] : '' ) !== 'db_import_failed' ) {
            $katman = isset( $resData['layers_applied'] ) ? (int) $resData['layers_applied'] : 0;
            $err   .= ' — ⚠ ' . ( $katman > 0
                ? sprintf(
                    /* translators: %d: siteye zaten yazılmış katman sayısı */
                    __( 'ÖNCEKİ %d katman siteye YAZILDI — site karışık durumda olabilir. Sorunu giderip geri yüklemeyi baştan tekrarlayın.', 'yedekalma' ),
                    $katman
                )
                : (string) $resData['partial_reason'] );
        }
        wp_send_json_error( [ 'message' => $err ], 400 );
    }

    public function ajax_upload_backup() {
        $this->check_perm();

        if ( empty( $_FILES['backup_file'] ) ) {
            wp_send_json_error( [ 'message' => __( 'Yüklenecek dosya seçilmedi.', 'yedekalma' ) ], 400 );
        }

        $file = $_FILES['backup_file'];

        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            wp_send_json_error( [ 'message' => sprintf( __( 'Dosya yükleme hatası. Kod: %d', 'yedekalma' ), $file['error'] ) ], 400 );
        }

        $filename = sanitize_file_name( wp_unslash( $file['name'] ) );
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

        if ( ! in_array( $ext, [ 'zip', 'sql', 'gz' ], true ) ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz dosya uzantısı. Sadece .zip, .sql veya .gz yükleyebilirsiniz.', 'yedekalma' ) ], 400 );
        }

        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
        // taşınmış sitede eski hostun yolunu verir → yüklenen arşiv var olmayan bir yola
        // taşınmaya çalışılır, kullanıcı yalnız "izinleri kontrol edin" görürdü.
        $backups_dir = $this->ya_backups_dir( true );
        if ( '' === $backups_dir ) {
            wp_send_json_error( [ 'message' => __( 'Yükleme klasörü kullanılamıyor: WordPress\'in bildirdiği yol yok ya da yazılamıyor. Site başka bir sunucuya taşındıysa "Ayarlar > Medya" altındaki yükleme klasörü yolunu boşaltın.', 'yedekalma' ) ], 500 );
        }

        $filepath = $backups_dir . '/' . $filename;

        // If file already exists, make it unique to avoid collisions
        if ( file_exists( $filepath ) ) {
            $name_part = pathinfo( $filename, PATHINFO_FILENAME );
            $filename = $name_part . '-' . time() . '.' . $ext;
            $filepath = $backups_dir . '/' . $filename;
        }

        if ( ! move_uploaded_file( $file['tmp_name'], $filepath ) ) {
            wp_send_json_error( [ 'message' => __( 'Dosya yedek klasörüne taşınamadı. İzinleri kontrol edin.', 'yedekalma' ) ], 500 );
        }

        clearstatcache();
        $size = filesize( $filepath );
        $checksum = hash_file( 'sha256', $filepath );

        // RST-1622: tür İÇERİKTEN (ad sezgisi yok) — gerekçe `Yedekalma_Arsiv_Yardimci::ice_aktarma_turu()`.
        // Doğrulama yalnız SINIFLANDIRIR (damga taraması yok; reddetmez — geri yükleme kendi kapısından geçer).
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        $type = Yedekalma_Arsiv_Yardimci::ice_aktarma_turu( Yedekalma_Rest_Bridge::ya_validate_backup_file( $filepath, '', false ), $ext );

        $local_backups = get_option( 'yedekalma_local_backups', [] );
        if ( ! is_array( $local_backups ) ) {
            $local_backups = [];
        }
        // WP-826 (aynı sınıf): kimlik `(int)$b['id'] === $id` ile aranıyor (:103, :3494,
        // :3618). Aynı saniyede iki yedek satırı doğarsa silme/geri yükleme YANLIŞ satırı
        // bulur. Ortak yardımcı kimliği int ve benzersiz tutar.
        $job_id = self::ya_benzersiz_yedek_kimligi( $local_backups );

        $local_backups[] = [
            'id' => $job_id,
            'domain' => wp_parse_url( site_url(), PHP_URL_HOST ),
            'target_component' => $type,
            'started_at' => current_time( 'mysql' ),
            'completed_at' => current_time( 'mysql' ),
            'file_size' => $size,
            'status' => 'success',
            'checksum_sha256' => $checksum,
            'storage_provider' => 'local',
            'filename' => $filename,
        ];

        update_option( 'yedekalma_local_backups', $local_backups, false );

        wp_send_json_success( [ 'message' => __( 'Yedek dosyası başarıyla yüklendi ve listeye eklendi.', 'yedekalma' ) ] );
    }

    /**
     * Sunucuya (FTP vb.) önceden bırakılmış bir yedeği YEREL yol/bağlantı ile içe aktarır.
     * Büyük yedekleri tarayıcıdan yüklemek yerine müşteri FTP ile atar, buraya yol/link girer;
     * sistem dosyanın gerçekten orada olup olmadığını ve geçerliliğini denetler, sonra alır.
     */
    public function ajax_upload_backup_from_path() {
        $this->check_perm();

        $input = isset( $_POST['path'] ) ? trim( (string) wp_unslash( $_POST['path'] ) ) : '';
        if ( $input === '' ) {
            wp_send_json_error( [ 'message' => __( 'Lütfen sunucudaki yedek dosyasının yolunu veya bağlantısını girin.', 'yedekalma' ) ], 400 );
        }

        // 1) Girişi güvenli bir YEREL dosya yoluna çöz (URL ise aynı siteye ait olmalı).
        $resolved = $this->ya_resolve_local_path( $input );
        if ( is_wp_error( $resolved ) ) {
            wp_send_json_error( [ 'message' => $resolved->get_error_message() ], 400 );
        }

        // 2) Uzantı kontrolü.
        $src_name = basename( $resolved );
        $ext = strtolower( pathinfo( $resolved, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, [ 'zip', 'sql', 'gz' ], true ) ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz dosya türü. Yalnızca .zip, .sql veya .gz içe aktarılabilir.', 'yedekalma' ) ], 400 );
        }

        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }

        // 3) Sistem "dosya gerçekten orada mı + geçerli mi" denetimi yapar.
        $val = Yedekalma_Rest_Bridge::ya_validate_backup_file( $resolved );
        if ( empty( $val['ok'] ) ) {
            wp_send_json_error( [ 'message' => __( 'Dosya doğrulanamadı: ', 'yedekalma' )
                . ( isset( $val['error'] ) ? $val['error'] : __( 'bilinmeyen hata.', 'yedekalma' ) ) ], 400 );
        }

        // 4) Yönetilen yedek klasörüne al (aynı diskte taşı; olmazsa kopyala).
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
        // taşınmış sitede eski hostun yolunu verir → içe aktarılan dosya yönetilen klasöre
        // hiç girmez, "zaten içeride mi" karşılaştırması da yanlış klasöre bakardı.
        $backups_dir = $this->ya_backups_dir( true );
        if ( '' === $backups_dir ) {
            wp_send_json_error( [ 'message' => __( 'Yükleme klasörü kullanılamıyor: WordPress\'in bildirdiği yol yok ya da yazılamıyor. Site başka bir sunucuya taşındıysa "Ayarlar > Medya" altındaki yükleme klasörü yolunu boşaltın.', 'yedekalma' ) ], 500 );
        }
        $backups_real = realpath( $backups_dir );

        $filename = sanitize_file_name( $src_name );
        if ( $filename === '' ) { $filename = 'ftp-import-' . time() . '.' . $ext; }
        $filepath = $backups_dir . '/' . $filename;
        if ( file_exists( $filepath ) ) {
            $filename = pathinfo( $filename, PATHINFO_FILENAME ) . '-' . time() . '.' . $ext;
            $filepath = $backups_dir . '/' . $filename;
        }

        $already_inside = ( $backups_real && strpos( $resolved, $backups_real ) === 0 );
        if ( $already_inside ) {
            // Zaten yönetilen klasörde → yerinde kullan.
            $filepath = $resolved;
            $filename = basename( $resolved );
        } elseif ( ! @rename( $resolved, $filepath ) ) {
            // Taşınamadı (farklı disk/izin) → kopyala.
            if ( ! @copy( $resolved, $filepath ) ) {
                wp_send_json_error( [ 'message' => __( 'Dosya yedek klasörüne alınamadı. Kaynak/hedef izinlerini kontrol edin.', 'yedekalma' ) ], 500 );
            }
        }

        clearstatcache();
        $size     = (int) filesize( $filepath );
        $checksum = hash_file( 'sha256', $filepath );

        // RST-1622: tür İÇERİKTEN (yukarıdaki doğrulama) — ad sezgisi yok.
        $type = Yedekalma_Arsiv_Yardimci::ice_aktarma_turu( $val, $ext );

        $local_backups = get_option( 'yedekalma_local_backups', [] );
        if ( ! is_array( $local_backups ) ) { $local_backups = []; }
        $job_id = self::ya_benzersiz_yedek_kimligi( $local_backups );   // WP-826
        $local_backups[] = [
            'id'               => $job_id,
            'domain'           => wp_parse_url( site_url(), PHP_URL_HOST ),
            'target_component' => $type,
            'started_at'       => current_time( 'mysql' ),
            'completed_at'     => current_time( 'mysql' ),
            'file_size'        => $size,
            'status'           => 'success',
            'checksum_sha256'  => $checksum,
            'storage_provider' => 'local',
            'filename'         => $filename,
            'source'           => 'ftp-import',
        ];
        update_option( 'yedekalma_local_backups', $local_backups, false );

        $summary = '';
        if ( isset( $val['type'] ) ) {
            if ( $val['type'] === 'zip' ) {
                $summary = sprintf( __( 'ZIP doğrulandı: %d dosya%s.', 'yedekalma' ), (int) ( $val['entries'] ?? 0 ),
                    ( ! empty( $val['has_db'] ) ? __( ', veritabanı içeriyor', 'yedekalma' ) : '' ) );
            } elseif ( $val['type'] === 'encrypted' ) {
                $summary = __( 'Şifreli arşiv doğrulandı.', 'yedekalma' );
            } else {
                $summary = sprintf( __( '%s dosyası doğrulandı.', 'yedekalma' ), strtoupper( $val['type'] ) );
            }
        }

        wp_send_json_success( [
            'message' => __( 'Sunucudaki yedek başarıyla doğrulandı ve listeye eklendi.', 'yedekalma' )
                . ( $summary ? ' ' . $summary : '' ),
        ] );
    }

    /**
     * Kullanıcı girişini (URL veya dosya yolu) güvenli bir yerel dosya yoluna çevirir.
     * SADECE bu sitenin dizin ağacı (ABSPATH) ve uploads klasörü içindeki dosyalara izin verir;
     * dizin-atlatma (../), sembolik bağ kaçışı ve site dışı/uzak URL'ler engellenir (SSRF/LFI koruması).
     *
     * @return string|WP_Error Çözülmüş gerçek yol ya da hata.
     */
    private function ya_resolve_local_path( $input ) {
        $input = trim( $input );

        // URL ise: yalnızca AYNI siteye ait olabilir → yol kısmını yerel dosyaya eşle.
        if ( preg_match( '#^(https?:)?//#i', $input ) ) {
            $u = wp_parse_url( $input );
            if ( ! $u || empty( $u['path'] ) ) {
                return new WP_Error( 'bad_url', __( 'Bağlantı çözümlenemedi.', 'yedekalma' ) );
            }
            $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
            $in_host   = isset( $u['host'] ) ? $u['host'] : '';
            $local_hosts = array_filter( [ $site_host, 'localhost', '127.0.0.1', wp_parse_url( site_url(), PHP_URL_HOST ) ] );
            if ( $in_host !== '' && ! in_array( strtolower( $in_host ), array_map( 'strtolower', $local_hosts ), true ) ) {
                return new WP_Error( 'remote_url', __( 'Yalnızca bu sunucudaki (yerel) dosyalar içe aktarılabilir; harici bağlantılara izin verilmez.', 'yedekalma' ) );
            }
            // URL yolunu WordPress kurulum yoluna göre dosya sistemine eşle.
            $url_path  = rawurldecode( $u['path'] );
            $home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
            if ( $home_path !== '' && $home_path !== '/' && strpos( $url_path, $home_path ) === 0 ) {
                $url_path = substr( $url_path, strlen( $home_path ) );
            }
            $candidate = rtrim( ABSPATH, '/\\' ) . '/' . ltrim( $url_path, '/' );
        } else {
            // Ham dosya yolu: mutlak ise doğrudan, göreli ise ABSPATH'e göre çöz.
            $raw = $input;
            $is_abs = ( isset( $raw[0] ) && $raw[0] === '/' ) || preg_match( '#^[A-Za-z]:[\\\\/]#', $raw );
            $candidate = $is_abs ? $raw : ( rtrim( ABSPATH, '/\\' ) . '/' . ltrim( $raw, '/\\' ) );
        }

        $real = realpath( $candidate );
        if ( $real === false || ! is_file( $real ) ) {
            return new WP_Error( 'not_found', __( 'Belirtilen konumda dosya bulunamadı. Yolu kontrol edin (dosya sunucuya yüklendi mi?).', 'yedekalma' ) );
        }

        // Güvenlik sınırı: yalnızca ABSPATH ağacı veya uploads klasörü içinde olmalı.
        // DOĞRULANMIŞ taban da köklere eklenir (canlı olay 2026-08-17/18): uploads gerçekte
        // WP_CONTENT_DIR/ABSPATH altındaysa ve WordPress'in bildirdiği yol ölüyse, kullanıcının
        // gerçek uploads klasörüne koyduğu arşiv "site dizini dışında" diye REDDEDİLİRDİ.
        // NOT: ham wp_upload_dir() burada BİLEREK duruyor — bu bir sınır listesi; var olmayan
        // yol realpath ile zaten düşer, geniş tutmak yanlış REDdi önler.
        $roots = array_filter( [
            realpath( ABSPATH ),
            // ya-taban-ham-onayli: guvenli-kok LISTESI. Burada bir yola YAZILMIYOR;
            // realpath sonucu, geri yuklemenin disari tasmadigini denetleyen kok kumesine
            // ekleniyor. Var olmayan yol realpath ile zaten `false` doner ve array_filter
            // onu eler. Bir SATIR ASAGIDA dogrulanmis ya_uploads_base() da ayni kumeye
            // giriyor — ikisi birlikte, taban degistiginde ESKI kokun da kapsanmasini saglar.
            realpath( ( wp_upload_dir() )['basedir'] ?? '' ),
            realpath( $this->ya_uploads_base() ),
        ] );
        $allowed = false;
        foreach ( $roots as $r ) {
            if ( $r && strpos( $real, $r . DIRECTORY_SEPARATOR ) === 0 ) { $allowed = true; break; }
        }
        if ( ! $allowed ) {
            return new WP_Error( 'outside_root', __( 'Güvenlik: yalnızca site dizini içindeki dosyalar içe aktarılabilir.', 'yedekalma' ) );
        }

        return $real;
    }

    public function render_scanner() {
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/scanner.php';
    }

    public function render_support() {
        include YEDEKALMA_PLUGIN_DIR . 'admin/views/support.php';
    }

    /** Destek ekranı ile gönderim sonucunu taşıyan geçici kayıt (kullanıcı başına). */
    const SUPPORT_FLASH = 'yedekalma_support_flash_';

    /**
     * Destek formu gönderimi — ÇIKTIDAN ÖNCE (admin_init), sonra yönlendirme.
     *
     * Sonuç sayfada değil, POST-Redirect-GET ile gösterilir. İki sebep:
     *   1. Gönderdikten sonra ekranda YİNE FORM duruyordu; kullanıcı talebin gidip
     *      gitmediğinden emin olamıyor, çoğu zaman ikinci kez gönderiyordu.
     *   2. POST üzerinde kalan sayfada F5/geri-ileri talebi TEKRAR gönderir.
     * Yönlendirme yapabilmek için header'lar henüz gönderilmemiş olmalı → admin_init.
     */
    public function handle_support_submit() {
        if ( ! isset( $_POST['yedekalma_support_send'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        check_admin_referer( 'yedekalma_support_nonce' );

        $form = [
            'name'     => isset( $_POST['ya_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ya_name'] ) ) : '',
            'email'    => isset( $_POST['ya_email'] ) ? sanitize_email( wp_unslash( $_POST['ya_email'] ) ) : '',
            'subject'  => isset( $_POST['ya_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['ya_subject'] ) ) : '',
            'message'  => isset( $_POST['ya_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ya_message'] ) ) : '',
            'category' => isset( $_POST['ya_category'] ) ? sanitize_text_field( wp_unslash( $_POST['ya_category'] ) ) : 'technical',
        ];
        $send_diag = ! empty( $_POST['ya_send_diag'] );
        $key       = self::SUPPORT_FLASH . get_current_user_id();
        $page_url  = admin_url( 'admin.php?page=' . self::MENU_SLUG . '-support' );

        $fail = function ( $message ) use ( $key, $form, $send_diag, $page_url ) {
            // Hata halinde yazılanlar KAYBOLMAMALI: kullanıcı uzun bir mesajı yeniden
            // yazmak zorunda kalırsa çoğu vazgeçer. Tanılama kutusunun durumu da taşınır —
            // kullanıcı kaldırdıysa ikinci denemede kendiliğinden geri gelmemeli.
            set_transient( $key, [
                'ok'           => false,
                'message'      => $message,
                'form'         => $form,
                'diag_checked' => $send_diag,
            ], 5 * MINUTE_IN_SECONDS );
            wp_safe_redirect( $page_url );
            exit;
        };

        if ( '' === $form['email'] || '' === $form['subject'] || '' === $form['message'] ) {
            $fail( __( 'E-posta, konu ve mesaj alanlarını doldurun.', 'yedekalma' ) );
        }
        if ( ! is_email( $form['email'] ) ) {
            $fail( __( 'Geçerli bir e-posta adresi girin — yanıtı oraya göndereceğiz.', 'yedekalma' ) );
        }

        $res = $this->ya_send_support_request( [
            // Site adresi SUNUCUDAN okunur, formdan değil: kullanıcının başka bir adres
            // yazması destek kaydını yanlış siteye bağlardı.
            'site_url'    => site_url(),
            'name'        => $form['name'],
            'email'       => $form['email'],
            'subject'     => $form['subject'],
            'message'     => $form['message'],
            'category'    => $form['category'],
            'diagnostics' => $send_diag ? $this->ya_support_diagnostics() : [],
            'ya_hp'       => isset( $_POST['ya_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['ya_hp'] ) ) : '', // honeypot
        ] );

        if ( empty( $res['ok'] ) ) {
            $fail( isset( $res['message'] ) ? (string) $res['message'] : '' );
        }

        set_transient( $key, [
            'ok'        => true,
            'email'     => $form['email'],
            'subject'   => $form['subject'],
            'ticket_id' => isset( $res['ticket_id'] ) ? (int) $res['ticket_id'] : 0,
            'diag_sent' => $send_diag,
        ], 15 * MINUTE_IN_SECONDS );

        wp_safe_redirect( $page_url );
        exit;
    }

    /**
     * Destek talebine eklenecek ortam bilgisi.
     *
     * Buradaki her satırın TEK gerekçesi vardır: destek yanıtı yazarken ilk sorulacak
     * sorulardır ("PHP kaç?", "yedek klasörü yazılabilir mi?", "ZipArchive var mı?").
     * Kullanıcıya AYNEN gösterilir (formda açılır liste) ve gönderilmesi opsiyoneldir —
     * gizlice toplanan hiçbir şey yok. Kişisel veri TOPLANMAZ: kullanıcı adı, içerik,
     * veritabanı verisi, eklenti listesi (yalnız SAYISI) gönderilmez.
     *
     * @return array<string,string> etiket => değer
     */
    public function ya_support_diagnostics() {
        global $wpdb;
        $theme = wp_get_theme();
        // ya-taban-ham-onayli: TANI EKRANI. Asagidaki blok kullaniciya "WordPress ne
        // bildiriyor" bilgisini gosterir; dogrulanmis tabani gostermek burada YANLIS
        // olurdu — tasinmis sitede iki degerin FARKLI olmasi teshisin ta kendisidir.
        $upload = wp_upload_dir();
        // basedir bir kez çözülür: aşağıda hem disk hem klasör kontrolünde kullanılıyor ve
        // biri isset ile korunup diğeri korunmazsa (yükleme dizini yapılandırması bozuk olan
        // hostta) tanılama toplama PHP uyarısıyla düşerdi.
        // ya-taban-ham-onayli: $upload_bildirilen BİLEREK ham kalır — tanılamanın işi
        // "WordPress hangi yolu diyor" sorusunu cevaplamaktır (taşınmış sitede bu yol ESKİ
        // sunucunundur ve destek ekibi tam olarak bunu görmek ister).
        $upload_bildirilen = isset( $upload['basedir'] ) ? (string) $upload['basedir'] : '';
        // Ölçüm ve klasör kontrolü ise DOĞRULANMIŞ tabandan yapılır (canlı olay 2026-08-17/18):
        // eskiden hem ham taban hem SABİT 'yedekalma-backups' adı kullanılıyordu — klasör adı
        // 1.5x'ten beri site-özel rastgele olduğu için tanılama HER SİTEDE "henüz oluşmamış"
        // diyordu; destek yanlış yöne bakıyordu.
        $upload_base = $this->ya_uploads_base();
        $backup_dir  = $this->ya_backups_dir();

        $d = [];
        $d['Eklenti sürümü']  = YEDEKALMA_VERSION;
        $d['WordPress']       = get_bloginfo( 'version' );
        $d['PHP']             = phpversion();
        $d['MySQL']           = is_object( $wpdb ) ? (string) $wpdb->db_version() : '?';
        $d['Web sunucusu']    = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?';
        $d['Site dili']       = get_locale();
        $d['Çoklu site']      = is_multisite() ? 'evet' : 'hayır';
        $d['Aktif tema']      = $theme ? ( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ) : '?';
        // Yalnızca SAYI (eskiden "3 adet" idi): birim değere gömülünce değer çevrilemez
        // hâle geliyordu. Birim anlamı zaten etikette; etiket çevrilebilir, değer sayıdır.
        $d['Aktif eklenti']   = (string) count( (array) get_option( 'active_plugins', [] ) );
        $d['memory_limit']    = (string) ini_get( 'memory_limit' );
        $d['max_execution_time'] = (string) ini_get( 'max_execution_time' );
        $d['upload_max_filesize'] = (string) ini_get( 'upload_max_filesize' );
        $d['ZipArchive']      = class_exists( 'ZipArchive' ) ? 'var' : 'YOK';
        // exec() kapalıysa yedek yine çalışır (saf PHP yol), ama teşhiste sık sorulur.
        $disabled = (string) ini_get( 'disable_functions' );
        $d['exec()']          = ( $disabled !== '' && false !== strpos( $disabled, 'exec' ) ) ? 'kapalı' : 'açık';

        // disk_free_space bazı hostlarda kapalı — çağırmadan ÖNCE varlığını doğrula
        // (1.44.6'da bu kontrolün yokluğu ölümcül hataya yol açmıştı).
        if ( function_exists( 'disk_free_space' ) && '' !== $upload_base && is_dir( $upload_base ) ) {
            $free = Yedekalma_Rest_Bridge::ya_disk_free( $upload_base );
            if ( false !== $free ) {
                $d['Boş disk'] = size_format( (float) $free );
            }
        }
        $d['Yedek klasörü'] = ( '' !== $backup_dir && is_dir( $backup_dir ) )
            ? ( wp_is_writable( $backup_dir ) ? 'var, yazılabilir' : 'var, YAZILAMIYOR' )
            : ( '' === $upload_base ? 'yükleme klasörü KULLANILAMIYOR' : 'henüz oluşmamış' );
        // Taşınmış site teşhisi: WordPress'in bildirdiği yol ile gerçekte kullanılan taban
        // ayrıştıysa destek bunu İLK BAKIŞTA görmeli (canlı olay 2026-08-17/18).
        if ( '' !== $upload_base && $upload_bildirilen !== $upload_base ) {
            $d['Yükleme klasörü sapması'] = 'WordPress: ' . $upload_bildirilen . ' — kullanılan: ' . $upload_base;
        }

        $auth = new Yedekalma_Auth();
        $d['Panel bağlantısı'] = $auth->has_token() ? 'bağlı' : 'bağlı değil (hesapsız kullanım)';

        // Son yerel yedek — "ne zaman ve ne oldu" sorusunun cevabı.
        $list = get_option( 'yedekalma_local_backups', [] );
        if ( is_array( $list ) && ! empty( $list ) ) {
            $last = end( $list );
            $when = isset( $last['created_at'] ) ? $last['created_at'] : ( isset( $last['date'] ) ? $last['date'] : '' );
            $d['Son yerel yedek'] = trim( (string) $when . ' ' . ( isset( $last['type'] ) ? '(' . $last['type'] . ')' : '' ) );
            $d['Yerel yedek sayısı'] = (string) count( $list );
        } else {
            $d['Son yerel yedek'] = 'kayıt yok';
        }

        return $d;
    }

    /**
     * Tanılama listesinin EKRANDA gösterilecek hâli — etiketler ve durum değerleri
     * kullanıcının diline çevrilmiş olarak.
     *
     * NEDEN AYRI BİR KATMAN: ya_support_diagnostics() çıktısı hem ekrana basılır hem de
     * sunucuya GÖNDERİLİR ve bu ikisinin dili AYNI OLMAMALIDIR.
     *   • Gönderilen: her zaman Türkçe (kanonik). Destek ekibi her talebi aynı sözlükle
     *     okur; Almanca kuran müşterinin talebi Almanca etiketlerle düşseydi kutu beş
     *     ayrı dilde karışırdı ve "ZipArchive: nicht vorhanden" aranamaz hâle gelirdi.
     *   • Gösterilen: kullanıcının dili. Kullanıcıya ne gönderdiğini anlamadığı bir liste
     *     onaylatmak, "tam listeyi gösteriyoruz" vaadini kâğıt üstünde bırakır.
     *
     * Eşleme tablosu LİTERAL dizgelerden kurulur — __() değişkenle çağrılırsa WP.org'un
     * dizge çıkarıcısı göremez ve satır hiçbir dilde çevrilmez.
     *
     * Çevrilmeyenler bilinçlidir: WordPress/PHP/MySQL/ZipArchive/exec() ve ini adları
     * (memory_limit …) her dilde aynı yazılır; sürüm numaraları, tema adı ve tarih zaten
     * veridir. Tabloda karşılığı bulunmayan anahtar/değer AYNEN gösterilir — sözlük
     * eksik kalırsa satır kaybolmaz.
     *
     * @param array<string,string> $diag ya_support_diagnostics() çıktısı
     * @return array<string,string> çevrilmiş etiket => çevrilmiş değer
     */
    public function ya_support_diagnostics_display( $diag ) {
        $labels = [
            'Eklenti sürümü'     => __( 'Eklenti sürümü', 'yedekalma' ),
            'Web sunucusu'       => __( 'Web sunucusu', 'yedekalma' ),
            'Site dili'          => __( 'Site dili', 'yedekalma' ),
            'Çoklu site'         => __( 'Çoklu site', 'yedekalma' ),
            'Aktif tema'         => __( 'Aktif tema', 'yedekalma' ),
            'Aktif eklenti'      => __( 'Aktif eklenti sayısı', 'yedekalma' ),
            'Boş disk'           => __( 'Boş disk', 'yedekalma' ),
            'Yedek klasörü'      => __( 'Yedek klasörü', 'yedekalma' ),
            // Yalnızca WordPress'in bildirdiği yol ile gerçekte kullanılan taban ayrıştığında
            // görünür (taşınmış site) — canlı olay 2026-08-17/18.
            'Yükleme klasörü sapması' => __( 'Yükleme klasörü sapması', 'yedekalma' ),
            'Panel bağlantısı'   => __( 'Panel bağlantısı', 'yedekalma' ),
            'Son yerel yedek'    => __( 'Son yerel yedek', 'yedekalma' ),
            'Yerel yedek sayısı' => __( 'Yerel yedek sayısı', 'yedekalma' ),
        ];
        $values = [
            'evet'                         => __( 'evet', 'yedekalma' ),
            'hayır'                        => __( 'hayır', 'yedekalma' ),
            'var'                          => __( 'var', 'yedekalma' ),
            'YOK'                          => __( 'YOK', 'yedekalma' ),
            'açık'                         => __( 'açık', 'yedekalma' ),
            'kapalı'                       => __( 'kapalı', 'yedekalma' ),
            'var, yazılabilir'             => __( 'var, yazılabilir', 'yedekalma' ),
            'var, YAZILAMIYOR'             => __( 'var, YAZILAMIYOR', 'yedekalma' ),
            'henüz oluşmamış'              => __( 'henüz oluşmamış', 'yedekalma' ),
            'yükleme klasörü KULLANILAMIYOR' => __( 'yükleme klasörü KULLANILAMIYOR', 'yedekalma' ),
            'bağlı'                        => __( 'bağlı', 'yedekalma' ),
            'bağlı değil (hesapsız kullanım)' => __( 'bağlı değil (hesapsız kullanım)', 'yedekalma' ),
            'kayıt yok'                    => __( 'kayıt yok', 'yedekalma' ),
        ];

        $out = [];
        foreach ( (array) $diag as $k => $v ) {
            $label = isset( $labels[ $k ] ) ? $labels[ $k ] : $k;
            $out[ $label ] = isset( $values[ $v ] ) ? $values[ $v ] : $v;
        }
        return $out;
    }

    /**
     * Destek talebini yedekalma.com'a gönderir.
     *
     * KİMLİKSİZ uç kullanılır (token GÖNDERİLMEZ) — bkz. menü kaydındaki gerekçe. Yanıt
     * e-posta ile geleceği için müşterinin panelde hesabı olması gerekmez.
     *
     * @return array{ok:bool,message:string}
     */
    public function ya_send_support_request( $payload ) {
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde

        $response = wp_remote_post( $base . '/api/public/plugin-support', [
            'timeout' => 20,
            'headers' => [
                'Content-Type'      => 'application/json',
                'Accept'            => 'application/json',
                'X-Plugin-Version'  => YEDEKALMA_VERSION,
                'User-Agent'        => 'Yedekalma-WP-Plugin/' . YEDEKALMA_VERSION,
            ],
            'body'      => wp_json_encode( $payload ),
            'sslverify' => true,
        ] );

        if ( is_wp_error( $response ) ) {
            // Giden bağlantısı kapalı hostlarda burası ÇALIŞMAZ; kullanıcıyı çıkmazda
            // bırakmamak için e-posta adresini söyleyen bir mesaj döndürülür (view'de).
            Yedekalma_Logger::log( 'Support request failed: ' . $response->get_error_message() );
            return [ 'ok' => false, 'message' => $response->get_error_message() ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) ) { $body = []; }

        if ( $code >= 200 && $code < 300 && ( ! isset( $body['status'] ) || 'success' === $body['status'] ) ) {
            return [
                'ok'        => true,
                'message'   => isset( $body['message'] ) ? (string) $body['message'] : '',
                // Talep numarası: "alındı" ekranında gösterilir. Kullanıcı bu numarayı
                // e-postasında da göreceği için iki kanal aynı kaydı işaret eder.
                'ticket_id' => isset( $body['data']['ticket_id'] ) ? (int) $body['data']['ticket_id'] : 0,
            ];
        }
        // GÖVDEYİ göster: "gönderilemedi" tek başına teşhis edilemez bir mesajdır.
        return [
            'ok'      => false,
            'message' => isset( $body['message'] ) ? (string) $body['message'] : ( 'HTTP ' . $code ),
        ];
    }

    public function ajax_scanner_start() {
        $this->check_perm();
        delete_option( 'yedekalma_scan_threats' );
        
        $root = ABSPATH;
        $files = [];
        
        try {
            $directory = new \RecursiveDirectoryIterator( $root, \RecursiveDirectoryIterator::SKIP_DOTS );
            // ══ WP-004 (denetim 2026-09-09): OKUNAMAYAN DIZININ TUM ALT AGACI SESSIZCE
            // ══ TARANMIYORDU. `CATCH_GET_CHILD` acilamayan bir dizinin `getChildren()`
            // istisnasini YUTAR ve o alt agacin TAMAMI listeden duser — hicbir sayac
            // artmadan. Kullanici ekranda "0 tehdit bulundu" gorur; oysa o agac HIC
            // BAKILMAMISTIR. Bir zararli yazilim tarayicisinda bu, yanlis negatiflerin
            // en pahali bicimidir: guvence verir, olcum yapmaz.
            // ⚠ WP-701 AYNI SINIFI ZATEN KAPATMISTI — ama yalniz YEDEK yuruyucusu icin
            //   (`Yedekalma_Backup_Walker`). Tarayiciya tasinmamisti: "tekil duzeltme,
            //   sinifsal hata". Ayni yuruyucu burada da kullaniliyor; istisna SAYILIR,
            //   sonra YENIDEN FIRLATILIR -> `CATCH_GET_CHILD` yakalar, o dizin atlanir ve
            //   tarama SURER. Davranis degismez, yalnizca GORUNUR olur.
            $iterator = new \Yedekalma_Backup_Walker( $directory, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD );
            
            foreach ( $iterator as $fileinfo ) {
                if ( $fileinfo->isFile() ) {
                    $filepath = $fileinfo->getPathname();
                    $relative_path = str_replace( $root, '', $filepath );
                    
                    // ══ SEC-724 (2026-09-03): ELEME KURALI ALT-DİZE İLE ÇALIŞIYORDU ══
                    // `strpos(...) !== false` deseni yolun HERHANGİ BİR yerinde eşliyordu;
                    // yedek tarafı ÖNEK-ÇAPALI `skip_prefixes()` kullanıyor. Ölçüldü: 8
                    // vakanın 6'sı ayrışıyor — ör. `uploads/2026/01/x.git.php` TARANMAZ ama
                    // YEDEKLENİR. Saldırgan arka kapısını öyle adlandırıp taramadan tamamen
                    // kaçabiliyordu ve eklenti WP.org'da AÇIK KAYNAK. `is_default_skipped()`
                    // `is_default_skipped()` docblock'u bu deseni ZATEN yasaklıyordu.
                    // Karar artık TEK KAYNAKTA: yedek tarafıyla aynı fonksiyon.
                    $__rel = ltrim( str_replace( '\\', '/', $relative_path ), '/' );
                    if ( Yedekalma_Rest_Bridge::is_default_skipped( $__rel, false ) ) {
                        continue;
                    }
                    // Yerel yedek kapları — ÖNEK-ÇAPALI (alt-dize DEĞİL).
                    $__kaplar = [ 'yedekalma-backups', (string) yedekalma_local_backup_dirname() ];
                    $__kapta  = false;
                    foreach ( $__kaplar as $__k ) {
                        if ( $__k === '' ) { continue; }
                        if ( $__rel === $__k || strpos( $__rel, $__k . '/' ) === 0
                             || in_array( $__k, explode( '/', $__rel ), true ) ) { $__kapta = true; break; }
                    }
                    if ( $__kapta ) { continue; }
                    
                    $ext = strtolower( pathinfo( $filepath, PATHINFO_EXTENSION ) );
                    $filename = basename( $filepath );

                    // Eklentinin kendi dizinini tarama dışı bırak (kendini işaretlemeyi önler).
                    if ( defined( 'YEDEKALMA_PLUGIN_DIR' ) && strpos( str_replace( '\\', '/', $filepath ), str_replace( '\\', '/', YEDEKALMA_PLUGIN_DIR ) ) === 0 ) {
                        continue;
                    }

                    // İçerik-taranabilir uzantılar + uzantısız dosyalar (ELF/ikili tespiti) +
                    // şüpheli adlar (çift uzantı / gizlenmiş ad) dahil edilir.
                    if ( class_exists( 'Yedekalma_Rest_Bridge' ) && Yedekalma_Rest_Bridge::ya_collect_eligible( $filename, $ext, $relative_path ) ) {
                        $files[] = ltrim( $relative_path, '/\\' );
                    }
                }
            }
        } catch ( \Throwable $e ) {
            wp_send_json_error( [ 'message' => __( 'Dosyalar taranırken hata oluştu: ', 'yedekalma' ) . $e->getMessage() ], 500 );
        }
        
        set_transient( 'yedekalma_scan_files_' . get_current_user_id(), $files, 3600 );
        
        wp_send_json_success( [
            'total_files' => count( $files ),
            'files'       => $files,
            'message'     => __( 'Dosya listesi hazırlandı, tarama başlatılıyor...', 'yedekalma' )
        ] );
    }

    public function ajax_scanner_batch() {
        $this->check_perm();
        
        $offset = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;
        $limit  = isset( $_POST['limit'] ) ? (int) $_POST['limit'] : 15;
        
        $files = get_transient( 'yedekalma_scan_files_' . get_current_user_id() );
        if ( ! is_array( $files ) ) {
            wp_send_json_error( [ 'message' => __( 'Tarama oturumu zaman aşımına uğradı. Lütfen taramayı yeniden başlatın.', 'yedekalma' ) ], 400 );
            return;
        }
        
        $batch = array_slice( $files, $offset, $limit );
        if ( empty( $batch ) ) {
            wp_send_json_success( [ 'threats' => [], 'scanned_paths' => [], 'progress' => 0 ] );
            return;
        }
        
        $threats = [];
        $scanned_paths = [];
        
        // Birleşik tarama motoru — imzalar & tespit mantığı Yedekalma_Rest_Bridge içinde
        // tek kaynaktan gelir (yedek-akışı tarayıcısıyla tam parite).
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }

        $root = ABSPATH;

        foreach ( $batch as $rel_path ) {
            $filepath = $root . '/' . ltrim( $rel_path, '/\\' );
            if ( ! file_exists( $filepath ) ) {
                continue;
            }

            $scanned_paths[] = $rel_path;
            $size = @filesize( $filepath );

            $res = Yedekalma_Rest_Bridge::ya_detect_file( $filepath, $rel_path );
            if ( is_array( $res ) ) {
                $snippet = isset( $res['pattern'] ) ? (string) $res['pattern'] : '';
                if ( strlen( $snippet ) > 100 ) {
                    $snippet = substr( $snippet, 0, 100 ) . '...';
                }
                $t_path  = isset( $res['path'] ) ? $res['path'] : $rel_path;
                $reason  = ( $t_path === 'Database (wp_options)' ) ? '' : $this->ya_protection_reason( $t_path );
                $threats[] = [
                    'file_path'        => $t_path,
                    'threat_type'      => isset( $res['label'] ) ? $res['label'] : $res['threat'],
                    'pattern'          => esc_html( $snippet ),
                    'modified_time'    => $res['path'] === 'Database (wp_options)' ? date( 'Y-m-d H:i:s' ) : date( 'Y-m-d H:i:s', @filemtime( $filepath ) ),
                    'file_size'        => $res['path'] === 'Database (wp_options)' ? '-' : ( function_exists( 'ya_format_bytes' ) ? ya_format_bytes( $size ) : size_format( (int) $size ) ),
                    'is_protected'     => $reason !== '' ? 1 : 0,
                    'protected_reason' => $reason,
                    'severity'         => isset( $res['severity'] ) ? $res['severity'] : 'critical',
                ];
            }
        }

        if ( ! empty( $threats ) ) {
            $existing_threats = get_option( 'yedekalma_scan_threats', [] );
            if ( ! is_array( $existing_threats ) ) {
                $existing_threats = [];
            }
            $existing_threats = array_merge( $existing_threats, $threats );
            
            // Deduplicate by file_path
            $unique_threats = [];
            foreach ( $existing_threats as $t ) {
                $t_path = is_array( $t ) ? ( $t['file_path'] ?? '' ) : ( $t->file_path ?? '' );
                if ( ! empty( $t_path ) ) {
                    $unique_threats[$t_path] = $t;
                }
            }
            update_option( 'yedekalma_scan_threats', array_values( $unique_threats ) );
        }

        wp_send_json_success( [
            'threats'       => $threats,
            'scanned_paths' => $scanned_paths,
            'progress'      => count($scanned_paths)
        ] );
    }

    /**
     * WordPress'in çalışması için kritik bir dosya mı? (silme engellenmeli)
     * Geriye-uyum: boolean döner; gerekçe için ya_protection_reason() kullanılır.
     */
    private function is_critical_wp_file( $filepath ) {
        return $this->ya_protection_reason( $filepath ) !== '';
    }

    /**
     * Bir dosyanın virüs tarayıcı tarafından SİLİNMESİ engelleniyorsa gerekçesini döndürür;
     * silinebilirse '' döner. Amaç: WordPress'in çalışmasını bozacak (çekirdek/başlatma/tema/
     * eklenti) dosyaları korumak — ama bu dizinlere YERLEŞTİRİLMİŞ zararlıların (derlenmiş ikili,
     * uzantısız/tuhaf/çift-uzantı) temizlenmesine izin vermek.
     */
    private function ya_protection_reason( $filepath ) {
        $rel = ltrim( str_replace( '\\', '/', (string) $filepath ), '/' );
        if ( $rel === '' ) return '';
        if ( class_exists( 'Yedekalma_Fs_Guard' ) ) { $rel = Yedekalma_Fs_Guard::kok_goreli( $rel ); }   // silme/karantina ile AYNI realpath (./ ve ../ atlatması)
        $lower  = strtolower( $rel );
        $base   = strtolower( basename( $rel ) );
        $ext    = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
        $atRoot = ( strpos( $rel, '/' ) === false );

        // 1) wp-config.php — nerede olursa olsun (DB + güvenlik anahtarları).
        if ( $base === 'wp-config.php' ) {
            return __( 'wp-config.php — sitenizin veritabanı ve güvenlik ayarlarını tutar. Silinirse siteniz tamamen çöker. Enfekte ise dosyayı TEMİZLEYİN, silmeyin.', 'yedekalma' );
        }

        // 2) Kök dizindeki WordPress başlatma dosyaları + sunucu yapılandırması.
        $root_boot = [ 'index.php','wp-load.php','wp-settings.php','wp-blog-header.php','wp-cron.php',
            'wp-mail.php','wp-comments-post.php','wp-signup.php','wp-activate.php','wp-links-opml.php',
            'wp-login.php','wp-trackback.php','xmlrpc.php','.htaccess','.user.ini' ];
        if ( $atRoot && in_array( $base, $root_boot, true ) ) {
            return __( 'WordPress kök/başlatma dosyası. Silinirse siteniz açılmaz. Enfekte ise çekirdeği yeniden yükleyin.', 'yedekalma' );
        }

        // 3) wp-content drop-in'leri (silinirse site/önbellek bozulur).
        if ( in_array( $lower, [ 'wp-content/db.php','wp-content/object-cache.php','wp-content/advanced-cache.php','wp-content/maintenance.php' ], true ) ) {
            return __( 'WordPress drop-in dosyası (db/object-cache vb.). Silinirse site veya önbellek bozulur.', 'yedekalma' );
        }

        // 4) Eklentinin kendi dosyaları (savunma — normalde taramaya girmez).
        //    LOGIC-2242 kardeşi: önek geri yükleme korumasıyla AYNI kaynaktan (`self_rel`) — sembolik bağlı
        //    wp-content'te çözülmüş yol ABSPATH ile başlamıyor, kontrol sessizce atlanıyordu.
        if ( defined( 'YEDEKALMA_PLUGIN_DIR' ) && class_exists( 'Yedekalma_Db_Extra' ) ) {
            $root_real = @realpath( ABSPATH );
            $self_rel  = strtolower( Yedekalma_Db_Extra::self_rel( $root_real ? $root_real : ABSPATH ) );
            if ( $self_rel !== '' && strpos( $lower, $self_rel ) === 0 ) {
                return __( 'Yedekalma eklentisinin kendi dosyası.', 'yedekalma' );
            }
        }

        // 5) YÜK TAŞIYAN dizinler: çekirdek + eklentiler + temalar + mu-plugins.
        //    Bu dizinlerdeki bir dosyayı silmek genellikle o bileşeni (ve siteyi) çökertir; bu yüzden
        //    GERÇEK dosyalar korunur. Ancak bu dizinlere YERLEŞTİRİLMİŞ zararlılar (derlenmiş ikili,
        //    uzantısız/tuhaf ya da çift-uzantılı dosyalar) çekirdeğin/eklentinin parçası olamaz →
        //    silinmelerine izin verilir. Enfekte ASIL dosyalar için doğru çözüm silmek değil,
        //    çekirdeği/eklentiyi/temayı yeniden kurmaktır.
        $load_bearing_dirs = [
            'wp-admin/'              => __( 'WordPress çekirdek dosyası (wp-admin). Silinirse siteniz çöker. Enfekte ise WordPress çekirdeğini yeniden yükleyin.', 'yedekalma' ),
            'wp-includes/'           => __( 'WordPress çekirdek dosyası (wp-includes). Silinirse siteniz çöker. Enfekte ise WordPress çekirdeğini yeniden yükleyin.', 'yedekalma' ),
            'wp-content/mu-plugins/' => __( 'Zorunlu (must-use) eklenti dosyası. Silinirse siteniz bozulabilir.', 'yedekalma' ),
            'wp-content/plugins/'    => __( 'Bir eklentiye ait dosya. Silinirse o eklenti (ve muhtemelen siteniz) çalışmaz. Enfekte ise eklentiyi Eklentiler ekranından yeniden kurun.', 'yedekalma' ),
            'wp-content/themes/'     => __( 'Bir temaya ait dosya. Silinirse temanız/siteniz bozulabilir. Enfekte ise temayı yeniden kurun.', 'yedekalma' ),
        ];
        foreach ( $load_bearing_dirs as $prefix => $msg ) {
            if ( strpos( $rel, $prefix ) === 0 ) {
                $absPath = rtrim( ABSPATH, '/\\' ) . '/' . $rel;
                if ( $this->ya_is_planted_noncore_file( $absPath, $base, $ext ) ) {
                    return ''; // yerleştirilmiş zararlı → silinebilir
                }
                return $msg; // bileşenin gerçek dosyası → korunur
            }
        }

        return '';
    }

    /**
     * wp-admin/wp-includes altındaki bir dosyanın çekirdeğe AİT OLMADIĞINA (yerleştirilmiş
     * zararlı) dair güçlü işaret var mı? Derlenmiş ikili sihir baytı, çift uzantı veya çekirdekte
     * bulunmayan/uzantısız dosya → true (silinebilir). Aksi halde false (korunur).
     */
    private function ya_is_planted_noncore_file( $absPath, $base, $ext ) {
        // Derlenmiş çalıştırılabilir (ELF/PE/Mach-O) → çekirdek dosyası olamaz.
        $fh = @fopen( $absPath, 'rb' );
        if ( $fh ) {
            $magic = (string) @fread( $fh, 4 );
            @fclose( $fh );
            if ( strlen( $magic ) >= 4 ) {
                if ( $magic === "\x7f\x45\x4c\x46" ) return true;                       // ELF
                if ( substr( $magic, 0, 2 ) === 'MZ' ) return true;                     // PE/EXE
                if ( in_array( $magic, [ "\xfe\xed\xfa\xce","\xfe\xed\xfa\xcf","\xce\xfa\xed\xfe","\xcf\xfa\xed\xfe","\xca\xfe\xba\xbe" ], true ) ) return true; // Mach-O
            }
        }
        // Çift uzantı (ör. shell.php.jpg) → çekirdekte olmaz.
        if ( preg_match( '/\.(?:php|phtml|php[3457]|phps|pht|phar|exe|sh|pl|py|cgi)\.[a-z0-9]+$/i', $base ) ) return true;
        // Çekirdek dosyalarının tipik uzantıları. Bunun dışında (veya uzantısız) ise yerleştirilmiş sayılır.
        $core_ext = [ 'php','js','css','html','htm','png','jpg','jpeg','gif','svg','ico','cur','bmp','webp',
                      'mo','po','pot','json','xml','txt','md','map','ttf','woff','woff2','eot','otf',
                      'dtd','xsd','crt','pem','wav' ];
        if ( $ext === '' || ! in_array( $ext, $core_ext, true ) ) return true;
        return false;
    }

    /** Karantina dizini (uploads/yedekalma-quarantine) — web erişimine kapalı. */
    private function ya_quarantine_dir() {
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): taşınmış sitede ham
        // wp_upload_dir() eski hostun yolunu verir → karantina klasörü OLUŞTURULAMAZ ve
        // temizlenen zararlı dosya "izin hatası" diyerek YERİNDE KALIRDI. Ayrıca daha önce
        // karantinaya alınmış dosyalar "diskte bulunamadı" olup geri yüklenemezdi.
        $base = $this->ya_uploads_base();
        if ( '' === $base ) { return ''; }   // çağıran zaten is_dir/is_writable ile hata veriyor
        $dir = $base . '/yedekalma-quarantine';
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        if ( function_exists( 'yedekalma_harden_backup_dir' ) ) {
            yedekalma_harden_backup_dir( $dir );
        }
        return $dir;
    }

    /**
     * Tehdit dosyasını SİLMEK yerine karantinaya taşır (GERİ ALINABİLİR).
     * Yanlış pozitif bir dosya taşınsa bile "Geri Yükle" ile eski yerine döndürülebilir.
     *
     * @param string $abs_target Taşınacak dosyanın mutlak yolu (doğrulanmış, kök içinde).
     * @param string $rel_path   Kök'e göreli yol (manifest + geri yükleme için).
     * @param string $threat     Tehdit etiketi (bilgi amaçlı).
     * @return array [ ok=>bool, error=>?string, id=>?string ]
     */
    private function ya_quarantine_move( $abs_target, $rel_path, $threat = '' ) {
        $qdir = $this->ya_quarantine_dir();
        if ( ! is_dir( $qdir ) || ! is_writable( $qdir ) ) {
            return [ 'ok' => false, 'error' => __( 'Karantina klasörü oluşturulamadı/yazılamıyor.', 'yedekalma' ) ];
        }
        $rand = function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false, false ) : substr( md5( uniqid( '', true ) ), 0, 12 );
        $id   = (string) time() . '-' . $rand;
        $stored = $qdir . '/' . $id . '.quar';
        // Boyut TAŞIMADAN ÖNCE ölçülür: WP-908 sonrası saklanan dosya bir başlık taşıyor,
        // `filesize($stored)` artık ORİJİNAL boyut değildir. Manifestteki sayı kullanıcıya
        // gösteriliyor — "yedeğin içeriğini yanlış bilmek" sınıfına düşmesin.
        $orig_size = (int) @filesize( $abs_target );

        // ═══ WP-908 (denetim 2026-08-25): KARANTİNA İÇERİĞİ ETKİSİZLEŞTİRİLİR ═══════════
        // KARAR (tek yer, gerekçesiyle): `.quar` dosyaları ARŞİVE ALINIR — geri yükleme
        // tutarlılığı korunsun diye (manifest `wp_options`'ta durur ve DB yedeğiyle gelir;
        // arşivde dosya olmasa manifest var-olmayan dosyaları tarif ederdi). AMA ham zararlı
        // içerik arşivde DÜZ hâlde taşınmaz: burada basit bir XOR ile etkisizleştirilir.
        //
        // Neden bu yön — bu ürünün E-POSTA kararının TERSİ (ya_scan_eml_threat,
        // includes/class-rest-bridge.php): tehditli .eml ARŞİVE HİÇ ALINMAZ, çünkü posta
        // kutusu kaynağın kendisidir ve arşivde olmaması hiçbir şey kaybettirmez. Karantina
        // ise TAM TERSİ: dosya artık YALNIZCA karantinada duruyor (asıl yerinden taşındı),
        // yani arşive almamak veri kaybıdır — yanlış pozitif bir dosya geri yüklenemez
        // olurdu. İki kararın ortak amacı aynı: müşterinin AV'si arşivi karantinaya alıp
        // TÜM yedeği kilitlemesin. Bu yüzden içerik dışlanmıyor, ETKİSİZLEŞTİRİLİYOR.
        //
        // XOR gizlilik SAĞLAMAZ ve sağlaması da gerekmiyor (anahtar başlıkta duruyor);
        // amaç yalnızca imza taramasının dosyayı zararlı olarak tanımamasıdır.
        $tasindi = $this->ya_quar_write_obf( $abs_target, $stored );
        if ( $tasindi && ! @unlink( $abs_target ) ) {
            // İçerik kopyalandı ama asıl dosya silinemedi → tehdit YERİNDE kalmış olurdu;
            // yarım iş bırakmaktansa eski yola düş (rename dosyayı gerçekten taşır).
            @unlink( $stored );
            $tasindi = false;
        }
        if ( ! $tasindi ) {
            // FAIL-OPEN (bilinçli): etkisizleştirme yazılamadıysa dosyayı yine de karantinaya
            // AL — tehdidi sitede bırakmak, arşivde ham durmasından daha pahalıdır.
            @unlink( $stored );
            if ( ! @rename( $abs_target, $stored ) ) {
                if ( ! @copy( $abs_target, $stored ) || ! @unlink( $abs_target ) ) {
                    @unlink( $stored );
                    return [ 'ok' => false, 'error' => __( 'Dosya karantinaya taşınamadı (izin hatası).', 'yedekalma' ) ];
                }
            }
        }

        $manifest = get_option( 'yedekalma_quarantine', [] );
        if ( ! is_array( $manifest ) ) { $manifest = []; }
        $manifest[] = [
            'id'          => $id,
            'orig_rel'    => ltrim( str_replace( '\\', '/', $rel_path ), '/' ),
            'stored'      => basename( $stored ),
            'threat_type' => (string) $threat,
            'time'        => current_time( 'mysql' ),
            // WP-908: ORİJİNAL boyut — saklanan dosya artık başlık + XOR taşıyor.
            'size'        => $orig_size > 0 ? $orig_size : (int) @filesize( $stored ),
        ];
        update_option( 'yedekalma_quarantine', $manifest, false );

        return [ 'ok' => true, 'id' => $id ];
    }

    /** Karantinadaki bir kaydı (id) manifestte bulur. */
    private function ya_quarantine_find( $id, &$manifest ) {
        $manifest = get_option( 'yedekalma_quarantine', [] );
        if ( ! is_array( $manifest ) ) { $manifest = []; }
        foreach ( $manifest as $i => $rec ) {
            if ( isset( $rec['id'] ) && (string) $rec['id'] === (string) $id ) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * Tek bir karantina kaydını fiziksel olarak eski konumuna geri yükler.
     * @return true|string  Başarılıysa true; değilse hata mesajı.
     */
    private function ya_quarantine_restore_one( $rec ) {
        if ( ! is_array( $rec ) || empty( $rec['stored'] ) || empty( $rec['orig_rel'] ) ) {
            return __( 'Karantina kaydı bozuk.', 'yedekalma' );
        }
        $qdir   = $this->ya_quarantine_dir();
        $stored = $qdir . '/' . basename( $rec['stored'] );
        if ( ! is_file( $stored ) ) {
            return __( 'Karantinadaki dosya diskte bulunamadı.', 'yedekalma' );
        }
        // Hedef yolu kök içinde güvenli biçimde çöz (dizin-atlatma engeli).
        $root      = rtrim( ABSPATH, '/\\' );
        $real_root = realpath( $root );
        $dest      = $root . '/' . ltrim( $rec['orig_rel'], '/\\' );
        $dest_dir  = dirname( $dest );
        // WP-925 (denetim 2026-08-28): `wp_mkdir_p()` hapis kontrolünden ÖNCE koşuyordu →
        // kurcalanmış defterdeki `..` içeren bir `orig_rel`, kök DIŞINDA keyfî dizin
        // açtırabiliyordu. Dizin yaratmak da bir YAN ETKİDİR ve realpath tabanlı kontrol
        // dizin daha yokken zaten ölçemez; bu yüzden METİNSEL eleme mkdir'den ÖNCE yapılır.
        $ya_rel = str_replace( chr( 92 ), '/', (string) $rec['orig_rel'] );
        if ( '' === trim( $ya_rel, '/' ) || preg_match( '#(^|/)\.\.(/|$)#', $ya_rel ) ) {
            return __( 'Geçersiz geri yükleme hedefi.', 'yedekalma' );
        }
        if ( ! file_exists( $dest_dir ) ) { wp_mkdir_p( $dest_dir ); }
        $real_dest_dir = realpath( $dest_dir );
        // Path-jail (2026-07-27 denetim): ayraç-sonlu prefix. Eskiden sondaki ayraç yoktu →
        // ABSPATH '/var/www/html' iken '/var/www/html2/...' kardeş dizini prefix testini
        // GEÇİYORDU (kaçış). Kökün KENDİSİNE (dosya doğrudan ABSPATH'te) izin verilir.
        if ( $real_dest_dir === false || ( $real_dest_dir !== $real_root && strpos( $real_dest_dir, $real_root . DIRECTORY_SEPARATOR ) !== 0 ) ) {
            return __( 'Geçersiz geri yükleme hedefi.', 'yedekalma' );
        }
        // WP-908: saklanan dosya etkisizleştirilmiş olabilir → çözerek geri yaz.
        // GERİYE UYUM: 1.59.x ve öncesinde karantinaya alınmış DÜZ `.quar` dosyalarında
        // başlık YOKTUR; başlık yoksa ham kabul edilir ve eski rename/copy yolu koşar.
        if ( self::ya_quar_is_obf( $stored ) ) {
            if ( ! $this->ya_quar_read_obf( $stored, $dest ) ) {
                return __( 'Dosya eski konumuna geri yüklenemedi (izin hatası).', 'yedekalma' );
            }
            @unlink( $stored );
            return true;
        }
        if ( ! @rename( $stored, $dest ) ) {
            if ( ! @copy( $stored, $dest ) || ! @unlink( $stored ) ) {
                return __( 'Dosya eski konumuna geri yüklenemedi (izin hatası).', 'yedekalma' );
            }
        }
        return true;
    }

    /**
     * WP-908 — Karantina dosya biçimi: `YAQ1:` + 32 hex anahtar + `:` + XOR'lanmış gövde.
     *
     * Anahtar başlıkta AÇIK durur; bu bir ŞİFRELEME DEĞİLDİR ve öyle sunulmamalıdır.
     * Tek amacı, arşive giren ham zararlı içeriğin imza taramalarınca TANINMAMASIDIR
     * (müşterinin AV'si tüm yedek arşivini karantinaya alırsa yedeğin tamamı erişilemez
     * olur — bu üründe kabul edilemez). Karar gerekçesi ya_quarantine_move() içinde.
     */
    const QUAR_MAGIC = 'YAQ1:';

    /** Saklanan karantina dosyası etkisizleştirilmiş biçimde mi? (eski düz dosyalar: false) */
    private static function ya_quar_is_obf( $path ) {
        $fh = @fopen( $path, 'rb' );
        if ( ! $fh ) { return false; }
        $bas = @fread( $fh, strlen( self::QUAR_MAGIC ) );
        @fclose( $fh );
        return ( $bas === self::QUAR_MAGIC );
    }

    /**
     * XOR akışı — anahtar hizası korunur (parça boyu anahtar uzunluğunun katı).
     * Tüm dosyayı belleğe ALMAZ: karantinaya devasa bir dosya düşerse OOM olmasın.
     */
    private static function ya_quar_stream_xor( $in, $out, $key ) {
        $klen = strlen( $key );
        if ( $klen < 1 ) { return false; }
        $blok = $klen * 4096;                       // 64 KB, anahtar hizasında
        $mask = str_repeat( $key, (int) ( $blok / $klen ) );
        while ( ! feof( $in ) ) {
            $veri = fread( $in, $blok );
            if ( $veri === false || $veri === '' ) { break; }
            $n = strlen( $veri );
            // PHP'de `^` iki DİZEDE bayt bazında çalışır (kısa olanın uzunluğunca).
            if ( fwrite( $out, $veri ^ substr( $mask, 0, $n ) ) === false ) { return false; }
        }
        return true;
    }

    /** Kaynağı etkisizleştirerek hedefe yaz (kaynağı SİLMEZ). @return bool */
    private function ya_quar_write_obf( $src, $dst ) {
        $key = function_exists( 'random_bytes' ) ? @random_bytes( 16 ) : '';
        if ( strlen( (string) $key ) !== 16 ) { $key = substr( md5( uniqid( '', true ) ), 0, 16 ); }
        $in = @fopen( $src, 'rb' );
        if ( ! $in ) { return false; }
        $out = @fopen( $dst, 'wb' );
        if ( ! $out ) { @fclose( $in ); return false; }
        $ok = ( @fwrite( $out, self::QUAR_MAGIC . bin2hex( $key ) . ':' ) !== false )
              && self::ya_quar_stream_xor( $in, $out, $key );
        @fclose( $in );
        @fclose( $out );
        return (bool) $ok;
    }

    /** Etkisizleştirilmiş karantina dosyasını ÇÖZEREK hedefe yaz. @return bool */
    private function ya_quar_read_obf( $src, $dst ) {
        $in = @fopen( $src, 'rb' );
        if ( ! $in ) { return false; }
        $basUz = strlen( self::QUAR_MAGIC ) + 33;   // sihir + 32 hex + ':'
        $bas   = @fread( $in, $basUz );
        if ( ! is_string( $bas ) || strlen( $bas ) < $basUz || substr( $bas, -1 ) !== ':' ) {
            @fclose( $in );
            return false;
        }
        $hex = substr( $bas, strlen( self::QUAR_MAGIC ), 32 );
        if ( ! preg_match( '/^[0-9a-f]{32}$/', $hex ) ) { @fclose( $in ); return false; }
        $key = hex2bin( $hex );
        $out = @fopen( $dst, 'wb' );
        if ( ! $out ) { @fclose( $in ); return false; }
        $ok = self::ya_quar_stream_xor( $in, $out, $key );
        @fclose( $in );
        @fclose( $out );
        if ( ! $ok ) { @unlink( $dst ); }
        return (bool) $ok;
    }

    /** Karantinadaki BİR dosyayı ESKİ yerine geri yükler (yanlış pozitif kurtarma). */
    public function ajax_scanner_restore_quarantine() {
        $this->check_perm();
        $id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        if ( $id === '' ) {
            wp_send_json_error( [ 'message' => __( 'Geri yüklenecek kayıt belirtilmedi.', 'yedekalma' ) ], 400 );
        }
        $idx = $this->ya_quarantine_find( $id, $manifest );
        if ( $idx < 0 ) {
            wp_send_json_error( [ 'message' => __( 'Karantina kaydı bulunamadı.', 'yedekalma' ) ], 404 );
        }
        $rec = $manifest[ $idx ];
        $result = $this->ya_quarantine_restore_one( $rec );
        if ( $result !== true ) {
            wp_send_json_error( [ 'message' => $result ], 500 );
        }
        array_splice( $manifest, $idx, 1 );
        update_option( 'yedekalma_quarantine', $manifest, false );
        wp_send_json_success( [ 'message' => sprintf( __( 'Dosya geri yüklendi: %s', 'yedekalma' ), $rec['orig_rel'] ) ] );
    }

    /** Karantinadaki TÜM dosyaları eski konumlarına geri yükler. */
    public function ajax_scanner_restore_all_quarantine() {
        $this->check_perm();
        $manifest = get_option( 'yedekalma_quarantine', [] );
        if ( ! is_array( $manifest ) || empty( $manifest ) ) {
            wp_send_json_error( [ 'message' => __( 'Karantinada geri yüklenecek dosya yok.', 'yedekalma' ) ], 400 );
        }
        $restored = 0; $failed = []; $remaining = [];
        foreach ( $manifest as $rec ) {
            $result = $this->ya_quarantine_restore_one( $rec );
            if ( $result === true ) {
                $restored++;
            } else {
                $failed[]    = [ 'path' => $rec['orig_rel'] ?? '', 'error' => $result ];
                $remaining[] = $rec; // başarısızlar karantinada kalsın
            }
        }
        update_option( 'yedekalma_quarantine', $remaining, false );
        if ( $restored > 0 && empty( $failed ) ) {
            wp_send_json_success( [ 'message' => sprintf( __( 'Tüm dosyalar geri yüklendi (%d adet).', 'yedekalma' ), $restored ) ] );
        } elseif ( $restored > 0 ) {
            wp_send_json_success( [ 'message' => sprintf( __( '%d dosya geri yüklendi, %d dosya geri yüklenemedi.', 'yedekalma' ), $restored, count( $failed ) ), 'failed' => $failed ] );
        } else {
            wp_send_json_error( [ 'message' => __( 'Hiçbir dosya geri yüklenemedi. Sunucu izinlerini kontrol edin.', 'yedekalma' ), 'failed' => $failed ], 500 );
        }
    }

    /** Karantinadaki BİR kaydı KALICI olarak siler (site sağlamsa temizlik). */
    public function ajax_scanner_purge_quarantine() {
        $this->check_perm();
        $id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        if ( $id === '' ) {
            wp_send_json_error( [ 'message' => __( 'Silinecek kayıt belirtilmedi.', 'yedekalma' ) ], 400 );
        }
        $idx = $this->ya_quarantine_find( $id, $manifest );
        if ( $idx < 0 ) {
            wp_send_json_error( [ 'message' => __( 'Karantina kaydı bulunamadı.', 'yedekalma' ) ], 404 );
        }
        $qdir = $this->ya_quarantine_dir();
        $stored = $qdir . '/' . basename( $manifest[ $idx ]['stored'] );
        if ( is_file( $stored ) ) { @unlink( $stored ); }
        array_splice( $manifest, $idx, 1 );
        update_option( 'yedekalma_quarantine', $manifest, false );
        wp_send_json_success( [ 'message' => __( 'Karantinadaki dosya kalıcı olarak silindi.', 'yedekalma' ) ] );
    }

    /** Karantinadaki TÜM dosyaları KALICI olarak siler. */
    public function ajax_scanner_purge_all_quarantine() {
        $this->check_perm();
        $manifest = get_option( 'yedekalma_quarantine', [] );
        if ( ! is_array( $manifest ) ) { $manifest = []; }
        $qdir = $this->ya_quarantine_dir();
        $n = 0;
        foreach ( $manifest as $rec ) {
            if ( empty( $rec['stored'] ) ) continue;
            $stored = $qdir . '/' . basename( $rec['stored'] );
            if ( is_file( $stored ) ) { @unlink( $stored ); }
            $n++;
        }
        update_option( 'yedekalma_quarantine', [], false );
        wp_send_json_success( [ 'message' => sprintf( __( 'Karantinadaki %d dosya kalıcı olarak silindi.', 'yedekalma' ), $n ) ] );
    }

    public function ajax_scanner_delete_file() {
        $this->check_perm();
        
        $filepath = isset( $_POST['filepath'] ) ? sanitize_text_field( wp_unslash( $_POST['filepath'] ) ) : '';
        if ( empty( $filepath ) ) {
            wp_send_json_error( [ 'message' => __( 'Silinecek dosya belirtilmedi.', 'yedekalma' ) ], 400 );
        }

        if ( $this->is_critical_wp_file( $filepath ) ) {
            wp_send_json_error( [ 'message' => __( 'Kritik WordPress çekirdek dosyalarının silinmesi sitenizi çökerteceği için engellenmiştir. Bu dosyayı temiz bir WordPress sürümüyle değiştirmeniz veya FTP üzerinden temizlemeniz gerekir.', 'yedekalma' ) ], 403 );
        }
        
        $root = ABSPATH;
        $real_root = realpath( $root );
        $target_path = realpath( $root . '/' . ltrim( $filepath, '/\\' ) );
        
        // Path-jail (2026-07-27 denetim): ayraç-sonlu prefix — kardeş dizin ('/var/www/html2')
        // kaçışını kapatır (dosya hedefi kökün kendisine asla eşit olmaz).
        if ( $target_path === false || strpos( $target_path, $real_root . DIRECTORY_SEPARATOR ) !== 0 ) {
            wp_send_json_error( [ 'message' => __( 'Geçersiz veya yetkisiz dosya yolu.', 'yedekalma' ) ], 403 );
        }
        
        if ( ! is_file( $target_path ) ) {
            wp_send_json_error( [ 'message' => __( 'Dosya bulunamadı veya bir dizin.', 'yedekalma' ) ], 404 );
        }

        // SİLMEK yerine KARANTİNAYA al (geri alınabilir → yanlış pozitifte site çökmez).
        $q = $this->ya_quarantine_move( $target_path, $filepath );
        if ( ! empty( $q['ok'] ) ) {
            $saved_threats = get_option( 'yedekalma_scan_threats', [] );
            if ( is_array( $saved_threats ) ) {
                $updated_threats = [];
                foreach ( $saved_threats as $t ) {
                    $t_path = is_array( $t ) ? ( $t['file_path'] ?? '' ) : ( $t->file_path ?? '' );
                    if ( $t_path !== $filepath ) {
                        $updated_threats[] = $t;
                    }
                }
                update_option( 'yedekalma_scan_threats', $updated_threats );
            }
            wp_send_json_success( [ 'message' => __( 'Dosya karantinaya alındı. Siteniz bozulursa "Karantina" bölümünden geri yükleyebilirsiniz.', 'yedekalma' ) ] );
        } else {
            wp_send_json_error( [ 'message' => isset( $q['error'] ) ? $q['error'] : __( 'Dosya karantinaya alınamadı. Sunucu izinlerini kontrol edin.', 'yedekalma' ) ], 500 );
        }
    }

    public function ajax_scanner_delete_files() {
        $this->check_perm();
        
        $filepaths = isset( $_POST['filepaths'] ) ? (array) $_POST['filepaths'] : [];
        if ( empty( $filepaths ) ) {
            wp_send_json_error( [ 'message' => __( 'Silinecek dosya belirtilmedi.', 'yedekalma' ) ], 400 );
        }
        
        $root = ABSPATH;
        $real_root = realpath( $root );
        
        $deleted = [];
        $failed = [];
        
        foreach ( $filepaths as $filepath ) {
            $filepath = sanitize_text_field( wp_unslash( (string) $filepath ) );

            if ( $this->is_critical_wp_file( $filepath ) ) {
                $failed[] = [ 'path' => $filepath, 'error' => __( 'Kritik WordPress çekirdek dosyası silinemez.', 'yedekalma' ) ];
                continue;
            }

            $target_path = realpath( $root . '/' . ltrim( $filepath, '/\\' ) );
            
            // WP-905 (denetim 2026-08-28): ayraç-sonlu prefix. Tekil ikizi (52 satır yukarıda)
            // 2026-07-27'de düzeltilmiş, TOPLU dal eski biçimde kalmıştı. Ayraçsız test
            // ABSPATH '/home/u/public_html' iken '../public_html_old/wp-config.php' yolunu
            // GEÇİRİYOR ve dosya kaynağından SİLİNİP karantinaya taşınıyordu.
            if ( $target_path === false || strpos( $target_path, $real_root . DIRECTORY_SEPARATOR ) !== 0 ) {
                $failed[] = [ 'path' => $filepath, 'error' => __( 'Geçersiz veya yetkisiz dosya yolu.', 'yedekalma' ) ];
                continue;
            }
            
            if ( ! is_file( $target_path ) ) {
                $failed[] = [ 'path' => $filepath, 'error' => __( 'Dosya bulunamadı.', 'yedekalma' ) ];
                continue;
            }

            // SİLMEK yerine KARANTİNAYA al (geri alınabilir).
            $q = $this->ya_quarantine_move( $target_path, $filepath );
            if ( ! empty( $q['ok'] ) ) {
                $deleted[] = $filepath;
            } else {
                $failed[] = [ 'path' => $filepath, 'error' => isset( $q['error'] ) ? $q['error'] : __( 'Dosya karantinaya alınamadı. İzin hatası.', 'yedekalma' ) ];
            }
        }
        
        if ( count( $deleted ) > 0 ) {
            $saved_threats = get_option( 'yedekalma_scan_threats', [] );
            if ( is_array( $saved_threats ) ) {
                $updated_threats = [];
                foreach ( $saved_threats as $t ) {
                    $t_path = is_array( $t ) ? ( $t['file_path'] ?? '' ) : ( $t->file_path ?? '' );
                    if ( ! in_array( $t_path, $deleted ) ) {
                        $updated_threats[] = $t;
                    }
                }
                update_option( 'yedekalma_scan_threats', $updated_threats );
            }
        }
        
        if ( count( $deleted ) > 0 && count( $failed ) === 0 ) {
            wp_send_json_success( [ 'message' => sprintf( __( '%d adet tehdit dosyası karantinaya alındı (geri alınabilir).', 'yedekalma' ), count( $deleted ) ) ] );
        } elseif ( count( $deleted ) > 0 ) {
            wp_send_json_success( [
                'message' => sprintf( __( '%d adet dosya karantinaya alındı, %d adet dosya işlenemedi (korumalı/hatalı).', 'yedekalma' ), count( $deleted ), count( $failed ) ),
                'failed' => $failed
            ] );
        } else {
            wp_send_json_error( [
                'message' => __( 'Seçilen dosyaların hiçbiri karantinaya alınamadı (korumalı olabilir veya izin hatası).', 'yedekalma' ),
                'failed' => $failed
            ], 500 );
        }
    }

    public function maybe_increase_upload_limits() {
        // GÜVENLİK / WP.org uyumu (en-az-ayrıcalık): sınır artışını YALNIZCA Yedekalma
        // ekranlarında veya eklentinin kendi AJAX uçlarında uygula. Aksi halde tüm wp-admin'de
        // ve site genel PHP yapılandırmasında (.user.ini) gereksiz değişiklik yapılır — bu,
        // "global init raise yapılmıyor" (1.8.4) beyanıyla da çelişiyordu.
        // ⚠ YETKİ KAPISI (denetim 2026-08-18, WP-503): bu kanca `admin_init`'te çalışır ve
        // `admin_init` HER wp-admin isteğinde, HER rolde tetiklenir. Tek kapı bir SORGU
        // PARAMETRESİ olduğu için en düşük yetkili kullanıcı (Abone) bile
        // `/wp-admin/profile.php?page=yedekalma` isteğiyle site kökünde kalıcı bir `.user.ini`
        // yazdırabiliyordu — üstelik `uninstall.php` o dosyayı GERİ ALMIYOR.
        // Kardeş kancalar bunu doğru yapıyor: `handle_admin_actions` → `current_user_can`,
        // `handle_support_submit` → cap + nonce. Sapan tek yer burasıydı.
        if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $ya_page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $ya_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        $on_plugin = ( strpos( $ya_page, self::MENU_SLUG ) === 0 ) || ( strpos( $ya_action, 'yedekalma_' ) === 0 );
        if ( ! $on_plugin ) {
            return;
        }

        @ini_set( 'memory_limit', '512M' );
        @ini_set( 'max_execution_time', '300' );
        // NOT: upload_max_filesize / post_max_size PHP_INI_PERDIR'dir; ini_set() ile çalışma
        // anında değişmez → yalnızca .user.ini üzerinden (aşağıda) etkili olur.

        $user_ini = ABSPATH . '.user.ini';
        if ( is_writable( ABSPATH ) || ( file_exists( $user_ini ) && is_writable( $user_ini ) ) ) {
            $current_content = file_exists( $user_ini ) ? @file_get_contents( $user_ini ) : '';
            if ( strpos( $current_content, 'upload_max_filesize' ) === false ) {
                $content = "\n; Yedekalma eklentisi tarafindan otomatik yukleme siniri artirma ayarlari\n" .
                           "upload_max_filesize = 512M\n" .
                           "post_max_size = 512M\n" .
                           "memory_limit = 512M\n" .
                           "max_execution_time = 300\n";
                @file_put_contents( $user_ini, $current_content . $content );
            }
        }
    }

    public function filter_upload_size_limit( $limit ) {
        $desired_limit = 512 * 1024 * 1024; // 512MB
        if ( $limit < $desired_limit ) {
            return $desired_limit;
        }
        return $limit;
    }
}
