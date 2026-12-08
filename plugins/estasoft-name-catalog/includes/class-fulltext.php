<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An opt-in MySQL FULLTEXT index on wp_posts.post_title, used instead
 * of a plain LIKE '%term%' scan for the title half of the search once
 * enabled. This is deliberately NOT automatic on activation: it alters
 * wp_posts, a table shared by every post type on the whole site, so a
 * site owner should choose to turn it on (from the Settings screen)
 * rather than have it happen silently. It's also fully reversible -
 * disabling it drops the index and nothing else about the site changes.
 *
 * Why this matters at scale: a leading-wildcard LIKE '%term%' query
 * can never use an index and forces MySQL to scan every single row -
 * fine at a few thousand names, painfully slow at hundreds of
 * thousands. FULLTEXT lets MySQL use a real index instead.
 *
 * Why this ISN'T simply "always on": InnoDB's FULLTEXT index has a
 * minimum indexed word length (innodb_ft_min_token_size, 3 by
 * default) - a name shorter than that (or a 1-2 character search)
 * literally never appears in the index at all. So this only engages
 * FULLTEXT for search terms at or above that length, and transparently
 * falls back to the existing LIKE-based search for anything shorter -
 * the search behavior a visitor sees never gets worse, only faster
 * once it's safe to be.
 */
class WPNED_Fulltext {

	private static $instance = null;

	const OPTION_KEY       = 'wpned_fulltext_enabled';
	const INDEX_NAME       = 'wpned_ft_post_title';
	const MIN_TOKEN_LENGTH = 3; // matches InnoDB's default innodb_ft_min_token_size
	const ENABLE_ACTION    = 'wpned_fulltext_enable';
	const DISABLE_ACTION   = 'wpned_fulltext_disable';
	const NONCE_ACTION     = 'wpned_fulltext_nonce';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_' . self::ENABLE_ACTION, array( $this, 'handle_enable' ) );
		add_action( 'admin_post_' . self::DISABLE_ACTION, array( $this, 'handle_disable' ) );
		add_action( 'wpned_settings_after_fields', array( $this, 'render_settings_section' ) );
	}

	public static function is_enabled() {
		return (bool) get_option( self::OPTION_KEY, false );
	}

	/**
	 * @return bool True if a FULLTEXT index already exists on
	 *              wp_posts.post_title (under any name), so we never
	 *              try to add a second, redundant one.
	 */
	public static function index_exists() {
		global $wpdb;
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM information_schema.STATISTICS
				 WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'post_title' AND INDEX_TYPE = 'FULLTEXT'",
				DB_NAME,
				$wpdb->posts
			)
		);
		return (int) $existing > 0;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function enable() {
		global $wpdb;

		if ( ! self::index_exists() ) {
			$result = $wpdb->query( "ALTER TABLE {$wpdb->posts} ADD FULLTEXT INDEX " . self::INDEX_NAME . ' (post_title)' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $result ) {
				return new WP_Error( 'wpned_fulltext_failed', $wpdb->last_error ? $wpdb->last_error : __( 'The database did not allow adding this index.', 'estasoft-name-catalog' ) );
			}
		}

		update_option( self::OPTION_KEY, true );
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function disable() {
		global $wpdb;

		if ( self::index_exists() ) {
			$result = $wpdb->query( "ALTER TABLE {$wpdb->posts} DROP INDEX " . self::INDEX_NAME ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $result ) {
				return new WP_Error( 'wpned_fulltext_failed', $wpdb->last_error ? $wpdb->last_error : __( 'The database did not allow removing this index.', 'estasoft-name-catalog' ) );
			}
		}

		delete_option( self::OPTION_KEY );
		return true;
	}

	public function handle_enable() {
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		$result = self::enable();
		$arg    = is_wp_error( $result ) ? array( 'wpned_fulltext_error' => rawurlencode( $result->get_error_message() ) ) : array( 'wpned_fulltext_done' => 'enabled' );

		wp_safe_redirect( add_query_arg( $arg, wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=wpned_name&page=wpned-settings' ) ) );
		exit;
	}

	public function handle_disable() {
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		$result = self::disable();
		$arg    = is_wp_error( $result ) ? array( 'wpned_fulltext_error' => rawurlencode( $result->get_error_message() ) ) : array( 'wpned_fulltext_done' => 'disabled' );

		wp_safe_redirect( add_query_arg( $arg, wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=wpned_name&page=wpned-settings' ) ) );
		exit;
	}

	public function render_settings_section() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled = self::is_enabled();

		if ( ! empty( $_GET['wpned_fulltext_error'] ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sanitize_text_field( wp_unslash( $_GET['wpned_fulltext_error'] ) ) )
			);
		} elseif ( ! empty( $_GET['wpned_fulltext_done'] ) ) {
			printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html__( 'Search index setting updated.', 'estasoft-name-catalog' ) );
		}
		?>
		<hr />
		<h2><?php esc_html_e( 'Search performance', 'estasoft-name-catalog' ); ?></h2>
		<p>
			<?php esc_html_e( 'For large directories (roughly 50,000+ names), a database search index makes the search box noticeably faster. This changes how names are searched in the database - it is safe and fully reversible, but only worth turning on once your directory is large.', 'estasoft-name-catalog' ); ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'Status:', 'estasoft-name-catalog' ); ?></strong>
			<?php echo $enabled ? esc_html__( 'Enabled', 'estasoft-name-catalog' ) : esc_html__( 'Not enabled', 'estasoft-name-catalog' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( self::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( $enabled ? self::DISABLE_ACTION : self::ENABLE_ACTION ); ?>" />
			<?php submit_button( $enabled ? __( 'Disable search index', 'estasoft-name-catalog' ) : __( 'Enable search index', 'estasoft-name-catalog' ), $enabled ? 'delete' : 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Decides whether a given search term is eligible for the FULLTEXT
	 * path right now (index enabled AND the term is long enough to
	 * actually be indexed).
	 *
	 * @param string $search_term
	 * @return bool
	 */
	public static function should_use_fulltext( $search_term ) {
		if ( ! self::is_enabled() ) {
			return false;
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( trim( $search_term ) ) : strlen( trim( $search_term ) );
		return $length >= self::MIN_TOKEN_LENGTH;
	}

	/**
	 * Builds a BOOLEAN MODE search string safe to interpolate into a
	 * MATCH(...) AGAINST(%s IN BOOLEAN MODE) prepared value: strips
	 * BOOLEAN MODE's special operator characters out of the user's
	 * input first (so a search containing "+", "-", "*", quotes, or
	 * parentheses can't be used to build unintended boolean logic),
	 * then appends a trailing "*" to each remaining word for prefix
	 * matching - "ar" -> "ar*", matching "Aras" but not "Amara" (which
	 * doesn't start with "ar").
	 *
	 * @param string $search_term
	 * @return string Empty string if nothing usable remains after cleaning.
	 */
	public static function build_boolean_query( $search_term ) {
		$cleaned = preg_replace( '/[+\-><()~*"@]+/', ' ', $search_term );
		$cleaned = trim( preg_replace( '/\s+/', ' ', $cleaned ) );

		if ( '' === $cleaned ) {
			return '';
		}

		$words = explode( ' ', $cleaned );
		$words = array_filter( $words, 'strlen' );
		$words = array_map(
			function ( $word ) {
				return $word . '*';
			},
			$words
		);

		return implode( ' ', $words );
	}
}
