<?php
/**
 * "Choose a user" type-ahead, shared by admin pages that act on one user.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A search box that lists matching users as you type -- by first or last
 * name (full names in any order), display name, username or email -- each
 * linking to the calling page's own form for that user. Used by Users →
 * Update Username and Pro's Users → Block User.
 *
 * A page provides a context:
 *   - `action`  its AJAX action (it registers the handler and calls
 *               `UserPicker::respond()` from it);
 *   - `nonce`   the nonce action that AJAX handler checks;
 *   - `page`    its admin page slug (for the no-JavaScript search);
 *   - `url`     callable( int $user_id ): string -- the link for one user,
 *               as a plain (not HTML-escaped) URL with its own token;
 *   - `allow`   optional callable( \WP_User ): bool to leave users out.
 * The type-ahead script in admin-settings.js reads `data-action` and
 * `data-nonce` from the form.
 */
final class UserPicker {

	/**
	 * Users matching $term that the current user may edit (and `allow`
	 * accepts), A–Z by display name.
	 *
	 * @param string        $term  Search text (2+ characters).
	 * @param callable      $url   callable( int $user_id ): string.
	 * @param callable|null $allow callable( \WP_User ): bool.
	 * @param int           $limit Maximum results.
	 * @return array<int,array{id:int,name:string,login:string,email:string,url:string,avatar:string}>
	 */
	public static function search( string $term, callable $url, ?callable $allow = null, int $limit = 10 ): array {

		$term = trim( $term );

		if ( mb_strlen( $term ) < 2 ) {
			return array();
		}

		$args = array(
			'number'  => $limit * 3,
			'orderby' => 'display_name',
			'fields'  => 'all',
		);

		// Username, email or display name contains the whole term.
		$by_account = new \WP_User_Query(
			$args + array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			)
		);

		// First or last name: every word must be in one of them, so
		// "alice", "smith", "alice smith" and "smith alice" all match.
		$words = array_slice( array_filter( (array) preg_split( '/\s+/', $term ) ), 0, 4 );
		$names = array( 'relation' => 'AND' );
		foreach ( $words as $word ) {
			$names[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'first_name',
					'value'   => $word,
					'compare' => 'LIKE',
				),
				array(
					'key'     => 'last_name',
					'value'   => $word,
					'compare' => 'LIKE',
				),
			);
		}
		$by_name = new \WP_User_Query( $args + array( 'meta_query' => $names ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only search, limited and typed by an admin.

		$users = array();
		foreach ( array_merge( (array) $by_account->get_results(), (array) $by_name->get_results() ) as $user ) {
			$users[ $user->ID ] = $user;
		}
		uasort(
			$users,
			static function ( \WP_User $x, \WP_User $y ): int {
				return strcasecmp( $x->display_name, $y->display_name );
			}
		);

		$found = array();
		foreach ( $users as $user ) {
			if ( count( $found ) >= $limit || ! current_user_can( 'edit_user', $user->ID ) || ( $allow && ! $allow( $user ) ) ) {
				continue;
			}
			$found[] = array(
				'id'     => (int) $user->ID,
				'name'   => (string) $user->display_name,
				'login'  => (string) $user->user_login,
				'email'  => (string) $user->user_email,
				'url'    => (string) $url( (int) $user->ID ),
				'avatar' => (string) get_avatar_url( $user->ID, array( 'size' => 64 ) ),
			);
		}

		return $found;
	}

	/**
	 * Answer the type-ahead's AJAX request (call from the page's own
	 * `wp_ajax_{action}` handler). Needs `$cap` and the context's nonce.
	 *
	 * @param array<string,mixed> $context See the class description.
	 * @param string              $cap     Capability required.
	 * @return void
	 */
	public static function respond( array $context, string $cap ): void {

		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'all-in-one-utilities' ) ), 403 );
		}

		check_ajax_referer( (string) $context['nonce'] );

		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';

		wp_send_json_success( array( 'users' => self::search( $term, $context['url'], $context['allow'] ?? null ) ) );
	}

	/**
	 * The search box (and, after a no-JavaScript search, its results).
	 *
	 * @param array<string,mixed> $context See the class description.
	 * @return void
	 */
	public static function render( array $context ): void {

		$term    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$results = '' !== $term ? self::search( $term, $context['url'], $context['allow'] ?? null ) : array();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'users.php' ) ); ?>" class="aiou-user-picker" data-action="<?php echo esc_attr( (string) $context['action'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( (string) $context['nonce'] ) ); ?>" role="search">
			<input type="hidden" name="page" value="<?php echo esc_attr( (string) $context['page'] ); ?>" />
			<label class="screen-reader-text" for="aiou-user-picker-input"><?php esc_html_e( 'Name, username or email', 'all-in-one-utilities' ); ?></label>
			<div class="aiou-user-picker__field">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<input type="search" id="aiou-user-picker-input" name="s" value="<?php echo esc_attr( $term ); ?>" placeholder="<?php esc_attr_e( 'Type a name, username or email…', 'all-in-one-utilities' ); ?>" autocomplete="off" role="combobox" aria-expanded="<?php echo $results ? 'true' : 'false'; ?>" aria-controls="aiou-user-picker-results" aria-autocomplete="list" />
				<noscript><button type="submit" class="aiou-btn"><?php esc_html_e( 'Search', 'all-in-one-utilities' ); ?></button></noscript>
			</div>
			<p class="aiou-user-picker__status" aria-live="polite">
				<?php
				if ( '' !== $term && ! $results ) {
					esc_html_e( 'No users match.', 'all-in-one-utilities' );
				}
				?>
			</p>
			<ul class="aiou-user-picker__results" id="aiou-user-picker-results" role="listbox" aria-label="<?php esc_attr_e( 'Matching users', 'all-in-one-utilities' ); ?>">
				<?php foreach ( $results as $found ) : ?>
					<li role="option">
						<a href="<?php echo esc_url( $found['url'] ); ?>">
							<?php echo get_avatar( $found['id'], 32 ); ?>
							<span class="aiou-user-picker__who">
								<strong><?php echo esc_html( $found['name'] ); ?></strong>
								<span><?php echo esc_html( $found['login'] . ' · ' . $found['email'] ); ?></span>
							</span>
							<span class="aiou-user-picker__go" aria-hidden="true">&rarr;</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</form>
		<?php
	}
}
