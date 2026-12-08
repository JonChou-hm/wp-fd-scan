<?php

namespace Neuroon\Connector\Identity;

use Neuroon\Connector\Consent\Banner;
use Neuroon\Connector\Consent\MerchantSwitch;

defined( 'ABSPATH' ) || exit;

final class Identity {
	public const COOKIE             = 'neuroon_vid';
	public const ISSUED_COOKIE      = 'neuroon_vid_at';
	public const SHAPE              = '/^[A-Za-z0-9_]{1,64}$/';
	public const REISSUE_AFTER_DAYS = 150;

	private const MAX_EMAIL = 320;

	private $merchant;
	private $banner;

	public function __construct( MerchantSwitch $merchant, Banner $banner ) {
		$this->merchant = $merchant;
		$this->banner   = $banner;
	}

	public function visitor_id(): ?string {
		if ( ! $this->merchant->is_on() || ! $this->banner->allows( 'statistics' ) ) {
			return null;
		}
		return $this->current_cookie();
	}

	public function current_cookie(): ?string {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return null;
		}
		$value = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		return 1 === preg_match( self::SHAPE, $value ) ? $value : null;
	}

	public function widget_config(): array {
		return array(
			'enabled'            => $this->merchant->is_on(),
			'cookie'             => self::COOKIE,
			'issuedCookie'       => self::ISSUED_COOKIE,
			'path'               => defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/',
			'endpoint'           => admin_url( 'admin-ajax.php?action=neuroon_visitor' ),
			'requiresStatistics' => $this->banner->has_banner(),
			'reissueAfterDays'   => self::REISSUE_AFTER_DAYS,
		);
	}

	public function customer_id(): ?string {
		return $this->shopper_id( (int) get_current_user_id() );
	}

	public function customer_email(): ?string {
		$id = $this->shopper_id( (int) get_current_user_id() );
		if ( null === $id ) {
			return null;
		}
		$user = get_userdata( (int) $id );
		return $user && isset( $user->user_email ) ? $this->email( (string) $user->user_email ) : null;
	}

	public function customer_id_of_order( $order ): ?string {
		return $this->shopper_id( (int) $order->get_customer_id() );
	}

	public function customer_email_of_order( $order ): ?string {
		return $this->email( (string) $order->get_billing_email() );
	}

	public function customer_id_of_user( $user ): ?string {
		return is_object( $user ) && isset( $user->ID ) ? $this->shopper_id( (int) $user->ID ) : null;
	}

	public function customer_email_of_user( $user ): ?string {
		if ( null === $this->customer_id_of_user( $user ) || ! isset( $user->user_email ) ) {
			return null;
		}
		return $this->email( (string) $user->user_email );
	}

	private function shopper_id( int $user_id ): ?string {
		if ( $user_id <= 0 || user_can( $user_id, 'manage_woocommerce' ) ) {
			return null;
		}
		return (string) $user_id;
	}

	private function email( string $raw ): ?string {
		$email = sanitize_email( $raw );
		return '' === $email || strlen( $email ) > self::MAX_EMAIL ? null : $email;
	}
}
