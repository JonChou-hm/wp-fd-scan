<?php
// Prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Notifications.
 *
 * @since 7.10.5
 */
if ( ! class_exists( 'RafflePress_Notifications' ) ) {
	class RafflePress_Notifications {

		protected static $instance = null;
		/**
		 * Source of notifications content.
		 *
		 * @since {VERSION}
		 *
		 * @var string
		 */
		const SOURCE_URL = 'https://seedprod-notifications.s3.amazonaws.com/rp-notifications.json';

		/**
		 * Option value.
		 *
		 * @since {VERSION}
		 *
		 * @var bool|array
		 */
		public $option = false;

		/**
		 * The name of the option used to store the data.
		 *
		 * @var string
		 */
		public $option_name = 'rafflepress_notifications';

		/**
		 * Return an instance of this class.
		 */
		public static function get_instance() {

			// If the single instance hasn't been set, set it now.
			if ( null == self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * RafflePress_Notifications constructor.
		 */
		public function __construct() {
			$this->init();
		}

		/**
		 * Initialize class.
		 *
		 * @since {VERSION}
		 */
		public function init() {
			$this->hooks();
		}

		/**
		 * Register hooks.
		 *
		 * @since {VERSION}
		 */
		public function hooks() {
			add_action( 'wp_ajax_rafflepress_lite_notification_dismiss', array( $this, 'dismiss' ) );
		}

		/**
		 * Check if user has access and is enabled.
		 *
		 * @return bool
		 * @since {VERSION}
		 *
		 */
		public function has_access() {
			$access = true;

			if ( current_user_can( apply_filters( 'rafflepress_install_plugins_capability', 'install_plugins' ) ) ) {
				$access = true;
			}

			return apply_filters( 'rafflepress_admin_notifications_has_access', $access );
		}

		/**
		 * Get option value.
		 *
		 * @param bool $cache Reference property cache if available.
		 *
		 * @return array
		 * @since {VERSION}
		 *
		 */
		public function get_option( $cache = true ) {
			if ( $this->option && $cache ) {
				return $this->option;
			}

			$option = get_option( $this->option_name, array() );

			$this->option = array(
				'update'    => ! empty( $option['update'] ) ? $option['update'] : 0,
				'events'    => ! empty( $option['events'] ) ? $option['events'] : array(),
				'feed'      => ! empty( $option['feed'] ) ? $option['feed'] : array(),
				'dismissed' => ! empty( $option['dismissed'] ) ? $option['dismissed'] : array(),
			);

			return $this->option;
		}

		/**
		 * Fetch notifications from feed.
		 *
		 * @return array
		 * @since {VERSION}
		 *
		 */
		public function fetch_feed() {
			$res = wp_remote_get( self::SOURCE_URL );

			if ( is_wp_error( $res ) ) {
				return array();
			}

			$body = wp_remote_retrieve_body( $res );

			if ( empty( $body ) ) {
				return array();
			}

			return $this->verify( json_decode( $body, true ) );
		}

		/**
		 * Verify notification data before it is saved.
		 *
		 * @param array $notifications Array of notifications items to verify.
		 *
		 * @return array
		 * @since {VERSION}
		 *
		 */
		public function verify( $notifications ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh

			$data = array();

			if ( ! is_array( $notifications ) || empty( $notifications ) ) {
				return $data;
			}

			$option = $this->get_option();

			foreach ( $notifications as $notification ) {

				if ( ! is_array( $notification ) ) {
					continue;
				}
				// Clean the item first, so that each check below reads a value of the correct type.
				$notification = $this->sanitize( $notification );

				// The message, the license and the id should never be empty, if they are, ignore.
				if ( ! $this->is_complete( $notification ) ) {
					continue;
				}

				// Ignore if license type does not match.
				$license_name = get_option( 'rafflepress_license_name' );
				if ( empty( $license_name ) ) {
					$license_name = 'unlicensed';
				}

				if ( ! in_array( 'any', $notification['type'] ) ) {
					if ( ! in_array( $license_name, $notification['type'] ) ) {
						continue;
					}
				}

				// Ignore if expired.
				if ( ! empty( $notification['end'] ) && time() > strtotime( $notification['end'] ) ) {
					continue;
				}

				// Ignore if notification has already been dismissed.
				if ( ! empty( $option['dismissed'] ) && in_array( $notification['id'], $option['dismissed'] ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
					continue;
				}

				// Ignore if notification existed before installing RafflePress.
				// Prevents bombarding the user with notifications after activation.
				$over_time = get_option( 'rafflepress_over_time', array() );

				if (
				! empty( $over_time['installed_date'] ) &&
				! empty( $notification['start'] ) &&
				$over_time['installed_date'] > strtotime( $notification['start'] )
				) {
					//continue;
				}

				$data[] = $notification;
			}

			return $data;
		}

		/**
		 * Check that a cleaned notification has content, a license type and an id.
		 *
		 * @param array $notification One cleaned notification item.
		 *
		 * @return bool
		 */
		public function is_complete( $notification ) {
			return '' !== $notification['content'] && ! empty( $notification['type'] ) && ! empty( $notification['id'] );
		}

		/**
		 * Clean one notification. The feed is remote data, so the result has only the known keys.
		 * The title and the button text are plain text, the content keeps a short list of tags
		 * and each URL is http or https.
		 *
		 * @param array $notification One notification item.
		 *
		 * @return array
		 */
		public function sanitize( $notification ) {
			// Remove each tag, and keep a lone < or & as typed. The dashboard escapes this text on output.
			$plain = function ( $value ) {
				return trim( preg_replace( '/\s+/', ' ', wp_specialchars_decode( wp_kses( (string) $value, array() ), ENT_QUOTES ) ) );
			};
			$text  = function ( $key ) use ( $notification, $plain ) {
				return isset( $notification[ $key ] ) && is_scalar( $notification[ $key ] ) ? $plain( $notification[ $key ] ) : '';
			};

			$allowed_tags = array(
				// The notification editor wraps each line in a div.
				'div'    => array(),
				'br'     => array(),
				'em'     => array(),
				'strong' => array(),
				'span'   => array(),
				'p'      => array(),
				'a'      => array( 'href' => array() ),
			);
			$content      = isset( $notification['content'] ) && is_string( $notification['content'] ) ? wp_kses( $notification['content'], $allowed_tags, array( 'http', 'https' ) ) : '';
			// Each link opens a new tab that gets no access to the admin tab.
			$content = preg_replace( '/<a /i', '<a target="_blank" rel="noopener noreferrer" ', $content );

			$btns = array();
			foreach ( array( 'main', 'alt' ) as $key ) {
				if ( isset( $notification['btns'][ $key ] ) && is_array( $notification['btns'][ $key ] ) ) {
					$btn          = $notification['btns'][ $key ];
					$btns[ $key ] = array(
						'url'  => isset( $btn['url'] ) && is_string( $btn['url'] ) ? esc_url_raw( $btn['url'], array( 'http', 'https' ) ) : '',
						'text' => isset( $btn['text'] ) && is_string( $btn['text'] ) ? $plain( $btn['text'] ) : '',
					);
				}
			}

			$id = isset( $notification['id'] ) && is_scalar( $notification['id'] ) ? $notification['id'] : '';

			return array(
				'id'      => is_numeric( $id ) ? (int) $id : sanitize_key( (string) $id ),
				'title'   => $text( 'title' ),
				'content' => $content,
				'type'    => isset( $notification['type'] ) && is_array( $notification['type'] ) ? array_values( array_filter( array_map( $plain, array_filter( $notification['type'], 'is_string' ) ) ) ) : array(),
				'start'   => $text( 'start' ),
				'end'     => $text( 'end' ),
				'img'     => isset( $notification['img'] ) && is_string( $notification['img'] ) ? esc_url_raw( $notification['img'], array( 'http', 'https' ) ) : '',
				'btns'    => $btns,
			);
		}

		/**
		 * Verify saved notification data for active notifications.
		 *
		 * @param array $notifications Array of notifications items to verify.
		 *
		 * @return array
		 * @since {VERSION}
		 *
		 */
		public function verify_active( $notifications ) {
			if ( ! is_array( $notifications ) || empty( $notifications ) ) {
				return array();
			}

			// Remove notifications that are not active.
			foreach ( $notifications as $key => $notification ) {
				if (
				( ! empty( $notification['start'] ) && time() < strtotime( $notification['start'] ) ) ||
				( ! empty( $notification['end'] ) && time() > strtotime( $notification['end'] ) )
				) {
					unset( $notifications[ $key ] );
				}
			}

			return $notifications;
		}

		/**
		 * Get notification data.
		 *
		 * @return array
		 * @since {VERSION}
		 *
		 */
		public function get() {
			if ( ! $this->has_access() ) {
				return array();
			}

			$option = $this->get_option();

			// Clean again at the read, before the date checks, so that each stored item has the correct types.
			$stored = array_merge(
				is_array( $option['events'] ) ? $option['events'] : array(),
				is_array( $option['feed'] ) ? $option['feed'] : array()
			);

			$stored = array_filter( array_map( array( $this, 'sanitize' ), array_filter( $stored, 'is_array' ) ), array( $this, 'is_complete' ) );

			return array_values( $this->verify_active( $stored ) );
		}

		/**
		 * Get notification count.
		 *
		 * @return int
		 * @since {VERSION}
		 *
		 */
		public function get_count() {
			$count = count( $this->get() );

			return $count;
		}

		/**
		 * Add a manual notification event.
		 *
		 * @param array $notification Notification data.
		 *
		 * @since {VERSION}
		 *
		 */
		public function add( $notification ) {
			if ( empty( $notification['id'] ) ) {
				return;
			}

			$option = $this->get_option();

			if ( in_array( $notification['id'], $option['dismissed'] ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
				return;
			}

			foreach ( $option['events'] as $item ) {
				if ( $item['id'] === $notification['id'] ) {
					return;
				}
			}

			$notification = $this->verify( array( $notification ) );

			update_option(
				$this->option_name,
				array(
					'update'    => $option['update'],
					'feed'      => $option['feed'],
					'events'    => array_merge( $notification, $option['events'] ),
					'dismissed' => $option['dismissed'],
				)
			);
		}

		/**
		 * Update notification data from feed.
		 *
		 * @since {VERSION}
		 */
		public function update() {
			$feed   = $this->fetch_feed();
			$option = $this->get_option();

			update_option(
				$this->option_name,
				array(
					'update'    => time(),
					'feed'      => $feed,
					'events'    => $option['events'],
					'dismissed' => $option['dismissed'],
				)
			);
		}

		/**
		 * Dismiss notification via AJAX.
		 *
		 * @since {VERSION}
		 */
		public function dismiss() {

			// Run a security check.
			check_ajax_referer( 'rafflepress_lite_notification_dismiss', '_wpnonce' );

			// Check for access and required param.
			if ( ! $this->has_access() || empty( $_POST['id'] ) ) {
				wp_send_json_error();
			}

			$id     = sanitize_text_field( wp_unslash( $_POST['id'] ) );
			$option = $this->get_option();
			$type   = is_numeric( $id ) ? 'feed' : 'events';

			$option['dismissed'][] = $id;
			$option['dismissed']   = array_unique( $option['dismissed'] );

			// Remove notification.
			if ( is_array( $option[ $type ] ) && ! empty( $option[ $type ] ) ) {
				foreach ( $option[ $type ] as $key => $notification ) {
					if ( $notification['id'] == $id ) { // phpcs:ignore WordPress.PHP.StrictComparisons
						unset( $option[ $type ][ $key ] );
						break;
					}
				}
			}

			update_option( $this->option_name, $option );

			wp_send_json_success();
		}

		/**
		 * This generates the markup for the notifications indicator if needed.
		 *
		 * @return string
		 */
		public function get_menu_count() {
			if ( $this->get_count() > 0 ) {
				return '<span class="rafflepress-menu-notification-indicator"></span>';
			}

			return '';
		}

		/**
		 * Retrieve the notifications via an ajax call.
		 */
		public function ajax_get_notifications() {

			// Run a security check.
			check_ajax_referer( 'sp-admin-nonce', 'nonce' );

			$notifications_data = array(
				'notifications' => $this->get(),
				'view_url'      => $this->get_view_url(),
			);

			wp_send_json_success( $notifications_data );
		}

		/**
		 * Get the URL for the page where users can see/read notifications.
		 *
		 * @return string
		 */
		public function get_view_url() {
			$disabled = get_option( 'dashboards_disabled', false );

			$url = add_query_arg( 'page', 'rafflepress_reports', admin_url( 'admin.php' ) );

			if ( false !== $disabled ) {
				$url = is_multisite() ? network_admin_url( 'admin.php?page=rafflepress_network' ) : admin_url( 'admin.php?page=rafflepress_settings' );
			}

			return $url;
		}
	}
}

//add_action( 'rafflepress_notification', array( 'RafflePress_Notifications', 'update' ) );
if ( ! function_exists( 'rafflepress_lite_do_notifications_remote' ) ) {

	add_action( 'rafflepress_notifications_remote', 'rafflepress_lite_do_notifications_remote' );
	function rafflepress_lite_do_notifications_remote() {
		$notifications = new RafflePress_Notifications();
		$notifications->update();

	}
}
