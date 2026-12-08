<?php
/**
 * Global design tokens (colors, content width).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

use Hosturia\Builder\Data\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Tokens are printed once as CSS custom properties. Compiled document CSS only
 * references them (for example `tw:text-primary` -> var(--hb-color-primary)),
 * so changing a token never requires recompiling pages.
 */
final class StyleTokens {

	public const COLOR_TOKENS = array( 'primary', 'secondary', 'accent', 'text', 'muted', 'surface', 'background' );

	public const FONT_TOKENS = array( 'font_heading', 'font_body' );

	public const DARK_MODES = array( 'off', 'auto', 'always' );

	// Fixed colors for messages (form errors), light and dark.
	private const DANGER = array(
		'light' => array(
			'danger'      => '#b91c1c',
			'danger-soft' => '#fef2f2',
		),
		'dark'  => array(
			'danger'      => '#fca5a5',
			'danger-soft' => '#3b1414',
		),
	);

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings.
	 */
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * Token values keyed by name.
	 *
	 * @return array<string, string>
	 */
	public function all(): array {
		$tokens = (array) $this->settings->get( 'tokens' );
		$clean  = array();

		foreach ( self::COLOR_TOKENS as $name ) {
			$clean[ $name ] = (string) ( sanitize_hex_color( (string) ( $tokens[ $name ] ?? '' ) ) ?? '' );
		}

		$clean['content_width'] = $this->sanitize_length( (string) ( $tokens['content_width'] ?? '' ) );
		foreach ( self::FONT_TOKENS as $name ) {
			$clean[ $name ] = $this->sanitize_font( (string) ( $tokens[ $name ] ?? '' ) );
		}

		return $clean;
	}

	/**
	 * The :root rule with every token as a custom property.
	 */
	public function to_css(): string {
		$properties = array();

		foreach ( $this->all() as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$property = match ( true ) {
				'content_width' === $name                       => '--hb-content-width',
				in_array( $name, self::FONT_TOKENS, true ) => '--hb-' . str_replace( '_', '-', $name ),
				default                                         => '--hb-color-' . $name,
			};
			$properties[] = $property . ':' . $value;
		}
		foreach ( self::DANGER['light'] as $name => $value ) {
			$properties[] = '--hb-color-' . $name . ':' . $value;
		}
		// Light text and background that dark mode never changes: text on photos
		// (hero slides) stays light on a dark overlay in both modes.
		foreach ( array( 'text', 'background' ) as $name ) {
			$value = (string) ( $this->all()[ $name ] ?? '' );
			if ( '' !== $value ) {
				$properties[] = '--hb-light-' . $name . ':' . $value;
			}
		}

		$css  = ':root{' . implode( ';', $properties ) . '}';
		$dark = $this->dark_rule();

		/*
		 * Dark values for the same variables, so every design follows:
		 * - off: only when something asks for it (the editor's dark preview);
		 * - auto: the visitor's device, unless the toggle chose (data-hb-scheme);
		 * - always: dark for everyone.
		 */
		return $css . match ( $this->mode() ) {
			'auto'   => '@media (prefers-color-scheme:dark){:root:not([data-hb-scheme=light]){' . $dark . '}}:root[data-hb-scheme=dark]{' . $dark . '}',
			'always' => ':root{' . $dark . '}',
			default  => ':root[data-hb-scheme=dark]{' . $dark . '}',
		};
	}

	/**
	 * Dark mode setting: off, auto (device + toggle) or always.
	 */
	public function mode(): string {
		$mode = (string) $this->settings->get( 'dark_mode' );

		return in_array( $mode, self::DARK_MODES, true ) ? $mode : 'off';
	}

	/**
	 * Dark colors the owner set (token => hex, '' = generated).
	 *
	 * @return array<string, string>
	 */
	public function dark_overrides(): array {
		return $this->sanitize_dark( (array) $this->settings->get( 'dark_tokens' ) );
	}

