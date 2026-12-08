<?php
/**
 * Endpoint AJAX que grava o consentimento na tabela de auditoria.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Recebe e persiste os registros de consentimento.
 */
final class WLCM_Ajax {

	/** Nome da action do admin-ajax.php (também usado como action do nonce). */
	public const ACTION = 'wlcm_save_consent';

	/** Status aceitos para cada categoria. */
	private const ALLOWED_STATUS = array( 'granted', 'denied' );

	/**
	 * Registra o endpoint para visitantes logados e anônimos.
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Valida a requisição e insere o registro no banco.
	 */
	public function handle(): void {
		// 0) Aceita somente POST (o admin-ajax.php também responde a GET).
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method ) {
			wp_send_json_error( array( 'message' => __( 'Método não permitido.', 'usesite-lgpd-consent-mode' ) ), 405 );
		}

		// 1) Segurança: nonce.
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Requisição inválida.', 'usesite-lgpd-consent-mode' ) ), 403 );
		}

		// 2) Proteção básica contra abuso do endpoint público.
		if ( $this->is_rate_limited() ) {
			wp_send_json_error( array( 'message' => __( 'Muitas requisições. Tente novamente em instantes.', 'usesite-lgpd-consent-mode' ) ), 429 );
		}

		/*
		 * 3) Sanitização (aqui, junto da leitura do $_POST) e validação
		 * estrita de formato nos métodos sanitize_*(). Valores que não são
		 * string (ex.: arrays) viram '' no sanitize_text_field() e são recusados.
		 */
		$raw_token     = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$raw_analytics = isset( $_POST['analytics'] ) ? sanitize_key( wp_unslash( $_POST['analytics'] ) ) : '';
		$raw_marketing = isset( $_POST['marketing'] ) ? sanitize_key( wp_unslash( $_POST['marketing'] ) ) : '';
		$raw_page_url  = isset( $_POST['page_url'] ) && is_string( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ), array( 'http', 'https' ) ) : '';
		$raw_version   = isset( $_POST['v'] ) ? absint( wp_unslash( $_POST['v'] ) ) : 0;
		$raw_timestamp = isset( $_POST['ts'] ) ? absint( wp_unslash( $_POST['ts'] ) ) : 0;

		$token     = $this->sanitize_token( $raw_token );
		$analytics = $this->sanitize_status( $raw_analytics );
		$marketing = $this->sanitize_status( $raw_marketing );
		$page_url  = $this->sanitize_page_url( $raw_page_url );

		if ( null === $token || null === $analytics || null === $marketing ) {
			wp_send_json_error( array( 'message' => __( 'Dados de consentimento inválidos.', 'usesite-lgpd-consent-mode' ) ), 400 );
		}

		// 4) Regrava o cookie pelo servidor (cabeçalho Set-Cookie).
		$this->set_consent_cookie(
			$token,
			$analytics,
			$marketing,
			$this->sanitize_version( $raw_version ),
			$this->sanitize_timestamp( $raw_timestamp )
		);

		// 5) Persistência (o $wpdb->insert() já faz o escape via prepare).
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			WLCM_Activator::table_name(),
			array(
				'user_token'       => $token,
				'consent_date'     => current_time( 'mysql', true ), // UTC.
				'analytics_status' => $analytics,
				'marketing_status' => $marketing,
				'page_url'         => $page_url,
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_send_json_error( array( 'message' => __( 'Não foi possível registrar o consentimento.', 'usesite-lgpd-consent-mode' ) ), 500 );
		}

		/**
		 * Disparado após gravar um consentimento.
		 *
		 * @param string $token     Token anônimo.
		 * @param string $analytics granted|denied.
		 * @param string $marketing granted|denied.
		 */
		do_action( 'wlcm_consent_saved', $token, $analytics, $marketing );

		wp_send_json_success();
	}

	/**
	 * Grava o cookie de consentimento via HTTP, com o mesmo conteúdo que o
	 * JavaScript gravou.
	 *
	 * O Safari (ITP) limita a 7 dias os cookies criados por document.cookie,
	 * o que faria o banner reaparecer toda semana no iPhone/Mac. Cookies
	 * enviados pelo servidor do próprio site não sofrem esse limite.
	 *
	 * O cookie não é HttpOnly porque o JavaScript precisa lê-lo.
	 *
	 * @param string $token     Token anônimo.
	 * @param string $analytics granted|denied.
	 * @param string $marketing granted|denied.
	 * @param int    $version   Versão da política aceita pelo visitante.
	 * @param int    $timestamp Momento da escolha (Unix, segundos).
	 */
	private function set_consent_cookie( string $token, string $analytics, string $marketing, int $version, int $timestamp ): void {
		if ( headers_sent() ) {
			return;
		}

		$days  = WLCM_Plugin::consent_days( $analytics, $marketing );
		$value = wp_json_encode(
			array(
				'v'         => $version,
				'analytics' => $analytics,
				'marketing' => $marketing,
				'token'     => $token,
				'ts'        => $timestamp,
			)
		);

		// rawurlencode() equivale ao encodeURIComponent() lido pelo JavaScript.
		setrawcookie(
			WLCM_COOKIE,
			rawurlencode( (string) $value ),
			array(
				'expires'  => $timestamp + $days * DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Versão da política informada pelo navegador (1 até a versão atual).
	 *
	 * Usa a versão da página em que o visitante escolheu, e não a atual:
	 * se a página veio de um cache antigo, o cookie continua coerente com ela.
	 *
	 * @param int $version Versão enviada (já convertida com absint()).
	 */
	private function sanitize_version( int $version ): int {
		$current = (int) WLCM_Plugin::get_options()['policy_version'];

		return $version >= 1 && $version <= $current ? $version : $current;
	}

	/**
	 * Momento da escolha enviado pelo navegador; se divergir mais de 1 dia do
	 * relógio do servidor, usa o horário do servidor.
	 *
	 * @param int $ts Timestamp enviado (já convertido com absint()).
	 */
	private function sanitize_timestamp( int $ts ): int {
		$now = time();

		return abs( $now - $ts ) <= DAY_IN_SECONDS ? $ts : $now;
	}

	/**
	 * Aceita apenas tokens hexadecimais/UUID (gerados pelo navegador).
	 *
	 * @param string $token Valor já sanitizado.
	 */
	private function sanitize_token( string $token ): ?string {
		return 1 === preg_match( '/^[a-f0-9-]{32,64}$/i', $token ) ? strtolower( $token ) : null;
	}

	/**
	 * Aceita apenas "granted" ou "denied".
	 *
	 * @param string $status Valor já sanitizado com sanitize_key().
	 */
	private function sanitize_status( string $status ): ?string {
		return in_array( $status, self::ALLOWED_STATUS, true ) ? $status : null;
	}

	/**
	 * Mantém apenas URLs do próprio site e descarta query string e fragmento,
	 * que podem conter dados pessoais (ex.: e-mail em parâmetros de campanha).
	 *
	 * @param string $url Valor já sanitizado com esc_url_raw().
	 */
	private function sanitize_page_url( string $url ): string {
		if ( '' === $url ) {
			return '';
		}

		$parts     = wp_parse_url( $url );
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( empty( $parts['host'] ) || strtolower( $parts['host'] ) !== strtolower( (string) $site_host ) ) {
			return '';
		}

		$clean = sprintf(
			'%s://%s%s%s',
			$parts['scheme'] ?? 'https',
			$parts['host'],
			isset( $parts['port'] ) ? ':' . $parts['port'] : '',
			$parts['path'] ?? '/'
		);

		return mb_substr( $clean, 0, 2048 );
	}

	/**
	 * Limita a quantidade de registros por IP por minuto.
	 *
	 * O IP NÃO é gravado: apenas um hash com salt é usado como chave de um
	 * transient temporário. O limite pode ser alterado pelo filtro
	 * "wlcm_rate_limit".
	 */
	private function is_rate_limited(): bool {
		$limit = (int) apply_filters( 'wlcm_rate_limit', 20 );

		if ( $limit <= 0 ) {
			return false;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Permite informar o IP real do visitante quando o site está atrás de
		 * proxy/CDN (Cloudflare, load balancer). Sem isso, todos os visitantes
		 * chegam com o IP do proxy e passam a dividir o mesmo limite.
		 *
		 * Por segurança o plugin NÃO confia em cabeçalhos como X-Forwarded-For
		 * por conta própria, pois podem ser forjados para burlar o limite. Use
		 * o filtro apenas se o servidor aceitar conexões somente do proxy.
		 *
		 * @param string $ip IP lido de REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'wlcm_client_ip', $ip );

		$key   = 'wlcm_rl_' . md5( wp_salt( 'nonce' ) . $ip );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return true;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		return false;
	}
}
