<?php
/**
 * Restock requests: storing them, confirming them and unsubscribing.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores a restock request, sends the confirmation email for it, handles the
 * confirm and unsubscribe links that go out in emails, and clears requests
 * that are no longer needed.
 *
 * Each request carries its own random token; the token in a link is the only
 * credential needed, so the links work for visitors without an account. Opening
 * a link only shows a button: the change happens on the button's POST, so a mail
 * scanner or a browser prefetching the link cannot confirm or remove anyone.
 *
 * @since 1.4.0
 */
class Subscription {

	/**
	 * The admin-post action behind the confirmation link.
	 *
	 * @since 1.4.0
	 * @var   string
	 */
	const CONFIRM_ACTION = 'wpsp_stock_return_alert_confirm';

	/**
	 * The admin-post action behind the unsubscribe link.
	 *
	 * @since 1.4.0
	 * @var   string
	 */
	const UNSUBSCRIBE_ACTION = 'wpsp_stock_return_alert_unsubscribe';

	/**
	 * Days an unconfirmed request is kept before it is deleted.
	 *
	 * @since 1.4.0
	 * @var   int
	 */
	const UNCONFIRMED_DAYS = 7;

	/**
	 * Days a request is kept after its restock email went out, when the filter does not change it.
	 *
	 * @since 1.4.1
	 * @var   int
	 */
	const NOTIFIED_DAYS = 90;

	/**
	 * Registers the link handlers, for logged-in and logged-out visitors alike.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'admin_post_nopriv_' . self::CONFIRM_ACTION, array( $this, 'handle_confirm' ) );
		add_action( 'admin_post_' . self::CONFIRM_ACTION, array( $this, 'handle_confirm' ) );
		add_action( 'admin_post_nopriv_' . self::UNSUBSCRIBE_ACTION, array( $this, 'handle_unsubscribe' ) );
		add_action( 'admin_post_' . self::UNSUBSCRIBE_ACTION, array( $this, 'handle_unsubscribe' ) );
	}

	/**
	 * Creates a random token for a request.
	 *
	 * @since  1.4.0
	 * @return string
	 */
	public static function new_token(): string {
		return wp_generate_password( 32, false, false );
	}

