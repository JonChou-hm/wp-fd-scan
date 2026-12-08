<?php
/**
 * Plugin page: Dotes header, tab navigation and the content of each tab
 * (tabs from Dotes_Fiscal_Admin_Page::get_tabs(), content from the
 * "dotes_fiscal_admin_tab_content_{slug}" action).
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_tabs      = Dotes_Fiscal_Admin_Page::get_tabs();
$dotes_fiscal_form_tabs = array_filter(
	$dotes_fiscal_tabs,
	static function ( $tab ) {
		return ! empty( $tab['form'] );
	}
);

/**
 * Prints one tab.
 *
 * @param string $slug Tab slug.
 * @param array  $tab  Tab.
 */
$dotes_fiscal_render_tab = static function ( $slug, $tab ) {
	$slug = sanitize_key( $slug );
	echo '<div id="tab-' . esc_attr( $slug ) . '" class="tab-content">';
	/**
	 * Prints the content of a tab of the plugin page.
	 */
	do_action( 'dotes_fiscal_admin_tab_content_' . $slug );
	if ( ! empty( $tab['form'] ) ) {
		Dotes_Fiscal_Admin_Page::render_save_bar();
	}
	echo '</div>';
};
?>
<div class="wrap dotes-fiscal-page">
	<?php // WordPress places the admin notices after this marker instead of inside the header. ?>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>
	<?php foreach ( Dotes_Fiscal_Certificate::take_flash() as $dotes_fiscal_flash ) : ?>
		<div class="notice notice-<?php echo esc_attr( $dotes_fiscal_flash[0] ); ?> is-dismissible dotes-fiscal-flash"><p><?php echo nl2br( esc_html( $dotes_fiscal_flash[1] ) ); ?></p></div>
	<?php endforeach; ?>

	<div id="dotes-fiscal-tabs" class="dotes-fiscal-tabs">
		<?php Dotes_Fiscal_Admin_Page::render_header(); ?>

		<nav class="dotes-tabs-nav" aria-label="<?php esc_attr_e( 'Plugin sections', 'dotes-fiscal' ); ?>">
			<ul>
				<?php foreach ( $dotes_fiscal_tabs as $dotes_fiscal_slug => $dotes_fiscal_tab ) : ?>
					<li><a href="#tab-<?php echo esc_attr( sanitize_key( $dotes_fiscal_slug ) ); ?>">
						<?php if ( ! empty( $dotes_fiscal_tab['emoji'] ) ) : ?>
							<span class="dotes-tab-emoji" aria-hidden="true"><?php echo esc_html( $dotes_fiscal_tab['emoji'] ); ?></span>
						<?php endif; ?>
						<?php echo esc_html( $dotes_fiscal_tab['label'] ); ?>
					</a></li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<div class="dotes-tab-content">
			<?php if ( $dotes_fiscal_form_tabs ) : ?>
				<form method="post" action="options.php" id="dotes-fiscal-settings-form">
					<?php settings_fields( Dotes_Fiscal_Settings::GROUP ); ?>
					<?php
					foreach ( $dotes_fiscal_form_tabs as $dotes_fiscal_slug => $dotes_fiscal_tab ) {
						$dotes_fiscal_render_tab( $dotes_fiscal_slug, $dotes_fiscal_tab );
					}
					?>
				</form>
			<?php endif; ?>

			<?php
			foreach ( $dotes_fiscal_tabs as $dotes_fiscal_slug => $dotes_fiscal_tab ) {
				if ( empty( $dotes_fiscal_tab['form'] ) ) {
					$dotes_fiscal_render_tab( $dotes_fiscal_slug, $dotes_fiscal_tab );
				}
			}
			?>
		</div>
	</div>
</div>
