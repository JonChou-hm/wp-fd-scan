<?php
/**
 * Family screens: the Diagnostics section of the Settings screen.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Admin;

use Lazybee\Core\Core;
use Lazybee\Core\Registry;
use Lazybee\Core\Settings\PageRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Renders read-only diagnostics of the WordPress installation.
 *
 * The cards describe the installation, not a single plugin: environment,
 * autoloaded options, cron events, object cache and expired transients.
 * Nothing is collected in the background and nothing is written.
 *
 * @since 2.17.0
 */
final class DiagnosticsPage {

	/**
	 * Page slug of the former Diagnostics screen.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const SLUG = 'lazybee-diagnostics';

	/**
	 * Tells whether the current user may read the diagnostics.
	 *
	 * The section shows details of the installation, such as server software
	 * and versions, so `manage_options` is required in addition to the
	 * capability of the plugin providing the section.
	 *
	 * @since 2.45.0
	 *
	 * @return bool True with `manage_options`.
	 */
	public static function may_view() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Renders every card, then lets plugins append their own.
	 *
	 * @since 2.17.0
	 */
	public static function render_cards() {

		if ( ! self::may_view() ) {
			printf(
				'<div class="lbee-alert lbee-alert--info" role="status"><p>%s</p></div>',
				esc_html__( 'Diagnostics are available to administrators only.', 'lazybee-admin' )
			);
			return;
		}

		// The card about the loaded library and Design System comes first.
		self::render_about_card();

		self::render_environment_card();
		self::render_autoloaded_options_card();
		self::render_cron_events_card();
		self::render_object_cache_card();
		self::render_expired_transients_card();

		/**
		 * Fires after the library's own diagnostics cards.
		 *
		 * Lets a plugin print cards with its own diagnostics.
		 *
		 * @since 2.17.0
		 */
		do_action( 'lazybee_diagnostics_cards' );
	}

