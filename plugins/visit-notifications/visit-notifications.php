<?php
/**
 * Plugin Name:       Visit Notifications
 * Plugin URI:        https://support.watchthedot.com/our-plugins/visit-notifications
 * Description:       Quickly receive notifications when someone looks at a page or get a summary of the visitors in a time span
 * Version:           3.2.0
 * Requires PHP:      7.4
 * Requires at least: 6.5
 * Tested up to:      7.1
 * Author:            Watch The Dot
 * Author URI:        https://www.watchthedot.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       visit-notifications
 * Domain Path:       /languages
 *
 * @package VisitNotifications
 */

declare( strict_types=1 );

namespace WatchTheDot\VisitNotifications;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use WP_Term;
use WatchTheDot\VisitNotifications\Settings;
use WatchTheDot\VisitNotifications\Library\AdminApi;
use WatchTheDot\VisitNotifications\Migrator\DataMigrator;

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			?>
		<div class="notice error">
			<p><?php esc_html_e( 'Visit Notifications cannot run because its bundled libraries are missing. Composer has not been run, most likely because this copy was cloned from GitHub.', 'visit-notifications' ); ?></p>
			<p><?php esc_html_e( 'In a development environment, run "composer install". In production, run "composer install --no-dev" or install the plugin from WordPress.org.', 'visit-notifications' ); ?></p>
		</div>
			<?php
		}
	);

	if ( function_exists( 'deactivate_plugins' ) ) {
		// Fix error when plugin is still active when accessing the site on the front end.
		deactivate_plugins( plugin_basename( __FILE__ ), true );
	}

	return;
}

require_once __DIR__ . '/vendor/autoload.php';

/**
 * The main plugin class.
 */
class VisitNotifications {
	/**
	 * The name of the plugin displayed in the admin panel
	 */
	const NAME = 'Visit Notifications';

	/**
	 * The version number used for certain errors when raised
	 */
	const VERSION = '3.2.0';

	/**
	 * The namespace for the plugins settings
	 */
	const TOKEN = 'visitnotifications';

	/**
	 * The ONLY instance of the plugin.
	 * Accessable via ::instance().
	 * Ensures that the hooks are only added once
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * The FULL filepath to this file
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * The FULL directory path to this folder
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * The directory where the plugin's assets are stored
	 *
	 * @var string
	 */
	private string $assets_dir;

	/**
	 * The URL to the plugin's assets.
	 * Used when enqueuing styles and scripts
	 *
	 * @var string
	 */
	private string $assets_url;

	/**
	 * The ONLY settings instance that should be made
	 * Stores related functions to register and display the settings page
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * The ONLY admin API instance that should be made
	 * Provides a wrapper for admin functions. Should only be defined when accessing the admin backend
	 *
	 * @var AdminApi|null
	 */
	private ?AdminApi $admin_api = null;

	/**
	 * The ONLY data migrator instance that should exist
	 * Wraps updating data storage and database migrations between versions
	 *
	 * @var DataMigrator
	 */
	private DataMigrator $datamigrator;

	/**
	 * The per-page options: the meta box on posts and the fields on terms
	 *
	 * @var PageOptions
	 */
	private PageOptions $page_options;

	/**
	 * Set up the plugin and register its hooks.
	 */
	private function __construct() {
		$this->file       = __FILE__;
		$this->dir        = dirname( $this->file );
		$this->assets_dir = trailingslashit( $this->dir ) . 'assets';
		$this->assets_url = esc_url( trailingslashit( plugins_url( '/assets/', $this->file ) ) );

		register_activation_hook( $this->file, [ $this, 'activation' ] );
		register_deactivation_hook( $this->file, [ $this, 'deactivation' ] );

		add_action( 'init', [ $this, 'action_init' ] );
		add_action( 'admin_init', [ $this, 'action_admin_init' ] );
		add_action( 'admin_init', [ $this, 'action_add_privacy_policy_content' ] );
		add_filter( 'plugin_row_meta', [ $this, 'filter_plugin_row_meta' ], 10, 2 );

		$this->settings     = new Settings( $this );
		$this->datamigrator = new DataMigrator( $this );
		$this->page_options = new PageOptions( $this );

		if ( ! is_admin() ) {
			return;
		}

		$this->admin_api = new AdminApi( $this );
	}

	/**
	 * Runs on plugin activation.
	 */
	public function activation() {
	}

