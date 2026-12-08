<?php
/**
 * WB Plugins hub — landing dashboard at ?page=wbcomplugins.
 *
 * Lists every Wbcom plugin that has registered a submenu under the shared
 * wbcomplugins parent. Peer plugins appear automatically once their admin
 * page is in the WordPress menu table.
 *
 * Legacy wbcom-wrapper plugins register four boilerplate helper pages
 * (Our Plugins, Our Themes, Support, License) under this hub. Those are
 * not real plugins and are filtered out via wbcom_hub_wrapper_helper_slugs.
 * See references/wbcom-wrapper-migration.md Part 16.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

$bpchk_submenu_entries = isset( $GLOBALS['submenu']['wbcomplugins'] ) && is_array( $GLOBALS['submenu']['wbcomplugins'] )
	? $GLOBALS['submenu']['wbcomplugins']
	: array();

// Slugs of the legacy wbcom-wrapper boilerplate helper pages. Filterable so
// Pro modules or future wrapper slugs can be added.
$bpchk_wrapper_helper_slugs = apply_filters(
	'wbcom_hub_wrapper_helper_slugs',
	array(
		'wbcom-plugins-page',
		'wbcom-themes-page',
		'wbcom-support-page',
		'wbcom-license-page',
	)
);

$bpchk_plugins = array();
foreach ( $bpchk_submenu_entries as $bpchk_entry ) {
	$bpchk_slug = isset( $bpchk_entry[2] ) ? (string) $bpchk_entry[2] : '';
	if ( '' === $bpchk_slug || 'wbcomplugins' === $bpchk_slug ) {
		continue;
	}
	if ( in_array( $bpchk_slug, $bpchk_wrapper_helper_slugs, true ) ) {
		continue;
	}
	$bpchk_plugins[] = array(
		'slug'       => $bpchk_slug,
		'menu_title' => isset( $bpchk_entry[0] ) ? wp_strip_all_tags( (string) $bpchk_entry[0] ) : $bpchk_slug,
		'page_title' => isset( $bpchk_entry[3] ) ? wp_strip_all_tags( (string) $bpchk_entry[3] ) : '',
		'url'        => admin_url( 'admin.php?page=' . rawurlencode( $bpchk_slug ) ),
	);
}

$bpchk_plugin_count = count( $bpchk_plugins );
?>
<div class="wrap bpchk-admin">
	<header class="bpchk-page-header">
		<div class="bpchk-page-header__title">
			<span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
			<div>
				<h1><?php echo esc_html( 'WB Plugins' ); ?></h1>
				<p class="bpchk-page-header__subtitle">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: active Wbcom plugin count */
							_n(
								'%d Wbcom plugin active on this site.',
								'%d Wbcom plugins active on this site.',
								$bpchk_plugin_count,
								'bp-check-in'
							),
							$bpchk_plugin_count
						)
					);
					?>
				</p>
			</div>
		</div>
	</header>

	<?php if ( 0 === $bpchk_plugin_count ) : ?>
		<div class="bpchk-empty-state">
			<span class="bpchk-empty-state__icon" aria-hidden="true">
				<span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
			</span>
			<p class="bpchk-empty-state__title"><?php printf( /* translators: %s: product or brand name. */ esc_html__( 'No %s plugins attached to this hub yet', 'bp-check-in' ), esc_html( 'Wbcom' ) ); ?></p>
			<p class="bpchk-empty-state__desc">
				<?php printf( /* translators: %s: product or brand name. */ esc_html__( 'Activate one or more %s plugins and they will appear here automatically.', 'bp-check-in' ), esc_html( 'Wbcom' ) ); ?>
			</p>
		</div>
	<?php else : ?>
		<div class="bpchk-hub-grid">
			<?php foreach ( $bpchk_plugins as $bpchk_p ) : ?>
				<a href="<?php echo esc_url( $bpchk_p['url'] ); ?>" class="bpchk-hub-card">
					<span class="bpchk-hub-card__icon" aria-hidden="true">
						<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
					</span>
					<span class="bpchk-hub-card__title"><?php echo esc_html( $bpchk_p['menu_title'] ); ?></span>
					<?php if ( ! empty( $bpchk_p['page_title'] ) && $bpchk_p['page_title'] !== $bpchk_p['menu_title'] ) : ?>
						<span class="bpchk-hub-card__subtitle"><?php echo esc_html( $bpchk_p['page_title'] ); ?></span>
					<?php endif; ?>
					<span class="bpchk-hub-card__cta">
						<?php esc_html_e( 'Open settings', 'bp-check-in' ); ?>
						<span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="bpchk-card" style="margin-top: 20px;">
		<div class="bpchk-card__head">
			<p class="bpchk-card__title"><?php printf( /* translators: %s: product or brand name. */ esc_html__( 'About %s', 'bp-check-in' ), esc_html( 'WB Plugins' ) ); ?></p>
		</div>
		<div class="bpchk-card__body">
			<p style="margin: 0 0 8px;">
				<?php printf( /* translators: %s: product or brand name. */ esc_html__( 'This hub is the single entry point for every %s plugin installed on your site. Each plugin lives on its own page under this menu and keeps its own settings and data.', 'bp-check-in' ), esc_html( 'Wbcom Designs' ) ); ?>
			</p>
			<p style="margin: 0;">
				<a href="https://wbcomdesigns.com/" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Visit wbcomdesigns.com for more plugins and themes', 'bp-check-in' ); ?>
				</a>
			</p>
		</div>
	</div>
</div>
