<?php
/**
 * DükkanKit settings navigation.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

final class SettingsPage {
	public const MENU_SLUG        = 'dukkankit';
	public const INVOICE_IDENTITY = '';
	public const CITY_DISTRICT    = 'city-district';
	public const KDV              = 'kdv';
	public const DATA_CLEANUP     = 'data-cleanup';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
		add_action( 'admin_menu', array( $this, 'order_submenus' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'redirect_legacy' ), 99 );
		add_filter( 'woocommerce_get_sections_dukkankit', array( $this, 'add_sections' ) );
		add_action( 'woocommerce_sections_dukkankit', array( $this, 'render_sections' ) );
		add_action( 'woocommerce_settings_tabs_dukkankit', array( self::class, 'render_editor_promotion' ), 35 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * @param array<string, string> $tabs Existing settings tabs.
	 * @return array<string, string>
	 */
	public function add_tab( array $tabs ): array {
		return $tabs;
	}

	/**
	 * @param array<string, string> $sections Existing DükkanKit sections.
	 * @return array<string, string>
	 */
	public function add_sections( array $sections ): array {
		unset( $sections );
		$sections = apply_filters(
			'dukkankit_settings_sections',
			array(
				self::INVOICE_IDENTITY => __( 'Invoice identity', 'dukkankit' ),
				self::CITY_DISTRICT    => __( 'City and district', 'dukkankit' ),
				self::KDV              => __( 'Türkiye KDV', 'dukkankit' ),
				self::DATA_CLEANUP     => __( 'Data cleanup', 'dukkankit' ),
				'support-diagnostics'  => __( 'Support / Diagnostics', 'dukkankit' ),
				'checkout-editor'      => __( 'Checkout editor (Pro)', 'dukkankit' ),
			)
		);
		$support  = $sections['support-diagnostics'];
		unset( $sections['support-diagnostics'] );
		$sections['support-diagnostics'] = $support;
		return $sections;
	}

	public static function render_editor_promotion(): void {
		if ( self::is_standalone() && ! self::is_current( 'checkout-editor' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		self::open_panel( 'checkout-editor' );
		?>
		<h2><?php echo esc_html__( 'Checkout editor — Pro', 'dukkankit' ); ?></h2>
		<p><?php echo esc_html__( 'Customize existing checkout fields with an active Pro license or eligible trial.', 'dukkankit' ); ?></p>
		<ul>
			<li><?php echo esc_html__( 'Rename shared address fields in Classic and Blocks checkout.', 'dukkankit' ); ?></li>
			<li><?php echo esc_html__( 'Adjust visibility and requirements for supported optional fields.', 'dukkankit' ); ?></li>
			<li><?php echo esc_html__( 'Drag fields into your preferred order in Classic checkout.', 'dukkankit' ); ?></li>
		</ul>
		<?php
		self::render_editor_upgrade_link();
		self::close_panel();
	}

	public static function render_editor_upgrade_link(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<p><a class="button button-primary" href="<?php echo esc_url( dk_freemius()->get_upgrade_url() ); ?>"><?php echo esc_html__( 'View Pro plan', 'dukkankit' ); ?></a></p>
		<?php
	}


	public static function slug( string $section = '' ): string {
		return self::MENU_SLUG . ( '' === $section ? '' : '-' . $section );
	}

	public static function url( string $section = '' ): string {
		return admin_url( 'admin.php?page=' . self::slug( $section ) );
	}

	public static function is_standalone(): bool {
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		return self::MENU_SLUG === $page || str_starts_with( $page, self::MENU_SLUG . '-' );
	}

	public static function current_section(): string {
		if ( self::is_standalone() ) {
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
			return self::MENU_SLUG === $page ? '' : substr( $page, strlen( self::MENU_SLUG ) + 1 );
		}
		return isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Legacy read-only navigation.
	}

	public static function is_current( string $section ): bool {
		return self::current_section() === $section;
	}

	public function register_menu(): void {
		add_menu_page( __( 'DükkanKit', 'dukkankit' ), __( 'DükkanKit', 'dukkankit' ), 'manage_woocommerce', self::MENU_SLUG, array( $this, 'render_page' ), plugins_url( 'assets/images/favicon.svg', DUKKANKIT_PLUGIN_FILE ), 56 );
		foreach ( $this->add_sections( array() ) as $section => $label ) {
			$hook = add_submenu_page( self::MENU_SLUG, $label, $label, 'manage_woocommerce', self::slug( $section ), array( $this, 'render_page' ) );
			if ( $hook ) {
				add_action( 'load-' . $hook, array( $this, 'save_page' ) );
			}
		}
	}

	public function order_submenus(): void {
		global $submenu;
		if ( ! isset( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}
		foreach ( $submenu[ self::MENU_SLUG ] as $index => $item ) {
			if ( self::slug( 'support-diagnostics' ) === $item[2] ) {
				unset( $submenu[ self::MENU_SLUG ][ $index ] );
				$submenu[ self::MENU_SLUG ][] = $item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress exposes submenu ordering through this global.
				break;
			}
		}
	}

	public function redirect_legacy(): void {
		// Existing submitted forms retain WooCommerce's nonce-checked save path.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		$tab  = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		if ( ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Submitted forms are not redirected.
			return;
		}
		$section = self::legacy_section( $page, $tab, self::current_section() );
		if ( null === $section ) {
			return;
		}
		$sections = $this->add_sections( array() );
		wp_safe_redirect( self::url( isset( $sections[ $section ] ) ? $section : '' ) );
		exit;
	}

	public static function legacy_section( string $page, string $tab, string $section ): ?string {
		if ( 'wctt' === $page ) {
			return '';
		}
		if ( str_starts_with( $page, 'wctt-' ) ) {
			return substr( $page, 5 );
		}
		return 'wc-settings' === $page && in_array( $tab, array( 'wctt', 'dukkankit' ), true ) ? $section : null;
	}

	public function save_page(): void {
		if ( ! isset( $_POST['save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below before saving.
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'dukkankit' ), '', array( 'response' => 403 ) );
		}
		$section = self::current_section();
		check_admin_referer( 'dukkankit_save_' . self::slug( $section ) );
		if ( in_array( $section, array( self::INVOICE_IDENTITY, self::CITY_DISTRICT, self::KDV ), true ) ) {
			do_action( 'dukkankit_save_section_' . $section );
			wp_safe_redirect( self::url( $section ) . '&settings-updated=1' );
			exit;
		}
	}

	public function render_page(): void {
		$sections = $this->add_sections( array() );
		$section  = self::current_section();
		if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $sections[ $section ] ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'dukkankit' ), '', array( 'response' => 403 ) );
		}
		do_action( 'woocommerce_settings_start' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve existing DükkanKit settings callbacks.
		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
			\WC_Admin_Settings::add_message( __( 'Your settings have been saved.', 'dukkankit' ) );
		}
		echo '<div class="wrap woocommerce dukkankit-settings-page"><h1>';
		self::render_brand();
		echo '</h1>';
		\WC_Admin_Settings::show_messages();
		echo '<form method="post" id="mainform" enctype="multipart/form-data" action="' . esc_url( self::url( $section ) ) . '">';
		wp_nonce_field( 'dukkankit_save_' . self::slug( $section ) );
		do_action( 'woocommerce_settings_tabs_dukkankit' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve existing DükkanKit settings callbacks.
		if ( in_array( $section, array( self::INVOICE_IDENTITY, self::CITY_DISTRICT, self::KDV ), true ) ) {
			submit_button( __( 'Save changes', 'dukkankit' ), 'primary woocommerce-save-button', 'save' );
		}
		echo '</form>';
		do_action( 'woocommerce_after_settings_dukkankit' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve existing DükkanKit settings callbacks.
		echo '</div>';
	}

	public static function render_brand(): void {
		// Fixed brand lettering matches the website and is not translated.
		echo '<span class="dukkankit-brand" role="img" aria-label="DükkanKit">Dükkan<span>Kit</span><span class="dukkankit-brand-dot" aria-hidden="true">■</span></span>';
	}

	public function render_sections(): void {
		// Navigation is provided by the native WordPress sidebar.
	}

	public static function panel_id( string $section ): string {
		return 'dukkankit-settings-panel-' . ( '' === $section ? 'invoice-identity' : $section );
	}

	public static function open_panel( string $section ): void {
		$id    = self::panel_id( $section );
		$label = ( new self() )->add_sections( array() )[ $section ] ?? '';
		echo '<div id="' . esc_attr( $id ) . '" class="dukkankit-settings-panel" role="region" aria-label="' . esc_attr( $label ) . '" data-dukkankit-section="' . esc_attr( $section ) . '">';
	}

	public static function close_panel(): void {
		echo '</div>';
	}

	public function enqueue_assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! self::is_standalone() && ( 'wc-settings' !== $page || 'dukkankit' !== $tab ) ) {
			return;
		}
		// Sandbox source changes share the development version; invalidate cached assets.
		$css_version = DUKKANKIT_VERSION . '.' . filemtime( dirname( DUKKANKIT_PLUGIN_FILE ) . '/assets/css/admin-settings.css' );
		$js_version  = DUKKANKIT_VERSION . '.' . filemtime( dirname( DUKKANKIT_PLUGIN_FILE ) . '/assets/js/admin-settings.js' );
		wp_enqueue_style( 'dukkankit-admin-settings', plugins_url( 'assets/css/admin-settings.css', DUKKANKIT_PLUGIN_FILE ), array(), $css_version );
		wp_enqueue_script( 'dukkankit-admin-settings', plugins_url( 'assets/js/admin-settings.js', DUKKANKIT_PLUGIN_FILE ), array(), $js_version, true );
		wp_localize_script( 'dukkankit-admin-settings', 'dukkankitSettings', array( 'unsaved' => __( 'Your changes have not been saved.', 'dukkankit' ) ) );
	}
}
