<?php
/**
 * Limit Login Attempts behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\Security;

use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Locks an IP address out of logging in after too many failed attempts.
 *
 * - Counts failures per **IP address**, never per username, so nobody can
 *   lock a real user out from elsewhere just by guessing at their name.
 * - Covers everything that goes through `wp_authenticate()`: wp-login.php,
 *   WooCommerce's My Account login, XML-RPC, and application passwords.
 * - A locked-out address is refused even with the right password.
 * - Repeated lockouts within a day switch to the longer lockout.
 *
 * Recovery: addresses on the "never lock out" list are skipped, an
 * administrator can unlock any address from the settings section, and
 * `define( 'AIOU_DISABLE_LOGIN_LIMITS', true );` in wp-config.php switches
 * the whole feature off.
 *
 * State lives in one non-autoloaded option, pruned on every write and
 * capped at `MAX_ENTRIES` addresses.
 */
final class LoginLimiter {

	public const SECTION       = 'login_attempts';
	public const OPTION        = 'aiou_login_lockouts';
	public const UNLOCK_ACTION = 'aiou_unlock_ip';

	private const FAILURE_WINDOW = 12 * HOUR_IN_SECONDS;
	private const LOCKOUT_WINDOW = DAY_IN_SECONDS;
	private const MAX_ENTRIES    = 1000;

	/**
	 * Error codes that mean a real failed attempt.
	 */
	private const COUNTED_CODES = array( 'incorrect_password', 'invalid_username', 'invalid_email', 'authentication_failed' );

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {

		add_action( 'admin_post_' . self::UNLOCK_ACTION, array( $this, 'handle_unlock' ) );

		if ( ! self::active() ) {
			return;
		}

		add_filter( 'authenticate', array( $this, 'check' ), 99, 2 );
		add_action( 'wp_login_failed', array( $this, 'record_failure' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'clear_failures' ), 10, 0 );
	}

	/**
	 * Whether the feature is running.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return ! ( defined( 'AIOU_DISABLE_LOGIN_LIMITS' ) && AIOU_DISABLE_LOGIN_LIMITS )
			&& (bool) self::setting( 'enabled', 0 );
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Field id.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	private static function setting( string $key, $fallback ) {
		return aiou_get_setting( 'security', self::SECTION, $key, $fallback );
	}

	/**
	 * Failed attempts allowed before a lockout.
	 *
	 * @return int
	 */
	private static function max_attempts(): int {
		return max( 1, (int) self::setting( 'max_attempts', 5 ) );
	}

	/**
	 * Whether an address is on the "never lock out" list.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_allowlisted( string $ip ): bool {
		return Ip::matches( $ip, Ip::parse_list( (string) self::setting( 'allowlist', '' ) )['valid'] );
	}

	/**
	 * Stored state, pruned of anything expired.
	 *
	 * @return array<string,array{f:int[],l:int[],until:int,user:string}>
	 */
	public static function entries(): array {

		$stored = get_option( self::OPTION, array() );
		$now    = time();
		$clean  = array();

		foreach ( is_array( $stored ) ? $stored : array() as $ip => $entry ) {

			if ( ! is_array( $entry ) ) {
				continue;
			}

			$entry = array(
				'f'     => array_values(
					array_filter(
						array_map( 'intval', (array) ( $entry['f'] ?? array() ) ),
						static function ( int $t ) use ( $now ): bool {
							return $t > $now - self::FAILURE_WINDOW;
						}
					)
				),
				'l'     => array_values(
					array_filter(
						array_map( 'intval', (array) ( $entry['l'] ?? array() ) ),
						static function ( int $t ) use ( $now ): bool {
							return $t > $now - self::LOCKOUT_WINDOW;
						}
					)
				),
				'until' => (int) ( $entry['until'] ?? 0 ),
				'user'  => (string) ( $entry['user'] ?? '' ),
			);

			if ( $entry['f'] || $entry['l'] || $entry['until'] > $now ) {
				$clean[ (string) $ip ] = $entry;
			}
		}

		return $clean;
	}

	/**
	 * Save state, keeping the most recently active addresses.
	 *
	 * @param array<string,array{f:int[],l:int[],until:int,user:string}> $entries State.
	 * @return void
	 */
	private static function save( array $entries ): void {

		if ( count( $entries ) > self::MAX_ENTRIES ) {
			uasort(
				$entries,
				static function ( array $a, array $b ): int {
					return max( array_merge( $b['f'], $b['l'], array( $b['until'] ) ) ) <=> max( array_merge( $a['f'], $a['l'], array( $a['until'] ) ) );
				}
			);
			$entries = array_slice( $entries, 0, self::MAX_ENTRIES, true );
		}

		update_option( self::OPTION, $entries, false );
	}

