<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Admin;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Abilities\Registrar;
use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Alerts\Alerts;
use Tablewright\DatabaseManager\Actions\ActionSchedulerCleanup;
use Tablewright\DatabaseManager\Actions\AutoCleanup;
use Tablewright\DatabaseManager\Actions\AutoloadToggle;
use Tablewright\DatabaseManager\Actions\OptionCleaner;
use Tablewright\DatabaseManager\Actions\OrphanMeta;
use Tablewright\DatabaseManager\Actions\RevisionTrimmer;
use Tablewright\DatabaseManager\Actions\SizeRefresh;
use Tablewright\DatabaseManager\Actions\TableMaintenance;
use Tablewright\DatabaseManager\Actions\TableQuarantine;
use Tablewright\DatabaseManager\Actions\TransientCleaner;
use Tablewright\DatabaseManager\Dataset;
use Tablewright\DatabaseManager\Findings\Findings;
use Tablewright\DatabaseManager\Modules\Registry;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Settings;
use Tablewright\DatabaseManager\Trash\Backup;
use Tablewright\DatabaseManager\Trash\Trash;
use Tablewright\DatabaseManager\Comments\AutoComments;
use Tablewright\DatabaseManager\Embeds\AutoEmbeds;
use Tablewright\DatabaseManager\Woo\AutoOrders;

final class AdminPage {
	public const SLUG = 'tablewright-database-manager';

	public static function register(): void {
		Shell::register();
		add_action( 'admin_menu', array( Shell::class, 'menu' ) );
		add_action( 'admin_post_tablewright_dm_scan', array( self::class, 'handleScan' ) );
		add_action( 'wp_ajax_tablewright_dm_scan_step', array( self::class, 'ajaxScan' ) );
		add_action( 'admin_post_tablewright_dm_action', array( self::class, 'handleAction' ) );
		add_action( 'admin_post_tablewright_dm_undo', array( self::class, 'handleUndo' ) );
		add_action( 'admin_post_tablewright_dm_settings', array( self::class, 'handleSettings' ) );
		add_action( 'admin_post_tablewright_dm_backup', array( self::class, 'handleBackup' ) );
		add_action( 'admin_post_tablewright_dm_alert_snooze', array( self::class, 'handleSnooze' ) );
	}

	/** The Overview page's address. */
	public static function url(): string {
		return Shell::url();
	}

	/** For modules: the same capability and nonce check every handler here uses. */
	public static function authorize( string $nonceAction ): void {
		self::guard( $nonceAction );
	}

	/** For modules: go back to the page with one of the fixed messages. */
	public static function redirect( string $code, string $group = '' ): void {
		self::back( $code, $group );
	}

	private static function guard( string $nonceAction ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tablewright-database-manager' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonceAction );
	}

	private static function back( string $code, string $group = '' ): void {
		Findings::refresh(); // Something changed: count again, so the menu badge is right on the next page.
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page'              => self::fromPage(),
						'tablewright_msg'   => $code,
						'tablewright_group' => $group,
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** The page the form was sent from, so an action comes back to it. Overview when that's unclear. */
	private static function fromPage(): string {
		parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $q );
		$slug = isset( $q['page'] ) && is_string( $q['page'] ) ? sanitize_key( $q['page'] ) : '';
		return in_array( $slug, Shell::PAGES, true ) ? $slug : self::SLUG;
	}

