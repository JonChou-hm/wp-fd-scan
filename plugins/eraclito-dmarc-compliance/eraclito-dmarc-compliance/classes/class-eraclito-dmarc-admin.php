<?php
/**
 * Gestione dell'area amministrativa del plugin
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/admin
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Classe per la gestione dell'area admin
 */
class Eraclito_DMARC_Admin {

	/**
	 * Istanza singleton
	 *
	 * @var Eraclito_DMARC_Admin
	 */
	private static $instance = null;

	/**
	 * Hook suffix delle pagine del plugin (restituiti da add_*_page).
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Costruttore privato
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Ottiene l'istanza singleton
	 *
	 * @return Eraclito_DMARC_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Inizializza gli hooks
	 */
	private function init_hooks() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_form_submission' ) );
		add_action( 'wp_ajax_eraclito_dmarc_save_private_key', array( $this, 'ajax_save_private_key' ) );
	}

	/**
	 * Registra il menu amministrativo (plugin non WooCommerce: menu di primo livello).
	 */
	public function register_admin_menu() {
		$icon = ERACLITO_DCP_PLUGIN_URL . 'img/email-security-32.png';

		$this->hooks[] = add_menu_page(
			__( 'DMARC Compliance', 'eraclito-dmarc-compliance' ),
			__( 'DMARC', 'eraclito-dmarc-compliance' ),
			'manage_options',
			'eraclito-dmarc-settings',
			array( $this, 'render_settings_page' ),
			$icon,
			53
		);

		$pages = array(
			array( 'eraclito-dmarc-settings', __( 'DKIM Settings', 'eraclito-dmarc-compliance' ), __( 'Settings', 'eraclito-dmarc-compliance' ), 'render_settings_page' ),
			array( 'eraclito-dmarc-check', __( 'DMARC Check', 'eraclito-dmarc-compliance' ), __( 'DMARC Check', 'eraclito-dmarc-compliance' ), 'render_check_page' ),
			array( 'eraclito-dmarc-suggestions', __( 'Fix DMARC', 'eraclito-dmarc-compliance' ), __( 'Fix DMARC', 'eraclito-dmarc-compliance' ), 'render_suggestions_page' ),
		);

		foreach ( $pages as $page ) {
			$this->hooks[] = add_submenu_page( 'eraclito-dmarc-settings', $page[1], $page[2], 'manage_options', $page[0], array( $this, $page[3] ) );
		}
	}

	/**
	 * CSS e JS solo sulle pagine del plugin.
	 *
	 * @param string $hook Hook della pagina corrente.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'erdmarc-admin', ERACLITO_DCP_PLUGIN_URL . 'assets/css/admin.css', array(), ERACLITO_DCP_VERSION );
		wp_enqueue_script( 'erdmarc-admin', ERACLITO_DCP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), ERACLITO_DCP_VERSION, true );
		wp_localize_script(
			'erdmarc-admin',
			'erdmarcAdmin',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'eraclito_dmarc_copy_key' ),
				'unsavedNotice' => __( 'You have unsaved changes. Remember to save them.', 'eraclito-dmarc-compliance' ),
				'unsavedLeave'  => __( 'You have unsaved changes. Are you sure you want to leave this page?', 'eraclito-dmarc-compliance' ),
				'copied'        => __( 'Copied!', 'eraclito-dmarc-compliance' ),
				'copyError'     => __( 'Copy failed. Please select the text manually.', 'eraclito-dmarc-compliance' ),
				'fillAll'       => __( 'All fields are required', 'eraclito-dmarc-compliance' ),
				'badSender'     => __( 'The sender email address is not valid', 'eraclito-dmarc-compliance' ),
				'badIdentity'   => __( 'The identity email address is not valid', 'eraclito-dmarc-compliance' ),
				'enableHint'    => __( 'Complete the configuration and check the parameters first; only then will you be able to enable signing', 'eraclito-dmarc-compliance' ),
			)
		);
	}

	/**
	 * Banner in cima a OGNI pagina del plugin. Chiude con <hr class="wp-header-end">:
	 * gli admin notice di WordPress finiscono subito dopo, sotto il banner.
	 *
	 * @param string $title    Titolo pagina.
	 * @param string $subtitle Sottotitolo (ammessi <b> e <strong>).
	 * @param string $icon     Classe dashicons a sinistra del titolo.
	 */
	public static function render_header( $title, $subtitle = '', $icon = '' ) {
		?>
		<div class="erdmarc-header">
			<div class="erdmarc-header-text">
				<h1>
					<?php if ( '' !== $icon ) : ?>
						<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
					<?php endif; ?>
					<?php echo esc_html( $title ); ?>
				</h1>
				<?php if ( '' !== $subtitle ) : ?>
					<p><?php echo wp_kses( $subtitle, array( 'b' => array(), 'strong' => array() ) ); ?></p>
				<?php endif; ?>
			</div>
			<div class="erdmarc-header-logo"><img src="<?php echo esc_url( ERACLITO_DCP_PLUGIN_URL . 'img/logo-eraclito.png' ); ?>" alt="Eraclito" /></div>
			<span class="erdmarc-ribbon" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: plugin version */ __( 'Version %s', 'eraclito-dmarc-compliance' ), ERACLITO_DCP_VERSION ) ); ?>"><span>V.<?php echo esc_html( ERACLITO_DCP_VERSION ); ?></span></span>
		</div>
		<hr class="wp-header-end" />
		<?php
	}

	/**
	 * Salva un messaggio e ricarica la pagina: settings-updated=true fa sì che
	 * WordPress rilegga il transient in settings_errors().
	 *
	 * @param string $url     URL di destinazione.
	 * @param string $code    Codice messaggio.
	 * @param string $message Testo.
	 * @param string $type    success|error.
	 */
	private function redirect_with_notice( $url, $code, $message, $type ) {
		add_settings_error( 'eraclito_dmarc_messages', $code, $message, $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', $url ) );
		exit;
	}

	/**
	 * URL di ritorno dopo un salvataggio (referer o pagina impostazioni).
	 *
	 * @return string
	 */
	private function return_url() {
		$referer = wp_get_referer();
		return $referer ? $referer : admin_url( 'admin.php?page=eraclito-dmarc-settings' );
	}

	/**
	 * Gestisce la sottomissione dei form
	 */
	public function handle_form_submission() {
		// Nonces are verified inside each handler below.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		// Aggiorna impostazioni
		if ( isset( $_POST['eraclito_dmarc_update_settings'] ) ) {
			$this->handle_update_settings();
		}

		// Cancella impostazioni
		if ( isset( $_POST['eraclito_dmarc_delete_settings'] ) ) {
			$this->handle_delete_settings();
		}

		// Accetta chiavi DKIM generate
		if ( isset( $_POST['eraclito_dmarc_accept_dkim_keys'] ) ) {
			$this->handle_accept_dkim_keys();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Aggiorna le impostazioni DKIM
	 */
	private function handle_update_settings() {
		// Verifica nonce
		if ( ! isset( $_POST['eraclito_dmarc_nonce'] ) ||
		     ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eraclito_dmarc_nonce'] ) ), 'eraclito_dmarc_settings' ) ) {
			wp_die( esc_html__( 'Unauthorized action', 'eraclito-dmarc-compliance' ) );
		}

		// Verifica capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action', 'eraclito-dmarc-compliance' ) );
		}

		// Sanitizza e valida i dati
		$sender = isset( $_POST['eraclito_dcp_Sender'] )
			? sanitize_email( wp_unslash( $_POST['eraclito_dcp_Sender'] ) )
			: '';

		$domain = isset( $_POST['eraclito_dcp_DIKIM_domain'] )
			? sanitize_text_field( wp_unslash( $_POST['eraclito_dcp_DIKIM_domain'] ) )
			: '';

		$selector = isset( $_POST['eraclito_dcp_DKIM_selector'] )
			? sanitize_text_field( wp_unslash( $_POST['eraclito_dcp_DKIM_selector'] ) )
			: '';

		$identity = isset( $_POST['eraclito_dcp_DKIM_identity'] )
			? sanitize_email( wp_unslash( $_POST['eraclito_dcp_DKIM_identity'] ) )
			: '';

		$private_key = isset( $_POST['eraclito_dcp_DKIM_private_string'] )
			? $this->sanitize_private_key( wp_unslash( $_POST['eraclito_dcp_DKIM_private_string'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_private_key().
			: '';

		$firma_abilitata = isset( $_POST['abilita_firma'] ) && $_POST['abilita_firma'] === 'true'
			? 'true'
			: 'false';

		// Valida email
		if ( ! empty( $sender ) && ! is_email( $sender ) ) {
			add_settings_error(
				'eraclito_dmarc_messages',
				'invalid_sender',
				__( 'The sender email address is not valid', 'eraclito-dmarc-compliance' ),
				'error'
			);
			return;
		}

		if ( ! empty( $identity ) && ! is_email( $identity ) ) {
			add_settings_error(
				'eraclito_dmarc_messages',
				'invalid_identity',
				__( 'The identity email address is not valid', 'eraclito-dmarc-compliance' ),
				'error'
			);
			return;
		}

		// Salva le opzioni
		update_option( 'eraclito_dcp_Sender', $sender );
		update_option( 'eraclito_dcp_DIKIM_domain', $domain );
		update_option( 'eraclito_dcp_DKIM_private_string', $private_key );
		update_option( 'eraclito_dcp_DKIM_selector', $selector );
		update_option( 'eraclito_dcp_DKIM_identity', $identity );
		update_option( 'eraclito_dcp_firma_abilitata', $firma_abilitata );

		$this->redirect_with_notice( $this->return_url(), 'settings_updated', __( 'Settings updated successfully', 'eraclito-dmarc-compliance' ), 'success' );
	}

	/**
	 * Cancella le impostazioni DKIM
	 */
	private function handle_delete_settings() {
		// Verifica nonce
		if ( ! isset( $_POST['eraclito_dmarc_delete_nonce'] ) ||
		     ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eraclito_dmarc_delete_nonce'] ) ), 'eraclito_dmarc_delete' ) ) {
			wp_die( esc_html__( 'Unauthorized action', 'eraclito-dmarc-compliance' ) );
		}

		// Verifica capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action', 'eraclito-dmarc-compliance' ) );
		}

		// Cancella le opzioni
		update_option( 'eraclito_dcp_Sender', '' );
		update_option( 'eraclito_dcp_DIKIM_domain', '' );
		update_option( 'eraclito_dcp_DKIM_private_string', '' );
		update_option( 'eraclito_dcp_DKIM_selector', '' );
		update_option( 'eraclito_dcp_DKIM_identity', '' );
		update_option( 'eraclito_dcp_firma_abilitata', 'false' );
		update_option( 'eraclito_dcp_firma_abilitabile', 'false' );

		$this->redirect_with_notice( $this->return_url(), 'settings_deleted', __( 'Settings deleted successfully', 'eraclito-dmarc-compliance' ), 'success' );
	}

	/**
	 * Gestisce l'accettazione delle chiavi DKIM generate
	 */
	private function handle_accept_dkim_keys() {
		// Verifica nonce
		if ( ! isset( $_POST['eraclito_dmarc_accept_keys_nonce'] ) ||
		     ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eraclito_dmarc_accept_keys_nonce'] ) ), 'eraclito_dmarc_accept_keys' ) ) {
			wp_die( esc_html__( 'Unauthorized action', 'eraclito-dmarc-compliance' ) );
		}

		// Verifica capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action', 'eraclito-dmarc-compliance' ) );
		}

		// Ottiene la chiave privata dal form
		$private_key = isset( $_POST['generated_private_key'] )
			? $this->sanitize_private_key( wp_unslash( $_POST['generated_private_key'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_private_key().
			: '';

		if ( empty( $private_key ) ) {
			$this->redirect_with_notice( $this->return_url(), 'missing_private_key', __( 'Private key missing', 'eraclito-dmarc-compliance' ), 'error' );
		}

		// Salva la chiave privata
		update_option( 'eraclito_dcp_DKIM_private_string', $private_key );

		$this->redirect_with_notice( $this->return_url(), 'keys_accepted', __( 'DKIM keys accepted and saved successfully! Now add the DKIM record to your DNS, then enable signing in Settings.', 'eraclito-dmarc-compliance' ), 'success' );
	}

	/**
	 * Sanitizza la chiave privata
	 *
	 * @param string $key Chiave privata da sanitizzare.
	 * @return string
	 */
	private function sanitize_private_key( $key ) {
		// Rimuovi solo caratteri di nuova linea
		$key = str_replace( array( "\r\n", "\r", "\n", PHP_EOL ), '', $key );
		// Rimuovi spazi vuoti all'inizio e alla fine
		$key = trim( $key );
		// Non usare sanitize_textarea_field perché potrebbe modificare caratteri validi della chiave
		// Mantieni solo caratteri alfanumerici, +, /, = (validi per Base64)
		$key = preg_replace( '/[^A-Za-z0-9+\/=]/', '', $key );
		return $key;
	}

	/**
	 * Renderizza la pagina delle impostazioni
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page', 'eraclito-dmarc-compliance' ) );
		}

		// Controlla se la firma può essere abilitata
		$eraclito_dmarc_firma_abilitabile = get_option( 'eraclito_dcp_firma_abilitabile' ) === 'true';
		$eraclito_dmarc_firma_abilitata   = get_option( 'eraclito_dcp_firma_abilitata' ) === 'true';

		require ERACLITO_DCP_PLUGIN_PATH . 'views/admin-settings-page.php';
	}

	/**
	 * Renderizza la pagina di controllo DMARC
	 */
	public function render_check_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page', 'eraclito-dmarc-compliance' ) );
		}

		$eraclito_dmarc_dns_checker = new Eraclito_DMARC_DNS_Checker();
		$eraclito_dmarc_results     = $eraclito_dmarc_dns_checker->check_all_records();

		require ERACLITO_DCP_PLUGIN_PATH . 'views/admin-check-page.php';
	}

	/**
	 * Renderizza la pagina dei suggerimenti DNS
	 */
	public function render_suggestions_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page', 'eraclito-dmarc-compliance' ) );
		}

		$eraclito_dmarc_suggestions_generator = new Eraclito_DMARC_DNS_Suggestions();
		$eraclito_dmarc_suggestions           = $eraclito_dmarc_suggestions_generator->generate_all_suggestions();

		require ERACLITO_DCP_PLUGIN_PATH . 'views/admin-suggestions-page.php';
	}

	/**
	 * Gestisce il salvataggio automatico della chiave privata via AJAX
	 */
	public function ajax_save_private_key() {
		// Verifica nonce
		check_ajax_referer( 'eraclito_dmarc_copy_key', 'nonce' );

		// Verifica capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'eraclito-dmarc-compliance' ) ) );
		}

		// Ottieni la chiave privata dal POST
		$private_key = isset( $_POST['private_key'] ) ? wp_unslash( $_POST['private_key'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_private_key() below.

		if ( empty( $private_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Private key missing', 'eraclito-dmarc-compliance' ) ) );
		}

		// Sanitizza la chiave privata
		$private_key = $this->sanitize_private_key( $private_key );

		// Salva la chiave privata
		update_option( 'eraclito_dcp_DKIM_private_string', $private_key );

		wp_send_json_success( array(
			'message' => __( 'Private key saved automatically!', 'eraclito-dmarc-compliance' )
		) );
	}
}
