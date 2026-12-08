<?php
/**
 * Extension (add-on) registry with API version negotiation.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps track of add-ons (e.g. Pro) that extend Lite.
 *
 * Usage (from an add-on, on `wksfc_loaded`):
 *
 *     $result = wksfc()->extensions()->register( 'pro', array(
 *         'name'         => 'My Add-on',
 *         'version'      => '1.0.0',
 *         'api_version'  => '1.0',      // WKSFC_EXTENSION_API the add-on was built against.
 *         'requires_lite'=> '1.0.0',    // Minimum Lite version.
 *         'features'     => array( 'feeds', ... ), // Ids of existing features the add-on improves (optional).
 *         'upgrade_url'  => '',
 *     ) );
 *     if ( is_wp_error( $result ) ) { // Incompatible: stay dormant. }
 */
class Extension_Registry {

	/**
	 * Registered extensions.
	 *
	 * @var array<string,array>
	 */
	private $extensions = array();

	/**
	 * Rejected registrations (slug => WP_Error) for admin notices.
	 *
	 * @var array<string,\WP_Error>
	 */
	private $rejected = array();

	/**
	 * Register an extension.
	 *
	 * @param string $slug Unique slug.
	 * @param array  $args Arguments.
	 * @return true|\WP_Error
	 */
	public function register( $slug, array $args ) {
		$slug = sanitize_key( $slug );
		$args = wp_parse_args(
			$args,
			array(
				'name'          => $slug,
				'version'       => '0.0.0',
				'api_version'   => '0.0',
				'requires_lite' => '0.0.0',
				'features'      => array(),
			)
		);

		$error = $this->compatibility_error( $args );
		if ( $error ) {
			$this->rejected[ $slug ] = $error;
			return $error;
		}

		$this->extensions[ $slug ] = $args;

		/**
		 * Fires when an extension registered successfully.
		 *
		 * @since 1.0.0
		 * @param string $slug Extension slug.
		 * @param array  $args Extension arguments.
		 */
		do_action( 'wksfc_extension_registered', $slug, $args );
		return true;
	}

	/**
	 * Check API / version compatibility.
	 *
	 * @param array $args Args.
	 * @return \WP_Error|null
	 */
	private function compatibility_error( array $args ) {
		$lite_major = (int) strtok( WKSFC_EXTENSION_API, '.' );
		$ext_major  = (int) strtok( (string) $args['api_version'], '.' );
		if ( $lite_major !== $ext_major ) {
			return new \WP_Error(
				'wksfc_extension_api_mismatch',
				sprintf(
					/* translators: 1: add-on name, 2: add-on API version, 3: Lite API version. */
					__( '%1$s was built for extension API %2$s, but Webkul Commerce Data Sync for Salesforce and WooCommerce provides API %3$s. Please update both plugins to compatible versions.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					$args['name'],
					$args['api_version'],
					WKSFC_EXTENSION_API
				)
			);
		}
		if ( version_compare( (string) $args['api_version'], WKSFC_EXTENSION_API, '>' ) ) {
			return new \WP_Error(
				'wksfc_extension_api_newer',
				sprintf(
					/* translators: 1: add-on name, 2: required API version. */
					__( '%1$s needs a newer Webkul Commerce Data Sync for Salesforce and WooCommerce (extension API %2$s). Please update Webkul Commerce Data Sync for Salesforce and WooCommerce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					$args['name'],
					$args['api_version']
				)
			);
		}
		if ( version_compare( WKSFC_VERSION, (string) $args['requires_lite'], '<' ) ) {
			return new \WP_Error(
				'wksfc_extension_lite_too_old',
				sprintf(
					/* translators: 1: add-on name, 2: required Lite version. */
					__( '%1$s requires Webkul Commerce Data Sync for Salesforce and WooCommerce %2$s or newer. Please update Webkul Commerce Data Sync for Salesforce and WooCommerce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					$args['name'],
					$args['requires_lite']
				)
			);
		}
		return null;
	}

	/**
	 * Whether an extension is registered.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public function is_registered( $slug ) {
		return isset( $this->extensions[ $slug ] );
	}

	/**
	 * Registered extension data.
	 *
	 * @param string|null $slug Slug or null for all.
	 * @return array
	 */
	public function get( $slug = null ) {
		if ( null === $slug ) {
			return $this->extensions;
		}
		return $this->extensions[ $slug ] ?? array();
	}

	/**
	 * Feature ids that registered extensions declare they improve.
	 *
	 * @return string[]
	 */
	public function enhanced_features() {
		$ids = array();
		foreach ( $this->extensions as $ext ) {
			$ids = array_merge( $ids, (array) $ext['features'] );
		}
		return array_values( array_unique( array_map( 'sanitize_key', $ids ) ) );
	}

	/**
	 * Rejected registrations.
	 *
	 * @return array<string,\WP_Error>
	 */
	public function rejected() {
		return $this->rejected;
	}
}
