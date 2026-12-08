<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Undo for the most recent import.
 *
 * While an import runs, the IDs of the names it CREATES are appended to one small file (one line per name) in the
 * protected import folder, and a single option holds the summary. That is one file and one row for the whole import -
 * not an extra database row per name, which would add 100,000 rows to a 100,000-name import.
 *
 * Undoing moves those names to the Trash (recoverable), a batch at a time so it cannot time out, with term counting
 * deferred so each category is recounted once instead of once per name. Only the last import can be undone: starting
 * a new one replaces the record. Names an import merely UPDATED are not touched (there is nothing cheap to restore),
 * and categories it created stay.
 */
class WPNED_Import_Undo {

	const OPTION = 'wpned_last_import';
	const ACTION = 'wpned_import_undo';
	const BATCH  = 200;

	/** Where the created IDs are kept, or '' if the token is not a plain alphanumeric one. */
	public static function file_path( $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]+$/', $token ) ) {
			return '';
		}
		$dir = class_exists( 'WPNED_Importer' ) ? WPNED_Importer::get_import_dir() : false;
		return $dir ? trailingslashit( $dir ) . 'undo-' . $token . '.txt' : '';
	}

	/** Called when a new import is prepared: forgets the previous one and starts a fresh record. */
	public static function begin( $token, $update_mode ) {
		$old = get_option( self::OPTION );
		if ( is_array( $old ) && ! empty( $old['token'] ) ) {
			$old_path = self::file_path( $old['token'] );
			if ( '' !== $old_path && file_exists( $old_path ) ) {
				wp_delete_file( $old_path );
			}
		}

		update_option(
			self::OPTION,
			array(
				'token'        => (string) $token,
				'started'      => time(),
				'finished'     => false,
				'created'      => 0,
				'updated'      => 0,
				'skipped'      => 0,
				'update_mode'  => (bool) $update_mode,
				'undo_offset'  => 0,
				'undo_removed' => 0,
				'undo_missing' => 0,
				'undone'       => false,
			),
			false
		);
	}

	/**
	 * Called after each import batch.
	 *
	 * @param string $token
	 * @param int[]  $created_ids IDs of the names this batch created.
	 */
	public static function record_batch( $token, array $created_ids, $updated, $skipped, $finished ) {
		$st = get_option( self::OPTION );
		if ( ! is_array( $st ) || ( $st['token'] ?? '' ) !== $token ) {
			return;
		}

		$ids = array_values( array_filter( array_map( 'intval', $created_ids ), function ( $id ) {
			return $id > 0; // only real post IDs are ever written
		} ) );
		if ( $ids ) {
			$path = self::file_path( $token );
			if ( '' !== $path ) {
				file_put_contents( $path, implode( "\n", $ids ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- appends to the plugin's own log in its private import folder (LOCK_EX needs the native call).
			}
		}

		$st['created']  += count( $ids );
		$st['updated']  += (int) $updated;
		$st['skipped']  += (int) $skipped;
		$st['finished']  = (bool) $finished;
		update_option( self::OPTION, $st, false );
	}

	/** A cancelled import can still be undone, and must not look "still running". */
	public static function mark_finished( $token ) {
		$st = get_option( self::OPTION );
		if ( is_array( $st ) && ( $st['token'] ?? '' ) === $token ) {
			$st['finished'] = true;
			update_option( self::OPTION, $st, false );
		}
	}

	/** @return array|null */
	public static function status() {
		$st = get_option( self::OPTION );
		return ( is_array( $st ) && ! empty( $st['token'] ) ) ? $st : null;
	}

	/** @return true|string True, or the reason it cannot be undone. */
	public static function can_undo() {
		$st = self::status();
		if ( ! $st ) {
			return __( 'There is no import to undo.', 'estasoft-name-catalog' );
		}
		if ( ! empty( $st['undone'] ) ) {
			return __( 'The last import has already been undone.', 'estasoft-name-catalog' );
		}
		if ( (int) $st['created'] < 1 ) {
			return __( 'The last import did not create any new names, so there is nothing to undo.', 'estasoft-name-catalog' );
		}
		if ( empty( $st['finished'] ) && false !== get_transient( 'wpned_import_' . $st['token'] ) ) {
			return __( 'An import is still running. Wait for it to finish (or cancel it) first.', 'estasoft-name-catalog' );
		}
		$path = self::file_path( $st['token'] );
		if ( '' === $path || ! is_readable( $path ) ) {
			return __( 'The record of that import is no longer available.', 'estasoft-name-catalog' );
		}
		return true;
	}

	/**
	 * Moves the next batch of created names to the Trash.
	 *
	 * @return array{removed:int, missing:int, total:int, done:bool}
	 */
	public static function undo_batch() {
		$st   = self::status();
		$path = $st ? self::file_path( $st['token'] ) : '';
		if ( ! $st || '' === $path || ! is_readable( $path ) ) {
			return array( 'removed' => 0, 'missing' => 0, 'total' => 0, 'done' => true );
		}

		$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the plugin's own undo log one line at a time; WP_Filesystem has no streaming reader.
		fseek( $handle, (int) $st['undo_offset'] );

		if ( function_exists( 'wp_defer_term_counting' ) ) {
			wp_defer_term_counting( true );
		}

		$lines = 0;
		while ( $lines < self::BATCH && false !== ( $line = fgets( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$lines;
			$line = trim( $line );
			if ( '' === $line || ! ctype_digit( $line ) || (int) $line < 1 ) {
				continue; // a damaged line is skipped, never guessed at
			}

			$post = get_post( (int) $line );
			// Only ever names: whatever the file says, nothing else is touched.
			if ( ! $post || 'wpned_name' !== $post->post_type || 'trash' === $post->post_status ) {
				++$st['undo_missing'];
				continue;
			}
			if ( wp_trash_post( (int) $line ) ) {
				++$st['undo_removed'];
			} else {
				++$st['undo_missing'];
			}
		}

		$st['undo_offset'] = ftell( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.

		if ( function_exists( 'wp_defer_term_counting' ) ) {
			wp_defer_term_counting( false );
		}

		$done = $st['undo_offset'] >= filesize( $path );
		if ( $done ) {
			$st['undone'] = true;
			wp_delete_file( $path );
		}
		update_option( self::OPTION, $st, false );

		return array(
			'removed' => (int) $st['undo_removed'],
			'missing' => (int) $st['undo_missing'],
			'total'   => (int) $st['created'],
			'done'    => $done,
		);
	}

	public static function ajax_undo() {
		check_ajax_referer( WPNED_Importer::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( WPNED_Importer::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		$can = self::can_undo();
		if ( true !== $can ) {
			wp_send_json_error( array( 'message' => $can ) );
			return;
		}

		wp_send_json_success( self::undo_batch() );
	}

	/** The box on the Import page. */
	public static function render_box() {
		$st  = self::status();
		$can = self::can_undo();
		?>
		<div class="wpned-undo-box" style="margin-top:2em">
			<h2><?php esc_html_e( 'Undo last import', 'estasoft-name-catalog' ); ?></h2>
			<?php if ( ! $st ) : ?>
				<p><?php esc_html_e( 'Nothing to undo yet. After an import, you can reverse it here.', 'estasoft-name-catalog' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: date and time, 2: names created, 3: names updated, 4: rows skipped */
							__( 'Last import: %1$s - %2$s names created, %3$s updated, %4$s skipped.', 'estasoft-name-catalog' ),
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $st['started'] ),
							number_format_i18n( $st['created'] ),
							number_format_i18n( $st['updated'] ),
							number_format_i18n( $st['skipped'] )
						)
					);
					?>
				</p>
				<?php if ( ! empty( $st['undone'] ) ) : ?>
					<p><?php echo esc_html( sprintf( /* translators: %s: number of names */ __( 'This import was undone: %s names were moved to the Trash.', 'estasoft-name-catalog' ), number_format_i18n( $st['undo_removed'] ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Moves the names that import created to the Trash, where you can restore them. Names it only updated are left as they are, and any categories it created stay. Only the most recent import can be undone.', 'estasoft-name-catalog' ); ?></p>
			<p>
				<button type="button" class="button" id="wpned-import-undo" <?php disabled( true !== $can ); ?> <?php if ( $st ) : ?>data-started="<?php echo esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $st['started'] ) ); ?>" data-created="<?php echo esc_attr( number_format_i18n( $st['created'] ) ); ?>"<?php endif; ?>><?php esc_html_e( 'Undo last import', 'estasoft-name-catalog' ); ?></button>
				<span id="wpned-import-undo-status" role="status" aria-live="polite">
					<?php echo ( $st && true !== $can && empty( $st['undone'] ) ) ? esc_html( $can ) : ''; ?>
				</span>
			</p>
		</div>
		<?php
	}
}
