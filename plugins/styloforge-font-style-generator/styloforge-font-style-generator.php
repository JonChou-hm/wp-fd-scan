<?php
/**
 * Plugin Name: Styloforge Font Style Generator
 * Description: Adds a live Unicode font style generator to any page or post via shortcode - perfect for Instagram, TikTok, WhatsApp and Discord. Heading and description text can be edited from the Settings screen, no code editing required.
 * Version:     1.0.0
 * Author:      jhon990
 * Text Domain: styloforge-font-style-generator
 * License:     GPL v2 or later
 * Requires PHP: 7.2
 * Requires at least: 5.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Note on maintainability:
 * This file intentionally contains NO editable copy (heading, description,
 * colors). Those live in the database via the Settings screen
 * (Settings -> Styloforge Font Generator). This means the plugin cannot be
 * disabled by a PHP error just from editing text in the admin.
 */

if ( ! class_exists( 'STYFRG_Font_Style_Generator' ) ) :

final class STYFRG_Font_Style_Generator {

	const VERSION    = '1.0.0';
	const OPTION_KEY = 'styfrg_settings';
	const SHORTCODE  = 'styfrg_font_generator';

	/** @var STYFRG_Font_Style_Generator|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
		}
	}

	/**
	 * Returns saved settings merged with safe defaults.
	 */
	public function get_settings() {
		$defaults = array(
			'heading'     => 'Font Style Generator',
			'description' => 'Type your text and instantly convert it into 15+ Unicode styles - ready to copy for Instagram, TikTok, WhatsApp and Discord.',
			'button_text' => 'Copy',
			'placeholder' => 'Type your text here...',
		);

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, $defaults );
	}

	public function register_shortcode() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	public function enqueue_assets() {
		// Only load assets when the shortcode is actually present (performance).
		global $post;
		$should_load = is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, self::SHORTCODE );

		/**
		 * Filter in case the widget needs to be forced to load, e.g. inside
		 * a template or block that doesn't expose post_content.
		 */
		$should_load = apply_filters( 'styfrg_force_load_assets', $should_load );

		if ( ! $should_load ) {
			return;
		}

		wp_enqueue_style(
			'styfrg-style',
			plugins_url( 'assets/css/style.css', __FILE__ ),
			array(),
			self::VERSION
		);

		wp_enqueue_script(
			'styfrg-script',
			plugins_url( 'assets/js/generator.js', __FILE__ ),
			array(),
			self::VERSION,
			true
		);

		wp_localize_script(
			'styfrg-script',
			'styfrgData',
			array(
				'buttonText' => $this->get_settings()['button_text'],
				'copiedText' => 'Copied!',
			)
		);
	}

	/**
	 * Renders the shortcode output (markup only - no logic that can break).
	 */
	public function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'heading'     => '',
				'description' => '',
			),
			$atts,
			self::SHORTCODE
		);

		$settings    = $this->get_settings();
		$heading     = ! empty( $atts['heading'] ) ? $atts['heading'] : $settings['heading'];
		$description = ! empty( $atts['description'] ) ? $atts['description'] : $settings['description'];
		$placeholder = $settings['placeholder'];

		ob_start();
		?>
		<div class="styfrg-wrapper">
			<h2 class="styfrg-heading"><?php echo esc_html( $heading ); ?></h2>
			<p class="styfrg-description"><?php echo esc_html( $description ); ?></p>

			<textarea
				id="styfrg-input"
				class="styfrg-input"
				rows="2"
				placeholder="<?php echo esc_attr( $placeholder ); ?>"
			></textarea>

			<div id="styfrg-results" class="styfrg-results" aria-live="polite"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/*  Admin / Settings                                                   */
	/* ------------------------------------------------------------------ */

	public function add_settings_page() {
		add_options_page(
			'Styloforge Font Generator',
			'Styloforge Font Generator',
			'manage_options',
			'styfrg-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'styfrg_settings_group',
			self::OPTION_KEY,
			array( $this, 'sanitize_settings' )
		);
	}

	public function sanitize_settings( $input ) {
		$clean = array();

		$clean['heading']     = isset( $input['heading'] ) ? sanitize_text_field( $input['heading'] ) : '';
		$clean['description'] = isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '';
		$clean['button_text'] = isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : '';
		$clean['placeholder'] = isset( $input['placeholder'] ) ? sanitize_text_field( $input['placeholder'] ) : '';

		return $clean;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = $this->get_settings();
		?>
		<div class="wrap">
			<h1>Styloforge Font Generator - Settings</h1>
			<p>Customize the widget text here without touching any code. Use the shortcode <code>[<?php echo esc_html( self::SHORTCODE ); ?>]</code> on any page or post.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'styfrg_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="styfrg_heading">Heading</label></th>
						<td>
							<input
								type="text"
								id="styfrg_heading"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[heading]"
								value="<?php echo esc_attr( $settings['heading'] ); ?>"
								class="regular-text"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="styfrg_description">Description</label></th>
						<td>
							<textarea
								id="styfrg_description"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[description]"
								rows="3"
								class="large-text"
							><?php echo esc_textarea( $settings['description'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="styfrg_button_text">Copy button text</label></th>
						<td>
							<input
								type="text"
								id="styfrg_button_text"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[button_text]"
								value="<?php echo esc_attr( $settings['button_text'] ); ?>"
								class="regular-text"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="styfrg_placeholder">Input placeholder text</label></th>
						<td>
							<input
								type="text"
								id="styfrg_placeholder"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[placeholder]"
								value="<?php echo esc_attr( $settings['placeholder'] ); ?>"
								class="regular-text"
							/>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Save Changes' ); ?>
			</form>
		</div>
		<?php
	}
}

endif;

/**
 * Boots the plugin safely.
 * A try/catch stops an unexpected error from crashing the whole site or
 * triggering WordPress's fatal-error auto-pause on this plugin.
 */
if ( ! function_exists( 'styfrg_boot_plugin' ) ) {
	function styfrg_boot_plugin() {
		try {
			if ( class_exists( 'STYFRG_Font_Style_Generator' ) ) {
				STYFRG_Font_Style_Generator::instance();
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'error_log' ) ) {
				error_log( 'Styloforge Font Style Generator error: ' . $e->getMessage() );
			}
		}
	}
}
add_action( 'plugins_loaded', 'styfrg_boot_plugin' );
