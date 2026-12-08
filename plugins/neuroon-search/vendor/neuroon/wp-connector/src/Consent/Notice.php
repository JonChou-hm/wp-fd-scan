<?php

namespace Neuroon\Connector\Consent;

defined( 'ABSPATH' ) || exit;

final class Notice {
	public const STORE_FACTS       = 'store-facts-notice';
	public const SIGNUP_FORM       = 'signup-form-notice';
	public const CHECKOUT_CHECKBOX = 'checkout-checkbox-notice';
	public const PRIVACY_LINE      = 'privacy-policy-line';
	public const KINDS             = array( self::STORE_FACTS, self::SIGNUP_FORM, self::CHECKOUT_CHECKBOX, self::PRIVACY_LINE );
	public const BILINGUAL_KINDS   = array( self::STORE_FACTS );
	public const CAPTURE_KINDS     = array( self::SIGNUP_FORM, self::CHECKOUT_CHECKBOX );
	public const CURRENT_VERSION   = 'store-facts-notice/1';

	private const NUMBERS = array(
		self::STORE_FACTS       => 1,
		self::SIGNUP_FORM       => 1,
		self::CHECKOUT_CHECKBOX => 1,
		self::PRIVACY_LINE      => 1,
	);

	private const SPANISH_LOCALE = '/^(es|ca|gl|eu)([_@-]|$)/iD';

	private $kind;
	private $number;
	private $lang;
	private $text;

	private function __construct( string $kind, int $number, string $lang, string $text ) {
		$this->kind   = $kind;
		$this->number = $number;
		$this->lang   = $lang;
		$this->text   = $text;
	}

	public static function current( string $locale, string $kind = self::STORE_FACTS ): self {
		return self::at_version( $locale, $kind, self::latest_number( $kind ) );
	}

	public static function at_version( string $locale, string $kind, int $number ): self {
		$latest = self::latest_number( $kind );
		if ( $number < 1 || $number > $latest ) {
			throw new \InvalidArgumentException( esc_html( 'unknown notice version ' . $kind . '/' . $number ) );
		}
		$lang = self::lang_for( $locale, $kind );
		if ( null === $lang ) {
			throw new NoticeUnavailable( esc_html( 'no ' . $kind . ' text for the locale ' . $locale ) );
		}
		$path = dirname( __DIR__, 2 ) . '/notices/' . $kind . '-' . $number . '.' . $lang . '.txt';
		$text = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a bundled notice file, not a URL
		if ( '' === $text ) {
			throw new \RuntimeException( esc_html( 'the notice text is missing: ' . $path ) );
		}
		return new self( $kind, $number, $lang, $text );
	}

	public static function available( string $locale, string $kind ): bool {
		return in_array( $kind, self::KINDS, true ) && null !== self::lang_for( $locale, $kind );
	}

	public function kind(): string {
		return $this->kind;
	}

	public function number(): int {
		return $this->number;
	}

	public function version(): string {
		return $this->kind . '/' . $this->number;
	}

	public function lang(): string {
		return $this->lang;
	}

	public function text(): string {
		return $this->text;
	}

	public function sha256(): string {
		return hash( 'sha256', $this->text );
	}

	public function rendered( string $shop_name ): string {
		return strtr( $this->text, array( '{shop}' => $shop_name ) );
	}

	public function rendered_sha256( string $shop_name ): string {
		return hash( 'sha256', $this->rendered( $shop_name ) );
	}

	public function to_body( string $accepted_at, string $accepted_by ): array {
		return array(
			'noticeVersion' => $this->version(),
			'lang'          => $this->lang,
			'textSha256'    => $this->sha256(),
			'acceptedAt'    => $accepted_at,
			'acceptedBy'    => $accepted_by,
		);
	}

	private static function latest_number( string $kind ): int {
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			throw new \InvalidArgumentException( esc_html( 'unknown notice kind ' . $kind ) );
		}
		return self::NUMBERS[ $kind ];
	}

	private static function lang_for( string $locale, string $kind ): ?string {
		if ( in_array( $kind, self::BILINGUAL_KINDS, true ) ) {
			return 0 === strpos( strtolower( $locale ), 'es' ) ? 'es' : 'en';
		}
		return 1 === preg_match( self::SPANISH_LOCALE, $locale ) ? 'es' : null;
	}
}
