<?php
/**
 * Plugin Name:       Yedekalma — Backup, Restore, Migration & Malware Scanner
 * Plugin URI:        https://yedekalma.com/wordpress-plugin
 * Description:       Free backup &amp; restore plugin: full site and database backup, one-click restore, migration to a new domain, and a built-in malware scanner.
 * Version:           1.68.15
 * Requires at least: 5.8
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            YedekAlma
 * Author URI:        https://yedekalma.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yedekalma
 * Domain Path:       /languages
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * IMAP BAGLANTI BAYRAKLARI -- TEK KAYNAK (SEC-903, denetim 2026-08-30)
 *
 * Bu karar eklentide DORT cagri yerinde ELLE tekrarlaniyordu ve hicbirinde gerekce
 * yaziliydi. Dahasi IKI sapma vardi:
 *   - `admin/class-admin.php` `$ssl` false iken `/imap/notls/novalidate-cert` uretiyordu
 *     (duz baglantida sertifika bayragi anlamsizdir);
 *   - modul ikizindeki `settings.php` de `notls` dalini HIC tasimiyordu.
 * Ayni karari dort yerde yazmak, sapmayi kacinilmaz kilar.
 *
 * OLCULMUS GEREKCE: musteri posta sunuculari PAYLASIMLI BARINDIRMADADIR ve cogu,
 * sunucunun KENDI adina verilmis ya da kendinden imzali sertifika sunar. Dogrulamayi
 * kosulsuz acmak, bugun calisan e-posta yedeklerinin buyuk kismini ANINDA kirar.
 * Baglanti yine TLS ile SIFRELIDIR; kaybedilen sey KIMLIK DOGRULAMASIDIR.
 *
 * DEGISTIRMEK ISTEYEN: kosulsuz acmak DEGIL, domain basina SECILEBILIR yapmak dogru yol.
 * Ikizleri: backend/src/Support/ImapFlags.php · client_agent/ya_auth.php::ya_imap_flags()
 *
 * @param bool $ssl TLS kullanilsin mi
 * @return string imap_open() bayrak dizesi
 */
if ( ! function_exists( 'ya_imap_flags' ) ) {
    function ya_imap_flags( $ssl ) {
        return $ssl ? '/imap/ssl/novalidate-cert' : '/imap/notls';
    }
}

/**
 * QA-7208 / SEC-6102 karşılığı (denetim 2026-11-14): host'a göre bayrak. Gmail/Google
 * Workspace HER ZAMAN genel CA'lı geçerli sertifika sunar — yukarıdaki paylaşımlı barındırma
 * gerekçesi orada geçersiz. Uygulama şifresi tam posta erişimi verir; doğrulamasız TLS ağ
 * yolundaki ortadaki adama onu açıyordu. Yalnız bu bilinen host'larda doğrulama AÇILIR.
 * Modülün `client_agent/ya_auth.php::ya_imap_flags_host()` ikizi (check-twin-parity) —
 * gövde BİREBİR aynı kalmalı. Eklentinin dört IMAP çağrı yeri bunu kullanır.
 *
 * @param bool   $ssl  TLS kullanılsın mı
 * @param string $host IMAP sunucu adı
 * @return string imap_open() bayrak dizesi
 */
if ( ! function_exists( 'ya_imap_flags_host' ) ) {
    function ya_imap_flags_host( $ssl, $host ) {
        if ($ssl && in_array(strtolower(trim((string)$host)), ['imap.gmail.com', 'imap.googlemail.com'], true)) {
            return '/imap/ssl/validate-cert';
        }
        return ya_imap_flags($ssl);
    }
}

/**
 * SEC-6102 / AGT-7205 (denetim 2026-11-14): `imap_last_error()` bir SERTİFİKA doğrulama
 * hatası mı? Gmail'de doğrulama açıldığı için CA paketi olmayan (ya da bayat) sunucularda
 * bağlantı "Certificate failure" ile düşer; bunu "parola hatalı" diye bildirmek müşteriyi
 * yanlış yere (uygulama şifresini yenilemeye) yollar.
 *
 * Modülün `client_agent/ya_auth.php::ya_imap_sertifika_hatasi_mi()` ikizi (check-twin-parity) —
 * gövde BİREBİR aynı kalmalı; hata kodu da aynı: `imap_cert_failed`.
 *
 * @param string|array $metin imap_last_error() / imap_errors() çıktısı
 * @return bool
 */
if ( ! function_exists( 'ya_imap_sertifika_hatasi_mi' ) ) {
    function ya_imap_sertifika_hatasi_mi( $metin ) {
        if (is_array($metin)) { $metin = implode(' | ', array_map('strval', $metin)); }
        return stripos((string)$metin, 'Certificate failure') !== false;
    }
}

/**
 * IMAP hata metnini kullanıcıya gösterilecek açıklamaya çevirir: sertifika hatasında AYRI,
 * açık mesaj; diğerlerinde ham metin (boşsa genel kimlik doğrulama metni).
 *
 * @param string $err imap_last_error() metni
 * @return string
 */
/*
 * AGT-8401 WP ikizi (denetim 2026-11-14 ikinci): php-imap (c-client) PHP'nin `openssl.cafile`
 * ayarını OKUMAZ; OpenSSL'in sistem CA yollarını kullanır. Eski metin "PHP/OpenSSL CA paketini
 * güncelleyin" diyordu — barındırıcı `openssl.cafile`'ı ayarlayıp sorunu çözülmüş sanabiliyordu.
 * Metin modülün `ya_imap_sertifika_mesaji()` yönergesiyle aynı anlamı taşır.
 *
 * WP-8402: sertifika hatası görüldüğü an `yedekalma_imap_cert_failed_at` yazılır; wp-admin bunu
 * 7 gün boyunca kalıcı uyarı olarak gösterir (Yedekalma_Admin::show_notices). Doğrulamasız TLS'e
 * geri dönüş YOK (bilinçli, SEC-6102) — uyarı, otomatik güncellemeyle sessizce duran Gmail yedeğini
 * site sahibine görünür kılar. Seçenek `yedekalma_` önekli: kaldırmada uninstall.php süpürür.
 */
if ( ! function_exists( 'ya_imap_sertifika_hatasi_kaydet' ) ) {
    function ya_imap_sertifika_hatasi_kaydet() {
        if ( function_exists( 'update_option' ) ) {
            update_option( 'yedekalma_imap_cert_failed_at', time(), false );
        }
    }
}

/** WP-8402: doğrulamalı (validate-cert) bağlantı kuruldu → sertifika uyarısı geçersiz. */
if ( ! function_exists( 'ya_imap_sertifika_hatasi_temizle' ) ) {
    function ya_imap_sertifika_hatasi_temizle( $flags ) {
        if ( false !== strpos( (string) $flags, 'validate-cert' ) && function_exists( 'delete_option' ) ) {
            delete_option( 'yedekalma_imap_cert_failed_at' );
        }
    }
}

if ( ! function_exists( 'ya_imap_hata_aciklamasi' ) ) {
    function ya_imap_hata_aciklamasi( $err ) {
        $err = (string) $err;
        if ( ya_imap_sertifika_hatasi_mi( $err ) ) {
            ya_imap_sertifika_hatasi_kaydet();
            $m = function_exists( '__' )
                ? __( 'IMAP sunucusunun TLS sertifikası doğrulanamadı (Gmail bağlantısı sertifika doğrulamasıyla kurulur). Parolanız ve IMAP ayarlarınız hatalı DEĞİL: bu sunucuda güncel kök sertifika (CA) paketi eksik ya da PHP/OpenSSL onu bulamıyor. Barındırma sağlayıcınızdan sunucunun sistem CA deposunu (ca-certificates paketi, /etc/ssl/certs) kurmasını/güncellemesini isteyin. Not: PHP\'nin IMAP eklentisi openssl.cafile ayarını OKUMAZ; depo standart dışı bir yerdeyse PHP-FPM ortamına SSL_CERT_FILE / SSL_CERT_DIR verilmelidir.', 'yedekalma' )
                : 'IMAP sunucusunun TLS sertifikası doğrulanamadı (Gmail bağlantısı sertifika doğrulamasıyla kurulur). Parolanız ve IMAP ayarlarınız hatalı DEĞİL: bu sunucuda güncel kök sertifika (CA) paketi eksik ya da PHP/OpenSSL onu bulamıyor. Barındırma sağlayıcınızdan sunucunun sistem CA deposunu (ca-certificates paketi, /etc/ssl/certs) kurmasını/güncellemesini isteyin. Not: PHP\'nin IMAP eklentisi openssl.cafile ayarını OKUMAZ; depo standart dışı bir yerdeyse PHP-FPM ortamına SSL_CERT_FILE / SSL_CERT_DIR verilmelidir.';
            return $m . ' [' . $err . ']';
        }
        if ( $err === '' ) {
            return function_exists( '__' ) ? __( 'kimlik doğrulama başarısız', 'yedekalma' ) : 'kimlik doğrulama başarısız';
        }
        return $err;
    }
}

// Plugin sabitleri
define( 'YEDEKALMA_VERSION', '1.68.15' );
define( 'YEDEKALMA_PLUGIN_FILE', __FILE__ );
define( 'YEDEKALMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'YEDEKALMA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'YEDEKALMA_API_BASE_DEFAULT', 'https://yedekalma.com' );
define( 'YEDEKALMA_OPTION_KEY', 'yedekalma_settings' );
define( 'YEDEKALMA_CACHE_PREFIX', 'yedekalma_' );

/**
 * ══ WP-606 (denetim 2026-08-29): API TABANI — OKUMA TARAFINDAKİ TEK KAPI ═══════════════
 *
 * BUNU ATLAYIP `$opt['server_url']`'i DOĞRUDAN OKURSAN NE OLUR: WP-915 `http://` bir
 * tabanın YAZILMASINI engelliyor (loopback muaf), ama depolanmış değeri okuyan ON AYRI
 * yer şemayı yeniden ölçmüyordu. Eski bir sürümle `http://` yazılmış bir kurulum
 * güncellendiğinde o değer olduğu gibi kullanılmaya devam eder ve
 * `Authorization: Bearer <token>` DÜZ METİN gider. Deponun kayıtlı
 * `agent_url_scheme_cleartext` sınıfının "iki uçtan yalnız birine uygulanmış koruma" hâli.
 *
 * Kural WP-915 ile BİREBİR aynı: yalnız `https`; `http` yalnız loopback'te (yerel
 * geliştirme). Uymayan değer sessizce varsayılana düşer — böylece ESKİ kayıtlar da tek
 * seferde temizlenmiş olur. Yeni bir okuma yeri eklerken bu fonksiyonu çağır; kopya
 * satır yazma.
 *
 * @param array|null $opt YEDEKALMA_OPTION_KEY seçenekleri (null = get_option ile okunur)
 * @return string Sondaki `/` olmadan API tabanı
 */
if ( ! function_exists( 'ya_api_base' ) ) {
    function ya_api_base( $opt = null ) {
        if ( ! is_array( $opt ) ) { $opt = get_option( YEDEKALMA_OPTION_KEY, [] ); }
        $raw = ( is_array( $opt ) && ! empty( $opt['server_url'] ) ) ? trim( (string) $opt['server_url'] ) : '';
        if ( $raw !== '' ) {
            $sema = strtolower( (string) wp_parse_url( $raw, PHP_URL_SCHEME ) );
            $host = strtolower( (string) wp_parse_url( $raw, PHP_URL_HOST ) );
            if ( 'https' === $sema
                || ( 'http' === $sema && in_array( $host, [ 'localhost', '127.0.0.1', '::1' ], true ) ) ) {
                return rtrim( $raw, '/' );
            }
        }
        return rtrim( YEDEKALMA_API_BASE_DEFAULT, '/' );
    }
}

