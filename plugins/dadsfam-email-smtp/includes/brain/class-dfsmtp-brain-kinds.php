<?php
/**
 * DadsFam AI for email — what each email was, the old ones included.
 *
 * Since 2.2.0 every email is logged with who sent it and what kind of email
 * it is. Emails logged before that carry neither, so DadsFam AI's picture of
 * the site, and Ask's answers about older email, lumped them together as
 * "Other emails". This works them out, most certain first:
 *
 *  1. What WordPress, WooCommerce and this plugin call their own emails is
 *     known by heart ("[Site] Password Reset", "Your Site order is now
 *     complete", "[Site] SMTP delivery failure").
 *  2. The site's new emails teach it the old ones. The same kind of email
 *     has the same shape of subject ("[Site] New sign-in to your account",
 *     "Invoice INV-# from Site"), so every new email, logged with who sent
 *     it, names the older ones like it: any plugin, any language. It keeps
 *     learning: a kind of email sent again next week names all the older
 *     ones of its kind then.
 *  3. What is left is looked up in the code and translation files of the
 *     plugins and theme on the site, because the fixed words of a subject
 *     ("spam submissions blocked") are in the code of the plugin that sends
 *     it. Only a match in one plugin counts.
 *
 * Only the log's kind and source columns change, and only on emails that
 * had none. A row worked out this way is marked (its source starts
 * "learned:"), so all of it can be undone from the diary in one go.
 * Everything happens on this server; nothing is sent anywhere.
 *
 * Direct $wpdb reads and writes of this plugin's own log table.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 * @since   2.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out what older emails were.
 */
final class DFSMTP_Brain_Kinds {

	/** What has been learned, and how far the work has got (not autoloaded). */
	const OPT = 'dfsmtp_brain_kinds';

	/** The start of the source of a row whose kind was worked out, not seen. */
	const MARK = 'learned:';

	/** Version of what is stored. */
	const V = 1;

	/** Emails read per query. */
	const BATCH = 400;

	/** Emails with a known sender learned from (newest first). */
	const LEARN_FROM = 5000;

	/** Subject shapes kept. */
	const KEEP_SHAPES = 1500;

	/** Beginnings and endings of subjects kept. */
	const KEEP_KEYS = 400;

	/** Subjects looked up in code per round. */
	const NEEDLES = 40;

	/** Files larger than this are not read. */
	const FILE_MAX = 1572864;

	/** Files read per plugin at most. */
	const FILES_PER_PLACE = 6000;

	/** Folders inside a plugin that never hold its own email code. */
	const SKIP_DIRS = array( 'vendor', 'vendors', 'node_modules', '.git', '.svn', 'tests', 'test', 'assets', 'bower_components' );

	/** This plugin and its add-on: their emails are known by heart. */
	const OWN = array( 'dadsfam-email-smtp', 'dadsfam-smtp-pro' );

	// ── Recognising an email ─────────────────────────────────────────────────

