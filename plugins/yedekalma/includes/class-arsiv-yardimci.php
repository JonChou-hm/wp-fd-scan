<?php
/**
 * ══ ARŞİV YARDIMCILARI — WP-3002 · WP-3003 · WP-3005 (denetim 2026-09-30) ═══════════
 *
 * NEDEN AYRI DOSYA: `class-rest-bridge.php` küçültme planı altındadır (ARCH-010). Kardeş
 * dosyaların (`class-rest-guard.php`, `class-db-extra.php`) başlığındaki kural aynen
 * geçerli: yeni davranış köprüye yığılmaz, hedeflenen birime yazılır. Köprü bu dosyayı
 * KENDİSİ yükler (bkz. köprünün başı).
 *
 * ÜÇ İŞ:
 *   1. `/dl` ucunun ÖZET ve ARALIK işleri (WP-3002) — modül ikizi
 *      `client_agent/download.php` VER-108 ile aynı karar: özet her istekte DEĞİL, bir
 *      kez hesaplanır; `Range` onurlandırılır.
 *   2. Parçalı DB dökümünün gzip ÜYE doğrulaması (WP-3003) — modül ikizi `run.php`
 *      "TAMAMLANMA DAMGASI OKUNUR" bloğunun karşılığı.
 *   3. Döküm başlığındaki karakter kümesi (WP-3005).
 *   4. Geri yükleme yardımcıları (denetim 2026-10-08): döküm damgası satır başında mı (WP-4006) ·
 *      `__ek_dizin__/` reddi (RST-4001) · mkdir öncesi en derin mevcut ata (RST-4007) ·
 *      parçalı yedek dilimler arası sürüyor mu (WP-4001).
 *
 * PHP 7.4 / WP 5.8 uyumlu: `inflate_init` 7.0+, `inflate_get_status/read_len` 7.2+.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Arsiv_Yardimci {

    /** md5 başlığının gönderildiği üst sınır (VER-001'den beri; modül ikiziyle aynı). */
    const MD5_TAVANI = 2147483648;   // 2 GiB

    /**
     * Özeti hiç kaydı olmayan (eski) arşiv için ARALIK isteğinde bile bir kez hesaplanıp
     * kaydedilebileceği sınır. Üstünde ARALIK isteği asla tam okuma yapmaz — WP-3002'nin
     * kendisi: 1,6-1,8 GB'lık soğuk arşivin md5'i panelin 15 sn'lik yoklamasını aşıyordu.
     */
    const TEMBEL_MD5_TAVANI = 134217728;   // 128 MiB

    // ── 1) /dl: ÖZET ─────────────────────────────────────────────────────────────────

    /**
     * Jeton defteri kaydına eklenecek özet alanları. Özet, ÜRETİM ANINDA zaten hesaplanan
     * değerdir (BKP-802: `$st['zip_md5']` / doğrudan yolda `self::$ya_md5`) — `/dl`
     * bunu okuduğunda sıfır G/Ç ile başlık gönderir.
     *
     * Boyut + mtime birlikte saklanır: arşiv aynı adla yeniden yazılırsa özet BAYATLAR ve
     * kullanılmaz (bayat özet = sahte `integrity_size_mismatch` = sağlam yedek "bozuk").
     *
     * @return array Boş dizi = özet yok/geçersiz (kayda hiçbir şey eklenmez).
     */
    public static function md5_alanlari( $path, $md5 ) {
        $md5 = strtolower( trim( (string) $md5 ) );
        if ( ! preg_match( '/^[0-9a-f]{32}$/', $md5 ) ) { return []; }
        clearstatcache( true, $path );
        $boy = @filesize( $path );
        $mt  = @filemtime( $path );
        if ( false === $boy || false === $mt || $boy <= 0 ) { return []; }
        return [ 'md5' => $md5, 'md5_boy' => (int) $boy, 'md5_mt' => (int) $mt ];
    }

    /** Jeton tazelenirken (dl-renew) özet alanları yeni kayda TAŞINIR. */
    public static function md5_tasi( $kayit ) {
        if ( ! is_array( $kayit ) || empty( $kayit['md5'] ) ) { return []; }
        return [
            'md5'     => (string) $kayit['md5'],
            'md5_boy' => isset( $kayit['md5_boy'] ) ? (int) $kayit['md5_boy'] : 0,
            'md5_mt'  => isset( $kayit['md5_mt'] ) ? (int) $kayit['md5_mt'] : 0,
        ];
    }

    /**
     * Kayıttaki özet BU dosyaya mı ait? Boyut VE mtime tutmalı; tutmuyorsa boş dize
     * ("md5 yok" — panel boyuta düşer; "md5 tuttu/tutmadı" DEĞİL).
     */
    public static function md5_kayitli( $kayit, $path ) {
        if ( ! is_array( $kayit ) || empty( $kayit['md5'] ) ) { return ''; }
        $md5 = strtolower( (string) $kayit['md5'] );
        if ( ! preg_match( '/^[0-9a-f]{32}$/', $md5 ) ) { return ''; }
        clearstatcache( true, $path );
        if ( (int) @filesize( $path ) !== (int) ( isset( $kayit['md5_boy'] ) ? $kayit['md5_boy'] : -1 ) ) { return ''; }
        if ( (int) @filemtime( $path ) !== (int) ( isset( $kayit['md5_mt'] ) ? $kayit['md5_mt'] : -1 ) ) { return ''; }
        return $md5;
    }

    /**
     * Hesaplanan özeti deftere yaz (best-effort). Defter YENİDEN okunur ki aynı anda
     * üretilen bir jeton ezilmesin; jeton bu arada düşmüşse hiçbir şey yazılmaz.
     */
    public static function md5_deftere_yaz( $token, $path, $md5 ) {
        $alan = self::md5_alanlari( $path, $md5 );
        if ( ! $alan ) { return; }
        $map = get_option( 'yedekalma_dl_tokens', [] );
        if ( ! is_array( $map ) || ! isset( $map[ $token ] ) || ! is_array( $map[ $token ] ) ) { return; }
        $map[ $token ] = array_merge( $map[ $token ], $alan );
        update_option( 'yedekalma_dl_tokens', $map, false );
    }

    // ── 1) /dl: ARALIK ────────────────────────────────────────────────────────────────

    /**
     * `Range` başlığını çöz. Modül ikizi (`download.php` VER-108/2) ile AYNI kurallar:
     * yalnız TEK aralık; ayrıştırılamayan başlık REDDEDİLMEZ, YOK SAYILIR (RFC 9110 §14.2).
     *
     * @return array|null|false  [bas, son] = 206 · null = tam dosya (200) · false = 416
     */
    public static function aralik_coz( $ham, $boy ) {
        $ham = trim( (string) $ham );
        $boy = (int) $boy;
        if ( '' === $ham || $boy <= 0 ) { return null; }
        if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', $ham, $m ) || ( '' === $m[1] && '' === $m[2] ) ) { return null; }
        if ( '' === $m[1] ) {
            $n = (int) $m[2];                                  // "bytes=-N" → SON N bayt
            if ( $n <= 0 ) { return false; }
            return [ $n >= $boy ? 0 : $boy - $n, $boy - 1 ];
        }
        $bas = (int) $m[1];
        $son = '' === $m[2] ? $boy - 1 : (int) $m[2];
        if ( $son > $boy - 1 ) { $son = $boy - 1; }
        if ( $bas > $son || $bas >= $boy ) { return false; }
        return [ $bas, $son ];
    }

    /**
     * Dosyanın [bas, son] aralığını akıt. `$hesapla` ise AKITILAN baytların md5'i aynı
     * geçişte hesaplanır (ikinci bir tam okuma YOK) ve yalnız aralık EKSİKSİZ gittiyse
     * döner — yarım kalan akışın özeti dosyanın özeti değildir.
     *
     * @return string md5 (yalnız $hesapla ve tam akış) ya da boş dize
     */
    public static function akit( $path, $bas, $son, $hesapla = false ) {
        $fp = @fopen( $path, 'rb' );
        if ( ! $fp ) { return ''; }
        if ( $bas > 0 ) { @fseek( $fp, $bas ); }
        $kalan = $son - $bas + 1;
        $ctx   = $hesapla ? hash_init( 'md5' ) : null;
        while ( $kalan > 0 && ! feof( $fp ) ) {
            $parca = fread( $fp, (int) min( 262144, $kalan ) );
            if ( false === $parca || '' === $parca ) { break; }
            if ( $ctx ) { hash_update( $ctx, $parca ); }
            echo $parca;   // phpcs:ignore WordPress.Security.EscapeOutput -- ikili arşiv
            $kalan -= strlen( $parca );
            if ( function_exists( 'connection_aborted' ) && connection_aborted() ) { break; }
        }
        fclose( $fp );
        return ( $ctx && 0 === $kalan ) ? hash_final( $ctx ) : '';
    }

    // ── 2) GZIP ÜYE DOĞRULAMASI ──────────────────────────────────────────────────────

    /**
     * Dosyanın [bas, son) bayt aralığı TEK ve EKSİKSİZ bir gzip üyesi mi?
     *
     * Parçalı dökümde her dilim `.sql.gz`'ye yeni bir üye ekler. Dilim `gzclose`
     * edemeden öldüyse ya da disk dolup `gzwrite` kısmi yazdıysa aralık KESİK bir üye
     * taşır; sonraki dilim onun ARKASINA eklerse zlib okuyucu kesik üyede durur ve
     * dökümün geri kalanına (damga dahil) hiç ulaşamaz. Burada yalnız BU dilimin yazdığı
     * aralık açılır — tüm akışı her dilimde yeniden okumak (modül ikizinin footer'daki
     * tek geçişi) kaynak-limitli hostingte tam da kaçındığımız ağır istek olurdu.
     *
     * Bellek güvenli: açılan veri atılır, yalnız son 4 KB tutulur (damga araması için).
     *
     * @return array{ok:?bool,kuyruk:string}  ok=null → ÖLÇEMEDİM (inflate yok); temiz DEĞİL.
     */
    public static function gz_uye_dogrula( $path, $bas, $son ) {
        if ( ! function_exists( 'inflate_init' ) || ! function_exists( 'inflate_get_status' )
             || ! function_exists( 'inflate_get_read_len' ) ) {
            return [ 'ok' => null, 'kuyruk' => '' ];
        }
        $uzunluk = (int) $son - (int) $bas;
        if ( $uzunluk <= 0 ) { return [ 'ok' => false, 'kuyruk' => '' ]; }   // üye YAZILMAMIŞ
        $fp = @fopen( $path, 'rb' );
        if ( ! $fp ) { return [ 'ok' => false, 'kuyruk' => '' ]; }
        @fseek( $fp, (int) $bas );
        $ctx = @inflate_init( ZLIB_ENCODING_GZIP );
        if ( ! $ctx ) { fclose( $fp ); return [ 'ok' => null, 'kuyruk' => '' ]; }
        $kuyruk = '';
        $okunan = 0;
        while ( $okunan < $uzunluk ) {
            $ham = fread( $fp, (int) min( 262144, $uzunluk - $okunan ) );
            if ( false === $ham || '' === $ham ) { break; }
            $okunan += strlen( $ham );
            $cik = @inflate_add( $ctx, $ham, $okunan >= $uzunluk ? ZLIB_FINISH : ZLIB_SYNC_FLUSH );
            if ( false === $cik ) { fclose( $fp ); return [ 'ok' => false, 'kuyruk' => $kuyruk ]; }
            $kuyruk = substr( $kuyruk . $cik, -4096 );
        }
        fclose( $fp );
        // İKİ KOŞUL BİRLİKTE: akış sonu görüldü (kesik değil) VE aralığın TAMAMI bu tek
        // üyeye aitti (arkasında ikinci/yarım bir üye ya da çöp yok).
        $ok = ( $okunan === $uzunluk )
           && ( ZLIB_STREAM_END === inflate_get_status( $ctx ) )
           && ( (int) inflate_get_read_len( $ctx ) === $uzunluk );
        return [ 'ok' => $ok, 'kuyruk' => $kuyruk ];
    }

    /**
     * Tüm `.sql.gz` akışını baştan sona oku ve son 4 KB'ta damgayı ara — modül ikizinin
     * (`run.php`) birebir karşılığı. Üye doğrulaması ÖLÇEMEDİĞİNDE (inflate yok) yedek yol.
     */
    public static function gz_damga_var( $path ) {
        // zlib yoksa damga OKUNAMAZ: "yok" (false) dönülür — fail-closed; `@gzopen` tanımsız
        // fonksiyonun fatal'ini ENGELLEMEZ (check-disabled-fn).
        if ( ! function_exists( 'gzopen' ) ) { return false; }
        $gz = @gzopen( $path, 'rb' );
        if ( ! $gz ) { return false; }
        $kuyruk = '';
        while ( ! gzeof( $gz ) ) {
            $c = gzread( $gz, 262144 );
            if ( false === $c || '' === $c ) { break; }
            $kuyruk = substr( $kuyruk . $c, -4096 );
        }
        gzclose( $gz );
        // WP-104 (denetim 2026-10-14): damga yalnız SATIR BAŞINDA sayılır (WP-005/WP-4006 kuralı).
        return self::dump_damga_satirda_mi( "\n" . $kuyruk );
    }

    /**
     * Tek istekte yazılmış `.sql.gz` (tek üye) eksiksiz mi ve damgayı taşıyor mu?
     * Üye doğrulaması ölçemezse (inflate yok) tam geçişli damga aramasına düşer.
     */
    public static function gz_dokum_tamam( $path ) {
        clearstatcache( true, $path );
        $v = self::gz_uye_dogrula( $path, 0, (int) @filesize( $path ) );
        if ( null === $v['ok'] ) { return self::gz_damga_var( $path ); }
        return $v['ok'] && self::dump_damga_satirda_mi( "\n" . $v['kuyruk'] );   // WP-104: satır başı kuralı
    }

    /**
     * WP-003 (denetim 2026-10-12): düz `.sql` döküm (tek istek) eksiksiz mi? Dosya KAPANDIKTAN sonra
     * son 4 KB geri okunur ve damga SATIR BAŞINDA aranır (WP-4006 kuralı). `.gz` dalının
     * (`gz_dokum_tamam`) düz metin karşılığı.
     */
    public static function duz_dokum_tamam( $path ) {
        clearstatcache( true, $path );
        $boy = (int) @filesize( $path );
        if ( $boy <= 0 ) { return false; }
        $fp = @fopen( $path, 'rb' );
        if ( ! $fp ) { return false; }
        $bas = max( 0, $boy - 4096 );
        if ( $bas > 0 ) { @fseek( $fp, $bas ); }
        $kuyruk = (string) @fread( $fp, 4096 );
        fclose( $fp );
        // Pencere satır ortasından başlıyorsa ilk (yarım) satır bağlam sayılmaz.
        $on = ( 0 === $bas ) ? "\n" : '';
        return self::dump_damga_satirda_mi( $on . $kuyruk );
    }

    /**
     * WP-003 sınıf kardeşi (denetim 2026-10-12): `ya_validate_backup_file` DB'yi yalnız ADIYLA
     * sayıyordu. Bu, döküm AKIŞINI (zip girdisi ya da dosya) okuyup damgayı satır başında arar.
     * `$gz` ise akış çoklu-üyeli gzip olabilir (parçalı döküm her dilimde üye ekler): her üye sonunda
     * bağlam yeniden kurulur. Ham okuma 8 KB'lık dilimlerle yapılır — açılan veri en fazla ~8 MB/dilim
     * (sıkıştırma bombası belleği şişirmesin). Damga bulununca durur.
     *
     * @param resource $fp
     * @return array{damga:?bool,bayt:int} damga=null → ÖLÇEMEDİM (inflate yok); temiz DEĞİL.
     */
    public static function akis_damgali( $fp, $gz ) {
        if ( $gz && ( ! function_exists( 'inflate_init' ) || ! function_exists( 'inflate_get_status' )
                      || ! function_exists( 'inflate_get_read_len' ) ) ) {
            return [ 'damga' => null, 'bayt' => 0 ];
        }
        $ctx = $gz ? @inflate_init( ZLIB_ENCODING_GZIP ) : null;
        if ( $gz && ! $ctx ) { return [ 'damga' => null, 'bayt' => 0 ]; }
        $girdi = 0; $kuyruk = "\n"; $bayt = 0; $bozuk = false;   // ilk parçanın başı = satır başı
        $bas = '';   // WP-1883: açılan ilk 1 KB — kimin dökümü (Yedekalma başlığı) ölçülür
        while ( ! $bozuk && is_resource( $fp ) && ! feof( $fp ) ) {
            $ham = fread( $fp, 8192 );
            if ( false === $ham || '' === $ham ) { break; }
            $parcalar = $gz ? [] : [ $ham ];
            $buf = $gz ? $ham : '';
            while ( '' !== $buf ) {
                $girdi += strlen( $buf );
                $cik = @inflate_add( $ctx, $buf, ZLIB_SYNC_FLUSH );
                if ( false === $cik ) { $bozuk = true; break; }   // bozuk akış: açılan kısım yine taranır
                if ( '' !== $cik ) { $parcalar[] = $cik; }
                $artik = 0;
                if ( ZLIB_STREAM_END === inflate_get_status( $ctx ) ) {
                    $artik = $girdi - (int) inflate_get_read_len( $ctx );
                    $ctx   = @inflate_init( ZLIB_ENCODING_GZIP );   // sonraki üye
                    $girdi = 0;
                    if ( ! $ctx ) { return [ 'damga' => null, 'bayt' => $bayt ]; }
                }
                $buf = $artik > 0 ? substr( $buf, -$artik ) : '';
            }
            foreach ( $parcalar as $p ) {
                if ( strlen( $bas ) < 1024 ) { $bas .= substr( $p, 0, 1024 - strlen( $bas ) ); }
                $bayt += strlen( $p );
                // WP-005 ile aynı kural: önceki parçanın 4 KB kuyruğu sınırdaki satırı örter.
                if ( self::dump_damga_satirda_mi( $kuyruk . $p ) ) { return [ 'damga' => true, 'bayt' => $bayt ]; }
                $kuyruk = substr( $kuyruk . $p, -4096 );
            }
        }
        if ( $gz && $girdi > 0 ) { $bozuk = true; }   // son üye kapanmadı: akış KESİK
        return [ 'damga' => false, 'bayt' => $bayt, 'bozuk' => $bozuk, 'bas' => $bas ];
    }

    /**
     * `akis_damgali` sonucu "EKSİK döküm" mü? Geri yüklemeyle AYNI eşik (`ya_import_sql[gz]`):
     * 2 KB altındaki damgasız (eski) döküm reddedilmez; açılamayan gzip her boyutta eksiktir.
     */
    public static function dokum_eksik_mi( $r ) {
        return false === $r['damga'] && ( ! empty( $r['bozuk'] ) || (int) $r['bayt'] > 2048 );
    }

    /**
     * WP-003: düz/gzip döküm DOSYASI eksik mi (damga satır başında yok)? Ölçülemezse false.
     * WP-1883: `$bas` dökümün açılan ilk 1 KB'ını döndürür (`dokum_eksik_hatasi` metni için).
     */
    public static function dosya_dokum_eksik( $path, $gz, &$bas = null ) {
        $fp = @fopen( $path, 'rb' );
        if ( ! $fp ) { return true; }
        $r = self::akis_damgali( $fp, $gz );
        fclose( $fp );
        $bas = isset( $r['bas'] ) ? (string) $r['bas'] : null;
        return self::dokum_eksik_mi( $r );
    }

    /**
     * ══ WP-1883 (denetim 2026-10-18): DAMGASIZ DÖKÜM ≠ "YARIM YEDEK" ══
     * Tamamlanma damgasını (`YEDEKALMA_DUMP_COMPLETE`) yalnız Yedekalma yazar; mysqldump
     * (`-- Dump completed on`) ve phpMyAdmin dökümleri onu hiç taşımaz. Hepsi aynı metinle
     * "EKSİK … yedek geçersiz" diye reddediliyordu — sağlam bir yabancı döküme "bozuk"
     * deniyordu (readme de "elinizdeki .sql'i geri yükleyin" diyordu). Ayrım dökümün BAŞINDAN
     * yapılır: Yedekalma'nın her yazıcısı ilk satıra `-- Yedekalma …` başlığı koyar (eklenti
     * `-- Yedekalma WP DB dump`, modül `-- Yedekalma Auto-Generated SQL Dump` /
     * `-- Yedekalma chunked DB dump`). Başlık VARSA damgasızlık gerçekten yarım Yedekalma
     * dökümüdür (eski metin); YOKSA sebep "bu döküm Yedekalma ile alınmamış olabilir"dir.
     * Baş ölçülemediyse (`null`) eski metin kalır — yalnız kanıtla daraltılır.
     */
    public static function yedekalma_dokum_basligi_mi( $bas ) {
        return (bool) preg_match( '/(?:^|\n)[ \t]*-- Yedekalma /', substr( (string) $bas, 0, 1024 ) );
    }

    /** WP-1883: `ya_import_sqlgz` ön taraması damga bulamadı — başlığa göre gerekçe (tek ifade uygulanmadı). */
    public static function on_tarama_damgasiz_hatasi( $bas ) {
        if ( ! self::yedekalma_dokum_basligi_mi( $bas ) ) {
            return [ 'ok' => false, 'statements' => 0, 'foreign_dump' => true,
                     'error' => 'Yedekalma tamamlanma damgası yok — bu döküm Yedekalma ile alınmamış olabilir; veritabanına HİÇBİR ifade uygulanmadı' ];
        }
        return [ 'ok' => false, 'statements' => 0,
                 'error' => 'eksik/bozuk yedek: tamamlanma işareti yok — veritabanına HİÇBİR ifade uygulanmadı' ];
    }

    public static function dokum_eksik_hatasi( $ad, $bas = null ) {
        if ( null !== $bas && ! self::yedekalma_dokum_basligi_mi( $bas ) ) {
            /* translators: %s: archive entry or file name */
            return [ 'ok' => false, 'db_complete' => false, 'foreign_dump' => true, 'error' => sprintf( __( 'Yedekalma tamamlanma damgası yok: %s — bu döküm Yedekalma ile alınmamış olabilir. Eklenti yalnız Yedekalma ile alınmış .sql/.sql.gz dökümlerini geri yükler.', 'yedekalma' ), $ad ) ];
        }
        /* translators: %s: archive entry or file name */
        return [ 'ok' => false, 'db_complete' => false, 'error' => sprintf( __( 'Veritabanı dökümü EKSİK (tamamlanma damgası yok): %s — yedek geçersiz.', 'yedekalma' ), $ad ) ];
    }

    /**
     * WP-007 (denetim 2026-10-12): HAM döküm/arşiv yazan yollar (wp-admin, WP-Cron, Pro) için dizin.
     * `ya_temp_dir()`in son kademesi `get_temp_dir()` WordPress'te WP_CONTENT_DIR'e düşebilir —
     * web kökü altında sertleştirilmemiş klasör (nginx `.htaccess` okumaz). Oraya ham döküm YAZILMAZ.
     */
    public static function ham_dokum_dizini() {
        $d = Yedekalma_Rest_Bridge::ya_temp_dir();
        $r = realpath( $d );
        if ( false !== $r && '.tmp' !== basename( $r ) ) {
            foreach ( [ defined( 'ABSPATH' ) ? realpath( ABSPATH ) : false, defined( 'WP_CONTENT_DIR' ) ? realpath( WP_CONTENT_DIR ) : false ] as $k ) {
                if ( $k && 0 === strpos( rtrim( $r, '/' ) . '/', rtrim( $k, '/' ) . '/' ) ) {
                    throw new \Exception( __( 'Geçici dizin web kökü altında ve korumasız (yedek klasörünün .tmp alt dizini yazılamıyor) — ham veritabanı dökümü oraya yazılmaz. Yükleme klasörünün yazma iznini kontrol edin.', 'yedekalma' ) );
                }
            }
        }
        return $d;
    }

    /**
     * WP-103 (denetim 2026-10-14): `ya_tempfile()` korumasız dizinde FALSE döner. Ham döküm yolu
     * çiftinden biri yoksa üretilmiş olanı siler ve gerekçeyi döndürür; '' = ikisi de hazır.
     * Parçasız (ep_direct_backup) ve parçalı (ya_chunk_run_plugin) yol AYNI kararı buradan alır.
     */
    public static function gecici_yol_hatasi( array $yollar, $hata ) {
        if ( ! in_array( false, $yollar, true ) && ! in_array( '', $yollar, true ) ) { return ''; }
        foreach ( $yollar as $y ) { if ( $y && @is_file( $y ) ) { @unlink( $y ); } }
        return '' !== (string) $hata ? (string) $hata : 'geçici dosya oluşturulamadı';
    }

    /** WP-007: geçici adlara eklenen tahmin edilemez belirteç (iş kimliği = time() tek başına tahmin edilir). */
    public static function tmp_belirtec() {
        return function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : md5( uniqid( (string) mt_rand(), true ) );
    }

    /**
     * Arşivdeki KANONİK veritabanı girdileri (`database_backup.sql[.gz]`, `veritabani/*.sql[.gz]` —
     * geri yüklemenin okuduğu adlar) damgalı mı? Okunamayan girdi sonucu değiştirmez (ölçülemedi).
     *
     * @return string '' = eksik yok · aksi hâlde ilk eksik girdinin adı
     */
    public static function zip_eksik_dokum( $zip, &$bas = null ) {
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $nm = (string) $zip->getNameIndex( $i );
            if ( ! preg_match( '#^(database_backup|veritabani/.+)\.sql(\.gz)?$#i', $nm ) ) { continue; }
            $s = @$zip->getStream( $nm );
            if ( ! $s ) { continue; }
            $r = self::akis_damgali( $s, '.gz' === strtolower( substr( $nm, -3 ) ) );
            fclose( $s );
            if ( self::dokum_eksik_mi( $r ) ) { $bas = isset( $r['bas'] ) ? (string) $r['bas'] : null; return $nm; }   // WP-1883
        }
        return '';
    }

    /**
     * Önceki dilimin DOĞRULANMIŞ sonundan sonra kalan baytları kırp (sert öldürülen dilimin
     * kesik üyesi). Durum (`db_ti`, `db_last_pk`, sayaçlar) yalnız doğrulanmış sonla BİRLİKTE
     * kaydedildiği için kırpılan kuyruk, durumun zaten "yazılmadı" saydığı veridir —
     * kırpıp devam etmek tam olarak doğru kaldığı yerdir.
     *
     * @return string 'ok' · 'kirpildi' · 'kucuk' (dosya doğrulanmış sondan KISA: kaldığı
     *                yerden devam EDİLEMEZ, çağıran dökümü baştan almalı) · 'kirpilamadi'
     */
    public static function gz_kuyruk_kirp( $path, $dogru_son ) {
        clearstatcache( true, $path );
        $boy = @filesize( $path );
        if ( false === $boy ) { return 'kucuk'; }
        if ( (int) $boy === (int) $dogru_son ) { return 'ok'; }
        if ( (int) $boy < (int) $dogru_son ) { return 'kucuk'; }
        $fp = @fopen( $path, 'r+b' );
        if ( ! $fp ) { return 'kirpilamadi'; }
        $ok = @ftruncate( $fp, (int) $dogru_son );
        fclose( $fp );
        clearstatcache( true, $path );
        return ( $ok && (int) @filesize( $path ) === (int) $dogru_son ) ? 'kirpildi' : 'kirpilamadi';
    }

    // ── 3) DÖKÜM BAŞLIĞI: KARAKTER KÜMESİ ────────────────────────────────────────────

    /**
     * Dökümün `SET NAMES` değeri, satırların GERÇEKTEN okunduğu bağlantının sonuç karakter
     * kümesidir (WP-3005). Eskiden sabit `utf8mb4` yazılıyordu; `DB_CHARSET` boş/`latin1`
     * olan eski kurulumda baytlar latin1 okunup geri yüklemede utf8mb4 diye yorumlanıyor
     * ve sessizce BOZULUYORDU. Başlık okuma ile aynı kümeyi söyleyince gidiş-dönüş
     * bayt-bayt aynıdır (sütun kümeleri `CREATE TABLE` ile taşınır).
     *
     * Ölçülemezse (sorgu düştü / NULL / beklenmedik değer) ESKİ davranış: `utf8mb4`.
     */
    public static function dump_karakter_kumesi( $db ) {
        $cs = '';
        if ( is_object( $db ) && method_exists( $db, 'get_var' ) ) {
            $cs = strtolower( trim( (string) $db->get_var( 'SELECT @@character_set_results' ) ) );
        }
        return preg_match( '/^[a-z0-9_]{2,32}$/', $cs ) ? $cs : 'utf8mb4';
    }

    // ── 4) GERİ YÜKLEME YARDIMCILARI (denetim 2026-10-08) ─────────────────────────────

    /**
     * WP-4006: tamamlanma damgası yalnız SATIR BAŞINDAKİ `--` yorumunda sayılır; veri içinde geçen
     * metin kesik bir dökümü "tamam" gösteremez (ön tarama serbest arıyordu → DROP/CREATE canlı
     * DB'ye uygulanıyordu). Çağıran metnin başına `\n` koyar. Modül ikizi: `client_agent/ya_sql.php`.
     */
    public static function dump_damga_satirda_mi( $metin ) {
        return (bool) preg_match( '/\n[ \t]*--[^\n]{0,64}YEDEKALMA_DUMP_COMPLETE/', (string) $metin );
    }

    /**
     * RST-4001 (1): `__ek_dizin__/` = modülün (≥ 1.40.0) site kökü DIŞI ek klasörü; WP'de karşılığı
     * yok. Tanınmazsa `<ABSPATH>/__ek_dizin__/…` olarak yazılır → müşterinin BİLEREK web kökü
     * dışında tuttuğu dosyalar herkese açık olur. Panel kapısı (`Restore\EkDizinKapisi`) böyle bir
     * arşivi WP hedefine göndermez; bu ikinci uçtur. Sessiz değil: `failed` + gerekçe (modül ikizi
     * `ya_ek_tanimsiz_say` ile aynı alanlar). true = girdi YAZILMAYACAK.
     */
    /**
     * RST-3350 (denetim 2026-10-28): arşivin dosya ÖNEK düzeni — arşiv başına BİR kez tespit.
     * Yazma döngüsü `#^(dosya|files|dosyalar)/#i` önekini KOŞULSUZ soyuyordu; eklentinin kendi
     * arşivleri ÖNEKSİZDİR → kökünde gerçek `files/` dizini olan sitede `files/x` köke `x` olarak
     * yazılıyordu. Kural modül ikiziyle (`ya_restore_onek_duzeni`, restore.php) BİREBİR:
     * `.yedekalma-backup.json` `component` beyanı yetkilidir (`all` → `dosya/`); beyan yoksa site
     * girdilerinin TAMAMI tek bir `dosya/`·`files/`·`dosyalar/` önekinin altındaysa o önek soyulur.
     * Harf DUYARLI (eski `/i` ikizden ayrışıyordu). Silme listesine UYGULANMAZ (daima köke göreli).
     *
     * @return string '' | 'dosya/' | 'files/' | 'dosyalar/'
     */
    public static function onek_duzeni( $zip ) {
        $metaRaw = $zip->getFromName( '.yedekalma-backup.json' );
        $meta    = ( $metaRaw !== false ) ? json_decode( (string) $metaRaw, true ) : null;
        if ( is_array( $meta ) && in_array( (string) ( isset( $meta['component'] ) ? $meta['component'] : '' ), array( 'all', 'files', 'db', 'email' ), true ) ) {
            return ( (string) $meta['component'] === 'all' ) ? 'dosya/' : '';   // BEYAN > SEZGİ
        }
        $onek = '';
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $n = ltrim( str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) ), '/' );
            if ( $n === '' || substr( $n, -1 ) === '/' ) { continue; }
            if ( strpos( $n, 'veritabani/' ) === 0 || strpos( $n, 'eposta/' ) === 0 ) { continue; }
            if ( in_array( $n, array( 'database_backup.sql', 'database_backup.sql.gz', 'database.sql', 'database.sql.gz',
                                      '.yedekalma-incremental.json', '.yedekalma-backup.json' ), true ) ) { continue; }
            if ( ! preg_match( '#^(dosya|files|dosyalar)/#', $n, $m ) ) { return ''; }   // kökte site girdisi → öneksiz
            if ( $onek === '' ) { $onek = $m[1] . '/'; }
            elseif ( $onek !== $m[1] . '/' ) { return ''; }                         // karışık önek → gerçek dizinler
        }
        return $onek;
    }

    public static function ek_dizin_reddet( array &$res, $rel ) {
        if ( stripos( (string) $rel, '__ek_dizin__/' ) !== 0 ) { return false; }
        $res['files']['failed'] = ( isset( $res['files']['failed'] ) ? $res['files']['failed'] : 0 ) + 1;
        $res['files']['ek_dizin_tanimsiz'] = ( isset( $res['files']['ek_dizin_tanimsiz'] ) ? $res['files']['ek_dizin_tanimsiz'] : 0 ) + 1;
        if ( ! isset( $res['files']['ek_dizin_tanimsiz_list'] ) ) { $res['files']['ek_dizin_tanimsiz_list'] = array(); }
        if ( count( $res['files']['ek_dizin_tanimsiz_list'] ) < 20 ) { $res['files']['ek_dizin_tanimsiz_list'][] = (string) $rel; }
        $res['partial'] = true;
        $res['partial_reason'] = 'site kökü dışındaki ek klasör dosyaları WordPress eklentisiyle geri yüklenemez '
            . '(yalnız Yedekalma modülü ≥ 1.41.0) — web köküne açılmadı.';
        return true;
    }

    /**
     * RST-4007: `wp_mkdir_p` hapis kontrolünden ÖNCE koşuyordu — kök dışını gösteren bağlı bir ara
     * dizinden geçen yol kök DIŞINDA boş dizin yaratabiliyordu. Çağıran önce MEVCUT en derin atanın
     * `realpath`ini köklere karşı denetler; yeni yaratılacak ara dizinler bağ olamaz.
     * Modül ikizi: `client_agent/ya_ek_dizin.php` → `ya_restore_ata_hapiste_mi()`.
     *
     * @return string|false en derin mevcut atanın realpath'i
     */
    public static function mevcut_ata( $dir ) {
        $d = (string) $dir;
        while ( ! @file_exists( $d ) ) {
            $ust = dirname( $d );
            if ( $ust === $d ) { return false; }
            $d = $ust;
        }
        return realpath( $d );
    }

    /**
     * WP-4001: panel güdümlü parçalı yedekte flock yalnız bir dilim isteği SÜRERKEN tutulur;
     * dilimler arası kilit BOŞTUR, tek kanıt durum transient'inin `last_activity` damgasıdır
     * (bitişte silinir). Yedek BAŞLATAN yollar bunu soruyordu, geri YÜKLEYEN iki yol sormuyordu →
     * hiçbir anı temsil etmeyen bir arşiv "tamamlandı" damgası alabiliyordu. İki uç da buradan sorar.
     */
    public static function parcali_yedek_suruyor_mu() {
        if ( ! class_exists( 'Yedekalma_Auth' ) || ! method_exists( 'Yedekalma_Auth', 'get_token' ) ) { return false; }
        $token = ( new Yedekalma_Auth() )->get_token();
        if ( ! $token ) { return false; }
        $st = get_transient( 'yedekalma_chk_' . substr( md5( $token ), 0, 20 ) );
        return is_array( $st ) && ! empty( $st['last_activity'] ) && ( time() - (int) $st['last_activity'] ) < 15 * MINUTE_IN_SECONDS;
    }

    // ── 1.67.0 ENC-001: YEDEK ŞİFRELEME ZORUNLULUĞU ──────────────────────────────────
    // Panel bu sitede şifrelemeyi açtıysa gövdede `backup_encryption_required` + hesabın
    // PBKDF2 doğrulayıcısı gelir (PAROLA DEĞİL — sunucuda parola yok). Parola yalnız bu sitede
    // (wp_options, AUTH_KEY ile şifreli) durur. Zorunlu + parola yok/eşleşmiyor → arşiv HİÇ
    // üretilmez; yedek şifresiz gönderilmez (fail-closed).

    /**
     * '' (geç) | 'ENC_SITE_KEY_MISSING' | 'ENC_SITE_KEY_MISMATCH'.
     * Modül ikizi: `client_agent/ya_encryption.php` → `ya_enc_politika_kodu()` (check-twin-parity — gövde BİREBİR).
     */
    public static function enc_politika_kodu( $gerekli, $parola, $dogrulayici ) {
        if (!$gerekli) { return ''; }
        $parola = (string) $parola;
        if ($parola === '') { return 'ENC_SITE_KEY_MISSING'; }
        $p = explode('$', (string) $dogrulayici);
        if (count($p) !== 4 || $p[0] !== 'pbkdf2') { return ''; }
        $tur = (int) $p[1];
        $tuz = base64_decode($p[2], true);
        $ozet = base64_decode($p[3], true);
        if ($tur < 10000 || $tur > 2000000 || !is_string($tuz) || $tuz === '' || !is_string($ozet) || strlen($ozet) < 16) { return ''; }
        $hesap = hash_pbkdf2('sha256', $parola, $tuz, $tur, strlen($ozet), true);
        return hash_equals($ozet, $hesap) ? '' : 'ENC_SITE_KEY_MISMATCH';
    }

    /**
     * ENC-105 (denetim 2026-10-14): ANAHTAR KİMLİĞİ — panelin `App\\Support\\AnahtarKimligi::uret()` ile
     * BİREBİR (PBKDF2-SHA256 210 000 tur, tuz = etiket + parola SAHİBİNİN kullanıcı kimliği, `v2`+14 hex).
     * Eskiden `substr(sha256(parola),0,16)` (tuzsuz, hızlı) idi. Sahip bilinmiyorsa eski şema (panel okur).
     * Modül ikizi: `client_agent/ya_encryption.php` → `ya_enc_anahtar_kimligi()` (check-twin-parity — gövde BİREBİR).
     * @return string|null parola boşsa null
     */
    public static function anahtar_kimligi( $parola, $sahipId ) {
        $parola = (string) $parola;
        $sahipId = (int) $sahipId;
        if ($parola === '') { return null; }
        if ($sahipId <= 0) { return substr(hash('sha256', $parola), 0, 16); }
        return 'v2' . bin2hex(hash_pbkdf2('sha256', $parola, 'yedekalma/anahtar-kimligi/v2:u' . $sahipId, 210000, 7, true));
    }

    /** ENC-105: panel gövdesindeki parola sahibi (`backup_encryption_owner_id`) — SON BİLİNEN değer olarak saklanır. */
    public static function enc_sahip_kaydet( $body ) {
        $sahip = ( is_array( $body ) && isset( $body['backup_encryption_owner_id'] ) ) ? (int) $body['backup_encryption_owner_id'] : 0;
        if ( $sahip <= 0 || ! function_exists( 'get_option' ) ) { return; }
        if ( (int) get_option( 'yedekalma_enc_sahip', 0 ) !== $sahip ) { update_option( 'yedekalma_enc_sahip', $sahip, false ); }
    }

    /** ENC-105: v2 tuzu için parola sahibi; bilinmiyorsa 0 (→ eski şema). */
    public static function enc_sahip() {
        return function_exists( 'get_option' ) ? (int) get_option( 'yedekalma_enc_sahip', 0 ) : 0;
    }

    /** Kod → müşteri metni (panel kodu görüp kendi dört dilli kanonik metnine çevirir). */
    public static function enc_politika_mesaji( $kod ) {
        if ( 'ENC_SITE_KEY_MISMATCH' === $kod ) {
            return 'Bu eklentiye girilen şifreleme parolası hesabınızdaki şifreleme parolasıyla eşleşmiyor. '
                . 'Panelden geri yükleyemeyeceğiniz bir yedek üretilmesin diye yedek durduruldu. (Kod: ENC_SITE_KEY_MISMATCH)';
        }
        return 'Bu sitede yedek şifreleme açık ama eklentiye şifreleme parolası girilmemiş. Yedek şifresiz '
            . 'GÖNDERİLMEDİ ve durduruldu. Parolayı Yedekalma eklentisinin ayarlarına girin. (Kod: ENC_SITE_KEY_MISSING)';
    }

    /**
     * Panel gövdesine göre kapı. null = geç; dizi = döndürülecek HATA gövdesi
     * (`retriable:false` → panel kalıcı sayar). `$parola` null ise yerel parola okunur.
     */
    public static function enc_kapi_govdesi( $body, $parola = null ) {
        $body = is_array( $body ) ? $body : [];
        self::enc_sahip_kaydet( $body );   // ENC-105: zorunluluktan BAĞIMSIZ (parola zorunlu olmadan da girilmiş olabilir)
        if ( empty( $body['backup_encryption_required'] ) ) { return null; }
        if ( null === $parola ) {
            try { $parola = ( new Yedekalma_Auth() )->get_passphrase(); } catch ( \Throwable $e ) { $parola = ''; }
        }
        $kod = self::enc_politika_kodu( true, (string) $parola,
            isset( $body['backup_encryption_verifier'] ) ? (string) $body['backup_encryption_verifier'] : '' );
        if ( '' === $kod ) { return null; }
        return [ 'status' => 'error', 'ok' => false, 'error' => $kod, 'error_code' => $kod, 'retriable' => false,
                 'progress_pct' => 0, 'message' => self::enc_politika_mesaji( $kod ) ];
    }

    /**
     * ══ WP-1882 (denetim 2026-10-18): "ÖLÇEMEDİM" KARARI SÜZÜLMEMİŞ ADAYLARLA VERİLİR ══
     * `ya_local_backup_roots()` adayları `realpath() !== false && is_dir()` ile SÜZER. Uploads
     * (ya da üstü) aranamıyorsa realpath izin yüzünden `false` döner ve kök listeden DÜŞER; taban
     * `''` ise liste zaten `[]`. `/dl` ve `/dl-renew` bu süzülmüş listeyi `dl_olculemedi_mi()`'ye
     * verdiği için "ölçemedim" yine KANITLI "yok" (404/410 → panelde `missing` + kayıp postası)
     * oluyordu — WP-1602'nin kapatmak istediği sınıf kök düzeyinde açıktı.
     *
     * Bu yüzden HAM aday yollar döner (realpath YOK, varlık süzgeci YOK). Taban çözülemediyse
     * `[]` döner — `dl_olculemedi_mi([])` bunu "ölçemedim" sayar. `ya_local_backup_roots()` da
     * bu listeyi süzerek üretir (aday kümesi TEK kaynaktan).
     * ⚠ Okuma/yazma için DEĞİL (hapis testi realpath ister) — yalnız yokluk kararı için.
     *
     * @param string $uploadsBase `ya_uploads_basedir()[0]`
     * @return string[] `<uploads>/<klasör>` mutlak aday yollar (benzersiz, süzülmemiş)
     */
    public static function yedek_kok_adaylari( $uploadsBase ) {
        if ( '' === (string) $uploadsBase ) { return []; }
        $adlar = [];
        if ( function_exists( 'yedekalma_local_backup_dirname' ) ) {
            $adlar[] = yedekalma_local_backup_dirname();
        }
        $adlar[] = 'yedekalma-backups';   // 1.x eski sabit ad (yalnız OKUMA için)
        $adaylar = [];
        foreach ( $adlar as $ad ) {
            if ( ! is_string( $ad ) || $ad === '' ) { continue; }
            $yol = rtrim( (string) $uploadsBase, '/' ) . '/' . $ad;
            if ( ! in_array( $yol, $adaylar, true ) ) { $adaylar[] = $yol; }
        }
        return $adaylar;
    }

    /**
     * ══ WP-1602 (denetim 2026-10-15): "YOK" İLE "ÖLÇEMEDİM" AYRI — AGT-580'İN ÜÇÜNCÜ KOPYASI ══
     * `/dl` ve `/dl-renew` yokluk kararını `realpath()` + `is_file()` ile veriyordu; `realpath()`
     * yoldaki bir ara dizinde arama (x) izni yoksa da `false` döner. Panel 404 "bulunamadi"yı
     * KANITLI `missing` sayar → sağlam yedek "kayıp" damgası yer, müşteriye kayıp postası gider,
     * geri yükleme kapanır. Modül (`client_agent/download.php::ya_dl_olculemedi`, AGT-580) ve
     * alıcı (`ya_r_arsiv_coz`, BKP-455) bu ayrımı yapıyordu; eklenti atlanmıştı.
     *
     * Bir kök için "ölçemedim": kök var ama okunamıyor/aranamıyor · `rel`deki bir ara dizin
     * aranamıyor · yol VAR ama dosya olarak görünmüyor (ör. kök dışına çözülen bağ). Ara dizin
     * gerçekten yoksa o kök "yok" der; HİÇBİR kök ölçemedim demiyorsa sonuç kanıtlı "yok"tur.
     * İkiz parite: `check-twin-parity.mjs` ORTAK_KALIPLAR "yokluk kararı".
     *
     * WP-1882 (denetim 2026-10-18): kökler SÜZÜLMEMİŞ adaylardır (`ya_local_backup_root_adaylari`).
     * Süzülmüş liste (`ya_local_backup_roots`) aranamayan kökü baştan düşürüyor, taban `''` iken
     * `[]` oluyordu → "ölçemedim" kanıtlı "yok"a dönüyordu. İki kural eklendi:
     *   · aday listesi BOŞ = ölçülecek kök yok = ölçemedim (taban çözülemedi);
     *   · kök görünmüyorsa en yakın VAR olan ata aranabiliyor mu sorulur — uploads'ta (x) izni
     *     yoksa `is_dir(kök)` izin yüzünden false döner; bu "yok" DEĞİLDİR.
     *
     * @param string[] $koklar `ya_local_backup_root_adaylari()` (süzülmemiş)
     * @param string   $rel    `ya_safe_rel()` ile temizlenmiş göreli yol
     */
    public static function dl_olculemedi_mi( array $koklar, $rel ) {
        $ara = function ( $d ) { return DIRECTORY_SEPARATOR === '\\' || @is_executable( $d ); };
        $rel = (string) $rel;
        if ( empty( $koklar ) ) { return true; }   // WP-1882: taban yok → ölçülecek kök yok
        foreach ( $koklar as $kok ) {
            $kok = rtrim( (string) $kok, '/' );
            if ( '' === $kok ) { return true; }   // WP-1882: boş aday = çözülemeyen taban
            if ( ! @is_dir( $kok ) ) {
                if ( @file_exists( $kok ) ) { return true; }
                // WP-1882: kök görünmüyor — en yakın görünen ata ARANABİLİYOR mu?
                $ata = $kok;
                while ( true ) {
                    $ust = dirname( $ata );
                    if ( $ust === $ata || '' === $ust || '.' === $ust ) { break; }
                    $ata = $ust;
                    if ( @is_dir( $ata ) ) {
                        if ( ! $ara( $ata ) ) { return true; }
                        break;
                    }
                    if ( @file_exists( $ata ) ) { return true; }
                }
                continue;
            }
            if ( @scandir( $kok ) === false || ! $ara( $kok ) ) { return true; }
            if ( '' === $rel ) { continue; }
            $seg = explode( '/', $rel );
            array_pop( $seg );
            $d = $kok;
            $yok = false;
            foreach ( $seg as $s ) {
                if ( ! $ara( $d ) ) { return true; }
                $d .= '/' . $s;
                if ( ! @is_dir( $d ) ) { $yok = true; break; }
            }
            if ( $yok ) { continue; }
            if ( ! $ara( $d ) || @file_exists( $kok . '/' . $rel ) ) { return true; }
        }
        return false;
    }

    /**
     * ══ RST-1621 (denetim 2026-10-15): KÖK DÖKÜM DÜŞTÜYSE DOSYA ADIMINA GEÇİLMEZ ══
     * `ya_apply_zip()` eskiden DB sonucuna bakmadan dosya döngüsüne geçiyordu: veritabanı yarım
     * ya da hiç geri yüklenmemişken tema/eklenti/yükleme dosyaları yedekteki eski hâline
     * yazılıyor, yeni şema + eski kod yan yana kalıyordu (karışık site). Artık `db_import_failed`
     * istisnası RST-511'in TEK çıkışına gider: sonraki katmanlar ve ek DB'ler uygulanmaz, DB'ye
     * dokunulduğu için korunan option'lar geri yazılır; bu gövde `db` ayrıntısını taşır.
     *
     * RST-1881 (denetim 2026-10-18): aynı çıkış artık düz `.sql`/`.sql.gz` katmanından ve EK
     * veritabanlarından (`$res['db_extra']`) da gelir. Hata kaynağı kök döküm sağlamsa düşen ek
     * DB'dir. Metin katmana göre: `$li > 0`'da ÖNCEKİ katmanlar siteye YAZILMIŞTIR — "dosyalara
     * dokunulmadı" demek yalan olurdu (yalnız BU katmanın dosyalarına dokunulmadı).
     *
     * @param array $res `ya_apply_zip()` sonucu (kök döküm `$res['db']`, ek DB'ler `$res['db_extra']`)
     * @param int   $li  katman sırası
     */
    public static function db_import_hatasi( array $res, $li ) {
        $db  = ( isset( $res['db'] ) && is_array( $res['db'] ) ) ? $res['db'] : [];
        $neden = ( $db && empty( $db['ok'] ) && isset( $db['error'] ) ) ? (string) $db['error'] : '';
        $ekDb  = '';
        // WP-2081: dusenin ARKASINDA hic denenmeyen ek DB'ler (`skipped`) — neden onlardan okunmaz.
        $uygulanmadi = 0;
        foreach ( ( isset( $res['db_extra'] ) && is_array( $res['db_extra'] ) ) ? $res['db_extra'] : [] as $x ) {
            if ( is_array( $x ) && empty( $x['ok'] ) && ! empty( $x['skipped'] ) ) { $uygulanmadi++; }
        }
        if ( '' === $neden && ! empty( $res['db_extra'] ) && is_array( $res['db_extra'] ) ) {
            foreach ( array_reverse( $res['db_extra'] ) as $x ) {
                if ( is_array( $x ) && empty( $x['ok'] ) && empty( $x['skipped'] ) ) {
                    $ekDb  = isset( $x['db'] ) ? (string) $x['db'] : '?';
                    $neden = isset( $x['error'] ) ? (string) $x['error'] : '?';
                    break;
                }
            }
        }
        if ( '' === $neden ) { $neden = '?'; }
        $out = [ 'ok' => false, 'error' => 'db_import_failed', 'layer' => (int) $li, 'db' => $db ];
        if ( isset( $res['db_extra'] ) ) { $out['db_extra'] = $res['db_extra']; }
        $ne = 'Veritabanı' . ( '' !== $ekDb ? ' (' . $ekDb . ')' : '' ) . ' geri yüklenemedi (' . $neden . '); '
            . ( $uygulanmadi > 0 ? $uygulanmadi . ' veritabanı daha UYGULANMADI (eski hâlinde kaldı); ' : '' );
        $out['detail'] = (int) $li > 0
            ? $ne . 'bu katmanın dosyalarına dokunulmadı ve sonraki katmanlar uygulanmadı, ama ÖNCEKİ katmanlar '
                  . 'siteye YAZILDI — site karışık durumda olabilir. Veritabanı kısmen uygulanmış olabilir — '
                  . 'sorunu giderip geri yüklemeyi baştan tekrarlayın.'
            : $ne . 'bu yedeğin site DOSYALARINA DOKUNULMADI. Veritabanı kısmen uygulanmış olabilir — '
                  . 'sorunu giderip geri yüklemeyi tekrarlayın.';
        return $out;
    }

    /**
     * RST-1620 (denetim 2026-10-15): yerel katmanın geçici kopyasına taşınacak uzantı.
     * `tempnam()` uzantısızdır; doğrulayıcı düz SQL'i YALNIZ `.sql` uzantısından tanır (sihirli
     * baytı yok) ve `ya_apply_zip()` düz-SQL dalını bu uzantıdan seçer. Diğer türler sihirli
     * baytla (`PK`, `1f8b`, `YAENC`) tanındığı için uzantısız kalır — eski davranış. Eskiden
     * ön denetimi (özgün adla) geçen `.sql`, uzantısız kopyada `Desteklenmeyen dosya türü` ile
     * düşüyor; geçseydi bile `ZipArchive::open()` → 'zip açılamadı' (readme vaadi ölüydü).
     */
    public static function katman_uzantisi( $layer ) {
        $yol = ( is_array( $layer ) && isset( $layer['local_file'] ) ) ? (string) $layer['local_file'] : '';
        return ( '' !== $yol && 'sql' === strtolower( (string) pathinfo( $yol, PATHINFO_EXTENSION ) ) ) ? '.sql' : '';
    }

    /**
     * ══ RST-1622 (denetim 2026-10-15): İÇE AKTARILAN ARŞİVİN TÜRÜ İÇERİKTEN ══
     * Eskiden ADDAKİ `db`/`mysql`/`files` alt dizgesinden çıkarılıyordu: `sandbox-tam.zip`,
     * `dbmedikal.com.zip` gibi TAM arşivler `db` sayılıyor, arayüz dosya geri yüklemesini
     * kapatıyordu. Kural: doğrulayıcının ölçtüğü içerik (`has_db`/`has_files`); ölçülemiyorsa
     * (şifreli/doğrulanamadı) uzantı — `.sql`/`.gz` → `db`, aksi `all` (en geniş: sunucu
     * `mode=db && !has_db`yi zaten reddeder). Ad sezgisi YOK — geri eklemeyin.
     *
     * @param array|mixed $val `ya_validate_backup_file()` sonucu
     * @param string      $ext küçük harf uzantı
     * @return string all|db|files
     */
    public static function ice_aktarma_turu( $val, $ext ) {
        $ext = strtolower( (string) $ext );
        $val = is_array( $val ) ? $val : [];
        $tur = ( ! empty( $val['ok'] ) && isset( $val['type'] ) ) ? (string) $val['type'] : '';
        if ( 'zip' === $tur ) {
            $db    = ! empty( $val['has_db'] );
            $dosya = ! empty( $val['has_files'] );
            if ( $db && ! $dosya ) { return 'db'; }
            if ( $dosya && ! $db ) { return 'files'; }
            return 'all';
        }
        if ( 'gz' === $tur || 'sql' === $tur ) { return 'db'; }
        return ( 'sql' === $ext || 'gz' === $ext ) ? 'db' : 'all';
    }

    /**
     * ══ LOGIC-2241 (denetim 2026-10-22): wp-admin yedeğinin dosya LİSTESİ okunur + doğrulanır ══
     * Liste silinir/okunamazsa eski kod `$files=[]` alıp `$fi>=$total` ile EKSİK arşivi
     * "tamamlandı" sayıyordu. Init'te sayılan `total` ile birebir değilse null (çağıran DURUR).
     * `touch`: 6 saatlik süpürücü yalnız mtime'a bakar — SÜREN işin listesi/dökümü silinmesin.
     *
     * @return array|null
     */
    public static function yedek_listesi_oku( $listFile, $beklenen, $sqlTmp = '' ) {
        $files = json_decode( (string) @file_get_contents( $listFile ), true );
        if ( ! is_array( $files ) || ( null !== $beklenen && count( $files ) !== (int) $beklenen ) ) { return null; }
        @touch( $listFile );
        if ( '' !== (string) $sqlTmp && file_exists( $sqlTmp ) ) { @touch( $sqlTmp ); }
        return $files;
    }
}
