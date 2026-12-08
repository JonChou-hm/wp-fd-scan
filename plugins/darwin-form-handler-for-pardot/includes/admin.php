<?php
/**
 * Admin settings panel for CF7 Pardot Integration.
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wpcf7_editor_panels', 'cf7_pardot_add_panel' );
add_action( 'wpcf7_save_contact_form', 'cf7_pardot_save_settings' );
add_action( 'admin_enqueue_scripts', 'cf7_pardot_admin_assets' );
add_action( 'admin_menu', 'cf7_pardot_add_submenu_page', 20 );
add_action( 'admin_notices', 'cf7_pardot_show_submission_error_notice' );
add_filter( 'plugin_row_meta', 'cf7_pardot_plugin_row_meta', 10, 2 );

/**
 * Add links to the plugin on the plugins page.
 *
 * @param array  $links Existing plugin row meta links.
 * @param string $file  Path to the plugin file.
 * @return array Modified plugin row meta links.
 */
function cf7_pardot_plugin_row_meta( $links, $file ) {
	if ( plugin_basename( CF7_PARDOT_PLUGIN_FILE ) === $file ) {
		$base    = plugin_dir_url( CF7_PARDOT_PLUGIN_FILE ) . 'docs/';
		$links[] = '<a href="' . esc_url( $base . 'documentation.html' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'darwin-form-handler-for-pardot' ) . '</a>';
		$links[] = '<a href="' . esc_url( $base . 'changelog.html' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Changelog', 'darwin-form-handler-for-pardot' ) . '</a>';
	}
	return $links;
}

/**
 * Add Submenu Page under Contact Form 7.
 */
function cf7_pardot_add_submenu_page() {
	global $admin_page_hooks;

	// CF7 6.2 introduced a dashboard as the Contact menu's parent page.
	// Register after CF7 and use its actual parent to support older releases too.
	if ( isset( $admin_page_hooks['wpcf7-dashboard'] ) ) {
		$parent_slug = 'wpcf7-dashboard';
	} elseif ( isset( $admin_page_hooks['wpcf7'] ) ) {
		$parent_slug = 'wpcf7';
	} else {
		return;
	}

	add_submenu_page(
		$parent_slug,
		esc_html__( 'Darwin Form Handler for Pardot', 'darwin-form-handler-for-pardot' ),
		esc_html__( 'Pardot Integration', 'darwin-form-handler-for-pardot' ),
		'wpcf7_edit_contact_forms',
		'cf7-pardot-dashboard',
		'cf7_pardot_dashboard_page_callback'
	);
}

/**
 * Dashboard Page Callback.
 */
function cf7_pardot_dashboard_page_callback() {
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'darwin-form-handler-for-pardot' ) );
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Darwin Form Handler for Pardot', 'darwin-form-handler-for-pardot' ); ?></h1>
		
		<div class="card cf7-pardot-dashboard-card">
			<h2><?php esc_html_e( 'How it works', 'darwin-form-handler-for-pardot' ); ?></h2>
			<p><?php esc_html_e( 'This plugin connects your Contact Form 7 forms to Salesforce Pardot Form Handlers, so submissions flow directly into your Pardot account, no awkward Pardot iframes required, with full support for file uploads.', 'darwin-form-handler-for-pardot' ); ?></p>
			
			<hr>
			
			<h3><?php esc_html_e( 'Setup Guide', 'darwin-form-handler-for-pardot' ); ?></h3>
			<ol>
				<li>
					<strong><?php esc_html_e( 'Create a Form Handler:', 'darwin-form-handler-for-pardot' ); ?></strong>
					<p><?php esc_html_e( 'In Pardot, go to Marketing > Forms > Form Handlers and create a new Form Handler.', 'darwin-form-handler-for-pardot' ); ?></p>
				</li>
				<li>
					<strong><?php esc_html_e( 'Add the Endpoint URL:', 'darwin-form-handler-for-pardot' ); ?></strong>
					<p><?php esc_html_e( 'Copy the Endpoint URL from Pardot. In WordPress, open your Contact Form 7 form, go to the "Pardot Settings" tab, and paste the URL there.', 'darwin-form-handler-for-pardot' ); ?></p>
				</li>
				<li>
					<strong><?php esc_html_e( 'Match Your Field Names:', 'darwin-form-handler-for-pardot' ); ?></strong>
					<p><?php esc_html_e( 'Make sure each CF7 field name (e.g. [text* field-name]) matches the corresponding External Field Name in your Pardot Form Handler. Mismatched names will cause data to be dropped.', 'darwin-form-handler-for-pardot' ); ?></p>
				</li>
				<li>
					<strong><?php esc_html_e( 'Multiple File Uploads:', 'darwin-form-handler-for-pardot' ); ?></strong>
					<p><?php esc_html_e( 'Add a [multifile] tag to your form to allow multiple uploads. The plugin sends the URLs of all uploaded files to Pardot as a comma-separated list.', 'darwin-form-handler-for-pardot' ); ?></p>
				</li>
			</ol>

		</div>

		<div class="darwin-admin-footer">
			<div class="darwin-admin-footer-left">
				<?php
				printf(
					wp_kses(
							/* translators: 1: plugin name, 2: company link. */
						__( '%1$s is powered by %2$s.', 'darwin-form-handler-for-pardot' ),
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					),
					esc_html( 'Darwin Form Handler for Pardot' ),
					'<a href="' . esc_url( 'https://darwindigital.com' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'Darwin Digital' ) . '</a>'
				);
				?>
			</div>
			<div class="darwin-admin-footer-right">
				v<?php echo esc_html( CF7_PARDOT_VERSION ); ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Enqueue Admin Assets.
 *
 * @param string $hook The current admin page hook.
 */
