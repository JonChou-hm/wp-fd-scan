<?php
/**
 * Plugin coordinator.
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

final class Logo_Rescue_Plugin {
	/** @var Logo_Rescue_Plugin|null */
	private static $instance;

	/** @var Logo_Rescue_Legacy_Detector */
	private $detector;
	/** @var Logo_Rescue_Legacy_Repository */ private $repository;
	/** @var Logo_Rescue_Assets */ private $assets;
	/** @var Logo_Rescue_Renderer */ private $renderer;

	/** @return Logo_Rescue_Plugin */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Register hooks. */
	public function boot() {
		$this->detector = new Logo_Rescue_Legacy_Detector();
		$this->repository = new Logo_Rescue_Legacy_Repository();
		$this->assets     = new Logo_Rescue_Assets();
		$this->renderer   = new Logo_Rescue_Renderer( $this->assets );
		add_action( 'init', array( $this, 'register_legacy_schema' ), 5 );
		add_action( 'init', array( $this, 'register_compatibility' ), 20 );

		if ( is_admin() ) {
			( new Logo_Rescue_Admin( $this->detector, new Logo_Rescue_Diagnostics(), $this->repository, $this->renderer ) )->register();
		}
	}

	/** Register hidden objects required for safe queries when the legacy plugin is absent. */
	public function register_legacy_schema() {
		if ( $this->detector->legacy_plugin_active() ) {
			return;
		}

		if ( ! post_type_exists( Logo_Rescue_Legacy_Repository::POST_TYPE ) ) {
			register_post_type(
				Logo_Rescue_Legacy_Repository::POST_TYPE,
				array(
					'public'              => false,
					'publicly_queryable'  => false,
					'show_ui'             => false,
					'show_in_rest'        => false,
					'exclude_from_search' => true,
					'supports'            => array( 'title', 'thumbnail' ),
				)
			);
		}

		if ( ! taxonomy_exists( Logo_Rescue_Legacy_Repository::TAXONOMY ) ) {
			register_taxonomy(
				Logo_Rescue_Legacy_Repository::TAXONOMY,
				array( Logo_Rescue_Legacy_Repository::POST_TYPE ),
				array(
					'public'       => false,
					'show_ui'      => false,
					'show_in_rest' => false,
					'hierarchical' => true,
				)
			);
		}
	}

	/** Claim the shortcode only when no other component already owns it. */
	public function register_compatibility() {
		if ( $this->detector->has_shortcode_conflict() ) {
			return;
		}

		( new Logo_Rescue_Shortcode( $this->repository, $this->renderer ) )->register();
	}
}
