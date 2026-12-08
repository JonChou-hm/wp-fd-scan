<?php
/**
 * Plugin app header: brand strip, help links and the section tabs shown on every plugin page.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string                                            $active               Key of the current tab, or '' for none.
 *     @type array<string, array{label: string, url: string}> $tabs                 Section tabs keyed by tab key.
 *     @type string                                            $icon_url             App icon URL.
 *     @type string                                            $version              Plugin version.
 *     @type string                                            $plan_name            Current plan name, or ''.
 *     @type string                                            $plan_url             Plan page URL, or '' when there is no Plan page.
 *     @type string                                            $docs_url             Documentation URL.
 *     @type string                                            $support_url          Support URL.
 *     @type string                                            $recommended_apps_url External Recommended Apps URL, or '' to hide the link.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_external_icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 4h6v6"></path><path d="M20 4l-9 9"></path><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"></path></svg>';
$kufs_allowed_svg   = array(
	'svg'  => array(
		'width'       => true,
		'height'      => true,
		'viewbox'     => true,
		'fill'        => true,
		'stroke'      => true,
		'stroke-width' => true,
		'stroke-linecap' => true,
		'stroke-linejoin' => true,
		'aria-hidden' => true,
		'focusable'   => true,
	),
	'path' => array( 'd' => true ),
);
?>
<div class="kufs-app-header">
	<div class="kufs-app-header__brand">
		<img class="kufs-app-header__icon" src="<?php echo esc_url( $args['icon_url'] ); ?>" alt="" width="48" height="48" />
		<div class="kufs-app-header__title">
			<div class="kufs-app-header__name-row">
				<p class="kufs-app-header__name"><?php esc_html_e( 'Keyideas Universal Filter & Search', 'keyideas-universal-filter-search' ); ?></p>
				<span class="kufs-app-header__version">
					<?php
					/* translators: %s: plugin version number. */
					echo esc_html( sprintf( __( 'v%s', 'keyideas-universal-filter-search' ), $args['version'] ) );
					?>
				</span>
			</div>
			<p class="kufs-app-header__tagline"><?php esc_html_e( 'Product filters and smart search for WooCommerce', 'keyideas-universal-filter-search' ); ?></p>
		</div>
		<nav class="kufs-app-header__links" aria-label="<?php esc_attr_e( 'Help links', 'keyideas-universal-filter-search' ); ?>">
			<?php
			$kufs_help_links = array(
				'docs_url'    => __( 'Docs', 'keyideas-universal-filter-search' ),
				'support_url' => __( 'Support', 'keyideas-universal-filter-search' ),
			);
			?>
			<?php foreach ( $kufs_help_links as $kufs_help_key => $kufs_help_label ) : ?>
				<a class="kufs-app-header__link" href="<?php echo esc_url( $args[ $kufs_help_key ] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php echo esc_html( $kufs_help_label ); ?>
					<?php echo wp_kses( $kufs_external_icon, $kufs_allowed_svg ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'keyideas-universal-filter-search' ); ?></span>
				</a>
			<?php endforeach; ?>
			<?php if ( '' !== $args['recommended_apps_url'] ) : ?>
				<a class="kufs-app-header__link" href="<?php echo esc_url( $args['recommended_apps_url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Recommended Apps', 'keyideas-universal-filter-search' ); ?>
					<?php echo wp_kses( $kufs_external_icon, $kufs_allowed_svg ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'keyideas-universal-filter-search' ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( '' !== $args['plan_name'] ) : ?>
				<?php if ( '' !== $args['plan_url'] ) : ?>
					<a class="kufs-app-header__plan" href="<?php echo esc_url( $args['plan_url'] ); ?>"><span class="kufs-app-header__plan-dot" aria-hidden="true"></span><?php echo esc_html( $args['plan_name'] ); ?></a>
				<?php else : ?>
					<span class="kufs-app-header__plan"><span class="kufs-app-header__plan-dot" aria-hidden="true"></span><?php echo esc_html( $args['plan_name'] ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</nav>
	</div>
	<?php if ( ! empty( $args['tabs'] ) ) : ?>
		<nav class="kufs-app-tabs" aria-label="<?php esc_attr_e( 'Plugin sections', 'keyideas-universal-filter-search' ); ?>">
			<?php foreach ( $args['tabs'] as $kufs_tab_key => $kufs_tab ) : ?>
				<a
					class="kufs-app-tabs__tab<?php echo $kufs_tab_key === $args['active'] ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( $kufs_tab['url'] ); ?>"
					<?php echo $kufs_tab_key === $args['active'] ? 'aria-current="page" data-kufs-current' : ''; ?>
				><?php echo esc_html( $kufs_tab['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
</div>
<?php // WordPress moves admin notices to just after this marker, below the tabs. ?>
<hr class="wp-header-end" />

