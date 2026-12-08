<?php
/**
 * DadsFam AI for email — the Pulse: what normal looks like on this site.
 *
 * From the email log it learns, per kind of email (order emails, password
 * resets, each contact form, each plugin that sends), how many go out at
 * each hour of the day and day of the week. It models that as a Poisson
 * process with a multiplicative daily and weekly shape, shrunk towards flat
 * while there is little data, and then asks of the present:
 *
 *  - SILENCE: is it nearly impossible to have sent nothing for this long?
 *    (P = e^-λ, with λ summed over the quiet hours.) This catches the worst
 *    email failure there is — the one where nothing errors, nothing is
 *    logged, and nothing goes out.
 *  - SURGE: is this hour's count far beyond anything the rhythm explains?
 *    (Poisson upper tail.) A contact form being used to send spam, or a
 *    plugin stuck in a loop, looks like this before the provider suspends
 *    the account.
 *  - FAILURES: is the failure rate over the last day credibly worse than
 *    the site's own normal? (Binomial tail against a Laplace-smoothed base
 *    rate), plus a plain streak check: every one of the last few emails
 *    failed.
 *  - SLOWNESS: has the mail server become much slower than its own median?
 *
 * It also reads recipient domains for typing mistakes and addresses that do
 * not exist. Everything comes from this site's own log, on this server.
 *
 * Direct $wpdb reads of this plugin's own log table; nothing else stores it.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Learns the site's email rhythm and spots what breaks it.
 */
final class DFSMTP_Brain_Pulse {

	/** Cached snapshot (not autoloaded). */
	const OPT = 'dfsmtp_brain_pulse';

	/** Days of history learned from. */
	const DAYS = 28;

	/** Recompute after this many seconds. */
	const TTL = 1800;

	/** Silence is reported once this many emails were expected (P(0) < 0.25%). */
	const SILENCE_EXPECTED = 6.0;

	/** Kinds that are the plugin's own and never part of the site's rhythm. */
	const INTERNAL = array( 'test', 'alert', 'brain', 'letter' );

	/**
	 * The learned picture, recomputed when stale.
	 *
	 * @param bool $force Recompute now.
	 * @return array
	 */
	public static function snapshot( bool $force = false ): array {
		$cached = get_option( self::OPT, array() );
		if ( ! $force && is_array( $cached ) && ! empty( $cached['at'] ) && ( time() - (int) $cached['at'] ) < self::TTL && ( $cached['v'] ?? 0 ) === 4 ) {
			return $cached;
		}
		$snap = self::compute();
		update_option( self::OPT, $snap, false );
		return $snap;
	}

	/**
	 * Throw the cache away (after the log is cleared, for instance): the
	 * next look computes it again. What was learned stays readable until
	 * then, for the guard, which must not judge a flood against nothing
	 * just because one email failed (2.3.0).
	 */
	public static function forget(): void {
		$cached = get_option( self::OPT, array() );
		if ( is_array( $cached ) && ! empty( $cached['at'] ) ) {
			$cached['at'] = 0;
			update_option( self::OPT, $cached, false );
		}
	}

	/**
	 * The most emails in one finished hour (this hour is still coming in).
	 *
	 * @param array $series Emails by hours ago.
	 * @return int
	 */
	private static function peak( array $series ): int {
		unset( $series[0] );
		return empty( $series ) ? 0 : (int) max( $series );
	}

	/**
	 * The share of the last 7 days' emails that got through, to one decimal
	 * and rounded down, so it never says 100 while one failed (543 of 544 is
	 * 99.8, not 100).
	 *
	 * @param array $totals Snapshot totals.
	 * @return float
	 */
	public static function rate( array $totals ): float {
		return DFSMTP_Logger::rate( (int) ( $totals['sent_7d'] ?? 0 ), (int) ( $totals['failed_7d'] ?? 0 ) );
	}

	/**
	 * The same, as people read it: "100%", "99.8%", "50%".
	 *
	 * @param array $totals Snapshot totals.
	 * @return string
	 */
	public static function rate_text( array $totals ): string {
		return DFSMTP_Logger::rate_text( (int) ( $totals['sent_7d'] ?? 0 ), (int) ( $totals['failed_7d'] ?? 0 ) );
	}

