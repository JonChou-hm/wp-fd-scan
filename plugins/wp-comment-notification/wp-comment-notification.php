<?php
/**
 * Plugin Name: WP Comment Notification
 * Plugin URI: https://wpexpertshub.com/plugins/wp-comment-notification/
 * Description: Choose who gets WordPress comment emails: send moderation and new comment notifications to your own list of addresses and the post author.
 * Author: WpExperts Hub
 * Author URI: https://wpexpertshub.com
 * Version: 1.5.0
 * Text Domain: wp-comment-notification
 * Requires at least: 6.2
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WP_Comment_Notification' ) ) {

	/**
	 * Replaces the recipients of core comment notification emails.
	 *
	 * The emails themselves are sent by WordPress core (wp_notify_moderator() / wp_notify_postauthor()),
	 * so they keep core's wording, translations and filters.
	 */
	class WP_Comment_Notification {

		const OPTION = 'wp_comment_notification_settings';

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_filter( 'notify_moderator', array( $this, 'maybe_notify_moderator' ), 999, 2 );
			add_filter( 'comment_moderation_recipients', array( $this, 'moderation_recipients' ), 999, 2 );
			add_filter( 'notify_post_author', array( $this, 'maybe_notify_post_author' ), 999, 2 );
			add_filter( 'comment_notification_recipients', array( $this, 'approved_recipients' ), 999, 2 );
			add_action( 'admin_menu', array( $this, 'admin_menu' ) );
			add_action( 'admin_init', array( $this, 'wp_comment_notification_settings_init' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
		}

		/**
		 * Plugin settings.
		 *
		 * @return array
		 */
		public function get_options() {
			$options = get_option( self::OPTION );
			return is_array( $options ) ? $options : array();
		}

		/**
		 * Settings link on the plugins screen.
		 *
		 * @param array $links Links.
		 * @return array
		 */
		public function plugin_action_links( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=wp-comment-notification' ) ) . '">' . esc_html__( 'Settings', 'wp-comment-notification' ) . '</a>' );
			return $links;
		}

		/**
		 * Settings > WP Comment Notification.
		 */
		public function admin_menu() {
			add_options_page( __( 'WP Comment Notification', 'wp-comment-notification' ), __( 'WP Comment Notification', 'wp-comment-notification' ), 'manage_options', 'wp-comment-notification', array( $this, 'settings_page' ) );
		}

		/**
		 * Register the setting and its fields.
		 */
		public function wp_comment_notification_settings_init() {
			register_setting(
				'wp_comment_notification',
				self::OPTION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( $this, 'sanitize_settings' ),
				)
			);

			add_settings_section(
				'wp_comment_notification_section',
				'',
				array( $this, 'wp_comment_notification_settings_section_callback' ),
				'wp_comment_notification'
			);

			add_settings_field(
				'wp_comment_notification_emails',
				__( 'Notification email address(es)', 'wp-comment-notification' ),
				array( $this, 'wp_comment_notification_textarea_render' ),
				'wp_comment_notification',
				'wp_comment_notification_section',
				array( 'label_for' => 'wp_comment_notification_emails' )
			);

			add_settings_field(
				'wp_comment_notification_author',
				__( 'Notify post author', 'wp-comment-notification' ),
				array( $this, 'wp_comment_notification_checkbox_render' ),
				'wp_comment_notification',
				'wp_comment_notification_section',
				array( 'label_for' => 'wp_comment_notification_author' )
			);

			add_settings_field(
				'wp_comment_notification_approved',
				__( 'Approved comments', 'wp-comment-notification' ),
				array( $this, 'approved_checkbox_render' ),
				'wp_comment_notification',
				'wp_comment_notification_section',
				array( 'label_for' => 'wp_comment_notification_approved' )
			);
		}

		/**
		 * Sanitize the settings array.
		 *
		 * @param mixed $input Raw input.
		 * @return array
		 */
		public function sanitize_settings( $input ) {
			$input  = is_array( $input ) ? $input : array();
			$raw    = isset( $input['wp_comment_notification_emails'] ) ? (string) $input['wp_comment_notification_emails'] : '';
			$valid  = array();
			$bad    = array();
			foreach ( preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $email ) {
				$clean = sanitize_email( $email );
				if ( $clean && is_email( $clean ) ) {
					if ( ! isset( $valid[ strtolower( $clean ) ] ) ) {
						$valid[ strtolower( $clean ) ] = $clean;
					}
				} else {
					$bad[] = $email;
				}
			}
			if ( ! empty( $bad ) ) {
				add_settings_error(
					self::OPTION,
					'invalid_email',
					/* translators: %s: comma separated list of invalid email addresses. */
					sprintf( __( 'Settings saved, but these addresses are not valid and were skipped: %s', 'wp-comment-notification' ), esc_html( implode( ', ', $bad ) ) ),
					'warning'
				);
			}
			return array(
				'wp_comment_notification_emails'   => implode( ',', $valid ),
				'wp_comment_notification_author'   => empty( $input['wp_comment_notification_author'] ) ? '' : '1',
				'wp_comment_notification_approved' => empty( $input['wp_comment_notification_approved'] ) ? '' : '1',
			);
		}

		/**
		 * Email list field.
		 */
		public function wp_comment_notification_textarea_render() {
			$wpcn_mails = $this->get_notification_mail_ids();
			?>
			<textarea cols="60" rows="6" class="large-text code" id="wp_comment_notification_emails" name="<?php echo esc_attr( self::OPTION ); ?>[wp_comment_notification_emails]"><?php echo esc_textarea( $wpcn_mails ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Comma separated email addresses (one per line also works). These addresses replace the default recipients of comment moderation emails. Leave empty to send them only to the post author (if enabled below).', 'wp-comment-notification' ); ?></p>
			<?php
		}

		/**
		 * Post author checkbox.
		 */
		public function wp_comment_notification_checkbox_render() {
			$options = $this->get_options();
			$value   = isset( $options['wp_comment_notification_author'] ) ? $options['wp_comment_notification_author'] : '';
			?>
			<label><input type="checkbox" id="wp_comment_notification_author" name="<?php echo esc_attr( self::OPTION ); ?>[wp_comment_notification_author]" value="1" <?php checked( $value, '1' ); ?>> <?php esc_html_e( 'Also email the author of the post that received the comment.', 'wp-comment-notification' ); ?></label>
			<?php
		}

		/**
		 * Approved comments checkbox.
		 */
		public function approved_checkbox_render() {
			$options = $this->get_options();
			$value   = isset( $options['wp_comment_notification_approved'] ) ? $options['wp_comment_notification_approved'] : '';
			?>
			<label><input type="checkbox" id="wp_comment_notification_approved" name="<?php echo esc_attr( self::OPTION ); ?>[wp_comment_notification_approved]" value="1" <?php checked( $value, '1' ); ?>> <?php esc_html_e( 'Also send the "New comment" email for approved comments (published straight away or approved later) to the same recipients.', 'wp-comment-notification' ); ?></label>
			<?php
		}

		/**
		 * Section intro.
		 */
		public function wp_comment_notification_settings_section_callback() {
			echo '<p>' . esc_html__( 'Comments that are held for moderation are always emailed to the recipients below, whatever the "Email me whenever" options under Settings > Discussion say. Comments marked as spam are never emailed.', 'wp-comment-notification' ) . '</p>';

			$options = $this->get_options();
			if ( '' === trim( $this->get_notification_mail_ids() ) && empty( $options['wp_comment_notification_author'] ) ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No recipients are set, so nobody is emailed about comments held for moderation. Add at least one address or enable "Notify post author".', 'wp-comment-notification' ) . '</p></div>';
			}
		}

		/**
		 * Settings screen.
		 */
		public function settings_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'WP Comment Notification', 'wp-comment-notification' ); ?></h1>
				<form action="options.php" method="post">
					<?php
					settings_fields( 'wp_comment_notification' );
					do_settings_sections( 'wp_comment_notification' );
					submit_button();
					?>
				</form>
			</div>
			<?php
		}

		/**
		 * Default recipients: the site admin email and every administrator.
		 *
		 * @return string[]
		 */
		public function get_default_notification_mails() {
			$admin_email = get_option( 'admin_email' );
			$emails      = array( $admin_email );
			$blogusers   = get_users(
				array(
					'role'   => 'administrator',
					'fields' => array( 'user_email' ),
				)
			);
			foreach ( $blogusers as $admin_user ) {
				if ( 0 !== strcasecmp( $admin_user->user_email, $admin_email ) ) {
					$emails[] = $admin_user->user_email;
				}
			}
			return $emails;
		}

		/**
		 * Configured recipients as a comma separated string (defaults when never saved).
		 *
		 * @return string
		 */
		public function get_notification_mail_ids() {
			$options = $this->get_options();
			return isset( $options['wp_comment_notification_emails'] ) ? (string) $options['wp_comment_notification_emails'] : implode( ',', $this->get_default_notification_mails() );
		}

		/**
		 * Whether the comment is a block editor note (WordPress 6.9+). Notes keep core's own notifications.
		 *
		 * @param WP_Comment|null $comment Comment.
		 * @return bool
		 */
		private function is_note( $comment ) {
			return $comment instanceof WP_Comment && 'note' === $comment->comment_type;
		}

		/**
		 * Build the recipient list for a comment.
		 *
		 * @param int|WP_Comment $comment_id Comment.
		 * @param string         $context    "moderation" (please moderate) or "approved" (new comment).
		 * @return string[]
		 */
		public function get_recipients( $comment_id, $context = 'moderation' ) {
			$options = $this->get_options();
			$emails  = preg_split( '/[\s,;]+/', $this->get_notification_mail_ids(), -1, PREG_SPLIT_NO_EMPTY );

			if ( isset( $options['wp_comment_notification_author'] ) && '1' === (string) $options['wp_comment_notification_author'] ) {
				$comment = get_comment( $comment_id );
				$post    = $comment ? get_post( $comment->comment_post_ID ) : null;
				$author  = $post ? get_userdata( $post->post_author ) : false;
				if ( $author && $author->user_email ) {
					$emails[] = $author->user_email;
				}
			}

			$unique = array();
			foreach ( $emails as $email ) {
				$email = trim( $email );
				if ( is_email( $email ) ) {
					$unique[ strtolower( $email ) ] = $email;
				}
			}

			// Like core does for post authors: nobody is told about a comment they wrote or just approved themselves.
			if ( 'approved' === $context ) {
				foreach ( $this->get_own_addresses( $comment_id ) as $own ) {
					unset( $unique[ $own ] );
				}
			}

			/**
			 * Filters the recipients of a comment notification email.
			 *
			 * @since 1.5.0
			 *
			 * @param string[] $emails     Email addresses.
			 * @param int      $comment_id Comment ID.
			 * @param string   $context    "moderation" (comment held for moderation) or "approved" (new approved comment).
			 */
			$emails = apply_filters( 'wp_comment_notification_recipients', array_values( $unique ), (int) ( $comment_id instanceof WP_Comment ? $comment_id->comment_ID : $comment_id ), $context );
			return is_array( $emails ) ? array_values( array_filter( $emails, 'is_email' ) ) : array();
		}

		/**
		 * Lower-cased addresses of the person who wrote the comment and of the logged-in user who approved it.
		 *
		 * @param int|WP_Comment $comment_id Comment.
		 * @return string[]
		 */
		private function get_own_addresses( $comment_id ) {
			$own     = array();
			$comment = get_comment( $comment_id );
			if ( $comment ) {
				if ( $comment->comment_author_email ) {
					$own[] = strtolower( $comment->comment_author_email );
				}
				$writer = $comment->user_id ? get_userdata( $comment->user_id ) : false;
				if ( $writer && $writer->user_email ) {
					$own[] = strtolower( $writer->user_email );
				}
			}
			$current = wp_get_current_user();
			if ( $current->exists() && $current->user_email ) {
				$own[] = strtolower( $current->user_email );
			}
			return array_unique( $own );
		}

		/**
		 * Always email pending comments (the moderation email is sent by core with our recipients).
		 *
		 * @param bool $maybe_notify Whether to notify.
		 * @param int  $comment_id   Comment ID.
		 * @return bool
		 */
		public function maybe_notify_moderator( $maybe_notify, $comment_id ) {
			$comment = get_comment( $comment_id );
			if ( $this->is_note( $comment ) ) {
				return $maybe_notify;
			}
			return $comment && '0' === (string) $comment->comment_approved;
		}

		/**
		 * Recipients of the "Please moderate" email.
		 *
		 * @param string[] $emails     Default recipients.
		 * @param int      $comment_id Comment ID.
		 * @return string[]
		 */
		public function moderation_recipients( $emails, $comment_id ) {
			if ( $this->is_note( get_comment( $comment_id ) ) ) {
				return $emails;
			}
			return $this->get_recipients( $comment_id, 'moderation' );
		}

		/**
		 * Whether "approved comment" notifications are managed by the plugin.
		 *
		 * @return bool
		 */
		private function approved_enabled() {
			$options = $this->get_options();
			return isset( $options['wp_comment_notification_approved'] ) && '1' === (string) $options['wp_comment_notification_approved'];
		}

		/**
		 * Send the "New comment" email for approved comments when enabled.
		 *
		 * @param bool $maybe_notify Whether to notify.
		 * @param int  $comment_id   Comment ID.
		 * @return bool
		 */
		public function maybe_notify_post_author( $maybe_notify, $comment_id ) {
			$comment = get_comment( $comment_id );
			if ( ! $this->approved_enabled() || $this->is_note( $comment ) ) {
				return $maybe_notify;
			}
			return $comment && '1' === (string) $comment->comment_approved;
		}

		/**
		 * Recipients of the "New comment" email when enabled.
		 *
		 * @param string[] $emails     Default recipients (post author).
		 * @param string   $comment_id Comment ID.
		 * @return string[]
		 */
		public function approved_recipients( $emails, $comment_id ) {
			if ( ! $this->approved_enabled() || $this->is_note( get_comment( $comment_id ) ) ) {
				return $emails;
			}
			return $this->get_recipients( $comment_id, 'approved' );
		}

		/**
		 * Backward compatibility: previous versions disabled core moderation emails with this callback.
		 *
		 * @param bool $maybe_notify Whether to notify.
		 * @param int  $comment_id   Comment ID.
		 * @return bool
		 */
		public function remove_notifications( $maybe_notify, $comment_id ) {
			return $this->maybe_notify_moderator( $maybe_notify, $comment_id );
		}
	}
}

$GLOBALS['wp_comment_notification'] = new WP_Comment_Notification();
