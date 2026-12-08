<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="d4p-group d4p-dashboard-card d4p-card-double">
    <h3><?php esc_html_e( 'Important Notices', 'breadcrumbspress' ); ?></h3>
    <div class="d4p-group-inner">
        <p><?php esc_html_e( 'Keep these integration options and limitations in mind.', 'breadcrumbspress' ); ?></p>
        <ul class="d4p-with-bullets d4p-full-width">
            <li><?php esc_html_e( 'Automatic integration depends on the theme. Other themes may require a block, shortcode, hook, or manual template integration.', 'breadcrumbspress' ); ?></li>
            <li><?php esc_html_e( 'The correct position for breadcrumbs depends on the theme and its layout.', 'breadcrumbspress' ); ?></li>
            <li><?php esc_html_e( 'For manual integration, add the PHP code to an appropriate theme template, such as header.php. Use a child theme to preserve changes during theme updates.', 'breadcrumbspress' ); ?></li>
            <li><?php esc_html_e( 'Some supported themes allow the plugin to add breadcrumbs automatically without editing templates.', 'breadcrumbspress' ); ?></li>
        </ul>
    </div>
</div>