	/**
	 * A plain-English name for a kind of email.
	 *
	 * @param string $kind Kind key.
	 * @return string
	 */
	public static function label( string $kind ): string {
		$wc  = array(
			'new_order'                 => __( 'New order alerts (to you)', 'dadsfam-email-smtp' ),
			'customer_processing_order' => __( 'Order receipts', 'dadsfam-email-smtp' ),
			'customer_completed_order'  => __( 'Order completed emails', 'dadsfam-email-smtp' ),
			'customer_on_hold_order'    => __( 'Order on-hold emails', 'dadsfam-email-smtp' ),
			'customer_invoice'          => __( 'Invoices and order details', 'dadsfam-email-smtp' ),
			'customer_note'             => __( 'Order notes to customers', 'dadsfam-email-smtp' ),
			'customer_refunded_order'   => __( 'Refund emails', 'dadsfam-email-smtp' ),
			'customer_cancelled_order'  => __( 'Cancelled order emails', 'dadsfam-email-smtp' ),
			'cancelled_order'           => __( 'Cancelled order alerts (to you)', 'dadsfam-email-smtp' ),
			'failed_order'              => __( 'Failed order alerts (to you)', 'dadsfam-email-smtp' ),
			'customer_reset_password'   => __( 'Shop password resets', 'dadsfam-email-smtp' ),
			'customer_new_account'      => __( 'New shop accounts', 'dadsfam-email-smtp' ),
			'customer_failed_order'     => __( 'Failed order emails', 'dadsfam-email-smtp' ),
		);
		$wp  = array(
			'password_reset' => __( 'Password resets', 'dadsfam-email-smtp' ),
			'new_user'       => __( 'New user emails', 'dadsfam-email-smtp' ),
			'comment'        => __( 'Comment notifications', 'dadsfam-email-smtp' ),
			'updates'        => __( 'Update notices', 'dadsfam-email-smtp' ),
			'recovery'       => __( 'Recovery-mode emails', 'dadsfam-email-smtp' ),
			'privacy'        => __( 'Privacy requests', 'dadsfam-email-smtp' ),
			'admin'          => __( 'Admin notices', 'dadsfam-email-smtp' ),
			'other'          => __( 'WordPress emails', 'dadsfam-email-smtp' ),
		);
		$own = array(
			'test'   => __( 'Test emails', 'dadsfam-email-smtp' ),
			'alert'  => __( 'Failure alerts', 'dadsfam-email-smtp' ),
			'brain'  => __( 'DadsFam AI emails', 'dadsfam-email-smtp' ),
			'letter' => __( 'Weekly letters', 'dadsfam-email-smtp' ),
			'other'  => __( 'Other emails', 'dadsfam-email-smtp' ),
			''       => __( 'Other emails', 'dadsfam-email-smtp' ),
		);

		if ( isset( $own[ $kind ] ) ) {
			return $own[ $kind ];
		}
		list( $family, $name ) = array_pad( explode( ':', $kind, 2 ), 2, '' );
		switch ( $family ) {
			case 'wc':
				/* translators: %s: WooCommerce email id. */
				return $wc[ $name ] ?? sprintf( __( 'Shop emails (%s)', 'dadsfam-email-smtp' ), str_replace( '_', ' ', $name ) );
			case 'wp':
				return $wp[ $name ] ?? $wp['other'];
			case 'form':
				/* translators: %s: form plugin name. */
				return sprintf( __( 'Contact form (%s)', 'dadsfam-email-smtp' ), self::plugin_name( $name ) );
			case 'plugin':
				return self::plugin_name( $name );
			case 'theme':
				/* translators: %s: theme name. */
				return sprintf( __( 'Your theme (%s)', 'dadsfam-email-smtp' ), self::theme_name( $name ) );
			case 'mu':
				/* translators: %s: must-use plugin name. */
				return sprintf( __( 'Must-use plugin (%s)', 'dadsfam-email-smtp' ), self::plugin_name( (string) preg_replace( '/\.php$/', '', $name ) ) );
		}
		return $own['other'];
	}

	/**
	 * A kind of email named in the middle of a sentence, as a plural:
	 * "order receipts", "contact form emails (Contact Form 7)", "emails from
	 * Wordfence Security". Names stay as their owners write them (2.3.0).
	 *
	 * @param string $kind Kind ("*" for all email).
	 * @return string
	 */
	public static function phrase( string $kind ): string {
		list( $family, $name ) = array_pad( explode( ':', $kind, 2 ), 2, '' );
		switch ( $family ) {
			case '*':
				return __( 'emails', 'dadsfam-email-smtp' );
			case 'form':
				/* translators: %s: form plugin name. */
				return sprintf( __( 'contact form emails (%s)', 'dadsfam-email-smtp' ), self::plugin_name( $name ) );
			case 'plugin':
				/* translators: %s: plugin name. */
				return sprintf( __( 'emails from %s', 'dadsfam-email-smtp' ), self::plugin_name( $name ) );
			case 'theme':
				/* translators: %s: theme name. */
				return sprintf( __( 'emails from your theme (%s)', 'dadsfam-email-smtp' ), self::theme_name( $name ) );
			case 'mu':
				/* translators: %s: must-use plugin name. */
				return sprintf( __( 'emails from a must-use plugin (%s)', 'dadsfam-email-smtp' ), self::plugin_name( (string) preg_replace( '/\.php$/', '', $name ) ) );
		}
		$label = self::label( $kind );
		// "Order receipts" → "order receipts"; "DadsFam AI emails" and "WordPress emails" stay.
		if ( preg_match( '/^[A-Z][a-z]/', $label ) && ! preg_match( '/^(?:DadsFam|WooCommerce|WordPress)\b/', $label ) ) {
			return strtolower( $label[0] ) . substr( $label, 1 );
		}
		return $label;
	}

