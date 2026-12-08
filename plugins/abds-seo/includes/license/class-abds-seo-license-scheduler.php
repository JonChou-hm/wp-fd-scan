<?php
/**
 * Re-validates the stored license once a day, off any visitor or admin
 * request.
 *
 * A recurring Action Scheduler job calls the server's /validate and, ONLY on a
 * definitive answer, refreshes the cached status (and its checked_at stamp). A
 * transport failure is deliberately left to expire nothing: the last
 * known-good status stays put so the grace period (#80) can measure age from
 * the last SUCCESSFUL check, never punishing the site for the server being
 * briefly unreachable.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daily background license validation.
 */
class ABDS_SEO_License_Scheduler {

	/**
	 * Recurring check hook.
	 */
	const HOOK = 'abds_seo_license_check';

	/**
	 * Action Scheduler group.
	 */
	const GROUP = 'abds-seo';

	/**
	 * How often the license is re-validated.
	 */
	const INTERVAL = DAY_IN_SECONDS;

	/**
	 * Store.
	 *
	 * @var ABDS_SEO_License_Store
	 */
	protected $store;

	/**
	 * Client.
	 *
	 * @var ABDS_SEO_License_Client
	 */
	protected $client;

	/**
	 * Constructor.
	 *
	 * @param ABDS_SEO_License_Store|null  $store  Store.
	 * @param ABDS_SEO_License_Client|null $client Client.
	 */
	public function __construct( ?ABDS_SEO_License_Store $store = null, ?ABDS_SEO_License_Client $client = null ) {
		$this->store  = $store ?? new ABDS_SEO_License_Store();
		$this->client = $client ?? new ABDS_SEO_License_Client( $this->store );
	}

	/**
	 * Registers the recurring job and its handler.
	 *
	 * @param ABDS_SEO_Loader $loader Hook loader.
	 */
	public function register_hooks( ABDS_SEO_Loader $loader ): void {
		$loader->add_action( self::HOOK, $this, 'run' );
		$loader->add_action( 'init', $this, 'schedule' );
	}

	/**
	 * Ensures the recurring check is scheduled.
	 */
	public function schedule(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			return;
		}

		as_schedule_recurring_action( time() + self::INTERVAL, self::INTERVAL, self::HOOK, array(), self::GROUP );
	}

	/**
	 * Runs one validation pass.
	 */
	public function run(): void {
		if ( ! $this->store->has_key() ) {
			return;
		}

		$verdict = $this->client->validate();

		// Only a definitive answer updates the cached status; a transport
		// failure leaves the last known-good status (and its age) alone.
		if ( empty( $verdict['transport_error'] ) ) {
			$this->store->cache_verdict( $verdict );
		}
	}

	/**
	 * Removes the recurring schedule (deactivation cleanup).
	 */
	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}
}
