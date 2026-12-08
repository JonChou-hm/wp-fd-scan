<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Posts;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Modules\Module;

/**
 * Auto-drafts and trashed posts: how many there are, and a way to delete the old ones for good.
 * Drafts, pending, private, scheduled and published posts are never offered.
 */
final class Posts implements Module {
	public function id(): string {
		return 'posts';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_posts', array( self::class, 'handle' ) );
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
		$t     = PostCleaner::totals();
		if ( $t['ready'] > 0 ) {
			$items[] = array(
				'id'     => 'posts',
				'level'  => 'optional',
				'safety' => 'unsafe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Old auto-drafts and trashed posts: %s', 'tablewright-database-manager' ), number_format_i18n( $t['ready'] ) ),
				'detail' => __( 'Deleting them removes their revisions and meta too, and can not be undone.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		return $items;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$t = PostCleaner::totals();
		if ( 0 === $t['draft'] + $t['trash'] ) {
			return array();
		}
		return array(
			array(
				'label' => __( 'Auto-drafts and trashed posts', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: auto-drafts 2: trashed posts 3: old enough to delete */ __( '%1$s auto-drafts, %2$s in the trash, %3$s old enough to delete', 'tablewright-database-manager' ), number_format_i18n( $t['draft'] ), number_format_i18n( $t['trash'] ), number_format_i18n( $t['ready'] ) ),
			),
		);
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Saves the ages, or deletes. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_posts' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$typed    = isset( $_POST['typed'] ) ? sanitize_text_field( wp_unslash( $_POST['typed'] ) ) : '';
		$in       = array(
			'draft' => isset( $_POST['draft_days'] ) ? absint( wp_unslash( $_POST['draft_days'] ) ) : 0,
			'trash' => isset( $_POST['trash_days'] ) ? absint( wp_unslash( $_POST['trash_days'] ) ) : 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'save' === $do ) {
			PostCleaner::saveChoices( $in );
			AdminPage::redirect( 'posts_saved' );
		}
		if ( 'delete' === $do ) {
			if ( Rules::confirmWord() !== $typed ) {
				AdminPage::redirect( 'posts_confirm' );
			}
			AdminPage::redirect( PostCleaner::apply( $expected )['ok'] ? 'posts_done' : 'posts_changed' );
		}
		AdminPage::redirect( 'not_allowed' );
	}

	/** The admin section. Everything is escaped. Counts, dates and sizes only: never a title, an author or any content. */
	public static function draw(): void {
		$c = PostCleaner::choices();
		echo '<h2>' . esc_html__( 'Auto-drafts and trashed posts', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'WordPress deletes auto-drafts after a week and empties the trash after 30 days, unless that is switched off or the site cron is not running. This section deletes the old ones for good, with their revisions, meta and comments. Drafts, pending, private, scheduled and published posts are never offered, and neither are media files, orders or the front, posts and privacy pages.', 'tablewright-database-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_posts' );
		echo '<input type="hidden" name="action" value="tablewright_dm_posts"><input type="hidden" name="do" value="save"><table class="form-table" role="presentation"><tbody>';
		$labels = array(
			'draft' => __( 'Auto-drafts older than', 'tablewright-database-manager' ),
			'trash' => __( 'Trashed posts older than', 'tablewright-database-manager' ),
		);
		foreach ( Rules::KINDS as $kind => $k ) {
			echo '<tr><th scope="row"><label for="tablewright-p-' . esc_attr( $kind ) . '">' . esc_html( $labels[ $kind ] ) . '</label></th><td><input type="number" id="tablewright-p-' . esc_attr( $kind ) . '" name="' . esc_attr( $kind ) . '_days" min="' . (int) $k['min'] . '" max="' . (int) Rules::MAX_DAYS . '" value="' . (int) $c[ $kind ] . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . ' <span class="description">' . esc_html( sprintf( /* translators: %d: minimum days */ __( '(at least %d)', 'tablewright-database-manager' ), $k['min'] ) ) . '</span></td></tr>';
		}
		echo '</tbody></table><p><button type="submit" class="button">' . esc_html__( 'Save and show preview', 'tablewright-database-manager' ) . '</button></p></form>';

		$p = PostCleaner::preview();
		if ( 0 === $p['total'] ) {
			echo '<p>' . esc_html__( 'Nothing matches right now.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kind', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Posts', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Last changed between', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $p['kinds'] as $kind => $row ) {
			if ( 0 === $row['count'] ) {
				continue;
			}
			$by = array();
			foreach ( $row['types'] as $type => $n ) {
				$by[] = $type . ' ' . number_format_i18n( $n );
			}
			echo '<tr><td>' . esc_html( 'draft' === $kind ? __( 'Auto-drafts', 'tablewright-database-manager' ) : __( 'Trash', 'tablewright-database-manager' ) ) . ' (' . esc_html( sprintf( /* translators: %d: days */ __( 'over %d days', 'tablewright-database-manager' ), $row['days'] ) ) . ')</td><td>' . esc_html( number_format_i18n( $row['count'] ) ) . ' <span class="description">(' . esc_html( implode( ', ', $by ) ) . ')</span></td><td>' . esc_html( $row['oldest'] . ' - ' . $row['newest'] ) . '</td><td>' . esc_html( size_format( $row['bytes'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %d: posts per click */ __( 'Deleting can not be undone. Up to %d posts go per click, with their revisions, meta, term links and comments. Child pages move up a level, the way WordPress does it. Titles and text are not shown here on purpose.', 'tablewright-database-manager' ), Rules::PER_CLICK ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_posts' );
		echo '<input type="hidden" name="action" value="tablewright_dm_posts"><input type="hidden" name="do" value="delete"><input type="hidden" name="expected" value="' . (int) $p['total'] . '">';
		echo '<label><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'tablewright-database-manager' ), Rules::confirmWord() ) ) . '</span><input type="text" name="typed" autocomplete="off" placeholder="' . esc_attr( Rules::confirmWord() ) . '" style="width:8em"></label> ';
		echo '<button type="submit" class="button">' . esc_html( sprintf( /* translators: %s: number of posts */ __( 'Delete %s posts for good', 'tablewright-database-manager' ), number_format_i18n( $p['total'] ) ) ) . '</button></form>';
	}
}
