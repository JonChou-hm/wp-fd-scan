<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$logoimg = plugins_url( '../assets/img/role-manager-logo.png', __FILE__ );
$guides  = array(
	array(
		'label' => 'How to Set Up and Create a Custom Role in WordPress',
		'url'   => 'https://digages.com/article/how-to-set-up-and-create-a-custom-role-in-wordpress/',
	),
	array(
		'label' => 'Understanding the Settings in Role Manager',
		'url'   => 'https://digages.com/article/understanding-the-settings-in-role-manager/',
	),
	array(
		'label' => 'How to Create a Store Manager Role for WooCommerce',
		'url'   => 'https://digages.com/article/how-to-create-a-store-manager-role-for-woocommerce/',
	),
	array(
		'label' => 'How to Create an Inventory Manager Role for WooCommerce',
		'url'   => 'https://digages.com/article/how-to-create-an-inventory-manager-role-for-woocommerce/',
	),
	array(
		'label' => 'How to Create a Customer Support Role for WordPress & WooCommerce',
		'url'   => 'https://digages.com/article/how-to-create-a-customer-support-role-for-wordpress-woocommerce/',
	),
	array(
		'label' => 'How Agencies Can Safely Give Clients Limited WordPress Access',
		'url'   => 'https://digages.com/how-agencies-can-safely-give-clients-limited-wordpress-access/',
	),
	array(
		'label' => 'WooCommerce Staff Management Guide for Growing Stores',
		'url'   => 'https://digages.com/woocommerce-staff-management-guide-for-growing-stores/',
	),
	array(
		'label' => 'All Role Manager Documentation',
		'url'   => 'https://digages.com/digages-role-manager/',
	),
);
?>

<section class="ddi-help-center">
	<div class="ddi-help-center-main">
		<div class="ddi-help-product">
			<div class="ddi-help-logo"><img src="<?php echo esc_url( $logoimg ); ?>" alt=""></div>
			<div>
				<h2><?php esc_html_e( 'Digages Role Manager', 'digages-role-manager' ); ?></h2>
				<p><?php esc_html_e( 'Create custom WordPress roles, control the admin pages and actions each role can use, and import ready-made roles for supported Digages plugins.', 'digages-role-manager' ); ?></p>
				<div class="ddi-help-actions">
					<a class="ddi-help-btn is-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-edit-role' ) ); ?>"><?php esc_html_e( 'Create a Role', 'digages-role-manager' ); ?></a>
					<a class="ddi-help-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-role-templates' ) ); ?>"><i class="ph ph-gear"></i> <?php esc_html_e( 'Import Role Templates', 'digages-role-manager' ); ?></a>
					<a class="ddi-help-btn" href="https://digages.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About Digages', 'digages-role-manager' ); ?></a>
				</div>
			</div>
		</div>

		<div class="ddi-help-links">
			<a href="https://wordpress.org/support/plugin/digages-role-manager/reviews/#new-post" target="_blank" rel="noopener noreferrer"><i class="ph-fill ph-star"></i> <?php esc_html_e( 'Write a Review', 'digages-role-manager' ); ?></a>
			<a href="https://digages.com/contact/" target="_blank" rel="noopener noreferrer"><i class="ph-fill ph-lightbulb"></i> <?php esc_html_e( 'Suggest a Feature', 'digages-role-manager' ); ?></a>
			<a href="https://digages.com/contact/#form" target="_blank" rel="noopener noreferrer"><i class="ph-fill ph-bug"></i> <?php esc_html_e( 'Report a Bug', 'digages-role-manager' ); ?></a>
			<a href="https://digages.com/docs/#ticket" target="_blank" rel="noopener noreferrer"><i class="ph-fill ph-question"></i> <?php esc_html_e( 'Get Support', 'digages-role-manager' ); ?></a>
		</div>
	</div>

	<div class="ddi-help-guides">
		<h3><?php esc_html_e( 'Popular Guides', 'digages-role-manager' ); ?></h3>
		<div class="ddi-help-guide-grid">
			<?php foreach ( $guides as $guide ) : ?>
				<a href="<?php echo esc_url( $guide['url'] ); ?>" target="_blank" rel="noopener noreferrer"><i class="ph-fill ph-file-text"></i> <?php echo esc_html( $guide['label'] ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>
</section>