	/**
	 * What WordPress, WooCommerce and this plugin call their emails, in
	 * English (the defaults). Each: pattern, kind, source.
	 *
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	private static function rules(): array {
		// "[Site name] " in front, as WordPress writes it ("[Site name]: " for WooCommerce).
		$p    = '(?:\[[^\]]*\]:?\s*)?';
		$self = 'dadsfam-email-smtp';
		$wp   = 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the source key the mailer records, not a name.
		$wc   = 'plugin:woocommerce';
		return array(
			// This plugin and its add-on.
			array( '/^\[DadsFam SMTP Test\]/i', 'test', $self ),
			array( '/^\[WooCommerce Test — /u', 'test', $self ),
			array( '/^\[[^\]]*\] SMTP delivery failure$/i', 'alert', $self ),
			array( '/^Your email this week — /u', 'letter', $self ),
			array( '/^\[[^\]]*\] Weekly email delivery report$/i', 'plugin:dadsfam-smtp-pro', 'plugin:dadsfam-smtp-pro' ),

			// WordPress.
			array( "/^{$p}Password Reset$/i", 'wp:password_reset', $wp ),
			array( "/^{$p}(?:New User Registration|Login Details|Your username and password(?: info)?)$/i", 'wp:new_user', $wp ),
			array( "/^{$p}(?:Password Changed|Email Changed|Email Change Request|(?:Network )?Admin Email Change(?:d| Request)|New Admin Email Address)$/i", 'wp:admin', $wp ),
			array( "/^{$p}(?:Please moderate|Comment|Pingback|Trackback): [\"“]/iu", 'wp:comment', $wp ),
			array( "/^{$p}(?:Your site has updated to WordPress |WordPress [\d.]+ is available|URGENT: Your site may be down|Background Update (?:Failed|Finished)$|Some (?:plugins|themes|plugins and themes) (?:were|have) (?:automatically updated|failed to update)$)/i", 'wp:updates', $wp ),
			array( "/^{$p}Your Site is Experiencing a Technical Issue$/i", 'wp:recovery', $wp ),
			array( "/^{$p}(?:(?:Confirm Action|Action Confirmed): |(?:Personal Data Export|Erasure Request Fulfilled)$)/i", 'wp:privacy', $wp ),

			// WooCommerce.
			array( "/^{$p}New (?:customer )?order[:\s]*(?:#|\()\s*[\w-]+/i", 'wc:new_order', $wc ),
			array( '/^Your .+ order (?:has been received!?|receipt from .+)$/i', 'wc:customer_processing_order', $wc ),
			array( '/^Your .+ order (?:is now complete|from .+ is complete)$/i', 'wc:customer_completed_order', $wc ),
			array( '/^(?:(?:Invoice|Details) for order #\S+ on .+|Your latest .+ invoice)$/i', 'wc:customer_invoice', $wc ),
			array( '/^Note added to your .+ order/i', 'wc:customer_note', $wc ),
			array( '/^Your .+ order #\S+ has been (?:partially )?refunded/i', 'wc:customer_refunded_order', $wc ),
			array( '/^Password Reset Request for /i', 'wc:customer_reset_password', $wc ),
			array( '/^Your .+ account has been created!?$/i', 'wc:customer_new_account', $wc ),
			array( '/^\[[^\]]*\]:?\s*Order #\S+ has been cancell?ed/i', 'wc:cancelled_order', $wc ),
			array( '/^Your .+ order #\S+ has been cancell?ed/i', 'wc:customer_cancelled_order', $wc ),
			array( '/^\[[^\]]*\]:?\s*Order #\S+ has failed/i', 'wc:failed_order', $wc ),
			array( '/^Your .+ order was unsuccessful/i', 'wc:customer_failed_order', $wc ),
		);
	}

	/**
	 * What an email is, by the built-in rules.
	 *
	 * @param string $subject Subject.
	 * @return array{kind:string,source:string}|null
	 */
	public static function by_rule( string $subject ): ?array {
		$subject = trim( $subject );
		if ( '' === $subject ) {
			return null;
		}
		foreach ( self::rules() as $r ) {
			if ( preg_match( $r[0], $subject ) ) {
				return array(
					'kind'   => $r[1],
					'source' => $r[2],
				);
			}
		}
		return null;
	}