	/**
	 * A plugin slug as a readable name: the name the plugin gives itself
	 * (cut at a dash or colon, so a long tagline is left off), or the slug
	 * made readable when the plugin is no longer installed.
	 *
	 * @param string $slug Slug (the plugin's folder, or its file).
	 * @return string
	 */
	public static function plugin_name( string $slug ): string {
		$known = array(
			'contact-form-7'     => 'Contact Form 7',
			'wpforms'            => 'WPForms',
			'wpforms-lite'       => 'WPForms',
			'gravityforms'       => 'Gravity Forms',
			'ninja-forms'        => 'Ninja Forms',
			'formidable'         => 'Formidable Forms',
			'fluentform'         => 'Fluent Forms',
			'forminator'         => 'Forminator',
			'elementor-pro'      => 'Elementor',
			'everest-forms'      => 'Everest Forms',
			'jetpack'            => 'Jetpack',
			'kadence-blocks'     => 'Kadence',
			'woocommerce'        => 'WooCommerce',
			'mailpoet'           => 'MailPoet',
			'wordfence'          => 'Wordfence',
			'updraftplus'        => 'UpdraftPlus',
			'dadsfam-backups'    => 'DadsFam Backups',
			'dadsfam-email-smtp' => 'DadsFam SMTP',
			'dadsfam-smtp-pro'   => 'DadsFam SMTP PRO',
		);
		if ( isset( $known[ $slug ] ) ) {
			return $known[ $slug ];
		}
		$names = self::installed_names();
		if ( isset( $names[ $slug ] ) ) {
			return $names[ $slug ];
		}
		if ( 0 === strpos( $slug, 'dadsfam-' ) ) {
			return 'DadsFam ' . ucwords( str_replace( '-', ' ', substr( $slug, 8 ) ) );
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', (string) preg_replace( '/\.php$/', '', $slug ) ) );
	}

	/**
	 * Installed plugins' own names, by folder (read once per request).
	 *
	 * @return array<string,string>
	 */
	private static function installed_names(): array {
		static $names = null;
		if ( null !== $names ) {
			return $names;
		}
		$names = array();
		if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return $names;
		}
		foreach ( get_plugins() as $file => $data ) {
			$name = trim( wp_strip_all_tags( (string) ( $data['Name'] ?? '' ) ) );
			$name = trim( (string) preg_split( '/\s[\-–—|:]\s|:\s/u', $name )[0] );
			if ( '' !== $name ) {
				$names[ (string) strtok( (string) $file, '/' ) ] = mb_substr( $name, 0, 60 );
			}
		}
		return $names;
	}