	/**
	 * When an address's lockout ends (0 when it isn't locked out).
	 *
	 * @param string $ip Address.
	 * @return int
	 */
	public static function locked_until( string $ip ): int {

		$until = (int) ( self::entries()[ $ip ]['until'] ?? 0 );

		return $until > time() ? $until : 0;
	}

	/**
	 * Refuse a locked-out address, and tell everyone else how many tries
	 * are left once they start running low.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Submitted username.
	 * @return WP_User|WP_Error|null
	 */
	public function check( $user, $username ) {

		$ip = Ip::current();

		if ( '' === (string) $username || self::is_allowlisted( $ip ) ) {
			return $user;
		}

		$until = self::locked_until( $ip );

		if ( $until ) {
			return new WP_Error( 'aiou_locked_out', self::lockout_message( $until ) );
		}

		if ( $user instanceof WP_Error && array_intersect( $user->get_error_codes(), self::COUNTED_CODES ) ) {

			$used = count( self::entries()[ $ip ]['f'] ?? array() ) + 1;
			$left = self::max_attempts() - $used;

			if ( $left <= 0 ) {
				// This failure is the one that locks the address out.
				return $user;
			}

			if ( $left <= 2 ) {
				$user->add(
					'aiou_attempts_left',
					sprintf(
						/* translators: %d: number of attempts */
						_n( '%d attempt remaining before this device is locked out for a while.', '%d attempts remaining before this device is locked out for a while.', $left, 'all-in-one-utilities' ),
						$left
					)
				);
			}
		}

		return $user;
	}

	/**
	 * The message a locked-out visitor sees.
	 *
	 * @param int $until Lockout end.
	 * @return string
	 */
	private static function lockout_message( int $until ): string {
		return sprintf(
			/* translators: %s: time, e.g. "20 mins" */
			__( '<strong>Error:</strong> Too many failed login attempts. Please try again in %s.', 'all-in-one-utilities' ),
			human_time_diff( time(), $until )
		);
	}

	/**
	 * Count a failed attempt, and lock the address out when it's one too
	 * many.
	 *
	 * @param string   $username Submitted username.
	 * @param WP_Error $error    Why it failed.
	 * @return void
	 */
	public function record_failure( $username, $error = null ): void {

		if ( $error instanceof WP_Error && ! array_intersect( $error->get_error_codes(), self::COUNTED_CODES ) ) {
			return;
		}

		$ip = Ip::current();

		if ( '' === $ip || self::is_allowlisted( $ip ) || self::locked_until( $ip ) ) {
			return;
		}

		$entries = self::entries();
		$entry   = $entries[ $ip ] ?? array(
			'f'     => array(),
			'l'     => array(),
			'until' => 0,
			'user'  => '',
		);
		$now     = time();

		$entry['f'][]  = $now;
		$entry['user'] = substr( sanitize_user( (string) $username ), 0, 60 );

		if ( count( $entry['f'] ) >= self::max_attempts() ) {

			$entry['l'][] = $now;
			$entry['f']   = array();
			$long         = count( $entry['l'] ) >= max( 1, (int) self::setting( 'max_lockouts', 4 ) );
			$length       = $long
				? max( 1, (int) self::setting( 'long_lockout_hours', 24 ) ) * HOUR_IN_SECONDS
				: max( 1, (int) self::setting( 'lockout_minutes', 20 ) ) * MINUTE_IN_SECONDS;

			$entry['until'] = $now + $length;

			/**
			 * Fires when an address is locked out of logging in.
			 *
			 * @param string $ip       The address.
			 * @param string $username The last username it tried.
			 * @param int    $until    When the lockout ends.
			 * @param bool   $long     Whether this is the longer lockout.
			 */
			do_action( 'aiou_login_lockout', $ip, $entry['user'], $entry['until'], $long );
		}

		$entries[ $ip ] = $entry;

		self::save( $entries );
	}

	/**
	 * A successful login clears that address's failed attempts (its
	 * lockout history stays, so repeated lockouts still add up).
	 *
	 * @return void
	 */
	public function clear_failures(): void {

		$ip      = Ip::current();
		$entries = self::entries();

		if ( empty( $entries[ $ip ]['f'] ) ) {
			return;
		}

		$entries[ $ip ]['f'] = array();

		self::save( $entries );
	}

	/**
	 * The current lockouts, newest first.
	 *
	 * @return array<string,array{until:int,user:string,lockouts:int}>
	 */
	public static function lockouts(): array {

		$now  = time();
		$list = array();

		foreach ( self::entries() as $ip => $entry ) {
			if ( $entry['until'] > $now ) {
				$list[ $ip ] = array(
					'until'    => $entry['until'],
					'user'     => $entry['user'],
					'lockouts' => count( $entry['l'] ),
				);
			}
		}

		uasort(
			$list,
			static function ( array $a, array $b ): int {
				return $b['until'] <=> $a['until'];
			}
		);

		return $list;
	}