/**
 * ═══ KAPATILABİLEN PHP FONKSİYONLARI — TEK KAPI ═══
 *
 * Paylaşımlı hostinglerin çoğu bu fonksiyonları `disable_functions` ile KAPATIR.
 * `@foo(...)` yazmak YETMEZ: `@` yalnız uyarıyı bastırır; fonksiyon TANIMSIZSA PHP
 * "Call to undefined function" ile FATAL verir ve yedek O ANDA ölür.
 *
 * ⚠ BU SINIF HATA BU EKLENTİDE ÜÇ KEZ YAŞANDI:
 *   1) readme 1.53.x — "crashed with a fatal error on hosts where disk_free_space() is disabled"
 *   2) 2026-08-18 — teşhis mesajları zenginleştirilirken korumasız `disk_free_space` geri geldi
 *      ve CANLI bir sitede yedeği düşürdü (domain 157).
 *   3) 2026-08-18 denetimi — (2)'nin düzeltmesi `disk_free_space`'i tek kapıya aldı ama
 *      SINIF KARDEŞLERİ taranmadı: `set_time_limit` 8 yerde, `ignore_user_abort` 3 yerde,
 *      `php_uname` ve `fsockopen` birer yerde KORUMASIZ kaldı.
 *
 * Bu yüzden bu fonksiyonlar artık DOĞRUDAN ÇAĞRILMAZ; yalnız buradan geçilir.
 * `scripts/check-disabled-fn.mjs` bunu zorunlu kılar.
 */
if ( ! function_exists( 'ya_set_time_limit' ) ) {
    /**
     * @param  int  $seconds  0 = sınırsız
     * @return bool           false = uygulanamadı (fonksiyon yok ya da safe_mode)
     */
    function ya_set_time_limit( $seconds ) {
        if ( ! function_exists( 'set_time_limit' ) ) { return false; }
        return (bool) @set_time_limit( (int) $seconds );
    }
}

if ( ! function_exists( 'ya_ignore_user_abort' ) ) {
    /** @return bool false = uygulanamadı */
    function ya_ignore_user_abort( $on = true ) {
        if ( ! function_exists( 'ignore_user_abort' ) ) { return false; }
        @ignore_user_abort( (bool) $on );
        return true;
    }
}

if ( ! function_exists( 'ya_server_hostname' ) ) {
    /** @return string '' = okunamadı */
    function ya_server_hostname() {
        if ( ! function_exists( 'php_uname' ) ) { return ''; }
        return (string) @php_uname( 'n' );
    }
}

if ( ! function_exists( 'ya_run_lock_path' ) ) {
    /** Tek-calisma kilidinin dosya yolu. TEK KAYNAK — elde tekrar YAZILMAZ. */
    function ya_run_lock_path() {
        return ( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir() )
             . 'ya-wp-run-' . substr( md5( (string) site_url() ), 0, 16 ) . '.lock';
    }
}

if ( ! function_exists( 'ya_try_run_lock' ) ) {
    /**
     * ═══ TEK CALISMA KILIDI — ORTAK KAPI (WP-902, denetim 2026-08-25) ═══
     *
     * Ayni sitede ayni anda IKI tam arsiv uretilmesini engeller. Kilit dosyasi ve flock
     * cagrisi daha once DORT yerde ELDE tekrarlaniyordu; besinci ve altinci uretici
     * (`yedekalma.php` icindeki WP-Cron yollari) korumayi hic almamisti — panel tetikli
     * bir yedek koserken sitenin kendi cron'u ikinci bir tam arsiv baslatabiliyordu
     * (canli olay 6 Agustos: 6,5 GB arsiv IKI KEZ uretildi). Karar artik tek yerde:
     * yeni bir uretici eklendiginde korumayi buradan alir.
     *
     * flock ADVISORY'dir ve surec olunce KENDILIGINDEN serbest kalir → bayat kilit riski
     * yok. Bu urunde "kilit kaldi, yedek hic baslamiyor" en az cift yedek kadar pahalidir.
     *
     * FAIL-OPEN: temp yazilamiyorsa `null` doner ve cagiran KILITSIZ devam etmelidir —
     * kilit bir korumadir, yedegi ENGELLEMESINE izin verilmez.
     *
     * ⚠ Donen kaynagi KAPATMAYIN: fd kapaninca kilit serbest kalir. Surec bitince PHP
     *   kendisi kapatir. Sadece "mesgul mu?" diye SORAN taraf (ya_backup_in_progress)
     *   aldigi kilidi hemen birakir.
     *
     * @return resource|false|null  resource = kilit ALINDI · false = MESGUL (cekil)
     *                              null = kilit dosyasi acilamadi (FAIL-OPEN, devam et)
     */
    function ya_try_run_lock() {
        $fh = @fopen( ya_run_lock_path(), 'c' );
        if ( ! $fh ) { return null; }
        if ( ! @flock( $fh, LOCK_EX | LOCK_NB ) ) {
            @fclose( $fh );
            return false;
        }
        return $fh;
    }
}

if ( ! function_exists( 'ya_restore_isaretle' ) ) {
    /**
     * ═══ RST-514 (denetim 2026-09-29): "GERİ YÜKLEME SÜRÜYOR" İŞARETİ ═══
     *
     * Modüldeki `temp/.restore_active` damgasının (CORE-013) eklenti karşılığı. Kilit
     * (`ya_try_run_lock`) süreç ömürlüdür; bu işaret süreçten BAĞIMSIZDIR ve geri yüklemenin
     * bitişinden sonra da 15 dk taze kalır (modülle aynı TTL). Yerel ZAMANLANMIŞ yedek
     * (`ya_restore_suruyor_mu`) işaret tazeyken turu erteler: yarı geri yüklenmiş bir siteyi
     * arşivleyip "tamamlandı" demek sessiz bir bozuk-yedek üretim yoludur.
     * FAIL-OPEN: yazılamazsa sessiz geçilir — yedek almamak, geç almaktan kötüdür.
     * Damga kapanışta TAZELENİR (shutdown), yani TTL geri yüklemenin SONUNDAN sayılır.
     */
    function ya_restore_isaretle() {
        $yol = ya_run_lock_path() . '.restore';
        @file_put_contents( $yol, (string) time() );
        register_shutdown_function( function () use ( $yol ) { @file_put_contents( $yol, (string) time() ); } );
    }
}

if ( ! function_exists( 'ya_restore_suruyor_mu' ) ) {
    /** RST-514: işaret son 15 dk içinde tazelendiyse true. Yalnız ZAMANLANMIŞ yedek sorar. */
    function ya_restore_suruyor_mu() {
        $ts = (int) @file_get_contents( ya_run_lock_path() . '.restore' );
        return $ts > 0 && ( time() - $ts ) < 900;
    }
}

if ( ! function_exists( 'yedekalma_htaccess_deny' ) ) {
    /**
     * WP-006 (2026-09-19): deny govdesi IKI yerde uretiliyordu; ikinci kopya
     * (`class-auth.php`) `<IfModule>` sarmalayicisizdi — `Require all denied`
     * Apache 2.2'de TANINMAZ ve sunucu 500 verir; ustelik mevcut `.htaccess`i
     * KOSULSUZ eziyordu. Govde artik TEK KAYNAK.
     */
    function yedekalma_htaccess_deny() {
        return "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
             . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"
             . "Options -Indexes\n";
    }
}

if ( ! function_exists( 'yedekalma_harden_backup_dir' ) ) {
    /**
     * Yedek dizinini web erişimine kapatır. Apache (2.2 + 2.4 uyumlu) reddi + dizin listeleme
     * engeli (index.html/index.php). Nginx `.htaccess` OKUMAZ; bu yüzden yedek dosya adları da
     * ayrıca tahmin edilemez (rastgele token) üretilir. Böylece hassas yedek arşivi doğrudan
     * URL ile indirilemez.
     */
    function yedekalma_harden_backup_dir( $dir ) {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        $ht = yedekalma_htaccess_deny();
        if ( ! file_exists( $dir . '/.htaccess' ) )  { @file_put_contents( $dir . '/.htaccess', $ht ); }
        if ( ! file_exists( $dir . '/index.html' ) ) { @file_put_contents( $dir . '/index.html', '<!DOCTYPE html><title>Forbidden</title>' ); }
        if ( ! file_exists( $dir . '/index.php' ) )  { @file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); }
    }
}

if ( ! function_exists( 'yedekalma_kap_klasoru_hazir' ) ) {
    /**
     * Verilen KAP klasörünü (gerekirse) oluşturur ve GERÇEKTEN yazılabilir olduğunu doğrular.
     *
     * SEC-013 (2026-08-20) için eklendi: eski 'yedekalma-backups' klasörü taşınamadığında
     * yeni yazımları rastgele adlı bir klasöre kaydırmak istiyoruz — ama bunu ancak o klasör
     * gerçekten oluşturulabiliyorsa yapabiliriz. Aksi halde yedekleme tamamen durabilirdi
     * (izin sorunu yüzünden taşıyamayan bir kurulum, çoğu kez yeni klasörü de açamaz).
     * Bu yüzden "oluştur + yaz-testi" burada TEK yerde toplandı ve yalnız true dönerse
     * çağıran yeni ada geçer.
     *
     * @param string $dir Mutlak yol.
     * @return bool true = klasör var ve yazılabilir (sertleştirilmiş).
     */
    function yedekalma_kap_klasoru_hazir( $dir ) {
        if ( ! is_string( $dir ) || $dir === '' ) { return false; }
        if ( ! is_dir( $dir ) ) {
            if ( function_exists( 'wp_mkdir_p' ) ) { @wp_mkdir_p( $dir ); }
            // QA-269 (denetim 2026-09-25): 0700 — bu KAP klasörü müşterinin yedek arşivlerini
            // tutar ve yalnız eklentinin PHP'si okur (indirme `readfile` ile); hemen altında
            // `yedekalma_harden_backup_dir()` .htaccess/index.* yazıyor. Eklentinin kendi yerleşik
            // modu da 0700 (`class-auth.php` sır dizini).
            // ⚠ SINIR: bu YALNIZCA `wp_mkdir_p()` YOKSA çalışan yedek daldır. Ana yol `wp_mkdir_p`
            //   ve o WP'nin `FS_CHMOD_DIR` (varsayılan 0755) modunu uygular — bu satır onu
            //   DEĞİŞTİRMEZ. Kapı yalnız bu dalı ölçüyor; ana yolun modu WP'nin kararıdır.
            else { @mkdir( $dir, 0700, true ); }
        }
        if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) { return false; }
        if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $dir ); }
        return true;
    }
}

