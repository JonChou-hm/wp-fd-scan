<?php
/**
 * Storage settings + provider factory for UM Export Pro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_Storage_Manager {

	const OPTION_KEY = 'umef_storage_settings';

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'provider'           => 'local',
			's3_region'          => 'us-east-1',
			's3_bucket'          => '',
			's3_access_key'      => '',
			's3_secret_key'      => '',
			's3_prefix'          => 'umef-exports/',
			's3_remove_local'    => 1,
			's3_delivery_domain' => '',
			's3_object_acl'      => 'private',
		);
	}

	/**
	 * Merged settings with constants taking precedence.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = array_merge( self::defaults(), $stored );

		if ( defined( 'UMEF_STORAGE_SETTINGS' ) && is_array( UMEF_STORAGE_SETTINGS ) ) {
			$settings = array_merge( $settings, UMEF_STORAGE_SETTINGS );
		}
		if ( defined( 'UMEF_AWS_ACCESS_KEY_ID' ) ) {
			$settings['s3_access_key'] = (string) UMEF_AWS_ACCESS_KEY_ID;
		}
		if ( defined( 'UMEF_AWS_SECRET_ACCESS_KEY' ) ) {
			$settings['s3_secret_key'] = (string) UMEF_AWS_SECRET_ACCESS_KEY;
		}
		if ( defined( 'UMEF_AWS_BUCKET' ) ) {
			$settings['s3_bucket'] = (string) UMEF_AWS_BUCKET;
		}
		if ( defined( 'UMEF_AWS_REGION' ) ) {
			$settings['s3_region'] = (string) UMEF_AWS_REGION;
		}
		if ( defined( 'UMEF_STORAGE_PROVIDER' ) ) {
			$settings['provider'] = sanitize_key( (string) UMEF_STORAGE_PROVIDER );
		}

		$settings['provider'] = in_array( $settings['provider'], array( 'local', 's3' ), true )
			? $settings['provider']
			: 'local';
		// Free plugin: Amazon S3 is Pro-only. Always resolve to local disk.
		$settings['provider'] = 'local';
		$settings['s3_remove_local'] = empty( $settings['s3_remove_local'] ) ? 0 : 1;
		$settings['s3_object_acl']   = ( $settings['s3_object_acl'] === 'public-read' ) ? 'public-read' : 'private';

		/**
		 * Filter resolved storage settings.
		 *
		 * @param array $settings
		 */
		return apply_filters( 'umef_storage_settings', $settings );
	}

	/**
	 * Keys locked by PHP constants (read-only in UI).
	 *
	 * @return string[]
	 */
	public static function defined_keys() {
		$keys = array();
		if ( defined( 'UMEF_STORAGE_SETTINGS' ) && is_array( UMEF_STORAGE_SETTINGS ) ) {
			$keys = array_merge( $keys, array_keys( UMEF_STORAGE_SETTINGS ) );
		}
		if ( defined( 'UMEF_STORAGE_PROVIDER' ) ) {
			$keys[] = 'provider';
		}
		if ( defined( 'UMEF_AWS_ACCESS_KEY_ID' ) ) {
			$keys[] = 's3_access_key';
		}
		if ( defined( 'UMEF_AWS_SECRET_ACCESS_KEY' ) ) {
			$keys[] = 's3_secret_key';
		}
		if ( defined( 'UMEF_AWS_BUCKET' ) ) {
			$keys[] = 's3_bucket';
		}
		if ( defined( 'UMEF_AWS_REGION' ) ) {
			$keys[] = 's3_region';
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( array $input ) {
		$current  = self::get_settings();
		$defaults = self::defaults();
		$out      = $defaults;
		$locked   = self::defined_keys();

		$provider = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : $current['provider'];
		$out['provider'] = in_array( $provider, array( 'local', 's3' ), true ) ? $provider : 'local';
		// Free plugin: never persist S3 as active provider.
		$out['provider'] = 'local';

		$out['s3_region'] = isset( $input['s3_region'] )
			? sanitize_text_field( (string) $input['s3_region'] )
			: (string) $current['s3_region'];
		$out['s3_bucket'] = isset( $input['s3_bucket'] )
			? sanitize_text_field( (string) $input['s3_bucket'] )
			: (string) $current['s3_bucket'];
		$out['s3_prefix'] = isset( $input['s3_prefix'] )
			? sanitize_text_field( (string) $input['s3_prefix'] )
			: (string) $current['s3_prefix'];
		$out['s3_delivery_domain'] = isset( $input['s3_delivery_domain'] )
			? sanitize_text_field( (string) $input['s3_delivery_domain'] )
			: (string) $current['s3_delivery_domain'];
		$out['s3_remove_local'] = empty( $input['s3_remove_local'] ) ? 0 : 1;
		$acl = isset( $input['s3_object_acl'] ) ? (string) $input['s3_object_acl'] : (string) $current['s3_object_acl'];
		$out['s3_object_acl'] = ( $acl === 'public-read' ) ? 'public-read' : 'private';

		$access = isset( $input['s3_access_key'] ) ? sanitize_text_field( (string) $input['s3_access_key'] ) : '';
		$secret = isset( $input['s3_secret_key'] ) ? (string) $input['s3_secret_key'] : '';
		$out['s3_access_key'] = ( $access !== '' ) ? $access : (string) $current['s3_access_key'];
		// Keep existing secret when the form posts the obfuscated placeholder.
		if ( $secret !== '' && strpos( $secret, '••••' ) === false ) {
			$out['s3_secret_key'] = sanitize_text_field( $secret );
		} else {
			$out['s3_secret_key'] = (string) $current['s3_secret_key'];
		}

		foreach ( $locked as $key ) {
			if ( array_key_exists( $key, $current ) ) {
				$out[ $key ] = $current[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Persist settings to the options table (constants still win at runtime).
	 *
	 * @param array<string, mixed> $settings
	 * @return void
	 */
	public static function save_settings( array $settings ) {
		$to_store = self::sanitize_settings( $settings );
		// Never persist secrets that are supplied only via constants.
		if ( in_array( 's3_access_key', self::defined_keys(), true ) ) {
			$to_store['s3_access_key'] = '';
		}
		if ( in_array( 's3_secret_key', self::defined_keys(), true ) ) {
			$to_store['s3_secret_key'] = '';
		}
		update_option( self::OPTION_KEY, $to_store, false );
	}

	/**
	 * @return UMEF_Storage_Provider
	 */
	public static function get_provider() {
		$settings = self::get_settings();

		/**
		 * Filter the active storage provider instance.
		 *
		 * @param UMEF_Storage_Provider|null $provider
		 * @param array                           $settings
		 */
		$filtered = apply_filters( 'umef_storage_provider', null, $settings );
		if ( $filtered instanceof UMEF_Storage_Provider ) {
			return $filtered;
		}

		// Free: local disk only. Amazon S3 ships in UM Export Pro.
		return new UMEF_Local_Storage_Provider();
	}

	/**
	 * Store a finished export file via the active provider and build a download URL.
	 *
	 * @param string               $local_path
	 * @param int                  $expiration
	 * @param array<string, mixed> $context
	 * @return array{artifact:array,download_url:string}|\WP_Error
	 */
	public static function store_and_get_download_url( $local_path, $expiration = DAY_IN_SECONDS, array $context = array() ) {
		$provider = self::get_provider();
		$artifact = $provider->store( $local_path, $context );
		if ( is_wp_error( $artifact ) ) {
			return $artifact;
		}
		$url = $provider->get_download_url( $artifact, $expiration );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		return array(
			'artifact'     => $artifact,
			'download_url' => (string) $url,
		);
	}

	/**
	 * Obfuscate secret for display.
	 *
	 * @param string $secret
	 * @return string
	 */
	public static function obfuscate_secret( $secret ) {
		$secret = (string) $secret;
		if ( $secret === '' ) {
			return '';
		}
		return '••••••••••••' . substr( $secret, -4 );
	}
}