	/**
	 * Unlock one address, or all of them (admin-post).
	 *
	 * @return void
	 */
	public function handle_unlock(): void {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'all-in-one-utilities' ), 403 );
		}

		check_admin_referer( self::UNLOCK_ACTION );

		$ip      = isset( $_GET['ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ip'] ) ) : '';
		$entries = self::entries();

		if ( '' === $ip ) {
			$entries = array();
		} else {
			unset( $entries[ $ip ] );
		}

		self::save( $entries );

		set_transient(
			'aiou_settings_notice_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => '' === $ip
					? __( 'All lockouts were cleared.', 'all-in-one-utilities' )
					/* translators: %s: IP address */
					: sprintf( __( '%s was unlocked.', 'all-in-one-utilities' ), $ip ),
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( admin_url( 'admin.php?page=aiou-settings&tab=security' ) );
		exit;
	}

	/**
	 * The lockouts table on the settings section.
	 *
	 * @return void
	 */
	public static function render_lockouts(): void {

		$lockouts = self::lockouts();
		$unlock   = static function ( string $ip ): string {
			$args = array(
				'action' => self::UNLOCK_ACTION,
				'ip'     => $ip,
			);
			return wp_nonce_url( add_query_arg( array_filter( $args ), admin_url( 'admin-post.php' ) ), self::UNLOCK_ACTION );
		};

		if ( defined( 'AIOU_DISABLE_LOGIN_LIMITS' ) && AIOU_DISABLE_LOGIN_LIMITS ) {
			echo '<p class="aiou-field-description">' . esc_html__( 'Switched off by AIOU_DISABLE_LOGIN_LIMITS in wp-config.php.', 'all-in-one-utilities' ) . '</p>';
		}

		if ( ! $lockouts ) {
			echo '<p class="aiou-lockouts-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' . esc_html__( 'No addresses are locked out right now.', 'all-in-one-utilities' ) . '</p>';
			return;
		}

		$long_after = max( 1, (int) self::setting( 'max_lockouts', 4 ) );
		?>
		<div class="aiou-lockouts">
			<div class="aiou-lockouts__bar">
				<span class="aiou-lockouts__count">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of locked-out addresses */
							_n( '%d address locked out', '%d addresses locked out', count( $lockouts ), 'all-in-one-utilities' ),
							count( $lockouts )
						)
					);
					?>
				</span>
				<?php if ( count( $lockouts ) > 1 ) : ?>
					<a class="button aiou-lockouts__unlock-all" href="<?php echo esc_url( $unlock( '' ) ); ?>"><?php esc_html_e( 'Unlock all', 'all-in-one-utilities' ); ?></a>
				<?php endif; ?>
			</div>

			<div class="aiou-lockouts__scroll">
				<table class="aiou-lockouts__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'IP address', 'all-in-one-utilities' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last username tried', 'all-in-one-utilities' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Locked out for', 'all-in-one-utilities' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Lockouts today', 'all-in-one-utilities' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'all-in-one-utilities' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $lockouts as $ip => $lockout ) : ?>
							<tr>
								<td><code class="aiou-lockouts__ip"><?php echo esc_html( (string) $ip ); ?></code></td>
								<td>
									<?php if ( '' !== $lockout['user'] ) : ?>
										<span class="aiou-lockouts__user"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php echo esc_html( $lockout['user'] ); ?></span>
									<?php else : ?>
										<span class="aiou-lockouts__muted">&mdash;</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="aiou-lockouts__time"><span class="dashicons dashicons-clock" aria-hidden="true"></span><?php echo esc_html( human_time_diff( time(), $lockout['until'] ) ); ?></span>
									<span class="aiou-lockouts__until">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: time the lockout ends */
												__( 'until %s', 'all-in-one-utilities' ),
												wp_date( (string) get_option( 'time_format' ), $lockout['until'] )
											)
										);
										?>
									</span>
								</td>
								<td>
									<?php echo esc_html( number_format_i18n( $lockout['lockouts'] ) ); ?>
									<?php if ( $lockout['lockouts'] >= $long_after ) : ?>
										<span class="aiou-lockouts__tag"><?php esc_html_e( 'Long lockout', 'all-in-one-utilities' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="aiou-lockouts__action">
									<a class="button aiou-lockouts__unlock" href="<?php echo esc_url( $unlock( (string) $ip ) ); ?>">
										<span class="dashicons dashicons-unlock" aria-hidden="true"></span><?php esc_html_e( 'Unlock', 'all-in-one-utilities' ); ?>
										<span class="screen-reader-text"><?php echo esc_html( (string) $ip ); ?></span>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}