function cf7_pardot_admin_assets( $hook ) {
	if ( strpos( $hook, 'wpcf7' ) === false && strpos( $hook, 'cf7-pardot-dashboard' ) === false ) {
		return;
	}
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		return;
	}

	wp_enqueue_style(
		'cf7-pardot-admin-css',
		plugin_dir_url( __DIR__ ) . 'public/css/admin.css',
		array(),
		CF7_PARDOT_VERSION
	);
}

/**
 * Add Pardot Panel.
 *
 * @param array $panels Existing panels.
 * @return array Modified panels.
 */
function cf7_pardot_add_panel( $panels ) {
	$panels['pardot-panel'] = array(
		'title'    => esc_html__( 'Pardot Settings', 'darwin-form-handler-for-pardot' ),
		'callback' => 'cf7_pardot_panel_content',
	);

	return $panels;
}

/**
 * Panel Content.
 *
 * @param object $post The contact form object.
 */
function cf7_pardot_panel_content( $post ) {
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		return;
	}
	$url = get_post_meta( $post->id(), '_cf7_pardot_url', true );
	?>

	<div class="cf7-pardot-wrapper">

		<div class="cf7-pardot-panel-header">
			<h2><?php esc_html_e( 'Pardot Integration', 'darwin-form-handler-for-pardot' ); ?></h2>
		</div>

		<fieldset>
			<div class="cf7-pardot-field-group">
				<label><?php esc_html_e( 'Pardot Endpoint URL', 'darwin-form-handler-for-pardot' ); ?></label><br>
				<input type="text" name="cf7_pardot_url"
						value="<?php echo esc_attr( $url ); ?>"
						class="cf7-pardot-url-input" />
				<p class="description">
					<?php esc_html_e( 'Enter the Pardot Form Handler URL here to map your form submissions.', 'darwin-form-handler-for-pardot' ); ?>
				</p>
			</div>
		</fieldset>

	</div>

	<?php
}

/**
 * Save Settings.
 *
 * @param object $post The contact form object.
 */
function cf7_pardot_save_settings( $post ) {
	if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'wpcf7-save-contact-form_' . $post->id() ) ) {
		return;
	}
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		return;
	}

	if ( isset( $_POST['cf7_pardot_url'] ) ) {
		$url = esc_url_raw( wp_unslash( $_POST['cf7_pardot_url'] ) );
		update_post_meta( $post->id(), '_cf7_pardot_url', $url );
	}
}

/**
 * Display submission error notice in the admin area.
 */
function cf7_pardot_show_submission_error_notice() {
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		return;
	}

	$error = get_transient( 'cf7_pardot_submission_error' );
	if ( ! $error || ! is_array( $error ) || empty( $error['code'] ) ) {
		return;
	}

	delete_transient( 'cf7_pardot_submission_error' );
	?>
	<div class="notice notice-error is-dismissible">
		<p>
			<?php
			printf(
				/* translators: %s: details of the Pardot submission failure. */
				esc_html__( 'Darwin Form Handler for Pardot: Last submission to Pardot failed. Error details: %s', 'darwin-form-handler-for-pardot' ),
				esc_html( $error['code'] )
			);
			?>
		</p>
	</div>
	<?php
}
