<?php
/**
 * Database Cleanup admin screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DatabaseCleanup;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A submenu under All-In-One Utilities: summary counts (items to clean,
 * database size, reclaimable space), then every cleanup category as a row
 * -- what it cleans on the left, its live count and "Clean" button on the
 * right -- grouped by kind, with checkboxes to clean several at once.
 * Always registered (this is a tool, not a configurable behavior); Pro and
 * the Woo Add-on can add their own sections after the list via the
 * `aiou_database_cleanup_sections` action -- see Pro's Export/Import.
 */
final class AdminPage {

	public const PAGE_SLUG = 'aiou-database-cleanup';
	private const CAP      = 'manage_options';
	private const NONCE    = 'aiou-database-cleanup';

	/**
	 * Rows shown in a category's "View" popup.
	 */
	private const PREVIEW_LIMIT = 100;

	/**
	 * Categories that tidy up rather than delete content. They are left out
	 * of the "items to clean" total.
	 */
	private const MAINTENANCE = array( 'optimize_tables' );

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_post_aiou_database_cleanup_clean', array( $this, 'handle_clean' ) );
		add_action( 'wp_ajax_aiou_database_cleanup_preview', array( $this, 'ajax_preview' ) );
	}

	/**
	 * Register the submenu.
	 *
	 * @return void
	 */
	public function register_page(): void {
		add_submenu_page(
			Menu::SLUG,
			__( 'Database Cleanup', 'all-in-one-utilities' ),
			__( 'Database Cleanup', 'all-in-one-utilities' ),
			self::CAP,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * The categories grouped for display. A category added later that isn't
	 * listed here lands in "Other", so nothing is ever hidden.
	 *
	 * @param CleanupTask[] $tasks Every task.
	 * @return array<string, array{label: string, tasks: CleanupTask[]}>
	 */
	private function groups( array $tasks ): array {

		$map = array(
			'posts'       => array( __( 'Posts', 'all-in-one-utilities' ), array( 'revisions', 'auto_drafts', 'trashed_posts' ) ),
			'comments'    => array( __( 'Comments', 'all-in-one-utilities' ), array( 'spam_comments', 'trashed_comments', 'pingbacks_trackbacks' ) ),
			'orphans'     => array( __( 'Orphaned data', 'all-in-one-utilities' ), array( 'orphaned_postmeta', 'orphaned_commentmeta', 'orphaned_usermeta', 'orphaned_term_relationships' ) ),
			'maintenance' => array( __( 'Maintenance', 'all-in-one-utilities' ), array( 'expired_transients', 'optimize_tables' ) ),
		);

		$groups = array();
		$placed = array();

		foreach ( $map as $key => list( $label, $ids ) ) {
			$groups[ $key ] = array(
				'label' => $label,
				'tasks' => array(),
			);
			foreach ( $ids as $id ) {
				foreach ( $tasks as $task ) {
					if ( $task->id === $id ) {
						$groups[ $key ]['tasks'][] = $task;
						$placed[]                  = $id;
					}
				}
			}
		}

		$other = array_values(
			array_filter(
				$tasks,
				static function ( CleanupTask $task ) use ( $placed ) {
					return ! in_array( $task->id, $placed, true );
				}
			)
		);

		if ( $other ) {
			$groups['other'] = array(
				'label' => __( 'Other', 'all-in-one-utilities' ),
				'tasks' => $other,
			);
		}

		return array_filter(
			$groups,
			static function ( array $group ) {
				return ! empty( $group['tasks'] );
			}
		);
	}

	/**
	 * Size and reclaimable space of this site's own tables, in bytes.
	 *
	 * @return array{size: int, free: int, tables: int}
	 */
	private function database_size(): array {

		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live figures for an admin tool.
			$wpdb->prepare(
				'SELECT COUNT(*) AS tables, COALESCE(SUM(data_length + index_length), 0) AS size, COALESCE(SUM(data_free), 0) AS free FROM information_schema.TABLES WHERE table_schema = %s AND table_name LIKE %s',
				$wpdb->dbname,
				$wpdb->esc_like( $wpdb->prefix ) . '%'
			)
		);

		return array(
			'size'   => $row ? (int) $row->size : 0,
			'free'   => $row ? (int) $row->free : 0,
			'tables' => $row ? (int) $row->tables : 0,
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		$notice = get_transient( 'aiou_database_cleanup_notice_' . get_current_user_id() );
		delete_transient( 'aiou_database_cleanup_notice_' . get_current_user_id() );

		$tasks  = CleanupTasks::all();
		$counts = array();
		foreach ( $tasks as $task ) {
			$counts[ $task->id ] = (int) ( $task->count )();
		}

		$to_clean = 0;
		$dirty    = 0;
		$content  = 0;
		foreach ( $counts as $id => $count ) {
			if ( in_array( $id, self::MAINTENANCE, true ) ) {
				continue;
			}
			++$content;
			$to_clean += $count;
			if ( $count > 0 ) {
				++$dirty;
			}
		}

		$db = $this->database_size();

		AdminShell::page_start(
			array(
				'title'       => __( 'Database Cleanup', 'all-in-one-utilities' ),
				'description' => __( 'Remove leftover data WordPress no longer needs. Nothing runs automatically -- each category is only cleaned when you click its button.', 'all-in-one-utilities' ),
				'class'       => 'aiou-dbc',
			)
		);
		?>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="aiou-stats">
				<div class="aiou-stat<?php echo $to_clean ? ' aiou-stat--alert' : ''; ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Items to clean', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $to_clean ) ); ?></span>
					<?php /* translators: 1: categories with items, 2: all categories */ ?>
					<span class="aiou-stat__note"><?php echo esc_html( sprintf( __( 'in %1$s of %2$s categories', 'all-in-one-utilities' ), number_format_i18n( $dirty ), number_format_i18n( $content ) ) ); ?></span>
				</div>
				<div class="aiou-stat">
					<span class="aiou-stat__label"><?php esc_html_e( 'Database size', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( size_format( $db['size'], 1 ) ? size_format( $db['size'], 1 ) : '0 B' ); ?></span>
					<?php /* translators: %s: number of tables */ ?>
					<span class="aiou-stat__note"><?php echo esc_html( sprintf( _n( '%s table', '%s tables', $db['tables'], 'all-in-one-utilities' ), number_format_i18n( $db['tables'] ) ) ); ?></span>
				</div>
				<div class="aiou-stat">
					<span class="aiou-stat__label"><?php esc_html_e( 'Reclaimable space', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( $db['free'] ? size_format( $db['free'], 1 ) : '0 B' ); ?></span>
					<span class="aiou-stat__note"><?php esc_html_e( 'freed by "Optimize tables"', 'all-in-one-utilities' ); ?></span>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="aiou-dbc-form" class="aiou-dbc__panel aiou-confirm-form" data-confirm-message="<?php esc_attr_e( 'This permanently deletes the items in the chosen categories. Continue?', 'all-in-one-utilities' ); ?>">
				<input type="hidden" name="action" value="aiou_database_cleanup_clean" />
				<?php wp_nonce_field( self::NONCE ); ?>

				<div class="aiou-dbc__toolbar">
					<label class="aiou-dbc__check-all">
						<input type="checkbox" data-aiou-check-all="tasks[]" />
						<?php esc_html_e( 'Select all with items', 'all-in-one-utilities' ); ?>
					</label>
					<button type="submit" name="task" value="selected" class="aiou-btn"><?php esc_html_e( 'Clean selected', 'all-in-one-utilities' ); ?></button>
				</div>

				<?php foreach ( $this->groups( $tasks ) as $key => $group ) : ?>
					<section class="aiou-dbc__group" aria-labelledby="aiou-dbc-<?php echo esc_attr( $key ); ?>">
						<h2 class="aiou-dbc__group-title" id="aiou-dbc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $group['label'] ); ?></h2>

						<?php
						foreach ( $group['tasks'] as $task ) :
							$count       = $counts[ $task->id ];
							$maintenance = in_array( $task->id, self::MAINTENANCE, true );
							$field_id    = 'aiou-dbc-task-' . $task->id;
							?>
							<div class="aiou-dbc__row<?php echo $count > 0 && ! $maintenance ? ' has-items' : ''; ?>">
								<input type="checkbox" class="aiou-dbc__check" id="<?php echo esc_attr( $field_id ); ?>" name="tasks[]" value="<?php echo esc_attr( $task->id ); ?>" <?php disabled( 0 === $count ); ?> />
								<label class="aiou-dbc__info" for="<?php echo esc_attr( $field_id ); ?>">
									<span class="aiou-dbc__label"><?php echo esc_html( $task->label ); ?></span>
									<span class="aiou-dbc__desc"><?php echo esc_html( $task->description ); ?></span>
								</label>
								<?php if ( $count > 0 ) : ?>
									<span class="aiou-dbc__count<?php echo $maintenance ? '' : ' is-dirty'; ?>">
										<?php
										if ( $maintenance ) {
											/* translators: %s: number of database tables */
											echo esc_html( sprintf( _n( '%s table', '%s tables', $count, 'all-in-one-utilities' ), number_format_i18n( $count ) ) );
										} else {
											/* translators: %s: number of items */
											echo esc_html( sprintf( _n( '%s item', '%s items', $count, 'all-in-one-utilities' ), number_format_i18n( $count ) ) );
										}
										?>
									</span>
								<?php else : ?>
									<span></span>
								<?php endif; ?>
								<span class="aiou-dbc__action">
									<?php if ( $count > 0 && $task->preview ) : ?>
										<button type="button" class="aiou-btn aiou-btn--ghost aiou-dbc__view" data-task="<?php echo esc_attr( $task->id ); ?>" aria-haspopup="dialog">
											<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
											<?php
											echo $maintenance ? esc_html__( 'View tables', 'all-in-one-utilities' ) : esc_html__( 'View', 'all-in-one-utilities' );
											/* translators: %s: cleanup category label */
											echo '<span class="screen-reader-text">' . esc_html( sprintf( __( '%s that will be cleaned', 'all-in-one-utilities' ), $task->label ) ) . '</span>';
											?>
										</button>
									<?php endif; ?>
									<?php if ( $count > 0 ) : ?>
										<button type="submit" name="task" value="<?php echo esc_attr( $task->id ); ?>" class="aiou-btn<?php echo $maintenance ? ' aiou-btn--ghost' : ''; ?>"<?php echo $maintenance ? ' data-confirm-message="' . esc_attr__( 'Optimize all of this site\'s database tables now? No data is deleted, but it can take a moment on a large site.', 'all-in-one-utilities' ) . '"' : ''; ?>>
											<?php echo $maintenance ? esc_html__( 'Optimize', 'all-in-one-utilities' ) : esc_html__( 'Clean', 'all-in-one-utilities' ); ?>
										</button>
									<?php else : ?>
										<span class="aiou-dbc__done"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Nothing to clean', 'all-in-one-utilities' ); ?></span>
									<?php endif; ?>
								</span>
							</div>
						<?php endforeach; ?>
					</section>
				<?php endforeach; ?>
			</form>

			<div class="aiou-modal-overlay aiou-dbc__modal" id="aiou-dbc-modal" data-nonce="<?php echo esc_attr( wp_create_nonce( 'aiou-database-cleanup-preview' ) ); ?>" hidden>
				<div class="aiou-modal aiou-modal--wide" role="dialog" aria-modal="true" aria-labelledby="aiou-dbc-modal-title">
					<div class="aiou-modal__header">
						<h2 id="aiou-dbc-modal-title"></h2>
						<button type="button" class="aiou-modal__close" aria-label="<?php esc_attr_e( 'Close', 'all-in-one-utilities' ); ?>">&times;</button>
					</div>
					<div class="aiou-modal__body"></div>
					<div class="aiou-modal__footer" hidden>
						<span class="aiou-modal__note"></span>
						<button type="button" class="aiou-btn aiou-btn--ghost aiou-modal__cancel"><?php esc_html_e( 'Close', 'all-in-one-utilities' ); ?></button>
						<button type="submit" form="aiou-dbc-form" name="task" value="" class="aiou-btn aiou-dbc__modal-clean"></button>
					</div>
				</div>
			</div>

			<p class="aiou-dbc__tip">
				<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
				<?php esc_html_e( 'Deleted items can\'t be restored. Take a database backup first if you might need them.', 'all-in-one-utilities' ); ?>
			</p>

			<?php
			/**
			 * Fires after the cleanup list so Pro and the Woo Add-on can add
			 * their own sections (e.g. Pro's database export/import) without
			 * a separate submenu page.
			 *
			 * @since 2.0.0
			 */
			do_action( 'aiou_database_cleanup_sections' );

			AdminShell::page_aside();
			?>
		<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'Before you clean', 'all-in-one-utilities' ); ?>">
			<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'Before you clean', 'all-in-one-utilities' ); ?></h2>
			<div class="aiou-doc-panel__body">
				<ul class="aiou-tools__tips">
					<li><?php esc_html_e( 'Use "View" to see a sample of what a category would remove.', 'all-in-one-utilities' ); ?></li>
					<li><?php esc_html_e( '"Optimize tables" deletes nothing; it only reclaims unused space.', 'all-in-one-utilities' ); ?></li>
				</ul>
			</div>
		</aside>
		<?php
		AdminShell::page_end();
	}

	/**
	 * AJAX: a sample of the rows one category's "Clean" would remove, for
	 * the "View" popup. Read-only.
	 *
	 * @return void
	 */
	public function ajax_preview(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'all-in-one-utilities' ) ), 403 );
		}

		check_ajax_referer( 'aiou-database-cleanup-preview' );

		$task = CleanupTasks::get( isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '' );

		if ( ! $task || ! $task->preview ) {
			wp_send_json_error( array( 'message' => __( 'There is no preview for this category.', 'all-in-one-utilities' ) ), 400 );
		}

		$maintenance = in_array( $task->id, self::MAINTENANCE, true );
		$count       = (int) ( $task->count )();
		$preview     = ( $task->preview )( self::PREVIEW_LIMIT );
		$rows        = array_values( (array) ( $preview['rows'] ?? array() ) );
		$shown       = count( $rows );

		if ( $maintenance ) {
			$note   = __( 'These tables are optimized. No data is deleted.', 'all-in-one-utilities' );
			$button = __( 'Optimize', 'all-in-one-utilities' );
		} else {
			$note = $shown < $count
				/* translators: 1: rows shown, 2: total rows */
				? sprintf( __( 'Showing the first %1$s of %2$s items. Cleaning deletes all of them permanently.', 'all-in-one-utilities' ), number_format_i18n( $shown ), number_format_i18n( $count ) )
				/* translators: %s: number of items */
				: sprintf( _n( 'This %s item is deleted permanently.', 'These %s items are deleted permanently.', $count, 'all-in-one-utilities' ), number_format_i18n( $count ) );
			/* translators: %s: number of items */
			$button = sprintf( _n( 'Clean %s item', 'Clean %s items', $count, 'all-in-one-utilities' ), number_format_i18n( $count ) );
		}

		wp_send_json_success(
			array(
				'task'        => $task->id,
				'title'       => $task->label,
				'maintenance' => $maintenance,
				'count'       => $count,
				'columns'     => (array) ( $preview['columns'] ?? array() ),
				'rows'        => $rows,
				'note'        => $note,
				'button'      => $button,
				'confirm'     => $maintenance ? __( 'Optimize all of this site\'s database tables now? No data is deleted, but it can take a moment on a large site.', 'all-in-one-utilities' ) : '',
				'empty'       => __( 'Nothing to clean in this category any more.', 'all-in-one-utilities' ),
			)
		);
	}

	/**
	 * Handle a "Clean" (one category) or "Clean selected" submission.
	 *
	 * @return void
	 */
	public function handle_clean(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::NONCE );

		$task_id  = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$redirect = wp_get_referer();
		$redirect = $redirect ? $redirect : admin_url( 'admin.php?page=' . self::PAGE_SLUG );

		$ids = 'selected' === $task_id
			? array_map( 'sanitize_key', (array) wp_unslash( $_POST['tasks'] ?? array() ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each id is sanitize_key()'d.
			: array( $task_id );

		$tasks = array_filter( array_map( array( CleanupTasks::class, 'get' ), array_unique( $ids ) ) );

		if ( ! $tasks ) {
			$this->notice(
				$redirect,
				'error',
				'selected' === $task_id ? __( 'Choose at least one category to clean.', 'all-in-one-utilities' ) : __( 'Unknown cleanup category.', 'all-in-one-utilities' )
			);
		}

		$affected = 0;
		$labels   = array();
		foreach ( $tasks as $task ) {
			$affected += (int) ( $task->clean )();
			$labels[]  = $task->label;
		}

		if ( 0 === $affected ) {
			$message = __( 'Nothing needed cleaning in the chosen categories.', 'all-in-one-utilities' );
		} elseif ( 1 === count( $tasks ) ) {
			/* translators: 1: number of items affected, 2: category label */
			$message = sprintf( __( 'Cleaned %1$s item(s) from "%2$s".', 'all-in-one-utilities' ), number_format_i18n( $affected ), $labels[0] );
		} else {
			/* translators: 1: number of items affected, 2: number of categories */
			$message = sprintf( __( 'Cleaned %1$s item(s) across %2$s categories.', 'all-in-one-utilities' ), number_format_i18n( $affected ), number_format_i18n( count( $tasks ) ) );
		}

		$this->notice( $redirect, 'success', $message );
	}

	/**
	 * Store a one-time notice and redirect back to the cleanup screen.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Notice text.
	 * @return never
	 */
	private function notice( string $redirect, string $type, string $message ) {
		set_transient(
			'aiou_database_cleanup_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $redirect );
		exit;
	}
}
