<?php
/**
 * Plugin Name: Viewlume – Content Analytics
 * Description: Lightweight page and post analytics for WordPress. Tracks views by content and day, with a simple admin dashboard and per-post stats.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Saubhik M
 * Author URI: https://profiles.wordpress.org/saubhikm
 * License: GPL-2.0-or-later
 * Text Domain: viewlume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VIEWLUME_VERSION', '1.0.0' );
define( 'VIEWLUME_FILE', __FILE__ );
define( 'VIEWLUME_DIR', plugin_dir_path( __FILE__ ) );
define( 'VIEWLUME_URL', plugin_dir_url( __FILE__ ) );

final class Viewlume_Plugin {

	private static $instance = null;
	private $table;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		global $wpdb;

		$this->table = $wpdb->prefix . 'viewlume_views';

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
		add_action( 'wp_ajax_viewlume_track_view', [ $this, 'track_view' ] );
		add_action( 'wp_ajax_nopriv_viewlume_track_view', [ $this, 'track_view' ] );

		add_action( 'admin_menu', [ $this, 'admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_assets' ] );
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_post_viewlume_delete_data', [ $this, 'handle_delete_data' ] );
	}

	public static function activate() {
		global $wpdb;

		$table = $wpdb->prefix . 'viewlume_views';
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			view_date date NOT NULL,
			views bigint(20) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY (id),
			UNIQUE KEY post_date (post_id, view_date),
			KEY post_id (post_id),
			KEY view_date (view_date)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange

		add_option( 'viewlume_exclude_admins', 1 );
		add_option( 'viewlume_track_logged_in', 1 );
		add_option( 'viewlume_delete_on_uninstall', 1 );
		add_option( 'viewlume_delete_on_deactivate', 0 );
	}

	private static function drop_current_site_table() {
		global $wpdb;

		$table = $wpdb->prefix . 'viewlume_views';

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->prepare(
				'DROP TABLE IF EXISTS %i', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
				$table
			)
		);
	}

	public static function deactivate() {
		if ( ! get_option( 'viewlume_delete_on_deactivate', 0 ) ) {
			return;
		}

		if ( is_multisite() ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';

			if ( is_plugin_active_for_network( plugin_basename( VIEWLUME_FILE ) ) ) {
				$current_blog_id = get_current_blog_id();
				$site_ids = get_sites(
					[
						'fields' => 'ids',
						'number' => 0,
					]
				);

				foreach ( $site_ids as $site_id ) {
					switch_to_blog( $site_id );

					if ( get_option( 'viewlume_delete_on_deactivate', 0 ) ) {
						self::drop_current_site_table();
					}

					restore_current_blog();
				}

				switch_to_blog( $current_blog_id );
				return;
			}
		}

		self::drop_current_site_table();
	}

	public static function uninstall() {
		if ( ! get_option( 'viewlume_delete_on_uninstall', 1 ) ) {
			return;
		}

		if ( is_multisite() ) {
			$current_blog_id = get_current_blog_id();
			$site_ids = get_sites(
				[
					'fields' => 'ids',
					'number' => 0,
				]
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );

				self::drop_current_site_table();

				delete_option( 'viewlume_exclude_admins' );
				delete_option( 'viewlume_track_logged_in' );
				delete_option( 'viewlume_delete_on_uninstall' );
				delete_option( 'viewlume_delete_on_deactivate' );

				restore_current_blog();
			}

			switch_to_blog( $current_blog_id );
			return;
		}

		self::drop_current_site_table();

		delete_option( 'viewlume_exclude_admins' );
		delete_option( 'viewlume_track_logged_in' );
		delete_option( 'viewlume_delete_on_uninstall' );
		delete_option( 'viewlume_delete_on_deactivate' );
	}

	public function register_settings() {
		register_setting(
			'viewlume_settings',
			'viewlume_exclude_admins',
			[
				'type' => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default' => 1,
			]
		);

		register_setting(
			'viewlume_settings',
			'viewlume_track_logged_in',
			[
				'type' => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default' => 1,
			]
		);

		register_setting(
			'viewlume_settings',
			'viewlume_delete_on_uninstall',
			[
				'type' => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default' => 1,
			]
		);

		register_setting(
			'viewlume_settings',
			'viewlume_delete_on_deactivate',
			[
				'type' => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default' => 0,
			]
		);
	}

	public function enqueue_frontend() {
		if ( ! is_singular( [ 'post', 'page' ] ) || is_preview() ) {
			return;
		}

		if (
			get_option( 'viewlume_exclude_admins', 1 ) &&
			current_user_can( 'manage_options' )
		) {
			return;
		}

		if (
			! get_option( 'viewlume_track_logged_in', 1 ) &&
			is_user_logged_in()
		) {
			return;
		}

		wp_enqueue_script(
			'viewlume-tracker',
			VIEWLUME_URL . 'assets/tracker.js',
			[],
			VIEWLUME_VERSION,
			true
		);

		wp_localize_script(
			'viewlume-tracker',
			'ViewlumeAnalytics',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'viewlume_track_view' ),
				'postId'  => get_queried_object_id(),
			]
		);
	}

	public function track_view() {
		check_ajax_referer( 'viewlume_track_view', 'nonce' );

		$post_id = isset( $_POST['post_id'] )
			? absint( wp_unslash( $_POST['post_id'] ) )
			: 0;

		if (
			! $post_id ||
			! in_array(
				get_post_type( $post_id ),
				[ 'post', 'page' ],
				true
			) ||
			'publish' !== get_post_status( $post_id )
		) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid content.', 'viewlume' ),
				],
				400
			);
		}

		if (
			get_option( 'viewlume_exclude_admins', 1 ) &&
			current_user_can( 'manage_options' )
		) {
			wp_send_json_success();
		}

		if (
			! get_option( 'viewlume_track_logged_in', 1 ) &&
			is_user_logged_in()
		) {
			wp_send_json_success();
		}

		global $wpdb;

		$date = current_time( 'Y-m-d' );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'INSERT INTO %i (post_id, view_date, views)
				VALUES (%d, %s, 1)
				ON DUPLICATE KEY UPDATE views = views + 1',
				$this->table,
				$post_id,
				$date
			)
		);

		wp_send_json_success();
	}

	public function admin_menu() {
		add_menu_page(
			__( 'Content Analytics', 'viewlume' ),
			__( 'Analytics', 'viewlume' ),
			'manage_options',
			'viewlume-analytics',
			[ $this, 'dashboard_page' ],
			'dashicons-chart-area'
		);

		add_submenu_page(
			'viewlume-analytics',
			__( 'Settings', 'viewlume' ),
			__( 'Settings', 'viewlume' ),
			'manage_options',
			'viewlume-settings',
			[ $this, 'settings_page' ]
		);
	}

	public function admin_assets( $hook ) {
		if ( strpos( $hook, 'viewlume-' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'viewlume-admin',
			VIEWLUME_URL . 'assets/admin.css',
			[],
			VIEWLUME_VERSION
		);
	}

	private function get_totals( $from, $to ) {
		global $wpdb;

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COALESCE(SUM(views), 0)
				FROM %i
				WHERE view_date BETWEEN %s AND %s',
				$this->table,
				$from,
				$to
			)
		);
	}

	private function get_daily( $from, $to ) {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT view_date, SUM(views) AS views
				FROM %i
				WHERE view_date BETWEEN %s AND %s
				GROUP BY view_date
				ORDER BY view_date ASC',
				$this->table,
				$from,
				$to
			)
		);
	}

	private function get_top_content( $from, $to, $limit = 10 ) {
		global $wpdb;

		$limit = absint( $limit );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT v.post_id,
					SUM(v.views) AS views,
					p.post_title,
					p.post_type
				FROM %i AS v
				INNER JOIN %i AS p ON p.ID = v.post_id
				WHERE v.view_date BETWEEN %s AND %s
				AND p.post_status = %s
				GROUP BY v.post_id
				ORDER BY views DESC
				LIMIT %d',
				$this->table,
				$wpdb->posts,
				$from,
				$to,
				'publish',
				$limit
			)
		);
	}

	private function get_content_count( $type ) {
		$query = new WP_Query(
			[
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
			]
		);

		return (int) $query->found_posts;
	}

	private function validate_date( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}

		$value = sanitize_text_field( $value );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}

		$timestamp = strtotime( $value );

		return false === $timestamp
			? false
			: gmdate( 'Y-m-d', $timestamp );
	}

	public function dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$to = current_time( 'Y-m-d' );

		$from = wp_date(
			'Y-m-d',
			strtotime(
				'-29 days',
				current_time( 'timestamp' )
			)
		);

		$from_input = filter_input(
			INPUT_GET,
			'from',
			FILTER_UNSAFE_RAW
		);

		$to_input = filter_input(
			INPUT_GET,
			'to',
			FILTER_UNSAFE_RAW
		);

		$validated_from = $this->validate_date( $from_input );
		$validated_to   = $this->validate_date( $to_input );

		if ( false !== $validated_from ) {
			$from = $validated_from;
		}

		if ( false !== $validated_to ) {
			$to = $validated_to;
		}

		if ( $from > $to ) {
			[ $from, $to ] = [ $to, $from ];
		}

		$daily = $this->get_daily( $from, $to );
		$top   = $this->get_top_content( $from, $to );
		$total = $this->get_totals( $from, $to );
		$posts = $this->get_content_count( 'post' );
		$pages = $this->get_content_count( 'page' );
		?>

		<div class="wrap viewlume-wrap">
			<h1><?php esc_html_e( 'Content Analytics', 'viewlume' ); ?></h1>

			<form class="viewlume-filter" method="get">
				<input
					type="hidden"
					name="page"
					value="viewlume-analytics"
				>

				<label>
					<?php esc_html_e( 'From', 'viewlume' ); ?>
					<input
						type="date"
						name="from"
						value="<?php echo esc_attr( $from ); ?>"
					>
				</label>

				<label>
					<?php esc_html_e( 'To', 'viewlume' ); ?>
					<input
						type="date"
						name="to"
						value="<?php echo esc_attr( $to ); ?>"
					>
				</label>

				<button
					class="button button-primary"
					type="submit"
				>
					<?php esc_html_e( 'Apply', 'viewlume' ); ?>
				</button>
			</form>

			<div class="viewlume-cards">
				<div class="viewlume-card">
					<span><?php esc_html_e( 'Total views', 'viewlume' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong>
				</div>

				<div class="viewlume-card">
					<span><?php esc_html_e( 'Published posts', 'viewlume' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $posts ) ); ?></strong>
				</div>

				<div class="viewlume-card">
					<span><?php esc_html_e( 'Published pages', 'viewlume' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $pages ) ); ?></strong>
				</div>
			</div>

			<div class="viewlume-panel">
				<h2><?php esc_html_e( 'Views over time', 'viewlume' ); ?></h2>

				<?php if ( $daily ) : ?>
					<?php
					$max = max(
						array_map(
							static fn( $row ) => (int) $row->views,
							$daily
						)
					);
					?>

					<div
						class="viewlume-chart"
						aria-label="<?php esc_attr_e( 'Views over time', 'viewlume' ); ?>"
					>
						<?php foreach ( $daily as $row ) : ?>
							<?php
							$height = $max
								? max(
									4,
									round(
										(
											(int) $row->views /
											$max
										) * 100
									)
								)
								: 4;
							?>

							<div
								class="viewlume-bar-wrap"
								title="<?php echo esc_attr( $row->view_date . ': ' . number_format_i18n( $row->views ) . ' views' ); ?>"
							>
								<div
									class="viewlume-bar"
									style="height:<?php echo esc_attr( $height ); ?>%;"
								></div>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="viewlume-axis">
						<span><?php echo esc_html( $from ); ?></span>
						<span><?php echo esc_html( $to ); ?></span>
					</div>
				<?php else : ?>
					<p>
						<?php
						esc_html_e(
							'No views recorded for this period.',
							'viewlume'
						);
						?>
					</p>
				<?php endif; ?>
			</div>

			<div class="viewlume-panel">
				<h2><?php esc_html_e( 'Top content', 'viewlume' ); ?></h2>

				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Content', 'viewlume' ); ?></th>
							<th><?php esc_html_e( 'Type', 'viewlume' ); ?></th>
							<th><?php esc_html_e( 'Views', 'viewlume' ); ?></th>
						</tr>
					</thead>

					<tbody>
						<?php if ( $top ) : ?>
							<?php foreach ( $top as $row ) : ?>
								<tr>
									<td>
										<a href="<?php echo esc_url( get_edit_post_link( $row->post_id ) ); ?>">
											<?php
											echo esc_html(
												$row->post_title
													? $row->post_title
													: __( '(no title)', 'viewlume' )
											);
											?>
										</a>
									</td>

									<td>
										<?php echo esc_html( ucfirst( $row->post_type ) ); ?>
									</td>

									<td>
										<?php echo esc_html( number_format_i18n( $row->views ) ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php else : ?>
							<tr>
								<td colspan="3">
									<?php esc_html_e( 'No data available.', 'viewlume' ); ?>
								</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>

		<?php
	}

	public function add_meta_box() {
		foreach ( [ 'post', 'page' ] as $screen ) {
			add_meta_box(
				'viewlume_stats',
				__( 'Analytics', 'viewlume' ),
				[ $this, 'meta_box' ],
				$screen,
				'side',
				'default'
			);
		}
	}

	public function meta_box( $post ) {
		global $wpdb;

		$views = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COALESCE(SUM(views), 0)
				FROM %i
				WHERE post_id = %d',
				$this->table,
				$post->ID
			)
		);

		$today = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COALESCE(SUM(views), 0)
				FROM %i
				WHERE post_id = %d
				AND view_date = %s',
				$this->table,
				$post->ID,
				current_time( 'Y-m-d' )
			)
		);

		echo '<p><strong>';
		echo esc_html( number_format_i18n( $views ) );
		echo '</strong> ';
		esc_html_e( 'total views', 'viewlume' );
		echo '</p>';

		echo '<p><strong>';
		echo esc_html( number_format_i18n( $today ) );
		echo '</strong> ';
		esc_html_e( 'views today', 'viewlume' );
		echo '</p>';

		echo '<p><a href="' .
			esc_url(
				admin_url( 'admin.php?page=viewlume-analytics' )
			) .
			'">';

		esc_html_e(
			'View analytics dashboard',
			'viewlume'
		);

		echo '</a></p>';
	}

	public function handle_delete_data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__(
					'You do not have permission to perform this action.',
					'viewlume'
				)
			);
		}

		check_admin_referer(
			'viewlume_delete_data_action',
			'viewlume_delete_data_nonce'
		);

		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->prepare(
				'TRUNCATE TABLE %i',
				$this->table
			)
		);

		wp_safe_redirect(
			add_query_arg(
				[
					'page'               => 'viewlume-settings',
					'viewlume_deleted' => 1,
				],
				admin_url( 'admin.php' )
			)
		);

		exit;
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$deleted = filter_input(
			INPUT_GET,
			'viewlume_deleted',
			FILTER_VALIDATE_INT
		);

		$deleted = false === $deleted || null === $deleted
			? 0
			: absint( $deleted );
		?>

		<div class="wrap viewlume-wrap">

			<?php if ( 1 === $deleted ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						esc_html_e(
							'Analytics data deleted.',
							'viewlume'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<h1>
				<?php
				esc_html_e(
					'Content Analytics Settings',
					'viewlume'
				);
				?>
			</h1>

			<form
				method="post"
				action="options.php"
				class="viewlume-settings"
			>
				<?php settings_fields( 'viewlume_settings' ); ?>

				<p>
					<label>
						<input
							type="hidden"
							name="viewlume_exclude_admins"
							value="0"
						>

						<input
							type="checkbox"
							name="viewlume_exclude_admins"
							value="1"
							<?php checked( get_option( 'viewlume_exclude_admins', 1 ), 1 ); ?>
						>

						<?php
						esc_html_e(
							'Exclude administrators from tracking',
							'viewlume'
						);
						?>
					</label>
				</p>

				<p>
					<label>
						<input
							type="hidden"
							name="viewlume_track_logged_in"
							value="0"
						>

						<input
							type="checkbox"
							name="viewlume_track_logged_in"
							value="1"
							<?php checked( get_option( 'viewlume_track_logged_in', 1 ), 1 ); ?>
						>

						<?php
						esc_html_e(
							'Track logged-in users',
							'viewlume'
						);
						?>
					</label>
				</p>

				<p>
					<label>
						<input
							type="hidden"
							name="viewlume_delete_on_uninstall"
							value="0"
						>

						<input
							type="checkbox"
							name="viewlume_delete_on_uninstall"
							value="1"
							<?php checked( get_option( 'viewlume_delete_on_uninstall', 1 ), 1 ); ?>
						>

						<?php
						esc_html_e(
							'Delete all Viewlume data when the plugin is deleted',
							'viewlume'
						);
						?>
					</label>
				</p>

				<p class="description">
					<?php
					esc_html_e(
						'When enabled, deleting the plugin removes Viewlume analytics data and settings. When disabled, Viewlume data is retained.',
						'viewlume'
					);
					?>
				</p>

				<p>
					<label>
						<input
							type="hidden"
							name="viewlume_delete_on_deactivate"
							value="0"
						>

						<input
							type="checkbox"
							name="viewlume_delete_on_deactivate"
							value="1"
							<?php checked( get_option( 'viewlume_delete_on_deactivate', 0 ), 1 ); ?>
						>

						<?php
						esc_html_e(
							'Delete analytics table when Viewlume is deactivated',
							'viewlume'
						);
						?>
					</label>
				</p>

				<p class="description">
					<?php
					esc_html_e(
						'When enabled, deactivating Viewlume drops the analytics table. The table is recreated when the plugin is activated again.',
						'viewlume'
					);
					?>
				</p>

				<?php submit_button(); ?>
			</form>

			<hr>

			<h2>
				<?php
				esc_html_e(
					'Delete analytics data',
					'viewlume'
				);
				?>
			</h2>

			<p>
				<?php
				esc_html_e(
					'This permanently removes all recorded view counts.',
					'viewlume'
				);
				?>
			</p>

			<form
				method="post"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				onsubmit="return confirm('Delete all analytics data? This cannot be undone.');"
			>
				<input
					type="hidden"
					name="action"
					value="viewlume_delete_data"
				>

				<?php
				wp_nonce_field(
					'viewlume_delete_data_action',
					'viewlume_delete_data_nonce'
				);
				?>

				<button
					class="button button-secondary"
					type="submit"
				>
					<?php
					esc_html_e(
						'Delete all analytics data',
						'viewlume'
					);
					?>
				</button>
			</form>
		</div>

		<?php
	}
}

register_activation_hook(
	VIEWLUME_FILE,
	[ 'Viewlume_Plugin', 'activate' ]
);

register_deactivation_hook(
	VIEWLUME_FILE,
	[ 'Viewlume_Plugin', 'deactivate' ]
);

register_uninstall_hook(
	VIEWLUME_FILE,
	[ 'Viewlume_Plugin', 'uninstall' ]
);

Viewlume_Plugin::instance();