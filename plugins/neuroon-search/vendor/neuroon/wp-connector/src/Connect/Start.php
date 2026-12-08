<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Connection\Panel;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Support\Text;
use Neuroon\Connector\Transport\HttpGateway;
use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Start {
	private const LIFETIME = 1800;

	private $metadata;
	private $pending;
	private $browser;
	private $gateway;
	private $connection;
	private $registry;

	public function __construct( Metadata $metadata, PendingRequest $pending, Browser $browser, HttpGateway $gateway, Connection $connection, Registry $registry ) {
		$this->metadata   = $metadata;
		$this->pending    = $pending;
		$this->browser    = $browser;
		$this->gateway    = $gateway;
		$this->connection = $connection;
		$this->registry   = $registry;
	}

	public function handle(): void {
		Module::require_capability();
		check_admin_referer( Module::START_ACTION, 'nrn_connector_nonce' );
		$site_url = get_site_url();
		if ( 'https' !== wp_parse_url( $site_url, PHP_URL_SCHEME ) || ! $this->browser->can_send() ) {
			Outcome::finish( Messages::not_public() );
		}
		$metadata = $this->metadata->for_issuer( Panel::api_origin( $this->connection->api_url() ) );
		if ( null === $metadata ) {
			Outcome::finish( Messages::unavailable() );
		}
		$state        = Secrets::random();
		$verifier     = Secrets::random();
		$challenge    = Secrets::random();
		$answer       = Secrets::random();
		$cookie       = Secrets::random();
		$redirect_uri = admin_url( 'admin-post.php?action=' . Module::CALLBACK_ACTION );
		$fields       = array(
			'response_type'               => 'code',
			'client_id'                   => Module::CLIENT_ID,
			'redirect_uri'                => $redirect_uri,
			'scope'                       => 'shop',
			'state'                       => $state,
			'code_challenge'              => Secrets::challenge_of( $verifier ),
			'code_challenge_method'       => 'S256',
			'site_url'                    => $site_url,
			'site_name'                   => $this->site_name( $site_url ),
			'site_locale'                 => get_locale(),
			'site_platform'               => 'wordpress',
			'site_verification_uri'       => rest_url( 'neuroon/v1/connect/verify' ),
			'site_verification_challenge' => $challenge,
			'site_verification_response'  => $answer,
			'gem'                         => Module::GEM,
			'installed_gems'              => $this->installed_gems(),
			'plugin_version'              => defined( 'NEUROON_VERSION' ) ? (string) NEUROON_VERSION : Version::CURRENT,
		);
		if ( ! ConnectContract::valid( 'par_request', $fields ) ) {
			Outcome::finish( Messages::unavailable() );
		}
		$this->pending->save(
			array(
				'user_id'               => get_current_user_id(),
				'cookie_digest'         => hash( 'sha256', $cookie ),
				'state'                 => $state,
				'code_verifier'         => $verifier,
				'challenge'             => $challenge,
				'verification_response' => $answer,
				'issuer'                => $metadata['issuer'],
				'redirect_uri'          => $redirect_uri,
				'gem'                   => Module::GEM,
			)
		);
		$par  = FormBody::post( $this->gateway, $metadata['pushed_authorization_request_endpoint'], $fields );
		$body = $par->body();
		if ( 201 !== $par->status() || null === $body || ! ConnectContract::valid( 'par_response', $body ) ) {
			$this->pending->forget();
			Outcome::finish( Messages::from_body( $body ) );
		}
		$this->browser->set_link( $cookie, time() + self::LIFETIME );
		$this->browser->no_referrer();
		$location = $metadata['authorization_endpoint'] . '?' . http_build_query(
			array(
				'client_id'   => Module::CLIENT_ID,
				'request_uri' => $body['request_uri'],
			)
		);
		$this->redirect( $location );
	}

	private function site_name( string $site_url ): string {
		$name = trim( (string) get_bloginfo( 'name' ) );
		return '' === $name ? (string) wp_parse_url( $site_url, PHP_URL_HOST ) : Text::clip( $name, 200 );
	}

	private function installed_gems(): array {
		$gems = array( Module::GEM );
		foreach ( $this->registry->installed_slugs() as $slug ) {
			$gems[] = preg_replace( '/^neuroon-/', '', $slug );
		}
		return array_values( array_unique( $gems ) );
	}

	private function redirect( string $location ): void {
		$host  = (string) wp_parse_url( $location, PHP_URL_HOST );
		$allow = static function ( $hosts ) use ( $host ) {
			return array_merge( (array) $hosts, array( $host ) );
		};
		add_filter( 'allowed_redirect_hosts', $allow );
		wp_safe_redirect( $location, 303 );
		remove_filter( 'allowed_redirect_hosts', $allow );
		exit;
	}
}