	/**
	 * Runs on plugin deactivation: removes the scheduled email events.
	 */
	public function deactivation() {
		// The events are scheduled with an argument ('hourly' or 'daily'), so remove every event for the hook.
		wp_unschedule_hook( self::TOKEN . '_send_emails' );
	}

	/**
	 * Register the visit recorder and make sure the summary emails are scheduled.
	 */
	public function action_init() {
		if ( $this->settings->get( 'enable_notifications' ) ) {
			add_action( 'wp', [ $this, 'action_wp' ] );
			add_action( self::TOKEN . '_send_emails', [ $this, 'cron_send_emails' ] );
		}

		// phpcs:ignore SlevomatCodingStandard.ControlStructures.EarlyExit.EarlyExitNotUsed
		if ( ! wp_next_scheduled( self::TOKEN . '_send_emails', [ 'hourly' ] ) ) {
			wp_schedule_event( time(), 'hourly', self::TOKEN . '_send_emails', [ 'hourly' ] );
		}

		// phpcs:ignore SlevomatCodingStandard.ControlStructures.EarlyExit.EarlyExitNotUsed
		if ( ! wp_next_scheduled( self::TOKEN . '_send_emails', [ 'daily' ] ) ) {
			wp_schedule_event( time(), 'daily', self::TOKEN . '_send_emails', [ 'daily' ] );
		}
	}

	/**
	 * Add the column and bulk actions to every list table, and show the result of a bulk action.
	 */
	public function action_admin_init() {
		// Add to bulk actions
		$post_types = array_keys( get_post_types() );
		$taxonomies = array_keys( get_taxonomies() );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", [ $this, 'filter_manage_post_columns' ] );
			add_action( "manage_{$post_type}_posts_custom_column", [ $this, 'action_manage_post_custom_column' ], 10, 2 );

			add_filter( "bulk_actions-edit-{$post_type}", [ $this, 'filter_bulk_actions_edit_screen' ] );
			add_filter( "handle_bulk_actions-edit-{$post_type}", [ $this, 'filter_handle_bulk_actions_posts' ], 10, 3 );
		}

		foreach ( $taxonomies as $taxonomy ) {
			add_filter( "bulk_actions-edit-{$taxonomy}", [ $this, 'filter_bulk_actions_edit_screen' ] );
			add_filter( "handle_bulk_actions-edit-{$taxonomy}", [ $this, 'filter_handle_bulk_actions_terms' ], 10, 3 );
		}