	/**
	 * A theme folder as the theme's own name.
	 *
	 * @param string $slug Theme folder.
	 * @return string
	 */
	public static function theme_name( string $slug ): string {
		$theme = wp_get_theme( $slug );
		if ( $theme->exists() ) {
			$name = trim( wp_strip_all_tags( (string) $theme->get( 'Name' ) ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
	}

	/**
	 * The stream (kind) of a log row, including rows logged before 2.2.0.
	 *
	 * @param string $kind     Stored kind.
	 * @param string $provider Stored provider label.
	 * @return string
	 */
	public static function stream_of( string $kind, string $provider ): string {
		if ( '' !== $kind ) {
			return $kind;
		}
		if ( 0 === strpos( $provider, 'woocommerce/' ) ) {
			return 'wc:' . substr( $provider, 12 );
		}
		return 'other';
	}

	/**
	 * Group subjects into templates ("Your order #* is complete"), the way a
	 * log-template miner does: same length and first word, positions that
	 * vary become *.
	 *
	 * @param string[] $subjects Subjects.
	 * @param int      $limit    Templates to return.
	 * @return array<int,array{template:string,count:int,example:string}>
	 */
	public static function templates( array $subjects, int $limit = 5 ): array {
		$groups = array();
		foreach ( $subjects as $subject ) {
			$clean  = (string) preg_replace( array( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', '#https?://\S+#i', '/#?\d[\d,.\-:\/]*/' ), array( '{email}', '{link}', '#' ), trim( (string) $subject ) );
			$tokens = preg_split( '/\s+/', $clean );
			$tokens = is_array( $tokens ) ? $tokens : array();
			$key    = count( $tokens ) . '|' . strtolower( $tokens[0] ?? '' );
			$placed = false;
			foreach ( $groups[ $key ] ?? array() as $i => $g ) {
				$same = 0;
				foreach ( $tokens as $p => $t ) {
					if ( isset( $g['tokens'][ $p ] ) && ( $g['tokens'][ $p ] === $t || '*' === $g['tokens'][ $p ] ) ) {
						++$same;
					}
				}
				if ( $same / max( 1, count( $tokens ) ) >= 0.5 ) {
					foreach ( $tokens as $p => $t ) {
						if ( ( $g['tokens'][ $p ] ?? '' ) !== $t ) {
							$groups[ $key ][ $i ]['tokens'][ $p ] = '*';
						}
					}
					++$groups[ $key ][ $i ]['count'];
					$placed = true;
					break;
				}
			}
			if ( ! $placed ) {
				$groups[ $key ][] = array(
					'tokens'  => $tokens,
					'count'   => 1,
					'example' => (string) $subject,
				);
			}
		}
		$flat = array();
		foreach ( $groups as $list ) {
			foreach ( $list as $g ) {
				$flat[] = array(
					'template' => (string) preg_replace( '/(\*\s*){2,}/', '* ', implode( ' ', $g['tokens'] ) ),
					'count'    => (int) $g['count'],
					'example'  => $g['example'],
				);
			}
		}
		usort( $flat, static fn( $a, $b ) => $b['count'] <=> $a['count'] );
		return array_slice( $flat, 0, $limit );
	}

	/**
	 * Probability of at least k events from a Poisson process with mean λ.
	 *
	 * @param int   $k      Observed count.
	 * @param float $lambda Expected count.
	 * @return float
	 */
	public static function poisson_tail( int $k, float $lambda ): float {
		if ( $k <= 0 ) {
			return 1.0;
		}
		if ( $lambda <= 0 ) {
			return 0.0;
		}
		// 1 - P(X <= k-1), summed in log space so large k never overflows.
		$term = exp( -$lambda );
		$cdf  = $term;
		for ( $i = 1; $i < $k; $i++ ) {
			$term *= $lambda / $i;
			$cdf  += $term;
			if ( $term < 1e-300 && $i > $lambda ) {
				break;
			}
		}
		return max( 0.0, 1.0 - $cdf );
	}

	/**
	 * Probability of at least k failures in n tries at rate p.
	 *
	 * @param int   $k Failures.
	 * @param int   $n Tries.
	 * @param float $p Base failure rate.
	 * @return float
	 */
	public static function binomial_tail( int $k, int $n, float $p ): float {
		if ( $k <= 0 ) {
			return 1.0;
		}
		if ( $k > $n ) {
			return 0.0;
		}
		$p   = min( 0.999999, max( 1e-9, $p ) );
		$sum = 0.0;
		for ( $i = $k; $i <= $n; $i++ ) {
			$sum += exp( self::log_choose( $n, $i ) + $i * log( $p ) + ( $n - $i ) * log( 1 - $p ) );
		}
		return min( 1.0, $sum );
	}

	/**
	 * log(n choose k).
	 *
	 * @param int $n N.
	 * @param int $k K.
	 * @return float
	 */
	private static function log_choose( int $n, int $k ): float {
		$k   = min( $k, $n - $k );
		$out = 0.0;
		for ( $i = 1; $i <= $k; $i++ ) {
			$out += log( ( $n - $k + $i ) / $i );
		}
		return $out;
	}

	// ── The learning pass ────────────────────────────────────────────────────

	/**
	 * Read the log and build the picture.
	 *
	 * @return array
	 */
	private static function compute(): array {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );

		$snap = array(
			'v'         => 4,
			'at'        => time(),
			'learned'   => false,
			'days'      => 0,
			'emails'    => 0,
			'streams'   => array(),
			'anomalies' => array(),
			'totals'    => array(
				'sent_24h'   => 0,
				'failed_24h' => 0,
				'sent_7d'    => 0,
				'failed_7d'  => 0,
				'rate_7d'    => 100,
			),
			'hours'     => array_fill( 0, 24, 0 ),
			'latency'   => array(
				'recent'   => 0,
				'baseline' => 0,
			),
			'streak'    => 0,
			'last'      => array(),
			'domains'   => array(),
			'typos'     => array(),
			'bounces'   => array(),
		);

		$now_raw = (string) $wpdb->get_var( 'SELECT NOW()' );
		$now_ts  = strtotime( $now_raw . ' UTC' );
		if ( ! $now_ts ) {
			return $snap;
		}
		$hour0   = (int) ( floor( $now_ts / 3600 ) * 3600 );
		$elapsed = max( 0.05, ( $now_ts - $hour0 ) / 3600 );
		$cutoff  = gmdate( 'Y-m-d H:i:s', $now_ts - self::DAYS * DAY_IN_SECONDS );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT SUBSTR(sent_at, 1, 13) AS hr, kind, provider, status, COUNT(*) AS n
				 FROM {$table}
				 WHERE sent_at >= %s
				 GROUP BY hr, kind, provider, status",
				$cutoff
			)
		);
		if ( ! is_array( $rows ) ) {
			return $snap;
		}

		$hours_n = self::DAYS * 24;
		$counts  = array(); // stream => [ ago => attempts ].
		$fails   = array(); // stream => [ ago => failed ].
		$oldest  = 0;

		foreach ( $rows as $row ) {
			// A bounced email was sent (2.3.0): it is part of the rhythm, not a sending failure.
			if ( ! in_array( (string) $row->status, array( 'sent', 'failed', 'bounced' ), true ) || 'rate-limited' === (string) $row->provider ) {
				continue;
			}
			$stream = self::stream_of( (string) $row->kind, (string) $row->provider );
			if ( in_array( $stream, self::INTERNAL, true ) ) {
				continue;
			}
			$ts = strtotime( (string) $row->hr . ':00:00 UTC' );
			if ( ! $ts ) {
				continue;
			}
			$ago = (int) floor( ( $hour0 - $ts ) / 3600 );
			if ( $ago < 0 || $ago >= $hours_n ) {
				continue;
			}
			$n                         = (int) $row->n;
			$counts[ $stream ][ $ago ] = ( $counts[ $stream ][ $ago ] ?? 0 ) + $n;
			$counts['*'][ $ago ]       = ( $counts['*'][ $ago ] ?? 0 ) + $n;
			if ( 'failed' === (string) $row->status ) {
				$fails[ $stream ][ $ago ] = ( $fails[ $stream ][ $ago ] ?? 0 ) + $n;
				$fails['*'][ $ago ]       = ( $fails['*'][ $ago ] ?? 0 ) + $n;
			}
			$oldest = max( $oldest, $ago );
		}

		$total           = array_sum( $counts['*'] ?? array() );
		$snap['emails']  = (int) $total;
		$snap['days']    = (int) ceil( ( $oldest + 1 ) / 24 );
		$snap['learned'] = $total >= 30 && $snap['days'] >= 7;

		// The site's hour-of-day profile.
		foreach ( (array) ( $counts['*'] ?? array() ) as $ago => $n ) {
			$snap['hours'][ (int) gmdate( 'G', $hour0 - $ago * 3600 ) ] += $n;
		}

		// Totals to the second, not by the hour: the hourly buckets can fall up
		// to an hour short of seven days, and Analytics counts from this moment.
		$totals = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT kind, provider, status, COUNT(*) AS n, SUM( CASE WHEN sent_at >= %s THEN 1 ELSE 0 END ) AS today
				 FROM {$table}
				 WHERE sent_at >= %s AND status IN ('sent', 'failed', 'bounced')
				 GROUP BY kind, provider, status",
				gmdate( 'Y-m-d H:i:s', $now_ts - DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $now_ts - WEEK_IN_SECONDS )
			)
		);
		foreach ( is_array( $totals ) ? $totals : array() as $row ) {
			if ( 'rate-limited' === (string) $row->provider || in_array( self::stream_of( (string) $row->kind, (string) $row->provider ), self::INTERNAL, true ) ) {
				continue;
			}
			if ( 'bounced' === (string) $row->status ) {
				// Sent back by the receiving side (2.3.0): told apart from failures.
				$snap['totals']['bounced_7d'] = (int) ( $snap['totals']['bounced_7d'] ?? 0 ) + (int) $row->n;
				continue;
			}
			$ok = 'sent' === (string) $row->status;
			$snap['totals'][ $ok ? 'sent_7d' : 'failed_7d' ]   += (int) $row->n;
			$snap['totals'][ $ok ? 'sent_24h' : 'failed_24h' ] += (int) $row->today;
		}
		$att7                      = $snap['totals']['sent_7d'] + $snap['totals']['failed_7d'];
		$snap['totals']['rate_7d'] = $att7 > 0 ? (int) floor( 100 * $snap['totals']['sent_7d'] / $att7 ) : 100; // Rounded down: never 100 while one failed.

		// Per-stream picture and anomalies.
		$span = max( 24, $oldest + 1 ); // Hours of history actually seen.
		foreach ( $counts as $stream => $series ) {
			$model       = self::model( $series, $span );
			$days        = array_fill( 0, 14, 0 );
			$fail7       = 0;
			$n7          = 0;
			$last        = PHP_INT_MAX;
			$active_days = array();
			foreach ( $series as $ago => $n ) {
				$last = min( $last, $ago );
				$day  = intdiv( (int) $ago + ( 23 - (int) gmdate( 'G', $hour0 ) ), 24 ); // 0 = today.
				if ( $day < 14 ) {
					$days[ $day ] += $n;
				}
				$active_days[ gmdate( 'Y-m-d', $hour0 - $ago * 3600 ) ] = true;
				if ( $ago < 168 ) {
					$n7    += $n;
					$fail7 += (int) ( $fails[ $stream ][ $ago ] ?? 0 );
				}
			}
			$per_day = $model['rate'] * 24;
			$regular = count( $active_days ) >= 10 && $per_day >= 1.0;

			$entry = array(
				'key'      => $stream,
				'label'    => '*' === $stream ? __( 'All email', 'dadsfam-email-smtp' ) : self::label( $stream ),
				'total'    => (int) array_sum( $series ),
				'n7'       => $n7,
				'failed7'  => $fail7,
				'per_day'  => round( $per_day, 1 ),
				'regular'  => $regular,
				'last_ago' => PHP_INT_MAX === $last ? -1 : $last,
				'days'     => array_reverse( $days ),
				'active'   => count( $active_days ),
				'peak'     => self::peak( $series ), // Most in one finished hour (2.3.0).
			);

			// Silence: hours since the last email, and how many were expected.
			if ( $regular && PHP_INT_MAX !== $last && $snap['learned'] ) {
				$expected = 0.0;
				for ( $k = 0; $k <= $last; $k++ ) {
					$lam       = self::lambda( $model, $hour0 - $k * 3600 );
					$expected += ( 0 === $k ) ? $lam * $elapsed : $lam;
				}
				// The hour with the last email counted itself; only the quiet hours after it.
				$expected               -= self::lambda( $model, $hour0 - $last * 3600 ) * ( 0 === $last ? $elapsed : 1.0 ) * 0.5;
				$entry['quiet_expected'] = round( $expected, 1 );
				if ( $last > 0 && $expected >= self::SILENCE_EXPECTED ) {
					$snap['anomalies'][] = array(
						'type'     => 'silence',
						'stream'   => $stream,
						'label'    => $entry['label'],
						'hours'    => $last,
						'expected' => round( $expected, 1 ),
						'p'        => exp( -$expected ),
						'severity' => '*' === $stream ? 'critical' : ( 0 === strpos( $stream, 'wc:' ) ? 'high' : 'medium' ),
					);
				}
			}

			// Surge: this hour against the rhythm learned from the hours before
			// it. Learning from this hour too would let a flood hide itself: the
			// bigger it is, the more "usual" it would look (2.3.0).
			$now_n = (int) ( $series[0] ?? 0 );
			if ( $snap['learned'] && $now_n >= 15 ) {
				$before = $series;
				unset( $before[0] );
				$lam = max( 0.05, self::lambda( self::model( $before, max( 1, $span - 1 ) ), $hour0 ) * $elapsed );
				$p   = self::poisson_tail( $now_n, $lam );
				if ( $p < 1e-6 && $now_n >= 4 * $lam + 10 ) {
					$snap['anomalies'][] = array(
						'type'     => 'surge',
						'stream'   => $stream,
						'label'    => $entry['label'],
						'count'    => $now_n,
						'expected' => round( $lam, 1 ),
						'p'        => $p,
						'severity' => 'high',
					);
				}
			}

			if ( '*' !== $stream ) {
				$snap['streams'][] = $entry;
			} else {
				$snap['all'] = $entry;
			}
		}

		// Failures over the last day against the site's own normal.
		$f24 = $snap['totals']['failed_24h'];
		$n24 = $f24 + $snap['totals']['sent_24h'];
		$fb  = 0;
		$nb  = 0;
		foreach ( (array) ( $counts['*'] ?? array() ) as $ago => $n ) {
			if ( $ago >= 24 ) {
				$nb += $n;
				$fb += (int) ( $fails['*'][ $ago ] ?? 0 );
			}
		}
		$base = ( $fb + 1 ) / ( $nb + 2 );
		if ( $f24 >= 3 && $n24 > 0 && ( $f24 / $n24 ) >= 2 * $base ) {
			$p = self::binomial_tail( $f24, $n24, $base );
			if ( $p < 0.001 ) {
				$snap['anomalies'][] = array(
					'type'     => 'failures',
					'stream'   => '*',
					'label'    => __( 'All email', 'dadsfam-email-smtp' ),
					'failed'   => $f24,
					'of'       => $n24,
					'base'     => round( 100 * $base, 1 ),
					'p'        => $p,
					'severity' => $f24 >= $n24 ? 'critical' : 'high',
				);
			}
		}

		usort(
			$snap['streams'],
			static function ( $a, $b ) {
				$by_week = $b['n7'] <=> $a['n7'];
				return 0 !== $by_week ? $by_week : $b['total'] <=> $a['total'];
			}
		);

		self::read_recent( $snap, $table );
		self::read_recipients( $snap, $table, $cutoff );

		return $snap;
	}

