<?php
/**
 * Tools → Nearmark SEO: the full health report and the shortcode list.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'nearmark_admin_menu' );

/**
 * Add Tools → Nearmark SEO.
 */
function nearmark_admin_menu() {
	add_management_page( __( 'Nearmark SEO', 'nearmark-local-seo' ), __( 'Nearmark SEO', 'nearmark-local-seo' ), 'manage_options', 'nearmark-seo', 'nearmark_admin_page' );
}

add_action( 'admin_enqueue_scripts', 'nearmark_admin_assets' );

/**
 * Admin CSS on the Tools page.
 *
 * @param string $hook Screen hook.
 */
function nearmark_admin_assets( $hook ) {
	if ( 'tools_page_nearmark-seo' === $hook ) {
		wp_enqueue_style( 'nearmark-admin', NEARMARK_URL . 'assets/css/admin.css', array(), NEARMARK_VERSION );
	}
}

/**
 * The Tools page.
 */
function nearmark_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap nearmark-admin">
		<h1><?php esc_html_e( 'Nearmark SEO', 'nearmark-local-seo' ); ?>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'customize.php?autofocus[panel]=nearmark_panel' ) ); ?>"><?php esc_html_e( 'Edit in Customizer', 'nearmark-local-seo' ); ?></a>
		</h1>
		<?php
		/**
		 * Messages at the top of the Tools page (used by Pro for import results).
		 */
		do_action( 'nearmark_tools_notices' );

		nearmark_print_health();
		?>
		<div class="nearmark-tools">
			<div class="card">
				<h2><?php esc_html_e( 'Shortcodes', 'nearmark-local-seo' ); ?></h2>
				<p><code>[nearmark_contact]</code> <?php esc_html_e( 'name, address, towns served, phone and email. Add show="name,phone,hours" to choose.', 'nearmark-local-seo' ); ?></p>
				<p><code>[nearmark_areas]</code> <?php esc_html_e( '"Serving Southbury, Oxford and Newtown, CT"', 'nearmark-local-seo' ); ?></p>
				<p><code>[nearmark_faq]</code> <?php esc_html_e( 'the FAQ, with FAQ schema on that page', 'nearmark-local-seo' ); ?></p>
				<?php do_action( 'nearmark_shortcode_list' ); ?>
				<?php if ( nearmark_opt( 'llms' ) ) : ?>
					<p><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank"><?php esc_html_e( 'View llms.txt', 'nearmark-local-seo' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php
			/**
			 * Extra cards on the Tools page (Pro adds import/export here).
			 */
			do_action( 'nearmark_tools_cards' );
			?>
		</div>
	</div>
	<?php
}

add_action( 'admin_notices', 'nearmark_setup_notice' );

/**
 * One setup reminder on the Dashboard and Plugins screens while the business
 * name or town is missing. Each admin can dismiss it for good.
 */
function nearmark_setup_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ( nearmark_opt( 'name' ) && nearmark_opt( 'city' ) ) || get_user_meta( get_current_user_id(), 'nearmark_setup_dismissed', true ) ) {
		return;
	}
	$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=nearmark_dismiss_setup' ), 'nearmark_dismiss_setup' );
	?>
	<div class="notice notice-info">
		<p>
			<?php esc_html_e( 'Nearmark SEO: add the business name and town so Google and Maps can place this site.', 'nearmark-local-seo' ); ?>
			<a href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=nearmark_business' ) ); ?>"><?php esc_html_e( 'Add business details', 'nearmark-local-seo' ); ?></a>
			&nbsp;·&nbsp;
			<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'nearmark-local-seo' ); ?></a>
		</p>
	</div>
	<?php
}

add_action( 'admin_post_nearmark_dismiss_setup', 'nearmark_dismiss_setup' );

/**
 * Remember that this admin dismissed the setup reminder.
 */
function nearmark_dismiss_setup() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nearmark_dismiss_setup' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'nearmark-local-seo' ) );
	}
	update_user_meta( get_current_user_id(), 'nearmark_setup_dismissed', 1 );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
