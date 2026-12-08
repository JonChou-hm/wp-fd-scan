<?php

namespace Neuroon\Connector\Capture;

use Neuroon\Connector\Consent\Notice;
use Neuroon\Connector\Consent\ShopName;

defined( 'ABSPATH' ) || exit;

final class EnrollmentRequest {
	public const SIGNUP_FORM       = 'signup_form';
	public const CHECKOUT_CHECKBOX = 'checkout_checkbox';
	public const IP_SOURCES        = array( 'remote_addr', 'forwarded_trusted', 'forwarded_auto', 'woocommerce_order' );
	public const FORM_ID           = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';
	public const SEMVER            = '/^\d+\.\d+\.\d+([-+][0-9A-Za-z.-]+)?$/D';
	private const NOTICE_OF        = array(
		self::SIGNUP_FORM       => Notice::SIGNUP_FORM,
		self::CHECKOUT_CHECKBOX => Notice::CHECKOUT_CHECKBOX,
	);

	public $kind;
	public $enrollment_id;
	public $email;
	public $first_name;
	public $last_name;
	public $locale;
	public $notice_number;
	public $shop_name;
	public $occurred_at;
	public $ip;
	public $ip_source;
	public $user_agent;
	public $page_url;
	public $form_id;
	public $order_id;
	public $checkout_kind;
	public $privacy_url;
	public $plugin_version;

	public function __construct( array $fields ) {
		$this->kind           = (string) ( $fields['kind'] ?? '' );
		$this->enrollment_id  = (string) ( $fields['enrollment_id'] ?? '' );
		$this->email          = trim( (string) ( $fields['email'] ?? '' ) );
		$this->first_name     = isset( $fields['first_name'] ) ? (string) $fields['first_name'] : null;
		$this->last_name      = isset( $fields['last_name'] ) ? (string) $fields['last_name'] : null;
		$this->locale         = (string) ( $fields['locale'] ?? '' );
		$this->notice_number  = (int) ( $fields['notice_number'] ?? 0 );
		$this->shop_name      = (string) ( $fields['shop_name'] ?? '' );
		$this->occurred_at    = $fields['occurred_at'] ?? null;
		$this->ip             = isset( $fields['ip'] ) ? (string) $fields['ip'] : null;
		$this->ip_source      = (string) ( $fields['ip_source'] ?? '' );
		$this->user_agent     = isset( $fields['user_agent'] ) ? (string) $fields['user_agent'] : null;
		$this->page_url       = isset( $fields['page_url'] ) ? (string) $fields['page_url'] : null;
		$this->form_id        = isset( $fields['form_id'] ) ? (string) $fields['form_id'] : null;
		$this->order_id       = isset( $fields['order_id'] ) ? (string) $fields['order_id'] : null;
		$this->checkout_kind  = isset( $fields['checkout_kind'] ) ? (string) $fields['checkout_kind'] : null;
		$this->privacy_url    = (string) ( $fields['privacy_url'] ?? '' );
		$this->plugin_version = (string) ( $fields['plugin_version'] ?? '' );
	}

	public function notice_kind(): string {
		return self::NOTICE_OF[ $this->kind ] ?? '';
	}

	public function invalid_field(): ?string {
		$checks = array(
			'kind'          => isset( self::NOTICE_OF[ $this->kind ] ),
			'enrollmentId'  => 1 === preg_match( EnrollmentId::PATTERN, $this->enrollment_id ),
			'email'         => strlen( $this->email ) <= 320 && false !== filter_var( $this->email, FILTER_VALIDATE_EMAIL ),
			'name'          => $this->names_fit(),
			'lang'          => Notice::available( $this->locale, $this->notice_kind() ),
			'notice'        => $this->notice_number >= 1,
			'shopName'      => '' !== $this->shop_name && ShopName::normalize( $this->shop_name, '' ) === $this->shop_name,
			'occurredAt'    => $this->occurred_at instanceof \DateTimeImmutable,
			'ipSource'      => in_array( $this->ip_source, self::IP_SOURCES, true ),
			'origin'        => $this->origin_fits(),
			'privacyUrl'    => null !== EvidenceSanitizer::url( $this->privacy_url, 300 ),
			'pluginVersion' => 1 === preg_match( self::SEMVER, $this->plugin_version ),
		);
		foreach ( $checks as $field => $holds ) {
			if ( ! $holds ) {
				return $field;
			}
		}
		return null;
	}

	private function names_fit(): bool {
		foreach ( array( $this->first_name, $this->last_name ) as $name ) {
			if ( null !== $name && mb_strlen( $name, 'UTF-8' ) > 100 ) {
				return false;
			}
		}
		return self::SIGNUP_FORM !== $this->kind || ( null === $this->first_name && null === $this->last_name );
	}

	private function origin_fits(): bool {
		if ( self::SIGNUP_FORM === $this->kind ) {
			return null !== $this->form_id && 1 === preg_match( self::FORM_ID, $this->form_id ) && null === $this->order_id && null === $this->checkout_kind;
		}
		return null !== $this->order_id && 1 === preg_match( EnrollmentId::PATTERN, $this->order_id ) && in_array( $this->checkout_kind, array( 'blocks', 'classic' ), true ) && null === $this->form_id;
	}
}