	/**
	 * Learn one stream's rhythm: a base rate shaped by hour of day and day of week.
	 *
	 * @param array $series ago => count.
	 * @param int   $span   Hours of history.
	 * @return array{rate:float,hod:float[],dow:float[]}
	 */
	private static function model( array $series, int $span ): array {
		$n   = (float) array_sum( $series );
		$hod = array_fill( 0, 24, 0.0 );
		$dow = array_fill( 0, 7, 0.0 );
		$ref = (int) ( floor( time() / 3600 ) * 3600 );
		foreach ( $series as $ago => $count ) {
			$ts                               = $ref - (int) $ago * 3600;
			$hod[ (int) gmdate( 'G', $ts ) ] += $count;
			$dow[ (int) gmdate( 'w', $ts ) ] += $count;
		}
		// Shrink towards flat while data is thin: every slot starts with a
		// share of pseudo-counts, so a single busy Tuesday cannot make Tuesday
		// look special.
		$a = 0.5 + $n / 200;
		$b = 1.0 + $n / 100;
		foreach ( $hod as $i => $v ) {
			$hod[ $i ] = 24 * ( $v + $a ) / ( $n + 24 * $a );
		}
		foreach ( $dow as $i => $v ) {
			$dow[ $i ] = 7 * ( $v + $b ) / ( $n + 7 * $b );
		}
		return array(
			'rate' => $span > 0 ? $n / $span : 0.0,
			'hod'  => $hod,
			'dow'  => $dow,
		);
	}

