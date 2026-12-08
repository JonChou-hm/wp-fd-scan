<?php
/**
 * Filter sets admin page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

use KeyideasUniversalFilterSearch\Core\Installer;
use KeyideasUniversalFilterSearch\Core\ShopAssignment;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and saves filter sets.
 */
class FilterSetsPage {

	/**
	 * Render the filter sets page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) );
		}

		$action = isset( $_GET['kufs_action'] ) ? sanitize_key( wp_unslash( $_GET['kufs_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'edit' === $action ) {
			$filter_set_id = isset( $_GET['filter_set_id'] ) ? absint( $_GET['filter_set_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->render_editor( $filter_set_id );
			return;
		}

		if ( 'new' === $action ) {
			$template_key = isset( $_GET['kufs_template_set'] ) ? sanitize_key( wp_unslash( $_GET['kufs_template_set'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->render_editor( 0, $template_key );
			return;
		}

		$this->render_list();
	}

	/**
	 * Save filter set submissions.
	 *
	 * @return void
	 */
	public function handle_submission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to save filter sets.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_save_filter_set' );
		$filter_set_id = $this->save_filter_set_from_request();

		wp_safe_redirect( $this->get_saved_redirect_url( $filter_set_id ) );
		exit;
	}

	/**
	 * Save filter set submissions over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_submission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to save filter sets.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_save_filter_set' );
		$filter_set_id = $this->save_filter_set_from_request();

		wp_send_json_success(
			array(
				'filterSetId' => $filter_set_id,
				'message'     => __( 'Filter set saved.', 'keyideas-universal-filter-search' ),
				'redirectUrl' => $this->get_saved_redirect_url( $filter_set_id ),
				'editUrl'     => add_query_arg(
					array(
						'page'          => AdminMenu::FILTER_SETS_PAGE_SLUG,
						'kufs_action'   => 'edit',
						'filter_set_id' => $filter_set_id,
						'kufs_status'   => 'saved',
					),
					admin_url( 'admin.php' )
				),
			)
		);
	}

	/**
	 * Save only a filter set status over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_status_toggle() {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to update filter sets.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_filter_set_status' );

		$filter_set_id = isset( $_POST['filter_set_id'] ) ? absint( wp_unslash( $_POST['filter_set_id'] ) ) : 0;
		$status        = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $filter_set_id || ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid filter set status request.', 'keyideas-universal-filter-search' ) ), 400 );
		}

		if ( empty( self::get_filter_set( $filter_set_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Filter set not found.', 'keyideas-universal-filter-search' ) ), 404 );
		}

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );
		$now               = current_time( 'mysql' );
		$result            = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$filter_sets_table,
			array(
				'status'     => $status,
				'updated_at' => $now,
			),
			array( 'id' => $filter_set_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Could not update the filter set status.', 'keyideas-universal-filter-search' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'filterSetId' => $filter_set_id,
				'status'      => $status,
				'statusLabel' => 'active' === $status ? __( 'Active', 'keyideas-universal-filter-search' ) : __( 'Inactive', 'keyideas-universal-filter-search' ),
				'updatedAt'   => $now,
				'activeCount' => self::get_active_filter_set_count(),
				'message'     => __( 'Filter set status updated.', 'keyideas-universal-filter-search' ),
			)
		);
	}

	/**
	 * Save filter set data from the current request.
	 *
	 * Nonce verified by the caller (check_admin_referer/check_ajax_referer in
	 * handle_submission()/handle_ajax_submission()) before this method runs.
	 *
	 * @return int Saved filter set ID.
	 */
	private function save_filter_set_from_request() {
		global $wpdb;
// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by caller, see docblock above.

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );
		$filter_set_id = isset( $_POST['filter_set_id'] ) ? absint( $_POST['filter_set_id'] ) : 0;
		$name          = isset( $_POST['filter_set_name'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_set_name'] ) ) : '';
		$post_type     = 'product';
		$status        = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		$assignment    = 'categories';
		$category_ids  = isset( $_POST['assignment_category_ids'] ) && is_array( $_POST['assignment_category_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['assignment_category_ids'] ) ) ) ) ) : array();
		$all_category_ids = self::get_all_product_category_ids();
		$frontend_behavior = 'ajax';
		$apply_button_mode = isset( $_POST['apply_button_mode'] ) ? sanitize_key( wp_unslash( $_POST['apply_button_mode'] ) ) : 'show';
		$pagination_mode   = isset( $_POST['pagination_mode'] ) ? sanitize_key( wp_unslash( $_POST['pagination_mode'] ) ) : 'off';
		$pagination_per_page = isset( $_POST['pagination_per_page'] ) ? absint( wp_unslash( $_POST['pagination_per_page'] ) ) : 12;
		$free_template_key = isset( $_POST['free_template_key'] ) ? sanitize_key( wp_unslash( $_POST['free_template_key'] ) ) : '';
		$posted_items  = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? self::sanitize_posted_items( wp_unslash( $_POST['items'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field in sanitize_posted_items().

		// The AJAX save sends items as one JSON field so large sets stay under max_input_vars.
		if ( isset( $_POST['items_json'] ) && is_string( $_POST['items_json'] ) ) {
			$decoded_items = json_decode( wp_unslash( $_POST['items_json'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded data is sanitized field by field in sanitize_posted_items().
			$posted_items  = is_array( $decoded_items ) ? self::sanitize_posted_items( $decoded_items ) : $posted_items;
		}
		$now           = current_time( 'mysql' );
		$existing_set  = $filter_set_id ? self::get_filter_set( $filter_set_id ) : array();

		if ( '' === $name ) {
			$name = __( 'New Filter Set', 'keyideas-universal-filter-search' );
		}

		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = 'active';
		}

		if ( ! empty( $all_category_ids ) ) {
			$category_ids = array_values( array_intersect( $category_ids, $all_category_ids ) );
		}

		$assignment_data = array(
			'productCategoryIds' => $category_ids,
			ShopAssignment::KEY  => ! empty( $_POST['assignment_show_on_shop'] ),
		);

		if ( ! in_array( $apply_button_mode, array( 'show', 'instant' ), true ) ) {
			$apply_button_mode = 'show';
		}


		if ( 'theme' === $pagination_mode ) {
			$pagination_mode = 'off';
		}

		$pagination_options = array( 'off', 'plugin', 'infinite' );
		if ( ! in_array( $pagination_mode, $pagination_options, true ) ) {
			$pagination_mode = 'off';
		}

		$pagination_per_page = max( 1, min( 96, $pagination_per_page ) );
$settings_json = self::build_settings_json(
			$existing_set,
			array(
				'editedFrom'         => 'filter_sets_screen',
				'frontendBehavior'   => $frontend_behavior,
				'applyButtonMode'    => $apply_button_mode,
				'paginationMode'     => $pagination_mode,
				'paginationPerPage'  => $pagination_per_page,
'assignmentData'     => $assignment_data,
'freeTemplateKey'    => self::is_valid_free_template_key( $free_template_key ) ? $free_template_key : '',
				'lastEditedAt'       => $now,
			)
		);

		$set_data = array(
			'name'            => $name,
			'post_type'       => $post_type,
			'context'         => 'archive',
			'status'          => $status,
			'assignment_type' => $assignment,
			'assignment_data' => wp_json_encode( $assignment_data ),
			'settings_json'   => $settings_json,
			'updated_at'      => $now,
		);

		if ( $filter_set_id && empty( $existing_set ) ) {
			$filter_set_id = 0;
		}

		if ( $filter_set_id ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$filter_sets_table,
				$set_data,
				array( 'id' => $filter_set_id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
		else {
			$filter_set_id = \KeyideasUniversalFilterSearch\Core\FilterSetCreation::create( $set_data );
		}

		if ( ! $filter_set_id ) {
			$message = __( 'The filter set could not be saved. Please try again.', 'keyideas-universal-filter-search' );
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => $message ), 400 );
			}
			wp_die( esc_html( $message ), '', array( 'response' => 400 ) );
		}

		if ( $filter_set_id ) {
			$this->replace_filter_items( $filter_set_id, $posted_items, $now );
			$this->unassign_categories_from_other_filter_sets( $filter_set_id, $category_ids, $now );

			if ( ! empty( $assignment_data[ ShopAssignment::KEY ] ) ) {
				ShopAssignment::unassign_from_other_filter_sets( $filter_set_id );
			}
		}

		return $filter_set_id;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Return the post-save redirect URL.
	 *
	 * @param int $filter_set_id Filter set ID.
	 * @return string
	 */
	private function get_saved_redirect_url( $filter_set_id ) {
		if ( $filter_set_id ) {
			return add_query_arg(
				array(
					'page'          => AdminMenu::FILTER_SETS_PAGE_SLUG,
					'kufs_action'   => 'edit',
					'filter_set_id' => $filter_set_id,
					'kufs_status'   => 'saved',
				),
				admin_url( 'admin.php' )
			);
		}

		return add_query_arg(
			array(
				'page'        => AdminMenu::FILTER_SETS_PAGE_SLUG,
				'kufs_status' => 'saved',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Remove newly assigned categories from every other product filter set.
	 *
	 * @param int        $filter_set_id Current filter set ID.
	 * @param array<int> $category_ids Newly assigned product category IDs.
	 * @param string     $now Current timestamp.
	 * @return void
	 */
	private function unassign_categories_from_other_filter_sets( $filter_set_id, $category_ids, $now ) {
		global $wpdb;

		$category_ids = array_values( array_unique( array_filter( array_map( 'absint', $category_ids ) ) ) );

		if ( empty( $category_ids ) ) {
			return;
		}

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );
		$all_category_ids  = self::get_all_product_category_ids();
		$sets              = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, assignment_type, assignment_data, settings_json FROM {$filter_sets_table} WHERE post_type = 'product' AND id != %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$filter_set_id
			),
			ARRAY_A
		);

		foreach ( $sets as $set ) {
			$assignment_data = self::get_assignment_data( $set );
			$assigned_ids    = isset( $assignment_data['productCategoryIds'] ) && is_array( $assignment_data['productCategoryIds'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $assignment_data['productCategoryIds'] ) ) ) ) : array();

			if ( 'categories' !== $set['assignment_type'] ) {
				$assigned_ids = $all_category_ids;
			}

			$remaining_ids = array_values( array_diff( $assigned_ids, $category_ids ) );

			if ( $remaining_ids === $assigned_ids ) {
				continue;
			}

			$updated_assignment_data = array_merge(
				$assignment_data,
				array(
					'productCategoryIds' => $remaining_ids,
				)
			);
			$settings_json           = self::build_settings_json(
				$set,
				array(
					'assignmentData' => $updated_assignment_data,
					'lastEditedAt'   => $now,
				)
			);

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$filter_sets_table,
				array(
					'assignment_type' => 'categories',
					'assignment_data' => wp_json_encode( $updated_assignment_data ),
					'settings_json'   => $settings_json,
					'updated_at'      => $now,
				),
				array( 'id' => absint( $set['id'] ) ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Render the filter set list.
	 *
	 * @return void
	 */
	private function render_list() {
		$sets        = self::get_filter_sets();
		$list_stats  = self::get_filter_set_list_stats( $sets );
		$new_url     = add_query_arg(
			array(
				'page'        => AdminMenu::FILTER_SETS_PAGE_SLUG,
				'kufs_action' => 'new',
			),
			admin_url( 'admin.php' )
		);
		$setup_url   = admin_url( 'admin.php?page=' . AdminMenu::SETUP_PAGE_SLUG );
		?>
		<div class="wrap kufs-admin-page kufs-admin-surface">
			<div class="kufs-page-heading">
				<div>
					<h1><?php esc_html_e( 'Filter Sets', 'keyideas-universal-filter-search' ); ?></h1>
					<p><?php esc_html_e( 'Manage the saved product filter groups used on WooCommerce archive views.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			</div>

			<?php if ( isset( $_GET['kufs_status'] ) && 'saved' === $_GET['kufs_status'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Filter set saved.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			kufs_render_admin_template(
				'admin-settings/filter-sets/overview',
				array(
					'setup_url' => $setup_url,
					'summary'   => array(
						array(
							'icon'  => 'dashicons-filter',
							'value' => (string) $list_stats['total'],
							'label' => __( 'Saved sets', 'keyideas-universal-filter-search' ),
						),
						array(
							'icon'            => 'dashicons-visibility',
							'value'           => (string) $list_stats['active'],
							'label'           => __( 'Active sets', 'keyideas-universal-filter-search' ),
							'is_active_count' => true,
						),
						array(
							'icon'  => 'dashicons-tag',
							'value' => (string) $list_stats['filters'],
							'label' => __( 'Configured filters', 'keyideas-universal-filter-search' ),
						),
						array(
							'icon'  => 'dashicons-admin-links',
							'value' => (string) $list_stats['category_sets'],
							'label' => __( 'Category-assigned sets', 'keyideas-universal-filter-search' ),
						),
					),
				)
			);
			?>

			<?php
			$kufs_rows = array();
			foreach ( $sets as $set ) {
				$kufs_is_virtual = ! empty( $set['is_virtual'] );
				$kufs_rows[]     = array(
					'id'               => absint( $set['id'] ),
					'name'             => $set['name'],
					'edit_url'         => add_query_arg(
						array(
							'page'               => AdminMenu::FILTER_SETS_PAGE_SLUG,
							'kufs_action'        => 'edit',
							'filter_set_id'      => $kufs_is_virtual ? 0 : absint( $set['id'] ),
							'kufs_template_set'  => ! empty( $set['free_template_key'] ) ? sanitize_key( $set['free_template_key'] ) : '',
						),
						admin_url( 'admin.php' )
					),
					'assignment_label' => self::get_assignment_label( $set['assignment_type'], self::get_assignment_data( $set ) ),
					'filter_count'     => absint( $set['filter_count'] ),
					'is_virtual'       => $kufs_is_virtual,
					'is_active'        => 'active' === $set['status'],
					'updated_at'       => $set['updated_at'],
				);
			}

			kufs_render_admin_template(
				'admin-settings/filter-sets/saved-sets',
				array(
					'rows'       => $kufs_rows,
					'total'      => $list_stats['total'],
					'new_url'    => $new_url,
					'setup_url'  => $setup_url,
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Render the create/edit form.
	 *
	 * @param int $filter_set_id Filter set ID.
	 * @param string $template_key Free template key.
	 * @return void
	 */
	private function render_editor( $filter_set_id, $template_key = '' ) {
$filter_set       = $filter_set_id ? self::get_filter_set( $filter_set_id ) : array();
		$allow_new        = false;
		$enable_defaults  = false;
		$default_set_name = __( 'Filter Set', 'keyideas-universal-filter-search' );
		$editor_title     = __( 'Edit Filter Set', 'keyideas-universal-filter-search' );
		if ( 0 === $filter_set_id ) {
			$allow_new        = true;
			$template         = self::get_free_filter_set_template( sanitize_key( $template_key ) );
			$enable_defaults  = self::get_template_enabled_filters( $template );
			$default_set_name = ! empty( $template['name'] ) ? $template['name'] : __( 'New Filter Set', 'keyideas-universal-filter-search' );
			$editor_title     = __( 'Create Filter Set', 'keyideas-universal-filter-search' );
		}

		if ( empty( $filter_set ) && ! $allow_new ) {
			?>
			<div class="wrap kufs-admin-page kufs-admin-surface">
				<div class="notice notice-error">
					<p><?php esc_html_e( 'Filter set not found.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}

		$items              = $filter_set_id ? self::get_filter_items( $filter_set_id ) : array();
		$item_rows          = self::get_editor_item_rows( $items, $enable_defaults );
		$preset_rows        = array_filter(
			$item_rows,
			static function ( $row, $item_key ) {
				return ! self::is_custom_filter_key( $item_key );
			},
			ARRAY_FILTER_USE_BOTH
		);
		$custom_rows        = array_filter(
			$item_rows,
			static function ( $row, $item_key ) {
				return self::is_custom_filter_key( $item_key );
			},
			ARRAY_FILTER_USE_BOTH
		);
		$settings           = SetupWizardPage::get_settings();
		$industries         = SetupWizardPage::get_industries();
		$selected_industry  = isset( $industries[ $settings['industry'] ] ) ? $settings['industry'] : 'apparel';
		$suggestion_keys    = isset( $industries[ $selected_industry ]['filters'] ) && is_array( $industries[ $selected_industry ]['filters'] ) ? $industries[ $selected_industry ]['filters'] : array();
		$suggestion_rows    = array_filter(
			$preset_rows,
			static function ( $row, $item_key ) use ( $suggestion_keys ) {
				return in_array( $item_key, $suggestion_keys, true );
			},
			ARRAY_FILTER_USE_BOTH
		);
		$assignment_data    = self::get_assignment_data( $filter_set );
		$category_rows      = self::get_product_category_rows();
		$all_category_ids   = array_map(
			static function ( $category_row ) {
				return absint( $category_row['term_id'] );
			},
			$category_rows
		);
		$selected_category_ids = isset( $assignment_data['productCategoryIds'] ) && is_array( $assignment_data['productCategoryIds'] ) ? array_map( 'absint', $assignment_data['productCategoryIds'] ) : array();

		if ( 0 === $filter_set_id || ( isset( $filter_set['assignment_type'] ) && 'categories' !== $filter_set['assignment_type'] ) ) {
			$selected_category_ids = $all_category_ids;
		}

		$list_url           = add_query_arg( array( 'page' => AdminMenu::FILTER_SETS_PAGE_SLUG ), admin_url( 'admin.php' ) );
		$selected_post_type = 'product';
		$source_rows        = self::get_available_source_rows( $selected_post_type );
		$quick_source_rows  = self::get_quick_add_source_rows( $source_rows );
		$quick_filter_keys  = array( 'price', 'sort', 'availability', 'category', 'rating', 'brand' );
$enabled_count = count(
			array_filter(
				$item_rows,
				static function ( $row ) {
					return ! empty( $row['enabled'] ) && ( ! isset( $row['active'] ) || $row['active'] );
				}
			)
		);

		$card_content_by_item_key = array();
		foreach ( $item_rows as $item_key => $row ) {
			ob_start();
			$this->render_filter_editor_fields( $item_key, $row, $source_rows, 'card' );
			$card_content_by_item_key[ $item_key ] = ob_get_clean();
		}

		$preview_control_by_item_key = array();
		foreach ( $item_rows as $item_key => $row ) {
			ob_start();
			self::render_filter_preview_control( $item_key, $row );
			$preview_control_by_item_key[ $item_key ] = ob_get_clean();
		}
		?>
		<div class="wrap kufs-admin-page kufs-admin-surface">
			<div class="kufs-crumbs">
				<a class="kufs-crumbs__back" href="<?php echo esc_url( $list_url ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'Back', 'keyideas-universal-filter-search' ); ?></a>
				<nav class="kufs-crumbs__trail" aria-label="<?php esc_attr_e( 'Breadcrumb', 'keyideas-universal-filter-search' ); ?>">
					<a href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'Filter Sets', 'keyideas-universal-filter-search' ); ?></a>
					<span aria-hidden="true">/</span>
					<span aria-current="page"><?php echo esc_html( isset( $filter_set['name'] ) && '' !== $filter_set['name'] ? $filter_set['name'] : $editor_title ); ?></span>
				</nav>
			</div>
			<div class="kufs-page-heading">
				<div>
					<h1><?php echo esc_html( $editor_title ); ?></h1>
					<p><?php esc_html_e( 'Configure the filter set directly without reopening the setup wizard.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kufs-filter-set-form" data-kufs-filter-set-builder>
				<?php wp_nonce_field( 'kufs_save_filter_set' ); ?>
				<input type="hidden" name="action" value="kufs_save_filter_set" />
				<input type="hidden" name="filter_set_id" value="<?php echo esc_attr( (string) $filter_set_id ); ?>" data-kufs-filter-set-id />
				<input type="hidden" name="free_template_key" value="<?php echo esc_attr( self::is_valid_free_template_key( $template_key ) ? $template_key : '' ); ?>" />
				<div class="kufs-ajax-notice is-hidden" data-kufs-ajax-notice role="status" aria-live="polite"></div>

				<?php
				kufs_render_admin_template(
					'admin-settings/filter-sets/editor-header',
					array(
						'set_name' => isset( $filter_set['name'] ) ? $filter_set['name'] : $default_set_name,
						'metrics'  => array(
							array(
								'icon'  => 'dashicons-filter',
								'value' => '1',
								'label' => __( 'Filter set', 'keyideas-universal-filter-search' ),
							),
							array(
								'icon'      => 'dashicons-tag',
								'value'     => (string) $enabled_count,
								'label'     => __( 'Included filters', 'keyideas-universal-filter-search' ),
								'data_attr' => 'data-kufs-set-count',
							),
							array(
								'icon'  => 'dashicons-database',
								'value' => __( 'Products', 'keyideas-universal-filter-search' ),
								'label' => __( 'WooCommerce scope', 'keyideas-universal-filter-search' ),
							),
							array(
								'icon'  => 'dashicons-admin-links',
								'value' => self::get_assignment_label( 'categories', array( 'productCategoryIds' => $selected_category_ids ) ),
								'label' => __( 'Assignment', 'keyideas-universal-filter-search' ),
							),
							array(
								'icon'  => 'dashicons-visibility',
								'value' => 'active' === ( isset( $filter_set['status'] ) ? $filter_set['status'] : 'active' ) ? __( 'Active', 'keyideas-universal-filter-search' ) : __( 'Inactive', 'keyideas-universal-filter-search' ),
								'label' => __( 'Status', 'keyideas-universal-filter-search' ),
							),
						),
					)
				);
				?>

				<div class="kufs-editor-tabset">
					<nav class="kufs-editor-tabs" aria-label="<?php esc_attr_e( 'Filter set editor sections', 'keyideas-universal-filter-search' ); ?>">
						<button type="button" class="is-active" data-kufs-editor-tab="settings"><?php esc_html_e( 'Settings', 'keyideas-universal-filter-search' ); ?></button>
						<button type="button" data-kufs-editor-tab="filters"><?php esc_html_e( 'Filters', 'keyideas-universal-filter-search' ); ?></button>
					</nav>

					<div class="kufs-editor-tab-panel is-active" data-kufs-editor-tab-panel="settings">
					<?php
					kufs_render_admin_template(
						'admin-settings/filter-sets/settings-panel',
						array(
							'filter_set'            => $filter_set,
							'default_set_name'      => $default_set_name,
							'apply_button_mode'     => self::get_filter_set_apply_button_mode( $filter_set ),
							'pagination_mode'       => self::get_filter_set_pagination_mode( $filter_set ),
							'pagination_per_page'   => self::get_filter_set_pagination_per_page( $filter_set ),
							'default_placement'     => self::is_global_placement_enabled() ? self::get_filter_set_default_placement( $filter_set ) : null,
'category_rows'         => $category_rows,
							'selected_category_ids' => $selected_category_ids,
							'show_on_shop'          => ShopAssignment::is_checked_in_editor( $filter_set, $all_category_ids ),
						)
					);
					?>
				</div>

				<div class="kufs-editor-tab-panel" data-kufs-editor-tab-panel="filters">
					<?php
					kufs_render_admin_template(
						'admin-settings/filter-sets/filters-panel',
						array(
							'preset_rows'                 => $preset_rows,
							'custom_rows'                 => $custom_rows,
							'item_rows'                   => $item_rows,
							'suggestion_rows'              => $suggestion_rows,
							'card_content_by_item_key'    => $card_content_by_item_key,
							'preview_control_by_item_key' => $preview_control_by_item_key,
							'industries'                  => $industries,
							'selected_industry'           => $selected_industry,
							'enabled_count'                => $enabled_count,
							'source_rows'                  => $source_rows,
						)
					);
					?>
				</div>
				</div>

				<?php  ?>
				<div class="kufs-modal is-hidden" data-kufs-add-filter-modal aria-hidden="true">
					<div class="kufs-modal__overlay" data-kufs-close-add-filter></div>
					<div class="kufs-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="kufs-add-filter-title" tabindex="-1">
						<div class="kufs-modal__head">
							<div>
								<h3 id="kufs-add-filter-title"><?php esc_html_e( 'Add product filter', 'keyideas-universal-filter-search' ); ?></h3>
								<p><?php esc_html_e( 'Choose a common filter or pick from your store data. Manual source fields are available below when needed.', 'keyideas-universal-filter-search' ); ?></p>
							</div>
							<button type="button" class="kufs-modal__close" data-kufs-close-add-filter aria-label="<?php esc_attr_e( 'Close add filter popup', 'keyideas-universal-filter-search' ); ?>">
								<span class="dashicons dashicons-no-alt"></span>
							</button>
						</div>
						<div class="kufs-modal__body">
							<section class="kufs-quick-add is-collapsed" data-kufs-quick-add>
								<button type="button" class="kufs-quick-add__toggle" data-kufs-quick-add-toggle aria-expanded="false" aria-controls="kufs-quick-add-content">
									<span>
										<span class="kufs-quick-add__title"><?php esc_html_e( 'Quick add', 'keyideas-universal-filter-search' ); ?></span>
										<span class="kufs-quick-add__description"><?php esc_html_e( 'Pick what customers should filter by. Technical source fields below will be filled automatically.', 'keyideas-universal-filter-search' ); ?></span>
									</span>
									<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
								</button>
								<div class="kufs-quick-add__content" id="kufs-quick-add-content" data-kufs-quick-add-content hidden>
									<div class="kufs-quick-add__group">
										<strong><?php esc_html_e( 'Common filters', 'keyideas-universal-filter-search' ); ?></strong>
										<div class="kufs-quick-add__grid">
											<?php foreach ( $quick_filter_keys as $quick_filter_key ) : ?>
												<?php
												if ( empty( $item_rows[ $quick_filter_key ] ) ) {
													continue;
												}

												$quick_row = $item_rows[ $quick_filter_key ];
												?>
												<button type="button" class="kufs-quick-add-card<?php echo ! empty( $quick_row['enabled'] ) ? ' is-active' : ''; ?>" data-kufs-quick-add-existing="<?php echo esc_attr( $quick_filter_key ); ?>">
													<span>
														<strong><?php echo esc_html( $quick_row['base_label'] ); ?></strong>
														<small><?php echo esc_html( $quick_row['ui_type_label'] ); ?></small>
													</span>
													<i><?php echo ! empty( $quick_row['enabled'] ) ? esc_html__( 'Added', 'keyideas-universal-filter-search' ) : esc_html__( 'Add', 'keyideas-universal-filter-search' ); ?></i>
												</button>
											<?php endforeach; ?>
										</div>
									</div>

									<?php if ( ! empty( $quick_source_rows ) ) : ?>
										<div class="kufs-quick-add__group">
											<strong><?php esc_html_e( 'Your store data', 'keyideas-universal-filter-search' ); ?></strong>
											<div class="kufs-quick-add__grid kufs-quick-add__grid--sources">
												<?php foreach ( array_slice( $quick_source_rows, 0, 12 ) as $source_row ) : ?>
													<?php
													$term_count = isset( $source_row['term_options'] ) && is_array( $source_row['term_options'] ) ? count( $source_row['term_options'] ) : 0;
													?>
													<button
														type="button"
														class="kufs-quick-add-card"
														data-kufs-quick-add-template
														data-label="<?php echo esc_attr( $source_row['label'] ); ?>"
														data-source-type="<?php echo esc_attr( $source_row['source_type'] ); ?>"
														data-source-key="<?php echo esc_attr( $source_row['source_key'] ); ?>"
														data-ui-type="checkbox"
														data-terms="<?php echo esc_attr( wp_json_encode( isset( $source_row['term_options'] ) ? $source_row['term_options'] : array() ) ); ?>"
													>
														<span>
															<strong><?php echo esc_html( $source_row['label'] ); ?></strong>
															<small>
																<?php
																printf(
																	/* translators: 1: source type label, 2: available option count. */
																	esc_html( _n( '%1$s · %2$d option', '%1$s · %2$d options', $term_count, 'keyideas-universal-filter-search' ) ),
																	esc_html( $source_row['source_type_label'] ),
																	absint( $term_count )
																);
																?>
															</small>
														</span>
														<i><?php esc_html_e( 'Add', 'keyideas-universal-filter-search' ); ?></i>
													</button>
												<?php endforeach; ?>
											</div>
										</div>
									<?php endif; ?>
								</div>
							</section>
							<div class="kufs-preview-panels kufs-filter-set-panels kufs-custom-filter-stack">
								<?php $custom_panel_index = 0; ?>
								<?php foreach ( $custom_rows as $item_key => $row ) : ?>
									<div class="kufs-filter-preview-panel kufs-custom-filter-panel<?php echo $custom_panel_index ? ' is-hidden' : ''; ?>" data-kufs-custom-filter="1" data-kufs-custom-filter-panel="<?php echo esc_attr( $item_key ); ?>" data-kufs-set-filter="<?php echo esc_attr( $item_key ); ?>" data-kufs-preview-filter="<?php echo esc_attr( $item_key ); ?>" data-kufs-preview-terms="<?php echo esc_attr( wp_json_encode( $row['preview_terms'] ) ); ?>">
										<div class="kufs-filter-preview-panel__head">
											<div>
												<strong data-kufs-preview-title><?php echo esc_html( $row['label'] ); ?></strong>
												<small><code data-kufs-source-summary><?php echo esc_html( $row['source_key'] ); ?></code> · <span data-kufs-ui-label><?php echo esc_html( $row['ui_type_label'] ); ?></span></small>
											</div>
											<label class="kufs-inline-action kufs-inline-action--create">
												<input type="checkbox" name="items[<?php echo esc_attr( $item_key ); ?>][enabled]" value="1" <?php checked( ! empty( $row['enabled'] ) ); ?> data-kufs-set-filter-toggle="<?php echo esc_attr( $item_key ); ?>" />
												<?php esc_html_e( 'Use filter', 'keyideas-universal-filter-search' ); ?>
											</label>
										</div>
										<div class="kufs-source-template-picker">
											<label>
												<span><?php esc_html_e( 'Start from existing product source', 'keyideas-universal-filter-search' ); ?></span>
												<select data-kufs-source-template="<?php echo esc_attr( $item_key ); ?>">
													<option value=""><?php esc_html_e( 'Select product attribute or taxonomy', 'keyideas-universal-filter-search' ); ?></option>
													<?php foreach ( $source_rows as $source_row ) : ?>
														<option
															value="<?php echo esc_attr( $source_row['source_key'] ); ?>"
															data-label="<?php echo esc_attr( $source_row['label'] ); ?>"
															data-source-type="<?php echo esc_attr( $source_row['source_type'] ); ?>"
															data-source-key="<?php echo esc_attr( $source_row['source_key'] ); ?>"
															data-terms="<?php echo esc_attr( wp_json_encode( isset( $source_row['term_options'] ) ? $source_row['term_options'] : array() ) ); ?>"
														>
															<?php
															printf(
																/* translators: 1: source label, 2: source key. */
																esc_html__( '%1$s (%2$s)', 'keyideas-universal-filter-search' ),
																esc_html( $source_row['label'] ),
																esc_html( $source_row['source_key'] )
															);
															?>
														</option>
													<?php endforeach; ?>
												</select>
											</label>
										</div>
										<?php $this->render_filter_editor_fields( $item_key, $row, $source_rows, 'modal' ); ?>
										<div class="kufs-filter-preview-panel__body">
											<?php self::render_filter_preview_control( $item_key, $row ); ?>
										</div>
									</div>
									<?php $custom_panel_index++; ?>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="kufs-modal__foot">
							<button type="button" class="kufs-btn-secondary" data-kufs-close-add-filter><?php esc_html_e( 'Done', 'keyideas-universal-filter-search' ); ?></button>
							<button type="button" class="kufs-btn-primary" data-kufs-add-current-filter><?php esc_html_e( 'Add filter', 'keyideas-universal-filter-search' ); ?></button>
						</div>
					</div>
				</div>
				<?php  ?>

				<div class="kufs-filter-sets-form-actions">
					<a class="kufs-btn-secondary" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'Back to filter sets', 'keyideas-universal-filter-search' ); ?></a>
					<button type="submit" class="kufs-btn-primary"><?php esc_html_e( 'Save filter set', 'keyideas-universal-filter-search' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render common filter editor fields.
	 *
	 * @param string              $item_key Item key.
	 * @param array<string,mixed> $row Editor row.
	 * @param array<int,array<string,mixed>> $source_rows Source rows.
	 * @param string              $field_context Saved card or add-filter modal context.
	 * @return void
	 */
	private function render_filter_editor_fields( $item_key, $row, $source_rows = array(), $field_context = 'card' ) {
		$structured_source_types = array( 'attribute', 'taxonomy', 'system' );
		$uses_source_select      = in_array( $row['source_type'], $structured_source_types, true );
		$shows_source_key_text   = 'system' !== $row['source_type'];
		$source_key_in_options   = false;
		$source_rows             = array_merge( $source_rows, self::get_system_source_rows() );
		$term_options            = self::get_editor_term_options( $row );
		$row['ui_type']          = self::normalize_filter_ui_type( $row['source_type'], $row['source_key'], $item_key, $row['ui_type'] );
		$ui_type_options         = self::get_ui_type_options_for_filter( $row['source_type'], $row['source_key'], $item_key );
		$row['ui_type_label']    = isset( $ui_type_options[ $row['ui_type'] ] ) ? $ui_type_options[ $row['ui_type'] ] : $row['ui_type'];
		$placement_field_name    = 'modal' === $field_context ? 'items_modal[' . $item_key . '][placement]' : 'items[' . $item_key . '][placement]';
		$termless_ui_types       = array( 'range', 'range_nonlinear' );
?>
		<div class="kufs-filter-editor">
			<label>
				<span><?php esc_html_e( 'Label', 'keyideas-universal-filter-search' ); ?></span>
				<input type="text" name="items[<?php echo esc_attr( $item_key ); ?>][label]" value="<?php echo esc_attr( $row['label'] ); ?>" data-kufs-label-input="<?php echo esc_attr( $item_key ); ?>" />
			</label>
			<label>
				<span><?php esc_html_e( 'Source type', 'keyideas-universal-filter-search' ); ?></span>
				<select name="items[<?php echo esc_attr( $item_key ); ?>][source_type]" data-kufs-source-type-input="<?php echo esc_attr( $item_key ); ?>">
					<?php foreach ( self::get_source_type_options() as $source_type => $source_type_label ) : ?>
						<option value="<?php echo esc_attr( $source_type ); ?>" <?php selected( $source_type, $row['source_type'] ); ?>><?php echo esc_html( $source_type_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Source key', 'keyideas-universal-filter-search' ); ?></span>
				<select data-kufs-source-key-select="<?php echo esc_attr( $item_key ); ?>" data-kufs-source-key-input="<?php echo esc_attr( $item_key ); ?>" <?php disabled( ! $uses_source_select ); ?> class="<?php echo $uses_source_select ? '' : 'is-hidden'; ?>">
					<option value=""><?php esc_html_e( 'Choose existing source', 'keyideas-universal-filter-search' ); ?></option>
					<?php foreach ( $source_rows as $source_row ) : ?>
						<?php
						if ( ! in_array( $source_row['source_type'], $structured_source_types, true ) ) {
							continue;
						}

						if ( $source_row['source_key'] === $row['source_key'] ) {
							$source_key_in_options = true;
						}
						?>
						<option
							value="<?php echo esc_attr( $source_row['source_key'] ); ?>"
							data-source-type="<?php echo esc_attr( $source_row['source_type'] ); ?>"
							data-label="<?php echo esc_attr( $source_row['label'] ); ?>"
							data-terms="<?php echo esc_attr( wp_json_encode( isset( $source_row['term_options'] ) ? $source_row['term_options'] : array() ) ); ?>"
							<?php selected( $source_row['source_key'], $row['source_key'] ); ?>
						>
							<?php
							printf(
								/* translators: 1: source label, 2: source key. */
								esc_html__( '%1$s (%2$s)', 'keyideas-universal-filter-search' ),
								esc_html( $source_row['label'] ),
								esc_html( $source_row['source_key'] )
							);
							?>
						</option>
					<?php endforeach; ?>
					<?php if ( $uses_source_select && 'system' !== $row['source_type'] ) : ?>
						<option value="__custom__" data-kufs-custom-source-option <?php selected( ! $source_key_in_options && '' !== $row['source_key'] ); ?>><?php esc_html_e( 'Create new source key', 'keyideas-universal-filter-search' ); ?></option>
					<?php endif; ?>
					<?php if ( $uses_source_select && 'system' === $row['source_type'] && '' !== $row['source_key'] && ! $source_key_in_options ) : ?>
						<option value="<?php echo esc_attr( $row['source_key'] ); ?>" data-source-type="<?php echo esc_attr( $row['source_type'] ); ?>" selected>
							<?php
							printf(
								/* translators: %s: source key. */
								esc_html__( 'Current source (%s)', 'keyideas-universal-filter-search' ),
								esc_html( $row['source_key'] )
							);
							?>
						</option>
					<?php endif; ?>
				</select>
				<input type="text" name="items[<?php echo esc_attr( $item_key ); ?>][source_key]" value="<?php echo esc_attr( $row['source_key'] ); ?>" data-kufs-source-key-text="<?php echo esc_attr( $item_key ); ?>" data-kufs-source-key-input="<?php echo esc_attr( $item_key ); ?>" class="<?php echo $shows_source_key_text ? '' : 'is-hidden'; ?>" placeholder="<?php esc_attr_e( 'Example: pa_style or product_style', 'keyideas-universal-filter-search' ); ?>" />
				<small class="kufs-source-key-help"><?php esc_html_e( 'Choose an existing source, or select Create new source key to type a new attribute or taxonomy key.', 'keyideas-universal-filter-search' ); ?></small>
			</label>
			<div class="kufs-term-editor-wrapper<?php echo in_array( $row['ui_type'], $termless_ui_types, true ) ? ' is-hidden' : ''; ?>" data-kufs-term-editor="<?php echo esc_attr( $item_key ); ?>">
				<?php ob_start(); ?>
				<textarea class="kufs-term-values-legacy" name="items[<?php echo esc_attr( $item_key ); ?>][term_values]" data-kufs-term-values="<?php echo esc_attr( $item_key ); ?>"><?php echo esc_textarea( implode( "\n", wp_list_pluck( $term_options, 'label' ) ) ); ?></textarea>
				<div class="kufs-term-editor__rows" data-kufs-term-option-list="<?php echo esc_attr( $item_key ); ?>">
					<?php
					$row_icon_set       = \kufs_normalize_icon_set( isset( $row['icon_set'] ) ? $row['icon_set'] : '' );
					$row_icon_overrides = ! empty( $row['icon_overrides'] ) && is_array( $row['icon_overrides'] ) ? $row['icon_overrides'] : array();
					$row_shows_icons    = \kufs_is_icon_ui_type( $row['ui_type'] );
?>
					<?php foreach ( $term_options as $term_index => $term_option ) : ?>
						<div class="kufs-term-editor-row" data-kufs-term-option-row>
							<div class="kufs-term-editor-row__summary">
								<button type="button" class="kufs-card-control kufs-term-editor-row__handle" data-kufs-term-option-drag-handle aria-label="<?php esc_attr_e( 'Drag item to reorder', 'keyideas-universal-filter-search' ); ?>">
									<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="M7 5h.01M13 5h.01M7 10h.01M13 10h.01M7 15h.01M13 15h.01" /></svg></span>
								</button>
								<?php
?>
								<div class="kufs-term-editor-row__copy">
									<?php
?>
									<strong data-kufs-term-option-label-text><?php echo esc_html( $term_option['label'] ); ?></strong>
									<code data-kufs-term-option-value-text><?php echo esc_html( $term_option['value'] ); ?></code>
								</div>
								<div class="kufs-term-editor-row__actions">
									<button type="button" class="kufs-icon-button" data-kufs-edit-term-option aria-label="<?php esc_attr_e( 'Edit item label and value', 'keyideas-universal-filter-search' ); ?>">
										<span class="dashicons dashicons-edit" aria-hidden="true"></span>
									</button>
									<button type="button" class="kufs-icon-button" data-kufs-remove-term-option aria-label="<?php esc_attr_e( 'Remove item', 'keyideas-universal-filter-search' ); ?>">
										<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
									</button>
								</div>
							</div>
							<input type="hidden" name="items[<?php echo esc_attr( $item_key ); ?>][term_order][]" value="<?php echo esc_attr( $term_option['label'] ); ?>" data-kufs-term-option-order-input />
							<div class="kufs-term-editor-row__panel is-hidden" data-kufs-term-option-panel>
								<label>
									<span><?php esc_html_e( 'Label', 'keyideas-universal-filter-search' ); ?></span>
									<input type="text" name="items[<?php echo esc_attr( $item_key ); ?>][term_options][<?php echo esc_attr( (string) $term_index ); ?>][label]" value="<?php echo esc_attr( $term_option['label'] ); ?>" data-kufs-term-option-label />
								</label>
								<label>
									<span><?php esc_html_e( 'Value / slug', 'keyideas-universal-filter-search' ); ?></span>
									<input type="text" name="items[<?php echo esc_attr( $item_key ); ?>][term_options][<?php echo esc_attr( (string) $term_index ); ?>][value]" value="<?php echo esc_attr( $term_option['value'] ); ?>" data-kufs-term-option-value />
								</label>
								<?php
								$term_key      = \kufs_get_icon_override_key( $term_option['label'], $term_option['label'] );
								$selected_icon = ! empty( $row_icon_overrides[ $term_key ] ) ? \kufs_sanitize_icon_reference( $row_icon_overrides[ $term_key ] ) : \kufs_get_term_icon_name( $term_option['label'], $term_option['label'], $row_icon_set, $term_index );
								?>
								<div class="kufs-term-editor-row__icon-field<?php echo $row_shows_icons ? '' : ' is-hidden'; ?>" data-kufs-term-option-icon-field>
									<span><?php esc_html_e( 'Icon', 'keyideas-universal-filter-search' ); ?></span>
									<div class="kufs-term-editor-row__icon-picker">
										<span class="kufs-icon-term-row__preview" data-kufs-icon-row-preview><?php echo wp_kses_post( \kufs_get_icon_asset_markup( $row_icon_set, $selected_icon ) ); ?></span>
										<input type="hidden" name="items[<?php echo esc_attr( $item_key ); ?>][icon_overrides][<?php echo esc_attr( $term_key ); ?>]" value="<?php echo esc_attr( ! empty( $row_icon_overrides[ $term_key ] ) ? $selected_icon : '' ); ?>" data-kufs-icon-override-input />
										<button type="button" class="button kufs-icon-gallery-trigger" data-kufs-open-icon-gallery>
											<span data-kufs-icon-choice-label>
												<?php echo ! empty( $row_icon_overrides[ $term_key ] ) ? esc_html( ucwords( str_replace( array( '-', '_', '/' ), ' ', $selected_icon ) ) ) : esc_html__( 'Auto match', 'keyideas-universal-filter-search' ); ?>
											</span>
										</button>
									</div>
								</div>
								<?php
?>
								<input type="hidden" name="items[<?php echo esc_attr( $item_key ); ?>][term_options][<?php echo esc_attr( (string) $term_index ); ?>][source_value]" value="<?php echo esc_attr( $term_option['source_value'] ); ?>" data-kufs-term-option-source-value />
							</div>
						</div>
					<?php endforeach; ?>
					<div class="kufs-term-editor__add-row" data-kufs-term-option-add-row>
						<button type="button" class="kufs-btn-secondary" data-kufs-add-term-option="<?php echo esc_attr( $item_key ); ?>"><?php esc_html_e( 'Add item', 'keyideas-universal-filter-search' ); ?></button>
					</div>
				</div>
				<?php
				$kufs_term_editor_content = ob_get_clean();

				\kufs_render_admin_template(
					'admin-settings/shared/accordion',
					array(
						'id'           => 'kufs-accordion-items-' . $item_key,
						'title'        => __( 'Items', 'keyideas-universal-filter-search' ),
						'description'  => __( 'Edit the storefront label and submitted value for each option.', 'keyideas-universal-filter-search' ),
						'badge'        => '',
						'default_open' => false,
						'content'      => $kufs_term_editor_content,
						'trusted'      => true,
					)
				);
				?>
			</div>
				<label>
					<span><?php esc_html_e( 'UI type', 'keyideas-universal-filter-search' ); ?></span>
					<select name="items[<?php echo esc_attr( $item_key ); ?>][ui_type]" data-kufs-ui-select="<?php echo esc_attr( $item_key ); ?>">
					<?php
					// Every plan-allowed type is listed; admin.js hides and disables the ones this item's source cannot use.
					// The item's source can change before saving, so the list must not be cut down to the saved source.
					$kufs_all_ui_type_options = array_intersect_key( self::get_ui_type_options(), array_flip( \kufs_get_allowed_ui_types() ) );
					?>
					<?php foreach ( $kufs_all_ui_type_options as $ui_type => $ui_label ) : ?>
						<option value="<?php echo esc_attr( $ui_type ); ?>" <?php selected( $ui_type, $row['ui_type'] ); ?>><?php echo esc_html( $ui_label ); ?></option>
					<?php endforeach; ?>
					</select>
				</label>
				<label class="kufs-icon-set-field<?php echo \kufs_is_icon_ui_type( $row['ui_type'] ) ? '' : ' is-hidden'; ?>" data-kufs-icon-set-field="<?php echo esc_attr( $item_key ); ?>">
					<span><?php esc_html_e( 'Icon set', 'keyideas-universal-filter-search' ); ?></span>
					<select name="items[<?php echo esc_attr( $item_key ); ?>][icon_set]" data-kufs-icon-set-select="<?php echo esc_attr( $item_key ); ?>">
						<?php foreach ( \kufs_get_icon_set_options() as $icon_set => $icon_set_label ) : ?>
							<option value="<?php echo esc_attr( $icon_set ); ?>" <?php selected( $icon_set, \kufs_normalize_icon_set( isset( $row['icon_set'] ) ? $row['icon_set'] : '' ) ); ?>><?php echo esc_html( $icon_set_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php
?>
				<fieldset class="kufs-placement-radios">
					<legend><?php esc_html_e( 'Filter placement', 'keyideas-universal-filter-search' ); ?></legend>
					<?php
					$placement = isset( $row['placement'] ) ? $row['placement'] : 'sidebar';
					?>
					<label>
						<input type="radio" name="<?php echo esc_attr( $placement_field_name ); ?>" value="sidebar" data-kufs-placement-input="<?php echo esc_attr( $item_key ); ?>" <?php checked( 'sidebar', $placement ); ?> />
						<span><?php esc_html_e( 'Side panel', 'keyideas-universal-filter-search' ); ?></span>
					</label>
					<label>
						<input type="radio" name="<?php echo esc_attr( $placement_field_name ); ?>" value="top" data-kufs-placement-input="<?php echo esc_attr( $item_key ); ?>" <?php checked( 'top', $placement ); ?> />
						<span><?php esc_html_e( 'Directly on top', 'keyideas-universal-filter-search' ); ?></span>
					</label>
					<label>
						<input type="radio" name="<?php echo esc_attr( $placement_field_name ); ?>" value="both" data-kufs-placement-input="<?php echo esc_attr( $item_key ); ?>" <?php checked( 'both', $placement ); ?> />
						<span><?php esc_html_e( 'Both side panel and top', 'keyideas-universal-filter-search' ); ?></span>
					</label>
					<?php
?>
				</fieldset>
				<?php
?>
				<?php
?>
				<?php
?>
				<?php
?>
				<label class="kufs-selection-mode-field<?php echo \kufs_ui_type_forces_single_selection( $row['ui_type'] ) ? ' is-hidden' : ''; ?>" data-kufs-selection-mode-field="<?php echo esc_attr( $item_key ); ?>">
				<span><?php esc_html_e( 'Selection mode', 'keyideas-universal-filter-search' ); ?></span>
				<select name="items[<?php echo esc_attr( $item_key ); ?>][selection_mode]" data-kufs-selection-mode-select="<?php echo esc_attr( $item_key ); ?>">
					<option value="multiple" <?php selected( 'multiple', isset( $row['selection_mode'] ) ? $row['selection_mode'] : 'multiple' ); ?>><?php esc_html_e( 'Multiple select', 'keyideas-universal-filter-search' ); ?></option>
					<option value="single" <?php selected( 'single', isset( $row['selection_mode'] ) ? $row['selection_mode'] : 'multiple' ); ?>><?php esc_html_e( 'Single select', 'keyideas-universal-filter-search' ); ?></option>
				</select>
			</label>
			<div class="kufs-range-editor<?php echo in_array( $row['ui_type'], array( 'range', 'range_nonlinear' ), true ) ? '' : ' is-hidden'; ?>" data-kufs-range-editor="<?php echo esc_attr( $item_key ); ?>">
				<label>
					<span><?php esc_html_e( 'Start value', 'keyideas-universal-filter-search' ); ?></span>
					<input type="number" name="items[<?php echo esc_attr( $item_key ); ?>][range_min]" value="<?php echo esc_attr( (string) $row['range_min'] ); ?>" data-kufs-range-min="<?php echo esc_attr( $item_key ); ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'End value', 'keyideas-universal-filter-search' ); ?></span>
					<input type="number" name="items[<?php echo esc_attr( $item_key ); ?>][range_max]" value="<?php echo esc_attr( (string) $row['range_max'] ); ?>" data-kufs-range-max="<?php echo esc_attr( $item_key ); ?>" />
				</label>
			</div>
			<div class="kufs-curve-strength-field<?php echo 'range_nonlinear' === $row['ui_type'] ? '' : ' is-hidden'; ?>" data-kufs-curve-strength-field="<?php echo esc_attr( $item_key ); ?>">
				<label>
					<span><?php esc_html_e( 'Curve strength', 'keyideas-universal-filter-search' ); ?></span>
					<input type="number" step="0.1" min="1" max="5" name="items[<?php echo esc_attr( $item_key ); ?>][curve_strength]" value="<?php echo esc_attr( (string) ( $row['curve_strength'] ?? 1 ) ); ?>" data-kufs-curve-strength="<?php echo esc_attr( $item_key ); ?>" />
				</label>
			</div>
			<input type="hidden" name="items[<?php echo esc_attr( $item_key ); ?>][order_no]" value="<?php echo esc_attr( (string) $row['order_no'] ); ?>" data-kufs-order-input="<?php echo esc_attr( $item_key ); ?>" />
			<label class="kufs-create-source-toggle">
				<input type="checkbox" name="items[<?php echo esc_attr( $item_key ); ?>][create_source_terms]" value="1" />
				<span><?php esc_html_e( 'Create missing Woo attribute / taxonomy terms on save', 'keyideas-universal-filter-search' ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Sanitize raw posted filter items, including array keys.
	 *
	 * Single values become plain text; only known lists are kept, each with its own rules.
	 *
	 * @param array<int|string,mixed> $raw_items Unslashed items from the form, or decoded from JSON.
	 * @return array<string,array<string,mixed>>
	 */
	private static function sanitize_posted_items( $raw_items ) {
		$clean_items = array();

		foreach ( $raw_items as $item_key => $raw_item ) {
			$item_key = sanitize_key( (string) $item_key );

			if ( '' === $item_key || ! is_array( $raw_item ) ) {
				continue;
			}

			$item = array();

			foreach ( $raw_item as $field => $value ) {
				$field = sanitize_key( (string) $field );

				if ( is_scalar( $value ) && ! in_array( $field, array( 'term_options', 'term_values', 'term_order' ), true ) ) {
					$item[ $field ] = sanitize_text_field( (string) $value );
				}
			}

			$is_meta     = isset( $item['source_type'] ) && 'meta' === sanitize_key( $item['source_type'] );
			$term_values = isset( $raw_item['term_values'] ) ? self::sanitize_term_values_textarea( $raw_item['term_values'] ) : array();

			// Slugs go through sanitize_title() here, because sanitize_text_field() strips the %xx octets of non-Latin slugs.
			$item['term_options']   = self::sanitize_term_options( isset( $raw_item['term_options'] ) ? $raw_item['term_options'] : array(), $term_values, $is_meta );
			$item['term_values']    = $term_values;
			$item['term_order']     = isset( $raw_item['term_order'] ) ? self::sanitize_term_values_textarea( $raw_item['term_order'] ) : array();
			$item['icon_overrides'] = isset( $raw_item['icon_overrides'] ) && is_array( $raw_item['icon_overrides'] ) ? self::sanitize_icon_overrides( $raw_item['icon_overrides'] ) : array();
$clean_items[ $item_key ] = $item;
		}

		return $clean_items;
	}

	/**
	 * Replace saved filter items for a set.
	 *
	 * @param int                 $filter_set_id Filter set ID.
	 * @param array<string,mixed> $posted_items Posted item rows.
	 * @param string              $now Current timestamp.
	 * @return void
	 */
	private function replace_filter_items( $filter_set_id, $posted_items, $now ) {
		global $wpdb;

		$tables             = Installer::get_table_names();
		$filter_items_table = esc_sql( $tables['filter_items'] );
		$allowed_types      = array( 'taxonomy', 'attribute', 'meta', 'system' );
		$ui_options    = self::get_ui_type_options();
		$rows          = array();
foreach ( $posted_items as $item_key => $item ) {
			if ( empty( $item['enabled'] ) || ! is_array( $item ) ) {
				continue;
			}

			$item_key    = sanitize_key( $item_key );
			$label       = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
			$source_type = isset( $item['source_type'] ) ? sanitize_key( $item['source_type'] ) : 'attribute';
			$source_key     = isset( $item['source_key'] ) ? sanitize_text_field( $item['source_key'] ) : '';
			$ui_type        = isset( $item['ui_type'] ) ? sanitize_key( $item['ui_type'] ) : 'checkbox';
			$icon_set       = \kufs_normalize_icon_set( isset( $item['icon_set'] ) ? $item['icon_set'] : '' );
			$selection_mode = isset( $item['selection_mode'] ) ? sanitize_key( $item['selection_mode'] ) : self::get_default_selection_mode( $ui_type );
			$order_no       = isset( $item['order_no'] ) ? absint( $item['order_no'] ) : 0;
			$range_min      = isset( $item['range_min'] ) ? absint( $item['range_min'] ) : 0;
			$range_max      = isset( $item['range_max'] ) ? absint( $item['range_max'] ) : 100;
			$curve_strength = isset( $item['curve_strength'] ) ? (float) $item['curve_strength'] : 2.0;
			$curve_strength = max( 1.0, min( 5.0, $curve_strength ) );
			$term_options   = self::sanitize_term_options( isset( $item['term_options'] ) ? $item['term_options'] : array(), isset( $item['term_values'] ) ? $item['term_values'] : array(), 'meta' === $source_type );
			$term_values    = wp_list_pluck( $term_options, 'label' );
			$create_terms = ! empty( $item['create_source_terms'] );
			$placement    = isset( $item['placement'] ) ? sanitize_key( $item['placement'] ) : 'sidebar';
			$term_order   = isset( $item['term_order'] ) ? self::sanitize_term_values_textarea( $item['term_order'] ) : array();
			$icon_overrides = isset( $item['icon_overrides'] ) && is_array( $item['icon_overrides'] ) ? self::sanitize_icon_overrides( $item['icon_overrides'] ) : array();

			if ( '' === $label || '' === $source_key ) {
				continue;
			}

			if ( ! in_array( $source_type, $allowed_types, true ) ) {
				$source_type = 'attribute';
			}


			$allowed_placements = array( 'sidebar', 'top', 'both' );
if ( ! in_array( $placement, $allowed_placements, true ) ) {
				$placement = 'sidebar';
			}

			if ( ! isset( $ui_options[ $ui_type ] ) ) {
				$ui_type = 'checkbox';
			}

			$ui_type = self::normalize_filter_ui_type( $source_type, $source_key, $item_key, $ui_type );

			if ( ! in_array( $selection_mode, array( 'single', 'multiple' ), true ) ) {
				$selection_mode = self::get_default_selection_mode( $ui_type );
			}

			if ( \kufs_ui_type_forces_single_selection( $ui_type ) ) {
				$selection_mode = 'single';
			}
if ( $range_max <= $range_min ) {
				$range_max = $range_min + 100;
			}

			if ( $create_terms && ! empty( $term_options ) ) {
				$source_key = self::maybe_create_source_terms( $source_type, $source_key, $label, $term_options );
			}

			$term_values = self::sort_terms_by_saved_order( $term_values, $term_order );
			$term_options = self::sort_term_options_by_saved_order( $term_options, $term_order );

			$config = array(
				'setupFilterKey' => $item_key,
				'iconSet'        => $icon_set,
				'placement'      => $placement,
				'iconOverrides'  => $icon_overrides,
				'termOrder'      => ! empty( $term_order ) ? $term_order : $term_values,
				'range'          => array(
					'min' => $range_min,
					'max' => $range_max,
				),
				'curveStrength'  => $curve_strength,
				'termValues'     => $term_values,
				'termOptions'    => $term_options,
			);
$rows[] = array(
				'setup_filter_key' => $item_key,
				'source_type'      => $source_type,
				'source_key'       => $source_key,
				'label'            => $label,
				'ui_type'          => $ui_type,
				'selection_mode'   => $selection_mode,
				'order_no'         => $order_no,
				'config_json'      => wp_json_encode( $config ),
				// A filter switched off stays in the set (settings kept) but is hidden on the storefront.
				'status'           => isset( $item['active'] ) && '0' === (string) $item['active'] ? 'inactive' : 'active',
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['order_no'] <=> $b['order_no'];
			}
		);

		$wpdb->delete( $filter_items_table, array( 'filter_set_id' => $filter_set_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( $rows as $index => $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$filter_items_table,
				array(
					'filter_set_id'  => $filter_set_id,
					'source_type'    => $row['source_type'],
					'source_key'     => $row['source_key'],
					'label'          => $row['label'],
					'ui_type'        => $row['ui_type'],
					'selection_mode' => $row['selection_mode'],
					'order_no'       => $index,
					'status'         => $row['status'],
					'config_json'    => $row['config_json'],
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Read saved filter sets.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_filter_sets() {
		global $wpdb;

		$tables = Installer::get_table_names();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT fs.id, fs.name, fs.post_type, fs.assignment_type, fs.assignment_data, fs.settings_json, fs.status, fs.updated_at, COUNT(fi.id) AS filter_count
				FROM %i fs
				LEFT JOIN %i fi ON fi.filter_set_id = fs.id AND fi.status = \'active\'
				GROUP BY fs.id, fs.name, fs.post_type, fs.assignment_type, fs.assignment_data, fs.settings_json, fs.status, fs.updated_at
				ORDER BY fs.updated_at DESC
				LIMIT 50',
				$tables['filter_sets'],
				$tables['filter_items']
			),
			ARRAY_A
		);
	}

	/**
	 * Return aggregate stats for the filter set list.
	 *
	 * @param array<int, array<string, mixed>> $sets Filter set rows.
	 * @return array<string, int>
	 */
	private static function get_filter_set_list_stats( $sets ) {
		$stats = array(
			'total'         => count( $sets ),
			'active'        => 0,
			'filters'       => 0,
			'category_sets' => 0,
		);

		foreach ( $sets as $set ) {
			if ( isset( $set['status'] ) && 'active' === $set['status'] ) {
				$stats['active']++;
			}

			if ( isset( $set['assignment_type'] ) && 'categories' === $set['assignment_type'] ) {
				$stats['category_sets']++;
			}

			$stats['filters'] += isset( $set['filter_count'] ) ? absint( $set['filter_count'] ) : 0;
		}

		return $stats;
	}

	/**
	 * Return active filter set count.
	 *
	 * @return int
	 */
	private static function get_active_filter_set_count() {
		global $wpdb;

		$tables = Installer::get_table_names();

		return absint(
			$wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE status = %s',
					$tables['filter_sets'],
					'active'
				)
			)
		);
	}

	/**
	 * Read one filter set.
	 *
	 * @param int $filter_set_id Filter set ID.
	 * @return array<string, string>
	 */
	private static function get_filter_set( $filter_set_id ) {
		global $wpdb;

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$filter_sets_table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$filter_set_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Decode assignment data for a filter set.
	 *
	 * @param array<string,mixed> $filter_set Filter set row.
	 * @return array<string,mixed>
	 */
	private static function get_assignment_data( $filter_set ) {
		if ( empty( $filter_set['assignment_data'] ) ) {
			return array();
		}

		$decoded = json_decode( $filter_set['assignment_data'], true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Return readable assignment label.
	 *
	 * @param string              $assignment_type Assignment type.
	 * @param array<string,mixed> $assignment_data Assignment data.
	 * @return string
	 */
	private static function get_assignment_label( $assignment_type, $assignment_data = array() ) {
		if ( 'categories' === $assignment_type ) {
			$count = isset( $assignment_data['productCategoryIds'] ) && is_array( $assignment_data['productCategoryIds'] ) ? count( $assignment_data['productCategoryIds'] ) : 0;

			if ( $count > 0 ) {
				return sprintf(
					/* translators: %d: selected product category count. */
					_n( '%d category', '%d categories', $count, 'keyideas-universal-filter-search' ),
					$count
				);
			}

			return __( 'Selected categories', 'keyideas-universal-filter-search' );
		}

		if ( 'manual' === $assignment_type ) {
			return __( 'Manual', 'keyideas-universal-filter-search' );
		}

		return __( 'All categories', 'keyideas-universal-filter-search' );
	}

	/**
	 * Return every product category ID.
	 *
	 * @return array<int>
	 */
	private static function get_all_product_category_ids() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'absint', $terms ) ) );
	}

	/**
	 * Return product category rows with hierarchy depth.
	 *
	 * @return array<int,array<string,int|string>>
	 */
	private static function get_product_category_rows() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$children = array();

		foreach ( $terms as $term ) {
			$parent = (int) $term->parent;

			if ( ! isset( $children[ $parent ] ) ) {
				$children[ $parent ] = array();
			}

			$children[ $parent ][] = $term;
		}

		return self::flatten_category_rows( $children, 0, 0 );
	}

	/**
	 * Flatten hierarchical term rows.
	 *
	 * @param array<int,array<int,\WP_Term>> $children Child terms keyed by parent.
	 * @param int                           $parent Parent term ID.
	 * @param int                           $depth Depth level.
	 * @return array<int,array<string,int|string>>
	 */
	private static function flatten_category_rows( $children, $parent, $depth ) {
		$rows = array();

		if ( empty( $children[ $parent ] ) ) {
			return $rows;
		}

		foreach ( $children[ $parent ] as $term ) {
			$rows[] = array(
				'term_id' => (int) $term->term_id,
				'parent'  => (int) $term->parent,
				'depth'   => $depth,
				'name'    => $term->name,
				'count'   => (int) $term->count,
			);

			$rows = array_merge( $rows, self::flatten_category_rows( $children, (int) $term->term_id, $depth + 1 ) );
		}

		return $rows;
	}

	/**
	 * Read filter items for one set.
	 *
	 * @param int $filter_set_id Filter set ID.
	 * @return array<int, array<string, string>>
	 */
	private static function get_filter_items( $filter_set_id ) {
		global $wpdb;

		$tables             = Installer::get_table_names();
		$filter_items_table = esc_sql( $tables['filter_items'] );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM {$filter_items_table} WHERE filter_set_id = %d ORDER BY order_no ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$filter_set_id
			),
			ARRAY_A
		);
	}

	/**
	 * Build item rows for the editor.
	 *
	 * @param array<int,array<string,string>> $items Saved items.
	 * @param bool|array<int,string>          $enable_defaults Whether starter defaults should be selected, or the filter keys to enable.
	 * @return array<string,array<string,mixed>>
	 */
	private static function get_editor_item_rows( $items, $enable_defaults = false ) {
		$available_filters = SetupWizardPage::get_available_filters();
		$rows              = array();
		$default_filters   = array( 'category', 'price', 'brand', 'rating', 'availability', 'sort' );
		$enabled_defaults  = is_array( $enable_defaults ) ? array_values( array_filter( array_map( 'sanitize_key', $enable_defaults ) ) ) : ( $enable_defaults ? $default_filters : array() );
		$ui_type_options   = self::get_ui_type_options();

		foreach ( $available_filters as $filter_key => $filter ) {
			$range = self::get_default_filter_range( $filter_key );
			$ui_type = self::normalize_filter_ui_type( $filter['source_type'], $filter['source_key'], $filter_key, $filter['ui_type'] );

			$rows[ $filter_key ] = array(
				'enabled'     => in_array( $filter_key, $enabled_defaults, true ),
				'base_label'  => $filter['label'],
				'label'       => $filter['label'],
				'source_type' => $filter['source_type'],
				'source_key'  => $filter['source_key'],
					'ui_type'     => $ui_type,
					'ui_type_label' => isset( $ui_type_options[ $ui_type ] ) ? $ui_type_options[ $ui_type ] : $ui_type,
					'icon_set'    => \kufs_get_default_icon_set_for_filter( $filter_key ),
					'icon_overrides' => array(),
					'term_order'  => array(),
					'placement'   => self::get_new_filter_placement(),
				'selection_mode' => self::get_default_selection_mode( $ui_type ),
				'term_values' => array(),
				'term_options' => self::get_default_filter_term_options( $filter_key, $filter['source_key'] ),
				'preview_terms' => wp_list_pluck( self::get_default_filter_term_options( $filter_key, $filter['source_key'] ), 'label' ),
				'range_min'   => $range['min'],
				'range_max'   => $range['max'],
				'curve_strength' => 2.0,
				'order_no'    => count( $rows ),
			);
		}
foreach ( $items as $item ) {
			$config     = ! empty( $item['config_json'] ) ? json_decode( $item['config_json'], true ) : array();
			$config     = is_array( $config ) ? $config : array();
			$item_key   = ! empty( $config['setupFilterKey'] ) ? sanitize_key( $config['setupFilterKey'] ) : 'custom_' . absint( $item['id'] );
			$range      = ! empty( $config['range'] ) && is_array( $config['range'] ) ? $config['range'] : self::get_default_filter_range( $item_key );
			$term_values    = ! empty( $config['termValues'] ) && is_array( $config['termValues'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $config['termValues'] ) ) ) : array();
			$saved_term_options = ! empty( $config['termOptions'] ) && is_array( $config['termOptions'] ) ? self::sanitize_term_options( $config['termOptions'], $term_values, 'meta' === $item['source_type'] ) : array();
			$term_order     = ! empty( $config['termOrder'] ) && is_array( $config['termOrder'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $config['termOrder'] ) ) ) : array();
			$source_terms   = in_array( $item['source_type'], array( 'attribute', 'taxonomy' ), true ) ? self::get_source_term_names( $item['source_key'] ) : array();
			$source_term_options = in_array( $item['source_type'], array( 'attribute', 'taxonomy' ), true ) ? self::get_source_term_options( $item['source_key'] ) : array();
			if ( empty( $source_term_options ) && in_array( $item['source_key'], array( '_stock_status', '_wc_average_rating', 'sort' ), true ) ) {
				$source_term_options = self::get_default_filter_term_options( $item_key, $item['source_key'] );
			}
			$term_values    = self::sort_terms_by_saved_order( self::merge_term_values( $term_values, $source_terms ), $term_order );
			$term_options   = self::sort_term_options_by_saved_order( self::merge_term_options( $saved_term_options, ! empty( $source_term_options ) ? $source_term_options : self::build_term_options_from_values( $source_terms ), 'meta' === $item['source_type'] ), $term_order );
			$icon_set       = \kufs_normalize_icon_set( ! empty( $config['iconSet'] ) ? $config['iconSet'] : '' );
			$icon_overrides = ! empty( $config['iconOverrides'] ) && is_array( $config['iconOverrides'] ) ? self::sanitize_icon_overrides( $config['iconOverrides'] ) : array();
			$base_label = isset( $rows[ $item_key ] ) ? $rows[ $item_key ]['base_label'] : $item['label'];
			$ui_type = self::normalize_filter_ui_type( $item['source_type'], $item['source_key'], $item_key, $item['ui_type'] );
			$selection_mode = ! empty( $item['selection_mode'] ) ? $item['selection_mode'] : self::get_default_selection_mode( $ui_type );

			if ( \kufs_ui_type_forces_single_selection( $ui_type ) ) {
				$selection_mode = 'single';
			}

			$rows[ $item_key ] = array(
				'enabled'     => true,
				'active'      => ! isset( $item['status'] ) || 'inactive' !== $item['status'],
				'base_label'  => $base_label,
				'label'       => $item['label'],
				'source_type' => $item['source_type'],
				'source_key'  => $item['source_key'],
				'ui_type'     => $ui_type,
					'ui_type_label' => isset( $ui_type_options[ $ui_type ] ) ? $ui_type_options[ $ui_type ] : $ui_type,
					'icon_set'    => $icon_set,
					'icon_overrides' => $icon_overrides,
					'term_order'   => $term_order,
					'placement'    => isset( $config['placement'] ) ? $config['placement'] : 'sidebar',
				'selection_mode' => $selection_mode,
				'term_values' => $term_values,
				'term_options' => $term_options,
				'preview_terms' => ! empty( $term_options ) ? wp_list_pluck( $term_options, 'label' ) : self::sort_terms_by_saved_order( ! empty( $term_values ) ? $term_values : self::get_default_preview_terms( $item_key ), $term_order ),
				'range_min'   => isset( $range['min'] ) ? absint( $range['min'] ) : 0,
				'range_max'   => isset( $range['max'] ) ? absint( $range['max'] ) : 100,
				'curve_strength' => isset( $config['curveStrength'] ) ? max( 1.0, min( 5.0, (float) $config['curveStrength'] ) ) : 2.0,
				'order_no'    => absint( $item['order_no'] ),
			);
}

		$rows = self::append_custom_filter_rows( $rows );

		uasort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['enabled'] !== $b['enabled'] ) {
					return $a['enabled'] ? -1 : 1;
				}

				return $a['order_no'] <=> $b['order_no'];
			}
		);

		return $rows;
	}

	/**
	 * Return predefined templates for the manual filter set editor.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function get_free_filter_set_templates() {
		return array(
			'custom-1' => array(
				'name'    => __( 'Custom Filter 1', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
			'custom-2' => array(
				'name'    => __( 'Custom Filter 2', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
			'custom-3' => array(
				'name'    => __( 'Custom Filter 3', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
			'custom-4' => array(
				'name'    => __( 'Custom Filter 4', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
			'custom-5' => array(
				'name'    => __( 'Custom Filter 5', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
			'custom-6' => array(
				'name'    => __( 'Custom Filter 6', 'keyideas-universal-filter-search' ),
				'filters' => array( 'price', 'sort' ),
			),
		);
	}

	/**
	 * Return one free template by key.
	 *
	 * @param string $template_key Template key.
	 * @return array<string,mixed>
	 */
	private static function get_free_filter_set_template( $template_key ) {
		$templates = self::get_free_filter_set_templates();
		$template_key = sanitize_key( $template_key );

		return isset( $templates[ $template_key ] ) ? $templates[ $template_key ] : array();
	}

	/**
	 * Return whether a key maps to a free template.
	 *
	 * @param string $template_key Template key.
	 * @return bool
	 */
	private static function is_valid_free_template_key( $template_key ) {
		$templates = self::get_free_filter_set_templates();

		return isset( $templates[ sanitize_key( $template_key ) ] );
	}

	/**
	 * Return enabled filter keys for a template.
	 *
	 * @param array<string,mixed> $template Template row.
	 * @return array<int,string>|bool
	 */
	private static function get_template_enabled_filters( $template ) {
		if ( empty( $template['filters'] ) || ! is_array( $template['filters'] ) ) {
			return true;
		}

		return array_values( array_filter( array_map( 'sanitize_key', $template['filters'] ) ) );
	}

	/**
	 * Add empty custom filter slots to the editor.
	 *
	 * @param array<string,array<string,mixed>> $rows Editor rows.
	 * @return array<string,array<string,mixed>>
	 */
	private static function append_custom_filter_rows( $rows ) {
		$ui_type_options = self::get_ui_type_options();
		$added           = 0;
		$index           = 1;

		while ( $added < 3 ) {
			$item_key = 'custom_filter_' . $index;
			$label    = sprintf(
				/* translators: %d: custom filter number. */
				__( 'Custom filter %d', 'keyideas-universal-filter-search' ),
				$index
			);

			if ( isset( $rows[ $item_key ] ) ) {
				$index++;
				continue;
			}

			$rows[ $item_key ] = array(
				'enabled'       => false,
				'base_label'    => $label,
				'label'         => $label,
				'source_type'   => 'attribute',
				'source_key'    => 'pa_custom_filter_' . $index,
				'ui_type'       => 'checkbox',
					'ui_type_label' => $ui_type_options['checkbox'],
					'icon_set'     => \kufs_get_default_icon_set(),
					'icon_overrides' => array(),
					'term_order'   => array(),
					'placement'    => self::get_new_filter_placement(),
				'selection_mode' => self::get_default_selection_mode( 'checkbox' ),
				'term_values'   => array(),
				'term_options'  => self::build_term_options_from_values( array( 'Option 1', 'Option 2', 'Option 3' ) ),
				'preview_terms' => array( 'Option 1', 'Option 2', 'Option 3' ),
				'range_min'     => 0,
				'range_max'     => 100,
				'order_no'      => count( $rows ),
			);

			$added++;
			$index++;
		}

		return $rows;
	}

	/**
	 * Return whether an editor key is a custom filter slot.
	 *
	 * @param string $item_key Item key.
	 * @return bool
	 */
	private static function is_custom_filter_key( $item_key ) {
		return 0 === strpos( $item_key, 'custom_filter_' ) || 0 === strpos( $item_key, 'custom_' );
	}

	/**
	 * Return currently available attribute and taxonomy sources.
	 *
	 * @param string $post_type Post type.
	 * @return array<int,array<string,mixed>>
	 */
	private static function get_available_source_rows( $post_type ) {
		$rows = array();
		$seen = array();

		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			$term_options = self::get_source_term_options( $taxonomy->name );
			$terms        = wp_list_pluck( $term_options, 'label' );

			$rows[] = array(
				'label'             => $taxonomy->labels->singular_name,
				'source_type'       => 0 === strpos( $taxonomy->name, 'pa_' ) ? 'attribute' : 'taxonomy',
				'source_type_label' => 0 === strpos( $taxonomy->name, 'pa_' ) ? __( 'Attribute', 'keyideas-universal-filter-search' ) : __( 'Taxonomy', 'keyideas-universal-filter-search' ),
				'source_key'        => $taxonomy->name,
				'terms'             => self::format_source_terms_summary( $terms ),
				'term_values'       => $terms,
				'term_options'      => $term_options,
			);
			$seen[ $taxonomy->name ] = true;
		}

		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $attribute ) {
				$taxonomy = 'pa_' . $attribute->attribute_name;

				if ( isset( $seen[ $taxonomy ] ) ) {
					continue;
				}

				$term_options = self::get_source_term_options( $taxonomy );
				$terms        = wp_list_pluck( $term_options, 'label' );
				$rows[] = array(
					'label'             => $attribute->attribute_label,
					'source_type'       => 'attribute',
					'source_type_label' => __( 'Attribute', 'keyideas-universal-filter-search' ),
					'source_key'        => $taxonomy,
					'terms'             => self::format_source_terms_summary( $terms ),
					'term_values'       => $terms,
					'term_options'      => $term_options,
				);
			}
		}

		return $rows;
	}

	/**
	 * Return source rows suitable for non-technical quick-add choices.
	 *
	 * @param array<int,array<string,mixed>> $source_rows Source rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function get_quick_add_source_rows( $source_rows ) {
		$hidden_sources = array(
			'product_type',
			'product_visibility',
			'product_shipping_class',
		);

		return array_values(
			array_filter(
				$source_rows,
				static function ( $source_row ) use ( $hidden_sources ) {
					$source_key = isset( $source_row['source_key'] ) ? (string) $source_row['source_key'] : '';

					if ( in_array( $source_key, $hidden_sources, true ) ) {
						return false;
					}

					if ( empty( $source_row['term_options'] ) || ! is_array( $source_row['term_options'] ) ) {
						return false;
					}

					return 'product_cat' === $source_key || 'product_tag' === $source_key || 0 === strpos( $source_key, 'pa_' );
				}
			)
		);
	}

	/**
	 * Return source term names for display.
	 *
	 * @param string $taxonomy Taxonomy key.
	 * @return array<int,string>
	 */
	private static function get_source_term_names( $taxonomy ) {
		return wp_list_pluck( self::get_source_term_options( $taxonomy ), 'label' );
	}

	/**
	 * Return source term option rows for display and editing.
	 *
	 * @param string $taxonomy Taxonomy key.
	 * @return array<int,array<string,string>>
	 */
	private static function get_source_term_options( $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return array_map(
			static function ( $term ) {
				return array(
					'label'        => $term->name,
					'value'        => $term->slug,
					'source_value' => $term->slug,
				);
			},
			$terms
		);
	}

	/**
	 * Return compact display text for a source term list.
	 *
	 * @param array<int,string> $terms Term names.
	 * @return string
	 */
	private static function format_source_terms_summary( $terms ) {
		if ( empty( $terms ) ) {
			return __( 'No terms yet', 'keyideas-universal-filter-search' );
		}

		$visible_terms = array_slice( $terms, 0, 12 );
		$hidden_count  = count( $terms ) - count( $visible_terms );
		$summary       = implode( ', ', $visible_terms );

		if ( $hidden_count > 0 ) {
			$summary .= ' +' . sprintf(
				/* translators: %d: hidden source term count. */
				_n( '%d more term', '%d more terms', $hidden_count, 'keyideas-universal-filter-search' ),
				$hidden_count
			);
		}

		return $summary;
	}

	/**
	 * Sanitize newline or comma separated term values.
	 *
	 * @param mixed $posted_values Posted terms.
	 * @return array<int, string>
	 */
	private static function sanitize_term_values_textarea( $posted_values ) {
		if ( is_array( $posted_values ) ) {
			$values = $posted_values;
		} else {
			$values = preg_split( '/[\r\n,]+/', (string) $posted_values );
		}

		if ( ! is_array( $values ) ) {
			return array();
		}

		$clean = array();

		foreach ( $values as $value ) {
			$value = sanitize_text_field( $value );

			if ( '' !== $value ) {
				$clean[] = $value;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Return editor option rows for a filter.
	 *
	 * @param array<string,mixed> $row Editor row.
	 * @return array<int,array<string,string>>
	 */
	private static function get_editor_term_options( $row ) {
		if ( ! empty( $row['term_options'] ) && is_array( $row['term_options'] ) ) {
			return self::sanitize_term_options( $row['term_options'], wp_list_pluck( $row['term_options'], 'label' ), isset( $row['source_type'] ) && 'meta' === $row['source_type'] );
		}

		if ( ! empty( $row['term_values'] ) && is_array( $row['term_values'] ) ) {
			return self::build_term_options_from_values( $row['term_values'] );
		}

		if ( ! empty( $row['preview_terms'] ) && is_array( $row['preview_terms'] ) ) {
			return self::build_term_options_from_values( $row['preview_terms'] );
		}

		return array();
	}

	/**
	 * Sanitize posted term option rows.
	 *
	 * @param mixed $posted_options Posted option rows.
	 * @param mixed $fallback_values Fallback text values.
	 * @param bool  $raw_source_value Keep the source value as typed (meta fields match stored values, not slugs).
	 * @return array<int,array<string,string>>
	 */
	private static function sanitize_term_options( $posted_options, $fallback_values = array(), $raw_source_value = false ) {
		$options = array();
		$seen    = array();

		if ( is_array( $posted_options ) ) {
			foreach ( $posted_options as $option ) {
				if ( ! is_array( $option ) ) {
					continue;
				}

				$label        = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : '';
				$value        = isset( $option['value'] ) ? sanitize_title( $option['value'], $label ) : sanitize_title( $label );
				$source_value = self::sanitize_term_source_value( $option, $label, $value, $raw_source_value );

				if ( '' === $label ) {
					continue;
				}

				if ( '' === $value ) {
					$value = sanitize_title( $label );
				}

				if ( '' === $source_value ) {
					$source_value = $value;
				}

				$key = $source_value . '|' . $value;
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}

				$options[] = array(
					'label'        => $label,
					'value'        => $value,
					'source_value' => $source_value,
				);
				$seen[ $key ] = true;
			}
		}

		if ( empty( $options ) ) {
			$options = self::build_term_options_from_values( self::sanitize_term_values_textarea( $fallback_values ) );
		}

		return $options;
	}

	/**
	 * Sanitize one option's source value.
	 *
	 * Taxonomy and attribute options point at a term slug. Meta field options point at a stored
	 * meta value ("11.05", "Yellow Gold"), so they keep the typed text.
	 *
	 * @param array<string,mixed> $option Option row.
	 * @param string              $label Sanitized label.
	 * @param string              $value Sanitized option value (slug).
	 * @param bool                $raw_source_value Keep the typed text.
	 * @return string
	 */
	private static function sanitize_term_source_value( $option, $label, $value, $raw_source_value ) {
		if ( ! isset( $option['source_value'] ) ) {
			return $value;
		}

		if ( $raw_source_value ) {
			$source_value = trim( sanitize_text_field( (string) $option['source_value'] ) );

			return '' !== $source_value ? $source_value : trim( $label );
		}

		return sanitize_title( $option['source_value'], $label );
	}

	/**
	 * Build term option rows from simple labels.
	 *
	 * @param array<int,string> $values Option labels.
	 * @return array<int,array<string,string>>
	 */
	private static function build_term_options_from_values( $values ) {
		$options = array();

		foreach ( $values as $value ) {
			$label = sanitize_text_field( (string) $value );

			if ( '' === $label ) {
				continue;
			}

			$slug      = sanitize_title( $label );
			$options[] = array(
				'label'        => $label,
				'value'        => $slug,
				'source_value' => $slug,
			);
		}

		return $options;
	}

	/**
	 * Merge saved option labels/slugs with current source terms.
	 *
	 * @param array<int,array<string,string>> $primary_options Saved options.
	 * @param array<int,array<string,string>> $source_options Current source options.
	 * @param bool                            $raw_source_value Keep source values as typed (meta fields).
	 * @return array<int,array<string,string>>
	 */
	private static function merge_term_options( $primary_options, $source_options, $raw_source_value = false ) {
		$merged = array();
		$seen   = array();

		foreach ( array_merge( $primary_options, $source_options ) as $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}

			$label        = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : '';
			$value        = isset( $option['value'] ) ? sanitize_title( $option['value'], $label ) : sanitize_title( $label );
			$source_value = self::sanitize_term_source_value( $option, $label, $value, $raw_source_value );

			if ( '' === $label || '' === $value ) {
				continue;
			}

			$key = $source_value;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$merged[] = array(
				'label'        => $label,
				'value'        => $value,
				'source_value' => '' !== $source_value ? $source_value : $value,
			);
			$seen[ $key ] = true;
		}

		return $merged;
	}

	/**
	 * Sort term options by saved order.
	 *
	 * @param array<int,array<string,string>> $options Option rows.
	 * @param array<int,string>               $term_order Saved labels/order.
	 * @return array<int,array<string,string>>
	 */
	private static function sort_term_options_by_saved_order( $options, $term_order ) {
		if ( empty( $options ) || empty( $term_order ) ) {
			return array_values( $options );
		}

		$rank = array();
		foreach ( $term_order as $index => $term ) {
			$rank[ \kufs_get_icon_override_key( (string) $term, (string) $term ) ] = $index;
		}

		usort(
			$options,
			static function ( $a, $b ) use ( $rank ) {
				$a_label        = isset( $a['label'] ) ? $a['label'] : '';
				$a_value        = isset( $a['value'] ) ? $a['value'] : '';
				$a_source_value = isset( $a['source_value'] ) ? $a['source_value'] : $a_value;
				$b_label        = isset( $b['label'] ) ? $b['label'] : '';
				$b_value        = isset( $b['value'] ) ? $b['value'] : '';
				$b_source_value = isset( $b['source_value'] ) ? $b['source_value'] : $b_value;
				$a_keys         = array(
					\kufs_get_icon_override_key( $a_label, $a_value ),
					\kufs_get_icon_override_key( $a_label, $a_label ),
					\kufs_get_icon_override_key( $a_source_value, $a_source_value ),
				);
				$b_keys         = array(
					\kufs_get_icon_override_key( $b_label, $b_value ),
					\kufs_get_icon_override_key( $b_label, $b_label ),
					\kufs_get_icon_override_key( $b_source_value, $b_source_value ),
				);
				$a_pos          = PHP_INT_MAX;
				$b_pos          = PHP_INT_MAX;

				foreach ( $a_keys as $a_key ) {
					if ( isset( $rank[ $a_key ] ) ) {
						$a_pos = $rank[ $a_key ];
						break;
					}
				}

				foreach ( $b_keys as $b_key ) {
					if ( isset( $rank[ $b_key ] ) ) {
						$b_pos = $rank[ $b_key ];
						break;
					}
				}

				if ( $a_pos === $b_pos ) {
					return strcasecmp( $a_label, $b_label );
				}

				return $a_pos <=> $b_pos;
			}
		);

		return array_values( $options );
	}

	/**
	 * Merge saved/configured terms with source terms while preserving current order.
	 *
	 * @param array<int,string> $primary_terms Current saved terms.
	 * @param array<int,string> $source_terms Terms detected from WooCommerce.
	 * @return array<int,string>
	 */
	private static function merge_term_values( $primary_terms, $source_terms ) {
		$merged = array();
		$seen   = array();

		foreach ( array_merge( $primary_terms, $source_terms ) as $term ) {
			$term = sanitize_text_field( (string) $term );
			$key  = \kufs_get_icon_override_key( $term, $term );

			if ( '' === $term || '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}

			$merged[]     = $term;
			$seen[ $key ] = true;
		}

		return $merged;
	}

	/**
	 * Sanitize saved icon override references.
	 *
	 * @param array<string,mixed> $posted_overrides Posted overrides.
	 * @return array<string,string>
	 */
	private static function sanitize_icon_overrides( $posted_overrides ) {
		$clean = array();

		foreach ( $posted_overrides as $term_key => $icon_reference ) {
			$term_key       = \kufs_get_icon_override_key( $term_key );
			$icon_reference = \kufs_sanitize_icon_reference( $icon_reference );

			if ( '' !== $term_key && '' !== $icon_reference ) {
				$clean[ $term_key ] = $icon_reference;
			}
		}

		return $clean;
	}

	/**
	 * Sort terms against a saved display order.
	 *
	 * @param array<int,string> $terms Terms.
	 * @param array<int,string> $term_order Saved order.
	 * @return array<int,string>
	 */
	private static function sort_terms_by_saved_order( $terms, $term_order ) {
		if ( empty( $terms ) || empty( $term_order ) ) {
			return array_values( $terms );
		}

		$rank = array();
		foreach ( $term_order as $index => $term ) {
			$rank[ \kufs_get_icon_override_key( $term, $term ) ] = $index;
		}

		usort(
			$terms,
			static function ( $a, $b ) use ( $rank ) {
				$a_key = \kufs_get_icon_override_key( $a, $a );
				$b_key = \kufs_get_icon_override_key( $b, $b );
				$a_pos = isset( $rank[ $a_key ] ) ? $rank[ $a_key ] : PHP_INT_MAX;
				$b_pos = isset( $rank[ $b_key ] ) ? $rank[ $b_key ] : PHP_INT_MAX;

				if ( $a_pos === $b_pos ) {
					return strcasecmp( (string) $a, (string) $b );
				}

				return $a_pos <=> $b_pos;
			}
		);

		return array_values( $terms );
	}

	/**
	 * Create missing WooCommerce attributes or taxonomy terms when possible.
	 *
	 * @param string            $source_type Source type.
	 * @param string            $source_key Source key.
	 * @param string            $label Filter label.
	 * @param array<int,array<string,string>> $term_options Term option rows.
	 * @return string
	 */
	private static function maybe_create_source_terms( $source_type, $source_key, $label, $term_options ) {
		$taxonomy = sanitize_key( $source_key );

		if ( 'attribute' === $source_type ) {
			$attribute_slug = preg_replace( '/^pa_/', '', $taxonomy );
			$attribute_slug = function_exists( 'wc_sanitize_taxonomy_name' ) ? wc_sanitize_taxonomy_name( $attribute_slug ) : sanitize_title( $attribute_slug );
			if ( ! function_exists( 'wc_attribute_taxonomy_name' ) || ! function_exists( 'wc_attribute_taxonomy_id_by_name' ) ) {
				return $source_key;
			}
			$taxonomy = wc_attribute_taxonomy_name( $attribute_slug );

			if ( ! taxonomy_exists( $taxonomy ) && ! wc_attribute_taxonomy_id_by_name( $attribute_slug ) && function_exists( 'wc_create_attribute' ) ) {
				$result = wc_create_attribute(
					array(
						'name'         => $label,
						'slug'         => $attribute_slug,
						'type'         => 'select',
						'order_by'     => 'menu_order',
						'has_archives' => false,
					)
				);

				if ( is_wp_error( $result ) ) {
					return $source_key;
				}
				delete_transient( 'wc_attribute_taxonomies' );
			}
		}

		if ( ! in_array( $source_type, array( 'attribute', 'taxonomy' ), true ) ) {
			return $source_key;
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			// Only WooCommerce-owned attributes may be registered here. Other taxonomies must already exist.
			if ( 'attribute' !== $source_type || ! wc_attribute_taxonomy_id_by_name( $attribute_slug ) ) {
				return $source_key;
			}
			register_taxonomy(
				wc_attribute_taxonomy_name( $attribute_slug ),
				array( 'product' ),
				array(
					'label'        => $label,
					'public'       => false,
					'show_ui'      => true,
					'hierarchical' => false,
				)
			);
		}

		if ( taxonomy_exists( $taxonomy ) ) {
			foreach ( $term_options as $term_option ) {
				if ( ! is_array( $term_option ) || empty( $term_option['label'] ) ) {
					continue;
				}

				$term_label = sanitize_text_field( $term_option['label'] );
				$term_slug  = ! empty( $term_option['value'] ) ? sanitize_title( $term_option['value'], $term_label ) : sanitize_title( $term_label );

				if ( '' === $term_label ) {
					continue;
				}

				if ( ! term_exists( $term_slug, $taxonomy ) && ! term_exists( $term_label, $taxonomy ) ) {
					wp_insert_term(
						$term_label,
						$taxonomy,
						array(
							'slug' => $term_slug,
						)
					);
				}
			}
		}

		return $taxonomy;
	}

	/**
	 * Return Apply button mode from saved settings.
	 *
	 * @param array<string,string> $filter_set Filter set row.
	 * @return string
	 */
	private static function get_filter_set_apply_button_mode( $filter_set ) {

		if ( empty( $filter_set['settings_json'] ) ) {
			return 'show';
		}

		$settings = json_decode( $filter_set['settings_json'], true );

		if ( ! is_array( $settings ) || empty( $settings['applyButtonMode'] ) ) {
			return 'show';
		}

		$mode = sanitize_key( $settings['applyButtonMode'] );

		return 'instant' === $mode ? 'instant' : 'show';
	}

	/**
	 * Return whether filter sets can show a floating Filters button on phones.
	 *
	 * @return bool
	 */
	private static function is_mobile_filter_button_enabled() {
return false; // phpcs:ignore Squiz.PHP.NonExecutableCode.Unreachable
	}
/**
	 * Return whether filters can change their icon / color swatch size.
	 *
	 * @return bool
	 */
	private static function is_icon_size_enabled() {
return false; // phpcs:ignore Squiz.PHP.NonExecutableCode.Unreachable
	}
/**
	 * Return whether filter sets can set one placement for all their filters.
	 *
	 * @return bool
	 */
	private static function is_global_placement_enabled() {
return false; // phpcs:ignore Squiz.PHP.NonExecutableCode.Unreachable
	}

	/**
	 * Return the placement a newly added filter starts with.
	 *
	 * With a filter set placement it follows that setting; otherwise it starts in the side panel.
	 *
	 * @return string
	 */
	private static function get_new_filter_placement() {
		return self::is_global_placement_enabled() ? 'default' : 'sidebar';
	}

	/**
	 * Return the filter set's placement for filters set to "Use filter set setting".
	 *
	 * @param array<string,string> $filter_set Filter set row.
	 * @return string
	 */
	private static function get_filter_set_default_placement( $filter_set ) {
		$settings = ! empty( $filter_set['settings_json'] ) ? json_decode( $filter_set['settings_json'], true ) : array();
		$value    = is_array( $settings ) && ! empty( $settings['defaultPlacement'] ) ? sanitize_key( $settings['defaultPlacement'] ) : 'sidebar';

		return in_array( $value, array( 'sidebar', 'top', 'both' ), true ) ? $value : 'sidebar';
	}

	/**
	 * Return pagination mode from saved settings.
	 *
	 * @param array<string,string> $filter_set Filter set row.
	 * @return string
	 */
	private static function get_filter_set_pagination_mode( $filter_set ) {
		if ( empty( $filter_set['settings_json'] ) ) {
			return 'off';
		}

		$settings = json_decode( $filter_set['settings_json'], true );

		if ( ! is_array( $settings ) || empty( $settings['paginationMode'] ) ) {
			return 'off';
		}

		$mode = sanitize_key( $settings['paginationMode'] );


		return in_array( $mode, array( 'plugin', 'infinite' ), true ) ? $mode : 'off';
	}

	/**
	 * Return plugin pagination page size from saved settings.
	 *
	 * @param array<string,string> $filter_set Filter set row.
	 * @return int
	 */
	private static function get_filter_set_pagination_per_page( $filter_set ) {
		if ( empty( $filter_set['settings_json'] ) ) {
			return 12;
		}

		$settings = json_decode( $filter_set['settings_json'], true );

		if ( ! is_array( $settings ) || empty( $settings['paginationPerPage'] ) ) {
			return 12;
		}

		return max( 1, min( 96, absint( $settings['paginationPerPage'] ) ) );
	}

	/**
	 * Merge editor metadata into the existing settings payload.
	 *
	 * @param array<string,string> $filter_set Existing filter set row.
	 * @param array<string,mixed>  $changes Settings changes.
	 * @return string
	 */
	private static function build_settings_json( $filter_set, $changes ) {
		$settings = array();

		if ( ! empty( $filter_set['settings_json'] ) ) {
			$decoded = json_decode( $filter_set['settings_json'], true );

			if ( is_array( $decoded ) ) {
				$settings = $decoded;
			}
		}

		if ( ! isset( $settings['setup_wizard'] ) ) {
			$settings['setup_wizard'] = false;
		}

		return wp_json_encode( array_merge( $settings, $changes ) );
	}

	/**
	 * Return source type labels available in the editor.
	 *
	 * @return array<string, string>
	 */
	private static function get_source_type_options() {
		$options = array(
			'taxonomy'  => __( 'Taxonomy', 'keyideas-universal-filter-search' ),
			'attribute' => __( 'Woo attribute', 'keyideas-universal-filter-search' ),
			'meta'      => __( 'Meta field', 'keyideas-universal-filter-search' ),
			'system'    => __( 'System', 'keyideas-universal-filter-search' ),
		);

		return $options;
	}

	/**
	 * Return built-in system source rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function get_system_source_rows() {
		$rows = array(
			array(
				'label'       => __( 'Sort', 'keyideas-universal-filter-search' ),
				'source_type' => 'system',
				'source_key'  => 'sort',
				'term_values' => array( 'Best match', 'Newest', 'Price: low to high', 'Price: high to low' ),
				'term_options' => self::get_default_filter_term_options( 'sort', 'sort' ),
			),
		);
return $rows;
	}
/**
	 * Return UI type labels available in the editor.
	 *
	 * @return array<string, string>
	 */
	private static function get_ui_type_options() {
		return array(
			'checkbox'   => __( 'Checkbox list', 'keyideas-universal-filter-search' ),
			'icon_circles' => __( 'Icon circles', 'keyideas-universal-filter-search' ),
			'icon_labels'  => __( 'Icon circles + labels', 'keyideas-universal-filter-search' ),
			'icon_pills'   => __( 'Icon pills (legacy)', 'keyideas-universal-filter-search' ),
			'pills'      => __( 'Pills', 'keyideas-universal-filter-search' ),
			'select'     => __( 'Dropdown', 'keyideas-universal-filter-search' ),
			'radio'      => __( 'Radio buttons', 'keyideas-universal-filter-search' ),
			'range'      => __( 'Range slider (Linear)', 'keyideas-universal-filter-search' ),
			'range_nonlinear' => __( 'Range slider (Non-linear)', 'keyideas-universal-filter-search' ),
			'stepper'    => __( 'Stepper slider', 'keyideas-universal-filter-search' ),
			'sort'       => __( 'Sort selector', 'keyideas-universal-filter-search' ),
			'toggle'     => __( 'Toggle / Checkbox', 'keyideas-universal-filter-search' ),
);
	}

	/**
	 * Return the locked UI type for known source keys that require a specific control.
	 *
	 * @param string $source_type Source type.
	 * @param string $source_key Source key.
	 * @param string $filter_key Setup filter key.
	 * @return string
	 */
	private static function get_locked_filter_ui_type( $source_type, $source_key, $filter_key = '' ) {
		$source_type = sanitize_key( $source_type );
		$source_key  = sanitize_text_field( $source_key );
		$filter_key  = sanitize_key( $filter_key );

		if ( 'system' === $source_type && 'sort' === $source_key ) {
			return 'sort';
		}
if ( 'price' === $filter_key || '_price' === $source_key ) {
			return \kufs_is_ui_type_allowed( 'range_nonlinear' ) ? '' : 'range';
		}

		if ( 'availability' === $filter_key || '_stock_status' === $source_key ) {
			return 'toggle';
		}

		if ( 'rating' === $filter_key || '_wc_average_rating' === $source_key ) {
			return 'radio';
		}

		return '';
	}

	/**
	 * Return UI type options valid for a specific filter/source.
	 *
	 * Price supports linear and non-linear range sliders —
	 * never the full UI type list, even when {@see get_locked_filter_ui_type} reports no single lock.
	 *
	 * @param string $source_type Source type.
	 * @param string $source_key Source key.
	 * @param string $filter_key Setup filter key.
	 * @return array<string,string>
	 */
	private static function get_ui_type_options_for_filter( $source_type, $source_key, $filter_key = '' ) {
		$options = self::get_ui_type_options();

		if ( 'price' === $filter_key || '_price' === $source_key ) {
			$price_options = array_intersect_key( $options, array_flip( array( 'range', 'range_nonlinear' ) ) );

			return array_intersect_key( $price_options, array_flip( \kufs_get_allowed_ui_types() ) );
		}
$locked = self::get_locked_filter_ui_type( $source_type, $source_key, $filter_key );

		if ( '' !== $locked && isset( $options[ $locked ] ) ) {
			return array( $locked => $options[ $locked ] );
		}

		if ( ! in_array( $source_type, array( 'attribute', 'taxonomy' ), true ) ) {
			unset( $options['stepper'] );
		}

		return array_intersect_key( $options, array_flip( \kufs_get_allowed_ui_types() ) );
	}

	/**
	 * Normalize a selected UI type against known source constraints.
	 *
	 * @param string $source_type Source type.
	 * @param string $source_key Source key.
	 * @param string $filter_key Setup filter key.
	 * @param string $ui_type Selected UI type.
	 * @return string
	 */
	private static function normalize_filter_ui_type( $source_type, $source_key, $filter_key, $ui_type ) {
		$options = self::get_ui_type_options_for_filter( $source_type, $source_key, $filter_key );
		$ui_type = sanitize_key( $ui_type );

		if ( isset( $options[ $ui_type ] ) ) {
			return $ui_type;
		}

		reset( $options );
		return ! empty( $options ) ? (string) key( $options ) : 'checkbox';
	}

	/**
	 * Return the default selection behavior for a UI control.
	 *
	 * @param string $ui_type UI type key.
	 * @return string
	 */
	private static function get_default_selection_mode( $ui_type ) {
		if ( \kufs_ui_type_forces_single_selection( $ui_type ) ) {
			return 'single';
		}

		return 'multiple';
	}

	/**
	 * Return default min/max values for range controls.
	 *
	 * @param string $filter_key Filter key.
	 * @return array<string, int>
	 */
	private static function get_default_filter_range( $filter_key ) {
		if ( 'price' === $filter_key ) {
			return array(
				'min' => 100,
				'max' => 10000,
			);
		}

		return array(
			'min' => 0,
			'max' => 100,
		);
	}

	/**
	 * Return default editor option rows for a filter.
	 *
	 * @param string $filter_key Filter key.
	 * @param string $source_key Source key.
	 * @return array<int,array<string,string>>
	 */
	private static function get_default_filter_term_options( $filter_key, $source_key = '' ) {
		if ( '_stock_status' === $source_key ) {
			return array(
				array( 'label' => __( 'In stock', 'keyideas-universal-filter-search' ), 'value' => 'instock', 'source_value' => 'instock' ),
				array( 'label' => __( 'On backorder', 'keyideas-universal-filter-search' ), 'value' => 'onbackorder', 'source_value' => 'onbackorder' ),
				array( 'label' => __( 'Out of stock', 'keyideas-universal-filter-search' ), 'value' => 'outofstock', 'source_value' => 'outofstock' ),
			);
		}

		if ( '_wc_average_rating' === $source_key ) {
			return array(
				array( 'label' => __( '5 stars', 'keyideas-universal-filter-search' ), 'value' => '5', 'source_value' => '5' ),
				array( 'label' => __( '4 stars and up', 'keyideas-universal-filter-search' ), 'value' => '4', 'source_value' => '4' ),
				array( 'label' => __( '3 stars and up', 'keyideas-universal-filter-search' ), 'value' => '3', 'source_value' => '3' ),
			);
		}

		if ( 'sort' === $source_key ) {
			return array(
				array( 'label' => __( 'Best match', 'keyideas-universal-filter-search' ), 'value' => 'menu_order', 'source_value' => 'menu_order' ),
				array( 'label' => __( 'Newest', 'keyideas-universal-filter-search' ), 'value' => 'newest', 'source_value' => 'newest' ),
				array( 'label' => __( 'Price: low to high', 'keyideas-universal-filter-search' ), 'value' => 'price_asc', 'source_value' => 'price_asc' ),
				array( 'label' => __( 'Price: high to low', 'keyideas-universal-filter-search' ), 'value' => 'price_desc', 'source_value' => 'price_desc' ),
				array( 'label' => __( 'Highest rated', 'keyideas-universal-filter-search' ), 'value' => 'rating', 'source_value' => 'rating' ),
			);
		}
return self::build_term_options_from_values( self::get_default_preview_terms( $filter_key ) );
	}

	/**
	 * Return fallback preview values for a filter.
	 *
	 * @param string $filter_key Filter key.
	 * @return array<int, string>
	 */
	private static function get_default_preview_terms( $filter_key ) {
		$defaults = array(
			'category'     => array( 'Rings', 'Earrings', 'Necklaces', 'Bracelets' ),
			'price'        => array( 'Under 500', '500 - 1000', '1000 - 2500', '2500+' ),
			'brand'        => array( 'Keyideas', 'Aurum', 'Nova', 'Classic' ),
			'rating'       => array( '5 stars', '4 stars and up', '3 stars and up' ),
			'availability' => array( 'In stock', 'On sale' ),
			'sort'         => array( 'Best match', 'Newest', 'Price: low to high', 'Price: high to low' ),
			'metal'        => array( 'Gold', 'Silver', 'Platinum', 'Rose Gold' ),
			'stone'        => array( 'Diamond', 'Emerald', 'Ruby', 'Sapphire' ),
			'ring_size'    => array( '6', '7', '8', '9' ),
			'jewelry_type' => array( 'Ring', 'Earring', 'Necklace', 'Bracelet' ),
		);

		return isset( $defaults[ $filter_key ] ) ? $defaults[ $filter_key ] : array( 'Option 1', 'Option 2', 'Option 3' );
	}

	/**
	 * Render a small preview control for the editor.
	 *
	 * @param string              $filter_key Filter key.
	 * @param array<string,mixed> $row Editor row.
	 * @return void
	 */
	private static function render_filter_preview_control( $filter_key, $row ) {
		$terms          = ! empty( $row['preview_terms'] ) && is_array( $row['preview_terms'] ) ? $row['preview_terms'] : self::get_default_preview_terms( $filter_key );
		$ui_type        = self::normalize_filter_ui_type(
			isset( $row['source_type'] ) ? $row['source_type'] : '',
			isset( $row['source_key'] ) ? $row['source_key'] : '',
			$filter_key,
			isset( $row['ui_type'] ) ? $row['ui_type'] : 'checkbox'
		);
		$icon_set       = \kufs_normalize_icon_set( isset( $row['icon_set'] ) ? $row['icon_set'] : '' );
		$icon_overrides = ! empty( $row['icon_overrides'] ) && is_array( $row['icon_overrides'] ) ? $row['icon_overrides'] : array();
		$selection_mode = ! empty( $row['selection_mode'] ) ? $row['selection_mode'] : self::get_default_selection_mode( $ui_type );

		if ( \kufs_ui_type_forces_single_selection( $ui_type ) ) {
			$selection_mode = 'single';
		}
if ( in_array( $ui_type, array( 'range', 'range_nonlinear' ), true ) ) {
			$range_min = isset( $row['range_min'] ) ? absint( $row['range_min'] ) : 0;
			$range_max = isset( $row['range_max'] ) ? absint( $row['range_max'] ) : 100;
			?>
			<div class="kufs-range-preview" data-kufs-range-preview>
				<div class="kufs-range-preview__values">
					<span data-kufs-range-min-label><?php echo esc_html( 'price' === $filter_key ? '$' . number_format_i18n( $range_min ) : (string) $range_min ); ?></span>
					<span data-kufs-range-max-label><?php echo esc_html( 'price' === $filter_key ? '$' . number_format_i18n( $range_max ) : (string) $range_max ); ?></span>
				</div>
				<div class="kufs-range-preview__track" style="--kufs-range-start: 0%; --kufs-range-end: 100%;">
					<span></span>
					<input type="range" min="<?php echo esc_attr( (string) $range_min ); ?>" max="<?php echo esc_attr( (string) $range_max ); ?>" value="<?php echo esc_attr( (string) $range_min ); ?>" data-kufs-preview-range="min" aria-label="<?php esc_attr_e( 'Preview minimum range value', 'keyideas-universal-filter-search' ); ?>" />
					<input type="range" min="<?php echo esc_attr( (string) $range_min ); ?>" max="<?php echo esc_attr( (string) $range_max ); ?>" value="<?php echo esc_attr( (string) $range_max ); ?>" data-kufs-preview-range="max" aria-label="<?php esc_attr_e( 'Preview maximum range value', 'keyideas-universal-filter-search' ); ?>" />
				</div>
			</div>
			<?php
			return;
		}

		if ( 'stepper' === $ui_type ) {
			$step_terms = array_values( $terms );
			if ( count( $step_terms ) < 2 ) {
				$step_terms = array( __( 'Step 1', 'keyideas-universal-filter-search' ), __( 'Step 2', 'keyideas-universal-filter-search' ) );
			}
			$max_index = count( $step_terms );
			?>
			<div class="kufs-stepper-preview" data-kufs-stepper-preview>
				<div class="kufs-stepper-preview__track">
					<?php for ( $segment_index = 0; $segment_index < $max_index; $segment_index++ ) : ?>
						<span class="kufs-stepper-preview__segment is-active" data-kufs-stepper-preview-segment-index="<?php echo esc_attr( (string) $segment_index ); ?>"></span>
					<?php endfor; ?>
					<input type="range" min="0" max="<?php echo esc_attr( (string) $max_index ); ?>" step="1" value="0" data-kufs-stepper-preview-range="min" aria-label="<?php esc_attr_e( 'Preview minimum step', 'keyideas-universal-filter-search' ); ?>" />
					<input type="range" min="0" max="<?php echo esc_attr( (string) $max_index ); ?>" step="1" value="<?php echo esc_attr( (string) $max_index ); ?>" data-kufs-stepper-preview-range="max" aria-label="<?php esc_attr_e( 'Preview maximum step', 'keyideas-universal-filter-search' ); ?>" />
				</div>
				<div class="kufs-stepper-preview__labels">
					<?php foreach ( $step_terms as $index => $term ) : ?>
						<span class="kufs-stepper-preview__label is-active" data-kufs-stepper-preview-label-index="<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( $term ); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
			return;
		}
if ( 'sort' === $ui_type || 'select' === $ui_type ) {
			?>
			<select class="kufs-preview-select" aria-label="<?php echo esc_attr( $row['label'] ); ?>" <?php echo 'select' === $ui_type && 'multiple' === $selection_mode ? 'multiple size="' . esc_attr( (string) min( 5, max( 3, count( $terms ) ) ) ) . '"' : ''; ?>>
				<?php if ( 'single' === $selection_mode || 'sort' === $ui_type ) : ?>
					<option><?php echo esc_html( 'sort' === $ui_type ? __( 'Best match', 'keyideas-universal-filter-search' ) : __( 'Select an option', 'keyideas-universal-filter-search' ) ); ?></option>
				<?php endif; ?>
				<?php foreach ( $terms as $index => $term ) : ?>
					<option <?php selected( 'multiple' === $selection_mode && $index < 2 ); ?>><?php echo esc_html( $term ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
			return;
		}
if ( \kufs_is_icon_ui_type( $ui_type ) ) {
			$show_labels = 'icon_circles' !== $ui_type;
			?>
			<div class="kufs-icon-preview<?php echo $show_labels ? ' kufs-icon-preview--labels' : ''; ?>" data-kufs-selection-mode="<?php echo esc_attr( $selection_mode ); ?>"<?php
?>>
				<?php foreach ( array_slice( $terms, 0, 6 ) as $index => $term ) : ?>
					<?php $icon_name = \kufs_get_filter_option_icon_name( $term, $term, $icon_set, $index, $icon_overrides ); ?>
					<button type="button" class="<?php echo ( 'multiple' === $selection_mode ? $index < 2 : 0 === $index ) ? 'is-active' : ''; ?>" aria-label="<?php echo esc_attr( $term ); ?>" title="<?php echo esc_attr( $term ); ?>">
						<span class="kufs-icon-preview__circle"><?php echo wp_kses_post( \kufs_get_icon_asset_markup( $icon_set, $icon_name ) ); ?></span>
						<?php if ( $show_labels ) : ?><span class="kufs-icon-preview__label"><?php echo esc_html( $term ); ?></span><?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
			return;
		}

		if ( 'pills' === $ui_type ) {
			?>
			<div class="kufs-pill-preview" data-kufs-selection-mode="<?php echo esc_attr( $selection_mode ); ?>">
				<?php foreach ( array_slice( $terms, 0, 5 ) as $index => $term ) : ?>
					<button type="button" class="<?php echo ( 'multiple' === $selection_mode ? $index < 2 : 0 === $index ) ? 'is-active' : ''; ?>">
						<?php echo esc_html( $term ); ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
			return;
		}

		if ( 'toggle' === $ui_type ) {
			?>
			<button type="button" class="kufs-toggle-preview is-on" aria-pressed="true">
				<span class="kufs-toggle-preview__switch" aria-hidden="true"><i></i></span>
				<span><?php echo esc_html( reset( $terms ) ? reset( $terms ) : __( 'Enabled', 'keyideas-universal-filter-search' ) ); ?></span>
			</button>
			<?php
			return;
		}

		?>
		<div class="kufs-preview-options">
			<?php foreach ( $terms as $index => $term ) : ?>
				<label><input type="<?php echo 'single' === $selection_mode ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr( 'kufs-preview-' . $filter_key ); ?>" <?php checked( 'multiple' === $selection_mode ? $index < 2 : 0 === $index ); ?> /> <span><?php echo esc_html( $term ); ?></span></label>
			<?php endforeach; ?>
		</div>
		<?php
	}

}