if ( ! function_exists( 'yedekalma_local_backup_dirname' ) ) {
    /**
     * Domain-içi (WP sunucusu) yedeklerin uploads altındaki KAP klasörünün ADI (yol değil).
     * Eskiden sabit 'yedekalma-backups' idi (tahmin edilebilir). Artık site-özel, TAHMİN
     * EDİLEMEZ 'YedekAlmaBackup-wp-<rastgele>' kullanılır → güvenlik (defense-in-depth) +
     * WordPress-paneli yedeği ayrımı. İlk çağrıda: yeni ad üretilir; VARSA eski
     * 'yedekalma-backups' klasörü bu ada TAŞINIR (rename — aynı FS'te atomik, boyuttan
     * bağımsız hızlı) → eski yedekler + indirme linkleri (token'daki 'rel' göreli olduğu için)
     * BOZULMADAN çalışır. Taşıma başarısızsa eski ad korunur (fail-safe). Sonuç wp_option'da.
     * TÜM yerel-yedek yolları bu adı kullanır (yazma/indirme/restore/listeleme).
     */
    function yedekalma_local_backup_dirname() {
        // TABAN DOĞRULANMIŞ KAYNAKTAN (canlı olay 2026-08-17/18): burada ham wp_upload_dir()
        // kullanmak taşınmış sitede iki kez yanıltıyordu — (1) "klasör hâlâ eski adda mı"
        // kontrolü var olmayan bir yola bakıp yanlış ada düşebiliyor, (2) ilk kurulumda eski
        // klasörün YENİ ada taşınması hiç denenmiyordu (yedekler eski adda öksüz kalırdı).
        // Köprü henüz yüklenmemişse ham değere düşülür (fonksiyon includes'tan ÖNCE de
        // çağrılabilir); o durumda da davranış eskisiyle aynı, daha kötü değil.
        $base = '';
        if ( class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            list( $base ) = Yedekalma_Rest_Bridge::ya_uploads_basedir();
            $base = is_string( $base ) ? rtrim( $base, '/' . chr( 92 ) ) : '';
        } else {
            // ya-taban-ham-onayli: köprü sınıfı yok — doğrulanmış taban erişilemez.
            $ud   = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : [];
            $base = ! empty( $ud['basedir'] ) ? rtrim( $ud['basedir'], '/' . chr( 92 ) ) : '';
        }
        $name = get_option( 'yedekalma_local_dirname', '' );
        if ( is_string( $name ) && $name !== '' ) {
            // Kayıtlı ad var. Tutarlılık: klasör gerçekten yeni adda mı, yoksa hâlâ eski mi?
            if ( $base === '' || is_dir( $base . '/' . $name ) || ! is_dir( $base . '/yedekalma-backups' ) ) {
                return $name;
            }
            // SEC-013 (2026-08-19): burası eskiden DOĞRUDAN 'yedekalma-backups'a düşüyordu —
            // yani tahmin edilebilir klasör adına, hem de kalıcı olarak. Klasör adının
            // rastgeleliği nginx'te (`.htaccess` OKUNMAZ) bu katmanın TEK savunması olduğu
            // için önce TAŞIMAYI YENİDEN DENERİZ; ilk denemenin başarısızlığı çoğu kez
            // geçicidir (kilitli dosya, eşzamanlı istek, anlık izin sorunu). Başarılıysa eski
            // yedekler de yeni adda durur (indirme token'ları göreli 'rel' tuttuğu için
            // bozulmaz) ve ad yine tahmin edilemez kalır.
            if ( @rename( $base . '/yedekalma-backups', $base . '/' . $name ) ) {
                return $name;
            }
            // SEC-013 KAPANIŞI (2026-08-20): taşıma kalıcı olarak başarısız. Eskiden burada
            // TAHMİN EDİLEBİLİR ad dönülüyordu — yani nginx'te (.htaccess OKUNMAZ) tek savunma
            // olan rastgelelik o kurulumlarda hiç devreye girmiyordu. Artık YENİ YAZIMLAR
            // rastgele ada kaydırılır; eski klasör yerinde KALIR ve OKUNMAYA devam eder
            // (bkz. Yedekalma_Rest_Bridge::ya_local_backup_roots — indirme/silme iki kökü de
            // dener), böylece mevcut yedek kayıtları öksüz kalmaz.
            //
            // ⚠ ŞART: yeni klasör GERÇEKTEN oluşturulup yazılabiliyorsa. Eski klasörü
            // taşıyamayan bir kurulum çoğu kez yeni klasörü de açamaz; o durumda koşulsuz
            // geçiş yedeklemeyi tamamen durdururdu. Doğrulanamıyorsa eski davranış aynen kalır.
            if ( yedekalma_kap_klasoru_hazir( $base . '/' . $name ) ) {
                return $name;
            }
            return 'yedekalma-backups'; // yeni klasör de açılamadı → fail-safe (yedekleme durmasın)
        }
        // İlk kez: tahmin-edilemez yeni ad üret; varsa eski klasörü taşı.
        $rand = function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : md5( uniqid( (string) mt_rand(), true ) );
        $new  = 'YedekAlmaBackup-wp-' . substr( $rand, 0, 12 );
        $chosen = 'yedekalma-backups'; // fail-safe varsayılan
        if ( $base === '' ) {
            // SEC-013 (2026-08-19): taban okunamıyor (taşınmış site / bozuk 'upload_path').
            // Eskiden bu durumda tahmin edilebilir ad KALICI olarak kaydediliyordu: geçici bir
            // arıza, sitenin ömrü boyunca 'yedekalma-backups' adına mahkûm ediyordu. Artık
            // KAYDETMİYORUZ — taban düzelince bir sonraki çağrı rastgele adı üretir.
            return $chosen;
        }
        $old = $base . '/yedekalma-backups';
        if ( ! is_dir( $old ) ) {
            $chosen = $new;                                   // taze kurulum / henüz yerel yedek yok
        } elseif ( @rename( $old, $base . '/' . $new ) ) {
            $chosen = $new;                                   // eski klasör yeni ada taşındı
        } elseif ( is_dir( $base . '/' . $new ) ) {
            $chosen = $new;                                   // eşzamanlı başka istek taşımış
        } elseif ( yedekalma_kap_klasoru_hazir( $base . '/' . $new ) ) {
            // SEC-013 (2026-08-20): eski klasör taşınamadı ama yeni klasör açılabildi →
            // BUNDAN SONRAKİ yazımlar tahmin edilemez klasöre gider. Eski klasör silinmez,
            // taşınmaz; okuma yolları (indirme/silme) onu da tarar → eski yedekler kaybolmaz.
            $chosen = $new;
        }
        // aksi halde eski adda kal (yedekler erişilebilir kalsın)
        update_option( 'yedekalma_local_dirname', $chosen, false );
        return $chosen;
    }
}

if ( ! function_exists( 'yedekalma_sweep_stale_temp' ) ) {
    /**
     * TERK EDİLMİŞ geçici yedek artıklarını siler (.tmp-full-*.zip / .tmp-db-*.sql / .tmp-list-*.json).
     *
     * NEDEN: parçalı yedek her adımda geçici arşive EKLEYEREK yazar; bir adım hosting tarafından
     * öldürülürse (bellek/CPU limiti, 503) yarım arşiv BİLEREK bırakılır — sonraki adım kaldığı
     * yerden devam edebilsin diye. Ama iş hiç sürdürülmezse (panel denemeleri biter, kullanıcı
     * vazgeçer, WP-Cron durur) o arşivi silen HİÇBİR yol yoktu: GB'larca dosya müşterinin
     * geçici dizininde kalıcı olarak birikiyordu. Devam penceresi en fazla 1 saat olduğundan
     * 6 saattir dokunulmamış bir artık kesinlikle terk edilmiştir.
     *
     * @param int $keep_job_id Bu iş kimliğine ait dosyalara DOKUNMA (çalışan iş).
     * @return int Silinen dosya sayısı.
     */
    function yedekalma_sweep_stale_temp( $keep_job_id = 0 ) {
        $temp_dir = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
        $ttl     = 6 * HOUR_IN_SECONDS;
        $removed = 0;

        // ── SEC-003 (2026-08-19): SÜPÜRÜCÜ ARTIK HER İKİ TABANI DA TARIYOR ──
        // '.tmp-*' artıkları bu sürümden itibaren <yedek klasörü>/.tmp altında üretiliyor
        // (get_temp_dir() bazı hostlarda WP_CONTENT_DIR'e düşüyor ve HAM DB DÖKÜMÜNÜ web'e
        // açık bırakıyordu). Süpürücü yalnız get_temp_dir()'e baksaydı, terk edilmiş yarım
        // arşivleri SİLEN HİÇBİR YOL kalmazdı — tam olarak bu fonksiyonun var oluş sebebi
        // olan GB'larca birikme geri gelirdi. Eski taban da taranmaya devam ediyor ki
        // güncellemeden önce bırakılmış artıklar da temizlensin.
        // Ayrıca: sistem tmp yoksa eskiden fonksiyon 0 döndürüp HİÇBİR ŞEY temizlemiyordu;
        // artık yalnız o dizin atlanıyor.
        $dirs = [ $temp_dir ];
        if ( class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            $d2 = Yedekalma_Rest_Bridge::ya_temp_dir();
            if ( $d2 ) { $dirs[] = $d2; }
        }
        if ( defined( 'WP_CONTENT_DIR' ) ) { $dirs[] = WP_CONTENT_DIR; }
        // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): taşınmış sitede ham
        // wp_upload_dir() var olmayan bir yolu verir, süpürücü hiçbir artık bulamazdı.
        if ( class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            list( $ubase ) = Yedekalma_Rest_Bridge::ya_uploads_basedir();
            if ( is_string( $ubase ) && '' !== $ubase ) { $dirs[] = $ubase; }
        }
        $dirs = array_values( array_unique( array_filter( $dirs ) ) );

        // ── ÖNEK LİSTESİ ARTIK TEK KAYNAKTAN (WP-907, denetim 2026-08-28) ──────────────
        // Burada İKİ ayrı liste ELLE tutuluyordu: '.tmp-*' / '.ya-pro-*' desenleri ve
        // 'yedekalma_*' önekleri (ikincisi ayrıca Yedekalma_Rest_Bridge'inkinin KOPYASIYDI).
        // Kullanıcıya bakan "Artık dosyaları temizle" ekranı yalnız ya_temp_prefixes()'i
        // okuduğu için wp-admin motorunun ürettiği '.tmp-full-*' artıklarını HİÇ göremiyordu
        // → ekran "temizlenecek dosya yok" derken GB'larca yarım arşiv duruyordu. Her iki
        // aile de artık ya_temp_prefixes()'te; buradaki iki döngü TEK döngüye indi ve
        // ÇALIŞAN İŞ KORUMASI (keep_job_id) — eskiden yalnız '.tmp-*' dalında vardı —
        // her iki aileye birden uygulanıyor.
        //
        // ESKİ SÜRÜMLERİN BIRAKTIKLARI: get_temp_dir() zamanla değişebildiği için artıklar
        // WP_CONTENT_DIR / uploads gibi yerlerde kalmış olabilir; $dirs listesi (yukarıda bir
        // kez kuruluyor) hepsini kapsar. Yalnız BİZİM öneklerimiz taranır.
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
             && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            // Sessiz no-op YOK: önek listesinin İKİNCİ bir kopyasını burada tutmak tam olarak
            // WP-907'yi doğuran şeydi. Çekirdek dosya yüklenemiyorsa süpürme yapılamaz ve
            // bunun izi kalır.
            if ( function_exists( 'error_log' ) ) {
                error_log( 'Yedekalma: gecici dosya supurucusu atlandi — class-rest-bridge.php yuklenemedi.' );
            }
            return $removed;
        }
        $prefixes = Yedekalma_Rest_Bridge::ya_temp_prefixes();

        foreach ( $dirs as $d ) {
            if ( ! is_dir( $d ) ) { continue; }
            foreach ( $prefixes as $pre ) {
                foreach ( (array) glob( rtrim( $d, '/' ) . '/' . $pre . '*' ) as $f ) {
                    if ( ! is_file( $f ) ) { continue; }
                    // ÇALIŞAN İŞE AİT DOSYAYA DOKUNMA (ör. '.tmp-full-1234.zip').
                    if ( $keep_job_id && strpos( basename( $f ), '-' . (int) $keep_job_id . '.' ) !== false ) { continue; }
                    // ÇALIŞAN YEDEĞİ VURMA: yalnız TTL'i geçmiş (terk edilmiş) dosyalar.
                    if ( (int) @filemtime( $f ) >= time() - $ttl ) { continue; }
                    if ( @unlink( $f ) ) { $removed++; }
                }
            }
        }
        return $removed;
    }
}

if ( ! function_exists( 'ya_format_bytes' ) ) {
    /**
     * Byte'ı insan-okunur boyuta çevirir. Bootstrap'ta tanımlıdır ki hem admin arayüzü hem de
     * WP-Cron (arka plan) bağlamında kullanılabilsin — görünüm dosyalarına bağımlı DEĞİLDİR.
     * Geriye-uyum: zaten formatlanmış string (ör. "2.5 MB") gelirse olduğu gibi döner.
     *
     * @param int|float|string $bytes Ham byte değeri.
     * @return string
     */
    function ya_format_bytes( $bytes ) {
        if ( is_string( $bytes ) && ! is_numeric( $bytes ) ) {
            return $bytes; // eski kayıtlarda formatlanmış string olabilir → bozma
        }
        $bytes = (float) $bytes;
        if ( $bytes < 1024 ) return (int) $bytes . ' B';
        if ( $bytes < 1024 * 1024 ) return round( $bytes / 1024, 2 ) . ' KB';
        if ( $bytes < 1024 * 1024 * 1024 ) return round( $bytes / 1024 / 1024, 2 ) . ' MB';
        return round( $bytes / 1024 / 1024 / 1024, 2 ) . ' GB';
    }
}