	/**
	 * Expected emails in the hour starting at $ts.
	 *
	 * @param array $model From model().
	 * @param int   $ts    Hour start (in the database's clock).
	 * @return float
	 */
	private static function lambda( array $model, int $ts ): float {
		return $model['rate'] * $model['hod'][ (int) gmdate( 'G', $ts ) ] * $model['dow'][ (int) gmdate( 'w', $ts ) ];
	}

	/**
	 * The latest emails: the failure streak, the last one sent, and how fast
	 * the server answers.
	 *
	 * @param array  $snap  Snapshot (filled in).
	 * @param string $table Log table.
	 */
	private static function read_recent( array &$snap, string $table ): void {
		$table = esc_sql( $table );
		global $wpdb;
		$cols   = self::columns( $table );
		$select = 'id, sent_at, status, subject, to_email, provider, error_msg' . ( in_array( 'kind', $cols, true ) ? ', kind' : '' ) . ( in_array( 'duration_ms', $cols, true ) ? ', duration_ms' : '' );
		$recent = $wpdb->get_results( "SELECT {$select} FROM {$table} WHERE status IN ('sent','failed') AND provider <> 'rate-limited' ORDER BY id DESC LIMIT 400" );
		if ( ! is_array( $recent ) || empty( $recent ) ) {
			return;
		}

		$streak = 0;
		foreach ( $recent as $row ) {
			if ( in_array( (string) ( $row->kind ?? '' ), self::INTERNAL, true ) && 'test' !== (string) ( $row->kind ?? '' ) ) {
				continue;
			}
			if ( 'failed' !== $row->status ) {
				break;
			}
			++$streak;
		}
		$snap['streak'] = $streak;
		if ( $streak >= 3 ) {
			$snap['anomalies'][] = array(
				'type'     => 'streak',
				'stream'   => '*',
				'label'    => __( 'All email', 'dadsfam-email-smtp' ),
				'failed'   => $streak,
				'severity' => 'critical',
				'error'    => (string) $recent[0]->error_msg,
			);
		}

		$first        = $recent[0];
		$snap['last'] = array(
			'id'      => (int) $first->id,
			'at'      => (string) $first->sent_at,
			'status'  => (string) $first->status,
			'subject' => (string) $first->subject,
			'to'      => (string) $first->to_email,
		);

		$times = array();
		foreach ( $recent as $row ) {
			if ( 'sent' === $row->status && ! empty( $row->duration_ms ) ) {
				$times[] = (int) $row->duration_ms;
			}
		}
		if ( count( $times ) >= 10 ) {
			$recent_ms       = self::median( array_slice( $times, 0, 25 ) );
			$base_ms         = self::median( array_slice( $times, 25 ) );
			$snap['latency'] = array(
				'recent'   => $recent_ms,
				'baseline' => $base_ms,
			);
			if ( $base_ms > 0 && count( $times ) >= 60 && $recent_ms > max( 3000, 3 * $base_ms ) ) {
				$snap['anomalies'][] = array(
					'type'     => 'slow',
					'stream'   => '*',
					'label'    => __( 'All email', 'dadsfam-email-smtp' ),
					'recent'   => $recent_ms,
					'baseline' => $base_ms,
					'severity' => 'medium',
				);
			}
		}
	}

