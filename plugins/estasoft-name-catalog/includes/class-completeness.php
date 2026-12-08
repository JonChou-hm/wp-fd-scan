<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data Quality: which names are missing a meaning, gender, origin and so on.
 *
 * On a directory of tens of thousands of imported names, gaps are inevitable and invisible. This page counts them
 * (with database-side NOT EXISTS queries, so it stays quick) and links each count to the normal Names list filtered
 * to exactly those names, so they can be fixed in place.
 */
class WPNED_Completeness {

	private static $instance = null;

	const PAGE      = 'wpned-data-quality';
	const CACHE_KEY = 'wpned_completeness_counts';
	const CACHE_TTL = 600;
	const NONCE     = 'wpned_refresh_data_quality';

	/** field => how it is stored. "essential" fields define a "complete" name. */
	const FIELDS = array(
		'meaning'       => array( 'type' => 'meta', 'key' => '_wpned_meaning', 'essential' => true ),
		'gender'        => array( 'type' => 'tax', 'key' => 'wpned_gender', 'essential' => true ),
		'origin'        => array( 'type' => 'tax', 'key' => 'wpned_origin', 'essential' => true ),
		'pronunciation' => array( 'type' => 'meta', 'key' => '_wpned_pronunciation', 'essential' => false ),
		'root'          => array( 'type' => 'tax', 'key' => 'wpned_root', 'essential' => false ),
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_admin_list' ) );
		add_action( 'admin_notices', array( $this, 'filter_notice' ) );
	}

	public static function labels() {
		return array(
			'meaning'       => __( 'a meaning', 'estasoft-name-catalog' ),
			'gender'        => __( 'a gender', 'estasoft-name-catalog' ),
			'origin'        => __( 'an origin', 'estasoft-name-catalog' ),
			'pronunciation' => __( 'a pronunciation', 'estasoft-name-catalog' ),
			'root'          => __( 'a root', 'estasoft-name-catalog' ),
		);
	}

	/**
	 * SQL condition (against the posts table aliased "p") that is true when the name has NO value for the field.
	 *
	 * @param string $field One of FIELDS.
	 * @return string
	 */
	public static function missing_condition( $field ) {
		global $wpdb;
		$def = self::FIELDS[ $field ];

		if ( 'meta' === $def['type'] ) {
			return $wpdb->prepare(
				"NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '')",
				$def['key']
			);
		}

		return $wpdb->prepare(
			"NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = p.ID AND tt.taxonomy = %s)",
			$def['key']
		);
	}

