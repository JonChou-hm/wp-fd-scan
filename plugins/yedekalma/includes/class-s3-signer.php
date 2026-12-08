<?php
/**
 * Yedekalma — AWS Signature V4 (S3-uyumlu) imzalayıcı, bağımsız (Composer'sız).
 *
 * Müşterinin sunucusunda çalışır; kendi S3/B2/Wasabi/R2/MinIO deposuna DOĞRUDAN
 * presigned PUT ile yükler — Yedekalma sunucusuna UĞRAMAZ (zero-data). Panelin
 * S3SignerV4'ünün eklenti-tarafı portu.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Yedekalma_S3_Signer {

    /**
     * Nesne URL'i kurar. path_style: https://endpoint/bucket/key (B2/Wasabi/MinIO uyumlu).
     * Aksi (virtual-hosted): https://bucket.host/key (AWS).
     */
    public static function build_object_url( $endpoint, $bucket, $key, $path_style = true ) {
        $endpoint = rtrim( trim( (string) $endpoint ), '/' );
        $p = wp_parse_url( $endpoint );
        $scheme = isset( $p['scheme'] ) ? $p['scheme'] : 'https';
        $host   = isset( $p['host'] ) ? $p['host'] : $endpoint;
        // Aynı istisna URL kurarken de geçerli: imzalanan host ile URL'deki host
        // birebir aynı olmalı, yoksa SigV4 tutmaz.
        $port   = self::default_port_mu( $p ) ? '' : ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
        $keyEnc = implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( (string) $key, '/' ) ) ) );
        if ( $path_style ) {
            return $scheme . '://' . $host . $port . '/' . rawurlencode( (string) $bucket ) . '/' . $keyEnc;
        }
        return $scheme . '://' . rawurlencode( (string) $bucket ) . '.' . $host . $port . '/' . $keyEnc;
    }

    /**
     * Presigned URL üretir (SigV4, SignedHeaders=host, UNSIGNED-PAYLOAD).
     * Dönen URL'e sade bir PUT (yükleme) / GET (indirme) yeterlidir.
     */
    public static function presign_url( $method, $url, $access_key, $secret_key, $region, $expires = 3600, $service = 's3' ) {
        $parts = wp_parse_url( $url );
        // QA-102 (denetim 2026-08-16): PORT KOŞULSUZ EKLENİYORDU — panelle AYRIŞMA.
        // `Host` başlığı varsayılan portu GÖSTERMEZ (http:80, https:443). Panel
        // (S3SignerV4::hostWithPort) bu istisnayı uygular, eklenti uygulamıyordu:
        // `https://hedef:443/...` verilen bir URL'de eklenti `hedef:443`i, panel `hedef`i
        // imzalıyordu → aynı yedek panelden geçip eklentiden 403 alabiliyordu.
        // `S3SignerParityTest` bunu göremiyor: yalnız portsuz amazonaws URL'leri kullanıyor.
        $host  = self::host_with_port( $parts );
        $path  = isset( $parts['path'] ) ? $parts['path'] : '/';

        $now  = gmdate( 'Ymd\THis\Z' );
        $date = gmdate( 'Ymd' );
        $credentialScope = "{$date}/{$region}/{$service}/aws4_request";
        $signedHeaders = 'host';

        $q = [
            'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential'    => "{$access_key}/{$credentialScope}",
            'X-Amz-Date'          => $now,
            'X-Amz-Expires'       => (string) $expires,
            'X-Amz-SignedHeaders' => $signedHeaders,
        ];
        ksort( $q );
        $pieces = [];
        foreach ( $q as $k => $v ) { $pieces[] = rawurlencode( $k ) . '=' . rawurlencode( $v ); }
        $canonicalQuery = implode( '&', $pieces );

        $canonicalHeaders = 'host:' . $host . "\n";
        $canonicalRequest = $method . "\n"
            . self::uri_encode( $path ) . "\n"
            . $canonicalQuery . "\n"
            . $canonicalHeaders . "\n"
            . $signedHeaders . "\n"
            . 'UNSIGNED-PAYLOAD';

        $stringToSign = "AWS4-HMAC-SHA256\n"
            . $now . "\n"
            . $credentialScope . "\n"
            . hash( 'sha256', $canonicalRequest );

        $kDate    = hash_hmac( 'sha256', $date,          'AWS4' . $secret_key, true );
        $kRegion  = hash_hmac( 'sha256', $region,        $kDate, true );
        $kService = hash_hmac( 'sha256', $service,       $kRegion, true );
        $kSigning = hash_hmac( 'sha256', 'aws4_request', $kService, true );
        $signature = hash_hmac( 'sha256', $stringToSign, $kSigning );

        return $url . '?' . $canonicalQuery . '&X-Amz-Signature=' . $signature;
    }

    /**
     * S3 path için RFC 3986 + slash korunan encoding — İDEMPOTENT.
     *
     * ══ WP-007 (denetim 2026-09-19): ÇİFT KODLAMA ═══════════════════════════════════
     * `build_object_url()` her segmenti ZATEN `rawurlencode` ediyor; burası o yolu BİR KEZ
     * DAHA kodluyordu → kanonik URI `%2520`, istek satırındaki yol `%20`. Kendi isteğiyle
     * tutmayan bir imza = `SignatureDoesNotMatch` (403). Bugün maruziyet yok (üretilen
     * anahtarlar ASCII), ama boşluk/UTF-8 taşıyan İLK anahtarda o hedefe hiçbir yedek
     * gitmez — ve müşteri bunu ancak GERİ YÜKLERKEN öğrenir.
     * ⚠ Kapı bunu göremiyordu: `S3SignerParityTest` panel ↔ eklenti AYNILIĞINI ölçüyor,
     *   AWS DOĞRULUĞUNU değil; ikisi birlikte yanlışken fark sıfırdır.
     * ⚠ `rawurldecode` önce koşar: girdi ham da gelse kodlanmış da gelse sonuç TEK KEZ
     *   kodlanmış olur. Anahtar adında LİTERAL `%20` dizgesi bulunamaz (adlar bizim
     *   ürettiğimiz `Ymd-His` + domain slug'ıdır), yani çözmenin veri kaybı riski yok.
     */
    private static function uri_encode( $path ) {
        $segments = explode( '/', (string) $path );
        $encoded  = array_map(
            function ( $s ) {
                return rawurlencode( rawurldecode( $s ) );
            },
            $segments
        );
        return implode( '/', $encoded );
    }

	/**
	 * `Host` başlığının GERÇEKTE taşıyacağı değer: konak + varsayılan OLMAYAN port.
	 * Panel tarafındaki `S3SignerV4::hostWithPort()` ile birebir aynı kural.
	 *
	 * @param array $parts wp_parse_url() çıktısı
	 * @return string
	 */
	private static function host_with_port( $parts ) {
		$host = isset( $parts['host'] ) ? $parts['host'] : '';
		if ( ! self::default_port_mu( $parts ) && isset( $parts['port'] ) ) {
			$host .= ':' . (int) $parts['port'];
		}
		return $host;
	}

	/** Port, şemanın varsayılanı mı (http:80 / https:443)? Varsayılansa `Host`'ta görünmez. */
	private static function default_port_mu( $parts ) {
		if ( ! isset( $parts['port'] ) ) { return true; }
		$port   = (int) $parts['port'];
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
		return ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port );
	}
}
