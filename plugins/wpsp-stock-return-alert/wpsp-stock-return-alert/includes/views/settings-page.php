<?php
/**
 * Settings page — tabbed chrome matching WPSP Stock Return Alert Pro's layout.
 *
 * Expects $tabs (array<string,string>), $current_tab (string), and $optins
 * (object[], only populated for the 'optins' tab) to be set by
 * Settings::render_settings_page().
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<div class="wpsp-stock-return-alert-settings-header">
		<img src="<?php echo esc_url( plugins_url( 'assets/icon.png', WPSP_STOCK_RETURN_ALERT_FILE ) ); ?>" alt="" class="wpsp-stock-return-alert-settings-header__icon" />
		<h1 class="wpsp-stock-return-alert-settings-header__title"><?php echo esc_html( get_admin_page_title() ); ?></h1>
	</div>
	<hr class="wp-header-end" />
	<?php settings_errors(); ?>

	<?php // The upgrade line is shown on the first tab only, so it never follows the admin around the settings. ?>
	<?php if ( 'settings' === $current_tab ) : ?>
	<div class="wpsp-stock-return-alert-upgrade-banner">
		<strong><?php esc_html_e( 'Want more?', 'wpsp-stock-return-alert' ); ?></strong>
		<?php
		printf(
			/* translators: %s: upgrade link */
			esc_html__( 'Upgrade to %s for per-variation notifications, branded HTML emails, CSV export, and an analytics dashboard.', 'wpsp-stock-return-alert' ),
			'<a href="https://wpsmallplugins.com/wpsp-stock-return-alert-pro" target="_blank" rel="noopener noreferrer"><strong>WPSP Stock Return Alert Pro</strong></a>'
		);
		?>
	</div>
	<?php endif; ?>

	<div class="wpsp-stock-return-alert-settings-panel">
		<h2 class="nav-tab-wrapper">
			<?php
			foreach ( $tabs as $wpsp_stock_return_alert_tab_key => $wpsp_stock_return_alert_tab_label ) :
				$wpsp_stock_return_alert_tab_url = add_query_arg(
					array(
						'page' => 'wpsp-stock-return-alert',
						'tab'  => $wpsp_stock_return_alert_tab_key,
					),
					admin_url( 'admin.php' )
				);
				?>
				<a href="<?php echo esc_url( $wpsp_stock_return_alert_tab_url ); ?>" class="nav-tab<?php echo $current_tab === $wpsp_stock_return_alert_tab_key ? ' nav-tab-active' : ''; ?>">
					<?php echo esc_html( $wpsp_stock_return_alert_tab_label ); ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<div class="wpsp-stock-return-alert-settings-panel__content">
			<?php if ( 'settings' === $current_tab ) : ?>
				<form method="post" action="options.php">
					<?php
					settings_fields( WPSPStockReturnAlert\Config::OPTION_GROUP );
					do_settings_sections( 'wpsp-stock-return-alert' );
					submit_button();
					?>
				</form>
			<?php elseif ( 'optins' === $current_tab ) : ?>
				<?php include __DIR__ . '/optins-page.php'; ?>
			<?php elseif ( 'support' === $current_tab ) : ?>
				<?php $this->render_support_tab(); ?>
			<?php endif; ?>
		</div>
	</div>
</div>
