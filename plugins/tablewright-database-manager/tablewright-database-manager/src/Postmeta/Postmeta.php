<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Postmeta;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\MetaKeys\Meta;
use Tablewright\DatabaseManager\Modules\Module;

/** Stale edit locks and exact duplicate post meta. Everything that moves goes to the plugin trash and can be restored. */
final class Postmeta implements Module {
	public function id(): string {
		return 'postmeta';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_postmeta', array( self::class, 'handle' ) );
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
		$t     = Locks::totals();
		if ( $t['count'] > 0 ) {
			$items[] = array(
				'id'     => 'edit-locks',
				'level'  => 'recommended',
				'safety' => 'safe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Stale edit locks: %s', 'tablewright-database-manager' ), number_format_i18n( $t['count'] ) ),
				'detail' => __( 'Rows WordPress writes when someone opens the editor and never removes. They go to the trash, so you can restore them.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		return $items;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$t = Locks::totals();
		if ( 0 === $t['total'] ) {
			return array();
		}
		return array(
			array(
				'label' => __( 'Edit locks', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: all edit locks 2: old enough to move */ __( '%1$s, %2$s old enough to move', 'tablewright-database-manager' ), number_format_i18n( $t['total'] ), number_format_i18n( $t['count'] ) ),
			),
		);
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Saves the age, moves locks, checks a key, or moves duplicates. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_postmeta' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$days     = isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 0;
		$key      = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		switch ( $do ) {
			case 'locks_save':
				Locks::saveDays( $days );
				AdminPage::redirect( 'postmeta_locks_saved' );
				break;
			case 'locks_move':
				AdminPage::redirect( Locks::apply( $expected )['ok'] ? 'postmeta_locks_done' : 'postmeta_changed' );
				break;
			case 'dupes_check':
			case 'dupes_move':
				if ( ! in_array( $key, Dupes::candidates(), true ) ) {
					AdminPage::redirect( 'postmeta_invalid' );
				}
				if ( 'dupes_check' === $do ) {
					Dupes::check( $key );
					AdminPage::redirect( 'postmeta_checked' );
				}
				$r = Dupes::apply( $key, $expected );
				AdminPage::redirect( $r['ok'] ? 'postmeta_dupes_done' : ( 'toobig' === ( $r['reason'] ?? '' ) ? 'postmeta_toobig' : ( 'trash_failed' === ( $r['reason'] ?? '' ) ? 'postmeta_trash_failed' : 'postmeta_changed' ) ) );
				break;
		}
		AdminPage::redirect( 'not_allowed' );
	}

	private static function form( string $step, array $fields, string $label ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 4px 2px 0">';
		wp_nonce_field( 'tablewright_dm_postmeta' );
		echo '<input type="hidden" name="action" value="tablewright_dm_postmeta"><input type="hidden" name="do" value="' . esc_attr( $step ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
	}

	/** The admin section. Everything is escaped. Key names, counts and sizes only: never a value or a user. */
	public static function draw(): void {
		echo '<h2>' . esc_html__( 'Edit locks and duplicate meta', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Everything here moves to this plugin\'s trash first, so you can restore it.', 'tablewright-database-manager' ) . '</p>';

		$days = Locks::days();
		$p    = Locks::preview();
		echo '<h3>' . esc_html__( 'Stale edit locks', 'tablewright-database-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'WordPress writes a small "edit lock" row whenever someone opens a post in the editor, treats it as expired after a couple of minutes, and never removes it. Old ones are dead weight. The row that says who edited last is never touched.', 'tablewright-database-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_postmeta' );
		echo '<input type="hidden" name="action" value="tablewright_dm_postmeta"><input type="hidden" name="do" value="locks_save"><p><label for="tablewright-lock-days">' . esc_html__( 'Only locks older than', 'tablewright-database-manager' ) . '</label> <input type="number" id="tablewright-lock-days" name="days" min="' . (int) Rules::LOCK_MIN_DAYS . '" max="' . (int) Rules::MAX_DAYS . '" value="' . (int) $days . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . ' <span class="description">' . esc_html( sprintf( /* translators: %d: minimum days */ __( '(at least %d)', 'tablewright-database-manager' ), Rules::LOCK_MIN_DAYS ) ) . '</span> <button type="submit" class="button">' . esc_html__( 'Save and show preview', 'tablewright-database-manager' ) . '</button></p></form>';
		if ( 0 === $p['count'] ) {
			echo '<p>' . esc_html__( 'No edit locks are old enough.', 'tablewright-database-manager' ) . '</p>';
		} else {
			echo '<p>' . esc_html( sprintf( /* translators: 1: number of locks 2: date 3: rows per click */ __( '%1$s edit locks are older than that, the oldest from %2$s. Up to %3$s move per click.', 'tablewright-database-manager' ), number_format_i18n( $p['count'] ), $p['oldest'], number_format_i18n( Rules::LOCK_PER_CLICK ) ) ) . '</p>';
			self::form( 'locks_move', array( 'expected' => $p['count'] ), sprintf( /* translators: %s: number of locks */ __( 'Move %s edit locks to the trash', 'tablewright-database-manager' ), number_format_i18n( $p['count'] ) ) );
		}

		echo '<h3>' . esc_html__( 'Duplicate post meta', 'tablewright-database-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'Importers and buggy plugins sometimes write the same row twice: the same post, the same key and exactly the same value. Pick a key (a star means a group of keys that share a start, each compared on its own) and check it. Only exact copies count (a different value, a different post or even a different capital letter does not), and the oldest row stays. Some plugins keep a list as repeated rows, so nothing moves until you click on that key. Values are never shown.', 'tablewright-database-manager' ) . '</p>';
		$keys = Dupes::candidates();
		if ( ! $keys ) {
			echo '<p>' . esc_html__( 'Run a scan to see the biggest post meta keys.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		$byKey = array();
		foreach ( (array) ( Meta::data()['post']['rows'] ?? array() ) as $r ) {
			$byKey[ (string) $r['prefix'] . ( ! empty( $r['grouped'] ) ? '*' : '' ) ] = $r;
		}
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Key', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Rows', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Belongs to', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Duplicates', 'tablewright-database-manager' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $keys as $key ) {
			$r     = $byKey[ $key ] ?? array();
			$owner = (array) ( $r['owner'] ?? array() );
			$who   = (string) ( $owner['label'] ?? ( $owner['slug'] ?? '' ) );
			$c     = Dupes::cached( $key );
			echo '<tr><td><code>' . esc_html( $key ) . '</code></td><td>' . esc_html( number_format_i18n( (int) ( $r['rows'] ?? 0 ) ) ) . '</td><td>' . esc_html( '' !== $who ? $who : __( 'Unknown', 'tablewright-database-manager' ) ) . '</td><td>';
			if ( null === $c ) {
				echo esc_html__( 'Not checked', 'tablewright-database-manager' );
			} elseif ( ! $c['complete'] ) {
				echo esc_html( sprintf( /* translators: 1: number found so far 2: command */ __( '%1$s so far. Too many rows to finish here, use: %2$s', 'tablewright-database-manager' ), number_format_i18n( $c['count'] ), 'wp tablewright dupes --key=' . $key ) );
			} else {
				echo esc_html( number_format_i18n( $c['count'] ) );
			}
			echo '</td><td>';
			self::form( 'dupes_check', array( 'key' => $key ), __( 'Check', 'tablewright-database-manager' ) );
			if ( null !== $c && $c['complete'] && $c['count'] > 0 ) {
				self::form(
					'dupes_move',
					array(
						'key'      => $key,
						'expected' => $c['count'],
					),
					sprintf( /* translators: 1: number of rows */ __( 'Move %1$s duplicates to the trash', 'tablewright-database-manager' ), number_format_i18n( min( $c['count'], Rules::DUPE_PER_CLICK ) ) )
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %s: rows per click */ __( 'Up to %s rows move per click, or as many as your database can copy to the trash in one go. A row with a value too big for that is left out of the count. A check is remembered for ten minutes.', 'tablewright-database-manager' ), number_format_i18n( Rules::DUPE_PER_CLICK ) ) ) . '</p>';
	}
}