	/**
	 * Builds the URL of a confirm or unsubscribe link.
	 *
	 * @since  1.4.0
	 * @param  string $action CONFIRM_ACTION or UNSUBSCRIBE_ACTION.
	 * @param  int    $id     Request id.
	 * @param  string $token  The request's token.
	 * @return string
	 */
	public static function link( string $action, int $id, string $token ): string {
		return add_query_arg(
			array(
				'action' => $action,
				'id'     => $id,
				'token'  => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Returns the mail headers that let a mail client offer its own unsubscribe button.
	 *
	 * The second header is the one-click form (RFC 8058): the client POSTs to the link, which this class
	 * answers by removing the request straight away.
	 *
	 * @since  1.4.1
	 * @param  string $unsubscribe_url The request's unsubscribe link.
	 * @return string[]
	 */
	public static function unsubscribe_headers( string $unsubscribe_url ): array {
		return array(
			'List-Unsubscribe: <' . $unsubscribe_url . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);
	}

	/**
	 * Returns a request's token, creating and saving one for requests made before tokens existed.
	 *
	 * @since  1.4.0
	 * @param  object $row Opt-in row with at least id and token.
	 * @return string
	 */
	public static function ensure_token( object $row ): string {
		if ( '' !== (string) $row->token ) {
			return (string) $row->token;
		}

		global $wpdb;
		$token = self::new_token();
		$wpdb->update( $wpdb->prefix . Config::OPTINS_TABLE, array( 'token' => $token ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		return $token;
	}

	/**
	 * Stores a restock request for an address, or finds the one it already has.
	 *
	 * A request that was already emailed is started over: the person is asking again for the next restock,
	 * and without this they would be told "done" and never hear from the shop again. With confirmation on,
	 * that new request has to be confirmed again.
	 *
	 * Two sign-ups for the same address at the same moment can both pass the lookup. Each one inserts, then
	 * looks again, and only the earliest row survives.
	 *
	 * @since  1.4.1
	 * @param  int                  $product_id    Product ID.
	 * @param  string               $email         Validated email address.
	 * @param  bool                 $needs_confirm Whether the address has to be confirmed by email first.
	 * @param  array<string, mixed> $settings      Plugin settings.
	 * @return string 'added' (a new request), 'already' (on the list and confirmed), 'pending' (waiting for the confirmation click), 'mail_error' (the confirmation email could not be sent) or 'error'.
	 */
	public static function add_request( int $product_id, string $email, bool $needs_confirm, array $settings ): string {
		global $wpdb;
		$table = $wpdb->prefix . Config::OPTINS_TABLE;

		$existing = self::find_existing( $product_id, $email );

		if ( ! $existing ) {
			$token    = self::new_token();
			$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
				$table,
				array(
					'product_id' => $product_id,
					'email'      => $email,
					'notified'   => Config::STATE_WAITING,
					'confirmed'  => $needs_confirm ? 0 : 1,
					'token'      => $token,
					'created_at' => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%d', '%d', '%s', '%s' )
			);
			$id       = false === $inserted ? 0 : (int) $wpdb->insert_id;

			// The lookup is repeated after the insert: if another request got in first, theirs is the one that stays.
			$first = self::find_existing( $product_id, $email );
			if ( ! $first ) {
				return 'error';
			}
			if ( $id && (int) $first->id === $id ) {
				return self::start_request( $id, $email, $token, $product_id, $needs_confirm, $settings );
			}
			if ( $id ) {
				$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			}
			$existing = $first;
		}

		if ( Config::STATE_NOTIFIED === (int) $existing->notified ) {
			$token     = self::new_token();
			$restarted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
				$wpdb->prepare(
					'UPDATE %i SET notified = %d, notified_at = NULL, confirmed = %d, token = %s, created_at = %s WHERE id = %d AND notified = %d',
					$table,
					Config::STATE_WAITING,
					$needs_confirm ? 0 : 1,
					$token,
					current_time( 'mysql' ),
					(int) $existing->id,
					Config::STATE_NOTIFIED
				)
			);

			if ( $restarted ) {
				return self::start_request( (int) $existing->id, $email, $token, $product_id, $needs_confirm, $settings );
			}
		}

		if ( (int) $existing->confirmed ) {
			return 'already';
		}

		// Still waiting for the click: send the link again, but at most once an hour per request.
		$resend_key = 'wpsp_stock_return_alert_resend_' . (int) $existing->id;
		if ( false === get_transient( $resend_key ) ) {
			set_transient( $resend_key, 1, HOUR_IN_SECONDS );
			self::send_confirmation( (int) $existing->id, $email, self::ensure_token( $existing ), $product_id, $settings );
		}

		return 'pending';
	}

	/**
	 * Finishes a request that was just created or started over: sends its confirmation, or counts the sign-up.
	 * A request whose confirmation email cannot be sent is removed, because nobody could ever confirm it.
	 *
	 * @since  1.4.1
	 * @param  int                  $id            Request id.
	 * @param  string               $email         The address.
	 * @param  string               $token         The request's token.
	 * @param  int                  $product_id    Product ID.
	 * @param  bool                 $needs_confirm Whether the address has to be confirmed first.
	 * @param  array<string, mixed> $settings      Plugin settings.
	 * @return string 'added' or 'mail_error'.
	 */
	private static function start_request( int $id, string $email, string $token, int $product_id, bool $needs_confirm, array $settings ): string {
		global $wpdb;

		if ( ! $needs_confirm ) {
			return 'added';
		}

		if ( ! self::send_confirmation( $id, $email, $token, $product_id, $settings ) ) {
			// A request nobody can confirm is not worth keeping; the visitor is asked to try again.
			$wpdb->delete( $wpdb->prefix . Config::OPTINS_TABLE, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

			return 'mail_error';
		}

		// The first email has just gone out, so a quick second submit must not send another.
		set_transient( 'wpsp_stock_return_alert_resend_' . $id, 1, HOUR_IN_SECONDS );

		return 'added';
	}

	/**
	 * Finds the earliest request an address has for a product.
	 *
	 * @since  1.4.1
	 * @param  int    $product_id Product ID.
	 * @param  string $email      The address.
	 * @return object|null Row with id, confirmed, notified and token.
	 */
	private static function find_existing( int $product_id, string $email ): ?object {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, confirmed, notified, token FROM %i WHERE product_id = %d AND email = %s ORDER BY id ASC LIMIT 1', $wpdb->prefix . Config::OPTINS_TABLE, $product_id, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		return $row ? $row : null;
	}

	/**
	 * Emails the confirmation link for a new request.
	 *
	 * An address that has already been sent its share of confirmations this hour is not sent another, but
	 * the request is kept and reported as handled, so the visitor sees the same answer either way and the
	 * form cannot be used to tell whether an address is being mailed.
	 *
	 * @since  1.4.0
	 * @param  int                  $id           Request id.
	 * @param  string               $email        The address to confirm.
	 * @param  string               $token        The request's token.
	 * @param  int                  $product_id   Product the request is for.
	 * @param  array<string, mixed> $settings     Plugin settings.
	 * @return bool Whether the email was handed to the mail system (or deliberately held back).
	 */
	public static function send_confirmation( int $id, string $email, string $token, int $product_id, array $settings ): bool {
		if ( ! Abuse_Guard::may_send_confirmation( $email ) ) {
			return true;
		}

		$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		$product_name = $product ? $product->get_name() : '';
		$link         = self::link( self::CONFIRM_ACTION, $id, $token );

		$subject = str_replace( '{product_name}', $product_name, (string) $settings['confirm_subject'] );
		$body    = str_replace( array( '{product_name}', '{confirm_url}' ), array( $product_name, $link ), (string) $settings['confirm_body'] );

		return wp_mail( $email, $subject, $body );
	}

	/**
	 * Confirms a request from the link in the confirmation email.
	 *
	 * A plain visit only shows a button; the request is confirmed when the button is pressed.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public function handle_confirm(): void {
		$row = $this->find_request();
		if ( ! $row ) {
			$this->show_message( esc_html__( 'This link is no longer valid. If you still want an alert, please submit the form again.', 'wpsp-stock-return-alert' ), 0 );
		}

		if ( ! $this->is_post_request() ) {
			$this->show_prompt( self::CONFIRM_ACTION, $row, esc_html__( 'Confirm your email address to get an alert when this product is back in stock.', 'wpsp-stock-return-alert' ), esc_html__( 'Confirm my email address', 'wpsp-stock-return-alert' ) );
		}

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$updated = $wpdb->update(
			$wpdb->prefix . Config::OPTINS_TABLE,
			array( 'confirmed' => 1 ),
			array(
				'id'        => (int) $row->id,
				'confirmed' => 0,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// The product may have been restocked while the confirmation email sat unread; this request would otherwise wait for the restock after that. Only the first use of the link counts.
		if ( $updated ) {
			Activator::queue_if_in_stock( (int) $row->product_id );
		}

		$this->show_message( esc_html__( 'Thank you, your email address is confirmed. We will email you the moment this product is back in stock.', 'wpsp-stock-return-alert' ), (int) $row->product_id );
	}

	/**
	 * Removes a request from the link in a notification email.
	 *
	 * A plain visit only shows a button. A mail client's one-click unsubscribe sends a POST to the same link
	 * and removes the request at once.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public function handle_unsubscribe(): void {
		$row = $this->find_request();
		if ( ! $row ) {
			$this->show_message( esc_html__( 'This link is no longer valid. You may already have been removed from the list.', 'wpsp-stock-return-alert' ), 0 );
		}

		if ( ! $this->is_post_request() ) {
			$this->show_prompt( self::UNSUBSCRIBE_ACTION, $row, esc_html__( 'Stop getting an email when this product is back in stock?', 'wpsp-stock-return-alert' ), esc_html__( 'Unsubscribe', 'wpsp-stock-return-alert' ) );
		}

		global $wpdb;
		$wpdb->delete( $wpdb->prefix . Config::OPTINS_TABLE, array( 'id' => (int) $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		$this->show_message( esc_html__( 'You have been removed from the list and will not be emailed about this product.', 'wpsp-stock-return-alert' ), (int) $row->product_id );
	}

	/**
	 * Deletes the requests that are no longer needed.
	 *
	 * Unconfirmed requests go after seven days. Requests whose restock email went out go after
	 * NOTIFIED_DAYS (change it with the notified_retention_days filter; 0 keeps them): the person asked for
	 * one alert and got it, so the address is not kept longer than that is useful.
	 *
	 * @since  1.4.0
	 * @since  1.4.1 Also deletes requests that were emailed long ago.
	 * @return void
	 */
	public static function purge_unconfirmed(): void {
		global $wpdb;
		$table = $wpdb->prefix . Config::OPTINS_TABLE;

		// created_at is stored in the site's time zone, so the cutoff is too.
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - self::UNCONFIRMED_DAYS * DAY_IN_SECONDS );

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE confirmed = 0 AND created_at < %s', $table, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		/**
		 * Filters how many days a request is kept after its restock email was sent.
		 *
		 * @since 1.4.1
		 * @param int $days Days to keep it. Default 90; 0 keeps requests for ever.
		 */
		$days = (int) apply_filters( 'wpsp_stock_return_alert/notified_retention_days', self::NOTIFIED_DAYS ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- slash format is this plugin family's hook-name convention.
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE notified = %d AND notified_at < %s', $table, Config::STATE_NOTIFIED, wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		}
	}

	/**
	 * Finds the request a confirm or unsubscribe link points to, checking its token.
	 *
	 * @since  1.4.0
	 * @return object|null The opt-in row, or null when the link is wrong.
	 */
	private function find_request(): ?object {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random token in the link is the credential; the visitor is not logged in.
		$id    = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $id || '' === $token ) {
			return null;
		}

		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, product_id, token FROM %i WHERE id = %d', $wpdb->prefix . Config::OPTINS_TABLE, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		if ( ! $row || '' === (string) $row->token || ! hash_equals( (string) $row->token, $token ) ) {
			return null;
		}

		return $row;
	}

	/**
	 * Whether the current request is a POST, the only kind that may change a request.
	 *
	 * @since  1.4.1
	 * @return bool
	 */
	private function is_post_request(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * Shows a page with one button and stops; pressing the button POSTs to the same link.
	 *
	 * @since  1.4.1
	 * @param  string $action  CONFIRM_ACTION or UNSUBSCRIBE_ACTION.
	 * @param  object $row     The request the link points to.
	 * @param  string $text    Already-escaped sentence shown above the button.
	 * @param  string $button  Already-escaped label of the button.
	 * @return void
	 */
	private function show_prompt( string $action, object $row, string $text, string $button ): void {
		$product_id = (int) $row->product_id;
		$url        = $product_id ? get_permalink( $product_id ) : home_url( '/' );
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;

		$html = '';
		if ( $product ) {
			$html .= '<p><strong>' . esc_html( $product->get_name() ) . '</strong></p>';
		}
		$html .= '<p>' . $text . '</p>';
		$html .= '<form method="post" action="' . esc_url( self::link( $action, (int) $row->id, (string) $row->token ) ) . '"><p><button type="submit" class="button button-primary">' . $button . '</button></p></form>';

		// The page carries a secret in its address, so it is not for search engines or other sites to keep.
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		wp_die(
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped above.
			esc_html( get_bloginfo( 'name' ) ),
			array(
				'response'  => 200,
				'link_url'  => esc_url( $url ? $url : home_url( '/' ) ),
				'link_text' => esc_html__( 'Continue', 'wpsp-stock-return-alert' ),
			)
		);
	}

	/**
	 * Shows a short result page and stops.
	 *
	 * @since  1.4.0
	 * @param  string $message    Already-escaped message.
	 * @param  int    $product_id Product to link back to, or 0 for the home page.
	 * @return void
	 */
	private function show_message( string $message, int $product_id ): void {
		$url = $product_id ? get_permalink( $product_id ) : home_url( '/' );

		wp_die(
			wp_kses_post( '<p>' . $message . '</p>' ),
			esc_html( get_bloginfo( 'name' ) ),
			array(
				'response'  => 200,
				'link_url'  => esc_url( $url ? $url : home_url( '/' ) ),
				'link_text' => esc_html__( 'Continue', 'wpsp-stock-return-alert' ),
			)
		);
	}
}
