<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports every name as CSV or JSON - the mirror image of the bulk
 * importer, using the exact same column set (name, gender, origin,
 * meaning, pronunciation, spellings, popularity_rank, description) so
 * a file exported from one site can be re-imported into another
 * without any remapping.
 *
 * Streams the response in batches via WP_Query rather than loading
 * every post into memory at once, so this stays safe at 500,000+ rows
 * instead of exhausting PHP's memory limit.
 */
class WPNED_Export {

	private static $instance = null;

	const ACTION      = 'wpned_export_names';
	const NONCE_ACTION = 'wpned_export_nonce';
	const BATCH_SIZE   = 500;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_export' ) );
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Export Names', 'estasoft-name-catalog' ),
			__( 'Export', 'estasoft-name-catalog' ),
			'manage_options',
			'wpned-export-names',
			array( $this, 'render_admin_page' )
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$total = wp_count_posts( 'wpned_name' )->publish ?? 0;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export Names', 'estasoft-name-catalog' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %d: number of published names */
					esc_html__( 'Export all %d published names, with their gender, origin, meaning, pronunciation, spellings, and popularity rank - the same column layout the importer expects, so this file can be re-imported elsewhere.', 'estasoft-name-catalog' ),
					(int) $total
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<p>
					<label>
						<input type="radio" name="wpned_export_format" value="csv" checked="checked" />
						<?php esc_html_e( 'CSV', 'estasoft-name-catalog' ); ?>
					</label>
					&nbsp;&nbsp;
					<label>
						<input type="radio" name="wpned_export_format" value="json" />
						<?php esc_html_e( 'JSON', 'estasoft-name-catalog' ); ?>
					</label>
				</p>
				<p>
					<?php submit_button( __( 'Download Export', 'estasoft-name-catalog' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Streams the export file as the HTTP response and exits - the
	 * standard WordPress pattern for a triggered file download.
	 */
	public function handle_export() {
		check_admin_referer( self::NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		$format = isset( $_POST['wpned_export_format'] ) ? sanitize_key( wp_unslash( $_POST['wpned_export_format'] ) ) : 'csv';
		if ( ! in_array( $format, array( 'csv', 'json' ), true ) ) {
			$format = 'csv';
		}

		nocache_headers();

		if ( 'json' === $format ) {
			$this->stream_json();
		} else {
			$this->stream_csv();
		}

		exit;
	}

	/**
	 * Spreadsheet programs run any cell that begins with = + - @ (or a tab or carriage return) as a formula,
	 * so a name or meaning like =HYPERLINK("http://...") would execute when an admin opens the exported CSV
	 * in Excel or Sheets ("CSV injection"). A leading apostrophe is the standard way to force text; the
	 * importer strips it again, so an export re-imports to exactly what was exported. Plain numbers (a rank
	 * of -5, say) are left alone since they can't be formulas.
	 *
	 * @param mixed $cell
	 * @return string
	 */
	public static function neutralize_formula( $cell ) {
		$cell = (string) $cell;
		if ( '' !== $cell && preg_match( '/^[=+\-@\t\r]/', $cell ) && ! is_numeric( $cell ) ) {
			return "'" . $cell;
		}
		return $cell;
	}

	private function stream_csv() {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="names-export-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the php://output stream is the download itself, not a file on disk.
		fputcsv( $out, self::get_columns() );

		$this->each_batch(
			function ( $post_id ) use ( $out ) {
				fputcsv( $out, array_map( array( __CLASS__, 'neutralize_formula' ), self::build_row( $post_id ) ) );
			}
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
	}

	private function stream_json() {
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="names-export-' . gmdate( 'Y-m-d' ) . '.json"' );

		echo '[';
		$first = true;

		$this->each_batch(
			function ( $post_id ) use ( &$first ) {
				$row = array_combine( self::get_columns(), self::build_row( $post_id ) );
				// Default JSON escaping (no UNESCAPED_* options) plus the HEX flags, so even if this
				// file were ever opened as HTML, no markup character appears raw in it.
				echo ( $first ? '' : ',' ) . wp_json_encode( $row, JSON_HEX_TAG | JSON_HEX_AMP );
				$first = false;
			}
		);

		echo ']';
	}

	/**
	 * Runs $callback for every published name, in batches, flushing
	 * output after each batch so a very large export streams steadily
	 * instead of building the whole response in memory.
	 *
	 * @param callable $callback Receives one post ID at a time.
	 */
	private function each_batch( $callback ) {
		$paged = 1;

		do {
			$query = new WP_Query(
				array(
					'post_type'              => 'wpned_name',
					'post_status'            => 'publish',
					'posts_per_page'         => self::BATCH_SIZE,
					'paged'                  => $paged,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => true,
				)
			);

			foreach ( $query->posts as $post_id ) {
				call_user_func( $callback, $post_id );
			}

			if ( function_exists( 'wp_ob_end_flush_all' ) ) {
				wp_ob_end_flush_all();
			}
			flush();

			$has_more = count( $query->posts ) === self::BATCH_SIZE;
			$paged++;

			// Keep this batch's post/term object caches from accumulating
			// across a very large export.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( $has_more );
	}

	/**
	 * @return array The export/import column names, in a fixed order.
	 */
	public static function get_columns() {
		return array( 'name', 'gender', 'origin', 'meaning', 'pronunciation', 'spellings', 'root', 'popularity_rank', 'description' );
	}

	/**
	 * Builds one row (in get_columns() order) for a single post. Kept
	 * as its own method so it can be unit-tested directly against a
	 * stubbed post, independent of any real WP_Query/database access.
	 *
	 * @param int $post_id
	 * @return array
	 */
	public static function build_row( $post_id ) {
		$genders = get_the_terms( $post_id, 'wpned_gender' );
		$origins = get_the_terms( $post_id, 'wpned_origin' );
		$roots   = get_the_terms( $post_id, 'wpned_root' );

		$gender_names = array();
		if ( $genders && ! is_wp_error( $genders ) ) {
			foreach ( $genders as $term ) {
				$gender_names[] = $term->name;
			}
		}
		$origin_names = array();
		if ( $origins && ! is_wp_error( $origins ) ) {
			foreach ( $origins as $term ) {
				$origin_names[] = $term->name;
			}
		}

		$root_names = array();
		if ( $roots && ! is_wp_error( $roots ) ) {
			foreach ( $roots as $term ) {
				$root_names[] = $term->name;
			}
		}

		$post = get_post( $post_id );

		return array(
			get_the_title( $post_id ),
			implode( ', ', $gender_names ),
			implode( ', ', $origin_names ),
			get_post_meta( $post_id, '_wpned_meaning', true ),
			get_post_meta( $post_id, '_wpned_pronunciation', true ),
			get_post_meta( $post_id, '_wpned_spellings', true ),
			implode( ', ', $root_names ),
			get_post_meta( $post_id, '_wpned_popularity_rank', true ),
			$post ? $post->post_content : '',
		);
	}
}