	/**
	 * The shape of a subject: what stays the same between emails of one
	 * kind. Lower case, with the site's name, addresses, links and numbers
	 * (order numbers, dates, counts) replaced by a placeholder.
	 *
	 * @param string $subject Subject.
	 * @param string $site    Site name (defaults to this site's).
	 * @return string
	 */
	public static function shape( string $subject, ?string $site = null ): string {
		$s    = trim( $subject );
		$site = null === $site ? trim( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ) : trim( $site );
		if ( '' === $s ) {
			return '';
		}
		$s = (string) preg_replace( array( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', '#https?://\S+#i' ), array( '{email}', '{link}' ), $s );
		if ( mb_strlen( $site ) >= 3 ) {
			$s = str_ireplace( $site, '{site}', $s );
		}
		$s = (string) preg_replace( '/#?\d[\d,.\-:\/]*/', '#', $s );
		$s = mb_strtolower( $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * The words of a shape worth looking for in a plugin's code: the longest
	 * run of plain words between the parts that change ("new sign-in to your
	 * account" in "[{site}] new sign-in to your account"). Empty when no run
	 * is long enough to be telling.
	 *
	 * @param string $shape Shape.
	 * @return string
	 */
	public static function needle( string $shape ): string {
		$parts = preg_split( '/\{site\}|\{email\}|\{link\}|#|[\[\]()"“”«»|]|\s[\-–—:|]\s|:\s|[!?]\s/u', $shape );
		$best  = '';
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			$part = (string) preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $part );
			if ( mb_strlen( $part ) > mb_strlen( $best ) ) {
				$best = $part;
			}
		}
		$words = preg_split( '/\s+/u', $best );
		if ( ! is_array( $words ) || count( $words ) < 3 || mb_strlen( $best ) < 14 ) {
			return '';
		}
		return $best;
	}

	/**
	 * What an email is: by the rules, then by what the site's own emails
	 * taught, then by what its plugins' code says.
	 *
	 * @param string $subject Subject.
	 * @param array  $d       What has been learned (dictionary()).
	 * @return array{kind:string,source:string,how:string}|null
	 */
	public static function classify( string $subject, array $d ): ?array {
		$rule = self::by_rule( $subject );
		if ( $rule ) {
			$rule['how'] = 'rule';
			return $rule;
		}
		$shape = self::shape( $subject );
		if ( '' === $shape ) {
			return null;
		}
		if ( isset( $d['shapes'][ $shape ] ) ) {
			return self::unpack( (string) $d['shapes'][ $shape ], 'shape' );
		}
		$words = self::words( $shape );
		if ( count( $words ) >= 4 ) {
			$head = implode( ' ', array_slice( $words, 0, 3 ) );
			if ( isset( $d['heads'][ $head ] ) ) {
				return self::unpack( (string) $d['heads'][ $head ], 'head' );
			}
			$tail = implode( ' ', array_slice( $words, -3 ) );
			if ( isset( $d['tails'][ $tail ] ) ) {
				return self::unpack( (string) $d['tails'][ $tail ], 'tail' );
			}
		}
		$needle = self::needle( $shape );
		if ( '' !== $needle && ! empty( $d['code']['found'][ $needle ] ) ) {
			$source = (string) $d['code']['found'][ $needle ];
			return array(
				'kind'   => self::kind_of_source( $source ),
				'source' => $source,
				'how'    => 'code',
			);
		}
		return null;
	}

	/**
	 * The words of a shape: its parts with a letter or a digit in them, so
	 * an emoji or a dash never takes the place of a word.
	 *
	 * @param string $shape Shape.
	 * @return string[]
	 */
	public static function words( string $shape ): array {
		return array_values( array_filter( explode( ' ', $shape ), static fn( $t ) => (bool) preg_match( '/[\p{L}\p{N}]/u', $t ) ) );
	}

	/**
	 * "kind\nsource" back into its parts.
	 *
	 * @param string $packed Packed.
	 * @param string $how    How it was known.
	 * @return array{kind:string,source:string,how:string}
	 */
	private static function unpack( string $packed, string $how ): array {
		$parts = explode( "\n", $packed, 2 );
		return array(
			'kind'   => $parts[0],
			'source' => $parts[1] ?? 'wordpress',
			'how'    => $how,
		);
	}

	/**
	 * The kind of email a plugin, must-use plugin or theme sends, the way
	 * the mailer names it when it sees the email go.
	 *
	 * @param string $source plugin:slug, mu:name or theme:slug.
	 * @return string
	 */
	public static function kind_of_source( string $source ): string {
		if ( 0 === strpos( $source, 'plugin:' ) && in_array( substr( $source, 7 ), DFSMTP_Mailer::FORM_PLUGINS, true ) ) {
			return 'form:' . substr( $source, 7 );
		}
		return $source;
	}

	// ── Learning from the site's own emails ──────────────────────────────────

	/**
	 * What has been learned: subject shapes (and their beginnings and
	 * endings) of emails whose sender is known, and what the code search
	 * found. Rebuilt every few hours.
	 *
	 * @param bool $force Rebuild now.
	 * @return array
	 */
	public static function dictionary( bool $force = false ): array {
		$d = get_option( self::OPT, array() );
		$d = is_array( $d ) && self::V === ( $d['v'] ?? 0 ) ? $d : array( 'v' => self::V );
		if ( ! $force && ! empty( $d['at'] ) && time() - (int) $d['at'] < 6 * HOUR_IN_SECONDS ) {
			return $d;
		}
		$learned  = self::learn_shapes();
		$d        = array_merge( $d, $learned, array( 'at' => time() ) );
		$d['sig'] = self::signature( $d );
		update_option( self::OPT, $d, false );
		return $d;
	}

	/**
	 * Read the emails whose sender is known and learn their subjects.
	 *
	 * @return array{shapes:array,heads:array,tails:array}
	 */
	private static function learn_shapes(): array {
		global $wpdb;
		$out   = array(
			'shapes' => array(),
			'heads'  => array(),
			'tails'  => array(),
		);
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'kind', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return $out;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT subject, kind, source FROM {$table} WHERE kind <> '' AND kind <> 'other' AND source NOT LIKE %s ORDER BY id DESC LIMIT %d",
				$wpdb->esc_like( self::MARK ) . '%',
				self::LEARN_FROM
			)
		);
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		$site   = trim( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
		$shapes = array();
		$ends   = array(
			'heads' => array(),
			'tails' => array(),
		);
		foreach ( $rows as $row ) {
			$shape = self::shape( (string) $row->subject, $site );
			if ( '' === $shape ) {
				continue;
			}
			$label = (string) $row->kind . "\n" . ( '' !== (string) $row->source ? (string) $row->source : 'wordpress' ); // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the source key the mailer records.

			$shapes[ $shape ][ $label ] = ( $shapes[ $shape ][ $label ] ?? 0 ) + 1;

			$words = self::words( $shape );
			if ( count( $words ) >= 4 ) {
				foreach ( array(
					'heads' => implode( ' ', array_slice( $words, 0, 3 ) ),
					'tails' => implode( ' ', array_slice( $words, -3 ) ),
				) as $which => $key ) {
					$ends[ $which ][ $key ]['k'][ $label ] = ( $ends[ $which ][ $key ]['k'][ $label ] ?? 0 ) + 1;
					$ends[ $which ][ $key ]['s'][ $shape ] = true;
				}
			}
		}

		// A whole subject: twice from one sender (once is enough for a long,
		// telling one), and nine times in ten from that sender.
		$keep = array();
		foreach ( $shapes as $shape => $labels ) {
			arsort( $labels );
			$top   = (string) key( $labels );
			$n     = (int) current( $labels );
			$words = count( self::words( $shape ) );
			if ( $n >= ( $words >= 5 ? 1 : 2 ) && $n / array_sum( $labels ) >= 0.9 ) {
				$keep[ $shape ] = array( $top, $n );
			}
		}
		uasort( $keep, static fn( $a, $b ) => $b[1] <=> $a[1] );
		foreach ( array_slice( $keep, 0, self::KEEP_SHAPES, true ) as $shape => $v ) {
			$out['shapes'][ $shape ] = $v[0];
		}

		// A beginning or an ending: only when it varies after (or before) it,
		// at least three emails have it, every one of them from one sender,
		// and it says something by itself.
		foreach ( $ends as $which => $keys ) {
			$keep = array();
			foreach ( $keys as $key => $v ) {
				if ( 1 !== count( $v['k'] ) || count( $v['s'] ) < 2 || array_sum( $v['k'] ) < 3 || ! self::telling( (string) $key ) ) {
					continue;
				}
				$keep[ $key ] = array( (string) key( $v['k'] ), (int) array_sum( $v['k'] ) );
			}
			uasort( $keep, static fn( $a, $b ) => $b[1] <=> $a[1] );
			foreach ( array_slice( $keep, 0, self::KEEP_KEYS, true ) as $key => $v ) {
				$out[ $which ][ $key ] = $v[0];
			}
		}
		return $out;
	}

	/**
	 * Whether a few words say enough by themselves: two real words and
	 * eight letters once the parts that change are taken out.
	 *
	 * @param string $words Words.
	 * @return bool
	 */
	private static function telling( string $words ): bool {
		$plain = trim( (string) preg_replace( '/\{site\}|\{email\}|\{link\}|#|[^\p{L}\s]+/u', ' ', $words ) );
		$real  = array_filter( preg_split( '/\s+/u', $plain ), static fn( $w ) => mb_strlen( $w ) >= 2 );
		return count( $real ) >= 2 && mb_strlen( (string) preg_replace( '/\s+/u', '', $plain ) ) >= 8;
	}

	/**
	 * A fingerprint of what is known, so a finished pass runs again when
	 * there is something new to apply.
	 *
	 * @param array $d Dictionary.
	 * @return string
	 */
	private static function signature( array $d ): string {
		return md5(
			(string) wp_json_encode(
				array(
					array_keys( (array) ( $d['shapes'] ?? array() ) ),
					array_keys( (array) ( $d['heads'] ?? array() ) ),
					array_keys( (array) ( $d['tails'] ?? array() ) ),
					array_keys( array_filter( (array) ( $d['code']['found'] ?? array() ) ) ),
				)
			)
		);
	}

	// ── Working through the older emails ─────────────────────────────────────

	/**
	 * Work out what older emails were, for a few seconds at a time. Called
	 * every hour, and when the DadsFam AI screen first opens.
	 *
	 * @param float $seconds Time to spend.
	 * @return array{labelled:int,by:array<string,int>,done:bool} This run.
	 */
	public static function learn_old( float $seconds = 2.0 ): array {
		$until = microtime( true ) + max( 0.2, $seconds );
		$run   = array(
			'labelled' => 0,
			'by'       => array(),
			'done'     => false,
		);
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$cols  = DFSMTP_Brain_Pulse::columns( $table );
		if ( ! in_array( 'kind', $cols, true ) || ! in_array( 'source', $cols, true ) ) {
			$run['done'] = true;
			return $run;
		}

		$d = self::dictionary();
		self::walk( $d, $until, $run );

		// What the site's emails could not name: look in the code that sends them.
		if ( ! empty( $d['pass']['done'] ) && microtime( true ) < $until ) {
			$found = self::search_code( $d, $until );
			if ( $found > 0 ) {
				$d['sig'] = self::signature( $d );
				self::save( $d );
				self::walk( $d, $until, $run, true );
			}
		}
		$run['done'] = ! empty( $d['pass']['done'] ) && empty( $d['code']['queue'] );
		self::save( $d );

		if ( $run['labelled'] > 0 ) {
			self::note( $d );
			DFSMTP_Brain_Pulse::forget(); // What the site sends just got clearer.
		}
		return $run;
	}

	/**
	 * One pass through the emails that have no kind, newest first. A
	 * finished pass runs again when something new has been learned, at
	 * most once an hour unless asked to run now.
	 *
	 * @param array $d     Dictionary (pass progress updated).
	 * @param float $until Stop by.
	 * @param array $run   This run (updated).
	 * @param bool  $now   Start again now if there is something new.
	 */
	private static function walk( array &$d, float $until, array &$run, bool $now = false ): void {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$pass  = (array) ( $d['pass'] ?? array() );
		$sig   = (string) ( $d['sig'] ?? '' );

		if ( ! empty( $pass['done'] ) ) {
			if ( ( $pass['sig'] ?? '' ) === $sig ) {
				return; // Nothing new since the last pass.
			}
			if ( ! $now && time() - (int) ( $pass['at'] ?? 0 ) < HOUR_IN_SECONDS ) {
				return; // Something new, but the last pass was under an hour ago.
			}
		}
		if ( empty( $pass ) || ! empty( $pass['done'] ) ) {
			$pass = array(
				'at'       => time(),
				'sig'      => $sig,
				'cursor'   => 0,
				'read'     => 0,
				'labelled' => 0,
				'unknown'  => array(),
				'done'     => false,
			);
		}

		while ( microtime( true ) < $until ) {
			$cursor = (int) $pass['cursor'];
			$rows   = 0 === $cursor
				? $wpdb->get_results( $wpdb->prepare( "SELECT id, subject, provider FROM {$table} WHERE kind = '' ORDER BY id DESC LIMIT %d", self::BATCH ) )
				: $wpdb->get_results( $wpdb->prepare( "SELECT id, subject, provider FROM {$table} WHERE kind = '' AND id < %d ORDER BY id DESC LIMIT %d", $cursor, self::BATCH ) );
			if ( ! is_array( $rows ) || empty( $rows ) ) {
				$pass['done']    = true;
				$pass['done_at'] = time();
				break;
			}
			$groups = array();
			foreach ( $rows as $row ) {
				$pass['cursor'] = (int) $row->id;
				++$pass['read'];
				// WooCommerce's own id is in the provider label already.
				if ( 0 === strpos( (string) $row->provider, 'woocommerce/' ) ) {
					continue;
				}
				$c = self::classify( (string) $row->subject, $d );
				if ( null === $c ) {
					$needle = self::needle( self::shape( (string) $row->subject ) );
					if ( '' !== $needle ) {
						$pass['unknown'][ $needle ] = (int) ( $pass['unknown'][ $needle ] ?? 0 ) + 1;
					}
					continue;
				}
				$groups[ $c['kind'] . "\n" . $c['source'] ][] = (int) $row->id;
			}
			foreach ( $groups as $key => $ids ) {
				$parts = explode( "\n", $key, 2 );
				$n     = self::label_rows( $ids, $parts[0], $parts[1] );

				$run['labelled']       += $n;
				$run['by'][ $parts[0] ] = (int) ( $run['by'][ $parts[0] ] ?? 0 ) + $n;
				$pass['labelled']      += $n;
			}
			if ( count( (array) $pass['unknown'] ) > 4 * self::NEEDLES ) {
				arsort( $pass['unknown'] );
				$pass['unknown'] = array_slice( (array) $pass['unknown'], 0, 2 * self::NEEDLES, true );
			}
		}
		$d['pass'] = $pass;
	}

	/**
	 * Give emails their kind, marked as worked out.
	 *
	 * @param int[]  $ids    Log rows.
	 * @param string $kind   Kind.
	 * @param string $source Sender.
	 * @return int Rows changed.
	 */
	private static function label_rows( array $ids, string $kind, string $source ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders built from the list of ids; the values are passed as one array.
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET kind = %s, source = %s WHERE kind = '' AND id IN ({$in})", array_merge( array( mb_substr( $kind, 0, 80 ), mb_substr( self::MARK . $source, 0, 80 ) ), $ids ) ) );
		return is_numeric( $n ) ? (int) $n : 0;
	}

	/**
	 * Save what has been learned and how far the work has got.
	 *
	 * @param array $d Dictionary.
	 */
	private static function save( array $d ): void {
		update_option( self::OPT, $d, false );
	}

	// ── Looking in the code that sends them ──────────────────────────────────

	/**
	 * Look for the subjects nothing else could name in the code and
	 * translation files of the plugins, must-use plugins and theme on this
	 * site. A few seconds at a time; picks up where it stopped.
	 *
	 * @param array $d     Dictionary (code results updated).
	 * @param float $until Stop by.
	 * @return int Subjects that were found in exactly one place.
	 */
	private static function search_code( array &$d, float $until ): int {
		$code = (array) ( $d['code'] ?? array() );
		$sig  = self::places_signature();
		if ( ( $code['sig'] ?? '' ) !== $sig ) {
			// Plugins were added, removed or updated since: look again.
			$code = array(
				'sig'   => $sig,
				'found' => array(),
			);
		}

		if ( empty( $code['queue'] ) ) {
			$unknown = (array) ( $d['pass']['unknown'] ?? array() );
			arsort( $unknown );
			$needles = array();
			foreach ( array_keys( $unknown ) as $needle ) {
				if ( ! array_key_exists( (string) $needle, (array) $code['found'] ) ) {
					$needles[] = (string) $needle;
				}
				if ( count( $needles ) >= self::NEEDLES ) {
					break;
				}
			}
			if ( empty( $needles ) ) {
				$d['code'] = $code;
				return 0;
			}
			$code['needles'] = $needles;
			$code['queue']   = self::places();
			$code['hits']    = array();
		}

		$lower = array_map( 'mb_strtolower', (array) $code['needles'] );
		while ( ! empty( $code['queue'] ) && microtime( true ) < $until ) {
			$place = (array) array_shift( $code['queue'] );
			$read  = self::read_place( $place, $lower, $until );
			foreach ( $read['found'] as $i ) {
				$code['hits'][ $i ][ (string) $place['source'] ] = true;
			}
			if ( ! $read['done'] ) {
				// Out of time inside this one: carry on from that file next time.
				$place['from'] = $read['next'];
				array_unshift( $code['queue'], $place );
				break;
			}
		}

		$found = 0;
		if ( empty( $code['queue'] ) ) {
			foreach ( (array) $code['needles'] as $i => $needle ) {
				$source                   = self::decide( array_keys( (array) ( $code['hits'][ $i ] ?? array() ) ) );
				$code['found'][ $needle ] = $source;
				if ( '' !== $source ) {
					++$found;
				}
			}
			unset( $code['needles'], $code['hits'] );
			$code['at'] = time();
		}
		$d['code'] = $code;
		return $found;
	}

	/**
	 * Which one place a subject belongs to. A plugin and its own add-on
	 * ("x" and "x-pro") count as the plugin; anything else found in more
	 * than one place could be either, so it is left alone.
	 *
	 * @param string[] $sources Places it was found.
	 * @return string The place, or "" when it is not certain.
	 */
	public static function decide( array $sources ): string {
		$sources = array_values( array_unique( array_map( 'strval', $sources ) ) );
		if ( 1 === count( $sources ) ) {
			return $sources[0];
		}
		if ( empty( $sources ) ) {
			return '';
		}
		usort( $sources, static fn( $a, $b ) => strlen( $a ) <=> strlen( $b ) );
		$base = $sources[0];
		foreach ( array_slice( $sources, 1 ) as $other ) {
			if ( 0 !== strpos( $other, $base . '-' ) ) {
				return '';
			}
		}
		return $base;
	}

	/**
	 * The plugins (installed, active or not), must-use plugins and themes
	 * to look in.
	 *
	 * @return array[] Each: source, path, lang.
	 */
	private static function places(): array {
		$out = array();
		if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$seen = array();
		foreach ( function_exists( 'get_plugins' ) ? array_keys( get_plugins() ) : array() as $file ) {
			$slug = (string) strtok( (string) $file, '/' );
			if ( isset( $seen[ $slug ] ) || in_array( $slug, self::OWN, true ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$dir           = WP_PLUGIN_DIR . '/' . $slug;
			$out[]         = array(
				'source' => 'plugin:' . $slug,
				'path'   => is_dir( $dir ) ? $dir : WP_PLUGIN_DIR . '/' . $file,
				'lang'   => 'plugins/' . preg_replace( '/\.php$/', '', $slug ),
			);
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			foreach ( (array) scandir( WPMU_PLUGIN_DIR ) as $name ) {
				$name = (string) $name;
				if ( '' === $name || '.' === $name[0] || ( ! is_dir( WPMU_PLUGIN_DIR . '/' . $name ) && '.php' !== substr( $name, -4 ) ) ) {
					continue;
				}
				$out[] = array(
					'source' => 'mu:' . $name,
					'path'   => WPMU_PLUGIN_DIR . '/' . $name,
					'lang'   => '',
				);
			}
		}
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $theme ) {
			$dir = get_theme_root( $theme ) . '/' . $theme;
			if ( is_dir( $dir ) ) {
				$out[] = array(
					'source' => 'theme:' . $theme,
					'path'   => $dir,
					'lang'   => 'themes/' . $theme,
				);
			}
		}
		return $out;
	}

	/**
	 * A fingerprint of what is installed, so the code is looked through
	 * again after a plugin is added, removed or updated.
	 *
	 * @return string
	 */
	private static function places_signature(): string {
		if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$what = array( get_stylesheet(), get_template(), determine_locale() );
		foreach ( function_exists( 'get_plugins' ) ? get_plugins() : array() as $file => $data ) {
			$what[] = $file . '@' . ( $data['Version'] ?? '' );
		}
		return md5( implode( '|', $what ) );
	}

	/**
	 * Read one place's code and translation files for the subjects, from
	 * where the last run stopped, and never past the time allowed.
	 *
	 * @param array    $place   source, path, lang, and from (the file to start at).
	 * @param string[] $needles Subjects, in lower case.
	 * @param float    $until   Stop by (microtime).
	 * @return array{found:int[],done:bool,next:int} Which were found; whether every file was read; where to carry on.
	 */
	private static function read_place( array $place, array $needles, float $until ): array {
		$files = array();
		$path  = (string) $place['path'];
		if ( is_file( $path ) ) {
			$files[] = $path;
		} elseif ( is_dir( $path ) ) {
			$files = self::files_in( $path );
		}
		// The site's translation of the plugin or theme, when it is not in English.
		$locale = determine_locale();
		if ( '' !== (string) $place['lang'] && 'en_US' !== $locale ) {
			foreach ( array( '.mo', '.l10n.php' ) as $ext ) {
				$file = WP_LANG_DIR . '/' . $place['lang'] . '-' . $locale . $ext;
				if ( is_file( $file ) ) {
					$files[] = $file;
				}
			}
		}

		$found = array();
		$left  = $needles;
		$count = count( $files );
		// Listing a big plugin's files can take most of the time on a slow
		// host: always read for a moment after it, so every run gets further.
		$until = max( $until, microtime( true ) + 0.5 );
		for ( $k = max( 0, (int) ( $place['from'] ?? 0 ) ); $k < $count; $k++ ) {
			if ( empty( $left ) ) {
				break;
			}
			if ( microtime( true ) > $until ) {
				return array(
					'found' => $found,
					'done'  => false,
					'next'  => $k,
				);
			}
			$file = $files[ $k ];
			$size = (int) filesize( $file );
			if ( $size <= 0 || $size > self::FILE_MAX || ! is_readable( $file ) ) {
				continue;
			}
			$text = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file on this server, read only.
			if ( ! is_string( $text ) || '' === $text ) {
				continue;
			}
			// 'You\'ve got mail' in code reads as "you've got mail".
			$text = strtolower( str_replace( array( "\\'", '\\"' ), array( "'", '"' ), $text ) );
			foreach ( $left as $i => $needle ) {
				if ( false !== strpos( $text, $needle ) ) {
					$found[] = (int) $i;
					unset( $left[ $i ] );
				}
			}
		}
		return array(
			'found' => $found,
			'done'  => true,
			'next'  => 0,
		);
	}

	/**
	 * The code and translation files in a folder, in a fixed order, leaving
	 * out folders that never hold a plugin's own email code.
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	private static function files_in( string $dir ): array {
		$out = array();
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveCallbackFilterIterator(
					new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO ),
					static function ( $file ) {
						if ( $file->isDir() ) {
							return ! in_array( strtolower( $file->getFilename() ), self::SKIP_DIRS, true ) && ! $file->isLink();
						}
						$name = strtolower( $file->getFilename() );
						return '.php' === substr( $name, -4 ) || '.mo' === substr( $name, -3 );
					}
				)
			);
			foreach ( $it as $file ) {
				$out[] = (string) $file->getPathname();
				if ( count( $out ) >= self::FILES_PER_PLACE ) {
					break;
				}
			}
		} catch ( Exception $e ) {
			unset( $e );
		}
		sort( $out );
		return $out;
	}

	// ── What it learned, for people ──────────────────────────────────────────

	/**
	 * Write in the diary what was worked out: a new entry at most once a
	 * day, otherwise the day's entry is brought up to date.
	 *
	 * @param array $d Dictionary.
	 */
	private static function note( array $d ): void {
		$by    = self::learned_by_kind();
		$known = (int) array_sum( $by );
		if ( $known <= 0 ) {
			return;
		}
		$left = self::unknown_count();
		$bits = array();
		foreach ( array_slice( $by, 0, 4, true ) as $kind => $n ) {
			$bits[] = self::count_phrase( (string) $kind, (int) $n );
		}
		$rest = $known - (int) array_sum( array_slice( $by, 0, 4, true ) );
		if ( $rest > 0 ) {
			/* translators: %s: number of emails. */
			$bits[] = sprintf( _n( '%s other', '%s others', $rest, 'dadsfam-email-smtp' ), number_format_i18n( $rest ) );
		}
		$message = sprintf(
			/* translators: 1: emails recognised, 2: emails looked at, 3: what they were. */
			__( 'Your log has emails from before I could see who sent each one. I recognised %1$s of %2$s: %3$s.', 'dadsfam-email-smtp' ),
			number_format_i18n( $known ),
			number_format_i18n( $known + $left ),
			implode( ', ', $bits )
		);
		if ( $left > 0 ) {
			$message .= ' ' . __( 'The rest I will name as soon as the same kind of email is sent again.', 'dadsfam-email-smtp' );
		}

		$entry = (int) ( $d['entry'] ?? 0 );
		foreach ( DFSMTP_Brain::diary() as $e ) {
			if ( $entry > 0 && (int) $e['id'] === $entry && empty( $e['undone'] ) && time() - (int) $e['at'] < DAY_IN_SECONDS ) {
				DFSMTP_Brain::update_diary(
					$entry,
					array(
						'message' => $message,
						'learned' => $known,
					)
				);
				return;
			}
		}
		$d['entry'] = DFSMTP_Brain::write_diary(
			array(
				'by'      => 'ai',
				'op'      => 'learn_kinds',
				'kind'    => 'kinds',
				'title'   => __( 'Worked out what your older emails were', 'dadsfam-email-smtp' ),
				'message' => $message,
				'learned' => $known,
			)
		);
		self::save( $d );
		DFSMTP_Brain::learn( 'kinds', 'applied' );
	}

	/**
	 * "15 password resets", "18 from DadsFam Login Security".
	 *
	 * @param string $kind Kind.
	 * @param int    $n    Number of emails.
	 * @return string
	 */
	public static function count_phrase( string $kind, int $n ): string {
		$family = (string) strtok( $kind, ':' );
		$name   = (string) substr( $kind, strlen( $family ) + 1 );
		if ( in_array( $family, array( 'plugin', 'form', 'theme', 'mu' ), true ) ) {
			$who = 'theme' === $family || 'mu' === $family ? DFSMTP_Brain_Pulse::label( $kind ) : DFSMTP_Brain_Pulse::plugin_name( $name );
			/* translators: 1: number of emails, 2: plugin or theme name. */
			return sprintf( _n( '%1$s from %2$s', '%1$s from %2$s', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ), $who );
		}
		$label = DFSMTP_Brain_Pulse::label( $kind );
		if ( preg_match( '/^[A-Z][a-z]/', $label ) && ! preg_match( '/^(?:DadsFam|WooCommerce|WordPress)\b/', $label ) ) {
			$label = strtolower( $label[0] ) . substr( $label, 1 );
		}
		/* translators: 1: number of emails, 2: kind of email ("password resets"). */
		return sprintf( __( '%1$s %2$s', 'dadsfam-email-smtp' ), number_format_i18n( $n ), $label );
	}

	/**
	 * Emails whose kind was worked out, by kind, most first.
	 *
	 * @return array<string,int>
	 */
	public static function learned_by_kind(): array {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'source', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT kind, COUNT(*) AS n FROM {$table} WHERE source LIKE %s GROUP BY kind", $wpdb->esc_like( self::MARK ) . '%' ) );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row->kind ] = (int) $row->n;
		}
		arsort( $out );
		return $out;
	}

	/**
	 * Older emails still without a kind (WooCommerce's, which carry their
	 * own label, not counted).
	 *
	 * @return int
	 */
	public static function unknown_count(): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'kind', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE kind = '' AND provider NOT LIKE 'woocommerce/%'" );
	}

	/**
	 * Emails whose kind was worked out.
	 *
	 * @return int
	 */
	public static function learned_count(): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'source', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source LIKE %s", $wpdb->esc_like( self::MARK ) . '%' ) );
	}

	/**
	 * Undo it all: every email whose kind was worked out goes back to
	 * having none, and the work starts again from nothing if it is
	 * switched back on.
	 *
	 * @return int Emails put back.
	 */
	public static function forget_learned(): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$n     = 0;
		if ( in_array( 'source', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			$n = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET kind = '', source = '' WHERE source LIKE %s", $wpdb->esc_like( self::MARK ) . '%' ) );
		}
		delete_option( self::OPT );
		DFSMTP_Brain_Pulse::forget();
		return is_numeric( $n ) ? (int) $n : 0;
	}

	/**
	 * The source as recorded when the email went out, without the mark.
	 *
	 * @param string $source Stored source.
	 * @return string
	 */
	public static function real_source( string $source ): string {
		return 0 === strpos( $source, self::MARK ) ? (string) substr( $source, strlen( self::MARK ) ) : $source;
	}
}
