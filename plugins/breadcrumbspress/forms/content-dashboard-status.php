<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$problems = array();
$actions  = array();

$days = breadcrumbspress_settings()->get_last_tracked_days();
if ( $days === false ) {
	$_class   = 'd4p-badge-purple';
	$_icon    = 'd4p-ui-warning';
	$_badge   = __( 'No activity recorded', 'breadcrumbspress' );
	$_message = __( 'No recent current-page breadcrumb activity has been recorded. Caching and other breadcrumb methods may not be reflected here.', 'breadcrumbspress' );
} else if ( $days < 4 ) {
	$_class   = 'd4p-badge-ok';
	$_icon    = 'd4p-ui-check-square';
	$_badge   = __( 'Recent activity', 'breadcrumbspress' );
	$_message = __( 'Current-page breadcrumb activity was recorded recently.', 'breadcrumbspress' );
} else {
	$_class   = 'd4p-badge-purple';
	$_icon    = 'd4p-ui-warning';
	$_badge   = __( 'No recent activity', 'breadcrumbspress' );
	$_message = __( 'No current-page breadcrumb activity has been recorded recently. Caching and other breadcrumb methods may not be reflected here.', 'breadcrumbspress' );
}

if ( empty( $problems ) || ( $days !== false && $days >= 4 ) ) {
	$problems[] = '<span class="d4p-card-badge ' . $_class . '"><i class="d4p-icon ' . $_icon . ' d4p-icon-fw"></i>' . $_badge . '</span><div class="d4p-status-message">' . $_message . '</div>';
}

?>

<div class="d4p-group d4p-dashboard-card d4p-card-double d4p-dashboard-status">
    <h3><?php esc_html_e( 'Plugin Status', 'breadcrumbspress' ); ?></h3>
    <div class="d4p-group-inner">
        <div>
			<?php echo join( '</div><div>', $problems ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    </div>
	<?php if ( ! empty( $actions ) ) { ?>
        <div class="d4p-group-footer">
			<?php echo join( '', $actions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
	<?php } ?>
</div>
