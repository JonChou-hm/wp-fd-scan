<?php
/**
 * Redirects screen: redirect list, add form, 404 log, removed pages, imports and CSV.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirects admin tab.
 */
class AriSEO_Redirects_Admin {

	/**
	 * Removed pages listed before "Show all".
	 */
	const REMOVED_SHOWN = 10;


	const PER_PAGE = 50;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'ariseo_settings_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'ariseo_settings_tab_redirects', array( __CLASS__, 'render' ) );
		add_action( 'admin_notices', array( __CLASS__, 'removed_notice' ) );
		foreach ( array( 'save', 'delete', 'toggle', 'import', 'csv_import', 'csv_export', 'clear_404', 'dismiss_removed' ) as $action ) {
			add_action( 'admin_post_ariseo_redirect_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Add the tab before "Import & tools".
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$out = array();
		foreach ( $tabs as $slug => $label ) {
			if ( 'tools' === $slug ) {
				$out['redirects'] = __( 'Redirects', 'ariseo' );
			}
			$out[ $slug ] = $label;
		}
		if ( ! isset( $out['redirects'] ) ) {
			$out['redirects'] = __( 'Redirects', 'ariseo' );
		}
		return $out;
	}

	/**
	 * URL of the tab.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . AriSEO_Admin::SLUG . '&tab=redirects' ) );
	}

	/**
	 * Check permission and nonce for an admin-post action.
	 *
	 * @param string $action Action.
	 */
	private static function verify( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ariseo' ) );
		}
		check_admin_referer( 'ariseo_redirect_' . $action );
	}