		// The information here doesn't matter if it's not nonce verified as no action is being performed because of it
		// All that is happening is a count being outputted as a notice
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['enable-vn'] ) ) {
			$count = absint( $_GET['enable-vn'] );
			wpdesk_wp_notice_success(
				esc_html(
					sprintf(
						/* translators: %d: number of posts or terms */
						_n( 'Enabled visit notifications for %d item.', 'Enabled visit notifications for %d items.', $count, 'visit-notifications' ),
						$count
					)
				)
			);
		}

		if ( ! empty( $_GET['disable-vn'] ) ) {
			$count = absint( $_GET['disable-vn'] );
			wpdesk_wp_notice_success(
				esc_html(
					sprintf(
						/* translators: %d: number of posts or terms */
						_n( 'Disabled visit notifications for %d item.', 'Disabled visit notifications for %d items.', $count, 'visit-notifications' ),
						$count
					)
				)
			);
		}
		// phpcs:enable
	}

	/**
	 * Suggest text for the site's privacy policy.
	 */
	public function action_add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . __( 'When notifications are enabled for a page, this site records each visit to it: the time, the browser user agent, the referring page and an anonymised IP address (the last part of an IPv4 address, or the last 80 bits of an IPv6 address, is replaced with zeros).', 'visit-notifications' ) . '</p>'
			. '<p>' . __( 'These details are emailed to the site administrator, either straight away or in an hourly or daily summary, and are deleted from the site once the summary is sent.', 'visit-notifications' ) . '</p>'
			. '<p>' . __( 'Optionally, and only if the site administrator turns on "Look up visitor location" (off by default), the anonymised IP address is sent to ipapi.co, a third-party service, to look up an approximate location and timezone for the email.', 'visit-notifications' ) . '</p>'
			. '<p>' . __( 'If the IP grace period is enabled, a hash of the anonymised IP address is kept for the length of the grace period so that repeat visits are not reported again.', 'visit-notifications' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Visit Notifications', 'visit-notifications' ), wp_kses_post( $content ) );
	}

	/**
	 * Add a Documentation link to the plugin's row on the Plugins screen.
	 *
	 * @param array  $plugin_meta The row's meta links.
	 * @param string $plugin_file The plugin's basename.
	 *
	 * @return array
	 */
	public function filter_plugin_row_meta( array $plugin_meta, $plugin_file ): array {
		if ( $plugin_file !== plugin_basename( __FILE__ ) ) {
			return $plugin_meta;
		}

		return array_merge(
			array_slice( $plugin_meta, 0, 2 ),
			[
				sprintf(
					'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
					esc_url( 'https://support.watchthedot.com/our-plugins/visit-notifications/#documentation' ),
					esc_html__( 'Documentation', 'visit-notifications' )
				),
			],
			array_slice( $plugin_meta, 2 )
		);
	}

	/**
	 * Record the visit to the current page when it should be recorded.
	 */
	public function action_wp() {
		if ( ! $this->check_to_record_visit() ) {
			return;
		}

		$this->record_visit( $this->get_object() );
	}

	/**
	 * Add the plugin's bulk actions.
	 *
	 * @param array $actions Bulk actions.
	 *
	 * @return array
	 */
	public function filter_bulk_actions_edit_screen( array $actions ): array {
		$actions['enable-vn-visit']  = __( 'Enable Visit Notifications (On Visit)', 'visit-notifications' );
		$actions['enable-vn-hourly'] = __( 'Enable Visit Notifications (Hourly)', 'visit-notifications' );
		$actions['disable-vn']       = __( 'Disable Visit Notifications', 'visit-notifications' );

		return $actions;
	}

	/**
	 * Handle the plugin's bulk actions on a post list table.
	 *
	 * @param string|false $redirect_url The URL to return to.
	 * @param string       $action       The bulk action.
	 * @param array        $ids          The selected post IDs.
	 *
	 * @return string|false
	 */
	public function filter_handle_bulk_actions_posts( $redirect_url, $action, $ids ) {
		return $this->filter_handle_bulk_actions( 'post', $redirect_url, $action, $ids );
	}

	/**
	 * Handle the plugin's bulk actions on a term list table.
	 *
	 * @param string|false $redirect_url The URL to return to.
	 * @param string       $action       The bulk action.
	 * @param array        $ids          The selected term IDs.
	 *
	 * @return string|false
	 */
	public function filter_handle_bulk_actions_terms( $redirect_url, $action, $ids ) {
		return $this->filter_handle_bulk_actions( 'tax', $redirect_url, $action, $ids );
	}

	/**
	 * Enable or disable notifications on the selected posts or terms.
	 * WordPress has already checked the list table's nonce; each object is checked against the user's capabilities.
	 *
	 * @param string       $screen_type  'post' or 'tax'.
	 * @param string|false $redirect_url The URL to return to.
	 * @param string       $action       The bulk action.
	 * @param array        $ids          The selected IDs.
	 *
	 * @return string|false
	 */
	public function filter_handle_bulk_actions( $screen_type, $redirect_url, $action, $ids ) {
		$action = (string) $action;

		if ( strpos( $action, 'enable-vn' ) !== 0 && $action !== 'disable-vn' ) {
			return $redirect_url;
		}

		$enable  = strpos( $action, 'enable-vn' ) === 0;
		$objects = [];

		foreach ( (array) $ids as $id ) {
			$id = absint( $id );

			if ( $screen_type === 'post' ) {
				$object = get_post( $id );
				$can    = $object instanceof WP_Post && current_user_can( 'edit_post', $id );
			} else {
				$object = get_term( $id );
				$can    = $object instanceof WP_Term && current_user_can( 'edit_term', $id );
			}

			if ( ! $can ) {
				continue;
			}

			$objects[] = $object;
		}

		foreach ( $objects as $object ) {
			PageOptions::set( $object, PageOptions::ENABLE, $enable ? '1' : '0' );
			if ( ! $enable ) {
				continue;
			}

			PageOptions::set( $object, PageOptions::SCHEDULE, $action === 'enable-vn-visit' ? 'visit' : 'hourly' );
		}

		if ( $redirect_url !== false ) {
			$redirect_url = add_query_arg( $enable ? 'enable-vn' : 'disable-vn', count( $objects ), $redirect_url );
		}

		return $redirect_url;
	}

	/**
	 * Add the Visit Notifications column to post list tables.
	 *
	 * @param array $columns The columns.
	 *
	 * @return array
	 */
	public function filter_manage_post_columns( array $columns ): array {
		$columns['vn'] = __( 'Visit Notifications', 'visit-notifications' );

		return $columns;
	}

	/**
	 * Print the Visit Notifications column.
	 *
	 * @param string $column_key The column.
	 * @param int    $post_id    The post ID.
	 */
	public function action_manage_post_custom_column( $column_key, $post_id ) {
		if ( $column_key !== 'vn' ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! PageOptions::is_on( PageOptions::get( $post, PageOptions::ENABLE ) ) ) {
			echo esc_html__( 'Disabled', 'visit-notifications' );
			return;
		}

		$schedules = PageOptions::schedules();
		$schedule  = PageOptions::get( $post, PageOptions::SCHEDULE );

		echo esc_html(
			sprintf(
				/* translators: %s: the notification schedule, such as "Hourly" */
				__( 'Enabled (%s)', 'visit-notifications' ),
				$schedules[ $schedule ] ?? $schedule
			)
		);
	}

	/**
	 * Send the hourly or daily summary emails.
	 *
	 * @param string $frequency 'hourly' or 'daily'.
	 */
	public function cron_send_emails( $frequency ) {
		$meta_query = [
			'relation' => 'AND',
			[
				'key'     => 'vn_enable_notifications',
				'compare' => '=',
				'value'   => '1',
			],
			[
				'key'     => 'vn_schedule',
				'compare' => '=',
				'value'   => $frequency,
			],
		];

		// Do this filtering on the database side to avoid getting tons of data
		$terms   = get_terms(
			[
				'taxonomy'   => array_keys( get_taxonomies( [], 'names' ) ),
				'hide_empty' => false,
				'number'     => 0,
				'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			]
		);
		$objects = array_merge(
			get_posts(
				[
					'post_type'   => 'any',
					'meta_query'  => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'numberposts' => -1,
				]
			),
			is_array( $terms ) ? $terms : []
		);

		foreach ( $objects as $object ) {
			// Only send the notification email if the visitor list is not empty
			$data = $this->get_meta( $object, self::TOKEN . '_visitors', true );

			if ( empty( $data ) || ! is_array( $data ) ) {
				continue;
			}

			$this->send_notification_email( $object, $data, true );
			$this->set_meta( $object, self::TOKEN . '_visitors', [] );
		}
	}

	/**
	 * Record a visit: send the email now, or keep it for the next summary.
	 *
	 * @param WP_Post|WP_Term|null $object The visited post or term.
	 */
	protected function record_visit( $object ) {
		if ( is_null( $object ) ) {
			return;
		}

		// Get the schedule for the post
		$schedule = PageOptions::get( $object, PageOptions::SCHEDULE );

		// Create the visitor data
		$visitor = [
			'time'       => time(),

			// Browser Information
			// @see https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/wc-core-functions.php#L1369
			'user_agent' => sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? 'unknown' ) ),
		];

		$referer            = sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) );
		$visitor['referer'] = filter_var( $referer, FILTER_VALIDATE_URL ) ? $referer : 'unknown';

		$ip           = $this->get_anonymised_ip();
		$loc_timezone = null;

		if ( $ip !== '' ) {
			// Collect the visitor's anonymised IP address
			$visitor['ip_addr'] = $ip;

			/**
			 * Whether to look up the approximate location and timezone of the anonymised IP address with ipapi.co.
			 *
			 * @param bool                $lookup  The "Look up visitor location" setting, off by default.
			 * @param string              $ip      The anonymised IP address.
			 * @param WP_Post|WP_Term     $object  The visited post or term.
			 */
			if ( apply_filters( 'visitnotifications_lookup_location', (bool) $this->settings->get( 'lookup_location' ), $ip, $object ) ) {
				$loc_timezone = $this->get_location_and_timezone( $ip );
			}
		}

		// If the location and timezone information exist, add the information to the visitor data
		if ( ! is_null( $loc_timezone ) ) {
			$visitor['location'] = $loc_timezone['location'];
			$visitor['timezone'] = $loc_timezone['timezone'];
		}

		// If the send schedule is set to send an email on the visit, create and send the email
		// If it is setup to be sent hourly or daily, store the visitor information in the meta for the object
		if ( $schedule === 'hourly' || $schedule === 'daily' ) {
			$visitors   = $this->get_meta( $object, self::TOKEN . '_visitors', true ) ?: [];
			$visitors[] = $visitor;
			$this->set_meta( $object, self::TOKEN . '_visitors', $visitors );
		} else {
			$this->send_notification_email( $object, $visitor );
		}

		if ( ! $this->settings->get( 'ip_grace_period' ) || $ip === '' ) {
			return;
		}

		// We are going to hash the anonymised IP address to do this otherwise it would be possible to
		// get a users IP address by putting the two data points together.
		$key   = md5( $ip );
		$until = time() + (int) $this->settings->get( 'ip_grace_period_duration' );

		if ( $this->settings->get( 'ip_grace_period_context' ) === 'site' ) {
			$graceperiod         = get_option( self::TOKEN . '_ip_grace_period_data', [] );
			$graceperiod         = is_array( $graceperiod ) ? $graceperiod : [];
			$graceperiod[ $key ] = $until;

			update_option( self::TOKEN . '_ip_grace_period_data', $graceperiod, false );
		} elseif ( $this->settings->get( 'ip_grace_period_context' ) === 'post' ) {
			$graceperiod         = $this->get_meta( $object, self::TOKEN . '_ip_grace_period_data', true ) ?: [];
			$graceperiod[ $key ] = $until;

			$this->set_meta( $object, self::TOKEN . '_ip_grace_period_data', $graceperiod );
		}
	}

	/**
	 * Use IP API to get the location and timezone of an IP Address (Either IPv4 or IPv6)
	 *
	 * @param string $ip The anonymised IP address.
	 * @return ?array
	 */
	protected function get_location_and_timezone( string $ip ): ?array {
		// Access the API endpoint
		// TODO: Add the ability to insert an API key
		$response = wp_remote_get(
			'https://ipapi.co/' . rawurlencode( $ip ) . '/json/',
			[
				'timeout' => 1,
			]
		);

		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}

		// Decode the JSON body of the request
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// If the response indicates an error, return null
		if ( ! is_array( $body ) || ! empty( $body['error'] ) ) {
			return null;
		}

		$location = array_filter(
			[
				sanitize_text_field( (string) ( $body['city'] ?? '' ) ),
				sanitize_text_field( (string) ( $body['country_name'] ?? '' ) ),
			]
		);

		// Create the data array
		return [
			'location' => implode( ', ', $location ),
			'timezone' => sanitize_text_field( (string) ( $body['timezone'] ?? '' ) ),
		];
	}

	/**
	 * Email the visit, or the summary of visits, to the site administrator.
	 *
	 * @param WP_Post|WP_Term $object  The visited post or term.
	 * @param array           $data    One visitor, or a list of visitors when grouped.
	 * @param bool            $grouped Whether this is an hourly or daily summary.
	 */
	protected function send_notification_email( $object, array $data, bool $grouped = false ) {
		$site_name = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$title     = $object instanceof WP_Post ? get_the_title( $object ) : $object->name;
		$title     = wp_specialchars_decode( wp_strip_all_tags( $title ), ENT_QUOTES );

		// Is the email to be sent the delayed summary email or sent on visit?
		if ( $grouped ) {
			/* translators: 1: site name, 2: page title */
			$subject       = sprintf( __( '[%1$s] Visitor Report for %2$s', 'visit-notifications' ), $site_name, $title );
			$template_name = 'delayed.php';
			$args          = [
				'visitors' => $data,
			];
		} else {
			/* translators: 1: site name, 2: page title */
			$subject       = sprintf( __( '[%1$s] New Visitor on %2$s', 'visit-notifications' ), $site_name, $title );
			$template_name = 'single.php';
			$args          = [
				'visitor' => $data,
			];
		}

		// Set general variables for template
		$args['schedule'] = PageOptions::get( $object, PageOptions::SCHEDULE );
		$args['object']   = $object;

		$template = locate_template( 'templates/' . self::TOKEN . '/' . $template_name, false, false )
			?: __DIR__ . '/templates/emails/' . $template_name;

		ob_start();
		self::render_template( $template, $args );
		$message = ob_get_clean();

		// TODO: Add setting for email for notifications to be sent to
		wp_mail(
			get_option( 'admin_email' ),
			$subject,
			$message,
			[
				'Content-Type: text/html; charset=UTF-8',
			]
		);
	}

	/**
	 * Include an email template with its arguments as local variables.
	 *
	 * @param string $template The template's path.
	 * @param array  $args     The template's variables.
	 */
	private static function render_template( string $template, array $args ) {
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		extract( $args, EXTR_SKIP );
		require $template;
	}

	/**
	 * Get an overridable option from a post id and compare it to the global default in the settings.
	 * The page's value is 'global', 'on' or 'off'.
	 *
	 * @param WP_Post|WP_Term $object       The post or term.
	 * @param string          $meta_key     The page's meta key.
	 * @param string          $setting_name The global setting.
	 *
	 * @return bool
	 */
	protected function get_overridable_checkbox( $object, $meta_key, $setting_name ): bool {
		// Step 1) Get the page's own choice
		$value = PageOptions::get( $object, $meta_key );

		if ( $value === 'on' || $value === 'off' ) {
			return $value === 'on';
		}

		// Step 2) Get the global default when the page has no choice or respects the global one
		return (bool) $this->settings->get( $setting_name );
	}

	/**
	 * The post or term being viewed, if any.
	 *
	 * @return WP_Post|WP_Term|null
	 */
	protected function get_object() {
		if ( is_singular() ) {
			$post = get_post();

			return $post instanceof WP_Post ? $post : null;
		}

		// Category, tag and custom taxonomy archives. Other archives (author, date, post type) have no term.
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();

			return $term instanceof WP_Term ? $term : null;
		}

		return null;
	}

	/**
	 * This should replace all $this->get_meta calls, we need to abstract this for posts and taxs
	 *
	 * @param WP_Post|WP_Term|null $object The post or term.
	 * @param string               $name   The meta key.
	 * @param bool                 $single Whether to return a single value.
	 *
	 * @return mixed
	 */
	protected function get_meta( $object, string $name, bool $single = false ) {
		if ( $object instanceof WP_Post ) {
			return get_post_meta( $object->ID, $name, $single );
		}

		if ( $object instanceof WP_Term ) {
			return get_term_meta( $object->term_id, $name, $single );
		}

		return null;
	}

	/**
	 * This should replace all set_post_meta calls, we need to abstract this for posts and taxs
	 *
	 * @param WP_Post|WP_Term|null $object The post or term.
	 * @param string               $name   The meta key.
	 * @param mixed                $value  The value.
	 *
	 * @return mixed
	 */
	protected function set_meta( $object, string $name, $value ) {
		if ( $object instanceof WP_Post ) {
			return update_post_meta( $object->ID, $name, $value );
		}

		if ( $object instanceof WP_Term ) {
			return update_term_meta( $object->term_id, $name, $value );
		}

		return null;
	}

	/**
	 * Whether the current request is a visit that should be recorded.
	 *
	 * @return bool
	 */
	private function check_to_record_visit(): bool {
		// Zeroly if we are in the admin section, is_archive is fired therefore if is_admin is true
		// We don't want to send any notifications
		if ( is_admin() ) {
			return false;
		}

		// Firstly if the page visited is NOT a single, singular or archive page, we don't care about it
		if ( ! ( is_singular() || is_archive() ) ) {
			return false;
		}

		$object = $this->get_object();

		if ( is_null( $object ) ) {
			return false;
		}

		// Secondly, check if the field is enabled in the post settings
		if ( ! PageOptions::is_on( PageOptions::get( $object, PageOptions::ENABLE ) ) ) {
			return false;
		}

		// Now we get to more conditional checks
		// Check if user agent could be a bot
		if ( $this->settings->get( 'disable_crawlers' ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$user_agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );

			if ( strpos( strtolower( $user_agent ), 'bot' ) !== false ) {
				return false;
			}
		}

		// Check what situation we have if a user is logged in
		$send_if_logged_in = $this->get_overridable_checkbox( $object, PageOptions::LOGGED_IN, 'enable_logged_in_users' );
		if ( is_user_logged_in() && ! $send_if_logged_in ) {
			return false;
		}

		// Check if IP grace period is enabled and IP address has already fired
		$ip = $this->get_anonymised_ip();
		if ( ! $this->settings->get( 'ip_grace_period' ) || $ip === '' ) {
			return true;
		}

		$key     = md5( $ip );
		$context = $this->settings->get( 'ip_grace_period_context' );

		if ( $context === 'post' ) {
			$graceperiod = $this->get_meta( $object, self::TOKEN . '_ip_grace_period_data', true );
		} else {
			$graceperiod = get_option( self::TOKEN . '_ip_grace_period_data', [] );
		}
		$graceperiod = is_array( $graceperiod ) ? $graceperiod : [];
		$oldcount    = count( $graceperiod );

		// 1) Filter out expired graces
		$graceperiod = array_filter(
			$graceperiod,
			static fn ( $value ) => $value > time(),
		);

		// 2) If number of graced IP addresses has changed, update the database
		if ( $oldcount !== count( $graceperiod ) ) {
			if ( $context === 'post' ) {
				$this->set_meta( $object, self::TOKEN . '_ip_grace_period_data', $graceperiod );
			} else {
				update_option( self::TOKEN . '_ip_grace_period_data', $graceperiod, false );
			}
		}

		// 3) If key exists, don't record the visit
		return ! array_key_exists( $key, $graceperiod );
	}

	/**
	 * The visitor's anonymised IP address, or '' when the request has no valid one.
	 *
	 * @return string
	 */
	private function get_anonymised_ip(): string {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );

		return $this->anonymize_ip_address( $ip );
	}

	/**
	 * Anonymize the IP address given by the Request. Following what Google does in Google Analytics.
	 *
	 * @link https://support.google.com/analytics/answer/2763052?hl=en
	 *
	 * @param string $ip The IP address.
	 *
	 * @return string The anonymised address, or '' when $ip is not a valid IP address.
	 */
	private function anonymize_ip_address( string $ip ): string {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip_length = 4;
			$overwrite = 1;
		} elseif ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$ip_length = 16;
			$overwrite = 10;
		} else {
			return '';
		}

		$packed = inet_pton( $ip );
		if ( $packed === false || strlen( $packed ) !== $ip_length ) {
			return '';
		}

		// Adapted from link below, to overwrite either the last octet of IPv4 or the last 10 bytes of IPv6
		// https://stackoverflow.com/a/17533430/5682913
		$packed = substr( $packed, 0, $overwrite * -1 ) . str_repeat( "\x00", $overwrite );

		// Convert back to decimal or hexadecimal for ease of reading
		$anonymised = inet_ntop( $packed );

		return $anonymised === false ? '' : $anonymised;
	}

	/* === GETTERS AND INSTANCES === */

	/**
	 * The plugin's main file.
	 *
	 * @return string
	 */
	public function get_filename(): string {
		return $this->file;
	}

	/**
	 * The plugin's directory.
	 *
	 * @return string
	 */
	public function get_directory(): string {
		return $this->dir;
	}

	/**
	 * The plugin's assets directory.
	 *
	 * @return string
	 */
	public function get_assets_dir(): string {
		return $this->assets_dir;
	}

	/**
	 * The URL of the plugin's assets.
	 *
	 * @return string
	 */
	public function get_assets_url(): string {
		return $this->assets_url;
	}

	/**
	 * The settings.
	 *
	 * @return Settings
	 */
	public function settings_instance(): Settings {
		return $this->settings;
	}

	/**
	 * The admin API, which only exists in the admin.
	 *
	 * @return AdminApi|null
	 */
	public function adminapi_instance(): ?AdminApi {
		return $this->admin_api;
	}

	/**
	 * The data migrator.
	 *
	 * @return DataMigrator
	 */
	public function datamigrator_instance(): DataMigrator {
		return $this->datamigrator;
	}

	/**
	 * The per-page options.
	 *
	 * @return PageOptions
	 */
	public function page_options_instance(): PageOptions {
		return $this->page_options;
	}

	/**
	 * Start the plugin, on plugins_loaded.
	 */
	public static function boot(): void {
		self::instance();
	}

	/**
	 * The plugin.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __clone() {
		_doing_it_wrong( __FUNCTION__, esc_html( 'Cloning of ' . self::class . ' is forbidden' ), esc_attr( self::VERSION ) );
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html( 'Unserializing instances of ' . self::class . ' is forbidden' ), esc_attr( self::VERSION ) );
	}
}

add_action( 'plugins_loaded', [ VisitNotifications::class, 'boot' ] );