if ( ! function_exists( 'ya_type_label' ) ) {
    /**
     * Yedek türü kodunu (all/files/db) etiket+renk çiftine çevirir. Bootstrap'ta tekil tanım.
     *
     * @param string $tc
     * @return array [ etiket, renk ]
     */
    function ya_type_label( $tc ) {
        $tc = (string) $tc;
        if ( $tc === 'all' ) return array( '📦 Tam', '#16a34a' );
        if ( $tc === 'ftp' || $tc === 'files' ) return array( '🗂 Dosya', '#2563eb' );
        if ( $tc === 'mysql' || $tc === 'db' ) return array( '🗄 Veritabanı', '#7c3aed' );
        if ( $tc === 'email' || $tc === 'mail' ) return array( '✉ E-posta', '#0891b2' );
        return array( '—', '#64748b' );
    }
}

if ( ! function_exists( 'ya_storage_target' ) ) {
    /**
     * Yedeğin NEREYE yazıldığını insan diline çevirir ("Google Drive · ahmet@…",
     * "Bu sitede (domain içi)"). Kullanıcının en sık sorduğu şey bu: yedek alındı da
     * nereye gitti?
     *
     * Bulut satırlarında etiketi PANEL üretir (storage_label/storage_detail —
     * /api/plugin/backup/list). Eklenti sağlayıcı kodlarını kendi başına yorumlamaz;
     * yeni bir hedef eklendiğinde burada da güncelleme gerekmesin diye.
     *
     * @param array $b Yedek satırı.
     * @return array [ etiket, ayrıntı (boş olabilir), renk ]
     */
    function ya_storage_target( $b ) {
        $label = isset( $b['storage_label'] ) ? trim( (string) $b['storage_label'] ) : '';
        if ( '' !== $label ) {
            $detail = isset( $b['storage_detail'] ) ? trim( (string) $b['storage_detail'] ) : '';
            return array( '☁ ' . $label, $detail, '#0f766e' );
        }

        // Bulut etiketi yoksa yedek bu sitenin KENDİ diskinde duruyordur (disk taramasıyla
        // bulunan satırlar + eklentinin kendi aldığı yerel yedekler).
        $detail = '';
        if ( ! empty( $b['abs_path'] ) ) {
            $detail = basename( dirname( (string) $b['abs_path'] ) );
        }
        return array( '🖥 Bu sitede', $detail, '#4338ca' );
    }
}

// ── PHP SÜRÜM KAPISI (AGENT-012, denetim 2026-08-16) ────────────────────────────────
// Başlıkta `Requires PHP: 7.4` yazıyor ama bunu ÇALIŞMA ANINDA zorlayan hiçbir şey yoktu:
// eklenti ağacında tek bir `version_compare` bile geçmiyordu. WP.org'un otomatik güncellemesi
// `Requires PHP`'yi zorlamayan eski WP kurulumlarında da çalışır; dosyalar 7.4-only bir
// sözdizimi kazandığı gün 7.0–7.3 sitelerde `require_once` satırında BEYAZ EKRAN olurdu
// (parse error, `display_errors=0` ile boş 500) ve arada hiçbir emniyet yoktu.
// Bugün ağaçta 7.4+ sözdizimi YOK (tarandı, gerçek taban 7.0) — yani bu kapı bugün kimseyi
// kırmıyor; ilerideki ilk 7.4 yapısı için önden konmuş bir emniyet.
// Kapı `require_once` bloğundan ÖNCE olmak zorunda: parse error, dosya YÜKLENİRKEN oluşur.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p><strong>Yedekalma:</strong> '
			. sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				esc_html__( 'Bu eklenti PHP %1$s veya üstünü gerektirir; bu sunucuda PHP %2$s çalışıyor. Eklenti devre dışı bırakıldı — yedekleriniz alınmıyor. Lütfen hosting sağlayıcınızdan PHP sürümünü yükseltmesini isteyin.', 'yedekalma' ),
				'7.4',
				esc_html( PHP_VERSION )
			)
			. '</p></div>';
	} );
	return; // includes/ HİÇ yüklenmez
}

// Class autoloader (basit, namespace yok — WP eco)
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-api-client.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-auth.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-backup-trigger.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-db-extra.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-domain-detector.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-logger.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-zip-stream.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-s3-signer.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-review-prompt.php';
require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-auto-update.php';
require_once YEDEKALMA_PLUGIN_DIR . 'admin/class-admin.php';

// REST köprüsü — yedekalma.com'un DB+dosya çekmesi için uç noktalar (FTP'siz yedek).
// KOŞULSUZ: REST istekleri front-end bağlamında çalışır (admin değil).
Yedekalma_Rest_Bridge::init();

// Yorum isteği (WP.org değerlendirme) — yalnız admin, 3 başarılı yedekten sonra, saygılı.
if ( is_admin() ) {
    Yedekalma_Review_Prompt::init();
    // Otomatik güncelleme opt-in'i + bekleyen güncelleme hatırlatması. Eklentiyi wordpress.org
    // dağıttığı için panel uzaktan güncelleyemez; siteyi güncel tutmanın tek yolu budur.
    Yedekalma_Auto_Update::init();
}


/**
 * Ana plugin sınıfı — Singleton.
 */