	/**
	 * Go back to the tab with a message.
	 *
	 * @param string $msg  Message key.
	 * @param array  $args Extra args.
	 */
	private static function back( $msg, $args = array() ) {
		wp_safe_redirect( self::url( array_merge( array( 'ariseo_rmsg' => $msg ), $args ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Add or update a redirect.
	 */
	public static function handle_save() {
		self::verify( 'save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		$code   = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
		$match  = isset( $_POST['match_type'] ) && 'prefix' === $_POST['match_type'] ? 'prefix' : 'exact';
		$note   = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		// phpcs:enable

		// Save first; only when that worked is an edited rule's old row removed, so a rejected
		// edit (empty target, loop, database error) never loses the redirect that was there.
		$old    = $id ? AriSEO_Redirects::get( $id ) : null;
		$result = AriSEO_Redirects::add( $source, $target, $code, $match, 'manual', $note );
		$saved  = ! is_wp_error( $result ) || 'ariseo_db_partial' === $result->get_error_code();
		if ( $saved && $old ) {
			$new_id = is_wp_error( $result ) ? (int) $result->get_error_data()['id'] : (int) $result;
			if ( $new_id !== (int) $old['id'] && ! AriSEO_Redirects::delete( (int) $old['id'] ) ) {
				$result = new WP_Error( 'ariseo_db', __( 'The new rule was saved, but the old one could not be removed. Delete it from the list.', 'ariseo' ) );
			}
		}
		if ( is_wp_error( $result ) ) {
			set_transient( 'ariseo_redirect_error_' . get_current_user_id(), $result->get_error_message(), 60 );
			self::back( 'error' );
		}
		self::back( $id ? 'updated' : 'added' );
	}

	/**
	 * Delete a redirect.
	 */
	public static function handle_delete() {
		self::verify( 'delete' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in verify().
		self::back( $id && AriSEO_Redirects::delete( $id ) ? 'deleted' : 'db_error' );
	}

	/**
	 * Switch a redirect on or off.
	 */
	public static function handle_toggle() {
		self::verify( 'toggle' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in verify().
		self::back( $id && AriSEO_Redirects::toggle( $id ) ? 'toggled' : 'db_error' );
	}

	/**
	 * Import redirects from another plugin.
	 */
	public static function handle_import() {
		self::verify( 'import' );
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$result = AriSEO_Redirects::import( $source );
		if ( is_wp_error( $result ) ) {
			self::back( 'db_error' );
		}
		self::back(
			'imported',
			array(
				'added'   => $result['added'],
				'skipped' => $result['skipped'],
			)
		);
	}

	/**
	 * Import a CSV file.
	 */
	public static function handle_csv_import() {
		self::verify( 'csv_import' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$csv = '';
		if ( ! empty( $_FILES['ariseo_csv']['tmp_name'] ) && is_uploaded_file( $_FILES['ariseo_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path from PHP's upload handler.
			if ( ! isset( $_FILES['ariseo_csv']['size'] ) || (int) $_FILES['ariseo_csv']['size'] > 2 * MB_IN_BYTES ) {
				self::back( 'csv_big' );
			}
			$csv = (string) file_get_contents( $_FILES['ariseo_csv']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- local upload; every cell is sanitised in add().
		} elseif ( isset( $_POST['ariseo_csv_text'] ) ) {
			$csv = (string) wp_unslash( $_POST['ariseo_csv_text'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every cell is sanitised in add().
		}
		// phpcs:enable
		if ( '' === trim( $csv ) ) {
			self::back( 'csv_empty' );
		}
		$result = AriSEO_Redirects::import_csv( $csv );
		self::back(
			'imported',
			array(
				'added'   => $result['added'],
				'skipped' => $result['skipped'],
			)
		);
	}

	/**
	 * Download all redirects as CSV.
	 */
	public static function handle_csv_export() {
		self::verify( 'csv_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ariseo-redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo AriSEO_Redirects::export_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells quoted and formula-safe.
		exit;
	}

	/**
	 * Clear one 404 row or the whole log.
	 */
	public static function handle_clear_404() {
		self::verify( 'clear_404' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in verify().
		self::back( AriSEO_Redirects::clear_404( $id ) ? 'cleared' : 'db_error', array( 'view' => '404' ) );
	}

	/**
	 * Forget a removed page without adding a redirect.
	 */
	public static function handle_dismiss_removed() {
		self::verify( 'dismiss_removed' );
		$path = isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in verify().
		if ( '' === $path ) {
			update_option( AriSEO_Redirects::DELETED, array(), false );
			$done = array() === get_option( AriSEO_Redirects::DELETED, array() );
		} else {
			AriSEO_Redirects::forget_deleted( $path );
			$list = get_option( AriSEO_Redirects::DELETED, array() );
			$done = ! is_array( $list ) || ! isset( $list[ $path ] );
		}
		self::back( $done ? 'dismissed' : 'db_error' );
	}

	/* ------------------------------------------------------------------ */
	/* Notice                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * After a published page is trashed or deleted, offer a redirect on the list screen.
	 */
	public static function removed_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! AriSEO_Options::get( 'redirects_enabled' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}
		$list = get_option( AriSEO_Redirects::DELETED, array() );
		if ( ! is_array( $list ) || ! $list ) {
			return;
		}
		$count = count( $list );
		echo '<div class="notice notice-info"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: number of pages */
				_n( '%s published page was removed. Visitors and search engines that follow old links will get a "not found" page.', '%s published pages were removed. Visitors and search engines that follow old links will get a "not found" page.', $count, 'ariseo' ),
				number_format_i18n( $count )
			)
		);
		$ignore = wp_nonce_url( add_query_arg( 'action', 'ariseo_redirect_dismiss_removed', admin_url( 'admin-post.php' ) ), 'ariseo_redirect_dismiss_removed' );
		echo ' <a href="' . esc_url( self::url() . '#ariseo-removed' ) . '">' . esc_html__( 'Choose where to send them', 'ariseo' ) . '</a> | <a href="' . esc_url( $ignore ) . '">' . esc_html__( 'Ignore all', 'ariseo' ) . '</a></p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Screen                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Messages after an action.
	 */
	private static function messages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( empty( $_GET['ariseo_rmsg'] ) ) {
			return;
		}
		$msg     = sanitize_key( wp_unslash( $_GET['ariseo_rmsg'] ) );
		$added   = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0;
		$skipped = isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
		// phpcs:enable
		$map = array(
			'added'     => array( 'success', __( 'Redirect added.', 'ariseo' ) ),
			'updated'   => array( 'success', __( 'Redirect updated.', 'ariseo' ) ),
			'deleted'   => array( 'success', __( 'Redirect deleted.', 'ariseo' ) ),
			'toggled'   => array( 'success', __( 'Redirect switched.', 'ariseo' ) ),
			'cleared'   => array( 'success', __( '404 log cleared.', 'ariseo' ) ),
			'dismissed' => array( 'success', __( 'Removed page forgotten.', 'ariseo' ) ),
			'csv_empty' => array( 'warning', __( 'Choose a CSV file or paste some lines first.', 'ariseo' ) ),
			'csv_big'   => array( 'error', __( 'That file is larger than 2 MB. Split it and import the parts.', 'ariseo' ) ),
			'db_error'  => array( 'error', __( 'The database did not accept the change. Please try again.', 'ariseo' ) ),
			'imported'  => array(
				$skipped ? 'warning' : 'success',
				sprintf(
					/* translators: 1: number added, 2: number skipped */
					__( 'Import finished: %1$s redirects added, %2$s skipped (invalid, looping or pointing to themselves).', 'ariseo' ),
					number_format_i18n( $added ),
					number_format_i18n( $skipped )
				),
			),
		);
		if ( 'error' === $msg ) {
			$key   = 'ariseo_redirect_error_' . get_current_user_id();
			$error = get_transient( $key );
			delete_transient( $key );
			$map['error'] = array( 'error', $error ? $error : __( 'The redirect could not be saved.', 'ariseo' ) );
		}
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $map[ $msg ][0] ) . ' inline"><p>' . esc_html( $map[ $msg ][1] ) . '</p></div>';
		}
	}

	/**
	 * Toggle field posting to the settings option.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function toggle( $key, $label, $help ) {
		$id   = 'ariseo-' . $key;
		$name = AriSEO_Options::OPTION . '[' . $key . ']';
		echo '<div class="ariseo-field ariseo-toggle"><input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) AriSEO_Options::get( $key ), true, false ) . ' aria-describedby="' . esc_attr( $id ) . '-help" />';
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p></div>';
	}

	/**
	 * Status code choices.
	 *
	 * @return array
	 */
	private static function codes() {
		return array(
			301 => __( '301 Moved permanently (most common)', 'ariseo' ),
			302 => __( '302 Found (temporary)', 'ariseo' ),
			307 => __( '307 Temporary redirect', 'ariseo' ),
			308 => __( '308 Permanent redirect', 'ariseo' ),
			410 => __( '410 Gone (deleted on purpose, no redirect)', 'ariseo' ),
			451 => __( '451 Unavailable for legal reasons', 'ariseo' ),
		);
	}

	/**
	 * Render the tab.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::messages();
		$view = isset( $_GET['view'] ) && '404' === $_GET['view'] ? '404' : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.

		echo '<nav class="nav-tab-wrapper ariseo-tabs" aria-label="' . esc_attr__( 'Redirect pages', 'ariseo' ) . '">';
		echo '<a href="' . esc_url( self::url() ) . '" class="nav-tab' . ( 'list' === $view ? ' nav-tab-active" aria-current="page' : '' ) . '">' . esc_html__( 'Redirects', 'ariseo' ) . '</a>';
		echo '<a href="' . esc_url( self::url( array( 'view' => '404' ) ) ) . '" class="nav-tab' . ( '404' === $view ? ' nav-tab-active" aria-current="page' : '' ) . '">' . esc_html__( '404 log', 'ariseo' ) . '</a></nav>';

		if ( '404' === $view ) {
			self::render_404();
			return;
		}

		self::render_removed();
		self::render_form();
		self::render_list();
		self::render_import();
		self::render_settings();
	}

	/**
	 * Removed pages waiting for a decision.
	 */
	private static function render_removed() {
		$list = get_option( AriSEO_Redirects::DELETED, array() );
		if ( ! is_array( $list ) || ! $list ) {
			return;
		}
		$total    = count( $list );
		$show_all = isset( $_GET['removed'] ) && 'all' === $_GET['removed']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$shown    = $show_all ? $list : array_slice( array_reverse( $list, true ), 0, self::REMOVED_SHOWN, true );
		$ignore   = wp_nonce_url( add_query_arg( array( 'action' => 'ariseo_redirect_dismiss_removed' ), admin_url( 'admin-post.php' ) ), 'ariseo_redirect_dismiss_removed' );
		echo '<section class="ariseo-card" id="ariseo-removed"><div class="ariseo-card-head"><h2>' . esc_html__( 'Removed pages', 'ariseo' );
		echo ' <span class="ariseo-num">' . esc_html( number_format_i18n( $total ) ) . '</span></h2>';
		if ( $total > 1 ) {
			echo '<a class="ariseo-card-head__link" href="' . esc_url( $ignore ) . '">' . esc_html__( 'Ignore all', 'ariseo' ) . '</a>';
		}
		echo '</div>';
		echo '<p class="ariseo-intro">' . esc_html__( 'These published pages were trashed or deleted. Send their visitors somewhere useful, or mark them as gone on purpose.', 'ariseo' ) . '</p>';
		echo '<table class="widefat striped ariseo-table"><thead><tr><th scope="col">' . esc_html__( 'Old address', 'ariseo' ) . '</th><th scope="col">' . esc_html__( 'Title', 'ariseo' ) . '</th><th scope="col">' . esc_html__( 'Removed', 'ariseo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'ariseo' ) . '</span></th></tr></thead><tbody>';
		foreach ( $show_all ? array_reverse( $list, true ) : $shown as $path => $item ) {
			$redirect = self::url( array( 'from' => $path ) ) . '#ariseo-add';
			$gone     = self::url(
				array(
					'from' => $path,
					'code' => 410,
				)
			) . '#ariseo-add';
			$dismiss  = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'ariseo_redirect_dismiss_removed',
						'path'   => $path,
					),
					admin_url( 'admin-post.php' )
				),
				'ariseo_redirect_dismiss_removed'
			);
			echo '<tr><td data-label="' . esc_attr__( 'Old address', 'ariseo' ) . '"><code>' . esc_html( $path ) . '</code></td><td data-label="' . esc_attr__( 'Title', 'ariseo' ) . '">' . esc_html( (string) $item['title'] ) . '</td><td data-label="' . esc_attr__( 'Removed', 'ariseo' ) . '">' . esc_html( wp_date( get_option( 'date_format' ), (int) $item['time'] ) ) . '</td>';
			echo '<td class="ariseo-actions"><a class="button button-small" href="' . esc_url( $redirect ) . '">' . esc_html__( 'Redirect', 'ariseo' ) . '</a> <a class="button button-small" href="' . esc_url( $gone ) . '">' . esc_html__( 'Mark as gone (410)', 'ariseo' ) . '</a> <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Ignore', 'ariseo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( ! $show_all && $total > self::REMOVED_SHOWN ) {
			/* translators: %s: number of removed pages */
			echo '<p class="ariseo-more"><a href="' . esc_url( self::url( array( 'removed' => 'all' ) ) . '#ariseo-removed' ) . '">' . esc_html( sprintf( __( 'Show all %s', 'ariseo' ), number_format_i18n( $total ) ) ) . '</a></p>';
		}
		echo '</section>';
	}

	/**
	 * Add / edit form.
	 */
	private static function render_form() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- prefill only.
		$edit = isset( $_GET['edit'] ) ? AriSEO_Redirects::get( absint( $_GET['edit'] ) ) : null;
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$code = isset( $_GET['code'] ) ? absint( $_GET['code'] ) : 301;
		// phpcs:enable
		$row = $edit ? $edit : array(
			'id'         => 0,
			'source'     => $from,
			'target'     => '',
			'code'       => $code,
			'match_type' => 'exact',
			'note'       => '',
		);

		echo '<section class="ariseo-card" id="ariseo-add"><h2>' . esc_html( $edit ? __( 'Edit redirect', 'ariseo' ) : __( 'Add a redirect', 'ariseo' ) ) . '</h2>';
		echo '<p class="ariseo-intro">' . esc_html__( 'Send visitors and search engines from an old address to a new one. When you change a page’s URL, AriSEO adds the redirect for you.', 'ariseo' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ariseo-redirect-form">';
		wp_nonce_field( 'ariseo_redirect_save' );
		echo '<input type="hidden" name="action" value="ariseo_redirect_save" /><input type="hidden" name="id" value="' . esc_attr( (string) (int) $row['id'] ) . '" />';
		echo '<div class="ariseo-field"><label for="ariseo-r-source">' . esc_html__( 'Old address', 'ariseo' ) . '</label>';
		echo '<input type="text" id="ariseo-r-source" name="source" class="regular-text code" required value="' . esc_attr( (string) $row['source'] ) . '" placeholder="/old-page/" aria-describedby="ariseo-r-source-help" />';
		echo '<p class="description" id="ariseo-r-source-help">' . esc_html__( 'A path on this site, such as /old-page/. Letter case and trailing slashes are ignored. Add a ? part (/?p=12) to redirect only that exact address; campaign tags such as utm_source never matter.', 'ariseo' ) . '</p></div>';
		echo '<div class="ariseo-field"><label for="ariseo-r-match">' . esc_html__( 'Match', 'ariseo' ) . '</label><select id="ariseo-r-match" name="match_type">';
		echo '<option value="exact"' . selected( $row['match_type'], 'exact', false ) . '>' . esc_html__( 'This address only', 'ariseo' ) . '</option>';
		echo '<option value="prefix"' . selected( $row['match_type'], 'prefix', false ) . '>' . esc_html__( 'This address and everything below it', 'ariseo' ) . '</option>';
		echo '</select></div>';
		echo '<div class="ariseo-field"><label for="ariseo-r-target">' . esc_html__( 'New address', 'ariseo' ) . '</label>';
		echo '<input type="text" id="ariseo-r-target" name="target" class="regular-text code" value="' . esc_attr( (string) $row['target'] ) . '" placeholder="/new-page/" aria-describedby="ariseo-r-target-help" />';
		echo '<p class="description" id="ariseo-r-target-help">' . esc_html__( 'A path on this site or a full URL. Leave empty for 410 and 451.', 'ariseo' ) . '</p></div>';
		echo '<div class="ariseo-field"><label for="ariseo-r-code">' . esc_html__( 'Type', 'ariseo' ) . '</label><select id="ariseo-r-code" name="code">';
		foreach ( self::codes() as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (int) $row['code'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="ariseo-field"><label for="ariseo-r-note">' . esc_html__( 'Note (optional)', 'ariseo' ) . '</label><input type="text" id="ariseo-r-note" name="note" class="regular-text" value="' . esc_attr( (string) $row['note'] ) . '" /></div>';
		submit_button( $edit ? __( 'Update redirect', 'ariseo' ) : __( 'Add redirect', 'ariseo' ), 'primary', 'submit', false );
		if ( $edit ) {
			echo ' <a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'ariseo' ) . '</a>';
		}
		echo '</form></section>';
	}

	/**
	 * Redirect list.
	 */
	private static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- navigation only.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$data  = AriSEO_Redirects::query( $paged, $search, self::PER_PAGE );
		$codes = self::codes();

		echo '<section class="ariseo-card"><h2>' . esc_html__( 'Your redirects', 'ariseo' ) . '</h2>';
		echo '<form method="get" class="ariseo-search"><input type="hidden" name="page" value="' . esc_attr( AriSEO_Admin::SLUG ) . '" /><input type="hidden" name="tab" value="redirects" />';
		echo '<label class="screen-reader-text" for="ariseo-r-search">' . esc_html__( 'Search redirects', 'ariseo' ) . '</label><input type="search" id="ariseo-r-search" name="s" value="' . esc_attr( $search ) . '" /> ';
		submit_button( __( 'Search', 'ariseo' ), 'secondary', '', false );
		echo '</form>';

		if ( '' !== $data['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The redirects table could not be read. Deactivate and reactivate AriSEO to create it again.', 'ariseo' ) . '</p></div></section>';
			return;
		}
		if ( ! $data['rows'] ) {
			echo '<p>' . esc_html( '' !== $search ? __( 'No redirects match that search.', 'ariseo' ) : __( 'No redirects yet. They appear here when you add one or change the address of a published page.', 'ariseo' ) ) . '</p></section>';
			return;
		}

		echo '<table class="widefat striped ariseo-table"><thead><tr>';
		foreach ( array( __( 'Old address', 'ariseo' ), __( 'New address', 'ariseo' ), __( 'Type', 'ariseo' ), __( 'Hits', 'ariseo' ), __( 'Added by', 'ariseo' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'ariseo' ) . '</span></th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$id      = (int) $row['id'];
			$source  = (string) $row['source'] . ( 'prefix' === $row['match_type'] ? '/*' : '' );
			$target  = '' === (string) $row['target'] ? '—' : (string) $row['target'];
			$label   = isset( $codes[ (int) $row['code'] ] ) ? (string) (int) $row['code'] : '301';
			$origin  = 'auto' === $row['origin'] ? __( 'AriSEO (URL changed)', 'ariseo' ) : ( 0 === strpos( (string) $row['origin'], 'import' ) ? __( 'Import', 'ariseo' ) : __( 'You', 'ariseo' ) );
			$toggle  = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'ariseo_redirect_toggle',
						'id'     => $id,
					),
					admin_url( 'admin-post.php' )
				),
				'ariseo_redirect_toggle'
			);
			$delete  = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'ariseo_redirect_delete',
						'id'     => $id,
					),
					admin_url( 'admin-post.php' )
				),
				'ariseo_redirect_delete'
			);
			$disabled = empty( $row['enabled'] );
			echo '<tr' . ( $disabled ? ' class="ariseo-off"' : '' ) . '><td data-label="' . esc_attr__( 'Old address', 'ariseo' ) . '"><code>' . esc_html( $source ) . '</code>';
			if ( $disabled ) {
				echo ' <span class="ariseo-badge">' . esc_html__( 'Off', 'ariseo' ) . '</span>';
			}
			if ( '' !== (string) $row['note'] ) {
				echo '<br /><span class="description">' . esc_html( (string) $row['note'] ) . '</span>';
			}
			echo '</td><td data-label="' . esc_attr__( 'New address', 'ariseo' ) . '"><code>' . esc_html( $target ) . '</code></td><td data-label="' . esc_attr__( 'Type', 'ariseo' ) . '">' . esc_html( $label ) . '</td><td data-label="' . esc_attr__( 'Hits', 'ariseo' ) . '">' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td><td data-label="' . esc_attr__( 'Added by', 'ariseo' ) . '">' . esc_html( $origin ) . '</td>';
			echo '<td class="ariseo-actions"><a href="' . esc_url( self::url( array( 'edit' => $id ) ) . '#ariseo-add' ) . '">' . esc_html__( 'Edit', 'ariseo' ) . '</a> | ';
			echo '<a href="' . esc_url( $toggle ) . '">' . esc_html( $disabled ? __( 'Switch on', 'ariseo' ) : __( 'Switch off', 'ariseo' ) ) . '</a> | ';
			echo '<a class="ariseo-danger" href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'ariseo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $data['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<nav class="ariseo-pages" aria-label="' . esc_attr__( 'Redirect pages', 'ariseo' ) . '">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( '' !== $search ? array( 's' => $search ) : array() ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</nav>';
		}
		echo '</section>';
	}

	/**
	 * Import from plugins and CSV.
	 */
	private static function render_import() {
		echo '<section class="ariseo-card"><h2>' . esc_html__( 'Import and export', 'ariseo' ) . '</h2>';
		$sources = AriSEO_Redirects::import_sources();
		if ( $sources ) {
			echo '<p class="ariseo-intro">' . esc_html__( 'Redirects found in other plugins. Importing copies them; nothing is deleted from the other plugin. Regular-expression rules are skipped.', 'ariseo' ) . '</p>';
			echo '<div class="ariseo-import">';
			foreach ( $sources as $id => $source ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ariseo-import-row"><div><strong>' . esc_html( $source['label'] ) . '</strong>';
				/* translators: %s: number of redirects */
				echo '<p class="description">' . esc_html( sprintf( _n( '%s redirect found.', '%s redirects found.', $source['count'], 'ariseo' ), number_format_i18n( $source['count'] ) ) ) . '</p></div>';
				wp_nonce_field( 'ariseo_redirect_import' );
				echo '<input type="hidden" name="action" value="ariseo_redirect_import" /><input type="hidden" name="source" value="' . esc_attr( $id ) . '" />';
				submit_button( __( 'Import', 'ariseo' ), 'primary', 'submit', false );
				echo '</form>';
			}
			echo '</div>';
		}

		echo '<h3>' . esc_html__( 'CSV', 'ariseo' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'One redirect per line: old address, new address, type (optional, 301 by default), match (optional: exact or prefix).', 'ariseo' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ariseo_redirect_csv_import' );
		echo '<input type="hidden" name="action" value="ariseo_redirect_csv_import" />';
		echo '<p><label for="ariseo-csv-file">' . esc_html__( 'CSV file', 'ariseo' ) . '</label><br /><input type="file" id="ariseo-csv-file" name="ariseo_csv" accept=".csv,text/csv" /></p>';
		echo '<p><label for="ariseo-csv-text">' . esc_html__( 'Or paste lines', 'ariseo' ) . '</label><br /><textarea id="ariseo-csv-text" name="ariseo_csv_text" class="large-text code" rows="4" placeholder="/old-page/,/new-page/,301"></textarea></p>';
		submit_button( __( 'Import CSV', 'ariseo' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ariseo-inline-form">';
		wp_nonce_field( 'ariseo_redirect_csv_export' );
		echo '<input type="hidden" name="action" value="ariseo_redirect_csv_export" />';
		submit_button( __( 'Download all as CSV', 'ariseo' ), 'secondary', 'submit', false );
		echo '</form></section>';
	}

	/**
	 * Redirect settings.
	 */
	private static function render_settings() {
		echo '<section class="ariseo-card"><h2>' . esc_html__( 'Settings', 'ariseo' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( AriSEO_Admin::SLUG );
		self::toggle( 'redirects_enabled', __( 'Run redirects', 'ariseo' ), __( 'Switch off to pause every redirect without deleting them.', 'ariseo' ) );
		self::toggle( 'auto_redirect', __( 'Add a redirect when a page’s address changes', 'ariseo' ), __( 'When you change the slug or parent of a published post, page or category, the old address sends visitors to the new one. Sub-pages are covered too.', 'ariseo' ) );
		self::toggle( 'log_404', __( 'Keep a 404 log', 'ariseo' ), __( 'Counts which missing addresses visitors ask for, so you can redirect them. Only the address, a count, dates and the referring site are kept: no IP address, no browser details. Requests from vulnerability scanners are ignored.', 'ariseo' ) );
		$days = (int) AriSEO_Options::get( 'log_404_days' );
		echo '<div class="ariseo-field"><label for="ariseo-log_404_days">' . esc_html__( 'Keep 404 entries for (days)', 'ariseo' ) . '</label>';
		echo '<input type="number" min="1" max="365" id="ariseo-log_404_days" name="' . esc_attr( AriSEO_Options::OPTION . '[log_404_days]' ) . '" value="' . esc_attr( (string) $days ) . '" class="small-text" /></div>';
		submit_button( __( 'Save changes', 'ariseo' ), 'primary', 'submit', false );
		echo '</form></section>';
	}

	/**
	 * 404 log.
	 */
	private static function render_404() {
		echo '<section class="ariseo-card"><h2>' . esc_html__( '404 log', 'ariseo' ) . '</h2>';
		if ( ! AriSEO_Options::get( 'log_404' ) ) {
			echo '<p>' . esc_html__( 'The 404 log is switched off.', 'ariseo' ) . ' <a href="' . esc_url( self::url() . '#ariseo-log_404' ) . '">' . esc_html__( 'Switch it on in the redirect settings', 'ariseo' ) . '</a></p>';
		}
		$data = AriSEO_Redirects::top_404( 200 );
		if ( '' !== $data['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The 404 log could not be read.', 'ariseo' ) . '</p></div></section>';
			return;
		}
		if ( ! $data['rows'] ) {
			echo '<p>' . esc_html__( 'No missing pages logged.', 'ariseo' ) . '</p></section>';
			return;
		}
		/* translators: %s: number of entries */
		echo '<p class="ariseo-intro">' . esc_html( sprintf( __( 'Most requested missing addresses first. %s entries in total.', 'ariseo' ), number_format_i18n( $data['total'] ) ) ) . '</p>';
		echo '<table class="widefat striped ariseo-table"><thead><tr><th scope="col">' . esc_html__( 'Address', 'ariseo' ) . '</th><th scope="col">' . esc_html__( 'Hits', 'ariseo' ) . '</th><th scope="col">' . esc_html__( 'Last seen', 'ariseo' ) . '</th><th scope="col">' . esc_html__( 'Linked from', 'ariseo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'ariseo' ) . '</span></th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$clear = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'ariseo_redirect_clear_404',
						'id'     => (int) $row['id'],
					),
					admin_url( 'admin-post.php' )
				),
				'ariseo_redirect_clear_404'
			);
			echo '<tr><td data-label="' . esc_attr__( 'Address', 'ariseo' ) . '"><code>' . esc_html( (string) $row['path'] ) . '</code></td><td data-label="' . esc_attr__( 'Hits', 'ariseo' ) . '">' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Last seen', 'ariseo' ) . '">' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $row['last_seen'] . ' UTC' ) ) ) . '</td><td data-label="' . esc_attr__( 'Linked from', 'ariseo' ) . '">' . esc_html( '' !== (string) $row['referrer'] ? (string) $row['referrer'] : '—' ) . '</td>';
			echo '<td class="ariseo-actions"><a class="button button-small" href="' . esc_url( self::url( array( 'from' => (string) $row['path'] ) ) . '#ariseo-add' ) . '">' . esc_html__( 'Redirect this', 'ariseo' ) . '</a> <a href="' . esc_url( $clear ) . '">' . esc_html__( 'Remove', 'ariseo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		$clear_all = wp_nonce_url( add_query_arg( array( 'action' => 'ariseo_redirect_clear_404' ), admin_url( 'admin-post.php' ) ), 'ariseo_redirect_clear_404' );
		echo '<p><a class="button ariseo-danger" href="' . esc_url( $clear_all ) . '">' . esc_html__( 'Clear the whole log', 'ariseo' ) . '</a></p></section>';
	}
}
