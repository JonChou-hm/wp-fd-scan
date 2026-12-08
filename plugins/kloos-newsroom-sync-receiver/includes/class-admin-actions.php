<?php
/**
 * Handlers for the admin-post actions.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Every state-changing action of the Receiver's admin screens. Each handler requires the capability, then a nonce
 * bound to the action, does its work, leaves a message and redirects.
 */
final class Admin_Actions {

	private const ACTIONS = array( 'regenerate_key', 'save_mapping', 'auto_match', 'purge_logs', 'export' );

	/**
	 * Registers the handlers.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_knsrcv_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Nonce action string.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	public static function nonce_action( string $action ): string {
		return 'knsrcv_' . $action;
	}

	/**
	 * Hidden nonce field without an id attribute (several forms on one screen must not repeat id="_wpnonce").
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	public static function nonce_field( string $action ): void {
		printf( '<input type="hidden" name="_wpnonce" value="%s">', esc_attr( wp_create_nonce( self::nonce_action( $action ) ) ) );
	}

	/**
	 * URL of a nonce-protected action.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	public static function url( string $action ): string {
		return wp_nonce_url( add_query_arg( 'action', 'knsrcv_' . $action, admin_url( 'admin-post.php' ) ), self::nonce_action( $action ) );
	}

	/**
	 * Capability, then nonce.
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	private static function guard( string $action ): void {
		Admin::authorize();
		check_admin_referer( self::nonce_action( $action ) );
	}

	/**
	 * Redirects to an admin screen and stops.
	 *
	 * @param string $page Page slug.
	 * @return void
	 */
	private static function to( string $page ): void {
		wp_safe_redirect( Admin::url( $page ) );
		exit;
	}

	// ---------------------------------------------------------------- API key

	/**
	 * Generates a new key. The old one stops working at once. The new key is shown exactly once, on the next
	 * Settings screen (SPEC §31, §46).
	 *
	 * @return void
	 */
	public static function handle_regenerate_key(): void {
		self::guard( 'regenerate_key' );

		// phpcs:ignore WordPress.Security.NonceVerification -- Verified in guard().
		$confirmed = isset( $_POST['confirm'] ) && '1' === $_POST['confirm'];

		if ( Credentials::is_configured() && ! $confirmed ) {
			Flash::add( 'error', __( 'Tick the confirmation box: regenerating the key invalidates the current connection with the central publisher.', 'kloos-newsroom-sync-receiver' ) );
			self::to( Admin::PAGE_SETTINGS );
		}

		$key = Credentials::regenerate();

		// Kept for two minutes, encrypted, only for this user, and deleted as soon as it has been displayed.
		set_transient( self::key_transient(), Secrets::encrypt( $key ), 2 * MINUTE_IN_SECONDS );

		Flash::add( 'success', __( 'A new API key was generated. Copy it now: it is shown only once. Update the key of this site in the Publisher.', 'kloos-newsroom-sync-receiver' ) );
		self::to( Admin::PAGE_SETTINGS );
	}

	/**
	 * Returns the freshly generated key once, then forgets it.
	 *
	 * @return string Empty when there is none.
	 */
	public static function pull_new_key(): string {
		$stored = get_transient( self::key_transient() );

		if ( ! is_string( $stored ) ) {
			return '';
		}

		delete_transient( self::key_transient() );

		return (string) Secrets::decrypt( $stored );
	}

	/**
	 * Transient holding the new key of the current user.
	 *
	 * @return string
	 */
	private static function key_transient(): string {
		return 'knsrcv_newkey_' . get_current_user_id();
	}

	// ---------------------------------------------------------------- mapping

