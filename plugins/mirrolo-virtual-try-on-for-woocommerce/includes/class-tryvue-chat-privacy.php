<?php
/**
 * AI Shopping Assistant — privacy compliance.
 *
 * Everything the module owes a data-subject lives here, in one place:
 *
 *   1. THE DISCLOSURE. A suggested privacy-policy section the store owner can
 *      paste into their own policy page, describing in plain language what
 *      leaves their site and where it goes. They cannot write it themselves —
 *      they do not know.
 *
 *   2. THE EXPORTER. WordPress's Tools → Export Personal Data, wired to the
 *      transcripts held upstream, so a subject access request can actually be
 *      answered.
 *
 *   3. THE ERASER. WordPress's Tools → Erase Personal Data, wired to a real
 *      delete.
 *
 * WHY 2 AND 3 ARE NOT OPTIONAL
 * ────────────────────────────
 * The assistant sends what a shopper types to a third party and keeps a
 * transcript of it, and for a signed-in customer that transcript is tied to
 * their account. That makes the merchant a data controller with obligations —
 * and before this existed they had no way to discharge them, because the data
 * is on our servers, not in their database. A merchant who received "send me
 * my data" or "delete my data" could do nothing but forward the email and hope.
 * WordPress has had the right place for this since 4.9.6; the module simply
 * registered nothing in it.
 *
 * WHAT A MERCHANT CAN HONESTLY PROMISE
 * ────────────────────────────────────
 * A SIGNED-IN customer's conversations are reachable, because the id we store
 * against them is derived from their WordPress account. A GUEST's are not: a
 * guest id is a salted hash of an IP and a user-agent, which is exactly what
 * makes it pseudonymous, and there is no path back from an email address to
 * that hash — not for the store, and not for us. Both the exporter and the
 * eraser SAY so rather than leaving it to be assumed, because a merchant who
 * reports "nothing found" without that sentence is telling their customer
 * something subtly untrue.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Chat_Privacy {

	/** @var TryVue */
	private $plugin;

	/** @var TryVue_Chat */
	private $chat;

	/** Identifier WordPress uses to group our rows in an export/erase run. */
	const SLUG = 'tryvue-chat';

	/**
	 * Upstream timeout for a privacy call, in seconds.
	 *
	 * Longer than a normal admin round-trip: an export walks a shopper's whole
	 * history. Still bounded, because this runs inside an admin request that a
	 * human is watching, and WordPress's own privacy UI will retry a page.
	 */
	const TIMEOUT = 45;

	public function __construct( TryVue $plugin, TryVue_Chat $chat ) {
		$this->plugin = $plugin;
		$this->chat   = $chat;

		add_action( 'admin_init', array( $this, 'register_policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  1. THE DISCLOSURE
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Suggested privacy-policy text for the store's own policy page.
	 *
	 * Settings → Privacy pulls suggestions from every plugin that offers one.
	 * Deliberately describes only what THIS module does, in plain language, and
	 * says what a shopper should do to exercise their rights.
	 *
	 * EVERY SENTENCE HERE IS A PROMISE THE CODE HAS TO KEEP. The retention line
	 * below was false for as long as it existed: it told shoppers their
	 * conversations were deleted after the plan's window while nothing ever
	 * deleted a row. It is true now — TryVue_Chat_Retention on the server
	 * enforces it hourly — and it must not be edited without checking that it
	 * still is.
	 */
	public function register_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content =
			'<p>' . esc_html__( 'This store offers an AI shopping assistant: a chat window where you can ask about products and get recommendations from our catalogue.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p>' .
			'<p><strong>' . esc_html__( 'What is collected', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong> — ' .
			// HONEST ABOUT THE IDENTIFIER. This used to say the IP address was
			// "not stored with the conversation", which was true only on a
			// technicality: what is stored is a salted hash of the IP and the
			// browser's user-agent, which is derived from the IP, is stable for
			// that visitor, and is saved on the conversation. Describing the
			// hash as though the IP simply went unused is the kind of accurate
			// sentence that leaves the reader with a false belief.
			esc_html__( 'the messages you send to the assistant and the replies it gives, any photo you choose to attach, and an identifier that lets the assistant recognise the same conversation when you come back. If you are signed in, that identifier is derived from your customer account and the conversation is linked to it. If you are not signed in, it is a random value stored in your browser, or — if your browser does not keep it — a scrambled fingerprint calculated from your IP address and browser version, which cannot be turned back into either.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p>' .
			'<p><strong>' . esc_html__( 'Who it is shared with', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong> — ' .
			esc_html__( 'messages are processed by TryVue, which passes them to an AI model provider in order to produce a reply. They are not sold, and they are not used to advertise to you.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p>' .
			'<p><strong>' . esc_html__( 'How long it is kept', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong> — ' .
			esc_html__( 'conversations are retained for the period set on this store’s TryVue plan and are then permanently deleted, automatically. You can clear the identifier held in your own browser at any time by choosing “New chat” in the assistant, or by clearing your browser storage for this site.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p>' .
			'<p><strong>' . esc_html__( 'Your rights', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong> — ' .
			esc_html__( 'if you have an account with us, you can ask for a copy of your conversations or have them deleted, and we can carry that out directly. If you used the assistant as a guest, your conversations are not linked to your name or email address and we have no way to find them from those details — clearing your browser storage is what ends that association. Contact us using the details on our contact page.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p>';

		// Already marked up as paragraphs, so no wpautop() — running it over
		// content that carries its own <p> tags is how suggestions come out
		// double-wrapped.
		wp_add_privacy_policy_content(
			__( 'Mirrolo AI Shopping Assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
			wp_kses_post( $content )
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  2. THE EXPORTER
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Register the exporter with WordPress's personal-data tooling.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters[ self::SLUG ] = array(
			'exporter_friendly_name' => __( 'Mirrolo AI Shopping Assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return (array) $exporters;
	}

	/**
	 * Export a shopper's assistant conversations.
	 *
	 * @param string $email_address Subject of the request.
	 * @param int    $page          1-based page (we answer in one).
	 * @return array WordPress exporter response.
	 */
	public function export( $email_address, $page = 1 ) {
		$empty = array( 'data' => array(), 'done' => true );

		// Page 2+ is never reached: the upstream call answers in full, and
		// returning done=true on page 1 is what tells WordPress to stop.
		if ( (int) $page > 1 ) {
			return $empty;
		}

		$visitor = $this->visitor_for_email( $email_address );
		if ( '' === $visitor ) {
			return $empty;
		}

		$result = $this->plugin->api->post(
			'/chat/privacy/export',
			array( 'visitorId' => $visitor ),
			self::TIMEOUT
		);
		if ( is_wp_error( $result ) && 'tryvue_not_activated' === $result->get_error_code() ) {
			// Never connected, so nothing was ever sent. An empty export here is
			// the true answer, not a failure to obtain one.
			return $empty;
		}

		if ( is_wp_error( $result ) ) {
			// FAIL LOUD, NOT EMPTY. An exporter that swallows an upstream error
			// and returns no data tells the administrator "this person has no
			// conversations" — which they will then repeat to the person who
			// asked. Saying nothing is worse than saying "we could not check".
			return array(
				'data' => array( $this->notice_item(
					__( 'Assistant conversations could not be retrieved', 'mirrolo-virtual-try-on-for-woocommerce' ),
					sprintf(
						/* translators: %s: error message from the TryVue service. */
						__( 'The TryVue service could not be reached, so this export does NOT include any AI Shopping Assistant conversations. Please retry the export before replying to the request. (%s)', 'mirrolo-virtual-try-on-for-woocommerce' ),
						$result->get_error_message()
					)
				) ),
				'done' => true,
			);
		}

		$conversations = isset( $result['conversations'] ) && is_array( $result['conversations'] )
			? $result['conversations']
			: array();

		$data = array();
		foreach ( $conversations as $convo ) {
			$item = $this->export_conversation( $convo );
			if ( ! empty( $item ) ) {
				$data[] = $item;
			}
		}

		// Say what a "no results" answer actually means, so the administrator
		// does not report an absence of data as proof of an absence of chats.
		if ( empty( $data ) ) {
			$data[] = $this->notice_item(
				__( 'No assistant conversations found', 'mirrolo-virtual-try-on-for-woocommerce' ),
				__( 'No AI Shopping Assistant conversations are stored for this customer account. Note that conversations held while signed OUT are not linked to any email address and cannot be located from one.', 'mirrolo-virtual-try-on-for-woocommerce' )
			);
		}

		return array( 'data' => $data, 'done' => true );
	}

	/**
	 * Render one conversation as a WordPress export item.
	 *
	 * @param array $convo Conversation as returned upstream.
	 * @return array
	 */
	private function export_conversation( $convo ): array {
		$id = isset( $convo['conversationId'] ) ? sanitize_text_field( (string) $convo['conversationId'] ) : '';
		if ( '' === $id ) {
			return array();
		}

		$fields = array(
			array(
				'name'  => __( 'Conversation started', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'value' => $this->local_time( $convo['startedAt'] ?? '' ),
			),
			array(
				'name'  => __( 'Last activity', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'value' => $this->local_time( $convo['lastActivityAt'] ?? '' ),
			),
		);

		$messages = isset( $convo['messages'] ) && is_array( $convo['messages'] ) ? $convo['messages'] : array();
		foreach ( $messages as $i => $m ) {
			$role = isset( $m['role'] ) && 'assistant' === $m['role']
				? __( 'Assistant', 'mirrolo-virtual-try-on-for-woocommerce' )
				: __( 'You', 'mirrolo-virtual-try-on-for-woocommerce' );

			$value = isset( $m['content'] ) ? (string) $m['content'] : '';

			// Name the products the assistant put in front of them. Part of the
			// record of what they were shown, and meaningless as bare ids.
			$names = array();
			if ( ! empty( $m['products'] ) && is_array( $m['products'] ) ) {
				foreach ( $m['products'] as $p ) {
					if ( ! empty( $p['name'] ) ) {
						$names[] = sanitize_text_field( (string) $p['name'] );
					}
				}
			}
			if ( ! empty( $names ) ) {
				$value .= "\n" . sprintf(
					/* translators: %s: comma-separated product names. */
					__( 'Products shown: %s', 'mirrolo-virtual-try-on-for-woocommerce' ),
					implode( ', ', $names )
				);
			}

			$fields[] = array(
				'name'  => sprintf(
					/* translators: 1: turn number, 2: who spoke, 3: local date and time. */
					__( 'Message %1$d — %2$s (%3$s)', 'mirrolo-virtual-try-on-for-woocommerce' ),
					$i + 1,
					$role,
					$this->local_time( $m['createdAt'] ?? '' )
				),
				'value' => $value,
			);
		}

		return array(
			'group_id'    => self::SLUG . '-conversations',
			'group_label' => __( 'AI Shopping Assistant conversations', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'item_id'     => self::SLUG . '-conversation-' . $id,
			'data'        => $fields,
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  3. THE ERASER
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Register the eraser with WordPress's personal-data tooling.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers[ self::SLUG ] = array(
			'eraser_friendly_name' => __( 'Mirrolo AI Shopping Assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return (array) $erasers;
	}

	/**
	 * Erase a shopper's assistant conversations.
	 *
	 * @param string $email_address Subject of the request.
	 * @param int    $page          1-based page (we answer in one).
	 * @return array WordPress eraser response.
	 */
	public function erase( $email_address, $page = 1 ) {
		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		if ( (int) $page > 1 ) {
			return $response;
		}

		$visitor = $this->visitor_for_email( $email_address );
		if ( '' === $visitor ) {
			// No account behind the address, so nothing of ours is reachable —
			// and the administrator needs to know WHY, not just that nothing
			// happened.
			$response['messages'][] = __( 'No customer account matches this email address, so no AI Shopping Assistant conversations could be located. Conversations held while signed out are not linked to an email address.', 'mirrolo-virtual-try-on-for-woocommerce' );
			return $response;
		}

		$result = $this->plugin->api->post(
			'/chat/privacy/erase',
			array( 'visitorId' => $visitor ),
			self::TIMEOUT
		);

		if ( is_wp_error( $result ) && 'tryvue_not_activated' === $result->get_error_code() ) {
			// A store that never activated a licence has never sent a message to
			// TryVue, so there is genuinely nothing of ours to delete. Reporting
			// that as a FAILED erasure would leave the administrator retrying a
			// request that can never succeed and can never need to.
			$response['messages'][] = __( 'This site has never been connected to TryVue, so no AI Shopping Assistant conversations exist to delete.', 'mirrolo-virtual-try-on-for-woocommerce' );
			return $response;
		}

		if ( is_wp_error( $result ) ) {
			// RETAINED, NOT REMOVED. This is the single most important line in
			// the file: reporting a failed erasure as a completed one is how a
			// store ends up certifying to a regulator that it deleted data it
			// still holds. WordPress renders `items_retained` to the
			// administrator, so the truth reaches a human who can retry.
			$response['items_retained'] = true;
			$response['messages'][]     = sprintf(
				/* translators: %s: error message from the TryVue service. */
				__( 'AI Shopping Assistant conversations were NOT deleted: the TryVue service could not be reached (%s). Please run this erasure again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				$result->get_error_message()
			);
			return $response;
		}

		$removed = isset( $result['conversations'] ) ? (int) $result['conversations'] : 0;
		$turns   = isset( $result['messages'] ) ? (int) $result['messages'] : 0;

		$response['items_removed'] = $removed > 0;
		if ( $removed > 0 ) {
			$response['messages'][] = sprintf(
				/* translators: 1: number of conversations, 2: number of messages. */
				_n(
					'Deleted %1$d AI Shopping Assistant conversation (%2$d messages).',
					'Deleted %1$d AI Shopping Assistant conversations (%2$d messages).',
					$removed, 'mirrolo-virtual-try-on-for-woocommerce' ),
				$removed,
				$turns
			);
		} else {
			$response['messages'][] = __( 'No AI Shopping Assistant conversations were stored for this customer account.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		return $response;
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  Helpers
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * The assistant visitor id behind an email address, or '' when there is none.
	 *
	 * Delegates to TryVue_Chat so the id computed here is provably the SAME one
	 * that was sent upstream while the shopper was chatting. Deriving it a
	 * second time from a copied rule is how an eraser silently deletes nothing:
	 * the request succeeds, zero rows match, and everybody reads that as "there
	 * was nothing to delete".
	 *
	 * @param string $email_address Subject of the request.
	 */
	private function visitor_for_email( $email_address ): string {
		$user = get_user_by( 'email', sanitize_email( (string) $email_address ) );
		if ( ! $user || ! $user->ID ) {
			return '';
		}
		return TryVue_Chat::account_visitor_id( (int) $user->ID );
	}

	/**
	 * Format an upstream ISO timestamp in the site's own timezone.
	 *
	 * A privacy export is read by the merchant and often forwarded to the
	 * shopper; a UTC string is one more thing for both of them to get wrong.
	 *
	 * @param mixed $iso ISO-8601 timestamp from the server.
	 */
	private function local_time( $iso ): string {
		$raw = is_string( $iso ) ? trim( $iso ) : '';
		if ( '' === $raw ) {
			return '';
		}
		$ts = strtotime( $raw );
		if ( ! $ts ) {
			return sanitize_text_field( $raw );
		}
		return (string) wp_date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
			$ts
		);
	}

	/**
	 * A single-field export item used to carry a message to the administrator
	 * (an upstream failure, or an explanation of an empty result).
	 *
	 * @param string $label Field name.
	 * @param string $value Field value.
	 */
	private function notice_item( string $label, string $value ): array {
		return array(
			'group_id'    => self::SLUG . '-conversations',
			'group_label' => __( 'AI Shopping Assistant conversations', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'item_id'     => self::SLUG . '-notice',
			'data'        => array( array( 'name' => $label, 'value' => $value ) ),
		);
	}
}
