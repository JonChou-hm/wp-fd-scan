<?php
namespace ProdScribe_AI\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 *
 * Handles the settings page for the plugin.
 */
class Settings {

	/**
	 * Init settings.
	 */
	public function init() {
		add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	/**
	 * Add menu page.
	 */
	public function add_menu_page() {
		add_menu_page(
			__( 'AI Product Description Generator', 'prodscribe-ai-for-woocommerce' ),
			__( 'AI Descriptions', 'prodscribe-ai-for-woocommerce' ),
			'manage_options',
			'prodscribe-ai-for-woocommerce',
			[ $this, 'render_settings_page' ],
			'dashicons-superhero',
			56
		);

		add_submenu_page(
			'prodscribe-ai-for-woocommerce',
			__( 'Settings', 'prodscribe-ai-for-woocommerce' ),
			__( 'Settings', 'prodscribe-ai-for-woocommerce' ),
			'manage_options',
			'prodscribe-ai-for-woocommerce',
			[ $this, 'render_settings_page' ]
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting( 'prodscribe_ai_settings', 'prodscribe_ai_provider', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'prodscribe_ai_settings', 'prodscribe_ai_api_key', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'prodscribe_ai_settings', 'prodscribe_ai_model', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'prodscribe_ai_settings', 'prodscribe_ai_include_image', [ 'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'prodscribe_ai_settings', 'prodscribe_ai_max_tokens', [ 'sanitize_callback' => 'absint' ] );

		add_settings_section(
			'prodscribe_ai_general',
			__( 'General Settings', 'prodscribe-ai-for-woocommerce' ),
			null,
			'prodscribe-ai-for-woocommerce'
		);

		add_settings_field(
			'prodscribe_ai_provider',
			__( 'AI Provider', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_provider_field' ],
			'prodscribe-ai-for-woocommerce',
			'prodscribe_ai_general'
		);

		add_settings_field(
			'prodscribe_ai_api_key',
			__( 'API Key', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_api_key_field' ],
			'prodscribe-ai-for-woocommerce',
			'prodscribe_ai_general'
		);

		add_settings_field(
			'prodscribe_ai_model',
			__( 'Model (Optional)', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_model_field' ],
			'prodscribe-ai-for-woocommerce',
			'prodscribe_ai_general'
		);

		add_settings_field(
			'prodscribe_ai_include_image',
			__( 'Include Product Image', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_include_image_field' ],
			'prodscribe-ai-for-woocommerce',
			'prodscribe_ai_general'
		);

		add_settings_field(
			'prodscribe_ai_max_tokens',
			__( 'Max Tokens', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_max_tokens_field' ],
			'prodscribe-ai-for-woocommerce',
			'prodscribe_ai_general'
		);
	}

	/**
	 * Render provider field.
	 */
	public function render_provider_field() {
		$provider = get_option( 'prodscribe_ai_provider', 'openai' );
		?>
		<select name="prodscribe_ai_provider">
			<option value="openai" <?php selected( $provider, 'openai' ); ?>>OpenAI</option>
			<option value="openrouter" <?php selected( $provider, 'openrouter' ); ?>>OpenRouter API</option>
		</select>
		<p class="description"><?php esc_html_e( 'Select the AI provider you want to use.', 'prodscribe-ai-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render API key field.
	 */
	public function render_api_key_field() {
		$api_key     = get_option( 'prodscribe_ai_api_key', '' );
		$trial_count = (int) get_option( 'prodscribe_ai_trial_count', 0 );
		?>
		<input type="password" name="prodscribe_ai_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text">
		<?php if ( empty( $api_key ) ) : ?>
			<p class="description" style="color: #00a0d2;">
				<strong><?php esc_html_e( 'Trial Mode Active:', 'prodscribe-ai-for-woocommerce' ); ?></strong>
				<?php printf( esc_html__( 'You are currently using the free trial. %d/10 prompts used.', 'prodscribe-ai-for-woocommerce' ), $trial_count ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render model field.
	 */
	public function render_model_field() {
		$model = get_option( 'prodscribe_ai_model', '' );
		?>
		<input type="text" name="prodscribe_ai_model" value="<?php echo esc_attr( $model ); ?>" class="regular-text" placeholder="e.g., gpt-4">
		<p class="description"><?php esc_html_e( 'Leave empty to use default model.', 'prodscribe-ai-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render include image field.
	 */
	public function render_include_image_field() {
		$include_image = get_option( 'prodscribe_ai_include_image', 'yes' );
		?>
		<label>
			<input type="checkbox" name="prodscribe_ai_include_image" value="yes" <?php checked( $include_image, 'yes' ); ?>>
			<?php esc_html_e( 'Send product image to AI (for Vision models)', 'prodscribe-ai-for-woocommerce' ); ?>
		</label>
		<?php
	}

	/**
	 * Render max tokens field.
	 */
	public function render_max_tokens_field() {
		$max_tokens = get_option( 'prodscribe_ai_max_tokens', 500 );
		?>
		<input type="number" name="prodscribe_ai_max_tokens" value="<?php echo esc_attr( $max_tokens ); ?>" class="small-text">
		<p class="description"><?php esc_html_e( 'Maximum number of tokens to generate.', 'prodscribe-ai-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		?>
		<div class="wrap ai-pdg-settings-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post" class="ai-pdg-card">
				<?php
				settings_fields( 'prodscribe_ai_settings' );
				do_settings_sections( 'prodscribe-ai-for-woocommerce' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
