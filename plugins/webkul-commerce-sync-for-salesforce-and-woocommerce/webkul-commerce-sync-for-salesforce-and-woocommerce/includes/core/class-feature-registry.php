<?php
/**
 * Central feature registry: lists the features of this plugin and of any add-on that registers
 * its own (via `wksfc_register_features`), so the admin UI can describe them.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Every registered feature is usable. Feature states:
 *  - available : registered feature.
 *  - enhanced  : feature that a registered extension declares it improves.
 *
 * Nothing in this plugin is disabled, limited or hidden behind a licence or an add-on: an add-on
 * only adds its own code and registers its own features here.
 */
class Feature_Registry {

	/**
	 * Raw definitions.
	 *
	 * @var array<string,array>
	 */
	private $features = array();

	/**
	 * Resolved cache.
	 *
	 * @var array|null
	 */
	private $resolved = null;

	/**
	 * Extension registry.
	 *
	 * @var Extension_Registry
	 */
	private $extensions;

	/**
	 * Constructor.
	 *
	 * @param Extension_Registry $extensions Extension registry.
	 */
	public function __construct( Extension_Registry $extensions ) {
		$this->extensions = $extensions;
	}

	/**
	 * Register a feature.
	 *
	 * @param string $id   Feature id.
	 * @param array  $args {
	 *     @type string $label       Label.
	 *     @type string $description Short description.
	 *     @type string $tab         Admin tab the feature belongs to.
	 * }
	 */
	public function register( $id, array $args ) {
		$id                    = sanitize_key( $id );
		$this->features[ $id ] = wp_parse_args(
			$args,
			array(
				'id'          => $id,
				'label'       => $id,
				'description' => '',
				'tab'         => '',
			)
		);
		$this->resolved        = null;
	}

	/**
	 * Resolve states (marks features enhanced by extensions, applies the `wksfc_features` filter).
	 *
	 * @return array<string,array>
	 */
	public function all() {
		if ( null !== $this->resolved ) {
			return $this->resolved;
		}
		$enhanced = $this->extensions->enhanced_features();
		$features = array();
		foreach ( $this->features as $id => $feature ) {
			$feature['state'] = in_array( $id, $enhanced, true ) ? 'enhanced' : 'available';
			$features[ $id ]  = $feature;
		}

		/**
		 * Filter resolved features (e.g. to add or describe an add-on's own features).
		 *
		 * @since 1.0.0
		 * @param array<string,array> $features Features keyed by id; each has id,label,description,tab,state.
		 */
		$features = (array) apply_filters( 'wksfc_features', $features );

		// Only cache once all plugins had a chance to hook in.
		if ( did_action( 'wksfc_extensions_ready' ) && did_action( 'init' ) ) {
			$this->resolved = $features;
		}
		return $features;
	}

	/**
	 * Feature definition.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public function get( $id ) {
		$all = $this->all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Whether the feature exists (registered by this plugin or by an active add-on).
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public function is_enabled( $id ) {
		return null !== $this->get( $id );
	}

	/**
	 * State string or 'unknown'.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	public function state( $id ) {
		$feature = $this->get( $id );
		return $feature ? $feature['state'] : 'unknown';
	}

	/**
	 * Clear cache (after an extension registers late).
	 */
	public function flush() {
		$this->resolved = null;
	}
}
