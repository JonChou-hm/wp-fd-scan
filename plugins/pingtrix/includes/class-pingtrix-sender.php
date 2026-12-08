<?php
/**
 * Delivery: queue, background sending, one retry and logging.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collects notifications during a request and sends them after the response,
 * so forms and checkout are not slowed down by the messenger APIs.
 */
class Pingtrix_Sender {

	const CRON_HOOK = 'pingtrix_send';

	/** Seconds before the single retry. */
	const RETRY_DELAY = 60;

	/**
	 * Jobs collected during this request.
	 *
	 * @var array
	 */
	private static $queue = array();

	/**
	 * Job being delivered right now (null outside run()).
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Job being delivered right now, for request filters that need the event and its context.
	 *
	 * @return array|null
	 */
	public static function current() {
		return self::$current;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
	}

	/**
	 * Channel classes by key.
	 *
	 * @return array
	 */
	public static function channels() {
		return array(
			'telegram' => 'Pingtrix_Telegram',
			'max'      => 'Pingtrix_Max',
		);
	}

	/**
	 * Keys of the channels that are enabled and configured.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	public static function ready_channels( array $s ) {
		$ready = array();
		foreach ( self::channels() as $key => $class ) {
			if ( $class::ready( $s ) ) {
				$ready[] = $key;
			}
		}
		return $ready;
	}

	/**
	 * Whether an event is turned on and at least one channel can deliver it.
	 *
	 * @param string $event Event key.
	 * @return bool
	 */
	public static function wanted( $event ) {
		$s = Pingtrix_Settings::get();
		return ! empty( $s['events'][ $event ]['on'] ) && array() !== self::ready_channels( $s );
	}

	/**
	 * Queues a notification. The message is built when it is sent.
	 *
	 * @param string $event   Event key.
	 * @param array  $context Event data (IDs or captured form fields).
	 */
	public static function push( $event, array $context ) {
		if ( ! self::wanted( $event ) ) {
			return;
		}
		self::$queue[] = array(
			'id'      => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'pingtrix', true ),
			'event'   => $event,
			'context' => $context,
			'attempt' => 1,
		);
	}

	/**
	 * Jobs waiting in this request (used by tests).
	 *
	 * @return array
	 */
	public static function queued() {
		return self::$queue;
	}

	/**
	 * Runs on shutdown: hands the jobs to WP-Cron (background) or sends them right away.
	 */
	public static function flush() {
		if ( array() === self::$queue ) {
			return;
		}
		$jobs        = self::$queue;
		self::$queue = array();
		$s           = Pingtrix_Settings::get();
		$scheduled   = false;
		foreach ( $jobs as $job ) {
			if ( 'background' === $s['delivery'] && true === wp_schedule_single_event( time(), self::CRON_HOOK, array( $job ) ) ) {
				$scheduled = true;
				continue;
			}
			self::run( $job );
		}
		if ( $scheduled && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) && ! wp_doing_cron() && function_exists( 'spawn_cron' ) ) {
			// Non-blocking loopback request that runs the job now instead of on the next page view.
			spawn_cron();
		}
	}

	/**
	 * Sends one job to its channels, retries once on failure and logs the result.
	 *
	 * @param array $job Job.
	 */
	public static function run( $job ) {
		if ( ! is_array( $job ) || empty( $job['event'] ) ) {
			return;
		}
		$s     = Pingtrix_Settings::get();
		$event = (string) $job['event'];
		$text  = Pingtrix_Events::text( $event, isset( $job['context'] ) ? (array) $job['context'] : array(), $s );
		if ( '' === $text ) {
			return;
		}
		$attempt  = isset( $job['attempt'] ) ? (int) $job['attempt'] : 1;
		$targets  = isset( $job['channels'] ) ? (array) $job['channels'] : self::ready_channels( $s );
		$channels = self::channels();
		$failed   = array();
		self::$current = $job;
		foreach ( $targets as $key ) {
			if ( ! isset( $channels[ $key ] ) || ! $channels[ $key ]::ready( $s ) ) {
				continue;
			}
			/**
			 * Settings used for each delivery of an event through a channel. One entry per message:
			 * return several to notify more recipients, or change the recipient for this event.
			 *
			 * @param array[] $deliveries Settings arrays (default: the saved settings).
			 * @param string  $key        Channel key (telegram, max).
			 * @param string  $event      Event key.
			 * @param array   $job        Queued job (event, context).
			 */
			$deliveries = (array) apply_filters( 'pingtrix_deliveries', array( $s ), $key, $event, $job );
			$sent  = 0;
			$tried = 0;
			$error = '';
			foreach ( $deliveries as $settings ) {
				if ( ! is_array( $settings ) || ! $channels[ $key ]::ready( $settings ) ) {
					continue;
				}
				++$tried;
				$result = $channels[ $key ]::send( $settings, $text );
				if ( true === $result ) {
					++$sent;
				} else {
					$error = is_wp_error( $result ) ? $result->get_error_message() : $error;
				}
			}
			if ( 0 === $tried ) {
				continue; // Nobody to notify through this channel for this event.
			}
			if ( $sent > 0 ) {
				// Delivered to at least one recipient: no retry, so the others do not get a duplicate.
				Pingtrix_Log::add( $event, $key, true, $sent < $tried ? $error : '', $attempt );
			} else {
				$failed[] = $key;
				Pingtrix_Log::add( $event, $key, false, $error, $attempt );
			}
		}
		self::$current = null;
		if ( $failed && $attempt < 2 ) {
			$job['attempt']  = $attempt + 1;
			$job['channels'] = $failed;
			wp_schedule_single_event( time() + self::RETRY_DELAY, self::CRON_HOOK, array( $job ) );
		}
	}

	/**
	 * Sends a test message right away (used by the settings page).
	 *
	 * @param string $channel Channel key.
	 * @return true|WP_Error
	 */
	public static function test( $channel ) {
		$channels = self::channels();
		if ( ! isset( $channels[ $channel ] ) ) {
			return new WP_Error( 'pingtrix_channel', __( 'Unknown channel.', 'pingtrix' ) );
		}
		$s = Pingtrix_Settings::get();
		// The test works even when the channel switch is off, but credentials are required.
		$s[ $channel . '_enabled' ] = 1;
		if ( ! $channels[ $channel ]::ready( $s ) ) {
			return new WP_Error( 'pingtrix_settings', __( 'Enter and save the bot token and the recipient ID first.', 'pingtrix' ) );
		}
		$text = sprintf(
			/* translators: %s: site name. */
			__( "✅ Pingtrix test message\nNotifications from %s will arrive here.", 'pingtrix' ),
			html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' )
		);
		$result = $channels[ $channel ]::send( $s, $text );
		Pingtrix_Log::add( 'test', $channel, true === $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	}
}
