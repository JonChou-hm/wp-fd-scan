<?php
/**
 * Flowvia branded admin header.
 *
 * @var string $title
 * @var string $plugin_name
 * @var string $version
 * @var string $logo_url
 * @var string $home_url
 * @var string $docs_url
 * @var string $support_url
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

defined( 'ABSPATH' ) || exit;
?>
<header class="fv-brand">
	<a class="fv-brand__logo" href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener noreferrer">
		<img src="<?php echo esc_url( $logo_url ); ?>" alt="Flowvia" width="148" height="40">
	</a>
	<div class="fv-brand__title">
		<span class="fv-brand__product"><?php echo esc_html( $plugin_name ); ?></span>
		<h1><?php echo esc_html( $title ); ?></h1>
	</div>
	<span class="fv-brand__version" title="<?php esc_attr_e( 'Installed version', 'flowvia-auto-print-packing-slips' ); ?>">v<?php echo esc_html( $version ); ?></span>
	<nav class="fv-brand__links" aria-label="<?php esc_attr_e( 'Help links', 'flowvia-auto-print-packing-slips' ); ?>">
		<a class="fv-brand__link" href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer">
			<span class="dashicons dashicons-book-alt" aria-hidden="true"></span><?php esc_html_e( 'Documentation', 'flowvia-auto-print-packing-slips' ); ?>
		</a>
		<a class="fv-brand__link fv-brand__link--primary" href="<?php echo esc_url( $support_url ); ?>" target="_blank" rel="noopener noreferrer">
			<span class="dashicons dashicons-sos" aria-hidden="true"></span><?php esc_html_e( 'Support', 'flowvia-auto-print-packing-slips' ); ?>
		</a>
	</nav>
</header>
<hr class="wp-header-end">
