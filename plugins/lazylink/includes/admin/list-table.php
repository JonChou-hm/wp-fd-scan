<?php
/**
 * LazyLink – shared helpers for the paginated, searchable, sortable link
 * tables on the Links and Stats tabs.
 *
 * Everything (filtering, sorting — including by 7d/30d/90d/total clicks —
 * and LIMIT/OFFSET) happens in SQL, so a page only ever loads `per_page`
 * link rows no matter how many links exist.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options. Table names are the fixed, internally-built
// `{$wpdb->prefix}lazylink_*`; ORDER BY column/direction come from a whitelist.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

define( 'LAZYLINK_PER_PAGE', 20 );

/**
 * Sortable keys => SQL expression. Doubles as the whitelist for ?orderby=.
 */
function lazylink_link_orderby_map() {
	return array(
		'name'            => 'l.name',
		'slug'            => 'l.slug',
		'category'        => 'l.category',
		'destination_url' => 'l.destination_url',
		'created_at'      => 'l.created_at',
		'last7'           => 'last7',
		'last30'          => 'last30',
		'last90'          => 'last90',
		'total'           => 'l.total_clicks',
	);
}

/**
 * Keys whose first click should sort descending (numbers/dates: "most first").
 */
function lazylink_link_orderby_desc_first() {
	return array( 'created_at', 'last7', 'last30', 'last90', 'total' );
}

/**
 * Paginated link query with 7d/30d/90d click counts joined in.
 *
 * @param array $args search, category, orderby, order, paged, per_page.
 * @return array items (row objects incl. last7/last30/last90), total, paged, per_page, max_pages.
 */
function lazylink_query_links( $args = array() ) {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	$args = wp_parse_args(
		$args,
		array(
			'search'   => '',
			'category' => '',
			'orderby'  => 'created_at',
			'order'    => 'DESC',
			'paged'    => 1,
			'per_page' => LAZYLINK_PER_PAGE,
		)
	);

	$map     = lazylink_link_orderby_map();
	$orderby = isset( $map[ $args['orderby'] ] ) ? $map[ $args['orderby'] ] : 'l.created_at';
	$order   = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

	$where  = array( '1=1' );
	$params = array();
	if ( '' !== $args['search'] ) {
		$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		$where[]  = '(l.name LIKE %s OR l.slug LIKE %s OR l.destination_url LIKE %s OR l.category LIKE %s)';
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
	}
	if ( '' !== $args['category'] ) {
		$where[]  = 'l.category = %s';
		$params[] = $args['category'];
	}
	$where_sql = implode( ' AND ', $where );

	$count_sql = "SELECT COUNT(*) FROM {$links_table} l WHERE {$where_sql}";
	$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql );

	$per_page  = max( 1, (int) $args['per_page'] );
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	$paged     = min( max( 1, (int) $args['paged'] ), $max_pages );
	$offset    = ( $paged - 1 ) * $per_page;

	$items = array();
	if ( $total > 0 ) {
		$d6  = lazylink_days_ago_date( 6 );
		$d29 = lazylink_days_ago_date( 29 );
		$d89 = lazylink_days_ago_date( 89 );

		$sql = "SELECT l.*,
		               COALESCE(SUM(CASE WHEN d.date >= %s THEN d.count ELSE 0 END), 0) AS last7,
		               COALESCE(SUM(CASE WHEN d.date >= %s THEN d.count ELSE 0 END), 0) AS last30,
		               COALESCE(SUM(d.count), 0) AS last90
		        FROM {$links_table} l
		        LEFT JOIN {$daily_table} d ON d.link_id = l.id AND d.date >= %s
		        WHERE {$where_sql}
		        GROUP BY l.id
		        ORDER BY {$orderby} {$order}, l.id {$order}
		        LIMIT %d OFFSET %d";

		$items = $wpdb->get_results(
			$wpdb->prepare( $sql, array_merge( array( $d6, $d29, $d89 ), $params, array( $per_page, $offset ) ) )
		);
	}

	return array(
		'items'     => $items ? $items : array(),
		'total'     => $total,
		'paged'     => $paged,
		'per_page'  => $per_page,
		'max_pages' => $max_pages,
	);
}

/**
 * Reads list view state (search/category/sort/page) from the query string.
 * Read-only view state — no nonce needed.
 */
