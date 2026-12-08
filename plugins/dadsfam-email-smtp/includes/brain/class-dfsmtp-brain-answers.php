<?php
/**
 * DadsFam AI for email — the answers behind "Ask the Brain".
 *
 * Every answer is built from this site's own email log, settings and the
 * Brain's own examinations: nothing is guessed and nothing is made up. When
 * the log cannot say (logging was off, the email is older than the log
 * keeps, the receiving side's spam filter), the answer says so.
 *
 * An answer is: one or two plain sentences, cards with the detail (emails,
 * reasons, steps, numbers, a DNS record to add), buttons that act only when
 * clicked, and the questions worth asking next.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
 * phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
 * phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
 *
 * The queries read this plugin's own log table, which has no core API; they
 * are built from fixed SQL fragments with every value passed through
 * $wpdb->prepare() placeholders.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds answers.
 */
final class DFSMTP_Brain_Answers {

	/** Emails the plugin sends about itself, left out of "what your site sent". */
	const OWN_KINDS = array( 'test', 'alert', 'brain', 'letter' );

	/**
	 * Build the answer for an intent.
	 *
	 * @param string $intent Intent.
	 * @param array  $q      Question (DFSMTP_Brain_Lang::read, with follow and ref).
	 * @param array  $ctx    Conversation so far.
	 * @param array  $ranked Scores, best first.
	 * @return array
	 */
	public static function run( string $intent, array $q, array $ctx, array $ranked = array() ): array {
		$q      = array_merge(
			array(
				'follow'     => '',
				'ref'        => array(),
				'ref_failed' => array(),
			),
			$q
		);
		$method = 'a_' . $intent;
		if ( ! method_exists( __CLASS__, $method ) ) {
			$method = 'a_unknown';
		}
		$answer           = self::$method( $q, $ctx, $ranked );
		$answer['ranked'] = $ranked;
		return $answer;
	}

	// ── Building blocks ──────────────────────────────────────────────────────

	/**
	 * A fresh answer.
	 *
	 * @param string $intent Intent.
	 * @param string $text   Lead sentences.
	 * @param string $tone   good|warn|bad|info.
	 * @return array
	 */
	private static function out( string $intent, string $text, string $tone = 'info' ): array {
		return array(
			'intent'   => $intent,
			'text'     => $text,
			'tone'     => $tone,
			'cards'    => array(),
			'actions'  => array(),
			'suggest'  => array(),
			'remember' => array(),
		);
	}

	/**
	 * A button.
	 *
	 * @param string $op    Operation the screen runs on click.
	 * @param string $label Label.
	 * @param array  $args  Arguments.
	 * @param array  $more  confirm, primary, url.
	 * @return array
	 */
	private static function act( string $op, string $label, array $args = array(), array $more = array() ): array {
		return array_merge(
			array(
				'op'    => $op,
				'label' => $label,
				'args'  => $args,
			),
			$more
		);
	}

	/**
	 * A button that opens a page.
	 *
	 * @param string $label Label.
	 * @param string $url   Address.
	 * @return array
	 */
	private static function link( string $label, string $url ): array {
		return self::act( 'link', $label, array(), array( 'url' => $url ) );
	}

	/**
	 * A follow-up question.
	 *
	 * @param string $intent Intent.
	 * @param string $q      Question (defaults to the intent's own).
	 * @return array
	 */
	private static function sug( string $intent, string $q = '' ): array {
		$def = DFSMTP_Brain_Ask::intents()[ $intent ] ?? array();
		return array(
			'q'      => '' !== $q ? $q : (string) ( $def['ask'] ?? '' ),
			'intent' => $intent,
		);
	}

	/**
	 * A card of numbers.
	 *
	 * @param array $items Each: [ value, label, tone ].
	 * @return array
	 */
	private static function numbers( array $items ): array {
		$out = array();
		foreach ( $items as $i ) {
			$out[] = array(
				'value' => (string) $i[0],
				'label' => (string) $i[1],
				'tone'  => (string) ( $i[2] ?? 'info' ),
			);
		}
		return array(
			'type'  => 'numbers',
			'items' => $out,
		);
	}

	/**
	 * A card of items (title, text, tone, steps, meta, action).
	 *
	 * @param string $title Title.
	 * @param array  $items Items.
	 * @return array
	 */
	private static function listing( string $title, array $items ): array {
		return array(
			'type'  => 'list',
			'title' => $title,
			'items' => array_values( $items ),
		);
	}