	/**
	 * Renders the card about the library, the Design System and the author.
	 *
	 * A table of versions per plugin is added only when the installed plugins
	 * bundle differing versions.
	 *
	 * @since 2.26.2
	 */
	private static function render_about_card() {

		$strings = Strings::all();
		$rows    = array();

		foreach ( Registry::all() as $slug => $plugin ) {

			$dir = Registry::dir( $plugin );

			$rows[] = array(
				'name' => $plugin['name'],
				'slug' => $slug,
				'core' => Core::bundled_in( $dir ),
				'ds'   => Core::design_system_in( $dir ),
			);
		}

		$cores = array_unique( array_filter( wp_list_pluck( $rows, 'core' ) ) );
		$dss   = array_unique( array_filter( wp_list_pluck( $rows, 'ds' ) ) );
		$drift = count( $cores ) > 1 || count( $dss ) > 1;

		$core   = Core::version();
		$ds     = Core::design_system();
		$winner = '' === Core::dir() ? '' : basename( dirname( Core::dir(), 2 ) );
		$author = self::author();
		?>
		<section class="lbee-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:cube', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php echo esc_html( $strings['about'] ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<dl class="lbee-description-list lbee-description-list--inline">

					<dt class="lbee-description-list__term"><?php echo esc_html( $strings['core'] ); ?></dt>
					<dd class="lbee-description-list__value">
						<?php echo esc_html( '' !== $core ? $core : '—' ); ?>
						<?php if ( '' !== $winner ) : ?>
							<?php
							// The plugin whose copy is loaded also serves the Design System bundle.
							?>
							<span class="lbee-text-secondary">&middot; <?php echo esc_html( sprintf( $strings['loaded_from'], $winner ) ); ?></span>
						<?php endif; ?>
					</dd>

					<dt class="lbee-description-list__term"><?php echo esc_html( $strings['design_system'] ); ?></dt>
					<dd class="lbee-description-list__value"><?php echo esc_html( '' !== $ds ? $ds : '—' ); ?></dd>

					<?php if ( '' !== $author['name'] ) : ?>
						<dt class="lbee-description-list__term"><?php echo esc_html( $strings['author'] ); ?></dt>
						<dd class="lbee-description-list__value">
							<?php if ( '' !== $author['uri'] ) : ?>
								<a class="lbee-link" href="<?php echo esc_url( $author['uri'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $author['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $author['name'] ); ?>
							<?php endif; ?>
						</dd>
					<?php endif; ?>

				</dl>
			</div>

			<?php if ( $drift ) : ?>

			<div class="lbee-card__body">
				<p class="lbee-text-secondary"><?php echo esc_html( $strings['bundled_intro'] ); ?></p>
			</div>
			<div class="lbee-table-wrapper">
				<table class="lbee-table">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html( $strings['plugin'] ); ?></th>
							<th scope="col"><?php echo esc_html( $strings['core'] ); ?></th>
							<th scope="col"><?php echo esc_html( $strings['design_system'] ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $row['name'] ); ?></th>
								<td>
									<?php if ( '' === $row['core'] ) : ?>
										&mdash;
									<?php else : ?>
										<span class="lbee-badge<?php echo $row['core'] === $core ? ' lbee-badge--strong' : ''; ?>"><?php echo esc_html( $row['core'] ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( '' === $row['ds'] ) : ?>
										&mdash;
									<?php else : ?>
										<span class="lbee-badge<?php echo $row['ds'] === $ds ? ' lbee-badge--strong' : ''; ?>"><?php echo esc_html( $row['ds'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php endif; ?>

		</section>
		<?php
	}

	/**
	 * Returns the author named in the header of the plugin carrying the loaded library.
	 *
	 * @since 2.26.2
	 *
	 * @return array{name:string,uri:string} Author name and URI, empty strings when unreadable.
	 */
	private static function author() {

		$dir = Core::dir();

		if ( '' === $dir ) {
			return array( 'name' => '', 'uri' => '' );
		}

		$plugin_dir = dirname( $dir, 2 );
		$file       = $plugin_dir . '/' . basename( $plugin_dir ) . '.php';

		if ( ! is_readable( $file ) ) {
			return array( 'name' => '', 'uri' => '' );
		}

		$headers = get_file_data( $file, array( 'name' => 'Author', 'uri' => 'Author URI' ) );

		return array(
			'name' => trim( (string) ( $headers['name'] ?? '' ) ),
			'uri'  => trim( (string) ( $headers['uri'] ?? '' ) ),
		);
	}

	/**
	 * Renders the card with versions and limits of the environment.
	 *
	 * @since 2.17.0
	 */
	private static function render_environment_card() {

		global $wpdb, $wp_version;

		$rows = array(
			__( 'WordPress version', 'lazybee-admin' ) => $wp_version,
			__( 'PHP version', 'lazybee-admin' )        => PHP_VERSION,
			__( 'MySQL/MariaDB version', 'lazybee-admin' ) => $wpdb->db_version(),
			__( 'Server software', 'lazybee-admin' )    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			__( 'Memory limit', 'lazybee-admin' )       => ini_get( 'memory_limit' ),
			'WP_MEMORY_LIMIT'                            => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : __( 'not set', 'lazybee-admin' ),
			__( 'Max execution time', 'lazybee-admin' ) => ini_get( 'max_execution_time' ) . 's',
			__( 'Upload max filesize', 'lazybee-admin' ) => ini_get( 'upload_max_filesize' ),
			__( 'Post max size', 'lazybee-admin' )      => ini_get( 'post_max_size' ),
			__( 'Max input vars', 'lazybee-admin' )     => ini_get( 'max_input_vars' ),
			'WP_DEBUG'                                   => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? __( 'on', 'lazybee-admin' ) : __( 'off', 'lazybee-admin' ),
			__( 'Multisite', 'lazybee-admin' )          => is_multisite() ? __( 'yes', 'lazybee-admin' ) : __( 'no', 'lazybee-admin' ),
			__( 'Active theme', 'lazybee-admin' )       => wp_get_theme()->get( 'Name' ),
			__( 'Active plugins', 'lazybee-admin' )     => (string) count( (array) get_option( 'active_plugins', array() ) ),
		);
		?>
		<section class="lbee-card lazybee-admin-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:information-circle', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Environment information', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-table-wrapper">
				<table class="lbee-table">
					<tbody>
						<?php foreach ( $rows as $label => $value ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td><?php echo esc_html( $value ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Renders the card with the total size and the ten largest autoloaded options.
	 *
	 * @since 2.17.0
	 */
	private static function render_autoloaded_options_card() {

		global $wpdb;

		$autoload_values = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
		$placeholders    = implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) );

		$total_bytes = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only diagnostics of the live options table; a cached figure would defeat its purpose.
			$wpdb->prepare(
				"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a fixed list of %s, one per value bound below
				$autoload_values
			)
		);

		$largest = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only diagnostics of the live options table; a cached figure would defeat its purpose.
			$wpdb->prepare(
				"SELECT option_name, LENGTH(option_value) AS size_bytes FROM {$wpdb->options} WHERE autoload IN ($placeholders) ORDER BY size_bytes DESC LIMIT 10", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a fixed list of %s, one per value bound below
				$autoload_values
			)
		);
		?>
		<section class="lbee-card lazybee-admin-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:circle-stack', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Autoloaded options', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<p>
					<?php
					printf(
						/* translators: %s: total size, e.g. "812 KB" */
						esc_html__( 'Total autoloaded options size: %s', 'lazybee-admin' ),
						esc_html( size_format( $total_bytes ) )
					);
					?>
				</p>
			</div>
			<?php if ( ! empty( $largest ) ) : ?>
				<div class="lbee-table-wrapper">
					<table class="lbee-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Option', 'lazybee-admin' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Size', 'lazybee-admin' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'lazybee-admin' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $largest as $row ) :
								list( $status_variant, $status_label ) = self::autoloaded_option_status( (int) $row->size_bytes );
								?>
								<tr>
									<th scope="row"><?php echo esc_html( $row->option_name ); ?></th>
									<td><?php echo esc_html( size_format( (int) $row->size_bytes ) ); ?></td>
									<td><span class="lbee-badge lbee-badge--<?php echo esc_attr( $status_variant ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Renders the card with the scheduled cron events, limited to the next 50.
	 *
	 * @since 2.17.0
	 */
	private static function render_cron_events_card() {

		$cron   = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$events = array();

		foreach ( (array) $cron as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $args_list ) {
				foreach ( (array) $args_list as $event ) {
					$events[] = array(
						'hook'      => $hook,
						'timestamp' => $timestamp,
						'schedule'  => isset( $event['schedule'] ) ? $event['schedule'] : __( 'single event', 'lazybee-admin' ),
					);
				}
			}
		}

		usort( $events, function ( $a, $b ) {
			return $a['timestamp'] <=> $b['timestamp'];
		} );

		$now = time();
		?>
		<section class="lbee-card lazybee-admin-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'clock', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Cron events', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<p>
					<?php
					printf(
						/* translators: %d: number of scheduled cron events */
						esc_html__( '%d scheduled event(s).', 'lazybee-admin' ),
						count( $events )
					);
					?>
				</p>
			</div>
			<?php if ( ! empty( $events ) ) : ?>
				<div class="lbee-table-wrapper">
					<table class="lbee-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Hook', 'lazybee-admin' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Schedule', 'lazybee-admin' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Next run', 'lazybee-admin' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'lazybee-admin' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( array_slice( $events, 0, 50 ) as $event ) :
								$overdue = $event['timestamp'] < $now;
								?>
								<tr>
									<th scope="row"><?php echo esc_html( $event['hook'] ); ?></th>
									<td><?php echo esc_html( $event['schedule'] ); ?></td>
									<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $event['timestamp'] ) ); ?></td>
									<td>
										<?php if ( $overdue ) : ?>
											<span class="lbee-badge lbee-badge--warning"><?php esc_html_e( 'overdue', 'lazybee-admin' ); ?></span>
										<?php else : ?>
											<span class="lbee-badge"><?php esc_html_e( 'scheduled', 'lazybee-admin' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Renders the card about the object cache.
	 *
	 * @since 2.17.0
	 */
	private static function render_object_cache_card() {

		$using_object_cache = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
		$drop_in_exists      = function_exists( 'get_dropins' ) && array_key_exists( 'object-cache.php', get_dropins() );
		?>
		<section class="lbee-card lazybee-admin-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:circle-stack', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Object cache', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-table-wrapper">
				<table class="lbee-table">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Persistent object cache active', 'lazybee-admin' ); ?></th>
							<td><?php echo esc_html( $using_object_cache ? __( 'yes', 'lazybee-admin' ) : __( 'no (default in-memory cache only)', 'lazybee-admin' ) ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'wp-content/object-cache.php drop-in present', 'lazybee-admin' ); ?></th>
							<td><?php echo esc_html( $drop_in_exists ? __( 'yes', 'lazybee-admin' ) : __( 'no', 'lazybee-admin' ) ); ?></td>
						</tr>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Renders the card with the number of expired transients.
	 *
	 * @since 2.17.0
	 */
	private static function render_expired_transients_card() {

		global $wpdb;

		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only diagnostics of the live options table; a cached figure would defeat its purpose.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);
		?>
		<section class="lbee-card lazybee-admin-card">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:clock', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Expired transients', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<p>
					<?php
					printf(
						/* translators: %d: number of expired transients */
						esc_html__( '%d expired transient(s) found (not deleted - this is a read-only count).', 'lazybee-admin' ),
						absint( $count )
					);
					?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Returns the badge for the size of an autoloaded option.
	 *
	 * @since 2.17.0
	 *
	 * @param int $size_bytes Size of the option value in bytes.
	 * @return string[] Badge variant and translated label.
	 */
	private static function autoloaded_option_status( $size_bytes ) {

		if ( $size_bytes >= 100 * KB_IN_BYTES ) {
			return array( 'danger', __( 'Very large', 'lazybee-admin' ) );
		}
		if ( $size_bytes >= 20 * KB_IN_BYTES ) {
			return array( 'warning', __( 'Large', 'lazybee-admin' ) );
		}
		return array( 'success', __( 'OK', 'lazybee-admin' ) );
	}
}
