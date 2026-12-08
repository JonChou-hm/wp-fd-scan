<?php
/**
 * Plugin settings accessors.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {
	const OPTION = 'inaismap_settings';

	/** @return array<string,string> */
	public static function networks() {
		return array(
			'facebook'  => 'Facebook',
			'instagram' => 'Instagram',
			'threads'   => 'Threads',
			'x'         => 'X',
			'linkedin'  => 'LinkedIn',
			'pinterest' => 'Pinterest',
			'bluesky'   => 'Bluesky',
			'tumblr'    => 'Tumblr',
		);
	}

	/** @return array */
	public static function defaults() {
		return array(
			'enabled_networks'             => array(),
			'post_types'                   => array( 'post' ),
			'publish_updates'              => false,
			'max_attempts'                 => 5,
			'global_hashtags'              => '',
			'share_utm_enabled'            => false,
			'share_utm_campaign'           => 'wordpress',
			'share_utm_overwrite'          => false,
			'meta_graph_version'           => 'v26.0',
			'meta_app_id'                  => '',
			'meta_app_secret'              => '',
			'meta_page_id'                 => '',
			'instagram_user_id'            => '',
			'instagram_fallback_image_url' => '',
			'threads_app_id'               => '',
			'threads_app_secret'           => '',
			'threads_user_id'              => '',
			'x_client_id'                 => '',
			'x_client_secret'             => '',
			'x_user_id'                   => '',
			'linkedin_client_id'           => '',
			'linkedin_client_secret'       => '',
			'linkedin_author_urn'          => '',
			'linkedin_version'             => '202608',
			'pinterest_app_id'             => '',
			'pinterest_app_secret'         => '',
			'pinterest_board_id'           => '',
			'bluesky_handle'               => '',
			'bluesky_app_password'         => '',
			'bluesky_service_url'          => 'https://bsky.social',
			'tumblr_consumer_key'          => '',
			'tumblr_consumer_secret'       => '',
			'tumblr_blog_identifier'       => '',
			'ai_enabled'                   => false,
			'ai_text_model'                => '',
			'ai_image_enabled'             => false,
			'ai_image_model'               => '',
			'ai_art_style'                 => 'auto',
			'ai_art_style_custom'          => '',
			'ai_brand_enabled'             => false,
			'ai_brand_font'                => 'sans-serif',
			'ai_brand_background'          => '#ffffff',
			'ai_brand_text'                => '#172b4d',
			'ai_brand_accent'              => '#2271b1',
			'ai_brand_extra'               => '#2271b1',
			'facebook_template'            => "{title}\n\n{excerpt}\n\n{url}\n\n{category} {tags}",
			'instagram_template'           => "{title}\n\n{paragraph}\n\nLeia a informação completa em {domain}\n\n{category} {tags}",
			'x_template'                   => "{title}\n\n{excerpt}\n\n{url}\n\n{category} {tags}",
			'threads_template'             => "{title}\n\n{excerpt}\n\n{url}\n\n{category} {tags}",
			'linkedin_template'            => "{title}\n\n{excerpt}\n\n{url}\n\n{category} {tags}",
			'pinterest_template'           => "{title}\n\n{excerpt}\n\nLeia a informação completa em {domain}\n\n{category} {tags}",
			'bluesky_template'             => "{title}\n\n{excerpt}\n\n{url}\n\n{category} {tags}",
			'tumblr_template'              => "{title}\n\n{paragraph}\n\n{url}\n\n{category} {tags}",
			'delete_data_on_uninstall'     => false,
		);
	}

	/** @return array */
	public static function all() {
		$stored = (array) get_option( self::OPTION, array() );
		$settings = wp_parse_args( $stored, self::defaults() );

		
		if ( ! isset( $stored['ai_brand_extra'] ) ) {
			$settings['ai_brand_extra'] = $settings['ai_brand_accent'];
		}
		return $settings;
	}

	/** @return array */
	public static function enabled_networks() {
		return array_values( array_intersect( array_keys( self::networks() ), (array) self::all()['enabled_networks'] ) );
	}

	/**
	 * Whether a network has a usable destination and authorization.
	 *
	 * @param string $network Network key.
	 * @return bool
	 */
	public static function network_ready( $network ) {
		$settings = self::all();
		switch ( $network ) {
			case 'facebook':
				$page_id = trim( (string) $settings['meta_page_id'] );
				return '' !== $page_id && '' !== \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::resource_token( 'meta', $page_id );
			case 'instagram':
				$ig_id = trim( (string) $settings['instagram_user_id'] );
				$meta  = \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::get( 'meta' );
				$page_id = '' !== $ig_id && ! empty( $meta['instagram_parents'][ $ig_id ] ) ? (string) $meta['instagram_parents'][ $ig_id ] : '';
				return '' !== $ig_id && '' !== $page_id && '' !== \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::resource_token( 'meta', $page_id );
			case 'threads':
				return '' !== trim( (string) $settings['threads_user_id'] ) && \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::connected( 'threads' );
			case 'x':
				$user_id = trim( (string) $settings['x_user_id'] );
				$connection = \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::get( 'x' );
				return '' !== $user_id && ! empty( $connection['resources'][ $user_id ] ) && \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::connected( 'x' );
			case 'linkedin':
				return '' !== trim( (string) $settings['linkedin_author_urn'] ) && \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::connected( 'linkedin' );
			case 'pinterest':
				return '' !== trim( (string) $settings['pinterest_board_id'] ) && \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::connected( 'pinterest' );
			case 'bluesky':
				return '' !== trim( (string) $settings['bluesky_handle'] ) && '' !== trim( self::secret( 'bluesky_app_password' ) );
			case 'tumblr':
				return '' !== trim( (string) $settings['tumblr_blog_identifier'] ) && \IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore::connected( 'tumblr' );
		}
		return false;
	}

	/** @param string $key Setting key. @return string */
	public static function secret( $key ) {
		$settings = self::all();
		$value    = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		return '' === $value ? '' : Crypto::decrypt( $value );
	}

	/** @return array */
	public static function secret_keys() {
		return array(
			'meta_app_secret',
			'threads_app_secret',
			'x_client_secret',
			'linkedin_client_secret',
			'pinterest_app_secret',
			'bluesky_app_password',
			'tumblr_consumer_secret',
		);
	}
}
