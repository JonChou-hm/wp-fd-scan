<?php
/**
 * Shared publisher helpers.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use IaraNativeAISocialMediaAutoPoster\Support\Settings;
use IaraNativeAISocialMediaAutoPoster\Support\RemoteException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractPublisher implements PublisherInterface {
	/**
	 * Require a plain setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	protected function require_setting( $key ) {
		$settings = Settings::all();
		$value    = isset( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
		if ( '' === $value ) {
			throw new RemoteException( __( 'This network has no selected publishing destination. Reconnect the account and select a destination in Settings > Iara Native AI Social Media Auto Poster.', 'iara-native-ai-social-media-auto-poster' ), 0, false ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return $value;
	}

	/**
	 * Require an encrypted secret.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	protected function require_secret( $key ) {
		$value = Settings::secret( $key );
		if ( '' === $value ) {
			throw new RemoteException( __( 'This network is missing a required credential. Complete its connection in Settings > Iara Native AI Social Media Auto Poster.', 'iara-native-ai-social-media-auto-poster' ), 0, false ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		return $value;
	}
}
