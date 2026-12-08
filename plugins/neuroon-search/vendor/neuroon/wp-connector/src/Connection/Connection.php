<?php

namespace Neuroon\Connector\Connection;

use Neuroon\Connector\Connect\Module;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class Connection {
	private const API_KEY      = 'nrn_connector_api_key';
	private const SHOP_ID      = 'nrn_connector_shop_id';
	private const VERIFIED     = 'nrn_connector_verified';
	private const CODE         = 'nrn_connector_verification_code';
	private const EVER         = 'nrn_connector_ever_connected';
	private const LEGACY_SLUG  = 'neuroon-search';
	private const PRODUCTION   = 'https://api.neuroon.ai/api';

	private $registry;
	private $adopting = false;

	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	public function boot(): void {
		add_action( 'add_option_neuroon_verified', array( $this, 'adopt_legacy' ) );
		add_action( 'update_option_neuroon_verified', array( $this, 'adopt_legacy' ) );
		add_action( 'deleted_option', array( $this, 'on_deleted_option' ) );
	}

	public function on_deleted_option( $option ): void {
		if ( 'neuroon_verified' === $option ) {
			$this->adopt_legacy();
		}
	}

	public function is_connected(): bool {
		return (bool) get_option( self::VERIFIED, false ) && '' !== $this->shop_id() && '' !== $this->api_key();
	}

	public function ever_connected(): bool {
		return (bool) get_option( self::EVER, false );
	}

	public function shop_id(): string {
		return (string) get_option( self::SHOP_ID, '' );
	}

	public function api_key(): string {
		$stored = (string) get_option( self::API_KEY, '' );
		return '' === $stored ? '' : Crypto::decrypt( $stored );
	}

	public function verification_code(): string {
		return (string) get_option( self::CODE, '' );
	}

	public function site_url(): string {
		$stored = (string) get_option( Module::SITE_URL_OPTION, '' );
		if ( '' === $stored && $this->is_connected() ) {
			$stored = $this->remember_site_url();
			do_action( 'neuroon_connector_site_url_adopted', $stored );
		}
		return $stored;
	}

	public function site_url_changed(): bool {
		$stored = $this->site_url();
		return $this->is_connected() && '' !== $stored && ! SiteUrl::same( $stored, get_site_url() );
	}

	public function api_url(): string {
		if ( defined( 'NEUROON_API_BASE_URL' ) ) {
			return (string) apply_filters( 'neuroon_api_base_url', NEUROON_API_BASE_URL );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$developer_url = (string) get_option( 'neuroon_dev_api_url', '' );
			if ( '' !== $developer_url ) {
				return (string) apply_filters( 'neuroon_api_base_url', rtrim( $developer_url, '/' ) );
			}
		}
		return (string) apply_filters( 'neuroon_api_base_url', self::PRODUCTION );
	}

	public function credentials(): Credentials {
		return new Credentials( $this->shop_id(), $this->api_key(), $this->api_url() );
	}

	public function store( string $shop_id, string $api_key, string $verification_code ): void {
		if ( $this->has_shop() && $this->shop_id() !== $shop_id ) {
			do_action( 'neuroon_connector_disconnecting', $this->shop_id() );
		}
		$this->write_connector( $shop_id, $api_key, $verification_code );
		$this->remember_site_url();
		if ( $this->legacy_search_installed() ) {
			$this->adopting = true;
			update_option( 'neuroon_api_key', Crypto::encrypt_legacy_search( $api_key ), false );
			update_option( 'neuroon_shop_id', $shop_id, false );
			update_option( 'neuroon_verification_code', $verification_code, false );
			update_option( 'neuroon_verified', true );
			$this->adopting = false;
		}
	}

	public function clear(): void {
		$this->disconnect_connector();
		if ( $this->legacy_search_installed() ) {
			$this->adopting = true;
			update_option( 'neuroon_verified', false );
			delete_option( 'neuroon_api_key' );
			delete_option( 'neuroon_shop_id' );
			delete_option( 'neuroon_verification_code' );
			$this->adopting = false;
		}
	}

	public function adopt_legacy(): void {
		if ( $this->adopting ) {
			return;
		}
		$legacy = $this->legacy_connection();
		if ( null === $legacy ) {
			$this->disconnect_connector();
			return;
		}
		if ( $this->has_shop() && $this->shop_id() !== $legacy[0] ) {
			do_action( 'neuroon_connector_disconnecting', $this->shop_id() );
		}
		$this->write_connector( $legacy[0], $legacy[1], $legacy[2] );
		$this->remember_site_url_if_missing();
	}

	public function legacy_key_saved(): void {
		$this->adopt_legacy();
	}

	public function import_legacy(): void {
		if ( $this->is_connected() ) {
			return;
		}
		$legacy = $this->legacy_connection();
		if ( null !== $legacy ) {
			$this->write_connector( $legacy[0], $legacy[1], $legacy[2] );
			$this->remember_site_url_if_missing();
		}
	}

	private function legacy_connection(): ?array {
		$shop_id = (string) get_option( 'neuroon_shop_id', '' );
		$api_key = Crypto::decrypt_legacy_search( (string) get_option( 'neuroon_api_key', '' ) );
		if ( ! get_option( 'neuroon_verified', false ) || '' === $shop_id || '' === $api_key ) {
			return null;
		}
		return array( $shop_id, $api_key, (string) get_option( 'neuroon_verification_code', '' ) );
	}

	private function write_connector( string $shop_id, string $api_key, string $verification_code ): void {
		update_option( self::API_KEY, Crypto::encrypt( $api_key ), false );
		update_option( self::SHOP_ID, $shop_id, false );
		update_option( self::CODE, $verification_code, false );
		update_option( self::VERIFIED, true );
		add_option( self::EVER, '1', '', false );
	}

	private function disconnect_connector(): void {
		if ( $this->has_shop() ) {
			do_action( 'neuroon_connector_disconnecting', $this->shop_id() );
		}
		delete_option( self::API_KEY );
		delete_option( self::SHOP_ID );
		delete_option( self::CODE );
		delete_option( self::VERIFIED );
		delete_option( Module::SITE_URL_OPTION );
	}

	private function remember_site_url(): string {
		$current = get_site_url();
		update_option( Module::SITE_URL_OPTION, $current, false );
		return $current;
	}

	private function remember_site_url_if_missing(): void {
		if ( '' === (string) get_option( Module::SITE_URL_OPTION, '' ) ) {
			$this->remember_site_url();
		}
	}

	private function has_shop(): bool {
		return '' !== $this->shop_id();
	}

	private function legacy_search_installed(): bool {
		return in_array( self::LEGACY_SLUG, $this->registry->installed_slugs(), true );
	}
}
