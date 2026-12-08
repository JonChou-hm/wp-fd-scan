<?php
/**
 * Plugin Name:       i9 Monitoramento de Cliques
 * Plugin URI:        https://wordpress.org/plugins/i9-monitoramento-de-cliques/
 * Description:       Monitora automaticamente botões, links e formulários com relatórios por página, filtros por período, exportação CSV e relatórios em PDF.
 * Version:           2.3.21
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            i9 Publicidade, Dev. Lucas Diniz
 * Author URI:        https://i9publicidade.com.br/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       i9-monitoramento-de-cliques
 *
 * @package           i9_Monitoramento_Cliques
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'I9MC_VERSION' ) ) {
	return;
}

define( 'I9MC_VERSION', '2.3.21' );

/**
 * Classe principal do plugin.
 */
final class I9_Monitoramento_Cliques {

	const VERSION       = '2.3.21';
	const OPTION        = 'i9mc_options';
	const LEGACY_OPTION = 'smc_options';

	/**
	 * Retorna o nome da tabela no banco de dados.
	 *
	 * @return string Nome da tabela com prefixo do WordPress.
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'salvata_cliques';
	}

	/**
	 * Configurações padrão do plugin.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'enabled'         => 1,
			'require_consent' => 1,
			'consent'         => 1,
			'retention'       => 365,
			'exclude_admin'   => 1,
			'exclude_bots'    => 1,
			'analysis_start'  => '',
			'brand_name'      => get_bloginfo( 'name' ),
			'brand_logo_id'   => 0,
			'track_buttons'   => 1,
			'track_internal'  => 1,
			'track_external'  => 1,
			'track_header'    => 1,
			'track_footer'    => 1,
			'track_content'   => 1,
			'track_forms'         => 1,
			'delete_on_uninstall' => 0,
		];
	}

	/**
	 * Retorna as configurações mescladas com os valores padrão.
	 *
	 * @return array
	 */
	public static function options() {
		$opt = get_option( self::OPTION );
		if ( false === $opt || ! is_array( $opt ) ) {
			$opt = get_option( self::LEGACY_OPTION, [] );
		}
		return wp_parse_args( (array) $opt, self::defaults() );
	}

