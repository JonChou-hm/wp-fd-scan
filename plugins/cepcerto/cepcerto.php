<?php
/**
 * Plugin Name: CepCerto – Cálculo de Frete Correios
 * Plugin URI: https://cepcerto.com/plugin-frete-woocommerce
 * Description: Integra o WooCommerce ao CepCerto para calcular fretes dos Correios, Jadlog e Loggi e gerar etiquetas.
 * Version: 1.1.2
 * Author: CepCerto
 * Author URI: https://cepcerto.com
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: cepcerto
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Tested up to: 7.1
 * WC requires at least: 7.0
 * WC tested up to: 11.0
 * WC requires HPOS: yes
 * WC compatible blocks: yes
 *
 * @package CepCerto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Define plugin constants.
if ( ! defined( 'CEPCERTO_VERSION' ) ) {
	define( 'CEPCERTO_VERSION', '1.1.2' );
}

if ( ! defined( 'CEPCERTO_PLUGIN_FILE' ) ) {
	define( 'CEPCERTO_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'CEPCERTO_PLUGIN_DIR' ) ) {
	define( 'CEPCERTO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'CEPCERTO_PLUGIN_URL' ) ) {
	define( 'CEPCERTO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'CEPCERTO_PLUGIN_BASENAME' ) ) {
	define( 'CEPCERTO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

require_once CEPCERTO_PLUGIN_DIR . 'src/Autoloader.php';
( new \CepCerto\Autoloader( CEPCERTO_PLUGIN_DIR . 'src' ) )->register();

/**
 * Get a plugin option.
 *
 * @since 1.0.0
 * @param string $option  Option name.
 * @param mixed  $default Default value.
 * @return mixed
 */
function cepcerto_get_option( $option, $default = false ) {
	return get_option( $option, $default );
}

/**
 * Update a plugin option using the new cepcerto_ key.
 *
 * @since 1.0.0
 * @param string    $option   Option name.
 * @param mixed     $value    Option value.
 * @param bool|null $autoload Whether to autoload the option.
 * @return bool
 */
function cepcerto_update_option( $option, $value, $autoload = null ) {
	if ( null === $autoload ) {
		return update_option( $option, $value );
	}
	return update_option( $option, $value, $autoload );
}

/**
 * Delete a plugin option.
 *
 * @since 1.0.0
 * @param string $option Option name.
 * @return void
 */
function cepcerto_delete_option( $option ) {
	delete_option( $option );
}

/**
 * Check whether all sender data required for freight calculation is complete.
 *
 * @since 1.0.9
 * @return bool
 */
function cepcerto_sender_setup_complete() {
	$cpf_cnpj = preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_cpf_cnpj_remetente', '' ) );
	$whatsapp = preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_whatsapp_remetente', '' ) );
	$cep      = preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_origin_cep', '' ) );
	$email    = (string) cepcerto_get_option( 'cepcerto_email_remetente', '' );
	$uf       = trim( (string) cepcerto_get_option( 'cepcerto_uf_remetente', '' ) );

	$required_text = array(
		'cepcerto_nome_remetente',
		'cepcerto_logradouro_remetente',
		'cepcerto_bairro_remetente',
		'cepcerto_numero_endereco_remetente',
		'cepcerto_cidade_remetente',
	);

	foreach ( $required_text as $option ) {
		if ( '' === trim( (string) cepcerto_get_option( $option, '' ) ) ) {
			return false;
		}
	}

	return ( 11 === strlen( $cpf_cnpj ) || 14 === strlen( $cpf_cnpj ) )
		&& ( 10 === strlen( $whatsapp ) || 11 === strlen( $whatsapp ) )
		&& 8 === strlen( $cep )
		&& 2 === strlen( $uf )
		&& is_email( $email );
}
/**
 * Create default shipping box options when they do not exist yet.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_ensure_default_package_options() {

	$defaults = array(
		'cepcerto_default_width'  => 15.2,
		'cepcerto_default_height' => 10.5,
		'cepcerto_default_length' => 20.0,
		'cepcerto_default_weight' => 1,
	);

	$marker = '__cepcerto_missing_option__';
	foreach ( $defaults as $option => $value ) {
		if ( $marker === get_option( $option, $marker ) ) {
			add_option( $option, $value );
		}
	}
}
add_action( 'plugins_loaded', 'cepcerto_ensure_default_package_options', 2 );
/**
 * Plugin activation hook.
 *
 * Sets up the plugin installation but does NOT automatically register with CepCerto API.
 * Registration requires user consent via setup page.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_activate_plugin() {

	cepcerto_ensure_default_package_options();

	// Check if WooCommerce is active.
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
		return;
	}

	// Set installation status to pending consent.
	$install_status = cepcerto_get_option( 'cepcerto_install_status', '' );
	if ( empty( $install_status ) ) {
		cepcerto_update_option( 'cepcerto_install_status', 'pending_consent' );
	}
}

register_activation_hook( CEPCERTO_PLUGIN_FILE, 'cepcerto_activate_plugin' );

/**
 * Redirect to the CepCerto setup screen immediately after activation.
 *
 * @since 1.0.7
 * @param string $plugin       Activated plugin basename.
 * @param bool   $network_wide Whether the plugin was network activated.
 * @return void
 */
