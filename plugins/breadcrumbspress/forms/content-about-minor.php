<?php

use function Dev4Press\v56\Functions\panel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="d4p-about-minor">
    <h3><?php esc_html_e( 'Maintenance and Security Releases', 'breadcrumbspress' ); ?></h3>
    <p>
        <strong><?php esc_html_e( 'Version', 'breadcrumbspress' ); ?> <span>5.0.1</span></strong> &minus;
        Few updates and fixes.
    </p>
    <p>
		<?php /* translators: %s: URL of the plugin changelog. */ ?>
		<?php printf( __( 'For more information, see <a href=\'%s\'>the changelog</a>.', 'breadcrumbspress' ), panel()->a()->panel_url( 'about', 'changelog' ) ); ?>
    </p>
</div>
