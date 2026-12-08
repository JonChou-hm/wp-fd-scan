<?php
/**
 * Scheduled duplicate-post scan report.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DuplicatePosts;

use WordTenance\AllInOneUtilities\Admin\Screens\ToolsScreen;
use WordTenance\AllInOneUtilities\Emails\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sent after a scheduled scan finds (report-only mode) or removes
 * duplicates. Off by default; the recipient is editable in its panel.
 */
final class DuplicatePostsReportEmail extends Email {

	public const ID = 'duplicate_posts_report';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Scheduled Scan Report', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recipient_label(): string {
		return __( 'The addresses you choose', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'After a scheduled scan finds or removes duplicates', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function enabled_by_default(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_recipient_field(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_subject(): string {
		return __( '[{site_name}] {summary}', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "The scheduled duplicate-post scan on {site_name} has finished: {summary}.\n\n{post_list}", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name'  => __( 'Site name', 'all-in-one-utilities' ),
			'summary'    => __( 'What happened, e.g. "3 duplicate(s) removed"', 'all-in-one-utilities' ),
			'count'      => __( 'Number of duplicates', 'all-in-one-utilities' ),
			'post_list'  => __( 'List of each duplicate and the post that was kept, with links, followed by a link to review them', 'all-in-one-utilities' ),
			'review_url' => __( 'Address of the Tools → Duplicate Posts page', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function html_variables(): array {
		return array( 'post_list' );
	}

	/**
	 * Nothing to hook: the scheduled scan (`Feature`) sends it.
	 *
	 * @return void
	 */
	public function register(): void {}

	/**
	 * Send the report.
	 *
	 * @param array<int,array{id:int,org_id:int,title:string}> $pairs   Duplicates found/removed.
	 * @param bool                                             $deleted Whether this run removed them.
	 * @return bool
	 */
	public function send_report( array $pairs, bool $deleted ): bool {

		$count   = count( $pairs );
		$summary = $deleted
			/* translators: %d: number of duplicates */
			? sprintf( _n( '%d duplicate removed', '%d duplicates removed', $count, 'all-in-one-utilities' ), $count )
			/* translators: %d: number of duplicates */
			: sprintf( _n( '%d duplicate found (report only, nothing was deleted)', '%d duplicates found (report only, nothing was deleted)', $count, 'all-in-one-utilities' ), $count );

		$review_url = ToolsScreen::url( AdminPage::TAB );
		$items      = '';

		foreach ( $pairs as $pair ) {

			$id   = (int) $pair['id'];
			$kept = (int) $pair['org_id'];

			// A removed post is in the Trash, where its editor won't open:
			// link to that type's Trash list, where it can be restored.
			$dupe_url = $deleted
				? add_query_arg(
					array(
						'post_status' => 'trash',
						'post_type'   => get_post_type( $id ) ? get_post_type( $id ) : 'post',
					),
					admin_url( 'edit.php' )
				)
				: self::edit_url( $id );

			$items .= '<li>' . sprintf(
				/* translators: 1: linked post title, 2: duplicate post id, 3: linked kept post id */
				__( '%1$s (#%2$d) -- kept %3$s', 'all-in-one-utilities' ),
				'<a href="' . esc_url( $dupe_url ) . '">&ldquo;' . esc_html( (string) $pair['title'] ) . '&rdquo;</a>',
				$id,
				'<a href="' . esc_url( self::edit_url( $kept ) ) . '">#' . $kept . '</a>'
			) . '</li>';
		}

		$post_list = '';

		if ( '' !== $items ) {
			$post_list = '<ul>' . $items . '</ul><p><a href="' . esc_url( $review_url ) . '">' . esc_html(
				$deleted
					? __( 'See the activity log in Tools → Duplicate Posts', 'all-in-one-utilities' )
					: __( 'Review and remove them in Tools → Duplicate Posts', 'all-in-one-utilities' )
			) . '</a></p>';
		}

		return $this->send(
			$this->recipients(),
			array(
				'site_name'  => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
				'summary'    => $summary,
				'count'      => (string) $count,
				'post_list'  => $post_list,
				'review_url' => $review_url,
			),
			array( 'pairs' => $pairs )
		);
	}

	/**
	 * A post's edit screen. Built directly rather than with
	 * get_edit_post_link(), which returns nothing when there's no logged-in
	 * user -- as in the cron run that sends this email.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function edit_url( int $post_id ): string {
		return add_query_arg(
			array(
				'post'   => $post_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}
}