	/**
	 * The dark palette in use: the owner's colors, generated ones for the rest.
	 *
	 * @return array<string, string>
	 */
	public function dark(): array {
		$generated = self::generate_dark( $this->all() );
		$dark      = array();
		foreach ( $this->dark_overrides() as $name => $value ) {
			$dark[ $name ] = '' === $value ? $generated[ $name ] : $value;
		}

		return $dark;
	}

	/**
	 * Body of the dark CSS rule: variables and color-scheme.
	 */
	private function dark_rule(): string {
		$parts = array();
		foreach ( $this->dark() as $name => $value ) {
			$parts[] = '--hb-color-' . $name . ':' . $value;
		}
		foreach ( self::DANGER['dark'] as $name => $value ) {
			$parts[] = '--hb-color-' . $name . ':' . $value;
		}
		$parts[] = 'color-scheme:dark';

		return implode( ';', $parts );
	}

	/**
	 * Generate a dark palette from the light one.
	 *
	 * The background and surfaces become deep shades tinted with the brand
	 * hue, the text near-white; brand colors keep their hue and get lighter
	 * until they read well on the dark background (WCAG AA: 4.5:1 for the
	 * primary color, 3:1 for the others).
	 *
	 * @param array<string, string> $light Light tokens.
	 * @return array<string, string> Dark colors for the color tokens.
	 */
	public static function generate_dark( array $light ): array {
		$hue  = self::to_hsl( (string) ( $light['primary'] ?? '#2563eb' ) )[0];
		$base = self::from_hsl( $hue, 0.28, 0.07 );

		$dark = array(
			'background' => $base,
			'surface'    => self::from_hsl( $hue, 0.22, 0.13 ),
			'text'       => self::from_hsl( $hue, 0.25, 0.95 ),
			'muted'      => self::from_hsl( $hue, 0.12, 0.70 ),
		);
		foreach ( array(
			'primary'   => 4.5,
			'secondary' => 3.0,
			'accent'    => 3.0,
		) as $name => $ratio ) {
			$dark[ $name ] = self::readable_on( (string) ( $light[ $name ] ?? '#2563eb' ), $base, $ratio );
		}

		return array_merge( array_fill_keys( self::COLOR_TOKENS, '' ), $dark );
	}

