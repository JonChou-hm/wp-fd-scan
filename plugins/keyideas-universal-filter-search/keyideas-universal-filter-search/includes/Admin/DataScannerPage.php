<?php
/**
 * Data scanner admin page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

use KeyideasUniversalFilterSearch\Core\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the data scanner screen.
 */
class DataScannerPage {

	/**
	 * Render the data scanner page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) );
		}

		$settings     = SetupWizardPage::get_settings();
		$post_type    = 'product';
		$summary      = SetupWizardPage::get_scan_summary( $post_type );
		$report       = SetupWizardPage::get_scan_report( $post_type );
		$industries   = SetupWizardPage::get_industries();
		$industry     = isset( $industries[ $settings['industry'] ] ) ? $settings['industry'] : 'apparel';
		$filters      = ! empty( $settings['filters'] ) ? $settings['filters'] : $industries[ $industry ]['filters'];
		$match_rows   = SetupWizardPage::get_match_rows( $filters, $post_type, $settings['match_strategy'] );
		$term_rows    = SetupWizardPage::get_term_mapping_rows( $filters, $industry, $post_type, $settings['match_strategy'] );
		$last_scan    = self::get_last_scan( $post_type );
		?>
		<div class="wrap kufs-admin-page kufs-admin-surface">
			<div class="kufs-page-heading">
				<div>
					<h1><?php esc_html_e( 'Data Scanner', 'keyideas-universal-filter-search' ); ?></h1>
					<p><?php esc_html_e( 'Scan current site sources and cache a readable report for setup and suggestions.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			</div>

			<?php if ( isset( $_GET['kufs_status'] ) && 'scan_saved' === $_GET['kufs_status'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Scan completed and cached.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['kufs_status'] ) && 'created' === $_GET['kufs_status'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php
				$created_data  = isset( $settings['created_data'] ) && is_array( $settings['created_data'] ) ? $settings['created_data'] : array();
				$created_total = ( isset( $created_data['attributes'] ) ? (int) $created_data['attributes'] : 0 ) + ( isset( $created_data['terms'] ) ? (int) $created_data['terms'] : 0 );
				?>
				<?php if ( $created_total > 0 ) : ?>
					<div class="notice notice-success is-dismissible">
						<p>
							<?php
							printf(
								/* translators: %d: number of attributes and terms created. */
								esc_html__( 'Created %d missing attribute(s)/term(s).', 'keyideas-universal-filter-search' ),
								absint( $created_total )
							);
							?>
						</p>
					</div>
				<?php else : ?>
					<div class="notice notice-warning is-dismissible">
						<p><?php esc_html_e( 'Nothing was created - the selected items already existed, or none were selected.', 'keyideas-universal-filter-search' ); ?></p>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			kufs_render_admin_template(
				'admin-settings/data-scanner/data-scanner',
				array(
					'post_type' => $post_type,
					'summary'   => $summary,
					'last_scan' => $last_scan,
					'report'    => $report,
				)
			);
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kufs-form-section">
				<?php
?>
				<?php wp_nonce_field( 'kufs_create_missing_data' ); ?>
				<input type="hidden" name="action" value="kufs_create_missing_data" />
				<input type="hidden" name="kufs_post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<?php
				ob_start();
				kufs_render_admin_template( 'admin-settings/shared/attribute-match-table', array( 'match_rows' => $match_rows ) );
				$missing_attributes_content = ob_get_clean();

				kufs_render_admin_template(
					'admin-settings/shared/accordion',
					array(
						'id'           => 'kufs-accordion-missing-attributes',
						'title'        => __( 'Create missing attributes and terms', 'keyideas-universal-filter-search' ),
						'description'  => __( 'Use this when the scan finds recommended filters from the selected industry that do not exist yet. Existing data is reused.', 'keyideas-universal-filter-search' ),
						'default_open' => true,
						'content'      => $missing_attributes_content,
					)
				);
				?>

				<?php
				ob_start();
				kufs_render_admin_template( 'admin-settings/shared/term-mapping-table', array( 'term_rows' => $term_rows ) );
				$term_mapping_content = ob_get_clean();

				kufs_render_admin_template(
					'admin-settings/shared/accordion',
					array(
						'id'           => 'kufs-accordion-term-mapping',
						'title'        => __( 'Term mapping table', 'keyideas-universal-filter-search' ),
						'description'  => '',
						'default_open' => true,
						'content'      => $term_mapping_content,
					)
				);
				?>

				<p class="kufs-button-row">
					<button type="submit" class="kufs-btn-primary"><?php esc_html_e( 'Create selected missing data', 'keyideas-universal-filter-search' ); ?></button>
					<a class="kufs-btn-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . AdminMenu::SETUP_PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Open setup wizard', 'keyideas-universal-filter-search' ); ?></a>
				</p>
				<?php
