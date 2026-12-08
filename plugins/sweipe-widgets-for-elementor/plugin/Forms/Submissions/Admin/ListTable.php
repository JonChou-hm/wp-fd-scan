<?php
/**
 * Submissions List Table
 *
 * WP_List_Table extension for form submissions.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions\Admin;

use MobiusStudio\SweipeWidgets\Forms\Submissions\SubmissionsManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load WP_List_Table if not already loaded.
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class ListTable
 *
 * Displays form submissions in admin.
 */
class ListTable extends \WP_List_Table {

	/**
	 * Submissions manager.
	 *
	 * @var SubmissionsManager
	 */
	private SubmissionsManager $manager;

	/**
	 * Items per page.
	 *
	 * @var int
	 */
	private int $per_page = 20;

	/**
	 * Constructor.
	 *
	 * @param SubmissionsManager $manager Submissions manager.
	 */
	public function __construct( SubmissionsManager $manager ) {
		$this->manager = $manager;

		parent::__construct(
			array(
				'singular' => 'submission',
				'plural'   => 'submissions',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get table columns.
	 *
	 * @return array
	 */
	public function get_columns(): array {
		return array(
			'cb'         => '<input type="checkbox" />',
			'id'         => __( 'ID', 'sweipe-widgets-for-elementor' ),
			'form_name'  => __( 'Form', 'sweipe-widgets-for-elementor' ),
			'main_field' => __( 'Preview', 'sweipe-widgets-for-elementor' ),
			'page'       => __( 'Page', 'sweipe-widgets-for-elementor' ),
			'status'     => __( 'Status', 'sweipe-widgets-for-elementor' ),
			'created_at' => __( 'Date', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns(): array {
		return array(
			'id'         => array( 'id', false ),
			'form_name'  => array( 'form_name', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Prepare items for display.
	 *
	 * @return void
	 */
	public function prepare_items(): void {
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$this->process_bulk_action();

		$current_page = $this->get_pagenum();
		$args         = $this->get_query_args( $current_page );

		$this->items = $this->manager->get_all( $args );
		$total_items = $this->manager->count( $args );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $this->per_page,
				'total_pages' => ceil( $total_items / $this->per_page ),
			)
		);
	}

	/**
	 * Get query arguments from request.
	 *
	 * @param int $page Current page.
	 * @return array
	 */
	private function get_query_args( int $page ): array {
		$args = array(
			'page'     => $page,
			'per_page' => $this->per_page,
		);

		// Filter by form.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['form_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['form_id'] = sanitize_text_field( wp_unslash( $_GET['form_id'] ) );
		}

		// Filter by status.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['status'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['status'] = sanitize_text_field( wp_unslash( $_GET['status'] ) );
		}

		// Search.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['s'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['search'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		}

		// Order.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['orderby'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['orderby'] = sanitize_text_field( wp_unslash( $_GET['orderby'] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['order'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['order'] = sanitize_text_field( wp_unslash( $_GET['order'] ) );
		}

		return $args;
	}

	/**
	 * Get bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions(): array {
		return array(
			'delete'      => __( 'Delete', 'sweipe-widgets-for-elementor' ),
			'mark_read'   => __( 'Mark as Read', 'sweipe-widgets-for-elementor' ),
			'mark_unread' => __( 'Mark as Unread', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Process bulk actions.
	 *
	 * @return void
	 */
	public function process_bulk_action(): void {
		$action = $this->current_action();

		if ( ! $action ) {
			return;
		}

		// Every bulk action changes stored submissions, so every one needs the capability
		// the screen itself needs — not just delete.
		if ( ! current_user_can( AdminPage::CAPABILITY ) ) {
			return;
		}

		// Verify nonce.
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'bulk-submissions' ) ) {
			return;
		}

		// Get selected IDs.
		$ids = isset( $_REQUEST['submission'] ) ? array_map( 'absint', (array) $_REQUEST['submission'] ) : array();

		if ( empty( $ids ) ) {
			return;
		}

		switch ( $action ) {
			case 'delete':
				if ( current_user_can( AdminPage::CAPABILITY ) ) {
					$deleted = $this->manager->delete_many( $ids );
					add_settings_error(
						'sweipe_forms',
						'submissions_deleted',
						sprintf(
							/* translators: %d: number of deleted submissions */
							_n(
								'%d submission deleted.',
								'%d submissions deleted.',
								$deleted,
								'sweipe-widgets-for-elementor'
							),
							$deleted
						),
						'success'
					);
				}
				break;

			case 'mark_read':
				$updated = $this->manager->mark_read_many( $ids );
				add_settings_error(
					'sweipe_forms',
					'submissions_read',
					sprintf(
						/* translators: %d: number of updated submissions */
						_n(
							'%d submission marked as read.',
							'%d submissions marked as read.',
							$updated,
							'sweipe-widgets-for-elementor'
						),
						$updated
					),
					'success'
				);
				break;

			case 'mark_unread':
				$updated = $this->manager->mark_unread_many( $ids );
				add_settings_error(
					'sweipe_forms',
					'submissions_unread',
					sprintf(
						/* translators: %d: number of updated submissions */
						_n(
							'%d submission marked as unread.',
							'%d submissions marked as unread.',
							$updated,
							'sweipe-widgets-for-elementor'
						),
						$updated
					),
					'success'
				);
				break;
		}
	}

	/**
	 * Render checkbox column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_cb( $item ): string {
		return sprintf(
			'<input type="checkbox" name="submission[]" value="%d" />',
			absint( $item['id'] )
		);
	}

	/**
	 * Render ID column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_id( $item ): string {
		$view_url = add_query_arg(
			array(
				'page'       => 'sweipe-form-submissions',
				'action'     => 'view',
				'submission' => $item['id'],
			),
			admin_url( 'admin.php' )
		);

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'       => 'sweipe-form-submissions',
					'action'     => 'delete',
					'submission' => $item['id'],
				),
				admin_url( 'admin.php' )
			),
			'delete_submission_' . $item['id']
		);

		/*
		 * `data-sweipe-confirm` rather than `onclick="return confirm(…)"`:
		 * assets/js/admin/confirm-links.js intercepts the click and opens the themed
		 * panel (see AdminPage::enqueue_assets). The href stays a plain
		 * nonce-protected link so the row still deletes with JS off.
		 */
		$delete_message = __(
			'This deletes the submission for good. Anything the sender wrote goes with it.',
			'sweipe-widgets-for-elementor'
		);

		$actions = array(
			'view'   => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $view_url ),
				esc_html__( 'View', 'sweipe-widgets-for-elementor' )
			),
			'delete' => sprintf(
				'<a href="%s" data-sweipe-confirm="%s" data-sweipe-confirm-ok="%s">%s</a>',
				esc_url( $delete_url ),
				esc_attr( $delete_message ),
				esc_attr__( 'Yes, delete it', 'sweipe-widgets-for-elementor' ),
				esc_html__( 'Delete', 'sweipe-widgets-for-elementor' )
			),
		);

