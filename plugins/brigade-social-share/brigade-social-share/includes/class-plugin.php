<?php
/**
 * Service container and hook wiring.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var Settings */
	public $settings;

	/** @var Networks */
	public $networks;

	/** @var Presets */
	public $presets;

	/** @var Renderer */
	public $renderer;

	/** @var Analytics */
	public $analytics;

	/** @var Assets */
	public $assets;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	private function boot() {
		$this->settings  = new Settings();
		$this->networks  = new Networks( $this->settings );
		$this->presets   = new Presets();
		$this->analytics = new Analytics();
		$this->assets    = new Assets( $this->settings );
		$this->renderer  = new Renderer( $this->settings, $this->networks, $this->analytics, $this->assets );

		// Settings defaults are translated, so nothing reads them before init.
		add_action( 'init', array( $this->settings, 'maybe_migrate' ), 5 );

		( new Placements( $this->settings, $this->renderer, $this->assets ) )->register();
		( new Rest( $this->settings, $this->networks, $this->presets, $this->analytics, $this->renderer ) )->register();
		( new Shortcode( $this->renderer, $this->presets ) )->register();
		( new Post_Meta() )->register();
		( new Admin( $this->settings, $this->networks, $this->presets ) )->register();
		$this->assets->register();
		$this->analytics->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
	}

	public function register_block() {
		$asset = Assets::asset_file( 'block' );
		wp_register_script( 'brigade-share-block', BRIGADE_SHARE_URL . 'build/block.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'brigade-share-block', 'brigade-social-share', BRIGADE_SHARE_DIR . 'languages' );

		Assets::register_public();
		register_block_type(
			BRIGADE_SHARE_DIR . 'blocks/buttons',
			array(
				'editor_script'   => 'brigade-share-block',
				'editor_style'    => 'brigade-share',
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Server render for brigade-share/buttons.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$args = array( 'context' => 'block' );
		if ( ! empty( $attributes['networks'] ) && is_array( $attributes['networks'] ) ) {
			$args['networks'] = array_map( 'sanitize_key', $attributes['networks'] );
		}
		if ( ! empty( $attributes['title'] ) ) {
			$args['title'] = sanitize_text_field( $attributes['title'] );
		}
		$args['design'] = Shortcode::design_overrides( array_merge( Shortcode::design_atts(), array_intersect_key( $attributes, Shortcode::design_atts() ) ), $this->presets );
		$html = $this->renderer->render( $args );
		if ( '' === $html ) {
			return '';
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	public function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p>' . esc_html__( 'When a visitor clicks a share button, this site counts the click per post, network and day. The count does not include an IP address, user ID or cookie.', 'brigade-social-share' ) . '</p>';
		$content .= '<p>' . esc_html__( 'To stop abuse, each click also stores a keyed one-way hash of the IP address of the visitor in a temporary record that is deleted after 10 minutes. The IP address itself is never stored.', 'brigade-social-share' ) . '</p>';
		$content .= '<p>' . esc_html__( 'No request is made to a social network until the visitor clicks its button. The visitor then goes to that network, which handles their data under its own privacy policy. If a visitor shares to Mastodon, the server name they enter is saved in their own browser (localStorage) so they do not have to type it again; it is not sent to this site.', 'brigade-social-share' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Brigade Social Share', 'brigade-social-share' ), wp_kses_post( $content ) );
	}

	public static function activate() {
		Analytics::install();
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
		Analytics::schedule();
	}

	public static function deactivate() {
		Analytics::unschedule();
	}
}
