<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A read-only health screen. Its main value is surfacing things that
 * are otherwise invisible - most usefully, cases where a setting SAYS
 * a performance feature is on but the underlying reality disagrees
 * (e.g. the FULLTEXT search index option is enabled, but someone
 * dropped the index directly in phpMyAdmin, so search is silently
 * back to the slow path).
 *
 * The judgment calls ("is this okay, worth a warning, or just
 * informational?") live in small pure methods separate from the code
 * that gathers WordPress/database facts, so they can be tested
 * without a real WordPress install.
 */
class WPNED_Diagnostics {

	private static $instance = null;

	const STATUS_OK   = 'ok';
	const STATUS_WARN = 'warn';
	const STATUS_INFO = 'info';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Estasoft Name Catalog Tools', 'estasoft-name-catalog' ),
			__( 'Tools', 'estasoft-name-catalog' ),
			'manage_options',
			'wpned-diagnostics',
			array( $this, 'render_admin_page' )
		);
	}

	/* ================================================================
	 * Pure judgment logic (no WordPress calls - unit-testable)
	 * ============================================================== */

	/**
	 * @param bool $option_enabled Whether our own option says the index is on.
	 * @param bool $index_exists   Whether the index is actually present in the database.
	 * @return array{status:string,message:string}
	 */
	public static function evaluate_fulltext_status( $option_enabled, $index_exists ) {
		if ( $option_enabled && $index_exists ) {
			return array( 'status' => self::STATUS_OK, 'message' => 'Enabled and verified present in the database.' );
		}
		if ( $option_enabled && ! $index_exists ) {
			return array(
				'status'  => self::STATUS_WARN,
				'message' => 'The setting says this is enabled, but the index is NOT actually in the database (it may have been dropped manually). Search is currently using the slower fallback. Disable and re-enable it in Settings to rebuild it.',
			);
		}
		if ( ! $option_enabled && $index_exists ) {
			return array(
				'status'  => self::STATUS_INFO,
				'message' => 'Not enabled in settings, but a FULLTEXT index already exists on the title column (possibly added by something else). It is not being used by this plugin.',
			);
		}
		return array( 'status' => self::STATUS_INFO, 'message' => 'Not enabled. Fine for smaller directories; consider enabling once you have roughly 50,000+ names.' );
	}

	/**
	 * @param bool $using_external_cache
	 * @param int  $total_names
	 * @return array{status:string,message:string}
	 */
	public static function evaluate_object_cache( $using_external_cache, $total_names ) {
		if ( $using_external_cache ) {
			return array( 'status' => self::STATUS_OK, 'message' => 'A persistent object cache is active.' );
		}
		if ( $total_names >= 50000 ) {
			return array(
				'status'  => self::STATUS_WARN,
				'message' => 'No persistent object cache detected. With a directory this size, adding one (e.g. Redis or Memcached, via your host) will noticeably help repeat page loads.',
			);
		}
		return array( 'status' => self::STATUS_INFO, 'message' => 'No persistent object cache detected. Not a concern at this directory size.' );
	}

	/**
	 * @param string $memory_limit e.g. "256M", "-1", "128M".
	 * @return int Bytes, or -1 for unlimited.
	 */
	public static function memory_limit_to_bytes( $memory_limit ) {
		$memory_limit = trim( (string) $memory_limit );
		if ( '-1' === $memory_limit ) {
			return -1;
		}
		$number = (int) $memory_limit;
		$unit   = strtolower( substr( $memory_limit, -1 ) );
		switch ( $unit ) {
			case 'g':
				return $number * 1024 * 1024 * 1024;
			case 'm':
				return $number * 1024 * 1024;
			case 'k':
				return $number * 1024;
		}
		return $number;
	}

	/**
	 * @param int $memory_bytes -1 for unlimited.
	 * @return array{status:string,message:string}
	 */
	public static function evaluate_memory( $memory_bytes ) {
		if ( -1 === $memory_bytes ) {
			return array( 'status' => self::STATUS_OK, 'message' => 'Unlimited.' );
		}
		if ( $memory_bytes < 128 * 1024 * 1024 ) {
			return array( 'status' => self::STATUS_WARN, 'message' => 'Below 128M - large imports or exports may run out of memory. Ask your host to raise it, or use the WP-CLI import.' );
		}
		return array( 'status' => self::STATUS_OK, 'message' => 'Sufficient.' );
	}

	/* ================================================================
	 * Fact gathering
	 * ============================================================== */

	/**
	 * @return array[] Each: array('label'=>string,'value'=>string,'status'=>string,'note'=>string)
	 */
	public static function collect() {
		global $wpdb;

		$counts      = wp_count_posts( 'wpned_name' );
		$total_names = isset( $counts->publish ) ? (int) $counts->publish : 0;

		$rows = array();

		$rows[] = self::row( __( 'Published names', 'estasoft-name-catalog' ), number_format_i18n( $total_names ) );

		foreach ( array(
			'wpned_gender' => __( 'Gender terms', 'estasoft-name-catalog' ),
			'wpned_origin' => __( 'Origin terms', 'estasoft-name-catalog' ),
			'wpned_root'   => __( 'Root terms', 'estasoft-name-catalog' ),
		) as $taxonomy => $label ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$term_count = wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
			$rows[]     = self::row( $label, is_wp_error( $term_count ) ? '?' : number_format_i18n( (int) $term_count ) );
		}

		if ( class_exists( 'WPNED_Fulltext' ) ) {
			$verdict = self::evaluate_fulltext_status( WPNED_Fulltext::is_enabled(), WPNED_Fulltext::index_exists() );
			$rows[]  = self::row( __( 'FULLTEXT search index', 'estasoft-name-catalog' ), WPNED_Fulltext::is_enabled() ? __( 'Enabled', 'estasoft-name-catalog' ) : __( 'Not enabled', 'estasoft-name-catalog' ), $verdict['status'], $verdict['message'] );
		}

		$cache_verdict = self::evaluate_object_cache( wp_using_ext_object_cache(), $total_names );
		$rows[]        = self::row( __( 'Persistent object cache', 'estasoft-name-catalog' ), wp_using_ext_object_cache() ? __( 'Active', 'estasoft-name-catalog' ) : __( 'Not detected', 'estasoft-name-catalog' ), $cache_verdict['status'], $cache_verdict['message'] );

		if ( class_exists( 'WPNED_Settings' ) ) {
			$rows[] = self::row(
				__( 'View tracking', 'estasoft-name-catalog' ),
				WPNED_Settings::get( 'view_tracking_enabled', true ) ? __( 'On', 'estasoft-name-catalog' ) : __( 'Off', 'estasoft-name-catalog' ),
				self::STATUS_INFO
			);
		}

		$rows[] = self::row( __( 'PHP version', 'estasoft-name-catalog' ), PHP_VERSION );
		$rows[] = self::row( __( 'Database version', 'estasoft-name-catalog' ), $wpdb->db_version() );

		$memory_limit = ini_get( 'memory_limit' );
		$memory_verdict = self::evaluate_memory( self::memory_limit_to_bytes( $memory_limit ) );
		$rows[]         = self::row( __( 'PHP memory limit', 'estasoft-name-catalog' ), (string) $memory_limit, $memory_verdict['status'], $memory_verdict['message'] );

		$rows[] = self::row( __( 'PHP max execution time', 'estasoft-name-catalog' ), (string) ini_get( 'max_execution_time' ) . 's' );

		return $rows;
	}

	private static function row( $label, $value, $status = self::STATUS_INFO, $note = '' ) {
		return array(
			'label'  => $label,
			'value'  => $value,
			'status' => $status,
			'note'   => $note,
		);
	}

	/* ================================================================
	 * Rendering
	 * ============================================================== */

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$rows = self::collect();
		?>
		<div class="wrap">
			<?php WPNED_Tools_Nav::render( 'wpned-diagnostics' ); ?>
			<h1><?php esc_html_e( 'Estasoft Name Catalog Diagnostics', 'estasoft-name-catalog' ); ?></h1>
			<p><?php esc_html_e( 'An at-a-glance view of your directory and whether the performance features are actually working.', 'estasoft-name-catalog' ); ?></p>

			<table class="widefat striped" style="max-width:900px;">
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row" style="width:220px;"><?php echo esc_html( $row['label'] ); ?></th>
							<td>
								<?php $icon = self::status_icon( $row['status'] ); ?>
								<span style="color:<?php echo esc_attr( $icon['color'] ); ?>;" title="<?php echo esc_attr( $icon['label'] ); ?>" aria-label="<?php echo esc_attr( $icon['label'] ); ?>"><?php echo esc_html( $icon['glyph'] ); ?></span>
								<strong><?php echo esc_html( $row['value'] ); ?></strong>
								<?php if ( '' !== $row['note'] ) : ?>
									<br /><span class="description"><?php echo esc_html( $row['note'] ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * @param string $status
	 * @return array{color:string,glyph:string,label:string} The parts of a small colored status marker; the caller escapes each when printing.
	 */
	private static function status_icon( $status ) {
		$map = array(
			self::STATUS_OK   => array( '#1e8a3c', "\u{2713}", __( 'OK', 'estasoft-name-catalog' ) ),
			self::STATUS_WARN => array( '#b3261e', "\u{26A0}", __( 'Needs attention', 'estasoft-name-catalog' ) ),
			self::STATUS_INFO => array( '#787c82', "\u{2022}", __( 'Info', 'estasoft-name-catalog' ) ),
		);
		$entry = $map[ $status ] ?? $map[ self::STATUS_INFO ];

		return array(
			'color' => $entry[0],
			'glyph' => $entry[1],
			'label' => $entry[2],
		);
	}
}
