<?php
/**
 * Yedekalma — Otomatik güncelleme (opt-in) + "yeni sürüm var" hatırlatması.
 *
 * NEDEN VAR: PHP Yedekleme Modülü'nü panel UZAKTAN güncelleyebiliyor (AgentUpdateService
 * imzalı paketi kendisi iter). WordPress eklentisi ise wordpress.org üzerinden dağıtılır —
 * paketi biz GÖNDEREMEYİZ, güncellemeyi site sahibi yapar. Sahibi unutursa hata düzeltmeleri
 * ve yeni yedek fazları o siteye HİÇ ulaşmaz; eski eklenti sessizce çalışmaya devam eder.
 *
 * ÇÖZÜM iki katman:
 *   1) WordPress'in KENDİ otomatik güncelleyicisini (WP 5.5+) bu eklenti için açtırmak.
 *      Açıldığında yeni sürüm yayınlandıktan sonra WP'nin cron'u siteyi kendiliğinden
 *      günceller — müşteri hiçbir şey yapmaz. Anahtar çekirdeğin `auto_update_plugins`
 *      site-option'ıdır: Eklentiler ekranındaki "Otomatik güncellemeler" bağlantısıyla
 *      AYNI kayıt → iki arayüz birbiriyle tutarlı kalır, tercih tek yerde durur.
 *      (`auto_update_plugin` FİLTRESİ bilerek kullanılmadı: filtre kullanıcının çekirdek
 *      arayüzündeki tercihini EZER ve kullanıcı geri kapatamaz.)
 *   2) Açtırmayanlar için: güncelleme beklerken tek tıkla güncelleme bağlantısı.
 *      Kaynak WordPress'in kendi `update_plugins` transient'idir — panele SORULMAZ,
 *      ek harici bağlantı YOKTUR (WP.org Kılavuz 6 / phone-home uyumu).
 *
 * SAYGI KURALLARI (WP.org Kılavuz): otomatik güncelleme ASLA sessizce açılmaz (açık rıza),
 * bildirimler yalnız Yedekalma sayfaları + Kontrol Paneli'nde çıkar, kapatılabilir ve
 * kapatıldığında bir daha ısrar etmez.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Yedekalma_Auto_Update' ) ) :

final class Yedekalma_Auto_Update {

    /** Opt-in isteminin durumu: '' (henüz sorulmadı) | 'dismissed' (kullanıcı istemedi). */
    const PROMPT_OPTION = 'yedekalma_autoupdate_prompt';

    /** "Yeni sürüm var" bildiriminin kapatıldığı SÜRÜM (yeni sürümde tekrar gösterilir). */
    const NOTICE_OPTION = 'yedekalma_update_notice_dismissed';

    public static function init() {
        add_action( 'admin_init', array( __CLASS__, 'handle_action' ) );
        add_action( 'admin_notices', array( __CLASS__, 'render_notices' ) );
        add_action( 'network_admin_notices', array( __CLASS__, 'render_notices' ) );
    }

    // ─────────────────────────────────────────────────────────────
    // DURUM
    // ─────────────────────────────────────────────────────────────

    /** 'yedekalma/yedekalma.php' — çekirdeğin eklentiyi tanıdığı ad. */
    public static function plugin_file() {
        return plugin_basename( YEDEKALMA_PLUGIN_FILE );
    }

    /**
     * Bu eklenti için otomatik güncelleme açık mı?
     * Yalnız option okur → her bağlamda (cron/REST/front-end) güvenle çağrılabilir.
     */
    public static function is_enabled() {
        $list = get_site_option( 'auto_update_plugins', array() );
        return is_array( $list ) && in_array( self::plugin_file(), $list, true );
    }

    /**
     * Çekirdek bu sitede EKLENTİ otomatik güncellemesine izin veriyor mu?
     * (WP < 5.5, AUTOMATIC_UPDATER_DISABLED, DISALLOW_FILE_MODS, barındırıcı filtresi…)
     * NOT: wp_is_auto_update_enabled_for_type() wp-admin tarafındadır — yalnız yönetim
     * bağlamında çağırın; bu yüzden nabız yükünde is_enabled() kullanılır, bu DEĞİL.
     */
    public static function is_supported() {
        if ( ! function_exists( 'wp_is_auto_update_enabled_for_type' ) ) {
            $file = ABSPATH . 'wp-admin/includes/update.php';
            if ( is_admin() && file_exists( $file ) ) {
                require_once $file;
            }
        }
        if ( ! function_exists( 'wp_is_auto_update_enabled_for_type' ) ) {
            return false; // WP 5.5 öncesi → çekirdek otomatik güncelleme yok.
        }
        return (bool) wp_is_auto_update_enabled_for_type( 'plugin' );
    }

    /** Otomatik güncellemeyi aç/kapat (çekirdeğin kendi kaydına yazar). */
    public static function set_enabled( $on ) {
        $file = self::plugin_file();
        $list = get_site_option( 'auto_update_plugins', array() );
        if ( ! is_array( $list ) ) {
            $list = array();
        }
        if ( $on ) {
            if ( ! in_array( $file, $list, true ) ) {
                $list[] = $file;
            }
        } else {
            $list = array_values( array_diff( $list, array( $file ) ) );
        }
        update_site_option( 'auto_update_plugins', $list );
    }

    /**
     * Bekleyen güncellemenin sürümü ('' = yok).
     * Kaynak: WordPress'in kendi güncelleme transient'i (wordpress.org ile senkron).
     */
    public static function pending_version() {
        $t    = get_site_transient( 'update_plugins' );
        $file = self::plugin_file();
        if ( is_object( $t ) && ! empty( $t->response[ $file ]->new_version ) ) {
            return (string) $t->response[ $file ]->new_version;
        }
        return '';
    }

    /** Tek tık güncelleme adresi (çekirdeğin yükleyicisi — nonce'lu). */
    public static function upgrade_url() {
        $file = self::plugin_file();
        return wp_nonce_url(
            self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ),
            'upgrade-plugin_' . $file
        );
    }

    // ─────────────────────────────────────────────────────────────
    // BİLDİRİMLER
    // ─────────────────────────────────────────────────────────────

    /** Bu ekranda bildirim gösterilebilir mi? (Yedekalma sayfaları + Kontrol Paneli) */
    private static function screen_ok() {
        // Çoklu site: eklenti güncellemesi YALNIZ ağ yöneticisindedir — alt sitelerde
        // gösterip kullanıcıyı yapamayacağı bir işe yönlendirmeyelim.
        if ( is_multisite() && ! is_network_admin() ) {
            return false;
        }
        if ( ! current_user_can( 'update_plugins' ) ) {
            return false;
        }
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( strpos( $page, 'yedekalma' ) === 0 ) {
            return true;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $id     = $screen ? (string) $screen->id : '';
        return in_array( $id, array( 'dashboard', 'dashboard-network' ), true );
    }

    /** İşlem bağlantısı (aç / kapat / istemi kapat / bildirimi kapat). */
    private static function action_url( $do ) {
        $base = remove_query_arg( array( 'ya_au', '_wpnonce' ) );
        return wp_nonce_url( add_query_arg( 'ya_au', $do, $base ), 'yedekalma_auto_update' );
    }

    public static function render_notices() {
        if ( ! self::screen_ok() ) {
            return;
        }

        $pending = self::pending_version();
        $enabled = self::is_enabled();

        // 1) Bekleyen güncelleme → tek tıkla güncelle.
        //    Otomatik güncelleme AÇIK olsa bile gösterilir: çekirdek güncelleyicisi WP-Cron'a
        //    bağlıdır, pek çok sitede WP-Cron kapalıdır (DISABLE_WP_CRON) veya hiç tetiklenmez;
        //    o sitelerde güncelleme kendiliğinden ASLA gelmez. Bildirim tek çıkış kapısıdır.
        if ( $pending !== '' && (string) get_option( self::NOTICE_OPTION, '' ) !== $pending ) {
            echo '<div class="notice notice-warning" style="border-left-color:#f59e0b;padding:14px 16px;">';
            echo '<p style="font-size:14px;margin:0 0 10px;">';
            echo wp_kses_post( sprintf(
                /* translators: 1: installed version, 2: new version */
                __( '<strong>Yedekalma\'nın yeni sürümü hazır: v%2$s</strong> (bu sitede v%1$s yüklü). Güncellemeyi ertelerseniz yeni sürümdeki hata düzeltmeleri ve yedekleme iyileştirmeleri bu siteye ulaşmaz.', 'yedekalma' ),
                esc_html( YEDEKALMA_VERSION ),
                esc_html( $pending )
            ) );
            echo '</p><p style="margin:0;">';
            echo '<a href="' . esc_url( self::upgrade_url() ) . '" class="button button-primary" style="margin-right:8px;">'
                . esc_html__( 'Şimdi güncelle', 'yedekalma' ) . '</a>';
            if ( ! $enabled && self::is_supported() ) {
                echo '<a href="' . esc_url( self::action_url( 'enable' ) ) . '" class="button" style="margin-right:8px;">'
                    . esc_html__( 'Bundan sonra otomatik güncellensin', 'yedekalma' ) . '</a>';
            }
            echo '<a href="' . esc_url( self::action_url( 'hide' ) ) . '" class="button-link" style="color:#64748b;">'
                . esc_html__( 'Bu sürüm için hatırlatma', 'yedekalma' ) . '</a>';
            echo '</p></div>';
            return; // Aynı anda iki bildirimle boğma.
        }

        // 2) Otomatik güncelleme kapalı → bir kez, kibarca öner.
        if ( $enabled || ! self::is_supported() ) {
            return;
        }
        if ( (string) get_option( self::PROMPT_OPTION, '' ) === 'dismissed' ) {
            return;
        }

        echo '<div class="notice notice-info" style="border-left-color:#2563eb;padding:14px 16px;">';
        echo '<p style="font-size:14px;margin:0 0 10px;">';
        echo wp_kses_post( __( '<strong>Yedekalma kendini otomatik güncellesin mi?</strong> Yedekleme eklentisinin güncel kalması önemlidir: düzeltmeler ve yeni yedekleme yetenekleri siteye ancak güncellemeyle gelir. Açarsanız WordPress yeni sürümü kendisi kurar — sizin bir şey yapmanız gerekmez. İstediğiniz an kapatabilirsiniz.', 'yedekalma' ) );
        echo '</p><p style="margin:0;">';
        echo '<a href="' . esc_url( self::action_url( 'enable' ) ) . '" class="button button-primary" style="margin-right:8px;">'
            . esc_html__( 'Otomatik güncellemeyi aç', 'yedekalma' ) . '</a>';
        echo '<a href="' . esc_url( self::action_url( 'dismiss' ) ) . '" class="button-link" style="color:#64748b;">'
            . esc_html__( 'Şimdi değil', 'yedekalma' ) . '</a>';
        echo '</p></div>';
    }

    // ─────────────────────────────────────────────────────────────
    // İŞLEM
    // ─────────────────────────────────────────────────────────────

    public static function handle_action() {
        if ( ! isset( $_GET['ya_au'] ) ) {
            return;
        }
        if ( ! current_user_can( 'update_plugins' ) ) {
            return;
        }
        check_admin_referer( 'yedekalma_auto_update' );

        $do = sanitize_key( wp_unslash( $_GET['ya_au'] ) );
        if ( $do === 'enable' ) {
            self::set_enabled( true );
            update_option( self::PROMPT_OPTION, 'done', false );
        } elseif ( $do === 'disable' ) {
            self::set_enabled( false );
            // Kullanıcı bilinçli kapattı → tekrar "açar mısın" diye ısrar etme.
            update_option( self::PROMPT_OPTION, 'dismissed', false );
        } elseif ( $do === 'dismiss' ) {
            update_option( self::PROMPT_OPTION, 'dismissed', false );
        } elseif ( $do === 'hide' ) {
            $pending = self::pending_version();
            if ( $pending !== '' ) {
                update_option( self::NOTICE_OPTION, $pending, false );
            }
        }

        $back = remove_query_arg( array( 'ya_au', '_wpnonce' ) );
        wp_safe_redirect( $back ? $back : admin_url() );
        exit;
    }
}

endif;