function cepcerto_redirect_after_activation( $plugin, $network_wide ) {
	if ( CEPCERTO_PLUGIN_BASENAME !== $plugin || $network_wide ) {
		return;
	}

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return;
	}

	if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=cepcerto' ) );
	exit;
}
add_action( 'activated_plugin', 'cepcerto_redirect_after_activation', 10, 2 );

/**
 * Plugin deactivation hook.
 *
 * Keeps plugin data intact when the plugin is deactivated.
 *
 * Data cleanup is handled only by uninstall.php when the user deletes the plugin.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_deactivate_plugin() {
	return;
}

register_deactivation_hook( CEPCERTO_PLUGIN_FILE, 'cepcerto_deactivate_plugin' );

/**
 * Process consent form submission and register installation.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_process_consent() {
	if ( ! isset( $_POST['cepcerto_consent_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cepcerto_consent_nonce'] ) ), 'cepcerto_consent_action' ) ) {
		return;
	}

	if ( ! isset( $_POST['cepcerto_consent'] ) || 'yes' !== sanitize_text_field( wp_unslash( $_POST['cepcerto_consent'] ) ) ) {
		add_settings_error(
			'cepcerto_setup',
			'cepcerto_consent_required',
			__( 'Você precisa concordar com os termos de uso para ativar o plugin.', 'cepcerto' ),
			'error'
		);
		return;
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$postal_code = isset( $_POST['cepcerto_origin_cep'] ) ? sanitize_text_field( wp_unslash( $_POST['cepcerto_origin_cep'] ) ) : '';
	$carriers    = isset( $_POST['cepcerto_enabled_carriers'] ) && is_array( $_POST['cepcerto_enabled_carriers'] )
		? array_map( 'sanitize_key', wp_unslash( $_POST['cepcerto_enabled_carriers'] ) )
		: array();

	try {
		$basic_setup = ( new \CepCerto\Application\Onboarding\BasicSetupService() )->normalize( $postal_code, $carriers );
	} catch ( \CepCerto\Application\Onboarding\BasicSetupException $exception ) {
		add_settings_error( 'cepcerto_setup', 'cepcerto_basic_setup_invalid', $exception->getMessage(), 'error' );
		return;
	}

	// Load required classes.
	require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-api.php';

	$email = sanitize_email( get_option( 'admin_email', '' ) );
	$token = cepcerto_ensure_installation_token();

	if ( is_wp_error( $token ) ) {
		add_settings_error(
			'cepcerto_setup',
			'cepcerto_api_error',
			$token->get_error_message(),
			'error'
		);
		if ( class_exists( 'CEPCERTO_Logger' ) ) {
			CEPCERTO_Logger::log( 'error', 'Falha ao registrar instalação', array( 'error' => $token->get_error_message() ) );
		}
		return;
	}

	$address = ( new CEPCERTO_Api() )->consultar_cep( $basic_setup['postal_code'] );
	if ( is_wp_error( $address ) ) {
		add_settings_error( 'cepcerto_setup', 'cepcerto_postal_code_not_found', $address->get_error_message(), 'error' );
		return;
	}

	// Mark as activated.
	cepcerto_update_option( 'cepcerto_install_status', 'activated' );
	cepcerto_update_option( 'cepcerto_consent_given', true );
	cepcerto_update_option( 'cepcerto_consent_date', current_time( 'mysql' ) );
	cepcerto_update_option( 'cepcerto_consent_email', $email );
	cepcerto_update_option( 'cepcerto_origin_cep', $basic_setup['postal_code'] );
	cepcerto_update_option( 'cepcerto_enabled_carriers', $basic_setup['carriers'] );
	cepcerto_update_option( 'cepcerto_logradouro_remetente', sanitize_text_field( isset( $address['logradouro'] ) ? $address['logradouro'] : '' ) );
	cepcerto_update_option( 'cepcerto_bairro_remetente', sanitize_text_field( isset( $address['bairro'] ) ? $address['bairro'] : '' ) );
	cepcerto_update_option( 'cepcerto_cidade_remetente', sanitize_text_field( isset( $address['localidade'] ) ? $address['localidade'] : '' ) );
	cepcerto_update_option( 'cepcerto_uf_remetente', sanitize_text_field( isset( $address['uf'] ) ? $address['uf'] : '' ) );

	// Redirect to reload the page and unlock all features.
	wp_safe_redirect( admin_url( 'admin.php?page=cepcerto&cc_activated=1' ) );
	exit;
}
add_action( 'admin_init', 'cepcerto_process_consent' );

/**
 * Register the installation once and return its CepCerto token.
 *
 * The registration is only invoked after an explicit acceptance of the terms.
 *
 * @since 1.1.0
 * @return string|WP_Error
 */
