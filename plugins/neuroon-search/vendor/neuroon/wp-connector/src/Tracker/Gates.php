<?php

namespace Neuroon\Connector\Tracker;

defined( 'ABSPATH' ) || exit;

final class Gates {
	public const CONNECTED   = 'connected';
	public const SWITCH_ON   = 'switch';
	public const MIN_VERSION = 'min_version';
	public const VERDICT     = 'verdict';
	public const DECLARED    = 'declared';

	private const KNOWN = array( self::CONNECTED, self::SWITCH_ON, self::MIN_VERSION, self::VERDICT, self::DECLARED );

	private $kinds;
	private $verdict_capabilities;

	public function __construct( array $kinds, array $verdict_capabilities = array() ) {
		foreach ( $kinds as $kind => $gates ) {
			if ( ! is_array( $gates ) ) {
				throw new \InvalidArgumentException( 'the gates of kind ' . esc_html( (string) $kind ) . ' are not a list' );
			}
			foreach ( $gates as $gate ) {
				if ( ! in_array( $gate, self::KNOWN, true ) ) {
					throw new \InvalidArgumentException( 'unknown gate ' . esc_html( (string) $gate ) . ' for kind ' . esc_html( (string) $kind ) );
				}
			}
		}
		foreach ( $verdict_capabilities as $kind => $capability ) {
			if ( ! isset( $kinds[ $kind ] ) || ! in_array( self::VERDICT, $kinds[ $kind ], true ) || ! is_string( $capability ) || 1 !== preg_match( '/^[A-Z][A-Z_]*$/D', $capability ) ) {
				throw new \InvalidArgumentException( 'the kind ' . esc_html( (string) $kind ) . ' cannot read its verdict from a capability' );
			}
		}
		$this->kinds                = $kinds;
		$this->verdict_capabilities = $verdict_capabilities;
	}

	public static function standard(): self {
		return new self(
			array(
				'base'    => array( self::CONNECTED, self::SWITCH_ON, self::MIN_VERSION, self::VERDICT ),
				'gem'     => array( self::CONNECTED, self::SWITCH_ON, self::MIN_VERSION, self::VERDICT, self::DECLARED ),
				'capture' => array( self::CONNECTED, self::MIN_VERSION, self::VERDICT ),
			),
			array( 'capture' => 'MAIL_SEND' )
		);
	}

	public static function from_table( array $table ): self {
		return new self(
			isset( $table['kinds'] ) && is_array( $table['kinds'] ) ? $table['kinds'] : array(),
			isset( $table['verdict_capabilities'] ) && is_array( $table['verdict_capabilities'] ) ? $table['verdict_capabilities'] : array()
		);
	}

	public function for_kind( string $kind ): array {
		if ( ! isset( $this->kinds[ $kind ] ) ) {
			throw new \InvalidArgumentException( 'unknown fact kind ' . esc_html( $kind ) );
		}
		return $this->kinds[ $kind ];
	}

	public function needs_merchant_switch( string $kind ): bool {
		return in_array( self::SWITCH_ON, $this->for_kind( $kind ), true );
	}

	public function verdict_capability( string $kind ): ?string {
		return $this->verdict_capabilities[ $kind ] ?? null;
	}

	public function kinds(): array {
		return $this->kinds;
	}

	public function verdict_capabilities(): array {
		return $this->verdict_capabilities;
	}
}
