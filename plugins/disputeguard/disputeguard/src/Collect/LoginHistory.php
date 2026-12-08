<?php
/**
 * Customer login tracking.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Collect;

use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Events\EventFactory;
use DisputeGuard\WooCommerce\Events\EventQueue;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\RequestContext;

defined( 'ABSPATH' ) || exit;

/**
 * Records customer logins (last 25 kept in user meta for runtime evidence) and account creation.
 */
class LoginHistory {

	const META_KEY    = '_disputeguard_login_history';
	const MAX_ENTRIES = 25;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Event queue.
	 *
	 * @var EventQueue|null
	 */
	private $events;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param EventQueue|null $events   Event queue (null when only reading history).
	 */
	public function __construct( Settings $settings, ?EventQueue $events = null ) {
		$this->settings = $settings;
		$this->events   = $events;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'woocommerce_created_customer', array( $this, 'on_customer_created' ), 10, 1 );
	}

	/**
	 * Hook: wp_login.
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       User.
	 */
	public function on_login( $user_login, $user = null ): void {
		if ( ! $user instanceof \WP_User || ! $this->settings->is_connected() || ! $this->settings->enabled( Settings::TOGGLE_LOGIN_TRACKING ) ) {
			return;
		}

		// Staff logins are not customer evidence.
		$track = ! user_can( $user, Config::CAPABILITY ) && ! user_can( $user, 'edit_posts' );

		/**
		 * Filters whether a login is tracked.
		 *
		 * @param bool     $track Whether to track.
		 * @param \WP_User $user  User.
		 */
		if ( ! apply_filters( 'disputeguard_track_login', $track, $user ) ) {
			return;
		}

		/**
		 * Filters the login method recorded (password, sso, magic_link).
		 *
		 * @param string   $method Method.
		 * @param \WP_User $user   User.
		 */
		$method = (string) apply_filters( 'disputeguard_login_method', 'password', $user );

		$entry = array(
			't'         => time(),
			'ip'        => RequestContext::ip(),
			'ua'        => RequestContext::user_agent(),
			'device_id' => $this->settings->enabled( Settings::TOGGLE_DEVICE_DATA ) ? RequestContext::device_id() : null,
			'method'    => $method,
		);

		$this->append( (int) $user->ID, $entry );

		if ( null !== $this->events ) {
			$this->events->record( EventFactory::login( (int) $user->ID, (string) $user->user_email, $entry ) );
		}
	}

	/**
	 * Hook: woocommerce_created_customer.
	 *
	 * @param int $customer_id New user id.
	 */
	public function on_customer_created( $customer_id ): void {
		if ( null === $this->events || ! $this->settings->is_connected() ) {
			return;
		}
		$user = get_userdata( (int) $customer_id );
		if ( ! $user ) {
			return;
		}

		$device = $this->settings->enabled( Settings::TOGGLE_DEVICE_DATA );
		$this->events->record(
			EventFactory::account_created(
				(int) $user->ID,
				(string) $user->user_email,
				(string) $user->user_login,
				(string) $user->user_registered,
				array(
					'ip'         => $device ? RequestContext::ip() : null,
					'user_agent' => $device ? RequestContext::user_agent() : null,
					'device_id'  => $device ? RequestContext::device_id() : null,
				)
			)
		);
	}

	/**
	 * Login history for a user, newest first.
	 *
	 * @param int $user_id User id.
	 * @return array<int, array<string, mixed>>
	 */
	public function get( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		$history = get_user_meta( $user_id, self::META_KEY, true );
		return is_array( $history ) ? array_values( array_filter( $history, 'is_array' ) ) : array();
	}

	/**
	 * Prepend an entry, keeping the most recent MAX_ENTRIES.
	 *
	 * @param int                  $user_id User id.
	 * @param array<string, mixed> $entry   Entry.
	 * @return array<int, array<string, mixed>>
	 */
	public function append( int $user_id, array $entry ): array {
		$history = $this->get( $user_id );
		array_unshift( $history, $entry );
		$history = array_slice( $history, 0, self::MAX_ENTRIES );
		update_user_meta( $user_id, self::META_KEY, $history );
		return $history;
	}

	/**
	 * Delete a user's login history.
	 *
	 * @param int $user_id User id.
	 */
	public function erase( int $user_id ): bool {
		return (bool) delete_user_meta( $user_id, self::META_KEY );
	}
}
