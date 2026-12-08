<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Alerts;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Admin\Shell;
use Tablewright\DatabaseManager\Growth\Snapshots;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Settings;

/**
 * Optional warnings when autoloaded options get big or the database grows fast. Off until switched on.
 * Checked once a day after the snapshot. Shown as an admin notice, and optionally emailed through wp_mail.
 * Notices and emails carry totals and group names, never stored values.
 */
final class Alerts {
	public const STATE = 'tablewright_dm_alerts_state';

	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/** @return array<string,array<string,mixed>> */
	public static function state(): array {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Looks at today's numbers. Emails only when $mail is true, which the daily run passes and a settings save does not.
	 *
	 * @return array{autoload:bool,growth:bool} Which alerts are over their limit.
	 */
	public static function evaluate( bool $mail = false ): array {
		$set    = Settings::alerts();
		$state  = self::state();
		$now    = time();
		$over   = array(
			'autoload' => false,
			'growth'   => false,
		);
		$series = Snapshots::series( 21 );
		$latest = $series ? $series[ count( $series ) - 1 ] : null;
		$values = array(
			'autoload' => null === $latest ? null : (float) $latest['autoload_bytes'],
			'growth'   => Rules::growthPercent( $series, 7, gmdate( 'Y-m-d', $now ) ),
		);
		foreach ( array( 'autoload', 'growth' ) as $key ) {
			$value = $values[ $key ];
			$on    = $set[ $key ] && null !== $value;
			$hit   = $on && ( 'autoload' === $key ? Rules::autoloadOver( (int) $value, (int) $set['autoload_kb'] ) : Rules::growthOver( $value, (int) $set['growth_pct'] ) );
			if ( ! $hit ) {
				unset( $state[ $key ] );
				continue;
			}
			$over[ $key ]           = true;
			$last                   = $state[ $key ] ?? null;
			$state[ $key ]          = (array) $last + array(
				'notified_value' => 0,
				'notified_at'    => 0,
				'email_at'       => 0,
				'snooze_until'   => 0,
			);
			$state[ $key ]['value'] = $value;
			if ( Rules::shouldNotify( $last, (float) $value, $now ) ) {
				$state[ $key ]['notified_value'] = $value;
				$state[ $key ]['notified_at']    = $now;
				$state[ $key ]['snooze_until']   = 0; // A fresh alert is not hidden by an old snooze.
				if ( $mail && $set['email'] && Rules::mayEmail( (int) $state[ $key ]['email_at'], $now ) ) {
					self::email( $key, (float) $value, $set );
					$state[ $key ]['email_at'] = $now;
				}
			}
		}
		update_option( self::STATE, $state, false );
		return $over;
	}

	/** @param array<string,mixed> $set */
	public static function message( string $key, float $value, array $set ): string {
		$top = self::biggestGroup();
		if ( 'autoload' === $key ) {
			$text = sprintf( /* translators: 1: size 2: limit */ __( 'Autoloaded options are %1$s, over your limit of %2$s. WordPress loads them on every page.', 'tablewright-database-manager' ), (string) size_format( (int) $value, 1 ), (string) size_format( (int) $set['autoload_kb'] * 1024, 0 ) );
			return $top ? $text . ' ' . sprintf( /* translators: 1: option group 2: size */ __( 'The biggest group is %1$s (%2$s).', 'tablewright-database-manager' ), $top['prefix'], (string) size_format( $top['autoload_bytes'], 1 ) ) : $text;
		}
		$text   = sprintf( /* translators: 1: percent 2: limit percent */ __( 'The database grew %1$s%% in 7 days, over your limit of %2$s%%.', 'tablewright-database-manager' ), number_format_i18n( $value, 0 ), number_format_i18n( (int) $set['growth_pct'] ) );
		$change = Snapshots::growth();
		if ( $change && ! empty( $change['rows'] ) ) {
			$text .= ' ' . sprintf( /* translators: 1: option group or table 2: size */ __( 'Between the last two scans the biggest change was %1$s (+%2$s).', 'tablewright-database-manager' ), $change['rows'][0]['prefix'], (string) size_format( abs( $change['rows'][0]['delta'] ), 1 ) );
		}
		return $text;
	}

	/** @return array{prefix:string,autoload_bytes:int}|null From the last scan, by autoloaded size. */
	private static function biggestGroup(): ?array {
		$r = ScanRun::report();
		if ( null === $r ) {
			return null;
		}
		$best = null;
		foreach ( (array) $r['options'] as $g ) {
			if ( null === $best || (int) $g['autoload_bytes'] > $best['autoload_bytes'] ) {
				$best = array(
					'prefix'         => (string) $g['prefix'],
					'autoload_bytes' => (int) $g['autoload_bytes'],
				);
			}
		}
		return $best && $best['autoload_bytes'] > 0 ? $best : null;
	}

	/** @param array<string,mixed> $set */
	private static function email( string $key, float $value, array $set ): void {
		$body = self::message( $key, $value, $set ) . "\n\n" . __( 'Open Tablewright to see what is using the space:', 'tablewright-database-manager' ) . "\n" . AdminPage::url() . "\n\n" . __( 'You get this email at most once a week for each alert. Turn alerts off under Tablewright, Settings.', 'tablewright-database-manager' ) . "\n";
		wp_mail( (string) get_option( 'admin_email' ), sprintf( /* translators: %s: site name */ __( '[%s] Database alert', 'tablewright-database-manager' ), wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ), $body );
	}

	public static function snooze( string $key ): void {
		$state = self::state();
		if ( isset( $state[ $key ] ) ) {
			$state[ $key ]['snooze_until'] = time() + Rules::SNOOZE_DAYS * 86400;
			update_option( self::STATE, $state, false );
		}
	}

	/** On the Dashboard and the plugin page, for administrators. */
	public static function notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ( 'dashboard' !== $screen->id && ! Shell::isScreen( $screen->id ) ) ) {
			return;
		}
		$set = Settings::alerts();
		foreach ( self::state() as $key => $s ) {
			if ( ! in_array( $key, array( 'autoload', 'growth' ), true ) || ! $set[ $key ] || Rules::snoozed( (int) ( $s['snooze_until'] ?? 0 ), time() ) ) {
				continue;
			}
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Tablewright:', 'tablewright-database-manager' ) . '</strong> ' . esc_html( self::message( $key, (float) ( $s['value'] ?? 0 ), $set ) ) . '</p><p><a class="button button-primary" href="' . esc_url( AdminPage::url() ) . '">' . esc_html__( 'Open Tablewright', 'tablewright-database-manager' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
			wp_nonce_field( 'tablewright_dm_alert_snooze' );
			echo '<input type="hidden" name="action" value="tablewright_dm_alert_snooze"><input type="hidden" name="alert" value="' . esc_attr( (string) $key ) . '"><button type="submit" class="button">' . esc_html__( 'Remind me in 7 days', 'tablewright-database-manager' ) . '</button></form></p></div>';
		}
	}
}
