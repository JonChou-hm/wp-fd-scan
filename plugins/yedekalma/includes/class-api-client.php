<?php
/**
 * Yedekalma API HTTP istemcisi.
 * Yedekalma SaaS uçlarına Bearer token ile istek atar.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Api_Client {

    /** @var Yedekalma_Auth */
    private $auth;

    /** @var string */
    private $base_url;

    public function __construct( Yedekalma_Auth $auth ) {
        $this->auth = $auth;
        $opt        = get_option( YEDEKALMA_OPTION_KEY, [] );
        // WP-606 (denetim 2026-08-29): sema kapisi OKUMA tarafinda TEK yerde. Eskiden
        // depolanmis `http://` bir taban oldugu gibi kullaniliyor ve `Authorization: Bearer`
        // DUZ METIN gidiyordu (WP-915 yalniz YAZMAYI engelliyordu).
        $this->base_url = ya_api_base( $opt );
    }

    public function get( $path, $query = [], $opts = [] ) {
        return $this->request( 'GET', $path, null, $query, $opts );
    }

    public function post( $path, $body = [], $opts = [] ) {
        return $this->request( 'POST', $path, $body, [], $opts );
    }

    public function delete( $path ) {
        return $this->request( 'DELETE', $path );
    }

    /**
     * HTTP istek yapar.
     *
     * @param array $opts Çağrı-başına seçenekler: ['timeout' => saniye]. Egress-engelli/yavaş
     *                    hostta sayfayı bloklamamak için bazı çağrılar kısa timeout ister.
     * @return array { ok:bool, code:int, body:array, error?:string }
     */
    private function request( $method, $path, $body = null, $query = [], $opts = [] ) {
        $token = $this->auth->get_token();
        if ( empty( $token ) ) {
            return [ 'ok' => false, 'code' => 0, 'body' => [], 'error' => __( 'API token belirlenmemiş.', 'yedekalma' ) ];
        }

        // EGRESS/KESİNTİ KORUMASI: yedekalma.com'a yakın zamanda ulaşılamadıysa (cURL timeout/
        // bağlanamadı) 3 dk boyunca AĞ DENEMEDEN hızlı-başarısız dön. Aksi halde egress-engelli
        // hostta HER admin sayfası (kontrol paneli, yedekler…) outbound çağrıda 10sn'ye kadar
        // donuyordu. $opts['force']=true ile atlanır (kullanıcı elle "bağlan" derse).
        if ( empty( $opts['force'] ) && get_transient( 'yedekalma_api_unreachable' ) ) {
            return [ 'ok' => false, 'code' => 0, 'body' => [], 'error' => __( 'Yedekalma sunucusuna şu an ulaşılamıyor (kısa süre sonra yeniden denenecek).', 'yedekalma' ) ];
        }

        $url = $this->base_url . $path;
        if ( ! empty( $query ) ) {
            $url = add_query_arg( $query, $url );
        }

        $args = [
            'method'  => $method,
            'timeout' => isset( $opts['timeout'] ) ? max( 1, (int) $opts['timeout'] ) : 10,
            'headers' => [
                'Authorization'      => 'Bearer ' . $token,
                'Content-Type'       => 'application/json',
                'Accept'             => 'application/json',
                'X-Plugin-Version'   => YEDEKALMA_VERSION,
                'X-Plugin-Platform'  => 'wordpress',
                'X-WP-Version'       => get_bloginfo( 'version' ),
                'X-Site-URL'         => site_url(),
                'User-Agent'         => 'Yedekalma-WP-Plugin/' . YEDEKALMA_VERSION,
            ],
            'sslverify' => true,
        ];

        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            Yedekalma_Logger::log( 'API request error: ' . $response->get_error_message() . ' [' . $method . ' ' . $url . ']' );
            // Ağ-seviyesi hata (timeout/bağlanamadı) → 3 dk "ulaşılamaz" işareti koy ki sonraki
            // sayfa yüklemeleri ağ denemeden hızlı-başarısız dönsün (egress-engelli hostta donma yok).
            set_transient( 'yedekalma_api_unreachable', 1, 3 * MINUTE_IN_SECONDS );
            return [
                'ok'    => false,
                'code'  => 0,
                'body'  => [],
                'error' => $response->get_error_message(),
            ];
        }

        // HTTP yanıtı geldi (2xx olmasa bile ağ çalışıyor) → "ulaşılamaz" işaretini kaldır.
        delete_transient( 'yedekalma_api_unreachable' );

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $body = json_decode( $raw, true );
        if ( ! is_array( $body ) ) $body = [];

        Yedekalma_Logger::log( "[{$method} {$path}] {$code}" );

        return [
            'ok'   => ( $code >= 200 && $code < 300 ),
            'code' => $code,
            'body' => $body,
        ];
    }
}
