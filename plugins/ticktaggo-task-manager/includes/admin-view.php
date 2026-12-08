<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap" id="ticktaggo-host">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'TickTagGO Task Manager', 'ticktaggo-task-manager' ); ?></h1>
	<div id="ticktaggo-app" aria-label="TickTagGO"
		data-ticktaggo-config="<?php echo esc_attr( wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
		data-ticktaggo-boot-error="<?php esc_attr_e( 'TickTagGO could not start. Reload this page. Your saved tasks have not been deleted.', 'ticktaggo-task-manager' ); ?>">
		<div class="ticktaggo-startup" role="status" aria-live="polite">
			<h1>TickTagGO</h1>
			<p data-boot-message><?php esc_html_e( 'Loading TickTagGO…', 'ticktaggo-task-manager' ); ?></p>
			<p><?php esc_html_e( 'If this message stays visible, TickTagGO could not start. Reload this page. If it happens again, check whether this site allows the TickTagGO script to load.', 'ticktaggo-task-manager' ); ?></p>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ticktaggo-task-manager' ) ); ?>"><?php esc_html_e( 'Reload', 'ticktaggo-task-manager' ); ?></a>
		</div>
	</div>
</div>
<noscript><?php esc_html_e( 'Enable JavaScript to use TickTagGO.', 'ticktaggo-task-manager' ); ?></noscript>
