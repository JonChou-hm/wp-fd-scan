<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cron;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Modules\Module;

/** The cron option: how big it is, what fills it, and the extra copies of recurring events. Arguments are never shown. */
final class Cron implements Module {
	public function id(): string {
		return 'cron';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_cron', array( self::class, 'handle' ) );
		add_filter( 'tablewright_dm_findings', array( self::class, 'findings' ) );
	}

	/**
	 * Adds this module's findings to the Overview list.
	 *
	 * @param mixed $items
	 * @return array<int,mixed>
	 */
	public static function findings( $items ): array {
		$items = is_array( $items ) ? $items : array();
		if ( ! Events::available() ) {
			return $items;
		}
		$r = Events::report();
		if ( $r['overdue'] > 0 ) {
			$items[] = array(
				'id'     => 'cron-overdue',
				'level'  => 'warning',
				'safety' => 'manual',
				/* translators: %s: count */
				'title'  => sprintf( _n( '%s scheduled event is overdue', '%s scheduled events are overdue', $r['overdue'], 'tablewright-database-manager' ), number_format_i18n( $r['overdue'] ) ),
				'detail' => __( 'WordPress cron may not be running. Check that the site gets visits or that a real cron job calls wp-cron.php.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		$d = Events::preview();
		if ( $d['count'] > 0 ) {
			$items[] = array(
				'id'     => 'cron-duplicates',
				'level'  => 'recommended',
				'safety' => 'safe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Duplicate recurring events: %s', 'tablewright-database-manager' ), number_format_i18n( $d['count'] ) ),
				'detail' => __( 'Extra copies of the same job. They go to the trash and the soonest copy stays.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		return $items;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		if ( ! Events::available() ) {
			return array();
		}
		$r = Events::report();
		if ( 0 === $r['events'] ) {
			return array();
		}
		return array(
			array(
				'label' => __( 'Cron events', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: events 2: hooks 3: size of the option 4: overdue */ __( '%1$s events for %2$s hooks, option %3$s, %4$s overdue', 'tablewright-database-manager' ), number_format_i18n( $r['events'] ), number_format_i18n( $r['hooks'] ), (string) size_format( $r['bytes'], 1 ), number_format_i18n( $r['overdue'] ) ),
			),
		);
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Moves the extra copies. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_cron' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'dupes' === $do ) {
			$r = Events::apply( $expected );
			if ( $r['ok'] ) {
				AdminPage::redirect( 'cron_done' );
			}
			AdminPage::redirect( 'changed' === ( $r['reason'] ?? '' ) ? 'cron_changed' : 'cron_failed' );
		}
		AdminPage::redirect( 'not_allowed' );
	}

	/** The admin section. Everything is escaped. Hook names, counts and times only. */
	public static function draw(): void {
		echo '<h2>' . esc_html__( 'Scheduled events (cron)', 'tablewright-database-manager' ) . '</h2>';
		if ( ! Events::available() ) {
			echo '<p>' . esc_html__( 'This WordPress does not offer the cron functions this section needs.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		$r = Events::report();
		echo '<p>' . esc_html__( 'WordPress keeps every scheduled event in one option called cron, and that option is loaded on every request. A plugin that schedules its job on each page load without checking can add thousands of copies and slow the whole site. Event arguments are never shown here.', 'tablewright-database-manager' ) . '</p>';
		if ( 0 === $r['events'] ) {
			echo '<p>' . esc_html__( 'Nothing is scheduled.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html( sprintf( /* translators: 1: size 2: events 3: hooks 4: recurring 5: single 6: overdue */ __( 'The option is %1$s. It holds %2$s events for %3$s hooks (%4$s recurring, %5$s single), and %6$s are more than an hour overdue.', 'tablewright-database-manager' ), (string) size_format( $r['bytes'], 1 ), number_format_i18n( $r['events'] ), number_format_i18n( $r['hooks'] ), number_format_i18n( $r['recurring'] ), number_format_i18n( $r['single'] ), number_format_i18n( $r['overdue'] ) ) ) . '</p>';
		if ( $r['disabled'] ) {
			echo '<p class="description">' . esc_html__( 'WP-Cron is switched off on this site (DISABLE_WP_CRON), so events only run when a real cron job calls it. If that job is missing, events pile up overdue.', 'tablewright-database-manager' ) . '</p>';
		} elseif ( $r['overdue'] > 0 && $r['overdue'] >= max( 10, intdiv( $r['events'], 4 ) ) ) {
			echo '<p class="description">' . esc_html__( 'A lot of events are overdue. WP-Cron may not be running, which also stops the cleanups that WordPress does on its own.', 'tablewright-database-manager' ) . '</p>';
		}
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Hook', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Events', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Kind', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Next', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Handler on this page', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $r['top'] as $t ) {
			echo '<tr><td><code>' . esc_html( $t['hook'] ) . '</code></td><td>' . esc_html( number_format_i18n( $t['events'] ) ) . '</td><td>' . esc_html( $t['recurring'] ? __( 'Recurring', 'tablewright-database-manager' ) : __( 'Single', 'tablewright-database-manager' ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', $t['next'] ) ) . '</td><td>' . esc_html( $t['handler'] ? __( 'Yes', 'tablewright-database-manager' ) : __( 'None found', 'tablewright-database-manager' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html__( 'Many plugins only add their handler while cron runs or on the front end, so "None found" is information, not a reason to remove anything.', 'tablewright-database-manager' ) . '</p>';

		$p = Events::preview();
		echo '<h3>' . esc_html__( 'Duplicate recurring events', 'tablewright-database-manager' ) . '</h3>';
		if ( 0 === $p['count'] ) {
			echo '<p>' . esc_html__( 'No recurring event is scheduled more than once.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		$names = array();
		foreach ( $p['top'] as $t ) {
			$names[] = $t['hook'] . ' (' . number_format_i18n( $t['count'] ) . ')';
		}
		echo '<p>' . esc_html( sprintf( /* translators: 1: number of events 2: number of hooks 3: biggest hooks */ __( '%1$s extra copies of recurring events, for %2$s hooks: %3$s. A copy counts only when it has the same hook, the same arguments, the same schedule and the same interval as another. The one due soonest stays. Single events are never touched.', 'tablewright-database-manager' ), number_format_i18n( $p['count'] ), number_format_i18n( $p['hooks'] ), implode( ', ', $names ) ) ) . '</p>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %s: events per click */ __( 'They go to this plugin\'s trash first, so you can restore them. Up to %s move per click.', 'tablewright-database-manager' ), number_format_i18n( Rules::PER_CLICK ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_cron' );
		echo '<input type="hidden" name="action" value="tablewright_dm_cron"><input type="hidden" name="do" value="dupes"><input type="hidden" name="expected" value="' . (int) $p['count'] . '">';
		echo '<button type="submit" class="button">' . esc_html( sprintf( /* translators: %s: number of events */ __( 'Move %s duplicate events to the trash', 'tablewright-database-manager' ), number_format_i18n( $p['count'] ) ) ) . '</button></form>';
	}
}