function cepcerto_ensure_installation_token() {
	$token = trim( (string) cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' ) );
	if ( '' !== $token ) {
		return $token;
	}

	require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-api.php';

	$email = sanitize_email( get_option( 'admin_email', '' ) );
	$name  = sanitize_text_field( get_option( 'blogname', '' ) );
	if ( '' === trim( $name ) ) {
		$name = __( 'Loja Usuario', 'cepcerto' );
	}
	$name_parts = array_values( array_filter( (array) preg_split( '/\s+/', trim( $name ) ) ) );
	if ( count( $name_parts ) < 2 ) {
		$name = trim( $name . ' ' . __( 'Usuario', 'cepcerto' ) );
	}

	$result = ( new CEPCERTO_Api() )->registrar_instalacao( $email, $name );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$token = trim( (string) cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' ) );
	if ( '' === $token ) {
		return new WP_Error( 'cepcerto_missing_registration_token', __( 'A integração foi criada, mas o token não foi retornado.', 'cepcerto' ) );
	}

	return $token;
}

/**
 * Check if plugin has consent to operate.
 *
 * @since 1.0.0
 * @return bool
 */
function cepcerto_has_consent() {
	return 'activated' === cepcerto_get_option( 'cepcerto_install_status', '' ) && cepcerto_get_option( 'cepcerto_consent_given', false );
}

/**
 * Display success notice after activation redirect.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_activation_success_notice() {
	$activated = isset( $_GET['cc_activated'] ) ? sanitize_key( wp_unslash( $_GET['cc_activated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '1' === $activated && 'cepcerto' === $page ) {
		?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html__( 'CepCerto ativado com sucesso! Token gerado e funcionalidades liberadas.', 'cepcerto' ); ?></p>
		</div>
		<?php
	}
}
add_action( 'admin_notices', 'cepcerto_activation_success_notice' );

/**
 * Main CepCerto Plugin Class.
 *
 * @since 1.0.0
 */
final class CEPCERTO_Plugin {

	/**
	 * Single instance of the class.
	 *
	 * @since 1.0.0
	 * @var CEPCERTO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 1.0.0
	 * @return CEPCERTO_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 9 );
		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	/**
	 * Load plugin textdomain for translations.
	 *
	 * WordPress automatically loads translations for plugins hosted on WordPress.org.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function load_textdomain() {
		// Translations are automatically loaded by WordPress for plugins on WordPress.org.
	}

	/**
	 * Initialize the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		// Check if WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'cepcerto_dependency_missing_notice' ) );
			return;
		}

		// Check for consent before loading full functionality.
		$has_consent = cepcerto_has_consent();

		// Load plugin classes.
		$this->load_classes();

		// Initialize admin features.
		if ( is_admin() ) {
			if ( $has_consent ) {
				( new CEPCERTO_Admin() )->init();
			} else {
				// Show limited admin with setup page.
				add_action( 'admin_menu', array( $this, 'register_menu_with_setup' ) );
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_setup_assets' ) );
				add_action( 'wp_ajax_cepcerto_setup_lookup_postal_code', array( $this, 'ajax_setup_lookup_postal_code' ) );
				add_action( 'admin_notices', array( $this, 'consent_required_notice' ) );
			}
		}

		// Only enable frontend features if consent given.
		if ( $has_consent ) {
			// Get display locations.
			$display_locations = cepcerto_get_option( 'cepcerto_display_locations', array( 'product', 'checkout' ) );
			if ( ! is_array( $display_locations ) ) {
				$display_locations = array( 'product', 'checkout' );
			}

			// Initialize frontend calculator.
			if ( in_array( 'product', $display_locations, true ) ) {
				if ( ! is_admin() || wp_doing_ajax() ) {
					( new CEPCERTO_Frontend() )->init();
				}
			}

			// Register shipping methods.
			if ( in_array( 'checkout', $display_locations, true ) ) {
				add_filter( 'woocommerce_shipping_methods', array( $this, 'register_shipping_methods' ) );
				add_filter( 'woocommerce_package_rates', array( $this, 'order_rates_by_price' ), 10, 2 );
				add_action( 'woocommerce_init', array( $this, 'sync_brazil_shipping_zone' ), 30 );
				add_action( 'update_option_cepcerto_enabled_carriers', array( $this, 'sync_brazil_shipping_zone_after_update' ), 10, 3 );
				add_action( 'add_option_cepcerto_enabled_carriers', array( $this, 'sync_brazil_shipping_zone_after_add' ), 10, 2 );
			}
		}
	}

	/**
	 * Register menu with setup page (shown when consent is pending).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_menu_with_setup() {
		add_menu_page(
			'CepCerto',
			'CepCerto',
			'manage_woocommerce',
			'cepcerto',
			array( $this, 'render_setup_page' ),
			CEPCERTO_PLUGIN_URL . 'assets/menu-icon.svg'
		);
	}

	/** Load first-run setup styles only on the CepCerto setup page. */
	public function enqueue_setup_assets( $hook ) {
		if ( 'toplevel_page_cepcerto' !== $hook ) {
			return;
		}
		$style_path  = CEPCERTO_PLUGIN_DIR . 'assets/admin-onboarding.css';
		$script_path = CEPCERTO_PLUGIN_DIR . 'assets/admin-onboarding.js';
		$style_ver   = is_readable( $style_path ) ? (string) filemtime( $style_path ) : CEPCERTO_VERSION;
		$script_ver  = is_readable( $script_path ) ? (string) filemtime( $script_path ) : CEPCERTO_VERSION;
		wp_enqueue_style( 'cepcerto-admin-onboarding', CEPCERTO_PLUGIN_URL . 'assets/admin-onboarding.css', array(), $style_ver );
		wp_enqueue_script( 'cepcerto-admin-onboarding', CEPCERTO_PLUGIN_URL . 'assets/admin-onboarding.js', array(), $script_ver, true );
		wp_localize_script(
			'cepcerto-admin-onboarding',
			'CepCertoOnboarding',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cepcerto_setup_lookup_postal_code' ),
			)
		);
	}

	/** Create the consented integration and confirm an onboarding postal code. */
	public function ajax_setup_lookup_postal_code() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sem permissão.', 'cepcerto' ) ), 403 );
		}
		check_ajax_referer( 'cepcerto_setup_lookup_postal_code', '_wpnonce' );

		$consent = isset( $_POST['consent'] ) ? sanitize_text_field( wp_unslash( $_POST['consent'] ) ) : '';
		if ( 'yes' !== $consent ) {
			wp_send_json_error( array( 'message' => __( 'Aceite os Termos de Uso para confirmar o endereço.', 'cepcerto' ) ), 422 );
		}

		$token = cepcerto_ensure_installation_token();
		if ( is_wp_error( $token ) ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $token->get_error_message() ) ), 502 );
		}

		cepcerto_update_option( 'cepcerto_consent_given', true );
		cepcerto_update_option( 'cepcerto_consent_date', current_time( 'mysql' ) );
		cepcerto_update_option( 'cepcerto_consent_email', sanitize_email( get_option( 'admin_email', '' ) ) );

		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-api.php';
		$postal_code = isset( $_POST['cep'] ) ? sanitize_text_field( wp_unslash( $_POST['cep'] ) ) : '';
		$result      = ( new CEPCERTO_Api() )->consultar_cep( $postal_code );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $result->get_error_message() ) ), 400 );
		}

		wp_send_json_success(
			array(
				'logradouro' => sanitize_text_field( isset( $result['logradouro'] ) ? $result['logradouro'] : '' ),
				'bairro'     => sanitize_text_field( isset( $result['bairro'] ) ? $result['bairro'] : '' ),
				'localidade' => sanitize_text_field( isset( $result['localidade'] ) ? $result['localidade'] : '' ),
				'uf'         => sanitize_text_field( isset( $result['uf'] ) ? $result['uf'] : '' ),
			)
		);
	}

	/**
	 * Render the consent/setup page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_setup_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$model = array(
			'email' => sanitize_email( get_option( 'admin_email', '' ) ),
			'postal_code' => preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_origin_cep', '' ) ),
			'carriers' => (array) cepcerto_get_option( 'cepcerto_enabled_carriers', array() ),
			'carrier_options' => array(
				'correios' => array( 'label' => 'Correios', 'services' => 'PAC e SEDEX', 'image' => 'correios.png' ),
				'jadlog' => array( 'label' => 'Jadlog', 'services' => 'Package e .Com', 'image' => 'jadlog.png' ),
				'loggi' => array( 'label' => 'Loggi', 'services' => 'Dropoff', 'image' => 'loggi.png' ),
			),
		);
		$view = CEPCERTO_PLUGIN_DIR . 'views/admin/onboarding.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}

	/**
	 * Display consent required notice.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function consent_required_notice() {
		global $pagenow;

		// Keep the setup reminder limited to the Plugins screen.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'cepcerto' === $page || 'plugins.php' !== $pagenow ) {
			return;
		}

		$setup_url = admin_url( 'admin.php?page=cepcerto' );
		?>
		<div class="notice notice-warning">
			<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: Setup page URL */
						__( '<strong>CepCerto</strong> aguardando ativação. <a href="%s">Clique aqui para ativar</a> e gerar seu token de acesso.', 'cepcerto' ),
						esc_url( $setup_url )
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Load plugin classes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function load_classes() {
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-api.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-logger.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-admin.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-frontend.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping-pac.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping-sedex.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping-jadlog-package.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping-jadlog-dotcom.php';
		require_once CEPCERTO_PLUGIN_DIR . 'includes/class-cepcerto-shipping-loggi.php';
	}

	/**
	 * Display WooCommerce missing notice.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function cepcerto_dependency_missing_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: WooCommerce plugin link */
						__( '<strong>CepCerto</strong> requer o %s para funcionar.', 'cepcerto' ),
						'<a href="https://wordpress.org/plugins/woocommerce/" target="_blank">WooCommerce</a>'
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Register CepCerto shipping methods.
	 *
	 * @since 1.0.0
	 * @param array $methods Existing shipping methods.
	 * @return array Modified shipping methods.
	 */
	public function register_shipping_methods( $methods ) {
		$enabled = cepcerto_get_option( 'cepcerto_enabled_carriers', array( 'correios', 'jadlog', 'loggi' ) );
		$enabled = is_array( $enabled ) ? $enabled : array( 'correios', 'jadlog', 'loggi' );

		if ( in_array( 'correios', $enabled, true ) ) {
			$methods['cepcerto_pac']   = 'CEPCERTO_Shipping_Pac';
			$methods['cepcerto_sedex'] = 'CEPCERTO_Shipping_Sedex';
		}
		if ( in_array( 'jadlog', $enabled, true ) ) {
			$methods['cepcerto_jadlog_package'] = 'CEPCERTO_Shipping_Jadlog_Package';
			$methods['cepcerto_jadlog_dotcom']  = 'CEPCERTO_Shipping_Jadlog_Dotcom';
		}
		if ( in_array( 'loggi', $enabled, true ) ) {
			$methods['cepcerto_loggi'] = 'CEPCERTO_Shipping_Loggi';
		}
		return $methods;
	}

	/**
	 * Synchronize the enabled CepCerto services with a shipping zone for Brazil.
	 *
	 * Existing non-CepCerto methods and more specific shipping zones are preserved.
	 *
	 * @since 1.0.9
	 * @return void
	 */
	public function sync_brazil_shipping_zone() {
		if ( ! class_exists( 'WC_Shipping_Zone' ) || ! class_exists( 'WC_Shipping_Zones' ) ) {
			return;
		}

		$zone = $this->get_brazil_shipping_zone();
		if ( ! $zone instanceof WC_Shipping_Zone ) {
			return;
		}

		$selected_method_ids = $this->get_selected_shipping_method_ids();
		$all_method_ids      = array(
			'cepcerto_pac',
			'cepcerto_sedex',
			'cepcerto_jadlog_package',
			'cepcerto_jadlog_dotcom',
			'cepcerto_loggi',
		);

		$existing = array();
		$methods  = $zone->get_shipping_methods( false, 'admin' );
		foreach ( is_array( $methods ) ? $methods : array() as $method ) {
			$method_id = (string) $method->id;
			if ( ! in_array( $method_id, $all_method_ids, true ) ) {
				continue;
			}

			if ( in_array( $method_id, $selected_method_ids, true ) && ! isset( $existing[ $method_id ] ) ) {
				$existing[ $method_id ] = (int) $method->get_instance_id();
				continue;
			}

			$zone->delete_shipping_method( (int) $method->get_instance_id() );
		}

		foreach ( $selected_method_ids as $method_id ) {
			if ( ! isset( $existing[ $method_id ] ) ) {
				$zone->add_shipping_method( $method_id );
			}
		}

		cepcerto_update_option( 'cepcerto_shipping_zone_id', $zone->get_id(), false );
	}

	/**
	 * Synchronize the shipping zone after the carrier selection changes.
	 *
	 * @since 1.0.9
	 * @param mixed  $old_value Previous option value.
	 * @param mixed  $value     New option value.
	 * @param string $option    Option name.
	 * @return void
	 */
	public function sync_brazil_shipping_zone_after_update( $old_value, $value, $option ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( did_action( 'woocommerce_init' ) ) {
			$this->sync_brazil_shipping_zone();
		}
	}

	/**
	 * Synchronize the shipping zone when the carrier option is first created.
	 *
	 * @since 1.0.9
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return void
	 */
	public function sync_brazil_shipping_zone_after_add( $option, $value ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( did_action( 'woocommerce_init' ) ) {
			$this->sync_brazil_shipping_zone();
		}
	}

	/**
	 * Return method IDs for the currently selected carriers.
	 *
	 * @since 1.0.9
	 * @return string[]
	 */
	private function get_selected_shipping_method_ids() {
		$enabled = cepcerto_get_option( 'cepcerto_enabled_carriers', array( 'correios', 'jadlog', 'loggi' ) );
		$enabled = is_array( $enabled ) ? $enabled : array( 'correios', 'jadlog', 'loggi' );
		$methods = array();

		if ( in_array( 'correios', $enabled, true ) ) {
			$methods[] = 'cepcerto_pac';
			$methods[] = 'cepcerto_sedex';
		}
		if ( in_array( 'jadlog', $enabled, true ) ) {
			$methods[] = 'cepcerto_jadlog_package';
			$methods[] = 'cepcerto_jadlog_dotcom';
		}
		if ( in_array( 'loggi', $enabled, true ) ) {
			$methods[] = 'cepcerto_loggi';
		}

		return $methods;
	}

	/**
	 * Find a country-wide Brazil zone or create one after existing specific zones.
	 *
	 * @since 1.0.9
	 * @return WC_Shipping_Zone|null
	 */
	private function get_brazil_shipping_zone() {
		$stored_zone_id = absint( cepcerto_get_option( 'cepcerto_shipping_zone_id', 0 ) );
		if ( $stored_zone_id > 0 ) {
			$stored_zone = new WC_Shipping_Zone( $stored_zone_id );
			if ( $stored_zone->get_id() > 0 && $this->zone_covers_brazil( $stored_zone ) ) {
				return $stored_zone;
			}
		}

		$zones     = WC_Shipping_Zones::get_zones();
		$max_order = 0;
		foreach ( is_array( $zones ) ? $zones : array() as $zone_data ) {
			$zone_id   = absint( $zone_data['zone_id'] ?? 0 );
			$max_order = max( $max_order, absint( $zone_data['zone_order'] ?? 0 ) );
			if ( $zone_id < 1 ) {
				continue;
			}

			$zone = new WC_Shipping_Zone( $zone_id );
			if ( $this->zone_covers_brazil( $zone ) ) {
				return $zone;
			}
		}

		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'Brasil – CepCerto' );
		$zone->set_zone_order( $max_order + 1 );
		$zone->add_location( 'BR', 'country' );
		$zone->save();

		return $zone;
	}

	/**
	 * Determine whether a shipping zone explicitly covers Brazil as a country.
	 *
	 * @since 1.0.9
	 * @param WC_Shipping_Zone $zone Shipping zone.
	 * @return bool
	 */
	private function zone_covers_brazil( $zone ) {
		foreach ( $zone->get_zone_locations() as $location ) {
			if ( 'country' === (string) $location->type && 'BR' === strtoupper( (string) $location->code ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Order shipping rates by price.
	 *
	 * @since 1.0.0
	 * @param array $rates   Shipping rates.
	 * @param array $package Package information (unused, required by filter signature).
	 * @return array Ordered shipping rates.
	 */
	public function order_rates_by_price( $rates, $package ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		// Package parameter is required by WooCommerce filter but not used in this implementation.
		if ( empty( $rates ) || ! is_array( $rates ) ) {
			return $rates;
		}

		uasort(
			$rates,
			function ( $a, $b ) {
				if ( $a->cost === $b->cost ) {
					return 0;
				}
				return ( $a->cost < $b->cost ) ? -1 : 1;
			}
		);

		return $rates;
	}
}

/**
 * Get the main instance of CEPCERTO_Plugin.
 *
 * @since 1.0.0
 * @return CEPCERTO_Plugin
 */
function cepcerto() {
	return CEPCERTO_Plugin::instance();
}

// Initialize the plugin.
cepcerto();

/**
 * Declare compatibility with WooCommerce features.
 *
 * @since 1.0.0
 * @return void
 */
function cepcerto_declare_woocommerce_compatibility() {
	// Declare compatibility with High-Performance Order Storage (HPOS)
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}

	// Declare compatibility with WooCommerce Cart & Checkout blocks
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}

	// Declare compatibility with Product Blocks
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_block_editor', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'cepcerto_declare_woocommerce_compatibility' );
