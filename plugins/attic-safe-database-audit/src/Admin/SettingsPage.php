<?php
namespace Attic\Admin;

use Attic\Support\Caps;
use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Built entirely on the core Settings API: register_setting carries the
 * sanitize callback, options.php handles submission, settings_errors()
 * handles notices. Nothing hand-rolled.
 */
final class SettingsPage {

	public const OPTION_GROUP = 'attic-safe-database-audit';

	public static function init(): void {
		register_setting(
			self::OPTION_GROUP,
			Settings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ self::class, 'sanitize' ],
				'default'           => [],
			]
		);

		add_settings_section(
			'attic_section_main',
			__( 'Scanning thresholds', 'attic-safe-database-audit' ),
			static function (): void {
				echo '<p class="description">' . esc_html__( 'A read-only audit. Nothing here changes your database until you take an explicit, confirmed action.', 'attic-safe-database-audit' ) . '</p>';
			},
			self::OPTION_GROUP
		);

		add_settings_field(
			'autoload_size_floor',
			__( 'Autoload size floor', 'attic-safe-database-audit' ),
			[ self::class, 'field_autoload_size_floor' ],
			self::OPTION_GROUP,
			'attic_section_main'
		);

		add_settings_field(
			'purge_after_days',
			__( 'Quarantine purge window', 'attic-safe-database-audit' ),
			[ self::class, 'field_purge_after_days' ],
			self::OPTION_GROUP,
			'attic_section_main'
		);

		add_settings_field(
			'usage_min_days',
			__( 'Usage window', 'attic-safe-database-audit' ),
			[ self::class, 'field_usage_min_days' ],
			self::OPTION_GROUP,
			'attic_section_main'
		);

		add_settings_field(
			'custom_protected_options',
			__( 'Protected options', 'attic-safe-database-audit' ),
			[ self::class, 'field_custom_protected_options' ],
			self::OPTION_GROUP,
			'attic_section_main'
		);

		add_settings_field(
			'keep_data_on_uninstall',
			__( 'Uninstall', 'attic-safe-database-audit' ),
			[ self::class, 'field_keep_data_on_uninstall' ],
			self::OPTION_GROUP,
			'attic_section_main'
		);

		add_settings_section(
			'attic_section_schedule',
			__( 'Scheduled scans', 'attic-safe-database-audit' ),
			static function (): void {
				echo '<p class="description">' . esc_html__( 'Run scans automatically on a schedule and receive an email digest when complete. Requires WP-Cron or a system cron job.', 'attic-safe-database-audit' ) . '</p>';
			},
			self::OPTION_GROUP
		);

		add_settings_field(
			'schedule_frequency',
			__( 'Scan frequency', 'attic-safe-database-audit' ),
			[ self::class, 'field_schedule_frequency' ],
			self::OPTION_GROUP,
			'attic_section_schedule'
		);

		add_settings_field(
			'schedule_email',
			__( 'Email recipient', 'attic-safe-database-audit' ),
			[ self::class, 'field_schedule_email' ],
			self::OPTION_GROUP,
			'attic_section_schedule'
		);

	}

	/**
	 * Single sanitize callback — the only place values are trusted.
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : [];

		$floor_kb = absint( $input['autoload_size_floor_kb'] ?? 10 );
		$floor_kb = min( 1024, max( 1, $floor_kb ) );

		$purge = absint( $input['purge_after_days'] ?? 30 );
		$purge = min( 365, max( 1, $purge ) );

		$usage_days = absint( $input['usage_min_days'] ?? 7 );
		$usage_days = min( 90, max( 1, $usage_days ) );

		$protect_raw = (string) ( $input['custom_protected_options'] ?? '' );
		$protect     = array_filter(
			array_map( 'sanitize_text_field', array_map( 'trim', explode( "\n", $protect_raw ) ) )
		);

		$frequency = sanitize_text_field( $input['schedule_frequency'] ?? 'none' );
		$frequency = in_array( $frequency, [ 'daily', 'weekly', 'monthly', 'none' ], true ) ? $frequency : 'none';

		$email = sanitize_text_field( $input['schedule_email'] ?? '' );
		$email = is_email( $email ) ? $email : '';

		return [
			'autoload_size_floor'      => $floor_kb * 1024,
			'purge_after_days'         => $purge,
			'usage_min_days'           => $usage_days,
			'keep_data_on_uninstall'   => ! empty( $input['keep_data_on_uninstall'] ),
			'custom_protected_options' => implode( "\n", array_values( $protect ) ),
			'schedule_frequency'       => $frequency,
			'schedule_email'           => $email,
		];
	}

	public static function url(): string {
		return admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=settings' );
	}

	public static function field_autoload_size_floor(): void {
		printf(
			'<input type="number" name="%s[autoload_size_floor_kb]" value="%d" min="1" max="1024" class="small-text" /> %s',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) (int) ( Settings::load()->autoload_size_floor() / 1024 ) ),
			esc_html__( 'KB — options loading on every request above this size get flagged.', 'attic-safe-database-audit' )
		);
	}

	public static function field_purge_after_days(): void {
		printf(
			'<input type="number" name="%s[purge_after_days]" value="%d" min="1" max="365" class="small-text" /> %s',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) Settings::load()->purge_after_days() ),
			esc_html__( 'days before un-restored batches are purged. Table purges drop data permanently.', 'attic-safe-database-audit' )
		);
	}

	public static function field_usage_min_days(): void {
		printf(
			'<input type="number" name="%s[usage_min_days]" value="%d" min="1" max="90" class="small-text" /> %s',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) Settings::load()->usage_min_days() ),
			esc_html__( 'days an autoloaded option must go unread before promotion to high confidence.', 'attic-safe-database-audit' )
		);
	}

	public static function field_custom_protected_options(): void {
		printf(
			'<textarea name="%s[custom_protected_options]" rows="6" cols="50" class="large-text code" placeholder="my_plugin_custom_flag">%s</textarea>
			<p class="description">%s</p>',
			esc_attr( Settings::OPTION ),
			esc_textarea( implode( "\n", Settings::load()->custom_protected_options() ) ),
			esc_html__( 'One option name per line. Never flagged, in addition to the hard-coded core list and the attic_protected_options filter.', 'attic-safe-database-audit' )
		);
	}

	public static function field_keep_data_on_uninstall(): void {
		printf(
			'<label><input type="checkbox" name="%s[keep_data_on_uninstall]" %s /> %s</label>',
			esc_attr( Settings::OPTION ),
			checked( Settings::load()->keep_data_on_uninstall(), true, false ),
			esc_html__( 'Keep scan history and quarantine data when the plugin is deleted', 'attic-safe-database-audit' )
		);
	}

	public static function field_schedule_frequency(): void {
		$current = \Attic\Schedule\EmailDigest::frequency();
		printf(
			'<select name="%s[schedule_frequency]">
				<option value="none" %s>%s</option>
				<option value="daily" %s>%s</option>
				<option value="weekly" %s>%s</option>
				<option value="monthly" %s>%s</option>
			</select>
			<p class="description">%s</p>',
			esc_attr( Settings::OPTION ),
			selected( $current, 'none', false ),
			esc_html__( 'Disabled', 'attic-safe-database-audit' ),
			selected( $current, 'daily', false ),
			esc_html__( 'Daily', 'attic-safe-database-audit' ),
			selected( $current, 'weekly', false ),
			esc_html__( 'Weekly', 'attic-safe-database-audit' ),
			selected( $current, 'monthly', false ),
			esc_html__( 'Monthly', 'attic-safe-database-audit' ),
			esc_html__( 'Uses WP-Cron. For low-traffic sites, consider a system cron instead (run wp attic scan --schedule=daily for instructions).', 'attic-safe-database-audit' )
		);
	}

	public static function field_schedule_email(): void {
		$current = \Attic\Schedule\EmailDigest::recipient() ?? get_option( 'admin_email' );
		printf(
			'<input type="email" name="%s[schedule_email]" value="%s" class="regular-text" /> %s',
			esc_attr( Settings::OPTION ),
			esc_attr( $current ),
			esc_html__( 'Receive an email digest after each scheduled scan completes.', 'attic-safe-database-audit' )
		);
		echo '<br /><button type="button" id="attic-send-test-mail" class="button button-secondary" style="margin-top:6px;">';
		esc_html_e( 'Send Test Mail', 'attic-safe-database-audit' );
		echo '</button><p id="attic-test-mail-status" role="status" aria-live="polite"></p>';
	}

	public static function render(): void {
		if ( ! Caps::current_user_can() ) {
			wp_die( esc_html__( 'Permission denied.', 'attic-safe-database-audit' ) );
		}
		?>
		<div class="wrap attic-wrap">
			<h1><?php esc_html_e( 'Attic — Settings', 'attic-safe-database-audit' ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Menu::PAGE_SLUG ) ); ?>">
					<?php esc_html_e( '← Back to scan', 'attic-safe-database-audit' ); ?>
				</a>
				&nbsp;|&nbsp;
				<a href="<?php echo esc_url( QuarantinePage::url() ); ?>">
					<?php esc_html_e( 'Quarantine', 'attic-safe-database-audit' ); ?>
				</a>
			</p>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::OPTION_GROUP );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
