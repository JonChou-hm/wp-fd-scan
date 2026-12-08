<?php
/**
 * The post editor's Owldraft Newsletter panel, and what it calls.
 *
 *   Send as email   _owldraft_newsletter_send: whether publishing this post emails it.
 *                   On for a new post opened in the block editor, once the
 *                   site can send (default_on()); off everywhere else.
 *                   Unavailable until the newsletter address can send and
 *                   Setup has run; locked once the post is published,
 *                   because editing a published post never sends it again.
 *                   The sending itself is Owldraft_Newsletter_Send's.
 *   Sent            "Sent to N on date", how it went ("95% delivered ·
 *                   1 bounced", Owldraft_Newsletter_Stats) with a link to the post's
 *                   results, or why it failed and Try again.
 *   Email this post a published post that was never emailed: once, by
 *                   hand, after a confirmation (Owldraft_Newsletter_Send::send_published()).
 *   Send test       the post as it is in the editor, saved or not, to the
 *                   signed-in user's own inbox.
 *   Preview         the same, in a browser tab.
 *
 * The same switch shows once more in the publish check ("Are you ready to
 * publish?"), with how many readers it goes to: the last look before an
 * email that cannot be taken back.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Editor {

	const META_SEND = '_owldraft_newsletter_send';

	const PREVIEW = 'owldraft_newsletter_preview';

	const REST = 'owldraft-newsletter/v1';

	public function __construct() {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'wp_insert_post', array( __CLASS__, 'default_on' ), 10, 3 );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . self::PREVIEW, array( $this, 'preview' ) );
	}

	public function register_meta() {
		$auth = function ( $allowed, $key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};

		register_post_meta(
			'post',
			self::META_SEND,
			array(
				'type'          => 'boolean',
				'single'        => true,
				'default'       => false,
				'show_in_rest'  => true,
				'auth_callback' => $auth,
			)
		);
	}

	/**
	 * New posts are emailed by default, as on Ghost and Substack: "Add New"
	 * in the block editor starts the switch on, once the site can send.
	 * Only there. The meta's own default stays off, so old drafts, an old
	 * post published again, imports, wp-cli and the classic editor (which
	 * has no panel to show it) never email anyone by surprise.
	 */
	public static function default_on( $post_id, $post, $update ) {
		if ( $update || 'post' !== $post->post_type || 'auto-draft' !== $post->post_status ) {
			return;
		}

		if ( ! function_exists( 'use_block_editor_for_post' ) || ! use_block_editor_for_post( $post ) ) {
			return;
		}

		if ( self::readiness()['can_send'] ) {
			update_post_meta( $post_id, self::META_SEND, true );
		}
	}

	/* ---------------------------------------------------------------------
	 * REST.
	 * ------------------------------------------------------------------ */

	public function routes() {
		$can = function ( WP_REST_Request $request ) {
			return current_user_can( 'edit_post', (int) $request['id'] );
		};

		// Sending emails the whole list: only someone who may publish posts.
		$can_send = function ( WP_REST_Request $request ) {
			return current_user_can( 'edit_post', (int) $request['id'] ) && current_user_can( 'publish_posts' );
		};

		register_rest_route(
			self::REST,
			'/posts/(?P<id>\d+)/email',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_status' ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			self::REST,
			'/posts/(?P<id>\d+)/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_retry' ),
				'permission_callback' => $can_send,
			)
		);

		register_rest_route(
			self::REST,
			'/posts/(?P<id>\d+)/email-now',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_email_now' ),
				'permission_callback' => $can_send,
			)
		);

		register_rest_route(
			self::REST,
			'/posts/(?P<id>\d+)/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_test' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * What the panel needs to know: can this site send, and if not, the one
	 * thing to fix; how many readers it reaches; what happened if the post
	 * was sent.
	 *
	 * @return array
	 */
	public function rest_status( WP_REST_Request $request ) {
		$settings = admin_url( 'admin.php?page=' . Owldraft_Newsletter_Admin::SLUG );

		return self::readiness() + array(
			'to'        => wp_get_current_user()->user_email,
			'readers'   => Owldraft_Newsletter_Subscribers::counts()['active'],
			'postal'    => '' !== Owldraft_Newsletter_Email::postal_address(),
			'postalUrl' => $settings . '#owldraft-newsletter-addresses',
			'sent'      => self::sent( (int) $request['id'] ),
		);
	}

	/**
	 * Can this site send, and if not, the one thing to fix. Read live from
	 * Resend, one call, and a yes is remembered for a few minutes.
	 *
	 * @return array{from:string,can_send:bool,can_test:bool,message:string,fix_url:string,fix_label:string}
	 */
	private static function readiness() {
		$from     = Owldraft_Newsletter_Addresses::get( 'nl' );
		$settings = admin_url( 'admin.php?page=' . Owldraft_Newsletter_Admin::SLUG );
		$out      = array(
			'from'      => $from,
			'can_send'  => false,
			'can_test'  => false,
			'message'   => '',
			'fix_url'   => '',
			'fix_label' => '',
		);

		if ( '' === Owldraft_Newsletter_Resend::key() ) {
			$out['message']   = __( 'Connect Resend to send posts as email.', 'owldraft-newsletter' );
			$out['fix_url']   = $settings;
			$out['fix_label'] = __( 'Connect Resend', 'owldraft-newsletter' );
			return $out;
		}

		if ( '' === $from ) {
			$out['message']   = __( 'Set the newsletter email address first.', 'owldraft-newsletter' );
			$out['fix_url']   = $settings . '#owldraft-newsletter-addresses';
			$out['fix_label'] = __( 'Set the address', 'owldraft-newsletter' );
			return $out;
		}

		// A test is one email: Resend says itself if the domain cannot send.
		$out['can_test'] = true;

		// Ready rarely stops being ready, and Resend's domain list can take
		// seconds to answer: remember a yes for a few minutes, never a no.
		$cache  = 'owldraft_newsletter_ready_' . md5( $from );
		$status = get_transient( $cache ) ? array( 'ready' => true ) : Owldraft_Newsletter_Resend::sender_status( $from );

		if ( $status['ready'] ) {
			set_transient( $cache, 1, 10 * MINUTE_IN_SECONDS );
		} else {
			$out['message']   = 'error' === $status['reason']
				/* translators: %s: error message. */
				? sprintf( __( 'Could not ask Resend: %s', 'owldraft-newsletter' ), $status['error'] )
				/* translators: %s: domain name. */
				: sprintf( __( '%s is not ready to send yet.', 'owldraft-newsletter' ), Owldraft_Newsletter_Addresses::domain_of( $from ) );
			$out['fix_url']   = $settings;
			$out['fix_label'] = __( 'Check the domain', 'owldraft-newsletter' );
			return $out;
		}

		if ( ! Owldraft_Newsletter_Setup::is_done() ) {
			$out['message']   = __( 'Run Setup once, so posts have a list to go to.', 'owldraft-newsletter' );
			$out['fix_url']   = $settings . '#owldraft-newsletter-setup';
			$out['fix_label'] = __( 'Run Setup', 'owldraft-newsletter' );
			return $out;
		}

		$out['can_send'] = true;

		return $out;
	}

	/** @return array|WP_Error The new sent record, as sent() shapes it. */
	public function rest_retry( WP_REST_Request $request ) {
		$result = Owldraft_Newsletter_Send::retry( (int) $request['id'] );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return self::sent( (int) $request['id'] );
	}

	/** @return array|WP_Error The new sent record, as sent() shapes it. */
	public function rest_email_now( WP_REST_Request $request ) {
		$result = Owldraft_Newsletter_Send::send_published( (int) $request['id'] );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return self::sent( (int) $request['id'] );
	}

	/**
	 * The post's send record, ready for the panel.
	 *
	 * @return array|null status, when (formatted), count, url, error, results.
	 */
	private static function sent( $post_id ) {
		$sent = Owldraft_Newsletter_Send::record( $post_id );

		if ( ! $sent ) {
			return null;
		}

		$numbers = 'sent' === $sent['status'] ? Owldraft_Newsletter_Stats::for_post( $post_id ) : null;

		return array(
			'status'  => $sent['status'],
			'when'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $sent['time'] ),
			'count'   => isset( $sent['count'] ) ? (int) $sent['count'] : 0,
			'url'     => empty( $sent['broadcast'] ) ? '' : Owldraft_Newsletter_Resend::broadcast_url( $sent['broadcast'] ),
			'error'   => isset( $sent['error'] ) ? (string) $sent['error'] : '',
			'results' => $numbers ? array(
				'summary' => wp_strip_all_tags( implode( ' · ', Owldraft_Newsletter_Stats_Admin::summary( $numbers ) ) ),
				'warn'    => in_array( true, $numbers['warn'], true ),
				'url'     => Owldraft_Newsletter_Stats_Admin::url( $post_id ),
			) : null,
		);
	}

	/** @return array|WP_Error */
	public function rest_test( WP_REST_Request $request ) {
		$post = $this->edited_post( (int) $request['id'], $request->get_json_params() );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$from = Owldraft_Newsletter_Addresses::get( 'nl' );
		$to   = wp_get_current_user()->user_email;

		if ( '' === $from ) {
			return new WP_Error( 'owldraft_newsletter_no_from', __( 'Set the newsletter email address in Newsletter → Setup first.', 'owldraft-newsletter' ), array( 'status' => 400 ) );
		}

		$email = Owldraft_Newsletter_Email::build(
			$post['post'],
			array(
				'mode'         => 'test',
				'thumbnail_id' => $post['thumbnail_id'],
			)
		);

		$id = Owldraft_Newsletter_Resend::send_email(
			array(
				'from'    => $from,
				'to'      => $to,
				/* translators: %s: email subject. */
				'subject' => sprintf( __( '[Test] %s', 'owldraft-newsletter' ), $email['subject'] ),
				'html'    => $email['html'],
				'text'    => $email['text'],
			)
		);

		if ( is_wp_error( $id ) ) {
			return new WP_Error( $id->get_error_code(), $id->get_error_message(), array( 'status' => 400 ) );
		}

		return array(
			'to'  => $to,
			'id'  => $id,
			'url' => Owldraft_Newsletter_Resend::email_url( $id ),
		);
	}

	/**
	 * The post as the editor has it: saved fields, with the unsaved title,
	 * content, excerpt and featured image laid over them. Nothing is saved.
	 *
	 * @param array $fields title, content, excerpt, featured_media.
	 * @return array{post:WP_Post,thumbnail_id:int|null}|WP_Error
	 */
	private function edited_post( $id, $fields ) {
		$saved = get_post( $id );

		if ( ! $saved || 'post' !== $saved->post_type ) {
			return new WP_Error( 'owldraft_newsletter_no_post', __( 'That post does not exist.', 'owldraft-newsletter' ), array( 'status' => 404 ) );
		}

		$fields = is_array( $fields ) ? $fields : array();
		$data   = get_object_vars( $saved );
		$map    = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		);

		foreach ( $map as $from => $to ) {
			if ( isset( $fields[ $from ] ) && is_string( $fields[ $from ] ) ) {
				$data[ $to ] = $fields[ $from ];
			}
		}

		return array(
			'post'         => new WP_Post( (object) $data ),
			'thumbnail_id' => isset( $fields['featured_media'] ) ? absint( $fields['featured_media'] ) : null,
		);
	}

	/* ---------------------------------------------------------------------
	 * Preview: the panel posts the editor's content here in a new tab.
	 * ------------------------------------------------------------------ */

	public function preview() {
		// phpcs:disable WordPress.Security.NonceVerification -- verified just below.
		$id    = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::PREVIEW ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'This preview link has expired. Reload the editor and try again.', 'owldraft-newsletter' ), 403 );
		}

		// The editor's own unsaved content, from someone allowed to edit this
		// post: the same trust as the editor's own preview.
		$fields = array();
		foreach ( array( 'title', 'content', 'excerpt', 'featured_media' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$fields[ $key ] = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
		}
		// phpcs:enable

		$post = $this->edited_post( $id, $fields );

		if ( is_wp_error( $post ) ) {
			wp_die( esc_html( $post->get_error_message() ), 404 );
		}

		$email = Owldraft_Newsletter_Email::build(
			$post['post'],
			array(
				'mode'         => 'preview',
				'thumbnail_id' => $post['thumbnail_id'],
			)
		);

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $email['html']; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by Owldraft_Newsletter_Email.
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Assets.
	 * ------------------------------------------------------------------ */

	public function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'post' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'owldraft-newsletter-editor',
			OWLDRAFT_NEWSLETTER_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-api-fetch', 'wp-i18n', 'wp-hooks' ),
			OWLDRAFT_NEWSLETTER_VERSION,
			true
		);

		wp_add_inline_script(
			'owldraft-newsletter-editor',
			'window.owldraftNewsletterEditor = ' . wp_json_encode(
				array(
					'previewUrl'   => admin_url( 'admin-post.php' ),
					'previewNonce' => wp_create_nonce( self::PREVIEW ),
					'metaSend'     => self::META_SEND,
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( 'owldraft-newsletter-editor', 'owldraft-newsletter' );
	}
}