	/**
	 * Recipient domains: who the site writes to, typing mistakes, and
	 * addresses that do not exist.
	 *
	 * @param array  $snap   Snapshot (filled in).
	 * @param string $table  Log table.
	 * @param string $cutoff Oldest time to read.
	 */
	private static function read_recipients( array &$snap, string $table, string $cutoff ): void {
		$table = esc_sql( $table );
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, to_email, status, error_msg, sent_at FROM {$table} WHERE sent_at >= %s AND status IN ('sent','failed','bounced') ORDER BY id DESC LIMIT 5000",
				$cutoff
			)
		);
		if ( ! is_array( $rows ) ) {
			return;
		}
		$domains = array();
		$bounced = array();
		$typos   = array();
		foreach ( $rows as $row ) {
			$failed  = in_array( (string) $row->status, array( 'failed', 'bounced' ), true );
			$reading = null;
			$pairs   = DFSMTP_Mailer::split_addresses( (string) $row->to_email );
			$error   = strtolower( (string) $row->error_msg );
			// The addresses the error itself names, when it names any.
			$named = preg_match_all( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/', $error, $mm ) ? array_unique( $mm[0] ) : array();
			foreach ( $pairs as $pair ) {
				$addr = strtolower( $pair[0] );
				$at   = strrpos( $addr, '@' );
				if ( false === $at ) {
					continue;
				}
				$dom = substr( $addr, $at + 1 );
				if ( ! isset( $domains[ $dom ] ) ) {
					$domains[ $dom ] = array(
						'domain' => $dom,
						'sent'   => 0,
						'failed' => 0,
					);
				}
				// Only an address the error names failed (a bounce for a Bcc copy or
				// a forward names someone else: the recipient got it). An error that
				// names no address at all is about the one recipient, if there is
				// only one (2.3.0).
				$this_failed = $failed && ( empty( $named ) ? 1 === count( $pairs ) : in_array( $addr, $named, true ) );
				++$domains[ $dom ][ $this_failed ? 'failed' : 'sent' ];
				if ( $this_failed ) {
					if ( null === $reading ) {
						$reading = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => $addr ) );
					}
					if ( in_array( $reading['id'], array( 'recipient.unknown', 'recipient.domain', 'recipient.disabled', 'recipient.provider_suppressed' ), true ) ) {
						if ( ! isset( $bounced[ $addr ] ) ) {
							$bounced[ $addr ] = array(
								'address' => $addr,
								'times'   => 0,
								'last'    => (string) $row->sent_at,
								'last_id' => (int) $row->id,
								'why'     => $reading['title'],
							);
						}
						++$bounced[ $addr ]['times'];
					}
				}
			}
		}

		$ok = array();
		foreach ( $domains as $d ) {
			if ( $d['sent'] >= 3 ) {
				$ok[] = $d['domain'];
			}
		}
		foreach ( $domains as $d ) {
			$meant = DFSMTP_Brain_DNS::typo_of( $d['domain'], $ok );
			if ( '' !== $meant ) {
				$typos[] = array(
					'domain' => $d['domain'],
					'meant'  => $meant,
					'emails' => $d['sent'] + $d['failed'],
					'failed' => $d['failed'],
				);
			}
		}

		// An address already on the suppression list is dealt with: nothing is
		// sent to it, so it is not a problem to raise again.
		$mailer  = DFSMTP_Mailer::instance();
		$bounced = array_filter( $bounced, static fn( $b ) => ! $mailer->is_suppressed( $b['address'] ) );

		usort( $domains, static fn( $a, $b ) => ( $b['sent'] + $b['failed'] ) <=> ( $a['sent'] + $a['failed'] ) );
		$snap['domains'] = array_slice( array_values( $domains ), 0, 12 );
		$snap['typos']   = array_slice( $typos, 0, 20 );
		$snap['bounces'] = array_slice( array_values( $bounced ), 0, 30 );
	}

	/**
	 * Columns of the log table (cached).
	 *
	 * @param string $table Table.
	 * @return string[]
	 */
	public static function columns( string $table ): array {
		$table       = esc_sql( $table );
		static $cols = null;
		if ( null === $cols ) {
			global $wpdb;
			$got  = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 );
			$cols = is_array( $got ) ? $got : array();
		}
		return $cols;
	}

	/**
	 * Median of a list.
	 *
	 * @param int[] $values Values.
	 * @return int
	 */
	private static function median( array $values ): int {
		if ( empty( $values ) ) {
			return 0;
		}
		sort( $values );
		$n   = count( $values );
		$mid = intdiv( $n, 2 );
		return (int) ( $n % 2 ? $values[ $mid ] : round( ( $values[ $mid - 1 ] + $values[ $mid ] ) / 2 ) );
	}
}
