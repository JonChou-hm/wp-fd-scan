<?php

namespace Neuroon\Connector\Identity;

use Neuroon\Connector\Consent\Banner;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Support\Clock;
use Neuroon\Connector\Support\OriginGuard;

defined( 'ABSPATH' ) || exit;

final class VisitorCookie {
	private const LIFETIME      = 15552000;
	private const REISSUE_AFTER = Identity::REISSUE_AFTER_DAYS * 86400;

	private $identity;
	private $merchant;
	private $banner;
	private $jar;
	private $clock;

	public function __construct( Identity $identity, MerchantSwitch $merchant, Banner $banner, CookieJar $jar, Clock $clock ) {
		$this->identity = $identity;
		$this->merchant = $merchant;
		$this->banner   = $banner;
		$this->jar      = $jar;
		$this->clock    = $clock;
	}

	public function boot(): void {
		add_action( 'template_redirect', array( $this, 'on_page' ), 20, 0 );
		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_add_to_cart', array( $this, 'on_cart_change' ), 20, 0 );
		}
		add_action( 'wp_ajax_nopriv_neuroon_refresh_token', array( $this, 'on_token_refresh' ), 1, 0 );
		add_action( 'wp_ajax_neuroon_refresh_token', array( $this, 'on_token_refresh' ), 1, 0 );
		add_action( 'wp_logout', array( $this, 'rotate' ), 10, 0 );
	}

	public function on_page(): void {
		$cart     = function_exists( 'is_cart' ) && is_cart();
		$checkout = function_exists( 'is_checkout' ) && is_checkout();
		$account  = function_exists( 'is_account_page' ) && is_account_page();
		if ( $cart || $checkout || $account ) {
			$this->issue_if_allowed();
		}
	}

	public function on_cart_change(): void {
		$this->issue_if_allowed();
	}

	public function on_token_refresh(): void {
		if ( OriginGuard::is_allowed_request() ) {
			$this->issue_if_allowed();
		}
	}

	public function allowed(): bool {
		return $this->merchant->is_on() && $this->banner->allows( 'statistics' );
	}

	public function issue_if_allowed(): void {
		if ( ! $this->allowed() ) {
			$this->expire_if_present();
			return;
		}
		$current = $this->identity->current_cookie();
		$issued  = $this->issued_at();
		if ( null !== $current && null !== $issued && $this->clock->now()->getTimestamp() - $issued <= self::REISSUE_AFTER ) {
			return;
		}
		$this->write( null === $current ? $this->new_id() : $current );
	}

	public function rotate(): void {
		if ( null === $this->identity->current_cookie() || ! $this->allowed() ) {
			return;
		}
		$this->write( $this->new_id() );
	}

	public function expire(): void {
		if ( ! $this->jar->can_send() ) {
			return;
		}
		$options = $this->options( 1 );
		$this->jar->set( Identity::COOKIE, '', $options );
		$this->jar->set( Identity::ISSUED_COOKIE, '', $options );
		unset( $_COOKIE[ Identity::COOKIE ], $_COOKIE[ Identity::ISSUED_COOKIE ] );
	}

	private function expire_if_present(): void {
		if ( isset( $_COOKIE[ Identity::COOKIE ] ) || isset( $_COOKIE[ Identity::ISSUED_COOKIE ] ) ) {
			$this->expire();
		}
	}

	private function write( string $id ): void {
		if ( ! $this->jar->can_send() ) {
			return;
		}
		$now     = $this->clock->now()->getTimestamp();
		$options = $this->options( $now + self::LIFETIME );
		$this->jar->set( Identity::COOKIE, $id, $options );
		$this->jar->set( Identity::ISSUED_COOKIE, (string) $now, $options );
		$_COOKIE[ Identity::COOKIE ]        = $id;
		$_COOKIE[ Identity::ISSUED_COOKIE ] = (string) $now;
	}

	private function options( int $expires ): array {
		return array(
			'expires'  => $expires,
			'path'     => defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? (string) COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		);
	}

	private function issued_at(): ?int {
		if ( ! isset( $_COOKIE[ Identity::ISSUED_COOKIE ] ) || ! is_string( $_COOKIE[ Identity::ISSUED_COOKIE ] ) ) {
			return null;
		}
		$value = sanitize_text_field( wp_unslash( $_COOKIE[ Identity::ISSUED_COOKIE ] ) );
		return 1 === preg_match( '/^[0-9]{1,12}$/', $value ) ? (int) $value : null;
	}

	private function new_id(): string {
		return 'vis_' . bin2hex( random_bytes( 16 ) );
	}
}