final class Yedekalma_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Aktivasyon / deaktivasyon
        register_activation_hook( YEDEKALMA_PLUGIN_FILE, [ $this, 'on_activate' ] );
        register_deactivation_hook( YEDEKALMA_PLUGIN_FILE, [ $this, 'on_deactivate' ] );

        // Admin
        if ( is_admin() ) {
            new Yedekalma_Admin();
            // Güncelleme sonrası pull kanalını hemen tazele (self-heal) — 6h nabzı bekleme.
            add_action( 'admin_init', [ $this, 'maybe_self_heal_on_upgrade' ] );
            // Terk edilmiş geçici yedek artıklarını süpür: 6 saatlik nabız WP-Cron'a bağlı ve WP-Cron
            // pek çok sitede kapalı/ziyaretsiz — o sitelerde artıkları silen HİÇBİR yol kalmıyordu.
            // Yönetici panele her girdiğinde (6 saatte en fazla bir kez) burada da denenir.
            add_action( 'admin_init', [ $this, 'maybe_sweep_stale_temp' ] );
            add_action( 'admin_init', [ 'Yedekalma_Auth', 'duz_sir_gocu_kancasi' ] );   // WP-1301
            // YEDEK KLASÖRÜ: yalnız etkinleştirmede denemek YETMEZ — kullanıcı yolu sonradan
            // düzeltirse (Ayarlar > Medya) eklentiyi yeniden etkinleştirmek zorunda kalmamalı.
            // Panel her açılışta (en fazla saatte bir) yeniden denenir; düzelmişse uyarı
            // kendiliğinden kalkar. Kendini onarma, kullanıcıdan adım istemekten iyidir.
            add_action( 'admin_init', function () {
                if ( get_transient( 'yedekalma_dir_check' ) ) { return; }
                set_transient( 'yedekalma_dir_check', 1, HOUR_IN_SECONDS );
                self::ensure_backup_dir();
            } );
            // Klasör kurulamadıysa yöneticiye SÖYLE: bu hâliyle yedek alınamıyor ve sessiz
            // kalmak, kullanıcının korunduğunu SANMASINA yol açar (bu üründeki en pahalı yanılgı).
            add_action( 'admin_notices', function () {
                $hata = get_option( 'yedekalma_dir_error', '' );
                if ( ! $hata || ! current_user_can( 'manage_options' ) ) { return; }
                echo '<div class="notice notice-error"><p><strong>Yedekalma:</strong> '
                    . esc_html( (string) $hata ) . '</p></div>';
            } );
        }

        // Heartbeat — günde 4 kez Yedekalma'ya "yaşıyorum" gönder
        add_action( 'yedekalma_heartbeat_event', [ $this, 'run_heartbeat' ] );

        // Local cron backups hook
        add_action( 'yedekalma_local_cron_file_backup_event', [ $this, 'run_local_cron_file_backup' ] );
        add_action( 'yedekalma_local_cron_db_backup_event', [ $this, 'run_local_cron_db_backup' ] );

        // Yedekalma Pro cron: zamanlı yedek → BYOK + kendi depona (FTP/SFTP) DOĞRUDAN gönderim (zero-data).
        add_action( 'yedekalma_pro_files_event', [ $this, 'run_pro_files_backup' ] );
        add_action( 'yedekalma_pro_db_event', [ $this, 'run_pro_db_backup' ] );
        add_action( 'yedekalma_pro_email_event', [ $this, 'run_pro_email_backup' ] );

        // (ANLIK YEDEK özelliği tamamen kaldırıldı — 2026-07-28. WordPress içerik/WooCommerce
        //  sipariş değişikliğinde otomatik TAM yedek alma mantığı ölü kod bırakmadan söküldü.)

        // WP-Cron schedule kayıtla
        add_filter( 'cron_schedules', [ $this, 'register_cron_schedules' ] );

        // Plugin sayfalarına link ekle
        add_filter( 'plugin_action_links_' . plugin_basename( YEDEKALMA_PLUGIN_FILE ), [ $this, 'add_settings_link' ] );

        // i18n
        add_action( 'plugins_loaded', [ $this, 'load_textdomain' ] );
        add_filter( 'plugin_locale', [ $this, 'filter_plugin_locale' ], 10, 2 );

        // NOT (WP.org uyumu — Kılavuz 6 / phone-home): Otomatik anonim kayıt KALDIRILDI.
        // Eklenti, kullanıcı BİLİNÇLİ olarak Yedekalma bulut hizmetine bağlanmadıkça (API token
        // girmedikçe) HİÇBİR harici bağlantı yapmaz. Bu, readme "External services" beyanıyla
        // birebir uyumludur. (ensure_anon_registration yalnızca açık kullanıcı eylemiyle çağrılır.)
    }

    public function on_activate() {
        // Cron heartbeat'ini kur (6 saatte bir)
        if ( ! wp_next_scheduled( 'yedekalma_heartbeat_event' ) ) {
            wp_schedule_event( time() + 60, 'yedekalma_6h', 'yedekalma_heartbeat_event' );
        }

        // Kalıcı anonim kurulum kimliği (UUID) — domain değişse bile sabit kalır.
        self::get_install_id();

        // Aktivasyon flag — admin ilk açışta onboarding wizard tetikler
        set_transient( 'yedekalma_just_activated', 1, 60 );

        // LEGACY temizlik (yükseltmede de çalışır): kaldırılan "Anlık Yedek" özelliğinin
        // eski sürümden kalmış yetim wp-cron kayıtlarını süpür.
        wp_clear_scheduled_hook( 'yedekalma_instant_backup_event' );
        wp_clear_scheduled_hook( 'yedekalma_config_sync_event' );

        // ═══ YEDEK KLASÖRÜ KURULUMDA OLUŞTURULUR — "ERKEN BAŞARISIZLIK" ═══
        // Eskiden klasör TEMBEL yaratılıyordu: ilk yedeğin sonunda, arşiv paketlendikten
        // SONRA. Bu yüzden yazılamayan bir yol saatler sonra, yedek %95'teyken ortaya
        // çıkıyordu — kullanıcı bütün o süreyi boşa harcamış oluyordu.
        // Canlıda tam bu yaşandı (dorukestetik, 2026-08-18): site taşındığı için WordPress
        // ESKİ sunucunun yolunu bildiriyordu, klasör hiç oluşturulamıyordu ve arıza ancak
        // yedeğin sonunda görünüyordu.
        // Artık etkinleştirme anında deneniyor: başarılıysa sertleştirme de (.htaccess,
        // index.php) HEMEN uygulanır — arşivlerin korumasız kaldığı bir pencere kalmaz.
        // BAŞARISIZSA ETKİNLEŞTİRME KESİLMEZ (kullanıcıyı eklentisiz bırakmak doğru olmaz);
        // sebep saklanır ve yönetim panelinde uyarı olarak gösterilir.
        self::ensure_backup_dir();
    }

    /**
     * Yedek klasörünü oluşturur ve sertleştirir. Sonucu `yedekalma_dir_error` seçeneğinde
     * saklar (başarılıysa siler) — yönetim uyarısı bunu okur.
     *
     * @return bool
     */
    public static function ensure_backup_dir() {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) || ! function_exists( 'yedekalma_local_backup_dirname' ) ) {
            return false;   // includes henüz yüklenmemiş — sessiz geç, ilk yedekte yine denenir
        }
        list( $taban, $kaynak ) = Yedekalma_Rest_Bridge::ya_uploads_basedir();
        if ( '' === $taban || ! is_dir( $taban ) || ! is_writable( $taban ) ) {
            // ya-taban-ham-onayli: TANI METNI. WordPress'in BILDIRDIGI ham taban, dogrulanmis
        // tabanla YAN YANA gosterilir; ikisinin farkli olmasi tasinmis site teshisidir.
        // Dogrulanmis degeri basmak, teshisin kendisini yok ederdi.
        $bildirilen = ( function_exists( 'wp_upload_dir' ) && ! empty( wp_upload_dir()['basedir'] ) )
                ? wp_upload_dir()['basedir'] : '(boş)';
            update_option( 'yedekalma_dir_error', sprintf(
                'Yükleme klasörü kullanılamıyor. WordPress şu yolu bildiriyor: %s — ama bu klasör yok '
                . 'ya da yazılamıyor. Site başka bir sunucuya taşındıysa "Ayarlar > Medya" altındaki '
                . 'yükleme klasörü yolu ESKİ sunucunun yolunu taşıyor olabilir; o alanı boşaltmak '
                . 'genellikle çözer. Bu hâliyle yedek alınamaz.',
                $bildirilen
            ), false );
            return false;
        }
        $dir = rtrim( $taban, '/' ) . '/' . yedekalma_local_backup_dirname();
        if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
        if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
            update_option( 'yedekalma_dir_error', sprintf(
                'Yedek klasörü oluşturulamadı: %s (üst klasör: %s, kaynak: %s). Bu hâliyle yedek alınamaz.',
                $dir, $taban, $kaynak
            ), false );
            return false;
        }
        if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $dir ); }
        delete_option( 'yedekalma_dir_error' );
        return true;
    }

    /**
     * Yerel yedek arşivlerinin TAM yolu — DOĞRULANMIŞ tabandan.
     *
     * ⚠ CANLI OLAY (2026-08-17/18): eklenti arşivi doğru klasöre yazıp BAŞKA klasörde
     * arıyordu. Site taşındığında `wp_upload_dir()`, veritabanındaki `upload_path` ayarı
     * yüzünden ESKİ sunucunun mutlak yolunu döndürüyor ve o yol yeni hostta YOK. Bu yüzden
     * taban DAİMA `Yedekalma_Rest_Bridge::ya_uploads_basedir()` üzerinden alınır
     * (var mı + yazılabilir mi doğrulanır; wp_upload_dir → WP_CONTENT_DIR → ABSPATH sırası).
     *
     * @param bool $olustur true ise klasör yoksa oluşturulur ve sertleştirilir.
     * @return string '' = taban kullanılamıyor (çağıran kendi hatasını üretmeli).
     */
    public static function ya_backups_dir( $olustur = false ) {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) || ! function_exists( 'yedekalma_local_backup_dirname' ) ) {
            return '';
        }
        list( $taban ) = Yedekalma_Rest_Bridge::ya_uploads_basedir();
        if ( ! is_string( $taban ) || '' === $taban ) { return ''; }
        $dir = rtrim( $taban, '/' . chr( 92 ) ) . '/' . yedekalma_local_backup_dirname();
        if ( $olustur ) {
            if ( ! file_exists( $dir ) ) { wp_mkdir_p( $dir ); }
            if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $dir ); }
        }
        return $dir;
    }

    /** Kalıcı anonim kurulum kimliği (UUID). Yoksa üretip options'a yazar. */
    public static function get_install_id() {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( empty( $opt['install_id'] ) ) {
            $opt['install_id'] = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
            update_option( YEDEKALMA_OPTION_KEY, $opt );
        }
        return $opt['install_id'];
    }

    /**
     * Üyelik OLMADAN: site'ı Yedekalma'da bir kez kaydet (tracking + lead). Dönüşte gelen
     * site_secret + api_token options'a yazılır. Zaten kayıtlıysa (anon_site_secret var) atlar.
     * Yalnızca teknik bilgi (domain, sürümler) gönderilir; e-posta kullanıcı izniyle ayrı alınır.
     */
    public function ensure_anon_registration( $consent = false ) {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        // TEŞHİS: son başarısızlık sebebini options'a yazan yardımcı (butonda gösterilir).
        $set_err = function ( $reason ) use ( &$opt ) {
            $opt['anon_last_error'] = (string) $reason;
            update_option( YEDEKALMA_OPTION_KEY, $opt, false );
            return false;
        };
        if ( ! empty( $opt['anon_site_secret'] ) ) { return true; } // zaten kayıtlı
        // Hesaplı kullanıcıyı ezme: gerçek hesap token'ı varsa anonim kayda gerek yok.
        if ( ! empty( $opt['api_token_encrypted'] ) ) { return $set_err( 'Bu sitede zaten bir Yedekalma hesabı bağlı (anonim kayda gerek yok).' ); }
        // OPT-IN ŞART: açık rıza olmadan ASLA harici bağlantı yapma (KVKK / WP.org Kılavuz 6).
        if ( ! $consent ) { return $set_err( 'Rıza verilmedi.' ); }

        $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde
        $endpoint = $base . '/api/plugin/anon/register';
        $install_id = self::get_install_id();
        $resp = wp_remote_post( $endpoint, [
            'timeout' => 20,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'install_id'     => $install_id,
                'site_url'       => site_url(),
                'site_name'      => get_bloginfo( 'name' ),
                'platform'       => 'wordpress',
                'plugin_version' => defined( 'YEDEKALMA_VERSION' ) ? YEDEKALMA_VERSION : '',
                'cms_version'    => get_bloginfo( 'version' ),
                'php_version'    => PHP_VERSION,
                'locale'         => get_locale(),
                'consent'        => 1, // kullanıcı bilinçli olarak "tanıt" dedi
            ] ),
        ] );
        if ( is_wp_error( $resp ) ) {
            // En sık: DNS/SSL/çıkış-engeli. Sunucunun yedekalma.com'a HTTPS çıkışı yok demektir.
            return $set_err( 'Bağlantı hatası (' . $endpoint . '): ' . $resp->get_error_message() );
        }
        $code = (int) wp_remote_retrieve_response_code( $resp );
        $raw  = (string) wp_remote_retrieve_body( $resp );
        if ( $code !== 200 ) {
            return $set_err( 'Sunucu HTTP ' . $code . ' döndü (' . $endpoint . '): ' . substr( wp_strip_all_tags( $raw ), 0, 200 ) );
        }
        $body = json_decode( $raw, true );
        if ( ! is_array( $body ) ) { return $set_err( 'Yanıt JSON değil: ' . substr( wp_strip_all_tags( $raw ), 0, 200 ) ); }
        // Yeni sözleşme: { status:'success', data:{ site_secret } }; eski düz { site_secret } da desteklenir.
        $data   = ( isset( $body['data'] ) && is_array( $body['data'] ) ) ? $body['data'] : $body;
        $secret = isset( $data['site_secret'] ) ? (string) $data['site_secret'] : '';
        if ( $secret === '' ) { return $set_err( 'Yanıtta site_secret yok: ' . substr( wp_strip_all_tags( $raw ), 0, 200 ) ); }

        unset( $opt['anon_last_error'] );
        $opt['anon_site_secret'] = $secret;
        unset( $opt['anon_api_token'] ); // WP-4005: api_token'ı DÜZ METİN yazan ölü dal silindi (anonRegister token döndürmez); kalıntı temizlenir.
        update_option( YEDEKALMA_OPTION_KEY, $opt );
        return true;
    }

    public function on_deactivate() {
        // Tüm zamanlanmış görevleri temizle (heartbeat + yerel otomatik yedekleme cron'ları).
        wp_clear_scheduled_hook( 'yedekalma_heartbeat_event' );
        wp_clear_scheduled_hook( 'yedekalma_local_cron_file_backup_event' );
        wp_clear_scheduled_hook( 'yedekalma_local_cron_db_backup_event' );
        wp_clear_scheduled_hook( 'yedekalma_pro_files_event' );
        wp_clear_scheduled_hook( 'yedekalma_pro_db_event' );
        wp_clear_scheduled_hook( 'yedekalma_pro_email_event' );
        // LEGACY temizlik: "Anlık Yedek" özelliği kaldırıldı (2026-07-28); eski sürümden kalmış
        // olabilecek yetim wp-cron kayıtlarını süpür (artık bu olaylar üretilmiyor).
        wp_clear_scheduled_hook( 'yedekalma_instant_backup_event' );
        wp_clear_scheduled_hook( 'yedekalma_config_sync_event' );

        // SaaS'a disconnect bildir (best-effort, başarısız olabilir)
        $auth = new Yedekalma_Auth();
        if ( $auth->has_token() && $auth->has_connection() ) {
            $client = new Yedekalma_Api_Client( $auth );
            $client->post( '/api/plugin/disconnect', [
                'site_url' => $this->get_site_url(),
                'reason'   => 'plugin_deactivated',
            ] );
        }
    }

    public function register_cron_schedules( $schedules ) {
        $schedules['yedekalma_30min'] = [
            'interval' => 30 * MINUTE_IN_SECONDS,
            'display'  => __( 'Her 30 dakikada bir (Yedekalma)', 'yedekalma' ),
        ];
        $schedules['yedekalma_6h'] = [
            'interval' => 6 * HOUR_IN_SECONDS,
            'display'  => __( 'Her 6 saatte bir (Yedekalma)', 'yedekalma' ),
        ];
        $schedules['yedekalma_weekly'] = [
            'interval' => 7 * 24 * HOUR_IN_SECONDS,
            'display'  => __( 'Haftada bir (Yedekalma)', 'yedekalma' ),
        ];
        $schedules['yedekalma_monthly'] = [
            'interval' => 30 * 24 * HOUR_IN_SECONDS,
            'display'  => __( 'Ayda bir (Yedekalma)', 'yedekalma' ),
        ];
        return $schedules;
    }

    public function run_local_cron_file_backup() {
        $this->run_local_cron_backup_by_type( 'files' );
    }

    public function run_local_cron_db_backup() {
        $this->run_local_cron_backup_by_type( 'db' );
    }

    private function run_local_cron_backup_by_type( $type ) {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( empty( $opt['local_mode'] ) ) {
            return;
        }
        
        $freq_key = "local_{$type}_backup_frequency";
        if ( empty( $opt[$freq_key] ) || $opt[$freq_key] === 'disabled' ) {
            return;
        }

        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }

        // WP-902: BU YOL KILITSIZDI. Asagida ya_build_full_zip_public() ile TAM arsiv
        // uretiliyor; panel tetikli (REST) ya da wp-admin'den baslatilmis bir yedek
        // koserken WP-Cron ikinci bir tam arsiv baslatabiliyordu (iki kat disk + CPU,
        // ikisinin de bitememesi). WP cekirdeginin `doing_cron` kilidi 60 sn'lik oldugu
        // icin dakikalarca suren bir yedek sirasinda ikinci kosu dogmasi OLAGAN.
        // Cron baglaminda mesgulse SESSIZCE cekiliyoruz: cagiran yok, 409 donecek kimse yok.
        // $ya_kilit bilerek fonksiyon sonuna kadar YASAR — fd kapaninca kilit serbest kalir.
        if ( ya_restore_suruyor_mu() ) { return; }   // RST-514: geri yükleme sürüyor — bir sonraki cron turu
        // WP-004 (denetim 2026-10-12): panel güdümlü PARÇALI yedekte dilimler arası flock BOŞTUR
        // (bkz. Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu). Yalnız flock'a bakmak, o
        // arada ikinci bir tam arşiv üretimi başlatıyordu. Kilitten ÖNCE sorulur; sessiz çekil.
        if ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) && Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu() ) { return; }
        $ya_kilit = ya_try_run_lock();
        if ( false === $ya_kilit ) { return; }

        $job_id = time();
        // SEC-003 (2026-08-19) — SINIF KARDEŞİ: WP-Cron yolundaki yerel yedek de HAM
        // VERİTABANI DÖKÜMÜNÜ ve tam arşivi get_temp_dir()'e yazıyordu. WordPress bu
        // fonksiyonda sistem tmp yazılamıyorsa WP_CONTENT_DIR'e düşer — yani web'den
        // erişilebilir bir klasöre, üstelik tahmin edilebilir adla ($job_id = time()).
        // Sertleştirilmiş <yedek klasörü>/.tmp kullanılıyor (ya_temp_dir: .htaccess +
        // index.php + yedeğe girmez); o yazılamazsa fonksiyon zaten eski davranışa düşer.
        // WP-007 (2026-10-12): adlar tahmin edilemez (belirteç) + web kökü altındaki korumasız son
        // kademeye ham döküm YAZILMAZ (ya_ham_dokum_dizini fail-closed). Belirteç iş kimliğinin ÖNÜNDE:
        // süpürücünün çalışan-iş koruması `-<iş>.` alt dizesine bakar.
        $tok = Yedekalma_Arsiv_Yardimci::tmp_belirtec();
        $sqlTmp = '';
        $zipTmp = '';

        try {
            $temp_dir = Yedekalma_Arsiv_Yardimci::ham_dokum_dizini();
            $sqlTmp  = $temp_dir . '/.tmp-db-' . $tok . '-' . $job_id . '.sql';
            $zipTmp  = $temp_dir . '/.tmp-' . $type . '-' . $tok . '-' . $job_id . '.zip';
            if ( $type === 'db' ) {
                Yedekalma_Rest_Bridge::ya_dump_db_file_public( $sqlTmp );
                Yedekalma_Rest_Bridge::ya_build_full_zip_public( $zipTmp, $sqlTmp, 'db' );
                @unlink( $sqlTmp );
            } else {
                Yedekalma_Rest_Bridge::ya_build_full_zip_public( $zipTmp, '', 'files' );
            }

            clearstatcache();
            $size = (int) @filesize( $zipTmp );
            if ( $size < 100 ) {
                @unlink( $zipTmp );
                return;
            }

            $checksum = hash_file( 'sha256', $zipTmp );
            // GÜVENLİK: dosya adı tahmin edilemez olmalı
            $rand = function_exists( 'wp_generate_password' ) ? wp_generate_password( 20, false, false ) : substr( md5( uniqid( '', true ) ), 0, 20 );
            $filename = 'yedekalma-backup-' . $type . '-' . date( 'Ymd-His', $job_id ) . '-' . $rand . '.zip';

            // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): ham wp_upload_dir()
            // taşınmış sitede eski hostun MUTLAK yolunu verir; zamanlanmış yedek var olmayan
            // bir yola taşınmaya çalışıp SESSİZCE kayboluyordu (geçici zip de siliniyordu).
            $backups_dir = self::ya_backups_dir( true );
            if ( '' === $backups_dir ) {
                Yedekalma_Logger::log( 'Yerel yedek yazılamadı: yükleme klasörü kullanılamıyor (taşınmış site? Ayarlar > Medya).' );
                @unlink( $zipTmp );
                return;
            }

            $finalPath = $backups_dir . '/' . $filename;
            if ( @rename( $zipTmp, $finalPath ) ) {
                $local_backups = get_option( 'yedekalma_local_backups', [] );
                if ( ! is_array( $local_backups ) ) {
                    $local_backups = [];
                }
                $local_backups[] = [
                    'id' => $job_id,
                    'domain' => wp_parse_url( site_url(), PHP_URL_HOST ),
                    'target_component' => $type,
                    'started_at' => current_time( 'mysql' ),
                    'completed_at' => current_time( 'mysql' ),
                    'file_size' => $size, // DAİMA ham byte (int) sakla; formatlama arayüzde yapılır
                    'status' => 'success',
                    'checksum_sha256' => $checksum,
                    'storage_provider' => 'local',
                    'filename' => $filename,
                ];
                update_option( 'yedekalma_local_backups', $local_backups, false );
            }
        } catch ( \Throwable $e ) {
            if ( '' !== $sqlTmp && file_exists( $sqlTmp ) ) { @unlink( $sqlTmp ); }
            if ( '' !== $zipTmp && file_exists( $zipTmp ) ) { @unlink( $zipTmp ); }
            if ( class_exists( 'Yedekalma_Logger' ) ) {
                Yedekalma_Logger::log( 'Local Cron Backup Error (' . $type . '): ' . $e->getMessage() );
            }
        }
    }

    // ── YEDEKALMA PRO zamanlı yedek executor'ları ──
    public function run_pro_files_backup() { $this->run_pro_backup( 'files' ); }
    public function run_pro_db_backup() { $this->run_pro_backup( 'db' ); }
    public function run_pro_email_backup() { $this->run_pro_backup( 'email' ); }

    /**
     * E-posta (IMAP) yedeği: her hesaba bağlanıp tüm klasörlerdeki mesajları .eml olarak
     * arşive ekler (eposta/<kullanıcı>/<klasör>/<n>.eml). Parola AES ile eklentide saklı
     * (decrypt YALNIZCA burada; Yedekalma'ya gitmez). imap eklentisi yoksa/başarısızsa false.
     */
    /**
     * QA-7207 (denetim 2026-11-14): son `ya_pro_build_email_zip()` koşusunun raporu.
     * `run_pro_backup()` bunu yedek kaydına (`mail_errors` + `mail_counts` + `partial`) yazar.
     * Satır biçimi parçalı yolun (`trait-rest-bridge-chunk.php`) `mail_errors` sözleşmesiyle
     * AYNIDIR: `account` · (`folder`) · `error` öneki `connect_failed:` / `folder_open_failed:`;
     * ileti düzeyindeki satır `level => 'message'` + `path` taşır (WP-272 kuralı — kutuyu
     * envanterden düşürmez).
     *
     * @var array{mail_errors: array, mail_counts: array}
     */
    private $ya_pro_mail_rapor = [ 'mail_errors' => [], 'mail_counts' => [] ];

    private function ya_pro_build_email_zip( $zipPath, $accounts ) {
        // === QA-7207 (denetim 2026-11-14): HESAP/KLASOR/ILETI KAYBI SAYILMIYORDU ===============
        // 2 hesaptan biri parola hatasiyla dusse bile `$added > 0` → true → zamanli yedek
        // "basarili" sayiliyordu; acilamayan klasor ve basligi okunamayan ileti SESSIZ `continue`
        // idi. Modulun iki yolu (BKP-6101/AGT-701) ve eklentinin parcali yolu (WP-705) bu kaybi
        // `mail_errors`e yaziyor; bu ucuncu ikiz yazmiyordu. Artik: (1) uc sayac, (2) TUM hesaplar
        // duserse false (bos/eksik arsiv "yedek" diye kaydedilmez), (3) sayaclar loga ve rapora.
        $hatalar = [];
        $say     = [ 'accounts_total' => 0, 'accounts_failed' => 0, 'folders_failed' => 0, 'messages_failed' => 0, 'messages_added' => 0 ];
        $this->ya_pro_mail_rapor = [ 'mail_errors' => [], 'mail_counts' => $say ];
        $hataEkle = function ( array $satir ) use ( &$hatalar ) {
            if ( count( $hatalar ) < 200 ) { $hatalar[] = $satir; }   // parcali yolla ayni tavan
        };
        if ( ! function_exists( 'imap_open' ) ) {
            Yedekalma_Logger::log( 'Pro email: PHP imap eklentisi yok' );
            $this->ya_pro_mail_rapor['mail_errors'] = [ [ 'account' => '*', 'error' => 'no_imap_ext' ] ];
            return false;
        }
        if ( ! class_exists( 'ZipArchive' ) || ! is_array( $accounts ) || empty( $accounts ) ) { return false; }
        $auth = new Yedekalma_Auth();
        $zip  = new \ZipArchive();
        if ( $zip->open( $zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) !== true ) { return false; }
        $added = 0;
        foreach ( $accounts as $acc ) {
            if ( ! is_array( $acc ) ) { continue; }
            $host = isset( $acc['host'] ) ? trim( (string) $acc['host'] ) : '';
            $user = isset( $acc['user'] ) ? trim( (string) $acc['user'] ) : '';
            $say['accounts_total']++;
            if ( $host === '' || $user === '' ) {
                // Eksik ayarli hesap da YEDEKLENMEYEN bir hesaptir — sessiz atlanmaz.
                $say['accounts_failed']++;
                $hataEkle( [ 'account' => ( $user !== '' ? $user : '?' ) . '@' . ( $host !== '' ? $host : '?' ), 'error' => 'connect_failed: hesap ayari eksik (sunucu/kullanici)' ] );
                continue;
            }
            $port = isset( $acc['port'] ) ? (int) $acc['port'] : 993;
            $ssl  = ! empty( $acc['ssl'] );
            // WP-955 (4): kanonik yol bozuk portu makul varsayilana cekiyor; bu yol
            // cekmiyordu. `{host:0/imap}` c-client'ta anlasilmaz bir hataya donusur.
            if ( $port <= 0 || $port > 65535 ) { $port = $ssl ? 993 : 143; }
            $pass = ! empty( $acc['pass_enc'] ) ? $auth->decrypt( $acc['pass_enc'] ) : '';
            $flags = ya_imap_flags_host( $ssl, $host );   // SEC-903: TEK KAYNAK · SEC-6102: Gmail'de doğrulama
            // === WP-955 (1) (denetim 2026-08-26): `/user="..."` REF'E GOMULMUYORDU =========
            // c-client AYNI host icin ACIK OTURUMU TEKRAR KULLANIR. Ayni sunucuda ikinci bir
            // hesabi yedeklerken birincinin oturumu devralinir → YANLIS HESABIN POSTASI
            // yedege girer. Parcali yoldaki kardesi (class-rest-bridge.php:2803) bunu zaten
            // yapiyordu; bu yol o duzeltmeyi hic almamisti.
            $uEmb = str_replace( [ '"', '}' ], '', $user );
            $ref   = '{' . $host . ':' . $port . $flags . '/user="' . $uEmb . '"}';
            // Klasör listesini almak için yarı-açık bağlantı (kutu seçmeden).
            // === WP-955 (2): duz `@imap_open` YERINE kanonik saglam acilis ================
            // Kanonik yardimci once GSSAPI/NTLM'i, olmazsa CRAM-MD5/DIGEST-MD5'i de kapatip
            // duz LOGIN'e zorlar (kayitli "SASL auth failed" duzeltmesi: Turk cPanel/Plesk
            // hostlari bu mekanizmalari ILAN EDIP dogrulayamiyor). Duz cagri o duzeltmeyi
            // almadigi icin bu yolda baglanti hic kurulmuyor ve sebep gorunmuyordu.
            $probe = Yedekalma_Rest_Bridge::ya_imap_open_robust_public( $ref . 'INBOX', $user, $pass, OP_HALFOPEN, 1 );
            if ( ! $probe ) {
                $__err = (string) @imap_last_error();
                @imap_errors(); @imap_alerts();
                $say['accounts_failed']++;
                // SEC-6102/AGT-7205: sertifika hatasi parola hatasindan AYRI bildirilir.
                $__kod = ya_imap_sertifika_hatasi_mi( $__err ) ? 'imap_cert_failed' : 'connect_failed';
                $hataEkle( [ 'account' => $user . '@' . $host, 'error' => $__kod . ': ' . ya_imap_hata_aciklamasi( $__err ) ] );
                Yedekalma_Logger::log( 'Pro email bağlanamadı ' . $user . '@' . $host . ': ' . ya_imap_hata_aciklamasi( $__err ) );
                continue;
            }
            ya_imap_sertifika_hatasi_temizle( $flags );   // WP-8402
            $folders = @imap_list( $probe, $ref, '*' );
            @imap_close( $probe );
            if ( ! is_array( $folders ) || empty( $folders ) ) { $folders = [ $ref . 'INBOX' ]; }
            $safeUser = preg_replace( '/[^A-Za-z0-9._@-]/', '_', $user );
            foreach ( $folders as $folder ) {
                $mb = Yedekalma_Rest_Bridge::ya_imap_open_robust_public( (string) $folder, $user, $pass, 0, 1 );
                if ( ! $mb ) {
                    // QA-7207: klasor SESSIZ atlaniyordu (parcali yoldaki WP-705'in ikizi).
                    $__err = (string) @imap_last_error();
                    @imap_errors();
                    $say['folders_failed']++;
                    $hataEkle( [
                        'account' => $user . '@' . $host,
                        'folder'  => str_replace( $ref, '', (string) $folder ),
                        'error'   => 'folder_open_failed' . ( $__err !== '' ? ': ' . $__err : '' ),
                    ] );
                    continue;
                }
                $fname = str_replace( $ref, '', (string) $folder );
                // === WP-955 (3): SANITIZE `/` KARAKTERINI DUSURUYORDU ======================
                // `/` ayrac kullanan sunucularda `INBOX/Sent` -> `INBOX_Sent` oluyordu; geri
                // yukleme bunu ALT KUTU olarak degil, DUZ YENI BIR KUTU olarak acar → musteri
                // postasi dogru kutuya donmez, klasor agaci DUZLESIR. Kanonik kardesi (:2836)
                // `/` karakterini KORUR ve yalniz bas/son `/`leri kirpar.
                // ══ WP-003 (denetim 2026-09-09): SEC-723 ONCESI SUZGEC BURADA KALMIS ══
                // Ham desen `.`yi GECERLI saydigi icin `..` adli bir posta kutusu OLDUGU
                // GIBI geciyor ve arsive `eposta/<user>/../<n>.eml` girdisi yaziliyordu.
                // Zip-slip DEGIL (dosya sistemine yazim yok) ama SESSIZ VERI KAYBI:
                // HER IKI geri yukleme yolu da `..` iceren girdileri REDDEDER. Yani o
                // kutunun iletileri yedege girer, "yedeklendi" sayilir ve ASLA geri
                // yuklenemez. Kanonik suzgec SEC-723'te yazildi; bu yola tasinmamisti.
                $safeFolder = Yedekalma_Rest_Guard::mail_arsiv_klasor_adi( $fname );
                $count = (int) @imap_num_msg( $mb );
                for ( $i = 1; $i <= $count; $i++ ) {
                    $hdr = @imap_fetchheader( $mb, $i ); // NOT: FT_PEEK verilmez (PHP8.1 ValueError)
                    if ( $hdr === false ) {
                        // QA-7207: basligi okunamayan ileti arsive girmez — SAYILIR ve raporlanir.
                        // Ileti duzeyinde satir: `level`+`path` kutuyu envanterden dusurmez (WP-272).
                        $say['messages_failed']++;
                        $hataEkle( [
                            'account' => $user . '@' . $host,
                            'folder'  => $safeFolder,
                            'path'    => 'eposta/' . $safeUser . '/' . $safeFolder . '/' . $i . '.eml',
                            'level'   => 'message',
                            'error'   => 'header_fetch_failed',
                        ] );
                        continue;
                    }
                    $body = @imap_body( $mb, $i, FT_PEEK ); // okundu işaretlemeden gövde
                    // WP-003: DONUS KONTROL EDILMIYORDU. `addFromString` false donerse
                    // (bellek/kota/bozuk arsiv) ileti arsive GIRMEZ ama `$added` yine
                    // artardi -> fonksiyon `true` doner, panel "yedeklendi" der ve EKSIK
                    // arsiv basarili sayilirdi. Sayac artik yalniz GERCEKTEN yazilanı sayar.
                    if ( $zip->addFromString( 'eposta/' . $safeUser . '/' . $safeFolder . '/' . $i . '.eml', $hdr . ( $body !== false ? $body : '' ) ) ) {
                        $added++;
                    } else {
                        $say['messages_failed']++;
                        $hataEkle( [
                            'account' => $user . '@' . $host,
                            'folder'  => $safeFolder,
                            'path'    => 'eposta/' . $safeUser . '/' . $safeFolder . '/' . $i . '.eml',
                            'level'   => 'message',
                            'error'   => 'zip_write_failed',
                        ] );
                        Yedekalma_Logger::log( 'Pro email: ileti arsive YAZILAMADI — ' . $safeFolder . '/' . $i . '.eml' );
                    }
                }
                @imap_close( $mb );
                @imap_errors();
            }
        }
        $ok = $zip->close();
        $say['messages_added'] = $added;
        $this->ya_pro_mail_rapor = [ 'mail_errors' => $hatalar, 'mail_counts' => $say ];
        if ( $say['accounts_failed'] > 0 || $say['folders_failed'] > 0 || $say['messages_failed'] > 0 ) {
            Yedekalma_Logger::log( sprintf(
                'Pro email KISMI: %d/%d hesap bağlanamadı, %d klasör açılamadı, %d ileti alınamadı (%d ileti arşivde)',
                $say['accounts_failed'], $say['accounts_total'], $say['folders_failed'], $say['messages_failed'], $added
            ) );
        }
        // QA-7207: TUM hesaplar dustuyse arsiv bos/anlamsizdir → basarisiz (eskiden de `$added`
        // 0 iken false idi; simdi hesap duzeyinde de acikca olculuyor).
        if ( $say['accounts_total'] > 0 && $say['accounts_failed'] >= $say['accounts_total'] ) {
            Yedekalma_Logger::log( 'Pro email BAŞARISIZ: hesapların hiçbirine bağlanılamadı (' . $say['accounts_total'] . ' hesap)' );
            return false;
        }
        return ( $ok && $added > 0 );
    }

    /**
     * Yedekalma Pro zamanlı yedek: arşivi kur → (varsa) BYOK ile şifrele → depolama hedefine
     * DOĞRUDAN gönder. FTP/SFTP tamamen client-side (zero-data; Yedekalma sunucusuna UĞRAMAZ).
     * Uzak hedef yok/başarısızsa yerel diske düşer (yedek kaybolmasın).
     */
    public function run_pro_backup( $type ) {
        if ( ! in_array( $type, [ 'files', 'db', 'email' ], true ) ) { return; }
        $pro = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $pro ) ) { $pro = []; }
        if ( empty( $pro['components'][ $type ] ) ) { return; } // bileşen kapalı

        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) {
            require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-bridge.php';
        }

        // WP-902: Pro zamanlayicisi da kilitsizdi (bkz. run_local_cron_backup_by_type).
        // Ayni sitede paralel iki tam arsiv uretimi, "yedek 1 saati geciyor" sikayetinin
        // asil sebebiydi. Mesgulse sessizce cekil — bir sonraki cron turunda tekrar denenir.
        if ( ya_restore_suruyor_mu() ) { return; }   // RST-514: geri yükleme sürüyor — bir sonraki cron turu
        // WP-004 (denetim 2026-10-12): panel güdümlü PARÇALI yedekte dilimler arası flock BOŞTUR
        // (bkz. Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu). Yalnız flock'a bakmak, o
        // arada ikinci bir tam arşiv üretimi başlatıyordu. Kilitten ÖNCE sorulur; sessiz çekil.
        if ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) && Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu() ) { return; }
        $ya_kilit = ya_try_run_lock();
        if ( false === $ya_kilit ) { return; }

        ya_set_time_limit( 0 );
        ya_ignore_user_abort( true );
        @ini_set( 'memory_limit', '2048M' );

        $job_id = time();
        // SEC-003 (2026-08-19) — SINIF KARDEŞİ (Pro zamanlayıcısı): ham DB dökümü + arşiv
        // get_temp_dir()'e yazılıyordu; yazılamayan sistem tmp'de WordPress bunu
        // WP_CONTENT_DIR'e düşürür → web'den erişilebilir klasör + tahmin edilebilir ad.
        // WP-007 (2026-10-12): tahmin edilemez ad + korumasız web kökü kademesinde fail-closed.
        $tok    = Yedekalma_Arsiv_Yardimci::tmp_belirtec();
        $sqlTmp = '';
        $zipTmp = '';

        try {
            $tmp    = Yedekalma_Arsiv_Yardimci::ham_dokum_dizini();
            $sqlTmp = $tmp . '/.ya-pro-db-' . $tok . '-' . $job_id . '.sql';
            $zipTmp = $tmp . '/.ya-pro-' . $type . '-' . $tok . '-' . $job_id . '.zip';
            if ( $type === 'email' ) {
                if ( ! $this->ya_pro_build_email_zip( $zipTmp, isset( $pro['email_accounts'] ) ? $pro['email_accounts'] : [] ) ) {
                    @unlink( $zipTmp );
                    return;
                }
            } elseif ( $type === 'db' ) {
                Yedekalma_Rest_Bridge::ya_dump_db_file_public( $sqlTmp );
                Yedekalma_Rest_Bridge::ya_build_full_zip_public( $zipTmp, $sqlTmp, 'db' );
                @unlink( $sqlTmp );
            } else {
                Yedekalma_Rest_Bridge::ya_build_full_zip_public( $zipTmp, '', 'files' );
            }
            clearstatcache();
            if ( (int) @filesize( $zipTmp ) < 100 ) { @unlink( $zipTmp ); return; }

            // BYOK (opsiyonel): müşteri sunucusunda şifrele — parola yalnız burada, gönderilmez.
            $pass = ( new Yedekalma_Auth() )->get_passphrase();
            if ( $pass !== '' && ! Yedekalma_Rest_Bridge::ya_encrypt_file_public( $zipTmp, $pass ) ) {
                @unlink( $zipTmp );
                Yedekalma_Logger::log( 'Pro backup encrypt failed (' . $type . ')' );
                return;
            }

            clearstatcache();
            $size     = (int) @filesize( $zipTmp );
            $checksum = hash_file( 'sha256', $zipTmp );
            $rand     = function_exists( 'wp_generate_password' ) ? wp_generate_password( 20, false, false ) : substr( md5( uniqid( '', true ) ), 0, 20 );
            $filename = 'yedekalma-pro-' . $type . '-' . date( 'Ymd-His', $job_id ) . '-' . $rand . '.zip' . ( $pass !== '' ? '.enc' : '' );

            $storage  = isset( $pro['storage'] ) && is_array( $pro['storage'] ) ? $pro['storage'] : [];
            $provider = 'local';
            $pushed   = false;

            if ( ( isset( $storage['type'] ) ? $storage['type'] : 'local' ) === 'byos' && ! empty( $storage['byos']['host'] ) ) {
                $auth = new Yedekalma_Auth();
                $b  = $storage['byos'];
                $bp = [
                    'protocol'  => isset( $b['protocol'] ) ? $b['protocol'] : 'ftp',
                    'host'      => (string) $b['host'],
                    'port'      => isset( $b['port'] ) ? (int) $b['port'] : 0,
                    'username'  => isset( $b['username'] ) ? (string) $b['username'] : '',
                    'password'  => ! empty( $b['password_enc'] ) ? $auth->decrypt( $b['password_enc'] ) : '',
                    'directory' => isset( $b['directory'] ) ? (string) $b['directory'] : '/',
                    'filename'  => $filename,
                ];
                $pushed = (bool) Yedekalma_Rest_Bridge::ya_byos_upload_public( $bp, $zipTmp );
                if ( $pushed ) { $provider = ( $bp['protocol'] === 'sftp' ? 'sftp' : 'ftp' ); }
            }

            // S3 / Backblaze B2 / Wasabi / R2 / MinIO — client-side SigV4 presigned PUT (zero-data).
            if ( ! $pushed && ( isset( $storage['type'] ) ? $storage['type'] : '' ) === 's3' && ! empty( $storage['s3']['bucket'] ) ) {
                $auth   = new Yedekalma_Auth();
                $s3     = $storage['s3'];
                $secret = ! empty( $s3['secret_key_enc'] ) ? $auth->decrypt( $s3['secret_key_enc'] ) : '';
                $region = ! empty( $s3['region'] ) ? (string) $s3['region'] : 'us-east-1';
                $key    = 'yedekalma/' . $filename;
                $objUrl = Yedekalma_S3_Signer::build_object_url( $s3['endpoint'], $s3['bucket'], $key, ! empty( $s3['path_style'] ) );
                $putUrl = Yedekalma_S3_Signer::presign_url( 'PUT', $objUrl, (string) $s3['access_key'], $secret, $region, 3600 );
                if ( $this->ya_pro_s3_put( $putUrl, $zipTmp ) ) { $pushed = true; $provider = 's3'; }
                else { Yedekalma_Logger::log( 'Pro S3 push başarısız (' . $type . ')' ); }
            }

            if ( $pushed ) {
                @unlink( $zipTmp ); // zero-data: kendi deponuza gitti → yerel kopyayı sil
            } else {
                // Taban DOĞRULANMIŞ kaynaktan (canlı olay 2026-08-17/18): uzak depoya
                // gönderilemeyen arşiv burada YERELE düşer; ham wp_upload_dir() ile taşınmış
                // sitede bu düşüş de sessizce başarısız oluyor, yedek TAMAMEN kayboluyordu.
                $backups_dir = self::ya_backups_dir( true );
                if ( '' === $backups_dir ) {
                    Yedekalma_Logger::log( 'Yerel yedek yazılamadı: yükleme klasörü kullanılamıyor (taşınmış site? Ayarlar > Medya).' );
                    @unlink( $zipTmp );
                    return;
                }
                @rename( $zipTmp, $backups_dir . '/' . $filename );
                $provider = 'local';
            }

            $list = get_option( 'yedekalma_local_backups', [] );
            if ( ! is_array( $list ) ) { $list = []; }
            $list[] = [
                'id' => $job_id,
                'domain' => wp_parse_url( site_url(), PHP_URL_HOST ),
                'target_component' => $type,
                'started_at' => current_time( 'mysql' ),
                'completed_at' => current_time( 'mysql' ),
                'file_size' => $size,
                'status' => 'success',
                'checksum_sha256' => $checksum,
                'storage_provider' => $provider,
                'filename' => $filename,
                'encrypted' => ( $pass !== '' ) ? 1 : 0,
                'source' => 'pro',
            ];
            // QA-7207: e-posta kaybi yedek kaydina yazilir. `status` 'success' KALIR (arsiv gecerli ve
            // geri yuklenebilir; okuyan yerler — class-review-prompt vb. — `success` bekliyor), ama
            // `partial` + `partial_reason` (eklentinin geri yukleme yolundaki ayni sozlesme) ve
            // parcali yolla AYNI adli `mail_errors` eksik kutulari acikca tasir.
            if ( $type === 'email' ) {
                $__r = $this->ya_pro_mail_rapor;
                $__s = isset( $__r['mail_counts'] ) && is_array( $__r['mail_counts'] ) ? $__r['mail_counts'] : [];
                $__son = count( $list ) - 1;
                $list[ $__son ]['mail_counts'] = $__s;
                if ( ! empty( $__r['mail_errors'] ) ) {
                    $list[ $__son ]['mail_errors']    = array_slice( (array) $__r['mail_errors'], 0, 50 );
                    $list[ $__son ]['partial']        = true;
                    $list[ $__son ]['partial_reason'] = sprintf(
                        'E-posta kısmi: %d/%d hesap bağlanamadı, %d klasör açılamadı, %d ileti alınamadı',
                        isset( $__s['accounts_failed'] ) ? (int) $__s['accounts_failed'] : 0,
                        isset( $__s['accounts_total'] ) ? (int) $__s['accounts_total'] : 0,
                        isset( $__s['folders_failed'] ) ? (int) $__s['folders_failed'] : 0,
                        isset( $__s['messages_failed'] ) ? (int) $__s['messages_failed'] : 0
                    );
                }
            }
            update_option( 'yedekalma_local_backups', $list, false );
        } catch ( \Throwable $e ) {
            if ( file_exists( $sqlTmp ) ) { @unlink( $sqlTmp ); }
            if ( file_exists( $zipTmp ) ) { @unlink( $zipTmp ); }
            if ( class_exists( 'Yedekalma_Logger' ) ) {
                Yedekalma_Logger::log( 'Pro Backup Error (' . $type . '): ' . $e->getMessage() );
            }
        }
    }

    /** Presigned S3 URL'ine dosyayı akışla PUT eder (bellek dostu). 2xx → true. */
    private function ya_pro_s3_put( $url, $file ) {
        if ( function_exists( 'curl_init' ) ) {
            $fh = @fopen( $file, 'rb' );
            if ( ! $fh ) { return false; }
            $ch = curl_init( $url );
            curl_setopt_array( $ch, [
                CURLOPT_PUT            => true,
                CURLOPT_INFILE         => $fh,
                CURLOPT_INFILESIZE     => (int) @filesize( $file ),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 900,
                CURLOPT_HTTPHEADER     => [ 'Expect:' ], // presigned: yalnız host imzalı; Content-Type/Expect gönderme
                // KAPI-101 (denetim 2026-09-24): TLS beyanı EKSİKTİ. Kapı bu dosyayı
                // taramıyordu (ağaç listesi `/includes` ile daraltılmıştı). Presigned URL
                // imzayı QUERY'de taşır; doğrulamasız bir bağlantıda o imza ortadaki
                // kişiye gider ve arşiv onun kovasına yazılabilir.
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ] );
            @curl_exec( $ch );
            $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
            @curl_close( $ch );
            @fclose( $fh );
            return ( $code >= 200 && $code < 300 );
        }
        // Fallback: küçük dosyalar için WP HTTP (bellek).
        $body = @file_get_contents( $file );
        if ( $body === false ) { return false; }
        $r = wp_remote_request( $url, [ 'method' => 'PUT', 'timeout' => 300, 'body' => $body ] );
        if ( is_wp_error( $r ) ) { return false; }
        $c = (int) wp_remote_retrieve_response_code( $r );
        return ( $c >= 200 && $c < 300 );
    }

    public function run_heartbeat() {
        // 6 saatlik nabız aynı zamanda BAKIM turudur: terk edilmiş yarım arşiv artıklarını
        // (öldürülen paketleme adımlarından kalan .tmp-full-*.zip vb.) burada süpürüyoruz.
        // Bunları silen başka bir yol yoktu; müşterinin geçici dizininde GB'larca birikiyordu.
        try { yedekalma_sweep_stale_temp(); } catch ( \Throwable $e ) {}

        // WP.org uyumu: Heartbeat YALNIZCA kullanıcı bilinçli olarak Yedekalma bulut hizmetine
        // bağlandıysa (gerçek API token + bağlantı) gönderilir. Anonim/izinsiz phone-home KALDIRILDI.
        $auth = new Yedekalma_Auth();
        if ( $auth->has_token() && $auth->has_connection() ) {
            $client = new Yedekalma_Api_Client( $auth );
            // KENDİ KENDİNİ ONARMA: nabızda TAM site bilgisini (get_site_info) gönderiyoruz.
            // İçinde pull_secret + agent_run_url var → panel, handshake'i atlamış (Google-connect/
            // eski sürüm) bağlantılarda güvenli veri-çekme kanalını buradan geri-doldurur. pull_secret
            // POST GÖVDESİNDE gider (query DEĞİL) → access-log sızıntısı yok. Best-effort.
            $client->post( '/api/plugin/heartbeat', Yedekalma_Domain_Detector::get_site_info() );
        }
    }

    /**
     * Eklenti güncellendiğinde (sürüm değişince) pull kanalını 6 saatlik nabzı beklemeden HEMEN
     * tazele — eski sürümde eksik kalan pull_secret/agent_run_url güncelleme sonrası ilk admin
     * ziyaretinde panele ulaşsın (self-heal). Yalnız admin bağlamında, en fazla sürüm başına 1 kez.
     */
    /**
     * Yönetici panelinde, 6 saatte en fazla bir kez, terk edilmiş geçici artıkları süpürür.
     * Transient bekçisi sayesinde her sayfa yüklemesinde disk taranmaz (yönetim paneli yavaşlamaz).
     */
    public function maybe_sweep_stale_temp() {
        if ( get_transient( 'yedekalma_temp_swept' ) ) { return; }
        set_transient( 'yedekalma_temp_swept', 1, 6 * HOUR_IN_SECONDS );
        try { yedekalma_sweep_stale_temp(); } catch ( \Throwable $e ) {}
    }

    public function maybe_self_heal_on_upgrade() {
        $stored = get_option( 'yedekalma_installed_version', '' );
        if ( $stored === YEDEKALMA_VERSION ) { return; }
        update_option( 'yedekalma_installed_version', YEDEKALMA_VERSION, false );
        try { $this->run_heartbeat(); } catch ( \Throwable $e ) {}
    }

    public function add_settings_link( $links ) {
        $settings_link = '<a href="' . admin_url( 'admin.php?page=yedekalma-settings' ) . '">' . esc_html__( 'Ayarlar', 'yedekalma' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'yedekalma', false, dirname( plugin_basename( YEDEKALMA_PLUGIN_FILE ) ) . '/languages' );
    }

    public function filter_plugin_locale( $locale, $domain ) {
        if ( $domain === 'yedekalma' ) {
            $selected_lang = get_option( 'yedekalma_language', '' );
            if ( ! empty( $selected_lang ) ) {
                return $selected_lang;
            }
        }
        return $locale;
    }

    /**
     * Bu WP sitesinin URL'sini Yedekalma'ya normalize edip döner.
     */
    public function get_site_url() {
        return rtrim( strtolower( site_url() ), '/' );
    }
}

