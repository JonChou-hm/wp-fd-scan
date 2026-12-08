<?php
/**
 * Yedekalma — API token + bağlantı durumu yönetimi.
 *
 * Token ve diğer sırlar AES-256-CBC ile şifrelenip wp_options'a yazılır. Anahtar
 * AUTH_KEY'den (wp-config.php) türer; AUTH_KEY yoksa DB DIŞINDAKİ fallback dosyasından
 * okunur — bu sayede DB dump'ı tek başına sırrı açmaz.
 *
 * ⚠ WP-010: bu güvence YALNIZ ext-openssl VARKEN geçerlidir. openssl yoksa sır YAZILMAZ
 *   (bkz. `encrypt()`); eskiden düz base64 yazılıp şifreli sanılıyordu.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Auth {

    const TRANSIENT_STATUS = 'yedekalma_account_status';
    const STATUS_CACHE_TTL = 15 * MINUTE_IN_SECONDS;

    /**
     * API token'ı (deşifre edilmiş) döner.
     */
    public function get_token() {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( empty( $opt['api_token_encrypted'] ) ) {
            return '';
        }
        return $this->decrypt( $opt['api_token_encrypted'] );
    }

    public function has_token() {
        return ! empty( $this->get_token() );
    }

    /**
     * Token'ı şifreli olarak saklar. WP-010: şifrelenemezse YAZMAZ ve mevcut değeri EZMEZ —
     * `sifrele_zorunlu()` AJAX'ta JSON hatasıyla çıkar, başka bağlamda istisna fırlatır.
     */
    public function set_token( $raw_token ) {
        $raw_token = trim( $raw_token );
        $opt       = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( '' === $raw_token ) {
            unset( $opt['api_token_encrypted'] );
        } else {
            $opt['api_token_encrypted'] = $this->sifrele_zorunlu( $raw_token );
        }
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );
        $this->clear_status_cache();
    }

    /**
     * BYOK yedek şifreleme parolası — YALNIZCA bu sitede (wp_options) AUTH_KEY ile şifreli
     * saklanır. Yedekalma sunucusuna ASLA gönderilmez/saklanmaz (gerçek client-side BYOK).
     */
    public function get_passphrase() {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( empty( $opt['enc_passphrase_encrypted'] ) ) {
            return '';
        }
        return $this->decrypt( $opt['enc_passphrase_encrypted'] );
    }

    public function has_passphrase() {
        return $this->get_passphrase() !== '';
    }

    public function set_passphrase( $raw ) {
        $raw = (string) $raw;
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        if ( '' === $raw ) {
            unset( $opt['enc_passphrase_encrypted'] );
        } else {
            // WP-010: parola SESSİZCE boş kalsaydı kullanıcı BYOK açık sanır, yedekler
            // ŞİFRESİZ giderdi. Şifrelenemiyorsa kaydetme görünür biçimde REDDEDİLİR.
            $opt['enc_passphrase_encrypted'] = $this->sifrele_zorunlu( $raw );
        }
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );
    }

    public function clear_status_cache() {
        delete_transient( self::TRANSIENT_STATUS );
    }

    public function get_status_cache() {
        return get_transient( self::TRANSIENT_STATUS );
    }

    public function set_status_cache( $data ) {
        set_transient( self::TRANSIENT_STATUS, $data, self::STATUS_CACHE_TTL );
    }

    public function set_connection_id( $id ) {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        $eski = isset( $opt['connection_id'] ) ? (int) $opt['connection_id'] : 0;
        $yeni = (int) $id;

        // ── "DÖNEM" DAMGASI (1.59.6, 2026-08-22) ────────────────────────────────────────
        // Site el değiştirdiğinde (ör. ajans → müşteri, ya da satış) yeni sahip diskte
        // ÖNCEKİ sahibin arşivlerini bulur. O arşivler önceki sahibin veritabanını taşır:
        // müşteri kayıtları, e-posta adresleri, parola özetleri, sipariş verisi.
        //
        // Bunları GİZLEMEK yanlış olurdu — dosya sunucuda durmaya devam eder (FTP ile
        // erişilir) ve gizlersek müşterinin onu panelden SİLME imkânını da elinden almış
        // oluruz. Doğru olan: kime ait olduğunu DÜRÜSTÇE söylemek.
        //
        // Sınır olarak `connection_id` kullanılıyor çünkü tam da bu ayrımı taşıyor:
        // BAŞKA bir hesap bağlanınca panelde YENİ bir `plugin_connections` satırı açılır
        // (yeni id); AYNI hesap yeniden bağlanınca mevcut satır güncellenir (id KORUNUR).
        // Yani id değişimi = hesap değişimi. Zaman damgası kullansaydık her yeniden
        // bağlanma sınırı ileri iter ve müşterinin KENDİ yedeklerini "önceki döneme ait"
        // diye yanlış etiketlerdik.
        //
        // ⚠ ZATEN BAĞLI KURULUMLARDA DAMGA BASILMAZ: id değişmediği için burası çalışmaz.
        // Bu bilinçli — geçmişteki sınırı BİLMİYORUZ ve uydurmak, var olmayan bir devri
        // varmış gibi göstermek olurdu. Damga yoksa rozet de gösterilmez (bkz.
        // `ya_onceki_donem_mi`): bilmediğimiz şeyi iddia etmiyoruz.
        if ( $yeni > 0 && $yeni !== $eski ) {
            $opt['era_started_at']  = time();
            $opt['era_prev_conn_id'] = $eski;   // teşhis için: hangi bağlantıdan geçildi
        }

        $opt['connection_id'] = $yeni;
        update_option( YEDEKALMA_OPTION_KEY, $opt, false );
    }

    /**
     * Bu kurulumun GEÇERLİ bağlantı döneminin başlangıcı (unix zaman), yoksa 0.
     * 0 = "bilmiyoruz" — çağıran HİÇBİR şeyi önceki döneme ait saymamalıdır.
     */
    public function era_started_at() {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        return isset( $opt['era_started_at'] ) ? (int) $opt['era_started_at'] : 0;
    }

    public function has_connection() {
        $opt = get_option( YEDEKALMA_OPTION_KEY, [] );
        return ! empty( $opt['connection_id'] );
    }

    public function reset() {
        delete_option( YEDEKALMA_OPTION_KEY );
        delete_transient( self::TRANSIENT_STATUS );
    }

    // ─────────────────────────────────────────────────────────────
    // Şifreleme (AES-256-CBC; anahtar AUTH_KEY'den, yoksa DB dışı fallback dosyasından)
    // ─────────────────────────────────────────────────────────────

    /**
     * @param bool $uret false = anahtar YOKSA ÜRETME, '' dön (WP-1301: kaldırma betiği okur ama
     *                   yeni `.yedekalma/fbk.php` doğurmamalı — silinmek üzere olan bir kurulumda
     *                   anahtar üretmek, çözemeyeceği bir sır dosyası bırakmaktır).
     */
    private function get_secret_key( $uret = true ) {
        if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
            return hash( 'sha256', AUTH_KEY . 'yedekalma_plugin', true );
        }
        // Fallback — AUTH_KEY tanımsız (nadir/bozuk kurulum). ESKİ fallback anahtarı
        // site_url() (herkese açık) + kaynakta sabit salt'tan türetiliyordu → DB dump
        // sızarsa api_token/pull_secret/BYOK parolası çözülebiliyordu.
        //
        // GÜVENLİK (D6): Anahtar wp_options'ta (ciphertext ile AYNI DB) saklanırsa tek bir DB
        // dump hem anahtarı hem şifreli metni içerir → şifreleme etkisiz. Bu yüzden anahtarı
        // ÖNCE DB DIŞINA, web'den okunamayan bir .php dosyasına yaz (uploads/.yedekalma/fbk.php,
        // doğrudan erişimde exit; ile korunur). Yalnız dosya yazılamazsa (salt-okunur hosting)
        // eski wp_options davranışına düş — o durumda DB-ayrımı sağlanamaz ama en azından public
        // türetim yok. Bir kez üretilir, sonra hep aynısı kullanılır.
        $fromFile = self::read_fallback_key_file();
        if ( $fromFile !== '' ) {
            // QA-960 GÖÇÜ: dosya `DB_*` içeren ESKİ maske malzemesiyle yazılmışsa, anahtarı
            // okuyabildiğimiz ŞU AN yeniden yazıp DB'den bağımsız maskeye taşıyoruz. Bir
            // sonraki DB parolası rotasyonuna / site taşımaya kadar beklersek dosya
            // okunamaz hale gelir ve göç için elimizde anahtar KALMAZ. Yazma başarısız
            // olursa sorun değil: eski dosya yerinde ve hâlâ okunabilir durumda.
            //
            // ⚠ YALNIZ YENİ MASKE GERÇEKTEN KURULABİLİYORSA: `DB_*` çıkarıldıktan sonra
            //   hiçbir tuz tanımlı değilse `wp_config_mask()` boş döner ve yazma tarafı
            //   MASKESİZ (`KEY:`) eski biçime düşer. O hâlde göç, maskeli bir dosyayı DÜZ
            //   METNE çevirirdi — SEC-903'ün kapattığı açığı geri açmak olurdu. Böyle bir
            //   kurulumda dosya OLDUĞU GİBİ bırakılır: `DB_*` bağımlılığı sürer ama
            //   maske korunur; ikisi arasında maske daha değerlidir.
            if ( self::$fbk_durum === 'eski_src' ) {
                list( $yeniSrc, $yeniMaske ) = self::wp_config_mask();
                unset( $yeniSrc );
                if ( $yeniMaske !== '' ) { self::write_fallback_key_file( $fromFile ); }
            }
            return hex2bin( $fromFile );
        }

        $legacy = get_option( 'yedekalma_fallback_enc_key', '' );
        if ( is_string( $legacy ) && strlen( $legacy ) === 64 && ctype_xdigit( $legacy ) ) {
            // Eski DB-içi anahtarı DB dışına taşımayı DENE (başarısız olsa da anahtar aynı kalır).
            self::write_fallback_key_file( $legacy );
            return hex2bin( $legacy );
        }
        if ( ! $uret ) { return ''; }

        $raw = function_exists( 'random_bytes' ) ? random_bytes( 32 ) : openssl_random_pseudo_bytes( 32 );
        $hex = bin2hex( $raw );
        if ( ! self::write_fallback_key_file( $hex ) ) {
            // Dosya yazılamadı → son çare wp_options (DB-ayrımı yok, ama başka seçenek yok).
            add_option( 'yedekalma_fallback_enc_key', $hex, '', 'no' );
        }
        return $raw;
    }

    /**
     * Fallback anahtar dosyasinin yolu (uploads icinde, web'den erisilemez).
     *
     * === WP-820 (denetim 2026-08-22): HAM wp_upload_dir() KULLANIYORDU ==================
     * Eski kod yalnizca basedir'in BOS olma haline yedek tutuyordu; VAR OLMAYAN yola
     * yedek YOKTU:
     *     if ( ! empty( $u['basedir'] ) ) { $base = $u['basedir']; }
     *     if ( $base === null && defined('WP_CONTENT_DIR') ) { ... }   // yalniz NULL'a duser
     * Tasinmis sitede `upload_path` secenegi ESKI HOSTUN mutlak yolunu dondurur: basedir
     * DOLUDUR ama dizin YOKTUR. Sonuc zinciri:
     *   anahtar dosyasi yazilamaz -> anahtar wp_options'a duser (D6 duzeltmesi iptal)
     *   -> yol sonradan duzelirse read_fallback_key_file() '' doner
     *   -> YENI RASTGELE anahtar uretilir
     *   -> Rest_Bridge::get_secret() pull_secret'i cozemez ve SESSIZCE yenisini yazar
     *   -> panelin bu siteye attigi HER cagri 403; site tarafinda hicbir hata gorunmez.
     * Ayni anahtar api_token, BYOK parolasi, FTP/SFTP ve S3 secret'ini da cozuyor.
     *
     * Eklentideki diger ~10 taban cagrisi 1.57.3+ ile dogrulanmis yardimciya gecirilmisti;
     * denetimde onay isareti tasimayan TEK canli ham kullanim burasiydi. Kapi bunu
     * goremiyordu cunku check-plugin-uploads-base.mjs'deki KLASOR_BELIRTEC listesi
     * '.yedekalma' / 'fbk.php' belirteclerini tanimiyordu (o liste de bu turda genisletildi).
     */
    private static function fallback_key_path() {
        // Ortak yardimci: aday yollari SIRAYLA dener, is_dir + is_writable dogrular,
        // gerekirse olusturur. Tek kaynak — burada kopyasi TUTULMAZ.
        if ( class_exists( 'Yedekalma_Rest_Bridge' )
             && method_exists( 'Yedekalma_Rest_Bridge', 'ya_uploads_basedir' ) ) {
            $r = Yedekalma_Rest_Bridge::ya_uploads_basedir();
            $base = is_array( $r ) ? (string) $r[0] : '';
            if ( $base !== '' ) {
                return rtrim( $base, '/\\' ) . '/.yedekalma/fbk.php';
            }
            return '';
        }
        // Yardimci yuklenmemis (kismi kurulum / dogrudan cagri): AYNI KURALI uygula.
        // Bilerek sadelestirilmis bir kopya DEGIL, ayni kabul kriteri: yol VAR ve
        // YAZILABILIR olmali. "Dolu string" yeterli sayilmaz — WP-820 tam olarak oydu.
        $adaylar = array();
        if ( function_exists( 'wp_upload_dir' ) ) {
            // ya-taban-ham-onayli: ADAY TOPLAMA. Deger dogrudan kullanilmiyor; asagidaki
            // dongu her adayi is_dir + is_writable ile suzuyor (WP-820 duzeltmesinin
            // kendisi). Bu, ya_uploads_basedir yuklenmemisken devreye giren yedek yoldur.
            $u = wp_upload_dir();
            if ( is_array( $u ) && ! empty( $u['basedir'] ) ) { $adaylar[] = (string) $u['basedir']; }
        }
        if ( defined( 'WP_CONTENT_DIR' ) ) { $adaylar[] = WP_CONTENT_DIR . '/uploads'; }
        if ( defined( 'ABSPATH' ) ) { $adaylar[] = rtrim( ABSPATH, '/' ) . '/wp-content/uploads'; }
        foreach ( $adaylar as $yol ) {
            if ( $yol !== '' && is_dir( $yol ) && is_writable( $yol ) ) {
                return rtrim( $yol, '/\\' ) . '/.yedekalma/fbk.php';
            }
        }
        return '';
    }

    /**
     * ═══ WP-903 (denetim 2026-08-25): ANAHTAR DIZININI HESAPLAYAN TEK KAYNAK ═══
     *
     * Yedek arsivi bu dizini SABIT bir onekle ('wp-content/uploads/.yedekalma/') eliyordu,
     * oysa dizinin yolu HESAPLANIYOR (fallback_key_path → ya_uploads_basedir). Taban
     * varsayilan degilse — cok siteli kurulumda alt site, yeniden adlandirilmis
     * WP_CONTENT_DIR, `upload_path` ile tasinmis uploads, `UPLOADS` sabiti — uretilen
     * goreli yol o onekle BASLAMAZ ve anahtar arsive GERI GIRER. Arsiv ayni zamanda
     * sifreli sirlari tasidigi icin tek bir arsiv sizintisi hepsini cozerdi.
     *
     * Sabit onek geriye uyum icin skip_prefixes()'te KALIR; arsiv tarafi bu dizini
     * ayrica REALPATH ile eler (Yedekalma_Rest_Bridge::ya_key_dir_real).
     *
     * @return string Mutlak dizin yolu ('' = hesaplanamadi)
     */
    public static function fallback_key_dir() {
        $p = self::fallback_key_path();
        if ( $p !== '' ) { return dirname( $p ); }
        // fallback_key_path() adaylari YAZILABILIRLIK ile suzer (WP-820). Elemek icin
        // yazilabilirlik SART DEGIL: salt-okunur uploads'ta dizin diskte durabilir ve
        // yine de arsive girmemelidir. Bu yuzden taban dogrudan sorulur.
        if ( class_exists( 'Yedekalma_Rest_Bridge' )
             && method_exists( 'Yedekalma_Rest_Bridge', 'ya_uploads_basedir' ) ) {
            $r    = Yedekalma_Rest_Bridge::ya_uploads_basedir();
            $base = is_array( $r ) ? (string) $r[0] : '';
            if ( $base !== '' ) { return rtrim( $base, '/' . chr( 92 ) ) . '/.yedekalma'; }
        }
        return '';
    }

    /**
     * ═══ SEC-903 (denetim 2026-08-25): ANAHTAR TEK BAŞINA YETERLİ OLMAKTAN ÇIKARILDI ═══
     *
     * Eski biçim `<?php exit; ... // KEY:<hex>` idi ve korumanın TAMAMI ikisine dayanıyordu:
     * PHP'nin dosyayı ÇALIŞTIRMASI ve `.htaccess` "Require all denied". İkisi de sahada
     * çökebilir: **nginx `.htaccess` OKUMAZ** ve yaygın WP sıkılaştırması `uploads/` altında
     * PHP çalıştırmayı kapatır. İkisi birleştiğinde `fbk.php` STATİK dosya olarak servis
     * edilir ve `// KEY:<hex>` DÜZ METİN döner — o anahtar `api_token`, `pull_secret`, BYOK
     * parolası ve FTP/S3 sırlarını çözer. `client_agent/ya_env.php:171` bu tuzağı yazılı
     * olarak kabul ediyordu; WP dalında karşılığı konmamıştı (`d7b71b4a` "ayrı madde" dedi).
     *
     * ÇÖZÜM: gövde artık `wp-config.php`taki sabitlerden türeyen bir maskeyle XOR'lanır.
     * `wp-config.php` web'den okunamaz, dolayısıyla dosya düz metin servis edilse bile
     * içindeki 64 hex TEK BAŞINA hiçbir ciphertext'i açmaz.
     *
     * ⚠ NEDEN `AUTH_KEY` DEĞİL: bu dosya YALNIZCA `AUTH_KEY` tanımsız/boşken kullanılır
     *   (`get_secret_key()`:146 — AUTH_KEY varsa anahtar ondan türer ve dosyaya hiç
     *   bakılmaz). Yani maskeyi `AUTH_KEY`e bağlamak, tam da kullanıldığı durumda BOŞ
     *   maske üretirdi. Bu yüzden kaynak DİĞER TUZLARDIR.
     *
     * ═══ QA-960 (denetim 2026-08-26): `DB_*` MALZEMEDEN ÇIKARILDI ══════════════════
     * Liste eskiden tuzların ardına `DB_PASSWORD, DB_NAME, DB_USER, DB_HOST` ekliyordu.
     * Gerekçe "bir WP önyüklenebiliyorsa `DB_*` DAİMA tanımlıdır" idi — doğru ama YANLIŞ
     * SORUNUN cevabı: mesele TANIMLI olmaları değil, DEĞİŞMEZ olmaları. `DB_*` sabitleri
     * sahada rutin olarak değişir:
     *   · DB parolası rotasyonu           · `localhost` ↔ `127.0.0.1`
     *   · DB adı/kullanıcı değişimi       · SİTE TAŞIMA / GERİ YÜKLEME
     * Sonuncusu bu eklentinin KENDİ TANITILAN ÖZELLİĞİDİR: müşteri yedeğini yeni bir
     * hosta geri yükler, `wp-config.php`taki `DB_*` yeni sunucununkiyle değişir ve maske
     * bir daha kurulamaz. Ardından `get_secret_key()` yeni rastgele anahtar üretip dosyayı
     * EZİYORDU → `api_token`, `pull_secret`, BYOK parolası, FTP/SFTP ve S3 sırlarının
     * hepsi GERİ DÖNÜŞSÜZ okunamaz hale geliyordu. `WP-820` notunun anlattığı zincirin
     * sonu: panelin her çağrısı 403, site tarafında hiçbir hata görünmez.
     *
     * Tuzlar da elle yenilenebilir ama bu NADİR ve KASITLI bir işlemdir; `DB_*` ise
     * sıradan bakım sırasında değişir. Hiç tuz tanımlı değilse `wp_config_mask()` boş
     * döner ve yazma tarafı zaten eski (maskesiz) biçime düşer — yani `DB_*`'ı çıkarmak
     * hiçbir kurulumu anahtarsız bırakmaz.
     *
     * ⚠ GERİYE UYUM: sahada `DB_*` İÇEREN `SRC:` listesiyle yazılmış dosyalar olabilir.
     *   Okuma tarafı maskeyi DAİMA dosyadaki `SRC:` listesinden yeniden kurar, yani o
     *   dosyalar okunmaya DEVAM EDER. `get_secret_key()` böyle bir dosyayı okur okumaz
     *   YENİ (DB'siz) maskeyle yeniden yazar — bir kereye mahsus göç.
     *
     * ⚠ GERİYE UYUM ŞART: sahada üretilmiş DÜZ `// KEY:` dosyaları okunmaya devam eder
     *   (biçim işareti `KEY2:`; işaret yoksa eski biçim kabul edilir). Aksi hâlde mevcut
     *   kurulumlarda `api_token`/`pull_secret` çözülemez ve YEDEKLEME DURUR.
     *   Var olan düz dosyalar BİLEREK yerinde bırakılır (yeniden yazmak, maske kaynağı
     *   sonradan değişirse geri dönüşü olmayan anahtar kaybı riski üretirdi).
     *
     * @return array( isimler_csv, maske_32bayt ) — kaynak yoksa array( '', '' )
     */
    private static function wp_config_mask( $isimler = '' ) {
        // SIRA SABİTTİR: okuma tarafı dosyadaki `SRC:` listesini AYNI sırayla yeniden kurar.
        // QA-960: `DB_PASSWORD, DB_NAME, DB_USER, DB_HOST` BU LİSTEDEN ÇIKARILDI —
        // gerekçesi yukarıdaki docblock'ta. Geri EKLEMEYİN: bu dört sabit sıradan
        // bakımda (parola rotasyonu, host değişimi, site taşıma) değişir ve maskeyi
        // kalıcı olarak kurulamaz yapar. `$isimler` dolu geldiğinde liste DOSYADAN
        // gelir — eski dosyalarda `DB_*` hâlâ bulunabilir, o yol bilerek korunuyor.
        $aday = ( $isimler === '' )
            ? array( 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT' )
            : explode( ',', $isimler );
        $kullanilan = array();
        $malzeme    = '';
        foreach ( $aday as $ad ) {
            $ad = trim( $ad );
            if ( $ad === '' || ! defined( $ad ) ) continue;
            $d = constant( $ad );
            if ( ! is_string( $d ) || $d === '' ) continue;
            $kullanilan[] = $ad;
            $malzeme     .= $ad . '=' . $d . ';';
        }
        // Okuma tarafında AYNI isim kümesi yeniden kurulamadıysa maske de kurulamaz.
        // Bu durumda '' döneriz ve çağıran anahtarı OKUNAMADI sayar — YANLIŞ (çöp) bir
        // anahtar döndürmek sessiz veri bozulması olurdu.
        if ( $isimler !== '' && implode( ',', $kullanilan ) !== $isimler ) return array( '', '' );
        if ( ! $kullanilan ) return array( '', '' );
        return array( implode( ',', $kullanilan ), hash( 'sha256', 'ya-fbk|' . $malzeme, true ) );
    }

    /** İki eşit uzunlukta ikili dizeyi XOR'lar (maske uzunluğu 32 bayt = anahtar boyu). */
    private static function xor_bytes( $a, $b ) {
        $out = '';
        $n   = strlen( $a );
        for ( $i = 0; $i < $n; $i++ ) { $out .= chr( ord( $a[ $i ] ) ^ ord( $b[ $i % strlen( $b ) ] ) ); }
        return $out;
    }

    /**
     * QA-960: SON OKUMANIN SONUCU. `write_fallback_key_file()` buna bakarak "üzerine
     * yazmak GÜVENLİ mi?" kararını verir.
     *   ''         → dosya yok / hiç okunmadı (yazmak güvenli, kaybedilecek bir şey yok)
     *   'ok'       → çözüldü (yeniden yazmak güvenli — anahtar elimizde)
     *   'coz_fail' → GÖVDE VAR ama ÇÖZÜLEMEDİ (üzerine YAZMAK = anahtarı yok etmek)
     *   'eski_src' → çözüldü ama maske listesi eski (DB_* içeriyor) → göç gerek
     */
    private static $fbk_durum = '';

    /** DB dışı dosyadan hex anahtarı oku ('' = yok/okunamadı). */
    private static function read_fallback_key_file() {
        self::$fbk_durum = '';
        $path = self::fallback_key_path();
        if ( $path === '' || ! is_readable( $path ) ) return '';
        $raw = @file_get_contents( $path );
        if ( ! is_string( $raw ) ) return '';

        // SEC-903 YENİ BİÇİM: maskelenmiş gövde. `KEY2:` dizgesi `KEY:` içermez, bu yüzden
        // eski desenle karışmaz — sıra yine de önce YENİ biçimdir.
        if ( preg_match( '/KEY2:([0-9a-f]{64})/', $raw, $m2 )
             && preg_match( '/SRC:([A-Z0-9_,]+)/', $raw, $ms )
             && preg_match( '/FP:([0-9a-f]{8})/', $raw, $mf ) ) {
            list( $isimler, $maske ) = self::wp_config_mask( $ms[1] );
            // ═══ QA-960: BURASI ESKİDEN SESSİZCE '' DÖNÜYORDU ═══════════════════════
            // Çağıran (`get_secret_key()`) bunu "dosya yok" sayıp YENİ rastgele anahtar
            // üretiyor ve dosyayı EZİYORDU. Oysa "çözemedim" ile "yok" apayrı iki durum:
            // ilkinde diskte HÂLÂ gerçek anahtar duruyor. Durumu işaretliyoruz ki yazma
            // tarafı önce yedek alsın ve operatör haberdar olsun.
            if ( $maske === '' ) {                                 // kaynak sabitler kayıp
                self::$fbk_durum = 'coz_fail';
                self::fbk_uyar( 'maske kaynagi kurulamadi (SRC: ' . $ms[1] . ')' );
                return '';
            }
            if ( substr( bin2hex( $maske ), 0, 8 ) !== $mf[1] ) {   // değerler DEĞİŞMİŞ
                self::$fbk_durum = 'coz_fail';
                self::fbk_uyar( 'parmak izi uyusmadi — maske kaynagindaki bir deger DEGISMIS (SRC: ' . $ms[1] . ')' );
                return '';
            }
            unset( $isimler );
            // QA-960 göçü: dosya `DB_*` içeren ESKİ malzemeyle yazılmış. Anahtarı
            // okuyabildik; artık DB'ye bağlı olmayan yeni maskeye taşınmalı, yoksa bir
            // sonraki DB parolası değişikliğinde okunamaz hale gelir.
            self::$fbk_durum = ( strpos( $ms[1], 'DB_' ) !== false ) ? 'eski_src' : 'ok';
            self::fbk_uyari_temizle();   // durum düzeldiyse uyarı ekranda ASILI KALMASIN
            return bin2hex( self::xor_bytes( hex2bin( $m2[1] ), $maske ) );
        }

        // ESKİ BİÇİM (geriye uyum — sahadaki kurulumlar çalışmaya devam etmeli).
        if ( preg_match( '/KEY:([0-9a-f]{64})/', $raw, $m ) ) {
            self::$fbk_durum = 'ok';
            self::fbk_uyari_temizle();
            return $m[1];
        }
        // Dosya VAR ama tanınan hiçbir biçimde değil (kısmi yazma / bozulma). Bu da
        // "yok" DEĞİLDİR — içinde kurtarılabilir bir şey olabilir, ezmeyelim.
        if ( trim( $raw ) !== '' ) {
            self::$fbk_durum = 'coz_fail';
            self::fbk_uyar( 'dosya taninan bir bicimde degil (bozulma?)' );
        }
        return '';
    }

    /**
     * QA-960: anahtar okunamadığında SESSİZ KALMA. Bugünkü hata yönü "sessiz ve geri
     * dönüşsüz"dü; en azından sunucu günlüğüne düşsün ve yöneticiye görünsün.
     * (Bildirim `Yedekalma_Admin::show_notices()` tarafından basılır — `WP-820`
     * uyarısıyla aynı desen.)
     */
    private static function fbk_uyar( $sebep ) {
        @error_log( '[Yedekalma] fallback sifreleme anahtari OKUNAMADI: ' . $sebep
            . ' — dosya EZILMEDI, kopyasi fbk-onceki.php olarak saklandi.' );
        if ( function_exists( 'update_option' ) ) {
            update_option( 'yedekalma_fbk_okunamadi', array(
                'at'     => gmdate( 'Y-m-d H:i:s' ),
                'sebep'  => (string) $sebep,
            ), false );
        }
    }

    /** QA-960: anahtar yeniden okunabilir hâle geldiyse uyarıyı kaldır (asılı kalmasın). */
    private static function fbk_uyari_temizle() {
        if ( function_exists( 'get_option' ) && function_exists( 'delete_option' )
             && get_option( 'yedekalma_fbk_okunamadi' ) ) {
            delete_option( 'yedekalma_fbk_okunamadi' );
        }
    }

    /** Hex anahtarı DB dışı, web'den erişilemez .php dosyasına yaz. */
    private static function write_fallback_key_file( $hex ) {
        $path = self::fallback_key_path();
        if ( $path === '' ) return false;
        $dir = dirname( $path );
        if ( ! is_dir( $dir ) ) { @mkdir( $dir, 0700, true ); }
        if ( ! is_dir( $dir ) ) return false;

        // ═══ QA-960: ÇÖZÜLEMEYEN DOSYANIN ÜZERİNE YAZMA — ÖNCE KOPYASINI SAKLA ═════════
        // Zincirin geri dönüşsüz halkası tam BURASIYDI: okuma başarısız olunca çağıran
        // yeni rastgele bir anahtar üretiyor ve bu satır GERÇEK anahtarı diskten siliyordu.
        // Bir daha kurtarma yolu yoktu; `api_token`, `pull_secret`, BYOK parolası, FTP/SFTP
        // ve S3 sırlarının hepsi o anahtara bağlı.
        //
        // Yedek adı `.php` UZANTILI: dizin `.htaccess` ile korunuyor ama nginx `.htaccess`
        // OKUMAZ (SEC-903'ün ta kendisi). `.bak` uzantısı statik servis edilip gövdeyi
        // sızdırırdı; `.php` en azından `exit;` korumasını sürdürür.
        //
        // MEVCUT YEDEĞİN ÜZERİNE YAZILMAZ: ilk yedek ORİJİNAL anahtarı taşır. İkinci bir
        // arıza turunda onu ezmek, kurtarmaya değer tek dosyayı kaybetmek olurdu.
        if ( self::$fbk_durum === 'coz_fail' && is_readable( $path ) ) {
            $yedek = $dir . '/fbk-onceki.php';
            if ( ! file_exists( $yedek ) ) {
                if ( @copy( $path, $yedek ) ) { @chmod( $yedek, 0600 ); }
            }
        }
        // Doğrudan HTTP erişiminde exit; → anahtar gövdesi asla servis edilmez.
        // Ek koruma: dizine deny .htaccess (Apache) + boş index.php.
        // WP-006: govde TEK KAYNAKTAN. Buradaki kopya `<IfModule>` sarmalayicisiz yaziyordu
        // (Apache 2.2'de `Require all denied` TANINMAZ -> 500) ve mevcut `.htaccess`i
        // KOSULSUZ eziyordu. Ikisi de duzeldi: sarmalayici geldi, ezme kosula baglandi.
        if ( ! file_exists( $dir . '/.htaccess' ) && function_exists( 'yedekalma_htaccess_deny' ) ) {
            @file_put_contents( $dir . '/.htaccess', yedekalma_htaccess_deny() );
        }
        if ( ! file_exists( $dir . '/index.php' ) ) {
            @file_put_contents( $dir . '/index.php', "<?php // silence\n" );
        }
        // SEC-903: gövde ARTIK maskelidir. `.htaccess` + "PHP çalışır" varsayımı nginx'te ve
        // uploads'ta PHP kapalıyken çöker; o hâlde dosya statik servis edilir. Maskeli gövde
        // servis edilse bile TEK BAŞINA hiçbir ciphertext'i açmaz — maske wp-config.php'de.
        list( $src, $maske ) = self::wp_config_mask();
        if ( $maske !== '' ) {
            $body = "<?php exit; /* yedekalma fallback enc key — DO NOT SHARE */"
                  . " // KEY2:" . bin2hex( self::xor_bytes( hex2bin( $hex ), $maske ) )
                  . " // SRC:" . $src
                  . " // FP:" . substr( bin2hex( $maske ), 0, 8 ) . "\n";
        } else {
            // Maske kaynağı YOK (wp-config sabitlerinin hiçbiri okunamıyor — pratikte
            // önyüklenemeyen bir WP). Anahtarı hiç yazmamak yedeklemeyi durdururdu; eski
            // biçime düşülür ve bu, bilinen bir zayıflıktır (SEC-903 artık gövdede).
            $body = "<?php exit; /* yedekalma fallback enc key — DO NOT SHARE */ // KEY:" . $hex . "\n";
        }
        $ok = @file_put_contents( $path, $body, LOCK_EX );
        if ( $ok !== false ) { @chmod( $path, 0600 ); return true; }
        return false;
    }

    /** WP-010: bu sunucuda sır ŞİFRELENEBİLİR mi (ext-openssl)? */
    public static function can_encrypt() {
        return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' )
            && function_exists( 'openssl_random_pseudo_bytes' );
    }

    /**
     * Sırrı şifreler: base64( IV(16) . AES-256-CBC ). Şifrelenemezse '' — ASLA düz metin.
     *
     * ══ WP-010 (denetim 2026-09-09): ext-openssl YOKKEN DÜZ base64 YAZILIYORDU ══
     * Eski dal `return base64_encode( $plaintext );` idi: sır ŞİFRESİZ saklanıyor ama
     * `*_encrypted` / `*_enc` adlı alana yazıldığı için şifreli SANILIYORDU — sınıf
     * docblock'u da "DB dump'ı çalınsa bile token açığa çıkmaz" diyordu. Artık yazılmaz:
     * '' döner ve yöneticiye kalıcı uyarı düşer. '' gören çağıran kaydetmeyi REDDETMELİDİR;
     * `sifrele_zorunlu()` ve `sifreli_sakla()` bunu tek satıra indirir.
     * Şifreli biçim DEĞİŞMEDİ (önek YOK): eski sürüme dönen bir site ve kaldırma betiğinin
     * kendi çözücüsü (uninstall.php) aynı değeri okumaya devam eder.
     */
    public function encrypt( $plaintext ) {
        if ( ! self::can_encrypt() ) {
            self::openssl_yok_isaretle();
            return '';
        }
        $key = $this->get_secret_key();
        $iv  = openssl_random_pseudo_bytes( 16 );
        $enc = openssl_encrypt( (string) $plaintext, 'aes-256-cbc', self::enc_key( $key ), OPENSSL_RAW_DATA, $iv );
        // openssl_encrypt false dönerse eski kod base64(IV) yazıyordu: çözülünce '' veren ama
        // "kaydedildi" görünen boş bir sır. Fail-closed: hiç yazma.
        if ( ! is_string( $enc ) || $enc === '' || ! is_string( $iv ) || strlen( $iv ) !== 16 ) { return ''; }

        // ══ SEC-400 (denetim 2026-09-24): BÜTÜNLÜK ETİKETİ EKLENDİ (enc2:) ═════════════
        // ESKİ BİÇİM `base64(IV[16] + AES-256-CBC)` idi ve BÜTÜNLÜK ETİKETİ YOKTU.
        // Bu yolla şifrelenenler: `api_token_encrypted`, **`enc_passphrase_encrypted` =
        // BYOK yedek şifreleme parolası**, BYOS `password_enc`, S3 `secret_key_enc`,
        // FTP/DB `pass_enc`. `wp_options`'a yazabilen biri (başka bir eklentideki SQLi,
        // paylaşımlı hostingde DB erişimi) ANAHTARI HİÇ BİLMEDEN `base64("kendi-degeri")`
        // yazarak BYOK parolasını ya da S3 kimlik bilgisini KENDİ SEÇTİĞİ değere
        // çevirebilirdi → sonraki yedekler saldırganın anahtarıyla şifrelenir / saldırganın
        // deposuna giderdi. MAC bu sınıfın tamamını (CBC bit-flipping DAHİL) kapatır.
        //
        // ⚠ BU DEPODAKİ İKİ KARDEŞ BUNU ZATEN YAPIYORDU — tek aykırı bu dosyaydı:
        //   `backend/src/Services/EncryptionService.php` (macKeys + hash_equals) ve
        //   `client_agent/ya_secrets.php` (`enc1:` → `enc2:` göçü, *"MAC tutmazsa
        //   openssl_decrypt HİÇ çağrılmaz"*). Biçim öneki ve göç şablonu oradan alındı.
        // ⚠ ŞİFRELEME ve MAC ANAHTARLARI AYRIK: aynı anahtarı iki ilkel için kullanmak
        //   (SEC-403'te DR paketinde düzeltilen sınıf) ileriye dönük bir zafiyettir.
        // ⚠ MAC IV'İ VE ÖNEKİ DE KAPSAR: aksi halde saldırgan öneki söküp değeri "eski
        //   biçim" gibi gösterip zayıf yola düşürebilirdi (downgrade).
        $mac = hash_hmac( 'sha256', self::ENC2_ONEK . $iv . $enc, self::mac_key( $key ), true );

        return self::ENC2_ONEK . base64_encode( $iv . $mac . $enc );
    }

    /**
     * ══ WP-010: İKİ BİÇİM AYIRT EDİLİR — ÖNEKLE DEĞİL, YAPIYLA ══
     * Sahada iki biçim bulunabilir, ikisi de düz base64'tür ve ikisini ayıran bir işaret YOKTU:
     *   (a) şifreli : base64( IV + N×16 bayt AES-CBC ) → rastgele İKİLİ, ≥32 bayt, 16'nın katı
     *   (b) ESKİ    : base64( DÜZ METİN ) — ≤1.65.0'ın openssl'siz sunucuda yazdığı değer
     * Eski kod openssl gelip gidince ayrışıyordu: openssl VARKEN (b)'yi AES ile çözmeye çalışıp
     * '' dönüyor (bağlantı sessizce kopuyordu), YOKKEN (a)'yı base64_decode edip RASTGELE
     * BAYTLARI sır diye döndürüyordu. Ayrım: çözülen baytlar METİN ise (geçerli UTF-8, kontrol
     * karakteri yok) (b)'dir. Rastgele ≥32 baytın bu testi geçme olasılığı ~1e-11. Sıra
     * BİLİNÇLİ: önce AES denemek, 16'nın katı uzunluktaki bir (b)'yi ~1/256 olasılıkla "geçerli
     * dolgu" sanıp ÇÖP döndürürdü. (b) okunmaya DEVAM EDER (güncellemeden sonra kurulum
     * bağlantıyı kaybetmesin); yazım artık yalnız (a) üretir. Çözülemeyen değer için '' — asla çöp.
     */
    public function decrypt( $cipher, $anahtar_uret = true ) {
        if ( ! is_string( $cipher ) || $cipher === '' ) return '';

        // ── SEC-400: YENİ BİÇİM (enc2:) — bütünlük etiketi DOĞRULANIR ────────────────
        // Sıra bilinçli: önek varsa BAŞKA hiçbir yola düşülmez. MAC tutmazsa
        // `openssl_decrypt` HİÇ ÇAĞRILMAZ (padding-oracle yüzeyi kapalı) ve '' döner —
        // çağıran boş sırrı zaten REDDEDER (`sifrele_zorunlu` sözleşmesi).
        if ( strncmp( $cipher, self::ENC2_ONEK, strlen( self::ENC2_ONEK ) ) === 0 ) {
            if ( ! self::can_encrypt() ) { self::openssl_yok_isaretle(); return ''; }
            $raw2 = base64_decode( substr( $cipher, strlen( self::ENC2_ONEK ) ), true );
            if ( ! is_string( $raw2 ) || strlen( $raw2 ) < 16 + 32 + 16 ) { return ''; }
            $iv2   = substr( $raw2, 0, 16 );
            $mac2  = substr( $raw2, 16, 32 );
            $data2 = substr( $raw2, 48 );
            if ( strlen( $data2 ) % 16 !== 0 ) { return ''; }
            $key2 = $this->get_secret_key( $anahtar_uret );
            if ( $key2 === '' ) { return ''; }
            $bekle = hash_hmac( 'sha256', self::ENC2_ONEK . $iv2 . $data2, self::mac_key( $key2 ), true );
            if ( ! hash_equals( $bekle, $mac2 ) ) { return ''; }
            $out2 = openssl_decrypt( $data2, 'aes-256-cbc', self::enc_key( $key2 ), OPENSSL_RAW_DATA, $iv2 );

            return $out2 === false ? '' : $out2;
        }

        $raw = base64_decode( $cipher, true );
        if ( ! is_string( $raw ) || $raw === '' ) return '';
        if ( self::duz_metin_mi( $raw ) ) {
            return $raw;   // (b) eski openssl'siz yazım — geriye uyum
        }
        if ( ! self::can_encrypt() ) {   // (a) ama çözecek araç yok → çöp DÖNDÜRME
            self::openssl_yok_isaretle();
            return '';
        }
        $n = strlen( $raw );
        if ( $n < 32 || $n % 16 !== 0 ) return '';
        $iv   = substr( $raw, 0, 16 );
        $data = substr( $raw, 16 );
        $key  = $this->get_secret_key( $anahtar_uret );
        if ( $key === '' ) return '';   // WP-1301: üretme kapalı ve anahtar yok → çözülemez
        $out  = openssl_decrypt( $data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
        return $out === false ? '' : $out;
    }

    /**
     * SEC-400: YENİ ŞİFRELİ BİÇİM ÖNEKİ. Kardeş `client_agent/ya_secrets.php` ile AYNI
     * adlandırma (`enc2:`) — iki modül aynı kavramı iki farklı adla anmasın.
     * ⚠ ESKİ (öneksiz) biçim OKUNMAYA DEVAM EDER; YAZIM yalnız bunu üretir. Güncellemeden
     *   sonra kurulum bağlantıyı KAYBETMEZ ve kayıtlar kendiliğinden yeni biçime geçer
     *   (her kaydetmede yeniden şifrelenir).
     */
    const ENC2_ONEK = 'enc2:';

    /** SEC-400: şifreleme anahtarı — MAC anahtarından AYRIK (etki alanı ayrımı). */
    private static function enc_key( $key ) {
        return hash( 'sha256', (string) $key . '|enc', true );
    }

    /** SEC-400: MAC anahtarı — şifreleme anahtarından AYRIK. */
    private static function mac_key( $key ) {
        return hash( 'sha256', (string) $key . '|mac', true );
    }

    /** WP-010: çözülen baytlar METİN mi (eski openssl'siz yazım)? Sekme/satır sonu serbest. */
    private static function duz_metin_mi( $b ) {
        if ( ! preg_match( '//u', $b ) ) return false;
        return ! preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $b );
    }

    /**
     * WP-010: şifrele ya da GÖRÜNÜR biçimde reddet. AJAX kaydetme işleyicileri içindir:
     * '' yazıp "kaydedildi" demek (parola sessizce boşalır) tam olarak kapatılan hatadır.
     * AJAX'ta JSON hatasıyla ÇIKAR (döndürmez); başka bağlamda istisna fırlatır.
     * Boş girdi boş döner — korunacak bir sır yoktur.
     */
    public function sifrele_zorunlu( $plaintext ) {
        if ( (string) $plaintext === '' ) { return ''; }
        $c = $this->encrypt( $plaintext );
        if ( $c !== '' ) { return $c; }
        if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && function_exists( 'wp_send_json_error' ) ) {
            wp_send_json_error( array(
                'message' => wp_strip_all_tags( self::openssl_yok_mesaji() ),
                'code'    => 'openssl_missing',
            ), 500 );
        }
        throw new \RuntimeException( 'WP-010: sir sifrelenemedi (ext-openssl yok) — sifresiz SAKLANMADI.' );
    }

    /**
     * ══ WP-1301 (2026-09-13): ESKİ DÜZ SIRLARIN GÖÇÜ ══
     * ≤1.65.0 openssl'siz sunucuda sırları DÜZ base64 yazıyordu (`decrypt()`in (b) biçimi).
     * openssl sonradan gelse de değer bir sonraki KAYDA kadar düz kalıyordu — okunuyor ama bir
     * DB dump'ı onu açık veriyordu. Bu yardımcı openssl VARKEN bir kez şifreli biçime taşır.
     * Kapsam ADLA değil DESENLE: sır taşıyan her anahtar `_enc` / `_encrypted` ile biter (yeni
     * alanlar kendiliğinden girer). Yalnız (b) dokunulur; şifreli, boş ve metin olmayan değerler
     * AYNEN kalır. Çağıran: `admin_init` (sürüm başına bir kez, `yedekalma.php`).
     * @return int taşınan değer sayısı
     */
    public function duz_sirlari_tasi() {
        if ( ! self::can_encrypt() ) { return 0; }
        $n = 0;
        foreach ( array( YEDEKALMA_OPTION_KEY, 'yedekalma_pro_config' ) as $ad ) {
            $v = get_option( $ad, null );
            if ( ! is_array( $v ) ) { continue; }
            $once = $n;
            $v    = $this->duz_sir_agaci( $v, $n );
            if ( $n > $once ) { update_option( $ad, $v, false ); }
        }
        $yeni = $this->duz_ise_sifrele( get_option( 'yedekalma_pull_secret_encrypted', '' ) );
        if ( $yeni !== null ) { update_option( 'yedekalma_pull_secret_encrypted', $yeni, false ); $n++; }
        return $n;
    }

    /**
     * `admin_init` kancası (WP-1301): göçü SÜRÜM BAŞINA bir kez koşar. openssl yoksa damga
     * YAZILMAZ → openssl geldiği ilk yönetici girişinde koşar.
     */
    public static function duz_sir_gocu_kancasi() {
        if ( ! self::can_encrypt() || ! defined( 'YEDEKALMA_VERSION' ) ) { return; }
        if ( get_option( 'yedekalma_duz_sir_gocu' ) === YEDEKALMA_VERSION ) { return; }
        ( new self() )->duz_sirlari_tasi();
        update_option( 'yedekalma_duz_sir_gocu', YEDEKALMA_VERSION, false );
    }

    /** @return array aynı ağaç; `_enc`/`_encrypted` anahtarlı düz değerler şifrelenmiş */
    private function duz_sir_agaci( array $a, &$n ) {
        foreach ( $a as $k => $v ) {
            if ( is_array( $v ) ) { $a[ $k ] = $this->duz_sir_agaci( $v, $n ); continue; }
            if ( is_string( $k ) && preg_match( '/(_enc|_encrypted)$/', $k ) ) {
                $yeni = $this->duz_ise_sifrele( $v );
                if ( $yeni !== null ) { $a[ $k ] = $yeni; $n++; }
            }
        }
        return $a;
    }

    /** Değer (b) biçimindeyse şifreli karşılığı; değilse null (dokunma). */
    private function duz_ise_sifrele( $deger ) {
        if ( ! is_string( $deger ) || $deger === '' ) { return null; }
        $raw = base64_decode( $deger, true );
        if ( ! is_string( $raw ) || $raw === '' || ! self::duz_metin_mi( $raw ) ) { return null; }
        $c = $this->encrypt( $raw );
        return $c !== '' ? $c : null;
    }

    /** WP-010: sırrı şifreleyip seçeneğe yazar; şifrelenemezse HİÇBİR ŞEY yazmaz, false döner. */
    public function sifreli_sakla( $option, $plaintext ) {
        $c = $this->encrypt( $plaintext );
        if ( $c === '' ) { return false; }
        update_option( $option, $c, false );
        return true;
    }

    /**
     * WP-010: openssl yokluğunu yöneticiye GÖRÜNÜR kıl. Damga BİR KEZ yazılır (WP-917 dersi:
     * bu yol `authed()` üzerinden kimliksiz isteklerde de koşar; her istekte UPDATE, uzaktan
     * tetiklenen bir yazma + log-taşırma primitifi olurdu).
     */
    private static function openssl_yok_isaretle() {
        if ( ! function_exists( 'get_option' ) || get_option( 'yedekalma_openssl_yok' ) ) { return; }
        update_option( 'yedekalma_openssl_yok', gmdate( 'Y-m-d H:i:s' ), false );
        @error_log( '[Yedekalma] WP-010: ext-openssl YOK — sirlar sifrelenemiyor; sifresiz YAZILMIYOR.' );
    }

    public static function openssl_yok_mesaji() {
        return __( '<strong>Yedekalma: bu sunucuda PHP OpenSSL eklentisi (ext-openssl) yok.</strong> Bağlantı anahtarı, yedek şifreleme parolası ve depolama/e-posta/veritabanı parolaları bu eklenti olmadan şifrelenemez: yeni değerler <strong>kaydedilmez</strong> (şifresiz saklamıyoruz) ve daha önce şifreli kaydedilenler okunamaz. Barındırma sağlayıcınızdan ext-openssl eklentisini etkinleştirmesini isteyin, ardından ayarı yeniden kaydedin.', 'yedekalma' );
    }

    /** WP-010: yönetici uyarısı (`Yedekalma_Admin::show_notices()` çağırır). Düzelirse kendini siler. */
    public static function openssl_uyarisi_bas() {
        if ( ! get_option( 'yedekalma_openssl_yok' ) ) { return; }
        if ( self::can_encrypt() ) { delete_option( 'yedekalma_openssl_yok' ); return; }
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        echo '<div class="notice notice-error"><p>' . wp_kses_post( self::openssl_yok_mesaji() ) . '</p></div>';
    }
}