	/**
	 * Saves the category mapping (central slug => local category).
	 *
	 * @return void
	 */
	public static function handle_save_mapping(): void {
		self::guard( 'save_mapping' );

		// phpcs:disable WordPress.Security.NonceVerification -- Verified in guard().
		$submitted = array();

		if ( isset( $_POST['map'] ) && is_array( $_POST['map'] ) ) {
			foreach ( wp_unslash( $_POST['map'] ) as $slug => $term_id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every key goes through sanitize_title() and every value through absint() right here.
				$submitted[ sanitize_title( (string) $slug ) ] = absint( $term_id );
			}
		}

		$new_slug = isset( $_POST['new_slug'] ) && is_string( $_POST['new_slug'] ) ? sanitize_title( wp_unslash( $_POST['new_slug'] ) ) : '';
		$new_term = isset( $_POST['new_term'] ) ? absint( $_POST['new_term'] ) : 0;
		// phpcs:enable

		if ( '' !== $new_slug && $new_term > 0 ) {
			$submitted[ $new_slug ] = $new_term;
		}

		$map     = array();
		$dropped = 0;

		foreach ( $submitted as $slug => $term_id ) {
			$slug    = sanitize_title( (string) $slug );
			$term_id = absint( $term_id );

			if ( '' === $slug || 0 === $term_id ) {
				continue; // "automatic": no explicit mapping.
			}

			if ( get_term( $term_id, Categories::TAXONOMY ) instanceof \WP_Term ) {
				$map[ $slug ] = $term_id;
			} else {
				++$dropped;
			}
		}

		Settings::update( array( 'category_map' => $map ) );

		Flash::add( 'success', __( 'Category mapping saved.', 'kloos-newsroom-sync-receiver' ) );

		if ( $dropped ) {
			/* translators: %d: number of rows. */
			Flash::add( 'warning', sprintf( _n( '%d row pointed to a category that does not exist and was ignored.', '%d rows pointed to categories that do not exist and were ignored.', $dropped, 'kloos-newsroom-sync-receiver' ), $dropped ) );
		}

		self::to( Admin::PAGE_MAPPING );
	}

	/**
	 * Fills in the mapping for central categories that have none, by exact slug/name match ignoring case and
	 * diacritics. Ambiguous or fuzzy matches are never made (SPEC §47).
	 *
	 * @return void
	 */
	public static function handle_auto_match(): void {
		self::guard( 'auto_match' );

		$map     = (array) Settings::get( 'category_map' );
		$matched = 0;

		foreach ( Categories::seen() as $slug => $name ) {
			if ( isset( $map[ $slug ] ) && get_term( (int) $map[ $slug ], Categories::TAXONOMY ) instanceof \WP_Term ) {
				continue;
			}

			$term_id = Categories::auto_match( (string) $slug, (string) $name );

			if ( $term_id > 0 ) {
				$map[ $slug ] = $term_id;
				++$matched;
			}
		}

		Settings::update( array( 'category_map' => $map ) );

		/* translators: %d: number of categories. */
		Flash::add( $matched ? 'success' : 'info', sprintf( _n( '%d category was matched.', '%d categories were matched.', $matched, 'kloos-newsroom-sync-receiver' ), $matched ) );

		self::to( Admin::PAGE_MAPPING );
	}

	// ---------------------------------------------------------------- tools

	/**
	 * Deletes old log rows now.
	 *
	 * @return void
	 */
	public static function handle_purge_logs(): void {
		self::guard( 'purge_logs' );

		$deleted = Logger::purge();

		/* translators: %d: number of rows. */
		Flash::add( 'success', sprintf( _n( '%d old log row was deleted.', '%d old log rows were deleted.', $deleted, 'kloos-newsroom-sync-receiver' ), $deleted ) );

		self::to( Admin::PAGE_TOOLS );
	}

	/**
	 * Downloads the non-sensitive configuration (SPEC §106).
	 *
	 * @return void
	 */
	public static function handle_export(): void {
		self::guard( 'export' );

		nocache_headers();
		header( 'Content-Disposition: attachment; filename="kloos-newsroom-sync-receiver-config.json"' );

		wp_send_json( Export::build(), 200, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
