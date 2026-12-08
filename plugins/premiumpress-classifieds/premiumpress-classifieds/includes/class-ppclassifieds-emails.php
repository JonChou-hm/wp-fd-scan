<?php
/**
 * Plain-text emails for the listing lifecycle:
 * - admin: a new item is waiting for approval
 * - owner: approved, rejected, expiring soon, expired
 * Sent through wp_mail(), so they use whatever mail setup the site has. Turned off
 * together in Settings, or one by one with the `ppclassifieds_send_email` filter.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPClassifieds_Emails {

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
	}

	/**
	 * @param string  $new
	 * @param string  $old
	 * @param WP_Post $post
	 */
	public function on_transition( $new, $old, $post ): void {
		if ( ! $post instanceof WP_Post || PPClassifieds_Post_Types::TYPE !== $post->post_type || $new === $old ) {
			return;
		}
		if ( 'pending' === $new ) {
			self::send( 'admin_new', (int) $post->ID );
		} elseif ( 'pending' === $old && 'publish' === $new ) {
			self::send( 'approved', (int) $post->ID );
		} elseif ( 'pending' === $old && 'trash' === $new && get_current_user_id() !== (int) $post->post_author ) {
			// Rejected by a moderator (an owner deleting their own item isn't a rejection).
			self::send( 'rejected', (int) $post->ID );
		}
	}

	/** @return array<string, array{0:string, 1:string}> type => [subject, body] with {placeholders}. */
	private static function templates(): array {
		return array(
			'admin_new' => array(
				/* translators: {item}: item name e.g. listing, {title}: its title */
				__( 'New {item} waiting for approval: {title}', 'premiumpress-classifieds' ),
				__( "{owner} has submitted \"{title}\".\n\nReview it here:\n{edit_url}\n\nAll items waiting for approval:\n{pending_url}", 'premiumpress-classifieds' ),
			),
			'approved'  => array(
				__( 'Your {item} is live: {title}', 'premiumpress-classifieds' ),
				__( "Good news! \"{title}\" has been approved and is now live on {site}.\n\nSee it here:\n{url}\n\nManage your {items}:\n{account_url}", 'premiumpress-classifieds' ),
			),
			'rejected'  => array(
				__( 'Your {item} was not approved: {title}', 'premiumpress-classifieds' ),
				__( "Thanks for submitting \"{title}\" to {site}. Unfortunately it wasn't approved.\n\nIf you'd like to know why, just reply to this email.", 'premiumpress-classifieds' ),
			),
			'expiring'  => array(
				__( 'Your {item} expires soon: {title}', 'premiumpress-classifieds' ),
				__( "\"{title}\" on {site} expires on {expires}.\n\nYou can renew it from your {items} page:\n{account_url}", 'premiumpress-classifieds' ),
			),
			'expired'   => array(
				__( 'Your {item} has expired: {title}', 'premiumpress-classifieds' ),
				__( "\"{title}\" on {site} has expired and is no longer shown.\n\nYou can renew it from your {items} page:\n{account_url}", 'premiumpress-classifieds' ),
			),
		);
	}

	public static function send( string $type, int $post_id ): bool {
		$templates = self::templates();
		$post      = get_post( $post_id );
		if ( ! isset( $templates[ $type ] ) || ! $post || ! PPClassifieds_Settings::get()['emails'] ) {
			return false;
		}
		if ( ! apply_filters( 'ppclassifieds_send_email', true, $type, $post_id ) ) {
			return false;
		}

		$owner = get_userdata( (int) $post->post_author );
		if ( 'admin_new' === $type ) {
			// Admins and editors submitting their own items don't need telling.
			if ( $owner && user_can( $owner, 'edit_others_posts' ) ) {
				return false;
			}
			$to = (string) get_option( 'admin_email' );
		} else {
			$to = $owner ? (string) $owner->user_email : '';
		}
		if ( ! is_email( $to ) ) {
			return false;
		}

		$profile = PPClassifieds_Profiles::current();
		$expires = (int) get_post_meta( $post_id, PPClassifieds_Lifecycle::EXPIRES_META, true );
		$vars    = array(
			'{site}'        => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'{title}'       => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'{item}'        => mb_strtolower( (string) $profile['singular'] ),
			'{items}'       => mb_strtolower( (string) $profile['plural'] ),
			'{owner}'       => $owner ? $owner->display_name : __( 'Someone', 'premiumpress-classifieds' ),
			'{url}'         => (string) get_permalink( $post ),
			'{edit_url}'    => admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
			'{pending_url}' => admin_url( 'edit.php?post_status=pending&post_type=' . PPClassifieds_Post_Types::TYPE ),
			'{account_url}' => '' !== PPClassifieds_Pages::url( 'account' ) ? PPClassifieds_Pages::url( 'account' ) : home_url( '/' ),
			'{expires}'     => $expires ? wp_date( (string) get_option( 'date_format' ), $expires ) : '',
		);

		$subject = strtr( $templates[ $type ][0], $vars );
		$body    = strtr( $templates[ $type ][1], $vars ) . "\n\n— " . $vars['{site}'] . "\n" . home_url( '/' ) . "\n";

		return wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}
}
