<?php

namespace Neuroon\Connector\Connect;

defined( 'ABSPATH' ) || exit;

final class Module {
	public const CLIENT_ID       = 'neuroon-wordpress';
	public const GEM             = 'search';
	public const START_ACTION    = 'nrn_connector_oauth_start';
	public const CALLBACK_ACTION = 'nrn_connector_oauth_callback';
	public const COOKIE          = 'nrn_connector_oauth_link';
	public const SITE_URL_OPTION = 'nrn_connector_site_url';

	private $start;
	private $callback;
	private $verification;

	public function __construct( Start $start, Callback $callback, Verification $verification ) {
		$this->start        = $start;
		$this->callback     = $callback;
		$this->verification = $verification;
	}

	public function boot(): void {
		add_action( 'admin_post_' . self::START_ACTION, array( $this->start, 'handle' ) );
		add_action( 'admin_post_' . self::CALLBACK_ACTION, array( $this->callback, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::CALLBACK_ACTION, array( $this->callback, 'login' ) );
		add_action( 'rest_api_init', array( $this->verification, 'register' ) );
	}

	public static function cookie_options( int $expires ): array {
		return array(
			'expires'  => $expires,
			'path'     => ADMIN_COOKIE_PATH,
			'secure'   => true,
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	public static function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'neuroon-connector' ) );
		}
	}
}
