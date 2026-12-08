<?php
/**
 * LazyLink – admin menu, tab router, shared admin asset loading.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'lazylink_admin_menu' );
function lazylink_admin_menu() {
	add_menu_page(
		'LazyLink',
		'LazyLink',
		'manage_options',
		'lazylink',
		'lazylink_admin_page',
		// assets/menu-icon.svg, base64-encoded (see assets/menu-icon-datauri.txt) — WP
		// admin menu icons must be a Dashicon slug or a base64 SVG data URI, not a URL.
		'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMDAgMTAwIiB3aWR0aD0iMjAiIGhlaWdodD0iMjAiIGZpbGw9ImN1cnJlbnRDb2xvciIgcm9sZT0iaW1nIiBhcmlhLWxhYmVsPSJMYXp5TGluayI+CiAgPHBvbHlnb24gcG9pbnRzPSIyMCw5MCAzMSw5MCA1NywyMiA0NiwyMiI+PC9wb2x5Z29uPgogIDxwb2x5Z29uIHBvaW50cz0iNDYsNzggNTcsNzggODMsMTAgNzIsMTAiPjwvcG9seWdvbj4KPC9zdmc+',
		30
	);
}

add_action( 'admin_enqueue_scripts', 'lazylink_admin_enqueue' );
function lazylink_admin_enqueue( $hook ) {
	if ( 'toplevel_page_lazylink' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'lazylink-admin', LAZYLINK_URL . 'assets/admin.js', array(), LAZYLINK_VERSION, true );
	wp_enqueue_style( 'lazylink-admin', LAZYLINK_URL . 'assets/admin.css', array(), LAZYLINK_VERSION );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection, no state change.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'links';
	if ( 'import' === $tab ) {
		wp_enqueue_script( 'lazylink-admin-import', LAZYLINK_URL . 'assets/admin-import.js', array(), LAZYLINK_VERSION, true );
	}
}

add_action( 'enqueue_block_editor_assets', 'lazylink_enqueue_block_editor_assets' );
function lazylink_enqueue_block_editor_assets() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	wp_enqueue_script(
		'lazylink-editor',
		LAZYLINK_URL . 'assets/editor.js',
		array( 'wp-rich-text', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ),
		LAZYLINK_VERSION,
		true
	);
	wp_localize_script( 'lazylink-editor', 'lazylinkEditorSettings', array(
		'shortcut' => lazylink_get_shortcut(),
	) );
}

/**
 * editor.css styles <tx> tags *inside* the post content itself, which lives
 * in the block editor's iframed canvas — not the outer editor chrome
 * (toolbar/sidebar) that enqueue_block_editor_assets targets. Per the Block
 * Editor Handbook, enqueue_block_assets is the hook whose styles are meant to
 * reach block content wherever it renders, including inside that iframe;
 * enqueue_block_editor_assets is documented as chrome-only. Gutenberg has
 * tightened this distinction across versions (older bundled versions appear
 * to have been more forgiving about pulling in styles registered the other
 * way), which is the likely cause of the highlight silently disappearing on
 * newer WordPress while insertion/search/create functionality — driven by
 * editor.js on enqueue_block_editor_assets above, unaffected — kept working.
 *
 * enqueue_block_assets also fires on the public-facing frontend (by design),
 * so it's explicitly gated to admin here: the highlight is editor-only and
 * meaningless on the frontend, where <tx> tags are already expanded to real
 * <a> tags before the response ever reaches a browser.
 */
add_action( 'enqueue_block_assets', 'lazylink_enqueue_block_content_style' );
function lazylink_enqueue_block_content_style() {
	if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	wp_enqueue_style( 'lazylink-editor', LAZYLINK_URL . 'assets/editor.css', array(), LAZYLINK_VERSION );
}

function lazylink_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab-navigation view state, no state change.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'links';
	if ( ! in_array( $tab, array( 'links', 'stats', 'categories', 'settings', 'import' ), true ) ) {
		$tab = 'links';
	}

	// Process form submissions before any output.
	$notice = '';
	if ( 'links' === $tab ) {
		$notice = lazylink_handle_link_actions();
	} elseif ( 'categories' === $tab ) {
		$notice = lazylink_handle_category_actions();
	} elseif ( 'settings' === $tab ) {
		$notice = lazylink_handle_settings_action();
	} elseif ( 'import' === $tab ) {
		$notice = lazylink_handle_import_actions();
	}

	// Per-link detail view (linked from the Stats tab).
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view-routing check, no state change.
	if ( 'stats' === $tab && isset( $_GET['link_id'] ) ) {
		lazylink_render_admin_shell( 'stats', $notice, function () {
			lazylink_render_link_detail_tab();
		} );
		return;
	}

	lazylink_render_admin_shell(
		$tab,
		$notice,
		function () use ( $tab ) {
			if ( 'links' === $tab ) {
				lazylink_render_links_tab();
			} elseif ( 'stats' === $tab ) {
				lazylink_render_stats_tab();
			} elseif ( 'categories' === $tab ) {
				lazylink_render_categories_tab();
			} elseif ( 'import' === $tab ) {
				lazylink_render_import_tab();
			} else {
				lazylink_render_settings_tab();
			}
		}
	);
}

function lazylink_admin_tabs() {
	return array(
		'links'      => 'Links',
		'stats'      => 'Stats',
		'categories' => 'Categories',
		'settings'   => 'Settings',
		'import'     => 'Import from ThirstyAffiliates',
	);
}

function lazylink_render_admin_shell( $tab, $notice, $render_callback ) {
	?>
	<div class="wrap lazylink-wrap">
		<hr class="wp-header-end">

		<div class="lazylink-panel-head">
			<img class="lazylink-logo"
			     src="<?php echo esc_url( LAZYLINK_URL . 'assets/admin-icon-128x128.png' ); ?>"
			     srcset="<?php echo esc_url( LAZYLINK_URL . 'assets/admin-icon-256x256.png' ); ?> 2x"
			     width="40" height="40" alt="LazyLink">
			<div>
				<h1 class="lazylink-panel-head__title">LazyLink</h1>
				<div class="lazylink-panel-head__sub">Affiliate link manager</div>
			</div>
		</div>

		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<nav class="lazylink-nav-tabs">
			<?php foreach ( lazylink_admin_tabs() as $slug => $label ) :
				$url = admin_url( 'admin.php?page=lazylink&tab=' . $slug );
				?>
				<a href="<?php echo esc_url( $url ); ?>"
				   class="lazylink-nav-tab <?php echo $slug === $tab ? 'is-active' : ''; ?>">
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php $render_callback(); ?>
	</div>
	<?php
}
