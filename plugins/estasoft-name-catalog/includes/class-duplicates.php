<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Surfaces likely duplicate names for a human to review - it never
 * merges or deletes anything automatically. Two names spelled
 * identically can legitimately have different meanings/origins (the
 * same name existing in two cultures, for instance), so only a person
 * looking at both entries can safely decide whether they're really
 * duplicates.
 *
 * Two tiers, both computed in a single pass over ID+title only (not
 * full post objects), which stays fast even at 500,000+ rows since
 * it's O(n) with no pairwise comparison:
 *  - "Exact" - identical after trimming whitespace and ignoring case.
 *  - "Similar spelling" - identical after ALSO stripping every
 *    non-alphanumeric character, which catches the most common
 *    real-world import duplicates: punctuation/spacing variants like
 *    "O'Brien" vs "OBrien" vs "O Brien".
 *
 * Results are cached for an hour after a scan, since this is a
 * deliberate, on-demand admin action rather than something that
 * should re-run on every page load.
 */
class WPNED_Duplicates {

	private static $instance = null;

	const CACHE_KEY = 'wpned_duplicate_scan';
	const CACHE_TTL  = HOUR_IN_SECONDS;
	const SCAN_ACTION = 'wpned_scan_duplicates';
	const NONCE_ACTION = 'wpned_duplicates_nonce';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_post_' . self::SCAN_ACTION, array( $this, 'handle_scan' ) );
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Duplicate Names', 'estasoft-name-catalog' ),
			__( 'Duplicates', 'estasoft-name-catalog' ),
			'edit_others_posts',
			'wpned-duplicates',
			array( $this, 'render_admin_page' )
		);
	}

	public function handle_scan() {
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		$results = self::run_scan();
		set_transient( self::CACHE_KEY, $results, self::CACHE_TTL );

		wp_safe_redirect(
			add_query_arg(
				array( 'wpned_scanned' => '1' ),
				wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=wpned_name&page=wpned-duplicates' )
			)
		);
		exit;
	}

	/**
	 * Runs the actual scan: one lightweight query for every published
	 * name's ID and title, then two single-pass groupings in PHP.
	 *
	 * @return array{exact: array, similar: array} Each is an array of
	 *         groups; each group is an array of array('id'=>int,'title'=>string).
	 */
	public static function run_scan() {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
				'wpned_name',
				'publish'
			),
			ARRAY_A
		);

		$exact_groups  = self::group_by_key( $rows, array( __CLASS__, 'strict_key' ) );
		$similar_groups = self::group_by_key( $rows, array( __CLASS__, 'loose_key' ) );

		// Anything already caught by the exact-match tier is a case/
		// whitespace variant, not a genuinely different spelling - so
		// the "similar spelling" tier only reports groups that AREN'T
		// already fully covered by a single exact-match group, to
		// avoid showing the same pair of names twice under both tiers.
		$exact_keys_by_loose = array();
		foreach ( $rows as $row ) {
			$loose = self::loose_key( $row['post_title'] );
			$exact_keys_by_loose[ $loose ][ self::strict_key( $row['post_title'] ) ] = true;
		}
		$similar_groups = array_filter(
			$similar_groups,
			function ( $group ) use ( $exact_keys_by_loose ) {
				$loose = self::loose_key( $group[0]['title'] );
				return count( $exact_keys_by_loose[ $loose ] ?? array() ) > 1;
			}
		);

		return array(
			'exact'    => array_values( $exact_groups ),
			'similar'  => array_values( $similar_groups ),
			'scanned_at' => current_time( 'mysql' ),
			'total_names' => count( $rows ),
		);
	}

	/**
	 * @param array    $rows Each: array('ID'=>..., 'post_title'=>...).
	 * @param callable $key_fn
	 * @return array Groups (arrays of array('id'=>int,'title'=>string)) with more than one member.
	 */
	private static function group_by_key( array $rows, $key_fn ) {
		$buckets = array();
		foreach ( $rows as $row ) {
			$key = call_user_func( $key_fn, $row['post_title'] );
			if ( '' === $key ) {
				continue; // an empty/untitled name isn't a meaningful duplicate signal
			}
			$buckets[ $key ][] = array( 'id' => (int) $row['ID'], 'title' => $row['post_title'] );
		}

		return array_values(
			array_filter(
				$buckets,
				function ( $group ) {
					return count( $group ) > 1;
				}
			)
		);
	}

	/**
	 * @param string $title
	 * @return string
	 */
	public static function strict_key( $title ) {
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $title ) ) : strtolower( trim( $title ) );
		return $key;
	}

	/**
	 * @param string $title
	 * @return string
	 */
	public static function loose_key( $title ) {
		$key = self::strict_key( $title );
		return preg_replace( '/[^a-z0-9]/u', '', $key );
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$results = get_transient( self::CACHE_KEY );
		?>
		<div class="wrap">
			<?php WPNED_Tools_Nav::render( 'wpned-duplicates' ); ?>
			<h1><?php esc_html_e( 'Duplicate Names', 'estasoft-name-catalog' ); ?></h1>
			<p><?php esc_html_e( 'Scans every published name for exact and near-identical titles. Nothing is ever merged or deleted automatically - review each group and edit/trash them yourself as needed.', 'estasoft-name-catalog' ); ?></p>
			<p class="description"><?php esc_html_e( 'To retire one of a pair: open it, set "Redirect this name to" (near the bottom) to the address of the one you are keeping, then move it to the Trash. Visitors and search engines will be sent straight on.', 'estasoft-name-catalog' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SCAN_ACTION ); ?>" />
				<?php submit_button( $results ? __( 'Scan again', 'estasoft-name-catalog' ) : __( 'Scan for duplicates', 'estasoft-name-catalog' ), 'primary', 'submit', false ); ?>
			</form>

			<?php if ( ! is_array( $results ) ) : ?>
				<p style="margin-top:1.5em;"><em><?php esc_html_e( 'No scan has been run yet.', 'estasoft-name-catalog' ); ?></em></p>
			<?php else : ?>
				<p style="margin-top:1.5em;">
					<?php
					printf(
						/* translators: 1: number of names scanned, 2: date/time of scan */
						esc_html__( 'Last scanned %2$s - %1$d published names checked.', 'estasoft-name-catalog' ),
						(int) $results['total_names'],
						esc_html( $results['scanned_at'] )
					);
					?>
				</p>

				<h2><?php esc_html_e( 'Exact duplicates', 'estasoft-name-catalog' ); ?></h2>
				<?php if ( empty( $results['exact'] ) ) : ?>
					<p><?php esc_html_e( 'None found.', 'estasoft-name-catalog' ); ?></p>
				<?php else : ?>
					<?php $this->render_groups( $results['exact'] ); ?>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Similar spelling (punctuation/spacing variants)', 'estasoft-name-catalog' ); ?></h2>
				<?php if ( empty( $results['similar'] ) ) : ?>
					<p><?php esc_html_e( 'None found.', 'estasoft-name-catalog' ); ?></p>
				<?php else : ?>
					<?php $this->render_groups( $results['similar'] ); ?>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param array $groups
	 */
	private function render_groups( array $groups ) {
		echo '<table class="widefat striped" style="max-width:800px;margin-bottom:2em;">';
		foreach ( $groups as $group ) {
			echo '<tr><td>';
			$links = array();
			foreach ( $group as $item ) {
				$links[] = sprintf(
					'<a href="%s">%s</a> <span style="color:#888;">(#%d)</span>',
					esc_url( get_edit_post_link( $item['id'] ) ),
					esc_html( $item['title'] ),
					(int) $item['id']
				);
			}
			echo wp_kses_post( implode( ' &nbsp;|&nbsp; ', $links ) );
			echo '</td></tr>';
		}
		echo '</table>';
	}
}
