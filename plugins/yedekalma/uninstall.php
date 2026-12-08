<?php
/**
 * Yedekalma — Plugin Uninstall Hook.
 * Plugin "Sil" ile kaldırıldığında çağrılır (deaktivasyondan farklı).
 *
 * Yapılanlar:
 *   - Yedekalma SaaS'a son bir disconnect bildirimi
 *   - wp_options'tan tüm yedekalma_* anahtarları (ayarlar, loglar, yerel yedek listesi,
 *     işler, dil, known_hosts, pull_secret/pull_secret_encrypted) silinir
 *   - tüm yedekalma_* transient'ları (kullanıcıya-özel tarama önbellekleri dahil) temizlenir
 *   - cron eventleri (heartbeat + yerel otomatik yedekleme) temizlenir
 *   - (opt-in) yerel yedek dosyaları /uploads/yedekalma-backups/ silinir
 *   - /uploads/.yedekalma/ (fallback şifreleme anahtarı) KOŞULSUZ silinir (WP-957)
 *   - site kökündeki .user.ini'ye yazdığımız PHP sınırı bloğu KOŞULSUZ geri alınır (WP-918)
 *
 * NOT: Bulut yedekleri Yedekalma sunucusunda durur — plugin'in silinmesi onları etkilemez.
 * Yerel yedek DOSYALARI yalnızca kullanıcı ayarlardan "silme sırasında yerel yedekleri de sil"
 * seçeneğini işaretlediyse silinir; aksi halde korunur (kaza sonucu veri kaybını önlemek için).
 * Aynı kural karantina için de geçerlidir (WP-908): dosyalar diskte kalıyorsa onları eski
 * yerine koymayı sağlayan DEFTER de kalır.
 *
 * @package Yedekalma
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Plugin sabitleri uninstall context'te tanımlı değil — manuel kurarız.
$option_key = 'yedekalma_settings';

// SaaS'a disconnect bildirimi (best-effort)
$opt = get_option( $option_key, [] );
// ══ WP-1301 (2026-09-13): KENDİ ÇÖZÜCÜSÜ YANLIŞ ANAHTAR KULLANIYORDU ══
// Burada ayrı bir çözücü vardı: AUTH_KEY yoksa `site_url() . 'yedekalma_plugin_fallback_key'`
// ile türetiyordu — o anahtar D6'dan beri eklentinin anahtarı DEĞİL (artık DB dışı
// `.yedekalma/fbk.php`); ayrıca eski openssl'siz DÜZ biçimi (WP-010 (b)) tanımıyordu. İki
// durumda da disconnect bildirimi sessizce hiç gitmiyordu. Artık TEK çözücü kullanılır:
// `class-auth.php` kendi başına yüklenebilir (yardımcı sınıf yoksa aynı yol kuralını uygular).
// `decrypt(…, false)`: anahtar yoksa ÜRETMEZ — silinen kurulumda yeni sır dosyası doğmasın.
if ( ! defined( 'YEDEKALMA_OPTION_KEY' ) ) { define( 'YEDEKALMA_OPTION_KEY', $option_key ); }
if ( ! class_exists( 'Yedekalma_Auth' ) && is_readable( __DIR__ . '/includes/class-auth.php' ) ) {
    require_once __DIR__ . '/includes/class-auth.php';
}
if ( ! empty( $opt['api_token_encrypted'] ) && class_exists( 'Yedekalma_Auth' ) ) {
    $token = ( new Yedekalma_Auth() )->decrypt( (string) $opt['api_token_encrypted'], false );
    if ( $token !== '' ) {
        // WP-606 (denetim 2026-08-29): uninstall.php YALITILMIS baglamda kosar —
        // eklenti dosyalari yuklenmez, `ya_api_base()` TANIMSIZDIR. Bu yuzden ayni sema
        // kapisi burada BIREBIR tekrarlanir: depolanmis `http://` bir taban oldugu gibi
        // kullanilirsa disconnect istegi `Authorization: Bearer <token>` degerini DUZ
        // METIN gonderir. Kurali degistirirsen yedekalma.php'deki ikizi de degistir.
        $server   = 'https://yedekalma.com';
        $ya_raw   = ! empty( $opt['server_url'] ) ? trim( (string) $opt['server_url'] ) : '';
        if ( $ya_raw !== '' ) {
            $ya_sema = strtolower( (string) wp_parse_url( $ya_raw, PHP_URL_SCHEME ) );
            $ya_host = strtolower( (string) wp_parse_url( $ya_raw, PHP_URL_HOST ) );
            if ( 'https' === $ya_sema
                || ( 'http' === $ya_sema && in_array( $ya_host, [ 'localhost', '127.0.0.1', '::1' ], true ) ) ) {
                $server = rtrim( $ya_raw, '/' );
            }
        }
        wp_remote_post( $server . '/api/plugin/disconnect', [
            'timeout' => 8,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode( [
                'site_url' => rtrim( strtolower( site_url() ), '/' ),
                'reason'   => 'plugin_uninstalled',
            ] ),
            'blocking' => false, // Plugin silinince blocking olmasın
        ] );
    }
}

// ── Fiziki yerel yedekleri sil (yalnızca kullanıcı ayarlardan opt-in yaptıysa) ──
// Varsayılan KAPALI: veri kaybını önlemek için eklenti silinse bile yedekler korunur.
$delete_files = ! empty( $opt['delete_backups_on_uninstall'] );

// TABAN TEK YOLDAN DEĞİL, TÜM ADAYLARDAN (canlı olay 2026-08-17/18): site başka bir
// sunucuya taşındığında `wp_upload_dir()` veritabanındaki `upload_path` yüzünden ESKİ
// hostun mutlak yolunu döndürüyor. Silme yalnız o yola bakarsa kullanıcı "yedekleri de
// sil" dediği hâlde GB'larca arşiv diskte kalırdı. Köprü sınıfı (Yedekalma_Rest_Bridge)
// kaldırma anında YÜKLÜ DEĞİLDİR; bu yüzden aynı aday sırası burada kısaca tekrarlanır.
// ya-taban-ham-onayli: listenin ilk üyesi bilerek ham wp_upload_dir()'dir.
//
// WP-957 (denetim 2026-08-26): BU BLOK `if ( $delete_files )` ICINDEYDI. Anahtar dizini
// ($ya_subs'a yeni eklenen '.yedekalma') KOSULSUZ silinmeli oldugu icin taban hesabi
// disari alindi — aksi halde opt-in KAPALIYKEN adaylar hic hesaplanmazdi.
$ya_bases = [];
if ( function_exists( 'wp_upload_dir' ) ) {
    // ya-taban-ham-onayli: KALDIRMA TEMIZLIGI. uninstall.php eklenti siniflari
    // YUKLENMEDEN calisir (WP dogrudan cagirir), bu yuzden ya_uploads_basedir
    // erisilebilir degildir. Ayrica burada amac TERSIDIR: gecerli tabani bulmak
    // degil, artik kalmis OLABILECEK tum tabanlari toplayip silmek.
    $ud = wp_upload_dir();
    if ( ! empty( $ud['basedir'] ) ) { $ya_bases[] = (string) $ud['basedir']; }
}
if ( defined( 'WP_CONTENT_DIR' ) ) { $ya_bases[] = WP_CONTENT_DIR . '/uploads'; }
if ( defined( 'ABSPATH' ) ) { $ya_bases[] = rtrim( ABSPATH, '/' ) . '/wp-content/uploads'; }

// ═══ WP-957 (denetim 2026-08-26): ANAHTAR DIZINI SILME LISTESINDE YOKTU ═══════════
// `.yedekalma/` içinde `fbk.php` durur: AUTH_KEY tanımsız kurulumlarda `api_token`,
// `pull_secret`, BYOK parolası ve FTP/S3 secret'larını çözen fallback ANAHTARI
// (class-auth.php `fallback_key_path()`). Eklenti silindikten sonra dizin diskte
// kalıyordu.
//
// NEDEN KOSULSUZ (opt-in'e BAGLI DEGIL): `delete_backups_on_uninstall` seçeneği
// KULLANICI VERİSİNİ (yedek arşivleri) korumak için vardır. `.yedekalma/` kullanıcı
// verisi değil, ANAHTAR MALZEMESİDİR ve çözebileceği ciphertext'lerin tamamı
// (`yedekalma_*` seçenekleri) aşağıda KOŞULSUZ siliniyor — yani opt-in kapalı olsa
// bile anahtar zaten işlevsiz kalıyor. Diskte bırakmak yalnız artık sır dosyası
// üretir. Opt-in kapalıyken korunan üç kayıt (`yedekalma_dl_tokens`,
// `yedekalma_local_backups`, `yedekalma_local_dirname`) DÜZ METİNDİR; bu anahtarla
// şifrelenmiş değillerdir, dolayısıyla yedeklere giden yol BOZULMAZ.
// ── RST-855: PAROLA VARLIGI BURADA OLCULUR (kullanimdan ONCE) ────────────────────────
// ⚠ Bu iki satir BILEREK yukarida: asagidaki `$ya_subs` karari ve dosyanin SONUNDAKI
//   `keep` listesi AYNI olcuye dayaniyor. Ilk yazimda olcum yalniz asagida yapilmisti ve
//   buradaki `isset($__paro)` DAIMA false donuyordu — yani `.yedekalma/` yine siliniyor,
//   duzeltmenin yarisi SESSIZ NO-OP oluyordu. (Tam da bu dosyanin kapattigi hata sinifi.)
$__paroSatir = get_option( 'yedekalma_settings', [] );
$__paro      = ( is_array( $__paroSatir ) && ! empty( $__paroSatir['enc_passphrase_encrypted'] ) )
             ? (string) $__paroSatir['enc_passphrase_encrypted'] : '';

$ya_subs = [ '.yedekalma' ];
// ── RST-855 ikinci yarisi: FALLBACK ANAHTARI DA KORUNMALI ────────────────────────────
// Yukaridaki WP-957 gerekcesi *"cozebilecegi ciphertext'lerin TAMAMI asagida KOSULSUZ
// siliniyor"* diyordu ve o gun DOGRUYDU. Arsivler korunmaya baslayinca gecerliligini
// yitirdi: `AUTH_KEY` tanimsiz kurulumlarda `enc_passphrase_encrypted` TAM OLARAK bu
// dosyadaki anahtarla cozulur. Anahtari silmek, korunan parolayi da ise yaramaz kilar —
// yani RST-855'i yalnizca yarim kapatirdi.
// ⚠ Kosul DAR: yalniz "yedekleri koru" secildiyse VE gercekten bir parola varsa.
if ( ! $delete_files && $__paro !== '' ) { $ya_subs = []; }

if ( $delete_files ) {
    // Güvenlik: yalnızca uploads altındaki kendi klasörlerimizi sil (yedekler + karantina).
    // Yedek kap klasörü artık site-özel rastgele ad olabilir (YedekAlmaBackup-wp-<rastgele>);
    // wp_option'dan oku ve eski sabit adla birlikte temizle.
    $ya_local_dir = get_option( 'yedekalma_local_dirname', '' );
    $ya_subs[] = 'yedekalma-backups';
    $ya_subs[] = 'yedekalma-quarantine';
    if ( is_string( $ya_local_dir ) && $ya_local_dir !== '' && ! in_array( $ya_local_dir, $ya_subs, true ) ) {
        $ya_subs[] = $ya_local_dir;
    }
}

$ya_done = [];
foreach ( array_unique( $ya_bases ) as $ya_basedir ) {
    $base = realpath( $ya_basedir );
    if ( ! $base ) { continue; }
    foreach ( $ya_subs as $sub ) {
        $real = realpath( rtrim( $ya_basedir, '/\\' ) . '/' . $sub );
        if ( ! $real || isset( $ya_done[ $real ] ) ) { continue; }
        if ( strpos( $real, $base ) === 0 && basename( $real ) === $sub ) {
            $ya_done[ $real ] = 1;
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ( $it as $f ) {
                if ( $f->isDir() ) { @rmdir( $f->getPathname() ); }
                else { @unlink( $f->getPathname() ); }
            }
            @rmdir( $real );
        }
    }
}

// ═══ WP-918 (denetim 2026-08-28): `.user.ini` GERİ ALINMIYORDU ═══════════════════════
// `Yedekalma_Admin::maybe_increase_upload_limits()` site kökündeki `.user.ini`'ye imzalı bir
// blok yazıyor (upload_max_filesize / post_max_size / memory_limit / max_execution_time).
// Kaldırmada geri alınmıyordu: `grep .user.ini uninstall.php` → 0. Sonuç, SİLİNMİŞ bir
// eklentinin sitenin PHP sınırlarını kalıcı olarak yükseltmesiydi — kodun kendi yorumu da
// (`class-admin.php`, WP-503) bunu bir kusur olarak yazıyordu.
//
// KOŞULSUZ (opt-in'e bağlı değil): bu kullanıcı verisi değil, eklentinin dayattığı YAPILANDIRMA.
// Yalnız KENDİ yazdığımız satırlar kaldırılır: imza yorumundan başlanır ve yalnız bilinen dört
// yönerge atılır; ilk yabancı satırda durulur → kullanıcının kendi ayarlarına DOKUNULMAZ.
// Dosyada bizim bloktan başka bir şey kalmazsa dosya silinir.
if ( defined( 'ABSPATH' ) ) {
    $ya_user_ini = rtrim( ABSPATH, '/\\' ) . '/.user.ini';
    $ya_imza     = 'Yedekalma eklentisi tarafindan';
    if ( is_file( $ya_user_ini ) && is_writable( $ya_user_ini ) ) {
        $ya_ini = @file_get_contents( $ya_user_ini );
        if ( is_string( $ya_ini ) && strpos( $ya_ini, $ya_imza ) !== false ) {
            $ya_out  = [];
            $ya_blok = false;
            foreach ( preg_split( "/\r\n|\n|\r/", $ya_ini ) as $ya_satir ) {
                if ( strpos( $ya_satir, $ya_imza ) !== false ) { $ya_blok = true; continue; }
                if ( $ya_blok ) {
                    if ( trim( $ya_satir ) === ''
                        || preg_match( '/^\s*(upload_max_filesize|post_max_size|memory_limit|max_execution_time)\s*=/i', $ya_satir ) ) {
                        continue;
                    }
                    $ya_blok = false;   // yabancı satır → blok bitti, bundan sonrası kullanıcınındır
                }
                $ya_out[] = $ya_satir;
            }
            $ya_yeni = rtrim( implode( "\n", $ya_out ) );
            if ( $ya_yeni === '' ) { @unlink( $ya_user_ini ); }
            else { @file_put_contents( $ya_user_ini, $ya_yeni . "\n" ); }
        }
    }
}

// ── wp_options temizliği: bilinen anahtarlar + kalan tüm yedekalma_* kayıtları ──
$known_options = [
    $option_key,                          // yedekalma_settings
    'yedekalma_log',
    'yedekalma_local_backups',
    'yedekalma_local_jobs',
    'yedekalma_scan_threats',
    'yedekalma_quarantine',
    'yedekalma_language',
    'yedekalma_known_hosts',
    'yedekalma_pull_secret',              // eski düz metin sır
    'yedekalma_pull_secret_encrypted',    // AUTH_KEY ile şifreli sır
];
foreach ( $known_options as $opt_name ) {
    // Dosyalar korunuyorsa yedek LİSTESİ de korunur — aşağıdaki joker silmeyle aynı kural.
    // (Bu liste olmadan arşivler diskte yetim kalıyordu; disk taraması onları bulsa bile
    //  kullanıcı "yedeklerim silindi" deneyimi yaşıyordu.)
    // WP-908 (denetim 2026-08-28): `yedekalma_quarantine` DE korunur. Opt-in kapalıyken
    // karantina dosyaları (uploads/yedekalma-quarantine/*.quar) diskte KALIYOR ama defterdeki
    // `orig_rel` — dosyanın ASIL yolunu tutan TEK kayıt — joker DELETE ile siliniyordu.
    // Sonuç: tarayıcının siteden TAŞIDIĞI dosyalar, yanlış pozitifler dahil, bir daha geri
    // konulamıyordu. Bu dosyanın kendi ilkesinin tersiydi.
    if ( ! $delete_files
        && in_array( $opt_name, [ 'yedekalma_local_backups', 'yedekalma_quarantine' ], true ) ) { continue; }
    delete_option( $opt_name );
}

// Bilinen transient'lar.
delete_transient( 'yedekalma_account_status' );
delete_transient( 'yedekalma_just_activated' );

// Kalan tüm yedekalma_* opsiyon ve (kullanıcıya-özel/dinamik) transient'ları süpür.
//
// ⚠ YEDEKLERE GİDEN YOL KORUNUR (canlı olay 2026-07-31):
// Yukarıdaki dosya silme BİLEREK opt-in'dir (varsayılan KAPALI) — "eklenti silinse bile
// yedekler korunsun" diye. Ama bu joker silme, yedeklere GİDEN İŞARETÇİLERİ koşulsuz
// siliyordu:
//   • yedekalma_dl_tokens   → token→dosya eşlemesi (panelin indirme bağlantıları)
//   • yedekalma_local_backups → yedek listesi kayıtları
//   • yedekalma_local_dirname → yedek klasörünün (rastgele) ADI
//   • yedekalma_quarantine  → karantinaya alınan dosyanın ASIL yolu (WP-908)
// Sonuç: arşivler diskte duruyor ama panelde listelenen HER yedeğin bağlantısı 404
// veriyordu; kullanıcı yedeklerini kaybetmiş sanıyordu. Dosyaları koruyup adresini
// atmak, korumamakla aynı kapıya çıkar.
//
// Kural: dosyalar SİLİNMİYORSA, onlara ulaşmayı sağlayan kayıtlar da SİLİNMEZ.
// Kullanıcı gerçekten her şeyi silmek istediyse (opt-in açık) hepsi gider.
global $wpdb;
if ( isset( $wpdb ) ) {
    if ( ! $delete_files ) {
        // ══ RST-855 (denetim 2026-09-04): ARSIVLER KALIRKEN ONLARI ACAN PAROLA SILINIYORDU ══
        //
        // NE YANLISTI: `$delete_files === false` "yedeklerimi KORU" demektir ve arsiv
        // dosyalari gercekten korunuyordu. Ama BYOK sifreleme parolasi
        // (`yedekalma_settings.enc_passphrase_encrypted`) korunanlar listesinde YOKTU ve
        // asagidaki joker silme onu da goturuyordu. Sonuc: musteri sifreli arsivlerini
        // saklamis ama ONLARI ACAN TEK ANAHTARI kaybetmis oluyordu — yani "koru" secenegi
        // sessizce YALAN soyluyordu. Bu bir kisitlama degil, VERI KAYBIDIR: dosyalar
        // duruyor, icerikleri sonsuza kadar ulasilamaz.
        //
        // COZUM VE SINIRI: parola SILINMIYOR, ama TUM ayar satiri da BIRAKILMIYOR — o satir
        // `api_token` ve `pull_secret` gibi ARTIK GEREKSIZ sirlari da tasiyor. Satir yalniz
        // parolayi tasiyacak sekilde YENIDEN YAZILIYOR; kalan her sey siliniyor.
        // ⚠ YENI BIR IFSA YOK: parola zaten AYNI tabloda, AYNI sifreleme ile duruyordu;
        //   kaldirilan sey yalnizca cevresindeki kimlik bilgileri.
        // ⚠ PAROLA YOKSA (sifreleme kullanilmiyorsa) satir KORUNMAZ — bugunku davranis aynen.
        // Olcum dosyanin BASINDA yapildi (`$__paro`) — `.yedekalma/` karari da ona bagli.
        if ( $__paro !== '' ) {
            update_option( 'yedekalma_settings', [
                'enc_passphrase_encrypted' => $__paro,
                // Silinmeyen tek kaydin NEDEN durdugunu, DB'ye bakan bir insan da gorsun.
                '_ya_uninstall_note'       => 'RST-855: yedekleriniz KORUNDUGU icin onlari '
                                            . 'cozen sifreleme parolasi da korundu. Yedeklerinizi '
                                            . 'sildikten sonra bu satiri elle silebilirsiniz.',
            ], false );
        }
        // ══ WP-003 (denetim 2026-09-19): "YEDEKLERİMİ KORU" ONLARI AÇAN ANAHTARI SİLİYORDU ══
        //
        // `yedekalma_fallback_enc_key` bu listede YOKTU → joker `DELETE … LIKE 'yedekalma\_%'`
        // onu götürüyordu. BYOK parolasını (`enc_passphrase_encrypted`) çözen anahtarın İKİ
        // kaynağı var (`Yedekalma_Auth` anahtar cozumleme zinciri):
        //   1. `uploads/.yedekalma/fbk.php` — kaldirmada KORUNUYOR (dosya korumasi dali) ✅
        //   2. `wp_options['yedekalma_fallback_enc_key']` — yalnız dosya YAZILAMADIĞINDA
        //      kullanılan son çare — ve SİLİNİYORDU ❌
        // Yani: uploads'a yazamayan bir hostta + `AUTH_KEY` tanımsızken + BYOK açıkken,
        // kullanıcı "yedeklerimi KORU" dediğinde parola özenle korunuyor (parola koruma bloku),
        // onu çözen TEK anahtar siliniyordu → arşivler diskte, içerikleri SONSUZA DEK
        // ulaşılamaz. Bu, `RST-855`in kapattığını ilan ettiği sınıfın ta kendisi
        // (o blok bu dosyada hala duruyor ve doğru gerekçeyi yazıyor).
        //
        // İkiz liste anahtarı ZATEN taşıyordu: `class-rest-bridge.php` korunacaklar listesi.
        // ⚠ Elle tutulan bu keep-list ÜÇÜNCÜ kez bayatladı (`yedekalma_secret` 2026-07-27,
        //   `enc_passphrase_encrypted` 2026-09-04, `fallback_enc_key` bugün). Doğru yön
        //   deny-list'tir (`trait-rest-bridge-restore.php` → `ep_direct_restore` öyle yapıyor): yeni eklenen her
        //   anahtar VARSAYILAN OLARAK korunur. Bu dosyada dönüştürme ayrı bir kalemdir;
        //   şimdilik eksik anahtar eklendi ve gerekçe yazıldı.
        $keep = [ 'yedekalma_dl_tokens', 'yedekalma_local_backups', 'yedekalma_local_dirname',
                  'yedekalma_quarantine', 'yedekalma_fallback_enc_key' ];
        if ( $__paro !== '' ) { $keep[] = 'yedekalma_settings'; }
        $ph   = implode( ',', array_fill( 0, count( $keep ), '%s' ) );
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'yedekalma\\_%' AND option_name NOT IN ($ph)",
            $keep
        ) );
    } else {
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'yedekalma\\_%'" );
    }
    // == WP-855 (denetim 2026-09-04): `ya_rn_*` HICBIR SUPURGEYE TAKILMIYORDU ==========
    //
    // SEC-716 nonce defterini 'tek satir' modelinden 'satir basina bir kayit' modeline
    // cevirdi ve satirlari `ya_rn_<sha256>` diye adlandirdi. Yukaridaki joker silme ise
    // yalniz `yedekalma_%` desenini taniyor — yani bu option ailesi kaldirma sirasinda
    // HIC dokunulmadan `wp_options`ta kaliyordu. Beyan ile davranis ayrismisti.
    //
    // UYARI — BUDAYICI BUNU KAPATMAZ: `YA_Rest_Guard::nonce_defteri_buda()` (a) ~20 cagrida
    //   BIR kosar ve (b) yalniz SURESI GECMIS satirlari siler. Eklenti kaldirildigi anda
    //   suresi henuz dolmamis her satir KALICI cop olur ve bir daha kosacak kod YOKTUR.
    // UYARI — BU SATIRLAR 'YEDEGE GIDEN ISARETCI' DEGILDIR (RST-855 kurali gecerli degil):
    //   700 saniyelik tekrar-oynatma jetonlaridir, veri tasimazlar. Bu yuzden `$delete_files`
    //   dalindan BAGIMSIZ, kosulsuz silinirler.
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ya\\_rn\\_%'" );
    // Ayni ailenin eski TEK SATIRLI hali `yedekalma_restore_nonces` idi; o zaten
    // `yedekalma_%` desenine takiliyor ve yukarida siliniyor.
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_yedekalma\\_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_yedekalma\\_%'" );
    // ══ WP-008 (denetim 2026-09-19): "BU TEK OPTION AILESI" BEYANI YANLISTI ═══════
    // Yukaridaki WP-855 notu `ya_rn_`i kacan TEK aile diye yaziyordu. Olculdu — DEGIL:
    // `admin/class-admin.php` iki transient ailesi daha uretiyor ve ikisi de her
    // supurgeden kaciyor (`yedekalma_%` desenine uymuyorlar):
    //   · `ya_impact_<md5>`  — haric-tutma etkisi onbellegi (class-admin.php)
    //   · `ya_dsz2_<md5>`    — dizin boyutu onbellegi (class-admin.php)
    // Etki DUSUK (ikisi de TTL'li); degeri ENVANTERIN YANLIS OLMASINDA — "tek aile"
    // cumlesi bir sonraki okuyucuyu baska aile ARAMAKTAN alikoyar.
    // Bu satirlar veri TASIMAZ, o yuzden `$delete_files` dalindan BAGIMSIZ silinirler.
    foreach ( array( 'ya\\_impact\\_', 'ya\\_dsz2\\_' ) as $__aile ) {
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '{$__aile}%'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_{$__aile}%'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_{$__aile}%'" );
    }
    // Site transient'ları (multisite ağ genelinde de olabilir).
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_site\\_transient\\_yedekalma\\_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_site\\_transient\\_timeout\\_yedekalma\\_%'" );
}

// ── Zamanlanmış görevler: heartbeat + yerel otomatik yedekleme cron'ları ──
wp_clear_scheduled_hook( 'yedekalma_heartbeat_event' );
wp_clear_scheduled_hook( 'yedekalma_local_cron_file_backup_event' );
wp_clear_scheduled_hook( 'yedekalma_local_cron_db_backup_event' );
wp_clear_scheduled_hook( 'yedekalma_pro_files_event' );
wp_clear_scheduled_hook( 'yedekalma_pro_db_event' );
wp_clear_scheduled_hook( 'yedekalma_pro_email_event' );
