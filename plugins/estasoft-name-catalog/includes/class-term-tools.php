<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two tools for keeping categories tidy on a large directory:
 *
 * 1. ALIASES - "when an import says Male, treat it as Boy". Without this, a
 *    file that spells a value differently from your site silently creates a
 *    second, near-duplicate category (Male AND Boy), and every later import
 *    makes it worse. Aliases are applied while importing; they never touch
 *    names already stored.
 *
 * 2. MERGE - fix categories that already diverged: move every name from one
 *    term into another and delete the emptied one.
 *
 * Aliases are stored as plain text in the Settings option, one per line:
 *     Male = Boy
 *     Female > Girl
 */
class WPNED_Term_Tools {

	private static $instance = null;

	const MERGE_ACTION = 'wpned_merge_terms';
	const NONCE_ACTION = 'wpned_merge_terms_nonce';
	const MAX_ALIAS_LINES = 500;
	const MAX_CHAIN       = 5;

	/** Taxonomy => the Settings key holding its alias text. */
	const ALIAS_KEYS = array(
		'wpned_gender' => 'alias_gender',
		'wpned_origin' => 'alias_origin',
		'wpned_root'   => 'alias_root',
	);

	private static $parsed_cache = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_post_' . self::MERGE_ACTION, array( $this, 'handle_merge' ) );
	}

	/* ================================================================
	 * Aliases
	 * ============================================================== */

	/**
	 * @param string $text Raw alias text from Settings.
	 * @return array<string,string> lower-cased alias => canonical name
	 */
	public static function parse_aliases( $text ) {
		$map   = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$lines = array_slice( $lines, 0, self::MAX_ALIAS_LINES );

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}

			$parts = preg_split( '/\s*(?:=>|=|>)\s*/u', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$alias     = trim( $parts[0] );
			$canonical = trim( $parts[1] );
			if ( '' === $alias || '' === $canonical || self::fold( $alias ) === self::fold( $canonical ) ) {
				continue;
			}

			$map[ self::fold( $alias ) ] = $canonical;
		}

		return $map;
	}

	private static function fold( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $text ) ) : strtolower( trim( $text ) );
	}

	/**
	 * The name an imported value should actually be stored under. Follows
	 * chains (A = B, B = C) a few steps and stops safely on loops, so a
	 * careless list can't hang an import.
	 *
	 * @param string $name
	 * @param string $taxonomy
	 * @return string The canonical name (unchanged if no alias applies).
	 */
	public static function resolve_alias( $name, $taxonomy ) {
		if ( ! isset( self::ALIAS_KEYS[ $taxonomy ] ) || ! class_exists( 'WPNED_Settings' ) ) {
			return $name;
		}

		$text = (string) WPNED_Settings::get( self::ALIAS_KEYS[ $taxonomy ] );
		if ( '' === trim( $text ) ) {
			return $name;
		}

		$hash = md5( $text );
		if ( ! isset( self::$parsed_cache[ $hash ] ) ) {
			self::$parsed_cache[ $hash ] = self::parse_aliases( $text );
		}
		$map = self::$parsed_cache[ $hash ];

		$current = $name;
		$seen    = array();
		for ( $i = 0; $i < self::MAX_CHAIN; $i++ ) {
			$key = self::fold( $current );
			if ( ! isset( $map[ $key ] ) || isset( $seen[ $key ] ) ) {
				break;
			}
			$seen[ $key ] = true;
			$current      = $map[ $key ];
		}

		return $current;
	}

	/* ================================================================
	 * Merge
	 * ============================================================== */

	/**
	 * Moves every name from one term to another, then deletes the source.
	 *
	 * Done in SQL so it stays fast on tens of thousands of names.
	 * "UPDATE IGNORE" re-points each relationship to the target term but
	 * silently skips names that ALREADY have the target (which would
	 * otherwise collide on the primary key); the leftovers - exactly those
	 * duplicates - are then removed along with the source term.
	 *
	 * @param string $taxonomy
	 * @param int    $from_id  term_id to merge away.
	 * @param int    $into_id  term_id that keeps everything.
	 * @return array{moved:int}|WP_Error
	 */
	public static function merge_terms( $taxonomy, $from_id, $into_id ) {
		global $wpdb;

		$from_id = (int) $from_id;
		$into_id = (int) $into_id;

		if ( ! isset( self::ALIAS_KEYS[ $taxonomy ] ) ) {
			return new WP_Error( 'wpned_merge_taxonomy', __( 'That category type cannot be merged.', 'estasoft-name-catalog' ) );
		}
		if ( $from_id <= 0 || $into_id <= 0 || $from_id === $into_id ) {
			return new WP_Error( 'wpned_merge_same', __( 'Choose two different terms.', 'estasoft-name-catalog' ) );
		}

		$from = get_term( $from_id, $taxonomy );
		$into = get_term( $into_id, $taxonomy );
		if ( ! $from || is_wp_error( $from ) || ! $into || is_wp_error( $into ) ) {
			return new WP_Error( 'wpned_merge_missing', __( 'One of those terms no longer exists.', 'estasoft-name-catalog' ) );
		}

		$from_tt   = (int) $from->term_taxonomy_id;
		$into_tt   = (int) $into->term_taxonomy_id;
		$from_link = get_term_link( $from );
		$into_link = get_term_link( $into );

		$before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $from_tt ) );

		$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$wpdb->term_relationships} SET term_taxonomy_id = %d WHERE term_taxonomy_id = %d", $into_tt, $from_tt ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $from_tt ) );

		wp_delete_term( $from_id, $taxonomy );

		if ( function_exists( 'wp_update_term_count_now' ) ) {
			wp_update_term_count_now( array( $into_tt ), $taxonomy );
		}
		if ( function_exists( 'clean_term_cache' ) ) {
			clean_term_cache( array( $from_id, $into_id ), $taxonomy );
		}

		if (
			! is_wp_error( $from_link ) && ! is_wp_error( $into_link )
			&& class_exists( 'WPNED_Redirects' )
			&& ( ! class_exists( 'WPNED_Settings' ) || WPNED_Settings::get( 'seo_redirect_on_merge_enabled', true ) )
		) {
			WPNED_Redirects::add_redirect( $from_link, $into_link );
		}

		return array( 'moved' => $before );
	}

	public function handle_merge() {
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$from     = isset( $_POST['from_term'] ) ? absint( $_POST['from_term'] ) : 0;
		$into     = isset( $_POST['into_term'] ) ? absint( $_POST['into_term'] ) : 0;

		$result = self::merge_terms( $taxonomy, $from, $into );
		$args   = is_wp_error( $result )
			? array( 'wpned_merge_error' => rawurlencode( $result->get_error_message() ) )
			: array( 'wpned_merged' => (int) $result['moved'] );

		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php?post_type=wpned_name&page=wpned-merge-terms' ) ) );
		exit;
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Merge Terms', 'estasoft-name-catalog' ),
			__( 'Merge Terms', 'estasoft-name-catalog' ),
			'manage_options',
			'wpned-merge-terms',
			array( $this, 'render_admin_page' )
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$labels = array(
			'wpned_gender' => __( 'Gender', 'estasoft-name-catalog' ),
			'wpned_origin' => __( 'Origin', 'estasoft-name-catalog' ),
			'wpned_root'   => __( 'Root', 'estasoft-name-catalog' ),
		);
		?>
		<div class="wrap">
			<?php WPNED_Tools_Nav::render( 'wpned-merge-terms' ); ?>
			<h1><?php esc_html_e( 'Merge Terms', 'estasoft-name-catalog' ); ?></h1>

			<?php if ( isset( $_GET['wpned_merged'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php echo esc_html( sprintf( /* translators: %d: number of names */ _n( 'Merged. %d name was moved.', 'Merged. %d names were moved.', absint( $_GET['wpned_merged'] ), 'estasoft-name-catalog' ), absint( $_GET['wpned_merged'] ) ) ); ?>
				</p></div>
			<?php elseif ( ! empty( $_GET['wpned_merge_error'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['wpned_merge_error'] ) ) ); ?></p></div>
			<?php endif; ?>

			<p><?php esc_html_e( 'If your categories have drifted apart (for example both "Male" and "Boy" exist), merge one into the other. Every name in the first is moved to the second, then the first is deleted. Names that already have both simply keep the second. This cannot be undone, so take a backup first on a large site.', 'estasoft-name-catalog' ); ?></p>
			<p><?php esc_html_e( 'To stop it happening again on future imports, add an alias under Settings > Import.', 'estasoft-name-catalog' ); ?></p>

			<?php foreach ( $labels as $taxonomy => $label ) : ?>
				<?php
				$terms = taxonomy_exists( $taxonomy ) ? get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name', 'number' => 2000 ) ) : array();
				if ( is_wp_error( $terms ) || count( $terms ) < 2 ) {
					continue;
				}
				?>
				<h2><?php echo esc_html( $label ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Merge these terms? This cannot be undone.', 'estasoft-name-catalog' ) ); ?>');">
					<?php wp_nonce_field( self::NONCE_ACTION ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::MERGE_ACTION ); ?>" />
					<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
					<label><?php esc_html_e( 'Move everything from', 'estasoft-name-catalog' ); ?>
						<select name="from_term">
							<?php foreach ( $terms as $term ) : ?>
								<option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name . ' (' . (int) $term->count . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'into', 'estasoft-name-catalog' ); ?>
						<select name="into_term">
							<?php foreach ( $terms as $term ) : ?>
								<option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name . ' (' . (int) $term->count . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<?php submit_button( __( 'Merge', 'estasoft-name-catalog' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
