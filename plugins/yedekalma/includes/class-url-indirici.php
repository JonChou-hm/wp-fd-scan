<?php
/**
 * ══ GERİ YÜKLEME / DOĞRULAMA İNDİRİCİSİ — WP-451 · WP-454 (denetim 2026-10-15) ═══════════
 *
 * NEDEN AYRI DOSYA: `class-rest-bridge.php` küçültme planı altındadır (ARCH-010); kardeş
 * yardımcılar (`class-arsiv-yardimci.php`, `class-parcali-yukleme.php`) gibi bu da köprüden
 * ayrı birimde yaşar. Köprü bu dosyayı KENDİSİ yükler ve `ya_url_download()` buraya devreder.
 *
 * ── TARİHÇE ──────────────────────────────────────────────────────────────────────────────
 * ≤1.68.0: tek istek (`timeout 7200`), kopunca SIFIRDAN; 2 saati aşan arşiv hiç inmiyordu.
 * 1.68.1 (STO-103): 64 MiB'lık `Range: bytes=a-b` PENCERELERİ — her pencere AYRI bir HTTP
 *   isteğiydi. Bilet bir kez basılıyor (`RestoreChainBuilder`), Alıcı Modül imzayı HER
 *   istekte ±600 sn ile, Google Drive erişim jetonunu ~1 saatle doğruluyor → uzun arşivde
 *   sonraki pencereler 403 alıyor, kod 3 kez deneyip `false` dönüyordu (WP-451, gerileme).
 *   Toplam `/*` bildirilip arşiv pencerenin tam katıysa son istek 416 → yine `false` (WP-454).
 *
 * ── ŞİMDİ ────────────────────────────────────────────────────────────────────────────────
 *   1. İLK istek Range'SİZ, açık uçlu TEK AKIŞ ve DOĞRUDAN hedefe yazar: kimlik/bilet yalnız
 *      bir kez doğrulanır (1.68.0'ın davranışı, WP-504 uzunluk kuralıyla).
 *   2. Akış koparsa (WP_Error ya da `Content-Length`ten kısa gövde) elde ne varsa KORUNUR ve
 *      `Range: bytes=<ofset>-` ile DEVAM edilir. Devam gövdesi `.rng` yan dosyasına iner;
 *      YALNIZ 206 + `Content-Range` başı tam ofset ise hedefe eklenir (yanlış yere ekleme yok).
 *   3. 401/403 YENİDEN DENENMEZ: bilet/jeton reddedildi → `$hata = 'ticket_expired'`;
 *      çağıran panele `download_failed` yerine bu kodu iletir (sebep ayrı görünsün).
 *   4. WP-454: toplam bilinmiyorken devam isteği 416 alırsa ve elde veri varsa "bitti".
 *
 * SSRF (değişmedi): her hop `ya_url_vet` (köprüden enjekte edilir) + vetlenen IP'ye
 * CURLOPT_RESOLVE pinleme + `redirection=0`; çapraz host'ta kimlik `dl_baslik_soy` ile soyulur.
 * Modül ikizi `client_agent/restore.php` aynı riski taşıyor (rapor WP-451, ayrı grup).
 *
 * PHP 7.4 / WP 5.8 uyumlu.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Url_Indirici {

    /** Son `indir()` çağrısının ayrı sonuç kodu: '' ya da 'ticket_expired'. */
    public static $hata = '';
    /** `$hata` doluyken insan okur gerekçe (panelde `detail` olarak görünür). */
    public static $detay = '';

    /** Ardışık ilerlemesiz deneme tavanı (kopma/5xx). İlerleme olunca sayaç sıfırlanır. */
    const DENEME = 3;
    /** Bir indirmenin toplam istek tavanı — bayt bayt besleyen bir sunucuda sonsuz döngü olmasın. */
    const ISTEK_TAVANI = 200;

    /**
     * @param string   $url
     * @param array    $headers  "Ad: değer" satırları (panelin gönderdiği biçim)
     * @param string   $dest
     * @param callable $vet      function(string $url): array{host,ip,port}|false — köprünün SSRF kapısı
     * @return bool
     */
    public static function indir( $url, $headers, $dest, $vet ) {
        self::$hata = ''; self::$detay = '';
        if ( $url === '' ) return false;
        $assoc = [];
        foreach ( (array) $headers as $h ) {
            $parts = explode( ':', (string) $h, 2 );
            if ( count( $parts ) === 2 ) { $assoc[ trim( $parts[0] ) ] = trim( $parts[1] ); }
        }
        $rng = $dest . '.rng';
        @unlink( $dest ); @unlink( $rng );
        $ofset = 0; $toplam = -1; $hata = 0;
        for ( $n = 0; $n < self::ISTEK_TAVANI; $n++ ) {
            $devam = $ofset > 0;
            $r = self::istek( $url, $assoc, $devam ? $rng : $dest, $ofset, $vet );
            clearstatcache();
            if ( ! empty( $r['son'] ) ) { @unlink( $rng ); return false; }   // SSRF reddi / bozuk yönlendirme
            if ( $r['kod'] === 401 || $r['kod'] === 403 ) {
                // WP-451: kimlik reddi YENİDEN DENENMEZ — aynı bilet aynı cevabı alır.
                @unlink( $rng );
                self::$hata = 'ticket_expired';
                self::$detay = 'İndirme hedefi kimliği/bileti reddetti (HTTP ' . $r['kod'] . ', '
                    . ( $devam ? $ofset . ' bayt indirildikten sonra' : 'ilk istekte' )
                    . ') — bilet süresi dolmuş olabilir; işlemi yeniden başlatın.';
                return false;
            }
            if ( ! $devam ) {
                // İLK İSTEK: gövde doğrudan hedefe aktı (Range yok → ofset belirsizliği yok).
                $got = (int) @filesize( $dest );
                if ( empty( $r['kopma'] ) ) {
                    if ( $r['kod'] < 200 || $r['kod'] >= 300 ) { @unlink( $dest ); return false; }
                    if ( $r['uzunluk'] < 0 || $got === $r['uzunluk'] ) { return $got > 22; }   // WP-504 kuralı
                    if ( $got > $r['uzunluk'] ) { return false; }                            // şişmiş aktarım
                    $toplam = $r['uzunluk'];   // kısa gövde: bağlantı sessizce kapandı → devam
                }
                if ( $got > 0 ) { $ofset = $got; $hata = 0; continue; }
            } elseif ( $r['kod'] === 416 ) {
                // WP-454: sunucu "bu ofsetten sonrası yok" diyor. Toplam biliniyorsa ona, bilinmiyorsa
                // elde veri olmasına göre karar ver (bütünlüğü çağıranın SHA-256/yapısal kapısı ölçer).
                @unlink( $rng );
                $t = $toplam >= 0 ? $toplam : $r['aralik'][2];
                return $t >= 0 ? ( $ofset === $t && $ofset > 22 ) : $ofset > 22;
            } elseif ( $r['kod'] === 200 && empty( $r['kopma'] ) ) {
                // Sunucu Range'i yok saydı → TAM gövde `.rng`ye indi: eski kurallarla doğrula, yerine koy.
                $got = (int) @filesize( $rng );
                if ( ( $r['uzunluk'] < 0 || $got === $r['uzunluk'] ) && $got > 22 && @rename( $rng, $dest ) ) { return true; }
            } elseif ( $r['kod'] === 206 && empty( $r['kopma'] ) ) {
                $got = (int) @filesize( $rng );
                list( $basla, $bitis, $t ) = $r['aralik'];
                if ( $basla === $ofset && $got > 0 && $got === ( $bitis - $basla + 1 ) && self::ekle( $rng, $dest, $ofset, $got ) ) {
                    $ofset += $got; $hata = 0;
                    if ( $t >= 0 ) { $toplam = $t; }
                    if ( $toplam >= 0 && $ofset >= $toplam ) { return $ofset === $toplam && $ofset > 22; }
                    continue;   // toplam `/*`: bir istek daha — 416 "bitti" der (WP-454)
                }
            }
            // Buraya düşen: kopma (devam isteğinde gövde DOĞRULANAMAZ → atılır), 5xx, yanlış aralık.
            @unlink( $rng );
            if ( ++$hata > self::DENEME ) { return false; }
            if ( function_exists( 'sleep' ) ) { @sleep( 2 ); }
        }
        @unlink( $rng );
        return false;
    }

    /**
     * Tek istek (yönlendirmeler elle, her hop vetlenir). `$ofset > 0` ise açık uçlu Range.
     * @return array{kod:int,kopma?:bool,son?:bool,uzunluk?:int,aralik?:array}
     */
    private static function istek( $url, $assoc, $dosya, $ofset, $vet ) {
        for ( $hop = 0; $hop <= 6; $hop++ ) {
            $v = call_user_func( $vet, $url );
            if ( $v === false ) return [ 'kod' => 0, 'son' => true ];
            $hdr = $assoc;
            if ( $ofset > 0 ) { $hdr['Range'] = 'bytes=' . (int) $ofset . '-'; }
            // GÜVENLİK (D5): DNS-rebind TOCTOU — vetlenen IP'yi curl'e PİNLE (SNI/sertifika host adında kalır).
            $ya_pin = function( $handle ) use ( $v ) {
                if ( defined( 'CURLOPT_RESOLVE' ) ) {
                    curl_setopt( $handle, CURLOPT_RESOLVE, array( $v['host'] . ':' . $v['port'] . ':' . $v['ip'] ) );
                }
            };
            add_action( 'http_api_curl', $ya_pin );
            $response = wp_remote_get( $url, [ 'timeout' => 7200, 'stream' => true, 'filename' => $dosya,
                'headers' => $hdr, 'sslverify' => true, 'redirection' => 0 ] );
            remove_action( 'http_api_curl', $ya_pin );
            if ( is_wp_error( $response ) ) return [ 'kod' => 0, 'kopma' => true ];
            $kod = (int) wp_remote_retrieve_response_code( $response );
            if ( $kod >= 300 && $kod < 400 ) {
                @unlink( $dosya );
                $loc = wp_remote_retrieve_header( $response, 'location' );
                if ( $loc === '' || $loc === null ) return [ 'kod' => $kod, 'son' => true ];
                $yeni = is_array( $loc ) ? end( $loc ) : $loc;
                $assoc = Yedekalma_Rest_Guard::dl_baslik_soy( $assoc, $url, $yeni ); // WP-009
                $url = $yeni; continue;
            }
            return [ 'kod' => $kod, 'uzunluk' => self::uzunluk( $response ), 'aralik' => self::aralik( $response ) ];
        }
        return [ 'kod' => 0, 'son' => true ];   // çok fazla yönlendirme
    }

    /** `Content-Length` (sıkıştırılmış gövdede -1: diskteki açılmış hâldir, tel uzunluğu ölçü değil). */
    private static function uzunluk( $response ) {
        $cenc = wp_remote_retrieve_header( $response, 'content-encoding' );
        if ( is_array( $cenc ) ) { $cenc = end( $cenc ); }
        $cenc = strtolower( trim( (string) $cenc ) );
        if ( $cenc !== '' && $cenc !== 'identity' ) return -1;
        $clen = wp_remote_retrieve_header( $response, 'content-length' );
        if ( is_array( $clen ) ) { $clen = end( $clen ); }
        return ( $clen === '' || $clen === null ) ? -1 : (int) $clen;
    }

    // `Content-Range` → [başla, bitiş, toplam]; bilinmeyen alan -1 (416'nın "bytes */N" biçimi dahil).
    private static function aralik( $response ) {
        $cr = wp_remote_retrieve_header( $response, 'content-range' );
        if ( is_array( $cr ) ) { $cr = end( $cr ); }
        if ( preg_match( '#bytes\s+(\d+)-(\d+)/(\d+|\*)#i', (string) $cr, $m ) ) {
            return [ (int) $m[1], (int) $m[2], $m[3] === '*' ? -1 : (int) $m[3] ];
        }
        if ( preg_match( '#bytes\s+\*/(\d+)#i', (string) $cr, $m ) ) { return [ -1, -1, (int) $m[1] ]; }
        return [ -1, -1, -1 ];
    }

    /** `.rng`yi hedefin sonuna ekler; kısa eklemede (disk dolu) hedefi ofsete geri keser. */
    private static function ekle( $rng, $dest, $ofset, $got ) {
        $in = @fopen( $rng, 'rb' ); $out = @fopen( $dest, 'ab' );
        $yazilan = ( $in && $out ) ? (int) stream_copy_to_stream( $in, $out ) : -1;
        if ( $in ) { fclose( $in ); } if ( $out ) { fclose( $out ); }
        @unlink( $rng );
        if ( $yazilan === $got ) return true;
        $fh = @fopen( $dest, 'r+' ); if ( $fh ) { @ftruncate( $fh, $ofset ); fclose( $fh ); }
        return false;
    }
}
