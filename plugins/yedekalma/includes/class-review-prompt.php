<?php
/**
 * Yorum isteği (WP.org değerlendirme) — saygılı, tek-seferlik istem.
 *
 * WP.org Kılavuz uyumu: YALNIZCA kullanıcı değeri gördükten SONRA (en az 3 BAŞARILI yedek)
 * ve YALNIZCA Yedekalma yönetim sayfalarında gösterilir; global wp-admin'i kirletmez.
 * Israrcı değildir — "Daha sonra" 30 gün erteler, "Değerlendirdim/Kapat" bir daha göstermez.
 * Hiçbir harici bağlantı yapmaz; kullanıcı "Puan ver"e tıklarsa yeni sekmede WP.org açılır.
 *
 * SUNUM (2026-08-08 değişti): Eskiden her Yedekalma sayfasının TEPESİNDE tam genişlikte bir
 * `notice` kutusuydu. İki satır metin + üç buton, sayfanın ilk ekranından kalıcı olarak yer
 * yiyordu — üstelik istem kapatılana kadar HER sayfada. Artık sağ kenarda ince bir sekme
 * duruyor; asıl metin ancak kullanıcı sekmeye tıklarsa modalda açılıyor. İstem aynı istem,
 * ama içerik akışından çıktı: görünürlüğü koruyup yer kaplamasını bitiriyor.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Yedekalma_Review_Prompt' ) ) :

final class Yedekalma_Review_Prompt {

    /** Durum option anahtarı: [ state => pending|done, snooze_until => ts, first_ts => ts ]. */
    const OPTION = 'yedekalma_review_prompt';

    /** Bildirimi tetikleyen eşik: bu kadar BAŞARILI yedek biriktikten sonra sor. */
    const MIN_SUCCESS = 3;

    /** "Daha sonra" erteleme süresi (saniye) — 30 gün. */
    const SNOOZE = 2592000;

    /** WP.org değerlendirme sayfası (yeni yorum). */
    const REVIEW_URL = 'https://wordpress.org/support/plugin/yedekalma/reviews/#new-post';

    public static function init() {
        // admin_notices DEĞİL: bildirim alanına konan her şey sayfanın en tepesinde tam
        // genişlikte yer kaplar. Sekme + modal sayfa akışının DIŞINDA durmalı → footer.
        add_action( 'admin_footer', array( __CLASS__, 'maybe_render' ) );
        add_action( 'admin_init', array( __CLASS__, 'handle_action' ) );
    }

    /** Durum kaydını normalize ederek döner. */
    private static function state() {
        $s = get_option( self::OPTION, array() );
        if ( ! is_array( $s ) ) {
            $s = array();
        }
        return wp_parse_args( $s, array(
            'state'        => 'pending',
            'snooze_until' => 0,
            'first_ts'     => 0,
        ) );
    }

    /** BAŞARILI yerel yedek sayısı ('yedekalma_local_backups' içinden). */
    private static function success_count() {
        $list = get_option( 'yedekalma_local_backups', array() );
        if ( ! is_array( $list ) ) {
            return 0;
        }
        $n = 0;
        foreach ( $list as $b ) {
            if ( is_array( $b ) && isset( $b['status'] ) && $b['status'] === 'success' ) {
                $n++;
            }
        }
        // Panel/bulut + ANLIK yedekler yerel listeye girmez → ayrı sayaç da katılır. Aksi halde
        // yorum istemi YALNIZ yerel-mod kullananlara çıkardı; asıl aktif (panele bağlı) kullanıcılar
        // hiç sorulmazdı → WP.org yorum sayısı büyümezdi.
        $n += (int) get_option( 'yedekalma_backup_total', 0 );
        return $n;
    }

    /** Şu an bildirim gösterilmeli mi? */
    private static function should_show() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }
        // Yalnızca Yedekalma yönetim sayfaları — global wp-admin'i rahatsız etme.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( strpos( $page, 'yedekalma' ) !== 0 ) {
            return false;
        }
        $s = self::state();
        if ( $s['state'] === 'done' ) {
            return false;
        }
        if ( (int) $s['snooze_until'] > time() ) {
            return false; // erteleme sürüyor
        }
        return self::success_count() >= self::MIN_SUCCESS;
    }

    public static function maybe_render() {
        if ( ! self::should_show() ) {
            return;
        }
        // İlk gösterim zamanını damgala (analitik/erteleme mantığı için).
        $s = self::state();
        if ( empty( $s['first_ts'] ) ) {
            $s['first_ts'] = time();
            update_option( self::OPTION, $s, false );
        }

        $rate_url  = wp_nonce_url( admin_url( 'admin.php?page=' . ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'yedekalma' ) . '&ya_review=rate' ), 'yedekalma_review' );
        $done_url  = wp_nonce_url( admin_url( 'admin.php?page=' . ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'yedekalma' ) . '&ya_review=done' ), 'yedekalma_review' );
        $later_url = wp_nonce_url( admin_url( 'admin.php?page=' . ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'yedekalma' ) . '&ya_review=later' ), 'yedekalma_review' );

        // RTL yönetim dillerinde (ör. Arapça) sekme SOL kenara geçmeli; sağda kalırsa
        // içerik yönüyle ters düşer ve menünün üstüne biner.
        $side = is_rtl() ? 'left' : 'right';
        ?>
        <style>
        /* Sekme SAĞ ALT köşede durur, dikey ORTADA değil. Ortadayken göz hizasına ve
           sayfanın okunan bölgesine denk geliyordu: uzun ayar sayfalarında içeriğin
           üstüne biniyor, kaydırdıkça hep aynı yerde durduğu için de sürekli görüş
           alanında kalıyordu. Alt köşe, yönetim panellerinde yardım/geri bildirim
           düğmesinin alışılmış yeridir ve okunan alanın dışında kalır. */
        #ya-review-tab{position:fixed;<?php echo esc_attr( $side ); ?>:0;bottom:28px;
            z-index:99998;display:flex;align-items:center;gap:6px;padding:10px 12px;
            border:0;border-radius:<?php echo is_rtl() ? '0 10px 10px 0' : '10px 0 0 10px'; ?>;
            background:#16a34a;color:#fff;font-size:12px;font-weight:600;line-height:1;cursor:pointer;
            box-shadow:0 2px 10px rgba(0,0,0,.18);}
        #ya-review-tab:hover{background:#15803d;}
        #ya-review-tab .ya-star{font-size:14px;}
        /* Dar ekranda yalnız yıldız kalsın — metin ekranın yarısını kaplamasın. */
        @media (max-width:782px){#ya-review-tab .ya-tab-label{display:none;}
            #ya-review-tab{padding:12px 10px;}}
        #ya-review-ovl{position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.55);
            display:none;align-items:center;justify-content:center;padding:20px;}
        #ya-review-ovl.ya-open{display:flex;}
        #ya-review-box{background:#fff;border-radius:14px;max-width:520px;width:100%;
            padding:26px 26px 22px;box-shadow:0 20px 50px rgba(0,0,0,.28);position:relative;}
        #ya-review-box h2{margin:0 0 10px;font-size:18px;color:#0f172a;}
        #ya-review-box p{margin:0 0 18px;font-size:14px;line-height:1.65;color:#475569;}
        #ya-review-box .ya-acts{display:flex;flex-wrap:wrap;gap:10px;align-items:center;}
        #ya-review-x{position:absolute;top:10px;<?php echo esc_attr( $side ); ?>:12px;border:0;background:none;
            font-size:20px;line-height:1;color:#94a3b8;cursor:pointer;padding:4px;}
        #ya-review-x:hover{color:#334155;}
        </style>

        <button type="button" id="ya-review-tab" aria-haspopup="dialog"
                aria-label="<?php esc_attr_e( 'Yedekalma\'yı WordPress.org\'da değerlendir', 'yedekalma' ); ?>">
            <span class="ya-star" aria-hidden="true">⭐</span>
            <span class="ya-tab-label"><?php esc_html_e( 'Değerlendir', 'yedekalma' ); ?></span>
        </button>

        <div id="ya-review-ovl" role="dialog" aria-modal="true" aria-labelledby="ya-review-title">
            <div id="ya-review-box">
                <button type="button" id="ya-review-x" aria-label="<?php esc_attr_e( 'Kapat', 'yedekalma' ); ?>">&times;</button>
                <h2 id="ya-review-title"><?php esc_html_e( 'Yedekalma işinizi görüyor mu?', 'yedekalma' ); ?></h2>
                <p><?php echo wp_kses_post( __( '<strong>Yedekalma sitenizi başarıyla yedekliyor 🎉</strong> Beğendiyseniz, WordPress.org\'da <strong>bir dakikanızı ayırıp ⭐ değerlendirir misiniz?</strong> Küçük bir puan, yeni kullanıcıların bize güvenmesine çok yardımcı olur.', 'yedekalma' ) ); ?></p>
                <div class="ya-acts">
                    <a href="<?php echo esc_url( $rate_url ); ?>" class="button button-primary" target="_blank" rel="noopener">
                        <?php esc_html_e( '⭐ WordPress.org\'da puan ver', 'yedekalma' ); ?>
                    </a>
                    <a href="<?php echo esc_url( $later_url ); ?>" class="button">
                        <?php esc_html_e( 'Daha sonra hatırlat', 'yedekalma' ); ?>
                    </a>
                    <a href="<?php echo esc_url( $done_url ); ?>" class="button-link" style="color:#64748b;">
                        <?php esc_html_e( 'Zaten değerlendirdim / Kapat', 'yedekalma' ); ?>
                    </a>
                </div>
            </div>
        </div>

        <script>
        (function(){
            var tab = document.getElementById('ya-review-tab'),
                ovl = document.getElementById('ya-review-ovl'),
                box = document.getElementById('ya-review-box'),
                x   = document.getElementById('ya-review-x'),
                last = null;
            if (!tab || !ovl) { return; }
            function open(){
                last = document.activeElement;
                ovl.classList.add('ya-open');
                var f = box.querySelector('a.button');
                if (f) { f.focus(); }
            }
            // Kapatmak DURUMU DEĞİŞTİRMEZ: erteleme/kapatma yalnızca kullanıcı ilgili
            // bağlantıya basınca kaydedilir. Yanlışlıkla ESC'e basmak istemi kaybettirmesin.
            function close(){
                ovl.classList.remove('ya-open');
                if (last && last.focus) { last.focus(); }
            }
            tab.addEventListener('click', open);
            x.addEventListener('click', close);
            ovl.addEventListener('click', function(e){ if (e.target === ovl) { close(); } });
            document.addEventListener('keydown', function(e){
                if (e.key === 'Escape' && ovl.classList.contains('ya-open')) { close(); }
            });
        })();
        </script>
        <?php
    }

    /** "Puan ver / Daha sonra / Kapat" tıklamalarını işler. */
    public static function handle_action() {
        if ( ! isset( $_GET['ya_review'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        check_admin_referer( 'yedekalma_review' );
        $do   = sanitize_key( wp_unslash( $_GET['ya_review'] ) );
        $s    = self::state();
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'yedekalma';

        if ( $do === 'later' ) {
            $s['snooze_until'] = time() + self::SNOOZE;
            update_option( self::OPTION, $s, false );
            wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
            exit;
        }

        // 'rate' ve 'done' → bir daha gösterme. 'rate' ayrıca WP.org değerlendirme sayfasına götürür.
        $s['state'] = 'done';
        update_option( self::OPTION, $s, false );

        if ( $do === 'rate' ) {
            // Harici yönlendirme (wp_safe_redirect DEĞİL — WP.org allowlist'te değil).
            wp_redirect( self::REVIEW_URL );
            exit;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
        exit;
    }
}

endif;
