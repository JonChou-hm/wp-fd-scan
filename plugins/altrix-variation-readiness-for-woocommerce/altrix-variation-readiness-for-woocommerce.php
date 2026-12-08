<?php
/**
 * Plugin Name:       Altrix Variation Readiness for WooCommerce
 * Description:       A free, read-only WooCommerce variation readiness scanner for missing SKUs, prices, and image readiness.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.0.1
 * Author:            Altrix Web
 * Author URI:        https://altrixweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       altrix-variation-readiness-for-woocommerce
 *
 * @package AltrixVariationReadiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ALTRIX_AVR_VERSION', '1.0.0' );
define( 'ALTRIX_AVR_URL', plugin_dir_url( __FILE__ ) );
define( 'ALTRIX_AVR_DEFAULT_BATCH_SIZE', 100 );
define( 'ALTRIX_AVR_MAX_BATCH_SIZE', 200 );
define( 'ALTRIX_AVR_MIN_WP_VERSION', '6.5' );
define( 'ALTRIX_AVR_MIN_PHP_VERSION', '7.4' );
define( 'ALTRIX_AVR_MIN_WC_VERSION', '8.0' );
define( 'ALTRIX_AVR_REQUEST_TIMEOUT_MS', 30000 );
define( 'ALTRIX_AVR_RETRY_LIMIT', 1 );

/**
 * Whether WooCommerce is active.
 *
 * @return bool
 */
function altrix_avr_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Dependency notice.
 *
 * @return void
 */
function altrix_avr_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) || altrix_avr_is_woocommerce_active() ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'Altrix Variation Readiness:', 'altrix-variation-readiness-for-woocommerce' ),
		esc_html__( 'WooCommerce is not active. Install and activate WooCommerce before using the scanner.', 'altrix-variation-readiness-for-woocommerce' )
	);
}
add_action( 'admin_notices', 'altrix_avr_woocommerce_missing_notice' );

/**
 * Declare HPOS compatibility.
 *
 * @return void
 */
function altrix_avr_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'altrix_avr_declare_hpos_compatibility' );

/**
 * Compatibility information.
 *
 * @return array
 */
function altrix_avr_get_compatibility_status() {
	$wp_version = (string) get_bloginfo( 'version' );
	$wc_version = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '0';

	return array(
		'wordpress_ok'   => version_compare( $wp_version, ALTRIX_AVR_MIN_WP_VERSION, '>=' ),
		'php_ok'         => version_compare( PHP_VERSION, ALTRIX_AVR_MIN_PHP_VERSION, '>=' ),
		'woocommerce_ok' => altrix_avr_is_woocommerce_active() && version_compare( $wc_version, ALTRIX_AVR_MIN_WC_VERSION, '>=' ),
		'wordpress'      => $wp_version,
		'php'            => PHP_VERSION,
		'woocommerce'    => $wc_version,
	);
}

/**
 * Register page.
 *
 * @return void
 */
function altrix_avr_register_admin_menu() {
	if ( ! altrix_avr_is_woocommerce_active() ) {
		return;
	}

	add_submenu_page(
		'woocommerce',
		__( 'Altrix Variation Readiness', 'altrix-variation-readiness-for-woocommerce' ),
		__( 'Variation Readiness', 'altrix-variation-readiness-for-woocommerce' ),
		'manage_woocommerce',
		'altrix-variation-readiness',
		'altrix_avr_render_admin_page'
	);
}
add_action( 'admin_menu', 'altrix_avr_register_admin_menu', 99 );

/**
 * Plugin action link.
 *
 * @param array $links Existing links.
 * @return array
 */
function altrix_avr_plugin_action_links( $links ) {
	if ( altrix_avr_is_woocommerce_active() && current_user_can( 'manage_woocommerce' ) ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=altrix-variation-readiness' ) ) . '">' .
			esc_html__( 'Open Scanner', 'altrix-variation-readiness-for-woocommerce' ) .
			'</a>'
		);
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'altrix_avr_plugin_action_links' );

/**
 * Admin assets.
 *
 * @param string $hook_suffix Current hook.
 * @return void
 */