	/**
	 * A card of emails.
	 *
	 * @param string $title Title.
	 * @param array  $rows  Log rows.
	 * @return array
	 */
	private static function emails( string $title, array $rows ): array {
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = is_array( $row ) ? $row : self::item( $row );
		}
		return array(
			'type'  => 'emails',
			'title' => $title,
			'items' => $items,
		);
	}

	/**
	 * A card of steps.
	 *
	 * @param string   $title Title.
	 * @param string[] $steps Steps.
	 * @return array
	 */
	private static function steps( string $title, array $steps ): array {
		return array(
			'type'  => 'steps',
			'title' => $title,
			'items' => array_values( array_filter( array_map( 'strval', $steps ) ) ),
		);
	}

	/**
	 * A card of bars.
	 *
	 * @param string $title Title.
	 * @param array  $items Each: label, value, bad (failed part), note.
	 * @return array
	 */
	private static function bars( string $title, array $items ): array {
		$max = 1;
		foreach ( $items as $i ) {
			$max = max( $max, (int) $i['value'] );
		}
		return array(
			'type'  => 'bars',
			'title' => $title,
			'max'   => $max,
			'items' => array_values( $items ),
		);
	}

	/**
	 * A card of settings (label => value).
	 *
	 * @param string $title Title.
	 * @param array  $rows  Each: [ label, value, tone ].
	 * @return array
	 */
	private static function facts( string $title, array $rows ): array {
		$items = array();
		foreach ( $rows as $r ) {
			$items[] = array(
				'label' => (string) $r[0],
				'value' => (string) $r[1],
				'tone'  => (string) ( $r[2] ?? '' ),
			);
		}
		return array(
			'type'  => 'facts',
			'title' => $title,
			'items' => $items,
		);
	}

	/**
	 * A DNS record to add.
	 *
	 * @param array $record name, type, value.
	 * @param string $title Title.
	 * @return array
	 */
	private static function record( array $record, string $title ): array {
		return array(
			'type'  => 'record',
			'title' => $title,
			'name'  => (string) ( $record['name'] ?? '' ),
			'rtype' => (string) ( $record['type'] ?? 'TXT' ),
			'value' => (string) ( $record['value'] ?? '' ),
		);
	}

	/**
	 * A finding's or check's action as a button.
	 *
	 * @param array $a      op, label, args, confirm.
	 * @param bool  $primary Make it the main button.
	 * @return array|null
	 */
	private static function from_action( array $a, bool $primary = true ): ?array {
		$op    = (string) ( $a['op'] ?? '' );
		$label = (string) ( $a['label'] ?? '' );
		$more  = $primary ? array( 'primary' => true ) : array();
		switch ( $op ) {
			case 'connection':
			case 'from_match':
			case 'username_apikey':
			case 'blocking_off':
			case 'logging_on':
			case 'repair_table':
			case 'cron':
			case 'dkim_selector':
			case 'suppress':
				return self::act(
					'apply',
					$label,
					array(
						'op'   => $op,
						'args' => (array) ( $a['args'] ?? array() ),
						'kind' => (string) ( $a['kind'] ?? $op ),
					),
					$more
				);
			case 'pause_all':
				return self::act(
					'apply',
					$label,
					array(
						'op'   => 'blocking_on',
						'args' => array(),
					),
					array_merge( $more, array( 'confirm' => (string) ( $a['confirm'] ?? '' ) ) )
				);
			case 'doctor':
				return self::act( 'doctor', $label, array(), $more );
			case 'send_test':
				return self::act( 'send_test', $label, array(), $more );
			case 'open_failed':
				return self::link( $label, self::logs_url( '', 'failed' ) );
			case 'open_log':
				return self::link( $label, self::logs_url() );
			case 'open_settings':
				return self::link( $label, admin_url( 'admin.php?page=dfsmtp-settings' ) );
			case 'open_plugins':
				return self::link( $label, admin_url( 'plugins.php' ) );
		}
		return null;
	}

	/**
	 * The email log screen, optionally searched or filtered.
	 *
	 * @param string $search Search text.
	 * @param string $status Status.
	 * @return string
	 */
	private static function logs_url( string $search = '', string $status = '' ): string {
		$args = array( 'page' => 'dfsmtp-logs' );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( '' !== $status ) {
			$args['log_status'] = $status;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	// ── Reading the log ──────────────────────────────────────────────────────

	/**
	 * The log table.
	 *
	 * @return string
	 */
	private static function table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'dfsmtp_log' );
	}

	/**
	 * Whether the log table has a column.
	 *
	 * @param string $col Column.
	 * @return bool
	 */
	private static function has_col( string $col ): bool {
		return in_array( $col, DFSMTP_Brain_Pulse::columns( self::table() ), true );
	}

	/**
	 * Columns to read for a list of emails (never the body).
	 *
	 * @return string
	 */
	private static function list_cols(): string {
		$want = array( 'id', 'sent_at', 'status', 'subject', 'to_email', 'error_msg', 'provider', 'retry_count', 'open_count', 'click_count', 'reply_to', 'kind', 'source', 'diagnosis', 'duration_ms' );
		$have = DFSMTP_Brain_Pulse::columns( self::table() );
		$cols = array_values( array_intersect( $want, $have ) );
		return empty( $cols ) ? 'id, sent_at, status, subject, to_email, error_msg, provider' : implode( ', ', $cols );
	}

	/**
	 * Join WHERE parts ( [ sql, values ] each ) into one prepared clause.
	 *
	 * @param array $parts Parts.
	 * @return array{0:string,1:array}
	 */
	private static function where( array $parts ): array {
		$sql  = array();
		$vals = array();
		foreach ( $parts as $p ) {
			if ( empty( $p ) || '' === (string) $p[0] ) {
				continue;
			}
			$sql[] = '( ' . $p[0] . ' )';
			foreach ( (array) ( $p[1] ?? array() ) as $v ) {
				$vals[] = $v;
			}
		}
		return array( empty( $sql ) ? '1=1' : implode( ' AND ', $sql ), $vals );
	}

	/**
	 * Run a prepared query.
	 *
	 * @param string $sql    SQL with placeholders.
	 * @param array  $vals   Values.
	 * @param string $method get_results|get_var|get_col.
	 * @return mixed
	 */
	private static function query( string $sql, array $vals, string $method = 'get_results' ) {
		global $wpdb;
		$prepared = empty( $vals ) ? $sql : $wpdb->prepare( $sql, $vals );
		return $wpdb->$method( $prepared );
	}

	/**
	 * Emails matching the WHERE parts, newest first.
	 *
	 * @param array $parts WHERE parts.
	 * @param int   $limit Most to return.
	 * @return object[]
	 */
	private static function rows( array $parts, int $limit = 50 ): array {
		list( $where, $vals ) = self::where( $parts );
		$vals[]               = max( 1, min( 500, $limit ) );
		$rows                 = self::query( 'SELECT ' . self::list_cols() . ' FROM ' . self::table() . " WHERE {$where} ORDER BY id DESC LIMIT %d", $vals );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * A time range clause.
	 *
	 * @param array  $q             Question.
	 * @param string $default_key   Range key when the question gives none.
	 * @param string $default_label Its label.
	 * @return array{sql:array,label:string,all:bool,start:string,end:string,days:float}
	 */
	private static function range( array $q, string $default_key = 'last_7_day', string $default_label = '' ): array {
		$text = ' ' . (string) $q['text'] . ' ';
		if ( preg_match( '/\b(?:ever|all time|at all|any time|anytime|all of time|since the start|since forever)\b/', $text ) && null === ( $q['entities']['range'] ?? null ) ) {
			return array(
				'sql'   => array(),
				'label' => __( 'in the whole log', 'dadsfam-email-smtp' ),
				'all'   => true,
				'start' => '',
				'end'   => '',
				'days'  => 3650,
			);
		}
		$r = $q['entities']['range'] ?? null;
		if ( null === $r ) {
			$days = preg_match( '/^last_(\d+)_day$/', $default_key, $m ) ? (int) $m[1] : 7;
			$r    = array(
				'key'   => $default_key,
				/* translators: %d: number of days. */
				'label' => '' !== $default_label ? $default_label : sprintf( __( 'in the last %d days', 'dadsfam-email-smtp' ), $days ),
				'days'  => $days,
			);
		}
		list( $start, $end, $label ) = DFSMTP_Brain_Lang::sql_range( $r );
		return array(
			'sql'   => array( 'sent_at >= %s AND sent_at < %s', array( $start, $end ) ),
			'label' => $label,
			'all'   => false,
			'start' => $start,
			'end'   => $end,
			'days'  => (float) ( $r['days'] ?? 7 ),
		);
	}

	/**
	 * Leave the plugin's own emails (tests, alerts, letters) out.
	 *
	 * @return array WHERE part.
	 */
	private static function not_own(): array {
		if ( ! self::has_col( 'kind' ) ) {
			return array();
		}
		return array( "kind NOT IN ('test','alert','brain','letter')", array() );
	}

	/**
	 * Which kind of email a question is about, if any.
	 *
	 * @param array $q Question.
	 * @return array|null key, label, like[], eq[], wc (bool).
	 */
	public static function stream_group( array $q ): ?array {
		$t = ' ' . (string) $q['text'] . ' ';
		if ( preg_match( '/\bnew orders?\s+(?:alerts?|notifications?|e-?mails?)\b/', $t ) ) {
			return array(
				'key'   => 'wc:new_order',
				'label' => __( 'new order alerts', 'dadsfam-email-smtp' ),
				'one'   => __( 'new order alert', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'wc:new_order' ),
				'wc'    => true,
			);
		}
		if ( preg_match( '/\b(?:password resets?|reset (?:password )?(?:e-?mails?|links?)|lost password|forgot(?:ten)? password)\b/', $t ) ) {
			return array(
				'key'   => 'password',
				'label' => __( 'password reset emails', 'dadsfam-email-smtp' ),
				'one'   => __( 'password reset email', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'wp:password_reset', 'wc:customer_reset_password' ),
				'wc'    => false,
			);
		}
		if ( preg_match( '/\b(?:receipts?|order confirmations?)\b/', $t ) ) {
			// The email that confirms an order: WooCommerce's processing (or, for
			// bank transfers, on-hold) email, or the order details sent by hand.
			return array(
				'key'   => 'wc:receipt',
				'label' => __( 'order receipts', 'dadsfam-email-smtp' ),
				'one'   => __( 'order receipt', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'wc:customer_processing_order', 'wc:customer_on_hold_order', 'wc:customer_invoice' ),
				'wc'    => true,
			);
		}
		if ( preg_match( '/\b(?:receipts?|orders?|invoices?|woocommerce|shop|store|checkout|purchases?)\b/', $t ) ) {
			return array(
				'key'   => 'wc',
				'label' => __( 'order emails', 'dadsfam-email-smtp' ),
				'one'   => __( 'order email', 'dadsfam-email-smtp' ),
				'like'  => array( 'wc:%' ),
				'eq'    => array(),
				'wc'    => true,
			);
		}
		if ( preg_match( '/\b(?:contact forms?|forms?|enquir\w*|inquir\w*|submissions?|leads?)\b/', $t ) ) {
			return array(
				'key'   => 'form',
				'label' => __( 'contact form emails', 'dadsfam-email-smtp' ),
				'one'   => __( 'contact form email', 'dadsfam-email-smtp' ),
				'like'  => array( 'form:%' ),
				'eq'    => array(),
				'wc'    => false,
			);
		}
		if ( preg_match( '/\b(?:new users?|registrations?|sign-?ups?|welcome e-?mails?|new accounts?)\b/', $t ) ) {
			return array(
				'key'   => 'accounts',
				'label' => __( 'new account emails', 'dadsfam-email-smtp' ),
				'one'   => __( 'new account email', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'wp:new_user', 'wc:customer_new_account' ),
				'wc'    => false,
			);
		}
		if ( preg_match( '/\bcomment(?:s| notifications?| e-?mails?)\b/', $t ) ) {
			return array(
				'key'   => 'comments',
				'label' => __( 'comment notifications', 'dadsfam-email-smtp' ),
				'one'   => __( 'comment notification', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'wp:comment' ),
				'wc'    => false,
			);
		}
		if ( preg_match( '/\btest e-?mails?\b/', $t ) ) {
			return array(
				'key'   => 'test',
				'label' => __( 'test emails', 'dadsfam-email-smtp' ),
				'one'   => __( 'test email', 'dadsfam-email-smtp' ),
				'like'  => array(),
				'eq'    => array( 'test' ),
				'wc'    => false,
			);
		}
		return null;
	}

	/**
	 * A WHERE part for a kind of email.
	 *
	 * @param array $g Group from stream_group().
	 * @return array
	 */
	private static function stream_where( array $g ): array {
		$or   = array();
		$vals = array();
		if ( self::has_col( 'kind' ) ) {
			foreach ( $g['like'] as $like ) {
				$or[]   = 'kind LIKE %s';
				$vals[] = $like;
			}
			foreach ( $g['eq'] as $eq ) {
				$or[]   = 'kind = %s';
				$vals[] = $eq;
			}
		}
		if ( ! empty( $g['wc'] ) ) {
			// Order emails logged before 2.2.0 carry WooCommerce's id in the
			// provider label: match just these kinds when the group names them.
			if ( empty( $g['like'] ) && ! empty( $g['eq'] ) ) {
				foreach ( $g['eq'] as $eq ) {
					if ( 0 === strpos( $eq, 'wc:' ) ) {
						$or[]   = 'provider = %s';
						$vals[] = 'woocommerce/' . substr( $eq, 3 );
					}
				}
			} else {
				$or[] = "provider LIKE 'woocommerce/%'";
			}
		}
		return empty( $or ) ? array( '1=0', array() ) : array( implode( ' OR ', $or ), $vals );
	}

	/**
	 * Whether a row belongs to a kind of email.
	 *
	 * @param object $row Row.
	 * @param array  $g   Group.
	 * @return bool
	 */
	private static function row_in( $row, array $g ): bool {
		$kind = DFSMTP_Brain_Pulse::stream_of( (string) ( $row->kind ?? '' ), (string) ( $row->provider ?? '' ) );
		if ( in_array( $kind, $g['eq'], true ) ) {
			return true;
		}
		foreach ( $g['like'] as $like ) {
			if ( 0 === strpos( $kind, rtrim( $like, '%' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Who the question is about, as a WHERE part.
	 *
	 * @param array $q    Question.
	 * @param array $who  Filled with readable names of who was looked for.
	 * @param array $meta Filled with orders found (num, email).
	 * @return array WHERE part, or an empty array.
	 */
	private static function target_where( array $q, array &$who, array &$meta ): array {
		global $wpdb;
		$ent  = (array) $q['entities'];
		$or   = array();
		$vals = array();

		foreach ( (array) ( $ent['emails'] ?? array() ) as $e ) {
			$or[]   = 'to_email LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( $e ) . '%';
			$who[]  = $e;
		}
		foreach ( (array) ( $ent['domains'] ?? array() ) as $d ) {
			$or[]   = 'to_email LIKE %s';
			$vals[] = '%@' . $wpdb->esc_like( ltrim( $d, '@' ) ) . '%';
			$who[]  = ltrim( $d, '@' );
		}
		foreach ( self::order_targets( (array) ( $ent['orders'] ?? array() ) ) as $o ) {
			$part   = 'subject LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( (string) $o['num'] ) . '%';
			if ( '' !== $o['email'] ) {
				$part  .= ' OR ( to_email LIKE %s AND sent_at >= %s )';
				$vals[] = '%' . $wpdb->esc_like( $o['email'] ) . '%';
				$vals[] = $o['since'];
			}
			$or[]             = $part;
			$meta['orders'][] = $o;
			/* translators: %d: order number. */
			$who[] = sprintf( __( 'order #%d', 'dadsfam-email-smtp' ), $o['num'] );
		}
		foreach ( self::name_targets( (array) ( $ent['names'] ?? array() ) ) as $n ) {
			$part   = 'to_email LIKE %s OR subject LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( $n['name'] ) . '%';
			$vals[] = '%' . $wpdb->esc_like( $n['name'] ) . '%';
			foreach ( $n['emails'] as $e ) {
				$part  .= ' OR to_email LIKE %s';
				$vals[] = '%' . $wpdb->esc_like( $e ) . '%';
			}
			$or[]  = $part;
			$who[] = ucfirst( $n['name'] );
		}
		foreach ( (array) ( $ent['quoted'] ?? array() ) as $text ) {
			$or[]   = 'subject LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( $text ) . '%';
			$who[]  = '"' . $text . '"';
		}
		if ( empty( $or ) ) {
			return array();
		}
		return array( implode( ' OR ', $or ), $vals );
	}

	/**
	 * Look emails up for someone or something (the find-email ability).
	 *
	 * @param string $query Address, domain, name, "order 1234" or subject words.
	 * @param int    $days  How far back (0 = the whole log).
	 * @return array{query:string,looked_for:string[],emails:array[]}
	 */
	public static function search( string $query, int $days = 30 ): array {
		$q   = DFSMTP_Brain_Lang::read( $query );
		$ent = (array) $q['entities'];
		if ( empty( $ent['emails'] ) && empty( $ent['domains'] ) && empty( $ent['orders'] ) && empty( $ent['names'] ) && empty( $ent['quoted'] ) && '' !== trim( $query ) ) {
			// Plain words: look for them in the subject.
			$q['entities']['quoted'] = array( trim( $query ) );
		}
		$who    = array();
		$meta   = array();
		$target = self::target_where( $q, $who, $meta );
		if ( empty( $target ) ) {
			return array(
				'query'      => $query,
				'looked_for' => array(),
				'emails'     => array(),
			);
		}
		$parts = array( $target );
		if ( $days > 0 ) {
			$parts[] = array( 'sent_at >= %s', array( self::db_datetime( time() - $days * DAY_IN_SECONDS ) ) );
		}
		$items = array();
		foreach ( self::rows( $parts, 50 ) as $row ) {
			$items[] = self::item( $row );
		}
		return array(
			'query'      => $query,
			'looked_for' => $who,
			'emails'     => $items,
		);
	}

	/**
	 * Orders by number: the customer's address and when the order was made.
	 *
	 * @param int[] $nums Order numbers.
	 * @return array[] num, email, since (database clock).
	 */
	private static function order_targets( array $nums ): array {
		$out = array();
		foreach ( array_slice( array_unique( array_map( 'intval', $nums ) ), 0, 3 ) as $num ) {
			$email = '';
			$since = '1970-01-01 00:00:00';
			if ( function_exists( 'wc_get_order' ) && $num > 0 ) {
				try {
					$order = wc_get_order( $num );
					if ( ! ( $order instanceof WC_Order ) && function_exists( 'wc_get_orders' ) ) {
						// Plugins that number orders their own way keep the number in meta.
						$found = wc_get_orders(
							array(
								'limit'      => 1,
								'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one order, looked up by its number when asked.
									array(
										'key'   => '_order_number',
										'value' => (string) $num,
									),
								),
							)
						);
						$order = is_array( $found ) && ! empty( $found ) ? $found[0] : null;
					}
					if ( $order instanceof WC_Order ) {
						$email   = strtolower( (string) $order->get_billing_email() );
						$created = $order->get_date_created();
						if ( $created ) {
							$since = self::db_datetime( $created->getTimestamp() - 600 );
						}
					}
				} catch ( \Throwable $e ) {
					unset( $e ); // WooCommerce could not answer: fall back on the subject.
				}
			}
			$out[] = array(
				'num'   => $num,
				'email' => $email,
				'since' => $since,
			);
		}
		return $out;
	}

	/**
	 * People by name: matching users and recent customers, with their addresses.
	 *
	 * @param string[] $names Names.
	 * @return array[] name, emails.
	 */
	private static function name_targets( array $names ): array {
		$out = array();
		foreach ( array_slice( $names, 0, 3 ) as $name ) {
			$name   = sanitize_text_field( $name );
			$emails = array();
			if ( strlen( $name ) >= 2 ) {
				$users = get_users(
					array(
						'search'         => '*' . $name . '*',
						'search_columns' => array( 'display_name', 'user_login', 'user_nicename' ),
						'number'         => 5,
						'fields'         => array( 'user_email' ),
					)
				);
				foreach ( $users as $u ) {
					$emails[] = strtolower( (string) $u->user_email );
				}
				$users = get_users(
					array(
						'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a handful of users, looked up by name when asked.
							'relation' => 'OR',
							array(
								'key'   => 'first_name',
								'value' => $name,
							),
							array(
								'key'   => 'last_name',
								'value' => $name,
							),
						),
						'number'     => 5,
						'fields'     => array( 'user_email' ),
					)
				);
				foreach ( $users as $u ) {
					$emails[] = strtolower( (string) $u->user_email );
				}
				if ( function_exists( 'wc_get_orders' ) ) {
					try {
						$orders = wc_get_orders(
							array(
								'limit'              => 5,
								'billing_first_name' => $name,
								'orderby'            => 'date',
								'order'              => 'DESC',
							)
						);
						foreach ( (array) $orders as $order ) {
							if ( $order instanceof WC_Order ) {
								$emails[] = strtolower( (string) $order->get_billing_email() );
							}
						}
					} catch ( \Throwable $e ) {
						unset( $e );
					}
				}
			}
			$out[] = array(
				'name'   => $name,
				'emails' => array_slice( array_values( array_unique( array_filter( $emails ) ) ), 0, 8 ),
			);
		}
		return $out;
	}

	/**
	 * Addresses in the log that look like the one asked about: the same
	 * domain, with the name before the @ one slip away or one inside the
	 * other ("sarah" and "sarah.jones").
	 *
	 * @param string $email Address asked about.
	 * @return string[]
	 */
	private static function near_addresses( string $email ): array {
		global $wpdb;
		$email = strtolower( $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return array();
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$rows   = self::query(
			'SELECT DISTINCT to_email FROM ' . self::table() . ' WHERE to_email LIKE %s AND sent_at >= %s LIMIT 300',
			array( '%@' . $wpdb->esc_like( $domain ) . '%', self::db_datetime( time() - 90 * DAY_IN_SECONDS ) ),
			'get_col'
		);
		$near   = array();
		foreach ( (array) $rows as $to ) {
			foreach ( DFSMTP_Mailer::split_addresses( (string) $to ) as $pair ) {
				$addr = strtolower( (string) $pair[0] );
				$a2   = strrpos( $addr, '@' );
				if ( false === $a2 || substr( $addr, $a2 + 1 ) !== $domain || $addr === $email ) {
					continue;
				}
				$other = substr( $addr, 0, $a2 );
				$close = DFSMTP_Brain_DNS::distance( $local, $other ) <= ( strlen( $local ) >= 6 ? 2 : 1 );
				$part  = strlen( $local ) >= 3 && ( 0 === strpos( $other, $local ) || 0 === strpos( $local, $other ) );
				if ( $close || $part ) {
					$near[ $addr ] = true;
				}
			}
			if ( count( $near ) >= 3 ) {
				break;
			}
		}
		return array_slice( array_keys( $near ), 0, 3 );
	}

	/**
	 * A real time as a time in the database's clock (how the log is stamped).
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function db_datetime( int $ts ): string {
		static $off = null;
		if ( null === $off ) {
			global $wpdb;
			$now = (string) $wpdb->get_var( 'SELECT NOW()' );
			$db  = strtotime( $now . ' UTC' );
			$off = $db ? $db - time() : 0;
		}
		return gmdate( 'Y-m-d H:i:s', $ts + $off );
	}

	/**
	 * When an email went, for people: "Tue 14 Oct, 09:12 (3 hours ago)".
	 *
	 * @param string $sent_at Database time.
	 * @return string
	 */
	private static function when( string $sent_at ): string {
		$ts = DFSMTP_Brain::db_time( $sent_at );
		/* translators: 1: date and time, 2: how long ago. */
		return sprintf( __( 'on %1$s (%2$s ago)', 'dadsfam-email-smtp' ), wp_date( 'D j M, ' . get_option( 'time_format', 'H:i' ), $ts ), human_time_diff( $ts ) );
	}

	/**
	 * A status in words.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function status_label( string $status ): string {
		$labels = array(
			'sent'       => __( 'Sent', 'dadsfam-email-smtp' ),
			'failed'     => __( 'Failed', 'dadsfam-email-smtp' ),
			'blocked'    => __( 'Held back (staging mode)', 'dadsfam-email-smtp' ),
			'suppressed' => __( 'Not sent (suppressed)', 'dadsfam-email-smtp' ),
			'deferred'   => __( 'Waiting (sending limit)', 'dadsfam-email-smtp' ),
			'held'       => __( 'Held (a flood)', 'dadsfam-email-smtp' ),
			'released'   => __( 'Held, then sent', 'dadsfam-email-smtp' ),
			'bounced'    => __( 'Bounced', 'dadsfam-email-smtp' ),
		);
		return $labels[ $status ] ?? ucfirst( $status );
	}

	/**
	 * One email, for a card.
	 *
	 * @param object $row Log row.
	 * @return array
	 */
	private static function item( $row ): array {
		$status = (string) $row->status;
		$item   = array(
			'id'           => (int) $row->id,
			'subject'      => '' !== trim( (string) $row->subject ) ? (string) $row->subject : __( '(no subject)', 'dadsfam-email-smtp' ),
			'to'           => (string) $row->to_email,
			'when'         => self::when( (string) $row->sent_at ),
			'status'       => $status,
			'status_label' => self::status_label( $status ),
			'kind'         => DFSMTP_Brain_Pulse::label( DFSMTP_Brain_Pulse::stream_of( (string) ( $row->kind ?? '' ), (string) ( $row->provider ?? '' ) ) ),
			'opens'        => (int) ( $row->open_count ?? 0 ),
			'clicks'       => (int) ( $row->click_count ?? 0 ),
			'why'          => '',
			'retry'        => '',
			'reading'      => '',
			'permanent'    => (int) ( $row->retry_count ?? 0 ) >= DFSMTP_Logger::RETRY_NEVER,
		);
		if ( 'failed' === $status ) {
			$r               = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => (string) $row->to_email ) );
			$item['why']     = $r['short'];
			$item['retry']   = $r['retry'];
			$item['reading'] = $r['id'];
			if ( DFSMTP_Brain_Errors::NEVER === $r['retry'] ) {
				$item['permanent'] = true;
			}
		}
		return $item;
	}

	/**
	 * The first address in a recipient field.
	 *
	 * @param string $to Recipients.
	 * @return string
	 */
	private static function first_address( string $to ): string {
		$pairs = DFSMTP_Mailer::split_addresses( $to );
		return ! empty( $pairs ) ? strtolower( (string) $pairs[0][0] ) : strtolower( trim( $to ) );
	}

	/**
	 * Readable list: "a, b and c".
	 *
	 * @param string[] $parts Parts.
	 * @return string
	 */
	private static function and_list( array $parts ): string {
		$parts = array_values( array_filter( array_map( 'strval', $parts ) ) );
		if ( count( $parts ) <= 1 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		/* translators: 1: a list, 2: the last item. */
		return sprintf( __( '%1$s and %2$s', 'dadsfam-email-smtp' ), implode( ', ', $parts ), $last );
	}

	/**
	 * Lower-case the first letter, keeping names as they are.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lc( string $text ): string {
		if ( preg_match( '/^[A-Z][a-z]/', $text ) && ! preg_match( '/^(?:DadsFam|WooCommerce|WordPress|Gmail|Google|Microsoft|Outlook|SendGrid|Amazon|Mailgun|Brevo|Postmark|Zoho|Yahoo|SPF|DKIM|DMARC|PHP|TLS|SSL)/', $text ) ) {
			return strtolower( $text[0] ) . substr( $text, 1 );
		}
		return $text;
	}

	/**
	 * Group failed rows by what went wrong.
	 *
	 * @param object[] $rows Failed rows.
	 * @return array[] reading, count, ids, retryable ids.
	 */
	private static function reasons( array $rows ): array {
		$by = array();
		foreach ( $rows as $row ) {
			$r  = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => (string) $row->to_email ) );
			$id = $r['id'];
			if ( ! isset( $by[ $id ] ) ) {
				$by[ $id ] = array(
					'reading' => $r,
					'count'   => 0,
					'ids'     => array(),
					'retry'   => array(),
				);
			}
			++$by[ $id ]['count'];
			$by[ $id ]['ids'][] = (int) $row->id;
			if ( DFSMTP_Brain_Errors::NEVER !== $r['retry'] && (int) ( $row->retry_count ?? 0 ) < DFSMTP_Logger::RETRY_NEVER ) {
				$by[ $id ]['retry'][] = (int) $row->id;
			}
		}
		usort( $by, static fn( $a, $b ) => $b['count'] <=> $a['count'] );
		return array_values( $by );
	}

	/**
	 * Whether the mail server answered the last time the Brain asked (in the
	 * last hour): true, false, or null when not known.
	 *
	 * @return bool|null
	 */
	private static function server_ok(): ?bool {
		$st = DFSMTP_Brain::state();
		if ( empty( $st['probe'] ) || time() - (int) ( $st['last_probe'] ?? 0 ) > HOUR_IN_SECONDS ) {
			return null;
		}
		return ! empty( $st['probe']['ok'] );
	}

	/**
	 * Whether the question asks if someone received something (not just
	 * whether it was sent).
	 *
	 * @param array $q Question.
	 * @return bool
	 */
	private static function asks_receipt( array $q ): bool {
		return (bool) preg_match( '/\b(?:get|got|gotten|receive\w*|arriv\w*|inbox|reach\w*|land\w*|see|seen|open\w*)\b/', (string) $q['text'] );
	}

	// ── Answers ──────────────────────────────────────────────────────────────

	/**
	 * "Is my email working?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_status( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$st    = DFSMTP_Brain::status();
		$s     = DFSMTP_Brain_Doctor::settings();
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$t     = (array) ( $pulse['totals'] ?? array() );
		$ans   = self::out( 'status', trim( $st['headline'] . ' ' . $st['sub'] ), $st['state'] );

		$rate           = DFSMTP_Brain_Pulse::rate( $t );
		$score          = (int) $st['score'];
		$ans['cards'][] = self::numbers(
			array(
				array( number_format_i18n( (int) ( $t['sent_7d'] ?? 0 ) ), __( 'delivered in 7 days', 'dadsfam-email-smtp' ), 'good' ),
				array( number_format_i18n( (int) ( $t['failed_7d'] ?? 0 ) ), __( 'failed', 'dadsfam-email-smtp' ), (int) ( $t['failed_7d'] ?? 0 ) > 0 ? 'bad' : 'good' ),
				array( DFSMTP_Brain_Pulse::rate_text( $t ), __( 'got through', 'dadsfam-email-smtp' ), $rate >= 98 ? 'good' : ( $rate >= 90 ? 'warn' : 'bad' ) ),
				array( (string) $score, __( 'health out of 100', 'dadsfam-email-smtp' ), $score >= 80 ? 'good' : ( $score >= 50 ? 'warn' : 'bad' ) ),
			)
		);

		$find = DFSMTP_Brain::findings();
		if ( ! empty( $find ) ) {
			$items = array();
			foreach ( array_slice( $find, 0, 3 ) as $f ) {
				$items[] = array(
					'title' => $f['title'],
					'text'  => $f['text'],
					'tone'  => 'critical' === $f['severity'] ? 'bad' : 'warn',
				);
			}
			$ans['cards'][] = self::listing( __( 'Needs you', 'dadsfam-email-smtp' ), $items );
			foreach ( (array) $find[0]['actions'] as $i => $a ) {
				$b = self::from_action( (array) $a, 0 === $i );
				if ( $b ) {
					$ans['actions'][] = $b;
				}
			}
		}
		if ( ! empty( $s['host'] ) && empty( $s['log_enabled'] ) ) {
			$ans['text']     .= ' ' . __( 'Logging is off, though, so I can only see what I test myself, not what your site sends.', 'dadsfam-email-smtp' );
			$ans['actions'][] = self::act(
				'apply',
				__( 'Switch logging on', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'logging_on',
					'args' => array(),
				)
			);
		}
		if ( empty( $s['host'] ) ) {
			$ans['actions'][] = self::link( __( 'Set up email', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
		}
		$exam = DFSMTP_Brain::examination();
		if ( ! empty( $s['host'] ) && ( empty( $exam['at'] ) || time() - (int) $exam['at'] > DAY_IN_SECONDS || empty( $exam['deep'] ) ) ) {
			$ans['actions'][] = self::act( 'doctor', __( 'Check everything now', 'dadsfam-email-smtp' ), array(), empty( $ans['actions'] ) ? array( 'primary' => true ) : array() );
		}
		if ( (int) ( $t['failed_7d'] ?? 0 ) > 0 ) {
			$ans['suggest'][] = self::sug( 'failures' );
		}
		$ans['suggest'][] = self::sug( 'spam' );
		$ans['suggest'][] = self::sug( 'streams' );
		$ans['suggest'][] = self::sug( 'learned' );
		return $ans;
	}

	/**
	 * "Why did emails fail?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_failures( array $q, array $ctx ): array {
		unset( $ctx );
		$rng   = self::range( $q );
		$parts = array( array( "status = 'failed'", array() ), $rng['sql'], self::not_own() );
		$group = self::stream_group( $q );
		if ( $group ) {
			$parts[] = self::stream_where( $group );
		}
		$rows  = self::rows( $parts, 300 );
		$label = $rng['label'];

		if ( empty( $rows ) ) {
			list( $where, $vals ) = self::where( array( array( "status = 'sent'", array() ), $rng['sql'], self::not_own(), $group ? self::stream_where( $group ) : array() ) );
			$sent                 = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$where}", $vals, 'get_var' );
			if ( $sent > 0 ) {
				/* translators: 1: time range, 2: number of emails. */
				$text = sprintf( _n( 'Nothing failed %1$s: your mail server accepted the %2$s email your site sent.', 'Nothing failed %1$s: your mail server accepted all %2$s emails your site sent.', $sent, 'dadsfam-email-smtp' ), $label, number_format_i18n( $sent ) );
			} else {
				/* translators: %s: time range. */
				$text = sprintf( __( 'Nothing failed %s, and nothing was sent either.', 'dadsfam-email-smtp' ), $label );
			}
			$ans = self::out( 'failures', $text, 'good' );
			if ( preg_match( '/\b(?:not|never|didnt|dont|cant|wont)\b.*\b(?:get|getting|got|receiv\w*|arriv\w*|gotten|see|seeing)\b/', (string) $q['text'] ) || isset( $q['concepts']['WHO'] ) ) {
				$ans['text']     .= ' ' . __( 'So when someone says they did not get one, it left your site fine: it is most likely in their spam folder, or their address was typed wrong. Give me their address or name and I will look up exactly what happened.', 'dadsfam-email-smtp' );
				$ans['suggest'][] = self::sug( 'spam' );
				$ans['suggest'][] = self::sug( 'typos' );
			}
			$ans['suggest'][] = self::sug( 'status' );
			$ans['suggest'][] = self::sug( 'count' );
			return $ans;
		}

		$reasons = self::reasons( $rows );
		$n       = count( $rows );
		$top     = $reasons[0]['reading'];
		$streak  = (int) ( DFSMTP_Brain_Pulse::snapshot()['streak'] ?? 0 );
		$text    = $group
			/* translators: 1: number, 2: kind of email, 3: time range. */
			? sprintf( _n( '%1$s of your %2$s failed %3$s.', '%1$s of your %2$s failed %3$s.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ), $group['label'], $label )
			/* translators: 1: number, 2: time range. */
			: sprintf( _n( '%1$s email failed %2$s.', '%1$s emails failed %2$s.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ), $label );
		if ( 1 === $n ) {
			/* translators: %s: the reason. */
			$text .= ' ' . sprintf( __( 'The reason: %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $top['title'], '.' ) ) );
		} elseif ( 1 === count( $reasons ) ) {
			/* translators: %s: the reason. */
			$text .= ' ' . sprintf( __( 'All for the same reason: %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $top['title'], '.' ) ) );
		} else {
			/* translators: 1: the main reason, 2: how many emails. */
			$text .= ' ' . sprintf( __( 'The main reason: %1$s (%2$s).', 'dadsfam-email-smtp' ), self::lc( rtrim( $top['title'], '.' ) ), sprintf( /* translators: %d: number of emails. */ _n( '%d email', '%d emails', $reasons[0]['count'], 'dadsfam-email-smtp' ), $reasons[0]['count'] ) );
		}
		$text .= ' ' . $top['what'];
		$ans   = self::out( 'failures', $text, $streak >= 3 ? 'bad' : 'warn' );

		$items = array();
		foreach ( array_slice( $reasons, 0, 5 ) as $r ) {
			$tone    = array(
				DFSMTP_Brain_Errors::LATER     => 'warn',
				DFSMTP_Brain_Errors::AFTER_FIX => 'bad',
				DFSMTP_Brain_Errors::NEVER     => 'info',
			);
			$items[] = array(
				'title' => $r['reading']['title'],
				/* translators: %d: number of emails. */
				'meta'  => sprintf( _n( '%d email', '%d emails', $r['count'], 'dadsfam-email-smtp' ), $r['count'] ),
				'text'  => $r['reading']['what'],
				'steps' => array_slice( (array) $r['reading']['steps'], 0, 3 ),
				'tone'  => $tone[ $r['reading']['retry'] ] ?? 'warn',
				'note'  => trim( self::retry_words( (string) $r['reading']['retry'], (int) $r['count'] ) . ' ' . DFSMTP_Brain_Memory::recall_text( $r['reading'], (string) $r['reading']['raw'], $streak > 0 ) ),
			);
		}
		$ans['cards'][] = self::listing( 1 === $n ? __( 'Why it failed', 'dadsfam-email-smtp' ) : __( 'Why they failed', 'dadsfam-email-smtp' ), $items );
		$ans['cards'][] = self::emails( 1 === $n ? __( 'The email', 'dadsfam-email-smtp' ) : __( 'The latest', 'dadsfam-email-smtp' ), array_slice( $rows, 0, 5 ) );

		// Email works again: offer the ones that failed meanwhile (2.3.0).
		if ( 0 === $streak && ! DFSMTP_Brain::pro_retries() ) {
			$back = count( DFSMTP_Brain_Memory::recoverable()['ids'] );
			if ( $back > 0 ) {
				$ans['actions'][] = self::act(
					'resend_recovered',
					/* translators: %s: number of emails. */
					sprintf( _n( 'Send the %s that failed earlier', 'Send the %s that failed earlier', $back, 'dadsfam-email-smtp' ), number_format_i18n( $back ) ),
					array(),
					array(
						'primary' => true,
						/* translators: %s: number of emails. */
						'confirm' => sprintf( _n( 'Send %s email that failed earlier? It goes to the person it was meant for, once.', 'Send %s emails that failed earlier? Each goes to the person it was meant for, once.', $back, 'dadsfam-email-smtp' ), number_format_i18n( $back ) ),
					)
				);
			}
		}

		$fix = DFSMTP_Brain_Doctor::fix_for_reading( $top );
		if ( $fix ) {
			$b = self::from_action( $fix, true );
			if ( $b ) {
				$ans['actions'][] = $b;
			}
		}

		// Addresses that do not exist: offer to stop emailing them (the ones not
		// already on the suppression list), since sending again cannot work.
		$dead = array();
		foreach ( $rows as $row ) {
			$to = self::first_address( (string) $row->to_email );
			if ( '' === $to || isset( $dead[ $to ] ) || DFSMTP_Mailer::instance()->is_suppressed( $to ) ) {
				continue;
			}
			$reading = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => $to ) );
			if ( in_array( $reading['id'], array( 'recipient.unknown', 'recipient.domain', 'recipient.disabled' ), true ) ) {
				$dead[ $to ] = true;
			}
		}
		if ( ! empty( $dead ) ) {
			$dead             = array_slice( array_keys( $dead ), 0, 20 );
			$ans['actions'][] = self::act(
				'apply',
				1 === count( $dead ) ? __( 'Stop emailing this address', 'dadsfam-email-smtp' ) : __( 'Stop emailing these addresses', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'suppress',
					'args' => array( 'addresses' => $dead ),
				),
				/* translators: %s: address. */
				array( 'confirm' => sprintf( __( 'Stop all email to %s? You can undo this.', 'dadsfam-email-smtp' ), self::and_list( $dead ) ) )
			);
		}
		$retry = array();
		foreach ( $reasons as $r ) {
			$retry = array_merge( $retry, $r['retry'] );
		}
		if ( ! empty( $retry ) ) {
			$confirm = DFSMTP_Brain_Errors::AFTER_FIX === $top['retry'] && false === self::server_ok()
				/* translators: %s: the reason. */
				? sprintf( __( 'They failed because %s, and that has not been fixed yet, so they will most likely fail again. Send them anyway?', 'dadsfam-email-smtp' ), self::lc( rtrim( $top['title'], '.' ) ) )
				/* translators: %d: number of emails. */
				: sprintf( _n( 'Send %d email again now?', 'Send %d emails again now?', count( $retry ), 'dadsfam-email-smtp' ), count( $retry ) );
			$ans['actions'][] = self::act(
				'resend',
				1 === count( $retry )
					? __( 'Send the failed email again', 'dadsfam-email-smtp' )
					/* translators: %d: number of emails. */
					: sprintf( __( 'Send the %d failed emails again', 'dadsfam-email-smtp' ), count( $retry ) ),
				array( 'ids' => array_slice( $retry, 0, 50 ) ),
				array( 'confirm' => $confirm )
			);
		}
		$ans['actions'][] = self::link( 1 === $n ? __( 'See it in the log', 'dadsfam-email-smtp' ) : __( 'See them in the log', 'dadsfam-email-smtp' ), self::logs_url( '', 'failed' ) );
		$ans['remember']  = array(
			'ids'    => wp_list_pluck( $rows, 'id' ),
			'failed' => wp_list_pluck( $rows, 'id' ),
		);
		$ans['suggest'][] = self::sug( 'fix' );
		$ans['suggest'][] = self::sug( 'doctor' );
		$ans['suggest'][] = self::sug( 'bounces' );
		return $ans;
	}

	/**
	 * What trying again can do, in words.
	 *
	 * @param string $retry later|after_fix|never.
	 * @param int    $count How many emails it is about.
	 * @return string
	 */
	private static function retry_words( string $retry, int $count = 2 ): string {
		$w = array(
			DFSMTP_Brain_Errors::LATER     => __( 'Sending again later usually works.', 'dadsfam-email-smtp' ),
			DFSMTP_Brain_Errors::AFTER_FIX => __( 'Nothing gets through until this is fixed.', 'dadsfam-email-smtp' ),
			DFSMTP_Brain_Errors::NEVER     => 1 === $count ? __( 'It can never be delivered as it is.', 'dadsfam-email-smtp' ) : __( 'These can never be delivered as they are.', 'dadsfam-email-smtp' ),
		);
		return $w[ $retry ] ?? '';
	}

	/**
	 * "Why?" after something failed.
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_why_failed( array $q, array $ctx ): array {
		$ids = array_slice( array_map( 'intval', (array) ( ! empty( $q['ref_failed'] ) ? $q['ref_failed'] : ( $ctx['failed'] ?? array() ) ) ), 0, 50 );
		if ( empty( $ids ) ) {
			return self::a_failures( $q, $ctx );
		}
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = self::rows( array( array( "id IN ({$in}) AND status = 'failed'", $ids ) ), 50 );
		if ( empty( $rows ) ) {
			$ans              = self::out( 'why_failed', __( 'Those emails have gone out since: none of them is failed any more.', 'dadsfam-email-smtp' ), 'good' );
			$ans['suggest'][] = self::sug( 'status' );
			return $ans;
		}
		$reasons = self::reasons( $rows );
		$r       = $reasons[0]['reading'];
		$text    = 1 === count( $rows )
			/* translators: %s: the reason. */
			? sprintf( __( 'It failed because %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $r['title'], '.' ) ) )
			/* translators: %s: the reason. */
			: sprintf( __( 'Mostly because %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $r['title'], '.' ) ) );
		$ans = self::out( 'why_failed', $text . ' ' . $r['what'], DFSMTP_Brain_Errors::NEVER === $r['retry'] ? 'info' : 'warn' );
		if ( ! empty( $r['steps'] ) ) {
			$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $r['steps'] );
		}
		if ( 'likely' === $r['confidence'] || 'unsure' === $r['confidence'] ) {
			$ans['cards'][] = self::listing(
				__( 'How sure I am', 'dadsfam-email-smtp' ),
				array(
					array(
						'title' => 'likely' === $r['confidence'] ? __( 'Fairly sure', 'dadsfam-email-smtp' ) : __( 'Not sure', 'dadsfam-email-smtp' ),
						'text'  => __( 'The log only kept a short summary of what the mail server said, so this is from what that server usually means by it. Emails sent from now on keep the server\'s exact words.', 'dadsfam-email-smtp' ),
						'tone'  => 'info',
					),
				)
			);
		}
		if ( '' !== trim( (string) $r['raw'] ) ) {
			$ans['cards'][] = array(
				'type'  => 'raw',
				'title' => __( 'What the mail server said', 'dadsfam-email-smtp' ),
				'text'  => mb_substr( (string) $r['raw'], 0, 600 ),
			);
		}
		$fix = DFSMTP_Brain_Doctor::fix_for_reading( $r );
		if ( $fix ) {
			$b = self::from_action( $fix, true );
			if ( $b ) {
				$ans['actions'][] = $b;
			}
		}
		$retry = $reasons[0]['retry'];
		if ( ! empty( $retry ) ) {
			$ans['actions'][] = self::act(
				'resend',
				count( $retry ) > 1 ? __( 'Send them again', 'dadsfam-email-smtp' ) : __( 'Send it again', 'dadsfam-email-smtp' ),
				array( 'ids' => $retry ),
				$fix ? array() : array( 'primary' => true )
			);
		}
		if ( in_array( $r['id'], array( 'recipient.unknown', 'recipient.domain', 'recipient.disabled' ), true ) ) {
			$addr = array();
			foreach ( $rows as $row ) {
				$addr[] = self::first_address( (string) $row->to_email );
			}
			$addr = array_values( array_unique( array_filter( $addr ) ) );
			if ( ! empty( $addr ) ) {
				$ans['actions'][] = self::act(
					'apply',
					__( 'Stop emailing this address', 'dadsfam-email-smtp' ),
					array(
						'op'   => 'suppress',
						'args' => array( 'addresses' => $addr ),
					),
					/* translators: %s: address. */
					array( 'confirm' => sprintf( __( 'Stop all email to %s? You can undo this.', 'dadsfam-email-smtp' ), implode( ', ', $addr ) ) )
				);
			}
		}
		$ans['remember']  = array(
			'ids'    => $ids,
			'failed' => wp_list_pluck( $rows, 'id' ),
		);
		$ans['suggest'][] = self::sug( 'fix' );
		$ans['suggest'][] = self::sug( 'failures' );
		return $ans;
	}

	/**
	 * "Did sarah@example.com get her receipt?" — one person, address,
	 * order or subject, looked up in the log.
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_find( array $q, array $ctx ): array {
		unset( $ctx );
		$who    = array();
		$meta   = array();
		$target = self::target_where( $q, $who, $meta );
		if ( empty( $target ) ) {
			$ans              = self::out( 'find', __( 'Who should I look for? Give me an email address, a name, an order number or words from the subject in quotes.', 'dadsfam-email-smtp' ) );
			$ans['suggest'][] = self::sug( 'failures' );
			return $ans;
		}
		$rng   = self::range( $q, 'last_30_day' );
		$rows  = self::rows( array( $target, $rng['sql'] ), 80 );
		$group = self::stream_group( $q );

		// An order number can turn up inside a longer number ("11234"): keep
		// only real matches and the customer's own emails.
		if ( ! empty( $meta['orders'] ) ) {
			$rows = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $meta ) {
						foreach ( $meta['orders'] as $o ) {
							if ( preg_match( '/(?<!\d)' . (int) $o['num'] . '(?!\d)/', (string) $row->subject ) ) {
								return true;
							}
							if ( '' !== $o['email'] && false !== stripos( (string) $row->to_email, $o['email'] ) ) {
								return true;
							}
						}
						return false;
					}
				)
			);
		}
		$in_group = false;
		if ( $group && ! empty( $rows ) ) {
			$only = array_values( array_filter( $rows, static fn( $r ) => self::row_in( $r, $group ) ) );
			if ( ! empty( $only ) ) {
				$rows     = $only;
				$in_group = true;
			}
		}
		$who_text = self::and_list( array_slice( $who, 0, 3 ) );

		if ( empty( $rows ) ) {
			/* translators: 1: who was looked for, 2: time range. */
			$ans = self::out( 'find', sprintf( __( 'I cannot find any email to %1$s %2$s.', 'dadsfam-email-smtp' ), $who_text, $rng['label'] ), 'warn' );
			$s   = DFSMTP_Brain_Doctor::settings();
			$why = array();
			if ( empty( $s['log_enabled'] ) ) {
				$why[]            = array(
					'title' => __( 'Logging is off', 'dadsfam-email-smtp' ),
					'text'  => __( 'Emails are not being recorded, so I cannot see what was sent.', 'dadsfam-email-smtp' ),
					'tone'  => 'bad',
				);
				$ans['actions'][] = self::act(
					'apply',
					__( 'Switch logging on', 'dadsfam-email-smtp' ),
					array(
						'op'   => 'logging_on',
						'args' => array(),
					),
					array( 'primary' => true )
				);
			}
			$keep = (int) ( $s['log_retention_days'] ?? 0 );
			if ( $keep > 0 && ( $rng['all'] || $rng['days'] > $keep ) ) {
				$why[] = array(
					/* translators: %d: days. */
					'title' => sprintf( __( 'Your log keeps %d days', 'dadsfam-email-smtp' ), $keep ),
					'text'  => __( 'Anything older has been cleared. Change how long it keeps emails under Settings.', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				);
			}
			$why[]          = array(
				'title' => __( 'It may never have been sent', 'dadsfam-email-smtp' ),
				'text'  => ! empty( $meta['orders'] ) || ( $group && 'wc' === substr( $group['key'], 0, 2 ) )
					? __( 'When WooCommerce does not send an email, there is nothing to log. Check the email is switched on under WooCommerce → Settings → Emails, and that the order reached the status that sends it.', 'dadsfam-email-smtp' )
					: __( 'If the form or plugin that should send it never tried, there is nothing to log. Check it is switched on and set to send to that address.', 'dadsfam-email-smtp' ),
				'tone'  => 'info',
			);
			$ans['cards'][] = self::listing( __( 'Why that can be', 'dadsfam-email-smtp' ), $why );
			$email          = (string) ( $q['entities']['emails'][0] ?? '' );
			if ( '' !== $email ) {
				// "sarah@…" when the log has "sarah.jones@…": offer the near ones.
				foreach ( self::near_addresses( $email ) as $near ) {
					/* translators: %s: address. */
					$ans['suggest'][] = self::sug( 'find', sprintf( __( 'Did %s get it?', 'dadsfam-email-smtp' ), $near ) );
				}
				if ( ! empty( $ans['suggest'] ) ) {
					$ans['text'] .= ' ' . __( 'I did find emails to addresses very like it, below.', 'dadsfam-email-smtp' );
				}
				/* translators: %s: address. */
				$ans['actions'][] = self::act( 'send_test', sprintf( __( 'Send %s a test', 'dadsfam-email-smtp' ), $email ), array( 'to' => $email ) );
			}
			if ( ! $rng['all'] ) {
				/* translators: %s: who. */
				$ans['suggest'][] = self::sug( 'find', sprintf( __( 'Search the whole log for %s', 'dadsfam-email-smtp' ), $who_text ) );
			}
			$ans['suggest'][] = self::sug( 'streams' );
			return $ans;
		}

		$latest  = $rows[0];
		$item    = self::item( $latest );
		$to      = self::first_address( (string) $latest->to_email );
		$subject = $item['subject'];
		$count   = count( $rows );
		$receipt = self::asks_receipt( $q );
		switch ( $item['status'] ) {
			case 'sent':
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( 'Yes. "%1$s" went to %2$s %3$s, and your mail server accepted it.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				if ( $item['opens'] > 0 ) {
					/* translators: %d: times. */
					$text .= ' ' . sprintf( _n( 'It has been opened %d time.', 'It has been opened %d times.', $item['opens'], 'dadsfam-email-smtp' ), $item['opens'] );
				} elseif ( $receipt ) {
					$text .= ' ' . __( 'Accepted means it was handed over for delivery. Whether it then landed in the inbox or spam is decided by the receiving side, which I cannot see into.', 'dadsfam-email-smtp' );
				}
				$tone = 'good';
				break;
			case 'failed':
				/* translators: 1: subject, 2: recipient, 3: when, 4: reason. */
				$text = sprintf( __( 'No. "%1$s" to %2$s failed %3$s: %4$s.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'], self::lc( rtrim( DFSMTP_Brain_Errors::read( (string) $latest->error_msg, array( 'to' => $to ) )['title'], '.' ) ) );
				$tone = 'bad';
				break;
			case 'blocked':
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( '"%1$s" to %2$s was held back %3$s: staging mode was on, so it was logged but not sent.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				$tone = 'warn';
				break;
			case 'suppressed':
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( '"%1$s" was not sent to %2$s %3$s: that address is on your suppression list.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				$tone = 'warn';
				break;
			case 'bounced':
				/* translators: 1: subject, 2: when, 3: recipient, 4: reason. */
				$text = sprintf( __( 'No. "%1$s" left your site %2$s, but the mail server for %3$s sent it back: %4$s.', 'dadsfam-email-smtp' ), $subject, $item['when'], $to, self::lc( rtrim( DFSMTP_Brain_Errors::read( (string) $latest->error_msg, array( 'to' => $to ) )['title'], '.' ) ) );
				$tone = 'bad';
				break;
			case 'held':
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( '"%1$s" to %2$s is being held %3$s: it came in a flood of the same kind of email, so I kept it instead of sending it. Send it if it is real.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				$tone = 'warn';
				break;
			case 'released':
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( '"%1$s" to %2$s was held back %3$s, then sent when it was released.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				$tone = 'good';
				break;
			default:
				/* translators: 1: subject, 2: recipient, 3: when. */
				$text = sprintf( __( '"%1$s" to %2$s is waiting %3$s: the hourly sending limit was reached, and it goes out when the limit allows.', 'dadsfam-email-smtp' ), $subject, $to, $item['when'] );
				$tone = 'warn';
		}
		if ( $count > 1 && $in_group ) {
			/* translators: 1: number, 2: kind of email (plural), 3: who, 4: time range. */
			$text .= ' ' . sprintf( __( 'That is the latest of %1$s %2$s to %3$s %4$s.', 'dadsfam-email-smtp' ), number_format_i18n( $count ), $group['label'], $who_text, $rng['label'] );
		} elseif ( $count > 1 ) {
			/* translators: 1: number of emails, 2: who, 3: time range. */
			$text .= ' ' . sprintf( _n( 'That is the latest of %1$s email to %2$s %3$s.', 'That is the latest of %1$s emails to %2$s %3$s.', $count, 'dadsfam-email-smtp' ), number_format_i18n( $count ), $who_text, $rng['label'] );
		}
		$ans = self::out( 'find', $text, $tone );

		if ( 'held' === $item['status'] ) {
			$ans['actions'][] = self::act( 'resend', __( 'Send it', 'dadsfam-email-smtp' ), array( 'ids' => array( $item['id'] ) ), array( 'primary' => true ) );
		}
		if ( in_array( $item['status'], array( 'failed', 'bounced' ), true ) ) {
			$r            = DFSMTP_Brain_Errors::read( (string) $latest->error_msg, array( 'to' => $to ) );
			$ans['text'] .= ' ' . $r['what'];
			if ( ! empty( $r['steps'] ) ) {
				$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $r['steps'] );
			}
			$fix = DFSMTP_Brain_Doctor::fix_for_reading( $r );
			if ( $fix ) {
				$b = self::from_action( $fix, true );
				if ( $b ) {
					$ans['actions'][] = $b;
				}
			}
			if ( ! $item['permanent'] ) {
				$ans['actions'][] = self::act( 'resend', __( 'Send it again', 'dadsfam-email-smtp' ), array( 'ids' => array( $item['id'] ) ), $fix ? array() : array( 'primary' => true ) );
			}
			if ( in_array( $r['id'], array( 'recipient.unknown', 'recipient.domain', 'recipient.disabled' ), true ) ) {
				$ans['actions'][] = self::act(
					'apply',
					__( 'Stop emailing this address', 'dadsfam-email-smtp' ),
					array(
						'op'   => 'suppress',
						'args' => array( 'addresses' => array( $to ) ),
					),
					/* translators: %s: address. */
					array( 'confirm' => sprintf( __( 'Stop all email to %s? You can undo this.', 'dadsfam-email-smtp' ), $to ) )
				);
			}
		} elseif ( 'blocked' === $item['status'] ) {
			$s = DFSMTP_Brain_Doctor::settings();
			if ( ! empty( $s['blocking_mode'] ) ) {
				$ans['actions'][] = self::act(
					'apply',
					__( 'Switch staging mode off', 'dadsfam-email-smtp' ),
					array(
						'op'   => 'blocking_off',
						'args' => array(),
					),
					array( 'primary' => true )
				);
			}
			$ans['actions'][] = self::act( 'resend', __( 'Send it now', 'dadsfam-email-smtp' ), array( 'ids' => array( $item['id'] ) ) );
		} elseif ( 'suppressed' === $item['status'] ) {
			$ans['actions'][] = self::act(
				'apply',
				__( 'Email this address again', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'unsuppress',
					'args' => array( 'addresses' => array( $to ) ),
				)
			);
		} elseif ( 'sent' === $item['status'] ) {
			$ans['actions'][] = self::act(
				'resend',
				__( 'Send another copy', 'dadsfam-email-smtp' ),
				array( 'ids' => array( $item['id'] ) ),
				/* translators: %s: recipient. */
				array( 'confirm' => sprintf( __( 'Send another copy of this email to %s?', 'dadsfam-email-smtp' ), $to ) )
			);
		}

		$ans['cards'][] = self::emails(
			/* translators: %s: who. */
			$count > 1 ? sprintf( __( 'Emails to %s', 'dadsfam-email-smtp' ), $who_text ) : __( 'The email', 'dadsfam-email-smtp' ),
			array_slice( $rows, 0, 8 )
		);
		$ans['actions'][] = self::link( __( 'Open in the log', 'dadsfam-email-smtp' ), self::logs_url( (string) ( $q['entities']['emails'][0] ?? ( 'sent' === $item['status'] || 'failed' === $item['status'] ? $to : '' ) ) ) );

		$failed_ids = array();
		foreach ( $rows as $row ) {
			if ( 'failed' === $row->status ) {
				$failed_ids[] = (int) $row->id;
			}
		}
		$ans['remember'] = array(
			'ids'    => wp_list_pluck( $rows, 'id' ),
			'failed' => $failed_ids,
		);
		if ( ! empty( $failed_ids ) ) {
			$ans['suggest'][] = self::sug( 'why_failed', __( 'Why did it fail?', 'dadsfam-email-smtp' ) );
		}
		if ( $item['opens'] > 0 || $item['clicks'] > 0 ) {
			$ans['suggest'][] = self::sug( 'opens' );
		}
		if ( ! $rng['all'] ) {
			/* translators: %s: who. */
			$ans['suggest'][] = self::sug( 'find', sprintf( __( 'Everything ever sent to %s', 'dadsfam-email-smtp' ), $who_text ) );
		}
		$ans['suggest'][] = self::sug( 'status' );
		return $ans;
	}

	/**
	 * "How many emails…?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_count( array $q, array $ctx ): array {
		unset( $ctx );
		$rng    = self::range( $q );
		$who    = array();
		$meta   = array();
		$target = self::target_where( $q, $who, $meta );
		$group  = self::stream_group( $q );
		$parts  = array( $rng['sql'], $target );
		if ( $group ) {
			$parts[] = self::stream_where( $group );
		} elseif ( empty( $target ) ) {
			$parts[] = self::not_own();
		}
		list( $where, $vals ) = self::where( $parts );
		$rows                 = self::query( 'SELECT status, COUNT(*) AS n FROM ' . self::table() . " WHERE {$where} GROUP BY status", $vals );
		$n                    = array(
			'sent'       => 0,
			'failed'     => 0,
			'blocked'    => 0,
			'suppressed' => 0,
			'deferred'   => 0,
			'held'       => 0,
		);
		foreach ( (array) $rows as $row ) {
			$n[ (string) $row->status ] = (int) $row->n;
		}
		$tries = $n['sent'] + $n['failed'];
		$held  = $n['blocked'] + $n['suppressed'] + $n['deferred'] + $n['held'];
		$rate  = $tries > 0 ? (int) round( 100 * $n['sent'] / $tries ) : 100;
		$whom  = ! empty( $who ) ? self::and_list( array_slice( $who, 0, 3 ) ) : '';
		$noun  = static function ( int $count ) use ( $group ): string {
			if ( $group ) {
				return 1 === $count ? (string) $group['one'] : (string) $group['label'];
			}
			return 1 === $count ? __( 'email', 'dadsfam-email-smtp' ) : __( 'emails', 'dadsfam-email-smtp' );
		};

		if ( 0 === $tries + $held ) {
			$text = '' !== $whom
				/* translators: 1: kind of email, 2: who, 3: time range. */
				? sprintf( __( 'Your site sent no %1$s to %2$s %3$s.', 'dadsfam-email-smtp' ), $noun( 0 ), $whom, $rng['label'] )
				/* translators: 1: kind of email, 2: time range. */
				: sprintf( __( 'Your site sent no %1$s %2$s.', 'dadsfam-email-smtp' ), $noun( 0 ), $rng['label'] );
			$ans              = self::out( 'count', $text, 'info' );
			$ans['suggest'][] = self::sug( 'count', __( 'How many last month?', 'dadsfam-email-smtp' ) );
			$ans['suggest'][] = self::sug( 'quiet' );
			return $ans;
		}

		if ( isset( $q['concepts']['FAIL'] ) && ! isset( $q['concepts']['SEND'] ) ) {
			/* translators: 1: number failed, 2: kind of email, 3: time range, 4: number tried. */
			$text = sprintf( __( '%1$s %2$s failed %3$s, out of %4$s your site tried to send.', 'dadsfam-email-smtp' ), number_format_i18n( $n['failed'] ), $noun( $n['failed'] ), $rng['label'], number_format_i18n( $tries ) );
		} elseif ( '' !== $whom ) {
			/* translators: 1: who, 2: time range, 3: number sent, 4: kind of email. */
			$text = sprintf( __( 'To %1$s %2$s: %3$s %4$s went out', 'dadsfam-email-smtp' ), $whom, $rng['label'], number_format_i18n( $n['sent'] ), $noun( $n['sent'] ) );
			/* translators: %s: number failed. */
			$text .= $n['failed'] > 0 ? sprintf( __( ' and %s failed.', 'dadsfam-email-smtp' ), number_format_i18n( $n['failed'] ) ) : __( ' and none failed.', 'dadsfam-email-smtp' );
		} else {
			/* translators: 1: time range, 2: number sent, 3: kind of email. */
			$text = sprintf( __( '%1$s your site sent %2$s %3$s', 'dadsfam-email-smtp' ), ucfirst( $rng['label'] ), number_format_i18n( $n['sent'] ), $noun( $n['sent'] ) );
			/* translators: %s: number failed. */
			$text .= $n['failed'] > 0 ? sprintf( __( ', and %s failed.', 'dadsfam-email-smtp' ), number_format_i18n( $n['failed'] ) ) : __( ', and none failed.', 'dadsfam-email-smtp' );
		}
		$also = array();
		if ( $n['blocked'] > 0 ) {
			/* translators: %s: number. */
			$also[] = sprintf( __( '%s held back by staging mode', 'dadsfam-email-smtp' ), number_format_i18n( $n['blocked'] ) );
		}
		if ( $n['suppressed'] > 0 ) {
			/* translators: %s: number. */
			$also[] = sprintf( __( '%s not sent to suppressed addresses', 'dadsfam-email-smtp' ), number_format_i18n( $n['suppressed'] ) );
		}
		if ( $n['deferred'] > 0 ) {
			/* translators: %s: number. */
			$also[] = sprintf( __( '%s waiting for the sending limit', 'dadsfam-email-smtp' ), number_format_i18n( $n['deferred'] ) );
		}
		if ( ! empty( $also ) ) {
			/* translators: %s: list. */
			$text .= ' ' . sprintf( __( 'Also: %s.', 'dadsfam-email-smtp' ), self::and_list( $also ) );
		}
		$ans = self::out( 'count', $text, $n['failed'] > 0 ? 'warn' : 'good' );

		$ans['cards'][] = self::numbers(
			array(
				array( number_format_i18n( $n['sent'] ), __( 'sent', 'dadsfam-email-smtp' ), 'good' ),
				array( number_format_i18n( $n['failed'] ), __( 'failed', 'dadsfam-email-smtp' ), $n['failed'] > 0 ? 'bad' : 'good' ),
				array( $tries > 0 ? $rate . '%' : '—', __( 'got through', 'dadsfam-email-smtp' ), $rate >= 98 ? 'good' : ( $rate >= 90 ? 'warn' : 'bad' ) ),
				array( number_format_i18n( $held ), __( 'held back', 'dadsfam-email-smtp' ), 'info' ),
			)
		);

		if ( ! $group && $tries > 0 ) {
			$cols = self::has_col( 'kind' ) ? 'kind, provider' : "'' AS kind, provider";
			$by   = self::query( "SELECT {$cols}, COUNT(*) AS n, SUM(status = 'failed') AS f FROM " . self::table() . " WHERE {$where} AND status IN ('sent','failed') GROUP BY " . ( self::has_col( 'kind' ) ? 'kind, provider' : 'provider' ) . ' ORDER BY n DESC LIMIT 40', $vals );
			$agg  = array();
			foreach ( (array) $by as $row ) {
				$key = DFSMTP_Brain_Pulse::stream_of( (string) $row->kind, (string) $row->provider );
				if ( ! isset( $agg[ $key ] ) ) {
					$agg[ $key ] = array(
						'label' => DFSMTP_Brain_Pulse::label( $key ),
						'value' => 0,
						'bad'   => 0,
					);
				}
				$agg[ $key ]['value'] += (int) $row->n;
				$agg[ $key ]['bad']   += (int) $row->f;
			}
			usort( $agg, static fn( $a, $b ) => $b['value'] <=> $a['value'] );
			if ( count( $agg ) > 1 ) {
				$ans['cards'][] = self::bars( __( 'By kind of email', 'dadsfam-email-smtp' ), array_slice( $agg, 0, 8 ) );
			}
		}
		if ( $n['failed'] > 0 ) {
			$ans['suggest'][] = self::sug( 'failures' );
		}
		$ans['suggest'][] = self::sug( 'rhythm' );
		$ans['suggest'][] = self::sug( 'streams' );
		if ( ! $rng['all'] && ( $q['entities']['range']['key'] ?? '' ) !== 'last_month' ) {
			$ans['suggest'][] = self::sug( 'count', __( 'How many last month?', 'dadsfam-email-smtp' ) );
		}
		return $ans;
	}

	/**
	 * "What does my site send?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_streams( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$pulse   = DFSMTP_Brain_Pulse::snapshot();
		$streams = array_values( array_filter( (array) ( $pulse['streams'] ?? array() ), static fn( $s ) => (int) $s['total'] > 0 ) );
		if ( empty( $streams ) ) {
			$ans              = self::out( 'streams', __( 'I have not seen your site send any email in the last 4 weeks, so there is nothing to sort yet.', 'dadsfam-email-smtp' ), 'info' );
			$ans['actions'][] = self::act( 'send_test', __( 'Send a test email', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
			return $ans;
		}
		$top  = $streams[0];
		$text = sprintf(
			/* translators: 1: number of kinds, 2: the most common kind, 3: how many in 4 weeks. */
			_n( 'Your site sends %1$d kind of email: %2$s, %3$s in the last 4 weeks.', 'Your site sends %1$d kinds of email. The most: %2$s, %3$s in the last 4 weeks.', count( $streams ), 'dadsfam-email-smtp' ),
			count( $streams ),
			DFSMTP_Brain_Pulse::phrase( (string) $top['key'] ),
			number_format_i18n( (int) $top['total'] )
		);
		$ans   = self::out( 'streams', $text, 'info' );
		$items = array();
		foreach ( array_slice( $streams, 0, 10 ) as $st ) {
			$note = '';
			if ( (int) $st['last_ago'] >= 0 ) {
				/* translators: %s: how long ago. */
				$note = sprintf( __( 'last one %s ago', 'dadsfam-email-smtp' ), human_time_diff( time() - (int) $st['last_ago'] * HOUR_IN_SECONDS - 1800 ) );
			}
			if ( ! empty( $st['regular'] ) ) {
				/* translators: %s: per day. */
				$note .= ( '' !== $note ? ' · ' : '' ) . sprintf( __( 'about %s a day', 'dadsfam-email-smtp' ), number_format_i18n( (float) $st['per_day'], (float) $st['per_day'] < 10 ? 1 : 0 ) );
			}
			$items[] = array(
				'label' => $st['label'],
				'value' => (int) $st['total'],
				'bad'   => 0,
				'note'  => $note,
			);
		}
		$ans['cards'][] = self::bars( __( 'In the last 4 weeks', 'dadsfam-email-smtp' ), $items );
		$silent         = array();
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			if ( 'silence' === ( $a['type'] ?? '' ) && '*' !== $a['stream'] ) {
				$silent[] = DFSMTP_Brain_Pulse::phrase( (string) $a['stream'] );
			}
		}
		if ( ! empty( $silent ) ) {
			/* translators: %s: kinds of email. */
			$ans['text'] .= ' ' . sprintf( __( 'Worth a look: %s went quiet for longer than usual.', 'dadsfam-email-smtp' ), self::and_list( $silent ) );
			$ans['tone']  = 'warn';
		}
		foreach ( $streams as $st ) {
			if ( 0 === strpos( (string) $st['key'], 'wc:' ) ) {
				$ans['suggest'][] = self::sug( 'stream' );
				break;
			}
		}
		$ans['suggest'][] = self::sug( 'rhythm' );
		$ans['suggest'][] = self::sug( 'count' );
		return $ans;
	}

	/**
	 * "When does my site send the most email?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_rhythm( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$since = self::db_datetime( time() - 28 * DAY_IN_SECONDS );
		$own   = self::has_col( 'kind' ) ? " AND kind NOT IN ('test','alert','brain','letter')" : '';
		// Hour buckets in the database's own clock; turned into the site's
		// clock here, so the answer is right whatever time zone either uses.
		$rows = self::query( 'SELECT SUBSTR(sent_at, 1, 13) AS hr, COUNT(*) AS n FROM ' . self::table() . " WHERE sent_at >= %s AND status IN ('sent','failed'){$own} GROUP BY hr", array( $since ) );
		$tz   = wp_timezone();

		$hours = array_fill( 0, 24, 0 );
		$days  = array_fill( 0, 7, 0 );
		$total = 0;
		foreach ( (array) $rows as $row ) {
			$ts = DFSMTP_Brain::db_time( (string) $row->hr . ':00:00' );
			try {
				$local = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			} catch ( Exception $e ) {
				unset( $e );
				continue;
			}
			$hours[ (int) $local->format( 'G' ) ] += (int) $row->n;
			$days[ (int) $local->format( 'w' ) ]  += (int) $row->n;
			$total                                += (int) $row->n;
		}
		if ( $total < 20 ) {
			/* translators: %s: number of emails. */
			$ans              = self::out( 'rhythm', sprintf( _n( 'Not enough email yet to see a pattern: %s in the last 4 weeks.', 'Not enough email yet to see a pattern: %s in the last 4 weeks.', $total, 'dadsfam-email-smtp' ), number_format_i18n( $total ) ), 'info' );
			$ans['suggest'][] = self::sug( 'streams' );
			return $ans;
		}
		$peak_h  = (int) array_search( max( $hours ), $hours, true );
		$peak_d  = (int) array_search( max( $days ), $days, true );
		$quiet_h = (int) array_search( min( $hours ), $hours, true );
		$names   = array(
			__( 'Sundays', 'dadsfam-email-smtp' ),
			__( 'Mondays', 'dadsfam-email-smtp' ),
			__( 'Tuesdays', 'dadsfam-email-smtp' ),
			__( 'Wednesdays', 'dadsfam-email-smtp' ),
			__( 'Thursdays', 'dadsfam-email-smtp' ),
			__( 'Fridays', 'dadsfam-email-smtp' ),
			__( 'Saturdays', 'dadsfam-email-smtp' ),
		);
		$text    = sprintf(
			/* translators: 1: hour, 2: weekday, 3: emails a day, 4: quietest hour. */
			__( 'Your site sends the most email around %1$s, and %2$s are its busiest days. It averages about %3$s a day, and is quietest around %4$s.', 'dadsfam-email-smtp' ),
			sprintf( '%02d:00', $peak_h ),
			$names[ $peak_d ],
			number_format_i18n( $total / 28, $total / 28 < 10 ? 1 : 0 ),
			sprintf( '%02d:00', $quiet_h )
		);
		$ans   = self::out( 'rhythm', $text, 'info' );
		$items = array();
		foreach ( $hours as $h => $v ) {
			$items[] = array(
				'label' => sprintf( '%02d', $h ),
				'value' => $v,
			);
		}
		$ans['cards'][] = array(
			'type'  => 'hours',
			'title' => __( 'By hour of the day (last 4 weeks)', 'dadsfam-email-smtp' ),
			'max'   => max( 1, max( $hours ) ),
			'peak'  => $peak_h,
			'items' => $items,
		);
		$week           = array();
		$short          = array(
			__( 'Sun', 'dadsfam-email-smtp' ),
			__( 'Mon', 'dadsfam-email-smtp' ),
			__( 'Tue', 'dadsfam-email-smtp' ),
			__( 'Wed', 'dadsfam-email-smtp' ),
			__( 'Thu', 'dadsfam-email-smtp' ),
			__( 'Fri', 'dadsfam-email-smtp' ),
			__( 'Sat', 'dadsfam-email-smtp' ),
		);
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $d ) {
			$week[] = array(
				'label' => $short[ $d ],
				'value' => $days[ $d ],
				'bad'   => 0,
			);
		}
		$ans['cards'][]   = self::bars( __( 'By day of the week', 'dadsfam-email-smtp' ), $week );
		$ans['suggest'][] = self::sug( 'streams' );
		$ans['suggest'][] = self::sug( 'learned' );
		return $ans;
	}

	/**
	 * "What does 535 mean?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_explain_code( array $q, array $ctx ): array {
		unset( $ctx );
		$basic = '';
		$enh   = '';
		foreach ( (array) $q['entities']['codes'] as $c ) {
			if ( preg_match( '/^\d{3}$/', $c ) && '' === $basic ) {
				$basic = $c;
			} elseif ( false !== strpos( $c, '.' ) && '' === $enh ) {
				$enh = $c;
			}
		}
		$code    = trim( $basic . ' ' . $enh );
		$reading = DFSMTP_Brain_Errors::explain_code( $code );
		if ( empty( $reading ) ) {
			return self::a_unknown( $q, array(), array() );
		}
		/* translators: 1: code, 2: meaning. */
		$text = sprintf( __( '%1$s means: %2$s.', 'dadsfam-email-smtp' ), $code, self::lc( rtrim( $reading['title'], '.' ) ) ) . ' ' . $reading['what'];
		return self::explained( 'explain_code', $text, $reading );
	}

	/**
	 * A pasted error, explained.
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_explain_error( array $q, array $ctx ): array {
		unset( $ctx );
		$reading = DFSMTP_Brain_Errors::read( (string) $q['raw'] );
		/* translators: %s: meaning. */
		$text = sprintf( __( 'That means: %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $reading['title'], '.' ) ) ) . ' ' . $reading['what'];
		return self::explained( 'explain_error', $text, $reading );
	}

	/**
	 * An explained error, with steps, the fix and how often it happened here.
	 *
	 * @param string $intent  Intent.
	 * @param string $text    Lead.
	 * @param array  $reading Reading.
	 * @return array
	 */
	private static function explained( string $intent, string $text, array $reading ): array {
		if ( 'unsure' === $reading['confidence'] ) {
			$text .= ' ' . __( 'I am going by the code alone; the full text the server sent would let me be exact.', 'dadsfam-email-smtp' );
		}
		$ans = self::out( $intent, $text, DFSMTP_Brain_Errors::NEVER === $reading['retry'] ? 'info' : 'warn' );
		if ( ! empty( $reading['steps'] ) ) {
			$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $reading['steps'] );
		}
		$ans['cards'][] = self::listing(
			__( 'Will trying again help?', 'dadsfam-email-smtp' ),
			array(
				array(
					'title' => self::retry_words( (string) $reading['retry'] ),
					'text'  => '',
					'tone'  => DFSMTP_Brain_Errors::LATER === $reading['retry'] ? 'good' : ( DFSMTP_Brain_Errors::NEVER === $reading['retry'] ? 'info' : 'bad' ),
				),
			)
		);
		if ( self::has_col( 'diagnosis' ) && 'unknown' !== $reading['id'] ) {
			$n = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'failed' AND diagnosis = %s AND sent_at >= %s", array( $reading['id'], self::db_datetime( time() - 30 * DAY_IN_SECONDS ) ), 'get_var' );
			if ( $n > 0 ) {
				/* translators: %d: number of emails. */
				$ans['text']     .= ' ' . sprintf( _n( 'This happened to %d of your emails in the last 30 days.', 'This happened to %d of your emails in the last 30 days.', $n, 'dadsfam-email-smtp' ), $n );
				$ans['actions'][] = self::link( __( 'See the failed emails', 'dadsfam-email-smtp' ), self::logs_url( '', 'failed' ) );
			} else {
				$ans['text'] .= ' ' . __( 'It has not happened to any of your emails in the last 30 days.', 'dadsfam-email-smtp' );
			}
		}
		$fix = DFSMTP_Brain_Doctor::fix_for_reading( $reading );
		if ( $fix ) {
			$b = self::from_action( $fix, true );
			if ( $b ) {
				array_unshift( $ans['actions'], $b );
			}
		}
		$ans['suggest'][] = self::sug( 'failures' );
		$ans['suggest'][] = self::sug( 'doctor' );
		return $ans;
	}

	/**
	 * "Check everything."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_doctor( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s    = DFSMTP_Brain_Doctor::settings();
		$exam = DFSMTP_Brain::examination();
		if ( empty( $s['host'] ) ) {
			$ans              = self::out( 'doctor', __( 'There is nothing to check yet: email is not set up. Pick your provider in Settings first; it takes about two minutes.', 'dadsfam-email-smtp' ), 'bad' );
			$ans['actions'][] = self::link( __( 'Set up email', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
			return $ans;
		}
		if ( ! empty( $exam['deep'] ) && time() - (int) $exam['at'] < 6 * HOUR_IN_SECONDS ) {
			$ans = self::doctor_report( $exam );
			array_unshift( $ans['actions'], self::act( 'doctor', __( 'Check again now', 'dadsfam-email-smtp' ) ) );
			return $ans;
		}
		/* translators: %s: mail server. */
		$text             = sprintf( __( 'I will check everything that decides whether your email arrives: your settings, a real sign-in to %s (nothing is sent), its certificate, your SPF, DKIM and DMARC records, and the email log. It takes 10 to 30 seconds.', 'dadsfam-email-smtp' ), (string) $s['host'] );
		$ans              = self::out( 'doctor', $text, 'info' );
		$ans['actions'][] = self::act( 'doctor', __( 'Check everything now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
		return $ans;
	}

	/**
	 * An examination, in words (also shown after the Doctor runs).
	 *
	 * @param array $exam Examination.
	 * @return array
	 */
	public static function doctor_report( array $exam ): array {
		$counts = (array) ( $exam['counts'] ?? array() );
		$fail   = (int) ( $counts['fail'] ?? 0 );
		$warn   = (int) ( $counts['warn'] ?? 0 );
		$pass   = (int) ( $counts['pass'] ?? 0 ) + (int) ( $counts['info'] ?? 0 );
		if ( 0 === $fail && 0 === $warn ) {
			/* translators: %d: number of checks. */
			$text = sprintf( __( 'Everything checks out: all %d checks are fine.', 'dadsfam-email-smtp' ), $pass );
			$tone = 'good';
		} else {
			$bits = array();
			if ( $fail > 0 ) {
				/* translators: %d: number. */
				$bits[] = sprintf( _n( '%d needs fixing', '%d need fixing', $fail, 'dadsfam-email-smtp' ), $fail );
			}
			if ( $warn > 0 ) {
				/* translators: %d: number. */
				$bits[] = sprintf( _n( '%d is worth a look', '%d are worth a look', $warn, 'dadsfam-email-smtp' ), $warn );
			}
			/* translators: %d: number. */
			$bits[] = sprintf( _n( '%d is fine', '%d are fine', $pass, 'dadsfam-email-smtp' ), $pass );
			$text   = ucfirst( self::and_list( $bits ) ) . '.';
			$tone   = $fail > 0 ? 'bad' : 'warn';
		}
		if ( ! empty( $exam['at'] ) && time() - (int) $exam['at'] > 120 ) {
			/* translators: %s: how long ago. */
			$text .= ' ' . sprintf( __( '(Checked %s ago.)', 'dadsfam-email-smtp' ), human_time_diff( (int) $exam['at'] ) );
		}
		$ans   = self::out( 'doctor', $text, $tone );
		$order = array(
			'fail' => 0,
			'warn' => 1,
		);
		$bad   = array_values( array_filter( (array) ( $exam['checks'] ?? array() ), static fn( $c ) => isset( $order[ $c['status'] ] ) ) );
		usort( $bad, static fn( $a, $b ) => $order[ $a['status'] ] <=> $order[ $b['status'] ] );
		$items = array();
		foreach ( array_slice( $bad, 0, 8 ) as $c ) {
			$item = array(
				'title' => $c['title'],
				'text'  => $c['detail'],
				'steps' => array_slice( (array) ( $c['steps'] ?? array() ), 0, 4 ),
				'tone'  => 'fail' === $c['status'] ? 'bad' : 'warn',
			);
			if ( ! empty( $c['record'] ) ) {
				$item['record'] = array(
					'name'  => (string) ( $c['record']['name'] ?? '' ),
					'type'  => (string) ( $c['record']['type'] ?? 'TXT' ),
					'value' => (string) ( $c['record']['value'] ?? '' ),
				);
			}
			$items[] = $item;
		}
		if ( ! empty( $items ) ) {
			$ans['cards'][] = self::listing( __( 'What I found', 'dadsfam-email-smtp' ), $items );
		}
		// Fine, with advice worth reading (DMARC that only watches).
		$tips = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			if ( 'info' === $c['status'] && ! empty( $c['record'] ) ) {
				$tips[] = array(
					'title'  => $c['title'],
					'text'   => $c['detail'],
					'tone'   => 'info',
					'record' => array(
						'name'  => (string) ( $c['record']['name'] ?? '' ),
						'type'  => (string) ( $c['record']['type'] ?? 'TXT' ),
						'value' => (string) ( $c['record']['value'] ?? '' ),
					),
				);
			}
		}
		if ( ! empty( $tips ) ) {
			$ans['cards'][] = self::listing( __( 'Worth knowing', 'dadsfam-email-smtp' ), $tips );
		}
		$good = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			if ( 'pass' === $c['status'] ) {
				$good[] = $c['title'];
			}
		}
		if ( ! empty( $good ) ) {
			$ans['cards'][] = array(
				'type'  => 'ticks',
				'title' => __( 'Fine', 'dadsfam-email-smtp' ),
				'items' => array_slice( $good, 0, 14 ),
			);
		}
		$first = true;
		foreach ( array_slice( DFSMTP_Brain::fixes(), 0, 4 ) as $fix ) {
			$ans['actions'][] = self::act( 'apply_fix', $fix['label'], array( 'id' => $fix['id'] ), $first ? array( 'primary' => true ) : array() );
			$first            = false;
		}
		$ans['suggest'][] = self::sug( 'fix' );
		$ans['suggest'][] = self::sug( 'spam' );
		return $ans;
	}

	/**
	 * The first look, told: what the Doctor found, and what the older
	 * emails in the log turned out to be.
	 *
	 * @since 2.3.0
	 *
	 * @param array $exam    Examination.
	 * @param array $learned DFSMTP_Brain_Kinds::learn_old() result.
	 * @return array
	 */
	public static function first_look( array $exam, array $learned ): array {
		$ans         = self::doctor_report( $exam );
		$ans['text'] = __( 'That was my first full look.', 'dadsfam-email-smtp' ) . ' ' . $ans['text'];

		$by    = DFSMTP_Brain_Kinds::learned_by_kind();
		$known = (int) array_sum( $by );
		if ( $known > 0 ) {
			$left  = DFSMTP_Brain_Kinds::unknown_count();
			$items = array();
			$max   = 1;
			foreach ( array_slice( $by, 0, 6, true ) as $kind => $n ) {
				$items[] = array(
					'label' => DFSMTP_Brain_Pulse::label( (string) $kind ),
					'value' => (int) $n,
				);
				$max     = max( $max, (int) $n );
			}
			$card = array(
				'type'  => 'bars',
				/* translators: 1: emails recognised, 2: emails looked at. */
				'title' => sprintf( __( 'Your older emails: I recognised %1$s of %2$s', 'dadsfam-email-smtp' ), number_format_i18n( $known ), number_format_i18n( $known + $left ) ),
				'items' => $items,
				'max'   => $max,
			);
			// The Doctor's findings come first; the emails go just after them.
			array_splice( $ans['cards'], empty( $ans['cards'] ) || 'ticks' === ( $ans['cards'][0]['type'] ?? '' ) ? 0 : 1, 0, array( $card ) );
			$ans['text'] .= ' ' . ( $left > 0
				? __( 'I also worked out what most of the older emails in your log were, and I will name the rest as the same kinds of email are sent again.', 'dadsfam-email-smtp' )
				: __( 'I also worked out what every older email in your log was.', 'dadsfam-email-smtp' ) );
		}
		unset( $learned );
		return $ans;
	}

	/**
	 * "What needs fixing?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_fix( array $q, array $ctx ): array {
		$fixes = DFSMTP_Brain::fixes();
		$find  = DFSMTP_Brain::findings();
		$exam  = DFSMTP_Brain::examination();
		if ( ! empty( $fixes ) ) {
			/* translators: %d: number of fixes. */
			$ans   = self::out( 'fix', sprintf( _n( 'I have %d fix ready. Each one is tested before it changes anything, and each one can be undone.', 'I have %d fixes ready. Each one is tested before it changes anything, and each one can be undone.', count( $fixes ), 'dadsfam-email-smtp' ), count( $fixes ) ), 'warn' );
			$items = array();
			foreach ( $fixes as $i => $fix ) {
				$items[] = array(
					'title'   => $fix['title'],
					'text'    => $fix['detail'],
					'tone'    => 'fail' === $fix['status'] ? 'bad' : 'warn',
					'action'  => self::act( 'apply_fix', $fix['label'], array( 'id' => $fix['id'] ), 0 === $i ? array( 'primary' => true ) : array() ),
					'dismiss' => self::act( 'dismiss', __( 'Not this one', 'dadsfam-email-smtp' ), array( 'id' => $fix['id'] ) ),
				);
			}
			$ans['cards'][]   = self::listing( __( 'Ready to fix', 'dadsfam-email-smtp' ), $items );
			$ans['suggest'][] = self::sug( 'autopilot', __( 'Can you fix things like this by yourself?', 'dadsfam-email-smtp' ) );
			return $ans;
		}
		if ( ! empty( $find ) ) {
			$ans   = self::out( 'fix', __( 'These need you; I cannot change them from here, but here is exactly what to do.', 'dadsfam-email-smtp' ), 'warn' );
			$items = array();
			foreach ( array_slice( $find, 0, 4 ) as $f ) {
				$items[] = array(
					'title' => $f['title'],
					'text'  => $f['text'],
					'steps' => array_slice( (array) ( $f['steps'] ?? array() ), 0, 4 ),
					'tone'  => 'critical' === $f['severity'] ? 'bad' : 'warn',
				);
				foreach ( (array) $f['actions'] as $a ) {
					$b = self::from_action( (array) $a, false );
					if ( $b && count( $ans['actions'] ) < 4 ) {
						$ans['actions'][] = $b;
					}
				}
			}
			$ans['cards'][] = self::listing( __( 'Needs you', 'dadsfam-email-smtp' ), $items );
			return $ans;
		}
		if ( empty( $exam['deep'] ) || time() - (int) $exam['at'] > DAY_IN_SECONDS ) {
			$ans              = self::out( 'fix', __( 'Nothing needs fixing that I know of, but my last full check is not recent. Let me check everything again.', 'dadsfam-email-smtp' ), 'info' );
			$ans['actions'][] = self::act( 'doctor', __( 'Check everything now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
			return $ans;
		}
		/* translators: %s: how long ago. */
		$ans              = self::out( 'fix', sprintf( __( 'Nothing needs fixing. My last full check was %s ago, and everything I can check from here is fine.', 'dadsfam-email-smtp' ), human_time_diff( (int) $exam['at'] ) ), 'good' );
		$ans['suggest'][] = self::sug( 'spam' );
		$ans['suggest'][] = self::sug( 'status' );
		unset( $q, $ctx );
		return $ans;
	}

	/**
	 * "Are my SPF, DKIM and DMARC right?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_dns( array $q, array $ctx ): array {
		unset( $ctx );
		$exam = DFSMTP_Brain::examination();
		$by   = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			$by[ $c['id'] ] = $c;
		}
		$want = array( 'spf', 'dkim', 'dmarc', 'mx', 'return_path' );
		$t    = ' ' . (string) $q['text'] . ' ';
		foreach ( array( 'spf', 'dkim', 'dmarc', 'mx' ) as $one ) {
			if ( preg_match( '/\b' . $one . '\b/', $t ) && ! preg_match( '/\b(?:spf|dkim|dmarc|mx)\b.*\b(?:spf|dkim|dmarc|mx)\b/', $t ) ) {
				$want = array( $one );
			}
		}
		if ( isset( $by['dns'] ) ) {
			$ans = self::out( 'dns', $by['dns']['title'] . '. ' . $by['dns']['detail'], 'warn' );
			return $ans;
		}
		$have = array_intersect_key( $by, array_flip( $want ) );
		if ( empty( $have ) ) {
			$ans              = self::out( 'dns', __( 'I have not read your DNS yet. The full check reads your SPF, DKIM and DMARC records and tests them against the way this site really sends.', 'dadsfam-email-smtp' ), 'info' );
			$ans['actions'][] = self::act( 'doctor', __( 'Check everything now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
			return $ans;
		}
		$worst = 'pass';
		$rank  = array(
			'pass' => 0,
			'info' => 1,
			'warn' => 2,
			'fail' => 3,
		);
		$bits  = array();
		$items = array();
		foreach ( $want as $id ) {
			if ( ! isset( $have[ $id ] ) ) {
				continue;
			}
			$c = $have[ $id ];
			if ( ( $rank[ $c['status'] ] ?? 0 ) > ( $rank[ $worst ] ?? 0 ) ) {
				$worst = $c['status'];
			}
			$names  = array(
				'spf'         => 'SPF',
				'dkim'        => 'DKIM',
				'dmarc'       => 'DMARC',
				'mx'          => 'MX',
				'return_path' => __( 'Return-Path', 'dadsfam-email-smtp' ),
			);
			$words  = array(
				'pass' => __( 'fine', 'dadsfam-email-smtp' ),
				'info' => __( 'fine', 'dadsfam-email-smtp' ),
				'warn' => __( 'worth a look', 'dadsfam-email-smtp' ),
				'fail' => __( 'needs fixing', 'dadsfam-email-smtp' ),
			);
			$bits[] = $names[ $id ] . ': ' . $words[ $c['status'] ];
			$item   = array(
				'title' => $c['title'],
				'text'  => $c['detail'],
				'steps' => array_slice( (array) ( $c['steps'] ?? array() ), 0, 4 ),
				'tone'  => in_array( $c['status'], array( 'pass', 'info' ), true ) ? 'good' : ( 'fail' === $c['status'] ? 'bad' : 'warn' ),
			);
			if ( ! empty( $c['record'] ) ) {
				$item['record'] = array(
					'name'  => (string) ( $c['record']['name'] ?? '' ),
					'type'  => (string) ( $c['record']['type'] ?? 'TXT' ),
					'value' => (string) ( $c['record']['value'] ?? '' ),
				);
			}
			if ( ! empty( $c['fix'] ) && 'dkim_selector' === $c['fix']['op'] ) {
				$item['action'] = self::from_action( (array) $c['fix'], true );
			}
			$items[] = $item;
		}
		$tone           = in_array( $worst, array( 'pass', 'info' ), true ) ? 'good' : ( 'fail' === $worst ? 'bad' : 'warn' );
		$ans            = self::out( 'dns', implode( ' · ', $bits ) . '.', $tone );
		$ans['cards'][] = self::listing( __( 'Your domain\'s records', 'dadsfam-email-smtp' ), $items );
		if ( ! empty( $exam['at'] ) ) {
			/* translators: %s: how long ago. */
			$ans['text']     .= ' ' . sprintf( __( '(Read %s ago.)', 'dadsfam-email-smtp' ), human_time_diff( (int) $exam['at'] ) );
			$ans['actions'][] = self::act( 'doctor', __( 'Read them again', 'dadsfam-email-smtp' ) );
		}
		$ans['suggest'][] = self::sug( 'spam' );
		return $ans;
	}

	/**
	 * "Why do my emails go to spam?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_spam( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$exam = DFSMTP_Brain::examination();
		$by   = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			$by[ $c['id'] ] = $c;
		}
		$items = array();
		$worst = null;
		foreach ( array( 'spf', 'dkim', 'dmarc', 'sender', 'return_path' ) as $id ) {
			if ( isset( $by[ $id ] ) && in_array( $by[ $id ]['status'], array( 'fail', 'warn' ), true ) ) {
				$c    = $by[ $id ];
				$item = array(
					'title' => $c['title'],
					'text'  => $c['detail'],
					'steps' => array_slice( (array) ( $c['steps'] ?? array() ), 0, 4 ),
					'tone'  => 'fail' === $c['status'] ? 'bad' : 'warn',
				);
				if ( ! empty( $c['record'] ) ) {
					$item['record'] = array(
						'name'  => (string) ( $c['record']['name'] ?? '' ),
						'type'  => (string) ( $c['record']['type'] ?? 'TXT' ),
						'value' => (string) ( $c['record']['value'] ?? '' ),
					);
				}
				$items[] = $item;
				if ( null === $worst || 'fail' === $c['status'] ) {
					$worst = $worst && 'fail' === $worst['status'] ? $worst : $c;
				}
			}
		}
		$rep = 0;
		if ( self::has_col( 'diagnosis' ) ) {
			$rep = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'failed' AND diagnosis LIKE %s AND sent_at >= %s", array( 'reputation.%', self::db_datetime( time() - 30 * DAY_IN_SECONDS ) ), 'get_var' );
		}
		$bounces     = count( (array) ( DFSMTP_Brain_Pulse::snapshot()['bounces'] ?? array() ) );
		$ans_bounces = false;

		$lead = __( 'I cannot see inside your recipients\' inboxes, but I can check what spam filters check.', 'dadsfam-email-smtp' );
		if ( empty( $by['spf'] ) && empty( $by['dkim'] ) && empty( $by['dmarc'] ) ) {
			$ans              = self::out( 'spam', $lead . ' ' . __( 'The most important part is your domain\'s SPF, DKIM and DMARC records, and I have not read them yet.', 'dadsfam-email-smtp' ), 'info' );
			$ans['actions'][] = self::act( 'doctor', __( 'Check them now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
			return $ans;
		}
		if ( $worst ) {
			/* translators: %s: the problem. */
			$text = $lead . ' ' . sprintf( __( 'The most likely reason: %s.', 'dadsfam-email-smtp' ), self::lc( rtrim( $worst['title'], '.' ) ) );
			$tone = 'fail' === $worst['status'] ? 'bad' : 'warn';
		} else {
			$text = $lead . ' ' . __( 'Your setup passes: SPF, DKIM and DMARC are right and you send from your own domain. When mail still lands in spam, it is usually the content (one big image, a link shortener, "free" in the subject) or the receiving side\'s history with your domain, which improves as people open and reply.', 'dadsfam-email-smtp' );
			$tone = 'good';
		}
		if ( $rep > 0 ) {
			/* translators: %d: number of emails. */
			$text .= ' ' . sprintf( _n( 'In the last 30 days %d email was refused by a spam filter outright.', 'In the last 30 days %d emails were refused by spam filters outright.', $rep, 'dadsfam-email-smtp' ), $rep );
			$tone  = 'good' === $tone ? 'warn' : $tone;
		}
		if ( $bounces >= 5 ) {
			/* translators: %d: number of addresses. */
			$text       .= ' ' . sprintf( __( 'Your site also keeps writing to %d addresses that do not exist, which spam filters count against you.', 'dadsfam-email-smtp' ), $bounces );
			$ans_bounces = true;
		}
		$ans = self::out( 'spam', $text, $tone );
		if ( ! empty( $items ) ) {
			$ans['cards'][] = self::listing( __( 'What to put right', 'dadsfam-email-smtp' ), $items );
		}
		$ans['cards'][]   = self::steps(
			__( 'What always helps', 'dadsfam-email-smtp' ),
			array(
				__( 'Send from an address at your own domain, the same one your mail account uses.', 'dadsfam-email-smtp' ),
				__( 'Keep SPF, DKIM and DMARC in place (I check them every day).', 'dadsfam-email-smtp' ),
				__( 'Stop writing to addresses that bounce.', 'dadsfam-email-smtp' ),
				__( 'Ask customers to add your address to their contacts: one "not spam" click teaches their filter.', 'dadsfam-email-smtp' ),
			)
		);
		$ans['actions'][] = self::act( 'doctor', __( 'Check everything again', 'dadsfam-email-smtp' ) );
		if ( ! empty( $ans_bounces ) ) {
			$ans['suggest'][] = self::sug( 'bounces' );
		}
		$ans['suggest'][] = self::sug( 'dns' );
		$ans['suggest'][] = self::sug( 'from' );
		return $ans;
	}

	/**
	 * "Send a test email."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_test( array $q, array $ctx ): array {
		unset( $ctx );
		$to = (string) ( $q['entities']['emails'][0] ?? '' );
		if ( '' === $to ) {
			$user = wp_get_current_user();
			$to   = $user && $user->exists() ? (string) $user->user_email : (string) get_option( 'admin_email' );
		}
		/* translators: %s: address. */
		$ans = self::out( 'test', sprintf( __( 'I will send a test email to %s and show you the whole conversation with your mail server.', 'dadsfam-email-smtp' ), $to ), 'info' );
		/* translators: %s: address. */
		$ans['actions'][] = self::act( 'send_test', sprintf( __( 'Send it to %s', 'dadsfam-email-smtp' ), $to ), array( 'to' => $to ), array( 'primary' => true ) );
		$ans['actions'][] = self::link( __( 'More tests', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-test' ) );
		return $ans;
	}

	/**
	 * "Send the failed emails again."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_resend( array $q, array $ctx ): array {
		unset( $ctx );
		$held = (bool) preg_match( '/\b(?:held|blocked|paused|staging|waiting)\b/', (string) $q['text'] );
		$rows = array();
		if ( ! empty( $q['ref'] ) ) {
			$ids  = array_slice( array_map( 'intval', (array) ( ! empty( $q['ref_failed'] ) ? $q['ref_failed'] : $q['ref'] ) ), 0, 50 );
			$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows = self::rows( array( array( "id IN ({$in})", $ids ) ), 50 );
		} else {
			$who    = array();
			$meta   = array();
			$target = self::target_where( $q, $who, $meta );
			$rng    = self::range( $q, empty( $target ) ? 'last_7_day' : 'last_30_day' );
			$status = $held ? "status IN ('blocked','deferred','held')" : "status = 'failed'";
			$rows   = self::rows( array( array( $status, array() ), $rng['sql'], $target, self::not_own() ), 100 );
		}
		$can   = array();
		$never = 0;
		foreach ( $rows as $row ) {
			$it = self::item( $row );
			if ( 'failed' === $it['status'] && $it['permanent'] ) {
				++$never;
				continue;
			}
			$can[] = $it;
		}
		if ( empty( $can ) ) {
			$text = $never > 0
				? ( 1 === $never
					? __( 'The one failed email can never be delivered as it is (its address is missing or does not exist), so there is nothing to send again.', 'dadsfam-email-smtp' )
					/* translators: %d: number of emails. */
					: sprintf( __( 'None of the %d failed emails can be delivered as they are (their addresses are missing or do not exist), so there is nothing to send again.', 'dadsfam-email-smtp' ), $never ) )
				: __( 'Nothing is waiting to be sent again.', 'dadsfam-email-smtp' );
			$ans              = self::out( 'resend', $text, 'good' );
			$ans['suggest'][] = self::sug( 'failures' );
			return $ans;
		}
		$n   = count( $can );
		$ids = wp_list_pluck( $can, 'id' );
		$ok  = self::server_ok();
		/* translators: %d: number of emails. */
		$text = sprintf( _n( '%d email can be sent again.', '%d emails can be sent again.', $n, 'dadsfam-email-smtp' ), $n );
		if ( $never > 0 ) {
			/* translators: %d: number of emails. */
			$text .= ' ' . sprintf( _n( 'I left out %d that can never be delivered as it is.', 'I left out %d that can never be delivered as they are.', $never, 'dadsfam-email-smtp' ), $never );
		}
		$tone    = 'info';
		$ans_fix = null;
		$reasons = self::reasons( array_values( array_filter( $rows, static fn( $r ) => 'failed' === $r->status ) ) );
		if ( ! empty( $reasons ) && DFSMTP_Brain_Errors::AFTER_FIX === $reasons[0]['reading']['retry'] && false === $ok ) {
			/* translators: %s: the reason. */
			$text .= ' ' . sprintf( __( 'But they failed because %s, and your mail server is still turning emails down, so fix that first or they will fail again.', 'dadsfam-email-smtp' ), self::lc( rtrim( $reasons[0]['reading']['title'], '.' ) ) );
			$tone  = 'warn';
			$fix   = DFSMTP_Brain_Doctor::fix_for_reading( $reasons[0]['reading'] );
			if ( $fix ) {
				$b = self::from_action( $fix, true );
				if ( $b ) {
					$ans_fix = $b;
				}
			}
		}
		$ans = self::out( 'resend', $text, $tone );
		if ( ! empty( $ans_fix ) ) {
			$ans['actions'][] = $ans_fix;
		}
		$ans['actions'][] = self::act(
			'resend',
			/* translators: %d: number of emails. */
			1 === $n ? __( 'Send it again', 'dadsfam-email-smtp' ) : sprintf( __( 'Send all %d again', 'dadsfam-email-smtp' ), $n ),
			array( 'ids' => array_slice( $ids, 0, 50 ) ),
			array_merge(
				empty( $ans_fix ) ? array( 'primary' => true ) : array(),
				/* translators: %d: number of emails. */
				$n > 1 ? array( 'confirm' => sprintf( __( 'Send %d emails again now?', 'dadsfam-email-smtp' ), $n ) ) : array()
			)
		);
		$items = array();
		foreach ( array_slice( $can, 0, 10 ) as $it ) {
			$it['action'] = self::act( 'resend', __( 'Send again', 'dadsfam-email-smtp' ), array( 'ids' => array( $it['id'] ) ) );
			$items[]      = $it;
		}
		$ans['cards'][]  = self::emails( __( 'Waiting', 'dadsfam-email-smtp' ), $items );
		$ans['remember'] = array(
			'ids'    => $ids,
			'failed' => $ids,
		);
		return $ans;
	}

	/**
	 * "What have you changed?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_diary( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$diary = array_reverse( DFSMTP_Brain::diary() );
		$mode  = DFSMTP_Brain::settings()['mode'];
		if ( empty( $diary ) ) {
			$text             = 'autopilot' === $mode
				? __( 'I have not changed anything yet. On Autopilot I fix what is safe by myself, and every change shows up here with an Undo.', 'dadsfam-email-smtp' )
				: __( 'I have not changed anything. In "Ask me first" mode nothing about how your email is sent changes until you tap a fix.', 'dadsfam-email-smtp' );
			$ans              = self::out( 'diary', $text, 'info' );
			$ans['suggest'][] = self::sug( 'fix' );
			return $ans;
		}
		$in_place = array_values( array_filter( $diary, static fn( $e ) => ! empty( $e['changes'] ) && empty( $e['undone'] ) ) );
		/* translators: 1: entries, 2: still in place. */
		$ans   = self::out( 'diary', sprintf( __( '%1$d things in my diary; %2$d changes are still in place, each one undoable.', 'dadsfam-email-smtp' ), count( $diary ), count( $in_place ) ), 'info' );
		$items = array();
		$who   = array(
			'you'       => __( 'you', 'dadsfam-email-smtp' ),
			'autopilot' => __( 'Autopilot', 'dadsfam-email-smtp' ),
			'assistant' => __( 'you, through Ask', 'dadsfam-email-smtp' ),
			'ability'   => __( 'an AI assistant', 'dadsfam-email-smtp' ),
		);
		foreach ( array_slice( $diary, 0, 8 ) as $e ) {
			$item = array(
				'title' => (string) $e['title'],
				'text'  => (string) $e['message'],
				/* translators: 1: how long ago, 2: who. */
				'meta'  => sprintf( __( '%1$s ago · by %2$s', 'dadsfam-email-smtp' ), human_time_diff( (int) $e['at'] ), $who[ $e['by'] ] ?? $e['by'] ) . ( ! empty( $e['undone'] ) ? ' · ' . __( 'undone', 'dadsfam-email-smtp' ) : '' ),
				'tone'  => ! empty( $e['undone'] ) ? 'info' : ( 'note' === $e['op'] ? 'warn' : 'good' ),
			);
			if ( ! empty( $e['changes'] ) && empty( $e['undone'] ) ) {
				$warn           = DFSMTP_Brain_Admin::undo_warning( (array) $e );
				$item['action'] = self::act( 'undo', __( 'Undo', 'dadsfam-email-smtp' ), array( 'entry' => (int) $e['id'] ), '' !== $warn ? array( 'confirm' => $warn ) : array() );
			}
			$items[] = $item;
		}
		$ans['cards'][] = self::listing( __( 'Diary', 'dadsfam-email-smtp' ), $items );
		if ( count( $in_place ) >= 2 ) {
			$ans['actions'][] = self::act( 'undo_all', __( 'Undo everything', 'dadsfam-email-smtp' ), array(), array( 'confirm' => __( 'Put back every setting I changed that you have not changed since?', 'dadsfam-email-smtp' ) ) );
		}
		$ans['remember'] = array( 'entry' => ! empty( $in_place ) ? (int) $in_place[0]['id'] : 0 );
		return $ans;
	}

	/**
	 * "Undo that."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_undo( array $q, array $ctx ): array {
		unset( $q );
		$entry = null;
		$want  = (int) ( $ctx['entry'] ?? 0 );
		foreach ( array_reverse( DFSMTP_Brain::diary() ) as $e ) {
			if ( empty( $e['changes'] ) || ! empty( $e['undone'] ) ) {
				continue;
			}
			if ( $want > 0 && (int) $e['id'] !== $want ) {
				continue;
			}
			$entry = $e;
			break;
		}
		if ( ! $entry && $want > 0 ) {
			return self::a_undo( array(), array() );
		}
		if ( ! $entry ) {
			$ans              = self::out( 'undo', __( 'There is nothing to undo: every change I made has been undone, or I have not changed anything.', 'dadsfam-email-smtp' ), 'info' );
			$ans['suggest'][] = self::sug( 'diary' );
			return $ans;
		}
		/* translators: 1: what changed, 2: how long ago. */
		$ans              = self::out( 'undo', sprintf( __( 'The last change was "%1$s", %2$s ago. Undo it?', 'dadsfam-email-smtp' ), (string) $entry['title'], human_time_diff( (int) $entry['at'] ) ), 'info' );
		$ans['cards'][]   = self::listing(
			__( 'It changed', 'dadsfam-email-smtp' ),
			array(
				array(
					'title' => (string) $entry['message'],
					'text'  => self::changes_text( (array) $entry['changes'] ),
					'tone'  => 'info',
				),
			)
		);
		$ans['actions'][] = self::act( 'undo', __( 'Undo it', 'dadsfam-email-smtp' ), array( 'entry' => (int) $entry['id'] ), array( 'primary' => true ) );
		$ans['suggest'][] = self::sug( 'diary' );
		return $ans;
	}

	/**
	 * Setting changes in words ("Port: 465 → 587").
	 *
	 * @param array $changes key => [ before, after ].
	 * @return string
	 */
	public static function changes_text( array $changes ): string {
		$names = array(
			'host'             => __( 'Server', 'dadsfam-email-smtp' ),
			'port'             => __( 'Port', 'dadsfam-email-smtp' ),
			'encryption'       => __( 'Encryption', 'dadsfam-email-smtp' ),
			'username'         => __( 'Username', 'dadsfam-email-smtp' ),
			'from_email'       => __( 'From address', 'dadsfam-email-smtp' ),
			'dkim_selector'    => __( 'DKIM selector', 'dadsfam-email-smtp' ),
			'blocking_mode'    => __( 'Staging mode', 'dadsfam-email-smtp' ),
			'log_enabled'      => __( 'Logging', 'dadsfam-email-smtp' ),
			'suppression_list' => __( 'Suppression list', 'dadsfam-email-smtp' ),
		);
		$crypt = array(
			'tls'  => 'TLS',
			'ssl'  => 'SSL',
			'none' => __( 'none', 'dadsfam-email-smtp' ),
		);
		$out   = array();
		foreach ( $changes as $key => $pair ) {
			$show  = static function ( $v ) use ( $key, $crypt ) {
				if ( is_bool( $v ) ) {
					return $v ? __( 'on', 'dadsfam-email-smtp' ) : __( 'off', 'dadsfam-email-smtp' );
				}
				if ( null === $v || '' === $v ) {
					return __( '(empty)', 'dadsfam-email-smtp' );
				}
				$v = (string) $v;
				if ( 'encryption' === $key && isset( $crypt[ strtolower( $v ) ] ) ) {
					return $crypt[ strtolower( $v ) ];
				}
				return false !== strpos( $v, "\n" ) ? sprintf( /* translators: %d: lines. */ _n( '%d address', '%d addresses', substr_count( $v, "\n" ) + 1, 'dadsfam-email-smtp' ), substr_count( $v, "\n" ) + 1 ) : $v;
			};
			$out[] = ( $names[ $key ] ?? $key ) . ': ' . $show( $pair[0] ?? null ) . ' → ' . $show( $pair[1] ?? null );
		}
		return implode( ' · ', $out );
	}

	/**
	 * "Turn Autopilot on."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_autopilot( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$mode = DFSMTP_Brain::settings()['mode'];
		$what = __( 'On Autopilot I fix what is safe by myself: I switch to a connection only after it has just signed in with your own password, use the DKIM selector your domain really publishes, send from the address your mail server accepts, rebuild the log table and put lost schedules back. I keep watching each change and put it back if it makes things worse. Everything goes in the diary with an Undo, and anything I undo or you turn down twice, I go back to asking about.', 'dadsfam-email-smtp' );
		if ( 'autopilot' === $mode ) {
			$ans              = self::out( 'autopilot', __( 'Autopilot is already on.', 'dadsfam-email-smtp' ) . ' ' . $what, 'good' );
			$ans['actions'][] = self::act( 'mode', __( 'Ask me first instead', 'dadsfam-email-smtp' ), array( 'value' => 'ask' ) );
			$ans['suggest'][] = self::sug( 'diary' );
			return $ans;
		}
		$ans              = self::out( 'autopilot', $what, 'info' );
		$ans['actions'][] = self::act( 'mode', __( 'Turn Autopilot on', 'dadsfam-email-smtp' ), array( 'value' => 'autopilot' ), array( 'primary' => true ) );
		return $ans;
	}

	/**
	 * "Ask me before you change anything."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_ask_mode( array $q, array $ctx ): array {
		unset( $q, $ctx );
		if ( 'ask' === DFSMTP_Brain::settings()['mode'] ) {
			return self::out( 'ask_mode', __( 'That is how I work now: I prepare every fix and explain it, and nothing about how your email is sent changes until you tap it.', 'dadsfam-email-smtp' ), 'good' );
		}
		$ans              = self::out( 'ask_mode', __( 'I will keep checking and preparing fixes, but nothing about how your email is sent will change until you tap it.', 'dadsfam-email-smtp' ), 'info' );
		$ans['actions'][] = self::act( 'mode', __( 'Ask me first', 'dadsfam-email-smtp' ), array( 'value' => 'ask' ), array( 'primary' => true ) );
		return $ans;
	}

	/**
	 * "Pause DadsFam AI."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_brain_off( array $q, array $ctx ): array {
		unset( $q, $ctx );
		if ( 'off' === DFSMTP_Brain::settings()['mode'] ) {
			$ans              = self::out( 'brain_off', __( 'I am already paused: I am not checking or changing anything. Your email keeps working as it is.', 'dadsfam-email-smtp' ), 'info' );
			$ans['actions'][] = self::act( 'mode', __( 'Wake me up', 'dadsfam-email-smtp' ), array( 'value' => 'ask' ), array( 'primary' => true ) );
			return $ans;
		}
		$ans              = self::out( 'brain_off', __( 'Paused, I stop checking your email and change nothing until you switch me back on. Your email keeps working exactly as it is; you just will not hear from me when it breaks.', 'dadsfam-email-smtp' ), 'warn' );
		$ans['actions'][] = self::act( 'mode', __( 'Pause DadsFam AI', 'dadsfam-email-smtp' ), array( 'value' => 'off' ), array( 'confirm' => __( 'Pause DadsFam AI? It stops watching your email until you switch it back on.', 'dadsfam-email-smtp' ) ) );
		$ans['actions'][] = self::act( 'mode', __( 'Ask me first instead', 'dadsfam-email-smtp' ), array( 'value' => 'ask' ) );
		return $ans;
	}

	/**
	 * "Stop all email going out."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_pause_mail( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s = DFSMTP_Brain_Doctor::settings();
		if ( ! empty( $s['blocking_mode'] ) ) {
			$ans              = self::out( 'pause_mail', __( 'Email is already paused (staging mode is on): nothing goes out, and every email is logged so you can send it later.', 'dadsfam-email-smtp' ), 'warn' );
			$ans['actions'][] = self::act(
				'apply',
				__( 'Start sending again', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'blocking_off',
					'args' => array(),
				)
			);
			return $ans;
		}
		$ans              = self::out( 'pause_mail', __( 'This stops every email your site sends (order receipts, password resets, contact forms) until you switch it back on. Each one is still logged, so you can send them later.', 'dadsfam-email-smtp' ), 'warn' );
		$ans['actions'][] = self::act(
			'apply',
			__( 'Pause all email', 'dadsfam-email-smtp' ),
			array(
				'op'   => 'blocking_on',
				'args' => array(),
			),
			array( 'confirm' => __( 'Stop every outgoing email until you switch it back on?', 'dadsfam-email-smtp' ) )
		);
		$ans['suggest'][] = self::sug( 'suppress', __( 'Only stop emailing one address', 'dadsfam-email-smtp' ) );
		return $ans;
	}

	/**
	 * "Start sending email again."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_resume_mail( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s = DFSMTP_Brain_Doctor::settings();
		if ( empty( $s['blocking_mode'] ) ) {
			$ans              = self::out( 'resume_mail', __( 'Email is not paused: it is going out normally.', 'dadsfam-email-smtp' ), 'good' );
			$ans['suggest'][] = self::sug( 'status' );
			return $ans;
		}
		$held = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'blocked' AND sent_at >= %s", array( self::db_datetime( time() - 30 * DAY_IN_SECONDS ) ), 'get_var' );
		$text = __( 'Staging mode is on, so nothing is going out.', 'dadsfam-email-smtp' );
		if ( $held > 0 ) {
			/* translators: %d: number of emails. */
			$text .= ' ' . sprintf( _n( '%d email was held back in the last 30 days; once sending is back on you can send it.', '%d emails were held back in the last 30 days; once sending is back on you can send them.', $held, 'dadsfam-email-smtp' ), $held );
		}
		$ans              = self::out( 'resume_mail', $text, 'warn' );
		$ans['actions'][] = self::act(
			'apply',
			__( 'Start sending again', 'dadsfam-email-smtp' ),
			array(
				'op'   => 'blocking_off',
				'args' => array(),
			),
			array( 'primary' => true )
		);
		if ( $held > 0 ) {
			$ans['suggest'][] = self::sug( 'resend', __( 'Send the held-back emails', 'dadsfam-email-smtp' ) );
		}
		return $ans;
	}

	/**
	 * "Stop emailing bob@example.com."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_suppress( array $q, array $ctx ): array {
		unset( $ctx );
		$addr = array_values( array_filter( (array) $q['entities']['emails'], 'is_email' ) );
		$s    = DFSMTP_Brain_Doctor::settings();
		$list = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $s['suppression_list'] ?? '' ) ) ) ) );
		$new  = array_values( array_diff( $addr, $list ) );
		if ( empty( $new ) ) {
			/* translators: %s: addresses. */
			$ans              = self::out( 'suppress', sprintf( __( '%s is already on your suppression list: nothing is sent there.', 'dadsfam-email-smtp' ), self::and_list( $addr ) ), 'good' );
			$ans['actions'][] = self::act(
				'apply',
				__( 'Email it again', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'unsuppress',
					'args' => array( 'addresses' => $addr ),
				)
			);
			return $ans;
		}
		/* translators: %s: addresses. */
		$ans              = self::out( 'suppress', sprintf( __( 'Once %s is on your suppression list, your site sends it nothing at all, from any plugin. Each held-back email is still logged.', 'dadsfam-email-smtp' ), self::and_list( $new ) ), 'info' );
		$ans['actions'][] = self::act(
			'apply',
			__( 'Stop emailing it', 'dadsfam-email-smtp' ),
			array(
				'op'   => 'suppress',
				'args' => array( 'addresses' => $new ),
			),
			array( 'primary' => true )
		);
		return $ans;
	}

	/**
	 * "Email bob@example.com again."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_unsuppress( array $q, array $ctx ): array {
		unset( $ctx );
		$addr = array_values( array_filter( (array) $q['entities']['emails'], 'is_email' ) );
		$s    = DFSMTP_Brain_Doctor::settings();
		$list = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $s['suppression_list'] ?? '' ) ) ) ) );
		$on   = array_values( array_intersect( $addr, $list ) );
		if ( empty( $on ) ) {
			/* translators: %s: addresses. */
			return self::out( 'unsuppress', sprintf( __( '%s is not on your suppression list, so nothing stops your site emailing it.', 'dadsfam-email-smtp' ), self::and_list( $addr ) ), 'good' );
		}
		/* translators: %s: addresses. */
		$ans              = self::out( 'unsuppress', sprintf( __( '%s is on your suppression list. Take it off and your site emails it again.', 'dadsfam-email-smtp' ), self::and_list( $on ) ), 'info' );
		$ans['actions'][] = self::act(
			'apply',
			__( 'Email it again', 'dadsfam-email-smtp' ),
			array(
				'op'   => 'unsuppress',
				'args' => array( 'addresses' => $on ),
			),
			array( 'primary' => true )
		);
		return $ans;
	}

	/**
	 * "Are there typing mistakes in addresses?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_typos( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$typos = (array) ( DFSMTP_Brain_Pulse::snapshot()['typos'] ?? array() );
		if ( empty( $typos ) ) {
			return self::out( 'typos', __( 'No typing mistakes: every domain your site wrote to in the last 4 weeks looks right.', 'dadsfam-email-smtp' ), 'good' );
		}
		/* translators: %d: number of domains. */
		$ans   = self::out( 'typos', sprintf( _n( '%d address domain looks mistyped. Those emails can never arrive, so correct the address where it was typed (the order, form entry or user profile).', '%d address domains look mistyped. Those emails can never arrive, so correct the addresses where they were typed (the order, form entry or user profile).', count( $typos ), 'dadsfam-email-smtp' ), count( $typos ) ), 'warn' );
		$items = array();
		foreach ( array_slice( $typos, 0, 10 ) as $t ) {
			$items[] = array(
				/* translators: 1: typed domain, 2: probable domain. */
				'title'  => sprintf( __( '%1$s — probably %2$s', 'dadsfam-email-smtp' ), $t['domain'], $t['meant'] ),
				/* translators: %d: number of emails. */
				'meta'   => sprintf( _n( '%d email', '%d emails', (int) $t['emails'], 'dadsfam-email-smtp' ), (int) $t['emails'] ),
				'text'   => '',
				'tone'   => 'warn',
				'action' => self::link( __( 'See them', 'dadsfam-email-smtp' ), self::logs_url( '@' . $t['domain'] ) ),
			);
		}
		$ans['cards'][]   = self::listing( __( 'Mistyped domains', 'dadsfam-email-smtp' ), $items );
		$ans['suggest'][] = self::sug( 'bounces' );
		return $ans;
	}

	/**
	 * "Which addresses do not exist?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_bounces( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$bounces = (array) ( DFSMTP_Brain_Pulse::snapshot()['bounces'] ?? array() );
		if ( empty( $bounces ) ) {
			return self::out( 'bounces', __( 'None: no mail server has told me an address of yours does not exist in the last 4 weeks.', 'dadsfam-email-smtp' ), 'good' );
		}
		/* translators: %d: number of addresses. */
		$ans   = self::out( 'bounces', sprintf( _n( '%d address your site writes to does not exist or refuses mail. Every email to it fails, and spam filters count those failures against you.', '%d addresses your site writes to do not exist or refuse mail. Every email to them fails, and spam filters count those failures against you.', count( $bounces ), 'dadsfam-email-smtp' ), count( $bounces ) ), 'warn' );
		$items = array();
		$all   = array();
		foreach ( array_slice( $bounces, 0, 12 ) as $b ) {
			$all[]   = $b['address'];
			$items[] = array(
				'title'  => $b['address'],
				/* translators: 1: why, 2: times. */
				'meta'   => sprintf( _n( '%1$s · %2$d time', '%1$s · %2$d times', (int) $b['times'], 'dadsfam-email-smtp' ), $b['why'], (int) $b['times'] ),
				'text'   => '',
				'tone'   => 'warn',
				'action' => self::act(
					'apply',
					__( 'Stop emailing it', 'dadsfam-email-smtp' ),
					array(
						'op'   => 'suppress',
						'args' => array( 'addresses' => array( $b['address'] ) ),
					)
				),
			);
		}
		$ans['cards'][]   = self::listing( __( 'Addresses that bounce', 'dadsfam-email-smtp' ), $items );
		$ans['actions'][] = self::act(
			'apply',
			1 === count( $all )
				? __( 'Stop emailing it', 'dadsfam-email-smtp' )
				/* translators: %d: number of addresses. */
				: sprintf( __( 'Stop emailing all %d', 'dadsfam-email-smtp' ), count( $all ) ),
			array(
				'op'   => 'suppress',
				'args' => array( 'addresses' => $all ),
			),
			array(
				'primary' => true,
				/* translators: %d: number of addresses. */
				'confirm' => sprintf( _n( 'Add %d address to your suppression list? You can undo this.', 'Add %d addresses to your suppression list? You can undo this.', count( $all ), 'dadsfam-email-smtp' ), count( $all ) ),
			)
		);
		return $ans;
	}

	/**
	 * "Has my site stopped sending?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_quiet( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s     = DFSMTP_Brain_Doctor::settings();
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$exam  = DFSMTP_Brain::examination();
		$by    = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			$by[ $c['id'] ] = $c;
		}
		if ( ! empty( $s['blocking_mode'] ) ) {
			$ans              = self::out( 'quiet', __( 'Yes: email is paused (staging mode is on), so nothing goes out. Every email is still logged.', 'dadsfam-email-smtp' ), 'bad' );
			$ans['actions'][] = self::act(
				'apply',
				__( 'Start sending again', 'dadsfam-email-smtp' ),
				array(
					'op'   => 'blocking_off',
					'args' => array(),
				),
				array( 'primary' => true )
			);
			return $ans;
		}
		if ( isset( $by['takeover'] ) && 'fail' === $by['takeover']['status'] ) {
			$ans = self::out( 'quiet', $by['takeover']['title'] . '. ' . $by['takeover']['detail'], 'bad' );
			if ( ! empty( $by['takeover']['steps'] ) ) {
				$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $by['takeover']['steps'] );
			}
			$ans['actions'][] = self::link( __( 'Open Plugins', 'dadsfam-email-smtp' ), admin_url( 'plugins.php' ) );
			return $ans;
		}
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			if ( 'silence' === ( $a['type'] ?? '' ) ) {
				$f   = DFSMTP_Brain::findings();
				$hit = null;
				foreach ( $f as $one ) {
					if ( 'silence-' . $a['stream'] === $one['id'] ) {
						$hit = $one;
					}
				}
				if ( $hit ) {
					$ans = self::out( 'quiet', $hit['title'] . '. ' . $hit['text'], 'critical' === $hit['severity'] ? 'bad' : 'warn' );
					foreach ( (array) $hit['actions'] as $i => $act ) {
						$b = self::from_action( (array) $act, 0 === $i );
						if ( $b ) {
							$ans['actions'][] = $b;
						}
					}
					return $ans;
				}
			}
		}
		$last = (array) ( $pulse['last'] ?? array() );
		if ( empty( $last['at'] ) ) {
			$ans = self::out( 'quiet', __( 'Your site has not sent anything I can see. Send a test to make sure email works at all.', 'dadsfam-email-smtp' ), 'warn' );
		} else {
			/* translators: 1: how long ago, 2: subject. */
			$text  = sprintf( __( 'No: your site last sent an email %1$s ago ("%2$s").', 'dadsfam-email-smtp' ), human_time_diff( DFSMTP_Brain::db_time( (string) $last['at'] ) ), wp_html_excerpt( (string) $last['subject'], 60, '…' ) );
			$text .= ' ' . ( ! empty( $pulse['learned'] )
				? __( 'That is normal for your site at this time; I warn you as soon as a kind of email stays quiet for longer than usual.', 'dadsfam-email-smtp' )
				: __( 'I am still learning what is normal for your site, so I cannot say yet whether that is unusual.', 'dadsfam-email-smtp' ) );
			$ans   = self::out( 'quiet', $text, 'good' );
		}
		$ans['actions'][] = self::act( 'send_test', __( 'Send a test email', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
		$ans['suggest'][] = self::sug( 'streams' );
		$ans['suggest'][] = self::sug( 'rhythm' );
		return $ans;
	}

	/**
	 * "Is my mail server slow?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_slow( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$lat   = (array) ( $pulse['latency'] ?? array() );
		$probe = DFSMTP_Brain::state()['probe'] ?? null;
		$rec   = (int) ( $lat['recent'] ?? 0 );
		$base  = (int) ( $lat['baseline'] ?? 0 );
		if ( $rec <= 0 ) {
			$text = __( 'Not enough emails yet to time your mail server.', 'dadsfam-email-smtp' );
			if ( is_array( $probe ) && ! empty( $probe['ok'] ) ) {
				/* translators: %s: milliseconds. */
				$text .= ' ' . sprintf( __( 'The last time I checked, it answered and accepted the sign-in in %s ms.', 'dadsfam-email-smtp' ), number_format_i18n( (int) $probe['ms'] ) );
			}
			$ans              = self::out( 'slow', $text, 'info' );
			$ans['actions'][] = self::act( 'probe', __( 'Time it now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
			return $ans;
		}
		$slow = $base > 0 && $rec > max( 3000, 3 * $base );
		/* translators: %s: milliseconds. */
		$text = sprintf( __( 'Each email takes about %s ms to hand over to your mail server', 'dadsfam-email-smtp' ), number_format_i18n( $rec ) );
		/* translators: %s: milliseconds. */
		$text .= $base > 0 ? sprintf( __( ', against a usual %s ms.', 'dadsfam-email-smtp' ), number_format_i18n( $base ) ) : '.';
		if ( $slow ) {
			$text .= ' ' . __( 'That is slow: pages that send email (checkout, contact forms) wait for it. A busy or far-away mail server, or a host throttling outgoing connections, does this.', 'dadsfam-email-smtp' );
		} elseif ( $rec < 1500 ) {
			$text .= ' ' . __( 'That is quick.', 'dadsfam-email-smtp' );
		} else {
			$text .= ' ' . __( 'That is fine, if not quick.', 'dadsfam-email-smtp' );
		}
		$ans              = self::out( 'slow', $text, $slow ? 'warn' : 'good' );
		$ans['actions'][] = self::act( 'probe', __( 'Time it now', 'dadsfam-email-smtp' ) );
		$ans['suggest'][] = self::sug( 'connection' );
		return $ans;
	}

	/**
	 * "How is my email set up?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_settings( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s = DFSMTP_Brain_Doctor::settings();
		if ( empty( $s['host'] ) ) {
			$ans              = self::out( 'settings', __( 'Email is not set up yet: WordPress is using the server\'s own mail, which most hosts block or which lands in spam.', 'dadsfam-email-smtp' ), 'bad' );
			$ans['actions'][] = self::link( __( 'Set up email', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
			return $ans;
		}
		$preset = DFSMTP_Mailer::get_provider_preset( (string) ( $s['provider'] ?? 'smtp' ) );
		$prov   = (string) ( $preset['label'] ?? $preset['name'] ?? ucfirst( (string) ( $s['provider'] ?? 'smtp' ) ) );
		$enc    = array(
			'tls'  => __( 'TLS (STARTTLS)', 'dadsfam-email-smtp' ),
			'ssl'  => __( 'SSL', 'dadsfam-email-smtp' ),
			'none' => __( 'none', 'dadsfam-email-smtp' ),
		);
		/* translators: 1: provider, 2: host, 3: port. */
		$ans              = self::out( 'settings', sprintf( __( 'Your site sends through %1$s: %2$s on port %3$d.', 'dadsfam-email-smtp' ), $prov, (string) $s['host'], (int) ( $s['port'] ?? 587 ) ), 'info' );
		$keep             = (int) ( $s['log_retention_days'] ?? 0 );
		$enc_key          = (string) ( $s['encryption'] ?? 'tls' );
		$enc_label        = $enc[ $enc_key ] ?? $enc_key;
		$enc_tone         = ( 'none' === $enc_key ) ? 'warn' : '';
		$rows             = array(
			array( __( 'Provider', 'dadsfam-email-smtp' ), $prov ),
			array( __( 'Server', 'dadsfam-email-smtp' ), (string) $s['host'] . ':' . (int) ( $s['port'] ?? 587 ) ),
			array( __( 'Encryption', 'dadsfam-email-smtp' ), $enc_label, $enc_tone ),
			array( __( 'Signs in as', 'dadsfam-email-smtp' ), ! empty( $s['auth'] ) ? (string) ( $s['username'] ?? '' ) : __( 'does not sign in', 'dadsfam-email-smtp' ) ),
			array( __( 'From', 'dadsfam-email-smtp' ), trim( (string) ( $s['from_name'] ?? '' ) . ' <' . (string) ( $s['from_email'] ?? '' ) . '>' ) ),
			array( __( 'Reply-To', 'dadsfam-email-smtp' ), '' !== (string) ( $s['reply_to'] ?? '' ) ? sprintf( /* translators: %s: address. */ __( '%s, when an email has none of its own', 'dadsfam-email-smtp' ), (string) $s['reply_to'] ) : __( 'each email\'s own, or the From address', 'dadsfam-email-smtp' ) ),
			array( __( 'Logging', 'dadsfam-email-smtp' ), ! empty( $s['log_enabled'] ) ? ( $keep > 0 ? sprintf( /* translators: %d: days. */ __( 'on, keeps %d days', 'dadsfam-email-smtp' ), $keep ) : __( 'on, keeps everything', 'dadsfam-email-smtp' ) ) : __( 'off', 'dadsfam-email-smtp' ), empty( $s['log_enabled'] ) ? 'warn' : '' ),
			array( __( 'Staging mode', 'dadsfam-email-smtp' ), ! empty( $s['blocking_mode'] ) ? __( 'on: nothing is sent', 'dadsfam-email-smtp' ) : __( 'off', 'dadsfam-email-smtp' ), ! empty( $s['blocking_mode'] ) ? 'bad' : '' ),
			array( __( 'Failure alerts', 'dadsfam-email-smtp' ), ! empty( $s['failure_alert'] ) ? __( 'on', 'dadsfam-email-smtp' ) : __( 'off', 'dadsfam-email-smtp' ) ),
		);
		$modes            = array(
			'ask'       => __( 'Ask me first', 'dadsfam-email-smtp' ),
			'autopilot' => __( 'Autopilot', 'dadsfam-email-smtp' ),
			'off'       => __( 'Paused', 'dadsfam-email-smtp' ),
		);
		$rows[]           = array( __( 'DadsFam AI', 'dadsfam-email-smtp' ), $modes[ DFSMTP_Brain::settings()['mode'] ] ?? '' );
		$ans['cards'][]   = self::facts( __( 'Your settings', 'dadsfam-email-smtp' ), $rows );
		$ans['actions'][] = self::link( __( 'Open Settings', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
		$ans['suggest'][] = self::sug( 'connection' );
		$ans['suggest'][] = self::sug( 'doctor' );
		return $ans;
	}

	/**
	 * "Which address do my emails come from?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_from( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s    = DFSMTP_Brain_Doctor::settings();
		$from = (string) ( $s['from_email'] ?? '' );
		$name = (string) ( $s['from_name'] ?? '' );
		if ( '' === $from ) {
			$ans              = self::out( 'from', __( 'No From address is set, so each plugin uses its own, which mail servers often refuse. Set one under Settings → Sender Identity.', 'dadsfam-email-smtp' ), 'warn' );
			$ans['actions'][] = self::link( __( 'Open Settings', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
			return $ans;
		}
		/* translators: 1: name, 2: address. */
		$text    = sprintf( __( 'Every email goes out from %1$s <%2$s>. I set it on all of them, whatever plugin sends, because mail servers turn down addresses that are not yours.', 'dadsfam-email-smtp' ), '' !== $name ? $name : get_bloginfo( 'name' ), $from );
		$tone    = 'good';
		$ans_fix = null;
		foreach ( (array) ( DFSMTP_Brain::examination()['checks'] ?? array() ) as $c ) {
			if ( 'sender' === $c['id'] && in_array( $c['status'], array( 'fail', 'warn' ), true ) ) {
				$text .= ' ' . $c['title'] . '. ' . $c['detail'];
				$tone  = 'fail' === $c['status'] ? 'bad' : 'warn';
				if ( ! empty( $c['fix'] ) ) {
					$b = self::from_action( (array) $c['fix'], true );
					if ( $b ) {
						$ans_fix = $b;
					}
				}
			}
		}
		$ans = self::out( 'from', $text, $tone );
		if ( ! empty( $ans_fix ) ) {
			$ans['actions'][] = $ans_fix;
		}
		$ans['actions'][] = self::link( __( 'Change it', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
		$ans['suggest'][] = self::sug( 'reply_to' );
		$ans['suggest'][] = self::sug( 'spam' );
		return $ans;
	}

	/**
	 * "Where do replies go?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_reply_to( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s     = DFSMTP_Brain_Doctor::settings();
		$reply = (string) ( $s['reply_to'] ?? '' );
		$from  = (string) ( $s['from_email'] ?? '' );
		$text  = __( 'A reply goes to whoever the email itself names. Contact and enquiry forms usually name the visitor, so when you press Reply the visitor gets it, and only the visitor.', 'dadsfam-email-smtp' );
		$text .= ' ' . ( '' !== $reply
			/* translators: %s: address. */
			? sprintf( __( 'Emails that name nobody use your Reply-To setting, %s.', 'dadsfam-email-smtp' ), $reply )
			/* translators: %s: address. */
			: sprintf( __( 'Emails that name nobody get replies at the From address, %s.', 'dadsfam-email-smtp' ), $from ) );
		$text .= ' ' . __( 'Your Reply-To setting never overrides an email\'s own (that was fixed in 2.1.7).', 'dadsfam-email-smtp' );
		$ans   = self::out( 'reply_to', $text, 'info' );
		if ( self::has_col( 'reply_to' ) ) {
			$own = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE sent_at >= %s AND reply_to <> '' AND reply_to <> %s", array( self::db_datetime( time() - 30 * DAY_IN_SECONDS ), $reply ), 'get_var' );
			if ( $own > 0 ) {
				/* translators: %d: number of emails. */
				$ans['text'] .= ' ' . sprintf( _n( 'In the last 30 days %d email named its own reply address.', 'In the last 30 days %d emails named their own reply address.', $own, 'dadsfam-email-smtp' ), $own );
			}
		}
		$ans['actions'][] = self::link( __( 'Open Settings', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
		$ans['suggest'][] = self::sug( 'from' );
		return $ans;
	}

	/**
	 * "My mail server will not accept the password."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_password( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s       = DFSMTP_Brain_Doctor::settings();
		$reading = DFSMTP_Brain_Errors::read( '535 5.7.8 Authentication credentials invalid', array( 'host' => (string) ( $s['host'] ?? '' ) ) );
		$fails   = 0;
		if ( self::has_col( 'diagnosis' ) ) {
			$fails = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'failed' AND diagnosis LIKE %s AND sent_at >= %s", array( 'credentials.%', self::db_datetime( time() - 7 * DAY_IN_SECONDS ) ), 'get_var' );
		}
		$probe = DFSMTP_Brain::state()['probe'] ?? null;
		if ( $fails > 0 ) {
			/* translators: %d: number of emails. */
			$text = sprintf( _n( 'Your mail server turned the sign-in down for %d email this week.', 'Your mail server turned the sign-in down for %d emails this week.', $fails, 'dadsfam-email-smtp' ), $fails );
			$tone = 'bad';
		} elseif ( is_array( $probe ) && ! empty( $probe['ok'] ) ) {
			/* translators: %s: how long ago. */
			$text = sprintf( __( 'Your sign-in works: your mail server accepted it %s ago.', 'dadsfam-email-smtp' ), human_time_diff( (int) ( DFSMTP_Brain::state()['last_probe'] ?? time() ) ) );
			$tone = 'good';
		} else {
			$text = __( 'Here is what your provider needs to accept the sign-in.', 'dadsfam-email-smtp' );
			$tone = 'info';
		}
		$ans = self::out( 'password', $text . ' ' . $reading['what'], $tone );
		if ( ! empty( $reading['steps'] ) ) {
			$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $reading['steps'] );
		}
		$ans['actions'][] = self::link( __( 'Change the password', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
		$ans['actions'][] = self::act( 'probe', __( 'Test the sign-in now', 'dadsfam-email-smtp' ), array(), 'bad' === $tone ? array() : array( 'primary' => true ) );
		return $ans;
	}

	/**
	 * "Send me a weekly report."
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_letter( array $q, array $ctx ): array {
		unset( $ctx );
		$b  = DFSMTP_Brain::settings();
		$to = (string) ( $q['entities']['emails'][0] ?? ( '' !== $b['letter_to'] ? $b['letter_to'] : get_option( 'admin_email' ) ) );
		if ( ! empty( $b['letter'] ) ) {
			/* translators: %s: address. */
			$ans              = self::out( 'letter', sprintf( __( 'The weekly letter is on: every Monday at 07:00 it goes to %s, with what worked, what failed and why, what I fixed and what needs you.', 'dadsfam-email-smtp' ), '' !== $b['letter_to'] ? $b['letter_to'] : get_option( 'admin_email' ) ), 'good' );
			$ans['actions'][] = self::act( 'letter_send', __( 'Send one now', 'dadsfam-email-smtp' ), array() );
			$ans['actions'][] = self::act( 'letter', __( 'Switch it off', 'dadsfam-email-smtp' ), array( 'on' => false ) );
			return $ans;
		}
		/* translators: %s: address. */
		$ans              = self::out( 'letter', sprintf( __( 'Every Monday at 07:00 I can email %s one short letter: whether email worked, what failed and why, what I fixed by myself, and what needs you.', 'dadsfam-email-smtp' ), $to ), 'info' );
		$ans['actions'][] = self::act(
			'letter',
			__( 'Switch it on', 'dadsfam-email-smtp' ),
			array(
				'on' => true,
				'to' => $to,
			),
			array( 'primary' => true )
		);
		$ans['actions'][] = self::act( 'letter_send', __( 'Send me a sample', 'dadsfam-email-smtp' ), array( 'to' => $to ) );
		return $ans;
	}

	/**
	 * "What have you learned about my site?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_learned( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$days  = (int) ( $pulse['days'] ?? 0 );
		$n     = (int) ( $pulse['emails'] ?? 0 );
		$k     = count( (array) ( $pulse['streams'] ?? array() ) );
		if ( empty( $pulse['learned'] ) ) {
			/* translators: 1: days, 2: emails. */
			$text = sprintf( __( 'I am still learning: so far I have read %1$d days and %2$s emails. I need about a week and 30 emails to know what is normal for your site; until then I only warn about failures, not about quiet spells or surges.', 'dadsfam-email-smtp' ), $days, number_format_i18n( $n ) );
			$ans  = self::out( 'learned', $text, 'info' );
		} else {
			/* translators: 1: days, 2: emails, 3: kinds. */
			$text = sprintf( _n( 'I know %1$d days of your email: %2$s emails of %3$d kind. Here is what is normal for your site, so I can tell you the moment something is not.', 'I know %1$d days of your email: %2$s emails of %3$d kinds. Here is what is normal for your site, so I can tell you the moment something is not.', $k, 'dadsfam-email-smtp' ), $days, number_format_i18n( $n ), $k );
			$ans  = self::out( 'learned', $text, 'good' );
		}
		$normal = array();
		foreach ( (array) ( $pulse['streams'] ?? array() ) as $st ) {
			if ( ! empty( $st['regular'] ) ) {
				$normal[] = array(
					'title' => $st['label'],
					/* translators: %s: per day. */
					'text'  => sprintf( __( 'about %s a day', 'dadsfam-email-smtp' ), number_format_i18n( (float) $st['per_day'], (float) $st['per_day'] < 10 ? 1 : 0 ) ),
					'tone'  => 'good',
				);
			}
		}
		$lat = (array) ( $pulse['latency'] ?? array() );
		if ( (int) ( $lat['baseline'] ?? 0 ) > 0 ) {
			$normal[] = array(
				'title' => __( 'Your mail server', 'dadsfam-email-smtp' ),
				/* translators: %s: milliseconds. */
				'text'  => sprintf( __( 'takes about %s ms per email', 'dadsfam-email-smtp' ), number_format_i18n( (int) $lat['baseline'] ) ),
				'tone'  => 'good',
			);
		}
		if ( ! empty( $normal ) ) {
			$ans['cards'][] = self::listing( __( 'Normal for you', 'dadsfam-email-smtp' ), array_slice( $normal, 0, 8 ) );
		}
		$ans['cards'][] = self::listing(
			__( 'What I watch for', 'dadsfam-email-smtp' ),
			array(
				array(
					'title' => __( 'Failures', 'dadsfam-email-smtp' ),
					'text'  => __( 'More failing than is normal for your site, or three in a row. I look into it within a minute and talk to your mail server to find out why.', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Quiet spells', 'dadsfam-email-smtp' ),
					'text'  => __( 'A kind of email that stays quiet far longer than your site\'s own rhythm allows: the sign another plugin has taken over, or a form has stopped working.', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Surges', 'dadsfam-email-smtp' ),
					'text'  => __( 'Far more email in an hour than ever happens at that time: a form being used to send spam, or a plugin stuck in a loop.', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Your setup', 'dadsfam-email-smtp' ),
					'text'  => __( 'Every day: a real sign-in to your mail server (nothing sent), its certificate, and your SPF, DKIM and DMARC.', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
			)
		);
		$taught         = array();
		foreach ( DFSMTP_Brain::lessons() as $l ) {
			if ( ! empty( $l['asks'] ) || empty( $l['on'] ) ) {
				$taught[] = array(
					'title' => $l['label'],
					'text'  => empty( $l['on'] ) ? __( 'you switched this off', 'dadsfam-email-smtp' ) : __( 'you undid or turned this down, so I ask first', 'dadsfam-email-smtp' ),
					'tone'  => 'warn',
				);
			}
		}
		if ( ! empty( $taught ) ) {
			$ans['cards'][] = self::listing( __( 'What you have taught me', 'dadsfam-email-smtp' ), $taught );
		}
		$ans['suggest'][] = self::sug( 'rhythm' );
		$ans['suggest'][] = self::sug( 'streams' );
		$ans['suggest'][] = self::sug( 'privacy', __( 'Do you send any of this anywhere?', 'dadsfam-email-smtp' ) );
		return $ans;
	}

	/**
	 * "What is new?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_whats_new( array $q, array $ctx ): array {
		unset( $q, $ctx );
		/* translators: %s: version. */
		$ans              = self::out( 'whats_new', sprintf( __( 'You are on DadsFam SMTP %s. New in 2.2: me.', 'dadsfam-email-smtp' ), DFSMTP_VERSION ), 'info' );
		$ans['cards'][]   = self::steps(
			__( 'DadsFam AI', 'dadsfam-email-smtp' ),
			array(
				__( 'Reads every failure the way your mail server meant it, in plain English, with what to do.', 'dadsfam-email-smtp' ),
				__( 'Checks everything every day: a real sign-in (nothing sent), the certificate, SPF, DKIM and DMARC.', 'dadsfam-email-smtp' ),
				__( 'Learns your site\'s rhythm and warns about failures, quiet spells and surges.', 'dadsfam-email-smtp' ),
				__( 'Fixes what is safe (on Autopilot by itself), proves each fix first and keeps an Undo for all of them.', 'dadsfam-email-smtp' ),
				__( 'Answers questions like this one, from your own log, on your own server.', 'dadsfam-email-smtp' ),
			)
		);
		$ans['actions'][] = self::link( __( 'Full changelog', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-changelog' ) );
		$ans['suggest'][] = self::sug( 'help' );
		return $ans;
	}

	/**
	 * "Did they open it?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_opens( array $q, array $ctx ): array {
		$ids    = array_slice( array_map( 'intval', (array) ( ! empty( $q['ref'] ) ? $q['ref'] : ( $ctx['ids'] ?? array() ) ) ), 0, 50 );
		$who    = array();
		$meta   = array();
		$target = self::target_where( $q, $who, $meta );
		if ( ! empty( $target ) ) {
			$rows = self::rows( array( $target, array( "status = 'sent'", array() ), self::range( $q, 'last_30_day' )['sql'] ), 20 );
		} elseif ( ! empty( $ids ) ) {
			$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows = self::rows( array( array( "id IN ({$in}) AND status = 'sent'", $ids ) ), 20 );
		} else {
			$rows = array();
		}
		$tracking = (int) self::query( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE open_count > 0 AND sent_at >= %s', array( self::db_datetime( time() - 30 * DAY_IN_SECONDS ) ), 'get_var' ) > 0;
		$caveat   = __( 'Many email apps block the tracking image, so "not opened" never proves an email was not read.', 'dadsfam-email-smtp' );
		if ( empty( $rows ) ) {
			$text = $tracking
				? __( 'Tell me whose email to look at: give me an address or a name.', 'dadsfam-email-smtp' )
				: __( 'Opens are only counted when open tracking is on, which DadsFam SMTP PRO adds, and nothing has been tracked here in the last 30 days.', 'dadsfam-email-smtp' );
			$ans  = self::out( 'opens', $text . ' ' . $caveat, 'info' );
			return $ans;
		}
		$it = self::item( $rows[0] );
		if ( $it['opens'] > 0 ) {
			/* translators: 1: subject, 2: times opened. */
			$text = sprintf( _n( 'Yes: "%1$s" has been opened %2$d time.', 'Yes: "%1$s" has been opened %2$d times.', $it['opens'], 'dadsfam-email-smtp' ), $it['subject'], $it['opens'] );
			if ( $it['clicks'] > 0 ) {
				/* translators: %d: clicks. */
				$text .= ' ' . sprintf( _n( 'A link in it was clicked %d time.', 'Links in it were clicked %d times.', $it['clicks'], 'dadsfam-email-smtp' ), $it['clicks'] );
			}
			$ans = self::out( 'opens', $text, 'good' );
		} else {
			$text = $tracking
				/* translators: %s: subject. */
				? sprintf( __( 'Not that I can see: "%s" has no recorded opens.', 'dadsfam-email-smtp' ), $it['subject'] ) . ' ' . $caveat
				: __( 'I cannot tell: open tracking is not on (DadsFam SMTP PRO adds it).', 'dadsfam-email-smtp' );
			$ans = self::out( 'opens', $text, 'info' );
		}
		$ans['cards'][] = self::emails( __( 'The email', 'dadsfam-email-smtp' ), array( $it ) );
		return $ans;
	}

	/**
	 * "Are my order emails going out?" — one kind of email.
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_stream( array $q, array $ctx ): array {
		unset( $ctx );
		$g = self::stream_group( $q );
		if ( ! $g ) {
			return self::a_streams( $q, array() );
		}
		$rng                  = self::range( $q );
		list( $where, $vals ) = self::where( array( self::stream_where( $g ), $rng['sql'] ) );
		$rows                 = self::query( 'SELECT status, COUNT(*) AS n, MAX(sent_at) AS last FROM ' . self::table() . " WHERE {$where} GROUP BY status", $vals );
		$n                    = array(
			'sent'   => 0,
			'failed' => 0,
		);
		$last                 = '';
		foreach ( (array) $rows as $row ) {
			$n[ (string) $row->status ] = (int) $row->n;
			if ( (string) $row->last > $last ) {
				$last = (string) $row->last;
			}
		}
		if ( 0 === array_sum( $n ) ) {
			list( $w2, $v2 ) = self::where( array( self::stream_where( $g ) ) );
			$ever            = (string) self::query( 'SELECT MAX(sent_at) FROM ' . self::table() . " WHERE {$w2}", $v2, 'get_var' );
			if ( '' !== $ever ) {
				/* translators: 1: kind of email, 2: time range, 3: how long ago. */
				$text = sprintf( __( 'No %1$s went out %2$s. The last one was %3$s ago.', 'dadsfam-email-smtp' ), $g['label'], $rng['label'], human_time_diff( DFSMTP_Brain::db_time( $ever ) ) );
			} else {
				/* translators: %s: kind of email. */
				$text = sprintf( __( 'I have never seen your site send %s.', 'dadsfam-email-smtp' ), $g['label'] );
			}
			if ( ! empty( $g['wc'] ) ) {
				$text .= ' ' . ( class_exists( 'WooCommerce' )
					? __( 'If orders came in, check the emails are switched on under WooCommerce → Settings → Emails.', 'dadsfam-email-smtp' )
					: __( 'WooCommerce is not active on this site.', 'dadsfam-email-smtp' ) );
			}
			$ans              = self::out( 'stream', $text, 'warn' );
			$ans['actions'][] = self::act( 'send_test', __( 'Send a test email', 'dadsfam-email-smtp' ) );
			$ans['suggest'][] = self::sug( 'streams' );
			return $ans;
		}
		if ( $n['failed'] > 0 ) {
			/* translators: 1: number sent, 2: kind, 3: time range, 4: number failed. */
			$text = sprintf( __( 'Mostly: %1$s %2$s went out %3$s, but %4$s failed.', 'dadsfam-email-smtp' ), number_format_i18n( $n['sent'] ), $g['label'], $rng['label'], number_format_i18n( $n['failed'] ) );
			$tone = 'warn';
		} else {
			/* translators: 1: number sent, 2: kind, 3: time range. */
			$text = sprintf( __( 'Yes: %1$s %2$s went out %3$s and none failed.', 'dadsfam-email-smtp' ), number_format_i18n( $n['sent'] ), $g['label'], $rng['label'] );
			$tone = 'good';
		}
		if ( '' !== $last ) {
			/* translators: %s: how long ago. */
			$text .= ' ' . sprintf( __( 'The last one went %s ago.', 'dadsfam-email-smtp' ), human_time_diff( DFSMTP_Brain::db_time( $last ) ) );
		}
		$ans  = self::out( 'stream', $text, $tone );
		$list = self::rows( array( self::stream_where( $g ), $rng['sql'] ), 6 );
		if ( ! empty( $list ) ) {
			$ans['cards'][] = self::emails( __( 'The latest', 'dadsfam-email-smtp' ), $list );
		}
		if ( $n['failed'] > 0 ) {
			$failed           = self::rows( array( self::stream_where( $g ), $rng['sql'], array( "status = 'failed'", array() ) ), 100 );
			$ans['remember']  = array(
				'ids'    => wp_list_pluck( $list, 'id' ),
				'failed' => wp_list_pluck( $failed, 'id' ),
				'stream' => $g['key'],
			);
			$ans['suggest'][] = self::sug( 'why_failed', __( 'Why did they fail?', 'dadsfam-email-smtp' ) );
			$ans['suggest'][] = self::sug( 'resend', __( 'Send the failed ones again', 'dadsfam-email-smtp' ) );
		}
		$ans['suggest'][] = self::sug( 'count', __( 'How many last month?', 'dadsfam-email-smtp' ) );
		return $ans;
	}

	/**
	 * "Do you send my data anywhere?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_privacy( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$ans              = self::out( 'privacy', __( 'No. I run inside your own WordPress, on your own server. I do not use OpenAI, ChatGPT, Claude or any other outside service, there is no API key, and nothing about your email leaves your site.', 'dadsfam-email-smtp' ), 'good' );
		$ans['cards'][]   = self::steps(
			__( 'How I work', 'dadsfam-email-smtp' ),
			array(
				__( 'I read your own email log and settings, in your own database.', 'dadsfam-email-smtp' ),
				__( 'I understand questions with a language engine built into the plugin: it knows email words, forgives typing mistakes and learns from the suggestions you pick.', 'dadsfam-email-smtp' ),
				__( 'The only connections I make are to your own mail server (to test the sign-in, without sending anything) and to public DNS (to read your SPF, DKIM and DMARC).', 'dadsfam-email-smtp' ),
				__( 'Switch me off completely with define( \'DFSMTP_BRAIN_OFF\', true ); in wp-config.php.', 'dadsfam-email-smtp' ),
			)
		);
		$ans['suggest'][] = self::sug( 'help' );
		return $ans;
	}

	/**
	 * "Can you reach my mail server?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_connection( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$s     = DFSMTP_Brain_Doctor::settings();
		$st    = DFSMTP_Brain::state();
		$probe = $st['probe'] ?? null;
		if ( empty( $s['host'] ) ) {
			$ans              = self::out( 'connection', __( 'There is no mail server to reach yet: email is not set up.', 'dadsfam-email-smtp' ), 'bad' );
			$ans['actions'][] = self::link( __( 'Set up email', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-settings' ) );
			return $ans;
		}
		if ( is_array( $probe ) && time() - (int) ( $st['last_probe'] ?? 0 ) < HOUR_IN_SECONDS ) {
			$ans = self::probe_answer( $probe, (int) ( $st['last_probe'] ?? time() ) );
		} else {
			/* translators: %s: host. */
			$ans = self::out( 'connection', sprintf( __( 'I will talk to %s the way your site does: connect, encrypt, sign in with your password and check it would take an email from your address. Nothing is sent.', 'dadsfam-email-smtp' ), (string) $s['host'] ), 'info' );
		}
		$ans['actions'][] = self::act( 'probe', __( 'Check it now', 'dadsfam-email-smtp' ), array(), array( 'primary' => true ) );
		return $ans;
	}

	/**
	 * A probe of the mail server, in words.
	 *
	 * @param array $probe Probe (public).
	 * @param int   $at    When it was taken.
	 * @return array
	 */
	public static function probe_answer( array $probe, int $at = 0 ): array {
		$s    = DFSMTP_Brain_Doctor::settings();
		$host = (string) ( $probe['host'] ?? ( $s['host'] ?? '' ) );
		$ago  = $at > 0 && time() - $at > 90 ? ' ' . sprintf( /* translators: %s: how long ago. */ __( '(Checked %s ago.)', 'dadsfam-email-smtp' ), human_time_diff( $at ) ) : '';
		if ( ! empty( $probe['ok'] ) ) {
			/* translators: 1: host, 2: milliseconds. */
			$ans   = self::out( 'connection', sprintf( __( 'Yes: %1$s answered, encrypted the connection and accepted your sign-in in %2$s ms. Nothing was sent.', 'dadsfam-email-smtp' ), $host, number_format_i18n( (int) ( $probe['ms'] ?? 0 ) ) ) . $ago, 'good' );
			$facts = array();
			if ( ! empty( $probe['tls'] ) ) {
				$facts[] = array( __( 'Encryption', 'dadsfam-email-smtp' ), (string) ( is_array( $probe['tls'] ) ? ( $probe['tls']['protocol'] ?? 'TLS' ) : 'TLS' ), 'good' );
			}
			if ( ! empty( $probe['cert']['expires'] ) ) {
				/* translators: %s: date. */
				$facts[] = array( __( 'Certificate', 'dadsfam-email-smtp' ), sprintf( __( 'valid until %s', 'dadsfam-email-smtp' ), wp_date( get_option( 'date_format', 'j M Y' ), (int) $probe['cert']['expires'] ) ), 'good' );
			}
			if ( ! empty( $probe['auth_method'] ) ) {
				$facts[] = array( __( 'Sign-in', 'dadsfam-email-smtp' ), (string) $probe['auth_method'], 'good' );
			}
			if ( ! empty( $facts ) ) {
				$ans['cards'][] = self::facts( __( 'Your mail server', 'dadsfam-email-smtp' ), $facts );
			}
			return $ans;
		}
		$reading = DFSMTP_Brain_Errors::read( (string) ( $probe['error'] ?? '' ), array( 'host' => $host ) );
		/* translators: 1: host, 2: what went wrong. */
		$ans = self::out( 'connection', sprintf( __( 'No: %1$s did not let me through. %2$s.', 'dadsfam-email-smtp' ), $host, rtrim( $reading['title'], '.' ) ) . ' ' . $reading['what'] . $ago, 'bad' );
		if ( ! empty( $reading['steps'] ) ) {
			$ans['cards'][] = self::steps( __( 'What to do', 'dadsfam-email-smtp' ), (array) $reading['steps'] );
		}
		$fix = DFSMTP_Brain_Doctor::fix_for_reading( $reading );
		if ( $fix ) {
			$b = self::from_action( $fix, true );
			if ( $b ) {
				$ans['actions'][] = $b;
			}
		}
		return $ans;
	}

	/**
	 * "What does PRO add?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_pro( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$active = DFSMTP_Admin::is_pro();
		$text   = $active
			? __( 'DadsFam SMTP PRO is active on this site: backup connections that take over when your main server fails, routing rules, automatic retries, open and click tracking, webhooks and a sending limit.', 'dadsfam-email-smtp' )
			: __( 'DadsFam SMTP PRO is an optional add-on with backup connections that take over when your main server fails, routing rules, automatic retries, open and click tracking, webhooks and a sending limit. Everything in this plugin, me included, works fully without it.', 'dadsfam-email-smtp' );
		$ans    = self::out( 'pro', $text, 'info' );
		if ( ! $active ) {
			$ans['actions'][] = self::link( __( 'About the add-on', 'dadsfam-email-smtp' ), admin_url( 'admin.php?page=dfsmtp-addons' ) );
		}
		return $ans;
	}

	/**
	 * "What can you do?"
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_help( array $q, array $ctx ): array {
		unset( $q, $ctx );
		$ans            = self::out( 'help', __( 'Ask me anything about your site\'s email, the way you would ask a person. I answer from your own email log and settings, and nothing changes until you tap a button.', 'dadsfam-email-smtp' ), 'info' );
		$ans['cards'][] = self::listing(
			__( 'For example', 'dadsfam-email-smtp' ),
			array(
				array(
					'title' => __( 'Is it working?', 'dadsfam-email-smtp' ),
					'text'  => __( '"Is my email working?" · "Are order emails going out?" · "Has my site stopped sending?"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'One person or order', 'dadsfam-email-smtp' ),
					'text'  => __( '"Did sarah@example.com get her receipt?" · "Did order 1234 go out?" · "Emails to gmail.com yesterday"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Failures', 'dadsfam-email-smtp' ),
					'text'  => __( '"Why did emails fail this week?" · "What does 535 mean?" · paste any error · "Send the failed ones again"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Spam and setup', 'dadsfam-email-smtp' ),
					'text'  => __( '"Why do my emails go to spam?" · "Is my SPF right?" · "Check everything" · "Where do replies go?"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Numbers', 'dadsfam-email-smtp' ),
					'text'  => __( '"How many emails last month?" · "What does my site send?" · "When is it busiest?"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
				array(
					'title' => __( 'Do something', 'dadsfam-email-smtp' ),
					'text'  => __( '"Send a test" · "Stop emailing bob@example.com" · "Pause all email" · "Undo the last change" · "Turn Autopilot on"', 'dadsfam-email-smtp' ),
					'tone'  => 'info',
				),
			)
		);
		foreach ( array_slice( DFSMTP_Brain_Ask::starters(), 0, 5 ) as $s ) {
			$ans['suggest'][] = $s;
		}
		return $ans;
	}

	/**
	 * Hello, and thank you.
	 *
	 * @param array $q   Question.
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function a_hello( array $q, array $ctx ): array {
		unset( $ctx );
		if ( preg_match( '/\b(?:thank|thanks|thx|ty|cheers|shot|lekker|dankie|ngiyabonga|legend|well done|good job|nice one|awesome|great|perfect|brilliant|cool|sharp|sweet)\b/', (string) $q['text'] ) ) {
			$ans = self::out( 'hello', __( 'Any time. I keep watching in the background, and I will tell you the moment something needs you.', 'dadsfam-email-smtp' ), 'good' );
		} else {
			$st   = DFSMTP_Brain::status();
			$user = wp_get_current_user();
			$name = $user && $user->exists() ? ( '' !== (string) $user->first_name ? (string) $user->first_name : (string) $user->display_name ) : '';
			/* translators: %s: first name. */
			$hi  = '' !== $name ? sprintf( __( 'Hi %s!', 'dadsfam-email-smtp' ), $name ) : __( 'Hi!', 'dadsfam-email-smtp' );
			$ans = self::out( 'hello', $hi . ' ' . $st['headline'], $st['state'] );
		}
		foreach ( array_slice( DFSMTP_Brain_Ask::starters(), 0, 4 ) as $s ) {
			$ans['suggest'][] = $s;
		}
		return $ans;
	}

	/**
	 * When nothing fits.
	 *
	 * @param array $q      Question.
	 * @param array $ctx    Context.
	 * @param array $ranked Scores.
	 * @return array
	 */
	private static function a_unknown( array $q, array $ctx, array $ranked = array() ): array {
		unset( $ctx );
		/* translators: %s: the question. */
		$ans  = self::out( 'unknown', sprintf( __( 'I am not sure what you mean by "%s".', 'dadsfam-email-smtp' ), wp_html_excerpt( (string) $q['raw'], 80, '…' ) ) . ' ' . __( 'Is it one of these? Pick one and I will remember it next time.', 'dadsfam-email-smtp' ), 'info' );
		$seen = array();
		foreach ( $ranked as $intent => $score ) {
			if ( $score <= 0 || count( $seen ) >= 3 || in_array( $intent, array( 'hello', 'explain_error', 'explain_code' ), true ) ) {
				continue;
			}
			$seen[]           = $intent;
			$s                = self::sug( $intent );
			$s['teach']       = true;
			$ans['suggest'][] = $s;
		}
		foreach ( array( 'status', 'failures', 'find', 'help' ) as $intent ) {
			if ( count( $ans['suggest'] ) >= 4 || in_array( $intent, $seen, true ) ) {
				continue;
			}
			$s                = self::sug( $intent );
			$s['teach']       = 'help' !== $intent;
			$ans['suggest'][] = $s;
		}

		// Words it does not know may be something to look for.
		$vocab = DFSMTP_Brain_Lang::vocabulary();
		$look  = '';
		foreach ( (array) $q['tokens'] as $t ) {
			if ( strlen( $t ) >= 4 && ! isset( $vocab[ $t ] ) && ! ctype_digit( $t ) && ! in_array( $t, array( 'xemailx', 'xdomainx' ), true ) && strlen( $t ) > strlen( $look ) ) {
				$look = $t;
			}
		}
		if ( '' !== $look ) {
			/* translators: %s: word. */
			$ans['actions'][] = self::link( sprintf( __( 'Search the email log for "%s"', 'dadsfam-email-smtp' ), $look ), self::logs_url( $look ) );
		}
		return $ans;
	}
}
