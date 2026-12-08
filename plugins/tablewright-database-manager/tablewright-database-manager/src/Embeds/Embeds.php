<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Embeds;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\Modules\Module;

/**
 * The oEmbed cache and term relationships that point at posts that are gone. Counts and sizes only.
 */
final class Embeds implements Module {
	public const OPTION_DAYS = 'tablewright_dm_embeds_days';
	public const CACHE       = 'tablewright_dm_embeds_stats';

	public function id(): string {
		return 'embeds';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_embeds', array( self::class, 'handle' ) );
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
		$d     = self::collect();
		if ( $d['ready'] > 0 ) {
			$items[] = array(
				'id'     => 'oembed',
				'level'  => 'optional',
				'safety' => 'safe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Old oEmbed cache entries: %s', 'tablewright-database-manager' ), number_format_i18n( $d['ready'] ) ),
				'detail' => __( 'WordPress rebuilds them when the page is viewed. They go to the trash, so you can restore them.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		if ( $d['terms'] > 0 ) {
			$items[] = array(
				'id'     => 'orphan-terms',
				'level'  => 'optional',
				'safety' => 'unsafe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Term relationships without a post: %s', 'tablewright-database-manager' ), number_format_i18n( $d['terms'] ) ),
				'detail' => __( 'Links from a category or tag to a post that is gone. Deleting them can not be undone.', 'tablewright-database-manager' ),
				'page'   => 'cleanup',
			);
		}
		return $items;
	}

	public static function days(): int {
		return Keys::days( (int) get_option( self::OPTION_DAYS, Keys::MIN_DAYS ) );
	}

	/**
	 * Cached for ten minutes: the counts scan post meta and term relationships.
	 *
	 * @return array{cache:array{entries:int,bytes:int},ready:int,posts:array{entries:int,bytes:int},terms:int}
	 */
	public static function collect( bool $fresh = false ): array {
		$cached = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['cache'], $cached['ready'], $cached['posts'], $cached['terms'] ) ) {
			return $cached;
		}
		$d    = self::days();
		$data = array(
			'cache' => EmbedCleaner::totalMeta(),
			'ready' => EmbedCleaner::previewMeta( $d )['entries'],
			'posts' => EmbedCleaner::totalPosts(),
			'terms' => TermCleaner::preview()['rows'],
		);
		set_transient( self::CACHE, $data, 10 * MINUTE_IN_SECONDS );
		return $data;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$d    = self::collect();
		$rows = array();
		if ( $d['cache']['entries'] > 0 || $d['posts']['entries'] > 0 ) {
			$rows[] = array(
				'label' => __( 'oEmbed cache', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: entries 2: size 3: cache posts 4: entries old enough */ __( '%1$s entries in post meta (%2$s), %3$s cache posts, %4$s meta entries old enough to clear', 'tablewright-database-manager' ), number_format_i18n( $d['cache']['entries'] ), (string) size_format( $d['cache']['bytes'] + $d['posts']['bytes'], 1 ), number_format_i18n( $d['posts']['entries'] ), number_format_i18n( $d['ready'] ) ),
			);
		}
		if ( $d['terms'] > 0 ) {
			$rows[] = array(
				'label' => __( 'Term relationships without a post', 'tablewright-database-manager' ),
				'value' => number_format_i18n( $d['terms'] ),
			);
		}
		return $rows;
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Saves the age, or does one step. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_embeds' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$typed    = isset( $_POST['typed'] ) ? sanitize_text_field( wp_unslash( $_POST['typed'] ) ) : '';
		$days     = isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 0;
		$autoOn   = isset( $_POST['auto_on'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$code = 'not_allowed';
		switch ( $do ) {
			case 'save':
				update_option( self::OPTION_DAYS, Keys::days( $days ), false );
				$code = 'embeds_saved';
				break;
			case 'auto':
				AutoEmbeds::runner()->save( $autoOn );
				$code = 'embeds_auto_saved';
				break;
			case 'cache':
				$code = EmbedCleaner::trashMeta( $expected, self::days() )['ok'] ? 'embeds_done' : 'embeds_changed';
				break;
			case 'posts':
				if ( 'DELETE' !== $typed ) {
					AdminPage::redirect( 'embeds_confirm' );
				}
				$code = EmbedCleaner::deletePosts( $expected, self::days() )['ok'] ? 'embeds_done' : 'embeds_changed';
				break;
			case 'terms':
				$code = TermCleaner::apply( $expected )['ok'] ? 'embeds_done' : 'embeds_changed';
				break;
		}
		delete_transient( self::CACHE );
		AdminPage::redirect( $code );
	}

	private static function form( string $step, int $expected, string $label, string $typedWord = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 0">';
		wp_nonce_field( 'tablewright_dm_embeds' );
		echo '<input type="hidden" name="action" value="tablewright_dm_embeds"><input type="hidden" name="do" value="' . esc_attr( $step ) . '"><input type="hidden" name="expected" value="' . (int) $expected . '">';
		if ( '' !== $typedWord ) {
			echo '<label><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'tablewright-database-manager' ), $typedWord ) ) . '</span><input type="text" name="typed" autocomplete="off" placeholder="' . esc_attr( $typedWord ) . '" style="width:8em"></label> ';
		}
		echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
	}

	/** The admin section. Everything is escaped. Counts and sizes only. */
	public static function draw(): void {
		$days = self::days();
		echo '<h2>' . esc_html__( 'oEmbed cache and orphan terms', 'tablewright-database-manager' ) . '</h2>';
		echo '<h3>' . esc_html__( 'oEmbed cache', 'tablewright-database-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'WordPress keeps the result of an embed (a video, a tweet, a map) so it does not have to ask the other site every time. It rebuilds the cache when the page is viewed. One risk: if the original is gone, such as a deleted video, the embed can not be rebuilt and shows a plain link. Cache moved to this plugin\'s trash can be restored.', 'tablewright-database-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_embeds' );
		echo '<input type="hidden" name="action" value="tablewright_dm_embeds"><input type="hidden" name="do" value="save"><p><label for="tablewright-embed-days">' . esc_html__( 'Only entries older than', 'tablewright-database-manager' ) . '</label> <input type="number" id="tablewright-embed-days" name="days" min="' . (int) Keys::MIN_DAYS . '" max="' . (int) Keys::MAX_DAYS . '" value="' . (int) $days . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . ' <span class="description">' . esc_html( sprintf( /* translators: %d: minimum days */ __( '(at least %d)', 'tablewright-database-manager' ), Keys::MIN_DAYS ) ) . '</span> <button type="submit" class="button">' . esc_html__( 'Save and show preview', 'tablewright-database-manager' ) . '</button></p></form>';
		AutoEmbeds::runner()->draw(
			'tablewright_dm_embeds',
			__( 'Clear the cache by itself each day', 'tablewright-database-manager' ),
			__( 'Move old oEmbed cache to this plugin\'s trash once a day', 'tablewright-database-manager' ),
			sprintf( /* translators: %d: entries per run */ __( 'Off by default. It only moves cache entries to the trash, where you can restore them. It never deletes cache posts or term rows. It moves at most %d a day, and stops and tells you if the number looks unusual.', 'tablewright-database-manager' ), EmbedCleaner::PER_CLICK ),
			/* translators: 1: date and time 2: entries moved 3: total moved */ __( 'Last automatic run %1$s: %2$s cache entries moved. %3$s moved automatically so far.', 'tablewright-database-manager' ),
			/* translators: %s: number of cache entries */ __( 'The automatic run is holding back: %s cache entries is more than the safety limit allows. Check the preview below and clear them by hand.', 'tablewright-database-manager' )
		);
		$meta  = EmbedCleaner::previewMeta( $days );
		$posts = EmbedCleaner::previewPosts( $days );
		if ( 0 === $meta['entries'] && 0 === $posts['entries'] ) {
			echo '<p>' . esc_html__( 'No cache entries are old enough.', 'tablewright-database-manager' ) . '</p>';
		}
		if ( $meta['entries'] > 0 ) {
			echo '<p>' . esc_html( sprintf( /* translators: 1: entries 2: size 3: per click */ __( '%1$s cache entries in post meta (%2$s of embed code). Up to %3$d go per click.', 'tablewright-database-manager' ), number_format_i18n( $meta['entries'] ), (string) size_format( $meta['bytes'], 1 ), EmbedCleaner::PER_CLICK ) ) . '</p>';
			self::form( 'cache', $meta['entries'], sprintf( /* translators: %s: number of entries */ __( 'Move %s cache entries to the trash', 'tablewright-database-manager' ), number_format_i18n( $meta['entries'] ) ) );
		}
		if ( $posts['entries'] > 0 ) {
			echo '<p>' . esc_html( sprintf( /* translators: 1: entries 2: size 3: per click */ __( '%1$s cache posts (%2$s). These are deleted for good and can not be restored. Up to %3$d go per click.', 'tablewright-database-manager' ), number_format_i18n( $posts['entries'] ), (string) size_format( $posts['bytes'], 1 ), EmbedCleaner::PER_CLICK ) ) . '</p>';
			self::form( 'posts', $posts['entries'], sprintf( /* translators: %s: number of posts */ __( 'Delete %s cache posts for good', 'tablewright-database-manager' ), number_format_i18n( $posts['entries'] ) ), 'DELETE' );
		}
		$t = TermCleaner::preview();
		echo '<h3>' . esc_html__( 'Term relationships without a post', 'tablewright-database-manager' ) . '</h3>';
		if ( 0 === $t['rows'] ) {
			echo '<p>' . esc_html__( 'None found.', 'tablewright-database-manager' ) . '</p>';
		} else {
			echo '<p>' . esc_html( sprintf( /* translators: 1: rows 2: terms 3: per click */ __( '%1$s rows link a category, tag or other term to a post that no longer exists. WordPress will recount %2$s terms afterwards. Only taxonomies that belong to posts are checked. Up to %3$s rows go per click.', 'tablewright-database-manager' ), number_format_i18n( $t['rows'] ), number_format_i18n( $t['terms'] ), number_format_i18n( TermCleaner::PER_CLICK ) ) ) . '</p>';
			self::form( 'terms', $t['rows'], sprintf( /* translators: %s: number of rows */ __( 'Delete %s rows', 'tablewright-database-manager' ), number_format_i18n( $t['rows'] ) ) );
		}
	}
}