function altrix_avr_enqueue_admin_assets( $hook_suffix ) {
	if ( 'woocommerce_page_altrix-variation-readiness' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style(
		'altrix-avr-admin',
		ALTRIX_AVR_URL . 'assets/css/admin.css',
		array(),
		ALTRIX_AVR_VERSION
	);

	wp_enqueue_script(
		'altrix-avr-admin',
		ALTRIX_AVR_URL . 'assets/js/admin.js',
		array(),
		ALTRIX_AVR_VERSION,
		true
	);

	wp_localize_script(
		'altrix-avr-admin',
		'AltrixAVR',
		array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( 'altrix_avr_batch_scan' ),
			'defaultBatchSize' => ALTRIX_AVR_DEFAULT_BATCH_SIZE,
			'requestTimeoutMs' => ALTRIX_AVR_REQUEST_TIMEOUT_MS,
			'retryLimit'       => ALTRIX_AVR_RETRY_LIMIT,
			'strings'          => array(
				'starting'       => __( 'Preparing scan…', 'altrix-variation-readiness-for-woocommerce' ),
				/* translators: 1: current batch number, 2: total number of batches. */
				'scanning'       => __( 'Scanning batch %1$d of %2$d…', 'altrix-variation-readiness-for-woocommerce' ),
				/* translators: 1: variations reviewed, 2: total variations, 3: number of batches processed. */
				'complete'       => __( 'Scan complete. %1$d of %2$d variations reviewed in %3$d batch(es).', 'altrix-variation-readiness-for-woocommerce' ),
				/* translators: 1: variations reviewed before cancellation, 2: total variations. */
				'cancelled'      => __( 'Scan cancelled after %1$d of %2$d variations.', 'altrix-variation-readiness-for-woocommerce' ),
				'failed'         => __( 'The scan stopped because of an error. No product data was changed.', 'altrix-variation-readiness-for-woocommerce' ),
				/* translators: %1$d: batch number being retried. */
				'retrying'       => __( 'Retrying batch %1$d after a temporary error…', 'altrix-variation-readiness-for-woocommerce' ),
				'timeout'        => __( 'The scan request timed out. No product data was changed.', 'altrix-variation-readiness-for-woocommerce' ),
				'catalogChanged' => __( 'The variation catalog changed while scanning. Run a fresh scan for a consistent report.', 'altrix-variation-readiness-for-woocommerce' ),
				'filterEmpty'    => __( 'No scanned variations match the current search and filters.', 'altrix-variation-readiness-for-woocommerce' ),
				'ready'          => __( 'Ready', 'altrix-variation-readiness-for-woocommerce' ),
				'warning'        => __( 'Warning', 'altrix-variation-readiness-for-woocommerce' ),
				'ok'             => __( 'OK', 'altrix-variation-readiness-for-woocommerce' ),
				'missing'        => __( 'Missing', 'altrix-variation-readiness-for-woocommerce' ),
				'editProduct'    => __( 'Edit Product', 'altrix-variation-readiness-for-woocommerce' ),
				/* translators: 1: current results page, 2: total results pages. */
				'pageOf'         => __( 'Page %1$d of %2$d', 'altrix-variation-readiness-for-woocommerce' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'altrix_avr_enqueue_admin_assets' );

/**
 * Human-readable variation attributes.
 *
 * @param WC_Product_Variation $variation Variation.
 * @return string
 */
function altrix_avr_get_variation_attributes_text( $variation ) {
	$formatted = array();

	foreach ( $variation->get_variation_attributes() as $key => $value ) {
		$taxonomy = str_replace( 'attribute_', '', $key );
		$label    = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $taxonomy ) : $taxonomy;
		$display  = $value;

		if ( '' === $value ) {
			$display = __( 'Any', 'altrix-variation-readiness-for-woocommerce' );
		} elseif ( taxonomy_exists( $taxonomy ) ) {
			$term = get_term_by( 'slug', $value, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$display = $term->name;
			}
		}

		$formatted[] = sprintf( '%1$s: %2$s', $label, $display );
	}

	return empty( $formatted )
		? __( 'No variation attributes found', 'altrix-variation-readiness-for-woocommerce' )
		: implode( ', ', $formatted );
}

/**
 * Image status.
 *
 * @param WC_Product_Variation $variation Variation.
 * @return array
 */
function altrix_avr_get_image_status( $variation ) {
	if ( (int) $variation->get_image_id( 'edit' ) > 0 ) {
		return array(
			'code'  => 'variation',
			'label' => __( 'Variation image', 'altrix-variation-readiness-for-woocommerce' ),
		);
	}

	$parent_id = (int) $variation->get_parent_id();
	if ( $parent_id > 0 ) {
		$parent = wc_get_product( $parent_id );
		if ( $parent && (int) $parent->get_image_id() > 0 ) {
			return array(
				'code'  => 'parent',
				'label' => __( 'Parent image fallback', 'altrix-variation-readiness-for-woocommerce' ),
			);
		}
	}

	return array(
		'code'  => 'missing',
		'label' => __( 'No usable image', 'altrix-variation-readiness-for-woocommerce' ),
	);
}

/**
 * Empty summary.
 *
 * @return array
 */
function altrix_avr_empty_summary() {
	return array(
		'ready'                 => 0,
		'warnings'              => 0,
		'with_issues'           => 0,
		'missing_sku'           => 0,
		'missing_price'         => 0,
		'variation_image'       => 0,
		'parent_image_fallback' => 0,
		'missing_image'         => 0,
	);
}

/**
 * Build a result row.
 *
 * @param int $variation_id Variation ID.
 * @return array|null
 */
function altrix_avr_build_result_row( $variation_id ) {
	$variation = wc_get_product( $variation_id );

	if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
		return null;
	}

	$parent_id     = (int) $variation->get_parent_id();
	$parent        = $parent_id ? wc_get_product( $parent_id ) : false;
	$sku           = (string) $variation->get_sku( 'edit' );
	$price         = (string) $variation->get_price( 'edit' );
	$missing_sku   = '' === trim( $sku );
	$missing_price = '' === $price;
	$image_status  = altrix_avr_get_image_status( $variation );
	$missing_image = 'missing' === $image_status['code'];
	$warning       = 'parent' === $image_status['code'];
	$issue_count   = (int) $missing_sku + (int) $missing_price + (int) $missing_image;

	if ( $parent ) {
		$product_name = $parent->get_name();
	} else {
		/* translators: %d: WooCommerce parent product ID. */
		$product_name = sprintf( __( 'Product #%d', 'altrix-variation-readiness-for-woocommerce' ), $parent_id );
	}

	return array(
		'variation_id'         => (int) $variation_id,
		'parent_id'            => $parent_id,
		'product_name'         => $product_name,
		'attributes'           => altrix_avr_get_variation_attributes_text( $variation ),
		'sku'                  => $sku,
		'price'                => $price,
		'missing_sku'          => $missing_sku,
		'missing_price'        => $missing_price,
		'image_code'           => $image_status['code'],
		'image_label'          => $image_status['label'],
		'missing_image'        => $missing_image,
		'parent_image_fallback'=> $warning,
		'issue_count'          => $issue_count,
		'has_warning'          => $warning,
		'edit_url'             => $parent_id ? get_edit_post_link( $parent_id, 'raw' ) : '',
	);
}

/**
 * Add row to summary.
 *
 * @param array $summary Summary.
 * @param array $row Row.
 * @return array
 */
function altrix_avr_add_row_to_summary( $summary, $row ) {
	if ( ! empty( $row['missing_sku'] ) ) {
		++$summary['missing_sku'];
	}
	if ( ! empty( $row['missing_price'] ) ) {
		++$summary['missing_price'];
	}
	if ( ! empty( $row['missing_image'] ) ) {
		++$summary['missing_image'];
	}
	if ( ! empty( $row['parent_image_fallback'] ) ) {
		++$summary['parent_image_fallback'];
	}
	if ( 'variation' === $row['image_code'] ) {
		++$summary['variation_image'];
	}

	if ( ! empty( $row['issue_count'] ) ) {
		++$summary['with_issues'];
	} elseif ( ! empty( $row['has_warning'] ) ) {
		++$summary['warnings'];
	} else {
		++$summary['ready'];
	}

	return $summary;
}

/**
 * Scan one batch.
 *
 * @param int $page Page.
 * @param int $batch_size Batch size.
 * @return array
 */
function altrix_avr_scan_batch( $page, $batch_size ) {
	$page       = max( 1, absint( $page ) );
	$batch_size = min( ALTRIX_AVR_MAX_BATCH_SIZE, max( 1, absint( $batch_size ) ) );

	$query = new WP_Query(
		array(
			'post_type'              => 'product_variation',
			'post_status'            => array( 'publish', 'private' ),
			'posts_per_page'         => $batch_size,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);

	$rows    = array();
	$summary = altrix_avr_empty_summary();

	foreach ( $query->posts as $variation_id ) {
		$row = altrix_avr_build_result_row( $variation_id );
		if ( ! $row ) {
			continue;
		}
		$rows[]  = $row;
		$summary = altrix_avr_add_row_to_summary( $summary, $row );
	}

	return array(
		'page'          => $page,
		'batch_size'    => $batch_size,
		'total_found'   => (int) $query->found_posts,
		'total_pages'   => (int) $query->max_num_pages,
		'catalog_total' => (int) $query->found_posts,
		'rows'          => $rows,
		'summary'       => $summary,
	);
}

/**
 * AJAX scanner.
 *
 * @return void
 */
function altrix_avr_ajax_scan_batch() {
	check_ajax_referer( 'altrix_avr_batch_scan', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error(
			array( 'message' => __( 'You do not have permission to scan WooCommerce variations.', 'altrix-variation-readiness-for-woocommerce' ) ),
			403
		);
	}

	if ( ! altrix_avr_is_woocommerce_active() ) {
		wp_send_json_error(
			array( 'message' => __( 'WooCommerce is not active.', 'altrix-variation-readiness-for-woocommerce' ) ),
			400
		);
	}

	$page       = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;
	$batch_size = isset( $_POST['batch_size'] ) ? absint( wp_unslash( $_POST['batch_size'] ) ) : ALTRIX_AVR_DEFAULT_BATCH_SIZE;

	wp_send_json_success( altrix_avr_scan_batch( $page, $batch_size ) );
}
add_action( 'wp_ajax_altrix_avr_scan_batch', 'altrix_avr_ajax_scan_batch' );

/**
 * Admin page.
 *
 * @return void
 */
function altrix_avr_render_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$compat = altrix_avr_get_compatibility_status();
	?>
	<div class="wrap altrix-avr-wrap">
		<h1><?php echo esc_html__( 'Altrix Variation Readiness for WooCommerce', 'altrix-variation-readiness-for-woocommerce' ); ?></h1>
		<p class="altrix-avr-lead"><?php echo esc_html__( 'A free, read-only scanner for common WooCommerce variation readiness issues.', 'altrix-variation-readiness-for-woocommerce' ); ?></p>

		<div class="altrix-avr-card">
			<h2><?php echo esc_html__( 'System & Compatibility', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr><th><?php echo esc_html__( 'Plugin version', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( ALTRIX_AVR_VERSION ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'WordPress', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( $compat['wordpress'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'WooCommerce', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( $compat['woocommerce'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'PHP', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( $compat['php'] ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Minimum WordPress', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( ALTRIX_AVR_MIN_WP_VERSION . '+ — ' . ( $compat['wordpress_ok'] ? 'Pass' : 'Fail' ) ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Minimum WooCommerce', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( ALTRIX_AVR_MIN_WC_VERSION . '+ — ' . ( $compat['woocommerce_ok'] ? 'Pass' : 'Fail' ) ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Minimum PHP', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html( ALTRIX_AVR_MIN_PHP_VERSION . '+ — ' . ( $compat['php_ok'] ? 'Pass' : 'Fail' ) ); ?></td></tr>
					<tr><th><?php echo esc_html__( 'Product changes', 'altrix-variation-readiness-for-woocommerce' ); ?></th><td><?php echo esc_html__( 'None — scanner is read-only', 'altrix-variation-readiness-for-woocommerce' ); ?></td></tr>
				</tbody>
			</table>
		</div>

		<div class="altrix-avr-card">
			<h2><?php echo esc_html__( 'Variation Readiness Scanner', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<p><?php echo esc_html__( 'Checks every WooCommerce variation for missing SKU, missing effective price, and image readiness.', 'altrix-variation-readiness-for-woocommerce' ); ?></p>
			<ul>
				<li><?php echo esc_html__( 'Missing SKU is a blocking issue.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Missing effective price is a blocking issue.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'No variation or parent image is a blocking issue.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Using the parent product image is a warning.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
			</ul>

			<div class="altrix-avr-scan-controls">
				<label for="altrix-avr-batch-size"><?php echo esc_html__( 'Batch size', 'altrix-variation-readiness-for-woocommerce' ); ?></label>
				<select id="altrix-avr-batch-size">
					<option value="25"><?php echo esc_html__( '25', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					<option value="50"><?php echo esc_html__( '50', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					<option value="100" selected><?php echo esc_html__( '100 (recommended)', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					<option value="200"><?php echo esc_html__( '200', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
				</select>
				<button type="button" class="button button-primary" id="altrix-avr-start-scan"><?php echo esc_html__( 'Start Scan', 'altrix-variation-readiness-for-woocommerce' ); ?></button>
				<button type="button" class="button" id="altrix-avr-cancel-scan" disabled><?php echo esc_html__( 'Cancel Scan', 'altrix-variation-readiness-for-woocommerce' ); ?></button>
			</div>

			<div class="altrix-avr-progress" id="altrix-avr-progress-panel" hidden>
				<div class="altrix-avr-progress-line">
					<strong id="altrix-avr-progress-label"></strong>
					<span id="altrix-avr-progress-count"></span>
				</div>
				<progress id="altrix-avr-progress" max="100" value="0">0%</progress>
				<p class="description" id="altrix-avr-progress-detail"></p>
			</div>
		</div>

		<div class="altrix-avr-card" id="altrix-avr-results-card">
			<h2><?php echo esc_html__( 'Variation Readiness Results', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<p id="altrix-avr-results-summary"><?php echo esc_html__( 'Run a scan to review variations.', 'altrix-variation-readiness-for-woocommerce' ); ?></p>

			<div class="altrix-avr-summary-grid">
				<div><strong id="altrix-avr-count-missing-sku">0</strong><span><?php echo esc_html__( 'Missing SKU', 'altrix-variation-readiness-for-woocommerce' ); ?></span></div>
				<div><strong id="altrix-avr-count-missing-price">0</strong><span><?php echo esc_html__( 'Missing price', 'altrix-variation-readiness-for-woocommerce' ); ?></span></div>
				<div><strong id="altrix-avr-count-missing-image">0</strong><span><?php echo esc_html__( 'No usable image', 'altrix-variation-readiness-for-woocommerce' ); ?></span></div>
				<div><strong id="altrix-avr-count-parent-image">0</strong><span><?php echo esc_html__( 'Parent image fallback', 'altrix-variation-readiness-for-woocommerce' ); ?></span></div>
			</div>

			<div class="notice inline" id="altrix-avr-result-notice" hidden><p></p></div>

			<div class="altrix-avr-filters">
				<div>
					<label for="altrix-avr-search"><?php echo esc_html__( 'Search', 'altrix-variation-readiness-for-woocommerce' ); ?></label>
					<input type="search" id="altrix-avr-search" placeholder="<?php echo esc_attr__( 'Product, SKU, attributes or ID', 'altrix-variation-readiness-for-woocommerce' ); ?>">
				</div>
				<div>
					<label for="altrix-avr-status-filter"><?php echo esc_html__( 'Status', 'altrix-variation-readiness-for-woocommerce' ); ?></label>
					<select id="altrix-avr-status-filter">
						<option value="all"><?php echo esc_html__( 'All variations', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="attention"><?php echo esc_html__( 'Needs attention', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="problem"><?php echo esc_html__( 'Blocking issues only', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="warning"><?php echo esc_html__( 'Warnings only', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="ready"><?php echo esc_html__( 'Ready only', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					</select>
				</div>
				<div>
					<label for="altrix-avr-issue-filter"><?php echo esc_html__( 'Issue type', 'altrix-variation-readiness-for-woocommerce' ); ?></label>
					<select id="altrix-avr-issue-filter">
						<option value="all"><?php echo esc_html__( 'Any issue type', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="missing-sku"><?php echo esc_html__( 'Missing SKU', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="missing-price"><?php echo esc_html__( 'Missing price', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="missing-image"><?php echo esc_html__( 'No usable image', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="parent-image"><?php echo esc_html__( 'Parent image fallback', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					</select>
				</div>
				<div class="altrix-avr-filter-button">
					<button type="button" class="button" id="altrix-avr-reset-filters"><?php echo esc_html__( 'Reset filters', 'altrix-variation-readiness-for-woocommerce' ); ?></button>
				</div>
			</div>

			<div class="altrix-avr-results-toolbar">
				<p class="description" id="altrix-avr-visible-count">0</p>
				<div id="altrix-avr-pagination-controls" hidden>
					<label for="altrix-avr-page-size"><?php echo esc_html__( 'Rows per page', 'altrix-variation-readiness-for-woocommerce' ); ?></label>
					<select id="altrix-avr-page-size">
						<option value="25" selected><?php echo esc_html__( '25', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="50"><?php echo esc_html__( '50', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
						<option value="100"><?php echo esc_html__( '100', 'altrix-variation-readiness-for-woocommerce' ); ?></option>
					</select>
					<button type="button" class="button" id="altrix-avr-prev-page"><?php echo esc_html__( 'Previous', 'altrix-variation-readiness-for-woocommerce' ); ?></button>
					<span id="altrix-avr-page-label"><?php echo esc_html__( 'Page 1 of 1', 'altrix-variation-readiness-for-woocommerce' ); ?></span>
					<button type="button" class="button" id="altrix-avr-next-page"><?php echo esc_html__( 'Next', 'altrix-variation-readiness-for-woocommerce' ); ?></button>
				</div>
			</div>

			<div class="altrix-avr-table-scroll">
				<table class="widefat striped" id="altrix-avr-results-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Variation', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Attributes', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'SKU', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Price', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Image', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Status', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Action', 'altrix-variation-readiness-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>

			<div class="notice notice-info inline" id="altrix-avr-no-filter-results" hidden>
				<p><?php echo esc_html__( 'No scanned variations match the current search and filters.', 'altrix-variation-readiness-for-woocommerce' ); ?></p>
			</div>
		</div>

		<div class="altrix-avr-card">
			<h2><?php echo esc_html__( 'How to Use', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<ol>
				<li><?php echo esc_html__( 'Click Start Scan and wait for the scan to complete.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Review Ready, Warnings, Blocking issues, and the individual counters.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Use Search, Status, and Issue type to narrow results.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Use Edit Product to make corrections manually in WooCommerce, then run a fresh scan.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
			</ol>
		</div>

		<div class="altrix-avr-card altrix-avr-pro-card">
			<h2><?php echo esc_html__( 'Need more reporting tools?', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<p>
				<?php echo esc_html__( 'A separate commercial edition from Altrix Web adds advanced attribute validation, stock warnings, and CSV reporting.', 'altrix-variation-readiness-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( 'https://altrixweb.com/altrix-woo-variation-check/' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Learn about the commercial edition', 'altrix-variation-readiness-for-woocommerce' ); ?></a>
			</p>
		</div>

		<div class="altrix-avr-card">
			<h2><?php echo esc_html__( 'Privacy & Safety', 'altrix-variation-readiness-for-woocommerce' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'The scanner reads WooCommerce product and variation data needed for the report.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'No product or variation records are modified by the scanner.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'No custom database tables are created.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'No store data is sent to Altrix Web or another external service.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
				<li><?php echo esc_html__( 'Scan results remain in the current browser page and are cleared on reload.', 'altrix-variation-readiness-for-woocommerce' ); ?></li>
			</ul>
		</div>
	</div>
	<?php
}
