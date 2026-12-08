<?php
/**
 * Shared nav tabs partial.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

$edbo_current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'elevoire-database-optimizer'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$edbo_tabs = array(
	'elevoire-database-optimizer' => array(
		'label' => __( 'Overview', 'elevoire-database-optimizer' ),
		'icon'  => 'dashicons-chart-pie',
	),
	'elevoire-database-optimizer-cleanup' => array(
		'label' => __( 'Cleanup', 'elevoire-database-optimizer' ),
		'icon'  => 'dashicons-trash',
	),
	'elevoire-database-optimizer-tables' => array(
		'label' => __( 'Tables', 'elevoire-database-optimizer' ),
		'icon'  => 'dashicons-database',
	),
	'elevoire-database-optimizer-scheduler' => array(
		'label' => __( 'Scheduled Cleanup', 'elevoire-database-optimizer' ),
		'icon'  => 'dashicons-calendar-alt',
	),
	'elevoire-database-optimizer-about' => array(
		'label' => __( 'About', 'elevoire-database-optimizer' ),
		'icon'  => 'dashicons-info',
	),
);
?>
<nav class="edbo-nav-tabs" aria-label="<?php esc_attr_e( 'Database Optimizer Navigation', 'elevoire-database-optimizer' ); ?>">
	<?php foreach ( $edbo_tabs as $edbo_slug => $edbo_data ) : ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $edbo_slug ) ); ?>" class="edbo-nav-tab<?php echo $edbo_current_page === $edbo_slug ? ' is-active' : ''; ?>">
			<span class="dashicons <?php echo esc_attr( $edbo_data['icon'] ); ?>"></span>
			<span><?php echo esc_html( $edbo_data['label'] ); ?></span>
		</a>
	<?php endforeach; ?>
</nav>