	/**
	 * Contrast ratio of two colors (WCAG 2).
	 *
	 * @param string $a Hex color.
	 * @param string $b Hex color.
	 */
	public static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );

		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Keep a color's hue, raise its lightness until it reaches a contrast on a dark background.
	 *
	 * @param string $color Hex color.
	 * @param string $on    Dark background.
	 * @param float  $ratio Contrast to reach.
	 */
	private static function readable_on( string $color, string $on, float $ratio ): string {
		list( $h, $s, $l ) = self::to_hsl( $color );
		$out               = self::from_hsl( $h, $s, $l );
		while ( self::contrast( $out, $on ) < $ratio && $l < 0.97 ) {
			$l   = min( 0.97, $l + 0.02 );
			$out = self::from_hsl( $h, $s, $l );
		}

		return $out;
	}

	/**
	 * Relative luminance of a hex color.
	 *
	 * @param string $hex Hex color.
	 */
	private static function luminance( string $hex ): float {
		$rgb = self::rgb( $hex );
		$lin = array_map( static fn( int $c ): float => ( $c / 255 ) <= 0.03928 ? ( $c / 255 ) / 12.92 : ( ( ( $c / 255 ) + 0.055 ) / 1.055 ) ** 2.4, $rgb );

		return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
	}

	/**
	 * Red, green, blue of a hex color (#abc or #aabbcc).
	 *
	 * @param string $hex Hex color.
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$hex = str_pad( substr( (string) preg_replace( '/[^0-9a-f]/i', '', $hex ), 0, 6 ), 6, '0' );

		return array( (int) hexdec( substr( $hex, 0, 2 ) ), (int) hexdec( substr( $hex, 2, 2 ) ), (int) hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Hue (0-360), saturation and lightness (0-1) of a hex color.
	 *
	 * @param string $hex Hex color.
	 * @return array{0: float, 1: float, 2: float}
	 */
	private static function to_hsl( string $hex ): array {
		list( $r, $g, $b ) = array_map( static fn( int $c ): float => $c / 255, self::rgb( $hex ) );
		$max               = max( $r, $g, $b );
		$min               = min( $r, $g, $b );
		$l                 = ( $max + $min ) / 2;
		if ( $max === $min ) {
			return array( 0.0, 0.0, $l );
		}
		$d = $max - $min;
		$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
		$h = match ( $max ) {
			$r      => fmod( ( $g - $b ) / $d + ( $g < $b ? 6 : 0 ), 6 ),
			$g      => ( $b - $r ) / $d + 2,
			default => ( $r - $g ) / $d + 4,
		};

		return array( $h * 60, $s, $l );
	}

	/**
	 * Hex color of a hue (0-360), saturation and lightness (0-1).
	 *
	 * @param float $h Hue.
	 * @param float $s Saturation.
	 * @param float $l Lightness.
	 */
	private static function from_hsl( float $h, float $s, float $l ): string {
		$c   = ( 1 - abs( 2 * $l - 1 ) ) * $s;
		$x   = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
		$m   = $l - $c / 2;
		$rgb = match ( (int) floor( fmod( $h, 360 ) / 60 ) ) {
			0       => array( $c, $x, 0 ),
			1       => array( $x, $c, 0 ),
			2       => array( 0, $c, $x ),
			3       => array( 0, $x, $c ),
			4       => array( $x, 0, $c ),
			default => array( $c, 0, $x ),
		};

		return sprintf( '#%02x%02x%02x', ...array_map( static fn( float $v ): int => (int) round( ( $v + $m ) * 255 ), $rgb ) );
	}

	/**
	 * Sanitize a full set of tokens (settings page and editor site settings).
	 *
	 * @param array<string, mixed> $tokens   Raw tokens.
	 * @param array<string, mixed> $defaults Default tokens.
	 * @return array<string, string>
	 */
	public function sanitize_tokens( array $tokens, array $defaults ): array {
		$clean = array();

		foreach ( self::COLOR_TOKENS as $name ) {
			$clean[ $name ] = (string) ( sanitize_hex_color( (string) ( $tokens[ $name ] ?? '' ) ) ?? $defaults[ $name ] );
		}
		$clean['content_width'] = $this->sanitize_length( (string) ( $tokens['content_width'] ?? '' ) );
		foreach ( self::FONT_TOKENS as $font ) {
			$clean[ $font ] = $this->sanitize_font( (string) ( $tokens[ $font ] ?? $defaults[ $font ] ) );
		}

		return $clean;
	}

	/**
	 * Dark colors: a hex color or '' (generated) for each color token.
	 *
	 * @param array<string, mixed> $tokens Raw dark colors.
	 * @return array<string, string>
	 */
	public function sanitize_dark( array $tokens ): array {
		$clean = array();
		foreach ( self::COLOR_TOKENS as $name ) {
			$clean[ $name ] = (string) ( sanitize_hex_color( (string) ( $tokens[ $name ] ?? '' ) ) ?? '' );
		}

		return $clean;
	}

	/**
	 * A dark mode value, off when unknown.
	 *
	 * @param mixed $mode Raw mode.
	 */
	public static function sanitize_mode( mixed $mode ): string {
		return in_array( $mode, self::DARK_MODES, true ) ? (string) $mode : 'off';
	}

	/**
	 * A font stack: names, quotes, commas and spaces only.
	 *
	 * @param string $value Raw value.
	 */
	public function sanitize_font( string $value ): string {
		$value = trim( $value );

		$balanced = 0 === substr_count( $value, '"' ) % 2 && 0 === substr_count( $value, "'" ) % 2;

		return $balanced && 1 === preg_match( '/^[\p{L}\p{N} ,"\'\-]{1,200}$/u', $value ) ? $value : 'system-ui, sans-serif';
	}

	/**
	 * Allow only simple CSS lengths such as 1200px, 75rem or 90%.
	 *
	 * @param string $value Raw value.
	 */
	public function sanitize_length( string $value ): string {
		return 1 === preg_match( '/^\d{1,4}(?:\.\d{1,2})?(?:px|rem|em|%|vw)$/', $value ) ? $value : '1200px';
	}
}
