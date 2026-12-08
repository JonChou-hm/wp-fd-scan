<?php
/**
 * ══ REST UÇLARININ GİRİŞ KORUMALARI — SEC-902 · SEC-907 (denetim 2026-08-31) ═════════
 *
 * NEDEN AYRI DOSYA: bu üç koruma ilk yazımda `class-rest-bridge.php` içine kondu ve
 * ARCH-002 boyut ratchet'i bunu HAKLI OLARAK REDDETTİ — o dosya 7.461 satırlık bir
 * "tanrı dosya"dır ve **küçültme planı altındadır** (hedef 6.900). Ratchet'in mesajı
 * kelimesi kelimesine şuydu: *"Yeni davranışı hedeflenen sınıfa/bileşene yazın."*
 * Tavanı yükseltmek ya da borcu ertelemek, kapıyı susturmak olurdu; ayırmak ise
 * doğru olan şeydi. Kapı burada tasarımı DÜZELTTİ, engellemedi.
 *
 * NE YAPAR — hepsi PHP modülünde (`client_agent/`) ZATEN VARDI, eklentiye getirildi:
 *   1. `restore_hmac_ok()`   — /direct-restore için zaman sınırlı (±600 sn), TEK
 *                              KULLANIMLIK imza. Süresiz statik sır tek başına yetmez.
 *   2. `zip_bomb_hatasi()`   — açma ÖNCESİ açılmış toplam boyut tavanı (20 GiB).
 *   3. `rate_ok()`           — hız sınırı; geri yükleme fail-closed, yedek fail-open.
 *
 * Karşılıkları: `client_agent/restore.php` → `ya_verify_token()` · `ya_zip_bomb_check()`
 * · `ya_rate_limit_check()`. İkiz sapması olursa `scripts/check-twin-parity.mjs` ölçer.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Yedekalma_Rest_Guard {

    /**
     * Sır TEK KAYNAKTAN okunur: `Yedekalma_Rest_Bridge::get_secret()`.
     *
     * ⚠ ENJEKSİYON DEĞİL, DOĞRUDAN ÇAĞRI — bilinçli. İlk yazımda köprünün bir geri
     *   çağrı geçirmesi tasarlanmıştı; o kurulum satırı bir gün unutulsa sır BOŞ okunur,
     *   HMAC hiçbir zaman eşleşmez ve kapı fail-closed olduğu için HER geri yükleme
     *   sessizce 403 olurdu. Yani "temiz bağımlılık" uğruna, unutulabilir bir adım
     *   üretim arızasına dönüşürdü. Doğrudan çağrının unutulacak adımı yoktur.
     */
    private static function get_secret() {
        if ( ! class_exists( 'Yedekalma_Rest_Bridge' ) ) { return ''; }
        return (string) Yedekalma_Rest_Bridge::get_secret();
    }

    /**
     * ══ SEC-902 (denetim 2026-08-31): /direct-restore İÇİN ZAMAN SINIRLI, TEK KULLANIMLIK HMAC ══
     *
     * NE YANLIŞTI: bu uç yalnızca `X-Yedekalma-Secret` ile korunuyordu — SÜRESİZ, DEĞİŞMEYEN
     * bir sır. Uç RCE-eşdeğeridir (dosya yazar + SQL içe aktarır), yani sırrın BİR KEZ
     * sızması (erişim logu, eski bir yedek kopyası, ayrılmış bir yönetici) KALICI tam erişim
     * demektir. Panelin DİĞER istemcisi bunu zaten reddediyordu:
     *     client_agent/restore.php  → "Yalnızca zaman-sınırlı HMAC token kabul edilir.
     *                                  Eski STATİK 64-bit token … reddedilir."
     * Aynı panelin iki istemcisinden yalnız biri korunuyordu; koruma yazılmamış değil,
     * İKİZE GÖTÜRÜLMEMİŞTİ.
     *
     * SÖZLEŞME (panel: `HmacTokenService::generateHmacToken($pull_secret, 'wp-direct-restore')`):
     *     X-Yedekalma-Auth: <salt(32 hex)>.<unix_ts>.<hmac_sha256(action|salt|ts, pull_secret)>
     * ÜÇ KOŞUL birden aranır:
     *   1. imza `hash_equals` ile eşleşmeli (pull_secret'i BİLMEDEN üretilemez),
     *   2. zaman damgası pencerede olmalı: GEÇMİŞTE en çok 600 sn, GELECEKTE en çok 60 sn
     *      (sızan başlık 10 dk sonra ölü; ileri saat sapmasına dar bir pay),
     *   3. salt DAHA ÖNCE KULLANILMAMIŞ olmalı (yakalanan başlık TEKRAR OYNATILAMAZ).
     *
     * FAIL-CLOSED: nonce defteri yazılamazsa (disk/kota) istek REDDEDİLİR. Aksi hâlde
     * tekrar-oynatma koruması sessizce kapanırdı — `client_agent`taki `ya_consume_nonce`
     * ile birebir aynı karar.
     *
     * ⚠ DAĞITIM SIRASI: panel bu başlığı ÖNCE göndermeye başlamalıdır (RestoreService,
     *   2026-08-31). Eski eklentiler bilinmeyen başlığı sessizce yok sayar, yani panel
     *   tarafı tek başına hiçbir şeyi kırmaz. Bu sürüm ise başlığı ZORUNLU kılar.
     */
    public static function restore_hmac_ok( $req ) {
        return self::hmac_ok( $req, 'wp-direct-restore' );
    }

    /**
     * ══ SEC-002 (denetim 2026-08-31, kapanis 2026-09-09): AYNI KORUMA TUM UCLARDA ══════
     *
     * NE YANLIŞTI: SEC-902 bu korumayı YALNIZ `/direct-restore` icin yazdi. Kardeslerine
     * tasinmadi — ozellikle `/direct-backup`, ki o uc sitenin TAM ARSIVINI uretip
     * govdeden gelen `ticket` URL'ine YUKLER. Yani `X-Yedekalma-Secret` (SURESIZ,
     * DEGISMEYEN bir sir) tek basina, musterinin tum sitesini saldirganin sectigi bir
     * adrese sizdirmaya yetiyordu. Sirrin BIR KEZ sizmasi (erisim logu, eski yedek
     * kopyasi, ayrilmis yonetici) KALICI tam erisim demekti.
     *
     * `$action` UCA OZGUDUR ve imzaya girer: yakalanan bir `/ping` basligi
     * `/direct-backup`ta KULLANILAMAZ. Ayni salt defteri paylasilir (tek kullanimlik).
     *
     * ⚠ FAIL-CLOSED: baslik yoksa, pencere disindaysa, imza tutmuyorsa ya da nonce
     *   defteri yazilamiyorsa REDDEDILIR. "Olcemedim" ile "gecerli" ayni sey degildir.
     *
     * 🔴 PANEL ONCE DAGITILMALI (WP-201 vakasi): panel bu basligi dokuz ucun hepsinde
     *   `PluginBridgeService::authBasliklariHam()` ile gonderir. Eklenti bu surumle
     *   ZORUNLU kilar. Ters sirada guncelleyen her musteride yedekleme/geri yukleme
     *   403 ile durur.
     *
     * @param WP_REST_Request $req
     * @param string          $action uca ozgu eylem dizesi (panel ile birebir ayni)
     * @return bool
     */
    /**
     * ══ WP-005 (denetim 2026-09-19): EN PAHALI SIRRI VEREN UC, EN AZ KORUNAN UCTU ══════
     *
     * `/provision` `pull_secret`i DONDURUR (tam DB dokumu + dosya okuma + geri yukleme
     * yetkisi) ve SEC-002'nin tek-kullanimlik, zaman sinirli, uca ozgu HMAC'ini tasimayan
     * TEK uctu — 10 kardesinde VAR. WP-514'un kendi kurali bunu yasakliyor:
     *     "en pahali sirri veren uc, en az korunan uc OLAMAZ."
     *
     * ISTISNANIN SEBEBI GERCEKTI: `hmac_ok()` `pull_secret` ile imzalar; bu uc ise tam da
     * o sirra HENUZ SAHIP OLMAYAN cagirana onu verir — tavuk-yumurta. AMA ikinci bir
     * paylasilan sir VAR ve bu uc zaten onunla yetkilendiriyor: hesabin API TOKEN'i.
     * Dogrulama `hmac_ok_anahtarli()` ile anahtardan ayrildi; ayni sozlesme burada da
     * kurulabiliyor.
     *
     * Baslik GELIYORSA gecerli olmak ZORUNDA (Bearer'a GERI DUSULMEZ); gelmiyorsa Bearer (eski panel).
     * SEC-1623 (2026-10-15): HMAC anahtari jetonun KENDISI — jeton sahibine karsi zorunluluk HICBIR
     * SEY kapatmaz (eski "saha >= 1.65.2 olunca ZORUNLU yap" kosulu yanlisti; sabit yalniz site
     * sahibinin secimi). Tek kazanc jetonun TELDE olmamasi: panel >= 1.68.3'e YALNIZ HMAC gonderir
     * (`PluginBridgeService::provisionAuthBasliklari`). Uc ayni istekte IKI KEZ sorulur
     * (permission_callback + govde, WP-514); tek kullanimlik nonce ikinci soruda 403 veriyordu
     * (1.65.3–1.68.2) → karar istek nesnesi basina BIR kez verilip hatirlanir.
     *
     * @param WP_REST_Request $req
     * @param string          $apiToken hesabin API token'i (panel ile ortak)
     * @return bool
     */
    public static function provision_yetkili( $req, $apiToken ) {
        $stored = (string) $apiToken;
        if ( $stored === '' ) { return false; }

        $baslik  = trim( (string) $req->get_header( 'x_yedekalma_auth' ) );
        $zorunlu = defined( 'YA_PROVISION_HMAC_ZORUNLU' ) && YA_PROVISION_HMAC_ZORUNLU;
        if ( $baslik !== '' || $zorunlu ) {
            static $provision_karar = [];
            $k = spl_object_id( $req ) . '|' . hash( 'sha256', $baslik . '|' . $stored );
            if ( ! isset( $provision_karar[ $k ] ) ) { $provision_karar[ $k ] = self::hmac_ok_anahtarli( $req, 'wp-provision', $stored ); }
            return $provision_karar[ $k ];
        }

        $tok = '';
        $hdr = (string) $req->get_header( 'authorization' );
        if ( $hdr !== '' && preg_match( '/Bearer\s+(.+)/i', $hdr, $m ) ) { $tok = trim( $m[1] ); }
        if ( $tok === '' ) { $tok = trim( (string) $req->get_header( 'x_yedekalma_token' ) ); }
        return $tok !== '' && hash_equals( $stored, $tok );
    }

    /**
     * WP-005 · OLCU 1 — HIZ SINIRI, FAIL-CLOSED.
     *
     * Sizmis bir API token bu ucu SINIRSIZ ve SESSIZ cagirabiliyordu. Mesru kullanim
     * seyrektir: panel yalniz `pull_secret` YOKken (ya da bir 401'den SONRA) provision
     * eder — gunde birkac kez. 6/dk + 30/saat bunun cok ustunde.
     *
     * FAIL-CLOSED bilincli ve `/dl`den FARKLI: `/dl` fail-OPEN cunku musterinin KENDI
     * yedegine erisimini engellememeli; burada verilen sey bir SIRDIR — sayamiyorsak
     * vermemek dogru yondur.
     */
    public static function provision_rate_ok() {
        return self::rate_ok( 'provision', 6, 30, true );
    }

    /**
     * WP-005 · OLCU 2 — OLAYI GORUNUR KIL.
     *
     * Panel kendi cagrisini `plugin.wp_pull_provisioned` ile denetim kutugune yaziyor.
     * YETKISIZ bir cagri panelin kutugunde GORUNMEZ — yani sirrin calinmasinin hicbir
     * izi yoktu. Site tarafindaki bu kayit "panelde yok ama sitede var" farkini
     * olculebilir yapar; bu deponun "kutuk != gercek => alarm yalan soyler" sinifinin
     * dogru yonu budur.
     */
    public static function provision_kaydet( $req ) {
        $kayit = get_option( 'yedekalma_provision_gecmis', [] );
        if ( ! is_array( $kayit ) ) { $kayit = []; }
        $ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? substr( (string) $_SERVER['REMOTE_ADDR'], 0, 45 ) : '';
        $hmac = trim( (string) $req->get_header( 'x_yedekalma_auth' ) ) !== '' ? 1 : 0;
        $kayit[] = [ 'ts' => time(), 'ip' => $ip, 'hmac' => $hmac ];
        if ( count( $kayit ) > 20 ) { $kayit = array_slice( $kayit, -20 ); }
        update_option( 'yedekalma_provision_gecmis', $kayit, false );
        error_log( '[yedekalma] WP-005: /provision pull_secret verdi (ip=' . ( $ip ?: '-' )
            . ', hmac=' . $hmac . ').' );
    }

    public static function hmac_ok( $req, $action ) {
        return self::hmac_ok_anahtarli( $req, $action, self::get_secret() );
    }

    /**
     * WP-005 (denetim 2026-09-19): AYNI SOZLESME, FARKLI ANAHTAR.
     *
     * `/provision` SEC-002 HMAC'ini tasiyamayan TEK uctu ve sebebi gercekti: bu uc
     * `pull_secret`i VERIR, yani cagiran henuz o sirra SAHIP DEGILDIR — `hmac_ok()`
     * onunla imzalamayi bekledigi icin tavuk-yumurta. Ama panelin elinde BASKA bir
     * paylasilan sir VAR: hesabin API TOKEN'i (`/provision` zaten onunla yetkilendiriyor).
     *
     * Bu yuzden dogrulama ANAHTARDAN ayrildi. Kripto TEK yerde kaldi — ayri bir kopya
     * yazmak "ikiz motor" sinifi uretirdi ve iki motor zamanla ayrisirdi (bu depoda
     * `hmac_ok` penceresi tam da boyle ayrismisti, SEC-310).
     *
     * Nonce defteri PAYLASILIR: `$action` imzaya girdigi icin bir uctan yakalanan
     * baslik digerinde KULLANILAMAZ, ama ayni salt iki kez TUKETILEMEZ.
     *
     * @param WP_REST_Request $req
     * @param string          $action  uca ozgu eylem dizesi (panel ile birebir ayni)
     * @param string          $anahtar HMAC anahtari (pull_secret ya da API token)
     * @return bool
     */
    public static function hmac_ok_anahtarli( $req, $action, $anahtar ) {
        $raw = trim( (string) $req->get_header( 'x_yedekalma_auth' ) );
        if ( $raw === '' ) { return false; }
        $parts = explode( '.', $raw );
        if ( count( $parts ) !== 3 ) { return false; }
        list( $salt, $ts, $sig ) = $parts;
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $salt ) || ! ctype_digit( (string) $ts ) ) { return false; }
        // SEC-310 (denetim 2026-09-02): PENCERE ASIMETRIK — modul ikiziyle AYNI kural
        // (`client_agent/ya_auth.php`: `if ($diff < -60 || $diff > 600)`). Eski `abs()`
        // bicimi 600 sn GELECEK damgali bir jetonu da kabul ediyordu; ayni imzalayicinin
        // iki dogrulayicisi ayni sozlesmeyi farkli okursa, biri icin yazilan olcum
        // digerinin penceresini GOREMEZ. Nonce defterinin 700 sn'lik budama esigi bu
        // pencereyi hala kapsiyor (en erken damga now-600, en gec now+60).
        $__fark = time() - (int) $ts;
        if ( $__fark < -60 || $__fark > 600 ) { return false; }
        $stored = (string) $anahtar;
        if ( $stored === '' ) { return false; }
        $beklenen = hash_hmac( 'sha256', $action . '|' . $salt . '|' . $ts, $stored );
        if ( ! hash_equals( $beklenen, (string) $sig ) ) { return false; }
        return self::restore_nonce_consume( $salt, (int) $ts );
    }

    /**
     * Salt'ı TEK KULLANIMLIK yapar. Pencere 600 sn olduğu için defter 700 sn'den eski
     * kayıtları atar — sınırsız büyümez. Atomik dosya kilidi yerine WP option + kilit
     * kullanılır: paylaşımlı barındırmada `flock` desteği güvenilmez, `update_option`
     * ise tek satırlık bir DB yazımıdır.
     *
     * FAIL-CLOSED: yazamazsak `false` döneriz (istek reddedilir).
     */
    public static function restore_nonce_consume( $salt, $ts ) {
        // ═══ SEC-716 (denetim 2026-09-03): DEFTER ARTIK ATOMİK ═══════════════════════
        //
        // NE YANLIŞTI: defter TEK bir `wp_options` satırıydı ve tüketim şöyleydi —
        //   1. `get_option()` ile diziyi OKU
        //   2. `isset($defter[$salt])` ile bak
        //   3. `update_option()` ile geri YAZ
        // Üç adımın arasında kilit YOKTU. Aynı yakalanmış `X-Yedekalma-Signature`
        // başlığıyla gönderilen İKİ eşzamanlı istek 1. adımı da 2. adımı da AYNI
        // (nonce'suz) defterle geçer; ikisi de `true` döner. Tekrar oynatma korumasının
        // TEK işi buydu.
        //
        // NEDEN PAHALI: bu defterin koruduğu uç `/direct-restore` — yani müşterinin
        // sitesini arşivden ÜZERİNE YAZAN uç. Tekrar oynatma orada RCE-eşdeğeridir.
        //
        // ÖLÇÜLDÜ: depodaki 8 nonce/tek-kullanım defterinin 7'si ZATEN atomikti —
        // `client_agent` dördü `flock(LOCK_EX)`, `storage_receiver` `flock`, panel
        // veritabanında `UNIQUE` kısıt. Yalnız bu WP ikizi kilitsizdi: tekil düzeltme,
        // sınıfsal hata.
        //
        // ÇÖZÜM: `add_option()` INSERT ŞEKİLLİDİR. `wp_options.option_name` üzerinde
        // MySQL `UNIQUE` indeksi vardır; kayıt zaten varsa INSERT düşer ve `add_option`
        // `false` döner. Yani "bak" ile "yaz" TEK bir atomik veritabanı işlemine iner.
        // Her nonce KENDİ satırında durur; artık okuma-değiştirme-yazma yoktur.
        $ad  = self::nonce_option_adi( $salt );
        $now = time();

        // Geriye uyum: 1.64.0 ve öncesi TEK dizi satırı kullanıyordu. Yükseltme anında
        // pencerede (700 sn) duran nonce'lar oradadır; okumazsak o kısa aralıkta tekrar
        // oynatma MÜMKÜN olurdu.
        $eski = get_option( 'yedekalma_restore_nonces', [] );
        if ( is_array( $eski ) && isset( $eski[ $salt ] ) ) { return false; }

        // `autoload=no`: defter her istekte belleğe alınmasın.
        if ( add_option( $ad, (int) $ts, '', false ) ) {
            self::nonce_defteri_buda( $now );
            return true;
        }

        // `add_option` false döndü. İKİ sebebi olabilir ve ikisi de REDDİ gerektirir:
        //   · kayıt ZATEN VAR      → tekrar oynatma
        //   · yazamadık (DB hatası) → FAIL-CLOSED (defter tutamıyorsak koruma yok demektir)
        // Ayırt etmeye gerek yok; ama teşhis için ayrımı kütüğe yazıyoruz.
        if ( get_option( $ad, null ) === null ) {
            error_log( '[yedekalma] SEC-716: nonce defterine YAZILAMADI (fail-closed reddedildi).' );
        }
        return false;
    }

    /**
     * SEC-716 — nonce satırının adı. `option_name` sütunu 191 karakter; `$salt` uzunluğu
     * çağıranın denetiminde OLMADIĞI için sabit uzunluklu bir özet kullanılır. Özet
     * ÇARPIŞMASI iki farklı nonce'u aynı sayardı (meşru bir isteği reddederdi, açık
     * üretmezdi) — yine de sha256 seçildi, md5 değil.
     */
    private static function nonce_option_adi( $salt ) {
        return 'ya_rn_' . hash( 'sha256', (string) $salt );
    }

    /**
     * SEC-716 — süresi geçmiş nonce satırlarını budar.
     *
     * Eski tek-satırlı defter kendini her yazımda buduyordu; satır başına bir kayıt
     * modelinde bu iş açıkça yapılmalı, yoksa `wp_options` sınırsız büyür (WP-402
     * sınıfı: "temizleyicisi olmayan büyüyen tablo").
     *
     * OLASILIKSAL: her çağrıda değil, ~20 çağrıda bir. Geri yükleme nadir bir işlemdir;
     * her istekte `DELETE` koşturmak, korumanın kendisinden pahalı olurdu.
     * Pencere 700 sn (imza penceresiyle aynı) — ondan eskisi zaten reddedilir.
     */
    private static function nonce_defteri_buda( $now ) {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) { return; }
        if ( wp_rand( 1, 20 ) !== 1 ) { return; }
        $sinir = (int) $now - 700;
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
            $wpdb->esc_like( 'ya_rn_' ) . '%',
            $sinir
        ) );
        // Eski TEK SATIRLI defter de bir kez temizlensin (yükseltme artığı).
        $tek = get_option( 'yedekalma_restore_nonces', null );
        if ( is_array( $tek ) ) {
            $kalan = [];
            foreach ( $tek as $k => $t ) { if ( ( (int) $now - (int) $t ) < 700 ) { $kalan[ $k ] = (int) $t; } }
            if ( empty( $kalan ) ) { delete_option( 'yedekalma_restore_nonces' ); }
            else { update_option( 'yedekalma_restore_nonces', $kalan, false ); }
        }
    }

    /**
     * ══ SEC-907 (denetim 2026-08-31): ZIP-BOMB TAVANI — MODÜL İKİZİNDEN GETİRİLDİ ══════
     *
     * NE YANLIŞTI: `client_agent/restore.php` DENETİM P2-35'ten beri açma ÖNCESİ toplam
     * açılmış boyutu ölçüyor (`ya_zip_bomb_check`, varsayılan 20 GiB). WP eklentisi —
     * AYNI panelin AYNI işi yapan ikinci istemcisi — hiç ölçmüyordu. Yani arşivi üretebilen
     * taraf ya da ele geçirilmiş bir depolama hedefi, küçük bir dosyayla WordPress
     * müşterisinin diskini doldurabiliyordu; modül müşterisini ise doldurmuyordu.
     *
     * Ölçüm YALNIZ METADATA okur (`statIndex`) — hiçbir şey diske yazılmaz, ucuzdur.
     * Tavan `yedekalma_max_uncompressed_bytes` filtresiyle büyük müşteriler için
     * yükseltilebilir (modüldeki `ya_max_uncompressed_bytes` config anahtarının karşılığı).
     */
    public static function max_uncompressed_bytes() {
        $v = (int) apply_filters( 'yedekalma_max_uncompressed_bytes', 21474836480 ); // 20 GiB
        return $v > 0 ? $v : 21474836480;
    }

    public static function zip_bomb_hatasi( $zip ) {
        $tavan  = self::max_uncompressed_bytes();
        $toplam = 0;
        $n      = (int) $zip->numFiles;
        for ( $i = 0; $i < $n; $i++ ) {
            $ent = $zip->statIndex( $i );
            if ( ! is_array( $ent ) ) { continue; }
            $toplam += (int) ( isset( $ent['size'] ) ? $ent['size'] : 0 );
            if ( $toplam > $tavan ) {
                return 'Arsivin acilmis boyutu guvenlik tavanini asiyor ('
                     . round( $toplam / 1073741824, 1 ) . ' GB+ > '
                     . round( $tavan / 1073741824, 1 ) . ' GB). Geri yukleme durduruldu; '
                     . 'disk dolmasini onlemek icin tavan asildiginda islem yapilmaz.';
            }
        }
        return '';
    }

    /**
     * ══ SEC-907: HIZ SINIRI — MODÜL İKİZİNDEN GETİRİLDİ ═════════════════════════════════
     *
     * Modül iki ayrı kova tutar (`client_agent/restore.php:183`): geri yükleme 5/dk · 60/saat,
     * yedek tetikleme 60/dk. Eklentide HİÇBİRİ yoktu — panelin iki istemcisinden yalnız biri
     * kaba kuvvete ve tetik seline karşı korunuyordu. Bu deponun kayıtlı vakası:
     * "tetik seli siteyi kilitledi" (aynı sitede paralel tetikler barındırmayı düşürdü).
     *
     * Kova WP option'da tutulur (`autoload=no`): paylaşımlı barındırmada `flock` desteği
     * güvenilmez, `update_option` ise tek satırlık bir DB yazımıdır ve WP'nin kendi
     * kilitleme/önbellek katmanından geçer.
     *
     * ⚠ FAIL YÖNÜ KOVAYA GÖRE DEĞİŞİR — bilinçli, modülle aynı:
     *   · geri yükleme → FAIL-CLOSED (sayacı okuyamıyorsak reddet; yüksek yetkili uç),
     *   · yedek        → FAIL-OPEN  (sayaç bozuksa yedek DURMAZ; bu depoda yazılı öncelik:
     *                    "yedeklemeyi durdurmamak, log/limit hijyeninden önce gelir").
     */
    /**
     * WP-004 (2026-09-19): KIMLIKSIZ `/dl` UCUNUN HIZ SINIRI.
     *
     * `/dl` `permission_callback => '__return_true'` ile kayitli ve TAM site+DB arsivi
     * veriyor. Eklentide toplam IKI `rate_ok` cagrisi vardi ve `/dl` ikisinden biri
     * DEGILDI. Ikizde VAR: `client_agent/download.php` -> `ya_dl_rate_limit()` -> 429; o dosyanin SEC-017
     * gerekce blogu eklentinin kardes uclarini ADIYLA sayiyor ("Modulun diger TUM
     * kimliksiz uclari hiz siniri tasiyor") — koruma yazilmamis degil, GOTURULMEMISTI.
     *
     * Jeton 32-hex, kaba kuvvete kapali; tehdit SIZMIS TEK jetondur:
     *   · tam arsiv SINIRSIZ kez cekilebiliyordu (paylasimli hostingde IO/bant tukenmesi),
     *   · <=2 GiB arsivde `md5_file()` -> indirmenin USTUNE ikinci bir tam okuma, her istekte,
     *   · suresi dolmus jetonla her istek `update_option('yedekalma_dl_tokens')` yaziyordu
     *     = kimliksiz, tekrarlanabilir DB yazma primitifi.
     *
     * FAIL-OPEN bilincli: bu bir INDIRME ucudur. Sayac okunamazsa musterinin kendi
     * yedegine erisimi engellenmemeli; `/direct-restore` fail-CLOSED kalir (yikici islem).
     */
    /**
     * ══ SEC-267 (denetim 2026-09-25): KOVA ARTIK JETON BAŞINA — KÜRESEL DEĞİL ═══════════
     *
     * `rate_ok('dl', …)` SİTE GENELİNDE TEK bir anahtar kullanıyordu
     * (`yedekalma_rate_dl`). Uç `permission_callback => '__return_true'` ile kimliksizdir,
     * dolayısıyla site adresini bilen HERKES `?token=<herhangi 32 hex>` ile dakikada 30
     * istek atıp ortak kovayı doldurabiliyordu. Sonuç:
     *   · MEŞRU capability-URL indirmeleri ve panelin o siteye yaptığı HER çekme/yoklama
     *     60 dakika boyunca 429 alır — yani bir yabancı, müşterinin yedek erişimini
     *     kapatabilir (`agent_link` hedefinde bu, panelde `missing` demektir);
     *   · her istek bir `update_option` yazar → KİMLİKSİZ, tekrarlanabilir DB yazma
     *     primitifi.
     * İkizi ZATEN düzeltilmişti: `client_agent/download.php:151-160` bu olguyu kendi
     * kelimeleriyle kaydediyor ve kovayı JETON BAŞINA anahtarlıyor (`substr(hash(...),0,16)`);
     * `storage_receiver` kimliksiz kovasını IP başına anahtarlıyor. Yalnız WP açıktı.
     *
     * İkinci yarısı çağrı yerindedir (`ep_public_download`): kova artık jetonun VARLIĞI
     * doğrulandıktan SONRA yakılır — var olmayan bir jeton hiçbir şey tüketemez ve hiçbir
     * şey YAZDIRAMAZ. (Modül ikizindeki sıranın aynısı.)
     *
     * @param string $anahtar Kovayı ayıran değer (indirme jetonu). Boşsa ortak kovaya düşer.
     */
    public static function dl_rate_ok( $anahtar = '' ) {
        return self::rate_ok_kovali( 'dl', $anahtar, 30, 300, false );
    }

    /**
     * SEC-267: ÇOK KOVALI hız sınırı — TEK `option` satırında bir kova HARİTASI tutar.
     *
     * `rate_ok()`in kova başına AYRI bir `option` açan bir sürümü OLMAZDI: her indirme
     * jetonu kalıcı bir satır bırakır ve `wp_options` sınırsız şişerdi. Bunun yerine desen
     * modül ikizinden alındı (`client_agent/download.php`): tek durum kaydı, içinde
     * `{ "<kova>": [ts, …] }`, bir saatten eski damgalar ve boşalan kovalar budanır, kova
     * sayısı tavanlanır. Böylece büyüme SINIRLIDIR.
     *
     * @param string $grup      option adının sabit parçası (ör. 'dl')
     * @param string $anahtar   kovayı ayıran ham değer (hash'lenir; ham değer YAZILMAZ)
     * @param bool   $failClosed ölçüm yapılamazsa reddedilsin mi
     */
    public static function rate_ok_kovali( $grup, $anahtar, $perMin, $perHour, $failClosed ) {
        $opt  = 'yedekalma_rate_' . preg_replace( '/[^a-z0-9_]/', '', (string) $grup ) . '_b';
        // Ham jeton DEĞİL özeti yazılır: `wp_options` yedeklere ve dökümlere girer.
        $kova = ( (string) $anahtar === '' ) ? 'genel' : substr( hash( 'sha256', (string) $anahtar ), 0, 16 );
        $now  = time();
        $maxKova = 200;

        $ham = get_option( $opt, null );
        if ( $ham === null ) { $ham = []; }
        if ( ! is_array( $ham ) ) { return ! $failClosed; }   // bozuk durum (rate_ok ile aynı karar)

        foreach ( $ham as $k => $ts ) {
            if ( ! is_array( $ts ) ) { unset( $ham[ $k ] ); continue; }
            $ts = array_values( array_filter( array_map( 'intval', $ts ),
                function ( $t ) use ( $now ) { return ( $now - $t ) < 3600; } ) );
            if ( ! $ts ) { unset( $ham[ $k ] ); } else { $ham[ $k ] = $ts; }
        }

        $gecmis = isset( $ham[ $kova ] ) ? $ham[ $kova ] : [];
        $sonDk  = 0;
        foreach ( $gecmis as $t ) { if ( ( $now - $t ) < 60 ) { $sonDk++; } }
        if ( $sonDk >= $perMin || count( $gecmis ) >= $perHour ) { return false; }
        $gecmis[]     = $now;
        $ham[ $kova ] = $gecmis;

        // TAVAN: en son görülen damgaya göre sırala, yalnız en taze $maxKova kovayı tut.
        if ( count( $ham ) > $maxKova ) {
            uasort( $ham, function ( $a, $b ) {
                $sa = is_array( $a ) && $a ? (int) $a[ count( $a ) - 1 ] : 0;
                $sb = is_array( $b ) && $b ? (int) $b[ count( $b ) - 1 ] : 0;
                if ( $sa === $sb ) { return 0; }
                return ( $sa < $sb ) ? -1 : 1;
            } );
            $ham = array_slice( $ham, - $maxKova, null, true );
        }

        $yazildi = update_option( $opt, $ham, false );
        if ( ! $yazildi ) {
            // `rate_ok` ile AYNI desen: "yazamadım" ile "değer zaten aynı" ayrımı.
            $k = get_option( $opt, null );
            if ( ! is_array( $k ) || ! isset( $k[ $kova ] ) || count( $k[ $kova ] ) !== count( $gecmis ) ) {
                return ! $failClosed;
            }
        }
        return true;
    }

    public static function rate_ok( $kova, $perMin, $perHour, $failClosed ) {
        $anahtar = 'yedekalma_rate_' . preg_replace( '/[^a-z0-9_]/', '', (string) $kova );
        $now     = time();
        $gecmis  = get_option( $anahtar, null );
        if ( $gecmis === null ) { $gecmis = []; }
        if ( ! is_array( $gecmis ) ) { return ! $failClosed; }   // bozuk durum
        $gecmis = array_values( array_filter( array_map( 'intval', $gecmis ),
            function ( $t ) use ( $now ) { return ( $now - $t ) < 3600; } ) );
        $sonDk = 0;
        foreach ( $gecmis as $t ) { if ( ( $now - $t ) < 60 ) { $sonDk++; } }
        if ( $sonDk >= $perMin || count( $gecmis ) >= $perHour ) { return false; }
        $gecmis[] = $now;
        $yazildi = update_option( $anahtar, $gecmis, false );
        if ( ! $yazildi ) {
            // "yazamadım" ile "değer aynı" ayrımı: okuyarak doğrula (restore_nonce_consume
            // ile aynı desen — update_option değişiklik yoksa da false döner).
            $k = get_option( $anahtar, null );
            if ( ! is_array( $k ) || count( $k ) !== count( $gecmis ) ) { return ! $failClosed; }
        }
        return true;
    }
    /**
     * ══ RST-901 (denetim 2026-08-31): ŞEMA NESNESİ İFADESİ Mİ? ═══════════════════════
     *
     * `client_agent/restore.php` içindeki `ya_ddl_nesne_ifadesi_mi()` ile BİREBİR AYNI
     * desen — iki içe aktarıcı aynı kararı vermek zorundadır.
     *
     * NE YANLIŞTI: içe aktarıcı İLK hatada `break` ediyordu. Dump'ın SONUNDA, tüm tablo ve
     * satırlardan SONRA şema nesneleri gelir (VIEW · TRIGGER · ROUTINE · EVENT) ve sıra
     * `DROP VIEW IF EXISTS x;` + `CREATE VIEW x …;` biçimindedir. `CREATE` düşerse:
     *   1. `DROP` ZATEN ÇALIŞMIŞTIR → müşterinin VAR OLAN view'ı SİLİNİR, yenisi kurulmaz;
     *   2. sonraki bütün nesneler hiç uygulanmaz;
     *   3. tablolar ve TÜM VERİ yüklenmiş olsa bile geri yükleme "HATA" raporlanır.
     * Yani en zararsız kısmın başarısızlığı, en değerli kısmı "başarısız" gösteriyordu.
     *
     * `DEFINER` sökümü (CORE-603) çoğu vakayı kapatır ama hepsini değil: hedef sunucuda
     * olmayan bir fonksiyona referans veren VIEW, farklı SQL moduna takılan bir ROUTINE,
     * `event_scheduler` kapalı sunucuda EVENT hâlâ düşer.
     *
     * VERİ ifadeleri (`CREATE TABLE`, `INSERT`, `ALTER TABLE`, `DROP TABLE`) ESKİSİ GİBİ
     * ÖLÜMCÜLDÜR — orada devam etmek sessizce eksik veri demek olurdu.
     */
    public static function ddl_nesne_ifadesi_mi( $sql ) {
        $s = ltrim( (string) $sql );
        return (bool) preg_match(
            '/^(?:DROP|CREATE|ALTER)\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?'
            . '(?:SQL\s+SECURITY\s+\w+\s+)?(?:VIEW|TRIGGER|PROCEDURE|FUNCTION|EVENT)\b/i',
            $s
        );
    }

    /** Uyarı satırı için ifadenin ilk 120 karakteri (yalnız DDL başlığı; veri taşımaz). */
    public static function ddl_ozet( $sql ) {
        $s = trim( preg_replace( '/\s+/', ' ', (string) $sql ) );
        return strlen( $s ) > 120 ? substr( $s, 0, 120 ) . '...' : $s;
    }

    /**
     * RST-201 (denetim 2026-09-02): geri yüklemede VERİTABANI SEÇİMİ kapısı.
     *
     * `client_agent/restore.php::ya_restore_single_db_selected()` ile BİREBİR semantik.
     * Eklenti tek bir DB'ye (`DB_NAME`) yazar, seçim listesi ise ARŞİVDEKİ eski adları
     * taşır → eşleşme iki yönde aranır: (a) `DB_NAME` doğrudan seçili, (b) `db_map`teki
     * "eski → DB_NAME" eşlemesinin ESKİ adı seçili.
     *
     * ⚠ Liste BOŞSA geri yükle. "Boş liste = hiçbiri" YORUMU BURAYA UYGULANMAZ: panel bu
     *   alanı hiç göndermemiş olabilir (eski sürüm) ve o durumda hiçbir şey geri yüklememek
     *   kullanıcının istediğinin tam tersi olurdu. "0 seçim" ucu zaten istemcide (UI-951)
     *   ve controller'da kapatılmış.
     *
     * ⚠ NEDEN BU DOSYADA: `class-rest-bridge.php` küçültme planı altındadır (ARCH-010,
     *   hedef 6.900) ve bu dosyanın başlığındaki kural açıktır — *"Yeni davranışı hedeflenen
     *   sınıfa/bileşene yazın"*. Tavanı yükseltmek ya da borcu ertelemek kapıyı susturmak
     *   olurdu; ayırmak doğru olandır. Kapı burada tasarımı yine DÜZELTTİ.
     */
    public static function db_secildi_mi( $dbNames, $dbMap, $dbScope = '' ) {
        // RST-003 IKIZI: bos liste TELDE iki anlama geliyordu — "hepsi" (panel alani hic
        // gondermedi) ve "hicbiri" (kullanici hic DB isaretlemedi). Ikincisi MUSTERININ
        // CANLI veritabanini eziyordu, uc `ok=true` donuyordu. `db_scope='list'` niyeti
        // acikca soyler; alan YOKSA eski davranis korunur (eski panel kirilmaz).
        if ( ! is_array( $dbNames ) || empty( $dbNames ) ) {
            return strtolower( trim( (string) $dbScope ) ) !== 'list';    // secim yok → hepsi
        }
        // RST-3910 son tur — modül `ya_restore_single_db_selected` ikizi: HAM ad birebir. Kendi adın farklı
        // yazımı seçimdeyse bu İKİ varyanttır → seçilmedi (`Shop` seçimi kök `shop` dökümünü YAZMAZ).
        $own = trim( (string) ( defined( 'DB_NAME' ) ? DB_NAME : '' ) );
        if ( $own === '' ) return true;                                   // hedef bilinmiyor → daraltma yapma
        $sec = [];
        foreach ( $dbNames as $ad ) { $sec[ trim( (string) $ad ) ] = true; }
        if ( isset( $sec[ $own ] ) ) return true;
        foreach ( (array) $dbMap as $eski => $yeni ) {
            if ( trim( (string) $yeni ) === $own && isset( $sec[ trim( (string) $eski ) ] ) ) { return true; }
        }
        return false;
    }

    /**
     * WP-403 (denetim 2026-09-02): geri yukleme SQL'i uygulandiktan sonra eklentinin KENDI
     * ayarlarini geri yaz (WP option onbellegini atlayarak).
     *
     * ⚠ CAGIRAN KAPIYI TASIR. Bu dongu eskiden `ep_direct_restore` icinde KOSULSUZDU: mod
     * `files` ve `components{db:false}` iken bile ~18 `yedekalma_*` satiri siliniyor ve
     * `autoload='no'` ile yeniden yaziliyordu — yani "veritabanina dokunma" denen bir
     * kosuda veritabanina yaziliyordu. Kapi artik cagirandadir (`$__dbAcik`) ve bu metot
     * yalniz o kapidan gecildiginde cagrilir.
     */
    /**
     * ══ WP-002 (denetim 2026-09-19): AUTOLOAD'LI OPTION SİLİNİYOR VE GERİ YAZILAMIYORDU ══
     *
     * Eski gövde `wp_cache_delete($anahtar,'options')` + `$wpdb->delete` + `add_option()`
     * yapıyor ve **dönüşü okumuyordu**. Üç adımın ortasındaki varsayım yanlıştı:
     *
     *   `wp_cache_delete($anahtar,'options')` YALNIZ kendi anahtarının önbelleğini siler;
     *   **`alloptions` kovasına DOKUNMAZ.** WP çekirdeğinde `add_option()` eklemeden önce
     *   `get_option()`a bakar ve `get_option()` ÖNCE `wp_load_alloptions()`a bakar
     *   (`wp-includes/option.php`). `alloptions` istek başlangıcında doldurulmuştur ve
     *   geri yükleme SQL'i uygulandıktan sonra hâlâ ESKİ değerleri taşır.
     *
     * Sonuç — **autoload'lı** her option için: satır `$wpdb->delete` ile SİLİNİR,
     * `add_option()` "zaten var" sanıp `false` döner, satır GERİ YAZILMAZ ve dönüş
     * kontrol edilmediği için kimse fark etmez. `wp_cache_flush()` bu döngüden SONRA
     * çağrılıyordu (`ep_direct_restore()` sonunda) — yani çok geç.
     *
     * Ölçülen kurbanlar (üçü de üçüncü argümansız `update_option` ile doğar → autoload):
     *   `yedekalma_scan_threats` (zararlı-yazılım tarama defteri)
     *   `yedekalma_language`     (dil tercihi)
     *   `yedekalma_settings`     (ilk yaratılışta autoload; içinde api_token, pull_secret,
     *                             enc_passphrase, server_url ve hariç-tutma listesi var →
     *                             kaybı siteyi panelden SESSİZCE koparır)
     *
     * ⚠ ASIL ZARAR TEKİL DEĞİL SINIFSAL: `WP-901` korunacaklar listesini tam da "ileride
     *   eklenen bir option VARSAYILAN OLARAK korunsun" diye önekten TÜRETMİŞTİ. Türetme
     *   çalışıyor — ama geri yazma mekanizması autoload'lı her option için sessiz noop
     *   olduğundan, o fail-safe tasarım bugün eklenecek bir option için FAIL-DESTRUCTIVE.
     *
     * DÜZELTME: (a) döngüden ÖNCE `alloptions` kovası düşürülür, (b) `add_option()` dönüşü
     * OKUNUR ve `false` ise `update_option(..., false)` ile ikinci deneme yapılır,
     * (c) yine olmazsa başarısızlık SAYILIR ve çağırana döndürülür — bu depoda
     * "üretilip okunmayan ölçüm" dört kez yaşanmış bir sınıftır.
     *
     * @return array{yazilan:int, basarisiz:list<string>}
     */
    public static function korunan_optionlari_geri_yaz( $korunanlar ) {
        global $wpdb;
        $yazilan   = 0;
        $basarisiz = [];

        // (a) `alloptions` kovası: `add_option()`in okuduğu ÖNBELLEK burasıdır.
        wp_cache_delete( 'alloptions', 'options' );

        foreach ( (array) $korunanlar as $anahtar => $deger ) {
            wp_cache_delete( $anahtar, 'options' );
            $wpdb->delete( $wpdb->options, [ 'option_name' => $anahtar ] );
            wp_cache_delete( 'alloptions', 'options' );   // silme sonrası da tazele

            // (b) dönüş OKUNUR. `false` = "zaten var" sanıldı ya da yazılamadı.
            $ok = add_option( $anahtar, $deger, '', 'no' );
            if ( ! $ok ) {
                wp_cache_delete( $anahtar, 'options' );
                wp_cache_delete( 'alloptions', 'options' );
                $ok = update_option( $anahtar, $deger, false );
            }
            if ( $ok ) { $yazilan++; } else { $basarisiz[] = (string) $anahtar; }
            wp_cache_delete( $anahtar, 'options' );
        }
        wp_cache_delete( 'alloptions', 'options' );

        // (c) Sessiz kalma: başarısızlık çağırana DÖNER (ve loglanır).
        if ( $basarisiz && function_exists( 'error_log' ) ) {
            error_log( '[Yedekalma][WP-002] korunan option GERI YAZILAMADI: ' . implode( ', ', $basarisiz ) );
        }
        return [ 'yazilan' => $yazilan, 'basarisiz' => $basarisiz ];
    }

    // RST-302 arsiv_db_secildi_mi / arsiv_db_hedefi: RST-3910 ile Yedekalma_Db_Extra'ya tasindi (tek cagirani orada).

    /**
     * ══ WP-405 + WP-406 (denetim 2026-09-02): "BU DOSYAYA DOKUNMA" — IKI KATMAN ══════════
     *
     * ESKI HALI: karsilastirma `in_array( $relLower, ['wp-config.php','.htaccess','.user.ini'] )`
     * yani site kokune goreli TAM YOL uzerindeydi. Yalniz KOKTEKI uc dosya korunuyordu.
     * Iki olculmus bosluk:
     *
     *  · WP-406 — `wp-content/uploads/YedekAlmaBackup-wp-<hex>/.htaccess` (yedek klasorunun
     *    `Require all denied` dosyasi) ve `wp-content/.htaccess` eslesmiyordu. Disaridan ice
     *    aktarilan bir tam-site arsivi (UpdraftPlus/AIO) bu yollari tasir; geri yukleme deny-all
     *    dosyasini arsiv icerigiyle degistirince o agactaki TUM arsivler ve duz `.sql.gz`
     *    dokumleri dogrudan URL ile indirilebilir hale gelir. Ustelik `yedekalma_harden_backup_dir()`
     *    yalniz `! file_exists()` iken yaziyor, yani ezilen dosya KENDILIGINDEN GERI GELMEZ.
     *
     *  · WP-405 — sifreleme anahtari dizini (`.yedekalma/fbk.php`) hic korunmuyordu. WP-903 onu
     *    arsive GIRMEKTEN koruyor ama karar geri yukleme tarafina TASINMAMISTI. Eski (2026-08-22
     *    oncesi) arsivler bu dizini ICERIR; geri yuklendiginde ESKI anahtar geri gelir,
     *    `wp_options`taki GUNCEL sifreli degerler yerinde kalir -> sir cozulemez -> `authed()`
     *    daima reddeder -> panelin bu siteye attigi HER istek 403 ve domain sessizce yedeksiz
     *    kalir (fail-closed ama gorunmez).
     *
     * ARTIK IKI KATMAN:
     *   1. kokteki uc dosya (eski davranis, aynen — `restore_config` ile gevsetilebilir),
     *   2. yedek koku (`ya_local_backup_roots`) ve anahtar dizini (`ya_key_dir_real`) altindaki
     *      HER yol, HER DERINLIKTE ve acik onaya BAKILMAKSIZIN.
     * 2. katman bilerek dosya adiyla sinirlanmadi: deny-all `.htaccess` kadar `index.php`,
     *    `index.html` ve o agactaki mevcut ARSIVLER de arsivden ezilmemeli.
     *
     * FIX-915 kurali: bu ayni karar HEM yazma HEM silme dongusunde uygulanir — "uzerine
     * yazmayi engelleyip SILMEYI engellememek, korumayi etkisiz kilmaktan daha kotudur."
     *
     * @param string $rel           Site kokune goreli yol (onekleri soyulmus hali).
     * @param string $root          `realpath(ABSPATH)`.
     * @param bool   $restoreConfig Kullanicinin ACIK onayi (yalniz 1. katmani gevsetir).
     * @return bool true = DOKUNMA
     */
    /**
     * RST-256 (a): koruma yalnız HEDEFTE dosya VARSA anlamlıdır.
     *
     * "Canlı yapılandırmanın üzerine yazma" bir EZME önlemidir; yazılacak bir şeyin
     * üzerine yazmıyorsak koruyacak bir şey de yoktur. Kök çözümlenemiyorsa ESKİ (koruyucu)
     * davranış. RST-2220: bu koşunun önceki katmanda YAZDIĞI dosya canlı SAYILMAZ (yardımcıda).
     * @return bool true = hedefte dosya VAR (koruma uygulanmalı)
     */
    private static function ya_hedefte_var_mi( $root, $rel ) {
        $kok = rtrim( str_replace( '\\', '/', (string) $root ), '/' );
        if ( $kok === '' ) { return true; }
        $yol = $kok . '/' . ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
        return class_exists( 'Yedekalma_Geri_Yukleme_Yardimci' ) ? Yedekalma_Geri_Yukleme_Yardimci::hedefte_canli_var_mi( $yol ) : (bool) @file_exists( $yol );
    }

    /**
     * RST-256 (c): JENERİK yapılandırma adı GERÇEKTEN yapılandırma konumunda mı?
     *
     * `settings.php` · `db.php` · `config.php` · `database.php` gibi adlar üçüncü-taraf kod
     * ağaçlarında SIRADAN KAYNAK DOSYA adlarıdır. Ölçülmüş iki örnek:
     *   • `wp-content/plugins/yedekalma/admin/views/settings.php` → ÜRÜNÜN KENDİ ayar ekranı
     *   • `wp-content/db.php`                                    → WP çekirdek drop-in'i
     * Bunları "koru" diye atlamak, geri yüklenen sitede kırık ekran/eksik drop-in bırakır.
     *
     * İki ölçüt: (1) en fazla `<a>/<b>/<dosya>` derinliği — gerçek çerçeve yapılandırmaları
     * (Drupal `sites/default/settings.php`, Magento `app/etc/env.php`, Symfony
     * `app/config/parameters.yml`, CodeIgniter `app/Config/Database.php`) bu sınırın İÇİNDE
     * kalır; (2) ilk segment üçüncü-taraf/varlık ağacı ise HAYIR.
     *
     * ⚠ WordPress üçlüsü (`wp-config.php` · `.htaccess` · `.user.ini`) bu daraltmaya GİRMEZ:
     *   o adlar hangi derinlikte olursa olsun yapılandırmadır (`.user.ini` özyinelemeli).
     *
     * ⚠ İKİZ: `client_agent/ya_env.php` → `ya_restore_config_konumu_makul_mu()`. İkisi
     *   ayrışırsa aynı site modülle bağlıyken korunur, eklentiyle bağlıyken ezilir.
     */
    private static function ya_config_konum_makul_mu( $alt ) {
        $parca = explode( '/', trim( str_replace( '\\', '/', (string) $alt ), '/' ) );
        if ( count( $parca ) > 3 ) { return false; }
        $kodDizin = [ 'wp-content', 'wp-includes', 'wp-admin', 'vendor', 'node_modules',
                      'plugins', 'themes', 'modules', 'templates', 'libraries', 'components',
                      'administrator', 'media', 'assets', 'uploads', 'cache', 'tmp', 'temp',
                      'test', 'tests', 'bin', 'dist', 'build', 'docs', 'languages' ];
        if ( count( $parca ) > 1 && in_array( $parca[0], $kodDizin, true ) ) { return false; }
        return true;
    }

    public static function korunan_yol_mu( $rel, $root, $restoreConfig ) {
        $rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
        if ( $rel === '' ) { return false; }
        $alt = strtolower( $rel );

        // 2. KATMAN ÖNCE (LOGIC-3815): yedek klasörü ve anahtar dizini — HER DERİNLİKTE, onaya bakılmaksızın.
        // `restore_config` "yapılandırmamı geri yükle" onayıdır, "yedeklerimin/anahtarımın üzerine yaz" DEĞİL. Taban ad
        // katmanlarının erken `return`ü önündeydi: onayla `.htaccess` ezilir, onaysız `config.php` ("makul değil") yazılırdı.
        foreach ( self::korunan_kokler( $root ) as $k ) {
            if ( $alt === $k || strpos( '/' . $alt . '/', '/' . $k . '/' ) !== false ) { return true; }
        }

        // ══ WP-275 (denetim 2026-09-25): 1. KATMAN ARTIK HER DERİNLİKTE ═════════════════
        // Burada TAM YOL karşılaştırılıyordu → koruma YALNIZ KÖKTE geçerliydi:
        // `wp-admin/.htaccess`, `wp-content/.htaccess` ve `alt/dizin/.user.ini` KORUMASIZDI.
        // `.user.ini` PHP'de DİZİN BAZLI ve ÖZYİNELEMELİDİR — alt dizindeki bir tanesi
        // `memory_limit`/`upload_max_filesize` gibi hosting'e özgü ayarlar taşır ve arşivdeki
        // ESKİ hâliyle ezilmesi, tam olarak WP-501'in önlemek için yazıldığı arızadır.
        // `client_agent` bunu AGT-007 ile çözmüştü; ikizine taşınmamıştı. Boşluğu kaydeden
        // tek not (`restore.php` içindeki "Ayni kor nokta WP ikizinde de var") ise RST-100
        // turunda SİLİNDİ — yani açık bir boşluğu işaret eden son kayıt da kayboldu.
        // Aşağıda `$ad` (taban ad) zaten hesaplanıyor; 1. katman onu kullanır.
        $ad = strtolower( basename( $alt ) );
        if ( in_array( $ad, [ 'wp-config.php', '.htaccess', '.user.ini' ], true ) ) {
            return $restoreConfig ? false : self::ya_hedefte_var_mi( $root, $rel );
        }

        // ── 1b. KATMAN — RST-100 (denetim 2026-09-24): WP OLMAYAN YAPILANDIRMALAR ──
        // Yukarıdaki üçlü WordPress'in adlarıdır. Ama bir WP kurulumunun yanında
        // Bedrock/roots (`.env`), alt dizinde bir Laravel/Joomla/Drupal ya da özel
        // bir PHP uygulaması DA yaşayabilir; arşiv kök altındaki HER ŞEYİ taşır.
        // Onların yapılandırması korunmuyordu: yedekten bu yana hosting DB parolası
        // değiştiyse geri yükleme o uygulamayı ONARMAK yerine DÜŞÜRÜRDÜ — WP-501'in
        // önlemek için yazıldığı arızanın ta kendisi, yalnız başka bir uygulamada.
        //
        // ⚠ TABAN AD ile karşılaştırılır (AGT-007 sınıfı): tam yol eşleşmesi
        //   `alt/uygulama/.env` gibi kök DIŞINDAKİ kopyaları korumasız bırakırdı.
        //
        // ⚠ MODÜLDEKİ İKİZİNDE BİR KATMAN DAHA VAR ve burada BİLEREK YOK:
        //   `client_agent` korunan kümeyi arşiv meta'sındaki `databases[].files`ten
        //   de TÜRETİR — çünkü modülün yedek tarafı (`ya_backup_db_inventory`) DB
        //   kimlik bilgisi taşıyan dosyaları tarayıp o listeyi YAZAR. WP köprüsü
        //   böyle bir envanter ÜRETMEZ (ölçüldü: `databases` anahtarı bu dosyada
        //   hiç geçmiyor), dolayısıyla türetilecek bir şey yok. Bu bir eksiklik
        //   DEĞİL, motorlar arası gerçek bir yetenek farkıdır; envanter WP tarafına
        //   eklenirse bu katman da eklenmelidir.
        //
        // ══ RST-256 (denetim 2026-09-25): JENERİK ADLAR DARALTILDI + HEDEF VARLIK KAPISI ══
        // RST-100'ün kümesi TABAN AD ile HER DERİNLİKTE eşleşiyordu ve atlama KOŞULSUZDU.
        // İki ayrı arıza doğuyordu:
        //   1) YANLIŞ POZİTİF: `wp-content/plugins/yedekalma/admin/views/settings.php`
        //      (ÜRÜNÜN KENDİ eklentisinin ayar EKRANI) ve `wp-content/db.php` (WP çekirdek
        //      drop-in'i) "yapılandırma" sayılıp HİÇ yazılmıyordu → geri yüklenen sitede
        //      ayar ekranı kırık, drop-in eksik. Bu adlar o konumlarda KAYNAK KODDUR.
        //   2) SESSİZ EKSİK KURTARMA: "canlı yapılandırmanın üzerine yazma" niyeti yalnız
        //      hedefte o dosya VARSA anlamlıdır. Boş/yeni sunucuya geri yüklemede (felaket
        //      kurtarma, taşıma) ya da dosyanın silindiği bir onarımda sonuç, dosyanın HİÇ
        //      YAZILMAMASI oluyordu — ve arşiv "tamamlandı" görünüyordu.
        // Düzeltme: (a) koruma yalnız hedefte dosya varsa; (b) jenerik adlar için konum
        // makullüğü (derinlik + üçüncü-taraf kod ağaçları hariç). WordPress üçlüsü bu
        // daraltmaya GİRMEZ — o adlar hangi derinlikte olursa olsun yapılandırmadır.
        if ( strpos( $ad, '.env' ) === 0 || in_array( $ad, [
            'configuration.php',   // Joomla
            'settings.php',        // Drupal
            'settings.local.php',  // Drupal (yerel ezme)
            'config.php',          // ozel PHP / bircok CMS
            'config.inc.php',
            'database.php',        // CodeIgniter / CakePHP
            'db.php',
            'parameters.yml',      // Symfony (eski)
            'local.xml',           // Magento 1
            'env.php',             // Magento 2
        ], true ) ) {
            if ( $restoreConfig || ! self::ya_config_konum_makul_mu( $alt ) ) { return false; }
            return self::ya_hedefte_var_mi( $root, $rel );
        }
        return false;
    }

    /**
     * Korunan köklerin ARŞİV YOLU biçimindeki karşılıkları (küçük harf, ayraçsız).
     *
     * ⚠ NEDEN realpath DEĞİL: bu karar arşivdeki HER girdi için sorulur (canlıda 70.321
     * dosyalı bir site ölçüldü). Girdi başına `realpath()` çağırmak geri yüklemeye on binlerce
     * syscall ekler. Kökler istek başına BİR KEZ çözülür ve karşılaştırma saf dize işlemidir.
     *
     * İki biçim üretilir, çünkü hangisinin tutacağı barındırmaya göre değişir:
     *   · köke göreli tam yol  — `wp-content/uploads/YedekAlmaBackup-wp-<hex>`
     *   · klasörün ADI         — `uploads` SEMBOLİK BAĞ ise çözülmüş kök `$root` dışına düşer
     *                            ve göreli biçim hiç üretilemez; ad yine de arşiv yolunda geçer.
     * Adlar (`.yedekalma`, `yedekalma-backups`, `YedekAlmaBackup-*`) bu ürüne özgüdür; ad
     * üzerinden fazladan koruma en kötü ihtimalle "aynı adlı bir klasöre yazmadık" demektir —
     * o klasöre meşru bir geri yükleme zaten olmaz.
     */
    private static function korunan_kokler( $root ) {
        static $onbellek = null;
        static $onbellekKok = null;
        $kok = rtrim( str_replace( '\\', '/', (string) $root ), '/' );
        if ( null !== $onbellek && $onbellekKok === $kok ) { return $onbellek; }

        $mutlak = [];
        $anahtar = Yedekalma_Rest_Bridge::ya_key_dir_real();     // WP-405 (`.yedekalma/fbk.php`)
        if ( is_string( $anahtar ) && '' !== $anahtar ) { $mutlak[] = $anahtar; }
        // ⚠ `ya_key_dir_real()` dizin DISKTE YOKSA '' doner (`is_dir` suzgeci). Tam da o durumda
        // arsiv dizini SIFIRDAN OLUSTURABILIR ve yabanci bir yedek anahtar siteye yerlesir.
        // `Yedekalma_Auth::fallback_key_dir()` bu adi sabit uretir; adi listeye kosulsuz koyuyoruz.
        $out = [ '.yedekalma' ];
        foreach ( (array) Yedekalma_Rest_Bridge::ya_local_backup_roots() as $b ) {   // WP-406
            if ( is_string( $b ) && '' !== $b ) { $mutlak[] = $b; }
        }

        foreach ( $mutlak as $m ) {
            $m = rtrim( str_replace( '\\', '/', $m ), '/' );
            if ( '' === $m ) { continue; }
            if ( '' !== $kok && 0 === strpos( $m . '/', $kok . '/' ) ) {
                $g = strtolower( trim( substr( $m, strlen( $kok ) ), '/' ) );
                if ( '' !== $g ) { $out[] = $g; }
            }
            $ad = strtolower( basename( $m ) );
            if ( '' !== $ad && '.' !== $ad && '/' !== $ad ) { $out[] = $ad; }
        }
        $onbellekKok = $kok;
        $onbellek    = array_values( array_unique( $out ) );
        return $onbellek;
    }

    /**
     * RST-303 (denetim 2026-09-02): panel "yalniz su posta kutularini geri yukle" dediyse
     * secilmeyen hesap ISLENMEZ. Arsivdeki klasor adi `sanitize(user)` oldugu icin ayni
     * normalizasyon uygulanir. Modul ikizi bunu IKI dalda da yapiyor
     * (`client_agent/restore.php`); WP kolunda parametre imzada duruyor ama GOVDEDE HIC
     * KULLANILMIYORDU — yani secim sessiz bir noop'tu ve kullanicinin isaretini kaldirdigi
     * kutularin binlerce iletisi canli IMAP'a yaziliyordu (geri alinamaz kirlenme).
     * Liste BOSSA hepsi gecer (eski panel alani hic gondermez).
     *
     * ══ AGT-268 (denetim 2026-09-25): BOS LISTE TELDE IKI ANLAMA GELIYORDU ═════════════
     * `db_scope` ikizinin (RST-003 / `db_secildi_mi`) posta bacagi. Olcum:
     * `git grep -n "mail_scope" -- plugin client_agent storage_receiver` -> 0 ISABET,
     * `db_scope` -> 16. Yani bos `mail_accounts` burada KOSULSUZ "hepsi" demekti; oysa
     * panelin arayuzunde ayni durum "hicbir kutu isaretlemedim" olabilir. Iki zit niyet
     * AYNI tel gorunumune sahipti ve tek koruma PANELDEYDI — `mail_accounts` alanini hic
     * gondermeyen bir istemci musterinin CANLI IMAP kutularina binlerce ileti yazdirabilirdi
     * (imap_append GERI ALINAMAZ).
     * `mail_scope='list'` niyeti acikca soyler; alan YOKSA eski davranis korunur (eski
     * panel kirilmaz) — bu yuzden parametre OPSIYONEL ve varsayilani ''.
     */
    public static function mail_hesabi_secildi_mi( $safeUser, $mailAccts, $mailScope = '' ) {
        if ( ! is_array( $mailAccts ) || empty( $mailAccts ) ) {
            // AGT-268: bos liste "hepsi" DEMEK ZORUNDA DEGIL — `mail_scope` niyeti tasir.
            return strtolower( trim( (string) $mailScope ) ) !== 'list';   // secim yok -> hepsi
        }
        $k = preg_replace( '/[^A-Za-z0-9._@-]/', '_', (string) $safeUser );
        foreach ( $mailAccts as $mu ) {
            $mu = trim( (string) $mu );
            if ( $mu === '' ) { continue; }
            if ( preg_replace( '/[^A-Za-z0-9._@-]/', '_', $mu ) === $k ) { return true; }
        }
        return false;
    }

    /**
     * WP-410 (denetim 2026-09-02): arsiv girdi adlarindan IMAP posta kutusu adi.
     *
     * Dosya yazma dongusu girdi adini `..`, ters bolu ve onde `/` icin titizlikle suzuyor;
     * e-posta dali ise orta segmentleri HIC kontrolden gecirmeden `imap_createmailbox`e
     * veriyordu. Diske yazim olmadigi icin dosya sistemi kacisi DEGIL, ama dusman ya da
     * yabanci bir arsiv musterinin IMAP sunucusunda keyfi kutu hiyerarsisi olusturabilir;
     * `{`/`}` karakterleri ayrica IMAP referans dizesine ("{host:port/flags}") sizabilir.
     * Ayni fonksiyonun iki cikis yolundan yalniz birine uygulanmis koruma sinifi.
     *
     * @return array Temizlenmis segmentler ([] = INBOX). `..` iceren girdi TAMAMEN reddedilir.
     */
    /**
     * ═══ WP-706 (denetim 2026-09-03): PARÇALI E-POSTA YEDEĞİNİN UID PENCERESİ ═══════
     *
     * Bir klasörde HENÜZ İŞLENMEMİŞ iletilerin UID listesini döndürür ve `$st` içindeki
     * `mail_uidv` / `mail_last_uid` imleç alanlarını günceller.
     *
     * NEDEN UID: eski imleç IMAP SIRA NUMARASIydı ve sıra numarası KALICI DEĞİLDİR —
     * bir ileti expunge edilince sonraki TÜM numaralar aşağı kayar. Yedek onlarca parçaya
     * bölündüğü için (bütçe), iki parça arasında kullanıcının bir iletiyi silmesi bir
     * BAŞKA iletinin tamamen atlanmasına yol açıyordu. Hata yok, koşu `completed`, yedek
     * sessizce eksik. Modül ikizi (`client_agent/run.php`) bunu zaten UID ile yapıyordu.
     *
     * UIDVALIDITY: sunucu UID uzayını sıfırlarsa imleç anlamsızdır. Değişimi SESSİZCE
     * yutmuyoruz — klasör baştan taranır (aynı arşiv adları üretildiği için çoğaltma
     * olmaz) ve olay `$st['mail_errors']`e yazılır.
     *
     * `UID x:*` c-client'ta "x'ten en yüksek UID'ye" demektir; hiç yoksa bazı sunucular
     * yine SON iletiyi döndürür — bu yüzden `> $sonUid` süzgeci ZORUNLUDUR, yoksa aynı
     * ileti sonsuza dek yeniden işlenirdi.
     *
     * @param resource|object $mb         Açık IMAP akışı
     * @param string          $folder     Tam kutu referansı (`{host…}KLASOR`)
     * @param array           $st         Koşu durumu — REFERANSLA güncellenir
     * @param string          $hesap      Hata kaydı için `kullanici@host`
     * @param string          $safeFolder Hata kaydı için temizlenmiş klasör adı
     * @return array{uidler:int[], son_uid:int}
     */
    public static function mail_uid_penceresi( $mb, $folder, &$st, $hesap, $safeFolder ) {
        $uidv = 0;
        $stat = @imap_status( $mb, $folder, SA_UIDVALIDITY );
        if ( is_object( $stat ) && isset( $stat->uidvalidity ) ) { $uidv = (int) $stat->uidvalidity; }

        $sonUid   = (int) ( isset( $st['mail_last_uid'] ) ? $st['mail_last_uid'] : 0 );
        $oncekiUv = (int) ( isset( $st['mail_uidv'] ) ? $st['mail_uidv'] : 0 );
        if ( $uidv > 0 && $oncekiUv > 0 && $uidv !== $oncekiUv && $sonUid > 0 ) {
            if ( ! isset( $st['mail_errors'] ) || ! is_array( $st['mail_errors'] ) ) { $st['mail_errors'] = []; }
            $st['mail_errors'][] = [
                'account' => $hesap,
                'folder'  => $safeFolder,
                // WP-272: BU BIR BILGI SATIRIDIR, KAYIP DEGIL — klasor BASTAN tarandi, yani
                // eksik degil FAZLA indirildi. Ama `Db_Extra::envanter()` `account` tasiyan HER
                // satiri "bu kutu yedeklenmedi" sayiyordu, dolayisiyla bu satir da posta
                // kutusunu envanterden DUSURUYORDU: hicbir sey kaybolmadigi halde geri yukleme
                // esleme ekrani kutuyu gormuyor, panelin fail-closed e-posta kapisi korlesiyordu.
                'level'   => 'info',
                'error'   => 'uidvalidity_degisti (' . $oncekiUv . ' -> ' . $uidv . ') — klasor bastan tarandi',
            ];
            $sonUid = 0;
        }
        $st['mail_uidv'] = $uidv;

        $uidler = @imap_search( $mb, 'UID ' . ( $sonUid + 1 ) . ':*', SE_UID );
        if ( ! is_array( $uidler ) ) { $uidler = []; }
        $uidler = array_values( array_filter( array_map( 'intval', $uidler ), function ( $u ) use ( $sonUid ) {
            return $u > $sonUid;
        } ) );
        sort( $uidler, SORT_NUMERIC );
        @imap_errors();

        return [ 'uidler' => $uidler, 'son_uid' => $sonUid ];
    }

    /**
     * ═══ SEC-723 (denetim 2026-09-03): E-POSTA YEDEĞİNİN ARŞİV KLASÖR ADI ═══════════
     *
     * NE YANLIŞTI: yedek yolundaki süzgeç `#[^A-Za-z0-9._/-]#` idi — `.` ve `/` GEÇERLİ
     * sayıldığı için `..` adlı bir posta kutusu OLDUĞU GİBİ geçiyor ve arşive
     * `eposta/<user>/../<n>.eml` girdisi yazılıyordu.
     *
     * Zip-slip DEĞİL (dosya sistemine yazım yok, `addFromString` arşive yazar). Zarar
     * SESSİZ VERİ KAYBI: her iki geri yükleme yolu da `..` içeren girdileri REDDEDER
     * (`class-rest-bridge` restore döngüsü ayraç sınırlı desenle, `class-rest-mail` ise
     * `imap_kutu_segmentleri()` ile). Yani o kutunun iletileri yedeğe girer, "yedeklendi"
     * sayılır ve ASLA geri yüklenemez. SEC-706 ile aynı kök neden, farklı sonuç.
     *
     * KAPSAM BİLİNÇLİ OLARAK DAR — `imap_kutu_segmentleri()` burada KULLANILMAZ, çünkü
     * iki sessiz regresyon üretirdi:
     *   (a) o yardımcı `.`yı ayraç saymaz; `.` üzerinden bölersek `/` ayraçlı bir
     *       sunucudaki MEŞRU `Archive.2024` klasörü `Archive/2024` olur — var olmayan
     *       bir hiyerarşi uydururuz;
     *   (b) o yardımcı `\p{L}\p{N}` ve BOŞLUK bırakır; burası ise arşiv GİRDİ ADI üretir
     *       ve "zip UTF-8 bayrağı" bu depoda kayıtlı bir arşiv bozulması sınıfıdır.
     *
     * ÖLÇÜLDÜ: 'INBOX'→INBOX · 'INBOX.Sent'→INBOX.Sent · 'Archive.2024'→Archive.2024 ·
     *          '..'→_ · '...'→_ · 'a/../b'→a/_/b · ''→INBOX
     */
    public static function mail_arsiv_klasor_adi( $fname ) {
        $safe = trim( preg_replace( '#[^A-Za-z0-9._/-]#', '_', (string) $fname ), '/' );
        $segler = array();
        foreach ( explode( '/', $safe ) as $seg ) {
            if ( $seg === '' ) { continue; }
            // Tamamı noktadan oluşan segment yol ANLAMI taşır, ad değil.
            if ( preg_match( '/^\.+$/', $seg ) ) { $seg = '_'; }
            $segler[] = $seg;
        }
        $safe = implode( '/', $segler );
        return ( $safe === '' ) ? 'INBOX' : $safe;
    }

    public static function imap_kutu_segmentleri( $segler ) {
        $out = [];
        foreach ( (array) $segler as $seg ) {
            $seg = trim( str_replace( '\\', '/', (string) $seg ) );
            if ( $seg === '' || $seg === '.' ) { continue; }
            if ( $seg === '..' ) { return []; }                      // traversal denemesi -> INBOX
            $seg = preg_replace( '/[^\p{L}\p{N} ._-]/u', '_', $seg );
            if ( ! is_string( $seg ) ) { return []; }                // PCRE unicode yoksa fail-closed
            $seg = trim( $seg );
            if ( $seg === '' ) { continue; }
            // Kirpma COK BAYTLI guvenli olmali: ham `substr` bir UTF-8 karakterinin ortasindan
            // keserse IMAP'a gecersiz bayt dizisi giden bir kutu adi uretiriz.
            if ( strlen( $seg ) > 100 ) {
                $seg = function_exists( 'mb_substr' ) ? mb_substr( $seg, 0, 100, 'UTF-8' ) : substr( $seg, 0, 100 );
            }
            $out[] = $seg;
            if ( count( $out ) >= 8 ) { break; }                     // derinlik tavani
        }
        return $out;
    }

    /**
     * WP-409 (denetim 2026-09-02): bu HTTP kodu YENIDEN DENENEBILIR mi?
     * `code === 0` (ag/zaman asimi), 5xx ve 429 denenir; digerleri (4xx) DENENMEZ —
     * yetkisiz/gecersiz bir istek tekrar edilince yalniz gecikme uretir.
     * Modul ikizi (`client_agent/run.php`) ayni siniflandirmayi 3 denemeyle uyguluyor.
     */
    public static function tekrar_denenebilir( $code ) {
        $code = (int) $code;
        return ( $code === 0 || $code === 429 || $code >= 500 );
    }

    /** RST-201: seçim dışı kalan DB için TEK kaynaklı, açık gerekçeli sonuç (sessiz atlama YOK). */
    public static function db_secim_disi() {
        return [ 'ok' => true, 'skipped' => true, 'reason' => 'not_selected',
            'message' => 'Bu sitenin veritabani (' . ( defined( 'DB_NAME' ) ? DB_NAME : '?' )
                . ') kullanicinin secim listesinde YOK — DOKUNULMADI.' ];
    }

    /**
     * RST-205 (denetim 2026-09-02): KAYNAK ENVANTERİ — geri yükleme eşleme ekranının girdisi.
     *
     * Panel, geri yükleme sihirbazının "eski → yeni eşleme" adımını `backups.source_inventory`
     * alanından kurar; o alan modülün tamamlama gövdesindeki `inventory`den dolar.
     * `client_agent` bunu gönderiyor, WP eklentisi HİÇ göndermiyordu → ölçüldü: 51/51 canlı
     * WordPress yedeğinde `source_inventory` NULL. Sonuç: eşleme adımı hiç açılmıyor ve
     * seçim listeleri ARŞİVİN envanterinden değil, SİTENİN ŞU ANKİ config'inden üretiliyordu
     * (`dbFromCurrent`/`mailFromCurrent`). Kullanıcıya "arşivde ne var" değil "sitende ne var"
     * gösteriliyordu; ikisi ayrıştığında (taşınma, DB adı değişimi) yanlış hedef seçilebiliyor.
     * Felaket senaryosunda (site yanıt vermiyor) liste tamamen boşalıyordu.
     *
     * ⚠ PAROLA TAŞIMAZ. Panel tarafı (`CompletionPayload::inventoryJson()`) zaten savunma
     *   amaçlı temizliyor; burada da hiç üretilmiyor. Taşınan tek şey ADLAR ve bağlantı ucu.
     *
     * ⚠ YALNIZ ARŞİVE GERÇEKTEN GİRENİ BİLDİRİR. Envanter bir VAAT değil, bir KAYITTIR:
     *   "bu arşivde şunlar var" der. `ep_config_summary`in `db_names`i HEDEF listesidir ve
     *   arşivde karşılığı olmayan girdi içerebilir (bkz. RST-206) — o liste buraya
     *   KOPYALANMAZ, aksi hâlde envanter de aynı yalanı taşırdı.
     *
     * @param array $dumpedDbs Arşive GERÇEKTEN dökülen veritabanı adları.
     * @param array $mailUsers Arşive GERÇEKTEN yedeklenen posta kutusu adresleri.
     */
    public static function kaynak_envanteri( $dumpedDbs, $mailUsers ) {
        $env = [ 'databases' => [], 'mailboxes' => [] ];

        foreach ( (array) $dumpedDbs as $ad ) {
            $ad = trim( (string) $ad );
            if ( $ad === '' ) continue;
            $host = defined( 'DB_HOST' ) ? (string) DB_HOST : 'localhost';
            $port = '3306';
            // `DB_HOST` "host:port" ya da soket olabilir; portu ayır, soketi host say.
            if ( strpos( $host, ':' ) !== false ) {
                list( $h, $p ) = explode( ':', $host, 2 );
                if ( ctype_digit( (string) $p ) ) { $host = $h; $port = (string) $p; }
            }
            $env['databases'][] = [
                'name'  => $ad,
                'host'  => $host,
                'port'  => $port,
                'user'  => defined( 'DB_USER' ) ? (string) DB_USER : '',
                // `files`: bu DB'ye işaret eden config dosyaları. WordPress'te DAİMA
                // `wp-config.php`; panel bunu "güncellenecek dosyalar" listesinde kullanır.
                'files' => [ 'wp-config.php' ],
            ];
        }

        foreach ( (array) $mailUsers as $u ) {
            $u = trim( (string) $u );
            if ( $u !== '' ) { $env['mailboxes'][] = [ 'user' => $u, 'host' => '', 'port' => 993 ]; }
        }

        return ( $env['databases'] || $env['mailboxes'] ) ? $env : null;
    }

    /**
     * ══ WP-009 (denetim 2026-09-19): CAPRAZ-HOST YONLENDIRMEDE SIR SOYULUR ══════════
     * Yonlendirme ELLE takip edildigi icin (SSRF: `redirection => 0`) HTTP istemcisinin
     * kendi korumasi devrede DEGILDI: cagiranin basliklari her hop'a AYNEN gidiyordu.
     * O basliklar musterinin BULUT jetonunu tasir (`Authorization: Bearer`).
     * ⚠ SSRF dogrulamasi "bu host public mi" sorar; buradaki soru "bu hosta SIRRIMI verir
     *   miyim" — AYRI sorulardir ve ikincisi sorulmuyordu.
     * ⚠ Mesru akislar kirilmaz: Drive/S3 on-imzali yonlendirmeleri kimligi SORGU
     *   DIZESINDE tasir. Host AYNIYSA hicbir sey soyulmaz.
     * IKIZI: `client_agent/restore.php::ya_dl_baslik_soy()` — AYNI ad listesi; tam
     * gerekce orada TEK KOPYA yasiyor.
     */
    public static function dl_baslik_soy( $assoc, $onceki, $yeni ) {
        $a = strtolower( (string) @parse_url( (string) $onceki, PHP_URL_HOST ) );
        $b = strtolower( (string) @parse_url( (string) $yeni, PHP_URL_HOST ) );
        if ( $a !== '' && $a === $b ) { return $assoc; }
        $gizli = array( 'authorization', 'cookie', 'proxy-authorization',
                        'x-yedekalma-secret', 'x-ya-token', 'x-ya-dl' );
        $out = array();
        foreach ( (array) $assoc as $ad => $deger ) {
            if ( in_array( strtolower( trim( (string) $ad ) ), $gizli, true ) ) { continue; }
            $out[ $ad ] = $deger;
        }
        return $out;
    }

    // ══ WP-510 (denetim 2026-09-29, P0): DÖKÜMDE `%` → `{64-hex}` ═════════════════════
    // WordPress 4.8.3'ten beri `wpdb::_real_escape()` kaçışlanmış metni
    // `add_placeholder_escape()`ten geçirir: her `%` istek başına rastgele bir `{sha256}`
    // yer tutucuya döner ve YALNIZ `$wpdb->query()` içindeki `query` filtresi onu geri
    // çevirir. Eklenti metni doğrudan DOSYAYA yazıyor, geri yükleme ham mysqli ile
    // uyguluyordu → geri yüklenen sitede `/%postname%/`, `100%`, `%C3%BC`, `s:N` uzunlukları
    // bozuluyordu. Yedek "başarılı", geri yükleme `ok=true`.
    // Modül ikizi PDO kullandığı için ETKİLENMİYOR — düzeltme yalnız eklentide.

    /** Dökümde yeni kaçışın damgası: bu satırı taşıyan döküm ONARILMAZ (bkz. `yer_tutucu_onarilsin_mi`). */
    const DUMP_ESC_DAMGASI = '-- YEDEKALMA_ESC_V2';

    /**
     * WP-510: döküm dosyasına yazılacak değer için YER TUTUCU EKLEMEYEN kaçış.
     * Öncelik: bağlantının kendi `mysqli_real_escape_string`i (ek DB'de O bağlantının dbh'ı —
     * çağıran `$wpdb` olarak ek DB tanıtıcısını verir) · dbh yoksa `_real_escape` +
     * `remove_placeholder_escape` (WP < 4.8.3'te yöntem yok, yer tutucu da yok).
     */
    public static function sql_kacis( $wpdb, $v ) {
        $dbh = isset( $wpdb->dbh ) ? $wpdb->dbh : null;
        if ( $dbh instanceof \mysqli ) {
            return mysqli_real_escape_string( $dbh, (string) $v );
        }
        $e = $wpdb->_real_escape( $v );
        return method_exists( $wpdb, 'remove_placeholder_escape' ) ? $wpdb->remove_placeholder_escape( $e ) : $e;
    }

    /**
     * WP-510: bu döküm ESKİ (bozuk kaçışlı) eklenti dökümü mü? İlk satırlar verilir.
     * Yalnız eklentinin kendi başlığını taşıyan VE yeni damgayı taşımayan döküm onarılır —
     * modül (PDO) dökümünde ya da düzeltilmiş dökümde meşru bir `{64hex}` değeri bozulmaz.
     */
    public static function yer_tutucu_onarilsin_mi( $bas ) {
        $bas = (string) $bas;
        return strpos( $bas, '-- Yedekalma WP DB dump' ) !== false
            && strpos( $bas, self::DUMP_ESC_DAMGASI ) === false;
    }

    /**
     * WP-510: mevcut (bozuk) arşivlerin onarımı — her ifadede, YÜRÜTMEDEN önce.
     * Parçalı dökümde her dilim AYRI bir istekte yazıldığı için yer tutucu dilim başına
     * farklıdır → sabit dize değil regex şart.
     */
    public static function yer_tutucu_onar( $sql ) {
        $sql = (string) $sql;
        if ( strpos( $sql, '{' ) === false ) { return $sql; }
        return (string) preg_replace( '/\{[0-9a-f]{64}\}/', '%', $sql );
    }

    /**
     * ══ WP-511 (denetim 2026-09-29): wpdb SORGU HATASI SESSİZ "TABLO BİTTİ" DEĞİLDİR ══
     * `get_results()` hata durumunda istisna atmaz, BOŞ DİZİ döner; döküm döngüsü `$n=0`'ı
     * "tablo bitti" sayıp `YEDEKALMA_DUMP_COMPLETE` damgasını yazıyordu → tablonun kalanı
     * yedekte YOK ama yedek `completed`. Modül ikizi `PDO::ERRMODE_EXCEPTION` ile aynı hatada
     * görünür biçimde düşüyor; burada da istisna atılır (parçalı yol `catch` → `status=error`,
     * ek DB → `dump_failed`).
     * Üç kanal: `last_error` · `ready=false` (wpdb hata YAZMADAN `false` döner) · mysqli errno.
     */
    public static function wpdb_sorgu_kontrol( $wpdb, $rows, $ne ) {
        $hata = '';
        if ( ! is_array( $rows ) ) {
            $hata = 'sorgu kurulamadi';
        } elseif ( isset( $wpdb->last_error ) && (string) $wpdb->last_error !== '' ) {
            $hata = (string) $wpdb->last_error;
        } elseif ( isset( $wpdb->ready ) && ! $wpdb->ready ) {
            $hata = 'wpdb baglantisi hazir degil';
        } else {
            $hata = self::mysqli_hata( isset( $wpdb->dbh ) ? $wpdb->dbh : null );
        }
        if ( $hata !== '' ) {
            throw new \Exception( 'db_query_failed (' . (string) $ne . '): ' . $hata );
        }
    }

    /** WP-511: PK'sız akıtma (`MYSQLI_USE_RESULT`) döngüsü SONRASI — `fetch` hatası `false` döner, errno okunmalı. */
    public static function akis_kontrol( $dbh, $ne ) {
        $hata = self::mysqli_hata( $dbh );
        if ( $hata !== '' ) {
            throw new \Exception( 'db_stream_failed (' . (string) $ne . '): ' . $hata );
        }
    }

    private static function mysqli_hata( $dbh ) {
        if ( ! ( $dbh instanceof \mysqli ) ) { return ''; }
        try {
            $no = (int) mysqli_errno( $dbh );
            return $no !== 0 ? ( 'errno ' . $no . ': ' . (string) mysqli_error( $dbh ) ) : '';
        } catch ( \Throwable $e ) {
            return 'baglanti okunamadi: ' . $e->getMessage();   // kapanmış bağlantı PHP 8'de Error atar
        }
    }

    /**
     * ══ RST-510 (denetim 2026-09-29): ADSIZ DÖKÜMDE `db_map` SESSİZCE YOK SAYILIYORDU ══
     * Kökteki `database_backup.sql[.gz]` HER ZAMAN `DB_NAME`e yazılır; eklenti başka bir
     * veritabanına yazamaz. Kullanıcı "canlı DB → başka DB" (yan yana geri yükleme) seçtiyse
     * eski kod canlı DB'yi DROP/CREATE/INSERT ile eziyor, hedefe dokunmuyor, "Tamamlandı"
     * diyordu. Tek güvenli seçenek AÇIK RET — veritabanına dokunmadan önce.
     * @return string '' = sorun yok · aksi hâlde hata kodu
     */
    public static function adsiz_dokum_esleme_hatasi( $dbMap ) {
        // RST-3910 son tur — modül `ya_restore_unnamed_db_map_red` ikizi: anahtar ham önce, yoksa küçük harf (tek
        // varyant: yalnız kendi ad); hedef HAM karşılaştırılır (`shop → Shop` harfe duyarlı sunucuda BAŞKA DB).
        $own = trim( (string) ( defined( 'DB_NAME' ) ? DB_NAME : '' ) );
        if ( $own === '' ) { return ''; }
        $y = null;
        foreach ( (array) $dbMap as $eski => $yeni ) { if ( trim( (string) $eski ) === $own && trim( (string) $yeni ) !== '' ) { $y = trim( (string) $yeni ); break; } }
        foreach ( $y === null ? (array) $dbMap : [] as $eski => $yeni ) {
            if ( strtolower( trim( (string) $eski ) ) === strtolower( $own ) && trim( (string) $yeni ) !== '' ) { $y = trim( (string) $yeni ); break; }
        }
        return ( $y !== null && $y !== $own ) ? 'db_map_unsupported_for_unnamed_dump' : '';
    }

    /**
     * ══ RST-516 (denetim 2026-09-29): HARİÇ TUTMA SÜZGECİ BÖLÜT BAZLI ═════════════════
     * `strpos($ep,'..')` `v1..2/`, `foto..jpg` gibi MEŞRU hariç tutmaları sessizce düşürüyor,
     * "dokunma" denen yolun üzerine yazılıyordu. Modül (AGT-012 `ya_rel_traversal()`) ve bu
     * dosyanın yazma/silme döngüleri zaten bölüt bazlı; NUL da reddedilir (SEC-720 ikizi).
     */
    public static function haric_yolu_gecerli_mi( $ep ) {
        $ep = (string) $ep;
        return $ep !== '' && strpos( $ep, chr( 0 ) ) === false && ! preg_match( '#(^|/)\.\.(/|$)#', $ep );
    }

    /**
     * ══ WP-513 (denetim 2026-09-29): DB GERİ YÜKLEMESİ EKLENTİNİN WP KAYDINI GERİ ALIYORDU ══
     * Korunan option listesi yalnız `yedekalma*` öneklidir. Çekirdeğin `auto_update_plugins`
     * ve `active_plugins` kayıtları yedekteki değere dönüyor → otomatik güncelleme izni
     * sessizce kapanabiliyor (WP-510 düzeltmesi bile o siteye ulaşmaz) ya da eklenti
     * devre dışı kalabiliyordu. Geri yüklemeden ÖNCE yalnız BU eklentinin girişi okunur,
     * sonra YALNIZ o giriş geri eklenir — listenin geri kalanına dokunulmaz (yedekteki
     * hâli geçerlidir).
     */
    public static function eklenti_kaydi_oku() {
        if ( ! defined( 'YEDEKALMA_PLUGIN_FILE' ) || ! function_exists( 'plugin_basename' ) ) { return null; }
        $pb = plugin_basename( YEDEKALMA_PLUGIN_FILE );
        $au = get_site_option( 'auto_update_plugins', array() );
        $ap = get_option( 'active_plugins', array() );
        $ns = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array();
        return array(
            'pb'       => $pb,
            'auto'     => is_array( $au ) && in_array( $pb, $au, true ),
            'active'   => is_array( $ap ) && in_array( $pb, $ap, true ),
            'sitewide' => is_array( $ns ) && isset( $ns[ $pb ] ) ? $ns[ $pb ] : null,
        );
    }

    /** WP-513: geri yükleme SONRASI — önbellek atlanır (SQL uygulandı, `alloptions` bayat). */
    public static function eklenti_kaydi_geri_yaz( $kayit ) {
        if ( ! is_array( $kayit ) || empty( $kayit['pb'] ) ) { return array(); }
        $pb = (string) $kayit['pb'];
        $eklenen = array();
        wp_cache_delete( 'alloptions', 'options' );
        foreach ( array( 'auto_update_plugins', 'active_plugins', 'active_sitewide_plugins' ) as $k ) {
            wp_cache_delete( $k, 'options' );
            if ( is_multisite() && function_exists( 'get_current_network_id' ) ) {
                wp_cache_delete( get_current_network_id() . ':' . $k, 'site-options' );
            }
        }
        if ( ! empty( $kayit['auto'] ) ) {
            $au = get_site_option( 'auto_update_plugins', array() );
            if ( ! is_array( $au ) ) { $au = array(); }
            if ( ! in_array( $pb, $au, true ) ) { $au[] = $pb; update_site_option( 'auto_update_plugins', $au ); $eklenen[] = 'auto_update_plugins'; }
        }
        if ( ! empty( $kayit['active'] ) ) {
            $ap = get_option( 'active_plugins', array() );
            if ( ! is_array( $ap ) ) { $ap = array(); }
            if ( ! in_array( $pb, $ap, true ) ) { $ap[] = $pb; update_option( 'active_plugins', $ap ); $eklenen[] = 'active_plugins'; }
        }
        if ( $kayit['sitewide'] !== null && is_multisite() ) {
            $ns = get_site_option( 'active_sitewide_plugins', array() );
            if ( ! is_array( $ns ) ) { $ns = array(); }
            if ( ! isset( $ns[ $pb ] ) ) { $ns[ $pb ] = $kayit['sitewide']; update_site_option( 'active_sitewide_plugins', $ns ); $eklenen[] = 'active_sitewide_plugins'; }
        }
        return $eklenen;
    }
}
