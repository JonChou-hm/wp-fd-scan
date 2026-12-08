<?php
/**
 * Subscribers → Resend contacts. WordPress decides, Resend copies, with
 * one exception: an unsubscribe made at Resend comes back first, and wins.
 *
 *   active        contact in the General segment, unsubscribed: false
 *   unsubscribed  if the contact exists at Resend, unsubscribed: true.
 *   bounced       Never created just to say no.
 *   pending       never sent to Resend: they have not said yes yet.
 *   deleted       contact deleted at Resend, at once (privacy).
 *
 * A contact in the segment that WordPress does not know is taken out of
 * the segment, never deleted: it may be something the owner added by hand.
 * Every Broadcast goes to the segment, so the segment is what must match.
 *
 * first_name and last_name are the same two fields on both sides. Active
 * contacts also carry the reader's unsubscribe key (owldraft_newsletter_key), which
 * the newsletter footer links to; see Owldraft_Newsletter_Subscribers::key().
 *
 * The one way back from an unsubscribe is the reader's own: a confirmed
 * subscribe link, or "Subscribe again" while signed in. Owldraft_Newsletter_Login calls
 * consent() first, and the push that follows tells Resend unsubscribed:false
 * instead of letting Resend's old unsubscribe win.
 *
 * push() applies the same rules to one subscriber, right after they are
 * added or changed. An import is too big for that: its new ids wait in a
 * queue, and drain() pushes them a batch at a time (the import screen calls
 * it until the queue is empty). run() is the full diff: the button on the
 * Subscribers screen today. Sending never calls either: it sends to whatever the
 * segment holds, and keeping the segment right is this class's job alone.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Sync {

	/** The last run's result, for the Subscribers screen. */
	const OPTION = 'owldraft_newsletter_sync';

	/** Subscriber ids waiting for push(): imports, so far. */
	const QUEUE = 'owldraft_newsletter_sync_queue';

	/** Stop after this many failed calls in a row: Resend is down or the key died. */
	const MAX_FAILS = 3;

	/** @var bool True while run() works: its own changes need no push. */
	private static $running = false;

	/** @var true|WP_Error|null The last push(), for the screen that caused it. */
	private static $pushed = null;

	/** @var array<string,true> Emails whose reader just said yes again, this request. */
	private static $consented = array();

	public function __construct() {
		add_action( 'owldraft_newsletter_subscriber_saved', array( __CLASS__, 'push' ), 10, 2 );
		add_action( 'owldraft_newsletter_subscriber_deleted', array( __CLASS__, 'forget' ) );
		add_action( 'owldraft_newsletter_subscribers_imported', array( __CLASS__, 'enqueue' ) );
	}

	/** @return bool Resend is connected and set up, so there is somewhere to sync to. */
	public static function ready() {
		return '' !== Owldraft_Newsletter_Resend::key() && Owldraft_Newsletter_Setup::is_done();
	}

	/** The reader at this address just said yes themselves: their next push overrides an unsubscribe at Resend. */
	public static function consent( $email ) {
		self::$consented[ strtolower( $email ) ] = true;
	}

	/**
	 * Make a change without pushing it: it came from Resend, which has it
	 * already. The webhook uses this, so an event never echoes back.
	 *
	 * @return mixed What $change returns.
	 */
	public static function quietly( callable $change ) {
		$was           = self::$running;
		self::$running = true;

		try {
			return $change();
		} finally {
			self::$running = $was;
		}
	}

	/** @return true|WP_Error|null What the last push() in this request did; null if none ran. */
	public static function pushed() {
		return self::$pushed;
	}

	/**
	 * One subscriber → Resend, by the rules at the top. Two or three calls.
	 *
	 * @param object   $row     A subscriber row.
	 * @param string[] $changed What changed: field names, or created.
	 * @return true|WP_Error|null Null when there is nothing to sync to.
	 */
	public static function push( $row, $changed = array() ) {
		if ( self::$running || ! self::ready() || ! $row ) {
			return null;
		}

		$segment = Owldraft_Newsletter_Setup::segment_id();
		$contact = Owldraft_Newsletter_Resend::contact( $row->email );
		$names   = self::fields( $row );

		if ( is_wp_error( $contact ) ) {
			return self::$pushed = $contact;
		}

		$consent = isset( self::$consented[ strtolower( $row->email ) ] );

		// An unsubscribe made at Resend wins over WordPress, unless the reader just said yes again.
		if ( 'active' === $row->status && $contact && ! empty( $contact['unsubscribed'] ) && ! $consent ) {
			self::$running = true;
			Owldraft_Newsletter_Subscribers::set_status( $row->id, 'unsubscribed' );
			self::$running = false;
			$row->status   = 'unsubscribed';
		}

		if ( 'active' === $row->status ) {
			if ( ! $contact ) {
				$result = Owldraft_Newsletter_Resend::create_contact(
					$names + array(
						'email'        => $row->email,
						'unsubscribed' => false,
						'segments'     => array( array( 'id' => $segment ) ),
					)
				);
			} else {
				$result = Owldraft_Newsletter_Resend::update_contact( $row->email, $consent ? $names + array( 'unsubscribed' => false ) : $names );
				// Adding a member again is harmless at Resend.
				$result = is_wp_error( $result ) ? $result : Owldraft_Newsletter_Resend::add_to_segment( $row->email, $segment );
			}
		} elseif ( ! $contact ) {
			$result = true; // Not active and not at Resend: nothing to tell it.
		} elseif ( 'pending' === $row->status ) {
			$result = Owldraft_Newsletter_Resend::remove_from_segment( $row->email, $segment );
		} else {
			$result = Owldraft_Newsletter_Resend::update_contact( $row->email, self::fields( $row, false ) + array( 'unsubscribed' => true ) );
		}

		return self::$pushed = is_wp_error( $result ) ? $result : true;
	}

	/** @return int[] Subscriber ids waiting to be pushed. */
	public static function queue() {
		$queue = get_option( self::QUEUE, array() );

		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Queue subscribers for drain(). Before Setup there is nowhere to push
	 * to, and "Sync to Resend now" sends everyone afterwards anyway.
	 *
	 * @param int[] $ids
	 */
	public static function enqueue( array $ids ) {
		if ( $ids && self::ready() ) {
			update_option( self::QUEUE, array_values( array_unique( array_merge( self::queue(), array_map( 'intval', $ids ) ) ) ), false );
		}
	}

	/**
	 * Push queued subscribers for up to $seconds, then stop. A new contact
	 * is two calls, one after the other, so Resend's speed sets the pace:
	 * 0.4 to 1.2 s a call (2026-10-01), 1 to 2 people a second, well under
	 * its 10 calls a second. 500 take 5 to 10 minutes, over many calls of
	 * this. The GET before the create stays: Resend's create overwrites a
	 * contact that exists, unsubscribe included (tested 2026-10-01), and
	 * push() needs to see that unsubscribe first.
	 *
	 * A subscriber Resend refuses is dropped from the queue with the error
	 * (run() tries everyone again); a few failures in a row stop the batch.
	 *
	 * @return array{done:int,failed:int,left:int,errors:string[],stopped:bool,busy:bool}
	 */
	public static function drain( $seconds = 20 ) {
		$out = array(
			'done'    => 0,
			'failed'  => 0,
			'left'    => count( self::queue() ),
			'errors'  => array(),
			'stopped' => false,
			'busy'    => false,
		);

		// Two tabs draining at once would push the same people twice.
		if ( ! $out['left'] || ! add_option( 'owldraft_newsletter_sync_draining', time(), '', false ) ) {
			$since       = (int) get_option( 'owldraft_newsletter_sync_draining' );
			$out['busy'] = $out['left'] && $since > time() - $seconds - 60;
			if ( $out['left'] && ! $out['busy'] ) {
				delete_option( 'owldraft_newsletter_sync_draining' ); // Left over from a batch that died.
			}
			return $out;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $seconds + 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
		}

		$start = microtime( true );
		$fails = 0;
		$done  = array();

		// Taken off the queue as they go, so other ids queued meanwhile stay.
		$save = function () use ( &$done ) {
			update_option( self::QUEUE, array_values( array_diff( self::queue(), $done ) ), false );
		};

		foreach ( self::queue() as $id ) {
			if ( microtime( true ) - $start > $seconds || $fails >= self::MAX_FAILS ) {
				break;
			}

			$row    = Owldraft_Newsletter_Subscribers::get( $id );
			$result = $row ? self::push( $row, array( 'created' ) ) : true;

			if ( is_wp_error( $result ) && 'owldraft_newsletter_resend_http_429' === $result->get_error_code() ) {
				sleep( 1 ); // Too fast: this one again next time.
				continue;
			}

			$done[] = $id;

			if ( is_wp_error( $result ) ) {
				++$fails;
				++$out['failed'];
				$out['errors'][] = $row->email . ': ' . $result->get_error_message();
			} else {
				$fails = 0;
				++$out['done'];
			}

			if ( 0 === count( $done ) % 20 ) {
				$save();
			}
		}

		$save();
		delete_option( 'owldraft_newsletter_sync_draining' );

		$out['left']    = count( self::queue() );
		$out['errors']  = array_slice( array_unique( $out['errors'] ), 0, 5 );
		$out['stopped'] = $fails >= self::MAX_FAILS;

		return $out;
	}

	/**
	 * What a contact holds besides its status: the names, and for a reader
	 * who gets emails, their unsubscribe key, once Setup made its property.
	 *
	 * @return array
	 */
	private static function fields( $row, $key = true ) {
		$fields = array(
			'first_name' => $row->first_name,
			'last_name'  => $row->last_name,
		);

		if ( $key && Owldraft_Newsletter_Setup::has_key_property() ) {
			$fields['properties'] = array( Owldraft_Newsletter_Setup::KEY_PROPERTY => Owldraft_Newsletter_Subscribers::key( $row ) );
		}

		return $fields;
	}

	/** @return array|null time, counts, errors of the last run. */
	public static function last() {
		$last = get_option( self::OPTION );

		return is_array( $last ) ? $last : null;
	}

	/**
	 * @return array|WP_Error {
	 *     created, updated, joined, left, pulled: int
	 *     in_segment: int   active subscribers in the segment afterwards
	 *     strangers:  int   contacts at Resend that WordPress does not know
	 *     errors:     string[]
	 * }
	 */
	public static function run() {
		$segment = Owldraft_Newsletter_Setup::segment_id();

		if ( '' === Owldraft_Newsletter_Resend::key() ) {
			return new WP_Error( 'owldraft_newsletter_sync_no_key', __( 'Connect Resend first, in Newsletter → Setup.', 'owldraft-newsletter' ) );
		}

		if ( '' === $segment ) {
			return new WP_Error( 'owldraft_newsletter_sync_no_setup', __( 'Run setup first, in Newsletter → Setup → 3. Your list in Resend.', 'owldraft-newsletter' ) );
		}

		self::$running = true;

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
		}

		$contacts = Owldraft_Newsletter_Resend::contacts();
		$members  = is_wp_error( $contacts ) ? $contacts : Owldraft_Newsletter_Resend::contacts( $segment );

		if ( is_wp_error( $members ) ) {
			self::$running = false;
			return $members;
		}

		$remote = array();
		foreach ( $contacts as $contact ) {
			$remote[ strtolower( $contact['email'] ) ] = $contact;
		}

		$joined = array();
		foreach ( $members as $contact ) {
			$joined[ strtolower( $contact['email'] ) ] = true;
		}

		$rows = Owldraft_Newsletter_Subscribers::all();

		$done  = array_fill_keys( array( 'created', 'updated', 'joined', 'left', 'pulled', 'in_segment', 'strangers' ), 0 );
		$fails = 0;
		$errs  = array();
		$known = array();

		// One call; false when it failed. Stops the whole run after a few in a row.
		$call = function ( $result ) use ( &$fails, &$errs ) {
			if ( is_wp_error( $result ) ) {
				++$fails;
				$errs[] = $result->get_error_message();
				return false;
			}
			$fails = 0;
			usleep( 120000 ); // Resend allows 10 calls a second.
			return true;
		};

		foreach ( $rows as $row ) {
			if ( $fails >= self::MAX_FAILS ) {
				break;
			}

			$email           = $row->email;
			$known[ $email ] = true;
			$contact         = isset( $remote[ $email ] ) ? $remote[ $email ] : null;

			// An unsubscribe made at Resend wins over WordPress.
			if ( 'active' === $row->status && $contact && ! empty( $contact['unsubscribed'] ) ) {
				Owldraft_Newsletter_Subscribers::set_status( $row->id, 'unsubscribed' );
				$row->status = 'unsubscribed';
				++$done['pulled'];
			}

			if ( 'active' === $row->status ) {
				if ( ! $contact ) {
					$ok = $call(
						Owldraft_Newsletter_Resend::create_contact(
							self::fields( $row ) + array(
								'email'        => $email,
								'unsubscribed' => false,
								'segments'     => array( array( 'id' => $segment ) ),
							)
						)
					);
					$done['created']    += $ok ? 1 : 0;
					$done['in_segment'] += $ok ? 1 : 0;
					continue;
				}

				// Resend's contact list leaves out properties, so the key is
				// written every time: names that differ are counted as an update.
				$renamed = (string) $contact['first_name'] !== $row->first_name || (string) $contact['last_name'] !== $row->last_name;
				if ( $renamed || Owldraft_Newsletter_Setup::has_key_property() ) {
					$ok               = $call( Owldraft_Newsletter_Resend::update_contact( $email, self::fields( $row ) ) );
					$done['updated'] += $ok && $renamed ? 1 : 0;
				}

				if ( ! isset( $joined[ $email ] ) ) {
					if ( ! $call( Owldraft_Newsletter_Resend::add_to_segment( $email, $segment ) ) ) {
						continue;
					}
					++$done['joined'];
				}

				++$done['in_segment'];
				continue;
			}

			if ( 'pending' === $row->status ) {
				if ( isset( $joined[ $email ] ) ) {
					$done['left'] += $call( Owldraft_Newsletter_Resend::remove_from_segment( $email, $segment ) ) ? 1 : 0;
				}
				continue;
			}

			// Unsubscribed or bounced.
			if ( $contact && empty( $contact['unsubscribed'] ) ) {
				$done['updated'] += $call( Owldraft_Newsletter_Resend::update_contact( $email, array( 'unsubscribed' => true ) ) ) ? 1 : 0;
			}
		}

		// In the segment, unknown to WordPress: out of the segment.
		foreach ( array_keys( $joined ) as $email ) {
			if ( $fails < self::MAX_FAILS && ! isset( $known[ $email ] ) ) {
				$done['left'] += $call( Owldraft_Newsletter_Resend::remove_from_segment( $email, $segment ) ) ? 1 : 0;
			}
		}

		$done['strangers'] = count( array_diff_key( $remote, $known ) );
		$done['errors']    = array_slice( array_unique( $errs ), 0, 5 );
		$done['stopped']   = $fails >= self::MAX_FAILS;

		update_option( self::OPTION, array( 'time' => time() ) + $done, false );
		self::$running = false;

		if ( ! $done['stopped'] ) {
			delete_option( self::QUEUE ); // Everyone was just pushed.
		}

		return $done;
	}

	/** A subscriber deleted in WordPress is deleted at Resend too. */
	public static function forget( $row ) {
		if ( self::ready() ) {
			Owldraft_Newsletter_Resend::delete_contact( $row->email );
		}
	}
}