function lazylink_get_list_state( $default_orderby = 'created_at', $default_order = 'DESC' ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list view state, no state change.
	$search   = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$category = isset( $_GET['cat'] ) ? sanitize_text_field( wp_unslash( $_GET['cat'] ) ) : '';
	$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : $default_orderby;
	$order    = isset( $_GET['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : $default_order;
	$paged    = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! array_key_exists( $orderby, lazylink_link_orderby_map() ) ) {
		$orderby = $default_orderby;
	}
	if ( 'ASC' !== $order && 'DESC' !== $order ) {
		$order = $default_order;
	}

	return array(
		'search'   => $search,
		'category' => $category,
		'orderby'  => $orderby,
		'order'    => $order,
		'paged'    => max( 1, $paged ),
	);
}

/**
 * Builds an admin.php?page=lazylink URL; empty values are dropped.
 */
function lazylink_admin_list_url( $args ) {
	$args = array_filter(
		$args,
		function ( $v ) {
			return '' !== $v && null !== $v;
		}
	);
	$args = array_merge( array( 'page' => 'lazylink' ), $args );
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php' ) );
}

/**
 * Query args that should survive sort/pagination clicks.
 */
function lazylink_list_base_args( $tab, $state, $extra = array() ) {
	return array_merge(
		array(
			'tab'     => $tab,
			's'       => $state['search'],
			'cat'     => $state['category'],
			'orderby' => $state['orderby'],
			'order'   => $state['order'],
		),
		$extra
	);
}

/**
 * Renders a sortable <th>. Clicking toggles direction when already sorted
 * on this column; otherwise starts ASC for text, DESC for numbers/dates.
 */
function lazylink_sortable_th( $label, $key, $state, $base_args, $class = '' ) {
	$is_sorted = $state['orderby'] === $key;
	if ( $is_sorted ) {
		$next = 'ASC' === $state['order'] ? 'DESC' : 'ASC';
	} else {
		$next = in_array( $key, lazylink_link_orderby_desc_first(), true ) ? 'DESC' : 'ASC';
	}

	$url = lazylink_admin_list_url(
		array_merge( $base_args, array( 'orderby' => $key, 'order' => $next, 'paged' => '' ) )
	);

	$classes = trim( 'lazylink-sortable ' . $class . ( $is_sorted ? ' is-sorted is-' . strtolower( $state['order'] ) : '' ) );
	$aria    = $is_sorted ? ( 'ASC' === $state['order'] ? 'ascending' : 'descending' ) : 'none';
	?>
	<th class="<?php echo esc_attr( $classes ); ?>" aria-sort="<?php echo esc_attr( $aria ); ?>">
		<a href="<?php echo esc_url( $url ); ?>">
			<span><?php echo esc_html( $label ); ?></span>
			<span class="lazylink-sort-ind" aria-hidden="true"></span>
		</a>
	</th>
	<?php
}

/**
 * Search input + hidden fields that keep the rest of the list state.
 */
function lazylink_render_search_field( $state, $placeholder = 'Search links…' ) {
	?>
	<label class="lazylink-toolbar__field lazylink-toolbar__search">
		<span class="screen-reader-text">Search</span>
		<input type="search" name="s" value="<?php echo esc_attr( $state['search'] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>">
	</label>
	<button type="submit" class="button button-small">Search</button>
	<?php
}

/**
 * "N items · ‹ Page X of Y ›" pagination bar.
 */
function lazylink_render_pagination( $result, $base_args ) {
	$total     = (int) $result['total'];
	$paged     = (int) $result['paged'];
	$max_pages = (int) $result['max_pages'];
	?>
	<div class="lazylink-pagination">
		<span class="lazylink-pagination__count"><?php echo esc_html( number_format_i18n( $total ) ); ?> item<?php echo 1 === $total ? '' : 's'; ?></span>
		<?php if ( $max_pages > 1 ) :
			$page_url = function ( $p ) use ( $base_args ) {
				return lazylink_admin_list_url( array_merge( $base_args, array( 'paged' => $p > 1 ? $p : '' ) ) );
			};
			$nav = array(
				array( '&laquo;', 1, 'First page', $paged > 1 ),
				array( '&lsaquo;', $paged - 1, 'Previous page', $paged > 1 ),
			);
			?>
			<span class="lazylink-pagination__links">
				<?php foreach ( $nav as $n ) : ?>
					<?php if ( $n[3] ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $page_url( $n[1] ) ); ?>" aria-label="<?php echo esc_attr( $n[2] ); ?>"><?php echo $n[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static entity. ?></a>
					<?php else : ?>
						<span class="button button-small is-disabled" aria-hidden="true"><?php echo $n[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static entity. ?></span>
					<?php endif; ?>
				<?php endforeach; ?>

				<span class="lazylink-pagination__current">Page <?php echo (int) $paged; ?> of <?php echo (int) $max_pages; ?></span>

				<?php
				$nav = array(
					array( '&rsaquo;', $paged + 1, 'Next page', $paged < $max_pages ),
					array( '&raquo;', $max_pages, 'Last page', $paged < $max_pages ),
				);
				foreach ( $nav as $n ) :
					?>
					<?php if ( $n[3] ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $page_url( $n[1] ) ); ?>" aria-label="<?php echo esc_attr( $n[2] ); ?>"><?php echo $n[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static entity. ?></a>
					<?php else : ?>
						<span class="button button-small is-disabled" aria-hidden="true"><?php echo $n[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static entity. ?></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</span>
		<?php endif; ?>
	</div>
	<?php
}
