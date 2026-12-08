<?php
/**
 * PARÇALI YEDEK ÇALIŞTIRICISI (`ya_chunk_run_plugin`) — paylaşımlı hosting'de zaman dilimli yedek.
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

trait Yedekalma_Rest_Bridge_Chunk {
    public static function ya_chunk_run_plugin( $req ) {
        if ( ! function_exists( 'gzopen' ) ) { throw new \Exception( __( 'Sunucunuzda zlib (gzopen) kapalı — sıkıştırma yapılamıyor.', 'yedekalma' ) ); }
        $body = json_decode( (string) $req->get_body(), true );
        if ( ! is_array( $body ) ) $body = [];

        // Panel bu isteği 170 sn'de kesebilir; ancak parça sunucuda tamamlanıp ilerlemeyi
        // transient'e KAYDEDEBİLMELİ (aksi halde retry aynı ağır adımı baştan çalıştırır →
        // sonsuz döngü). ignore_user_abort → panel koptuktan sonra da devam et; set_time_limit
        // → süre sınırında ölme. (Host disable ettiyse etkisiz; o durumda bayt-tavanlı parçalama
        // devreye girer.)
        ya_ignore_user_abort( true );
        ya_set_time_limit( 0 );
        // Yalnızca mevcut sınır POZİTİF ve 512M'nin ALTINDAysa yükselt (-1/unlimited veya daha
        // yüksek bir değeri ASLA düşürme).
        $curMem = function_exists( 'wp_convert_hr_to_bytes' ) ? (int) wp_convert_hr_to_bytes( (string) @ini_get( 'memory_limit' ) ) : 0;
        if ( $curMem > 0 && $curMem < 512 * 1024 * 1024 ) { @ini_set( 'memory_limit', '512M' ); }

        $token = ( new Yedekalma_Auth() )->get_token();
        $stateKey = 'yedekalma_chk_' . substr( md5( $token ), 0, 20 );

        // ── EŞZAMANLILIK KİLİDİ ──
        // Panel bir parçayı 170 sn'de, hosting ise isteği ~60 sn'de kesebilir; ama biz
        // ignore_user_abort ile çalışmayı SÜRDÜRÜRÜZ. Kilit olmadan panelin bir sonraki
        // denemesi AYNI arşive yazan İKİNCİ bir süreç başlatıyordu — canlıda tam olarak bu
        // yaşandı ve arşiv iki süreç arasında paylaşıldı. Kilidi alamayan istek işi
        // bozmadan "meşgul" der; panel bir sonraki turda yeniden dener.
        // ── KİLİT, DOĞRUDAN YOLLA ORTAKTIR (ayrıydı — canlı olay 17.08.2026) ──
        // Bu kilit 'ya-chunk-<stateKey>' idi; doğrudan yol (ep_direct_backup, zamanlayıcının
        // tetiklediği yol) ise 'ya-wp-run-<site_url>' kullanıyordu. İKİ AYRI KİLİT, yani iki
        // yol birbirini HİÇ GÖRMÜYORDU: panel parçalı bir yedeği sürdürürken zamanlayıcının
        // tetiği aynı sitede İKİNCİ bir tam yedek başlatabiliyordu. Sonuç: aynı anda iki arşiv
        // üretimi, iki kat disk, iki kat CPU — ve zaten istek başına 60 sn'lik pencerede boğulan
        // bir sitede ikisinin de bitememesi.
        // Tek kilit: hangi yol önce aldıysa diğeri "meşgul" der ve ilerlemeyi bozmadan çekilir
        // (parçalı yol 'inprogress', doğrudan yol 409 döner — ikisi de panelde doğru yorumlanır).
        // WP-902: ortak kapi (ya_try_run_lock) — kilit yolu/flock cagrisi burada TEKRARLANMAZ.
        $__kilit = function_exists( 'ya_try_run_lock' ) ? ya_try_run_lock() : null;
        self::$ya_chunk_lock = is_resource( $__kilit ) ? $__kilit : null;
        if ( false === $__kilit ) {
            $stBusy = get_transient( $stateKey );
            // Yüzde panelde "su seviyesi" gibi tutulur (geri gitmez); kaba bir tahmin yeter.
            $busyPct = 10;
            if ( is_array( $stBusy ) && ! empty( $stBusy['total'] ) ) {
                $busyPct = min( 90, 45 + (int) round( 45 * (int) $stBusy['fi'] / (int) $stBusy['total'] ) );
            }
            return [
                'status' => 'inprogress',
                'progress_pct' => $busyPct,
                'log' => 'Önceki parça hâlâ çalışıyor — çakışma önlendi, sıradaki turda devam edilecek.',
            ];
        }

        $st = get_transient( $stateKey );
        // MOTOR DEĞİŞİMİ: 'zs' bayrağı olmayan durum, arşivi ZipArchive ile üreten ESKİ
        // sürümden kalmadır. O arşive akış yazıcıyla girdi eklemek merkezi dizini bozar
        // (eski girdiler kaybolur) → böyle bir durumu BAYAT sayıp sıfırdan başlatıyoruz.
        if ( is_array( $st ) && empty( $st['zs'] ) ) {
            $st['last_activity'] = 0;
        }
        // DEVAM PENCERESİ: bu süre geçtiyse yarım kalan iş BAYAT sayılır → geçici dosyalar
        // silinip yedek SIFIRDAN başlar.
        //
        // 600 sn ÇOK KISAYDI: panelin yeniden deneme gecikmesi üstel (60 → 300 → 900 → 1800 sn),
        // yani 3. denemeden itibaren retry bu pencerenin DIŞINA düşüyordu. Yavaş/kalabalık bir
        // sitede (ör. 71.000 dosya) her deneme on binlerce dosyayı yeniden ekleyip yine kesiliyor,
        // ilerleme her seferinde çöpe gidiyor ve yedek ASLA tamamlanmıyordu.
        // 3600 sn, panelin backoff tavanını (1800 sn) rahatça kapsar; terk edilmiş işin geçici
        // dosyaları yine temizlenir, sadece daha geç.
        $stale_after = (int) apply_filters( 'yedekalma_chunk_stale_seconds', 3600 );
        if ( $stale_after < 600 ) { $stale_after = 600; }
        $isStale = is_array( $st ) && ( ! isset( $st['last_activity'] ) || ( time() - (int)$st['last_activity'] ) > $stale_after );

        try {
            if ( ! is_array( $st ) || $isStale ) {
                // ── ÖNCEKİ KOŞUNUN ARTIKLARI: DURUM KAYBOLSA BİLE SİLİNİR ──
                // Bayat durumda ($isStale) artıkları aşağıda $st üzerinden siliyoruz. Ama
                // transient tamamen KAYBOLURSA (nesne önbelleği temizlenir, wp_options budanır,
                // oturum başka bir yoldan sıfırlanır) elimizde hiçbir yol kalmıyor ve GB'larca
                // arşiv `.tmp` içinde öksüz kalıyordu: canlıda (www.dospathermal.com,
                // 2026-08-17) 9,0 GB + 7,6 GB iki terk edilmiş arşiv aynı anda duruyordu ve
                // müşterinin disk kotasını doldurmak üzereydi. Otomatik süpürücü bunları ancak
                // 6 saat sonra alıyor.
                // Çözüm: koşunun geçici dosya yollarını transient'ten BAĞIMSIZ, kalıcı bir
                // seçenekte de tut. Buraya YALNIZCA parça kilidi elimizdeyken gelinir, yani
                // listelenen dosyalara yazan başka bir parça koşusu olamaz.
                $prevArtifacts = get_option( 'yedekalma_chunk_artifacts', [] );
                if ( is_array( $prevArtifacts ) ) {
                    foreach ( $prevArtifacts as $pf ) {
                        if ( ! is_string( $pf ) || $pf === '' ) { continue; }
                        foreach ( [ $pf, $pf . '.cd', $pf . '.cd.n', $pf . '.enc', $pf . '.encchk' ] as $victim ) {
                            if ( @is_file( $victim ) ) { @unlink( $victim ); }
                        }
                    }
                }
                delete_option( 'yedekalma_chunk_artifacts' );
                if ( $isStale ) {
                    self::ya_chunk_cleanup_temp_files( $st );
                    if ( ! empty( $st['sql_file'] ) && file_exists( $st['sql_file'] ) ) {
                        @unlink( $st['sql_file'] );
                    }
                    if ( ! empty( $st['zip_file'] ) && file_exists( $st['zip_file'] ) ) {
                        @unlink( $st['zip_file'] );
                    }
                }

                $domain = (string) ( isset( $body['domain'] ) ? $body['domain'] : $req->get_param( 'domain' ) );
                if ( $domain === '' ) { $domain = (string) wp_parse_url( site_url(), PHP_URL_HOST ); }

                $type = (string) ( isset( $body['type'] ) ? $body['type'] : $req->get_param( 'type' ) );
                if ( ! in_array( $type, [ 'daily', 'weekly', 'monthly', 'manual' ], true ) ) { $type = 'manual'; }

                $component = (string) ( isset( $body['component'] ) ? $body['component'] : $req->get_param( 'component' ) );
                // 'email' = yalnız e-posta; 'all' = dosya+DB+e-posta (hesap varsa). (Chunk yolu.)
                if ( ! in_array( $component, [ 'all', 'files', 'db', 'email' ], true ) ) { $component = 'all'; }

                $wantInc = ( (int) ( isset( $body['incremental'] ) ? $body['incremental'] : $req->get_param( 'incremental' ) ) === 1 ) && ( $component === 'all' || $component === 'files' );

                $encPass = (string) ( isset( $body['backup_passphrase'] ) ? $body['backup_passphrase'] : $req->get_param( 'backup_passphrase' ) );
                if ( empty( $encPass ) ) {
                    $encPass = ( new Yedekalma_Auth() )->get_passphrase();
                }
                if ( $__encRed = Yedekalma_Arsiv_Yardimci::enc_kapi_govdesi( $body, (string) $encPass ) ) { return $__encRed; }   // 1.67.0 ENC-001: zorunlu + parola yok/eşleşmiyor → oturum başlamaz

                $auth = new Yedekalma_Auth();
                $encryptedEncPass = ! empty( $encPass ) ? $auth->sifrele_zorunlu( $encPass ) : '';   // WP-010: '' = SIFRESIZ yukleme olurdu → firlat

                $opt  = get_option( YEDEKALMA_OPTION_KEY, [] );
                $base = ya_api_base( $opt );   // WP-606: sema kapisi TEK yerde

                $sqlFile = self::ya_tempfile( 'yedekalma_db_', '.sql.gz' );
                $zipFile = self::ya_tempfile( 'yedekalma_full_' );
                if ( $__th = Yedekalma_Arsiv_Yardimci::gecici_yol_hatasi( [ $sqlFile, $zipFile ], self::$ya_tempfile_hata ) ) { throw new \Exception( $__th ); }   // WP-103: false → oturum başlamaz
                // ── ARŞİV MOTORU: Ya_Zip_Stream (EKLEYEREK yazar) ──
                // ZipArchive::close() arşivi HER çağrıda BAŞTAN yazar. Parçalı yedekte her
                // parçada bir close() olduğu için maliyet O(n²) ve arşiv büyüdükçe tek bir
                // adım hosting'in istek/CPU sınırını aşıyordu. Canlıda (drtugrulturker.com,
                // 70.321 dosya / 1,7 GB) sonlandırma adımı — SQL dökümünü 1,7 GB'lık arşive
                // eklemek için tüm arşivi yeniden yazmak — her denemede tam 60 sn'de
                // "500 Request Timeout" yiyip 8 denemeyi tüketti; yedek ASLA bitemedi.
                // Akış yazıcı her girdiyi arşivin SONUNA ekler, merkezi dizini yan dosyada
                // (<zip>.cd) biriktirir ve YALNIZCA finish()'te yazar → O(n), geçici kopya yok.
                $zs = new Ya_Zip_Stream();
                if ( ! $zs->open( $zipFile, true ) ) {
                    throw new \Exception( 'Geçici zip oluşturulamadı: ' . $zs->lastError );
                }
                if ( ! $zs->suspend() ) {   // BKP-4007: boş arşivin başlangıcı bile diske inmediyse dur
                    throw new \Exception( 'Geçici zip oluşturulamadı: ' . $zs->lastError );
                }

                $refFilesFile = '';
                $is_incremental = 0;
                $parent_backup_id = 0;
                if ( $wantInc ) {
                    $rf = self::ya_api( $base . '/api/agent/ref-manifest', 'POST', $token, [ 'domain' => $domain ] );
                    $rd = ( is_array( $rf['body'] ) && isset( $rf['body']['data'] ) && is_array( $rf['body']['data'] ) ) ? $rf['body']['data'] : [];
                    if ( (int) ( isset( $rd['parent_backup_id'] ) ? $rd['parent_backup_id'] : 0 ) > 0 ) {
                        $parent_backup_id = (int) $rd['parent_backup_id'];
                        $is_incremental = 1;
                        $refFiles = ( isset( $rd['files'] ) && is_array( $rd['files'] ) ) ? $rd['files'] : [];
                        $refFilesFile = self::ya_write_temp_array( 'yedekalma_reffiles_', $refFiles );
                        if ( ! $refFilesFile ) throw new \Exception( 'Referans dosya listesi geçici dosyası oluşturulamadı.' );
                    }
                }

                global $wpdb;
                // CORE-603 (denetim 2026-08-29): parçalı kolda da VIEW ayrımı — parçasız
                // kolla AYNI sözleşme. Bir kola uygulanıp diğerine uygulanmayan düzeltme
                // bu deponun en sık tekrarlayan hatasıdır.
                $ya_inv0   = self::ya_split_tables_views();
                $db_tables = $ya_inv0['tables'];
                $db_views  = $ya_inv0['views'];

                $manifestFile = self::ya_write_temp_array( 'yedekalma_manifest_', [] );
                if ( ! $manifestFile ) throw new \Exception( 'Manifest geçici dosyası oluşturulamadı.' );

                $seenFile = self::ya_write_temp_array( 'yedekalma_seen_', [] );
                if ( ! $seenFile ) throw new \Exception( 'Seen geçici dosyası oluşturulamadı.' );

                $st = [
                    'phase' => 'db',
                    // Bu parçalı koşunun BAŞLAMA anı. Parçalar ayrı HTTP istekleri olduğu için
                    // süre yalnızca transient'te taşınabilir. client_agent'ta karşılığı
                    // YA_RUN_STARTED_AT / YA_RUN_STARTED_TS sabitleridir; eklenti bunları hiç
                    // göndermediği için WP yedeklerinde "yedek ne kadar sürdü" kalıcı olarak
                    // boştu (backend UploadTicketService::_ticketStartedAt = null).
                    'run_started'    => time(),
                    'run_started_at' => gmdate( 'Y-m-d H:i:s' ),
                    // Bu koşu AKIŞ yazıcıyla (Ya_Zip_Stream) üretiliyor. Eklenti bir yedeğin
                    // ORTASINDA güncellenirse eski (ZipArchive ile açılmış) arşive akış girdisi
                    // eklemek arşivi BOZAR — bayrağı olmayan durum bayat sayılıp sıfırdan
                    // başlatılır (aşağıda). Motorlar ASLA aynı arşivde karışmaz.
                    'zs' => 1,
                    'component' => $component,
                    'domain' => $domain,
                    'type' => $type,
                    'wantInc' => $wantInc,
                    'ref_files_file' => $refFilesFile,
                    'encPass' => $encryptedEncPass,
                    'sql_file' => $sqlFile,
                    'zip_file' => $zipFile,
                    'files_file' => '',
                    'fi' => 0,
                    'total' => 0,
                    'db_tables' => $db_tables,
                    'db_views' => $db_views,   // CORE-603: VIEW'lar dökümün SONUNDA yazılır
                    'db_ti' => 0,
                    'db_last_pk' => null,
                    // BKP-802: dokum ozeti sayaclari DILIMLER ARASI birikir. `db_src_tables`
                    // dokum BASLAMADAN once alinir; sonradan alinsaydi dokemedigimiz tablo
                    // hic gorunmezdi (payda pay ile birlikte kucuurdu).
                    'db_src_tables' => is_array( $db_tables ) ? count( $db_tables ) : 0,
                    'db_dumped_tables' => 0,
                    'db_dumped_rows' => 0,
                    'malware' => [ 'status' => 'not_scanned', 'files' => [], 'count' => 0, 'scanned' => 0 ],
                    'manifest_file' => $manifestFile,
                    'is_incremental' => $is_incremental,
                    'parent_backup_id' => $parent_backup_id,
                    'deleted_file' => '',
                    'seen_file' => $seenFile,
                    'last_activity' => time(),
                    // ── E-POSTA (IMAP) fazı durumu (resumable) ──
                    'mail_ai' => 0,          // aktif hesap indeksi
                    'mail_fi' => -1,         // aktif klasör indeksi (-1 = klasörler yüklenecek)
                    'mail_mi' => 1,          // (WP-706 sonrası KULLANILMIYOR — geriye uyum)
                    'mail_last_uid' => 0,    // WP-706: aktif klasörde işlenen son IMAP UID'si
                    'mail_uidv' => 0,        // WP-706: aktif klasörün UIDVALIDITY'si (değişirse imleç geçersiz)
                    'mail_count' => -1,      // aktif klasör mesaj sayısı (-1 = ölçülecek)
                    'mail_folders' => null,  // aktif hesabın klasör listesi (cache)
                    'mail_done' => 0,        // arşive eklenen e-posta adedi
                    'mail_accounts' => ( $component === 'all' || $component === 'email' ) ? self::ya_email_accounts_raw() : [],
                    'mail_errors' => [],     // bağlanılamayan/atlanan hesaplar (RAPORLANIR)
                    'scan_mail' => 1,        // e-posta taraması zorunlu (antivirüs spec)
                    // ══ WP-117 (denetim 2026-09-24): DOSYA TARAMASI ARTIK KAPILI ══════════
                    // Tarama KAPISIZ kosuyordu ve panel sonucu `domainHasMalwareScan()` ile
                    // ATIYORDU. Olculdu: 7 WP domaininin 7'sinde `scan_files_enabled = 0`
                    // ve `malware_status = 'not_scanned'` — yani HER dosya icin `filesize` +
                    // 5 MB'a kadar `file_get_contents` + ~30 `preg_match` BOSA harcaniyordu;
                    // tam da parcali kipin var olma sebebi olan kaynak-limitli hostinglerde.
                    // Modul ikizi bunu ZATEN `$config['scan_malware']` ile kapiliyor.
                    // ⚠ `?? 1` GERIYE UYUM ICIN SART: bayragi GONDERMEYEN eski panel karsisinda
                    //   davranis DEGISMEZ (tarama acik kalir). Sessizce kapatmak, satilan bir
                    //   ozelligi gorunmez bicimde iptal etmek olurdu.
                    'scan_files' => isset( $body['scan_malware'] ) ? ( (int) $body['scan_malware'] ? 1 : 0 ) : 1,
                    // WP-116: panel `scan_db`yi artik gonderiyor. Parcali kol henuz DB satiri
                    // TARAMIYOR (uzun vade); deger burada SAKLANIYOR ki "panel istedi ama
                    // modul yapmadi" hali OLCULEBILIR olsun ve sessiz bir bosluk kalmasin.
                    'scan_db' => isset( $body['scan_db'] ) ? ( (int) $body['scan_db'] ? 1 : 0 ) : 0,
                ];

                if ( $component === 'email' ) {
                    // Yalnız e-posta: db/dosya fazlarını atla, doğrudan e-posta fazına gir.
                    $st['phase'] = 'email';
                } elseif ( $component === 'all' || $component === 'db' ) {
                    $st['phase'] = 'db';
                    $fh = @gzopen( $sqlFile, 'wb2' );
                    if ( !$fh ) throw new \Exception( 'sql dosyası açılamadı' );
                    // WP-3005: SET NAMES = satirlarin GERCEKTEN okundugu kume (sabit utf8mb4 degil).
                    gzwrite( $fh, "-- Yedekalma WP DB dump\n" . Yedekalma_Rest_Guard::DUMP_ESC_DAMGASI . "\nSET NAMES " . Yedekalma_Arsiv_Yardimci::dump_karakter_kumesi( $GLOBALS['wpdb'] ) . ";\nSET FOREIGN_KEY_CHECKS=0;\n\n" );
                    @gzclose( $fh );
                    // WP-3003: basligin kendisi de dogrulanmis bir uyedir; sonraki her dilim
                    // `db_gz_ok_boy`dan itibaren TEK uye ekler ve o aralik dogrulanir.
                    clearstatcache( true, $sqlFile );
                    $st['db_gz_ok_boy'] = (int) @filesize( $sqlFile );
                } else {
                    $st['phase'] = 'files';
                    $filesList = self::collect_files_public();
                    self::ya_st_walk_metrics( $st );   // WP-601
                    $filesFile = self::ya_write_temp_array( 'yedekalma_files_', Yedekalma_Fs_Guard::liste_kodla( $filesList ) );   // WP-2805
                    if ( ! $filesFile ) throw new \Exception( 'Dosya listesi geçici dosyası oluşturulamadı.' );
                    $st['files_file'] = $filesFile;
                    $st['total'] = count( $filesList );
                }

                // Bu koşunun geçici dosyaları — transient kaybolursa bir sonraki koşu bu
                // listeyi okuyup artıkları siler (yukarıdaki blok).
                update_option( 'yedekalma_chunk_artifacts', array_values( array_filter( [
                    $zipFile, $sqlFile, $manifestFile, $seenFile, $refFilesFile, $st['files_file'],
                ] ) ), false );
                set_transient( $stateKey, $st, 7200 );
                return [ 'status' => 'inprogress', 'progress_pct' => 5, 'log' => 'Başlatılıyor...' ];
            }

            $component = $st['component'];
            $domain = $st['domain'];
            $type = $st['type'];
            $auth = new Yedekalma_Auth();
            $encPass = ! empty( $st['encPass'] ) ? $auth->decrypt( $st['encPass'] ) : '';
            $sqlFile = $st['sql_file'];
            $zipFile = $st['zip_file'];

            $budget_start = time();
            // ── PARÇA BÜTÇESİ (CPU saniyesi) ──
            // Eskiden sabit 15 sn idi. Kaynak-limitli paylaşımlı hosting'lerde (LiteSpeed
            // "The server is temporarily busy, try again later!") art arda gelen 15 sn'lik
            // ağır istekler sunucunun eşiğini aşıp HTTP 503 yiyordu; panelin deneme hakkı
            // yanıyor ve yedek asla bitmiyordu (canlıda 2026-08-05, drtugrulturker.com).
            // Daha küçük parça = daha çok istek ama her biri limitin ALTINDA kalır ve
            // ilerleme her parçada kalıcı olarak kaydedilir (resumable).
            $YA_BUDGET = (int) apply_filters( 'yedekalma_chunk_budget_seconds', 8 );
            if ( $YA_BUDGET < 3 )  { $YA_BUDGET = 3; }
            if ( $YA_BUDGET > 60 ) { $YA_BUDGET = 60; }

            if ( $st['phase'] === 'db' ) {
                global $wpdb;
                $tables = $st['db_tables'];
                $ti = (int) $st['db_ti'];
                $last_pk = $st['db_last_pk'];
                // WP-3003: kesik uye kalmissa kirp (ya da dokumu bastan al) — gerekce yardimcida.
                if ( ! self::ya_chunk_gz_hazirla( $st, $sqlFile ) ) { $tables = $st['db_tables']; $ti = 0; $last_pk = null; }
                $__stOnce = $st;   // WP-3003: dilim dogrulanamazsa durum BU ana doner
                $fh = @gzopen( $sqlFile, 'ab2' );
                if ( !$fh ) throw new \Exception( 'sql dosyası açılamadı' );

                while ( $ti < count( $tables ) ) {
                    if ( ( time() - $budget_start ) >= $YA_BUDGET ) {
                        break;
                    }
                    $table = $tables[ $ti ];

                    // ══ WP-113 (denetim 2026-09-24): DDL HER DILIMDE YENIDEN YAZILIYORDU ═══
                    // Kosul `$last_pk === null` idi. O gosterge YALNIZ keyset dalinda
                    // anlamlidir: `$pk` tek sutunlu DEGILSE (bilesik ya da PK'siz tablo) kod
                    // `LIMIT offset,N` dalina duser ve `$last_pk` o tablo boyunca HIC ATANMAZ.
                    // Butce tablonun ORTASINDA dolunca `break 2` ile cikilir, durum
                    // `db_last_pk = null` olarak kaydedilir ve `db_ti` AYNI tabloda kalir.
                    // Sonraki parca isteginde kosul YENIDEN dogru olur ve
                    // `DROP TABLE IF EXISTS` + `CREATE TABLE` dokumun ORTASINA, zaten yazilmis
                    // INSERT'lerin ARDINA ikinci kez yazilir.
                    //
                    // URETILEN ARSIV: `DROP/CREATE, INSERT x N, DROP/CREATE, INSERT x M, ...`
                    // `ya_import_sqlgz()` ifadeleri SIRAYLA uygular; `DROP TABLE IF EXISTS` ve
                    // `CREATE TABLE` HATASIZ calisir → GERI YUKLEMEDE o tablonun SON DILIM
                    // DISINDAKI TUM SATIRLARI YOK OLUR ve geri yukleme `ok=true` doner.
                    //
                    // ⚠ HICBIR KAPI GOREMEZ: `YEDEKALMA_DUMP_COMPLETE` damgasi yazilir,
                    //   `db_summary.rows` YAZILAN satirlari sayar (dilimler `db_offset` ile
                    //   dogru yerden devam ettigi icin TUM satirlar arsive GIRER — kayip
                    //   yalniz GERI YUKLEME aninda dogar), `db_summary.tables` tabloyu bir kez
                    //   sayar, arsiv `ya_validate_backup_file` ve `has_db` kapilarindan gecer.
                    //   Panelin `database` dogrulama katmani bu sinifa YAPISAL OLARAK KORDUR.
                    //
                    // ERISILEBILIRLIK: WordPress cekirdeginde `wp_term_relationships` BILESIK
                    // PK tasir → DAIMA offset dali. Dilim butcesi varsayilan 8 sn ve uretimde
                    // YALNIZ parcali kol kosuyor (`BackupService.php` `chunk => 1` kosulsuz).
                    // Saha: 138 tablo / 143.076 satir / 1,56 GB'lik bir site bu dokumun
                    // kesin adayidir.
                    //
                    // ⚠ MODUL IKIZI BU HATAYI TASIMIYOR: `client_agent/run.php` AYRI bir
                    //   `$d['created']` bayragi kullaniyor ve tablo ilerleyince sifirliyor.
                    //   Duzeltme o desenin BIREBIR karsiligidir — ucuncu bir yaklasim YAZILMADI.
                    $__ddlYazildi = ! empty( $st['db_created'] );
                    if ( ! $__ddlYazildi ) {
                        $create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
                        if ( ! $create || ! isset( $create[1] ) ) {   // WP-408: ATLANAN TABLO ADI SESSİZ KALMAZ
                            if ( count( (array) ( isset( $st['db_skipped_tables'] ) ? $st['db_skipped_tables'] : [] ) ) < 10 ) { $st['db_skipped_tables'][] = (string) $table; }
                            $ti++; continue;   // parçasız kolla AYNI karar: CREATE yoksa INSERT de yazılmaz
                        }
                        gzwrite( $fh, "DROP TABLE IF EXISTS `{$table}`;\n" . $create[1] . ";\n\n" );
                        // WP-113: DDL YAZILDI — bu tablo icin bir daha YAZILMAZ. Bayrak
                        // `$ti++` aninda temizlenir (asagida), yani sonraki TABLO icin
                        // dogru bicimde yeniden yazilir.
                        $st['db_created'] = true;
                    }

                    $keys = $wpdb->get_results( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
                    Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $keys, $table );   // WP-511
                    $__pkCols = self::ya_pk_sutunlari( $keys );
                    $pk = ( count( $__pkCols ) === 1 ) ? $__pkCols[0] : null;   // keyset yalniz TEK sutunda
                    $__pkOrder = self::ya_pk_order_by( $__pkCols );             // WP-851: bilesik PK'de SIRA
                    // Parti BAYT bütçesine göre — bkz. ya_db_batch_size() docblock'u.
                    $batch = self::ya_db_batch_size( $table, 500 );

                    if ( $pk ) {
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
                                // WP-113: keyset dalinda da `INSERT IGNORE` — modul ikiziyle
                                // PARITE (`client_agent/run.php` parcali yolda BKP-005 ile ayni
                                // karari verdi: "bir dilim yarida kesilip YENIDEN denenirse
                                // mukerrer satir ZARARSIZ olmali"). Ana (parcasiz) kol duz
                                // `INSERT` kullanmaya devam eder — orada dilim kavrami YOKTUR.
                                gzwrite( $fh, "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                                $st['db_dumped_rows'] = (int) $st['db_dumped_rows'] + 1;   // BKP-802
                            }
                            if ( $n > 0 ) {
                                $last_pk = $rows[ $n - 1 ][ $pk ];
                            }
                            // WordPress partiyi `$wpdb->last_result` içinde İKİNCİ KEZ tutar ve
                            // bir sonraki sorguya kadar bırakmaz → tepe bellek iki katı. flush()
                            // bu dosyada hiç çağrılmıyordu.
                            unset( $rows );
                            $wpdb->flush();
                            if ( ( time() - $budget_start ) >= $YA_BUDGET && $n === $batch ) {
                                break 2;
                            }
                        } while ( $n === $batch );
                    } elseif ( $__pkOrder === '' ) {
                        // ══ WP-114 (denetim 2026-09-24): ANAHTARSIZ TABLO SAYFALANAMAZ ══════
                        // `ya_pk_order_by()` PRIMARY KEY hic yoksa BOS DIZE doner ve sorgu
                        // `ORDER BY`SIZ kalirdi. MySQL sirasiz `LIMIT offset,N` icin HICBIR
                        // kararlilik garantisi vermez: dilimler ARASINDA (dakikalar) tabloya
                        // yazma olursa satirlar ATLANIR ya da IKI KEZ yazilir. Sonuc SESSIZCE
                        // EKSIK DOKUM — `db_dumped_rows` YAZILAN satiri saydigi icin panel
                        // bunu GOREMEZ. PK'siz tablolar eklenti/log/analytics tablolarinda
                        // yaygindir ve genelde EN BUYUK tablolardir.
                        //
                        // Modul ikizi bunu CORE-602 ile ZATEN kapatmis: anahtar turetilemeyen
                        // tabloda *"sayfalama YASAK → tablo TEK DILIMDE, tek sorguda satir
                        // satir akitilarak TAM dokulur"*. Gerekcesi de yazili: "eksik veri
                        // riskine karsi fazladan birkac saniye UCUZDUR".
                        // ⚠ BUTCE BILEREK ASILIR: bu dalda `break 2` YOK. Yarim birakmak, tam
                        //   olarak kacinmaya calistigimiz sessiz eksikligi uretirdi.
                        // ⚠ `get_results` yerine SATIR SATIR akitma: PK'siz tablolar buyuk
                        //   olabilir ve tum sonucu bellege almak OOM riskidir.
                        $__res = $wpdb->dbh instanceof \mysqli
                            ? @mysqli_query( $wpdb->dbh, "SELECT * FROM `{$table}`", MYSQLI_USE_RESULT )
                            : null;
                        if ( $__res ) {
                            while ( $row = @mysqli_fetch_assoc( $__res ) ) {
                                $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                                $vals = [];
                                foreach ( $row as $v ) {
                                    $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                                }
                                gzwrite( $fh, "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                                $st['db_dumped_rows'] = (int) $st['db_dumped_rows'] + 1;
                            }
                            // WP-511: `fetch` hatasi `false` doner ve dongu "tablo bitti" sanir — errno FREE'den ONCE okunur,
                            // istisna FREE'den SONRA atilir (yoksa ayni baglantidaki sonraki sorgu "out of sync" duser).
                            $__akisHata = null;
                            try { Yedekalma_Rest_Guard::akis_kontrol( $wpdb->dbh, $table ); } catch ( \Exception $__e ) { $__akisHata = $__e; }
                            @mysqli_free_result( $__res );
                            if ( $__akisHata ) { throw $__akisHata; }
                        } else {
                            // Akitma kurulamadi (mysqli yok / sorgu reddedildi): TEK SEFERDE
                            // oku. Yine sayfalama YOK — eksik dokumdense bellek riski.
                            $rows = $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
                            Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $rows, $table );   // WP-511
                            foreach ( (array) $rows as $row ) {
                                $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                                $vals = [];
                                foreach ( $row as $v ) {
                                    $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                                }
                                gzwrite( $fh, "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                                $st['db_dumped_rows'] = (int) $st['db_dumped_rows'] + 1;
                            }
                            unset( $rows );
                        }
                        $wpdb->flush();
                        unset( $st['db_offset'] );
                    } else {
                        $offset = isset( $st['db_offset'] ) ? (int) $st['db_offset'] : 0;
                        do {
                            // WP-114: buraya YALNIZ `$__pkOrder !== ''` iken gelinir, yani
                            // sayfalama DAIMA kararli bir siraya dayanir (bilesik PK).
                            $rows = $wpdb->get_results( "SELECT * FROM `{$table}`{$__pkOrder} LIMIT {$offset}, {$batch}", ARRAY_A );
                            Yedekalma_Rest_Guard::wpdb_sorgu_kontrol( $wpdb, $rows, $table );   // WP-511
                            $n = is_array( $rows ) ? count( $rows ) : 0;
                            foreach ( (array) $rows as $row ) {
                                $cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
                                $vals = [];
                                foreach ( $row as $v ) {
                                    $vals[] = is_null( $v ) ? 'NULL' : "'" . Yedekalma_Rest_Guard::sql_kacis( $wpdb, $v ) . "'";
                                }
                                // WP-113 EK EMNIYET: `INSERT IGNORE` — modul ikiziyle PARITE.
                                // DDL artik bir kez yaziliyor, ama bir dilim YENIDEN denenirse
                                // (ag hatasi / yeniden tetikleme) ayni satirlar ikinci kez
                                // yazilabilir. `IGNORE` olmadan geri yukleme o noktada
                                // "Duplicate entry" ile DURUR; `IGNORE` ile mukerrer satir
                                // ZARARSIZDIR. Modul (`client_agent`) bunu zaten yapiyor.
                                gzwrite( $fh, "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES (" . implode( ',', $vals ) . ");\n" );
                                $st['db_dumped_rows'] = (int) $st['db_dumped_rows'] + 1;   // BKP-802
                            }
                            $offset += $batch;
                            unset( $rows );
                            $wpdb->flush();
                            if ( ( time() - $budget_start ) >= $YA_BUDGET && $n === $batch ) {
                                $st['db_offset'] = $offset;
                                break 2;
                            }
                        } while ( $n === $batch );
                        unset( $st['db_offset'] );
                    }
                    gzwrite( $fh, "\n" );
                    $ti++;
                    $st['db_dumped_tables'] = (int) $st['db_dumped_tables'] + 1;   // BKP-802
                    $last_pk = null;
                    // WP-113: SONRAKI TABLO icin DDL yeniden yazilmali → bayrak TEMIZLENIR.
                    // `$ti++` ile AYNI yerde olmasi bilincli: ikisi tek bir "tabloyu bitirdim"
                    // olayidir; ayri yerlere konsalardi biri unutulur ve ya DDL hic yazilmaz
                    // (geri yukleme tabloyu bulamaz) ya da yine iki kez yazilirdi.
                    unset( $st['db_created'] );
                }
                $__kapandi = @gzclose( $fh );

                // ══ WP-3003: BU DILIMIN UYESI GERI OKUNUR ════════════════════════════════
                // Kesik/kisa yazilmis uye "tamamlandi" arsive donusmesin: dogrulanamazsa uye
                // kirpilir, durum dilim ONCESINE doner ve dilim yeniden denenir.
                if ( ! self::ya_chunk_gz_uye_tamam( $st, $sqlFile, $__kapandi, false ) ) {
                    $st = self::ya_chunk_gz_geri_al( $__stOnce, $st, $sqlFile, $stateKey );
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 5, 'log' => 'Veritabanı dilimi doğrulanamadı — dilim yeniden alınıyor...' ];
                }

                $st['db_ti'] = $ti;
                $st['db_last_pk'] = $last_pk;

                if ( $ti >= count( $tables ) ) {
                    // WP-401: bu dala EK DB dökümü bitene kadar TEKRAR girilir. Şema nesneleri,
                    // tamamlanma damgası ve döküm özeti dökümün SONUNA yalnız BİR KEZ yazılmalı:
                    // ikinci kez TRIGGER'lar "already exists" ile düşer, damga çiftlenir ve
                    // `obj_*` sayaçları sıfırlanmış `$ya_ddl` ile EZİLİRDİ (ölçüm kaybolurdu).
                    if ( empty( $st['db_footer'] ) ) {
                        if ( ! self::ya_chunk_gz_hazirla( $st, $sqlFile ) ) {
                            set_transient( $stateKey, $st, 7200 );
                            return [ 'status' => 'inprogress', 'progress_pct' => 5, 'log' => 'Veritabanı dökümü eksik bulundu — baştan alınıyor...' ];
                        }
                        $__stOnce = $st;
                        $fh = @gzopen( $sqlFile, 'ab2' );
                        $ya_ddl = [ 'views' => 0, 'views_skipped' => 0, 'triggers' => 0, 'triggers_skipped' => 0,
                                    'routines' => 0, 'routines_skipped' => 0, 'events' => 0, 'events_skipped' => 0 ];
                        if ( $fh ) {
                            // ── CORE-603: ŞEMA NESNELERİ — TÜM TABLOLARDAN SONRA, footer'dan ÖNCE ──
                            // Parçasız kolla AYNI sıra ve AYNI kapsam. Buradan çıkarılırsa VIEW'lı
                            // sitede geri yükleme ortada durur, TRIGGER'lar `DROP TABLE` ile gider.
                            $ya_ddl = self::ya_write_ddl_objects(
                                isset( $st['db_views'] ) ? (array) $st['db_views'] : [],
                                function ( $s ) use ( $fh ) { gzwrite( $fh, $s ); }
                            );
                            if ( array_sum( $ya_ddl ) > 0 ) {
                                gzwrite( $fh, '-- YEDEKALMA_DUMP_OBJECTS VIEWS=' . (int) $ya_ddl['views'] . '/' . (int) ( $ya_ddl['views'] + $ya_ddl['views_skipped'] )
                                    . ' TRIGGERS=' . (int) $ya_ddl['triggers'] . '/' . (int) ( $ya_ddl['triggers'] + $ya_ddl['triggers_skipped'] )
                                    . ' ROUTINES=' . (int) $ya_ddl['routines'] . '/' . (int) ( $ya_ddl['routines'] + $ya_ddl['routines_skipped'] )
                                    . ' EVENTS=' . (int) $ya_ddl['events'] . '/' . (int) ( $ya_ddl['events'] + $ya_ddl['events_skipped'] ) . "\n" );
                            }
                            gzwrite( $fh, "SET FOREIGN_KEY_CHECKS=1;\n-- YEDEKALMA_DUMP_COMPLETE\n" );
                            $__kapandi = @gzclose( $fh );
                            // WP-3003: damga ancak GERI OKUNABILIYORSA yazilmis sayilir.
                            if ( ! self::ya_chunk_gz_uye_tamam( $st, $sqlFile, $__kapandi, true ) ) {
                                $st = self::ya_chunk_gz_geri_al( $__stOnce, $st, $sqlFile, $stateKey );
                                set_transient( $stateKey, $st, 7200 );
                                return [ 'status' => 'inprogress', 'progress_pct' => 45, 'log' => 'Veritabanı dökümü doğrulanamadı — son adım yeniden deneniyor...' ];
                            }
                        }
                        // === BKP-802: DOKUM OZETINI DURUMA YAZ ===========================
                        // Tamamlama BASKA bir HTTP istegindedir; sinif statikleri o istekle
                        // birlikte olur. Ozet burada, dokumun BITTIGI anda kalicilastirilir.
                        // `snapshot => false`: parcali dokum tek bir islem icinde kosmuyor,
                        // dilimler ARASI tutarlilik garantisi YOKTUR ve `true` yazmak olmayan
                        // bir guvenceyi ilan etmek olurdu (client_agent ile ayni gerekce).
                        $st['db_summary'] = [
                            'tables'        => (int) $st['db_dumped_tables'],
                            'rows'          => (int) $st['db_dumped_rows'],
                            'source_tables' => (int) $st['db_src_tables'],
                            'skipped'       => max( 0, (int) $st['db_src_tables'] - (int) $st['db_dumped_tables'] ),
                            'skipped_list'  => array_values( (array) ( isset( $st['db_skipped_tables'] ) ? $st['db_skipped_tables'] : [] ) ),
                            'snapshot'      => false,
                        ];
                        // CORE-603: atlanan şema nesnesi SESSİZ KALMAZ (parçasız kolla aynı alanlar).
                        foreach ( $ya_ddl as $__k => $__v ) { $st['db_summary'][ 'obj_' . $__k ] = (int) $__v; }
                        // Damgayı ancak GERÇEKTEN yazabildiysek "bitti" say: `gzopen` düşerse
                        // sonraki tur yeniden dener. Damgasız arşivi geri yükleme REDDEDER.
                        if ( $fh ) { $st['db_footer'] = 1; }
                    }
                    // WP-401: EK DB DÖKÜMÜ ARTIK BU DALDA — panel `chunk=1`i koşulsuz gönderir,
                    // yani parçasız kuyruğa yazılan RST-206 sahada hiç koşmadı. Ek DB'ler bitene
                    // kadar 'db' fazında kalınır (her tur EN AZ bir DB döker).
                    $pct = 0; $msg = '';
                    if ( ! Yedekalma_Db_Extra::parcali_dokum( $st, $budget_start, $YA_BUDGET ) ) {
                        $pct = 46;
                        $msg = sprintf( 'Ek veritabanları yedekleniyor (%d/%d)...', (int) $st['xdb_i'], (int) $st['xdb_n'] );
                    } else {
                        self::ya_chunk_db_bitti( $st, $component, $pct, $msg );
                    }
                } else {
                    $pct = count( $tables ) > 0 ? min( 45, 5 + (int) round( 40 * $ti / count( $tables ) ) ) : 45;
                    $msg = sprintf( 'Veritabanı yedekleniyor (%d/%d tablo)...', $ti, count( $tables ) );
                }

                $st['last_activity'] = time();
                set_transient( $stateKey, $st, 7200 );
                return [ 'status' => 'inprogress', 'progress_pct' => $pct, 'log' => $msg ];
            }

            if ( $st['phase'] === 'files' ) {
                $filesFile = isset( $st['files_file'] ) ? $st['files_file'] : '';
                $files = self::ya_read_temp_array( $filesFile );
                $fi = (int) $st['fi'];
                $total = (int) $st['total'];

                $zip = new Ya_Zip_Stream();
                if ( ! $zip->open( $zipFile ) ) {           // append: yazılmış baytlara DOKUNULMAZ
                    throw new \Exception( 'zip açılamadı: ' . $zip->lastError );
                }

                $added = 0;
                $last = '';
                $batchBytes = 0;
                // Parça başına bayt tavanı: $zip->close() tek bir büyük dosyayı deflate ederken
                // panelin 170 sn'lik istek sınırını aşıp yedeği sonsuz "başarısız → tekrar"
                // döngüsüne sokuyordu. Bayt tavanı + büyük dosyada STORE (deflate yerine ham I/O
                // kopya) ile her parçanın close() maliyeti sınırlı ve öngörülebilir kalır.
                // 64 MB → 32 MB (2026-08-05): bkz. $YA_BUDGET açıklaması. Kaynak limitli
                // hosting'de tek parçanın zip close() maliyeti 503'e yol açıyordu.
                $BATCH_BYTE_CAP  = (int) apply_filters( 'yedekalma_chunk_byte_cap', 32 * 1024 * 1024 );
                $BATCH_FILE_CAP  = (int) apply_filters( 'yedekalma_chunk_file_cap', 200 );
                if ( $BATCH_BYTE_CAP < 4 * 1024 * 1024 ) { $BATCH_BYTE_CAP = 4 * 1024 * 1024; }
                if ( $BATCH_FILE_CAP < 25 ) { $BATCH_FILE_CAP = 25; }

                $refFilesFile = isset( $st['ref_files_file'] ) ? $st['ref_files_file'] : '';
                $refFiles = $refFilesFile ? self::ya_read_temp_array( $refFilesFile ) : [];
                $incremental = ( $st['is_incremental'] === 1 && is_array( $refFiles ) && count( $refFiles ) > 0 );

                $seenFile = isset( $st['seen_file'] ) ? $st['seen_file'] : '';
                $seen = $seenFile ? self::ya_read_temp_array( $seenFile ) : [];

                $manifestFile = isset( $st['manifest_file'] ) ? $st['manifest_file'] : '';
                $manifest = $manifestFile ? self::ya_read_temp_array( $manifestFile ) : [];

                while ( $fi < $total ) {
                    if ( ( time() - $budget_start ) >= $YA_BUDGET || $added >= $BATCH_FILE_CAP || $batchBytes >= $BATCH_BYTE_CAP ) {
                        break;
                    }
                    $pair = Yedekalma_Fs_Guard::liste_cifti( isset( $files[ $fi ] ) ? $files[ $fi ] : null );   // WP-2805: v2 + eski biçim
                    if ( is_array( $pair ) && @is_readable( $pair[0] ) ) {
                        $p = $pair[0];
                        $rel = $pair[1];

                        $skip = false;
                        if ( $incremental ) {
                            $seen[ $rel ] = true;
                            if ( isset( $refFiles[ $rel ] ) && is_array( $refFiles[ $rel ] ) ) {
                                $sz = (int) @filesize( $p );
                                $mt = (int) @filemtime( $p );
                                $rs = (int) ( isset( $refFiles[ $rel ][0] ) ? $refFiles[ $rel ][0] : -1 );
                                $rmt = (int) ( isset( $refFiles[ $rel ][1] ) ? $refFiles[ $rel ][1] : 0 );
                                if ( $sz === $rs && $mt <= $rmt ) {
                                    $skip = true;
                                }
                            }
                        }

                        // ── BKP-104 (denetim 2026-08-16): ARTIMLI SÜZGEÇ FİİLEN UYGULANMIYORDU ──
                        // `$skip` yukarıda hesaplanıyor ama karşılığı olan `continue` HİÇ
                        // yazılmamıştı: yalnız virüs taramasını atlıyordu, dosya yine arşive
                        // giriyordu. Aynı dosyadaki doğrudan yol (`ya_build_zip`, "değişmemiş
                        // → atla") bunu baştan beri doğru yapıyor — düzeltme ikizine taşınmamıştı.
                        // ETKİ: kaynak limiti yüzünden parçalı moda düşmüş (yani en kırılgan)
                        // WordPress sitesi HER turda tüm siteyi buluta gönderiyordu; kayıt ise
                        // `is_incremental=1` ile artımlı etiketleniyordu. Satılan "yalnız
                        // değişenler" özelliği o kanalda fiilen yoktu.
                        // ⚠ `$fi++` döngünün SONUNDA ve bu bloğun DIŞINDA olduğu için `continue`
                        // etmeden önce elle artırılmalı — yoksa sonsuz döngü.
                        // ⚠ Manifest de doğrudan yolla aynı şekilde ATLANIR: artımlı yedeğin
                        // manifesti yalnız DEĞİŞENLERİ listeler. Zincir temeli her zaman
                        // `is_incremental=0` olan yedekten seçildiği için (panel `refManifest`)
                        // bu doğru davranıştır.
                        if ( $skip ) {
                            $fi++;
                            continue;
                        }

                        // Birleşik tehdit tespiti (ELF/ikili, şüpheli ad, uploads-PHP,
                        // hassas sızıntı, kayıt açığı ve içerik imzaları — tek kaynak).
                        // ══ WP-117 (denetim 2026-09-24): PANEL KAPATTIYSA HIC KOSMA ══════
                        // Tarama KAPISIZDI ve panel sonucu `domainHasMalwareScan()` ile
                        // ATIYORDU. Olculdu: 7 WP domaininin 7'sinde `scan_files_enabled=0`.
                        // Yani HER dosya icin `filesize` + 5 MB'a kadar okuma + ~30
                        // `preg_match` BOSA harcaniyordu — tam da parcali kipin var olma
                        // sebebi olan kaynak-limitli hostinglerde (bir arsiv 1,5 GB).
                        // Modul ikizi bunu ZATEN `$config['scan_malware']` ile kapiliyor.
                        // ⚠ `?? 1` geriye uyum: bayragi GONDERMEYEN eski panelde davranis
                        //   DEGISMEZ (satilan ozellik sessizce iptal edilmez).
                        $res = ( ! isset( $st['scan_files'] ) || $st['scan_files'] )
                            ? self::ya_detect_file( $p, $rel )
                            : false;
                        if ( $res !== false ) {
                            $st['malware']['scanned']++;
                            if ( is_array( $res ) ) {
                                $st['malware']['files'][] = [ 'path' => $res['path'], 'threat' => $res['threat'] ];
                                $st['malware']['count']++;
                            }
                        }

                        $fsz = (int) @filesize( $p );

                        // Akış yazıcı dosyayı ANINDA arşive işler ve büyük/zaten-sıkışık
                        // dosyalarda kendiliğinden STORE'a düşer (setCompressionName gerekmez).
                        if ( $zip->addFile( $p, $rel ) ) {
                            // ── BKP-103: MANİFEST SATIRI YALNIZ ARŞİVE GİREN DOSYA İÇİN ──
                            // Eskiden manifest `addFile()`ten ÖNCE ve KOŞULSUZ yazılıyordu.
                            // Manifest bir sonraki artımlı yedeğin BASELINE'ıdır: arşive
                            // giremeyen bir dosya manifeste yazılırsa sonraki turlarda
                            // "değişmemiş" sayılır ve bir daha HİÇBİR yedeğe girmez →
                            // sessiz, KALICI kayıp. client_agent bu kuralı yazılı olarak
                            // uyguluyor (run.php, "Dönüş false ise dosya arşive HİÇ girmez").
                            if ( count( $manifest ) < 200000 ) {
                                // ══ AGT-104 IKIZI (denetim 2026-09-24): STAT KOPYADAN ONCE ═══
                                // Manifest ARSIVDEKI hali tarif etmelidir. `$fsz` kopyadan ONCE
                                // okunuyordu (dogru) ama `filemtime` KOPYADAN SONRA — yani YARIM
                                // duzeltme. CANLI bir sitede dosya kopyalama SIRASINDA degisirse
                                // (log, cache, oturum) arsiv ESKI baytlari, manifest YENI mtime
                                // tasir → sonraki artimli tur `$sz === $rs && $mt <= $rmt` ile
                                // "degismemis" deyip ATLAR → BAYAT KOPYA ZINCIRIN TEMELI olur.
                                // Bozukluk GERI YUKLEME GUNUNE kadar gorunmez.
                                // Yazici degerleri kopyalama BASINDA zaten okuyor
                                // (`Ya_Zip_Stream::$lastSize/$lastMtime`) — fazladan stat YOK.
                                // AGT-104 bunu `client_agent`ta cozmustu; duzeltme DORT
                                // ureticinin BIRINDE vardi, ikisi bu commit'te kapandi.
                                $__ms = ( $zip->lastSize > 0 ) ? (int) $zip->lastSize : $fsz;
                                $__mm = ( $zip->lastMtime > 0 ) ? (int) $zip->lastMtime : (int) @filemtime( $p );
                                $manifest[] = [ 'p' => $rel, 's' => $__ms, 'm' => $__mm ];
                            }
                            $last = $rel;
                            $added++;
                            $batchBytes += $fsz;
                        } elseif ( ! empty( $zip->poisoned ) ) {
                            // ── BKP-101 (P0): ZEHİRLİ ARŞİVDE DEVAM ETME ────────────────────
                            // `Ya_Zip_Stream` bir yazma hatasında kendini `poisoned` işaretler
                            // çünkü o andan sonra izlenen ofset gerçekle uyuşmaz ve merkezi
                            // dizindeki SONRAKİ TÜM girdiler yanlış yeri gösterir. Bu döngü
                            // dönüşü yok sayıyor, `$fi` ilerliyor ve arşiv sonuna kadar
                            // yazılıyordu; üstelik sonlandırma TAZE bir nesneyle yapıldığı için
                            // (`$zf = new Ya_Zip_Stream()`) zehir taşınmıyor ve `finish()`
                            // BAŞARILI oluyordu → yapısal olarak bozuk ama "geçerli görünen"
                            // bir zip müşterinin bulutuna gidiyor, panel `completed` damgası
                            // vuruyordu. Bozukluk ancak GERİ YÜKLEME GÜNÜ anlaşılıyordu.
                            // client_agent'ta bu CORE-008 olarak kapatılmıştı; ikizine taşınmamıştı.
                            // Oturumu düşürüyoruz: yarım arşivi "devam ettirmek" imkânsızdır
                            // (ofset bilgisi kayboldu). Aşağıdaki catch bloğu zip'i, `.cd`/`.cd.n`
                            // yan dosyalarını, geçici dosyaları ve transient'i temizler.
                            $zipErr = (string) $zip->lastError;
                            $zip->suspend();
                            throw new \Exception(
                                'Arşive yazılamadı (disk dolu ya da kota aşıldı olabilir): ' . $zipErr
                                . ' — yarım/bozuk arşiv üretmemek için oturum sıfırlandı.'
                            );
                        } else {
                            // Zehir YOK ama bu dosya eklenemedi (okuma hatası, izin, kopyalama
                            // sırasında silinme). Arşiv geçerli ama EKSİK → sessiz kalmasın.
                            // Sayaç `$st`'de yaşar; faz sonundaki log satırına ve tamamlanma
                            // gövdesine yazılır.
                            $st['zip_add_failed'] = (int) ( isset( $st['zip_add_failed'] ) ? $st['zip_add_failed'] : 0 ) + 1;
                            if ( ! isset( $st['zip_add_failed_list'] ) || ! is_array( $st['zip_add_failed_list'] ) ) {
                                $st['zip_add_failed_list'] = [];
                            }
                            if ( count( $st['zip_add_failed_list'] ) < 50 ) {
                                $st['zip_add_failed_list'][] = $rel;
                            }
                        }
                    } else {
                        // WP-704 (2026-09-03): okunamayan dosya SESSİZ atlanıyordu (`else` YOKTU).
                        // Liste faz BAŞINDA kurulur ve faz saatler sürer; arada izni değişen
                        // dosya arşive girmez, `zip_add_failed` 0 kalır ve panel uyarmaz.
                        // Doğrudan yol aynı koşulu `ya_note_unreadable()` ile KAYDEDİYOR.
                        // WP-2805: çözülemeyen liste girdisi (null) de bir dosyadır — o da sayılır.
                        $st['zip_add_failed'] = (int) ( isset( $st['zip_add_failed'] ) ? $st['zip_add_failed'] : 0 ) + 1;
                        if ( ! isset( $st['zip_add_failed_list'] ) || ! is_array( $st['zip_add_failed_list'] ) ) {
                            $st['zip_add_failed_list'] = [];
                        }
                        if ( count( $st['zip_add_failed_list'] ) < 50 ) {
                            $st['zip_add_failed_list'][] = is_array( $pair ) ? (string) $pair[1] : '(liste satırı çözülemedi)';
                        }
                    }
                    $fi++;
                }

                $st['fi'] = $fi;

                if ( $seenFile ) {
                    @file_put_contents( $seenFile, wp_json_encode( $seen ) );
                }
                if ( $manifestFile ) {
                    @file_put_contents( $manifestFile, wp_json_encode( $manifest ) );
                }

                if ( $fi >= $total ) {
                    $st['malware']['status'] = $st['malware']['count'] > 0 ? 'infected' : 'clean';
                    if ( $incremental ) {
                        // VERİ KAYBI DÜZELTMESİ (2026-08-12) — bkz. tam-yedek yolundaki uzun not
                        // (`ya_build_full_zip`). Burada durum daha da belirgindi: `$files` listesi
                        // `collect_files_public()` tarafından ZATEN hariç tutmalar uygulanarak
                        // kurulur, yani hariç tutulan bir dosya `$seen`'e HİÇ giremez ve otomatik
                        // olarak "silinmiş" sayılırdı. Ayrıca `is_readable` kapısı da
                        // aynı sonucu üretiyordu. Geri yükleme bu listeyi gerçekten @unlink eder.
                        // Doğru ölçüt: referanstaki yol DİSKTE var mı — arşive girip girmediği değil.
                        // BKP-2800: `file_exists` false EACCES de olabilir → yok kanıtı + okunamayan
                        // dizin süzgeci (liste faz başındaki gezinmeden `$st`ye taşındı; tavan → `false`).
                        $deleted = Yedekalma_Fs_Guard::silinenler( $refFiles, rtrim( ABSPATH, '/\\' ),
                            array_key_exists( 'dir_unreadable_dirs', $st ) ? $st['dir_unreadable_dirs'] : [] );
                        $deletedFile = self::ya_write_temp_array( 'yedekalma_deleted_', $deleted );
                        if ( $deletedFile ) {
                            $st['deleted_file'] = $deletedFile;
                        }

                        $zip->addFromString( '.yedekalma-incremental.json', wp_json_encode( [
                            'base' => $st['parent_backup_id'], 'changed' => $fi, 'deleted' => count( $deleted ),
                        ] ) );
                    }
                    // Dosyalar bitti → 'all' yedeğinde e-posta hesabı VARSA e-posta fazına geç;
                    // yoksa sonlandır. (E-posta client_agent'taki gibi 'all' arşivine dahil edilir.)
                    if ( $component === 'all' && ! empty( $st['mail_accounts'] ) ) {
                        $st['phase'] = 'email';
                        $pct = 88;
                        $msg = 'Dosyalar paketlendi, e-posta yedekleniyor.';
                    } else {
                        $st['phase'] = 'finalize';
                        $pct = 90;
                        $msg = 'Dosyalar paketlendi, sonlandırılıyor.';
                    }
                } else {
                    $basePct = ( $component === 'all' ) ? 45 : 5;
                    $factor = ( $component === 'all' ) ? 45 : 85;
                    $pct = $total > 0 ? min( $basePct + $factor, $basePct + (int) round( $factor * $fi / $total ) ) : ( $basePct + $factor );
                    $msg = sprintf( 'Dosyalar ekleniyor (%d/%d)...', $fi, $total );
                }

                // Parça sonu: arşivi SONLANDIRMADAN bırak (merkezi dizin yan dosyada birikir).
                // Bir sonraki parça kaldığı yerden ekler; sonlandırma yalnız finalize'da.
                // BKP-4007: dönüş OKUNUR — son tampon diske inmediyse `.cd` kuyruğu/arşiv sonu
                // kayıp; ilerleme (`fi`) KALICILAŞTIRILMADAN oturum düşer (BKP-101 ile aynı karar,
                // catch bloğu zip + yan dosyaları + transient'i temizler).
                if ( ! $zip->suspend() ) {
                    throw new \Exception(
                        'Arşive yazılamadı (disk dolu ya da kota aşıldı olabilir): ' . (string) $zip->lastError
                        . ' — yarım/bozuk arşiv üretmemek için oturum sıfırlandı.'
                    );
                }

                // BKP-103/BKP-106: eklenemeyen dosya varsa panel ilerleme satırında GÖRÜNSÜN.
                // (Arşiv geçerli ama eksik; bunun tek fark ediliş anı geri yükleme olmamalı.)
                $zaf = (int) ( isset( $st['zip_add_failed'] ) ? $st['zip_add_failed'] : 0 );
                if ( $zaf > 0 ) {
                    $msg .= sprintf( ' — UYARI: %d dosya arşive eklenemedi (yedek eksik olabilir).', $zaf );
                }

                $st['last_activity'] = time();
                set_transient( $stateKey, $st, 7200 );
                return [ 'status' => 'inprogress', 'progress_pct' => $pct, 'log' => $msg ];
            }

            if ( $st['phase'] === 'email' ) {
                // ── E-POSTA (IMAP) FAZI — resumable, budget-limitli ──
                // Hesap → klasör → mesaj sırayla; her çağrı ~15sn/200 ileti işleyip durumu saklar.
                // .eml'ler eposta/<user>/<folder>/<mi>.eml olarak AYNI zip'e eklenir (agent yapısı).
                // imap yoksa / hesap bağlanamazsa: ATLA ama RAPORLA (sessiz kayıp YASAK).
                if ( ! function_exists( 'imap_open' ) ) {
                    $st['mail_errors'][] = [ 'account' => '*', 'error' => 'no_imap_ext' ];
                    $st['phase'] = 'finalize';
                    $st['last_activity'] = time();
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 89, 'log' => 'PHP imap eklentisi yok — e-posta atlandı (dosya+DB alındı).' ];
                }
                $accounts = isset( $st['mail_accounts'] ) && is_array( $st['mail_accounts'] ) ? $st['mail_accounts'] : [];
                $ai = (int) $st['mail_ai'];
                if ( $ai >= count( $accounts ) ) {
                    if ( ! isset( $st['malware']['status'] ) || $st['malware']['status'] === 'not_scanned' ) {
                        $st['malware']['status'] = $st['malware']['count'] > 0 ? 'infected' : 'clean';
                    } elseif ( $st['malware']['count'] > 0 ) {
                        $st['malware']['status'] = 'infected';
                    }
                    $st['phase'] = 'finalize';
                    $st['last_activity'] = time();
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 90, 'log' => sprintf( 'E-posta yedeği tamamlandı (%d ileti).', (int) ( $st['mail_done'] ?? 0 ) ) ];
                }
                $acc  = is_array( $accounts[ $ai ] ) ? $accounts[ $ai ] : [];
                $host = isset( $acc['host'] ) ? trim( (string) $acc['host'] ) : '';
                $muser = isset( $acc['user'] ) ? trim( (string) $acc['user'] ) : '';
                if ( $host === '' || $muser === '' ) {
                    $st['mail_ai'] = $ai + 1; $st['mail_fi'] = -1; $st['mail_folders'] = null;
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 88, 'log' => 'E-posta hesabı atlandı (eksik bilgi).' ];
                }
                $mport = isset( $acc['port'] ) ? (int) $acc['port'] : 993;
                $mssl  = ! empty( $acc['ssl'] );
                if ( $mport <= 0 || $mport > 65535 ) { $mport = $mssl ? 993 : 143; }
                $mpass = ! empty( $acc['pass_enc'] ) ? $auth->decrypt( $acc['pass_enc'] ) : '';
                $iflags = ya_imap_flags_host( $mssl, $host );   // SEC-903: TEK KAYNAK · SEC-6102: Gmail'de doğrulama (yedekalma.php)
                // /user="..." gömme: c-client aynı host için açık oturumu tekrar kullanır → YANLIŞ
                // hesaba yazma tuzağı (agent'ta gözlemlendi). Kullanıcıyı ref'e göm.
                $uEmb = str_replace( [ '"', '}' ], '', $muser );
                $ref  = '{' . $host . ':' . $mport . $iflags . '/user="' . $uEmb . '"}';
                // SEC-723 — kullanıcı segmenti de aynı sınıfta: `.` geçerli olduğu için
                // `..` adlı (ya da `..` haline gelen) bir kullanıcı adı yol segmenti üretirdi.
                // Geri yükleme tarafı `$safeUser`ı ANAHTAR olarak kullanır (hesap eşleme),
                // bu yüzden karakter kümesini DEĞİŞTİRMİYORUZ — yalnız `.`-yalnızca
                // segmentleri kapatıyoruz; aksi hâlde mevcut arşivlerdeki hesap anahtarları
                // eşleşmez ve geri yükleme sessizce hiçbir hesap bulamazdı.
                $safeUser = preg_replace( '/[^A-Za-z0-9._@-]/', '_', $muser );
                if ( $safeUser === '' || preg_match( '/^\.+$/', $safeUser ) ) { $safeUser = 'hesap'; }

                if ( (int) $st['mail_fi'] < 0 || ! is_array( $st['mail_folders'] ) ) {
                    $probe = self::ya_imap_open_robust( $ref . 'INBOX', $muser, $mpass, OP_HALFOPEN, 1 );
                    if ( ! $probe ) {
                        $err = @imap_last_error(); @imap_errors(); @imap_alerts();
                        // SEC-6102/AGT-7205: sertifika hatası ayrı önekle (`imap_cert_failed:`, modülle aynı kod) ve açık metinle.
                        $st['mail_errors'][] = [ 'account' => $muser . '@' . $host, 'error' => ( ya_imap_sertifika_hatasi_mi( (string) $err ) ? 'imap_cert_failed: ' : 'connect_failed: ' ) . ya_imap_hata_aciklamasi( (string) $err ) ];
                        $st['mail_ai'] = $ai + 1; $st['mail_fi'] = -1; $st['mail_folders'] = null;
                        set_transient( $stateKey, $st, 7200 );
                        return [ 'status' => 'inprogress', 'progress_pct' => 88, 'log' => 'E-posta bağlanamadı: ' . $muser . '@' . $host . ' (atlandı).' ];
                    }
                    ya_imap_sertifika_hatasi_temizle( $iflags );   // WP-8402
                    $fl = @imap_list( $probe, $ref, '*' );
                    @imap_close( $probe );
                    if ( ! is_array( $fl ) || empty( $fl ) ) { $fl = [ $ref . 'INBOX' ]; }
                    $st['mail_folders'] = array_values( $fl );
                    // WP-706: klasör DEĞİŞTİĞİNDE UID imleci de sıfırlanmalı. Sıfırlanmazsa
                    // yeni klasör ÖNCEKİ klasörün son UID'sinden başlar ve baştaki iletileri
                    // sessizce atlar — düzeltmekte olduğumuz kusurun ta kendisi.
                    $st['mail_fi'] = 0; $st['mail_mi'] = 1; $st['mail_count'] = -1;
                    $st['mail_last_uid'] = 0; $st['mail_uidv'] = 0;
                }
                $folders = $st['mail_folders'];
                $fi = (int) $st['mail_fi'];
                if ( $fi >= count( $folders ) ) {
                    $st['mail_ai'] = $ai + 1; $st['mail_fi'] = -1; $st['mail_folders'] = null;
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 88, 'log' => 'E-posta hesabı tamamlandı: ' . $muser ];
                }
                $folder = (string) $folders[ $fi ];
                $mb = self::ya_imap_open_robust( $folder, $muser, $mpass, 0, 1 );
                if ( ! $mb ) {
                    // WP-705 (2026-09-03): ATLANDI ama RAPORLANMADI. Fazın kendi tasarım notu
                    // "ATLA ama RAPORLA (sessiz kayıp YASAK)" diyor; kural HESAP düzeyinde
                    // vardı, KLASÖR düzeyinde yoktu. Sonuç: o klasörün tüm iletileri yedeğe
                    // girmez, koşu `completed` olur ve `Db_Extra::envanter()` kutuyu
                    // "yedeklendi" diye yazar (atlananları YALNIZ `mail_errors`ten türetir).
                    $__imapHata = (string) @imap_last_error();
                    @imap_errors();
                    if ( ! isset( $st['mail_errors'] ) || ! is_array( $st['mail_errors'] ) ) {
                        $st['mail_errors'] = [];
                    }
                    $st['mail_errors'][] = [
                        'account' => $muser . '@' . ( isset( $host ) ? (string) $host : '?' ),
                        'folder'  => str_replace( $ref, '', $folder ),
                        'error'   => 'folder_open_failed' . ( $__imapHata !== '' ? ': ' . $__imapHata : '' ),
                    ];
                    $st['mail_fi'] = $fi + 1; $st['mail_mi'] = 1; $st['mail_count'] = -1;
                    $st['mail_last_uid'] = 0; $st['mail_uidv'] = 0;   // WP-706: klasör değişti
                    set_transient( $stateKey, $st, 7200 );
                    return [ 'status' => 'inprogress', 'progress_pct' => 88, 'log' => 'E-posta klasörü açılamadı (atlandı ve RAPORLANDI).' ];
                }
                // SEC-723: arşiv girdi adı (`..` nötrleştirilir) — gerekçe yardımcıda.
                $safeFolder = Yedekalma_Rest_Guard::mail_arsiv_klasor_adi( str_replace( $ref, '', $folder ) );
                // `mail_count` ARTIK İMLEÇ DEĞİL, yalnız ilerleme/teşhis içindir (WP-706).
                // İmleç `mail_last_uid`tir; klasörün bitişi "yeni UID kalmadı" ile ölçülür.
                if ( (int) $st['mail_count'] < 0 ) { $st['mail_count'] = (int) @imap_num_msg( $mb ); }

                // WP-706 (denetim 2026-09-03): imleç artık UID'dir, IMAP SIRA NUMARASI
                // değil — bir expunge sonraki tüm numaraları kaydırıyor ve parçalar arası
                // dakikalarda bir ileti SESSİZCE atlanabiliyordu. Tam gerekçe ve ölçüm
                // `Yedekalma_Rest_Guard::mail_uid_penceresi()` docblock'unda; `$st`ye
                // REFERANSLA yazar (uidvalidity + hata kaydı).
                $__pen     = Yedekalma_Rest_Guard::mail_uid_penceresi( $mb, $folder, $st, $muser . '@' . $host, $safeFolder );
                $__uidler  = $__pen['uidler'];
                $__sonUid  = $__pen['son_uid'];

                $zip = new Ya_Zip_Stream();
                if ( ! $zip->open( $zipFile ) ) { @imap_close( $mb ); throw new \Exception( 'zip açılamadı (email): ' . $zip->lastError ); }
                $mailScan = empty( $st['scan_mail'] ) ? false : true;
                $addedNow = 0;
                $__kalanVar = false;
                foreach ( $__uidler as $mi ) {
                    if ( ( time() - $budget_start ) >= $YA_BUDGET || $addedNow >= 100 ) { $__kalanVar = true; break; }
                    // FT_UID: `$mi` artık sıra numarası DEĞİL, UID'dir.
                    $hdr = @imap_fetchheader( $mb, $mi, FT_UID ); // FT_PEEK VERME (PHP8.1 ValueError)
                    if ( $hdr !== false ) {
                        $body = @imap_body( $mb, $mi, FT_PEEK | FT_UID ); // okundu işaretlemeden
                        $eml  = $hdr . ( $body !== false ? $body : '' );
                        $threat = $mailScan ? self::ya_scan_eml_threat( $eml ) : '';
                        if ( $threat !== '' ) {
                            // ══ WP-115 (denetim 2026-09-24): YANLIS KANAL — PANELDE ATILIYORDU ══
                            // Tehdit sayilan ileti arsive HIC eklenmiyor ve kayit YALNIZ
                            // `$st['malware']['files']`e yaziliyordu. Panel tarafinda `malware`
                            // alani KAPILIDIR: `UploadTicketService::domainHasMalwareScan()`
                            // `scan_files_enabled = 1 OR scan_db_enabled = 1` ister. Olculdu
                            // (uretim): 7 WP domaininin 7'sinde IKISI DE 0 → kayit PANELDE
                            // ATILIYOR. `mail_skipped` ise KOSULSUZ saklanir ve backend'in kendi
                            // yorumu bunu yaziyor: *"PAYWALL YOK — bu bildirim her zaman
                            // saklanir/gosterilir; aksi halde musterinin yedeginden e-posta
                            // SESSIZCE eksilir."* Eklenti tam o cumlenin yasakladigi kanali
                            // kullaniyordu.
                            // Dahasi `Db_Extra::envanter()` "yedeklenen posta kutulari"ni
                            // `hesaplar - mail_errors` ile turettigi icin envanter o kutuyu
                            // "TAM yedeklendi" diye bildiriyordu.
                            // ⚠ `malware.files` girdisi de duzeltildi: arsivde OLMAYAN bir yol
                            //   yaziliyordu. Artik yol `(ARSIVE ALINMADI)` diye isaretli.
                            $__eYol = 'eposta/' . $safeUser . '/' . $safeFolder . '/' . $mi . '.eml';
                            $st['malware']['scanned']++;
                            if ( $st['malware']['count'] < 500 ) {
                                $st['malware']['files'][] = [ 'path' => $__eYol . ' (ARSIVE ALINMADI)', 'threat' => $threat ];
                                $st['malware']['count']++;
                            }
                            if ( ! isset( $st['mail_errors'] ) || ! is_array( $st['mail_errors'] ) ) {
                                $st['mail_errors'] = [];
                            }
                            if ( count( $st['mail_errors'] ) < 200 ) {
                                $st['mail_errors'][] = [
                                    'account' => $muser . '@' . ( isset( $host ) ? (string) $host : '?' ),
                                    'folder'  => $safeFolder,
                                    'path'    => $__eYol,
                                    // WP-272: BU SATIR ILETI DUZEYINDEDIR. `mail_errors` bu uründe
                                    // HESAP duzeyinde bir kanaldi ve `Db_Extra::envanter()` her
                                    // `account` tasiyan satiri "bu kutu yedeklenmedi" diye okuyordu
                                    // → TEK zararli ileti yuzunden TUM posta kutusu
                                    // `source_inventory.mailboxes`ten dusuyor, panelin "arsivde hic
                                    // e-posta yok" FAIL-CLOSED kapisi ($beklenenKutu = 0) hic
                                    // atesleyemiyordu. Damga + `path` alani kutuyu korur;
                                    // `mail_skipped` raporlamasi (WP-115'in amaci) AYNEN surer.
                                    'level'   => 'message',
                                    'error'   => 'malware_skipped: ' . $threat,
                                ];
                            }
                        } else {
                            // BKP-101/BKP-103 kardeşi: dosya bacağıyla AYNI kural. Dönüş
                            // yok sayılırsa zehirlenmiş arşive yazmaya devam edilir ve
                            // eklenemeyen ileti "yedeklendi" sayılır.
                            if ( $zip->addFromString( 'eposta/' . $safeUser . '/' . $safeFolder . '/' . $mi . '.eml', $eml ) ) {
                                $st['mail_done'] = (int) ( $st['mail_done'] ?? 0 ) + 1;
                                $addedNow++;
                            } elseif ( ! empty( $zip->poisoned ) ) {
                                $zipErr = (string) $zip->lastError;
                                $zip->suspend();
                                @imap_close( $mb );
                                @imap_errors();
                                throw new \Exception(
                                    'Arşive yazılamadı (e-posta): ' . $zipErr
                                    . ' — yarım/bozuk arşiv üretmemek için oturum sıfırlandı.'
                                );
                            } else {
                                $st['zip_add_failed'] = (int) ( isset( $st['zip_add_failed'] ) ? $st['zip_add_failed'] : 0 ) + 1;
                            }
                        }
                    }
                    // WP-706: imleç UID'dir. `$hdr === false` (ileti bu arada silinmiş)
                    // olsa BİLE imleç ilerler — aksi hâlde silinmiş bir UID'de sonsuz
                    // döngüye girerdik. Atlanan ileti ZATEN yoktur, kayıp değildir.
                    $__sonUid = $mi;
                }
                $__askiOk = $zip->suspend();   // BKP-4007: dönüş okunur (dosya fazıyla aynı kural)
                @imap_close( $mb );
                @imap_errors();
                if ( ! $__askiOk ) {
                    throw new \Exception(
                        'Arşive yazılamadı (e-posta): ' . (string) $zip->lastError
                        . ' — yarım/bozuk arşiv üretmemek için oturum sıfırlandı.'
                    );
                }

                $st['mail_last_uid'] = $__sonUid;
                $st['mail_mi'] = 1;   // eski sıra-numarası imleci ARTIK KULLANILMIYOR (geriye uyum için duruyor)
                // KLASÖR BİTTİ Mİ: artık "sıra numarası sayıyı aştı mı" DEĞİL, "bu turda
                // bütçe/parça sınırına takılmadan listenin SONUNA geldik mi". Liste boşsa
                // (hiç yeni UID yok) klasör de bitmiştir.
                if ( ! $__kalanVar ) {
                    $st['mail_fi'] = $fi + 1;
                    $st['mail_count'] = -1;
                    $st['mail_last_uid'] = 0;
                    $st['mail_uidv'] = 0;
                }
                $st['last_activity'] = time();
                set_transient( $stateKey, $st, 7200 );
                return [ 'status' => 'inprogress', 'progress_pct' => 88, 'log' => sprintf( 'E-posta yedekleniyor (%s / %s — %d ileti)...', $safeUser, $safeFolder, (int) ( $st['mail_done'] ?? 0 ) ) ];
            }

            if ( $st['phase'] === 'finalize' ) {
                // ESKİDEN BURASI YEDEĞİ ÖLDÜRÜYORDU: SQL dökümünü ZipArchive ile eklemek
                // 1,7 GB'lık arşivin TAMAMINI yeniden yazmak demekti → hosting'in 60 sn'lik
                // istek sınırında "500 Request Timeout", her denemede aynı yerde, 8 hak da
                // yanana kadar. Akış yazıcıda ekleme arşivin sonuna yazılır (saniyeler) ve
                // sonlandırma yalnızca merkezi dizini yazar (girdi sayısıyla orantılı).
                $dbNameInZip = 'database_backup.sql.gz';
                if ( ! empty( $sqlFile ) && file_exists( $sqlFile ) && empty( $st['db_in_zip'] ) ) {
                    self::ya_chunk_db_arsive( $st, $stateKey, $sqlFile, $zipFile, $dbNameInZip );
                }

                // ── ARŞİVİ SONLANDIR ──
                // Merkezi dizin (<zip>.cd yan dosyası) arşivin sonuna yazılır + EOCD.
                // Bu adım girdi SAYISIYLA orantılıdır (baytla değil) → 70 bin dosyada bile
                // saniyeler. Yalnızca BİR kez çalışmalı: ikinci kez çağrılırsa dizin iki kez
                // yazılır ve arşiv bozulur.
                if ( empty( $st['zip_finished'] ) ) {
                    $zf = new Ya_Zip_Stream();
                    if ( ! $zf->open( $zipFile ) ) {
                        throw new \Exception( 'Arşiv sonlandırılamadı: ' . $zf->lastError );
                    }
                    // HİÇ GİRDİ YOKSA (ör. yalnız e-posta seçilmiş, ileti yok) merkezi dizin boş olur ve finish()
                    // haklı olarak reddeder → "sonlandırılamadı" yerine durumu ANLATAN not + geçerli arşiv.
                    if ( (int) @filesize( $zipFile . '.cd' ) <= 0 ) {
                        $zf->addFromString( '.yedekalma-bos.txt',
                            "Bu yedekte arsivlenecek icerik bulunamadi (secilen kapsam bos donmus olabilir).\n" );
                    }
                    $zf->addFromString( '.yedekalma-backup.json', Yedekalma_Geri_Yukleme_Yardimci::arsiv_beyani( $component ) );   // WP-3804 önek beyanı (boş-arşiv kontrolünden SONRA)
                    if ( ! $zf->finish() ) {
                        throw new \Exception( 'Arşiv sonlandırılamadı: ' . $zf->lastError );
                    }
                    $st['zip_finished'] = 1;

                    // ── BKP-102 (denetim 2026-08-16): ÜRETİLEN ARŞİVİ YÜKLEMEDEN ÖNCE DOĞRULA ──
                    // Bu eklenti ürettiği arşivi bugüne kadar HİÇ doğrulamıyordu: parçalı yolda
                    // yalnız `finish()`, doğrudan yolda yalnız `close()` + "0 dosya" kontrolü.
                    // `ya_validate_backup_file()` (CHECKCONS'lu) yazılmıştı ama YALNIZCA geri
                    // yükleme/içe aktarma ekranlarından çağrılıyordu. client_agent her iki
                    // yolda da `ya_verify_zip()` çağırıyor (CORE-006); ikizine taşınmamıştı.
                    // Panel sıfır-depolama olduğu için arşivi asla açmaz — burada yakalanmayan
                    // bozukluk ancak GERİ YÜKLEME GÜNÜ görülür. Şifrelemeden ÖNCE koşar.
                    // WP-003: damga burada YENİDEN ölçülmez — her dilimin gzip üyesi ve footer damgası
                    // `ya_chunk_gz_uye_tamam()` ile zaten ölçüldü; tam DB'yi bu 60 sn'lik istekte ikinci
                    // kez açmak finalize'ı zaman aşımına iterdi.
                    $val = self::ya_validate_backup_file( $zipFile, '', false );
                    if ( empty( $val['ok'] ) ) {
                        throw new \Exception(
                            'Üretilen arşiv doğrulanamadı: ' . ( isset( $val['error'] ) ? $val['error'] : 'bilinmeyen hata' )
                            . ' — bozuk arşiv yüklenmedi, oturum sıfırlandı.'
                        );
                    }
                    if ( ! empty( $val['strict_failed'] ) ) {
                        // Katı kip reddetti ama girdiler (baş/orta/son) gerçekten okunabildi.
                        // Teşhis izi bırak: hosting libzip'i mi, gerçek bir sınır durumu mu.
                        $st['zip_strict_failed'] = (int) $val['strict_failed'];
                    }
                    // ══ WP-702 (2026-09-03): DB'SİZ "TAM YEDEK" ÜRETİLMEZ ═════════════════
                    // Yukarıdaki `ya_chunk_db_arsive()` çağrısı DB'yi yalnız `file_exists($sqlFile)` doğruysa ekliyor; false ise
                    // blok ATLANIYOR ve hiçbir şey FIRLATILMIYORDU → arşiv veritabanısız
                    // `completed` olup saklama sayacına giriyor ve gerçekten tam olan ESKİ bir
                    // yedeği budayabiliyordu. (Dosya kaybolma yolu: `yedekalma_sweep_stale_temp()`
                    // TTL 6 sa; `keep_job_id` parçalı koşunun dosyalarını KORUMUYOR.)
                    // Doğrudan yol (`ya_build_full_zip()`, `addFile` başarısızlığı) ZATEN fail-closed — ve o yorum
                    // "parçalı yol da öyle" diye BU YOLA KEFİL OLUYORDU; ölçüldü,
                    // YANLIŞTI. `has_db` zaten üretiliyor ve atılıyordu.
                    if ( in_array( $component, [ 'all', 'db' ], true ) && empty( $val['has_db'] ) ) {
                        throw new \Exception(
                            'Arşivde veritabanı yok — veritabanı olmadan "tam yedek" üretilmez. '
                            . 'Geçici döküm dosyası kaybolmuş olabilir (hosting /tmp temizliği ya da '
                            . '6 saatlik süpürücü); oturum sıfırlandı, yedek TAMAMLANMADI.'
                        );
                    }
                }

                $st['phase'] = 'upload';
                $st['last_activity'] = time();
                set_transient( $stateKey, $st, 7200 );
                return [ 'status' => 'inprogress', 'progress_pct' => 95, 'log' => 'Arşiv sonlandırıldı, yükleme başlatılıyor.' ];
            }

            if ( $st['phase'] === 'upload' ) {
                if ( ! empty( $encPass ) ) {
                    if ( ! self::ya_enc_inplace_verified( $zipFile, $encPass ) ) {
                        throw new \Exception( 'Şifreleme/doğrulama başarısız.' );
                    }
                }

                // ── SHA-256 ARŞİV BAŞINA BİR KEZ HESAPLANIR ──
                // 'upload' fazına BİRDEN ÇOK kez girilir (bilet iste → yükle → kayıt onayı
                // bekle → ack) ve bu satır HER SEFERİNDE 7-9 GB'lık arşivin tamamını okuyup
                // özetliyordu. Paylaşımlı diskte tek geçiş dakikalar sürer; hosting isteği
                // 60 sn'de kestiği için tur asla tamamlanamıyor ve bir sonraki tur aynı özeti
                // SIFIRDAN hesaplıyordu → arşiv çoktan hazır olduğu hâlde yedek %95'te sonsuz
                // döngüye giriyordu (canlı: www.dospathermal.com, 2026-08-17).
                // Arşiv bu noktadan sonra DEĞİŞMEZ (şifreleme yukarıda, yerinde ve idempotent),
                // bu yüzden özet bir kez hesaplanıp duruma yazılır ve sonraki turlar okur.
                clearstatcache();
                if ( empty( $st['zip_checksum'] ) ) {
                    $st['zip_size']      = (int) @filesize( $zipFile );
                    $st['zip_checksum']  = hash_file( 'sha256', $zipFile );
                    $st['zip_md5']       = (string) @md5_file( $zipFile );   // BKP-802
                    $st['last_activity'] = time();
                    set_transient( $stateKey, $st, 7200 );
                }
                $size     = (int) $st['zip_size'];
                $checksum = (string) $st['zip_checksum'];

                // ACK: panel kaydı kendi içinde yazdı → oturumu kapat (panel güdümlü son adım).
                if ( ! empty( $st['await_ack'] ) ) {
                    if ( self::$ya_pd_ack ) {
                        self::ya_chunk_cleanup_temp_files( $st );
                        delete_transient( $stateKey );
                        return self::ya_ack_hatasi( $st, self::$ya_pd_ack === 2 ) ?: [ 'status' => 'completed', 'progress_pct' => 100,   // WP-452/456: ok=false gövde → error (panel kabul ettiyse completed)
                                 'backup_id' => isset( $st['pd_backup_id'] ) ? $st['pd_backup_id'] : 0 ];
                    }
                    // ── CORE-020 (modül ikizinden taşındı, 2026-08-18): GÖVDEYİ TEKRAR GÖNDER ──
                    // Burası `complete` gövdesi OLMADAN `need_complete` dönüyordu. Panel gövdesiz
                    // yanıtı görünce "modül tamamlama bilgisini göndermedi" der; iş 3 denemede
                    // tükenir ve DLQ'ya düşer. Arşiv müşterinin hedefinde SAĞLAM durur ama kayıt
                    // `failed` kalır — ve saklama kuralları `backups` satırları üzerinden
                    // çalıştığı için o dosyaya bir daha hiçbir şey erişemez: kalıcı yetim +
                    // sahte başarısızlık.
                    //
                    // ⚠ SINIF HATASI: bu düzeltme `client_agent/run.php`'de 2026-08-14'te
                    // yapılmıştı, İKİZİNE HİÇ TAŞINMADI. Sonuç: PHP modülüyle bağlı domainler
                    // düzeldi, WordPress eklentisiyle bağlı olanlar aynı hatayı yaşamaya devam
                    // etti. Canlıda ölçüldü (domain 158, dorukestetik.com.tr): ard arda beş
                    // yedek `failed`, her turda "tamamlama bilgisini göndermedi".
                    //
                    // `complete()` panel tarafında IDEMPOTENT'tir — aynı gövdeyi tekrar
                    // göndermek güvenlidir. Gövde transient'e yazıldığı için istekler
                    // arasında kaybolmaz.
                    //
                    // ── ESKİ (DÜZELTME ÖNCESİ) OTURUMLARDAN KURTULMA ──────────────────────
                    // 1.57.2'den ÖNCE yazılmış bir `await_ack` state'inde gövde YOKTUR ve
                    // yeniden kurulamaz (bilet + yükleme sonucu state'te tutulmuyordu).
                    // Bu state sonraki HER koşuyu zehirliyordu: yeni yedek başlıyor, aynı
                    // anahtardaki state'i görüyor, saniyeler içinde boş gövdeyle düşüyor —
                    // ve transient 2 saat boyunca tazelendiği için döngü kendini besliyordu.
                    // Canlıda ölçüldü (domain 158): beş ardışık `failed`, her biri ~2 sn.
                    // Kurtarılamayan oturumu TEMİZLEYİP sıfırdan başlamak, sonsuza kadar
                    // başarısız olmaktan iyidir — bedeli tek bir yeniden paketleme turudur.
                    if ( empty( $st['ack_complete'] ) ) {
                        self::ya_chunk_cleanup_temp_files( $st );
                        delete_transient( $stateKey );
                        return [ 'status' => 'error', 'progress_pct' => 0,
                                 'message' => 'Önceki yedek oturumu kayıt onayı aşamasında takılı kalmıştı '
                                            .'ve kurtarılamadı (eklenti 1.57.2 öncesinden kalma). Oturum '
                                            . 'temizlendi — yedek bir sonraki turda baştan başlayacak.' ];
                    }
                    return [ 'status' => 'need_complete', 'progress_pct' => 97,
                             'complete' => ( isset( $st['ack_complete'] ) && is_array( $st['ack_complete'] ) ) ? $st['ack_complete'] : [],
                             'extras'   => ( isset( $st['ack_extras'] ) && is_array( $st['ack_extras'] ) ) ? $st['ack_extras'] : [],
                             'backup_id' => isset( $st['pd_backup_id'] ) ? (int) $st['pd_backup_id'] : 0,
                             'log' => 'Kayıt onayı bekleniyor' ];
                }

                $res = self::ya_chunk_upload_plugin( $domain, $type, $zipFile, $size, $checksum, $component, 'zip', $st );

                // PANEL GÜDÜMLÜ AKIŞ: modül/eklenti bileti ve kaydı kendisi yapmaz; ihtiyacını
                // yanıtta bildirir, panel bir sonraki istekte karşılığını gönderir. Durum
                // transient'te tutulur ki istekler arasında kaybolmasın.
                if ( isset( $res['need'] ) && $res['need'] === 'ticket' ) {
                    return [ 'status' => 'need_ticket', 'progress_pct' => 95,
                             'meta' => isset( $res['meta'] ) ? $res['meta'] : [],
                             'log' => 'Yükleme izni bekleniyor' ];
                }
                if ( isset( $res['need'] ) && $res['need'] === 'complete' ) {
                    $st['await_ack'] = 1;
                    $st['pd_backup_id'] = isset( $res['backup_id'] ) ? $res['backup_id'] : 0;
                    // CORE-020: gövdeyi state'e YAZ. Yalnız bu istekte döndürmek yetmez —
                    // panel bu turu tamamlayamazsa (zaman aşımı, worker yeniden başlaması,
                    // deneme 2) sonraki turda gövdeyi TEKRAR göndermek zorundayız.
                    $st['ack_complete'] = isset( $res['complete'] ) && is_array( $res['complete'] ) ? $res['complete'] : [];
                    $st['ack_extras']   = isset( $res['extras'] )   && is_array( $res['extras'] )   ? $res['extras']   : [];
                    set_transient( $stateKey, $st, 2 * HOUR_IN_SECONDS );
                    return [ 'status' => 'need_complete', 'progress_pct' => 97,
                             'complete' => isset( $res['complete'] ) ? $res['complete'] : [],
                             'extras' => isset( $res['extras'] ) ? $res['extras'] : [],
                             'log' => 'Yükleme tamam, kayıt bekleniyor' ];
                }

                self::ya_chunk_cleanup_temp_files( $st );
                delete_transient( $stateKey );

                if ( $res['ok'] ) {
                    return [ 'status' => 'completed', 'progress_pct' => 100, 'backup_id' => $res['backup_id'] ];
                } else {
                    // GEREKÇE ARTIK MESAJDA: eskiden yalnız $res['error'] geçiyordu ve panelde
                    // 'Yükleme başarısız: upload_failed' görünüyordu — disk mi doldu, izin mi yok,
                    // hiç belli değildi. Domain-içi depolamada 'yükleme' müşterinin kendi diskine
                    // yazmaktır ve en olası sebep disk/kotadır; söylemek çözümü dakikaya indirir.
                    throw new \Exception( 'Yükleme başarısız: ' . $res['error']
                        . ( ! empty( $res['detail'] ) ? ' — ' . $res['detail'] : '' ) );
                }
            }

            throw new \Exception( 'Geçersiz faz.' );
        } catch ( \Throwable $e ) {
            $stClean = get_transient( $stateKey );
            if ( is_array( $stClean ) ) {
                self::ya_chunk_cleanup_temp_files( $stClean );
                if ( ! empty( $stClean['sql_file'] ) && file_exists( $stClean['sql_file'] ) ) {
                    @unlink( $stClean['sql_file'] );
                }
                if ( ! empty( $stClean['zip_file'] ) && file_exists( $stClean['zip_file'] ) ) {
                    @unlink( $stClean['zip_file'] );
                }
            }
            delete_transient( $stateKey );
            throw $e;
        }
    }
}
