<?php
/**
 * Topics tab: add topics, AI topic ideas (Pro), bulk writing (Pro), topic list.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
$wgbp_statuses = array( 'pending', 'failed', 'used' );
$wgbp_status   = isset( $_GET['topic_status'] ) ? sanitize_key( wp_unslash( $_GET['topic_status'] ) ) : '';
$wgbp_status   = in_array( $wgbp_status, $wgbp_statuses, true ) ? $wgbp_status : '';
$wgbp_search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$wgbp_paged    = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
// phpcs:enable


// One fixed query: an empty status / search matches everything. %i (WP 6.2+) escapes the table name.
$wgbp_like     = '' !== $wgbp_search ? '%' . $wpdb->esc_like( $wgbp_search ) . '%' : '%';
$wgbp_per_page = 50;
$wgbp_total    = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, list screen.
	$wpdb->prepare(
		"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND title LIKE %s",
		$wgbp_table,
		$wgbp_status,
		$wgbp_status,
		$wgbp_like
	)
);
$wgbp_pages    = max( 1, (int) ceil( $wgbp_total / $wgbp_per_page ) );
$wgbp_paged    = min( $wgbp_paged, $wgbp_pages );
$wgbp_offset   = ( $wgbp_paged - 1 ) * $wgbp_per_page;

$wgbp_topics = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, list screen.
	$wpdb->prepare(
		"SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND title LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
		$wgbp_table,
		$wgbp_status,
		$wgbp_status,
		$wgbp_like,
		$wgbp_per_page,
		$wgbp_offset
	)
);

// Last error of each failed topic on this page, shown under its title.
$wgbp_errors = array();
if ( $wgbp_log_exists && $wgbp_topics ) {
	$wgbp_failed_ids = array();
	foreach ( $wgbp_topics as $wgbp_topic ) {
		if ( 'failed' === $wgbp_topic->status ) {
			$wgbp_failed_ids[] = (int) $wgbp_topic->id;
		}
	}
	if ( $wgbp_failed_ids ) {
		$wgbp_marks = implode( ',', array_fill( 0, count( $wgbp_failed_ids ), '%d' ) );
		$wgbp_rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->prepare(
				"SELECT topic_id, message FROM %i WHERE status = 'failed' AND topic_id IN ({$wgbp_marks}) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- only %d placeholders.
				array_merge( array( $wgbp_log_table ), $wgbp_failed_ids )
			)
		);
		foreach ( $wgbp_rows as $wgbp_row ) {
			$wgbp_errors[ (int) $wgbp_row->topic_id ] = $wgbp_row->message; // Newest wins.
		}
	}
}

$wgbp_list_args  = array_filter(
	array(
		'topic_status' => $wgbp_status,
		's'            => $wgbp_search,
	)
);
$wgbp_pagination = paginate_links(
	array(
		'base'      => str_replace( '%25%23%25', '%#%', add_query_arg( 'paged', '%#%', WGBP_Admin::main_url( '', '', $wgbp_list_args ) ) ) . '#topics',
		'format'    => '',
		'current'   => $wgbp_paged,
		'total'     => $wgbp_pages,
		'prev_text' => '&lsaquo;',
		'next_text' => '&rsaquo;',
	)
);
$wgbp_filters = array(
	''        => array( __( 'All', 'webgears-ai-blog-publisher' ), $wgbp_pending + $wgbp_used + $wgbp_failed ),
	'pending' => array( __( 'Waiting', 'webgears-ai-blog-publisher' ), $wgbp_pending ),
	'failed'  => array( __( 'Failed', 'webgears-ai-blog-publisher' ), $wgbp_failed ),
	'used'    => array( __( 'Written', 'webgears-ai-blog-publisher' ), $wgbp_used ),
);
?>

<div class="wgbp-grid2">
	<div class="wgbp-card">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'Add topics', 'webgears-ai-blog-publisher' ); ?></h2>
				<p><?php echo esc_html__( 'One topic per line. Each topic becomes one post.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b">
			<label for="wgbp-new-topics" class="screen-reader-text"><?php echo esc_html__( 'Topics, one per line', 'webgears-ai-blog-publisher' ); ?></label>
			<textarea id="wgbp-new-topics" rows="6" class="large-text" placeholder="<?php echo esc_attr__( "For example:\nHow to grow tomatoes on a balcony\n10 mistakes beginners make with houseplants", 'webgears-ai-blog-publisher' ); ?>"></textarea>
			<p class="wgbp-inline" style="margin:10px 0 0;">
				<button type="button" id="wgbp-add-topics-btn" class="button button-primary"><?php echo esc_html__( 'Add to queue', 'webgears-ai-blog-publisher' ); ?></button>
				<span id="wgbp-add-topics-status" class="wgbp-inline-status"></span>
			</p>
		</div>
	</div>

	<?php if ( $wgbp_is_pro ) : ?>
	<div class="wgbp-card">
		<div class="wgbp-card-h"><h2><?php echo esc_html__( 'AI topic ideas', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2></div>
		<div class="wgbp-card-b"><?php do_action( 'wgbp_pro_title_generator_ui' ); ?></div>
	</div>
	<?php else : ?>
	<div class="wgbp-card wgbp-locked">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'AI topic ideas', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
				<p><?php echo esc_html__( 'One keyword in, a list of ready topics out.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b" aria-hidden="true">
			<div class="wgbp-inline">
				<input type="text" class="regular-text" value="<?php echo esc_attr__( 'home gardening', 'webgears-ai-blog-publisher' ); ?>" disabled>
				<select disabled><option>20</option></select>
				<button type="button" class="button" disabled><?php echo esc_html__( 'Suggest topics', 'webgears-ai-blog-publisher' ); ?></button>
			</div>
			<ul class="wgbp-fake-list">
				<li>&#9745; <?php echo esc_html__( 'Balcony vegetables that grow in shade', 'webgears-ai-blog-publisher' ); ?></li>
				<li>&#9745; <?php echo esc_html__( 'Natural ways to keep aphids away', 'webgears-ai-blog-publisher' ); ?></li>
			</ul>
		</div>
		<?php WGBP_Admin::render_lock_cta( __( 'Example: “home gardening” → 20 ready topics in a few seconds.', 'webgears-ai-blog-publisher' ) ); ?>
	</div>
	<?php endif; ?>
</div>

<?php if ( $wgbp_is_pro ) : ?>
<div class="wgbp-card">
	<div class="wgbp-card-b"><?php do_action( 'wgbp_pro_bulk_ui' ); ?></div>
</div>
<?php else : ?>
<div class="wgbp-card wgbp-locked">
	<div class="wgbp-card-h">
		<div class="wgbp-grow">
			<h2><?php echo esc_html__( 'Bulk writing', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
			<p><?php echo esc_html__( 'Select topics in the list, press one button and it writes them one after another, with a progress bar.', 'webgears-ai-blog-publisher' ); ?></p>
		</div>
	</div>
	<div class="wgbp-card-b" aria-hidden="true">
		<div class="wgbp-inline">
			<button type="button" class="button" disabled><?php echo esc_html__( 'Select all waiting', 'webgears-ai-blog-publisher' ); ?></button>
			<button type="button" class="button button-primary" disabled><?php echo esc_html__( 'Write selected', 'webgears-ai-blog-publisher' ); ?></button>
			<span class="wgbp-fake-bar"><i></i></span><span class="description">3 / 10</span>
		</div>
	</div>
	<?php WGBP_Admin::render_lock_cta( __( 'Example: select 20 topics, click once, come back to 20 drafts.', 'webgears-ai-blog-publisher' ) ); ?>
</div>
<?php endif; ?>

<div class="wgbp-section-title" id="wgbp-topics-manager">
	<h2><span class="dashicons dashicons-list-view"></span><?php echo esc_html__( 'Topics manager', 'webgears-ai-blog-publisher' ); ?></h2>
	<p class="description"><?php echo esc_html__( 'All your topics in one place: write a post from any of them, try a failed one again or delete the ones you no longer need.', 'webgears-ai-blog-publisher' ); ?></p>
</div>

<ul class="subsubsub" style="float:none;margin:0 0 6px;">
	<?php
	$wgbp_links = array();
	foreach ( $wgbp_filters as $wgbp_key => $wgbp_filter ) {
		$wgbp_url     = WGBP_Admin::main_url( 'topics', '', $wgbp_key ? array( 'topic_status' => $wgbp_key ) : array() );
		$wgbp_links[] = sprintf(
			'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( $wgbp_url ),
			$wgbp_key === $wgbp_status ? ' class="current" aria-current="page"' : '',
			esc_html( $wgbp_filter[0] ),
			esc_html( number_format_i18n( $wgbp_filter[1] ) )
		);
	}
	echo wp_kses_post( implode( ' |</li>', $wgbp_links ) . '</li>' );
	?>
</ul>

<div class="wgbp-tablenav">
	<label for="wgbp-bulk-action" class="screen-reader-text"><?php echo esc_html__( 'Bulk action', 'webgears-ai-blog-publisher' ); ?></label>
	<select id="wgbp-bulk-action">
		<option value=""><?php echo esc_html__( 'Bulk actions', 'webgears-ai-blog-publisher' ); ?></option>
		<option value="delete"><?php echo esc_html__( 'Delete', 'webgears-ai-blog-publisher' ); ?></option>
		<?php
		/**
		 * Lets add-ons add their own options to the Bulk actions menu (and handle them in their own JS).
		 */
		do_action( 'wgbp_topics_bulk_options' );
		?>
	</select>
	<button type="button" class="button" id="wgbp-bulk-apply"><?php echo esc_html__( 'Apply', 'webgears-ai-blog-publisher' ); ?></button>
	<span id="wgbp-bulk-status" class="wgbp-inline-status"></span>

	<form method="get" class="wgbp-search" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( WGBP_Admin::MAIN_SLUG ); ?>">
		<?php if ( $wgbp_status ) : ?>
		<input type="hidden" name="topic_status" value="<?php echo esc_attr( $wgbp_status ); ?>">
		<?php endif; ?>
		<label for="wgbp-search-input" class="screen-reader-text"><?php echo esc_html__( 'Search topics', 'webgears-ai-blog-publisher' ); ?></label>
		<input type="search" id="wgbp-search-input" name="s" value="<?php echo esc_attr( $wgbp_search ); ?>" placeholder="<?php echo esc_attr__( 'Search topics', 'webgears-ai-blog-publisher' ); ?>">
		<button type="submit" class="button"><?php echo esc_html__( 'Search', 'webgears-ai-blog-publisher' ); ?></button>
	</form>

	<?php if ( $wgbp_pagination ) : ?>
	<div class="tablenav-pages">
		<span class="displaying-num">
		<?php
		/* translators: %s: number of items */
		echo esc_html( sprintf( _n( '%s item', '%s items', $wgbp_total, 'webgears-ai-blog-publisher' ), number_format_i18n( $wgbp_total ) ) );
		?>
		</span>
		<?php echo wp_kses_post( $wgbp_pagination ); ?>
	</div>
	<?php endif; ?>
