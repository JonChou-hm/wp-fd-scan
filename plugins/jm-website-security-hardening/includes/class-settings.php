<?php
/**
 * Stored answers and the rules built from them.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, sanitizes, and presets the plugin settings.
 *
 * @since 1.0.0
 */
class Settings {

	/**
	 * Resource groups shown on the settings screen, in display order.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const RESOURCES = array(
		'scripts',
		'styles',
		'images',
		'fonts',
		'media',
		'frames',
		'connections',
		'forms',
	);

	/**
	 * Browser features controlled by the permissions header.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const PERMISSIONS = array(
		'camera',
		'microphone',
		'geolocation',
		'payment',
		'usb',
		'display-capture',
		'fullscreen',
		'autoplay',
	);

	/**
	 * Creates the default answers on first activation.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( false === get_option( OPTION, false ) ) {
			add_option( OPTION, self::defaults(), '', true );
		}

		Hotlink::sync( self::get() );
	}

	/**
	 * Registers the setting with WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register(): void {
		register_setting(
			'jmwsh',
			OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Answers used before an administrator has saved the screen.
	 *
	 * Protection starts off, and the content policy only logs, so the site
	 * keeps working until the administrator turns blocking on.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'enabled'          => false,
			'enforcement'      => 'report-only',
			'protect_admin'    => false,
			'upgrade_insecure' => true,
			'reporting'        => true,
			'nosniff'          => true,
			'xss_audit'        => true,
			'cross_domain'     => true,
			'referrer'         => 'strict-origin-when-cross-origin',
			'coop'             => '',
			'resources'        => array(
				'scripts'     => self::resource( 'self', true, false, false, false ),
				'styles'      => self::resource( 'self', true, false, false, false ),
				'images'      => self::resource( 'https', false, false, true, true ),
				'fonts'       => self::resource( 'self', false, false, false, true ),
				'media'       => self::resource( 'self', false, false, true, false ),
				'frames'      => self::resource( 'self', false, false, false, false ),
				'connections' => self::resource( 'self', false, false, false, false ),
				'forms'       => self::resource( 'self', false, false, false, false ),
			),
			'embedding'        => array(
				'mode'  => 'self',
				'hosts' => array(),
			),
			'downloads'        => array(
				'mode'  => 'anyone',
				'hosts' => array(),
			),
			'hsts'             => array(
				'enabled'    => false,
				'max_age'    => 15552000,
				'subdomains' => false,
				'preload'    => false,
			),
			'permissions'      => array(
				'camera'          => 'none',
				'microphone'      => 'none',
				'geolocation'     => 'none',
				'payment'         => 'none',
				'usb'             => 'none',
				'display-capture' => 'none',
				'fullscreen'      => 'self',
				'autoplay'        => 'self',
			),
		);
	}

	/**
	 * A named starting point.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name `recommended` or `strict`.
	 * @return array
	 */
	public static function preset( string $name ): array {
		$settings = self::defaults();

		if ( 'strict' !== $name ) {
			return $settings;
		}

		$settings['resources']['scripts']['inline'] = false;
		$settings['resources']['styles']['inline']  = false;
		$settings['resources']['images']            = self::resource( 'self', false, false, false, true );
		$settings['resources']['fonts']             = self::resource( 'self', false, false, false, true );
		$settings['resources']['media']['blob']     = false;
		$settings['downloads']['mode']              = 'site';
		$settings['hsts']['enabled']                = true;
		$settings['hsts']['max_age']                = 31536000;
		$settings['coop']                           = 'same-origin-allow-popups';

		return $settings;
	}

