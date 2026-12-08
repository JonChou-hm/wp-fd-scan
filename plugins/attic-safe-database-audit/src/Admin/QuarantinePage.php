<?php
namespace Attic\Admin;

use Attic\Quarantine\Quarantine;
use Attic\Support\Caps;
use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class QuarantinePage {

	public static function handle_restore(): void {
		if ( ! Caps::current_user_can() ) {
			wp_die( esc_html__( 'Permission denied.', 'attic-safe-database-audit' ) );
		}

		check_admin_referer( 'attic_restore_batch' );

		$batch_id = isset( $_POST['batch_id'] ) ? absint( $_POST['batch_id'] ) : 0;
		if ( ! $batch_id ) {
			wp_safe_redirect( self::url() );
			exit;
		}

		$result = Quarantine::restore_batch( $batch_id );

		wp_safe_redirect(
			add_query_arg(
				[
					'page'     => Menu::PAGE_SLUG,
					'view'     => 'quarantine',
					'restored' => $result['restored'],
					'skipped'  => $result['skipped'],
					'erred'    => count( $result['errors'] ),
				],
				admin_url( 'tools.php' )
			)
		);
		exit;
	}

	public static function url(): string {
		return admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=quarantine' );
	}

	public static function render(): void {
		global $wpdb;

		if ( ! Caps::current_user_can() ) {
			wp_die( esc_html__( 'Permission denied.', 'attic-safe-database-audit' ) );
		}

		Quarantine::purge_batch(); // Lazy purge of anything past its undo window.

		$batches = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables; no core API reaches custom rows.
			"SELECT b.*, COUNT(q.id) AS items_present
			FROM {$wpdb->prefix}attic_quarantine_batches b
			LEFT JOIN {$wpdb->prefix}attic_quarantine q ON q.batch_id = b.id AND q.restored_at IS NULL
			GROUP BY b.id
			ORDER BY b.id DESC
			LIMIT 50"
		);

		$notice = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET notice params set by the restore redirect.
		if ( isset( $_GET['restored'] ) ) {
			$notice = sprintf(
				/* translators: 1: restored count, 2: skipped count */
				esc_html__( 'Restored %1$d item(s); %2$d skipped (already re-created).', 'attic-safe-database-audit' ),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only counter covered by the redirect flow.
				absint( wp_unslash( $_GET['restored'] ) ),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- display-only counters; absint below.
				absint( wp_unslash( $_GET['skipped'] ?? 0 ) )
			);
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET notice params.
			if ( absint( wp_unslash( $_GET['erred'] ?? 0 ) ) > 0 ) {
				$notice .= ' ' . sprintf(
					/* translators: %d: error count */
					esc_html__( '%d item(s) failed — check the log.', 'attic-safe-database-audit' ),
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- display-only counters; absint below.
					absint( wp_unslash( $_GET['erred'] ?? 0 ) )
				);
			}
		}
		?>
		<div class="wrap attic-wrap">
			<h1><?php esc_html_e( 'Attic — Quarantine', 'attic-safe-database-audit' ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG ) ); ?>">
					<?php esc_html_e( '← Back to scan', 'attic-safe-database-audit' ); ?>
				</a>
				&nbsp;|&nbsp;
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=findings' ) ); ?>">
					<?php esc_html_e( 'Findings', 'attic-safe-database-audit' ); ?>
				</a>
			</p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<p class="attic-muted">
				<?php
				printf(
					/* translators: %d: purge window in days */
					esc_html__( 'Every action here is reversible. Batches are purged automatically after %d days.', 'attic-safe-database-audit' ),
					(int) Settings::load()->purge_after_days()
				);
				?>
			</p>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Batch', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Created', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Items', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Purge after', 'attic-safe-database-audit' ); ?></th>
						<th><?php esc_html_e( 'Action', 'attic-safe-database-audit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $batches ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing has been quarantined yet.', 'attic-safe-database-audit' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $batches as $batch ) : ?>
					<tr>
						<td>#<?php echo (int) $batch->id; ?></td>
						<td><?php echo esc_html( $batch->created_at ); ?></td>
						<td><?php echo (int) $batch->items_present; ?></td>
						<td><?php echo esc_html( $batch->purge_after ?? '—' ); ?></td>
						<td>
							<?php if ( ! $batch->restored_at && (int) $batch->items_present > 0 ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
									onsubmit="return confirm('<?php echo esc_js( sprintf( /* translators: %d: item count */ __( 'Restore all %d item(s) in this batch?', 'attic-safe-database-audit' ), (int) $batch->items_present ) ); ?>');">
									<input type="hidden" name="action" value="attic_restore_batch" />
									<input type="hidden" name="batch_id" value="<?php echo (int) $batch->id; ?>" />
									<?php wp_nonce_field( 'attic_restore_batch' ); ?>
									<button type="submit" class="button"><?php esc_html_e( 'Restore batch', 'attic-safe-database-audit' ); ?></button>
								</form>
							<?php elseif ( $batch->restored_at ) : ?>
								<em><?php echo esc_html__( 'Restored', 'attic-safe-database-audit' ) . ' ' . esc_html( $batch->restored_at ); ?></em>
							<?php else : ?>
								<em><?php esc_html_e( 'Empty', 'attic-safe-database-audit' ); ?></em>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