// Bootstrap
Yedekalma_Plugin::instance();

/**
 * Otomatik yerel yedeklemeler için bir sonraki çalışma zaman damgasını hesaplar.
 */
function ya_get_next_cron_timestamp( $frequency, $hour, $weekday = 1, $day_of_month = 1 ) {
    $timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( get_option( 'timezone_string' ) ?: 'UTC' );
    $now = new \DateTime( 'now', $timezone );
    
    $base = new \DateTime( 'now', $timezone );
    $base->setTime( (int)$hour, 0, 0 );
    
    if ( $frequency === 'daily' ) {
        if ( $base <= $now ) {
            $base->modify( '+1 day' );
        }
    } elseif ( $frequency === 'weekly' ) {
        $target_n = $weekday == 0 ? 7 : (int)$weekday;
        $current_n = (int)$now->format('N');
        
        $days_to_add = $target_n - $current_n;
        if ( $days_to_add < 0 || ( $days_to_add === 0 && $base <= $now ) ) {
            $days_to_add += 7;
        }
        $base->modify( '+' . $days_to_add . ' days' );
    } elseif ( $frequency === 'monthly' ) {
        $target_d = (int)$day_of_month;
        $base->setDate( (int)$now->format('Y'), (int)$now->format('m'), $target_d );
        if ( $base <= $now ) {
            $base->modify( '+1 month' );
        }
    }
    
    return $base->getTimestamp();
}

// Uninstall — plugin tamamen silinince çağrılır
// register_uninstall_hook ayrı dosyada (uninstall.php).
