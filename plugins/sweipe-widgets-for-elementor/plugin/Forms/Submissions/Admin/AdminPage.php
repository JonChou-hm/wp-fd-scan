<?php
/**
 * Admin Page
 *
 * Handles admin page rendering for form submissions.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions\Admin;

use MobiusStudio\SweipeWidgets\Forms\Submissions\SubmissionsManager;
use MobiusStudio\SweipeWidgets\Forms\Classes\UploadStorage;
use MobiusStudio\SweipeWidgets\Forms\Submissions\Export\CsvExporter;

/**
 * Class AdminPage
 *
 * Renders admin pages for submissions.
 */
class AdminPage {

	/**
	 * Submissions manager.
	 *
	 * @var SubmissionsManager
	 */
	private SubmissionsManager $manager;

	/**
	 * Admin menu slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'sweipe-form-submissions';

	/**
	 * Capability the submissions screen needs.
	 *
	 * The detail view shows every field a visitor sent — password-field values, uploads and
	 * the sender's IP among them — so this is `manage_options`, not `edit_posts`: an author
	 * or contributor has no business reading what the site's visitors wrote.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Constructor.
	 *
	 * @param SubmissionsManager $manager Submissions manager.
	 */
	public function __construct( SubmissionsManager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Initialize admin page.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . UploadStorage::DOWNLOAD_ACTION, array( UploadStorage::class, 'handle_download' ) );
	}

	/**
	 * Enqueue the themed confirm dialog on this screen only.
	 *
	 * Scoped by $hook rather than enqueued globally: this is the only admin
	 * screen the plugin owns that has a destructive link on it, and a component
	 * that sets `inert` on every child of <body> has no business loading on
	 * screens that never open it.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'sweipe-admin-dialog',
			SWEIPE_WIDGETS_URL . 'assets/css/admin/dialog.css',
			array(),
			SWEIPE_WIDGETS_VERSION
		);

		wp_enqueue_script(
			'sweipe-admin-dialog',
			SWEIPE_WIDGETS_URL . 'assets/js/admin/dialog.js',
			array(),
			SWEIPE_WIDGETS_VERSION,
			true
		);

		wp_localize_script(
			'sweipe-admin-dialog',
			'sweipeDialogL10n',
			array(
				'alertTitle'   => __( 'Just one thing', 'sweipe-widgets-for-elementor' ),
				'confirmTitle' => __( 'Are you sure?', 'sweipe-widgets-for-elementor' ),
				'ok'           => __( 'Got it', 'sweipe-widgets-for-elementor' ),
				'confirm'      => __( 'Yes, go ahead', 'sweipe-widgets-for-elementor' ),
				'cancel'       => __( 'Cancel', 'sweipe-widgets-for-elementor' ),
			)
		);

		wp_enqueue_script(
			'sweipe-admin-confirm-links',
			SWEIPE_WIDGETS_URL . 'assets/js/admin/confirm-links.js',
			array( 'sweipe-admin-dialog' ),
			SWEIPE_WIDGETS_VERSION,
			true
		);
	}

	/**
	 * Add admin menu.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		// Nobody else gets the menu, so nobody else pays for the count query.
		$unread_count = current_user_can( self::CAPABILITY ) ? $this->manager->get_status_counts()['unread'] : 0;
		$menu_title   = __( 'Form Submissions', 'sweipe-widgets-for-elementor' );

		if ( $unread_count > 0 ) {
			$menu_title .= sprintf(
				' <span class="awaiting-mod count-%d"><span class="pending-count">%d</span></span>',
				$unread_count,
				$unread_count
			);
		}

		add_menu_page(
			__( 'Form Submissions', 'sweipe-widgets-for-elementor' ),
			$menu_title,
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-email-alt',
			30
		);
	}

	/**
	 * Handle single item actions.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || self::MENU_SLUG !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

		if ( 'delete' === $action ) {
			$this->handle_delete();
		}

		if ( 'export' === $action ) {
			$this->handle_export();
		}
	}

	/**
	 * Handle delete action.
	 *
	 * @return void
	 */
	private function handle_delete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$submission_id = isset( $_GET['submission'] ) ? absint( $_GET['submission'] ) : 0;

		if ( ! $submission_id ) {
			return;
		}

		// Verify nonce.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'delete_submission_' . $submission_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'sweipe-widgets-for-elementor' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to delete submissions.', 'sweipe-widgets-for-elementor' ) );
		}

		$this->manager->delete( $submission_id );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::MENU_SLUG,
					'deleted' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle export action.
	 *
	 * @return void
	 */
	private function handle_export(): void {
		// Verify nonce.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'export_submissions' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'sweipe-widgets-for-elementor' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export submissions.', 'sweipe-widgets-for-elementor' ) );
		}

		$args = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['form_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['form_id'] = sanitize_text_field( wp_unslash( $_GET['form_id'] ) );
		}

		$exporter = new CsvExporter( $this->manager );
		$exporter->export( $args );
	}

	/**
	 * Render admin page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		// add_menu_page() already gates the screen; this is the check that still holds if
		// anything ever calls the callback another way.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view form submissions.', 'sweipe-widgets-for-elementor' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';

		if ( 'view' === $action ) {
			$this->render_single_view();
			return;
		}

		$this->render_list_view();
	}

	/**
	 * Render list view.
	 *
	 * @return void
	 */
	private function render_list_view(): void {
		$list_table = new ListTable( $this->manager );
		$list_table->prepare_items();

		// Show notices.
		settings_errors( 'sweipe_forms' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['deleted'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			esc_html_e( 'Submission deleted.', 'sweipe-widgets-for-elementor' );
			echo '</p></div>';
		}

		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">
				<?php esc_html_e( 'Form Submissions', 'sweipe-widgets-for-elementor' ); ?>
			</h1>

			<?php
			$export_url = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => self::MENU_SLUG,
						'action' => 'export',
					),
					admin_url( 'admin.php' )
				),
				'export_submissions'
			);
			?>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action">
				<?php esc_html_e( 'Export CSV', 'sweipe-widgets-for-elementor' ); ?>
			</a>

			<hr class="wp-header-end">

			<?php $list_table->views(); ?>

			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<?php
				$list_table->search_box( __( 'Search Submissions', 'sweipe-widgets-for-elementor' ), 'submission' );
				$list_table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render single submission view.
	 *
	 * @return void
	 */
	private function render_single_view(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$submission_id = isset( $_GET['submission'] ) ? absint( $_GET['submission'] ) : 0;

		if ( ! $submission_id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
			exit;
		}

		$submission = $this->manager->get( $submission_id );

		if ( ! $submission ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
			exit;
		}

		// Mark as read. A GET with no nonce, which is fine only because render_page() has
		// already checked the capability: the worst a forged link can do is mark one read.
		if ( 'unread' === $submission['status'] ) {
			$this->manager->mark_read( $submission_id );
			$submission['status'] = 'read';
		}

		$formatted = $this->manager->format_submission( $submission );

		$back_url = admin_url( 'admin.php?page=' . self::MENU_SLUG );

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'       => self::MENU_SLUG,
					'action'     => 'delete',
					'submission' => $submission_id,
				),
				admin_url( 'admin.php' )
			),
			'delete_submission_' . $submission_id
		);

		/*
		 * `data-sweipe-confirm` rather than `onclick="return confirm(…)"`:
		 * assets/js/admin/confirm-links.js intercepts the click and opens the themed
		 * panel. The plain href is left intact on purpose — with JS off this stays a
		 * working delete link, and the handler behind it checks both the nonce and
		 * `manage_options`, so the dialog is a courtesy and never the boundary.
		 */
		$delete_message = __(
			'This deletes the submission for good. Anything the sender wrote goes with it.',
			'sweipe-widgets-for-elementor'
		);

		?>
		<div class="wrap">
			<h1>
				<?php
				printf(
					/* translators: %d: submission ID */
					esc_html__( 'Submission #%d', 'sweipe-widgets-for-elementor' ),
					absint( $submission_id )
				);
				?>
			</h1>

			<p>
				<a href="<?php echo esc_url( $back_url ); ?>" class="button">
					&larr; <?php esc_html_e( 'Back to Submissions', 'sweipe-widgets-for-elementor' ); ?>
				</a>
				<a href="<?php echo esc_url( $delete_url ); ?>" class="button"
					data-sweipe-confirm="<?php echo esc_attr( $delete_message ); ?>"
					data-sweipe-confirm-ok="<?php esc_attr_e( 'Yes, delete it', 'sweipe-widgets-for-elementor' ); ?>">
					<?php esc_html_e( 'Delete', 'sweipe-widgets-for-elementor' ); ?>
				</a>
			</p>

			<div id="poststuff">
				<div id="post-body" class="metabox-holder columns-2">
					<div id="post-body-content">
						<div class="postbox">
							<h2 class="hndle">
								<?php esc_html_e( 'Form Data', 'sweipe-widgets-for-elementor' ); ?>
							</h2>
							<div class="inside">
								<table class="form-table">
									<tbody>
										<?php foreach ( $formatted['fields'] as $field ) : ?>
											<tr>
												<th scope="row">
													<?php echo esc_html( $field['label'] ?: $field['id'] ); ?>
												</th>
												<td>
													<?php $this->render_field_value( $field ); ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<div id="postbox-container-1" class="postbox-container">
						<div class="postbox">
							<h2 class="hndle">
								<?php esc_html_e( 'Submission Details', 'sweipe-widgets-for-elementor' ); ?>
							</h2>
							<div class="inside">
								<ul>
									<li>
										<strong><?php esc_html_e( 'Form:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<?php echo esc_html( $formatted['form_name'] ); ?>
									</li>
									<li>
										<strong><?php esc_html_e( 'Date:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $formatted['created_at'] ) ) ); ?>
									</li>
									<?php if ( $formatted['post_title'] ) : ?>
										<li>
											<strong><?php esc_html_e( 'Page:', 'sweipe-widgets-for-elementor' ); ?></strong>
											<a href="<?php echo esc_url( get_edit_post_link( $formatted['post_id'] ) ); ?>">
												<?php echo esc_html( $formatted['post_title'] ); ?>
											</a>
										</li>
									<?php endif; ?>
									<?php if ( $formatted['user_name'] ) : ?>
										<li>
											<strong><?php esc_html_e( 'User:', 'sweipe-widgets-for-elementor' ); ?></strong>
											<?php echo esc_html( $formatted['user_name'] ); ?>
										</li>
									<?php endif; ?>
								</ul>
							</div>
						</div>

						<div class="postbox">
							<h2 class="hndle">
								<?php esc_html_e( 'Meta Data', 'sweipe-widgets-for-elementor' ); ?>
							</h2>
							<div class="inside">
								<ul>
									<li>
										<strong><?php esc_html_e( 'IP Address:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<?php echo esc_html( $formatted['user_ip'] ?: '-' ); ?>
									</li>
									<li>
										<strong><?php esc_html_e( 'Page URL:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<?php if ( $formatted['page_url'] ) : ?>
											<a href="<?php echo esc_url( $formatted['page_url'] ); ?>" target="_blank">
												<?php echo esc_html( $formatted['page_url'] ); ?>
											</a>
										<?php else : ?>
											-
										<?php endif; ?>
									</li>
									<li>
										<strong><?php esc_html_e( 'Referrer:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<?php echo esc_html( $formatted['referrer'] ?: '-' ); ?>
									</li>
									<li>
										<strong><?php esc_html_e( 'User Agent:', 'sweipe-widgets-for-elementor' ); ?></strong>
										<small><?php echo esc_html( $formatted['user_agent'] ?: '-' ); ?></small>
									</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render field value for display.
	 *
	 * @param array $field Field data.
	 * @return void
	 */
	private function render_field_value( array $field ): void {
		$value = $field['value'];
		$type  = $field['type'];

		// Handle empty values.
		if ( '' === $value || null === $value ) {
			echo '<em>' . esc_html__( '(empty)', 'sweipe-widgets-for-elementor' ) . '</em>';
			return;
		}

		// Uploaded files are not public, so they are linked through the download handler.
		if ( 'upload' === $type ) {
			$this->render_upload_value( $value );
			return;
		}

		// Handle arrays (checkboxes, multi-select).
		if ( is_array( $value ) ) {
			echo '<ul style="margin: 0;">';
			foreach ( $value as $v ) {
				echo '<li>' . esc_html( $v ) . '</li>';
			}
			echo '</ul>';
			return;
		}

		// Handle specific types.
		switch ( $type ) {
			case 'email':
				printf(
					'<a href="mailto:%s">%s</a>',
					esc_attr( $value ),
					esc_html( $value )
				);
				break;

			case 'url':
				printf(
					'<a href="%s" target="_blank">%s</a>',
					esc_url( $value ),
					esc_html( $value )
				);
				break;

			case 'textarea':
				echo wp_kses_post( nl2br( esc_html( $value ) ) );
				break;

			case 'acceptance':
				echo $value ? esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ) : esc_html__( 'No', 'sweipe-widgets-for-elementor' );
				break;

			default:
				echo esc_html( $value );
		}
	}

	/**
	 * An upload field's files, each a link to the capability-checked download handler.
	 *
	 * A file uploaded before the private store existed sits in the public uploads folder
	 * under the address it was saved with; that address is printed as text, as it always was.
	 *
	 * @param string|array $value Stored field value.
	 * @return void
	 */
	private function render_upload_value( $value ): void {
		$references = UploadStorage::references( $value );
		$count      = count( $references );
		$items      = array();

		foreach ( $references as $index => $reference ) {
			$url = UploadStorage::download_url( $reference );

			if ( null === $url ) {
				$items[] = esc_html( $reference );
				continue;
			}

			$extension = strtoupper( (string) pathinfo( $reference, PATHINFO_EXTENSION ) );
			$label     = $count > 1
				/* translators: 1: file number, 2: file extension, e.g. PDF */
				? sprintf( __( 'Download file %1$d (%2$s)', 'sweipe-widgets-for-elementor' ), $index + 1, $extension )
				/* translators: %s: file extension, e.g. PDF */
				: sprintf( __( 'Download file (%s)', 'sweipe-widgets-for-elementor' ), $extension );

			$items[] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
		}

		echo wp_kses_post( implode( '<br>', $items ) );
	}
}
