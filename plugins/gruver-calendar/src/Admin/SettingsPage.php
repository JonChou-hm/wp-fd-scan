<?php
/**
 * Settings → GruVer Calendar.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Admin;

use GruVer\Calendar\Cron;
use GruVer\Calendar\Feeds\Cache;
use GruVer\Calendar\Feeds\Feed;
use GruVer\Calendar\Feeds\Fetcher;
use GruVer\Calendar\Feeds\Settings;

/**
 * Calendars, display options, status of the last refresh and the "Refresh now" button. Works without JavaScript.
 */
final class SettingsPage {

	public const SLUG           = 'gruver-calendar';
	public const REFRESH_ACTION = 'gruver_calendar_refresh_now';

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( self::class, 'refresh_now' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'add_option_' . Settings::FEEDS_OPTION, array( self::class, 'feeds_added' ), 10, 2 );
		add_action( 'update_option_' . Settings::FEEDS_OPTION, array( self::class, 'feeds_updated' ), 10, 2 );
		add_action( 'add_option_' . Settings::OPTIONS_OPTION, array( self::class, 'options_added' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTIONS_OPTION, array( self::class, 'options_updated' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( GRUVER_CALENDAR_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Menu entry under Settings.
	 */
	public static function menu(): void {
		add_options_page(
			__( 'GruVer Calendar', 'gruver-calendar' ),
			__( 'GruVer Calendar', 'gruver-calendar' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Styles of the settings page, only there.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( string $hook_suffix ): void {
		if ( 'settings_page_' . self::SLUG === $hook_suffix ) {
			wp_enqueue_style( 'gruver-calendar-admin', plugins_url( 'assets/admin.css', GRUVER_CALENDAR_FILE ), array(), GRUVER_CALENDAR_VERSION );
		}
	}

	/**
	 * Register both options with their sanitize callbacks.
	 */
	public static function settings(): void {
		register_setting(
			Settings::GROUP,
			Settings::FEEDS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_feeds' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			Settings::GROUP,
			Settings::OPTIONS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_options' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * "Settings" link in the plugin list.
	 *
	 * @param array<string> $links Existing links.
	 * @return array<string>
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'gruver-calendar' ) ) );

		return $links;
	}

	/**
	 * URL of the settings page.
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * First save of the calendars.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function feeds_added( string $option, mixed $value ): void {
		self::feeds_updated( array(), $value );
	}

	/**
	 * Fetch new or changed calendars right away, drop the copies of removed ones.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public static function feeds_updated( mixed $old_value, mixed $value ): void {
		$old = array();
		foreach ( Settings::sanitize_feeds( $old_value ) as $row ) {
			$old[ $row['key'] ] = $row['url'];
		}
		foreach ( Settings::sanitize_feeds( $value ) as $row ) {
			if ( ( $old[ $row['key'] ] ?? null ) !== $row['url'] ) {
				Cache::delete( $row['key'] );
				Fetcher::refresh( new Feed( $row['key'], $row['label'], $row['url'], $row['birthdays'] ) );
			}
			unset( $old[ $row['key'] ] );
		}
		foreach ( array_keys( $old ) as $removed ) {
			Cache::delete( (string) $removed );
		}
	}

	/**
	 * First save of the options.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function options_added( string $option, mixed $value ): void {
		self::options_updated( array(), $value );
	}

	/**
	 * Apply a changed refresh interval.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public static function options_updated( mixed $old_value, mixed $value ): void {
		Cron::schedule( Settings::sanitize_options( $value )['interval'] );
	}

	/**
	 * Handler of the "Refresh now" button.
	 */
	public static function refresh_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'gruver-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::REFRESH_ACTION );
		$failed = 0;
		foreach ( Settings::feeds() as $feed ) {
			$failed += Fetcher::refresh( $feed ) ? 0 : 1;
		}
		wp_safe_redirect( add_query_arg( 'gruver-refreshed', 0 === $failed ? 'ok' : 'failed', self::url() ) );
		exit;
	}

	/**
	 * The settings page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$feeds   = Settings::feeds();
		$options = Settings::options();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects which notice to show after the redirect.
		$refreshed = isset( $_GET['gruver-refreshed'] ) ? sanitize_key( wp_unslash( $_GET['gruver-refreshed'] ) ) : '';
		?>
		<div class="wrap gruver-calendar-admin">
			<h1><?php esc_html_e( 'GruVer Calendar', 'gruver-calendar' ); ?></h1>
			<?php
			if ( 'ok' === $refreshed ) {
				wp_admin_notice(
					esc_html__( 'All calendars have been refreshed.', 'gruver-calendar' ),
					array(
						'type'        => 'success',
						'dismissible' => true,
					)
				);
			} elseif ( 'failed' === $refreshed ) {
				wp_admin_notice(
					esc_html__( 'At least one calendar could not be refreshed. See the status below.', 'gruver-calendar' ),
					array(
						'type'        => 'error',
						'dismissible' => true,
					)
				);
			}

			if ( array() === $feeds ) {
				echo '<div class="card gruver-calendar-admin__intro">';
				self::instructions();
				echo '</div>';
			} else {
				echo '<details class="gruver-calendar-admin__help"><summary>' . esc_html__( 'How to get your calendar link', 'gruver-calendar' ) . '</summary>';
				self::instructions();
				echo '</details>';
			}
			?>

			<form method="post" action="options.php">
				<?php settings_fields( Settings::GROUP ); ?>

				<h2><?php esc_html_e( 'Calendars', 'gruver-calendar' ); ?></h2>
				<p><?php esc_html_e( 'Treat the calendar link like a password: whoever knows it can read the calendar. The plugin never shows it on your website.', 'gruver-calendar' ); ?></p>
				<div class="gruver-calendar-admin__feeds">
					<?php
					$index = 0;
					foreach ( $feeds as $feed ) {
						self::feed_row( $index++, $feed );
					}
					self::feed_row( $index, null );
					?>
				</div>

				<h2><?php esc_html_e( 'Display and refresh', 'gruver-calendar' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="gruver-calendar-view"><?php esc_html_e( 'Default view', 'gruver-calendar' ); ?></label></th>
						<td>
							<select id="gruver-calendar-view" name="<?php echo esc_attr( Settings::OPTIONS_OPTION ); ?>[view]">
								<option value="list" <?php selected( $options['view'], 'list' ); ?>><?php esc_html_e( 'Event list', 'gruver-calendar' ); ?></option>
								<option value="month" <?php selected( $options['view'], 'month' ); ?>><?php esc_html_e( 'Month view', 'gruver-calendar' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Used when a block, widget or shortcode does not choose a view.', 'gruver-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gruver-calendar-interval"><?php esc_html_e( 'Refresh', 'gruver-calendar' ); ?></label></th>
						<td>
							<select id="gruver-calendar-interval" name="<?php echo esc_attr( Settings::OPTIONS_OPTION ); ?>[interval]">
								<option value="hourly" <?php selected( $options['interval'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'gruver-calendar' ); ?></option>
								<option value="twicedaily" <?php selected( $options['interval'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice a day', 'gruver-calendar' ); ?></option>
								<option value="daily" <?php selected( $options['interval'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'gruver-calendar' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'WordPress only runs scheduled tasks when someone visits your website. On sites with few visitors, ask your host to call wp-cron.php regularly.', 'gruver-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Credit', 'gruver-calendar' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTIONS_OPTION ); ?>[credit]" value="1" <?php checked( $options['credit'] ); ?>>
								<?php esc_html_e( 'Show a small “Calendar provided by GruVer” link below the calendar', 'gruver-calendar' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php if ( array() !== $feeds ) : ?>
				<h2><?php esc_html_e( 'Status', 'gruver-calendar' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'gruver-calendar' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last update', 'gruver-calendar' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Events', 'gruver-calendar' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last attempt', 'gruver-calendar' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $feeds as $feed ) : ?>
							<?php $state = Cache::get( $feed->key ); ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $feed->label ); ?></strong>
									<?php if ( '' !== $state['name'] ) : ?>
										<br><span class="description"><?php echo esc_html( $state['name'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( null === $state['fetched_at'] ? __( 'never', 'gruver-calendar' ) : self::time( $state['fetched_at'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( count( $state['events'] ) ) ); ?></td>
								<td>
									<?php if ( null === $state['error'] ) : ?>
										<?php echo esc_html( null === $state['checked_at'] ? '–' : self::time( $state['checked_at'] ) . ' · ' . __( 'OK', 'gruver-calendar' ) ); ?>
									<?php else : ?>
										<?php echo esc_html( null === $state['checked_at'] ? '' : self::time( $state['checked_at'] ) ); ?>
										<br><span class="gruver-calendar-admin__error"><?php echo esc_html( $state['error'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::REFRESH_ACTION ); ?>">
					<?php wp_nonce_field( self::REFRESH_ACTION ); ?>
					<?php submit_button( __( 'Refresh now', 'gruver-calendar' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One calendar as a card; without feed the empty card for a new calendar.
	 *
	 * @param int   $index Row index.
	 * @param ?Feed $feed  Calendar or null.
	 */
	private static function feed_row( int $index, ?Feed $feed ): void {
		$name = Settings::FEEDS_OPTION . '[' . $index . ']';
		$id   = 'gruver-calendar-feed-' . $index;
		?>
		<fieldset class="gruver-calendar-admin__feed<?php echo null === $feed ? ' is-new' : ''; ?>">
			<legend><?php echo esc_html( null === $feed ? __( 'Add a calendar', 'gruver-calendar' ) : $feed->label ); ?></legend>
			<?php if ( null !== $feed ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[key]" value="<?php echo esc_attr( $feed->key ); ?>">
			<?php endif; ?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-label"><?php esc_html_e( 'Name', 'gruver-calendar' ); ?></label>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>-label" name="<?php echo esc_attr( $name ); ?>[label]"
					value="<?php echo esc_attr( $feed?->label ?? '' ); ?>"
					placeholder="<?php echo esc_attr( null === $feed ? __( 'e.g. Cub Scouts', 'gruver-calendar' ) : '' ); ?>">
			</p>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-url"><?php esc_html_e( 'Calendar link from GruVer', 'gruver-calendar' ); ?></label>
				<input type="url" class="large-text code" id="<?php echo esc_attr( $id ); ?>-url" name="<?php echo esc_attr( $name ); ?>[url]"
					value="<?php echo esc_attr( $feed?->url ?? '' ); ?>" placeholder="https://app.gruver.de/public/calendar/feed/….ics" autocomplete="off" spellcheck="false">
			</p>
			<p class="gruver-calendar-admin__options">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[birthdays]" value="1" <?php checked( $feed?->birthdays ?? true ); ?>>
					<?php esc_html_e( 'Show birthdays', 'gruver-calendar' ); ?>
				</label>
				<?php if ( null !== $feed ) : ?>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[remove]" value="1">
						<?php esc_html_e( 'Remove this calendar', 'gruver-calendar' ); ?>
					</label>
				<?php endif; ?>
			</p>
			<?php if ( null !== $feed ) : ?>
				<p class="description">
					<?php esc_html_e( 'Shortcode:', 'gruver-calendar' ); ?>
					<code>[gruver_calendar feed="<?php echo esc_html( $feed->key ); ?>"]</code>
				</p>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * How to get a calendar link – the same steps as in the readme and in GruVer.
	 */
	private static function instructions(): void {
		?>
		<h2><?php esc_html_e( 'How to get your calendar link', 'gruver-calendar' ); ?></h2>
		<ol>
			<li>
				<?php
				printf(
					/* translators: %s: link to the GruVer registration */
					esc_html__( 'Register your organisation with GruVer (%s) or log in if you already use GruVer.', 'gruver-calendar' ),
					'<a href="https://app.gruver.de/organisation/register" target="_blank" rel="noopener">app.gruver.de</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'In GruVer, open Organisation → Settings → Organisation calendars and create a calendar. Choose which events it shows: all of them or only events with certain tags.', 'gruver-calendar' ); ?></li>
			<li><?php esc_html_e( 'Copy the calendar link and paste it below, together with a name.', 'gruver-calendar' ); ?></li>
			<li><?php esc_html_e( 'Add the “GruVer Calendar” block, widget or shortcode where the calendar should appear.', 'gruver-calendar' ); ?></li>
		</ol>
		<?php
	}

	/**
	 * Date and time in the formats of the site.
	 *
	 * @param int $timestamp Unix time.
	 */
	private static function time( int $timestamp ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
