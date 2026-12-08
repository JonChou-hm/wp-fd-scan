<?php
/**
 * REST API: brigade-share/v1.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Rest {

	const NS = 'brigade-share/v1';

	/** @var Settings */
	private $settings;

	/** @var Networks */
	private $networks;

	/** @var Presets */
	private $presets;

	/** @var Analytics */
	private $analytics;

	/** @var Renderer */
	private $renderer;

	public function __construct( Settings $settings, Networks $networks, Presets $presets, Analytics $analytics, Renderer $renderer ) {
		$this->settings  = $settings;
		$this->networks  = $networks;
		$this->presets   = $presets;
		$this->analytics = $analytics;
		$this->renderer  = $renderer;
	}

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public function routes() {
		$admin = array( $this, 'can_manage' );

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => $admin,
					'args'                => array(
						'settings' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/settings/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_settings' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NS,
			'/settings/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_settings' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NS,
			'/settings/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_settings' ),
				'permission_callback' => $admin,
				'args'                => array(
					'data' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/presets/apply',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'apply_preset' ),
				'permission_callback' => $admin,
				'args'                => array(
					'id' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/networks/custom',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_custom' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_custom' ),
					'permission_callback' => $admin,
					'args'                => array(
						'network' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/networks/custom/(?P<id>custom-[a-z0-9_-]+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_custom' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_custom' ),
					'permission_callback' => $admin,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/analytics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'analytics' ),
				'permission_callback' => $admin,
				'args'                => array(
					'range' => array(
						'type'    => 'integer',
						'default' => 30,
						'minimum' => 1,
						'maximum' => 365,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $admin,
				'args'                => array(
					'design'  => array( 'type' => 'object' ),
					'context' => array(
						'type'    => 'string',
						'enum'    => array( 'inline', 'sidebar' ),
						'default' => 'inline',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'track' ),
				'permission_callback' => '__return_true', // Public by design: cached pages have no nonce.
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
					),
					'network' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	public function get_settings() {
		return rest_ensure_response( $this->settings->get() );
	}

	public function update_settings( \WP_REST_Request $request ) {
		$partial = $request->get_param( 'settings' );
		if ( ! is_array( $partial ) ) {
			return new \WP_Error( 'brigade_share_invalid', __( 'Settings must be an object.', 'brigade-social-share' ), array( 'status' => 400 ) );
		}
		unset( $partial['version'] );
		return rest_ensure_response( $this->settings->update( $partial ) );
	}

	public function reset_settings() {
		return rest_ensure_response( $this->settings->reset() );
	}

	public function export_settings() {
		return rest_ensure_response(
			array(
				'plugin'   => 'brigade-social-share',
				'version'  => BRIGADE_SHARE_VERSION,
				'exported' => gmdate( 'c' ),
				'settings' => $this->settings->get(),
			)
		);
	}

	public function import_settings( \WP_REST_Request $request ) {
		$data = $request->get_param( 'data' );
		if ( ! is_array( $data ) || ! isset( $data['plugin'], $data['settings'] ) || 'brigade-social-share' !== $data['plugin'] || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'brigade_share_import', __( 'This file is not a Brigade Share export.', 'brigade-social-share' ), array( 'status' => 400 ) );
		}
		$version  = isset( $data['settings']['version'] ) ? (int) $data['settings']['version'] : 0;
		$settings = Settings::migrate( $data['settings'], $version );
		return rest_ensure_response( $this->settings->replace( Settings::merge( Settings::defaults(), $settings ) ) );
	}

	public function apply_preset( \WP_REST_Request $request ) {
		$design = $this->presets->apply( $request->get_param( 'id' ), $this->settings->value( 'design', array() ) );
		if ( null === $design ) {
			return new \WP_Error( 'brigade_share_preset', __( 'That preset is not available.', 'brigade-social-share' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( $this->settings->update( array( 'design' => $design ) ) );
	}

	public function list_custom() {
		return rest_ensure_response( $this->settings->value( 'custom_networks', array() ) );
	}

	public function save_custom( \WP_REST_Request $request ) {
		$item = $request->get_param( 'network' );
		if ( ! is_array( $item ) ) {
			$item = $request->get_json_params();
		}
		$id = $request->get_param( 'id' );
		if ( $id ) {
			$item['id'] = $id;
		}
		$clean = Settings::sanitize_custom_network( $item );
		if ( ! $clean ) {
			return new \WP_Error( 'brigade_share_custom', __( 'A custom button needs a name and an https, mailto, sms or tel share link.', 'brigade-social-share' ), array( 'status' => 400 ) );
		}

		$s      = $this->settings->get();
		$custom = $s['custom_networks'];
		$index  = array_search( $clean['id'], wp_list_pluck( $custom, 'id' ), true );
		if ( false === $index ) {
			if ( count( $custom ) >= Settings::custom_limit() ) {
				return new \WP_Error( 'brigade_share_custom_limit', sprintf( /* translators: %d: number of custom buttons */ __( 'You can add up to %d custom buttons.', 'brigade-social-share' ), Settings::custom_limit() ), array( 'status' => 403 ) );
			}
			$custom[]          = $clean;
			$s['networks'][] = array( 'id' => $clean['id'], 'label' => '', 'device' => 'all' );
		} else {
			$custom[ $index ] = $clean;
		}
		$s['custom_networks'] = $custom;
		return rest_ensure_response( $this->settings->replace( $s ) );
	}

	public function delete_custom( \WP_REST_Request $request ) {
		$id                   = $request->get_param( 'id' );
		$s                    = $this->settings->get();
		$s['custom_networks'] = array_values(
			array_filter(
				$s['custom_networks'],
				static function ( $c ) use ( $id ) {
					return $c['id'] !== $id;
				}
			)
		);
		$s['networks']        = array_values(
			array_filter(
				$s['networks'],
				static function ( $n ) use ( $id ) {
					return $n['id'] !== $id;
				}
			)
		);
		return rest_ensure_response( $this->settings->replace( $s ) );
	}

	public function analytics( \WP_REST_Request $request ) {
		return rest_ensure_response( $this->analytics->stats( (int) $request->get_param( 'range' ) ) );
	}

	public function preview( \WP_REST_Request $request ) {
		$design = $request->get_param( 'design' );
		$html   = $this->renderer->render(
			array(
				'context' => $request->get_param( 'context' ),
				'design'  => is_array( $design ) ? $design : array(),
				'post_id' => 0,
			)
		);
		return rest_ensure_response( array( 'html' => $html ) );
	}

	/**
	 * Public click tracking. Validates input, rate limits per hashed IP, echoes nothing back.
	 */
	public function track( \WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		$network = $request->get_param( 'network' );

		if ( ! $this->networks->exists( $network ) || ( $post_id > 0 && 'publish' !== get_post_status( $post_id ) ) ) {
			return new \WP_REST_Response( null, 204 );
		}
		if ( $this->rate_limited() ) {
			return new \WP_REST_Response( null, 204 );
		}
		$this->analytics->record( $post_id, $network );
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * At most 30 tracked clicks per visitor per 10 minutes. Only a keyed one-way hash of the IP is kept, in a transient that expires after 10 minutes.
	 */
	private function rate_limited() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'brigade_share_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 24 );
		$hit = (int) get_transient( $key );
		if ( $hit >= (int) apply_filters( 'brigade_share_track_limit', 30 ) ) {
			return true;
		}
		set_transient( $key, $hit + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}
}
