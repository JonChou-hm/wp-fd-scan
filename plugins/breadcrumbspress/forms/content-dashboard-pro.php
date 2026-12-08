<?php

use Dev4Press\v56\Core\Quick\URL;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="d4p-group d4p-dashboard-card d4p-dashboard-card-upsell d4p-card-double d4p-dashboard-card-dev4press d4p-dashboard-card-no-footer">
    <h3><?php esc_html_e( 'Upgrade to BreadcrumbsPress Pro', 'breadcrumbspress' ); ?></h3>
    <div class="d4p-group-header">
        <p><?php esc_html_e( 'Get additional breadcrumb features with the Pro version.', 'breadcrumbspress' ); ?></p>
    </div>
    <div class="d4p-group-inner">
        <ul>
            <li>
                <i class="d4p-icon d4p-ui-list d4p-icon-fw"></i> <?php esc_html_e( 'Multi breadcrumbs: generate multiple paths to a post.', 'breadcrumbspress' ); ?>
            </li>
            <li>
                <i class="d4p-icon d4p-ui-dots-square d4p-icon-fw"></i> <?php esc_html_e( 'Menu breadcrumbs: show a WordPress menu as a breadcrumb trail.', 'breadcrumbspress' ); ?>
            </li>
            <li>
                <i class="d4p-icon d4p-ui-toggle-on d4p-icon-fw"></i> <?php esc_html_e( 'Hide intermediate crumbs in long trails.', 'breadcrumbspress' ); ?>
            </li>
            <li>
                <i class="d4p-icon d4p-ui-pen-nib d4p-icon-fw"></i> <?php esc_html_e( 'Shorten long crumb titles.', 'breadcrumbspress' ); ?>
            </li>
        </ul>
    </div>
    <div class="d4p-group-footer">
        <a href="<?php echo esc_url( breadcrumbspress_fs()->get_upgrade_url() ); ?>" class="button-primary"><?php esc_html_e( 'Upgrade to BreadcrumbsPress Pro', 'breadcrumbspress' ); ?></a>
        <a href="<?php echo esc_url( URL::add_campaign_tracking( 'https://www.dev4press.com/plugins/breadcrumbspress/', 'breadcrumbspress-upgrade-to-pro' ) ); ?>" target="_blank" class="button-secondary"><?php esc_html_e( 'BreadcrumbsPress Pro Home Page', 'breadcrumbspress' ); ?></a>
    </div>
</div>
