<?php
/**
 * Admin: the "DF Views" settings page (Settings · Help · Diagnostics tabs) and shared admin assets.
 *
 * Under WooCommerce the page lives in the WooCommerce menu; without WooCommerce it lives under Settings so the
 * shortcode and block can still be configured.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
final class Dfvi3dpr_Admin {

	const PAGE = 'dfvi3dpr-settings';

	/**
	 * Hook the page and the Settings API.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . DFVI3DPR_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'legacy_copy_notice' ) );
	}

	/**
	 * The earlier test build (folder df-views-for-woocommerce) is still installed but inactive. Since 1.0.1 this plugin reads
	 * its own copies of the data (Dfvi3dpr_Settings::maybe_upgrade()), and the earlier build's uninstall.php removes only its
	 * own keys, so deleting it is safe whatever its "Delete these settings…" box says. Plugins screen only — where the
	 * administrator can delete it — for users who manage plugins; never on the Dashboard or other screens.
	 */
	public static function legacy_copy_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! file_exists( WP_PLUGIN_DIR . '/df-views-for-woocommerce/df-views-for-woocommerce.php' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-info" data-dfvi3dpr-notice="earlier-build-installed"><p>' . esc_html__( 'The earlier test build "DF Views for WooCommerce" is still installed. DF Views – 3D Product Viewer has its own copy of your product settings, so you can delete the earlier build from this list at any time.', 'df-views-3d-product-viewer' ) . '</p></div>';
	}

	/**
	 * URL of the settings page.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function settings_url( string $tab = 'settings' ): string {
		$parent = Dfvi3dpr_Plugin::woocommerce_active() ? 'admin.php' : 'options-general.php';
		$url    = admin_url( $parent . '?page=' . self::PAGE );
		return 'settings' === $tab ? $url : add_query_arg( 'tab', $tab, $url );
	}

	/**
	 * Add the menu entry.
	 */
	public static function menu(): void {
		$title = __( 'DF Views', 'df-views-3d-product-viewer' );
		if ( Dfvi3dpr_Plugin::woocommerce_active() ) {
			add_submenu_page( 'woocommerce', __( 'DF Views – 3D Product Viewer', 'df-views-3d-product-viewer' ), $title, 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render_page' ) );
		} else {
			add_options_page( __( 'DF Views – 3D Product Viewer', 'df-views-3d-product-viewer' ), $title, 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ) );
		}
	}

	/**
	 * Capability required for the page.
	 *
	 * @return string
	 */
	private static function capability(): string {
		return Dfvi3dpr_Plugin::woocommerce_active() ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Settings API registration.
	 */
	public static function register_settings(): void {
		register_setting(
			'dfvi3dpr_settings',
			Dfvi3dpr_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Dfvi3dpr_Settings', 'sanitize' ),
				'default'           => Dfvi3dpr_Settings::defaults(),
			)
		);
		// Settings API requires `manage_options` to save options.php posts; let shop managers save this option too.
		add_filter(
			'option_page_capability_dfvi3dpr_settings',
			static function (): string {
				return self::capability();
			}
		);
	}

	/**
	 * "Settings" and "Support" links in the plugin's row on the Plugins screen. Both lead to the settings page (Support to its
	 * Help & support section, where the address is readable without a mail app), so they are shown only to users who may open
	 * that page. Shop managers do not see the Plugins screen at all (WordPress default); they reach the same section from the
	 * WooCommerce menu and from the product editor.
	 *
	 * @param array<int,string> $links Links.
	 * @return array<int,string>
	 */
	public static function action_links( array $links ): array {
		if ( ! current_user_can( self::capability() ) ) {
			return $links;
		}
		array_unshift(
			$links,
			'<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'df-views-3d-product-viewer' ) . '</a>',
			'<a href="' . esc_url( self::support_url() ) . '">' . esc_html__( 'Support', 'df-views-3d-product-viewer' ) . '</a>'
		);
		return $links;
	}

	/**
	 * The Help & support section of the settings page.
	 *
	 * @return string
	 */
	public static function support_url(): string {
		return self::settings_url() . '#df-views-support';
	}

	/**
	 * An external link that opens in a new tab, with the standard WordPress hint for screen readers.
	 *
	 * @param string $url   Address.
	 * @param string $text  Visible text (already translated).
	 * @param string $class Optional CSS class.
	 * @return string HTML.
	 */
	public static function external_link( string $url, string $text, string $class = '' ): string {
		return sprintf(
			'<a href="%1$s"%2$s target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s</span><span aria-hidden="true" class="df-views-ext">&nbsp;↗</span></a>',
			esc_url( $url ),
			'' === $class ? '' : ' class="' . esc_attr( $class ) . '"',
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'df-views-3d-product-viewer' )
		);
	}

	/**
	 * The support address: visible, selectable text plus a mailto: link with the suggested subject.
	 *
	 * @param string $body Optional mail body hint (plugin facts only).
	 * @return string HTML.
	 */
	public static function support_contact( string $body = '' ): string {
		return sprintf(
			'<a class="df-views-support-email" href="%1$s">%2$s</a>',
			esc_url( Dfvi3dpr_Viewer::support_mailto( $body ), array( 'mailto' ) ),
			esc_html( Dfvi3dpr_Viewer::SUPPORT_EMAIL )
		);
	}

	/** Allowed HTML for the link helpers above. */
	const LINK_HTML = array(
		'a'    => array( 'href' => true, 'class' => true, 'target' => true, 'rel' => true ),
		'span' => array( 'class' => true, 'aria-hidden' => true ),
	);

	/**
	 * Register and enqueue admin CSS/JS (shared with the product tab).
	 */
	public static function enqueue_admin_assets(): void {
		if ( ! wp_style_is( 'dfvi3dpr-admin', 'registered' ) ) {
			wp_register_style( 'dfvi3dpr-admin', DFVI3DPR_URL . 'assets/css/df-views-woo-admin.css', array(), DFVI3DPR_VERSION );
			wp_register_script( 'dfvi3dpr-admin', DFVI3DPR_URL . 'assets/js/df-views-woo-admin.js', array(), DFVI3DPR_VERSION, array( 'in_footer' => true ) );
		}
		wp_enqueue_style( 'dfvi3dpr-admin' );
		wp_enqueue_script( 'dfvi3dpr-admin' );
	}

	/**
	 * Page body.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'df-views-3d-product-viewer' ) );
		}
		self::enqueue_admin_assets();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$tabs = array(
			'settings'    => __( 'Settings', 'df-views-3d-product-viewer' ),
			'help'        => __( 'Help', 'df-views-3d-product-viewer' ),
			'diagnostics' => __( 'Diagnostics', 'df-views-3d-product-viewer' ),
		);
		if ( ! array_key_exists( $tab, $tabs ) ) {
			$tab = 'settings';
		}
		?>
		<div class="wrap df-views-admin">
			<h1 class="df-views-admin__title"><span class="df-views-logo" aria-hidden="true"></span><?php esc_html_e( 'DF Views – 3D Product Viewer', 'df-views-3d-product-viewer' ); ?> <span class="df-views-version">v<?php echo esc_html( DFVI3DPR_VERSION ); ?></span></h1>
			<?php if ( ! Dfvi3dpr_Viewer::origin_is_trusted() ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The viewer address defined in DFVI3DPR_VIEWER_ORIGIN is not a trusted DF Views address. The plugin will not show any 3D view until it is fixed in wp-config.php.', 'df-views-3d-product-viewer' ); ?></p></div>
			<?php elseif ( ! Dfvi3dpr_Viewer::is_production() ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( sprintf( /* translators: %s: viewer address. */ __( 'This site uses a non-production DF Views viewer: %s. Products published on the production viewer will not be found here.', 'df-views-3d-product-viewer' ), Dfvi3dpr_Viewer::origin() ) ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::settings_url( $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			switch ( $tab ) {
				case 'help':
					self::render_help();
					break;
				case 'diagnostics':
					self::render_diagnostics();
					break;
				default:
					self::render_settings();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Settings tab.
	 */
	private static function render_settings(): void {
		$s    = Dfvi3dpr_Settings::get();
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		?>
		<div class="df-views-studio-box" data-df-views-studio>
			<a class="button button-primary df-views-button-primary" href="<?php echo esc_url( Dfvi3dpr_Viewer::STUDIO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open DF Views Studio', 'df-views-3d-product-viewer' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'df-views-3d-product-viewer' ); ?></span><span aria-hidden="true" class="df-views-ext">&nbsp;↗</span></a>
			<p><?php esc_html_e( 'Create and publish your 3D product in DF Views Studio, then link it to a WooCommerce product.', 'df-views-3d-product-viewer' ); ?>
				<?php echo wp_kses( self::external_link( Dfvi3dpr_Viewer::SIGNUP_URL, __( 'Create an account', 'df-views-3d-product-viewer' ) ), self::LINK_HTML ); ?></p>
		</div>
		<form method="post" action="options.php" class="df-views-settings-form">
			<?php settings_fields( 'dfvi3dpr_settings' ); ?>
			<h2><?php esc_html_e( 'Connection', 'df-views-3d-product-viewer' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Viewer service', 'df-views-3d-product-viewer' ); ?></th>
					<td>
						<code><?php echo esc_html( Dfvi3dpr_Viewer::origin() ?: (string) DFVI3DPR_VIEWER_ORIGIN ); ?></code>
						<p class="description"><?php esc_html_e( 'The 3D view is served by DF Views, a cloud service of Digital Fusion. The address is fixed; the plugin never embeds any other address.', 'df-views-3d-product-viewer' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'This website', 'df-views-3d-product-viewer' ); ?></th>
					<td>
						<code><?php echo esc_html( (string) $host ); ?></code>
						<p class="description" data-df-views-account><?php esc_html_e( 'No API key is required in WordPress. To publish a 3D product and authorize this store’s domain, sign in to DF Views Studio.', 'df-views-3d-product-viewer' ); ?></p>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: host name. */ __( 'In DF Views Studio open Settings → Embed domains and add %s; the viewer then works on every page of this site. Until then the viewer reports “not licensed”; visitors see the product photos (or, for a product without photos, a short notice) and can still buy.', 'df-views-3d-product-viewer' ), (string) $host ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Defaults for product pages', 'df-views-3d-product-viewer' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Every product inherits these unless its own DF Views tab says otherwise.', 'df-views-3d-product-viewer' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dfvi3dpr_placement"><?php esc_html_e( 'Display mode', 'df-views-3d-product-viewer' ); ?></label></th>
					<td>
						<fieldset>
						<?php foreach ( Dfvi3dpr_Settings::placements() as $key => $label ) : ?>
							<label class="df-views-radio"><input type="radio" name="<?php echo esc_attr( Dfvi3dpr_Settings::OPTION ); ?>[placement]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['placement'], $key ); ?> /> <?php echo esc_html( $label ); ?></label><br />
						<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Where the 3D entry appears on the product page. How it opens is set just below. If the 3D view fails to load, shopping is not affected; the product photos stay available when the product has them.', 'df-views-3d-product-viewer' ); ?></p>
						<p class="description df-views-placement-hint" data-df-views-placement-hint="<?php echo esc_attr( Dfvi3dpr_Frontend::gallery_support() ); ?>"><?php
							/* translators: %s: what "instead of the gallery" does with the active theme. */
							echo esc_html( sprintf( __( 'Instead of the product gallery: %s', 'df-views-3d-product-viewer' ), Dfvi3dpr_Frontend::placement_hint( Dfvi3dpr_Frontend::gallery_support() ) ) );
						?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dfvi3dpr_ratio"><?php esc_html_e( 'Aspect ratio', 'df-views-3d-product-viewer' ); ?></label></th>
					<td>
						<select id="dfvi3dpr_ratio" name="<?php echo esc_attr( Dfvi3dpr_Settings::OPTION ); ?>[ratio]">
							<?php foreach ( Dfvi3dpr_Settings::ratios() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['ratio'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dfvi3dpr_loading"><?php esc_html_e( 'How it opens', 'df-views-3d-product-viewer' ); ?></label></th>
					<td>
						<select id="dfvi3dpr_loading" name="<?php echo esc_attr( Dfvi3dpr_Settings::OPTION ); ?>[loading]">
							<?php foreach ( Dfvi3dpr_Settings::loadings() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['loading'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'With the preview, the product image is shown and the viewer starts only when the shopper clicks it — then it opens in a large window. A view is counted in DF Views each time a viewer actually starts.', 'df-views-3d-product-viewer' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Notes for shop managers', 'df-views-3d-product-viewer' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( Dfvi3dpr_Settings::OPTION ); ?>[admin_notes]" value="1" <?php checked( ! empty( $s['admin_notes'] ) ); ?> /> <?php esc_html_e( 'When the viewer cannot start, show the reason on the product page to logged-in users who can edit products (visitors never see it).', 'df-views-3d-product-viewer' ); ?></label>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Data', 'df-views-3d-product-viewer' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'On uninstall', 'df-views-3d-product-viewer' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( Dfvi3dpr_Settings::OPTION ); ?>[delete_data]" value="1" <?php checked( ! empty( $s['delete_data'] ) ); ?> /> <?php esc_html_e( 'Delete these settings and the DF Views fields of all products when the plugin is deleted.', 'df-views-3d-product-viewer' ); ?></label>
						<p class="description"><?php esc_html_e( 'Deactivating never deletes anything.', 'df-views-3d-product-viewer' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save changes', 'df-views-3d-product-viewer' ), 'primary df-views-button-primary' ); ?>
		</form>
		<?php self::render_support(); ?>
		<?php
	}

	/**
	 * "Help & support": the guide, the plugin's own help and the support address (shown as text, so it can be copied
	 * by someone without a mail app). Admin only; the storefront never shows it.
	 */
	private static function render_support(): void {
		?>
		<h2 id="df-views-support"><?php esc_html_e( 'Help & support', 'df-views-3d-product-viewer' ); ?></h2>
		<table class="form-table df-views-support" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Guides', 'df-views-3d-product-viewer' ); ?></th>
				<td><?php echo wp_kses( self::external_link( Dfvi3dpr_Viewer::HELP_URL, __( 'DF Views Help', 'df-views-3d-product-viewer' ) ), self::LINK_HTML ); ?> · <a href="<?php echo esc_url( self::settings_url( 'help' ) ); ?>"><?php esc_html_e( 'Plugin help', 'df-views-3d-product-viewer' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Support', 'df-views-3d-product-viewer' ); ?></th>
				<td>
					<?php echo wp_kses( self::support_contact(), self::LINK_HTML ); ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: 1: suggested mail subject, 2: plugin version. */ __( 'Subject: “%1$s”. Please mention the plugin version (%2$s), the error code if one is shown, and the step where it happened. Do not send customer or order data.', 'df-views-3d-product-viewer' ), Dfvi3dpr_Viewer::SUPPORT_SUBJECT, DFVI3DPR_VERSION ) ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Help tab.
	 */
	private static function render_help(): void {
		$wc = Dfvi3dpr_Plugin::woocommerce_active();
		?>
		<div class="df-views-help">
			<h2><?php esc_html_e( 'From installation to a 3D view in five steps', 'df-views-3d-product-viewer' ); ?></h2>
			<ol>
				<li><?php echo wp_kses( self::external_link( Dfvi3dpr_Viewer::STUDIO_URL, __( 'Open DF Views Studio', 'df-views-3d-product-viewer' ) ), self::LINK_HTML ); ?> <?php esc_html_e( '(new to DF Views? create an account there), publish your product and copy its product id (prd_…), viewer link or embed code from Products.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php echo wp_kses_post( sprintf( /* translators: %s: host name. */ __( 'In DF Views open Settings → Embed domains and allow <code>%s</code>.', 'df-views-3d-product-viewer' ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?></li>
				<?php if ( $wc ) : ?>
				<li><?php esc_html_e( 'Edit the WooCommerce product, open the “DF Views” tab in Product data, tick “Enable 3D Viewer”, paste the product id and press “Check & preview”.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Choose a display mode (or keep the site default) and press Update.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Open the product page. The 3D view appears in the chosen place; if it cannot start, the product photos are shown when the product has them, and shopping always works.', 'df-views-3d-product-viewer' ); ?></li>
				<?php else : ?>
				<li><?php esc_html_e( 'WooCommerce is not active: use the shortcode or the block below on any page.', 'df-views-3d-product-viewer' ); ?></li>
				<?php endif; ?>
			</ol>

			<h2><?php esc_html_e( 'Display modes', 'df-views-3d-product-viewer' ); ?></h2>
			<table class="widefat striped df-views-table">
				<thead><tr><th><?php esc_html_e( 'Mode', 'df-views-3d-product-viewer' ); ?></th><th><?php esc_html_e( 'What visitors see', 'df-views-3d-product-viewer' ); ?></th></tr></thead>
				<tbody>
					<tr><td><?php esc_html_e( 'Below the product gallery', 'df-views-3d-product-viewer' ); ?></td><td><?php esc_html_e( 'The regular gallery, and right under it a “View in 3D” button (or the in-page viewer, if chosen below).', 'df-views-3d-product-viewer' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Instead of the product gallery', 'df-views-3d-product-viewer' ); ?></td><td><?php esc_html_e( 'The 3D entry where the gallery was, next to the add-to-cart form, opening first. A “3D view / Photos” switch above it brings the photos one click away whenever the product or the chosen variation has photos; a product without photos shows only the 3D view. The photos come back by themselves if the viewer fails. Block themes: this replaces the Product Image Gallery block of the Single Product template; a template without that block shows the 3D view below its gallery instead (the product’s DF Views tab says which applies).', 'df-views-3d-product-viewer' ); ?></td></tr>
					<tr><td><?php esc_html_e( '“View in 3D” button', 'df-views-3d-product-viewer' ); ?></td><td><?php esc_html_e( 'A prominent button under the gallery; the 3D view opens in the large window and is created only then.', 'df-views-3d-product-viewer' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Manual', 'df-views-3d-product-viewer' ); ?></td><td><?php esc_html_e( 'Nothing is added automatically; place the shortcode or the block yourself (for block themes and page builders).', 'df-views-3d-product-viewer' ); ?></td></tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'How it opens', 'df-views-3d-product-viewer' ); ?></h2>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Preview image (recommended): the product image with a “View in 3D” badge. One click opens the large 3D window; the viewer starts only then. Without a product image a neat “View in 3D” card is shown.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Interactive in the page: the shopper can rotate the product right in the page; the “Enlarge” button opens the same viewer in the large window.', 'df-views-3d-product-viewer' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Variable products: the options drive the 3D view', 'df-views-3d-product-viewer' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'In the product’s DF Views tab press “Check & preview”: it loads the option groups of the 3D view.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'In “Variant mapping” link each attribute to an option group and each value to a variant (matching names are suggested). Attributes that do not change the look, such as ring size, stay “Not shown in 3D”.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Optional: give a single variation its own look in Variations → the variation → “DF Views 3D view for this variation”.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Press Update. With the site defaults the product page now shows the live 3D view in place of the gallery: the shopper picks options in the WooCommerce form and sees them in 3D at once, rotates it in the page and opens “Enlarge” for the large window. If you chose a window for this product, the tab offers “Show the live 3D view on the page”.', 'df-views-3d-product-viewer' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'On phones a swipe over the 3D view scrolls the page and a tap turns rotation on; after an option change further down the page a “See it in 3D” button brings the view back. The cart always gets the variation chosen in the form.', 'df-views-3d-product-viewer' ); ?></p>

			<h2><?php esc_html_e( 'Shortcode and block', 'df-views-3d-product-viewer' ); ?></h2>
			<p><code>[dfvi3dpr_viewer product="prd_…" ratio="16/9,1/1" loading="click" image="123"]</code></p>
			<p><?php esc_html_e( 'Attributes: product (id, link or embed code; inside a product page it may be omitted), ratio (desktop,phone — e.g. 16/9,1/1), loading (click = preview that opens the large window, lazy or eager = interactive in the page), image (media library id of the preview image; inside a product page the product image is used), config (start variants, e.g. metal:gold), title.', 'df-views-3d-product-viewer' ); ?></p>
			<p><?php esc_html_e( 'The block “DF Views 3D Viewer” has the same options and works in the block editor, in block themes and in the Single Product template.', 'df-views-3d-product-viewer' ); ?></p>

			<h2><?php esc_html_e( 'When something does not work', 'df-views-3d-product-viewer' ); ?></h2>
			<ul class="ul-disc">
				<li><?php esc_html_e( '“Not licensed”: this website is not in the Embed domains list of your DF Views organisation yet.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( '“Product not found”: the id belongs to another organisation, another viewer (staging vs production) or was mistyped.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( '“Unpublished”: the product was taken off the viewer in DF Views; publish it again.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( '“session_failed” or “manifest_unreadable”: DF Views did not answer, or a proxy, VPN or network filter in this browser blocked the viewer’s requests. Try again, or from another network or browser profile; if it persists, write to support with the code.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'Nothing appears and no note either: make sure “Enable 3D Viewer” is ticked and the product id is saved; in Manual mode add the shortcode or block.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php esc_html_e( 'In every failure visitors keep the price, the options and the Add to cart button, and the product photos when the product has them; the 3D view is never required to shop.', 'df-views-3d-product-viewer' ); ?></li>
				<li><?php echo wp_kses( sprintf( /* translators: %s: support e-mail address (link). */ __( 'Still stuck? Write to %s with the plugin version, the error code and the step where it happened.', 'df-views-3d-product-viewer' ), self::support_contact() ), self::LINK_HTML ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'What DF Views receives', 'df-views-3d-product-viewer' ); ?></h2>
			<p><?php esc_html_e( 'When a visitor’s browser starts the 3D view, it requests a viewer session from DF Views: the DF Views product id, the address of the page (as the browser’s referrer/origin) and the usual data of an HTTP request. No names, e-mails, cart contents or orders are sent. The same happens when you press “Check & preview” in the product editor.', 'df-views-3d-product-viewer' ); ?>
			<a href="<?php echo esc_url( Dfvi3dpr_Viewer::TERMS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms ↗', 'df-views-3d-product-viewer' ); ?></a> · <a href="<?php echo esc_url( Dfvi3dpr_Viewer::PRIVACY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy ↗', 'df-views-3d-product-viewer' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Placement the product page really uses: the resolved mode, and — for "instead of the gallery" — the theme's fallback
	 * below the gallery when the Single Product template has no Product Image Gallery block (known from the template; an
	 * unknown template is not guessed). Reads settings and templates only — never starts a viewer.
	 *
	 * @param int                 $pid Product id.
	 * @param array<string,mixed> $set Result of Dfvi3dpr_Settings::resolve().
	 * @return string
	 */
	private static function effective_placement( int $pid, array $set ): string {
		if ( 'gallery' === $set['placement'] && 'below' === Dfvi3dpr_Frontend::gallery_support( $pid ) ) {
			return 'below';
		}
		return (string) $set['placement'];
	}

	/**
	 * "Display mode in effect" for Diagnostics: the mode and where it comes from.
	 *
	 * @param int                 $pid Product id.
	 * @param array<string,mixed> $set Result of Dfvi3dpr_Settings::resolve().
	 * @return string
	 */
	private static function placement_in_effect( int $pid, array $set ): string {
		$labels  = Dfvi3dpr_Settings::placements();
		$sources = array(
			'product' => __( 'product setting', 'df-views-3d-product-viewer' ),
			'site'    => __( 'site default', 'df-views-3d-product-viewer' ),
			'mapping' => __( 'default for products with Variant mapping', 'df-views-3d-product-viewer' ),
		);
		$text = sprintf(
			/* translators: 1: display mode, 2: where it comes from. */
			__( '%1$s — %2$s', 'df-views-3d-product-viewer' ),
			$labels[ $set['placement'] ] ?? $set['placement'],
			$sources[ $set['placement_source'] ] ?? $set['placement_source']
		);
		if ( 'below' === self::effective_placement( $pid, $set ) && 'gallery' === $set['placement'] ) {
			$text .= ' ' . __( '→ with your theme: below the gallery (the Single Product template has no Product Image Gallery block)', 'df-views-3d-product-viewer' );
		}
		return $text;
	}

	/**
	 * Diagnostics tab: versions and products with the viewer enabled.
	 */
	private static function render_diagnostics(): void {
		global $wp_version;
		$rows = array(
			__( 'Plugin', 'df-views-3d-product-viewer' )      => DFVI3DPR_VERSION,
			__( 'WordPress', 'df-views-3d-product-viewer' )   => (string) $wp_version,
			__( 'WooCommerce', 'df-views-3d-product-viewer' ) => Dfvi3dpr_Plugin::woocommerce_active() ? (string) ( defined( 'WC_VERSION' ) ? WC_VERSION : '?' ) : __( 'not active', 'df-views-3d-product-viewer' ),
			__( 'PHP', 'df-views-3d-product-viewer' )         => PHP_VERSION,
			__( 'Theme', 'df-views-3d-product-viewer' )       => wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ) . ( wp_is_block_theme() ? ' (' . __( 'block theme', 'df-views-3d-product-viewer' ) . ')' : '' ),
			__( 'Viewer', 'df-views-3d-product-viewer' )      => Dfvi3dpr_Viewer::origin() ?: __( 'untrusted address', 'df-views-3d-product-viewer' ),
			__( 'Site host', 'df-views-3d-product-viewer' )   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);
		?>
		<h2><?php esc_html_e( 'Environment', 'df-views-3d-product-viewer' ); ?></h2>
		<table class="widefat striped df-views-table" style="max-width:720px">
			<tbody>
			<?php foreach ( $rows as $k => $v ) : ?>
				<tr><th scope="row" style="width:180px"><?php echo esc_html( $k ); ?></th><td><?php echo esc_html( $v ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( ! Dfvi3dpr_Plugin::woocommerce_active() ) {
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- diagnostics page, bounded to 100 rows.
					array(
						'key'   => Dfvi3dpr_Settings::META_ENABLED,
						'value' => '1',
					),
				),
			)
		);
		?>
		<h2><?php esc_html_e( 'Products with the 3D viewer enabled', 'df-views-3d-product-viewer' ); ?></h2>
		<?php if ( empty( $query->posts ) ) : ?>
			<p><?php esc_html_e( 'None yet.', 'df-views-3d-product-viewer' ); ?></p>
		<?php else : ?>
			<table class="widefat striped df-views-table">
				<thead><tr><th><?php esc_html_e( 'Product', 'df-views-3d-product-viewer' ); ?></th><th><?php esc_html_e( 'DF Views product', 'df-views-3d-product-viewer' ); ?></th><th><?php esc_html_e( 'Display mode in effect', 'df-views-3d-product-viewer' ); ?></th><th><?php esc_html_e( 'Last check', 'df-views-3d-product-viewer' ); ?></th></tr></thead>
				<tbody>
				<?php
				foreach ( $query->posts as $pid ) :
					$pid  = (int) $pid;
					$prod = wc_get_product( $pid );
					$set  = $prod instanceof WC_Product ? Dfvi3dpr_Settings::resolve( $prod )['settings'] : Dfvi3dpr_Settings::for_product( $pid );
					$c    = get_post_meta( $pid, Dfvi3dpr_Settings::META_OPTIONS, true );
					$when = is_array( $c ) && isset( $c['checked_at'] ) ? wp_date( get_option( 'date_format' ), (int) $c['checked_at'] ) : '—';
					?>
					<tr>
						<td><a href="<?php echo esc_url( (string) get_edit_post_link( $pid ) ); ?>"><?php echo esc_html( get_the_title( $pid ) ); ?></a> <a href="<?php echo esc_url( (string) get_permalink( $pid ) ); ?>" target="_blank" rel="noopener">↗</a></td>
						<td><code><?php echo esc_html( $set['product'] ?: '—' ); ?></code></td>
						<td data-df-views-diag-placement="<?php echo esc_attr( self::effective_placement( $pid, $set ) ); ?>"><?php echo esc_html( self::placement_in_effect( $pid, $set ) ); ?></td>
						<td><?php echo esc_html( $when ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif;
	}
}