	/**
	 * @return array{total:int, missing:array<string,int>, complete:int}
	 */
	public static function compute_counts() {
		global $wpdb;

		// $base is fixed (post_type/post_status are literals; $wpdb->posts is WordPress's own
		// table-name property) - never built from user input, so interpolating it directly below
		// is safe even though it isn't passed through prepare().
		$base  = "FROM {$wpdb->posts} p WHERE p.post_type = 'wpned_name' AND p.post_status = 'publish'";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $base" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$missing   = array();
		$essential = array();
		foreach ( self::FIELDS as $field => $def ) {
			// $condition is always built by missing_condition() above, which already runs the one
			// genuinely dynamic value (the meta key or taxonomy name) through $wpdb->prepare() with
			// a %s placeholder - by the time it reaches the interpolation below, it is a complete,
			// already-escaped SQL fragment, not raw input.
			$condition         = self::missing_condition( $field );
			$missing[ $field ] = (int) $wpdb->get_var( "SELECT COUNT(*) $base AND $condition" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( $def['essential'] ) {
				$essential[] = $condition;
			}
		}

		// $essential is an array of those same already-prepared condition fragments.
		$incomplete = (int) $wpdb->get_var( "SELECT COUNT(*) $base AND (" . implode( ' OR ', $essential ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'total'    => $total,
			'missing'  => $missing,
			'complete' => max( 0, $total - $incomplete ),
		);
	}

	/**
	 * WP_Query arguments that select names with no value for the field, or null for anything that is not one of
	 * our fields (this is the allow-list: nothing from the URL is ever used except to pick from this list).
	 *
	 * @param string $field
	 * @return array|null
	 */
	public static function missing_query_args( $field ) {
		if ( ! is_string( $field ) || ! isset( self::FIELDS[ $field ] ) ) {
			return null;
		}
		$def = self::FIELDS[ $field ];

		if ( 'meta' === $def['type'] ) {
			return array(
				'meta_query' => array(
					array(
						'relation' => 'OR',
						array( 'key' => $def['key'], 'compare' => 'NOT EXISTS' ),
						array( 'key' => $def['key'], 'value' => '', 'compare' => '=' ),
					),
				),
			);
		}

		return array(
			'tax_query' => array(
				array( 'taxonomy' => $def['key'], 'operator' => 'NOT EXISTS' ),
			),
		);
	}

	private static function requested_field() {
		$raw = isset( $_GET['wpned_missing'] ) ? sanitize_key( wp_unslash( $_GET['wpned_missing'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		return isset( self::FIELDS[ $raw ] ) ? $raw : '';
	}

	public function filter_admin_list( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'wpned_name' !== $query->get( 'post_type' ) ) {
			return;
		}

		$args = self::missing_query_args( self::requested_field() );
		if ( ! $args ) {
			return;
		}

		foreach ( $args as $var => $clauses ) {
			// get() returns '' (not an array) for an unset var, and (array) '' would leave a stray empty entry.
			$existing = $query->get( $var );
			$query->set( $var, array_merge( is_array( $existing ) ? $existing : array(), $clauses ) );
		}
	}

	public function filter_notice() {
		$field  = self::requested_field();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( '' === $field || ! $screen || 'edit-wpned_name' !== $screen->id ) {
			return;
		}
		$labels = self::labels();
		?>
		<div class="notice notice-info"><p>
			<?php
			echo esc_html( sprintf( /* translators: %s: what is missing, e.g. "a meaning" */ __( 'Showing only names that do not have %s.', 'estasoft-name-catalog' ), $labels[ $field ] ) );
			?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name' ) ); ?>"><?php esc_html_e( 'Show all names', 'estasoft-name-catalog' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&page=' . self::PAGE ) ); ?>"><?php esc_html_e( 'Back to Data Quality', 'estasoft-name-catalog' ); ?></a>
		</p></div>
		<?php
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Data Quality', 'estasoft-name-catalog' ),
			__( 'Data Quality', 'estasoft-name-catalog' ),
			'edit_others_posts',
			self::PAGE,
			array( $this, 'render_admin_page' )
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		if ( isset( $_GET['wpned_refresh'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE ) ) {
			delete_transient( self::CACHE_KEY );
		}

		$counts = get_transient( self::CACHE_KEY );
		if ( ! is_array( $counts ) ) {
			$counts = self::compute_counts();
			set_transient( self::CACHE_KEY, $counts, self::CACHE_TTL );
		}

		$labels = self::labels();
		$total  = (int) $counts['total'];
		?>
		<div class="wrap">
			<?php WPNED_Tools_Nav::render( 'wpned-data-quality' ); ?>
			<h1><?php esc_html_e( 'Data Quality', 'estasoft-name-catalog' ); ?></h1>

			<?php if ( 0 === $total ) : ?>
				<p><?php esc_html_e( 'No published names yet.', 'estasoft-name-catalog' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: complete names, 2: total names, 3: percent */
							__( '%1$s of %2$s names are complete (they have a meaning, a gender and an origin) - %3$d%%.', 'estasoft-name-catalog' ),
							number_format_i18n( $counts['complete'] ),
							number_format_i18n( $total ),
							(int) floor( 100 * $counts['complete'] / $total )
						)
					);
					?>
				</p>
				<table class="widefat striped" style="max-width:52rem">
					<thead><tr>
						<th><?php esc_html_e( 'Names without...', 'estasoft-name-catalog' ); ?></th>
						<th><?php esc_html_e( 'How many', 'estasoft-name-catalog' ); ?></th>
						<th><?php esc_html_e( 'Share of all names', 'estasoft-name-catalog' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( self::FIELDS as $field => $def ) : ?>
						<?php $n = (int) $counts['missing'][ $field ]; ?>
						<tr>
							<td><?php echo esc_html( ucfirst( $labels[ $field ] ) ); ?><?php if ( ! $def['essential'] ) : ?> <span class="description"><?php esc_html_e( '(optional)', 'estasoft-name-catalog' ); ?></span><?php endif; ?></td>
							<td><?php echo esc_html( number_format_i18n( $n ) ); ?></td>
							<td><?php echo esc_html( (int) round( 100 * $n / $total ) . '%' ); ?></td>
							<td>
								<?php if ( $n > 0 ) : ?>
									<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&wpned_missing=' . $field ) ); ?>"><?php esc_html_e( 'Show these names', 'estasoft-name-catalog' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'edit.php?post_type=wpned_name&page=' . self::PAGE . '&wpned_refresh=1' ), self::NONCE ) ); ?>"><?php esc_html_e( 'Recount now', 'estasoft-name-catalog' ); ?></a>
				<span class="description"><?php esc_html_e( 'Counts are remembered for a few minutes so this page stays fast on large directories.', 'estasoft-name-catalog' ); ?></span>
			</p>
		</div>
		<?php
	}
}