		return sprintf(
			'<a href="%s"><strong>#%d</strong></a>%s',
			esc_url( $view_url ),
			absint( $item['id'] ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Render form name column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_form_name( $item ): string {
		$filter_url = add_query_arg(
			array(
				'page'    => 'sweipe-form-submissions',
				'form_id' => $item['form_id'],
			),
			admin_url( 'admin.php' )
		);

		return sprintf(
			'<a href="%s">%s</a>',
			esc_url( $filter_url ),
			esc_html( $item['form_name'] ?: $item['form_id'] )
		);
	}

	/**
	 * Render main field column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_main_field( $item ): string {
		// Get submission with values.
		$submission = $this->manager->get( (int) $item['id'] );
		$value      = $this->manager->get_main_field_value( $submission );

		return esc_html( $value ) ?: '<em>' . esc_html__( 'No preview available', 'sweipe-widgets-for-elementor' ) . '</em>';
	}

	/**
	 * Render page column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_page( $item ): string {
		$post_id = (int) $item['post_id'];

		if ( ! $post_id ) {
			return '-';
		}

		$title    = get_the_title( $post_id );
		$edit_url = get_edit_post_link( $post_id );

		if ( $edit_url ) {
			return sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_url ),
				esc_html( $title ?: '#' . $post_id )
			);
		}

		return esc_html( $title ?: '#' . $post_id );
	}

	/**
	 * Render status column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_status( $item ): string {
		$status = $item['status'];
		$class  = 'unread' === $status ? 'dashicons-email' : 'dashicons-email-alt';
		$label  = 'unread' === $status
			? __( 'Unread', 'sweipe-widgets-for-elementor' )
			: __( 'Read', 'sweipe-widgets-for-elementor' );

		return sprintf(
			'<span class="dashicons %s" title="%s"></span> %s',
			esc_attr( $class ),
			esc_attr( $label ),
			esc_html( $label )
		);
	}

	/**
	 * Render date column.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	protected function column_created_at( $item ): string {
		$timestamp = strtotime( $item['created_at'] );
		$date      = date_i18n( get_option( 'date_format' ), $timestamp );
		$time      = date_i18n( get_option( 'time_format' ), $timestamp );

		return sprintf(
			'%s<br><small>%s</small>',
			esc_html( $date ),
			esc_html( $time )
		);
	}

	/**
	 * Render default column.
	 *
	 * @param array  $item        Item data.
	 * @param string $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ): string {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
	}

	/**
	 * Get views (status filters).
	 *
	 * @return array
	 */
	protected function get_views(): array {
		$counts      = $this->manager->get_status_counts();
		$base_url    = admin_url( 'admin.php?page=sweipe-form-submissions' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current     = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : 'all';

		$views = array();

		$views['all'] = sprintf(
			'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
			esc_url( $base_url ),
			'all' === $current ? 'current' : '',
			esc_html__( 'All', 'sweipe-widgets-for-elementor' ),
			$counts['all']
		);

		$views['unread'] = sprintf(
			'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
			esc_url( add_query_arg( 'status', 'unread', $base_url ) ),
			'unread' === $current ? 'current' : '',
			esc_html__( 'Unread', 'sweipe-widgets-for-elementor' ),
			$counts['unread']
		);

		$views['read'] = sprintf(
			'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
			esc_url( add_query_arg( 'status', 'read', $base_url ) ),
			'read' === $current ? 'current' : '',
			esc_html__( 'Read', 'sweipe-widgets-for-elementor' ),
			$counts['read']
		);

		return $views;
	}

	/**
	 * Extra table navigation.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$forms = $this->manager->get_forms();

		if ( empty( $forms ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_form = isset( $_GET['form_id'] ) ? sanitize_text_field( wp_unslash( $_GET['form_id'] ) ) : '';

		?>
		<div class="alignleft actions">
			<select name="form_id">
				<option value=""><?php esc_html_e( 'All Forms', 'sweipe-widgets-for-elementor' ); ?></option>
				<?php foreach ( $forms as $form ) : ?>
					<option value="<?php echo esc_attr( $form['form_id'] ); ?>" <?php selected( $current_form, $form['form_id'] ); ?>>
						<?php echo esc_html( $form['form_name'] ?: $form['form_id'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'sweipe-widgets-for-elementor' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Message when no items found.
	 *
	 * @return void
	 */
	public function no_items(): void {
		esc_html_e( 'No form submissions found.', 'sweipe-widgets-for-elementor' );
	}
}
