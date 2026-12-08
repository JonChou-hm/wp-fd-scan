<?php
/**
 * Plugin admin settings (AI Configuration / Appearance tabs).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Admin
 */
class Kinedio_Admin {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_manual_save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_availability_admin_notices' ) );
		add_action( 'wp_ajax_kinedio_verify_api_availability', array( $this, 'ajax_verify_api_availability' ) );
		add_filter( 'option_page_capability_kinedio_settings', array( $this, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KINEDIO_PLUGIN_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Top-level menu entry (more visible than just the WooCommerce submenu).
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Kinedio Personal Shopper for WooCommerce', 'kinedio-personal-shopper' ),
			__( 'Kinedio Chat', 'kinedio-personal-shopper' ),
			'manage_woocommerce',
			'kinedio-personal-shopper',
			array( $this, 'render_settings' ),
			'dashicons-format-chat',
			56
		);
		// Redundancy: also under WooCommerce for users who look there.
		add_submenu_page(
			'woocommerce',
			__( 'Kinedio Chat', 'kinedio-personal-shopper' ),
			__( 'Kinedio Chat', 'kinedio-personal-shopper' ),
			'manage_woocommerce',
			'kinedio-personal-shopper',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$url = admin_url( 'admin.php?page=kinedio-personal-shopper' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $links;
		}
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kinedio-personal-shopper' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Register options.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'kinedio_settings',
			'kinedio_anthropic_api_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Secrets', 'sanitize_api_key_for_storage' ),
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_model' ),
				'default'           => Kinedio_Model_Tiers::DEFAULT_TIER,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_response_language',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_response_language' ),
				'default'           => 'user',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_catalog_only_mode',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_support_contact_page_id',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_page_id' ),
				'default'           => 0,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_support_faq_page_id',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_page_id' ),
				'default'           => 0,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_max_iterations',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_max_iterations' ),
				'default'           => 8,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_turn_logging',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_uninstall_remove_all_data',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Persona_Config::OPTION_REGISTER,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Persona_Config', 'sanitize_option_register' ),
				'default'           => 'cordial',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Persona_Config::OPTION_LENGTH,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Persona_Config', 'sanitize_option_length' ),
				'default'           => 'balanced',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Persona_Config::OPTION_ADVICE,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Persona_Config', 'sanitize_option_advice' ),
				'default'           => 'light_consultative',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Persona_Config::OPTION_EMOJI,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Persona_Config', 'sanitize_option_emoji' ),
				'default'           => 'sparse',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_rate_limit_max',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_rate_limit_max' ),
				'default'           => 20,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_rate_limit_window',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_rate_limit_window' ),
				'default'           => 60,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_search_catalog_limit',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_search_catalog_limit' ),
				'default'           => 3,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_storefront_cards_max',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_storefront_cards_max' ),
				'default'           => 3,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_mention_result_counts',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => true,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_show_turn_progress',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => true,
			)
		);

		register_setting(
			'kinedio_settings',
			Kinedio_Catalog_Visibility::OPTION_EXCLUDED,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_excluded_taxonomies_option' ),
				'default'           => array(),
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CATEGORIES,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_categories' ),
				'default'           => Kinedio_Catalog_Visibility::DEFAULT_SNAPSHOT_MAX_CATEGORIES,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_TAGS,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_tags' ),
				'default'           => Kinedio_Catalog_Visibility::DEFAULT_SNAPSHOT_MAX_TAGS,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_ATTR_TERMS,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_attr' ),
				'default'           => Kinedio_Catalog_Visibility::DEFAULT_SNAPSHOT_MAX_ATTR_TERMS,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CUSTOM,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_custom' ),
				'default'           => Kinedio_Catalog_Visibility::DEFAULT_SNAPSHOT_MAX_CUSTOM,
			)
		);

		register_setting(
			'kinedio_settings',
			Kinedio_Diagnostics_Store::OPTION_ENABLED,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_retention_days' ),
				'default'           => Kinedio_Diagnostics_Store::DEFAULT_RETENTION_DAYS,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Diagnostics_Store::OPTION_MAX_ROWS,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_max_rows' ),
				'default'           => Kinedio_Diagnostics_Store::DEFAULT_MAX_ROWS,
			)
		);

		// Appearance tab (option storage only; frontend integration handled later).
		register_setting(
			'kinedio_settings',
			'kinedio_color_primary',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_link',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_success',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_inline_title',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_inline_title_align',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_inline_title_align' ),
				'default'           => 'left',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_header',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_button',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_header_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_user_bubble',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_user_bubble_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_button_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_button_hover',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_color_button_hover_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_or_empty' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_button_radius',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_radius' ),
				'default'           => 24,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_window_radius',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_radius' ),
				'default'           => 12,
			)
		);
		register_setting(
			'kinedio_settings',
			'kinedio_font_size_base',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_font_size_base' ),
				'default'           => '',
			)
		);

		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_ENABLED,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_TITLE,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_BUTTON_TEXT,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_PLACEHOLDER,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Floating_Config', 'sanitize_option_visibility_pages' ),
				'default'           => 'everywhere',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_INCLUDED_IDS,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Floating_Config', 'sanitize_included_ids' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_EXCLUDED_IDS,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Floating_Config', 'sanitize_excluded_ids' ),
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_DEVICE,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Floating_Config', 'sanitize_option_device' ),
				'default'           => 'all',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_USERS,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kinedio_Floating_Config', 'sanitize_option_users' ),
				'default'           => 'all',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Floating_Config::OPTION_HIDE_CHECKOUT,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => true,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Availability::OPTION_CHAT_PAUSED,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => true,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Availability::OPTION_PAUSED_MESSAGE,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
				'default'           => false,
			)
		);
		register_setting(
			'kinedio_settings',
			Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_alert_email' ),
				'default'           => '',
			)
		);
	}

	/**
	 * Settings page.
	 *
	 * @return void
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Read-only tab switch behind the manage_woocommerce capability check above; no state change, nonce not required.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'documentation';
		if ( ! in_array( $current_tab, array( 'documentation', 'general', 'search', 'appearance', 'usage', 'diagnostics' ), true ) ) {
			$current_tab = 'documentation';
		}
		$tabs  = array(
			'documentation' => __( 'Documentation', 'kinedio-personal-shopper' ),
			'general'       => __( 'AI Configuration', 'kinedio-personal-shopper' ),
			'search'        => __( 'Search & Catalog', 'kinedio-personal-shopper' ),
			'appearance'    => __( 'Appearance', 'kinedio-personal-shopper' ),
			'usage'         => __( 'Usage', 'kinedio-personal-shopper' ),
			'diagnostics'   => __( 'Diagnostics', 'kinedio-personal-shopper' ),
		);
		$tiers = Kinedio_Model_Tiers::get_tiers();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( __( 'Kinedio Personal Shopper for WooCommerce', 'kinedio-personal-shopper' ) ); ?></h1>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect admin notice flag from $_GET (sanitized with sanitize_key and compared against a literal); the settings page is already behind the manage_woocommerce capability check, so no nonce is required. ?>
			<?php if ( isset( $_GET['kinedio_saved'] ) && '1' === sanitize_key( wp_unslash( $_GET['kinedio_saved'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><strong><?php esc_html_e( 'Settings saved.', 'kinedio-personal-shopper' ); ?></strong></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect admin notice flag from $_GET (sanitized with sanitize_key and compared against a literal); the settings page is already behind the manage_woocommerce capability check, so no nonce is required. ?>
			<?php if ( isset( $_GET['kinedio_error'] ) && 'cards_exceed_limit' === sanitize_key( wp_unslash( $_GET['kinedio_error'] ) ) ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Save aborted.', 'kinedio-personal-shopper' ); ?></strong> <?php esc_html_e( 'The number of product cards on the website cannot exceed the number of products per catalog search. Adjust the values and save again.', 'kinedio-personal-shopper' ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect admin notice flag from $_GET (sanitized with sanitize_key and compared against a literal); the settings page is already behind the manage_woocommerce capability check, so no nonce is required. ?>
			<?php if ( isset( $_GET['kinedio_error'] ) && 'credit_alert_email_required' === sanitize_key( wp_unslash( $_GET['kinedio_error'] ) ) ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Save aborted.', 'kinedio-personal-shopper' ); ?></strong> <?php esc_html_e( 'Enter a valid recipient email address to enable the credit error email alert, or turn the alert off.', 'kinedio-personal-shopper' ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect admin notice flag from $_GET (sanitized with sanitize_key and compared against a literal); the settings page is already behind the manage_woocommerce capability check, so no nonce is required. ?>
			<?php if ( isset( $_GET['kinedio_error'] ) && 'floating_included_ids_required' === sanitize_key( wp_unslash( $_GET['kinedio_error'] ) ) ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Save aborted.', 'kinedio-personal-shopper' ); ?></strong> <?php esc_html_e( 'Enter at least one page/post ID in the included IDs field, or choose a different "Show on pages" option.', 'kinedio-personal-shopper' ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect admin notice flag from $_GET (sanitized with sanitize_key and compared against a literal); the settings page is already behind the manage_woocommerce capability check, so no nonce is required. ?>
			<?php if ( isset( $_GET['kinedio_error'] ) && 'floating_excluded_ids_required' === sanitize_key( wp_unslash( $_GET['kinedio_error'] ) ) ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Save aborted.', 'kinedio-personal-shopper' ); ?></strong> <?php esc_html_e( 'Enter at least one page/post ID in the excluded IDs field, or choose a different "Show on pages" option.', 'kinedio-personal-shopper' ); ?></p></div>
			<?php endif; ?>
			<h2 class="nav-tab-wrapper" style="margin-bottom:16px;">
				<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
					<?php
					$tab_url   = add_query_arg(
						array(
							'page' => 'kinedio-personal-shopper',
							'tab'  => $tab_id,
						),
						admin_url( 'admin.php' )
					);
					$tab_class = $current_tab === $tab_id ? 'nav-tab nav-tab-active' : 'nav-tab';
					?>
					<a href="<?php echo esc_url( $tab_url ); ?>" class="<?php echo esc_attr( $tab_class ); ?>"><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</h2>
			<?php if ( 'documentation' === $current_tab ) : ?>
				<?php Kinedio_Admin_Documentation::render(); ?>
			<?php else : ?>
			<form action="" method="post">
				<?php settings_fields( 'kinedio_settings' ); ?>
				<?php wp_nonce_field( 'kinedio_manual_save_action', 'kinedio_manual_save_nonce' ); ?>
				<input type="hidden" name="kinedio_manual_save" value="1" />
				<table class="form-table" role="presentation">
					<?php if ( 'general' === $current_tab ) : ?>
						<tr>
							<th scope="row"><label for="kinedio_anthropic_api_key"><?php esc_html_e( 'Anthropic API Key', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="password" name="kinedio_anthropic_api_key" id="kinedio_anthropic_api_key" class="regular-text"
									value="<?php echo esc_attr( Kinedio_Secrets::get_anthropic_api_key() ); ?>" autocomplete="off"/>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_model"><?php esc_html_e( 'Performance tier for chat replies', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<?php $current_tier = Kinedio_Model_Tiers::get_selected_tier(); ?>
								<select name="kinedio_model" id="kinedio_model" style="min-width:380px;">
									<?php foreach ( $tiers as $tier_key => $info ) : ?>
										<option value="<?php echo esc_attr( $tier_key ); ?>" <?php selected( $current_tier, $tier_key ); ?>>
											<?php echo esc_html( $info['label'] . ' · ' . $info['model_label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Choose a performance tier. The assistant automatically uses the best Claude model for that tier, so you don\'t need to update this setting when the underlying model changes.', 'kinedio-personal-shopper' ); ?></p>
								<table class="widefat" style="margin-top:12px;max-width:860px;border-collapse:collapse;">
									<thead>
										<tr style="background:#f0f0f1;">
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Tier', 'kinedio-personal-shopper' ); ?></th>
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Model', 'kinedio-personal-shopper' ); ?></th>
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Speed', 'kinedio-personal-shopper' ); ?></th>
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Quality', 'kinedio-personal-shopper' ); ?></th>
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Cost (Anthropic pricing)*', 'kinedio-personal-shopper' ); ?></th>
											<th style="padding:8px 10px;text-align:left;"><?php esc_html_e( 'Best for', 'kinedio-personal-shopper' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $tiers as $tier_key => $info ) : ?>
											<?php $is_current = $current_tier === $tier_key; ?>
											<tr style="border-top:1px solid #ddd;<?php echo esc_attr( $is_current ? 'background:#eaf4fb;font-weight:600;' : '' ); ?>">
												<td style="padding:8px 10px;">
													<?php echo esc_html( $info['label'] ); ?>
													<?php
													if ( $is_current ) :
														?>
														<span style="color:#007cba;margin-left:4px;">&#10003; <?php esc_html_e( 'active', 'kinedio-personal-shopper' ); ?></span><?php endif; ?>
												</td>
												<td style="padding:8px 10px;">
													<?php echo esc_html( $info['model_label'] ); ?><br />
													<code style="font-size:11px;color:#666;"><?php echo esc_html( $info['model_id'] ); ?></code>
												</td>
												<td style="padding:8px 10px;"><?php echo esc_html( $info['speed'] ); ?></td>
												<td style="padding:8px 10px;"><?php echo esc_html( $info['quality'] ); ?></td>
												<td style="padding:8px 10px;"><code><?php echo esc_html( $info['cost'] ); ?></code></td>
												<td style="padding:8px 10px;font-size:12px;color:#555;"><?php echo esc_html( $info['best'] ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<p class="description" style="margin-top:8px;max-width:860px;">
									<?php esc_html_e( '* Costs exclude promotional offers and are current as of this plugin release.', 'kinedio-personal-shopper' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_response_language"><?php esc_html_e( 'AI reply language', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<select name="kinedio_response_language" id="kinedio_response_language">
									<option value="user" <?php selected( get_option( 'kinedio_response_language', 'user' ), 'user' ); ?>><?php esc_html_e( 'User language', 'kinedio-personal-shopper' ); ?></option>
									<option value="site" <?php selected( get_option( 'kinedio_response_language', 'user' ), 'site' ); ?>><?php esc_html_e( 'Site language', 'kinedio-personal-shopper' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'User language — the assistant adapts replies to match the customer\'s message language. Site language — the assistant always replies in the store\'s default language, regardless of how the customer writes.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row" colspan="2" style="padding-top:1.5rem;">
								<h3 style="margin:0;"><?php echo esc_html( Kinedio_Persona_Config::section_title() ); ?></h3>
								<p class="description" style="margin-top:0.35rem;"><?php echo esc_html( Kinedio_Persona_Config::section_intro() ); ?></p>
							</th>
						</tr>
						<?php $this->render_persona_settings_rows(); ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Data on uninstall', 'kinedio-personal-shopper' ); ?></th>
							<td>
								<input type="hidden" name="kinedio_uninstall_remove_all_data" value="0" />
								<label>
									<input type="checkbox" name="kinedio_uninstall_remove_all_data" value="1" <?php checked( (bool) get_option( 'kinedio_uninstall_remove_all_data', false ) ); ?> />
									<?php esc_html_e( 'Delete settings on uninstall', 'kinedio-personal-shopper' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'On uninstall, the API key and caches are always removed. With this option enabled plugin settings are also deleted (assistant voice, search and catalog, chat appearance, etc.). With the option disabled your configuration is kept for a future reinstall.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
					<?php elseif ( 'search' === $current_tab ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Catalog-only mode', 'kinedio-personal-shopper' ); ?></th>
							<td>
								<input type="hidden" name="kinedio_catalog_only_mode" value="0" />
								<label>
									<input type="checkbox" name="kinedio_catalog_only_mode" value="1" <?php checked( (bool) get_option( 'kinedio_catalog_only_mode', false ) ); ?> />
									<?php esc_html_e( 'Enable catalog-only mode', 'kinedio-personal-shopper' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'If your store runs as catalog-only (no online sales), enable this to prevent the AI from suggesting purchases.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_support_contact_page_id"><?php esc_html_e( 'Contact page for assistance', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<?php
								wp_dropdown_pages(
									array(
										'name'             => 'kinedio_support_contact_page_id',
										'id'               => 'kinedio_support_contact_page_id',
										'selected'         => (int) get_option( 'kinedio_support_contact_page_id', 0 ),
										'show_option_none' => esc_html__( '— Not selected —', 'kinedio-personal-shopper' ),
										'option_none_value' => '0',
										'post_status'      => array( 'publish' ),
									)
								);
								?>
								<p class="description"><?php esc_html_e( 'Optional. Pick the page customers should use to contact the store. When set, the assistant can include this link in support replies.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_support_faq_page_id"><?php esc_html_e( 'FAQ page', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<?php
								wp_dropdown_pages(
									array(
										'name'             => 'kinedio_support_faq_page_id',
										'id'               => 'kinedio_support_faq_page_id',
										'selected'         => (int) get_option( 'kinedio_support_faq_page_id', 0 ),
										'show_option_none' => esc_html__( '— Not selected —', 'kinedio-personal-shopper' ),
										'option_none_value' => '0',
										'post_status'      => array( 'publish' ),
									)
								);
								?>
								<p class="description"><?php esc_html_e( 'Optional. Pick your FAQ page. The assistant mentions FAQs only when this page is selected.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_max_iterations"><?php esc_html_e( 'Internal steps limit', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="number" name="kinedio_max_iterations" id="kinedio_max_iterations" min="1" max="12" step="1"
									value="<?php echo esc_attr( (string) get_option( 'kinedio_max_iterations', 8 ) ); ?>"/>
								<p class="description"><?php esc_html_e( 'Sets how many internal steps the assistant can take before replying to a message. Each step may search the catalog, look up a product, or prepare the reply. Higher values handle more complex requests; lower values reduce wait time and cost.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_search_catalog_limit"><?php esc_html_e( 'Products per catalog search', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="number" name="kinedio_search_catalog_limit" id="kinedio_search_catalog_limit" min="1" max="12" step="1"
									value="<?php echo esc_attr( (string) get_option( 'kinedio_search_catalog_limit', 3 ) ); ?>"/>
								<p class="description"><?php esc_html_e( 'Sets how many products the assistant retrieves each time it searches the catalog. If more matches exist, it can show others when the customer asks. Higher values surface more products at once but make replies slower and more expensive; lower values keep responses faster and cheaper.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_storefront_cards_max"><?php esc_html_e( 'Product cards in chat (maximum)', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="number" name="kinedio_storefront_cards_max" id="kinedio_storefront_cards_max" min="1" max="6" step="1"
									value="<?php echo esc_attr( (string) get_option( 'kinedio_storefront_cards_max', 3 ) ); ?>"/>
								<p class="description"><?php esc_html_e( 'Maximum number of horizontal cards in the chat (default 3, max 6). Cannot exceed "Products per catalog search".', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Number of results in replies', 'kinedio-personal-shopper' ); ?></th>
							<td>
								<input type="hidden" name="kinedio_mention_result_counts" value="0" />
								<label>
									<input type="checkbox" name="kinedio_mention_result_counts" value="1" <?php checked( (bool) get_option( 'kinedio_mention_result_counts', true ) ); ?> />
									<?php esc_html_e( 'Let the assistant mention how many products it found (e.g. "I found 47 products").', 'kinedio-personal-shopper' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'When disabled, the assistant will offer to show more results without ever quoting numerical totals, page sizes, or "N products" phrases. Recommended for boutique stores or small catalogs. The assistant still tracks the totals internally to paginate correctly.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Progress messages while waiting', 'kinedio-personal-shopper' ); ?></th>
							<td>
								<input type="hidden" name="kinedio_show_turn_progress" value="0" />
								<label>
									<input type="checkbox" name="kinedio_show_turn_progress" value="1" <?php checked( (bool) get_option( 'kinedio_show_turn_progress', true ) ); ?> />
									<?php esc_html_e( 'Show the user progress messages while the AI performs operations such as product search or checking the cart. When disabled, shoppers only see the standard loading animation (three animated dots) instead of descriptive status messages.', 'kinedio-personal-shopper' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Does not change response time; it only makes the wait feel shorter. Product counts in the progress text follow the "Number of results in replies" setting above.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<?php $this->render_catalog_visibility_settings_rows(); ?>
						<tr>
							<th scope="row"><label for="kinedio_rate_limit_max"><?php esc_html_e( 'Maximum number of requests', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="number" name="kinedio_rate_limit_max" id="kinedio_rate_limit_max" min="1" max="500" step="1"
									value="<?php echo esc_attr( (string) get_option( 'kinedio_rate_limit_max', 20 ) ); ?>"/>
								<p class="description"><?php esc_html_e( 'How many chat requests each visitor can send within the time interval set below (1–500, default 20). For logged-in users the limit applies per account; for guests it applies per IP address.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kinedio_rate_limit_window"><?php esc_html_e( 'Time interval (seconds)', 'kinedio-personal-shopper' ); ?></label></th>
							<td>
								<input type="number" name="kinedio_rate_limit_window" id="kinedio_rate_limit_window" min="1" max="3600" step="1"
									value="<?php echo esc_attr( (string) get_option( 'kinedio_rate_limit_window', 60 ) ); ?>"/>
								<p class="description"><?php esc_html_e( 'How many seconds the request limit above is counted over (1–3600, default 60). Example: 20 requests every 60 seconds.', 'kinedio-personal-shopper' ); ?></p>
							</td>
						</tr>
					<?php elseif ( 'appearance' === $current_tab ) : ?>
						<?php $this->render_appearance_fields(); ?>
					<?php elseif ( 'usage' === $current_tab ) : ?>
						<?php $this->render_usage_tab(); ?>
					<?php elseif ( 'diagnostics' === $current_tab ) : ?>
						<?php $this->render_diagnostics_settings_rows(); ?>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>
				<?php
				if ( 'diagnostics' === $current_tab ) {
					$this->render_diagnostics_report();
				}
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Appearance tab fields (same set as the legacy plugin; option-only persistence).
	 *
	 * @return void
	 */
	/**
	 * AI Configuration tab (slug general): assistant voice select + option list with descriptions.
	 *
	 * @return void
	 */
	private function render_persona_settings_rows() {
		if ( ! class_exists( 'Kinedio_Persona_Config' ) ) {
			return;
		}
		$defs    = Kinedio_Persona_Config::defaults();
		$configs = array(
			array( Kinedio_Persona_Config::OPTION_REGISTER, 'register' ),
			array( Kinedio_Persona_Config::OPTION_LENGTH, 'length' ),
			array( Kinedio_Persona_Config::OPTION_ADVICE, 'advice' ),
			array( Kinedio_Persona_Config::OPTION_EMOJI, 'emoji' ),
		);
		foreach ( $configs as $pair ) {
			list( $key, $which ) = $pair;
			$specs               = Kinedio_Persona_Config::choice_specs( $which );
			$cur                 = Kinedio_Persona_Config::sanitize( $which, get_option( $key, $defs[ $which ] ) );
			$label               = Kinedio_Persona_Config::field_label( $key );
			echo '<tr>';
			echo '<th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
			echo '<td>';
			echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '">';
			foreach ( Kinedio_Persona_Config::allowed_values( $which ) as $val ) {
				$spec = isset( $specs[ $val ] ) ? $specs[ $val ] : array(
					'label'       => $val,
					'description' => '',
				);
				echo '<option value="' . esc_attr( $val ) . '"' . selected( $cur, $val, false ) . '>' . esc_html( $spec['label'] ) . '</option>';
			}
			echo '</select>';
			echo '<ul style="margin:10px 0 0 1.2em;max-width:720px;line-height:1.45;">';
			foreach ( Kinedio_Persona_Config::allowed_values( $which ) as $val ) {
				$spec = isset( $specs[ $val ] ) ? $specs[ $val ] : array(
					'label'       => $val,
					'description' => '',
				);
				echo '<li style="margin-bottom:6px;"><strong>' . esc_html( $spec['label'] ) . '</strong> <span style="color:#50575e;"> — ' . esc_html( $spec['description'] ) . '</span></li>';
			}
			echo '</ul></td></tr>';
		}
	}

	/**
	 * Render appearance color fields on the admin settings screen.
	 *
	 * @return void
	 */
	private function render_appearance_fields() {
		$rows = array(
			array( 'kinedio_color_primary', __( 'Primary color', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Main chat color used for product card titles and store exploration chips.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_link', __( 'Link color', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Links and list markers inside chat messages.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_success', __( 'Success color', 'kinedio-personal-shopper' ), '#1f7a33', __( '"Added to cart" button and success messages.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_inline_title', __( 'Title color', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Color of the inline chat title.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_header', __( 'Header background', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Background color of the header in inline chat fullscreen mode and floating chat.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_header_text', __( 'Header title color', 'kinedio-personal-shopper' ), '#ffffff', __( 'Color of the title in the header of inline chat fullscreen mode and floating chat.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_user_bubble', __( 'User message bubble background', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Background color of messages sent by the shopper.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_user_bubble_text', __( 'User message bubble text color', 'kinedio-personal-shopper' ), '#ffffff', __( 'Text color of messages sent by the shopper.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_button', __( 'Buttons background', 'kinedio-personal-shopper' ), '#4f5bd5', __( 'Background color of send buttons and product links.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_button_text', __( 'Buttons text color', 'kinedio-personal-shopper' ), '#ffffff', __( 'Text on all buttons.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_button_hover', __( 'Buttons background on hover', 'kinedio-personal-shopper' ), '#3d47b8', __( 'Buttons background on hover. Leave empty to use the same color as the buttons background.', 'kinedio-personal-shopper' ) ),
			array( 'kinedio_color_button_hover_text', __( 'Buttons text color on hover', 'kinedio-personal-shopper' ), '#ffffff', __( 'Buttons text color on hover. Leave empty to use the same color as the buttons text.', 'kinedio-personal-shopper' ) ),
		);
		foreach ( $rows as $r ) {
			$name    = $r[0];
			$label   = $r[1];
			$default = $r[2];
			$desc    = $r[3];
			$value   = (string) get_option( $name, '' );
			echo '<tr>';
			echo '<th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th>';
			echo '<td><input type="text" name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '" class="kinedio-color-picker" data-default-color="' . esc_attr( $default ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '"/>';
			echo '<p class="description">' . esc_html( $desc );
			if ( ! in_array( $name, array( 'kinedio_color_button_hover', 'kinedio_color_button_hover_text' ), true ) ) {
				echo ' ' . esc_html__( 'Default:', 'kinedio-personal-shopper' ) . ' <code>' . esc_html( $default ) . '</code>';
			}
			echo '</p></td>';
			echo '</tr>';

			if ( 'kinedio_color_inline_title' === $name ) {
				$align         = (string) get_option( 'kinedio_inline_title_align', 'left' );
				$align_options = array(
					'left'   => __( 'Left', 'kinedio-personal-shopper' ),
					'center' => __( 'Center', 'kinedio-personal-shopper' ),
					'right'  => __( 'Right', 'kinedio-personal-shopper' ),
				);
				echo '<tr>';
				echo '<th scope="row"><label for="kinedio_inline_title_align">' . esc_html__( 'Title alignment', 'kinedio-personal-shopper' ) . '</label></th>';
				echo '<td><select name="kinedio_inline_title_align" id="kinedio_inline_title_align">';
				foreach ( $align_options as $align_value => $align_label ) {
					echo '<option value="' . esc_attr( $align_value ) . '" ' . selected( $align, $align_value, false ) . '>' . esc_html( $align_label ) . '</option>';
				}
				echo '</select>';
				echo '<p class="description">' . esc_html__( 'Alignment of the inline chat title.', 'kinedio-personal-shopper' ) . '</p></td>';
				echo '</tr>';
			}
		}

		$button_radius = get_option( 'kinedio_button_radius', 24 );
		$window_radius = get_option( 'kinedio_window_radius', 12 );
		$font_size_raw = (string) get_option( 'kinedio_font_size_base', '' );
		$font_size_num = '';
		if ( preg_match( '/^(\d+(?:\.\d+)?)/', $font_size_raw, $font_size_match ) ) {
			$font_size_num = $font_size_match[1];
		}
		echo '<tr><th scope="row"><label for="kinedio_font_size_base">' . esc_html__( 'Chat text size (rem)', 'kinedio-personal-shopper' ) . '</label></th>';
		echo '<td><input type="number" name="kinedio_font_size_base" id="kinedio_font_size_base" min="0.75" max="1.5" step="0.05" value="' . esc_attr( $font_size_num ) . '" placeholder="1" />';
		echo '<p class="description">' . esc_html__( 'How large the text looks in the chat. Buttons and product cards resize together. Leave empty for the default (1). You can choose a value between 0.75 and 1.5.', 'kinedio-personal-shopper' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="kinedio_button_radius">' . esc_html__( 'Buttons border radius (px)', 'kinedio-personal-shopper' ) . '</label></th>';
		echo '<td><input type="number" name="kinedio_button_radius" id="kinedio_button_radius" min="0" step="1" value="' . esc_attr( (string) $button_radius ) . '" /><p class="description">' . esc_html__( 'Corner radius for main chat buttons (default: 24px).', 'kinedio-personal-shopper' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="kinedio_window_radius">' . esc_html__( 'Chat window border radius (px)', 'kinedio-personal-shopper' ) . '</label></th>';
		echo '<td><input type="number" name="kinedio_window_radius" id="kinedio_window_radius" min="0" step="1" value="' . esc_attr( (string) $window_radius ) . '" /><p class="description">' . esc_html__( 'Corner radius for the chat window container (default: 12px).', 'kinedio-personal-shopper' ) . '</p></td></tr>';
	}

	/**
	 * Render the Usage tab: inline shortcode reference, floating chat configuration, chat availability.
	 *
	 * @return void
	 */
	private function render_usage_tab() {
		echo '<tr><td colspan="2" style="padding-top:0;">';
		$this->render_usage_shortcode_section();
		echo '<hr style="margin:28px 0;border:0;border-top:1px solid #dcdcde;"/>';
		$this->render_usage_floating_section();
		echo '<hr style="margin:28px 0;border:0;border-top:1px solid #dcdcde;"/>';
		$this->render_usage_availability_section();
		echo '</td></tr>';
	}

	/**
	 * Usage tab – Chat availability controls.
	 *
	 * @return void
	 */
	private function render_usage_availability_section() {
		$paused         = (bool) get_option( Kinedio_Availability::OPTION_CHAT_PAUSED, false );
		$autohide       = (bool) get_option( Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR, true );
		$paused_message = get_option( Kinedio_Availability::OPTION_PAUSED_MESSAGE, false );
		$message_value  = false === $paused_message ? Kinedio_Availability::default_paused_message() : (string) $paused_message;
		$credit_state   = Kinedio_Availability::get_credit_block_state();
		$credit_blocked = ! empty( $credit_state['blocked'] );

		echo '<h2 style="margin-top:0;">' . esc_html__( 'Chat availability', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:760px;">';
		esc_html_e( 'Control whether visitors see the inline chat and the floating chat. You can pause them manually, or hide them automatically when Anthropic returns a billing or credit error. After an auto-hide, store managers can still use the chat to confirm the API is working again.', 'kinedio-personal-shopper' );
		echo '</p>';

		echo '<table class="form-table" role="presentation" style="max-width:880px;">';

		echo '<tr><th scope="row">' . esc_html__( 'Pause chat manually', 'kinedio-personal-shopper' ) . '</th><td>';
		echo '<input type="hidden" name="' . esc_attr( Kinedio_Availability::OPTION_CHAT_PAUSED ) . '" value="0" />';
		echo '<label><input type="checkbox" name="' . esc_attr( Kinedio_Availability::OPTION_CHAT_PAUSED ) . '" value="1" ' . checked( $paused, true, false ) . '/> ' . esc_html__( 'Hide the chat on the site', 'kinedio-personal-shopper' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Auto-hide on credit errors', 'kinedio-personal-shopper' ) . '</th><td>';
		echo '<input type="hidden" name="' . esc_attr( Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR ) . '" value="0" />';
		echo '<label><input type="checkbox" name="' . esc_attr( Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR ) . '" value="1" ' . checked( $autohide, true, false ) . '/> ' . esc_html__( 'Automatically hide the chat when Anthropic returns a billing or credit error', 'kinedio-personal-shopper' ) . '</label>';
		if ( $credit_blocked ) {
			echo '<p class="description" style="color:#b32d2e;">';
			esc_html_e( 'The chat is currently hidden because a credit or billing error was detected.', 'kinedio-personal-shopper' );
			echo ' ';
			printf(
				/* translators: %s: button label */
				esc_html__( 'Use %s below to run a live API check and re-enable the chat.', 'kinedio-personal-shopper' ),
				'<strong>' . esc_html__( 'Verify and reactivate', 'kinedio-personal-shopper' ) . '</strong>'
			);
			echo '</p>';
		}
		echo '</td></tr>';

		$alert_enabled = (bool) get_option( Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON, false );
		$alert_email   = (string) get_option( Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO, '' );

		echo '<tr><th scope="row">' . esc_html__( 'Email alert on credit errors', 'kinedio-personal-shopper' ) . '</th><td>';
		echo '<input type="hidden" name="' . esc_attr( Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON ) . '" value="0" />';
		echo '<label><input type="checkbox" id="kinedio_credit_alert_email_enabled" name="' . esc_attr( Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON ) . '" value="1" ' . checked( $alert_enabled, true, false ) . '/> ' . esc_html__( 'Send an email when the chat is automatically hidden because Anthropic returned a billing or credit error', 'kinedio-personal-shopper' ) . '</label>';
		echo '<p style="margin-top:8px;"><label for="kinedio_credit_alert_email_to">' . esc_html__( 'Send the alert to', 'kinedio-personal-shopper' ) . '</label><br />';
		echo '<input type="email" id="kinedio_credit_alert_email_to" name="' . esc_attr( Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO ) . '" class="regular-text" value="' . esc_attr( $alert_email ) . '" autocomplete="off" ' . ( $alert_enabled ? 'required' : '' ) . ' /></p>';
		echo '<p class="description">' . esc_html__( 'A valid recipient email is required to enable this alert. The alert is sent once each time the chat switches to hidden, not on every failed request.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="kinedio_paused_message">' . esc_html__( 'Unavailable message', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<textarea id="kinedio_paused_message" name="' . esc_attr( Kinedio_Availability::OPTION_PAUSED_MESSAGE ) . '" class="large-text" rows="3">' . esc_textarea( $message_value ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Shown instead of the inline shortcode when the chat is hidden. Leave empty to hide the shortcode completely without a message.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';
	}

	/**
	 * Usage tab – Shortcode (inline only) section.
	 *
	 * @return void
	 */
	private function render_usage_shortcode_section() {
		echo '<h2 style="margin-top:0;">' . esc_html__( 'Inline chat', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p>';
		printf(
			/* translators: %s: shortcode example */
			esc_html__( 'Embed the inline chat on any page or post using the Gutenberg block "Kinedio Chat" or the shortcode %s.', 'kinedio-personal-shopper' ),
			'<code>[kinedio_chat]</code>'
		);
		echo '</p>';

		echo '<h3 style="margin-top:16px;">' . esc_html__( 'Available shortcode attributes', 'kinedio-personal-shopper' ) . '</h3>';
		echo '<table class="widefat" style="max-width:700px;border-collapse:collapse;">';
		echo '<thead><tr style="background:#f0f0f1;"><th style="padding:8px 10px;text-align:left;">' . esc_html__( 'Attribute', 'kinedio-personal-shopper' ) . '</th><th style="padding:8px 10px;text-align:left;">' . esc_html__( 'Default', 'kinedio-personal-shopper' ) . '</th><th style="padding:8px 10px;text-align:left;">' . esc_html__( 'Description', 'kinedio-personal-shopper' ) . '</th></tr></thead><tbody>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>title</code></td><td style="padding:8px 10px;">—</td><td style="padding:8px 10px;">' . esc_html__( 'Optional inline chat title displayed above the widget. Omit this attribute to hide the heading.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>title_heading</code></td><td style="padding:8px 10px;"><code>3</code></td><td style="padding:8px 10px;">' . esc_html__( 'Heading level for the inline title (1–6). Used only when title is set.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>title_fullscreen</code></td><td style="padding:8px 10px;">' . esc_html__( 'title attribute / Product assistant', 'kinedio-personal-shopper' ) . '</td><td style="padding:8px 10px;">' . esc_html__( 'Title shown in the header bar when the inline chat is expanded to fullscreen. Falls back to the title attribute, then to the default value.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>button_text</code></td><td style="padding:8px 10px;"><code>' . esc_html__( 'Send', 'kinedio-personal-shopper' ) . '</code></td><td style="padding:8px 10px;">' . esc_html__( 'Submit button label.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>welcome_message</code></td><td style="padding:8px 10px;">—</td><td style="padding:8px 10px;">' . esc_html__( 'Optional initial message shown by the assistant.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>placeholder</code></td><td style="padding:8px 10px;"><code>' . esc_html__( 'Write a message…', 'kinedio-personal-shopper' ) . '</code></td><td style="padding:8px 10px;">' . esc_html__( 'Input placeholder text.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '</tbody></table>';

		echo '<h3 style="margin-top:16px;">' . esc_html__( 'Examples', 'kinedio-personal-shopper' ) . '</h3>';
		echo '<table class="widefat" style="max-width:700px;border-collapse:collapse;">';
		echo '<thead><tr style="background:#f0f0f1;"><th style="padding:8px 10px;text-align:left;">' . esc_html__( 'Shortcode', 'kinedio-personal-shopper' ) . '</th><th style="padding:8px 10px;text-align:left;">' . esc_html__( 'Result', 'kinedio-personal-shopper' ) . '</th></tr></thead><tbody>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Inline chat without a visible title.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat button_text="Search"]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Inline chat with a custom submit button.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat welcome_message="Hi! How can I help?"]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Chat with a custom initial message.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat placeholder="Type your request here"]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Chat with a custom input placeholder.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat title="Ask our assistant"]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Chat with a custom title rendered as a level-3 heading.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '<tr style="border-top:1px solid #ddd;"><td style="padding:8px 10px;"><code>[kinedio_chat title_fullscreen="Personal shopper"]</code></td><td style="padding:8px 10px;">' . esc_html__( 'Chat with a custom header title shown in fullscreen mode.', 'kinedio-personal-shopper' ) . '</td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * Usage tab – Global floating chat configuration form.
	 *
	 * @return void
	 */
	private function render_usage_floating_section() {
		if ( ! class_exists( 'Kinedio_Floating_Config' ) ) {
			return;
		}
		$cfg = Kinedio_Floating_Config::get_all();

		echo '<h2 style="margin-top:0;">' . esc_html__( 'Floating chat', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:760px;">';
		esc_html_e( 'When enabled, a launcher button appears in the bottom-right corner of the website and opens a floating chat panel. No shortcode required: settings below control where it is shown and what it says.', 'kinedio-personal-shopper' );
		echo '</p>';

		echo '<table class="form-table" role="presentation" style="max-width:880px;">';

		echo '<tr><th scope="row">' . esc_html__( 'Enable floating chat', 'kinedio-personal-shopper' ) . '</th><td>';
		echo '<input type="hidden" name="' . esc_attr( Kinedio_Floating_Config::OPTION_ENABLED ) . '" value="0" />';
		echo '<label><input type="checkbox" name="' . esc_attr( Kinedio_Floating_Config::OPTION_ENABLED ) . '" value="1" ' . checked( (bool) $cfg['enabled'], true, false ) . '/> ' . esc_html__( 'Show the floating chat on the website', 'kinedio-personal-shopper' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_TITLE ) . '">' . esc_html__( 'Header title', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( Kinedio_Floating_Config::OPTION_TITLE ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_TITLE ) . '" class="regular-text" value="' . esc_attr( $cfg['title'] ) . '" placeholder="' . esc_attr__( 'Product assistant', 'kinedio-personal-shopper' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Title shown in the chat panel header. Leave empty to use the default.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE ) . '">' . esc_html__( 'Welcome message', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<textarea id="' . esc_attr( Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE ) . '" rows="3" class="large-text" placeholder="' . esc_attr__( 'Hi! How can I help?', 'kinedio-personal-shopper' ) . '">' . esc_textarea( $cfg['welcome_message'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'First message shown by the assistant when the chat opens. Leave empty to show no message.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_BUTTON_TEXT ) . '">' . esc_html__( 'Submit button text', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( Kinedio_Floating_Config::OPTION_BUTTON_TEXT ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_BUTTON_TEXT ) . '" class="regular-text" value="' . esc_attr( $cfg['button_text'] ) . '" placeholder="' . esc_attr__( 'Send', 'kinedio-personal-shopper' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Label for the message submit button. Leave empty to use the default.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_PLACEHOLDER ) . '">' . esc_html__( 'Input placeholder', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( Kinedio_Floating_Config::OPTION_PLACEHOLDER ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_PLACEHOLDER ) . '" class="regular-text" value="' . esc_attr( $cfg['placeholder'] ) . '" placeholder="' . esc_attr__( 'Write a message…', 'kinedio-personal-shopper' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Placeholder text shown inside the input field. Leave empty to use the default.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Show on pages', 'kinedio-personal-shopper' ) . '</th><td>';
		$pages_specs = array(
			'everywhere'   => __( 'Everywhere on the website', 'kinedio-personal-shopper' ),
			'shop_only'    => __( 'WooCommerce only (shop, categories, tags, single product)', 'kinedio-personal-shopper' ),
			'product_only' => __( 'Single product pages only', 'kinedio-personal-shopper' ),
			'include_ids'  => __( 'Only on the pages/posts listed below', 'kinedio-personal-shopper' ),
			'exclude_ids'  => __( 'Everywhere except the page/post IDs listed below', 'kinedio-personal-shopper' ),
		);
		foreach ( $pages_specs as $val => $label ) {
			echo '<label style="display:block;margin:4px 0;"><input type="radio" name="' . esc_attr( Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES ) . '" value="' . esc_attr( $val ) . '" ' . checked( $cfg['visibility_pages'], $val, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_INCLUDED_IDS ) . '">' . esc_html__( 'Included page/post IDs', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( Kinedio_Floating_Config::OPTION_INCLUDED_IDS ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_INCLUDED_IDS ) . '" class="regular-text" value="' . esc_attr( $cfg['included_ids'] ) . '" placeholder="12, 45, 89" />';
		echo '<p class="description">' . esc_html__( 'Comma-separated list of page/post IDs to show the floating chat on. Only used when "Only on the pages/posts listed below" is selected above.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( Kinedio_Floating_Config::OPTION_EXCLUDED_IDS ) . '">' . esc_html__( 'Excluded page/post IDs', 'kinedio-personal-shopper' ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( Kinedio_Floating_Config::OPTION_EXCLUDED_IDS ) . '" name="' . esc_attr( Kinedio_Floating_Config::OPTION_EXCLUDED_IDS ) . '" class="regular-text" value="' . esc_attr( $cfg['excluded_ids'] ) . '" placeholder="12, 45, 89" />';
		echo '<p class="description">' . esc_html__( 'Comma-separated list of page/post IDs to hide the floating chat on. Only used when "Everywhere except…" is selected above.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Devices', 'kinedio-personal-shopper' ) . '</th><td>';
		$device_specs = array(
			'all'     => __( 'All devices', 'kinedio-personal-shopper' ),
			'desktop' => __( 'Desktop only', 'kinedio-personal-shopper' ),
			'mobile'  => __( 'Mobile only', 'kinedio-personal-shopper' ),
		);
		foreach ( $device_specs as $val => $label ) {
			echo '<label style="display:inline-block;margin-right:16px;"><input type="radio" name="' . esc_attr( Kinedio_Floating_Config::OPTION_DEVICE ) . '" value="' . esc_attr( $val ) . '" ' . checked( $cfg['device'], $val, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Visitors', 'kinedio-personal-shopper' ) . '</th><td>';
		$users_specs = array(
			'all'       => __( 'Everyone', 'kinedio-personal-shopper' ),
			'logged_in' => __( 'Logged-in users only', 'kinedio-personal-shopper' ),
			'guests'    => __( 'Guests only', 'kinedio-personal-shopper' ),
		);
		foreach ( $users_specs as $val => $label ) {
			echo '<label style="display:inline-block;margin-right:16px;"><input type="radio" name="' . esc_attr( Kinedio_Floating_Config::OPTION_USERS ) . '" value="' . esc_attr( $val ) . '" ' . checked( $cfg['users'], $val, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Cart and checkout', 'kinedio-personal-shopper' ) . '</th><td>';
		echo '<input type="hidden" name="' . esc_attr( Kinedio_Floating_Config::OPTION_HIDE_CHECKOUT ) . '" value="0" />';
		echo '<label><input type="checkbox" name="' . esc_attr( Kinedio_Floating_Config::OPTION_HIDE_CHECKOUT ) . '" value="1" ' . checked( (bool) $cfg['hide_on_checkout'], true, false ) . ' /> ' . esc_html__( 'Hide the floating chat on the cart and checkout pages', 'kinedio-personal-shopper' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Recommended on: keeps the purchase flow distraction-free.', 'kinedio-personal-shopper' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';
	}

	/**
	 * Diagnostics tab — savable settings rows (rendered inside the main settings form).
	 *
	 * @return void
	 */
	private function render_diagnostics_settings_rows() {
		$enabled   = (bool) get_option( Kinedio_Diagnostics_Store::OPTION_ENABLED, false );
		$retention = (int) get_option( Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS, Kinedio_Diagnostics_Store::DEFAULT_RETENTION_DAYS );
		$max_rows  = (int) get_option( Kinedio_Diagnostics_Store::OPTION_MAX_ROWS, Kinedio_Diagnostics_Store::DEFAULT_MAX_ROWS );
		?>
		<tr>
			<th scope="row" colspan="2" style="padding-bottom:0;">
				<p class="description" style="max-width:820px;margin:0;padding:10px 12px;background:#f0f6fc;border-left:4px solid #72aee6;">
					<?php esc_html_e( 'This section collects anonymous statistics on how the chat works (timing, errors, estimated AI cost). It never saves what customers write. Enable it if you want to understand whether the chat responds well and how much it costs you.', 'kinedio-personal-shopper' ); ?>
				</p>
			</th>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable diagnostics', 'kinedio-personal-shopper' ); ?></th>
			<td>
				<input type="hidden" name="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_ENABLED ); ?>" value="0" />
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_ENABLED ); ?>" value="1" <?php checked( $enabled ); ?> />
					<?php esc_html_e( 'Save an anonymous summary card for each conversation without including chat messages', 'kinedio-personal-shopper' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'When off, no new rows are written. Existing rows remain until they expire or you clear them. This is independent from the "File log" option.', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS ); ?>"><?php esc_html_e( 'Retention period in days', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" id="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS ); ?>" name="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS ); ?>" min="1" max="365" step="1" value="<?php echo esc_attr( (string) $retention ); ?>" />
				<p class="description"><?php esc_html_e( 'A daily background task deletes rows older than this many days (1–365, default 30). Lower values limit how many days of history you can review below.', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_MAX_ROWS ); ?>"><?php esc_html_e( 'Maximum saved conversations', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" id="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_MAX_ROWS ); ?>" name="<?php echo esc_attr( Kinedio_Diagnostics_Store::OPTION_MAX_ROWS ); ?>" min="1000" max="1000000" step="1000" value="<?php echo esc_attr( (string) $max_rows ); ?>" />
				<p class="description"><?php esc_html_e( 'If the table exceeds this value, the oldest conversations are removed first, even before the retention period expires. This guarantees the table cannot grow without bound. Accepted values are 1,000–1,000,000 (default 50,000).', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'File log', 'kinedio-personal-shopper' ); ?></th>
			<td>
				<input type="hidden" name="kinedio_turn_logging" value="0" />
				<label>
					<input type="checkbox" name="kinedio_turn_logging" value="1" <?php checked( (bool) get_option( 'kinedio_turn_logging', false ) ); ?> />
					<?php esc_html_e( 'Log each conversation anonymously without including chat messages in the WooCommerce log (WooCommerce → Status → Logs) and, when enabled in the WordPress configuration file, also in wp-content/debug.log.', 'kinedio-personal-shopper' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Detailed technical log for debugging (tool calls, timings, errors), separate from the diagnostics table above. The shopper message is never written here either. In WooCommerce logs, look for the entry \'kinedio-personal-shopper\'.', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Diagnostics tab — read-only report (storage summary, aggregates, breakdowns, recent turns, clear action).
	 *
	 * @return void
	 */
	private function render_diagnostics_report() {
		$enabled = (bool) get_option( Kinedio_Diagnostics_Store::OPTION_ENABLED, false );
		$window  = 30;
		$agg     = Kinedio_Diagnostics_Store::get_aggregates( $window );
		$total   = Kinedio_Diagnostics_Store::count_rows();
		$oldest  = Kinedio_Diagnostics_Store::oldest_row_date();

		echo '<hr style="margin:24px 0;border:0;border-top:1px solid #dcdcde;" />';

		echo '<h2 style="margin:0 0 4px;">';
		/* translators: %d: number of days in the diagnostics window. */
		printf( esc_html__( 'Activity (last %d days)', 'kinedio-personal-shopper' ), (int) $window );
		echo '</h2>';

		$turns      = (int) $agg['turns'];
		$errors     = (int) $agg['errors'];
		$finalized  = (int) $agg['finalized'];
		$err_rate   = $turns > 0 ? ( $errors / $turns ) * 100 : 0.0;
		$final_rate = $turns > 0 ? ( $finalized / $turns ) * 100 : 0.0;

		$activity_rows = array(
			array(
				__( 'Turns', 'kinedio-personal-shopper' ),
				number_format_i18n( $turns ),
				__( 'How many chat turns are saved in the database. One turn = one shopper message and the assistant\'s full response.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Errors', 'kinedio-personal-shopper' ),
				number_format_i18n( $errors ) . ' (' . number_format_i18n( $err_rate, 1 ) . '%)',
				__( 'Turns that ended with an error (e.g. API failure, invalid request). A high rate points to configuration or connectivity problems.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Completed replies', 'kinedio-personal-shopper' ),
				number_format_i18n( $finalized ) . ' (' . number_format_i18n( $final_rate, 1 ) . '%)',
				__( 'The assistant concluded the reply correctly. A low rate may mean the assistant is hitting the internal steps limit set in the "Search & Catalog" tab or timing out before finishing.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Average steps', 'kinedio-personal-shopper' ),
				number_format_i18n( (float) $agg['avg_iterations'], 2 ),
				__( 'On average, how many times the assistant thinks and consults the catalog or cart before replying.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Average response time', 'kinedio-personal-shopper' ),
				$this->format_ms( (float) $agg['avg_duration_ms'] ),
				__( 'Average server-side processing time per turn (not including the shopper\'s network). Useful to spot slow-downs.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Average AI response wait time', 'kinedio-personal-shopper' ),
				$this->format_ms( (float) ( $agg['avg_api_total_ms'] ?? 0 ) ),
				__( 'Average time per turn spent waiting for the Anthropic API (all model calls summed). If the response time is very high, switching to a faster model or reducing the internal steps limit can reduce the wait but may affect reply quality.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Average time to search products and manage the cart', 'kinedio-personal-shopper' ),
				$this->format_ms( (float) ( $agg['avg_tools_total_ms'] ?? 0 ) ),
				__( 'Average time per turn spent executing tools (catalog search, cart operations, etc.). If the value is high, the issue is the store database, which needs to be optimized.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Slowest response', 'kinedio-personal-shopper' ),
				$this->format_ms( (float) $agg['max_duration_ms'] ),
				__( 'Longest processing time recorded for a single turn.', 'kinedio-personal-shopper' ),
			),
		);
		$this->render_diagnostics_metric_table(
			array( __( 'Metric', 'kinedio-personal-shopper' ), __( 'Value', 'kinedio-personal-shopper' ), __( 'What it means', 'kinedio-personal-shopper' ) ),
			$activity_rows
		);

		echo '<h2 style="margin:24px 0 4px;">' . esc_html__( 'Summary of stored data', 'kinedio-personal-shopper' ) . '</h2>';
		if ( ! $enabled ) {
			echo '<p class="description" style="max-width:820px;">' . esc_html__( 'Recording is currently off: the figures below reflect only previously stored turns and will not update until you enable diagnostics above.', 'kinedio-personal-shopper' ) . '</p>';
		}

		$storage_rows = array(
			array(
				__( 'Stored turns', 'kinedio-personal-shopper' ),
				number_format_i18n( $total ),
				__( 'Number of turns saved in the plugin database.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Oldest conversation', 'kinedio-personal-shopper' ),
				$oldest ? esc_html( $this->format_admin_datetime( $oldest ) ) : esc_html__( 'No data yet', 'kinedio-personal-shopper' ),
				__( 'Date of the oldest saved conversation.', 'kinedio-personal-shopper' ),
			),
		);
		$this->render_diagnostics_metric_table(
			array( __( 'Item', 'kinedio-personal-shopper' ), __( 'Value', 'kinedio-personal-shopper' ), __( 'What it means', 'kinedio-personal-shopper' ) ),
			$storage_rows
		);

		echo '<h2 style="margin:24px 0 4px;">' . esc_html__( 'Token usage & estimated cost', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:820px;">';
		/* translators: %d: number of days in the diagnostics window. */
		printf( esc_html__( 'Tokens are the "pieces of text" Anthropic uses to calculate the cost of each chat reply: the more text processed, the more tokens used. Below you can see how many the chat used in the last %d days and an estimated cost — not your Anthropic invoice, but a useful guide to whether usage is sustainable.', 'kinedio-personal-shopper' ), (int) $window );
		echo '</p>';

		$total_cost      = 0.0;
		$cost_is_partial = false;
		foreach ( (array) $agg['by_model'] as $m ) {
			$c = Kinedio_Diagnostics_Store::estimate_cost(
				isset( $m['model'] ) ? (string) $m['model'] : '',
				(int) $m['input_tokens'],
				(int) $m['output_tokens'],
				(int) $m['cache_read_tokens'],
				(int) $m['cache_creation_tokens']
			);
			if ( null === $c ) {
				$cost_is_partial = true;
				continue;
			}
			$total_cost += $c;
		}

		$token_rows = array(
			array(
				__( 'Input tokens', 'kinedio-personal-shopper' ),
				number_format_i18n( (int) $agg['input_tokens'] ),
				__( 'Text sent to the AI (instructions, conversation, search results). This is usually the biggest driver of cost.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Output tokens', 'kinedio-personal-shopper' ),
				number_format_i18n( (int) $agg['output_tokens'] ),
				__( 'Text generated by the AI (its replies). Costs more than input tokens.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Cache read tokens', 'kinedio-personal-shopper' ),
				number_format_i18n( (int) $agg['cache_read_tokens'] ),
				__( 'Text reused from an automatic Anthropic optimization: much cheaper. A high number is positive.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Cache write tokens', 'kinedio-personal-shopper' ),
				number_format_i18n( (int) $agg['cache_creation_tokens'] ),
				__( 'Text stored for future reuse: costs a bit more initially, but reduces the cost of later turns.', 'kinedio-personal-shopper' ),
			),
			array(
				__( 'Estimated cost', 'kinedio-personal-shopper' ),
				( $cost_is_partial ? '≈ ' : '' ) . '$' . number_format_i18n( $total_cost, 2 ),
				__( 'Approximate spend for the period. If the ≈ symbol appears, some turns used a model without known pricing and the figure is partial.', 'kinedio-personal-shopper' ),
			),
		);
		$this->render_diagnostics_metric_table(
			array( __( 'Metric', 'kinedio-personal-shopper' ), __( 'Value', 'kinedio-personal-shopper' ), __( 'What it means', 'kinedio-personal-shopper' ) ),
			$token_rows
		);

		$this->render_diagnostics_terminated_breakdown( (array) $agg['by_terminated'] );
		$this->render_diagnostics_recent_table();
		$this->render_diagnostics_clear_form( $total );
	}

	/**
	 * Render a 3-column metric table (label / value / description).
	 *
	 * @param array<int,string>            $headers 3 column headers.
	 * @param array<int,array<int,string>> $rows    Rows of [label, value, description]; value/label are pre-escaped where needed.
	 * @return void
	 */
	private function render_diagnostics_metric_table( array $headers, array $rows ) {
		echo '<table class="widefat striped" style="max-width:980px;margin-top:8px;">';
		echo '<thead><tr>';
		echo '<th style="width:220px;">' . esc_html( $headers[0] ) . '</th>';
		echo '<th style="width:180px;">' . esc_html( $headers[1] ) . '</th>';
		echo '<th>' . esc_html( $headers[2] ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr>';
			echo '<td><strong>' . esc_html( $r[0] ) . '</strong></td>';
			echo '<td>' . esc_html( $r[1] ) . '</td>';
			echo '<td style="color:#50575e;">' . esc_html( $r[2] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Breakdown of how turns ended (terminated_by), with plain-language descriptions.
	 *
	 * @param array<int,array<string,mixed>> $by_terminated Rows from get_aggregates().
	 * @return void
	 */
	private function render_diagnostics_terminated_breakdown( array $by_terminated ) {
		echo '<h2 style="margin:24px 0 4px;">' . esc_html__( 'How turns ended', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:820px;">' . esc_html__( 'Why each turn stopped. Most turns should end with a completed reply; many time limits or step-limit hits mean the assistant struggled to finish.', 'kinedio-personal-shopper' ) . '</p>';

		if ( empty( $by_terminated ) ) {
			echo '<p>' . esc_html__( 'No data yet.', 'kinedio-personal-shopper' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped" style="max-width:980px;margin-top:8px;">';
		echo '<thead><tr>';
		echo '<th style="width:200px;">' . esc_html__( 'Reason', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th style="width:160px;">' . esc_html__( 'Technical code', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th style="width:80px;">' . esc_html__( 'Turns', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'What it means', 'kinedio-personal-shopper' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $by_terminated as $row ) {
			$key  = isset( $row['terminated_by'] ) ? (string) $row['terminated_by'] : '';
			$code = '' !== $key ? $key : __( 'n/a', 'kinedio-personal-shopper' );
			echo '<tr>';
			echo '<td><strong>' . esc_html( $this->label_terminated_by( $key ) ) . '</strong></td>';
			echo '<td><code style="font-size:12px;color:#50575e;">' . esc_html( $code ) . '</code></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $row['turns'] ) ) . '</td>';
			echo '<td style="color:#50575e;">' . esc_html( $this->describe_terminated_by( $key ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Plain-language label for a terminated_by value.
	 *
	 * @param string $key Raw terminated_by.
	 * @return string
	 */
	private function label_terminated_by( $key ) {
		switch ( $key ) {
			case 'finalize_shop_reply':
				return __( 'Completed reply', 'kinedio-personal-shopper' );
			case 'max_iterations':
				return __( 'Too many steps', 'kinedio-personal-shopper' );
			case 'wall_clock':
				return __( 'Time limit reached', 'kinedio-personal-shopper' );
			case 'final_text':
				return __( 'Plain text reply', 'kinedio-personal-shopper' );
			case '':
				return __( 'Not recorded', 'kinedio-personal-shopper' );
			default:
				return __( 'Other', 'kinedio-personal-shopper' );
		}
	}

	/**
	 * Human description for a terminated_by value.
	 *
	 * @param string $key Raw terminated_by.
	 * @return string
	 */
	private function describe_terminated_by( $key ) {
		switch ( $key ) {
			case 'finalize_shop_reply':
				return __( 'The assistant finished and delivered its answer correctly. This is the expected outcome.', 'kinedio-personal-shopper' );
			case 'max_iterations':
				return __( 'The assistant used all allowed internal steps before finishing. Try raising the limit in the "Search & Catalog" tab or simplifying requests.', 'kinedio-personal-shopper' );
			case 'wall_clock':
				return __( 'The turn was stopped because it took too long. Often a sign of slow responses or very complex requests.', 'kinedio-personal-shopper' );
			case 'final_text':
				return __( 'The assistant replied with plain text only (e.g. a short conversational answer).', 'kinedio-personal-shopper' );
			case '':
				return __( 'Outcome not recorded (usually an error turn).', 'kinedio-personal-shopper' );
			default:
				return __( 'Unclassified internal stop reason.', 'kinedio-personal-shopper' );
		}
	}

	/**
	 * Recent turns table with a column legend.
	 *
	 * @return void
	 */
	private function render_diagnostics_recent_table() {
		$rows = Kinedio_Diagnostics_Store::get_recent( 50 );

		echo '<h2 style="margin:24px 0 4px;">' . esc_html__( 'Recent turns', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:980px;">' . esc_html__( 'The latest 50 recorded turns, newest first. No shopper text is shown because it is never stored.', 'kinedio-personal-shopper' ) . '</p>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No data yet.', 'kinedio-personal-shopper' ) . '</p>';
			return;
		}

		echo '<p class="description" style="max-width:980px;margin-top:8px;">' . esc_html__( 'Each row is one conversation (customer message + assistant reply). Times are in milliseconds (ms): 1,000 ms = 1 second.', 'kinedio-personal-shopper' ) . '</p>';

		echo '<table class="widefat striped" style="max-width:1100px;margin-top:8px;">';
		echo '<thead><tr>';
		echo '<th style="width:180px;">' . esc_html__( 'Date', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Outcome', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Steps', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Total duration', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'AI wait', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Tool execution time', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Tokens sent', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Tokens received', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Products shown', 'kinedio-personal-shopper' ) . '</th>';
		echo '<th>' . esc_html__( 'Tools used', 'kinedio-personal-shopper' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$outcome = isset( $row['outcome'] ) ? (string) $row['outcome'] : '';
			$err     = isset( $row['error_code'] ) ? (string) $row['error_code'] : '';
			echo '<tr>';
			echo '<td>' . esc_html( $this->format_admin_datetime( isset( $row['created_at'] ) ? (string) $row['created_at'] : '' ) ) . '</td>';
			echo '<td>' . esc_html( $this->format_recent_turn_outcome( $outcome, $err ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['iterations'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['duration_ms'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['api_total_ms'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['tools_total_ms'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['input_tokens'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['output_tokens'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $row['cards_count'] ?? 0 ) ) ) . '</td>';
			echo '<td style="font-size:12px;color:#50575e;">' . esc_html( isset( $row['tools_used'] ) ? (string) $row['tools_used'] : '' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<ul style="margin:10px 0 0;max-width:980px;color:#50575e;font-size:12px;line-height:1.6;">';
		echo '<li><strong>' . esc_html__( 'Date', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'when the turn was recorded.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Outcome', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'Success or Error; for errors the internal error code is shown in brackets.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Steps', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'internal steps used for that turn.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Total duration', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'total server processing time in milliseconds.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'AI wait', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'time spent in milliseconds waiting for the Anthropic API response.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Tool execution time', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'Time in milliseconds spent by the server executing all assistant tools listed on the store — operations such as catalog search, product details, cart read/update, etc.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Tokens sent', 'kinedio-personal-shopper' ) . ' / ' . esc_html__( 'Tokens received', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'input and output tokens for that turn.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Products shown', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'number of product cards shown in the reply.', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Tools used', 'kinedio-personal-shopper' ) . '</strong> — ' . esc_html__( 'distinct tools the assistant called (e.g. search_catalog, get_product_details).', 'kinedio-personal-shopper' ) . '</li>';
		echo '</ul>';
	}

	/**
	 * Human-readable outcome label for a recent-turn row.
	 *
	 * @param string $outcome    Raw outcome value.
	 * @param string $error_code Optional error code.
	 * @return string
	 */
	private function format_recent_turn_outcome( $outcome, $error_code = '' ) {
		if ( 'success' === $outcome ) {
			return __( 'Success', 'kinedio-personal-shopper' );
		}
		if ( 'error' === $outcome ) {
			$label = __( 'Error', 'kinedio-personal-shopper' );
			return '' !== $error_code ? $label . ' (' . $error_code . ')' : $label;
		}
		return __( 'Unknown', 'kinedio-personal-shopper' );
	}

	/**
	 * Standalone form to clear all diagnostics rows (separate from settings save).
	 *
	 * @param int $total Current row count.
	 * @return void
	 */
	private function render_diagnostics_clear_form( $total ) {
		echo '<hr style="margin:24px 0;border:0;border-top:1px solid #dcdcde;" />';
		echo '<h2 style="margin:0 0 4px;">' . esc_html__( 'Clear diagnostics data', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<p class="description" style="max-width:820px;">' . esc_html__( 'Permanently delete all conversations saved in diagnostics.', 'kinedio-personal-shopper' ) . '</p>';
		echo '<div class="description" style="max-width:820px;margin-top:8px;">';
		echo '<p style="margin:0 0 6px;"><strong>' . esc_html__( 'Note:', 'kinedio-personal-shopper' ) . '</strong> ' . esc_html__( 'This action does not clear file logs. If you have enabled "File log" and want to delete the logs:', 'kinedio-personal-shopper' ) . '</p>';
		echo '<ul style="margin:0 0 0 18px;list-style:disc;">';
		echo '<li>' . esc_html__( 'For WooCommerce: go to WooCommerce → Status → Logs, select the kinedio-personal-shopper log file and clear or delete it (if your WooCommerce version allows).', 'kinedio-personal-shopper' ) . '</li>';
		echo '<li>' . esc_html__( 'In debug.log: delete or empty wp-content/debug.log on the server.', 'kinedio-personal-shopper' ) . '</li>';
		echo '</ul></div>';
		echo '<form id="kinedio-diagnostics-clear-form" action="" method="post" style="margin-top:8px;" data-confirm-message="' . esc_attr( __( 'Delete all stored diagnostics rows? This cannot be undone.', 'kinedio-personal-shopper' ) ) . '">';
		wp_nonce_field( 'kinedio_diagnostics_clear_action', 'kinedio_diagnostics_clear_nonce' );
		echo '<input type="hidden" name="kinedio_diagnostics_clear" value="1" />';
		echo '<button type="submit" class="button button-secondary"' . ( (int) $total > 0 ? '' : ' disabled' ) . '>' . esc_html__( 'Clear all diagnostics now', 'kinedio-personal-shopper' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Format a stored (UTC) mysql datetime in the site's format and timezone.
	 *
	 * Diagnostics rows store created_at in UTC; convert to local for display.
	 *
	 * @param string $mysql_datetime UTC datetime string.
	 * @return string
	 */
	private function format_admin_datetime( $mysql_datetime ) {
		$mysql_datetime = (string) $mysql_datetime;
		if ( '' === $mysql_datetime ) {
			return '';
		}
		$ts = strtotime( $mysql_datetime . ' UTC' );
		if ( ! $ts ) {
			return $mysql_datetime;
		}
		$format = get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' );
		return wp_date( $format, $ts );
	}

	/**
	 * Format milliseconds as ms or seconds for readability.
	 *
	 * @param float $ms Milliseconds.
	 * @return string
	 */
	private function format_ms( $ms ) {
		$ms = (float) $ms;
		if ( $ms >= 1000 ) {
			/* translators: %s: duration in seconds. */
			return sprintf( __( '%s s', 'kinedio-personal-shopper' ), number_format_i18n( $ms / 1000, 2 ) );
		}
		/* translators: %s: duration in milliseconds. */
		return sprintf( __( '%s ms', 'kinedio-personal-shopper' ), number_format_i18n( $ms, 0 ) );
	}

	/**
	 * Load admin assets (color picker) only on the plugin settings page.
	 *
	 * @param string $hook Current hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		$on_plugin_page = ( 'toplevel_page_kinedio-personal-shopper' === $hook || 'woocommerce_page_kinedio-personal-shopper' === $hook );
		$needs_verify   = 'credit' === Kinedio_Availability::blocked_reason();

		if ( $on_plugin_page ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_style(
				'kinedio-admin-documentation',
				KINEDIO_PLUGIN_URL . 'assets/css/admin-documentation.css',
				array(),
				KINEDIO_VERSION
			);
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_script(
				'kinedio-admin-color-picker',
				KINEDIO_PLUGIN_URL . 'assets/js/admin-color-picker.js',
				array( 'jquery', 'wp-color-picker' ),
				KINEDIO_VERSION,
				true
			);
			wp_enqueue_script(
				'kinedio-admin-credit-alert',
				KINEDIO_PLUGIN_URL . 'assets/js/admin-credit-alert.js',
				array(),
				KINEDIO_VERSION,
				true
			);
			wp_enqueue_script(
				'kinedio-admin-diagnostics-clear',
				KINEDIO_PLUGIN_URL . 'assets/js/admin-diagnostics-clear.js',
				array(),
				KINEDIO_VERSION,
				true
			);
		}

		if ( ! $on_plugin_page && ! $needs_verify ) {
			return;
		}

		wp_enqueue_script(
			'kinedio-admin-verify-api',
			KINEDIO_PLUGIN_URL . 'assets/js/admin-verify-api.js',
			array( 'jquery' ),
			KINEDIO_VERSION,
			true
		);
		wp_localize_script(
			'kinedio-admin-verify-api',
			'kinedioAdminVerify',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'kinedio_verify_api_availability' ),
				'verifyingLabel' => __( 'Verifying…', 'kinedio-personal-shopper' ),
				'failLabel'      => __( 'Verification failed. The chat remains hidden.', 'kinedio-personal-shopper' ),
			)
		);
	}

	/**
	 * Admin notice when chat is paused or credit-blocked.
	 *
	 * @return void
	 */
	public function render_availability_admin_notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$reason = Kinedio_Availability::blocked_reason();
		if ( '' === $reason ) {
			return;
		}

		if ( 'manual' === $reason ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Kinedio Chat is manually paused.', 'kinedio-personal-shopper' ) . '</strong> ';
			echo esc_html__( 'The chat is hidden on the website until you disable the manual pause in Usage settings.', 'kinedio-personal-shopper' );
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=kinedio-personal-shopper&tab=usage' ) ) . '">' . esc_html__( 'Open settings', 'kinedio-personal-shopper' ) . '</a>';
			echo '</p></div>';
			return;
		}

		if ( 'credit' === $reason ) {
			$state = Kinedio_Availability::get_credit_block_state();
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Kinedio Chat is hidden: Anthropic API credits or billing issue detected.', 'kinedio-personal-shopper' ) . '</strong> ';
			if ( ! empty( $state['message'] ) ) {
				echo '<br/><span style="opacity:.85;"><em>' . esc_html__( 'Detail reported by Anthropic:', 'kinedio-personal-shopper' ) . '</em> ' . esc_html( (string) $state['message'] ) . '</span> ';
			}
			echo '<br/><button type="button" class="button button-secondary kinedio-verify-api-availability" style="margin-top:8px;">' . esc_html__( 'Verify and reactivate', 'kinedio-personal-shopper' ) . '</button>';
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=kinedio-personal-shopper&tab=usage' ) ) . '">' . esc_html__( 'Open settings', 'kinedio-personal-shopper' ) . '</a>';
			echo '</p></div>';
		}
	}

	/**
	 * AJAX: verify Anthropic connectivity and clear the credit block on success.
	 *
	 * @return void
	 */
	public function ajax_verify_api_availability() {
		check_ajax_referer( 'kinedio_verify_api_availability', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'kinedio-personal-shopper' ),
				),
				403
			);
		}

		$result = Kinedio_Availability::verify_and_clear_credit_block();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Verification failed. The chat remains hidden.', 'kinedio-personal-shopper' ),
				),
				502
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'API connection verified. The chat is available again.', 'kinedio-personal-shopper' ),
			)
		);
	}

	/**
	 * Sanitize the selected model tier option.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return string
	 */
	public function sanitize_model( $input ) {
		return Kinedio_Model_Tiers::sanitize_tier( $input );
	}

	/**
	 * Sanitize the response-language policy option.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return string
	 */
	public function sanitize_response_language( $input ) {
		return in_array( (string) $input, array( 'user', 'site' ), true ) ? (string) $input : 'user';
	}

	/**
	 * Sanitize the agent loop max-iterations option.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return int
	 */
	public function sanitize_max_iterations( $v ) {
		return max( 1, min( 12, absint( $v ) ) );
	}

	/**
	 * Sanitize a boolean checkbox option.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return bool
	 */
	public function sanitize_boolean( $v ) {
		return '1' === (string) $v || 1 === $v || true === $v;
	}

	/**
	 * Validate the credit-alert recipient address; store empty to fall back to the admin email.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return string Valid email address, or empty string.
	 */
	public function sanitize_alert_email( $v ) {
		$email = sanitize_email( (string) $v );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Store only published page IDs; 0 means "not configured".
	 *
	 * @param mixed $v Raw submitted value.
	 * @return int
	 */
	public function sanitize_page_id( $v ) {
		$page_id = absint( $v );
		if ( $page_id <= 0 ) {
			return 0;
		}
		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return 0;
		}
		return $page_id;
	}

	/**
	 * Sanitize the chat rate-limit max-requests option.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return int
	 */
	public function sanitize_rate_limit_max( $v ) {
		return max( 1, min( 500, absint( $v ) ) );
	}

	/**
	 * Sanitize the chat rate-limit window option (seconds).
	 *
	 * @param mixed $v Raw submitted value.
	 * @return int
	 */
	public function sanitize_rate_limit_window( $v ) {
		return max( 1, min( 3600, absint( $v ) ) );
	}

	/**
	 * Sanitize the floating launcher border-radius option.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return int
	 */
	public function sanitize_radius( $v ) {
		return max( 0, min( 200, absint( $v ) ) );
	}

	/**
	 * Chat base font size (0.75rem–1.5rem). Empty string keeps the CSS default.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public function sanitize_font_size_base( $v ) {
		$raw = is_string( $v ) ? trim( $v ) : '';
		if ( '' === $raw ) {
			return '';
		}

		if ( preg_match( '/^(\d+(?:\.\d+)?)\s*rem?$/i', $raw, $matches ) ) {
			$num = (float) $matches[1];
		} elseif ( is_numeric( $raw ) ) {
			$num = (float) $raw;
		} else {
			return '';
		}

		$num       = max( 0.75, min( 1.5, $num ) );
		$formatted = rtrim( rtrim( sprintf( '%.3f', $num ), '0' ), '.' );
		return $formatted . 'rem';
	}

	/**
	 * Diagnostics retention window in days (1–365).
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public function sanitize_retention_days( $v ) {
		return max( 1, min( 365, absint( $v ) ) );
	}

	/**
	 * Diagnostics hard row cap (1,000–1,000,000).
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public function sanitize_max_rows( $v ) {
		return max( 1000, min( 1000000, absint( $v ) ) );
	}

	/**
	 * Products-per-search_catalog limit (1–12).
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public function sanitize_search_catalog_limit( $v ) {
		return max( 1, min( 12, absint( $v ) ) );
	}

	/**
	 * Maximum storefront cards (1–6, not above the search limit).
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public function sanitize_storefront_cards_max( $v ) {
		$cards = max( 1, min( 6, absint( $v ) ) );
		$lim   = 12;
		// Reads the sibling field only while saving settings; the plugin form posts to handle_manual_save(), which verifies the kinedio_manual_save_action nonce before this sanitize callback runs, and the value is cast via sanitize_search_catalog_limit() (absint).
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $_POST['kinedio_search_catalog_limit'] ) ) {
			$lim = $this->sanitize_search_catalog_limit( wp_unslash( $_POST['kinedio_search_catalog_limit'] ) );
		} else {
			$lim = max( 1, min( 12, absint( get_option( 'kinedio_search_catalog_limit', 3 ) ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return max( 1, min( $cards, $lim ) );
	}

	/**
	 * Sanitize stored excluded-taxonomies option (array of slugs).
	 *
	 * @param mixed $v Value.
	 * @return array<int,string>
	 */
	public function sanitize_excluded_taxonomies_option( $v ) {
		if ( ! is_array( $v ) ) {
			return array();
		}
		$all = Kinedio_Catalog_Visibility::discover_product_taxonomy_slugs();
		$out = array();
		foreach ( $v as $tax ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' !== $tax && in_array( $tax, $all, true ) ) {
				$out[] = $tax;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Search tab: taxonomy visibility + snapshot size controls.
	 *
	 * @return void
	 */
	private function render_catalog_visibility_settings_rows() {
		if ( ! class_exists( 'Kinedio_Catalog_Visibility' ) ) {
			return;
		}

		$excluded     = Kinedio_Catalog_Visibility::get_admin_excluded_taxonomies();
		$groups       = Kinedio_Catalog_Visibility::discover_grouped_for_admin();
		$group_labels = array(
			'categories_tags' => __( 'Categories and tags', 'kinedio-personal-shopper' ),
			'brand'           => __( 'Brand', 'kinedio-personal-shopper' ),
			'attributes'      => __( 'Product attributes', 'kinedio-personal-shopper' ),
			'other'           => __( 'Other classifications', 'kinedio-personal-shopper' ),
		);
		?>
		<tr>
			<th scope="row" colspan="2" style="padding-top:1.5rem;">
				<h3 style="margin:0;"><?php esc_html_e( 'Classifications visible to the assistant', 'kinedio-personal-shopper' ); ?></h3>
			</th>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Include in assistant', 'kinedio-personal-shopper' ); ?></th>
			<td>
				<p class="description" style="margin-top:0;"><?php esc_html_e( 'Choose which catalog classifications the assistant may use to find and filter products (categories, tags, attributes, brand, etc.). Unchecked ones are omitted entirely — the assistant cannot use them in searches or filters. Useful for hiding internal classifications such as warehouse zones or supplier codes.', 'kinedio-personal-shopper' ); ?></p>
				<p class="description" style="margin-bottom:1rem;"><?php esc_html_e( 'Classifications without an archive can still be used as search filters, but do not appear in the "Explore in the store" section.', 'kinedio-personal-shopper' ); ?></p>
				<input type="hidden" name="kinedio_taxonomy_visibility_submitted" value="1" />
				<?php
				foreach ( $group_labels as $group_key => $group_title ) {
					$rows = isset( $groups[ $group_key ] ) ? $groups[ $group_key ] : array();
					if ( empty( $rows ) ) {
						continue;
					}
					?>
					<fieldset class="kinedio-taxonomy-visibility-group" style="margin:0 0 1rem;border:1px solid #c3c4c7;padding:0.75rem 1rem;">
						<legend style="font-weight:600;padding:0 0.25rem;"><?php echo esc_html( $group_title ); ?></legend>
						<ul style="margin:0;list-style:none;">
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$slug    = $row['slug'];
								$checked = ! in_array( $slug, $excluded, true );
								?>
								<li style="margin:0.35rem 0;">
									<label>
										<input type="checkbox" name="kinedio_taxonomy_include[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $checked ); ?> />
										<strong><?php echo esc_html( $row['label'] ); ?></strong>
										<code style="margin-left:0.35rem;"><?php echo esc_html( $slug ); ?></code>
										<span style="color:#646970;margin-left:0.35rem;">
											<?php
											printf(
												/* translators: %d: number of terms */
												esc_html__( '(%d terms)', 'kinedio-personal-shopper' ),
												(int) $row['term_count']
											);
											?>
										</span>
										<?php if ( ! empty( $row['public'] ) ) : ?>
											<span class="description" style="margin-left:0.35rem;"><?php esc_html_e( 'with archive', 'kinedio-personal-shopper' ); ?></span>
										<?php else : ?>
											<span class="description" style="margin-left:0.35rem;"><?php esc_html_e( 'without archive', 'kinedio-personal-shopper' ); ?></span>
										<?php endif; ?>
									</label>
								</li>
							<?php endforeach; ?>
						</ul>
					</fieldset>
					<?php
				}
				?>
			</td>
		</tr>
		<tr>
			<th scope="row" colspan="2" style="padding-top:0.5rem;">
				<h3 style="margin:0;"><?php esc_html_e( 'Advanced: catalog preload', 'kinedio-personal-shopper' ); ?></h3>
				<p class="description" style="margin-top:0.35rem;"><?php esc_html_e( 'When a customer writes, the assistant receives a summary of the classifications most used in your catalog (categories, tags, attributes, etc.). These limits control how many terms are included in that summary. They do not block catalog search: the assistant can still look up additional terms when needed. Higher limits provide more immediate context but slow replies and increase cost.', 'kinedio-personal-shopper' ); ?></p>
			</th>
		</tr>
		<tr>
			<th scope="row"><label for="kinedio_snapshot_max_categories"><?php esc_html_e( 'Number of categories', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" name="<?php echo esc_attr( Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CATEGORIES ); ?>" id="kinedio_snapshot_max_categories" min="10" max="200" step="1"
					value="<?php echo esc_attr( (string) Kinedio_Catalog_Visibility::snapshot_limit( 'categories' ) ); ?>"/>
				<p class="description"><?php esc_html_e( 'How many categories to preload for the assistant (10–200, default 80). Only categories with published products are included.', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kinedio_snapshot_max_tags"><?php esc_html_e( 'Number of tags', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" name="<?php echo esc_attr( Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_TAGS ); ?>" id="kinedio_snapshot_max_tags" min="10" max="200" step="1"
					value="<?php echo esc_attr( (string) Kinedio_Catalog_Visibility::snapshot_limit( 'tags' ) ); ?>"/>
				<p class="description"><?php esc_html_e( 'How many tags to preload (10–200, default 80). Only tags with published products are included.', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kinedio_snapshot_max_attr_terms"><?php esc_html_e( 'Number of values per attribute', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" name="<?php echo esc_attr( Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_ATTR_TERMS ); ?>" id="kinedio_snapshot_max_attr_terms" min="5" max="100" step="1"
					value="<?php echo esc_attr( (string) Kinedio_Catalog_Visibility::snapshot_limit( 'attr' ) ); ?>"/>
				<p class="description"><?php esc_html_e( 'For each product attribute (e.g. color, size), how many values to preload (5–100, default 30).', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kinedio_snapshot_max_custom_tax_terms"><?php esc_html_e( 'Number of terms per other classification', 'kinedio-personal-shopper' ); ?></label></th>
			<td>
				<input type="number" name="<?php echo esc_attr( Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CUSTOM ); ?>" id="kinedio_snapshot_max_custom_tax_terms" min="10" max="200" step="1"
					value="<?php echo esc_attr( (string) Kinedio_Catalog_Visibility::snapshot_limit( 'custom' ) ); ?>"/>
				<p class="description"><?php esc_html_e( 'For each other product classification (e.g. brand, author), how many terms to preload (10–200, default 80).', 'kinedio-personal-shopper' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Sanitize a hex color option; empty string keeps the CSS default.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return string
	 */
	public function sanitize_hex_or_empty( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( '' === $v ) {
			return '';
		}
		$hex = sanitize_hex_color( $v );
		return $hex ? $hex : '';
	}

	/**
	 * Sanitize inline chat title alignment.
	 *
	 * @param mixed $v Raw submitted value.
	 * @return string left|center|right
	 */
	public function sanitize_inline_title_align( $v ) {
		$allowed = array( 'left', 'center', 'right' );
		$v       = is_string( $v ) ? sanitize_key( $v ) : '';
		return in_array( $v, $allowed, true ) ? $v : 'left';
	}

	/**
	 * Capability required by options.php for the plugin settings group.
	 *
	 * Prevents a mismatch between the page (manage_woocommerce) and the save action (default manage_options).
	 *
	 * @return string
	 */
	public function settings_capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Manual settings save (robust fallback to options.php).
	 *
	 * @return void
	 */
	public function handle_manual_save() {
		if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Dedicated action: clear all diagnostics rows (separate from saving settings).
		if ( ! empty( $_POST['kinedio_diagnostics_clear'] ) ) {
			$clear_nonce = isset( $_POST['kinedio_diagnostics_clear_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['kinedio_diagnostics_clear_nonce'] ) ) : '';
			if ( wp_verify_nonce( $clear_nonce, 'kinedio_diagnostics_clear_action' ) ) {
				Kinedio_Diagnostics_Store::truncate_all();
				$url = add_query_arg(
					array(
						'page'          => 'kinedio-personal-shopper',
						'tab'           => 'diagnostics',
						'kinedio_saved' => '1',
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $url );
				exit;
			}
			return;
		}

		if ( empty( $_POST['kinedio_manual_save'] ) ) {
			return;
		}
		if ( empty( $_POST['kinedio_manual_save_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['kinedio_manual_save_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'kinedio_manual_save_action' ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( 'usage' === $tab && isset( $_POST[ Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON ] ) ) {
			// Nonce verified above; the boolean flag is compared against a literal and the email is validated below.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$alert_on    = '1' === (string) wp_unslash( $_POST[ Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON ] );
			$alert_email = isset( $_POST[ Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO ] )
				? sanitize_email( wp_unslash( $_POST[ Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO ] ) )
				: '';
			if ( $alert_on && ( '' === $alert_email || ! is_email( $alert_email ) ) ) {
				$url = add_query_arg(
					array(
						'page'          => 'kinedio-personal-shopper',
						'tab'           => 'usage',
						'kinedio_error' => 'credit_alert_email_required',
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $url );
				exit;
			}
		}
		if ( 'usage' === $tab && class_exists( 'Kinedio_Floating_Config' ) && isset( $_POST[ Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES ] ) ) {
			// Nonce verified at the top of this handler; the raw value is sanitized by sanitize_option_visibility_pages() before use.
			$visibility = Kinedio_Floating_Config::sanitize_option_visibility_pages(
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				wp_unslash( $_POST[ Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES ] )
			);
			if ( 'include_ids' === $visibility ) {
				$included_raw = isset( $_POST[ Kinedio_Floating_Config::OPTION_INCLUDED_IDS ] )
					// Nonce verified at the top of this handler; the raw value is sanitized by sanitize_included_ids() on the next statement.
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					? wp_unslash( $_POST[ Kinedio_Floating_Config::OPTION_INCLUDED_IDS ] )
					: '';
				$included = Kinedio_Floating_Config::sanitize_included_ids( $included_raw );
				if ( '' === $included ) {
					$url = add_query_arg(
						array(
							'page'          => 'kinedio-personal-shopper',
							'tab'           => 'usage',
							'kinedio_error' => 'floating_included_ids_required',
						),
						admin_url( 'admin.php' )
					);
					wp_safe_redirect( $url );
					exit;
				}
			}
			if ( 'exclude_ids' === $visibility ) {
				$excluded_raw = isset( $_POST[ Kinedio_Floating_Config::OPTION_EXCLUDED_IDS ] )
					// Nonce verified at the top of this handler; the raw value is sanitized by sanitize_excluded_ids() on the next statement.
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					? wp_unslash( $_POST[ Kinedio_Floating_Config::OPTION_EXCLUDED_IDS ] )
					: '';
				$excluded = Kinedio_Floating_Config::sanitize_excluded_ids( $excluded_raw );
				if ( '' === $excluded ) {
					$url = add_query_arg(
						array(
							'page'          => 'kinedio-personal-shopper',
							'tab'           => 'usage',
							'kinedio_error' => 'floating_excluded_ids_required',
						),
						admin_url( 'admin.php' )
					);
					wp_safe_redirect( $url );
					exit;
				}
			}
		}
		if ( 'search' === $tab && isset( $_POST['kinedio_search_catalog_limit'], $_POST['kinedio_storefront_cards_max'] ) ) {
			// Nonce verified at the top of this handler; values are cast via sanitize_search_catalog_limit() and absint().
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$lim_raw  = $this->sanitize_search_catalog_limit( wp_unslash( $_POST['kinedio_search_catalog_limit'] ) );
			$card_raw = absint( wp_unslash( $_POST['kinedio_storefront_cards_max'] ) );
			$card_raw = max( 1, min( 6, $card_raw ) );
			if ( $card_raw > $lim_raw ) {
				$url = add_query_arg(
					array(
						'page'          => 'kinedio-personal-shopper',
						'tab'           => 'general',
						'kinedio_error' => 'cards_exceed_limit',
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $url );
				exit;
			}
		}
		$fields_by_tab = array(
			'general'     => array(
				'kinedio_anthropic_api_key'             => array( 'Kinedio_Secrets', 'sanitize_api_key_for_storage' ),
				'kinedio_model'                         => array( $this, 'sanitize_model' ),
				'kinedio_response_language'             => array( $this, 'sanitize_response_language' ),
				Kinedio_Persona_Config::OPTION_REGISTER => array( 'Kinedio_Persona_Config', 'sanitize_option_register' ),
				Kinedio_Persona_Config::OPTION_LENGTH   => array( 'Kinedio_Persona_Config', 'sanitize_option_length' ),
				Kinedio_Persona_Config::OPTION_ADVICE   => array( 'Kinedio_Persona_Config', 'sanitize_option_advice' ),
				Kinedio_Persona_Config::OPTION_EMOJI    => array( 'Kinedio_Persona_Config', 'sanitize_option_emoji' ),
				'kinedio_uninstall_remove_all_data'     => array( $this, 'sanitize_boolean' ),
			),
			'search'      => array(
				'kinedio_catalog_only_mode'       => array( $this, 'sanitize_boolean' ),
				'kinedio_support_contact_page_id' => array( $this, 'sanitize_page_id' ),
				'kinedio_support_faq_page_id'     => array( $this, 'sanitize_page_id' ),
				'kinedio_max_iterations'          => array( $this, 'sanitize_max_iterations' ),
				'kinedio_rate_limit_max'          => array( $this, 'sanitize_rate_limit_max' ),
				'kinedio_rate_limit_window'       => array( $this, 'sanitize_rate_limit_window' ),
				'kinedio_search_catalog_limit'    => array( $this, 'sanitize_search_catalog_limit' ),
				'kinedio_storefront_cards_max'    => array( $this, 'sanitize_storefront_cards_max' ),
				'kinedio_mention_result_counts'   => array( $this, 'sanitize_boolean' ),
				'kinedio_show_turn_progress'      => array( $this, 'sanitize_boolean' ),
				Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CATEGORIES => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_categories' ),
				Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_TAGS => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_tags' ),
				Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_ATTR_TERMS => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_attr' ),
				Kinedio_Catalog_Visibility::OPTION_SNAPSHOT_MAX_CUSTOM => array( 'Kinedio_Catalog_Visibility', 'sanitize_snapshot_limit_custom' ),
			),
			'appearance'  => array(
				'kinedio_color_primary'           => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_link'              => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_success'           => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_inline_title'      => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_inline_title_align'      => array( $this, 'sanitize_inline_title_align' ),
				'kinedio_color_header'            => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_button'            => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_header_text'       => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_user_bubble'       => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_user_bubble_text'  => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_button_text'       => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_button_hover'      => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_color_button_hover_text' => array( $this, 'sanitize_hex_or_empty' ),
				'kinedio_button_radius'           => array( $this, 'sanitize_radius' ),
				'kinedio_window_radius'           => array( $this, 'sanitize_radius' ),
				'kinedio_font_size_base'          => array( $this, 'sanitize_font_size_base' ),
			),
			'usage'       => array(
				Kinedio_Availability::OPTION_CHAT_PAUSED => array( $this, 'sanitize_boolean' ),
				Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR => array( $this, 'sanitize_boolean' ),
				Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_ON => array( $this, 'sanitize_boolean' ),
				Kinedio_Availability::OPTION_CREDIT_ALERT_EMAIL_TO => array( $this, 'sanitize_alert_email' ),
				Kinedio_Availability::OPTION_PAUSED_MESSAGE => 'sanitize_textarea_field',
				Kinedio_Floating_Config::OPTION_ENABLED  => array( $this, 'sanitize_boolean' ),
				Kinedio_Floating_Config::OPTION_TITLE    => 'sanitize_text_field',
				Kinedio_Floating_Config::OPTION_BUTTON_TEXT => 'sanitize_text_field',
				Kinedio_Floating_Config::OPTION_PLACEHOLDER => 'sanitize_text_field',
				Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE => 'sanitize_textarea_field',
				Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES => array( 'Kinedio_Floating_Config', 'sanitize_option_visibility_pages' ),
				Kinedio_Floating_Config::OPTION_INCLUDED_IDS => array( 'Kinedio_Floating_Config', 'sanitize_included_ids' ),
				Kinedio_Floating_Config::OPTION_EXCLUDED_IDS => array( 'Kinedio_Floating_Config', 'sanitize_excluded_ids' ),
				Kinedio_Floating_Config::OPTION_DEVICE   => array( 'Kinedio_Floating_Config', 'sanitize_option_device' ),
				Kinedio_Floating_Config::OPTION_USERS    => array( 'Kinedio_Floating_Config', 'sanitize_option_users' ),
				Kinedio_Floating_Config::OPTION_HIDE_CHECKOUT => array( $this, 'sanitize_boolean' ),
			),
			'diagnostics' => array(
				Kinedio_Diagnostics_Store::OPTION_ENABLED  => array( $this, 'sanitize_boolean' ),
				Kinedio_Diagnostics_Store::OPTION_RETENTION_DAYS => array( $this, 'sanitize_retention_days' ),
				Kinedio_Diagnostics_Store::OPTION_MAX_ROWS => array( $this, 'sanitize_max_rows' ),
				'kinedio_turn_logging'                     => array( $this, 'sanitize_boolean' ),
			),
		);

		if ( isset( $fields_by_tab[ $tab ] ) ) {
			foreach ( $fields_by_tab[ $tab ] as $key => $sanitizer ) {
				// Only update fields present in the current form, leaving other tabs untouched.
				if ( ! array_key_exists( $key, $_POST ) ) {
					continue;
				}
				// Nonce verified at the top of this handler; each value is sanitized by its per-field $sanitizer callback before storage.
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$raw = wp_unslash( $_POST[ $key ] );
				$val = is_callable( $sanitizer ) ? call_user_func( $sanitizer, $raw ) : $raw;
				update_option( $key, $val, false );
			}
			if ( 'general' === $tab && class_exists( 'Kinedio_Catalog_Config' ) ) {
				Kinedio_Catalog_Config::repair_cards_vs_limit();
			}
			if ( 'search' === $tab ) {
				if ( ! empty( $_POST['kinedio_taxonomy_visibility_submitted'] ) ) {
					// Nonce verified at the top of this handler; value is sanitized by sanitize_excluded_from_included_post() before storage.
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$included = isset( $_POST['kinedio_taxonomy_include'] ) ? wp_unslash( $_POST['kinedio_taxonomy_include'] ) : array();
					update_option(
						Kinedio_Catalog_Visibility::OPTION_EXCLUDED,
						Kinedio_Catalog_Visibility::sanitize_excluded_from_included_post( $included ),
						false
					);
				}
				if ( class_exists( 'Kinedio_Taxonomy_Snapshot' ) ) {
					Kinedio_Taxonomy_Snapshot::bump_and_delete();
				}
			}
		}

		$url = add_query_arg(
			array(
				'page'          => 'kinedio-personal-shopper',
				'tab'           => $tab,
				'kinedio_saved' => '1',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
