<?php
/**
 * İSTEMCİ TARAFI GERİ YÜKLEME (`ep_direct_restore` + `ya_apply_zip` + `ya_search_replace_db`).
 *
 * ARCH-010 / PROD-258(a) (2026-10-05): `class-rest-bridge.php` 8 600+ satırdı ve dosya boyutu
 * borcu 5 kez ertelenmişti. Önceki ölçüm "ayrı sınıfa taşımak 21 private metodu PUBLIC yapar —
 * WP.org'da yayınlanmış eklentinin API yüzeyi genişler" diyordu. TRAIT bunu yapmaz: buradaki
 * metotlar `Yedekalma_Rest_Bridge` sınıfının parçası olarak derlenir, görünürlükleri
 * (`private static`) AYNEN kalır ve `self::` aynı sınıfı gösterir. Gövdeler BİREBİR taşındı.
 * ⚠ Bu dosya yalnız `class-rest-bridge.php` tarafından yüklenir; tek başına bir şey tanımlamaz.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait Yedekalma_Rest_Bridge_Restore {
    /**
     * CLIENT-SIDE RESTORE: yedeği hedeften (S3/Drive/OneDrive/Dropbox/Yandex/BYOS)
     * DOĞRUDAN bu WP sunucusuna indirir, bütünlüğü doğrular ve uygular (dosyalar
     * ABSPATH'e, database_backup.sql → DB'ye). Dosya yedekalma sunucusuna uğramaz.
     * Gövde: { download_url|byos, headers?, mode(all|files|db), checksum }
     */
    public static function ep_direct_restore( $req ) {
        if ( ! self::authed( $req ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'forbidden' ], 403 );
        // SEC-902/SEC-907: statik sır TEK BAŞINA YETMEZ (RCE-eşdeğeri uç) + hız sınırı.
        // Gerekçe ve sözleşme: `Yedekalma_Rest_Guard` docblock'u.
        if ( ! Yedekalma_Rest_Guard::rate_ok( 'restore', 5, 60, true ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'rate_limited',
                'hint' => 'Cok fazla geri yukleme istegi. Bir dakika bekleyip tekrar deneyin.' ], 429 );
        }
        if ( ! Yedekalma_Rest_Guard::restore_hmac_ok( $req ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'stale_or_missing_auth',
                'hint' => 'Panel bu ucu zaman sinirli HMAC ile cagirir (X-Yedekalma-Auth). Panelinizi guncelleyin.' ], 403 );
        }
        if ( ! class_exists( 'ZipArchive' ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'no_ziparchive' ], 200 );
        if ( ! function_exists( 'curl_init' ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'no_curl' ], 200 );

        // ══ RST-514 (denetim 2026-09-29): GERİ YÜKLEME ORTAK KİLİDİ ALIR + İŞARET KOYAR ══
        // Modül geri yüklemede `temp/.run.lock` ve `.restore_active` alıyor (QA-03/CORE-013);
        // WP ikizi ALMIYORDU. `set_time_limit(0)` + `ignore_user_abort` yüzünden süreç panelin
        // 1800 sn zaman aşımından sonra da sürüyor, panel yeniden deniyor → ikinci geri
        // yükleme AYNI canlı DB/dosyalara paralel uygulanabiliyordu; eklentinin yerel
        // zamanlanmış yedeği de yarı geri yüklenmiş siteyi arşivleyip "tamamlandı" sayabiliyordu.
        // Kilit yedek yollarıyla AYNI (`ya_try_run_lock`): meşgulse 409, FAIL-OPEN (null) devam.
        // `$__kilit` bilerek fonksiyon sonuna kadar YAŞAR — fd kapanınca kilit serbest kalır.
        $__kilit = function_exists( 'ya_try_run_lock' ) ? ya_try_run_lock() : null;   // WP-4001: dilimler ARASI flock boş → transient de sorulur
        if ( false === $__kilit || ( class_exists( 'Yedekalma_Arsiv_Yardimci' ) && Yedekalma_Arsiv_Yardimci::parcali_yedek_suruyor_mu() ) ) {
            return new WP_REST_Response( [ 'ok' => false, 'error' => 'busy',
                'detail' => 'Bu sitede başka bir yedekleme/geri yükleme hâlâ sürüyor — geri yükleme '
                          . 'başlatılmadı. Sürmekte olan işlem bitince tekrar deneyin.' ], 409 );
        }
        if ( function_exists( 'ya_restore_isaretle' ) ) { ya_restore_isaretle(); }
        self::ya_raise_limits( '1024M' );

        $new_siteurl = rtrim( site_url(), '/' );
        $new_home    = rtrim( home_url(), '/' );

        // PRESERVE PLUGIN OPTIONS BEFORE RESTORE
        //
        // ── WP-901 (denetim 2026-08-28): LİSTE ARTIK ELLE TUTULMUYOR, TÜRETİLİYOR ────────
        // Elle tutulan liste 8 girdi taşıyordu; eklentinin ürettiği option sayısı 18+.
        // Korunmayanların arasında `yedekalma_local_dirname` (yedek klasörünün RASTGELE adı)
        // ve `yedekalma_dl_tokens` (jeton→dosya defteri) vardı. DB geri yüklemesinden sonra
        // dirname yedekteki (ya da hiç var olmayan) değere dönüyor; option boşsa
        // `yedekalma_local_backup_dirname()` YENİ bir rastgele ad üretiyor ve
        // `ya_local_backup_roots()` eski klasörü HİÇBİR kökte tanımıyor → diskte duran her
        // arşivin indirme/geri yükleme/silme yolu 404. Dosyalar yerinde, ulaşan yol yok.
        //
        // Aynı kural `uninstall.php:173`'te zaten yazılıydı: "dosyalar SİLİNMİYORSA, onlara
        // ulaşmayı sağlayan kayıtlar da SİLİNMEZ." Kural ikiz listeye taşınmamıştı — ki bu
        // listenin ELLE tutulmasının kendisinin hata olduğunun kanıtıdır (aynı listede
        // 2026-07-27'de düzeltilen 'yedekalma_secret' yarası da öyle doğmuştu).
        //
        // YÖN DEĞİŞTİ (fail-safe): artık `yedekalma*` önekli TÜM option'lar KORUNUR; yedekle
        // birlikte gitmesi GEREKENLER aşağıdaki AÇIK deny-listede beyan edilir. Böylece
        // ileride eklenen bir option varsayılan olarak korunur — unutulması veri kaybı değil,
        // en fazla "fazladan korundu" demektir.
        $preserved_options = [];
        // Yedekle BİRLİKTE gelmesi istenen (yani KORUNMAYACAK) option'lar. Bugün BOŞ:
        // eklentinin hiçbir option'ı yedeğin içindeki değeriyle geri gelmemelidir — hepsi
        // BU kurulumun kimliğini/durumunu tarif eder (sır, klasör adı, jeton defteri,
        // yerel yedek listesi, karantina defteri, dil, kurulu sürüm…).
        $preserve_deny = [];
        $keys_to_preserve = [ 'yedekalma' ];   // önek taraması alt çizgisiz kök adı yakalamaz
        global $wpdb;
        $found = $wpdb->get_col(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'yedekalma\_%'"
        );
        if ( is_array( $found ) ) {
            foreach ( $found as $on ) {
                $on = (string) $on;
                if ( '' === $on || in_array( $on, $preserve_deny, true ) ) { continue; }
                $keys_to_preserve[] = $on;
            }
        }
        // Önek taraması bir sebeple boş dönerse (kısıtlı DB kullanıcısı) ESKİ ÇEKİRDEK liste
        // yine de korunmalı — kapsam daralabilir ama SIFIRA düşmemeli.
        $keys_to_preserve = array_values( array_unique( array_merge( $keys_to_preserve, [
            'yedekalma_settings',
            'yedekalma_local_backups',
            'yedekalma_local_dirname',   // WP-901: arşivlere giden YOL — kaybı 404 demektir
            'yedekalma_dl_tokens',       // WP-901: jeton→dosya defteri
            'yedekalma_local_jobs',
            'yedekalma_log',
            // DÜZELTME (2026-07-27): 'yedekalma_secret' YANLIŞ ADdı — böyle bir option yok.
            // Gerçek sır anahtarları aşağıdakiler. Yanlış ad yüzünden DB restore sonrası
            // pull_secret yedekteki (eski) değerle EZİLİYOR, panelin gönderdiği güncel sır
            // tutmuyordu → sonraki tetiklemeler 403, yeniden handshake gerekiyordu.
            self::OPT_SECRET,           // yedekalma_pull_secret (eski düz metin)
            self::OPT_SECRET_ENC,       // yedekalma_pull_secret_encrypted (AUTH_KEY şifreli)
            'yedekalma_fallback_enc_key', // AUTH_KEY yoksa üretilen kalıcı şifreleme anahtarı
        ] ) ) );
        if ( $preserve_deny ) {
            $keys_to_preserve = array_values( array_diff( $keys_to_preserve, $preserve_deny ) );
        }
        foreach ( $keys_to_preserve as $key ) {
            $val = get_option( $key );
            if ( $val !== false ) {
                $preserved_options[$key] = $val;
            }
        }

        $body = json_decode( (string) $req->get_body(), true );
        if ( ! is_array( $body ) ) return new WP_REST_Response( [ 'ok' => false, 'error' => 'bad_body' ], 400 );
        // ── BİLİNMEYEN MOD: FAIL-CLOSED (2026-08-12) ────────────────────────────────
        // ÖNCEKİ KOD bilinmeyen modu sessizce 'all'a düşürüyordu — yani EN YIKICI seçeneğe.
        // Panel bu hatayı kendi tarafında zaten fail-closed'a çevirmişti
        // (RestoreService::agentMode(): "bilinmeyen modu modüle GÖNDERME — orada 'all'a
        // düşer = yıkıcı"), ama korumanın tek kopyası PANELDEYDİ; eklenti kendini
        // savunmuyordu. Panel ileride `files:uploads` / `tables:x,y` gibi bir mod
        // gönderirse (bu önekleri zaten tanıyor), eski davranış TÜM SİTE + VERİTABANI
        // üzerine yazma demekti.
        // Kural: anlamadığın bir talimatı EN YIKICI yorumuyla uygulama — reddet.
        $mode     = isset( $body['mode'] ) ? (string) $body['mode'] : 'all';
        if ( ! in_array( $mode, [ 'all', 'files', 'db', 'email' ], true ) ) {
            return new WP_REST_Response( [
                'ok'      => false,
                'error'   => 'unknown_mode',
                'message' => 'Bilinmeyen geri yükleme modu — güvenlik gereği HİÇBİR işlem yapılmadı. Eklentiyi güncelleyin.',
            ], 400 );
        }
        // E-posta restore eşlemesi (opsiyonel): mail_map = eski→yeni hesap adı; boşsa aynı-hesap.
        $mailMap   = ( isset( $body['mail_map'] ) && is_array( $body['mail_map'] ) ) ? $body['mail_map'] : [];
        $mailAccts = ( isset( $body['mail_accounts'] ) && is_array( $body['mail_accounts'] ) ) ? $body['mail_accounts'] : [];
        // ══ AGT-268 (denetim 2026-09-25): `mail_scope` HİÇBİR SAHA MODÜLÜNDE OKUNMUYORDU ══
        // Ölçüm: `git grep -n "mail_scope" -- plugin client_agent storage_receiver` → 0 isabet;
        // ikizi `db_scope` → 16 isabet (uçtan uca uygulanıyor). Yani boş `mail_accounts`
        // burada KOŞULSUZ "tüm hesaplar" demekti ve `mail_scope` ile taşınan "hiçbiri" niyeti
        // yalnız PANELDE zorlanıyordu. `mail_accounts` alanını hiç göndermeyen bir istemci
        // müşterinin CANLI IMAP kutularının üzerine yazdırabilirdi — imap_append GERİ ALINAMAZ.
        // Alan GELMEZSE davranış AYNEN korunur (eski panel uyumu); yalnız geldiğinde zorlanır.
        $mailScope = strtolower( trim( (string) ( $body['mail_scope'] ?? '' ) ) );
        if ( $mailScope !== '' && $mailScope !== 'all' && $mailScope !== 'list' ) {
            // Bilinmeyen değeri 'all'a DÜŞÜRME — `unknown_mode` ile aynı ders: anlamadığın
            // talimatı EN YIKICI yorumuyla uygulama, reddet.
            return new WP_REST_Response( [
                'ok'      => false,
                'error'   => 'bad_mail_scope',
                'message' => 'Bilinmeyen mail_scope — güvenlik gereği HİÇBİR işlem yapılmadı. Beklenen: all|list.',
            ], 400 );
        }
        if ( $mailScope === 'list' && empty( $mailAccts ) ) {
            return new WP_REST_Response( [
                'ok'      => false,
                'error'   => 'empty_mail_list',
                'message' => 'mail_scope="list" verildi ama mail_accounts BOŞ. Bu istek "hiçbiri" mi '
                           . '"hepsi" mi demek belirsiz; tahmin edip CANLI posta kutularının ÜZERİNE '
                           . 'YAZMAK yerine reddedildi. Hepsini istiyorsanız mail_scope="all" gönderin.',
            ], 400 );
        }
        if ( $mailScope === 'all' ) { $mailAccts = []; }   // niyet açık: daraltma YOK
        $url      = isset( $body['download_url'] ) ? (string) $body['download_url'] : '';
        $checksum = isset( $body['checksum'] ) ? (string) $body['checksum'] : '';
        $headers  = ( isset( $body['headers'] ) && is_array( $body['headers'] ) ) ? $body['headers'] : [];
        $byos     = ( isset( $body['byos'] ) && is_array( $body['byos'] ) ) ? $body['byos'] : null;

        // Katmanlar: diferansiyel (artımlı) restore'da [temel(tam), diff] SIRAYLA uygulanır;
        // aksi halde tek katman (üst düzey alanlar — eski panel uyumu).
        $layers = ( isset( $body['layers'] ) && is_array( $body['layers'] ) && count( $body['layers'] ) > 0 )
            ? $body['layers']
            : [ [ 'download_url' => $url, 'headers' => $headers, 'byos' => $byos, 'checksum' => $checksum ] ];
        $deleted = ( isset( $body['deleted'] ) && is_array( $body['deleted'] ) ) ? $body['deleted'] : [];

        // ── AGENT-002 (denetim 2026-08-15): "BU DOSYAYI GERİ YÜKLEME" LİSTESİ HİÇ UYGULANMIYORDU ──
        // client_agent/restore.php kullanıcının seçimini ÜÇ dalda birden zorluyor
        // (ya_path_excluded → satır 948, 1063, 1730). WP ikizinde karşılığı YOKTU: eklentide
        // `exclude_paths` geçen tek iki yer YEDEK ALMA tarafıydı. Sonuç: WordPress kanalından
        // geri yüklemede kullanıcının "koru" dediği dosyalar (tipik olarak wp-config.php,
        // .htaccess, wp-content/uploads) SESSİZCE ÜZERİNE YAZILIYORDU — üstelik kullanıcı
        // seçimi arayüzde yapmıştı ve hiçbir uyarı almıyordu.
        $excludePaths = [];
        if ( isset( $body['exclude_paths'] ) && is_array( $body['exclude_paths'] ) ) {
            foreach ( $body['exclude_paths'] as $ep ) {
                $ep = trim( str_replace( '\\', '/', (string) $ep ), '/' );
                // RST-516: bölüt bazlı `..` + NUL reddi (`foto..jpg` meşrudur) — Guard docblock'u.
                if ( Yedekalma_Rest_Guard::haric_yolu_gecerli_mi( $ep ) ) { $excludePaths[] = $ep; }
                if ( count( $excludePaths ) >= 5000 ) break; // payload tavanı (agent ile aynı)
            }
        }

        // ── WP-501'İN İKİNCİ YARISI (denetim 2026-08-19): YAPILANDIRMAYI *BİLEREK* GERİ YÜKLEME ──
        // 1.57.6'da `wp-config.php` / `.htaccess` / `.user.ini` geri yüklemede KOŞULSUZ
        // korunur oldu — doğru taraf, çünkü yedekten bu yana DB kimliği/host değiştiyse
        // geri yükleme siteyi ONARMAK yerine DÜŞÜRÜR. Ama koruma bir SEÇENEK bırakmamıştı:
        // sunucu taşımasından sonra gerçekten eski `.htaccess`'i geri isteyen kullanıcının
        // hiçbir yolu yoktu (arayan müşteriye "dosyayı elle açıp yapıştırın" demek gerekiyordu).
        //
        // Artık geri yükleme modalinde açık bir onay kutusu var. VARSAYILAN KAPALI: bu alan
        // gönderilmezse (panel güdümlü geri yükleme, eski eklenti sürümü, doğrudan API çağrısı)
        // davranış 1.57.6 ile BİREBİR AYNI kalır — yani "bilgi yoksa KORU". Gevşeme YALNIZ bu
        // çalıştırma içindir; hiçbir yerde saklanmaz.
        $restoreConfig = ! empty( $body['restore_config'] );

        // ── BKP-201 (denetim 2026-08-16): BİLEŞEN SEÇİMİ HİÇ OKUNMUYORDU ────────────────
        // Mod sözlüğü (all|files|db|email) "dosya+mail ama VERİTABANI HARİÇ" gibi bir
        // kombinasyonu ifade EDEMEZ — 'all' her şeyi kapsar. Panel bu yüzden
        // `mode='all'` + `components{files,db,mail}` gönderiyor (RestoreBackup.jsx →
        // BackupController::restore). client_agent/restore.php bunu `ya_comp_on()` ile ÜÇ
        // dalda birden uyguluyor (satır 1017, 1533, 1628). WP köprüsünde `components`
        // dizesi HİÇ GEÇMİYORDU: kullanıcı "Veritabanı" kutusunu kapatıp dosya+mail geri
        // yüklediğinde türetilen mod 'all' oluyor ve eklenti DROP/CREATE/INSERT dökümünü
        // canlı veritabanına uyguluyordu. Kullanıcının AÇIKÇA hariç tuttuğu, geri dönüşü
        // olmayan bir üzerine yazma.
        // Gönderilmezse davranış değişmez (eski panel uyumu): mod ne diyorsa o.
        $compSel = null;
        if ( isset( $body['components'] ) && is_array( $body['components'] ) ) {
            $compSel = [
                'files' => ! empty( $body['components']['files'] ),
                'db'    => ! empty( $body['components']['db'] ),
                'mail'  => ! empty( $body['components']['mail'] ),
            ];
        }

        // RST-201 (2026-09-02): `db_names` HİÇ OKUNMUYORDU → seçilmeyen canlı DB eziliyor, uç `ok=true` dönüyordu.
        $dbNames = ( isset( $body['db_names'] ) && is_array( $body['db_names'] ) ) ? $body['db_names'] : [];
        $dbMap   = ( isset( $body['db_map'] ) && is_array( $body['db_map'] ) ) ? $body['db_map'] : [];
        $dbScope = strtolower( trim( (string) ( $body['db_scope'] ?? '' ) ) );  // RST-003: 'all'|'list' niyeti

        // ── WP-504'ÜN AÇIK YARISI (denetim 2026-08-19, kapanış 2026-08-20) ────────────────
        // Denetim "sağlaması (SHA-256) OLMAYAN katmanı REDDET" diyordu; o gün uygulanmamış,
        // yalnız `integrity: structural_only` damgası konmuştu. ÖLÇÜLDÜ (2026-08-20):
        //   • Panel veritabanı: 95 canlı yedek kaydının 95'inde checksum DOLU (0 boş) →
        //     panel güdümlü geri yüklemeler kesin retten ETKİLENMEZ.
        //   • AMA wp-admin'in KENDİ yerel listesi diskten kurtarılan arşivleri
        //     `checksum_sha256 => ''` ile kaydediyor (`Yedekalma_Admin::ya_discover_disk_backups()`
        //     — kodun kendi yorumu: "checksum bilinmiyor (restore boş checksum'ı tolere eder)").
        //     Bunlar `YEDEKALMA_OPTION_KEY` seçeneğine KALICI yazılıyor ve geri yüklenebiliyor.
        //     ⚠ Çapa SATIR NUMARASI değil SEMBOL ADIDIR (FIX-911): buradaki iki eski çıplak
        //       satır çapası (class-admin.php içinde) İKİSİ DE bayatlamıştı ve "kanıt" diye
        //       gösterilen satırlar alakasız kodu işaret ediyordu.
        // Yani koşulsuz ret, felaket anının TAM ORTASINDAKİ yolu — "kayıt gitti, arşiv
        // diskte duruyor" — kapatırdı. Bu yüzden WP-501 deseni: VARSAYILAN RET + kullanıcının
        // GÖRDÜĞÜ ve BİLEREK işaretlediği onay kutusu (`allow_unverified`).
        // Gönderilmezse (panel, eski sürüm, doğrudan API) → sağlamasız katman REDDEDİLİR.
        $allowUnverified = ! empty( $body['allow_unverified'] );

        // ── WP-513 (denetim 2026-08-18): KÖK **ÇÖZÜLMÜŞ** OLMALI ────────────────────────────
        // Bu `$root`, aşağıda İKİ yerde `realpath()` sonucuyla önek karşılaştırmasına giriyor:
        // `ya_apply_zip()`'te yazma hapsi (`realpath($destDir)`) ve `deleted` döngüsünde silme
        // hapsi (`realpath($path)`). Ham `ABSPATH` çözülmemiştir: paylaşımlı hostingde docroot
        // tipik olarak bir SEMBOLİK BAĞDIR (`/home/kullanici/public_html → /var/www/vhosts/...`).
        // O hostta `realpath()` daima HEDEF yolu döner, `$root` ise bağın yolunu taşır → önek
        // testi HİÇBİR ZAMAN tutmaz.
        // SONUÇ: her arşiv girdisi `skipped` sayılır, tek dosya yazılmaz, silme de yapılmaz —
        // ama yanıt `ok=true` döner. Kullanıcı "Geri yükleme başarıyla tamamlandı" görür,
        // site ONARILMAMIŞTIR ve bunu felaket gününde öğrenir. (Aynı hata sınıfının ölmüş
        // uçlardaki kardeşi BKP-208 mezar taşında anlatılıyor: "kökteki HER dosya sessizce
        // atlanıyor ve uç yine ok=true dönüyordu".)
        // `realpath` başarısız olursa (açık_basedir vb.) eski davranışa düşülür — kötüleşme yok.
        $root = @realpath( ABSPATH );
        $root = ( $root !== false && $root !== '' ) ? rtrim( str_replace( '\\', '/', $root ), '/' ) : rtrim( ABSPATH, '/\\' );
        $res = [ 'ok' => true, 'layers' => 0, 'files' => [ 'extracted' => 0, 'skipped' => 0, 'candidates' => 0 ] ];
        // WP-501: hangi rejimde çalıştığımızı yanıt TAŞISIN — kullanıcı "wp-config korundu mu?"
        // sorusunu sonuç ekranında görebilsin (sessiz davranış = açıklanamayan sonuç).
        $res['config_mode'] = $restoreConfig ? 'restored' : 'protected';

        // WP-504: SAĞLAMASIZ KATMAN — ONAY YOKSA HİÇ İNDİRME YOK.
        // ══ RST-511 (denetim 2026-09-29): KAPI TÜM KATMANLAR İÇİN DÖNGÜ ÖNCESİNDE ══════════
        // Eskiden katman katman bakılıyordu: katman 0 DB'yi ve dosyaları YAZDIKTAN sonra katman
        // 1'de reddedip "HİÇBİR ŞEY yapılmadı" diyordu — yanlış. Modül (RST-307) eksik katmanı
        // indirmeden ÖNCE topluca reddediyor; bu artık onun birebir karşılığı.
        foreach ( $layers as $li => $layer ) {
            $lck = isset( $layer['checksum'] ) ? (string) $layer['checksum'] : '';
            if ( $lck === '' && ! $allowUnverified ) {
                return new WP_REST_Response( [
                    'ok'      => false,
                    'error'   => 'checksum_missing',
                    'layer'   => $li,
                    'message' => 'Bu yedek için sağlama (SHA-256) kaydı YOK — arşivin bozulmadığı ya da '
                               . 'değiştirilmediği kanıtlanamıyor ve geri yükleme sitenizin üzerine yazar. '
                               . 'Güvenlik gereği HİÇBİR ŞEY yapılmadı. Yine de devam etmek istiyorsanız '
                               . 'geri yükleme penceresindeki "Sağlama kaydı olmayan bu yedeği yine de geri yükle" '
                               . 'kutusunu işaretleyin (API: allow_unverified).',
                ], 200 );
            }
        }

        // WP-403 kapısı döngüden ÖNCE hesaplanır: RST-511'in tek çıkışı da AYNI kararı kullanır.
        $__dbAcik = ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' )
                    && Yedekalma_Rest_Guard::db_secildi_mi( $dbNames, $dbMap, $dbScope );
        // WP-513: çekirdeğin bu eklentiye ait `auto_update_plugins`/`active_plugins` girişi — DB'den ÖNCE.
        $__eklentiKaydi = $__dbAcik ? Yedekalma_Rest_Guard::eklenti_kaydi_oku() : null;
        // RST-515: gövdedeki `backup_passphrase` doluysa O kullanılır (verify ile AYNI öncelik) —
        // parola değişiminden önceki yedekte "Doğrula" yeşil, "Geri Yükle" `decrypt_failed` oluyordu.
        $__govdeParola = isset( $body['backup_passphrase'] ) ? (string) $body['backup_passphrase'] : '';
        $__hata = null;          // RST-511: döngüden TEK çıkış
        $__dbDokunuldu = false;  // RST-511: bir katman DB'ye yazdıysa korunan option'lar geri yazılır
        // ══ RST-101 (denetim 2026-10-14): ÖNCE TÜM KATMANLAR HAZIR, SONRA UYGULA ══════════
        // Döngü eskiden indir → sha256 → çöz → doğrula → UYGULA'yı katman katman yapıyordu: katman
        // 1'in indirmesi/sağlaması/çözmesi düşerse katman 0 ZATEN siteye yazılmış oluyordu (karışık
        // site). Artık A) HAZIRLIK fazı tüm katmanları indirip SHA-256 + çözme + yapısal doğrulamadan
        // geçirir; biri düşerse hazırlananlar silinir ve HİÇBİR ŞEY yazılmaz. B) UYGULAMA fazı
        // yalnız hepsi hazırsa ve disk payı yetiyorsa koşar. Modül ikizi: client_agent/restore.php.
        $__hazir = []; $__zincirOnek = null;   // WP-3804: tam tabanın önek kararı (beyansız artımlı katman ona uyar)

        foreach ( $layers as $li => $layer ) {
            $lurl  = isset( $layer['download_url'] ) ? (string) $layer['download_url'] : '';
            $lhdr  = ( isset( $layer['headers'] ) && is_array( $layer['headers'] ) ) ? $layer['headers'] : [];
            $lbyos = ( isset( $layer['byos'] ) && is_array( $layer['byos'] ) ) ? $layer['byos'] : null;
            $lck   = isset( $layer['checksum'] ) ? (string) $layer['checksum'] : '';

            $tmp = self::ya_tempfile( 'yedekalma_restore_', Yedekalma_Arsiv_Yardimci::katman_uzantisi( $layer ) );
            if ( ! $tmp ) { $__hata = [ 'ok' => false, 'error' => 'temp_failed', 'detail' => self::$ya_tempfile_hata, 'layer' => $li ]; break; }   // WP-455
            // WP-509: fatal/timeout dahil HER çıkışta silinsin. Aşağıdaki @unlink çağrıları
            // kalıyor (erken silme daha iyidir); bu yalnızca emniyet ağı.
            self::ya_reap_on_shutdown( $tmp );
            self::ya_reap_on_shutdown( $tmp . '.dbsql.gz' ); // ya_apply_zip'in DB dökümü
            self::ya_reap_on_shutdown( $tmp . '.dec' ); self::ya_reap_on_shutdown( $tmp . '.rng' );   // .dec: çözülmüş kopya · WP-453: .rng Range devam yan dosyası

            // 1) DOĞRUDAN indir (buluttan / kendi sunucusundan — yedekalma sunucusuna uğramaz)
            if ( isset( $layer['local_file'] ) && file_exists( $layer['local_file'] ) ) {
                $okDl = @copy( $layer['local_file'], $tmp );
            } else {
                $okDl = $lbyos ? self::ya_byos_download( $lbyos, $tmp ) : self::ya_url_download( $lurl, $lhdr, $tmp );
            }
            if ( ! $okDl ) { @unlink( $tmp ); $__hata = [ 'ok' => false, 'layer' => $li ] + self::ya_indirme_hatasi( $lbyos ); break; }   // WP-451: ticket_expired ayrı

            // 2) Bütünlük (SHA-256, ŞİFRELİ arşif üzerinden — buluttaki dosyayla birebir mi)
            //
            // ── WP-504 (denetim 2026-08-18): "SAĞLAMA YOKSA HİÇ KONTROL YOK" DURUMU BİTTİ ──
            // Eski koşul `if ( $lck !== '' && ! hash_equals(...) )` idi: katman sağlama
            // taşımıyorsa HİÇBİR bütünlük kontrolü yapılmıyor, indirilen ne ise doğrudan
            // sitenin üzerine yazılıyordu. `filesize > 22` (boş zip boyutu) dışında hiçbir şey
            // ölçülmediği için, hedefin döndürdüğü bir HTML hata sayfası ya da yarım aktarım
            // "başarılı indirme" sayılabiliyordu. Veritabanı tarafı bunu BAŞTAN BERİ doğru
            // yapıyor (`ya_import_sqlgz` tek ifade çalıştırmadan `YEDEKALMA_DUMP_COMPLETE`
            // damgasını arar) — gevşek olan, asıl YIKICI olan dosya yoluydu.
            //
            // Artık HER katman en az bir bütünlük kapısından geçer:
            //   · sağlama VARSA  → SHA-256 karşılaştırması (aşağıda),
            //   · sağlama YOKSA  → aktarım uzunluğu (Content-Length / ftp_size / sftp stat) +
            //                      YAPISAL doğrulama (2.9: CHECKCONS + CRC örneklemesi +
            //                      DB tarafında `YEDEKALMA_DUMP_COMPLETE`).
            // KAPANIŞ (2026-08-20): "sağlaması olmayan katmanı REDDET" ARTIK VARSAYILAN —
            // yukarıda, İNDİRMEDEN ÖNCE (`checksum_missing`). Koşulsuz ret yerine açık onay
            // seçildi: ölçüm, wp-admin'in diskten KURTARDIĞI yerel arşivlerin sağlamasız
            // kaydedildiğini gösterdi (class-admin.php:2005) — koşulsuz ret, kaydı kaybolmuş
            // ama arşivi duran bir siteyi kurtarma yolunu kapatırdı. Buraya ancak kullanıcı
            // kutuyu İŞARETLEDİYSE (`allow_unverified`) gelinir; o durumda katman yine
            // yapısal kapılardan geçer (aktarım uzunluğu + 2.9 CHECKCONS/CRC + DB damgası)
            // ve sonuç ekranında `integrity` alanıyla AÇIKÇA raporlanır.
            if ( $lck === '' ) {
                $res['integrity'] = 'structural_only';
                $res['integrity_ack'] = true;   // kullanıcı bilerek onayladı (sessiz gevşeme değil)
                if ( ! isset( $res['integrity_layers'] ) ) { $res['integrity_layers'] = []; }
                $res['integrity_layers'][] = $li;
            }
            if ( $lck !== '' && ! hash_equals( $lck, hash_file( 'sha256', $tmp ) ) ) {
                @unlink( $tmp ); $__hata = [ 'ok' => false, 'error' => 'checksum_mismatch', 'layer' => $li ]; break;
            }

            // 2.5) ŞİFRELİ mi? (YAENC magic) → çöz (parola body'de). HMAC içeride doğrulanır.
            if ( self::ya_enc_is_encrypted( $tmp ) ) {
                // RST-515: gövde parolası öncelikli, yoksa lokal parola (`ep_verify_backup` ile AYNI sıra).
                $dpass = $__govdeParola !== '' ? $__govdeParola : ( new Yedekalma_Auth() )->get_passphrase();
                $dec = $tmp . '.dec';
                if ( $dpass === '' || ! self::ya_enc_decrypt_file( $tmp, $dec, $dpass ) ) {
                    @unlink( $tmp ); @unlink( $dec );
                    $__hata = [ 'ok' => false, 'error' => 'decrypt_failed', 'layer' => $li,
                        'detail' => $dpass === '' ? 'parola yok' : 'çözme/HMAC başarısız (parola yanlış ya da arşif bozuk)' ];
                    break;
                }
                @unlink( $tmp ); @rename( $dec, $tmp );
            }

            // ── 2.9) WP-504: YAPISAL DOĞRULAMA — ÜZERİNE YAZMADAN ÖNCE ─────────────────────
            // Uygulama yolu arşivi `$zip->open( $tmp )` ile GEVŞEK açıyordu; oysa DOĞRULAYICI
            // (`ya_validate_backup_file`) `ZipArchive::CHECKCONS` kullanıyor. Yani yalnızca
            // "bu yedek sağlam mı?" diye BAKAN yol katı, siteyi EZEN yol gevşekti — tam tersi
            // olmalıydı. Aynı doğrulayıcıyı burada da çağırıyoruz; böylece iki gerekçe birden
            // korunuyor: (1) katı CHECKCONS uygulanıyor, (2) BKP-102'nin ikinci kapısı
            // (bazı hosting libzip'leri sağlam arşive de hata verir → gevşek kipte girdileri
            // gerçekten okuyup CRC doğrula) sayesinde sağlam yedekler reddedilmiyor.
            // Kod ÇOĞALTILMIYOR: tek doğrulayıcı, iki çağıran (wp-admin yerel dal + bu uç).
            $lval = self::ya_validate_backup_file( $tmp, '' );
            if ( empty( $lval['ok'] ) ) {
                @unlink( $tmp );
                $__hata = [ 'ok' => false, 'error' => 'archive_invalid', 'layer' => $li,
                    'detail' => isset( $lval['error'] ) ? (string) $lval['error'] : 'arşiv doğrulanamadı' ];
                break;
            }

            $__hazir[ $li ] = $tmp;   // RST-101: doğrulandı, uygulama fazını bekliyor
        }

        // RST-101: hazırlık fazında düştüyse hazırlanan kopyaları sil — siteye HİÇBİR ŞEY yazılmadı.
        if ( $__hata !== null ) {
            foreach ( $__hazir as $__ht ) { @unlink( $__ht ); }
            $__hazir = [];
        }

        // RST-101 disk payı: hazır katmanlar aynı anda diskte durur; açma için en büyük katmanın
        // ~1.5 katı boş alan aranır (modülle aynı kural). Ölçülemiyorsa (false) geçilir.
        if ( $__hata === null && count( $layers ) > 1 ) {
            $__enBuyuk = 0;
            foreach ( $__hazir as $__ht ) { $__enBuyuk = max( $__enBuyuk, (int) @filesize( $__ht ) ); }
            $__bos = self::ya_disk_free( dirname( (string) reset( $__hazir ) ) );
            if ( $__bos !== false && $__enBuyuk > 0 && $__bos < $__enBuyuk * 1.5 ) {
                foreach ( $__hazir as $__ht ) { @unlink( $__ht ); }
                $__hazir = [];
                $__hata = [ 'ok' => false, 'error' => 'insufficient_disk',
                    'detail' => 'Tüm katmanlar doğrulandı ancak uygulamak için ≈ ' . (int) ceil( $__enBuyuk * 1.5 / 1048576 )
                        . ' MB boş alan gerekiyor (boş ' . (int) floor( (float) $__bos / 1048576 ) . ' MB). Yer açıp tekrar deneyin.',
                    'layer' => 0 ];
            }
        }

        // B) UYGULAMA — yalnız tüm katmanlar hazırsa.
        if ( $__hata === null ) {
        foreach ( $__hazir as $li => $tmp ) {
            // 3) Uygula (her katman bir öncekinin üzerine yazar)
            try {
                self::ya_apply_zip( $tmp, $mode, $root, $res, $excludePaths, $compSel, $restoreConfig, $dbNames, $dbMap, $dbScope, $__zincirOnek );   // WP-3804
                if ( $__dbAcik && isset( $res['db'] ) ) { $__dbDokunuldu = true; }
            } catch ( \Throwable $e ) {
                @unlink( $tmp );
                // RST-510: adsız döküm + `db_map` reddi veritabanına DOKUNMADAN atılır — "yarıda
                // kaldı" değil "hiç başlamadı"; korunan option'lar geri yazılmaz (yazılacak şey yok).
                if ( $e->getMessage() === 'db_map_unsupported_for_unnamed_dump' ) {
                    $__hata = [ 'ok' => false, 'error' => 'db_map_unsupported_for_unnamed_dump', 'layer' => $li,
                        'message' => 'Bu arşivin veritabanı dökümü adsız (kökte) ve eklenti yalnız sitenin KENDİ '
                                   . 'veritabanına (' . ( defined( 'DB_NAME' ) ? DB_NAME : '?' ) . ') yazabilir. '
                                   . '"Başka veritabanına yaz" eşlemesi uygulanamaz; canlı veritabanını ezmemek için '
                                   . 'geri yükleme REDDEDİLDİ. Eşlemeyi kaldırıp tekrar deneyin.' ];
                    break;
                }
                // İstisna DB içe aktarımının ORTASINDA doğmuş olabilir → kapı açıksa korunan
                // option'lar tek çıkışta geri yazılır (eski satır içi döngü WP-002 kusurunu taşıyordu).
                if ( $__dbAcik ) { $__dbDokunuldu = true; }
                $__hata = $e->getMessage() === 'db_import_failed' ? Yedekalma_Arsiv_Yardimci::db_import_hatasi( $res, $li ) : [ 'ok' => false, 'error' => 'apply_failed', 'detail' => $e->getMessage(), 'layer' => $li ];   // RST-1621
                break;
            }
            // 3b) E-POSTA RESTORE: arşivdeki eposta/*.eml'leri IMAP kutularına imap_append (dedup).
            // mode all/email. Best-effort: e-posta hatası dosya/DB restore'unu BOZMAZ.
            if ( ( $mode === 'all' || $mode === 'email' ) && self::ya_comp_on( $compSel, 'mail' ) ) {
                try {
                    Yedekalma_Rest_Mail::zipten_geri_yukle( $tmp, $mailMap, $mailAccts, $res, $mailScope ); // AGT-268
                } catch ( \Throwable $e ) {
                    if ( ! isset( $res['email'] ) ) { $res['email'] = [ 'appended' => 0, 'skipped_dup' => 0, 'accounts' => 0, 'errors' => [] ]; }
                    $res['email']['errors'][] = 'exception: ' . $e->getMessage();
                    // WP-002 kardeşi (denetim 2026-09-09): `mode='all'`'da best-effort DOĞRUDUR
                    // — e-posta hatası dosya/DB restore'unu bozmamalı. Ama `mode='email'`'de
                    // korunacak BAŞKA bileşen yoktur: istisna yutulunca `$res['ok']` `true`
                    // kalıyor ve panel işi "Geri Yükleme Tamamlandı" damgalıyordu.
                    if ( $mode === 'email' ) {
                        $res['ok']    = false;
                        $res['error'] = 'email_restore_exception';
                    }
                }
            }
            @unlink( $tmp );
            $res['layers']++;
            unset( $__hazir[ $li ] );
        }
        }

        // ══ RST-511: DÖNGÜNÜN TEK HATA ÇIKIŞI ══════════════════════════════════════════════
        // Katman ≥1 hatasında önceki katmanlar SİTEYE YAZILMIŞTIR: sonuç `partial` işaretlenir
        // (modül AGT-010 ile aynı dil) ve DB açıldıysa eklentinin kendi option'ları geri yazılır
        // — yoksa `yedekalma_local_dirname` / `pull_secret` yedekteki hâline dönmüş kalır
        // (arşivler 404, panel bağlantısı 403 — WP-901 sınıfı).
        if ( $__hata !== null ) {
            // RST-101: hazırlık fazı hatası (layer > 0 olsa bile) siteye dokunmaz → partial DEĞİL.
            if ( $res['layers'] > 0 ) {
                $__hata['partial']        = true;
                $__hata['layers_applied'] = (int) $res['layers'];
                $__hata['partial_reason'] = 'Katman ' . (int) $__hata['layer'] . ' uygulanamadı (' . $__hata['error'] . '); '
                    . 'ÖNCEKİ ' . (int) $res['layers'] . ' katman SİTEYE YAZILDI — site karışık durumda olabilir. '
                    . 'Aynı geri yüklemeyi sorun giderildikten sonra baştan tekrarlayın.';
            }
            if ( $__dbDokunuldu ) {
                // LOGIC-2243: yarıda kalan içe aktarma da siteurl/home'u ESKİ hosta çevirmiş olabilir → yeni adres yazılır.
                $__hata['site_url_written'] = Yedekalma_Geri_Yukleme_Yardimci::site_adresini_yaz( $new_siteurl, $new_home );
                $__gy = Yedekalma_Rest_Guard::korunan_optionlari_geri_yaz( $preserved_options );
                if ( is_array( $__gy ) && ! empty( $__gy['basarisiz'] ) ) { $__hata['preserve_failed'] = array_values( (array) $__gy['basarisiz'] ); }
                Yedekalma_Rest_Guard::eklenti_kaydi_geri_yaz( $__eklentiKaydi );   // WP-513
                if ( function_exists( 'wp_cache_flush' ) ) { wp_cache_flush(); }
            }
            return new WP_REST_Response( $__hata, 200 );
        }

        // ── WP-513: "HİÇ DOSYA YAZILMADI" ARTIK BAŞARI DEĞİL, HATADIR ───────────────────────
        // Sayaç zaten dönüyordu (`skipped`) ama hiçbir EŞİK yoktu: her girdi atlansa bile
        // `ok=true` gidiyordu. Yazılacak durumdaki girdi VARKEN sıfır dosya yazıldıysa ortada
        // izin, disk, path-jail ya da symlink-docroot kaynaklı gerçek bir arıza vardır —
        // ve bunu "başarılı" diye raporlamak, ürünün en pahalı hatasıdır (kullanıcı
        // kurtarıldığını sanır). Silme kapısı (BKP-203) bu durumu zaten yakalıyordu; ana
        // sonuç ise hâlâ yeşildi.
        if ( ( $mode === 'all' || $mode === 'files' ) && self::ya_comp_on( $compSel, 'files' ) ) {
            $cand = (int) ( isset( $res['files']['candidates'] ) ? $res['files']['candidates'] : 0 );
            $extd = (int) ( isset( $res['files']['extracted'] ) ? $res['files']['extracted'] : 0 );
            if ( $cand > 0 && $extd === 0 ) {
                $res['ok'] = false;
                $res['error'] = 'no_files_written';
                $res['detail'] = 'Arşivde ' . $cand . ' dosya vardı ama hiçbiri yazılamadı '
                    . '(yazma izni, disk/kota ya da site kökünün çözümlenememesi). Site ONARILMADI.';
            }
        }

        // 4) Diferansiyel: temelde olup artık SİLİNMİŞ dosyaları kaldır (yalnızca dosya modunda)
        //
        // ── BKP-203 (denetim 2026-08-16): YIKICI ADIMIN FAIL-CLOSED KAPISI YOKTU ────────
        // client_agent silmeyi `ya_restore_deletion_allowed()`'dan geçiriyor: doğrulama
        // modunda, `res['ok']` false iken ya da hiç dosya yazılamamışken SİLMEZ. WP ikizinde
        // koşul yalnız mod + liste boş mu idi. Sonuç: katman açıldı ama izin/disk yüzünden
        // HİÇBİR dosya yazılamadıysa geri yükleme siteyi onarmak yerine YALNIZ SİLME
        // uyguluyordu — yani kurtarma anında EK veri kaybı.
        $delGate = true;
        if ( empty( $res['ok'] ) ) {
            $delGate = 'geri yükleme başarısız — silme atlandı';
        } elseif ( (int) ( isset( $res['files']['extracted'] ) ? $res['files']['extracted'] : 0 ) <= 0 ) {
            $delGate = 'hiç dosya yazılmadı (arşiv açılamadı/boş) — silme atlandı';
        }

        if ( ( $mode === 'all' || $mode === 'files' ) && self::ya_comp_on( $compSel, 'files' ) && count( $deleted ) > 0 ) {
            if ( $delGate !== true ) {
                $res['deleted'] = 0;
                $res['deleted_skipped_reason'] = $delGate;
            } else {
                self::ya_apply_deletions( $deleted, $root, $restoreConfig, $excludePaths, $res );   // QA-3816: davranış arsiv-harness'te
            }
        }

        // WP-403 (denetim 2026-09-02): DB'ye dokunan yedi çağrı yerinden YALNIZ bu ikisi kapısızdı;
        // koşul artık altı kardeşiyle AYNI. `mode='all'` + `components{db:false}` VARSAYILAN akıştır
        // ve orada önekli TÜM tablolarda metin/blob sütunu yeniden yazılıyordu (geri alma YOK).
        // (`$__dbAcik` artık döngüden ÖNCE hesaplanıyor — RST-511'in tek çıkışı da onu kullanır.)
        global $wpdb;
        if ( $__dbAcik ) {
            $old_siteurl = rtrim( (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'" ), '/' );
            if ( $old_siteurl !== $new_siteurl && ! empty( $old_siteurl ) && ! empty( $new_siteurl ) ) {
                // WP-856: SONUC ARTIK OKUNUYOR. Fonksiyon eskiden hicbir sey dondurmuyordu;
                // "kac satir degisti?" sorusunun cevabi hicbir yerde yoktu ve "0 satir degisti"
                // ile "her sey degisti" AYNI gorunuyordu. Uretilip okunmayan olcum, bu depoda
                // dort kez yasanmis bir siniftir (BKP-510 · AGT-201 · REG-852 · RST-858) —
                // ayni hatayi bir bes altinci kez uretmiyoruz: cagiran, uretimle AYNI commit'te.
                $__sr = self::ya_search_replace_db( $old_siteurl, $new_siteurl );
                if ( is_array( $__sr ) ) { $res['url_rewrite'] = Yedekalma_Geri_Yukleme_Yardimci::rapor( $__sr, $old_siteurl, $new_siteurl ); }
            }
            // LOGIC-2240: siteurl/home ara/değiştir sonucuna BIRAKILMAZ — geri yükleme öncesi adres açıkça yazılır.
            $res['site_url_written'] = Yedekalma_Geri_Yukleme_Yardimci::site_adresini_yaz( $new_siteurl, $new_home );
            // WP-002: dönüş ARTIK OKUNUYOR — geri yazılamayan option yanıta konur
            // ("üretilip okunmayan ölçüm" bu depoda dört kez yaşanmış bir sınıftır).
            $__gy = Yedekalma_Rest_Guard::korunan_optionlari_geri_yaz( $preserved_options );
            if ( is_array( $__gy ) && ! empty( $__gy['basarisiz'] ) ) {
                $res['preserve_failed'] = array_values( (array) $__gy['basarisiz'] );
            }
            // WP-513: yalnız BU eklentinin `auto_update_plugins`/`active_plugins` girişi geri eklenir.
            // (Sonuç yanıta KONMAZ: panelde okuyucusu yok — "üretilip okunmayan ölçüm" sınıfı.)
            Yedekalma_Rest_Guard::eklenti_kaydi_geri_yaz( $__eklentiKaydi );
        }

        // WP-406 ikinci katman: yedek klasörünün deny-all dosyaları YERİNDE Mİ? (Yalnız EKSİK
        // olanı yazar — `! file_exists()` — yani mevcut dosyaya DOKUNMAZ.)
        foreach ( (array) self::ya_local_backup_roots() as $__bk ) { if ( function_exists( 'yedekalma_harden_backup_dir' ) ) { yedekalma_harden_backup_dir( $__bk ); } }
        if ( function_exists( 'wp_cache_flush' ) ) wp_cache_flush();
        return new WP_REST_Response( $res, 200 );
    }

    /**
     * Diferansiyel silme döngüsü (QA-3816: `ep_direct_restore`dan ayrıldı — arsiv-harness GERÇEK döngüyü koşturur).
     * `deleted` manifestin `p` alanıdır, DAİMA köke göreli: HİÇBİR önek SOYULMAZ (RST-3350 — soyma kökünde `files/`
     * dizini olan sitede `files/index.php` yerine KÖKTEKİ `index.php`'yi siliyordu). `$rel` normalleştirmeden sonra
     * YENİDEN ATANMAZ (check-twin-parity yasak kalıbı). Kurallar yazma döngüsüyle hizalı (WP-604 `..`, AGENT-003 önekleri,
     * RST-4001 `__ek_dizin__/`, BKP-210 kendi dizini, BKP-202 hariç, FIX-915 korunan yol, D4 symlink, WP-913 kök kümesi).
     */
    private static function ya_apply_deletions( $deleted, $root, $restoreConfig, $excludePaths, &$res ) {
        $del = 0; $delExcluded = 0;
        $__selfRelDel = Yedekalma_Db_Extra::self_rel( $root );
        foreach ( $deleted as $rel ) {
            $rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
            if ( $rel === '' || preg_match( '#(^|/)\.\.(/|$)#', $rel ) ) continue;   // WP-604: ayraç sınırlı (yazmayla AYNI)
            if ( in_array( strtolower( $rel ), array( 'database_backup.sql', 'database_backup.sql.gz' ), true ) ) continue;
            if ( in_array( strtolower( $rel ), array( '.yedekalma-incremental.json', '.yedekalma-backup.json' ), true ) ) continue;
            if ( stripos( $rel, 'veritabani/' ) === 0 || stripos( $rel, 'eposta/' ) === 0 ) continue;
            if ( stripos( $rel, '__ek_dizin__/' ) === 0 ) continue;   // modülün kök DIŞI klasörü — siteden hiçbir şey SİLİNMEZ
            if ( $__selfRelDel !== '' && stripos( $rel, $__selfRelDel ) === 0 ) { continue; }
            // BKP-202: kullanıcının "dokunma" dediği yol silinmez (yalnız yazmada uygulanıyordu).
            if ( self::ya_rest_path_excluded( $rel, $excludePaths ) ) { $delExcluded++; continue; }
            // FIX-915 + WP-405/406: korunan yol (config üçlüsü, yedek klasörü, anahtar dizini) SİLİNMEZ —
            // yazmayı engelleyip silmeyi engellememek korumayı yanıltıcı kılar. Karar yazma döngüsüyle TEK kaynakta.
            if ( Yedekalma_Rest_Guard::korunan_yol_mu( $rel, $root, $restoreConfig ) ) {
                $res['files']['config_protected'] = ( isset( $res['files']['config_protected'] ) ? $res['files']['config_protected'] : 0 ) + 1;
                if ( ! isset( $res['files']['config_protected_list'] ) ) { $res['files']['config_protected_list'] = array(); }   // RST-256 (b)
                if ( count( $res['files']['config_protected_list'] ) < 50 ) { $res['files']['config_protected_list'][] = $rel; }
                continue;
            }
            $path = $root . '/' . $rel;
            if ( is_link( $path ) ) continue; // D4: symlink'i takip edip kök dışını silme
            if ( is_file( $path ) ) {
                $rp = realpath( $path );
                // WP-913: yazma hapsiyle AYNI kök kümesi (ayrışırsa yazılabilen ama silinemeyen alan doğar).
                if ( $rp !== false && self::ya_under_restore_roots( $rp, $root ) ) { @unlink( $path ); $del++; }
            }
        }
        $res['deleted'] = $del;
        if ( $delExcluded > 0 ) { $res['deleted_excluded'] = $delExcluded; }
    }

    private static function ya_apply_zip( $tmp, $mode, $root, &$res, $excludePaths = array(), $compSel = null, $restoreConfig = false, $dbNames = array(), $dbMap = array(), $dbScope = '', &$zincirOnek = null ) {
        // Artifact gzip mi (parçalı DB yedeği database_backup.sql.gz)? İlk 2 bayt 1f 8b.
        $fh = @fopen( $tmp, 'rb' );
        $magic = $fh ? fread( $fh, 2 ) : '';
        if ( $fh ) { fclose( $fh ); }
        // RST-1620: DÜZ `.sql` artefaktı da YALNIZ DB'dir (uzantı: Arsiv_Yardimci::katman_uzantisi).
        $__duzSql = strtolower( substr( (string) $tmp, -4 ) ) === '.sql';
        if ( $__duzSql || ( strlen( $magic ) === 2 && ord( $magic[0] ) === 0x1f && ord( $magic[1] ) === 0x8b ) ) {
            if ( ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' ) ) {
                // RST-201: bu dal erken `return` ediyor; koruma İKİ dalda da olmalı.
                if ( ! Yedekalma_Rest_Guard::db_secildi_mi( $dbNames, $dbMap, $dbScope ) ) {
                    $res['db'] = Yedekalma_Rest_Guard::db_secim_disi();
                } else {
                    // RST-510: `.sql.gz` artefaktı daima ADSIZ dökümdür — eşleme varsa DOKUNMADAN reddet.
                    $__rst510 = Yedekalma_Rest_Guard::adsiz_dokum_esleme_hatasi( $dbMap );
                    if ( $__rst510 !== '' ) { throw new \Exception( $__rst510 ); }
                    $res['db'] = self::ya_import_sqlgz( $tmp );
                    if ( empty( $res['db']['ok'] ) ) { $res['ok'] = false; throw new \Exception( 'db_import_failed' ); }   // RST-1881: sonraki katmanlar uygulanmaz (eskiden return)
                }
            }
            return; // .sql.gz / .sql yalnızca DB içerir
        }

        $zip = new ZipArchive();
        if ( $zip->open( $tmp ) !== true ) throw new \Exception( 'zip açılamadı' );

        // SEC-907: açma ÖNCESİ zip-bomb tavanı (yalnız metadata okur — `statIndex`).
        // Modül ikizi bunu DENETİM P2-35'ten beri yapıyordu; eklentide hiç yoktu.
        $__bomba = Yedekalma_Rest_Guard::zip_bomb_hatasi( $zip );
        if ( $__bomba !== '' ) { $zip->close(); throw new \Exception( $__bomba ); }

        // RST-002 (denetim 2026-10-12): hedef tekilliği DB dalından ÖNCE — çakışmada kök döküm de
        // ek DB'ler de UYGULANMAZ (modül `ya_db_cakisma_reddi` ikizi; gerekçe Db_Extra::cakisma_hatasi).
        if ( ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' ) ) {
            $__kok = Yedekalma_Rest_Guard::db_secildi_mi( $dbNames, $dbMap, $dbScope )
                && ( $zip->locateName( 'database_backup.sql.gz' ) !== false || $zip->locateName( 'database_backup.sql' ) !== false );
            $__cak = Yedekalma_Db_Extra::cakisma_hatasi( $zip, $dbNames, $dbMap, $dbScope, $__kok );
            if ( $__cak !== '' ) { $zip->close(); throw new \Exception( $__cak ); }
        }

        // BKP-201: `components{db}` kapalıysa veritabanına DOKUNMA — kullanıcı açıkça
        // hariç tuttu. (Eskiden mod 'all' olduğu için döküm yine uygulanıyordu.)
        // RST-201: `components{db}` AÇIK olsa bile, kullanıcı BU veritabanını seçmediyse
        // yine dokunulmaz — "geri yüklensin mi?" ile "HANGİSİ?" ayrı iki sorudur.
        if ( ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' )
             && ! Yedekalma_Rest_Guard::db_secildi_mi( $dbNames, $dbMap, $dbScope ) ) {
            $res['db'] = Yedekalma_Rest_Guard::db_secim_disi();
        } elseif ( ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' ) ) {
            // ══ RST-510 (denetim 2026-09-29): ADSIZ KÖK DÖKÜM + "BAŞKA DB'YE YAZ" = AÇIK RET ══
            // Kök döküm daima `DB_NAME`e yazılır; `db_map[DB_NAME] → başka` sessizce yok sayılıp
            // CANLI DB eziliyordu. Ret, veritabanına ve bu katmanın dosyalarına DOKUNMADAN atılır
            // (DB dalı dosya döngüsünden ÖNCE koşar). Gerekçe: Guard::adsiz_dokum_esleme_hatasi().
            if ( $zip->locateName( 'database_backup.sql.gz' ) !== false || $zip->locateName( 'database_backup.sql' ) !== false ) {
                $__rst510 = Yedekalma_Rest_Guard::adsiz_dokum_esleme_hatasi( $dbMap );
                if ( $__rst510 !== '' ) { $zip->close(); throw new \Exception( $__rst510 ); }
            }
            // Parçalı: database_backup.sql.gz; yerel tek tık: DÜZ database_backup.sql. RST-1621: İKİSİ DE
            // diske akıtılıp `ya_import_sqlgz()`e gider (gerekçe orada; yan dosya adı bilerek ortak).
            $__dbGirdi = $zip->locateName( 'database_backup.sql.gz' ) !== false ? 'database_backup.sql.gz' : 'database_backup.sql';
            $__st = $zip->statName( $__dbGirdi );   // eski düz dal ≤10 baytlık girdiyi atlıyordu — aynı eşik
            $gzs = ( is_array( $__st ) && ( $__dbGirdi === 'database_backup.sql.gz' || (int) $__st['size'] > 10 ) ) ? $zip->getStream( $__dbGirdi ) : false;
            if ( $gzs ) {
                $tmpGz = $tmp . '.dbsql.gz';
                // ── WP-509 (denetim 2026-08-18): TAM VERİTABANI DÖKÜMÜ ARTIK SIZMIYOR ────────
                // `$tmpGz` yalnız NORMAL akışta siliniyordu. `ya_import_sqlgz()` bir `Throwable`
                // atarsa (`MYSQLI_REPORT_STRICT` altında `$m->query()`) ya da PHP fatal/timeout
                // olursa döküm uploads ağacında KALIYORDU — ve nginx `.htaccess` okumadığı için
                // orada tek koruma klasör adının rastgeleliğidir.
                // İki katman: `finally` (istisna) + shutdown reaper (fatal/timeout).
                self::ya_reap_on_shutdown( $tmpGz );
                $o = @fopen( $tmpGz, 'wb' );
                if ( $o ) { stream_copy_to_stream( $gzs, $o ); fclose( $o ); }
                fclose( $gzs );
                try {
                    $res['db'] = self::ya_import_sqlgz( $tmpGz );
                } finally {
                    @unlink( $tmpGz );
                }
                if ( empty( $res['db']['ok'] ) ) { $res['ok'] = false; $zip->close(); throw new \Exception( 'db_import_failed' ); }   // RST-1621: dosyalara geçilmez (Arsiv_Yardimci::db_import_hatasi)
            }
        }

        // RST-302 (denetim 2026-09-02): arşivdeki EK veritabanları (`veritabani/<ad>.sql[.gz]`).
        // Girdiler arşive GİRİYOR ama geri yüklemede HİÇ uygulanmıyordu: DB dalı yalnız kökteki
        // `database_backup.sql[.gz]` adlarını tanıyor, dosya döngüsü ise `veritabani/` önekini
        // koşulsuz atlıyor (AGENT-003) → `ok=true`. Seçim artık AD BAŞINA sorulur.
        if ( ( $mode === 'all' || $mode === 'db' ) && self::ya_comp_on( $compSel, 'db' ) ) {
            if ( ! Yedekalma_Db_Extra::ek_dbleri_uygula( $zip, $tmp, $dbNames, $dbMap, $res, $dbScope ) ) { $zip->close(); throw new \Exception( 'db_import_failed' ); }   // RST-1881: dosyalara geçilmez
        }

        // BKP-201: `components{files}` kapalıysa dosya yazma yok.
        if ( ( $mode === 'all' && self::ya_comp_on( $compSel, 'files' ) ) || $mode === 'files' ) {
            // BKP-210: ÇALIŞAN EKLENTİNİN KENDİ DİZİNİNİ ÜZERİNE YAZMA.
            // client_agent geri yükleme sırasında kendi klasörünü atlıyor (restore.php: kendi klasorunu eleyen aday suzgeci);
            // WP'de karşılığı yoktu. Arşivdeki `wp-content/plugins/yedekalma/*` şu anda
            // ÇALIŞAN eklentinin üzerine yazılıyordu — aynı isteğin ilerleyen adımlarında
            // `require` edilecek sınıflar dahil. En iyi ihtimalle geri yükleme yarıda kalır,
            // en kötüsünde fatal. (Veritabanı tarafı `preserved_options` ile zaten korunuyor;
            // dosya tarafı korunmuyordu.)
            // WP-501: açık onayla yapılandırma geri yükleniyorsa, AUTH_KEY değişimini ÖNCEDEN ölç
            // (dosya yazılmadan önce arşivden okunur; sonrasında diskteki sürüm yenisi olurdu).
            if ( $restoreConfig && self::ya_archive_authkey_differs( $zip ) ) {
                $res['authkey_changed'] = true;
            }

            $selfRel = Yedekalma_Db_Extra::self_rel( $root );   // RST-203: hesap TEK kaynaktan
            $__onek  = Yedekalma_Geri_Yukleme_Yardimci::katman_onek( $zip, Yedekalma_Arsiv_Yardimci::onek_duzeni( $zip ), $zincirOnek );   // RST-3350 + WP-3804

            for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                $name = $zip->getNameIndex( $i );
                $rel  = ltrim( str_replace( '\\', '/', (string) $name ), '/' );
                // ══ WP-604 (denetim 2026-08-29): `..` ELEMESİ AYRAÇ SINIRLI + SAYILIR ═══════
                // Eski koşul `strpos($rel,'..') !== false` idi — yol AYRACINA BAKMIYORDU.
                // `foto..jpg`, `jquery..min.js`, `v1..2/style.css` gibi TAMAMEN MEŞRU adlar
                // takılıyordu. Bu adlar YEDEK tarafında elenmiyor (yedekleyicide böyle bir
                // kural yok) → dosya arşive GİRİYOR, geri yüklemede ÇIKMIYOR. Üstelik girdi
                // `candidates/extracted/skipped/failed` sayaçlarının HİÇBİRİNE yazılmadan
                // `continue` ediyordu, yani WP-513'ün `candidates>0 && extracted==0` kapısı
                // da bunu göremiyordu: sessiz, ölçülemeyen dosya kaybı.
                // Doğru kural depoda ZATEN vardı — karantina geri yüklemesi (WP-925,
                // `admin/class-admin.php:5049`) ayraç sınırlı deseni kullanıyor. Buraya
                // `strpos` geri konursa hem yanlış eleme hem de ölçülemezlik geri gelir.
                // Güvenlik AYNI: gerçek `../` traversal'ı desen yakalar; ayrıca aşağıdaki
                // `realpath` + kök hapsi ikinci katman olarak duruyor.
                if ( $rel === '' || substr( $rel, -1 ) === '/' ) continue;
                // ══ SEC-720 (denetim 2026-09-03): NUL BAYTI REDDİ — MODÜL İKİZİNDEN ═══════
                // `client_agent/restore.php::ya_rel_traversal()` NUL baytını eliyor; WP
                // ikizinde YOKTU. PHP 8'de NUL içeren yol `is_link()`/`fopen()`e ulaşınca
                // YAKALANMAMIŞ `ValueError` fırlatır → geri yükleme O NOKTADA durur, site
                // kısmen yazılmış kalır (kullanılabilirlik). Reddedilen girdi SAYILIR —
                // sessiz eleme bu depoda ölçülemez dosya kaybı olarak kayıtlıdır.
                if ( strpos( $rel, chr( 0 ) ) !== false || preg_match( '#(^|/)\.\.(/|$)#', $rel ) ) {
                    $res['files']['rejected_path'] = ( isset( $res['files']['rejected_path'] ) ? $res['files']['rejected_path'] : 0 ) + 1;
                    continue;
                }
                if ( in_array( strtolower( $rel ), array( 'database_backup.sql', 'database_backup.sql.gz', '.yedekalma-incremental.json' ), true ) ) continue;
                if ( stripos( $rel, 'eposta/' ) === 0 ) continue; // e-posta .eml DOSYA olarak yazılmaz → IMAP restore (Yedekalma_Rest_Mail) ile uygulanır

                // ── AGENT-003 (denetim 2026-08-15): AGENT ARŞİV ŞEMASI TANINMIYORDU ──────────
                // client_agent üç önek kullanır: `dosya/`, `veritabani/`, `eposta/`
                // (run.php:3240-3242). Agent'ın kendi geri yüklemesi üçünü de doğru ele alıyor
                // (restore.php:1725-1727). WP dalı ise yalnız `eposta/` ve düz
                // `database_backup.sql` adlarını eliyordu; `veritabani/` önekini ELEMİYOR,
                // `dosya/` önekini SOYMUYORDU. Agent biçiminde bir arşiv bu yola girerse:
                //   1) `veritabani/<ad>.sql` sıradan dosya olarak <ABSPATH>/veritabani/ altına
                //      yazılır → TAM VERİTABANI DÖKÜMÜ siteden İNDİRİLEBİLİR hale gelir,
                //   2) site dosyaları gerçek yerlerine değil <ABSPATH>/dosya/... altına açılır →
                //      geri yükleme "başarılı" raporlanır ama site ONARILMAZ ve sitenin tam bir
                //      kopyası web'den erişilebilir bir klasörde kalır.
                // Savunma ucuz, sonuç ağır: üç önek de burada ele alınıyor.
                if ( stripos( $rel, 'veritabani/' ) === 0 ) continue;   // DB dökümü dosya olarak YAZILMAZ
                // ══ RST-856 (denetim 2026-09-04): AGT-702 YALNIZ MODULE UYGULANMISTI ═══════
                // AGT-702 eski arsiv duzenini (`files/` · `dosyalar/` onekleri + duz
                // `database.sql`) modulun UC dalinda tanitti; WP ikizi atlandi (burada yalniz
                // `dosya/` soyuluyordu). Eski duzende bir arsiv bu yola girerse AGENT-003'un
                // IKI zarari aynen doner: (1) `database.sql` siradan dosya sayilip <ABSPATH>
                // altina duz metin yazilir -> TAM VERITABANI DOKUMU web'den INDIRILEBILIR olur,
                // (2) site dosyalari <ABSPATH>/files/... altina acilir -> "basarili" raporlanir
                // ama SITE ONARILMAZ.
                // ⚠ BUGUN MARUZIYET YOK, LATENT: 127 manifest olculdu, eski duzen 1 arsivde ve
                //   o da `custom` kanalinda (WP baglantili 0). Ama ice aktarma ucu eski duzeni
                //   KABUL ediyor — musterinin elindeki eski bir arsiv HER AN bu yola girebilir.
                // ⚠ LISTE MODUL IKIZIYLE BIREBIR (`client_agent/restore.php`); ayrisirlarsa ayni
                //   arsiv iki kanalda FARKLI sonuc verir.
                if ( in_array( $rel, array(
                        'database_backup.sql', 'database_backup.sql.gz',
                        'database.sql', 'database.sql.gz',
                        '.yedekalma-incremental.json', '.yedekalma-backup.json',
                     ), true ) ) { continue; }
                // RST-3350 (denetim 2026-10-28): önek YALNIZ arşiv o düzendeyse soyulur ($__onek döngüden
                // önce bir kez tespit edildi); öneksiz arşivde `files/x` sitenin `files/x`'idir.
                if ( $__onek !== '' && strpos( $rel, $__onek ) === 0 ) { $rel = (string) substr( $rel, strlen( $__onek ) ); }
                if ( $rel === '' || Yedekalma_Arsiv_Yardimci::ek_dizin_reddet( $res, $rel ) ) continue;   // RST-4001 (1): web köküne AÇMA

                // ── AGENT-002: kullanıcının "geri yükleme" dediği yollar ────────────────────
                if ( self::ya_rest_path_excluded( $rel, $excludePaths ) ) {
                    $res['files']['excluded'] = ( isset( $res['files']['excluded'] ) ? $res['files']['excluded'] : 0 ) + 1;
                    continue;
                }

                // ── WP-501 (denetim 2026-08-18): KOŞULSUZ KORUNAN YAPILANDIRMA DOSYALARI ────
                // AGENT-002 düzeltmesi geri yükleme korumasını YALNIZ çağıranın gönderdiği
                // `exclude_paths`'e bağlamıştı. Eklentinin KENDİ wp-admin geri yüklemesi o alanı
                // HİÇ göndermiyor (`class-admin.php` bileti yalnız mode/checksum/layers taşır)
                // → `wp-config.php` ve `.htaccess` her yerel geri yüklemede eziliyordu.
                // Yedekten bu yana DB kimliği/host/`.htaccess` değiştiyse (taşıma, kota artışı,
                // hosting parola rotasyonu) geri yükleme siteyi ESKİ yapılandırmaya döndürür →
                // "Error establishing a database connection". Kurtarma işlemi siteyi ONARMAK
                // yerine DÜŞÜRÜR — bu deponun 2. en pahalı hata sınıfı.
                // Modülde emniyet ağı var (`client_agent/restore.php` → ya_restore_rewrite_db_file);
                // eklentide karşılığı yok, bu yüzden burada KOŞULSUZ atlıyoruz.
                // Kullanıcı bunları bilerek geri yüklemek isterse `exclude_paths` DEĞİL, ayrı bir
                // açık onay gerekir — 1.57.7'de eklendi: geri yükleme modalindeki onay kutusu
                // `restore_config` alanını gönderir ve korumayı YALNIZ o çalıştırma için gevşetir.
                // Alan gelmezse (varsayılan) davranış değişmez: KORU.
                $relLower = strtolower( $rel );
                if ( Yedekalma_Rest_Guard::korunan_yol_mu( $rel, $root, $restoreConfig ) ) {   // WP-405/406
                    $res['files']['config_protected'] = ( isset( $res['files']['config_protected'] ) ? $res['files']['config_protected'] : 0 ) + 1;
                    // RST-256 (b): SAYAÇ HANGİ DOSYA OLDUĞUNU SÖYLEMİYORDU. "40 dosya korundu"
                    // ile "40 dosya sessizce yazılmadı" panelde AYNI görünür; hangi 40 olduğu
                    // görünmezse yanlış pozitif (kaynak kod sanılan ad) hiç fark edilmez.
                    // İlk 50 ile sınırlı — yanıt boyutu sınırsız büyümesin.
                    if ( ! isset( $res['files']['config_protected_list'] ) ) { $res['files']['config_protected_list'] = array(); }
                    if ( count( $res['files']['config_protected_list'] ) < 50 ) { $res['files']['config_protected_list'][] = $rel; }
                    continue;
                }
                // RST-256: `korunan_yol_mu()` artık HEDEFTE DOSYA YOKKEN de `false` döner —
                // yani buraya düşmek "açık onay var" demek DEĞİL. Sayaç ("yapılandırmanız da
                // değişti") yalnız GERÇEKTEN bir canlı dosyanın üzerine yazıldığında anlamlı.
                // WP-275: karşılaştırma artık TABAN AD (koruma da her derinlikte).
                if ( $restoreConfig
                     && in_array( strtolower( basename( $relLower ) ), array( 'wp-config.php', '.htaccess', '.user.ini' ), true )
                     && @file_exists( $root . '/' . $rel ) ) {
                    // AÇIK ONAY VAR — dosya yazılacak. Sayacı AYRI tutuyoruz: sonuç ekranı ve
                    // panel kütüğü "sitenin yapılandırması da değişti" diyebilsin (bu, veritabanı
                    // kimliğini geçmişe döndüren tek işlemdir; sessiz kalması kabul edilemez).
                    $res['files']['config_restored'] = ( isset( $res['files']['config_restored'] ) ? $res['files']['config_restored'] : 0 ) + 1;
                }

                // BKP-210: çalışan eklentinin kendi dosyaları — üzerine YAZMA.
                if ( $selfRel !== '' && stripos( $rel, $selfRel ) === 0 ) {
                    $res['files']['self_skipped'] = ( isset( $res['files']['self_skipped'] ) ? $res['files']['self_skipped'] : 0 ) + 1;
                    continue;
                }

                // ── WP-513: YAZILMASI GEREKEN girdi sayacı ──────────────────────────────
                // `skipped` çok anlamlı (symlink, jail, akış açılamadı) ve meşru atlamalar
                // (hariç tutma, wp-config koruması, kendi eklenti klasörü) AYRI sayaçlara
                // düşüyor. "Hiç dosya yazılmadı bu bir HATA mı?" sorusunu yanıtlayabilmek
                // için, tüm elemelerden geçip GERÇEKTEN yazılacak duruma gelen girdileri
                // ayrıca sayıyoruz. candidates>0 && extracted==0 → geri yükleme BAŞARISIZ.
                if ( ! isset( $res['files']['candidates'] ) ) { $res['files']['candidates'] = 0; }
                $res['files']['candidates']++;

                $dest    = $root . '/' . $rel;
                if ( is_link( $dest ) ) { $res['files']['skipped']++; continue; } // D4: symlink üzerine yazma (kök dışı taşma)
                $destDir = dirname( $dest );
                if ( ! is_dir( $destDir ) && ( $__ata = Yedekalma_Arsiv_Yardimci::mevcut_ata( $destDir ) ) !== false && self::ya_under_restore_roots( $__ata, $root ) ) wp_mkdir_p( $destDir );   // RST-4007: mkdir'den ÖNCE hapis
                $rdir = realpath( $destDir );
                // D4: ayraç sınırı korunur (/site vs /site-evil) — artık kanonik ya_under_dir().
                // WP-913: tek kök YETMİYOR; `wp-content/uploads` gibi ALT DİZİN sembolik bağı
                // olan hostlarda realpath kökün dışına düşüp uploads'ın tamamını `skipped`
                // yapıyordu (gerekçe ya_restore_roots docblock'unda).
                if ( $rdir === false || ! self::ya_under_restore_roots( $rdir, $root ) ) { $res['files']['skipped']++; continue; }
                $stream = $zip->getStream( $name );
                if ( $stream ) {
                    // AGT-709 İKİZİ (denetim 2026-09-03): ARTIK YERİNDE YAZILMIYOR.
                    // `fopen($dest,'w')` müşterinin MEVCUT dosyasını arşivden tek bayt
                    // okunmadan sıfırlıyordu; kesik kopyada `@unlink($dest)` ile dosya
                    // TAMAMEN gidiyordu. Geri yüklemenin işi siteyi ONARMAKTIR.
                    // Geçici dosyaya yaz → TAM ise `rename()` (aynı dosya sisteminde
                    // atomik). Hata hâlinde müşterinin dosyasına HİÇ DOKUNULMAZ.
                    $__eskiMod = @is_file( $dest ) ? ( @fileperms( $dest ) & 0777 ) : null;
                    $__tmpDest = $rdir . '/.ya_rst_' . bin2hex( random_bytes( 6 ) ) . '.part';
                    $out = @fopen( $__tmpDest, 'wb' );
                    if ( $out ) {
                        // ── BKP-206 (denetim 2026-08-16): KOPYA SONUCU KONTROL EDİLMİYORDU ──
                        // `stream_copy_to_stream` dönüşü atılıyor, dosya `extracted` sayılıyordu.
                        // Disk dolduğunda/kota aşıldığında sitede KESİK bir PHP ya da medya
                        // dosyası kalıyor ve geri yükleme "başarılı" raporlanıyordu — yani
                        // kurtarma işlemi siteyi onarmak yerine bozuyordu. client_agent her
                        // yazma dönüşünü denetleyip hatada dosyayı siliyor ve `failed++` yapıyor
                        // (restore.php:1748-1757).
                        $expected = $zip->statIndex( $i );
                        $expected = ( is_array( $expected ) && isset( $expected['size'] ) ) ? (int) $expected['size'] : -1;
                        $written  = stream_copy_to_stream( $stream, $out );
                        fclose( $out );
                        $__basarisiz = ( $written === false || ( $expected >= 0 && (int) $written !== $expected ) );
                        if ( ! $__basarisiz ) {
                            if ( $__eskiMod !== null ) { @chmod( $__tmpDest, $__eskiMod ); }
                            // Yerine koyma DÜŞERSE müşterinin dosyası HÂLÂ ESKİ VE ÇALIŞIR —
                            // "extracted" demek yalan olurdu (fail-closed).
                            $__basarisiz = ! @rename( $__tmpDest, $dest );
                        }
                        if ( $__basarisiz ) {
                            // AGT-709: yalnız GEÇİCİ dosya silinir; hedefe dokunulmadı.
                            @unlink( $__tmpDest );
                            $res['files']['failed'] = ( isset( $res['files']['failed'] ) ? $res['files']['failed'] : 0 ) + 1;
                            if ( ! isset( $res['files']['failed_list'] ) ) { $res['files']['failed_list'] = []; }
                            if ( count( $res['files']['failed_list'] ) < 50 ) { $res['files']['failed_list'][] = $rel; }
                            $res['partial'] = true;
                            $res['partial_reason'] = 'yazma hatası (disk dolu ya da kota aşıldı olabilir)';
                        } else {
                            $res['files']['extracted']++;
                        }
                    } else { $res['files']['skipped']++; }
                    fclose( $stream );
                } else { $res['files']['skipped']++; }
            }
        }

        $zip->close();
    }

    private static function ya_search_replace_db( $old_url, $new_url ) {
        global $wpdb;
        $old_url = rtrim( $old_url, '/' );
        $new_url = rtrim( $new_url, '/' );
        if ( $old_url === $new_url || empty( $old_url ) || empty( $new_url ) ) {
            return [ 'degisen' => 0, 'uyarilar' => [] ];   // WP-856: sozlesme TEK bicim
        }

        // LOGIC-2240 (denetim 2026-10-22): bu dizi eskiden SIRALI `str_replace` ile uygulanıyordu →
        // `example.com`→`www.example.com` siteurl'ü `www.www.` yapıyordu. Artık TEK GEÇİŞ + host
        // sınırı: `Yedekalma_Geri_Yukleme_Yardimci::degistir()` (serileştirilmiş dal da oraya iner).
        $search = [ $old_url ];
        $replace = [ $new_url ];

        $old_host = wp_parse_url( $old_url, PHP_URL_HOST );
        $new_host = wp_parse_url( $new_url, PHP_URL_HOST );
        if ( $old_host && $new_host && $old_host !== $new_host ) {
            $search[] = $old_host;
            $replace[] = $new_host;
        }

        // ── WP-901 (denetim 2026-08-31): `SHOW TABLES` VIEW'LARI DA DÖNDÜRÜR ─────────────
        // Bu döngü her ada `UPDATE` atar. VIEW'a yazmak ya HATA verir (çok tablolu view) ya
        // da DAHA KÖTÜSÜ tek tablolu view'da TABAN TABLOYA GEÇER → aynı satırlar İKİ KEZ
        // arama-değiştirmeden geçer (taban tablo zaten listede) ve dar bir arama ikinci
        // turda yeniden eşleşirse veri sessizce bozulur; geri alma yoktur.
        // Ayrım ZATEN VARDI (`ya_split_tables_views()`, CORE-603) ama bu yol ona
        // BAĞLANMAMIŞTI — "tekil düzeltme, sınıfsal hata" deseni.
        $ayrim   = self::ya_split_tables_views();
        $onek    = (string) $wpdb->prefix;
        $tables  = [];
        $toplamDegisen = 0;      // WP-856: kac satir gercekten degisti
        $uyarilar      = [];     // WP-856: yakinsamayan tablolar
        foreach ( (array) $ayrim['tables'] as $__t ) {
            if ( $onek === '' || strpos( (string) $__t, $onek ) === 0 ) { $tables[] = $__t; }
        }
        if ( ! $tables ) {
            return [ 'degisen' => 0, 'uyarilar' => [] ];   // WP-856
        }

        foreach ( $tables as $table ) {
            $columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
            if ( ! is_array( $columns ) ) {
                continue;
            }

            $pks = [];
            foreach ( $columns as $col ) {
                if ( $col['Key'] === 'PRI' ) {
                    $pks[] = $col['Field'];
                }
            }
            // WP-914 (denetim 2026-08-28): SAHTE BIRINCIL ANAHTAR ARTIK URETILMIYOR.
            // Eski kod PK'siz tabloda `$pks[] = $columns[0]['Field']` diyip ILK SUTUNU
            // anahtar sayiyordu. Iki ayri ariza dogurmustu:
            //   1) WHERE tekil DEGIL → `$wpdb->update()` o ilk-sutun degerini paylasan TUM
            //      satirlara yaziyordu (uc satirin ucune de birinin metni).
            //   2) O sutun NULL ise `$wpdb->update()` `WHERE col = NULL` uretir; SQL'de
            //      `= NULL` hicbir seyle eslesmez → URL degisimi SESSIZCE atlanir.
            // Ikisi de GERI YUKLEME aninda, ucuncu taraf eklenti tablolarinda kosuyor.
            // Yeni davranis: PK'siz tabloda satir, SECILEN TUM sutunlariyla eslestirilir
            // (NULL'lar `IS NULL` ile). Ayni degerleri tasiyan satirlar zaten AYNI sonucu
            // almalidir — degisimin kaynagi yalniz o sutunlarin kendi icerigidir — yani
            // coklu eslesme burada zararsizdir; tersi (yanlis satiri ezmek) degildi.
            $pkless = empty( $pks );

            $text_cols = [];
            foreach ( $columns as $col ) {
                $type = strtolower( $col['Type'] );
                if ( strpos( $type, 'varchar' ) !== false ||
                     strpos( $type, 'text' ) !== false ||
                     strpos( $type, 'char' ) !== false ||
                     strpos( $type, 'blob' ) !== false ) {
                    $text_cols[] = $col['Field'];
                }
            }

            if ( empty( $text_cols ) ) {
                continue;
            }

            // Parti BAYT bütçesine göre — ÜÇÜNCÜ kopya (geri yükleme ara/değiştir).
            $batch_size = self::ya_db_batch_size( $table, 1000 );
            $select_cols = array_merge( $pks, $text_cols );
            $select_cols = array_unique( $select_cols );
            $select_cols_str = '`' . implode( '`,`', $select_cols ) . '`';

            // ══ WP-856 (denetim 2026-09-04): SIRASIZ `LIMIT offset` + DÖNGÜ İÇİNDE `UPDATE` ══
            // Sorgu `ORDER BY` TAŞIMIYORDU. Sırasız bir sorgunun satır sırası GARANTİ DEĞİLDİR
            // ve bu döngü sayfalama SÜRERKEN `UPDATE` çalıştırıyor: sayfa N'de güncellenip
            // sıralamada öne kayan satırı sayfa N+1 ATLAR ve o satır ESKİ URL'İ TAŞIMAYA DEVAM
            // EDER. Fonksiyon sayaç bile döndürmüyordu → kimse fark etmez. `WP-851` aynı kusuru
            // YEDEKLEME tarafında kapatmıştı; geri yükleme ikizi atlanmıştı.
            // ⚠ `$pks` ZATEN hesaplanıyordu, yalnız `WHERE` için kullanılıyordu.
            // ⚠ PK'Lİ TABLO: `ORDER BY <pk>` kesindir — güncellenen sütunlar PK DEĞİL, satırın
            //   sıradaki yeri değişmez. Tek geçiş yeter.
            // ⚠ PK'SİZ TABLO: `ORDER BY` yetmez ve yazmak YANLIŞ GÜVEN verir — sıralanabilecek
            //   tek şey GÜNCELLENEN metin sütunlarıdır, yani anahtarın kendisi değişir. Çözüm
            //   SABİT NOKTA: değişim idempotenttir, hiçbir satır değişmeyene kadar tur tekrarlanır.
            //   Yakınsamazsa SESSİZ KALMAZ.
            $order = $pkless ? '' : self::ya_pk_order_by( $pks );
            $tur       = 0;
            $turTavani = ( $pkless && Yedekalma_Geri_Yukleme_Yardimci::idempotent_mi( $search, $replace ) ) ? 5 : 1;   // LOGIC-2240: a.com→a.com/alt tekrarda uzar
            do {
                $tur++;
                $offset      = 0;
                $turDegisen  = 0;
                do {
                    $rows = $wpdb->get_results(
                        "SELECT {$select_cols_str} FROM `{$table}`{$order} LIMIT {$offset}, {$batch_size}",
                        ARRAY_A
                    );
                    $n = is_array( $rows ) ? count( $rows ) : 0;
                    if ( $n === 0 ) {
                        break;
                    }

                    foreach ( $rows as $row ) {
                        $updates = [];
                        foreach ( $text_cols as $col ) {
                            $val = $row[$col];
                            if ( is_null( $val ) || $val === '' ) {
                                continue;
                            }
                            $has_changed = false;
                            $replaced = self::ya_recursive_replace( $val, $search, $replace, $has_changed );
                            if ( $has_changed ) {
                                $updates[$col] = $replaced;
                            }
                        }

                        if ( ! empty( $updates ) ) {
                            $turDegisen++;
                            if ( $pkless ) {
                                // WP-914: PK yok → satiri DEGERLERIYLE eslestir (NULL guvenli).
                                self::ya_update_row_by_values( $table, $updates, $row );
                            } else {
                                $where = [];
                                foreach ( $pks as $pk ) {
                                    $where[$pk] = $row[$pk];
                                }
                                $wpdb->update( $table, $updates, $where );
                            }
                        }
                    }

                    $offset += $batch_size;
                    // ÜÇÜNCÜ kopya (geri yükleme ara/değiştir) — aynı gerekçe.
                    unset( $rows );
                    $wpdb->flush();
                } while ( $n === $batch_size );

                $toplamDegisen += $turDegisen;
            } while ( $pkless && $turDegisen > 0 && $tur < $turTavani );

            // WP-856: yakınsamadıysa SESSİZ GEÇME — atlanmış satır KALMIŞ olabilir ve o satır
            // ESKİ URL'i taşır. Kullanıcı bunu ancak sitenin bir yerinde eski adres görünce
            // fark ederdi; artık geri yükleme raporunda yazıyor.
            if ( $pkless && $tur >= $turTavani && $turDegisen > 0 ) {
                $uyarilar[] = sprintf(
                    'URL degisimi `%s` tablosunda %d turda YAKINSAMADI (son turda %d satir hala degisti). '
                    . 'Bu tabloda PRIMARY KEY yok; birkac satir eski adresi tasiyor olabilir.',
                    $table, $turTavani, $turDegisen
                );
            }
        }

        // WP-856: fonksiyon eskiden HICBIR SEY dondurmuyordu — "kac satir degisti?" sorusunun
        // cevabi hicbir yerde yoktu, dolayisiyla "0 satir degisti" ile "her sey degisti" ayni
        // gorunuyordu. Cagiran bunu geri yukleme raporuna tasir.
        return [ 'degisen' => $toplamDegisen, 'uyarilar' => $uyarilar ];
    }
}