	/**
	 * Criação ou atualização da tabela do banco de dados na ativação.
	 */
	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			occurred_at datetime NOT NULL,
			day date NOT NULL,
			category varchar(30) NOT NULL,
			label varchar(190) NOT NULL,
			target varchar(500) NOT NULL,
			source_path varchar(500) NOT NULL,
			source_title varchar(190) NOT NULL DEFAULT '',
			destination_kind varchar(16) NOT NULL DEFAULT 'legacy',
			is_test tinyint(1) NOT NULL DEFAULT 0,
			visitor_id varchar(40) NOT NULL DEFAULT '',
			session_id varchar(40) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY day (day),
			KEY category_day (category,day),
			KEY target (target(100)),
			KEY destination_kind (destination_kind),
			KEY test_day (is_test,day),
			KEY visitor_day (visitor_id,day),
			KEY session_day (session_id,day)
		) $charset;";

		dbDelta( $sql );

		if ( ! get_option( self::OPTION ) && ! get_option( self::LEGACY_OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Inicialização das rotas, hooks e agendamentos.
	 */
	public static function init() {
		if ( get_option( 'i9mc_schema_version' ) !== self::VERSION && get_option( 'smc_schema_version' ) !== self::VERSION ) {
			self::activate();
			update_option( 'i9mc_schema_version', self::VERSION );
		}

		// Atualiza as regras uma unica vez por versao, em contexto administrativo.
		add_action( 'admin_init', [ __CLASS__, 'maybe_flush_rewrite_rules' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'rest' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
		add_action( 'admin_post_i9mc_export', [ __CLASS__, 'export' ] );
		add_action( 'admin_post_smc_export', [ __CLASS__, 'export' ] );
		add_action( 'admin_post_i9mc_history_csv', [ __CLASS__, 'history_csv' ] );
		add_action( 'admin_post_smc_history_csv', [ __CLASS__, 'history_csv' ] );
		add_action( 'admin_post_i9mc_pdf', [ __CLASS__, 'pdf' ] );
		add_action( 'admin_post_smc_pdf', [ __CLASS__, 'pdf' ] );
		add_action( 'admin_post_i9mc_save', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_smc_save', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_i9mc_reset', [ __CLASS__, 'reset' ] );
		add_action( 'admin_post_smc_reset', [ __CLASS__, 'reset' ] );
		add_action( 'i9mc_daily_cleanup', [ __CLASS__, 'cleanup' ] );
		add_action( 'smc_daily_cleanup', [ __CLASS__, 'cleanup' ] );

		if ( wp_next_scheduled( 'smc_daily_cleanup' ) ) {
			wp_clear_scheduled_hook( 'i9mc_daily_cleanup' );
		wp_clear_scheduled_hook( 'smc_daily_cleanup' );
		}
		if ( ! wp_next_scheduled( 'i9mc_daily_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'i9mc_daily_cleanup' );
		}
	}

	/** Atualiza as regras de reescrita uma vez apos instalar/atualizar. */
	public static function maybe_flush_rewrite_rules() {
		if ( get_option( 'i9mc_rewrite_flushed_version' ) === self::VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( 'i9mc_rewrite_flushed_version', self::VERSION, false );
	}

	/**
	 * Desativação do plugin: limpa cron hooks.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'smc_daily_cleanup' );
	}

	/**
	 * Enfileira os scripts de rastreamento no frontend.
	 */
	public static function enqueue() {
		if ( is_admin() ) {
			return;
		}

		$opt = self::options();
		if ( empty( $opt['enabled'] ) || ( ! empty( $opt['exclude_admin'] ) && current_user_can( 'manage_options' ) ) ) {
			return;
		}

		wp_enqueue_script(
			'i9mc-tracker',
			plugins_url( 'assets/tracker.js', __FILE__ ),
			[],
			self::VERSION,
			true
		);

		wp_add_inline_script(
			'i9mc-tracker',
			'window.SMC_CONFIG=' . wp_json_encode( [
				'endpoint'        => esc_url_raw( rest_url( 'monitoramento-cliques/v1/event' ) ),
				'requireConsent'  => ! empty( $opt['require_consent'] ),
				'excludeBots'     => ! empty( $opt['exclude_bots'] ),
				'trackButtons'    => ! empty( $opt['track_buttons'] ),
				'trackInternal'   => ! empty( $opt['track_internal'] ),
				'trackExternal'   => ! empty( $opt['track_external'] ),
				'trackHeader'     => ! empty( $opt['track_header'] ),
				'trackFooter'     => ! empty( $opt['track_footer'] ),
				'trackContent'    => ! empty( $opt['track_content'] ),
				'trackForms'      => ! empty( $opt['track_forms'] ),
			] ) . ';',
			'before'
		);
	}

	/**
	 * Registra as rotas REST para recepção de eventos.
	 */
	public static function rest() {
		$endpoint_args = [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'record' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'category'        => [
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_key',
				],
				'label'           => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'target'          => [
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'esc_url_raw',
				],
				'destinationKind' => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_key',
				],
				'source'          => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'sourceTitle'     => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'visitorId'       => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'sessionId'       => [
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'eventId'         => [
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				],
				'isTest'          => [
					'type'              => 'boolean',
					'required'          => false,
				],
			],
		];

		// Rota oficial padronizada para o novo slug
		register_rest_route( 'i9-monitoramento-de-cliques/v1', '/event', $endpoint_args );

		// Rota padrão anterior mantida para compatibilidade
		register_rest_route( 'monitoramento-cliques/v1', '/event', $endpoint_args );

		// Rota legada mantida para retrocompatibilidade
		register_rest_route( 'salvata-cliques/v1', '/event', $endpoint_args );
	}

	/**
	 * Sanitiza e normaliza o caminho da URL.
	 *
	 * @param string $value Caminho a sanitizar.
	 * @return string
	 */
	public static function clean_path( $value ) {
		$parts = wp_parse_url( $value );
		if ( ! $parts ) {
			return '/';
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		return substr( sanitize_text_field( $path ), 0, 500 );
	}

	/**
	 * Verifica se um endereço IP pertence aos blocos oficiais da Cloudflare.
	 *
	 * @param string $ip Endereço IP a verificar.
	 * @return bool
	 */
	public static function is_cloudflare_ip( $ip ) {
		$cf_prefixes = [
			'173.245.48.', '103.21.244.', '103.22.200.', '103.31.4.', '141.101.64.',
			'108.162.192.', '190.93.240.', '188.114.96.', '197.234.240.', '198.41.128.',
			'162.158.', '104.16.', '104.17.', '104.18.', '104.19.', '104.20.', '104.21.',
			'104.22.', '104.23.', '104.24.', '104.25.', '104.26.', '104.27.', '172.64.',
			'172.65.', '172.66.', '172.67.', '172.68.', '172.69.', '172.70.', '172.71.',
			'131.0.72.'
		];
		foreach ( $cf_prefixes as $prefix ) {
			if ( strpos( $ip, $prefix ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Obtém o endereço IP do cliente considerando proxies seguros e Cloudflare.
	 * Cabeçalhos de proxy só são considerados se o IP de conexão direta for confiável (local/privado/Cloudflare).
	 * Utilizado exclusivamente em memória/hash para o controle de taxa (rate limiting).
	 *
	 * @return string Endereço IP validado.
	 */
	public static function get_client_ip() {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';

		// Se REMOTE_ADDR for IP privado, local ou pertencente à Cloudflare, aceita cabeçalhos encaminhados
		$is_trusted_proxy = ! filter_var( $remote_addr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || self::is_cloudflare_ip( $remote_addr );

		if ( $is_trusted_proxy ) {
			$headers = [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ];
			foreach ( $headers as $header ) {
				if ( ! empty( $_SERVER[ $header ] ) ) {
					$raw = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
					if ( strpos( $raw, ',' ) !== false ) {
						$parts = explode( ',', $raw );
						$raw   = trim( $parts[0] );
					}
					if ( filter_var( $raw, FILTER_VALIDATE_IP ) ) {
						return $raw;
					}
				}
			}
		}

		return filter_var( $remote_addr, FILTER_VALIDATE_IP ) ? $remote_addr : '127.0.0.1';
	}

	/**
	 * Processa o registro do evento recebido via REST API.
	 *
	 * @param WP_REST_Request $request Requisição recebida.
	 * @return array|WP_Error|WP_REST_Response
	 */
	public static function record( $request ) {
		$opt = self::options();
		if ( empty( $opt['enabled'] ) ) {
			return new WP_REST_Response( [ 'ok' => false ], 403 );
		}

		if ( ! empty( $opt['exclude_admin'] ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return [
				'ok'      => true,
				'ignored' => true,
			];
		}

		// Validação complementar de Origin e Referer (sem tratar como autenticação)
		$site_host = preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$origin    = $request->get_header( 'origin' );
		$referer   = $request->get_header( 'referer' );

		if ( ! empty( $origin ) ) {
			$origin_host = preg_replace( '/^www\./i', '', (string) wp_parse_url( $origin, PHP_URL_HOST ) );
			if ( $origin_host && strcasecmp( $origin_host, $site_host ) !== 0 ) {
				return new WP_REST_Response( [ 'ok' => false, 'message' => __( 'Origem não permitida.', 'i9-monitoramento-de-cliques' ) ], 403 );
			}
		} elseif ( ! empty( $referer ) ) {
			$referer_host = preg_replace( '/^www\./i', '', (string) wp_parse_url( $referer, PHP_URL_HOST ) );
			if ( $referer_host && strcasecmp( $referer_host, $site_host ) !== 0 ) {
				return new WP_REST_Response( [ 'ok' => false, 'message' => __( 'Origem não permitida.', 'i9-monitoramento-de-cliques' ) ], 403 );
			}
		}

		$p = $request->get_json_params();
		if ( ! is_array( $p ) ) {
			return new WP_Error( 'invalid', __( 'Dados inválidos.', 'i9-monitoramento-de-cliques' ), [ 'status' => 400 ] );
		}

		$visitor = isset( $p['visitorId'] ) ? sanitize_text_field( $p['visitorId'] ) : '';
		$session = isset( $p['sessionId'] ) ? sanitize_text_field( $p['sessionId'] ) : '';

		if ( ( $visitor !== '' && ! preg_match( '/^[a-f0-9]{32}$/', $visitor ) ) || ( $session !== '' && ! preg_match( '/^[a-f0-9]{32}$/', $session ) ) ) {
			return new WP_Error( 'identity', __( 'Identificador inválido.', 'i9-monitoramento-de-cliques' ), [ 'status' => 400 ] );
		}

		// Rate limiting por visitante (máximo 30 eventos/minuto por sessão/navegador)
		if ( ! empty( $visitor ) ) {
			$rate_v_key  = 'i9mc_rv_' . md5( $visitor );
			$rate_v_hits = (int) get_transient( $rate_v_key );
			$max_visitor = (int) apply_filters( 'monitoramento_cliques_rate_limit_visitor_max', 30 );
			if ( $rate_v_hits >= $max_visitor ) {
				return new WP_REST_Response(
					[
						'ok'      => false,
						'message' => __( 'Limite de requisições por visitante excedido.', 'i9-monitoramento-de-cliques' ),
					],
					429
				);
			}
			set_transient( $rate_v_key, $rate_v_hits + 1, MINUTE_IN_SECONDS );
		}

		// Rate limiting global por IP hasheado (suporta Cloudflare e proxies reversos; padrão 120 req/min para redes compartilhadas)
		$client_ip = self::get_client_ip();
		$ip_hash   = substr( md5( $client_ip . wp_salt( 'nonce' ) ), 0, 16 );
		$rate_key  = 'i9mc_rate_' . $ip_hash;
		$rate_hits = (int) get_transient( $rate_key );
		$max_ip    = (int) apply_filters( 'monitoramento_cliques_rate_limit_ip_max', 120 );

		if ( $rate_hits >= $max_ip ) {
			return new WP_REST_Response(
				[
					'ok'      => false,
					'message' => __( 'Limite de requisições excedido. Tente novamente em instantes.', 'i9-monitoramento-de-cliques' ),
				],
				429
			);
		}
		set_transient( $rate_key, $rate_hits + 1, MINUTE_IN_SECONDS );

		$allowed  = [ 'edital', 'pdf', 'whatsapp', 'inscricao', 'externo', 'botao', 'interno', 'form_attempt', 'form_success', 'pageview' ];
		$category = isset( $p['category'] ) ? sanitize_key( $p['category'] ) : '';
		if ( ! in_array( $category, $allowed, true ) ) {
			return new WP_Error( 'category', __( 'Categoria inválida.', 'i9-monitoramento-de-cliques' ), [ 'status' => 400 ] );
		}

		$label        = substr( sanitize_text_field( $p['label'] ?? '' ), 0, 190 );
		$raw_target   = esc_url_raw( $p['target'] ?? '' );
		$target_parts = wp_parse_url( $raw_target );

		if ( ! $target_parts || ! in_array( strtolower( $target_parts['scheme'] ?? '' ), [ 'https', 'http' ], true ) ) {
			return new WP_Error( 'target', __( 'Destino inválido.', 'i9-monitoramento-de-cliques' ), [ 'status' => 400 ] );
		}

		$host   = strtolower( $target_parts['host'] ?? '' );
		$path   = substr( $target_parts['path'] ?? '/', 0, 300 );
		$target = substr( ( $target_parts['scheme'] ?? 'https' ) . '://' . $host . $path, 0, 500 );

		$kind = sanitize_key( $p['destinationKind'] ?? 'legacy' );
		if ( ! in_array( $kind, [ 'interno', 'externo', 'acao', 'legacy' ], true ) ) {
			$kind = 'legacy';
		}

		$test         = ! empty( $p['isTest'] ) ? 1 : 0;
		$source       = self::clean_path( $p['source'] ?? '/' );
		$source_title = substr( sanitize_text_field( $p['sourceTitle'] ?? '' ), 0, 190 );

		if ( ! $label ) {
			$label = substr( basename( $path ) ?: 'Link', 0, 190 );
		}

		$fingerprint = isset( $p['eventId'] ) ? sanitize_text_field( $p['eventId'] ) : '';
		if ( ! preg_match( '/^[a-zA-Z0-9_-]{12,80}$/', $fingerprint ) ) {
			return new WP_Error( 'event', __( 'Identificador de evento inválido.', 'i9-monitoramento-de-cliques' ), [ 'status' => 400 ] );
		}

		$key = 'i9mc_evt_' . md5( $fingerprint );
		if ( get_transient( $key ) ) {
			return [
				'ok'        => true,
				'duplicate' => true,
			];
		}
		set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );

		global $wpdb;
		$now_utc   = current_time( 'mysql', true );
		$now_local = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insertion; no WordPress core API exists for custom database tables.
		$ok  = $wpdb->insert(
			self::table(),
			[
				'occurred_at'      => $now_utc,
				'day'              => substr( $now_local, 0, 10 ),
				'category'         => $category,
				'label'            => $label,
				'target'           => $target,
				'source_path'      => $source,
				'source_title'     => $source_title,
				'destination_kind' => $kind,
				'is_test'          => $test,
				'visitor_id'       => $visitor,
				'session_id'       => $session,
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ]
		);

		if ( ! $ok ) {
			delete_transient( $key );
			return new WP_Error( 'database', __( 'Falha ao registrar interação.', 'i9-monitoramento-de-cliques' ), [ 'status' => 500 ] );
		}

		return [ 'ok' => true ];
	}

	/**
	 * Enfileira os estilos e scripts administrativos nas telas do plugin.
	 *
	 * @param string $hook Identificador da tela administrativa.
	 */
	public static function admin_assets( $hook ) {
		if ( $hook !== 'toplevel_page_salvata-cliques' && strpos( (string) $hook, 'page_smc-configuracoes' ) === false ) {
			return;
		}

		wp_enqueue_style( 'i9mc-admin', plugins_url( 'assets/admin.css', __FILE__ ), [], self::VERSION );

		if ( strpos( (string) $hook, 'page_smc-configuracoes' ) !== false ) {
			wp_enqueue_media();
		}

		wp_enqueue_script(
			'i9mc-admin',
			plugins_url( 'assets/admin.js', __FILE__ ),
			[],
			self::VERSION,
			true
		);

		wp_localize_script(
			'i9mc-admin',
			'i9mcAdmin',
			[
				'defaultLogoUrl' => plugins_url( 'assets/i9-default-logo.png', __FILE__ ),
				'strings'        => [
					'chooseLogo'     => __( 'Escolher logotipo do relatório', 'i9-monitoramento-de-cliques' ),
					'useLogo'        => __( 'Usar este logotipo', 'i9-monitoramento-de-cliques' ),
					'previewAlt'     => __( 'Prévia do logotipo', 'i9-monitoramento-de-cliques' ),
					'defaultLogoAlt' => __( 'Logotipo padrão', 'i9-monitoramento-de-cliques' ),
				],
			]
		);
	}

	/**
	 * Registra o menu e submenus no painel administrativo.
	 */
	public static function menu() {
		add_menu_page(
			__( 'i9 Cliques', 'i9-monitoramento-de-cliques' ),
			__( 'i9 Cliques', 'i9-monitoramento-de-cliques' ),
			'manage_options',
			'salvata-cliques',
			[ __CLASS__, 'dashboard' ],
			'dashicons-chart-bar',
			58
		);

		add_submenu_page(
			'salvata-cliques',
			__( 'Painel', 'i9-monitoramento-de-cliques' ),
			__( 'Painel', 'i9-monitoramento-de-cliques' ),
			'manage_options',
			'salvata-cliques',
			[ __CLASS__, 'dashboard' ]
		);

		add_submenu_page(
			'salvata-cliques',
			__( 'Configurações', 'i9-monitoramento-de-cliques' ),
			__( 'Configurações', 'i9-monitoramento-de-cliques' ),
			'manage_options',
			'smc-configuracoes',
			[ __CLASS__, 'settings_page' ]
		);
	}

	/**
	 * Retorna os filtros de data e categoria a partir dos parâmetros de URL.
	 *
	 * @return array Lista contendo [data_inicio, data_fim, categoria].
	 */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only query filter parameters for dashboard reporting.
		$period = isset( $_GET['period'] ) ? sanitize_key( $_GET['period'] ) : '30';
		$days   = in_array( $period, [ '7', '14', '30', '60', '90' ], true ) ? (int) $period : 30;

		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : wp_date( 'Y-m-d' );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$from = wp_date( 'Y-m-01' );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$to = wp_date( 'Y-m-d' );
		}
		if ( $from > $to ) {
			[ $from, $to ] = [ $to, $from ];
		}

		$category = isset( $_GET['category'] ) ? sanitize_key( $_GET['category'] ) : 'todos';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$allowed  = [ 'todos', 'edital', 'pdf', 'whatsapp', 'inscricao', 'externo', 'botao', 'interno', 'form_attempt', 'form_success' ];
		if ( ! in_array( $category, $allowed, true ) ) {
			$category = 'todos';
		}

		return [ $from, $to, $category ];
	}

	/**
	 * Monta a cláusula WHERE de forma segura com prepare.
	 *
	 * @param string $from Data inicial.
	 * @param string $to Data final.
	 * @param string $category Categoria.
	 * @return string Cláusula WHERE SQL.
	 */
	public static function where( $from, $to, $category ) {
		global $wpdb;
		$where = $wpdb->prepare( 'day BETWEEN %s AND %s', $from, $to );
		$opt   = self::options();
		$start = $opt['analysis_start'] ?? '';

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
			$where .= $wpdb->prepare( ' AND day >= %s', $start );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter flag.
		if ( ! empty( $_GET['exclude_tests'] ) ) {
			$where .= ' AND is_test = 0';
		}
		if ( $category === 'todos' ) {
			$where .= " AND category <> 'pageview'";
		} else {
			$where .= $wpdb->prepare( ' AND category = %s', $category );
		}
		return $where;
	}

	/**
	 * Consulta de agrupamento por tipo de destino.
	 *
	 * @param string $table Nome da tabela.
	 * @param string $where Cláusula WHERE já preparada.
	 * @return array
	 */
	public static function destination_counts( $table, $where ) {
		global $wpdb;
		$home     = wp_parse_url( home_url( '/' ) );
		$host     = strtolower( (string) ( $home['host'] ?? '' ) );
		$host_sql = $wpdb->prepare( '%s', $host );
		$expr     = "LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(target,'://',-1),'/',1))";

		$sql = "SELECT CASE 
			WHEN destination_kind = 'acao' THEN 'acao'
			WHEN destination_kind IN ('interno', 'externo') THEN destination_kind
			WHEN target NOT LIKE 'http://%' AND target NOT LIKE 'https://%' THEN 'outros'
			WHEN $expr = $host_sql THEN 'interno'
			ELSE 'externo'
		END AS destino, COUNT(*) AS total FROM $table WHERE $where GROUP BY destino";

		$result = [ 'interno' => 0, 'externo' => 0, 'acao' => 0, 'outros' => 0 ];
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is prepared via $wpdb->prepare().
		foreach ( (array) $wpdb->get_results( $sql ) as $r ) {
			if ( isset( $result[ $r->destino ] ) ) {
				$result[ $r->destino ] = (int) $r->total;
			}
		}
		return $result;
	}

	/**
	 * Estatísticas de visitantes e sessões.
	 *
	 * @param string $table Nome da tabela.
	 * @param string $where Cláusula WHERE.
	 * @param string $category Categoria.
	 * @return array
	 */
	public static function visitor_stats( $table, $where, $category = 'todos' ) {
		global $wpdb;
		$base = "$where AND visitor_id <> '' AND session_id <> ''";

		if ( $category !== 'todos' ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table and $where are internal safely prepared identifiers.
			$matching = $wpdb->prepare( "SELECT DISTINCT session_id FROM $table WHERE $where AND category = %s AND visitor_id <> '' AND session_id <> ''", $category );
			$base    .= " AND session_id IN ($matching)";
		}

		$click_condition = $category === 'todos' ? "category <> 'pageview'" : $wpdb->prepare( 'category = %s', $category );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $base is composed of prepared clauses.
		$sessions  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM $table WHERE $base" );
		$visitors  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT visitor_id) FROM $table WHERE $base" );
		$pageviews = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $base AND category = 'pageview'" );
		$clicks    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $base AND $click_condition" );
		$duration  = $wpdb->get_var( "SELECT AVG(observed_seconds) FROM (SELECT TIMESTAMPDIFF(SECOND, MIN(occurred_at), MAX(occurred_at)) AS observed_seconds FROM $table WHERE $base GROUP BY session_id) AS smc_durations" );
		$top       = $wpdb->get_results( "SELECT visitor_id, COUNT(DISTINCT session_id) AS sessions, SUM(CASE WHEN category = 'pageview' THEN 1 ELSE 0 END) AS pages, SUM(CASE WHEN $click_condition THEN 1 ELSE 0 END) AS clicks, MAX(occurred_at) AS last_seen, MIN(occurred_at) AS first_seen FROM $table WHERE $base GROUP BY visitor_id ORDER BY clicks DESC, pages DESC LIMIT 20" );

		foreach ( $top as $v ) {
			$last          = $wpdb->get_row( $wpdb->prepare( "SELECT label, source_title, source_path, occurred_at FROM $table WHERE $base AND visitor_id = %s AND category <> 'pageview' ORDER BY occurred_at DESC, id DESC LIMIT 1", $v->visitor_id ) );
			$v->last_click = $last;
			$v->avg_seconds = $wpdb->get_var( $wpdb->prepare( "SELECT AVG(observed_seconds) FROM (SELECT TIMESTAMPDIFF(SECOND, MIN(occurred_at), MAX(occurred_at)) AS observed_seconds FROM $table WHERE $base AND visitor_id = %s GROUP BY session_id) AS smc_visitor_durations", $v->visitor_id ) );
		}
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return [
			'visitors'    => $visitors,
			'sessions'    => $sessions,
			'pageviews'   => $pageviews,
			'clicks'      => $clicks,
			'avg_seconds' => $duration === null ? null : (float) $duration,
			'top'         => $top,
		];
	}

	/**
	 * Formata segundos observados em texto legível.
	 *
	 * @param float|int|null $seconds Segundos.
	 * @return string
	 */
	public static function format_observed( $seconds ) {
		if ( $seconds === null ) {
			return '—';
		}
		$seconds = max( 0, (int) round( $seconds ) );
		return $seconds < 60 ? $seconds . ' s' : floor( $seconds / 60 ) . ' min ' . ( $seconds % 60 ) . ' s';
	}

	/**
	 * Converte datetime UTC para objeto DateTimeImmutable no fuso do site WordPress (wp_timezone).
	 *
	 * @param string $datetime_str Data ou datetime.
	 * @return DateTimeImmutable|null Objeto DateTimeImmutable ajustado ou null se inválido.
	 */
	public static function parse_to_site_datetime( $datetime_str ) {
		if ( empty( $datetime_str ) || ! is_string( $datetime_str ) || strlen( $datetime_str ) < 10 ) {
			return null;
		}
		$datetime_str = trim( $datetime_str );
		try {
			// Se possui formato de datetime completo (YYYY-MM-DD HH:MM:SS), interpreta explicitamente como UTC e converte para o fuso do site
			if ( strlen( $datetime_str ) >= 19 ) {
				$dt = new DateTimeImmutable( $datetime_str, new DateTimeZone( 'UTC' ) );
				return $dt->setTimezone( wp_timezone() );
			}
			// Se possui apenas data (YYYY-MM-DD), interpreta diretamente no fuso do site para não deslocar o dia
			return new DateTimeImmutable( $datetime_str . ' 12:00:00', wp_timezone() );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Formata data no padrão brasileiro DD/MM/AAAA respeitando o fuso horário do WordPress (wp_timezone).
	 *
	 * @param string|null $datetime Data ou data e hora MySQL (YYYY-MM-DD ou YYYY-MM-DD HH:MM:SS em UTC).
	 * @return string Data formatada em DD/MM/AAAA ou travessão se vazia/inválida.
	 */
	public static function format_date( $datetime ) {
		if ( empty( $datetime ) || ! is_string( $datetime ) || strlen( $datetime ) < 10 ) {
			return '—';
		}
		$dt = self::parse_to_site_datetime( $datetime );
		if ( $dt ) {
			return $dt->format( 'd/m/Y' );
		}
		$y = substr( $datetime, 0, 4 );
		$m = substr( $datetime, 5, 2 );
		$d = substr( $datetime, 8, 2 );
		return checkdate( (int) $m, (int) $d, (int) $y ) ? $d . '/' . $m . '/' . $y : $datetime;
	}

	/**
	 * Formata hora no padrão HH:MM sem segundos, convertendo do UTC para o fuso do WordPress (wp_timezone).
	 *
	 * @param string|null $datetime Data e hora MySQL (YYYY-MM-DD HH:MM:SS em UTC).
	 * @return string Hora formatada em HH:MM ou travessão se vazia/inválida.
	 */
	public static function format_time( $datetime ) {
		if ( empty( $datetime ) || ! is_string( $datetime ) || strlen( $datetime ) < 16 ) {
			return '—';
		}
		$dt = self::parse_to_site_datetime( $datetime );
		if ( $dt ) {
			return $dt->format( 'H:i' );
		}
		return substr( $datetime, 11, 5 );
	}

	/**
	 * Formata data e hora no padrão brasileiro DD/MM/AAAA HH:MM respeitando wp_timezone.
	 *
	 * @param string|null $datetime Data e hora MySQL em UTC.
	 * @return string Data e hora formatadas.
	 */
	public static function format_datetime( $datetime ) {
		if ( empty( $datetime ) || ! is_string( $datetime ) || strlen( $datetime ) < 10 ) {
			return '—';
		}
		$dt = self::parse_to_site_datetime( $datetime );
		if ( $dt ) {
			return ( strlen( trim( $datetime ) ) >= 16 ) ? $dt->format( 'd/m/Y H:i' ) : $dt->format( 'd/m/Y' );
		}
		$date = self::format_date( $datetime );
		$time = ( strlen( $datetime ) >= 16 ) ? self::format_time( $datetime ) : '';
		return ( $time !== '' && $time !== '—' ) ? $date . ' ' . $time : $date;
	}

	/**
	 * Retorna ícone SVG correspondente.
	 *
	 * @param string $icon Nome do ícone.
	 * @return string SVG seguro.
	 */
	public static function metric_icon( $icon ) {
		$paths = [
			'activity'      => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
			'mouse-pointer' => '<path d="m5 3 12 9-6 1 3 7-3 1-3-7-5 4z"/>',
			'file-text'     => '<path d="M7 3h7l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M14 3v5h4M9 13h6M9 17h6"/>',
			'chart-bar'     => '<path d="M4 20V12h4v8M10 20V5h4v15M16 20v-9h4v9"/>',
			'users'         => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'eye'           => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
		];
		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $icon ] ?? $paths['activity'] ) . '</svg>';
	}

	/**
	 * Renderiza o painel principal do plugin.
	 */
	public static function dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		[ $from, $to, $category ] = self::filters();
		$table = self::table();
		$where = self::where( $from, $to, $category );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is composed exclusively of parameters prepared via $wpdb->prepare().
		$total          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
		$unique_buttons = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT CONCAT(source_path,'|',label,'|',target)) FROM $table WHERE $where" );
		$unique_pages   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT source_path) FROM $table WHERE $where" );
		$by_category    = $wpdb->get_results( "SELECT category, COUNT(*) AS total FROM $table WHERE $where GROUP BY category ORDER BY total DESC" );
		$daily          = $wpdb->get_results( "SELECT day, COUNT(*) AS total FROM $table WHERE $where GROUP BY day ORDER BY day ASC" );
		$by_button      = $wpdb->get_results( "SELECT source_path, source_title, label, target, category, COUNT(*) AS total FROM $table WHERE $where GROUP BY source_path, source_title, label, target, category ORDER BY total DESC LIMIT 100" );
		$tz_offset      = (int) wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );
		$hourly         = $wpdb->get_results( $wpdb->prepare( "SELECT HOUR(DATE_ADD(occurred_at, INTERVAL %d SECOND)) AS hour, COUNT(*) AS total FROM $table WHERE $where GROUP BY HOUR(DATE_ADD(occurred_at, INTERVAL %d SECOND)) ORDER BY hour", $tz_offset, $tz_offset ) );
		$recent         = $wpdb->get_results( "SELECT occurred_at, label, source_title, source_path, category, target FROM $table WHERE $where ORDER BY occurred_at DESC, id DESC LIMIT 100" );
		$legacy_count   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where AND destination_kind = 'legacy'" );
		$destinations   = self::destination_counts( $table, $where );
		$internal_clicks = $destinations['interno'];
		$external_clicks = $destinations['externo'];
		$action_clicks   = $destinations['acao'];
		$sources        = $wpdb->get_results( "SELECT source_path, MAX(source_title) AS source_title, COUNT(*) AS total FROM $table WHERE $where GROUP BY source_path ORDER BY total DESC LIMIT 30" );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$visits_where   = $wpdb->prepare( 'day BETWEEN %s AND %s', $from, $to );
		$analysis_start = self::options()['analysis_start'] ?? '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $analysis_start ) ) {
			$visits_where .= $wpdb->prepare( ' AND day >= %s', $analysis_start );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter flag.
		if ( ! empty( $_GET['exclude_tests'] ) ) {
			$visits_where .= ' AND is_test = 0';
		}

		$visit_stats  = self::visitor_stats( $table, $visits_where, $category );
		$pageviews    = $visit_stats['pageviews'];
		$visitors     = $visit_stats['visitors'];
		$sessions     = $visit_stats['sessions'];
		$top_visitors = $visit_stats['top'];

		$categories = [
			'todos'        => __( 'Todas as categorias', 'i9-monitoramento-de-cliques' ),
			'edital'       => __( 'Editais', 'i9-monitoramento-de-cliques' ),
			'pdf'          => __( 'PDFs', 'i9-monitoramento-de-cliques' ),
			'whatsapp'     => __( 'WhatsApp', 'i9-monitoramento-de-cliques' ),
			'inscricao'    => __( 'Inscrições', 'i9-monitoramento-de-cliques' ),
			'externo'      => __( 'Externos', 'i9-monitoramento-de-cliques' ),
			'botao'        => __( 'Botões', 'i9-monitoramento-de-cliques' ),
			'interno'      => __( 'Links internos', 'i9-monitoramento-de-cliques' ),
			'form_attempt' => __( 'Formulários: tentativas', 'i9-monitoramento-de-cliques' ),
			'form_success' => __( 'Formulários: sucessos', 'i9-monitoramento-de-cliques' ),
		];

		$category_name = isset( $by_category[0] ) ? ( $categories[ $by_category[0]->category ] ?? ucfirst( $by_category[0]->category ) ) : '—';
		$max_day       = 1;
		foreach ( $daily as $r ) {
			$max_day = max( $max_day, (int) $r->total );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter flag.
		$test_param     = ! empty( $_GET['exclude_tests'] ) ? '&exclude_tests=1' : '';
		$history_export = wp_nonce_url(
			admin_url( 'admin-post.php?action=smc_history_csv&from=' . rawurlencode( $from ) . '&to=' . rawurlencode( $to ) . '&category=' . rawurlencode( $category ) . $test_param ),
			'smc_history_csv'
		);

		$export = wp_nonce_url(
			admin_url( 'admin-post.php?action=smc_export&from=' . rawurlencode( $from ) . '&to=' . rawurlencode( $to ) . '&category=' . rawurlencode( $category ) ),
			'smc_export'
		);
		?>
		<div class="wrap smc-admin">
			<header class="smc-header">
				<div>
					<span class="smc-eyebrow"><?php esc_html_e( 'ANÁLISE DE ENGAJAMENTO', 'i9-monitoramento-de-cliques' ); ?></span>
					<h1><?php esc_html_e( 'Monitoramento de Cliques', 'i9-monitoramento-de-cliques' ); ?></h1>
					<p><?php esc_html_e( 'Painel interno de análise: indicadores, gráficos, rankings, páginas e histórico de eventos.', 'i9-monitoramento-de-cliques' ); ?></p>
				</div>
				<div class="smc-header-actions">
					<a class="button" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( '↓ Exportar CSV', 'i9-monitoramento-de-cliques' ); ?></a>
					<button type="button" class="button button-primary" id="smc-open-pdf" aria-haspopup="dialog"><?php esc_html_e( 'Gerar relatório PDF', 'i9-monitoramento-de-cliques' ); ?></button>
				</div>
			</header>

			<!-- Modal PDF -->
			<div id="smc-pdf-modal" class="smc-modal" hidden>
				<div class="smc-modal-backdrop" data-close="1"></div>
				<div class="smc-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smc-modal-title">
					<div class="smc-modal-head">
						<div>
							<span class="smc-eyebrow"><?php esc_html_e( 'RELATÓRIOS DE MONITORAMENTO', 'i9-monitoramento-de-cliques' ); ?></span>
							<h2 id="smc-modal-title"><?php esc_html_e( 'Gerar relatório em PDF', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'Escolha o formato e o período. O arquivo será baixado diretamente.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
						<button type="button" class="smc-modal-close" data-close="1" aria-label="<?php esc_attr_e( 'Fechar', 'i9-monitoramento-de-cliques' ); ?>">
							<svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
						</button>
					</div>
					<form id="smc-pdf-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="get">
						<input type="hidden" name="action" value="smc_pdf">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'smc_pdf' ) ); ?>">
						<div class="smc-modal-body">
							<label class="smc-form-label"><?php esc_html_e( 'Tipo de relatório', 'i9-monitoramento-de-cliques' ); ?></label>
							<div class="smc-report-options">
								<label>
									<input type="radio" name="type" value="resumido" checked>
									<span><strong><?php esc_html_e( 'Resumido', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Indicadores, top 5 botões e páginas, leitura executiva.', 'i9-monitoramento-de-cliques' ); ?></small></span>
								</label>
								<label>
									<input type="radio" name="type" value="completo">
									<span><strong><?php esc_html_e( 'Completo', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Categorias, evolução diária e horária, histórico, rankings e destinos.', 'i9-monitoramento-de-cliques' ); ?></small></span>
								</label>
							</div>

							<label class="smc-form-label" for="smc-pdf-period"><?php esc_html_e( 'Período do relatório', 'i9-monitoramento-de-cliques' ); ?></label>
							<select id="smc-pdf-period" name="period">
								<option value="7"><?php esc_html_e( 'Últimos 7 dias', 'i9-monitoramento-de-cliques' ); ?></option>
								<option value="14"><?php esc_html_e( 'Últimos 14 dias', 'i9-monitoramento-de-cliques' ); ?></option>
								<option value="30" selected><?php esc_html_e( 'Últimos 30 dias', 'i9-monitoramento-de-cliques' ); ?></option>
								<option value="60"><?php esc_html_e( 'Últimos 60 dias', 'i9-monitoramento-de-cliques' ); ?></option>
								<option value="90"><?php esc_html_e( 'Últimos 90 dias', 'i9-monitoramento-de-cliques' ); ?></option>
								<option value="custom"><?php esc_html_e( 'Personalizar datas', 'i9-monitoramento-de-cliques' ); ?></option>
							</select>

							<div class="smc-modal-dates" id="smc-modal-dates" hidden>
								<label><?php esc_html_e( 'De', 'i9-monitoramento-de-cliques' ); ?><input type="date" name="from" value="<?php echo esc_attr( $from ); ?>"></label>
								<label><?php esc_html_e( 'Até', 'i9-monitoramento-de-cliques' ); ?><input type="date" name="to" value="<?php echo esc_attr( $to ); ?>"></label>
							</div>

							<label class="smc-form-label" for="smc-pdf-category"><?php esc_html_e( 'Categoria', 'i9-monitoramento-de-cliques' ); ?></label>
							<select id="smc-pdf-category" name="category">
								<?php foreach ( $categories as $k => $v ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $category, $k ); ?>><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="smc-modal-footer">
							<button type="button" class="button" data-close="1"><?php esc_html_e( 'Cancelar', 'i9-monitoramento-de-cliques' ); ?></button>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Baixar PDF', 'i9-monitoramento-de-cliques' ); ?></button>
						</div>
					</form>
				</div>
			</div>


			<!-- Filtros -->
			<section class="smc-panel smc-filter-panel">
				<div class="smc-section-title">
					<h2><?php esc_html_e( 'Filtros da análise', 'i9-monitoramento-de-cliques' ); ?></h2>
					<span><?php echo esc_html( self::format_date( $from ) . ' — ' . self::format_date( $to ) ); ?></span>
				</div>
				<nav class="smc-presets" aria-label="<?php esc_attr_e( 'Períodos rápidos', 'i9-monitoramento-de-cliques' ); ?>">
					<?php
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter parameter.
					$selected_period = isset( $_GET['period'] ) ? sanitize_key( $_GET['period'] ) : ( ! isset( $_GET['from'] ) ? '30' : 'custom' );
					foreach ( [ 7, 14, 30, 60, 90 ] as $d ) {
						$u = add_query_arg( [ 'page' => 'salvata-cliques', 'period' => $d, 'category' => $category ], admin_url( 'admin.php' ) );
						echo '<a class="smc-period ' . ( $selected_period === (string) $d ? 'is-active' : '' ) . '" href="' . esc_url( $u ) . '">' . esc_html( $d ) . ' ' . esc_html__( 'dias', 'i9-monitoramento-de-cliques' ) . '</a>';
					}
					?>
				</nav>
				<form method="get" class="smc-filters">
					<input type="hidden" name="page" value="salvata-cliques">
					<label><?php esc_html_e( 'Data inicial', 'i9-monitoramento-de-cliques' ); ?><input type="date" name="from" value="<?php echo esc_attr( $from ); ?>"></label>
					<label><?php esc_html_e( 'Data final', 'i9-monitoramento-de-cliques' ); ?><input type="date" name="to" value="<?php echo esc_attr( $to ); ?>"></label>
					<label><?php esc_html_e( 'Categoria', 'i9-monitoramento-de-cliques' ); ?>
						<select name="category">
							<?php foreach ( $categories as $k => $v ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $category, $k ); ?>><?php echo esc_html( $v ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="smc-test-toggle">
						<?php
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter flag.
						$checked_tests = ! empty( $_GET['exclude_tests'] );
						?>
						<input type="checkbox" name="exclude_tests" value="1" <?php checked( $checked_tests ); ?>>
						<?php esc_html_e( 'Ocultar eventos de teste', 'i9-monitoramento-de-cliques' ); ?>
					</label>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Aplicar filtros', 'i9-monitoramento-de-cliques' ); ?></button>
				</form>
			</section>

			<nav class="smc-analysis-nav" aria-label="<?php esc_attr_e( 'Ir para uma seção da análise', 'i9-monitoramento-de-cliques' ); ?>">
				<span><?php esc_html_e( 'EXPLORAR DADOS', 'i9-monitoramento-de-cliques' ); ?></span>
				<a href="#smc-visao-geral"><?php esc_html_e( 'Visão geral', 'i9-monitoramento-de-cliques' ); ?></a>
				<a href="#smc-visitantes"><?php esc_html_e( 'Visitantes e sessões', 'i9-monitoramento-de-cliques' ); ?></a>
				<a href="#smc-graficos"><?php esc_html_e( 'Gráficos', 'i9-monitoramento-de-cliques' ); ?></a>
				<a href="#smc-ranking"><?php esc_html_e( 'Botões e destinos', 'i9-monitoramento-de-cliques' ); ?></a>
				<a href="#smc-paginas"><?php esc_html_e( 'Páginas', 'i9-monitoramento-de-cliques' ); ?></a>
				<a href="#smc-historico"><?php esc_html_e( 'Histórico individual', 'i9-monitoramento-de-cliques' ); ?></a>
			</nav>

			<!-- Visão Geral -->
			<div id="smc-visao-geral" class="smc-anchor">
				<div class="smc-analysis-heading">
					<h2><?php esc_html_e( 'Visão geral', 'i9-monitoramento-de-cliques' ); ?></h2>
					<p><?php esc_html_e( 'Resumo de todas as interações registradas no período selecionado.', 'i9-monitoramento-de-cliques' ); ?></p>
				</div>
			</div>

			<?php if ( $legacy_count ) : ?>
				<p class="smc-data-caution">
					<strong><?php esc_html_e( 'Atenção à classificação:', 'i9-monitoramento-de-cliques' ); ?></strong>
					<?php
					/* translators: %s: number of legacy records with inferred destination */
					printf( esc_html__( '%s registros antigos possuem destino inferido pela URL.', 'i9-monitoramento-de-cliques' ), esc_html( number_format_i18n( $legacy_count ) ) );
					?>
				</p>
			<?php endif; ?>

			<section class="smc-metrics" aria-label="<?php esc_attr_e( 'Resumo de indicadores', 'i9-monitoramento-de-cliques' ); ?>">
				<?php
				$metrics = [
					[ __( 'Visitantes estimados', 'i9-monitoramento-de-cliques' ), number_format_i18n( $visitors ), 'users', __( 'Identificadores pseudônimos', 'i9-monitoramento-de-cliques' ) ],
					[ __( 'Visualizações de página', 'i9-monitoramento-de-cliques' ), number_format_i18n( $pageviews ), 'eye', __( 'Total de acessos', 'i9-monitoramento-de-cliques' ) ],
					[ __( 'Total de cliques', 'i9-monitoramento-de-cliques' ), number_format_i18n( $total ), 'activity', __( 'Interações no período', 'i9-monitoramento-de-cliques' ) ],
					[ __( 'Botões e links', 'i9-monitoramento-de-cliques' ), number_format_i18n( $unique_buttons ), 'mouse-pointer', __( 'Combinações de botão e link', 'i9-monitoramento-de-cliques' ) ],
					[ __( 'Páginas com cliques', 'i9-monitoramento-de-cliques' ), number_format_i18n( $unique_pages ), 'file-text', __( 'Origens das interações', 'i9-monitoramento-de-cliques' ) ],
					[ __( 'Categoria líder', 'i9-monitoramento-de-cliques' ), $category_name, 'chart-bar', __( 'Maior volume de cliques', 'i9-monitoramento-de-cliques' ) ],
				];
				foreach ( $metrics as $i => $m ) :
					?>
					<div class="smc-metric">
						<div class="smc-metric-top">
							<span><?php echo esc_html( $m[0] ); ?></span>
							<span class="smc-metric-icon" aria-hidden="true"><?php echo self::metric_icon( $m[2] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</div>
						<strong class="<?php echo $i === 5 ? 'smc-metric-text' : ''; ?>"><?php echo esc_html( $m[1] ); ?></strong>
						<small><?php echo esc_html( $m[3] ); ?></small>
					</div>
				<?php endforeach; ?>

				<?php
				// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is composed of prepared parameters.
				$form_attempts   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where AND category = 'form_attempt'" );
				$form_successes  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where AND category = 'form_success'" );
				// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
				?>
				<section class="smc-link-totals">
					<div><span><?php esc_html_e( 'Tentativas de formulário', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo esc_html( number_format_i18n( $form_attempts ) ); ?></strong></div>
					<div><span><?php esc_html_e( 'Envios confirmados', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo esc_html( number_format_i18n( $form_successes ) ); ?></strong></div>
					<div><span><?php esc_html_e( 'Taxa de sucesso', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo $form_attempts ? esc_html( number_format_i18n( 100 * $form_successes / $form_attempts, 1 ) . '%' ) : '—'; ?></strong></div>
				</section>
				<section class="smc-link-totals">
					<div><span><?php esc_html_e( 'Cliques com destino interno', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo esc_html( number_format_i18n( $internal_clicks ) ); ?></strong></div>
					<div><span><?php esc_html_e( 'Cliques com destino externo', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo esc_html( number_format_i18n( $external_clicks ) ); ?></strong></div>
					<div><span><?php esc_html_e( 'Ações sem navegação', 'i9-monitoramento-de-cliques' ); ?></span><strong><?php echo esc_html( number_format_i18n( $action_clicks ) ); ?></strong></div>
				</section>
			</section>

			<!-- Visitantes e Sessões -->
			<details class="smc-fold smc-panel" id="smc-visitantes">
				<summary>
					<span class="smc-fold-heading">
						<strong><?php esc_html_e( 'Visitantes e sessões', 'i9-monitoramento-de-cliques' ); ?></strong>
						<small><?php esc_html_e( 'Navegação e dados estimados de visitantes', 'i9-monitoramento-de-cliques' ); ?></small>
					</span>
					<span class="smc-fold-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-anchor">
					<div class="smc-analysis-heading">
						<h2><?php esc_html_e( 'Visitantes e sessões', 'i9-monitoramento-de-cliques' ); ?></h2>
						<p><?php esc_html_e( 'Visão de navegação estimada, considerando o período e a categoria selecionados.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</div>
				<section class="smc-visitor-section" aria-label="<?php esc_attr_e( 'Análise de visitantes e sessões', 'i9-monitoramento-de-cliques' ); ?>">
					<div class="smc-visitor-kpis">
						<?php
						$kpis = [
							[ __( 'Visitantes estimados', 'i9-monitoramento-de-cliques' ), $visitors, __( 'Identificadores pseudônimos', 'i9-monitoramento-de-cliques' ) ],
							[ __( 'Sessões', 'i9-monitoramento-de-cliques' ), $sessions, __( 'Visitas identificadas', 'i9-monitoramento-de-cliques' ) ],
							[ __( 'Páginas visualizadas', 'i9-monitoramento-de-cliques' ), $pageviews, __( 'Acessos registrados', 'i9-monitoramento-de-cliques' ) ],
							[ __( 'Cliques por sessão', 'i9-monitoramento-de-cliques' ), $sessions ? number_format_i18n( $visit_stats['clicks'] / $sessions, 1 ) : '—', __( 'Somente cliques vinculados às sessões', 'i9-monitoramento-de-cliques' ) ],
							[ __( 'Tempo médio observado', 'i9-monitoramento-de-cliques' ), self::format_observed( $visit_stats['avg_seconds'] ), __( 'Entre primeira e última atividade registrada', 'i9-monitoramento-de-cliques' ) ],
						];
						foreach ( $kpis as $kp ) :
							?>
							<div class="smc-visitor-kpi">
								<span><?php echo esc_html( $kp[0] ); ?></span>
								<strong><?php echo esc_html( $kp[1] ); ?></strong>
								<small><?php echo esc_html( $kp[2] ); ?></small>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="smc-panel smc-visitor-table-panel">
						<div class="smc-section-title">
							<div>
								<h2><?php esc_html_e( 'Interações por visitante', 'i9-monitoramento-de-cliques' ); ?></h2>
								<p><?php esc_html_e( 'Até 20 identificadores pseudônimos, ordenados por interações.', 'i9-monitoramento-de-cliques' ); ?></p>
							</div>
							<span><?php esc_html_e( 'Período selecionado', 'i9-monitoramento-de-cliques' ); ?></span>
						</div>
						<div class="smc-table-wrap">
							<table class="widefat smc-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Visitante', 'i9-monitoramento-de-cliques' ); ?></th>
										<th><?php esc_html_e( 'Sessões', 'i9-monitoramento-de-cliques' ); ?></th>
										<th><?php esc_html_e( 'Páginas vistas', 'i9-monitoramento-de-cliques' ); ?></th>
										<th><?php esc_html_e( 'Cliques', 'i9-monitoramento-de-cliques' ); ?></th>
										<th><?php esc_html_e( 'Tempo médio / sessão', 'i9-monitoramento-de-cliques' ); ?></th>
										<th><?php esc_html_e( 'Último clique / página', 'i9-monitoramento-de-cliques' ); ?></th>
										<th class="smc-col-datetime"><?php esc_html_e( 'Última atividade', 'i9-monitoramento-de-cliques' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php if ( ! $top_visitors ) : ?>
										<tr><td colspan="7" class="smc-empty-cell"><?php esc_html_e( 'Nenhum visitante identificado neste período.', 'i9-monitoramento-de-cliques' ); ?></td></tr>
									<?php else : ?>
										<?php foreach ( $top_visitors as $v ) :
											$last = $v->last_click;
											$last_text = $last ? ( $last->label . ' — ' . ( $last->source_title ?: $last->source_path ) ) : __( 'Nenhum clique registrado', 'i9-monitoramento-de-cliques' );
											?>
											<tr>
												<td><strong><?php echo esc_html( substr( $v->visitor_id, 0, 8 ) . '…' ); ?></strong></td>
												<td><?php echo (int) $v->sessions; ?></td>
												<td><?php echo (int) $v->pages; ?></td>
												<td><?php echo (int) $v->clicks; ?></td>
												<td><?php echo esc_html( self::format_observed( $v->avg_seconds ) ); ?></td>
												<td class="smc-last-click"><?php echo esc_html( $last_text ); ?></td>
												<td class="smc-col-datetime"><?php echo esc_html( self::format_datetime( $v->last_seen ) ); ?></td>
											</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
						<p class="smc-visitor-note"><?php esc_html_e( 'Dados estimados com proteção à privacidade: não armazenamos endereços IP ou dados pessoais dos usuários. Identificadores pseudônimos são gerados aleatoriamente pelo navegador.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</section>
			</details>

			<!-- Gráficos -->
			<details class="smc-fold smc-panel" id="smc-graficos">
				<summary>
					<span class="smc-fold-heading">
						<strong><?php esc_html_e( 'Comportamento dos cliques', 'i9-monitoramento-de-cliques' ); ?></strong>
						<small><?php esc_html_e( 'Evolução diária, categorias e horários', 'i9-monitoramento-de-cliques' ); ?></small>
					</span>
					<span class="smc-fold-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-anchor">
					<div class="smc-analysis-heading">
						<h2><?php esc_html_e( 'Comportamento dos cliques', 'i9-monitoramento-de-cliques' ); ?></h2>
						<p><?php esc_html_e( 'Evolução, categorias e horários para análise interna.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</div>
				<div class="smc-chart-grid">
					<section class="smc-panel">
						<div class="smc-section-title">
							<h2><?php esc_html_e( 'Evolução diária', 'i9-monitoramento-de-cliques' ); ?></h2>
							<span><?php esc_html_e( 'Cliques por dia', 'i9-monitoramento-de-cliques' ); ?></span>
						</div>
						<?php if ( $daily ) : ?>
							<div class="smc-chart" role="img" aria-label="<?php esc_attr_e( 'Gráfico de cliques diários', 'i9-monitoramento-de-cliques' ); ?>">
								<?php foreach ( $daily as $r ) :
									$height = max( 4, round( 100 * (int) $r->total / $max_day ) );
									?>
									<div class="smc-chart-column" title="<?php echo esc_attr( self::format_date( $r->day ) . ': ' . $r->total . ' ' . __( 'cliques', 'i9-monitoramento-de-cliques' ) ); ?>">
										<span><?php echo (int) $r->total; ?></span>
										<i style="height:<?php echo (int) $height; ?>%"></i>
										<small><?php echo esc_html( substr( $r->day, 8, 2 ) . '/' . substr( $r->day, 5, 2 ) ); ?></small>
									</div>
								<?php endforeach; ?>
							</div>
						<?php else : ?>
							<div class="smc-empty"><?php esc_html_e( 'Ainda não há cliques registrados no período selecionado.', 'i9-monitoramento-de-cliques' ); ?></div>
						<?php endif; ?>
					</section>

					<section class="smc-panel">
						<div class="smc-section-title">
							<h2><?php esc_html_e( 'Cliques por categoria', 'i9-monitoramento-de-cliques' ); ?></h2>
							<span><?php esc_html_e( 'Distribuição', 'i9-monitoramento-de-cliques' ); ?></span>
						</div>
						<?php if ( $by_category ) : ?>
							<div class="smc-bars">
								<?php foreach ( $by_category as $r ) :
									$pct = $total ? round( 100 * $r->total / $total ) : 0;
									?>
									<div class="smc-bar">
										<div class="smc-bar-caption">
											<strong><?php echo esc_html( $categories[ $r->category ] ?? ucfirst( $r->category ) ); ?></strong>
											<span><?php echo esc_html( number_format_i18n( $r->total ) . ' · ' . $pct . '%' ); ?></span>
										</div>
										<div class="smc-bar-track"><i style="width:<?php echo (int) $pct; ?>%"></i></div>
									</div>
								<?php endforeach; ?>
							</div>
						<?php else : ?>
							<div class="smc-empty"><?php esc_html_e( 'Nenhuma categoria com cliques registrados.', 'i9-monitoramento-de-cliques' ); ?></div>
						<?php endif; ?>
					</section>
				</div>

				<?php
				$hour_counts = array_fill( 0, 24, 0 );
				foreach ( $hourly as $r ) {
					$hour_counts[ (int) $r->hour ] = (int) $r->total;
				}
				$max_hour   = max( 1, max( $hour_counts ) );
				$peak       = max( $hour_counts );
				$peak_hours = [];
				if ( $peak ) {
					foreach ( $hour_counts as $h => $n ) {
						if ( $n === $peak ) {
							$peak_hours[] = sprintf( '%02dh', $h );
						}
					}
				}
				?>
				<section class="smc-panel">
					<div class="smc-section-title">
						<div>
							<h2><?php esc_html_e( 'Horários de maior interação', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'Distribuição dos cliques registrados por hora (fuso horário do WordPress).', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
						<span>
							<?php
							if ( $peak ) {
								/* translators: 1: peak hours (e.g. 14h, 15h), 2: total clicks at peak hour */
								echo esc_html( sprintf( __( 'Pico: %1$s · %2$d cliques', 'i9-monitoramento-de-cliques' ), implode( ', ', $peak_hours ), $peak ) );
							} else {
								esc_html_e( 'Sem registros', 'i9-monitoramento-de-cliques' );
							}
							?>
						</span>
					</div>
					<div class="smc-hour-chart" role="img" aria-label="<?php esc_attr_e( 'Cliques por hora, das 0h às 23h', 'i9-monitoramento-de-cliques' ); ?>">
						<?php foreach ( $hour_counts as $h => $n ) :
							$height = $n ? max( 5, round( $n / $max_hour * 100 ) ) : 0;
							?>
							<div class="smc-hour-col" title="<?php echo esc_attr( sprintf( '%02d:00–%02d:59 — %d %s', $h, $h, $n, __( 'cliques', 'i9-monitoramento-de-cliques' ) ) ); ?>">
								<span><?php echo (int) $n; ?></span>
								<i style="height:<?php echo (int) $height; ?>%"></i>
								<small><?php echo esc_html( sprintf( '%02d', (int) $h ) ); ?>h</small>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			</details>

			<!-- Ranking de Botões e Destinos -->
			<details class="smc-fold smc-panel" id="smc-ranking">
				<summary>
					<span class="smc-fold-heading">
						<strong><?php esc_html_e( 'Botões, links e destinos', 'i9-monitoramento-de-cliques' ); ?></strong>
						<small><?php esc_html_e( 'Ranking de interações e destinos', 'i9-monitoramento-de-cliques' ); ?></small>
					</span>
					<span class="smc-fold-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-anchor">
					<div class="smc-analysis-heading">
						<h2><?php esc_html_e( 'Botões, links e destinos', 'i9-monitoramento-de-cliques' ); ?></h2>
						<p><?php esc_html_e( 'Ranking detalhado de todas as ações e páginas de origem.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</div>
				<section class="smc-panel smc-data-panel">
					<div class="smc-section-title">
						<div>
							<h2><?php esc_html_e( 'Cliques por botão e página', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'Identifique o nome do botão, onde foi clicado e seu destino.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
						<span><?php esc_html_e( 'Até 100 resultados', 'i9-monitoramento-de-cliques' ); ?></span>
					</div>
					<div class="smc-table-wrap">
						<table class="widefat smc-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Botão / Link', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Página de origem', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Categoria', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Destino', 'i9-monitoramento-de-cliques' ); ?></th>
									<th class="smc-number"><?php esc_html_e( 'Cliques', 'i9-monitoramento-de-cliques' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $by_button ) : ?>
									<tr><td colspan="5" class="smc-empty-cell"><?php esc_html_e( 'Nenhum clique registrado neste período.', 'i9-monitoramento-de-cliques' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $by_button as $r ) : ?>
										<tr>
											<td><strong><?php echo esc_html( $r->label ); ?></strong></td>
											<td><strong><?php echo esc_html( $r->source_title ?: __( 'Sem título', 'i9-monitoramento-de-cliques' ) ); ?></strong><small><?php echo esc_html( $r->source_path ); ?></small></td>
											<td><span class="smc-chip"><?php echo esc_html( $categories[ $r->category ] ?? $r->category ); ?></span></td>
											<td><span class="smc-url" title="<?php echo esc_attr( $r->target ); ?>"><?php echo esc_html( $r->target ); ?></span></td>
											<td class="smc-number"><strong><?php echo esc_html( number_format_i18n( $r->total ) ); ?></strong></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			</details>

			<!-- Páginas de Origem -->
			<details class="smc-fold smc-panel" id="smc-paginas">
				<summary>
					<span class="smc-fold-heading">
						<strong><?php esc_html_e( 'Páginas de origem', 'i9-monitoramento-de-cliques' ); ?></strong>
						<small><?php esc_html_e( 'Páginas com maior número de cliques', 'i9-monitoramento-de-cliques' ); ?></small>
					</span>
					<span class="smc-fold-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-anchor">
					<div class="smc-analysis-heading">
						<h2><?php esc_html_e( 'Páginas de origem', 'i9-monitoramento-de-cliques' ); ?></h2>
						<p><?php esc_html_e( 'Compare as páginas que geraram interações no período.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</div>
				<section class="smc-panel smc-data-panel">
					<div class="smc-section-title">
						<div>
							<h2><?php esc_html_e( 'Páginas com mais cliques', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'Quais páginas geraram mais interações.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
					</div>
					<div class="smc-table-wrap">
						<table class="widefat smc-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Página', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Endereço', 'i9-monitoramento-de-cliques' ); ?></th>
									<th class="smc-number"><?php esc_html_e( 'Cliques', 'i9-monitoramento-de-cliques' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $sources ) : ?>
									<tr><td colspan="3" class="smc-empty-cell"><?php esc_html_e( 'Nenhuma página com cliques no período.', 'i9-monitoramento-de-cliques' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $sources as $r ) : ?>
										<tr>
											<td><strong><?php echo esc_html( $r->source_title ?: __( 'Sem título', 'i9-monitoramento-de-cliques' ) ); ?></strong></td>
											<td><?php echo esc_html( $r->source_path ); ?></td>
											<td class="smc-number"><strong><?php echo esc_html( number_format_i18n( $r->total ) ); ?></strong></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			</details>

			<!-- Histórico Individual -->
			<details class="smc-fold smc-panel" id="smc-historico">
				<summary>
					<span class="smc-fold-heading">
						<strong><?php esc_html_e( 'Histórico individual', 'i9-monitoramento-de-cliques' ); ?></strong>
						<small><?php esc_html_e( 'Registros recentes e pesquisa por clique', 'i9-monitoramento-de-cliques' ); ?></small>
					</span>
					<span class="smc-fold-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-anchor">
					<div class="smc-analysis-heading">
						<h2><?php esc_html_e( 'Histórico individual', 'i9-monitoramento-de-cliques' ); ?></h2>
						<p><?php esc_html_e( 'Consulte a data, a hora e a origem de cada clique, sem precisar exportar o relatório.', 'i9-monitoramento-de-cliques' ); ?></p>
					</div>
				</div>
				<section class="smc-panel smc-data-panel">
					<div class="smc-section-title">
						<div>
							<h2><?php esc_html_e( 'Histórico de cliques', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'Últimos 100 eventos do período, com data e hora registradas no WordPress.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
						<a class="button" href="<?php echo esc_url( $history_export ); ?>"><?php esc_html_e( 'Exportar histórico CSV', 'i9-monitoramento-de-cliques' ); ?></a>
					</div>
					<div class="smc-history-tools">
						<label for="smc-search-events"><?php esc_html_e( 'Pesquisar no histórico', 'i9-monitoramento-de-cliques' ); ?></label>
						<input id="smc-search-events" type="search" placeholder="<?php esc_attr_e( 'Buscar botão, página, categoria ou destino…', 'i9-monitoramento-de-cliques' ); ?>" aria-label="<?php esc_attr_e( 'Pesquisar histórico de cliques', 'i9-monitoramento-de-cliques' ); ?>">
					</div>
					<div class="smc-table-wrap">
						<table id="smc-historico-tabela" class="widefat smc-table">
							<thead>
								<tr>
									<th class="smc-col-date" style="white-space:nowrap!important;min-width:115px;width:115px;text-align:center;word-break:normal!important;overflow-wrap:normal!important;"><?php esc_html_e( 'Data', 'i9-monitoramento-de-cliques' ); ?></th>
									<th class="smc-col-time" style="white-space:nowrap!important;min-width:80px;width:80px;text-align:center;word-break:normal!important;overflow-wrap:normal!important;"><?php esc_html_e( 'Hora', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Botão / Link', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Página de origem', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Categoria', 'i9-monitoramento-de-cliques' ); ?></th>
									<th><?php esc_html_e( 'Destino registrado', 'i9-monitoramento-de-cliques' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $recent ) : ?>
									<tr><td colspan="6"><?php esc_html_e( 'Nenhum clique no período.', 'i9-monitoramento-de-cliques' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $recent as $r ) : ?>
										<tr>
											<td class="smc-col-date" style="white-space:nowrap!important;min-width:115px;width:115px;text-align:center;word-break:normal!important;overflow-wrap:normal!important;"><?php echo esc_html( self::format_date( $r->occurred_at ) ); ?></td>
											<td class="smc-col-time" style="white-space:nowrap!important;min-width:80px;width:80px;text-align:center;word-break:normal!important;overflow-wrap:normal!important;"><?php echo esc_html( self::format_time( $r->occurred_at ) ); ?></td>
											<td><strong><?php echo esc_html( $r->label ); ?></strong></td>
											<td><?php echo esc_html( $r->source_title ?: $r->source_path ); ?></td>
											<td><?php echo esc_html( $categories[ $r->category ] ?? $r->category ); ?></td>
											<td><span class="smc-url" title="<?php echo esc_attr( $r->target ); ?>"><?php echo esc_html( $r->target ); ?></span></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			</details>

			<footer class="smc-footer"><?php esc_html_e( 'i9 Monitoramento de Cliques · Os dados pertencem a este site WordPress.', 'i9-monitoramento-de-cliques' ); ?></footer>
		</div>
		<?php
	}

	/**
	 * Renderiza a página de configurações.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opt           = self::options();
		$brand_name    = trim( (string) ( $opt['brand_name'] ?? '' ) );
		$brand_logo_id = absint( $opt['brand_logo_id'] ?? 0 );

		$brand_preview = $brand_logo_id ? wp_get_attachment_image(
			$brand_logo_id,
			'medium',
			false,
			[
				'id'    => 'smc-brand-preview',
				'style' => 'max-height:95px;max-width:210px;width:auto;height:auto;object-fit:contain;',
			]
		) : '<img src="' . esc_url( plugins_url( 'assets/i9-default-logo.png', __FILE__ ) ) . '" alt="' . esc_attr__( 'Logotipo padrão', 'i9-monitoramento-de-cliques' ) . '" style="max-height:95px;max-width:210px;width:auto;height:auto;object-fit:contain;">';
		?>
		<div class="wrap smc-admin smc-config-page">
			<header class="smc-header">
				<div>
					<span class="smc-eyebrow"><?php esc_html_e( 'MONITORAMENTO DE CLIQUES', 'i9-monitoramento-de-cliques' ); ?></span>
					<h1><?php esc_html_e( 'Configurações', 'i9-monitoramento-de-cliques' ); ?></h1>
					<p><?php esc_html_e( 'Gerencie o rastreamento, a identidade dos relatórios PDF e o armazenamento de dados.', 'i9-monitoramento-de-cliques' ); ?></p>
				</div>
				<div class="smc-header-actions">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=salvata-cliques' ) ); ?>"><?php esc_html_e( 'Ver painel', 'i9-monitoramento-de-cliques' ); ?></a>
				</div>
			</header>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.
			if ( isset( $_GET['updated'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configurações salvas com sucesso.', 'i9-monitoramento-de-cliques' ); ?></p></div>
			<?php endif; ?>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.
			if ( isset( $_GET['smc_reset'] ) && $_GET['smc_reset'] === 'success' ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Todos os registros de cliques foram apagados. A contagem foi reiniciada; as configurações foram preservadas.', 'i9-monitoramento-de-cliques' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="smc-config-form">
				<?php wp_nonce_field( 'i9mc_save' ); ?>
				<input type="hidden" name="action" value="smc_save">

				<details class="smc-panel smc-settings" open>
					<summary>
						<span><strong><?php esc_html_e( 'Configurações do monitoramento', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Ativação, exclusões básicas e preferências gerais.', 'i9-monitoramento-de-cliques' ); ?></small></span>
						<span class="smc-chevron" aria-hidden="true"></span>
					</summary>
					<div class="smc-settings-body">
						<div class="smc-setting-list">
							<?php
							$general = [
								'enabled'         => [ __( 'Ativar monitoramento', 'i9-monitoramento-de-cliques' ), __( 'Registrar interações de visitantes no site.', 'i9-monitoramento-de-cliques' ) ],
								'require_consent' => [ __( 'Exigir consentimento prévio (LGPD / GDPR)', 'i9-monitoramento-de-cliques' ), __( 'Respeita o consentimento estatístico via WP Consent API ou Complianz antes de registrar eventos.', 'i9-monitoramento-de-cliques' ) ],
								'exclude_admin'   => [ __( 'Ignorar administradores', 'i9-monitoramento-de-cliques' ), __( 'Evita incluir seus próprios testes nas métricas.', 'i9-monitoramento-de-cliques' ) ],
								'exclude_bots'    => [ __( 'Ignorar navegadores automatizados', 'i9-monitoramento-de-cliques' ), __( 'Reduz eventos de robôs conhecidos.', 'i9-monitoramento-de-cliques' ) ],
							];
							foreach ( $general as $key => $labels ) :
								?>
								<label class="smc-setting">
									<span><strong><?php echo esc_html( $labels[0] ); ?></strong><small><?php echo esc_html( $labels[1] ); ?></small></span>
									<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $opt[ $key ] ) ); ?>>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				</details>

				<details class="smc-panel smc-settings" open>
					<summary>
						<span><strong><?php esc_html_e( 'O que monitorar', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Escolha os tipos de interação que devem gerar registros.', 'i9-monitoramento-de-cliques' ); ?></small></span>
						<span class="smc-chevron" aria-hidden="true"></span>
					</summary>
					<div class="smc-settings-body">
						<div class="smc-brand-settings is-tight">
							<p><?php esc_html_e( 'Botões têm prioridade sobre links comuns. Para monitorar apenas links externos, desmarque Botões e Links internos.', 'i9-monitoramento-de-cliques' ); ?></p>
							<?php
							$what = [
								'track_buttons'  => [ __( 'Botões e chamadas para ação', 'i9-monitoramento-de-cliques' ), __( 'Inclui botões de contato, WhatsApp, compra e elementos com aparência de botão.', 'i9-monitoramento-de-cliques' ) ],
								'track_internal' => [ __( 'Links internos', 'i9-monitoramento-de-cliques' ), __( 'Links comuns que levam para páginas do próprio site.', 'i9-monitoramento-de-cliques' ) ],
								'track_external' => [ __( 'Links externos', 'i9-monitoramento-de-cliques' ), __( 'Links comuns que levam para outros domínios.', 'i9-monitoramento-de-cliques' ) ],
								'track_forms'    => [ __( 'Interações com formulários', 'i9-monitoramento-de-cliques' ), __( 'Tentativas e confirmações de envio de formulários compatíveis.', 'i9-monitoramento-de-cliques' ) ],
							];
							foreach ( $what as $key => $labels ) :
								?>
								<label class="smc-setting">
									<span><strong><?php echo esc_html( $labels[0] ); ?></strong><small><?php echo esc_html( $labels[1] ); ?></small></span>
									<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $opt[ $key ] ) ); ?>>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'As preferências afetam somente novos cliques e não apagam registros existentes.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
					</div>
				</details>

				<details class="smc-panel smc-settings">
					<summary>
						<span><strong><?php esc_html_e( 'Onde monitorar', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Defina em quais áreas do site os cliques devem ser capturados.', 'i9-monitoramento-de-cliques' ); ?></small></span>
						<span class="smc-chevron" aria-hidden="true"></span>
					</summary>
					<div class="smc-settings-body">
						<div class="smc-brand-settings is-tight">
							<?php
							$where_opts = [
								'track_header'  => [ __( 'Cabeçalho e menus', 'i9-monitoramento-de-cliques' ), __( 'Inclui a navegação principal e menus superiores.', 'i9-monitoramento-de-cliques' ) ],
								'track_footer'  => [ __( 'Rodapé', 'i9-monitoramento-de-cliques' ), __( 'Links e botões localizados no rodapé.', 'i9-monitoramento-de-cliques' ) ],
								'track_content' => [ __( 'Conteúdo e demais áreas', 'i9-monitoramento-de-cliques' ), __( 'Corpo da página, barras laterais e outras seções.', 'i9-monitoramento-de-cliques' ) ],
							];
							foreach ( $where_opts as $key => $labels ) :
								?>
								<label class="smc-setting">
									<span><strong><?php echo esc_html( $labels[0] ); ?></strong><small><?php echo esc_html( $labels[1] ); ?></small></span>
									<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $opt[ $key ] ) ); ?>>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				</details>

				<details class="smc-panel smc-settings">
					<summary>
						<span><strong><?php esc_html_e( 'Identidade dos relatórios PDF', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Nome e logotipo exibidos no cabeçalho dos relatórios.', 'i9-monitoramento-de-cliques' ); ?></small></span>
						<span class="smc-chevron" aria-hidden="true"></span>
					</summary>
					<div class="smc-settings-body">
						<div class="smc-brand-settings">
							<p><?php esc_html_e( 'Personalize o nome da organização e o logotipo exibido nos relatórios em PDF.', 'i9-monitoramento-de-cliques' ); ?></p>
							<label for="smc-brand-name"><strong><?php esc_html_e( 'Nome da empresa, instituição ou projeto', 'i9-monitoramento-de-cliques' ); ?></strong></label>
							<input type="text" class="regular-text" maxlength="100" id="smc-brand-name" name="brand_name" value="<?php echo esc_attr( $brand_name ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
							
							<div class="smc-brand-preview" id="smc-brand-preview-wrap">
								<?php echo $brand_preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
							<input type="hidden" id="smc-brand-logo-id" name="brand_logo_id" value="<?php echo esc_attr( $brand_logo_id ); ?>">
							<div class="smc-brand-actions">
								<button type="button" class="button" id="smc-pick-logo"><?php esc_html_e( 'Escolher logotipo', 'i9-monitoramento-de-cliques' ); ?></button>
								<button type="button" class="button" id="smc-remove-logo"><?php esc_html_e( 'Remover logotipo', 'i9-monitoramento-de-cliques' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'Utilize uma imagem PNG ou JPG da Biblioteca de Mídia.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
					</div>
				</details>

				<details class="smc-panel smc-settings">
					<summary>
						<span><strong><?php esc_html_e( 'Dados e análise', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Controle a retenção dos registros e o período considerado oficial.', 'i9-monitoramento-de-cliques' ); ?></small></span>
						<span class="smc-chevron" aria-hidden="true"></span>
					</summary>
					<div class="smc-settings-body">
						<div class="smc-setting-list">
							<label class="smc-setting">
								<span><strong><?php esc_html_e( 'Retenção de dados (dias)', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Registros mais antigos que este período serão excluídos automaticamente.', 'i9-monitoramento-de-cliques' ); ?></small></span>
								<input type="number" min="30" max="1095" name="retention" value="<?php echo esc_attr( $opt['retention'] ); ?>">
							</label>
							<label class="smc-setting">
								<span><strong><?php esc_html_e( 'Início da análise oficial', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Oculta eventos anteriores a esta data dos relatórios e do painel sem apagá-los.', 'i9-monitoramento-de-cliques' ); ?></small></span>
								<input type="date" name="analysis_start" value="<?php echo esc_attr( $opt['analysis_start'] ?? '' ); ?>">
							</label>
							<label class="smc-setting">
								<span><strong><?php esc_html_e( 'Excluir dados ao desinstalar', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Se desmarcado (padrão), o histórico é preservado caso o plugin seja desinstalado e reinstalado. Marque para apagar permanentemente a tabela e todos os registros caso o plugin seja excluído.', 'i9-monitoramento-de-cliques' ); ?></small></span>
								<input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( ! empty( $opt['delete_on_uninstall'] ) ); ?>>
							</label>
						</div>
					</div>
				</details>

				<div class="smc-panel smc-save-panel">
					<div class="smc-save-actions">
						<div>
							<h2><?php esc_html_e( 'Salvar alterações', 'i9-monitoramento-de-cliques' ); ?></h2>
							<p><?php esc_html_e( 'As preferências serão aplicadas aos novos registros e relatórios.', 'i9-monitoramento-de-cliques' ); ?></p>
						</div>
						<button class="button button-primary" type="submit"><?php esc_html_e( 'Salvar configurações', 'i9-monitoramento-de-cliques' ); ?></button>
					</div>
				</div>
			</form>

			<!-- Zerar registros -->
			<details class="smc-panel smc-settings smc-reset-panel">
				<summary>
					<span><strong><?php esc_html_e( 'Gerenciamento de dados — zerar cliques', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Apague todos os registros quando quiser iniciar uma nova contagem.', 'i9-monitoramento-de-cliques' ); ?></small></span>
					<span class="smc-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-settings-body">
					<p><strong><?php esc_html_e( 'Atenção:', 'i9-monitoramento-de-cliques' ); ?></strong> <?php esc_html_e( 'esta ação apaga permanentemente todos os cliques registrados neste site. Recomendamos exportar o CSV ou realizar um backup antes de continuar.', 'i9-monitoramento-de-cliques' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="smc_reset">
						<?php wp_nonce_field( 'i9mc_reset' ); ?>
						<div class="smc-reset-controls">
							<label for="smc-reset-confirm"><strong><?php esc_html_e( 'Digite ZERAR para confirmar:', 'i9-monitoramento-de-cliques' ); ?></strong></label>
							<input id="smc-reset-confirm" type="text" name="confirmation" required autocomplete="off" pattern="ZERAR" placeholder="ZERAR">
							<button class="button smc-reset-button" type="submit"><?php esc_html_e( 'Zerar todos os cliques', 'i9-monitoramento-de-cliques' ); ?></button>
						</div>
					</form>
				</div>
			</details>

			<!-- Instruções e Boas Práticas -->
			<details class="smc-panel smc-help">
				<summary>
					<span><strong><?php esc_html_e( 'Como identificar ou ignorar botões específicos', 'i9-monitoramento-de-cliques' ); ?></strong><small><?php esc_html_e( 'Orientações práticas para IDs, rótulos e exclusão de cliques.', 'i9-monitoramento-de-cliques' ); ?></small></span>
					<span class="smc-chevron" aria-hidden="true"></span>
				</summary>
				<div class="smc-settings-body">
					<p><?php esc_html_e( 'O monitoramento identifica automaticamente cliques em links, botões e outros elementos compatíveis. Para identificar automaticamente pelo ID, defina por exemplo id="botao-orcamento" no botão ou link. O plugin também reconhece IDs no contêiner de botões do WordPress, como <div id="contato" class="wp-block-button">.', 'i9-monitoramento-de-cliques' ); ?></p>
					<p><?php esc_html_e( 'Para personalizar manualmente, use data-smc-label="Solicitar orçamento", que tem prioridade sobre o ID. A categoria pode ser definida por data-smc-category="botao".', 'i9-monitoramento-de-cliques' ); ?></p>
					<p><?php esc_html_e( 'Para ignorar um botão no editor de blocos, selecione-o e informe smc-ignore em Avançado → Classes CSS adicionais. Para HTML personalizado, use data-smc-ignore="1" no elemento ou no contêiner.', 'i9-monitoramento-de-cliques' ); ?></p>
				</div>
			</details>


			<footer class="smc-footer"><?php esc_html_e( 'i9 Monitoramento de Cliques · Os dados pertencem a este site WordPress.', 'i9-monitoramento-de-cliques' ); ?></footer>
		</div>
		<?php
	}

	/**
	 * Salva as configurações submetidas pelo formulário.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'i9-monitoramento-de-cliques' ) );
		}
		if ( ! check_admin_referer( 'i9mc_save', '_wpnonce', false ) ) { check_admin_referer( 'smc_save' ); }

		$v = [];
		foreach ( [ 'enabled', 'require_consent', 'exclude_admin', 'exclude_bots', 'track_buttons', 'track_internal', 'track_external', 'track_header', 'track_footer', 'track_content', 'track_forms', 'delete_on_uninstall' ] as $k ) {
			$v[ $k ] = isset( $_POST[ $k ] ) ? 1 : 0;
		}

		$start               = isset( $_POST['analysis_start'] ) ? sanitize_text_field( wp_unslash( $_POST['analysis_start'] ) ) : '';
		$v['consent']        = $v['require_consent'];
		$v['analysis_start'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ? $start : '';
		$v['retention']      = min( 1095, max( 30, absint( $_POST['retention'] ?? 365 ) ) );
		$v['brand_name']     = sanitize_text_field( wp_unslash( $_POST['brand_name'] ?? '' ) );
		$v['brand_name']     = substr( $v['brand_name'], 0, 100 );

		$logo_id            = absint( $_POST['brand_logo_id'] ?? 0 );
		$v['brand_logo_id'] = ( $logo_id && wp_attachment_is_image( $logo_id ) ) ? $logo_id : 0;

		update_option( self::OPTION, $v );
		update_option( self::LEGACY_OPTION, $v );
		wp_safe_redirect( admin_url( 'admin.php?page=smc-configuracoes&updated=1' ) );
		exit;
	}

	/**
	 * Limpa todos os cliques registrados.
	 */
	public static function reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'i9-monitoramento-de-cliques' ) );
		}
		if ( ! check_admin_referer( 'i9mc_reset', '_wpnonce', false ) ) { check_admin_referer( 'smc_reset' ); }

		$confirmation = isset( $_POST['confirmation'] ) ? sanitize_text_field( wp_unslash( $_POST['confirmation'] ) ) : '';
		if ( $confirmation !== 'ZERAR' ) {
			wp_die( esc_html__( 'Confirmação inválida. Digite ZERAR para continuar.', 'i9-monitoramento-de-cliques' ) );
		}

		global $wpdb;
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed table name.
		$result = $wpdb->query( "DELETE FROM {$table}" );
		if ( $result === false ) {
			wp_die( esc_html__( 'Não foi possível apagar os registros. Verifique o banco de dados.', 'i9-monitoramento-de-cliques' ) );
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'smc-configuracoes', 'smc_reset' => 'success' ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Exportação do histórico individual completo em CSV.
	 */
	public static function history_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'i9-monitoramento-de-cliques' ) );
		}
		check_admin_referer( 'smc_history_csv' );

		global $wpdb;
		[ $from, $to, $category ] = self::filters();
		$table = self::table();
		$where = self::where( $from, $to, $category );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="historico-cliques-' . sanitize_file_name( $from . '-' . $to ) . '.csv"' );

		echo "\xEF\xBB\xBF"; // BOM UTF-8 para Excel
		$f = fopen( 'php://output', 'w' );
		fputcsv( $f, [ 'Data', 'Hora', 'Botão', 'Categoria', 'Página', 'Caminho', 'Destino', 'Tipo de destino', 'Teste' ], ';' );

		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is prepared parameters.
			$rows = $wpdb->get_results( "SELECT id, occurred_at, label, category, source_title, source_path, target, destination_kind, is_test FROM $table WHERE $where AND id > " . intval( $last ) . ' ORDER BY id ASC LIMIT 500' );
			foreach ( $rows as $r ) {
				$last   = (int) $r->id;
				$values = [
					self::format_date( $r->occurred_at ),
					self::format_time( $r->occurred_at ),
					$r->label,
					$r->category,
					$r->source_title,
					$r->source_path,
					$r->target,
					$r->destination_kind,
					$r->is_test,
				];
				// Prevenção contra injeção de fórmulas CSV no Excel
				$values = array_map( function( $v ) {
					$v = (string) $v;
					return preg_match( '/^[=+@\-\t\r]/', $v ) ? "'" . $v : $v;
				}, $values );
				fputcsv( $f, $values, ';' );
			}
		} while ( count( $rows ) === 500 );

		exit;
	}

	/**
	 * Exportação resumida em CSV.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'i9-monitoramento-de-cliques' ) );
		}
		check_admin_referer( 'smc_export' );

		global $wpdb;
		[ $from, $to, $category ] = self::filters();
		$table = self::table();
		$where = self::where( $from, $to, $category );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="monitoramento-cliques-' . sanitize_file_name( $from . '-' . $to ) . '.csv"' );

		echo "\xEF\xBB\xBF";
		$f = fopen( 'php://output', 'w' );
		fputcsv( $f, [ 'Data', 'Categoria', 'Nome do botão', 'Destino', 'Página de origem', 'Nome da página', 'Cliques' ], ';' );

		$offset = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is prepared parameters.
			$rows = $wpdb->get_results( "SELECT day, category, label, target, source_path, source_title, COUNT(*) AS total FROM $table WHERE $where GROUP BY day, category, label, target, source_path, source_title ORDER BY day DESC LIMIT 500 OFFSET " . intval( $offset ) );
			foreach ( $rows as $r ) {
				$values = [
					self::format_date( $r->day ),
					$r->category,
					$r->label,
					$r->target,
					$r->source_path,
					$r->source_title,
					$r->total,
				];
				$values = array_map( function( $v ) {
					$v = (string) $v;
					return preg_match( '/^[=+@\-\t\r]/', $v ) ? "'" . $v : $v;
				}, $values );
				fputcsv( $f, $values, ';' );
			}
			$offset += 500;
		} while ( count( $rows ) === 500 );

		exit;
	}

	/**
	 * Geração e download do relatório em PDF nativo.
	 */
	public static function pdf() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'i9-monitoramento-de-cliques' ) );
		}
		check_admin_referer( 'smc_pdf' );

		$type     = isset( $_GET['type'] ) && sanitize_key( $_GET['type'] ) === 'completo' ? 'completo' : 'resumido';
		$period   = isset( $_GET['period'] ) ? sanitize_key( $_GET['period'] ) : '30';
		$category = isset( $_GET['category'] ) ? sanitize_key( $_GET['category'] ) : 'todos';

		$cats = [
			'todos'        => __( 'Todas', 'i9-monitoramento-de-cliques' ),
			'edital'       => __( 'Editais', 'i9-monitoramento-de-cliques' ),
			'pdf'          => __( 'PDFs', 'i9-monitoramento-de-cliques' ),
			'whatsapp'     => __( 'WhatsApp', 'i9-monitoramento-de-cliques' ),
			'inscricao'    => __( 'Inscrições', 'i9-monitoramento-de-cliques' ),
			'externo'      => __( 'Externos', 'i9-monitoramento-de-cliques' ),
			'botao'        => __( 'Botões', 'i9-monitoramento-de-cliques' ),
			'interno'      => __( 'Links internos', 'i9-monitoramento-de-cliques' ),
			'form_attempt' => __( 'Formulários: tentativas', 'i9-monitoramento-de-cliques' ),
			'form_success' => __( 'Formulários: sucessos', 'i9-monitoramento-de-cliques' ),
		];
		if ( ! isset( $cats[ $category ] ) ) {
			$category = 'todos';
		}

		$to   = wp_date( 'Y-m-d' );
		$from = wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS );

		if ( in_array( $period, [ '7', '14', '30', '60', '90' ], true ) ) {
			$from = wp_date( 'Y-m-d', time() - ( (int) $period - 1 ) * DAY_IN_SECONDS );
		} elseif ( $period === 'custom' ) {
			$f = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
			$t = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $t ) || ! checkdate( (int) substr( $f, 5, 2 ), (int) substr( $f, 8, 2 ), (int) substr( $f, 0, 4 ) ) || ! checkdate( (int) substr( $t, 5, 2 ), (int) substr( $t, 8, 2 ), (int) substr( $t, 0, 4 ) ) ) {
				wp_die( esc_html__( 'Datas inválidas.', 'i9-monitoramento-de-cliques' ) );
			}
			$from = min( $f, $t );
			$to   = max( $f, $t );
			if ( strtotime( $to ) - strtotime( $from ) > 366 * 5 * DAY_IN_SECONDS ) {
				wp_die( esc_html__( 'Intervalo máximo permitido: 5 anos.', 'i9-monitoramento-de-cliques' ) );
			}
		}

		global $wpdb;
		$table = self::table();
		$where = self::where( $from, $to, $category );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed identifier, $where is composed exclusively of parameters prepared via $wpdb->prepare().
		$total        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
		$unique       = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT CONCAT(source_path,'|',label,'|',target)) FROM $table WHERE $where" );
		$pages        = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT source_path) FROM $table WHERE $where" );
		$catsrows     = $wpdb->get_results( "SELECT category, COUNT(*) AS total FROM $table WHERE $where GROUP BY category ORDER BY total DESC" );
		$buttons      = $wpdb->get_results( "SELECT source_path, MAX(source_title) AS source_title, label, target, category, COUNT(*) AS total FROM $table WHERE $where GROUP BY source_path, label, target, category ORDER BY total DESC" );
		$sources      = $wpdb->get_results( "SELECT source_path, MAX(source_title) AS source_title, COUNT(*) AS total FROM $table WHERE $where GROUP BY source_path ORDER BY total DESC LIMIT 1000" );
		$daily        = $wpdb->get_results( "SELECT day, COUNT(*) AS total FROM $table WHERE $where GROUP BY day ORDER BY day ASC LIMIT 2000" );
		$tz_offset    = (int) wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );
		$hourly       = $wpdb->get_results( $wpdb->prepare( "SELECT HOUR(DATE_ADD(occurred_at, INTERVAL %d SECOND)) AS hour, COUNT(*) AS total FROM $table WHERE $where GROUP BY HOUR(DATE_ADD(occurred_at, INTERVAL %d SECOND)) ORDER BY hour", $tz_offset, $tz_offset ) );
		$destinations = self::destination_counts( $table, $where );
		$internal_clicks = $destinations['interno'];
		$external_clicks = $destinations['externo'];
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$visits_where   = $wpdb->prepare( 'day BETWEEN %s AND %s', $from, $to );
		$analysis_start = self::options()['analysis_start'] ?? '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $analysis_start ) ) {
			$visits_where .= $wpdb->prepare( ' AND day >= %s', $analysis_start );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter flag.
		if ( ! empty( $_GET['exclude_tests'] ) ) {
			$visits_where .= ' AND is_test = 0';
		}
		$visit_stats = self::visitor_stats( $table, $visits_where, $category );

		require_once plugin_dir_path( __FILE__ ) . 'includes-pdf.php';

		$branding   = self::options();
		$brand_name = trim( (string) ( $branding['brand_name'] ?? '' ) );
		if ( $brand_name === '' ) {
			$brand_name = get_bloginfo( 'name' );
		}

		$brand_logo_path = '';
		$temporary_logo  = '';
		$logo_id         = absint( $branding['brand_logo_id'] ?? 0 );

		if ( $logo_id && wp_attachment_is_image( $logo_id ) ) {
			$source = get_attached_file( $logo_id );
			if ( $source && is_readable( $source ) ) {
				$info   = @getimagesize( $source );
				$mime   = $info['mime'] ?? '';
				$editor = wp_get_image_editor( $source );
				if ( ! is_wp_error( $editor ) ) {
					$editor->resize( 600, 450, false );
					$ext  = ( $mime === 'image/png' ) ? 'png' : 'jpg';
					$temp = wp_tempnam( 'smc-logo.' . $ext );
					if ( $temp ) {
						$saved = $editor->save( $temp, $mime === 'image/png' ? 'image/png' : 'image/jpeg' );
						if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
							$brand_logo_path = $saved['path'];
							$temporary_logo  = $saved['path'];
						} elseif ( is_file( $temp ) ) {
							wp_delete_file( $temp );
						}
					}
				}
				if ( ! $brand_logo_path ) {
					$brand_logo_path = $source;
				}
			}
		}

		if ( ! $brand_logo_path && file_exists( plugin_dir_path( __FILE__ ) . 'assets/i9-default-logo.png' ) ) {
			$brand_logo_path = plugin_dir_path( __FILE__ ) . 'assets/i9-default-logo.png';
		}

		$pdf = new Monitoramento_Cliques_Universal_PDF( $brand_name );
		$pdf->intro(
			get_bloginfo( 'name' ),
			$from,
			$to,
			$type === 'completo' ? __( 'RELATÓRIO COMPLETO', 'i9-monitoramento-de-cliques' ) : __( 'RELATÓRIO EXECUTIVO', 'i9-monitoramento-de-cliques' ),
			$brand_logo_path,
			$brand_name
		);

		if ( $temporary_logo && is_file( $temporary_logo ) ) {
			wp_delete_file( $temporary_logo );
		}

		$leader = $cats[ $catsrows[0]->category ] ?? '—';
		$pdf->metrics( number_format_i18n( $total ), number_format_i18n( $unique ), number_format_i18n( $pages ), $leader, $internal_clicks, $external_clicks );

		$session_summary = [
			[ __( 'Visitantes estimados', 'i9-monitoramento-de-cliques' ), number_format_i18n( $visit_stats['visitors'] ) ],
			[ __( 'Sessões identificadas', 'i9-monitoramento-de-cliques' ), number_format_i18n( $visit_stats['sessions'] ) ],
			[ __( 'Páginas visualizadas', 'i9-monitoramento-de-cliques' ), number_format_i18n( $visit_stats['pageviews'] ) ],
			[ __( 'Cliques vinculados', 'i9-monitoramento-de-cliques' ), number_format_i18n( $visit_stats['clicks'] ) ],
			[ __( 'Cliques por sessão', 'i9-monitoramento-de-cliques' ), $visit_stats['sessions'] ? number_format_i18n( $visit_stats['clicks'] / $visit_stats['sessions'], 1 ) : '—' ],
			[ __( 'Tempo médio observado', 'i9-monitoramento-de-cliques' ), self::format_observed( $visit_stats['avg_seconds'] ) ],
		];
		$pdf->table( __( 'Visitantes e sessões — resumo', 'i9-monitoramento-de-cliques' ), [ __( 'Indicador', 'i9-monitoramento-de-cliques' ), __( 'Resultado', 'i9-monitoramento-de-cliques' ) ], $session_summary, [ 360, 151 ] );

		if ( $type === 'resumido' ) {
			$top = [];
			foreach ( array_slice( $buttons, 0, 5 ) as $r ) {
				$top[] = [ $r->label, $r->source_title ?: $r->source_path, $r->total ];
			}
			$pdf->table( __( 'Top 5 botões e links', 'i9-monitoramento-de-cliques' ), [ __( 'Botão / link', 'i9-monitoramento-de-cliques' ), __( 'Página de origem', 'i9-monitoramento-de-cliques' ), __( 'Cliques', 'i9-monitoramento-de-cliques' ) ], $top, [ 226, 225, 60 ] );

			$source_rows = [];
			foreach ( array_slice( $sources, 0, 5 ) as $r ) {
				$source_rows[] = [ $r->source_title ?: $r->source_path, $r->total ];
			}
			$pdf->table( __( 'Top 5 páginas com interação', 'i9-monitoramento-de-cliques' ), [ __( 'Página', 'i9-monitoramento-de-cliques' ), __( 'Cliques', 'i9-monitoramento-de-cliques' ) ], $source_rows, [ 410, 101 ] );

			if ( $total ) {
				/* translators: 1: total clicks, 2: total pages, 3: top page title/path, 4: top page clicks, 5: internal clicks, 6: external clicks, 7: leader category */
				$note_text = sprintf(
					/* translators: 1: total clicks, 2: total pages, 3: top page title/path, 4: top page clicks, 5: internal clicks, 6: external clicks, 7: leader category */
					__( 'Foram registrados %1$s cliques no período em %2$s páginas. A página com mais interações foi %3$s (%4$s cliques). Destinos internos: %5$s; externos: %6$s. Categoria líder: %7$s.', 'i9-monitoramento-de-cliques' ),
					number_format_i18n( $total ),
					number_format_i18n( $pages ),
					$sources[0]->source_title ?: $sources[0]->source_path,
					number_format_i18n( $sources[0]->total ),
					$internal_clicks,
					$external_clicks,
					$leader
				);
			} else {
				$note_text = __( 'Nenhum clique registrado no período selecionado.', 'i9-monitoramento-de-cliques' );
			}

			$pdf->note( __( 'Leitura executiva', 'i9-monitoramento-de-cliques' ), $note_text );
		} else {
			$pdf->bars( $catsrows, $total, $cats );
			$pdf->dailyChart( $daily, $from, $to );
			$pdf->hourlyChart( $hourly );

			$top = [];
			foreach ( $buttons as $r ) {
				$top[] = [ $r->label, $r->source_title ?: $r->source_path, $r->total ];
			}
			$pdf->table( __( 'Ranking completo de botões e links', 'i9-monitoramento-de-cliques' ), [ __( 'Botão / link', 'i9-monitoramento-de-cliques' ), __( 'Página de origem', 'i9-monitoramento-de-cliques' ), __( 'Cliques', 'i9-monitoramento-de-cliques' ) ], $top, [ 226, 225, 60 ] );

			$sourcerows = [];
			foreach ( $sources as $r ) {
				$sourcerows[] = [ $r->source_title ?: __( 'Sem título', 'i9-monitoramento-de-cliques' ), $r->source_path, $r->total ];
			}
			$pdf->table( __( 'Páginas de origem', 'i9-monitoramento-de-cliques' ), [ __( 'Página', 'i9-monitoramento-de-cliques' ), __( 'Endereço', 'i9-monitoramento-de-cliques' ), __( 'Cliques', 'i9-monitoramento-de-cliques' ) ], $sourcerows, [ 185, 266, 60 ] );

			$detail = [];
			foreach ( $buttons as $r ) {
				$detail[] = [ $r->label, $r->source_title ?: $r->source_path, $cats[ $r->category ] ?? $r->category, $r->target, $r->total ];
			}
			$pdf->table( __( 'Detalhamento por botão, página e destino', 'i9-monitoramento-de-cliques' ), [ __( 'Botão', 'i9-monitoramento-de-cliques' ), __( 'Página', 'i9-monitoramento-de-cliques' ), __( 'Categoria', 'i9-monitoramento-de-cliques' ), __( 'Destino', 'i9-monitoramento-de-cliques' ), __( 'Total', 'i9-monitoramento-de-cliques' ) ], $detail, [ 110, 110, 83, 163, 45 ] );

			$visitor_rows = [];
			foreach ( $visit_stats['top'] as $v ) {
				$last      = $v->last_click;
				$last_text = $last ? ( $last->label . ' / ' . ( $last->source_title ?: $last->source_path ) ) : __( 'Sem clique', 'i9-monitoramento-de-cliques' );
				$visitor_rows[] = [ substr( $v->visitor_id, 0, 8 ) . '…', $v->sessions, $v->pages, $v->clicks, self::format_observed( $v->avg_seconds ), $last_text, self::format_datetime( $v->last_seen ) ];
			}
			$pdf->table( __( 'Visitantes — últimas interações', 'i9-monitoramento-de-cliques' ), [ __( 'Visitante', 'i9-monitoramento-de-cliques' ), __( 'Sessões', 'i9-monitoramento-de-cliques' ), __( 'Páginas', 'i9-monitoramento-de-cliques' ), __( 'Cliques', 'i9-monitoramento-de-cliques' ), __( 'Tempo médio', 'i9-monitoramento-de-cliques' ), __( 'Último clique', 'i9-monitoramento-de-cliques' ), __( 'Última atividade', 'i9-monitoramento-de-cliques' ) ], $visitor_rows, [ 66, 42, 42, 42, 65, 153, 101 ] );

			$pdf->note( __( 'Histórico individual', 'i9-monitoramento-de-cliques' ), __( 'O histórico completo com data, hora, origem, destino e categoria está disponível para exportação CSV no painel WordPress.', 'i9-monitoramento-de-cliques' ) );
			$pdf->note( __( 'Interpretação dos dados', 'i9-monitoramento-de-cliques' ), __( 'Os rankings identificam botões, páginas de origem e destinos. A classificação interno/externo considera a URL de destino.', 'i9-monitoramento-de-cliques' ) );
		}

		$pdf->note( __( 'Metodologia e privacidade', 'i9-monitoramento-de-cliques' ), __( 'Visitantes e sessões são estimativas pseudônimas; nenhum endereço IP ou dado pessoal é armazenado no banco de dados.', 'i9-monitoramento-de-cliques' ) );
		$pdf->output( 'relatorio-monitoramento-cliques-' . sanitize_file_name( $type . '-' . $from . '-a-' . $to ) . '.pdf' );
	}

	/**
	 * Limpeza diária de registros antigos com base na retenção configurada.
	 */
	public static function cleanup() {
		global $wpdb;
		$days   = (int) self::options()['retention'];
		$cutoff = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal safely prefixed table name.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day < %s", $cutoff ) );
	}
}

// Alias de compatibilidade para integrações legadas
if ( ! class_exists( 'Salvata_Monitoramento_Cliques', false ) ) {
	class_alias( 'I9_Monitoramento_Cliques', 'Salvata_Monitoramento_Cliques' );
}

register_activation_hook( __FILE__, [ 'I9_Monitoramento_Cliques', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'I9_Monitoramento_Cliques', 'deactivate' ] );
add_action( 'plugins_loaded', [ 'I9_Monitoramento_Cliques', 'init' ] );
