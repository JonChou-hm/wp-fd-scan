<?php
/**
 * reCAPTCHA v2 / hCaptcha / Cloudflare Turnstile.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Captcha
 */
class Fillnova_Captcha {

	/**
	 * Provider config.
	 *
	 * @return array
	 */
	protected static function providers() {
		return array(
			'recaptcha' => array(
				'script' => 'https://www.google.com/recaptcha/api.js',
				'verify' => 'https://www.google.com/recaptcha/api/siteverify',
				'class'  => 'g-recaptcha',
				'field'  => 'g-recaptcha-response',
			),
			'hcaptcha'  => array(
				'script' => 'https://js.hcaptcha.com/1/api.js',
				'verify' => 'https://api.hcaptcha.com/siteverify',
				'class'  => 'h-captcha',
				'field'  => 'h-captcha-response',
			),
			// Cloudflare Turnstile is an opt-in CAPTCHA service (like reCAPTCHA/hCaptcha), not a CDN: Cloudflare
			// requires its widget script to be loaded from its own servers. Only used when the site owner enables
			// it and adds keys; documented under "External services" in readme.txt.
			'turnstile' => array(
				'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Third-party CAPTCHA service, see comment above.
				'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side verification API call, not offloaded content.
				'class'  => 'cf-turnstile',
				'field'  => 'cf-turnstile-response',
			),
		);
	}

	/**
	 * Keys for provider.
	 *
	 * @param string $provider Provider.
	 * @return array [site, secret]
	 */
	protected static function keys( $provider ) {
		return array(
			fillnova_get_setting( $provider . '_site_key' ),
			fillnova_get_setting( $provider . '_secret_key' ),
		);
	}

	/**
	 * Is provider configured.
	 *
	 * @param string $provider Provider.
	 * @return bool
	 */
	public static function ready( $provider ) {
		$p = self::providers();
		if ( ! isset( $p[ $provider ] ) ) {
			return false;
		}
		list( $site, $secret ) = self::keys( $provider );
		return '' !== $site && '' !== $secret;
	}

	/**
	 * Enqueue script.
	 *
	 * @param string $provider Provider.
	 */
	public static function enqueue( $provider ) {
		if ( ! self::ready( $provider ) ) {
			return;
		}
		$p = self::providers()[ $provider ];
		wp_enqueue_script( 'fillnova-' . $provider, $p['script'], array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	}

	/**
	 * Render widget.
	 *
	 * @param string $provider Provider.
	 * @return string
	 */
	public static function render( $provider ) {
		if ( ! self::ready( $provider ) ) {
			return '';
		}
		$p          = self::providers()[ $provider ];
		list( $site ) = self::keys( $provider );
		return '<div class="fillnova-captcha"><div class="' . esc_attr( $p['class'] ) . '" data-sitekey="' . esc_attr( $site ) . '"></div></div>';
	}

	/**
	 * Verify the response.
	 *
	 * @param string $provider Provider.
	 * @param array  $post     Request data.
	 * @return bool
	 */
	public static function verify( $provider, $post ) {
		if ( 'none' === $provider || ! self::ready( $provider ) ) {
			return true;
		}
		$p        = self::providers()[ $provider ];
		$token    = isset( $post[ $p['field'] ] ) ? sanitize_text_field( wp_unslash( $post[ $p['field'] ] ) ) : '';
		if ( '' === $token ) {
			return false;
		}
		list( , $secret ) = self::keys( $provider );
		$response = wp_remote_post(
			$p['verify'],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => fillnova_client_ip(),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return ! empty( $body['success'] );
	}
}