	/**
	 * Presets passed to the settings script.
	 *
	 * The on/off switch and the block-or-log choice stay under the
	 * administrator's control and are not replaced by a starting point.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function presets_for_script(): array {
		$presets = array();

		foreach ( array( 'recommended', 'strict' ) as $name ) {
			$preset = self::preset( $name );
			unset( $preset['enabled'], $preset['enforcement'] );
			$presets[ $name ] = $preset;
		}

		return $presets;
	}

	/**
	 * Saved answers, completed with defaults and checked again at runtime.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get(): array {
		$saved = get_option( OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = self::normalize( $saved, false );

		/**
		 * Filters the settings used to build headers.
		 *
		 * @since 1.0.0
		 *
		 * @param array $settings Normalized settings.
		 */
		$filtered = apply_filters( 'jmwsh_settings', $settings );

		if ( ! is_array( $filtered ) ) {
			return $settings;
		}

		return self::normalize( $filtered, false );
	}

	/**
	 * Sanitizes a submitted settings form.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::get();
		}

		if ( ! is_array( $input ) ) {
			return self::defaults();
		}

		// Preset is applied in the browser only. Never replace posted answers from a
		// leftover preset field — that used to reset downloads back to "anyone".
		$clean = self::normalize( $input, true );

		// Run on every form save, even when update_option skips unchanged values.
		Hotlink::sync( $clean );

		return $clean;
	}

	/**
	 * Forces every stored value into the allowed set.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input  Candidate settings.
	 * @param bool  $report Whether to tell the administrator about removed domains.
	 * @return array
	 */
	public static function normalize( array $input, bool $report ): array {
		$defaults = self::defaults();
		$clean    = $defaults;
		$rejected = array();

		$clean['enabled']          = ! empty( $input['enabled'] );
		$clean['protect_admin']    = ! empty( $input['protect_admin'] );
		$clean['upgrade_insecure'] = ! empty( $input['upgrade_insecure'] );
		$clean['reporting']        = ! empty( $input['reporting'] );
		$clean['nosniff']          = ! empty( $input['nosniff'] );
		$clean['xss_audit']        = ! empty( $input['xss_audit'] );
		$clean['cross_domain']     = ! empty( $input['cross_domain'] );
		$clean['enforcement']      = self::one_of(
			$input['enforcement'] ?? '',
			array( 'enforce', 'report-only' ),
			'report-only'
		);
		$clean['referrer']         = self::one_of(
			$input['referrer'] ?? '',
			array(
				'no-referrer',
				'origin',
				'same-origin',
				'strict-origin-when-cross-origin',
			),
			$defaults['referrer']
		);
		$clean['coop']             = self::one_of(
			$input['coop'] ?? '',
			array( '', 'same-origin-allow-popups', 'same-origin' ),
			''
		);

		$resources = isset( $input['resources'] ) && is_array( $input['resources'] ) ? $input['resources'] : array();

		foreach ( self::RESOURCES as $key ) {
			$group  = isset( $resources[ $key ] ) && is_array( $resources[ $key ] ) ? $resources[ $key ] : array();
			$parsed = Sources::parse_list( $group['hosts'] ?? '' );
			$modes  = array( 'self', 'allowlist', 'https' );

			if ( 'frames' === $key ) {
				$modes[] = 'none';
			}

			$clean['resources'][ $key ] = array(
				'mode'   => self::one_of( $group['mode'] ?? '', $modes, 'self' ),
				'hosts'  => $parsed['accepted'],
				'inline' => ! empty( $group['inline'] ),
				'eval'   => ! empty( $group['eval'] ),
				'blob'   => ! empty( $group['blob'] ),
				'data'   => ! empty( $group['data'] ),
			);

			$rejected = array_merge( $rejected, $parsed['rejected'] );
		}

		$embedding = isset( $input['embedding'] ) && is_array( $input['embedding'] ) ? $input['embedding'] : array();
		$embedded  = Sources::parse_list( $embedding['hosts'] ?? '' );

		$clean['embedding'] = array(
			'mode'  => self::one_of( $embedding['mode'] ?? '', array( 'self', 'allowlist', 'any' ), 'self' ),
			'hosts' => $embedded['accepted'],
		);
		$rejected           = array_merge( $rejected, $embedded['rejected'] );

		$downloads = isset( $input['downloads'] ) && is_array( $input['downloads'] ) ? $input['downloads'] : array();
		$shared    = Sources::parse_list( $downloads['hosts'] ?? '' );

		$clean['downloads'] = array(
			'mode'  => self::one_of( $downloads['mode'] ?? '', array( 'anyone', 'site', 'allowlist' ), 'anyone' ),
			'hosts' => $shared['accepted'],
		);
		$rejected           = array_merge( $rejected, $shared['rejected'] );

		if ( $report ) {
			$download_labels = array(
				'anyone'    => __( 'Any website (no hotlink block)', 'jm-website-security-hardening' ),
				'site'      => __( 'Block other websites from displaying them', 'jm-website-security-hardening' ),
				'allowlist' => __( 'This website and the domains below', 'jm-website-security-hardening' ),
			);
			$download_mode = $clean['downloads']['mode'];

			add_settings_error(
				OPTION,
				'jmwsh_downloads_mode',
				sprintf(
					/* translators: %s: saved hotlink mode label. */
					esc_html__( 'Saved “Who may display images”: %s.', 'jm-website-security-hardening' ),
					esc_html( $download_labels[ $download_mode ] ?? $download_mode )
				),
				'site' === $download_mode || 'allowlist' === $download_mode ? 'updated' : 'warning'
			);
		}

		$hsts = isset( $input['hsts'] ) && is_array( $input['hsts'] ) ? $input['hsts'] : array();
		$age  = isset( $hsts['max_age'] ) ? (int) $hsts['max_age'] : 15552000;

		$clean['hsts'] = array(
			'enabled'    => ! empty( $hsts['enabled'] ),
			'max_age'    => in_array( $age, array( 2592000, 15552000, 31536000, 63072000 ), true ) ? $age : 15552000,
			'subdomains' => ! empty( $hsts['subdomains'] ),
			'preload'    => ! empty( $hsts['preload'] ),
		);

		$permissions = isset( $input['permissions'] ) && is_array( $input['permissions'] ) ? $input['permissions'] : array();

		foreach ( self::PERMISSIONS as $feature ) {
			$fallback = $defaults['permissions'][ $feature ];
			$clean['permissions'][ $feature ] = self::one_of(
				$permissions[ $feature ] ?? '',
				array( 'none', 'self', 'any' ),
				$fallback
			);
		}

		if ( $report ) {
			self::report_rejected( $rejected );
		}

		return $clean;
	}

	/**
	 * Builds one resource group.
	 *
	 * @since 1.0.0
	 *
	 * @param string $mode   Where the resource may come from.
	 * @param bool   $inline Whether inline code is allowed.
	 * @param bool   $eval   Whether eval is allowed.
	 * @param bool   $blob   Whether blob: is allowed.
	 * @param bool   $data   Whether data: is allowed.
	 * @return array
	 */
	private static function resource( string $mode, bool $inline, bool $eval, bool $blob, bool $data ): array {
		return array(
			'mode'   => $mode,
			'hosts'  => array(),
			'inline' => $inline,
			'eval'   => $eval,
			'blob'   => $blob,
			'data'   => $data,
		);
	}

	/**
	 * Returns a value when it is one of the allowed choices.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $value    Candidate value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Value used otherwise.
	 * @return string
	 */
	private static function one_of( $value, array $allowed, string $fallback ): string {
		$value = is_string( $value ) ? $value : '';

		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Shows removed domains after a save.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $rejected Invalid lines.
	 * @return void
	 */
	private static function report_rejected( array $rejected ): void {
		$rejected = array_values( array_unique( array_filter( $rejected ) ) );

		if ( array() === $rejected ) {
			return;
		}

		add_settings_error(
			OPTION,
			'jmwsh_rejected_hosts',
			sprintf(
				/* translators: %s: comma-separated list of invalid domains. */
				esc_html__( 'Some domains were removed because they are not valid: %s', 'jm-website-security-hardening' ),
				esc_html( implode( ', ', array_slice( $rejected, 0, 12 ) ) )
			),
			'warning'
		);
	}
}
