<?php
/**
 * Export and import of FAQ sets as a JSON file.
 *
 * Post IDs differ between sites, so an imported set is matched to an existing one by title,
 * then by slug, and the target can be changed on the preview screen. An updated set keeps
 * its ID, so the shortcodes already placed on the site keep working.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OliForge_FAQ_Transfer {

	const PAGE           = 'oliforge-faq-transfer';
	const CAPABILITY     = 'edit_others_posts';
	const FORMAT         = 'oliforge-faq';
	const FORMAT_VERSION = 1;
	const MAX_BYTES      = 1048576;
	const MAX_SETS       = 200;
	const MAX_ITEMS      = 1000;
	const MAX_TITLE      = 200;
	const MAX_QUESTION   = 500;
	const MAX_ANSWER     = 20000;
	const STATUSES       = array( 'publish', 'future', 'draft', 'pending', 'private' );

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'manage_posts_extra_tablenav', array( $this, 'list_button' ) );
		add_action( 'admin_post_oliforge_faq_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_oliforge_faq_import_preview', array( $this, 'handle_preview' ) );
		add_action( 'admin_post_oliforge_faq_import_apply', array( $this, 'handle_apply' ) );
	}

	public function menu() {
		add_submenu_page(
			'edit.php?post_type=' . OliForge_FAQ_Plugin::POST_TYPE,
			__( 'Export / Import', 'oliforge-faq' ),
			__( 'Export / Import', 'oliforge-faq' ),
			self::CAPABILITY,
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/** A visible way to the page from the FAQ list, next to its filters. */
	public function list_button( $which ) {
		$screen = get_current_screen();
		if ( 'top' !== $which || ! $screen || OliForge_FAQ_Plugin::POST_TYPE !== $screen->post_type || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		echo '<div class="alignleft actions"><a class="button oliforge-faq-secondary" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Export / Import', 'oliforge-faq' ) . '</a></div>';
	}

	private static function page_url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => OliForge_FAQ_Plugin::POST_TYPE,
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	private static function export_url( $ids ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'oliforge_faq_export',
					'ids'    => implode( ',', array_map( 'intval', $ids ) ),
				),
				admin_url( 'admin-post.php' )
			),
			'oliforge_faq_export'
		);
	}

	public function row_actions( $actions, $post ) {
		if ( OliForge_FAQ_Plugin::POST_TYPE === $post->post_type && 'trash' !== $post->post_status && current_user_can( self::CAPABILITY ) ) {
			$actions['oliforge_faq_export'] = '<a href="' . esc_url( self::export_url( array( $post->ID ) ) ) . '">' . esc_html__( 'Export', 'oliforge-faq' ) . '</a>';
		}
		return $actions;
	}

	/** All FAQ sets that are not in the trash, sorted by title. */
	private static function all_sets() {
		return get_posts(
			array(
				'post_type'      => OliForge_FAQ_Plugin::POST_TYPE,
				'post_status'    => self::STATUSES,
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
	}

	private static function check_access() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to export or import FAQs.', 'oliforge-faq' ), '', array( 'response' => 403 ) );
		}
	}

	private static function fail( $message ) {
		set_transient( 'oliforge_faq_notice_' . get_current_user_id(), array( 'type' => 'error', 'lines' => array( $message ) ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/* ---------- Export ---------- */

	public function handle_export() {
		self::check_access();
		check_admin_referer( 'oliforge_faq_export' );

		$ids = array();
		if ( isset( $_REQUEST['ids'] ) ) {
			// A comma separated list from a link, or an array of checkboxes from the form.
			$raw = is_array( $_REQUEST['ids'] ) ? array_map( 'absint', wp_unslash( $_REQUEST['ids'] ) ) : explode( ',', sanitize_text_field( wp_unslash( $_REQUEST['ids'] ) ) );
			$ids = array_filter( array_map( 'absint', $raw ) );
		}

		$sets = array();
		foreach ( self::all_sets() as $post ) {
			if ( ! in_array( $post->ID, $ids, true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$sets[] = array(
				'title'  => $post->post_title,
				'slug'   => $post->post_name,
				'status' => $post->post_status,
				'items'  => OliForge_FAQ_Plugin::get_items( $post->ID ),
			);
		}
		if ( ! $sets ) {
			self::fail( __( 'Select at least one FAQ to export.', 'oliforge-faq' ) );
		}

		// Date and time in the site's time zone, so that every export gets its own file name.
		$name = 'oliforge-faq-' . ( 1 === count( $sets ) && $sets[0]['slug'] ? sanitize_file_name( $sets[0]['slug'] ) . '-' : '' ) . wp_date( 'Y-m-d_H-i-s' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode(
			array(
				'format'  => self::FORMAT,
				'version' => self::FORMAT_VERSION,
				'plugin'  => OLIFORGE_FAQ_VERSION,
				'sets'    => $sets,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/* ---------- Import: reading the file ---------- */

	/**
	 * Reads and validates an export file. Anything that does not match the expected structure
	 * is left out and reported in $notes; a file that is not an OliForge FAQ export at all is rejected.
	 *
	 * @param string   $json  File contents.
	 * @param string[] $notes Receives one line for every set or question that was left out.
	 * @return array|WP_Error Sanitized sets.
	 */
	public static function parse( $json, &$notes = array() ) {
		$notes = array();
		$json  = (string) $json;
		// Some editors add a UTF-8 byte order mark.
		$json = preg_replace( '/^\xEF\xBB\xBF/', '', $json );
		if ( '' === trim( $json ) ) {
			return new WP_Error( 'oliforge_faq_empty_file', __( 'The file is empty.', 'oliforge-faq' ) );
		}
		if ( ! preg_match( '//u', $json ) ) {
			return new WP_Error( 'oliforge_faq_encoding', __( 'The file is not valid UTF-8 text. Export it again and do not open it in a program that changes the encoding.', 'oliforge-faq' ) );
		}
		$data = json_decode( $json, true, 16 );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			/* translators: %s: technical JSON error message. */
			return new WP_Error( 'oliforge_faq_json', sprintf( __( 'The file is not valid JSON (%s). It may be damaged or edited by hand.', 'oliforge-faq' ), json_last_error_msg() ) );
		}
		// The tag "format" identifies the file as made by this plugin; "version" is the structure of the file.
		if ( ! is_array( $data ) || ! isset( $data['format'], $data['version'], $data['sets'] ) || self::FORMAT !== $data['format'] || ! is_array( $data['sets'] ) ) {
			return new WP_Error( 'oliforge_faq_format', __( 'This is not an OliForge FAQ export file.', 'oliforge-faq' ) );
		}
		if ( ! is_int( $data['version'] ) || self::FORMAT_VERSION !== $data['version'] ) {
			return new WP_Error( 'oliforge_faq_version', __( 'This file was made by a different version of the plugin. Update OliForge FAQ on both sites.', 'oliforge-faq' ) );
		}
		if ( count( $data['sets'] ) > self::MAX_SETS ) {
			/* translators: %d: maximum number of FAQs in one file. */
			return new WP_Error( 'oliforge_faq_too_many', sprintf( __( 'The file has more than %d FAQs. Export fewer FAQs at a time.', 'oliforge-faq' ), self::MAX_SETS ) );
		}

		$sets = array();
		foreach ( array_values( $data['sets'] ) as $n => $set ) {
			$label = '#' . ( $n + 1 );
			if ( ! is_array( $set ) || ! isset( $set['title'], $set['items'] ) || ! is_string( $set['title'] ) || ! is_array( $set['items'] ) ) {
				/* translators: %s: position of the FAQ in the file. */
				$notes[] = sprintf( __( 'FAQ %s was skipped: it has no title or no list of questions.', 'oliforge-faq' ), $label );
				continue;
			}
			$title = sanitize_text_field( $set['title'] );
			if ( '' === $title || self::strlen( $title ) > self::MAX_TITLE ) {
				/* translators: %s: position of the FAQ in the file. */
				$notes[] = sprintf( __( 'FAQ %s was skipped: the title is empty or longer than 200 characters.', 'oliforge-faq' ), $label );
				continue;
			}
			if ( count( $set['items'] ) > self::MAX_ITEMS ) {
				/* translators: 1: FAQ title, 2: maximum number of questions. */
				$notes[] = sprintf( __( '"%1$s" was skipped: it has more than %2$d questions.', 'oliforge-faq' ), $title, self::MAX_ITEMS );
				continue;
			}
			$items   = array();
			$dropped = 0;
			foreach ( $set['items'] as $item ) {
				if ( ! is_array( $item ) || ! isset( $item['q'] ) || ! is_string( $item['q'] ) || ( isset( $item['a'] ) && ! is_string( $item['a'] ) ) ) {
					++$dropped;
					continue;
				}
				$q = sanitize_text_field( $item['q'] );
				$a = isset( $item['a'] ) ? $item['a'] : '';
				if ( '' === $q || self::strlen( $q ) > self::MAX_QUESTION || self::strlen( $a ) > self::MAX_ANSWER ) {
					++$dropped;
					continue;
				}
				$items[] = array(
					'q' => $q,
					'a' => wp_kses_post( $a ),
				);
			}
			if ( $dropped ) {
				/* translators: 1: FAQ title, 2: number of questions. */
				$notes[] = sprintf( _n( '"%1$s": %2$d question was left out (empty, too long or in the wrong format).', '"%1$s": %2$d questions were left out (empty, too long or in the wrong format).', $dropped, 'oliforge-faq' ), $title, $dropped );
			}
			// A set without questions would empty the target set, so it is not imported.
			if ( ! $items ) {
				/* translators: %s: FAQ title. */
				$notes[] = sprintf( __( '"%s" was skipped: it has no valid questions.', 'oliforge-faq' ), $title );
				continue;
			}
			$status = isset( $set['status'] ) && in_array( $set['status'], array( 'publish', 'draft', 'pending', 'private' ), true ) ? $set['status'] : 'draft';
			$sets[] = array(
				'title'  => $title,
				'slug'   => isset( $set['slug'] ) && is_string( $set['slug'] ) ? sanitize_title( $set['slug'] ) : '',
				'status' => $status,
				'items'  => $items,
			);
		}
		if ( ! $sets ) {
			return new WP_Error( 'oliforge_faq_empty', __( 'The file contains no FAQ with a title and questions.', 'oliforge-faq' ) );
		}
		return $sets;
	}

	private static function strlen( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	private static function normalize_title( $title ) {
		$title = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
	}

	/**
	 * Suggests an existing set for every imported one: same title first, then same slug.
	 * Each existing set is suggested once.
	 *
	 * @return int[] Post ID (0 = none) per imported set.
	 */
	private static function match_sets( $sets, $posts ) {
		$matches = array_fill( 0, count( $sets ), 0 );
		$taken   = array();
		foreach ( array( 'title', 'slug' ) as $by ) {
			foreach ( $sets as $i => $set ) {
				if ( $matches[ $i ] ) {
					continue;
				}
				foreach ( $posts as $post ) {
					if ( isset( $taken[ $post->ID ] ) ) {
						continue;
					}
					$same = 'title' === $by
						? self::normalize_title( $post->post_title ) === self::normalize_title( $set['title'] )
						: '' !== $set['slug'] && $post->post_name === $set['slug'];
					if ( $same ) {
						$matches[ $i ]      = $post->ID;
						$taken[ $post->ID ] = true;
						break;
					}
				}
			}
		}
		return $matches;
	}

	/** Same cleaning on both sides, so that only real differences are reported. */
	private static function comparable( $items ) {
		return array_map(
			static function ( $item ) {
				return array(
					'q' => sanitize_text_field( $item['q'] ),
					'a' => str_replace( "\r\n", "\n", wp_kses_post( isset( $item['a'] ) ? (string) $item['a'] : '' ) ),
				);
			},
			$items
		);
	}

	/** What replacing $current with $incoming would do, by question text. */
	private static function compare( $current, $incoming ) {
		$current  = self::comparable( $current );
		$incoming = self::comparable( $incoming );
		$old      = array_column( $current, 'a', 'q' );
		$new      = array_column( $incoming, 'a', 'q' );
		$changed  = array();
		foreach ( $new as $q => $a ) {
			if ( array_key_exists( $q, $old ) && $old[ $q ] !== $a ) {
				$changed[] = (string) $q;
			}
		}
		return array(
			'identical' => $current === $incoming,
			'added'     => array_map( 'strval', array_keys( array_diff_key( $new, $old ) ) ),
			'changed'   => $changed,
			'removed'   => array_map( 'strval', array_keys( array_diff_key( $old, $new ) ) ),
		);
	}

	public function handle_preview() {
		self::check_access();
		check_admin_referer( 'oliforge_faq_import_preview' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the upload error, size and temporary path are used, each checked below.
		$file = isset( $_FILES['oliforge_faq_file'] ) ? $_FILES['oliforge_faq_file'] : array();
		if ( empty( $file['tmp_name'] ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::fail( __( 'Choose an export file to upload.', 'oliforge-faq' ) );
		}
		if ( $file['size'] > self::MAX_BYTES ) {
			self::fail( __( 'The file is larger than 1 MB.', 'oliforge-faq' ) );
		}

		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			self::fail( __( 'Choose the .json file that was made by FAQ > Export.', 'oliforge-faq' ) );
		}

		$notes = array();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded temporary file.
		$sets = self::parse( (string) file_get_contents( $file['tmp_name'] ), $notes );
		if ( is_wp_error( $sets ) ) {
			self::fail( $sets->get_error_message() );
		}

		$token = wp_generate_password( 20, false );
		set_transient(
			'oliforge_faq_import_' . get_current_user_id(),
			array(
				'token' => $token,
				'sets'  => $sets,
				'notes' => $notes,
			),
			HOUR_IN_SECONDS
		);
		wp_safe_redirect( self::page_url( array( 'preview' => $token ) ) );
		exit;
	}

	/* ---------- Import: writing ---------- */

	public function handle_apply() {
		self::check_access();
		check_admin_referer( 'oliforge_faq_import_apply' );

		$key     = 'oliforge_faq_import_' . get_current_user_id();
		$pending = get_transient( $key );
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( ! is_array( $pending ) || $pending['token'] !== $token ) {
			self::fail( __( 'This import has expired or was already applied. Upload the file again.', 'oliforge-faq' ) );
		}
		delete_transient( $key );

		$targets = isset( $_POST['target'] ) && is_array( $_POST['target'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['target'] ) ) : array();
		$result  = self::apply( $pending['sets'], $targets );

		set_transient( 'oliforge_faq_notice_' . get_current_user_id(), $result, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * @param array    $sets    Sanitized sets from parse().
	 * @param string[] $targets Per set: "skip", "new" or a post ID.
	 * @return array Notice data.
	 */
	public static function apply( $sets, $targets ) {
		$lines   = array();
		$errors  = 0;
		$written = array();

		foreach ( $sets as $i => $set ) {
			$target = isset( $targets[ $i ] ) ? (string) $targets[ $i ] : 'skip';
			if ( 'skip' === $target ) {
				continue;
			}

			if ( 'new' === $target ) {
				$status = $set['status'];
				if ( ! current_user_can( 'publish_posts' ) ) {
					$status = 'draft';
				}
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'   => OliForge_FAQ_Plugin::POST_TYPE,
							'post_title'  => $set['title'],
							'post_name'   => $set['slug'],
							'post_status' => $status,
						)
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					++$errors;
					/* translators: 1: FAQ title, 2: error message. */
					$lines[] = sprintf( __( '"%1$s" was not created: %2$s', 'oliforge-faq' ), $set['title'], $id->get_error_message() );
					continue;
				}
				update_post_meta( $id, OliForge_FAQ_Plugin::META_KEY, wp_slash( $set['items'] ) );
				$written[ $id ] = true;
				/* translators: 1: FAQ title, 2: number of questions, 3: shortcode. */
				$lines[] = sprintf( __( 'Created "%1$s" (questions: %2$d). Shortcode: %3$s', 'oliforge-faq' ), $set['title'], count( $set['items'] ), '[oliforge_faq id="' . $id . '"]' );
				continue;
			}

			$id   = absint( $target );
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || OliForge_FAQ_Plugin::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::STATUSES, true ) || ! current_user_can( 'edit_post', $id ) ) {
				++$errors;
				/* translators: %s: FAQ title. */
				$lines[] = sprintf( __( '"%s" was skipped: the selected FAQ cannot be updated.', 'oliforge-faq' ), $set['title'] );
				continue;
			}
			if ( isset( $written[ $id ] ) ) {
				++$errors;
				/* translators: %s: FAQ title. */
				$lines[] = sprintf( __( '"%s" was skipped: another set from the file already updated the selected FAQ.', 'oliforge-faq' ), $set['title'] );
				continue;
			}
			update_post_meta( $id, OliForge_FAQ_Plugin::META_KEY, wp_slash( $set['items'] ) );
			// Updates the modified date and lets cache plugins react to the change.
			wp_update_post( array( 'ID' => $id ) );
			$written[ $id ] = true;
			/* translators: 1: FAQ title, 2: post ID, 3: number of questions. */
			$lines[] = sprintf( __( 'Updated "%1$s" (ID %2$d, questions: %3$d).', 'oliforge-faq' ), $post->post_title, $id, count( $set['items'] ) );
		}

		if ( ! $lines ) {
			$lines[] = __( 'Nothing was imported: every set was skipped.', 'oliforge-faq' );
		}
		return array(
			'type'  => $errors ? 'warning' : 'success',
			'lines' => $lines,
		);
	}

	/* ---------- Admin page ---------- */

	public function render_page() {
		self::check_access();

		$notice_key = 'oliforge_faq_notice_' . get_current_user_id();
		$notice     = get_transient( $notice_key );
		$pending    = get_transient( 'oliforge_faq_import_' . get_current_user_id() );
		// Read-only: the token only selects which pending upload to show.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; nothing is written, and the import itself is protected by a nonce and the token.
		$token = isset( $_GET['preview'] ) ? sanitize_text_field( wp_unslash( $_GET['preview'] ) ) : '';

		echo '<div class="wrap oliforge-faq-transfer"><hr class="wp-header-end">';
		if ( is_array( $notice ) ) {
			delete_transient( $notice_key );
			echo '<div class="notice notice-' . esc_attr( $notice['type'] ) . '">';
			foreach ( $notice['lines'] as $line ) {
				echo '<p>' . esc_html( $line ) . '</p>';
			}
			echo '</div>';
		}

		if ( '' !== $token && is_array( $pending ) && $pending['token'] === $token ) {
			$this->render_preview( $pending );
		} else {
			$this->render_forms();
		}
		echo '</div>';
	}

	private function render_forms() {
		$posts = self::all_sets();
		?>
		<div class="oliforge-card">
			<h2><?php esc_html_e( 'Export', 'oliforge-faq' ); ?></h2>
			<?php if ( ! $posts ) : ?>
				<p><?php esc_html_e( 'There are no FAQs yet.', 'oliforge-faq' ); ?></p>
			<?php else : ?>
				<p class="oliforge-lede"><?php esc_html_e( 'Download the selected FAQs as one file, then upload it on another site.', 'oliforge-faq' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="oliforge_faq_export">
					<?php wp_nonce_field( 'oliforge_faq_export' ); ?>
					<table class="widefat oliforge-faq-table oliforge-faq-export">
						<thead>
							<tr>
								<td class="manage-column check-column"><input type="checkbox" checked aria-label="<?php esc_attr_e( 'Select all', 'oliforge-faq' ); ?>"></td>
								<th><?php esc_html_e( 'FAQ', 'oliforge-faq' ); ?></th>
								<th class="oliforge-faq-num"><?php esc_html_e( 'Questions', 'oliforge-faq' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $posts as $post ) : ?>
								<tr>
									<th class="check-column"><input type="checkbox" name="ids[]" id="oliforge-faq-<?php echo (int) $post->ID; ?>" value="<?php echo (int) $post->ID; ?>" checked></th>
									<td><label for="oliforge-faq-<?php echo (int) $post->ID; ?>"><?php echo esc_html( $post->post_title ); ?></label>
										<?php if ( 'publish' !== $post->post_status ) : ?>
											<span class="description">— <?php echo esc_html( get_post_status_object( $post->post_status )->label ); ?></span>
										<?php endif; ?>
									</td>
									<td class="oliforge-faq-num"><?php echo (int) count( OliForge_FAQ_Plugin::get_items( $post->ID ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Download export file', 'oliforge-faq' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>

		<div class="oliforge-card">
			<h2><?php esc_html_e( 'Import', 'oliforge-faq' ); ?></h2>
			<p class="oliforge-lede"><?php esc_html_e( 'Upload an export file. Nothing is changed until you check the preview and confirm.', 'oliforge-faq' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="oliforge_faq_import_preview">
				<?php wp_nonce_field( 'oliforge_faq_import_preview' ); ?>
				<p><input type="file" name="oliforge_faq_file" accept=".json,application/json" required></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Upload and preview', 'oliforge-faq' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	private function render_preview( $pending ) {
		$posts   = self::all_sets();
		$matches = self::match_sets( $pending['sets'], $posts );
		$matched = array_filter( $matches );
		?>
		<div class="oliforge-card">
			<h2><?php esc_html_e( 'Import preview', 'oliforge-faq' ); ?></h2>
			<p class="oliforge-lede"><?php esc_html_e( 'Updating replaces all questions of the selected FAQ. Its ID, title, status and shortcode stay the same.', 'oliforge-faq' ); ?></p>
			<?php if ( ! empty( $pending['notes'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p><strong><?php esc_html_e( 'Some of the file was not read and will not be imported:', 'oliforge-faq' ); ?></strong></p>
					<ul>
						<?php foreach ( array_slice( $pending['notes'], 0, 20 ) as $note ) : ?>
							<li><?php echo esc_html( $note ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<?php if ( $matched ) : ?>
				<p><a href="<?php echo esc_url( self::export_url( $matched ) ); ?>"><?php esc_html_e( 'Download a copy of the current versions first', 'oliforge-faq' ); ?></a></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="oliforge_faq_import_apply">
				<input type="hidden" name="token" value="<?php echo esc_attr( $pending['token'] ); ?>">
				<?php wp_nonce_field( 'oliforge_faq_import_apply' ); ?>
				<table class="widefat oliforge-faq-table oliforge-faq-preview">
					<thead>
						<tr>
							<th><?php esc_html_e( 'FAQ in the file', 'oliforge-faq' ); ?></th>
							<th><?php esc_html_e( 'Compared with the suggested FAQ', 'oliforge-faq' ); ?></th>
							<th><?php esc_html_e( 'What to do', 'oliforge-faq' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $pending['sets'] as $i => $set ) : ?>
							<?php
							$match = $matches[ $i ];
							$diff  = $match ? self::compare( OliForge_FAQ_Plugin::get_items( $match ), $set['items'] ) : null;
							if ( ! $match ) {
								$selected = 'new';
							} else {
								$selected = $diff['identical'] ? 'skip' : (string) $match;
							}
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $set['title'] ); ?></strong><br>
									<span class="description">
										<?php
										/* translators: %d: number of questions. */
										echo esc_html( sprintf( __( 'Questions: %d', 'oliforge-faq' ), count( $set['items'] ) ) );
										?>
									</span>
								</td>
								<td><?php $this->render_diff( $diff ); ?></td>
								<td>
									<select name="target[<?php echo (int) $i; ?>]" aria-label="<?php echo esc_attr( $set['title'] ); ?>">
										<option value="skip" <?php selected( $selected, 'skip' ); ?>><?php esc_html_e( 'Skip', 'oliforge-faq' ); ?></option>
										<option value="new" <?php selected( $selected, 'new' ); ?>><?php esc_html_e( 'Create a new FAQ', 'oliforge-faq' ); ?></option>
										<?php foreach ( $posts as $post ) : ?>
											<option value="<?php echo (int) $post->ID; ?>" <?php selected( $selected, (string) $post->ID ); ?>>
												<?php
												/* translators: 1: FAQ title, 2: post ID. */
												echo esc_html( sprintf( __( 'Update: %1$s (ID %2$d)', 'oliforge-faq' ), $post->post_title, $post->ID ) );
												?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'oliforge-faq' ); ?></button>
					<a class="button oliforge-faq-secondary" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Cancel', 'oliforge-faq' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	private function render_diff( $diff ) {
		if ( null === $diff ) {
			esc_html_e( 'No FAQ with this title or slug.', 'oliforge-faq' );
			return;
		}
		if ( $diff['identical'] ) {
			esc_html_e( 'No changes.', 'oliforge-faq' );
			return;
		}
		$groups = array(
			'added'   => __( 'Added', 'oliforge-faq' ),
			'changed' => __( 'Answer changed', 'oliforge-faq' ),
			'removed' => __( 'Removed', 'oliforge-faq' ),
		);
		$any    = false;
		foreach ( $groups as $key => $label ) {
			if ( ! $diff[ $key ] ) {
				continue;
			}
			$any = true;
			echo '<details class="oliforge-faq-diff oliforge-faq-diff--' . esc_attr( $key ) . '"><summary>' . esc_html( $label . ': ' . count( $diff[ $key ] ) ) . '</summary><ul>';
			foreach ( $diff[ $key ] as $question ) {
				echo '<li>' . esc_html( $question ) . '</li>';
			}
			echo '</ul></details>';
		}
		if ( ! $any ) {
			esc_html_e( 'Same questions and answers in a different order.', 'oliforge-faq' );
		}
	}
}