	public static function handleScan(): void {
		self::guard( 'tablewright_dm_scan' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( isset( $_POST['fresh'] ) ) {
			ScanRun::start();
		}
		$state = ScanRun::step( 20.0 );
		self::back( 'done' === $state['phase'] ? 'scan_done' : 'scan_partial' );
	}

	/** One short scan step for the progress screen. The same nonce and capability as the button, which still works without JavaScript. */
	public static function ajaxScan(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'tablewright_dm_scan' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just above.
		if ( ! empty( $_POST['fresh'] ) ) {
			ScanRun::start();
		}
		// Long enough to read WordPress core in one go; a shorter step could never finish that source.
		$state = ScanRun::step( 8.0, true );
		$done  = 'done' === $state['phase'];
		if ( $done ) {
			Findings::refresh();
		}
		wp_send_json_success(
			ScanRun::progress( $state ) + array(
				'done' => $done,
				'next' => $done ? add_query_arg( 'tablewright_msg', 'scan_done', Shell::url() ) : '',
			)
		);
	}

	/** @param array<string,mixed> $r */
	private static function code( array $r ): string {
		if ( ! empty( $r['ok'] ) ) {
			if ( ! empty( $r['kept'] ) ) {
				return 'restore_partial';
			}
			return empty( $r['check'] ) ? 'action_ok' : 'check_done';
		}
		return match ( $r['reason'] ?? 'changed' ) {
			'not_allowed'   => 'not_allowed',
			'not_eligible'  => 'not_eligible',
			'db_failed'     => 'db_failed',
			'confirm'       => 'confirm',
			'foreign_keys'  => 'foreign_keys',
			'rename_failed' => 'rename_failed',
			'trash_failed'  => 'trash_failed',
			'unchecked'     => 'unchecked',
			'name_taken'    => 'name_taken',
			'write_failed'  => 'write_failed',
			'table_gone', 'bad_record', 'missing', 'unknown_kind' => 'restore_failed',
			default         => 'changed',
		};
	}

	public static function handleAction(): void {
		self::guard( 'tablewright_dm_action' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$keep     = isset( $_POST['keep'] ) ? absint( wp_unslash( $_POST['keep'] ) ) : Settings::revisionsKeep();
		$prefix   = isset( $_POST['prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['prefix'] ) ) : '';
		$typed    = isset( $_POST['typed'] ) ? sanitize_text_field( wp_unslash( $_POST['typed'] ) ) : '';
		$table    = isset( $_POST['table'] ) ? sanitize_text_field( wp_unslash( $_POST['table'] ) ) : '';
		$type     = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$cutoff   = isset( $_POST['cutoff'] ) ? sanitize_text_field( wp_unslash( $_POST['cutoff'] ) ) : '';
		$group    = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$result = match ( $do ) {
			'transients' => TransientCleaner::apply( $expected ),
			'revisions'  => RevisionTrimmer::apply( $keep, $expected ),
			'autoload'   => AutoloadToggle::apply( $prefix, $expected ),
			'options'    => OptionCleaner::apply( $prefix, $expected, $typed ),
			'table'      => TableQuarantine::apply( $table, $typed ),
			'meta'       => OrphanMeta::apply( $type, $expected ),
			'as'         => 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cutoff ) ? ActionSchedulerCleanup::apply( $cutoff, $expected ) : array( 'ok' => false ),
			'restore'    => Trash::restoreGroup( $group ),
			'purge'      => array( 'ok' => Trash::purgeGroup( $group ) > 0 ),
			'sizes'      => array( 'ok' => SizeRefresh::run() > 0 ),
			'auto_off'   => self::autoOff(),
			'check'      => array(
				'ok'    => TableMaintenance::check()['checked'] > 0,
				'check' => true,
			),
			'optimize', 'convert', 'repair' => TableMaintenance::apply( $do, $table, $typed ),
			default      => array(
				'ok'     => false,
				'reason' => 'not_allowed',
			),
		};
		// The lists change after these actions, so refresh them instead of showing stale rows.
		if ( ! empty( $result['ok'] ) && in_array( $do, array( 'autoload', 'options', 'table', 'meta', 'as', 'restore', 'purge' ), true ) ) {
			ScanRun::start();
			ScanRun::step( 20.0 );
		}
		self::back( self::code( $result ), ! empty( $result['ok'] ) ? (string) ( $result['group_key'] ?? '' ) : '' );
	}

	public static function handleSettings(): void {
		self::guard( 'tablewright_dm_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$days = isset( $_POST['trash_days'] ) ? absint( wp_unslash( $_POST['trash_days'] ) ) : Settings::trashDays();
		$keep = isset( $_POST['revisions_keep'] ) ? absint( wp_unslash( $_POST['revisions_keep'] ) ) : Settings::revisionsKeep();
		// An unchecked box is not sent. Where abilities do not exist the box is disabled, so leave the switch alone.
		$abilities = Registrar::available() ? isset( $_POST['abilities'] ) : null;
		$autoDays  = isset( $_POST['scheduler_days'] ) ? absint( wp_unslash( $_POST['scheduler_days'] ) ) : (int) Settings::autoCleanup()['scheduler_days'];
		$autoOn    = array( isset( $_POST['auto_transients'] ), isset( $_POST['auto_scheduler'] ) );
		$alerts    = Settings::alerts();
		$alertKb   = isset( $_POST['alert_autoload_kb'] ) ? absint( wp_unslash( $_POST['alert_autoload_kb'] ) ) : (int) $alerts['autoload_kb'];
		$alertPct  = isset( $_POST['alert_growth_pct'] ) ? absint( wp_unslash( $_POST['alert_growth_pct'] ) ) : (int) $alerts['growth_pct'];
		$alertOn   = array( isset( $_POST['alert_autoload'] ), isset( $_POST['alert_growth'] ), isset( $_POST['alert_email'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		Settings::save( $days, $keep, $abilities );
		Settings::saveAutoCleanup( $autoOn[0], $autoOn[1], $autoDays );
		Settings::saveAlerts( $alertOn[0], $alertOn[1], $alertOn[2], $alertKb, $alertPct );
		Alerts::evaluate( false ); // Show a fresh alert right away. Email waits for the daily run.
		self::back( 'settings_saved' );
	}

	/** Two numbers and one switch, nothing else. Changing the trash days only affects items trashed from now on. */
	private static function settings(): void {
		echo '<h2>' . esc_html__( 'Settings', 'tablewright-database-manager' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_settings' );
		echo '<input type="hidden" name="action" value="tablewright_dm_settings"><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="tablewright-trash-days">' . esc_html__( 'Keep the trash for', 'tablewright-database-manager' ) . '</label></th><td><input type="number" id="tablewright-trash-days" name="trash_days" min="' . (int) Settings::MIN_DAYS . '" max="' . (int) Settings::MAX_DAYS . '" value="' . (int) Settings::trashDays() . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' );
		echo '<p class="description">' . esc_html( sprintf( /* translators: 1: minimum days 2: maximum days */ __( 'Between %1$d and %2$d. Applies to items you trash from now on.', 'tablewright-database-manager' ), Settings::MIN_DAYS, Settings::MAX_DAYS ) ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="tablewright-revisions">' . esc_html__( 'Revisions to keep per post', 'tablewright-database-manager' ) . '</label></th><td><input type="number" id="tablewright-revisions" name="revisions_keep" min="' . (int) Settings::MIN_REVISIONS . '" max="' . (int) Settings::MAX_REVISIONS . '" value="' . (int) Settings::revisionsKeep() . '" class="small-text">';
		echo '<p class="description">' . esc_html__( 'Used when you trim old revisions. Trimming never runs by itself.', 'tablewright-database-manager' ) . '</p></td></tr>';
		$auto = Settings::autoCleanup();
		echo '<tr><th scope="row">' . esc_html__( 'Automatic cleanup', 'tablewright-database-manager' ) . '</th><td>';
		echo '<label><input type="checkbox" name="auto_transients" value="1"' . checked( $auto['transients'], true, false ) . '> ' . esc_html__( 'Delete expired transients each day', 'tablewright-database-manager' ) . '</label><br>';
		echo '<label><input type="checkbox" name="auto_scheduler" value="1"' . checked( $auto['scheduler'], true, false ) . '> ' . esc_html__( 'Delete finished Action Scheduler history older than', 'tablewright-database-manager' ) . '</label> <label class="screen-reader-text" for="tablewright-as-days">' . esc_html__( 'Days', 'tablewright-database-manager' ) . '</label><input type="number" id="tablewright-as-days" name="scheduler_days" min="30" max="365" value="' . (int) $auto['scheduler_days'] . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' );
		echo '<p class="description">' . esc_html__( 'Off by default. Only these two, plus the switches in the WooCommerce, comments and oEmbed sections. Each run removes at most 2,000 rows of each kind, and stops and tells you if the numbers look unusual. Options, tables, post meta and revisions are never touched automatically.', 'tablewright-database-manager' ) . '</p>';
		self::autoStatus();
		echo '</td></tr>';
		$al = Settings::alerts();
		echo '<tr><th scope="row">' . esc_html__( 'Alerts', 'tablewright-database-manager' ) . '</th><td>';
		echo '<label><input type="checkbox" name="alert_autoload" value="1"' . checked( $al['autoload'], true, false ) . '> ' . esc_html__( 'Warn me when autoloaded options pass', 'tablewright-database-manager' ) . '</label> <label class="screen-reader-text" for="tablewright-alert-kb">' . esc_html__( 'Kilobytes', 'tablewright-database-manager' ) . '</label><input type="number" id="tablewright-alert-kb" name="alert_autoload_kb" min="200" max="10000" value="' . (int) $al['autoload_kb'] . '" class="small-text"> KB<br>';
		echo '<label><input type="checkbox" name="alert_growth" value="1"' . checked( $al['growth'], true, false ) . '> ' . esc_html__( 'Warn me when the database grows more than', 'tablewright-database-manager' ) . '</label> <label class="screen-reader-text" for="tablewright-alert-pct">' . esc_html__( 'Percent', 'tablewright-database-manager' ) . '</label><input type="number" id="tablewright-alert-pct" name="alert_growth_pct" min="5" max="200" value="' . (int) $al['growth_pct'] . '" class="small-text"> ' . esc_html__( '% in 7 days', 'tablewright-database-manager' ) . '<br>';
		echo '<label><input type="checkbox" name="alert_email" value="1"' . checked( $al['email'], true, false ) . '> ' . esc_html__( 'Also email the site admin (at most once a week for each alert)', 'tablewright-database-manager' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Off by default. Checked once a day. A warning shows on the Dashboard and here, and has a button to hide it for 7 days. It speaks again only if the number grows another 20%, or after 30 days. Notices and emails show totals and group names, never stored values.', 'tablewright-database-manager' ) . '</p></td></tr>';
		$can = Registrar::available();
		echo '<tr><th scope="row">' . esc_html__( 'AI assistants', 'tablewright-database-manager' ) . '</th><td><label><input type="checkbox" name="abilities" value="1"' . checked( Settings::abilitiesOn(), true, false ) . disabled( $can, false, false ) . '> ' . esc_html__( 'Let AI assistants read scan results', 'tablewright-database-manager' ) . '</label>';
		echo '<p class="description">' . esc_html( $can ? __( 'Read only, for administrators. They get names, sizes and owners, never stored values, and can not change anything.', 'tablewright-database-manager' ) : __( 'Needs WordPress 6.9 or newer.', 'tablewright-database-manager' ) ) . '</p></td></tr>';
		echo '</tbody></table><p><button type="submit" class="button">' . esc_html__( 'Save settings', 'tablewright-database-manager' ) . '</button></p></form>';
	}

	/** The off switch for automatic cleanup and the log of what the plugin changed. */
	private static function actionLog(): void {
		$auto = Settings::autoCleanup();
		if ( $auto['transients'] || $auto['scheduler'] || AutoOrders::on() || AutoComments::runner()->on() || AutoEmbeds::runner()->on() ) {
			echo '<p>';
			self::form( array( 'do' => 'auto_off' ), __( 'Turn all automatic cleanup off', 'tablewright-database-manager' ) );
			echo '</p>';
		}
		$log = ActionLog::all();
		if ( $log ) {
			echo '<h2>' . esc_html__( 'Action log', 'tablewright-database-manager' ) . '</h2><table class="widefat striped"><tbody>';
			foreach ( $log as $i => $e ) {
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $e['time'] ) ) . '</td><td>' . esc_html( $e['detail'] ) . ' (' . esc_html( number_format_i18n( (int) $e['count'] ) ) . ')</td><td>';
				if ( ! empty( $e['undo'] ) ) {
					self::plain( 'tablewright_dm_undo', 'tablewright_dm_undo', array( 'entry' => $i ), __( 'Undo', 'tablewright-database-manager' ) );
				} elseif ( ! empty( $e['undone'] ) ) {
					echo esc_html__( 'Undone', 'tablewright-database-manager' );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/** Check, optimize, repair and engine conversion for this site's tables. Independent of the scan. */
	private static function maintenance(): void {
		$tables = TableMaintenance::tables();
		$fpt    = TableMaintenance::filePerTable();
		$last   = TableMaintenance::lastCheck();
		usort(
			$tables,
			static fn( array $a, array $b ): int => 0 !== ( $b['free'] <=> $a['free'] ) ? $b['free'] <=> $a['free'] : $b['bytes'] <=> $a['bytes']
		);
		$size    = static fn( int $bytes ): string => (string) size_format( $bytes, 1 );
		echo '<h2>' . esc_html__( 'Table maintenance', 'tablewright-database-manager' ) . '</h2>';
		$warning = __( "These change a table in place, and there is no trash for them. Take a database backup first. Tables over 1 GB are left out. Sizes come from the database's own statistics and can lag, so use Refresh sizes if they look wrong.", 'tablewright-database-manager' );
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
		echo '<p>';
		self::form( array( 'do' => 'sizes' ), __( 'Refresh sizes', 'tablewright-database-manager' ) );
		echo ' ';
		self::form( array( 'do' => 'check' ), __( 'Check tables', 'tablewright-database-manager' ) );
		$checked = $last['time'] > 0 ? sprintf( /* translators: %s: date and time */ __( 'Last checked %s.', 'tablewright-database-manager' ), wp_date( 'Y-m-d H:i', $last['time'] ) ) : __( 'Not checked yet. A check only reads.', 'tablewright-database-manager' );
		echo ' ' . esc_html( $checked ) . '</p>';
		if ( ! $fpt ) {
			echo '<p><small>' . esc_html__( 'This database keeps all InnoDB tables in one shared file, so the reclaimable space can not be told per table and Optimize is not offered for InnoDB.', 'tablewright-database-manager' ) . '</small></p>';
		}
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Table', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Engine', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Reclaimable', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Last check', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Actions', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $tables, 0, 40 ) as $t ) {
			$name = $t['name'];
			echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( $t['engine'] ) . '</td><td>' . esc_html( $size( $t['bytes'] ) ) . '</td><td>' . esc_html( $size( $t['free'] ) ) . '</td><td>' . esc_html( $last['results'][ $name ] ?? '-' ) . '</td><td>';
			if ( TableMaintenance::optimizeOk( $t, $fpt ) ) {
				self::form(
					array(
						'do'    => 'optimize',
						'table' => $name,
					),
					__( 'Optimize', 'tablewright-database-manager' ),
					/* translators: %s: table name */
					sprintf( __( 'Optimize %s', 'tablewright-database-manager' ), $name ),
					'button',
					TableMaintenance::needsTyped( 'optimize', $t['bytes'] ) ? $name : ''
				);
			}
			if ( TableMaintenance::flagged( $name ) && in_array( strtolower( $t['engine'] ), array( 'myisam', 'aria', 'archive', 'csv' ), true ) ) {
				self::form(
					array(
						'do'    => 'repair',
						'table' => $name,
					),
					__( 'Repair', 'tablewright-database-manager' ),
					/* translators: %s: table name */
					sprintf( __( 'Repair %s', 'tablewright-database-manager' ), $name ),
					'button',
					$name
				);
			}
			if ( 'myisam' === strtolower( $t['engine'] ) && $t['bytes'] <= TableMaintenance::MAX_BYTES ) {
				self::form(
					array(
						'do'    => 'convert',
						'table' => $name,
					),
					__( 'Convert to InnoDB', 'tablewright-database-manager' ),
					/* translators: %s: table name */
					sprintf( __( 'Convert %s to InnoDB', 'tablewright-database-manager' ), $name ),
					'button',
					$name
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( count( $tables ) > 40 ) {
			echo '<p><small>' . esc_html( sprintf( /* translators: 1: shown 2: total */ __( 'Showing the %1$d tables with the most reclaimable space, of %2$d.', 'tablewright-database-manager' ), 40, count( $tables ) ) ) . '</small></p>';
		}
	}

	/** Last run and what the next run would do. Shown only when a switch is on. */
	private static function autoStatus(): void {
		$plan = AutoCleanup::plan();
		if ( ! $plan['transients']['on'] && ! $plan['scheduler']['on'] ) {
			return;
		}
		$state = AutoCleanup::state();
		if ( $state['time'] > 0 ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: 1: date and time 2: transients removed 3: Action Scheduler rows removed */ __( 'Last run %1$s: %2$s expired transients and %3$s Action Scheduler rows removed.', 'tablewright-database-manager' ), wp_date( 'Y-m-d H:i', $state['time'] ), number_format_i18n( (int) ( $state['done']['transients'] ?? 0 ) ), number_format_i18n( (int) ( $state['done']['scheduler'] ?? 0 ) ) ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html( sprintf( /* translators: 1: expired transients 2: Action Scheduler rows */ __( 'The next run would look at %1$s expired transients and %2$s Action Scheduler rows.', 'tablewright-database-manager' ), $plan['transients']['on'] ? number_format_i18n( $plan['transients']['candidates'] ) : '0', $plan['scheduler']['on'] ? number_format_i18n( $plan['scheduler']['candidates'] ) : '0' ) ) . '</p>';
		foreach ( array(
			'transients' => __( 'expired transients', 'tablewright-database-manager' ),
			'scheduler'  => __( 'Action Scheduler history', 'tablewright-database-manager' ),
		) as $key => $label ) {
			if ( $plan[ $key ]['tripped'] ) {
				echo '<p class="notice notice-warning inline" style="padding:6px 10px">' . esc_html( sprintf( /* translators: 1: what, 2: number */ __( 'Automatic cleanup is holding back %1$s: %2$s candidates is more than the safety limit allows. Review them in the cleanup section above and run it by hand.', 'tablewright-database-manager' ), $label, number_format_i18n( $plan[ $key ]['candidates'] ) ) ) . '</p>';
			}
		}
	}

	/** @return array{ok:bool} */
	private static function autoOff(): array {
		Settings::saveAutoCleanup( false, false, (int) Settings::autoCleanup()['scheduler_days'] );
		AutoOrders::save( false );
		AutoComments::runner()->save( false );
		AutoEmbeds::runner()->save( false );
		ActionLog::add( 'auto_cleanup_off', 0, 'Automatic cleanup turned off.' );
		return array( 'ok' => true );
	}

	/** Sends the backup file for one trashed group. POST only, with a nonce. */
	public static function handleBackup(): void {
		// check_admin_referer() also accepts a nonce in the URL, so a link could trigger a download. Refuse anything but POST.
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'That has to be sent as a form.', 'tablewright-database-manager' ), '', array( 'response' => 405 ) );
		}
		self::guard( 'tablewright_dm_backup' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		$plan  = Backup::plan( $group );
		if ( empty( $plan['ok'] ) ) {
			self::back( 'too_big' === ( $plan['reason'] ?? '' ) ? 'backup_too_big' : 'backup_missing' );
		}
		Backup::download( $group );
	}

	public static function handleSnooze(): void {
		self::guard( 'tablewright_dm_alert_snooze' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$key = isset( $_POST['alert'] ) ? sanitize_key( wp_unslash( $_POST['alert'] ) ) : '';
		Alerts::snooze( $key );
		self::back( 'snoozed' );
	}

	public static function handleUndo(): void {
		self::guard( 'tablewright_dm_undo' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$index = isset( $_POST['entry'] ) ? absint( wp_unslash( $_POST['entry'] ) ) : -1;
		self::back( AutoloadToggle::undo( $index ) ? 'undo_ok' : 'undo_failed' );
	}

	/** @return array<string,array{0:string,1:string}> */
	private static function messages(): array {
		return array(
			'scan_done'             => array( 'success', __( 'Scan finished.', 'tablewright-database-manager' ) ),
			'scan_partial'          => array( 'info', __( 'The scan ran out of time and kept its place. Press Continue scan.', 'tablewright-database-manager' ) ),
			'action_ok'             => array( 'success', __( 'Done. It\'s recorded in the action log on the Trash page.', 'tablewright-database-manager' ) ),
			'changed'               => array( 'warning', __( 'Nothing was changed. The numbers moved since you looked. Scan again and review them.', 'tablewright-database-manager' ) ),
			'not_allowed'           => array( 'error', __( 'That can not be changed here.', 'tablewright-database-manager' ) ),
			'confirm'               => array( 'warning', __( 'Nothing was changed. Type the name exactly to confirm.', 'tablewright-database-manager' ) ),
			'foreign_keys'          => array( 'warning', __( 'Nothing was changed. Other tables are linked to this one, so it can not be moved safely.', 'tablewright-database-manager' ) ),
			'rename_failed'         => array( 'error', __( 'Nothing was changed. The database did not allow renaming the table.', 'tablewright-database-manager' ) ),
			'trash_failed'          => array( 'error', __( 'Nothing was changed. The trash could not store a copy first.', 'tablewright-database-manager' ) ),
			'unchecked'             => array( 'warning', __( 'Nothing was changed. The check for plugins that use this data ran out of time. Try again.', 'tablewright-database-manager' ) ),
			'name_taken'            => array( 'warning', __( 'Not restored. A table with the original name exists now.', 'tablewright-database-manager' ) ),
			'write_failed'          => array( 'error', __( 'Not restored. The database refused the write. The copy is still in the trash.', 'tablewright-database-manager' ) ),
			'restore_partial'       => array( 'warning', __( 'Restored what could be put back. The rest stays in the trash because the site holds different data under the same name now.', 'tablewright-database-manager' ) ),
			'restore_failed'        => array( 'error', __( 'That item could not be restored.', 'tablewright-database-manager' ) ),
			'undo_ok'               => array( 'success', __( 'Autoload is back on for those options.', 'tablewright-database-manager' ) ),
			'check_done'            => array( 'success', __( 'Check finished. The results are in the table maintenance list.', 'tablewright-database-manager' ) ),
			'not_eligible'          => array( 'warning', __( 'Nothing was changed. That table is not eligible for this any more. Look at the list again.', 'tablewright-database-manager' ) ),
			'db_failed'             => array( 'error', __( 'The database refused or could not finish that. Check the table before doing anything else.', 'tablewright-database-manager' ) ),
			'backup_missing'        => array( 'warning', __( 'That item is not in the trash any more, so there is nothing to download.', 'tablewright-database-manager' ) ),
			'backup_too_big'        => array( 'warning', __( 'That is too big to download here. Restoring it from the trash still works, and a table stays in the database under its hidden name until the trash expires.', 'tablewright-database-manager' ) ),
			'snoozed'               => array( 'success', __( 'Okay. The alert is hidden for 7 days.', 'tablewright-database-manager' ) ),
			'comments_saved'        => array( 'success', __( 'Saved. Review the preview in the spam and trashed comments section.', 'tablewright-database-manager' ) ),
			'comments_done'         => array( 'success', __( 'Done. The result is in the action log.', 'tablewright-database-manager' ) ),
			'comments_changed'      => array( 'warning', __( 'Nothing was deleted. The numbers moved since you looked. Check the preview and try again.', 'tablewright-database-manager' ) ),
			'comments_confirm'      => array( 'warning', __( 'Nothing was deleted. Type DELETE to confirm.', 'tablewright-database-manager' ) ),
			'comments_auto_saved'   => array( 'success', __( 'Saved. The automatic cleanup setting for comments is updated.', 'tablewright-database-manager' ) ),
			'postmeta_locks_saved'  => array( 'success', __( 'Saved. Review the preview in the edit locks section.', 'tablewright-database-manager' ) ),
			'postmeta_locks_done'   => array( 'success', __( 'Done. The locks are in the trash and the result is in the action log.', 'tablewright-database-manager' ) ),
			'postmeta_checked'      => array( 'success', __( 'Checked. The number of duplicates is in the table.', 'tablewright-database-manager' ) ),
			'postmeta_dupes_done'   => array( 'success', __( 'Done. The duplicates are in the trash and the result is in the action log.', 'tablewright-database-manager' ) ),
			'postmeta_changed'      => array( 'warning', __( 'Nothing was moved. The numbers moved since you looked. Check again and try again.', 'tablewright-database-manager' ) ),
			'postmeta_toobig'       => array( 'warning', __( 'Nothing was moved. That key has too many rows to check here in time. Use the command line.', 'tablewright-database-manager' ) ),
			'postmeta_invalid'      => array( 'warning', __( 'That key is not in the list. Run a scan and pick one from the table.', 'tablewright-database-manager' ) ),
			'postmeta_trash_failed' => array( 'warning', __( 'Nothing was moved. The database could not copy those rows to the trash in one go.', 'tablewright-database-manager' ) ),
			'cron_done'             => array( 'success', __( 'Done. The duplicate events are in the trash and the result is in the action log.', 'tablewright-database-manager' ) ),
			'cron_changed'          => array( 'warning', __( 'Nothing was moved. The scheduled events changed since you looked. Check the numbers and try again.', 'tablewright-database-manager' ) ),
			'cron_failed'           => array( 'warning', __( 'Nothing was moved. The events could not be copied to the trash or the schedule could not be saved.', 'tablewright-database-manager' ) ),
			'embeds_auto_saved'     => array( 'success', __( 'Saved. The automatic cleanup setting for the oEmbed cache is updated.', 'tablewright-database-manager' ) ),
			'posts_saved'           => array( 'success', __( 'Saved. Review the preview in the auto-drafts and trashed posts section.', 'tablewright-database-manager' ) ),
			'posts_done'            => array( 'success', __( 'Done. The result is in the action log.', 'tablewright-database-manager' ) ),
			'posts_changed'         => array( 'warning', __( 'Nothing was deleted. The numbers moved since you looked. Check the preview and try again.', 'tablewright-database-manager' ) ),
			'posts_confirm'         => array( 'warning', __( 'Nothing was deleted. Type DELETE to confirm.', 'tablewright-database-manager' ) ),
			'embeds_saved'          => array( 'success', __( 'Saved. Review the preview in the oEmbed cache section.', 'tablewright-database-manager' ) ),
			'embeds_done'           => array( 'success', __( 'Done. The result is in the action log.', 'tablewright-database-manager' ) ),
			'embeds_changed'        => array( 'warning', __( 'Nothing was changed. The numbers moved since you looked, or the trash could not store them. Check the preview and try again.', 'tablewright-database-manager' ) ),
			'embeds_confirm'        => array( 'warning', __( 'Nothing was deleted. Type DELETE to confirm.', 'tablewright-database-manager' ) ),
			'woo_auto_saved'        => array( 'success', __( 'Saved. The daily run of step 1 follows this switch from now on.', 'tablewright-database-manager' ) ),
			'woo_saved'             => array( 'success', __( 'Saved. Review the preview in the WooCommerce order cleaning section.', 'tablewright-database-manager' ) ),
			'woo_done'              => array( 'success', __( 'Done. The result is in the WooCommerce order cleaning section.', 'tablewright-database-manager' ) ),
			'woo_changed'           => array( 'warning', __( 'Nothing was changed. The numbers moved since you looked. Check the preview and try again.', 'tablewright-database-manager' ) ),
			'woo_confirm'           => array( 'warning', __( 'Nothing was deleted. Type DELETE to confirm.', 'tablewright-database-manager' ) ),
			'woo_off'               => array( 'error', __( 'WooCommerce is not active.', 'tablewright-database-manager' ) ),
			'settings_saved'        => array( 'success', __( 'Settings saved.', 'tablewright-database-manager' ) ),
			'undo_failed'           => array( 'error', __( 'That entry can not be undone.', 'tablewright-database-manager' ) ),
		);
	}

	/** @param array<string,scalar> $fields */
	private static function form( array $fields, string $label, string $aria = '', string $cssClass = 'button', string $typedHint = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 0">';
		wp_nonce_field( 'tablewright_dm_action' );
		echo '<input type="hidden" name="action" value="tablewright_dm_action">';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		if ( '' !== $typedHint ) {
			/* translators: %s: the name to type */
			echo '<label><span class="screen-reader-text">' . esc_html( sprintf( __( 'Type %s to confirm', 'tablewright-database-manager' ), $typedHint ) ) . '</span><input type="text" name="typed" autocomplete="off" placeholder="' . esc_attr( $typedHint ) . '" style="width:12em"></label> ';
		}
		echo '<button type="submit" class="' . esc_attr( $cssClass ) . '"' . ( $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	private static function plain( string $action, string $nonce, array $fields, string $label, string $cssClass = 'button' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( $nonce );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		echo '<button type="submit" class="' . esc_attr( $cssClass ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function ownerText( array $o ): string {
		$names = array(
			'core'         => __( 'WordPress core', 'tablewright-database-manager' ),
			'active'       => __( 'Active', 'tablewright-database-manager' ),
			'inactive'     => __( 'Inactive', 'tablewright-database-manager' ),
			'removed'      => __( 'Probably from a removed plugin', 'tablewright-database-manager' ),
			'unreferenced' => __( 'Nothing installed uses it', 'tablewright-database-manager' ),
			'unknown'      => __( 'Unknown', 'tablewright-database-manager' ),
		);
		$text  = $names[ $o['kind'] ] ?? $names['unknown'];
		if ( ! empty( $o['label'] ) ) {
			$text .= ': ' . $o['label'];
		} elseif ( ! empty( $o['slug'] ) && 'core' !== $o['kind'] ) {
			$text .= ': ' . $o['slug'];
		}
		return $text . ' (' . $o['confidence'] . ' confidence)';
	}

	private static function advice( string $statement ): string {
		return array(
			'leave'    => __( 'Leave it', 'tablewright-database-manager' ),
			'review'   => __( 'Review it', 'tablewright-database-manager' ),
			'leftover' => __( 'Probably leftover', 'tablewright-database-manager' ),
		)[ $statement ] ?? __( 'Review it', 'tablewright-database-manager' );
	}

	/** The biggest rows show first. The long tail of tiny rows folds away. */
	private static function rows( array $rows, string $kind, bool $complete ): void {
		self::table( array_slice( $rows, 0, 25 ), $kind, $complete );
		$rest = array_slice( $rows, 25 );
		if ( $rest ) {
			echo '<details style="margin-top:1em"><summary>' . esc_html( sprintf( /* translators: %s: number of smaller groups */ __( 'Show %s smaller groups', 'tablewright-database-manager' ), number_format_i18n( count( $rest ) ) ) ) . '</summary>';
			self::table( $rest, $kind, $complete );
			echo '</details>';
		}
	}

	private static function table( array $rows, string $kind, bool $complete ): void {
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Group', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Belongs to', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'What to do', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Actions', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$label = $r['grouped'] ? $r['prefix'] . '*' : $r['prefix'];
			echo '<tr><td><code>' . esc_html( $label ) . '</code>';
			echo '<br><small>' . esc_html( sprintf( /* translators: %s: number of rows */ _n( '%s row', '%s rows', (int) $r['count'], 'tablewright-database-manager' ), number_format_i18n( (int) $r['count'] ) ) ) . '</small></td>';
			echo '<td>' . esc_html( size_format( (int) $r['bytes'], 1 ) );
			if ( 'options' === $kind && (int) ( $r['autoload_count'] ?? 0 ) > 0 ) {
				echo '<br><small>' . esc_html( sprintf( /* translators: %s: size */ __( '%s autoloaded', 'tablewright-database-manager' ), size_format( (int) $r['autoload_bytes'], 1 ) ) ) . '</small>';
			}
			echo '</td><td>' . esc_html( self::ownerText( $r['owner'] ) ) . '<details><summary>' . esc_html__( 'Evidence', 'tablewright-database-manager' ) . '</summary><ul>';
			foreach ( $r['owner']['evidence'] as $e ) {
				echo '<li>' . esc_html( $e['detail'] ) . '</li>';
			}
			echo '</ul></details></td>';
			echo '<td><strong>' . esc_html( self::advice( $r['statement'] ) ) . '</strong><br><small>' . esc_html( $r['reason'] ) . '</small></td><td>';
			if ( 'options' === $kind ) {
				if ( 'core' !== $r['owner']['kind'] && (int) ( $r['autoload_count'] ?? 0 ) > 0 ) {
					self::form(
						array(
							'do'       => 'autoload',
							'prefix'   => $r['prefix'],
							'expected' => (int) $r['autoload_count'],
						),
						__( 'Turn off autoload', 'tablewright-database-manager' ),
						sprintf( /* translators: %s: group name */ __( 'Turn off autoload for %s', 'tablewright-database-manager' ), $label )
					);
				}
				if ( OptionCleaner::rowOk( $r, $complete ) ) {
					self::form(
						array(
							'do'       => 'options',
							'prefix'   => $r['prefix'],
							'expected' => (int) $r['count'],
						),
						__( 'Move to trash', 'tablewright-database-manager' ),
						sprintf( /* translators: %s: group name */ __( 'Move %s to the trash', 'tablewright-database-manager' ), $label ),
						'button',
						(int) $r['bytes'] > OptionCleaner::TYPED_ABOVE ? $r['prefix'] : ''
					);
				}
			} elseif ( TableQuarantine::rowOk( $r, $complete ) ) {
				self::form(
					array(
						'do'    => 'table',
						'table' => $r['table'],
					),
					__( 'Move to trash', 'tablewright-database-manager' ),
					sprintf( /* translators: %s: table name */ __( 'Move table %s to the trash', 'tablewright-database-manager' ), $label ),
					'button',
					$r['prefix']
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function safeActions(): void {
		$transients = TransientCleaner::preview();
		$revisions  = RevisionTrimmer::preview( Settings::revisionsKeep() );
		echo '<h2>' . esc_html__( 'Safe actions', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( /* translators: %s: count */ __( 'Expired transients: %s. They are already past their expiry.', 'tablewright-database-manager' ), number_format_i18n( $transients ) ) ) . ' ';
		self::form(
			array(
				'do'       => 'transients',
				'expected' => $transients,
			),
			__( 'Delete expired transients', 'tablewright-database-manager' )
		);
		echo '</p><p>' . esc_html( sprintf( /* translators: 1: count 2: number kept */ __( 'Old revisions beyond the newest %2$d per post: %1$s. This can not be undone.', 'tablewright-database-manager' ), number_format_i18n( $revisions ), Settings::revisionsKeep() ) ) . ' ';
		self::form(
			array(
				'do'       => 'revisions',
				'keep'     => Settings::revisionsKeep(),
				'expected' => $revisions,
			),
			__( 'Trim old revisions', 'tablewright-database-manager' )
		);
		echo '</p>';
		foreach ( array(
			'post'    => __( 'post', 'tablewright-database-manager' ),
			'comment' => __( 'comment', 'tablewright-database-manager' ),
			'term'    => __( 'term', 'tablewright-database-manager' ),
			'user'    => __( 'user', 'tablewright-database-manager' ),
		) as $type => $name ) {
			$p = OrphanMeta::preview( $type );
			if ( null === $p || ( 0 === $p['deletable'] && 0 === $p['protected'] ) ) {
				continue;
			}
			$line = sprintf( /* translators: 1: count 2: kind of meta */ __( 'Orphaned %2$s meta (its %2$s is gone): %1$s rows.', 'tablewright-database-manager' ), ( $p['capped'] ? number_format_i18n( OrphanMeta::BATCH ) . '+' : number_format_i18n( $p['deletable'] ) ), $name );
			if ( $p['protected'] > 0 ) {
				/* translators: %s: count */
				$line .= ' ' . sprintf( __( '%s more are left alone because an active plugin or theme mentions their key.', 'tablewright-database-manager' ), number_format_i18n( $p['protected'] ) );
			}
			echo '<p>' . esc_html( $line ) . ' ';
			if ( $p['checked'] && $p['deletable'] > 0 ) {
				self::form(
					array(
						'do'       => 'meta',
						'type'     => $type,
						'expected' => $p['deletable'],
					),
					__( 'Move to trash', 'tablewright-database-manager' ),
					sprintf( /* translators: %s: kind of meta */ __( 'Move orphaned %s meta to the trash', 'tablewright-database-manager' ), $name )
				);
			} elseif ( ! $p['checked'] ) {
				echo esc_html__( 'The check for plugins that use these keys ran out of time. Reload to try again.', 'tablewright-database-manager' );
			}
			echo '</p>';
		}
		if ( ActionSchedulerCleanup::available() ) {
			$cutoff = ActionSchedulerCleanup::cutoff( ActionSchedulerCleanup::DEFAULT_DAYS );
			$n      = ActionSchedulerCleanup::preview( $cutoff );
			if ( $n > 0 ) {
				echo '<p>' . esc_html( sprintf( /* translators: 1: count 2: days */ __( 'Finished Action Scheduler history older than %2$d days: %1$s rows. This is history, so it can not be undone.', 'tablewright-database-manager' ), number_format_i18n( $n ), ActionSchedulerCleanup::DEFAULT_DAYS ) ) . ' ';
				self::form(
					array(
						'do'       => 'as',
						'cutoff'   => $cutoff,
						'expected' => $n,
					),
					__( 'Delete old history', 'tablewright-database-manager' )
				);
				echo '</p>';
			}
		}
		echo '<p><small>' . esc_html__( 'Turning off autoload only changes a flag. Moving something to the trash keeps a copy you can restore until it expires.', 'tablewright-database-manager' ) . '</small></p>';
	}

	private static function trash(): void {
		$groups = Trash::groups();
		echo '<h2>' . esc_html__( 'Trash', 'tablewright-database-manager' ) . '</h2>';
		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'The trash is empty.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html( sprintf( /* translators: 1: size 2: days */ __( 'The trash holds %1$s. Items are removed for good after %2$d days.', 'tablewright-database-manager' ), size_format( Trash::bytes(), 1 ), Trash::days() ) ) . '</p>';
		echo '<p><small>' . esc_html__( 'A backup file contains the stored values, which can include keys and passwords. Keep it private. It is made when you click and is not saved on the server. Transients, Action Scheduler history and revisions are not backed up: they are removed for good.', 'tablewright-database-manager' ) . '</small></p>';
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'What', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Rows', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Removed', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Expires', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Actions', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $groups as $g ) {
			$what = ( 'table' === $g['kind'] ? __( 'Table', 'tablewright-database-manager' ) : ( 'meta' === $g['kind'] ? __( 'Meta', 'tablewright-database-manager' ) : ( 'cron' === $g['kind'] ? __( 'Cron', 'tablewright-database-manager' ) : __( 'Options', 'tablewright-database-manager' ) ) ) ) . ': ' . $g['label'];
			echo '<tr><td><code>' . esc_html( $what ) . '</code></td><td>' . esc_html( number_format_i18n( (int) $g['items'] ) ) . '</td><td>' . esc_html( $g['created_at'] ) . ' UTC</td><td>' . esc_html( $g['expires_at'] ) . ' UTC</td><td>';
			self::form(
				array(
					'do'    => 'restore',
					'group' => $g['group_key'],
				),
				__( 'Restore', 'tablewright-database-manager' ),
				sprintf( /* translators: %s: item name */ __( 'Restore %s', 'tablewright-database-manager' ), $g['label'] ),
				'button button-primary'
			);
			echo ' ';
			self::form(
				array(
					'do'    => 'purge',
					'group' => $g['group_key'],
				),
				__( 'Delete for good', 'tablewright-database-manager' ),
				sprintf( /* translators: %s: item name */ __( 'Delete %s for good', 'tablewright-database-manager' ), $g['label'] )
			);
			echo ' ';
			self::plain( 'tablewright_dm_backup', 'tablewright_dm_backup', array( 'group' => $g['group_key'] ), __( 'Download backup', 'tablewright-database-manager' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/** Draws one section inside a card, or nothing when the section has nothing to show. */
	private static function card( callable $draw, string $id = '' ): void {
		ob_start();
		$draw();
		$html = (string) ob_get_clean();
		if ( '' !== trim( $html ) ) {
			echo '<section class="tablewright-card"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . $html . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each section escapes its own output.
		}
	}

	/** What needs attention, in tabs by level. Without JavaScript the tabs stay hidden and the whole list shows, most urgent first. */
	private static function findings(): void {
		$list   = Findings::all();
		$counts = Findings::counts( $list );
		$levels = Findings::levelLabels();
		$safety = Findings::safetyLabels();
		echo '<section class="tablewright-card tablewright-findings"><h2>' . esc_html__( 'Findings', 'tablewright-database-manager' ) . '</h2>';
		if ( ! $list ) {
			echo '<p class="tablewright-findings-clear">' . esc_html__( 'Nothing needs attention. The last scan found no errors, warnings or cleanups worth doing.', 'tablewright-database-manager' ) . '</p></section>';
			return;
		}
		echo '<div class="tablewright-tabs" role="tablist" aria-label="' . esc_attr__( 'Show findings by level', 'tablewright-database-manager' ) . '" hidden>';
		$tabs = array(
			'all'         => __( 'All', 'tablewright-database-manager' ),
			'error'       => __( 'Errors', 'tablewright-database-manager' ),
			'warning'     => __( 'Warnings', 'tablewright-database-manager' ),
			'recommended' => __( 'Recommended', 'tablewright-database-manager' ),
			'optional'    => __( 'Optional', 'tablewright-database-manager' ),
		);
		foreach ( $tabs as $key => $label ) {
			echo '<button type="button" role="tab" id="tablewright-tab-' . esc_attr( $key ) . '" class="tablewright-tab is-' . esc_attr( $key ) . '" data-tablewright-filter="' . esc_attr( $key ) . '" aria-controls="tablewright-findings-list" aria-selected="' . ( 'all' === $key ? 'true' : 'false' ) . '" tabindex="' . ( 'all' === $key ? '0' : '-1' ) . '">' . esc_html( $label ) . ' <span class="tablewright-count">' . esc_html( number_format_i18n( $counts[ $key ] ) ) . '</span></button>';
		}
		echo '</div><ul class="tablewright-findings-list" id="tablewright-findings-list" role="tabpanel" aria-labelledby="tablewright-tab-all">';
		foreach ( $list as $f ) {
			$url = Shell::url( $f['page'] ) . ( '' !== $f['anchor'] ? '#' . $f['anchor'] : '' );
			echo '<li class="tablewright-finding" data-level="' . esc_attr( $f['level'] ) . '"><span class="tablewright-finding-badge">' . esc_html( $levels[ $f['level'] ] ) . '</span>';
			echo '<span class="tablewright-finding-copy"><strong>' . esc_html( $f['title'] ) . '</strong>' . ( '' !== $f['detail'] ? '<span>' . esc_html( $f['detail'] ) . '</span>' : '' ) . '</span>';
			echo '<span class="tablewright-safety is-' . esc_attr( $f['safety'] ) . '">' . esc_html( $safety[ $f['safety'] ] ) . '</span>';
			/* translators: %s: what the finding is about */
			echo '<a class="button" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Open: %s', 'tablewright-database-manager' ), $f['title'] ) ) . '">' . esc_html__( 'Open', 'tablewright-database-manager' ) . '</a></li>';
		}
		$none = array(
			'error'       => __( 'No errors.', 'tablewright-database-manager' ),
			'warning'     => __( 'No warnings.', 'tablewright-database-manager' ),
			'recommended' => __( 'Nothing recommended right now.', 'tablewright-database-manager' ),
			'optional'    => __( 'Nothing optional right now.', 'tablewright-database-manager' ),
		);
		foreach ( $none as $key => $text ) {
			if ( 0 === $counts[ $key ] ) {
				echo '<li class="tablewright-finding-none" data-level="' . esc_attr( $key ) . '" hidden>' . esc_html( $text ) . '</li>';
			}
		}
		echo '</ul></section>';
	}

	/** Modules whose section is a report, not a cleaner. Everything else, add-ons included, goes on Clean up. */
	private const REPORT_MODULES = array( 'charset', 'meta' );

	/** Modules that have their own WooCommerce page. */
	private const WOO_MODULES = array( 'woo-orders' );

	/** @param string $page Page key; '' reads it from the request. WordPress passes '' when it calls this. */
	public static function render( string $page = '' ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tablewright-database-manager' ), '', array( 'response' => 403 ) );
		}
		if ( ! isset( Shell::PAGES[ $page ] ) ) {
			$page = '' !== Shell::current() ? Shell::current() : 'overview';
		}
		$bare = 'overview' === $page && ! ScanRun::report() && ! ScanRun::state();
		echo '<div class="wrap tablewright-admin"><h1 class="' . ( $bare ? 'screen-reader-text' : 'tablewright-page-title' ) . '">' . esc_html( Shell::titles()[ $page ] ) . '</h1>';
		self::notices();
		Registry::all();
		if ( Registry::failed() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( /* translators: %s: module ids */ __( 'Some extensions had a problem and were skipped: %s.', 'tablewright-database-manager' ), implode( ', ', Registry::failed() ) ) ) . '</p></div>';
		}
		match ( $page ) {
			'cleanup'  => self::cleanup(),
			'woo'      => self::woo(),
			'reports'  => self::reports(),
			'tables'   => self::card( array( self::class, 'maintenance' ) ),
			'trash'    => array_map( array( self::class, 'card' ), array( array( self::class, 'trash' ), array( self::class, 'actionLog' ) ) ),
			'settings' => self::card( array( self::class, 'settings' ) ),
			default    => self::overview(),
		};
		echo '</div>';
	}

	private static function notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message by key.
		$code = isset( $_GET['tablewright_msg'] ) ? sanitize_key( wp_unslash( $_GET['tablewright_msg'] ) ) : '';
		if ( ! isset( self::messages()[ $code ] ) ) {
			return;
		}
		// After an action that moved something to the trash, offer its backup file right here.
		$offer = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a trash group to offer a download for.
		$tablewright_group = isset( $_GET['tablewright_group'] ) ? sanitize_key( wp_unslash( $_GET['tablewright_group'] ) ) : '';
		if ( '' !== $tablewright_group && in_array( $tablewright_group, array_column( Trash::groups(), 'group_key' ), true ) ) {
			ob_start();
			echo '<p>';
			self::plain( 'tablewright_dm_backup', 'tablewright_dm_backup', array( 'group' => $tablewright_group ), __( 'Download a backup of what was moved', 'tablewright-database-manager' ) );
			echo '</p>';
			$offer = (string) ob_get_clean();
		}
		// "inline" keeps our own messages under the header; WordPress lifts every other notice above it.
		echo '<div class="notice notice-' . esc_attr( self::messages()[ $code ][0] ) . ' is-dismissible inline"><p>' . esc_html( self::messages()[ $code ][1] ) . '</p>' . $offer . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $offer is built from escaped helpers.
	}

	private static function overview(): void {
		$state   = ScanRun::state();
		$report  = ScanRun::report();
		$running = $state && 'done' !== ( $state['phase'] ?? 'done' );
		$first   = ! $report && ! $running;
		if ( $first ) {
			// Before the first scan the page is just the big button, as in Ironlatch.
			echo '<section class="tablewright-scan is-first"><h2 class="screen-reader-text">' . esc_html__( 'Scan', 'tablewright-database-manager' ) . '</h2>';
			self::plain( 'tablewright_dm_scan', 'tablewright_dm_scan', array( 'fresh' => 1 ), __( 'Scan', 'tablewright-database-manager' ), 'tablewright-scan-button' );
			echo '<p class="tablewright-muted">' . esc_html__( 'See what is making your database big, which plugin or theme owns it, and what is safe to do. Scanning only reads. Nothing leaves your site.', 'tablewright-database-manager' ) . '</p></section>';
			return;
		}
		// After a scan: a small button on the left, what the last scan found on the right.
		echo '<section class="tablewright-card tablewright-scan-bar"><h2 class="screen-reader-text">' . esc_html__( 'Scan', 'tablewright-database-manager' ) . '</h2><div class="tablewright-scan-bar-action">';
		if ( $running ) {
			self::plain( 'tablewright_dm_scan', 'tablewright_dm_scan', array(), __( 'Continue scan', 'tablewright-database-manager' ), 'button button-primary' );
		} else {
			self::plain( 'tablewright_dm_scan', 'tablewright_dm_scan', array( 'fresh' => 1 ), __( 'Scan again', 'tablewright-database-manager' ), 'button button-primary' );
		}
		echo '</div><ul class="tablewright-scan-status">';
		if ( $running ) {
			echo '<li><span class="tablewright-status-label">' . esc_html__( 'Status', 'tablewright-database-manager' ) . '</span>' . esc_html__( 'A scan is in progress. Press Continue scan.', 'tablewright-database-manager' ) . '</li>';
		}
		if ( $report ) {
			$when = strtotime( (string) $report['tested_at'] );
			/* translators: %s: time since, like "2 hours" */
			$ago = $when ? sprintf( __( '%s ago', 'tablewright-database-manager' ), human_time_diff( $when ) ) : (string) $report['tested_at'];
			echo '<li><span class="tablewright-status-label">' . esc_html__( 'Last scan', 'tablewright-database-manager' ) . '</span>' . esc_html( $ago ) . '</li>';
			$found = array(
				'leftover' => array( 0, 0 ),
				'review'   => array( 0, 0 ),
			);
			foreach ( array_merge( $report['options'] ?? array(), $report['tables'] ?? array() ) as $g ) {
				if ( isset( $found[ $g['statement'] ?? '' ] ) ) {
					++$found[ $g['statement'] ][0];
					$found[ $g['statement'] ][1] += (int) $g['bytes'];
				}
			}
			$reports = Shell::url( 'reports' );
			foreach ( array(
				'leftover' => __( 'Probably leftover', 'tablewright-database-manager' ),
				'review'   => __( 'To review', 'tablewright-database-manager' ),
			) as $key => $label ) {
				/* translators: 1: number of groups 2: size */
				$text = sprintf( _n( '%1$s group, %2$s', '%1$s groups, %2$s', $found[ $key ][0], 'tablewright-database-manager' ), number_format_i18n( $found[ $key ][0] ), size_format( $found[ $key ][1], 1 ) );
				echo '<li class="is-' . esc_attr( $key ) . '"><span class="tablewright-status-label">' . esc_html( $label ) . '</span>';
				echo $found[ $key ][0] ? '<a href="' . esc_url( $reports ) . '">' . esc_html( $text ) . '</a>' : esc_html__( 'None', 'tablewright-database-manager' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Both parts escaped.
				echo '</li>';
			}
		}
		echo '</ul></section>';
		if ( ! $report ) {
			return;
		}
		if ( 'complete' !== $report['coverage'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The scan could not read everything. Owners are shown with low confidence, nothing is called leftover, and moving things to the trash is switched off.', 'tablewright-database-manager' ) . '</p></div>';
		}
		// Two views of the last scan. Without JavaScript the tabs stay hidden and both panels show, Findings first.
		$count = Findings::counts( Findings::all() )['all'];
		echo '<div class="tablewright-view-tabs" role="tablist" aria-label="' . esc_attr__( 'Last scan', 'tablewright-database-manager' ) . '" hidden>';
		echo '<button type="button" role="tab" id="tablewright-view-findings" aria-controls="tablewright-view-panel-findings" aria-selected="true" tabindex="0">' . esc_html__( 'Findings', 'tablewright-database-manager' ) . ' <span class="tablewright-count">' . esc_html( number_format_i18n( $count ) ) . '</span></button>';
		echo '<button type="button" role="tab" id="tablewright-view-summary" aria-controls="tablewright-view-panel-summary" aria-selected="false" tabindex="-1">' . esc_html__( 'Summary', 'tablewright-database-manager' ) . '</button></div>';
		echo '<div class="tablewright-view-panel" id="tablewright-view-panel-findings" role="tabpanel" aria-labelledby="tablewright-view-findings">';
		self::findings();
		echo '</div><div class="tablewright-view-panel" id="tablewright-view-panel-summary" role="tabpanel" aria-labelledby="tablewright-view-summary">';
		echo '<section class="tablewright-card"><h2>' . esc_html__( 'Summary', 'tablewright-database-manager' ) . '</h2><ul class="tablewright-tiles">';
		self::tile( __( 'Database size', 'tablewright-database-manager' ), size_format( (int) $report['db_bytes'], 1 ), __( 'From the database\'s own statistics, which can lag.', 'tablewright-database-manager' ), array( 'do' => 'sizes' ) );
		/* translators: %s: number of rows */
		self::tile( __( 'Autoloaded options', 'tablewright-database-manager' ), size_format( (int) $report['autoload_bytes'], 1 ), sprintf( __( '%s rows. WordPress starts warning at about 800 KB.', 'tablewright-database-manager' ), number_format_i18n( (int) $report['autoload_count'] ) ) );
		foreach ( Registry::stats() as $row ) {
			self::tile( $row['label'], $row['value'] );
		}
		echo '</ul></section>';
		echo '</div>';
	}

	/** @param array<string,scalar> $refresh Fields for a small action button under the value, or none. */
	private static function tile( string $label, string $value, string $note = '', array $refresh = array() ): void {
		// Short numbers get the big serif, sentences stay readable in the body font.
		echo '<li class="tablewright-tile"><span class="tablewright-tile-label">' . esc_html( $label ) . '</span><span class="tablewright-tile-value' . ( mb_strlen( $value ) > 16 ? ' is-text' : '' ) . '">' . esc_html( $value ) . '</span>';
		if ( '' !== $note ) {
			echo '<span class="tablewright-tile-note">' . esc_html( $note ) . '</span>';
		}
		if ( $refresh ) {
			self::form( $refresh, __( 'Refresh sizes', 'tablewright-database-manager' ), '', 'button button-small' );
		}
		echo '</li>';
	}

	/** WooCommerce cleaning, or a pointer to install or activate WooCommerce when it isn't running. */
	private static function woo(): void {
		if ( class_exists( 'WooCommerce' ) ) {
			Registry::drawSections( static fn( string $id ): bool => in_array( $id, self::WOO_MODULES, true ) );
			return;
		}
		// Admin screens are rendered after WordPress has loaded wp-admin/includes/plugin.php, so get_plugins() is already here.
		$installed = isset( get_plugins()['woocommerce/woocommerce.php'] );
		echo '<section class="tablewright-card tablewright-empty"><h2>' . esc_html__( 'WooCommerce is not available', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Your WooCommerce plugin is not available. Install or activate it first, then come back here to clean stale orders, expired customer sessions and rate limits.', 'tablewright-database-manager' ) . '</p>';
		if ( $installed && current_user_can( 'activate_plugins' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'plugins.php?plugin_status=inactive' ) ) . '">' . esc_html__( 'Activate WooCommerce', 'tablewright-database-manager' ) . '</a></p>';
		} elseif ( ! $installed && current_user_can( 'install_plugins' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ) . '">' . esc_html__( 'Install WooCommerce', 'tablewright-database-manager' ) . '</a></p>';
		}
		echo '</section>';
	}

	/** Clean up: the quick safe actions first, then every cleaner module. */
	private static function cleanup(): void {
		self::card( array( self::class, 'safeActions' ), 'tablewright-safe-actions' );
		Registry::drawSections( static fn( string $id ): bool => ! in_array( $id, array_merge( self::REPORT_MODULES, self::WOO_MODULES ), true ) );
	}

	private static function reports(): void {
		self::card( array( GrowthView::class, 'render' ) );
		$report = ScanRun::report();
		if ( ! $report ) {
			echo '<section class="tablewright-card"><h2>' . esc_html__( 'Options and tables', 'tablewright-database-manager' ) . '</h2><p>' . esc_html__( 'Run a scan first. It lists your biggest options and tables and who owns them.', 'tablewright-database-manager' ) . '</p><p><a class="button button-primary" href="' . esc_url( Shell::url() ) . '">' . esc_html__( 'Go to Overview', 'tablewright-database-manager' ) . '</a></p></section>';
		} else {
			$complete = 'complete' === $report['coverage'];
			echo '<section class="tablewright-card"><h2>' . esc_html__( 'Options, biggest first', 'tablewright-database-manager' ) . '</h2>';
			$names = Dataset::info();
			if ( $names['listed'] > 0 ) {
				echo '<p class="tablewright-muted">' . esc_html( sprintf( /* translators: 1: number of plugins 2: month like 2026-11 */ __( 'Names of removed plugins come from a list of %1$s popular plugins, built %2$s. They are guesses, shown with medium confidence at most.', 'tablewright-database-manager' ), number_format_i18n( $names['listed'] ), $names['built'] ) ) . '</p>';
			}
			self::rows( $report['options'] ?? array(), 'options', $complete );
			echo '</section><section class="tablewright-card"><h2>' . esc_html__( 'Tables, biggest first', 'tablewright-database-manager' ) . '</h2>';
			/* translators: 1: number of tables 2: size */
			echo '<p>' . esc_html( sprintf( __( 'WordPress core tables are left out of the list: %1$d tables, %2$s.', 'tablewright-database-manager' ), (int) $report['core_tables']['count'], size_format( (int) $report['core_tables']['bytes'], 1 ) ) ) . '</p>';
			self::rows( $report['tables'], 'tables', $complete );
			echo '</section>';
		}
		Registry::drawSections( static fn( string $id ): bool => in_array( $id, self::REPORT_MODULES, true ) );
	}
}
