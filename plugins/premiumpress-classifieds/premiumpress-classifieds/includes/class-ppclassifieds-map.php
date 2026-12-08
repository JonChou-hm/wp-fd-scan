<?php
/**
 * Maps: the bundled Leaflet library, the front-end map script and the admin pin
 * picker. Maps are off until the site owner ticks Settings > Maps. Tiles come
 * from OpenStreetMap (filter
 * `ppclassifieds_map_tiles` to use another provider); nothing else is loaded
 * from outside the site.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPClassifieds_Map {

	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
	}

	/** Maps load tiles from an outside server, so they stay off until the site owner turns them on. */
	public static function enabled(): bool {
		return PPClassifieds_Settings::get()['maps'];
	}

	/** @return array{url:string, attribution:string, maxZoom:int} */
	public static function tiles(): array {
		return (array) apply_filters(
			'ppclassifieds_map_tiles',
			array(
				'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
				'maxZoom'     => 19,
			)
		);
	}

	public function register_assets(): void {
		$v = PPCLASSIFIEDS_URL . 'assets/vendor/leaflet/';
		wp_register_style( 'ppclassifieds-leaflet', $v . 'leaflet.css', array(), '1.9.4' );
		wp_register_script( 'ppclassifieds-leaflet', $v . 'leaflet.js', array(), '1.9.4', true );
		wp_register_script( 'ppclassifieds-map', PPCLASSIFIEDS_URL . 'assets/js/map.js', array( 'ppclassifieds-leaflet' ), PPCLASSIFIEDS_VERSION, true );
		wp_localize_script(
			'ppclassifieds-map',
			'ppclassifiedsMap',
			array(
				'tiles'  => self::enabled() ? self::tiles() : array(),
				'icons'  => $v . 'images/',
				'labels' => array(
					'locating'  => __( 'Finding you…', 'premiumpress-classifieds' ),
					'located'   => __( 'Using your location', 'premiumpress-classifieds' ),
					'locateErr' => __( 'Your location isn\'t available. Check your browser\'s permission, or type a place instead.', 'premiumpress-classifieds' ),
				),
			)
		);
	}

	/** Load the map on the current page. */
	public static function enqueue(): void {
		wp_enqueue_style( 'ppclassifieds-leaflet' );
		wp_enqueue_script( 'ppclassifieds-map' );
	}

	/**
	 * Map container markup. Points: [ { lat, lng, title, url, meta } ].
	 *
	 * @param array<int, array<string, mixed>> $points
	 */
	public static function markup( array $points, string $class = '', string $label = '' ): string {
		if ( ! $points || ! self::enabled() ) {
			return '';
		}
		self::enqueue();
		return sprintf(
			'<div class="ppd-map %1$s" data-points="%2$s" role="region" aria-label="%3$s"></div>',
			esc_attr( $class ),
			esc_attr( (string) wp_json_encode( $points ) ),
			esc_attr( '' !== $label ? $label : __( 'Map', 'premiumpress-classifieds' ) )
		);
	}

	/**
	 * Map point for one listing, or null when it has no coordinates.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function point( int $post_id ): ?array {
		$c = PPClassifieds_Listing::coords( $post_id );
		if ( ! $c ) {
			return null;
		}
		return array(
			'lat'   => $c['lat'],
			'lng'   => $c['lng'],
			'title' => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
			'url'   => get_permalink( $post_id ),
			'meta'  => PPClassifieds_Listing::place( $post_id ),
		);
	}

	/** Pin picker in the Location box. */
	public function admin_assets(): void {
		$screen = get_current_screen();
		$ours = class_exists( 'PPClassifieds_Admin_Editor' ) && PPClassifieds_Admin_Editor::is_editor();
		if ( ( ! $ours && ( ! $screen || 'post' !== $screen->base || PPClassifieds_Post_Types::TYPE !== $screen->post_type ) ) || ! PPClassifieds_Profiles::has_section( 'location' ) || ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'ppclassifieds-leaflet' );
		wp_enqueue_script( 'ppclassifieds-admin-map', PPCLASSIFIEDS_URL . 'assets/js/admin-map.js', array( 'ppclassifieds-leaflet' ), PPCLASSIFIEDS_VERSION, true );
		wp_localize_script(
			'ppclassifieds-admin-map',
			'ppclassifiedsAdminMap',
			array(
				'tiles'   => self::tiles(),
				'icons'   => PPCLASSIFIEDS_URL . 'assets/vendor/leaflet/images/',
				'lookup'  => PPClassifieds_Geo::lookup_enabled(),
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'action'  => PPClassifieds_Geo::AJAX_ACTION,
				'nonce'   => wp_create_nonce( PPClassifieds_Geo::AJAX_ACTION ),
				'labels'  => array(
					'finding' => __( 'Looking up…', 'premiumpress-classifieds' ),
					'noAddr'  => __( 'Enter an address first.', 'premiumpress-classifieds' ),
					'failed'  => __( 'Lookup failed. Drag the pin instead.', 'premiumpress-classifieds' ),
					'find'    => __( 'Find on map from the address', 'premiumpress-classifieds' ),
					'help'    => __( 'Click the map or drag the pin to set the exact spot.', 'premiumpress-classifieds' ),
				),
			)
		);
	}
}
