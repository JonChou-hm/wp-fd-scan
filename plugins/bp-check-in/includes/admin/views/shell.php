<?php
/**
 * Admin page shell: page header, sidebar nav, body slot.
 *
 * Receives from Bpchk_Admin::render_page():
 *
 * @var array  $bpchk_tabs Tab registry keyed by slug.
 * @var string $active     Active tab slug.
 * @var string $page_url   Base URL (admin.php?page=bp-check-in).
 * @var array  $settings   bpchk_general_settings option.
 * @var string $view       View slug (e.g. 'overview', 'settings-general').
 * @var string $view_path  Absolute path to the partial.
 *
 * Unlike the Settings-API plugins, each settings view owns its own
 * <form> + nonce because Check-ins persists through a custom POST
 * handler, not options.php.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

$bpchk_version = defined( 'BPCHK_PLUGIN_VERSION' ) ? BPCHK_PLUGIN_VERSION : '';

// The notice for the redirect save_general_settings() sends after a save (the core settings-updated arg).
if ( ! empty( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only.
	add_settings_error(
		'bpchk_general_settings',
		'bpchk_settings_saved',
		esc_html__( 'Settings saved.', 'bp-check-in' ),
		'updated'
	);
}
?>
<div class="wrap bpchk-admin">

	<header class="bpchk-page-header">
		<div class="bpchk-page-header__title">
			<span class="dashicons dashicons-location-alt" aria-hidden="true"></span>
			<div>
				<h1><?php echo esc_html( 'BuddyPress Check-ins' ); ?></h1>
				<p class="bpchk-page-header__subtitle"><?php esc_html_e( 'Let members share where they are when they post to the activity stream, with a per-profile Check-ins tab and a profile location field.', 'bp-check-in' ); ?></p>
			</div>
		</div>
		<div class="bpchk-page-header__actions">
			<?php if ( $bpchk_version ) : ?>
				<span class="bpchk-version-pill">v<?php echo esc_html( $bpchk_version ); ?></span>
			<?php endif; ?>
		</div>
	</header>

	<?php
	/*
	 * Without this marker, core's common.js re-parents every .notice to sit
	 * right after the first <h1> it finds, which slots the "Settings saved"
	 * banner between our title and its subtitle instead of below the header.
	 */
	?>
	<hr class="wp-header-end">

	<div class="bpchk-settings-layout">

		<aside class="bpchk-settings-sidebar">
			<div class="bpchk-settings-sidebar-brand">
				<span class="bpchk-settings-brand-icon" aria-hidden="true">
					<span class="dashicons dashicons-location-alt" aria-hidden="true"></span>
				</span>
				<div class="bpchk-settings-brand-text">
					<p class="bpchk-settings-brand-name"><?php esc_html_e( 'Check-ins', 'bp-check-in' ); ?></p>
					<p class="bpchk-settings-brand-sub"><?php esc_html_e( 'Plugin', 'bp-check-in' ); ?></p>
				</div>
			</div>
			<nav class="bpchk-settings-sidebar-nav" aria-label="<?php esc_attr_e( 'Check-ins navigation', 'bp-check-in' ); ?>">
				<?php
				$bpchk_printed_groups = array();
				$bpchk_group_labels   = array(
					'settings' => esc_html__( 'Settings', 'bp-check-in' ),
					'account'  => esc_html__( 'Help', 'bp-check-in' ),
					'discover' => esc_html__( 'More', 'bp-check-in' ),
				);
				foreach ( $bpchk_tabs as $bpchk_slug => $bpchk_tab ) {
					$bpchk_group = isset( $bpchk_tab['group'] ) ? $bpchk_tab['group'] : 'main';
					if ( 'main' !== $bpchk_group && ! in_array( $bpchk_group, $bpchk_printed_groups, true ) ) {
						echo '<div class="bpchk-snav-divider" role="separator"></div>';
						if ( isset( $bpchk_group_labels[ $bpchk_group ] ) ) {
							echo '<p class="bpchk-snav-section-label">' . esc_html( $bpchk_group_labels[ $bpchk_group ] ) . '</p>';
						}
						$bpchk_printed_groups[] = $bpchk_group;
					}
					$bpchk_classes  = 'bpchk-snav-link';
					$bpchk_classes .= $active === $bpchk_slug ? ' bpchk-snav-link--active' : '';
					echo '<a href="' . esc_url( $page_url . '&tab=' . $bpchk_slug ) . '" class="' . esc_attr( $bpchk_classes ) . '">';
					echo '<span class="dashicons ' . esc_attr( $bpchk_tab['icon'] ) . '" aria-hidden="true"></span>';
					echo esc_html( $bpchk_tab['label'] );
					echo '</a>';
				}
				?>

				<div class="bpchk-snav-divider" role="separator"></div>
				<p class="bpchk-snav-section-label"><?php esc_html_e( 'Resources', 'bp-check-in' ); ?></p>
				<a href="https://docs.wbcomdesigns.com/bp-family/buddypress-checkins/" class="bpchk-snav-link" target="_blank" rel="noopener noreferrer">
					<span class="dashicons dashicons-book" aria-hidden="true"></span>
					<?php esc_html_e( 'Documentation', 'bp-check-in' ); ?>
					<span class="dashicons dashicons-external bpchk-snav-link__ext" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'bp-check-in' ); ?></span>
				</a>
			</nav>
		</aside>

		<div class="bpchk-settings-main">
			<?php
			/*
			 * Render settings notices inside the content column so the banner
			 * aligns with the panel chrome instead of spanning the full admin
			 * width above the bounded layout.
			 */
			settings_errors( 'bpchk_general_settings' );

			if ( file_exists( $view_path ) ) {
				include $view_path;
			}
			?>
		</div>

	</div>
</div>
