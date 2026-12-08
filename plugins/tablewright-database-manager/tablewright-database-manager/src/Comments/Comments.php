<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Comments;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Modules\Module;

/**
 * Spam and trashed comments: how many there are, and a way to delete the old ones for good.
 * Approved, pending and held comments are never offered.
 */
final class Comments implements Module {
	public function id(): string {
		return 'comments';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_comments', array( self::class, 'handle' ) );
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
		$t     = CommentCleaner::totals();
		if ( $t['ready'] > 0 ) {
			$items[] = array(
				'id'     => 'comments',
				'level'  => 'optional',
				'safety' => 'unsafe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Old spam and trashed comments: %s', 'tablewright-database-manager' ), number_format_i18n( $t['ready'] ) ),
				'detail' => __( 'Deleting them can not be undone. Approved and held comments are never offered.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		return $items;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$t = CommentCleaner::totals();
		if ( 0 === $t['spam'] + $t['trash'] ) {
			return array();
		}
		return array(
			array(
				'label' => __( 'Spam and trashed comments', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: spam 2: trashed 3: old enough to delete */ __( '%1$s spam, %2$s in the trash, %3$s old enough to delete', 'tablewright-database-manager' ), number_format_i18n( $t['spam'] ), number_format_i18n( $t['trash'] ), number_format_i18n( $t['ready'] ) ),
			),
		);
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Saves the ages, or deletes. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_comments' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$typed    = isset( $_POST['typed'] ) ? sanitize_text_field( wp_unslash( $_POST['typed'] ) ) : '';
		$autoOn   = isset( $_POST['auto_on'] );
		$in       = array(
			'spam'  => isset( $_POST['spam_days'] ) ? absint( wp_unslash( $_POST['spam_days'] ) ) : 0,
			'trash' => isset( $_POST['trash_days'] ) ? absint( wp_unslash( $_POST['trash_days'] ) ) : 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'auto' === $do ) {
			AutoComments::runner()->save( $autoOn );
			AdminPage::redirect( 'comments_auto_saved' );
		}
		if ( 'save' === $do ) {
			CommentCleaner::saveChoices( $in );
			AdminPage::redirect( 'comments_saved' );
		}
		if ( 'delete' === $do ) {
			if ( Rules::confirmWord() !== $typed ) {
				AdminPage::redirect( 'comments_confirm' );
			}
			AdminPage::redirect( CommentCleaner::apply( $expected )['ok'] ? 'comments_done' : 'comments_changed' );
		}
		AdminPage::redirect( 'not_allowed' );
	}

	/** The admin section. Everything is escaped. Counts and dates only: never an author, an address or any text. */
	public static function draw(): void {
		$c = CommentCleaner::choices();
		echo '<h2>' . esc_html__( 'Spam and trashed comments', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'WordPress empties spam and the comment trash on its own, unless that is switched off or the site cron is not running. This section deletes the old ones for good. Approved, pending and held comments are never offered. A comment is timed from the day it was marked as spam or trashed, so one you trashed a minute ago is not offered.', 'tablewright-database-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_comments' );
		echo '<input type="hidden" name="action" value="tablewright_dm_comments"><input type="hidden" name="do" value="save"><table class="form-table" role="presentation"><tbody>';
		$labels = array(
			'spam'  => __( 'Spam older than', 'tablewright-database-manager' ),
			'trash' => __( 'Trashed comments older than', 'tablewright-database-manager' ),
		);
		foreach ( Rules::KINDS as $kind => $k ) {
			echo '<tr><th scope="row"><label for="tablewright-c-' . esc_attr( $kind ) . '">' . esc_html( $labels[ $kind ] ) . '</label></th><td><input type="number" id="tablewright-c-' . esc_attr( $kind ) . '" name="' . esc_attr( $kind ) . '_days" min="' . (int) $k['min'] . '" max="' . (int) Rules::MAX_DAYS . '" value="' . (int) $c[ $kind ] . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . ' <span class="description">' . esc_html( sprintf( /* translators: %d: minimum days */ __( '(at least %d)', 'tablewright-database-manager' ), $k['min'] ) ) . '</span></td></tr>';
		}
		echo '</tbody></table><p><button type="submit" class="button">' . esc_html__( 'Save and show preview', 'tablewright-database-manager' ) . '</button></p></form>';

		AutoComments::runner()->draw(
			'tablewright_dm_comments',
			__( 'Delete by itself each day', 'tablewright-database-manager' ),
			__( 'Delete old spam and trashed comments for good once a day', 'tablewright-database-manager' ),
			sprintf( /* translators: %d: comments per run */ __( 'Off by default. It deletes for good, and can not be undone, so only turn it on if you are happy with the ages above. It uses the same ages and rules as the button, so approved, pending and held comments are left alone. It deletes at most %d a day, and stops and tells you if the number looks unusual.', 'tablewright-database-manager' ), Rules::PER_CLICK ),
			/* translators: 1: date and time 2: comments deleted 3: total deleted */ __( 'Last automatic run %1$s: %2$s comments deleted. %3$s deleted automatically so far.', 'tablewright-database-manager' ),
			/* translators: %s: number of comments */ __( 'The automatic run is holding back: %s comments is more than the safety limit allows. Check the preview below and delete them by hand.', 'tablewright-database-manager' )
		);

		$p = CommentCleaner::preview();
		if ( 0 === $p['total'] ) {
			echo '<p>' . esc_html__( 'Nothing matches right now.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kind', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Comments', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Written between', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $p['kinds'] as $kind => $row ) {
			echo '<tr><td>' . esc_html( 'spam' === $kind ? __( 'Spam', 'tablewright-database-manager' ) : __( 'Trash', 'tablewright-database-manager' ) ) . ' (' . esc_html( sprintf( /* translators: %d: days */ __( 'over %d days', 'tablewright-database-manager' ), $row['days'] ) ) . ')</td><td>' . esc_html( number_format_i18n( $row['count'] ) ) . '</td><td>' . esc_html( $row['count'] > 0 ? $row['oldest'] . ' - ' . $row['newest'] : '-' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %d: comments per click */ __( 'Deleting can not be undone. Up to %d comments go per click, with their comment meta. Replies are moved up a level, the way WordPress does it. Only ordinary comments, pingbacks, trackbacks and reviews are touched.', 'tablewright-database-manager' ), Rules::PER_CLICK ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_comments' );
		echo '<input type="hidden" name="action" value="tablewright_dm_comments"><input type="hidden" name="do" value="delete"><input type="hidden" name="expected" value="' . (int) $p['total'] . '">';
		echo '<label><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'tablewright-database-manager' ), Rules::confirmWord() ) ) . '</span><input type="text" name="typed" autocomplete="off" placeholder="' . esc_attr( Rules::confirmWord() ) . '" style="width:8em"></label> ';
		echo '<button type="submit" class="button">' . esc_html( sprintf( /* translators: %s: number of comments */ __( 'Delete %s comments for good', 'tablewright-database-manager' ), number_format_i18n( $p['total'] ) ) ) . '</button></form>';
	}
}
