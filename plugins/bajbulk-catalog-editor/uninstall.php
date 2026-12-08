<?php
/**
 * Plugin uninstall script.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Clean up plugin options.
$options = array(
	'bajbulk_version',
	'bajbulk_products_per_page',
	'bajbulk_low_stock_threshold',
	'bajbulk_csv_delimiter',
	'bajbulk_default_export_fields',
);

foreach ( $options as $option ) {
	delete_option( $option );
}
