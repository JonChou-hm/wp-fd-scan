<?php
/**
 * Admin screens: forms list, new form (AI / templates), builder, entries.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Admin
 */
class Fillnova_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_post_fillnova_form_action', array( __CLASS__, 'form_action' ) );
		add_action( 'admin_post_fillnova_import', array( __CLASS__, 'import_form' ) );
		add_action( 'admin_post_fillnova_bulk', array( __CLASS__, 'bulk_forms' ) );
		add_action( 'admin_post_fillnova_entry_action', array( __CLASS__, 'entry_action' ) );
		add_action( 'admin_post_fillnova_export', array( __CLASS__, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . FILLNOVA_BASENAME, array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public static function cap() {
		return apply_filters( 'fillnova_capability', 'manage_options' );
	}

	/**
	 * Menu icon (SVG data URI).
	 *
	 * @return string
	 */
	protected static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><g fill="#a7aaad"><path d="M24 2C25.6 16 32 22.4 46 24C32 25.6 25.6 32 24 46C22.4 32 16 25.6 2 24C16 22.4 22.4 16 24 2Z"/><rect x="32" y="40" width="30" height="9" rx="4.5"/><rect x="32" y="53" width="19" height="9" rx="4.5"/></g></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Register menu.
	 */
	public static function menu() {
		$brand = fillnova_brand_name();
		$cap   = self::cap();
		add_menu_page( $brand, $brand, $cap, 'fillnova', array( __CLASS__, 'page_forms' ), self::icon(), 26 );
		add_submenu_page( 'fillnova', __( 'All Forms', 'fillnova' ), __( 'All Forms', 'fillnova' ), $cap, 'fillnova', array( __CLASS__, 'page_forms' ) );
		add_submenu_page( 'fillnova', __( 'Add New', 'fillnova' ), __( 'Add New', 'fillnova' ), $cap, 'fillnova-new', array( __CLASS__, 'page_new' ) );
		add_submenu_page( 'fillnova', __( 'Entries', 'fillnova' ), __( 'Entries', 'fillnova' ), $cap, 'fillnova-entries', array( __CLASS__, 'page_entries' ) );
		// Hidden page (no menu item): the form builder.
		$builder = add_submenu_page( '', __( 'Form Builder', 'fillnova' ), '', $cap, 'fillnova-builder', array( __CLASS__, 'page_builder' ) );
		add_action(
			'load-' . $builder,
			function () {
				global $title;
				$title = __( 'Form Builder', 'fillnova' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		);
		do_action( 'fillnova_admin_menu', $cap );
		add_submenu_page( 'fillnova', __( 'Settings', 'fillnova' ), __( 'Settings', 'fillnova' ), $cap, 'fillnova-settings', array( 'Fillnova_Settings', 'page' ) );
		if ( ! fillnova_is_pro() ) {
			add_submenu_page( 'fillnova', __( 'Upgrade to Pro', 'fillnova' ), '<span style="color:#a99bff;font-weight:600">' . esc_html__( 'Upgrade to Pro', 'fillnova' ) . '</span>', $cap, 'fillnova-pro', array( __CLASS__, 'page_pro' ) );
		}
	}

	/**
	 * Keep the Fillnova menu open on the hidden builder page.
	 *
	 * @param string $parent Parent file.
	 * @return string
	 */
	public static function parent_file( $parent ) {
		global $plugin_page, $submenu_file;
		if ( 'fillnova-builder' === $plugin_page ) {
			$submenu_file = 'fillnova'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return 'fillnova';
		}
		return $parent;
	}

	/**
	 * Body class for full-screen builder.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		// Admin-screen detection for enqueueing only; the admin menu cannot carry a nonce. Read-only, no state change.
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 === strpos( $page, 'fillnova' ) ) {
			$classes .= ' fillnova-admin';
		}
		if ( 'fillnova-builder' === $page ) {
			$classes .= ' fillnova-builder-screen folded';
		}
		return $classes;
	}

	/**
	 * Redirect to "Add new" after activation.
	 */
	public static function activation_redirect() {
		if ( get_transient( 'fillnova_activation_redirect' ) ) {
			delete_transient( 'fillnova_activation_redirect' );
			if ( ! isset( $_GET['activate-multi'] ) && ! wp_doing_ajax() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( admin_url( 'admin.php?page=fillnova-new&welcome=1' ) );
				exit;
			}
		}
	}

	/**
	 * Plugin action links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=fillnova-settings' ) ) . '">' . esc_html__( 'Settings', 'fillnova' ) . '</a>' );
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=fillnova-new' ) ) . '">' . esc_html__( 'Create form', 'fillnova' ) . '</a>' );
		if ( ! fillnova_is_pro() ) {
			$links[] = '<a href="' . esc_url( self::pro_url() ) . '" target="_blank" style="color:#087A68;font-weight:600">' . esc_html__( 'Go Pro', 'fillnova' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Pro URL.
	 *
	 * @return string
	 */
	public static function pro_url() {
		return apply_filters( 'fillnova_pro_url', 'https://fillnova.com/pricing/' );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		// Admin-screen detection for enqueueing only; the admin menu cannot carry a nonce. Read-only, no state change.
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $page, 'fillnova' ) ) {
			return;
		}
		wp_enqueue_style( 'fillnova-admin', FILLNOVA_URL . 'assets/css/admin.css', array( 'dashicons' ), fillnova_asset_ver( 'assets/css/admin.css' ) );

		$common = array(
			'rest'      => esc_url_raw( rest_url( Fillnova_REST::NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'adminUrl'  => admin_url( 'admin.php' ),
			'isPro'     => fillnova_is_pro(),
			'proUrl'    => self::pro_url(),
			'imgUrl'    => FILLNOVA_URL . 'assets/img/',
			'ai'        => array(
				'configured' => Fillnova_AI::has_provider(),
				'remaining'  => Fillnova_AI::remaining(),
				'status'     => Fillnova_AI::status(),
				'settings'   => admin_url( 'admin.php?page=fillnova-settings&tab=ai' ),
			),
			'templates' => Fillnova_Templates::catalog(),
		);

		if ( 'fillnova-builder' === $page ) {
			// Read-only: loads the chosen form into the editor for display (like core's post.php?post=). Saving goes through the nonce-protected REST API.
		$form_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$form    = Fillnova_Forms::get( $form_id );
			if ( ! $form ) {
				return;
			}
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'jquery-ui-draggable' );
			wp_enqueue_script( 'fillnova-builder', FILLNOVA_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'wp-i18n' ), fillnova_asset_ver( 'assets/js/builder.js' ), true );
			wp_enqueue_style( 'fillnova-front', FILLNOVA_URL . 'assets/css/fillnova.css', array(), fillnova_asset_ver( 'assets/css/fillnova.css' ) );

			$types = array();
			foreach ( Fillnova_Fields::types() as $key => $t ) {
				$types[ $key ] = array(
					'label'    => $t['label'],
					'icon'     => $t['icon'],
					'group'    => $t['group'],
					'input'    => ! empty( $t['input'] ),
					'locked'   => ! empty( $t['locked'] ),
					'pro'      => ! empty( $t['pro'] ),
					'defaults' => isset( $t['defaults'] ) ? $t['defaults'] : array(),
				);
			}

			wp_localize_script(
				'fillnova-builder',
				'FillnovaBuilderData',
				array_merge(
					$common,
					array(
						'form'      => $form,
						'types'     => $types,
						'groups'    => Fillnova_Fields::groups(),
						'operators' => Fillnova_Logic::operators(),
						'defaults'  => Fillnova_Forms::default_settings(),
						'shareUrl'  => Fillnova_Share::url( $form['id'] ),
						'iframe'    => Fillnova_Share::iframe_code( $form['id'] ),
						'entries'   => admin_url( 'admin.php?page=fillnova-entries&form_id=' . $form['id'] ),
						'back'      => admin_url( 'admin.php?page=fillnova' ),
						'captcha'   => array(
							'recaptcha' => Fillnova_Captcha::ready( 'recaptcha' ),
							'hcaptcha'  => Fillnova_Captcha::ready( 'hcaptcha' ),
							'turnstile' => Fillnova_Captcha::ready( 'turnstile' ),
						),
						'brand'     => fillnova_brand_name(),
					)
				)
			);
			do_action( 'fillnova_builder_enqueue', $form );
			return;
		}

		wp_enqueue_script( 'fillnova-admin', FILLNOVA_URL . 'assets/js/admin.js', array( 'jquery' ), fillnova_asset_ver( 'assets/js/admin.js' ), true );
		wp_localize_script( 'fillnova-admin', 'FillnovaAdminData', $common );
	}

	/**
	 * App bar (logo, sections, AI allowance, upgrade) + page heading.
	 *
	 * @param string $title   Title (empty = no heading row).
	 * @param string $actions Right side HTML for the heading row.
	 */
	public static function header( $title, $actions = '' ) {
		$page  = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'fillnova'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$items = array(
			'fillnova'          => __( 'All Forms', 'fillnova' ),
			'fillnova-entries'  => __( 'Entries', 'fillnova' ),
		);
		if ( class_exists( 'Fillnova_Analytics' ) ) {
			$items['fillnova-analytics'] = __( 'Analytics', 'fillnova' );
		}
		$items['fillnova-settings'] = __( 'Settings', 'fillnova' );
		$items = apply_filters( 'fillnova_appbar_items', $items );
		$active = 'fillnova-new' === $page ? 'fillnova' : $page;
		?>
		<div class="fy-appbar">
			<a class="fy-appbar-brand" href="<?php echo esc_url( admin_url( 'admin.php?page=fillnova' ) ); ?>">
				<span class="fy-logo" aria-hidden="true"></span>
				<span class="fy-brand-name"><?php echo esc_html( fillnova_brand_name() ); ?></span>
				<?php if ( fillnova_is_pro() ) : ?><span class="fy-badge fy-badge-pro">PRO</span><?php endif; ?>
			</a>
			<nav class="fy-appbar-nav" aria-label="<?php esc_attr_e( 'Fillnova sections', 'fillnova' ); ?>">
				<?php foreach ( $items as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"<?php echo $slug === $active ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="fy-appbar-right">
				<?php if ( in_array( $page, array( 'fillnova', 'fillnova-new' ), true ) ) : ?>
					<span class="fy-ai-pill" id="fy-ai-pill" hidden></span>
				<?php endif; ?>
				<?php if ( ! fillnova_is_pro() ) : ?>
					<a class="fy-btn fy-btn-upgrade" href="<?php echo esc_url( self::pro_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to Pro', 'fillnova' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( '' !== $title ) : ?>
			<div class="fy-pagehead">
				<h1><?php echo esc_html( $title ); ?></h1>
				<div class="fy-header-actions"><?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Inline SVG icons for the list UI.
	 *
	 * @param string $name Icon.
	 * @return string
	 */
	public static function svg( $name ) {
		$paths = array(
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'upload'   => '<path d="M12 16V4m0 0-4 4m4-4 4 4"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
			'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a1 1 0 0 1 1-1h10"/>',
			'dots'     => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
			'pencil'   => '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/>',
			'dup'      => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M4 16V5a1 1 0 0 1 1-1h11"/>',
			'code'     => '<path d="m8 8-4 4 4 4m8-8 4 4-4 4m-2-10-4 12"/>',
			'download' => '<path d="M12 4v12m0 0-4-4m4 4 4-4"/><path d="M4 20h16"/>',
			'trash'    => '<path d="M4 7h16M10 11v6m4-6v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M9 7V4h6v3"/>',
			'doc'      => '<path d="M7 3h7l5 5v12a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M9 12h6M9 16h6M14 3v5h5"/>',
			'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
			'arrow'    => '<path d="M15 6l-6 6 6 6"/>',
			'layers'   => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
			'wand'     => '<path d="m4 20 10-10m2-6v3m0 4v3m-3.5-5h3m4 0h3M18 4l-1 1m-3 3-1 1"/>',
			'filter'   => '<path d="M4 6h16M7 12h10M10 18h4"/>',
		);
		return '<svg class="fy-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
	}

	/**
	 * Forms list page.
	 */
	public static function page_forms() {
		$forms  = Fillnova_Forms::all();
		// Read-only list filter for display only (like core's ?post_status=). No state change here; every form action (duplicate/delete/export/bulk) is nonce- and capability-checked in form_action()/bulk_forms().
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$total  = count( $forms );
		$forms  = array_filter(
			$forms,
			function ( $p ) use ( $search, $filter ) {
				if ( $search && false === stripos( $p->post_title, $search ) && (string) $p->ID !== $search ) {
					return false;
				}
				return ! $filter || $p->post_status === $filter;
			}
		);
		$new_url = admin_url( 'admin.php?page=fillnova-new' );
		?>
		<div class="wrap fy-wrap fy-wrap-list">
			<?php self::header( '' ); ?>
			<?php self::notices(); ?>

			<?php if ( 0 === $total ) : ?>
				<div class="fy-empty">
					<div class="fy-empty-art" aria-hidden="true"></div>
					<h2><?php esc_html_e( 'Create your first form', 'fillnova' ); ?></h2>
					<p><?php esc_html_e( 'Start from a template, a blank form, or describe it and let AI build it.', 'fillnova' ); ?></p>
					<a class="fy-btn fy-btn-primary fy-btn-lg" href="<?php echo esc_url( $new_url ); ?>"><?php echo self::svg( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Create New', 'fillnova' ); ?></a>
				</div>
			<?php else : ?>
			<div class="fy-listcard">
				<div class="fy-listbar">
					<div class="fy-listbar-left">
						<h1 class="fy-list-title"><?php esc_html_e( 'All Forms', 'fillnova' ); ?></h1>
						<span class="fy-list-count">
							<?php
							/* translators: %d: number of forms */
							echo esc_html( sprintf( _n( '%d form', '%d forms', $total, 'fillnova' ), $total ) );
							?>
						</span>
					</div>
					<form method="get" class="fy-listbar-right">
						<input type="hidden" name="page" value="fillnova" />
						<label class="fy-search-pill">
							<?php echo self::svg( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="screen-reader-text"><?php esc_html_e( 'Search forms', 'fillnova' ); ?></span>
							<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search forms', 'fillnova' ); ?>" />
						</label>
						<label class="screen-reader-text" for="fy-status-filter"><?php esc_html_e( 'Status', 'fillnova' ); ?></label>
						<select id="fy-status-filter" name="status" class="fy-select" onchange="this.form.submit()">
							<option value=""><?php esc_html_e( 'All forms', 'fillnova' ); ?></option>
							<option value="publish" <?php selected( $filter, 'publish' ); ?>><?php esc_html_e( 'Published', 'fillnova' ); ?></option>
							<option value="draft" <?php selected( $filter, 'draft' ); ?>><?php esc_html_e( 'Draft', 'fillnova' ); ?></option>
						</select>
						<button type="button" class="fy-btn" id="fy-import-btn"><?php echo self::svg( 'upload' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Import', 'fillnova' ); ?></button>
						<a class="fy-btn fy-btn-primary" href="<?php echo esc_url( $new_url ); ?>"><?php echo self::svg( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Create New', 'fillnova' ); ?></a>
					</form>
				</div>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="fy-import-form" hidden>
					<?php wp_nonce_field( 'fillnova_import' ); ?>
					<input type="hidden" name="action" value="fillnova_import" />
					<input type="file" name="file" accept=".json,application/json" id="fy-import-file" />
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="fy-bulk-form">
					<?php wp_nonce_field( 'fillnova_bulk' ); ?>
					<input type="hidden" name="action" value="fillnova_bulk" />
					<input type="hidden" name="do" value="" id="fy-bulk-do" />
					<table class="fy-table fy-forms-table">
						<thead>
							<tr class="fy-head-row">
								<th class="fy-col-check"><input type="checkbox" class="fy-check-all" aria-label="<?php esc_attr_e( 'Select all forms', 'fillnova' ); ?>" /></th>
								<th><?php esc_html_e( 'Name', 'fillnova' ); ?></th>
								<th><?php esc_html_e( 'Shortcode', 'fillnova' ); ?></th>
								<th><?php esc_html_e( 'Entries', 'fillnova' ); ?></th>
								<th><?php esc_html_e( 'Created by', 'fillnova' ); ?></th>
								<th><?php esc_html_e( 'Updated', 'fillnova' ); ?></th>
								<th><?php esc_html_e( 'Status', 'fillnova' ); ?></th>
								<th class="fy-col-more"><span class="screen-reader-text"><?php esc_html_e( 'More', 'fillnova' ); ?></span><?php esc_html_e( 'More', 'fillnova' ); ?></th>
							</tr>
							<tr class="fy-bulk-row" hidden>
								<th class="fy-col-check"><input type="checkbox" class="fy-check-all" checked="checked" aria-label="<?php esc_attr_e( 'Select all forms', 'fillnova' ); ?>" /></th>
								<th colspan="7">
									<div class="fy-bulkbar">
										<span class="fy-bulk-menu">
											<button type="button" class="fy-btn fy-btn-sm" data-menu="bulk-status"><span class="fy-toggle-mini"></span><?php esc_html_e( 'Status', 'fillnova' ); ?></button>
											<span class="fy-menu" data-menu-id="bulk-status" hidden>
												<button type="button" class="fy-bulk-do" data-do="publish"><?php esc_html_e( 'Publish', 'fillnova' ); ?></button>
												<button type="button" class="fy-bulk-do" data-do="draft"><?php esc_html_e( 'Set to draft', 'fillnova' ); ?></button>
											</span>
										</span>
										<button type="button" class="fy-btn fy-btn-sm fy-bulk-do" data-do="delete" data-confirm-bulk="<?php esc_attr_e( 'Delete the selected forms and all their entries? This cannot be undone.', 'fillnova' ); ?>"><?php echo self::svg( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Delete', 'fillnova' ); ?></button>
										<span class="fy-bulk-count"></span>
										<button type="button" class="fy-linkbtn fy-bulk-clear"><?php esc_html_e( 'Clear selection', 'fillnova' ); ?></button>
									</div>
								</th>
							</tr>
						</thead>
						<tbody>
						<?php if ( ! $forms ) : ?>
							<tr><td colspan="8" class="fy-muted fy-noresults"><?php esc_html_e( 'No forms match your search.', 'fillnova' ); ?></td></tr>
						<?php endif; ?>
						<?php
						foreach ( $forms as $p ) :
							$edit    = admin_url( 'admin.php?page=fillnova-builder&id=' . $p->ID );
							$count   = Fillnova_Entries::count( $p->ID );
							$unread  = Fillnova_Entries::count( $p->ID, 'unread' );
							$author  = get_userdata( $p->post_author );
							$updated = strtotime( $p->post_modified_gmt . ' UTC' );
							$created = strtotime( $p->post_date_gmt . ' UTC' );
							$live    = 'publish' === $p->post_status;
							$action  = function ( $do ) use ( $p ) {
								return wp_nonce_url( admin_url( 'admin-post.php?action=fillnova_form_action&do=' . $do . '&id=' . $p->ID ), 'fillnova_form_' . $p->ID );
							};
							$short   = '[fillnova id="' . $p->ID . '"]';
							?>
							<tr data-id="<?php echo esc_attr( $p->ID ); ?>">
								<td class="fy-col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $p->ID ); ?>" class="fy-check" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: form title */ __( 'Select %s', 'fillnova' ), $p->post_title ) ); ?>" /></td>
								<td class="fy-col-name">
									<span class="fy-form-ico" aria-hidden="true"><?php echo self::svg( 'doc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<span class="fy-form-meta">
										<a class="fy-form-title" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $p->post_title ); ?></a>
										<span class="fy-form-sub">
											<?php
											/* translators: 1: form ID, 2: date */
											echo esc_html( sprintf( __( 'ID #%1$d · Created: %2$s', 'fillnova' ), $p->ID, wp_date( get_option( 'date_format' ), $created ) ) );
											?>
										</span>
										<span class="fy-row-links">
											<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'fillnova' ); ?></a>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=fillnova-entries&form_id=' . $p->ID ) ); ?>"><?php esc_html_e( 'Entries', 'fillnova' ); ?></a>
											<a href="<?php echo esc_url( add_query_arg( 'preview', 1, Fillnova_Share::url( $p->ID ) ) ); ?>" target="_blank"><?php esc_html_e( 'Preview', 'fillnova' ); ?></a>
										</span>
									</span>
								</td>
								<td><button type="button" class="fy-copy fy-shortcode" data-copy="<?php echo esc_attr( $short ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'fillnova' ); ?>"><code><?php echo esc_html( $short ); ?></code><?php echo self::svg( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=fillnova-entries&form_id=' . $p->ID ) ); ?>" class="fy-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></a>
									<?php if ( $unread ) : ?><span class="fy-badge fy-badge-new"><?php echo esc_html( $unread ); ?> <?php esc_html_e( 'new', 'fillnova' ); ?></span><?php endif; ?>
								</td>
								<td><?php echo esc_html( $author ? $author->display_name : '—' ); ?></td>
								<td class="fy-col-date"><?php echo esc_html( wp_date( get_option( 'date_format' ), $updated ) ); ?><small><?php echo esc_html( wp_date( get_option( 'time_format' ), $updated ) ); ?></small></td>
								<td>
									<label class="fy-tgl">
										<input type="checkbox" class="fy-status-toggle" data-id="<?php echo esc_attr( $p->ID ); ?>" <?php checked( $live ); ?> />
										<span class="fy-tgl-ui" aria-hidden="true"></span>
										<span class="fy-tgl-label"><?php echo $live ? esc_html__( 'Published', 'fillnova' ) : esc_html__( 'Draft', 'fillnova' ); ?></span>
									</label>
								</td>
								<td class="fy-col-more">
									<button type="button" class="fy-iconbtn" data-menu="row-<?php echo esc_attr( $p->ID ); ?>" aria-haspopup="true" aria-label="<?php esc_attr_e( 'More actions', 'fillnova' ); ?>"><?php echo self::svg( 'dots' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									<span class="fy-menu fy-menu-right" data-menu-id="row-<?php echo esc_attr( $p->ID ); ?>" hidden>
										<button type="button" class="fy-rename" data-id="<?php echo esc_attr( $p->ID ); ?>" data-title="<?php echo esc_attr( $p->post_title ); ?>"><?php echo self::svg( 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Rename', 'fillnova' ); ?></button>
										<a href="<?php echo esc_url( $action( 'duplicate' ) ); ?>"><?php echo self::svg( 'dup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Duplicate', 'fillnova' ); ?></a>
										<button type="button" class="fy-embed" data-short="<?php echo esc_attr( $short ); ?>" data-link="<?php echo esc_attr( Fillnova_Share::url( $p->ID ) ); ?>" data-iframe="<?php echo esc_attr( Fillnova_Share::iframe_code( $p->ID ) ); ?>"><?php echo self::svg( 'code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Get embed code', 'fillnova' ); ?></button>
										<span class="fy-menu-sep"></span>
										<a href="<?php echo esc_url( $action( 'export' ) ); ?>"><?php echo self::svg( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Export', 'fillnova' ); ?></a>
										<span class="fy-menu-sep"></span>
										<a class="fy-danger" href="<?php echo esc_url( $action( 'delete' ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this form and all its entries? This cannot be undone.', 'fillnova' ); ?>"><?php echo self::svg( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Delete', 'fillnova' ); ?></a>
									</span>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</form>
			</div>
			<?php endif; ?>
		</div>

		<div class="fy-modal" id="fy-embed-modal" hidden>
			<div class="fy-modal-card" role="dialog" aria-modal="true" aria-labelledby="fy-embed-title">
				<button type="button" class="fy-modal-x" aria-label="<?php esc_attr_e( 'Close', 'fillnova' ); ?>">&times;</button>
				<h2 id="fy-embed-title"><?php esc_html_e( 'Embed this form', 'fillnova' ); ?></h2>
				<p class="fy-muted"><?php esc_html_e( 'Use the shortcode or the Fillnova block in WordPress, the direct link anywhere, or the iFrame on other websites.', 'fillnova' ); ?></p>
				<?php
				foreach ( array(
					'short'  => __( 'Shortcode', 'fillnova' ),
					'link'   => __( 'Direct link', 'fillnova' ),
					'iframe' => __( 'iFrame embed (other websites)', 'fillnova' ),
				) as $k => $label ) :
					?>
					<label class="fy-embed-row"><span><?php echo esc_html( $label ); ?></span>
						<span class="fy-embed-field"><textarea readonly rows="<?php echo 'iframe' === $k ? 3 : 1; ?>" data-embed="<?php echo esc_attr( $k ); ?>"></textarea><button type="button" class="fy-btn fy-btn-sm fy-embed-copy"><?php esc_html_e( 'Copy', 'fillnova' ); ?></button></span>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="fy-modal" id="fy-rename-modal" hidden>
			<div class="fy-modal-card fy-modal-sm" role="dialog" aria-modal="true" aria-labelledby="fy-rename-title">
				<button type="button" class="fy-modal-x" aria-label="<?php esc_attr_e( 'Close', 'fillnova' ); ?>">&times;</button>
				<h2 id="fy-rename-title"><?php esc_html_e( 'Rename form', 'fillnova' ); ?></h2>
				<input type="text" class="fy-input" id="fy-rename-input" maxlength="200" />
				<div class="fy-modal-actions"><button type="button" class="fy-btn fy-modal-cancel"><?php esc_html_e( 'Cancel', 'fillnova' ); ?></button><button type="button" class="fy-btn fy-btn-primary" id="fy-rename-save"><?php esc_html_e( 'Save', 'fillnova' ); ?></button></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Admin notices from query args.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['fy_msg'] ) ? sanitize_key( $_GET['fy_msg'] ) : '';
		$map = array(
			'deleted'    => __( 'Deleted.', 'fillnova' ),
			'duplicated' => __( 'Form duplicated.', 'fillnova' ),
			'updated'    => __( 'Updated.', 'fillnova' ),
			'saved'      => __( 'Settings saved.', 'fillnova' ),
			'imported'   => __( 'Form imported.', 'fillnova' ),
			'badimport'  => __( 'That file is not a Fillnova form export.', 'fillnova' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			$bad = 'badimport' === $msg;
			echo '<div class="fy-notice ' . ( $bad ? 'fy-notice-error' : 'fy-notice-success' ) . '"><span class="dashicons dashicons-' . ( $bad ? 'warning' : 'yes-alt' ) . '"></span>' . esc_html( $map[ $msg ] ) . '</div>';
		}
	}

	/**
	 * New form page: choose Blank / Template / AI, then the template library or the AI prompt.
	 */
	public static function page_new() {
		$welcome = ! empty( $_GET['welcome'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$catalog = Fillnova_Templates::catalog();
		$counts  = array();
		foreach ( $catalog as $t ) {
			$counts[ $t['category'] ] = isset( $counts[ $t['category'] ] ) ? $counts[ $t['category'] ] + 1 : 1;
		}
		$cat_icons = array(
			'business'     => 'building',
			'marketing'    => 'megaphone',
			'feedback'     => 'chart-bar',
			'registration' => 'id',
			'events'       => 'calendar-alt',
			'hr'           => 'portfolio',
			'education'    => 'welcome-learn-more',
			'health'       => 'heart',
			'nonprofit'    => 'groups',
			'support'      => 'sos',
			'quiz'         => 'awards',
			'payment'      => 'cart',
			'calculator'   => 'calculator',
		);
		?>
		<div class="wrap fy-wrap fy-wrap-new">
			<?php self::header( '' ); ?>

			<!-- Step 1: choose how to start -->
			<section class="fy-view fy-view-start" data-view="start" aria-labelledby="fy-start-title">
				<p class="fy-step-label"><?php esc_html_e( 'Create a new form', 'fillnova' ); ?></p>
				<h1 id="fy-start-title" class="fy-start-title"><?php echo $welcome ? esc_html__( 'Welcome! How do you want to start?', 'fillnova' ) : esc_html__( 'How do you want to start?', 'fillnova' ); ?></h1>
				<p class="fy-start-sub"><?php esc_html_e( 'Pick one – you can change everything later in the builder.', 'fillnova' ); ?></p>
				<div class="fy-start-grid">
					<button type="button" class="fy-start-card" data-start="templates">
						<span class="fy-start-art is-tpl" aria-hidden="true"><span class="fy-start-tile"><?php echo self::svg( 'layers' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
						<strong><?php esc_html_e( 'Use a Template', 'fillnova' ); ?></strong>
						<span>
							<?php
							/* translators: %d: number of templates */
							echo esc_html( sprintf( __( 'Pick one of %d ready-made templates and customize it.', 'fillnova' ), count( $catalog ) ) );
							?>
						</span>
					</button>
					<button type="button" class="fy-start-card" data-start="blank">
						<span class="fy-start-art is-blank" aria-hidden="true"><span class="fy-start-tile"><?php echo self::svg( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
						<strong><?php esc_html_e( 'Blank Form', 'fillnova' ); ?></strong>
						<span><?php esc_html_e( 'Begin with a blank form and build it your way.', 'fillnova' ); ?></span>
					</button>
					<button type="button" class="fy-start-card is-ai" data-start="ai">
						<span class="fy-start-art is-ai" aria-hidden="true"><span class="fy-start-tile"><?php echo self::svg( 'wand' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
						<strong><?php esc_html_e( 'Create with AI', 'fillnova' ); ?></strong>
						<span><?php esc_html_e( 'Describe it and Fillnova AI will build it for you.', 'fillnova' ); ?></span>
						<em class="fy-start-quota" id="fy-start-quota"></em>
					</button>
				</div>
			</section>

			<!-- Template library -->
			<section class="fy-view fy-view-library" data-view="templates" hidden>
				<aside class="fy-lib-side">
					<button type="button" class="fy-lib-back" data-go="start"><?php echo self::svg( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Template Library', 'fillnova' ); ?></button>
					<p class="fy-lib-intro"><?php esc_html_e( 'Look through our ready-made templates to get started faster.', 'fillnova' ); ?></p>
					<nav class="fy-lib-cats" aria-label="<?php esc_attr_e( 'Template categories', 'fillnova' ); ?>">
						<button type="button" class="fy-lib-cat is-active" data-cat="all"><span class="dashicons dashicons-screenoptions"></span><span><?php esc_html_e( 'All Templates', 'fillnova' ); ?></span><em><?php echo (int) count( $catalog ); ?></em></button>
						<?php foreach ( Fillnova_Templates::categories() as $slug => $label ) : ?>
							<?php
							if ( empty( $counts[ $slug ] ) ) {
								continue;
							}
							?>
							<button type="button" class="fy-lib-cat" data-cat="<?php echo esc_attr( $slug ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( isset( $cat_icons[ $slug ] ) ? $cat_icons[ $slug ] : 'category' ); ?>"></span><span><?php echo esc_html( $label ); ?></span><em><?php echo (int) $counts[ $slug ]; ?></em></button>
						<?php endforeach; ?>
					</nav>
				</aside>
				<div class="fy-lib-main">
					<div class="fy-lib-head">
						<div>
							<h1 class="fy-lib-title" id="fy-lib-title"><?php esc_html_e( 'All Templates', 'fillnova' ); ?></h1>
							<p class="fy-muted"><?php esc_html_e( 'Choose a template to speed up creating your form.', 'fillnova' ); ?></p>
						</div>
						<label class="fy-search-pill fy-lib-search">
							<?php echo self::svg( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="screen-reader-text"><?php esc_html_e( 'Search templates', 'fillnova' ); ?></span>
							<input type="search" id="fy-lib-search" placeholder="<?php esc_attr_e( 'Search templates', 'fillnova' ); ?>" />
						</label>
					</div>
					<div class="fy-lib-grid" id="fy-lib-grid">
						<button type="button" class="fy-lib-card fy-lib-blank fy-tpl-blank" data-template="">
							<span class="fy-lib-thumb is-blank"><span class="fy-start-tile"><?php echo self::svg( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
							<span class="fy-lib-info"><strong><?php esc_html_e( 'Blank form', 'fillnova' ); ?></strong><em><?php esc_html_e( 'Start from scratch', 'fillnova' ); ?></em></span>
						</button>
					</div>
					<p class="fy-lib-empty fy-muted" id="fy-lib-empty" hidden><?php esc_html_e( 'No templates found. Try another word – or describe the form and let AI build it.', 'fillnova' ); ?> <button type="button" class="fy-linkbtn" data-go="ai"><?php esc_html_e( 'Create with AI', 'fillnova' ); ?></button></p>
				</div>
			</section>

			<!-- AI -->
			<section class="fy-view fy-view-ai" data-view="ai" hidden>
				<button type="button" class="fy-lib-back fy-ai-back" data-go="start"><?php echo self::svg( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Back', 'fillnova' ); ?></button>
				<div class="fy-ai-hero" id="fy-ai-hero">
					<div class="fy-ai-meter" id="fy-ai-meter" aria-live="polite"></div>
					<div class="fy-ai-hero-inner">
						<span class="fy-chip"><span class="dashicons dashicons-superhero-alt"></span> <?php esc_html_e( 'AI Form Builder', 'fillnova' ); ?></span>
						<h2><?php echo $welcome ? esc_html__( 'Welcome! What form do you need today?', 'fillnova' ) : esc_html__( 'Describe it. Get the form.', 'fillnova' ); ?></h2>
						<p><?php esc_html_e( 'Write it in your own words — the fields, the steps, anything special. AI designs a professional, ready-to-publish form with validation and smart logic.', 'fillnova' ); ?></p>
						<div class="fy-ai-box" id="fy-ai-box">
							<textarea id="fy-ai-prompt" rows="3" maxlength="2000" placeholder="<?php esc_attr_e( 'e.g. A booking form for my dental clinic with name, phone, preferred date & time, type of treatment, and a note. Ask if they are a new patient and if yes, ask for their insurance provider.', 'fillnova' ); ?>"></textarea>
							<div class="fy-ai-box-foot">
								<div class="fy-ai-options">
									<label><?php esc_html_e( 'Style', 'fillnova' ); ?>
										<select id="fy-ai-mode">
											<option value="auto" selected="selected"><?php esc_html_e( 'Let AI decide', 'fillnova' ); ?></option>
											<option value="standard"><?php esc_html_e( 'Classic form', 'fillnova' ); ?></option>
											<option value="multistep"><?php esc_html_e( 'Multi-step', 'fillnova' ); ?></option>
											<option value="conversational"><?php esc_html_e( 'Conversational', 'fillnova' ); ?></option>
										</select>
									</label>
									<label><?php esc_html_e( 'Language', 'fillnova' ); ?>
										<input type="text" id="fy-ai-lang" placeholder="<?php esc_attr_e( 'Auto', 'fillnova' ); ?>" />
									</label>
								</div>
								<button type="button" class="fy-btn fy-btn-ai fy-btn-lg" id="fy-ai-generate"><span class="dashicons dashicons-superhero-alt"></span><?php esc_html_e( 'Generate form', 'fillnova' ); ?></button>
							</div>
						</div>
						<div class="fy-ai-examples">
							<?php
							$examples = array(
								__( 'Job application with CV upload in 3 steps', 'fillnova' ),
								__( 'Customer satisfaction survey with ratings', 'fillnova' ),
								__( 'Conversational lead form for a web design agency', 'fillnova' ),
								__( 'Wedding RSVP with meal choice and plus-one', 'fillnova' ),
								__( 'Restaurant table reservation', 'fillnova' ),
							);
							foreach ( $examples as $ex ) {
								echo '<button type="button" class="fy-example">' . esc_html( $ex ) . '</button>';
							}
							?>
						</div>
						<div class="fy-ai-status" id="fy-ai-status"></div>
					</div>
				</div>
			</section>
		</div>

		<div class="fy-modal" id="fy-tpl-modal" hidden>
			<div class="fy-modal-card fy-modal-lg" role="dialog" aria-modal="true" aria-labelledby="fy-tpl-modal-title">
				<button type="button" class="fy-modal-x" aria-label="<?php esc_attr_e( 'Close', 'fillnova' ); ?>">&times;</button>
				<div class="fy-tplm-head">
					<div><h2 id="fy-tpl-modal-title"></h2><p class="fy-muted" id="fy-tpl-modal-desc"></p></div>
					<button type="button" class="fy-btn fy-btn-primary" id="fy-tpl-modal-use"><?php esc_html_e( 'Use this template', 'fillnova' ); ?></button>
				</div>
				<div class="fy-tplm-body" id="fy-tpl-modal-body"></div>
			</div>
		</div>
		<div class="fy-overlay" id="fy-overlay" hidden>
			<div class="fy-overlay-card">
				<div class="fy-spinner-ai"><span></span><span></span><span></span></div>
				<h3 id="fy-overlay-title"><?php esc_html_e( 'Designing your form…', 'fillnova' ); ?></h3>
				<p id="fy-overlay-text"><?php esc_html_e( 'Choosing the right fields, validation and layout.', 'fillnova' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Builder page.
	 */
	public static function page_builder() {
		// Read-only: loads the chosen form into the editor for display (like core's post.php?post=). Saving goes through the nonce-protected REST API.
		$form_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! Fillnova_Forms::get( $form_id ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Form not found.', 'fillnova' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=fillnova-new' ) ) . '">' . esc_html__( 'Create a new form', 'fillnova' ) . '</a></p></div>';
			return;
		}
		echo '<div id="fillnova-builder" class="fyb"><div class="fyb-loading"><div class="fy-spinner-ai"><span></span><span></span><span></span></div></div></div>';
	}

	/**
	 * Entries page (list or single).
	 */
	public static function page_entries() {
		// Read-only routing: which entry to display. The only state change (marking it
		// read) is nonce-verified in page_entry(); all entry actions use entry_action().
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $entry_id ) {
			self::page_entry( $entry_id );
			return;
		}
		$table = new Fillnova_Entries_Table();
		$table->prepare_items();
		$form_id = $table->form_id;
		$export  = $form_id ? '<a class="fy-btn" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fillnova_export&form_id=' . $form_id ), 'fillnova_export' ) ) . '"><span class="dashicons dashicons-download"></span>' . esc_html__( 'Export CSV', 'fillnova' ) . '</a>' : '';
		?>
		<div class="wrap fy-wrap">
			<?php self::header( __( 'Entries', 'fillnova' ), $export ); ?>
			<?php self::notices(); ?>
			<form method="get" class="fy-entries-form">
				<input type="hidden" name="page" value="fillnova-entries" />
				<?php $table->views(); ?>
				<?php $table->search_box( __( 'Search entries', 'fillnova' ), 'fillnova-entries' ); ?>
				<div class="fy-card fy-table-card"><?php $table->display(); ?></div>
			</form>
		</div>
		<?php
	}

	/**
	 * Single entry view.
	 *
	 * @param int $entry_id Entry ID.
	 */
	protected static function page_entry( $entry_id ) {
		$entry = Fillnova_Entries::get( $entry_id );
		if ( ! $entry ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Entry not found.', 'fillnova' ) . '</p></div>';
			return;
		}
		// Marking an entry read is a state change, so it only happens on an explicit,
		// nonce-verified view (the "View" link), never on a forgeable bare request.
		$view_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( 'unread' === $entry['status'] && current_user_can( self::cap() ) && wp_verify_nonce( $view_nonce, 'fillnova_view_entry_' . $entry_id ) ) {
			Fillnova_Entries::update( $entry_id, array( 'status' => 'read' ) );
		}
		$form   = Fillnova_Forms::get( $entry['form_id'] );
		$fields = $form ? $form['fields'] : array();
		$back   = admin_url( 'admin.php?page=fillnova-entries&form_id=' . $entry['form_id'] );
		$act    = function ( $do ) use ( $entry_id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=fillnova_entry_action&do=' . $do . '&entry=' . $entry_id ), 'fillnova_entry_' . $entry_id );
		};
		/* translators: %d: entry id */
		$title = sprintf( __( 'Entry #%d', 'fillnova' ), $entry_id );
		?>
		<div class="wrap fy-wrap">
			<?php self::header( $title, '<a class="fy-btn" href="' . esc_url( $back ) . '"><span class="dashicons dashicons-arrow-left-alt2"></span>' . esc_html__( 'Back to entries', 'fillnova' ) . '</a>' ); ?>
			<div class="fy-entry-layout">
				<div class="fy-card fy-entry-main">
					<h2 class="fy-card-title"><?php echo esc_html( $form ? $form['title'] : __( '(deleted form)', 'fillnova' ) ); ?></h2>
					<dl class="fy-entry-fields">
						<?php
						$shown = array();
						foreach ( $fields as $f ) {
							if ( ! array_key_exists( $f['id'], $entry['data'] ) ) {
								continue;
							}
							$shown[] = $f['id'];
							$value   = $entry['data'][ $f['id'] ];
							echo '<dt>' . esc_html( isset( $f['label'] ) ? $f['label'] : $f['id'] ) . '</dt><dd>';
							echo self::entry_value_html( $f, $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '</dd>';
						}
						foreach ( $entry['data'] as $k => $v ) {
							if ( in_array( $k, $shown, true ) ) {
								continue;
							}
							echo '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( fillnova_value_to_string( $v ) ) . '</dd>';
						}
						?>
					</dl>
					<?php do_action( 'fillnova_entry_view_after_fields', $entry, $form ); ?>
				</div>
				<aside class="fy-entry-side">
					<div class="fy-card">
						<h3 class="fy-card-title"><?php esc_html_e( 'Details', 'fillnova' ); ?></h3>
						<ul class="fy-meta">
							<li><span><?php esc_html_e( 'Submitted', 'fillnova' ); ?></span><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['created_at'] ) ); ?></li>
							<li><span><?php esc_html_e( 'Status', 'fillnova' ); ?></span><?php echo esc_html( ucfirst( $entry['status'] ) ); ?></li>
							<?php if ( $entry['user_id'] ) : $u = get_userdata( $entry['user_id'] ); ?>
								<li><span><?php esc_html_e( 'User', 'fillnova' ); ?></span><?php echo esc_html( $u ? $u->display_name : '#' . $entry['user_id'] ); ?></li>
							<?php endif; ?>
							<?php if ( $entry['ip'] ) : ?><li><span>IP</span><?php echo esc_html( $entry['ip'] ); ?></li><?php endif; ?>
							<?php if ( $entry['source_url'] ) : ?><li><span><?php esc_html_e( 'Page', 'fillnova' ); ?></span><a href="<?php echo esc_url( $entry['source_url'] ); ?>" target="_blank"><?php echo esc_html( wp_parse_url( $entry['source_url'], PHP_URL_PATH ) ? wp_parse_url( $entry['source_url'], PHP_URL_PATH ) : '/' ); ?></a></li><?php endif; ?>
							<?php do_action( 'fillnova_entry_meta_list', $entry ); ?>
						</ul>
						<div class="fy-entry-actions">
							<a class="fy-btn fy-btn-sm" href="<?php echo esc_url( $act( $entry['starred'] ? 'unstar' : 'star' ) ); ?>"><span class="dashicons dashicons-star-<?php echo $entry['starred'] ? 'filled' : 'empty'; ?>"></span><?php echo $entry['starred'] ? esc_html__( 'Unstar', 'fillnova' ) : esc_html__( 'Star', 'fillnova' ); ?></a>
							<a class="fy-btn fy-btn-sm" href="<?php echo esc_url( $act( 'unread' ) ); ?>"><?php esc_html_e( 'Mark unread', 'fillnova' ); ?></a>
							<a class="fy-btn fy-btn-sm fy-btn-danger" href="<?php echo esc_url( $act( 'delete' ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this entry permanently?', 'fillnova' ); ?>"><?php esc_html_e( 'Delete', 'fillnova' ); ?></a>
						</div>
					</div>
					<?php do_action( 'fillnova_entry_sidebar', $entry, $form ); ?>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Entry value HTML.
	 *
	 * @param array $f     Field.
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function entry_value_html( $f, $value ) {
		$custom = apply_filters( 'fillnova_entry_value_html', null, $f, $value );
		if ( null !== $custom ) {
			return $custom;
		}
		if ( 'file' === $f['type'] && is_array( $value ) ) {
			$out = '<ul class="fy-files">';
			foreach ( $value as $url ) {
				$is_img = preg_match( '/\.(jpe?g|png|gif|webp)$/i', $url );
				$out   .= '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . ( $is_img ? '<img src="' . esc_url( $url ) . '" alt="" />' : '<span class="dashicons dashicons-media-default"></span>' ) . esc_html( basename( $url ) ) . '</a></li>';
			}
			return $out . '</ul>';
		}
		if ( 'rating' === $f['type'] && '' !== (string) $value ) {
			$stars = ! empty( $f['stars'] ) ? (int) $f['stars'] : 5;
			return '<span class="fy-stars">' . str_repeat( '★', (int) $value ) . '<span>' . str_repeat( '★', max( 0, $stars - (int) $value ) ) . '</span></span>';
		}
		$text = Fillnova_Notifications::format_value( $f, $value );
		if ( '' === $text ) {
			return '<span class="fy-muted">—</span>';
		}
		if ( 'email' === $f['type'] ) {
			return '<a href="mailto:' . esc_attr( $text ) . '">' . esc_html( $text ) . '</a>';
		}
		if ( 'url' === $f['type'] ) {
			return '<a href="' . esc_url( $text ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
		}
		return nl2br( esc_html( $text ) );
	}

	/**
	 * Upgrade page.
	 */
	public static function page_pro() {
		$img    = FILLNOVA_URL . 'assets/img/cards/';
		$groups = array(
			array(
				'calendar-alt',
				__( 'Bookings & appointments', 'fillnova' ),
				array(
					__( 'Live calendar with only free dates and times', 'fillnova' ),
					__( 'Approve or decline with one click', 'fillnova' ),
					__( 'Customer emails with a link to view or cancel', 'fillnova' ),
					__( 'Calendar sync with Airbnb, Booking.com & Google', 'fillnova' ),
				),
			),
			array(
				'smartphone',
				__( 'Instant alerts', 'fillnova' ),
				array(
					__( 'Every entry to WhatsApp and Telegram', 'fillnova' ),
					__( 'SMS alerts to you and your team', 'fillnova' ),
					__( 'Your own message with smart tags', 'fillnova' ),
					__( 'Booking date and status in the first line', 'fillnova' ),
				),
			),
			array(
				'money-alt',
				__( 'Payments & prices', 'fillnova' ),
				array(
					__( 'Stripe & PayPal, Apple Pay and Google Pay', 'fillnova' ),
					__( 'Price cards with fees and a live total', 'fillnova' ),
					__( 'Calculations, quotes and order forms', 'fillnova' ),
					__( 'Discounts for longer stays and spin-to-win coupons', 'fillnova' ),
				),
			),
			array(
				'megaphone',
				__( 'Grow your leads', 'fillnova' ),
				array(
					__( 'Popups, banners and spin to win', 'fillnova' ),
					__( 'Save & continue and partial entries', 'fillnova' ),
					__( 'Quizzes with scores and results', 'fillnova' ),
					__( 'Analytics: views, starts and conversion', 'fillnova' ),
				),
			),
			array(
				'shield',
				__( 'Know your visitors', 'fillnova' ),
				array(
					__( 'Country, city, device and browser for every entry', 'fillnova' ),
					__( 'Block spam IPs and limit entries per visitor', 'fillnova' ),
					__( 'Digital signatures and repeater fields', 'fillnova' ),
					__( 'Priority support from the Fillnova team', 'fillnova' ),
				),
			),
			array(
				'superhero-alt',
				__( 'AI, design & connections', 'fillnova' ),
				array(
					__( '5 AI forms every day + “edit my form with AI”', 'fillnova' ),
					__( 'Design Studio: colours, fonts, presets, CSS', 'fillnova' ),
					__( 'Webhooks, Zapier, Google Sheets, Mailchimp', 'fillnova' ),
					__( 'Turn entries into posts', 'fillnova' ),
				),
			),
		);
		$shots  = array(
			'dental'     => __( 'Dental clinic', 'fillnova' ),
			'restaurant' => __( 'Restaurant', 'fillnova' ),
			'salon'      => __( 'Beauty salon', 'fillnova' ),
			'rental'     => __( 'Holiday rental', 'fillnova' ),
		);
		?>
		<div class="wrap fy-wrap">
			<?php self::header( __( 'Fillnova Pro', 'fillnova' ) ); ?>
			<section class="fy-pro-hero fy-pro-hero2">
				<div>
					<span class="fy-badge fy-badge-pro">PRO</span>
					<h2><?php esc_html_e( 'Turn your forms into bookings and paying customers', 'fillnova' ); ?></h2>
					<p><?php esc_html_e( 'Everything in Free, plus a real booking system, WhatsApp & Telegram alerts, payments, popups and visitor insights.', 'fillnova' ); ?></p>
					<a class="fy-btn fy-btn-primary fy-btn-lg" target="_blank" rel="noopener" href="<?php echo esc_url( self::pro_url() ); ?>"><?php esc_html_e( 'See Pro plans', 'fillnova' ); ?></a>
				</div>
				<div class="fy-pro-shots" aria-hidden="true">
					<?php foreach ( $shots as $key => $label ) : ?>
						<figure><img src="<?php echo esc_url( $img . $key . '.webp' ); ?>" alt="" loading="lazy" /><figcaption><?php echo esc_html( $label ); ?></figcaption></figure>
					<?php endforeach; ?>
				</div>
			</section>
			<div class="fy-pro-groups">
				<?php foreach ( $groups as $g ) : ?>
					<div class="fy-card fy-pro-group">
						<h3><span class="dashicons dashicons-<?php echo esc_attr( $g[0] ); ?>"></span><?php echo esc_html( $g[1] ); ?></h3>
						<ul>
							<?php foreach ( $g[2] as $item ) : ?>
								<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="fy-pro-foot">
				<?php esc_html_e( 'Try the card designs in Add New → Templates → Booking & price cards.', 'fillnova' ); ?>
				<a target="_blank" rel="noopener" href="<?php echo esc_url( self::pro_url() ); ?>"><?php esc_html_e( 'Compare Free and Pro', 'fillnova' ); ?> →</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Duplicate / delete forms.
	 */
	public static function form_action() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( 'fillnova_form_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fillnova' ) );
		}
		$msg = '';
		if ( 'duplicate' === $do ) {
			Fillnova_Forms::duplicate( $id );
			$msg = 'duplicated';
		} elseif ( 'delete' === $do ) {
			Fillnova_Forms::delete( $id );
			$msg = 'deleted';
		} elseif ( 'export' === $do ) {
			$form = Fillnova_Forms::get( $id );
			if ( $form ) {
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename=fillnova-form-' . $id . '-' . sanitize_file_name( sanitize_title( $form['title'] ) ) . '.json' );
				echo wp_json_encode(
					array(
						'fillnova' => FILLNOVA_VERSION,
						'title'    => $form['title'],
						'fields'   => $form['fields'],
						'settings' => $form['settings'],
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
				);
				exit;
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=fillnova&fy_msg=' . $msg ) );
		exit;
	}

	/**
	 * Import a form from a JSON export.
	 */
	public static function import_form() {
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( 'fillnova_import' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fillnova' ) );
		}
		$msg = 'badimport';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the file is only read and decoded; everything is sanitized by Fillnova_Forms::save().
		$file = isset( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : '';
		if ( $file && is_uploaded_file( $file ) && filesize( $file ) < 2 * MB_IN_BYTES ) {
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
				$id = Fillnova_Forms::save(
					array(
						'title'    => isset( $data['title'] ) ? (string) $data['title'] : '',
						'fields'   => $data['fields'],
						'settings' => isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array(),
						'status'   => 'draft',
					)
				);
				$msg = is_wp_error( $id ) ? 'badimport' : 'imported';
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=fillnova&fy_msg=' . $msg ) );
		exit;
	}

	/**
	 * Bulk publish / draft / delete.
	 */
	public static function bulk_forms() {
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( 'fillnova_bulk' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fillnova' ) );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) $_POST['ids'] ) : array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || Fillnova_Forms::POST_TYPE !== $post->post_type ) {
				continue;
			}
			if ( 'delete' === $do ) {
				Fillnova_Forms::delete( $id );
			} elseif ( in_array( $do, array( 'publish', 'draft' ), true ) ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => $do,
					)
				);
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=fillnova&fy_msg=' . ( 'delete' === $do ? 'deleted' : 'updated' ) ) );
		exit;
	}

	/**
	 * Entry actions.
	 */
	public static function entry_action() {
		$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( 'fillnova_entry_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fillnova' ) );
		}
		$entry = Fillnova_Entries::get( $id );
		if ( ! $entry ) {
			wp_safe_redirect( admin_url( 'admin.php?page=fillnova-entries' ) );
			exit;
		}
		switch ( $do ) {
			case 'star':
				Fillnova_Entries::update( $id, array( 'starred' => 1 ) );
				break;
			case 'unstar':
				Fillnova_Entries::update( $id, array( 'starred' => 0 ) );
				break;
			case 'unread':
				Fillnova_Entries::update( $id, array( 'status' => 'unread' ) );
				wp_safe_redirect( admin_url( 'admin.php?page=fillnova-entries&form_id=' . $entry['form_id'] . '&fy_msg=updated' ) );
				exit;
			case 'delete':
				Fillnova_Entries::delete( $id );
				wp_safe_redirect( admin_url( 'admin.php?page=fillnova-entries&form_id=' . $entry['form_id'] . '&fy_msg=deleted' ) );
				exit;
		}
		wp_safe_redirect( wp_nonce_url( admin_url( 'admin.php?page=fillnova-entries&entry=' . $id ), 'fillnova_view_entry_' . $id ) );
		exit;
	}

	/**
	 * CSV export.
	 */
	public static function export_csv() {
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( 'fillnova_export' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fillnova' ) );
		}
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$form    = Fillnova_Forms::get( $form_id );
		if ( ! $form ) {
			wp_die( esc_html__( 'Form not found.', 'fillnova' ) );
		}
		$fields = array_values(
			array_filter(
				$form['fields'],
				function ( $f ) {
					return Fillnova_Fields::is_input( $f );
				}
			)
		);
		$result = Fillnova_Entries::query(
			array(
				'form_id'  => $form_id,
				'per_page' => 100000,
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $form['title'] ) . '-entries-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Excel.
		$head = array( 'ID', __( 'Date', 'fillnova' ) );
		foreach ( $fields as $f ) {
			$head[] = isset( $f['label'] ) ? $f['label'] : $f['id'];
		}
		$head = apply_filters( 'fillnova_csv_headers', $head, $form );
		fputcsv( $out, $head );
		foreach ( $result['items'] as $e ) {
			$row = array( $e['id'], $e['created_at'] );
			foreach ( $fields as $f ) {
				$v     = isset( $e['data'][ $f['id'] ] ) ? Fillnova_Notifications::format_value( $f, $e['data'][ $f['id'] ] ) : '';
				$v     = preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; // CSV injection guard.
				$row[] = $v;
			}
			fputcsv( $out, apply_filters( 'fillnova_csv_row', $row, $e, $form ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
