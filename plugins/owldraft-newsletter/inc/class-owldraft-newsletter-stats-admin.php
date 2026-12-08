<?php
/**
 * Each post's email numbers, where posts are: an "Email" column in Posts,
 * and one page per post (the column's link) with the
 * numbers and, for admins, who got it and what happened.
 *
 * The numbers are Owldraft_Newsletter_Stats'. The editor's panel shows the same, short.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Stats_Admin {

	const SLUG = 'owldraft-newsletter-email';

	const COLUMN = 'owldraft_newsletter_email';

	/** @var array<int,array|null>|null Numbers for the posts on this list page. */
	private $page_numbers = null;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_filter( 'manage_post_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_post_posts_custom_column', array( $this, 'cell' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * A page with no menu entry of its own: it is reached from a post. It is
	 * filed under Posts (and its entry hidden) so Posts stays open while
	 * on it: WordPress resets a hidden page's parent after the parent_file
	 * filter has run.
	 */
	public function admin_menu() {
		add_submenu_page(
			'edit.php',
			__( 'Email results', 'owldraft-newsletter' ),
			__( 'Email results', 'owldraft-newsletter' ),
			'edit_posts',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/** @return string The results page of one post. */
	public static function url( $post_id, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'post' => (int) $post_id ), array_filter( $args ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * The menu entry is hidden on every screen; the posts list gets its
	 * column's styles, and this page its own.
	 */
	public function enqueue( $hook ) {
		wp_register_style( 'owldraft-newsletter-menu', false, array(), OWLDRAFT_NEWSLETTER_VERSION );
		wp_enqueue_style( 'owldraft-newsletter-menu' );
		wp_add_inline_style( 'owldraft-newsletter-menu', '#menu-posts li:has(> a[href$="page=' . self::SLUG . '"]) { display: none; }' );

		$screen = get_current_screen();

		if ( 'edit.php' === $hook && $screen && 'post' === $screen->post_type ) {
			wp_enqueue_style( 'owldraft-newsletter-posts-list', OWLDRAFT_NEWSLETTER_URL . 'assets/posts-list.css', array(), OWLDRAFT_NEWSLETTER_VERSION );
		}

		if ( 'posts_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'owldraft-newsletter-results', OWLDRAFT_NEWSLETTER_URL . 'assets/results.css', array(), OWLDRAFT_NEWSLETTER_VERSION );
		}
	}

	/* ---------------------------------------------------------------------
	 * Posts list.
	 * ------------------------------------------------------------------ */

	/** Before Date, after the comments bubble. */
	public function columns( $columns ) {
		$out = array();

		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out[ self::COLUMN ] = __( 'Email', 'owldraft-newsletter' );
			}
			$out[ $key ] = $label;
		}

		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Email', 'owldraft-newsletter' );
		}

		return $out;
	}

	/** @return array|null The numbers for a post on this list page, all asked in one query. */
	private function numbers( $post_id ) {
		global $wp_query;

		if ( null === $this->page_numbers ) {
			$ids                = $wp_query && $wp_query->posts ? wp_list_pluck( $wp_query->posts, 'ID' ) : array();
			$this->page_numbers = Owldraft_Newsletter_Stats::for_posts( $ids );
		}

		if ( ! array_key_exists( $post_id, $this->page_numbers ) ) {
			$this->page_numbers[ $post_id ] = Owldraft_Newsletter_Stats::for_post( $post_id );
		}

		return $this->page_numbers[ $post_id ];
	}

	/**
	 * "21 sent", then how it went: "95% delivered", and anything wrong.
	 * Not sent yet, or never: a dash.
	 */
	public function cell( $column, $post_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$sent = Owldraft_Newsletter_Send::record( $post_id );

		if ( ! $sent ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not emailed', 'owldraft-newsletter' ) . '</span>';
			return;
		}

		if ( 'sending' === $sent['status'] ) {
			echo esc_html__( 'Sending…', 'owldraft-newsletter' );
			return;
		}

		if ( 'failed' === $sent['status'] ) {
			echo '<span class="owldraft-newsletter-bad">' . esc_html__( 'Not sent', 'owldraft-newsletter' ) . '</span>';
			return;
		}

		$n = $this->numbers( $post_id );

		if ( ! $n ) {
			return;
		}

		printf(
			'<a href="%1$s" class="owldraft-newsletter-sent">%2$s</a>',
			esc_url( self::url( $post_id ) ),
			/* translators: %s: number of readers. */
			esc_html( sprintf( _n( '%s sent', '%s sent', $n['recipients'], 'owldraft-newsletter' ), number_format_i18n( $n['recipients'] ) ) )
		);

		echo '<span class="owldraft-newsletter-how">' . wp_kses_post( implode( ' · ', self::summary( $n ) ) ) . '</span>';
	}

	/**
	 * The short version: delivered, then only what went wrong. Shared with
	 * the editor's panel through Owldraft_Newsletter_Editor.
	 *
	 * @return string[] HTML pieces.
	 */
	public static function summary( array $n ) {
		$parts = array();

		if ( $n['silent'] ) {
			return array( esc_html__( 'No results', 'owldraft-newsletter' ) );
		}

		if ( $n['recipients'] && $n['waiting'] === $n['recipients'] ) {
			return array( esc_html__( 'Waiting for Resend…', 'owldraft-newsletter' ) );
		}

		/* translators: %s: percentage. */
		$parts[] = '<span>' . esc_html( sprintf( __( '%s delivered', 'owldraft-newsletter' ), Owldraft_Newsletter_Stats::percent( $n['rates']['delivered'] ) ) ) . '</span>';

		$bad = array(
			/* translators: %s: number of emails. */
			'bounced'      => _n_noop( '%s bounced', '%s bounced', 'owldraft-newsletter' ),
			/* translators: %s: number of emails. */
			'complained'   => _n_noop( '%s spam report', '%s spam reports', 'owldraft-newsletter' ),
			/* translators: %s: number of readers. */
			'unsubscribed' => _n_noop( '%s unsubscribed', '%s unsubscribed', 'owldraft-newsletter' ),
			/* translators: %s: number of emails. */
			'failed'       => _n_noop( '%s failed', '%s failed', 'owldraft-newsletter' ),
			/* translators: %s: number of emails. */
			'suppressed'   => _n_noop( '%s suppressed', '%s suppressed', 'owldraft-newsletter' ),
		);

		foreach ( $bad as $key => $label ) {
			if ( $n[ $key ] ) {
				$text    = esc_html( sprintf( translate_nooped_plural( $label, $n[ $key ], 'owldraft-newsletter' ), number_format_i18n( $n[ $key ] ) ) );
				$parts[] = ! empty( $n['warn'][ $key ] ) ? '<span class="owldraft-newsletter-bad">' . $text . '</span>' : '<span>' . $text . '</span>';
			}
		}

		return $parts;
	}

	public function row_action( $actions, $post ) {
		if ( 'post' === $post->post_type && current_user_can( 'edit_post', $post->ID ) && $this->numbers( $post->ID ) ) {
			$actions['owldraft_newsletter_email'] = '<a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Email results', 'owldraft-newsletter' ) . '</a>';
		}

		return $actions;
	}

	/* ---------------------------------------------------------------------
	 * One post's results.
	 * ------------------------------------------------------------------ */

	public function render() {
		// phpcs:disable WordPress.Security.NonceVerification -- read-only view.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'That post does not exist, or you cannot see it.', 'owldraft-newsletter' ) );
		}

		$n = Owldraft_Newsletter_Stats::for_post( $post_id );

		echo '<div class="wrap owldraft-newsletter-results">';
		echo '<p><a href="' . esc_url( admin_url( 'edit.php' ) ) . '">' . esc_html__( '← All posts', 'owldraft-newsletter' ) . '</a></p>';
		echo '<h1>' . esc_html( get_the_title( $post ) ) . '</h1>';

		if ( ! $n ) {
			echo '<p>' . esc_html__( 'This post has not been emailed.', 'owldraft-newsletter' ) . ' <a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">' . esc_html__( 'Edit post', 'owldraft-newsletter' ) . '</a></p></div>';
			return;
		}

		$this->header( $post, $n );

		if ( $n['silent'] ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link to Setup → 3. Your list in Resend. */
					__( 'No results came back from Resend for this email. Either it went out before results were counted, or the webhook is off: check its row in %s.', 'owldraft-newsletter' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=' . Owldraft_Newsletter_Admin::SLUG . '#owldraft-newsletter-setup' ) ) . '">' . esc_html__( 'Setup → 3. Your list in Resend', 'owldraft-newsletter' ) . '</a>'
				)
			) . '</p></div>';
			echo '</div>';
			return;
		}

		$this->tiles( $n );
		$this->warnings( $n );

		if ( current_user_can( 'manage_options' ) ) {
			$this->recipients( $post_id, $n, $status, $search, $paged );
		}

		echo '<p class="description owldraft-newsletter-note">'
			. esc_html__( 'Delivered means the reader\'s mail server accepted the email; it can\'t tell the inbox from the spam folder. Opens and clicks are not tracked: no tracking pixel, no rewritten links. An unsubscribe counts against the last post the reader got in the 30 days before.', 'owldraft-newsletter' )
			. '</p>';
		echo '</div>';
	}

	/** Sent when, to how many, and the links out. */
	private function header( WP_Post $post, array $n ) {
		$links = array(
			'<a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'View post', 'owldraft-newsletter' ) . '</a>',
			'<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Edit post', 'owldraft-newsletter' ) . '</a>',
		);

		if ( '' !== $n['broadcast'] ) {
			$links[] = '<a href="' . esc_url( Owldraft_Newsletter_Resend::broadcast_url( $n['broadcast'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See it at Resend ↗', 'owldraft-newsletter' ) . '</a>';
		}

		echo '<p class="owldraft-newsletter-meta">';
		printf(
			/* translators: 1: date and time. 2: number of readers. */
			esc_html( _n( 'Sent %1$s to %2$s reader', 'Sent %1$s to %2$s readers', $n['recipients'], 'owldraft-newsletter' ) ),
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $n['time'] ) ),
			esc_html( number_format_i18n( $n['recipients'] ) )
		);

		echo '. ' . implode( ' · ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}

	/** The numbers, big. The quiet ones only when they are not zero. */
	private function tiles( array $n ) {
		$tiles = array(
			array( __( 'Recipients', 'owldraft-newsletter' ), $n['recipients'], '' , '' ),
			array( __( 'Delivered', 'owldraft-newsletter' ), $n['delivered'], $n['rates']['delivered'], '' ),
			array( __( 'Bounced', 'owldraft-newsletter' ), $n['bounced'], $n['rates']['bounced'], $n['warn']['bounced'] ? 'is-bad' : '' ),
			array( __( 'Marked as spam', 'owldraft-newsletter' ), $n['complained'], $n['rates']['complained'], $n['warn']['complained'] ? 'is-bad' : '' ),
			array( __( 'Unsubscribed', 'owldraft-newsletter' ), $n['unsubscribed'], $n['rates']['unsubscribed'], '' ),
		);

		$quiet = array(
			'waiting'    => __( 'No news yet', 'owldraft-newsletter' ),
			'delayed'    => __( 'Delayed', 'owldraft-newsletter' ),
			'failed'     => __( 'Failed', 'owldraft-newsletter' ),
			'suppressed' => __( 'Suppressed', 'owldraft-newsletter' ),
		);

		foreach ( $quiet as $key => $label ) {
			if ( $n[ $key ] > 0 ) {
				$tiles[] = array( $label, $n[ $key ], '', 'is-quiet' );
			}
		}

		echo '<div class="owldraft-newsletter-tiles">';

		foreach ( $tiles as $tile ) {
			list( $label, $count, $rate, $class ) = $tile;

			echo '<div class="owldraft-newsletter-tile ' . esc_attr( $class ) . '">';
			echo '<div class="owldraft-newsletter-tile-label">' . esc_html( $label ) . '</div>';
			echo '<div class="owldraft-newsletter-tile-value">' . esc_html( number_format_i18n( $count ) ) . '</div>';
			echo '<div class="owldraft-newsletter-tile-rate">' . ( '' === $rate ? '&nbsp;' : esc_html( Owldraft_Newsletter_Stats::percent( $rate ) ) ) . '</div>';
			echo '</div>';
		}

		echo '</div>';
	}

	/** Over Resend's limits: what it means and what to do. */
	private function warnings( array $n ) {
		if ( $n['warn']['bounced'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html(
				sprintf(
					/* translators: 1: this email's bounce rate. 2: Resend's limit. */
					__( 'Bounce rate %1$s: Resend asks senders to stay under %2$s and may pause sending above it. Bounced addresses are already marked as bounced and won\'t be emailed again. If many came from an import, check where that list came from.', 'owldraft-newsletter' ),
					Owldraft_Newsletter_Stats::percent( $n['rates']['bounced'] ),
					Owldraft_Newsletter_Stats::percent( Owldraft_Newsletter_Stats::BOUNCE_LIMIT )
				)
			) . '</p></div>';
		}

		if ( $n['warn']['complained'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html(
				sprintf(
					/* translators: 1: this email's spam rate. 2: Resend's limit. */
					__( 'Spam rate %1$s: Resend asks senders to stay under %2$s. Readers who marked it as spam are unsubscribed already. A clear "why you get this" and an easy unsubscribe keep this down.', 'owldraft-newsletter' ),
					Owldraft_Newsletter_Stats::percent( $n['rates']['complained'] ),
					Owldraft_Newsletter_Stats::percent( Owldraft_Newsletter_Stats::COMPLAINT_LIMIT )
				)
			) . '</p></div>';
		}
	}

	/** Who got it and what happened, by result. For admins: these are readers' addresses. */
	private function recipients( $post_id, array $n, $status, $search, $paged ) {
		$filters = array(
			''             => array( __( 'All', 'owldraft-newsletter' ), $n['recipients'] - $n['waiting'] ),
			'delivered'    => array( __( 'Delivered', 'owldraft-newsletter' ), $n['delivered'] ),
			'bounced'      => array( __( 'Bounced', 'owldraft-newsletter' ), $n['bounced'] ),
			'complained'   => array( __( 'Marked as spam', 'owldraft-newsletter' ), $n['complained'] ),
			'unsubscribed' => array( __( 'Unsubscribed', 'owldraft-newsletter' ), $n['unsubscribed'] ),
			'delayed'      => array( __( 'Delayed', 'owldraft-newsletter' ), $n['delayed'] ),
			'failed'       => array( __( 'Failed', 'owldraft-newsletter' ), $n['failed'] ),
			'suppressed'   => array( __( 'Suppressed', 'owldraft-newsletter' ), $n['suppressed'] ),
		);
		$status  = isset( $filters[ $status ] ) ? $status : '';
		$result  = Owldraft_Newsletter_Stats::recipients(
			$post_id,
			array(
				'status' => $status,
				'search' => $search,
				'page'   => $paged,
			)
		);
		$labels  = Owldraft_Newsletter_Stats::statuses();
		$links   = array();

		foreach ( $filters as $key => $filter ) {
			// The rare results only once something has them.
			if ( '' !== $key && ! $filter[1] && $key !== $status && ! in_array( $key, array( 'delivered', 'bounced', 'complained', 'unsubscribed' ), true ) ) {
				continue;
			}

			$links[] = sprintf(
				'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( self::url( $post_id, array( 'status' => $key ) ) ),
				$key === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $filter[0] ),
				esc_html( number_format_i18n( $filter[1] ) )
			);
		}
		?>
		<h2><?php esc_html_e( 'Recipients', 'owldraft-newsletter' ); ?></h2>

		<ul class="subsubsub"><?php echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></ul>

		<form method="get" class="search-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="post" value="<?php echo esc_attr( $post_id ); ?>" />
			<?php if ( $status ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
			<?php endif; ?>
			<p class="search-box">
				<label class="screen-reader-text" for="owldraft-newsletter-search"><?php esc_html_e( 'Search recipients', 'owldraft-newsletter' ); ?></label>
				<input type="search" id="owldraft-newsletter-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Email…', 'owldraft-newsletter' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'owldraft-newsletter' ); ?></button>
			</p>
		</form>

		<table class="widefat striped owldraft-newsletter-recipients">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Email', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Result', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Unsubscribed after', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Last news', 'owldraft-newsletter' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $result['rows'] ) : ?>
					<tr><td colspan="4">
						<?php
						echo esc_html(
							$search || $status
								? __( 'No recipients match.', 'owldraft-newsletter' )
								: __( 'No news from Resend yet. Results come in over a few minutes after sending.', 'owldraft-newsletter' )
						);
						?>
					</td></tr>
				<?php endif; ?>

				<?php foreach ( $result['rows'] as $row ) : ?>
					<tr>
						<td>
							<?php if ( $row->subscriber_id ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Owldraft_Newsletter_Subscribers_Admin::SLUG . '&edit=' . (int) $row->subscriber_id ) ); ?>"><?php echo esc_html( $row->email ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $row->email ); ?>
							<?php endif; ?>
						</td>
						<td><span class="owldraft-newsletter-result is-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( isset( $labels[ $row->status ] ) ? $labels[ $row->status ] : $row->status ); ?></span></td>
						<td><?php echo $row->unsubscribed ? esc_html__( 'Yes', 'owldraft-newsletter' ) : '<span aria-hidden="true">—</span>'; ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $row->updated_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $result['total'] / Owldraft_Newsletter_Subscribers::PER_PAGE );

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( $post_id, array( 'status' => $status, 's' => $search ) ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
	}
}