</div>

<table class="wp-list-table widefat fixed striped wgbp-topics-table">
	<thead>
		<tr>
			<td class="manage-column check-column"><input type="checkbox" id="wgbp-select-all-cb" aria-label="<?php echo esc_attr__( 'Select all', 'webgears-ai-blog-publisher' ); ?>"></td>
			<th class="wgbp-col-topic"><?php echo esc_html__( 'Topic', 'webgears-ai-blog-publisher' ); ?></th>
			<th class="wgbp-col-status"><?php echo esc_html__( 'Status', 'webgears-ai-blog-publisher' ); ?></th>
			<th class="wgbp-col-source"><?php echo esc_html__( 'Source', 'webgears-ai-blog-publisher' ); ?></th>
			<th class="wgbp-col-date"><?php echo esc_html__( 'Added', 'webgears-ai-blog-publisher' ); ?></th>
			<th class="wgbp-col-actions"><?php echo esc_html__( 'Actions', 'webgears-ai-blog-publisher' ); ?></th>
		</tr>
	</thead>
	<tbody id="wgbp-topics-tbody">
		<?php if ( empty( $wgbp_topics ) ) : ?>
		<tr class="wgbp-no-topics">
			<td colspan="6">
				<?php
				echo ( '' !== $wgbp_search || $wgbp_status )
					? esc_html__( 'No topics match this filter.', 'webgears-ai-blog-publisher' )
					: esc_html__( 'No topics yet. Add some above to get started.', 'webgears-ai-blog-publisher' );
				?>
			</td>
		</tr>
		<?php else : ?>
		<?php foreach ( $wgbp_topics as $wgbp_topic ) : ?>
		<tr id="wgbp-topic-row-<?php echo esc_attr( $wgbp_topic->id ); ?>" data-status="<?php echo esc_attr( $wgbp_topic->status ); ?>">
			<th scope="row" class="check-column">
				<input type="checkbox" class="wgbp-topic-cb" value="<?php echo esc_attr( $wgbp_topic->id ); ?>" aria-label="<?php echo esc_attr( $wgbp_topic->title ); ?>">
			</th>
			<td class="wgbp-col-topic">
				<span class="wgbp-topic-title"><?php echo esc_html( $wgbp_topic->title ); ?></span>
				<?php $wgbp_post_state = WGBP_Admin::post_state( $wgbp_topic->post_id ); ?>
				<?php if ( 'trash' === $wgbp_post_state || 'deleted' === $wgbp_post_state ) : ?>
				<span class="wgbp-gone-note"><?php echo esc_html( 'trash' === $wgbp_post_state ? __( 'The post is in the trash', 'webgears-ai-blog-publisher' ) : __( 'The post was deleted', 'webgears-ai-blog-publisher' ) ); ?></span>
				<?php endif; ?>
				<?php if ( 'ok' === $wgbp_post_state ) : ?>
				<span class="wgbp-topic-links">
					<a href="<?php echo esc_url( get_edit_post_link( $wgbp_topic->post_id ) ); ?>"><?php echo esc_html( 'publish' === get_post_status( $wgbp_topic->post_id ) ? __( 'Edit post', 'webgears-ai-blog-publisher' ) : __( 'Edit draft', 'webgears-ai-blog-publisher' ) ); ?></a>
					&middot;
					<a href="<?php echo esc_url( get_permalink( $wgbp_topic->post_id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'View', 'webgears-ai-blog-publisher' ); ?></a>
				</span>
				<?php endif; ?>
				<?php if ( 'failed' === $wgbp_topic->status && ! empty( $wgbp_errors[ (int) $wgbp_topic->id ] ) ) : ?>
				<span class="wgbp-row-msg is-error"><?php echo esc_html( $wgbp_errors[ (int) $wgbp_topic->id ] ); ?></span>
				<?php endif; ?>
			</td>
			<td class="wgbp-col-status">
				<?php if ( 'used' === $wgbp_topic->status ) : ?>
					<span class="wgbp-pill wgbp-pill-used"><?php echo esc_html__( 'Written', 'webgears-ai-blog-publisher' ); ?></span>
				<?php elseif ( 'failed' === $wgbp_topic->status ) : ?>
					<span class="wgbp-pill wgbp-pill-failed"><?php echo esc_html__( 'Failed', 'webgears-ai-blog-publisher' ); ?></span>
				<?php else : ?>
					<span class="wgbp-pill wgbp-pill-pending"><?php echo esc_html__( 'Waiting', 'webgears-ai-blog-publisher' ); ?></span>
				<?php endif; ?>
			</td>
			<td class="wgbp-col-source"><?php echo esc_html( 'rss' === $wgbp_topic->source ? __( 'RSS', 'webgears-ai-blog-publisher' ) : ( 'ai' === $wgbp_topic->source ? __( 'AI', 'webgears-ai-blog-publisher' ) : __( 'Manual', 'webgears-ai-blog-publisher' ) ) ); ?></td>
			<td class="wgbp-col-date"><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $wgbp_topic->created_at ) ) ); ?></td>
			<td class="wgbp-col-actions">
				<?php if ( 'used' !== $wgbp_topic->status ) : ?>
				<button type="button" class="button <?php echo 'failed' === $wgbp_topic->status ? '' : 'button-primary'; ?> wgbp-generate-btn" data-topic-id="<?php echo esc_attr( $wgbp_topic->id ); ?>">
					<?php echo 'failed' === $wgbp_topic->status ? esc_html__( 'Try again', 'webgears-ai-blog-publisher' ) : esc_html__( 'Generate', 'webgears-ai-blog-publisher' ); ?>
				</button>
				<?php endif; ?>
				<button type="button" class="button-link button-link-delete wgbp-delete-btn" data-topic-id="<?php echo esc_attr( $wgbp_topic->id ); ?>">
					<?php echo esc_html__( 'Delete', 'webgears-ai-blog-publisher' ); ?>
				</button>
				<span class="wgbp-row-status" id="wgbp-row-status-<?php echo esc_attr( $wgbp_topic->id ); ?>"></span>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php endif; ?>
	</tbody>
</table>

<?php if ( $wgbp_pagination ) : ?>
<div class="wgbp-tablenav"><div class="tablenav-pages" style="margin-left:auto;"><?php echo wp_kses_post( $wgbp_pagination ); ?></div></div>
<?php endif; ?>
<p class="description"><?php echo esc_html__( 'Posts are written one at a time. While one is being written, the other Generate buttons wait.', 'webgears-ai-blog-publisher' ); ?></p>