?>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle manual scan action.
	 *
	 * @return void
	 */
	public function handle_run_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run scans.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_run_data_scan' );

		$post_type = 'product';

		self::save_scan( $post_type );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => AdminMenu::DATA_SCANNER_PAGE_SLUG,
					'kufs_post_type' => $post_type,
					'kufs_status' => 'scan_saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle missing data creation from scanner.
	 *
	 * @return void
	 */
	public function handle_create_missing_data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to create setup data.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_create_missing_data' );
$settings   = SetupWizardPage::get_settings();
		$post_type  = 'product';
		$industries = SetupWizardPage::get_industries();
		$industry   = isset( $industries[ $settings['industry'] ] ) ? $settings['industry'] : 'apparel';

		$settings['industry'] = $industry;
		$settings['filters']  = ! empty( $settings['filters'] ) ? $settings['filters'] : $industries[ $industry ]['filters'];

		$attribute_keys = isset( $_POST['create_attribute_filters'] ) && is_array( $_POST['create_attribute_filters'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['create_attribute_filters'] ) ) : array();
		$posted_terms   = isset( $_POST['create_term_values'] ) && is_array( $_POST['create_term_values'] ) ? map_deep( wp_unslash( $_POST['create_term_values'] ), 'sanitize_text_field' ) : array();
		$term_values    = array();

		foreach ( $posted_terms as $filter_key => $terms ) {
			if ( ! is_array( $terms ) ) {
				continue;
			}

			$term_values[ sanitize_key( $filter_key ) ] = array_values( array_filter( array_map( 'sanitize_text_field', $terms ) ) );
		}

		$settings['post_type']                  = $post_type;
		$settings['create_missing_attributes']  = ! empty( $attribute_keys );
		$settings['create_missing_terms']       = ! empty( $term_values );
		$settings['create_attribute_filters']   = $attribute_keys;
		$settings['create_term_values']         = $term_values;
		$settings['created_data']               = SetupWizardPage::create_missing_data( $settings );
		$settings['updated_at']                 = current_time( 'mysql' );

		update_option( SetupWizardPage::OPTION_NAME, $settings, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => AdminMenu::DATA_SCANNER_PAGE_SLUG,
					'kufs_post_type' => $settings['post_type'],
					'kufs_status'    => 'created',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Cache a scan report.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	private static function save_scan( $post_type ) {
		global $wpdb;

		$tables           = Installer::get_table_names();
		$scan_cache_table = esc_sql( $tables['scan_cache'] );
		$payload          = array(
			'summary' => SetupWizardPage::get_scan_summary( $post_type ),
			'report'  => SetupWizardPage::get_scan_report( $post_type ),
		);
		$now              = current_time( 'mysql' );

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$scan_cache_table,
			array(
				'cache_key'    => 'admin_scan_' . $post_type,
				'post_type'    => $post_type,
				'source_type'  => 'admin_scan',
				'payload_json' => wp_json_encode( $payload ),
				'checksum'     => md5( wp_json_encode( $payload ) ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Return cached scan metadata.
	 *
	 * @param string $post_type Post type.
	 * @return array<string, string>|null
	 */
	private static function get_last_scan( $post_type ) {
		global $wpdb;

		$tables           = Installer::get_table_names();
		$scan_cache_table = esc_sql( $tables['scan_cache'] );
		$row              = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT updated_at FROM {$scan_cache_table} WHERE cache_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'admin_scan_' . $post_type
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}
}
