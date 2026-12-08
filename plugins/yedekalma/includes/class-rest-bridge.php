<?php
/**
 * Yedekalma — REST Köprüsü.
 *
 * yedekalma.com ile site arasındaki güvenli (pull_secret korumalı) HTTPS uç noktaları.
 * FTP/şifre GEREKTİRMEZ — gerçek plug-and-play yedek.
 *
 * ⚠ KİMLİK: pull_secret `X-Yedekalma-Secret` HEADER'ında gelir. Query-param (?secret=)
 * fallback'i 2026-07-27'de KALDIRILDI — bu sır tam DB dökümü + dosya okuma yetkisi verir
 * ve access-log'a sızması kabul edilemez. Aşağıdaki listede ?secret= YAZMAMASI bilinçlidir.
 *
 * KEŞİF/ÖLÇÜM (GET):  ping · nettest · provision · config-summary · size
 * YEDEK/İNDİRME:      direct-backup (POST) · dl (public token) · dl-remove (POST)
 * GERİ YÜKLEME (POST): direct-restore  (restore-zip/db/wpconfig KALDIRILDI — BKP-208)
 *
 * Bu liste 2026-08-11'de GERÇEĞE UYDURULDU: eskiden burada duran /db ve /files uçları
 * emekli "pull" kanalına aitti ve panel onları yıllardır çağırmıyordu (bkz. gövdedeki
 * mezar taşı). Docblock'un koddan sapması, taramanın kendisini de yanıltmıştı.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ── SEC-902/SEC-907: GİRİŞ KORUMALARI BU DOSYANIN BAĞIMLILIĞIDIR ────────────────────
// Kendi bağımlılığını KENDİ yükler. Alternatif, `yedekalma.php` içindeki DÖRT ayrı
// `require_once` yerine guard satırı eklemekti; biri unutulduğunda `Yedekalma_Rest_Guard`
// tanımsız kalır ve /direct-restore ölümcül hatayla 500 döner. Unutulacak adımı olmayan
// çözüm, hatırlanması gereken dört adımdan iyidir.
// ⚠ YOL SABİT YAZILIR (değişkenle DEĞİL): `check-agent-undefined-fn` require zincirini STATİK
// okur; değişken yollu require ona GÖRÜNMEZ ve yedekalma.php'deki yardımcılar erişilemez sayılır.
if ( ! class_exists( 'Yedekalma_Rest_Guard' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-guard.php' ) ) {
    require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-guard.php';
}
// WP-001: dosya sistemi kapisi + gezgin AYRI bilesende (ARCH-010; bkz. o dosyanin basligi).
if ( ! class_exists( 'Yedekalma_Fs_Guard' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-fs-guard.php' ) ) { require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-fs-guard.php'; }
// WP-3002/3003/3005: /dl ozet+aralik, gzip uye dogrulamasi, dokum karakter kumesi.
if ( ! class_exists( 'Yedekalma_Arsiv_Yardimci' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-arsiv-yardimci.php' ) ) { require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-arsiv-yardimci.php'; }
// 1.68.0 STO-501/502: S3 multipart + Dropbox oturumu motoru (modül ikizi ya_parcali_yukleme.php).
if ( ! class_exists( 'Yedekalma_Parcali_Yukleme' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-parcali-yukleme.php' ) ) { require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-parcali-yukleme.php'; }
// WP-451/454: geri yükleme/doğrulama indiricisi (tek akış + kopma sonrası Range devamı).
if ( ! class_exists( 'Yedekalma_Url_Indirici' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-url-indirici.php' ) ) { require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-url-indirici.php'; }
if ( ! class_exists( 'Yedekalma_Rest_Mail' ) && defined( 'YEDEKALMA_PLUGIN_DIR' )
     && file_exists( YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-mail.php' ) ) { require_once YEDEKALMA_PLUGIN_DIR . 'includes/class-rest-mail.php'; }

// ARCH-010 (2026-10-05): iki büyük metot kümesi TRAIT dosyalarında (görünürlük/API DEĞİŞMEDİ).
// Koşulsuz: trait yoksa sınıf zaten derlenemez — sessizce atlamak yanlış olurdu. `__DIR__`:
// harness'lar YEDEKALMA_PLUGIN_DIR tanımlamadan da bu dosyayı yükleyebilir.
require_once __DIR__ . '/trait-rest-bridge-chunk.php';
require_once __DIR__ . '/trait-rest-bridge-restore.php';
require_once __DIR__ . '/class-geri-yukleme-yardimci.php';   // LOGIC-2240/2243 · RST-2220: URL değişimi + koşu kümesi

class Yedekalma_Rest_Bridge {
    use Yedekalma_Rest_Bridge_Chunk, Yedekalma_Rest_Bridge_Restore;


    const NS         = 'yedekalma/v1';

    /** Panel güdümlü mod durumu (bkz. ep_direct_backup). */
    // RST-205: arşive GERÇEKTEN dökülen DB adları (hedef listesi DEĞİL — envanter bir KAYITTIR).
    private static $ya_dumped_dbs = [];

    private static $ya_db_skipped = [];

    private static $ya_pd = false;
    private static $ya_pd_ticket = null;
    private static $ya_pd_extras = [];
    private static $ya_pd_ack = 0;   // 0 yok · 1 ack · 2 ack + complete_accepted (WP-456)

    /**
     * Parça (chunk) eşzamanlılık kilidinin dosya tanıtıcısı.
     * Sınıf düzeyinde tutulur ki istek boyunca çöp toplayıcı kapatıp kilidi DÜŞÜRMESİN;
     * süreç bitince işletim sistemi kilidi kendiliğinden bırakır.
     *
     * @var resource|null
     */
    private static $ya_chunk_lock = null;

    /**
     * TAM yedek (parçasız direct-backup) çalışma kilidinin dosya tanıtıcısı.
     * Sınıf düzeyinde tutulur ki çöp toplayıcı kapatıp kilidi DÜŞÜRMESİN; süreç bitince
     * işletim sistemi kilidi kendiliğinden bırakır (bayat kilit oluşmaz).
     *
     * @var resource|null
     */
    private static $ya_run_lock = null;
    const OPT_SECRET     = 'yedekalma_pull_secret';           // ESKİ: düz metin (migrasyon için)
    const OPT_SECRET_ENC = 'yedekalma_pull_secret_encrypted'; // #11: AUTH_KEY ile şifreli

    public static function init() {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    /**
     * Pull secret — yoksa güçlü bir tane üret ve sakla (yalnızca yedekalma.com bilir).
     * #11: api_token gibi AUTH_KEY tabanlı AES-256 ile AT-REST ŞİFRELİ saklanır. Bu sır
     * tüm DB dökümü + ABSPATH altı dosya okuma + restore yetkisi verdiğinden düz metin
     * saklanması (DB/yedek sızıntısında) site devralmaya yol açabilirdi.
     */
    public static function get_secret() {
        $auth = new Yedekalma_Auth();

        // 1) Yeni şifreli değer varsa çöz.
        $enc = get_option( self::OPT_SECRET_ENC );
        if ( is_string( $enc ) && $enc !== '' ) {
            $dec = $auth->decrypt( $enc );
            if ( is_string( $dec ) && strlen( $dec ) >= 32 ) {
                return $dec;
            }
            // === WP-820 (denetim 2026-08-22): BURASI FAIL-OPEN'DI ======================
            // Sifreli bir sir VAR ama COZULEMIYOR. Eski kod bu dala dusunce hicbir sey
            // yapmadan asagi akiyor ve (3) numarali dalda YENI bir pull_secret uretip
            // uzerine yaziyordu. Panel ESKI sirri tutmaya devam ettigi icin authed()
            // hash_equals'i duser ve panelin bu siteye attigi HER cagri 403 olur —
            // site tarafinda hicbir hata gorunmeden domain sessizce yedeklenmez hale gelir.
            //
            // "Cozemedim" ile "hic yoktu" AYNI SEY DEGILDIR. Cozememenin en olagan
            // sebebi anahtarin kaybolmasidir (bkz. Yedekalma_Auth::fallback_key_path,
            // tasinmis site) ve o durumda dogru davranis sirri EZMEK degil, GORUNUR
            // olmaktir: yoneticiye uyari birakilir ve mevcut sifreli deger KORUNUR.
            // Sir ancak yonetici eklentiyi panele YENIDEN BAGLADIGINDA degismeli.
            // === WP-917 (denetim 2026-08-28): DAMGA BIR KEZ — HER ISTEKTE DEGIL ========
            // `time()` her cagrida degistigi icin WP'nin "ayni deger -> yazma yok" kisa
            // devresi calismiyordu: bu dal `authed()` uzerinden HER ISTEKTE kosuyor ve
            // `authed()` rota kaydindaki `permission_callback`, yani KIMLIK DOGRULAMASINDAN
            // ONCE. Sonuc: sirri cozulemeyen (zaten bozuk) bir sitede KIMLIKSIZ her istek
            // bir `wp_options` UPDATE'i + bir `error_log` satiri dogurur — uzaktan
            // tetiklenen yazma ve log-tasirma primitifi.
            // Ariza KALICIDIR (anahtar kayip); ilk damga bilgiyi tasimaya yeter, tekrari
            // hicbir sey eklemez. Damga `reset_secret()` ile silinir, sorun surerse
            // yeniden basilir.
            if ( ! get_option( 'yedekalma_secret_undecryptable_at' ) ) {
                update_option( 'yedekalma_secret_undecryptable_at', time(), false );
                if ( function_exists( 'error_log' ) ) {
                    error_log( 'Yedekalma: pull_secret COZULEMEDI (sifreleme anahtari kayip olabilir). '
                        . 'Yeni sir URETILMEDI — panel baglantisi korunuyor. Eklentiyi panelden yeniden baglayin.' );
                }
            }
            return '';   // authed() bunu daima reddeder; sessiz sir rotasyonu YOK.
        }

        // 2) Migrasyon: eski DÜZ METİN değeri şifrele + eskisini sil.
        $legacy = get_option( self::OPT_SECRET );
        if ( is_string( $legacy ) && strlen( $legacy ) >= 32 ) {
            // WP-010: encrypt() artık '' dönebilir (ext-openssl yok) — o hâlde düz değer SİLİNMEZ, sır kaybolmaz.
            if ( $auth->sifreli_sakla( self::OPT_SECRET_ENC, $legacy ) ) { delete_option( self::OPT_SECRET ); }
            return $legacy;
        }

        // 3) Hiç yok → yeni üret, şifreli sakla. WP-010: saklanamıyorsa sır YOK ('' → authed() reddeder);
        $s = bin2hex( random_bytes( 32 ) ); // 64 hex karakter
        if ( ! $auth->sifreli_sakla( self::OPT_SECRET_ENC, $s ) ) { return ''; }   // aksi hâlde HER istekte yeni sır = sessiz 403
        delete_option( self::OPT_SECRET );
        return $s;
    }

    /**
     * Cozulemeyen pull_secret'i BILEREK sifirla ve yenisini uret (WP-820 kurtarma yolu).
     *
     * get_secret() cozemedigi bir sirri artik SESSIZCE ezmiyor (fail-closed) — aksi halde
     * panel eski sirri tutmaya devam ederken site sessizce yedeklenmez hale geliyordu.
     * Ama fail-closed olmak, cikissiz birakmak DEMEK DEGILDIR: sifreleme anahtarini
     * gercekten kaybetmis bir site (tasinma sonrasi) yeniden baglanabilmelidir.
     *
     * Bu yuzden sifirlama ACIK BIR YONETICI EYLEMIDIR: wp-admin uyarisindaki dugme, nonce
     * ve `manage_options` ile korunur. Otomatik cagrilmaz — otomatik olsaydi duzelttigimiz
     * sessiz rotasyonun ta kendisi olurdu.
     *
     * Sifirlamadan SONRA yonetici eklentiyi panele yeniden baglamalidir; yeni sir ancak
     * o zaman panele ulasir.
     */
    public static function reset_secret() {
        delete_option( self::OPT_SECRET_ENC );
        delete_option( self::OPT_SECRET );
        delete_option( 'yedekalma_secret_undecryptable_at' );
        return self::get_secret();   // (3) numarali dal: yeni sir uretir ve sifreli saklar
    }

    public static function check_permission( $req ) {
        return self::authed( $req );
    }

    /**
     * PROVISION izni — pull_secret DEĞİL, hesabın API TOKEN'ı ile doğrular (panel bu token'ı
     * üretti; site aynısını sakladı → eşleşir). Token YALNIZ Authorization: Bearer header'ında
     * (query DEĞİL → access-log sızıntısı yok). Böylece egress-engelli sitelerde panel INBOUND
     * gelip pull_secret'ı güvenle çekebilir. Token zaten yedek tetikleme yetkisi taşıdığından,
     * onu bilen tarafa pull_secret vermek yeni bir ifşa yüzeyi açmaz.
     */
    public static function provision_permission( $req ) {
        // WP-005: karar + gerekce `Yedekalma_Rest_Guard::provision_yetkili()` icinde.
        return Yedekalma_Rest_Guard::provision_yetkili( $req, (string) ( new Yedekalma_Auth() )->get_token() );
    }

    /**
     * GET /provision — panele güvenli veri-çekme kanalını döndürür (pull_secret + REST pull URL
     * + site bilgisi). Yalnız provision_permission (API token) geçen çağrılara. Panel bunu DB'ye
     * yazar; sonraki DB/dosya/e-posta özeti çekimleri normal pull_secret ile çalışır.
     */
    public static function ep_provision( $req ) {
        // WP-514: gövde içi yetki TEKRARI — 9 kardeş uç bunu yapıyor, bu uç yapmıyordu ve
        // tam da `pull_secret`'ı veren uçtu. `permission_callback` bugün zorunlu, yani açık
        // bir kapı DEĞİL; ama `rest_request_before_callbacks` kısa devre edilirse ya da bu
        // geri çağrı dahili olarak çağrılırsa, sırrı veren uç savunmasız kalan TEK uç olurdu.
        // Kural: en pahalı sırrı veren uç, en az korunan uç OLAMAZ. (WP-005 → Rest_Guard.)
        if ( ! self::provision_permission( $req ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'forbidden' ], 403 );
        }

        // WP-005 OLCULERI (hiz siniri + olayi gorunur kilma) guard'ta: gerekce orada.
        if ( ! Yedekalma_Rest_Guard::provision_rate_ok() ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'rate_limited',
                'hint' => 'Cok fazla provision istegi. Bir dakika bekleyin.' ], 429 );
        }
        Yedekalma_Rest_Guard::provision_kaydet( $req );

        return new WP_REST_Response( [
            'ok'                 => true,
            'pull_secret'        => self::get_secret(),
            'agent_run_url'      => rest_url( self::NS . '/direct-backup' ),
            'plugin_version'     => defined( 'YEDEKALMA_VERSION' ) ? YEDEKALMA_VERSION : '',
            'cms_version'        => get_bloginfo( 'version' ),
            'php_version'        => phpversion(),
            'woocommerce_active' => class_exists( 'WooCommerce' ) ? 1 : 0,
            'site_url'           => rtrim( strtolower( site_url() ), '/' ),
        ], 200 );
    }

    /**
     * ═══ BU EKLENTİNİN REST YANITLARI ÖNBELLEĞE ALINMAMALI ═══
     *
     * CANLIDA ÖLÇÜLDÜ (2026-08-17): bir müşteri sitesinde LiteSpeed Cache
     * `/wp-json/yedekalma/v1/*` yanıtlarını önbelleğe alıyordu. İki ayrı zarar:
     *
     *  1) PANEL KÖR KALDI. Panelin `config-summary` çağrısına önbellekten BAYAT 401
     *     dönüyordu; aynı çağrı önbellek atlatılınca 200 + doğru veri veriyordu.
     *     Panel kullanıcıya "eklentiyi güncelleyin" diyordu, müşteri güncelliyor, hiçbir
     *     şey değişmiyordu — çünkü sorun eklentide değildi.
     *
     *  2) YETKİLİ YANIT YETKİSİZ ÇAĞIRANA SUNULDU. GEÇERSİZ sırla yapılan bir `size`
     *     çağrısı 200 ile `{"files_bytes":714875730,"db_bytes":151397449}` döndürdü —
     *     önbellekteki yetkili kopya. Yani sitenin dosya ve veritabanı boyutu, sırrı
     *     bilmeyen HERKESE açıktı. Bu bir bilgi sızıntısıdır ve doğrudan bu eksikten doğdu.
     *
     * Üç katmanla korunuyor: WP'nin standart `nocache_headers()`, eklenti-bağımsız
     * `DONOTCACHEPAGE` sabitleri (W3TC/WP Rocket/WP Super Cache bunlara uyar) ve
     * LiteSpeed'in kendi kontrol kancası. Tek bir yönteme güvenilmiyor.
     *
     * NOT: panel tarafına da her istekte değişen bir `ya_nc=` parametresi eklendi —
     * çünkü sahada eski sürümler kurulu ve onlar bu düzeltmeyi ancak güncellenince alır.
     */
    private static function onbellek_disi_tut() {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $ns  = self::NS;
        $bizim = ( false !== strpos( $uri, '/wp-json/' . $ns . '/' ) )
              || ( false !== strpos( $uri, 'rest_route=/' . $ns . '/' ) )
              || ( false !== stripos( $uri, 'rest_route=%2F' . str_replace( '/', '%2F', $ns ) ) );
        if ( ! $bizim ) { return; }

        foreach ( [ 'DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTCACHEDB', 'DONOTMINIFY' ] as $sabit ) {
            if ( ! defined( $sabit ) ) { define( $sabit, true ); }
        }
        // LiteSpeed: hem yeni eylem hem eski filtre (sürümler arasında ad değişti).
        do_action( 'litespeed_control_set_nocache', 'yedekalma REST kanali' );
        add_filter( 'litespeed_control_cacheable', '__return_false', 99 );
        // Başlıklar EN SON yazılsın ki WP kendi başlıklarını ezmesin.
        add_filter( 'rest_post_dispatch', [ __CLASS__, 'onbellek_basliklari' ], 99, 3 );
    }

    /**
     * @param mixed $response
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public static function onbellek_basliklari( $response, $server = null, $request = null ) {
        nocache_headers();
        if ( is_object( $response ) && method_exists( $response, 'header' ) ) {
            $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true );
            $response->header( 'Pragma', 'no-cache', true );
            // Ara katmanlar sırra göre ayrı önbellek tutsun (tutacaklarsa) — yanlış
            // çağırana YETKİLİ yanıt sunulmasını bu da engeller.
            $response->header( 'Vary', 'X-Yedekalma-Secret, Authorization', true );
        }
        return $response;
    }

    public static function register_routes() {
        self::onbellek_disi_tut();
        $base = [ 'methods' => 'GET', 'permission_callback' => [ __CLASS__, 'check_permission' ] ];
        register_rest_route( self::NS, '/ping',     $base + [ 'callback' => [ __CLASS__, 'ep_ping' ] ] );
        // DIŞA BAĞLANTI TEŞHİSİ — panel bu siteye ULAŞABİLİYOR olsa da sitenin panele
        // ULAŞAMAMASI mümkündür (paylaşımlı hostingde hesap bazlı giden 443 engeli).
        // O durumda yedek paketlenir ama yüklenemez; sebebi kimse anlamıyordu.
        register_rest_route( self::NS, '/nettest',  $base + [ 'callback' => [ __CLASS__, 'ep_nettest' ] ] );
        // PROVISION (panel-pull kurulumu) — pull_secret DEĞİL, hesabın API TOKEN'ı ile korunur.
        // EGRESS-ENGELLİ sitelerde eklenti handshake'i yedekalma.com'a gönderemez → pull_secret
        // panele hiç ulaşmaz. Panel (token'ı ÜRETEN taraf) bu ucu INBOUND çağırıp güvenli
        // veri-çekme kanalını (pull_secret + REST pull URL) buradan alır. Böylece DB/dosya/e-posta
        // özeti, sitenin dışa çıkışı kapalı olsa bile panelde görünür.
        register_rest_route( self::NS, '/provision', [
            'methods'             => 'GET',
            'permission_callback' => [ __CLASS__, 'provision_permission' ],
            'callback'            => [ __CLASS__, 'ep_provision' ],
        ] );
        // YAPILANDIRMA ÖZETİ (capability) — panel "Yedekleme Planı"nı bileşen bazında açar/kapatır.
        // client_agent modülünün ?config_summary=1 ucuyla AYNI şekli döndürür: DB var mı (WP'de
        // daima), kaç mail hesabı eklendi, hangi yollar hariç. Müşteri Pro'da e-posta EKLEMEDİYSE
        // mail_count=0 → panelde "Mail Yedeği" kilitli görünür. Yalnız maskeli/sayısal veri; sır yok.
        register_rest_route( self::NS, '/config-summary', $base + [ 'callback' => [ __CLASS__, 'ep_config_summary' ] ] );
        // BOYUT ÖLÇÜMÜ — panel "Kontrol Et": kaynak dosya (ABSPATH, süre-sınırlı) + DB boyutu.
        // Panel tarafı: TestConnectionController::probeSizeViaWordPress → PluginBridgeService::sourceSize.
        register_rest_route( self::NS, '/size',     $base + [ 'callback' => [ __CLASS__, 'ep_size' ] ] );
        // ── UCUS ONCESI KONTROL (preflight) ──────────────────────────────────────────────
        // `client_agent`ta ZATEN VARDI (`?preflight=1`), eklenti ikizinde YOKTU — klasik
        // ikiz ayrismasi. Sozlesme birebir ayni: checks[] = {key,label,state,value,hint}.
        register_rest_route( self::NS, '/preflight', $base + [ 'callback' => [ __CLASS__, 'ep_preflight' ] ] );
        // KALDIRILDI (2026-08-11): /db · /files · /manifest · /file · /diag — emekli "pull"
        // kanalının uçlarıydı, panel hiçbirini çağırmıyordu; ayrıntı için gövdedeki mezar taşı.
        // DOMAIN İÇİ (local_link) yedeği PUBLIC token'lı indirme — agent'ın download.php eşdeğeri.
        // API token GEREKMEZ (panel/müşteri tarayıcıdan tıklar); tahmin-edilemez 32-hex token korur.
        register_rest_route( self::NS, '/dl', [ 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => [ __CLASS__, 'ep_public_download' ] ] );
        // TEK BİR domain-içi yedeği SİL (panel "Sil" komutu). Modüldeki ?dlrm ucunun eklenti
        // karşılığı: panel kaydı düşürürken müşterinin sunucusunda yetim arşiv bırakmasın.
        register_rest_route( self::NS, '/dl-remove', [ 'methods' => 'POST', 'permission_callback' => [ __CLASS__, 'check_permission' ], 'callback' => [ __CLASS__, 'ep_dl_remove' ] ] );
        // ── BKP-505 (gözden geçirme 2026-08-25): SÜRESİ DOLMUŞ İNDİRME JETONUNU TAZELE ──
        // Panel bu ucu 2026-08-2x'ten beri ÇAĞIRIYORDU (`PluginBridgeService::renewDownloadUrl`)
        // ama uç eklentide HİÇ YAZILMAMIŞTI → her çağrı 404 → panel `null` alıp arşivi
        // `missing` ilan ediyordu. Yani düzeltmenin panel yarısı vardı, eklenti yarısı yoktu.
        // KİMLİK DOĞRULAMALI (`check_permission` → X-Yedekalma-Secret): süresi dolmuş bir
        // capability URL'i YENİLEMEK, onu herkese açık tutmakla aynı şey değildir.
        register_rest_route( self::NS, '/dl-renew', [ 'methods' => 'POST', 'permission_callback' => [ __CLASS__, 'check_permission' ], 'callback' => [ __CLASS__, 'ep_dl_renew' ] ] );
        // RESTORE (geri yükleme) — yedekalma.com zip/sql gönderir, eklenti uygular.
        // BKP-208: '/restore-zip', '/restore-db', '/restore-wpconfig' rotaları KALDIRILDI.
        // Gerekçe, fonksiyonların bulunduğu yerdeki mezar taşı yorumunda. Canlı geri yükleme
        // kanalı '/direct-restore'dur; bu üç uç korumasızdı ve hiçbir çağıranı yoktu.
        // DOĞRUDAN YEDEK (push) — yedek WP sunucusunda paketlenir ve DOĞRUDAN hedefe
        // yüklenir (yedekalma sunucusuna uğramaz). Hata olursa yedekalma.com pull'a düşer.
        register_rest_route( self::NS, '/direct-backup', [ 'methods' => 'POST', 'permission_callback' => [ __CLASS__, 'check_permission' ], 'callback' => [ __CLASS__, 'ep_direct_backup' ] ] );
        // CLIENT-SIDE RESTORE — yedek hedeften DOĞRUDAN bu sunucuya indirilip uygulanır
        // (yedekalma sunucusuna uğramaz). Şifreli/maskeli/DB-taşıma → yedekalma.com sunucu-tarafı.
        register_rest_route( self::NS, '/direct-restore', [ 'methods' => 'POST', 'permission_callback' => [ __CLASS__, 'check_permission' ], 'callback' => [ __CLASS__, 'ep_direct_restore' ] ] );
        // ── /verify GERİ KONDU (2026-08-12) ─────────────────────────────────────
        // 2026-08-11'de "panelden HİÇ çağrılmıyordu" gerekçesiyle kaldırılmıştı.
        // ÖLÇÜM YANLIŞTI: panel bu ucu İKİ yerden çağırıyor —
        //   RestoreService::callWpPluginRestore()  $restoreUrl = str_replace('direct-backup', … );
        //   ⚠ QA-635 (2. tur, 2026-08-29): burada `:1717`/``/`` yazıyordu — dosya 1.562
        //   satır, yani 1717 HİÇ YOKTU. YENİDEN ÖLÇÜLDÜ: besleyen tek metot verifyBackup()
        //   (RestoreService.php:986; dalları  modül,  WP). Panelden DOĞRUDAN çağrı YOK.
        // Uç yokken WordPress `rest_no_route` (404) döndü; sonuç: WP domainlerinde
        // yedek doğrulaması SESSİZCE hiç çalışmadı — tam olarak 08-04'te kapatılan
        // "0 hata değil, 0 KONTROL" durumuna geri dönüldü.
        // NOT: gövdeye 'verify' koyup /direct-restore'a göndermek ÇÖZÜM DEĞİLDİR — o uç bu anahtarı okumaz ve müşterinin sitesini EZER (RestoreService.php:1118).
        //   ⚠ QA-614 (3. tur, 2026-08-29): burada UZANTISIZ bir çapa (`RestoreService` satır 1714) yazıyordu; QA-635'in 2. turu AYNI blokta uzantılıları tazeleyip bu kardeşi ATLAMIŞTI — D kuralı yalnız `Ad.uzanti:NNN` gördüğü için kapı da göremiyordu. Uzantılı biçime çevrildi.
        register_rest_route( self::NS, '/verify', [ 'methods' => 'POST', 'permission_callback' => [ __CLASS__, 'check_permission' ], 'callback' => [ __CLASS__, 'ep_verify_backup' ] ] );
        // KALDIRILDI (2026-08-11): /zip-batch ve /verify. İkisi de panelden HİÇ çağrılmıyordu
        // (BackupVerifyService'in WordPress dalı yok; toplu-zip emekli pull kanalınındı).
    }

    /**
     * Hariç tutulan yollar (cache, diğer yedek eklentileri, VCS).
     *
     * KANONİK EŞLEŞME KURALI: bir DOSYANIN site köküne göreli yolu (`$rel`) bu öneklerden
     * biriyle `strpos($rel,$p)===0` biçiminde BAŞLIYORSA yedeğe girmez. Sondaki '/' kuralın
     * parçasıdır — '.git/' öneki `.github/` klasörünü KAPSAMAZ (bilinçli). Kuralı burada
     * değiştiren, aşağıdaki is_default_skipped()'ı da güncellemeli.
     */
    private static function skip_prefixes() {
        return [
            'wp-content/cache/', 'wp-content/uploads/cache/', 'wp-content/backup',
            'wp-content/ai1wm-backups/', 'wp-content/updraft/', 'wp-content/backups-dup-',
            'wp-snapshots/', '.git/', 'node_modules/',
            // ══ WP-821 (denetim 2026-08-22): SIFRELEME ANAHTARI ARSIVE GIRIYORDU ══════
            // 1.40.0'in guvenlik notu soyle diyordu: "anahtar veritabani yerine web'den
            // erisilemeyen bir dosyada saklanir, boylece bir veritabani dokumu artik hem
            // ciphertext'i hem anahtarini icermez." Ama bu liste `.yedekalma/` dizinini
            // ANMIYORDU. Tam yedek arsivi HEM `database_backup.sql`'i (sifreli api_token,
            // pull_secret, BYOK parolasi, FTP/S3 secret'lari) HEM `.yedekalma/fbk.php`'yi
            // (ANAHTARIN KENDISI) tasiyordu.
            //
            // Arsiv `/dl` public token'li baglantiyla indirilebildigi icin TEK BIR ARSIV
            // SIZINTISI TUM SIRLARI COZER — yani 1.40.0'in kapatmak icin yazildigi tehdit
            // modeli, yedek arsivi uzerinden aynen acikti.
            //
            // NOT (ikincil, bu satirla KAPANMAZ): korumanin kendisi `<?php exit;` +
            // Apache `Require all denied` uzerine kurulu. nginx `.htaccess` OKUMAZ; uploads
            // altinda PHP calistirma kapaliysa `GET /wp-content/uploads/.yedekalma/fbk.php`
            // anahtari DUZ METIN servis eder. Yol sabit ve tahmin edilebilir (yedek klasoru
            // rastgelelestirilmis, bu degil). Bu ayri bir madde olarak durmali.
            'wp-content/uploads/.yedekalma/',
        ];
    }

    /**
     * Bu göreli yol VARSAYILAN atlama listesine takılıyor mu? (yedeğe hiç girmez)
     *
     * NEDEN AYRI BİR YARDIMCI: yönetim ekranındaki hariç-tut gezgini aynı kararı KENDİ
     * elinde yeniden yazmıştı ve `rtrim($p,'/')` ile de deniyordu → `.github` klasörü
     * "✓ varsayılan olarak hariç" rozetiyle gösteriliyor ama yedeğe GİRİYORDU (2026-08-07).
     * Rozetin yalan söylemesi, hariç tutma özelliğinin hiç çalışmamasıyla aynı sınıf hata:
     * kullanıcı yedeğinin içeriğini YANLIŞ biliyor. Karar artık tek yerde.
     *
     * @param string $rel    Site köküne göreli yol ('/' ile başlamaz)
     * @param bool   $is_dir Klasör ise true — altındaki HER dosya atlanıyorsa true döner
     */
    public static function is_default_skipped( $rel, $is_dir = false ) {
        $rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
        if ( $rel === '' ) { return false; }
        // Klasörde sonuna '/' eklenir: altındaki dosyaların yolu da bu öneki taşır.
        $probe = $is_dir ? rtrim( $rel, '/' ) . '/' : $rel;
        foreach ( self::skip_prefixes() as $p ) {
            if ( strpos( $probe, $p ) === 0 ) { return true; }
        }
        // WP-903: URETEN taraf (ya_leaf_reason) anahtar dizinini REALPATH ile de eliyor.
        // Rozet o dali bilmezse, varsayilan-disi bir uploads tabaninda ".yedekalma"
        // klasoru "yedege girecek" gorunur — bu depoda en pahali yanilgi sinifi (olcen
        // ile ureten ayni cevabi vermek ZORUNDA).
        $__keyDir = self::ya_key_dir_real();
        if ( '' !== $__keyDir && defined( 'ABSPATH' ) ) {
            $rp = @realpath( rtrim( ABSPATH, '/' . chr( 92 ) ) . '/' . $rel );
            if ( false !== $rp && self::ya_under_dir( $rp, $__keyDir ) ) { return true; }
        }
        return false;
    }

    /**
     * KULLANICININ hariç tutma kalıpları (Pro → Dosya → "Hariç tutulan yollar").
     *
     * ⚠ BU LİSTE HİÇBİR YERDE UYGULANMIYORDU (2026-08-07'de bulundu): ayar kaydediliyor ve
     * panele "kaç kalıp var" diye bildiriliyordu, ama yedeği ÜRETEN kod (collect_files_public /
     * ya_build_full_zip) yalnızca sabit skip_prefixes listesine bakıyordu. Yani müşteri 5 GB'lık
     * bir klasörü hariç tutuyor, klasör yedeğe yine giriyordu. Sessizce çalışmayan bir özellik,
     * yanlış çalışandan beterdir: kullanıcı yedeğinin küçüldüğünü SANIYOR.
     *
     * @return string[] boş dizi = hariç tutma yok
     */
    public static function user_exclude_patterns() {
        // ═══ YANLIŞ OPTION'DAN OKUNUYORDU — HARİÇ TUTMA HİÇ ÇALIŞMADI (kritik) ═══
        // Kullanıcının hariç tutma listesi YALNIZCA `yedekalma_pro_config['exclude_paths']`
        // içinde saklanır: Pro ekranı oraya yazar (ajax_pro_save), varsayılanları oraya
        // koyar (ya_pro_config) ve panele bildiren uç oradan okur (ep_config_summary).
        // Bu fonksiyon ise YEDEKALMA_OPTION_KEY (= 'yedekalma_settings') içine bakıyordu ve
        // o diziye `exclude_paths` HİÇBİR YERDE yazılmıyor → dönüş DAİMA boş dizi.
        //
        // Sonucu: hariç tutma listesini KULLANAN üç yerin üçü de (collect_files_public →
        // parçalı yedek, ya_build_full_zip → doğrudan yedek, ep_size → boyut ölçümü) kuralı
        // hiç uygulamadı. Kullanıcı klasörleri hariç tutuyor, rozet "2 kalıp" diyor, tahmin
        // ekranı "8,1 GB küçülür" diyor — çünkü o iki ekran DOĞRU yerden okuyor — ama arşiv
        // her şeyi içine alıyordu. Sessizce çalışmayan özellik, yanlış çalışandan beterdir.
        //
        // CANLI ÖLÇÜM (www.dospathermal.com, 2026-08-17): tahmin "yedeğe giren 9.214 dosya"
        // derken yedek 16.669 dosya işliyordu — aradaki 7.455 dosya (~8,1 GB) tam olarak
        // hariç tutulmuş olması gereken küme. 9,5 GB'lık arşivin ~%86'sı gereksizdi; sitenin
        // yedeklenememesinin de başlıca sebebi buydu.
        //
        // Bu, bu eklentide bu hata sınıfının ÜÇÜNCÜ tekrarı (önce liste hiç uygulanmıyordu,
        // sonra düzeltme tanımsız değişkenle ölü koda dönmüştü). Bu yüzden okuma artık TEK
        // KAYNAKTAN yapılıyor ve eski anahtar yalnızca GERİYE UYUM için birleştiriliyor —
        // bir kurulumda oraya elle yazılmış değer varsa kaybolmasın.
        $cfg = get_option( 'yedekalma_pro_config', [] );
        $raw = ( is_array( $cfg ) && isset( $cfg['exclude_paths'] ) ) ? (string) $cfg['exclude_paths'] : '';

        $legacy = get_option( YEDEKALMA_OPTION_KEY, [] );
        $legacyRaw = ( is_array( $legacy ) && isset( $legacy['exclude_paths'] ) ) ? (string) $legacy['exclude_paths'] : '';
        if ( $legacyRaw !== '' ) {
            $raw = ( $raw !== '' ) ? ( $raw . "\n" . $legacyRaw ) : $legacyRaw;
        }
        if ( $raw === '' ) { return []; }
        // ═══ AGT-002 (2026-08-19): AYIRICI KÜMESİ SABİTLENDİ — VİRGÜL AYIRICI DEĞİLDİR ═══
        // İkiz motor (`client_agent/ya_exclude.php`) burayı `/[\r\n,]+/` ile bölüyordu; yani
        // VİRGÜLÜ de ayırıcı sayıyordu. İki üründe iki farklı sonuç doğuruyordu:
        //   · `cache,tmp` tek satırı modülde İKİ kural, burada `cache,tmp` adlı TEK klasör.
        //   · Nicelik aralıklı regex (ör. `/^backup_\d{1,3}\.sql$/i`) modülde virgülden
        //     ikiye bölünüyor, iki parça da regex olmaktan çıkıp `dirs` kovasına LİTERAL
        //     düşüyor — `invalid` bile sayılmadığı için ayar ekranı "çalışmıyor" DEMİYOR.
        // Doğru yön VİRGÜLÜ AYIRICI OLMAKTAN ÇIKARMAK: regex satırları virgül içerebilir,
        // bölünürse kural sessizce ölür. Buraya virgül EKLEMEYİN; hizalama modül tarafında
        // virgülün kaldırılmasıyla yapılır (bkz. denetim 2026-08-19, AGT-002).
        $out = array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) );
        return array_values( array_filter( $out, function ( $x ) { return $x !== ''; } ) );
    }

    /**
     * Göreli bir yol, kullanıcının kalıplarından herhangi birine uyuyor mu?
     *
     * Dört biçim desteklenir (panelin `exclude_explanation` metniyle birebir):
     *   · Yol/önek   : wp-content/uploads/eski  → o klasör ve altındaki her şey
     *   · Klasör adı : cache                    → yolun HERHANGİ bir parçası "cache" ise
     *   · Joker      : *.log, foo/*.tmp         → dosya adına ('/' içeriyorsa tam yola)
     *   · Regex      : /^backup_\d+\.sql$/i     → ayraçlar arasında (yola VE dosya adına)
     *
     * ⚠️ REGEX DALI (Y-22, denetim 2026-08-11): panel üç kural türü VAAT EDİYORDU, bu
     * eşleştiricide ise regex hiç yoktu. `/^backup_\d+\.sql$/i` satırı joker karakter
     * içermediği için `trim(..., '/')` ile `^backup_\d+\.sql$` literal YOLUNA dönüşüp
     * hiçbir zaman eşleşmiyordu — hata da vermiyordu. Bu, "hariç tutma listesi hiç
     * uygulanmıyordu" hatasının aynı ailesidir: sessizce çalışmayan özellik, yanlış
     * çalışandan beterdir. Modüldeki ikizi `client_agent/ya_exclude.php` — ikisi AYNI kuralı
     * bilmek zorunda ve `backend/tests/Unit/ClientAgentExcludeTest.php` ikisini de aynı
     * vakalarla ölçer (parite testi).
     *
     * @param string   $rel  Site köküne göreli yol
     * @param string[] $pats user_exclude_patterns()
     */
    public static function is_user_excluded( $rel, $pats ) {
        if ( empty( $pats ) ) { return false; }
        $rel  = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
        $base = basename( $rel );
        $segs = explode( '/', $rel );
        foreach ( $pats as $p ) {
            $raw = trim( (string) $p );
            if ( $raw === '' || $raw[0] === '#' ) { continue; }
            // REGEX ÖNCE: ters bölü normalizasyonu ve trim('/') deseni BOZAR.
            if ( self::is_regex_pattern( $raw ) ) {
                if ( @preg_match( $raw, $rel ) === 1 || @preg_match( $raw, $base ) === 1 ) { return true; }
                continue;
            }
            $p = trim( str_replace( '\\', '/', $raw ), " \t/" );
            if ( $p === '' ) { continue; }
            // ═══ ARCH-104 (denetim 2026-08-16): '[' KARAKTER SINIFI EKLENDİ ═══
            // Modüldeki ikizi (`client_agent/ya_exclude.php:75`) `[` gören kalıbı glob sayıyor
            // (`fnmatch` `[0-9]` destekler); eklenti saymıyordu ve kalıp DÜZ METİN dalına
            // düşüyordu. Sonuç: `logs[0-9]` yazan kullanıcıya panel "1 hariç yol" diyor,
            // rozet doğru görünüyor, ama dosya YEDEĞE GİRİYORDU. Bu deponun üç kez kayıtlı
            // "hariç tutma listesi uygulanmıyor" arızasıyla aynı sınıf: kullanıcı yedeğinin
            // içeriğini YANLIŞ biliyor.
            // ÖLÇÜLDÜ (iki motor birebir taklit edilerek, 10 vaka): `logs[0-9]`,
            // `20[12][0-9]`, `cache[ab]` modülde hariç, eklentide GİRİYORDU.
            if ( strpos( $p, '*' ) !== false || strpos( $p, '?' ) !== false || strpos( $p, '[' ) !== false ) {
                $target = ( strpos( $p, '/' ) !== false ) ? $rel : $base;
                if ( function_exists( 'fnmatch' ) ) {
                    if ( @fnmatch( $p, $target ) ) { return true; }
                } else {
                    // ── WP-507 (denetim 2026-08-18): YEDEK DAL AYNI KARARI VERMİYORDU ────────
                    // Eski yedek çevirici `preg_quote` + `*`/`?` değişimiydi ve İKİ yerde
                    // ayrışıyordu:
                    //   1) `[0-9]` karakter sınıfı `preg_quote` ile LİTERAL `\[0\-9\]` oluyordu —
                    //      yani ARCH-104'te tam da bu kalıp için açılan glob dalı, fnmatch'siz
                    //      hostta yine düz metin gibi davranıyordu.
                    //   2) `#i` bayrağı yüzünden HARF DUYARSIZDI; `fnmatch` ise duyarlıdır.
                    // Sonuç: aynı eklenti + aynı kalıp, iki hostta İKİ FARKLI ARŞİV İÇERİĞİ —
                    // kullanıcıya hiçbir uyarı gitmeden. Bu deponun "hariç tutma listesi
                    // uygulanmıyor" sınıfının dördüncü yüzü: kullanıcı yedeğinin içeriğini
                    // yanlış biliyor. Artık çevirici fnmatch semantiğini birebir taklit ediyor
                    // (ya_glob_to_regex); duyarlılık ve `[...]` desteği İKİ dalda AYNI.
                    $re = self::ya_glob_to_regex( $p );
                    if ( $re !== '' && preg_match( $re, $target ) === 1 ) { return true; }
                }
                continue;
            }
            if ( $rel === $p || strpos( $rel, $p . '/' ) === 0 ) { return true; }
            if ( strpos( $p, '/' ) === false && in_array( $p, $segs, true ) ) { return true; }
        }
        return false;
    }

    /**
     * WP-507: GLOB → PCRE, `fnmatch($p, $target)` ile BİREBİR aynı kararı verecek şekilde.
     *
     * NEDEN AYRI VE PUBLIC: `fnmatch` çoğu hostta VARDIR, dolayısıyla yedek dal üretimde
     * neredeyse hiç koşmaz — ve koşmayan dal ölçülmez. `check-twin-parity.mjs` bu çifti
     * kapsam dışı bırakıp ölçümü `ClientAgentExcludeTest`'e devretmişti; o test ise `fnmatch`
     * BULUNAN ortamda ikinci dalı hiç çalıştırmıyor. Çevirici ayrı ve doğrudan çağrılabilir
     * olduğunda, fnmatch'siz hostu taklit etmeye gerek kalmadan sınanabilir:
     *   Yedekalma_Rest_Bridge::ya_glob_to_regex('logs[0-9]') → preg_match ile fnmatch'e eşit mi?
     *
     * fnmatch semantiği (PHP, bayraksız):
     *   · `*`  → herhangi bir dizi (AYIRICIYI DA GEÇER — FNM_PATHNAME kapalı)
     *   · `?`  → tek karakter (ayırıcı dahil)
     *   · `[…]`/`[!…]`/`[^…]` → karakter sınıfı; kapanmayan `[` LİTERALDİR
     *   · `\x`  → `x` literal (FNM_NOESCAPE kapalı)
     *   · HARF DUYARLI (FNM_CASEFOLD kapalı)
     *
     * @return string Kullanılabilir PCRE, ya da çeviremezse '' (çağıran eşleşme saymaz).
     */
    public static function ya_glob_to_regex( $p ) {
        $p = (string) $p;
        $n = strlen( $p );
        $re = '';
        for ( $i = 0; $i < $n; $i++ ) {
            $c = $p[ $i ];
            if ( $c === '\\' ) {
                // Kaçış: sonraki karakter LİTERAL. Kalıbın sonundaki tek `\` kendisi literaldir.
                if ( $i + 1 < $n ) { $i++; $re .= preg_quote( $p[ $i ], '#' ); }
                else { $re .= '\\\\'; }
                continue;
            }
            if ( $c === '*' ) { $re .= '.*'; continue; }
            if ( $c === '?' ) { $re .= '.';  continue; }
            if ( $c === '[' ) {
                // Kapanış `]` ara. POSIX kuralı: sınıfın İLK karakteri `]` ise literaldir
                // (`[]abc]`), ayrıca `!`/`^` olumsuzlamadan hemen sonraki `]` de literaldir.
                $j = $i + 1;
                if ( $j < $n && ( $p[ $j ] === '!' || $p[ $j ] === '^' ) ) { $j++; }
                if ( $j < $n && $p[ $j ] === ']' ) { $j++; }
                while ( $j < $n && $p[ $j ] !== ']' ) { $j++; }
                if ( $j >= $n ) {
                    // Kapanmayan `[` → fnmatch bunu LİTERAL sayar; biz de sayalım.
                    $re .= '\[';
                    continue;
                }
                $ic = substr( $p, $i + 1, $j - $i - 1 );          // sınıfın içi (köşeli parantezsiz)
                $neg = ( $ic !== '' && ( $ic[0] === '!' || $ic[0] === '^' ) );
                if ( $neg ) { $ic = substr( $ic, 1 ); }
                // İç kısımda PCRE'de anlam taşıyan tek karakterler: `\`, `^` (baştaysa) ve `]`.
                // `-` aralık anlamını KORUMALI (fnmatch de öyle yapar), o yüzden kaçırılmaz.
                $ic = str_replace( '\\', '\\\\', $ic );
                $ic = str_replace( ']', '\\]', $ic );
                $ic = str_replace( '#', '\\#', $ic );   // '#' AYIRICIMIZ — kaçırılmazsa desen kırılır
                if ( $ic !== '' && $ic[0] === '^' ) { $ic = '\\' . $ic; }
                if ( $ic === '' ) { $re .= '\[\]'; $i = $j; continue; } // `[]` → literal
                $re .= '[' . ( $neg ? '^' : '' ) . $ic . ']';
                $i = $j;
                continue;
            }
            $re .= preg_quote( $c, '#' );
        }
        // `D`: `$` satır sonu newline'ı yutmasın. `s`: `.` newline'ı da kapsasın (fnmatch'te
        // `*`/`?` newline'ı da eşler). `i` YOK — fnmatch harf duyarlıdır.
        $out = '#\A' . $re . '\z#Ds';
        return ( @preg_match( $out, '' ) === false ) ? '' : $out;
    }

    /** Satır `/…/bayraklar` biçiminde bir regex mi? (biçim kontrolü; derlenirliğe bakmaz) */
    private static function is_regex_pattern( $raw ) {
        return strlen( $raw ) >= 3 && $raw[0] === '/' && preg_match( '#^/.+/[a-zA-Z]*$#', $raw ) === 1;
    }

    /**
     * Y-22: DERLENMEYEN kurallar. Panel bunları kırmızı gösterir; sayı rozetinden de düşer.
     * Sessizce yutulan bozuk kalıp, ekranda "1 hariç yol" yazıp gerçekte 0 yol hariç
     * tutulmasının sebebiydi — rozet, yedeğin gerçekte yaptığı işi göstermek zorunda.
     *
     * @param string[] $pats
     * @return string[]
     */
    public static function invalid_exclude_patterns( $pats ) {
        $bad = [];
        foreach ( (array) $pats as $p ) {
            $raw = trim( (string) $p );
            if ( $raw === '' || $raw[0] === '#' ) { continue; }
            if ( self::is_regex_pattern( $raw ) && @preg_match( $raw, '' ) === false ) { $bad[] = $raw; }
        }
        return array_values( array_unique( $bad ) );
    }

    /**
     * WP-825 (denetim 2026-08-22): YALNIZ DOSYA ADINA UYGULANAN joker kalıplar.
     *
     * ── SORUN ───────────────────────────────────────────────────────────────────────
     * `/` İÇERMEYEN bir joker kalıp, her iki motorda da (eklenti ve `client_agent`)
     * yalnız `basename`e uygulanır — bu ARCH-104 ile BİLEREK seçilmiş bir davranıştır
     * (aksi hâlde `wp*` kalıbı `wp-content/uploads/...` altındaki her şeyi de düşürürdü;
     * yedekten dosya düşürmek veri kaybı yönüdür).
     *
     * Ama kullanıcı `logs[0-9]` yazdığında genellikle bir KLASÖR kastediyor. Bugünkü
     * davranış: `logs1` ADLI bir DOSYA hariç tutulur, `logs1/` klasörünün İÇİNDEKİ
     * hiçbir dosya tutulmaz. Rozet yine de "1 hariç yol" diyor → kural sayılıyor ama
     * kullanıcının sandığı işi yapmıyor.
     *
     * ── NEDEN "GEÇERSİZ" DEĞİL, "UYARI" ─────────────────────────────────────────────
     * Kalıp derleniyor ve çalışıyor; `invalid_exclude_patterns()`e koymak yeni bir yalan
     * olurdu. Bu liste ayrı bir alandan (`files_exclude_filename_only`) taşınır ve panel
     * bunu SARI bir not olarak gösterir — kural SAYIMDAN DÜŞMEZ, çünkü gerçekten uygulanır.
     *
     * ── DOĞRU BİÇİM VAR ─────────────────────────────────────────────────────────────
     * `logs[0-9]/*` yazıldığında kalıp `/` içerdiği için hedef göreli YOL olur ve `*`
     * PHP fnmatch'inde `/` ile de eşleştiğinden klasörün TÜM içeriği hariç tutulur.
     * Panel notu tam olarak bunu önerir.
     *
     * Ölçüt: joker içerir (`* ? [`), `/` İÇERMEZ ve bir dosya uzantısı YOKTUR. Uzantı
     * şartı bilinçlidir: `*.log` yazan kullanıcı ZATEN dosya adı kastediyor; onu
     * uyarmak gürültü olurdu.
     *
     * @param string[] $pats
     * @return string[]
     */
    public static function ya_filename_only_patterns( $pats ) {
        $out = [];
        foreach ( (array) $pats as $p ) {
            $raw = trim( (string) $p );
            if ( $raw === '' || $raw[0] === '#' ) { continue; }
            if ( strlen( $raw ) >= 3 && $raw[0] === '/' && preg_match( '#^/.+/[a-zA-Z]*$#', $raw ) === 1 ) { continue; }
            if ( strpos( $raw, '/' ) !== false ) { continue; }         // zaten yol kalıbı
            if ( strpbrk( $raw, '*?[' ) === false ) { continue; }      // joker yok → `dirs` dalı halleder
            // Uzantılı kalıp (`*.log`, `dump*.sql`) zaten dosya adı kastediyor.
            $son = strrchr( $raw, '.' );
            if ( $son !== false && strlen( $son ) >= 2 && strpbrk( substr( $son, 1 ), '*?[/' ) === false ) { continue; }
            $out[] = $raw;
        }
        return array_values( array_unique( $out ) );
    }

    /**
     * Varsayılan atlama listesinin OKUNABİLİR kopyası (yönetim ekranı için).
     * Hariç-tutma gezgini, zaten yedeğe girmeyen klasörleri rozetle işaretlemek için okur —
     * kullanıcı bunları TEKRAR hariç tutmaya çalışıyordu.
     */
    public static function skip_prefixes_public() {
        return self::skip_prefixes();
    }

    /**
     * DİZİN DÜZEYİNDE BUDAYAN dosya yineleyicisi (tarama/ölçüm/paketleme için ORTAK).
     *
     * ⚠ NEDEN VAR — "yaprak düzeyinde eleme" sınıfı hata (2026-08-12):
     * Bu dosyadaki ve yönetim ekranındaki DÖRT tarama da ağacın TAMAMINI geziyor, kararı
     * ise DOSYA (yaprak) düzeyinde veriyordu: `RecursiveIteratorIterator` hariç tutulan
     * klasörün İÇİNE de iniyor, her dosyayı tek tek okuyup sonra "bu zaten hariç" deyip
     * atıyordu. İki farklı sonuç doğuruyor:
     *
     *   1) SÜRE BÜTÇELİ ölçümlerde (ep_size 10 sn, ajax_pro_impact 12 sn, ya_dir_stats 8 sn)
     *      bütçe ZATEN ATILACAK dosyaları gezerek tükeniyor → `capped = true` ve ölçülen
     *      boyut gerçeğin ÇOK ALTINDA kalıyor. Kendi yerel arşiv klasörümüz GB'larca
     *      olabildiği için bu, en çok yedek alan (yani en büyük) sitede en yanlış sonucu
     *      veriyor. Kapasite ve plan kararlarının girdisi bu rakam.
     *   2) YEDEK ÜRETEN taramalarda (collect_files_public / ya_build_full_zip) sonuç doğru
     *      ama her koşuda 5 GB'lık hariç bir klasör dosya dosya geziliyor — saf israf.
     *
     * Aynı desenin `client_agent` kopyasında sonuç daha sert olmuştu: devasa bir `backups/`
     * klasöründe tarama dakikalar sürüp yanıtı bloke etti, panel 300 sn timeout'una düştü.
     * Doğru çözüm orada da buydu: alt ağaca HİÇ İNMEMEK.
     *
     * Çağıranlar yaprak düzeyindeki mevcut kontrollerini KORUR (ikinci katman): bu filtre
     * bir gün değişirse ölçüm sessizce yanlışa dönmesin.
     *
     * @param string       $root        Taramanın başlayacağı MUTLAK klasör.
     * @param string[]     $skip        skip_prefixes() önekleri (site KÖKÜNE göreli).
     * @param string|false $backupsReal Kendi yerel yedek klasörümüzün realpath'i (yoksa false).
     * @param string[]     $userEx      Kullanıcı kalıpları; BOŞ dizi = bu katman uygulanmaz.
     *                                  (Hariç tutulan baytı ÖLÇEN çağıran boş geçmeli —
     *                                  budarsak sayacak bir şey kalmaz.)
     * @param string|null  $relRoot     Göreli yolun hesaplanacağı kök; null = $root. ya_dir_stats
     *                                  gibi ALT klasörden başlayan taramalarda ABSPATH verilir,
     *                                  çünkü `$skip` önekleri site köküne göreli tanımlıdır.
     * @return RecursiveIteratorIterator LEAVES_ONLY + CATCH_GET_CHILD
     */
    public static function pruned_iterator( $root, $skip, $backupsReal, $userEx = [], $relRoot = null ) {
        // Yol karşılaştırmaları '/' üzerinden yapılır (Windows'ta da): getPathname() zaten
        // UNIX_PATHS ile '/' döner, kök de aynı biçime çekilmezse substr() kayar.
        $relRoot = rtrim( str_replace( '\\', '/', (string) ( $relRoot === null ? $root : $relRoot ) ), '/' );
        $relLen  = strlen( $relRoot ) + 1; // +1 = ayırıcı '/'
        $skip    = (array) $skip;
        $userEx  = (array) $userEx;

        $dirIt = new RecursiveDirectoryIterator(
            $root,
            FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS
        );
        $filtered = new RecursiveCallbackFilterIterator(
            $dirIt,
            function ( $current, $key, $iterator ) use ( $relLen, $skip, $backupsReal, $userEx ) {
                // Kararı YALNIZ dizin girdilerinde veriyoruz: `false` dönmek o alt ağacın
                // TAMAMINI budar. Dosyalarda daima `true` — hangi dosyanın sayılacağına
                // çağıranın kendi (mevcut) mantığı karar versin, davranış değişmesin.
                if ( ! $iterator->hasChildren() ) { return true; }

                $path = str_replace( '\\', '/', $current->getPathname() );

                // Kendi yedek arşivlerimizin klasörü: adı RASTGELE üretilir
                // (YedekAlmaBackup-wp-<hex>), sabit önek listesiyle yakalanamaz → realpath.
                // SEC-013 sonrası (2026-08-20): `$backupsReal` artık BİR DEĞİL, BİRDEN ÇOK
                // kök olabilir. `yedekalma_local_backup_dirname()` yeniden adlandırma kalıcı
                // başarısız olduğunda eski klasör YERİNDE KALIR ve yeni klasör ayrıca açılır;
                // yalnız güncel adı elemek, eski klasörü yedeğin İÇİNE alırdı (arşiv kendi
                // arşivlerini yedekler — `ab0f4e14`'te kapatılan hatanın geri dönüşü).
                // Geriye uyum: string|false de kabul edilir.
                if ( $backupsReal ) {
                    $rp = @realpath( $current->getPathname() );
                    if ( $rp !== false ) {
                        $rp = str_replace( '\\', '/', $rp );
                        foreach ( (array) $backupsReal as $__br ) {
                            if ( ! is_string( $__br ) || '' === $__br ) { continue; }
                            $br = str_replace( '\\', '/', $__br );
                            if ( $rp === $br || strpos( $rp, $br . '/' ) === 0 ) { return false; }
                        }
                    }
                }

                $rel = substr( $path, $relLen );
                if ( $rel === false || $rel === '' ) { return true; }

                // Klasörün altındaki dosyaların yolu daima "<rel>/" önekini taşır; öneki
                // bu biçimde sınayınca is_default_skipped() ile AYNI kararı veririz
                // (sondaki '/' kuralın parçası: '.git/' öneki '.github/'yi KAPSAMAZ).
                $probe = $rel . '/';
                foreach ( $skip as $p ) {
                    if ( strpos( $probe, $p ) === 0 ) { return false; }
                }

                // KENDİ YEDEK/GEÇİCİ KLASÖRÜMÜZ: alt ağacına HİÇ İNME. Yaprak düzeyinde elemek
                // de doğru sonucu verir ama binlerce dosyayı boşuna gezmek demektir; asıl kazanç,
                // eski bir `YedekAlmaBackup-*` klasörünün altındaki dev arşivlere hiç dokunmamak.
                if ( self::ya_is_own_temp( basename( $rel ) ) ) { return false; }

                // ── KULLANICI KALIPLARI: DİZİNİ BUDAMADAN ÖNCE "ÇOCUK TESTİ" ──
                // Burada `is_user_excluded($rel)`'e bakmak YETMEZ, hatta TEHLİKELİ olurdu:
                // kalıbın klasörün KENDİ yoluna uyması, altındaki DOSYALARIN da hariç olduğu
                // anlamına gelmez. Örnek: `/^wp-content\/uploads\/2020$/` regex'i klasör yoluna
                // uyar ama `wp-content/uploads/2020/foto.jpg`'ye UYMAZ — yaprak düzeyinde o
                // dosyalar yedeğe GİRİYORDU. Klasörü budasaydık, sırf hızlandırma amaçlı bir
                // değişiklik yedeğin İÇERİĞİNİ sessizce daraltırdı (aynı `*.log` kalıbı +
                // `x.log` adlı klasör için de geçerli).
                //
                // Bu yüzden asıl soruyu soruyoruz: bu klasörün altındaki VARSAYIMSAL bir dosya
                // hariç tutulur muydu? Evetse alt ağacın tamamı zaten elenecekti → budamak
                // sonucu DEĞİŞTİRMEZ, yalnız hızlandırır. Hayırsa inip yaprakta karar veririz.
                // (Önek yolu, klasör adı ve önek-tabanlı regex/joker kalıpları bu testi geçer;
                // yalnız o klasörün KENDİSİNE çıpalanmış kalıplar geçmez — istediğimiz ayrım.)
                if ( ! empty( $userEx )
                     && self::is_user_excluded( $rel . '/__ya_prune_probe__', $userEx ) ) {
                    return false;
                }

                return true;
            }
        );

        // WP-701: sayan yineleyici — `CATCH_GET_CHILD` atlanan dizini SESSİZCE geçiyordu.
        return new Yedekalma_Backup_Walker(
            $filtered,
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD
        );
    }

    private static function authed( $req ) {
        // GÜVENLİK: secret YALNIZCA HTTP header'dan (X-Yedekalma-Secret) okunur — böylece
        // web sunucusu/proxy/CDN erişim loglarına (query string) DÜŞMEZ. Query-param (?secret=)
        // fallback'i KALDIRILDI (2026-07-27): pull_secret tam DB dump + dosya okuma + restore
        // (RCE-eşdeğeri) yetkisi verir; access-log'a sızması kabul edilemez. Canlı backend
        // (scheduler.php / restore) zaten header gönderiyor.
        $secret = (string) $req->get_header( 'x_yedekalma_secret' );
        $stored = self::get_secret();
        return $secret !== '' && hash_equals( $stored, $secret );
    }




    public static function ep_ping( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-ping' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        return new WP_REST_Response( [
            'ok'      => true,
            'version' => defined( 'YEDEKALMA_VERSION' ) ? YEDEKALMA_VERSION : '0',
            'php'     => phpversion(),
            'ziparchive' => class_exists( 'ZipArchive' ),
            'encrypt_capable' => function_exists( 'openssl_encrypt' ),
            'is_wordpress'    => true,
        ], 200 );
    }

    /**
     * DIŞA BAĞLANTI TEŞHİSİ — bu site yedekalma.com'a çıkabiliyor mu?
     *
     * NEDEN: panel→site yönü çalışırken site→panel yönü kapalı olabiliyor (paylaşımlı hostingde
     * hesap bazlı giden 443 engeli veya CloudLinux LVE kısıtı). Böyle bir sitede yedek
     * PAKETLENİYOR ama yükleme izni alınamadığı için sonuçsuz kalıyor ve kullanıcı sebebini
     * göremiyordu. Üç katman AYRI ölçülür ki hosting firmasına somut kanıt gidebilsin.
     * client_agent'taki ?nettest ucuyla AYNI sözleşme (panel iki tarafı aynı şekilde okur).
     */
    public static function ep_nettest( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-nettest' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }

        // WP-3006: taban `server_url`de yasar ve TEK kapidan okunur (WP-606). Burada hic
        // yazilmayan bir anahtar okunuyordu → teshis daima varsayilani olcuyordu.
        $panel = rtrim( (string) ya_api_base(), '/' );
        $host  = wp_parse_url( $panel, PHP_URL_HOST );
        if ( ! $host ) { $host = 'yedekalma.com'; }

        $out = [ 'ok' => true, 'panel' => $panel, 'host' => $host, 'source' => 'wordpress' ];

        // 1) DNS
        $t = microtime( true );
        $ip = gethostbyname( $host );
        $out['dns_ok'] = ( $ip && $ip !== $host );
        $out['dns_ip'] = $out['dns_ok'] ? $ip : null;
        $out['dns_ms'] = (int) round( ( microtime( true ) - $t ) * 1000 );

        // 2) Ham TCP:443 — HTTP'den bağımsız; SYN'e yanıt geliyor mu?
        $t = microtime( true );
        $errNo = 0; $errStr = '';
        // fsockopen da `disable_functions` ile kapatılabilir; kapalıysa TCP ölçümü ATLANIR
        // (fatal DEĞİL) — teşhis eksilir ama yedek/tanı akışı ölmez.
        $sock = function_exists( 'fsockopen' )
            ? @fsockopen( $out['dns_ok'] ? $ip : $host, 443, $errNo, $errStr, 15 )
            : false;
        $out['tcp_ok']    = (bool) $sock;
        $out['tcp_ms']    = (int) round( ( microtime( true ) - $t ) * 1000 );
        $out['tcp_error'] = $sock ? null : trim( $errStr . ' (' . $errNo . ')' );
        if ( $sock ) { fclose( $sock ); }

        // 3) Gerçek HTTPS isteği (TLS + uygulama katmanı)
        $t = microtime( true );
        $resp = wp_remote_get( $panel . '/api/health', [ 'timeout' => 20, 'redirection' => 2 ] );
        $out['https_ms'] = (int) round( ( microtime( true ) - $t ) * 1000 );
        if ( is_wp_error( $resp ) ) {
            $out['https_code']  = 0;
            $out['https_error'] = $resp->get_error_message();
        } else {
            $out['https_code']  = (int) wp_remote_retrieve_response_code( $resp );
            $out['https_error'] = null;
        }

        if ( ! $out['dns_ok'] ) {
            $out['verdict'] = 'DNS çözülemiyor: sunucunuz ' . $host . ' adresini bulamıyor.';
        } elseif ( ! $out['tcp_ok'] ) {
            $out['verdict'] = 'DNS çalışıyor (' . $ip . ') ama 443 portuna TCP bağlantısı kurulamıyor ('
                . $out['tcp_error'] . '). Sunucunuzdan DIŞA giden HTTPS trafiği engelleniyor.';
        } elseif ( 200 !== (int) $out['https_code'] ) {
            $out['verdict'] = 'TCP kuruluyor ama HTTPS isteği tamamlanmıyor (kod ' . $out['https_code']
                . ( $out['https_error'] ? ', ' . $out['https_error'] : '' ) . ').';
        } else {
            $out['verdict'] = 'Dışa bağlantı SORUNSUZ: DNS, TCP ve HTTPS çalışıyor.';
        }
        return new WP_REST_Response( $out, 200 );
    }

    /**
     * YAPILANDIRMA ÖZETİ (capability) — panelin "Yedekleme Planı" bölümü bu veriye göre
     * Dosya/Veritabanı/Mail satırlarını açar veya kilitler (client_agent'in config_summary
     * ucuyla birebir aynı sözleşme: DomainController::agentConfig bunu okur).
     *
     * KURAL (kullanılabilirlik gating'i): bir bileşen ancak müşteri onu WordPress'te
     * yapılandırdıysa aktif olur:
     *   - Dosyalar   → WordPress'te daima var.
     *   - Veritabanı → wp-config.php DB'si daima var → db_set=true.
     *   - Mail       → YALNIZCA Pro → E-posta'da hesap eklendiyse (mail_count>0); yoksa 0 → kilitli.
     *
     * Yalnızca sayısal/maskeli veri döner — parola/pass_enc ASLA sızmaz (sıfır-veri).
     */
    /**
     * WP-707: ek DB tavanini URETICIDEN oku. Sabit `Yedekalma_Db_Extra::EK_DB_TAVANI`
     * uzerinden CIPLAK okunursa, `class-db-extra.php` HENUZ YUKLENMEMISKEN
     * (`yedekalma.php:373-374` erken/kosullu yukleme yolu) PHP 8'de
     * `Error: Class not found` ile TUM istegi fatal'e dusururdu. Bu depoda tam olarak bu
     * sinif 11 canli domaini bir gun sessizce dusurmustu (AGT: yardimci ilk kullanimdan
     * SONRA yukleniyordu). Fail-safe: sinif yoksa uretici tavaniyla AYNI sabit deger.
     */
    private static function ek_db_tavani() {
        return class_exists( 'Yedekalma_Db_Extra' ) ? Yedekalma_Db_Extra::EK_DB_TAVANI : 20;
    }

    /**
     * WP-854 (denetim 2026-09-04): ROZET TAVANI, ÜRETİCİYLE **AYNI KÜMEYE** UYGULANIR.
     *
     * `Yedekalma_Db_Extra::hesaplar()` şunu yapar: sitenin KENDİ DB'sini ELE, kalanı
     * `EK_DB_TAVANI` (20) adette kes. Rozet ise tüm listeyi (kendi DB'si DAHİL) 20'de
     * kesiyordu → arşive 20 ek DB girerken rozette 19 ek DB görünüyordu. Tavan aynı
     * sayıydı ama küme farklıydı; "tek kaynak" yalnızca SAYI için sağlanmıştı.
     *
     * ⚠ SIRA KORUNUR: sitenin kendi DB'si listenin BAŞINDA kalır — panel ilk öğeyi
     *   "ana veritabanı" diye gösteriyor.
     *
     * @param string $wpDbName Sitenin kendi DB adı ('' olabilir)
     * @param array  $hepsi    Kendi DB'si + ek DB adları (tekilleştirilmiş)
     * @return array
     */
    private static function db_names_tavanli( $wpDbName, $hepsi ) {
        $kendi = trim( (string) $wpDbName );   // RST-3910: üreticiyle (hesaplar → kendi_db_mi) AYNI kural — ham ad, katlama yalnız lctn≠0
        $ekler = [];
        foreach ( (array) $hepsi as $ad ) {
            if ( $kendi !== '' && ( class_exists( 'Yedekalma_Db_Extra' ) ? Yedekalma_Db_Extra::ayni_db_mi( $ad, $kendi ) : trim( (string) $ad ) === $kendi ) ) { continue; }
            $ekler[] = (string) $ad;
        }
        $ekler = array_slice( $ekler, 0, self::ek_db_tavani() );   // ÜRETİCİYLE AYNI KÜME + AYNI TAVAN
        return $kendi !== '' ? array_merge( [ (string) $wpDbName ], $ekler ) : $ekler;
    }

    public static function ep_config_summary( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'status' => 'error' ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-config-summary' ) ) {
            return new WP_REST_Response( [ 'status' => 'error', 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $cfg ) ) { $cfg = []; }

        // Mail hesap sayısı — müşteri Pro → E-posta'da eklemişse > 0.
        $emails     = ( isset( $cfg['email_accounts'] ) && is_array( $cfg['email_accounts'] ) ) ? $cfg['email_accounts'] : [];
        $mail_count = count( $emails );

        // WordPress'in kendi veritabanı (wp-config.php) DAİMA vardır.
        $wp_db_name = defined( 'DB_NAME' ) ? (string) DB_NAME : '';
        $db_names   = [];
        if ( $wp_db_name !== '' ) { $db_names[] = $wp_db_name; }
        // Ek veritabanları (Pro → Veritabanı).
        if ( isset( $cfg['db_accounts'] ) && is_array( $cfg['db_accounts'] ) ) {
            foreach ( $cfg['db_accounts'] as $a ) {
                if ( is_array( $a ) && ! empty( $a['name'] ) ) { $db_names[] = (string) $a['name']; }
            }
        }
        $db_names = array_values( array_unique( array_filter( $db_names, function ( $n ) { return $n !== ''; } ) ) );

        // Hariç tutulan yollar (Pro → Dosya).
        // Y-22: rozet HAM SATIR SAYMAZ — derlenmeyen kurallar sayıdan düşer ve ayrıca
        // bildirilir. Ekrandaki sayı, yedeğin gerçekte yaptığı işle aynı olmak zorunda.
        // WP-002 (2026-08-19): rozet, üreticinin okuduğu İKİNCİ KAYNAĞI okumuyordu. Burası
        // yalnız `yedekalma_pro_config`'i ayrıştırıyordu; üretici `user_exclude_patterns()`
        // geriye uyum için ESKİ `yedekalma_settings['exclude_paths']` anahtarını da
        // birleştiriyor. Eski anahtara elle yazılmış kuralı olan kurulumda panel "N hariç yol"
        // derken yedek N+M uyguluyordu — bu dosyanın kendi kuralının ( "ÖLÇEN ile ÜRETEN
        // aynı eşleştirmeyi kullanmak zorunda") ihlali. Artık ölçüm de TEK kaynaktan okuyor.
        // '#' ile başlayan satırlar burada elenir; eşleştirici de onları atlıyor (, ).
        $exclude_all  = array_values( array_filter( self::user_exclude_patterns(), function ( $p ) { return $p !== '' && $p[0] !== '#'; } ) );
        $exclude_bad  = self::invalid_exclude_patterns( $exclude_all );
        $exclude_list = array_values( array_filter( $exclude_all, function ( $p ) use ( $exclude_bad ) { return ! in_array( $p, $exclude_bad, true ); } ) );

        // Posta hesaplarının ADRESLERİ (parola/sunucu YOK) — panel geri yükleme sihirbazında
        // "eski kutu → yeni kutu" eşlemesi için hedef listesi olarak kullanılır.
        $mail_users = [];
        foreach ( $emails as $ea ) {
            if ( ! is_array( $ea ) ) continue;
            $u = '';
            foreach ( [ 'user', 'username', 'email', 'address' ] as $k ) {
                if ( ! empty( $ea[ $k ] ) ) { $u = (string) $ea[ $k ]; break; }
            }
            if ( $u !== '' ) { $mail_users[] = $u; }
        }
        $mail_users = array_values( array_unique( $mail_users ) );

        return new WP_REST_Response( [
            'status'             => 'success',
            'db_set'             => ( $wp_db_name !== '' ),
            'db_name'            => $wp_db_name,
            // ⚠ WP-854 (denetim 2026-09-04): TAVAN BİR EKSİK UYGULANIYORDU.
            // Burada `array_slice( $db_names, 0, ek_db_tavani() )` yazıyordu. `$db_names`
            // sitenin KENDİ DB'siyle BAŞLIYOR (yukarıda `$wp_db_name` ilk eleman), üretici
            // (`Yedekalma_Db_Extra::hesaplar()`) ise kendi DB'sini ELEYİP kalanı 20'de kesiyor.
            // Yani tavan aynı sayı üzerinden ama FARKLI KÜMEYE uygulanıyordu: arşive 20 ek DB
            // giriyor, rozette 19 ek DB + 1 kendi DB'si görünüyordu. 20'nci ek DB panelin
            // hedef listesinde HİÇ görünmüyor — ve `db_skipped`e de yazılmıyor, çünkü
            // gerçekte atlanmadı. Yani "eksik" görünen şey aslında YEDEKLENMİŞTİ; ters yönde
            // bir yalan, ama yine de rozet ile arşivin ayrışması.
            // ÇÖZÜM: tavan ÜRETİCİYLE AYNI KÜMEYE uygulanır — kendi DB'si tavandan MUAF.
            'db_names'           => self::db_names_tavanli( $wp_db_name, $db_names ),
            'mail_count'         => $mail_count,
            'mail_users'         => array_slice( $mail_users, 0, 50 ),
            'files_start'        => '',
            'files_exclude'      => count( $exclude_list ),
            'files_exclude_list' => array_slice( $exclude_list, 0, 50 ),
            'files_exclude_invalid' => array_slice( $exclude_bad, 0, 20 ),
            // WP-825: çalışan ama YALNIZ DOSYA ADINA uygulanan joker kalıplar. Geçersiz
            // DEĞİLdir (sayımdan düşmez); panel sarı bir not gösterir.
            'files_exclude_filename_only' => array_slice( self::ya_filename_only_patterns( $exclude_list ), 0, 20 ),
        ], 200 );
    }

    /**
     * BOYUT ÖLÇÜMÜ (probe) — panel "Kontrol Et". YEDEK ALMAZ; kaynak dosya boyutu
     * (ABSPATH, hariç tutulan dizinler çıkarılmış, ~10sn süre-sınırlı) + DB boyutu
     * (information_schema data+index toplamı) ölçüp döner. Read-only.
     */
    /**
     * ═══ UCUS ONCESI KONTROL — YEDEK BASLAMADAN ONCE HER SEYI SINA ═══
     *
     * NEDEN VAR (operator istegi + bugunun canli arizalari, 2026-08-18):
     * Bugun yasanan HER hata, yedegin EN PAHALI aninda ortaya cikti:
     *   · "Hedef klasor olusturulamadi"  -> %95te, ~15 dk sonra
     *   · "hedef: none"                  -> yedek basladiktan sonra
     *   · DB kimlik hatasi (1045)        -> dokum asamasinda
     * Hepsi ONDEN gorulebilirdi. 15-20 dakika bekleyip hata almak, ayni hatayi ilk saniyede
     * almaktan kat kat pahalidir: kullanicinin zamani ve musteri sunucusunun kaynagi bosa
     * gider, ustelik yedek de alinmamis olur.
     *
     * TASARIM: burada hicbir sey "denenmis gibi" yapilmaz — GERCEKTEN yapilir.
     * Ozellikle disk kontrolu, yedek klasorunun TA KENDISINE gercek bir dosya yazip siler;
     * `is_writable()` paylasimli hostingde (kota, immutable bit, acilamayan mount) YALAN
     * SOYLEYEBILIR. Bugunku ariza tam olarak `is_writable`in yakalayamadigi siniftandi.
     *
     * Sozlesme `client_agent/run.php?preflight=1` ile BIREBIR ayni: panel iki istemciyi TEK
     * kodla okuyabilsin. state: ok | warn | fail. 'fail' = yedek BASLAMAMALI.
     */
    public static function ep_preflight( $req ) {
        if ( ! self::authed( $req ) ) { return new WP_REST_Response( [ 'ok' => false ], 403 ); }
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-preflight' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        ya_set_time_limit( 60 );

        $checks = [];
        $add = static function ( $key, $label, $state, $value, $hint = '' ) use ( &$checks ) {
            $checks[] = [ 'key' => $key, 'label' => $label, 'state' => $state,
                          'value' => (string) $value, 'hint' => $hint ];
        };

        // 1) PHP surumu
        $pv = PHP_VERSION;
        $add( 'php', 'PHP surumu',
            version_compare( $pv, '7.4', '<' ) ? 'fail' : ( version_compare( $pv, '8.0', '<' ) ? 'warn' : 'ok' ),
            $pv,
            version_compare( $pv, '7.4', '<' )
                ? 'Eklenti PHP 7.4+ gerektirir. Hosting panelinizden 8.1+ secin.'
                : ( version_compare( $pv, '8.0', '<' ) ? 'Calisir ama 8.1+ onerilir.' : '' ) );

        // 2) Zorunlu/opsiyonel eklentiler
        foreach ( [
            [ 'zip',      'ZipArchive (zip)', true,  'Yedek arsivi olusturmak icin ZORUNLU.' ],
            [ 'curl',     'cURL',             true,  'Yukleme ve panelle iletisim icin ZORUNLU.' ],
            [ 'openssl',  'OpenSSL',          false, 'Sifreli yedek icin onerilir.' ],
            [ 'mbstring', 'mbstring',         false, 'Turkce dosya adlari icin onerilir.' ],
        ] as $e ) {
            list( $ext, $lbl, $zorunlu, $hint ) = $e;
            $has = extension_loaded( $ext ) || ( 'zip' === $ext && class_exists( 'ZipArchive' ) );
            $add( 'ext_' . $ext, $lbl, $has ? 'ok' : ( $zorunlu ? 'fail' : 'warn' ),
                  $has ? 'var' : 'YOK', $has ? '' : $hint );
        }

        // 3) YEDEK KLASORU — GERCEK YAZMA TESTI (bugunku arizanin tam kontrolu)
        list( $taban, $kaynak ) = self::ya_uploads_basedir();
        if ( '' === $taban || ! is_dir( $taban ) ) {
            // ya-taban-ham-onayli: TANI METNI. WordPress'in BILDIRDIGI ham taban, dogrulanmis
        // tabanla YAN YANA gosterilir; ikisinin farkli olmasi tasinmis site teshisidir.
        // Dogrulanmis degeri basmak, teshisin kendisini yok ederdi.
        $bildirilen = ( function_exists( 'wp_upload_dir' ) && ! empty( wp_upload_dir()['basedir'] ) )
                ? wp_upload_dir()['basedir'] : '(bos)';
            $add( 'backup_dir', 'Yedek klasoru', 'fail', 'YOK',
                'WordPress su yolu bildiriyor: ' . $bildirilen . ' — ama bu klasor yok. Site tasindiysa '
                . 'Ayarlar > Medya altindaki yukleme klasoru yolu ESKI sunucununki olabilir; bosaltin.' );
        } else {
            $dir = rtrim( $taban, '/' ) . '/' . ( function_exists( 'yedekalma_local_backup_dirname' )
                ? yedekalma_local_backup_dirname() : 'YedekAlmaBackup' );
            if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
            if ( ! is_dir( $dir ) ) {
                $add( 'backup_dir', 'Yedek klasoru', 'fail', 'olusturulamadi',
                      'Klasor olusturulamadi: ' . $dir . ' (ust klasorde yazma izni yok olabilir).' );
            } else {
                // is_writable YETMEZ: kota/immutable/mount sorunlari ancak GERCEK yazmada gorunur.
                $probe = $dir . '/.ya-preflight-' . bin2hex( random_bytes( 4 ) );
                $yazdi = @file_put_contents( $probe, str_repeat( 'y', 65536 ) );
                if ( 65536 !== $yazdi ) {
                    $le = function_exists( 'error_get_last' ) ? error_get_last() : null;
                    @unlink( $probe );
                    $add( 'backup_dir', 'Yedek klasoru yazma testi', 'fail', 'BASARISIZ',
                        'Klasore yazilamadi: ' . $dir . ' · Sistem mesaji: '
                        . ( ( is_array( $le ) && ! empty( $le['message'] ) ) ? $le['message'] : 'yok' )
                        . ' — disk/kota dolu ya da yazma izni yok.' );
                } else {
                    @unlink( $probe );
                    $add( 'backup_dir', 'Yedek klasoru yazma testi', 'ok', $dir,
                          'wp_upload_dir' === $kaynak ? '' : ( 'Kaynak: ' . $kaynak ) );
                }
            }
        }

        // 4) DISK / KOTA
        $bos = self::ya_disk_free( $taban );
        if ( false === $bos ) {
            $add( 'disk', 'Disk alani', 'warn', 'olculemedi', 'Hosting olcume izin vermiyor olabilir.' );
        } else {
            $mb = round( $bos / 1048576, 1 );
            $add( 'disk', 'Disk alani', $bos < 209715200 ? 'fail' : ( $bos < 524288000 ? 'warn' : 'ok' ),
                  $mb . ' MB',
                  $bos < 209715200
                    ? 'Bos alan 200 MB altinda — yedek yazilamadan kesilir. Eski yedekleri silin ya da '
                      . 'uzak bir depolama hedefi tanimlayin.'
                    : ( $bos < 524288000 ? 'Bos alan az; buyuk sitelerde yetmeyebilir.' : '' ) );
        }

        // 5) VERITABANI — gercek sorgu
        global $wpdb;
        $dbOk = false;
        $dbMsg = '';
        if ( isset( $wpdb ) && is_object( $wpdb ) ) {
            $r = @$wpdb->get_var( 'SELECT 1' );
            $dbOk = ( '1' === (string) $r );
            $dbMsg = $dbOk ? '' : (string) ( isset( $wpdb->last_error ) ? $wpdb->last_error : '' );
        }
        $add( 'db', 'Veritabani erisimi', $dbOk ? 'ok' : 'fail', $dbOk ? 'var' : 'YOK',
              $dbOk ? '' : ( 'Veritabanina sorgu yapilamadi. ' . $dbMsg ) );

        // 6) BELLEK ve SURE
        $ml  = ini_get( 'memory_limit' );
        $mlB = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) $ml ) : 0;
        $add( 'memory', 'Bellek limiti', ( $mlB <= 0 || $mlB >= 134217728 ) ? 'ok' : 'warn', (string) $ml,
              ( $mlB > 0 && $mlB < 134217728 ) ? '128 MB alti; buyuk sitelerde yedek kesilebilir.' : '' );
        $met = (int) ini_get( 'max_execution_time' );
        $add( 'exec_time', 'Azami calisma suresi', ( 0 === $met || $met >= 30 ) ? 'ok' : 'warn',
              $met ? ( $met . ' sn' ) : 'sinirsiz',
              ( $met > 0 && $met < 30 ) ? '30 sn alti; her parca cok kucuk kalir ve yedek uzar.' : '' );

        // 7) KENDI ARTIKLARIMIZ
        $artik = 0;
        $artikBayt = 0;
        if ( '' !== $taban && is_dir( $taban ) ) {
            foreach ( (array) @scandir( $taban ) as $ad ) {
                if ( '.' === $ad || '..' === $ad ) { continue; }
                if ( self::ya_is_own_temp( $ad ) && is_file( $taban . '/' . $ad ) ) {
                    $artik++;
                    $artikBayt += (int) @filesize( $taban . '/' . $ad );
                }
            }
        }
        $add( 'leftovers', 'Yarim kalmis yedek artiklari', $artik > 0 ? 'warn' : 'ok',
              $artik > 0 ? ( $artik . ' dosya · ' . round( $artikBayt / 1048576, 1 ) . ' MB' ) : 'yok',
              $artik > 0 ? 'Onceki yarim kalmis kosulardan kalmis. Yedege GIRMIYORLAR ama yer kapliyorlar.' : '' );

        $fail = 0;
        $warn = 0;
        foreach ( $checks as $c ) {
            if ( 'fail' === $c['state'] ) { $fail++; } elseif ( 'warn' === $c['state'] ) { $warn++; }
        }
        return new WP_REST_Response( [
            'ok'     => ( 0 === $fail ),
            'source' => 'wordpress',
            'fail'   => $fail,
            'warn'   => $warn,
            'checks' => $checks,
        ], 200 );
    }

    public static function ep_size( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-size' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        ya_set_time_limit( 30 );
        global $wpdb;
        $out = [ 'ok' => true, 'files_bytes' => 0, 'db_bytes' => 0, 'capped' => false, 'db_err' => '' ];

        // Dosyalar: ABSPATH — cache/diğer-yedek/VCS dizinleri hariç (yedekle aynı skip listesi).
        $root = rtrim( ABSPATH, '/\\' );
        $skip = self::skip_prefixes();
        // ── KENDİ YEDEK KLASÖRÜMÜZ ÖLÇÜME GİRMEZ ──
        // Yedeğin KENDİSİ bu klasörü zaten atlıyor (collect_files_public / ya_build_full_zip)
        // ama ÖLÇÜM atlamıyordu: panel "site boyutu" olarak kendi arşivlerimizi de sayıyordu.
        // Sonuç her yedekten sonra büyüyen sahte bir boyut (canlıda 6,5 GB'lık arşivlerin
        // durduğu sitede 15,4 GB "site boyutu") → kullanıcıya yanlış bilgi, kapasite ve plan
        // kararlarına yanlış girdi. Klasör adı RASTGELE üretilir (YedekAlmaBackup-wp-<hex>),
        // bu yüzden sabit önek listesiyle (skip_prefixes) yakalanamaz; realpath ile
        // karşılaştırılır — symlink'le başka yere bağlansa da doğru çalışır.
        // TABAN DOGRULANMIS KAYNAKTAN (2026-08-18): ham `wp_upload_dir()` tasinmis sitede
        // ESKI sunucunun yolunu doner → `$backupsReal` false kalir → yedek klasoru
        // DISLANMAZ ve arsiv KENDI onceki arsivlerini icine alir (ab0f4e14'te kapatilan
        // hatanin geri donusu). Yazma yolu zaten ya_uploads_basedir() kullaniyordu.
        list( $uploadsBase ) = self::ya_uploads_basedir();
        // SEC-013 (2026-08-20): TEK ad DEGIL, TUM kokler. Yeniden adlandirma kalici basarisiz
        // olursa eski klasor YERINDE KALIR; yalniz guncel adi elemek onu yedegin ICINE alirdi.
        $backupsReal = self::ya_local_backup_roots();
        // ── KULLANICININ HARİÇ TUTMA LİSTESİ ÖLÇÜMDE DE UYGULANIR ──
        // Yukarıdaki notun aynı hatası, ikinci kez ve aynı fonksiyonda: ölçüm, yedeğin
        // ATLADIĞI dosyaları sayıyordu. Müşteri 10 GB'lık bir klasörü hariç tutunca yedek
        // küçülüyor ama panel hâlâ eski boyutu gösteriyordu. files_bytes buradan
        // TestConnectionController → src_files_bytes → MeasurementService'e gidiyor;
        // yani tahmin, kapasite ve plan kararlarının girdisi yanlış oluyordu.
        // ÖLÇEN ile ÜRETEN aynı eşleştirmeyi kullanmak zorunda (ya_exclude.php docblock'u
        // bu dersi zaten yazmıştı; genel modül run.php:938 bunu doğru yapıyor).
        $userEx = self::user_exclude_patterns();
        $rootLen = strlen( $root ) + 1;
        $deadline = microtime( true ) + 10;
        $size = 0;
        try {
            // ── BUDAMA DİZİN DÜZEYİNDE (2026-08-12) ──
            // Eskiden burada düz bir RecursiveIteratorIterator vardı: hariç tutulan klasörlerin
            // İÇİNE de iniyor, elemeyi yaprakta yapıyordu. 10 saniyelik bütçe zaten atılacak
            // dosyaları gezerek tükeniyor, `capped=true` dönüyor ve `files_bytes` gerçeğin çok
            // altında kalıyordu — üstelik en çok arşiv biriktiren (en büyük) sitede en yanlış.
            // Artık backupsReal / skip öneki / kullanıcı kalıbı olan alt ağaca HİÇ İNİLMİYOR.
            // Aşağıdaki yaprak kontrolleri bilerek DURUYOR (ikinci katman).
            $it = self::pruned_iterator( $root, $skip, $backupsReal, $userEx );
            foreach ( $it as $f ) {
                if ( microtime( true ) > $deadline ) { $out['capped'] = true; break; }
                if ( ! $f->isFile() ) continue;
                // ── WP-910 (denetim 2026-08-28): ÖLÇÜM ARTIK TEK KARAR NOKTASINDAN GEÇİYOR ──
                // Burada yaprak süzgeci ELLE tekrarlanıyordu ve `ya_leaf_reason()`'daki ÜÇ
                // kuralı atlıyordu: kendi geçici artıklarımız (`ya_is_own_temp`), şifreleme
                // anahtarı dizini (`ya_key_dir_real`, WP-903) ve OKUNAMAYAN dosyalar. Yani
                // `/size` yedeğe GİRMEYECEK dosyaları "girecek" diye sayıyordu; o değer
                // TestConnectionController → PluginBridgeService::sourceSize → MeasurementService
                // zinciriyle KAPASİTE ve PLAN kararlarına giriyor. `ya_leaf_reason`'ın kendi
                // docblock'u zaten "ölçen ile üreten aynı cevabı vermek ZORUNDA" diyor —
                // bu, o sorunun DÖRDÜNCÜ cevabıydı; artık dördü de aynı yerden okuyor.
                $__p  = $f->getPathname();
                $rel  = str_replace( chr( 92 ), '/', substr( $__p, $rootLen ) );
                if ( '' !== self::ya_leaf_reason( $__p, $rel, $skip, $userEx, $backupsReal ) ) { continue; }
                $size += (int) $f->getSize();
            }
        } catch ( \Throwable $e ) { /* okunamayan dizin → o ana kadarki boyut */ }
        $out['files_bytes'] = $size;

        // DB: information_schema toplam (data+index) boyutu — mevcut WP veritabanı.
        try {
            $db = defined( 'DB_NAME' ) ? DB_NAME : '';
            $val = $wpdb->get_var( $wpdb->prepare(
                'SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = %s',
                $db
            ) );
            $out['db_bytes'] = (int) $val;
        } catch ( \Throwable $e ) { $out['db_err'] = substr( $e->getMessage(), 0, 200 ); }

        return new WP_REST_Response( $out, 200 );
    }

    // ── KALDIRILDI (2026-08-11 kod taraması): /db · /files · /manifest · /file · /diag ──
    //
    // Bunlar panelin ESKİ "pull" kanalının uçlarıydı: panel siteye bağlanıp veritabanı
    // dökümünü, dosya ZIP'ini, dosya manifestini ve tek tek dosyaları ÇEKİYORDU. O kanal
    // yedeklemenin modül/eklenti tarafından ÜRETİLİP gönderildiği modele geçilince
    // (direct-backup + dl) emekli oldu — ama UÇLAR KAYITLI KALDI.
    //
    // Tarama sonucu: panel kaynağında bu beş uca giden TEK bir çağrı yok (uç adları
    // yalnızca bu dosyanın kendi docblock'unda geçiyordu); eklentinin kendi admin
    // arayüzü de yalnızca /direct-restore kullanıyor.
    //
    // NEDEN SİLİNDİ, "dursun zararı yok" DEĞİL: hepsi `pull_secret` ile korunuyordu ve o
    // sır TAM VERİTABANI DÖKÜMÜ + KÖKTEN DOSYA OKUMA yetkisi verir. Yani her müşterinin
    // sitesinde, hiçbir ürün değeri üretmeyen ama sır sızarsa sitenin tamamını okutan
    // beş kapı açık duruyordu. Ölü kod, güvenlik yüzeyi olduğunda "nötr" değildir.
    //
    // KALAN ÖLÇÜM UCU: /size DURUYOR ve artık GERÇEKTEN kullanılıyor — panelin
    // "Kontrol Et" akışı (TestConnectionController::probeSizeViaWordPress →
    // PluginBridgeService::sourceSize) WordPress domainlerinde kaynak boyutunu buradan
    // okur. Aynı taramada bulunmuştu: ep_size hazırdı ama panel onu hiç çağırmıyordu.
    //
    // GERİ GEREKİRSE: git geçmişi (bu commit'in ebeveyni) tam gövdeleri taşır. Yeniden
    // eklenirse hariç tutma listesi (is_user_excluded) ilk turda uygulanmalı — bu beş
    // uçtan ikisi tam da o eksikle yayına girmişti.

    /** Çok-segmentli göreli yol sanitize (traversal imkânsız; BÜYÜK/küçük harf korunur). */
    /** SEC-717 — kara liste + GEREKCE `storage_receiver/lib.php` ikizinde (RCV-002 ccTLD
     *  ayrimi · SEC-008 genislemesi). Govde ikizle BIREBIR: check-twin-parity.mjs olcer. */
    private static function ya_calistirilabilir_ad_notrle( $ad, $dizinMi = false ) {
        static $exec = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht', 'phtml', 'phar', 'inc', 'shtml', 'shtm',
            'cgi', 'fcgi', 'pl', 'py', 'rb', 'sh', 'bash', 'lua', 'jsp', 'jspx', 'jspf', 'asp', 'aspx', 'cfm', 'cfml',
            'htaccess', 'htpasswd', 'user', 'ini', 'xhtml', 'svg',
        ];
        static $cctld = [ 'pl', 'py', 'sh' ]; $parcalar = explode( '.', strtolower( (string) $ad ) ); $sonIndeks = count( $parcalar ) - 1;
        foreach ( $parcalar as $__i => $parca ) {
            if ( ! in_array( $parca, $exec, true )   // RCV-002: muafiyet DIZIN + SON parca + ccTLD
                || ( $dizinMi && $__i === $sonIndeks && $sonIndeks > 0 && in_array( $parca, $cctld, true ) ) ) { continue; }
            return 'blocked_' . substr( md5( (string) $ad ), 0, 16 ) . '.dat';
        }
        return $ad;
    }

    private static function ya_safe_rel( $p, $sonSegmentDosyaMi = true ) {
        $p = str_replace( '\\', '/', (string) $p );
        $out = [];
        foreach ( explode( '/', $p ) as $seg ) {
            $seg = trim( $seg );
            if ( $seg === '' || $seg === '.' || $seg === '..' ) { continue; }
            $seg = preg_replace( '/[^A-Za-z0-9\.\-_]/', '_', $seg );
            $seg = trim( $seg, '.' );
            if ( $seg === '' ) { continue; }
            if ( strlen( $seg ) > 120 ) { $seg = substr( $seg, 0, 120 ); }
            // SEC-717: uzanti notrlestirilir. Tam gerekce `storage_receiver/lib.php` ikizinde.
            $out[] = $seg;   // HAM; notrlestirme asagida KONUMA gore (RCV-002)
        }
        $son = count( $out ) - 1;   foreach ( $out as $__i => $seg ) { $out[$__i] = self::ya_calistirilabilir_ad_notrle( $seg, $__i < $son || ! $sonSegmentDosyaMi ); }
        return implode( '/', $out );
    }

    /**
     * DOMAIN İÇİ (local_link): PANEL-tetiklemeli yedeği WP sunucusunda BİZİM belirttiğimiz yola
     * (ticket.agent_rel = YedekAlmaBackup-<müşteri>/<domain>/<tür>/<yıl-ay>/<gün>/yedek-<His>.zip)
     * kaydeder + public token'lı indirme URL'i döner. Klasör .htaccess Deny + tahmin-edilemez
     * müşteri kökü ile korunur; token→yol eşlemesi yedekalma_dl_tokens option'ında.
     */
    /**
     * @param bool $mayMove Arşive BAŞKA kimse ihtiyaç duymuyorsa true → kopyalamak yerine TAŞI.
     */
    /**
     * ═══ GÜVENİLİR uploads TABANI (canlı olay: dorukestetik, 2026-08-18) ═══
     *
     * `wp_upload_dir()['basedir']` HER ZAMAN doğru değildir. WordPress bu değeri, veritabanındaki
     * `upload_path` seçeneği doluysa ORADAN alır. Site başka bir sunucuya TAŞINDIĞINDA veritabanı
     * eski hostun MUTLAK YOLUNU taşımaya devam eder ve yeni sunucuda öyle bir dizin YOKTUR.
     *
     * Sahada tam bu görüldü:
     *     mkdir(): Permission denied
     *     En derin VAR OLAN üst klasör: /home        <-- /home/u1448174/... hiç yok
     *     Orada boş alan: 30.480 MB                  <-- disk/kota SORUN DEĞİL
     * Site çalışıyordu ve ABSPATH üzerinden yapılan boyut ölçümü sorunsuzdu; bozuk olan yalnız
     * uploads tabanıydı. Yani yedek, VAR OLMAYAN bir yola yazmaya çalışıp her seferinde ölüyordu.
     *
     * Bu yüzden tabana KÖRÜ KÖRÜNE güvenmiyoruz: kullanılabilir olduğu (var + yazılabilir)
     * DOĞRULANIR, değilse dosya sisteminden türetilen sağlam adaylara düşülür. Sıra bilinçli —
     * önce WordPress'in kendi beyanı, sonra kurulumun gerçek yapısı.
     *
     * @return array{0:string,1:string} [taban, secim_gerekcesi]
     */
    public static function ya_uploads_basedir() {
        $adaylar = [];
        $ud = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : [];
        if ( ! empty( $ud['basedir'] ) ) { $adaylar['wp_upload_dir'] = (string) $ud['basedir']; }
        if ( defined( 'WP_CONTENT_DIR' ) ) { $adaylar['WP_CONTENT_DIR'] = WP_CONTENT_DIR . '/uploads'; }
        if ( defined( 'ABSPATH' ) ) { $adaylar['ABSPATH'] = rtrim( ABSPATH, '/' ) . '/wp-content/uploads'; }

        foreach ( $adaylar as $kaynak => $yol ) {
            if ( '' === $yol ) { continue; }
            if ( is_dir( $yol ) && is_writable( $yol ) ) {
                return [ $yol, $kaynak ];
            }
        }
        // Hicbiri hazir degil: OLUSTURULABILIR ilk adayi dene (yeni kurulumda uploads henuz yok olabilir).
        foreach ( $adaylar as $kaynak => $yol ) {
            if ( '' === $yol ) { continue; }
            if ( wp_mkdir_p( $yol ) && is_writable( $yol ) ) {
                return [ $yol, $kaynak . ' (olusturuldu)' ];
            }
        }
        // Hepsi basarisiz: ilk adayi don ki cagiran KENDI hata mesajini uretebilsin.
        $ilk = reset( $adaylar );
        return [ $ilk ? $ilk : '', 'hicbiri-kullanilabilir-degil' ];
    }

    private static function ya_local_link_store( $t, $zipPath, $mayMove = false ) {
        // ═══ SEBEBİ SÖYLEMEYEN HATA ARTIK YOK (canlı olay: www.dorukestetik.com.tr, 2026-08-17)
        // Bu fonksiyon BEŞ ayrı yerde çıplak `['ok'=>false]` döndürüyordu; panelde tek bir
        // `upload_failed` görünüyordu. Disk mi doldu, izin mi yok, klasör mü açılamadı —
        // ne müşteri ne operatör bilemiyordu. Domain-içi depolamada "yükleme" aslında
        // MÜŞTERİNİN kendi diskine yazmaktır; en olası sebep DİSK/KOTA'dır ve bunu söylemek
        // sorunu dakikalar içinde çözülebilir hâle getirir.
        $fail = static function ( $sebep ) {
            return [ 'ok' => false, 'remote_id' => '', 'error' => 'local_store_failed', 'detail' => $sebep ];
        };
        $rel  = self::ya_safe_rel( isset( $t['agent_rel'] ) ? (string) $t['agent_rel'] : '' );
        if ( $rel === '' ) { $rel = 'yedek-' . gmdate( 'His' ) . '.zip'; }
        // TABAN ARTIK DOGRULANIYOR (bkz. ya_uploads_basedir): tasinan sitelerde
        // `wp_upload_dir()` eski hostun MUTLAK yolunu donduruyor ve o yol yeni sunucuda YOK.
        list( $uploadsBase, $tabanKaynak ) = self::ya_uploads_basedir();
        if ( '' === $uploadsBase || ! is_dir( $uploadsBase ) || ! is_writable( $uploadsBase ) ) {
            // ya-taban-ham-onayli: TANI METNI. WordPress'in BILDIRDIGI ham taban, dogrulanmis
        // tabanla YAN YANA gosterilir; ikisinin farkli olmasi tasinmis site teshisidir.
        // Dogrulanmis degeri basmak, teshisin kendisini yok ederdi.
        $bildirilen = ( function_exists( 'wp_upload_dir' ) && ! empty( wp_upload_dir()['basedir'] ) )
                ? wp_upload_dir()['basedir'] : '(bos)';
            return $fail( sprintf(
                'Yükleme klasörü kullanılamıyor. WordPress %s diyor ama bu yol yok ya da yazılamıyor. '
                . 'Site başka bir sunucuya taşındıysa veritabanındaki "upload_path" ayarı ESKİ sunucunun '
                . 'yolunu taşıyor olabilir (Ayarlar > Medya, ya da wp_options.upload_path). '
                . 'Denenen adaylar: wp_upload_dir, WP_CONTENT_DIR/uploads, ABSPATH/wp-content/uploads.',
                $bildirilen
            ) );
        }
        $baseDir = $uploadsBase . '/' . yedekalma_local_backup_dirname();
        if ( ! file_exists( $baseDir ) ) { wp_mkdir_p( $baseDir ); }
        if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $baseDir ); }
        $dest    = $baseDir . '/' . $rel;
        $destDir = dirname( $dest );
        if ( ! file_exists( $destDir ) ) { wp_mkdir_p( $destDir ); }
        // ═══ KOPYALAMA DEĞİL, TAŞIMA (canlı olay: www.dospathermal.com, 2026-08-17) ═══
        // Burası domain-içi depolamanın SON adımı ve tek işi arşivi `.tmp`'ten yedek klasörüne
        // koymak. Eskiden bu KOŞULSUZ `copy()` idi ve iki ölümcül sonucu vardı:
        //
        //   1) SÜRE: 7,6 GB'lık bir arşivin kopyalanması paylaşımlı diskte dakikalar sürer.
        //      Hosting isteği 60 sn'de kesince (LiteSpeed "Request Timeout", HTTP 500) kopya
        //      YARIM kalır; sonraki tur aynı adımı SIFIRDAN başlatır. Yedek asla bitmez —
        //      müşteri dosya yöneticisinde büyüyüp büyüyüp sıfırlanan bir dosya görür.
        //      Sonsuz döngünün gözle görülür kanıtı tam olarak buydu.
        //   2) DİSK: kopya, zirvede arşivin İKİ TAM KOPYASINI diskte tutar (7,6 + 7,6 GB).
        //      Yarım kalan kopyalar da temizlenmediği için müşterinin kotası doluyordu.
        //
        // Kaynak (<uploads>/<yedek klasörü>/.tmp) ve hedef (<uploads>/<yedek klasörü>/…) AYNI
        // dosya sistemindedir → `rename()` sadece dizin girdisini değiştirir: ANINDA biter,
        // ek disk istemez, yarıda kalamaz (atomiktir). 60 sn'lik pencere artık sorun değil.
        //
        // $mayMove yalnızca arşive BAŞKA kimsenin ihtiyacı olmadığında true gelir; ek hedefe
        // (mirror) de yüklenecekse taşımak dosyayı ayağımızın altından çeker, o yüzden orada
        // kopya sürer. rename() farklı aygıt/izin nedeniyle başarısız olursa da kopyaya düşülür
        // — davranış hiçbir kurulumda geriye gitmez.
        // Klasörler gerçekten oluştu mu / yazılabilir mi? (Sessizce devam edip copy'de
        // patlamak, sebebi bir adım geriye saklamak demekti.)
        if ( ! is_dir( $destDir ) ) {
            // ═══ TAHMİN DEĞİL, TEŞHİS ═══
            // Ilk yazim "ust klasorde yazma izni yok OLABILIR" diyordu. "Olabilir", operatoru
            // dogru yere goturmez: mkdir hem izin, hem KOTA/DISK DOLU, hem de bir ust klasorun
            // hic olmamasi yuzunden basarisiz olur ve cozumleri BIRBIRINDEN FARKLIDIR.
            // Burada uc olcum yapiyoruz ve sonucu mesaja koyuyoruz:
            //   1) EN DERIN VAR OLAN ust klasor hangisi (nerede durdugunu soyler)
            //   2) o klasor yazilabilir mi (izin mi?)
            //   3) orada bos alan ne kadar (kota/disk mi?)
            // Ayrica mkdir'in kendi sistem mesajini (error_get_last) tasiyoruz.
            $ust = $destDir;
            $adim = 0;
            while ( $ust && ! is_dir( $ust ) && $adim < 24 ) {
                $yeni = dirname( $ust );
                if ( $yeni === $ust ) { break; }
                $ust = $yeni;
                $adim++;
            }
            $bosUst = self::ya_disk_free( $ust );
            $le = function_exists( 'error_get_last' ) ? error_get_last() : null;
            return $fail( sprintf(
                'Hedef klasör oluşturulamadı: %s · En derin VAR OLAN üst klasör: %s (%s) · '
                . 'Orada boş alan: %s · Sistem mesajı: %s · '
                . 'En sık iki sebep: disk/kota dolu ya da üst klasörde yazma izni yok.',
                $destDir,
                $ust ? $ust : '(bulunamadı)',
                ( $ust && is_writable( $ust ) ) ? 'YAZILABİLİR' : 'YAZILAMAZ',
                ( false !== $bosUst ) ? ( round( $bosUst / 1048576, 1 ) . ' MB' ) : 'ölçülemedi',
                ( is_array( $le ) && ! empty( $le['message'] ) ) ? $le['message'] : 'yok'
            ) );
        }
        if ( ! is_writable( $destDir ) ) {
            return $fail( 'Hedef klasöre yazma izni yok: ' . $destDir );
        }

        // DİSK/KOTA: en olası sebep bu ve söylenmesi en kolay olan da bu.
        $gereken = @filesize( $zipPath );
        $bos = self::ya_disk_free( $destDir );
        if ( $gereken !== false && $bos !== false && $bos < $gereken ) {
            return $fail( sprintf(
                'Diskte yeterli yer yok: arşiv %.1f MB, boş alan %.1f MB. '
                . 'Eski yedekleri (Yedekler ekranı) silip yeniden deneyin.',
                $gereken / 1048576, $bos / 1048576
            ) );
        }

        $moved = false;
        if ( $mayMove ) {
            $moved = @rename( $zipPath, $dest );
        }
        if ( ! $moved && ! @copy( $zipPath, $dest ) ) {
            // Kopya da başarısız: son hatayı ve ölçülen boş alanı BİRLİKTE ver.
            $le = function_exists( 'error_get_last' ) ? error_get_last() : null;
            return $fail( sprintf(
                'Arşiv yedek klasörüne yazılamadı (%s). Arşiv %.1f MB, ölçülen boş alan %s. Sistem mesajı: %s',
                $mayMove ? 'taşıma ve kopyalama denendi' : 'kopyalama denendi',
                $gereken !== false ? $gereken / 1048576 : 0,
                $bos !== false ? sprintf( '%.1f MB', $bos / 1048576 ) : 'ölçülemedi',
                ( is_array( $le ) && ! empty( $le['message'] ) ) ? $le['message'] : 'yok'
            ) );
        }
        // Yazıldı ama TAM mı? Kısa yazma (disk dolması) sessiz kalmamalı.
        $yazilan = @filesize( $dest );
        if ( $gereken !== false && $yazilan !== false && $yazilan < $gereken ) {
            @unlink( $dest );
            return $fail( sprintf(
                'Arşiv EKSİK yazıldı (%.1f MB / %.1f MB) — disk dolmuş olabilir. Yarım dosya silindi.',
                $yazilan / 1048576, $gereken / 1048576
            ) );
        }
        @chmod( $dest, 0640 );
        // BKP-505: jeton uretimi TEK yerde (`ya_dl_token_mint`) — `dl-renew` ayni yolu
        // kullanir. Iki kopya yazmak bu deponun 1 numarali hata sinifidir.
        // WP-3002: ozet uretimde ZATEN hesaplandi (BKP-802) — deftere yazilir, `/dl` bir daha okumaz.
        return [ 'ok' => true, 'remote_id' => $rel, 'download_url' => self::ya_dl_token_mint( $rel, Yedekalma_Arsiv_Yardimci::md5_alanlari( $dest, self::$ya_md5 ) ) ];
    }

    /**
     * İndirme jetonu ömrü. SEC-04 (2026-08-13) ile kondu ve KALICIDIR: bu bir
     * "capability URL"dir — kimlik doğrulamasız, tam site + veritabanı arşivini verir.
     * Tek bir sızıntı (log, Referer, panel DB'si) kalıcı veri erişimine dönüşmesin diye
     * 72 saatte ölür.
     */
    const DL_TOKEN_TTL = 259200;   // 72 * HOUR_IN_SECONDS

    /**
     * Süresi dolmuş kayıtların `rel` eşlemesi ne kadar saklanır (BKP-505).
     *
     * ⚠ WP-907 (denetim 2026-08-25) — BU SÜRE ARTIK TEK BAŞINA KARAR VERMEZ.
     * Eşleme, `dl-renew`in eski jetonu bir dosyaya çözebilmesi için tutulur. 30 gün
     * "panel fark eder" varsayımına dayanıyordu, ama YEREL ARŞİVLERİN ÖMRÜ SINIRSIZ:
     * 30 günden eski bir arşiv hâlâ diskte dururken kaydı düşünce `dl-renew` "Token
     * defterde yok" (404) döner ve arşiv KALICI olarak sahte `missing` olur — BKP-505'in
     * tam olarak aynısı, 3 gün yerine 30 gün sonra. Bu yüzden budama artık SÜREYE değil
     * ARŞİVİN VARLIĞINA bakar; bu sabit yalnızca "dosyası da yok" kayıtlar için geçerlidir.
     */
    const DL_TOKEN_KEEP = 2592000;   // 30 gün

    /**
     * Bir arşiv için YENİ indirme jetonu üret ve tam adresi döndür (BKP-505).
     *
     * TEK ÜRETİM NOKTASI: hem ilk yükleme (`ya_local_link_store`) hem tazeleme
     * (`ep_dl_renew`) buradan geçer. İki kopya yazmak, bu deponun bir numaralı hata
     * sınıfıdır (düzeltme bir yola uygulanıp ikizine taşınmıyor).
     *
     * @param string $rel Arşivin yedek klasörüne göreli yolu.
     * @return string Tam indirme adresi.
     */
    private static function ya_dl_token_mint( $rel, $ek = [] ) {
        $token = bin2hex( random_bytes( 16 ) );
        $map   = get_option( 'yedekalma_dl_tokens', [] );
        if ( ! is_array( $map ) ) { $map = []; }
        // WP-3002: $ek = uretimde hesaplanan ozet (md5/md5_boy/md5_mt) — `/dl` onu okur.
        $map[ $token ] = array_merge( (array) $ek, [ 'rel' => $rel, 'created' => time() ] );
        update_option( 'yedekalma_dl_tokens', self::ya_dl_token_prune( $map ), false );
        return add_query_arg( [ 'token' => $token ], rest_url( self::NS . '/dl' ) );
    }

    /**
     * Defteri buda: ÖNCE gerçekten ÖLÜ kayıtlar (30 günü geçmiş VE arşivi diskte olmayan),
     * SONRA (hâlâ 500'ün üstündeyse) yalnız SÜRESİ DOLMUŞ kayıtların en eskileri.
     *
     * ⚠ SIRA ÖNEMLİ: eski kural yalnız `array_slice( -500 )` idi, yani defter dolduğunda
     * CANLI bir jetonu da atabiliyordu.
     * ⚠ WP-907: "eskimiş" ARTIK TEK BAŞINA YETMEZ — arşiv hâlâ diskteyse kayıt KORUNUR,
     * yoksa `dl-renew` o arşivi bir daha çözemez ve panel onu kalıcı `missing` sayar.
     *
     * @param array $map
     * @return array
     */
    private static function ya_dl_token_prune( $map ) {
        if ( ! is_array( $map ) ) { return []; }
        $simdi   = time();
        $kokler  = self::ya_local_backup_roots();
        foreach ( $map as $tok => $kayit ) {
            if ( ! is_array( $kayit ) ) { unset( $map[ $tok ] ); continue; }
            $olusturuldu = isset( $kayit['created'] ) ? (int) $kayit['created'] : 0;
            $eskimis     = ( $olusturuldu > 0 && ( $simdi - $olusturuldu ) > self::DL_TOKEN_KEEP );
            if ( ! $eskimis ) { continue; }
            // ═══ WP-907: SÜRE DEĞİL, ARŞİVİN VARLIĞI KARAR VERİR ═══════════════════════
            // Yerel arşivlerin ömrü SINIRSIZ. Kaydı 30 günde düşürmek, hâlâ diskte duran
            // bir arşivi `dl-renew` için ÇÖZÜLEMEZ yapar (404 "Token defterde yok") ve
            // panel onu kalıcı olarak `missing` ilan eder — BKP-505'in aynısı. Dosya
            // duruyorsa kaydı KORU; yalnız dosyası da yoksa düş.
            if ( self::ya_dl_rel_var_mi( $kayit, $kokler ) ) { continue; }
            // ÖLÇEMİYORSAK SİLMEYİZ: kök çözülemediyse (uploads tabanı geçici olarak
            // okunamıyor, taşınmış site) "dosya yok" DEĞİL, "bilmiyoruz" demektir. Bu
            // durumda kaydı düşürmek WP-907'nin ta kendisini geri getirirdi.
            if ( empty( $kokler ) ) { continue; }
            unset( $map[ $tok ] );
        }

        // ── DEFTER TAVANI — YALNIZ SÜRESİ DOLMUŞ KAYITLARA UYGULANIR (WP-907) ──────────
        // Eski kural düz `array_slice( $map, -500 )` idi: defter dolduğunda HÂLÂ GEÇERLİ
        // (72 saati dolmamış) bir jetonu da atabiliyordu — panelin o an kullandığı indirme
        // bağlantısı sessizce ölürdü. Tavan artık yalnız süresi dolmuş kayıtları, en
        // eskiden başlayarak budar; geçerli jetonlara HİÇ dokunulmaz.
        if ( count( $map ) > 500 ) {
            // ══ CORE-622: TAVAN, DİSKTE DURAN ARŞİVİN KAYDINI DÜŞÜREMEZ ════════════════
            // Yukarıdaki TTL budaması (WP-907) "süre değil, arşivin VARLIĞI karar verir"
            // kuralını uyguluyordu; TAVAN budaması ise aynı kuralı ALMAMIŞTI ve süresi
            // dolmuş bir kaydı, işaret ettiği dosya HÂLÂ DİSKTEYKEN atabiliyordu.
            // O jeton bir daha çözülemez → silme isteği geldiğinde "defterde yok" olur
            // ve (yukarıdaki düzeltmeden önce) panel arşivi silinmiş sayardı.
            $suresiDolmus = [];   // süresi dolmuş VE dosyası da YOK  → önce bunlar
            $dosyasiVar   = [];   // süresi dolmuş AMA dosyası DURUYOR → son çare
            foreach ( $map as $tok => $kayit ) {
                $c = isset( $kayit['created'] ) ? (int) $kayit['created'] : 0;
                if ( ! ( $c <= 0 || ( $simdi - $c ) > self::DL_TOKEN_TTL ) ) { continue; }
                if ( $kokler && self::ya_dl_rel_var_mi( $kayit, $kokler ) ) { $dosyasiVar[ $tok ] = $c; }
                else { $suresiDolmus[ $tok ] = $c; }
            }
            asort( $suresiDolmus );   // en eski önce
            foreach ( array_keys( $suresiDolmus ) as $tok ) {
                if ( count( $map ) <= 500 ) { break; }
                unset( $map[ $tok ] );
            }
            // ⚠ SON ÇARE VE BİLİNÇLİ TAVİZ: dosyası duran kayıtları da düşürmek zorunda
            //   kalırsak defter sınırsız büyümez — ama o arşivler bir daha jetonla
            //   adreslenemez. Bu KABUL EDİLEBİLİR çünkü artık FAIL-CLOSED'uz: panel o
            //   yedeği "silindi" saymaz, `failed` görür ve kaydı KORUR (yanlış muhasebe
            //   yerine görünür bir hata). Eşik 500'ün 4 katı: gerçek bir kurulumda bu
            //   sayıya ulaşmak için 2000'den fazla süresi dolmuş-ama-diskte arşiv gerekir.
            if ( count( $map ) > 2000 ) {
                asort( $dosyasiVar );
                foreach ( array_keys( $dosyasiVar ) as $tok ) {
                    if ( count( $map ) <= 2000 ) { break; }
                    unset( $map[ $tok ] );
                }
            }
        }
        return $map;
    }

    /**
     * WP-907 yardımcısı: bir jeton kaydının işaret ettiği arşiv HÂLÂ diskte mi?
     * Kök çözümü `ep_public_download` / `ep_dl_renew` ile birebir aynıdır (SEC-013).
     *
     * @param array    $kayit  Jeton kaydı ('rel' bekleniyor)
     * @param string[] $kokler ya_local_backup_roots()
     */
    private static function ya_dl_rel_var_mi( $kayit, $kokler ) {
        if ( empty( $kayit['rel'] ) || empty( $kokler ) ) { return false; }
        $rel = self::ya_safe_rel( (string) $kayit['rel'] );
        if ( '' === $rel ) { return false; }
        foreach ( (array) $kokler as $kok ) {
            $rp = @realpath( rtrim( (string) $kok, '/' ) . '/' . $rel );
            if ( false !== $rp && @is_file( $rp ) && self::ya_under_dir( $rp, $kok ) ) { return true; }
        }
        return false;
    }

    /**
     * BKP-505 — SÜRESİ DOLMUŞ İNDİRME JETONUNU TAZELE (kimlik doğrulamalı).
     *
     * ═══ NEDEN VAR ═══════════════════════════════════════════════════════════════════
     * Panel `agent_link`i KALICI bağlantı kabul eder
     * (`project_domain_link_permanent_no_ephemeral`); eklentinin jetonu ise 72 saatte
     * ölür. Panel bu çelişkiyi kapatmak için `renewDownloadUrl()` yazmıştı ve bu ucu
     * çağırıyordu — ama uç HİÇ YAZILMAMIŞTI. Her çağrı 404 alıyor, panel `null` görüp
     * arşivi `missing` ilan ediyordu.
     *
     * Sonuç canlıda ölçüldü: dört domainde 72 saatten eski yedeklerin tamamı sahte
     * `missing`; geri yükleme o kayıtlar için kapanmış, iki alarm kalıcı yanmış,
     * `missing` kayıtlar saklamadan muaf olduğu için sonsuza dek birikmişti — ve
     * ARŞİVLERİN HEPSİ MÜŞTERİNİN SUNUCUSUNDA DURUYORDU.
     *
     * ═══ NEDEN GÜVENLİ ═══════════════════════════════════════════════════════════════
     * TTL KALDIRILMADI. Süresi dolmuş jeton `ep_public_download`da hâlâ 410 alır ve
     * indirme VERİLMEZ. Bu uç `check_permission` arkasındadır (X-Yedekalma-Secret) —
     * yani yalnız panel çağırabilir, ve panel o siteye zaten yedek/geri yükleme
     * tetikleyebiliyor. Yetki yükselmesi yoktur.
     *
     * ⚠ DOSYA YOKSA TAZELEME YOK: arşiv gerçekten silinmişse 404 döner ve panel bugünkü
     *   davranışına devam eder (`missing`). "Kayıp" damgasının MEŞRU hâli budur ve
     *   korunmalıdır — aksi hâlde gerçek veri kaybını gizlerdik.
     */
    public static function ep_dl_renew( $req ) {
        // ── WP-514 KAPSAM BOSLUGU (olculdu 2026-09-09, SEC-002 turunda) ────────────────
        // WP-514 notu "9 uc permission_callback'e EK OLARAK govdede yetkiyi TEKRAR olcer,
        // tek istisna ep_provision" diyordu. Olculdu: `ep_dl_renew` de olcmuyordu — yani
        // istisna BIR DEGIL IKIYDI. Bugun acik bir kapi degil (permission_callback
        // caliniyor) ama kardeslerinden gevsek olmasinin bir sebebi yok; ustelik bu uc
        // INDIRME JETONUNUN OMRUNU UZATIR (musteri arsivine erisim penceresi).
        if ( ! self::authed( $req ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'forbidden' ], 403 );
        }
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-dl-renew' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth',
                'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        $token = (string) $req->get_param( 'token' );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
            return new WP_REST_Response( [ 'status' => 'error', 'message' => 'Gecersiz token bicimi.' ], 400 );
        }
        $map = get_option( 'yedekalma_dl_tokens', [] );
        if ( ! is_array( $map ) || empty( $map[ $token ]['rel'] ) ) {
            // Defterde HİÇ yok: 30 günlük saklama penceresi de geçmiş ya da bu jeton bu
            // siteye ait değil. Uydurma yapmıyoruz.
            return new WP_REST_Response( [ 'status' => 'error', 'message' => 'Token defterde yok.' ], 404 );
        }

        $rel = self::ya_safe_rel( (string) $map[ $token ]['rel'] );
        if ( '' === $rel ) {
            return new WP_REST_Response( [ 'status' => 'error', 'message' => 'Kayitli yol gecersiz.' ], 404 );
        }

        // DOSYA GERÇEKTEN DURUYOR MU? Aynı kök çözümü `ep_public_download` ile birebir
        // olmalı (SEC-013: güncel rastgele klasör + varsa 1.x eski sabit adlı klasör).
        $bulundu = '';
        foreach ( self::ya_local_backup_roots() as $kok ) {
            $aday = rtrim( $kok, '/' ) . '/' . $rel;
            $rp   = @realpath( $aday );
            // WP-909 (denetim 2026-08-28): hapis testi AYRAÇSIZDI (`strpos($rp, realpath($kok))`).
            // Kardeş üç yol-hapsi ayraç kullanıyor; ayraçsız biçim `…/yedekler` kökünün
            // yanındaki `…/yedekler-eski` klasörünü de kök İÇİ sayar. `ya_safe_rel()` `..`yı
            // temizlediği için bugün istismar yolu yok — ama tek kaynağın (`ya_under_dir`)
            // DIŞINDA duran her kopya, o gün gelince sessizce yanlış cevap verir.
            if ( false !== $rp && @is_file( $rp ) && self::ya_under_dir( $rp, @realpath( $kok ) ) ) {
                $bulundu = $rp;
                break;
            }
        }
        if ( '' === $bulundu ) {
            // WP-1602: izin yüzünden ÖLÇÜLEMEYEN yol "bulunamadi" (`missing`) DEĞİLDİR. WP-1882: SÜZÜLMEMİŞ adaylarla.
            if ( Yedekalma_Arsiv_Yardimci::dl_olculemedi_mi( self::ya_local_backup_root_adaylari(), $rel ) ) {
                return new WP_REST_Response( [ 'status' => 'error', 'code' => 'olculemedi',
                    'message' => 'Yedek klasoru okunamadi (izin/erisim) — dosyanin varligi olculemedi.' ], 409 );
            }
            return new WP_REST_Response( [
                'status'  => 'error',
                'message' => 'Arsiv sunucuda bulunamadi — gercekten silinmis olabilir.',
            ], 404 );
        }

        // Eski jetonu defterden düşür (tek kullanımlık takas) ve YENİSİNİ üret.
        // WP-3002: özet yeni kayda taşınır (bayatsa `/dl` boyut+mtime ile zaten reddeder).
        $__md5Ek = Yedekalma_Arsiv_Yardimci::md5_tasi( $map[ $token ] );
        unset( $map[ $token ] );
        update_option( 'yedekalma_dl_tokens', self::ya_dl_token_prune( $map ), false );

        return new WP_REST_Response( [
            'status'       => 'success',
            'download_url' => self::ya_dl_token_mint( $rel, $__md5Ek ),
            'size'         => (int) @filesize( $bulundu ),
        ], 200 );
    }

    /** PUBLIC: token'la domain-içi yedeği indir (API token gerekmez; 32-hex token korur). */
    /**
     * TEK BİR domain-içi yedeği siler (panelin "Sil" komutu).
     *
     * NEDEN: Domain-içi depolamada arşiv MÜŞTERİNİN sunucusundadır; panelin oraya erişimi yok.
     * Bu uç olmadan panel yalnız kendi kaydını düşürebiliyordu → müşterinin sunucusunda
     * panelde karşılığı olmayan YETİM arşivler birikiyordu ("sildim ama yer boşalmadı").
     *
     * ═══ KAPSAM GÜVENCESİ (bu ucun TEK işi) ═══
     * Yanlışlıkla başka bir şey silmek KABUL EDİLEMEZ olduğu için hedef dört kez daraltılır:
     *   1) Token 32-hex olmalı (regex) — serbest metin/yol kabul edilmez.
     *   2) Token, EKLENTİNİN KENDİ indirme defterinde (yedekalma_dl_tokens) kayıtlı olmalı →
     *      yalnızca BİZİM yazdığımız arşivler adreslenebilir; sitedeki başka hiçbir dosya
     *      bu defterde olmadığı için hedeflenemez.
     *   3) Defterdeki göreli yol ya_safe_rel'den geçer (üst dizine çıkma/.. yok) ve realpath
     *      ile yedek klasörünün ALTINDA olduğu doğrulanır.
     *   4) is_file şartı — dizin silinmez; joker/desen ile toplu silme YOKTUR.
     * Silinen: yalnız o arşiv dosyası + defterdeki kaydı. Site dosyalarına, diğer yedeklere,
     * veritabanına DOKUNULMAZ.
     *
     * Dosya zaten yoksa bu BAŞARIDIR (missing) — aksi halde panel o kaydı sonsuza dek
     * silemez ve liste temizlenemezdi.
     */
    public static function ep_dl_remove( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'status' => 'error', 'error' => 'forbidden' ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-dl-remove' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }

        $body   = json_decode( (string) $req->get_body(), true );
        $tokens = ( is_array( $body ) && is_array( $body['files'] ?? null ) ) ? $body['files'] : [];
        $map    = get_option( 'yedekalma_dl_tokens', [] );
        if ( ! is_array( $map ) ) { $map = []; }

        // ⚠ TABAN, YAZMA YOLUYLA AYNI KAYNAKTAN GELMEK ZORUNDA (canli olay 2026-08-18).
        // Burada eskiden HAM `wp_upload_dir()` kullaniliyordu; arsivi YAZAN yol ise
        // `ya_uploads_basedir()` (dogrulanmis taban) kullaniyor. Tasinmis sitelerde
        // `wp_upload_dir()` ESKI sunucunun mutlak yolunu dondurur ve o yol burada YOKTUR →
        // arsiv dogru klasore yazilir, silinmek istendiginde YANLIS klasorde aranir ve
        // "bulunamadi" denir. Iki yol ayni tabani okumak ZORUNDADIR.
        // SEC-013 (2026-08-20): tek kök yerine OKUMA KÖKLERİ. Eski 'yedekalma-backups'
        // klasörü taşınamadıysa yazma yeni (rastgele) klasöre kayar — o kurulumda ESKİ
        // klasördeki arşivler hâlâ silinebilmeli, yoksa panel kaydı düşse de dosya
        // sunucuda öksüz kalırdı.
        $roots = self::ya_local_backup_roots();
        if ( ! $roots ) {
            return new WP_REST_Response( [ 'status' => 'error', 'error' => 'no_backup_dir' ], 200 );
        }

        $deleted = 0; $missing = 0; $failed = []; $changed = false;
        foreach ( array_slice( $tokens, 0, 100 ) as $t ) {
            if ( ! is_string( $t ) || ! preg_match( '/^[a-f0-9]{32}$/', $t ) ) { $failed[] = (string) $t; continue; }
            // ══ CORE-622 (denetim 2026-08-29): "DEFTERDE YOK" ≠ "DOSYA YOK" ═══════════
            // Burası eskiden `$missing++` sayıyordu ve panel (`StorageManager`)
            // `deleted + missing >= 1` durumunu BAŞARI kabul edip yedek kaydını
            // DÜŞÜRÜYORDU. Ama defterde bir kaydın olmaması, arşivin diskte olmadığı
            // anlamına GELMEZ: defterin 500 kayıtlık tavanı süresi dolmuş kayıtları
            // (aşağıda) düşürebiliyor ve o arşiv müşterinin diskinde DURMAYA devam ediyor.
            // Sonuç: `deleteWithRemote`'un değişmezi — *"dosya GERÇEKTEN silinmeden DB
            // satırını KALDIRMA"* — deliniyor, budayıcı üstüne "MB açıldı" yazıyor ve
            // müşteri diski dolmaya devam ediyor.
            //
            // Doğru davranış FAIL-CLOSED: adresleyemediğimiz bir jetonu "silindi" saymak
            // yerine `failed`'a yazarız → panel kaydı KORUR ve yeniden dener. Bu, aynı
            // metodun yanıt bloğunda ZATEN yazılı olan kuralın kendisidir
            // ("bir dosya bile silinemediyse 'error' → panel kaydı KORUR").
            //
            // ⚠ ALTTAKİ `$missing++` (dosya diskte BULUNAMADI) DOĞRUDUR ve öyle kalmalı:
            //   orada amaç gerçekleşmiştir (arşiv yok). Ayrım "ölçemedim" ile
            //   "ölçtüm, yok" arasındadır.
            if ( empty( $map[ $t ]['rel'] ) ) { $failed[] = $t; continue; }   // defterde yok → ADRESLENEMEDİ (silindi DEĞİL)
            $rel = self::ya_safe_rel( (string) $map[ $t ]['rel'] );
            if ( $rel === '' ) { $failed[] = $t; continue; }
            $cr = false;
            foreach ( $roots as $baseReal ) {
                $c = @realpath( $baseReal . '/' . $rel );
                // Kapsam güvencesi (3) aynen korunur: aday, KÖKÜN ALTINDA ve DOSYA olmalı.
                if ( $c !== false && strpos( $c, $baseReal . DIRECTORY_SEPARATOR ) === 0 && is_file( $c ) ) {
                    $cr = $c; break;
                }
            }
            if ( $cr === false ) {
                unset( $map[ $t ] ); $changed = true; $missing++; continue;   // dosya yok → amaç gerçekleşti
            }
            if ( @unlink( $cr ) ) { unset( $map[ $t ] ); $changed = true; $deleted++; }
            else { $failed[] = $t; }
        }
        if ( $changed ) { update_option( 'yedekalma_dl_tokens', $map, false ); }

        return new WP_REST_Response( [
            // FAIL-CLOSED: bir dosya bile silinemediyse 'error' → panel kaydı KORUR ve
            // yeniden dener (yetim dosya + yanlış muhasebe olmaz).
            'status'  => empty( $failed ) ? 'success' : 'error',
            'deleted' => $deleted,
            'missing' => $missing,
            'failed'  => array_slice( $failed, 0, 20 ),
            'version' => defined( 'YEDEKALMA_VERSION' ) ? YEDEKALMA_VERSION : '',
        ], 200 );
    }

    /**
     * Yerel yedek arşivlerinin OKUMA kökleri (realpath'li, benzersiz, sırayla denenir).
     *
     * SEC-013 (2026-08-20): yazma klasörü artık, eski 'yedekalma-backups' klasörü
     * TAŞINAMAYAN kurulumlarda bile tahmin edilemez rastgele bir ada kayabiliyor
     * (bkz. yedekalma_local_backup_dirname). O anda diskte İKİ klasör bulunur: yeni
     * yazımların gittiği rastgele klasör ve eski arşivlerin durduğu sabit adlı klasör.
     * Okuma yolları (indirme/silme) ikisini de taramazsa eski yedekler paneldeki kaydı
     * dururken erişilemez olurdu — denetimin uyardığı veri kaybı yolu tam olarak budur.
     *
     * Sıra ÖNEMLİ: önce güncel (yazma) klasör; eski klasör yalnız orada bulunmayan için.
     * Taban DAİMA ya_uploads_basedir()'den gelir (taşınmış site tuzağı — bkz. yukarıdaki not).
     *
     * ⚠ WP-904 (denetim 2026-08-25) — YAZMA TEK KOK, OKUMA/OLCME TUM KOKLER:
     * `ya_backups_dir()` YAZMA icin dogrudur (yeni arsivler tek klasore gider). Ama bir
     * yolu OKUYAN ya da OLCEN her kod BURAYA gelmeli. Yonetim ekranindaki uc olcum noktasi
     * (Pro etki tahmini, haric-tut gezgini, klasor boyutu) yalniz guncel klasoru taniyordu:
     * 1.x'ten kalan `yedekalma-backups` klasoru gezginde GB'larca boyutla normal bir klasor
     * gibi listeleniyor ve "haric tut" dugmesi cikiyordu — oysa arsiv onu ZATEN disliyor.
     * Yalanci rozet sinifi: kullanici yedeginin icerigini YANLIS biliyor.
     *
     * Bu yuzden `public`: olcen ile ureten ayni kaynaktan beslenmek ZORUNDA.
     *
     * @return string[] Mutlak, realpath'li dizinler. Boş dizi = hiçbir kök yok.
     */
    public static function ya_local_backup_roots() {
        $roots = [];
        foreach ( self::ya_local_backup_root_adaylari() as $aday ) {
            $rp = @realpath( $aday );
            if ( $rp !== false && @is_dir( $rp ) && ! in_array( $rp, $roots, true ) ) { $roots[] = $rp; }
        }
        return $roots;
    }

    /** WP-1882: SÜZÜLMEMİŞ aday kökler — yalnız yokluk kararı için (gerekçe: Arsiv_Yardimci::yedek_kok_adaylari). */
    public static function ya_local_backup_root_adaylari() {
        list( $uploadsBase ) = self::ya_uploads_basedir();
        return Yedekalma_Arsiv_Yardimci::yedek_kok_adaylari( $uploadsBase );
    }

    /**
     * BİLEŞİK BİRİNCİL ANAHTARIN SÜTUNLARI — SIRA GARANTİSİ İÇİN (WP-851).
     *
     * ══ NE YANLIŞTI ═══════════════════════════════════════════════════════════════════
     * Parçalı DB dökümü `$pk`yi *tek sütunlu* PK varsayıyordu:
     *     $pk = ( count($keys) === 1 ) ? $keys[0]['Column_name'] : null;
     * BİLEŞİK PK'li tablo (2+ sütun) bu yüzden `null` dalına düşüyor ve
     *     SELECT * FROM t LIMIT <offset>, <batch>
     * ile sayfalanıyordu — **ORDER BY OLMADAN**. MySQL bu durumda hiçbir sıra garantisi
     * VERMEZ. Parçalar arasında dakikalar geçtiği ve her parça AYRI bir istek olduğu için
     * sunucu iki çağrıda farklı sıra döndürebilir; sonuç satırların ATLANMASI ya da
     * MÜKERRER yazılmasıdır. Döküm yine `completed` damgalanır — kayıp yalnız geri
     * yükleme günü görülür.
     *
     * ⚠ BU TEORİK DEĞİL: WordPress ÇEKİRDEĞİNDE bileşik PK'li tablo var —
     *   `wp_term_relationships` PRIMARY KEY (`object_id`,`term_taxonomy_id`). Yani her
     *   WordPress sitesi bu yoldan geçiyor.
     *
     * Düzeltme: bileşik PK'de de DETERMİNİST sıra kurulur (`ORDER BY` tüm PK sütunları,
     * `Seq_in_index` sırasına göre). Sıra indeksli olduğu için maliyeti düşüktür.
     *
     * @param array<int,array<string,mixed>>|mixed $keys `SHOW KEYS … Key_name='PRIMARY'` çıktısı
     * @return array<int,string> PK sütun adları (indeks sırasında); PK yoksa boş dizi
     */
    private static function ya_pk_sutunlari( $keys ) {
        if ( ! is_array( $keys ) || ! $keys ) { return []; }
        $sirali = $keys;
        usort( $sirali, static function ( $a, $b ) {
            return (int) ( isset( $a['Seq_in_index'] ) ? $a['Seq_in_index'] : 0 )
                 - (int) ( isset( $b['Seq_in_index'] ) ? $b['Seq_in_index'] : 0 );
        } );
        $out = [];
        foreach ( $sirali as $k ) {
            if ( ! empty( $k['Column_name'] ) ) { $out[] = (string) $k['Column_name']; }
        }
        return $out;
    }

    /** `ORDER BY` yan tümcesi — PK sütunlarından; sütun yoksa BOŞ dize (sıra kurulamaz). */
    private static function ya_pk_order_by( array $sutunlar ) {
        if ( ! $sutunlar ) { return ''; }
        $q = [];
        foreach ( $sutunlar as $c ) { $q[] = '`' . str_replace( '`', '``', $c ) . '` ASC'; }
        return ' ORDER BY ' . implode( ', ', $q );
    }

    public static function ep_public_download( $req ) {
        $token = (string) $req->get_param( 'token' );
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) { status_header( 400 ); exit( 'Gecersiz istek' ); }

        // ══ SEC-267 (denetim 2026-09-25): KOVA ARTIK *VAR OLAN* BİR JETON İÇİN YAKILIYOR ══
        // WP-004 hız sınırını buraya, jetonun VARLIĞI sorulmadan ÖNCE koymuştu ve kova
        // SİTE GENELİNDE TEKTİ (`yedekalma_rate_dl`). Uç kimliksiz olduğu için site adresini
        // bilen herkes `?token=<herhangi 32 hex>` ile dakikada 30 istek atıp ortak kovayı
        // doldurabiliyor, böylece MEŞRU indirmeleri ve panelin o siteye yaptığı her
        // çekme/yoklamayı 60 dakika 429'a düşürebiliyordu; üstelik her istek bir
        // `update_option` yazıyordu (kimliksiz DB yazma primitifi).
        // İki düzeltme birlikte çalışır: (1) kova JETON ÖZETİ başına anahtarlanır
        // (`dl_rate_ok($token)`), (2) sayaç ancak jeton deftere GERÇEKTEN kayıtlıysa
        // tüketilir. Modül ikizindeki (`client_agent/download.php`) sıranın aynısı.
        // ⚠ Sıra önemlidir: 404 dalı HİÇBİR ŞEY yazmaz ve hiçbir kovayı yakmaz.
        $map = get_option( 'yedekalma_dl_tokens', [] );
        if ( ! is_array( $map ) || empty( $map[ $token ]['rel'] ) ) { status_header( 404 ); exit( 'Baglanti bulunamadi' ); }

        // WP-004 (2026-09-19): kimliksiz `/dl` hiz siniri — gerekce `Rest_Guard::dl_rate_ok()`.
        if ( class_exists( 'Yedekalma_Rest_Guard' ) && ! Yedekalma_Rest_Guard::dl_rate_ok( $token ) ) {
            status_header( 429 ); header( 'Retry-After: 60' ); exit( 'Cok fazla istek.' );
        }

        // ── TOKEN ÖMRÜ (denetim 2026-08-13, SEC-04) ─────────────────────────────────
        // Bu bir "capability URL"dir: kimlik doğrulamasız, tam site + veritabanı arşivini
        // verir. Token üretilirken 'created' YAZILIYOR ama HİÇ OKUNMUYORDU — yani TTL,
        // tek-kullanım ve iptal yoktu. Defter yalnız 500 kayıtta budandığı için tipik
        // kullanımda token ÖMÜR BOYU geçerli kalıyordu. URL panele iletiliyor, DB'de
        // saklanıyor, log/Referer'a düşebiliyor: tek bir sızıntı KALICI veri erişimine
        // dönüşüyordu. Artık 72 saat sonra geçersiz ve kayıt defterden düşürülüyor.
        $created = isset( $map[ $token ]['created'] ) ? (int) $map[ $token ]['created'] : 0;
        $ttl     = self::DL_TOKEN_TTL;
        if ( $created <= 0 || ( time() - $created ) > $ttl ) {
            // ══ BKP-505 (gözden geçirme 2026-08-25): KAYIT ARTIK SİLİNMİYOR ══════════════
            // Burada `unset( $map[ $token ] )` vardı ve TTL'in kendisi kadar zararlıydı:
            // eşleme yok olunca `dl-renew` eski jetonu HİÇBİR dosyaya çözemez, yani
            // "tazeleme" ancak jeton HÂLÂ GEÇERLİYKEN — yani gerekmediği anda — çalışırdı.
            //
            // CANLI ÖLÇÜM (2026-08-25): dört `agent_link` domaininde 72 saatten eski
            // yedeklerin TAMAMI panelde `missing` görünüyordu — arşivler müşterinin
            // sunucusunda DURURKEN. Kesme noktası boyuttan ve hosting'den bağımsız olarak
            // tam 72 saatti (49 MB'lık site de 1283 MB'lık site de aynı).
            //
            // Kayıt artık KORUNUYOR, yalnızca ölü işaretleniyor. GÜVENLİK DEĞİŞMİYOR:
            // bu dal hâlâ 410 döner ve indirme VERİLMEZ. Eşlemeyi tutmak yalnızca
            // KİMLİK DOĞRULAMALI `dl-renew`in dosyayı bulabilmesi içindir.
            $map[ $token ]['expired'] = 1;
            update_option( 'yedekalma_dl_tokens', self::ya_dl_token_prune( $map ), false );
            status_header( 410 );
            exit( 'Bu indirme baglantisinin suresi doldu. Panelden yeni bir baglanti olusturun.' );
        }

        $rel = self::ya_safe_rel( (string) $map[ $token ]['rel'] );
        // ⚠ YAZMA ILE OKUMA AYNI TABANI KULLANMALI — CANLI OLAY (2026-08-18,
        // www.dorukestetik.com.tr): arsiv 3,5 dakikada paketlenip DOGRU klasore yaziliyor,
        // token deftere giriyor, panel indirme adresini soruyor ve bu satir yuzunden
        // `410 Gone / "Bu yedek dosyasi artik bulunmuyor."` donuyordu. Dosya YERINDEYDI.
        // Sebep: `ya_local_link_store()` tabani `ya_uploads_basedir()` ile DOGRULAYARAK
        // seciyor (tasinmis sitelerde `wp_upload_dir()` eski hostun yolunu dondurur), ama
        // burasi HAM `wp_upload_dir()` okuyordu. Yani 1089d53d'deki duzeltme YAZMA yoluna
        // uygulanmis, OKUMA ve SILME ikizlerine tasinmamisti.
        // KURAL: bu dosyada yedek klasorunun tabani DAIMA ya_uploads_basedir()'den alinir.
        // SEC-013 (2026-08-20): iki kök denenir — güncel (rastgele) klasör ve varsa 1.x eski
        // sabit adlı klasör. Taşıma başarısız olan kurulumlarda yazma yeni klasöre kayar;
        // ESKİ klasördeki arşivlerin indirme linkleri yine çalışmalı (öksüz yedek yok).
        $real = false;
        if ( $rel !== '' ) {
            foreach ( self::ya_local_backup_roots() as $baseDir ) {
                $c = @realpath( $baseDir . '/' . $rel );
                if ( $c !== false
                     && strpos( str_replace( '\\', '/', $c ), str_replace( '\\', '/', $baseDir ) . '/' ) === 0
                     && is_file( $c ) ) {
                    $real = $c; break;
                }
            }
        }
        if ( $real === false ) {
            // WP-1602: "yok" (410) ≠ "ölçemedim" (409 `olculemedi`, `unknown`) — AGT-580. WP-1882: SÜZÜLMEMİŞ adaylarla.
            if ( Yedekalma_Arsiv_Yardimci::dl_olculemedi_mi( self::ya_local_backup_root_adaylari(), $rel ) ) {
                status_header( 409 );
                header( 'Content-Type: application/json; charset=utf-8' );
                header( 'Cache-Control: no-store, private' );
                header( 'X-Content-Type-Options: nosniff' );
                exit( wp_json_encode( [ 'code' => 'olculemedi', 'message' => 'Yedek klasoru okunamadi (izin/erisim) — dosyanin varligi olculemedi.' ] ) );
            }
            status_header( 410 ); exit( 'Bu yedek dosyasi artik bulunmuyor.' );
        }
        while ( ob_get_level() ) { ob_end_clean(); }
        nocache_headers();
        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . basename( $real ) . '"' );
        header( 'X-Content-Type-Options: nosniff' );
        // ── VER-001 / BKP-303(c): BAGIMSIZ ICERIK KANITI (`X-YA-Content-MD5`) ──────────
        // Panelin `agent_link` butunluk olcumu boyuta dayaniyordu (tautoloji); bu baslik
        // bagimsiz kaynagi getirir. ⚠ Baslik DOSYANIN TAMAMININ ozetidir — 206 yanitinda
        // da (modul ikizi gibi) oyledir; panel onu parcanin degil dosyanin ozeti okur.
        //
        // ══ WP-3002 (denetim 2026-09-30): OZET ARTIK ISTEK ANINDA HESAPLANMIYOR ════════════
        // Eski hal tam dosya ozetini BASLIKLARDAN ONCE, 2 GiB altindaki her istekte calistiriyordu
        // ve Range'i yok sayiyordu. Panelin varlik yoklamasi (`Range: 0-65535`, 15 sn) soguk
        // 1,6-1,8 GB arsivde tek bayt goremeden `HTTP 0` ile dusuyor, `error` satirlari 30
        // dakikada bir yeniden yoklandigi icin musterinin hostinginde KALICI tam-dosya okuma
        // dongusu kuruluyordu (olculdu: bir sitede ~6,6 GB / 30 dk). Modul ikizi bunu VER-108
        // ile kapatmisti; tekil duzeltme, sinifsal hata.
        // Simdi: (1) ozet URETIMDE hesaplanan degerdir ve jeton defterinden okunur (sifir G/C);
        // (2) Range onurlandirilir (64 KB istenene 64 KB); (3) ozeti olmayan ESKI arsivde
        // ARALIK istegi en fazla TEMBEL_MD5_TAVANI kadar bir kez okur, tam indirme ise ozeti
        // akitirken AYNI gecisle hesaplayip deftere yazar. Hicbir yol "md5 yok" ile
        // "md5 tutmadi"yi karistirmaz: ozet yoksa baslik GONDERILMEZ, panel boyuta duser.
        $ya_boy   = (int) filesize( $real );
        $ya_kayit = $map[ $token ];
        $ya_md5   = Yedekalma_Arsiv_Yardimci::md5_kayitli( $ya_kayit, $real );
        $ya_aralik = Yedekalma_Arsiv_Yardimci::aralik_coz( isset( $_SERVER['HTTP_RANGE'] ) ? wp_unslash( $_SERVER['HTTP_RANGE'] ) : '', $ya_boy ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- regex ile cozulur
        if ( '' === $ya_md5 && null !== $ya_aralik && $ya_boy > 0 && $ya_boy <= Yedekalma_Arsiv_Yardimci::TEMBEL_MD5_TAVANI ) {
            $ya_hesap = @md5_file( $real );
            if ( is_string( $ya_hesap ) && 32 === strlen( $ya_hesap ) ) {
                $ya_md5 = $ya_hesap;
                Yedekalma_Arsiv_Yardimci::md5_deftere_yaz( $token, $real, $ya_md5 );
            }
        }
        if ( '' !== $ya_md5 && $ya_boy <= Yedekalma_Arsiv_Yardimci::MD5_TAVANI ) { header( 'X-YA-Content-MD5: ' . $ya_md5 ); }
        header( 'Accept-Ranges: bytes' );
        if ( false === $ya_aralik ) {
            // Karsilanamaz aralik: `Content-Range: bytes */boyut` ZORUNLU; govde 0 bayt
            // (AGT-293 dersi: tam boyutlu Content-Length istemciye ag hatasi gibi gorunur).
            status_header( 416 );
            header( 'Content-Range: bytes */' . $ya_boy );
            header( 'Content-Length: 0' );
            exit;
        }
        if ( is_array( $ya_aralik ) ) {
            status_header( 206 );
            header( 'Content-Range: bytes ' . $ya_aralik[0] . '-' . $ya_aralik[1] . '/' . $ya_boy );
            header( 'Content-Length: ' . ( $ya_aralik[1] - $ya_aralik[0] + 1 ) );
        } else {
            header( 'Content-Length: ' . $ya_boy );
        }
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) { exit; } // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $ya_tam = ( null === $ya_aralik );
        $ya_yeni = Yedekalma_Arsiv_Yardimci::akit( $real, $ya_tam ? 0 : $ya_aralik[0], $ya_tam ? $ya_boy - 1 : $ya_aralik[1],
            $ya_tam && '' === $ya_md5 && $ya_boy > 0 && $ya_boy <= Yedekalma_Arsiv_Yardimci::MD5_TAVANI );
        if ( '' !== $ya_yeni ) { Yedekalma_Arsiv_Yardimci::md5_deftere_yaz( $token, $real, $ya_yeni ); }
        exit;
    }

    /**
     * DOĞRUDAN YEDEK (push): yedeği WP sunucusunda paketler ve yedekalma'nın
     * upload-ticket / upload-complete uçlarını kullanarak DOĞRUDAN hedefe yükler.
     * Dosya yedekalma sunucusuna HİÇ uğramaz. Agent ile AYNI zip yapısı (restore uyumu):
     * dosyalar kökte (ABSPATH'e göreli) + database_backup.sql kökte.
     * Herhangi bir aşamada başarısızlık → { ok:false } döner; yedekalma.com pull'a düşer.
     */
    public static function ep_direct_backup( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'forbidden' ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-direct-backup' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }

        // ── WP-201 (denetim 2026-09-02): GÖVDE VE `$isChunk` ARTIK SINIRDAN ÖNCE ────────
        // Bu iki satır eskiden hız sınırının ALTINDAYDI; sonuç, parçalı bir yedeğin HER
        // parça isteğinin aynı saatlik kovadan jeton yakmasıydı (aşağıdaki gerekçeye bakın).
        $body = json_decode( (string) $req->get_body(), true );
        $isChunk = ! empty( $req->get_param( 'chunk' ) ) || ( is_array( $body ) && ! empty( $body['chunk'] ) );

        // SEC-907 kovası. WP-201 (2026-09-02): PARÇALI YEDEK MUAF — modül ikizindeki
        // (`run.php` `ya_rate_limit_check()`) kural buraya taşınmamıştı; her parça aynı
        // kovadan jeton yakıyor ve yedeği KENDİ savunmamız öldürüyordu. Kimlik zaten doğrulandı.
        if ( ! $isChunk && ! Yedekalma_Rest_Guard::rate_ok( 'backup', 60, 600, false ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'rate_limited',
                'hint' => 'Cok fazla yedek tetigi. Bir dakika bekleyin.' ], 429 );
        }
        if ( ! class_exists( 'ZipArchive' ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'no_ziparchive' ], 200 );
        if ( ! function_exists( 'curl_init' ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'no_curl' ], 200 );

        // ── PANEL GÜDÜMLÜ MOD (pd=1): SİTENİN PANELE BAĞLANMASI GEREKMEZ ──
        // Eklenti normalde yükleme iznini (upload-ticket) ve kaydı (upload-complete) PANELE
        // KENDİSİ bağlanarak yapar. Paylaşımlı hostinglerin bir kısmı giden 443'ü kısıtlar;
        // o sunucuda yedek PAKETLENİR ama gönderilemez ve eklenti yanlış teşhis koyar
        // ("depolama hedefi desteklenmiyor"). Panel→site yönü çalıştığı için bu iki adımı
        // ZATEN AÇIK OLAN parça isteğinin içinde görüşüyoruz (client_agent ile AYNI protokol).
        // Depolama hedefine (Drive/S3/FTP) yükleme yine siteden yapılır — o bağlantı şart.
        self::$ya_pd        = ( is_array( $body ) && ! empty( $body['pd'] ) );
        self::$ya_pd_ticket = ( is_array( $body ) && is_array( $body['ticket'] ?? null ) ) ? $body['ticket'] : null;
        self::$ya_pd_extras = ( is_array( $body ) && is_array( $body['extra_tickets'] ?? null ) ) ? $body['extra_tickets'] : [];
        self::$ya_pd_ack    = ( is_array( $body ) && ! empty( $body['complete_ack'] ) ) ? ( empty( $body['complete_accepted'] ) ? 1 : 2 ) : 0;   // WP-456: 2 = panel ok=false gövdeyi kabul etti
        if ( $isChunk ) {
            try {
                $out = self::ya_chunk_run_plugin( $req );
                return new WP_REST_Response( $out, 200 );
            } catch ( \Throwable $e ) {
                return new WP_REST_Response( [ 'status' => 'error', 'message' => $e->getMessage() ], 200 );
            }
        }
        if ( $__encRed = Yedekalma_Arsiv_Yardimci::enc_kapi_govdesi( $body ) ) { return new WP_REST_Response( $__encRed, 422 ); }   // 1.67.0 ENC-001

        // ── TEK ÇALIŞMA KİLİDİ (KRİTİK) ──
        // Bu uç, panel tetiğinde TAM bir yedek başlatır ve iş bitene kadar sürer. Panelin
        // tetiği "ateşle-unut"tur (20 sn'de zaman aşımı) ama PHP arka planda çalışmaya devam
        // eder. Panel yedeğin bittiğini göremediği için kaçan-yedek dalı domaini ~11 dakikada
        // bir yeniden dürtüyordu ve her dürtüş SIFIRDAN YENİ BİR TAM YEDEK başlatıyordu.
        //
        // Canlıda ölçüldü (www.drtugrulturker.com, 6 Ağustos, 70.321 dosya / 6,5 GB):
        // 18:00'den 19:06'ya kadar yedi tetik gitti; en az İKİSİ sonuna kadar koştu ve
        // 6,5 GB'lık arşiv İKİ KEZ üretilip hedefe yüklendi (19:16 ve 19:49). Aynı sitede
        // paralel koşan yedekler birbirini yavaşlattığı için "yedek 1 saati geçiyor"
        // şikâyetinin asıl sebebi buydu — tek bir yedeğin maliyeti değil.
        //
        // flock ADVISORY'dir ve süreç ölünce KENDİLİĞİNDEN serbest kalır → bayat kilit riski
        // yok. Kilit alınamıyorsa 409 + busy döner; panel bunu hata değil "zaten çalışıyor"
        // sayar (modül tarafında aynı sözleşme). temp yazılamıyorsa kilitsiz devam edilir
        // (fail-open): kilit bir korumadır, yedeği ENGELLEMESİNE izin verilmez.
        // WP-902: kilidi ALMA kurali artik tek yerde (ya_try_run_lock). Bu blok elde
        // yazilmis DORT kopyadan biriydi ve WP-Cron yollari kopyayi hic almamisti.
        // WP-004 (denetim 2026-10-12): parcali yedekte dilimler arasi flock BOSTUR — tek kanit
        // durum transient'i. Kilitten ONCE sorulur; ayni sozlesme (409 busy).
        if ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) && Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu() ) {
            return new WP_REST_Response( [
                'status'  => 'busy',
                'ok'      => false,
                'message' => 'Bu sitede parçalı bir yedekleme sürüyor — bu çağrı atlandı.',
            ], 409 );
        }
        $__kilit = function_exists( 'ya_try_run_lock' ) ? ya_try_run_lock() : null;
        self::$ya_run_lock = is_resource( $__kilit ) ? $__kilit : null;
        if ( false === $__kilit ) {
            return new WP_REST_Response( [
                'status'  => 'busy',
                'ok'      => false,
                'message' => 'Bu sitede zaten bir yedekleme çalışıyor — bu çağrı atlandı.',
            ], 409 );
        }

        self::ya_raise_limits( '2048M' );

        // ── TANILAMA: catch(\Throwable) ile yakalanamayan FATAL'leri (OOM, max_execution,
        // E_ERROR) yakala. Adımı PHP error_log'una (yalnızca WP_DEBUG açıkken) yazar ve her
        // durumda 200 JSON olarak döndürür ki çağıran taraf bare-500 yerine sebebi görsün.
        // (Dosyaya log YAZMAZ — wp-content/uploads'a kalıcı/erişilebilir dosya bırakmamak için.)
        $GLOBALS['ya_db_step'] = 'init';
        $logStep = function ( $s ) {
            $GLOBALS['ya_db_step'] = $s;
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[Yedekalma] direct-backup STEP=' . $s . ' peak=' . size_format( memory_get_peak_usage( true ) ) );
            }
        };
        register_shutdown_function( function () {
            $e = error_get_last();
            if ( $e && in_array( $e['type'], [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ], true ) ) {
                $step = isset( $GLOBALS['ya_db_step'] ) ? $GLOBALS['ya_db_step'] : '?';
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "[Yedekalma] direct-backup FATAL step={$step} type={$e['type']} msg={$e['message']} @ {$e['file']}:{$e['line']}" );
                }
                if ( ! headers_sent() ) {
                    status_header( 200 );
                    header( 'Content-Type: application/json; charset=utf-8' );
                    echo wp_json_encode( [ 'ok' => false, 'error' => 'fatal', 'step' => $step, 'detail' => $e['message'], 'file' => basename( (string) $e['file'] ), 'line' => $e['line'] ] );
                }
            }
        } );
        $logStep( 'auth_ok' );

        $token = ( new Yedekalma_Auth() )->get_token();
        if ( empty( $token ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'no_token' ], 200 );

        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde

        $domain = (string) $req->get_param( 'domain' );
        if ( $domain === '' ) { $domain = (string) wp_parse_url( site_url(), PHP_URL_HOST ); }
        $type = (string) $req->get_param( 'type' );
        if ( ! in_array( $type, [ 'daily', 'weekly', 'monthly', 'manual' ], true ) ) { $type = 'manual'; }
        // Bileşen: all = Tam (dosya+DB), files = yalnız Dosya, db = yalnız SQL/veritabanı.
        //
        // ══ WP-603 (denetim 2026-08-29): SESSİZ DÜŞÜRME YERİNE FAIL-CLOSED ═══════════════
        // KARAR (açık): PARÇASIZ (doğrudan) dal e-postayı TOPLAMAZ. `ya_build_full_zip()`
        // yalnız dosya + DB + artımlı işaretçi yazar; IMAP fazı SADECE parçalı kolda vardır.
        // Eski kod `component=email` isteğini beyaz listede bulamayınca SESSİZCE `'all'`a
        // düşürüyordu → kullanıcı "yalnız e-posta" yedeği istiyor, panel dosya+DB arşivi alıp
        // `completed` damgalıyor ve İSTENEN VERİ HİÇ YEDEKLENMİYOR. Mail bileşeni
        // faturalanabilir olduğu için bu, ödenmiş bir kapsamın sessizce boşa çıkmasıdır.
        //
        // Deponun kayıtlı "mod sözlüğü" kuralı bunu zaten yasaklıyor: BİLİNMEYEN/desteklenmeyen
        // mod SESSİZCE başka bir moda çevrilmez — açık hata döner. Bugün bu dal ölü
        // (`BackupService` `chunk => 1`'i koşulsuz gönderiyor); kural, dal bir gün geri
        // düşüşle canlandığında SESSİZ kaybı önlemek için burada duruyor.
        //
        // ⚠ `component=all` de bu dalda e-posta İÇERMEZ; bu, aşağıdaki `ya_build_full_zip()`
        // sözleşmesinin BEYAN EDİLMİŞ sınırıdır ve gövdeye `mail_skipped` ile bildirilir
        // (bkz. aynı ID, `ya_build_complete_payload()` çağrısından önce).
        $component = (string) $req->get_param( 'component' );
        if ( $component === 'email' ) {
            return new WP_REST_Response( [
                'ok'     => false,
                'error'  => 'component_unsupported',
                'detail' => 'Bu kurulum e-posta yedeğini yalnızca PARÇALI (chunk) akışta üretebilir; '
                          . 'doğrudan yedek dalı dosya ve veritabanı ile sınırlıdır. İstek SESSİZCE '
                          . '"tam yedek"e düşürülmedi — hiçbir şey yedeklenmedi.',
            ], 200 );
        }
        if ( ! in_array( $component, [ 'all', 'files', 'db' ], true ) ) { $component = 'all'; }
        // WP-603: `all` bu dalda e-postayı KAPSAMAZ. Hesap tanımlıysa eksikliği BEYAN ET —
        // sessiz kalırsa panel "tam yedek" sanır (gerekçe `$ya_mail_skipped` docblock'unda).
        self::$ya_mail_skipped = [];
        if ( $component === 'all' ) {
            foreach ( (array) self::ya_email_accounts_raw() as $__acc ) {
                $__u = is_array( $__acc ) && isset( $__acc['user'] ) ? (string) $__acc['user'] : '';
                $__h = is_array( $__acc ) && isset( $__acc['host'] ) ? (string) $__acc['host'] : '';
                if ( $__u === '' && $__h === '' ) { continue; }
                self::$ya_mail_skipped[] = [
                    'account' => $__u . ( $__h !== '' ? '@' . $__h : '' ),
                    'error'   => 'direct_branch_no_email',
                ];
                if ( count( self::$ya_mail_skipped ) >= 50 ) { break; }
            }
        }

        // Artımlı (diferansiyel) DOSYA yedeği — yalnızca dosya içeren yedekte + istek geldiğinde.
        // Backend ref-manifest'i (son TAM yedeğin dosya listesi) döner; yalnızca değişen/yeni paketlenir.
        $wantInc = ( (int) $req->get_param( 'incremental' ) === 1 ) && ( $component === 'all' || $component === 'files' );
        // BKP-514: rejim bayrağı bilete/tamamlamaya taşınır (klasör kararı buna bağlı).
        self::$ya_inc_enabled = $wantInc ? 1 : 0;
        $refFiles = [];
        if ( $wantInc ) {
            $rf = self::ya_api( $base . '/api/agent/ref-manifest', 'POST', $token, [ 'domain' => $domain ] );
            $rd = ( is_array( $rf['body'] ) && isset( $rf['body']['data'] ) && is_array( $rf['body']['data'] ) ) ? $rf['body']['data'] : [];
            if ( (int) ( isset( $rd['parent_backup_id'] ) ? $rd['parent_backup_id'] : 0 ) > 0 ) {
                self::$ya_inc_parent = (int) $rd['parent_backup_id'];
                self::$ya_is_incremental = 1;
                $refFiles = ( isset( $rd['files'] ) && is_array( $rd['files'] ) ) ? $rd['files'] : [];
            }
            // parent=0 → baseline yok → tam dosya yedeği alınır
        }

        $sqlTmp = self::ya_tempfile( 'yedekalma_db_', '.sql.gz' );
        $zipTmp = self::ya_tempfile( 'yedekalma_full_' );
        if ( $__th = Yedekalma_Arsiv_Yardimci::gecici_yol_hatasi( [ $sqlTmp, $zipTmp ], self::$ya_tempfile_hata ) ) {   // WP-103: korumasız dizine ham döküm YAZILMAZ
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'temp_failed', 'detail' => $__th ], 200 );
        }
        $__xtmp = [];   // RST-206 gecici dosyalar
        $cleanup = function () use ( $sqlTmp, $zipTmp, &$__xtmp ) {
            @unlink( $sqlTmp ); @unlink( $zipTmp ); @unlink( $zipTmp . '.ya-s3mp' );   // WP-453
            foreach ( (array) $__xtmp as $__f ) { @unlink( $__f ); }
        };

        try {
            $__extraDbs = [];
            if ( $component === 'all' || $component === 'db' ) {
                $logStep( 'db_dump' );
                self::ya_dump_db_file( $sqlTmp );
                // RST-205: dökülen DB'yi kaydet (envanter yalnız GERÇEKTEN dökülenleri bildirir).
                if ( defined( 'DB_NAME' ) && (string) DB_NAME !== '' ) { self::$ya_dumped_dbs[] = (string) DB_NAME; }
                $__extraDbs = Yedekalma_Db_Extra::dump( self::$ya_db_skipped );
                foreach ( $__extraDbs as $__x ) { if ( ! empty( $__x['path'] ) ) { $__xtmp[] = $__x['path']; } }
            }
            $logStep( 'build_zip' );
            self::ya_build_full_zip( $zipTmp, $sqlTmp, $component, $refFiles, $__extraDbs );
            $logStep( 'zip_done' );
        } catch ( \Throwable $e ) {
            $cleanup();
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[Yedekalma] direct-backup THROWABLE step=' . $GLOBALS['ya_db_step'] . ' msg=' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
            }
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'build_failed', 'detail' => $e->getMessage(), 'step' => $GLOBALS['ya_db_step'] ], 200 );
        }

        clearstatcache();
        $size = (int) @filesize( $zipTmp );
        if ( $size < 100 ) { $cleanup(); return new WP_REST_Response( [ 'ok' => false, 'error' => 'empty_zip' ], 200 ); }

        // ── BYOK: parola geldiyse arşivi YERİNDE AES-256 ile şifrele + self-verify ──
        // Şifreleme MÜŞTERİ sunucusunda olur; çözülemez (kurtarılamaz) arşif asla yüklenmez.
        // BYOK parolası YALNIZCA bu sitede saklanır (Yedekalma sunucusundan ALINMAZ) → client-side.
        $encPass = ( new Yedekalma_Auth() )->get_passphrase();
        if ( $encPass !== '' ) {
            $logStep( 'encrypt' );
            if ( ! self::ya_enc_inplace_verified( $zipTmp, $encPass ) ) {
                $cleanup();
                return new WP_REST_Response( [ 'ok' => false, 'error' => 'encrypt_failed', 'detail' => 'şifreleme/self-verify başarısız (openssl yok ya da doğrulama başarısız) — yedek iptal' ], 200 );
            }
            clearstatcache();
            $size = (int) @filesize( $zipTmp ); // şifreli boyut
        }
        $logStep( 'checksum' );
        $checksum = hash_file( 'sha256', $zipTmp );
        // BKP-802: md5 SIFRELEMEDEN SONRA — panelin/saglayicinin gordugu bayt kumesi budur.
        // Sifrelemeden ONCE hesaplasaydik uctan uca karsilastirma DAIMA tutmazdi ve
        // "butunluk bozuk" diye kalici bir yanlis alarm uretirdik.
        self::$ya_md5 = (string) @md5_file( $zipTmp );

        // 1) Ticket iste
        $logStep( 'ticket' );
        // Doğrudan yedek TEK istekte tamamlanır → koşu başlangıcı = bu isteğin başlangıcı ($st yok).
        // Arşiv her zaman zip'tir (dosyalar kökte + database_backup.sql) → format='zip'.
        $tk = self::ya_api( $base . '/api/agent/upload-ticket', 'POST', $token, array_merge( [
            'domain' => $domain, 'size' => $size, 'checksum' => $checksum, 'type' => $type, 'target_component' => $component,
        ], self::ya_ticket_common( 'zip', null ) ), true );   // WP-409: bilet idempotent → 3 deneme
        $t = is_array( $tk['body'] ) ? $tk['body'] : [];
        $method = isset( $t['method'] ) ? $t['method'] : '';
        if ( $tk['code'] !== 200 || $method === '' || $method === 'platform_fallback' ) {
            $cleanup();
            $msg = ( $method === 'platform_fallback' )
                ? 'Depolama hedefi yapılandırılmamış: "Kendi Depolamam (FTP/SFTP)" seçiliyse bağlantı bilgilerini girin ya da Google Drive/S3 gibi bir hedef seçin (Depolama Hedefleri ayarı).'
                : 'no_direct';
            return new WP_REST_Response( [ 'ok' => false, 'error' => $msg, 'method' => $method, 'code' => $tk['code'] ], 200 );
        }

        // 2) Doğrudan yükle
        $logStep( 'upload:' . $method );
        // WP-254: `$mayMove` VARSAYILANI `false` — yani bu dal da `local_link` hedefinde
        // arsivi KOPYALIYORDU (bkz.  ve ya_local_link_store  "7,6 GB kopya
        // LiteSpeed'te yarim kaliyor" canli olayi). Kosul, fan-out'un KENDI kapisiyla
        // (`ya_fanout_extras` ) BIREBIR ayni: ek hedef varsa arsiv YERINDE kalmali
        // cunku fan-out ayni dosyayi TEKRAR okur; ek hedef yoksa tasimak guvenlidir
        // (asagidaki `$cleanup()` yalnizca `@unlink` yapar, tasinmis dosyada zararsizdir).
        $__ekHedefVar = ( isset( $t['extra_destinations'] ) && is_array( $t['extra_destinations'] )
                          && ! empty( $t['extra_destinations'] ) );
        $up = self::ya_upload_direct( $t, $zipTmp, $size, ! $__ekHedefVar );
        $logStep( 'upload_done' );

        // 3) Tamamla
        // BKP-802: govde artik TEK URETICIDEN gelir ($st yok -> statiklerden okur).
        // Eskiden bu govde elle kuruluyordu ve `md5`/`db_summary` tasimiyordu.
        $comp = self::ya_api( $base . '/api/agent/upload-complete', 'POST', $token,
            self::ya_build_complete_payload( $t, $up, $size, $checksum, 'zip', null ), true );   // WP-409

        // 3b) ── ÇOKLU DEPOLAMA HEDEFİ (fan-out) ──
        // Panel biletle birlikte 'extra_destinations' gönderir (birincil dışındaki hedefler).
        // Birincil başarıyla tamamlandıysa AYNI arşivi her ek hedefe de yükle → her hedef KENDİ
        // backups satırını alır. Best-effort: bir ek hedefin hatası birincili ASLA etkilemez.
        // (client_agent/run.php ya_fanout_extras ile aynı mantık.)
        $fanout = null;
        if ( $up['ok'] && $comp['code'] === 200 ) {
            try {
                $fanout = self::ya_fanout_extras( $base, $token, $domain, $zipTmp, $size, $checksum, $component, $type, $t );
            } catch ( \Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) { error_log( '[Yedekalma] fan-out istisna: ' . $e->getMessage() ); }
            }
        }

        $cleanup();

        if ( $up['ok'] && $comp['code'] === 200 ) {
            $yanit = [ 'ok' => true, 'backup_id' => isset( $t['backup_id'] ) ? $t['backup_id'] : 0, 'method' => $method, 'size' => $size ];
            // BKP-514: ek hedef özeti yanıtta da görünsün — panel güdümlü tetiklemede
            // sonucu OKUYAN bir taraf var; `/agent/fanout-report` ise modül-zamanlı koşuyu da
            // kapsayan KALICI kayıttır. İkisi birbirinin yerine geçmez.
            if ( is_array( $fanout ) && ( $fanout['ok'] > 0 || $fanout['failed'] > 0 ) ) { $yanit['fanout'] = $fanout; }
            return new WP_REST_Response( $yanit, 200 );
        }
        // GEREKÇEYİ TAŞI: ya_local_link_store artık 'detail' döndürüyor (disk dolu / izin /
        // eksik yazma). Bunu buradan geçirmezsek panelde yine çıplak 'upload_failed' görünür
        // ve sebebi bulmak için müşterinin sunucusuna bakmak gerekir.
        return new WP_REST_Response( [
            'ok' => false, 'error' => 'upload_failed', 'method' => $method,
            'put_ok' => $up['ok'], 'complete_code' => $comp['code'],
            'detail' => isset( $up['detail'] ) ? (string) $up['detail'] : '',
        ], 200 );
    }

    /**
     * ÇOKLU DEPOLAMA HEDEFİ (fan-out): panel biletindeki extra_destinations'a AYNI arşivi yükle.
     * Yalnızca BİRİNCİL yedek başarılıysa çağrılır. Her ek hedef için: yeni ticket (body.destination)
     * → ya_upload_direct → upload-complete. Her ek hedef KENDİ backups satırını alır; manifest/
     * artımlı/malware alanları birincille eşitlenir (o kopyadan da restore/önizleme yapılabilsin).
     * Bir ek hedefin hatası BİRİNCİLİ ASLA etkilemez (best-effort). client_agent ile aynı mantık.
     *
     * BKP-514: best-effort SESSİZ demek DEĞİLDİR — sonuç `/agent/fanout-report` ile panele
     * raporlanır ve buradan da döndürülür.
     *
     * @return array{ok:int,failed:int,errors?:array<int,array{dest:string,reason:string}>}
     */
    private static function ya_fanout_extras( $base, $token, $domain, $localFile, $size, $checksum, $component, $type, $primaryTicket ) {
        $extras = ( is_array( $primaryTicket ) && isset( $primaryTicket['extra_destinations'] ) && is_array( $primaryTicket['extra_destinations'] ) )
                  ? $primaryTicket['extra_destinations'] : [];
        if ( empty( $extras ) ) { return [ 'ok' => 0, 'failed' => 0 ]; }

        // ── BKP-514 (denetim 2026-08-18): HATALAR ARTIK YUTULMUYOR, RAPORLANIYOR ───────────
        // Bu fonksiyondaki her başarısızlık dalı sessiz `continue` idi ve dönüş değeri yoktu:
        // müşteri 3 hedef için ödeyip TEK kopyayla kalabiliyor, panelde hiçbir iz olmuyordu.
        // client_agent bu boşluğu Y-2'de kapatmıştı (`/agent/fanout-report`), düzeltme ikizine
        // hiç taşınmamıştı — "tekil düzeltme / sınıfsal hata" deseninin bir örneği daha.
        $done = 0; $failed = 0; $errs = [];
        // Hedefin okunabilir adı — panele "hangi hedef" diye yazabilmek için (modülle aynı).
        $edName = function ( $ed ) {
            if ( ! is_array( $ed ) ) { return '?'; }
            foreach ( [ 'label', 'name', 'title', 'provider', 'type' ] as $k ) {
                if ( ! empty( $ed[ $k ] ) && is_scalar( $ed[ $k ] ) ) { return (string) $ed[ $k ]; }
            }
            return '?';
        };
        // Bu EKLENTİNİN ya_upload_direct()'inin GERÇEKTEN uygulayabildiği yöntemler.
        // Bu liste modülün listesinden KOPYALANMAZ — dispatcher'da gerçekten bir dalı olan
        // yöntemleri sayar. Kopyalanmış bir liste, eklentinin "destekliyorum" deyip sessizce
        // ok=false dönmesine yol açar ("modül yapamıyorsa SUNMA" sınıfı).
        // 2026-08-19: `receiver_post` artık GERÇEKTEN uygulanıyor (ya_receiver_upload) -> listeye
        // eklendi. Öncesinde "Alıcı Modül" hedefli WP siteleri hiç yedek tamamlayamıyordu.
        // KURAL: dispatcher'a yeni bir yöntem eklenirse BU LİSTEYE de eklenmeli; çıkarılırsa
        // buradan da çıkarılmalı. İkisi ayrışırsa hata SESSİZDİR.
        $desteklenen = self::ya_upload_caps();   // 1.68.0: tek kaynak (bilet gövdesindeki upload_caps ile AYNI)

        foreach ( $extras as $ed ) {
            if ( ! is_array( $ed ) ) { continue; }
            try {
                // Ek hedef için ticket iste — birincil ile AYNI artımlı zincir alanlarını ilet ki
                // backend ek kopyayı da doğru klasör/zincire koysun (tam-yedek sanıp ayırmasın).
                // Ek hedefin backups satırı da birincille AYNI şifreleme/biçim/süre bilgisini
                // taşımalı — aksi halde ek kopya panelde "şifresiz" görünür ve ondan yapılan
                // geri yüklemede parola ön-kontrolü çalışmaz.
                $etk = self::ya_api( $base . '/api/agent/upload-ticket', 'POST', $token, array_merge( [
                    'domain' => $domain, 'size' => $size, 'checksum' => $checksum,
                    'type' => $type, 'target_component' => $component,
                    'destination' => $ed,
                    'is_incremental' => self::$ya_is_incremental,
                    'parent_backup_id' => self::$ya_inc_parent,
                ], self::ya_ticket_common( 'zip', null ) ) );
                if ( $etk['code'] !== 200 || ! is_array( $etk['body'] ) ) {
                    $failed++;
                    $errs[] = [ 'dest' => $edName( $ed ),
                                'reason' => 'Yükleme izni (upload-ticket) alınamadı — HTTP ' . (int) $etk['code'] ];
                    continue;
                }
                $et = $etk['body'];
                $emethod   = isset( $et['method'] ) ? (string) $et['method'] : '';
                $ebackupId = isset( $et['backup_id'] ) ? $et['backup_id'] : 0;
                if ( $emethod === '' || $emethod === 'platform_fallback' || ! $ebackupId ) {
                    $failed++;
                    $errs[] = [ 'dest' => $edName( $ed ),
                                'reason' => 'Hedef yapılandırılmamış ya da yükleme yöntemi bildirilmedi'
                                            . ( $emethod !== '' ? ' (' . $emethod . ')' : '' ) ];
                    continue;
                }
                if ( ! in_array( $emethod, $desteklenen, true ) ) {
                    $failed++;
                    $errs[] = [ 'dest' => $edName( $ed ),
                                'reason' => 'WordPress eklentisi bu yükleme yöntemini desteklemiyor: ' . $emethod ];
                    continue;
                }
                $eup = self::ya_upload_direct( $et, $localFile, $size );
                // BKP-802: ek hedef AYNI arsivin kopyasidir — govdesi de birincille AYNI
                // olmali. Eskiden bu govdede `diag` HIC yoktu ve ek kopya, birincilden
                // FARKLI bir dogrulama rozeti aliyordu (ayni dosya, iki farkli hukum).
                self::ya_api( $base . '/api/agent/upload-complete', 'POST', $token,
                    self::ya_build_complete_payload(
                        [ 'backup_id' => $ebackupId ], $eup, $size, $checksum, 'zip', null ) );
                if ( ! empty( $eup['ok'] ) ) {
                    $done++;
                } else {
                    $failed++;
                    // Yukarıdaki `$desteklenen` listesi "evet" dediği hâlde dispatcher
                    // "hayır" diyorsa İKİ KAYNAK AYRIŞMIŞTİR — bu, `receiver_post` hatasının
                    // tıpatıp aynısıdır ve sessiz kalmamalıdır.
                    $errs[] = [ 'dest' => $edName( $ed ),
                                'reason' => ( ! empty( $eup['unsupported'] )
                                    ? 'DESTEK LİSTESİ İLE KOD AYRIŞMIŞ — yöntem listede var ama uygulanmıyor: ' . $emethod
                                    : 'Arşiv hedefe yüklenemedi (' . $emethod . ')' )
                                            . ( isset( $eup['detail'] ) && $eup['detail'] !== '' ? ': ' . (string) $eup['detail'] : '' ) ];
                }
            } catch ( \Throwable $e ) {
                // BİRİNCİLİ ASLA ETKİLEME — ek hedef hatası birincil yedeği düşürmez…
                $failed++;
                $errs[] = [ 'dest' => $edName( $ed ), 'reason' => 'Beklenmeyen hata: ' . $e->getMessage() ];
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) { error_log( '[Yedekalma] fan-out hedef hatası: ' . $e->getMessage() ); }
            }
        }

        // ── BKP-514: SONUCU PANELE RAPORLA (`/agent/fanout-report`) ───────────────────────
        // …AMA SESSİZ DE KALMAZ. Panel bu çağrıyla birincil yedeğin satırına `fanout_status`
        // yazar, `backup_logs`'a satır düşer ve `failed > 0` ise müşteriye bildirim gider
        // (BackupController::fanoutReport). Rapor gönderilemese bile yedek BAŞARILIDIR —
        // çağrı best-effort'tur ve akışı ASLA kesmez.
        $primaryId = ( is_array( $primaryTicket ) && isset( $primaryTicket['backup_id'] ) ) ? (int) $primaryTicket['backup_id'] : 0;
        if ( $primaryId > 0 ) {
            try {
                self::ya_api( $base . '/api/agent/fanout-report', 'POST', $token, [
                    'backup_id' => $primaryId,
                    'total'     => count( $extras ),
                    'ok'        => $done,
                    'failed'    => $failed,
                    'errors'    => $errs,
                ] );
            } catch ( \Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) { error_log( '[Yedekalma] fan-out rapor hatası: ' . $e->getMessage() ); }
            }
        }
        return [ 'ok' => $done, 'failed' => $failed, 'errors' => $errs ];
    }

    /**
     * SQL dökümünü (ve WP-401'den beri EK veritabanı dökümlerini) arşive ekler, manifeste
     * yazar ve geçicileri siler. `ya_chunk_run_plugin`ten çıkarıldı: aynı blok hem ölçü
     * (ARCH-602) hem okunabilirlik açısından tek bir sorumluluk taşıyor.
     *
     * ⚠ SIRA ÖNEMLİ: `db_in_zip` işareti `addFile` BAŞARILI olduktan sonra yazılır — istek
     * yarıda kesilirse aynı girdi ikinci kez eklenip arşivi bozmasın.
     */
    private static function ya_chunk_db_arsive( &$st, $stateKey, $sqlFile, $zipFile, $dbNameInZip ) {
        $zip = new Ya_Zip_Stream();
        if ( ! $zip->open( $zipFile ) ) {
            throw new \Exception( 'zip sonlandırma için açılamadı: ' . $zip->lastError );
        }
        $dbSize = (int) @filesize( $sqlFile );
        if ( ! $zip->addFile( $sqlFile, $dbNameInZip ) ) {
            $zip->suspend();
            throw new \Exception( 'DB dökümü arşive eklenemedi: ' . $zip->lastError );
        }
        // WP-401/402: ek DB'ler arşive BURADA girer ve `dumped_dbs` ARŞİVE GERÇEKTEN GİRENİ
        // kaydeder — sınıf statiğine değil `$st`ye, çünkü tamamlama gövdesi BAŞKA bir HTTP
        // isteğinde kurulur ve statikler o istekle birlikte ölür (WP-402'nin kökü).
        $xdb = (array) ( isset( $st['xdb_files'] ) ? $st['xdb_files'] : [] );
        $xm = []; $xd = []; $xa = [];
        Yedekalma_Db_Extra::arsive_ekle( $zip, $xdb, $xm, $xd, $xa );
        if ( $xa ) { $st['db_skipped'] = array_merge( (array) ( isset( $st['db_skipped'] ) ? $st['db_skipped'] : [] ), $xa ); }
        $st['dumped_dbs'] = array_values( array_unique( array_merge( defined( 'DB_NAME' ) ? [ (string) DB_NAME ] : [], $xd ) ) );
        // BKP-4007: dönüş OKUNUR — son tampon diske inmediyse `db_in_zip` İŞARETLENMEZ ve
        // döküm dosyası SİLİNMEZ (aksi hâlde arşivde olmayan DB "eklendi" sayılırdı).
        if ( ! $zip->suspend() ) {
            throw new \Exception( 'DB dökümü arşive yazılamadı (disk dolu ya da kota aşıldı olabilir): ' . $zip->lastError );
        }
        $st['db_in_zip'] = 1;
        set_transient( $stateKey, $st, 7200 );
        @unlink( $sqlFile );
        foreach ( $xdb as $xf ) { if ( ! empty( $xf['path'] ) ) { @unlink( (string) $xf['path'] ); } }

        $manifestFile = isset( $st['manifest_file'] ) ? $st['manifest_file'] : '';
        if ( ! $manifestFile ) { return; }
        $manifest = self::ya_read_temp_array( $manifestFile );
        if ( count( $manifest ) >= 200000 ) { return; }
        // Boyut SİLMEDEN ÖNCE ölçüldü ($dbSize): eskiden unlink'ten sonra filesize çağrılıyordu
        // → manifest'e DB için hep 0 bayt yazılıyordu.
        $manifest[] = [ 'p' => $dbNameInZip, 's' => $dbSize ];
        if ( $xm ) { $manifest = array_merge( $manifest, $xm ); }   // WP-401
        @file_put_contents( $manifestFile, wp_json_encode( $manifest ) );
    }

    /**
     * Veritabanı fazı BİTTİ — sıradaki faza geç. (WP-401 ile `ya_chunk_run_plugin`ten çıkarıldı:
     * ek DB dökümü aynı noktaya girdiği için blok artık koşullu çağrılıyor; tek kopya tutmak
     * iki dalın ayrışmasını yapısal olarak imkânsız kılar.)
     */
    private static function ya_chunk_db_bitti( &$st, $component, &$pct, &$msg ) {
        if ( $component === 'all' ) {
            $st['phase'] = 'files';
            $filesList = self::collect_files_public();
            self::ya_st_walk_metrics( $st );   // WP-601
            $filesFile = self::ya_write_temp_array( 'yedekalma_files_', Yedekalma_Fs_Guard::liste_kodla( $filesList ) );   // WP-2805
            if ( ! $filesFile ) throw new \Exception( 'Dosya listesi geçici dosyası oluşturulamadı.' );
            $st['files_file'] = $filesFile;
            $st['fi'] = 0;
            $st['total'] = count( $filesList );
            $pct = 10;
            $msg = 'Veritabanı dökümü tamamlandı, dosyalar taranıyor.';
        } else {
            $st['phase'] = 'finalize';
            $pct = 90;
            $msg = 'Veritabanı dökümü tamamlandı, arşivleniyor.';
        }
    }

    private static function ya_build_complete_payload( $t, $up, $size, $checksum, $format, $st ) {
        $payload = [
            'backup_id' => isset( $t['backup_id'] ) ? $t['backup_id'] : 0,
            'size' => $size, 'checksum' => $checksum,
            'ok' => ! empty( $up['ok'] ), 'remote_id' => isset( $up['remote_id'] ) ? $up['remote_id'] : '',
            'download_url' => isset( $up['download_url'] ) ? $up['download_url'] : '',
            'format' => $format,
        ];
        // STO-102/104/107: parçalı yükleme kanıtları (alan yoksa panel eski davranışı sürdürür).
        if ( ! empty( $up['s3_upload_id'] ) ) { $payload['s3_upload_id'] = (string) $up['s3_upload_id']; }
        if ( ! empty( $up['s3_etag'] ) ) { $payload['s3_etag'] = (string) $up['s3_etag']; }
        if ( ! empty( $up['upload_uncertain'] ) ) { $payload['upload_uncertain'] = 1; }

        if ( is_array( $st ) ) {
            // BKP-103/BKP-106: arşive giremeyen dosya sayacı + katı doğrulamanın reddettiği
            // ama gevşek kipin okuyabildiği durumun izi. Yedek geçerli ama EKSİK olabilir;
            // sessiz kalmasın. (Panel tarafındaki okuyucu ayrı bir madde: BKP-106.)
            $payload['diag'] = [
                'zip_add_failed' => (int) ( isset( $st['zip_add_failed'] ) ? $st['zip_add_failed'] : 0 ),
                'zip_add_failed_list' => ( isset( $st['zip_add_failed_list'] ) && is_array( $st['zip_add_failed_list'] ) ) ? $st['zip_add_failed_list'] : [],
                'zip_strict_failed' => (int) ( isset( $st['zip_strict_failed'] ) ? $st['zip_strict_failed'] : 0 ),
                // BKP-802: bu iki alan burada YOKTU — dogrudan yol tasiyor, parcali yol
                // tasimiyordu. Ayni arsiv, iki yoldan farkli teshis uretiyordu.
                'dir_unreadable' => (int) ( isset( $st['dir_unreadable'] ) ? $st['dir_unreadable'] : ( self::$ya_unreadable + self::$ya_walk_broken ) ),
                'dir_unreadable_list' => ( isset( $st['dir_unreadable_list'] ) && is_array( $st['dir_unreadable_list'] ) )
                    ? $st['dir_unreadable_list'] : array_slice( self::$ya_unreadable_list, 0, 50 ),
                'walk_broken' => (int) ( isset( $st['walk_broken'] ) ? $st['walk_broken'] : self::$ya_walk_broken ),
            ];
            if ( class_exists( 'Yedekalma_Fs_Guard' ) ) { $payload['diag'] += Yedekalma_Fs_Guard::diag_alanlari(); }  // WP-001
            $payload['malware'] = isset( $st['malware'] ) ? $st['malware'] : [ 'status' => 'not_scanned', 'files' => [], 'count' => 0, 'scanned' => 0 ];
            $manifestFile = isset( $st['manifest_file'] ) ? $st['manifest_file'] : '';
            $payload['manifest'] = $manifestFile ? self::ya_read_temp_array( $manifestFile ) : [];
            $payload['is_incremental'] = isset( $st['is_incremental'] ) ? $st['is_incremental'] : 0;
            // WP-920 (denetim 2026-08-28): BU ALAN YALNIZ STATIK KOLDA VARDI. Docblock
            // "DORT yol da AYNI govdeyi uretir ve ayrisamazlar" diyor; iki kol ayrisiyordu.
            // Cozumleme `ya_json_body()`'deki BKP-514 ile BIREBIR AYNI olmali (klasor karari
            // oradan cikiyor): parcali kosuda tasiyici `$st['wantInc']`, tek istekli yolda
            // sinif statigi. Ayni arsivin bileti ile tamamlamasi farkli rejim bildirirse
            // panel birincili `sadece-degisenler/`e, ek kopyayi `tam_yedek/`e koyardi.
            $__incEn = self::$ya_inc_enabled;
            if ( array_key_exists( 'wantInc', $st ) ) { $__incEn = ! empty( $st['wantInc'] ) ? 1 : 0; }
            $payload['incremental_enabled'] = (int) $__incEn;
            $payload['parent_backup_id'] = isset( $st['parent_backup_id'] ) ? $st['parent_backup_id'] : 0;
            $deletedFile = isset( $st['deleted_file'] ) ? $st['deleted_file'] : '';
            $payload['deleted'] = $deletedFile ? self::ya_read_temp_array( $deletedFile ) : [];
            // ══ WP-602 (denetim 2026-08-29): BAĞLANILAMAYAN IMAP HESABI PANELE BİLDİRİLİR ══
            // `$st['mail_errors']` ÜRETİLİYORDU (`` no_imap_ext, `` connect_failed)
            // ama gövdeye HİÇ taşınmıyordu; koşu bitince transient siliniyor ve iz kalmıyordu.
            // Sonuç: üç mail hesabı olan müşteride biri parola rotasyonu / SASL hatası yüzünden
            // bağlanamazsa arşiv İKİ hesapla üretiliyor ve yedek `completed` damgası alıyordu —
            // panelde ne uyarı, ne sayaç, ne kalıcı kayıt. Mail bileşeni FATURALANABİLİR;
            // müşteri ödediği kapsamı almadan "başarılı" görüyordu. Aynı fazın KENDİ tasarım
            // notu bunu yasaklıyor: *"imap yoksa / hesap bağlanamazsa: ATLA ama RAPORLA
            // (sessiz kayıp YASAK)"* — kural yazılmış, taşıyıcı bağlanmamıştı.
            // Alan adı `mail_skipped`: panelin ZATEN okuduğu uç bu (UploadTicketService).
            // YALNIZ DOLU ise eklenir (API-001: "gönderilmedi" ≠ "boş").
            if ( isset( $st['mail_errors'] ) && is_array( $st['mail_errors'] ) && ! empty( $st['mail_errors'] ) ) {
                $payload['mail_skipped'] = array_slice( $st['mail_errors'], 0, 50 );
            }
        } else {
            // Dogrudan / fan-out yolu: kaynak sinif statikleridir.
            $payload['diag'] = [
                'zip_add_failed' => self::$ya_add_failed,
                'zip_add_failed_list' => array_slice( self::$ya_add_failed_list, 0, 50 ),
                // WP-920: BU ALAN YALNIZ $st KOLUNDA VARDI. Dogrudan/fan-out yolu arsivi
                // `ya_validate_backup_file()` ile ZATEN dogruluyor (BKP-102) ama kati kipin
                // reddettigi izi ATIYORDU — yani olcum yapiliyor, sonucu gonderilmiyordu.
                'zip_strict_failed' => self::$ya_strict_failed,
                'dir_unreadable' => self::$ya_unreadable + self::$ya_walk_broken,
                'dir_unreadable_list' => array_slice( self::$ya_unreadable_list, 0, 50 ),
                'walk_broken' => self::$ya_walk_broken,
            ];
            if ( class_exists( 'Yedekalma_Fs_Guard' ) ) { $payload['diag'] += Yedekalma_Fs_Guard::diag_alanlari(); }  // WP-001
            $payload['malware'] = self::$ya_malware;
            $payload['manifest'] = self::$ya_manifest;
            $payload['is_incremental'] = self::$ya_is_incremental;
            $payload['incremental_enabled'] = self::$ya_inc_enabled;
            $payload['parent_backup_id'] = self::$ya_inc_parent;
            $payload['deleted'] = self::$ya_deleted;
            // WP-603: doğrudan dalın e-posta sınırı gövdeye taşınır (YALNIZ dolu ise — API-001).
            if ( ! empty( self::$ya_mail_skipped ) ) {
                $payload['mail_skipped'] = self::$ya_mail_skipped;
            }
        }

        // RST-205/206: kolların DIŞINDA, koşulsuz — `if/else` EKLENMEZ (kolları kapı ayrıştırıyor).
        // ⚠ KOLLARIN ALTINDA durur, üstünde DEĞİL: `check-agent-complete-body` ölçüt 6 gövdedeki
        //   İLK `is_array( $st )` geçişini kolların koşulu sayar. Konum semantiği DEĞİŞTİRMEZ.
        // WP-402 (denetim 2026-09-02): atlanan posta kutusu / veritabanı kaydının KAYNAĞI kola
        // göre değişir — sınıf statikleri PARÇALI akışta BOŞTUR (tamamlama ayrı bir istektir),
        // oradaki kayıt `$st`dedir. Yanlış kaynağı okumak, bağlanılamayan bir hesabı envanterde
        // "yedeklendi" diye bildirmek olurdu; envanter bir VAAT değil KAYITTIR.
        $__mskip = ( is_array( $st ) && ! empty( $st['mail_errors'] ) ) ? (array) $st['mail_errors'] : self::$ya_mail_skipped;
        $__dskip = array_merge( self::$ya_db_skipped, ( is_array( $st ) && ! empty( $st['db_skipped'] ) ) ? (array) $st['db_skipped'] : [] );
        $__env = Yedekalma_Db_Extra::envanter( $st, self::$ya_dumped_dbs, $__mskip, self::ya_email_accounts_raw() );
        if ( $__env !== null ) { $payload['inventory'] = $__env; }
        if ( ! empty( $__dskip ) ) { $payload['db_skipped'] = array_slice( $__dskip, 0, 20 ); }

        // === BKP-802: IKI DOGRULAMA ALANI — HER DORT YOLDA DA ======================
        // Yalniz DOLU ise eklenir: bos gondermek "olctum, bos cikti" demektir ve
        // "gondermedim"den farklidir (API-001). Panel ikisini ayirt ediyor.
        if ( self::$ya_md5 !== '' ) { $payload['md5'] = self::$ya_md5; }
        if ( ! empty( self::$ya_db_summary ) ) { $payload['db_summary'] = self::$ya_db_summary; }

        return $payload;
    }

    /**
     * upload-ticket gövdesine eklenen ORTAK alanlar — client_agent/run.php ya_chunk_upload()
     * ile BİREBİR AYNI anahtarlar.
     *
     * ⚠ NEDEN VAR (denetim 2026-08-13, ARCH-01/ARCH-02): Eklenti bu alanları HİÇ göndermiyordu.
     * Sonuçları:
     *   • encryption_key_fingerprint yok → backups.encryption_key_fingerprint NULL kalıyor.
     *     RestoreService üç ayrı yerde `if (!empty($backup['encryption_key_fingerprint']))`
     *     ile korunuyor, yani ŞİFRELİ WP YEDEKLERİNDE YANLIŞ PAROLA ÖN-KONTROLÜ HİÇ ÇALIŞMIYOR:
     *     kullanıcı yanlış parolayla geri yükleme başlatıyor, hata ancak arşiv indirilip
     *     çözülmeye çalışılınca ortaya çıkıyor. Ayrıca DomainOverviewController "şifreli mi"
     *     bilgisini bu alandan türettiği için ŞİFRELİ YEDEK PANELDE ŞİFRESİZ GÖRÜNÜYOR ve
     *     indirmede X-Backup-Encryption-Fingerprint başlığı hiç basılmıyor.
     *   • started_at/elapsed_sec yok → WP yedeklerinde süre kalıcı olarak boş.
     *
     * @param string     $format     'zip' | 'sqlgz'
     * @param array|null $st         parçalı koşu state'i (run_started* için); tek istekli
     *                               doğrudan yedekte null geçilir ve istek başlangıcı kullanılır.
     */
    /** ya_upload_direct()'in GERÇEKTEN uyguladığı yöntemler — dispatcher'a dal eklenince buraya da (sessiz ayrışma yok). */
    private static function ya_upload_caps() {
        $l = [ 'byos_put', 'local_link', 's3_put', 'gdrive_resumable', 'oauth_put', 'oauth_post', 'receiver_post' ];
        return class_exists( 'Yedekalma_Parcali_Yukleme' ) ? array_merge( $l, Yedekalma_Parcali_Yukleme::yontemler() ) : $l;
    }

    private static function ya_ticket_common( $format, $st = null ) {
        $encPass = '';
        try { $encPass = (string) ( new Yedekalma_Auth() )->get_passphrase(); } catch ( \Throwable $e ) { $encPass = ''; }

        // 1.68.0: panel yeni yöntemleri (s3_multipart · dropbox_session) yalnız BİLDİRENE sunar.
        $ortak = [ 'format' => $format, 'upload_caps' => self::ya_upload_caps() ];

        // Parmak izi: parola BOŞSA gönderilmez (null) — modüldeki koşulun aynısı.
        if ( $encPass !== '' ) {
            $ortak['encryption_key_fingerprint'] = Yedekalma_Arsiv_Yardimci::anahtar_kimligi( $encPass, Yedekalma_Arsiv_Yardimci::enc_sahip() );   // ENC-105: v2 (sahip tuzlu PBKDF2)
        }

        // Koşu başlangıcı: parçalı koşuda transient'ten, tek istekli koşuda bu isteğin başından.
        $baslangicTs = null;
        $baslangicAt = null;
        if ( is_array( $st ) && ! empty( $st['run_started'] ) ) {
            $baslangicTs = (int) $st['run_started'];
            $baslangicAt = isset( $st['run_started_at'] ) ? (string) $st['run_started_at'] : gmdate( 'Y-m-d H:i:s', $baslangicTs );
        } elseif ( ! empty( $_SERVER['REQUEST_TIME'] ) ) {
            $baslangicTs = (int) $_SERVER['REQUEST_TIME'];
            $baslangicAt = gmdate( 'Y-m-d H:i:s', $baslangicTs );
        }
        if ( $baslangicTs !== null ) {
            $ortak['started_at']  = $baslangicAt;
            // Saat sapmasından bağımsız süre (modüldeki elapsed_sec ile aynı gerekçe).
            $ortak['elapsed_sec'] = max( 0, time() - $baslangicTs );
        }

        // ── BKP-514: ARTIMLI REJİM BAYRAĞI (klasör kararı) ────────────────────────────────
        // Parçalı koşuda karar transient'teki `wantInc`'tedir (istekler arası tek taşıyıcı);
        // tek istekli doğrudan yedekte statiktedir. Tek üreticide birleştirilir ki birincil
        // bilet ile ek hedef biletleri AYNI klasör kararını alsın — aksi halde birincil
        // `sadece-degisenler/`e, ek kopya `tam_yedek/`e düşerdi (ya da tersi).
        $incEnabled = self::$ya_inc_enabled;
        if ( is_array( $st ) && array_key_exists( 'wantInc', $st ) ) {
            $incEnabled = ! empty( $st['wantInc'] ) ? 1 : 0;
        }
        $ortak['incremental_enabled'] = (int) $incEnabled;

        return $ortak;
    }

    private static function ya_chunk_upload_plugin( $domain, $type, $localFile, $size, $checksum, $component = 'db', $format = 'sqlgz', $st = null ) {
        $token = ( new Yedekalma_Auth() )->get_token();
        $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
        $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde

        // === WP-951 (denetim 2026-08-26): $st GERI YUKLEMESI FONKSIYON BASINA ALINDI =====
        // NEDEN: BKP-802'nin getirdigi bu geri yukleme, ASAGIDAKI `if ( self::$ya_pd )`
        // blogunun ICINDE duruyordu. Panel gudumlu OLMAYAN klasik dal (asagida) oraya HIC
        // girmez → `md5` ve `db_summary` o dalda sessizce dusuyordu. Parcali yolda arsiv ve
        // dokum, tamamlamayi yapan dilimden BASKA HTTP isteklerinde uretilir; sinif
        // statikleri o isteklerle birlikte olur. Tasiyici, dilim-arasi tum durumun tasindigi
        // $st'dir (client_agent'ta AYNI desen). Geri yukleme HER IKI DALIN da gectigi yere
        // alindi ki iki yol bir daha ayrisamasin.
        //
        // Klasik dal, panelin `pd=1` GONDERMEDIGI durumda kosar; panel bu bayragi yalniz
        // eklenti surumu >= 1.46.0 ise gonderir (BackupService.php:1443). Yani kayitli surumu
        // 1.46.0'in ALTINDA olan her domain bu daldan gecer — sahada boyle bir kurulum VAR
        // (domain 130, 1.44.5). O domainde `integrity` ve `database` katmanlari kalici
        // `unknown` kaliyordu.
        if ( ! empty( $st['zip_md5'] ) ) { self::$ya_md5 = (string) $st['zip_md5']; }
        if ( ! empty( $st['db_summary'] ) && is_array( $st['db_summary'] ) ) {
            self::$ya_db_summary = $st['db_summary'];
        }

        // PANEL GÜDÜMLÜ: bilet istemek yerine "bana bilet lazım" de; panel bir sonraki
        // parça isteğinde gönderir. Hiçbir giden bağlantı kurulmaz.
        if ( self::$ya_pd ) {
            if ( ! is_array( self::$ya_pd_ticket ) ) {
                return [ 'ok' => false, 'need' => 'ticket', 'meta' => array_merge( [
                    'size' => $size, 'checksum' => $checksum, 'type' => $type,
                    'target_component' => $component,
                ], self::ya_ticket_common( $format, $st ) ) ];
            }
            $t = self::$ya_pd_ticket;
            $method = isset( $t['method'] ) ? $t['method'] : '';
            if ( $method === '' || $method === 'platform_fallback' ) {
                return [ 'ok' => false, 'error' => 'no_ticket' ];
            }
            // EK HEDEF YOKSA arşiv TAŞINABİLİR (kopyalanmaz) — bkz. ya_local_link_store.
            // Ek hedef varsa aynı dosya onlara da yüklenecek, o yüzden yerinde kalmalı.
            $up = self::ya_upload_direct( $t, $localFile, $size, empty( self::$ya_pd_extras ) );
            // detail'i BURADAN da geçir: bu ara katman gerekçeyi düşürüyordu ve panele yalnız
            // 'upload_failed' ulaşıyordu (zincirin en zayıf halkası burasıydı).
            // ══ WP-452 (denetim 2026-10-15): BELİRSİZ / YARIM PARÇALI YÜKLEME PANELE `complete` İLE GİDER ══
            // `upload_uncertain` (STO-107) ya da `s3_upload_id` (STO-104) doluysa sonuç hata olarak
            // dönüp trait'te İSTİSNAYA çevriliyordu → panel `complete` çağırmıyor, `BelirsizTamamlama`
            // (hedefe sor) ve `ParcaliYuklemeTemizligi` (yarım S3 oturumunu hemen iptal et) kapıları
            // hiç işlemiyordu: nesne kovada kayıtsız kalıyor ya da 13 saatlik süpürücüyü bekliyordu.
            // Artık `ok=false` gövdesiyle `need_complete`; ack'ta trait yine `error` döner (bkz. orası).
            // Ek hedefler yüklenmez (birincil düştü; eski davranış). Parçasız yol ve modül ikizi doğruydu.
            if ( ! $up['ok'] && ( ! empty( $up['upload_uncertain'] ) || ! empty( $up['s3_upload_id'] ) ) ) {
                @unlink( $localFile );
                return [ 'ok' => false, 'need' => 'complete', 'extras' => [],
                         'complete' => self::ya_build_complete_payload( $t, $up, $size, $checksum, $format, $st )
                                       + [ 'error' => 'Yükleme başarısız' . ( ! empty( $up['detail'] ) ? ' — ' . $up['detail'] : '' ) ],
                         'backup_id' => isset( $t['backup_id'] ) ? $t['backup_id'] : 0 ];
            }
            if ( ! $up['ok'] ) {
                return [ 'ok' => false, 'error' => 'upload_failed',
                         'detail' => isset( $up['detail'] ) ? (string) $up['detail'] : '' ]
                       + array_filter( array_intersect_key( $up, array_flip( [ 's3_upload_id', 's3_etag', 'upload_uncertain' ] ) ) );   // STO-104/107
            }
            // BKP-802 geri yuklemesi WP-951 ile fonksiyon basina tasindi (bkz. yukarisi) —
            // burada tekrarlanmaz, yoksa "iki yerde ayni is" tuzagi geri gelir.
            $payload = self::ya_build_complete_payload( $t, $up, $size, $checksum, $format, $st );
            // Ek hedeflerin biletlerini de panel üretti → burada yalnız yükleriz.
            $extras = [];
            foreach ( (array) self::$ya_pd_extras as $etk ) {
                if ( ! is_array( $etk ) || empty( $etk['method'] ) || empty( $etk['backup_id'] ) ) { continue; }
                $eup = self::ya_upload_direct( $etk, $localFile, $size );
                $extras[] = self::ya_build_complete_payload( $etk, $eup, $size, $checksum, $format, $st );
            }
            @unlink( $localFile );
            return [ 'ok' => false, 'need' => 'complete', 'complete' => $payload, 'extras' => $extras,
                     'backup_id' => isset( $t['backup_id'] ) ? $t['backup_id'] : 0 ];
        }

        $tk = self::ya_api( $base . '/api/agent/upload-ticket', 'POST', $token, array_merge( [
            'domain' => $domain, 'size' => $size, 'checksum' => $checksum, 'type' => $type, 'target_component' => $component,
        ], self::ya_ticket_common( $format, $st ) ), true );   // WP-409: bilet idempotent → 3 deneme
        $t = is_array( $tk['body'] ) ? $tk['body'] : [];
        $method = isset( $t['method'] ) ? $t['method'] : '';
        if ( $tk['code'] !== 200 || $method === '' || $method === 'platform_fallback' ) {
            return [ 'ok' => false, 'error' => 'no_ticket' ];
        }

        // ══ WP-120 (denetim 2026-09-24): BU DALDA FAN-OUT YOKTU — MUSTERI ODEDIGI HEDEFI
        //    ALMIYORDU ═══════════════════════════════════════════════════════════════════
        // `ep_direct_backup` ve panel-gudumlu (pd) dal `ya_fanout_extras()` cagiriyor; bu
        // (klasik chunk) dal HICBIRINI yapmiyordu ve yorum bunu *"fan-out YOKTUR"* diye
        // NORMALLESTIRIYORDU. Sonuc: uc hedef icin ODEYEN musteri TEK kopyayla kalirdi.
        // Bugun ulasilamaz (olculdu: `BackupService` `pd`yi surum >= 1.46.0'da KOSULSUZ
        // gonderiyor ve sahadaki en dusuk surum 1.44.5, o da `ping` ile tazeleniyor) — ama
        // "bugun ulasilamaz" bir GEREKCE degil, bir TESADUFTUR: panel pd'yi kapatan tek bir
        // surum kapisi eklediginde bu dal canlanir ve kayip SESSIZ olur.
        // ══ WP-254 (denetim 2026-09-25): `false` KOSULSUZDU -> `local_link` KOPYAYA DUSUYORDU ══
        // WP-120 fan-out'u eklerken buraya KOSULSUZ `false` konmustu. Gerekce dogruydu ama
        // KAPSAMI yanlisti: fan-out arsivi TEKRAR okur, o yuzden tasinamaz — AMA BU YALNIZCA
        // EK HEDEF VARSA boyledir. `ya_fanout_extras()` ilk satirinda
        // `if ( empty( $extras ) ) return;` ile cikiyor ve sahada olculen durum
        // tam olarak bu: ek hedefi olan WP baglantisi YOK. Yani kosulsuz `false`, hic
        // olusmayan bir gerekce icin `ya_local_link_store()`u KOPYA dalina
        // suruyordu — ve ayni dosyanin  yorumu o kopyanin YASANMIS bir canli olay
        // oldugunu yaziyor (7,6 GB arsiv, LiteSpeed 60 sn'de kesiyor, kopya yarim kaliyor,
        // sonraki tur sifirdan basliyor, yedek asla bitmiyor + zirvede IKI TAM KOPYA diskte).
        // Yani bir P0 duzeltmeyi (WP-113) sahaya indirmek tam bu gerilemeyi etkinlestirirdi.
        // Kosul, fan-out'un KENDI kapisiyla BIREBIR ayni olmalidir; ayrisirsa hata sessizdir:
        // tasinmis dosyayi okumaya calisan fan-out "yukleme basarisiz" der.
        $__ekHedefVar = ( isset( $t['extra_destinations'] ) && is_array( $t['extra_destinations'] )
                          && ! empty( $t['extra_destinations'] ) );
        $up = self::ya_upload_direct( $t, $localFile, $size, ! $__ekHedefVar );
        if ( ! $up['ok'] ) {
            @unlink( $localFile );
            if ( ! empty( $up['upload_uncertain'] ) || ! empty( $up['s3_upload_id'] ) ) {   // WP-452: panel kapıları (hedefe sor + S3 iptal) işlesin
                self::ya_api( $base . '/api/agent/upload-complete', 'POST', $token, self::ya_build_complete_payload( $t, $up, $size, $checksum, $format, $st ), true );
            }
            return [ 'ok' => false, 'error' => 'upload_failed' ]
                   + array_filter( array_intersect_key( $up, array_flip( [ 's3_upload_id', 's3_etag', 'upload_uncertain' ] ) ) );   // STO-104/107
        }

        // === WP-951 (denetim 2026-08-26): DORDUNCU, ELLE YAZILMIS GOVDE KALDIRILDI ======
        // BKP-802 "upload-complete govdesinin TEK URETICISI" diyordu ama bu govde elle
        // kuruluyordu — ustelik uretiyi CAGIRAN fonksiyonun kendi icinde, ~50 satir asagida.
        // Tasimadiklari: `md5`, `db_summary`, `dir_unreadable`, `dir_unreadable_list`,
        // `walk_broken`, `incremental_enabled`. Yani bu daldan gecen her yedekte panel
        // `integrity` (uctan uca md5) ve `database` (dokum tamligi) katmanlarini HIC
        // olcemiyordu; okunamayan dizin sayaci da dusuyordu.
        // Artik tek uretici cagriliyor → dort yol da BIREBIR AYNI govdeyi uretir.
        $payload = self::ya_build_complete_payload( $t, $up, $size, $checksum, $format, $st );

        $comp = self::ya_api( $base . '/api/agent/upload-complete', 'POST', $token, $payload, true );   // WP-409

        // WP-120: birincil tamamlandiysa AYNI arsivi her EK hedefe de yukle → her hedef
        // KENDI `backups` satirini alir. Best-effort: bir ek hedefin hatasi birincili ASLA
        // etkilemez (pd dalindaki karar birebir).
        $fanout = null;
        if ( $comp['code'] === 200 ) {
            try {
                $fanout = self::ya_fanout_extras( $base, $token, $domain, $localFile, $size, $checksum, $component, $type, $t );
            } catch ( \Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) { error_log( '[Yedekalma] fan-out istisna (chunk): ' . $e->getMessage() ); }
            }
        }

        @unlink( $localFile );   // WP-120: temizlik fan-out'tan SONRA

        if ( $comp['code'] === 200 ) {
            return [ 'ok' => true, 'backup_id' => isset( $t['backup_id'] ) ? $t['backup_id'] : 0,
                     'fanout' => $fanout ];
        }
        return [ 'ok' => false, 'error' => 'complete_failed' ];
    }

    /** RST-206: `Yedekalma_Db_Extra` gecici dosya uretmek icin bunu kullanir. */
    public static function ya_tempfile_public( $onek, $uzanti = '' ) {
        return self::ya_tempfile( $onek, $uzanti );
    }

    public static function tarama_sayaclari_public() { return [ (int) self::$ya_unreadable, (int) self::$ya_walk_broken, self::$ya_unreadable_list ]; }   // WP-3903: wp-admin motoru işe yazar
    public static function ya_dump_db_file_public( $path, $db = null ) {
        self::ya_dump_db_file( $path, $db );
    }

    public static function ya_build_full_zip_public( $zipPath, $sqlPath, $component = 'all', $refFiles = [], $extraDbs = [] ) {
        self::ya_build_full_zip( $zipPath, $sqlPath, $component, $refFiles, $extraDbs );
    }

    public static function ya_byos_upload_public( $bp, $localFile ) {
        return self::ya_byos_upload( $bp, $localFile );
    }

    /** BYOK: arşivi YERİNDE AES-256 ile şifreler + self-verify (Pro zamanlı yedek için). */
    public static function ya_encrypt_file_public( $file, $pass ) {
        return self::ya_enc_inplace_verified( $file, $pass );
    }

    /**
     * ══ WP-601 (denetim 2026-08-29): GEZİNME ÖLÇÜMLERİNİ DURUMA (transient) TAŞI ═════════
     *
     * BUNU KALDIRIRSAN NE OLUR: `ya_build_complete_payload()` parçalı kolda
     * `$st['dir_unreadable']`, `$st['dir_unreadable_list']` ve `$st['walk_broken']`
     * anahtarlarını OKUYOR; yoksa sınıf statiklerine düşüyor. O statikler YALNIZ
     * `collect_files_public()` içinde dolar ve o fonksiyon parçalı akışta BAŞKA BİR HTTP
     * İSTEĞİNDE koşar — PHP statikleri istek sınırını GEÇMEZ. Yani üç alan da parçalı
     * yolun her koşusunda `0` / `[]` gidiyordu.
     *
     * Panel tarafı `BackupCoverageService::evaluate()` `diag` dolu geldiği için `unknown`
     * dönmez; `eksik = zip_add_failed + dir_unreadable` hesaplar. `dir_unreadable` kalıcı 0
     * olduğu için izin hatası / bozuk mount / kota yüzünden HİÇ GEZİLEMEYEN bir dizin
     * arşivden düşer ve panel kapsama katmanına `ok` yazar — yani eksik yedek "tam" görünür.
     *
     * Bu, panelin kendi kayıtlarındaki ÜÇÜNCÜ tekrar: `VerificationCoverageService` notu
     * *"`dir_unreadable` sözleşmesinin YAZAN ucu hiç yoktu"* diyor; o tur `client_agent`
     * ucunu kapatmış, WP ikizini kapatmamıştı.
     *
     * Desen `zip_md5`/`db_summary` ile aynıdır: üretimden HEMEN SONRA `$st`'ye yaz.
     * Çağrı yeri ZORUNLU olarak `collect_files_public()` dönüşünün hemen ardındadır —
     * başka bir isteğe kayarsa statikler yine boş olur.
     */
    private static function ya_st_walk_metrics( &$st ) {
        $st['dir_unreadable']      = (int) ( self::$ya_unreadable + self::$ya_walk_broken );
        $st['dir_unreadable_list'] = array_slice( self::$ya_unreadable_list, 0, 50 );
        $st['walk_broken']         = (int) self::$ya_walk_broken;
        $st['dir_unreadable_dirs'] = class_exists( 'Yedekalma_Fs_Guard' ) ? Yedekalma_Fs_Guard::okunamayan_dizinler() : false;   // BKP-2800
    }

    /**
     * Yedeklenecek dosya listesini [ [absYol, görelİYol], ... ] olarak döner (parçalı yerel
     * yedek için). ya_build_full_zip ile AYNI atlama mantığı: skip_prefixes + yedek klasörü hariç.
     */
    public static function collect_files_public() {
        $root = rtrim( ABSPATH, '/\\' );
        $skip = self::skip_prefixes();
        // TABAN DOGRULANMIS KAYNAKTAN (2026-08-18): ham `wp_upload_dir()` tasinmis sitede
        // ESKI sunucunun yolunu doner → `$backupsReal` false kalir → yedek klasoru
        // DISLANMAZ ve arsiv KENDI onceki arsivlerini icine alir (ab0f4e14'te kapatilan
        // hatanin geri donusu). Yazma yolu zaten ya_uploads_basedir() kullaniyordu.
        list( $uploadsBase ) = self::ya_uploads_basedir();
        // SEC-013 (2026-08-20): TEK ad DEGIL, TUM kokler. Yeniden adlandirma kalici basarisiz
        // olursa eski klasor YERINDE KALIR; yalniz guncel adi elemek onu yedegin ICINE alirdi.
        $backupsReal = self::ya_local_backup_roots();
        // Kullanıcının hariç tuttuğu yollar. BU SATIR YOKTU: aşağıdaki is_user_excluded()
        // çağrısı TANIMSIZ bir değişken alıyordu → empty(null) → kural listesi HER ZAMAN boş
        // sayılıyordu. Panel güdümlü PARÇALI yedeği besleyen liste burasıdır; müşteri
        // klasörleri hariç tutuyor, hepsi yedeğe yine giriyordu (canlı: 70.140 dosya).
        $userEx = self::user_exclude_patterns();
        $out = [];
        try {
            // Eleme mantığı zaten DOĞRUydu (hariç tutma gerçekten uygulanıyor); sorun
            // performanstı: hariç tutulmuş 5 GB'lık bir klasör HER yedek koşusunda dosya
            // dosya geziliyordu. Budama artık dizin düzeyinde (pruned_iterator) — aşağıdaki
            // yaprak kontrolleri ikinci katman olarak yerinde bırakıldı.
            $it = self::pruned_iterator( $root, $skip, $backupsReal, $userEx );
            foreach ( $it as $file ) {
                if ( ! $file->isFile() ) continue;
                $p  = $file->getPathname();
                $rp = @realpath( $p );
                if ( $rp && $backupsReal && self::ya_under_any_dir( $rp, $backupsReal ) ) continue;
                $rel = ltrim( substr( $p, strlen( $root ) ), '/' );
                // TEK KARAR NOKTASI (ya_leaf_reason): eleme kurallari burada DEGIL, orada yasar.
                // Ucuncu bir kopya (etki olcumu) bu kurallardan ikisini kacirinca ilerleme
                // ekrani 5717, olcum paneli 5724 dosya diyordu.
                $__sebep = self::ya_leaf_reason( $p, $rel, $skip, $userEx, $backupsReal );
                if ( 'unreadable' === $__sebep ) { self::ya_note_unreadable( $rel ); continue; }
                if ( '' !== $__sebep ) { continue; }
                $out[] = [ $p, $rel ];
            }
        } catch ( \Throwable $e ) {
            // ⚠ BOŞ CATCH KAPATILDI: burada `catch ( \Throwable $e ) {}` vardı. Gezinme bir
            // izin hatasıyla kesilirse KISMİ liste, TAM liste gibi geri dönüyordu — yani
            // yedek sessizce eksik çıkıyor ve hiçbir yerde iz kalmıyordu. Artık kayda geçer
            // ve panele `walk_broken` olarak bildirilir.
            self::$ya_walk_broken++;
            self::$ya_unreadable_list[] = 'DIZIN GEZINMESI KESILDI: ' . $e->getMessage();
        }
        return $out;
    }

    /**
     * DB dökümü parti boyutu — SATIR SAYISI DEĞİL, BAYT BÜTÇESİ.
     *
     * NEDEN (canlı vaka, www.dospathermal.com, 2026-08-18→21): üç döküm yolunun üçü de
     * `$batch = 500` gibi SABİT bir satır sayısı kullanıyordu. Satır sayısı belleği
     * ölçmez: şişmiş bir `wp_options` değeri ya da serileştirilmiş `postmeta` blob'u
     * tek başına megabaytlarca olabilir. O sitede sonuç
     *   PHP Fatal error: Allowed memory size of 536870912 bytes exhausted
     *   in wp-includes/class-wpdb.php on line 2425
     * oldu ve yedek 5-6 saniyede, HER denemede aynı noktada öldü (18 ölçüm). Aynı
     * eklenti+PHP sürümüne sahip komşu sitede `db_dump peak=65 MB` ile sorunsuz geçiyor —
     * yani sorun kod değil, o tablonun SATIR BÜYÜKLÜĞÜYDÜ ve kod bunu hiç ölçmüyordu.
     *
     * ⚠ YÖN GÜVENLİ: bu fonksiyon partiyi yalnızca KÜÇÜLTÜR (`min` ile varsayılana
     * bağlıdır) ve `Avg_row_length` okunamazsa varsayılanı AYNEN döndürür. Ölçemediğimiz
     * bir durumda davranışı değiştirmek, ölçülmemiş bir iddiaya dayanarak risk almak olurdu.
     *
     * 8 MB hedef bilinçli: aşağıdaki döngülerde satırlar ÜÇ kez bellekte durur
     * (`$rows` + WordPress'in `$wpdb->last_result` kopyası + kaçışlanmış `$vals`), yani
     * 8 MB ham veri ≈ 24 MB tepe. 128 MB'lık sıkı limitlerde bile güvenli kalır.
     */
    private static function ya_db_batch_size( $table, $varsayilan = 500 ) {
        global $wpdb;
        $HEDEF_BAYT = 8 * 1024 * 1024;
        $ort = 0;
        try {
            $durum = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );
            if ( is_array( $durum ) && isset( $durum['Avg_row_length'] ) ) {
                $ort = (int) $durum['Avg_row_length'];
            }
        } catch ( \Throwable $e ) {
            $ort = 0;
        }
        if ( $ort <= 0 ) {
            return (int) $varsayilan;   // ÖLÇEMEDİK → davranış değişmez
        }
        $n = (int) floor( $HEDEF_BAYT / $ort );
        return max( 1, min( (int) $varsayilan, $n ) );
    }

    /**
     * ══ CORE-603 (denetim 2026-08-29): TABLO ile VIEW AYRIMI (client_agent ikizi) ═══════
     *
     * `SHOW TABLES` listesi VIEW'ları DA içerir. Döküm o adı tablo sanıp
     * `SHOW CREATE TABLE` sorar (MySQL `CREATE … VIEW` döner), ardından
     * `SELECT * FROM <view>` satırlarını `INSERT INTO <view>` olarak yazar. Geri yüklemede
     * `DROP TABLE IF EXISTS <view>` view'ı DÜŞÜRMEZ, `CREATE VIEW` çakışır ve çok tablolu
     * view'a `INSERT` başarısız olur. `ya_import_sqlgz()` ilk başarısız ifadede `break`
     * eder → veritabanı geri yüklemesi ORTADA DURUR ve geri alma yoktur.
     *
     * Bu, `client_agent/run.php :: ya_db_split_tables_views()` ile AYNI karardır —
     * iki motordan yalnız birini düzeltmek deponun kayıtlı "ikizi unutuldu" hatasıdır.
     *
     * @return array [ 'tables' => [...], 'views' => [...] ]
     */
    private static function ya_split_tables_views( $db = null ) {
        $wpdb = $db ? $db : $GLOBALS['wpdb'];
        $out = [ 'tables' => [], 'views' => [] ];
        // Hata bastirma: kisitli DB kullanicisinda WordPress hatayi DOGRUDAN CIKTIYA basar
        // ve REST yanitinin ortasindaki bir satir JSON'u BOZAR (bkz. ya_write_ddl_objects notu).
        $ya_prev_suppress = $wpdb->suppress_errors( true );
        $rows = $wpdb->get_results( 'SHOW FULL TABLES', ARRAY_N );
        if ( ! is_array( $rows ) || empty( $rows ) ) {
            // FAIL-OPEN: yetki/sürüm nedeniyle düşerse eski davranış — hiç yedek almamak,
            // view'ı tablo sanmaktan KÖTÜdür.
            $t = $wpdb->get_col( 'SHOW TABLES' );
            $out['tables'] = is_array( $t ) ? $t : [];
            $wpdb->suppress_errors( $ya_prev_suppress );
            return $out;
        }
        foreach ( $rows as $r ) {
            $ad = isset( $r[0] ) ? (string) $r[0] : '';
            if ( $ad === '' ) { continue; }
            $tur = isset( $r[1] ) ? strtoupper( (string) $r[1] ) : 'BASE TABLE';
            if ( strpos( $tur, 'VIEW' ) !== false ) { $out['views'][] = $ad; }
            else { $out['tables'][] = $ad; }
        }
        $wpdb->suppress_errors( $ya_prev_suppress );
        return $out;
    }

    /**
     * CORE-603 — `DEFINER=` yan tümcesini söker.
     *
     * Geri yükleme çoğu kez BAŞKA bir hosting hesabında/kullanıcı adıyla yapılır.
     * `DEFINER='eski'@'localhost'` taşıyan bir VIEW/TRIGGER/ROUTINE o sunucuda
     * "The user specified as a definer does not exist" ile reddedilir ve içe aktarıcı ilk
     * hatada durduğu için geri yükleme ORTADA KALIR.
     */
    private static function ya_ddl_strip_definer( $sql ) {
        $sql = preg_replace( '/\sDEFINER\s*=\s*`(?:[^`]|``)*`@`(?:[^`]|``)*`/i', '', (string) $sql );
        $sql = preg_replace( "/\sDEFINER\s*=\s*'(?:[^']|'')*'@'(?:[^']|'')*'/i", '', (string) $sql );
        $sql = preg_replace( '/\sDEFINER\s*=\s*CURRENT_USER(\s*\(\s*\))?/i', '', (string) $sql );
        return $sql;
    }

    /**
     * CORE-603 — bir DDL ifadesini TEK SATIRA indirger; indirgenemiyorsa `null`.
     *
     * NEDEN TEK SATIR: `ya_import_sqlgz()` ifadeleri "`;` ile biten SATIR" kuralıyla böler.
     * `BEGIN … END` gövdeli bir TRIGGER/ROUTINE çok satırlı yazılırsa gövdenin İÇİNDEKİ ilk
     * `;` ifadeyi ortadan böler ve geri yükleme o noktada SÖZDİZİMİ HATASIYLA DURUR — yani
     * "trigger'ı da yedekledik" iyileştirmesi geri yüklemeyi tamamen kırardı. (`DELIMITER`
     * yalnız `mysql` CLI'ın istemci tarafı kavramıdır; protokolde `BEGIN…END` TEK ifadedir.)
     *
     * Reddetme koşulları — "sessizce bozuk üretmektense atla ve SAY":
     *   · `--` / `#` satır yorumu tek satıra inince gövdenin geri kalanını yutar,
     *   · `/* … *​/` sürüm-koşullu olabilir (`/*!50003 …*​/`),
     *   · 500 KB üstü: içe aktarıcı `gzgets(…, 1048576)` okur, daha uzun satır BÖLÜNÜR.
     */
    private static function ya_ddl_one_line( $sql ) {
        $sql = (string) $sql;
        if ( $sql === '' ) { return null; }
        if ( strpos( $sql, '/*' ) !== false ) { return null; }
        if ( preg_match( '/(^|[\s(,;])(--[\s\r\n]|#)/', $sql ) ) { return null; }
        $tek = trim( preg_replace( '/\s*\r?\n\s*/', ' ', $sql ) );
        if ( $tek === '' ) { return null; }
        $tek = rtrim( $tek, "; \t" );
        if ( $tek === '' || strlen( $tek ) > 500000 ) { return null; }
        return $tek . ";\n";
    }

    /**
     * CORE-603 — TABLOLARDAN SONRA yazılan şema nesneleri: VIEW · TRIGGER · ROUTINE · EVENT.
     *
     * SIRA ZORUNLU: view bağlı olduğu tabloları, trigger sahibi tablosunu gerektirir; ayrıca
     * geri yüklemede her tablo `DROP TABLE` ile düşürülür ve MySQL tabloyla birlikte
     * TRIGGER'larını da siler → trigger'lar tüm tablolardan SONRA yazılmalıdır.
     *
     * Atlanan nesne SESSİZ KALMAZ: sayaçlar döndürülür ve `db_summary`'ye taşınır.
     *
     * @param callable $write_func tek argümanlı yazıcı
     * @return array sayaçlar
     */
    private static function ya_write_ddl_objects( $views, $write_func ) {
        global $wpdb;
        // ⚠ HATA BASTIRMA ZORUNLU: bu blok `SHOW TRIGGERS` / `SHOW PROCEDURE STATUS` /
        // `SHOW EVENTS` gibi YETKİ GEREKTİREBİLEN sorgular çalıştırıyor. Paylaşımlı
        // hosting'de DB kullanıcısının bu yetkileri olmayabilir ve `$wpdb->show_errors`
        // açıkken WordPress hatayı DOĞRUDAN ÇIKTIYA basar — bu bir REST yanıtının
        // ortasında olursa JSON BOZULUR ve panel "geçersiz yanıt" görür. Yani yetki
        // eksikliği, yedeği eksik bırakmakla kalmaz, TURU DÜŞÜRÜRDÜ.
        $ya_prev_suppress = $wpdb->suppress_errors( true );
        $z = [ 'views' => 0, 'views_skipped' => 0, 'triggers' => 0, 'triggers_skipped' => 0,
               'routines' => 0, 'routines_skipped' => 0, 'events' => 0, 'events_skipped' => 0 ];
        $q = function ( $ad ) { return '`' . str_replace( '`', '', (string) $ad ) . '`'; };
        $pick = function ( $row, $prefix ) {
            if ( ! is_array( $row ) ) { return null; }
            foreach ( $row as $k => $v ) {
                if ( stripos( (string) $k, $prefix ) === 0 ) { return ( $v === null ) ? null : (string) $v; }
            }
            return null;
        };

        // 1) VIEW — veri YOK, yalnız tanım.
        foreach ( (array) $views as $v ) {
            $row = $wpdb->get_row( 'SHOW CREATE VIEW ' . $q( $v ), ARRAY_A );
            $sql = $pick( $row, 'Create View' );
            $tek = ( $sql === null || $sql === '' ) ? null : self::ya_ddl_one_line( self::ya_ddl_strip_definer( $sql ) );
            if ( $tek === null ) { $z['views_skipped']++; continue; }
            // İKİ DROP: bu düzeltmeden ÖNCEKİ dökümler view'ı TABLO olarak yazmıştı;
            // o dökümden gelen sunucuda aynı adda GERÇEK bir tablo duruyor olabilir.
            $write_func( 'DROP VIEW IF EXISTS ' . $q( $v ) . ";\n" );
            $write_func( 'DROP TABLE IF EXISTS ' . $q( $v ) . ";\n" );
            $write_func( $tek );
            $z['views']++;
        }

        // 2) TRIGGER
        $trs = $wpdb->get_results( 'SHOW TRIGGERS', ARRAY_A );
        foreach ( (array) $trs as $tr ) {
            $tn = isset( $tr['Trigger'] ) ? (string) $tr['Trigger'] : '';
            if ( $tn === '' ) { continue; }
            $row = $wpdb->get_row( 'SHOW CREATE TRIGGER ' . $q( $tn ), ARRAY_A );
            $sql = $pick( $row, 'SQL Original Statement' );
            $tek = ( $sql === null || $sql === '' ) ? null : self::ya_ddl_one_line( self::ya_ddl_strip_definer( $sql ) );
            if ( $tek === null ) { $z['triggers_skipped']++; continue; }
            $write_func( 'DROP TRIGGER IF EXISTS ' . $q( $tn ) . ";\n" );
            $write_func( $tek );
            $z['triggers']++;
        }

        // 3) STORED PROCEDURE / FUNCTION
        foreach ( [ [ 'PROCEDURE', 'Create Procedure' ], [ 'FUNCTION', 'Create Function' ] ] as $rt ) {
            $liste = $wpdb->get_results( 'SHOW ' . $rt[0] . ' STATUS WHERE Db = DATABASE()', ARRAY_A );
            foreach ( (array) $liste as $rw ) {
                $rn = isset( $rw['Name'] ) ? (string) $rw['Name'] : '';
                if ( $rn === '' ) { continue; }
                $row = $wpdb->get_row( 'SHOW CREATE ' . $rt[0] . ' ' . $q( $rn ), ARRAY_A );
                $sql = $pick( $row, $rt[1] );
                $tek = ( $sql === null || $sql === '' ) ? null : self::ya_ddl_one_line( self::ya_ddl_strip_definer( $sql ) );
                if ( $tek === null ) { $z['routines_skipped']++; continue; }
                $write_func( 'DROP ' . $rt[0] . ' IF EXISTS ' . $q( $rn ) . ";\n" );
                $write_func( $tek );
                $z['routines']++;
            }
        }

        // 4) EVENT
        $evs = $wpdb->get_results( 'SHOW EVENTS WHERE Db = DATABASE()', ARRAY_A );
        foreach ( (array) $evs as $ev ) {
            $en = isset( $ev['Name'] ) ? (string) $ev['Name'] : '';
            if ( $en === '' ) { continue; }
            $row = $wpdb->get_row( 'SHOW CREATE EVENT ' . $q( $en ), ARRAY_A );
            $sql = $pick( $row, 'Create Event' );
            $tek = ( $sql === null || $sql === '' ) ? null : self::ya_ddl_one_line( self::ya_ddl_strip_definer( $sql ) );
            if ( $tek === null ) { $z['events_skipped']++; continue; }
            $write_func( 'DROP EVENT IF EXISTS ' . $q( $en ) . ";\n" );
            $write_func( $tek );
            $z['events']++;
        }
        $wpdb->suppress_errors( $ya_prev_suppress );   // onceki durumu AYNEN geri koy
        return $z;
    }

    private static function ya_dump_db_file( $path, $db = null ) {
        if ( ! function_exists( 'gzopen' ) ) { throw new \Exception( __( 'Sunucunuzda zlib (gzopen) kapalı — sıkıştırma yapılamıyor.', 'yedekalma' ) ); }
        $wpdb = $db ? $db : $GLOBALS['wpdb'];
        $is_gz = ( substr( $path, -3 ) === '.gz' );
        $fh = $is_gz ? @gzopen( $path, 'wb2' ) : @fopen( $path, 'w' );
        if ( ! $fh ) throw new \Exception( 'sql temp açılamadı' );
        @chmod( $path, 0600 );   // WP-007: ham döküm yalnız sahibine açık

        // WP-003 (denetim 2026-10-12): duz `.sql` dalinda `fwrite` donusu ATILIYORDU — disk/kota
        // dolunca kesik dokum "basarili" yedege giriyordu. Kisa yazim ANINDA dusurur (dokumun
        // kalanini bosuna okumayiz); `.gz` dali sonda damgayi geri okuyarak ayni karari verir.
        $write_func = function( $str ) use ( $fh, $is_gz ) {
            if ( $is_gz ) {
                gzwrite( $fh, $str );
            } else {
                $n = fwrite( $fh, $str );
                if ( false === $n || $n !== strlen( $str ) ) {
                    throw new \Exception( 'Veritabanı dökümü diske yazılamadı (kısa yazım: disk/kota dolu olabilir) — yedek TAMAMLANMADI.' );
                }
            }
        };

        // WP-3005: SET NAMES = satirlarin GERCEKTEN okundugu kume (ek DB'lerde kendi baglantisi).
        $write_func( "-- Yedekalma WP DB dump\n" . Yedekalma_Rest_Guard::DUMP_ESC_DAMGASI . "\nSET NAMES " . Yedekalma_Arsiv_Yardimci::dump_karakter_kumesi( $wpdb ) . ";\nSET FOREIGN_KEY_CHECKS=0;\n\n" );
        // CORE-603 (denetim 2026-08-29): VIEW'lar tablo listesinden AYRILIR — gerekçe
        // `ya_split_tables_views()` docblock'unda. `SHOW TABLES`'a geri dönmek, VIEW'lı her
        // veritabanında geri yüklemeyi ORTADA DURDURUR.
        $ya_inv  = self::ya_split_tables_views( $db );
        $tables  = $ya_inv['tables'];
        $ya_views = $ya_inv['views'];
        // BKP-802: dokum ozeti sayaclari. `source_tables` KAYNAKTAKI tablo sayisidir ve
        // dokum baslamadan ONCE alinir — sonradan alinsaydi "dokemedigimiz tablo" hic
        // gorunmezdi (payda, pay ile birlikte kuculurdu).
        $ya_src_tables = is_array( $tables ) ? count( $tables ) : 0;
        $ya_dumped_tables = 0;
        $ya_dumped_rows = 0;
        $ya_skipped_tables = [];
        foreach ( (array) $tables as $table ) {
            $create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
            if ( ! $create || ! isset( $create[1] ) ) {
                // ATLANAN TABLO SESSIZ KALMAZ: `SHOW CREATE TABLE` bozuk/erisilemez tabloda
                // bos doner ve eski kod `continue` ile gecip gidiyordu. O tablo yedekte YOK
                // ama yedek "basarili" sayiliyordu.
                if ( count( $ya_skipped_tables ) < 10 ) { $ya_skipped_tables[] = (string) $table; }
                continue;
            }
            $ya_dumped_tables++;
            $write_func( "DROP TABLE IF EXISTS `{$table}`;\n" . $create[1] . ";\n\n" );

            $keys = $wpdb->get_results( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
            Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $keys, $table );   // WP-511
            $__pkCols = self::ya_pk_sutunlari( $keys );
            $pk = ( count( $__pkCols ) === 1 ) ? $__pkCols[0] : null;   // keyset yalniz TEK sutunda
            $__pkOrder = self::ya_pk_order_by( $__pkCols );             // WP-851: bilesik PK'de SIRA
            // Parti BAYT bütçesine göre — SINIF KARDEŞİ, aynı kusur buradaydı da.
            $batch = self::ya_db_batch_size( $table, 500 );

            // ── DB ZARARLI TARAMA (Stage 2) ──
            // Enjekte JS/PHP (spam/redirect/skimmer) klasik olarak posts/options/comments/meta
            // tablolarında (post_content, option_value…) yaşar. Yalnız bu yüksek-riskli tablolarda
            // satır değerlerini imzalarla tarar → bulgular upload-complete'in 'malware' alanıyla
            // panele gider; panel scan_db/scan_files toggle'ıyla SUNUCU TARAFINDA kapıyı yapar.
            // Salt-okunur + try/catch ile sarılı → dump'ı ASLA etkilemez.
            $scanTbl = (bool) preg_match( '/(posts|postmeta|options|comments|commentmeta|termmeta|usermeta)$/i', (string) $table );
            if ( $scanTbl ) { self::$ya_malware['scanned']++; }

            if ( $pk ) {
                $last_pk = null;
                do {
                    if ( $last_pk === null ) {
                        $rows = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY `{$pk}` ASC LIMIT {$batch}", ARRAY_A );
                    } else {
                        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE `{$pk}` > %s ORDER BY `{$pk}` ASC LIMIT %d", $last_pk, $batch ), ARRAY_A );
                    }
                    Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $rows, $table );   // WP-511
                    $n = is_array( $rows ) ? count( $rows ) : 0;
                    foreach ( (array) $rows as $row ) {
                        $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                        $vals = [];
                        foreach ( $row as $v ) {
                            $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                        }
                        $write_func( "INSERT INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                        $ya_dumped_rows++;   // BKP-802
                        if ( $scanTbl ) { try { self::ya_scan_db_row( (string) $table, $row ); } catch ( \Throwable $e ) {} }
                    }
                    if ( $n > 0 ) {
                        $last_pk = $rows[ $n - 1 ][ $pk ];
                    }
                    // SINIF KARDEŞİ: WordPress partiyi `$wpdb->last_result` içinde İKİNCİ
                    // kez tutar. Üç döküm yolunun ÜÇÜNE de eklendi — yalnız birine eklemek
                    // bu deponun "bir dalda düzeltildi, ikizinde unutuldu" hatası olurdu.
                    unset( $rows );
                    $wpdb->flush();
                } while ( $n === $batch );
            } elseif ( $__pkOrder === '' ) {
                // ══ WP-273 (denetim 2026-09-25): WP-114'ÜN İKİZİ BURAYA TAŞINMAMIŞTI ═══════
                // `ya_pk_order_by()` PRIMARY KEY hiç yoksa BOŞ DİZE döner ve aşağıdaki
                // sayfalama `ORDER BY`SIZ bir `LIMIT offset,N` haline geliyordu. MySQL sırasız
                // `LIMIT` için HİÇBİR kararlılık garantisi vermez: iki sayfa AYRI sorgudur,
                // aralarında tabloya yazma olursa (ya da optimizasyon planı değişirse) satırlar
                // ATLANIR ya da İKİ KEZ yazılır → SESSİZCE EKSİK DÖKÜM. `ya_dumped_rows`
                // YAZILAN satırı saydığı için panel bunu GÖREMEZ.
                //
                // ÖLÜ KOD DEĞİL, ÜRETİM YOLU: `Db_Extra::parcali_dokum()` → `dump_index()` →
                // `ya_dump_db_file_public()` → buraya. Yani müşterinin Pro "Veritabanı"
                // sekmesinde tanımladığı EK VERİTABANLARI bu kararsız yolla dökülüyordu.
                // PK'siz tablolar eklenti/log/analytics tablolarında yaygındır ve genelde
                // EN BÜYÜK tablolardır.
                //
                // Çözüm parçalı koldaki WP-114 ile BİREBİR (o da `client_agent` CORE-602'den
                // alınmıştı): sayfalama YASAK → tablo TEK SORGUDA, satır satır akıtılarak TAM
                // dökülür. Bütçe bilerek aşılabilir; eksik veri riskine karşı birkaç saniye
                // ucuzdur. Satır satır akıtma (`MYSQLI_USE_RESULT`) ŞART: PK'siz tablolar
                // büyük olabilir, tüm sonucu belleğe almak OOM riskidir.
                // ⚠ Akıtma açıkken AYNI bağlantıda başka sorgu çalıştırılamaz — döngü gövdesi
                //   yalnız dosyaya yazar ve salt-okunur tarama yapar, sorgu AÇMAZ.
                $__res = ( isset( $wpdb->dbh ) && $wpdb->dbh instanceof \mysqli )
                    ? @mysqli_query( $wpdb->dbh, "SELECT * FROM `{$table}`", MYSQLI_USE_RESULT )
                    : null;
                if ( $__res ) {
                    while ( $row = @mysqli_fetch_assoc( $__res ) ) {
                        $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                        $vals = [];
                        foreach ( $row as $v ) {
                            $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                        }
                        $write_func( "INSERT INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                        $ya_dumped_rows++;   // BKP-802
                        if ( $scanTbl ) { try { self::ya_scan_db_row( (string) $table, $row ); } catch ( \Throwable $e ) {} }
                    }
                    // WP-511: `fetch` hatasi `false` doner ve dongu "tablo bitti" sanir — errno FREE'den ONCE okunur,
                    // istisna FREE'den SONRA atilir (yoksa ayni baglantidaki sonraki sorgu "out of sync" duser).
                    $__akisHata = null;
                    try { Yedekalma_Rest_Guard::akis_kontrol( $wpdb->dbh, $table ); } catch ( \Exception $__e ) { $__akisHata = $__e; }
                    @mysqli_free_result( $__res );
                    if ( $__akisHata ) { throw $__akisHata; }
                } else {
                    // Akıtma kurulamadı (mysqli yok / sorgu reddedildi): TEK SEFERDE oku.
                    // Yine sayfalama YOK — eksik dökümdense bellek riski.
                    $rows = $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
                    Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $rows, $table );   // WP-511
                    foreach ( (array) $rows as $row ) {
                        $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                        $vals = [];
                        foreach ( $row as $v ) {
                            $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                        }
                        $write_func( "INSERT INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                        $ya_dumped_rows++;   // BKP-802
                        if ( $scanTbl ) { try { self::ya_scan_db_row( (string) $table, $row ); } catch ( \Throwable $e ) {} }
                    }
                    unset( $rows );
                }
                $wpdb->flush();
            } else {
                $offset = 0;
                do {
                    // WP-273: buraya YALNIZ `$__pkOrder !== ''` iken gelinir — yani sayfalama
                    // DAİMA kararlı bir sıraya (bileşik PK) dayanır. Anahtarsız tablo yukarıdaki
                    // akıtma dalına gider; bu koşulu kaldırmak sessiz eksik dökümü geri getirir.
                    $rows = $wpdb->get_results( "SELECT * FROM `{$table}`{$__pkOrder} LIMIT {$offset}, {$batch}", ARRAY_A );
                    Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $rows, $table );   // WP-511
                    $n = is_array( $rows ) ? count( $rows ) : 0;
                    foreach ( (array) $rows as $row ) {
                        $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                        $vals = [];
                        foreach ( $row as $v ) {
                            $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                        }
                        $write_func( "INSERT INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                        $ya_dumped_rows++;   // BKP-802
                        if ( $scanTbl ) { try { self::ya_scan_db_row( (string) $table, $row ); } catch ( \Throwable $e ) {} }
                    }
                    $offset += $batch;
                    // SINIF KARDEŞİ: WordPress partiyi `$wpdb->last_result` içinde İKİNCİ
                    // kez tutar. Üç döküm yolunun ÜÇÜNE de eklendi — yalnız birine eklemek
                    // bu deponun "bir dalda düzeltildi, ikizinde unutuldu" hatası olurdu.
                    unset( $rows );
                    $wpdb->flush();
                } while ( $n === $batch );
            }
            $write_func( "\n" );
        }
        // ── CORE-603: ŞEMA NESNELERİ — TÜM TABLOLARDAN SONRA, footer'dan ÖNCE ───────────
        // VIEW · TRIGGER · ROUTINE · EVENT. Bu aralığın dışına taşınırsa view kendi
        // tablolarından önce oluşturulmaya çalışılır ve trigger'lar `DROP TABLE` ile silinir.
        $ya_ddl = self::ya_write_ddl_objects( $ya_views, $write_func );
        if ( array_sum( $ya_ddl ) > 0 ) {
            $write_func( '-- YEDEKALMA_DUMP_OBJECTS VIEWS=' . (int) $ya_ddl['views'] . '/' . (int) ( $ya_ddl['views'] + $ya_ddl['views_skipped'] )
                . ' TRIGGERS=' . (int) $ya_ddl['triggers'] . '/' . (int) ( $ya_ddl['triggers'] + $ya_ddl['triggers_skipped'] )
                . ' ROUTINES=' . (int) $ya_ddl['routines'] . '/' . (int) ( $ya_ddl['routines'] + $ya_ddl['routines_skipped'] )
                . ' EVENTS=' . (int) $ya_ddl['events'] . '/' . (int) ( $ya_ddl['events'] + $ya_ddl['events_skipped'] ) . "\n" );
        }
        $write_func( "SET FOREIGN_KEY_CHECKS=1;\n-- YEDEKALMA_DUMP_COMPLETE\n" );

        // === BKP-802: OZETI KAYDET ==================================================
        // `snapshot => false`: WP dokumu tek bir REPEATABLE READ islemi icinde KOSMUYOR
        // (wpdb baglantisi paylasimli ve dokum uzun surer). Tutarli anlik goruntu
        // GARANTISI VERILEMEZ ve bunu `true` yazmak, olmayan bir guvenceyi ilan etmek
        // olurdu — `client_agent`in parcali yolu da ayni sebeple `false` bildiriyor.
        self::$ya_db_summary = [
            'tables'        => $ya_dumped_tables,
            'rows'          => $ya_dumped_rows,
            'source_tables' => $ya_src_tables,
            'skipped'       => count( $ya_skipped_tables ),
            'skipped_list'  => $ya_skipped_tables,
            'snapshot'      => false,
        ];
        // CORE-603: atlanan şema nesnesi SESSİZ KALMAZ — panel bilmediği anahtarı yok sayar.
        foreach ( $ya_ddl as $__k => $__v ) { self::$ya_db_summary[ 'obj_' . $__k ] = (int) $__v; }

        if ( $is_gz ) {
            $__kapandi = @gzclose( $fh );
            // WP-3003 sinif kardesi: tek istekli dokum de GERI OKUNUR. Disk/kota dolunca
            // `gzwrite` sessizce kisa yazar; damgasiz dokum arsive girmemeli (fail-closed:
            // ana yolda yedek duser, ek DB'de `dump_failed` olarak BEYAN edilir).
            if ( false === $__kapandi || ! Yedekalma_Arsiv_Yardimci::gz_dokum_tamam( $path ) ) {
                throw new \Exception( 'Veritabanı dökümü EKSİK yazıldı (tamamlanma damgası geri okunamadı) — disk/kota alanını kontrol edin.' );
            }
        } else {
            // WP-003: kapanis (son tamponun diske inmesi) ve damga GERI OKUNUR — `.gz` daliyla ayni
            // fail-closed karar. Uc cagiran (wp-admin, WP-Cron, Pro) bu dokumu arsive koyuyor.
            $__kapandi = @fclose( $fh );
            if ( false === $__kapandi || ! Yedekalma_Arsiv_Yardimci::duz_dokum_tamam( $path ) ) {
                throw new \Exception( 'Veritabanı dökümü EKSİK yazıldı (tamamlanma damgası geri okunamadı) — disk/kota alanını kontrol edin.' );
            }
        }
    }

    /**
     * WP-3003: parcali dokumde yeni bir dilim eklemeden ONCE dosyayi dogrulanmis sona hizala.
     * @return bool true = kaldigi yerden devam · false = dokum BASTAN alindi (durum sifirlandi)
     */
    private static function ya_chunk_gz_hazirla( &$st, $sqlFile ) {
        if ( ! isset( $st['db_gz_ok_boy'] ) ) { return true; }   // 1.65.4 oncesi baslamis kosu
        $r = Yedekalma_Arsiv_Yardimci::gz_kuyruk_kirp( $sqlFile, (int) $st['db_gz_ok_boy'] );
        if ( 'ok' === $r ) { return true; }
        if ( 'kirpildi' === $r ) { $st['db_gz_kirpilan'] = (int) ( isset( $st['db_gz_kirpilan'] ) ? $st['db_gz_kirpilan'] : 0 ) + 1; return true; }
        self::ya_chunk_db_bastan( $st, $sqlFile, 'dosya dogrulanmis sondan kisa ya da kirpilamadi (' . $r . ')' );
        return false;
    }

    /** WP-3003: [db_gz_ok_boy, dosya sonu) tek ve eksiksiz uye mi (footer'da damga da)? */
    private static function ya_chunk_gz_uye_tamam( &$st, $sqlFile, $kapandi, $damga ) {
        if ( ! isset( $st['db_gz_ok_boy'] ) ) { return true; }   // olcu tabani yok: eski davranis
        clearstatcache( true, $sqlFile );
        $son = (int) @filesize( $sqlFile );
        $v = Yedekalma_Arsiv_Yardimci::gz_uye_dogrula( $sqlFile, (int) $st['db_gz_ok_boy'], $son );
        if ( null === $v['ok'] ) {
            // OLCEMEDIM (inflate yok): dilimde karar verilemez; footer'da modul ikizinin
            // tam gecisi (damga aramasi) yapilir — "olcemedim" TEMIZ sayilmaz.
            $ok = $damga ? Yedekalma_Arsiv_Yardimci::gz_damga_var( $sqlFile ) : true;
        } else {
            // WP-104 (denetim 2026-10-14): damga serbest strpos ile değil SATIR BAŞINDA aranır (WP-005).
            $ok = $v['ok'] && ( ! $damga || Yedekalma_Arsiv_Yardimci::dump_damga_satirda_mi( "\n" . $v['kuyruk'] ) );
        }
        if ( false === $kapandi ) { $ok = false; }
        if ( $ok ) { $st['db_gz_ok_boy'] = $son; unset( $st['db_gz_hata'] ); }   // sayac ARDISIK hatayi sayar
        return $ok;
    }

    /** WP-3003: dogrulanamayan dilimi kirp, durumu dilim oncesine dondur; 3 ust uste → hata. */
    private static function ya_chunk_gz_geri_al( $once, $st, $sqlFile, $stateKey ) {
        $hata = (int) ( isset( $st['db_gz_hata'] ) ? $st['db_gz_hata'] : 0 ) + 1;
        $once['db_gz_hata'] = $hata;
        if ( ! in_array( Yedekalma_Arsiv_Yardimci::gz_kuyruk_kirp( $sqlFile, (int) $once['db_gz_ok_boy'] ), [ 'ok', 'kirpildi' ], true ) ) {
            self::ya_chunk_db_bastan( $once, $sqlFile, 'dogrulanamayan dilim kirpilamadi' );
        }
        if ( $hata >= 3 ) {
            set_transient( $stateKey, $once, 7200 );   // sayac kalici: sonraki cagri da reddeder
            throw new \Exception( 'Veritabanı dökümü ÜÇ denemede de doğrulanamadı (gzip akışı eksik yazılıyor) — bozuk döküm YÜKLENMEDİ. Hosting disk/kota alanınızı kontrol edin.' );
        }
        return $once;
    }

    /** WP-3003: dokumu BASTAN al (kaldigi yerden devam guvenli degil). */
    private static function ya_chunk_db_bastan( &$st, $sqlFile, $neden ) {
        $n = (int) ( isset( $st['db_gz_bastan'] ) ? $st['db_gz_bastan'] : 0 ) + 1;
        if ( $n > 3 ) {
            throw new \Exception( 'Veritabanı dökümü üç kez baştan alındı ve yine eksik kaldı (' . $neden . ') — bozuk döküm YÜKLENMEDİ. Hosting disk/kota alanınızı kontrol edin.' );
        }
        if ( ! function_exists( 'gzopen' ) ) { throw new \Exception( __( 'Sunucunuzda zlib (gzopen) kapalı — sıkıştırma yapılamıyor.', 'yedekalma' ) ); }
        $fh = @gzopen( $sqlFile, 'wb2' );
        if ( ! $fh ) { throw new \Exception( 'sql dosyası açılamadı' ); }
        gzwrite( $fh, "-- Yedekalma WP DB dump\n" . Yedekalma_Rest_Guard::DUMP_ESC_DAMGASI . "\nSET NAMES " . Yedekalma_Arsiv_Yardimci::dump_karakter_kumesi( $GLOBALS['wpdb'] ) . ";\nSET FOREIGN_KEY_CHECKS=0;\n\n" );
        @gzclose( $fh );
        clearstatcache( true, $sqlFile );
        $st['db_gz_ok_boy'] = (int) @filesize( $sqlFile );
        $st['db_gz_bastan'] = $n;
        $st['db_ti'] = 0; $st['db_last_pk'] = null;
        $st['db_dumped_tables'] = 0; $st['db_dumped_rows'] = 0; $st['db_skipped_tables'] = [];
        unset( $st['db_created'], $st['db_offset'], $st['db_footer'] );
    }

    /** Birleşik zip: ABSPATH dosyaları (kökte) + database_backup.sql (kökte). Agent ile aynı yapı. */
    /** Virüs tarama sonucu (zip kurulurken doldurulur). upload-complete'e gönderilir; backend paywall yapar. */
    private static $ya_malware = [ 'status' => 'not_scanned', 'files' => [], 'count' => 0, 'scanned' => 0 ];

    /** Dosya manifesti (zip kurulurken). Panel önizleme/gezinme için → backend backup_file_index. */
    private static $ya_manifest = [];

    /**
     * === BKP-802 (denetim 2026-08-22): IKI DOGRULAMA KATMANI BU KANALDA KORDU =========
     * `grep -rn "'md5'|db_summary|source_tables" plugin/wordpress/` -> 0 eslesme (1.59.5).
     * Sonuc, canli olcumle (78 tamamlanmis yedek):
     *   database : unknown=61  ok=11  na=5     (unknown kodu: db_no_report=61)
     *   content_md5 dolu: 11/78
     * Yani mig 344'un getirdigi katmanlardan IKISI, WP kanalindan gelen her yedekte
     * KALICI OLARAK olcemiyordu:
     *   · `database` daima `unknown` — ustelik mesaji "Modul tablo/satir sayisi bildirmedi
     *     (eski surum)" diyor ve surum EN GUNCEL. Operatoru YANLIS TESHISE yonlendiriyor.
     *   · `integrity` uctan uca md5 karsilastirmasini ASLA yapamiyor; 2. duzeye
     *     (saglayicinin md5'inin DEGISMEMIS olmasi) dusuyor. O duzey, bozuk/kesik bir
     *     YUKLEMEYI yakalayamaz — yalnizca sonradan uzerine yazilmayi yakalar.
     */

    /** Arsivin md5'i — SIFRELEMEDEN SONRA hesaplanir (panelin indirdigi bayt kumesi budur). */
    private static $ya_md5 = '';

    /**
     * DB dokum ozeti (tables/rows/skipped/source_tables). `client_agent` ile AYNI anahtarlar —
     * panel iki istemciyi tek kodla okur.
     * `source_tables`: veritabaninda KAC tablo VAR · `tables`: kacini dokebildik.
     * Ikisinin farki "sessizce eksik dokum"un tek olculebilir isaretidir.
     */
    private static $ya_db_summary = [];

    /**
     * BKP-103/BKP-106 (denetim 2026-08-16): arşive EKLENEMEYEN dosya sayacı.
     * `addFile()` false döndüğünde (izin, I/O, kopyalama sırasında silinme) dosya arşive
     * girmez ve — artık — manifeste de yazılmaz. Ama sessiz kalmamalı: yedek geçerli olsa
     * bile EKSİKTİR ve bu yalnızca geri yükleme günü fark edilirse çok geç olur.
     * Sayaç upload-complete gövdesine `diag` altında gider ve faz log satırında görünür.
     */
    private static $ya_add_failed = 0;
    private static $ya_add_failed_list = [];

    /**
     * ══ WP-603 (denetim 2026-08-29): PARÇASIZ DALIN E-POSTA SINIRI BEYAN EDİLİR ══════════
     * `ya_build_full_zip()` (doğrudan dal) IMAP fazından HİÇ geçmez — yalnız dosya + DB +
     * artımlı işaretçi yazar. `component=all` isteği bu daldan geçtiğinde, MAIL HESABI
     * TANIMLI olsa bile e-posta arşive girmez ve yedek yine `completed` damgası alırdı;
     * yani aynı `all` isteği hangi daldan geçtiğine göre FARKLI İÇERİKLİ arşiv üretiyordu
     * (profil DEĞİŞMEZ #4 ihlali). Bu statik, o sınırı gövdeye taşır: panel `mail_skipped`
     * görür ve kapsama eksikliği ÖLÇÜLEBİLİR olur. Boşaltırsan eksiklik yine sessizleşir.
     */
    private static $ya_mail_skipped = [];

    /**
     * ═══ OKUNAMAYAN DOSYA/DİZİN ARTIK SAYILIYOR (2026-08-17) ═══
     *
     * Dosya toplama döngülerinde iki satır vardı:
     *     if ( ! @is_readable( $p ) ) continue;      // sayaç YOK, rapor YOK
     *     } catch ( \Throwable $e ) {}               // gezinme patlarsa KISMİ liste TAM sanılır
     *
     * Yani izin hatası / açılamayan mount / kota yüzünden okunamayan bir dosya ya da bütün bir
     * klasör, yedeğe HİÇ girmediği hâlde hiçbir yere iz bırakmıyordu. Yedek "✓ tamamlandı"
     * damgası alıyor, müşteri eksikliği ancak GERİ YÜKLERKEN öğreniyordu.
     *
     * `client_agent` bunu zaten `dir_unreadable` olarak sayıp panele bildiriyordu; eklenti
     * ikizinde bu YOKTU (klasik "tekil düzeltme, sınıfsal hata"). Panel de alanı okumuyordu —
     * o taraf da aynı gün düzeltildi (BKP-106).
     */
    private static $ya_unreadable = 0;
    private static $ya_unreadable_list = [];
    /**
     * WP-701 (denetim 2026-09-03): DİZİN düzeyi okunamama sayacı.
     * `ya_note_unreadable()` yalnız DOSYA için çağrılıyordu; `$ya_walk_broken` ise yalnız
     * dış `catch`te artıyordu ama `CATCH_GET_CHILD` tam olarak o istisnanın sızmasını
     * engelliyor. Sonuç: açılamayan bir klasörün TÜM alt ağacı yedekten sessizce düşüyor,
     * `diag.dir_unreadable` 0 kalıyor ve yedek `completed` damgalanıyordu. Panel bu
     * eksikliği bildirmek için YAZILMIŞTI (BackupCoverageService.php:75) ama WordPress
     * domainlerinde alanı besleyen kod olmadığı için o uyarı ÖLÜYDÜ.
     * Modülde çözüm ZATEN vardı (`client_agent/run.php` `Ya_Backup_Walker`, BKP-510);
     * ikizine taşınmamıştı.
     */
    public static function ya_dizin_okunamadi( $yol ) {
        self::$ya_unreadable++;
        if ( count( self::$ya_unreadable_list ) < 50 ) {
            self::$ya_unreadable_list[] = (string) $yol;
        }
    }
    /** Dizin gezinmesi istisna ile kesildi mi (liste EKSİK olabilir)? */
    private static $ya_walk_broken = 0;
    /**
     * WP-920: katı kip (ZipArchive::CHECKCONS) reddetti ama gevşek kip girdileri okuyabildi.
     * Parçalı yolun taşıyıcısı `$st['zip_strict_failed']`; doğrudan/fan-out yolununki budur.
     * İki kol AYNI alanı üretmek zorunda — biri ölçüp göndermezse aynı arşiv iki yoldan
     * farklı teşhis üretir.
     */
    private static $ya_strict_failed = 0;

    /** Okunamayan bir yaprağı kaydeder (liste sınırlı — bellek şişmesin). */
    private static function ya_note_unreadable( $rel ) {
        self::$ya_unreadable++;
        if ( count( self::$ya_unreadable_list ) < 50 ) {
            self::$ya_unreadable_list[] = (string) $rel;
        }
    }

    /** Artımlı (diferansiyel) dosya yedeği durumu (zip kurulurken doldurulur). */
    private static $ya_is_incremental = 0;
    private static $ya_inc_parent = 0;
    /** WP-103: son `ya_tempfile()` reddinin gerekçesi (ham_dokum_dizini istisna metni). */
    private static $ya_tempfile_hata = '';
    // ── BKP-514 (denetim 2026-08-18): "ARTIMLI REJİM AÇIK MI" — is_incremental'DAN FARKLI ──
    // `is_incremental` = BU koşu bir fark yedeği mi (temel bulundu mu). `incremental_enabled`
    // = domain "Sadece değişenler" rejiminde mi. Backend klasör kararını İKİNCİSİNE göre verir
    // (UploadTicketService: `$chainFolder = incremental_enabled ? 'sadece-degisenler' : null`),
    // çünkü zincirin İLK yedeği (seed) tam yedektir ama yine o klasöre girmelidir.
    // Eklenti bu alanı HİÇ göndermiyordu → WordPress kopyaları `sadece-degisenler/` klasörüne
    // ASLA düşmüyordu: aynı domainin modül kopyaları zincir klasöründe, WP kopyaları
    // `tam_yedek/` altında birikiyordu. client_agent/run.php bunu her bilette gönderiyor.
    private static $ya_inc_enabled = 0;
    private static $ya_deleted = [];
    // DB tarama dedup: aynı tablo+tehdit yalnızca bir kez raporlanır (100k satır → 1 bulgu).
    private static $ya_db_scan_seen = [];

    /**
     * Birleşik zararlı yazılım imza tablosu — TEK KAYNAK.
     * Üç tarayıcı da (yedek-akış, ya_scan_file, admin arayüz taraması) bunu kullanır;
     * böylece imzalar tek yerden güncellenir ve tarayıcılar arasında parite korunur.
     * Biçim: regex => [ 'name' => makine-sluğu, 'label' => insan-okunur (TR) ].
     */
    public static function ya_signatures() {
        static $sigs = null;
        if ( $sigs !== null ) return $sigs;
        $sigs = [
            // ── Şifreli/gizlenmiş kod yürütme ──
            '/eval\s*\(\s*(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|convert_uudecode)\s*\(/i' => [ 'name' => 'obfuscated_eval', 'label' => 'Şifrelenmiş Kod Yürütme (eval + decode)' ],
            '/assert\s*\(\s*(base64_decode|gzinflate|str_rot13)\s*\(/i' => [ 'name' => 'obfuscated_assert', 'label' => 'Şifrelenmiş Kod Yürütme (assert + decode)' ],
            '/(eval|assert|passthru|shell_exec|system|preg_replace)\s*\(\s*[^)]*?base64_decode/i' => [ 'name' => 'base64_eval', 'label' => 'Base64 ile Gizlenmiş Kod Yürütme' ],
            '/(eval|assert|passthru|shell_exec|system|preg_replace)\s*\(\s*[^)]*?gzinflate/i' => [ 'name' => 'gzinflate_eval', 'label' => 'Sıkıştırılmış (gzinflate) Kod Yürütme' ],
            '/@\s*(eval|assert|passthru|shell_exec|system)\s*\(/i' => [ 'name' => 'silent_eval', 'label' => 'Sessiz Hata Yutan Kod Yürütme (@eval)' ],
            '/\bcreate_function\s*\(\s*[^,]*,\s*(?:\$_(?:POST|GET|REQUEST|COOKIE)|[^)]*(?:base64_decode|gzinflate|str_rot13))/i' => [ 'name' => 'create_function_eval', 'label' => 'create_function ile Dinamik Kod (eval eşdeğeri)' ],
            '/preg_replace\s*\(\s*[\'"][^\'"\n]{1,200}\/[a-z]*e[a-z]*[\'"]/i' => [ 'name' => 'preg_replace_e_modifier', 'label' => 'preg_replace /e Değiştiricisi (kod yürütme)' ],
            // ── Komut yürütme / web shell ──
            '/\b(system|shell_exec|passthru|popen|proc_open|exec)\s*\(\s*(base64_decode\s*\(|\$_(GET|POST|REQUEST|COOKIE))/i' => [ 'name' => 'cmd_from_input', 'label' => 'İstek Verisinden Komut Yürütme' ],
            '/(eval|assert|passthru|shell_exec|system|preg_replace)\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)/i' => [ 'name' => 'post_get_eval', 'label' => 'Şüpheli İstek Çalıştırma (POST/GET + eval)' ],
            // NOT: Buraya yalnızca BELİRLİ web shell aile adları girer. "webshell"/"backdoor"
            // gibi düz İngilizce kelimeler ÇIKARILDI — meşru güvenlik eklentilerinde, yorumlarda
            // ve dokümantasyonda geçtikleri için yanlış pozitif üretiyorlardı (gerçek shell'ler
            // zaten kendi aile adlarıyla — c99/r57/b374k/weevely — yakalanır).
            '/\b(c99shell|r57shell|wso[\s_]?shell|wso_version|c99_version|r57_shell|b374k|FilesMan|phpspy|madspot|weevely|cyberwarrior|Mr\.?Spy|safe_mode_bypass)\b/i' => [ 'name' => 'known_webshell', 'label' => 'Bilinen Web Shell / Backdoor İmzası' ],
            '/X5O!P%@AP\[4\\\\PZX54\(P\^\)7CC\)7\}\$EICAR-STANDARD-ANTIVIRUS-TEST-FILE/' => [ 'name' => 'eicar_test', 'label' => 'EICAR Antivirüs Test Dosyası' ],
            // Bilinen C2 / IOC göstergeleri (bu olayda gözlemlenen alan adları, IP ve dropper yolları).
            '/\b(?:c\d*\.zvo\d+\.xyz|c\d*\.icw\d+\.com|zvo\d+\.xyz|icw\d+\.com)\b|(?<![\d.])45\.11\.57\.159(?![\d.])|\/tmp\/socks5\.sh/i' => [ 'name' => 'known_c2_indicator', 'label' => 'Bilinen C2 / Zararlı Altyapı Göstergesi (IOC)' ],
            // NOT: 'pass'/'pwd'/'code' parametreleri ÇIKARILDI — normal giriş formları
            // ($_POST['pass']), doğrulama/kupon kodları ($_POST['code']) bunları meşru
            // kullanır ve yanlış pozitif üretiyordu. Yalnızca komut yürütmeye özgü
            // parametreler (cmd/exec/payload/execute) bırakıldı.
            '/\$_(GET|POST|REQUEST)\s*\[\s*[\'"](cmd|exec|payload|execute)[\'"]\s*\]/i' => [ 'name' => 'wp_admin_backdoors', 'label' => 'Web Shell Komut Parametresi' ],
            // ── Yetkisiz kullanıcı / yetki yükseltme ──
            // NOT: Düz `wp_create_user(` / `wp_insert_user(` / `wp_set_password(` / `add_cap(` /
            // `wp_roles(` / `grant_super_admin(` imzaları KALDIRILDI. Bunlar WordPress ÇEKİRDEĞİNİN
            // kendi kullanıcı/rol API'sidir; wp-includes/wp-admin (pluggable.php, user.php,
            // capabilities.php, class-wp-roles.php, user-edit.php…) ve her meşru üyelik eklentisi
            // bu fonksiyonları kullanır → neredeyse %100 yanlış pozitif (temiz çekirdek "tehdit"
            // görünüyordu). Gerçek gizli-yönetici enjeksiyonu, ham SQL imzalarıyla (aşağıdaki
            // db_object_user_injection / raw_sql_user_manipulation) zaten yakalanır.
            '/\$wpdb->(query|insert|update|replace)\s*\(\s*[\'"][^\'"]*(wp_users|wp_usermeta|wp_options)[^\'"]*(insert|update)/i' => [ 'name' => 'suspicious_db_manipulation', 'label' => 'Şüpheli Veritabanı Kullanıcı Müdahalesi' ],
            '/\b(mysqli_query|db_query|pdo->query|pdo->exec)\s*\(\s*.*(wp_users|wp_usermeta|wp_options)/i' => [ 'name' => 'raw_sql_user_manipulation', 'label' => 'Ham SQL ile Kullanıcı Tablosu Müdahalesi' ],
            // $wpdb-> WordPress'in meşru DB katmanıdır (çekirdek/eklentiler kullanır) → hariç tut;
            // ham $mysqli->query / $conn->query ile wp_users'a yazma = rogue admin enjektörü (.pset/.object).
            '/\$(?!wpdb\b)[a-zA-Z_]\w*\s*->\s*(?:query|exec|real_query|multi_query)\s*\(\s*[^;]{0,240}(?:INSERT\s+INTO|UPDATE|REPLACE\s+INTO)[^;]{0,80}(?:users|usermeta|options)\b/is' => [ 'name' => 'db_object_user_injection', 'label' => 'Nesne SQL ile Yönetici Enjeksiyonu (mysqli/PDO)' ],
            '/DB_(?:PASSWORD|USER)[\'"][^;]{0,400}(?:new\s+mysqli|mysqli_connect|new\s+PDO)/is' => [ 'name' => 'wpconfig_credential_harvest', 'label' => 'wp-config Kimlik Bilgisi Hırsızlığı + DB Bağlantısı' ],
            // NOT: `add_filter('determine_current_user'|'user_has_cap'|'role_has_cap')` imzası
            // KALDIRILDI. WordPress çekirdeği (default-filters.php) auth-cookie ve uygulama-parolası
            // doğrulamasını bu kancalarla bağlar; REST/güvenlik eklentileri de user_has_cap'e bağlanır
            // → temiz çekirdekte yanlış pozitif. Gerçek auth-bypass backdoor'ları gizleme/eval
            // imzalarıyla yakalanır.
            '/[\'"][0-9a-f]{32}[\'"]\s*===?\s*md5\s*\(|md5\s*\([^;]{0,80}\)\s*===?\s*[\'"][0-9a-f]{32}[\'"]/i' => [ 'name' => 'password_protected_shell', 'label' => 'Parola Korumalı Backdoor (sabit md5 hash doğrulama)' ],
            // ── Enjeksiyon / yönlendirme ──
            // Gizli iframe İMZASI: yalnızca HEM harici (http/https veya protokol-göreli //) bir src
            // HEM DE gizleyen stil (display:none / visibility:hidden / 0 boyut) taşıyan iframe.
            // Önceki hali sadece "gizli iframe" arıyordu → plupload (moxie.js, src="javascript:")
            // ve WP oEmbed (embed.php, src'siz gizli iframe) gibi MEŞRU kullanımları işaretliyordu.
            // Zararlı enjeksiyon ise gizli + HARİCİ kaynaklı yönlendirmedir.
            '/<iframe\b(?=[^>]*\bsrc\s*=\s*[\'"](?:https?:)?\/\/)(?=[^>]*\bstyle\s*=\s*[\'"][^\'"]*(?:display\s*:\s*none|visibility\s*:\s*hidden|width\s*:\s*0|height\s*:\s*0))[^>]*>/i' => [ 'name' => 'hidden_iframe_injection', 'label' => 'Gizli Yönlendirme (Hidden Iframe)' ],
            '/<script\s+[^>]*src\s*=\s*[\'"]https?:\/\/[a-z0-9\-]+\.(ru|su|cc|xyz|top|pw|gq|ga|cf|tk|ml)\//i' => [ 'name' => 'malicious_script_source', 'label' => 'Şüpheli Harici Zararlı Script Kaynağı' ],
            // ── .htaccess kötüye kullanımı ──
            '/auto_prepend_file|auto_append_file/i' => [ 'name' => 'htaccess_override', 'label' => 'Otomatik Dosya Ekleme (.htaccess sızıntısı)' ],
            '/(AddHandler|AddType)\s+application\/x-httpd-php/i' => [ 'name' => 'htaccess_php_handler', 'label' => 'htaccess İçi PHP Yürütücü Tanımı' ],
            // ── İndirici / uzak yükleyici ──
            '/\b(curl_exec|file_get_contents|wget|fetch)\s*\(\s*[\'"]https?:\/\/.*[\'"]\s*\)\s*;?\s*(file_put_contents|fwrite|fputs)/is' => [ 'name' => 'php_downloader', 'label' => 'Kod İndirici (Downloader Backdoor)' ],
            '/\btmpfile\s*\(\s*\)\s*;\s*(?:@?\s*)?fwrite\s*\(/i' => [ 'name' => 'remote_code_loader', 'label' => 'Uzak Kod Yükleyici (tmpfile + yürütme)' ],
            '/[\x27\x22]htt[\x27\x22]\s*\.\s*[\x27\x22]ps?:/i' => [ 'name' => 'string_split_url', 'label' => 'Parçalanmış URL ile Gizlenmiş Bağlantı' ],
            '/[\x27\x22]<[\x27\x22]\s*\.\s*[\x27\x22]\?p[\x27\x22]/i' => [ 'name' => 'string_split_php_tag', 'label' => 'Parçalanmış <?php Etiketi (dropper)' ],
            // ── Gizleme (obfuscation) teknikleri ──
            // NOT: /i KULLANMA — büyük/küçük harf duyarsızlıkta [A-Z]/[a-z] her harfe uyar ve
            // imza her require/include/eval'i (tüm WP çekirdeği) işaretler. Anahtar kelimeyi
            // harf-harf eşleyip aynı kelimede HEM büyük HEM küçük harf zorunlu kılarak yalnızca
            // gerçek karışık-harf gizlemesini (ReQuIrE, eVaL, pAck) yakalarız.
            // Lookahead: kelimede bir küçük harften SONRA bir büyük harf gelmeli → gerçek karışık-harf
            // gizlemesi (ReQuIrE, eVaL). Baş-harfi büyük İngilizce kelimeler (Include, Require) elenir.
            '/\b(?=\w*[a-z]\w*[A-Z])(?:[Rr][Ee][Qq][Uu][Ii][Rr][Ee](?:_[Oo][Nn][Cc][Ee])?|[Ii][Nn][Cc][Ll][Uu][Dd][Ee](?:_[Oo][Nn][Cc][Ee])?|[Ee][Vv][Aa][Ll]|[Aa][Ss][Ss][Ee][Rr][Tt]|[Pp][Aa][Cc][Kk])\b/' => [ 'name' => 'mixed_case_execution', 'label' => 'Karışık Harfli Gizli Kod Çalıştırma' ],
            '/chr\s*\(\s*ord\s*\(\s*[^)]+\s*\)\s*\^\s*[^)]+\s*\)/i' => [ 'name' => 'xor_decryption', 'label' => 'XOR Çözümleme ile Gizlenmiş Kod' ],
            '/(include|require)(?:_once)?\s*\(?\s*(\$[a-zA-Z0-9_]+)\s*\)?\s*;\s*(?:@?\s*)?(unlink|array_map)\s*\(\s*(?:[\x27\x22]unlink[\x27\x22]\s*,\s*array\s*\(\s*)?\2/i' => [ 'name' => 'dynamic_include_unlink', 'label' => 'Dinamik Yükleme ve Silme Sıralaması (Backdoor)' ],
            // NOT: `die|exit` çeşidi ÇIKARILDI — WP çekirdeği wp-settings.php `require $file; die`
            // gibi meşru bootstrap kalıpları taşıyor. Gerçek dropper dosyayı SİLER (unlink); o
            // yakalanmaya devam ediyor. Aynı-değişkenli include+unlink ayrıca dynamic_include_unlink
            // ile de yakalanır.
            '/\b(?:include|require)(?:_once)?\b\s*\(?\s*\$\w+\s*\)?\s*;\s*(?:@?\s*)?(?:unlink\s*\(|array_map\s*\(\s*[\x27\x22]unlink)/i' => [ 'name' => 'tmp_dropper_include', 'label' => 'Geçici Dosya Yükleyici (yaz → include → sil)' ],
            '/array_filter\s*\(\s*(?:array\s*\(|\[)[^;]{0,240}(?:sys_get_temp_dir|session_save_path|upload_tmp_dir)[^;]{0,240}(?:sys_get_temp_dir|session_save_path|upload_tmp_dir)/is' => [ 'name' => 'tmp_dir_enumeration', 'label' => 'Yazılabilir Geçici Dizin Taraması (dropper)' ],
            '/spl_autoload_register\s*\([^;]{0,200}(?:fwrite|fputs|file_put_contents|require|include)/is' => [ 'name' => 'spl_autoload_backdoor', 'label' => 'spl_autoload_register Kötüye Kullanımı (Backdoor)' ],
            '/(?:eval|assert|system|exec|passthru|shell_exec|include|require)\s*\(\s*(?:@?\s*)?(?:base64_decode\s*\(\s*|str_rot13\s*\(\s*|gzinflate\s*\(\s*)*\$_COOKIE/i' => [ 'name' => 'cookie_command_trigger', 'label' => 'Çerez Tetiklemeli Komut/Kod Yürütme' ],
            // NOT: `strrev` bu listeden ÇIKARILDI. strrev meşru bir string fonksiyonudur; getID3
            // (Lyrics3 etiketleri ters saklanır → strrev(substr(strrev()))) ve wp-admin/post.php
            // (son-eşleşme bulma: strrev(stristr(strrev()))) gibi ÇEKİRDEK dosyalarında normaldir.
            // Gerçek gizleme zinciri (base64_decode/gzinflate iç içe) yakalanmaya devam eder.
            '/\b(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|convert_uudecode)\s*\(\s*(?:[A-Za-z0-9_]+\s*\(\s*)?(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|convert_uudecode)\b/i' => [ 'name' => 'nested_obfuscation', 'label' => 'İç İçe Geçmiş Şifreleme/Gizleme' ],
            '/pack\s*\(\s*[\x27\x22]H\*[\x27\x22]\s*,\s*(?:\$[a-zA-Z0-9_]+|[\x27\x22]\d+[\x27\x22])\s*\.\s*/i' => [ 'name' => 'dynamic_pack_obfuscation', 'label' => 'pack("H*") ile Dinamik Kod Gizleme' ],
            '/\b(require|include)(?:_once)?\s*\(?\s*[\x27\x22][a-zA-Z0-9_\-\.][\x27\x22]\s*\.\s*[\x27\x22]/i' => [ 'name' => 'concatenated_require', 'label' => 'Parçalı Karakterlerle Dosya Yükleme' ],
            '/(?:[\x27\x22][0-9a-fx\\\\]{1,4}[\x27\x22]\s*(?:\/\*[^*]*\*\/|\/\/[^\n]*\n|#[^\n]*\n)?\s*\.\s*(?:\/\*[^*]*\*\/|\/\/[^\n]*\n|#[^\n]*\n)?\s*){3,}/is' => [ 'name' => 'comment_obfuscation', 'label' => 'Yorum Enjeksiyonlu Kod Gizleme (program.php tipi)' ],
            // NOT: `hex_inject` (art arda 8+ \xHH) imzası TAMAMEN KALDIRILDI. Uzunluk sezgisi
            // meşru ikili-veri tablolarını (sodium_compat kripto sabitleri, getID3 sihirli-bayt
            // tespiti \x89PNG…, SimplePie/html-api boşluk-bayt tabloları, compat-utf8) gerçek
            // gizlemeden AYIRAMAZ — çekirdek şifreleme/medya kütüphaneleri yüzlerce baytlık kesintisiz
            // \xHH dizisi içerir ve kötü amaçlıdan daha uzundur. Gerçek hex-payload'lar zaten
            // bir yürütme bağlamında (eval/assert + uzun satır) long_line ile yakalanır.
            // php_only: yalnızca PHP-tipi dosyalarda. Minified JS/CSS doğal olarak uzun satır içerir.
            '/(?:eval|assert|base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|convert_uudecode|create_function|shell_exec|passthru|system|preg_replace|chr)\s*\([^\n]{2000,}/i' => [ 'name' => 'long_line', 'label' => 'Aşırı Uzun Tek-Satır Payload (obfuscated)', 'php_only' => true ],
        ];
        return $sigs;
    }

    /** İçerik imzalı taraması yapılacak uzantılar. */
    public static function ya_scan_exts() {
        return [ 'php','phtml','php3','php4','php5','php7','phps','pht','phar','inc','js','html','htm','htaccess','ico','gif','sql','bak','old' ];
    }

    /**
     * Yürütülebilir ikili dosya mı? (ELF / PE-EXE / Mach-O sihirli baytları).
     * WordPress kök dizininde derlenmiş ikili = güçlü kötü amaçlı gösterge
     * (ör. Go tabanlı SOCKS/proxy botları, kripto madencileri).
     */
    private static function ya_is_executable_binary( $header ) {
        if ( $header === false || strlen( $header ) < 4 ) return false;
        $magic = substr( $header, 0, 4 );
        // ELF (Linux)
        if ( $magic === "\x7f\x45\x4c\x46" ) return true;
        // Mach-O (macOS) — 32/64 bit, big/little endian + fat/universal
        $macho = [ "\xfe\xed\xfa\xce", "\xfe\xed\xfa\xcf", "\xce\xfa\xed\xfe", "\xcf\xfa\xed\xfe", "\xca\xfe\xba\xbe" ];
        if ( in_array( $magic, $macho, true ) ) return true;
        // PE/DOS (Windows) — "MZ" başlığı
        if ( substr( $header, 0, 2 ) === "MZ" ) return true;
        return false;
    }

    /** Dosyanın ilk N baytı (ikili sihir & PHP-etiketi tespiti için tek okuma). */
    /**
     * WP-912: `$absPath` GERCEKTEN eklentinin bir kopyasinin icinde mi?
     *
     * Yol-sekli ("…/yedekalma/includes/…") tek basina KANIT DEGILDIR — o klasoru herkes
     * olusturabilir. Kopyanin kokunde eklentinin kendi bootstrap dosyasi ve onun WP eklenti
     * basligi aranir. Bu, mutlak bir kanit degil ama muafiyet esigini "klasor adini
     * bilmek"ten "eklenti dosyasini da koymak"a yukseltir; uploads yasagiyla birlikte
     * gosterilen istismar yolunu kapatir.
     *
     * @return bool
     */
    private static function ya_is_own_plugin_copy( $absPath ) {
        $yol = @realpath( $absPath );
        if ( false === $yol ) { $yol = (string) $absPath; }
        $yol = str_replace( chr( 92 ), '/', $yol );
        $poz = strripos( $yol, '/yedekalma/' );
        if ( false === $poz ) { return false; }
        $kok = substr( $yol, 0, $poz + 10 );   // '/yedekalma' dahil

        // (a) EKLENTI KODU ALANI: WP'nin kendi eklenti/guncelleme agaclari. YARIM birakilmis
        //     bir guncelleme kalintisinda `yedekalma.php` bulunmayabilir; oralarda yol yeter.
        //     (Bu daldan once uploads yasagi kosuyor — cagri yerine bakiniz.)
        if ( preg_match( '#(?:^|/)wp-content/(?:plugins|mu-plugins|upgrade|upgrade-temp-backup)/#i', $kok ) ) {
            return true;
        }
        // (b) DIGER HER YER (ör. `wp-content/sil/…`, elle birakilmis kopyalar): kopyanin
        //     kokunde eklentinin KENDI bootstrap dosyasi ve WP eklenti basligi bulunmali.
        //     Yol-sekli tek basina kanit degildir; o klasoru herkes olusturabilir.
        $imza = $kok . '/yedekalma.php';
        if ( ! @is_file( $imza ) ) { return false; }
        $bas = self::ya_file_header( $imza, 1024 );
        return ( is_string( $bas ) && false !== stripos( $bas, 'Plugin Name:' ) );
    }

    private static function ya_file_header( $absPath, $n = 512 ) {
        $fh = @fopen( $absPath, 'rb' );
        if ( ! $fh ) return false;
        $h = @fread( $fh, $n );
        @fclose( $fh );
        return $h;
    }

    /**
     * Şüpheli dosya adı: çift uzantı (kod.jpg) veya gizlenmiş yeniden adlandırma
     * (index.html_ gibi son karakteri değiştirilmiş çekirdek dosyalar).
     */
    private static function ya_suspicious_filename( $fn ) {
        // Çalıştırılabilir uzantı + zararsız görünümlü ikinci uzantı (polyglot yükleme)
        if ( preg_match( '/\.(?:php|phtml|php[3457]|phps|pht|phar|asp|aspx|jsp|exe|sh|pl|py|cgi)\.(?:jpg|jpeg|png|gif|bmp|ico|svg|webp|txt|log|csv|css|woff2?|ttf|eot|zip|rar|pdf|docx?|xlsx?)$/i', $fn ) ) {
            return true;
        }
        // Kod uzantısının sonuna eklenmiş gizleme karakteri: index.html_, wp-load.php~, x.inc.
        if ( preg_match( '/\.(?:php[3457]?|phtml|phar|pht|inc|html?|js)[._~\-]+$/i', $fn ) ) {
            return true;
        }
        return false;
    }

    /**
     * Bir dosyanın admin arayüzü taramasında toplanmaya değer olup olmadığı.
     * İçerik-taranabilir uzantılar + uzantısız dosyalar (ikili tespiti için) +
     * şüpheli adlar dahil edilir.
     */
    public static function ya_collect_eligible( $filename, $ext, $rel ) {
        if ( in_array( $ext, self::ya_scan_exts(), true ) ) return true;
        if ( $filename === '.htaccess' || $filename === '.env' ) return true;
        if ( $ext === '' ) return true;                       // uzantısız → ELF/ikili & script olabilir
        if ( self::ya_suspicious_filename( $filename ) ) return true;
        // Gizlenmiş dropper'lar rastgele uzantı kullanır (ör. .pset, .value). Bilinen ağır
        // medya/arşiv/belge türleri dışındaki her uzantı dahil edilir; içerik kapısı (ya_detect_file)
        // PHP olmayanları hızlıca eler.
        static $safeSkip = null;
        if ( $safeSkip === null ) {
            $safeSkip = [
                'jpg','jpeg','png','gif','webp','svg','bmp','tif','tiff','avif','heic',
                'mp3','mp4','avi','mov','wmv','flv','mkv','webm','ogg','wav','m4a','m4v',
                'woff','woff2','ttf','eot','otf',
                'zip','gz','tgz','bz2','xz','rar','7z','tar',
                'pdf','doc','docx','xls','xlsx','ppt','pptx','psd','ai','eps',
                'css','scss','less','map','json','xml','txt','md','csv','po','mo','pot','log','lock',
            ];
        }
        return ! in_array( $ext, $safeSkip, true );
    }

    /**
     * BİRLEŞİK TEK-DOSYA TEHDİT TESPİTİ — üç tarayıcının da ortak çekirdeği.
     * Dönüş:
     *   - false : dosya taramaya uygun değil (SAYILMAZ)
     *   - null  : incelendi, tehdit yok (taranan olarak sayılır)
     *   - array : tehdit bulundu → [ 'path', 'threat', 'label', 'pattern' ]
     */
    public static function ya_detect_file( $absPath, $rel ) {
        $ext = strtolower( pathinfo( $absPath, PATHINFO_EXTENSION ) );
        $fn  = basename( $absPath );
        $rel_clean = str_replace( '\\', '/', $rel );

        // Eklentinin KENDİ dosyalarını tehdit taramasından muaf tut (imza tablomuz
        // yüzünden kendini "webshell" olarak işaretlemesini önler). Yedeğe yine dahil edilir.
        if ( defined( 'YEDEKALMA_PLUGIN_DIR' ) ) {
            $selfReal = @realpath( YEDEKALMA_PLUGIN_DIR );
            $fileReal = @realpath( $absPath );
            if ( $selfReal && $fileReal && strpos( $fileReal, $selfReal ) === 0 ) return false;
        }
        // Ayrıca eklentinin KOPYALARINI da muaf tut. Aktif dizin (üstteki kontrol) dışında
        // eklenti dosyaları şuralarda da kalabilir ve imza tablomuz yüzünden kendini
        // "webshell/backdoor" olarak işaretliyordu (bu tekrar tekrar yaşandı):
        //   • wp-content/upgrade/yedekalma-<sürüm>/yedekalma/…  (WP güncelleme kalıntısı)
        //   • wp-content/sil/…/yedekalma/…                      (çöp/eski sürüm kopyası)
        //   • elle bırakılmış eski kopyalar
        // Eklenti iç yapımıza (yedekalma/{admin,includes,languages}/… veya kök yedekalma.php/
        // uninstall.php) uyan yolları KONUMDAN BAĞIMSIZ olarak taramadan çıkar.
        // ── WP-912 (denetim 2026-08-28): MUAFIYET ARTIK KONUMDAN BAGIMSIZ DEGIL ────────
        // Yukaridaki iki desen SAF YOL-SEKLI sinamasidir: `yedekalma/includes/` gecen HER
        // yolu, nerede olursa olsun taramadan cikariyordu. Yani saldirganin actigi
        // `wp-content/uploads/yedekalma/includes/shell.php` UC tarayicinin ucunden de muaf
        // kaliyor ve `scanned` sayacina bile girmiyordu — ustelik eklentinin KENDI
        // `php_in_uploads_folder` kurali (asagida) uploads'taki PHP'yi KRITIK sayiyor.
        // Muafiyetin mesru amaci "eklentinin baska yerde duran KOPYALARI" idi; o amac iki
        // ucuz sartla korunur: (a) uploads altinda mesru eklenti kopyasi YOKTUR,
        // (b) kopyanin kokunde eklentinin kendi imza dosyasi bulunmalidir.
        if ( preg_match( '#(?:^|/)yedekalma/(?:admin|includes|languages)/#i', $rel_clean )
             || preg_match( '#(?:^|/)yedekalma/(?:yedekalma|uninstall)\.php$#i', $rel_clean ) ) {
            if ( ! preg_match( '#(?:^|/)wp-content/uploads/#i', $rel_clean )
                 && self::ya_is_own_plugin_copy( $absPath ) ) {
                return false;
            }
        }

        // Başlığı tek seferde oku (ikili sihir baytları + PHP-etiketi kokusu için).
        $header = self::ya_file_header( $absPath, 512 );

        // 1) Yürütülebilir ikili (ELF/PE/Mach-O) — uzantıdan bağımsız.
        if ( self::ya_is_executable_binary( $header ) ) {
            return [ 'path' => $rel, 'threat' => 'executable_binary_in_webroot', 'label' => 'Web Kök Dizininde Yürütülebilir İkili (ELF/PE/Mach-O)', 'pattern' => 'Derlenmiş çalıştırılabilir dosya — olası proxy bot/madenci', 'severity' => 'critical' ];
        }

        // 2) Şüpheli/gizlenmiş dosya adı — uzantıdan bağımsız.
        if ( self::ya_suspicious_filename( $fn ) ) {
            return [ 'path' => $rel, 'threat' => 'suspicious_filename', 'label' => 'Şüpheli Dosya Adı (çift uzantı / gizlenmiş ad)', 'pattern' => $fn, 'severity' => 'critical' ];
        }

        // İçerik taraması için uzantı kapısı. Uzantısı beyaz-listede olmasa bile,
        // içeriği <?php / <?= ile başlıyorsa (gizlenmiş dropper, ör. .pset) yine taranır.
        $content_eligible = ( $ext !== '' && in_array( $ext, self::ya_scan_exts(), true ) ) || $fn === '.env';
        if ( ! $content_eligible && $header !== false && $header !== '' ) {
            $hl = strtolower( $header );
            if ( strpos( $hl, '<?php' ) !== false || strpos( $header, '<?=' ) !== false ) {
                $content_eligible = true;
            }
        }

        // 3) Uploads klasöründe PHP/çalıştırılabilir dosya.
        if ( preg_match( '/wp-content\/uploads\/.*\.(php|phtml|php3|php4|php5|php7|phps|pht|phar|inc)$/i', $rel_clean ) ) {
            return [ 'path' => $rel, 'threat' => 'php_in_uploads_folder', 'label' => 'Upload Klasöründe PHP Dosyası', 'pattern' => 'Uploads dizininde çalıştırılabilir kod dosyası', 'severity' => 'critical' ];
        }

        // 4) Kök dizinde hassas dosya sızıntısı + kayıt açığı denetimi.
        if ( strpos( $rel_clean, '/' ) === false ) {
            if ( preg_match( '/^wp-config\.(bak|old|save|txt|temp|tmp)$/i', $fn ) || $fn === '.env' || $ext === 'sql' ) {
                // Uyarı: gerçek bir sızıntı riski AMA kullanıcının kendi yedeği de olabilir → "şüpheli".
                return [ 'path' => $rel, 'threat' => 'sensitive_file_leak', 'label' => 'Hassas Veri / Yedek Sızıntısı', 'pattern' => $fn, 'severity' => 'suspicious' ];
            }
            if ( $fn === 'wp-config.php' && function_exists( 'get_option' )
                 && get_option( 'users_can_register' ) && get_option( 'default_role' ) === 'administrator' ) {
                return [ 'path' => 'Database (wp_options)', 'threat' => 'unauthorized_registration_exploit', 'label' => 'Kritik Açık: Herkes Yönetici Olarak Kayıt Olabiliyor', 'pattern' => 'users_can_register=1 & default_role=administrator', 'severity' => 'suspicious' ];
            }
        }

        if ( ! $content_eligible ) return false;

        // PHP-tipi dosya mı? (uzantı ya da <?php başlığı) — php_only imzaları için.
        static $phpExts = [ 'php','phtml','php3','php4','php5','php7','phps','pht','phar','inc' ];
        $looks_php = in_array( $ext, $phpExts, true )
                     || ( $header !== false && ( stripos( (string) $header, '<?php' ) !== false || strpos( (string) $header, '<?=' ) !== false ) );

        // 5) İçerik imza taraması (ilk eşleşen tehdit).
        $sz = @filesize( $absPath );
        if ( $sz === false || $sz > 5 * 1024 * 1024 ) return null;
        $data = @file_get_contents( $absPath, false, null, 0, 5 * 1024 * 1024 );
        if ( $data === false || $data === '' ) return null;
        // KRİTİK eşleşme önceliklidir: dosya hem kritik hem şüpheli imzaya uysa kritik döneriz
        // (gerçek zararlının "şüpheli" olarak hafife alınmasını önler). Yalnızca şüpheli imza(lar)
        // eşleşirse şüpheli döneriz (meşru eklenti kodunda görülebilen sezgisel imzalar).
        $susp_hit = null;
        foreach ( self::ya_signatures() as $re => $meta ) {
            if ( ! empty( $meta['php_only'] ) && ! $looks_php ) continue;
            if ( @preg_match( $re, $data, $m ) ) {
                $snippet = isset( $m[0] ) ? trim( preg_replace( '/\s+/', ' ', substr( $m[0], 0, 120 ) ) ) : '';
                $sev = isset( $meta['sev'] ) ? $meta['sev'] : self::ya_threat_severity( $meta['name'] );
                $hit = [ 'path' => $rel, 'threat' => $meta['name'], 'label' => $meta['label'], 'pattern' => $snippet, 'severity' => $sev ];
                if ( $sev === 'critical' ) {
                    return $hit; // en yüksek güven → hemen dön
                }
                if ( $susp_hit === null ) {
                    $susp_hit = $hit; // ilk şüpheli eşleşmeyi sakla, kritik aramaya devam et
                }
            }
        }
        return $susp_hit;
    }

    /**
     * Bir imza tehdit-türünün ağırlığı: 'critical' (kesin/yüksek-güven zararlı) veya
     * 'suspicious' (sezgisel — meşru eklenti/tema kodunda da görülebilir → incelenmeli).
     * Şüpheli olanlar arayüzde ayrı gösterilir ve "Tümünü Seç" ile toplu silinmez;
     * böylece yanlış-pozitif bir eklenti dosyası kazayla karantinaya alınmaz.
     */
    public static function ya_threat_severity( $name ) {
        static $suspicious = [
            // NOT: unauthorized_user_creation / privilege_escalation / suspicious_auth_filter /
            // hex_inject imzaları KALDIRILDI (çekirdek/meşru koddaki yanlış pozitifler) → burada da yok.
            'suspicious_db_manipulation'   => 1,
            'raw_sql_user_manipulation'    => 1,
            'post_get_eval'                => 1,
            'xor_decryption'               => 1,
            'concatenated_require'         => 1,
            'htaccess_override'            => 1,
            'htaccess_php_handler'         => 1,
            'hidden_iframe_injection'      => 1,
            'long_line'                    => 1,
            'wp_admin_backdoors'           => 1,
        ];
        return isset( $suspicious[ $name ] ) ? 'suspicious' : 'critical';
    }

    /**
     * DB SATIR TARAMA (Stage 2): bir tablo satırının metin değerlerini enjekte kod imzalarıyla
     * tarar. İlk eşleşmede (tablo+tehdit dedup) self::$ya_malware'a "Database (<tablo>)" olarak
     * ekler. php_only imzalar atlanır (DB içeriği bir PHP dosyası değil). Toplam 500 bulguda durur.
     * Salt-okunur; hiçbir şeyi değiştirmez.
     */
    private static function ya_scan_db_row( $table, $row ) {
        if ( self::$ya_malware['count'] >= 500 ) return;
        if ( ! is_array( $row ) ) return;
        $blob = '';
        foreach ( $row as $v ) {
            if ( is_string( $v ) && strlen( $v ) > 12 ) { $blob .= $v . "\n"; }
        }
        if ( strlen( $blob ) < 12 ) return;
        // Aşırı büyük değerleri kırp (bellek/performans) — enjekte payload küçük satırdadır.
        if ( strlen( $blob ) > 512 * 1024 ) { $blob = substr( $blob, 0, 512 * 1024 ); }
        foreach ( self::ya_signatures() as $re => $meta ) {
            if ( ! empty( $meta['php_only'] ) ) continue; // DB içeriği "php dosyası" değil
            if ( @preg_match( $re, $blob ) ) {
                $key = $table . '|' . $meta['name'];
                if ( isset( self::$ya_db_scan_seen[ $key ] ) ) return; // bu tablo+tehdit zaten var
                self::$ya_db_scan_seen[ $key ] = 1;
                self::$ya_malware['files'][] = [ 'path' => 'Database (' . $table . ')', 'threat' => $meta['name'] ];
                self::$ya_malware['count']++;
                return; // satır başına bir bulgu yeterli
            }
        }
    }

    /**
     * IMAP SAĞLAM AÇILIŞ: önce zayıf SASL (GSSAPI/NTLM) kapalı dener; olmazsa CRAM-MD5/
     * DIGEST-MD5'i de kapatıp DÜZ LOGIN'e zorlar. Türk cPanel/Plesk hostları bunları ilan
     * edip düz parolayı doğrulayamıyor → [AUTHENTICATIONFAILED]. client_agent ile aynı.
     */
    private static function ya_imap_open_robust( $mailbox, $user, $pass, $options = 0, $retries = 1 ) {
        if ( ! function_exists( 'imap_open' ) ) { return false; }
        $mb = @imap_open( $mailbox, $user, $pass, $options, $retries, [ 'DISABLE_AUTHENTICATOR' => [ 'GSSAPI', 'NTLM' ] ] );
        if ( $mb ) { return $mb; }
        @imap_errors(); @imap_alerts();
        $mb = @imap_open( $mailbox, $user, $pass, $options, $retries, [ 'DISABLE_AUTHENTICATOR' => [ 'GSSAPI', 'NTLM', 'CRAM-MD5', 'DIGEST-MD5' ] ] );
        return $mb ?: false;
    }

    /**
     * WP-955 (denetim 2026-08-26): Pro ZAMANLI e-posta yedegi (yedekalma.php) bu yardimciya
     * erisemedigi icin duz `@imap_open` kullaniyordu ve "SASL auth failed" duzeltmesini
     * ALMIYORDU. Diger uc `_public()` sarmalayicisiyla ayni desen — govde TEK yerde kalir.
     */
    public static function ya_imap_open_robust_public( $mailbox, $user, $pass, $options = 0, $retries = 1 ) {
        return self::ya_imap_open_robust( $mailbox, $user, $pass, $options, $retries );
    }

    /**
     * Bir .eml içeriğinde ZARARLI EK var mı? — ilk eşleşen gerekçe, yoksa ''.
     *
     * ══ WP-115/b (denetim 2026-09-24): ÖLÇÜT MODÜL İKİZİYLE HİZALANDI ═══════════════════
     * ESKİ HÂL: ham RFC822 metninin ilk 1 MB'ına TÜM web-shell imza tablosu (~30 desen)
     * uygulanıyordu. Bir e-postanın GÖVDESİ KOD DEĞİLDİR: hosting destek yazışmasındaki
     * `auto_prepend_file`, `AddHandler application/x-httpd-php` içeren bir yapılandırma
     * alıntısı, `eval(base64_decode(` geçen bir GÜVENLİK RAPORU, şüpheli TLD'den
     * `<script src=...>` taşıyan bir bülten ya da gizli `<iframe>` BAĞLAMSIZ eşleşir —
     * ve o iletiler arşivden KALICI, SESSİZ biçimde düşerdi.
     *
     * Modül ikizi (`client_agent/ya_scan.php::ya_eml_threat`) BİLİNÇLİ olarak DARDIR ve
     * docblock'u gerekçesini yazıyor: *"yanlış-pozitif = müşterinin GERÇEK e-postası
     * yedekte KORUNMAZ; bu, arşivin açılmamasından DAHA KÖTÜDÜR"* — canlı bir ders
     * kayıtlı (meşru `FATURA.rar` elenmişti). Bu gövde o ölçütün BİREBİR karşılığıdır:
     * yalnız MIME `filename=` bildirimlerine bakar, GÖVDEYE BAKMAZ.
     *
     * ⚠ ÜÇÜNCÜ BİR YAKLAŞIM YAZILMADI: iki motorun aynı soruya farklı cevap vermesi bu
     *   deponun 1 numaralı hata sınıfıdır. Kurallar (A1/A2/B) ve eşik (spam 20) modüldeki
     *   gerekçeleriyle birlikte taşındı.
     */
    private static function ya_scan_eml_threat( $eml ) {
        if ( ! is_string( $eml ) || strlen( $eml ) < 12 ) { return ''; }
        $buf = strlen( $eml ) > 2097152 ? substr( $eml, 0, 2097152 ) : $eml;

        $EXEC    = 'exe|scr|vbs|vbe|js|jse|wsf|wsh|com|bat|cmd|pif|jar|lnk|hta|msi|ps1|reg|cpl|msc|dll|scf';
        $DISK    = 'img|iso|vhd|vhdx|dmg';
        // .gz/.z/.tgz BİLEREK YOK — meşru sıkıştırılmış belge olarak yaygın.
        $ARCHIVE = 'rar|zip|7z|ace|cab|lzh|arj';
        $MACRO   = 'xls|xlsm|xlsb|xlt|xltm|doc|docm|dot|dotm|ppt|pptm|pps|ppsm';
        $SAFEISH = 'pdf|doc|docx|xls|xlsx|jpg|jpeg|png|gif|txt|htm|html|csv';

        $names = [];
        if ( preg_match_all( '/(?:file)?name\s*=\s*"?([^"\r\n;]{1,120})"?/i', $buf, $mm ) ) {
            foreach ( $mm[1] as $fn ) {
                $fn = trim( $fn );
                if ( $fn !== '' && strpos( $fn, '.' ) !== false ) { $names[] = $fn; }
            }
        }
        if ( empty( $names ) ) { return ''; }   // ek yok → ELEMEZ

        // Ek türünden BAĞIMSIZ şüphe sinyali (B grubu için) — YALNIZCA yüksek spam skoru.
        // NOT (canlı ders): "undisclosed-recipients" TEK BAŞINA şüphe sinyali DEĞİLDİR;
        // Türk KOBİ'leri faturaları rutin olarak GİZLİ ALICI listesine toplu gönderir.
        // Spam eşiği 20: kodun kendi gözlemi "temiz e-postalar 15'e kadar çıkar".
        $spam = preg_match( '/^X-Spam-Score:\s*([0-9.]+)/mi', $buf, $s ) ? (float) $s[1] : null;
        $suspicious = ( $spam !== null && $spam >= 20.0 );
        $why = 'yüksek spam skoru ' . (string) $spam;

        foreach ( $names as $fn ) {
            // A1) Çift uzantı: "Payment Slip.pdf.rar" → kesin işaret.
            if ( preg_match( '/\.(' . $SAFEISH . ')\.(' . $EXEC . '|' . $DISK . '|' . $ARCHIVE . ')$/i', $fn ) ) {
                return 'çift uzantılı ek (zararlı yazılım işareti): ' . $fn;
            }
            // A2) Doğrudan çalıştırılabilir / disk imajı eki — meşru yazışmada bulunmaz.
            if ( preg_match( '/\.(' . $EXEC . '|' . $DISK . ')$/i', $fn ) ) {
                return 'çalıştırılabilir ek: ' . $fn;
            }
        }
        // Sadece .rar/.zip/.xls olması ELEME SEBEBİ DEĞİL (meşru iş eki).
        if ( ! $suspicious ) { return ''; }

        foreach ( $names as $fn ) {
            if ( preg_match( '/\.(' . $ARCHIVE . ')$/i', $fn ) ) {
                return 'arşiv eki + ' . $why . ': ' . $fn;
            }
            if ( preg_match( '/\.(' . $MACRO . ')$/i', $fn ) ) {
                return 'makro çalıştırabilen ofis eki + ' . $why . ': ' . $fn;
            }
        }

        return '';
    }

    /** Pro config'ten e-posta hesaplarını (pass_enc dahil) okur. */
    public static function ya_email_accounts_raw() {
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $cfg ) ) { return []; }
        $accts = ( isset( $cfg['email_accounts'] ) && is_array( $cfg['email_accounts'] ) ) ? $cfg['email_accounts'] : [];
        return array_values( array_filter( $accts, 'is_array' ) );
    }

    /** Yedek-akışı sırasında client-side tehdit taraması → self::$ya_malware biriktirir. */
    private static function ya_scan_file( $absPath, $rel ) {
        $res = self::ya_detect_file( $absPath, $rel );
        if ( $res === false ) return;
        self::$ya_malware['scanned']++;
        if ( is_array( $res ) ) {
            self::$ya_malware['files'][] = [ 'path' => $res['path'], 'threat' => $res['threat'] ];
            self::$ya_malware['count']++;
        }
    }

    private static function ya_build_full_zip( $zipPath, $sqlPath, $component = 'all', $refFiles = [], $extraDbs = [] ) {
        $withFiles = ( $component === 'all' || $component === 'files' );
        $withDb    = ( $component === 'all' || $component === 'db' );
        $incremental = ( self::$ya_is_incremental === 1 && is_array( $refFiles ) && count( $refFiles ) > 0 );
        $root = rtrim( ABSPATH, '/\\' );
        $skip = self::skip_prefixes();
        $userEx = self::user_exclude_patterns();
        // ═══ ARŞİV MOTORU: Ya_Zip_Stream — ZipArchive DEĞİL (kritik) ═══
        // ZipArchive::close() arşivi HER çağrıda BAŞTAN YAZAR: libzip, arşivin tamamını
        // yanına açtığı geçici bir dosyaya kopyalar (`<zip>.XXXXXX.part`) ve sonra üzerine
        // rename eder. Bu yolda close() hem sonda hem de HER 400 DOSYADA BİR çağrılıyordu
        // (dosya tanıtıcısı limiti için) → maliyet O(n²) ve arşiv büyüdükçe tek bir yeniden
        // yazma hosting'in istek süresini aşıyordu.
        //
        // CANLI SONUÇ (www.dospathermal.com, 9,46 GB, 2026-08-17): müşteri geçici klasörde
        // arşivin yanında büyüyen bir `.part` dosyası görüyordu; dosya arşiv boyutuna
        // yaklaşınca hosting isteği 60 sn'de kesiyor, `.part` siliniyor ve bir sonraki tur
        // AYNI kopyayı sıfırdan başlatıyordu. Yedek asla bitmiyordu — sonsuz döngü.
        //
        // Parçalı (chunk) yol bu yüzden 1.49'da akış yazıcısına geçirilmişti; DOĞRUDAN yol
        // (eklentinin kendi zamanlanmış yedeği) atlanmıştı. Akış yazıcı her girdiyi arşivin
        // SONUNA ekler, merkezi dizini yan dosyada biriktirir ve YALNIZCA finish()'te yazar:
        // O(n), geçici kopya yok, yeniden yazma yok. Tanıtıcı da tek olduğu için 400'lük
        // ara-kapatma hilesine hiç gerek kalmaz (aşağıda kaldırıldı).
        $zip = new Ya_Zip_Stream();
        if ( ! $zip->open( $zipPath, true ) ) throw new \Exception( 'zip açılamadı: ' . $zip->lastError );
        $zipReal = @realpath( $zipPath );
        $sqlReal = @realpath( $sqlPath );
        // Yerel yedek klasörü (uploads/yedekalma-backups) — yeni yedeğe DAHİL ETME: hem önceki
        // yedeklerin tekrar paketlenip şişmesini, hem de geçici zip'in kendini eklemesini önler.
        // TABAN DOGRULANMIS KAYNAKTAN (2026-08-18): ham `wp_upload_dir()` tasinmis sitede
        // ESKI sunucunun yolunu doner → `$backupsReal` false kalir → yedek klasoru
        // DISLANMAZ ve arsiv KENDI onceki arsivlerini icine alir (ab0f4e14'te kapatilan
        // hatanin geri donusu). Yazma yolu zaten ya_uploads_basedir() kullaniyordu.
        list( $uploadsBase ) = self::ya_uploads_basedir();
        // SEC-013 (2026-08-20): TEK ad DEGIL, TUM kokler. Yeniden adlandirma kalici basarisiz
        // olursa eski klasor YERINDE KALIR; yalniz guncel adi elemek onu yedegin ICINE alirdi.
        $backupsReal = self::ya_local_backup_roots();
        $added = 0;
        $seen = []; // artımlı: diskte görülen yollar (silinenleri tespit için)
        if ( $withFiles ) {
            // Budama dizin düzeyinde: hariç tutulan alt ağaca hiç inilmez (aşağıdaki yaprak
            // elemeleri aynen duruyor — ikinci katman). Yalnız PERFORMANS düzeltmesi:
            // eleme sonucu (hangi dosya arşive girer) DEĞİŞMEZ. $seen/artımlı akışa ve
            // `continue 2` mantığına dokunulmadı.
            $it = self::pruned_iterator( $root, $skip, $backupsReal, $userEx );
            foreach ( $it as $file ) {
                if ( ! $file->isFile() ) continue;
                $p  = $file->getPathname();
                $rp = @realpath( $p );
                if ( $rp && ( $rp === $zipReal || $rp === $sqlReal ) ) continue;
                // Yedek klasörünün altındaki her şeyi atla (eski yedekler + geçici zip/sql).
                if ( $rp && $backupsReal && self::ya_under_any_dir( $rp, $backupsReal ) ) continue;
                $rel = ltrim( substr( $p, strlen( $root ) ), '/' );
                // TEK KARAR NOKTASI — ikizi collect_files_public'te, gerekce ya_leaf_reason'da.
                $__sebep = self::ya_leaf_reason( $p, $rel, $skip, $userEx, $backupsReal );
                if ( 'unreadable' === $__sebep ) { self::ya_note_unreadable( $rel ); continue; }
                if ( '' !== $__sebep ) { continue; }
                // ── Artımlı (diferansiyel): değişmemiş dosyaları atla (boyut aynı + tarih yeni değil) ──
                if ( $incremental ) {
                    $seen[ $rel ] = true;
                    if ( isset( $refFiles[ $rel ] ) && is_array( $refFiles[ $rel ] ) ) {
                        $sz = (int) @filesize( $p );
                        $mt = (int) @filemtime( $p );
                        $rs = (int) ( isset( $refFiles[ $rel ][0] ) ? $refFiles[ $rel ][0] : -1 );
                        $rmt = (int) ( isset( $refFiles[ $rel ][1] ) ? $refFiles[ $rel ][1] : 0 );
                        if ( $sz === $rs && $mt <= $rmt ) { continue; } // değişmemiş → atla
                    }
                }
                // WP-117 NOTU: kapi PARCALI yola konuldu (`ya_chunk_run_plugin` files fazi),
                // BURAYA DEGIL — bu fonksiyonun (`ya_build_full_zip`) kapsaminda `$st` YOKTUR
                // ve buraya `isset($st[...])` yazmak SESSIZ BIR NO-OP olurdu (her zaman
                // tarar, ama okuyan "kapi var" sanir). Uretimde YALNIZ parcali kol kosuyor
                // (`BackupService` `chunk => 1` kosulsuz). Bu kol bir gun canlanirsa
                // bayragi PARAMETRE olarak alsin — durumdan degil.
                self::ya_scan_file( $p, $rel );
                // BKP-103 (denetim 2026-08-16): manifest satırı ARŞİVE GİRDİKTEN SONRA yazılır.
                // Eskiden `addFile`ten ÖNCE ve koşulsuzdu. Manifest bir sonraki artımlı yedeğin
                // baseline'ı olduğu için, arşive giremeyen bir dosya manifeste yazılırsa sonraki
                // turlarda "değişmemiş" sayılır ve bir daha hiçbir yedeğe girmez → sessiz, KALICI
                // kayıp. (Parçalı yoldaki ikizi de aynı commit'te düzeltildi.)
                if ( $zip->addFile( $p, $rel ) ) {
                    if ( count( self::$ya_manifest ) < 200000 ) {
                        // 'm' = gerçek mtime → artımlı içerik-değişikliği tespiti (agent ile parite).
                        // AGT-104 IKIZI: IKISI DE kopyadan SONRA okunuyordu (tam kusurlu hal).
                        // Gerekce bir ustteki parcali kolun notunda.
                        $__ms2 = ( $zip->lastSize > 0 ) ? (int) $zip->lastSize : (int) @filesize( $p );
                        $__mm2 = ( $zip->lastMtime > 0 ) ? (int) $zip->lastMtime : (int) @filemtime( $p );
                        self::$ya_manifest[] = [ 'p' => $rel, 's' => $__ms2, 'm' => $__mm2 ];
                    }
                    $added++;
                } else {
                    self::$ya_add_failed++;
                    if ( count( self::$ya_add_failed_list ) < 50 ) { self::$ya_add_failed_list[] = $rel; }
                }
                // ── 400'LÜK ARA-KAPATMA KALDIRILDI ──
                // ZipArchive addFile dosya tanıtıcısını close()'a kadar açık tuttuğu için her
                // 400 dosyada bir close+reopen gerekiyordu. Ama her close() arşivi baştan
                // yazıyordu (yukarıdaki motor açıklaması) — yani tanıtıcı sızıntısını önleyen
                // hile, arşiv büyüdükçe yedeği bitirilemez hâle getiren asıl maliyetti.
                // Ya_Zip_Stream her girdiyi okur okumaz yazıp kaynağı hemen kapatır: açık
                // tanıtıcı birikmez, ara-kapatmaya gerek yoktur.
            }
            self::$ya_malware['status'] = self::$ya_malware['count'] > 0 ? 'infected' : 'clean';
            // ── ARTIMLI: SİLİNMİŞ DOSYA TESPİTİ — VERİ KAYBI DÜZELTMESİ (2026-08-12) ──────
            //
            // ÖNCEKİ KOD: `if ( ! isset( $seen[ $rrel ] ) ) { self::$ya_deleted[] = $rrel; }`
            // Yorum "referansta olup DİSKTE OLMAYAN dosyalar" diyordu, ama `$seen` yalnızca
            // bu ARŞİVE GİREN dosyalar için işaretleniyordu — işaret satırı üç elemenin
            // ALTINDAydı (varsayılan `$skip` öneki, kullanıcının hariç tutma listesi,
            // `is_readable` kontrolü). Ölçülen şey "diskte yok" değil, "arşive girmedi"ydi.
            //
            // SONUÇ (veri kaybı): müşteri tam yedekten sonra bir klasörü hariç tutma listesine
            // eklerse (amacı YALNIZCA yedeği küçültmek), sonraki artımlı tur o klasörün her
            // dosyasını "silinmiş" diye raporlar. `restore` tarafı bu listeyi gerçekten
            // `@unlink()` eder → dosyalar CANLI SİTEDEN silinir. Üstelik bu
            // dosyalar hariç tutuldukları için HİÇBİR yedekte de yoktur: geri dönüşü yok.
            // Aynısı yedek anında geçici olarak okunamayan (izin/kilit) dosyalar için de olur.
            //
            // DÜZELTME: iddiayı doğrudan ölç — referanstaki her yol için diske BAK.
            // `$seen` artık kullanılmıyor; "arşive girdi" ile "diskte var" ayrı şeylerdir.
            // Yol güvenliği: manifest verisi dışarıdan gelir; `..` içeren ya da mutlak yollar
            // elenir (restore tarafında da hapis var, bu ikinci katman).
            // BKP-2800: `file_exists` false EACCES de olabilir → karar `Yedekalma_Fs_Guard::silinenler()`
            // (yok kanıtı + okunamayan dizin süzgeci; sınıf yoksa HİÇBİR şey silinmiş sayılmaz).
            if ( $incremental && class_exists( 'Yedekalma_Fs_Guard' ) ) {
                self::$ya_deleted = array_merge( self::$ya_deleted, Yedekalma_Fs_Guard::silinenler( $refFiles, $root, Yedekalma_Fs_Guard::okunamayan_dizinler() ) );
            }
        }
        if ( $withDb ) {
            $dbNameInZip = ( substr( $sqlPath, -3 ) === '.gz' ) ? 'database_backup.sql.gz' : 'database_backup.sql';
            $dbSize = (int) @filesize( $sqlPath );
            // ── BKP-103 (denetim 2026-08-16): DB DALINDA DÖNÜŞ HİÇ KONTROL EDİLMİYORDU ──
            // Eskiden manifest satırı önce yazılıyor, `addFile` dönüşü atılıyor ve `$added++`
            // koşulsuz çalışıyordu. Sonuç: içinde VERİTABANI OLMAYAN bir arşiv "tam yedek"
            // olarak kaydediliyor, saklama sayacına giriyor ve gerçekten tam olan eski bir
            // yedeği budayabiliyordu. client_agent bu durumu fail-closed ele alıyor
            // ("HİÇBİR veritabanı arşive girmediyse bu bir tam yedek DEĞİLDİR");
            // parçalı yol da öyle (`ya_chunk_run_plugin` finalize fazı). Doğrudan yol atlanmıştı.
            if ( ! $zip->addFile( $sqlPath, $dbNameInZip ) ) {
                throw new \Exception( 'Veritabanı dökümü arşive eklenemedi — veritabanı olmadan "tam yedek" üretilmez.' );
            }
            self::$ya_manifest[] = [ 'p' => $dbNameInZip, 's' => $dbSize ];

            $added += Yedekalma_Db_Extra::arsive_ekle( $zip, $extraDbs, self::$ya_manifest, self::$ya_dumped_dbs, self::$ya_db_skipped );   // RST-206
            // setCompressionName ARTIK GEREKMİYOR: Ya_Zip_Stream '.gz' uzantısını (ve 8 MB
            // üstü her dosyayı) zaten STORE ile yazar — zaten sıkıştırılmış veriyi ikinci kez
            // deflate etmek CPU yakar, kazanç ~0.
            $added++;
        }
        // Artımlı işaretçisi: diferansiyel yedek HİÇ değişen dosya içermese bile arşiv BOŞ
        // kalmasın → 'empty_zip'/'içerik eklenemedi' önlenir. Restore bu dosyayı atlar.
        if ( $incremental ) {
            $zip->addFromString( '.yedekalma-incremental.json', wp_json_encode( [
                'base' => self::$ya_inc_parent, 'changed' => $added, 'deleted' => count( self::$ya_deleted ),
            ] ) );
            $added++;
        }
        $zip->addFromString( '.yedekalma-backup.json', Yedekalma_Geri_Yukleme_Yardimci::arsiv_beyani( $component ) );   // WP-3804 önek beyanı ($added'a GİRMEZ) · finish(): dizin + EOCD SONA (yeniden yazma YOK)
        if ( ! $zip->finish() ) {
            throw new \Exception( 'Arşiv sonlandırılamadı: ' . $zip->lastError . ' (' . $added . ' dosya).' );
        }
        if ( $added === 0 ) throw new \Exception( 'içerik eklenemedi (component=' . $component . ')' );

        // BKP-102: doğrudan yolda da arşiv yüklenmeden/şifrelenmeden ÖNCE doğrulanır.
        // (Parçalı yoldaki ikizi `ya_chunk_run_plugin` finalize fazında; gerekçe orada yazılı.)
        $val = self::ya_validate_backup_file( $zipPath );
        // WP-920: parçalı yoldaki ikizi (`ya_chunk_run_plugin` finalize fazı) bu izi
        // `$st['zip_strict_failed']`e yazıyordu; doğrudan yol ölçüp ATIYORDU.
        if ( ! empty( $val['strict_failed'] ) ) { self::$ya_strict_failed = (int) $val['strict_failed']; }
        if ( empty( $val['ok'] ) ) {
            @unlink( $zipPath );
            throw new \Exception(
                'Üretilen arşiv doğrulanamadı: ' . ( isset( $val['error'] ) ? $val['error'] : 'bilinmeyen hata' )
                . ' — bozuk arşiv yüklenmedi.'
            );
        }
    }

    /**
     * PHP limitlerini yalnızca ihtiyaç duyan işlevler için yükseltir.
     */
    private static function ya_raise_limits( $memory = '1024M' ) {
        ya_set_time_limit( 0 );
        @ini_set( 'memory_limit', $memory );
        // Panel scheduler kısa timeout ile tetikleyip bağlantıyı BIRAKIR (curl 28) — yedek
        // müşteri sunucusunda senkron sürer; bağlantı düşse de tamamlansın (modüldeki gibi).
        ya_ignore_user_abort( true );
    }

    /**
     * Geçici dosya oluştur — front-end/REST bağlamında GÜVENLİ.
     * wp_tempnam() yalnızca wp-admin/includes/file.php yüklüyse vardır; REST isteğinde
     * yüklü DEĞİLDİR → "undefined function wp_tempnam()" fatal'i. Bunun yerine WP'nin
     * her bağlamda erişilebilir get_temp_dir()'ini + native tempnam()'i kullanırız.
     */
    /**
     * Geçici çalışma dosyası yolu üretir.
     *
     * ═══ İKİ CİDDİ SORUN VARDI (2026-08-07) ═══
     * 1) tempnam() 0 baytlık bir dosya OLUŞTURUR. Çağıranların bir kısmı döndürülen yola
     *    '.sql.gz' EKLEYİP başka bir dosyaya yazıyordu → 0 baytlık asıl dosya sonsuza dek
     *    kalıyordu. Her yedekte bir çöp: sahada onlarca "yedekalma_db_XXXXXX" (0 B).
     * 2) Hedef klasör get_temp_dir() idi; sistem tmp yazılabilir değilse WordPress bunu
     *    WP_CONTENT_DIR'e düşürür. Yani HAM VERİTABANI DÖKÜMLERİ (.sql.gz) web'den
     *    erişilebilir bir klasöre yazılıyor ve üstelik hiçbir atlama kuralına takılmadığı
     *    için BİR SONRAKİ YEDEĞİN İÇİNE giriyordu (yedek, eski dökümleri taşıyor).
     *
     * Artık: yedek klasörünün altında sertleştirilmiş (.htaccess + index.php + web'e kapalı)
     * ve yedeğe HİÇ girmeyen bir '.tmp' dizini kullanılır; yazılamazsa eski davranışa düşülür.
     * $suffix verilirse tempnam'in bıraktığı 0 baytlık dosya SİLİNİR ve son yol döner.
     *
     * @param string $prefix Dosya adı öneki (temizleyici bu önekleri tanır).
     * @param string $suffix '.sql.gz' gibi — verilirse yer tutucu silinir.
     * @return string|false
     */
    /**
     * WP-509: bu geçici dosya, İSTEK NASIL BİTERSE BİTSİN silinsin.
     *
     * NEDEN GEREKLİ (denetim 2026-08-18): geri yükleme yolunda üretilen geçiciler —
     * özellikle `<tmp>.dbsql.gz`, yani SİTENİN TAM VERİTABANI DÖKÜMÜ — yalnız NORMAL akışta
     * `@unlink` ediliyordu. `ya_import_sqlgz()` içinden bir `Throwable` çıkarsa (ör.
     * `MYSQLI_REPORT_STRICT` altında `$m->query()` istisna atar) ya da PHP fatal/zaman aşımı
     * olursa dosya uploads ağacında KALIYORDU. Sertleştirme iyi (`.htaccess` + `index.php` +
     * tahmin edilemez klasör adı) ama **nginx `.htaccess` OKUMAZ** — o sunucularda tek koruma
     * klasör adının rastgeleliğidir. Bir dökümün orada süresiz durması kabul edilemez.
     *
     * Kardeş `ya_verify_file()` bunu baştan beri DOĞRU yapıyordu (çözülmüş kopya için
     * `register_shutdown_function`); aynı ağ geri yükleme yoluna taşınıyor.
     *
     * Kayıt YALNIZCA bir kez yapılır (aynı yol iki kez verilirse ikinci çağrı yok sayılır).
     */
    private static $ya_reaped = [];
    public static function ya_reap_on_shutdown( $path ) {
        $path = (string) $path;
        if ( $path === '' || isset( self::$ya_reaped[ $path ] ) ) { return; }
        self::$ya_reaped[ $path ] = 1;
        register_shutdown_function( function () use ( $path ) {
            if ( @is_file( $path ) ) { @unlink( $path ); }
        } );
    }

    private static function ya_tempfile( $prefix, $suffix = '' ) {
        // ── WP-103 (denetim 2026-10-14): WP-007 FAIL-CLOSED KAPISI ANA YOLA DA ─────────────
        // `ham_dokum_dizini()` (WP-007) yalnız wp-admin/cron yollarında kullanılıyordu; panel
        // güdümlü ana yol (ham DB dökümü + arşiv) doğrudan `ya_temp_dir()`e gidiyordu ve
        // `.tmp` yazılamazsa son kademe `get_temp_dir()` WP_CONTENT_DIR'e (web köküne) düşebiliyordu.
        // Artık aynı kapı: geçici dizin korumasız web kökü altındaysa dosya ÜRETİLMEZ (false).
        self::$ya_tempfile_hata = '';
        if ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) ) {
            try {
                $dir = Yedekalma_Arsiv_Yardimci::ham_dokum_dizini();
            } catch ( \Exception $e ) {
                self::$ya_tempfile_hata = $e->getMessage();
                return false;
            }
        } else {
            $dir = self::ya_temp_dir();
        }
        $f = @tempnam( $dir, $prefix );
        if ( ! $f ) { return false; }
        if ( $suffix !== '' ) {
            @unlink( $f );          // yer tutucuyu bırakma: çöp birikiyordu
            return $f . $suffix;
        }
        return $f;
    }

    /**
     * Geçici dosyalar için TERCİH EDİLEN dizin: <yedek klasörü>/.tmp
     * Sertleştirilmiştir (yedek klasörüyle aynı koruma) ve yedeğe girmez — ham DB dökümü
     * web'e açık bir yerde durmasın ve bir sonraki yedeğe eklenmesin diye.
     */
    public static function ya_temp_dir() {
        // TABAN DOGRULANMIS KAYNAKTAN (2026-08-18) — bkz. ya_uploads_basedir().
        list( $uploadsBase ) = self::ya_uploads_basedir();
        if ( '' !== $uploadsBase && function_exists( 'yedekalma_local_backup_dirname' ) ) {
            $dir = $uploadsBase . '/' . yedekalma_local_backup_dirname() . '/.tmp';
            if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
            if ( is_dir( $dir ) && is_writable( $dir ) ) {
                if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $dir ); }
                return $dir;
            }
        }
        return function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
    }

    /**
     * ═══ BU DOSYA BİZİM KENDİ GEÇİCİ ARTIĞIMIZ MI? (canlı olay: dorukestetik, 2026-08-17) ═══
     *
     * Eklenti yedeği `wp-content/uploads/yedekalma_full_<rastgele>` gibi GEÇİCİ bir dosyada
     * kurar. Toplayıcı yalnızca O ANKİ arşivi (`$zipReal`/`$sqlReal` realpath eşitliği) hariç
     * tutuyordu. Ama ÖNCEKİ, ÇÖKMÜŞ bir koşudan kalan `yedekalma_full_*` artığı bu testi
     * geçemez — çünkü o, bu turun arşivi DEĞİLDİR — ve dosya listesine GİRİYORDU.
     *
     * Sonucu yıkıcı: yedek, kendi eski arşivini yedeklemeye çalışıyor. O artık yüzlerce MB
     * olduğu için tek bir dilime sığmıyor, her dilim onda takılıyor, istek hosting'in süre
     * sınırını aşıyor ve yedek ASLA bitmiyor. Sahada tam bu görüldü: sitenin "466 MB" olarak
     * ölçülmesinin ve son ~41 dosyanın 275 MB tutmasının sebebi gerçek içerik değil, geride
     * kalmış yedek artıklarıydı.
     *
     * Önek listesi zaten VARDI ama yalnız TEMİZLİK için kullanılıyordu; kararı ELEME tarafında
     * da kullanmak gerekiyordu. Aynı liste iki amaca birden hizmet ediyor — tek kaynak.
     *
     * @param string $temelAd Dosyanın yalnız adı (dizin yolu değil)
     * @return bool
     */
    public static function ya_is_own_temp( $temelAd ) {
        $temelAd = (string) $temelAd;
        if ( '' === $temelAd ) { return false; }
        foreach ( self::ya_temp_prefixes() as $on ) {
            if ( 0 === strpos( $temelAd, $on ) ) { return true; }
        }
        // Yedek klasörünün KENDİSİ de (adı rastgele: YedekAlmaBackup-wp-<hex>) hariç kalmalı;
        // `$backupsReal` yalnız GÜNCEL klasörü tanır, eski kurulumdan kalanı tanımaz.
        if ( 0 === strpos( $temelAd, 'YedekAlmaBackup-' ) ) { return true; }
        return false;
    }

    /** @var string|null WP-903: anahtar dizininin realpath'i (istek basina bir kez cozulur). */
    private static $ya_key_dir_real = null;

    /**
     * ═══ WP-903 (denetim 2026-08-25): SIFRELEME ANAHTARI DIZINI — REALPATH ILE ELENIR ═══
     *
     * skip_prefixes() bu dizini SABIT bir onekle ('wp-content/uploads/.yedekalma/') eliyor,
     * ama dizinin gercek yolu Yedekalma_Auth::fallback_key_dir() ile HESAPLANIYOR. Taban
     * varsayilan degilse (cok siteli alt site, tasinmis `upload_path`, `UPLOADS` sabiti,
     * yeniden adlandirilmis WP_CONTENT_DIR) goreli yol o onekle BASLAMAZ ve `fbk.php`
     * arsive geri girer — arsiv ayni zamanda `database_backup.sql`'i (sifreli api_token,
     * pull_secret, BYOK parolasi, FTP/S3 sirlari) tasidigi icin TEK BIR ARSIV SIZINTISI
     * TUM SIRLARI COZERDI. Sabit onek geriye uyum icin duruyor; asil eleme burasi.
     *
     * Dogru desen zaten bu dosyada vardi (yedek klasoru ya_local_backup_roots + realpath);
     * `.yedekalma` ona baglanmamisti.
     *
     * @return string '' = cozulemedi (dizin yok ya da taban hesaplanamadi)
     */
    public static function ya_key_dir_real() {
        if ( null !== self::$ya_key_dir_real ) { return self::$ya_key_dir_real; }
        self::$ya_key_dir_real = '';
        if ( ! class_exists( 'Yedekalma_Auth' ) && defined( 'YEDEKALMA_PLUGIN_DIR' ) ) {
            $f = YEDEKALMA_PLUGIN_DIR . 'includes/class-auth.php';
            if ( @is_file( $f ) ) { require_once $f; }
        }
        if ( class_exists( 'Yedekalma_Auth' ) && method_exists( 'Yedekalma_Auth', 'fallback_key_dir' ) ) {
            $d = Yedekalma_Auth::fallback_key_dir();
            if ( is_string( $d ) && '' !== $d ) {
                $rp = @realpath( $d );
                if ( false !== $rp && @is_dir( $rp ) ) { self::$ya_key_dir_real = $rp; }
            }
        }
        return self::$ya_key_dir_real;
    }

    /**
     * ═══ BİR DOSYA YEDEĞE GİRER Mİ? — TEK KARAR NOKTASI ═══
     *
     * Aynı soruyu ÜÇ ayrı yer soruyordu ve üçü aynı cevabı vermiyordu:
     *   · `collect_files_public()`  — parçalı yedeğin dosya listesi
     *   · `ya_build_full_zip()`     — tek seferlik tam yedek
     *   · `ajax_pro_impact()`       — "Ne kadar yer kazandırır?" ölçümü
     *
     * Sonuç canlıda görüldü: ilerleme ekranı "5717 dosya", ölçüm paneli "5724 dosya" dedi.
     * Fark, ölçümün İKİ elemeyi hiç yapmamasıydı: kendi geçici artıklarımız (`yedekalma_full_*`,
     * eski `YedekAlmaBackup-*`) ve OKUNAMAYAN dosyalar. Yani panel, yedeğe girmeyecek dosyaları
     * "girecek" diye sayıyordu.
     *
     * Bu, bu üründe en pahalı yanılgı sınıfıdır: kullanıcı yedeğinin içeriğini YANLIŞ biliyor.
     * Ölçen ile üreten aynı cevabı vermek ZORUNDA — bu yüzden karar tek yere alındı; üç çağrı
     * yeri de buraya devretti. İleride bir eleme kuralı eklenirse üçü birden alır.
     *
     * @param string   $abs        Dosyanın tam yolu
     * @param string   $rel        Site köküne göreli yol
     * @param string[] $skip       skip_prefixes()
     * @param string[] $userEx     user_exclude_patterns()
     * @param string[]|string|false $backupsReal ya_local_backup_roots() — realpath'li yedek
     *        kökleri. SEC-013'ten beri BİRDEN ÇOK olabilir; tek string / false geriye uyum içindir.
     * @return string '' = GİRER · aksi hâlde eleme sebebi
     *         ('skip'|'user'|'own'|'unreadable'|'backupdir'|'outside_root')
     *         NOT (WP-001): 'outside_root' = sembolik bağ kök DIŞINI gösteriyor; sayılır
     *         (`$GLOBALS['ya_outside_root']`) ve panele `diag` ile bildirilir.
     *         NOT (WP-903): şifreleme anahtarı dizini de 'skip' ile elenir (realpath dalı).
     */
    public static function ya_leaf_reason( $abs, $rel, $skip, $userEx, $backupsReal ) {
        // NOT: ters egik cizgi literali yerine chr(92) — kacis katmanlarinda kaybolmaz.
        $rel = ltrim( str_replace( chr( 92 ), '/', (string) $rel ), '/' );
        if ( '' === $rel ) { return 'skip'; }

        // SEC-013 sonrası (2026-08-20): birden çok yedek kökü olabilir (eski klasör yeniden
        // adlandırılamayıp yerinde kalabilir). Geriye uyum: string|false de kabul edilir.
        // WP-903: anahtar dizini de realpath ile elenir (sabit onek varsayilan-disi
        // kurulumlarda TUTMUYOR). realpath tek kez cozulur; ikisi ayni dalda birlestirildi
        // ki yaprak basina fazladan bir syscall dogmasin.
        $__keyDir = self::ya_key_dir_real();
        if ( $backupsReal || '' !== $__keyDir ) {
            $rp = @realpath( $abs );
            if ( $rp ) {
                foreach ( (array) $backupsReal as $__br ) {
                    if ( is_string( $__br ) && '' !== $__br && self::ya_under_dir( $rp, $__br ) ) {
                        return 'backupdir';
                    }
                }
                if ( '' !== $__keyDir && self::ya_under_dir( $rp, $__keyDir ) ) { return 'skip'; }
            }
        }

        // WP-001 (2026-09-19): KOK HAPSI — gerekce ve olcum `class-fs-guard.php` basliginda.
        if ( class_exists( 'Yedekalma_Fs_Guard' )
             && Yedekalma_Fs_Guard::kok_disi_mi( isset( $rp ) ? $rp : false, $abs ) ) {
            Yedekalma_Fs_Guard::kok_disi_say();
            return 'outside_root';
        }
        foreach ( (array) $skip as $sp ) {
            if ( 0 === strpos( $rel, $sp ) ) { return 'skip'; }
        }
        if ( self::is_user_excluded( $rel, (array) $userEx ) ) { return 'user'; }
        // Kendi geçici artıklarımız: yedek kendi eski arşivini yutmasın (1.55.2).
        if ( self::ya_is_own_temp( basename( $rel ) ) ) { return 'own'; }
        foreach ( explode( '/', $rel ) as $parca ) {
            if ( self::ya_is_own_temp( $parca ) ) { return 'own'; }
        }
        if ( ! @is_readable( $abs ) ) { return 'unreadable'; }
        return '';
    }

    /**
     * ═══ disk_free_space() HER SUNUCUDA YOKTUR — TEK KAPI ═══
     *
     * Paylasimli hostinglerin cogu bu fonksiyonu `disable_functions` ile KAPATIR.
     * `@disk_free_space(...)` yazmak YETMEZ: `@` uyariyi bastirir ama fonksiyon TANIMSIZSA
     * PHP fatal verir ("Call to undefined function") ve yedek O ANDA olur.
     *
     * ⚠ BU HATA BU DEPODA DAHA ONCE DUZELTILMISTI (readme 1.53.x: "crashed with a fatal error
     *   on hosts where disk_free_space() is disabled"). 2026-08-18'de teshis mesajlarini
     *   zenginlestirirken KORUMASIZ cagrilar yeniden eklendi ve canli bir sitede yedegi
     *   dusurdu (domain 157). Ayni sinif hatanin ikinci kez olusmasinin sebebi, kontrolun
     *   her cagri yerinde ELDE tekrarlanmasiydi. Bu yuzden karar tek kapiya alindi: artik
     *   `disk_free_space` DOGRUDAN CAGRILMAZ, yalniz buradan gecilir.
     *
     * @return float|false  false = olculemedi (fonksiyon yok ya da basarisiz)
     */
    /**
     * ═══ DİZİN KAPSAMA TESTİ — AYRAÇ SINIRIYLA (WP-506, denetim 2026-08-18) ═══
     *
     * `strpos( $yol, $dizin ) === 0` ayraç sınırı istemez: `…/uploads/yedekalma-backups`
     * tabanıyla yan yana duran `…/uploads/yedekalma-backups-eski` klasörünün TAMAMI
     * "yedek klasörü" sayılır ve yedeğin dışında kalır. Hata mesajı yok, sayaçta
     * "backupdir" görünür — kullanıcı yedeğinin içeriğini YANLIŞ bilir; bu deponun en
     * pahalı yanılgı sınıfı.
     *
     * Aynı kavram bu dosyada iki farklı yazılmıştı: budayıcı katman (`pruned_iterator`)
     * ayracı kuruyordu, NİHAİ kararı veren yaprak katmanı (`ya_leaf_reason`) kurmuyordu.
     * Artık tek kaynak burasıdır.
     *
     * @return bool true = $abs, $dir'in KENDİSİ ya da altındadır
     */
    public static function ya_under_dir( $abs, $dir ) {
        if ( ! $abs || ! $dir ) { return false; }
        $a = rtrim( str_replace( chr( 92 ), '/', (string) $abs ), '/' );
        $d = rtrim( str_replace( chr( 92 ), '/', (string) $dir ), '/' );
        if ( '' === $a || '' === $d ) { return false; }
        return ( $a === $d ) || ( 0 === strpos( $a, $d . '/' ) );
    }

    /**
     * ═══ WP-913 (denetim 2026-08-28): GERI YUKLEME HAPSI — ALT DIZIN BAGLARI DA TANINIR ═══
     *
     * WP-513 docroot'un KENDISININ sembolik bag olmasini cozmustu (`$root = realpath(ABSPATH)`).
     * Paylasimli hostinglerde sik gorulen IKINCI bicim ise ALT DIZIN bagidir:
     * `wp-content/uploads -> /mnt/disk2/…`. O sitede `realpath($destDir)` kokun DISINA duser
     * ve uploads girdilerinin TAMAMI `skipped` olur. Kok seviyesindeki dosyalar yazildigi
     * icin `extracted > 0` kalir → "hic dosya yazilmadi" kapisi (WP-513) ATESLENMEZ →
     * silme kapisi (BKP-203) ACILIR. Sonuc: medya kutuphanesini dusuren, `ok:true` donen ve
     * ustune SILME yapan bir geri yukleme — kurtarma aninda ek veri kaybi.
     *
     * Hapis artik tek kok yerine WP'nin KENDI yapilandirilmis dizinlerinin cozulmus hallerini
     * de kabul eder. Kokler yalniz WP sabitlerinden/`wp_upload_dir()`ten turetilir; arsivden
     * gelen bir yol buraya kendi kokunu EKLEYEMEZ, yani genisleme sinirlidir ve saldirgan
     * kontrolunde degildir. Bag yoksa realpath'ler zaten `$root` altinda kalir → NO-OP.
     *
     * Uploads tabani ham `wp_upload_dir()`ten DEGIL, kanonik `ya_uploads_basedir()`ten
     * alinir: tasinmis sitede ham deger ESKI hostun mutlak yolunu tasir ve o yol hicbir
     * zaman cozulmez — yani tam da bu bulgunun vurdugu sitede kok listesine hicbir sey
     * eklenmezdi. (Kural `check-plugin-uploads-base` kapisinda da yazili.) Cozulemeyen
     * her aday zaten `@realpath` kapisinda dusuyor, yani liste asla hayali yol tasimaz.
     *
     * @return string[] Cozulmus, ayracsiz (sondaki '/' atilmis) izinli kokler.
     */
    public static function ya_restore_roots( $root ) {
        static $onbellek = null;
        static $onbellekKok = null;
        $kok = rtrim( str_replace( chr( 92 ), '/', (string) $root ), '/' );
        if ( null !== $onbellek && $onbellekKok === $kok ) { return $onbellek; }

        $out = [ $kok ];
        $ekle = static function ( $p ) use ( &$out ) {
            if ( ! is_string( $p ) || '' === $p ) { return; }
            $rp = @realpath( $p );
            if ( false === $rp ) { return; }
            $rp = rtrim( str_replace( chr( 92 ), '/', $rp ), '/' );
            if ( '' !== $rp && ! in_array( $rp, $out, true ) ) { $out[] = $rp; }
        };
        if ( defined( 'WP_CONTENT_DIR' ) )  { $ekle( WP_CONTENT_DIR ); $ekle( WP_CONTENT_DIR . '/uploads' ); }
        if ( defined( 'WP_PLUGIN_DIR' ) )   { $ekle( WP_PLUGIN_DIR ); }
        if ( defined( 'WPMU_PLUGIN_DIR' ) ) { $ekle( WPMU_PLUGIN_DIR ); }
        list( $__ub ) = self::ya_uploads_basedir();
        $ekle( $__ub );

        $onbellekKok = $kok;
        $onbellek    = $out;
        return $out;
    }

    /** WP-913: `$abs` izinli geri yukleme koklerinden BIRININ altinda mi (ayrac sinirli)? */
    private static function ya_under_restore_roots( $abs, $root ) {
        foreach ( self::ya_restore_roots( $root ) as $k ) {
            if ( self::ya_under_dir( $abs, $k ) ) { return true; }
        }
        return false;
    }

    /**
     * SEC-013 (2026-08-20): `$dirs` BIR ya da BIRDEN COK kok olabilir.
     * Yedek klasoru adi yeniden adlandirilamayip eski klasor yerinde kalabilir; o durumda
     * yalniz guncel adi elemek eski klasoru yedegin ICINE alir (arsiv kendi arsivlerini
     * yedekler). Geriye uyum: string|false de kabul edilir.
     */
    public static function ya_under_any_dir( $abs, $dirs ) {
        if ( ! $abs || ! $dirs ) { return false; }
        foreach ( (array) $dirs as $d ) {
            if ( is_string( $d ) && '' !== $d && self::ya_under_dir( $abs, $d ) ) { return true; }
        }
        return false;
    }

    public static function ya_disk_free( $path ) {
        if ( ! function_exists( 'disk_free_space' ) ) { return false; }
        if ( '' === (string) $path || ! is_dir( $path ) ) { return false; }
        $v = @disk_free_space( $path );
        return ( false === $v || null === $v ) ? false : $v;
    }

    /**
     * Temizleyicinin tanıdığı geçici dosya önekleri (TEK KAYNAK).
     *
     * ═══ WP-907 (denetim 2026-08-28): İKİNCİ AİLE BURADA YOKTU ═══════════════════════
     * Liste yalnız `yedekalma_*` ailesini tanıyordu. Ama wp-admin motoru (`class-admin.php`,
     * `ya_run_local_job`) artıkları `.tmp-db-<iş>.sql`, `.tmp-full-<iş>.zip`,
     * `.tmp-list-<iş>.json` adlarıyla üretiyor; Pro zamanlayıcı ise `.ya-pro-*`. Cron
     * süpürücüsü (`yedekalma.php`) ikinci aileyi AYRI ve ELLE yazılmış bir desen listesiyle
     * tanıyordu — kullanıcıya bakan "Artık dosyaları temizle" ekranı ise YALNIZ bu
     * fonksiyonu okuyor. Sonuç: ekran *"Temizlenecek artık dosya yok"* derken yarım kalmış
     * GB'larca arşiv müşterinin kotasını yiyordu. WP-Cron'un kapalı olduğu sitelerde o ekran
     * TEK çıkış kapısıdır — yani hatanın en çok vurduğu yerde tek çare de çalışmıyordu.
     *
     * Aynı liste `ya_is_own_temp()` üzerinden ELEME tarafını da besler; ikinci ailenin
     * eklenmesi orada da doğru yöndedir: terk edilmiş `.tmp-full-*.zip` artıkları bugüne dek
     * yedeğin İÇİNE giriyordu (arşiv kendi eski arşivini yutuyordu — `ya_is_own_temp`
     * docblock'undaki olayın ta kendisi, yalnız diğer adlandırmayla).
     *
     * Önekler SUFFIX'SİZDİR ve bilinçli olarak geniştir: `.tmp-full-` tek başına
     * `.zip`, `.zip.cd` ve `.zip.cd.n` uzantılarının üçünü birden kapsar.
     *
     * NOT: `yedekalma_dbchk_` öneki bugün ÜRETİLMİYOR (üreten kod yok). Eski sürümlerin
     * bırakmış olabileceği artıklar için listede duruyor; kaldırmak onları yetim bırakırdı.
     */
    public static function ya_temp_prefixes() {
        return [ 'yedekalma_db_', 'yedekalma_full_', 'yedekalma_files_', 'yedekalma_manifest_',
                 'yedekalma_seen_', 'yedekalma_reffiles_', 'yedekalma_deleted_', 'yedekalma_verify_',
                 'yedekalma_dbchk_', 'yedekalma_restore_', 'yedekalma_xdb_',
                 // WP-907: wp-admin motoru + Pro zamanlayıcı aileleri.
                 '.tmp-full-', '.tmp-db-', '.tmp-files-', '.tmp-list-', '.ya-pro-' ];
    }

    /**
     * Yedek dosyası bütünlük/geçerlilik denetimi — geri yükleme ÖNCESİ ve FTP/link ile
     * içe aktarımda çağrılır. Bozuk/eksik/yanlış türde arşifle restore başlatılmasını önler.
     *
     * @param string $path              Doğrulanacak yerel dosya yolu.
     * @param string $expected_checksum Varsa beklenen SHA-256 (uyuşmazsa bozuk sayılır).
     * @param bool   $damga_olc         WP-003 (2026-10-12): döküm damgası ÖLÇÜLÜR (adla sayılmaz).
     *                                  false yalnız damgayı dilim sonunda zaten ölçen parçalı yolda.
     * @return array [ 'ok'=>bool, 'error'=>?string, 'type'=>zip|gz|sql|encrypted,
     *                 'size'=>int, 'entries'=>?int, 'has_db'=>?bool, 'has_files'=>?bool ]
     */
    public static function ya_validate_backup_file( $path, $expected_checksum = '', $damga_olc = true ) {
        if ( ! is_string( $path ) || $path === '' || ! is_file( $path ) || ! is_readable( $path ) ) {
            return [ 'ok' => false, 'error' => __( 'Dosya bulunamadı veya okunamıyor.', 'yedekalma' ) ];
        }
        clearstatcache( true, $path );
        $size = (int) @filesize( $path );
        if ( $size <= 0 ) {
            return [ 'ok' => false, 'error' => __( 'Dosya boş (0 byte) — yedek geçersiz.', 'yedekalma' ) ];
        }

        // Beklenen sağlama varsa önce onu doğrula (transfer/depolama bozulmasını yakalar).
        if ( $expected_checksum !== '' && function_exists( 'hash_file' ) ) {
            $actual = hash_file( 'sha256', $path );
            if ( ! is_string( $actual ) || ! hash_equals( strtolower( $expected_checksum ), strtolower( $actual ) ) ) {
                return [ 'ok' => false, 'error' => __( 'Sağlama (SHA-256) uyuşmuyor — dosya bozulmuş veya değiştirilmiş.', 'yedekalma' ) ];
            }
        }

        $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        $fh = @fopen( $path, 'rb' );
        $magic = $fh ? (string) @fread( $fh, 4 ) : '';
        if ( $fh ) @fclose( $fh );

        // Şifreli arşiv (YAENC) → geçerli; içerik restore sırasında parola ile çözülür.
        if ( self::ya_enc_is_encrypted( $path ) ) {
            return [ 'ok' => true, 'type' => 'encrypted', 'size' => $size,
                     'note' => __( 'Şifreli arşiv — geri yükleme sırasında parola ile çözülecek.', 'yedekalma' ) ];
        }

        // ZIP
        if ( $ext === 'zip' || substr( $magic, 0, 2 ) === 'PK' ) {
            if ( ! class_exists( 'ZipArchive' ) ) {
                return [ 'ok' => false, 'error' => __( 'Sunucuda ZipArchive yok; ZIP arşivi doğrulanamıyor.', 'yedekalma' ) ];
            }
            $zip = new \ZipArchive();
            $rc = $zip->open( $path, \ZipArchive::CHECKCONS );
            if ( $rc !== true ) {
                // ── İKİNCİ KAPI (BKP-102, denetim 2026-08-16) ────────────────────────────
                // Katı CHECKCONS bazı hosting derlemelerinde (CloudLinux alt-php, eski libzip)
                // SAĞLAM arşivlere de hata döndürüyor — client_agent'ta ölçülüp belgelenmiş bir
                // durum. Bu doğrulama artık ÜRETİM yolunda da koştuğu için, katı kipi tek
                // ölçüt yapmak sağlam yedekleri reddedip yedeklemeyi tamamen durdurabilirdi.
                // Bu yüzden ikinci bir kapı var: arşivi gevşek kipte açıp girdileri GERÇEKTEN
                // oku. Örnekleme arşivin BAŞINDAN, ORTASINDAN ve SONUNDAN yapılır — ofset
                // kayması tanımı gereği hatanın olduğu noktadan SONRASINI bozar, dolayısıyla
                // yalnızca baştan örneklemek (client_agent'ın bugünkü davranışı, BKP-109)
                // bozukluğun en olası bölgesini hiç görmez.
                $zip2 = new \ZipArchive();
                if ( $zip2->open( $path ) !== true ) {
                    return [ 'ok' => false, 'error' => sprintf( __( 'ZIP arşivi bozuk veya açılamıyor (hata kodu: %s).', 'yedekalma' ), $rc ) ];
                }
                $n2 = $zip2->numFiles;
                if ( $n2 === 0 ) {
                    $zip2->close();
                    return [ 'ok' => false, 'error' => __( 'ZIP arşivi boş (hiç dosya içermiyor).', 'yedekalma' ) ];
                }
                $probe = array_unique( [ 0, intdiv( $n2, 2 ), $n2 - 1 ] );
                foreach ( $probe as $pi ) {
                    $stx = $zip2->statIndex( $pi );
                    if ( $stx === false ) {
                        $zip2->close();
                        return [ 'ok' => false, 'error' => sprintf( __( 'ZIP arşivi bozuk: %d. girdi okunamadı (kod: %s).', 'yedekalma' ), $pi, $rc ) ];
                    }
                    if ( (int) $stx['size'] === 0 || substr( (string) $stx['name'], -1 ) === '/' ) { continue; }
                    // Tam girdiyi okumak CRC'yi de doğrular; büyük girdilerde ilk 1 MB yeter.
                    $read = @$zip2->getFromIndex( $pi, 1048576 );
                    if ( $read === false ) {
                        $zip2->close();
                        return [ 'ok' => false, 'error' => sprintf( __( 'ZIP arşivi bozuk: %d. girdinin içeriği okunamadı (kod: %s).', 'yedekalma' ), $pi, $rc ) ];
                    }
                }
                $zip2->close();
                // Gevşek kip geçti: arşiv okunabiliyor. Katı kipin reddi büyük olasılıkla
                // hosting'in libzip'inden kaynaklanıyor; sonucu `strict_failed` ile işaretle.
                $zip = new \ZipArchive();
                if ( $zip->open( $path ) !== true ) {
                    return [ 'ok' => false, 'error' => sprintf( __( 'ZIP arşivi açılamadı (hata kodu: %s).', 'yedekalma' ), $rc ) ];
                }
                $strictFailed = $rc;
            }
            $n = $zip->numFiles;
            if ( $n === 0 ) {
                $zip->close();
                return [ 'ok' => false, 'error' => __( 'ZIP arşivi boş (hiç dosya içermiyor).', 'yedekalma' ) ];
            }
            $has_db = false; $has_files = false;
            for ( $i = 0; $i < $n; $i++ ) {
                $nm = $zip->getNameIndex( $i );
                if ( $nm === false ) continue;
                $low = strtolower( $nm );
                if ( strpos( $low, 'database_backup.sql' ) !== false || substr( $low, -4 ) === '.sql' || substr( $low, -7 ) === '.sql.gz' ) {
                    $has_db = true;
                } elseif ( substr( $nm, -1 ) !== '/' && $low !== '.yedekalma-backup.json' ) {   // WP-3804: beyan dosyası "dosya" sayılmaz (yalnız-DB arşivi 'all' görünmesin)
                    $has_files = true;
                }
            }
            $eksik = ( $damga_olc && $has_db ) ? Yedekalma_Arsiv_Yardimci::zip_eksik_dokum( $zip, $__bas ) : '';   // WP-1883: $__bas = dökümün başı
            $zip->close();
            if ( '' !== $eksik ) { return Yedekalma_Arsiv_Yardimci::dokum_eksik_hatasi( $eksik, $__bas ); }
            $out = [ 'ok' => true, 'type' => 'zip', 'size' => $size, 'entries' => $n, 'has_db' => $has_db, 'has_files' => $has_files ];
            if ( isset( $strictFailed ) ) { $out['strict_failed'] = $strictFailed; }
            return $out;
        }

        // GZIP (.gz — çoğunlukla database_backup.sql.gz)
        if ( $ext === 'gz' || substr( $magic, 0, 2 ) === "\x1f\x8b" ) {
            if ( substr( $magic, 0, 2 ) !== "\x1f\x8b" ) {
                return [ 'ok' => false, 'error' => __( '.gz dosyası geçerli gzip başlığı taşımıyor (bozuk).', 'yedekalma' ) ];
            }
            if ( ! function_exists( 'gzopen' ) ) {
                return [ 'ok' => false, 'error' => __( 'Sunucuda gzip desteği yok; .gz doğrulanamıyor.', 'yedekalma' ) ];
            }
            $gz = @gzopen( $path, 'rb' );
            if ( ! $gz ) {
                return [ 'ok' => false, 'error' => __( 'gzip arşivi açılamadı (bozuk).', 'yedekalma' ) ];
            }
            $chunk = @gzread( $gz, 2048 );
            @gzclose( $gz );
            if ( $chunk === false || $chunk === '' ) {
                return [ 'ok' => false, 'error' => __( 'gzip arşivi açıldı ama içerik okunamadı (bozuk).', 'yedekalma' ) ];
            }
            if ( $damga_olc && Yedekalma_Arsiv_Yardimci::dosya_dokum_eksik( $path, true, $__bas ) ) { return Yedekalma_Arsiv_Yardimci::dokum_eksik_hatasi( basename( $path ), $__bas ); }   // WP-1883
            return [ 'ok' => true, 'type' => 'gz', 'size' => $size, 'has_db' => true ];
        }

        // Düz SQL
        if ( $ext === 'sql' ) {
            $fh2 = @fopen( $path, 'rb' );
            $head = $fh2 ? (string) @fread( $fh2, 8192 ) : '';
            if ( $fh2 ) @fclose( $fh2 );
            if ( $head === '' ) {
                return [ 'ok' => false, 'error' => __( 'SQL dosyası okunamadı.', 'yedekalma' ) ];
            }
            if ( ! preg_match( '/\b(CREATE|INSERT|DROP|ALTER|REPLACE|UPDATE|SET|USE)\b|^--|\/\*/i', $head ) ) {
                return [ 'ok' => false, 'error' => __( 'Dosya bir SQL yedeğine benzemiyor (SQL ifadesi bulunamadı).', 'yedekalma' ) ];
            }
            if ( $damga_olc && Yedekalma_Arsiv_Yardimci::dosya_dokum_eksik( $path, false, $__bas ) ) { return Yedekalma_Arsiv_Yardimci::dokum_eksik_hatasi( basename( $path ), $__bas ); }   // WP-1883
            return [ 'ok' => true, 'type' => 'sql', 'size' => $size, 'has_db' => true ];
        }

        return [ 'ok' => false, 'error' => __( 'Desteklenmeyen dosya türü — yalnızca .zip, .sql veya .gz doğrulanabilir.', 'yedekalma' ) ];
    }

    // ══ İSTEMCİ-TARAFLI ŞİFRELEME (BYOK) — run.php/restore.php ile AYNI format ══
    // "YAENC1" | salt(16) | nonce(16) | [len(N,4)|ct]... | len=0 | hmac(32). AES-256-CBC +
    // HMAC-SHA256 (encrypt-then-MAC). Anahtar: PBKDF2-SHA256(pass,salt,200000,64). Her 1 MiB
    // blok bağımsız IV = HMAC(nonce|i)[]. Çözmeden ÖNCE HMAC doğrulanır.
    const YA_ENC_MAGIC = 'YAENC1';

    private static function ya_enc_is_encrypted( $path ) {
        $fh = @fopen( $path, 'rb' ); if ( ! $fh ) return false;
        $m = fread( $fh, 6 ); fclose( $fh );
        return $m === self::YA_ENC_MAGIC;
    }

    private static function ya_enc_encrypt_file( $src, $dst, $pass ) {
        if ( $pass === '' || ! function_exists( 'openssl_encrypt' ) ) return false;
        $in = @fopen( $src, 'rb' ); if ( ! $in ) return false;
        $out = @fopen( $dst, 'wb' ); if ( ! $out ) { fclose( $in ); return false; }
        $salt = random_bytes( 16 ); $nonce = random_bytes( 16 );
        $dk = hash_pbkdf2( 'sha256', $pass, $salt, 200000, 64, true );
        $ek = substr( $dk, 0, 32 ); $mk = substr( $dk, 32, 32 );
        $header = self::YA_ENC_MAGIC . $salt . $nonce;
        fwrite( $out, $header );
        $h = hash_init( 'sha256', HASH_HMAC, $mk ); hash_update( $h, $header );
        $i = 0; $ok = true;
        while ( ! feof( $in ) ) {
            $chunk = fread( $in, 1048576 );
            if ( $chunk === false ) { $ok = false; break; }
            if ( $chunk === '' ) break;
            $iv = substr( hash_hmac( 'sha256', $nonce . pack( 'J', $i ), $mk, true ), 0, 16 );
            $ct = openssl_encrypt( $chunk, 'aes-256-cbc', $ek, OPENSSL_RAW_DATA, $iv );
            if ( $ct === false ) { $ok = false; break; }
            $frame = pack( 'N', strlen( $ct ) ) . $ct;
            fwrite( $out, $frame ); hash_update( $h, $frame ); $i++;
        }
        $term = pack( 'N', 0 ); fwrite( $out, $term ); hash_update( $h, $term );
        fwrite( $out, hash_final( $h, true ) );
        fclose( $in ); fclose( $out );
        if ( ! $ok ) { @unlink( $dst ); return false; }
        return true;
    }

    private static function ya_enc_decrypt_file( $src, $dst, $pass ) {
        if ( $pass === '' || ! function_exists( 'openssl_decrypt' ) ) return false;
        $in = @fopen( $src, 'rb' ); if ( ! $in ) return false;
        if ( fread( $in, 6 ) !== self::YA_ENC_MAGIC ) { fclose( $in ); return false; }
        $salt = fread( $in, 16 ); $nonce = fread( $in, 16 );
        if ( strlen( $salt ) !== 16 || strlen( $nonce ) !== 16 ) { fclose( $in ); return false; }
        $dk = hash_pbkdf2( 'sha256', $pass, $salt, 200000, 64, true );
        $ek = substr( $dk, 0, 32 ); $mk = substr( $dk, 32, 32 );
        $header = self::YA_ENC_MAGIC . $salt . $nonce;
        // PASS 1: HMAC doğrula.
        $h = hash_init( 'sha256', HASH_HMAC, $mk ); hash_update( $h, $header );
        while ( true ) {
            $lenRaw = fread( $in, 4 );
            if ( strlen( $lenRaw ) !== 4 ) { fclose( $in ); return false; }
            hash_update( $h, $lenRaw );
            $len = unpack( 'N', $lenRaw )[1];
            if ( $len === 0 ) break;
            // CERCEVE BOYUT TAVANI - PASS 1 (2026-08-19, IKIZ PARITE KAPISI YAKALADI).
            // PASS 2'de bu tavan VARDI (asagida), PASS 1'de YOKTU - ve PASS 1 ONCE kosar,
            // yani asagidaki tavana SIRA GELMEDEN bellek tukenir. Bozuk/kotucul bir .enc
            // dosyasinda 4 baytlik uzunluk alani 4 GB'a kadar okuma istetebiliyordu:
            //   PHP Fatal error: Allowed memory size exhausted (tried to allocate 2147483672)
            // WordPress icinde bu, geri yuklemeyi 500 ile oldurur.
            //
            // ⚠ AYNI HATANIN UCUNCU KOPYASI: client_agent/ya_encryption.php ve
            // backend/src/Services/UserEncryptionService.php ayni gun duzeltildi; bu kopya
            // ATLANMISTI. Bu deponun bir numarali hata sinifi budur (tekil duzeltme, sinifsal
            // hata) ve bu kez ikiz parite kapisi yakaladi - insan gozu degil.
            // Mesru azami cerceve: 1 MB parca + AES-CBC dolgusu -> 5 MB fazlasiyla yeterli.
            if ( $len > 5 * 1048576 ) { fclose( $in ); return false; }
            $need = $len;
            while ( $need > 0 ) {
                $part = fread( $in, $need );
                if ( $part === '' || $part === false ) { fclose( $in ); return false; }
                hash_update( $h, $part ); $need -= strlen( $part );
            }
        }
        $tag = fread( $in, 32 );
        if ( strlen( $tag ) !== 32 || ! hash_equals( hash_final( $h, true ), $tag ) ) { fclose( $in ); return false; }
        // ENC-109 (denetim 2026-10-14): etiketten SONRA veri kalmamalı (modül ikiziyle AYNI).
        if ( strlen( (string) fread( $in, 1 ) ) !== 0 ) { fclose( $in ); return false; }
        // PASS 2: çöz.
        fseek( $in, 38 );
        $out = @fopen( $dst, 'wb' ); if ( ! $out ) { fclose( $in ); return false; }
        $i = 0; $ok = true;
        while ( true ) {
            $lenRaw = fread( $in, 4 );
            if ( strlen( $lenRaw ) !== 4 ) { $ok = false; break; }
            $len = unpack( 'N', $lenRaw )[1];
            if ( $len === 0 ) break;
            // ⚠ ÇERÇEVE BOYUT TAVANI (denetim 2026-08-13, ARCH-05) — modüldeki ikiziyle AYNI.
            // Bozuk/kesik bir .enc arşivinde bu 4 baytlık uzunluk alanı çöp okunabilir
            // (teorik üst sınır 4 GB); tavan yokken aşağıdaki döngü $ct'yi sınırsız
            // biriktirip süreci BELLEK TÜKENMESİYLE SESSİZCE öldürüyordu. Backend kopyasında
            // (UserEncryptionService) bu sınır zaten vardı, üç istemci kopyasına taşınmamıştı.
            if ( $len > 5 * 1048576 ) { $ok = false; break; }
            $ct = ''; $need = $len;
            while ( $need > 0 ) {
                $part = fread( $in, $need );
                if ( $part === '' || $part === false ) { $ok = false; break 2; }
                $ct .= $part; $need -= strlen( $part );
            }
            $iv = substr( hash_hmac( 'sha256', $nonce . pack( 'J', $i ), $mk, true ), 0, 16 );
            $pt = openssl_decrypt( $ct, 'aes-256-cbc', $ek, OPENSSL_RAW_DATA, $iv );
            if ( $pt === false ) { $ok = false; break; }
            // ENC-109: kısa yazma (disk dolu) = kesik düz metin → başarısız say.
            if ( fwrite( $out, $pt ) !== strlen( $pt ) ) { $ok = false; break; }
            $i++;
        }
        fclose( $in ); fclose( $out );
        if ( ! $ok ) { @unlink( $dst ); return false; }
        return true;
    }

    /** Yerinde şifrele + self-verify (çöz→SHA-256 eşleşmeli). Başarısızsa false → yedek iptal. */
    private static function ya_enc_inplace_verified( $file, $pass ) {
        if ( $pass === '' ) return true;
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            $GLOBALS['ya_enc_last_error'] = 'openssl eklentisi yok';
            return false;
        }
        if ( self::ya_enc_is_encrypted( $file ) ) return true;

        // ── BKP-113 (denetim 2026-08-16): DISK YETERLILIGINI ONCE OLC ──────────────────────
        // Bu fonksiyon zirvede diskte UC kopya tutar: orijinal + `.enc` + self-verify icin
        // cozulen `.encchk`. Disk/kota sinirinda yedek HER TURDA burada oluyor ve donen mesaj
        // "openssl yok ya da self-verify basarisiz" diyordu — disk hic anilmiyordu.
        // Fail-closed davranis DOGRU (kurtarilamaz sifreli arsiv asla yuklenmez), YANLIS olan
        // teshisti. (Modul ikizi client_agent/ya_encryption.php ile AYNI degisiklik.)
        $__sz = (int) @filesize( $file );
        if ( $__sz > 0 ) {
            $__free = self::ya_disk_free( dirname( $file ) );
            if ( $__free !== false && $__free < $__sz * 2 ) {
                $GLOBALS['ya_enc_last_error'] = 'disk yetersiz: sifreleme icin ~'
                    . (int) ceil( $__sz * 2 / 1048576 ) . ' MB bos alan gerekiyor, ~'
                    . (int) floor( $__free / 1048576 ) . ' MB var';
                return false;
            }
        }

        $enc = $file . '.enc';
        if ( ! self::ya_enc_encrypt_file( $file, $enc, $pass ) ) { @unlink( $enc ); return false; }
        $chk = $file . '.encchk';
        $self = self::ya_enc_decrypt_file( $enc, $chk, $pass )
            && hash_equals( (string) hash_file( 'sha256', $file ), (string) hash_file( 'sha256', $chk ) );
        @unlink( $chk );
        if ( ! $self ) {
            @unlink( $enc );
            if ( empty( $GLOBALS['ya_enc_last_error'] ) ) {
                $GLOBALS['ya_enc_last_error'] = 'self-verify basarisiz (sifreleme/cozme tutmadi ya da disk doldu)';
            }
            return false;
        }
        // == AGT-960 (denetim 2026-08-26): ONCE unlink SONRA rename = HER IKI KOPYAYI DA KAYBET ==
        // Eski sira `@unlink($file); if (!@rename(...)) { @unlink($enc); return false; }` idi.
        // Iki ayri hata:
        //   1. GEREKSIZ: POSIX'te `rename()` hedefi ATOMIK degistirir; onceden silmek hicbir sey
        //      kazandirmaz, yalnizca iki dosyanin da olmadigi bir PENCERE acar.
        //   2. YIKICI: rename duserse (izin / farkli dosya sistemi / kota) duz arsiv ZATEN
        //      silinmisti ve catch dali `.enc`i de siliyordu -> saatler suren paketleme +
        //      sifreleme tek bir basarisiz `rename()` ile YOK oluyordu.
        // Yeni davranis: duz arsive DOKUNMA; rename duserse `.enc`i de SILME. Fail-closed yon
        // korunuyor (`false` doner) ama kurtarilabilir durum artik kurtariliyor.
        // IKIZ NOTU: ayni duzeltme `client_agent/ya_encryption.php`te de yapildi ve
        // `scripts/check-twin-parity.mjs` iki govdenin md5'ini karsilastiriyor — birini
        // degistirip digerini birakmak KIRMIZI verir (bu duzeltmede tam olarak oyle oldu).
        if ( ! @rename( $enc, $file ) ) {
            $GLOBALS['ya_enc_last_error'] = 'sifreli arsiv yerine konamadi (rename basarisiz) — '
                . 'duz arsiv ve .enc kopyasi DISKTE BIRAKILDI, elle kurtarilabilir';
            return false;
        }
        return true;
    }

    /**
     * yedekalma API'ye JSON istek (WP HTTP API). Döner: ['code'=>int,'body'=>array|null]
     *
     * ══ WP-409 (denetim 2026-09-02): TEK DENEME, HEDEFTE YETİM ARŞİV BIRAKIYORDU ═══════
     * `upload-complete` çağrıldığında arşiv müşterinin hedefine (Drive/S3/FTP) ZATEN
     * yüklenmiştir. Tek denemede 502/503/504 ya da zaman aşımı alınırsa panel yedeği BAŞARISIZ
     * sayar, hedefte panelin bilmediği bir arşiv kalır (saklama/uzlaştırma onu yönetemez) ve
     * sonraki turda GB'larca veri yeniden üretilip yeniden yüklenir. Modül ikizi
     * (`client_agent/run.php`) aynı işi 3 deneme + artan beklemeyle yapıyor: *"Yedek burada
     * zaten PAKETLENMİŞTİR … kullanıcı saatlerce süren bir yedeğin neden çöpe gittiğini
     * anlamıyordu."* Koruma ikizine taşınmamıştı.
     *
     * ⚠ `$tekrar` YALNIZ BİRİNCİL bilet/tamamlama zincirinde açılır (parçalı ve parçasız
     *   dalların ikisinde de). Sınıflandırma `Yedekalma_Rest_Guard::tekrar_denenebilir()`te:
     *   0/429/5xx denenir, 4xx DENENMEZ (geçersiz istek tekrarı yalnız gecikme üretir).
     * ⚠ FAN-OUT (ek hedef) BİLİNÇLİ olarak tek denemeliktir: birincil tamamlama o noktada ZATEN
     *   yapılmıştır ve fan-out best-effort'tur; hedef başına 25 sn beklemek TAMAMLANMIŞ bir
     *   yedeğin raporunu öldürebilirdi. Hata `fanout-report` ile ZATEN bildiriliyor.
     */
    private static function ya_api( $url, $method, $token, $body, $tekrar = false ) {
        $args = [
            'method'    => $method,
            'timeout'   => 60,
            'headers'   => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ],
            'sslverify' => true,
        ];
        if ( $body !== null ) {
            $args['body'] = wp_json_encode( $body );
        }
        $son = [ 'code' => 0, 'body' => null ];
        $kez = $tekrar ? 3 : 1;
        for ( $i = 1; $i <= $kez; $i++ ) {
            if ( $i > 1 ) { sleep( 5 * $i ); }   // 10 sn, 15 sn — modül ikiziyle AYNI merdiven
            $response = wp_remote_request( $url, $args );
            if ( is_wp_error( $response ) ) { $son = [ 'code' => 0, 'body' => null ]; continue; }
            $code = wp_remote_retrieve_response_code( $response );
            $son  = [ 'code' => $code, 'body' => json_decode( (string) wp_remote_retrieve_body( $response ), true ) ];
            if ( ! Yedekalma_Rest_Guard::tekrar_denenebilir( $code ) ) { break; }
        }
        return $son;
    }

    /** Dosyayı bir URL'e stream eder (PUT, veya $asPost ile POST) - WP HTTP API. Döner: ['code'=>int,'body'=>string] */
    private static function ya_put_stream( $url, $file, $size, $headers, $asPost ) {
        $fp = fopen( $file, 'rb' );
        if ( ! $fp ) return [ 'code' => 0, 'body' => '' ];

        $assoc_headers = [];
        if ( is_array( $headers ) ) {
            foreach ( $headers as $h ) {
                $parts = explode( ':', $h, 2 );
                if ( count( $parts ) === 2 ) {
                    $assoc_headers[ trim( $parts[0] ) ] = trim( $parts[1] );
                } else {
                    $assoc_headers[ trim( $h ) ] = '';
                }
            }
        }

        // We hook into 'http_api_curl' to set CURLOPT_UPLOAD, CURLOPT_INFILE, CURLOPT_INFILESIZE
        $curl_callback = function( &$ch, $r, $url_requested ) use ( $fp, $size, $asPost ) {
            curl_setopt( $ch, CURLOPT_UPLOAD, true );
            curl_setopt( $ch, CURLOPT_INFILE, $fp );
            curl_setopt( $ch, CURLOPT_INFILESIZE, $size );
            if ( $asPost ) {
                curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, 'POST' );
            }
        };

        add_action( 'http_api_curl', $curl_callback, 10, 3 );

        $args = [
            'method'    => $asPost ? 'POST' : 'PUT',
            'headers'   => $assoc_headers,
            'timeout'   => 7200,
            'sslverify' => true,
        ];

        $response = wp_remote_request( $url, $args );

        remove_action( 'http_api_curl', $curl_callback, 10 );
        fclose( $fp );

        if ( is_wp_error( $response ) ) {
            return [ 'code' => 0, 'body' => '' ];
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        return [ 'code' => $code, 'body' => (string) $body ];
    }

    /**
     * ═══ ALICI MODÜL (receiver_post) — EKLENTİ TARAFI (denetim 2026-08-19) ═══
     *
     * "Alıcı Modül" hedefinde yedek, MÜŞTERİNİN kendi depolama sunucusundaki modüle
     * HTTPS + HMAC imzalı POST edilir; yedekalma sunucusunun diskine HİÇ uğramaz. İmzayı
     * panel üretir (bilet içindeki salt/ts/sig); biz yalnız RELAY'iz, sırrı bilmeyiz.
     * İmzalı alanlar SORGU dizesinde gider, gövde = ham bayt.
     *
     * ══ NEDEN SONRADAN EKLENDİ ══
     * Bu yöntemi `client_agent` destekliyordu, eklenti DESTEKLEMİYORDU: `ya_upload_direct()`
     * bilinmeyen yöntemde `ok=false` dönüyordu. Panel "Alıcı Modül"ü her domaine sunar —
     * WordPress kanalından yönetilen bir sitede o hedef seçiliyse yedek HİÇBİR ZAMAN
     * tamamlanamıyordu. "Modül yapamıyorsa SUNMA" ilkesinin buradaki doğru çözümü
     * yöntemi EKLEMEKTİR; hedefi panelden gizlemek müşterinin ödediği özelliği kaldırırdı.
     *
     * Protokol `client_agent/run.php` (ya_receiver_url / ya_receiver_upload) ile BİREBİR:
     * aynı sorgu alanları, aynı `?resume` sorgusu, aynı `offset`/`final` parametreleri,
     * aynı 409 ("devam noktası farklı") davranışı. İki taraf aynı modül sürümüyle konuşur.
     */
    /**
     * Alıcı Modül bileti -> URL-encoded parametre dizesi (parçalı alanlar isteğe bağlı).
     *
     * İKİZİ: `client_agent/run.php::ya_receiver_params()` — gövdesi BİREBİR aynı olmak
     * ZORUNDA ve `scripts/check-twin-parity.mjs` bunu ölçer. Buradaki alan kümesi alıcı
     * modülün imza tabanıyla (`receiver_put|salt|ts|conn_id|checksum|size|filename|domain`)
     * eşleşir; bir tarafta alan eklenip diğerinde unutulursa O KANALDAKİ her yükleme 403 alır.
     */
    private static function ya_receiver_params( $r, $size, $ek = [] ) {
        return http_build_query([
            'conn_id'  => (int)($r['conn_id'] ?? 0),
            'salt'     => (string)($r['salt'] ?? ''),
            'ts'       => (int)($r['ts'] ?? 0),
            'checksum' => (string)($r['checksum'] ?? ''),
            'size'     => (int)($r['size'] ?? $size),
            'filename' => (string)($r['filename'] ?? ''),
            'domain'   => (string)($r['domain'] ?? ''),
            'sig'      => (string)($r['sig'] ?? ''),
        ] + (!empty($r['chunked']) ? ['chunked' => 1] : []) + $ek);
    }
    // SEC-282 ADIM 1: biletteki `chunked` alanı ALICIYA taşınır — modül ikiziyle (run.php)
    //   birebir; gerekçe ve dağıtım sırası orada. Alan yoksa sorgu DEĞİŞMEZ.

    /** Alıcı Modül bileti -> imzalı sorgu dizesi ($ek yalnız YENİ alan ekler; imzalıları EZEMEZ). */
    private static function ya_receiver_url( $r, $size, $ek = array() ) {
        $u = isset( $r['url'] ) ? (string) $r['url'] : '';
        // ── SEC-006 SON ADIM (2026-08-20): BİLET QUERY'DEN ÇIKIYOR ──────────────────────
        // Bilet bugüne dek HEM query'de HEM `X-YA-Ticket` başlığında gidiyordu; başlığa EK
        // olarak göndermek zarar modelini DEĞİŞTİRMEZ (bilet erişim log'una, vekile, CDN'e
        // düşmeye devam eder). Kazanç ancak query KALKINCA gerçekleşir.
        //
        // Query'yi koşulsuz kaldırmak sahayı kırardı: 1.3.8 ve öncesi Alıcı Modül YALNIZ
        // `$_GET` okur. Gönderici alıcının sürümünü BİLMEZ — elindeki tek şey panelin
        // verdiği bilet dizisidir. Kararı SÜRÜMÜ BİLEN taraf veriyor: panel
        // `UploadTicketService` içinde `ReceiverPresence::basliktaYeter()` ile ölçüp
        // `header_only` alanını koyuyor. Alan YOKSA (eski panel) ya da false ise query KALIR.
        //
        // ⚠ FAIL-SAFE YÖN: `! empty()` — alanın YOKLUĞU "query kalsın" demektir. Ters yön
        // eski panel + yeni eklenti birleşiminde her yüklemeyi kırardı.
        //
        // ⚠ İKİZ: `client_agent/run.php::ya_receiver_url()` AYNI değişikliği taşır.
        if ( ! empty( $r['header_only'] ) ) {
            return $u;
        }
        $params = self::ya_receiver_params( $r, $size, $ek );
        return $u . ( strpos( $u, '?' ) !== false ? '&' : '?' ) . $params;
    }

    /**
     * ── SEC-006 (denetim 2026-08-19; WP gönderici ucu 2026-08-20): BİLET BAŞLIKTA DA GİDER ──
     *
     * Bilet alanlarının TAMAMI (`conn_id,salt,ts,sig,checksum,size,filename,domain`) yalnızca
     * URL query'sindeydi. Query, gövdeden farklı olarak HER YERDE loglanır: alıcı sunucunun
     * access log'u, önündeki vekil/CDN, paylaşımlı hostingin ortak log'u. Parçalı yüklemede
     * aynı bilet 24 saat geçerlidir ve nonce TÜKETMEZ (bilinçli: tüketirse kopan yükleme
     * kalıcı kilitlenir) → log'u okuyabilen taraf, `offset` mevcut boyuta eşitken araya çöp
     * bayt yazabilir. Nihai `hash_equals` tutmaz → `@unlink()` → saatlerdir süren yükleme
     * SIFIRDAN başlar. Yani asıl zarar gizlilik değil SÜREKLİLİKtir.
     *
     * Alıcı taraf (`storage_receiver/receiver.php:56`) `X-YA-Ticket` başlığını 2026-08-19'dan
     * beri ZATEN okuyor ve başlığa ÖNCELİK veriyor (`$biletBaslik + $_GET + $_POST`).
     * `client_agent/run.php` gönderici ucunu 2026-08-20'de aldı; bu KOPYA (WordPress kanalı)
     * geride kalmıştı — yani kapı vardı, WP tarafında kimse kullanmıyordu.
     *
     * ⚠ QUERY DE GÖNDERİLMEYE DEVAM EDER (bilinçli): sahadaki Alıcı Modüller kendi hızlarında
     * güncellenir; başlığı tanımayan bir alıcıya yalnız başlıkla gitmek yüklemeyi TAMAMEN
     * kırardı. Başlık yalnızca ÖNCELİKLİDİR; ikisi de aynı değerleri taşıdığı için çakışma
     * yoktur. Bu yüzden ZARAR MODELİ HENÜZ DEĞİŞMEZ — bilet query'den KALKTIĞI gün değişir
     * (alıcı tarafta sürüm geçişi gerektirir). Kazanç bugünden itibaren yalnız yeni alıcılarda.
     *
     * Biçim alıcı tarafın beklediğiyle birebir aynıdır: URL-encoded query string, `parse_str`
     * ile ayrıştırılır. Alıcı 4096 baytı aşan başlığı YOK SAYAR (query yedeği devrede kalır).
     *
     * @return string Başlık değeri; '' ise başlık HİÇ gönderilmemelidir.
     */
    private static function ya_receiver_ticket( $r, $size, $ek = array() ) {
        $t = self::ya_receiver_params( $r, $size, $ek );
        // Akıl sağlığı freni: alıcı 4096 bayttan uzun başlığı yok sayar — göndermeyelim de.
        // (Bugünkü bilet birkaç yüz bayttır; bu sınır ancak anormal bir dosya adıyla aşılır.)
        if ( $t === '' || strlen( $t ) > 4096 ) { return ''; }
        return $t;
    }

    /** TEK ATIMDA yükleme (kanıtlanmış yol) — küçük arşivlerde ve parçalı desteklenmiyorsa. */
    private static function ya_receiver_upload_tek( $r, $localFile, $size ) {
        // SEC-006: bilet başlıkta da gider (query korunur — eski alıcılar kırılmasın).
        $hdr = array( 'Content-Type: application/octet-stream' );
        $bilet = self::ya_receiver_ticket( $r, $size );
        if ( $bilet !== '' ) { $hdr[] = 'X-YA-Ticket: ' . $bilet; }
        $res = self::ya_put_stream( self::ya_receiver_url( $r, $size ), $localFile, $size,
            $hdr, true );
        $c = (int) $res['code'];
        // RCV-001 (denetim 2026-10-12, modül ikiziyle aynı): yanıt kaybı (0/5xx — vekil 504, zaman
        // aşımı) alıcı arşivi doğrulayıp yerine koyarken olabilir; nonce tükendiği için aynı biletle
        // tekrar 403 alınır. `?resume` sorulur: tek atımda `.part` yoktur, `have == size` yalnız arşiv
        // ZATEN doğrulanıp yerindeyse döner (alıcı STO-4002) → başarı. Aksi hâlde eski karar.
        if ( $c === 0 || $c >= 500 ) { return $size > 0 && self::ya_receiver_resume_offset( $r, $size ) === (int) $size; }
        if ( $c < 200 || $c >= 300 ) { return false; }
        $j = json_decode( (string) $res['body'], true );
        return ( is_array( $j ) && isset( $j['status'] ) && $j['status'] === 'success' );
    }

    /** Alıcı Modüle "ne kadarı elinde?" diye sorar. -1 = sorulamadı (eski sürüm ya da hata). */
    private static function ya_receiver_resume_offset( $r, $size ) {
        // SEC-006: `resume` bayrağı da başlığa konur — alıcının yönlendirme kapısı
        // (`empty($_GET['resume']) && empty($biletBaslik['resume'])`) ikisini de tanıyor.
        $args = array(
            'timeout'   => 30,
            'sslverify' => true,
        );
        $bilet = self::ya_receiver_ticket( $r, $size, array( 'resume' => 1 ) );
        if ( $bilet !== '' ) { $args['headers'] = array( 'X-YA-Ticket' => $bilet ); }
        $resp = wp_remote_get( self::ya_receiver_url( $r, $size, array( 'resume' => 1 ) ), $args );
        if ( is_wp_error( $resp ) ) { return -1; }
        if ( (int) wp_remote_retrieve_response_code( $resp ) !== 200 ) { return -1; }
        $j = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
        if ( ! is_array( $j ) || ! isset( $j['status'] ) || $j['status'] !== 'success' || ! isset( $j['have'] ) ) { return -1; }
        return max( 0, (int) $j['have'] );
    }

    /**
     * Dosyanın YALNIZ bir dilimini POST eder. `ya_put_stream`'in parçalı kardeşi.
     *
     * UYARI — curl TRANSPORTU ŞART: dilimleme CURLOPT_READFUNCTION ile yapılır ve o yalnız
     * `http_api_curl` kancasıyla kurulabilir. Başka bir transport seçilirse kanca HİÇ
     * çalışmaz ve BOŞ gövde gider — bu yüzden çağıran taraf parçalı yolu yalnız
     * `curl_init` varken seçer, ayrıca ilerlemeyen ofset HATA sayılır (aşağıda).
     */
    private static function ya_receiver_post_range( $url, $file, $offset, $len, $ekBaslik = array() ) {
        $fp = @fopen( $file, 'rb' );
        if ( ! $fp ) { return array( 'code' => 0, 'body' => '' ); }
        if ( @fseek( $fp, $offset ) !== 0 ) { @fclose( $fp ); return array( 'code' => 0, 'body' => '' ); }
        $kalan = $len;
        $cb = function( &$ch, $rq, $u ) use ( $fp, $len, &$kalan ) {
            curl_setopt( $ch, CURLOPT_UPLOAD, true );
            curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, 'POST' );
            // INFILE de verilir: PHP'de READFUNCTION geri çağrısı ikinci argüman olarak BU akışı
            // alır ve bazı kurulumlarda INFILE ayarlanmadan hiç çağrılmaz (modülde de böyle).
            curl_setopt( $ch, CURLOPT_INFILE, $fp );
            curl_setopt( $ch, CURLOPT_INFILESIZE, $len );
            curl_setopt( $ch, CURLOPT_READFUNCTION, function( $c, $f, $uzunluk ) use ( $fp, &$kalan ) {
                if ( $kalan <= 0 ) { return ''; }
                $veri = fread( $fp, (int) min( $uzunluk, $kalan ) );
                if ( $veri === false ) { return ''; }
                $kalan -= strlen( $veri );
                return $veri;
            } );
        };
        add_action( 'http_api_curl', $cb, 10, 3 );
        $resp = wp_remote_request( $url, array(
            'method'    => 'POST',
            // SEC-006: `Content-Type` SABİT kalır; bilet başlığı ($ekBaslik) yalnız EKLENİR.
            // `+` operatöründe SOL taraf kazandığı için ek başlık onu ezemez.
            'headers'   => array( 'Content-Type' => 'application/octet-stream' )
                           + ( is_array( $ekBaslik ) ? $ekBaslik : array() ),
            'timeout'   => 3600,
            'sslverify' => true,
        ) );
        remove_action( 'http_api_curl', $cb, 10 );
        @fclose( $fp );
        if ( is_wp_error( $resp ) ) { return array( 'code' => 0, 'body' => '' ); }
        return array(
            'code' => (int) wp_remote_retrieve_response_code( $resp ),
            'body' => (string) wp_remote_retrieve_body( $resp ),
        );
    }

    /**
     * AGENT-003 + STO-4002 (modül ikiziyle aynı): bütün baytlar karşıdayken 0 baytlık `final=1`.
     * Akış yükleme KULLANILMAZ (`INFILESIZE=0` bazı libcurl'lerde `chunked`e düşer, vekil reddeder);
     * düz `wp_remote_post` + boş gövde. Dönüş: true = tamam · int = alıcının noktası · false = ret.
     */
    private static function ya_receiver_final_bos( $r, $size ) {
        $bilet = self::ya_receiver_ticket( $r, $size, array( 'offset' => $size, 'final' => 1 ) );
        $resp  = wp_remote_post(
            self::ya_receiver_url( $r, $size, array( 'offset' => $size, 'final' => 1 ) ),
            array(
                // SEC-006: `Content-Type` SABİT kalır; bilet başlığı yalnız EKLENİR.
                'headers'   => array( 'Content-Type' => 'application/octet-stream' )
                               + ( $bilet !== '' ? array( 'X-YA-Ticket' => $bilet ) : array() ),
                'body'      => '',
                'timeout'   => 3600,
                'sslverify' => true,
            )
        );
        $kod = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
        $jj  = is_wp_error( $resp ) ? null : json_decode( (string) wp_remote_retrieve_body( $resp ), true );
        if ( $kod >= 200 && $kod < 300 && is_array( $jj ) && isset( $jj['status'] ) && $jj['status'] === 'success' ) { return true; }
        if ( $kod === 409 && is_array( $jj ) && isset( $jj['have'] ) ) { return max( 0, min( (int) $jj['have'], $size ) ); }
        // 0/5xx (vekil 504, zaman aşımı): hash sürüyor olabilir → nokta yeniden SORULUR.
        if ( $kod === 0 || $kod >= 500 ) { $y = self::ya_receiver_resume_offset( $r, $size ); return $y >= 0 ? min( $y, $size ) : $size; }
        return false;
    }

    /**
     * Alıcı Modüle yükler. Büyük arşivlerde parçalı + DEVAM EDİLEBİLİR (modülde CORE-034).
     *
     * PARÇA BOYU NEDEN SABİT DEĞİL: Alıcı Modülün kendi hız sınırı var (kimliksiz kova
     * 30/dk + 300/saat). Sabit 64 MB parçayla 40 GB'lık bir arşiv 640 istek eder ve yükleme
     * KENDİ hız sınırını yakardı. Parça boyu dosyayla büyür -> istek sayısı ~100'ü geçmez.
     *
     * MODÜLDEN BİLİNÇLİ TEK FARK: üst sınır 2 GB değil 1 GB. 2147483648 sabiti 32-bit PHP'de
     * taşar; WordPress henüz 32-bit hostlarda koşuyor. Davranış farkı yalnız ~100 GB üstünde
     * başlar (altında parça boyunu zaten size/100 belirler), yani sahada görünmez.
     */
    private static function ya_receiver_upload( $r, $localFile, $size ) {
        if ( ! is_array( $r ) || empty( $r['url'] ) ) { return false; }
        $size = (int) $size;
        if ( $size <= 0 || ! is_file( $localFile ) ) { return false; }

        $parcaBoy = (int) min( 1073741824, max( 268435456, (int) ceil( $size / 100 ) ) );
        // Küçük dosya, ya da curl transportu yok -> kanıtlanmış tek-atım yolu.
        if ( $size <= $parcaBoy * 2 || ! function_exists( 'curl_init' ) ) {
            return self::ya_receiver_upload_tek( $r, $localFile, $size );
        }

        $offset = self::ya_receiver_resume_offset( $r, $size );
        if ( $offset < 0 ) { return self::ya_receiver_upload_tek( $r, $localFile, $size ); } // eski modül: parçalı bilmiyor
        if ( $offset > $size ) { $offset = 0; }

        // ── AGENT-003 İKİZİ + STO-4002: DEVAM NOKTASI BOYUTA *EŞİT* OLABİLİR — HER YERDE ──
        // AGENT-003 `offset === size`ı yalnız DÖNGÜ ÖNCESİ ele alıyordu. Son parçada alıcı
        // tüm `.part`ı hash'lerken vekil 504 döner; resume/409 `have == size` verir ve döngü
        // `final` göndermeden biterdi. Artık HER geçişte 0 baytlık `final=1` (`ya_receiver_final_bos`),
        // alıcı hash'i bitirene dek artan beklemeyle EN ÇOK 6 kez — modül ikiziyle aynı.
        $hata = 0;
        $tur  = 0;
        $ustSinir = 500; // 100 parça + yeniden denemeler için geniş pay; sonsuz döngü emniyeti
        $finalDeneme = 0;
        while ( true ) {
            if ( ++$tur > $ustSinir ) { return false; }
            if ( $offset >= $size ) {
                if ( ++$finalDeneme > 6 ) { return false; }
                if ( $finalDeneme > 1 ) { sleep( min( 60, 15 * ( $finalDeneme - 1 ) ) ); }
                $s = self::ya_receiver_final_bos( $r, $size );
                if ( ! is_int( $s ) ) { return $s; }
                $offset = $s;   // 409: alıcının gerçek noktası (== size ise hash sürüyor → bekle)
                continue;
            }
            $bu  = (int) min( $parcaBoy, $size - $offset );
            $son = ( ( $offset + $bu ) >= $size );

            // SEC-006: parçalı yolda da bilet başlıkta gider; `offset`/`final` bayrakları da
            // başlığa konur (alıcı ikisini de `$biletBaslik + $_GET + $_POST` ile okur).
            $bilet = self::ya_receiver_ticket( $r, $size, array( 'offset' => $offset, 'final' => $son ? 1 : 0 ) );
            $res = self::ya_receiver_post_range(
                self::ya_receiver_url( $r, $size, array( 'offset' => $offset, 'final' => $son ? 1 : 0 ) ),
                $localFile, $offset, $bu,
                $bilet !== '' ? array( 'X-YA-Ticket' => $bilet ) : array()
            );
            $code = (int) $res['code'];
            $j    = json_decode( (string) $res['body'], true );

            if ( $code >= 200 && $code < 300 && is_array( $j ) && isset( $j['status'] ) && $j['status'] === 'success' ) {
                if ( $son ) { return true; }
                // Modülün bildirdiği ilerlemeye GÜVEN (bizim saydığımıza değil): tek doğru kaynak odur.
                $yeni = isset( $j['have'] ) ? (int) $j['have'] : ( $offset + $bu );
                // İLERLEMEYEN OFSET = HATA. Modülde bu kontrol yok çünkü orada ham curl kullanılır
                // ve gövde her zaman gider. Burada WP HTTP API araya giriyor: curl DIŞI bir
                // transport seçilirse `http_api_curl` kancası hiç çalışmaz, BOŞ gövde POST edilir ve
                // modül "success, have=<değişmedi>" der -> SONSUZ DÖNGÜ. İlerleme yoksa hata sayalım.
                if ( $yeni <= $offset ) {
                    if ( ++$hata >= 3 ) { return false; }
                    continue;
                }
                $offset = min( $yeni, $size );
                $hata = 0;
                continue;
            }

            // 409 = devam noktası farklı (yanıtı kaybolmuş bir parça aslında yazılmış olabilir).
            if ( $code === 409 && is_array( $j ) && isset( $j['have'] ) ) {
                $offset = max( 0, min( (int) $j['have'], $size ) );
                $hata = 0;
                continue;
            }

            if ( ++$hata >= 3 ) { return false; }
            sleep( 2 * $hata );
            $yeniOfs = self::ya_receiver_resume_offset( $r, $size );
            if ( $yeniOfs >= 0 ) { $offset = min( $yeniOfs, $size ); }
        }   // çıkış yalnız `return` ile: final başarılı (true) ya da tavan/ret (false)
    }

    /** Ticket'a göre doğrudan yükleme dispatcher'ı. Döner: ['ok'=>bool,'remote_id'=>string] */
    /**
     * @param bool $mayMove Domain-içi hedefte arşiv KOPYALANMAK yerine TAŞINABİLİR mi?
     *                      Yalnız arşive başka hiçbir hedefin ihtiyacı kalmadığında true.
     */
    private static function ya_upload_direct( $t, $zipPath, $size, $mayMove = false ) {
        $method  = isset( $t['method'] ) ? $t['method'] : '';
        $headers = ( isset( $t['headers'] ) && is_array( $t['headers'] ) ) ? $t['headers'] : [];
        $url     = isset( $t['url'] ) ? $t['url'] : ( isset( $t['upload_url'] ) ? $t['upload_url'] : ( isset( $t['session_url'] ) ? $t['session_url'] : '' ) );

        if ( $method === 'byos_put' ) {
            $bp = isset( $t['byos'] ) && is_array( $t['byos'] ) ? $t['byos'] : [];
            return [ 'ok' => self::ya_byos_upload( $bp, $zipPath ), 'remote_id' => '' ];
        }
        // DOMAIN İÇİ (local_link): url YOK — yedek WP sunucusunda BİZİM yolumuza kaydedilir.
        if ( $method === 'local_link' ) {
            return self::ya_local_link_store( $t, $zipPath, $mayMove );
        }
        // ALICI MODÜL: adres $t['url'] DEĞİL $t['receiver']['url'] — bu yüzden aşağıdaki
        // boş-url erken çıkışından ÖNCE ele alınır (denetim 2026-08-19).
        if ( $method === 'receiver_post' ) {
            $rcv = ( isset( $t['receiver'] ) && is_array( $t['receiver'] ) ) ? $t['receiver'] : array();
            if ( empty( $rcv['url'] ) ) {
                return [ 'ok' => false, 'remote_id' => '', 'detail' => 'Alıcı Modül adresi bilette yok' ];
            }
            // remote_id BOŞ bırakılır: panel bu hedefte yolu bilet anında kendisi yazar
            // (UploadTicketService -> backups.remote_id). Modül de aynı şekilde boş gönderir.
            return [ 'ok' => self::ya_receiver_upload( $rcv, $zipPath, $size ), 'remote_id' => '' ];
        }
        // 1.68.0 STO-501/502: parça adresleri bilette ayrı ayrı; her istek SSRF kapısından geçer.
        if ( class_exists( 'Yedekalma_Parcali_Yukleme' ) && in_array( $method, Yedekalma_Parcali_Yukleme::yontemler(), true ) ) {
            $http = function ( $y, $u, $h, $g ) {
                return self::ya_url_is_safe( $u ) ? yedekalma_parcali_wp_http( $y, $u, $h, $g )
                    : array( 'code' => 0, 'body' => '', 'headers' => array(), 'err' => 'SSRF korumasi reddetti' );
            };
            $r = Yedekalma_Parcali_Yukleme::yukle( $t, $zipPath, $size, $http );
            return array( 'ok' => ! empty( $r['ok'] ), 'remote_id' => (string) $r['remote_id'], 'detail' => (string) $r['detail'],
                's3_upload_id' => (string) ( isset( $r['s3_upload_id'] ) ? $r['s3_upload_id'] : '' ),
                's3_etag' => (string) ( isset( $r['s3_etag'] ) ? $r['s3_etag'] : '' ),
                'upload_uncertain' => ! empty( $r['belirsiz'] ) );   // STO-102/104/107
        }
        // NOT: burada eskiden `if ( $url === '' ) return ...` vardı. BİLİNMEYEN bir yöntem
        // (adres taşımayan bilet) oraya düşüyor ve fonksiyonun SONUNDAKİ `unsupported`
        // bayrağına HİÇ ulaşamıyordu — yani "yöntemi uygulamıyorum" sinyali sessiz kalıyordu.
        // Adres kontrolü artık ADRES BEKLEYEN dalların kendi işi; fonksiyonun sonu yalnızca
        // "bu yöntem eklentide YOK" demektir. (denetim 2026-08-19)
        $adresYok = [ 'ok' => false, 'remote_id' => '',
                      'detail' => 'Panel bileti yükleme adresi taşımıyor (' . $method . ')' ];

        // SEC-002: YUKLEME yolu SSRF'ten HIC gecmiyordu; `ya_url_is_safe()` korumayi IDDIA
        // eden ama HIC CAGRILMAYAN bir olu sembol'du. (`receiver_post` HARIC: musterinin
        // KENDI hedefi, ic ag mesru; dogrulamasi imza/bilet tarafinda.)
        if ( in_array( $method, array( 's3_put', 'gdrive_resumable', 'oauth_put', 'oauth_post' ), true ) && $url !== '' && ! self::ya_url_is_safe( $url ) ) {
            return array( 'ok' => false, 'remote_id' => '', 'detail' => 'Yukleme adresi guvenli degil (yalniz https + genel IP): SSRF korumasi reddetti.' );
        }
        if ( $method === 's3_put' ) {
            if ( $url === '' ) { return $adresYok; }
            if ( ! empty( $t['content_md5'] ) ) { $headers[] = 'Content-MD5: ' . base64_encode( (string) md5_file( $zipPath, true ) ); }   // 1.68.0 Object Lock
            $r = self::ya_put_stream( $url, $zipPath, $size, $headers, false );
            return [ 'ok' => ( $r['code'] >= 200 && $r['code'] < 300 ), 'remote_id' => '' ];
        }
        if ( $method === 'gdrive_resumable' ) {
            if ( $url === '' ) { return $adresYok; }
            $h = [ 'Content-Type: application/octet-stream', 'Content-Range: bytes 0-' . max( 0, $size - 1 ) . '/' . $size ];
            $r = self::ya_put_stream( $url, $zipPath, $size, $h, false );
            $ok = ( $r['code'] === 200 || $r['code'] === 201 );
            $rid = '';
            if ( $ok ) { $j = json_decode( $r['body'], true ); $rid = ( is_array( $j ) && ! empty( $j['id'] ) ) ? $j['id'] : ''; if ( $rid === '' ) $ok = false; }
            return [ 'ok' => $ok, 'remote_id' => $rid ];
        }
        if ( $method === 'oauth_put' || $method === 'oauth_post' ) {
            if ( $url === '' ) { return $adresYok; }
            $r = self::ya_put_stream( $url, $zipPath, $size, $headers, ( $method === 'oauth_post' ) );
            $ok = ( $r['code'] >= 200 && $r['code'] < 300 );
            $rid = '';
            if ( $ok && ! empty( $t['return_id'] ) ) {
                $j = json_decode( $r['body'], true );
                $idf = isset( $t['id_field'] ) ? $t['id_field'] : 'id';
                $rid = ( is_array( $j ) && ! empty( $j[ $idf ] ) ) ? $j[ $idf ] : '';
                if ( $rid === '' ) $ok = false;
            }
            return [ 'ok' => $ok, 'remote_id' => $rid ];
        }
        // ── DÜŞÜLEN YÖNTEM: SEBEBİ TAŞI (denetim 2026-08-19) ──────────────────
        // Eskiden burada çıplak `ok=false` dönüyordu ve çağıran ("upload_failed") sebebi
        // öğrenemiyordu: `receiver_post` tıpkı böyle, hiçbir iz bırakmadan aylarca düştü.
        // `unsupported` bayrağı, fan-out'taki DESTEK LİSTESİ ile bu dispatcher AYRIŞIRSA
        // hatanın sessiz kalmamasını sağlar (bkz. ya_fanout_extras).
        return [ 'ok' => false, 'remote_id' => '', 'unsupported' => true,
                 'detail' => 'Bu yükleme yöntemi WordPress eklentisinde uygulanmıyor: ' . $method ];
    }

    /** Müşterinin kendi FTP/FTPS/SFTP'sine doğrudan yükleme (BYOS). */
    /**
     * #20 SFTP host-key TOFU. ssh2_connect sonrası, auth ÖNCESİ çağrılır. Parmak izini
     * wp_options'ta (yedekalma_known_hosts) saklar; sonraki bağlantılarda karşılaştırır.
     * Uyuşmazlık → MITM olası → false (BYOS parolası sahte sunucuya gönderilmez).
     */
    private static function sftp_tofu( $conn, $host, $port ) {
        if ( ! function_exists( 'ssh2_fingerprint' ) ) return true;
        $fp = @ssh2_fingerprint( $conn, SSH2_FINGERPRINT_SHA1 | SSH2_FINGERPRINT_HEX );
        if ( ! is_string( $fp ) || $fp === '' ) return true;
        $known = get_option( 'yedekalma_known_hosts', [] );
        if ( ! is_array( $known ) ) $known = [];
        $key = strtolower( (string) $host ) . ':' . (int) $port;
        if ( isset( $known[ $key ] ) && is_string( $known[ $key ] ) ) {
            return hash_equals( $known[ $key ], $fp );
        }
        $known[ $key ] = $fp; // TOFU: ilk bağlantı → güven + kaydet
        update_option( 'yedekalma_known_hosts', $known, false );
        return true;
    }

    private static function ya_byos_upload( $bp, $localFile ) {
        $protocol  = isset( $bp['protocol'] ) ? $bp['protocol'] : 'ftp';
        $host      = isset( $bp['host'] ) ? $bp['host'] : '';
        // SSRF: BYOS host'u iç ağ/metadata olamaz.
        if ( ! self::ya_host_is_public( $host ) ) return false;
        $port      = (int) ( isset( $bp['port'] ) ? $bp['port'] : ( $protocol === 'sftp' ? 22 : 21 ) );
        $username  = isset( $bp['username'] ) ? $bp['username'] : '';
        $password  = isset( $bp['password'] ) ? $bp['password'] : '';
        $directory = isset( $bp['directory'] ) ? $bp['directory'] : '/';
        $fileName  = isset( $bp['filename'] ) ? $bp['filename'] : basename( $localFile );

        if ( $protocol === 'sftp' ) {
            if ( ! function_exists( 'ssh2_connect' ) ) return false;
            $conn = @ssh2_connect( $host, $port );
            if ( ! $conn || ! self::sftp_tofu( $conn, $host, $port ) ) return false; // #20 host-key TOFU
            if ( ! @ssh2_auth_password( $conn, $username, $password ) ) return false;
            $sftp = @ssh2_sftp( $conn );
            if ( ! $sftp ) return false;
            $b = 'ssh2.sftp://' . intval( $sftp );
            // QA-269 (denetim 2026-09-25): 0750 — burası UZAK BYOS hedefidir (ssh2.sftp akışı),
            // yerel disk değil; içine müşterinin yedek arşivi yazılır. `others` biti kalktı.
            // 0700 DEĞİL: hedef üçüncü bir sunucudur ve oradaki kimlik modelini ÖLÇEMEYİZ —
            // hedef bir Alıcı Modül kurulumuysa dosyayı SFTP kullanıcısı yazar, PHP okur (farklı
            // kimlikler) ve 0700 okumayı kırardı. Grup okuması o kurulum için bırakıldı.
            if ( ! is_dir( $b . $directory ) ) @mkdir( $b . $directory, 0750, true );
            $stream = @fopen( $b . rtrim( $directory, '/' ) . '/' . $fileName, 'w' );
            if ( ! $stream ) return false;
            $lf = @fopen( $localFile, 'r' );
            if ( ! $lf ) { @fclose( $stream ); return false; }
            while ( ! feof( $lf ) ) { fwrite( $stream, fread( $lf, 8192 ) ); }
            @fclose( $lf ); @fclose( $stream );
            return true;
        }

        if ( ! function_exists( 'ftp_connect' ) ) return false;
        $conn = @ftp_connect( $host, $port, 20 );
        if ( ! $conn && function_exists( 'ftp_ssl_connect' ) ) $conn = @ftp_ssl_connect( $host, $port, 20 );
        if ( ! $conn ) return false;
        if ( ! @ftp_login( $conn, $username, $password ) ) { @ftp_close( $conn ); return false; }
        @ftp_pasv( $conn, true );
        if ( $directory !== '' && $directory !== '/' ) {
            $parts = array_filter( explode( '/', trim( $directory, '/' ) ) );
            $acc = '';
            foreach ( $parts as $part ) {
                $acc .= '/' . $part;
                if ( ! @ftp_chdir( $conn, $acc ) ) { if ( @ftp_mkdir( $conn, $acc ) ) @ftp_chdir( $conn, $acc ); }
            }
        }
        $ok = @ftp_put( $conn, $fileName, $localFile, FTP_BINARY );
        @ftp_close( $conn );
        return (bool) $ok;
    }

    /** Tek bir zip katmanını uygula: SQL (db modunda) + dosyalar (files modunda) ABSPATH'e. */
    /**
     * AGENT-002: bir arşiv girdisi kullanıcının HARİÇ TUTMA listesine giriyor mu?
     *
     * client_agent/restore.php::ya_path_excluded ile AYNI eşleştirme kuralı:
     *  · birebir eşleşme                    (`wp-config.php`)
     *  · klasör öneki + '/' ile alt ağaç    (`wp-content/uploads` → `wp-content/uploads/a/b.jpg`)
     *  · panel `dosya/` önekli yol gönderebilir → önek soyulmuş hâliyle de karşılaştırılır
     * Karşılaştırma büyük/küçük harf duyarsız (Windows/macOS kaynaklı arşivler için).
     */
    /**
     * BKP-201: bu bileşen geri yüklenecek mi?
     * `components{}` gönderilmediyse (eski panel) mod kararı geçerli → daima true.
     * client_agent/restore.php::ya_comp_on ile AYNI semantik.
     */
    private static function ya_comp_on( $compSel, $key ) {
        return ( $compSel === null ) ? true : ! empty( $compSel[ $key ] );
    }


    private static function ya_rest_path_excluded( $rel, $excludePaths ) {
        if ( empty( $excludePaths ) || ! is_array( $excludePaths ) ) { return false; }
        $r = strtolower( trim( str_replace( '\\', '/', (string) $rel ), '/' ) );
        if ( $r === '' ) { return false; }
        foreach ( $excludePaths as $ex ) {
            $e = strtolower( trim( str_replace( '\\', '/', (string) $ex ), '/' ) );
            if ( $e === '' ) { continue; }
            if ( strpos( $e, 'dosya/' ) === 0 ) { $e = substr( $e, 6 ); }
            if ( $e === '' ) { continue; }
            if ( $r === $e ) { return true; }
            if ( strpos( $r, $e . '/' ) === 0 ) { return true; }
        }
        return false;
    }

    /**
     * ═══ WP-501 EKİ: "AUTH_KEY DEĞİŞİYOR" UYARISI (denetim 2026-08-19) ═══
     *
     * Kullanıcı `wp-config.php`'yi bilerek geri yüklediğinde ÖLÇÜLEBİLİR bir yan etki var:
     * bu eklentinin saklı sırları — panel API token'ı, `pull_secret` ve **BYOK yedek şifreleme
     * parolası** — `AUTH_KEY`'den türetilen bir anahtarla şifreleniyor
     * (`Yedekalma_Auth::get_secret_key()` = sha256(AUTH_KEY . 'yedekalma_plugin')).
     * Arşivdeki `wp-config.php` FARKLI bir AUTH_KEY taşıyorsa, geri yükleme sonrası üçü de
     * ÇÖZÜLEMEZ hâle gelir: panel bağlantısı kopar ve şifreli arşivlerin parolası bu siteden
     * bir daha okunamaz. Kullanıcı bunu ancak bir sonraki yedekte ya da felaket gününde öğrenirdi.
     *
     * BURADA HİÇBİR ŞEY YAZILMAZ — yalnız TESPİT edilir ve sonuca taşınır. Yeniden şifreleme
     * (sessizce taşıma) daha iyi olurdu ama yanlış ayrıştırılan bir AUTH_KEY ÇALIŞAN bir
     * bağlantıyı bozardı; o yüzden belirsizlikte (kaçış dizisi içeren sabit, okunamayan girdi)
     * HİÇBİR ŞEY YAPILMAZ. Bilgi > sessiz onarım denemesi.
     *
     * @return bool true = arşivdeki AUTH_KEY çalışandan FARKLI (kesin olarak ölçüldü)
     */
    private static function ya_archive_authkey_differs( $zip ) {
        if ( ! defined( 'AUTH_KEY' ) || ! AUTH_KEY ) { return false; }   // fallback anahtar AUTH_KEY'e bağlı değil
        $raw = false;
        foreach ( array( 'wp-config.php', 'dosya/wp-config.php' ) as $ad ) {
            $r = @$zip->getFromName( $ad );
            if ( is_string( $r ) && $r !== '' ) { $raw = $r; break; }
        }
        if ( ! is_string( $raw ) || $raw === '' ) { return false; }
        if ( ! preg_match( '/define\(\s*([\x27"])AUTH_KEY\1\s*,\s*([\x27"])(.*?)\2\s*\)/s', $raw, $m ) ) { return false; }
        $arsiv = $m[3];
        // KAÇIŞ DİZİSİ VARSA ÖLÇME: '\'' / '\\' gibi bir sabiti ham okumak yanlış değer verir
        // ve YANLIŞ BİR "değişti" uyarısı üretir. Emin değilsek sessiz kalırız.
        if ( strpos( $arsiv, '\\' ) !== false ) { return false; }
        if ( $arsiv === '' ) { return false; }
        return ! hash_equals( (string) AUTH_KEY, $arsiv );
    }

    /** SSRF koruması: yalnızca https + public IP (metadata/iç ağ engeli). */
    private static function ya_url_is_safe( $url ) {
        return self::ya_url_vet( $url ) !== false;
    }

    /**
     * URL'i doğrular VE çözülen (vetlenen) IP'yi döndürür.
     * @return array{host:string,ip:string,port:int}|false
     */
    private static function ya_url_vet( $url ) {
        $p = @parse_url( $url );
        if ( ! is_array( $p ) || strtolower( isset( $p['scheme'] ) ? $p['scheme'] : '' ) !== 'https' || empty( $p['host'] ) ) return false;
        $host = $p['host'];
        $ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : @gethostbyname( $host );
        if ( ! $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) return false;
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) return false;
        return array( 'host' => $host, 'ip' => $ip, 'port' => isset( $p['port'] ) ? (int) $p['port'] : 443 );
    }

    /**
     * Bir URL'den dosyayı indirir (geri yükleme + doğrulama). WP-451/454 (denetim 2026-10-15):
     * akış `Yedekalma_Url_Indirici`de — ilk istek Range'siz TEK AKIŞ (bilet bir kez doğrulanır),
     * Range yalnız kopma sonrası DEVAM; 401/403 → `ya_indirme_hatasi()` `ticket_expired` verir.
     * SSRF kapısı (`ya_url_vet` + IP pinleme + `dl_baslik_soy`) aynen geçerli; vet buradan enjekte edilir.
     */
    private static function ya_url_download( $url, $headers, $dest ) {
        return Yedekalma_Url_Indirici::indir( (string) $url, is_array( $headers ) ? $headers : [], $dest,
            function ( $u ) { return self::ya_url_vet( $u ); } );
    }

    /** WP-451: indirme hatasının panele gidecek kodu — bilet/kimlik reddi `download_failed`ten AYRI. */
    private static function ya_indirme_hatasi( $byos ) {
        if ( ! $byos && Yedekalma_Url_Indirici::$hata === 'ticket_expired' ) {
            return [ 'error' => 'ticket_expired', 'detail' => Yedekalma_Url_Indirici::$detay ];
        }
        return [ 'error' => 'download_failed' ];
    }

    /** SSRF: host adı genel (public) bir IP'ye mi çözülüyor? İç/özel/metadata → false. */
    private static function ya_host_is_public( $host ) {
        if ( $host === '' ) return false;
        $ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : @gethostbyname( $host );
        if ( ! $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) return false;
        return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
    }

    /** BYOS FTP/FTPS/SFTP'den indirir. */
    private static function ya_byos_download( $bp, $dest ) {
        $protocol  = isset( $bp['protocol'] ) ? $bp['protocol'] : 'ftp';
        $host      = isset( $bp['host'] ) ? $bp['host'] : '';
        // SSRF: BYOS host'u iç ağ/metadata olamaz.
        if ( ! self::ya_host_is_public( $host ) ) return false;
        $port      = (int) ( isset( $bp['port'] ) ? $bp['port'] : ( $protocol === 'sftp' ? 22 : 21 ) );
        $username  = isset( $bp['username'] ) ? $bp['username'] : '';
        $password  = isset( $bp['password'] ) ? $bp['password'] : '';
        $directory = isset( $bp['directory'] ) ? $bp['directory'] : '/';
        $fileName  = isset( $bp['filename'] ) ? $bp['filename'] : '';
        $remote    = rtrim( $directory, '/' ) . '/' . $fileName;

        if ( $protocol === 'sftp' ) {
            if ( ! function_exists( 'ssh2_connect' ) ) return false;
            $conn = @ssh2_connect( $host, $port );
            if ( ! $conn || ! self::sftp_tofu( $conn, $host, $port ) ) return false; // #20 host-key TOFU
            if ( ! @ssh2_auth_password( $conn, $username, $password ) ) return false;
            $sftp = @ssh2_sftp( $conn );
            if ( ! $sftp ) return false;
            // ── WP-504: UZAKTAKİ BOYUTU ÖNCE ÖĞREN, SONRA KARŞILAŞTIR ────────────────────
            // Eskiden `stream_copy_to_stream()` dönüşü ATILIYOR ve başarı yalnız
            // `filesize > 22` ile ölçülüyordu → kopya yarıda kesildiğinde (ağ, kota, disk)
            // KESİK arşiv "indirildi" sayılıyor ve doğrudan sitenin üzerine yazılıyordu.
            $rstat = @ssh2_sftp_stat( $sftp, $remote );
            $rsize = ( is_array( $rstat ) && isset( $rstat['size'] ) ) ? (int) $rstat['size'] : -1;
            $in = @fopen( 'ssh2.sftp://' . intval( $sftp ) . $remote, 'r' );
            if ( ! $in ) return false;
            $out = @fopen( $dest, 'w' );
            if ( ! $out ) { @fclose( $in ); return false; }
            $copied = stream_copy_to_stream( $in, $out );
            @fclose( $in ); @fclose( $out );
            clearstatcache();
            if ( $copied === false ) { return false; }
            $got = (int) @filesize( $dest );
            if ( $rsize >= 0 && ( (int) $copied !== $rsize || $got !== $rsize ) ) { return false; }
            return $got > 22;
        }

        if ( ! function_exists( 'ftp_connect' ) ) return false;
        $conn = @ftp_connect( $host, $port, 30 );
        if ( ! $conn && function_exists( 'ftp_ssl_connect' ) ) $conn = @ftp_ssl_connect( $host, $port, 30 );
        if ( ! $conn ) return false;
        if ( ! @ftp_login( $conn, $username, $password ) ) { @ftp_close( $conn ); return false; }
        @ftp_pasv( $conn, true );
        // WP-504: uzaktaki boyut (destekleniyorsa) — indirme SONRASI karşılaştırılır.
        $rsize = (int) @ftp_size( $conn, ltrim( $remote, '/' ) ); // -1 = sunucu bildirmiyor
        $ok = @ftp_get( $conn, $dest, ltrim( $remote, '/' ), FTP_BINARY );
        @ftp_close( $conn );
        clearstatcache();
        if ( ! $ok ) { return false; }
        $got = (int) @filesize( $dest );
        if ( $rsize >= 0 && $got !== $rsize ) { return false; } // kesik aktarım
        return $got > 22;
    }

    /**
     * Parçalı DB yedeği (.sql.gz, birleşik gzip) STREAMING geri yükleme — gzopen/gzgets ile
     * satır satır okuyup ifadeleri ';' sonunda tek tek çalıştırır (büyük DB + düşük bellek).
     * RST-1621 (2026-10-15): DÜZ `.sql` de buradan geçer (`gzopen()` şeffaf okur). Eski `ya_import_sql()`
     * (tamamı bellekte + tek `multi_query()`: DDL toleransı yok, `max_allowed_packet`, ~2× bellek;
     * modül ikizi AGT-707) SİLİNDİ — çağıranlar dökümü diske akıtıp buraya verir. GERİ EKLEMEYİN.
     */
    public static function ya_import_sqlgz( $gzPath, $m = null ) {
        if ( ! function_exists( 'gzopen' ) ) { return [ 'ok' => false, 'error' => 'no_zlib' ]; }   // AGT-016
        global $wpdb;
        // RST-302: hedef bağlantı verilmezse sitenin KENDİ veritabanı (eski davranış).
        if ( ! ( $m instanceof mysqli ) ) { $m = isset( $wpdb->dbh ) ? $wpdb->dbh : null; }
        if ( ! ( $m instanceof mysqli ) ) return [ 'ok' => false, 'error' => 'no_mysqli' ];
        // ── BKP-204 (denetim 2026-08-16): ÖN TARAMA — TEK BAYT UYGULAMADAN ÖNCE ─────────
        // Eskiden `YEDEKALMA_DUMP_COMPLETE` damgası yalnızca döngü BİTTİKTEN sonra kontrol
        // ediliyordu: yarım bir dökümün DROP/CREATE/INSERT ifadeleri canlı veritabanına
        // ZATEN uygulanmış oluyor, sonra "kısmi geri yükleme iptal edildi" deniyordu.
        // Rollback yok (DDL transaction dışıdır, üstelik FOREIGN_KEY_CHECKS=0 ile koşuyor) —
        // yani mesaj gerçeği tarif etmiyordu ve yanlış bilgi hasardan tehlikelidir.
        // client_agent bunu CORE-011 ile ön taramaya çevirmişti (restore.php: CORE-011 on taramasi);
        // aynı dosyadaki düz `.sql` yolu (ya_import_sql) da baştan beri ön kontrol yapıyor —
        // atlanan yalnız `.sql.gz` dalıydı.
        // İki geçiş: önce damgayı ara (yalnız okuma), sonra uygula.
        $pre = @gzopen( $gzPath, 'rb' );
        if ( ! $pre ) return [ 'ok' => false, 'error' => 'gz_open_failed' ];
        $preComplete = false; $preBytes = 0; $preBas = ''; $preSatirBasi = true;
        while ( ! gzeof( $pre ) ) {
            $pl = gzgets( $pre, 1048576 );
            if ( $pl === false ) break;
            if ( strlen( $preBas ) < 512 ) { $preBas .= substr( $pl, 0, 512 ); }   // WP-510: başlık damgası
            $preBytes += strlen( $pl );
            // WP-4006: damga yalnız SATIR BAŞINDAKİ `--` yorumunda; satır ORTASI gzgets parçası sayılmaz (WP-512).
            if ( $preSatirBasi && Yedekalma_Arsiv_Yardimci::dump_damga_satirda_mi( "\n" . $pl ) ) { $preComplete = true; break; }
            $preSatirBasi = ( substr( $pl, -1 ) === "\n" );
        }
        @gzclose( $pre );
        // Eski (işaretsiz) yedeklerle uyum: `ya_import_sql` ile AYNI eşik — 2 KB altındaki
        // dökümlerde damga aranmaz.
        if ( ! $preComplete && $preBytes > 2048 ) {
            return Yedekalma_Arsiv_Yardimci::on_tarama_damgasiz_hatasi( $preBas );   // WP-1883: yabancı döküm ≠ bozuk yedek
        }

        $gz = @gzopen( $gzPath, 'rb' );
        if ( ! $gz ) return [ 'ok' => false, 'error' => 'gz_open_failed' ];
        @$m->query( 'SET FOREIGN_KEY_CHECKS=0' );
        $buf = ''; $stmts = 0; $error = null; $complete = false;
        $ddlUyari = [];   // RST-901: en iyi çaba ile atlanan şema nesneleri
        $onar  = Yedekalma_Rest_Guard::yer_tutucu_onarilsin_mi( $preBas );   // WP-510
        $parca = '';   // WP-512: `\n` ile bitmeyen 1 MB gzgets parcasi — karar ERTELENIR
        while ( ! gzeof( $gz ) ) {
            $line = gzgets( $gz, 1048576 );
            if ( $line === false ) break;
            // ── WP-512 (denetim 2026-09-29): KARAR YALNIZ TAM SATIRDA ────────────────
            // Tek INSERT satiri 1 MB'i asinca gzgets onu BOLUYORDU ve her parca tam satir
            // sayiliyordu: `;` ile biten parca ifadeyi YARIDA calistiriyor (seri veri/CSS),
            // `--` ile baslayan parca yorum sanilip ATILIYORDU → sozdizimi hatasi, onceki
            // tablolar zaten DROP edilmis. Ikizi: `client_agent/ya_sql.php` (ayni kural).
            if ( substr( $line, -1 ) !== "\n" && ! gzeof( $gz ) ) { $parca .= $line; continue; }
            if ( $parca !== '' ) { $line = $parca . $line; $parca = ''; }
            $t = rtrim( $line );
            if ( $t === '' || strncmp( $t, '--', 2 ) === 0 ) {
                if ( strpos( $t, 'YEDEKALMA_DUMP_COMPLETE' ) !== false ) { $complete = true; }
                continue;
            }
            $buf .= $line;
            if ( substr( $t, -1 ) === ';' ) {
                if ( $onar ) { $buf = Yedekalma_Rest_Guard::yer_tutucu_onar( $buf ); }   // WP-510
                if ( ! @$m->query( $buf ) ) {
                    // RST-901: şema nesnesi (VIEW/TRIGGER/ROUTINE/EVENT) düşerse DURMA.
                    // Gerekçe: `Yedekalma_Rest_Guard::ddl_nesne_ifadesi_mi()` docblock'u.
                    if ( Yedekalma_Rest_Guard::ddl_nesne_ifadesi_mi( $buf ) ) {
                        $ddlUyari[] = Yedekalma_Rest_Guard::ddl_ozet( $buf ) . ' -> ' . $m->error;
                        $buf = '';
                        continue;
                    }
                    $error = $m->error; break;
                }
                $stmts++; $buf = '';
            }
        }
        $buf .= $parca;   // WP-512: okuma hatasiyla kalan yarim satir → asagidaki kuyruk dali
        if ( ! $error && trim( $buf ) !== '' ) {
            if ( $onar ) { $buf = Yedekalma_Rest_Guard::yer_tutucu_onar( $buf ); }   // WP-510
            if ( ! @$m->query( $buf ) ) {
                if ( Yedekalma_Rest_Guard::ddl_nesne_ifadesi_mi( $buf ) ) {
                    $ddlUyari[] = Yedekalma_Rest_Guard::ddl_ozet( $buf ) . ' -> ' . $m->error;
                } else { $error = $m->error; }
            } else { $stmts++; }
        }
        @$m->query( 'SET FOREIGN_KEY_CHECKS=1' );
        @gzclose( $gz );
        // BÜTÜNLÜK: tamamlanma işareti yoksa yedek yarım/bozuk → kısmi restore ETME.
        if ( $error === null && ! $complete ) {
            return [ 'ok' => false, 'error' => 'eksik/bozuk yedek: tamamlanma işareti yok — kısmi geri yükleme iptal edildi', 'statements' => $stmts ];
        }
        $sonuc = [ 'ok' => $error === null, 'statements' => $stmts, 'error' => $error ];
        if ( $onar ) { $sonuc['placeholder_repair'] = true; }   // WP-510: eski döküm onarıldı
        // RST-901: uyarılar SONUÇTA taşınır — sessizce yutmak "view'ım nereye gitti?"
        // sorusunu cevapsız bırakırdı.
        if ( $ddlUyari ) {
            $sonuc['ddl_warnings'] = array_slice( $ddlUyari, 0, 20 );
            $sonuc['ddl_skipped']  = count( $ddlUyari );
        }
        return $sonuc;
    }

    // ── EMEKLİ GERİ YÜKLEME UÇLARI — KALDIRILDI (BKP-208, denetim 2026-08-16) ───────────
    // `ep_restore_zip()`, `ep_restore_db()` ve `ep_restore_wpconfig()` buradan SİLİNDİ;
    // `/restore-zip`, `/restore-db`, `/restore-wpconfig` rotaları artık kayıtlı değil.
    //
    // NEDEN: bu üç uç canlıydı ve `pull_secret` ile ham ZIP'i `ABSPATH`'e açıp ham SQL'i
    // `$wpdb` ile uyguluyordu — mod sözlüğü, `components{}`, `exclude_paths`, checksum ve
    // `YEDEKALMA_DUMP_COMPLETE` kontrolü OLMADAN. Yani `ep_direct_restore` üzerinde tek tek
    // kapatılan korumaların HİÇBİRİ bu yolda yoktu.
    // Üstelik `ep_restore_zip`'in traversal hapsi de hatalıydı: trailing-slash yalnız
    // aranan dizeye ekleniyordu (`strpos( $rdir, $root . '/' )`), dolayısıyla kök dosyada
    // needle haystack'ten uzun olup `false` dönüyordu → `index.php`, `wp-config.php`,
    // `wp-load.php`, `.htaccess` gibi SİTENİN KÖKÜNDEKİ HER DOSYA sessizce atlanıyor ve
    // uç yine `ok=true` dönüyordu (yarım geri yükleme, uyarısız).
    //
    // ÖLÇÜM: tek çağıranları panelin `PluginBridgeService::pushFiles/pushDb/pushWpConfig`
    // metotlarıydı ve ONLARIN da hiçbir çağıranı yok (tüm ağaç tarandı). Canlı WordPress
    // geri yükleme kanalı `/direct-restore` → `ep_direct_restore()` → `ya_apply_zip()`'tir;
    // trailing-slash düzeltmesi orada DOĞRU yapılmış durumda.
    //
    // Panel tarafındaki karşılıksız kalan `PluginBridgeService::push*` metotları ölü kod
    // temizliğinde (denetim listesi, Parti 17) kaldırılacak. O metotlar bu uçlara giderse
    // artık 404 alır — sessizce yarım iş yapmak yerine açıkça başarısız olur.
    // GERİ EKLEMEYİN: kapsam gerekiyorsa `/direct-restore` sözleşmesini genişletin.

    private static function ya_write_temp_array( $prefix, $data ) {
        $file = self::ya_tempfile( $prefix );
        if ( ! $file ) return false;
        if ( @file_put_contents( $file, wp_json_encode( $data ) ) === false ) {
            @unlink( $file );
            return false;
        }
        return $file;
    }

    private static function ya_read_temp_array( $file, $default = [] ) {
        if ( ! $file || ! @file_exists( $file ) ) return $default;
        $content = @file_get_contents( $file );
        if ( $content === false ) return $default;
        $data = json_decode( $content, true );
        return is_array( $data ) ? $data : $default;
    }

    /**
     * WP-452: ack anında gövde `ok=false` (belirsiz / yarım parçalı yükleme) → `error` ("yedek alındı" yalanı yok).
     * WP-456: panel nesneyi hedefte DOĞRULAYIP kabul ettiyse (`complete_accepted` → `$kabul`) null → completed;
     * `error` işi yeniden denetip YİNELENEN yedek üretiyordu. Alanı göndermeyen eski panel: eski davranış.
     */
    private static function ya_ack_hatasi( $st, $kabul = false ) {
        $c = ( is_array( $st ) && isset( $st['ack_complete'] ) && is_array( $st['ack_complete'] ) ) ? $st['ack_complete'] : [];
        if ( ! isset( $c['ok'] ) || $c['ok'] || $kabul ) { return null; }
        return [ 'status' => 'error', 'message' => ( isset( $c['error'] ) ? (string) $c['error'] : 'Yükleme başarısız' )
            . ' — kayıt panelde belirsiz tamamlama / parçalı oturum kapılarından geçirildi.' ];
    }

    private static function ya_chunk_cleanup_temp_files( $st ) {
        if ( ! is_array( $st ) ) return;
        // WP-401: ek DB dökümleri de bu koşunun geçicileridir — terk edilen koşuda kalmasınlar
        // (içlerinde MÜŞTERİNİN TAM VERİTABANI vardır; `uploads` ağacında bırakmak WP-509'un
        // kapattığı sızıntının aynısı olurdu).
        foreach ( (array) ( isset( $st['xdb_files'] ) ? $st['xdb_files'] : [] ) as $__xf ) {
            if ( is_array( $__xf ) && ! empty( $__xf['path'] ) && @file_exists( $__xf['path'] ) ) { @unlink( $__xf['path'] ); }
        }
        $keys = [ 'files_file', 'ref_files_file', 'seen_file', 'manifest_file', 'deleted_file' ];
        foreach ( $keys as $k ) {
            if ( ! empty( $st[ $k ] ) && @file_exists( $st[ $k ] ) ) {
                @unlink( $st[ $k ] );
            }
        }
        // Akış yazıcının merkezi dizin yan dosyaları (<zip>.cd ve sayaç <zip>.cd.n).
        // Bunlar arşivle birlikte silinmezse terk edilmiş bir koşudan kalan kayıtlar
        // sonraki yedeğin dizinine karışır (arşiv "var olmayan dosyalar" listeler).
        // WP-453: S3 parçalı devam kaydı (<zip>.ya-s3mp, STO-105) de oturumla biter.
        if ( ! empty( $st['zip_file'] ) ) {
            foreach ( [ $st['zip_file'] . '.cd', $st['zip_file'] . '.cd.n', $st['zip_file'] . '.ya-s3mp' ] as $side ) {
                if ( @file_exists( $side ) ) { @unlink( $side ); }
            }
        }
        // Artık defteri de kapanır: koşu bitti, geride silinecek bir şey kalmadı. Kalsaydı bir
        // sonraki koşu var olmayan yolları silmeye çalışırdı (zararsız ama yanıltıcı iz).
        delete_option( 'yedekalma_chunk_artifacts' );
    }

    /**
     * WP-914: PRIMARY KEY'i OLMAYAN tabloda satiri DEGERLERIYLE eslestirerek gunceller.
     *
     * `$wpdb->update()` burada kullanilamaz: NULL bir WHERE degerini `col = NULL` diye yazar
     * ve SQL'de `= NULL` HICBIR SEYLE eslesmez (satir sessizce atlanirdi). Burada NULL
     * sutunlar `IS NULL` ile eslestirilir. Tablo ve sutun adlari sema sorgularindan
     * (`SHOW TABLES` / `SHOW COLUMNS`) gelir, kullanici girdisinden DEGIL; degerler
     * `$wpdb->prepare()` ile baglanir.
     *
     * @param string $table   Tablo adi (sema kaynakli)
     * @param array  $updates sutun => yeni deger
     * @param array  $row     SELECT edilen satirin TAMAMI (WHERE bundan kurulur)
     */
    private static function ya_update_row_by_values( $table, $updates, $row ) {
        global $wpdb;
        if ( empty( $updates ) || ! is_array( $row ) || empty( $row ) ) { return; }
        $set = []; $args = [];
        foreach ( $updates as $c => $v ) {
            $set[]  = '`' . $c . '` = %s';
            $args[] = $v;
        }
        $cond = [];
        foreach ( $row as $c => $v ) {
            if ( null === $v ) { $cond[] = '`' . $c . '` IS NULL'; continue; }
            $cond[] = '`' . $c . '` = %s';
            $args[] = $v;
        }
        if ( empty( $cond ) ) { return; }
        $sql = 'UPDATE `' . $table . '` SET ' . implode( ', ', $set ) . ' WHERE ' . implode( ' AND ', $cond );
        $wpdb->query( $wpdb->prepare( $sql, $args ) );
    }

    private static function ya_recursive_replace( $data, $search, $replace, &$has_changed ) {
        $has_changed = false;
        if ( is_string( $data ) ) {
            if ( self::ya_is_serialized( $data ) ) {
                // GÜVENLİK: PHP nesne enjeksiyonunu (POP gadget zincirleri) engelle — restore
                // sırasında DB satırları içindeki serialized veri güvenilmez sayılır; yalnızca
                // dizi/skaler çözülür, hiçbir sınıf örneklenmez.
                $unserialized = @unserialize( $data, [ 'allowed_classes' => false ] );
                if ( $unserialized !== false || $data === 'b:0;' ) {
                    $changed_inner = false;
                    $new_unserialized = self::ya_recursive_replace( $unserialized, $search, $replace, $changed_inner );
                    if ( $changed_inner ) {
                        $has_changed = true;
                        return serialize( $new_unserialized );
                    }
                    return $data;
                }
            }
            // LOGIC-2240: `str_replace` dizisi SIRALI uygulanıyordu (www.www.example.com) → tek geçiş + host sınırı.
            $new_val = Yedekalma_Geri_Yukleme_Yardimci::degistir( $data, $search, $replace );
            if ( $new_val !== $data ) { $has_changed = true; }
            return $new_val;
        } elseif ( is_array( $data ) ) {
            foreach ( $data as $k => $v ) {
                $changed_inner = false;
                $data[$k] = self::ya_recursive_replace( $v, $search, $replace, $changed_inner );
                if ( $changed_inner ) {
                    $has_changed = true;
                }
            }
            return $data;
        } elseif ( is_object( $data ) ) {
            $data = clone $data;
            foreach ( get_object_vars( $data ) as $k => $v ) {
                $changed_inner = false;
                $data->$k = self::ya_recursive_replace( $v, $search, $replace, $changed_inner );
                if ( $changed_inner ) {
                    $has_changed = true;
                }
            }
            return $data;
        }
        return $data;
    }

    private static function ya_is_serialized( $data ) {
        if ( function_exists( 'is_serialized' ) ) {
            return is_serialized( $data );
        }
        if ( ! is_string( $data ) ) {
            return false;
        }
        $data = trim( $data );
        if ( 'N;' === $data ) {
            return true;
        }
        if ( strlen( $data ) < 4 ) {
            return false;
        }
        if ( ':' !== $data[1] ) {
            return false;
        }
        $lastc = substr( $data, -1 );
        if ( ';' !== $lastc && '}' !== $lastc ) {
            return false;
        }
        $token = $data[0];
        switch ( $token ) {
            case 's':
                if ( '"' !== substr( $data, -2, 1 ) ) {
                    return false;
                }
            case 'a':
            case 'O':
                return (bool) preg_match( "/^{$token}:[0-9]+:/s", $data );
            case 'b':
            case 'i':
            case 'd':
                return (bool) preg_match( "/^{$token}:[0-9.E-]+;\$/", $data );
        }
        return false;
    }

    /**
     * ARCH-002 (2026-08-19 imza · 2026-08-20 GÖVDE): MODÜLDEKİ İKİZİYLE HİZALANDI.
     *
     * İkiz: `client_agent/restore.php::ya_verify_file()`. Geri yükleme ÖNCESİ "bu arşiv
     * sağlam mı" kararını veren fonksiyon budur; iki taraf farklı sonuç verirse fark en kötü
     * anda — geri yükleme sırasında — ortaya çıkar. 2026-08-19'da yalnız İMZA hizalanmıştı
     * (üçüncü parametre orada DİZİ, burada SKALER'di); gövdeler ayrı kaldığı için çift, parite
     * kapısının KAPSAM DIŞI listesinde duruyordu — yani hiçbir kapı ölçmüyordu.
     *
     * 2026-08-20'de gövde de hizalandı ve çift `scripts/check-twin-parity.mjs`
     * FUNCTION_TWINS'e taşındı. Ayrışma artık kapıda KIRMIZI olur.
     *
     * BU HİZALAMANIN GETİRDİĞİ DAVRANIŞ DÜZELTMESİ (BKP-001): eklenti kopyası yalnızca
     * tekil `database_backup.sql[.gz]` adını arıyordu. Parçalı yolun ürettiği ÇOKLU-DB
     * arşivlerinde o ad YOKTUR (veritabanları `veritabani/<ad>.sql.gz` altında durur) →
     * `db_complete` null kalıyor ve `ok` bunu "false değil" diye YEŞİL sayıyordu; yani
     * doğrulama, eksik döküm riskinin en yüksek olduğu arşiv türünde hiçbir şey ölçmüyordu.
     *
     * ⚠ ESKİ SKALER ÇAĞRI DESTEĞİ KALDIRILDI: `$config` artık YALNIZ dizidir (modüldeki
     * gibi). Fonksiyon `private static` olduğu için tek çağrı yeri bu dosyadadır
     * (`ep_verify_backup`) ve o zaten dizi geçiyor — sahada kırılacak çağrı yok.
     *
     * ⚠ KURAL: bu gövde değişirse İKİZİ de (`client_agent/restore.php`) AYNI commit'te
     * değişmelidir. Parite kapısı ikisini md5 ile karşılaştırır; kapıyı susturmayın.
     *
     * @param string $tmp              Doğrulanacak yerel dosya
     * @param string $expectedChecksum SHA-256 (boş = atla)
     * @param array  $config           ['backup_passphrase' => …]
     */
    /** WP-005: modul ikizindeki `ya_dump_damga_satirda_mi()` adi -- govde paritesi icin AYNI ad. */
    private static function ya_dump_damga_satirda_mi( $metin ) {
        return Yedekalma_Arsiv_Yardimci::dump_damga_satirda_mi( $metin );
    }

    private static function ya_verify_file( $tmp, $expectedChecksum, $config = [] ) {
        if (!function_exists('gzopen')) { return ['ok' => false, 'error' => 'no_zlib']; }   // AGT-016
        $out = ['ok' => false, 'size' => (int)@filesize($tmp), 'checksum_ok' => null,
                'archive_valid' => false, 'db_complete' => null, 'file_count' => null];
        if ($out['size'] < 22) { $out['error'] = 'empty_or_too_small'; return $out; }

        // checksum: ŞİFRELİ arşif (buluttaki haliyle) üzerinden — byte bütünlüğü.
        if ($expectedChecksum !== '') {
            $out['checksum_ok'] = hash_equals($expectedChecksum, (string)hash_file('sha256', $tmp));
            if (!$out['checksum_ok']) { $out['error'] = 'checksum_mismatch'; return $out; }
        }

        // ŞİFRELİ mi? → iç bütünlük (gzip/zip CRC + tamamlanma işareti) için çöz. Parola yoksa
        // yalnızca byte bütünlüğü + indirilebilirlik doğrulanabildi (dürüst rapor).
        $decTmp = null;
        if (self::ya_enc_is_encrypted($tmp)) {
            $out['encrypted'] = true;
            $dpass = (string)($config['backup_passphrase'] ?? '');
            if ($dpass === '' || !function_exists('openssl_decrypt')) {
                $out['archive_valid'] = true; // şifreli arşif indirilebildi + (varsa) checksum eşleşti
                $out['note'] = 'encrypted_no_key_size_only';
                $out['ok'] = ($out['checksum_ok'] !== false);
                return $out;
            }
            $decTmp = $tmp . '.vdec';
            if (!self::ya_enc_decrypt_file($tmp, $decTmp, $dpass)) {
                @unlink($decTmp);
                $out['error'] = 'decrypt_failed';
                return $out;
            }
            $tmp = $decTmp; // alt kontroller çözülmüş arşif üzerinde
            // Hangi return dalı çalışırsa çalışsın çözülmüş geçici dosya temizlensin.
            register_shutdown_function(function () use ($decTmp) { @unlink($decTmp); });
        }

        $fh = @fopen($tmp, 'rb'); $magic = $fh ? fread($fh, 2) : ''; if ($fh) { fclose($fh); }
        $isGz = strlen($magic) === 2 && ord($magic[0]) === 0x1f && ord($magic[1]) === 0x8b;

        if ($isGz) {
            $gz = @gzopen($tmp, 'rb');
            if (!$gz) { $out['error'] = 'gz_open_failed'; return $out; }
            // WP-005 (denetim 2026-10-12): damga yalniz SATIR BASINDAKI `--` yorumunda sayilir
            // (WP-4006 on taramasiyla AYNI kural). Onceki parcanin kuyrugu sinirdaki satiri orter;
            // ilk parcanin basi dosya basidir (satir basi -> baslangic kuyrugu "\n").
            $complete = false; $bytes = 0; $tail = "\n";
            while (!gzeof($gz)) {
                $chunk = gzread($gz, 262144);
                if ($chunk === false) { @gzclose($gz); $out['error'] = 'gz_read_error'; return $out; }
                $bytes += strlen($chunk);
                if (!$complete && self::ya_dump_damga_satirda_mi($tail . $chunk)) { $complete = true; }
                $tail = substr($tail . $chunk, -4096);
            }
            @gzclose($gz);
            $out['archive_valid'] = $bytes > 0;
            $out['db_complete'] = $complete;
            $out['ok'] = $out['archive_valid'] && $complete && ($out['checksum_ok'] !== false);
            if (!$complete) { $out['error'] = 'dump_incomplete'; }
            return $out;
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) { $out['error'] = 'zip_open_failed'; return $out; }
        $out['file_count'] = $zip->numFiles;
        $out['archive_valid'] = $zip->numFiles > 0;
        $dbComplete = null;
        $s = @$zip->getStream('database_backup.sql.gz');
        if ($s) {
            $gtmp = $tmp . '.dbcheck.gz';
            // AGT-710 (denetim 2026-09-03): bu artefakt müşterinin TAM DB dökümünü diske
            // açar; CORE-607'nin emniyet ağları burada YOKTU. Modül ikizi ile hizalı.
            self::ya_reap_on_shutdown( $gtmp );
            $o = @fopen($gtmp, 'wb');
            if ($o) { stream_copy_to_stream($s, $o); fclose($o); }
            fclose($s);
            $gz = @gzopen($gtmp, 'rb');
            if ($gz) {
                $dbComplete = false; $tail = "\n";   // WP-005: ilk parcanin basi = satir basi
                while (!gzeof($gz)) {
                    $c = gzread($gz, 262144); if ($c === false) { break; }
                    if (self::ya_dump_damga_satirda_mi($tail . $c)) { $dbComplete = true; }
                    $tail = substr($tail . $c, -4096);
                }
                @gzclose($gz);
            }
            @unlink($gtmp);
        } else {
            $plain = @$zip->getFromName('database_backup.sql');
            if ($plain !== false) { $dbComplete = self::ya_dump_damga_satirda_mi("\n" . $plain); }   // WP-005
        }
        // ── ÇOKLU-DB ARŞİVİ (BKP-001, 2026-08-20): `veritabani/<ad>.sql[.gz]` GİRDİLERİ ──────
        // Bu kapı YALNIZCA tekil `database_backup.sql[.gz]` adını arıyordu. Parçalı yolun ürettiği
        // ÇOKLU-DB arşivlerinde o ad YOKTUR (veritabanları `veritabani/<ad>.sql.gz` olarak durur) →
        // `db_complete` null kalıyor ve `$out['ok']` bunu "false değil" diye YEŞİL sayıyordu. Yani
        // doğrulama, tam da eksik döküm riskinin en yüksek olduğu arşiv türünde HİÇBİR ŞEY ÖLÇMÜYOR
        // ama ölçmüş gibi görünüyordu (ölçmeyen kapı yeşil geçer). Artık her veritabanı girdisi ayrı
        // okunur; BİRİ bile damgasızsa arşiv EKSİK sayılır.
        if ($dbComplete === null) {
            for ($__i = 0; $__i < $zip->numFiles; $__i++) {
                $__nm = (string)$zip->getNameIndex($__i);
                if (!preg_match('#^veritabani/.+\.sql(\.gz)?$#i', $__nm)) { continue; }
                $__one = null;   // null = okunamadı (doğrulanamadı), true/false = damga durumu
                if (strtolower(substr($__nm, -3)) === '.gz') {
                    $__s = @$zip->getStream($__nm);
                    if ($__s) {
                        $__g = $tmp . '.dbcheck.gz';
                        self::ya_reap_on_shutdown( $__g );   // AGT-710: bkz. yukarıdaki gerekçe
                        $__o = @fopen($__g, 'wb');
                        if ($__o) { stream_copy_to_stream($__s, $__o); fclose($__o); }
                        fclose($__s);
                        $__gz = @gzopen($__g, 'rb');
                        if ($__gz) {
                            $__one = false; $__tail = "\n";   // WP-005: ilk parcanin basi = satir basi
                            while (!gzeof($__gz)) {
                                $__c = gzread($__gz, 262144);
                                if ($__c === false) { break; }
                                if (self::ya_dump_damga_satirda_mi($__tail . $__c)) { $__one = true; }
                                $__tail = substr($__tail . $__c, -4096);
                            }
                            @gzclose($__gz);
                        }
                        @unlink($__g);
                    }
                } else {
                    $__p = @$zip->getFromName($__nm);
                    if ($__p !== false) { $__one = self::ya_dump_damga_satirda_mi("\n" . $__p); }   // WP-005
                }
                // Okunamayan girdi doğrulama SONUCUNU değiştirmez (null kalır — dürüst rapor);
                // yalnız damga GERÇEKTEN yoksa arşiv eksik damgalanır.
                if ($__one === false) { $dbComplete = false; break; }
                if ($__one === true)  { $dbComplete = true; }
            }
        }
        $zip->close();
        $out['db_complete'] = $dbComplete;
        $out['ok'] = $out['archive_valid'] && ($out['checksum_ok'] !== false) && ($dbComplete !== false);
        if ($dbComplete === false) { $out['error'] = 'db_incomplete'; }
        return $out;
    }

    public static function ep_verify_backup( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'forbidden' ], 403 );
        // SEC-002: statik sir TEK BASINA YETMEZ — uca ozgu, zaman sinirli, tek
        //   kullanimlik HMAC de sart. Sozlesme: Yedekalma_Rest_Guard::hmac_ok().
        if ( ! Yedekalma_Rest_Guard::hmac_ok( $req, 'wp-verify' ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth', 'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        if ( ! class_exists( 'ZipArchive' ) ) return new WP_REST_Response( [ 'ok' => false, 'verify' => true, 'error' => 'no_ziparchive' ], 200 );
        if ( ! function_exists( 'curl_init' ) ) return new WP_REST_Response( [ 'ok' => false, 'verify' => true, 'error' => 'no_curl' ], 200 );
        self::ya_raise_limits( '1024M' );
        $body = json_decode( (string) $req->get_body(), true );
        if ( ! is_array( $body ) ) return new WP_REST_Response( [ 'ok' => false, 'verify' => true, 'error' => 'bad_body' ], 400 );

        $url      = isset( $body['download_url'] ) ? (string) $body['download_url'] : '';
        $checksum = isset( $body['checksum'] ) ? (string) $body['checksum'] : '';
        $headers  = ( isset( $body['headers'] ) && is_array( $body['headers'] ) ) ? $body['headers'] : [];
        $byos     = ( isset( $body['byos'] ) && is_array( $body['byos'] ) ) ? $body['byos'] : null;
        if ( isset( $body['layers'] ) && is_array( $body['layers'] ) && count( $body['layers'] ) > 0 ) {
            $L = $body['layers'][ count( $body['layers'] ) - 1 ];   // BKP-004: SON katman (TEMEL degil)
            $url = isset( $L['download_url'] ) ? (string) $L['download_url'] : $url;
            $headers = ( isset( $L['headers'] ) && is_array( $L['headers'] ) ) ? $L['headers'] : $headers;
            $byos = ( isset( $L['byos'] ) && is_array( $L['byos'] ) ) ? $L['byos'] : $byos;
            $checksum = isset( $L['checksum'] ) ? (string) $L['checksum'] : $checksum;
        }

        $tmp = self::ya_tempfile( 'yedekalma_verify_' );
        if ( ! $tmp ) return new WP_REST_Response( [ 'ok' => false, 'verify' => true, 'error' => 'temp_failed', 'detail' => self::$ya_tempfile_hata ], 200 );   // WP-455
        self::ya_reap_on_shutdown( $tmp );   // RST-305: fatal/zaman aşımında müşterinin TAM arşivi uploads'ta kalıyordu
        self::ya_reap_on_shutdown( $tmp . '.rng' );   // WP-453: Range devam yan dosyası (≤ kalan arşiv)
        $okDl = $byos ? self::ya_byos_download( $byos, $tmp ) : self::ya_url_download( $url, $headers, $tmp );
        if ( ! $okDl ) { @unlink( $tmp ); @unlink( $tmp . '.rng' ); return new WP_REST_Response( [ 'ok' => false, 'verify' => true ] + self::ya_indirme_hatasi( $byos ), 200 ); }   // WP-451
        $vpass = isset( $body['backup_passphrase'] ) ? (string) $body['backup_passphrase'] : '';
        if ( $vpass === '' ) {
            $vpass = ( new Yedekalma_Auth() )->get_passphrase();
        }
        // ARCH-002 (2026-08-19): çağrı da modüldeki ikizle aynı biçimde (dizi) yapılıyor.
        $checks = self::ya_verify_file( $tmp, $checksum, [ 'backup_passphrase' => $vpass ] );
        @unlink( $tmp );
        return new WP_REST_Response( [ 'ok' => ! empty( $checks['ok'] ), 'verify' => true, 'checks' => $checks ], 200 );
    }

}


